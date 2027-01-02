<?php
require_once __DIR__ . '/../../bootstrap.php';
use App\Utils\Csrf;

$config = app_config();
Csrf::ensureSession($config['app']['session_name']);

if (($_SESSION['role_name'] ?? null) !== 'parent') {
    header('Location: /'); exit;
}
$year = date('Y');
$email = $_SESSION['user_email'] ?? '';
$initials = mb_strtoupper(mb_substr($email, 0, 2));
?><!DOCTYPE html>
<html lang="am" data-lang="am">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Parent Portal · Mekane Selam Senbet School</title>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Newsreader:opsz,wght@6..72,400..700&family=Plus+Jakarta+Sans:wght@400..700&family=Noto+Sans+Ethiopic:wght@400;500;700&family=Noto+Serif+Ethiopic:wght@400;600;700&display=swap" rel="stylesheet" />
  <link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
  <link rel="icon" type="image/png" sizes="64x64" href="/images/favicon-64.png">
  <link rel="apple-touch-icon" href="/images/logo-mekane-selam-192.png">
  <script src="https://cdn.tailwindcss.com?plugins=forms"></script>
  <script src="/assets/js/ec-date.js"></script>
  <script src="/assets/js/account.js"></script>
  <script src="/assets/js/church-calendar.js"></script>
  <script>
    tailwind.config = { theme: { extend: {
      colors: {
        surface:'#f4f7fc','surface-low':'#eef2fa','surface-mid':'#e5ecf7',
        ink:'#141824','ink-soft':'#3f4658',outline:'#6b7690','outline-soft':'#c4d0e4',
        primary:'#16357e','primary-soft':'#2f52a6',
        gold:'#795901','gold-soft':'#c9a14a','gold-warm':'#fed175',
        olive:'#384700','olive-soft':'#a2b665',error:'#9b1c1c',
      },
      fontFamily: { display:['Newsreader','serif'], body:['Plus Jakarta Sans','Noto Sans Ethiopic','sans-serif'] },
      letterSpacing: { widestest: '0.18em' }
    }}};
  </script>
  <style>
    body{font-family:'Plus Jakarta Sans','Noto Sans Ethiopic',sans-serif;background:#f4f7fc;color:#141824;}
    .panel{background:#fff;border:1px solid rgba(220,192,192,0.4);border-radius:8px;}
    .stat-card{background:#fff;border:1px solid rgba(220,192,192,0.4);border-radius:8px;padding:24px;border-top:3px solid #c9a14a;}
    .seg-active{background:#fed175;color:#16357e;}
  </style>
</head>
<body>
  <header class="sticky top-0 z-40 border-b border-outline-soft/40 bg-surface/85 backdrop-blur-md">
    <div class="max-w-[1100px] mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-2">
      <a href="/" class="flex items-center gap-3">
        <img src="/images/logo-mekane-selam.webp" alt="Mekane Selam Sunday School" class="h-8 w-8 rounded-full object-cover">
        <span class="hidden md:inline font-display text-lg font-semibold text-primary" data-en="Mekane Selam Senbet School · Parent" data-am="መካነ ሰላም · ወላጅ">Mekane Selam Senbet School · Parent</span>
      </a>
      <div class="flex items-center gap-3">
        <div data-lang-toggle class="flex items-center bg-surface-mid rounded-full p-0.5 border border-outline-soft/50">
          <button data-lang="en" class="seg-active px-3 py-1 text-xs font-semibold rounded-full">EN</button>
          <button data-lang="am" class="px-3 py-1 text-xs font-semibold rounded-full text-ink-soft">አማ</button>
        </div>
        <span class="text-xs text-ink-soft hidden sm:inline"><?= htmlspecialchars($email) ?></span>
        <button id="logoutBtn" class="text-xs font-semibold uppercase tracking-widestest text-primary border border-outline-soft px-3 py-2 rounded hover:bg-surface-mid" data-en="Sign out" data-am="ውጣ">Sign out</button>
      </div>
    </div>
  </header>

  <main class="max-w-[1100px] mx-auto px-6 py-10 space-y-8">
    <div data-church-day></div>
    <section>
      <p class="text-[11px] font-semibold uppercase tracking-widestest text-gold mb-2" data-en="Welcome" data-am="እንኳን ደህና መጡ">Welcome</p>
      <h1 class="font-display text-3xl text-primary" data-en="Your family" data-am="ቤተሰብዎ">Your family</h1>
      <p class="text-sm text-ink-soft mt-2" data-en="Track grades, payments, and announcements for each child below." data-am="የእያንዳንዱ ልጅዎን ውጤት፣ ክፍያና ማስታወቂያ ከታች ይመልከቱ።">Track grades, payments, and announcements for each child below.</p>
    </section>

    <section id="childrenWrap" class="grid sm:grid-cols-2 gap-5">
      <p class="text-sm text-ink-soft col-span-full text-center py-8" data-en="Loading…" data-am="በመጫን ላይ…">Loading…</p>
    </section>

    <section class="panel">
      <header class="px-6 py-5 border-b border-outline-soft/40 flex items-center justify-between gap-3 flex-wrap">
        <h2 class="font-display text-lg text-ink" data-en="Homework" data-am="የቤት ሥራ">Homework</h2>
        <select id="taskChild" class="text-xs border border-outline-soft rounded px-2 py-1 bg-surface"></select>
      </header>
      <ul id="tasksWrap" class="divide-y divide-outline-soft/20 max-h-[480px] overflow-y-auto">
        <li class="px-6 py-12 text-center text-ink-soft text-sm" data-en="Loading…" data-am="በመጫን ላይ…">Loading…</li>
      </ul>
    </section>

    <section class="panel">
      <header class="px-6 py-5 border-b border-outline-soft/40">
        <h2 class="font-display text-lg text-ink" data-en="Announcements" data-am="ማስታወቂያዎች">Announcements</h2>
      </header>
      <ul id="annWrap" class="divide-y divide-outline-soft/30 max-h-[480px] overflow-y-auto">
        <li class="px-6 py-12 text-center text-ink-soft text-sm" data-en="Loading…" data-am="በመጫን ላይ…">Loading…</li>
      </ul>
    </section>
  </main>

<script>
  function escHtml(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];});}
  async function ensureCsrf(){
    var t = sessionStorage.getItem('csrf_token');
    if (!t){ var r = await fetch('/api/auth/csrf.php'); var d = await r.json(); t = d.csrf_token; sessionStorage.setItem('csrf_token', t); }
    return t;
  }
  async function api(url, opts){
    opts = opts || {}; opts.headers = opts.headers || {};
    if (opts.body && !opts.headers['Content-Type']) opts.headers['Content-Type'] = 'application/json';
    if (['POST','PUT','PATCH','DELETE'].indexOf((opts.method||'GET').toUpperCase()) >= 0) opts.headers['X-CSRF-Token'] = await ensureCsrf();
    var res = await fetch(url, opts); var data; try { data = await res.json(); } catch(e){ data = {}; }
    if (!res.ok) throw new Error(data.error || ('HTTP ' + res.status));
    return data;
  }

  function fmtDate(s){ return s && window.EC ? EC.fmtDate(s, 'datetime') : (s || ''); }

  async function loadChildren(){
    var wrap = document.getElementById('childrenWrap');
    try {
      var d = await api('/api/parent/students/index.php');
      var rows = d.data || [];
      if (!rows.length){
        wrap.innerHTML = '<p class="text-sm text-ink-soft col-span-full text-center py-8" data-en="No children linked to this account yet. Contact the school admin." data-am="ገና ምንም ልጅ ከዚህ መለያ ጋር አልተገናኘም። እባክዎ ት/ቤቱን ያነጋግሩ።">No children linked to this account yet. Contact the school admin.</p>';
        return;
      }
      wrap.innerHTML = rows.map(function(s){
        var name = (s.first_name + ' ' + s.last_name).trim();
        var classLine = s.class_name ? (escHtml(s.track_name||'') + ' · ' + escHtml(s.level_name||'') + ' · ' + escHtml(s.class_name)) : '<span class="text-outline">Unassigned</span>';
        return '<a href="/parent/child.php?student_id='+s.id+'" class="block panel p-6 hover:shadow-md transition-shadow">' +
          '<p class="text-[10px] font-semibold uppercase tracking-widestest text-gold mb-3">Student</p>' +
          '<h3 class="font-display text-2xl text-primary mb-2">'+escHtml(name)+'</h3>' +
          '<p class="text-sm text-ink-soft mb-4">'+classLine+'</p>' +
          '<span class="inline-flex items-center gap-2 text-xs font-semibold uppercase tracking-widestest text-primary">View details <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M5 12h14M13 5l7 7-7 7"/></svg></span>' +
        '</a>';
      }).join('');
    } catch(e){
      wrap.innerHTML = '<p class="text-sm text-error col-span-full text-center py-8">'+escHtml(e.message)+'</p>';
    }
  }

  // ---- Homework (Phase 2.5). Same resolution rules as the child's own view. ----
  var taskChildren = null;

  function curLang(){ return document.documentElement.getAttribute('data-lang') || 'en'; }

  function daysUntil(dateStr){
    if (!dateStr) return null;
    var d = new Date(String(dateStr) + 'T00:00:00');
    if (isNaN(d)) return null;
    var today = new Date(); today.setHours(0,0,0,0);
    return Math.round((d - today) / 86400000);
  }

  function dueChip(dateStr, am){
    var n = daysUntil(dateStr);
    if (n === null) return '';
    var cls, label;
    if (n < 0)        { cls = 'bg-error/10 text-error';       label = am ? 'አልፏል' : 'Overdue'; }
    else if (n === 0) { cls = 'bg-gold-warm/25 text-gold';    label = am ? 'ዛሬ'    : 'Due today'; }
    else if (n <= 7)  { cls = 'bg-gold-warm/20 text-gold';    label = am ? ('በ' + n + ' ቀን') : ('In ' + n + ' day' + (n === 1 ? '' : 's')); }
    else              { cls = 'bg-surface-mid text-ink-soft'; label = am ? ('በ' + n + ' ቀን') : ('In ' + n + ' days'); }
    return '<span class="text-[10px] font-semibold uppercase tracking-widestest px-2 py-0.5 rounded-full ' + cls + '">' + label + '</span>';
  }

  async function loadTasks(){
    var ul = document.getElementById('tasksWrap');
    var sel = document.getElementById('taskChild');
    try {
      var q = sel && sel.value ? ('?student_id=' + encodeURIComponent(sel.value)) : '';
      var d = await api('/api/parent/tasks/index.php' + q);
      var rows = d.data || [];
      var am = curLang() === 'am';

      // Child filter is only worth showing when there is more than one child.
      if (taskChildren === null) {
        taskChildren = d.students || [];
        if (taskChildren.length > 1) {
          sel.innerHTML = '<option value="">' + (am ? 'ሁሉም ልጆች' : 'All children') + '</option>' +
            taskChildren.map(function(s){ return '<option value="' + s.id + '">' + escHtml(s.name) + '</option>'; }).join('');
        } else {
          sel.classList.add('hidden');
        }
      }

      var nameById = {};
      taskChildren.forEach(function(s){ nameById[s.id] = s.name; });

      if (!rows.length){
        ul.innerHTML = '<li class="px-6 py-12 text-center text-ink-soft text-sm">' + (am ? 'ገና የቤት ሥራ የለም።' : 'No homework yet.') + '</li>';
        return;
      }
      ul.innerHTML = rows.map(function(t){
        var scope = t.scope_label ? escHtml(am && t.scope_label_am ? t.scope_label_am : t.scope_label) : '';
        var who = (taskChildren.length > 1 && t.student_ids)
          ? t.student_ids.map(function(id){ return escHtml(nameById[id] || ''); }).filter(Boolean).join(', ')
          : '';
        var meta = [who, scope, t.posted_by ? escHtml(t.posted_by) : ''].filter(Boolean).join(' · ');
        return '<li class="px-6 py-4">' +
          '<div class="flex items-start justify-between gap-3 flex-wrap">' +
            '<p class="font-medium leading-tight">' + escHtml(t.title) + '</p>' + dueChip(t.due_date, am) +
          '</div>' +
          (t.description ? '<p class="text-sm text-ink-soft mt-1 whitespace-pre-wrap">' + escHtml(t.description) + '</p>' : '') +
          (meta ? '<p class="text-xs text-outline mt-1">' + meta + '</p>' : '') +
        '</li>';
      }).join('');
    } catch(e){
      ul.innerHTML = '<li class="px-6 py-12 text-center text-error text-sm">' + escHtml(e.message) + '</li>';
    }
  }

  async function loadAnnouncements(){
    var ul = document.getElementById('annWrap');
    try {
      var d = await api('/api/parent/announcements/index.php');
      var rows = d.data || [];
      if (!rows.length){ ul.innerHTML = '<li class="px-6 py-12 text-center text-ink-soft text-sm" data-en="No announcements yet." data-am="ገና ማስታወቂያ የለም።">No announcements yet.</li>'; return; }
      ul.innerHTML = rows.map(function(n){
        return '<li class="px-6 py-4">' +
          '<p class="font-medium leading-tight">'+escHtml(n.title)+'</p>' +
          '<p class="text-xs text-outline mb-2" data-iso="'+escHtml(n.created_at)+'" data-fmt-style="datetime">'+escHtml(n.created_at)+'</p>' +
          '<p class="text-sm text-ink-soft whitespace-pre-wrap">'+escHtml(n.message)+'</p>' +
        '</li>';
      }).join('');
      if (window.EC) EC.rerenderIsoNodes();
    } catch(e){
      ul.innerHTML = '<li class="px-6 py-12 text-center text-error text-sm">'+escHtml(e.message)+'</li>';
    }
  }

  // Lang toggle
  (function(){
    function applyLang(lang){
      if (lang!=='en' && lang!=='am') lang='en';
      document.documentElement.setAttribute('data-lang', lang);
      document.querySelectorAll('[data-en], [data-am]').forEach(function(el){
        var v = el.getAttribute('data-' + lang); if (v !== null) el.innerHTML = v;
      });
      document.querySelectorAll('[data-lang-toggle] button').forEach(function(btn){
        btn.classList.toggle('seg-active', btn.dataset.lang === lang);
        btn.classList.toggle('text-ink-soft', btn.dataset.lang !== lang);
      });
      try { localStorage.setItem('gs_lang', lang); } catch(e){}
      if (window.EC) EC.rerenderIsoNodes();
      if (taskChildren !== null) loadTasks();
    }
    document.querySelectorAll('[data-lang-toggle] button').forEach(function(btn){
      btn.addEventListener('click', function(){ applyLang(btn.dataset.lang); });
    });
    var saved = 'am'; try { saved = localStorage.getItem('gs_lang') || 'am'; } catch(e){}
    applyLang(saved);
  })();

  document.getElementById('logoutBtn').addEventListener('click', async function(){
    try { await api('/api/auth/logout.php', { method:'POST' }); window.location.href = '/'; }
    catch(e) { gs.alert(e.message); }
  });

  document.getElementById('taskChild').addEventListener('change', loadTasks);

  loadChildren();
  loadTasks();
  loadAnnouncements();
</script>
</body>
</html>
