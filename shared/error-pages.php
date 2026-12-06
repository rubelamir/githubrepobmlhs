<?php
declare(strict_types=1);

/**
 * Central HTTP error pages. Database-free on purpose: it must keep working
 * while the database or other PHP parts are broken.
 *
 * Edit the texts in errorPageCatalog() to change what visitors read.
 */

function errorPageCatalog(): array
{
    return [
        400 => [
            'icon' => '⚠️',
            'title' => 'অনুরোধটি সঠিক নয়',
            'summary' => 'আপনার পাঠানো অনুরোধটি আমাদের সার্ভার বুঝতে পারেনি।',
            'causes' => ['লিংকে অস্বাভাবিক বা ভুল অক্ষর থাকতে পারে।', 'ফর্ম পূরণে প্রয়োজনীয় তথ্য বাদ পড়ে থাকতে পারে।', 'ব্রাউজারের পুরনো কুকি বা ক্যাশ সমস্যা করছে হতে পারে।'],
            'actions' => ['লিংকটি ঠিকভাবে লেখা আছে কি না দেখুন।', 'ব্রাউজারের কুকি ও ক্যাশ মুছে পেজটি আবার খুলুন।', 'হোম পেজ থেকে নতুন করে শুরু করুন।'],
        ],
        401 => [
            'icon' => '🔑',
            'title' => 'পরিচয় যাচাই প্রয়োজন',
            'summary' => 'এই পাতাটি দেখতে আগে লগইন বা পরিচয় যাচাই করতে হবে।',
            'causes' => ['আপনি লগইন করেননি অথবা লগইনের মেয়াদ শেষ হয়ে গেছে।', 'ভুল ইউজারনেম বা পাসওয়ার্ড দেওয়া হয়েছে।'],
            'actions' => ['সঠিক তথ্য দিয়ে আবার লগইন করুন।', 'পাসওয়ার্ড ভুলে গেলে বিদ্যালয়ের অফিসে যোগাযোগ করুন।'],
        ],
        403 => [
            'icon' => '🔒',
            'title' => 'প্রবেশাধিকার নেই',
            'summary' => 'এই পাতা বা ফাইলটি দেখার অনুমতি আপনার নেই।',
            'causes' => ['ফাইলটি লক করা আছে এবং আনলক করা হয়নি।', 'পাতাটি শুধু বিদ্যালয়ের কর্তৃপক্ষের জন্য সংরক্ষিত।', 'আনলকের মেয়াদ (৩০ মিনিট) শেষ হয়ে গেছে।'],
            'actions' => ['ডাউনলোড পেজে গিয়ে পাসওয়ার্ড দিয়ে আনলক করুন।', 'পাসওয়ার্ড না থাকলে বিদ্যালয় কর্তৃপক্ষের সাথে যোগাযোগ করুন।', 'হোম পেজ থেকে অন্য তথ্য দেখুন।'],
        ],
        404 => [
            'icon' => '🧭',
            'title' => 'পাতাটি খুঁজে পাওয়া যায়নি',
            'summary' => 'আপনি যে পাতাটি খুঁজছেন সেটি এখানে নেই।',
            'causes' => ['লিংকটি ভুল লেখা হয়েছে বা অসম্পূর্ণ।', 'পাতাটি সরানো, নাম পরিবর্তন বা মুছে ফেলা হয়েছে।', 'পুরনো বুকমার্ক বা শেয়ার করা লিংক ব্যবহার করছেন।'],
            'actions' => ['ঠিকানাটি আবার ভালোভাবে দেখে নিন।', 'হোম পেজের মেনু থেকে প্রয়োজনীয় পাতায় যান।', 'পাওয়া না গেলে আমাদের জানান।'],
        ],
        405 => [
            'icon' => '🚫',
            'title' => 'এই পদ্ধতি অনুমোদিত নয়',
            'summary' => 'এই ঠিকানায় আপনার ব্যবহৃত পদ্ধতিতে অনুরোধ পাঠানো যায় না।',
            'causes' => ['ফর্ম জমা দেওয়ার ঠিকানা সরাসরি ব্রাউজারে খোলা হয়েছে।', 'পুরনো বা ভুল লিংক ব্যবহার করা হয়েছে।'],
            'actions' => ['হোম পেজ থেকে নির্ধারিত ফর্ম বা লিংক দিয়ে আবার চেষ্টা করুন।', 'ব্রাউজারের পিছনের বাটনে ফিরে যান।'],
        ],
        408 => [
            'icon' => '⏱️',
            'title' => 'অনুরোধের সময় শেষ',
            'summary' => 'অনুরোধ সম্পন্ন হতে অনেক সময় লেগেছে, তাই সংযোগ বন্ধ হয়ে গেছে।',
            'causes' => ['ইন্টারনেট সংযোগ ধীর বা অস্থির।', 'ফর্ম পূরণ করতে অনেক সময় নেওয়া হয়েছে।'],
            'actions' => ['ইন্টারনেট সংযোগ ঠিক আছে কি না দেখুন।', 'কিছুক্ষণ পর আবার চেষ্টা করুন।'],
        ],
        410 => [
            'icon' => '🗑️',
            'title' => 'পাতাটি স্থায়ীভাবে সরানো হয়েছে',
            'summary' => 'আপনি যে বিষয়বস্তুটি খুঁজছেন তা আর পাওয়া যাবে না।',
            'causes' => ['পাতা বা ফাইলটি ইচ্ছাকৃতভাবে মুছে ফেলা হয়েছে।', 'তথ্যটির মেয়াদ শেষ হয়ে গেছে।'],
            'actions' => ['হোম পেজ থেকে নতুন তথ্য খুঁজুন।', 'প্রয়োজনে বিদ্যালয়ের অফিসে যোগাযোগ করুন।'],
        ],
        413 => [
            'icon' => '📦',
            'title' => 'ফাইলের আকার সীমার বেশি',
            'summary' => 'আপনি যে ফাইল বা তথ্য পাঠাতে চাইছেন তা অনুমোদিত আকারের চেয়ে বড়।',
            'causes' => ['আপলোড করা ছবি বা ফাইল সর্বোচ্চ সীমার চেয়ে বড়।', 'একসাথে অনেকগুলো ফাইল পাঠানো হয়েছে।'],
            'actions' => ['ছবি বা ফাইলের আকার ছোট করে (কম্প্রেস করে) আবার দিন।', 'একবারে কম ফাইল আপলোড করুন।'],
        ],
        414 => [
            'icon' => '📏',
            'title' => 'ঠিকানা (URL) অতিরিক্ত দীর্ঘ',
            'summary' => 'ব্রাউজারের ঠিকানাটি এত বড় যে সার্ভার তা গ্রহণ করতে পারছে না।',
            'causes' => ['লিংকে অস্বাভাবিক বেশি তথ্য যুক্ত হয়েছে।', 'ভুলবশত লিংকটি একাধিকবার কপি-পেস্ট হয়েছে।'],
            'actions' => ['শুধু মূল লিংকটি ব্যবহার করুন।', 'হোম পেজ থেকে নতুন করে শুরু করুন।'],
        ],
        429 => [
            'icon' => '🚦',
            'title' => 'অল্প সময়ে অনেক অনুরোধ',
            'summary' => 'অল্প সময়ে অনেক বেশি অনুরোধ পাঠানোয় সাময়িকভাবে অপেক্ষা করতে বলা হচ্ছে।',
            'causes' => ['দ্রুত বারবার পেজ রিলোড বা ফর্ম জমা দেওয়া হয়েছে।', 'অনেকবার ভুল পাসওয়ার্ড দেওয়া হয়েছে।'],
            'actions' => ['কয়েক মিনিট অপেক্ষা করে আবার চেষ্টা করুন।', 'বারবার রিলোড বা জমা দেওয়া থেকে বিরত থাকুন।'],
            'retry_after' => 60,
            'retry' => true,
        ],
        500 => [
            'icon' => '🛠️',
            'title' => 'সার্ভারে সমস্যা হয়েছে',
            'summary' => 'আমাদের সার্ভারে অপ্রত্যাশিত একটি সমস্যা হয়েছে। এটি আপনার ভুল নয়।',
            'causes' => ['সাইটের কোনো অংশে সাময়িক ত্রুটি দেখা দিয়েছে।', 'সাইটের কাজ বা হালনাগাদ চলছে।'],
            'actions' => ['কিছুক্ষণ পর পেজটি আবার লোড করুন।', 'সমস্যা থাকলে বিদ্যালয়ের ইমেইলে জানান।'],
            'retry' => true,
        ],
        501 => [
            'icon' => '🧩',
            'title' => 'সুবিধাটি এখনো চালু হয়নি',
            'summary' => 'আপনার চাওয়া সুবিধাটি সার্ভার এখনো সমর্থন করে না।',
            'causes' => ['সুবিধাটি তৈরির কাজ চলছে।', 'অনুরোধটি এই সাইটের জন্য প্রযোজ্য নয়।'],
            'actions' => ['পরে আবার চেষ্টা করুন।', 'হোম পেজ থেকে অন্য সেবা ব্যবহার করুন।'],
            'retry' => true,
        ],
        502 => [
            'icon' => '🔌',
            'title' => 'সার্ভারের সংযোগে সমস্যা',
            'summary' => 'সার্ভারের এক অংশ থেকে অন্য অংশে পাঠানো তথ্য সঠিকভাবে পাওয়া যায়নি।',
            'causes' => ['হোস্টিং সার্ভারে সাময়িক সংযোগ বিচ্ছিন্নতা।', 'সার্ভার পুনরায় চালু হচ্ছে।'],
            'actions' => ['১–২ মিনিট পর আবার চেষ্টা করুন।', 'সমস্যা চলতে থাকলে আমাদের জানান।'],
            'retry' => true,
        ],
        503 => [
            'icon' => '🚧',
            'title' => 'সাইট সাময়িকভাবে বন্ধ',
            'summary' => 'সার্ভার এই মুহূর্তে অনুরোধ নিতে পারছে না।',
            'causes' => ['সার্ভার সাময়িকভাবে ব্যস্ত বা অতিরিক্ত চাপে আছে।', 'রক্ষণাবেক্ষণের কাজ চলছে।'],
            'actions' => ['কয়েক মিনিট পর আবার চেষ্টা করুন।', 'জরুরি প্রয়োজনে বিদ্যালয়ে ফোন করুন।'],
            'retry_after' => 120,
            'retry' => true,
        ],
        504 => [
            'icon' => '⌛',
            'title' => 'সার্ভারের সাড়া পেতে দেরি',
            'summary' => 'সার্ভার নির্ধারিত সময়ের মধ্যে উত্তর দিতে পারেনি।',
            'causes' => ['সার্ভার অতিরিক্ত ব্যস্ত বা ধীর।', 'অনুরোধটি সম্পন্ন করতে বেশি সময় লাগছে।'],
            'actions' => ['কিছুক্ষণ অপেক্ষা করে আবার চেষ্টা করুন।', 'ইন্টারনেট সংযোগ ঠিক আছে কি না দেখুন।'],
            'retry' => true,
        ],
        508 => [
            'icon' => '📉',
            'title' => 'হোস্টিংয়ের রিসোর্স সীমা ছাড়িয়েছে',
            'summary' => 'সাইটটি যে হোস্টিংয়ে চলছে তার নির্ধারিত ব্যবহারের সীমা সাময়িকভাবে ছাড়িয়ে গেছে।',
            'causes' => ['একসাথে অনেক দর্শনার্থী সাইটে এসেছেন।', 'হোস্টিংয়ের (cPanel) সিপিইউ বা মেমোরির সীমা পূর্ণ হয়ে গেছে।'],
            'actions' => ['কয়েক মিনিট পর আবার চেষ্টা করুন।', 'সমস্যা বারবার হলে বিদ্যালয় কর্তৃপক্ষকে জানান।'],
            'retry_after' => 120,
            'retry' => true,
        ],
    ];
}

function errorPageGenericEntry(int $code): array
{
    $server = $code >= 500;

    return [
        'icon' => $server ? '🛠️' : '⚠️',
        'title' => $server ? 'সার্ভারে সমস্যা হয়েছে' : 'অনুরোধটি সম্পন্ন করা যায়নি',
        'summary' => $server
            ? 'সাইটের দিকে একটি অপ্রত্যাশিত সমস্যা হয়েছে। এটি আপনার ভুল নয়।'
            : 'আপনার অনুরোধটি সম্পন্ন করা সম্ভব হয়নি।',
        'causes' => $server ? ['সার্ভারে সাময়িক ত্রুটি দেখা দিয়েছে।'] : ['লিংক বা অনুরোধে সমস্যা থাকতে পারে।'],
        'actions' => ['কিছুক্ষণ পর আবার চেষ্টা করুন।', 'হোম পেজ থেকে নতুন করে শুরু করুন।'],
        'retry' => $server,
    ];
}

/** Code taken from user input: only 400–599 is accepted, everything else is a 404. */
function errorPageNormalizeCode($raw): int
{
    $raw = is_scalar($raw) ? trim((string) $raw) : '';
    if (preg_match('/^[1-9][0-9]{2}$/', $raw) !== 1) {
        return 404;
    }
    $code = (int) $raw;

    return $code >= 400 && $code <= 599 ? $code : 404;
}

function errorPageBn(int $number): string
{
    return strtr((string) $number, ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯']);
}

function errorPageEsc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function errorPageWantsJson(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $json = strpos($accept, 'application/json');
    if ($json === false) {
        return false;
    }
    $html = strpos($accept, 'text/html');

    return $html === false || $json < $html;
}

function errorPageStyles(): string
{
    return <<<'CSS'
.err-page{--err-accent:#c4892a;--err-soft:#fdf3e1;--err-ink:#1a2a24;--err-muted:#5a6f66;--err-line:#e5ddd0;padding:2.5rem 1rem 3.5rem;font-family:"SolaimanLipi","Noto Sans Bengali","Hind Siliguri",system-ui,sans-serif;color:var(--err-ink)}
.err-page.err-server{--err-accent:#b3261e;--err-soft:#fdecea;--err-line:#f1cfcb}
.err-card{max-width:860px;margin:0 auto;background:#fff;border:1px solid var(--err-line);border-top:6px solid var(--err-accent);border-radius:1rem;box-shadow:0 14px 34px rgba(15,47,38,.12);padding:2rem 1.5rem;text-align:center}
.err-icon{width:4.5rem;height:4.5rem;margin:0 auto .5rem;border-radius:50%;background:var(--err-soft);display:flex;align-items:center;justify-content:center;font-size:2.2rem}
.err-code{margin:0;font-size:4rem;font-weight:800;line-height:1.1;color:var(--err-accent)}
.err-kind{display:inline-block;margin:.4rem 0 .2rem;padding:.2rem .8rem;border-radius:999px;background:var(--err-soft);color:var(--err-accent);font-size:.85rem;font-weight:700}
.err-card h1{margin:.5rem 0 .4rem;font-size:1.6rem;color:var(--err-ink)}
.err-desc{margin:0 auto 1.4rem;max-width:620px;color:var(--err-muted);font-size:1.05rem}
.err-cols{display:grid;grid-template-columns:1fr 1fr;gap:1rem;text-align:left;margin-bottom:1.6rem}
.err-box{background:var(--err-soft);border-radius:.8rem;padding:1rem 1.1rem}
.err-box h2{margin:0 0 .5rem;font-size:1.05rem;color:var(--err-accent)}
.err-box ul{margin:0;padding-left:1.2rem}
.err-box li{margin:.25rem 0}
.err-actions{display:flex;flex-wrap:wrap;gap:.6rem;justify-content:center}
.err-btn{display:inline-block;padding:.6rem 1.2rem;border-radius:.6rem;border:2px solid var(--err-accent);background:transparent;color:var(--err-accent);font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
.err-btn.err-primary{background:var(--err-accent);color:#fff}
.err-btn:hover{opacity:.88}
@media (max-width:640px){.err-cols{grid-template-columns:1fr}.err-code{font-size:3.2rem}.err-card{padding:1.5rem 1rem}.err-btn{flex:1 1 100%;text-align:center}}
@media (prefers-color-scheme:dark){html.err-static .err-card{background:#1f242b}html.err-static .err-card h1{color:#e9ecef}html.err-static .err-page{--err-ink:#e9ecef;--err-muted:#adb5bd;--err-soft:rgba(255,255,255,.06);--err-line:#39424c}}
html[data-bs-theme="dark"] .err-card{background:#1f242b}
html[data-bs-theme="dark"] .err-page{--err-ink:#e9ecef;--err-muted:#adb5bd;--err-soft:rgba(255,255,255,.06);--err-line:#39424c}
CSS;
}

function errorPageBody(int $code, array $entry, string $home, string $contact): string
{
    $server = $code >= 500;
    $retry = !empty($entry['retry']) || in_array($code, [408, 429], true);
    $list = static function (array $items): string {
        return '<ul>' . implode('', array_map(static fn ($item): string => '<li>' . errorPageEsc((string) $item) . '</li>', $items)) . '</ul>';
    };

    $html = '<main class="err-page ' . ($server ? 'err-server' : 'err-client') . '"><div class="err-card">'
        . '<div class="err-icon" aria-hidden="true">' . errorPageEsc((string) $entry['icon']) . '</div>'
        . '<p class="err-code">' . errorPageBn($code) . '</p>'
        . '<span class="err-kind">' . ($server ? 'সমস্যাটি সাইটের দিকে' : 'অনুরোধে সমস্যা') . '</span>'
        . '<h1>' . errorPageEsc((string) $entry['title']) . '</h1>'
        . '<p class="err-desc">' . errorPageEsc((string) $entry['summary']) . '</p>'
        . '<div class="err-cols"><section class="err-box"><h2>সম্ভাব্য কারণ</h2>' . $list($entry['causes']) . '</section>'
        . '<section class="err-box"><h2>আপনি এখন কী করতে পারেন</h2>' . $list($entry['actions']) . '</section></div>'
        . '<div class="err-actions">'
        . '<a class="err-btn err-primary" href="' . errorPageEsc($home) . '">হোম পেজে যান</a>'
        . '<button type="button" class="err-btn" onclick="if(history.length&gt;1){history.back()}else{location.href=\'' . errorPageEsc($home) . '\'}">পূর্বের পেজে ফিরুন</button>'
        . ($retry ? '<button type="button" class="err-btn" onclick="location.reload()">আবার চেষ্টা করুন</button>' : '')
        . '<a class="err-btn" href="' . errorPageEsc($contact) . '">যোগাযোগ করুন</a>'
        . '</div></div></main>';

    return $html;
}

/** Self-contained page: local logo, inline CSS, hard-coded school details. */
function errorPageStaticDocument(int $code, array $entry): string
{
    $title = errorPageBn($code) . ' ' . (string) $entry['title'];

    return '<!DOCTYPE html><html lang="bn" class="err-static"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>' . errorPageEsc($title . ' | ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়') . '</title>'
        . '<style>body{margin:0;background:#f7faf8;font-family:"SolaimanLipi","Noto Sans Bengali",system-ui,sans-serif}'
        . '.err-top{background:#1a4d3e;color:#fff;padding:.8rem 1rem}.err-top-in{max-width:1080px;margin:0 auto;display:flex;flex-wrap:wrap;align-items:center;gap:.8rem 1.2rem}'
        . '.err-top a{color:#fff;text-decoration:none}.err-brand{display:flex;align-items:center;gap:.7rem;font-weight:800;font-size:1.15rem;margin-right:auto}'
        . '.err-brand img{width:48px;height:48px;object-fit:contain;background:#fff;border-radius:50%}.err-nav{display:flex;gap:1rem;flex-wrap:wrap}'
        . '.err-foot{background:#0f2f26;color:#dbe7e1;text-align:center;padding:1.4rem 1rem;font-size:.95rem;line-height:1.7}.err-foot a{color:#e8c078}'
        . '@media (prefers-color-scheme:dark){body{background:#14181d}}'
        . errorPageStyles() . '</style></head><body>'
        . '<header class="err-top"><div class="err-top-in"><a class="err-brand" href="/"><img src="/image/school_logo.png" alt="" width="48" height="48">'
        . '<span>ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়</span></a>'
        . '<nav class="err-nav"><a href="/">হোম</a><a href="/about">আমাদের সম্পর্কে</a><a href="/notice">নোটিশ</a><a href="/contact">যোগাযোগ</a></nav></div></header>'
        . errorPageBody($code, $entry, '/', '/contact')
        . '<footer class="err-foot"><strong>ভবানীগঞ্জ বহুমুখী উচ্চ বিদ্যালয়</strong><br>'
        . 'ডাকঘর: ভবানীগঞ্জ, উপজেলা: লক্ষ্মীপুর সদর, জেলা: লক্ষ্মীপুর।<br>'
        . 'ফোন: 01309-106888 · ইমেইল: <a href="mailto:bbhs1947@gmail.com">bbhs1947@gmail.com</a></footer></body></html>';
}

/** Sends the status line and headers; must run before any output. */
function errorPageSendHeaders(int $code, string $contentType): void
{
    if (!headers_sent()) {
        http_response_code($code);
        header('Content-Type: ' . $contentType);
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Robots-Tag: noindex, nofollow');
        $catalog = errorPageCatalog();
        $retryAfter = (int) ($catalog[$code]['retry_after'] ?? 0);
        if ($retryAfter > 0) {
            header('Retry-After: ' . $retryAfter);
        }
        if ($code === 405) {
            header('Allow: GET, HEAD, POST');
        }
    }
}

function errorPageRender(int $code): void
{
    $catalog = errorPageCatalog();
    $entry = $catalog[$code] ?? errorPageGenericEntry($code);

    if (errorPageWantsJson()) {
        errorPageSendHeaders($code, 'application/json; charset=UTF-8');
        echo json_encode(
            ['error' => ['code' => $code, 'title' => $entry['title'], 'message' => $entry['summary']]],
            JSON_UNESCAPED_UNICODE
        );

        return;
    }

    errorPageSendHeaders($code, 'text/html; charset=UTF-8');
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    // Server errors never touch the database or the shared layout.
    if ($code >= 500) {
        echo errorPageStaticDocument($code, $entry);

        return;
    }

    $state = new stdClass();
    $state->done = false;
    ob_start();
    // exit()/fatal errors inside the site layout fall back to the static page.
    register_shutdown_function(static function () use ($state, $code, $entry): void {
        if ($state->done) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if (!headers_sent()) {
            http_response_code($code);
            header('Content-Type: text/html; charset=UTF-8');
        }
        echo errorPageStaticDocument($code, $entry);
    });

    try {
        $siteDir = dirname(__DIR__) . '/bmlhs';
        $pageAssets = [];
        $pageMeta = ['title' => errorPageBn($code) . ' ' . $entry['title'], 'description' => $entry['summary'], 'noindex' => true];
        include $siteDir . '/header.php';
        include $siteDir . '/navbar&marqueetag.php';
        $home = function_exists('publicHomeUrl') ? publicHomeUrl() : '/';
        echo '<style>' . errorPageStyles() . '</style>';
        echo errorPageBody($code, $entry, $home, rtrim($home, '/') . '/contact');
        include $siteDir . '/footer.php';
        $state->done = true;
    } catch (Throwable $exception) {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $state->done = true;
        echo errorPageStaticDocument($code, $entry);
    }
}

/** Show the site's error page for $code and stop. */
function show_error(int $code = 404): void
{
    errorPageRender(errorPageNormalizeCode($code));
    exit;
}
