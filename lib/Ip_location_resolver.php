<?php

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use munkireport\models\Cache as MrCache;

// Module models are not Composer-autoloaded; load companion model used by the cache.
if (! class_exists('Ip_location_geo_cache_model', false)) {
    require_once dirname(__DIR__) . '/ip_location_geo_cache_model.php';
}
if (! class_exists('Ip_location_model', false)) {
    require_once dirname(__DIR__) . '/ip_location_model.php';
}

/**
 * Server-side IP geolocation: provider choice, IP cache, daily budget, per-IP lock.
 */
class Ip_location_resolver
{
    public const PROVIDER_IPINFO = 'ipinfo';
    public const PROVIDER_MAXMIND_GEOLITE = 'maxmind-geolite';

    public const STATUS_OK = 'ok';
    public const STATUS_PENDING = 'pending';
    public const STATUS_NEGATIVE = 'negative';

    private const GEO_KEYS = [
        'hostname',
        'city',
        'region',
        'country',
        'location',
        'organization',
        'postal_code',
        'timezone',
    ];

    private const NEGATIVE_TTL_SECONDS = 3600;
    /** Fleet-wide pause after 429 / 5xx / network / billing so check-ins do not burn the daily budget. */
    private const TRANSIENT_BACKOFF_SECONDS = 900;
    /** Must exceed connect (5s) + HTTP timeout so waiters can reuse the winner's cache. */
    private const LOCK_WAIT_SECONDS = 15;
    private const HTTP_TIMEOUT = 8;
    private const HTTP_CONNECT_TIMEOUT = 5;
    /**
     * Soft wall-clock cap per backfill request.
     * Short so the admin progress bar ticks between AJAX steps. Do not gate later
     * API calls on worst-case connect+HTTP reserve — that reserve is larger than a
     * short cap and forces attempted=1 (or a long cap that freezes the bar).
     */
    private const BACKFILL_MAX_SECONDS = 12;
    /** Max TTL jitter (matches ttlJitterSeconds upper bound) for pending-count alignment. */
    private const CACHE_TTL_JITTER_MAX_SECONDS = 172800;

    /** @var bool */
    private static $misconfigLogged = false;

    /** @var Client|null */
    private $http;

    /**
     * When fetchFromProvider returns null: whether to write a 1h negative cache.
     * True for IP-level misses (404 / empty geo). False for auth, 429, 5xx, network.
     */
    private $lastFetchCacheNegative = false;

    public function __construct(?Client $http = null)
    {
        $this->http = $http;
    }

    /**
     * Exact provider from env, or null if unset/invalid.
     */
    public function getProvider(): ?string
    {
        $provider = trim((string) env('IP_LOCATION_PROVIDER', ''));
        if ($provider === self::PROVIDER_IPINFO || $provider === self::PROVIDER_MAXMIND_GEOLITE) {
            return $provider;
        }

        return null;
    }

    /**
     * True when provider is valid and matching credentials are present.
     */
    public function isConfigured(): bool
    {
        $provider = $this->getProvider();
        if ($provider === null) {
            return false;
        }

        if ($provider === self::PROVIDER_IPINFO) {
            return trim((string) env('IPINFO_TOKEN', '')) !== '';
        }

        return trim((string) env('MAXMIND_ACCOUNT_ID', '')) !== ''
            && trim((string) env('MAXMIND_LICENSE_KEY', '')) !== '';
    }

    public function cacheTtlSeconds(): int
    {
        // Explicit 0 = no IP-cache freshness (tests). Negative / unset → default 30.
        $raw = env('IP_LOCATION_CACHE_TTL_DAYS', null);
        if ($raw === null || $raw === '') {
            return 30 * 86400;
        }
        $days = (int) $raw;
        if ($days < 0) {
            $days = 30;
        }

        return $days * 86400;
    }

    public function deviceTtlSeconds(): int
    {
        // Explicit 0 = always re-apply device geo (tests). Negative / unset → default 30.
        $raw = env('IP_LOCATION_DEVICE_TTL_DAYS', null);
        if ($raw === null || $raw === '') {
            return 30 * 86400;
        }
        $days = (int) $raw;
        if ($days < 0) {
            $days = 30;
        }

        return $days * 86400;
    }

    public function dailyBudget(): int
    {
        $budget = (int) env('IP_LOCATION_API_DAILY_BUDGET', 800);
        if ($budget < 1) {
            $budget = 800;
        }

        return $budget;
    }

    /** Max API-backed resolves per serial per UTC day (cache hits do not count). */
    public function serialDailyResolveCap(): int
    {
        $cap = (int) env('IP_LOCATION_SERIAL_RESOLVE_CAP', 20);
        if ($cap < 1) {
            $cap = 20;
        }

        return $cap;
    }

    public function logMisconfigOnce(string $reason): void
    {
        if (self::$misconfigLogged) {
            return;
        }
        self::$misconfigLogged = true;
        error_log('ip_location: server resolve disabled — ' . $reason);
    }

    /**
     * Admin dashboard snapshot (no secrets).
     *
     * @return array<string, mixed>
     */
    public function getAdminStatus(): array
    {
        $provider = $this->getProvider();
        $configured = $this->isConfigured();
        $budget = $this->dailyBudget();
        $remaining = $this->budgetRemaining();
        $backoffUntil = $this->apiBackoffUntil();
        $allowClientGeo = filter_var(
            (string) env('IP_LOCATION_ALLOW_CLIENT_GEO', ''),
            FILTER_VALIDATE_BOOLEAN
        );

        $cacheTotal = 0;
        $cacheOk = 0;
        $cachePending = 0;
        $cacheNegative = 0;
        $cacheProviderMatch = 0;
        try {
            $cacheTotal = (int) Ip_location_geo_cache_model::query()->count();
            $cacheOk = (int) Ip_location_geo_cache_model::where('status', self::STATUS_OK)->count();
            $cachePending = (int) Ip_location_geo_cache_model::where('status', self::STATUS_PENDING)->count();
            $cacheNegative = (int) Ip_location_geo_cache_model::where('status', self::STATUS_NEGATIVE)->count();
            if ($provider !== null) {
                $cacheProviderMatch = (int) Ip_location_geo_cache_model::where('provider', $provider)
                    ->where('status', self::STATUS_OK)
                    ->count();
            }
        } catch (\Throwable $e) {
            // Table may not exist before migrate
        }

        // Device stats honor session group / archived / active-days filters
        // (same as listings and map). Geo cache + budget stay server-wide.
        $deviceRows = 0;
        $deviceDistinctIps = 0;
        $deviceWithLocation = 0;
        $deviceGeoPending = 0;
        $deviceGeoPendingIps = 0;
        try {
            $deviceRows = (int) Ip_location_model::query()->filter()->count();
            $deviceDistinctIps = (int) Ip_location_model::query()
                ->filter()
                ->whereNotNull('ip_location.ip')
                ->where('ip_location.ip', '<>', '')
                ->distinct()
                ->count('ip_location.ip');
            $deviceWithLocation = (int) Ip_location_model::query()
                ->filter()
                ->whereNotNull('ip_location.location')
                ->where('ip_location.location', '<>', '')
                ->where('ip_location.location', '<>', 'N/A')
                ->count();
            $deviceTtl = $this->deviceTtlSeconds();
            $staleBefore = time() - $deviceTtl;
            // Align with getFreshCache max freshness (TTL + up to 2d jitter) to avoid over-count.
            $cacheFreshAfter = time() - ($this->cacheTtlSeconds() + $this->cacheTtlJitterMaxSeconds());
            $pendingBase = $this->pendingDeviceQuery($provider, $staleBefore, $cacheFreshAfter);
            $deviceGeoPending = (int) (clone $pendingBase)->count();
            // Distinct WAN IPs for the progress bar (same units as backfill keyset).
            $deviceGeoPendingIps = (int) (clone $pendingBase)
                ->distinct()
                ->count('ip_location.ip');
        } catch (\Throwable $e) {
            // ignore
        }

        $lookupHits = $this->lookupStatCount('hit');
        $lookupMisses = $this->lookupStatCount('miss');
        $lookupTotal = $lookupHits + $lookupMisses;
        $lookupHitPct = $lookupTotal > 0
            ? (int) round(($lookupHits / $lookupTotal) * 100)
            : null;

        $sessionFilterActive = $this->isSessionFilterActive();

        return [
            'provider' => $provider,
            'provider_label' => $provider === self::PROVIDER_IPINFO
                ? 'ipinfo'
                : ($provider === self::PROVIDER_MAXMIND_GEOLITE ? 'MaxMind GeoLite' : null),
            'configured' => $configured,
            'allow_client_geo' => $allowClientGeo,
            'cache_ttl_days' => (int) round($this->cacheTtlSeconds() / 86400),
            'device_ttl_days' => (int) round($this->deviceTtlSeconds() / 86400),
            'daily_budget' => $budget,
            'budget_used' => max(0, $budget - $remaining),
            'budget_left' => $remaining,
            'serial_resolve_cap' => $this->serialDailyResolveCap(),
            'backoff_until' => $backoffUntil,
            'backoff_active' => $backoffUntil !== null && $backoffUntil > time(),
            'backoff_seconds' => self::TRANSIENT_BACKOFF_SECONDS,
            'cache_total' => $cacheTotal,
            'cache_ok' => $cacheOk,
            'cache_pending' => $cachePending,
            'cache_negative' => $cacheNegative,
            'cache_ok_current_provider' => $cacheProviderMatch,
            'lookup_hits_today' => $lookupHits,
            'lookup_misses_today' => $lookupMisses,
            'lookup_total_today' => $lookupTotal,
            'lookup_hit_pct' => $lookupHitPct,
            'device_rows' => $deviceRows,
            'device_distinct_ips' => $deviceDistinctIps,
            'device_with_location' => $deviceWithLocation,
            'device_geo_pending' => $deviceGeoPending,
            'device_geo_pending_ips' => $deviceGeoPendingIps,
            'session_filter_active' => $sessionFilterActive,
        ];
    }

    /**
     * True when session machine-group / archived / active-days filter narrows the fleet view.
     */
    private function isSessionFilterActive(): bool
    {
        if (! empty($_SESSION['filter']['machine_group'])) {
            return true;
        }
        if (function_exists('get_active_days') && get_active_days() > 0) {
            return true;
        }
        if (function_exists('is_archived_only_filter_on') && is_archived_only_filter_on()) {
            return true;
        }
        // Default hides archived; empty archived filter = show archived (non-default).
        if (function_exists('is_archived_filter_on') && ! is_archived_filter_on()) {
            return true;
        }

        return false;
    }

    /** Unix time when fleet API backoff ends, or null. */
    public function apiBackoffUntil(): ?int
    {
        $row = MrCache::where('module', 'ip_location')
            ->where('property', $this->apiBackoffProperty())
            ->first();
        if (! $row) {
            return null;
        }
        $until = (int) $row->value;

        return $until > 0 ? $until : null;
    }

    /** Admin: clear fleet transient backoff so resolves can resume. */
    public function clearBackoffAdmin(): bool
    {
        $this->clearApiBackoff();

        return true;
    }

    /**
     * Admin: drop negative cache rows (optionally for current provider only).
     *
     * @return array{ok:bool,deleted:int,error?:string}
     */
    public function clearNegativeCacheAdmin(bool $currentProviderOnly = true): array
    {
        try {
            $q = Ip_location_geo_cache_model::where('status', self::STATUS_NEGATIVE);
            if ($currentProviderOnly) {
                $provider = $this->getProvider();
                if ($provider === null) {
                    return ['ok' => true, 'deleted' => 0];
                }
                $q->where('provider', $provider);
            }

            return ['ok' => true, 'deleted' => (int) $q->delete()];
        } catch (\Throwable $e) {
            return ['ok' => false, 'deleted' => 0, 'error' => 'Geo cache table unavailable'];
        }
    }

    /**
     * Admin: delete all IP geo-cache rows (OK / pending / negative). Server-wide.
     * Does not modify per-device ip_location rows.
     *
     * @return array{ok:bool,deleted:int,error?:string}
     */
    public function clearGeoCacheAdmin(): array
    {
        try {
            return [
                'ok' => true,
                'deleted' => (int) Ip_location_geo_cache_model::query()->delete(),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'deleted' => 0, 'error' => 'Geo cache table unavailable'];
        }
    }

    public function isValidIpv4(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
    }

    public function isPublicIpv4(string $ip): bool
    {
        if (! filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        )) {
            return false;
        }

        // PHP NO_RES_RANGE omits CGNAT, TEST-NET, benchmarking, and multicast.
        return ! $this->isExtraNonPublicIpv4($ip);
    }

    /**
     * Ranges filter_var still treats as "public" but should not trigger geo APIs.
     */
    private function isExtraNonPublicIpv4(string $ip): bool
    {
        $parts = array_map('intval', explode('.', $ip));
        if (count($parts) !== 4) {
            return true;
        }
        [$a, $b, $c] = $parts;

        // 100.64.0.0/10 — shared address space (CGNAT / RFC 6598)
        if ($a === 100 && $b >= 64 && $b <= 127) {
            return true;
        }
        // 192.0.0.0/24 — IETF protocol assignments; 192.0.2.0/24 TEST-NET-1
        if ($a === 192 && $b === 0 && ($c === 0 || $c === 2)) {
            return true;
        }
        // TEST-NET-2 / TEST-NET-3 (RFC 5737)
        if (($a === 198 && $b === 51 && $c === 100)
            || ($a === 203 && $b === 0 && $c === 113)
        ) {
            return true;
        }
        // 192.88.99.0/24 — deprecated 6to4 relay anycast
        if ($a === 192 && $b === 88 && $c === 99) {
            return true;
        }
        // 198.18.0.0/15 — benchmarking (RFC 2544)
        if ($a === 198 && ($b === 18 || $b === 19)) {
            return true;
        }
        // 224.0.0.0/4 — multicast
        if ($a >= 224 && $a <= 239) {
            return true;
        }

        return false;
    }

    public function hasUsableGeo(array $fields): bool
    {
        $city = $this->normalizeGeoValue($fields['city'] ?? null);
        $country = $this->normalizeGeoValue($fields['country'] ?? null);
        $location = $this->normalizeGeoValue($fields['location'] ?? null);

        return ($city !== null && $city !== '')
            || ($country !== null && $country !== '')
            || ($location !== null && $location !== '');
    }

    /**
     * Empty / N/A → null for comparisons.
     */
    public function normalizeGeoValue($value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim((string) $value);
        if ($value === '' || strcasecmp($value, 'N/A') === 0) {
            return null;
        }

        return $value;
    }

    /**
     * Geo fields suitable for writing N/A placeholders (private IP / clear).
     */
    public function emptyGeoFields(): array
    {
        $out = [];
        foreach (self::GEO_KEYS as $key) {
            $out[$key] = 'N/A';
        }

        return $out;
    }

    /**
     * Fresh cache hit for current provider, or null.
     */
    public function getFreshCache(string $ip): ?array
    {
        $provider = $this->getProvider();
        if ($provider === null) {
            return null;
        }

        $row = Ip_location_geo_cache_model::where('ip', $ip)->first();
        if (! $row) {
            return null;
        }

        if ((string) $row->provider !== $provider) {
            return null;
        }

        // Negative rows are never a usable geo hit (TTL checked via isNegativeFresh).
        if ((string) $row->status === self::STATUS_NEGATIVE) {
            return null;
        }

        if ((string) $row->status !== self::STATUS_OK) {
            return null;
        }

        $resolvedAt = (int) $row->resolved_at;
        if ($resolvedAt <= 0) {
            return null;
        }

        $ttl = $this->cacheTtlSeconds() + $this->ttlJitterSeconds($ip);
        if ((time() - $resolvedAt) > $ttl) {
            return null;
        }

        $fields = $this->rowToGeoFields($row);
        if (! $this->hasUsableGeo($fields)) {
            return null;
        }

        return $fields;
    }

    /**
     * True when this IP has a fresh negative cache entry (no API retry yet).
     */
    public function isNegativeFresh(string $ip): bool
    {
        $neg = Ip_location_geo_cache_model::where('ip', $ip)->first();
        if (! $neg) {
            return false;
        }

        return (string) $neg->status === self::STATUS_NEGATIVE
            && (string) $neg->provider === (string) $this->getProvider()
            && (time() - (int) $neg->resolved_at) < self::NEGATIVE_TTL_SECONDS;
    }

    /**
     * Resolve IP via cache or API. Returns geo field array or null on failure.
     * Never throws — safe for processors.
     *
     * @param string|null $serial Optional serial for per-device API abuse cap
     */
    public function resolve(string $ip, ?string $serial = null): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        if (! $this->isPublicIpv4($ip)) {
            return null;
        }

        $cached = $this->getFreshCache($ip);
        if ($cached !== null) {
            $this->recordLookupHit();

            return $cached;
        }

        // Recent negative cache: skip API this round (served without origin → hit).
        if ($this->isNegativeFresh($ip)) {
            $this->recordLookupHit();

            return null;
        }

        $lockName = 'ip_loc_' . md5($ip);
        $gotLock = $this->acquireLock($lockName);
        try {
            // Winner or waiter: re-check cache under lock
            $cached = $this->getFreshCache($ip);
            if ($cached !== null) {
                $this->recordLookupHit();

                return $cached;
            }

            if (! $gotLock) {
                // Another worker may still be fetching; do not stampede
                return null;
            }

            if ($this->isApiBackoffActive()) {
                return null;
            }

            // Consume serial slot before fleet budget so a failed serial lock cannot
            // leak budget. Cap overshoot is prevented by the named lock.
            if ($serial !== null && $serial !== '') {
                if (! $this->allowSerialResolve($serial)) {
                    error_log('ip_location: per-serial daily resolve cap reached for ' . $serial);
                    return null;
                }
                if (! $this->tryConsumeSerialResolve($serial)) {
                    error_log('ip_location: per-serial resolve locked or capped for ' . $serial);
                    return null;
                }
            }

            if (! $this->consumeBudget()) {
                error_log('ip_location: daily API budget exhausted');
                return null;
            }

            $this->markPending($ip);
            $fields = $this->fetchFromProvider($ip);
            // Origin request attempted — miss (Cloudflare-style), success or fail.
            $this->recordLookupMiss();
            if ($fields === null) {
                // Auth / 429 / 5xx / network / billing — short fleet backoff, not 1h IP negative.
                if ($this->lastFetchCacheNegative) {
                    $this->markNegative($ip);
                } else {
                    $this->setApiBackoff();
                }

                return null;
            }
            if (! $this->hasUsableGeo($fields)) {
                $this->markNegative($ip);
                return null;
            }

            $this->clearApiBackoff();
            $fields = $this->clampGeoFields($fields);
            $this->writeCacheOk($ip, $fields);

            return $fields;
        } catch (\Throwable $e) {
            error_log('ip_location: resolve error for ' . $ip . ': ' . $e->getMessage());
            // Do not negative-cache unexpected errors (DB/lock/etc.).

            return null;
        } finally {
            if ($gotLock) {
                $this->releaseLock($lockName);
            }
        }
    }

    /**
     * Backfill pending public IPs (stale/missing geo). Batched; shares budget+lock.
     *
     * Keyset-scans filtered *pending* distinct IPs (same set as admin pending counts)
     * so progress units match. Caps per request: $limit examines (Batch size),
     * $limit warm/API work, and BACKFILL_MAX_SECONDS. Returns more + after_ip +
     * cache_hits for the admin UI loop.
     *
     * @return array{attempted:int,resolved:int,cache_hits:int,api_resolved:int,skipped:int,examined:int,budget_left:int,more:bool,after_ip:string,provider:?string,error?:string}
     */
    public function backfill(int $limit = 50, string $afterIp = ''): array
    {
        $limit = max(1, min(100, $limit));
        $provider = $this->getProvider();
        $afterIp = trim($afterIp);
        if ($afterIp !== '' && ! $this->isValidIpv4($afterIp)) {
            $afterIp = '';
        }

        $out = [
            'attempted' => 0,
            'resolved' => 0,
            'cache_hits' => 0,
            'api_resolved' => 0,
            'skipped' => 0,
            'examined' => 0,
            'budget_left' => $this->budgetRemaining(),
            'more' => false,
            'work_remaining' => false,
            'stop_reason' => null,
            'after_ip' => $afterIp,
            'provider' => $provider,
        ];

        if (! $this->isConfigured()) {
            $out['error'] = 'Provider not configured';
            return $out;
        }

        @set_time_limit(60);

        $deviceTtl = $this->deviceTtlSeconds();
        $staleBefore = time() - $deviceTtl;
        $cacheFreshAfter = time() - ($this->cacheTtlSeconds() + $this->cacheTtlJitterMaxSeconds());
        $budgetBefore = $this->budgetRemaining();
        $startedAt = time();
        $warmDone = 0;
        $workRemaining = false;
        $stopReason = null;
        $reachedEnd = false;
        $examined = 0;
        // Batch size from the admin UI: examine up to $limit pending IPs, then return
        // so the progress bar can tick (cache hits finish fast; API waits then ticks).
        $maxExamine = $limit;
        $chunkSize = min(100, $maxExamine);
        // Exclusive keyset cursor; only advance past IPs we finished (or skipped for good).
        $committed = $afterIp;

        while ($examined < $maxExamine) {
            if ((time() - $startedAt) >= self::BACKFILL_MAX_SECONDS) {
                $workRemaining = true;
                $stopReason = 'time_budget';
                break;
            }

            // Pending-only keyset — same units as device_geo_pending_ips / progress bar.
            $chunk = $this->filteredPendingDistinctIpsAfter(
                $committed,
                $chunkSize,
                $provider,
                $staleBefore,
                $cacheFreshAfter
            );
            if ($chunk === []) {
                $reachedEnd = true;
                break;
            }

            $needsApplySet = array_fill_keys(
                $this->filteredIpsNeedingApply($chunk, $provider, $staleBefore),
                true
            );

            foreach ($chunk as $ip) {
                if ($examined >= $maxExamine) {
                    $workRemaining = true;
                    $stopReason = 'batch_limit';
                    break 2;
                }
                if ((time() - $startedAt) >= self::BACKFILL_MAX_SECONDS) {
                    $workRemaining = true;
                    $stopReason = 'time_budget';
                    break 2;
                }

                $examined++;

                if (! $this->isPublicIpv4($ip)) {
                    $out['skipped']++;
                    $committed = $ip;
                    continue;
                }

                $cached = $this->getFreshCache($ip);
                if ($cached !== null) {
                    if (! isset($needsApplySet[$ip])) {
                        $out['skipped']++;
                        $committed = $ip;
                        continue;
                    }
                    if ($warmDone >= $limit) {
                        // Do not advance past deferred warm work — undo this examine.
                        $examined--;
                        $workRemaining = true;
                        $stopReason = 'batch_limit';
                        break 2;
                    }
                    $this->applyCacheToDevices($ip, $cached, true);
                    $this->recordLookupHit();
                    $warmDone++;
                    $out['cache_hits']++;
                    $out['resolved']++;
                    $committed = $ip;
                    continue;
                }

                if ($this->isNegativeFresh($ip)) {
                    $this->recordLookupHit();
                    $out['skipped']++;
                    $committed = $ip;
                    continue;
                }
                if ($this->isApiBackoffActive()) {
                    $examined--;
                    $workRemaining = true;
                    $stopReason = 'backoff_active';
                    break 2;
                }
                if ($this->budgetRemaining() < 1) {
                    $examined--;
                    $workRemaining = true;
                    $stopReason = 'budget_exhausted';
                    break 2;
                }
                if ($out['attempted'] >= $limit) {
                    // Do not advance past deferred API work — undo this examine.
                    $examined--;
                    $workRemaining = true;
                    $stopReason = 'batch_limit';
                    break 2;
                }
                // Soft wall-clock only (checked above). Do not require worst-case
                // connect+HTTP headroom for the next attempt — that blocked every
                // 2nd call under a short cap. An in-flight resolve may slightly overrun.

                $out['attempted']++;
                $fields = $this->resolve($ip);
                if ($fields !== null) {
                    $out['api_resolved']++;
                    $out['resolved']++;
                    $this->applyCacheToDevices($ip, $fields, true);
                    $committed = $ip;
                    continue;
                }

                // Advance only from this IP's post-resolve state — never a global budget drop
                // (concurrent check-ins can spend budget during a lock miss on this IP).
                $cachedAfter = $this->getFreshCache($ip);
                if ($cachedAfter !== null) {
                    $this->applyCacheToDevices($ip, $cachedAfter, true);
                    // resolve() returned null without a hit; this waiter got the winner's cache.
                    $this->recordLookupHit();
                    $out['cache_hits']++;
                    $out['resolved']++;
                    $committed = $ip;
                    continue;
                }
                if ($this->isNegativeFresh($ip)) {
                    $committed = $ip;
                    continue;
                }

                $workRemaining = true;
                $stopReason = 'deferred';
                break 2;
            }

            if (count($chunk) < $chunkSize) {
                $reachedEnd = true;
                break;
            }
        }

        if ($examined >= $maxExamine && ! $reachedEnd) {
            $workRemaining = true;
            if ($stopReason === null) {
                $stopReason = 'batch_limit';
            }
        }

        $budgetAfter = $this->budgetRemaining();
        $out['budget_left'] = $budgetAfter;
        $out['examined'] = $examined;
        $out['work_remaining'] = $workRemaining;
        $out['stop_reason'] = $workRemaining ? $stopReason : null;
        $madeProgress = $out['resolved'] > 0 || $budgetAfter < $budgetBefore;
        $canContinue = $budgetAfter > 0 && ! $this->isApiBackoffActive();

        // Finished the keyset with deferred work still marked → rescan from the start.
        if ($reachedEnd && $workRemaining && $madeProgress) {
            $out['after_ip'] = '';
            $out['more'] = $canContinue;
            if (! $canContinue && $out['stop_reason'] === null) {
                $out['stop_reason'] = $this->isApiBackoffActive() ? 'backoff_active' : 'budget_exhausted';
            }
        } else {
            $out['after_ip'] = $committed;
            // Keep more true for deferred lock/time/limit work even without progress so
            // the UI can surface a stall/retry instead of a silent "Done".
            $out['more'] = $workRemaining && $canContinue;
            if ($workRemaining && ! $canContinue && ($out['stop_reason'] === null || $out['stop_reason'] === 'deferred')) {
                // Prefer the reason we cannot continue when budget/backoff blocked the loop.
                if ($this->isApiBackoffActive()) {
                    $out['stop_reason'] = 'backoff_active';
                } elseif ($budgetAfter < 1) {
                    $out['stop_reason'] = 'budget_exhausted';
                }
            }
        }

        return $out;
    }

    /**
     * Filtered device rows that still need geo apply (stale / wrong provider / cold cache).
     * Shared by admin pending counts and backfill keyset.
     *
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private function pendingDeviceQuery(?string $provider, int $staleBefore, int $cacheFreshAfter)
    {
        // Device-side stale/wrong provider, OR located public rows whose IP cache is cold
        // (e.g. after wipe). Exclude private N/A rows from the cold-cache clause.
        return Ip_location_model::query()
            ->filter()
            ->whereNotNull('ip_location.ip')
            ->where('ip_location.ip', '<>', '')
            ->where(function ($q) use ($provider, $staleBefore, $cacheFreshAfter) {
                $q->where(function ($q2) use ($provider, $staleBefore) {
                    $q2->whereNull('ip_location.geo_applied_at')
                        ->orWhere('ip_location.geo_applied_at', 0)
                        ->orWhere('ip_location.geo_applied_at', '<', $staleBefore);
                    if ($provider !== null) {
                        $q2->orWhereNull('ip_location.provider')
                            ->orWhere('ip_location.provider', '<>', $provider);
                    }
                });
                if ($provider !== null) {
                    $q->orWhere(function ($q3) use ($provider, $cacheFreshAfter) {
                        $q3->whereNotNull('ip_location.location')
                            ->where('ip_location.location', '<>', '')
                            ->where('ip_location.location', '<>', 'N/A')
                            ->whereNotExists(function ($sub) use ($provider, $cacheFreshAfter) {
                                $sub->selectRaw('1')
                                    ->from('ip_location_geo_cache')
                                    ->whereRaw('TRIM(ip_location_geo_cache.ip) = TRIM(ip_location.ip)')
                                    ->where('ip_location_geo_cache.status', self::STATUS_OK)
                                    ->where('ip_location_geo_cache.provider', $provider)
                                    ->where('ip_location_geo_cache.resolved_at', '>', $cacheFreshAfter);
                            });
                    });
                }
            });
    }

    /**
     * Next chunk of distinct *pending* filtered WAN IPs after $afterIp (exclusive keyset).
     * Uses TRIM so padded DB values cannot stall the cursor.
     *
     * @return list<string>
     */
    private function filteredPendingDistinctIpsAfter(
        string $afterIp,
        int $limit,
        ?string $provider,
        int $staleBefore,
        int $cacheFreshAfter
    ): array {
        $limit = max(1, min(200, $limit));
        $q = $this->pendingDeviceQuery($provider, $staleBefore, $cacheFreshAfter)
            ->selectRaw('TRIM(ip_location.ip) AS ip')
            ->whereRaw("TRIM(ip_location.ip) <> ''");
        if ($afterIp !== '') {
            $q->whereRaw('TRIM(ip_location.ip) > ?', [$afterIp]);
        }

        return $q->distinct()
            ->orderByRaw('TRIM(ip_location.ip)')
            ->limit($limit)
            ->pluck('ip')
            ->map(static function ($ip) {
                return trim((string) $ip);
            })
            ->filter(static function ($ip) {
                return $ip !== '';
            })
            ->values()
            ->all();
    }

    /**
     * Filtered IPs from $ips that still need device geo apply (stale / wrong provider).
     *
     * @param list<string> $ips
     * @return list<string>
     */
    private function filteredIpsNeedingApply(array $ips, ?string $provider, int $staleBefore): array
    {
        if ($ips === [] || $provider === null) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ips), '?'));

        return Ip_location_model::query()
            ->filter()
            ->selectRaw('TRIM(ip_location.ip) AS ip')
            ->whereRaw('TRIM(ip_location.ip) IN (' . $placeholders . ')', $ips)
            ->where(function ($q) use ($provider, $staleBefore) {
                $q->whereNull('ip_location.provider')
                    ->orWhere('ip_location.provider', '<>', $provider)
                    ->orWhereNull('ip_location.geo_applied_at')
                    ->orWhere('ip_location.geo_applied_at', '<', $staleBefore)
                    ->orWhere('ip_location.geo_applied_at', 0);
            })
            ->distinct()
            ->pluck('ip')
            ->map(static function ($ip) {
                return trim((string) $ip);
            })
            ->filter(static function ($ip) {
                return $ip !== '';
            })
            ->values()
            ->all();
    }

    /**
     * Apply resolved geo to ip_location rows currently on this IP.
     *
     * @param bool $respectFilters When true (admin backfill), only update rows
     *                             visible under the session group/archived/active-days filter.
     */
    public function applyCacheToDevices(string $ip, array $fields, bool $respectFilters = false): void
    {
        $provider = $this->getProvider();
        $now = time();
        $update = array_merge($this->clampGeoFields($fields), [
            'provider' => $provider,
            'geo_applied_at' => $now,
        ]);

        if (! $respectFilters) {
            Ip_location_model::whereRaw('TRIM(ip) = ?', [$ip])->update($update);

            return;
        }

        // Join-based update: scope to filtered serials, then update by primary key set.
        // TRIM matches keyset scan so padded legacy rows still receive geo.
        $serials = Ip_location_model::query()
            ->filter()
            ->whereRaw('TRIM(ip_location.ip) = ?', [$ip])
            ->pluck('ip_location.serial_number')
            ->all();
        if ($serials === []) {
            return;
        }

        Ip_location_model::whereRaw('TRIM(ip) = ?', [$ip])
            ->whereIn('serial_number', $serials)
            ->update($update);
    }

    public function rowToGeoFields($row): array
    {
        $out = [];
        foreach (self::GEO_KEYS as $key) {
            $val = is_array($row) ? ($row[$key] ?? null) : ($row->{$key} ?? null);
            $norm = $this->normalizeGeoValue($val);
            $out[$key] = $norm !== null ? $norm : 'N/A';
        }

        return $out;
    }

    /**
     * Deterministic 0–2 day jitter so TTL cliffs do not align.
     * Disabled when cache TTL is 0 (explicit no-cache / test mode).
     */
    private function ttlJitterSeconds(string $ip): int
    {
        if ($this->cacheTtlSeconds() < 1) {
            return 0;
        }

        return (abs(crc32($ip)) % 3) * 86400;
    }

    /** Max jitter used for pending-count / keyset alignment with getFreshCache. */
    private function cacheTtlJitterMaxSeconds(): int
    {
        return $this->cacheTtlSeconds() < 1 ? 0 : self::CACHE_TTL_JITTER_MAX_SECONDS;
    }

    private function markPending(string $ip): void
    {
        Ip_location_geo_cache_model::updateOrCreate(
            ['ip' => $ip],
            [
                'provider' => $this->getProvider(),
                'status' => self::STATUS_PENDING,
                'resolved_at' => time(),
            ]
        );
    }

    private function markNegative(string $ip): void
    {
        Ip_location_geo_cache_model::updateOrCreate(
            ['ip' => $ip],
            [
                'provider' => $this->getProvider(),
                'status' => self::STATUS_NEGATIVE,
                'resolved_at' => time(),
            ]
        );
    }

    private function writeCacheOk(string $ip, array $fields): void
    {
        $data = array_merge($this->clampGeoFields($fields), [
            'ip' => $ip,
            'provider' => $this->getProvider(),
            'resolved_at' => time(),
            'status' => self::STATUS_OK,
        ]);
        Ip_location_geo_cache_model::updateOrCreate(['ip' => $ip], $data);
    }

    /** Clamp geo strings to column-safe length; drop invalid lat/lon. */
    public function clampGeoFields(array $fields): array
    {
        $out = [];
        foreach (self::GEO_KEYS as $key) {
            $val = isset($fields[$key]) ? (string) $fields[$key] : 'N/A';
            if ($key === 'location') {
                $sanitized = $this->sanitizeLocationString($val);
                $out[$key] = $sanitized !== null ? $sanitized : 'N/A';
                continue;
            }
            if (function_exists('mb_substr')) {
                $val = mb_substr($val, 0, 255);
            } else {
                $val = substr($val, 0, 255);
            }
            $out[$key] = $val !== '' ? $val : 'N/A';
        }

        return $out;
    }

    /**
     * Accept plain "lat,lon" decimals within WGS-84 bounds; otherwise null.
     */
    public function sanitizeLocationString(string $value): ?string
    {
        $value = trim($value);
        if ($value === '' || strcasecmp($value, 'N/A') === 0) {
            return null;
        }
        $parts = explode(',', $value, 2);
        if (count($parts) !== 2) {
            return null;
        }
        $lat = trim($parts[0]);
        $lon = trim($parts[1]);
        if (! preg_match('/^-?\d+(\.\d+)?$/', $lat)
            || ! preg_match('/^-?\d+(\.\d+)?$/', $lon)
        ) {
            return null;
        }
        $latF = (float) $lat;
        $lonF = (float) $lon;
        if ($latF < -90.0 || $latF > 90.0 || $lonF < -180.0 || $lonF > 180.0) {
            return null;
        }

        return $lat . ',' . $lon;
    }

    public function allowSerialResolve(string $serial): bool
    {
        return $this->serialResolveUsed($serial) < $this->serialDailyResolveCap();
    }

    /**
     * Atomically consume one per-serial API unit. Returns false if cap reached
     * or the named lock could not be taken on MySQL/MariaDB.
     */
    private function tryConsumeSerialResolve(string $serial): bool
    {
        $property = $this->serialBudgetProperty($serial);
        $cap = $this->serialDailyResolveCap();
        $lockName = 'ip_loc_serial_' . md5($serial . gmdate('Ymd'));
        $gotLock = $this->acquireLock($lockName, 3);
        // Fail closed: without the lock, do not count/spend (avoids overshoot).
        if (! $gotLock && $this->supportsNamedLocks()) {
            return false;
        }
        try {
            $used = $this->serialResolveUsed($serial);
            if ($used >= $cap) {
                return false;
            }
            MrCache::updateOrCreate(
                [
                    'module' => 'ip_location',
                    'property' => $property,
                ],
                [
                    'value' => (string) ($used + 1),
                    'timestamp' => time(),
                ]
            );

            return true;
        } finally {
            if ($gotLock) {
                $this->releaseLock($lockName);
            }
        }
    }

    private function serialBudgetProperty(string $serial): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_-]/', '', $serial);

        return 'serial_resolve_' . gmdate('Ymd') . '_' . $safe;
    }

    private function serialResolveUsed(string $serial): int
    {
        $row = MrCache::where('module', 'ip_location')
            ->where('property', $this->serialBudgetProperty($serial))
            ->first();

        return $row ? (int) $row->value : 0;
    }

    private function fetchFromProvider(string $ip): ?array
    {
        $this->lastFetchCacheNegative = false;
        $provider = $this->getProvider();
        if ($provider === self::PROVIDER_IPINFO) {
            return $this->fetchIpinfo($ip);
        }
        if ($provider === self::PROVIDER_MAXMIND_GEOLITE) {
            return $this->fetchMaxmindGeolite($ip);
        }

        return null;
    }

    /**
     * True when HTTP status is an IP-level miss worth negative-caching.
     * Auth, billing, rate-limit, and server errors must not block retries for an hour.
     */
    private function isIpLevelMissStatus(int $code): bool
    {
        // 401/403 auth; 402 MaxMind INSUFFICIENT_FUNDS; 429 rate limit
        if ($code === 401 || $code === 402 || $code === 403 || $code === 429) {
            return false;
        }
        if ($code >= 500) {
            return false;
        }

        // 404 / other 4xx — treat as no usable geo for this IP.
        return $code < 200 || $code >= 300;
    }

    private function apiBackoffProperty(): string
    {
        return 'api_backoff_until';
    }

    private function isApiBackoffActive(): bool
    {
        $until = $this->apiBackoffUntil();

        return $until !== null && $until > time();
    }

    private function setApiBackoff(): void
    {
        MrCache::updateOrCreate(
            [
                'module' => 'ip_location',
                'property' => $this->apiBackoffProperty(),
            ],
            [
                'value' => (string) (time() + self::TRANSIENT_BACKOFF_SECONDS),
                'timestamp' => time(),
            ]
        );
        error_log(
            'ip_location: transient provider failure — fleet API backoff '
            . self::TRANSIENT_BACKOFF_SECONDS . 's'
        );
    }

    private function clearApiBackoff(): void
    {
        MrCache::where('module', 'ip_location')
            ->where('property', $this->apiBackoffProperty())
            ->delete();
    }

    private function fetchIpinfo(string $ip): ?array
    {
        $token = trim((string) env('IPINFO_TOKEN', ''));
        $client = $this->httpClient();
        try {
            $response = $client->get('https://ipinfo.io/' . rawurlencode($ip), [
                'headers' => [
                    'Accept' => 'application/json',
                    'Authorization' => 'Bearer ' . $token,
                ],
                'http_errors' => false,
                'allow_redirects' => false,
                'timeout' => self::HTTP_TIMEOUT,
            ]);
        } catch (GuzzleException $e) {
            error_log('ip_location: ipinfo request failed: ' . $e->getMessage());
            $this->lastFetchCacheNegative = false;
            return null;
        }

        $code = $response->getStatusCode();
        if ($code === 429 || $code === 401 || $code === 403) {
            error_log('ip_location: ipinfo HTTP ' . $code);
            $this->lastFetchCacheNegative = false;
            return null;
        }
        if ($code < 200 || $code >= 300) {
            error_log('ip_location: ipinfo HTTP ' . $code);
            $this->lastFetchCacheNegative = $this->isIpLevelMissStatus($code);
            return null;
        }

        $data = json_decode((string) $response->getBody(), true);
        if (! is_array($data) || isset($data['error'])) {
            $this->lastFetchCacheNegative = true;
            return null;
        }

        return [
            'hostname' => $this->naOrString($data['hostname'] ?? null),
            'city' => $this->naOrString($data['city'] ?? null),
            'region' => $this->naOrString($data['region'] ?? null),
            'country' => $this->naOrString($data['country'] ?? null),
            'location' => $this->naOrString($data['loc'] ?? null),
            'organization' => $this->naOrString($data['org'] ?? null),
            'postal_code' => $this->naOrString($data['postal'] ?? null),
            'timezone' => $this->naOrString($data['timezone'] ?? null),
        ];
    }

    private function fetchMaxmindGeolite(string $ip): ?array
    {
        $accountId = trim((string) env('MAXMIND_ACCOUNT_ID', ''));
        $licenseKey = trim((string) env('MAXMIND_LICENSE_KEY', ''));
        $client = $this->httpClient();
        try {
            $response = $client->get(
                'https://geolite.info/geoip/v2.1/city/' . rawurlencode($ip),
                [
                    'auth' => [$accountId, $licenseKey],
                    'headers' => ['Accept' => 'application/json'],
                    'http_errors' => false,
                    'allow_redirects' => false,
                    'timeout' => self::HTTP_TIMEOUT,
                ]
            );
        } catch (GuzzleException $e) {
            error_log('ip_location: maxmind request failed: ' . $e->getMessage());
            $this->lastFetchCacheNegative = false;
            return null;
        }

        $code = $response->getStatusCode();
        if ($code === 429 || $code === 401 || $code === 402 || $code === 403) {
            error_log('ip_location: maxmind HTTP ' . $code);
            $this->lastFetchCacheNegative = false;
            return null;
        }
        if ($code < 200 || $code >= 300) {
            error_log('ip_location: maxmind HTTP ' . $code);
            $this->lastFetchCacheNegative = $this->isIpLevelMissStatus($code);
            return null;
        }

        $data = json_decode((string) $response->getBody(), true);
        if (! is_array($data) || isset($data['error'])) {
            $this->lastFetchCacheNegative = true;
            return null;
        }

        $city = '';
        if (isset($data['city']['names']) && is_array($data['city']['names'])) {
            $city = $data['city']['names']['en']
                ?? (string) reset($data['city']['names']);
        }

        $region = '';
        if (! empty($data['subdivisions'][0]['names']) && is_array($data['subdivisions'][0]['names'])) {
            $names = $data['subdivisions'][0]['names'];
            $region = $names['en'] ?? (string) reset($names);
        }

        $country = '';
        if (! empty($data['country']['iso_code'])) {
            $country = (string) $data['country']['iso_code'];
        }

        $location = '';
        if (isset($data['location']['latitude'], $data['location']['longitude'])
            && $data['location']['latitude'] !== null
            && $data['location']['longitude'] !== null
        ) {
            $location = $data['location']['latitude'] . ',' . $data['location']['longitude'];
        }

        $postal = '';
        if (! empty($data['postal']['code'])) {
            $postal = (string) $data['postal']['code'];
        }

        $timezone = '';
        if (! empty($data['location']['time_zone'])) {
            $timezone = (string) $data['location']['time_zone'];
        }

        $organization = '';
        $traits = isset($data['traits']) && is_array($data['traits']) ? $data['traits'] : [];
        $asn = $traits['autonomous_system_number'] ?? null;
        $org = $traits['organization'] ?? ($traits['isp'] ?? null);
        if ($asn !== null && $org) {
            $organization = 'AS' . $asn . ' ' . $org;
        } elseif ($org) {
            $organization = (string) $org;
        } elseif ($asn !== null) {
            $organization = 'AS' . $asn;
        }

        return [
            'hostname' => 'N/A',
            'city' => $this->naOrString($city),
            'region' => $this->naOrString($region),
            'country' => $this->naOrString($country),
            'location' => $this->naOrString($location),
            'organization' => $this->naOrString($organization),
            'postal_code' => $this->naOrString($postal),
            'timezone' => $this->naOrString($timezone),
        ];
    }

    private function naOrString($value): string
    {
        $norm = $this->normalizeGeoValue($value);

        return $norm !== null ? $norm : 'N/A';
    }

    private function httpClient(): Client
    {
        if ($this->http instanceof Client) {
            return $this->http;
        }
        $this->http = new Client([
            'connect_timeout' => self::HTTP_CONNECT_TIMEOUT,
            'timeout' => self::HTTP_TIMEOUT,
        ]);

        return $this->http;
    }

    private function budgetProperty(): string
    {
        return 'api_budget_' . gmdate('Ymd');
    }

    /** UTC-day lookup counters (Cloudflare-style hit / miss). */
    private function lookupStatProperty(string $kind): string
    {
        return 'lookup_' . $kind . '_' . gmdate('Ymd');
    }

    private function lookupStatCount(string $kind): int
    {
        try {
            $row = MrCache::where('module', 'ip_location')
                ->where('property', $this->lookupStatProperty($kind))
                ->first();

            return $row ? (int) $row->value : 0;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    private function recordLookupHit(): void
    {
        $this->incrementLookupStat('hit');
    }

    private function recordLookupMiss(): void
    {
        $this->incrementLookupStat('miss');
    }

    private function incrementLookupStat(string $kind): void
    {
        $property = $this->lookupStatProperty($kind);
        try {
            $row = MrCache::where('module', 'ip_location')
                ->where('property', $property)
                ->first();
            $next = ($row ? (int) $row->value : 0) + 1;
            MrCache::updateOrCreate(
                [
                    'module' => 'ip_location',
                    'property' => $property,
                ],
                [
                    'value' => (string) $next,
                    'timestamp' => time(),
                ]
            );
        } catch (\Throwable $e) {
            // Stats must never break resolve / backfill.
        }
    }

    public function budgetRemaining(): int
    {
        $used = $this->budgetUsed();

        return max(0, $this->dailyBudget() - $used);
    }

    private function budgetUsed(): int
    {
        $row = MrCache::where('module', 'ip_location')
            ->where('property', $this->budgetProperty())
            ->first();

        return $row ? (int) $row->value : 0;
    }

    /**
     * Atomically consume one API unit. Returns false if budget exhausted.
     */
    private function consumeBudget(): bool
    {
        $property = $this->budgetProperty();
        $budget = $this->dailyBudget();
        $lockName = 'ip_loc_budget_' . gmdate('Ymd');
        $gotLock = $this->acquireLock($lockName, 3);
        // Fail closed: without the lock, do not spend API (avoids overshooting MaxMind 1k/day).
        if (! $gotLock && $this->supportsNamedLocks()) {
            return false;
        }
        try {
            $used = $this->budgetUsed();
            if ($used >= $budget) {
                return false;
            }
            MrCache::updateOrCreate(
                [
                    'module' => 'ip_location',
                    'property' => $property,
                ],
                [
                    'value' => (string) ($used + 1),
                    'timestamp' => time(),
                ]
            );

            return true;
        } finally {
            if ($gotLock) {
                $this->releaseLock($lockName);
            }
        }
    }

    private function supportsNamedLocks(): bool
    {
        try {
            $driver = Ip_location_geo_cache_model::resolveConnection()->getDriverName();

            return $driver === 'mysql' || $driver === 'mariadb';
        } catch (\Throwable $e) {
            return false;
        }
    }

    private function acquireLock(string $name, int $timeout = self::LOCK_WAIT_SECONDS): bool
    {
        $driver = null;
        try {
            $conn = Ip_location_geo_cache_model::resolveConnection();
            $driver = $conn->getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                $row = $conn->selectOne('SELECT GET_LOCK(?, ?) AS locked', [$name, $timeout]);
                if (is_object($row)) {
                    return (int) ($row->locked ?? 0) === 1;
                }
                if (is_array($row)) {
                    return (int) ($row['locked'] ?? 0) === 1;
                }

                return false;
            }
        } catch (\Throwable $e) {
            error_log('ip_location: GET_LOCK failed: ' . $e->getMessage());
            // MySQL/MariaDB: fail closed. SQLite / non-lock drivers: proceed.
            if ($driver === 'mysql' || $driver === 'mariadb' || $this->supportsNamedLocks()) {
                return false;
            }
        }

        return true;
    }

    private function releaseLock(string $name): void
    {
        try {
            $conn = Ip_location_geo_cache_model::resolveConnection();
            $driver = $conn->getDriverName();
            if ($driver === 'mysql' || $driver === 'mariadb') {
                $conn->selectOne('SELECT RELEASE_LOCK(?) AS released', [$name]);
            }
        } catch (\Throwable $e) {
            // ignore
        }
    }
}
