<?php

declare(strict_types=1);

function headTeacherSignatureSrc(): string
{
    $file = dirname(__DIR__) . '/bmlhs/image/head_signature.png';
    $raw = is_file($file) ? @file_get_contents($file) : false;

    return $raw === false || $raw === '' ? '' : 'data:image/png;base64,' . base64_encode($raw);
}

/** Signature slot above the signature line; shows the signature image when the file exists. */
function headTeacherSignatureHtml(float $heightMm = 12.0): string
{
    $file = dirname(__DIR__) . '/bmlhs/image/head_signature.png';
    $raw = is_file($file) ? @file_get_contents($file) : false;
    $box = 'padding-top:5mm;height:' . $heightMm . 'mm;text-align:center;';
    if ($raw === false || $raw === '') {
        return '<div style="' . $box . '"></div>';
    }

    return '<div style="' . $box . '"><img src="data:image/png;base64,' . base64_encode($raw)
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
