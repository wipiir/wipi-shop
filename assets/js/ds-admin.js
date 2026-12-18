/* WIPI design system — Settings > Look and colours: theme gallery, light/dark switch, live preview.
   Choosing a theme fills the real form fields (colours, radii, border width, shadow, button shape …),
   so nothing is hidden: every value can still be edited and is saved with the normal "Save" button.
   While you edit, the preview AND this admin page follow the values, so you see the result before saving. */
(function ($) {
  'use strict';
  var DS = (window.WIPISHOP_ADMIN && window.WIPISHOP_ADMIN.ds) || null;
  if (!DS || !$('#wsa-themes').length) { return; }

  var $form = $('.wsa-sform');
  var $live = $('#wsa-live');
  var $wrap = $('.wsa-wrap').first();
  var LIGHT = ['primary', 'primary_dark', 'primary_soft', 'accent', 'bg', 'surface', 'text', 'text_second', 'muted', 'muted_2', 'border', 'border_2', 'success', 'warning', 'danger'];
  var FRONT = { // brand key -> storefront variable (mirror of WIPIShop_Assets::vars)
    primary: '--ws-primary', primary_dark: '--ws-primary-dk', primary_soft: '--ws-soft', accent: '--ws-accent', bg: '--ws-bg', surface: '--ws-surface',
    text: '--ws-text', text_second: '--ws-text2', muted: '--ws-muted', muted_2: '--ws-muted2', border: '--ws-border', border_2: '--ws-border2',
    success: '--ws-ok', warning: '--ws-warning', danger: '--ws-danger'
  };
  var ADMIN = { // brand key -> admin variable (mirror of WIPIShop_Assets::admin_vars)
    primary: '--p', primary_dark: '--p-dk', primary_soft: '--p-soft', accent: '--accent', bg: '--paper', surface: '--surface', text: '--ink', text_second: '--text2',
    muted: '--mut', muted_2: '--mut2', border: '--bd', border_2: '--bd2', success: '--ok', warning: '--warn', danger: '--danger'
  };

  function field(key) { return $form.find('[name="wipishop[brand][' + key + ']"]'); }
  function val(key) { var $f = field(key); return $f.length ? $f.val() : ''; }
  function setVal(key, v) {
    var $f = field(key);
    if (!$f.length) { return; }
    $f.val(v);
    if ($f.is('[type=color]')) { $f.closest('.wsa-colorbox').find('code').text(String(v).toUpperCase()); }
    $f.trigger('change');
  }
  function onColor(hex) {
    var h = String(hex || '').replace('#', '');
    if (h.length === 3) { h = h[0] + h[0] + h[1] + h[1] + h[2] + h[2]; }
    if (h.length !== 6) { return '#FFFFFF'; }
    var c = [0, 2, 4].map(function (i) { var v = parseInt(h.substr(i, 2), 16) / 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); });
    return (0.2126 * c[0] + 0.7152 * c[1] + 0.0722 * c[2]) > 0.2 ? '#14110F' : '#FFFFFF';
  }
  function px(v, d, max) { v = parseFloat(v); return (isFinite(v) ? Math.max(0, Math.min(max, v)) : d); }
  function systemDark() { return !!(window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches); }
  function isDark(mode) { return mode === 'dark' || (mode === 'auto' && systemDark()); }

  function currentKey() { var k = String(val('preset') || DS['default']); return DS.presets[k] ? k : DS['default']; }

  /* Palette for the current form values, in light or dark. Colours the owner picked stay in dark mode. */
  function palette(dark) {
    var pre = DS.presets[currentKey()], d = pre.dark, out = {};
    LIGHT.forEach(function (k) { out[k] = val(k) || pre.brand[k]; });
    if (dark) {
      var ownP = String(out.primary).toLowerCase() !== String(pre.brand.primary).toLowerCase();
      var ownA = String(out.accent).toLowerCase() !== String(pre.brand.accent).toLowerCase();
      ['bg', 'surface', 'text', 'text_second', 'muted', 'muted_2', 'border', 'border_2', 'primary_soft'].forEach(function (k) { out[k] = d[k]; });
      if (!ownP) { out.primary = d.primary; out.primary_dark = d.primary_dark; }
      if (!ownA) { out.accent = d.accent; }
    }
    return out;
  }

  function shape() {
    var md = px(val('radius_md'), 8, 30), btn = val('btn_style');
    return {
      rsm: px(val('radius_sm'), 6, 30) + 'px', rmd: md + 'px', rlg: px(val('radius_lg'), 12, 40) + 'px',
      btn: btn === 'square' ? '4px' : (btn === 'pill' ? '999px' : md + 'px'),
      bw: px(val('border_w'), 1, 4) + 'px', sh: px(val('shadow'), 0, 14) + 'px',
      hw: String(val('h_weight') || DS.presets[currentKey()].brand.h_weight),
      fd: 'var(--ws-font)'
    };
  }

  function paintPreview() {
    var dark = isDark(String(val('theme') || 'light')), p = palette(dark), s = shape(), st = $live[0].style;
    $live.attr('data-theme', dark ? 'dark' : 'light');
    Object.keys(FRONT).forEach(function (k) { st.setProperty(FRONT[k], p[k]); });
    st.setProperty('--ws-on-primary', onColor(p.primary)); st.setProperty('--ws-on-accent', onColor(p.accent));
    st.setProperty('--ws-r-sm', s.rsm); st.setProperty('--ws-r-md', s.rmd); st.setProperty('--ws-r-lg', s.rlg); st.setProperty('--ws-btn-r', s.btn);
    st.setProperty('--ws-bw', s.bw); st.setProperty('--ws-shadow', s.sh); st.setProperty('--ws-hw', s.hw); st.setProperty('--ws-fd', s.fd);
    st.setProperty('--ws-card-lift', val('card_hover') === 'lift' ? '6px' : '0px');
    $live.find('.ws-pcard__img').css('color', p.primary);
  }

  /* The admin screen itself follows the form too (inline variables beat the saved ones until you save). */
  function paintAdmin() {
    if (!$wrap.length) { return; }
    var f = field('admin_theme'), mode = f.length ? String(f.val() || 'light') : 'light';
    var p = palette(isDark(mode)), s = shape(), st = $wrap[0].style;
    Object.keys(ADMIN).forEach(function (k) { st.setProperty(ADMIN[k], p[k]); });
    st.setProperty('--on-p', onColor(p.primary)); st.setProperty('--on-accent', onColor(p.accent));
    st.setProperty('--r-sm', s.rsm); st.setProperty('--r-md', s.rmd); st.setProperty('--r-lg', s.rlg); st.setProperty('--btn-r', s.btn);
    st.setProperty('--bw', s.bw); st.setProperty('--sh', s.sh); st.setProperty('--hw', s.hw); st.setProperty('--fd', s.fd);
    document.body.style.setProperty('--wsd-page', p.bg);
  }

  function paint() { paintPreview(); paintAdmin(); }

  function setBodyTheme(key) {
    var cls = document.body.className.replace(/\bwsd-(ink|block|luxe|pop)\b/g, '').replace(/\s+/g, ' ').trim();
    document.body.className = cls + ' wsd-' + key;
  }
  function setBodyMode() {
    var f = field('admin_theme'), m = f.length ? (f.val() || 'light') : 'light';
    var cls = document.body.className.replace(/\bwsd-mode-(light|dark|auto)\b/g, '').replace(/\s+/g, ' ').trim();
    document.body.className = cls + ' wsd-mode-' + m;
  }

  function applyTheme(key) {
    var pre = DS.presets[key]; if (!pre) { return; }
    $('#wsa-themes .wsa-theme').each(function () { var on = $(this).data('key') === key; $(this).toggleClass('is-on', on).attr('aria-checked', on ? 'true' : 'false'); });
    Object.keys(pre.brand).forEach(function (k) { if (k !== 'preset') { setVal(k, pre.brand[k]); } });
    setVal('preset', key);
    setBodyTheme(key);
    paint();
    $('#wsa-dirty').prop('hidden', false);
  }

  $('#wsa-themes').on('click', '.wsa-theme', function () { applyTheme(String($(this).data('key'))); });
  $('#wsa-themes').on('click', '.wsa-modes button', function () {
    var m = String($(this).data('mode'));
    $('#wsa-themes .wsa-modes button').removeClass('is-on').attr('aria-checked', 'false');
    $(this).addClass('is-on').attr('aria-checked', 'true');
    setVal('theme', m); paint();
  });
  $form.on('input change', '[name^="wipishop[brand]"]', function () {
    var n = $(this).attr('name') || '';
    if (/\[preset\]/.test(n)) { var k = String($(this).val()); $('#wsa-themes .wsa-theme').each(function () { $(this).toggleClass('is-on', $(this).data('key') === k); }); setBodyTheme(k); }
    if (/\[theme\]/.test(n)) { var m = String($(this).val()); $('#wsa-themes .wsa-modes button').each(function () { $(this).toggleClass('is-on', $(this).data('mode') === m); }); }
    if (/\[admin_theme\]/.test(n)) { setBodyMode(); }
    if ($(this).is('[type=color]')) { $(this).closest('.wsa-colorbox').find('code').text(String($(this).val()).toUpperCase()); }
    paint();
  });
  paint();
})(jQuery);
