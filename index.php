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
$power = $gateway_config['Radio']['Power'] ?? '';
$power = is_numeric($power) ? $power . ' dBm' : 'N/A';
?>
<div class="cards">
<section class="card"><h2>Transceiver info</h2>
<p>RX frequency <strong><?= h($rxfreq) ?></strong></p>
<p>TX frequency <strong><?= h($txfreq) ?></strong></p>
<p>Power <strong><?= h($power) ?></strong></p>
</section>
<section class="card"><h2>Gateway status</h2>
<p>Callsign <strong id="gw_callsign"><?= h($gateway_config['General']['Callsign'] ?? 'N/A') ?></strong></p>
<p>Gateway <strong id="gw_status" class="status-good"></strong></p>
<?php if ($admin): ?>
<p>Reflector <select id="gw_ref" class="input input-inline" title="Switching restarts the gateway">
<option value="">None (RF only)</option>
<?php foreach (reflectorNames() as $r): ?><option value="<?= h($r) ?>"><?= h($r) ?></option><?php endforeach; ?>
</select></p>
<p>Module <select id="gw_mod" class="input input-inline" title="Switching restarts the gateway">
<?php foreach (REFLECTOR_MODULES as $m): ?><option value="<?= $m ?>"><?= $m ?></option><?php endforeach; ?>
</select> <span id="gw_switch_msg" class="switch-msg"></span></p>
<?php else: ?>
<p>Reflector <strong id="gw_ref"></strong></p>
<p>Module <strong id="gw_mod"></strong> <a class="switch-msg" href="login.php?next=index.php">log in to change</a></p>
<?php endif; ?>
<p>Radio state <strong id="gw_radio" class="status-good"></strong></p>
</section></div>
<h2>Recent activity</h2>
<div class="table-card"><table id="lastheard">
<thead><tr>
<th>Time</th><th>Source</th><th>Destination</th><th>Interface</th>
<th>Type</th><th>CAN</th><th title="Bit error rate before error correction">BER</th><th>Duration</th>
</tr></thead><tbody></tbody></table></div>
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
  ref.textContent=d.connected_ref||'-';
  mod.textContent=d.connected_mod||'-';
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
let iface = e.type === 'RF' ? 'RF' : 'Internet';
let src = qrzLink(e.src) + (e.gnss ? ' &#128752;' : '');

// Bit error rate before error correction, in %. The colors are set for
// packets, which are lost whole if one frame fails: clean under 0.3%,
// occasional losses up to 1.5%, many above. Voice tolerates more, since a
// bad frame is only a brief glitch, so orange or red on voice means
// marginal rather than broken.
let ber = '<td></td>';
if (iface === 'RF' && Number.isFinite(e.mer)) {
  let v = e.mer;
  let c = v < 0.3 ? 'mer-good' : v < 1.5 ? 'mer-warn' : 'mer-bad';
  ber = `<td class="${c}">${v.toFixed(1)} %</td>`;
}

rows += `<tr${e.subtype === 'Packet' ? ' class="packet"' : ''}>
  <td>${esc(e.time)}</td>
  <td>${src}</td>
  <td>${esc(e.dst)}</td>
  <td>${iface}</td>
  <td>${esc(e.subtype)}</td>
  <td>${esc(e.can)}</td>
  ${ber}
  <td>${esc(e.duration)}</td>
</tr>`;
});
$('#lastheard tbody').html(rows);
});}

$(function(){updateStatus();updateDashboard();
setInterval(updateStatus,2000);
setInterval(updateDashboard,2000);});
</script>
<?php include 'footer.php'; ?>
