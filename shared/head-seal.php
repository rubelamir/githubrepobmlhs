<?php

declare(strict_types=1);

/** Height-reserving signature slot above the signature line; shows the signature image when the file exists. */
function headTeacherSignatureHtml(float $heightMm = 10.0): string
{
    $file = dirname(__DIR__) . '/bmlhs/image/head_signature.png';
    $raw = is_file($file) ? @file_get_contents($file) : false;
    $box = 'height:' . $heightMm . 'mm;text-align:center;print-color-adjust:exact;-webkit-print-color-adjust:exact;';
    if ($raw === false || $raw === '') {
        return '<div style="' . $box . '"></div>';
    }

    return '<div style="' . $box . '"><img src="data:image/png;base64,' . base64_encode($raw)
        . '" alt="" style="height:' . $heightMm . 'mm;max-width:40mm;"></div>';
}

/** Blue text seal shown below the signature line. */
function headTeacherSealHtml(bool $compact = false): string
{
    $color = 'color:#1a1a8c;font-weight:700;line-height:1.3;text-align:center;';
    $lines = [
        '<strong style="display:block;font-size:1.1em;font-weight:800;">মোঃ সিরাজাম মুনির</strong>',
        '<span style="display:block;font-size:.85em;">প্রধান শিক্ষক (ইনডেক্স নং:-২৬৮২৫২)</span>',
        '<span style="display:block;font-size:.85em;">ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়</span>',
    ];
    if (!$compact) {
        $lines[] = '<span style="display:block;font-size:.85em;">সদর, লক্ষ্মীপুর।</span>';
        $lines[] = '<span style="display:block;font-size:.85em;">মোবাইল নং:-০১৮১৮-২২৮৭১৪</span>';
    }

    return '<div style="' . $color . '">' . implode('', $lines) . '</div>';
}
