<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Support\Facades\File;

/**
 * The languages the app speaks: the locale directories under lang/, ordered by config('app.locales').
 * The set is derived, not declared, so a language cannot stop being offered because a list was not
 * updated; config('app.locales') only puts some first. Labels come from PHP's ICU data
 * (Locale::getDisplayLanguage()).
 */
class LocaleOptions
{
    /**
     * Locale codes for the navigation switcher, app default first. The order matters: LanguageSwitch's
     * detection calls Symfony's getPreferredLanguage($locales), which returns the FIRST offered locale
     * when the browser asks for none of them, so the default at the head is what makes it the last resort.
     *
     * @return array<int, string>
     */
    public static function switcherCodes(): array
    {
        $default = config('app.locale', 'en');

        return collect(static::supportedLocales())
            ->unique()
            ->sortBy(fn (string $locale): int => $locale === $default ? 0 : 1)
            ->values()
            ->all();
    }

    /**
     * Every supported locale code, config('app.locales') first; a locale left out of that list still
     * appears, after the listed ones.
     *
     * @return array<int, string>
     */
    public static function supportedLocales(): array
    {
        $default = config('app.locale', 'en');

        // lang/vendor holds published package translations, keyed by package, not by locale.
        $locales = collect(File::directories(lang_path()))
            ->map(fn (string $path): string => basename($path))
            ->reject(fn (string $locale): bool => $locale === 'vendor');

        $active_locales = $locales->push($default)->unique()->sort()->values()->all();

        return collect(config('app.locales', [$default]))
            ->concat($active_locales)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Options for language Select fields, each locale named in its own language: the reader's locale may
     * not resolve a foreign label in ICU, and native names need no resolving.
     *
     * @return array<string, string> locale code => native display name
     */
    public static function localesNative(): array
    {
        return collect(static::supportedLocales())
            ->mapWithKeys(fn (string $code): array => [
                $code => \Str::ucfirst(\Locale::getDisplayLanguage($code, $code)),
            ])
            ->all();
    }
}
