// The church calendar in the browser. Needs ec-date.js. Dates and rules come from
// /api/calendar/index.php; this file only draws them.
//   <div data-church-day></div>    a slim "today" strip, used in every portal
//   <div id="churchCalendar"></div> the full month (calendar.php)
(function () {
  function am() { return document.documentElement.getAttribute('data-lang') === 'am'; }
  function t(en, amh) { return am() ? amh : en; }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]; }); }
  function nm(x) { return esc(am() ? (x.name_am || x.name) : (x.name || x.name_am)); }
  function ecDate(date) { var e = EC.gregorianToEC(date); return (am() ? e.monthName_am : e.monthName_en) + ' ' + e.day + ', ' + e.year; }
  function weekday(date) { var e = EC.gregorianToEC(date); return am() ? e.weekday_am : new Date(date + 'T00:00:00').toLocaleDateString('en-US', { weekday: 'long' }); }
  function away(n) { return n === 0 ? t('today', 'ዛሬ') : n === 1 ? t('tomorrow', 'ነገ') : t('in ' + n + ' days', 'ከ' + n + ' ቀናት በኋላ'); }
  function fastLine(f) {
    if (f.days === 1) return nm(f);
    var left = f.days - f.day;
    return nm(f) + ' <span class="cc-soft">· ' + (left === 0 ? t('last day of the fast', 'የጾሙ የመጨረሻ ቀን')
      : t(left + (left === 1 ? ' day' : ' days') + ' left of the fast', 'ጾሙ ሊፈጸም ' + left + ' ' + (left === 1 ? 'ቀን ቀርቷል' : 'ቀናት ቀርተዋል'))) + '</span>';
  }
  function get(q) {
    return fetch('/api/calendar/index.php' + q).then(function (r) { if (!r.ok) throw 0; return r.json(); }).then(function (d) { return d.data; });
  }

  var css = document.createElement('style');
  css.textContent =
    '.cc-soft{color:#3f4658;font-weight:400}' +
    '.cc-strip{display:flex;flex-wrap:wrap;gap:4px 18px;align-items:center;padding:12px 16px;background:#fff;border:1px solid #c4d0e4;border-left:4px solid #c9a14a;border-radius:8px;font-size:14px;color:#141824;text-decoration:none}' +
    '.cc-strip:hover{border-color:#c9a14a}.cc-strip b{color:#16357e;font-weight:600}' +
    '.cc-key{display:inline-block;width:10px;height:10px;border-radius:50%;margin-right:6px}' +
    '.cc-feast{background:#ba1a1a}.cc-event{background:#c9a14a}.cc-fast{background:#5b7bc4;border-radius:2px;height:4px;vertical-align:middle}' +
    '.cc-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:4px}' +
    '.cc-wd{text-align:center;font-size:12px;font-weight:600;color:#3f4658;padding:6px 0}' +
    '.cc-day{position:relative;min-height:56px;padding:6px 2px 12px;border:1px solid #dbe3f0;border-radius:8px;background:#fff;text-align:center;cursor:pointer;color:#141824}' +
    '.cc-day:hover{border-color:#5b7bc4}.cc-day strong{display:block;font-size:18px;line-height:1.2;font-weight:600}.cc-day small{font-size:11px;color:#3f4658}' +
    '.cc-day.is-feast strong{color:#ba1a1a}.cc-day.is-major{background:#fff3f1;border-color:#e9b9b3}' +
    '.cc-day.is-today{box-shadow:0 0 0 2px #c9a14a}.cc-day[aria-pressed=true]{background:#16357e;border-color:#16357e}.cc-day[aria-pressed=true] *{color:#fff}' +
    '.cc-day i{position:absolute;bottom:4px;left:50%;transform:translateX(-50%);display:flex;gap:4px;align-items:center}.cc-day i span{margin:0;width:6px;height:6px}.cc-day i .cc-fast{width:14px;height:3px}' +
    '.cc-day[aria-pressed=true] .cc-fast{background:#cdd9f3}.cc-day[aria-pressed=true] .cc-feast{background:#ff9d92}' +
    '.cc-nav{width:48px;height:48px;border:1px solid #c4d0e4;border-radius:8px;background:#fff;color:#16357e;display:inline-flex;align-items:center;justify-content:center;cursor:pointer}.cc-nav:hover{border-color:#16357e}' +
    '.cc-card{background:#fff;border:1px solid #c4d0e4;border-radius:8px;padding:18px 20px}.cc-card h2{font-size:20px;color:#16357e;line-height:1.3}.cc-card li{padding:10px 0;border-top:1px solid #e5ecf7;font-size:15px}' +
    '.cc-btn{min-height:48px;padding:0 18px;border-radius:6px;background:#e5ecf7;color:#16357e;font-size:14px;font-weight:600;cursor:pointer}' +
    '.cc-layout{display:grid;gap:20px}@media(min-width:1024px){.cc-layout{grid-template-columns:minmax(0,1.7fr) minmax(0,1fr);align-items:start}.cc-day{min-height:72px}}';
  document.head.appendChild(css);

  // The strip can be switched off for this browser, on calendar.php.
  function stripOn(set) {
    try { if (set !== undefined) localStorage.setItem('gs_church_day', set ? 'on' : 'off'); return localStorage.getItem('gs_church_day') !== 'off'; } catch (e) { return true; }
  }

  var onLang = [];
  new MutationObserver(function () { onLang.forEach(function (f) { f(); }); })
    .observe(document.documentElement, { attributes: true, attributeFilter: ['data-lang'] });

  // === Today strip. If it cannot load it stays away: the page it sits on still works. ===
  function strip(els, d) {
    var next = d.next.filter(function (x) { return x.major; })[0] || d.next[0], day = d.today;
    var html = '<a class="cc-strip" href="/calendar.php"><b>' + esc(weekday(day.date)) + (am() ? '፣ ' : ', ') + esc(ecDate(day.date)) + '</b>' +
      day.feasts.map(function (f) { return '<span><span class="cc-key cc-feast"></span>' + nm(f) + '</span>'; }).join('') +
      (day.fast ? '<span><span class="cc-key cc-fast"></span>' + fastLine(day.fast) + '</span>' : '') +
      (next ? '<span class="cc-soft">' + t('Next: ', 'ቀጣይ፦ ') + nm(next) + ' ' + away(next.days_away) + '</span>' : '') + '</a>';
    els.forEach(function (el) { el.innerHTML = html; });
  }

  // === Month ===
  function calendar(root) {
    var month = null, sum = null, picked = null;

    function show(y, m, keep) {
      root.setAttribute('aria-busy', 'true');
      return get(y ? '?year=' + y + '&month=' + m : '').then(function (d) {
        month = d;
        var has = function (x) { return d.days.some(function (k) { return k.date === x; }); };
        picked = keep && has(picked) ? picked : has(d.today) ? d.today : d.days[0].date;
        draw();
      }).catch(function () {
        root.innerHTML = '<div class="cc-card" style="text-align:center"><p style="margin-bottom:14px">' +
          t('Could not load the calendar. Check your internet and try again.', 'የቀን መቁጠሪያውን መጫን አልተቻለም። እባክዎ የኢንተርኔት ግንኙነትዎን ያረጋግጡና እንደገና ይሞክሩ።') +
          '</p><button type="button" class="cc-btn" data-retry>' + t('Try again', 'እንደገና ይሞክሩ') + '</button></div>';
        root.querySelector('[data-retry]').onclick = function () { show(y, m); };
      }).then(function () { root.removeAttribute('aria-busy'); });
    }
    function step(n) {
      var m = month.month + n, y = month.year;
      if (m > 13) { m = 1; y++; } if (m < 1) { m = 13; y--; }
      show(y, m);
    }

    function cell(d) {
      var major = d.feasts.some(function (f) { return f.major; }), tips = [];
      d.feasts.forEach(function (f) { tips.push(am() ? (f.name_am || f.name) : f.name); });
      if (d.fast) tips.push(am() ? d.fast.name_am : d.fast.name);
      d.events.forEach(function (e) { tips.push(am() ? (e.title_am || e.title) : e.title); });
      return '<button type="button" class="cc-day' + (d.feasts.length ? ' is-feast' : '') + (major ? ' is-major' : '') + (d.date === month.today ? ' is-today' : '') +
        '" data-d="' + d.date + '" aria-pressed="' + (d.date === picked) + '" aria-label="' + esc(ecDate(d.date) + (tips.length ? ': ' + tips.join(', ') : '')) + '">' +
        '<strong>' + d.ec.day + '</strong><small>' + Number(d.date.slice(8)) + '</small><i>' +
        (d.feasts.length ? '<span class="cc-key cc-feast"></span>' : '') + (d.fast ? '<span class="cc-key cc-fast"></span>' : '') + (d.events.length ? '<span class="cc-key cc-event"></span>' : '') + '</i></button>';
    }
    function detail() {
      var d = month.days.filter(function (x) { return x.date === picked; })[0], li = [];
      d.feasts.forEach(function (f) { li.push('<li><span class="cc-key cc-feast"></span><b>' + nm(f) + '</b>' + (f.description ? '<br><span class="cc-soft">' + esc(f.description) + '</span>' : '') + '</li>'); });
      if (d.fast) li.push('<li><span class="cc-key cc-fast"></span>' + fastLine(d.fast) + '</li>');
      d.events.forEach(function (e) {
        var s = new Date(e.start_datetime.replace(' ', 'T')), place = am() ? (e.location_am || e.location_en) : (e.location_en || e.location_am);
        li.push('<li><span class="cc-key cc-event"></span><b>' + esc(am() ? (e.title_am || e.title) : e.title) + '</b><br><span class="cc-soft">' +
          esc((am() ? EC.fmtTimeAm : EC.fmtTimeEn)(s.getHours(), s.getMinutes())) + (place ? ' · ' + esc(place) : '') + '</span></li>');
      });
      if (d.day_name) li.push('<li><span class="cc-soft">' + t('Name of the day: ', 'የዕለቱ ስም፦ ') + '</span>' + esc(am() ? d.day_name_am : d.day_name) + '</li>');
      return '<h2 class="font-display">' + esc(weekday(d.date)) + (am() ? '፣ ' : ', ') + esc(ecDate(d.date)) + '</h2><p class="cc-soft" style="font-size:14px;margin-bottom:10px">' + esc(EC.formatGregorian(d.date)) + '</p><ul>' + li.join('') + '</ul>';
    }
    function coming() {
      if (!sum) return '';
      return '<h2 class="font-display" style="margin-bottom:8px">' + t('Coming up', 'በቅርቡ የሚመጡ') + '</h2><ul>' + sum.next.map(function (x) {
        return '<li><span class="cc-key cc-' + x.type + '"></span><b>' + nm(x) + '</b><br><span class="cc-soft">' + esc(ecDate(x.date)) + ' · ' + away(x.days_away) + '</span></li>';
      }).join('') + '</ul>';
    }

    function draw() {
      var a = month.days[0], z = month.days[month.days.length - 1], e = EC.gregorianToEC(a.date);
      var g = function (x) { return new Date(x + 'T00:00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric' }); };
      var wd = t(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], ['ሰኞ', 'ማክ', 'ረቡ', 'ሐሙ', 'ዓር', 'ቅዳ', 'እሑ']);
      var arrow = function (n, label, p) { return '<button type="button" class="cc-nav" data-step="' + n + '" aria-label="' + label + '"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="' + p + '"/></svg></button>'; };
      root.innerHTML = '<div class="cc-layout"><section data-swipe>' +
        '<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px">' + arrow(-1, t('Previous month', 'ያለፈው ወር'), 'M15 18l-6-6 6-6') +
        '<div style="text-align:center" aria-live="polite"><p class="font-display" style="font-size:24px;color:#16357e;line-height:1.2">' + (am() ? e.monthName_am : e.monthName_en) + ' ' + month.year + '</p><p class="cc-soft" style="font-size:13px">' + g(a.date) + (a.date.slice(0, 4) === z.date.slice(0, 4) ? '' : ', ' + a.date.slice(0, 4)) + ' – ' + g(z.date) + ', ' + z.date.slice(0, 4) + '</p></div>' +
        arrow(1, t('Next month', 'የሚቀጥለው ወር'), 'M9 18l6-6-6-6') + '</div>' +
        '<div class="cc-grid">' + wd.map(function (w) { return '<div class="cc-wd">' + w + '</div>'; }).join('') + new Array(a.weekday + 1).join('<div></div>') + month.days.map(cell).join('') + '</div>' +
        '<div style="display:flex;flex-wrap:wrap;gap:8px 18px;align-items:center;margin-top:12px;font-size:13px"><span><span class="cc-key cc-feast"></span>' + t('Feast', 'በዓል') + '</span><span><span class="cc-key cc-fast"></span>' + t('Fast', 'ጾም') + '</span><span><span class="cc-key cc-event"></span>' + t('School event', 'የትምህርት ቤት ዝግጅት') + '</span>' +
        (month.days.some(function (d) { return d.date === month.today; }) ? '' : '<button type="button" class="cc-btn" data-today>' + t('Back to today', 'ወደ ዛሬ ይመለሱ') + '</button>') + '</div>' +
        '<label style="display:inline-flex;align-items:center;gap:10px;min-height:48px;margin-top:6px;font-size:14px;cursor:pointer"><input type="checkbox" data-strip style="width:20px;height:20px"' + (stripOn() ? ' checked' : '') + '>' + t("Show today's fast and feast on every page", 'የዛሬው ጾምና በዓል በሁሉም ገጾች ይታይ') + '</label></section>' +
        '<div style="display:grid;gap:20px"><section class="cc-card" data-detail aria-live="polite">' + detail() + '</section><section class="cc-card" data-coming>' + coming() + '</section></div></div>';
      root.querySelector('[data-coming]').hidden = !sum;
      var sw = root.querySelector('[data-swipe]'), x0, y0;
      sw.addEventListener('touchstart', function (ev) { x0 = ev.touches[0].clientX; y0 = ev.touches[0].clientY; }, { passive: true });
      sw.addEventListener('touchend', function (ev) {
        var dx = ev.changedTouches[0].clientX - x0, dy = ev.changedTouches[0].clientY - y0;
        if (Math.abs(dx) > 50 && Math.abs(dx) > 2 * Math.abs(dy)) step(dx < 0 ? 1 : -1);
      });
    }

    root.addEventListener('click', function (ev) {
      var b = ev.target.closest('button'); if (!b) return;
      if (b.dataset.step) { step(Number(b.dataset.step)); return; }
      if ('today' in b.dataset) { show(); return; }
      if (b.dataset.d) {
        picked = b.dataset.d;
        root.querySelectorAll('.cc-day').forEach(function (c) { c.setAttribute('aria-pressed', c.dataset.d === picked); });
        root.querySelector('[data-detail]').innerHTML = detail();
      }
    });
    root.addEventListener('change', function (ev) { if ('strip' in ev.target.dataset) stripOn(ev.target.checked); });
    onLang.push(function () { if (month) draw(); });
    show();
    return function (d) { sum = d; if (month) draw(); };
  }

  document.addEventListener('DOMContentLoaded', function () {
    var els = document.querySelectorAll('[data-church-day]'), root = document.getElementById('churchCalendar');
    if (!stripOn()) els = [];
    if (!els.length && !root) return;
    var setSum = root ? calendar(root) : null;
    get('?summary=1').then(function (d) {
      if (setSum) setSum(d);
      if (els.length) { strip(els, d); onLang.push(function () { strip(els, d); }); }
    }).catch(function () {});
  });
})();
