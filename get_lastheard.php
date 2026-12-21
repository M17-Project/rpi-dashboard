<?php
header('Content-Type: application/json');
include 'functions.php';

// ?view=sms returns only text messages, limited by sms_max
$smsOnly = (($_GET['view'] ?? '') === 'sms');
$limit = $smsOnly ? $config['sms_max'] : $config['maxlines'];
$metric = ($config['unit_system'] === 'metric');

// Read more lines than we show: voice streams take two lines each, and GNSS
// and reflector events are interleaved
$entries = readLogEntries($config['gateway_log_file'], $smsOnly ? 2000 : max(100, $limit * 4));

$voiceStarts = [];
$callsWithGnss = [];
$out = [];

foreach ($entries as $e) {
    $src = trim((string)($e['src'] ?? ''));
    $subtype = $e['subtype'];

    if ($subtype === 'GNSS') {
        $callsWithGnss[$src] = true;
        continue;
    }

    $dt = logTime($e['time']);
    if (!$dt) continue;

    $row = [
        'time' => $dt->format($metric ? 'd.m.y H:i' : 'm/d/y h:i A'),
        'timestamp' => $dt->getTimestamp(),
        'src' => $src,
        'dst' => trim((string)($e['dst'] ?? '')),
        'type' => (string)$e['type'],
        'can' => isset($e['can']) ? (int)$e['can'] : null,
        // Bit error rate, RF only
        'mer' => ($e['type'] === 'RF' && isset($e['mer']) && is_numeric($e['mer'])) ? round((float)$e['mer'], 1) : null,
        'gnss' => false,
        'duration' => '',
    ];

    if ($subtype === 'Packet') {
        $sms = isset($e['smsMessage']) ? (string)$e['smsMessage'] : null;
        if ($smsOnly && $sms === null) continue;
        $row['subtype'] = 'Packet';
        $row['smsMessage'] = $sms;
        $out[] = $row;
        continue;
    }

    if ($smsOnly) continue;

    if ($subtype === 'Voice Start') {
        $voiceStarts[$src] = ['dt' => $dt, 'row' => $row];
        continue;
    }

    if ($subtype === 'Voice End' && isset($voiceStarts[$src])) {
        // From the full timestamps: whole seconds alone can be a second off
        // (a 6.7 s call from 46.2 to 52.9 s would show 6 s)
        $row['duration'] = formatDuration((float)$dt->format('U.u') - (float)$voiceStarts[$src]['dt']->format('U.u'));
        unset($voiceStarts[$src]);
        $row['subtype'] = 'Voice';
        $row['gnss'] = isset($callsWithGnss[$src]);
        $out[] = $row;
    }
}

// Calls still on the air: a start with no end yet. One that started over five
// minutes ago without an end lost it (the gateway restarted, say), as in
// get_status.php, and isn't shown.
$now = microtime(true);
foreach ($voiceStarts as $src => ['dt' => $dt, 'row' => $row]) {
    $age = $now - (float)$dt->format('U.u');
    if ($age >= 300) continue;
    $row['subtype'] = 'Voice';
    $row['live'] = true;
    $row['mer'] = null; // known only at the end
    $row['duration'] = formatDuration($age);
    $row['gnss'] = isset($callsWithGnss[$src]);
    $out[] = $row;
}

// Calls on the air first, then newest first
usort($out, fn($a, $b) => [!empty($b['live']), $b['timestamp']] <=> [!empty($a['live']), $a['timestamp']]);

echo json_encode(array_slice($out, 0, $limit));

// A call's length: tenths under 10 s, so a key-up doesn't show as 0 s
function formatDuration($exact) {
    $exact = max(0.0, $exact);
    $duration = (int)round($exact);
    $hours = intdiv($duration, 3600);
    $minutes = intdiv($duration % 3600, 60);
    $seconds = $duration % 60;
    if ($hours > 0) return sprintf("%d h %d m %d s", $hours, $minutes, $seconds);
    if ($minutes > 0) return sprintf("%d m %d s", $minutes, $seconds);
    // Start and end logged together: a stream joined at its end
    if ($exact < 0.1) return '<0.1 s';
    if ($exact < 10) return sprintf("%.1f s", $exact);
    return sprintf("%d s", $seconds);
}
