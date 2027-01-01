<?php
// public/checkin.php: where the teacher's QR code leads. Marks the signed-in student
// present, or sends them to sign in first. Kept tiny: it opens on slow phones in class.
require_once __DIR__ . '/../bootstrap.php';
header('Cache-Control: no-store');
?>
<!DOCTYPE html>
<html lang="am" data-lang="am">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="robots" content="noindex" />
  <title>Attendance · Mekane Selam Senbet School</title>
  <link rel="icon" type="image/png" sizes="32x32" href="/images/favicon-32.png">
  <style>
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:flex;flex-direction:column;background:#f4f7fc;color:#141824;font:17px/1.5 'Plus Jakarta Sans','Noto Sans Ethiopic',system-ui,sans-serif}
    header{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:12px 16px;border-bottom:1px solid #c4d0e4}
    header b{color:#16357e;font-size:15px}
    #lang{min-height:48px;min-width:64px;border:1px solid #c4d0e4;border-radius:6px;background:#fff;color:#16357e;font:inherit;font-size:15px;font-weight:600}
    main{flex:1;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:24px 20px;gap:10px;max-width:440px;width:100%;margin:0 auto}
    #icon{width:88px;height:88px;border-radius:50%;display:grid;place-items:center;color:#fff;background:#6b7690}
    #icon svg{width:44px;height:44px;fill:none;stroke:currentColor;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
    h1{margin:8px 0 0;font-size:24px;line-height:1.35;color:#141824}
    p{margin:0;color:#3f4658}
    .btn{display:flex;align-items:center;justify-content:center;width:100%;min-height:52px;margin-top:14px;padding:8px 16px;border:0;border-radius:6px;background:#16357e;color:#fff;font:inherit;font-weight:600;text-decoration:none;cursor:pointer}
    .link{min-height:48px;border:0;background:none;color:#16357e;font:inherit;font-size:15px;text-decoration:underline;cursor:pointer}
    [hidden]{display:none!important}
    :focus-visible{outline:3px solid #c9a14a;outline-offset:2px}
  </style>
</head>
<body>
  <header><b id="school"></b><button id="lang" type="button"></button></header>
  <main aria-live="polite">
    <div id="icon" aria-hidden="true"></div>
    <h1 id="title"></h1>
    <p id="who"></p>
    <a id="go" class="btn" hidden></a>
    <button id="retry" class="btn" type="button" hidden></button>
    <button id="other" class="link" type="button" hidden></button>
  </main>
  <script>
  (function () {
    var $ = function (id) { return document.getElementById(id); };
    var TICK = '<svg viewBox="0 0 24 24"><path d="M5 13l4 4L19 7"/></svg>', WARN = '<svg viewBox="0 0 24 24"><path d="M12 6v7M12 18v.01"/></svg>';
    // result: [English, Amharic, good?]
    var TEXT = {
      loading: ['Checking in…', 'እየተመዘገቡ ነው…'],
      present: ['You are marked present', 'መገኘትዎ ተመዝግቧል', true],
      late: ['You are marked late', 'እንደዘገዩ ተመዝግቧል', true],
      absent: ['You are marked absent. Tell your teacher.', 'እንደቀሩ ተመዝግቧል። ለመምህርዎ ይንገሩ።'],
      excused: ['You are marked excused', 'በፈቃድ እንደቀሩ ተመዝግቧል', true],
      sign_in: ['Sign in to finish. Your scan is saved for 10 minutes.', 'ለመጨረስ ይግቡ። ስካንዎ ለ10 ደቂቃ ተቀምጧል።'],
      expired: ['This code is too old. Scan the code on the teacher\'s screen again.', 'የዚህ ኮድ ጊዜ አልፎበታል። በመምህርዎ ስክሪን ላይ ያለውን ኮድ እንደገና ስካን ያድርጉ።'],
      closed: ['Attendance is closed. Tell your teacher.', 'የመገኘት ምዝገባው ተዘግቷል። ለመምህርዎ ይንገሩ።'],
      not_enrolled: ['You are not in this class or department. Tell your teacher.', 'በዚህ ክፍል ወይም ዲፓርትመንት ውስጥ የሉም። ለመምህርዎ ይንገሩ።'],
      not_student: ['Sign in with a student account.', 'በተማሪ መለያ ይግቡ።'],
      no_profile: ['Your account is not ready for attendance. Tell the school office.', 'መለያዎ ለመገኘት ምዝገባ ዝግጁ አይደለም። ለትምህርት ቤቱ ቢሮ ይንገሩ።'],
      offline: ['No internet. Turn it on and try again.', 'ኢንተርኔት የለም። ያብሩትና እንደገና ይሞክሩ።']
    };
    var lang = 'am', now = { result: 'loading' };
    try { lang = localStorage.getItem('gs_lang') === 'en' ? 'en' : 'am'; } catch (e) {}
    var t = function (en, am) { return lang === 'am' ? am : en; };

    // The code leaves the address bar, so a reload or a shared link does not resend it.
    var code = new URLSearchParams(location.search).get('c') || '';
    if (code) history.replaceState(null, '', '/checkin.php');

    function render() {
      var r = TEXT[now.result] ? now.result : 'offline', x = TEXT[r], signedIn = !!now.name;
      document.documentElement.lang = lang;
      document.documentElement.setAttribute('data-lang', lang);
      $('school').textContent = t('Mekane Selam Senbet School', 'መካነ ሰላም ሰንበት ት/ቤት');
      $('lang').textContent = t('አማ', 'EN');
      $('title').textContent = t(x[0], x[1]);
      $('who').textContent = [now.name, t(now.place, now.place_am)].filter(Boolean).join(' · ');
      $('icon').innerHTML = r === 'loading' ? '' : x[2] ? TICK : WARN;
      $('icon').style.background = r === 'loading' ? '#c4d0e4' : x[2] ? '#384700' : '#795901';
      $('go').hidden = !(r === 'sign_in' || signedIn);
      $('go').href = r === 'sign_in' ? '/login.html' : '/student/index.php';
      $('go').textContent = r === 'sign_in' ? t('Sign in', 'ይግቡ') : t('Go to my page', 'ወደ ገጽዎ ይሂዱ');
      $('retry').hidden = r !== 'offline';
      $('retry').textContent = t('Try again', 'እንደገና ይሞክሩ');
      $('other').hidden = !(signedIn || r === 'not_student' || r === 'no_profile');
      $('other').textContent = t('Not you? Use another account', 'እርስዎ አይደሉም? ሌላ መለያ ይጠቀሙ');
    }
    async function post(url, body) {
      var csrf = (await (await fetch('/api/auth/csrf.php')).json()).csrf_token;
      return (await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf }, body: JSON.stringify(body) })).json();
    }
    async function checkin() {
      now = { result: 'loading' }; render();
      try { now = await post('/api/checkin/', code ? { code: code } : {}); } catch (e) { now = { result: 'offline' }; }
      render();
    }
    $('lang').onclick = function () { lang = lang === 'am' ? 'en' : 'am'; try { localStorage.setItem('gs_lang', lang); } catch (e) {} render(); };
    $('retry').onclick = checkin;
    // One phone, two students: sign out, then send the same scan again for the next one.
    $('other').onclick = async function () {
      try { await post('/api/auth/logout.php', {}); } catch (e) { now = { result: 'offline' }; return render(); }
      checkin();
    };
    checkin();
  })();
  </script>
</body>
</html>
