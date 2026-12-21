<?php
// Change the radio settings of the dashboard's Transceiver card: write them
// to the gateway configuration, have m17-gateway check the result, and
// restart it, in one request. Only the settings the installed HAT uses can be
// changed (see radioEditFields).
header('Content-Type: application/json');
include 'functions.php';
include 'auth.php';

function fail($code, $msg, $errors = []) {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg, 'errors' => $errors]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'POST only.');
if (!isAdmin()) fail(403, 'Log in to change the radio settings.');
csrfCheck();
// Nothing below needs the session; don't hold its lock during the restart
session_write_close();

$iniFile = $config['gateway_config_file'];
[$lines, $fields] = readIni($iniFile);
if ($lines === null) fail(500, 'Cannot read the gateway configuration file.');
$gw = @parse_ini_file($iniFile, true, INI_SCANNER_RAW) ?: [];

// What may be changed for this HAT, and how each value is checked
$allowed = radioEditFields($gw, modemIdent($config['gateway_log_file']));
$changed = [];
foreach ($allowed as $key => $f) {
    if (!isset($_POST[$key]) || !is_string($_POST[$key])) continue;
    $v = trim($_POST[$key]);
    // Unchanged, which also lets a value through that isn't one of the
    // choices (one set by hand, kept as it is)
    if ($v === $f['value']) continue;
    switch ($f['kind']) {
        case 'mhz':
            if (!is_numeric($v) || $v <= 0 || $v >= 10000) fail(400, "$f[label]: enter the frequency in MHz.");
            $v = (string)(int)round($v * 1e6);
            break;
        case 'number':
            if (!is_numeric($v)) fail(400, "$f[label]: enter a number.");
            break;
        case 'choice':
            if (!array_key_exists($v, $f['options'])) fail(400, "$f[label]: not one of the values offered.");
            break;
    }
    if (!validIniValue($v)) fail(400, "$f[label]: invalid value.");
    if ($f['kind'] === 'mhz' && $v === trim((string)($gw['Radio'][$key] ?? ''))) continue;
    iniSetValue($lines, $fields, $f['section'], $key, $v);
    $changed[] = $f['label'];
}
// Turning the AGC on: the receive gains become the most it may use, so set
// them to the most sensitive (they may hold a low fixed gain from before,
// which would leave the AGC nothing to work with)
if (isset($allowed['AGC']) && ($_POST['AGC'] ?? '') === 'true' && $allowed['AGC']['value'] !== 'true') {
    iniSetValue($lines, $fields, 'Modem', 'LNAGain', '48');
    iniSetValue($lines, $fields, 'Modem', 'PGAGain', '24');
    $changed[] = 'receive gains to the most sensitive for the AGC (LNA 48, PGA 24 dB)';
}
if (!$changed) {
    echo json_encode(['ok' => true, 'changed' => []]);
    exit;
}

// The gateway checks the result first, so a value it would refuse never
// leaves the hotspot without a running gateway
$content = implode("\n", $lines) . "\n";
[$ok, $errors] = gatewayCheckConfig($content);
if ($ok === false) fail(400, 'm17-gateway would not accept these settings, so nothing was saved.', $errors);

if (!writeIni($iniFile, $lines)) fail(500, 'Could not write the gateway configuration file.');
exec('systemctl restart m17-gateway.service 2>&1', $out, $rc);
if ($rc !== 0) fail(500, 'Saved, but the gateway could not be restarted: ' . implode(' ', $out));

echo json_encode(['ok' => true, 'changed' => $changed, 'checked' => $ok === true]);
