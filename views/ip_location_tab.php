<div id="lister" style="font-size: large; float: right;">
    <a href="/show/listing/ip_location/ip_location" title="List">
        <i class="btn btn-default tab-btn fa fa-list-alt"></i>
    </a>
</div>
<div id="report_btn" style="font-size: large; float: right;">
    <a href="/show/report/ip_location/ip_location" title="Report">
        <i class="btn btn-default tab-btn fa fa-bar-chart-o"></i>
    </a>
</div>
<h2><i class="fa fa-map-marker"></i> <span data-i18n="ip_location.title"></span> <span id="country-flag"></span></h2>

<table id="ip_location-tab-table"><tbody></tbody></table>

<script>
$(document).on('appReady', function(){
    var COUNTRY_MAP_CACHE_KEY = 'ip_location_country_map_v1';
    // Show-menu badge (do not duplicate this id in the tab body).
    const $ipLocationCnt = $('ul.client-tabs #ip-location-cnt');
    const $countryFlag = $('#country-flag');
    
    // Function to get country flag emoji from country code
    function getCountryFlag(countryCode) {
        if (!countryCode) return '';
        // Convert country code to regional indicator symbols
        const offset = 127397; // Regional indicator symbols start at this offset
        const flag = countryCode.toUpperCase()
            .split('')
            .map(char => String.fromCodePoint(char.charCodeAt(0) + offset))
            .join('');
        return flag;
    }
    
    // Create a map to convert country codes to country names
    let countryMap = {};

    function parseCountryCsv(csvText) {
        var map = {};
        var lines = String(csvText || '').split('\n');

        // Skip header line
        for (var i = 1; i < lines.length; i++) {
            if (!lines[i].trim()) continue; // Skip empty lines
            var parts = lines[i].split(',');
            if (parts.length >= 2) {
                map[parts[0]] = parts[1];
            }
        }

        return map;
    }
    
    // Function to load and display IP location data
    function loadIpLocationData() {
        $.getJSON(appUrl + '/module/ip_location/get_data/' + serialNumber, function(data){
            var table = $('#ip_location-tab-table');
            table.find('tbody').empty();
            $.each(data, function(key,val){
                var th = $('<th>').text(i18n.t('ip_location.column.' + key));
                var td = $('<td>');
                
                // For country field, add country name in brackets after the code
                if (key === 'country' && val) {
                    const countryName = countryMap[val] || '';
                    if (countryName) {
                        td.text(val + ' (' + countryName + ')');
                    } else {
                        td.text(val);
                    }
                }
                // For last_update field, format as relative time
                else if (key === 'last_update' && val) {
                    var date = moment.unix(val);
                    td.html('<span title="' + date.format('llll') + '">' + date.fromNow() + '</span>');
                }
                else {
                    td.text(val);
                }
                
                // Add flag to header when we find the country
                if (key === 'country' && val) {
                    const countryName = countryMap[val] || val;
                    $countryFlag.empty().append(
                        $('<span>')
                            .css({ fontSize: '1.1em', position: 'relative', top: '2px' })
                            .attr('title', countryName)
                            .text(getCountryFlag(val))
                    );
                }
                
                table.append($('<tr>').append(th, td));
                
                // Update Show-menu badge with city if available
                if (key === 'city' && val) {
                    $ipLocationCnt
                        .text(val)
                        .removeClass('alert-success alert-warning alert-danger alert-info')
                        .addClass('alert-info')
                        .removeAttr('data-mr-badge-pending')
                        .attr('data-mr-badge-from-tab', '1')
                        .css('display', '');
                }
            });
        }).fail(function() {
            // Soft-fail: keep ? recoverable by prefetch.
            $ipLocationCnt
                .text('?')
                .removeClass('alert-success alert-warning alert-danger alert-info')
                .addClass('alert-warning')
                .removeAttr('data-mr-badge-pending data-mr-badge-from-tab')
                .css('display', '');
        });
    }

    // Load country map from session cache first; fallback to CSV
    try {
        var cachedCountryMap = sessionStorage.getItem(COUNTRY_MAP_CACHE_KEY);
        if (cachedCountryMap) {
            countryMap = JSON.parse(cachedCountryMap) || {};
        }
    } catch (e) {}

    if (Object.keys(countryMap).length > 0) {
        loadIpLocationData();
        return;
    }

    // Fallback: load the ISO 3166-1 alpha-2 CSV file asynchronously
    $.ajax({
        url: appUrl + '/local/iso_3166-1-alpha-2.csv',
        async: true,
        dataType: 'text',
        success: function(data) {
            countryMap = parseCountryCsv(data);
            try {
                sessionStorage.setItem(COUNTRY_MAP_CACHE_KEY, JSON.stringify(countryMap));
            } catch (e) {}
            loadIpLocationData();
        },
        error: function(xhr, status, error) {
            console.error('Error loading CSV:', status, error);
            // Still try to load IP location data even if CSV fails
            loadIpLocationData();
        }
    });
});
</script>
