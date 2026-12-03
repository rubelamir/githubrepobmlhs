<?php
declare(strict_types=1);

/**
 * Site-wide theme: mode (light/dark/system) and brand colours stored in school_settings.
 * Every colour is exposed as a CSS variable; foreground colours are computed for contrast.
 */

const THEME_MODES = ['light', 'dark', 'system'];
const THEME_COLOR_KEYS = ['primary', 'secondary', 'sidebar', 'header', 'button'];

/** Built-in look of the public site (used by the pickers when no colour is saved). */
function themeDefaultColors(): array
{
    return [
        'primary' => '#1a4d3e',
        'secondary' => '#c4892a',
        'sidebar' => '#212529',
        'header' => '#ffffff',
        'button' => '#0d6efd',
    ];
}

function themePresets(): array
{
    return [
        'ocean' => ['label' => 'Ocean Blue', 'colors' => ['primary' => '#0b66c3', 'secondary' => '#00a6c8', 'sidebar' => '#0a2a4a', 'header' => '#0b66c3', 'button' => '#0b66c3']],
        'emerald' => ['label' => 'Emerald Green', 'colors' => ['primary' => '#0f8a5f', 'secondary' => '#f2a900', 'sidebar' => '#0b3d2e', 'header' => '#0f8a5f', 'button' => '#0f8a5f']],
        'coral' => ['label' => 'Sunset Coral', 'colors' => ['primary' => '#e5533d', 'secondary' => '#f5a623', 'sidebar' => '#3b1f1a', 'header' => '#e5533d', 'button' => '#d9432e']],
        'purple' => ['label' => 'Royal Purple', 'colors' => ['primary' => '#6b3fa0', 'secondary' => '#d4a017', 'sidebar' => '#2a1745', 'header' => '#6b3fa0', 'button' => '#6b3fa0']],
        'slate' => ['label' => 'Minimal Slate', 'colors' => ['primary' => '#334155', 'secondary' => '#64748b', 'sidebar' => '#0f172a', 'header' => '#f1f5f9', 'button' => '#334155']],
    ];
}

function themeSanitizeHex(mixed $value): ?string
{
    $value = strtolower(trim((string) $value));
    if (preg_match('/^#([0-9a-f]{3})$/', $value, $m) === 1) {
        $value = '#' . $m[1][0] . $m[1][0] . $m[1][1] . $m[1][1] . $m[1][2] . $m[1][2];
    }

    return preg_match('/^#[0-9a-f]{6}$/', $value) === 1 ? $value : null;
}

function themeSanitizeMode(mixed $value): ?string
{
    $value = strtolower(trim((string) $value));

    return in_array($value, THEME_MODES, true) ? $value : null;
}

/** @return array{mode: ?string, colors: array<string, ?string>, version: int} */
function themeFromSettings(array $settings): array
{
    $colors = [];
    foreach (THEME_COLOR_KEYS as $key) {
        $colors[$key] = themeSanitizeHex($settings['theme_' . $key] ?? '');
    }

    return [
        'mode' => themeSanitizeMode($settings['theme_mode'] ?? ''),
        'colors' => $colors,
        'version' => (int) ($settings['theme_version'] ?? 0),
    ];
}

function themeRgb(string $hex): array
{
    return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
}

function themeHex(array $rgb): string
{
    return sprintf('#%02x%02x%02x', ...array_map(static fn ($v) => max(0, min(255, (int) round($v))), $rgb));
}

function themeLuminance(string $hex): float
{
    $linear = static function (int $channel): float {
        $c = $channel / 255;

        return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
    };
    [$r, $g, $b] = themeRgb($hex);

    return 0.2126 * $linear($r) + 0.7152 * $linear($g) + 0.0722 * $linear($b);
}

function themeContrast(string $a, string $b): float
{
    $la = themeLuminance($a);
    $lb = themeLuminance($b);

    return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
}

/** Text colour (white or near-black) with the higher contrast on $background. */
function themeOnColor(string $background): string
{
    return themeContrast($background, '#ffffff') >= themeContrast($background, '#111827') ? '#ffffff' : '#111827';
}

/** Mix $hex towards $target by $amount (0..1). */
function themeMix(string $hex, string $target, float $amount): string
{
    $from = themeRgb($hex);
    $to = themeRgb($target);

    return themeHex([
        $from[0] + ($to[0] - $from[0]) * $amount,
        $from[1] + ($to[1] - $from[1]) * $amount,
        $from[2] + ($to[2] - $from[2]) * $amount,
    ]);
}

/** Moves $hex towards black (light surface) or white (dark surface) until it reads on $surface. */
function themeReadableOn(string $hex, string $surface, float $ratio = 4.5): string
{
    $target = themeLuminance($surface) > 0.4 ? '#000000' : '#ffffff';
    for ($step = 0; $step < 30 && themeContrast($hex, $surface) < $ratio; $step++) {
        $hex = themeMix($hex, $target, 0.1);
    }

    return $hex;
}

/** Hover/active tints that always move away from the base so the states stay visible. */
function themeStates(string $hex): array
{
    $towards = themeLuminance($hex) < 0.03 ? '#ffffff' : '#000000';

    return [
        'hover' => themeMix($hex, $towards, $towards === '#ffffff' ? 0.14 : 0.12),
        'active' => themeMix($hex, $towards, $towards === '#ffffff' ? 0.24 : 0.2),
    ];
}

function themeDarkPalette(): array
{
    return [
        'bg' => '#0f1419',
        'surface' => '#171d25',
        'surface-alt' => '#1f2730',
        'text-primary' => '#e6edf3',
        'text-muted' => '#9fb0bf',
        'border' => '#2c3744',
    ];
}

function themeLightPalette(): array
{
    return [
        'bg' => '#f7faf8',
        'surface' => '#ffffff',
        'surface-alt' => '#eef4f1',
        'text-primary' => '#1a2a24',
        'text-muted' => '#5a6f66',
        'border' => '#e4eee9',
    ];
}

/**
 * Brand fills (headers, hero gradients) run from "deep" to the primary, so one text colour must
 * read on the whole range. Mid tones are darkened until white text reaches 4.5:1; very light
 * colours keep dark text and a gentler deep shade.
 *
 * @return array{0: string, 1: string} [primary fill, deep fill]
 */
function themePrimaryFills(string $primary): array
{
    if (themeContrast($primary, '#ffffff') >= 4.5) {
        return [$primary, themeMix($primary, '#000000', 0.45)];
    }
    if (themeContrast($primary, '#111827') >= 9.0) {
        return [$primary, themeMix($primary, '#000000', 0.1)];
    }
    for ($step = 0; $step < 20 && themeContrast($primary, '#ffffff') < 4.5; $step++) {
        $primary = themeMix($primary, '#000000', 0.06);
    }

    return [$primary, themeMix($primary, '#000000', 0.45)];
}

/**
 * Variables that depend on a chosen colour. $surface is the page surface the colour is read on,
 * so "-text" variants (colour used as text/link) get enough contrast in light and dark mode.
 *
 * @return array<string, string>
 */
function themeColorVariables(array $colors, string $surface): array
{
    $vars = [];
    // Dark surfaces get a stricter target so coloured text stays crisp, not just legal.
    $ratio = themeLuminance($surface) < 0.4 ? 7.0 : 4.5;
    if ($colors['primary'] !== null) {
        [$p, $deep] = themePrimaryFills($colors['primary']);
        $vars['--color-primary'] = $p;
        $vars['--color-primary-deep'] = $deep;
        $vars['--color-primary-mid'] = themeMix($p, $deep, 0.3);
        $vars['--color-primary-text'] = themeReadableOn($colors['primary'], $surface, $ratio);
        $vars['--color-on-primary'] = themeOnColor($p);
        $vars['--color-primary-rgb'] = implode(', ', themeRgb($p));
    }
    if ($colors['secondary'] !== null) {
        $s = $colors['secondary'];
        $vars['--color-secondary'] = $s;
        $vars['--color-secondary-soft'] = themeMix($s, '#ffffff', 0.35);
        $vars['--color-secondary-text'] = themeReadableOn($s, $surface, $ratio);
        $vars['--color-on-secondary'] = themeOnColor($s);
    }
    if ($colors['sidebar'] !== null) {
        $vars['--color-sidebar-bg'] = $colors['sidebar'];
        $vars['--color-on-sidebar'] = themeOnColor($colors['sidebar']);
    }
    if ($colors['header'] !== null) {
        $vars['--color-header-bg'] = $colors['header'];
        $vars['--color-on-header'] = themeOnColor($colors['header']);
    }
    if ($colors['button'] !== null) {
        $b = $colors['button'];
        $states = themeStates($b);
        $vars['--color-button-bg'] = $b;
        $vars['--color-button-hover'] = $states['hover'];
        $vars['--color-button-active'] = $states['active'];
        $vars['--color-on-button'] = themeOnColor($b);
        $vars['--color-on-button-hover'] = themeOnColor($states['hover']);
        $vars['--color-on-button-active'] = themeOnColor($states['active']);
        $vars['--color-button-rgb'] = implode(', ', themeRgb($b));
    }

    return $vars;
}

function themeDeclarations(array $vars): string
{
    $out = '';
    foreach ($vars as $name => $value) {
        $out .= $name . ':' . $value . ';';
    }

    return $out;
}

/** Complete <style> body shared by the public site and the admin panel. */
function themeBaseCss(array $theme): string
{
    $light = themeLightPalette();
    $dark = themeDarkPalette();
    // Light neutrals are not emitted: the stylesheets carry them as var() fallbacks, so the
    // default look stays pixel-identical until an admin picks a colour.
    $lightVars = themeColorVariables($theme['colors'], $light['surface']);
    $darkVars = [
        '--color-danger' => '#f97066',
        '--color-success' => '#47cd89',
        '--color-warning' => '#fdb022',
    ];
    foreach ($dark as $name => $value) {
        $darkVars['--color-' . $name] = $value;
    }
    // Without a saved colour the dark mode still needs light-enough text variants of the defaults.
    $effective = $theme['colors'];
    foreach (themeDefaultColors() as $key => $default) {
        $effective[$key] ??= $default;
    }
    $darkAll = themeColorVariables($effective, $dark['surface']);
    foreach ($darkAll as $name => $value) {
        if ($theme['colors'][str_replace(['--color-', '-text'], '', $name)] ?? null) {
            $darkVars[$name] = $value;
        } elseif (in_array($name, ['--color-primary-text', '--color-secondary-text'], true)) {
            $darkVars[$name] = $value;
        }
    }
    $darkVars += themeColorVariables($theme['colors'], $dark['surface']);

    return ':root{' . themeDeclarations($lightVars) . '}'
        . 'html[data-bs-theme="dark"]{' . themeDeclarations($darkVars) . '}';
}

/** Admin-only rules that map the colour variables onto AdminLTE / Bootstrap. */
function themeAdminCss(array $theme): string
{
    $c = $theme['colors'];
    $css = '';
    if ($c['primary'] !== null) {
        $css .= 'html{--bs-primary:var(--color-primary);--bs-primary-rgb:var(--color-primary-rgb);--bs-link-color:var(--color-primary-text);--bs-link-color-rgb:var(--color-primary-rgb);--bs-link-hover-color:var(--color-primary-deep);}'
            . 'html[data-bs-theme="dark"]{--bs-link-color:var(--color-primary-text);--bs-link-hover-color:var(--color-primary-text);}'
            . '.text-bg-primary,.bg-primary{color:var(--color-on-primary)!important;background-color:var(--color-primary)!important;}'
            . '.text-primary{color:var(--color-primary-text)!important;}'
            . '.form-control:focus,.form-select:focus{border-color:var(--color-primary);box-shadow:0 0 0 .25rem rgba(var(--color-primary-rgb),.25);}'
            . '.form-check-input:checked{background-color:var(--color-primary);border-color:var(--color-primary);}'
            . '.page-item.active .page-link{background-color:var(--color-primary);border-color:var(--color-primary);color:var(--color-on-primary);}';
    }
    if ($c['button'] !== null) {
        $css .= '.btn-primary{--bs-btn-bg:var(--color-button-bg);--bs-btn-border-color:var(--color-button-bg);--bs-btn-color:var(--color-on-button);'
            . '--bs-btn-hover-bg:var(--color-button-hover);--bs-btn-hover-border-color:var(--color-button-hover);--bs-btn-hover-color:var(--color-on-button-hover);'
            . '--bs-btn-active-bg:var(--color-button-active);--bs-btn-active-border-color:var(--color-button-active);--bs-btn-active-color:var(--color-on-button-active);'
            . '--bs-btn-disabled-bg:var(--color-button-bg);--bs-btn-disabled-border-color:var(--color-button-bg);--bs-btn-disabled-color:var(--color-on-button);'
            . '--bs-btn-focus-shadow-rgb:var(--color-button-rgb);}'
            . '.btn-outline-primary{--bs-btn-color:var(--color-primary-text,var(--color-button-bg));--bs-btn-border-color:var(--color-button-bg);'
            . '--bs-btn-hover-bg:var(--color-button-bg);--bs-btn-hover-border-color:var(--color-button-bg);--bs-btn-hover-color:var(--color-on-button);'
            . '--bs-btn-active-bg:var(--color-button-active);--bs-btn-active-border-color:var(--color-button-active);--bs-btn-active-color:var(--color-on-button-active);}';
    }
    if ($c['sidebar'] !== null) {
        $on = themeOnColor($c['sidebar']);
        $tint = $on === '#ffffff' ? 'rgba(255,255,255,.12)' : 'rgba(0,0,0,.1)';
        $css .= '.app-sidebar.app-sidebar{background-color:var(--color-sidebar-bg)!important;'
            . '--lte-sidebar-color:var(--color-on-sidebar);--lte-sidebar-hover-color:var(--color-on-sidebar);--lte-sidebar-active-color:var(--color-on-sidebar);'
            . '--lte-sidebar-menu-active-color:var(--color-on-sidebar);--lte-sidebar-submenu-color:var(--color-on-sidebar);'
            . '--lte-sidebar-submenu-hover-color:var(--color-on-sidebar);--lte-sidebar-submenu-active-color:var(--color-on-sidebar);'
            . '--lte-sidebar-header-color:var(--color-on-sidebar);'
            . '--lte-sidebar-hover-bg:' . $tint . ';--lte-sidebar-menu-active-bg:' . $tint . ';--lte-sidebar-submenu-hover-bg:' . $tint . ';--lte-sidebar-submenu-active-bg:' . $tint . ';'
            . 'color:var(--color-on-sidebar);}'
            . '.app-sidebar .sidebar-brand{background-color:var(--color-sidebar-bg)!important;border-bottom-color:' . $tint . '!important;}'
            . '.app-sidebar .brand-text,.app-sidebar .nav-header{color:var(--color-on-sidebar)!important;}';
    }
    if ($c['header'] !== null) {
        $css .= '.app-header.navbar{background-color:var(--color-header-bg)!important;color:var(--color-on-header);'
            . '--bs-navbar-color:var(--color-on-header);--bs-navbar-hover-color:var(--color-on-header);--bs-navbar-active-color:var(--color-on-header);--bs-nav-link-color:var(--color-on-header);--bs-nav-link-hover-color:var(--color-on-header);}'
            . '.app-header .nav-link,.app-header .navbar-nav .nav-link,.app-header .nav-link .bi,.app-header .navbar-text{color:var(--color-on-header)!important;}';
    }

    return $css;
}

/**
 * Applies the saved default mode before first paint. $respectUser keeps the admin's own toggle
 * (localStorage) until the saved theme changes, which is tracked through the theme version.
 */
/** Print and client-side PDF (html2canvas) output always render in light mode. */
const THEME_LIGHT_OUTPUT_JS = '(function(){var r=document.documentElement,s=null;function to(){if(s===null&&r.getAttribute("data-bs-theme")==="dark"){s="dark";r.setAttribute("data-bs-theme","light");r.style.colorScheme="light";}}function back(){if(s){r.setAttribute("data-bs-theme",s);r.style.colorScheme=s;s=null;}}addEventListener("beforeprint",to);addEventListener("afterprint",back);if(matchMedia){var p=matchMedia("print"),h=function(e){e.matches?to():back();};if(p.addEventListener)p.addEventListener("change",h);}var w;try{Object.defineProperty(window,"html2canvas",{configurable:true,get:function(){return w;},set:function(f){w=typeof f==="function"?function(el,o){o=o||{};var oc=o.onclone;o.onclone=function(d){d.documentElement.setAttribute("data-bs-theme","light");d.documentElement.style.colorScheme="light";return oc&&oc.apply(this,arguments);};return f.call(this,el,o);}:f;}});}catch(e){}})();';

function themeBootScript(array $theme, bool $respectUser): string
{
    $mode = $theme['mode'];
    $version = (int) $theme['version'];
    if ($respectUser) {
        $mode ??= 'system';

        return THEME_LIGHT_OUTPUT_JS . '(function(){try{var v="' . $version . '";if(localStorage.getItem("bmlhs-theme-ver")!==v){localStorage.removeItem("lte-theme");localStorage.setItem("bmlhs-theme-ver",v);}}catch(e){}'
            . 'var m="' . $mode . '",r=document.documentElement;if(m==="system"){m=matchMedia("(prefers-color-scheme: dark)").matches?"dark":"light";}'
            . 'r.setAttribute("data-bs-theme",m);})();';
    }
    $mode ??= 'light';

    return THEME_LIGHT_OUTPUT_JS . '(function(){var m="' . $mode . '",r=document.documentElement;'
        . 'function a(){var d=m==="system"?matchMedia("(prefers-color-scheme: dark)").matches:m==="dark";r.setAttribute("data-bs-theme",d?"dark":"light");r.style.colorScheme=d?"dark":"light";}'
        . 'a();if(m==="system"&&matchMedia){var q=matchMedia("(prefers-color-scheme: dark)");if(q.addEventListener)q.addEventListener("change",a);}})();';
}

function themeSchemaColumns(PDO $db): void
{
    ensureColumn($db, 'school_settings', 'theme_mode', 'VARCHAR(10) DEFAULT NULL');
    foreach (THEME_COLOR_KEYS as $key) {
        ensureColumn($db, 'school_settings', 'theme_' . $key, 'VARCHAR(7) DEFAULT NULL');
    }
    ensureColumn($db, 'school_settings', 'theme_version', 'INT NOT NULL DEFAULT 0');
}

/** Saves the theme; null mode/colours mean "built-in default". Returns the stored theme. */
function themeSave(PDO $db, ?string $mode, array $colors): array
{
    themeSchemaColumns($db);
    $id = $db->query('SELECT id FROM school_settings ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($id === false) {
        throw new RuntimeException('School settings have not been created yet.');
    }
    $sets = ['theme_mode = :mode', 'theme_version = theme_version + 1'];
    $params = [':mode' => $mode, ':id' => $id];
    foreach (THEME_COLOR_KEYS as $key) {
        $sets[] = 'theme_' . $key . ' = :c_' . $key;
        $params[':c_' . $key] = $colors[$key] ?? null;
    }
    $db->prepare('UPDATE school_settings SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);

    return themeFromSettings(schoolSettings($db));
}
