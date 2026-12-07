<?php

declare(strict_types = 1);

namespace JohannSchopplich\Helpers;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\Languages;
use Kirby\Cms\Page;
use Kirby\Cms\Url;

final readonly class PageLanguages
{
    /**
     * Returns the languages the page is translated into. Kirby renders a
     * missing translation from the default language, so a URL in any other
     * language would only duplicate the default page. A page without any
     * content, such as a virtual page without content props, exists in no
     * language yet renders in every one, so it counts as translated into all.
     */
    public static function of(Page $page): Languages
    {
        $languages = App::instance()->languages();
        $translatedLanguages = $languages->filter(
            fn ($language) => $page->translation($language->code())->exists()
        );

        return $translatedLanguages->isEmpty() ? $languages : $translatedLanguages;
    }

    public static function published(Page $page): Languages
    {
        $kirby = App::instance();
        $excludeLanguages = $kirby->option('johannschopplich.helpers.sitemap.exclude.languages', []);

        if ($excludeLanguages instanceof Closure) {
            $excludeLanguages = $excludeLanguages();
        }

        return self::of($page)->filter(
            // An excluded default language stays, since the `x-default` alternate hinges on it.
            fn ($language) => $language->isDefault() || !in_array($language->code(), $excludeLanguages, true)
        );
    }

    /** A Kirby language code such as `jp` need not be a valid `hreflang` value. */
    public static function hreflang(string $languageCode): string
    {
        return App::instance()->option('johannschopplich.helpers.hreflang', [])[$languageCode] ?? $languageCode;
    }

    /**
     * @return array<string, string>
     */
    public static function alternates(Page $page, array|null $urlOptions = null): array
    {
        $kirby = App::instance();

        if (!$kirby->multilang()) {
            return [];
        }

        $languages = self::published($page);
        $alternates = [];

        foreach ($languages as $language) {
            $url = $page->url($language->code());
            $alternates[$language->code()] = $urlOptions === null ? $url : Url::to($url, $urlOptions);
        }

        $defaultLanguage = $kirby->defaultLanguage();

        if ($languages->has($defaultLanguage->code())) {
            // Google designed `x-default` for a home page that redirects by browser language, which only the bare site root does.
            $alternates['x-default'] = $page->isHomePage() && $urlOptions === null && self::hasLanguageDetectingRoot()
                ? $kirby->url()
                : $alternates[$defaultLanguage->code()];
        }

        return $alternates;
    }

    /** Mirrors the browser-language redirect of Kirby's `LanguageRoutes::home()`. */
    private static function hasLanguageDetectingRoot(): bool
    {
        $kirby = App::instance();

        if ($kirby->option('languages.detect') !== true) {
            return false;
        }

        $rootLanguages = $kirby->languages()->filter('baseurl', $kirby->url());
        $rootLanguage = match ($rootLanguages->count()) {
            0 => null,
            1 => $rootLanguages->first(),
            default => $kirby->defaultLanguage(),
        };

        return $rootLanguage !== null && $kirby->url() !== $rootLanguage->url();
    }
}
