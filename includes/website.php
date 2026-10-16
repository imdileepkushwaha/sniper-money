<?php
/**
 * Admin website content: sliders, popups, gallery, legal documents.
 */

function website_ensure_tables(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS website_sliders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            eyebrow VARCHAR(120) DEFAULT '',
            button_text VARCHAR(80) DEFAULT '',
            button_link VARCHAR(255) DEFAULT '',
            image_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS website_popups (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            content TEXT,
            image_path VARCHAR(255) DEFAULT '',
            button_text VARCHAR(80) DEFAULT '',
            button_link VARCHAR(255) DEFAULT '',
            show_on_home TINYINT(1) NOT NULL DEFAULT 1,
            show_on_dashboard TINYINT(1) NOT NULL DEFAULT 0,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS website_gallery (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) DEFAULT '',
            image_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS website_legal_documents (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(40) DEFAULT '',
            title VARCHAR(180) NOT NULL,
            issuer VARCHAR(180) DEFAULT '',
            file_path VARCHAR(255) NOT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            show_on_home TINYINT(1) NOT NULL DEFAULT 1,
            status ENUM('active','inactive') NOT NULL DEFAULT 'active',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

function website_safe_link(string $link): string
{
    $link = trim($link);
    if ($link === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $link) && filter_var($link, FILTER_VALIDATE_URL)) {
        return $link;
    }
    if (preg_match('#^/[A-Za-z0-9_./?#=&%-]{0,240}$#', $link)) {
        return $link;
    }
    return '';
}

function website_delete_file(?string $path): void
{
    $rel = ltrim(str_replace(['\\', '/'], DIRECTORY_SEPARATOR, (string) $path), DIRECTORY_SEPARATOR);
    if ($rel === '' || !str_starts_with($rel, 'uploads' . DIRECTORY_SEPARATOR . 'website' . DIRECTORY_SEPARATOR)) {
        return;
    }
    $full = BASE_PATH . DIRECTORY_SEPARATOR . $rel;
    if (is_file($full)) {
        @unlink($full);
    }
}

function website_asset_url(?string $path): ?string
{
    $rel = ltrim(str_replace('\\', '/', (string) $path), '/');
    if ($rel === '') {
        return null;
    }
    $full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    return is_file($full) ? '../' . $rel : null;
}

/** Image URL from the public site root or a one-level folder such as user/. */
function website_public_asset_url(?string $path): ?string
{
    $rel = ltrim(str_replace('\\', '/', (string) $path), '/');
    if ($rel === '') {
        return null;
    }
    $full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (!is_file($full)) {
        return null;
    }
    $scriptDir = realpath(dirname((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));
    $base = realpath(BASE_PATH);
    $prefix = ($scriptDir && $base && strcasecmp($scriptDir, $base) !== 0) ? '../' : '';
    return $prefix . $rel;
}

/** @return list<string> Active popup image URLs, oldest first. */
function website_active_popup_urls(PDO $pdo): array
{
    website_ensure_tables($pdo);
    $urls = [];
    try {
        $rows = $pdo->query("SELECT image_path FROM website_popups WHERE status = 'active' AND image_path <> '' ORDER BY id ASC")->fetchAll();
    } catch (Throwable $e) {
        return [];
    }
    foreach ($rows as $row) {
        $url = website_public_asset_url((string) ($row['image_path'] ?? ''));
        if ($url !== null) {
            $urls[] = $url;
        }
    }
    return $urls;
}

/** Show every active popup, one after another. Close or Next advances. */
function website_render_popup_sequence(PDO $pdo): void
{
    $urls = website_active_popup_urls($pdo);
    if (!$urls) {
        return;
    }
    $json = json_encode(array_values($urls), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    if ($json === false) {
        return;
    }
    ?>
    <div class="site-pop" id="sitePop" hidden data-urls="<?= e($json) ?>">
        <div class="site-pop-backdrop" data-pop-next></div>
        <div class="site-pop-dialog" role="dialog" aria-modal="true" aria-label="Announcement">
            <button type="button" class="site-pop-x" data-pop-next aria-label="Close">×</button>
            <img src="" alt="">
            <div class="site-pop-bar">
                <span data-pop-count></span>
                <button type="button" class="site-pop-next" data-pop-next data-pop-label>Next</button>
            </div>
        </div>
    </div>
    <style>
    .site-pop { position: fixed; inset: 0; z-index: 80; display: grid; place-items: center; padding: 1.25rem; }
    .site-pop[hidden] { display: none !important; }
    .site-pop-backdrop { position: absolute; inset: 0; background: rgba(8, 16, 24, 0.72); }
    .site-pop-dialog { position: relative; z-index: 1; width: max-content; max-width: calc(100vw - 2rem); height: auto; padding: 0; overflow: hidden; border-radius: 18px; background: transparent; box-shadow: 0 24px 60px rgba(0, 0, 0, 0.28); }
    .site-pop-dialog img { display: block; width: auto; height: auto; max-width: calc(100vw - 2rem); max-height: 86vh; object-fit: contain; border-radius: 18px; background: transparent; }
    .site-pop-x { position: absolute; top: 0.75rem; right: 0.75rem; z-index: 2; width: 36px; height: 36px; border: 0; border-radius: 999px; background: rgba(8, 16, 24, 0.72); color: #fff; font-size: 1.35rem; line-height: 1; cursor: pointer; }
    .site-pop-bar { position: absolute; left: 0; right: 0; bottom: 0; z-index: 2; display: flex; align-items: center; justify-content: space-between; gap: 0.75rem; padding: 0.85rem 0.9rem; background: linear-gradient(180deg, transparent, rgba(8, 16, 24, 0.72)); }
    .site-pop-bar span { font-size: 0.82rem; font-weight: 700; color: #fff; }
    .site-pop-next { border: 0; border-radius: 999px; padding: 0.5rem 1rem; background: #fff; color: #0f172a; font-weight: 700; cursor: pointer; }
    </style>
    <script>
    (function () {
        var root = document.getElementById('sitePop');
        if (!root) return;
        var urls = [];
        try { urls = JSON.parse(root.getAttribute('data-urls') || '[]'); } catch (e) { urls = []; }
        if (!urls.length) return;
        var img = root.querySelector('img');
        var count = root.querySelector('[data-pop-count]');
        var label = root.querySelector('[data-pop-label]');
        var i = 0;
        function show() {
            if (i >= urls.length) {
                root.hidden = true;
                return;
            }
            img.src = urls[i];
            if (count) count.textContent = (i + 1) + ' / ' + urls.length;
            if (label) label.textContent = (i === urls.length - 1) ? 'Close' : 'Next';
            root.hidden = false;
        }
        root.querySelectorAll('[data-pop-next]').forEach(function (el) {
            el.addEventListener('click', function () {
                i += 1;
                show();
            });
        });
        document.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape' && !root.hidden) {
                i += 1;
                show();
            }
        });
        show();
    })();
    </script>
    <?php
}

/** @return array{ok:bool,error:?string,path:?string} */
function website_store_image(array $file, string $folder): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'error' => null, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Image upload failed.', 'path' => null];
    }
    if (($file['size'] ?? 0) > 3 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image must be under 3MB.', 'path' => null];
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($allowed[$mime]) || @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'Image must be JPG, PNG or WebP.', 'path' => null];
    }
    $dir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'website' . DIRECTORY_SEPARATOR . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'path' => null];
    }
    $name = $folder . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        return ['ok' => false, 'error' => 'Could not save image.', 'path' => null];
    }
    return ['ok' => true, 'error' => null, 'path' => 'uploads/website/' . $folder . '/' . $name];
}

/** @return array{ok:bool,error:?string,path:?string} */
function website_store_pdf(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => true, 'error' => null, 'path' => null];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'PDF upload failed.', 'path' => null];
    }
    if (($file['size'] ?? 0) > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'PDF must be under 8MB.', 'path' => null];
    }
    $head = (string) file_get_contents((string) $file['tmp_name'], false, null, 0, 5);
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!str_starts_with($head, '%PDF') || !in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
        return ['ok' => false, 'error' => 'Document must be a PDF file.', 'path' => null];
    }
    $dir = BASE_PATH . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'website' . DIRECTORY_SEPARATOR . 'legal';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'path' => null];
    }
    $name = 'legal_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.pdf';
    if (!move_uploaded_file($file['tmp_name'], $dir . DIRECTORY_SEPARATOR . $name)) {
        return ['ok' => false, 'error' => 'Could not save PDF.', 'path' => null];
    }
    return ['ok' => true, 'error' => null, 'path' => 'uploads/website/legal/' . $name];
}

/** Preview + choose-file box used by the website admin pages. */
function website_upload_field(array $cfg): void
{
    $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($cfg['id'] ?? 'webFile')) ?: 'webFile';
    $name = (string) ($cfg['name'] ?? 'image');
    $accept = (string) ($cfg['accept'] ?? 'image/jpeg,image/png,image/webp');
    $required = !empty($cfg['required']);
    $heading = (string) ($cfg['heading'] ?? 'Image');
    $label = (string) ($cfg['label'] ?? $heading);
    $hint = (string) ($cfg['hint'] ?? 'JPG, PNG or WebP · max 3MB');
    $pick = (string) ($cfg['pick'] ?? 'Choose image');
    $kind = ($cfg['kind'] ?? 'image') === 'pdf' ? 'pdf' : 'image';
    $url = (string) ($cfg['url'] ?? '');
    $filename = (string) ($cfg['filename'] ?? '');
    if ($filename === '' && $url !== '') {
        $filename = basename(parse_url($url, PHP_URL_PATH) ?: $url);
    }
    $filled = $filename !== '';
    $tag = (string) ($cfg['tag'] ?? ($required ? 'Required' : 'Optional'));
    $tagClass = $required ? 'su-upload__req' : 'su-upload__opt';
    ?>
    <div class="form-group" style="grid-column:1/-1">
        <div class="su-upload<?= $filled ? ' is-filled' : '' ?>" data-web-upload data-web-kind="<?= e($kind) ?>">
            <div class="su-upload__head">
                <span class="su-upload__badge" aria-hidden="true">
                    <?php if ($kind === 'pdf'): ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>
                    <?php else: ?>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                    <?php endif; ?>
                </span>
                <h3 class="su-upload__title"><?= e($heading) ?></h3>
            </div>
            <div class="su-upload__card">
                <div class="su-upload__topline">
                    <span class="su-upload__label"><?= e($label) ?></span>
                    <span class="<?= e($tagClass) ?>"><?= e($tag) ?></span>
                </div>
                <div class="su-upload__row">
                    <div class="su-upload__preview" data-web-preview>
                        <?php if ($kind === 'image' && $url !== ''): ?>
                            <img src="<?= e($url) ?>" alt="" data-web-thumb>
                        <?php else: ?>
                            <span class="su-upload__ph" data-web-empty aria-hidden="true">
                                <?php if ($kind === 'pdf'): ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><path d="M14 2v6h6"/></svg>
                                <?php else: ?>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                                <?php endif; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="su-upload__side">
                        <label class="su-upload__pick" for="<?= e($id) ?>" data-web-drop>
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 16l-4-4-4 4"/><path d="M12 12v9"/><path d="M20.39 18.39A5 5 0 0018 9h-1.26A8 8 0 103 16.3"/></svg>
                            <span><?= e($pick) ?></span>
                        </label>
                        <input type="file" name="<?= e($name) ?>" id="<?= e($id) ?>" accept="<?= e($accept) ?>" <?= $required ? 'required' : '' ?> style="position:absolute;width:1px;height:1px;opacity:0;overflow:hidden;clip:rect(0,0,0,0)">
                        <p class="su-upload__file" data-web-name><?= $filled ? e($filename) : 'No file selected' ?></p>
                        <p class="su-upload__hint"><?= e($hint) ?></p>
                        <?php if ($kind === 'pdf' && $url !== ''): ?>
                            <p class="su-upload__hint"><a href="<?= e($url) ?>" target="_blank" rel="noopener">View current PDF</a></p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}
