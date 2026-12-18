/* WIPI Shop — admin script */
(function ($) {
  'use strict';
  var RV = (window.WIPISHOP_ADMIN && window.WIPISHOP_ADMIN.rv) || {};
  function rv(k, d) { return RV[k] || d; }
  var A = window.WIPISHOP_ADMIN || {};

  function pick(title, cb, multiple) {
    var frame = wp.media({ title: title, button: { text: A.use }, multiple: !!multiple });
    frame.on('select', function () { cb(frame.state().get('selection').toJSON()); });
    frame.open();
  }

  /* brand: logo picker */
  $(document).on('click', '.wsa-pick', function () {
    var input = $(this).siblings('.wsa-img-url');
    pick(A.chooseImage, function (items) { if (items[0]) { input.val(items[0].url); } }, false);
  });

  /* product: gallery */
  function syncGallery() {
    var ids = $('#wsa-gal .wsa-gi').map(function () { return $(this).data('id'); }).get();
    $('#wsa-gal-input').val(ids.join(','));
  }
  $('#wsa-gal-add').on('click', function () {
    pick(A.chooseImage, function (items) {
      items.forEach(function (it) {
        var src = (it.sizes && it.sizes.thumbnail) ? it.sizes.thumbnail.url : it.url;
        $('#wsa-gal').append('<span class="wsa-gi" data-id="' + it.id + '"><img src="' + src + '" width="70" height="70" alt=""><b>&times;</b></span>');
      });
      syncGallery();
    }, true);
  });
  $(document).on('click', '#wsa-gal .wsa-gi b', function () { $(this).parent().remove(); syncGallery(); });

  /* product: attributes repeater */
  $('#wsa-add-attr').on('click', function () {
    var i = Date.now();
    $('#wsa-attrs').append('<div class="wsa-attr"><input type="text" name="ws[attrs][' + i + '][name]" placeholder="' + A.name + '"><input type="text" name="ws[attrs][' + i + '][value]" placeholder="' + A.value + '"><button type="button" class="button wsa-rm">&times;</button></div>');
  });
  $(document).on('click', '.wsa-rm', function () { $(this).closest('.wsa-attr').remove(); });

  /* product: show sections for the chosen type */
  function typeSync() {
    var mode = window.WIPISHOP_MODE || 'mixed';
    var t = mode === 'mixed' ? ($('input[name="ws[type]"]:checked').val() || 'physical') : mode;
    $('[data-ws-show]').each(function () { $(this).toggle($(this).data('ws-show') === t); });
  }
  $(document).on('change', 'input[name="ws[type]"]', typeSync);
  typeSync();

  /* checkout fields editor */
  $('#wsa-add-field').on('click', function () {
    var html = $('#wsa-ftpl').html().replace(/__i__/g, 'n' + Date.now());
    $('#wsa-fbody').append(html);
  });


  /* shipping zones editor */
  $('#wsa-add-zone').on('click', function () {
    $('#wsa-zbody').append($('#wsa-ztpl').html().replace(/__i__/g, 'n' + Date.now()));
  });

  /* variable products */
  function ptypeSync() {
    var v = $('input[name="ws[ptype]"]:checked').val() || 'simple';
    $('[data-ws-ptype]').each(function () { $(this).toggle($(this).data('ws-ptype') === v); });
  }
  $(document).on('change', 'input[name="ws[ptype]"]', ptypeSync);
  ptypeSync();

  /* ---- variable attributes: colour swatches ---- */
  function ckey(s) {
    return String(s).toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[\u200c\u200b\s_\-]+/g, '');
  }
  function colorOf(label) { return (A.colors || {})[ckey(label)] || ''; }
  function optsOf($row) {
    return $.trim($row.find('textarea').val()).split(/[\n,،]+/).map($.trim).filter(Boolean)
      .filter(function (v, i, arr) { return arr.indexOf(v) === i; });
  }
  function isColor($row) {
    var t = $row.find('.wsa-vtype').val();
    if (t === 'color') { return true; }
    if (t === 'select') { return false; }
    if (/رنگ|colou?r/.test(ckey($row.find('input[name$="[name]"]').val() || ''))) { return true; }
    var o = optsOf($row);
    return o.length > 0 && o.every(function (x) { return !!colorOf(x); });
  }
  function renderSwatches($row) {
    var box = $row.find('.wsa-swatches'), i = $row.attr('data-i');
    var keep = {};
    try { keep = $.extend({}, JSON.parse($row.attr('data-colors') || '{}')); } catch (e) {}
    box.find('.wsa-sw-i').each(function () {
      keep[$(this).find('input[type=hidden]').val()] = $(this).find('input[type=color]').val();
    });
    var o = optsOf($row);
    if (!isColor($row) || !o.length) { box.empty().hide(); return; }
    var html = '<span class="wsa-sw-hint">' + esc(A.swatchHint || '') + '</span>';
    o.forEach(function (label, j) {
      var c = keep[label] || colorOf(label) || '#cbcbcb';
      html += '<label class="wsa-sw-i"><input type="color" name="ws[vattrs][' + i + '][sw][' + j + '][color]" value="' + esc(c) + '">' +
        '<input type="hidden" name="ws[vattrs][' + i + '][sw][' + j + '][label]" value="' + esc(label) + '"><span>' + esc(label) + '</span></label>';
    });
    box.html(html).show();
  }
  var swTimer;
  $(document).on('input change', '.wsa-vattr textarea, .wsa-vattr input[name$="[name]"], .wsa-vtype', function () {
    var $row = $(this).closest('.wsa-vattr');
    clearTimeout(swTimer);
    swTimer = setTimeout(function () { renderSwatches($row); }, 250);
  });
  $('.wsa-vattr').each(function () { renderSwatches($(this)); });

  $('#wsa-add-vattr').on('click', function () {
    var i = Date.now(), n = 'ws[vattrs][' + i + ']';
    $('#wsa-vattrs').append('<div class="wsa-vattr" data-i="' + i + '" data-colors="{}"><div class="wsa-vattr__head"><input type="text" name="' + n + '[name]" placeholder="' + esc(A.attrName) + '">' +
      '<select class="wsa-vtype" name="' + n + '[type]"><option value="auto">' + esc(A.typeAuto) + '</option><option value="select">' + esc(A.typeSelect) + '</option><option value="color">' + esc(A.typeColor) + '</option></select></div>' +
      '<textarea name="' + n + '[options]" rows="2" placeholder="' + esc(A.attrOptions) + '"></textarea><button type="button" class="button wsa-rm-vattr">&times;</button><div class="wsa-swatches"></div></div>');
  });
  $(document).on('click', '.wsa-rm-vattr', function () { $(this).closest('.wsa-vattr').remove(); });

  function esc(s) { return String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;'); }
  $('#wsa-gen').on('click', function () {
    var attrs = [];
    $('#wsa-vattrs .wsa-vattr').each(function () {
      var n = $.trim($(this).find('input[name$="[name]"]').val());
      var o = $.trim($(this).find('textarea').val()).split(/[\n,،]+/).map($.trim).filter(Boolean);
      if (n && o.length) { attrs.push({ name: n, options: o }); }
    });
    if (!attrs.length) { return; }
    var combos = [{}];
    attrs.forEach(function (a) {
      var next = [];
      combos.forEach(function (c) { a.options.forEach(function (o) { var x = $.extend({}, c); x[a.name] = o; next.push(x); }); });
      combos = next;
    });
    var existing = {};
    $('#wsa-vars .wsa-vrow').each(function () { existing[$(this).attr('data-key')] = 1; });
    combos.forEach(function (c) {
      var key = JSON.stringify(c);
      if (existing[key]) { return; }
      var i = 'n' + Date.now() + Math.floor(Math.random() * 1000);
      var n = 'ws[vars][' + i + ']';
      var label = Object.keys(c).map(function (k) { return c[k]; }).join(' / ');
      var hidden = '<input type="hidden" name="' + n + '[id]" value="0">';
      Object.keys(c).forEach(function (k) { hidden += '<input type="hidden" name="' + n + '[attrs][' + esc(k) + ']" value="' + esc(c[k]) + '">'; });
      $('#wsa-vars').append('<tr class="wsa-vrow" data-key="' + esc(key) + '"><td><b>' + esc(label) + '</b>' + hidden + '</td>' +
        '<td><input type="number" step="any" min="0" name="' + n + '[price]"></td><td><input type="number" step="any" min="0" name="' + n + '[sale]"></td>' +
        '<td><input type="text" name="' + n + '[sku]"></td><td><label><input type="checkbox" name="' + n + '[manage]" value="1"></label> <input type="number" min="0" class="small-text" name="' + n + '[stock]" value="0"></td>' +
        '<td><label><input type="checkbox" name="' + n + '[_delete]" value="1"> ' + A.del + '</label></td></tr>');
    });
  });

  /* setup wizard */
  var $wz = $('#wsa-wizard');
  if ($wz.length) {
    var step = 1, total = $wz.find('[data-wsa-step]').length;
    var $steps = $('#wsaz-steps .wsaz-step'), $fill = $('#wsaz-fill');
    var show = function (n) {
      step = Math.max(1, Math.min(total, n));
      $wz.find('[data-wsa-step]').each(function () { $(this).toggleClass('is-on', $(this).data('wsa-step') === step); });
      $steps.each(function (i) { $(this).toggleClass('is-now', i + 1 === step).toggleClass('is-done', i + 1 < step); });
      if ($steps.length > 1) {
        var h = $steps.eq(step - 1).position().top - $steps.eq(0).position().top;
        $fill.css('height', h + 'px');
      }
      $wz.find('[data-wsa-prev]').prop('disabled', step === 1);
      $wz.find('[data-wsa-next]').prop('hidden', step === total);
      $wz.find('[data-wsa-finish]').prop('hidden', step !== total);
      if (step === total) { buildReview(); }
      window.scrollTo(0, 0);
    };
    /* final review: summary of every field + things that need attention */
    var val = function (n) {
      var $f = $wz.find('[name="setup[' + n + ']"]');
      if (!$f.length) { return ''; }
      if ($f.is(':checkbox')) { return $f.is(':checked') ? '1' : ''; }
      if ($f.is(':radio')) { return $f.filter(':checked').val() || ''; }
      return $.trim(String($f.val() || ''));
    };
    var buildReview = function () {
      var $out = $('#wsaz-review').empty();
      var warn = [];
      var on = function (n) { return val(n) === '1'; };
      if (!on('wallet') && !on('zarinpal') && !on('bank') && !on('cod')) { warn.push(rv('nopay', 'هیچ روش پرداختی فعال نیست؛ مشتری نمی‌تواند خرید را کامل کند.')); }
      if (on('zarinpal') && !val('merchant')) { warn.push(rv('zp', 'زرین‌پال فعال شده ولی مرچنت‌کد خالی است؛ با ذخیره، درگاه غیرفعال می‌ماند.')); }
      if (on('bank') && !val('bank_info')) { warn.push(rv('bank', 'کارت‌به‌کارت فعال است ولی اطلاعات کارت خالی است.')); }
      if (!on('allow_register')) { warn.push(rv('reg', 'ثبت‌نام مشتری تازه بسته است؛ فقط کاربران موجود می‌توانند وارد شوند.')); }
      if (on('phone_required') && !on('sms_on')) { warn.push(rv('phone', 'موبایل اجباری است ولی پیامک فعال نیست؛ شماره تأیید نمی‌شود.')); }
      if (on('otp_login') && !on('sms_on')) { warn.push(rv('otp', 'ورود با کد پیامکی روشن است ولی پیامک فعال نیست.')); }
      if (on('sms_on') && !val('sms_key') && val('sms_provider') !== 'melipayamak') { warn.push(rv('smskey', 'پیامک فعال است ولی کلید API خالی است.')); }
      if (on('sms_on') && val('sms_provider') === 'melipayamak' && !val('sms_user')) { warn.push(rv('smsuser', 'برای ملی‌پیامک نام کاربری پنل را وارد کنید.')); }
      if (parseInt(val('pw_min'), 10) < 8) { warn.push(rv('pwmin', 'حداقل طول رمز کمتر از ۸ نویسه است.')); }
      if (!val('admin_email')) { warn.push(rv('mail', 'ایمیل مدیر خالی است؛ از ایمیل مدیر وردپرس استفاده می‌شود.')); }
      var $w = $('<div class="wsa-card wsaz-rv-warn"></div>').append($('<h2></h2>').text(warn.length ? rv('attn', 'نیازمند توجه') : rv('ready', 'همه‌چیز آماده است')));
      if (warn.length) { var $u = $('<ul></ul>'); warn.forEach(function (t) { $u.append($('<li></li>').text(t)); }); $w.append($u); }
      else { $w.append($('<p class="description"></p>').text(rv('none', 'موردی پیدا نشد. می‌توانید ذخیره کنید.'))); }
      $out.append($w);
      $wz.find('[data-wsa-step]').each(function () {
        var $sec = $(this); if ($sec.data('wsa-step') === total) { return; }
        var $dl = $('<dl class="wsaz-rv"></dl>');
        $sec.find('.wsa-field, .wsa-choices').each(function () {
          var $r = $(this), label, v;
          if ($r.hasClass('wsa-choices')) { label = $r.data('rv') || rv('opt', 'گزینه'); v = $.trim($r.find('input:checked').closest('.wsa-choice').find('b').text()); }
          else {
            label = $.trim($r.children('label').clone().children().remove().end().text());
            var $i = $r.find('input,select,textarea').first();
            if ($i.is(':checkbox')) { v = $i.is(':checked') ? rv('on', 'روشن') : rv('off', 'خاموش'); }
            else if ($i.is('select')) { v = $.trim($i.find('option:selected').text()); }
            else { v = $.trim(String($i.val() || '')).split('\n')[0]; }
          }
          $dl.append($('<dt></dt>').text(label), $('<dd></dd>').text(v || '—'));
        });
        if ($dl.children().length) {
          $out.append($('<div class="wsa-card"></div>').append($('<h2></h2>').text($.trim($sec.find('.wsaz-h').first().text())), $dl));
        }
      });
    };
    $wz.on('click', '[data-wsa-next]', function () { show(step + 1); });
    $wz.on('click', '[data-wsa-prev]', function () { show(step - 1); });
    $('#wsaz-steps').on('click', '[data-wsa-go]', function () { show(parseInt($(this).data('wsa-go'), 10)); });
    show(1);
  }

  /* settings: live search and unsaved-changes hint */
  $('#wsa-search').on('input', function () {
    var q = $.trim($(this).val()).toLowerCase();
    $('.wsa-sform .wsa-form .wsa-field').each(function () {
      var hit = !q || String($(this).data('search') || '').indexOf(q) !== -1;
      $(this).toggleClass('is-hidden', !hit);
    });
  });
  $('.wsa-sform').on('input change', 'input,select,textarea', function () { $('#wsa-dirty').prop('hidden', false); });

  $(document).on('submit', 'form[data-confirm]', function (e) {
    if (!window.confirm(A.confirm)) { e.preventDefault(); }
  });

  /* ---- list editor: "one item per line" textareas become a chip editor ---- */
  var L10N = $.extend({
    add: '\u0627\u0641\u0632\u0648\u062F\u0646', ph: '\u0646\u0648\u0634\u062A\u0646 \u0648 \u0632\u062F\u0646 Enter \u06CC\u0627 \u0648\u06CC\u0631\u06AF\u0648\u0644',
    all: '\u0627\u0641\u0632\u0648\u062F\u0646 \u0647\u0645\u0647', clear: '\u067E\u0627\u06A9\u200C\u06A9\u0631\u062F\u0646 \u0647\u0645\u0647',
    sugg: '\u067E\u06CC\u0634\u0646\u0647\u0627\u062F\u0647\u0627', count: '\u0645\u0648\u0631\u062F', rm: '\u062D\u0630\u0641'
  }, A.l10n || {});

  function listEnhance(ta) {
    if (ta.__wsaList) { return; }
    var $ta = $(ta);
    $ta.nextAll('.wsa-list').first().filter(function () { return !this.__owner; }).remove();
    var mode = $ta.attr('data-wsa-list') === 'any' ? 'any' : 'line';
    var splitter = mode === 'any' ? /[\r\n,\u060C]+/ : /[\r\n]+/;
    var sugg = [];
    try { sugg = JSON.parse($ta.attr('data-sugg') || '[]') || []; } catch (e) { sugg = []; }
    var items = [];
    function parse(v) {
      return String(v || '').split(splitter).map(function (s) { return $.trim(s); }).filter(Boolean);
    }
    function uniq(a) { var seen = {}; return a.filter(function (x) { if (seen[x]) { return false; } seen[x] = 1; return true; }); }
    items = uniq(parse(ta.value));

    var $w = $('<div class="wsa-list" dir="rtl"></div>');
    var $chips = $('<div class="wsa-list__chips"></div>');
    var $in = $('<input type="text" class="wsa-list__in" autocomplete="off">').attr('placeholder', $ta.attr('placeholder') || L10N.ph);
    var $bar = $('<div class="wsa-list__bar"></div>');
    var $cnt = $('<span class="wsa-list__cnt"></span>');
    var $clr = $('<button type="button" class="wsa-list__btn is-del"></button>').text(L10N.clear);
    var $sg = $('<div class="wsa-list__sugg"></div>');
    $bar.append($cnt, $clr);
    $w.append($chips, $bar, $sg);
    $ta.after($w).hide();
    $w[0].__owner = ta;
    ta.__wsaList = true;

    function sync() {
      ta.value = items.join('\n');
      $ta.trigger('input');
    }
    function render() {
      $chips.empty();
      items.forEach(function (t, i) {
        var $c = $('<span class="wsa-chip" draggable="true"></span>').attr('data-i', i);
        $('<span class="wsa-chip__t"></span>').text(t).appendTo($c);
        $('<button type="button" class="wsa-chip__x" aria-label="' + L10N.rm + '">&times;</button>').appendTo($c);
        $chips.append($c);
      });
      $chips.append($in);
      $cnt.text(items.length + ' ' + L10N.count);
      $clr.prop('hidden', !items.length);
      $sg.empty();
      var rest = sugg.filter(function (s) { return items.indexOf(s) < 0; });
      if (rest.length) {
        $('<b class="wsa-list__sl"></b>').text(L10N.sugg).appendTo($sg);
        $('<button type="button" class="wsa-list__btn is-all"></button>').text(L10N.all).appendTo($sg);
        rest.forEach(function (s) { $('<button type="button" class="wsa-sg"></button>').text('+ ' + s).attr('data-v', s).appendTo($sg); });
      }
    }
    function addMany(arr) {
      var n = false;
      arr.forEach(function (x) { x = $.trim(x); if (x && items.indexOf(x) < 0) { items.push(x); n = true; } });
      if (n) { sync(); }
      render();
    }
    function flush() { var v = $in.val(); if ($.trim(v)) { $in.val(''); addMany(parse(v)); } }

    $w.on('keydown', '.wsa-list__in', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); flush(); $in.trigger('focus'); }
      else if (e.key === 'Backspace' && !this.value && items.length) { items.pop(); sync(); render(); $in.trigger('focus'); }
    });
    $w.on('input', '.wsa-list__in', function () {
      if (mode === 'any' && /[,\u060C]$/.test(this.value)) { flush(); $in.trigger('focus'); }
    });
    $w.on('paste', '.wsa-list__in', function (e) {
      var d = (e.originalEvent.clipboardData || window.clipboardData);
      var t = d ? d.getData('text') : '';
      if (t && splitter.test(t)) { e.preventDefault(); addMany(parse(t)); $in.trigger('focus'); }
    });
    $w.on('blur', '.wsa-list__in', flush);
    $w.on('click', function (e) { if ($(e.target).is('.wsa-list,.wsa-list__chips')) { $in.trigger('focus'); } });
    $w.on('click', '.wsa-chip__x', function () {
      items.splice(+$(this).closest('.wsa-chip').attr('data-i'), 1); sync(); render();
    });
    $w.on('dblclick', '.wsa-chip__t', function () {
      var $c = $(this).closest('.wsa-chip'), i = +$c.attr('data-i');
      var $e = $('<input type="text" class="wsa-chip__edit">').val(items[i]);
      $(this).replaceWith($e); $e.trigger('focus').trigger('select');
      function done(save) {
        var v = $.trim($e.val());
        if (save && v && (items.indexOf(v) < 0 || items[i] === v)) { items[i] = v; sync(); }
        render();
      }
      $e.on('keydown', function (ev) {
        if (ev.key === 'Enter') { ev.preventDefault(); done(true); }
        else if (ev.key === 'Escape') { done(false); }
      }).on('blur', function () { done(true); });
    });
    $w.on('click', '.wsa-sg', function () { addMany([$(this).attr('data-v')]); });
    $w.on('click', '.is-all', function () { addMany(sugg.slice()); });
    $clr.on('click', function () { items = []; sync(); render(); });

    var dragI = null;
    $w.on('dragstart', '.wsa-chip', function (e) {
      dragI = +$(this).attr('data-i');
      try { e.originalEvent.dataTransfer.setData('text/plain', String(dragI)); } catch (x) { /* ignore */ }
      $(this).addClass('is-drag');
    });
    $w.on('dragend', '.wsa-chip', function () { $('.wsa-chip').removeClass('is-drag is-over'); dragI = null; });
    $w.on('dragover', '.wsa-chip', function (e) { if (dragI !== null) { e.preventDefault(); $(this).addClass('is-over'); } });
    $w.on('dragleave', '.wsa-chip', function () { $(this).removeClass('is-over'); });
    $w.on('drop', '.wsa-chip', function (e) {
      e.preventDefault();
      var to = +$(this).attr('data-i');
      if (dragI === null || to === dragI) { return; }
      var m = items.splice(dragI, 1)[0]; items.splice(to, 0, m);
      dragI = null; sync(); render();
    });
    render();
  }
  function listScan(root) { $(root).find('textarea[data-wsa-list]').each(function () { listEnhance(this); }); }
  $(function () {
    listScan(document);
    if (window.MutationObserver) {
      new MutationObserver(function (m) {
        m.forEach(function (r) { $(r.addedNodes).each(function () { if (this.nodeType === 1) { listScan(this); if ($(this).is('textarea[data-wsa-list]')) { listEnhance(this); } } }); });
      }).observe(document.body, { childList: true, subtree: true });
    }
  });

})(jQuery);
