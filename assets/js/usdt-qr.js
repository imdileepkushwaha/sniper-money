(function (global) {
    function renderUsdtQr(target, text) {
        if (!target) return false;
        var value = String(text || '').trim();
        if (!value || typeof qrcode !== 'function') {
            target.innerHTML = '';
            return false;
        }
        try {
            var qr = qrcode(0, 'M');
            qr.addData(value);
            qr.make();
            target.innerHTML = qr.createImgTag(5, 8, 'USDT wallet QR');
            var img = target.querySelector('img');
            if (img) {
                img.className = target.getAttribute('data-qr-class') || 'wal-pay-qr';
                img.alt = 'Scan USDT wallet QR';
            }
            return true;
        } catch (e) {
            target.innerHTML = '';
            return false;
        }
    }

    global.renderUsdtQr = renderUsdtQr;

    document.querySelectorAll('[data-usdt-qr]').forEach(function (el) {
        if (el.querySelector('img')) return;
        renderUsdtQr(el, el.getAttribute('data-usdt-qr') || '');
    });
})(window);
