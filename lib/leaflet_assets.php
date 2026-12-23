<?php

/**
 * Leaflet asset URLs for map views.
 *
 * Prefer site-local public/assets/leaflet (optional operator install).
 * Otherwise use jsDelivr CDN so stock MunkiReport 5.x works without core patches.
 *
 * @return array{css:string,cluster_css:string,cluster_default_css:string,js:string,cluster_js:string,heat_js:string,image_path:string,from_cdn:bool}
 */
function ip_location_leaflet_assets()
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $localJs = rtrim((string) PUBLIC_ROOT, '/') . '/assets/leaflet/leaflet.js';
    if (is_file($localJs)) {
        $base = conf('subdirectory') . 'assets/leaflet/';
        $cached = [
            'css' => $base . 'leaflet.css',
            'cluster_css' => $base . 'MarkerCluster.css',
            'cluster_default_css' => $base . 'MarkerCluster.Default.css',
            'js' => $base . 'leaflet.js',
            'cluster_js' => $base . 'leaflet.markercluster.js',
            'heat_js' => $base . 'leaflet-heat.js',
            'image_path' => $base . 'images/',
            'from_cdn' => false,
        ];
        return $cached;
    }

    // Pinned CDN builds — same major features as the optional local copy.
    $cached = [
        'css' => 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.css',
        'cluster_css' => 'https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.css',
        'cluster_default_css' => 'https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/MarkerCluster.Default.css',
        'js' => 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/leaflet.js',
        'cluster_js' => 'https://cdn.jsdelivr.net/npm/leaflet.markercluster@1.5.3/dist/leaflet.markercluster.js',
        'heat_js' => 'https://cdn.jsdelivr.net/npm/leaflet.heat@0.2.0/dist/leaflet-heat.js',
        'image_path' => 'https://cdn.jsdelivr.net/npm/leaflet@1.9.4/dist/images/',
        'from_cdn' => true,
    ];
    return $cached;
}
