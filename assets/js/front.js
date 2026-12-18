/* WIPI Shop — front script (no dependencies). */
(function () {
  'use strict';
  var C = window.WIPISHOP || {};
  var T = C.i18n || {};

  function $(s, r) { return (r || document).querySelector(s); }
  function $$(s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); }
  function ascii(s) {
    return String(s).replace(/[۰-۹]/g, function (d) { return d.charCodeAt(0) - 1776; })
                    .replace(/[٠-٩]/g, function (d) { return d.charCodeAt(0) - 1632; });
  }
  function toast(msg) {
    var t = document.createElement('div');
    t.className = 'wipishop ws-toast';
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 2600);
  }
  function post(action, data) {
    var fd = data instanceof FormData ? data : new FormData();
    if (!(data instanceof FormData)) {
      Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
    }
    fd.append('action', action);
    fd.append('nonce', C.nonce);
    return fetch(C.ajax, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (j && j.expired) { location.reload(); }
        return j;
      });
  }
  function fail() { toast(T.error || 'Error'); }
  function setMsg(el, text, ok) {
    if (!el) { if (text) { toast(text); } return; }
    el.hidden = !text; el.textContent = text || '';
    el.classList.toggle('is-ok', !!ok);
  }

  /* ---------- theme ---------- */
  function applyTheme(v) {
    $$('.wipishop[data-theme]').forEach(function (el) { el.setAttribute('data-theme', v); });
  }
  try {
    var saved = localStorage.getItem('wipishop_theme');
    if (saved === 'dark' || saved === 'light') { applyTheme(saved); }
  } catch (e) {}

  /* ---------- cart ---------- */
  function applyCart(res) {
    $$('[data-ws-count]').forEach(function (el) {
      el.textContent = String(res.count).replace(/[0-9]/g, function (d) { return '۰۱۲۳۴۵۶۷۸۹'.charAt(d); });
    });
    var mini = $('#ws-mini'); if (mini && res.mini != null) { mini.innerHTML = res.mini; }
    var cart = $('#ws-cart'); if (cart && res.cart != null) { cart.innerHTML = res.cart; }
    $$('[data-ws-totals]').forEach(function (el) { if (res.totals != null) { el.innerHTML = res.totals; } });
  }
  function cart(op, data, btn) {
    data = data || {}; data.op = op;
    var st = $('#wsf-state'); if (st && st.value) { data.state = st.value; }
    if (btn) { btn.classList.add('is-busy'); }
    return post('wipishop_cart', data).then(function (res) {
      if (btn) { btn.classList.remove('is-busy'); }
      if (!res || !res.ok) { toast((res && res.message) || T.error); return res; }
      applyCart(res);
      return res;
    }).catch(function () { if (btn) { btn.classList.remove('is-busy'); } fail(); });
  }

  /* ---------- variable products ---------- */
  function initVars(box) {
    var data = [];
    try { data = JSON.parse(box.getAttribute('data-ws-vars') || '[]'); } catch (e) {}
    var sels = $$('[data-ws-vattr]', box);
    var priceEl = $('#ws-price'), note = $('#ws-vnote'), qty = $('#ws-qty');
    var base = priceEl ? priceEl.innerHTML : '';
    function find(chosen) {
      for (var i = 0; i < data.length; i++) {
        var v = data[i], ok = true;
        for (var k in chosen) {
          if (Object.prototype.hasOwnProperty.call(chosen, k)) {
            var want = v.attrs[k];
            if (want !== undefined && want !== '' && want !== chosen[k]) { ok = false; break; }
          }
        }
        if (ok) { return v; }
      }
      return null;
    }
    function update() {
      var chosen = {}, all = true;
      sels.forEach(function (s) {
        chosen[s.getAttribute('data-ws-vattr')] = s.value;
        if (!s.value) { all = false; }
      });
      var v = all ? find(chosen) : null;
      var usable = !!(v && v.in_stock);
      $$('[data-ws-needvar]').forEach(function (b) {
        if (usable) { b.setAttribute('data-ws-vid', v.id); } else { b.removeAttribute('data-ws-vid'); }
      });
      if (v && priceEl) { priceEl.innerHTML = v.html; } else if (priceEl) { priceEl.innerHTML = base; }
      if (note) {
        if (all && !usable) { note.hidden = false; note.textContent = T.noCombo || ''; } else { note.hidden = true; }
      }
      if (qty && usable) {
        qty.setAttribute('max', v.max || 1);
        if ((parseInt(ascii(qty.value), 10) || 1) > v.max) { qty.value = Math.max(1, v.max); }
      }
    }
    sels.forEach(function (s) { s.addEventListener('change', update); });
  }
  $$('[data-ws-vars]').forEach(initVars);
  /* colour swatches drive the hidden <select> of the same attribute */
  $$('.ws-swatches').forEach(function (group) {
    var field = group.closest('.ws-field'), sel = $('select', field), cur = $('.ws-swatch-cur', field);
    if (!sel) { return; }
    function sync() {
      $$('.ws-swatch', group).forEach(function (b) {
        var on = b.getAttribute('data-ws-swatch') === sel.value;
        b.setAttribute('aria-checked', on ? 'true' : 'false');
      });
      if (cur) { cur.textContent = sel.value ? '— ' + sel.value : ''; }
    }
    group.addEventListener('click', function (e) {
      var b = e.target.closest('.ws-swatch');
      if (!b) { return; }
      var v = b.getAttribute('data-ws-swatch');
      sel.value = sel.value === v ? '' : v;
      sel.dispatchEvent(new Event('change', { bubbles: true }));
      sync();
    });
    sel.addEventListener('change', sync);
    sync();
  });


  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-ws-add],[data-ws-remove],[data-ws-cartstep],[data-ws-coupon],[data-ws-step],[data-ws-drawer],[data-ws-wish],[data-ws-thumb],[data-ws-panel],[data-ws-tab],[data-ws-theme-toggle],[data-ws-confirm],[data-ws-otp-send],[data-ws-side]');
    if (!t) { return; }

    if (t.hasAttribute('data-ws-add')) {
      e.preventDefault();
      var vid = t.getAttribute('data-ws-vid');
      if (t.hasAttribute('data-ws-needvar') && !vid) {
        var nt = $('#ws-vnote');
        toast(nt && !nt.hidden ? nt.textContent : T.pickOpts);
        return;
      }
      var qi = t.getAttribute('data-ws-qty-input');
      var qty = qi && $('#' + qi) ? parseInt(ascii($('#' + qi).value), 10) || 1 : 1;
      var go = t.getAttribute('data-ws-go');
      cart('add', { pid: t.getAttribute('data-ws-add'), vid: vid || 0, qty: qty }, t).then(function (res) {
        if (res && res.ok) {
          if (go === 'checkout') { location.href = C.checkout; } else if (res.redirect) { location.href = res.redirect; } else { toast(T.added); }
        }
      });
    } else if (t.hasAttribute('data-ws-remove')) {
      e.preventDefault();
      cart('remove', { key: t.getAttribute('data-ws-remove') }, t);
    } else if (t.hasAttribute('data-ws-cartstep')) {
      var box = t.closest('[data-key]');
      var cur = parseInt(ascii($('span', box).textContent), 10) || 1;
      cart('set', { key: box.getAttribute('data-key'), qty: cur + parseInt(t.getAttribute('data-ws-cartstep'), 10) }, t);
    } else if (t.hasAttribute('data-ws-coupon')) {
      var code = $('#ws-coupon');
      cart('coupon', { code: code ? code.value : '' }, t).then(function (res) {
        var m = $('#ws-msg');
        if (res && res.ok) { setMsg(m, res.message, true); } else { setMsg(m, res && res.message); }
      });
    } else if (t.hasAttribute('data-ws-step')) {
      var inp = $('#ws-qty'); if (!inp) { return; }
      var max = parseInt(inp.getAttribute('max'), 10) || 99;
      var v = (parseInt(ascii(inp.value), 10) || 1) + parseInt(t.getAttribute('data-ws-step'), 10);
      inp.value = Math.max(1, Math.min(max, v));
    } else if (t.hasAttribute('data-ws-drawer')) {
      var d = $('.ws-drawer'); if (d) { d.hidden = !d.hidden; }
    } else if (t.hasAttribute('data-ws-wish')) {
      e.preventDefault();
      post('wipishop_wish', { pid: t.getAttribute('data-ws-wish') }).then(function (res) {
        if (res && res.ok) { t.classList.toggle('is-on', !!res.on); }
        else if (res && res.login) { toast(T.loginReq); setTimeout(function () { location.href = res.login; }, 900); }
        else { fail(); }
      }).catch(fail);
    } else if (t.hasAttribute('data-ws-thumb')) {
      var main = $('#ws-main-img');
      if (main) {
        var im = main.querySelector('img');
        if (im) { im.removeAttribute('srcset'); im.removeAttribute('sizes'); im.setAttribute('src', t.getAttribute('data-ws-thumb')); }
        else { main.insertAdjacentHTML('afterbegin', '<img src="' + t.getAttribute('data-ws-thumb') + '" alt="">'); }
      }
      $$('.ws-gallery__thumbs button').forEach(function (b) { b.classList.remove('is-on'); });
      t.classList.add('is-on');
    } else if (t.hasAttribute('data-ws-panel')) {
      var key = t.getAttribute('data-ws-panel');
      $$('[data-ws-panel]').forEach(function (b) { b.classList.toggle('is-on', b === t); });
      $$('.ws-panel').forEach(function (p) { p.classList.toggle('is-on', p.getAttribute('data-panel') === key); });
    } else if (t.hasAttribute('data-ws-tab')) {
      e.preventDefault();
      var pane = t.getAttribute('data-ws-tab');
      $$('.ws-form[data-pane]').forEach(function (f) { f.classList.toggle('is-on', f.getAttribute('data-pane') === pane); });
      $$('.ws-tabs [data-ws-tab]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-ws-tab') === pane); });
      setMsg($('#ws-msg'), '');
    } else if (t.hasAttribute('data-ws-theme-toggle')) {
      var el = $('.wipishop[data-theme]');
      var dark = el && (el.getAttribute('data-theme') === 'dark' ||
        (el.getAttribute('data-theme') === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches));
      var next = dark ? 'light' : 'dark';
      applyTheme(next);
      try { localStorage.setItem('wipishop_theme', next); } catch (err) {}
    } else if (t.hasAttribute('data-ws-confirm')) {
      if (!window.confirm(t.getAttribute('data-ws-confirm'))) { e.preventDefault(); }
    } else if (t.hasAttribute('data-ws-side')) {
      e.preventDefault();
      var app = t.closest('.ws-app'); if (app) { app.classList.toggle('is-open'); }
    } else if (t.hasAttribute('data-ws-otp-send')) {
      e.preventDefault();
      var form = t.closest('form'), msg0 = $('#ws-msg');
      t.classList.add('is-busy'); setMsg(msg0, '');
      post('wipishop_otp_send', { phone: $('[name=phone]', form).value }).then(function (res) {
        t.classList.remove('is-busy');
        if (res && res.ok) {
          setMsg(msg0, res.message || T.otpSent, true);
          $('[data-ws-otp-code]', form).hidden = false;
          $('[data-ws-otp-go]', form).hidden = false;
          $('[name=code]', form).focus();
        } else { setMsg(msg0, (res && res.message) || T.error); }
      }).catch(function () { t.classList.remove('is-busy'); fail(); });
    }
  });

  /* ---------- checkout ---------- */
  var co = $('#ws-checkout');
  if (co) {
    var st = $('#wsf-state');
    if (st) {
      st.addEventListener('change', function () { cart('quote', {}); });
    }
    co.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = $('button[type=submit]', co), msg = $('#ws-msg');
      $$('.ws-field.is-bad', co).forEach(function (f) { f.classList.remove('is-bad'); });
      setMsg(msg, '');
      btn.classList.add('is-busy');
      post('wipishop_checkout', new FormData(co)).then(function (res) {
        if (res && res.ok && res.redirect) { location.href = res.redirect; return; }
        btn.classList.remove('is-busy');
        if (res && res.login) { location.href = res.login; return; }
        if (res && res.field) {
          var f = $('[name="f[' + res.field + ']"]', co);
          if (f) { f.closest('.ws-field').classList.add('is-bad'); f.focus(); }
        }
        setMsg(msg, (res && res.message) || T.error);
      }).catch(function () { btn.classList.remove('is-busy'); fail(); });
    });
  }

  /* ---------- password visibility toggle ---------- */
  $$('.ws-login input[type=password]').forEach(function (input) {
    var wrap = document.createElement('span');
    wrap.className = 'ws-pw';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var b = document.createElement('button');
    b.type = 'button';
    b.className = 'ws-pw__btn';
    b.setAttribute('aria-label', T.showPass || 'Show password');
    b.innerHTML = '<svg class="ws-i-on" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>' +
      '<svg class="ws-i-off" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 5.1A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3.2 4.2M6.6 6.7A17 17 0 0 0 2 12s3.6 7 10 7a9.7 9.7 0 0 0 4.2-.9"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';
    b.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      b.classList.toggle('is-on', show);
      b.setAttribute('aria-label', show ? (T.hidePass || 'Hide password') : (T.showPass || 'Show password'));
    });
    wrap.appendChild(b);
  });

  /* ---------- login / register / lost / otp ---------- */
  $$('form[data-ws-auth]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = $('button[type=submit]', form), msg = $('#ws-msg');
      setMsg(msg, '');
      btn.classList.add('is-busy');
      post('wipishop_' + form.getAttribute('data-ws-auth'), new FormData(form)).then(function (res) {
        btn.classList.remove('is-busy');
        if (res && res.ok) {
          if (res.redirect) { location.href = res.redirect; return; }
          setMsg(msg, res.message, true);
          return;
        }
        setMsg(msg, (res && res.message) || T.error);
      }).catch(function () { btn.classList.remove('is-busy'); fail(); });
    });
  });

  /* ---------- reviews ---------- */
  $$('form[data-ws-review]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = $('button[type=submit]', form), msg = $('[data-ws-rmsg]', form);
      var fd = new FormData(form); fd.append('pid', form.getAttribute('data-ws-review'));
      setMsg(msg, ''); btn.classList.add('is-busy');
      post('wipishop_review', fd).then(function (res) {
        btn.classList.remove('is-busy');
        if (res && res.ok) {
          if (res.reload) { location.reload(); return; }
          setMsg(msg, res.message, true); form.reset();
        } else { setMsg(msg, (res && res.message) || T.error); }
      }).catch(function () { btn.classList.remove('is-busy'); fail(); });
    });
  });
  /* Quick top-up amounts */
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-ws-amount]') : null;
    if (!b) { return; }
    var f = b.closest('form');
    var i = f && f.querySelector('input[name="amount"]');
    if (i) { i.value = b.getAttribute('data-ws-amount'); i.focus(); }
  });
})();

/* Responsive tables: copy each <th> text onto its cells so the CSS can stack rows as cards on phones. */
(function () {
  'use strict';
  function stack() {
    var tables = document.querySelectorAll('.wipishop .ws-table');
    for (var i = 0; i < tables.length; i++) {
      var t = tables[i], ths = t.querySelectorAll('thead th');
      if (!ths.length || t.classList.contains('ws-table--stack')) { continue; }
      var rows = t.querySelectorAll('tbody tr');
      for (var r = 0; r < rows.length; r++) {
        var tds = rows[r].children;
        for (var c = 0; c < tds.length && c < ths.length; c++) {
          if (tds[c].tagName === 'TD' && ths[c].textContent.trim()) { tds[c].setAttribute('data-label', ths[c].textContent.trim()); }
        }
      }
      t.classList.add('ws-table--stack');
    }
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', stack); } else { stack(); }
})();

/* WIPI Builder: entrance animations. Elements are only hidden once this script has run. */
(function () {
  'use strict';
  function init() {
    var els = Array.prototype.slice.call(document.querySelectorAll('[data-an]'));
    if (!els.length) { return; }
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (reduce || !('IntersectionObserver' in window)) { els.forEach(function (e) { e.classList.add('is-in'); }); return; }
    document.documentElement.classList.add('ws-js');
    var io = new IntersectionObserver(function (list) {
      list.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    els.forEach(function (e) { io.observe(e); });
  }
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
})();
