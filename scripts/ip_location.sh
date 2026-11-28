#!/bin/sh

# Script to collect data
# and put the data into outputfile
# Version: 2

VERSION="2"

CWD=$(dirname $0)
CACHEDIR="$CWD/cache/"
OUTPUT_FILE="${CACHEDIR}ip_location.txt"
SEPARATOR=' = '

# Public prefs domain; legacy com.gal.iplocation still accepted if Token lives there.
PRIMARY_PREFS="/Library/Preferences/com.ofirgalcon.ip_location.plist"
LEGACY_PREFS="/Library/Preferences/com.gal.iplocation.plist"

if defaults read "$PRIMARY_PREFS" Token >/dev/null 2>&1; then
    prefs="$PRIMARY_PREFS"
elif defaults read "$LEGACY_PREFS" Token >/dev/null 2>&1; then
    prefs="$LEGACY_PREFS"
else
    prefs="$PRIMARY_PREFS"
fi

token=$(defaults read "$prefs" Token 2>/dev/null) || {
    echo "Error: ipinfo Token not set. Example:"
    echo "  sudo defaults write $PRIMARY_PREFS Token \"your_token_here\""
    exit 1
}

# Function to extract value from JSON - improved version
extract_value() {
    local json_data="$1"
    local key="$2"
    
    # Try using jq if available (more reliable)
    if command -v jq >/dev/null 2>&1; then
        echo "$json_data" | jq -r ".$key" 2>/dev/null | grep -v "^null$" || echo ""
    else
        # Fallback to improved regex that handles quotes better
        echo "$json_data" | sed -n 's/.*"'$key'": *"\([^"]*\)".*/\1/p' | sed 's/\\"/"/g'
    fi
}

# Function to strip HTML tags and clean text
strip_html() {
    echo "$1" | sed 's/<[^>]*>//g' | tr -d '\n\r' | sed 's/  */ /g' | sed 's/^ *//;s/ *$//'
}

# Function to sanitize output for error messages (truncate if too long or contains HTML)
sanitize_output() {
    local output="$1"
    local max_len=50
    
    # Check if it looks like HTML
    if echo "$output" | grep -q '<[^>]*>'; then
        # Strip HTML and truncate
        output=$(strip_html "$output")
    fi
    
    # Truncate if too long
    if [ ${#output} -gt $max_len ]; then
        output=$(echo "$output" | cut -c1-$max_len)"..."
    fi
    
    echo "$output"
}

# Improved IP validation function
validate_ip() {
    # First check if it contains HTML tags - if so, it's invalid
    if echo "$1" | grep -q '<[^>]*>'; then
        return 1
    fi
    
    echo "$1" | grep -E '^([0-9]{1,3}\.){3}[0-9]{1,3}$' >/dev/null && {
        local IFS=.
        set -- $1
        [[ $1 -le 255 && $2 -le 255 && $3 -le 255 && $4 -le 255 ]]
    }
}

# Create cache directory if it doesn't exist
mkdir -p "$CACHEDIR" || {
    echo "Error: Unable to create cache directory"
    exit 1
}

# Get WAN IP with timeout and retry, with multiple fallbacks
# Force IPv4 using -4 flag to avoid IPv6 addresses
# Strip any HTML/whitespace from response
wanIP=$(curl -4 -s -m 10 --retry 3 https://ifconfig.co/ip 2>/dev/null | tr -d '\n\r\t ' | sed 's/<[^>]*>//g')

# Validate IP address from primary method
if ! validate_ip "$wanIP"; then
    echo "Primary method returned invalid IP, trying fallback..."
    # OpenDNS returns IPv4 (A record) by default, but explicitly request it for clarity
    wanIP=$(dig +short A myip.opendns.com @resolver1.opendns.com 2>/dev/null | tr -d '\n\r\t ')
    
    # Validate IP address from fallback method
    if ! validate_ip "$wanIP"; then
        # Try additional fallback methods
        wanIP=$(curl -4 -s -m 10 https://icanhazip.com 2>/dev/null | tr -d '\n\r\t ' | sed 's/<[^>]*>//g')
        
        if ! validate_ip "$wanIP"; then
            wanIP=$(curl -4 -s -m 10 https://api.ipify.org 2>/dev/null | tr -d '\n\r\t ' | sed 's/<[^>]*>//g')
        fi
        
        # Final validation
        if ! validate_ip "$wanIP"; then
            echo "Error: Failed to obtain valid WAN IP from all methods"
            exit 1
        fi
    fi
fi

# Check if LastIP exists, else set to empty string
if defaults read "$prefs" LastIP &>/dev/null; then
    lastWanIP=$(defaults read "$prefs" LastIP)
else
    lastWanIP=""
fi

# Check if force refresh is requested
FORCE_REFRESH="${FORCE_REFRESH:-0}"

# Determine if we should fetch new location data
should_fetch_data=false

if [ "$FORCE_REFRESH" = "1" ]; then
    echo "Force refresh requested - fetching new location data"
    should_fetch_data=true
elif [ "$wanIP" != "$lastWanIP" ]; then
    echo "IP address changed from $lastWanIP to $wanIP - fetching new location data"
    should_fetch_data=true
else
    echo "No change in IP address ($wanIP) - skipping location data fetch"
    exit 0
fi

if [ "$should_fetch_data" = "true" ]; then
    defaults write "$prefs" LastIP "$wanIP"
    cmd="https://ipinfo.io/$wanIP?token=$token"
    json_data=$(curl -s -m 10 --retry 3 "$cmd") || {
        echo "Error: Failed to fetch location data"
        exit 1
    }

    # Assign values to variables
    IP=$(extract_value "$json_data" "ip")

    # Validate IP address
    if ! validate_ip "$IP"; then
        echo "Some error occurred obtaining location."
        exit 1
    fi

    # Extract all values with validation
    HOSTNAME=$(extract_value "$json_data" "hostname")
    CITY=$(extract_value "$json_data" "city")
    REGION=$(extract_value "$json_data" "region")
    COUNTRY=$(extract_value "$json_data" "country")
    LOCATION=$(extract_value "$json_data" "loc")
    ORGANIZATION=$(extract_value "$json_data" "org")
    POSTAL_CODE=$(extract_value "$json_data" "postal")
    TIMEZONE=$(extract_value "$json_data" "timezone")

    # Validate that we got meaningful data
    if [ -z "$CITY" ] && [ -z "$COUNTRY" ]; then
        echo "Error: Failed to extract location data from JSON response"
        # Sanitize JSON response before outputting (check if it's actually HTML)
        if echo "$json_data" | grep -q '<[^>]*>'; then
            echo "Response appears to be HTML, not JSON"
        else
            # Truncate JSON if too long
            if [ ${#json_data} -gt 200 ]; then
                echo "JSON response: $(echo "$json_data" | cut -c1-200)..."
            else
                echo "JSON response: $json_data"
            fi
        fi
        exit 1
    fi

    # Clean empty values
    clean_value() {
        [ -z "$1" ] && echo "N/A" || echo "$1"
    }

    # Output data with timestamp
    {
        echo "timestamp${SEPARATOR}$(date '+%Y-%m-%d %H:%M:%S')"
        echo "last_update${SEPARATOR}$(date +%s)"
        echo "ip${SEPARATOR}${IP}"
        echo "hostname${SEPARATOR}$(clean_value "${HOSTNAME}")"
        echo "city${SEPARATOR}$(clean_value "${CITY}")"
        echo "region${SEPARATOR}$(clean_value "${REGION}")"
        echo "country${SEPARATOR}$(clean_value "${COUNTRY}")"
        echo "location${SEPARATOR}$(clean_value "${LOCATION}")"
        echo "organization${SEPARATOR}$(clean_value "${ORGANIZATION}")"
        echo "postal_code${SEPARATOR}$(clean_value "${POSTAL_CODE}")"
        echo "timezone${SEPARATOR}$(clean_value "${TIMEZONE}")"
    } >"${OUTPUT_FILE}"

    echo "Location data updated successfully"
fi
