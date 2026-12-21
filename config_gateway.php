<?php
include 'functions.php';
include 'auth.php';
requireAdmin();

$iniFile = $config['gateway_config_file'];

[$lines, $fields] = readIni($iniFile);
$message = '';

// These settings get a list of the system's sound devices instead of a text
// field, so nobody has to know the format m17-gateway expects
$alsaFields = [
    'Modem__ALSACaptureDevice' => 'record',
    'Modem__ALSAPlaybackDevice' => 'play',
];
$alsaDevices = alsaDevices();
// Settings with a fixed set of values are picked from lists, so a typo can't
// get in: m17-gateway quietly replaces a value it can't parse with its default.
// Values are what the gateway accepts; labels are what is shown.
$reflectors = reflectorNames();
$same = fn($values) => array_combine($values, $values);
$bool = ['true' => 'true', 'false' => 'false'];
$pgaGains = $same(array_map('strval', range(0, 30, 2)));
$choiceFields = [
    'Reflector__Name' => ['' => 'None (RF only)'] + $same($reflectors),
    'Reflector__Module' => $same(REFLECTOR_MODULES),
    'Radio__AFC' => $bool,
    'Radio__Duplex' => $bool,
    'Log__Level' => ['ERROR' => 'ERROR', 'WARN' => 'WARN (m17-gateway 0.11.8 or later)', 'INFO' => 'INFO', 'DEBUG' => 'DEBUG'],
    'Modem__Type' => ['cc1200' => 'cc1200', 'cc1200v2' => 'cc1200v2', 'sx1255' => 'sx1255', 'mmdvm' => 'mmdvm', 'dummy' => 'dummy (no radio, for testing)'],
    'Modem__RXInvert' => $bool,
    'Modem__TXInvert' => $bool,
    'Modem__PTTInvert' => $bool,
    'Modem__Debug' => $bool,
    'Modem__LNAGain' => $same(['0', '12', '24', '36', '42', '48']),
    'Modem__PGAGain' => $pgaGains,
    'Modem__AGC' => $bool,
    'Modem__DACGain' => $same(['0', '-3', '-6', '-9']),
];
$errors = [];

if ($lines !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $changed = false;
    // Only keys that already exist in the file can be changed
    foreach ($fields as $name => [$section, $key, $old, $i]) {
        // PHP turns spaces and dots in POST names into underscores
        $postName = str_replace([' ', '.'], '_', $name);
        if (!isset($_POST[$postName]) || !is_string($_POST[$postName])) continue;
        $value = trim($_POST[$postName]);
        if ($value === $old) continue;
        if (!validIniValue($value)) {
            $errors[] = "$section / $key: line breaks, quotes, backslashes, ';' and '#' are not allowed.";
            continue;
        }
        $lines[$i] = setIniLine($lines[$i], $value);
        $changed = true;
    }

    if (!$errors && $changed) {
        if (!writeIni($iniFile, $lines)) {
            $errors[] = 'Could not write the gateway configuration file.';
        } else {
            $message = 'Configuration saved.';
        }
    }

    if (!$errors && isset($_POST['save_restart'])) {
        shell_exec('systemctl restart m17-gateway.service 2>&1');
        $message .= ' Gateway restarted.';
    }

    [$lines, $fields] = readIni($iniFile);
}

$page = 'config_gw';
include 'header.php';
?>
<div class="page-content">
  <?php if ($message): ?><div class="card"><p><?= h($message) ?></p></div><?php endif; ?>
  <?php if ($errors): ?><div class="card"><?php foreach ($errors as $e): ?><p class="status-bad"><?= h($e) ?></p><?php endforeach; ?></div><?php endif; ?>
  <div class="card">
    <h2>Gateway configuration</h2>
    <?php if ($lines === null): ?>
    <p class="status-bad">Cannot read <?= h($iniFile) ?>.</p>
    <?php else: ?>
    <form method="POST">
      <?= csrfField() ?>
      <div class="form-grid-2col">
        <?php foreach ($fields as $name => [$section, $key, $val]): ?>
          <div class="form-field">
            <label><?= h($section . ' / ' . $key) ?></label>
            <?php if (isset($alsaFields[$name])): ?>
            <select class="input" name="<?= h($name) ?>">
              <option value=""<?= $val === '' ? ' selected' : '' ?>>Automatic (recommended)</option>
              <?php $found = ($val === ''); ?>
              <?php foreach ($alsaDevices as $d):
                  if (!$d[$alsaFields[$name]]) continue;
                  // The current setting may also be a device path or hw:CARD,DEVICE;
                  // saving then stores the name, which doesn't change between boots
                  $hw = 'hw:' . $d['card'] . ',' . $d['device'];
                  $path = '/dev/snd/pcmC' . $d['card'] . 'D' . $d['device'] . ($alsaFields[$name] === 'play' ? 'p' : 'c');
                  $selected = in_array($val, [$d['name'], $hw, $path], true);
                  $found = $found || $selected; ?>
              <option value="<?= h($d['name']) ?>"<?= $selected ? ' selected' : '' ?>><?= h($d['card_name'] . ': ' . $d['name'] . ' (' . $hw . ')') ?></option>
              <?php endforeach; ?>
              <?php if (!$found): ?>
              <option value="<?= h($val) ?>" selected><?= h($val) ?> (current setting, not found)</option>
              <?php endif; ?>
            </select>
            <?php elseif (isset($choiceFields[$name])): ?>
            <select class="input" name="<?= h($name) ?>">
              <?php foreach ($choiceFields[$name] as $v => $label): $v = (string)$v; ?>
              <option value="<?= h($v) ?>"<?= $v === $val ? ' selected' : '' ?>><?= h($label) ?></option>
              <?php endforeach; ?>
              <?php if (!array_key_exists($val, $choiceFields[$name])): ?>
              <option value="<?= h($val) ?>" selected><?= $val === '' ? '(empty: the default)' : h($val) . ' (current setting, not in the list)' ?></option>
              <?php endif; ?>
            </select>
            <?php else: ?>
            <input class="input" type="text" name="<?= h($name) ?>" value="<?= h($val) ?>">
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="floating-actions">
        <button type="submit" name="save" class="btn-secondary">Save</button>
        <button type="submit" name="save_restart" class="btn-primary">Save &amp; Restart</button>
      </div>
    </form>
    <?php endif; ?>
  </div>
</div>
<?php include 'footer.php'; ?>
