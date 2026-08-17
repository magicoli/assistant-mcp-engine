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
     * Every real Color palette is keyed by exactly these shades — the only reliable way to tell
     * "this array already IS one color" apart from "this array is a list/map OF colors". Keys
     * alone being integers isn't enough: a plain list like ['Red', 'Green', 'Blue'] also has
     * integer keys (0, 1, 2), and needs converting like anything else, not passed through as-is.
     */
    private const SHADES = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /**
     * Converts a named Tailwind palette (a string like 'Fuchsia'), an already-resolved Color
     * (shade => value), or an array of either into the shade => value shape Filament's own
     * ->colors() expects — never a raw rgb()/oklch() value.
     *
     * Purely a converter: it never reads config() or anything else itself, and treats every
     * entry the same way regardless of what key it's under — a caller decides what to pass it
     * and what a blank/invalid result means for that one.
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
