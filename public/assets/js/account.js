// Shared by every portal: a blocking message box, and "change my password".
(function () {
  function am() { return document.documentElement.getAttribute('data-lang') === 'am'; }
  function t(en, amh) { return am() ? amh : en; }
  var BTN = 'padding:10px 18px;border-radius:4px;font-size:13px;font-weight:600;cursor:pointer;';

  function box(label) {
    var d = document.createElement('dialog');
    d.style.cssText = 'border:0;border-radius:8px;padding:24px;width:min(92vw,400px);margin:auto;color:#141824;box-shadow:0 12px 40px rgba(0,0,0,.25);';
    d.setAttribute('aria-label', label);
    d.addEventListener('close', function () { d.remove(); });
    document.body.appendChild(d);
    return d;
  }

  window.gs = window.gs || {};

  // Stays until OK is pressed, so an error can never be missed.
  gs.alert = function (msg) {
    var d = box(t('Message', 'መልእክት'));
    var p = document.createElement('p');
    p.style.cssText = 'margin:0 0 18px;font-size:15px;line-height:1.5;white-space:pre-line;';
    p.textContent = msg || t('Something went wrong', 'የሆነ ስህተት ተፈጥሯል');
    var ok = document.createElement('button');
    ok.type = 'button'; ok.textContent = t('OK', 'እሺ');
    ok.style.cssText = BTN + 'background:#16357e;color:#fff;border:0;';
    ok.onclick = function () { d.close(); };
    d.append(p, ok);
    d.showModal(); ok.focus();
  };

  gs.changePassword = function () {
    var d = box(t('Change password', 'የይለፍ ቃል ይቀይሩ'));
    var field = function (name, label, auto) {
      return '<label style="display:block;font-size:13px;margin-bottom:12px;">' + label +
        '<input name="' + name + '" type="password" required autocomplete="' + auto + '"' + (name === 'cur' ? '' : ' minlength="8"') +
        ' style="display:block;width:100%;margin-top:4px;padding:10px 12px;border:1px solid #c4d0e4;border-radius:4px;font-size:16px;"></label>';
    };
    d.innerHTML = '<form><h2 style="margin:0 0 16px;font-size:18px;font-weight:600;color:#16357e;">' + t('Change password', 'የይለፍ ቃል ይቀይሩ') + '</h2>' +
      field('cur', t('Current password', 'የአሁኑ የይለፍ ቃል'), 'current-password') +
      field('nw', t('New password (at least 8 characters)', 'አዲስ የይለፍ ቃል (ቢያንስ 8 ቁምፊዎች)'), 'new-password') +
      field('again', t('New password again', 'አዲስ የይለፍ ቃል በድጋሚ'), 'new-password') +
      '<p role="alert" style="color:#ba1a1a;font-size:13px;min-height:18px;margin:0 0 12px;"></p>' +
      '<button style="' + BTN + 'background:#16357e;color:#fff;border:0;">' + t('Save', 'ያስቀምጡ') + '</button> ' +
      '<button type="button" data-x style="' + BTN + 'background:#e5ecf7;color:#16357e;border:0;">' + t('Cancel', 'ይቅር') + '</button></form>';
    var f = d.querySelector('form'), err = d.querySelector('[role=alert]');
    d.querySelector('[data-x]').onclick = function () { d.close(); };
    f.onsubmit = async function (e) {
      e.preventDefault();
      if (f.nw.value !== f.again.value) { err.textContent = t('The two new passwords do not match', 'ሁለቱ አዲስ የይለፍ ቃላት አይመሳሰሉም'); return; }
      try {
        var tok = (await (await fetch('/api/auth/csrf.php')).json()).csrf_token;
        var r = await fetch('/api/auth/password.php', {
          method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': tok },
          body: JSON.stringify({ current_password: f.cur.value, new_password: f.nw.value })
        });
        var b = await r.json();
        if (!r.ok) throw new Error(b.error);
        d.close();
        gs.alert(t('Password changed', 'የይለፍ ቃል ተቀይሯል'));
      } catch (x) { err.textContent = x.message || t('Something went wrong', 'የሆነ ስህተት ተፈጥሯል'); }
    };
    d.showModal();
  };

  document.addEventListener('DOMContentLoaded', function () {
    var out = document.getElementById('logoutBtn');
    if (!out || location.pathname.indexOf('/admin/') === 0) return; // admins have it in Settings
    var b = document.createElement('button');
    b.type = 'button';
    b.title = 'Change password / የይለፍ ቃል ይቀይሩ';
    b.setAttribute('aria-label', b.title);
    b.style.cssText = 'width:36px;height:36px;display:inline-flex;align-items:center;justify-content:center;color:#16357e;flex-shrink:0;';
    b.innerHTML = '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4"/><path d="M11 12l9-9M16 7l3 3"/></svg>';
    b.onclick = gs.changePassword;
    out.before(b);
  });
})();
