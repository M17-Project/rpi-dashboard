<?php
// Shared bootstrap for every page and endpoint. It loads the dashboard
// configuration and provides helpers. It does not start a session: only the
// admin pages need one (see auth.php), and keeping sessions out of the
// polling endpoints means they never block each other on the session lock.

chdir(__DIR__);

define('DASHBOARD_VERSION', trim(@file_get_contents(__DIR__ . '/VERSION')) ?: 'dev');

$configFile = __DIR__ . '/config.php';

$defaultConfig = [
    'gateway_log_file' => 'files/dashboard.log',
    'gateway_config_file' => 'files/m17-gateway.ini',
    'hostfile' => 'files/M17Hosts.txt',
    'override_hostfile' => 'files/OverrideHosts.txt',
    'maxlines' => '50',  // the table scrolls; this is how far back
    'sms_max' => '20',
    'timezone' => 'UTC',
    'unit_system' => 'metric',
    'map_marker_ttl' => '43200',    // minutes
    'admin_password_hash' => '',
];

// Only these paths may be used for the gateway files. A path from the
// configuration is used only if it is one of these, so the admin form cannot
// point the dashboard at arbitrary files to read or overwrite.
const ALLOWED_GATEWAY_FILES = [
    'gateway_log_file' => ['files/dashboard.log', '/opt/m17/m17-gateway/dashboard.log'],
    'gateway_config_file' => ['files/m17-gateway.ini', '/etc/m17-gateway.ini'],
];

function saveConfig($config) {
    global $configFile;
    $ok = file_put_contents($configFile, "<?php\nreturn " . var_export($config, true) . ";\n", LOCK_EX) !== false;
    if ($ok && function_exists('opcache_invalidate')) opcache_invalidate($configFile, true);
    return $ok;
}

$config = file_exists($configFile) ? (include $configFile) : null;
if (!is_array($config)) {
    // Missing or empty config.php (e.g. pre-created by the installer)
    $config = $defaultConfig;
    saveConfig($config);
} else {
    // Add missing keys with default values
    $updated = false;
    foreach ($defaultConfig as $key => $value) {
        if (!array_key_exists($key, $config)) {
            $config[$key] = $value;
            $updated = true;
        }
    }
    if ($updated) saveConfig($config);
}

// Fall back to the default for any gateway path that is not allowed, so an
// old or tampered config.php cannot be used either.
foreach (ALLOWED_GATEWAY_FILES as $key => $allowed) {
    if (!in_array($config[$key], $allowed, true)) {
        $config[$key] = $defaultConfig[$key];
    }
}

$config['maxlines'] = max(1, min(500, (int)$config['maxlines']));
$config['sms_max'] = max(1, min(500, (int)$config['sms_max']));
$config['map_marker_ttl'] = max(1, (int)$config['map_marker_ttl']);
if (!in_array($config['timezone'], DateTimeZone::listIdentifiers(), true)) $config['timezone'] = 'UTC';
if (!in_array($config['unit_system'], ['metric', 'imperial'], true)) $config['unit_system'] = 'metric';

date_default_timezone_set($config['timezone']);

// HTML escaping shorthand
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// Parse a log timestamp and convert it to the configured timezone. The
// gateway writes RFC 3339 times with its own UTC offset, which DateTime keeps
// unless told otherwise.
function logTime($s) {
    try {
        $dt = new DateTime((string)$s);
    } catch (Exception $e) {
        return null;
    }
    $dt->setTimezone(new DateTimeZone(date_default_timezone_get()));
    return $dt;
}

// Yield the lines of a file from last to first, reading backwards in chunks,
// so the whole file is never loaded. Stops after $maxBytes have been read.
function reverseLines($filePath, $maxBytes = PHP_INT_MAX) {
    $f = @fopen($filePath, 'r');
    if (!$f) return;
    $size = fstat($f)['size'];
    $pos = $size;
    $read = 0;
    $rest = '';
    $chunkSize = 8192;
    $first = true;

    while ($pos > 0 && $read < $maxBytes) {
        $len = min($chunkSize, $pos);
        $pos -= $len;
        $read += $len;
        fseek($f, $pos);
        $data = fread($f, $len);
        if ($data === false) break;

        $parts = explode("\n", $data . $rest);
        // The first element may be the tail of an earlier line
        $rest = array_shift($parts);
        if ($first) {
            // Drop the empty element after a trailing newline
            if (end($parts) === '') array_pop($parts);
            $first = false;
        }
        for ($i = count($parts) - 1; $i >= 0; $i--) {
            yield $parts[$i];
        }
    }
    // $rest is the first line of the file, if we got that far
    if ($pos === 0 && $size > 0) yield $rest;
    fclose($f);
}

// Return the last $lines lines of a file, oldest first
function tailFile($filePath, $lines = 50) {
    $out = [];
    foreach (reverseLines($filePath) as $line) {
        $out[] = $line;
        if (count($out) >= $lines) break;
    }
    return array_reverse($out);
}

// Decode the last $lines entries of the gateway log, oldest first
function readLogEntries($logFile, $lines) {
    $entries = [];
    foreach (tailFile($logFile, $lines) as $line) {
        $e = json_decode($line, true);
        if (is_array($e) && isset($e['time'], $e['type'], $e['subtype'])) {
            $entries[] = $e;
        }
    }
    return $entries;
}

// List the system's ALSA PCM devices from /proc/asound, which needs no special
// permissions. Each entry has the card and device numbers, the device name
// (what m17-gateway's ALSACaptureDevice / ALSAPlaybackDevice settings match),
// the card's name, and whether it can play and record.
function alsaDevices($pcmFile = '/proc/asound/pcm', $cardsFile = '/proc/asound/cards') {
    $cardNames = [];
    foreach (@file($cardsFile, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        // " 1 [GenericStereoA]: simple-card - GenericStereoAudioCodec"
        if (preg_match('/^\s*(\d+)\s+\[[^\]]*\]:\s*.*? - (.*)$/', $line, $m)) {
            $cardNames[(int)$m[1]] = trim($m[2]);
        }
    }
    $devices = [];
    foreach (@file($pcmFile, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
        // "01-00: 3f203000.i2s-dir-hifi dir-hifi-0 : 3f203000.i2s-dir-hifi dir-hifi-0 : capture 1"
        $parts = explode(' : ', $line);
        if (count($parts) < 3 || !preg_match('/^(\d+)-(\d+):/', $parts[0], $m)) continue;
        $streams = implode(' ', array_slice($parts, 2));
        $card = (int)$m[1];
        $devices[] = [
            'card' => $card,
            'device' => (int)$m[2],
            'name' => trim($parts[1]),
            'card_name' => $cardNames[$card] ?? "card $card",
            'play' => strpos($streams, 'playback') !== false,
            'record' => strpos($streams, 'capture') !== false,
        ];
    }
    return $devices;
}

// The modem from the newest "Gateway" "Start" event in the gateway log:
// ['modem' => type from the gateway configuration, 'ident' => what the modem
// reported, possibly several lines]. Both are '' if there is no such event
// (an older gateway) and the ident is '' if the modem didn't answer.
//
// The event is written once per gateway start, so it can be far back in a
// big log. The cache remembers the result and how far the log has been read,
// so each call reads only the lines added since; the whole log is read again
// only if it was replaced or truncated.
function modemIdent($logFile) {
    $cacheFile = __DIR__ . '/files/modem_ident.cache';
    clearstatcache(true, $logFile);
    $st = @stat($logFile);
    if (!$st) return ['modem' => '', 'ident' => ''];

    $cache = @json_decode((string)@file_get_contents($cacheFile), true);
    $resume = is_array($cache)
        && ($cache['inode'] ?? null) === $st['ino']
        && is_int($cache['pos'] ?? null)
        && $cache['pos'] <= $st['size']
        && is_string($cache['modem'] ?? null);   // caches from before 'modem' was kept are read again
    $modem = $resume ? $cache['modem'] : '';
    $ident = $resume ? (string)($cache['ident'] ?? '') : '';
    $pos = $resume ? $cache['pos'] : 0;

    if ($pos < $st['size'] && ($f = @fopen($logFile, 'r'))) {
        fseek($f, $pos);
        while (($line = fgets($f)) !== false) {
            // A line still being written has no newline yet; read it next time
            if (substr($line, -1) !== "\n") break;
            $pos += strlen($line);
            if (strpos($line, '"Gateway"') === false) continue;
            $e = json_decode($line, true);
            if (is_array($e) && ($e['type'] ?? '') === 'Gateway' && ($e['subtype'] ?? '') === 'Start') {
                $modem = (string)($e['modem'] ?? '');
                $ident = (string)($e['modemIdent'] ?? '');
            }
        }
        fclose($f);
        @file_put_contents($cacheFile, json_encode(['inode' => $st['ino'], 'pos' => $pos, 'modem' => $modem, 'ident' => $ident]), LOCK_EX);
    }

    return ['modem' => $modem, 'ident' => trim($ident)];
}

// A modem ident on one line:
// "CC1200-HAT 420-450 MHz\nFW v2.3 by ..." -> "CC1200-HAT 420-450 MHz · FW v2.3 by ..."
function identOneLine($ident) {
    return (string)preg_replace('/\s*\R\s*/u', ' · ', trim($ident));
}

// The part of a modem ident that says which board it is and which firmware
// version it runs, for places with little room. Formats this doesn't know
// are returned whole, on one line.
//   cc1200: "CC1200-HAT 420-450 MHz\nFW v2.3 by Wojciech SP5WWP" -> "CC1200-HAT 420-450 MHz · FW v2.3"
//   mmdvm:  "MMDVM_HS_Dual_Hat-v1.6.1 20251011 14.7456MHz dual ADF7021 FW by CA6JAU GitID #403e47c"
//           -> "MMDVM_HS_Dual_Hat-v1.6.1"
//           "MMDVM 20220623 TCXO (D-Star/DMR/.../M17 GitID #...)" -> "MMDVM 20220623"
function identShort($modem, $ident) {
    $ident = trim($ident);
    $lines = preg_split('/\R/u', $ident);
    if ($modem === 'cc1200' || stripos($ident, 'CC1200') === 0) {
        // First line names the board; the firmware version follows "FW"
        if (preg_match('/\bFW\s+v?\d[\w.]*/u', $ident, $m)) {
            return trim($lines[0]) === trim($m[0]) ? $m[0] : trim($lines[0]) . ' · ' . $m[0];
        }
        return trim($lines[0]);
    }
    if ($modem === 'mmdvm') {
        // The first word is the board, usually with the version in it
        // (MMDVM_HS, ZUMspot, ...); repeater boards say "MMDVM" and put the
        // version, a date, in the second word
        $words = preg_split('/\s+/u', $ident);
        if (!preg_match('/\d/', $words[0]) && isset($words[1]) && preg_match('/^\d{8}$/', $words[1])) {
            return $words[0] . ' ' . $words[1];
        }
        return $words[0];
    }
    return identOneLine($ident);
}

// m17-gateway package version, cached until dpkg's database changes
function gatewayVersion() {
    $cache = __DIR__ . '/files/gateway_version.cache';
    $status = '/var/lib/dpkg/status';
    if (is_file($cache) && @filemtime($cache) >= @filemtime($status)) {
        return trim(file_get_contents($cache));
    }
    $v = trim((string)shell_exec("dpkg-query -W -f='\${Version}' m17-gateway 2>/dev/null"));
    @file_put_contents($cache, $v);
    return $v;
}

// Read an INI file line by line, keeping comments, blank lines and order,
// so saving only changes the values that were edited.
// Returns [lines, fields] where fields maps "Section__Key" to
// [section, key, value, line index].
function readIni($file, $lines = null) {
    // With $lines, parse those instead of reading $file
    if ($lines === null) $lines = @file($file, FILE_IGNORE_NEW_LINES);
    if ($lines === false) return [null, []];
    $fields = [];
    $section = '';
    foreach ($lines as $i => $line) {
        if (preg_match('/^\s*\[([^\]]+)\]\s*$/', $line, $m)) {
            $section = trim($m[1]);
        } else if (preg_match('/^\s*([^=;#\s][^=]*?)\s*=\s*(.*?)\s*$/', $line, $m)) {
            $fields[$section . '__' . $m[1]] = [$section, $m[1], $m[2], $i];
        }
    }
    return [$lines, $fields];
}

// A value is written verbatim, so it must not contain anything that would
// change how the line is parsed: line breaks or other control characters,
// comment markers or quotes.
function validIniValue($v) {
    return !preg_match('/[\x00-\x1f\x7f;#"`\\\\]/', $v);
}

// Replace the value on one line read by readIni(), keeping the key and its spacing
function setIniLine($line, $value) {
    return preg_replace('/^(\s*[^=]*?\s*=\s*).*$/', '${1}', $line) . $value;
}

// Write the lines read by readIni() back. The file is a symlink into /etc, so
// it can't be replaced atomically with rename(); at least check that
// everything was written.
function writeIni($file, $lines) {
    $content = implode("\n", $lines) . "\n";
    return file_put_contents($file, $content, LOCK_EX) === strlen($content);
}

// Reflector names from the host file and the override host file, sorted and
// without duplicates. Each non-comment line is "NAME ADDRESS PORT".
function reflectorNames() {
    global $config;
    $names = [];
    foreach ([$config['hostfile'], $config['override_hostfile']] as $file) {
        foreach (@file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            $name = preg_split('/\s+/', $line)[0];
            if (validIniValue($name)) $names[$name] = true;
        }
    }
    $names = array_keys($names);
    natcasesort($names);
    return array_values($names);
}

// Reflector modules are single letters
const REFLECTOR_MODULES = ['A','B','C','D','E','F','G','H','I','J','K','L','M',
                           'N','O','P','Q','R','S','T','U','V','W','X','Y','Z'];

// The receive and transmit lines of the dashboard's Transceiver card, as the
// installed HAT takes them: [label, value, note] each, the note shown quieter
// after the value. $gw is the parsed gateway configuration, $ident what
// modemIdent() returned.
//   CC1200: TX level from [Radio] Power, in dBm; it has no receive setting.
//   MMDVM: RX level and TX deviation (RXLevel, TXLevel), and on hotspot boards
//     (ADF7021: MMDVM_HS, ZUMspot, ...) the TX level, RFLevel. A repeater
//     board ("MMDVM" and a date) gets its power from the attached radio, so
//     RFLevel means nothing there.
//   SX1255: the receive gains or the AGC, and the DAC / mixer gains.
function radioRows($gw, $ident) {
    $modem = $gw['Modem'] ?? [];
    $type = strtolower(trim((string)($modem['Type'] ?? '')));
    $ini = fn($k, $default) => ($v = trim((string)($modem[$k] ?? ''))) !== '' ? $v : $default;
    // A real minus sign reads better than a hyphen in a number
    $num = fn($v) => str_replace('-', '−', (string)$v);
    $pct = fn($k, $default) => (is_numeric($v = $ini($k, $default)) ? $v : $default) . ' %';
    $rows = [];

    if ($type === 'cc1200' || $type === 'cc1200v2') {
        $p = trim((string)($gw['Radio']['Power'] ?? ''));
        $rows[] = ['TX level', is_numeric($p) ? $num($p) . ' dBm' : 'N/A', ''];
    } else if ($type === 'mmdvm') {
        $rows[] = ['RX level', $pct('RXLevel', '50'), ''];
        $rows[] = ['TX deviation', $pct('TXLevel', '50'), ''];
        $repeater = (bool)preg_match('/^MMDVM\s+\d{8}\b/', trim((string)($ident['ident'] ?? '')));
        if (!$repeater) {
            $rows[] = ['TX level', $pct('RFLevel', '100'), 'RF level'];
        }
    } else if ($type === 'sx1255') {
        $agc = in_array(strtolower($ini('AGC', '')), ['true', '1', 'yes', 'on'], true);
        $lna = $ini('LNAGain', $agc ? '48' : '24');
        $pga = $ini('PGAGain', $agc ? '24' : '0');
        $rows[] = $agc
            // The top gains are worth a note only if they aren't the usual,
            // most sensitive ones
            ? ['RX gain', 'AGC', ($lna === '48' && max(24, (int)$pga) === 24) ? '' : "up to LNA $lna / PGA " . max(24, (int)$pga) . ' dB']
            : ['RX gain', "$lna / $pga dB", 'LNA / PGA'];
        $rows[] = ['TX level', $num($ini('DACGain', '-3')) . ' dB / ' . $num($ini('MixerGain', '-12')) . ' dB', 'DAC / mixer'];
    }
    return $rows;
}

// Set $key in [$section] of the lines read by readIni() to $value: the line
// it is on if the key is there, else a new line at the end of the section
// (after its last setting), or a new section at the end of the file.
// $fields is updated to match.
function iniSetValue(&$lines, &$fields, $section, $key, $value) {
    $name = $section . '__' . $key;
    if (isset($fields[$name])) {
        $lines[$fields[$name][3]] = setIniLine($lines[$fields[$name][3]], $value);
        $fields[$name][2] = $value;
        return;
    }
    $last = null;
    $inSection = false;
    foreach ($lines as $i => $line) {
        if (preg_match('/^\s*\[([^\]]+)\]\s*$/', $line, $m)) {
            $inSection = (trim($m[1]) === $section);
            if ($inSection) $last = $i;
        } else if ($inSection && trim($line) !== '' && !preg_match('/^\s*[;#]/', $line)) {
            $last = $i;
        }
    }
    if ($last === null) {
        $lines[] = '';
        $lines[] = "[$section]";
        $last = count($lines) - 1;
    }
    array_splice($lines, $last + 1, 0, ["$key=$value"]);
    [, $fields] = readIni(null, $lines);
}

// m17-gateway's own check of a configuration (-check-config), so the
// dashboard never saves one the gateway would refuse: it knows the frequency
// and power limits of each HAT, which HATs can do duplex, and so on. Returns
// [true, []], [false, errors] or [null, []] if the installed gateway can't
// check (too old, or not found).
const GATEWAY_BINARY = '/opt/m17/m17-gateway/m17-gateway';

function gatewayCheckConfig($content) {
    if (!is_executable(GATEWAY_BINARY)) return [null, []];
    // In files/, which the web server can write and doesn't serve
    $tmp = @tempnam(__DIR__ . '/files', 'check-');
    if ($tmp === false || file_put_contents($tmp, $content) !== strlen($content)) {
        if ($tmp) @unlink($tmp);
        return [null, []];
    }
    exec(escapeshellarg(GATEWAY_BINARY) . ' -check-config -config ' . escapeshellarg($tmp) . ' 2>&1', $out, $rc);
    @unlink($tmp);
    if ($rc === 2 && preg_grep('/flag provided but not defined/', $out)) return [null, []];
    $errors = [];
    foreach ($out as $line) {
        if (strpos($line, 'error: ') === 0) $errors[] = substr($line, 7);
    }
    if ($rc !== 0 && !$errors) $errors[] = 'm17-gateway rejected the configuration (exit status ' . $rc . ').';
    return [$rc === 0, $errors];
}

// The settings the Transceiver card can edit for the installed HAT, by key:
// section, label, kind (mhz, number or choice), options for a choice
// (value => label), the value in use (the gateway's default if the key is not
// set; MHz for a frequency) and a note. A field with 'without' => key is
// only for when that switch is off: the receive gains, which with the AGC on
// are only the most it may use. set_radio.php accepts only these.
function radioEditFields($gw, $ident) {
    $modem = $gw['Modem'] ?? [];
    $type = strtolower(trim((string)($modem['Type'] ?? '')));
    $get = fn($sec, $k, $default) => ($v = trim((string)($gw[$sec][$k] ?? ''))) !== '' ? $v : $default;
    $mhz = fn($k) => is_numeric($hz = $get('Radio', $k, '')) ? rtrim(rtrim(sprintf('%.6f', $hz / 1e6), '0'), '.') : '';
    $minus = fn($v) => str_replace('-', '−', (string)$v);
    $same = fn($values, $unit = '') => array_combine(array_map('strval', $values), array_map(fn($v) => $minus($v) . $unit, $values));
    $f = [];

    $f['RXFrequency'] = ['section' => 'Radio', 'label' => 'RX', 'kind' => 'mhz', 'value' => $mhz('RXFrequency'), 'note' => 'MHz'];
    $f['TXFrequency'] = ['section' => 'Radio', 'label' => 'TX', 'kind' => 'mhz', 'value' => $mhz('TXFrequency'), 'note' => 'MHz'];
    // The CC1200 HAT is half duplex
    if ($type !== 'cc1200' && $type !== 'cc1200v2') {
        $f['Duplex'] = ['section' => 'Radio', 'label' => 'Mode', 'kind' => 'choice',
            'options' => ['false' => 'Simplex', 'true' => 'Duplex'], 'value' => strtolower($get('Radio', 'Duplex', 'false')), 'note' => ''];
    }

    if ($type === 'cc1200' || $type === 'cc1200v2') {
        $f['Power'] = ['section' => 'Radio', 'label' => 'TX level', 'kind' => 'number', 'value' => $get('Radio', 'Power', ''), 'note' => 'dBm'];
    } else if ($type === 'mmdvm') {
        $f['RXLevel'] = ['section' => 'Modem', 'label' => 'RX level', 'kind' => 'number', 'value' => $get('Modem', 'RXLevel', '50'), 'note' => '%'];
        $f['TXLevel'] = ['section' => 'Modem', 'label' => 'TX deviation', 'kind' => 'number', 'value' => $get('Modem', 'TXLevel', '50'), 'note' => '%'];
        if (!preg_match('/^MMDVM\s+\d{8}\b/', trim((string)($ident['ident'] ?? '')))) {
            $f['RFLevel'] = ['section' => 'Modem', 'label' => 'TX level', 'kind' => 'number', 'value' => $get('Modem', 'RFLevel', '100'), 'note' => '% RF level'];
        }
    } else if ($type === 'sx1255') {
        $agc = in_array(strtolower($get('Modem', 'AGC', 'false')), ['true', '1', 'yes', 'on'], true);
        $f['AGC'] = ['section' => 'Modem', 'label' => 'AGC', 'kind' => 'choice',
            'options' => ['true' => 'On', 'false' => 'Off'], 'value' => $agc ? 'true' : 'false', 'note' => 'm17-gateway with AGC support'];
        $f['LNAGain'] = ['section' => 'Modem', 'label' => 'LNA gain', 'kind' => 'choice',
            'options' => $same([48, 42, 36, 24, 12, 0], ' dB'), 'value' => $get('Modem', 'LNAGain', $agc ? '48' : '24'), 'note' => '', 'without' => 'AGC'];
        $f['PGAGain'] = ['section' => 'Modem', 'label' => 'PGA gain', 'kind' => 'choice',
            'options' => $same(range(30, 0, -2), ' dB'), 'value' => $get('Modem', 'PGAGain', $agc ? '24' : '0'), 'note' => '', 'without' => 'AGC'];
        $f['DACGain'] = ['section' => 'Modem', 'label' => 'TX DAC', 'kind' => 'choice',
            'options' => $same([0, -3, -6, -9], ' dB'), 'value' => $get('Modem', 'DACGain', '-3'), 'note' => ''];
        $mixer = [];
        for ($v = -7.5; $v >= -37.5; $v -= 2) $mixer[] = $v;
        $f['MixerGain'] = ['section' => 'Modem', 'label' => 'TX mixer', 'kind' => 'choice',
            'options' => $same($mixer, ' dB'), 'value' => $get('Modem', 'MixerGain', '-12'), 'note' => ''];
    }
    // A value set by hand that isn't one of the choices is kept, in its place
    foreach ($f as &$field) {
        if ($field['kind'] === 'choice') {
            $field['options'] = withCurrentChoice($field['options'], $field['value']);
        }
    }
    return $f;
}

// The choices for a list, with the value in use added if it isn't one of
// them, marked "(current)": in numeric order if the choices are numbers
// (keeping their direction), else at the end. Its label takes the unit of
// the others, e.g. " dB".
function withCurrentChoice($options, $value) {
    $value = (string)$value;
    if (array_key_exists($value, $options)) return $options;
    $keys = array_map('strval', array_keys($options));
    $numeric = $keys && is_numeric($value) && count(array_filter($keys, 'is_numeric')) === count($keys);
    $unit = '';
    if ($numeric && preg_match('/\s\S+$/u', (string)reset($options), $m)) $unit = $m[0];
    $label = ($numeric ? str_replace('-', '−', $value) . $unit : ($value === '' ? '(empty: the default)' : $value)) . ($value === '' ? '' : ' (current)');
    $out = [];
    foreach ($options as $k => $l) $out[(string)$k] = $l;
    $out[$value] = $label;
    if ($numeric) {
        $down = (float)$keys[0] > (float)end($keys);
        uksort($out, fn($a, $b) => $down ? ((float)$b <=> (float)$a) : ((float)$a <=> (float)$b));
    }
    return $out;
}
