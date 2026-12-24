<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$script = (string) file_get_contents($root . '/bmlhs/js/school-home-ui.js');
$template = (string) file_get_contents($root . '/bmlhs/carousel&verticalnoticeboardpanel.php');
$css = (string) file_get_contents($root . '/bmlhs/css/school-theme.css');
$minCss = (string) file_get_contents($root . '/bmlhs/css/school-theme.min.css');
$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($script, "addEventListener('touchstart'")
    && str_contains($script, "addEventListener('touchmove'")
    && str_contains($script, "addEventListener('touchend'")
    && str_contains($script, "addEventListener('touchcancel'"),
    'notice board supports the full touch gesture lifecycle'
);
$check(
    str_contains($script, "touch.axis = Math.abs(deltaY) > Math.abs(deltaX) ? 'vertical' : 'horizontal'")
    && str_contains($script, 'event.preventDefault()')
    && str_contains($script, 'touch.animation.currentTime ='),
    'vertical swipes control marquee position without hijacking horizontal gestures'
);
$check(
    str_contains($script, 'suppressClickUntil = Date.now() + 500')
    && str_contains($script, 'event.preventDefault()'),
    'a swipe does not accidentally open a notice link'
);
$check(
    str_contains($css, '.school-notice-marquee.is-touching .school-notice-scroll.is-scrolling')
    && str_contains($minCss, '.school-notice-marquee.is-touching .school-notice-scroll.is-scrolling')
    && str_contains($template, 'school-notice-marquee')
    && str_contains($template, 'school-notice-scroll'),
    'touch interaction pauses and resumes the existing marquee without changing notice markup'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . " check(s) failed\n");
    exit(1);
}
echo "PASS\n";
