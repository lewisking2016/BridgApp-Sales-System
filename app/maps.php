<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

/** Output Google Maps assets once per page (uses Google Maps JS API when key is configured). */
function ui_map_assets(): void
{
    static $loaded = false;
    if ($loaded) return;
    $loaded = true;

    $gkey = google_maps_api_key();
    if ($gkey !== '') {
        echo '<script>window.BA_GMAPS_KEY_SET = true;</script>' . "\n";
        echo '<script src="https://maps.googleapis.com/maps/api/js?key=' . rawurlencode($gkey) . '"></script>' . "\n";
    } else {
        echo '<script>window.BA_GMAPS_KEY_SET = false;</script>' . "\n";
    }
    echo '<script src="/assets/js/bridgapp-maps.js"></script>' . "\n";
}

/** Styled rounded Google Maps container. */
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

/** Short human note showing Google Maps configuration status. */
function ui_map_provider_note(): string
{
    return google_maps_api_key() !== ''
        ? 'Google Maps JS API active (live geocoding & route polylines)'
        : 'Google Maps embed preview — paste your Google Maps API key in Settings for live address lookup & multi-pin route lines';
}
