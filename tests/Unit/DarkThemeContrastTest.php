<?php

/**
 * Relative luminance (WCAG 2.x) of an `hsl(H S% L%)` colour.
 */
function relativeLuminance(string $hsl): float
{
    [$hue, $saturation, $lightness] = sscanf($hsl, 'hsl(%f %f%% %f%%)');
    $saturation /= 100;
    $lightness /= 100;
    $chroma = $saturation * min($lightness, 1 - $lightness);

    $channel = function (int $offset) use ($hue, $lightness, $chroma): float {
        $k = fmod($offset + $hue / 30, 12);
        $value = $lightness - $chroma * max(-1, min($k - 3, 9 - $k, 1));

        return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    };

    return 0.2126 * $channel(0) + 0.7152 * $channel(8) + 0.0722 * $channel(4);
}

test('control borders in the dark theme reach 3:1 against the surfaces they sit on', function (string $surface) {
    $css = file_get_contents(__DIR__.'/../../resources/css/app.css');
    preg_match('/^\.dark \{(.*?)^\}/ms', $css, $dark);
    preg_match_all('/--([\w-]+): (hsl\([^)]*\));/', $dark[1], $matches);
    $tokens = array_combine($matches[1], $matches[2]);

    $border = relativeLuminance($tokens['input']);
    $behind = relativeLuminance($tokens[$surface]);

    expect((max($border, $behind) + 0.05) / (min($border, $behind) + 0.05))->toBeGreaterThanOrEqual(3.0);
})->with(['card', 'background', 'secondary']);
