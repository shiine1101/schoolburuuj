<?php
// Mapping provider configuration.
// Add GOOGLE_MAPS_API_KEY as a server environment variable, or create
// config/maps.local.php returning ['GOOGLE_MAPS_API_KEY' => 'your-key'].
// Required Google APIs for full tracking tools: Maps JavaScript API, Places API, and Drawing Library.

$localMapConfig = [];
$localMapConfigPath = __DIR__ . '/maps.local.php';
if (file_exists($localMapConfigPath)) {
    $loadedLocalMapConfig = require $localMapConfigPath;
    if (is_array($loadedLocalMapConfig)) {
        $localMapConfig = $loadedLocalMapConfig;
    }
}

$googleMapsApiKey = $localMapConfig['GOOGLE_MAPS_API_KEY'] ?? getenv('GOOGLE_MAPS_API_KEY');
if (!$googleMapsApiKey) {
    $googleMapsApiKey = '';
}

if (!defined('GOOGLE_MAPS_API_KEY')) {
    define('GOOGLE_MAPS_API_KEY', $googleMapsApiKey);
}

if (!defined('SCHOOL_NAME')) {
    define('SCHOOL_NAME', 'Buruuj Technical School');
}

if (!defined('SCHOOL_LATITUDE')) {
    define('SCHOOL_LATITUDE', 2.0590393);
}

if (!defined('SCHOOL_LONGITUDE')) {
    define('SCHOOL_LONGITUDE', 45.2358128);
}
?>
