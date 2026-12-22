(function () {
    var root = document.getElementById('tgChat');
    if (!root) return;

    var endpoint = root.getAttribute('data-endpoint') || 'telegram-chat.php';
    var page = root.getAttribute('data-page') || '';
    var launch = document.getElementById('tgChatLaunch');
    var panel = document.getElementById('tgChatPanel');
    var closeBtn = document.getElementById('tgChatClose');
    var log = document.getElementById('tgChatLog');
    var form = document.getElementById('tgChatForm');
    var input = document.getElementById('tgChatInput');
    var note = document.getElementById('tgChatNote');
    var title = document.getElementById('tgChatTitle');
    var badge = document.getElementById('tgChatBadge');
    var csrf = '';
    var lastId = 0;
    var open = false;
    var seenAdmin = 0;

    function showNote(text) {
        if (!text) {
            note.hidden = true;
            note.textContent = '';
            return;
        }
        note.hidden = false;
        note.textContent = text;
    }

    function render(messages, replace) {
        if (replace) {
            log.innerHTML = '';
            lastId = 0;
        }
        (messages || []).forEach(function (msg) {
            if (!msg || !msg.id) return;
            if (!replace && msg.id <= lastId) return;
            if (document.querySelector('[data-tg-id="' + msg.id + '"]')) return;
            var item = document.createElement('div');
            item.className = 'tg-chat-msg is-' + (msg.sender || 'bot');
            item.setAttribute('data-tg-id', String(msg.id));
            item.textContent = msg.body || '';
            log.appendChild(item);
            if (msg.id > lastId) lastId = msg.id;
            if (!open && !replace && msg.sender === 'admin') seenAdmin += 1;
        });
        log.scrollTop = log.scrollHeight;
        if (!open && seenAdmin > 0) {
            badge.hidden = false;
            badge.textContent = String(seenAdmin);
        }
    }

    function request(url, options) {
        return fetch(url, options).then(function (res) { return res.json(); });
    }

    function boot() {
        return request(endpoint + '?action=bootstrap&page=' + encodeURIComponent(page), { credentials: 'same-origin' })
            .then(function (data) {
                if (!data || !data.enabled) return;
                csrf = data.csrf || '';
                if (data.title) title.textContent = data.title;
                root.hidden = false;
                render(data.messages || [], true);
            })
            .catch(function () {});
    }

    function poll() {
        if (root.hidden) return;
        request(endpoint + '?action=poll&after=' + lastId, { credentials: 'same-origin' })
            .then(function (data) {
                if (data && data.messages) render(data.messages, false);
            })
            .catch(function () {});
    }

    function setOpen(next) {
        open = next;
        panel.hidden = !open;
        launch.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) {
            seenAdmin = 0;
            badge.hidden = true;
            input.focus();
            poll();
        }
    }

    launch.addEventListener('click', function () { setOpen(!open); });
    closeBtn.addEventListener('click', function () { setOpen(false); });
    form.addEventListener('submit', function (e) {
        e.preventDefault();
        var text = (input.value || '').trim();
        if (!text) return;
        input.value = '';
        showNote('');
        var body = new FormData();
        body.append('action', 'send');
        body.append('csrf_token', csrf);
        body.append('message', text);
        body.append('page', page);
        request(endpoint, {
            method: 'POST',
            body: body,
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': csrf }
        }).then(function (data) {
            if (!data || !data.ok) {
                showNote((data && data.error) || 'Message could not be sent.');
                input.value = text;
                return;
            }
            render(data.messages || [], true);
            if (data.delivered === false && data.error) showNote(data.error);
        }).catch(function () {
            showNote('Message could not be sent.');
            input.value = text;
        });
    });

    boot().then(function () {
        window.setInterval(poll, 4000);
    });
})();
