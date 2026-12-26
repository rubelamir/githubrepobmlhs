<?php
declare(strict_types=1);

/**
 * Shared marksheet sheet styles used by mPDF and browser Print.
 * Keep browser print and PDF download visually identical.
 */
function marksheetSheetCss(): string
{
    return <<<'CSS'
body { font-family: hindsiliguri, "Hind Siliguri", "Noto Sans Bengali", sans-serif; color: #17231c; font-size: 10.5pt; }
.bn-num { font-family: notosansbengali, "Noto Sans Bengali", sans-serif; }
.school-marksheet { width: auto; margin: 0; padding: 2.6mm; border: .4mm solid #1a4d3e; color: #17231c; background-color: #fff; }
.marksheet-pdf-header { width: 100%; border-collapse: collapse; border-bottom: .4mm solid #1a4d3e; margin: 0 0 1.2mm; }
.marksheet-pdf-header td { vertical-align: middle; padding: 0 0 1.2mm; }
.marksheet-pdf-logo { width: 17mm; text-align: center; }
.marksheet-pdf-qr { width: 17mm; text-align: center; }
.marksheet-pdf-photo { width: 18mm; text-align: center; padding: 0 1mm 1.2mm !important; }
.marksheet-pdf-logo img { width: 13mm; height: 13mm; }
.marksheet-pdf-qr img { width: 13mm; height: 13mm; }
.marksheet-pdf-photo img { width: 16mm; height: 20mm; border: .25mm solid #c9d9d1; }
.marksheet-pdf-school { text-align: center; }
.marksheet-pdf-school h1 { font-size: 15pt; margin: 0 0 .25mm; color: #0f2f26; line-height: 1.2; }
.marksheet-pdf-school p { font-size: 8.5pt; margin: 0; color: #5a6f66; line-height: 1.25; }
.marksheet-school-address.is-plain,
.marksheet-school-meta.is-en { display: none; }
.school-marksheet-title { text-align: left; padding: 1.3mm 2mm; margin: 0 0 1.2mm; border: .25mm solid #c9d9d1; border-left: .9mm solid #1a4d3e; background-color: #eef4f1; }
.school-marksheet-title h2 { font-size: 12pt; margin: 0; color: #0f2f26; line-height: 1.2; }
.school-marksheet-title span { display: block; margin-top: .25mm; font-size: 9pt; color: #5a6f66; font-weight: bold; line-height: 1.2; }
.marksheet-pdf-meta { width: 100%; margin: 0 0 1.2mm; border-collapse: collapse; border: .25mm solid #d2e0d8; background-color: #f8fbf9; }
.marksheet-pdf-meta > tbody > tr > td { padding: .7mm; vertical-align: top; }
.marksheet-pdf-meta-nest { padding: .25mm .85mm !important; }
.marksheet-pdf-meta-row { width: 100%; border-collapse: separate; border-spacing: .5mm; }
.marksheet-pdf-meta-row td { padding: .55mm .9mm; vertical-align: top; border: .2mm solid #e0ebe5; background-color: #fff; line-height: 1.2; }
.marksheet-pdf-meta-row.is-placement td { width: 25%; }
.marksheet-pdf-meta-row.is-records .is-reg { width: 58%; }
.marksheet-pdf-meta-row.is-records .is-stipend { width: 42%; }
.marksheet-pdf-meta-row.is-names td { width: 33%; }
.marksheet-pdf-meta-row.is-contact .is-address { width: 78%; }
.marksheet-pdf-meta-row.is-contact .is-mobile { width: 22%; }
.ms-label { margin: 0 0 .45mm; padding: 0; font-size: 7pt; color: #5a6f66; font-weight: bold; line-height: 1.25; }
.ms-value { margin: 0; padding: 0; font-size: 9pt; color: #173c31; font-weight: bold; line-height: 1.3; }
.marksheet-pdf-meta .marksheet-en-name { margin: .35mm 0 0; padding: 0; font-size: 7pt; font-weight: normal; color: #5a6f66; line-height: 1.25; }
.marksheet-pdf-summary { width: 100%; margin: 0 0 1.2mm; border-collapse: collapse; }
.marksheet-pdf-summary td { width: 20%; border: .25mm solid #d2e0d8; padding: .9mm 1.1mm; vertical-align: middle; background-color: #f7faf8; }
.marksheet-pdf-summary .ms-label { margin-bottom: .5mm; }
.marksheet-pdf-summary .ms-value { font-size: 9.5pt; }
.marksheet-pdf-summary .ms-value.is-fail { color: #b42318; }
.marksheet-pdf-summary .ms-value.is-pass { color: #187044; }
.school-marksheet-table { width: 100%; border-collapse: collapse; font-size: 8.5pt; background-color: #fff; }
.school-marksheet-table th, .school-marksheet-table td { border: .25mm solid #d0ddd6; padding: .7mm .95mm; vertical-align: middle; text-align: center; line-height: 1.2; }
.school-marksheet-table tbody td { padding-top: .75mm; padding-bottom: .75mm; }
.school-marksheet-table th:first-child, .school-marksheet-table td:first-child { text-align: left !important; font-weight: bold; }
.school-marksheet-table thead th, .school-marksheet-table tfoot th { background-color: #e4efe9; color: #173c31; font-weight: bold; }
.school-marksheet-table .marksheet-obtained.is-fail,
.school-marksheet-table .marksheet-grade-cell.is-fail,
.school-marksheet-table td.is-fail,
.school-marksheet-table th.is-fail { color: #b42318; font-weight: bold; }
.school-grade-pill.is-screen { display: none; }
.marksheet-pdf-grade-pill { width: 10mm; margin: .2mm auto 0; border-collapse: separate; border-radius: 1.5mm; }
.marksheet-pdf-grade-pill.is-print { display: table; }
.marksheet-pdf-grade-pill td { padding: .4mm; border: 0; border-radius: 1.5mm; text-align: center; font-weight: bold; font-size: 8pt; }
.marksheet-pdf-grade-pill .is-top { background-color: #e8f6ee; color: #1f7a4d; }
.marksheet-pdf-grade-pill .is-pass { background-color: #eef4ff; color: #1849a9; }
.marksheet-pdf-grade-pill .is-fail { background-color: #fde8e6; color: #b42318; }
.school-grade-pill { display: inline-block; min-width: 8mm; padding: .3mm 1.2mm; border-radius: 1.5mm; font-weight: bold; font-size: 8pt; }
.school-grade-pill.is-top { background-color: #e8f6ee; color: #1f7a4d; }
.school-grade-pill.is-pass { background-color: #eef4ff; color: #1849a9; }
.school-grade-pill.is-fail { background-color: #fde8e6; color: #b42318; }
.school-subject-note { display: block; font-size: 6.8pt; color: #8a5b00; line-height: 1.2; font-weight: bold; }
.marksheet-pdf-grade-scale { width: 100%; margin-top: .8mm; border: .25mm solid #d2e0d8; border-collapse: collapse; color: #33443a; font-size: 6.5pt; background-color: #f8fbf9; }
.marksheet-pdf-grade-scale th, .marksheet-pdf-grade-scale td { padding: .65mm .5mm; text-align: center; white-space: nowrap; line-height: 1.2; }
.marksheet-pdf-grade-scale th { color: #0f2f26; font-size: 7pt; }
.school-grade-scale strong { color: #0f2f26; }
.school-marksheet-failed, .school-marksheet-note { margin: .6mm 0 0; font-size: 7.5pt; }
.school-marksheet-failed { color: #b42318; }
.marksheet-head-sign { width: 100%; margin-top: 6mm; border-collapse: collapse; }
.marksheet-head-sign td { width: 50%; text-align: center; vertical-align: bottom; }
.marksheet-head-sign-label { border-top: .3mm solid #1a4d3e; padding-top: .5mm; font-size: 8pt; font-weight: bold; }
.marksheet-head-sign-slot { height: 13mm; }
CSS;
}

/**
 * Exact PDF sheet CSS adapted for a clean browser print document (no site/Bootstrap CSS).
 */
function marksheetPrintDocumentCss(): string
{
    $font400 = publicAbsoluteUrl('fonts/hind-siliguri-400.woff2');
    $font700 = publicAbsoluteUrl('fonts/hind-siliguri-700.woff2');
    $digit400 = publicAbsoluteUrl('fonts/noto-sans-bengali-400.woff2');
    $digit700 = publicAbsoluteUrl('fonts/noto-sans-bengali-700.woff2');
    $sheet = str_replace(
        [
            'font-family: hindsiliguri, "Hind Siliguri", "Noto Sans Bengali", sans-serif;',
            'font-family: notosansbengali, "Noto Sans Bengali", sans-serif;',
        ],
        [
            'font-family: "Marksheet Digits", "Hind Siliguri", "Noto Sans Bengali", sans-serif;',
            'font-family: "Marksheet Digits", "Noto Sans Bengali", sans-serif;',
        ],
        marksheetSheetCss()
    );

    return <<<CSS
@font-face {
  font-family: "Hind Siliguri";
  src: url("{$font400}") format("woff2");
  font-weight: 400;
  font-style: normal;
  font-display: swap;
}
@font-face {
  font-family: "Hind Siliguri";
  src: url("{$font700}") format("woff2");
  font-weight: 700;
  font-style: normal;
  font-display: swap;
}
@font-face {
  font-family: "Marksheet Digits";
  src: url("{$digit400}") format("woff2");
  font-weight: 400;
  font-style: normal;
  font-display: swap;
  unicode-range: U+09E6-09EF, U+09F2-09F3;
}
@font-face {
  font-family: "Marksheet Digits";
  src: url("{$digit700}") format("woff2");
  font-weight: 700;
  font-style: normal;
  font-display: swap;
  unicode-range: U+09E6-09EF, U+09F2-09F3;
}
@font-face {
  font-family: "Noto Sans Bengali";
  src: url("{$digit400}") format("woff2");
  font-weight: 400;
  font-style: normal;
  font-display: swap;
}
@font-face {
  font-family: "Noto Sans Bengali";
  src: url("{$digit700}") format("woff2");
  font-weight: 700;
  font-style: normal;
  font-display: swap;
}
@page {
  size: A4 portrait;
  margin: 8mm;
}
html, body {
  margin: 0;
  padding: 0;
  background: #fff;
  color: #17231c;
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
{$sheet}
.school-marksheet {
  width: 194mm;
  max-width: 194mm;
  box-sizing: border-box;
  break-inside: auto;
  page-break-inside: auto;
}
.school-marksheet .marksheet-pdf-header,
.school-marksheet .marksheet-pdf-header tbody,
.school-marksheet .marksheet-pdf-header tr {
  display: table;
  width: 100%;
}
.school-marksheet .marksheet-pdf-header td {
  display: table-cell;
}
.school-marksheet .marksheet-pdf-summary,
.school-marksheet .marksheet-pdf-summary tbody,
.school-marksheet .marksheet-pdf-summary tr {
  display: table;
  width: 100%;
}
.school-marksheet .marksheet-pdf-summary td {
  display: table-cell;
  width: 20%;
}
.school-marksheet .marksheet-pdf-meta,
.school-marksheet .marksheet-pdf-meta tbody,
.school-marksheet .marksheet-pdf-meta tr,
.school-marksheet .marksheet-pdf-meta-nest,
.school-marksheet .marksheet-pdf-meta-row,
.school-marksheet .marksheet-pdf-meta-row tbody,
.school-marksheet .marksheet-pdf-meta-row tr {
  display: table;
  width: 100%;
}
.school-marksheet .marksheet-pdf-meta-row td,
.school-marksheet .marksheet-pdf-meta-nest td {
  display: table-cell;
}
.school-marksheet .table-responsive,
.school-marksheet-table-wrap {
  overflow: visible;
  width: 100%;
}
.school-marksheet .school-marksheet-table,
.school-marksheet .table.school-marksheet-table {
  display: table;
  width: 100%;
  table-layout: fixed;
  font-size: 8.5pt;
}
.school-marksheet .school-marksheet-table thead,
.school-marksheet .school-marksheet-table tbody,
.school-marksheet .school-marksheet-table tfoot {
  display: table-header-group;
}
.school-marksheet .school-marksheet-table tbody {
  display: table-row-group;
}
.school-marksheet .school-marksheet-table tfoot {
  display: table-footer-group;
}
.school-marksheet .school-marksheet-table tr {
  display: table-row;
  break-inside: avoid;
  page-break-inside: avoid;
}
.school-marksheet .school-marksheet-table th,
.school-marksheet .school-marksheet-table td {
  display: table-cell;
  overflow-wrap: anywhere;
  word-break: normal;
  white-space: normal;
  vertical-align: middle;
}
.school-marksheet .marksheet-pdf-grade-scale,
.school-marksheet .marksheet-pdf-grade-scale tbody,
.school-marksheet .marksheet-pdf-grade-scale tr {
  display: table;
  width: 100%;
}
.school-marksheet .marksheet-pdf-grade-scale th,
.school-marksheet .marksheet-pdf-grade-scale td {
  display: table-cell;
  white-space: nowrap;
}
.school-marksheet .marksheet-head-sign,
.school-marksheet .marksheet-head-sign tbody,
.school-marksheet .marksheet-head-sign tr {
  display: table;
  width: 100%;
}
.school-marksheet .marksheet-head-sign td {
  display: table-cell;
  width: 50%;
}
.table { width: 100%; margin-bottom: 0; border-collapse: collapse; caption-side: bottom; }
.table-responsive { display: block; width: 100%; overflow: visible; }
.mb-0 { margin-bottom: 0 !important; }
.text-end { text-align: right !important; }
.school-marksheet img { max-width: none; }
CSS;
}

/**
 * @deprecated Kept as alias for older tests/callers; clean print uses marksheetPrintDocumentCss().
 */
function marksheetBrowserPrintCss(): string
{
    return marksheetPrintDocumentCss();
}
