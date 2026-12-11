<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
$js = (string) file_get_contents($root . '/dist/js/marks-validation.js');

$failed = 0;
$check = static function (bool $ok, string $message) use (&$failed): void {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        $failed++;
    }
};

$check(
    str_contains($js, 'function revealMarkIfNeeded')
    && str_contains($js, 'function stickySaveReserve')
    && str_contains($js, 'function isCompactMarkEntry')
    && str_contains($js, 'Instant scroll only')
    && str_contains($js, 'window.scrollBy(0, delta)')
    && !str_contains($js, "behavior: 'smooth'"),
    'mark entry reveals focused fields with instant scroll above sticky Save'
);

$check(
    !str_contains($js, "visualViewport.addEventListener('scroll'"),
    'mark field reveal does not listen to visualViewport scroll (avoids bounce)'
);

$check(
    !str_contains($js, 'syncKeyboardPadding'),
    'mark entry does not use the old syncKeyboardPadding helper'
);

$check(
    str_contains($js, 'function syncEnterKeyHints')
    && str_contains($js, "enterkeyhint', index < inputs.length - 1 ? 'next' : 'done'")
    && str_contains($js, 'syncEnterKeyHints(form)'),
    'enterkeyhint stays next until the last mark input, then done'
);

if ($failed > 0) {
    fwrite(STDERR, $failed . ' failure(s)' . PHP_EOL);
    exit(1);
}

echo "PASS\n";
