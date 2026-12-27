(function () {
    var address = document.getElementById('wallet_address');
    var scanned = document.getElementById('wdScanned');
    var scanBtn = document.getElementById('wdScanBtn');
    var fileInput = document.getElementById('wdScanFile');
    var copyBtn = document.getElementById('wdCopyBtn');
    var hint = document.getElementById('wdAddrHint');
    var stage = document.getElementById('wdScanStage');
    var video = document.getElementById('wdScanVideo');
    var canvas = document.getElementById('wdScanCanvas');
    var closeBtn = document.getElementById('wdScanClose');
    var form = document.getElementById('wdForm');
    var submitBtn = form ? form.querySelector('button[type="submit"]') : null;
    var stream = null;
    var timer = 0;

    if (!address || !scanned || !scanBtn) return;

    function extractAddress(raw) {
        var text = String(raw || '').trim();
        var match = text.match(/0x[a-fA-F0-9]{40}/);
        return match ? match[0] : '';
    }

    function setHint(text, bad) {
        if (!hint) return;
        hint.textContent = text;
        hint.classList.toggle('is-bad', !!bad);
    }

    function syncSubmit() {
        var ok = scanned.value === '1' && /^0x[a-fA-F0-9]{40}$/.test(address.value || '');
        if (copyBtn) copyBtn.disabled = !ok;
        if (submitBtn && !submitBtn.hasAttribute('data-locked')) {
            submitBtn.disabled = !ok;
        }
    }

    function applyAddress(value) {
        var next = extractAddress(value);
        if (!next) {
            scanned.value = '0';
            address.value = '';
            setHint('This QR does not contain a BEP20 address. Scan your receiving wallet QR.', true);
            syncSubmit();
            return false;
        }
        address.value = next;
        scanned.value = '1';
        setHint('Receiving address scanned. Copy it if you want to check it.', false);
        syncSubmit();
        return true;
    }

    function stopCamera() {
        if (timer) {
            window.clearInterval(timer);
            timer = 0;
        }
        if (stream) {
            stream.getTracks().forEach(function (track) { track.stop(); });
            stream = null;
        }
        if (video) video.srcObject = null;
        if (stage) stage.hidden = true;
        if (scanned.value !== '1') {
            setHint('Scan your BEP20 receiving wallet QR. Typing the address is not allowed.', false);
        }
    }

    function decodeCanvas() {
        if (!canvas || typeof jsQR !== 'function') return '';
        var ctx = canvas.getContext('2d');
        if (!ctx || !canvas.width || !canvas.height) return '';
        var image = ctx.getImageData(0, 0, canvas.width, canvas.height);
        var code = jsQR(image.data, image.width, image.height, { inversionAttempts: 'attemptBoth' });
        return code && code.data ? String(code.data) : '';
    }

    function scanVideoFrame() {
        if (!video || !canvas || video.readyState < 2) return;
        var width = video.videoWidth || 0;
        var height = video.videoHeight || 0;
        if (!width || !height) return;
        canvas.width = width;
        canvas.height = height;
        var ctx = canvas.getContext('2d');
        if (!ctx) return;
        ctx.drawImage(video, 0, 0, width, height);
        var data = decodeCanvas();
        if (data && applyAddress(data)) stopCamera();
    }

    function startCamera() {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setHint('Camera is not available. Scan a QR image of your receiving wallet.', true);
            return;
        }
        stopCamera();
        navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' } }, audio: false }).then(function (media) {
            stream = media;
            if (stage) stage.hidden = false;
            if (video) {
                video.srcObject = media;
                video.play();
            }
            setHint('Point the camera at your receiving wallet QR.', false);
            timer = window.setInterval(scanVideoFrame, 350);
        }).catch(function () {
            setHint('Camera permission is needed, or scan a QR image of your receiving wallet.', true);
        });
    }

    function scanImage(file) {
        if (!file) return;
        var url = URL.createObjectURL(file);
        var img = new Image();
        img.onload = function () {
            if (!canvas) return;
            canvas.width = img.naturalWidth || img.width;
            canvas.height = img.naturalHeight || img.height;
            var ctx = canvas.getContext('2d');
            if (!ctx) return;
            ctx.drawImage(img, 0, 0);
            URL.revokeObjectURL(url);
            var data = decodeCanvas();
            if (!data || !applyAddress(data)) {
                setHint('Could not read a BEP20 address from this QR image.', true);
            }
        };
        img.onerror = function () {
            URL.revokeObjectURL(url);
            setHint('Could not read this QR image.', true);
        };
        img.src = url;
    }

    syncSubmit();

    scanBtn.addEventListener('click', startCamera);
    if (closeBtn) closeBtn.addEventListener('click', stopCamera);
    if (fileInput) {
        fileInput.addEventListener('change', function () {
            scanImage(fileInput.files && fileInput.files[0]);
            fileInput.value = '';
        });
    }
    if (form) {
        form.addEventListener('submit', function (event) {
            if (scanned.value !== '1' || !/^0x[a-fA-F0-9]{40}$/.test(address.value || '')) {
                event.preventDefault();
                setHint('Scan your receiving wallet QR before submitting.', true);
            }
        });
    }
    window.addEventListener('pagehide', stopCamera);
})();
