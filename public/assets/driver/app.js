/* Cab driver app.
 *
 * The phone keeps the last list of days it got, so it can work out what to ask with no
 * internet. Answers go into a queue on the phone first and are sent from there; one is only
 * dropped from the queue once the server has said what it did with it. The server makes the
 * final decision about every answer.
 *
 * Written for old Android browsers: no modules, no optional chaining.
 */
(function () {
  'use strict';
  var body = document.body, root = document.getElementById('app'), sayBox = document.getElementById('say');
  var TOKEN = body.getAttribute('data-token'), BASE = '/driver/' + TOKEN, KEY = 'cab-' + TOKEN.slice(0, 10);

  // ── Words ──────────────────────────────────────────────────────────────
  var T = {
    en: { name: 'English', hi: 'Hello', qp: 'Did you pick up the staff?', qd: 'Did you drop the staff home?', y: 'Yes', no: 'No', done: 'Saved', why: 'Why not?', ill: 'I was ill', car: 'Car broke down', office: 'Office said no', other: 'Other reason',
      fill: function (d) { return 'First fill ' + d; }, sent: 'Sent to the office', chk: 'The office will check it.', hol: 'Holiday', off: 'Day off', nofill: 'Nothing to fill.', drove: 'The cab ran today', picked: 'Picked up', dropped: 'Dropped home', notgo: 'Cab did not go',
      good: 'All done', fixed: 'The office has filled this day.', np: 'Next pick-up', nd: 'Next drop', pnow: 'I have already picked up', dnow: 'I have already dropped them', chg: 'Wrong? Change it', mon: 'My month', tod: 'Today', days: 'Days', pay: 'Money',
      full: 'Full day', half: 'Half day', wait: 'Office is checking', miss: 'Not filled', offk: 'Holiday', net: 'No internet. Saved in this phone.', neton: 'Turn on the internet', again: 'Try again', inst: 'Put on my phone', inst2: 'Then open it from this picture.', later: 'Later',
      ios1: 'Press this below', ios2: 'Then press this', and1: 'Press this at the top', and2: 'Then press "Add to Home screen"', rem: 'Remind you if you forget?', gone: 'This link no longer works. Ask the office for a new one.', lang: 'Change language', hear: 'Listen', back: 'Back' },
    hi: { name: 'हिन्दी', hi: 'नमस्ते', qp: 'स्टाफ को पिक किया?', qd: 'स्टाफ को घर छोड़ा?', y: 'हाँ', no: 'नहीं', done: 'हो गया', why: 'क्यों नहीं?', ill: 'मैं बीमार था', car: 'गाड़ी खराब थी', office: 'ऑफिस ने मना किया', other: 'कोई और वजह',
      fill: function (d) { return 'पहले ' + d + ' भरें'; }, sent: 'ऑफिस को भेज दिया', chk: 'ऑफिस इसे चेक करेगा।', hol: 'छुट्टी है', off: 'छुट्टी है', nofill: 'कुछ नहीं भरना है।', drove: 'आज गाड़ी चली', picked: 'पिक किया', dropped: 'घर छोड़ा', notgo: 'गाड़ी नहीं गई',
      good: 'सब हो गया', fixed: 'यह दिन ऑफिस ने भर दिया है।', np: 'अगली पिक', nd: 'अगला ड्रॉप', pnow: 'पिक कर लिया है', dnow: 'घर छोड़ दिया है', chg: 'गलत है? बदलें', mon: 'मेरा महीना', tod: 'आज', days: 'दिन', pay: 'पैसे',
      full: 'पूरा दिन', half: 'आधा दिन', wait: 'ऑफिस चेक कर रहा है', miss: 'भरा नहीं', offk: 'छुट्टी', net: 'इंटरनेट नहीं है। फोन में सेव है।', neton: 'इंटरनेट चालू करें', again: 'फिर कोशिश करें', inst: 'फोन में लगाएं', inst2: 'फिर इस फोटो को दबाकर खोलें।', later: 'बाद में',
      ios1: 'नीचे इसे दबाएं', ios2: 'फिर इसे दबाएं', and1: 'ऊपर इसे दबाएं', and2: 'फिर "Add to Home screen" दबाएं', rem: 'भूल जाएं तो याद दिलाएं?', gone: 'यह लिंक अब नहीं चलता। ऑफिस से नया लिंक लें।', lang: 'भाषा बदलें', hear: 'सुनें', back: 'वापस' },
    pa: { name: 'ਪੰਜਾਬੀ', hi: 'ਸਤ ਸ੍ਰੀ ਅਕਾਲ', qp: 'ਸਟਾਫ਼ ਨੂੰ ਪਿਕ ਕੀਤਾ?', qd: 'ਸਟਾਫ਼ ਨੂੰ ਘਰ ਛੱਡਿਆ?', y: 'ਹਾਂ', no: 'ਨਹੀਂ', done: 'ਹੋ ਗਿਆ', why: 'ਕਿਉਂ ਨਹੀਂ?', ill: 'ਮੈਂ ਬਿਮਾਰ ਸੀ', car: 'ਗੱਡੀ ਖ਼ਰਾਬ ਸੀ', office: 'ਦਫ਼ਤਰ ਨੇ ਮਨ੍ਹਾ ਕੀਤਾ', other: 'ਕੋਈ ਹੋਰ ਕਾਰਨ',
      fill: function (d) { return 'ਪਹਿਲਾਂ ' + d + ' ਭਰੋ'; }, sent: 'ਦਫ਼ਤਰ ਨੂੰ ਭੇਜ ਦਿੱਤਾ', chk: 'ਦਫ਼ਤਰ ਇਸ ਨੂੰ ਚੈੱਕ ਕਰੇਗਾ।', hol: 'ਛੁੱਟੀ ਹੈ', off: 'ਛੁੱਟੀ ਹੈ', nofill: 'ਕੁਝ ਨਹੀਂ ਭਰਨਾ।', drove: 'ਅੱਜ ਗੱਡੀ ਚੱਲੀ', picked: 'ਪਿਕ ਕੀਤਾ', dropped: 'ਘਰ ਛੱਡਿਆ', notgo: 'ਗੱਡੀ ਨਹੀਂ ਗਈ',
      good: 'ਸਭ ਹੋ ਗਿਆ', fixed: 'ਇਹ ਦਿਨ ਦਫ਼ਤਰ ਨੇ ਭਰ ਦਿੱਤਾ ਹੈ।', np: 'ਅਗਲੀ ਪਿਕ', nd: 'ਅਗਲਾ ਡਰਾਪ', pnow: 'ਪਿਕ ਕਰ ਲਿਆ ਹੈ', dnow: 'ਘਰ ਛੱਡ ਦਿੱਤਾ ਹੈ', chg: 'ਗ਼ਲਤ ਹੈ? ਬਦਲੋ', mon: 'ਮੇਰਾ ਮਹੀਨਾ', tod: 'ਅੱਜ', days: 'ਦਿਨ', pay: 'ਪੈਸੇ',
      full: 'ਪੂਰਾ ਦਿਨ', half: 'ਅੱਧਾ ਦਿਨ', wait: 'ਦਫ਼ਤਰ ਚੈੱਕ ਕਰ ਰਿਹਾ ਹੈ', miss: 'ਭਰਿਆ ਨਹੀਂ', offk: 'ਛੁੱਟੀ', net: 'ਇੰਟਰਨੈੱਟ ਨਹੀਂ ਹੈ। ਫ਼ੋਨ ਵਿੱਚ ਸੇਵ ਹੈ।', neton: 'ਇੰਟਰਨੈੱਟ ਚਾਲੂ ਕਰੋ', again: 'ਫਿਰ ਕੋਸ਼ਿਸ਼ ਕਰੋ', inst: 'ਫ਼ੋਨ ਵਿੱਚ ਲਗਾਓ', inst2: 'ਫਿਰ ਇਸ ਫ਼ੋਟੋ ਨੂੰ ਦਬਾ ਕੇ ਖੋਲ੍ਹੋ।', later: 'ਬਾਅਦ ਵਿੱਚ',
      ios1: 'ਹੇਠਾਂ ਇਸ ਨੂੰ ਦਬਾਓ', ios2: 'ਫਿਰ ਇਸ ਨੂੰ ਦਬਾਓ', and1: 'ਉੱਪਰ ਇਸ ਨੂੰ ਦਬਾਓ', and2: 'ਫਿਰ "Add to Home screen" ਦਬਾਓ', rem: 'ਭੁੱਲ ਜਾਓ ਤਾਂ ਯਾਦ ਕਰਾਈਏ?', gone: 'ਇਹ ਲਿੰਕ ਹੁਣ ਨਹੀਂ ਚੱਲਦਾ। ਦਫ਼ਤਰ ਤੋਂ ਨਵਾਂ ਲਿੰਕ ਲਓ।', lang: 'ਭਾਸ਼ਾ ਬਦਲੋ', hear: 'ਸੁਣੋ', back: 'ਵਾਪਸ' }
  };
  var WD = { en: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'], hi: ['रविवार', 'सोमवार', 'मंगलवार', 'बुधवार', 'गुरुवार', 'शुक्रवार', 'शनिवार'], pa: ['ਐਤਵਾਰ', 'ਸੋਮਵਾਰ', 'ਮੰਗਲਵਾਰ', 'ਬੁੱਧਵਾਰ', 'ਵੀਰਵਾਰ', 'ਸ਼ੁੱਕਰਵਾਰ', 'ਸ਼ਨੀਵਾਰ'] };
  var W1 = { en: ['S', 'M', 'T', 'W', 'T', 'F', 'S'], hi: ['र', 'सो', 'मं', 'बु', 'गु', 'शु', 'श'], pa: ['ਐ', 'ਸੋ', 'ਮੰ', 'ਬੁੱ', 'ਵੀ', 'ਸ਼ੁੱ', 'ਸ਼'] };
  var MO = { en: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    hi: ['जनवरी', 'फरवरी', 'मार्च', 'अप्रैल', 'मई', 'जून', 'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'], pa: ['ਜਨਵਰੀ', 'ਫ਼ਰਵਰੀ', 'ਮਾਰਚ', 'ਅਪ੍ਰੈਲ', 'ਮਈ', 'ਜੂਨ', 'ਜੁਲਾਈ', 'ਅਗਸਤ', 'ਸਤੰਬਰ', 'ਅਕਤੂਬਰ', 'ਨਵੰਬਰ', 'ਦਸੰਬਰ'] };
  var PART = { hi: ['रात', 'सुबह', 'दोपहर', 'शाम'], pa: ['ਰਾਤ', 'ਸਵੇਰੇ', 'ਦੁਪਹਿਰ', 'ਸ਼ਾਮ'] };
  var VOICE = { en: 'en', hi: 'hi', pa: 'pa' };

  // ── Pictures ───────────────────────────────────────────────────────────
  function ic(p, s, w) { return '<svg width="' + s + '" height="' + s + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="' + (w || 2.4) + '" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + p + '</svg>'; }
  var I = {
    tick: '<path d="M5 12.5l4.5 4.5L19 7.5"/>', x: '<path d="M7 7l10 10M17 7L7 17"/>', say: '<path d="M4 10v4h3l5 4V6L7 10zM16 9a4 4 0 010 6M18.5 6.5a8 8 0 010 11"/>', cal: '<rect x="4" y="5.5" width="16" height="14.5" rx="2.5"/><path d="M4 10h16M8.5 3.5v4M15.5 3.5v4"/>',
    car: '<path d="M3.5 16.5v-4l2.2-5h12.6l2.2 5v4zM3.5 12.5h17"/><circle cx="7.5" cy="16.8" r="1.8"/><circle cx="16.5" cy="16.8" r="1.8"/>', clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>', ill: '<path d="M14 14.2V5a2 2 0 10-4 0v9.2a4 4 0 104 0z"/><path d="M12 9v7"/>',
    tool: '<path d="M14.500 6.500a4 4 0 00-5.300 5L4 16.700 7.300 20l5.200-5.200a4 4 0 005-5.300L15 12l-3-3z"/>', office: '<path d="M6 20V5.500A1.500 1.500 0 017.500 4h9A1.500 1.500 0 0118 5.500V20M4 20h16M9.500 8h1M13.500 8h1M9.500 12h1M13.500 12h1M11 20v-4h2v4"/>', dots: '<path d="M6 12h.01M12 12h.01M18 12h.01"/>',
    flag: '<path d="M6 21V4M6 5h11l-2.500 3.500L17 12H6"/>', net: '<path d="M4 4l16 16M8.500 15.500a5 5 0 017 0M5.500 12.300a9.500 9.500 0 014-2.300M14 9.900a9.500 9.500 0 014.500 2.400M12 19h.01"/>', down: '<path d="M12 4v11M7.500 11l4.500 4.500L16.500 11M5 20h14"/>', left: '<path d="M15 5l-7 7 7 7"/>', right: '<path d="M9 5l7 7-7 7"/>',
    share: '<path d="M12 15V3.500M8 7l4-4 4 4M7 11H5.500v9.500h13V11H17"/>', plus: '<rect x="4" y="4" width="16" height="16" rx="3.500"/><path d="M12 8.500v7M8.500 12h7"/>', menu: '<path d="M12 5.500h.01M12 12h.01M12 18.500h.01"/>', bell: '<path d="M6 16.500V11a6 6 0 0112 0v5.500l1.500 2h-15zM10 21h4"/>', wait: '<path d="M12 3.500a8.500 8.500 0 108.500 8.500"/>'
  };
  function house(x, y, s, c, w) { return '<g transform="translate(' + x + ' ' + y + ') scale(' + s + ')"><path d="M0 34L34 4l34 30v42H0z" fill="' + c + '"/><path d="M-7 36L34 0l41 36" fill="none" stroke="#8d3b22" stroke-width="7" stroke-linejoin="round" stroke-linecap="round"/><rect x="11" y="44" width="16" height="16" rx="2" fill="' + w + '"/><rect x="40" y="44" width="17" height="32" rx="2" fill="#5d2b1b"/></g>'; }
  function tower(x, y, s, c, w) {
    var o = '', r, k;
    for (r = 0; r < 4; r++) for (k = 0; k < 3; k++) o += '<rect x="' + (9 + k * 18) + '" y="' + (10 + r * 21) + '" width="12" height="13" rx="1.5" fill="' + w + '"/>';
    return '<g transform="translate(' + x + ' ' + y + ') scale(' + s + ')"><rect width="66" height="112" rx="4" fill="' + c + '"/>' + o + '<rect x="25" y="93" width="16" height="19" fill="#203640"/></g>';
  }
  var CAB = '<g transform="translate(112 78)"><path d="M2 30c0-9 3-11 12-12L27 4C29 2 31 1 34 1h28c3 0 5 1 7 3l12 14c10 1 14 4 14 12v6H2z" fill="#f4f7f8"/><path d="M33 6h13v12H23zM51 6h11l10 12H51z" fill="#2b4a57"/><path d="M2 28h93v8H2z" fill="#dfe7ea"/><circle cx="22" cy="37" r="9" fill="#15222a"/><circle cx="22" cy="37" r="3.8" fill="#b9c6cb"/><circle cx="75" cy="37" r="9" fill="#15222a"/><circle cx="75" cy="37" r="3.8" fill="#b9c6cb"/><rect x="91" y="23" width="5" height="5" rx="2" fill="#ffd76a"/></g>';
  /* Evening: home to office. Morning: office to home. When the pick-up is in the morning the sky follows the clock, not the question. */
  function scene(leg, dark) {
    var sky = dark ? '<rect width="320" height="190" fill="#1d3350"/><rect y="84" width="320" height="106" fill="#2f4a66"/><circle cx="206" cy="34" r="17" fill="#f8e6ab"/><circle cx="198" cy="29" r="15" fill="#1d3350"/><g fill="#dfe9f2"><circle cx="40" cy="24" r="1.600"/><circle cx="92" cy="42" r="1.600"/><circle cx="138" cy="18" r="1.600"/><circle cx="168" cy="52" r="1.600"/><circle cx="234" cy="16" r="1.600"/></g>'
      : '<rect width="320" height="190" fill="#bfe3ee"/><circle cx="160" cy="62" r="25" fill="#ffc94d"/><path d="M0 92c50-22 90-14 150-4s120 6 170-12v60H0z" fill="#a8cf9b"/>';
    var h = dark ? ['#e7c79b', '#ffd76a'] : ['#f3dcb8', '#8fc3d6'], t = dark ? ['#54708a', '#ffe19a'] : ['#7f9bab', '#e8f3f7'];
    return '<svg viewBox="0 0 320 190" preserveAspectRatio="xMidYMax meet" aria-hidden="true">' + sky + (leg === 'pick' ? house(22, 46, 0.9, h[0], h[1]) + tower(248, 26, 0.88, t[0], t[1]) : tower(20, 26, 0.88, t[0], t[1]) + house(236, 46, 0.9, h[0], h[1]))
      + '<rect y="114" width="320" height="76" fill="' + (dark ? '#22333d' : '#4a5d66') + '"/><path d="M0 136h320" stroke="' + (dark ? '#e9d9a0' : '#fff3c4') + '" stroke-width="3" stroke-dasharray="16 14"/>' + CAB + '</svg>';
  }

  // ── What the phone remembers ───────────────────────────────────────────
  var mem = {}, S;
  function read() { try { return JSON.parse(localStorage.getItem(KEY)) || {}; } catch (e) { return mem; } }
  function keep() { mem = S; try { localStorage.setItem(KEY, JSON.stringify(S)); } catch (e) { /* private mode: this visit only */ } }
  S = read();
  S.q = S.q || []; S.drove = S.drove || {};
  if (!S.lang || !T[S.lang]) S.lang = T[body.getAttribute('data-lang')] ? body.getAttribute('data-lang') : 'pa';
  function tick() { return window.performance && performance.now ? performance.now() : Date.now(); }
  var ui = { tab: '', why: null, lang: !S.chosen, flash: null, month: '', gone: false }, offline = false, busyUntil = 0, voices = [];

  function now() { return Date.now() + (S.skew || 0); }
  function t() { return T[S.lang]; }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function parts(d) { var a = d.split('-'); return new Date(+a[0], +a[1] - 1, +a[2], 12); }
  function dayName(d) { return WD[S.lang][parts(d).getDay()]; }
  function dateText(d) { var p = parts(d); return p.getDate() + ' ' + MO[S.lang][p.getMonth()]; }
  /* Office time (India), whatever the phone's own time zone is set to. */
  function ist(ms) { return new Date(ms + 19800000); }
  function clock(ms) {
    var d = ist(ms), h = d.getUTCHours(), m = ('0' + d.getUTCMinutes()).slice(-2), h12 = h % 12 || 12;
    if (S.lang === 'en') return h12 + ':' + m + (h < 12 ? ' am' : ' pm');
    return PART[S.lang][h < 4 || h >= 20 ? 0 : h < 12 ? 1 : h < 16 ? 2 : 3] + ' ' + h12 + ':' + m;
  }
  function isDark(ms) { var h = ist(ms).getUTCHours(); return h < 6 || h >= 17; }
  function inr(n) { n = String(Math.round(n)); var tail = n.slice(-3), head = n.slice(0, -3); return '₹' + (head ? head.replace(/\B(?=(\d{2})+$)/g, ',') + ',' : '') + tail; }

  // ── The days, with answers still waiting to be sent laid on top ────────
  function days() {
    var list = (S.data && S.data.days || []).map(function (x) { var c = {}, k; for (k in x) c[k] = x[k]; return c; }), by = {};
    list.forEach(function (x) { by[x.d] = x; });
    S.q.forEach(function (a) {
      var x = by[a.day];
      if (!x || x.fix) return;
      var v = a.v || null;
      if (a.leg === 'pick') { x.p = v; x.pt = v ? a.at + (S.skew || 0) : null; } else { x.o = v; x.ot = v ? a.at + (S.skew || 0) : null; }
      x.unsent = true;
    });
    return list;
  }
  function ran(x) { return x.p === 'yes' || x.o === 'yes'; }
  function runs(x) { return x.st === 'run' || ran(x) || (S.drove[x.d] && x.p === null && now() < x.cl); }
  function today() { return ist(now()).toISOString().slice(0, 10); }

  /* The one thing to show now. */
  function task() {
    var n = now(), all = days().filter(function (x) { return x.ask && x.po !== null; }), i, x, on = [];
    for (i = 0; i < all.length; i++) {
      x = all[i];
      if (!x.fix && n >= x.cl && (x.st === 'run' || ran(x)) && (x.p === null || x.o === null)) return { k: 'ask', x: x, leg: x.p === null ? 'pick' : 'drop', late: true };
    }
    var next = null;
    for (i = 0; i < all.length; i++) {
      x = all[i];
      if ((x.po <= n || x.p !== null) && n < x.cl) on.push(x);
      if (!next && x.po > n && x.st === 'run' && !x.fix && x.p === null) next = x;
    }
    for (i = 0; i < on.length; i++) {
      x = on[i];
      if (x.fix || !runs(x)) continue;
      if (x.p === null) return { k: 'ask', x: x, leg: 'pick' };
      if (x.o === null && n >= x['do']) return { k: 'ask', x: x, leg: 'drop' };
    }
    x = on[on.length - 1];
    if (!x) return { k: 'idle', next: next };
    if (x.fix) return { k: 'fixed', x: x, next: next };
    if (!runs(x)) return { k: 'off', x: x, next: next };
    return x.o === null ? { k: 'wait', x: x } : { k: 'done', x: x, next: next };
  }

  // ── Talking to the server ──────────────────────────────────────────────
  var sending = false, again = false;
  function take(j) {
    if (!j || !j.days) return false;
    S.data = { days: j.days, months: j.months, today: j.today, name: j.name };
    S.skew = j.now - Date.now();
    offline = false; ui.gone = false;
    keep();
    return true;
  }
  function ask(url, opt) {
    var ctl = window.AbortController ? new AbortController() : null, timer = setTimeout(function () { if (ctl) ctl.abort(); }, 15000);
    opt = opt || {}; opt.credentials = 'omit'; opt.cache = 'no-store';
    if (ctl) opt.signal = ctl.signal;
    return fetch(BASE + url, opt).then(function (r) {
      return r.text().then(function (text) {
        clearTimeout(timer);
        var j = null; try { j = JSON.parse(text); } catch (e) { /* a firewall or error page, not our answer */ }
        if (j && j.gone) { ui.gone = true; draw(); }
        return { status: r.status, json: j };
      });
    }, function (e) { clearTimeout(timer); throw e; });
  }
  function age(a) { return Math.max(0, Math.round((Date.now() - a.at) / 1000)); }
  function settle(batch, done) {
    S.q = S.q.filter(function (a) { var i = batch.indexOf(a); return i < 0 || done[i] === undefined || done[i] === 'again'; });
  }
  /* One answer as a plain address, for networks where the host turns a POST away. */
  function oneByOne(batch) {
    var step = function (i) {
      if (i >= batch.length) return Promise.resolve(true);
      var a = batch[i];
      return ask('/save?day=' + a.day + '&leg=' + a.leg + '&v=' + a.v + '&why=' + (a.why || '') + '&age=' + age(a) + '&lang=' + S.lang).then(function (r) {
        if (!r.json || !r.json.ok) return false;
        settle([a], r.json.done || []); take(r.json);
        return step(i + 1);
      });
    };
    return step(0);
  }
  function sync() {
    if (sending) { again = true; return Promise.resolve(); }   // something new: go once more as soon as this one ends
    sending = true; again = false;
    var batch = S.q.slice(0, 60), langNew = S.data && S.sentLang !== S.lang, work;
    if (batch.length || langNew) {
      work = ask('/save', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lang: S.lang, items: batch.map(function (a) { return { day: a.day, leg: a.leg, v: a.v, why: a.why || '', age: age(a) }; }) }) }).then(function (r) {
        if (r.json && r.json.ok) { settle(batch, r.json.done || []); S.sentLang = S.lang; return take(r.json); }
        if (r.json) return false;
        return batch.length ? oneByOne(batch) : ask('/data').then(function (d) { return take(d.json); });
      });
    } else {
      work = ask('/data').then(function (r) { return take(r.json); });
    }
    return work.then(function (ok) { offline = !ok; }, function () { offline = true; }).then(function () { sending = false; keep(); draw(); if (again) return sync(); });
  }

  // ── Voice. Only offered when the phone can speak the chosen language. ──
  function voice() { for (var i = 0; i < voices.length; i++) if (voices[i].lang.toLowerCase().indexOf(VOICE[S.lang]) === 0) return voices[i]; return null; }
  function speak(text) {
    try {
      var v = voice(); if (!v) return;
      speechSynthesis.cancel();
      var u = new SpeechSynthesisUtterance(text); u.voice = v; u.lang = v.lang; u.rate = 0.9; speechSynthesis.speak(u);
    } catch (e) { /* silent phone */ }
  }
  try { voices = speechSynthesis.getVoices() || []; speechSynthesis.onvoiceschanged = function () { voices = speechSynthesis.getVoices() || []; draw(); }; } catch (e) { /* no speech on this phone */ }

  // ── Installing, and reminders ──────────────────────────────────────────
  var prompt = null, ua = navigator.userAgent, ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  function installed() { return navigator.standalone === true || (window.matchMedia && matchMedia('(display-mode: standalone)').matches); }
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); prompt = e; draw(); });
  window.addEventListener('appinstalled', function () { prompt = null; S.inst = 'done'; keep(); draw(); });
  function canRemind() { return body.getAttribute('data-push') !== '' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && (!ios || installed()); }
  function wantRemind() { return canRemind() && Notification.permission === 'default' && !S.remAsked; }
  function bytes(s) { s = atob((s + '==='.slice((s.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/')); var a = new Uint8Array(s.length), i; for (i = 0; i < s.length; i++) a[i] = s.charCodeAt(i); return a; }
  function subscribe() {
    if (!canRemind() || Notification.permission !== 'granted') return;
    navigator.serviceWorker.ready.then(function (reg) {
      return reg.pushManager.getSubscription().then(function (s) { return s || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(body.getAttribute('data-push')) }); });
    }).then(function (s) {
      if (!s || S.push === s.endpoint) return;
      return ask('/save', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ push: { endpoint: s.endpoint } }) }).then(function (r) { if (r.json && r.json.push) { S.push = s.endpoint; keep(); } });
    })['catch'](function () { /* no reminders on this phone */ });
  }
  /* The reminder is shown by the service worker, which can't read localStorage: leave it the words. */
  function leaveWords() {
    if (!window.caches) return;
    caches.open('cab-words').then(function (c) { return c.put('/driver-words', new Response(JSON.stringify({ url: BASE, title: S.lang === 'en' ? 'Cab' : (S.lang === 'hi' ? 'कैब' : 'ਕੈਬ'), body: { en: 'Please fill in your cab pick-up or drop.', hi: 'पिक या ड्रॉप भरना बाकी है।', pa: 'ਪਿਕ ਜਾਂ ਡਰਾਪ ਭਰਨਾ ਬਾਕੀ ਹੈ।' }[S.lang] }))); })['catch'](function () { /* fine */ });
  }

  // ── Screens ────────────────────────────────────────────────────────────
  function B(act, arg, cls, html, label) { return '<button type="button" class="' + cls + '" data-a="' + act + '" data-b="' + esc(arg === undefined ? '' : arg) + '"' + (label ? ' aria-label="' + esc(label) + '"' : '') + '>' + html + '</button>'; }
  function head(title, sub, speech) {
    return '<div class="hd"><div><b>' + esc(title) + '</b><small>' + esc(sub) + '</small></div><div class="bt">' + (voice() ? B('say', speech, '', ic(I.say, 28), t().hear) : '') + B('langs', '', 'lg', 'ਅ<i>|</i>अ<i>|</i>A', t().lang) + '</div></div>'
      + (offline ? '<div class="net">' + ic(I.net, 27) + '<span>' + t().net + '</span></div>' : '');
  }
  function tabs() {
    return '<div class="tabs">' + B('tab', '', '" aria-pressed="' + !ui.tab, ic(I.car, 29) + t().tod) + B('tab', 'm', '" aria-pressed="' + !!ui.tab, ic(I.cal, 29) + t().mon) + '</div>';
  }
  function msg(kind, icon, title, lines) { return '<div class="msg"><div class="o pop ' + kind + '">' + ic(icon, 82, kind === 'h' || kind === 'w' ? 2 : 3) + '</div><h3>' + title + '</h3>' + (lines || []).filter(Boolean).map(function (l) { return '<p>' + l + '</p>'; }).join('') + '</div>'; }
  function nextLine(x) { return x ? t().np + '<br><b>' + esc(dayName(x.d)) + ', ' + clock(x.pa) + '</b>' : ''; }
  /* Only offered close to the time, so a hurried tap can't fill in a run that hasn't happened. */
  function early(x) { return x && x.pa - now() < 4 * 3600000 ? B('early', x.d + '|pick', 'link', t().pnow) : ''; }

  function screen() {
    var w = t(), k, x;
    if (ui.gone) return '<div class="bd">' + msg('h', I.x, w.gone) + '</div>';
    if (ui.lang) {
      return '<div class="bd" style="justify-content:center"><div class="msg" style="flex:none;padding-bottom:26px"><div class="o t">' + ic(I.car, 82, 1.7) + '</div></div><div class="lang">'
        + ['pa', 'hi', 'en'].map(function (l) { var on = S.chosen && l === S.lang; return B('lang', l, 'wide' + (on ? ' on' : ''), T[l].name + (on ? ic(I.tick, 32, 3.2) : '')); }).join('') + '</div></div>';
    }
    if (!S.inst && !installed()) {
      var how = prompt ? '' : '<div class="how">' + (ios ? '<div>' + ic(I.share, 44, 1.9) + '<span>' + w.ios1 + '</span></div><div>' + ic(I.plus, 44, 1.9) + '<span>' + w.ios2 + '</span></div>' : '<div>' + ic(I.menu, 44, 3.4) + '<span>' + w.and1 + '</span></div><div>' + ic(I.plus, 44, 1.9) + '<span>' + w.and2 + '</span></div>') + '</div>';
      return '<div class="bd"><div class="msg"><div class="o t">' + ic(I.car, 82, 1.7) + '</div><h3>' + w.hi + ', ' + esc(body.getAttribute('data-name')) + '</h3>' + (how ? '<p><b>' + w.inst + '</b></p>' + how : '') + '<p>' + w.inst2 + '</p></div>'
        + (prompt ? B('install', '', 'wide main', ic(I.down, 32) + w.inst) : '') + B('skip', '', 'link', w.later) + '</div>';
    }
    if (!S.data) return '<div class="bd">' + (offline ? msg('h', I.net, w.neton) + B('retry', '', 'wide main', w.again) : '<div class="msg"><div class="spin" style="color:var(--teal)">' + ic(I.wait, 70, 2.6) + '</div></div>') + '</div>';
    if (ui.remind) return '<div class="bd">' + msg('w', I.bell, w.rem) + '<div class="yn">' + B('rem', '0', 'n', ic(I.x, 48, 3.2) + w.no) + B('rem', '1', 'y', ic(I.tick, 48, 3.2) + w.y) + '</div></div>';
    if (ui.tab) return month() + tabs();
    if (ui.flash) return '<div class="bd">' + (ui.flash === 'sent' ? msg('w', I.clock, w.sent, [w.chk]) : msg('', I.tick, w.done)) + '</div>' + tabs();

    k = task(); x = k.x;
    if (ui.why && k.k === 'ask' && k.x.d === ui.why.d && k.leg === ui.why.leg) {
      return head(w.why, dayName(x.d) + ', ' + dateText(x.d), w.why) + '<div class="bd"><div class="why">' + [['ill', I.ill], ['car', I.tool], ['office', I.office], ['other', I.dots]].map(function (y) { return B('no', y[0], '', ic(y[1], 58, 1.8) + '<span>' + w[y[0]] + '</span>'); }).join('') + '</div>' + B('back', '', 'wide', ic(I.left, 32), w.back) + '</div>' + tabs();
    }
    if (k.k === 'ask') {
      var q = k.leg === 'pick' ? w.qp : w.qd, dark = isDark(k.leg === 'pick' ? x.pa : x.da);
      return head(dayName(x.d), dateText(x.d), (k.late ? w.fill(dayName(x.d)) + '. ' : '') + q) + '<div class="bd">' + (k.late ? '<div class="first">' + ic(I.clock, 32) + '<span>' + w.fill(dayName(x.d)) + '</span></div>' : '')
        + '<div class="pic ' + (dark ? 'pick' : 'drop') + '">' + scene(k.leg, dark) + '</div><h3 class="q">' + q + '</h3><div class="yn">' + B('why', '', 'n', ic(I.x, 50, 3.2) + w.no) + B('yes', '', 'y', ic(I.tick, 50, 3.2) + w.y) + '</div></div>' + tabs();
    }
    if (k.k === 'off') return head(dayName(x.d), dateText(x.d), w[x.st === 'holiday' ? 'hol' : 'off'] + '. ' + w.nofill) + '<div class="bd">' + msg('h', I.flag, w[x.st === 'holiday' ? 'hol' : 'off'], [x.n ? '<b>' + esc(x.n) + '</b>' : '', w.nofill, nextLine(k.next)]) + B('drove', x.d, 'wide', ic(I.car, 30) + w.drove) + '</div>' + tabs();
    if (k.k === 'wait') return head(dayName(x.d), dateText(x.d), (x.p === 'yes' ? w.picked : w.notgo) + '. ' + w.nd + ' ' + clock(x.da)) + '<div class="bd">' + msg(x.p === 'yes' ? '' : 'h', x.p === 'yes' ? I.tick : I.x, x.p === 'yes' ? w.picked : w.notgo, [w.nd + '<br><b>' + clock(x.da) + '</b>']) + (x.p === 'yes' && now() > x.pa + 3 * 3600000 ? B('early', x.d + '|drop', 'wide', w.dnow) : '') + B('undo', x.d + '|pick', 'link', w.chg) + '</div>' + tabs();
    if (k.k === 'done') return head(dayName(x.d), dateText(x.d), w.good) + '<div class="bd">' + msg(ran(x) ? '' : 'h', ran(x) ? I.tick : I.x, ran(x) ? w.good : w.notgo, [nextLine(k.next)]) + early(k.next) + B('undo', x.d + '|drop', 'link', w.chg) + '</div>' + tabs();
    if (k.k === 'fixed') return head(dayName(x.d), dateText(x.d), w.fixed) + '<div class="bd">' + msg('', I.tick, w.fixed, [nextLine(k.next)]) + '</div>' + tabs();
    var td = today();
    return head(dayName(td), dateText(td), w.good) + '<div class="bd">' + msg('', I.tick, w.good, [nextLine(k.next)]) + early(k.next) + '</div>' + tabs();
  }

  function month() {
    var w = t(), names = Object.keys(S.data.months).sort(), this_ = today().slice(0, 7), m = names.indexOf(ui.month) >= 0 ? ui.month : this_, i, s = S.data.months[m] || { days: 0, money: 0, wait: 0 };
    names = names.filter(function (n) { return n <= this_; });
    var at = names.indexOf(m), first = parts(m + '-01'), cells = W1[S.lang].map(function (n) { return '<span>' + n + '</span>'; }).join('');
    for (i = 0; i < first.getDay(); i++) cells += '<i></i>';
    var by = {}; days().forEach(function (x) { by[x.d] = x; });
    var len = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    for (i = 1; i <= len; i++) {
      var x = by[m + '-' + ('0' + i).slice(-2)], st = x ? (x.unsent && x.p !== null && x.o !== null ? 'check' : x.s) : '', icon = { full: I.tick, none: I.x, check: I.clock }[st];
      cells += '<div class="' + st + '">' + i + (icon ? ic(icon, 19, 3) : '') + '</div>';
    }
    var key = [['var(--go)', w.full], ['linear-gradient(180deg,#15803d 50%,#bfe3ca 50%)', w.half], ['var(--wait)', w.wait], ['var(--no-l)', w.notgo], ['#fff;box-shadow:inset 0 0 0 3px #b3261e', w.miss], ['#dfe4e5', w.offk]];
    return head(w.mon, body.getAttribute('data-name'), w.mon + '. ' + s.days + ' ' + w.days) + '<div class="bd"><div class="mon"><button type="button" data-a="month" data-b="' + (names[at - 1] || '') + '"' + (at > 0 ? '' : ' disabled') + ' aria-label="' + w.back + '">' + ic(I.left, 28) + '</button><b>' + MO[S.lang][first.getMonth()] + '</b><button type="button" data-a="month" data-b="' + (names[at + 1] || '') + '"' + (at < names.length - 1 ? '' : ' disabled') + ' aria-label="' + w.tod + '">' + ic(I.right, 28) + '</button></div>'
      + '<div class="sum"><div><b>' + s.days + '</b>' + w.days + '</div><div><b>' + inr(s.money) + '</b>' + w.pay + '</div></div><div class="cal">' + cells + '</div><div class="key">' + key.map(function (k) { return '<span><i style="background:' + k[0] + '"></i>' + k[1] + '</span>'; }).join('') + '</div>'
      + (!installed() && S.inst === 'later' ? B('reinst', '', 'wide', ic(I.down, 28) + w.inst) : '') + (canRemind() && Notification.permission === 'default' && S.remAsked ? B('rem', '1', 'wide', ic(I.bell, 28) + w.rem) : '') + '</div>';
  }

  var last = '';
  function draw() {
    document.documentElement.lang = S.lang;
    var html = screen();
    if (html === last) return;   // nothing new: don't make the screen flicker
    last = html; root.innerHTML = html;
  }

  // ── Taps ───────────────────────────────────────────────────────────────
  function put(day, leg, v, why) {
    var a = { day: day, leg: leg, v: v, why: why || '', at: Date.now() };
    // The newest answer replaces an unsent one, except that "take it back" is kept: the server has to
    // see it first, or a correction made just before the day closed would be refused as too late.
    S.q = S.q.filter(function (o) { return !(o.day === day && o.leg === leg && (v === '' || o.v !== '')); });
    S.q.push(a); keep();
  }
  function answer(v, why) {
    var k = task();
    if (k.k !== 'ask') return;
    put(k.x.d, k.leg, v, why);
    after(k.x.d, k.late);
  }
  function after(d, late) {
    var x = days().filter(function (y) { return y.d === d; })[0], whole = x && x.p !== null && x.o !== null;
    ui.why = null;
    if (!late || whole) {
      ui.flash = late ? 'sent' : 'done';
      sayBox.textContent = late ? t().sent : t().done; speak(sayBox.textContent);
      setTimeout(function () { ui.flash = null; if (wantRemind()) ui.remind = true; draw(); }, 1700);
    }
    if (navigator.vibrate) try { navigator.vibrate(40); } catch (e) { /* not allowed yet */ }
    draw(); sync();
  }
  root.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('button') : null;
    if (!b || tick() < busyUntil) return;
    var a = b.getAttribute('data-a'), v = b.getAttribute('data-b') || '', p = v.split('|');
    busyUntil = tick() + 450;   // a double tap must not answer the next question too
    if (a === 'yes') return answer('yes');
    if (a === 'no') return answer('no', v);
    if (a === 'why') { var k = task(); ui.why = { d: k.x.d, leg: k.leg }; speak(t().why); }
    if (a === 'back') ui.why = null;
    if (a === 'early') { put(p[0], p[1], 'yes'); return after(p[0], false); }
    if (a === 'undo') { put(p[0], p[1], ''); ui.flash = null; draw(); return sync(); }
    if (a === 'drove') { S.drove[v] = 1; keep(); }
    if (a === 'tab') { ui.tab = v; ui.month = ''; ui.why = null; ui.flash = null; if (v) sync(); }
    if (a === 'month' && v) ui.month = v;
    if (a === 'langs') ui.lang = true;
    if (a === 'lang') { S.lang = v; S.chosen = 1; ui.lang = false; keep(); leaveWords(); draw(); speak(T[v].hi); return sync(); }
    if (a === 'say') speak(v);
    if (a === 'retry') { offline = false; draw(); return sync(); }
    if (a === 'skip') { S.inst = 'later'; keep(); }
    if (a === 'reinst') { S.inst = ''; ui.tab = ''; keep(); }
    if (a === 'install' && prompt) { var pr = prompt; prompt = null; pr.prompt(); pr.userChoice.then(function (c) { S.inst = c.outcome === 'accepted' ? 'done' : 'later'; keep(); draw(); }); return; }
    if (a === 'rem') {
      S.remAsked = 1; ui.remind = false; keep();
      if (v === '1') try { Notification.requestPermission().then(function () { subscribe(); draw(); }); } catch (x) { /* very old phone */ }
    }
    draw();
  });

  // ── Start ──────────────────────────────────────────────────────────────
  Object.keys(S.drove).forEach(function (d) { if (S.data && d < S.data.days[0].d) delete S.drove[d]; });
  if ('serviceWorker' in navigator) navigator.serviceWorker.register(body.getAttribute('data-sw'), { scope: '/driver/' }).then(subscribe)['catch'](function () { /* works without it, only not offline */ });
  leaveWords(); draw(); sync();
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { draw(); sync(); } });
  window.addEventListener('online', sync);
  setInterval(function () { if (!document.hidden) draw(); }, 20000);
  setInterval(function () { if (!document.hidden) sync(); }, 60000);
})();
