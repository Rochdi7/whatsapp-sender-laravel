<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>WhatsApp Manual Sender — Laravel</title>
<style>
  :root {
    --bg: #f6f8fa; --card: #ffffff; --border: #e5e7eb; --text: #1f2937;
    --muted: #6b7280; --primary: #25d366; --danger: #ef4444; --warn: #f59e0b;
    --ok: #16a34a; --info: #0369a1; --fax: #fff3e0; --contacted: #fef9c3;
  }
  *{box-sizing:border-box} body{margin:0;background:var(--bg);font:14px/1.5 system-ui,sans-serif;color:var(--text)}
  .container{max-width:1100px;margin:0 auto;padding:20px}
  h1{font-size:22px;margin:0 0 4px} .sub{color:var(--muted);margin:0 0 20px}
  .card{background:var(--card);border:1px solid var(--border);border-radius:8px;padding:16px;margin-bottom:16px}
  .card h2{font-size:15px;margin:0 0 12px}
  label{display:block;font-weight:600;font-size:12px;margin:8px 0 4px;color:#374151}
  input[type=text],input[type=number],textarea,select{width:100%;padding:8px 10px;border:1px solid var(--border);border-radius:4px;font:13px system-ui,sans-serif}
  textarea{min-height:120px;resize:vertical;font-family:ui-monospace,monospace}
  .row{display:flex;gap:12px;flex-wrap:wrap}
  .row > *{flex:1;min-width:180px}
  .btn{padding:8px 16px;border:none;border-radius:4px;font-weight:600;font-size:13px;cursor:pointer;color:#fff}
  .btn-primary{background:var(--primary)} .btn-danger{background:var(--danger)} .btn-warn{background:var(--warn)}
  .btn-ghost{background:none;color:var(--muted);border:1px solid var(--border)}
  .btn:disabled{opacity:.5;cursor:not-allowed}
  .tabs{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:16px}
  .tabs button{padding:8px 16px;border:none;background:none;cursor:pointer;font-weight:600;font-size:13px;color:var(--muted);margin-bottom:-2px;border-bottom:2px solid transparent}
  .tabs button.active{color:var(--primary);border-bottom-color:var(--primary)}
  table{width:100%;border-collapse:collapse;font-size:12px}
  th,td{padding:6px 8px;text-align:left;border-top:1px solid var(--border)}
  th{background:var(--bg);font-size:11px;text-transform:uppercase;letter-spacing:.3px;color:var(--muted)}
  .badge{display:inline-block;padding:2px 7px;border-radius:10px;font-size:10px;font-weight:700;letter-spacing:.3px;color:#fff}
  .b-fax{background:#ef6c00} .b-contacted{background:#ca8a04} .b-sent{background:var(--ok)} .b-failed{background:var(--danger)} .b-skipped{background:#6b7280} .b-pending{background:#9ca3af} .b-sending{background:var(--info)}
  .banner{padding:10px 14px;border-radius:6px;margin-bottom:12px;font-size:12px;line-height:1.5}
  .banner-warn{background:#fff8e1;border:1px solid #ffe082;color:#6d5600}
  .banner-info{background:#e0f2fe;border:1px solid #7dd3fc;color:#075985}
  .status-running{background:#dbeafe;color:#0369a1} .status-paused{background:#fef3c7;color:#92400e}
  .status-completed{background:#dcfce7;color:#166534} .status-stopped{background:#f3f4f6;color:#6b7280}
  code{background:#f3f4f6;padding:1px 5px;border-radius:3px;font-size:12px}
  .progress{background:var(--bg);height:10px;border-radius:5px;overflow:hidden;margin:8px 0}
  .progress > div{height:100%;background:var(--primary);transition:width .3s}
  .check{display:flex;align-items:center;gap:8px;font-weight:600;font-size:13px}
  .check input{width:auto}

  /* ---- Send animations ---- */
  @keyframes pulse-row {
    0%   { background: rgba(37, 211, 102, .25); box-shadow: inset 3px 0 0 var(--primary); }
    50%  { background: rgba(37, 211, 102, .55); box-shadow: inset 6px 0 0 var(--primary); }
    100% { background: rgba(37, 211, 102, .25); box-shadow: inset 3px 0 0 var(--primary); }
  }
  .row-sending { animation: pulse-row 1.2s ease-in-out infinite; }
  .row-sent-flash { animation: sent-flash .9s ease-out 1; }
  @keyframes sent-flash {
    0%   { background: rgba(22, 163, 74, .55); transform: scale(1); }
    40%  { background: rgba(22, 163, 74, .35); }
    100% { background: transparent;           transform: scale(1); }
  }

  @keyframes bounce-dot {
    0%, 80%, 100% { transform: scale(0); opacity: .4; }
    40%           { transform: scale(1); opacity: 1;  }
  }
  .dots { display:inline-flex; gap:4px; margin-left:8px; vertical-align:middle; }
  .dots span {
    width:6px; height:6px; background:var(--primary); border-radius:50%;
    display:inline-block; animation: bounce-dot 1.2s infinite ease-in-out both;
  }
  .dots span:nth-child(1){ animation-delay:-.32s }
  .dots span:nth-child(2){ animation-delay:-.16s }

  /* Live "sending" banner that slides in across the top of the send panel */
  @keyframes slide-in {
    from { transform: translateY(-10px); opacity: 0; }
    to   { transform: translateY(0);     opacity: 1; }
  }
  #send-live {
    display:none; align-items:center; gap:10px; padding:12px 16px; margin-bottom:12px;
    background: linear-gradient(90deg, #dcfce7, #a7f3d0); border:1px solid #86efac;
    border-radius:8px; font-weight:600; color:#166534; font-size:13px;
    animation: slide-in .3s ease-out;
  }
  #send-live .spin {
    width:16px; height:16px; border:2.5px solid var(--primary); border-top-color:transparent;
    border-radius:50%; animation: spin 0.8s linear infinite;
  }
  @keyframes spin { to { transform: rotate(360deg); } }

  /* Ripple effect fired on each successful send — floats a checkmark */
  .sent-ripple {
    position: fixed; top: 20px; right: 20px; z-index: 9999;
    background: #16a34a; color: white; padding: 10px 16px; border-radius: 6px;
    font-weight: 600; font-size: 13px; box-shadow: 0 4px 12px rgba(0,0,0,.2);
    animation: ripple 2.2s ease-out forwards;
  }
  @keyframes ripple {
    0%   { transform: translateX(40px); opacity: 0; }
    12%  { transform: translateX(0);    opacity: 1; }
    80%  { transform: translateX(0);    opacity: 1; }
    100% { transform: translateX(40px); opacity: 0; }
  }
</style>
</head>
<body>
<div class="container">
  <h1>WhatsApp Manual Sender</h1>
  <p class="sub">Laravel port — drives WhatsApp Desktop via <code>whatsapp://</code> URI + SendKeys automation. No QR / bridge needed.</p>

  <div class="banner banner-warn">
    ⚠ Use a secondary phone number. Bulk sending can get your WhatsApp account banned. This tool automates keyboard/clipboard — don't touch mouse/keyboard while a campaign is running.
  </div>

  <div class="tabs">
    <button id="tab-send"      class="active" onclick="switchTab('send')">Send Campaign</button>
    <button id="tab-campaigns"                onclick="switchTab('campaigns')">Campaigns <span id="camp-count">0</span></button>
    <button id="tab-debug"                    onclick="switchTab('debug')">Debug</button>
  </div>

  {{-- SEND TAB --}}
  <div id="panel-send">
    <div class="card">
      <h2>1. Recipients (one per line: <code>phone[,business]</code>)</h2>
      <textarea id="recipients" placeholder="+212612345678,Business Name&#10;0661234567,Another Business&#10;0524433253"></textarea>
      <div id="recipient-count" style="font-size:12px;color:var(--muted);margin-top:6px"></div>
    </div>

    <div class="card">
      <h2>2. Message template</h2>
      <textarea id="message" placeholder="Bonjour {business},&#10;&#10;Je suis..."></textarea>
      <div style="font-size:11px;color:var(--muted);margin-top:4px">Placeholders: <code>{business}</code>, <code>{phone}</code></div>
    </div>

    <div class="card">
      <h2>3. Options</h2>
      <div class="row">
        <div><label>Campaign name</label><input type="text" id="name" placeholder="e.g. Agencies Marrakech Apr-26"></div>
        <div><label>Delay min (s)</label><input type="number" id="delayMin" value="45" min="30"></div>
        <div><label>Delay max (s)</label><input type="number" id="delayMax" value="90" min="40"></div>
        <div><label>Launch wait (s)</label><input type="number" id="launchWait" value="7" min="3" max="30"></div>
      </div>
      <div style="margin-top:12px">
        <label class="check">
          <input type="checkbox" id="attachEnable" onchange="document.getElementById('attachPath').disabled=!this.checked">
          Attach PDF to each message
        </label>
        <input type="text" id="attachPath" disabled
               value="C:\Users\ASUS\Desktop\Projects\google-maps-scraper\CodeSommet_Presentation_Client.pdf"
               style="font-family:ui-monospace,monospace;margin-top:6px">
        <div style="font-size:11px;color:var(--muted);margin-top:4px">The message text becomes the PDF caption.</div>
      </div>
    </div>

    <div class="card">
      <div id="send-live">
        <div class="spin"></div>
        <div id="send-live-text">Sending…</div>
      </div>
      <div class="row" style="align-items:center">
        <button class="btn btn-primary" id="btn-start" onclick="startSending()">Start Sending</button>
        <button class="btn btn-warn"    id="btn-pause" onclick="pauseSending()" style="display:none">Pause</button>
        <button class="btn btn-primary" id="btn-resume" onclick="resumeSending()" style="display:none">Resume</button>
        <button class="btn btn-danger"  id="btn-stop" onclick="stopSending()" style="display:none">Stop</button>
      </div>
      <div id="progress-wrap" style="display:none;margin-top:12px">
        <div id="progress-text">0/0</div>
        <div class="progress"><div id="progress-fill" style="width:0%"></div></div>
        <div id="next-send-in" style="font-size:11px;color:var(--muted)"></div>
      </div>
    </div>

    <div class="card">
      <h2>Recipients preview</h2>
      <div style="max-height:320px;overflow-y:auto">
        <table><thead><tr><th>Phone</th><th>Business</th><th>Status</th><th>Time</th></tr></thead>
          <tbody id="preview-tbody"><tr><td colspan="4" style="color:var(--muted);padding:20px;text-align:center">— load recipients above —</td></tr></tbody>
        </table>
      </div>
    </div>
  </div>

  {{-- CAMPAIGNS TAB --}}
  <div id="panel-campaigns" style="display:none">
    <div class="card">
      <div style="display:flex;justify-content:space-between;align-items:center">
        <h2 style="margin:0">Your campaigns</h2>
        <button class="btn btn-ghost" onclick="loadCampaigns()">Refresh</button>
      </div>
      <div id="campaigns-list" style="margin-top:12px">Loading…</div>
    </div>
  </div>

  {{-- DEBUG TAB --}}
  <div id="panel-debug" style="display:none">
    <div class="card">
      <h2>Single test-send (diagnostic)</h2>
      <p style="font-size:12px;color:var(--muted)">Runs the exact send flow for ONE phone synchronously and reports each step's success. Use this to verify PowerShell / clipboard / SendKeys work.</p>
      <div class="row">
        <div><label>Phone</label><input type="text" id="dbg-phone" placeholder="+212612345678"></div>
        <div><label>Launch wait (s)</label><input type="number" id="dbg-launch" value="7"></div>
      </div>
      <label>Message</label>
      <textarea id="dbg-message" placeholder="Test message">Test from Laravel auto-sender</textarea>
      <label class="check" style="margin-top:8px">
        <input type="checkbox" id="dbg-attach-enable" onchange="document.getElementById('dbg-attach').disabled=!this.checked">
        Attach PDF
      </label>
      <input type="text" id="dbg-attach" disabled style="font-family:ui-monospace,monospace;margin-top:6px"
             value="C:\Users\ASUS\Desktop\Projects\google-maps-scraper\CodeSommet_Presentation_Client.pdf">
      <div style="margin-top:12px"><button class="btn btn-primary" onclick="debugTestSend()">Run test</button></div>
      <pre id="dbg-output" style="background:#111;color:#0f0;padding:12px;border-radius:4px;margin-top:12px;display:none;overflow-x:auto;font-size:12px"></pre>
    </div>
    <div class="card">
      <h2>Environment check</h2>
      <div id="env-check">Loading…</div>
    </div>
  </div>
</div>

<script>
const FAX_REGEX = /^2125/;
function isFax(p){ if(!p)return false; const s=String(p).replace(/[\s\-+\(\)]/g,''); if(FAX_REGEX.test(s))return true; return s.length===10&&s.startsWith('05'); }
function normPhone(p){ let s=String(p||'').replace(/[\s\-+\(\)]/g,''); if(s.length===10&&/^0[567]/.test(s))s='212'+s.slice(1); return s; }
function escapeHtml(s){ return String(s??'').replace(/[&<>\"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'})[c]); }

// Centralized fetch: always sends `Accept: application/json` + `X-Requested-With`
// so Laravel returns JSON (including validation errors) instead of the HTML
// redirect it produces for "browser" POSTs. Also auto-stringifies JSON bodies.
async function api(url, opts = {}){
  const headers = Object.assign({
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }, opts.headers || {});
  let body = opts.body;
  if (body && typeof body === 'object' && !(body instanceof FormData)){
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(body);
  }
  const r = await fetch(url, Object.assign({}, opts, { headers, body }));
  let data = null;
  const ct = r.headers.get('content-type') || '';
  if (ct.includes('application/json')) {
    try { data = await r.json(); } catch(_) {}
  } else {
    // Not JSON — surface the raw text so we can see what went wrong.
    const text = await r.text();
    data = { _nonJson: true, _status: r.status, _text: text.slice(0, 500) };
  }
  return { ok: r.ok, status: r.status, data };
}
function apiError(res){
  if (!res) return 'unknown error';
  if (res.data && res.data._nonJson) return 'Server returned HTML (status '+res.status+') — check Laravel log';
  if (res.data && res.data.error) return res.data.error;
  if (res.data && res.data.message) return res.data.message;
  if (res.data && res.data.errors) {
    const flat = [];
    for (const k in res.data.errors) flat.push(k+': '+res.data.errors[k].join(', '));
    return flat.join(' | ');
  }
  return 'HTTP '+res.status;
}

let recipients = [];
let contactedSet = new Set();
let pollTimer = null;
let currentTab = 'send';

// ---- Tab switching ---------------------------------------------------------
function switchTab(t){
  currentTab = t;
  ['send','campaigns','debug'].forEach(x=>{
    document.getElementById('tab-'+x).classList.toggle('active', x===t);
    document.getElementById('panel-'+x).style.display = x===t?'':'none';
  });
  if (t==='campaigns') loadCampaigns();
  if (t==='debug') envCheck();
}

// ---- Recipients ------------------------------------------------------------
function parseRecipients(){
  const text = document.getElementById('recipients').value.trim();
  recipients = [];
  if (!text) return;
  for (const line of text.split(/\r?\n/)){
    const t = line.trim(); if (!t) continue;
    const parts = t.split(',').map(p=>p.trim());
    recipients.push({ phone: parts[0], business: parts[1]||'', status:'pending', time:'' });
  }
  renderPreview();
}
document.getElementById('recipients').addEventListener('input', parseRecipients);

function renderPreview(currentPhone){
  const tbody = document.getElementById('preview-tbody');
  if (!recipients.length){ tbody.innerHTML = '<tr><td colspan="4" style="color:var(--muted);padding:20px;text-align:center">— load recipients above —</td></tr>'; document.getElementById('recipient-count').textContent=''; return; }
  const fax = recipients.filter(r=>isFax(r.phone)).length;
  const contacted = recipients.filter(r=>!isFax(r.phone) && contactedSet.has(normPhone(r.phone))).length;
  const mobile = recipients.length - fax;
  document.getElementById('recipient-count').innerHTML =
    `<strong>${recipients.length}</strong> total — `+
    `<span style="color:var(--ok);font-weight:600">${mobile} mobile</span>`+
    (fax?` · <span style="color:#ef6c00;font-weight:600">${fax} fax (skipped)</span>`:'')+
    (contacted?` · <span style="color:#ca8a04;font-weight:600">${contacted} already contacted</span>`:'');

  const curNorm = currentPhone ? normPhone(currentPhone) : '';

  tbody.innerHTML = recipients.map(r=>{
    const f = isFax(r.phone);
    const c = !f && contactedSet.has(normPhone(r.phone));
    const isSending = (r.status === 'sending') || (curNorm && normPhone(r.phone) === curNorm);
    const justSent = !!r._flashSent;
    if (justSent) r._flashSent = false; // one-shot
    const rowClass = isSending ? 'row-sending' : (justSent ? 'row-sent-flash' : '');
    const bgStyle = f ? 'background:var(--fax)' : (c ? 'background:var(--contacted)' : '');
    const st = f ? 'skipped' : (r.status || 'pending');
    const badges = (f ? '<span class="badge b-fax">FAX</span>' : '')
                 + (c ? ' <span class="badge b-contacted">CONTACTED</span>' : '')
                 + (isSending ? ' <span class="dots"><span></span><span></span><span></span></span>' : '');
    return `<tr class="${rowClass}" style="${bgStyle}">
      <td style="font-family:ui-monospace,monospace">${escapeHtml(r.phone)} ${badges}</td>
      <td>${escapeHtml(r.business||'--')}</td>
      <td><span class="badge b-${st}">${st}</span></td>
      <td style="color:var(--muted)">${escapeHtml(r.time||'--')}</td>
    </tr>`;
  }).join('');
}

// Toast shown in the top-right whenever a new message flips to "sent".
function showSentToast(phone, business){
  const el = document.createElement('div');
  el.className = 'sent-ripple';
  el.textContent = '✓ Sent to ' + (business || phone);
  document.body.appendChild(el);
  setTimeout(()=>el.remove(), 2300);
}

async function refreshContacted(){
  const r = await api('/contacted-phones');
  if (r.ok && r.data && r.data.phones){
    contactedSet = new Set(r.data.phones);
    renderPreview();
  }
}

// ---- Start / pause / resume / stop ----------------------------------------
function fillMessage(tmpl, r){ return tmpl.replace(/\{business\}/g, r.business||r.phone).replace(/\{phone\}/g, r.phone); }

async function startSending(){
  parseRecipients();
  const tmpl = document.getElementById('message').value.trim();
  if (!recipients.length) return alert('Load recipients first.');
  if (!tmpl) return alert('Write a message.');

  const fax = recipients.filter(r=>isFax(r.phone));
  const sendable = recipients.filter(r=>!isFax(r.phone));
  if (fax.length && !confirm(`${fax.length} fax/landline number(s) will be skipped. ${sendable.length} mobile will get the message.\n\nContinue?`)) return;
  if (!sendable.length) return alert('No mobile numbers.');

  let attach='';
  if (document.getElementById('attachEnable').checked){
    attach = document.getElementById('attachPath').value.trim();
    if (!attach) return alert('No PDF path set.');
    if (!confirm(`Attach this PDF to every message?\n\n${attach}\n\nContinue?`)) return;
  }

  const messages = sendable.map(r=>({ phone:r.phone, business:r.business||'', message:fillMessage(tmpl,r) }));
  const payload = {
    name: document.getElementById('name').value || undefined,
    delayMin: +document.getElementById('delayMin').value||45,
    delayMax: +document.getElementById('delayMax').value||90,
    launchWait: +document.getElementById('launchWait').value||7,
    attachmentPath: attach || undefined,
    messages,
  };

  const r = await api('/start', { method:'POST', body: payload });
  if (!r.ok){ return alert('Start failed: ' + apiError(r)); }
  document.getElementById('progress-wrap').style.display='';
  document.getElementById('btn-start').disabled=true;
  document.getElementById('btn-pause').style.display='';
  document.getElementById('btn-stop').style.display='';
  startPolling();
}

async function pauseSending(){ await api('/pause',{method:'POST'}); document.getElementById('btn-pause').style.display='none'; document.getElementById('btn-resume').style.display=''; }
async function resumeSending(){ await api('/resume',{method:'POST'}); document.getElementById('btn-pause').style.display=''; document.getElementById('btn-resume').style.display='none'; }
async function stopSending(){ if(!confirm('Stop sending? Remaining can be resumed later.'))return; await api('/stop',{method:'POST'}); }

let pollTicksWithoutRunning = 0;
let sawRunning = false;
function startPolling(){
  if(pollTimer) clearInterval(pollTimer);
  pollTicksWithoutRunning = 0;
  sawRunning = false;
  pollTimer = setInterval(poll, 1500);
  poll();
}

// Track which phones we've already toasted this session so the same "sent"
// message doesn't spam the top-right on every poll tick.
const toastedPhones = new Set();

async function poll(){
  try {
    const res = await api('/status'); if(!res.ok || !res.data) return;
    const d = res.data;
    const total = d.total || recipients.length;
    const processed = (d.sent||0) + (d.failed||0);
    const pct = total ? Math.round(processed*100/total) : 0;

    document.getElementById('progress-text').textContent = `${processed}/${total} (${d.sent||0} sent, ${d.failed||0} failed)`;
    document.getElementById('progress-fill').style.width = pct+'%';

    const nextTxt = d.next_send_in != null ? `Next in ${d.next_send_in}s` : '';
    const curTxt  = d.current ? ` · sending to ${d.current}` : '';
    document.getElementById('next-send-in').textContent = nextTxt + curTxt;

    // Live banner.
    const live = document.getElementById('send-live');
    const liveText = document.getElementById('send-live-text');
    if (d.running) {
      live.style.display = 'flex';
      if (d.current) {
        liveText.textContent = 'Sending to ' + d.current + ' (' + processed + '/' + total + ')';
      } else if (d.next_send_in != null) {
        liveText.textContent = 'Waiting ' + d.next_send_in + 's before next send (' + processed + '/' + total + ')';
      } else {
        liveText.textContent = 'Preparing… (' + processed + '/' + total + ')';
      }
    } else {
      live.style.display = 'none';
    }

    // Sync recipients from backend — important when the page is reloaded
    // mid-campaign: the local `recipients` array would otherwise be empty
    // and the preview table would just show "— load recipients above —".
    if (Array.isArray(d.messages) && d.messages.length) {
      if (!recipients.length) {
        // Fresh-load reconstruction — adopt backend's list verbatim.
        recipients = d.messages.map(m => ({
          phone: m.phone, business: m.business || '',
          status: m.status || 'pending', time: m.sentAt || '',
        }));
      } else {
        // Merge status updates by normalized phone; detect sent transitions
        // so we can fire the toast + flash animation exactly once.
        for (const m of d.messages) {
          const key = normPhone(m.phone);
          let match = recipients.find(r => normPhone(r.phone) === key);
          if (!match) {
            // Backend knows about a phone we don't — append so the preview
            // stays truthful (e.g. after a resume with more messages).
            match = { phone: m.phone, business: m.business || '', status: 'pending', time: '' };
            recipients.push(match);
          }
          const prev = match.status;
          const next = m.status || 'pending';
          if (prev !== 'sent' && next === 'sent' && !toastedPhones.has(key)) {
            toastedPhones.add(key);
            match._flashSent = true;
            showSentToast(m.phone, m.business || match.business);
          }
          match.status = next;
          match.time = m.sentAt || m.time || '';
          if (m.business) match.business = m.business;
        }
      }
      renderPreview(d.current);
    } else {
      renderPreview(d.current);
    }

    if (d.running) {
      sawRunning = true;
      pollTicksWithoutRunning = 0;
    } else {
      pollTicksWithoutRunning++;
      // Grace period: the background worker can take 1–2 seconds to launch.
      // Only consider the campaign "actually done" once either:
      //   (a) we saw running=true at least once, OR
      //   (b) we've waited ~15s (10 ticks × 1.5s) after /start without the
      //       worker ever showing up — in which case something is wrong.
      const finished = sawRunning || pollTicksWithoutRunning >= 10;
      if (finished) {
        clearInterval(pollTimer); pollTimer = null;
        document.getElementById('btn-start').disabled = false;
        document.getElementById('btn-pause').style.display = 'none';
        document.getElementById('btn-resume').style.display = 'none';
        document.getElementById('btn-stop').style.display = 'none';
        document.getElementById('send-live').style.display = 'none';
        refreshContacted(); loadCampaigns();
        if (!sawRunning) {
          alert('Worker did not start. Check storage/app/wa-spawn.log and storage/app/wa-worker-<id>.log for errors. Also verify `php artisan wa:run-campaign <id>` runs manually.');
        }
      }
    }
  } catch(_) {}
}

// ---- Campaigns tab ---------------------------------------------------------
async function loadCampaigns(){
  const container = document.getElementById('campaigns-list');
  const r = await api('/campaigns');
  if (!r.ok || !Array.isArray(r.data)){
    container.innerHTML = '<div style="color:var(--danger)">Failed to load: '+apiError(r)+'</div>';
    return;
  }
  const list = r.data;
  document.getElementById('camp-count').textContent = list.length;
  if (!list.length){ container.innerHTML = '<div style="color:var(--muted);text-align:center;padding:20px">No campaigns yet.</div>'; return; }
  container.innerHTML = list.map(c=>{
      const pct = c.total?Math.round((c.sent+c.failed)*100/c.total):0;
      const canResume = c.pending>0 && c.status!=='running';
      return `<div style="border:1px solid var(--border);border-radius:6px;padding:14px;margin-bottom:10px">
        <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:8px">
          <div>
            <div style="font-weight:600;font-size:14px">${escapeHtml(c.name)} ${c.attachmentPath?'<span class="badge" style="background:#f59e0b">+PDF</span>':''}</div>
            <div style="font-size:11px;color:var(--muted)">Created ${c.createdAt||''} · Updated ${c.updatedAt||''}</div>
          </div>
          <span class="badge status-${c.status}">${(c.status||'').toUpperCase()}</span>
        </div>
        <div style="font-size:12px;margin-bottom:6px">Total <strong>${c.total}</strong> · Sent <strong style="color:var(--ok)">${c.sent}</strong> · Failed <strong style="color:var(--danger)">${c.failed}</strong> · Pending <strong style="color:var(--warn)">${c.pending}</strong></div>
        <div class="progress"><div style="width:${pct}%"></div></div>
        <div style="display:flex;gap:8px;margin-top:8px">
          ${canResume?`<button class="btn btn-primary" onclick="resumeCamp('${c.id}')">Resume (${c.pending} left)</button>`:''}
          <button class="btn btn-ghost" onclick="deleteCamp('${c.id}')">Delete</button>
        </div>
      </div>`;
    }).join('');
}

async function resumeCamp(id){
  const r = await api('/resume-campaign', { method:'POST', body: { campaignId: id } });
  if (!r.ok){ return alert('Resume failed: ' + apiError(r)); }
  const d = r.data || {};
  alert(`Resumed. ${d.remaining || 0} messages left.`);
  switchTab('send');
  document.getElementById('progress-wrap').style.display='';
  document.getElementById('btn-start').disabled=true;
  document.getElementById('btn-pause').style.display='';
  document.getElementById('btn-stop').style.display='';
  startPolling();
}

async function deleteCamp(id){
  if (!confirm('Delete this campaign permanently?')) return;
  const r = await api('/delete-campaign?id='+encodeURIComponent(id), { method:'DELETE' });
  if (!r.ok){ return alert('Delete failed: ' + apiError(r)); }
  loadCampaigns();
}

// ---- Debug tab -------------------------------------------------------------
async function debugTestSend(){
  const phone = document.getElementById('dbg-phone').value.trim();
  if (!phone) return alert('Enter a phone.');
  const out = document.getElementById('dbg-output');
  out.style.display = '';
  out.textContent = 'Running… (WhatsApp Desktop must be open and logged in — don\'t touch your keyboard)\n';
  const body = {
    phone, message: document.getElementById('dbg-message').value,
    launchWait: +document.getElementById('dbg-launch').value||7,
  };
  if (document.getElementById('dbg-attach-enable').checked){
    body.attachmentPath = document.getElementById('dbg-attach').value.trim();
  }
  const r = await api('/debug/test-send', { method:'POST', body });
  out.textContent = r.ok ? JSON.stringify(r.data, null, 2) : ('ERROR: ' + apiError(r));
}

async function envCheck(){
  const el = document.getElementById('env-check');
  const results = [];
  for (const u of ['/status', '/contacted-phones', '/campaigns']) {
    const r = await api(u);
    results.push([u + ' endpoint', r.ok, r.ok ? '' : apiError(r)]);
  }
  el.innerHTML = results.map(([name,ok,err])=>`<div>${ok?'✓':'✗'} ${name}${err?' — '+escapeHtml(err):''}</div>`).join('');
}

// ---- Init ------------------------------------------------------------------
refreshContacted();
loadCampaigns();
// Resume polling if a campaign is already running (page reload).
(async()=>{
  const r = await api('/status');
  if (r.ok && r.data && r.data.running){
    document.getElementById('progress-wrap').style.display='';
    document.getElementById('btn-pause').style.display='';
    document.getElementById('btn-stop').style.display='';
    startPolling();
  }
})();
</script>
</body>
</html>
