/* Cab app for the vendor and the staff who ride. One page; what it shows comes from /ride/api.
   Plain old JavaScript on purpose: it has to run on cheap and old phones. */
(function () {
  'use strict';

  // ── Words: English, Hindi, Punjabi ─────────────────────────────────────
  var W = {
    today: ['Today', 'आज', 'ਅੱਜ'], t_day: ['today', 'आज', 'ਅੱਜ'], t_next: ['tomorrow', 'कल', 'ਕੱਲ੍ਹ'], minetab: ['Details', 'जानकारी', 'ਜਾਣਕਾਰੀ'], staff: ['Staff', 'स्टाफ़', 'ਸਟਾਫ਼'], drivers: ['Drivers', 'ड्राइवर', 'ਡਰਾਈਵਰ'], money: ['Money', 'पैसे', 'ਪੈਸੇ'], mine: ['My details', 'मेरी जानकारी', 'ਮੇਰੀ ਜਾਣਕਾਰੀ'],
    pick: ['Pick-up', 'पिक', 'ਪਿਕ'], drop: ['Drop', 'ड्रॉप', 'ਡਰਾਪ'], coming: ['{a} of {b} coming', '{b} में से {a} आ रहे हैं', '{b} ਵਿੱਚੋਂ {a} ਆ ਰਹੇ ਹਨ'], notcoming: ['Not coming', 'नहीं आएंगे', 'ਨਹੀਂ ਆਉਣਗੇ'],
    problem: ['Cab problem', 'कैब में दिक्कत', 'ਕੈਬ ਵਿੱਚ ਦਿੱਕਤ'], needs: ['{n} needs a seat', '{n} को सीट चाहिए', '{n} ਨੂੰ ਸੀਟ ਚਾਹੀਦੀ ਹੈ'], from: ['From {d}', '{d} से', '{d} ਤੋਂ'], checking: ['Office is checking {r} a day', 'ऑफ़िस {r} रोज़ देख रहा है', 'ਦਫ਼ਤਰ {r} ਰੋਜ਼ ਦੇਖ ਰਿਹਾ ਹੈ'],
    roster: ['Roster', 'रोस्टर', 'ਰੋਸਟਰ'], open: ['Open', 'खोलें', 'ਖੋਲ੍ਹੋ'], nocab: ['The office has not linked a cab to you yet. Please call them.', 'ऑफ़िस ने अभी आपकी कैब नहीं जोड़ी है। कृपया उन्हें फ़ोन करें।', 'ਦਫ਼ਤਰ ਨੇ ਹਾਲੇ ਤੁਹਾਡੀ ਕੈਬ ਨਹੀਂ ਜੋੜੀ। ਕਿਰਪਾ ਕਰਕੇ ਉਨ੍ਹਾਂ ਨੂੰ ਫ਼ੋਨ ਕਰੋ।'],
    notrip: ['No trips in the next days', 'अगले दिनों में कोई ट्रिप नहीं', 'ਅਗਲੇ ਦਿਨਾਂ ਵਿੱਚ ਕੋਈ ਟ੍ਰਿਪ ਨਹੀਂ'], nostaff: ['Nobody is on your cab yet. The office adds people.', 'अभी आपकी कैब में कोई नहीं है। लोग ऑफ़िस जोड़ता है।', 'ਹਾਲੇ ਤੁਹਾਡੀ ਕੈਬ ਵਿੱਚ ਕੋਈ ਨਹੀਂ। ਲੋਕ ਦਫ਼ਤਰ ਜੋੜਦਾ ਹੈ।'],
    nopoint: ['Pick-up point not set', 'पिक की जगह नहीं लिखी', 'ਪਿਕ ਦੀ ਥਾਂ ਨਹੀਂ ਲਿਖੀ'], call: ['Call {n}', '{n} को फ़ोन करें', '{n} ਨੂੰ ਫ਼ੋਨ ਕਰੋ'],
    newch: ['New charge for the cab, per day', 'कैब का नया चार्ज, रोज़ का', 'ਕੈਬ ਦਾ ਨਵਾਂ ਚਾਰਜ, ਰੋਜ਼ ਦਾ'], mustok: ['The office must say yes to it first.', 'पहले ऑफ़िस की हाँ चाहिए।', 'ਪਹਿਲਾਂ ਦਫ਼ਤਰ ਦੀ ਹਾਂ ਚਾਹੀਦੀ ਹੈ।'],
    seat: ['Is there a seat?', 'क्या सीट है?', 'ਕੀ ਸੀਟ ਹੈ?'], noseat: ['No seat', 'सीट नहीं है', 'ਸੀਟ ਨਹੀਂ ਹੈ'], askmore: ['Ask for a new charge', 'नया चार्ज मांगें', 'ਨਵਾਂ ਚਾਰਜ ਮੰਗੋ'], nowch: ['Now {r} a day', 'अभी {r} रोज़', 'ਹੁਣ {r} ਰੋਜ਼'], why: ['Why? (optional)', 'क्यों? (ज़रूरी नहीं)', 'ਕਿਉਂ? (ਜ਼ਰੂਰੀ ਨਹੀਂ)'],
    add_d: ['Add a driver', 'ड्राइवर जोड़ें', 'ਡਰਾਈਵਰ ਜੋੜੋ'], nodriver: ['No driver yet. Add one and send them the app.', 'अभी कोई ड्राइवर नहीं। जोड़ें और ऐप भेजें।', 'ਹਾਲੇ ਕੋਈ ਡਰਾਈਵਰ ਨਹੀਂ। ਜੋੜੋ ਅਤੇ ਐਪ ਭੇਜੋ।'], d_on: ['App opened', 'ऐप खोला है', 'ਐਪ ਖੋਲ੍ਹੀ ਹੈ'], d_new: ['App not opened', 'ऐप नहीं खोला', 'ਐਪ ਨਹੀਂ ਖੋਲ੍ਹੀ'], d_off: ['Switched off', 'बंद है', 'ਬੰਦ ਹੈ'],
    name: ['Name', 'नाम', 'ਨਾਮ'], phone: ['Mobile number', 'मोबाइल नंबर', 'ਮੋਬਾਈਲ ਨੰਬਰ'], licno: ['Licence number', 'लाइसेंस नंबर', 'ਲਾਇਸੈਂਸ ਨੰਬਰ'], d_lang: ['Language of their app', 'उनके ऐप की भाषा', 'ਉਨ੍ਹਾਂ ਦੀ ਐਪ ਦੀ ਭਾਸ਼ਾ'], cab: ['Cab', 'कैब', 'ਕੈਬ'], optional: ['(optional)', '(ज़रूरी नहीं)', '(ਜ਼ਰੂਰੀ ਨਹੀਂ)'],
    save: ['Save', 'सेव करें', 'ਸੇਵ ਕਰੋ'], photo: ['Photo', 'फ़ोटो', 'ਫ਼ੋਟੋ'], licence: ['Licence', 'लाइसेंस', 'ਲਾਇਸੈਂਸ'], upload: ['Upload', 'अपलोड करें', 'ਅਪਲੋਡ ਕਰੋ'], change: ['Change', 'बदलें', 'ਬਦਲੋ'], notup: ['Not uploaded yet', 'अभी अपलोड नहीं हुआ', 'ਹਾਲੇ ਅਪਲੋਡ ਨਹੀਂ ਹੋਇਆ'],
    sendapp: ['Send the driver app', 'ड्राइवर ऐप भेजें', 'ਡਰਾਈਵਰ ਐਪ ਭੇਜੋ'], newlink: ['New link (lost phone)', 'नया लिंक (फ़ोन खो गया)', 'ਨਵਾਂ ਲਿੰਕ (ਫ਼ੋਨ ਗੁੰਮ ਗਿਆ)'], stop: ['Switch off this driver', 'इस ड्राइवर को बंद करें', 'ਇਸ ਡਰਾਈਵਰ ਨੂੰ ਬੰਦ ਕਰੋ'], start: ['Switch on again', 'फिर से चालू करें', 'ਫਿਰ ਚਾਲੂ ਕਰੋ'], editd: ['Change details', 'जानकारी बदलें', 'ਜਾਣਕਾਰੀ ਬਦਲੋ'],
    q_link: ['Make a new link?', 'नया लिंक बनाएं?', 'ਨਵਾਂ ਲਿੰਕ ਬਣਾਈਏ?'], q_link2: ['The old link stops working at once.', 'पुराना लिंक तुरंत बंद हो जाएगा।', 'ਪੁਰਾਣਾ ਲਿੰਕ ਤੁਰੰਤ ਬੰਦ ਹੋ ਜਾਵੇਗਾ।'], q_stop: ['Switch off {n}?', '{n} को बंद करें?', '{n} ਨੂੰ ਬੰਦ ਕਰੀਏ?'], q_stop2: ['Their app stops working.', 'उनका ऐप बंद हो जाएगा।', 'ਉਨ੍ਹਾਂ ਦੀ ਐਪ ਬੰਦ ਹੋ ਜਾਵੇਗੀ।'],
    days: ['{n} days', '{n} दिन', '{n} ਦਿਨ'], day1: ['{n} day', '{n} दिन', '{n} ਦਿਨ'], waitd: ['{n} not settled yet', '{n} अभी तय नहीं', '{n} ਹਾਲੇ ਤੈਅ ਨਹੀਂ'], due: ['To be paid on {d}', '{d} को भुगतान', '{d} ਨੂੰ ਭੁਗਤਾਨ'], wasdue: ['Was to be paid on {d}', '{d} को भुगतान होना था', '{d} ਨੂੰ ਭੁਗਤਾਨ ਹੋਣਾ ਸੀ'], paidon: ['Paid {d}', '{d} को भुगतान हुआ', '{d} ਨੂੰ ਭੁਗਤਾਨ ਹੋਇਆ'],
    invoice: ['Your invoice', 'आपका इनवॉइस', 'ਤੁਹਾਡਾ ਇਨਵੌਇਸ'], invup: ['Upload invoice', 'इनवॉइस अपलोड करें', 'ਇਨਵੌਇਸ ਅਪਲੋਡ ਕਰੋ'], total: ['Total on the invoice', 'इनवॉइस का टोटल', 'ਇਨਵੌਇਸ ਦਾ ਟੋਟਲ'], ours: ['The office counts {r}', 'ऑफ़िस का हिसाब {r}', 'ਦਫ਼ਤਰ ਦਾ ਹਿਸਾਬ {r}'], nomoney: ['The days you drive are counted here.', 'आपके चलाए दिन यहां गिने जाते हैं।', 'ਤੁਹਾਡੇ ਚਲਾਏ ਦਿਨ ਇੱਥੇ ਗਿਣੇ ਜਾਂਦੇ ਹਨ।'],
    contact: ['Contact person', 'संपर्क व्यक्ति', 'ਸੰਪਰਕ ਵਿਅਕਤੀ'], address: ['Address', 'पता', 'ਪਤਾ'], tax: ['PAN or GST number', 'PAN या GST नंबर', 'PAN ਜਾਂ GST ਨੰਬਰ'], business: ['Business details', 'बिज़नेस की जानकारी', 'ਕਾਰੋਬਾਰ ਦੀ ਜਾਣਕਾਰੀ'], bank: ['Bank account', 'बैंक खाता', 'ਬੈਂਕ ਖਾਤਾ'], bankno: ['Not added yet', 'अभी नहीं जोड़ा', 'ਹਾਲੇ ਨਹੀਂ ਜੋੜਿਆ'], bankw: ['{b}, office is checking', '{b}, ऑफ़िस देख रहा है', '{b}, ਦਫ਼ਤਰ ਦੇਖ ਰਿਹਾ ਹੈ'],
    agreement: ['Agreement', 'एग्रीमेंट', 'ਐਗਰੀਮੈਂਟ'], holder: ['Name on the account', 'खाते पर नाम', 'ਖਾਤੇ \'ਤੇ ਨਾਮ'], account: ['Account number', 'खाता नंबर', 'ਖਾਤਾ ਨੰਬਰ'], again: ['Account number again', 'खाता नंबर फिर से', 'ਖਾਤਾ ਨੰਬਰ ਦੁਬਾਰਾ'], ifsc: ['IFSC code', 'IFSC कोड', 'IFSC ਕੋਡ'], upi: ['G-Pay number or UPI ID', 'G-Pay नंबर या UPI ID', 'G-Pay ਨੰਬਰ ਜਾਂ UPI ID'], pin: ['Your PIN', 'आपका PIN', 'ਤੁਹਾਡਾ PIN'],
    bankhelp: ['Payments go to the new account only after the office has approved it.', 'ऑफ़िस की मंज़ूरी के बाद ही पैसे नए खाते में आएंगे।', 'ਦਫ਼ਤਰ ਦੀ ਮਨਜ਼ੂਰੀ ਤੋਂ ਬਾਅਦ ਹੀ ਪੈਸੇ ਨਵੇਂ ਖਾਤੇ ਵਿੱਚ ਆਉਣਗੇ।'], send: ['Send', 'भेजें', 'ਭੇਜੋ'], lang: ['Language', 'भाषा', 'ਭਾਸ਼ਾ'], out: ['Sign out', 'साइन आउट', 'ਸਾਈਨ ਆਊਟ'], q_out: ['Sign out on this phone?', 'इस फ़ोन पर साइन आउट करें?', 'ਇਸ ਫ਼ੋਨ \'ਤੇ ਸਾਈਨ ਆਊਟ ਕਰੀਏ?'],
    alerts: ['Alerts', 'सूचनाएं', 'ਸੂਚਨਾਵਾਂ'], noalerts: ['No alerts yet.', 'अभी कोई सूचना नहीं।', 'ਹਾਲੇ ਕੋਈ ਸੂਚਨਾ ਨਹੀਂ।'], alon: ['Turn on alerts', 'सूचनाएं चालू करें', 'ਸੂਚਨਾਵਾਂ ਚਾਲੂ ਕਰੋ'], alon2: ['So you hear at once when something changes', 'ताकि कुछ बदले तो तुरंत पता चले', 'ਤਾਂ ਜੋ ਕੁਝ ਬਦਲੇ ਤਾਂ ਤੁਰੰਤ ਪਤਾ ਲੱਗੇ'], alios: ['For alerts, first add this app to your Home Screen: press Share, then "Add to Home Screen". Then open it from there.', 'सूचनाओं के लिए पहले ऐप को होम स्क्रीन पर जोड़ें: Share दबाएं, फिर "Add to Home Screen"। फिर वहीं से खोलें।', 'ਸੂਚਨਾਵਾਂ ਲਈ ਪਹਿਲਾਂ ਐਪ ਨੂੰ ਹੋਮ ਸਕ੍ਰੀਨ \'ਤੇ ਜੋੜੋ: Share ਦਬਾਓ, ਫਿਰ "Add to Home Screen"। ਫਿਰ ਉੱਥੋਂ ਖੋਲ੍ਹੋ।'], alno: ['Alerts are blocked on this phone. Allow them in the phone\'s settings.', 'इस फ़ोन पर सूचनाएं बंद हैं। फ़ोन की सेटिंग में चालू करें।', 'ਇਸ ਫ਼ੋਨ \'ਤੇ ਸੂਚਨਾਵਾਂ ਬੰਦ ਹਨ। ਫ਼ੋਨ ਦੀ ਸੈਟਿੰਗ ਵਿੱਚ ਚਾਲੂ ਕਰੋ।'],
    which: ['Which trip?', 'कौन सी ट्रिप?', 'ਕਿਹੜੀ ਟ੍ਰਿਪ?'], what: ['What happened?', 'क्या हुआ?', 'ਕੀ ਹੋਇਆ?'], q_tell: ['Tell {n} people?', '{n} लोगों को बताएं?', '{n} ਲੋਕਾਂ ਨੂੰ ਦੱਸੀਏ?'], q_tell1: ['Tell 1 person?', '1 व्यक्ति को बताएं?', '1 ਵਿਅਕਤੀ ਨੂੰ ਦੱਸੀਏ?'], minn: ['{n} minutes', '{n} मिनट', '{n} ਮਿੰਟ'], p_late: ['The cab is late', 'कैब लेट है', 'ਕੈਬ ਲੇਟ ਹੈ'], p_other: ['Another cab is coming', 'दूसरी कैब आ रही है', 'ਦੂਜੀ ਕੈਬ ਆ ਰਹੀ ਹੈ'], p_none: ['No cab: travel on your own', 'कैब नहीं आएगी: खुद आएं-जाएं', 'ਕੈਬ ਨਹੀਂ ਆਵੇਗੀ: ਆਪ ਆਓ-ਜਾਓ'], p_msg: ['Write a message', 'संदेश लिखें', 'ਸੁਨੇਹਾ ਲਿਖੋ'],
    mins: ['How many minutes?', 'कितने मिनट?', 'ਕਿੰਨੇ ਮਿੰਟ?'], plate: ['Number of the other cab', 'दूसरी कैब का नंबर', 'ਦੂਜੀ ਕੈਬ ਦਾ ਨੰਬਰ'], odriver: ['Its driver', 'उसका ड्राइवर', 'ਉਸ ਦਾ ਡਰਾਈਵਰ'], message: ['Message', 'संदेश', 'ਸੁਨੇਹਾ'], alertst: ['Alert the staff', 'स्टाफ़ को बताएं', 'ਸਟਾਫ਼ ਨੂੰ ਦੱਸੋ'],
    told: ['Alert sent to {n} phones', '{n} फ़ोन पर सूचना भेजी', '{n} ਫ਼ੋਨਾਂ \'ਤੇ ਸੂਚਨਾ ਭੇਜੀ'], told1: ['Alert sent to 1 phone', '1 फ़ोन पर सूचना भेजी', '1 ਫ਼ੋਨ \'ਤੇ ਸੂਚਨਾ ਭੇਜੀ'], told0: ['Please call the staff', 'कृपया स्टाफ़ को फ़ोन करें', 'ਕਿਰਪਾ ਕਰਕੇ ਸਟਾਫ਼ ਨੂੰ ਫ਼ੋਨ ਕਰੋ'], nobody: ['Nobody is waiting for this trip', 'इस ट्रिप में कोई नहीं है', 'ਇਸ ਟ੍ਰਿਪ ਵਿੱਚ ਕੋਈ ਨਹੀਂ ਹੈ'], callthem: ['No alert could be shown on these people\'s phones. Please call them.', 'इनके फ़ोन पर सूचना नहीं पहुंची। कृपया फ़ोन करें।', 'ਇਨ੍ਹਾਂ ਦੇ ਫ਼ੋਨ \'ਤੇ ਸੂਚਨਾ ਨਹੀਂ ਪਹੁੰਚੀ। ਕਿਰਪਾ ਕਰਕੇ ਫ਼ੋਨ ਕਰੋ।'], done: ['Done', 'ठीक है', 'ਠੀਕ ਹੈ'],
    mycab: ['My cab', 'मेरी कैब', 'ਮੇਰੀ ਕੈਬ'], driver: ['Driver', 'ड्राइवर', 'ਡਰਾਈਵਰ'], vendor: ['Cab vendor', 'कैब वाला', 'ਕੈਬ ਵਾਲਾ'], point: ['Your pick-up point', 'आपकी पिक की जगह', 'ਤੁਹਾਡੀ ਪਿਕ ਦੀ ਥਾਂ'], cancel: ['I\'m not coming', 'मुझे नहीं आना है', 'ਮੈਂ ਨਹੀਂ ਆਉਣਾ'], uncancel: ['I\'m coming after all', 'मुझे आना है', 'ਮੈਂ ਆਉਣਾ ਹੈ'], youoff: ['You are not coming', 'आप नहीं आ रहे हैं', 'ਤੁਸੀਂ ਨਹੀਂ ਆ ਰਹੇ'], nodrop: ['I don\'t need the drop', 'मुझे ड्रॉप नहीं चाहिए', 'ਮੈਨੂੰ ਡਰਾਪ ਨਹੀਂ ਚਾਹੀਦੀ'], needdrop: ['I need the drop', 'मुझे ड्रॉप चाहिए', 'ਮੈਨੂੰ ਡਰਾਪ ਚਾਹੀਦੀ ਹੈ'], dropoff: ['Drop cancelled', 'ड्रॉप रद्द है', 'ਡਰਾਪ ਰੱਦ ਹੈ'], pickoff: ['Pick-up cancelled', 'पिक रद्द है', 'ਪਿਕ ਰੱਦ ਹੈ'], other: ['Other days', 'बाकी दिन', 'ਬਾਕੀ ਦਿਨ'],
    c_short: ['Cancel', 'रद्द करें', 'ਰੱਦ ਕਰੋ'], u_short: ['I need it', 'चाहिए', 'ਚਾਹੀਦੀ ਹੈ'], q_can: ['Cancel this trip?', 'यह ट्रिप रद्द करें?', 'ਇਹ ਟ੍ਰਿਪ ਰੱਦ ਕਰੀਏ?'], q_off: ['Not coming?', 'नहीं आना है?', 'ਨਹੀਂ ਆਉਣਾ?'], both: ['Pick-up and drop', 'पिक और ड्रॉप', 'ਪਿਕ ਅਤੇ ਡਰਾਪ'], onlypick: ['Only the pick-up', 'सिर्फ़ पिक', 'ਸਿਰਫ਼ ਪਿਕ'], q_can2: ['The cab vendor is told at once.', 'कैब वाले को तुरंत बता दिया जाएगा।', 'ਕੈਬ ਵਾਲੇ ਨੂੰ ਤੁਰੰਤ ਦੱਸ ਦਿੱਤਾ ਜਾਵੇਗਾ।'], yescan: ['Yes, cancel it', 'हाँ, रद्द करें', 'ਹਾਂ, ਰੱਦ ਕਰੋ'], keep: ['No, I\'m coming', 'नहीं, मुझे आना है', 'ਨਹੀਂ, ਮੈਂ ਆਉਣਾ ਹੈ'], yes: ['Yes', 'हाँ', 'ਹਾਂ'], no: ['No', 'नहीं', 'ਨਹੀਂ'], gonet: ['On its way', 'निकल चुकी है', 'ਨਿਕਲ ਚੁੱਕੀ ਹੈ'],
    hello: ['Hello {n}', 'नमस्ते {n}', 'ਸਤ ਸ੍ਰੀ ਅਕਾਲ {n}'], choose: ['Choose 6 numbers you will remember. This is your PIN.', '6 अंक चुनें जो आपको याद रहें। यही आपका PIN है।', '6 ਅੰਕ ਚੁਣੋ ਜੋ ਤੁਹਾਨੂੰ ਯਾਦ ਰਹਿਣ। ਇਹੀ ਤੁਹਾਡਾ PIN ਹੈ।'], choose2: ['You need it only if you are signed out, with your mobile number ending in {p}.', 'यह तभी चाहिए जब आप साइन आउट हो जाएं, {p} पर खत्म होने वाले मोबाइल नंबर के साथ।', 'ਇਹ ਉਦੋਂ ਹੀ ਚਾਹੀਦਾ ਹੈ ਜਦੋਂ ਤੁਸੀਂ ਸਾਈਨ ਆਊਟ ਹੋ ਜਾਓ, {p} \'ਤੇ ਖਤਮ ਹੋਣ ਵਾਲੇ ਮੋਬਾਈਲ ਨੰਬਰ ਨਾਲ।'], begin: ['Start', 'शुरू करें', 'ਸ਼ੁਰੂ ਕਰੋ'],
    signin: ['Sign in', 'साइन इन', 'ਸਾਈਨ ਇਨ'], signin2: ['With your mobile number and PIN. No PIN yet, or forgot it? Ask the office for a new link.', 'अपने मोबाइल नंबर और PIN से। PIN नहीं है या भूल गए? ऑफ़िस से नया लिंक मांगें।', 'ਆਪਣੇ ਮੋਬਾਈਲ ਨੰਬਰ ਅਤੇ PIN ਨਾਲ। PIN ਨਹੀਂ ਹੈ ਜਾਂ ਭੁੱਲ ਗਏ? ਦਫ਼ਤਰ ਤੋਂ ਨਵਾਂ ਲਿੰਕ ਮੰਗੋ।'],
    saved: ['Saved', 'सेव हो गया', 'ਸੇਵ ਹੋ ਗਿਆ'], sent: ['Sent', 'भेज दिया', 'ਭੇਜ ਦਿੱਤਾ'], choosef: ['Take a photo or choose a file', 'फ़ोटो लें या फ़ाइल चुनें', 'ਫ਼ੋਟੋ ਲਓ ਜਾਂ ਫ਼ਾਈਲ ਚੁਣੋ'], busy: ['Please wait', 'कृपया रुकें', 'ਕਿਰਪਾ ਕਰਕੇ ਰੁਕੋ'], nonet: ['No internet. You see what was here before.', 'इंटरनेट नहीं है। यह पुरानी जानकारी है।', 'ਇੰਟਰਨੈੱਟ ਨਹੀਂ ਹੈ। ਇਹ ਪੁਰਾਣੀ ਜਾਣਕਾਰੀ ਹੈ।'], nonet0: ['No internet. Connect and try again.', 'इंटरनेट नहीं है। जोड़कर फिर कोशिश करें।', 'ਇੰਟਰਨੈੱਟ ਨਹੀਂ ਹੈ। ਜੋੜ ਕੇ ਫਿਰ ਕੋਸ਼ਿਸ਼ ਕਰੋ।'], retry: ['Try again', 'फिर कोशिश करें', 'ਫਿਰ ਕੋਸ਼ਿਸ਼ ਕਰੋ'], back: ['Back', 'वापस', 'ਵਾਪਸ'],
    e_wrong: ['That number or PIN is not right. After 5 wrong tries, wait 15 minutes.', 'नंबर या PIN सही नहीं है। 5 गलत कोशिशों के बाद 15 मिनट रुकें।', 'ਨੰਬਰ ਜਾਂ PIN ਸਹੀ ਨਹੀਂ ਹੈ। 5 ਗਲਤ ਕੋਸ਼ਿਸ਼ਾਂ ਤੋਂ ਬਾਅਦ 15 ਮਿੰਟ ਰੁਕੋ।'], e_wait: ['Too many tries. Please wait 15 minutes.', 'बहुत बार कोशिश हुई। कृपया 15 मिनट रुकें।', 'ਬਹੁਤ ਵਾਰ ਕੋਸ਼ਿਸ਼ ਹੋਈ। ਕਿਰਪਾ ਕਰਕੇ 15 ਮਿੰਟ ਰੁਕੋ।'], e_link_old: ['This link has been used or is too old. Sign in, or ask the office for a new one.', 'यह लिंक इस्तेमाल हो चुका है या पुराना है। साइन इन करें या ऑफ़िस से नया मांगें।', 'ਇਹ ਲਿੰਕ ਵਰਤਿਆ ਜਾ ਚੁੱਕਾ ਹੈ ਜਾਂ ਪੁਰਾਣਾ ਹੈ। ਸਾਈਨ ਇਨ ਕਰੋ ਜਾਂ ਦਫ਼ਤਰ ਤੋਂ ਨਵਾਂ ਮੰਗੋ।'],
    e_pin_6: ['The PIN needs 6 digits.', 'PIN में 6 अंक होने चाहिए।', 'PIN ਵਿੱਚ 6 ਅੰਕ ਹੋਣੇ ਚਾਹੀਦੇ ਹਨ।'], e_pin_easy: ['That PIN is too easy to guess. Choose another.', 'यह PIN बहुत आसान है। दूसरा चुनें।', 'ਇਹ PIN ਬਹੁਤ ਸੌਖਾ ਹੈ। ਹੋਰ ਚੁਣੋ।'], e_gone: ['This has changed. Please look again.', 'यह बदल गया है। कृपया फिर देखें।', 'ਇਹ ਬਦਲ ਗਿਆ ਹੈ। ਕਿਰਪਾ ਕਰਕੇ ਫਿਰ ਦੇਖੋ।'], e_answered: ['You have already answered this.', 'आप इसका जवाब दे चुके हैं।', 'ਤੁਸੀਂ ਇਸ ਦਾ ਜਵਾਬ ਦੇ ਚੁੱਕੇ ਹੋ।'], e_late: ['It is too late for this trip. Please call the driver.', 'इस ट्रिप के लिए देर हो गई। कृपया ड्राइवर को फ़ोन करें।', 'ਇਸ ਟ੍ਰਿਪ ਲਈ ਦੇਰ ਹੋ ਗਈ। ਕਿਰਪਾ ਕਰਕੇ ਡਰਾਈਵਰ ਨੂੰ ਫ਼ੋਨ ਕਰੋ।'],
    e_rate: ['Enter the charge in rupees.', 'चार्ज रुपये में लिखें।', 'ਚਾਰਜ ਰੁਪਏ ਵਿੱਚ ਲਿਖੋ।'], e_plate: ['Enter the number of the other cab.', 'दूसरी कैब का नंबर लिखें।', 'ਦੂਜੀ ਕੈਬ ਦਾ ਨੰਬਰ ਲਿਖੋ।'], e_text: ['Write the message.', 'संदेश लिखें।', 'ਸੁਨੇਹਾ ਲਿਖੋ।'], e_name: ['Enter the name.', 'नाम लिखें।', 'ਨਾਮ ਲਿਖੋ।'], e_phone: ['Enter a 10-digit mobile number.', '10 अंकों का मोबाइल नंबर लिखें।', '10 ਅੰਕਾਂ ਦਾ ਮੋਬਾਈਲ ਨੰਬਰ ਲਿਖੋ।'],
    e_bank_name: ['Enter the name on the account.', 'खाते पर लिखा नाम भरें।', 'ਖਾਤੇ \'ਤੇ ਲਿਖਿਆ ਨਾਮ ਭਰੋ।'], e_bank_one: ['Enter a bank account or a G-Pay number.', 'बैंक खाता या G-Pay नंबर भरें।', 'ਬੈਂਕ ਖਾਤਾ ਜਾਂ G-Pay ਨੰਬਰ ਭਰੋ।'], e_bank_account: ['Check the account number.', 'खाता नंबर जांचें।', 'ਖਾਤਾ ਨੰਬਰ ਜਾਂਚੋ।'], e_bank_diff: ['The two account numbers are different.', 'दोनों खाता नंबर अलग हैं।', 'ਦੋਵੇਂ ਖਾਤਾ ਨੰਬਰ ਵੱਖਰੇ ਹਨ।'], e_bank_ifsc: ['Check the IFSC code. It has 11 letters and digits.', 'IFSC कोड जांचें। इसमें 11 अक्षर होते हैं।', 'IFSC ਕੋਡ ਜਾਂਚੋ। ਇਸ ਵਿੱਚ 11 ਅੱਖਰ ਹੁੰਦੇ ਹਨ।'], e_bank_upi: ['Check the G-Pay number or UPI ID.', 'G-Pay नंबर या UPI ID जांचें।', 'G-Pay ਨੰਬਰ ਜਾਂ UPI ID ਜਾਂਚੋ।'],
    e_file_none: ['Choose a photo or file first.', 'पहले फ़ोटो या फ़ाइल चुनें।', 'ਪਹਿਲਾਂ ਫ਼ੋਟੋ ਜਾਂ ਫ਼ਾਈਲ ਚੁਣੋ।'], e_file_big: ['That file is too big. The limit is 8 MB.', 'फ़ाइल बहुत बड़ी है। सीमा 8 MB है।', 'ਫ਼ਾਈਲ ਬਹੁਤ ਵੱਡੀ ਹੈ। ਹੱਦ 8 MB ਹੈ।'], e_file_broken: ['The file did not arrive. Please try again.', 'फ़ाइल नहीं पहुंची। फिर कोशिश करें।', 'ਫ਼ਾਈਲ ਨਹੀਂ ਪਹੁੰਚੀ। ਫਿਰ ਕੋਸ਼ਿਸ਼ ਕਰੋ।'], e_file_type: ['Use a photo or a PDF.', 'फ़ोटो या PDF चुनें।', 'ਫ਼ੋਟੋ ਜਾਂ PDF ਚੁਣੋ।'], e_file_net: ['The file could not be sent on this network. Try Wi-Fi.', 'इस नेटवर्क पर फ़ाइल नहीं गई। वाई-फ़ाई से कोशिश करें।', 'ਇਸ ਨੈੱਟਵਰਕ \'ਤੇ ਫ਼ਾਈਲ ਨਹੀਂ ਗਈ। ਵਾਈ-ਫ਼ਾਈ ਨਾਲ ਕੋਸ਼ਿਸ਼ ਕਰੋ।'], e_month: ['Choose the month again.', 'महीना फिर चुनें।', 'ਮਹੀਨਾ ਫਿਰ ਚੁਣੋ।'], e_amount: ['Enter the total in rupees.', 'टोटल रुपये में लिखें।', 'ਟੋਟਲ ਰੁਪਏ ਵਿੱਚ ਲਿਖੋ।'], e_paid: ['This month is already paid.', 'इस महीने का भुगतान हो चुका है।', 'ਇਸ ਮਹੀਨੇ ਦਾ ਭੁਗਤਾਨ ਹੋ ਚੁੱਕਾ ਹੈ।'],
    e_out: ['You have been signed out. Sign in again, or ask the office.', 'आप साइन आउट हो गए हैं। फिर साइन इन करें या ऑफ़िस से पूछें।', 'ਤੁਸੀਂ ਸਾਈਨ ਆਊਟ ਹੋ ਗਏ ਹੋ। ਫਿਰ ਸਾਈਨ ਇਨ ਕਰੋ ਜਾਂ ਦਫ਼ਤਰ ਨੂੰ ਪੁੱਛੋ।'], e_soon: ['The app is being set up. Please try again later.', 'ऐप तैयार हो रहा है। थोड़ी देर बाद कोशिश करें।', 'ਐਪ ਤਿਆਰ ਹੋ ਰਹੀ ਹੈ। ਥੋੜ੍ਹੀ ਦੇਰ ਬਾਅਦ ਕੋਸ਼ਿਸ਼ ਕਰੋ।'], e_net: ['Could not reach the office. Check your internet and try again.', 'ऑफ़िस से संपर्क नहीं हुआ। इंटरनेट देखकर फिर कोशिश करें।', 'ਦਫ਼ਤਰ ਨਾਲ ਸੰਪਰਕ ਨਹੀਂ ਹੋਇਆ। ਇੰਟਰਨੈੱਟ ਦੇਖ ਕੇ ਫਿਰ ਕੋਸ਼ਿਸ਼ ਕਰੋ।'], e_bad: ['That did not work. Please try again.', 'यह नहीं हुआ। फिर कोशिश करें।', 'ਇਹ ਨਹੀਂ ਹੋਇਆ। ਫਿਰ ਕੋਸ਼ਿਸ਼ ਕਰੋ।']
  };
  var LANGS = [['pa', 'ਪੰਜਾਬੀ'], ['hi', 'हिन्दी'], ['en', 'English']];
  var WA = { pa: 'ਸਤ ਸ੍ਰੀ ਅਕਾਲ {n} ਜੀ। ਕੈਬ ਦੀ ਪਿਕ ਅਤੇ ਡਰਾਪ ਭਰਨ ਲਈ ਇਹ ਖੋਲ੍ਹੋ: {u}', hi: 'नमस्ते {n} जी। कैब की पिक और ड्रॉप भरने के लिए इसे खोलें: {u}', en: 'Hello {n}. Open this to fill in your cab pick-up and drop: {u}' };

  // ── Small helpers ──────────────────────────────────────────────────────
  var app = document.getElementById('app'), body = document.body, st = null, lang = 'en', net = true, months = null, view = { v: '', p: '' }, ask = null, told = null, about = '', peek = null, join = (location.pathname.match(/^\/ride\/join\/([A-Za-z0-9_-]+)/) || [])[1] || null;
  try { lang = localStorage.getItem('ride-lang') || 'en'; } catch (e) { /* private mode */ }
  var ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  function installed() { return navigator.standalone === true || (window.matchMedia && matchMedia('(display-mode: standalone)').matches); }
  function li() { return { en: 0, hi: 1, pa: 2 }[lang] || 0; }
  function t(k, o) { var s = (W[k] || [k])[li()] || (W[k] || [k])[0]; if (o) Object.keys(o).forEach(function (x) { s = s.split('{' + x + '}').join(o[x]); }); return s; }
  function h(s) { return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function rs(n) { return '₹' + Number(n).toLocaleString('en-IN', { maximumFractionDigits: 2 }); }
  // Own names for days and months: many phones have no Punjabi ones built in
  var DAYS = [['Sunday', 'रविवार', 'ਐਤਵਾਰ'], ['Monday', 'सोमवार', 'ਸੋਮਵਾਰ'], ['Tuesday', 'मंगलवार', 'ਮੰਗਲਵਾਰ'], ['Wednesday', 'बुधवार', 'ਬੁੱਧਵਾਰ'], ['Thursday', 'गुरुवार', 'ਵੀਰਵਾਰ'], ['Friday', 'शुक्रवार', 'ਸ਼ੁੱਕਰਵਾਰ'], ['Saturday', 'शनिवार', 'ਸ਼ਨੀਵਾਰ']];
  var MONTHS = [['January', 'जनवरी', 'ਜਨਵਰੀ'], ['February', 'फ़रवरी', 'ਫ਼ਰਵਰੀ'], ['March', 'मार्च', 'ਮਾਰਚ'], ['April', 'अप्रैल', 'ਅਪ੍ਰੈਲ'], ['May', 'मई', 'ਮਈ'], ['June', 'जून', 'ਜੂਨ'], ['July', 'जुलाई', 'ਜੁਲਾਈ'], ['August', 'अगस्त', 'ਅਗਸਤ'], ['September', 'सितंबर', 'ਸਤੰਬਰ'], ['October', 'अक्टूबर', 'ਅਕਤੂਬਰ'], ['November', 'नवंबर', 'ਨਵੰਬਰ'], ['December', 'दिसंबर', 'ਦਸੰਬਰ']];
  function fmt(ms, o) {
    var d = new Date(ms + 19800000), i = li(), m = MONTHS[d.getUTCMonth()][i], w = DAYS[d.getUTCDay()][i];
    if (o.month === 'short' && !i && m.length > 4) m = m.slice(0, 3);
    if (o.weekday === 'short' && !i) w = w.slice(0, 3);
    return (o.weekday ? w + ', ' : '') + (o.day ? d.getUTCDate() + ' ' : '') + m + (o.year ? ' ' + d.getUTCFullYear() : '');
  }
  function clock(ms) { var d = new Date(ms + 19800000), hr = d.getUTCHours(), m = d.getUTCMinutes(); return (hr % 12 || 12) + ':' + (m < 10 ? '0' : '') + m + (hr < 12 ? ' am' : ' pm'); }
  function ymd(ms) { return new Date(ms + 19800000).toISOString().slice(0, 10); }
  function noon(d) { return Date.parse(d + 'T12:00:00+05:30'); }
  function day(d) { return fmt(noon(d), { day: 'numeric', month: 'short' }); }
  function when(ms) { var n = st ? st.now : Date.now(), a = ymd(ms); return a === ymd(n) ? t('t_day') : a === ymd(n + 864e5) ? t('t_next') : fmt(ms, { weekday: 'short', day: 'numeric', month: 'short' }); }
  function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }
  function dot() { return li() ? '। ' : '. '; }
  function sent(ms) { return cap(when(ms)) + ', ' + clock(ms); }
  function tel(p) { return 'tel:' + String(p).replace(/[^\d+]/g, ''); }
  var P = { home: '<path d="M4 11l8-7 8 7v9h-5v-6H9v6H4z"/>', group: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6M16 5a3.5 3.5 0 010 6.500M18 14.500c2.300.8 3.500 2.700 3.500 5.500"/>', car: '<path d="M4 17v-5l2-6h12l2 6v5zM4 12h16"/><circle cx="7.500" cy="17.500" r="1.800"/><circle cx="16.500" cy="17.500" r="1.800"/>', cash: '<rect x="3" y="6" width="18" height="12" rx="2"/><circle cx="12" cy="12" r="2.500"/>', card: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M8 8h8M8 12h8M8 16h5"/>',
    bell: '<path d="M6 17V11a6 6 0 0112 0v6l2 2H4zM10 21h4"/>', back: '<path d="M15 5l-7 7 7 7"/>', go: '<path d="M9 5l7 7-7 7"/>', phone: '<path d="M5 4h4l2 5-2.500 1.500a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>', warn: '<path d="M12 4l9 16H3zM12 10v4M12 17v.1"/>', plus: '<path d="M12 5v14M5 12h14"/>', check: '<path d="M5 12.500l4.500 4.500L19 7"/>', file: '<path d="M6 3h8l4 4v14H6zM14 3v4h4"/>', person: '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4.500 3.500-7 8-7s8 2.500 8 7"/>', pin: '<path d="M12 21s7-6.500 7-11.500a7 7 0 10-14 0C5 14.500 12 21 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>', bank: '<path d="M3 10l9-6 9 6zM5 10v8M10 10v8M14 10v8M19 10v8M3 20h18"/>', lang: '<path d="M3 6h10M8 4v2M11 6c-1 4-4 7-8 8M5.500 9c1 2.500 3 4 6 5M13 20l4-9 4 9M14.500 17h5"/>', send: '<path d="M4 12l16-8-6 16-3-6z"/>', out: '<path d="M10 4H5v16h5M9 12h11M16 8l4 4-4 4"/>', close: '<path d="M6 6l12 12M18 6L6 18"/>', clock: '<circle cx="12" cy="12" r="8.500"/><path d="M12 7v5l3.500 2"/>', cal: '<rect x="4" y="5.500" width="16" height="14.500" rx="2"/><path d="M4 10h16M8.500 3.500v4M15.500 3.500v4"/>', pen: '<path d="M4 20l1-4.500L16 4.500l3.500 3.500L8.500 19zM14 6.500l3.500 3.500"/>' };
  function ic(n) { return '<svg viewBox="0 0 24 24" aria-hidden="true">' + P[n] + '</svg>'; }

  // A line: left column, title, small text, right side. go = where a tap leads
  function ln(l, b, s, r, o) {
    o = o || {};
    var tag = o.go ? 'button type="button" data-go="' + h(o.go) + '"' : o.act ? 'button type="button" data-do="' + o.act + '" data-id="' + h(o.id) + '"' : o.href ? 'a href="' + h(o.href) + '"' + (o.pic ? ' data-do="pic"' : o.blank ? ' target="_blank" rel="noopener"' : '') : 'div';
    return '<' + tag + ' class="ln ' + (o.c || '') + '"><span>' + l + '</span><div><b>' + b + '</b>' + (s ? '<small>' + s + '</small>' : '') + '</div>' + (r || (o.go || o.act ? ic('go') : '<span></span>')) + '</' + tag.split(' ')[0] + '>';
  }
  /* A picture opens inside the app: left to the phone, some download it instead of showing it */
  function fileLink(f) { return '<a href="' + h(f.url) + '"' + (f.pic ? ' data-do="pic"' : ' target="_blank" rel="noopener"') + '>' + h(f.name) + '</a>'; }
  /* With a second number the button asks which one */
  function callBtn(name, phone, other) {
    var a = [phone, other].filter(Boolean), say = ' aria-label="' + h(t('call', { n: name })) + '">' + ic('phone');
    return !a.length ? '' : a.length === 1 ? '<a class="call" href="' + h(tel(a[0])) + '"' + say + '</a>' : '<button type="button" class="call" data-do="call" data-id="' + h(JSON.stringify([name, a])) + '"' + say + '</button>';
  }
  function head(title, sub, back) {
    var fresh = st && st.notices.some(function (n) { return n.new; });
    return '<header class="hd">' + (back ? '<button type="button" class="back" data-do="back" aria-label="' + h(t('back')) + '">' + ic('back') + '</button>' : '') + '<div><h1>' + title + '</h1>' + (sub ? '<p>' + sub + '</p>' : '') + '</div>' + (back ? '' : '<button type="button" data-go="alerts"' + (fresh ? ' class="n"' : '') + ' aria-label="' + h(t('alerts')) + '">' + ic('bell') + '</button>' + (st.role === 'staff' ? '<button type="button" data-go="me" aria-label="' + h(t('mine')) + '">' + ic('person') + '</button>' : '')) + '</header>' + (net ? '' : '<p class="net">' + t('nonet') + '</p>');
  }
  function tabs(on) {
    return '<nav class="tabs">' + [['today', 'home'], ['staff', 'group'], ['drivers', 'car'], ['money', 'cash'], ['mine', 'card']].map(function (x) { return '<button type="button" data-tab="' + x[0] + '"' + (x[0] === on ? ' aria-current="page"' : '') + (x[0] === 'staff' && st.asks.some(function (a) { return a.state === 'ask'; }) ? ' class="n"' : '') + '>' + ic(x[1]) + t(x[0] === 'mine' ? 'minetab' : x[0]) + '</button>'; }).join('') + '</nav>';
  }
  function field(k, label, val, o) { o = o || {}; return '<label>' + label + (o.opt ? ' <small>' + t('optional') + '</small>' : '') + (o.area ? '<textarea class="in" name="' + k + '" maxlength="' + (o.max || 200) + '">' + h(val) + '</textarea>' : '<input class="in ' + (o.c || '') + '" name="' + k + '" value="' + h(val) + '" maxlength="' + (o.max || 120) + '" type="' + (o.type || 'text') + '"' + (o.mode ? ' inputmode="' + o.mode + '"' : '') + ' autocomplete="' + (o.auto || 'off') + '"' + (o.ph ? ' placeholder="' + h(o.ph) + '"' : '') + '>') + '</label>'; }
  function fileField() { return '<label class="file"><span data-file>' + t('choosef') + '</span><input type="file" name="file" accept="image/*,application/pdf"></label>'; }
  function err() { return '<p class="err" role="alert" hidden></p>'; }
  function cabOf(id) { return st.cabs.filter(function (c) { return c.id === id; })[0] || { no: '', rate: 0, trips: [] }; }
  function find(list, id) { return list.filter(function (x) { return String(x.id) === String(id); })[0]; }
  function alertsLine(all) {
    if (st.push || body.getAttribute('data-push') === '') return '';
    if (ios && !installed()) return '<div class="banner">' + ic('bell') + '<span>' + t('alios') + '</span></div>';
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return '';
    if (Notification.permission === 'denied') return !all ? '' : '<div class="banner">' + ic('bell') + '<span>' + t('alno') + '</span></div>';
    return '<button type="button" class="ln red" data-do="push"><span>' + ic('bell') + '</span><div><b>' + t('alon') + '</b><small>' + t('alon2') + '</small></div>' + ic('go') + '</button>';
  }
  function askLine(a) { return a.state === 'ask' ? ln(ic('person'), h(t('needs', { n: a.name })), h([a.area, a.from ? t('from', { d: day(a.from) }) : ''].filter(Boolean).join(', ')), '', { go: 'person:' + a.id, c: 'red' }) : ln(ic('clock'), h(a.name), h(t('checking', { r: rs(a.asked || 0) }))); }

  // ── Pages ──────────────────────────────────────────────────────────────
  var V = {};
  V.today = function () {
    var x = head(h(st.name), h(fmt(st.now, { weekday: 'long', day: 'numeric', month: 'long' }))) + '<div class="bd">' + alertsLine() + st.asks.map(askLine).join('');
    if (!st.cabs.length) x += '<p class="txt">' + t('nocab') + '</p>';
    st.cabs.forEach(function (c) {
      var ds = st.drivers.filter(function (d) { return d.cab === c.id && d.on; }).map(function (d) { return h(d.name); }).join(', ');
      x += ln(ic('car'), '<span class="pl">' + h(c.no) + '</span>', ds, '', { c: 'h' });
      if (!c.trips.length) x += '<p class="txt m">' + t('notrip') + '</p>';
      c.trips.forEach(function (p, i) {
        x += ln(ic('clock'), h(t(p.leg)) + ', ' + h(when(p.at)) + ', ' + clock(p.at), h(t('coming', { a: p.people.length - p.off.length, b: p.people.length })), '', { c: 'h' });
        p.people.forEach(function (id) {
          var u = find(st.people, id), no = p.off.indexOf(id) >= 0;
          if (u && (i === 0 || no)) x += ln(no ? '–' : ic('person'), h(u.name), h(no ? t('notcoming') : u.area || t('nopoint')), no ? '<span></span>' : callBtn(u.name, u.phone, u.phone2), { c: no ? 'x' : '' });
        });
      });
    });
    if (st.roster) x += ln(ic('file'), t('roster'), h(day(ymd(st.roster.at))), '<span class="r">' + t('open') + '</span>', { href: st.roster.url, blank: true, pic: st.roster.pic });
    return x + '</div>' + (st.cabs.some(function (c) { return c.trips.length; }) ? '<div class="btns"><button type="button" class="bt red" data-go="problem">' + ic('warn') + t('problem') + '</button></div>' : '') + tabs('today');
  };
  V.staff = function () {
    var many = st.cabs.length > 1;
    return head(t('staff'), h(st.people.length ? st.cabs.map(function (c) { return c.no; }).join(', ') : '')) + '<div class="bd">' + st.asks.map(askLine).join('') + (st.people.length ? st.people.map(function (u, i) { return ln(i + 1, h(u.name), h(u.area || t('nopoint')) + [u.phone, u.phone2].filter(Boolean).map(function (n) { return '<br>' + h(n); }).join('') + (u.from ? '<br>' + h(t('from', { d: day(u.from) })) : '') + (many ? '<br>' + h(cabOf(u.cab).no) : ''), callBtn(u.name, u.phone, u.phone2)); }).join('') : st.asks.length ? '' : '<p class="txt m">' + t('nostaff') + '</p>') + '</div>' + tabs('staff');
  };
  V.person = function (id) {
    var a = find(st.asks, id), c;
    if (!a || a.state !== 'ask') return null;
    c = cabOf(a.cab);
    return head(h(a.name), h(c.no), true) + '<div class="bd">' + ln(ic('pin'), h(a.area || t('nopoint')), a.from ? h(t('from', { d: day(a.from) })) : '') + (a.phone || a.phone2 ? ln(ic('phone'), h(a.phone || a.phone2), h(a.phone && a.phone2 || ''), callBtn(a.name, a.phone, a.phone2)) : '') +
      '<h2 class="q">' + t('seat') + '</h2><div class="btns yn"><button type="button" class="bt" data-do="noseat" data-id="' + a.id + '">' + ic('close') + t('noseat') + '</button><button type="button" class="bt go" data-do="seat" data-id="' + a.id + '">' + ic('check') + t('yes') + '</button></div>' +
      ln(ic('cash'), t('askmore'), h(t('nowch', { r: rs(a.rate) }) + (a.rate_from ? ', ' + t('from', { d: day(a.rate_from) }) : '')), '', { go: 'charge:' + a.id, c: 'top' }) + '</div>';
  };
  V.charge = function (id) {
    var a = find(st.asks, id);
    if (!a || a.state !== 'ask') return null;
    return head(t('askmore'), h(a.name), true) + '<div class="bd"><form data-form="charge" data-id="' + a.id + '">' + field('rate', t('newch') + ' (₹)', '', { mode: 'decimal', max: 9, ph: String(a.rate) }) + '<p>' + t('mustok') + '</p>' + err() + '<button class="bt go">' + ic('send') + t('send') + '</button></form></div>';
  };
  V.drivers = function () {
    return head(t('drivers'), '') + '<div class="bd">' + (st.drivers.length ? st.drivers.map(function (d, i) { return ln(i + 1, h(d.name), '<span class="pl">' + h(cabOf(d.cab).no) + '</span>', '<span class="r ' + (d.on ? (d.seen ? 'ok' : 'bad') : '') + '">' + t(d.on ? (d.seen ? 'd_on' : 'd_new') : 'd_off') + '</span>', { go: 'driver:' + d.id }); }).join('') : '<p class="txt m">' + t(st.cabs.length ? 'nodriver' : 'nocab') + '</p>') + '</div>' + (st.cabs.length ? '<div class="btns"><button type="button" class="bt go" data-go="dedit:new">' + ic('plus') + t('add_d') + '</button></div>' : '') + tabs('drivers');
  };
  V.driver = function (id) {
    var d = find(st.drivers, id), wa, doc;
    if (!d) return null;
    doc = function (k, f) { return ln(ic(k === 'photo' ? 'person' : 'card'), t(k), f ? fileLink(f) : t('notup'), '<label class="sm">' + t(f ? 'change' : 'upload') + '<input class="sr" type="file" accept="image/*,application/pdf" data-up="' + k + '" data-driver="' + d.id + '"></label>'); };
    wa = d.link ? 'https://wa.me/91' + String(d.phone).replace(/\D/g, '').slice(-10) + '?text=' + encodeURIComponent(WA[d.lang].replace('{n}', d.name).replace('{u}', d.link)) : '';
    return head(h(d.name), h(cabOf(d.cab).no), true) + '<div class="bd">' + (d.on && wa ? '<div class="btns"><a class="bt go" href="' + h(wa) + '" target="_blank" rel="noopener noreferrer">' + ic('send') + t('sendapp') + '</a></div>' : d.on ? '' : '<div class="btns"><button type="button" class="bt" data-do="d-start" data-id="' + d.id + '">' + t('start') + '</button></div>') +
      doc('photo', d.photo).replace('class="ln ', 'class="ln top ') + doc('licence', d.licence) + ln(ic('pen'), t('editd'), h(d.phone), '', { go: 'dedit:' + d.id }) + '</div>';
  };
  V.dedit = function (id) {
    var d = id === 'new' ? null : find(st.drivers, id);
    if (id !== 'new' && !d) return null;
    return head(d ? t('editd') : t('add_d'), d ? h(d.name) : '', true) + '<div class="bd"><form data-form="driver" data-id="' + (d ? d.id : '') + '">' + (!d && st.cabs.length > 1 ? '<label>' + t('cab') + '<select class="in" name="cab">' + st.cabs.map(function (c) { return '<option value="' + c.id + '">' + h(c.no) + '</option>'; }).join('') + '</select></label>' : '') + field('name', t('name'), d ? d.name : '', { max: 80 }) + field('phone', t('phone'), d ? d.phone : '', { mode: 'tel', max: 20 }) + field('licence_no', t('licno'), d ? d.licence_no : '', { max: 40, opt: true }) +
      '<label>' + t('d_lang') + '<select class="in" name="lang">' + LANGS.map(function (l) { return '<option value="' + l[0] + '"' + (l[0] === (d ? d.lang : 'pa') ? ' selected' : '') + '>' + l[1] + '</option>'; }).join('') + '</select></label>' + err() + '<button class="bt go">' + t('save') + '</button>' + (d && d.on ? '<button type="button" class="bt" data-do="d-link" data-id="' + d.id + '">' + t('newlink') + '</button><button type="button" class="bt red" data-do="d-stop" data-id="' + d.id + '">' + t('stop') + '</button>' : '') + '</form></div>';
  };
  V.money = function () {
    return head(t('money'), '') + '<div class="bd">' + (!months ? '<p class="txt m">' + t(net ? 'busy' : 'nonet0') + '</p>' : !months.length ? '<p class="txt m">' + t('nomoney') + '</p>' : months.map(function (m) {
      var name = fmt(noon(m.month + '-15'), { month: 'long', year: 'numeric' });
      return ln(ic('cash'), h(name), h(t(m.days === 1 ? 'day1' : 'days', { n: m.days }) + (m.wait ? ', ' + t('waitd', { n: m.wait }) : '')), '<span class="r big">' + rs(m.money) + '</span>', { c: 'h' }) +
        (m.sent ? ln(ic('file'), t('invoice') + ' ' + rs(m.sent.amount), m.sent.url ? fileLink(m.sent) : '', m.paid ? '<span></span>' : '<button type="button" class="sm" data-go="invoice:' + m.month + '">' + t('change') + '</button>') : m.paid || !m.over ? '' : ln(ic('file'), t('invup'), '', '', { go: 'invoice:' + m.month })) +
        (m.bills.length ? m.bills.map(function (b) { return ln(ic('check'), h(t('paidon', { d: day(b.on) })), h([b.how, b.ref].filter(Boolean).join(', ')), '<span class="r ok">' + rs(b.total) + '</span>'); }).join('') : '') + (m.paid ? '' : ln(ic('clock'), h(t(m.due < ymd(st.now) ? 'wasdue' : 'due', { d: day(m.due) })), ''));
    }).join('')) + '</div>' + tabs('money');
  };
  V.invoice = function (m) {
    var x = (months || []).filter(function (y) { return y.month === m; })[0];
    if (!x) return null;
    return head(t('invup'), h(fmt(noon(m + '-15'), { month: 'long', year: 'numeric' })), true) + '<div class="bd"><p class="txt m">' + h(t('ours', { r: rs(x.money) })) + ', ' + h(t(x.days === 1 ? 'day1' : 'days', { n: x.days })) + '.</p><form data-form="invoice" data-id="' + h(m) + '">' + field('amount', t('total') + ' (₹)', x.sent ? x.sent.amount : '', { mode: 'decimal', max: 12 }) + '<div><p class="lab">' + t('invoice') + '</p>' + fileField() + '</div>' + err() + '<button class="bt go">' + ic('send') + t('send') + '</button></form></div>';
  };
  function tail() { return alertsLine(true) + '<div class="sec">' + t('lang') + '</div><form data-form="none"><div class="chips">' + LANGS.map(function (l) { return '<button type="button" data-do="lang" data-id="' + l[0] + '" aria-pressed="' + (lang === l[0]) + '">' + l[1] + '</button>'; }).join('') + '</div><button type="button" class="bt" data-do="out">' + ic('out') + t('out') + '</button></form>'; }
  V.mine = function () {
    var m = st.me;
    return head(t('mine'), h(st.name)) + '<div class="bd">' + ln(ic('card'), t('business'), h([m.contact, m.address, m.tax].filter(Boolean).join(', ') || m.phone), '', { go: 'details' }) + ln(ic('bank'), t('bank'), h(m.bank_new ? t('bankw', { b: m.bank_new }) : m.bank || t('bankno')), '', { go: 'bank', c: m.bank || m.bank_new ? '' : 'red' }) +
      ln(ic('file'), t('agreement'), m.agreement ? fileLink(m.agreement) : t('notup'), '<label class="sm">' + t(m.agreement ? 'change' : 'upload') + '<input class="sr" type="file" accept="image/*,application/pdf" data-up="agreement"></label>') + tail() + '</div>' + tabs('mine');
  };
  V.me = function () { return head(h(st.name), '', true) + '<div class="bd">' + tail() + '</div>'; };
  V.details = function () { var m = st.me; return head(t('business'), h(st.name) + ', ' + h(m.phone), true) + '<div class="bd"><form data-form="details">' + field('contact_name', t('contact'), m.contact) + field('address', t('address'), m.address, { area: true, max: 255 }) + field('tax_no', t('tax'), m.tax, { max: 40, opt: true }) + err() + '<button class="bt go">' + t('save') + '</button></form></div>'; };
  V.bank = function () { return head(t('bank'), h(st.me.bank || ''), true) + '<div class="bd"><form data-form="bank"><p>' + t('bankhelp') + '</p>' + field('holder', t('holder'), '') + field('account', t('account'), '', { mode: 'numeric', max: 24 }) + field('account2', t('again'), '', { mode: 'numeric', max: 24 }) + field('ifsc', t('ifsc'), '', { max: 15 }) + field('upi', t('upi'), '', { opt: true }) + field('pin', t('pin'), '', { type: 'password', mode: 'numeric', max: 6, c: 'pin', auto: 'current-password' }) + err() + '<button class="bt go">' + ic('send') + t('send') + '</button></form></div>'; };
  /* A problem, one question at a time. "about" is the trip it is about: fixed as soon as it is on the screen, so the words never go to another one */
  function trips() {
    var l = [];
    st.cabs.forEach(function (c) { c.trips.forEach(function (p) { l.push({ id: c.id + '|' + p.day + '|' + p.leg, at: p.at, no: c.no, leg: t(p.leg), name: t(p.leg) + ', ' + when(p.at) + ', ' + clock(p.at), n: p.people.length - p.off.length, all: p.people.length }); }); });
    return l.sort(function (a, b) { return a.at - b.at; });
  }
  V.problem = function () {
    var l = trips(), p = find(l, about);
    if (!l.length) return null;
    if (!p && st.cabs.filter(function (c) { return c.trips.length; }).length > 1) return V.trips();   // two cabs: which one comes first, or the wrong people are told
    p = p || l[0]; about = p.id;
    return head(t('problem'), '', true) + '<div class="bd">' + ln(ic('clock'), h(p.leg) + ', ' + clock(p.at), h(cap(when(p.at)) + ', ' + t('coming', { a: p.n, b: p.all })) + (st.cabs.length > 1 ? '<br><span class="pl">' + h(p.no) + '</span>' : ''), l.length > 1 ? '<button type="button" class="sm" data-go="trips">' + t('change') + '</button>' : '', { c: 'h' }) +
      '<h2 class="q">' + t('what') + '</h2><div class="pick">' + ln(ic('clock'), t('p_late'), '', '', { go: 'tell:late' }) + ln(ic('car'), t('p_other'), '', '', { go: 'tell:other' }) + ln(ic('close'), t('p_none'), '', '', { act: 'none' }) + ln(ic('pen'), t('p_msg'), '', '', { go: 'tell:msg' }) + '</div></div>';
  };
  V.trips = function () {
    var l = trips();
    if (!l.length) return null;
    return head(t('problem'), '', true) + '<div class="bd"><h2 class="q">' + t('which') + '</h2><div class="pick">' + l.map(function (p) { return ln(ic('clock'), h(p.name), st.cabs.length > 1 ? '<span class="pl">' + h(p.no) + '</span>' : '', '', { act: 'trip', id: p.id }); }).join('') + '</div></div>';
  };
  V.tell = function (what) {
    var p = find(trips(), about);
    if (!p || ['late', 'other', 'msg'].indexOf(what) < 0) return null;
    return head(t('p_' + what), h(p.name), true) + '<div class="bd">' + (what === 'late' ? '<h2 class="q">' + t('mins') + '</h2><div class="mins">' + [10, 20, 30, 45, 60, 90].map(function (m) { return '<button type="button" data-do="late" data-id="' + m + '">' + m + '</button>'; }).join('') + '</div>'
      : '<form data-form="tell" data-id="' + what + '">' + (what === 'other' ? field('plate', t('plate'), '', { max: 20, ph: 'PB65 AB 1234' }) + field('driver', t('odriver'), '', { max: 80, opt: true }) : field('text', t('message'), '', { area: true })) + err() + '<button class="bt red go">' + ic('warn') + t('alertst') + '</button></form>') + '</div>';
  };
  function pack(p, what, more) { var x = p.id.split('|'), o = { cab: +x[0], day: x[1], leg: x[2], what: what }; Object.keys(more).forEach(function (k) { o[k] = more[k]; }); return o; }
  function tell(what, more, text) {
    var p = find(trips(), about);
    if (!p) { toast(t('e_gone')); go(home(), '', true); return; }
    sure(!p.n ? t('nobody') : p.n === 1 ? t('q_tell1') : t('q_tell', { n: p.n }), text + dot() + p.name, t('alertst'), t('back'), true, function () { run('problem', pack(p, what, more), function (j) { told = j.told; go('told', '', true); }); });
  }
  V.told = function () {
    if (!told) return null;
    return head(t('problem'), '', true) + '<div class="bd"><div class="banner ' + (told.sent && !told.call.length ? 'ok' : told.call.length ? 'red' : '') + '">' + ic(told.sent && !told.call.length ? 'check' : 'warn') + '<span><b>' + h(!told.sent && !told.call.length ? t('nobody') : told.sent === 0 ? t('told0') : told.sent === 1 ? t('told1') : t('told', { n: told.sent })) + '</b>' + (told.call.length ? t('callthem') : '') + '</span></div>' + told.call.map(function (u) { return ln(ic('person'), h(u.name), h([u.phone, u.phone2].filter(Boolean).join(', ')), callBtn(u.name, u.phone, u.phone2)); }).join('') + '</div><div class="btns"><button type="button" class="bt go" data-do="home">' + t('done') + '</button></div>';
  };
  V.alerts = function () {
    var last = st.notices.length ? st.notices[0].id : 0, n = st.notices;
    if (n.some(function (x) { return x.new; })) setTimeout(function () { api('seen', { id: last }).then(function (j) { if (j.ok) { st = j.state; } }); }, 1200);
    return head(t('alerts'), '', true) + '<div class="bd">' + (n.length ? n.map(function (x) { return ln(ic(x.kind === 'late' || x.kind === 'none' || x.kind === 'off' || x.kind === 'bank_n' ? 'warn' : 'bell'), h(x.title), h(x.body) + '<br>' + h(sent(x.at)), '', { c: x.new ? 'h' : '' }); }).join('') : '<p class="txt m">' + t('noalerts') + '</p>') + alertsLine(true) + '</div>';
  };
  /* Staff think in days: a cab day is the pick-up and the drop after it */
  function cabDays() { var by = {}, l = []; st.trips.forEach(function (p) { if (!by[p.day]) { by[p.day] = { day: p.day }; l.push(by[p.day]); } by[p.day][p.leg] = p; }); return l; }
  function cabDay(d) { return cabDays().filter(function (x) { return x.day === d; })[0]; }
  /* "Both" takes what is still to come. Once the pick-up time has passed that is only the drop, and they must be told */
  function missed(d, leg, off) { var x = cabDay(d); return leg !== 'drop' && !(x && x.pick && !!x.pick.off === off); }
  function dayCard(d) {
    var a = d.pick || d.drop, b = d.pick ? d.drop : null, pick = a === d.pick;
    return '<div class="trip' + (a.off ? ' no' : '') + '"><p>' + h(t(a.leg)) + ', ' + h(when(a.at)) + '</p><strong>' + clock(a.at) + '</strong>' + (a.off ? '<p class="bad">' + t(!pick ? 'dropoff' : b && !b.off ? 'pickoff' : 'youoff') + '</p>' : a.at > st.now ? '' : '<p>' + t('gonet') + '</p>') + '</div>' +
      (a.at <= st.now ? '' : '<div class="btns">' + (a.off ? '<button type="button" class="bt go" data-do="uncancel" data-id="' + d.day + (pick ? '|both">' + t('uncancel') : '|drop">' + t('needdrop')) + '</button>' : '<button type="button" class="bt red" data-do="cancel" data-id="' + d.day + '|' + a.leg + '">' + t(pick ? 'cancel' : 'nodrop') + '</button>') + '</div>') +
      (b ? ln(ic('home'), h(t('drop')) + ', ' + clock(b.at), h(b.off ? t('dropoff') : cap(when(b.at))), b.at <= st.now ? '' : '<button type="button" class="sm' + (b.off ? '' : ' red') + '" data-do="' + (b.off ? 'uncancel' : 'cancel') + '" data-id="' + d.day + '|drop">' + t(b.off ? 'u_short' : 'c_short') + '</button>', { c: 'top' + (b.off ? ' x' : '') }) : '');
  }
  V.my = function () {
    var x = head(t('mycab'), h(st.name)) + '<div class="bd">', l = cabDays(), news = st.notices.filter(function (n) { return ['late', 'other', 'none', 'msg'].indexOf(n.kind) >= 0 && st.now - n.at < 432e5; })[0];
    if (news) x += '<div class="banner ' + (news.kind === 'none' || news.kind === 'late' ? 'red' : '') + '" role="status">' + ic('warn') + '<span><b>' + h(news.title) + '</b>' + h(news.body) + '</span></div>';
    x += alertsLine();
    if (st.from) x += '<p class="txt">' + h(t('from', { d: day(st.from) })) + '</p>';
    x += l.length ? dayCard(l[0]) : '<p class="txt m">' + t('notrip') + '</p>';
    x += ln(ic('pin'), h(st.area || t('nopoint')), t('point'), '', { c: l.length && l[0].pick && l[0].drop ? '' : 'top' }) + (st.cab ? ln(ic('car'), '<span class="pl">' + h(st.cab) + '</span>', '') : '') + st.drivers.map(function (d) { return ln(ic('person'), h(d.name), t('driver'), callBtn(d.name, d.phone)); }).join('') + (st.vendor ? ln(ic('phone'), h(st.vendor.name), t('vendor'), callBtn(st.vendor.name, st.vendor.phone)) : '');
    return x + (l.length > 1 ? ln(ic('cal'), t('other'), '', '', { go: 'days' }) : '') + '</div>';
  };
  V.days = function () {
    var l = cabDays().slice(1), m = ymd(st.now).slice(0, 7);
    if (!l.length) return null;
    return head(t('other'), '', true) + '<div class="bd">' + l.map(function (d) {
      var p = d.pick, q = d.drop, none = (!p || p.off) && (!q || q.off), one = function (y, off) { return !y ? '' : y.off ? t(off) : t(y.leg) + ' ' + clock(y.at); }, low = function (s, i) { return i ? s.charAt(0).toLowerCase() + s.slice(1) : s; }, sec = d.day.slice(0, 7) === m ? '' : '<div class="sec">' + h(fmt(noon(d.day), { month: 'long' })) + '</div>';
      m = d.day.slice(0, 7);
      return sec + ln(+d.day.slice(8), h(DAYS[new Date(noon(d.day)).getUTCDay()][li()]), h(none ? t('youoff') : [one(p, 'pickoff'), one(q, 'dropoff')].filter(Boolean).map(low).join(', ')), '', { go: 'day:' + d.day, c: none ? 'x' : '' });
    }).join('') + '</div>';
  };
  V.day = function (d) { var x = cabDay(d); return x ? head(h(fmt(noon(d), { weekday: 'long', day: 'numeric', month: 'long' })), '', true) + '<div class="bd">' + dayCard(x) + '</div>' : null; };
  function langRow() { return '<div class="chips">' + LANGS.map(function (l) { return '<button type="button" data-do="lang0" data-id="' + l[0] + '" aria-pressed="' + (lang === l[0]) + '">' + l[1] + '</button>'; }).join('') + '</div>'; }
  function signIn(msg) { return '<div class="bd"><div class="welcome"><h1>' + t('signin') + '</h1><p>' + t('signin2') + '</p></div><form data-form="login">' + langRow() + field('phone', t('phone'), '', { mode: 'tel', max: 20, auto: 'username' }) + field('pin', t('pin'), '', { type: 'password', mode: 'numeric', max: 6, c: 'pin', auto: 'current-password' }) + '<p class="err" role="alert"' + (msg ? '' : ' hidden') + '>' + (msg ? h(msg) : '') + '</p><button class="bt go">' + t('signin') + '</button></form></div>'; }
  function joinPage() { return '<div class="bd"><div class="welcome"><h1>' + h(t('hello', { n: peek.name })) + '</h1><p>' + t('choose') + '</p></div><form data-form="join">' + langRow() + field('pin', t('pin'), '', { mode: 'numeric', max: 6, c: 'pin', auto: 'new-password' }) + err() + '<button class="bt go">' + t('begin') + '</button><p class="hint">' + h(t('choose2', { p: peek.phone })) + '</p></form></div>'; }

  // ── Showing ────────────────────────────────────────────────────────────
  var FORMS = { charge: 1, dedit: 1, details: 1, bank: 1, tell: 1, invoice: 1 };
  function home() { return st && st.role === 'vendor' ? 'today' : 'my'; }
  function draw(keep) {
    var old = keep && app.querySelector('.bd'), top = old ? old.scrollTop : 0, x;
    document.documentElement.lang = lang;
    if (!st) { app.innerHTML = peek ? joinPage() : signIn(view.p); return; }
    if (!V[view.v] || (st.role === 'staff') !== (['my', 'me', 'days', 'day'].indexOf(view.v) >= 0) && view.v !== 'alerts') view = { v: home(), p: '' };
    x = V[view.v](view.p);
    if (x === null) { view = { v: home(), p: '' }; x = V[view.v](''); }   // what it was about is gone
    app.innerHTML = x;
    if (top) app.querySelector('.bd').scrollTop = top;
  }
  /* Each page remembers which one opened it (from) and how many steps it is from the first (d) */
  function go(v, p, swap) {
    var was = history.state || {}, from = view.v + ':' + view.p;
    if (v === 'problem') about = '';
    view = { v: v, p: p || '' };
    try { history[swap ? 'replaceState' : 'pushState']({ v: v, p: view.p, from: swap ? was.from : from, d: swap ? was.d || 0 : (was.d || 0) + 1 }, '', '/ride'); } catch (e) { /* fine */ }
    draw(); if (v === 'money') loadMoney();
  }
  /* Finished here: one step back if that is where this was opened, so the phone's back button never shows a page twice */
  function done(v, p) { if (history.state && history.state.from === v + ':' + (p || '')) history.back(); else go(v, p, true); }
  window.addEventListener('popstate', function (e) {
    if (skip) { var f = after; skip = false; after = null; if (f) f(); return; }
    if (ask) { closeAsk(true); return; }
    view = e.state && e.state.v ? e.state : { v: home(), p: '' }; draw(); if (view.v === 'money') loadMoney();
  });
  var toastT, skip = false, after = null, calm = 0;
  /* The second tap of a double tap lands on whatever has just appeared, even on "Yes, cancel it": not counted */
  function settle() { calm = performance.now() + 450; }   // not the clock: that can be moved
  document.addEventListener('click', function (e) { if (performance.now() < calm) { e.preventDefault(); e.stopPropagation(); } }, true);
  function toast(s, stay) { var o = document.querySelector('.toast'); if (o) o.remove(); var d = document.createElement('div'); d.className = 'toast'; d.textContent = s; body.appendChild(d); document.getElementById('say').textContent = s; clearTimeout(toastT); if (!stay) toastT = setTimeout(function () { d.remove(); }, 3200); }
  function lay(d) { body.appendChild(d); ask = d; try { history.pushState({ v: view.v, p: view.p, ask: 1 }, '', '/ride'); } catch (e) { /* fine */ } }   // a step, so the phone's back button closes it
  function numbers(name, list) {
    var d = document.createElement('div'); d.className = 'ask'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-modal', 'true'); d.setAttribute('aria-label', t('call', { n: name }));
    d.innerHTML = '<div><h2>' + h(t('call', { n: name })) + '</h2>' + list.map(function (p) { return '<a class="bt go" href="' + h(tel(p)) + '">' + ic('phone') + h(p) + '</a>'; }).join('') + '<button type="button" class="bt">' + h(t('back')) + '</button></div>';
    lay(d);
    d.addEventListener('click', function (e) { if (e.target === d || e.target.closest('button')) closeAsk(); else if (e.target.closest('a')) setTimeout(function () { if (ask === d) closeAsk(); }, 400); });
    d.querySelector('a').focus(); settle();
  }
  /* yes: the words on the button, or [[words, what it does], …] when there is a choice */
  function sure(title, text, yes, no, red, then, extra) {
    var list = typeof yes === 'string' ? [[yes, then]] : yes, d = document.createElement('div'); d.className = 'ask'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-modal', 'true'); d.setAttribute('aria-label', title);
    d.innerHTML = '<div><h2>' + h(title) + '</h2>' + (text ? '<p>' + h(text) + '</p>' : '') + (extra || '') + list.map(function (y, i) { return '<button type="button" class="bt' + (i ? '' : ' go') + (red ? ' red' : '') + '" data-n="' + i + '">' + h(y[0]) + '</button>'; }).join('') + '<button type="button" class="bt">' + h(no) + '</button></div>';
    lay(d);
    d.addEventListener('click', function (e) { var b = e.target.closest('button'); if (e.target === d || (b && !b.hasAttribute('data-n'))) closeAsk(); else if (b) { var i = d.querySelector('.in'), v = i ? i.value : '', f = list[+b.getAttribute('data-n')][1]; after = function () { f(v); }; closeAsk(); } });
    d.querySelector(extra ? '.in' : '.go').focus(); settle();
  }
  function picture(url, name) {
    var d = document.createElement('div'); d.className = 'ask pic'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-modal', 'true'); d.setAttribute('aria-label', name);
    d.innerHTML = '<button type="button" aria-label="' + h(t('back')) + '">' + ic('close') + '</button><img alt="' + h(name) + '">';
    lay(d);
    var i = d.querySelector('img'); i.onerror = function () { if (ask === d) { closeAsk(); toast(t('e_net')); } }; i.src = url;
    d.addEventListener('click', function (e) { if (e.target !== i) closeAsk(); });
    d.querySelector('button').focus(); settle();
  }
  /* gone: the phone's back button already took the extra step out of the history */
  function closeAsk(gone) {
    if (!ask) return;
    ask.remove(); ask = null;
    if (gone || !history.state || !history.state.ask) { var f = after; after = null; if (f && !gone) f(); return; }
    skip = true; history.back();
  }
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && ask) closeAsk(); });

  // ── Talking to the server ──────────────────────────────────────────────
  function b64(o) { var s = unescape(encodeURIComponent(JSON.stringify(o))); return btoa(s); }
  function read(r) { return r.text().then(function (s) { try { return JSON.parse(s); } catch (e) { return null; } }); }
  function api(what, data) {
    var u = '/ride/api/' + what, H = { 'X-Ride': '1' };
    var timer, stop = window.AbortController ? new AbortController() : null; timer = setTimeout(function () { if (stop) stop.abort(); }, 20000);
    var sent = data ? fetch(u, { method: 'POST', headers: { 'X-Ride': '1', 'Content-Type': 'application/json' }, body: JSON.stringify(data), credentials: 'same-origin', signal: stop ? stop.signal : undefined }) : fetch(u, { headers: H, credentials: 'same-origin', signal: stop ? stop.signal : undefined });
    return sent.then(read).then(function (j) {
      if (j || !data) return j;
      // Not our answer but a firewall's page: it never reached the app, so send it once more another way
      return fetch(u, { headers: { 'X-Ride': '1', 'X-Ride-Data': b64(data) }, credentials: 'same-origin', signal: stop ? stop.signal : undefined }).then(read);
    }).then(function (j) { clearTimeout(timer); net = true; return out(j || { ok: false, code: 'net' }); }, function () { clearTimeout(timer); net = false; return { ok: false, code: 'net' }; });
  }
  function out(j) { if (j.code === 'out' && st) { st = null; peek = null; months = null; closeAsk(true); view = { v: '', p: t('e_out') }; draw(); } return j; }
  function say(j) { return j.code ? t('e_' + j.code) : j.text || t('e_bad'); }
  function took(j) { st = j.state; if (st.lang !== lang) setLang(st.lang); }
  function setLang(l) { lang = l; try { localStorage.setItem('ride-lang', l); } catch (e) { /* private mode */ } }
  /* Draw again without losing what was typed */
  function redraw() { var f = app.querySelector('form'), k = {}; if (f) [].forEach.call(f.elements, function (e) { if (e.name && e.type !== 'file') k[e.name] = e.value; }); draw(true); f = app.querySelector('form'); if (f) Object.keys(k).forEach(function (n) { if (f.elements[n]) f.elements[n].value = k[n]; }); }
  function refresh() {
    if (document.hidden || !st || ask) return Promise.resolve();
    return api('state').then(function (j) {
      if (!j.ok) { if (st && !net && !FORMS[view.v]) draw(true); return; }
      took(j);
      if (Date.now() - picking < 180000) return;   // a photo is being chosen: drawing again would lose it
      if (view.v === 'money') loadMoney(); else if (!FORMS[view.v] && view.v !== 'told') draw(true);
    });
  }
  function loadMoney() { api('money').then(function (j) { if (j.ok) months = j.months; if (view.v === 'money') draw(true); }); }

  /* A phone photo is 4 to 12 MB. Made smaller here, so it also goes through on a weak connection. */
  function smaller(f) {
    if (!/^image\//.test(f.type) || !window.createImageBitmap) return Promise.resolve(f);
    return createImageBitmap(f, { imageOrientation: 'from-image' }).then(function (b) {
      var k = Math.min(1, 1800 / Math.max(b.width, b.height)), c = document.createElement('canvas'); c.width = Math.round(b.width * k); c.height = Math.round(b.height * k);
      var g = c.getContext('2d'); g.fillStyle = '#fff'; g.fillRect(0, 0, c.width, c.height); g.drawImage(b, 0, 0, c.width, c.height);   // white behind a see-through picture, or it turns black
      return new Promise(function (ok) { c.toBlob(function (x) { ok(x && x.size < f.size ? new File([x], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f); }, 'image/jpeg', 0.82); });
    })['catch'](function () { return f; });
  }
  function send(file, data) {
    if (!file) return Promise.resolve({ ok: false, code: 'file_none' });
    return smaller(file).then(function (f) {
      if (f.size > 8 * 1024 * 1024) return { ok: false, code: 'file_big' };
      var d = new FormData(); Object.keys(data).forEach(function (k) { d.append(k, data[k]); }); d.append('file', f);
      var stop = window.AbortController ? new AbortController() : null, timer = setTimeout(function () { if (stop) stop.abort(); }, 90000);   // one that never ends would hold up the whole app
      return fetch('/ride/upload', { method: 'POST', headers: { 'X-Ride': '1' }, body: d, credentials: 'same-origin', signal: stop ? stop.signal : undefined }).then(read).then(function (j) { clearTimeout(timer); return out(j || { ok: false, code: 'file_net' }); }, function () { clearTimeout(timer); return { ok: false, code: 'net' }; });
    });
  }

  // ── Alerts ─────────────────────────────────────────────────────────────
  function bytes(s) { var p = atob((s + '==='.slice((s.length + 3) % 4)).replace(/-/g, '+').replace(/_/g, '/')), a = new Uint8Array(p.length), i; for (i = 0; i < p.length; i++) a[i] = p.charCodeAt(i); return a; }
  function subscribe() {
    return navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription().then(function (s) { return s || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(body.getAttribute('data-push')) }); }); })
      .then(function (s) { return api('push', { push: s.toJSON() }); }).then(function (j) { if (j.ok) { took(j); if (!FORMS[view.v]) draw(true); } });
  }

  // ── What a tap does ────────────────────────────────────────────────────
  var working = false, picked = null, picking = 0;
  function run(what, data, then) {
    if (working) return; working = true;
    api(what, data).then(function (j) { working = false; if (j.ok) { took(j); then(j); } else if (st) { toast(say(j)); if (j.state) took(j); draw(true); } });
  }
  var DO = {
    pic: function (id, b) { var n = b.querySelector('b') || b; picture(b.getAttribute('href'), n.textContent); },
    back: function () { if (history.state && history.state.v && history.length > 1) history.back(); else go(home(), '', true); },
    home: function () { var n = history.state && history.state.d; if (n) history.go(-n); else go(home(), '', true); settle(); },
    push: function () { Notification.requestPermission().then(function (p) { if (p === 'granted') subscribe()['catch'](function () { toast(t('e_bad')); }); else draw(true); }); },
    lang0: function (id) { setLang(id); picked = id; redraw(); },
    lang: function (id) { setLang(id); draw(true); run('lang', { lang: id }, function () { draw(true); }); },
    out: function () { sure(t('q_out'), '', t('out'), t('no'), true, function () { api('logout', {}).then(function () { st = null; peek = null; months = null; view = { v: '', p: '' }; try { history.replaceState({}, '', '/ride'); } catch (e) { /* fine */ } draw(); }); }); },
    call: function (id) { var c = JSON.parse(id); numbers(c[0], c[1]); },
    trip: function (id) { about = id; if (view.v === 'trips') DO.back(); else draw(); settle(); },
    late: function (m) { tell('late', { mins: +m }, t('p_late') + ', ' + t('minn', { n: m })); },
    none: function () { tell('none', {}, t('p_none')); },
    seat: function (id) { run('person', { id: +id, say: 'yes', rate: null }, function () { toast(t('saved')); done('staff'); }); },
    noseat: function (id) { sure(t('noseat') + '?', '', t('noseat'), t('back'), true, function (why) { run('person', { id: +id, say: 'no', why: why }, function () { toast(t('sent')); done('staff'); }); }, '<label class="lab">' + t('why') + '<input class="in" maxlength="200"></label>'); },
    'd-link': function (id) { sure(t('q_link'), t('q_link2'), t('yes'), t('no'), false, function () { run('driver-do', { id: +id, do: 'link' }, function () { toast(t('saved')); done('driver', id); }); }); },
    'd-stop': function (id) { var d = find(st.drivers, id); sure(t('q_stop', { n: d.name }), t('q_stop2'), t('yes'), t('no'), true, function () { run('driver-do', { id: +id, do: 'stop' }, function () { toast(t('saved')); done('driver', id); }); }); },
    'd-start': function (id) { run('driver-do', { id: +id, do: 'start' }, function () { redraw(); toast(t('saved')); }); },
    cancel: function (id) {
      var k = id.split('|'), d = cabDay(k[0]), p = d && d[k[1]], two = k[1] === 'pick' && d && d.drop && !d.drop.off, off = function (leg) { return function () { run('cancel', { day: k[0], leg: leg, off: true }, function () { draw(true); toast(t(missed(k[0], leg, true) ? 'e_late' : leg === 'drop' ? 'dropoff' : leg === 'pick' && two ? 'pickoff' : 'youoff')); }); }; };
      if (!p) return;
      sure(t(two ? 'q_off' : 'q_can'), (two ? '' : t(p.leg) + ', ') + fmt(p.at, { weekday: 'long', day: 'numeric', month: 'long' }) + (two ? '' : ', ' + clock(p.at)) + (st.vendor && st.vendor.told ? dot() + t('q_can2') : ''), two ? [[t('both'), off('both')], [t('onlypick'), off('pick')]] : t('yescan'), t(k[1] === 'pick' ? 'keep' : 'no'), true, off(k[1]));
    },
    uncancel: function (id) { var k = id.split('|'); run('cancel', { day: k[0], leg: k[1], off: false }, function () { draw(true); toast(t(missed(k[0], k[1], false) ? 'e_late' : 'saved')); }); }
  };
  document.addEventListener('click', function (e) {
    if (e.target.type === 'file') picking = Date.now();
    var b = e.target.closest('[data-go],[data-tab],[data-do]');
    if (!b || !app.contains(b)) return;
    if (b.hasAttribute('data-tab')) { go(b.getAttribute('data-tab'), '', view.v === b.getAttribute('data-tab')); return; }
    if (b.hasAttribute('data-go')) { var g = b.getAttribute('data-go').split(':'); go(g[0], g[1]); settle(); return; }
    if (b.tagName === 'A') e.preventDefault();
    DO[b.getAttribute('data-do')](b.getAttribute('data-id'), b);
  });
  document.addEventListener('change', function (e) {
    var i = e.target;
    if (i.type === 'file') picking = 0;
    if (i.hasAttribute('data-up')) {
      if (!i.files[0] || working) return; working = true; toast(t('busy'), true);
      send(i.files[0], { kind: i.getAttribute('data-up'), driver: i.getAttribute('data-driver') || '' }).then(function (j) { working = false; if (j.ok) { took(j); redraw(); toast(t('saved')); } else { i.value = ''; toast(say(j)); } });
      return;
    }
    if (i.type === 'file') i.parentNode.querySelector('[data-file]').textContent = i.files[0] ? i.files[0].name : t('choosef');
  });
  var FORM = {
    login: function (v) { return api('login', { phone: v.phone, pin: v.pin, lang: picked }).then(function (j) { if (j.ok) { took(j); peek = null; go(home(), '', true); } return j; }); },
    join: function (v) { return api('join', { link: join, pin: v.pin, lang: lang }).then(function (j) { if (j.ok) { took(j); peek = null; join = null; go(home(), '', true); } return j; }); },
    charge: function (v, id) { return api('person', { id: +id, say: 'yes', rate: v.rate || '0' }).then(function (j) { if (j.ok) { took(j); toast(t('sent')); DO.home(); } return j; }); },
    driver: function (v, id) { return api('driver', { id: +id || 0, cab: +(v.cab || (st.cabs[0] || {}).id), name: v.name, phone: v.phone, licence_no: v.licence_no, lang: v.lang }).then(function (j) { if (j.ok) { took(j); toast(t('saved')); done('driver', String(j.id)); } return j; }); },
    details: function (v) { return api('details', v).then(function (j) { if (j.ok) { took(j); toast(t('saved')); done('mine'); } return j; }); },
    bank: function (v) { if (v.account.replace(/[\s-]/g, '') !== v.account2.replace(/[\s-]/g, '')) return { ok: false, code: 'bank_diff' }; delete v.account2; return api('bank', v).then(function (j) { if (j.ok) { took(j); toast(t('sent')); done('mine'); } return j; }); },
    invoice: function (v, m, f) { return send(f.elements.file.files[0], { kind: 'invoice', month: m, amount: v.amount }).then(function (j) { if (j.ok) { took(j); months = null; toast(t('sent')); done('money'); } return j; }); },
    tell: function (v, what) { var p = find(trips(), about); if (!p) return { ok: false, code: 'gone' }; return api('problem', pack(p, what, v)).then(function (j) { if (j.ok) { took(j); told = j.told; go('told', '', true); } return j; }); }
  };
  document.addEventListener('submit', function (e) {
    var f = e.target, k = f.getAttribute('data-form'), v = {}, b = f.querySelector('button.go') || f.querySelector('button:not([type])'), box = f.querySelector('.err');
    e.preventDefault();
    if (!FORM[k] || working) return;
    [].forEach.call(f.elements, function (x) { if (x.name && x.type !== 'file') v[x.name] = x.value.trim(); });
    working = true; if (b) b.disabled = true; box.hidden = true;
    Promise.resolve(FORM[k](v, f.getAttribute('data-id'), f)).then(function (j) { working = false; if (b) b.disabled = false; if (!j.ok && document.contains(box)) { box.textContent = say(j); box.hidden = false; box.scrollIntoView({ block: 'center' }); } });
  });

  // ── Start ──────────────────────────────────────────────────────────────
  app.innerHTML = '<div class="wait">' + t('busy') + '</div>';
  function start() {
    (join ? api('peek', { link: join }) : Promise.resolve(null)).then(function (p) {
      if (p && p.ok) { peek = p; draw(); return; }
      return api('state').then(function (j) {
        if (j.ok) { took(j); go(home(), '', true); if (window.Notification && Notification.permission === 'granted' && !st.push && 'serviceWorker' in navigator) subscribe()['catch'](function () { /* asked again from the page */ }); return; }
        if (j.code === 'net' || j.code === 'soon') { app.innerHTML = '<div class="wait"><div class="btns"><p>' + t(j.code === 'soon' ? 'e_soon' : 'nonet0') + '</p><button type="button" class="bt go" id="again">' + t('retry') + '</button></div></div>'; document.getElementById('again').addEventListener('click', start); return; }
        view = { v: '', p: p && p.code ? say(p) : '' }; draw();
      });
    });
  }
  start();
  document.addEventListener('visibilitychange', refresh);
  window.addEventListener('online', refresh);
  setInterval(refresh, 60000);
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register(body.getAttribute('data-sw'), { scope: '/ride' })['catch'](function () { /* works without it, only not offline */ });
    navigator.serviceWorker.addEventListener('message', refresh);
    // Keep the page and its files now, so it opens without internet from the very next time
    navigator.serviceWorker.ready.then(function (r) { if (r.active) r.active.postMessage(['/ride'].concat([].map.call(document.querySelectorAll('link[rel=stylesheet],script[src]'), function (x) { return x.href || x.src; }))); });
  }
})();
