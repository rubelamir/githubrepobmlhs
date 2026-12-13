<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$header = (string) file_get_contents($root . '/bmlhs/header.php');
$home = (string) file_get_contents($root . '/bmlhs/index.php');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($home, "include('header.php')"),
    'homepage includes the shared head markup'
);
$check(
    str_contains($header, '$homeScript === \'index\'')
    && str_contains($header, "'@type' => 'WebSite'")
    && str_contains($header, "'name' => \$siteName")
    && str_contains($header, "'url' => publicCanonicalUrl(publicAbsoluteUrl(''))"),
    'homepage head declares the WebSite name and home URL'
);
$check(
    str_contains($header, "\$school['school_name_bn']")
    && str_contains($header, "\$school['school_name_en']")
    && str_contains($header, "preg_replace('/^www\\./', '', \$siteHost)"),
    'site name uses the school name, with the English name and domain as alternatives'
);
$check(
    str_contains($header, 'og:site_name'),
    'homepage still publishes og:site_name'
);
$check(
    substr_count($header, "'@type' => 'WebSite'") === 1,
    'header keeps a single WebSite block'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
