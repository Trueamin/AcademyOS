/* Academy admin — vanilla JS (CSP-safe: no inline scripts, no eval) */
(function () {
  'use strict';
  var $ = function (s, c) { return (c || document).querySelector(s); };
  var $$ = function (s, c) { return Array.prototype.slice.call((c || document).querySelectorAll(s)); };
  var store = {
    get: function (k) { try { return window.localStorage.getItem(k); } catch (e) { return null; } },
    set: function (k, v) { try { window.localStorage.setItem(k, v); } catch (e) { /* private mode */ } }
  };

  /* ---------- theme ---------- */
  function setTheme(t) {
    if (['green', 'amber', 'cyan', 'dracula'].indexOf(t) < 0) { return false; }
    document.documentElement.setAttribute('data-theme', t);
    store.set('acad_theme', t);
    $$('.th').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-theme') === t); });
    return true;
  }
  setTheme(store.get('acad_theme') || 'green');
  $$('.th').forEach(function (b) { b.addEventListener('click', function () { setTheme(b.getAttribute('data-theme')); }); });

  /* ---------- clock / burger / confirm ---------- */
  var clock = $('#clock');
  if (clock) {
    var tick = function () { var d = new Date(); clock.textContent = d.toTimeString().slice(0, 8); };
    tick(); setInterval(tick, 1000);
  }
  var burger = $('#burger');
  if (burger) { burger.addEventListener('click', function () { $('#tree').classList.toggle('open'); }); }
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute && e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) { e.preventDefault(); }
  });

  /* ---------- login boot animation ---------- */
  var boot = $('#boot');
  if (boot) {
    var lines = []; try { lines = JSON.parse(boot.getAttribute('data-lines') || '[]'); } catch (e) { lines = []; }
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var i = 0;
    var next = function () {
      if (i >= lines.length) { return; }
      var l = lines[i++];
      if (l.indexOf('[  OK  ]') === 0) {
        var s = document.createElement('span'); s.className = 'okk'; s.textContent = '[  OK  ]';
        boot.appendChild(s); boot.appendChild(document.createTextNode(l.slice(8) + '\n'));
      } else { boot.appendChild(document.createTextNode(l + '\n')); }
      if (reduce) { next(); } else { setTimeout(next, 110); }
    };
    next();
  }

  /* ---------- terminal drawer ---------- */
  var term = $('#term');
  if (term) {
    var out = $('#termOut'), form = $('#termForm'), inp = $('#termInput');
    var csrf = ($('meta[name=csrf]') || {}).content || '';
    var hist = [], hpos = 0, names = [], booted = false;
    try { hist = JSON.parse(window.sessionStorage.getItem('acad_hist') || '[]'); } catch (e) { hist = []; }
    hpos = hist.length;

    var print = function (cls, text) {
      var d = document.createElement('div'); d.className = cls || ''; d.textContent = text; out.appendChild(d); out.scrollTop = out.scrollHeight;
    };
    var openTerm = function () {
      term.hidden = false;
      if (!booted) {
        booted = true;
        print('info', 'Academy shell — ' + new Date().toDateString());
        print('dim', 'برای فهرست دستورها «help» را بزن. Tab = تکمیل · ↑↓ = تاریخچه');
        fetch('index.php?p=api&a=complete', { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { names = j.commands || []; }).catch(function () { });
      }
      inp.focus();
    };
    var closeTerm = function () { term.hidden = true; };
    var toggle = function () { term.hidden ? openTerm() : closeTerm(); };
    $('#termBtn').addEventListener('click', toggle);
    $('#termClose').addEventListener('click', closeTerm);
    document.addEventListener('keydown', function (e) {
      var tag = (e.target.tagName || '').toLowerCase();
      var typing = tag === 'input' || tag === 'textarea' || tag === 'select';
      if ((e.key === '`' && (!typing || e.ctrlKey)) || (e.key === '`' && e.target === inp && e.ctrlKey)) { e.preventDefault(); toggle(); }
      if (e.key === 'Escape' && !term.hidden) { closeTerm(); }
    });

    var run = function (line) {
      var echo = document.createElement('div'); echo.className = 'cmdline';
      var b = document.createElement('b'); b.textContent = '$ '; echo.appendChild(b); echo.appendChild(document.createTextNode(line)); out.appendChild(echo);
      var parts = line.trim().split(/\s+/), c = parts[0].toLowerCase();
      if (c === 'clear') { out.textContent = ''; return; }
      if (c === 'theme') { var tn = (parts[1] || '').toLowerCase(); if (setTheme(tn)) { print('ok', 'theme → ' + tn); } else { print('err', 'استفاده: theme <green|amber|cyan|dracula>'); } return; }
      if (c === 'history') { hist.forEach(function (h, n) { print('dim', ' ' + (n + 1) + '  ' + h); }); return; }
      var body = new URLSearchParams(); body.set('cmd', line);
      fetch('index.php?p=api&a=term', { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' }, body: body.toString() })
        .then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
        .then(function (j) {
          var k = 0, ls = j.lines || [];
          (function step() { if (k < ls.length) { print(ls[k].c, ls[k].t); k++; setTimeout(step, 12); } else if (j.goto) { setTimeout(function () { window.location.href = j.goto; }, 350); } })();
        })
        .catch(function (err) { print('err', 'خطا در ارتباط: ' + err.message); });
    };
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var v = inp.value.trim(); inp.value = '';
      if (!v) { return; }
      if (hist[hist.length - 1] !== v) { hist.push(v); hist = hist.slice(-50); try { window.sessionStorage.setItem('acad_hist', JSON.stringify(hist)); } catch (x) { } }
      hpos = hist.length; run(v);
    });
    inp.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowUp') { e.preventDefault(); if (hpos > 0) { inp.value = hist[--hpos]; } }
      else if (e.key === 'ArrowDown') { e.preventDefault(); inp.value = hpos < hist.length - 1 ? hist[++hpos] : (hpos = hist.length, ''); }
      else if (e.key === 'l' && e.ctrlKey) { e.preventDefault(); out.textContent = ''; }
      else if (e.key === 'Tab') {
        e.preventDefault();
        var v = inp.value.trim().toLowerCase(); if (!v || v.indexOf(' ') > -1) { return; }
        var m = names.filter(function (n) { return n.indexOf(v) === 0; });
        if (m.length === 1) { inp.value = m[0] + ' '; } else if (m.length > 1) { print('dim', m.join('   ')); }
      }
    });
  }

  /* ---------- lesson blocks editor ---------- */
  var host = $('#blocksEditor');
  if (host) {
    var ta = document.getElementById(host.getAttribute('data-input'));
    var state = [];
    try { state = JSON.parse(ta.value || '[]'); if (!Array.isArray(state)) { state = []; } } catch (e) { state = []; }
    var T = {
      text: { label: '📝 متن', f: [['body', 'area', 'متن درس — قالب: **ضخیم**  __کج__  `کد`']] },
      code: { label: '💻 کد', f: [['title', 'in', 'عنوان (اختیاری)'], ['lang', 'lang', 'زبان: python / php / javascript / sql / bash …'], ['code', 'code', 'کد'], ['explain', 'lines', 'توضیح خط‌به‌خط — هر خط یک توضیح']] },
      tip: { label: '💡 نکته', f: [['body', 'area', 'متن نکته']] },
      warning: { label: '⚠️ هشدار', f: [['body', 'area', 'متن هشدار']] },
      image: { label: '🖼 تصویر', f: [['url', 'url', 'https://… آدرس تصویر'], ['caption', 'in', 'عنوان تصویر']] },
      video: { label: '🎬 ویدئو', f: [['url', 'url', 'https://… آدرس ویدئو'], ['title', 'in', 'عنوان']] },
      link: { label: '🔗 لینک', f: [['url', 'url', 'https://…'], ['title', 'in', 'عنوان لینک']] }
    };
    var sync = function () { ta.value = JSON.stringify(state); };
    var mk = function (tag, cls, txt) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (txt) { n.textContent = txt; } return n; };
    var render = function () {
      host.textContent = '';
      state.forEach(function (b, idx) {
        var def = T[b.type]; if (!def) { return; }
        var box = mk('div', 'blk'), h = mk('div', 'blk-h');
        h.appendChild(mk('span', 't', '#' + (idx + 1) + ' ' + def.label));
        [['↑', -1], ['↓', 1]].forEach(function (a) {
          var bt = mk('button', '', a[0]); bt.type = 'button';
          bt.addEventListener('click', function () { var j = idx + a[1]; if (j < 0 || j >= state.length) { return; } var t = state[idx]; state[idx] = state[j]; state[j] = t; sync(); render(); });
          h.appendChild(bt);
        });
        var rm = mk('button', 'rm', '✕'); rm.type = 'button';
        rm.addEventListener('click', function () { state.splice(idx, 1); sync(); render(); });
        h.appendChild(rm); box.appendChild(h);
        def.f.forEach(function (f) {
          var key = f[0], kind = f[1], el;
          if (kind === 'area' || kind === 'code' || kind === 'lines') { el = mk('textarea', 'inp' + (kind === 'code' ? ' code' : '')); el.dir = kind === 'code' ? 'ltr' : 'auto'; }
          else { el = mk('input', 'inp' + (kind === 'lang' ? ' blk-lang' : '')); el.type = 'text'; el.dir = (kind === 'url' || kind === 'lang') ? 'ltr' : 'auto'; }
          el.placeholder = f[2];
          var val = b[key]; el.value = Array.isArray(val) ? val.join('\n') : (val || '');
          el.addEventListener('input', function () { b[key] = kind === 'lines' ? el.value.split('\n') : el.value; sync(); });
          box.appendChild(el);
        });
        host.appendChild(box);
      });
      var add = mk('div', 'blk-add'); add.appendChild(mk('span', '', 'افزودن بلوک:'));
      Object.keys(T).forEach(function (k) {
        var bt = mk('button', 'btn sm', T[k].label); bt.type = 'button';
        bt.addEventListener('click', function () { state.push({ type: k }); sync(); render(); });
        add.appendChild(bt);
      });
      host.appendChild(add);
    };
    render(); sync();
    var cf = document.getElementById('crudForm'); if (cf) { cf.addEventListener('submit', sync); }
  }
})();
