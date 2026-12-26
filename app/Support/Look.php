<?php

namespace App\Support;

/** What a super admin can choose for the look of the product: ready main colours, and the letters of titles and of texts. */
class Look
{
    /** White words stand on the main colour, dark ones on the second. */
    public const THEMES = [
        ['name' => 'Slate', 'main' => '#2A3150', 'accent' => '#F28C28'], ['name' => 'Ink', 'main' => '#1F3A6B', 'accent' => '#E3B04B'],
        ['name' => 'Rosewood', 'main' => '#5A2433', 'accent' => '#E8B45A'], ['name' => 'Walnut', 'main' => '#4B3426', 'accent' => '#F2B950'],
        ['name' => 'Plum', 'main' => '#4A2A5E', 'accent' => '#F0A6B8'], ['name' => 'Board green', 'main' => '#17503B', 'accent' => '#F28C28'],
    ];

    /** Letters of titles. Kindergartens and coaching centres start with Baloo Da 2 (Desk of the app decides), everybody else with these. */
    public const DEFAULT_HEADING = 'google';

    public const DEFAULT = 'google';

    /** @var array<string, mixed>|null */
    private static ?array $kept = null;

    /** The list the app is built with: ui/src/fonts.json. The files lie in public/fonts. @return array<string, array<string, mixed>> */
    public static function fonts(bool $forText = false): array
    {
        self::$kept ??= json_decode((string) file_get_contents(base_path('ui/src/fonts.json')), true);

        return $forText ? array_filter(self::$kept['fonts'], fn (array $font): bool => ! ($font['heading'] ?? false)) : self::$kept['fonts'];
    }

    /** @return array<string, string> key and name, for a list to choose from */
    public static function names(bool $forText): array
    {
        return array_map(fn (array $font): string => $font['name'], self::fonts($forText));
    }

    /** @return array<string, string> key and address, for the preview */
    public static function files(): array
    {
        return array_map(fn (array $font): string => url('fonts/'.$font['files'][0]['file']), self::fonts());
    }

    /** What a page loads for the chosen letters. @return array{body: string, heading: string, stack: string, heading_stack: string, faces: list<array<string, string>>} */
    public static function letters(?string $body, ?string $heading): array
    {
        $body = isset(self::fonts(true)[$body]) ? $body : self::DEFAULT;
        $heading = isset(self::fonts()[$heading]) ? $heading : self::DEFAULT_HEADING;
        $faces = [];
        foreach (array_unique([$body, $heading]) as $key) {
            foreach (self::fonts()[$key]['files'] as $file) {
                $faces[] = ['family' => self::fonts()[$key]['name'], 'weight' => $file['weight'], 'url' => url('fonts/'.$file['file']), 'range' => self::$kept['ranges'][$file['set']]];
            }
        }

        return ['body' => $body, 'heading' => $heading, 'stack' => "'".self::fonts()[$body]['name']."'", 'heading_stack' => "'".self::fonts()[$heading]['name']."'", 'faces' => $faces];
    }

    /** How well one colour is read on another, as WCAG counts it: from 1 to 21, and words need 4.5. */
    public static function contrast(string $a, string $b): float
    {
        $light = function (string $colour): float {
            $parts = array_map(function (string $part): float {
                $c = hexdec($part) / 255;

                return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($colour, '#'), 2));

            return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
        };
        [$x, $y] = [$light($a), $light($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
