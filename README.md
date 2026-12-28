IP Location Module
==============

MunkiReport **5.x** module: IP location for clients (city, region, country, coordinates, ISP, timezone). **Geolocation runs on the MunkiReport server**; clients only report their WAN **IPv4** (IPv6-only WANs are not supported).

Data appears on the IP Location client tab, listing, and map report widgets.

Works on a stock MunkiReport 5.x install — no custom core patches required.

Installation
---

1. Install into `local/modules/ip_location` (or `composer require ofirgalcon/ip_location` with your local Composer workflow — stock MunkiReport 5 does not scan `vendor/ofirgalcon` by default, so copy/link the package into `local/modules/ip_location` or add its vendor path to `MODULE_SEARCH_PATHS`). Add `ip_location` to `MODULES` in `.env`.
2. Run migrations:
   ```bash
   php /path/to/munkireport/please migrate
   ```
3. Set **provider + credentials** in the server `.env` (see below).
4. Deploy the client script (VERSION 8+) via a new MunkiReport client package — server deploy alone does not update Macs.

Configuration (server `.env`)
---

### Provider choice (required)

Set **exactly** one of:

| `IP_LOCATION_PROVIDER` | Credentials | Notes |
|---|---|---|
| `ipinfo` | `IPINFO_TOKEN` | Legacy city API (~50k/mo). **Not** IPinfo Lite (country-only). |
| `maxmind-geolite` | `MAXMIND_ACCOUNT_ID` + `MAXMIND_LICENSE_KEY` | Free GeoLite City web API (**1,000 lookups/day**). |

No default and no auto-failover. If the provider is unset/invalid or credentials for the **chosen** provider are missing, the server does **not** call either API and stores **IP only** (client-supplied city is ignored unless you opt in below).

```bash
# Example — keep existing ipinfo fleets
IP_LOCATION_PROVIDER=ipinfo
IPINFO_TOKEN=your_ipinfo_token

# Example — MaxMind GeoLite
# IP_LOCATION_PROVIDER=maxmind-geolite
# MAXMIND_ACCOUNT_ID=123456
# MAXMIND_LICENSE_KEY=your_license_key

IP_LOCATION_CACHE_TTL_DAYS=30
IP_LOCATION_DEVICE_TTL_DAYS=30
# Explicit 0 disables freshness (tests): cache TTL 0 → every lookup is a miss;
# device TTL 0 → re-apply geo every check-in. Omit or negative → default 30.
# IP_LOCATION_CACHE_TTL_DAYS=0
# IP_LOCATION_DEVICE_TTL_DAYS=0
IP_LOCATION_API_DAILY_BUDGET=800
IP_LOCATION_SERIAL_RESOLVE_CAP=20

# Temporary only (old fat clients). Leave unset/false for normal installs.
# When the server has no provider/credentials, clients still upload an IP;
# city/coords from the Mac are ignored unless you set this to true so a
# short cutover can keep showing locations until server-side geo is ready.
# Accepted values: true, 1, yes, on (any case).
# IP_LOCATION_ALLOW_CLIENT_GEO=true
```

Move any former Mac plist `Token` / `AccountID` into `.env`. Client prefs are unused after thin client VERSION 8.

### Behaviour

- **IP cache** (`ip_location_geo_cache`): one resolve per unique WAN IP; shared by all devices on that NAT. Cache hits require matching `provider`. Explicit `IP_LOCATION_CACHE_TTL_DAYS=0` disables cache freshness (and TTL jitter) for tests.
- **Device TTL**: after N days the server re-applies geo even if the IP is unchanged (0 API calls when the IP cache is still fresh). Device skip also requires a warm IP cache so a shorter cache TTL cannot leave rows stuck. Explicit `IP_LOCATION_DEVICE_TTL_DAYS=0` means re-apply on every check-in (test mode).
- **Last IP Change** (`last_update`): only updates when the WAN IP changes — not on geo-only refreshes (`geo_applied_at`).
- **Failed resolve:** if a resolve fails for a *changed* IP, stale device geo is cleared; if it fails for the *same* IP on refresh, existing geo is preserved. A missing city right after an IP change usually means the provider lookup failed, not that the client stopped reporting.
- **Daily budget**: shared by check-in resolves and admin backfill (default 800). Important for MaxMind’s 1,000/day cap.
- **Transient backoff**: after 429 / 5xx / network / billing (e.g. MaxMind 402), the fleet pauses new API calls for 15 minutes so an outage does not burn the daily budget. IP-level misses still use the 1-hour negative cache.
- **Per-serial API cap**: default 20 API-backed resolves per serial per UTC day (cache hits do not count); consumed under a named lock on MySQL/MariaDB.
- **Per-IP lock**: concurrent check-ins for the same WAN IP share one API call.
- **WAN trust**: the client-discovered WAN IPv4 is the geo source of truth. A public check-in address that differs is logged only — the server does not overwrite the client IP (VPN/split egress and proxy hops must not relocate the pin). Budget and per-serial caps still bound API spend if a payload is spoofed.

### Admin panel

**Admin → IP Location** shows the active provider, credential status (no secrets), daily budget, IP cache counts, and device geo stats. Device counts and **Update clients** (`backfill_geo`) honor the session machine-group / archived / active-days filter (same as listings). Backfill keyset-scans distinct IPs in chunks (warm apply + API each capped per batch) and returns `more` / `after_ip` / `work_remaining` for safe looping. Geo-cache counts, API budget, and backoff are server-wide. You can also clear transient backoff, negative-cache rows for the current provider, or the entire IP geo cache (`clear_geo_cache` — device rows are kept). Clearing the geo cache does not wipe device locations; the next check-ins refill the cache (and can consume the daily API budget) even without clicking Update clients.

With an admin session, the same backfill is available via **POST** (CSRF via normal MR auth):

```bash
# Example — replace COOKIE and CSRF for your admin session
curl -X POST 'https://your-mr-host/index.php?/module/ip_location/backfill_geo' \
  -H 'Cookie: YOUR_SESSION_COOKIE' \
  -H 'X-CSRF-TOKEN: YOUR_CSRF' \
  -d 'limit=50'
```

`limit` (1–100) is the admin **Batch size**: each request examines up to that many **pending** distinct IPs (warm applies and API attempts share the same cap), then returns so the progress bar can tick. A ~12s soft wall-clock is a safety stop only. Response includes `more` / `after_ip` / `examined` / `cache_hits` / `api_resolved`. Repeat across UTC days if needed.

### Leaflet maps (fleet + client tab)

Maps need:

| Library | Role |
|---|---|
| [Leaflet](https://leafletjs.com/) 1.9.x | Base map |
| [Leaflet.markercluster](https://github.com/Leaflet/Leaflet.markercluster) | Cluster counters |
| [leaflet.heat](https://github.com/Leaflet/Leaflet.heat) | Heatmap toggle |

#### Option A — CDN (default, no install)

If `public/assets/leaflet/leaflet.js` is **not** on the server, the module loads pinned builds from jsDelivr automatically. Nothing to copy. Requires the browser to reach `cdn.jsdelivr.net` (or your CSP allowlist for that host).

#### Option B — Local files (CDN-free libraries; map tiles still external)

1. From this module (after install), copy the bundled tree into the MunkiReport web root:

   ```bash
   cp -R /path/to/munkireport/local/modules/ip_location/assets/leaflet \
         /path/to/munkireport/public/assets/leaflet
   ```

   Or, if you installed via Composer into `vendor/ofirgalcon/ip_location`:

   ```bash
   cp -R /path/to/munkireport/vendor/ofirgalcon/ip_location/assets/leaflet \
         /path/to/munkireport/public/assets/leaflet
   ```

2. Confirm this layout exists:

   ```text
   public/assets/leaflet/
     leaflet.js
     leaflet.css
     leaflet.markercluster.js
     MarkerCluster.css
     MarkerCluster.Default.css
     leaflet-heat.js
     images/
       marker-icon.png
       marker-icon-2x.png
       marker-shadow.png
       layers.png
       layers-2x.png
   ```

3. When `public/assets/leaflet/leaflet.js` is present, the module uses those files and does **not** call the CDN.

Local Leaflet files remove the library CDN dependency only. Map tiles still load from Tracestrack (or the OpenStreetMap fallback) in the browser, so strict CSP/air-gapped use must allow those tile hosts — and the Tracestrack API key is visible to any browser that loads the map (it is not a server-side secret).

You can also assemble the same tree yourself from the upstream releases (versions should match what `lib/leaflet_assets.php` pins for the CDN path: Leaflet **1.9.4**, MarkerCluster **1.5.3**, leaflet.heat **0.2.0**).

### Server map tiles (Tracestrack)

Fleet / client-tab Leaflet maps use [Tracestrack](https://www.tracestrack.com/) English raster tiles when configured:

```bash
TRACESTRACK_API_KEY=your_key_here
```

Without it, maps fall back to OpenStreetMap. Restrict the key’s referers to your MR hosts when available.

How It Works
---

1. **Client (VERSION 8)**: discovers WAN IPv4 and writes `ip` + `collected_at` every successful run (so uploads are not skipped by hash_check). Discovery tries HTTPS IP-echo services (`ifconfig.co`, `icanhazip.com`, `api.ipify.org`) and a direct OpenDNS query (`myip.opendns.com`); if all methods fail it rewrites with the previous IP when known, otherwise exits without a new report. Networks that block all of these will show a stale IP, or no report on first run.
2. **Server processor**: validates the client-discovered WAN; logs (does not overwrite) if the check-in peer differs; resolves via cache or the chosen provider API; writes `ip_location` (never blanks existing geo just because the thin payload omits city fields).
3. **Widgets / listing / map**: city, `location`, timezone, plus listing columns for `provider` and `geo_applied_at`.

### Rollout order

1. Migrate database.
2. Set `IP_LOCATION_PROVIDER` + matching credentials (do this before relying on geo).
3. Deploy server code (fat clients may still call APIs themselves — avoid MaxMind double-spend; prefer a short window before the thin client pkg, or stay on `ipinfo` until most Macs are thin).
4. Run `backfill_geo` as needed to warm the IP cache before a large thin rollout.
5. Deploy thin client script (VERSION 8) via MR client pkg.
6. Remove obsolete Mac Token/AccountID prefs at leisure.

Database
---

### `ip_location` (per device)

| Column | Notes |
|---|---|
| `ip` | WAN IPv4 |
| `hostname`, `city`, `region`, `country`, `location`, `organization`, `postal_code`, `timezone` | From server resolve |
| `last_update` | Unix time of **Last IP Change** |
| `provider` | Provider that last applied geo |
| `geo_applied_at` | Unix time geo was last applied (device TTL) |

### `ip_location_geo_cache` (per IP)

| Column | Notes |
|---|---|
| `ip` | Primary key |
| geo fields | Same shapes as device row |
| `provider` | Must match current config for a hit |
| `resolved_at` | Unix time of last successful (or negative) resolve |
| `status` | `ok` / `pending` / `negative` |

Attribution
---

When using MaxMind GeoLite, display or document MaxMind attribution as required by their license (This product includes GeoLite2 data created by MaxMind).

Troubleshooting
---

- **No city after thin client**: confirm `.env` provider + credentials, run migrate, check PHP error log for `ip_location:`.
- **Quota / 429**: lower traffic via cache; wait for the next UTC day budget window; inspect MaxMind or ipinfo dashboards.
- **Wrong city after provider switch**: expected until cache/device rows refresh for the new provider; run `backfill_geo`.
- **Force client rewrite**: VERSION 8 clients rewrite the cache on each successful run (discovery failure rewrites with the previous IP if known, otherwise writes no new report), so a changed `collected_at` does not prove discovery succeeded.
- **No city / stale pin on a restricted network**: allow the HTTPS IP-echo hosts and the OpenDNS fallback above, then confirm the server provider configuration in the admin panel and the PHP error log.
