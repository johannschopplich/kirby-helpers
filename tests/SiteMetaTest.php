<?php

declare(strict_types = 1);

use JohannSchopplich\Helpers\SiteMeta;
use Kirby\Cms\App;
use Kirby\Cms\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SiteMetaTest extends TestCase
{
    protected function tearDown(): void
    {
        App::destroy();
    }

    private function app(array $options = []): App
    {
        return new App(array_merge([
            'roots' => ['index' => __DIR__],
            'urls' => ['index' => 'https://example.com'],
            'site' => [
                'content' => ['title' => 'Test Site'],
                'children' => [
                    ['slug' => 'about', 'template' => 'default', 'content' => ['title' => 'About']],
                    ['slug' => 'contact', 'template' => 'contact', 'content' => ['title' => 'Contact']],
                ],
            ],
        ], $options));
    }

    #[Test]
    public function robots_returns_a_text_response(): void
    {
        $this->app();

        $this->assertSame('text/plain', SiteMeta::robots()->type());
    }

    #[Test]
    public function robots_lists_the_sitemap_url(): void
    {
        $this->app();
        $body = SiteMeta::robots()->body();

        $this->assertStringContainsString('User-agent: *', $body);
        $this->assertStringContainsString('Allow: /', $body);
        $this->assertStringContainsString('Sitemap: https://example.com/sitemap.xml', $body);
    }

    #[Test]
    public function sitemap_renders_a_valid_urlset(): void
    {
        $this->app();
        $response = SiteMeta::sitemap();
        $body = $response->body();

        $this->assertSame('application/xml', $response->type());
        $this->assertStringContainsString('<?xml version="1.0" encoding="UTF-8"?>', $body);
        $this->assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"', $body);
        $this->assertStringContainsString('</urlset>', $body);
        $this->assertStringContainsString('<loc>https://example.com/about</loc>', $body);
        $this->assertStringContainsString('<lastmod>', $body);
        $this->assertStringContainsString('<priority>', $body);
    }

    #[Test]
    public function sitemap_renders_the_priority_with_a_single_decimal(): void
    {
        $this->app();

        $this->assertMatchesRegularExpression('/<priority>0\.\d<\/priority>/', SiteMeta::sitemap()->body());
    }

    #[Test]
    public function includes_changefreq_when_set(): void
    {
        $this->app([
            'site' => [
                'children' => [
                    ['slug' => 'about', 'template' => 'default', 'content' => ['title' => 'About', 'changefreq' => 'weekly']],
                ],
            ],
        ]);

        $this->assertStringContainsString('<changefreq>weekly</changefreq>', SiteMeta::sitemap()->body());
    }

    #[Test]
    public function excludes_pages_by_their_template(): void
    {
        $this->app([
            'options' => ['johannschopplich.helpers.sitemap.exclude.templates' => ['contact']],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('/about', $body);
        $this->assertStringNotContainsString('/contact', $body);
    }

    /** @return array<string, array{0: string}> */
    public static function exclusionKinds(): array
    {
        return ['as array' => ['array'], 'as callable' => ['callable']];
    }

    #[Test]
    #[DataProvider('exclusionKinds')]
    public function excludes_pages(string $kind): void
    {
        $exclude = $kind === 'callable' ? fn () => ['hidden-page'] : ['hidden-page'];

        $this->app([
            'site' => [
                'children' => [
                    ['slug' => 'about', 'template' => 'default', 'content' => ['title' => 'About']],
                    ['slug' => 'hidden-page', 'template' => 'default', 'content' => ['title' => 'Hidden']],
                ],
            ],
            'options' => ['johannschopplich.helpers.sitemap.exclude.pages' => $exclude],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('/about', $body);
        $this->assertStringNotContainsString('hidden-page', $body);
    }

    #[Test]
    public function excludes_pages_by_a_pattern_containing_an_exclamation_mark(): void
    {
        $this->app([
            'options' => ['johannschopplich.helpers.sitemap.exclude.pages' => ['(?!about).*']],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('/about', $body);
        $this->assertStringNotContainsString('/contact', $body);
    }

    #[Test]
    public function excludes_pages_via_the_blueprint_option(): void
    {
        $this->app([
            'blueprints' => [
                'pages/hidden' => ['options' => ['sitemap' => false]],
            ],
            'site' => [
                'children' => [
                    ['slug' => 'about', 'template' => 'default', 'content' => ['title' => 'About']],
                    ['slug' => 'secret', 'template' => 'hidden', 'content' => ['title' => 'Secret']],
                ],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('/about', $body);
        $this->assertStringNotContainsString('secret', $body);
    }

    #[Test]
    public function sitemap_lists_every_language_version_as_its_own_entry(): void
    {
        $this->app([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [
                    [
                        'slug' => 'about',
                        'translations' => [
                            ['code' => 'en', 'content' => ['title' => 'About']],
                            ['code' => 'de', 'content' => ['title' => 'Über uns'], 'slug' => 'ueber-uns'],
                        ],
                    ],
                ],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('xmlns:xhtml="http://www.w3.org/1999/xhtml"', $body);
        $this->assertStringContainsString('<loc>https://example.com/en/about</loc>', $body);
        $this->assertStringContainsString('<loc>https://example.com/de/ueber-uns</loc>', $body);

        // Each entry carries the full set of alternates, its own URL included.
        $this->assertSame(2, substr_count($body, 'hreflang="en" href="https://example.com/en/about"'));
        $this->assertSame(2, substr_count($body, 'hreflang="de" href="https://example.com/de/ueber-uns"'));
        $this->assertSame(2, substr_count($body, 'hreflang="x-default" href="https://example.com/en/about"'));
    }

    #[Test]
    public function sitemap_points_x_default_at_the_default_language_whatever_the_current_one(): void
    {
        $app = $this->app([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [['slug' => 'about']],
            ],
        ]);
        $app->setCurrentLanguage('de');

        $this->assertStringContainsString('hreflang="x-default" href="https://example.com/en/about"', SiteMeta::sitemap()->body());
    }

    #[Test]
    public function sitemap_points_x_default_of_the_home_page_at_the_site_root_with_languages_detect(): void
    {
        $this->app([
            'options' => ['languages.detect' => true],
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [['slug' => 'home']],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertSame(2, substr_count($body, 'hreflang="x-default" href="https://example.com"'));
        $this->assertStringContainsString('<loc>https://example.com/en</loc>', $body);
    }

    #[Test]
    public function sitemap_leaves_x_default_out_when_the_default_language_has_no_content(): void
    {
        $this->app([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [
                    [
                        'slug' => 'nur-deutsch',
                        'translations' => [
                            ['code' => 'de', 'content' => ['title' => 'Nur Deutsch']],
                        ],
                    ],
                ],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('<loc>https://example.com/de/nur-deutsch</loc>', $body);
        $this->assertStringNotContainsString('<loc>https://example.com/en/nur-deutsch</loc>', $body);
        $this->assertStringNotContainsString('hreflang="x-default"', $body);
    }

    #[Test]
    public function sitemap_reads_lastmod_per_language(): void
    {
        $this->app([
            'pageModels' => ['per-language-mod' => PageWithModifiedPerLanguage::class],
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [['slug' => 'about', 'template' => 'per-language-mod']],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString("<loc>https://example.com/en/about</loc>\n  <lastmod>2026-01-01</lastmod>", $body);
        $this->assertStringContainsString("<loc>https://example.com/de/about</loc>\n  <lastmod>2026-02-02</lastmod>", $body);
    }

    #[Test]
    public function sitemap_encodes_an_ampersand_in_the_alternate_urls(): void
    {
        $this->app([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [['slug' => 'a&b']],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('hreflang="de" href="https://example.com/de/a&#38;b"', $body);
        $this->assertStringContainsString('hreflang="x-default" href="https://example.com/en/a&#38;b"', $body);
    }

    #[Test]
    public function sitemap_maps_a_language_code_to_its_hreflang_option_value(): void
    {
        $this->app([
            'options' => ['johannschopplich.helpers.hreflang' => ['jp' => 'ja']],
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'jp', 'name' => '日本語', 'locale' => 'ja_JP.UTF-8'],
            ],
            'site' => [
                'children' => [['slug' => 'about']],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('hreflang="ja" href="https://example.com/jp/about"', $body);
    }

    #[Test]
    public function sitemap_leaves_an_untranslated_language_out_of_the_alternates(): void
    {
        $this->app([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [
                    [
                        'slug' => 'only-english',
                        'translations' => [
                            ['code' => 'en', 'content' => ['title' => 'Only English']],
                        ],
                    ],
                ],
            ],
        ]);

        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('hreflang="en"', $body);
        $this->assertStringNotContainsString('hreflang="de"', $body);
    }

    /**
     * A virtual page without content props has no translation in any
     * language, not even the default one.
     */
    #[Test]
    public function sitemap_keeps_every_alternate_of_a_page_without_content(): void
    {
        $this->app([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [['slug' => 'virtual']],
            ],
        ]);

        $this->assertStringContainsString('hreflang="de"', SiteMeta::sitemap()->body());
    }

    #[Test]
    #[DataProvider('exclusionKinds')]
    public function sitemap_leaves_an_excluded_language_out_of_the_alternates(string $kind): void
    {
        $exclude = $kind === 'callable' ? fn () => ['de'] : ['de'];

        $this->app([
            'options' => ['johannschopplich.helpers.sitemap.exclude.languages' => $exclude],
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [
                    [
                        'slug' => 'about',
                        'translations' => [
                            ['code' => 'en', 'content' => ['title' => 'About']],
                            ['code' => 'de', 'content' => ['title' => 'Über uns']],
                        ],
                    ],
                ],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('hreflang="en"', $body);
        $this->assertStringNotContainsString('hreflang="de"', $body);
        $this->assertStringNotContainsString('<loc>https://example.com/de/about</loc>', $body);
    }

    #[Test]
    public function sitemap_leaves_every_excluded_language_but_the_default_out_of_a_page_without_content(): void
    {
        $this->app([
            'options' => ['johannschopplich.helpers.sitemap.exclude.languages' => ['en', 'de']],
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [['slug' => 'virtual']],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('hreflang="en"', $body);
        $this->assertStringNotContainsString('hreflang="de"', $body);
    }

    #[Test]
    public function omits_lastmod_when_the_modification_date_is_null(): void
    {
        $this->app([
            'pageModels' => ['no-mod' => PageWithoutModified::class],
            'site' => [
                'children' => [
                    ['slug' => 'no-mod', 'template' => 'no-mod', 'content' => ['title' => 'No Mod']],
                ],
            ],
        ]);
        $body = SiteMeta::sitemap()->body();

        $this->assertStringContainsString('<loc>https://example.com/no-mod</loc>', $body);
        $this->assertStringNotContainsString('<lastmod>', $body);
    }
}

class PageWithoutModified extends Page
{
    // Forces a null modification date so the sitemap must omit `<lastmod>` entirely.
    public function modified(
        string|null $format = null,
        string|null $handler = null,
        string|null $languageCode = null
    ): int|string|false|null {
        return null;
    }
}

class PageWithModifiedPerLanguage extends Page
{
    // Dates each language apart so the sitemap must read `<lastmod>` per language.
    public function modified(
        string|null $format = null,
        string|null $handler = null,
        string|null $languageCode = null
    ): int|string|false|null {
        return $languageCode === 'de' ? '2026-02-02' : '2026-01-01';
    }
}
