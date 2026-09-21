<?php

namespace Magicoli\AssistantMcpEngine\Support\Colors;

/**
 * Extends Filament's own Color rather than wrapping it: every constant (Fuchsia, Red, ...) and
 * method (all(), ...) stays reachable through this one class, and a future format this app needs
 * to accept (hex, rgb — not needed today) has a natural home to grow into.
 */
class Color extends \Filament\Support\Colors\Color
{
    /**
     * Every real Color palette is keyed by exactly these shades: the only reliable way to tell "this
     * array is one color" from "this array is a list of colors" (a plain list like ['Red', 'Green'] also
     * has integer keys).
     */
    private const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /**
     * Converts a named Tailwind palette ('Fuchsia'), an already-resolved Color (shade => value), or an
     * array of either into the shade => value shape Filament's ->colors() expects. Purely a converter: it
     * reads no config, and the caller decides what to pass and what a blank result means.
     *
     * @param  string|array<int|string, mixed>|null  $color
     * @return array<int|string, mixed>|null
     */
    public static function normalize(string|array|null $color): ?array
    {
        if (blank($color)) {
            return null;
        }

        if (is_string($color)) {
            return static::all()[strtolower($color)] ?? null;
        }

        // Already a resolved Color: shade => value, keyed by exactly the palette's own shades.
        if (array_keys($color) === self::SHADES) {
            return $color;
        }

        // A collection of colors (e.g. ['primary' => 'Red', 'gray' => static::Zinc]) — normalize
        // each one on its own terms.
        return collect($color)
            ->map(fn (string|array|null $value): ?array => static::normalize($value))
            ->filter()
            ->all();
    }
}
