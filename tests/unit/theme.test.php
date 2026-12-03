<?php
declare(strict_types=1);

require_once __DIR__ . '/../../shared/theme.php';

$failures = 0;
$check = static function (bool $condition, string $label) use (&$failures): void {
    if (!$condition) {
        $failures++;
        fwrite(STDERR, 'FAIL: ' . $label . PHP_EOL);
    }
};

$check(themeSanitizeHex('#ABC') === '#aabbcc', 'short hex expands');
$check(themeSanitizeHex('red') === null, 'names rejected');
$check(themeSanitizeHex('#12345') === null, 'bad length rejected');
$check(themeSanitizeHex("#fff;}body{display:none") === null, 'css injection rejected');
$check(themeSanitizeMode('system') === 'system' && themeSanitizeMode('x') === null, 'mode whitelist');

// Whatever colour is picked, the computed text colour must stay readable.
foreach (['#ffffff', '#000000', '#e5533d', '#f5a623', '#ffeb3b', '#0b66c3', '#777777', '#334155'] as $colour) {
    $check(themeContrast($colour, themeOnColor($colour)) >= 4.4, "on-colour readable on {$colour}");
    [$fill] = themePrimaryFills($colour);
    $check(themeContrast($fill, themeOnColor($fill)) >= 4.4, "primary fill readable for {$colour}");
    $check(themeContrast(themeReadableOn($colour, '#ffffff'), '#ffffff') >= 4.5, "link text readable on light for {$colour}");
    $check(themeContrast(themeReadableOn($colour, '#171d25'), '#171d25') >= 4.5, "link text readable on dark for {$colour}");
}

$states = themeStates('#0b66c3');
$check($states['hover'] !== '#0b66c3' && $states['active'] !== $states['hover'], 'button states differ');

$empty = themeFromSettings([]);
$check($empty['mode'] === null && !array_filter($empty['colors']), 'no saved theme means defaults');
$check(!str_contains(themeBaseCss($empty), '--color-primary:'), 'defaults emit no overrides');
$check(str_contains(themeBaseCss($empty), 'data-bs-theme="dark"'), 'dark palette always available');

if ($failures > 0) {
    exit(1);
}
echo "theme tests passed\n";
