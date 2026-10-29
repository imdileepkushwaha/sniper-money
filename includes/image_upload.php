<?php
/**
 * Shared product / catalog image upload: 10 MB max, then resize + compress on disk.
 */

const IMAGE_UPLOAD_MAX_BYTES = 10485760; // 10 MB
const IMAGE_UPLOAD_MAX_SIDE = 1600;
const IMAGE_UPLOAD_JPEG_QUALITY = 82;

function image_ini_to_bytes(string $value): int
{
    $value = trim($value);
    if ($value === '' || $value === '-1') {
        return 0;
    }
    $unit = strtolower(substr($value, -1));
    $num = (float) $value;
    return (int) match ($unit) {
        'g' => $num * 1073741824,
        'm' => $num * 1048576,
        'k' => $num * 1024,
        default => $num,
    };
}

function image_upload_max_bytes(): int
{
    $limits = [IMAGE_UPLOAD_MAX_BYTES];
    foreach (['upload_max_filesize', 'post_max_size'] as $key) {
        $bytes = image_ini_to_bytes((string) ini_get($key));
        if ($bytes > 0) {
            $limits[] = $bytes;
        }
    }
    return min($limits);
}

function image_upload_max_label(): string
{
    $mb = max(1, (int) floor(image_upload_max_bytes() / 1048576));
    return $mb . ' MB';
}

function image_upload_error_text(int $code): string
{
    $max = image_upload_max_label();
    return match ($code) {
        UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image is larger than ' . $max . '.',
        UPLOAD_ERR_PARTIAL => 'Image upload was interrupted. Try again.',
        UPLOAD_ERR_NO_TMP_DIR => 'Server temp folder is missing.',
        UPLOAD_ERR_CANT_WRITE => 'Could not write the uploaded image.',
        UPLOAD_ERR_EXTENSION => 'Upload was blocked by the server.',
        default => 'Image upload failed. Try another file.',
    };
}

/**
 * Store an uploaded image after compressing it.
 * @return array{ok:bool,error:?string,path:?string}
 */
function image_store_compressed(array $file, string $relativeDir, string $prefix): array
{
    $err = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_NO_FILE || ($file['name'] ?? '') === '') {
        return ['ok' => true, 'error' => null, 'path' => null];
    }
    if ($err !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => image_upload_error_text($err), 'path' => null];
    }

    $tmp = (string) ($file['tmp_name'] ?? '');
    $size = (int) ($file['size'] ?? 0);
    $max = image_upload_max_bytes();
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Image upload failed. Try again.', 'path' => null];
    }
    if ($size <= 0) {
        return ['ok' => false, 'error' => 'Selected image is empty.', 'path' => null];
    }
    if ($size > $max) {
        return ['ok' => false, 'error' => 'Image must be under ' . image_upload_max_label() . '.', 'path' => null];
    }

    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    $heic = in_array($mime, ['image/heic', 'image/heif', 'image/heic-sequence'], true);
    if ($heic) {
        return ['ok' => false, 'error' => 'HEIC / iPhone format is not supported. Save as JPG or PNG first.', 'path' => null];
    }

    $allowed = [
        'image/jpeg' => true,
        'image/png' => true,
        'image/webp' => true,
        'image/gif' => true,
    ];
    $info = @getimagesize($tmp);
    if (!isset($allowed[$mime]) || $info === false) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, WebP or GIF images are allowed.', 'path' => null];
    }

    $dir = BASE_PATH . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, trim($relativeDir, '/\\'));
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['ok' => false, 'error' => 'Could not create upload folder.', 'path' => null];
    }

    $name = $prefix . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(3)) . '.jpg';
    $dest = $dir . DIRECTORY_SEPARATOR . $name;
    $webPath = trim(str_replace('\\', '/', $relativeDir), '/') . '/' . $name;

    if (!image_compress_to_jpeg($tmp, $mime, $dest)) {
        return ['ok' => false, 'error' => 'Could not process this image. Try a different JPG or PNG.', 'path' => null];
    }

    return ['ok' => true, 'error' => null, 'path' => $webPath];
}

function image_compress_to_jpeg(string $src, string $mime, string $dest): bool
{
    if (!extension_loaded('gd')) {
        return false;
    }

    $im = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($src),
        'image/png' => @imagecreatefrompng($src),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
        'image/gif' => @imagecreatefromgif($src),
        default => false,
    };
    if (!$im) {
        return false;
    }

    $im = image_fix_orientation($im, $src);
    $im = image_fit_max_side($im, IMAGE_UPLOAD_MAX_SIDE);
    $w = imagesx($im);
    $h = imagesy($im);

    $canvas = imagecreatetruecolor($w, $h);
    if (!$canvas) {
        imagedestroy($im);
        return false;
    }
    $white = imagecolorallocate($canvas, 255, 255, 255);
    imagefilledrectangle($canvas, 0, 0, $w, $h, $white);
    imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h);
    imagedestroy($im);

    imageinterlace($canvas, true);
    $ok = imagejpeg($canvas, $dest, IMAGE_UPLOAD_JPEG_QUALITY);
    imagedestroy($canvas);
    if (!$ok || !is_file($dest)) {
        return false;
    }
    @chmod($dest, 0644);
    return true;
}

function image_fix_orientation($im, string $src)
{
    if (!function_exists('exif_read_data')) {
        return $im;
    }
    $exif = @exif_read_data($src);
    $ori = (int) ($exif['Orientation'] ?? 1);
    $rotated = match ($ori) {
        3 => imagerotate($im, 180, 0),
        6 => imagerotate($im, -90, 0),
        8 => imagerotate($im, 90, 0),
        default => false,
    };
    if ($rotated) {
        imagedestroy($im);
        return $rotated;
    }
    return $im;
}

function image_fit_max_side($im, int $max)
{
    $w = imagesx($im);
    $h = imagesy($im);
    if ($w <= $max && $h <= $max) {
        return $im;
    }
    $scale = $max / max($w, $h);
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    if (!$out) {
        return $im;
    }
    imagecopyresampled($out, $im, 0, 0, 0, 0, $nw, $nh, $w, $h);
    imagedestroy($im);
    return $out;
}

function image_delete_stored(?string $path): void
{
    if ($path === null || $path === '') {
        return;
    }
    $rel = ltrim(str_replace('\\', '/', $path), '/');
    if (!str_starts_with($rel, 'uploads/')) {
        return;
    }
    $full = BASE_PATH . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel);
    if (is_file($full)) {
        @unlink($full);
    }
}
