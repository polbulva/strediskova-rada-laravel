/* Inventarizace skenováním: kamera (BarcodeDetector), ruční zadání nebo Bluetooth čtečka,
   fronta skenů v prohlížeči pro místa bez signálu. */
(function () {
    var root = document.getElementById('stocktaking');
    if (!root) { return; }

    var id = root.dataset.id;
    var scanUrl = root.dataset.scanUrl;
    var moveUrl = root.dataset.moveUrl;
    var token = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
    var queueKey = 'stocktaking-queue-' + id;
    var locationKey = 'stocktaking-location-' + id;

    var locationSelect = root.querySelector('[data-location]');
    var feedback = root.querySelector('[data-feedback]');
    var pending = root.querySelector('[data-pending]');
    var list = root.querySelector('[data-scans]');
    var empty = root.querySelector('[data-empty]');
    var manual = root.querySelector('[data-manual]');
    var video = root.querySelector('[data-video]');
    var camera = root.querySelector('[data-camera]');
    var cameraToggle = root.querySelector('[data-camera-toggle]');
    var cameraNote = root.querySelector('[data-camera-note]');

    var tones = { ok: 'ok', moved: 'ok', elsewhere: 'warn', disposed: 'warn', unknown: 'bad', missing: 'bad' };

    function storageGet(key, fallback) {
        try { var value = localStorage.getItem(key); return value === null ? fallback : JSON.parse(value); } catch (e) { return fallback; }
    }
    function storageSet(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* bez úložiště fronta přežije jen do obnovení stránky */ }
    }

    var queue = storageGet(queueKey, []);
    var busy = false;

    function newId() {
        if (window.crypto && crypto.randomUUID) { return crypto.randomUUID(); }
        return Date.now().toString(36) + Math.random().toString(36).slice(2);
    }

    /** Z QR kódu s adresou …/k/KÓD vezme jen kód; čárový kód je kód sám. */
    function extractCode(text) {
        var match = String(text).match(/\/k\/([^\/?#]+)/);
        return (match ? decodeURIComponent(match[1]) : String(text)).trim();
    }

    function showFeedback(text, tone) {
        feedback.textContent = text;
        feedback.className = 'scan-feedback' + (tone ? ' scan-' + tone : '');
        if (navigator.vibrate) { navigator.vibrate(tone === 'ok' ? 80 : [200, 100, 200]); }
    }

    function updatePending() {
        pending.hidden = queue.length === 0;
        pending.textContent = 'Čeká na odeslání: ' + queue.length + ' (bez připojení se odešle později).';
    }

    function setLocation(locationId) {
        locationSelect.value = locationId ? String(locationId) : '';
        storageSet(locationKey, locationSelect.value);
    }

    function updateSummary(summary) {
        if (!summary) { return; }
        root.querySelector('[data-found]').textContent = summary.found;
        root.querySelector('[data-expected]').textContent = summary.expected;
    }

    function renderScan(scan) {
        var existing = list.querySelector('[data-scan-id="' + scan.id + '"]');
        var row = document.createElement('li');
        row.className = 'scan-row scan-' + (tones[scan.result] || 'warn');
        row.dataset.scanId = scan.id;

        var title = document.createElement('strong');
        title.textContent = scan.name ? scan.inventory_number + ' ' + scan.name : scan.code;
        var badge = document.createElement('span');
        badge.className = 'scan-badge';
        badge.textContent = scan.result_label + (scan.manual ? ' · ručně' : '');
        var message = document.createElement('div');
        message.className = 'muted';
        message.textContent = scan.message + (scan.location_label ? ' Naskenováno: ' + scan.location_label + '.' : '');
        row.append(title, ' ', badge, message);

        if (scan.result === 'elsewhere') {
            var move = document.createElement('button');
            move.type = 'button';
            move.className = 'button small';
            move.textContent = 'Přesunout sem';
            move.addEventListener('click', function () { moveHere(scan.id, move); });
            row.append(move);
        }

        if (existing) { existing.remove(); }
        list.prepend(row);
        empty.hidden = true;
    }

    function post(url, body) {
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
            body: JSON.stringify(body)
        });
    }

    function handle(data) {
        if (data.type === 'location') {
            setLocation(data.location.id);
            showFeedback('Místo: ' + data.location.path, 'ok');
        } else if (data.type === 'need_location') {
            showFeedback(data.message, 'bad');
        } else if (data.type === 'scan') {
            renderScan(data);
            showFeedback((data.name || data.code) + ' – ' + data.result_label + '. ' + data.message, tones[data.result] || 'warn');
        }
        updateSummary(data.summary);
    }

    function processQueue() {
        if (busy || queue.length === 0) { updatePending(); return; }
        busy = true;
        var next = queue[0];
        post(scanUrl, next).then(function (response) {
            if (response.status === 419 || response.status === 401 || response.status === 403) {
                throw { fatal: 'Přihlášení vypršelo. Obnovte stránku (skeny ve frontě zůstanou uložené).' };
            }
            return response.json().then(function (data) { return { ok: response.ok, data: data }; }, function () {
                throw { retry: true };
            });
        }).then(function (result) {
            queue.shift();
            storageSet(queueKey, queue);
            if (result.ok) { handle(result.data); } else { showFeedback(result.data.message || 'Sken se nepodařilo zpracovat.', 'bad'); }
            busy = false;
            processQueue();
        }).catch(function (error) {
            busy = false;
            updatePending();
            if (error && error.fatal) { showFeedback(error.fatal, 'bad'); }
        });
    }

    function submitCode(raw) {
        var code = extractCode(raw);
        if (!code) { return; }
        var knownLocation = (window.STOCKTAKING_LOCATIONS || {})[code.toUpperCase()];
        if (knownLocation) {
            // místo se přepne hned i bez připojení, aby další skeny ve frontě nesly správné místo
            setLocation(knownLocation.id);
            showFeedback('Místo: ' + knownLocation.path, 'ok');
            return;
        }
        queue.push({ scan_id: newId(), code: code, location_id: locationSelect.value || null });
        storageSet(queueKey, queue);
        updatePending();
        processQueue();
    }

    /* Věc bez štítku: hledání v seznamu položek uloženém ve stránce (funguje i bez připojení) */
    var itemSearch = root.querySelector('[data-item-search]');
    var itemResults = root.querySelector('[data-item-results]');

    function simplify(text) {
        return String(text).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    }

    var searchable = (window.STOCKTAKING_ITEMS || []).map(function (item) {
        return { item: item, text: simplify(item.number + ' ' + item.name + ' ' + item.code) };
    });

    function confirmItem(item) {
        if (!locationSelect.value) {
            showFeedback('Nejdřív vyberte nebo naskenujte místo, kde věc je.', 'bad');
            return;
        }
        queue.push({ scan_id: newId(), item_id: item.id, location_id: locationSelect.value });
        storageSet(queueKey, queue);
        itemSearch.value = '';
        itemResults.innerHTML = '';
        updatePending();
        processQueue();
    }

    itemSearch.addEventListener('input', function () {
        var words = simplify(itemSearch.value).split(/\s+/).filter(Boolean);
        itemResults.innerHTML = '';
        if (!words.length) { return; }
        searchable.filter(function (entry) {
            return words.every(function (word) { return entry.text.indexOf(word) !== -1; });
        }).slice(0, 8).forEach(function (entry) {
            var row = document.createElement('li');
            var label = document.createElement('div');
            label.textContent = entry.item.number + ' ' + entry.item.name;
            var where = document.createElement('div');
            where.className = 'muted';
            where.textContent = entry.item.path ? 'Má být: ' + entry.item.path : 'Místo není vyplněné';
            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'button small';
            button.textContent = 'Je tady';
            button.addEventListener('click', function () { confirmItem(entry.item); });
            row.append(label, where, button);
            itemResults.append(row);
        });
        if (!itemResults.children.length) {
            var none = document.createElement('li');
            none.className = 'muted';
            none.textContent = 'Nic nenalezeno.';
            itemResults.append(none);
        }
    });

    function moveHere(scanId, button) {
        button.disabled = true;
        post(moveUrl.replace('__SCAN__', scanId), {}).then(function (response) {
            return response.json().then(function (data) { return { ok: response.ok, data: data }; });
        }).then(function (result) {
            if (result.ok) { handle(result.data); } else { showFeedback(result.data.message, 'bad'); button.disabled = false; }
        }).catch(function () {
            showFeedback('Přesun se nepodařilo odeslat, zkuste to znovu, až bude připojení.', 'bad');
            button.disabled = false;
        });
    }

    /* Kamera */
    var stream = null;
    var detector = null;
    var lastCode = '';
    var lastAt = 0;

    function stopCamera() {
        if (stream) { stream.getTracks().forEach(function (track) { track.stop(); }); }
        stream = null;
        camera.hidden = true;
        cameraToggle.querySelector('span').textContent = 'Zapnout kameru';
    }

    function detectLoop() {
        if (!stream) { return; }
        detector.detect(video).then(function (codes) {
            if (codes.length) {
                var value = codes[0].rawValue;
                var now = Date.now();
                if (value !== lastCode || now - lastAt > 3000) {
                    lastCode = value;
                    lastAt = now;
                    submitCode(value);
                }
            }
        }).catch(function () { /* snímek se nepodařilo přečíst, zkusíme další */ }).then(function () {
            setTimeout(detectLoop, 250);
        });
    }

    function startCamera() {
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices) {
            cameraNote.hidden = false;
            return;
        }
        detector = new BarcodeDetector({ formats: ['qr_code', 'code_128', 'code_39', 'ean_13', 'ean_8', 'data_matrix'] });
        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }).then(function (media) {
            stream = media;
            video.srcObject = media;
            camera.hidden = false;
            cameraToggle.querySelector('span').textContent = 'Vypnout kameru';
            return video.play();
        }).then(detectLoop).catch(function () {
            showFeedback('Kameru se nepodařilo zapnout. Povolte přístup ke kameře (stránka musí běžet přes HTTPS).', 'bad');
            stopCamera();
        });
    }

    cameraToggle.addEventListener('click', function () { if (stream) { stopCamera(); } else { startCamera(); } });
    if (!('BarcodeDetector' in window)) { cameraNote.hidden = false; }

    manual.addEventListener('submit', function (event) {
        event.preventDefault();
        var input = manual.querySelector('input[name="code"]');
        submitCode(input.value);
        input.value = '';
        input.focus();
    });
    locationSelect.addEventListener('change', function () { setLocation(locationSelect.value); });

    (window.STOCKTAKING_SCANS || []).slice().reverse().forEach(renderScan);
    setLocation(storageGet(locationKey, ''));
    window.addEventListener('online', processQueue);
    setInterval(processQueue, 15000);
    processQueue();
})();
