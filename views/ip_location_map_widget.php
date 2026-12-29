<?php
$leafletBase = conf('subdirectory') . 'assets/leaflet/';
$tracestrackKey = trim((string) env('TRACESTRACK_API_KEY', ''));
if ($tracestrackKey !== '' && ! preg_match('/^[A-Za-z0-9_-]+$/', $tracestrackKey)) {
    $tracestrackKey = '';
}
?>
<link rel="stylesheet" href="<?= htmlspecialchars($leafletBase, ENT_QUOTES, 'UTF-8') ?>leaflet.css">
<link rel="stylesheet" href="<?= htmlspecialchars($leafletBase, ENT_QUOTES, 'UTF-8') ?>MarkerCluster.css">
<link rel="stylesheet" href="<?= htmlspecialchars($leafletBase, ENT_QUOTES, 'UTF-8') ?>MarkerCluster.Default.css">

<div class="col-sm-12">
    <div class="panel panel-default" id="ip-location-map-widget">
        <div class="panel-heading"
             data-toggle="tooltip"
             data-placement="top"
             data-container="body"
             data-i18n="[title]ip_location.widget.map_tooltip">
            <h3 class="panel-title"><i class="fa fa-map-marker"></i>
                <span data-i18n="ip_location.widget.map_title"></span>
                <span class="counter badge" id="ip-location-map-count"></span>
                <list-link data-url="/show/listing/ip_location/ip_location"></list-link>
            </h3>
        </div>
        <div class="panel-body" style="padding: 0;">
            <div id="ip-location-map" style="width: 100%; height: 420px;"></div>
            <div id="ip-location-map-empty" class="text-center text-muted hide" style="padding: 2em;">
                <span data-i18n="ip_location.widget.map_empty"></span>
            </div>
        </div>
    </div>
</div>

<script src="<?= htmlspecialchars($leafletBase, ENT_QUOTES, 'UTF-8') ?>leaflet.js"></script>
<script src="<?= htmlspecialchars($leafletBase, ENT_QUOTES, 'UTF-8') ?>leaflet.markercluster.js"></script>
<script src="<?= htmlspecialchars($leafletBase, ENT_QUOTES, 'UTF-8') ?>leaflet-heat.js"></script>
<script>
$(document).on('appReady', function() {
    var $panel = $('#ip-location-map-widget');
    $panel.find('[data-toggle="tooltip"]').tooltip({
        placement: 'top',
        container: 'body'
    });

    if (typeof L === 'undefined') {
        return;
    }

    L.Icon.Default.imagePath = <?= json_encode($leafletBase . 'images/', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

    var mapEl = document.getElementById('ip-location-map');
    if (!mapEl || mapEl._ipLocationMap) {
        return;
    }

    var map = L.map(mapEl, { scrollWheelZoom: false });
    mapEl._ipLocationMap = map;

    // Ctrl/⌘ + scroll zooms; plain scroll keeps page scrolling.
    mapEl.addEventListener('wheel', function(e) {
        if (!(e.ctrlKey || e.metaKey)) {
            return;
        }
        e.preventDefault();
        var delta = e.deltaY < 0 ? 1 : -1;
        var nextZoom = map.getZoom() + delta;
        if (typeof map.mouseEventToLatLng === 'function') {
            map.setZoomAround(map.mouseEventToLatLng(e), nextZoom);
        } else {
            map.setZoom(nextZoom);
        }
    }, { passive: false });

    // Prefer Tracestrack English labels when TRACESTRACK_API_KEY is set; else OSM.
    // Cloudflare Referrer-Policy: same-origin strips Referer — set per-image policy.
    // Tracestrack: same English basemap for light/dark (their dark2/dark3 look odd in-panel).
    // OSM dark: canvas sea/brightness pass only.
    var tracesKey = <?= json_encode($tracestrackKey, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    var useTraces = !!tracesKey;
    var tileReferrerPolicy = 'strict-origin-when-cross-origin';
    var tileOpts = {
        maxZoom: 18,
        attribution: useTraces
            ? '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> &copy; <a href="https://www.tracestrack.com/">Tracestrack</a>'
            : '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
    };
    var lightTileUrl = useTraces
        ? ('https://tile.tracestrack.com/en/{z}/{x}/{y}@1x.png?key=' + encodeURIComponent(tracesKey))
        : 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
    var darkTileUrl = lightTileUrl;

    var ImgTiles = L.TileLayer.extend({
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

    var OsmDarkCanvas = L.TileLayer.extend({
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
                } catch (e) {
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

    var isDarkTheme = function() {
        var bg = window.getComputedStyle(document.body).backgroundColor;
        if (!bg || bg === 'transparent' || bg === 'rgba(0, 0, 0, 0)') {
            return false;
        }
        var m = bg.match(/rgba?\((\d+),\s*(\d+),\s*(\d+)/);
        if (!m) {
            return false;
        }
        return (0.2126 * (+m[1]) + 0.7152 * (+m[2]) + 0.0722 * (+m[3])) < 140;
    };

    var baseLayer = null;
    var darkTiles = false;
    var syncBaseLayer = function() {
        var wantDark = isDarkTheme();
        if (baseLayer && wantDark === darkTiles) {
            return;
        }
        if (baseLayer) {
            map.removeLayer(baseLayer);
        }
        darkTiles = wantDark;
        if (wantDark && !useTraces) {
            baseLayer = new OsmDarkCanvas(darkTileUrl, tileOpts);
        } else {
            baseLayer = new ImgTiles(wantDark ? darkTileUrl : lightTileUrl, tileOpts);
        }
        baseLayer.addTo(map);
    };
    syncBaseLayer();

    var heatLayer = null;
    var heatOn = false;
    var heatBtn = null;
    var clockOn = false;
    var clockBtn = null;
    var clockTimer = null;
    var markerList = [];
    var points = [];
    // Below this: full pin/cluster/clock UX. At/above: heat + viewport pins only.
    var PIN_MODE_MAX = 5000;
    var VIEWPORT_PIN_MAX = 1500;
    // Avoid littering world zoom with the pin cap; heat alone is enough there.
    var VIEWPORT_PIN_MIN_ZOOM = 5;
    var largeFleetMode = false;
    var viewportItems = [];
    var viewportTimer = null;
    var viewportGroup = L.layerGroup().addTo(map);
    var viewportMoveBound = false;
    var lastViewportKey = '';

    // ISO alpha-2 → localized name for popups (DB stores codes).
    var countryDisplayNames = null;
    try {
        if (typeof Intl !== 'undefined' && typeof Intl.DisplayNames === 'function') {
            var locale = (typeof i18n !== 'undefined' && i18n.lng) ? i18n.lng() : 'en';
            countryDisplayNames = new Intl.DisplayNames([locale, 'en'], { type: 'region' });
        }
    } catch (err) {
        countryDisplayNames = null;
    }

    var countryLabel = function(code) {
        if (!code || code === 'N/A') {
            return '';
        }
        var c = String(code).trim().toUpperCase();
        if (countryDisplayNames && /^[A-Z]{2}$/.test(c)) {
            try {
                var name = countryDisplayNames.of(c);
                if (name) {
                    return name;
                }
            } catch (err) {
                // fall through
            }
        }
        return String(code);
    };

    var placeLine = function(row) {
        return [row.city, row.region, countryLabel(row.country)]
            .filter(function(part) {
                return part && part !== 'N/A';
            })
            .join(', ');
    };

    var validCoord = function(lat, lon) {
        return !isNaN(lat) && !isNaN(lon)
            && lat >= -90 && lat <= 90
            && lon >= -180 && lon <= 180;
    };

    // Cache Intl formatters — cluster iconCreate can hit hundreds of markers.
    var timeFormatterCache = {};
    var formatLocalTime = function(tz) {
        if (!tz) {
            return null;
        }
        try {
            var fmt = timeFormatterCache[tz];
            if (!fmt) {
                fmt = new Intl.DateTimeFormat(undefined, {
                    timeZone: tz,
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: false
                });
                timeFormatterCache[tz] = fmt;
            }
            return fmt.format(new Date());
        } catch (err) {
            return null;
        }
    };

    // Shared local clock (Europe/London ≈ Europe/Dublin when offsets match).
    // Every marker must have a resolvable tz; distinct IANA names formatted once.
    var uniqueTimezone = function(markers) {
        if (!markers.length) {
            return null;
        }
        var sampleTz = null;
        var sampleTime = null;
        var seenTz = {};
        for (var i = 0; i < markers.length; i++) {
            var tz = markers[i].options && markers[i].options.ipTimezone;
            if (!tz) {
                return null;
            }
            if (seenTz[tz]) {
                continue;
            }
            seenTz[tz] = true;
            var localTime = formatLocalTime(tz);
            if (!localTime) {
                return null;
            }
            if (sampleTime === null) {
                sampleTime = localTime;
                sampleTz = tz;
            } else if (sampleTime !== localTime) {
                return null;
            }
        }
        return sampleTz;
    };

    var escapeHtml = function(value) {
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    };

    // Device chips are ~152px wide; radius between old 40 and a full chip
    // span so nearby loners fold into counters without over-merging regions.
    var clusterRadiusForZoom = function(zoom) {
        if (zoom <= 3) {
            return 58;
        }
        if (zoom <= 5) {
            return 52;
        }
        if (zoom <= 8) {
            return 46;
        }
        return 40;
    };

    // Keep counters above device chips if a residual screen overlap remains.
    if (!map.getPane('ipLocationClusterPane')) {
        map.createPane('ipLocationClusterPane');
        map.getPane('ipLocationClusterPane').style.zIndex = 620; // markerPane is 600
    }

    var cluster = L.markerClusterGroup({
        maxClusterRadius: clusterRadiusForZoom,
        clusterPane: 'ipLocationClusterPane',
        showCoverageOnHover: false,
        // Default (1) targets ~25px pins; our ~152px device chips need more leg room.
        spiderfyDistanceMultiplier: 4,
        iconCreateFunction: function(clusterGroup) {
            var childCount = clusterGroup.getChildCount();
            var sizeClass = ' marker-cluster-';
            if (childCount < 10) {
                sizeClass += 'small';
            } else if (childCount < 100) {
                sizeClass += 'medium';
            } else {
                sizeClass += 'large';
            }
            var timeHtml = '';
            var timedClass = '';
            if (clockOn) {
                var tz = uniqueTimezone(clusterGroup.getAllChildMarkers());
                var localTime = formatLocalTime(tz);
                if (localTime) {
                    // Must be a <span> — a nested <div> inherits .marker-cluster div circle styles.
                    timeHtml = '<span class="ip-location-cluster-time">' + escapeHtml(localTime) + '</span>';
                    timedClass = ' ip-location-cluster-timed';
                }
            }
            return new L.DivIcon({
                html: '<div><span>' + childCount + '</span></div>' + timeHtml,
                className: 'marker-cluster' + sizeClass + timedClass,
                iconSize: new L.Point(40, timeHtml ? 52 : 40)
            });
        }
    });
    map.addLayer(cluster);
    map.setView([20, 0], 2);

    // Only auto-fit on first data load; keep pan/zoom across appUpdate rebuilds.
    var didInitialFit = false;
    var preserveView = null;

    // Middle ellipsis; LABEL_MAX matched to ~152px chip at 9px bold (~5.6px/ch).
    var LABEL_MAX = 24;
    var truncateLabel = function(name) {
        var s = String(name || '');
        if (s.length <= LABEL_MAX) {
            return s;
        }
        var keep = LABEL_MAX - 1; // room for …
        var head = Math.ceil(keep / 2);
        var tail = Math.floor(keep / 2);
        return s.slice(0, head) + '\u2026' + s.slice(s.length - tail);
    };

    // Machine image + name (+ optional local time) instead of blue pins.
    var makeDeviceMarkerIcon = function(name, imgUrl, localTime) {
        var label = truncateLabel(name);
        var timed = !!localTime;
        var imgHtml = imgUrl
            ? ('<img class="ip-location-device-marker-img" src="'
                + escapeHtml(imgUrl)
                + '" alt="" width="40" height="30" loading="lazy" decoding="async">')
            : '<span class="ip-location-device-marker-placeholder"></span>';
        var timeHtml = timed
            ? ('<span class="ip-location-device-marker-time">'
                + escapeHtml(localTime) + '</span>')
            : '';
        return L.divIcon({
            className: 'ip-location-device-marker' + (timed ? ' ip-location-device-marker-timed' : ''),
            html: '<div class="ip-location-device-marker-inner">'
                + imgHtml
                + '<span class="ip-location-device-marker-name">'
                + escapeHtml(label) + '</span>'
                + timeHtml + '</div>',
            iconSize: [152, timed ? 64 : 50],
            iconAnchor: [76, timed ? 64 : 50],
            popupAnchor: [0, timed ? -60 : -46]
        });
    };

    var applyOneMarkerIcon = function(marker) {
        var localTime = clockOn ? formatLocalTime(marker.options.ipTimezone) : null;
        marker.options.ipClockLabel = localTime;
        marker.options.ipClockOn = clockOn;
        marker.setIcon(makeDeviceMarkerIcon(
            marker.options.ipComputerName || '',
            marker.options.ipImgUrl || '',
            localTime
        ));
    };

    var applyMarkerClockLabels = function() {
        var iconsChanged = false;
        $.each(markerList, function(_, marker) {
            if (marker.getTooltip()) {
                marker.unbindTooltip();
            }
            var localTime = clockOn ? formatLocalTime(marker.options.ipTimezone) : null;
            var prev = marker.options.ipClockLabel || null;
            if (localTime === prev && marker.options.ipClockOn === clockOn) {
                return;
            }
            iconsChanged = true;
            applyOneMarkerIcon(marker);
        });
        if (!heatOn && iconsChanged && typeof cluster.refreshClusters === 'function') {
            cluster.refreshClusters();
        }
    };

    var stopClockTimer = function() {
        if (clockTimer) {
            clearInterval(clockTimer);
            clockTimer = null;
        }
    };

    var lastClockMinute = -1;
    var startClockTimer = function() {
        stopClockTimer();
        lastClockMinute = -1;
        clockTimer = setInterval(function() {
            if (!clockOn || heatOn) {
                return;
            }
            var minute = new Date().getMinutes();
            if (minute === lastClockMinute) {
                return;
            }
            lastClockMinute = minute;
            applyMarkerClockLabels();
        }, 15000);
    };

    var setClockMode = function(on) {
        if (largeFleetMode) {
            on = false;
        }
        clockOn = !!on;
        applyMarkerClockLabels();
        if (clockOn && !heatOn && !largeFleetMode) {
            startClockTimer();
        } else {
            stopClockTimer();
        }
        if (clockBtn) {
            if (clockOn) {
                L.DomUtil.addClass(clockBtn, 'leaflet-control-active');
            } else {
                L.DomUtil.removeClass(clockBtn, 'leaflet-control-active');
            }
        }
    };

    // Update tip text without destroy/re-init — that was breaking other bar buttons
    // (locate/globe) by tearing down their Bootstrap tooltip handlers.
    var setControlTooltip = function(btn, text) {
        if (!btn) {
            return;
        }
        var $el = $(btn);
        btn.setAttribute('title', text);
        if ($el.data('bs.tooltip')) {
            $el.attr('data-original-title', text);
        }
    };

    var applyLargeFleetControls = function() {
        if (!heatBtn || !clockBtn) {
            return;
        }
        if (largeFleetMode) {
            setClockMode(false);
            L.DomUtil.addClass(heatBtn, 'leaflet-control-active');
            setControlTooltip(heatBtn, i18n.t('ip_location.widget.map_heat_large_tooltip'));
            clockBtn.style.opacity = '0.4';
            clockBtn.style.pointerEvents = 'none';
            setControlTooltip(clockBtn, i18n.t('ip_location.widget.map_clock_large_tooltip'));
        } else {
            clockBtn.style.opacity = '';
            clockBtn.style.pointerEvents = '';
            heatBtn.style.opacity = '';
            heatBtn.style.pointerEvents = '';
            setControlTooltip(heatBtn, i18n.t('ip_location.widget.map_heat_tooltip'));
            setControlTooltip(clockBtn, i18n.t('ip_location.widget.map_clock_tooltip'));
        }
    };

    var fitPoints = function(pts) {
        map.invalidateSize();
        if (!pts.length) {
            return;
        }
        if (pts.length === 1) {
            map.setView([pts[0].lat, pts[0].lng], 8);
            return;
        }
        var bounds = L.latLngBounds(pts.map(function(p) { return [p.lat, p.lng]; }));
        if (bounds && bounds.isValid()) {
            map.fitBounds(bounds, {
                padding: [28, 28],
                maxZoom: 8
            });
        }
    };

    // Densest country cluster — fallback when browser geolocation fails/denies.
    var fitMainRegion = function(pts) {
        if (!pts || !pts.length) {
            return;
        }
        var byCountry = {};
        var i;
        for (i = 0; i < pts.length; i++) {
            var c = pts[i].country || '';
            if (!c) {
                continue;
            }
            if (!byCountry[c]) {
                byCountry[c] = [];
            }
            byCountry[c].push(pts[i]);
        }
        var best = null;
        var bestN = 0;
        Object.keys(byCountry).forEach(function(key) {
            if (byCountry[key].length > bestN) {
                bestN = byCountry[key].length;
                best = byCountry[key];
            }
        });
        fitPoints(best && best.length ? best : pts);
    };

    // Locate is momentary (not a toggle) — never use leaflet-control-active
    // (blue “selected” is heat/clock only). Busy = muted; always blur after click
    // so theme a:focus does not leave the control looking selected.
    var locateInProgress = false;
    var blurControl = function(el) {
        if (el && typeof el.blur === 'function') {
            el.blur();
        }
    };
    var locateUser = function(btn) {
        if (locateInProgress) {
            return;
        }
        if (!navigator.geolocation) {
            fitMainRegion(points);
            blurControl(btn);
            return;
        }
        locateInProgress = true;
        if (btn) {
            L.DomUtil.removeClass(btn, 'leaflet-control-active');
            L.DomUtil.addClass(btn, 'leaflet-control-busy');
            blurControl(btn);
        }
        var finished = false;
        var safetyTimer = null;
        var done = function() {
            if (finished) {
                return;
            }
            finished = true;
            locateInProgress = false;
            if (safetyTimer !== null) {
                clearTimeout(safetyTimer);
                safetyTimer = null;
            }
            try {
                map.stopLocate();
            } catch (ignore) {}
            map.off('locationfound', onFound);
            map.off('locationerror', onError);
            if (btn) {
                L.DomUtil.removeClass(btn, 'leaflet-control-busy');
                L.DomUtil.removeClass(btn, 'leaflet-control-active');
                blurControl(btn);
            }
        };
        var onFound = function(e) {
            done();
            if (!e || !e.latlng) {
                fitMainRegion(points);
                return;
            }
            // Accuracy-based zoom — avoids Leaflet setView+maxZoom jumps.
            var acc = typeof e.accuracy === 'number' ? e.accuracy : 10000;
            var z = 12;
            if (acc > 50000) {
                z = 6;
            } else if (acc > 10000) {
                z = 8;
            } else if (acc > 2000) {
                z = 10;
            }
            map.setView(e.latlng, z);
        };
        var onError = function() {
            done();
            // GPS denied/unavailable — densest country (documented in tooltip).
            fitMainRegion(points);
        };
        var startLocate = function(timeoutMs) {
            if (safetyTimer !== null) {
                clearTimeout(safetyTimer);
                safetyTimer = null;
            }
            map.once('locationfound', onFound);
            map.once('locationerror', onError);
            try {
                map.stopLocate();
            } catch (ignore) {}
            map.locate({
                setView: false,
                enableHighAccuracy: false,
                timeout: timeoutMs,
                // Re-clicks stay snappy; first fix still needs a live read when stale.
                maximumAge: 30000
            });
            safetyTimer = setTimeout(function() {
                if (!finished) {
                    onError();
                }
            }, timeoutMs + 1200);
        };
        // Outer safety: hung Permissions API must not leave the button busy forever.
        safetyTimer = setTimeout(function() {
            if (!finished) {
                onError();
            }
        }, 14000);
        // Denied → immediate fallback. Prompt → longer wait for the dialog.
        // Granted → short timeout.
        if (navigator.permissions && typeof navigator.permissions.query === 'function') {
            navigator.permissions.query({ name: 'geolocation' }).then(function(status) {
                if (finished) {
                    return;
                }
                if (status.state === 'denied') {
                    onError();
                    return;
                }
                startLocate(status.state === 'granted' ? 2500 : 12000);
            }).catch(function() {
                if (!finished) {
                    startLocate(5000);
                }
            });
        } else {
            startLocate(5000);
        }
    };

    var setHeatMode = function(on) {
        if (largeFleetMode) {
            on = true;
        }
        heatOn = !!on;
        if (heatOn) {
            stopClockTimer();
            if (map.hasLayer(cluster)) {
                map.removeLayer(cluster);
            }
            if (heatLayer && !map.hasLayer(heatLayer)) {
                map.addLayer(heatLayer);
            }
        } else {
            if (heatLayer && map.hasLayer(heatLayer)) {
                map.removeLayer(heatLayer);
            }
            if (!map.hasLayer(cluster)) {
                map.addLayer(cluster);
            }
            if (clockOn && !largeFleetMode) {
                applyMarkerClockLabels();
                startClockTimer();
            }
            if (typeof cluster.refreshClusters === 'function') {
                cluster.refreshClusters();
            }
        }
        if (heatBtn) {
            if (heatOn) {
                L.DomUtil.addClass(heatBtn, 'leaflet-control-active');
            } else {
                L.DomUtil.removeClass(heatBtn, 'leaflet-control-active');
            }
        }
    };

    var showEmpty = function() {
        didInitialFit = false;
        preserveView = null;
        $('#ip-location-map').addClass('hide');
        $('#ip-location-map-empty').removeClass('hide');
        $('#ip-location-map-count').text('0');
    };

    var captureMapView = function() {
        if (!didInitialFit) {
            preserveView = null;
            return;
        }
        var c = map.getCenter();
        preserveView = {
            lat: c.lat,
            lng: c.lng,
            zoom: map.getZoom()
        };
    };

    var restoreOrFitMap = function(gen) {
        setTimeout(function() {
            if (gen !== ingestGen) {
                return;
            }
            if (preserveView) {
                map.setView([preserveView.lat, preserveView.lng], preserveView.zoom);
                return;
            }
            fitPoints(points);
            didInitialFit = true;
        }, 50);
    };

    var showMap = function() {
        $('#ip-location-map-empty').addClass('hide');
        $('#ip-location-map').removeClass('hide');
    };

    // Controls once — markers/heat refresh on appUpdate without stacking buttons.
    var ZoomControl = L.Control.extend({
        options: { position: 'topright' },
        onAdd: function() {
            var div = L.DomUtil.create('div', 'leaflet-bar');
            var locateLabel = i18n.t('ip_location.widget.map_locate');
            var allLabel = i18n.t('ip_location.widget.map_all');
            var heatLabel = i18n.t('ip_location.widget.map_heat');
            var clockLabel = i18n.t('ip_location.widget.map_clock');
            var focusBtn = L.DomUtil.create('a', '', div);
            focusBtn.href = '#';
            focusBtn.setAttribute('aria-label', locateLabel);
            focusBtn.setAttribute('data-toggle', 'tooltip');
            focusBtn.setAttribute('data-placement', 'left');
            focusBtn.setAttribute('title', i18n.t('ip_location.widget.map_locate_tooltip'));
            focusBtn.innerHTML = '<i class="fa fa-crosshairs"></i>';
            var allBtn = L.DomUtil.create('a', '', div);
            allBtn.href = '#';
            allBtn.setAttribute('aria-label', allLabel);
            allBtn.setAttribute('data-toggle', 'tooltip');
            allBtn.setAttribute('data-placement', 'left');
            allBtn.setAttribute('title', i18n.t('ip_location.widget.map_all_tooltip'));
            allBtn.innerHTML = '<i class="fa fa-globe"></i>';
            heatBtn = L.DomUtil.create('a', '', div);
            heatBtn.href = '#';
            heatBtn.setAttribute('aria-label', heatLabel);
            heatBtn.setAttribute('data-toggle', 'tooltip');
            heatBtn.setAttribute('data-placement', 'left');
            heatBtn.setAttribute('title', i18n.t('ip_location.widget.map_heat_tooltip'));
            heatBtn.innerHTML = '<i class="fa fa-fire"></i>';
            clockBtn = L.DomUtil.create('a', '', div);
            clockBtn.href = '#';
            clockBtn.setAttribute('aria-label', clockLabel);
            clockBtn.setAttribute('data-toggle', 'tooltip');
            clockBtn.setAttribute('data-placement', 'left');
            clockBtn.setAttribute('title', i18n.t('ip_location.widget.map_clock_tooltip'));
            clockBtn.innerHTML = '<i class="fa fa-clock"></i>';
            L.DomEvent.disableClickPropagation(div);
            L.DomEvent.on(focusBtn, 'click', function(e) {
                L.DomEvent.preventDefault(e);
                L.DomEvent.stopPropagation(e);
                locateUser(focusBtn);
                blurControl(focusBtn);
            });
            L.DomEvent.on(allBtn, 'click', function(e) {
                L.DomEvent.preventDefault(e);
                L.DomEvent.stopPropagation(e);
                fitPoints(points);
                blurControl(allBtn);
            });
            L.DomEvent.on(heatBtn, 'click', function(e) {
                L.DomEvent.preventDefault(e);
                L.DomEvent.stopPropagation(e);
                if (largeFleetMode) {
                    blurControl(heatBtn);
                    return;
                }
                if (heatLayer) {
                    setHeatMode(!heatOn);
                    blurControl(heatBtn);
                    return;
                }
                // Ingest in progress (no layer yet) — queue desired mode.
                heatOn = !heatOn;
                if (heatOn) {
                    L.DomUtil.addClass(heatBtn, 'leaflet-control-active');
                    stopClockTimer();
                    if (map.hasLayer(cluster)) {
                        map.removeLayer(cluster);
                    }
                } else {
                    L.DomUtil.removeClass(heatBtn, 'leaflet-control-active');
                    if (!map.hasLayer(cluster)) {
                        map.addLayer(cluster);
                    }
                    if (clockOn) {
                        applyMarkerClockLabels();
                        startClockTimer();
                    }
                }
                blurControl(heatBtn);
            });
            L.DomEvent.on(clockBtn, 'click', function(e) {
                L.DomEvent.preventDefault(e);
                L.DomEvent.stopPropagation(e);
                if (largeFleetMode) {
                    blurControl(clockBtn);
                    return;
                }
                setClockMode(!clockOn);
                blurControl(clockBtn);
            });
            return div;
        }
    });
    map.addControl(new ZoomControl());
    // hover only — focus+href="#" fights Leaflet click handlers on these controls.
    $panel.find('.leaflet-top.leaflet-right .leaflet-bar [data-toggle="tooltip"]').tooltip({
        placement: 'left',
        container: 'body',
        trigger: 'hover'
    });

    var buildPopup = function(row) {
        var detailUrl = appUrl + '/clients/detail/' + encodeURIComponent(row.serial_number) + '#tab_ip_location';
        var place = placeLine(row);
        var wrap = document.createElement('div');
        wrap.className = 'ip-location-map-popup';

        var text = document.createElement('div');
        text.className = 'ip-location-map-popup-text';
        var strong = document.createElement('strong');
        var link = document.createElement('a');
        link.href = detailUrl;
        link.textContent = row.computer_name == null ? '' : String(row.computer_name);
        strong.appendChild(link);
        text.appendChild(strong);
        if (row.username) {
            text.appendChild(document.createElement('br'));
            var userStrong = document.createElement('strong');
            userStrong.textContent = String(row.username);
            text.appendChild(userStrong);
        }
        if (place) {
            text.appendChild(document.createElement('br'));
            text.appendChild(document.createTextNode(place));
        }
        if (row.ip && row.ip !== 'N/A') {
            text.appendChild(document.createElement('br'));
            text.appendChild(document.createTextNode(String(row.ip)));
        }
        if (row.organization && row.organization !== 'N/A') {
            text.appendChild(document.createElement('br'));
            text.appendChild(document.createTextNode(String(row.organization)));
        }
        wrap.appendChild(text);

        // Placeholder — filled on popupopen from cache (or get_map_icon fallback).
        var img = document.createElement('img');
        img.className = 'ip-location-map-popup-img hide';
        img.alt = '';
        img.width = 64;
        img.height = 48;
        img.loading = 'lazy';
        img.decoding = 'async';
        wrap.appendChild(img);
        return wrap;
    };

    // Seeded from get_map_data.img_url; get_map_icon is fallback only.
    var iconUrlCache = {};
    var iconWaiters = {};
    var iconFetchQueue = [];
    var iconFetchesInFlight = 0;
    var ICON_FETCH_CONCURRENCY = 4;

    var resolveIconWaiters = function(serial, url) {
        var waiters = iconWaiters[serial] || [];
        delete iconWaiters[serial];
        for (var i = 0; i < waiters.length; i++) {
            waiters[i](url);
        }
    };

    var pumpIconFetches = function() {
        while (iconFetchesInFlight < ICON_FETCH_CONCURRENCY && iconFetchQueue.length) {
            var serial = iconFetchQueue.shift();
            if (Object.prototype.hasOwnProperty.call(iconUrlCache, serial)) {
                resolveIconWaiters(serial, iconUrlCache[serial] || '');
                continue;
            }
            iconFetchesInFlight++;
            (function(sn) {
                $.getJSON(appUrl + '/module/ip_location/get_map_icon/' + encodeURIComponent(sn))
                    .done(function(data) {
                        var url = data && data.img_url ? String(data.img_url) : '';
                        iconUrlCache[sn] = url;
                        resolveIconWaiters(sn, url);
                    })
                    .fail(function() {
                        iconUrlCache[sn] = '';
                        resolveIconWaiters(sn, '');
                    })
                    .always(function() {
                        iconFetchesInFlight--;
                        pumpIconFetches();
                    });
            })(serial);
        }
    };

    var fetchMapIcon = function(serial, cb) {
        if (!serial) {
            cb('');
            return;
        }
        if (Object.prototype.hasOwnProperty.call(iconUrlCache, serial)) {
            cb(iconUrlCache[serial] || '');
            return;
        }
        if (!iconWaiters[serial]) {
            iconWaiters[serial] = [];
            iconFetchQueue.push(serial);
        }
        iconWaiters[serial].push(cb);
        pumpIconFetches();
    };

    var loadPopupIcon = function(serial, imgEl) {
        if (!serial || !imgEl) {
            return;
        }
        fetchMapIcon(serial, function(url) {
            if (url && imgEl) {
                imgEl.src = url;
                imgEl.classList.remove('hide');
            }
        });
    };

    var fetchGen = 0;
    // Bumped only when a rebuild starts — same-data early-return must not
    // cancel a pending fitPoints from a just-finished ingest.
    var ingestGen = 0;
    var lastFingerprint = null;
    // Fingerprint of the rebuild currently ingesting (null when idle).
    var inflightFingerprint = null;
    // Yield between batches so large fleets don't freeze the UI.
    var INGEST_CHUNK = 400;

    // Cheap order-independent signature (XOR of per-row FNV hashes — no giant sort/join).
    var rowsFingerprint = function(rows) {
        if (!$.isArray(rows) || !rows.length) {
            return '';
        }
        var count = 0;
        var xor = 0;
        var fnv1a = function(str) {
            var h = 2166136261;
            var s = String(str);
            for (var i = 0; i < s.length; i++) {
                h ^= s.charCodeAt(i);
                h = Math.imul(h, 16777619);
            }
            return h >>> 0;
        };
        $.each(rows, function(_, row) {
            var lat = parseFloat(row.latitude);
            var lon = parseFloat(row.longitude);
            if (!validCoord(lat, lon)) {
                return;
            }
            count++;
            xor ^= fnv1a([
                row.serial_number || '',
                lat.toFixed(5),
                lon.toFixed(5),
                row.timezone || '',
                row.computer_name || '',
                row.username || '',
                row.city || '',
                row.region || '',
                row.country || '',
                row.ip || '',
                row.organization || ''
            ].join('\t'));
        });
        if (!count) {
            return '';
        }
        return count + ':' + (xor >>> 0);
    };

    var scheduleIngestChunk = function(fn) {
        if (typeof window.requestAnimationFrame === 'function') {
            window.requestAnimationFrame(fn);
        } else {
            setTimeout(fn, 0);
        }
    };

    var bindMarkerPopupIcon = function(marker) {
        marker.on('popupopen', function() {
            var popupEl = this.getPopup() && this.getPopup().getElement();
            if (!popupEl) {
                return;
            }
            var img = popupEl.querySelector('.ip-location-map-popup-img');
            if (!img) {
                return;
            }
            if (!img._ipLocBound) {
                img._ipLocBound = true;
                img.addEventListener('error', function() {
                    img.classList.add('hide');
                    img.removeAttribute('src');
                });
            }
            loadPopupIcon(this.options.ipSerial, img);
        });
    };

    var seedIconFromRow = function(row) {
        var serial = row && row.serial_number;
        if (!serial) {
            return '';
        }
        // get_map_data always sends img_url; refresh cache when present.
        if (Object.prototype.hasOwnProperty.call(row, 'img_url')) {
            iconUrlCache[serial] = row.img_url ? String(row.img_url) : '';
        }
        return iconUrlCache[serial] || '';
    };

    var createMapMarker = function(item) {
        var row = item.row;
        var serial = row.serial_number || null;
        var name = row.computer_name || serial || '';
        var imgUrl = seedIconFromRow(row);
        var marker = L.marker([item.lat, item.lon], {
            icon: makeDeviceMarkerIcon(name, imgUrl, null),
            ipTimezone: row.timezone || null,
            ipSerial: serial,
            ipComputerName: name,
            ipImgUrl: imgUrl,
            ipClockLabel: null,
            ipClockOn: false
        });
        marker.bindPopup(buildPopup(row), { maxWidth: 360, minWidth: 220 });
        bindMarkerPopupIcon(marker);
        // Fallback only when map data omitted img_url for this serial.
        if (serial && !Object.prototype.hasOwnProperty.call(iconUrlCache, serial)) {
            fetchMapIcon(serial, function(url) {
                if (marker.options.ipSerial !== serial) {
                    return;
                }
                marker.options.ipImgUrl = url || '';
                applyOneMarkerIcon(marker);
                if (!heatOn && !largeFleetMode && typeof cluster.refreshClusters === 'function') {
                    cluster.refreshClusters([marker]);
                }
            });
        } else if (clockOn) {
            applyOneMarkerIcon(marker);
        }
        return marker;
    };

    var cancelViewportTimer = function() {
        if (viewportTimer) {
            clearTimeout(viewportTimer);
            viewportTimer = null;
        }
    };

    var clearViewportPins = function() {
        cancelViewportTimer();
        viewportGroup.clearLayers();
        lastViewportKey = '';
    };

    var unbindViewportMoves = function() {
        if (viewportMoveBound) {
            map.off('moveend', scheduleViewportPins);
            map.off('zoomend', scheduleViewportPins);
            viewportMoveBound = false;
        }
    };

    var refreshViewportPins = function() {
        if (!largeFleetMode || !viewportItems.length) {
            viewportGroup.clearLayers();
            lastViewportKey = '';
            return;
        }
        // If heat failed to load, still allow pins at any zoom so the map is not empty.
        var minZoom = heatLayer ? VIEWPORT_PIN_MIN_ZOOM : 0;
        if (map.getZoom() < minZoom) {
            viewportGroup.clearLayers();
            lastViewportKey = '';
            return;
        }
        var bounds = map.getBounds();
        if (!bounds || !bounds.isValid()) {
            return;
        }
        var zoom = map.getZoom();
        var viewportKey = [
            zoom,
            bounds.getSouth().toFixed(3),
            bounds.getWest().toFixed(3),
            bounds.getNorth().toFixed(3),
            bounds.getEast().toFixed(3)
        ].join(':');
        if (viewportKey === lastViewportKey) {
            return;
        }
        var batch = [];
        for (var i = 0; i < viewportItems.length && batch.length < VIEWPORT_PIN_MAX; i++) {
            var item = viewportItems[i];
            if (bounds.contains([item.lat, item.lon])) {
                batch.push(createMapMarker(item));
            }
        }
        viewportGroup.clearLayers();
        for (var j = 0; j < batch.length; j++) {
            viewportGroup.addLayer(batch[j]);
        }
        lastViewportKey = viewportKey;
    };

    var scheduleViewportPins = function() {
        if (viewportTimer) {
            clearTimeout(viewportTimer);
        }
        viewportTimer = setTimeout(function() {
            viewportTimer = null;
            refreshViewportPins();
        }, 200);
    };

    var bindViewportMoves = function() {
        if (viewportMoveBound) {
            return;
        }
        map.on('moveend', scheduleViewportPins);
        map.on('zoomend', scheduleViewportPins);
        viewportMoveBound = true;
    };

    var enterLargeFleetMode = function(valid, heatPoints) {
        largeFleetMode = true;
        viewportItems = valid;
        cluster.clearLayers();
        markerList = [];
        if (map.hasLayer(cluster)) {
            map.removeLayer(cluster);
        }
        if (typeof L.heatLayer === 'function' && heatPoints.length) {
            heatLayer = L.heatLayer(heatPoints, {
                radius: 22,
                blur: 18,
                maxZoom: 12,
                minOpacity: 0.35
            });
        }
        if (heatBtn) {
            if (heatLayer) {
                heatBtn.style.opacity = '';
                heatBtn.style.pointerEvents = '';
            } else {
                heatBtn.style.opacity = '0.4';
                heatBtn.style.pointerEvents = 'none';
            }
        }
        setHeatMode(true);
        applyLargeFleetControls();
        bindViewportMoves();
        refreshViewportPins();
    };

    var leaveLargeFleetMode = function(opts) {
        largeFleetMode = false;
        viewportItems = [];
        unbindViewportMoves();
        clearViewportPins();
        // Skip control chrome during rebuild teardown (avoids clock-btn flicker).
        if (!(opts && opts.silent)) {
            applyLargeFleetControls();
        }
    };

    var refreshMap = function() {
        var fetchId = ++fetchGen;

        $.getJSON(appUrl + '/module/ip_location/get_map_data')
            .done(function(rows) {
                if (fetchId !== fetchGen) {
                    return;
                }

                var fingerprint = rowsFingerprint(rows);
                // Autoupdate with no data change — keep markers and view.
                // Fingerprint is committed only after ingest finishes (see finishIngest).
                if (lastFingerprint !== null && fingerprint === lastFingerprint) {
                    return;
                }
                // Same rebuild already in flight — do not restart chunks.
                if (inflightFingerprint !== null && fingerprint === inflightFingerprint) {
                    return;
                }

                var buildId = ++ingestGen;
                inflightFingerprint = fingerprint;
                // Mark rebuild in progress so a concurrent appUpdate cannot
                // skip-unchanged against a half-built cluster.
                lastFingerprint = null;
                // Capture at rebuild start (user may toggle heat during ingest via queued heatOn).
                var startedInHeat = heatOn;
                // Keep pan/zoom across autoupdate rebuilds (globe/locate still force-fit).
                captureMapView();

                leaveLargeFleetMode({ silent: true });
                cluster.clearLayers();
                if (heatLayer) {
                    if (map.hasLayer(heatLayer)) {
                        map.removeLayer(heatLayer);
                    }
                    heatLayer = null;
                }
                if (startedInHeat) {
                    // Ingest into a detached cluster — avoid pin flicker before heat returns.
                    stopClockTimer();
                    if (map.hasLayer(cluster)) {
                        map.removeLayer(cluster);
                    }
                } else if (!map.hasLayer(cluster)) {
                    map.addLayer(cluster);
                }
                points = [];
                markerList = [];

                var clearInflight = function() {
                    if (buildId === ingestGen) {
                        inflightFingerprint = null;
                    }
                };

                var showEmptyIdle = function() {
                    clearInflight();
                    leaveLargeFleetMode();
                    // leaveLargeFleetMode clears largeFleetMode so heat can turn off.
                    if (heatOn) {
                        setHeatMode(false);
                    } else if (!map.hasLayer(cluster)) {
                        map.addLayer(cluster);
                    }
                    stopClockTimer();
                    showEmpty();
                    if (heatBtn) {
                        heatBtn.style.opacity = '0.4';
                        heatBtn.style.pointerEvents = 'none';
                    }
                    applyMarkerClockLabels();
                };

                if (!$.isArray(rows) || !rows.length || fingerprint === '') {
                    lastFingerprint = fingerprint;
                    showEmptyIdle();
                    return;
                }

                // Cheap pre-pass: valid coords only (no Leaflet work yet).
                var valid = [];
                $.each(rows, function(_, row) {
                    var lat = parseFloat(row.latitude);
                    var lon = parseFloat(row.longitude);
                    if (!validCoord(lat, lon)) {
                        return;
                    }
                    valid.push({
                        row: row,
                        lat: lat,
                        lon: lon
                    });
                });

                if (!valid.length) {
                    lastFingerprint = '';
                    showEmptyIdle();
                    return;
                }

                showMap();
                $('#ip-location-map-count').text(valid.length);

                var heatPoints = [];
                var p;
                for (p = 0; p < valid.length; p++) {
                    points.push({
                        lat: valid[p].lat,
                        lng: valid[p].lon,
                        country: valid[p].row.country && valid[p].row.country !== 'N/A'
                            ? valid[p].row.country
                            : ''
                    });
                    heatPoints.push([valid[p].lat, valid[p].lon, 1]);
                }

                // Large fleets: heat for all + capped pins in the current view.
                if (valid.length >= PIN_MODE_MAX) {
                    if (buildId !== ingestGen) {
                        clearInflight();
                        return;
                    }
                    inflightFingerprint = null;
                    lastFingerprint = fingerprint;
                    enterLargeFleetMode(valid, heatPoints);
                    restoreOrFitMap(buildId);
                    setTimeout(function() {
                        if (buildId !== ingestGen) {
                            return;
                        }
                        scheduleViewportPins();
                    }, 60);
                    return;
                }

                // Teardown used silent leave — restore pin-mode control chrome.
                applyLargeFleetControls();

                // Keep heat visible while markers ingest into a detached cluster
                // (avoids a multi-second blank basemap when heatOn, e.g. large→small).
                // Use live heatOn — user may have queued heat-off during the sync pre-pass.
                if (heatOn && typeof L.heatLayer === 'function' && heatPoints.length) {
                    heatLayer = L.heatLayer(heatPoints, {
                        radius: 22,
                        blur: 18,
                        maxZoom: 12,
                        minOpacity: 0.35
                    });
                    if (!map.hasLayer(heatLayer)) {
                        map.addLayer(heatLayer);
                    }
                    if (map.hasLayer(cluster)) {
                        map.removeLayer(cluster);
                    }
                    if (heatBtn) {
                        L.DomUtil.addClass(heatBtn, 'leaflet-control-active');
                        heatBtn.style.opacity = '';
                        heatBtn.style.pointerEvents = '';
                    }
                }

                var idx = 0;

                var finishIngest = function() {
                    if (buildId !== ingestGen) {
                        return;
                    }

                    inflightFingerprint = null;
                    lastFingerprint = fingerprint;

                    if (!heatLayer && typeof L.heatLayer === 'function' && heatPoints.length) {
                        heatLayer = L.heatLayer(heatPoints, {
                            radius: 22,
                            blur: 18,
                            maxZoom: 12,
                            minOpacity: 0.35
                        });
                    }
                    if (heatBtn) {
                        if (heatLayer) {
                            heatBtn.style.opacity = '';
                            heatBtn.style.pointerEvents = '';
                        } else {
                            heatBtn.style.opacity = '0.4';
                            heatBtn.style.pointerEvents = 'none';
                        }
                    }

                    // Honor live heatOn (may have been queued mid-ingest).
                    if (heatOn && heatLayer) {
                        setHeatMode(true);
                    } else {
                        if (heatOn && !heatLayer) {
                            heatOn = false;
                            if (heatBtn) {
                                L.DomUtil.removeClass(heatBtn, 'leaflet-control-active');
                            }
                        }
                        setHeatMode(false);
                    }

                    restoreOrFitMap(buildId);
                };

                var ingestChunk = function() {
                    if (buildId !== ingestGen) {
                        return;
                    }

                    var batch = [];
                    var end = Math.min(idx + INGEST_CHUNK, valid.length);
                    for (; idx < end; idx++) {
                        var marker = createMapMarker(valid[idx]);
                        batch.push(marker);
                        markerList.push(marker);
                    }

                    if (batch.length) {
                        cluster.addLayers(batch);
                    }

                    if (idx < valid.length) {
                        scheduleIngestChunk(ingestChunk);
                        return;
                    }

                    finishIngest();
                };

                ingestChunk();
            })
            .fail(function() {
                if (fetchId !== fetchGen) {
                    return;
                }
                ingestGen++;
                inflightFingerprint = null;
                leaveLargeFleetMode();
                cluster.clearLayers();
                points = [];
                markerList = [];
                lastFingerprint = null;
                if (heatLayer) {
                    if (map.hasLayer(heatLayer)) {
                        map.removeLayer(heatLayer);
                    }
                    heatLayer = null;
                }
                setHeatMode(false);
                stopClockTimer();
                showEmpty();
                if (heatBtn) {
                    heatBtn.style.opacity = '0.4';
                    heatBtn.style.pointerEvents = 'none';
                }
                applyMarkerClockLabels();
            });
    };

    // Theme switcher swaps bootstrap sheet; re-check luminance after it applies.
    $('#bootstrap-stylesheet').on('load', function() {
        setTimeout(syncBaseLayer, 50);
    });
    $(document).on('click', 'a[data-switch]', function() {
        setTimeout(syncBaseLayer, 200);
    });

    // appUpdate covers filter changes + autoupdate (also fires on appReady).
    $(document).on('appUpdate', refreshMap);
});
</script>
<style>
/* Slightly smaller than Leaflet’s 26px / touch 30px defaults */
#ip-location-map-widget .leaflet-bar a {
    width: 24px;
    height: 24px;
    line-height: 24px;
    font-size: 12px;
}
#ip-location-map-widget .leaflet-bar a i {
    font-size: 11px;
    vertical-align: middle;
}
/*
 * Theme a:focus / a:active paint these controls “selected”. Keep resting chrome
 * unless .leaflet-control-active (heat/clock toggles). Locate uses busy only.
 */
#ip-location-map-widget .leaflet-bar a:focus,
#ip-location-map-widget .leaflet-bar a:active,
#ip-location-map-widget .leaflet-bar a:focus-visible {
    outline: none;
    box-shadow: none;
    background-color: #fff;
    color: #000;
}
#ip-location-map-widget .leaflet-bar a:focus i,
#ip-location-map-widget .leaflet-bar a:active i {
    color: inherit;
}
/* At least as specific as `.leaflet-bar a:focus` so keyboard focus keeps blue on. */
#ip-location-map-widget .leaflet-bar a.leaflet-control-active,
#ip-location-map-widget .leaflet-bar a.leaflet-control-active:focus,
#ip-location-map-widget .leaflet-bar a.leaflet-control-active:active,
#ip-location-map-widget .leaflet-bar a.leaflet-control-active:hover,
#ip-location-map-widget .leaflet-bar a.leaflet-control-active:focus-visible {
    background: #337ab7;
    color: #fff;
}
#ip-location-map-widget .leaflet-bar a.leaflet-control-active i {
    color: #fff;
}
#ip-location-map-widget .leaflet-bar a.leaflet-control-busy,
#ip-location-map-widget .leaflet-bar a.leaflet-control-busy:focus,
#ip-location-map-widget .leaflet-bar a.leaflet-control-busy:active {
    opacity: 0.55;
    pointer-events: none;
    cursor: wait;
    background-color: #fff;
    color: #000;
}
.ip-location-map-popup {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    min-width: 220px;
    max-width: 360px;
}
.ip-location-map-popup-text {
    flex: 1 1 auto;
    min-width: 0;
    line-height: 1.35;
}
.ip-location-map-popup-img {
    flex: 0 0 auto;
    width: 64px;
    height: 48px;
    object-fit: contain;
    margin-left: auto;
}

#ip-location-map .marker-cluster div,
#ip-location-map .marker-cluster span {
    color: #111 !important;
    font-weight: 600;
}
#ip-location-map .marker-cluster.ip-location-cluster-timed {
    height: 52px;
}
#ip-location-map .ip-location-cluster-time {
    display: block;
    width: auto;
    height: auto;
    margin: 1px 0 0;
    padding: 0;
    border-radius: 0;
    background: transparent;
    font-size: 9px;
    font-weight: 600;
    line-height: 1.1;
    text-align: center;
    white-space: nowrap;
    color: #111;
}
#ip-location-map .ip-location-device-marker {
    background: transparent !important;
    border: none !important;
}
#ip-location-map .ip-location-device-marker-inner {
    display: flex;
    flex-direction: column;
    align-items: center;
    width: 152px;
    line-height: 1.1;
    text-align: center;
    pointer-events: none;
}
#ip-location-map .ip-location-device-marker-img {
    display: block;
    width: 40px;
    height: 30px;
    object-fit: contain;
    filter: drop-shadow(0 1px 2px rgba(0, 0, 0, 0.35));
}
#ip-location-map .ip-location-device-marker-placeholder {
    display: block;
    width: 28px;
    height: 28px;
    border-radius: 4px;
    background: rgba(51, 122, 183, 0.85);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.35);
}
/* Soft amber chip — still distinct from map tiles, less saturated than warning yellow. */
#ip-location-map .ip-location-device-marker-name,
#ip-location-map .ip-location-device-marker-time {
    display: inline-block;
    max-width: 152px;
    /* JS middle-ellipsis sizes the string; avoid CSS re-truncating it. */
    overflow: hidden;
    white-space: nowrap;
    margin-top: 2px;
    padding: 2px 6px;
    border-radius: 3px;
    border: 1px solid rgba(160, 120, 40, 0.28);
    background: rgba(255, 236, 179, 0.94);
    box-shadow: 0 1px 2px rgba(0, 0, 0, 0.18);
    color: #3d3200;
    /* Match .ip-location-cluster-time under colour markers */
    font: 600 9px/1.1 "Helvetica Neue", Arial, Helvetica, sans-serif;
}
#ip-location-map .ip-location-device-marker-time {
    margin-top: 1px;
}
</style>
