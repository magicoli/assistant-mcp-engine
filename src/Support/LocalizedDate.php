<?php

namespace Magicoli\AssistantMcpEngine\Support;

use IntlDateFormatter;

/**
 * Date formats follow the active locale, everywhere — tables, infolists and form pickers alike.
 * Derived from ICU rather than a hand-kept map, so a locale we add later is handled without
 * touching this class.
 */
class LocalizedDate
{
    /** PHP date format for a date, in the active locale (e.g. "d/m/Y" for fr, "m/d/Y" for en). */
    public static function date(): string
    {
        return static::fromIcu(
            (new IntlDateFormatter(app()->getLocale(), IntlDateFormatter::SHORT, IntlDateFormatter::NONE))
                ->getPattern()
        );
    }

    /** PHP date format for a date and time, in the active locale. */
    public static function dateTime(): string
    {
        return static::date().' H:i';
    }

    /**
     * Translates the symbols a SHORT ICU pattern can contain into PHP date() tokens ('dd/MM/y' ->
     * 'd/m/Y'). Every year width maps to a 4-digit 'Y': some locales have a 2-digit short year (en is
     * 'M/d/yy'), and an ambiguous "31/07/26" is worse than a longer column.
     */
    private static function fromIcu(string $pattern): string
    {
        return strtr($pattern, [
            'dd' => 'd',
            'd' => 'j',
            'MMMM' => 'F',
            'MMM' => 'M',
            'MM' => 'm',
            'M' => 'n',
            'yyyy' => 'Y',
            'yy' => 'Y',
            'y' => 'Y',
        ]);
    }
}
