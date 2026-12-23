<?php
require_once dirname(__DIR__) . '/lib/leaflet_assets.php';
$leaflet = ip_location_leaflet_assets();
$tracestrackKey = trim((string) env('TRACESTRACK_API_KEY', ''));
if ($tracestrackKey !== '' && ! preg_match('/^[A-Za-z0-9_-]+$/', $tracestrackKey)) {
    $tracestrackKey = '';
}
?>
<link rel="stylesheet" href="<?= htmlspecialchars($leaflet['css'], ENT_QUOTES, 'UTF-8') ?>">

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

<div class="row" id="ip-location-tab-view">
    <div class="col-md-6">
        <table class="table table-striped" id="ip_location-tab-table"><tbody></tbody></table>
        <div id="ip-location-tab-empty" class="text-muted hide" data-i18n="no_data"></div>
    </div>
    <div class="col-md-6">
        <div id="ip-location-tab-map" style="width: 100%; height: 360px; border-radius: 3px;"></div>
        <div id="ip-location-tab-map-empty" class="text-muted text-center hide" style="padding: 2em;">
            <span data-i18n="ip_location.widget.map_empty"></span>
        </div>
    </div>
</div>
<p class="text-muted" style="font-style: italic; margin-top: 8px;">
    <span data-i18n="ip_location.map_approx"></span>
</p>

<script src="<?= htmlspecialchars($leaflet['js'], ENT_QUOTES, 'UTF-8') ?>"></script>
<script>
$(document).on('appReady', function(){
    var COUNTRY_MAP_CACHE_KEY = 'ip_location_country_map_v1';
    var $ipLocationCnt = $('ul.client-tabs #ip-location-cnt');
    var $countryFlag = $('#country-flag');
    var leafletImagePath = <?= json_encode($leaflet['image_path'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var tracesKey = <?= json_encode($tracestrackKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var useTraces = !!tracesKey;
    var tabMap = null;
    var tabMarker = null;

    function getCountryFlag(countryCode) {
        if (!countryCode) return '';
        var offset = 127397;
        return String(countryCode).toUpperCase()
            .split('')
            .map(function(char) { return String.fromCodePoint(char.charCodeAt(0) + offset); })
            .join('');
    }

    var countryMap = {};

    function parseCountryCsv(csvText) {
        var map = {};
        var lines = String(csvText || '').split('\n');
        for (var i = 1; i < lines.length; i++) {
            if (!lines[i].trim()) continue;
            var parts = lines[i].split(',');
            if (parts.length >= 2) {
                map[parts[0]] = parts[1];
            }
        }
        return map;
    }

    function parseLatLon(location) {
        if (!location || location === 'N/A') {
            return null;
        }
        var parts = String(location).split(',');
        if (parts.length !== 2) {
            return null;
        }
        var latStr = parts[0].trim();
        var lonStr = parts[1].trim();
        if (!/^-?\d+(\.\d+)?$/.test(latStr) || !/^-?\d+(\.\d+)?$/.test(lonStr)) {
            return null;
        }
        var lat = parseFloat(latStr);
        var lon = parseFloat(lonStr);
        if (isNaN(lat) || isNaN(lon)
            || lat < -90 || lat > 90
            || lon < -180 || lon > 180) {
            return null;
        }
        return { lat: lat, lon: lon };
    }

    var tabBaseLayer = null;
    var tabDarkTiles = false;
    var tileReferrerPolicy = 'strict-origin-when-cross-origin';
    var tabTileOpts = {
        maxZoom: 18,
        attribution: useTraces
            ? '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://www.tracestrack.com/">Tracestrack</a>'
            : '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    };
    var lightTileUrl = useTraces
        ? ('https://tile.tracestrack.com/en/{z}/{x}/{y}@1x.png?key=' + encodeURIComponent(tracesKey))
        : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    // Same English basemap in dark UI — Tracestrack dark2/dark3 look odd in-panel.
    var darkTileUrl = lightTileUrl;
    var TabImgTiles = null;
    var TabOsmDarkCanvas = null;

    function isDarkTheme() {
        var bg = window.getComputedStyle(document.body).backgroundColor;
        if (!bg || bg === 'transparent' || bg === 'rgba(0, 0, 0, 0)') {
            return false;
        }
        var m = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
        if (!m) {
            return false;
        }
        return (0.2126 * (+m[1]) + 0.7152 * (+m[2]) + 0.0722 * (+m[3])) < 140;
    }

    function syncTabBaseLayer() {
        if (!tabMap || typeof L === 'undefined') {
            return;
        }
        if (!TabImgTiles) {
            TabImgTiles = L.TileLayer.extend({
                createTile: function(coords, done) {
                    var tile = document.createElement('img');
                    tile.alt = '';
                    tile.setAttribute('role', 'presentation');
                    tile.referrerPolicy = tileReferrerPolicy;
                    L.DomEvent.on(tile, 'load', this._tileOnLoad.bind(this, done, tile));
                    L.DomEvent.on(tile, 'error', this._tileOnError.bind(this, done, tile));
                    tile.src = this.getTileUrl(coords);
                    return tile;
                }
            });
        }
        if (!TabOsmDarkCanvas) {
            TabOsmDarkCanvas = L.TileLayer.extend({
                createTile: function(coords, done) {
                    var tile = document.createElement('canvas');
                    var size = this.getTileSize();
                    tile.width = size.x;
                    tile.height = size.y;
                    var ctx = tile.getContext('2d');
                    var img = new Image();
                    img.crossOrigin = 'anonymous';
                    img.referrerPolicy = tileReferrerPolicy;
                    img.onload = function() {
                        try {
                            ctx.drawImage(img, 0, 0);
                            var imageData = ctx.getImageData(0, 0, tile.width, tile.height);
                            var d = imageData.data;
                            for (var i = 0; i < d.length; i += 4) {
                                var r = d[i];
                                var g = d[i + 1];
                                var b = d[i + 2];
                                if (b > r + 15 && g > r + 5 && b > 145 && r < 230 && g < 245) {
                                    r = Math.round(r * 0.38 + 18);
                                    g = Math.round(g * 0.48 + 28);
                                    b = Math.round(b * 0.62 + 48);
                                }
                                r = r * 0.8;
                                g = g * 0.8;
                                b = b * 0.8;
                                d[i] = Math.max(0, Math.min(255, Math.round(((r / 255 - 0.5) * 1.2 + 0.5) * 255)));
                                d[i + 1] = Math.max(0, Math.min(255, Math.round(((g / 255 - 0.5) * 1.2 + 0.5) * 255)));
                                d[i + 2] = Math.max(0, Math.min(255, Math.round(((b / 255 - 0.5) * 1.2 + 0.5) * 255)));
                            }
                            ctx.putImageData(imageData, 0, 0);
                        } catch (err) {
                            ctx.drawImage(img, 0, 0);
                        }
                        done(null, tile);
                    };
                    img.onerror = function() {
                        done(new Error('tile load failed'), tile);
                    };
                    img.src = this.getTileUrl(coords);
                    return tile;
                }
            });
        }
        var wantDark = isDarkTheme();
        if (tabBaseLayer && wantDark === tabDarkTiles) {
            return;
        }
        if (tabBaseLayer) {
            tabMap.removeLayer(tabBaseLayer);
        }
        tabDarkTiles = wantDark;
        if (wantDark && !useTraces) {
            tabBaseLayer = new TabOsmDarkCanvas(darkTileUrl, tabTileOpts);
        } else {
            tabBaseLayer = new TabImgTiles(wantDark ? darkTileUrl : lightTileUrl, tabTileOpts);
        }
        tabBaseLayer.addTo(tabMap);
    }

    function ensureTabMap() {
        if (typeof L === 'undefined') {
            return null;
        }
        var mapEl = document.getElementById('ip-location-tab-map');
        if (!mapEl) {
            return null;
        }
        if (tabMap) {
            return tabMap;
        }

        L.Icon.Default.imagePath = leafletImagePath;
        tabMap = L.map(mapEl, { scrollWheelZoom: false });
        mapEl.addEventListener('wheel', function(e) {
            if (!(e.ctrlKey || e.metaKey)) {
                return;
            }
            e.preventDefault();
            var delta = e.deltaY < 0 ? 1 : -1;
            var nextZoom = tabMap.getZoom() + delta;
            if (typeof tabMap.mouseEventToLatLng === 'function') {
                tabMap.setZoomAround(tabMap.mouseEventToLatLng(e), nextZoom);
            } else {
                tabMap.setZoom(nextZoom);
            }
        }, { passive: false });

        syncTabBaseLayer();
        $('#bootstrap-stylesheet').on('load', function() {
            setTimeout(syncTabBaseLayer, 50);
        });
        $(document).on('click', 'a[data-switch]', function() {
            setTimeout(syncTabBaseLayer, 200);
        });

        return tabMap;
    }

    function showTabMap(coords) {
        var map = ensureTabMap();
        if (!map || !coords) {
            $('#ip-location-tab-map').addClass('hide');
            $('#ip-location-tab-map-empty').removeClass('hide');
            return;
        }

        $('#ip-location-tab-map-empty').addClass('hide');
        $('#ip-location-tab-map').removeClass('hide');

        if (tabMarker) {
            map.removeLayer(tabMarker);
        }
        tabMarker = L.marker([coords.lat, coords.lon]).addTo(map);
        map.setView([coords.lat, coords.lon], 10);
        setTimeout(function() {
            map.invalidateSize();
        }, 50);
    }

    function loadIpLocationData() {
        $.getJSON(appUrl + '/module/ip_location/get_data/' + serialNumber, function(data){
            var table = $('#ip_location-tab-table');
            table.find('tbody').empty();
            $countryFlag.empty();

            if (!data || $.isEmptyObject(data)) {
                $('#ip-location-tab-empty').removeClass('hide');
                table.addClass('hide');
                showTabMap(null);
                $ipLocationCnt
                    .text('')
                    .removeClass('alert-success alert-warning alert-danger alert-info')
                    .removeAttr('data-mr-badge-pending data-mr-badge-from-tab')
                    .css('display', '');
                return;
            }

            $('#ip-location-tab-empty').addClass('hide');
            table.removeClass('hide');

            $.each(data, function(key, val){
                if (key === 'id' || key === 'serial_number') {
                    return;
                }
                var th = $('<th>').text(i18n.t('ip_location.column.' + key));
                var td = $('<td>');

                if (key === 'country' && val && String(val).toUpperCase() !== 'N/A') {
                    var countryName = countryMap[val] || '';
                    td.text(countryName ? (val + ' (' + countryName + ')') : val);
                    $countryFlag.empty().append(
                        $('<span>')
                            .css({ fontSize: '1.1em', position: 'relative', top: '2px' })
                            .attr('title', countryName || val)
                            .text(getCountryFlag(val))
                    );
                } else if (key === 'last_update' && val) {
                    var date = moment.unix(val);
                    td.html('<span title="' + date.format('llll') + '">' + date.fromNow() + '</span>');
                } else if (key === 'geo_applied_at') {
                    if (val === 0 || val === '0') {
                        td.text(i18n.t('ip_location.column.geo_pending'));
                    } else if (val) {
                        var geoDate = moment.unix(val);
                        td.html('<span title="' + geoDate.format('llll') + '">' + geoDate.fromNow() + '</span>');
                    } else {
                        td.text('');
                    }
                } else if (key === 'collected_at') {
                    return; // client-only upload nonce; not stored
                } else {
                    td.text(val == null ? '' : String(val));
                }

                table.append($('<tr>').append(th, td));

                if (key === 'city' && val && String(val).toUpperCase() !== 'N/A') {
                    $ipLocationCnt
                        .text(val)
                        .removeClass('alert-success alert-warning alert-danger alert-info')
                        .addClass('alert-info')
                        .removeAttr('data-mr-badge-pending')
                        .attr('data-mr-badge-from-tab', '1')
                        .css('display', '');
                }
            });

            showTabMap(parseLatLon(data.location));
        }).fail(function() {
            $ipLocationCnt
                .text('?')
                .removeClass('alert-success alert-warning alert-danger alert-info')
                .addClass('alert-warning')
                .removeAttr('data-mr-badge-pending data-mr-badge-from-tab')
                .css('display', '');
            showTabMap(null);
        });
    }

    // Leaflet needs a resize when the tab becomes visible.
    $('a[data-toggle="tab"][href="#ip_location"]').on('shown.bs.tab', function() {
        if (tabMap) {
            setTimeout(function() {
                tabMap.invalidateSize();
            }, 50);
        }
    });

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

    $.ajax({
        url: appUrl + '/local/iso_3166-1-alpha-2.csv',
        async: true,
        dataType: 'text',
        success: function(csv) {
            countryMap = parseCountryCsv(csv);
            try {
                sessionStorage.setItem(COUNTRY_MAP_CACHE_KEY, JSON.stringify(countryMap));
            } catch (e) {}
            loadIpLocationData();
        },
        error: function(xhr, status, error) {
            console.error('Error loading CSV:', status, error);
            loadIpLocationData();
        }
    });
});
</script>
<style>
/* Slightly smaller than Leaflet’s 26px / touch 30px defaults */
#ip-location-tab-map .leaflet-bar a {
    width: 24px;
    height: 24px;
    line-height: 24px;
    font-size: 12px;
}
</style>
