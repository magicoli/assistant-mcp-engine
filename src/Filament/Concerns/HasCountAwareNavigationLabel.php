<?php

namespace Magicoli\AssistantMcpEngine\Filament\Concerns;

/**
 * "N Accounts" only makes sense from two records on: a single record keeps its own name. It also
 * replaces Filament's getNavigationLabel() default, which runs the plural label through
 * Str::ucwords() and turns "Connecteurs de réservation" into "Connecteurs De Réservation".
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
     * Counts the records getEloquentQuery() would list, already scoped on every resource using this
     * trait. Override only for a different count.
     */
    public static function navigationRecordCount(): int
    {
        return static::getEloquentQuery()->count();
    }
}
