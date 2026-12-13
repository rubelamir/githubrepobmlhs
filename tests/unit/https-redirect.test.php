<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$rootRules = (string) file_get_contents($root . '/.htaccess');
$siteRules = (string) file_get_contents($root . '/bmlhs/.htaccess');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$rootRedirect = strpos($rootRules, 'RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]');
$siteMap = strpos($rootRules, 'RewriteRule ^(.*)$ bmlhs/$1 [L]');
$check(
    $rootRedirect !== false && $siteMap !== false && $rootRedirect < $siteMap,
    'domain rules redirect HTTP before mapping a public URL into the site folder'
);
$check(
    str_contains($rootRules, 'RewriteCond %{REQUEST_URI} !^/\\.well-known(?:/|$) [NC]')
    && str_contains($rootRules, 'RewriteCond %{HTTP_HOST} !^(localhost|127\\.0\\.0\\.1)(:[0-9]+)?$ [NC]')
    && str_contains($rootRules, '[R=308,L]'),
    'HTTP redirect skips certificate checks and localhost, and keeps POST requests intact'
);

$siteRedirect = strpos($siteRules, 'RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]');
$extensionless = strpos($siteRules, 'RewriteRule ^([^\\.]+)$ $1.php [NC,L]');
$check(
    $siteRedirect !== false && $extensionless !== false && $siteRedirect < $extensionless,
    'site folder redirects HTTP before the clean-URL rule stops the pass'
);
$check(
    substr_count($siteRules, 'https://%{HTTP_HOST}%{REQUEST_URI}') === 2,
    'site folder keeps one HTTPS redirect pair'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "ok\n";
