<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Output map library assets once per page (Google Maps if key set, else Leaflet/OSM fallback). */
function ui_map_assets(): void
{
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;

    $gkey = google_maps_api_key();
    if ($gkey !== '') {
        echo '<script>window.BA_MAP_PROVIDER = "google";</script>' . "\n";
        echo '<script src="https://maps.googleapis.com/maps/api/js?key=' . rawurlencode($gkey) . '"></script>' . "\n";
    } else {
        echo '<script>window.BA_MAP_PROVIDER = "osm";</script>' . "\n";
        echo '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" crossorigin="">' . "\n";
        echo '<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" crossorigin=""></script>' . "\n";
    }
    echo '<script src="/assets/js/bridgapp-maps.js"></script>' . "\n";
}

/** Styled rounded map container. */
function ui_map_canvas(string $id, int $height = 240): string
{
    return '<div id="' . e($id) . '" class="ba-map-canvas" style="width:100%;height:' . $height . 'px;border-radius:14px;border:1px solid var(--border);background:var(--paper-100);overflow:hidden;position:relative;"></div>';
}

/** Direct Google Maps link for opening coordinates on mobile/desktop. */
function ui_gmaps_link(float|string|null $lat, float|string|null $lng, string $label = 'Open in Google Maps ↗'): string
{
    if ($lat === null || $lng === null || $lat === '' || $lng === '') return '';
    $url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($lat . ',' . $lng);
    return '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer" class="ba-btn ba-btn--secondary ba-btn--sm">' . e($label) . '</a>';
}

/** Short human badge showing which map engine is active. */
function ui_map_provider_note(): string
{
    return google_maps_api_key() !== ''
        ? 'Google Maps active'
        : 'Map preview via OpenStreetMap (add Google Maps API key in Settings to switch)';
}
