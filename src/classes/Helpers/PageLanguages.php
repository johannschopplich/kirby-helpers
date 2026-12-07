<?php

declare(strict_types = 1);

namespace JohannSchopplich\Helpers;

use Closure;
use Kirby\Cms\App;
use Kirby\Cms\Languages;
use Kirby\Cms\Page;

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

    /**
     * Returns the languages the page is published in: its translations
     * without the `sitemap.exclude.languages` option, which never drops the
     * default language.
     */
    public static function published(Page $page): Languages
    {
        $kirby = App::instance();
        $excludeLanguages = $kirby->option('johannschopplich.helpers.sitemap.exclude.languages', []);

        if ($excludeLanguages instanceof Closure) {
            $excludeLanguages = $excludeLanguages();
        }

        return self::of($page)->filter(
            fn ($language) => $language->isDefault() || !in_array($language->code(), $excludeLanguages, true)
        );
    }

    /**
     * Returns the page's `hreflang` alternates as URLs keyed by language code,
     * with an `x-default` entry when the page is published in the default
     * language. On a site without languages, the list is empty.
     *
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
            $alternates[$language->code()] = $page->urlForLanguage($language->code(), $urlOptions);
        }

        $defaultLanguage = $kirby->defaultLanguage();

        if ($languages->has($defaultLanguage->code())) {
            $alternates['x-default'] = $alternates[$defaultLanguage->code()];
        }

        return $alternates;
    }
}
