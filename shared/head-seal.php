<?php

declare(strict_types=1);

/** Path of the uploaded signature image (any common image extension), or '' when missing. */
function headTeacherSignatureFile(): string
{
    foreach (['png', 'jpg', 'jpeg', 'webp', 'gif', 'PNG', 'JPG', 'JPEG'] as $ext) {
        $file = dirname(__DIR__) . '/bmlhs/image/head_signature.' . $ext;
        if (is_file($file)) {
            return $file;
        }
    }

    return '';
}

function headTeacherSignatureSrc(): string
{
    $file = headTeacherSignatureFile();
    $raw = $file !== '' ? @file_get_contents($file) : false;
    if ($raw === false || $raw === '') {
        return '';
    }
    $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif'][strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'image/png';

    return 'data:' . $mime . ';base64,' . base64_encode($raw);
}

/** Signature slot above the signature line; shows the signature image when the file exists. */
function headTeacherSignatureHtml(float $heightMm = 12.0): string
{
    $src = headTeacherSignatureSrc();
    $box = 'padding-top:5mm;height:' . $heightMm . 'mm;text-align:center;';
    if ($src === '') {
        return '<div style="' . $box . '"></div>';
    }

    return '<div style="' . $box . '"><img src="' . $src
        . '" alt="" style="height:' . $heightMm . 'mm;max-width:34mm;"></div>';
}

/** Blue text seal shown below the signature line, same look as the public admission preview. */
function headTeacherSealHtml(): string
{
    $line = static fn(string $t): string => '<span style="display:block;font-size:8.5px;font-weight:700;">' . $t . '</span>';

    return '<div style="color:#1a1a8c;line-height:1.3;font-weight:700;text-align:center;padding-top:1mm;'
        . 'print-color-adjust:exact;-webkit-print-color-adjust:exact;">'
        . '<strong style="display:block;font-size:11px;font-weight:800;">মোঃ সিরাজাম মুনির</strong>'
        . $line('প্রধান শিক্ষক (ইনডেক্স নং:-২৬৮২৫২)')
        . $line('ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়')
        . $line('সদর, লক্ষ্মীপুর।')
        . $line('মোবাইল নং:-০১৮১৮-২২৮৭১৪')
        . '</div>';
}
