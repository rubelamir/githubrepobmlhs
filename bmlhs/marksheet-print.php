<?php
declare(strict_types=1);

/**
 * Browser print bridge for marksheets.
 * Prints the exact mPDF bytes (same as PDF download) instead of restyling the public result page.
 */
require_once __DIR__ . '/includes/site.php';

$examId = (int) ($_GET['exam'] ?? 0);
$sessionYear = trim((string) ($_GET['session_year'] ?? ''));
$classId = (int) ($_GET['cls'] ?? 0);
$sectionId = (int) ($_GET['sections'] ?? 0);
$studentId = (int) ($_GET['student_id'] ?? 0);

if ($examId < 1 || $sessionYear === '' || $classId < 1 || $studentId < 1) {
    http_response_code(404);
    exit('প্রকাশিত ফলাফলের মার্কশিট পাওয়া যায়নি।');
}

$pdfQuery = http_build_query([
    'exam' => $examId,
    'session_year' => $sessionYear,
    'cls' => $classId,
    'sections' => $sectionId,
    'student_id' => $studentId,
    'inline' => '1',
    'v' => (string) @filemtime(__DIR__ . '/marksheet-pdf.php'),
]);
$pdfUrl = 'marksheet-pdf.php?' . $pdfQuery;
$resultUrl = 'result?' . http_build_query([
    'exam' => $examId,
    'session_year' => $sessionYear,
    'cls' => $classId,
    'sections' => $sectionId,
    'student_id' => $studentId,
]);
?>
<!DOCTYPE html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>মার্কশিট প্রিন্ট</title>
    <style>
        html, body { margin: 0; min-height: 100%; background: #f7faf8; color: #173c31; font-family: "Noto Sans Bengali", sans-serif; }
        .wrap { max-width: 40rem; margin: 2.5rem auto; padding: 0 1rem; text-align: center; }
        h1 { font-size: 1.25rem; margin: 0 0 0.75rem; }
        p { margin: 0 0 1rem; line-height: 1.5; color: #5a6f66; }
        .actions { display: flex; flex-wrap: wrap; gap: 0.65rem; justify-content: center; }
        a, button {
            display: inline-flex; align-items: center; justify-content: center;
            min-height: 2.75rem; padding: 0.55rem 1rem; border-radius: 0.55rem;
            border: 1px solid #1a4d3e; background: #1a4d3e; color: #fff;
            font: inherit; font-weight: 700; text-decoration: none; cursor: pointer;
        }
        a.secondary, button.secondary { background: #fff; color: #1a4d3e; }
        .status { min-height: 1.5rem; margin-top: 1rem; font-size: 0.95rem; }
        .status.is-error { color: #b42318; }
        @media print {
            .wrap { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="wrap no-print">
        <h1>মার্কশিট প্রিন্ট</h1>
        <p>প্রিন্ট PDF ডাউনলোডের একই ফাইল ব্যবহার করে—লেআউট আলাদা হবে না।</p>
        <div class="actions">
            <button type="button" id="printBtn">প্রিন্ট করুন</button>
            <a class="secondary" href="<?= h($pdfUrl) ?>" target="_blank" rel="noopener">PDF খুলুন</a>
            <a class="secondary" href="<?= h($resultUrl) ?>">ফলাফলে ফিরুন</a>
        </div>
        <p class="status" id="status" aria-live="polite">প্রিন্ট ডায়ালগ খোলা হচ্ছে…</p>
    </div>
    <script>
    (function () {
        var pdfUrl = <?= json_encode($pdfUrl, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?>;
        var statusEl = document.getElementById('status');
        var printBtn = document.getElementById('printBtn');
        var objectUrl = '';
        var frame = null;

        function setStatus(message, isError) {
            statusEl.textContent = message;
            statusEl.classList.toggle('is-error', !!isError);
        }

        function cleanup() {
            if (frame && frame.parentNode) {
                frame.parentNode.removeChild(frame);
            }
            frame = null;
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = '';
            }
        }

        function printBlob(blob) {
            cleanup();
            objectUrl = URL.createObjectURL(blob);
            frame = document.createElement('iframe');
            frame.setAttribute('title', 'মার্কশিট PDF');
            frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
            frame.src = objectUrl;
            document.body.appendChild(frame);
            frame.onload = function () {
                setTimeout(function () {
                    try {
                        frame.contentWindow.focus();
                        frame.contentWindow.print();
                        setStatus('প্রিন্ট ডায়ালগ খোলা হয়েছে। বাতিল করলে উপরের বাটন দিয়ে আবার চেষ্টা করুন।');
                    } catch (err) {
                        setStatus('অটো প্রিন্ট সম্ভব হয়নি। “PDF খুলুন” দিয়ে প্রিন্ট করুন।', true);
                        window.open(pdfUrl, '_blank', 'noopener');
                    }
                }, 400);
            };
        }

        function startPrint() {
            setStatus('PDF লোড হচ্ছে…');
            fetch(pdfUrl, { credentials: 'same-origin', cache: 'no-store' })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('PDF load failed');
                    }
                    var type = (response.headers.get('content-type') || '').toLowerCase();
                    if (type && type.indexOf('pdf') === -1 && type.indexOf('octet-stream') === -1) {
                        throw new Error('Unexpected content type');
                    }
                    return response.blob();
                })
                .then(printBlob)
                .catch(function () {
                    setStatus('PDF লোড হয়নি। নতুন ট্যাবে খুলে প্রিন্ট করুন।', true);
                    window.open(pdfUrl, '_blank', 'noopener');
                });
        }

        printBtn.addEventListener('click', startPrint);
        window.addEventListener('beforeunload', cleanup);
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', startPrint);
        } else {
            startPrint();
        }
    })();
    </script>
</body>
</html>
