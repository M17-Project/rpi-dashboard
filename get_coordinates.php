<?php
header('Content-Type: application/json');
include 'functions.php';

$metric = ($config['unit_system'] === 'metric');
$oldest = time() - $config['map_marker_ttl'] * 60;

// Latest position per call sign. The log is read from the end until its
// entries are older than the marker TTL, so a pin stays as long as the TTL
// says however busy the log is. The byte limit keeps a huge log from stalling
// the request: positions older than that are not shown.
$locations = [];
$n = 0;

foreach (reverseLines($config['gateway_log_file'], 4 * 1024 * 1024) as $line) {
    // Only GNSS lines are decoded; for the others the time is checked now
    // and then, which is enough to stop near the TTL
    $gnss = strpos($line, '"GNSS"') !== false;
    if (!$gnss && ++$n % 200 !== 0) continue;
    $e = json_decode($line, true);
    if (!is_array($e) || !isset($e['time'])) continue;
    $dt = logTime($e['time']);
    if (!$dt) continue;
    if ($dt->getTimestamp() < $oldest) break;

    if (($e['subtype'] ?? '') !== 'GNSS' || !isset($e['src'], $e['latitude'], $e['longitude'])) continue;
    if (!is_numeric($e['latitude']) || !is_numeric($e['longitude'])) continue;

    $call = trim((string)$e['src']);
    // Reading backwards, the first position of a call sign is its latest
    if (isset($locations[$call])) continue;
    $base = preg_replace('/[^A-Za-z0-9].*$/', '', $call);

    // Label shown when a pin is clicked. Everything from the log is escaped.
    $label = '<b><a href="https://www.qrz.com/db/' . h(rawurlencode($base)) . '" target="_blank" rel="noopener">' . h($call) . '</a></b>';
    if (isset($e['bearing']) && is_numeric($e['bearing'])) {
        $label .= '<br>Bearing: ' . (int)$e['bearing'] . '°';
    }
    if (isset($e['speed']) && is_numeric($e['speed'])) {
        $label .= $metric ? '<br>Speed: ' . round((float)$e['speed'], 1) . ' km/h'
                          : '<br>Speed: ' . round($e['speed'] * 0.621371) . ' mph';
    }
    if (isset($e['altitude']) && is_numeric($e['altitude'])) {
        $label .= $metric ? '<br>Altitude: ' . round((float)$e['altitude'], 1) . ' m'
                          : '<br>Altitude: ' . round($e['altitude'] * 3.28084) . ' ft';
    }
    $label .= '<br>Time: ' . h($dt->format($metric ? 'd/m/Y H:i' : 'm/d/Y h:i A'));

    $locations[$call] = [
        'lat' => (float)$e['latitude'],
        'lon' => (float)$e['longitude'],
        'callsign' => $call,
        'location' => $label,
    ];
}

echo json_encode(array_values($locations));
