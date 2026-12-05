<?php

declare(strict_types=1);

const HEAD_TEACHER_ASSETS = ['signature' => 'head_signature', 'seal' => 'head_seal'];

/** Path of an uploaded head-teacher image ("signature" or "seal"), or '' when missing. */
function headTeacherAssetFile(string $kind): string
{
    $base = HEAD_TEACHER_ASSETS[$kind] ?? '';
    foreach (['png', 'jpg', 'jpeg', 'webp', 'gif', 'PNG', 'JPG', 'JPEG'] as $ext) {
        $file = dirname(__DIR__) . '/bmlhs/image/' . $base . '.' . $ext;
        if ($base !== '' && is_file($file)) {
            return $file;
        }
    }

    return '';
}

function headTeacherAssetSrc(string $kind): string
{
    $file = headTeacherAssetFile($kind);
    $raw = $file !== '' ? @file_get_contents($file) : false;
    if ($raw === false || $raw === '') {
        return '';
    }
    $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'][strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'image/png';

    return 'data:' . $mime . ';base64,' . base64_encode($raw);
}

function headTeacherSignatureSrc(): string
{
    return headTeacherAssetSrc('signature');
}

function headTeacherSealImageSrc(): string
{
    return headTeacherAssetSrc('seal');
}

function headTeacherDeleteAsset(string $kind): void
{
    $base = HEAD_TEACHER_ASSETS[$kind] ?? '';
    foreach (['png', 'jpg', 'jpeg', 'webp', 'gif', 'PNG', 'JPG', 'JPEG'] as $ext) {
        $file = dirname(__DIR__) . '/bmlhs/image/' . $base . '.' . $ext;
        if ($base !== '' && is_file($file)) {
            @unlink($file);
        }
    }
}

/** Saves the uploaded image from $_FILES[$field] as a transparent-friendly PNG. Returns false when nothing was uploaded. */
function headTeacherStoreAsset(string $kind, string $field): bool
{
    $base = HEAD_TEACHER_ASSETS[$kind] ?? '';
    $file = $_FILES[$field] ?? null;
    if ($base === '' || !is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return false;
    }
    if ((int) $file['error'] !== UPLOAD_ERR_OK || (int) $file['size'] > 3 * 1024 * 1024) {
        throw new RuntimeException('Image upload failed or is larger than 3 MB.');
    }
    $tmp = (string) $file['tmp_name'];
    $info = @getimagesize($tmp);
    if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        throw new RuntimeException('Please upload a PNG, JPG, WEBP or GIF image.');
    }
    $directory = dirname(__DIR__) . '/bmlhs/image';
    if (!is_dir($directory) || !is_writable($directory)) {
        throw new RuntimeException('The image folder is not writable.');
    }
    $target = $directory . '/' . $base . '.png';
    $saved = false;
    if (function_exists('imagecreatefromstring') && function_exists('imagepng')) {
        $source = @imagecreatefromstring((string) file_get_contents($tmp));
        if ($source !== false) {
            $width = imagesx($source);
            $height = imagesy($source);
            $scale = min(1.0, 800 / max(1, $width));
            $newWidth = max(1, (int) round($width * $scale));
            $newHeight = max(1, (int) round($height * $scale));
            $canvas = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, 127));
            imagecopyresampled($canvas, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            $saved = imagepng($canvas, $target . '.tmp');
            if ($saved) {
                headTeacherDeleteAsset($kind);
                $saved = rename($target . '.tmp', $target);
            }
        }
    } elseif ($info[2] === IMAGETYPE_PNG) {
        headTeacherDeleteAsset($kind);
        $saved = saveUploadedTempFile($tmp, $target);
    } else {
        throw new RuntimeException('This server can only accept PNG images.');
    }
    if (!$saved) {
        throw new RuntimeException('Unable to save the image.');
    }

    return true;
}

/** Signature slot above the signature line; shows the signature image when the file exists. */
function headTeacherSignatureHtml(float $heightMm = 12.0, float $topPadMm = 5.0): string
{
    $src = headTeacherSignatureSrc();
    $box = 'box-sizing:content-box;padding-top:' . $topPadMm . 'mm;height:' . $heightMm . 'mm;line-height:0;text-align:center;overflow:hidden;';
    if ($src === '') {
        return '<div data-head-seal="1" style="' . $box . '"></div>';
    }

    return '<div data-head-seal="1" style="' . $box . '"><img src="' . $src
        . '" alt="" style="height:' . $heightMm . 'mm;max-width:34mm;vertical-align:bottom;"></div>';
}

/** Blue text seal shown below the signature line, same look as the public admission preview. */
function headTeacherSealHtml(): string
{
    $sealSrc = headTeacherSealImageSrc();
    if ($sealSrc !== '') {
        return '<div data-head-seal="1" style="text-align:center;padding-top:1mm;"><img src="' . $sealSrc . '" alt="" style="max-width:48mm;max-height:24mm;"></div>';
    }

    $line = static fn(string $t): string => '<span style="display:block;font-size:8.5px;font-weight:700;">' . $t . '</span>';

    return '<div data-head-seal="1" style="color:#1a1a8c;line-height:1.3;font-weight:700;text-align:center;padding-top:1mm;'
        . 'print-color-adjust:exact;-webkit-print-color-adjust:exact;">'
        . '<strong style="display:block;font-size:11px;font-weight:800;">মোঃ সিরাজাম মুনির</strong>'
        . $line('প্রধান শিক্ষক (ইনডেক্স নং:-২৬৮২৫২)')
        . $line('ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়')
        . $line('সদর, লক্ষ্মীপুর।')
        . $line('মোবাইল নং:-০১৮১৮-২২৮৭১৪')
        . '</div>';
}

/**
 * Hides the seal and signature when they would not fit on the printed page.
 * Sheets opt in with data-seal-page (usable height in mm) and optionally data-seal-single.
 */
function headTeacherSealFitScript(): string
{
    static $done = false;
    if ($done) {
        return '';
    }
    $done = true;

    return <<<'HTML'
<script>
(function () {
  var mm = function (v) { return v * 96 / 25.4; };
  function fit() {
    document.querySelectorAll('[data-seal-page]').forEach(function (sheet) {
      var parts = sheet.querySelectorAll('[data-head-seal]');
      if (!parts.length) { return; }
      parts.forEach(function (p) { p.style.display = ''; });
      if (window.matchMedia('(max-width: 800px)').matches) { return; }
      var pageH = mm(parseFloat(sheet.getAttribute('data-seal-page')));
      var single = sheet.hasAttribute('data-seal-single');
      var top = sheet.getBoundingClientRect().top;
      var over = false;
      parts.forEach(function (p) {
        var r = p.getBoundingClientRect();
        if (r.height <= 0) { return; }
        var t = r.top - top, b = r.bottom - top;
        if (single ? b > pageH : Math.floor(t / pageH) !== Math.floor((b - 1) / pageH)) { over = true; }
      });
      if (over) { parts.forEach(function (p) { p.style.display = 'none'; }); }
    });
  }
  window.addEventListener('load', fit);
  window.addEventListener('beforeprint', fit);
})();
</script>
HTML;
}
