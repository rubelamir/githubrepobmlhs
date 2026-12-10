<?php
declare(strict_types=1);

/**
 * Shared marksheet sheet styles used by mPDF and browser Print.
 * Keep browser print and PDF download visually identical.
 */
function marksheetSheetCss(): string
{
    return <<<'CSS'
body { font-family: hindsiliguri, "Hind Siliguri", "Noto Sans Bengali", sans-serif; color: #17231c; font-size: 8pt; }
.school-marksheet { width: auto; margin: 0; padding: 2.8mm; border: .4mm solid #1a4d3e; color: #17231c; background-color: #fff; }
.marksheet-pdf-header { width: 100%; border-collapse: collapse; border-bottom: .4mm solid #1a4d3e; margin: 0 0 1.4mm; }
.marksheet-pdf-header td { vertical-align: middle; padding: 0 0 1.4mm; }
.marksheet-pdf-logo, .marksheet-pdf-qr { width: 17mm; text-align: center; }
.marksheet-pdf-logo img { width: 13mm; height: 13mm; }
.marksheet-pdf-qr img { width: 13mm; height: 13mm; }
.marksheet-pdf-school { text-align: center; }
.marksheet-pdf-school h1 { font-size: 12.5pt; margin: 0 0 .3mm; color: #0f2f26; }
.marksheet-pdf-school p { font-size: 6.3pt; margin: 0; color: #5a6f66; }
.school-marksheet-title { text-align: left; padding: 1.3mm 1.8mm; margin: 0 0 1.4mm; border: .25mm solid #c9d9d1; border-left: .9mm solid #1a4d3e; background-color: #eef4f1; }
.school-marksheet-title h2 { font-size: 9.3pt; margin: 0; color: #0f2f26; }
.school-marksheet-title span { display: block; margin-top: .25mm; font-size: 6.8pt; color: #5a6f66; font-weight: bold; }
.marksheet-pdf-meta { width: 100%; margin: 0 0 1.4mm; border-collapse: collapse; border: .25mm solid #d2e0d8; background-color: #f8fbf9; }
.marksheet-pdf-meta > tbody > tr > td { padding: 1mm; vertical-align: top; }
.marksheet-pdf-meta .marksheet-pdf-photo { width: 16mm; padding: 1mm 1.5mm 1mm 1mm; }
.marksheet-pdf-photo img { width: 16mm; height: 20mm; border: .25mm solid #c9d9d1; }
.marksheet-pdf-meta-nest { padding: .3mm 1mm .3mm 0 !important; }
.marksheet-pdf-meta-row { width: 100%; border-collapse: separate; border-spacing: .6mm; }
.marksheet-pdf-meta-row td { padding: .55mm .8mm; vertical-align: top; border: .2mm solid #e0ebe5; background-color: #fff; line-height: 1.15; }
.marksheet-pdf-meta-row.is-placement td { width: 25%; }
.marksheet-pdf-meta-row.is-names td { width: 33%; }
.marksheet-pdf-meta-row.is-contact .is-address { width: 78%; }
.marksheet-pdf-meta-row.is-contact .is-mobile { width: 22%; }
.ms-label { display: block; font-size: 5.4pt; color: #5a6f66; font-weight: bold; }
.ms-value { display: block; font-size: 6.5pt; color: #173c31; font-weight: bold; }
.marksheet-pdf-meta .marksheet-en-name { display: block; margin-top: .1mm; font-size: 5.5pt; font-weight: normal; color: #5a6f66; line-height: 1.15; }
.marksheet-pdf-summary { width: 100%; margin: 0 0 1.4mm; border-collapse: collapse; }
.marksheet-pdf-summary td { width: 20%; border: .25mm solid #d2e0d8; padding: .9mm 1mm; vertical-align: middle; background-color: #f7faf8; }
.marksheet-pdf-summary span { display: block; font-size: 5.5pt; color: #5a6f66; }
.marksheet-pdf-summary strong { font-size: 7pt; color: #173c31; }
.marksheet-pdf-summary strong.is-fail { color: #b42318; }
.marksheet-pdf-summary strong.is-pass { color: #187044; }
.school-marksheet-table { width: 100%; border-collapse: collapse; font-size: 6.4pt; background-color: #fff; }
.school-marksheet-table th, .school-marksheet-table td { border: .25mm solid #d0ddd6; padding: .65mm .8mm; vertical-align: middle; text-align: center; }
.school-marksheet-table tbody td { padding-top: .75mm; padding-bottom: .75mm; }
.school-marksheet-table th:first-child, .school-marksheet-table td:first-child { text-align: left; font-weight: bold; }
.school-marksheet-table thead th, .school-marksheet-table tfoot th { background-color: #e4efe9; color: #173c31; font-weight: bold; }
.marksheet-pdf-grade-pill { width: 9mm; margin: 0 auto; border-collapse: separate; border-radius: 1.5mm; }
.marksheet-pdf-grade-pill td { padding: .35mm; border: 0; border-radius: 1.5mm; text-align: center; font-weight: bold; }
.marksheet-pdf-grade-pill .is-top { background-color: #e8f6ee; color: #1f7a4d; }
.marksheet-pdf-grade-pill .is-pass { background-color: #eef4ff; color: #1849a9; }
.marksheet-pdf-grade-pill .is-fail { background-color: #fde8e6; color: #b42318; }
.school-grade-pill { display: inline-block; min-width: 7mm; padding: .25mm 1.1mm; border-radius: 1.5mm; font-weight: bold; }
.school-grade-pill.is-top { background-color: #e8f6ee; color: #1f7a4d; }
.school-grade-pill.is-pass { background-color: #eef4ff; color: #1849a9; }
.school-grade-pill.is-fail { background-color: #fde8e6; color: #b42318; }
.school-subject-note { display: block; font-size: 5.3pt; color: #5a6f66; }
.marksheet-pdf-grade-scale { width: 100%; margin-top: .9mm; border: .25mm solid #d2e0d8; border-collapse: collapse; color: #33443a; font-size: 5pt; background-color: #f8fbf9; }
.marksheet-pdf-grade-scale th, .marksheet-pdf-grade-scale td { padding: .7mm .45mm; text-align: center; white-space: nowrap; }
.marksheet-pdf-grade-scale th { color: #0f2f26; font-size: 5.4pt; }
.school-grade-scale strong { color: #0f2f26; }
.school-marksheet-failed, .school-marksheet-note { margin: .7mm 0 0; font-size: 6pt; }
.school-marksheet-failed { color: #b42318; }
CSS;
}

/**
 * Browser @media print CSS: same sheet design as PDF, isolated from site chrome/Bootstrap.
 * Do NOT use visibility:hidden + position:absolute — .school-shell overflow:hidden blanks the page.
 */
function marksheetBrowserPrintCss(): string
{
    return <<<'CSS'
@font-face {
  font-family: "Hind Siliguri";
  src: url("fonts/hind-siliguri-400.woff2") format("woff2");
  font-weight: 400;
  font-style: normal;
  font-display: swap;
}
@font-face {
  font-family: "Hind Siliguri";
  src: url("fonts/hind-siliguri-700.woff2") format("woff2");
  font-weight: 700;
  font-style: normal;
  font-display: swap;
}
@page {
  size: A4 portrait;
  margin: 8mm;
}
html, body.school-site {
  background: #fff !important;
  color: #17231c !important;
  height: auto !important;
  min-height: 0 !important;
  margin: 0 !important;
  padding: 0 !important;
  overflow: visible !important;
}
.school-preloader, .school-topbar, .school-brand, .school-navbar, .school-ticker,
.sweet-mini-section, .reg_section, .school-result-intro, .school-result-filters,
.school-footer, .school-to-top, .no-print, .adm-nav, .school-share {
  display: none !important;
}
body.school-site .school-shell,
body.school-site .school-result,
body.school-site .school-result .container,
body.school-site .school-result .row,
body.school-site .school-result [class*="col-"],
body.school-site main,
body.school-site .school-inner-page {
  display: block !important;
  max-width: none !important;
  width: 100% !important;
  height: auto !important;
  min-height: 0 !important;
  margin: 0 !important;
  padding: 0 !important;
  background: #fff !important;
  box-shadow: none !important;
  overflow: visible !important;
  position: static !important;
  transform: none !important;
  filter: none !important;
  backdrop-filter: none !important;
}
body.school-site .school-marksheet {
  display: block !important;
  position: static !important;
  left: auto !important;
  top: auto !important;
  width: 100% !important;
  margin: 0 !important;
  padding: 2.8mm !important;
  overflow: visible !important;
  border: 0.4mm solid #1a4d3e !important;
  border-radius: 0 !important;
  box-shadow: none !important;
  background: #fff !important;
  color: #17231c !important;
  font-family: "Hind Siliguri", "Noto Sans Bengali", sans-serif !important;
  font-size: 8pt !important;
  line-height: 1.2 !important;
  visibility: visible !important;
  page-break-inside: auto;
  break-inside: auto;
  print-color-adjust: exact;
  -webkit-print-color-adjust: exact;
}
body.school-site .school-marksheet,
body.school-site .school-marksheet * {
  visibility: visible !important;
}
body.school-site .school-marksheet table {
  display: table !important;
  width: 100% !important;
  max-width: none !important;
  margin: 0 !important;
  border-spacing: 0;
}
body.school-site .school-marksheet thead { display: table-header-group !important; }
body.school-site .school-marksheet tbody { display: table-row-group !important; }
body.school-site .school-marksheet tfoot { display: table-footer-group !important; }
body.school-site .school-marksheet tr { display: table-row !important; }
body.school-site .school-marksheet th,
body.school-site .school-marksheet td {
  display: table-cell !important;
  float: none !important;
}
body.school-site .school-marksheet .marksheet-pdf-header {
  width: 100% !important;
  border-collapse: collapse !important;
  border-bottom: 0.4mm solid #1a4d3e !important;
  margin: 0 0 1.4mm !important;
}
body.school-site .school-marksheet .marksheet-pdf-header td {
  vertical-align: middle !important;
  padding: 0 0 1.4mm !important;
  width: auto !important;
  text-align: inherit !important;
}
body.school-site .school-marksheet .marksheet-pdf-logo,
body.school-site .school-marksheet .marksheet-pdf-qr {
  width: 17mm !important;
  text-align: center !important;
}
body.school-site .school-marksheet .marksheet-pdf-logo img,
body.school-site .school-marksheet .marksheet-pdf-qr img {
  width: 13mm !important;
  height: 13mm !important;
  object-fit: contain;
}
body.school-site .school-marksheet .marksheet-pdf-school { text-align: center !important; }
body.school-site .school-marksheet .marksheet-pdf-school h1 {
  font-size: 12.5pt !important;
  margin: 0 0 0.3mm !important;
  color: #0f2f26 !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .marksheet-pdf-school p {
  font-size: 6.3pt !important;
  margin: 0 !important;
  color: #5a6f66 !important;
}
body.school-site .school-marksheet .school-marksheet-title {
  display: block !important;
  text-align: left !important;
  margin: 0 0 1.4mm !important;
  padding: 1.3mm 1.8mm !important;
  border: 0.25mm solid #c9d9d1 !important;
  border-left: 0.9mm solid #1a4d3e !important;
  background: #eef4f1 !important;
}
body.school-site .school-marksheet .school-marksheet-title h2 {
  font-size: 9.3pt !important;
  margin: 0 !important;
  color: #0f2f26 !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .school-marksheet-title span {
  display: block !important;
  margin-top: 0.25mm !important;
  font-size: 6.8pt !important;
  color: #5a6f66 !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .marksheet-pdf-meta {
  width: 100% !important;
  margin: 0 0 1.4mm !important;
  border-collapse: collapse !important;
  border: 0.25mm solid #d2e0d8 !important;
  background: #f8fbf9 !important;
}
body.school-site .school-marksheet .marksheet-pdf-meta > tbody > tr > td {
  padding: 1mm !important;
  vertical-align: top !important;
}
body.school-site .school-marksheet .marksheet-pdf-photo {
  width: 16mm !important;
  padding: 1mm 1.5mm 1mm 1mm !important;
}
body.school-site .school-marksheet .marksheet-pdf-photo img {
  width: 16mm !important;
  height: 20mm !important;
  border: 0.25mm solid #c9d9d1 !important;
  object-fit: cover;
}
body.school-site .school-marksheet .marksheet-pdf-meta-nest {
  padding: 0.3mm 1mm 0.3mm 0 !important;
}
body.school-site .school-marksheet .marksheet-pdf-meta-row {
  width: 100% !important;
  border-collapse: separate !important;
  border-spacing: 0.6mm !important;
}
body.school-site .school-marksheet .marksheet-pdf-meta-row td {
  padding: 0.55mm 0.8mm !important;
  vertical-align: top !important;
  border: 0.2mm solid #e0ebe5 !important;
  background: #fff !important;
  line-height: 1.15 !important;
}
body.school-site .school-marksheet .marksheet-pdf-meta-row.is-placement td { width: 25% !important; }
body.school-site .school-marksheet .marksheet-pdf-meta-row.is-names td { width: 33% !important; }
body.school-site .school-marksheet .marksheet-pdf-meta-row.is-contact .is-address { width: 78% !important; }
body.school-site .school-marksheet .marksheet-pdf-meta-row.is-contact .is-mobile { width: 22% !important; }
body.school-site .school-marksheet .ms-label {
  display: block !important;
  font-size: 5.4pt !important;
  color: #5a6f66 !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .ms-value {
  display: block !important;
  font-size: 6.5pt !important;
  color: #173c31 !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .ms-value .marksheet-en-name,
body.school-site .school-marksheet .marksheet-en-name {
  display: block !important;
  margin-top: 0.1mm !important;
  font-size: 5.5pt !important;
  font-weight: 400 !important;
  color: #5a6f66 !important;
  line-height: 1.15 !important;
}
body.school-site .school-marksheet .marksheet-pdf-summary {
  width: 100% !important;
  margin: 0 0 1.4mm !important;
  border-collapse: collapse !important;
}
body.school-site .school-marksheet .marksheet-pdf-summary td {
  width: 20% !important;
  border: 0.25mm solid #d2e0d8 !important;
  padding: 0.9mm 1mm !important;
  vertical-align: middle !important;
  background: #f7faf8 !important;
}
body.school-site .school-marksheet .marksheet-pdf-summary span {
  display: block !important;
  font-size: 5.5pt !important;
  color: #5a6f66 !important;
  margin: 0 !important;
}
body.school-site .school-marksheet .marksheet-pdf-summary strong {
  font-size: 7pt !important;
  color: #173c31 !important;
}
body.school-site .school-marksheet .marksheet-pdf-summary strong.is-fail { color: #b42318 !important; }
body.school-site .school-marksheet .marksheet-pdf-summary strong.is-pass { color: #187044 !important; }
body.school-site .school-marksheet .table-responsive,
body.school-site .school-marksheet .school-marksheet-table-wrap {
  display: block !important;
  overflow: visible !important;
  border: 0 !important;
  width: 100% !important;
  max-width: none !important;
}
body.school-site .school-marksheet .school-marksheet-table,
body.school-site .school-marksheet table.school-marksheet-table {
  width: 100% !important;
  min-width: 0 !important;
  border-collapse: collapse !important;
  border: 0 !important;
  font-size: 6.4pt !important;
  background: #fff !important;
  --bs-table-bg: #fff;
  --bs-table-color: #17231c;
  --bs-table-striped-bg: #fff;
  --bs-table-hover-bg: #fff;
}
body.school-site .school-marksheet .school-marksheet-table > :not(caption) > * > * {
  padding: 0.65mm 0.8mm !important;
  background: transparent !important;
  box-shadow: none !important;
  border-bottom-width: 0.25mm !important;
}
body.school-site .school-marksheet .school-marksheet-table th,
body.school-site .school-marksheet .school-marksheet-table td {
  border: 0.25mm solid #d0ddd6 !important;
  vertical-align: middle !important;
  text-align: center !important;
  color: #17231c !important;
  white-space: normal !important;
}
body.school-site .school-marksheet .school-marksheet-table th:first-child,
body.school-site .school-marksheet .school-marksheet-table td:first-child {
  text-align: left !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .school-marksheet-table tbody td {
  padding-top: 0.75mm !important;
  padding-bottom: 0.75mm !important;
}
body.school-site .school-marksheet .school-marksheet-table tbody td::before,
body.school-site .school-marksheet .school-marksheet-table tfoot th::before {
  content: none !important;
  display: none !important;
}
body.school-site .school-marksheet .school-marksheet-table thead th,
body.school-site .school-marksheet .school-marksheet-table tfoot th {
  background: #e4efe9 !important;
  color: #173c31 !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .school-marksheet-table tr {
  break-inside: avoid;
  page-break-inside: avoid;
}
body.school-site .school-marksheet .marksheet-pdf-grade-pill {
  width: 9mm !important;
  margin: 0 auto !important;
  border-collapse: separate !important;
  border-radius: 1.5mm !important;
}
body.school-site .school-marksheet .marksheet-pdf-grade-pill td {
  padding: 0.35mm !important;
  border: 0 !important;
  border-radius: 1.5mm !important;
  text-align: center !important;
  font-weight: 700 !important;
  width: auto !important;
}
body.school-site .school-marksheet .marksheet-pdf-grade-pill .is-top,
body.school-site .school-marksheet .school-grade-pill.is-top {
  background: #e8f6ee !important;
  color: #1f7a4d !important;
}
body.school-site .school-marksheet .marksheet-pdf-grade-pill .is-pass,
body.school-site .school-marksheet .school-grade-pill.is-pass {
  background: #eef4ff !important;
  color: #1849a9 !important;
}
body.school-site .school-marksheet .marksheet-pdf-grade-pill .is-fail,
body.school-site .school-marksheet .school-grade-pill.is-fail {
  background: #fde8e6 !important;
  color: #b42318 !important;
}
body.school-site .school-marksheet .school-grade-pill {
  display: inline-block !important;
  min-width: 7mm !important;
  padding: 0.25mm 1.1mm !important;
  border-radius: 1.5mm !important;
  font-size: 6pt !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .school-subject-note {
  display: block !important;
  font-size: 5.3pt !important;
  color: #5a6f66 !important;
  font-weight: 400 !important;
}
body.school-site .school-marksheet .marksheet-pdf-grade-scale {
  width: 100% !important;
  margin-top: 0.9mm !important;
  border: 0.25mm solid #d2e0d8 !important;
  border-collapse: collapse !important;
  color: #33443a !important;
  font-size: 5pt !important;
  background: #f8fbf9 !important;
}
body.school-site .school-marksheet .marksheet-pdf-grade-scale th,
body.school-site .school-marksheet .marksheet-pdf-grade-scale td {
  padding: 0.7mm 0.45mm !important;
  text-align: center !important;
  white-space: nowrap !important;
  border: 0 !important;
  background: transparent !important;
}
body.school-site .school-marksheet .marksheet-pdf-grade-scale th {
  color: #0f2f26 !important;
  font-size: 5.4pt !important;
  font-weight: 700 !important;
}
body.school-site .school-marksheet .school-marksheet-failed,
body.school-site .school-marksheet .school-marksheet-note {
  margin: 0.7mm 0 0 !important;
  font-size: 6pt !important;
}
body.school-site .school-marksheet .school-marksheet-failed { color: #b42318 !important; }
CSS;
}
