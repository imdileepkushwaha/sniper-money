/* Support ticket upload box: click, drag & drop, paste (Ctrl+V), preview, validation. */
(function () {
    var ALLOWED = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    function formatSize(bytes) {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
    }

    function setup(zone) {
        var field = zone.closest('.sup-field');
        var input = zone.querySelector('.sup-drop-input');
        var empty = zone.querySelector('.sup-drop-empty');
        var preview = zone.querySelector('.sup-drop-preview');
        var img = zone.querySelector('.sup-drop-thumb img');
        var pdf = zone.querySelector('.sup-drop-pdf');
        var nameEl = zone.querySelector('.sup-drop-name');
        var sizeEl = zone.querySelector('.sup-drop-size');
        var errorEl = field ? field.querySelector('.sup-drop-error') : null;
        var max = parseInt(zone.getAttribute('data-max'), 10) || 3 * 1024 * 1024;
        var objectUrl = null;

        function showError(msg) {
            zone.classList.toggle('has-error', !!msg);
            if (!errorEl) return;
            errorEl.textContent = msg || '';
            errorEl.hidden = !msg;
        }

        function clear() {
            input.value = '';
            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
            img.hidden = true;
            img.removeAttribute('src');
            pdf.hidden = true;
            preview.hidden = true;
            empty.hidden = false;
            zone.classList.remove('has-file');
        }

        function render(file) {
            if (objectUrl) { URL.revokeObjectURL(objectUrl); objectUrl = null; }
            var isPdf = file.type === 'application/pdf';
            if (isPdf) {
                img.hidden = true;
                pdf.hidden = false;
            } else {
                objectUrl = URL.createObjectURL(file);
                img.src = objectUrl;
                img.hidden = false;
                pdf.hidden = true;
            }
            nameEl.textContent = file.name || 'pasted-image.png';
            sizeEl.textContent = formatSize(file.size) + ' · ready to upload';
            empty.hidden = true;
            preview.hidden = false;
            zone.classList.add('has-file');
        }

        function validate(file) {
            if (ALLOWED.indexOf(file.type) === -1) return 'Only JPG, PNG, WebP or PDF files are allowed.';
            if (file.size > max) return 'File is ' + formatSize(file.size) + '. Maximum allowed is ' + formatSize(max) + '.';
            return '';
        }

        function useFile(file, fromPicker) {
            if (!file) { clear(); return; }
            var err = validate(file);
            if (err) {
                showError(err);
                if (fromPicker) clear();
                return;
            }
            showError('');
            if (!fromPicker) {
                try {
                    var dt = new DataTransfer();
                    dt.items.add(file);
                    input.files = dt.files;
                } catch (e) {
                    showError('Your browser does not support drag & drop here. Please click to browse.');
                    return;
                }
            }
            render(file);
        }

        zone.addEventListener('click', function (e) {
            if (e.target.closest('.sup-drop-remove')) {
                e.preventDefault();
                clear();
                showError('');
                return;
            }
            if (zone.classList.contains('has-file') && !e.target.closest('.sup-drop-change')) return;
            input.click();
        });
        zone.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
        });
        input.addEventListener('click', function (e) { e.stopPropagation(); });
        input.addEventListener('change', function () {
            useFile(input.files && input.files[0], true);
        });

        ['dragenter', 'dragover'].forEach(function (ev) {
            zone.addEventListener(ev, function (e) {
                e.preventDefault();
                zone.classList.add('is-drag');
            });
        });
        ['dragleave', 'drop'].forEach(function (ev) {
            zone.addEventListener(ev, function (e) {
                e.preventDefault();
                if (ev === 'dragleave' && zone.contains(e.relatedTarget)) return;
                zone.classList.remove('is-drag');
            });
        });
        zone.addEventListener('drop', function (e) {
            var files = e.dataTransfer && e.dataTransfer.files;
            if (files && files.length) useFile(files[0], false);
        });

        var form = zone.closest('form');
        if (form) {
            form.addEventListener('paste', function (e) {
                var items = (e.clipboardData && e.clipboardData.items) || [];
                for (var i = 0; i < items.length; i++) {
                    if (items[i].kind === 'file') {
                        var f = items[i].getAsFile();
                        if (f) {
                            e.preventDefault();
                            var ext = (f.type.split('/')[1] || 'png').replace('jpeg', 'jpg');
                            var named = f.name && f.name !== 'image.png' ? f : new File([f], 'screenshot-' + Date.now() + '.' + ext, { type: f.type });
                            useFile(named, false);
                            return;
                        }
                    }
                }
            });
            form.addEventListener('submit', function (e) {
                var f = input.files && input.files[0];
                var err = f ? validate(f) : '';
                if (err) { e.preventDefault(); showError(err); }
            });
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-sup-drop]').forEach(setup);
        document.addEventListener('dragover', function (e) { e.preventDefault(); });
        document.addEventListener('drop', function (e) {
            if (!e.target.closest('[data-sup-drop]')) e.preventDefault();
        });
    });
})();
