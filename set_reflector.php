<?php
// Switch to another reflector and module from the dashboard: write both to
// the gateway configuration and restart the gateway, in one request.
header('Content-Type: application/json');
include 'functions.php';
include 'auth.php';

function fail($code, $msg) {
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail(405, 'POST only.');
if (!isAdmin()) fail(403, 'Log in to change the reflector.');
csrfCheck();
// Nothing below needs the session; don't hold its lock during the restart
session_write_close();

$name = $_POST['name'] ?? null;
$module = $_POST['module'] ?? null;
if (!is_string($name) || !is_string($module)) fail(400, 'Missing reflector or module.');
$name = trim($name);
$module = strtoupper(trim($module));

// Only reflectors from the host files, or none (RF only)
if ($name !== '' && !in_array($name, reflectorNames(), true)) fail(400, 'Unknown reflector.');
if (!in_array($module, REFLECTOR_MODULES, true)) fail(400, 'Invalid module.');

$iniFile = $config['gateway_config_file'];
[$lines, $fields] = readIni($iniFile);
if ($lines === null) fail(500, 'Cannot read the gateway configuration file.');
if (!isset($fields['Reflector__Name'], $fields['Reflector__Module'])) {
    fail(500, 'The gateway configuration has no Reflector Name or Module setting.');
}

$lines[$fields['Reflector__Name'][3]] = setIniLine($lines[$fields['Reflector__Name'][3]], $name);
$lines[$fields['Reflector__Module'][3]] = setIniLine($lines[$fields['Reflector__Module'][3]], $module);
if (!writeIni($iniFile, $lines)) fail(500, 'Could not write the gateway configuration file.');

exec('systemctl restart m17-gateway.service 2>&1', $out, $rc);
if ($rc !== 0) fail(500, 'Configuration saved, but the gateway could not be restarted: ' . implode(' ', $out));

echo json_encode(['ok' => true, 'name' => $name, 'module' => $module]);
