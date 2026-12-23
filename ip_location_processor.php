<?php

use munkireport\processors\Processor;

require_once __DIR__ . '/lib/Ip_location_resolver.php';

class Ip_location_processor extends Processor
{
    public function run($data)
    {
        try {
            $this->process($data);
        } catch (\Throwable $e) {
            error_log('ip_location processor error for ' . $this->serial_number . ': ' . $e->getMessage());
        }

        return $this;
    }

    private function process($data): void
    {
        $parsed = $this->parsePayload((string) $data);
        $clientIp = isset($parsed['ip']) ? trim((string) $parsed['ip']) : '';

        $resolver = new Ip_location_resolver();
        $existing = Ip_location_model::where('serial_number', $this->serial_number)->first();

        // Invalid / missing IP: keep prior row untouched; never insert garbage
        if ($clientIp === '' || ! $resolver->isValidIpv4($clientIp)) {
            return;
        }

        // Client-discovered WAN is the geo source of truth (egress the Mac measured).
        // Log when the check-in peer differs — do not overwrite (VPN/split path, or
        // a mis-restored proxy hop, must not relocate the pin).
        if (function_exists('getRemoteAddress')) {
            $remote = trim((string) getRemoteAddress());
            if ($resolver->isPublicIpv4($remote) && $remote !== $clientIp) {
                error_log(
                    'ip_location: client WAN ' . $clientIp
                    . ' differs from remote ' . $remote
                    . ' (serial ' . $this->serial_number . '); keeping client WAN'
                );
            }
        }

        $configured = $resolver->isConfigured();
        if (! $configured) {
            $provider = $resolver->getProvider();
            if ($provider === null) {
                $resolver->logMisconfigOnce('IP_LOCATION_PROVIDER unset or invalid (need ipinfo|maxmind-geolite)');
            } else {
                $resolver->logMisconfigOnce('credentials missing for provider ' . $provider);
            }
            $this->storeFatClientFallback($parsed, $clientIp, $existing, $resolver);

            return;
        }

        // Private / reserved: store IP, clear public geo, no API
        if (! $resolver->isPublicIpv4($clientIp)) {
            $this->storePrivateIp($clientIp, $existing, $resolver);

            return;
        }

        $provider = $resolver->getProvider();
        $now = time();
        $ipChanged = ! $existing || (string) $existing->ip !== $clientIp;
        $providerChanged = $existing && (string) ($existing->provider ?? '') !== (string) $provider;

        $existingFields = $existing ? $resolver->rowToGeoFields($existing) : [];
        $geoPresent = $existing && $resolver->hasUsableGeo($existingFields);
        $geoAppliedAt = $existing ? (int) ($existing->geo_applied_at ?? 0) : 0;
        $deviceFresh = $geoAppliedAt > 0
            && (time() - $geoAppliedAt) <= $resolver->deviceTtlSeconds();
        // Also require a warm IP cache so a shorter cache TTL cannot leave device rows stuck
        $cacheWarm = $resolver->getFreshCache($clientIp) !== null;

        // Skip when same IP + provider + usable geo + device TTL OK + cache still warm
        if (! $ipChanged && ! $providerChanged && $geoPresent && $deviceFresh && $cacheWarm) {
            return;
        }

        // Prefer warm cache apply (no API) when device TTL expired but IP cache is fresh
        if ($cacheWarm && ! $ipChanged && ! $providerChanged) {
            $fields = $resolver->getFreshCache($clientIp);
        } else {
            $fields = $resolver->resolve($clientIp, $this->serial_number);
        }

        $update = ['ip' => $clientIp];
        if ($ipChanged) {
            $update['last_update'] = $now;
        }

        if ($fields !== null) {
            $update = array_merge($update, $fields, [
                'provider' => $provider,
                'geo_applied_at' => $now,
            ]);
        } elseif ($ipChanged) {
            // New IP but resolve failed: persist IP + Last IP Change, clear stale city from
            // the previous WAN, and zero geo_applied_at so the next check-in retries
            // (do not leave skippable old geo under device TTL).
            $update = array_merge($update, $resolver->emptyGeoFields(), [
                'provider' => $provider,
                'geo_applied_at' => 0,
            ]);
        } else {
            // Same IP, refresh failed — keep existing geo untouched
            return;
        }

        Ip_location_model::updateOrCreate(
            ['serial_number' => $this->serial_number],
            $update
        );
    }

    private function storePrivateIp(string $clientIp, $existing, Ip_location_resolver $resolver): void
    {
        $now = time();
        $ipChanged = ! $existing || (string) $existing->ip !== $clientIp;
        $update = array_merge(
            ['ip' => $clientIp],
            $resolver->emptyGeoFields(),
            [
                'provider' => $resolver->getProvider(),
                'geo_applied_at' => $now,
            ]
        );
        if ($ipChanged) {
            $update['last_update'] = $now;
        }

        Ip_location_model::updateOrCreate(
            ['serial_number' => $this->serial_number],
            $update
        );
    }

    /**
     * When server provider/creds missing: IP-only by default.
     * Opt-in fat client geo with IP_LOCATION_ALLOW_CLIENT_GEO=true (transition only).
     *
     * Read as a string then FILTER_VALIDATE_BOOLEAN — this app's env() with a
     * boolean default only accepts TRUE/1, so README lowercase true would never enable.
     */
    private function storeFatClientFallback(array $parsed, string $clientIp, $existing, Ip_location_resolver $resolver): void
    {
        $now = time();
        $ipChanged = ! $existing || (string) $existing->ip !== $clientIp;
        $allowClientGeo = filter_var(
            (string) env('IP_LOCATION_ALLOW_CLIENT_GEO', ''),
            FILTER_VALIDATE_BOOLEAN
        );

        $update = ['ip' => $clientIp];
        if ($ipChanged) {
            $update['last_update'] = isset($parsed['last_update']) && ctype_digit((string) $parsed['last_update'])
                ? (int) $parsed['last_update']
                : $now;
        }

        if (! $allowClientGeo) {
            // Fail closed: never treat untrusted client geo as source of truth.
            // On IP change, clear stale city/location so the map does not show the old WAN.
            if ($ipChanged) {
                $update = array_merge($update, $resolver->emptyGeoFields(), [
                    'provider' => null,
                    'geo_applied_at' => 0,
                ]);
            }
            Ip_location_model::updateOrCreate(
                ['serial_number' => $this->serial_number],
                $update
            );
            return;
        }

        $geoKeys = [
            'hostname', 'city', 'region', 'country', 'location',
            'organization', 'postal_code', 'timezone',
        ];
        $rawGeo = [];
        $hasClientGeo = false;
        foreach ($geoKeys as $key) {
            if (! array_key_exists($key, $parsed)) {
                continue;
            }
            $val = trim((string) $parsed[$key]);
            if ($val !== '' && strcasecmp($val, 'N/A') !== 0) {
                $hasClientGeo = true;
            }
            $rawGeo[$key] = $val !== '' ? $val : 'N/A';
        }

        if ($hasClientGeo) {
            // Clamp only keys the client sent — do not blank omitted fields with N/A.
            $clamped = $resolver->clampGeoFields($rawGeo);
            foreach (array_keys($rawGeo) as $key) {
                $update[$key] = $clamped[$key] ?? 'N/A';
            }
            $update['geo_applied_at'] = $now;
        } else {
            // Thin payload: update IP; on IP change clear stale geo (same as fail-closed).
            $update = ['ip' => $clientIp];
            if ($ipChanged) {
                $update['last_update'] = $now;
                $update = array_merge($update, $resolver->emptyGeoFields(), [
                    'provider' => null,
                    'geo_applied_at' => 0,
                ]);
            }
        }

        Ip_location_model::updateOrCreate(
            ['serial_number' => $this->serial_number],
            $update
        );
    }

    private function parsePayload(string $data): array
    {
        $out = [];
        $sep = ' = ';
        foreach (explode(PHP_EOL, $data) as $line) {
            if ($line === '') {
                continue;
            }
            $parts = explode($sep, $line, 2);
            if (count($parts) === 2) {
                $out[trim($parts[0])] = $parts[1];
            }
        }

        return $out;
    }
}
