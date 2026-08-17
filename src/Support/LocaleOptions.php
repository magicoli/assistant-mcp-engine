<?php

namespace Magicoli\AssistantMcpEngine\Support;

use Illuminate\Support\Facades\File;

/**
 * The languages the app speaks: the locale directories under lang/, in the display order given
 * by config('app.locales').
 *
 * The set is still derived, not declared: every directory under lang/ is supported whether or
 * not config('app.locales') mentions it, so a language cannot silently stop being offered just
 * because nobody updated a list. config('app.locales') only lets a project put a few languages
 * first — English before French before whatever else lang/ happens to contain — which the plain
 * directory scan, alphabetical by construction, cannot express on its own.
 *
 * Labels come from PHP's own ICU locale data (Locale::getDisplayLanguage()), so there is no
 * hand-kept code-to-name map to fall out of date — nobody has to know that 'zh' is Mandarin.
 */
class LocaleOptions
{
    /**
     * Locale codes for the navigation switcher, app default first.
     *
     * The order is load-bearing, not cosmetic: LanguageSwitch's detection step calls Symfony's
     * request->getPreferredLanguage($locales), which returns the FIRST offered locale when the
     * browser asks for none of them — it never returns null, so the later config('app.locale')
     * link in that same fallback chain is unreachable. Putting the default at the head of the
     * list is what actually makes it the last resort, after the browser has had its say.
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
     * Every supported locale code, config('app.locales') first — a locale added to lang/ but
     * left out of config('app.locales') still appears, just after the ones a project chose to
     * list, so a missing config entry never removes a language, only its priority.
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
     * Options for language Select fields, each locale named in ITS OWN language rather than the
     * reader's — the reader's app()->getLocale() is not guaranteed to be one ICU can resolve a
     * foreign label in, and native names need no resolving at all.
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
