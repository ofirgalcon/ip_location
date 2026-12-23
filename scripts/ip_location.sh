#!/bin/sh

# Collect WAN IPv4 for server-side geolocation.
# Version: 8
#
# The MunkiReport server resolves city/coords (ipinfo or maxmind-geolite).
# This script only reports the current WAN IP. Rewrite the cache file every
# run so hash_check uploads and the server can apply device TTL refreshes.
# If WAN discovery fails, rewrite with the previous IP (when known) so uploads
# still happen for device TTL / server refresh.

VERSION="8"

CWD=$(dirname $0)
CACHEDIR="$CWD/cache/"
OUTPUT_FILE="${CACHEDIR}ip_location.txt"
SEPARATOR=' = '

# Strict dotted-decimal (no leading zeros) so PHP FILTER_VALIDATE_IP agrees.
validate_ip() {
    if echo "$1" | grep -q '<[^>]*>'; then
        return 1
    fi

    echo "$1" | grep -E '^(25[0-5]|2[0-4][0-9]|1[0-9][0-9]|[1-9]?[0-9])\.(25[0-5]|2[0-4][0-9]|1[0-9][0-9]|[1-9]?[0-9])\.(25[0-5]|2[0-4][0-9]|1[0-9][0-9]|[1-9]?[0-9])\.(25[0-5]|2[0-4][0-9]|1[0-9][0-9]|[1-9]?[0-9])$' >/dev/null
}

mkdir -p "$CACHEDIR" || {
    echo "Error: Unable to create cache directory"
    exit 1
}

# Previous IP from last successful write (for discovery-failure rewrite)
prevIP=""
if [ -f "$OUTPUT_FILE" ]; then
    prevIP=$(sed -n 's/^ip = //p' "$OUTPUT_FILE" | head -n 1 | tr -d '\r')
    if ! validate_ip "$prevIP"; then
        prevIP=""
    fi
fi

# WAN discovery: keep total time under MR's default ~30s preflight timeout.
# No curl --retry (4×10s + backoff can exceed 30s before dig/fallbacks run).
wanIP=$(curl -4 -s -m 5 --connect-timeout 3 https://ifconfig.co/ip 2>/dev/null | tr -d '\n\r\t ' | sed 's/<[^>]*>//g')

if ! validate_ip "$wanIP"; then
    echo "Primary method returned invalid IP, trying fallback..."
    wanIP=$(dig +short +time=2 +tries=1 A myip.opendns.com @resolver1.opendns.com 2>/dev/null | tr -d '\n\r\t ')

    if ! validate_ip "$wanIP"; then
        wanIP=$(curl -4 -s -m 5 --connect-timeout 3 https://icanhazip.com 2>/dev/null | tr -d '\n\r\t ' | sed 's/<[^>]*>//g')

        if ! validate_ip "$wanIP"; then
            wanIP=$(curl -4 -s -m 5 --connect-timeout 3 https://api.ipify.org 2>/dev/null | tr -d '\n\r\t ' | sed 's/<[^>]*>//g')
        fi
    fi
fi

collected_at=$(date +%s)

if ! validate_ip "$wanIP"; then
    if [ -n "$prevIP" ]; then
        echo "Warning: WAN discovery failed — rewriting cache with previous IP $prevIP"
        wanIP="$prevIP"
    else
        echo "Error: Failed to obtain valid WAN IP from all methods"
        exit 1
    fi
fi

{
    echo "ip${SEPARATOR}${wanIP}"
    echo "collected_at${SEPARATOR}${collected_at}"
} >"${OUTPUT_FILE}"

echo "WAN IP ${wanIP} (script v${VERSION}) — geolocation is resolved on the server"
exit 0
