<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

/**
 * "N Accounts" only means something once N is at least 2 — a single record's own name
 * reads oddly pluralized in a nav item you're about to click into. First built for
 * MailAccountResource, generalized here for every resource whose list can legitimately
 * hold just one row.
 *
 * Also fixes Filament's own getNavigationLabel() default along the way: it runs the plural
 * label through Str::ucwords(), correct for a single English/Dutch word (Skills, Memories)
 * but wrong for a multi-word French one — confirmed the hard way, "Connecteurs de
 * réservation" became "Connecteurs De Réservation".
 */
trait HasCountAwareNavigationLabel
{
    // Overrides the METHOD, not Resource's own $hasTitleCaseModelLabel property — a trait
    // can't redeclare a property the class already inherits with a different default
    // (PHP treats that as an incompatible composition and fatals), but overriding the
    // method that reads it is fine.
    public static function hasTitleCaseModelLabel(): bool
    {
        return false;
    }

    public static function getNavigationLabel(): string
    {
        return static::navigationRecordCount() <= 1
            ? static::getModelLabel()
            : static::getPluralModelLabel();
    }

    /**
     * getEloquentQuery() is already correctly scoped on every resource that could use this
     * trait (by tenant, by user...) — reusing it here is what makes navigationRecordCount()
     * need no per-resource override at all. A resource only overrides this if it genuinely
     * needs a DIFFERENT count than "how many records I'd actually list" (none currently do).
     */
    public static function navigationRecordCount(): int
    {
        return static::getEloquentQuery()->count();
    }
}
