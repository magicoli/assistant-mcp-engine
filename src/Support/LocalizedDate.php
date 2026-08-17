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
     * ICU patterns and PHP date() tokens don't overlap — translate the handful of symbols a
     * SHORT date pattern can contain (ICU 'dd/MM/y' -> PHP 'd/m/Y'). Every year width maps to
     * a 4-digit 'Y': ICU's SHORT pattern is 2-digit in some locales (en is 'M/d/yy'), and an
     * ambiguous "31/07/26" is worse than a slightly longer column.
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
