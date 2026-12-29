<?php

require_once __DIR__ . '/lib/Ip_location_resolver.php';

/**
 * ip_location class
 *
 * @package munkireport
 * @author
 **/
class Ip_location_controller extends Module_controller
{
    function __construct()
    {
        // Store module path
        $this->module_path = dirname(__FILE__);
    }

    /**
     * Admin UI page (Admin → IP Location).
     */
    public function admin()
    {
        if (! $this->authorized('global')) {
            jsonError('You need to be admin', 403);
        }

        $obj = new View();
        $obj->view('ip_location_admin', [], $this->module_path . '/views/');
    }

    /**
     * Admin status JSON: provider, budget, cache/device counts (no secrets).
     */
    public function get_admin_data()
    {
        if (! $this->authorized('global')) {
            jsonView(['error' => 'Unauthorized'], 403);
            return;
        }

        $resolver = new Ip_location_resolver();
        jsonView($resolver->getAdminStatus());
    }

    /**
     * Admin: resolve a batch of distinct IPs missing/stale in the geo cache.
     * Shares daily budget + per-IP lock with the processor. POST; optional limit (1–100, default 50).
     */
    public function backfill_geo()
    {
        if (! $this->authorized('global')) {
            // Pass 403 explicitly — jsonView only rewrites 200→400 when error is set.
            jsonView(['error' => 'Unauthorized'], 403);
            return;
        }
        require_post();

        $limit = 50;
        if (isset($_POST['limit'])) {
            $limit = (int) $_POST['limit'];
        } elseif (isset($_GET['limit'])) {
            // Accept query limit only after POST gate (CSRF already enforced).
            $limit = (int) $_GET['limit'];
        }

        $afterIp = '';
        if (isset($_POST['after_ip'])) {
            $afterIp = trim((string) $_POST['after_ip']);
        }

        $resolver = new Ip_location_resolver();
        jsonView($resolver->backfill($limit, $afterIp));
    }

    /**
     * Admin: clear fleet transient API backoff (POST).
     */
    public function clear_backoff()
    {
        if (! $this->authorized('global')) {
            jsonView(['error' => 'Unauthorized'], 403);
            return;
        }
        require_post();

        $resolver = new Ip_location_resolver();
        $resolver->clearBackoffAdmin();
        jsonView(['ok' => true, 'status' => $resolver->getAdminStatus()]);
    }

    /**
     * Admin: delete negative geo-cache rows for the current provider (POST).
     */
    public function clear_negative_cache()
    {
        if (! $this->authorized('global')) {
            jsonView(['error' => 'Unauthorized'], 403);
            return;
        }
        require_post();

        $resolver = new Ip_location_resolver();
        $result = $resolver->clearNegativeCacheAdmin(true);
        if (empty($result['ok'])) {
            jsonView(['error' => $result['error'] ?? 'Clear failed'], 503);
            return;
        }
        jsonView([
            'ok' => true,
            'deleted' => $result['deleted'],
            'status' => $resolver->getAdminStatus(),
        ]);
    }

    /**
     * Admin: delete all IP geo-cache rows (POST). Server-wide; device rows kept.
     */
    public function clear_geo_cache()
    {
        if (! $this->authorized('global')) {
            jsonView(['error' => 'Unauthorized'], 403);
            return;
        }
        require_post();

        $resolver = new Ip_location_resolver();
        $result = $resolver->clearGeoCacheAdmin();
        if (empty($result['ok'])) {
            jsonView(['error' => $result['error'] ?? 'Clear failed'], 503);
            return;
        }
        jsonView([
            'ok' => true,
            'deleted' => $result['deleted'],
            'status' => $resolver->getAdminStatus(),
        ]);
    }
	
    /**
     * Get ip_location information for serial_number
     *
     * @param string $serial serial number
     **/
    public function get_data($serial_number = '')
    {
        $result = Ip_location_model::select('ip_location.*')
        ->whereSerialNumber($serial_number)
        ->filter()
        ->limit(1)
        ->first();
        if ($result) {
            jsonView($result->toArray());
        } else {
            jsonView([]);
        }
    }

    public function get_list($column = '')
    {
        try {
            // Sanitize input
            $column = preg_replace("/[^A-Za-z0-9_\-]+/", '', $column);
            
            // Whitelist allowed columns to prevent column injection
            $allowed_columns = [
                'ip', 'hostname', 'city', 'region', 'country', 'location',
                'organization', 'postal_code', 'timezone'
            ];
            
            if (!in_array($column, $allowed_columns)) {
                jsonView([]);
                return;
            }
            
            // Use the model with filter() like other working controllers
            jsonView(
                Ip_location_model::selectRaw("$column AS label, count(*) AS count")
                    ->whereNotNull($column)
                    ->where($column, '<>', '')
                    ->where($column, '<>', 'N/A')
                    ->filter()
                    ->groupBy($column)
                    ->orderBy('count', 'desc')
                    ->limit(10)
                    ->get()
                    ->toArray()
            );
        } catch (Exception $e) {
            error_log('ip_location get_list: ' . $e->getMessage());
            jsonView([['label' => 'Error', 'count' => 0]]);
        }
    }

    /**
     * Fleet map markers from ipinfo loc ("lat,lon") for the Leaflet report widget.
     * Includes resolved machine img_url so the widget does not N+1 get_map_icon.
     **/
    public function get_map_data()
    {
        $select = [
            'ip_location.serial_number',
            'ip_location.location',
            'ip_location.city',
            'ip_location.region',
            'ip_location.country',
            'ip_location.ip',
            'ip_location.organization',
            'ip_location.timezone',
            'machine.computer_name',
            'machine.img_url',
            'machine.machine_model',
            'machine.machine_name',
            'machine.machine_desc',
            'reportdata.long_username',
            'reportdata.console_user',
        ];

        $hasIbridgeColor = $this->mapHasIbridgeColor();
        if ($hasIbridgeColor) {
            $select[] = 'ibridge.device_color';
        }

        $query = Ip_location_model::select($select)
            ->leftJoin('machine', 'machine.serial_number', '=', 'ip_location.serial_number')
            ->whereNotNull('ip_location.location')
            ->where('ip_location.location', '<>', '')
            ->where('ip_location.location', '<>', 'N/A');

        if ($hasIbridgeColor) {
            $query->leftJoin('ibridge', 'ibridge.serial_number', '=', 'ip_location.serial_number');
        }

        $rows = $query->filter()->get();

        $out = [];
        foreach ($rows as $row) {
            $parts = explode(',', (string) $row->location, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $lat = trim($parts[0]);
            $lon = trim($parts[1]);
            // Plain decimal only (reject scientific notation); WGS-84 bounds.
            if (! preg_match('/^-?\d+(\.\d+)?$/', $lat)
                || ! preg_match('/^-?\d+(\.\d+)?$/', $lon)) {
                continue;
            }
            $latF = (float) $lat;
            $lonF = (float) $lon;
            if ($latF < -90.0 || $latF > 90.0 || $lonF < -180.0 || $lonF > 180.0) {
                continue;
            }
            $username = trim((string) ($row->long_username ?: $row->console_user ?: ''));
            $timezone = trim((string) ($row->timezone ?? ''));
            if ($timezone === '' || strcasecmp($timezone, 'N/A') === 0
                || ! preg_match('/^[A-Za-z0-9_+\-\/]+$/', $timezone)) {
                $timezone = null;
            }
            $out[] = [
                'serial_number' => $row->serial_number,
                'computer_name' => $row->computer_name ?: $row->serial_number,
                'username' => $username,
                'latitude' => $latF,
                'longitude' => $lonF,
                'city' => $row->city,
                'region' => $row->region,
                'country' => $row->country,
                'ip' => $row->ip,
                'organization' => $row->organization,
                'timezone' => $timezone,
                'img_url' => $this->mapMachineIconUrl($row),
            ];
        }

        jsonView($out);
    }

    /**
     * Machine icon for one map popup (fallback when map data had no URL).
     **/
    public function get_map_icon($serial_number = '')
    {
        $serial_number = trim((string) $serial_number);
        if ($serial_number === '' || ! preg_match('/^[A-Za-z0-9_-]+$/', $serial_number)) {
            jsonView(['img_url' => '']);
            return;
        }
        // Stock MR 5.x has authorized_for_serial(); require_authorized_serial() is optional.
        if (function_exists('require_authorized_serial')) {
            require_authorized_serial($serial_number);
        } elseif (! authorized_for_serial($serial_number)) {
            jsonView(['error' => 'Not authorized'], 403);
            return;
        }

        $select = [
            'ip_location.serial_number',
            'machine.img_url',
            'machine.machine_model',
            'machine.machine_name',
            'machine.machine_desc',
        ];

        $hasIbridgeColor = $this->mapHasIbridgeColor();
        if ($hasIbridgeColor) {
            $select[] = 'ibridge.device_color';
        }

        $query = Ip_location_model::select($select)
            ->leftJoin('machine', 'machine.serial_number', '=', 'ip_location.serial_number')
            ->where('ip_location.serial_number', $serial_number);

        if ($hasIbridgeColor) {
            $query->leftJoin('ibridge', 'ibridge.serial_number', '=', 'ip_location.serial_number');
        }

        $row = $query->filter()->first();
        jsonView([
            'img_url' => $row ? $this->mapMachineIconUrl($row) : '',
        ]);
    }

    /**
     * Whether ibridge.device_color is available for color Find My icons.
     **/
    private function mapHasIbridgeColor()
    {
        static $cached = null;
        if ($cached !== null) {
            return $cached;
        }
        try {
            $schema = Ip_location_model::resolveConnection()->getSchemaBuilder();
            $cached = $schema->hasTable('ibridge')
                && $schema->hasColumn('ibridge', 'device_color');
        } catch (\Throwable $e) {
            $cached = false;
        }
        return $cached;
    }

    /**
     * Same icon preference order as Summary (machine_detail_widget1), without
     * Apple KB HTTP lookups (too slow for a fleet map).
     **/
    private function mapMachineIconUrl($row)
    {
        static $helperLoaded = false;
        if (! $helperLoaded) {
            $helper = APP_ROOT . 'vendor/munkireport/machine/helpers/model_lookup_helper.php';
            if (is_readable($helper)) {
                require_once $helper;
            }
            $helperLoaded = true;
        }

        $serial = (string) ($row->serial_number ?? '');
        $stored = trim((string) ($row->img_url ?? ''));
        $machineModel = (string) ($row->machine_model ?? '');
        $machineName = (string) ($row->machine_name ?? '');
        $machineDesc = (string) ($row->machine_desc ?? '');
        $deviceColor = trim((string) ($row->device_color ?? ''));

        if (function_exists('machine_is_virtual')
            && machine_is_virtual($serial, $row)
            && function_exists('machine_virtual_icon_url')) {
            return machine_virtual_icon_url();
        }

        $skipColor = ($machineDesc !== '' && strpos($machineDesc, 'iMac Pro') !== false)
            || $machineModel === 'iMac20,1'
            || $machineModel === 'iMac20,2';

        if ($deviceColor !== '' && $machineDesc !== '' && $machineModel !== '' && ! $skipColor) {
            $colorUrl = strtolower(str_replace(' ', '', $deviceColor));
            if ($colorUrl === 'starlight' && $machineModel === 'Mac14,2') {
                $colorUrl = 'silver';
            }
            if ($colorUrl === 'pink') {
                $colorUrl = 'red';
            }

            $modelName = str_replace(' ', '', explode(' (', $machineDesc)[0]);
            // Path segments used in URLs and is_file() — keep safe chars only.
            $modelName = preg_replace('/[^A-Za-z0-9._-]/', '', $modelName);
            $colorUrl = preg_replace('/[^A-Za-z0-9._-]/', '', $colorUrl);
            if ($modelName !== ''
                && $colorUrl !== ''
                && preg_match('/^[A-Za-z0-9,]+$/', $machineModel)) {
                $cacheEnabled = env('IMAGE_CACHE', null);
                if ($cacheEnabled === null) {
                    $cacheEnabled = conf('image_cache', false);
                }
                if (is_string($cacheEnabled)) {
                    $cacheEnabled = in_array(strtolower($cacheEnabled), ['1', 'true', 'yes', 'on'], true);
                }

                $cacheRel = $modelName . '/' . $machineModel . '-' . $colorUrl . '/online-infobox__2x.png';
                $cacheFile = rtrim(PUBLIC_ROOT, '/') . '/apple_img_cache/' . $cacheRel;
                static $cacheFileExists = [];
                if (! isset($cacheFileExists[$cacheFile])) {
                    $cacheFileExists[$cacheFile] = is_file($cacheFile);
                }
                if ($cacheEnabled && $cacheFileExists[$cacheFile]) {
                    return rtrim(url(), '/') . '/apple_img_cache/'
                        . $modelName . '/' . str_replace(',', '%2C', $machineModel) . '-' . $colorUrl
                        . '/online-infobox__2x.png';
                }
            }
        }

        // Prefer non-color Find My (Summary default) over stored KB/product URLs.
        $folder = str_replace(' ', '', $machineName);
        if ($machineModel === 'iMacPro1,1') {
            $folder = 'iMac';
        }
        if ($folder !== '' && $machineModel !== ''
            && preg_match('/^[A-Za-z0-9]+$/', $folder)
            && preg_match('/^[A-Za-z0-9,]+$/', $machineModel)) {
            return 'https://statici.icloud.com/fmipmobile/deviceImages-9.0/'
                . rawurlencode($folder) . '/'
                . rawurlencode($machineModel)
                . '/online-infobox__2x.png';
        }

        if ($stored !== ''
            && ! preg_match('#/[A-Za-z0-9,%]+-[a-z]+/online-infobox__2x\.png#i', $stored)
            && (
                preg_match('#^https://statici\.icloud\.com/#i', $stored)
                || preg_match('#^https://km\.support\.apple\.com/#i', $stored)
                || preg_match('#/(?:assets/images/virtual_machine\.(?:svg|png)|module/machine/asset/virtual_machine\.png)$#i', $stored)
            )
        ) {
            return $stored;
        }

        return '';
    }
} 