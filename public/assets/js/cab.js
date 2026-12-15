/* Office Cab pages. The server does every sum and every rule; this only sends clicks and shows the answer. */
(function () {
  'use strict';
  var csrf = document.body.getAttribute('data-csrf') || '';
  var ICON = { both: '✓', pickup: '↑', drop: '↓', none: '–' };
  var LABEL = { both: 'Both ways', pickup: 'Pick-up only', drop: 'Drop only', none: "Didn't come" };
  var $ = function (s, el) { return (el || document).querySelector(s); };
  var $$ = function (s, el) { return Array.prototype.slice.call((el || document).querySelectorAll(s)); };

  // ── Messages ───────────────────────────────────────────────────────────
  var toastTimer;
  function toast(text) {
    var t = $('.cab-toast');
    if (!t) { t = document.createElement('div'); t.className = 'cab-toast'; t.setAttribute('role', 'alert'); document.body.appendChild(t); }
    t.textContent = text;
    t.hidden = false;
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () { t.hidden = true; }, 6000);
  }

  function post(url, data) {
    return fetch(url, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' },
      body: JSON.stringify(data)
    }).then(function (r) {
      return r.text().then(function (text) {
        var j = null;
        try { j = JSON.parse(text); } catch (e) { /* signed out, or the server answered with a page */ }
        if (j && j.ok) return j;
        throw new Error(j && j.error ? j.error : (r.redirected || r.status === 403
          ? 'You may have been signed out. Refresh the page and try again.'
          : 'That was not saved. Check the connection and try again.'));
      });
    }, function () { throw new Error('No connection, so that was not saved. Try again in a moment.'); });
  }

  // ── Dialogs, confirmations, clickable rows, filters ────────────────────
  function ask(text, yes) {
    var d = document.createElement('dialog');
    d.className = 'cab-dialog';
    d.innerHTML = '<div class="in"><h2>Are you sure?</h2><p class="cab-muted"></p><div class="act"><button type="button" class="cab-btn" data-no>Go back</button><button type="button" class="cab-btn go" data-yes>Yes, continue</button></div></div>';
    $('p', d).textContent = text;
    document.body.appendChild(d);
    d.addEventListener('close', function () { d.remove(); });
    $('[data-no]', d).addEventListener('click', function () { d.close(); });
    $('[data-yes]', d).addEventListener('click', function () { d.close(); yes(); });
    d.showModal();
  }
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (f.id === 'cab-make') return;
    if (f.getAttribute('data-ask') && !f.dataset.sure) {
      e.preventDefault();
      ask(f.getAttribute('data-ask'), function () { f.dataset.sure = '1'; f.requestSubmit ? f.requestSubmit() : f.submit(); });
      return;
    }
    if (f.method === 'post') {
      if (f.dataset.sent) { e.preventDefault(); return; }   // a second click never sends it twice
      f.dataset.sent = '1';
    }
  });
  window.addEventListener('pageshow', function () { $$('form[data-sent]').forEach(function (f) { delete f.dataset.sent; delete f.dataset.sure; }); });
  document.addEventListener('click', function (e) {
    var t = e.target.closest('[data-open]');
    if (t) { var d = document.getElementById(t.getAttribute('data-open')); if (d) d.showModal(); return; }
    if (e.target.closest('[data-close]')) { e.target.closest('dialog').close(); return; }
    if (e.target.tagName === 'DIALOG' && e.target.classList.contains('cab-dialog')) { e.target.close(); return; }
    var row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a, button') && !String(window.getSelection())) location.href = row.getAttribute('data-href');
  });
  $$('form[data-auto]').forEach(function (f) { f.addEventListener('change', function () { f.submit(); }); });
  var go = $('[data-go-day]');
  if (go) go.addEventListener('change', function () { if (/^20\d\d-\d\d-\d\d$/.test(go.value) && go.value <= go.max) location.href = '/cabs/day/' + go.value; });

  // ── Month register ─────────────────────────────────────────────────────
  var reg = $('#cab-register');
  if (reg) {
    var menu = null, from = null;
    var close = function (focus) {
      if (!menu) return;
      menu.remove(); menu = null;
      from.setAttribute('aria-expanded', 'false');
      if (focus) from.focus();
      from = null;
    };
    var nice = function (d) { return new Date(d + 'T12:00:00').toLocaleDateString('en-IN', { weekday: 'short', day: 'numeric', month: 'long' }); };
    var name = function (cell) { return $('.who a', cell.closest('tr')).textContent; };
    var paint = function (cell, s) {
      cell.dataset.s = s;
      cell.textContent = ICON[s] || '';
      if (!s) { cell.classList.remove('noted'); delete cell.dataset.note; }
      cell.setAttribute('aria-label', name(cell) + ', ' + nice(cell.dataset.d) + ': ' + (LABEL[s] || 'not marked'));
    };
    var totals = function (j) {
      Object.keys(j.rows).forEach(function (id) {
        var tr = $('tr[data-user="' + id + '"]', reg);
        if (tr) $$('[data-t]', tr).forEach(function (td) { td.textContent = j.rows[id][td.dataset.t]; });
      });
      $$('[data-came]', reg).forEach(function (td) { td.textContent = j.came[td.dataset.came] || ''; });
      $$('[data-sum]', reg).forEach(function (td) { td.textContent = j.sum[td.dataset.sum]; });
    };
    // One save at a time, in the order they were clicked, so the totals always settle on the last one
    var queue = Promise.resolve();
    var save = function (cell, s) {
      var was = cell.dataset.s, note = cell.dataset.note;
      if (s === was) return;
      paint(cell, s);
      cell.classList.add('busy');
      queue = queue.then(function () {
        return post('/cabs/mark', { user_id: cell.closest('tr').dataset.user, day: cell.dataset.d, status: s }).then(totals).catch(function (err) {
          paint(cell, was);
          if (note) { cell.dataset.note = note; cell.classList.add('noted'); }
          toast(err.message);
        }).then(function () { cell.classList.remove('busy'); });
      });
    };
    var open = function (cell) {
      close();
      from = cell;
      cell.setAttribute('aria-expanded', 'true');
      menu = document.createElement('div');
      menu.className = 'cab-menu';
      menu.setAttribute('role', 'dialog');
      menu.setAttribute('aria-label', name(cell) + ', ' + nice(cell.dataset.d));
      var p = document.createElement('p');
      p.innerHTML = '<b></b><span class="cab-muted"></span>';
      $('b', p).textContent = name(cell);
      $('span', p).textContent = nice(cell.dataset.d) + (cell.dataset.note ? '. ' + cell.dataset.note : '');
      menu.appendChild(p);
      if (cell.dataset.lock) {
        var a = document.createElement('a');
        a.className = 'cab-link'; a.style.cssText = 'display:block;padding:4px 10px 10px';
        a.href = '/cabs/invoices/' + cell.dataset.lockId;
        a.textContent = 'Already billed on ' + cell.dataset.lock + '. Open the bill';
        menu.appendChild(a);
      } else {
        Object.keys(LABEL).forEach(function (s) {
          var b = document.createElement('button');
          b.type = 'button'; b.setAttribute('aria-pressed', String(cell.dataset.s === s));
          b.innerHTML = '<span class="cab-cell" data-s="' + s + '" aria-hidden="true">' + ICON[s] + '</span><span></span>';
          b.lastChild.textContent = LABEL[s];
          b.addEventListener('click', function () { var c = from; close(true); save(c, s); });
          menu.appendChild(b);
        });
        if (cell.dataset.s) {
          var sep = document.createElement('div'); sep.className = 'sep'; menu.appendChild(sep);
          var x = document.createElement('button');
          x.type = 'button'; x.textContent = 'Clear this day';
          x.addEventListener('click', function () { var c = from; close(true); save(c, ''); });
          menu.appendChild(x);
        }
      }
      document.body.appendChild(menu);
      var r = cell.getBoundingClientRect(), w = menu.offsetWidth, h = menu.offsetHeight;
      menu.style.left = Math.max(8, Math.min(r.left + r.width / 2 - w / 2, innerWidth - w - 8)) + 'px';
      menu.style.top = (r.bottom + 8 + h <= innerHeight ? r.bottom + 8 : Math.max(8, r.top - h - 8)) + 'px';
      var first = $('button[aria-pressed="true"]', menu) || $('button, a', menu);
      if (first) first.focus({ preventScroll: true });
    };
    reg.addEventListener('click', function (e) {
      var cell = e.target.closest('tbody .cab-cell');
      if (!cell || cell.disabled || cell.classList.contains('busy')) return;
      if (cell === from) close(); else open(cell);
    });
    document.addEventListener('mousedown', function (e) { if (menu && !menu.contains(e.target) && !e.target.closest('#cab-register .cab-cell')) close(); });
    document.addEventListener('keydown', function (e) {
      if (menu && e.key === 'Escape') { e.preventDefault(); close(true); return; }
      if (menu && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
        var items = $$('button, a', menu), i = items.indexOf(document.activeElement);
        e.preventDefault();
        items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
      }
    });
    window.addEventListener('scroll', function () { close(); }, { passive: true });
    window.addEventListener('resize', function () { close(); });
    reg.addEventListener('scroll', function () { close(); }, { passive: true });
    // On a narrow screen, start with today in view
    var now = $('thead .now', reg);
    if (now && reg.scrollWidth > reg.clientWidth) reg.scrollLeft = now.offsetLeft - reg.clientWidth / 2;
  }

  // ── One day ────────────────────────────────────────────────────────────
  var day = $('#cab-day');
  if (day) {
    var strip = $('.cab-strip a[aria-current]');
    if (strip) strip.parentNode.scrollLeft = strip.offsetLeft - strip.parentNode.clientWidth / 2 + strip.offsetWidth / 2;
    var recount = function () {
      var rows = $$('.cab-row', day), on = rows.map(function (r) { var b = $('[aria-pressed="true"]', r); return b ? b.dataset.v : ''; });
      var rode = on.filter(function (v) { return v && v !== 'none'; }).length;
      if (strip) strip.lastElementChild.textContent = rode ? rode + ' rode' : (on.some(Boolean) ? 'No cab' : 'Not marked');
    };
    $$('.cab-row', day).forEach(function (row) {
      var seg = $('.cab-seg', row), note = $('.note input', row);
      var send = function (status, withNote) {
        var d = { user_id: row.dataset.user, day: day.dataset.day, status: status };
        if (withNote) d.note = note.value;
        seg.setAttribute('aria-busy', 'true');
        return post('/cabs/mark', d).then(function () { seg.removeAttribute('aria-busy'); }, function (e) { seg.removeAttribute('aria-busy'); throw e; });
      };
      var show = function (v) {
        $$('button', seg).forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.v === v)); });
        if (note) { note.disabled = !v; if (!v) { note.value = ''; note.dataset.was = ''; } }
        recount();
      };
      var current = function () { var b = $('[aria-pressed="true"]', seg); return b ? b.dataset.v : ''; };
      seg.addEventListener('click', function (e) {
        var b = e.target.closest('button');
        if (!b || b.disabled || seg.hasAttribute('aria-busy')) return;
        var was = current(), text = note ? note.value : '', next = was === b.dataset.v ? '' : b.dataset.v;
        show(next);
        send(next).catch(function (err) { show(was); if (note) { note.value = text; note.dataset.was = text; } toast(err.message); });
      });
      if (note) {
        note.addEventListener('change', function () {
          if (note.value === note.dataset.was || !current()) return;
          var was = note.dataset.was;
          send(current(), true).then(function () { note.dataset.was = note.value; }, function (err) { note.value = was; toast(err.message); });
        });
        note.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); note.blur(); } });
      }
    });
  }

  // ── Add / change a person ──────────────────────────────────────────────
  var uf = $('#cab-user-form');
  if (uf) {
    var pick = $('#f-staff'), nm = $('#f-name'), typed = nm.value !== '' && !pick.value, differs = $('#f-differs'), wrap = $('#f-staff-rate-wrap'), sr = $('#f-staff-rate'), fromWrap = $('#f-from-wrap');
    nm.addEventListener('input', function () { typed = nm.value !== ''; });
    pick.addEventListener('change', function () {
      var o = pick.options[pick.selectedIndex];
      if (o.dataset.name) { nm.value = o.dataset.name; typed = false; } else if (!typed) { nm.value = ''; nm.focus(); }
    });
    var check = function () {
      if (!fromWrap) return;
      var rate = parseFloat($('#f-rate').value.replace(/[,₹\s]/g, '')), staff = differs.checked && sr.value.trim() !== '' ? parseFloat(sr.value.replace(/[,₹\s]/g, '')) : rate;
      var changed = rate !== parseFloat(uf.dataset.rate) || staff !== parseFloat(uf.dataset.staff) || $('#f-cab').value !== uf.dataset.cab;
      fromWrap.hidden = !changed;
    };
    differs.addEventListener('change', function () { wrap.hidden = !differs.checked; if (!differs.checked) sr.value = ''; else sr.focus(); check(); });
    uf.addEventListener('input', check);
    uf.addEventListener('change', check);
    check();
  }

  // ── Make a bill ────────────────────────────────────────────────────────
  var mk = $('#cab-make');
  if (mk) {
    var paper = $('#m-paper'), err = $('#m-error'), gaps = $('#m-gaps'), saveBtn = $('#m-save'), extras = $('#m-extras'), seq = 0, timer, saving = false;
    var kind = function () { return $('input[name="kind"]:checked', mk).value; };
    var everyone = function () { return kind() === 'staff' && $('#m-user').value === 'all'; };
    var data = function () {
      return { kind: kind(), 'for': kind() === 'owner' ? $('#m-cab').value : $('#m-user').value, start: $('#m-start').value, end: $('#m-end').value, notes: $('#m-notes').value,
        extras: everyone() ? [] : $$('.cab-extra', extras).map(function (x) { return { label: $('[data-x="label"]', x).value, amount: $('[data-x="amount"]', x).value }; }) };
    };
    var say = function (box, text) { box.hidden = !text; box.lastElementChild.textContent = text || ''; };
    var refresh = function () {
      var mine = ++seq;
      saveBtn.disabled = true;
      paper.classList.add('busy');
      post('/cabs/invoices/preview', data()).then(function (j) {
        if (mine !== seq) return;
        say(err, '');
        paper.innerHTML = j.html;
        say(gaps, !j.all && j.gaps.length ? 'Not marked, so counted as no cab. ' + j.gaps.join('. ') + '.' : '');
        saveBtn.disabled = saving || (j.all ? j.count === 0 : !(j.total > 0));
        saveBtn.textContent = j.all ? (j.count === 1 ? 'Save 1 invoice' : 'Save ' + j.count + ' invoices') : (kind() === 'owner' ? 'Save the bill' : 'Save the invoice');
        paper.classList.remove('busy');
      }).catch(function (e) {
        if (mine !== seq) return;
        say(err, e.message); say(gaps, '');
        paper.classList.remove('busy');
        paper.innerHTML = '<p class="cab-muted" style="padding:60px 0;text-align:center">The bill will show here once that is fixed.</p>';
      });
    };
    var soon = function () { saveBtn.disabled = true; clearTimeout(timer); timer = setTimeout(refresh, 350); };
    var sides = function () {
      $$('[data-for]', mk).forEach(function (x) { x.hidden = x.getAttribute('data-for') !== kind(); });
      $('[data-single]', mk).hidden = everyone();
    };
    $('#m-add').addEventListener('click', function () {
      var x = document.createElement('div');
      x.className = 'cab-extra';
      x.innerHTML = '<input class="cab-in" data-x="label" maxlength="80" placeholder="Toll" aria-label="What it is for"><input class="cab-in" data-x="amount" inputmode="text" placeholder="200" aria-label="Amount in rupees"><button type="button" class="cab-btn icon" style="width:40px;min-height:46px" aria-label="Remove"><span class="material-symbols-outlined">close</span></button>';
      $('button', x).addEventListener('click', function () { x.remove(); soon(); });
      extras.appendChild(x);
      $('input', x).focus();
    });
    $('#m-month').addEventListener('change', function () {
      var m = this.value;
      if (!/^20\d\d-\d\d$/.test(m)) return;
      var last = new Date(+m.slice(0, 4), +m.slice(5), 0).getDate(), end = m + '-' + String(last).padStart(2, '0'), max = $('#m-end').max;
      $('#m-start').value = m + '-01';
      $('#m-end').value = end > max ? max : end;
      soon();
    });
    mk.addEventListener('input', function (e) { if (e.target.id !== 'm-month' && e.target.name !== 'kind') soon(); });
    mk.addEventListener('change', function (e) { if (e.target.name === 'kind' || e.target.id === 'm-user') { sides(); soon(); } });
    mk.addEventListener('submit', function (e) {
      e.preventDefault();
      if (saving || saveBtn.disabled) return;
      saving = true; saveBtn.disabled = true;
      var text = saveBtn.textContent; saveBtn.textContent = 'Saving…';
      post('/cabs/invoices/new', data()).then(function (j) { location.href = j.to; }, function (x) {
        saving = false; saveBtn.textContent = text; saveBtn.disabled = false;
        say(err, x.message); err.scrollIntoView({ block: 'center' });
      });
    });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { saving = false; refresh(); } });
    sides();
    refresh();
  }

  // ── Print and PDF ──────────────────────────────────────────────────────
  var doc = $('#cab-doc'), pr = $('#cab-print-btn'), pdf = $('#cab-pdf');
  if (doc && pr) {
    pr.addEventListener('click', function () {
      if ($('#cab-print')) return;
      // Lift the bill to the top of the page so the print contains nothing else, then put it back
      var mark = document.createComment('bill'), host = document.createElement('div'), root = document.documentElement, title = document.title, done = false;
      doc.parentNode.insertBefore(mark, doc);
      host.id = 'cab-print'; host.appendChild(doc); document.body.appendChild(host);
      root.classList.add('cab-printing');
      if (pdf) document.title = pdf.dataset.name;   // the file name offered by "Save as PDF"
      var back = function () {
        if (done) return;
        done = true;
        root.classList.remove('cab-printing');
        document.title = title;
        mark.parentNode.insertBefore(doc, mark); mark.remove(); host.remove();
      };
      window.addEventListener('afterprint', back, { once: true });
      setTimeout(function () { try { window.print(); } finally { setTimeout(back, 500); } }, 60);
    });
  }
  if (doc && pdf) {
    pdf.addEventListener('click', function () {
      if (typeof html2pdf === 'undefined') { toast('The PDF tool did not load. Use Print, then "Save as PDF".'); return; }
      if (pdf.disabled) return;
      var copy = doc.cloneNode(true), host = document.createElement('div');
      copy.removeAttribute('id');
      copy.style.cssText = 'box-shadow:none;margin:0;width:100%;max-width:none;min-width:0';
      // Measured at the width of an A4 page, so a bill that fits one page stays on one page
      host.style.cssText = 'position:fixed;left:-10000px;top:0;width:210mm;background:#fff';
      host.setAttribute('data-theme', 'light');
      host.appendChild(copy); document.body.appendChild(host);
      pdf.disabled = true;
      var fonts = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
      fonts.then(function () {
        var mm = copy.offsetHeight / copy.offsetWidth * 210, one = mm <= 296;
        return html2pdf().set({
          margin: one ? 0 : [8, 0, 10, 0], filename: pdf.dataset.name + '.pdf', image: { type: 'jpeg', quality: 0.98 },
          html2canvas: { scale: 2.6, useCORS: true, logging: false, backgroundColor: '#ffffff', scrollX: 0, scrollY: 0 },
          jsPDF: { unit: 'mm', format: 'a4', orientation: 'portrait', compress: true }, pagebreak: { mode: ['css', 'legacy'], avoid: ['tr', '.sum', '.came', '.foot'] }
        }).from(copy).save();
      }).catch(function () { toast('The PDF could not be made. Use Print, then "Save as PDF".'); }).then(function () { pdf.disabled = false; host.remove(); });
    });
  }
})();
