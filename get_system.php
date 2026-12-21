<?php
// The Raspberry Pi's state for the dashboard's System card: board, CPU load
// and temperature, memory, SD card, uptime, clock and supply. Everything is
// read from /proc and /sys, which needs no special permissions. A value that
// can't be read is null.
header('Content-Type: application/json');
include 'functions.php';

$read = fn($f) => ($v = @file_get_contents($f)) === false ? null : trim($v);

// CPU load since the last request (by any viewer), from /proc/stat. The
// counters are kept in files/, the first request has no load yet.
$cpu = null;
if (preg_match('/^cpu\s+(.+)$/m', (string)$read('/proc/stat'), $m)) {
    $t = array_map('intval', preg_split('/\s+/', trim($m[1])));
    $idle = $t[3] + ($t[4] ?? 0); // idle + iowait
    $total = array_sum(array_slice($t, 0, 8)); // without guest time, counted in user already
    $cache = __DIR__ . '/files/cpu.cache';
    $prev = @json_decode((string)@file_get_contents($cache), true);
    if (is_array($prev) && isset($prev['idle'], $prev['total'], $prev['time'])
        && time() - $prev['time'] < 120 && $total > $prev['total']) {
        $cpu = round(100 * (1 - ($idle - $prev['idle']) / ($total - $prev['total'])), 0);
    }
    // Don't move the reference on every request of several viewers: only
    // once it is at least 2 s old, so the load is over a useful time
    if (!is_array($prev) || time() - ($prev['time'] ?? 0) >= 2) {
        @file_put_contents($cache, json_encode(['idle' => $idle, 'total' => $total, 'time' => time()]), LOCK_EX);
    }
}

$temp = $read('/sys/class/thermal/thermal_zone0/temp');

$mem = [];
foreach (explode("\n", (string)$read('/proc/meminfo')) as $line) {
    if (preg_match('/^(MemTotal|MemAvailable):\s+(\d+)/', $line, $m)) $mem[$m[1]] = (int)$m[2] * 1024;
}

// Under-voltage now, from the Pi's supply monitor (a hwmon device named
// rpi_volt); null where there is none
$under = null;
foreach (glob('/sys/class/hwmon/hwmon*') ?: [] as $h) {
    if ($read("$h/name") === 'rpi_volt') {
        $v = $read("$h/in0_lcrit_alarm");
        if ($v !== null) $under = ($v !== '0');
    }
}

$uptime = $read('/proc/uptime');
$model = $read('/proc/device-tree/model');

echo json_encode([
    // "Raspberry Pi Zero 2 W Rev 1.0" -> "Raspberry Pi Zero 2 W"
    'model' => $model === null ? null : preg_replace('/\s+Rev\s+[\d.]+$/', '', rtrim($model, "\0")),
    'cpu' => $cpu,
    'temp' => is_numeric($temp) ? round($temp / 1000, 1) : null,
    'mem_used' => isset($mem['MemTotal'], $mem['MemAvailable']) ? $mem['MemTotal'] - $mem['MemAvailable'] : null,
    'mem_total' => $mem['MemTotal'] ?? null,
    'disk_used' => ($dt = @disk_total_space('/')) !== false && ($df = @disk_free_space('/')) !== false ? $dt - $df : null,
    'disk_total' => $dt ?: null,
    'uptime' => $uptime === null ? null : (int)$uptime,
    'undervoltage' => $under,
    // The clock: the page ticks it on from this, in the dashboard's time zone
    'now' => (int)round(microtime(true) * 1000),
    'timezone' => date_default_timezone_get(),
    // systemd-timesyncd marks a synchronized clock with this file
    'ntp' => is_dir('/run/systemd/timesync') ? file_exists('/run/systemd/timesync/synchronized') : null,
]);
