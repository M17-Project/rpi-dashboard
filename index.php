<?php
include 'functions.php';
include 'auth.php';
// Logged-in admins can switch the reflector and module right here
$admin = isAdmin();
$csrf = $admin ? csrfToken() : '';
// The polling endpoints don't use the session; release its lock now
session_write_close();
$page = 'dashboard';
include 'header.php';

$gateway_config = @parse_ini_file($config['gateway_config_file'], true, INI_SCANNER_RAW) ?: [];
function freqMHz($hz) {
    return is_numeric($hz) ? number_format($hz / 1000000, 3) . ' MHz' : 'N/A';
}
$rxfreq = freqMHz($gateway_config['Radio']['RXFrequency'] ?? null);
$txfreq = freqMHz($gateway_config['Radio']['TXFrequency'] ?? null);
$modemCfg = $gateway_config['Modem'] ?? [];
$modemType = strtolower(trim((string)($modemCfg['Type'] ?? '')));
$ident = modemIdent($config['gateway_log_file']);
$hat = identShort($ident['modem'], $ident['ident']) ?: ($modemType !== '' ? $modemType : 'N/A');
$duplex = strtolower(trim((string)($gateway_config['Radio']['Duplex'] ?? 'false'))) === 'true';
$radioRows = radioRows($gateway_config, $ident);
?>
<div class="cards">
<section class="card"><h2>Transceiver<?php if ($admin): ?> <a class="card-action" href="#" id="radio_edit" title="Change the radio settings">edit</a><?php else: ?> <a class="card-action" href="login.php?next=index.php" title="Log in to change the radio settings">change</a><?php endif; ?></h2>
<dl class="kv" id="radio_view">
<dt>HAT</dt><dd title="<?= h(identOneLine($ident['ident'])) ?>"><?= h($hat) ?></dd>
<dt>RX</dt><dd><?= h($rxfreq) ?></dd>
<dt>TX</dt><dd><?= h($txfreq) ?></dd>
<dt>Mode</dt><dd><?= $duplex ? 'Duplex' : 'Simplex' ?></dd>
<?php foreach ($radioRows as [$label, $value, $note]): ?>
<dt><?= h($label) ?></dt><dd><?= h($value) ?><?php if ($note !== ''): ?> <span class="kv-note"><?= h($note) ?></span><?php endif; ?></dd>
<?php endforeach; ?>
</dl>
<?php if ($admin): ?>
<form id="radio_form" class="kv kv-form" hidden>
<?php foreach (radioEditFields($gateway_config, $ident) as $key => $f): $w = isset($f['without']) ? ' data-without="' . h($f['without']) . '"' : ''; ?>
<label for="rf_<?= h($key) ?>"<?= $w ?>><?= h($f['label']) ?></label>
<span<?= $w ?>>
<?php if ($f['kind'] === 'choice'): ?>
<select class="input input-inline" id="rf_<?= h($key) ?>" name="<?= h($key) ?>">
<?php foreach ($f['options'] as $v => $label): $v = (string)$v; ?>
<option value="<?= h($v) ?>"<?= $v === $f['value'] ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
</select>
<?php else: ?>
<input class="input input-inline input-num" type="number" step="any" id="rf_<?= h($key) ?>" name="<?= h($key) ?>" value="<?= h($f['value']) ?>">
<?php endif; ?>
<?php if ($f['note'] !== ''): ?><span class="kv-note"><?= h($f['note']) ?></span><?php endif; ?>
</span>
<?php endforeach; ?>
<span></span>
<span class="kv-actions">
<button type="submit" class="btn-primary btn-small">Save &amp; restart</button>
<button type="button" class="btn-secondary btn-small" id="radio_cancel">Cancel</button>
</span>
<span></span><span id="radio_msg" class="switch-msg"></span>
</form>
<?php endif; ?>
</section>
<section class="card"><h2>Gateway status<?php if (!$admin): ?> <a class="card-action" href="login.php?next=index.php" title="Log in to change the reflector and module">change</a><?php endif; ?></h2>
<dl class="kv">
<dt>Callsign</dt><dd id="gw_callsign"><?= h($gateway_config['General']['Callsign'] ?? 'N/A') ?></dd>
<dt>Gateway</dt><dd><span id="gw_status" class="status-good"></span></dd>
<?php if ($admin): ?>
<dt>Reflector</dt><dd><select id="gw_ref" class="input input-inline" title="Switching restarts the gateway">
<option value="">None (RF only)</option>
<?php foreach (reflectorNames() as $r): ?><option value="<?= h($r) ?>"><?= h($r) ?></option><?php endforeach; ?>
</select></dd>
<dt>Module</dt><dd><select id="gw_mod" class="input input-inline" title="Switching restarts the gateway">
<?php foreach (REFLECTOR_MODULES as $m): ?><option value="<?= $m ?>"><?= $m ?></option><?php endforeach; ?>
</select> <span id="gw_switch_msg" class="switch-msg"></span></dd>
<?php else: ?>
<dt>Reflector</dt><dd><span id="gw_ref"></span></dd>
<dt>Module</dt><dd><span id="gw_mod"></span></dd>
<?php endif; ?>
<dt>Radio state</dt><dd><span id="gw_radio" class="status-good"></span></dd>
</dl>
</section>
<section class="card"><h2>System</h2>
<dl class="kv">
<dt>Board</dt><dd id="sys_model">–</dd>
<dt>CPU</dt><dd><span id="sys_cpu">–</span> <span class="kv-note" id="sys_temp"></span></dd>
<dt>Memory</dt><dd id="sys_mem">–</dd>
<dt>SD card</dt><dd id="sys_disk">–</dd>
<dt>Time</dt><dd><span id="sys_time">–</span> <span class="kv-note" id="sys_up"></span></dd>
<dt class="sys-power" hidden>Power</dt><dd class="sys-power" hidden><span class="status-bad">Under-voltage</span> <span class="kv-note">check the supply</span></dd>
</dl>
</section></div>
<section class="card table-panel"><h2>Recent activity</h2>
<div class="table-scroll"><table id="lastheard" class="fit-table">
<thead><tr>
<th>Time</th><th>Source</th><th>Destination</th><th>Interface</th>
<th>Type</th><th title="Bit error rate before error correction">BER</th><th>Duration</th>
</tr></thead><tbody></tbody></table></div></section>
<script>
const CSRF = <?= json_encode($csrf) ?>;
// A switch the gateway hasn't reported yet: {name, module, until}
let pending = null;
// Keep an error message up for a while before a status update clears it
let msgUntil = 0;

// Show a value in a drop-down, adding it if the list doesn't have it (e.g. a
// reflector that is not in the host files any more)
function showValue(sel, v) {
  if (![...sel.options].some(o => o.value === v)) {
    let o = document.createElement('option');
    o.value = v; o.textContent = v;
    sel.appendChild(o);
  }
  sel.value = v;
}

function updateStatus(){fetch('get_status.php').then(r=>r.json()).then(d=>{
if(!d)return;
let g=document.getElementById('gw_status');
let r=document.getElementById('gw_radio');
let ref=document.getElementById('gw_ref');
let mod=document.getElementById('gw_mod');
let connected = d.connected_ref && d.connected_ref !== '-' && d.connected_ref !== 'Disconnected';
if (ref.tagName === 'SELECT') {
  let running = d.gateway_status === 'Running';
  // Connected: show where to. Otherwise show what the gateway is set to.
  let name = connected ? d.connected_ref : (d.configured_ref || '');
  let module = connected ? d.connected_mod : (d.configured_mod || '');
  if (pending) {
    let done = pending.name === '' ? running
             : connected && name === pending.name && module === pending.module;
    if (done || Date.now() > pending.until) {
      pending = null;
      ref.disabled = false;
      mod.disabled = false;
      document.getElementById('gw_switch_msg').textContent = done ? '' : 'not connected yet';
    }
  }
  if (!pending) {
    // Leave a list alone while it's being used
    if (document.activeElement !== ref) showValue(ref, name);
    if (document.activeElement !== mod) showValue(mod, module);
    mod.disabled = (ref.value === '');
    let ok = running && (connected || name === '');
    ref.classList.toggle('status-bad', !ok);
    mod.classList.toggle('status-bad', !ok);
    if (ok && Date.now() > msgUntil) document.getElementById('gw_switch_msg').textContent = '';
  }
} else {
  // No reflector configured is RF-only operation, not a fault
  let rfOnly = !connected && !d.configured_ref;
  ref.textContent = rfOnly ? 'None (RF only)' : (d.connected_ref || '-');
  ref.className = rfOnly || connected ? '' : 'status-bad';
  mod.textContent = connected ? (d.connected_mod || '-') : (rfOnly ? '–' : '-');
}
r.textContent=d.radio_status||'unknown';
g.textContent=d.gateway_status||'unknown';
g.className=(g.textContent.toLowerCase()==='running')?'status-good':'status-bad';
r.className=(r.textContent.toLowerCase()==='listening')?'status-good':'status-bad';
}).catch(()=>{});}

// Picking a reflector or module switches to it at once: the configuration
// is saved and the gateway restarted
function switchReflector() {
  let ref = document.getElementById('gw_ref');
  let mod = document.getElementById('gw_mod');
  let msg = document.getElementById('gw_switch_msg');
  ref.blur(); mod.blur();
  ref.disabled = true; mod.disabled = true;
  ref.classList.remove('status-bad'); mod.classList.remove('status-bad');
  pending = {name: ref.value, module: mod.value, until: Date.now() + 30000};
  msg.textContent = 'switching…';
  let body = new FormData();
  body.append('csrf', CSRF);
  body.append('name', ref.value);
  body.append('module', mod.value);
  fetch('set_reflector.php', {method: 'POST', body})
    .then(r => r.json().catch(() => ({ok: false, error: 'Unexpected response (HTTP ' + r.status + ')'})))
    .then(d => { if (!d.ok) throw new Error(d.error || 'Switching failed'); })
    .catch(e => {
      pending = null;
      ref.disabled = false; mod.disabled = false;
      msg.textContent = e.message;
      msgUntil = Date.now() + 10000;
      updateStatus();
    });
}
if (document.getElementById('gw_ref').tagName === 'SELECT') {
  document.getElementById('gw_ref').addEventListener('change', switchReflector);
  document.getElementById('gw_mod').addEventListener('change', switchReflector);
}

// All values from the log are escaped with esc() before they go into HTML:
// call signs and text messages come from RF and from the reflector.
function updateDashboard(){
$.getJSON('get_lastheard.php',data=>{
if(!Array.isArray(data))return;
let rows='';
data.forEach(e=>{
let rf = e.type === 'RF';
let src = qrzLink(e.src) + (e.gnss ? ' &#128752;' : '');

// Bit error rate before error correction, in %. The colors are set for
// packets, which are lost whole if one frame fails: clean under 0.3%,
// occasional losses up to 1.5%, many above. Voice tolerates more, since a
// bad frame is only a brief glitch, so orange or red on voice means
// marginal rather than broken.
let ber = '<td></td>';
if (rf && Number.isFinite(e.mer)) {
  let v = e.mer;
  let c = v < 0.3 ? 'mer-good' : v < 1.5 ? 'mer-warn' : 'mer-bad';
  ber = `<td class="${c}">${v.toFixed(1)} %</td>`;
}

let iface = rf ? 'RF' : 'Internet';
// Channel access number: almost always 0, so only shown when it isn't
let can = e.can ? ` <span class="badge badge-can" title="Channel access number">CAN ${esc(e.can)}</span>` : '';
let type = e.subtype === 'Packet' ? (e.smsMessage != null ? 'Text' : 'Packet') : esc(e.subtype);

// A call still on the air: its running time, marked
let duration = e.live ? `<span class="on-air" title="On the air"><span class="on-air-dot">●</span> ${esc(e.duration)}</span>` : esc(e.duration);
let cls = e.live ? ' class="live"' : (e.subtype === 'Packet' ? ' class="packet"' : '');

rows += `<tr${cls}>
  <td>${esc(e.time)}</td>
  <td>${src}</td>
  <td>${esc(e.dst)}${can}</td>
  <td>${iface}</td>
  <td>${type}</td>
  ${ber}
  <td>${duration}</td>
</tr>`;
});
if (!data.length) rows = '<tr class="empty"><td colspan="7">No transmissions in the log yet.</td></tr>';
$('#lastheard tbody').html(rows);
fitRows();
});}



// Editing the Transceiver card: the settings are saved together, checked by
// m17-gateway first, and the gateway restarted once
(function() {
  const form = document.getElementById('radio_form');
  if (!form) return;
  const view = document.getElementById('radio_view');
  const edit = document.getElementById('radio_edit');
  const msg = document.getElementById('radio_msg');
  const show = editing => {
    view.hidden = editing;
    form.hidden = !editing;
    edit.hidden = editing;
    msg.textContent = '';
    msg.classList.remove('status-bad');
    fitRows();
  };
  // Fields only for when a switch is off (the receive gains with the AGC):
  // hidden, and not sent, while it is on
  const sync = () => {
    form.querySelectorAll('[data-without]').forEach(el => {
      const sw = form.elements[el.dataset.without];
      const on = sw && sw.value === 'true';
      el.hidden = on;
      el.querySelectorAll('select, input').forEach(i => i.disabled = on);
    });
    fitRows();
  };
  form.addEventListener('change', sync);
  sync();
  edit.addEventListener('click', e => { e.preventDefault(); show(true); });
  document.getElementById('radio_cancel').addEventListener('click', () => { form.reset(); sync(); show(false); });
  form.addEventListener('submit', e => {
    e.preventDefault();
    const buttons = form.querySelectorAll('button');
    buttons.forEach(b => b.disabled = true);
    msg.classList.remove('status-bad');
    msg.textContent = 'checking and restarting the gateway…';
    const body = new FormData(form);
    body.append('csrf', CSRF);
    fetch('set_radio.php', {method: 'POST', body})
      .then(r => r.json().catch(() => ({ok: false, error: 'Unexpected response (HTTP ' + r.status + ')'})))
      .then(d => {
        if (!d.ok) {
          let text = d.error || 'Saving failed';
          if (d.errors && d.errors.length) text += ' ' + d.errors.join(' ');
          throw new Error(text);
        }
        if (!d.changed || !d.changed.length) {
          msg.textContent = 'Nothing changed.';
          buttons.forEach(b => b.disabled = false);
          return;
        }
        msg.textContent = 'Saved: ' + d.changed.join(', ') + '. The gateway restarted.';
        // The card is made by the server: show the new values
        setTimeout(() => location.reload(), 1500);
      })
      .catch(e => {
        msg.classList.add('status-bad');
        msg.textContent = e.message;
        buttons.forEach(b => b.disabled = false);
      });
  });
})();

// The System card: the Pi's state every 5 s, the clock every second
let clockOffset = null, clockFormat = null;
const bytes = n => n >= 1e9 ? (n / 1e9).toFixed(1) + ' GB' : Math.round(n / 1e6) + ' MB';
function uptimeText(s) {
  const d = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.floor(s % 3600 / 60);
  return 'up ' + (d ? `${d} d ${h} h` : h ? `${h} h ${m} m` : `${m} m`);
}
function tickClock() {
  if (clockOffset === null) return;
  document.getElementById('sys_time').textContent = clockFormat.format(new Date(Date.now() + clockOffset));
}
function updateSystem() {
  fetch('get_system.php').then(r => r.json()).then(d => {
    const set = (id, v) => { document.getElementById(id).textContent = v ?? '–'; };
    set('sys_model', d.model);
    set('sys_cpu', d.cpu === null ? null : d.cpu + ' %');
    const t = document.getElementById('sys_temp');
    t.textContent = d.temp === null ? '' : d.temp.toFixed(1) + ' °C';
    // The Pi slows down from 80 °C (85 °C on later firmware)
    t.className = 'kv-note' + (d.temp >= 80 ? ' status-bad' : d.temp >= 70 ? ' temp-warn' : '');
    set('sys_mem', d.mem_total ? `${bytes(d.mem_used)} / ${bytes(d.mem_total)}` : null);
    set('sys_disk', d.disk_total ? `${bytes(d.disk_used)} / ${bytes(d.disk_total)}` : null);
    const up = document.getElementById('sys_up');
    up.textContent = d.ntp === false ? 'clock not synchronized' : (d.uptime === null ? '' : uptimeText(d.uptime));
    up.className = 'kv-note' + (d.ntp === false ? ' status-bad' : '');
    document.querySelectorAll('.sys-power').forEach(e => e.hidden = !d.undervoltage);
    // The Pi's clock, in the dashboard's time zone, ticked on by the page
    clockOffset = d.now - Date.now();
    if (!clockFormat) {
      try {
        clockFormat = new Intl.DateTimeFormat(<?= json_encode($config['unit_system'] === 'metric' ? 'en-GB' : 'en-US') ?>,
          {timeZone: d.timezone, hour: '2-digit', minute: '2-digit', second: '2-digit', timeZoneName: 'short'});
      } catch (e) {
        clockFormat = new Intl.DateTimeFormat(undefined, {hour: '2-digit', minute: '2-digit', second: '2-digit'});
      }
    }
    tickClock();
  }).catch(() => {});
}

$(function(){updateStatus();updateDashboard();updateSystem();
setInterval(updateSystem,5000);
setInterval(tickClock,1000);
setInterval(updateStatus,2000);
setInterval(updateDashboard,2000);});
</script>
<?php include 'footer.php'; ?>
