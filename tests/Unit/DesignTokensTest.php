<?php

/** @return array{light: array<string, string>, dark: array<string, string>} */
function colourTokens(): array
{
    [$light, $dark] = explode(".dark {\n", file_get_contents(__DIR__.'/../../resources/css/app.css'), 2);
    $read = function (string $css): array {
        preg_match_all('/--color-([\w-]+): (#[0-9a-f]{6})/', $css, $found);

        return array_combine($found[1], $found[2]);
    };

    return ['light' => $read($light), 'dark' => array_merge($read($light), $read($dark))];
}

function contrast(string $first, string $second): float
{
    $luminance = function (string $hex): float {
        [$red, $green, $blue] = array_map(function (string $pair) {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    };
    $values = [$luminance($first), $luminance($second)];

    return (max($values) + 0.05) / (min($values) + 0.05);
}

test('text and controls meet WCAG AA contrast', function (string $theme) {
    $colour = colourTokens()[$theme];
    $pairs = [
        ['ink', 'surface', 4.5], ['ink', 'canvas', 4.5], ['ink', 'sunken', 4.5],
        ['muted', 'surface', 4.5], ['muted', 'canvas', 4.5], ['muted', 'sunken', 4.5],
        ['on-brand', 'brand', 4.5], ['on-brand', 'brand-hover', 4.5], ['brand-ink', 'surface', 4.5],
        ['control', 'surface', 3], ['danger', 'surface', 3],
    ];

    foreach (['brand', 'success', 'warning', 'danger', 'info', 'violet'] as $status) {
        $pairs[] = ["{$status}-ink", "{$status}-soft", 4.5];
    }

    foreach ($pairs as [$text, $background, $minimum]) {
        expect(contrast($colour[$text], $colour[$background]))->toBeGreaterThanOrEqual($minimum, "{$text} on {$background} ({$theme})");
    }
})->with(['light', 'dark']);
