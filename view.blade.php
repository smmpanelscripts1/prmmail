<link rel="stylesheet" href="/assets/extensions/prmmail/admin.style.css?v=1.0.0">

<div class="prmmail-admin">
  <div class="row">
    <div class="col-xs-12">
      <div class="box box-primary">
        <div class="box-header with-border">
          <h3 class="box-title">PRM Mail</h3>
          <div class="box-tools pull-right">
            <span class="prmmail-pill" id="mail-state-pill">—</span>
          </div>
        </div>
        <div class="box-body">
          <p class="text-muted" style="margin-top:0">
            Hosting’den bağımsız opsiyonel mail. Varsayılan: <strong>SMTP relay</strong> (SES / SendGrid / Mailgun…).
            Full inbound (docker-mailserver) V2.
          </p>

          <div class="prmmail-grid" style="margin-bottom:14px">
            <div>
              <label><input type="checkbox" id="cfg-enabled"> Eklenti aktif</label>
            </div>
            <div>
              <label>Mod</label>
              <select class="form-control" id="cfg-mode">
                <option value="relay">relay (outbound)</option>
                <option value="full">full (inbound — yakında)</option>
                <option value="disabled">disabled</option>
              </select>
            </div>
          </div>

          <h4 style="color:#f3f4f6">SMTP Relay</h4>
          <div class="prmmail-grid">
            <div><label>Host</label><input class="form-control" id="cfg-host" placeholder="email-smtp.eu-west-1.amazonaws.com"></div>
            <div><label>Port</label><input class="form-control" type="number" id="cfg-port" value="587"></div>
            <div><label>Encryption</label>
              <select class="form-control" id="cfg-enc">
                <option value="tls">tls (STARTTLS)</option>
                <option value="ssl">ssl</option>
                <option value="none">none</option>
              </select>
            </div>
            <div><label>Username</label><input class="form-control" id="cfg-user" autocomplete="off"></div>
            <div><label>Password</label><input class="form-control" type="password" id="cfg-pass" placeholder="(değiştirmek için yaz)" autocomplete="new-password"></div>
            <div><label>From email</label><input class="form-control" id="cfg-from" placeholder="noreply@ornek.com"></div>
            <div><label>From name</label><input class="form-control" id="cfg-from-name" value="Peto Mail"></div>
            <div><label>SPF include</label><input class="form-control" id="cfg-spf" placeholder="amazonses.com"></div>
            <div><label>DMARC rua</label><input class="form-control" id="cfg-dmarc" placeholder="mailto:dmarc@ornek.com"></div>
          </div>

          <div style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">
            <button type="button" class="btn btn-success" id="btn-save">Kaydet</button>
            <button type="button" class="btn btn-primary" id="btn-test">Bağlantı test</button>
            <button type="button" class="btn btn-default" id="btn-send">Test mail gönder</button>
            <input class="form-control" id="cfg-test-to" placeholder="test@email.com" style="max-width:220px;display:inline-block">
          </div>
          <div class="prmmail-msg" id="cfg-msg"></div>
          <pre id="cfg-steps" style="margin-top:10px;display:none;max-height:180px;overflow:auto;padding:10px;font-size:12px"></pre>
        </div>
      </div>
    </div>
  </div>

  <div class="row">
    <div class="col-md-6">
      <div class="box box-default">
        <div class="box-header with-border">
          <h3 class="box-title">Mail domainleri</h3>
          <div class="box-tools pull-right">
            <button type="button" class="btn btn-xs btn-default" id="btn-import">Hosting’den aktar</button>
          </div>
        </div>
        <div class="box-body">
          <div class="input-group" style="margin-bottom:10px">
            <input class="form-control" id="dom-new" placeholder="ornek.com">
            <span class="input-group-btn">
              <button class="btn btn-primary" type="button" id="btn-dom-add">Ekle</button>
            </span>
          </div>
          <table class="table table-condensed">
            <thead><tr><th>Domain</th><th>DNS</th><th></th></tr></thead>
            <tbody id="dom-tbody"></tbody>
          </table>
          <div id="dns-box" style="display:none">
            <h4 style="color:#f3f4f6" id="dns-title">DNS</h4>
            <pre id="dns-pre" style="padding:10px;font-size:12px;max-height:220px;overflow:auto"></pre>
          </div>
        </div>
      </div>
    </div>
    <div class="col-md-6">
      <div class="box box-default">
        <div class="box-header with-border"><h3 class="box-title">Mailbox’lar</h3></div>
        <div class="box-body">
          <div class="prmmail-grid" style="margin-bottom:10px">
            <div><label>Local</label><input class="form-control" id="mb-local" placeholder="info"></div>
            <div><label>Domain</label><select class="form-control" id="mb-domain"></select></div>
            <div><label>Şifre</label><input class="form-control" type="password" id="mb-pass" autocomplete="new-password"></div>
            <div><label>Quota MB</label><input class="form-control" type="number" id="mb-quota" value="1024"></div>
          </div>
          <button type="button" class="btn btn-primary btn-sm" id="btn-mb-add">Mailbox oluştur</button>
          <div class="prmmail-msg" id="mb-msg"></div>
          <table class="table table-condensed" style="margin-top:12px">
            <thead><tr><th>Email</th><th>Quota</th><th></th></tr></thead>
            <tbody id="mb-tbody"></tbody>
          </table>
          <p class="text-muted small">
            Relay modunda mailbox kaydı panel envanteridir; gerçek IMAP/SMTP hesabı sağlayıcıda veya V2 full stack’te oluşur.
          </p>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  const base = '/extensions/prmmail';
  let cache = { config: {}, mailboxes: [] };

  function csrf() {
    const m = document.querySelector('meta[name="csrf-token"], meta[name="_token"]');
    if (m && m.content) return m.content;
    const input = document.querySelector('input[name="_token"]');
    return input ? input.value : '';
  }
  function esc(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }
  async function api(path, opts) {
    const token = csrf();
    const headers = {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': token,
      'X-Requested-With': 'XMLHttpRequest',
    };
    const init = Object.assign({ credentials: 'same-origin', headers }, opts || {});
    if (init.body && typeof init.body === 'string' && token) {
      try {
        const parsed = JSON.parse(init.body);
        if (parsed && typeof parsed === 'object' && !parsed._token) {
          parsed._token = token;
          init.body = JSON.stringify(parsed);
        }
      } catch (e) {}
    }
    const res = await fetch(base + path, init);
    const text = await res.text();
    let json = null; try { json = JSON.parse(text); } catch (e) {}
    if (!res.ok) throw new Error((json && (json.error || json.message)) || ('HTTP ' + res.status));
    return json;
  }

  function fill(cfg) {
    document.getElementById('cfg-enabled').checked = !!cfg.enabled;
    document.getElementById('cfg-mode').value = cfg.mode || 'relay';
    const r = cfg.relay || {};
    document.getElementById('cfg-host').value = r.host || '';
    document.getElementById('cfg-port').value = r.port || 587;
    document.getElementById('cfg-enc').value = r.encryption || 'tls';
    document.getElementById('cfg-user').value = r.username || '';
    document.getElementById('cfg-pass').value = '';
    document.getElementById('cfg-pass').placeholder = r.password_set ? '(kayıtlı — değiştirmek için yaz)' : '(boş)';
    document.getElementById('cfg-from').value = r.from_email || '';
    document.getElementById('cfg-from-name').value = r.from_name || 'Peto Mail';
    document.getElementById('cfg-spf').value = (cfg.dns && cfg.dns.spf_include) || '';
    document.getElementById('cfg-dmarc').value = (cfg.dns && cfg.dns.dmarc_rua) || '';
    const pill = document.getElementById('mail-state-pill');
    if (cfg.active) {
      pill.className = 'prmmail-pill is-on';
      pill.textContent = (cfg.mode || 'relay') + ' · aktif';
    } else {
      pill.className = 'prmmail-pill is-off';
      pill.textContent = 'kapalı';
    }
    renderDomains(cfg.domains || []);
  }

  function readConfig() {
    return {
      enabled: document.getElementById('cfg-enabled').checked,
      mode: document.getElementById('cfg-mode').value,
      relay: {
        host: document.getElementById('cfg-host').value.trim(),
        port: Number(document.getElementById('cfg-port').value || 587),
        encryption: document.getElementById('cfg-enc').value,
        username: document.getElementById('cfg-user').value.trim(),
        password: document.getElementById('cfg-pass').value,
        from_email: document.getElementById('cfg-from').value.trim(),
        from_name: document.getElementById('cfg-from-name').value.trim(),
      },
      dns: {
        spf_include: document.getElementById('cfg-spf').value.trim(),
        dmarc_rua: document.getElementById('cfg-dmarc').value.trim(),
      },
      domains: cache.config.domains || [],
    };
  }

  function renderDomains(domains) {
    const tb = document.getElementById('dom-tbody');
    const sel = document.getElementById('mb-domain');
    tb.innerHTML = '';
    sel.innerHTML = '';
    (domains || []).forEach(d => {
      const domain = d.domain || d;
      const tr = document.createElement('tr');
      tr.innerHTML = `<td><code>${esc(domain)}</code></td>
        <td><button type="button" class="btn btn-xs btn-default" data-dns="${esc(domain)}">DNS</button></td>
        <td><button type="button" class="btn btn-xs btn-danger" data-dom-del="${esc(domain)}">Sil</button></td>`;
      tb.appendChild(tr);
      const opt = document.createElement('option');
      opt.value = domain;
      opt.textContent = domain;
      sel.appendChild(opt);
    });
  }

  function renderMailboxes(rows) {
    const tb = document.getElementById('mb-tbody');
    tb.innerHTML = '';
    (rows || []).forEach(m => {
      const tr = document.createElement('tr');
      tr.innerHTML = `<td><code>${esc(m.email)}</code>${m.enabled ? '' : ' <span class="text-muted">(off)</span>'}</td>
        <td>${esc(m.quota_mb)} MB</td>
        <td><button type="button" class="btn btn-xs btn-danger" data-mb-del="${esc(m.id)}">Sil</button></td>`;
      tb.appendChild(tr);
    });
  }

  async function refresh() {
    const data = await api('/status');
    cache.config = data.config || {};
    cache.mailboxes = data.mailboxes || [];
    fill(cache.config);
    renderMailboxes(cache.mailboxes);
  }

  document.getElementById('btn-save').onclick = async () => {
    const msg = document.getElementById('cfg-msg');
    msg.className = 'prmmail-msg';
    try {
      const r = await api('/config', { method: 'POST', body: JSON.stringify(readConfig()) });
      cache.config = r.config || {};
      fill(cache.config);
      msg.textContent = 'Kaydedildi.';
      msg.className = 'prmmail-msg is-ok';
    } catch (e) {
      msg.textContent = e.message || String(e);
      msg.className = 'prmmail-msg is-fail';
    }
  };

  document.getElementById('btn-test').onclick = async () => {
    const msg = document.getElementById('cfg-msg');
    const steps = document.getElementById('cfg-steps');
    try {
      await api('/config', { method: 'POST', body: JSON.stringify(readConfig()) });
      const r = await api('/relay/test', { method: 'POST', body: '{}' });
      msg.textContent = r.detail || (r.ok ? 'OK' : 'FAIL');
      msg.className = 'prmmail-msg ' + (r.ok ? 'is-ok' : 'is-fail');
      steps.style.display = 'block';
      steps.textContent = (r.steps || []).join('\n');
    } catch (e) {
      msg.textContent = e.message || String(e);
      msg.className = 'prmmail-msg is-fail';
    }
  };

  document.getElementById('btn-send').onclick = async () => {
    const msg = document.getElementById('cfg-msg');
    try {
      await api('/config', { method: 'POST', body: JSON.stringify(readConfig()) });
      const to = document.getElementById('cfg-test-to').value.trim();
      const r = await api('/relay/send-test', { method: 'POST', body: JSON.stringify({ to }) });
      msg.textContent = r.detail || (r.ok ? 'OK' : 'FAIL');
      msg.className = 'prmmail-msg ' + (r.ok ? 'is-ok' : 'is-fail');
    } catch (e) {
      msg.textContent = e.message || String(e);
      msg.className = 'prmmail-msg is-fail';
    }
  };

  document.getElementById('btn-dom-add').onclick = async () => {
    const d = document.getElementById('dom-new').value.trim().toLowerCase();
    if (!d) return;
    const domains = (cache.config.domains || []).slice();
    if (domains.some(x => (x.domain || x) === d)) return;
    domains.push({ domain: d, server_uuid: null, note: '' });
    const body = readConfig();
    body.domains = domains;
    const r = await api('/config', { method: 'POST', body: JSON.stringify(body) });
    cache.config = r.config || {};
    fill(cache.config);
    document.getElementById('dom-new').value = '';
  };

  document.getElementById('btn-import').onclick = async () => {
    const r = await api('/domains/import-hosting', { method: 'POST', body: '{}' });
    cache.config.domains = r.domains || (r.config && r.config.domains) || [];
    fill(Object.assign({}, cache.config, { domains: cache.config.domains }));
    alert('Eklenen: ' + (r.added || 0));
  };

  document.getElementById('dom-tbody').addEventListener('click', async (ev) => {
    const del = ev.target.closest('[data-dom-del]');
    const dns = ev.target.closest('[data-dns]');
    if (del) {
      const d = del.getAttribute('data-dom-del');
      const domains = (cache.config.domains || []).filter(x => (x.domain || x) !== d);
      const body = readConfig();
      body.domains = domains;
      const r = await api('/config', { method: 'POST', body: JSON.stringify(body) });
      cache.config = r.config || {};
      fill(cache.config);
    }
    if (dns) {
      const d = dns.getAttribute('data-dns');
      const r = await api('/dns/' + encodeURIComponent(d));
      document.getElementById('dns-box').style.display = 'block';
      document.getElementById('dns-title').textContent = 'DNS — ' + d;
      document.getElementById('dns-pre').textContent = (r.records || [])
        .map(x => `${x.type}\t${x.name}\t${x.value}\n  # ${x.note}`).join('\n\n');
    }
  });

  document.getElementById('btn-mb-add').onclick = async () => {
    const msg = document.getElementById('mb-msg');
    msg.className = 'prmmail-msg';
    try {
      await api('/config', { method: 'POST', body: JSON.stringify(readConfig()) });
      const r = await api('/mailboxes', {
        method: 'POST',
        body: JSON.stringify({
          local_part: document.getElementById('mb-local').value.trim(),
          domain: document.getElementById('mb-domain').value,
          password: document.getElementById('mb-pass').value,
          quota_mb: Number(document.getElementById('mb-quota').value || 1024),
        }),
      });
      msg.textContent = 'Oluşturuldu: ' + (r.mailbox && r.mailbox.email);
      msg.className = 'prmmail-msg is-ok';
      document.getElementById('mb-pass').value = '';
      await refresh();
    } catch (e) {
      msg.textContent = e.message || String(e);
      msg.className = 'prmmail-msg is-fail';
    }
  };

  document.getElementById('mb-tbody').addEventListener('click', async (ev) => {
    const del = ev.target.closest('[data-mb-del]');
    if (!del) return;
    if (!confirm('Mailbox silinsin mi?')) return;
    await api('/mailboxes/' + encodeURIComponent(del.getAttribute('data-mb-del')), { method: 'DELETE' });
    await refresh();
  });

  refresh().catch(e => {
    document.getElementById('cfg-msg').textContent = 'Yüklenemedi: ' + (e.message || e);
    document.getElementById('cfg-msg').className = 'prmmail-msg is-fail';
  });
})();
</script>
