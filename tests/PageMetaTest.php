<?php

declare(strict_types = 1);

use JohannSchopplich\Helpers\PageMeta;
use Kirby\Cms\App;
use Kirby\Cms\Page;
use Kirby\Content\Field;
use Kirby\Filesystem\Dir;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PageMetaTest extends TestCase
{
    // A 24x12 JPEG, inlined because /tests/fixtures is not versioned.
    private const THUMBNAIL_JPEG = '/9j/4AAQSkZJRgABAQEAYABgAAD//gA7Q1JFQVRPUjogZ2QtanBlZyB2MS4wICh1c2luZyBJSkcgSlBFRyB2NjIpLCBxdWFsaXR5ID0gMTAK/9sAQwBQNzxGPDJQRkFGWlVQX3jIgnhubnj1r7mRyP///////////////////////////////////////////////////9sAQwFVWlp4aXjrgoLr/////////////////////////////////////////////////////////////////////////8AAEQgADAAYAwEiAAIRAQMRAf/EAB8AAAEFAQEBAQEBAAAAAAAAAAABAgMEBQYHCAkKC//EALUQAAIBAwMCBAMFBQQEAAABfQECAwAEEQUSITFBBhNRYQcicRQygZGhCCNCscEVUtHwJDNicoIJChYXGBkaJSYnKCkqNDU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6g4SFhoeIiYqSk5SVlpeYmZqio6Slpqeoqaqys7S1tre4ubrCw8TFxsfIycrS09TV1tfY2drh4uPk5ebn6Onq8fLz9PX29/j5+v/EAB8BAAMBAQEBAQEBAQEAAAAAAAABAgMEBQYHCAkKC//EALURAAIBAgQEAwQHBQQEAAECdwABAgMRBAUhMQYSQVEHYXETIjKBCBRCkaGxwQkjM1LwFWJy0QoWJDThJfEXGBkaJicoKSo1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoKDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uLj5OXm5+jp6vLz9PX29/j5+v/aAAwDAQACEQMRAD8ApUUUUAFFFFAH/9k=';

    protected function tearDown(): void
    {
        Dir::remove(__DIR__ . '/tmp-meta');
        App::destroy();
    }

    private function app(array $options = []): App
    {
        return new App(array_merge([
            'roots' => ['index' => __DIR__],
            'urls' => ['index' => 'https://example.com'],
            'site' => [
                'content' => ['title' => 'Test Site', 'description' => 'Site description'],
                'children' => [
                    [
                        'slug' => 'test',
                        'content' => [
                            'title' => 'Test Page',
                            'description' => 'Page description',
                            'customTitle' => 'Custom Title',
                        ],
                    ],
                    ['slug' => 'empty', 'content' => ['title' => 'Empty Page']],
                ],
            ],
        ], $options));
    }

    private function appWithMetaDefaults(array $defaults): App
    {
        return $this->app([
            'options' => ['johannschopplich.helpers.meta.defaults' => $defaults],
        ]);
    }

    private function metaForTestPage(array $defaults): PageMeta
    {
        return new PageMeta($this->appWithMetaDefaults($defaults)->page('test'));
    }

    private function metaForPageWithThumbnail(array $defaults = []): PageMeta
    {
        $contentRoot = __DIR__ . '/tmp-meta';
        $pageRoot = $contentRoot . '/test';

        Dir::make($pageRoot);
        file_put_contents($pageRoot . '/thumbnail.jpg', base64_decode(self::THUMBNAIL_JPEG));

        $kirby = $this->app([
            'roots' => [
                'index' => __DIR__,
                'content' => $contentRoot,
                'media' => $contentRoot . '/media',
            ],
            'options' => ['johannschopplich.helpers.meta.defaults' => $defaults],
            'site' => [
                'content' => ['title' => 'Test Site'],
                'children' => [
                    [
                        'slug' => 'test',
                        'content' => ['title' => 'Test Page', 'thumbnail' => 'thumbnail.jpg'],
                        'files' => [
                            ['filename' => 'thumbnail.jpg', 'content' => ['alt' => 'Thumbnail alt']],
                        ],
                    ],
                ],
            ],
        ]);

        return new PageMeta($kirby->page('test'));
    }

    private function multilangApp(array $options = []): App
    {
        return $this->app(array_merge([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
            'site' => [
                'children' => [
                    [
                        'slug' => 'home',
                        'translations' => [
                            ['code' => 'en', 'content' => ['title' => 'Home']],
                            ['code' => 'de', 'content' => ['title' => 'Startseite']],
                        ],
                    ],
                    [
                        'slug' => 'about',
                        'translations' => [
                            ['code' => 'en', 'content' => ['title' => 'About']],
                            ['code' => 'de', 'content' => ['title' => 'Über uns'], 'slug' => 'ueber-uns'],
                        ],
                    ],
                    [
                        'slug' => 'only-english',
                        'translations' => [
                            ['code' => 'en', 'content' => ['title' => 'Only English']],
                        ],
                    ],
                ],
            ],
        ], $options));
    }

    #[Test]
    public function merges_page_metadata_over_defaults(): void
    {
        $kirby = $this->app([
            'options' => [
                'johannschopplich.helpers.meta.defaults' => ['author' => 'Default Author', 'keywords' => 'default'],
            ],
            'pageModels' => ['with-metadata' => PageWithMetadata::class],
            'site' => [
                'children' => [
                    ['slug' => 'with-metadata', 'template' => 'with-metadata', 'content' => ['title' => 'Page With Metadata']],
                ],
            ],
        ]);

        $meta = new PageMeta($kirby->page('with-metadata'));

        $this->assertSame('Page Author', $meta->get('author')->value());
        $this->assertSame('default', $meta->get('keywords')->value());
        $this->assertSame('page-specific', $meta->get('custom')->value());
    }

    #[Test]
    public function page_metadata_replaces_a_list_from_the_defaults(): void
    {
        $kirby = $this->app([
            'options' => [
                'johannschopplich.helpers.meta.defaults' => [
                    'jsonld' => ['person' => ['name' => 'Johann', 'sameAs' => ['https://a.example', 'https://b.example']]],
                ],
            ],
            'pageModels' => ['with-same-as' => PageWithSameAs::class],
            'site' => [
                'children' => [
                    ['slug' => 'with-same-as', 'template' => 'with-same-as', 'content' => ['title' => 'Page With sameAs']],
                ],
            ],
        ]);

        $html = (new PageMeta($kirby->page('with-same-as')))->jsonld();

        $this->assertStringContainsString('"name":"Johann","sameAs":["https://c.example"]', $html);
    }

    #[Test]
    public function returns_metadata_from_the_config_defaults(): void
    {
        $meta = $this->metaForTestPage(['author' => 'Johann']);

        $this->assertSame('Johann', $meta->get('author')->value());
    }

    #[Test]
    public function executes_a_callable_default_config(): void
    {
        $kirby = $this->app([
            'options' => [
                'johannschopplich.helpers.meta.defaults' => fn ($kirby, $site, $page) => [
                    'computed' => fn ($page) => 'Computed: ' . $page->title()->value(),
                ],
            ],
        ]);

        $this->assertSame('Computed: Test Page', (new PageMeta($kirby->page('test')))->get('computed')->value());
    }

    #[Test]
    public function falls_back_to_page_content(): void
    {
        $meta = new PageMeta($this->app()->page('test'));

        $this->assertSame('Page description', $meta->get('description')->value());
    }

    #[Test]
    public function falls_back_to_site_content(): void
    {
        $meta = new PageMeta($this->app()->page('empty'));

        $this->assertSame('Site description', $meta->get('description')->value());
    }

    #[Test]
    public function returns_an_empty_field_when_nothing_matches(): void
    {
        $meta = new PageMeta($this->app()->page('test'));

        $this->assertTrue($meta->get('nonexistent')->isEmpty());
    }

    #[Test]
    public function skips_site_content_when_the_fallback_is_disabled(): void
    {
        $meta = new PageMeta($this->app()->page('empty'));

        $this->assertTrue($meta->get('description', false)->isEmpty());
    }

    #[Test]
    public function magic_call_returns_a_field(): void
    {
        $field = $this->metaForTestPage(['author' => 'Johann'])->author();

        $this->assertInstanceOf(Field::class, $field);
        $this->assertSame('Johann', $field->value());
    }

    #[Test]
    public function magic_call_lowercases_the_name_and_ignores_arguments(): void
    {
        $meta = $this->metaForTestPage(['author' => 'Johann']);

        $this->assertSame('Johann', $meta->Author('ignored-argument')->value());
    }

    #[Test]
    public function jsonld_renders_a_schema_org_article_by_default(): void
    {
        $html = $this->metaForTestPage(['jsonld' => ['article' => ['headline' => 'Test Article']]])->jsonld();

        $this->assertStringContainsString('<script type="application/ld+json">', $html);
        $this->assertStringContainsString('</script>', $html);
        $this->assertStringContainsString('"@context":"https://schema.org"', $html);
        $this->assertStringContainsString('"@type":"Article"', $html);
        $this->assertStringContainsString('"headline":"Test Article"', $html);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string, 2: string}> */
    public static function jsonldOverrides(): array
    {
        return [
            'custom context' => [
                ['product' => ['@context' => 'https://example.org/custom', 'name' => 'Test Product']],
                '"@context":"https://example.org/custom"',
                '"@context":"https://schema.org"',
            ],
            'custom type' => [
                ['article' => ['@type' => 'BlogPosting', 'headline' => 'Test']],
                '"@type":"BlogPosting"',
                '"@type":"Article"',
            ],
        ];
    }

    #[Test]
    #[DataProvider('jsonldOverrides')]
    public function jsonld_respects_an_explicit_context_and_type(array $jsonld, string $expectedJson, string $forbiddenJson): void
    {
        $html = $this->metaForTestPage(['jsonld' => $jsonld])->jsonld();

        $this->assertStringContainsString($expectedJson, $html);
        $this->assertStringNotContainsString($forbiddenJson, $html);
    }

    #[Test]
    public function jsonld_preserves_a_top_level_id(): void
    {
        $html = $this->metaForTestPage([
            'jsonld' => ['person' => ['@id' => 'https://example.com/#person', 'name' => 'Johann']],
        ])->jsonld();

        $this->assertStringContainsString('"@id":"https://example.com/#person"', $html);
        // `@context` and `@type` stay pinned to the front, ahead of `@id`.
        $this->assertStringContainsString(
            '{"@context":"https://schema.org","@type":"Person","@id":"https://example.com/#person"',
            $html
        );
    }

    #[Test]
    public function jsonld_renders_one_script_per_schema_entry(): void
    {
        $html = $this->metaForTestPage([
            'jsonld' => [
                'article' => ['headline' => 'A'],
                'person' => ['name' => 'B'],
            ],
        ])->jsonld();

        $this->assertSame(2, substr_count($html, '<script type="application/ld+json">'));
    }

    #[Test]
    public function jsonld_escapes_a_closing_script_tag_in_a_value(): void
    {
        $html = $this->metaForTestPage([
            'jsonld' => ['article' => ['headline' => 'A </script><script>alert(1)</script> B']],
        ])->jsonld();

        $this->assertSame(1, substr_count($html, '</script>'));
        $this->assertStringContainsString(
            '"headline":"A \u003C/script\u003E\u003Cscript\u003Ealert(1)\u003C/script\u003E B"',
            $html
        );
    }

    #[Test]
    public function jsonld_skips_non_array_entries(): void
    {
        $html = $this->metaForTestPage(['jsonld' => ['note' => 'just a string']])->jsonld();

        $this->assertStringNotContainsString('<script', $html);
    }

    #[Test]
    public function robots_renders_a_robots_meta_tag(): void
    {
        $html = $this->metaForTestPage(['robots' => 'noindex, nofollow'])->robots();

        $this->assertStringContainsString('name="robots"', $html);
        $this->assertStringContainsString('content="noindex, nofollow"', $html);
    }

    #[Test]
    public function robots_renders_a_canonical_link(): void
    {
        $html = (new PageMeta($this->app()->page('test')))->robots();

        $this->assertStringContainsString('rel="canonical"', $html);
        $this->assertStringContainsString('href="https://example.com/test"', $html);
    }

    /** @return array<string, array{0: string}> */
    public static function customCanonicals(): array
    {
        return [
            'absolute' => ['https://example.com/custom'],
            'relative' => ['/custom'],
        ];
    }

    #[Test]
    #[DataProvider('customCanonicals')]
    public function robots_resolves_a_custom_canonical_against_the_site_url(string $canonical): void
    {
        $html = $this->metaForTestPage(['canonical' => $canonical])->robots();

        $this->assertStringContainsString('href="https://example.com/custom"', $html);
    }

    #[Test]
    public function alternates_lists_every_translation_and_x_default(): void
    {
        $app = $this->multilangApp();
        $app->setCurrentLanguage('de');
        $html = (new PageMeta($app->page('about')))->alternates();

        $this->assertStringContainsString('href="https://example.com/en/about" hreflang="en" rel="alternate"', $html);
        $this->assertStringContainsString('href="https://example.com/de/ueber-uns" hreflang="de" rel="alternate"', $html);
        $this->assertStringContainsString('href="https://example.com/en/about" hreflang="x-default" rel="alternate"', $html);
    }

    #[Test]
    public function alternates_leaves_an_untranslated_language_out(): void
    {
        $html = (new PageMeta($this->multilangApp()->page('only-english')))->alternates();

        $this->assertStringContainsString('hreflang="en"', $html);
        $this->assertStringNotContainsString('hreflang="de"', $html);
    }

    #[Test]
    public function alternates_points_x_default_of_the_home_page_at_the_site_root_with_languages_detect(): void
    {
        $app = $this->multilangApp(['options' => ['languages.detect' => true]]);
        $homeHtml = (new PageMeta($app->page('home')))->alternates();
        $aboutHtml = (new PageMeta($app->page('about')))->alternates();

        $this->assertStringContainsString('href="https://example.com" hreflang="x-default" rel="alternate"', $homeHtml);
        $this->assertStringContainsString('href="https://example.com/en" hreflang="en" rel="alternate"', $homeHtml);
        $this->assertStringContainsString('href="https://example.com/en/about" hreflang="x-default" rel="alternate"', $aboutHtml);
    }

    #[Test]
    public function alternates_points_x_default_of_the_home_page_at_the_default_language_with_params_and_languages_detect(): void
    {
        $app = $this->multilangApp([
            'options' => [
                'languages.detect' => true,
                'johannschopplich.helpers.meta.defaults' => ['params' => ['page' => 2]],
            ],
        ]);
        $html = (new PageMeta($app->page('home')))->alternates();

        $this->assertStringContainsString('href="https://example.com/en/page:2" hreflang="x-default" rel="alternate"', $html);
    }

    #[Test]
    public function alternates_points_x_default_at_the_default_language_when_another_language_owns_the_site_root(): void
    {
        $app = $this->multilangApp([
            'options' => ['languages.detect' => true],
            'languages' => [
                ['code' => 'de', 'name' => 'Deutsch', 'default' => true, 'locale' => 'de_DE.UTF-8', 'url' => 'https://example.de'],
                ['code' => 'en', 'name' => 'English', 'locale' => 'en_US.UTF-8', 'url' => 'https://example.com'],
            ],
        ]);
        $html = (new PageMeta($app->page('home')))->alternates();

        $this->assertStringContainsString('href="https://example.de" hreflang="x-default" rel="alternate"', $html);
    }

    #[Test]
    public function alternates_points_x_default_at_the_default_language_when_no_language_owns_the_site_root(): void
    {
        $app = $this->multilangApp([
            'options' => ['languages.detect' => true],
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8', 'url' => 'https://en.example.com'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'url' => 'https://de.example.com'],
            ],
        ]);
        $html = (new PageMeta($app->page('home')))->alternates();

        $this->assertStringContainsString('href="https://en.example.com" hreflang="x-default" rel="alternate"', $html);
    }

    #[Test]
    public function alternates_points_x_default_at_the_default_language_without_languages_detect(): void
    {
        $html = (new PageMeta($this->multilangApp()->page('home')))->alternates();

        $this->assertStringContainsString('href="https://example.com/en" hreflang="x-default" rel="alternate"', $html);
    }

    #[Test]
    public function alternates_renders_nothing_in_an_excluded_language(): void
    {
        $app = $this->multilangApp([
            'options' => ['johannschopplich.helpers.sitemap.exclude.languages' => ['de']],
        ]);
        $app->setCurrentLanguage('de');

        $this->assertSame('', (new PageMeta($app->page('about')))->alternates());
    }

    #[Test]
    public function alternates_renders_nothing_in_an_untranslated_language(): void
    {
        $app = $this->multilangApp();
        $app->setCurrentLanguage('de');

        $this->assertSame('', (new PageMeta($app->page('only-english')))->alternates());
    }

    #[Test]
    public function alternates_maps_a_language_code_to_its_hreflang_option_value(): void
    {
        $app = $this->multilangApp(['options' => ['johannschopplich.helpers.hreflang' => ['de' => 'de-ch']]]);
        $html = (new PageMeta($app->page('about')))->alternates();

        $this->assertStringContainsString('href="https://example.com/de/ueber-uns" hreflang="de-ch" rel="alternate"', $html);
        $this->assertStringContainsString('href="https://example.com/en/about" hreflang="en" rel="alternate"', $html);
    }

    #[Test]
    public function alternates_renders_nothing_on_a_single_language_site(): void
    {
        $this->assertSame('', $this->metaForTestPage([])->alternates());
    }

    #[Test]
    public function alternates_renders_nothing_with_a_canonical_to_another_page(): void
    {
        $app = $this->multilangApp([
            'options' => ['johannschopplich.helpers.meta.defaults' => ['canonical' => 'https://example.com/en/home']],
        ]);

        $this->assertSame('', (new PageMeta($app->page('about')))->alternates());
    }

    #[Test]
    public function alternates_renders_x_default_with_a_relative_canonical_to_the_page_itself(): void
    {
        $app = $this->multilangApp([
            'options' => ['johannschopplich.helpers.meta.defaults' => ['canonical' => '/en/about']],
        ]);

        $this->assertStringContainsString('hreflang="x-default"', (new PageMeta($app->page('about')))->alternates());
    }

    #[Test]
    public function alternates_renders_nothing_with_a_relative_canonical_to_a_page_in_another_language(): void
    {
        $app = $this->multilangApp([
            'options' => ['johannschopplich.helpers.meta.defaults' => ['canonical' => '/about']],
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8', 'url' => '/'],
                ['code' => 'de', 'name' => 'Deutsch', 'locale' => 'de_DE.UTF-8'],
            ],
        ]);
        $app->setCurrentLanguage('de');
        $meta = new PageMeta($app->page('about'));

        $this->assertStringContainsString('href="https://example.com/about" rel="canonical"', $meta->robots());
        $this->assertSame('', $meta->alternates());
    }

    #[Test]
    public function an_untranslated_language_names_the_default_language_url_as_canonical_and_og_url(): void
    {
        $app = $this->multilangApp();
        $app->setCurrentLanguage('de');
        $meta = new PageMeta($app->page('only-english'));

        $this->assertStringContainsString('href="https://example.com/en/only-english" rel="canonical"', $meta->robots());
        $this->assertStringContainsString('content="https://example.com/en/only-english" property="og:url"', $meta->social());
    }

    #[Test]
    public function the_params_value_stays_in_the_canonical_og_url_and_alternates(): void
    {
        $app = $this->multilangApp([
            'options' => ['johannschopplich.helpers.meta.defaults' => ['params' => ['page' => 3]]],
        ]);
        $meta = new PageMeta($app->page('about'));

        $this->assertStringContainsString('href="https://example.com/en/about/page:3" rel="canonical"', $meta->robots());
        $this->assertStringContainsString('content="https://example.com/en/about/page:3" property="og:url"', $meta->social());
        $this->assertStringContainsString('href="https://example.com/de/ueber-uns/page:3" hreflang="de"', $meta->alternates());
    }

    #[Test]
    public function social_renders_the_og_locale_of_the_current_language_and_its_alternates(): void
    {
        $app = $this->multilangApp();
        $app->setCurrentLanguage('de');
        $html = (new PageMeta($app->page('about')))->social();

        $this->assertStringContainsString('content="de_DE" property="og:locale"', $html);
        $this->assertStringContainsString('content="en_US" property="og:locale:alternate"', $html);
    }

    #[Test]
    public function social_leaves_an_untranslated_language_out_of_the_og_locale_alternates(): void
    {
        $html = (new PageMeta($this->multilangApp()->page('only-english')))->social();

        $this->assertStringContainsString('content="en_US" property="og:locale"', $html);
        $this->assertStringNotContainsString('og:locale:alternate', $html);
    }

    #[Test]
    public function social_renders_the_og_locale_from_the_locale_option_on_a_single_language_site(): void
    {
        $html = (new PageMeta($this->app(['options' => ['locale' => 'de_DE.utf8']])->page('test')))->social();

        $this->assertStringContainsString('content="de_DE" property="og:locale"', $html);
    }

    #[Test]
    public function social_renders_the_og_locale_of_the_default_language_in_an_untranslated_language(): void
    {
        $app = $this->multilangApp();
        $app->setCurrentLanguage('de');
        $html = (new PageMeta($app->page('only-english')))->social();

        $this->assertStringContainsString('content="en_US" property="og:locale"', $html);
        $this->assertStringNotContainsString('og:locale:alternate', $html);
    }

    #[Test]
    public function social_leaves_out_the_og_locale_of_a_language_without_a_locale(): void
    {
        $app = $this->multilangApp([
            'languages' => [
                ['code' => 'en', 'name' => 'English', 'default' => true, 'locale' => 'en_US.UTF-8'],
                ['code' => 'de', 'name' => 'Deutsch'],
            ],
        ]);
        $app->setCurrentLanguage('de');
        $html = (new PageMeta($app->page('about')))->social();

        $this->assertStringNotContainsString('property="og:locale"', $html);
        $this->assertStringContainsString('content="en_US" property="og:locale:alternate"', $html);
    }

    #[Test]
    public function social_reads_the_og_locale_from_a_locale_option_with_string_keys(): void
    {
        $html = (new PageMeta($this->app(['options' => ['locale' => ['LC_ALL' => 'de_DE.utf8']]])->page('test')))->social();

        $this->assertStringContainsString('content="de_DE" property="og:locale"', $html);
    }

    #[Test]
    public function social_leaves_out_the_og_locale_without_a_locale_option(): void
    {
        $html = (new PageMeta($this->app()->page('test')))->social();

        $this->assertStringNotContainsString('og:locale', $html);
    }

    #[Test]
    public function social_renders_open_graph_tags(): void
    {
        $html = (new PageMeta($this->app()->page('test')))->social();

        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('property="og:type"', $html);
        $this->assertStringContainsString('property="og:url"', $html);
        $this->assertStringContainsString('property="og:site_name"', $html);
    }

    #[Test]
    public function social_renders_twitter_tags(): void
    {
        $html = (new PageMeta($this->app()->page('test')))->social();

        $this->assertStringContainsString('name="twitter:card"', $html);
        $this->assertStringContainsString('name="twitter:title"', $html);
    }

    #[Test]
    public function social_includes_the_description(): void
    {
        $html = (new PageMeta($this->app()->page('test')))->social();

        $this->assertStringContainsString('name="description"', $html);
        $this->assertStringContainsString('property="og:description"', $html);
        $this->assertStringContainsString('name="twitter:description"', $html);
    }

    #[Test]
    public function social_uses_the_twitter_config(): void
    {
        $html = (new PageMeta($this->app([
            'options' => [
                'johannschopplich.helpers.meta.twitter.site' => '@testsite',
                'johannschopplich.helpers.meta.twitter.creator' => '@testcreator',
            ],
        ])->page('test')))->social();

        $this->assertStringContainsString('content="@testsite"', $html);
        $this->assertStringContainsString('content="@testcreator"', $html);
    }

    #[Test]
    public function social_falls_back_to_a_summary_card_without_an_image(): void
    {
        $html = (new PageMeta($this->app()->page('test')))->social();

        $this->assertStringContainsString('content="summary"', $html);
        $this->assertStringNotContainsString('content="summary_large_image"', $html);
    }

    #[Test]
    public function social_replaces_the_og_namespace_for_a_namespace_prefixed_group(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => [
                'namespace:article' => ['published_time' => '2024-01-01', 'author' => 'Johann'],
            ],
        ])->social();

        $this->assertStringContainsString('property="article:published_time"', $html);
        $this->assertStringContainsString('property="article:author"', $html);
    }

    #[Test]
    public function social_derives_the_image_tags_from_the_thumbnail(): void
    {
        $html = $this->metaForPageWithThumbnail()->social();

        $this->assertStringContainsString('property="og:image"', $html);
        // `resize(1200)` never upscales, so the source dimensions carry through.
        $this->assertStringContainsString('content="24" property="og:image:width"', $html);
        $this->assertStringContainsString('content="12" property="og:image:height"', $html);
        $this->assertStringContainsString('content="Thumbnail alt" property="og:image:alt"', $html);
        $this->assertStringContainsString('content="Thumbnail alt" name="twitter:image:alt"', $html);
    }

    #[Test]
    public function social_renders_a_nested_og_image_alt_once(): void
    {
        $html = $this->metaForPageWithThumbnail([
            'opengraph' => ['image' => ['alt' => 'Configured alt']],
        ])->social();

        $this->assertSame(1, substr_count($html, 'property="og:image:alt"'));
        $this->assertStringContainsString('content="Configured alt" property="og:image:alt"', $html);
        $this->assertStringNotContainsString('Thumbnail alt', $html);
        $this->assertStringContainsString('content="https://example.com/media/pages/test/', $html);
    }

    #[Test]
    public function social_prefers_an_explicit_flat_key_over_the_nested_spelling(): void
    {
        $html = $this->metaForPageWithThumbnail([
            'opengraph' => [
                'image' => ['alt' => 'Nested alt'],
                'image:alt' => 'Flat alt',
            ],
        ])->social();

        $this->assertSame(1, substr_count($html, 'property="og:image:alt"'));
        $this->assertStringContainsString('content="Flat alt" property="og:image:alt"', $html);
    }

    #[Test]
    public function social_renders_the_root_image_tag_before_its_sub_properties(): void
    {
        $html = $this->metaForPageWithThumbnail([
            'opengraph' => ['image' => ['alt' => 'Configured alt']],
        ])->social();

        $rootPosition = strpos($html, 'property="og:image"');
        $subPropertyPosition = strpos($html, 'property="og:image:alt"');

        $this->assertIsInt($rootPosition);
        $this->assertIsInt($subPropertyPosition);
        $this->assertLessThan($subPropertyPosition, $rootPosition);
    }

    #[Test]
    public function social_omits_derived_image_data_for_a_configured_image_url(): void
    {
        $html = $this->metaForPageWithThumbnail([
            'opengraph' => ['image' => 'https://cdn.example.com/custom.jpg'],
        ])->social();

        $this->assertStringContainsString('content="https://cdn.example.com/custom.jpg" property="og:image"', $html);
        $this->assertStringContainsString('content="https://cdn.example.com/custom.jpg" name="twitter:image"', $html);
        $this->assertStringNotContainsString('property="og:image:width"', $html);
        $this->assertStringNotContainsString('property="og:image:height"', $html);
        $this->assertStringNotContainsString('Thumbnail alt', $html);
    }

    #[Test]
    public function social_renders_an_og_locale_alternate_without_an_og_locale(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => ['locale' => ['alternate' => 'de_DE']],
        ])->social();

        $this->assertStringContainsString('content="de_DE" property="og:locale:alternate"', $html);
    }

    #[Test]
    public function social_expands_a_map_inside_a_namespace_value(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => [
                'namespace:article' => ['author' => ['name' => 'Jo', 'url' => 'https://example.com/jo']],
            ],
        ])->social();

        $this->assertStringContainsString('content="Jo" property="article:author:name"', $html);
        $this->assertStringContainsString('content="https://example.com/jo" property="article:author:url"', $html);
        $this->assertStringNotContainsString('property="article:author"', $html);
    }

    #[Test]
    public function social_renders_one_tag_per_item_of_a_list_value(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => [
                'locale:alternate' => ['de_DE', 'es_ES'],
                'namespace:article' => ['tag' => ['kirby', 'php']],
            ],
        ])->social();

        $this->assertStringContainsString('content="de_DE" property="og:locale:alternate"', $html);
        $this->assertStringContainsString('content="es_ES" property="og:locale:alternate"', $html);
        $this->assertStringContainsString('content="kirby" property="article:tag"', $html);
        $this->assertStringContainsString('content="php" property="article:tag"', $html);
    }

    #[Test]
    public function social_expands_a_two_level_nested_og_property(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => ['image' => ['secure' => ['url' => 'https://cdn.example.com/a.jpg']]],
        ])->social();

        $this->assertStringContainsString('content="https://cdn.example.com/a.jpg" property="og:image:secure:url"', $html);
    }

    #[Test]
    public function social_prefers_an_explicit_flat_key_over_a_two_level_nested_spelling(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => [
                'image:secure:url' => 'https://cdn.example.com/flat.jpg',
                'image' => ['secure' => ['url' => 'https://cdn.example.com/nested.jpg']],
            ],
        ])->social();

        $this->assertSame(1, substr_count($html, 'property="og:image:secure:url"'));
        $this->assertStringContainsString('content="https://cdn.example.com/flat.jpg" property="og:image:secure:url"', $html);
    }

    #[Test]
    public function social_expands_a_two_level_nested_twitter_property(): void
    {
        $html = $this->metaForTestPage([
            'twitter' => ['card' => 'app', 'app' => ['id' => ['iphone' => '307234931', 'ipad' => '307234932']]],
        ])->social();

        $this->assertStringContainsString('content="307234931" name="twitter:app:id:iphone"', $html);
        $this->assertStringContainsString('content="307234932" name="twitter:app:id:ipad"', $html);
    }

    #[Test]
    public function social_uses_the_first_of_several_og_images_as_the_twitter_image(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => ['image' => ['https://cdn.example.com/a.jpg', 'https://cdn.example.com/b.jpg']],
        ])->social();

        $this->assertStringContainsString('content="https://cdn.example.com/b.jpg" property="og:image"', $html);
        $this->assertStringContainsString('content="https://cdn.example.com/a.jpg" name="twitter:image"', $html);
    }

    #[Test]
    public function social_leaves_the_og_image_alt_out_of_twitter_for_several_og_images(): void
    {
        $html = $this->metaForTestPage([
            'opengraph' => [
                'image' => ['https://cdn.example.com/a.jpg', 'https://cdn.example.com/b.jpg'],
                'image:alt' => 'Alt of b',
            ],
        ])->social();

        $this->assertStringContainsString('content="Alt of b" property="og:image:alt"', $html);
        $this->assertStringNotContainsString('name="twitter:image:alt"', $html);
    }

    #[Test]
    public function social_renders_the_first_item_of_a_twitter_list_value(): void
    {
        $html = $this->metaForTestPage([
            'twitter' => ['creator' => ['@first"quote', '@second']],
        ])->social();

        $this->assertSame(1, substr_count($html, 'name="twitter:creator"'));
        $this->assertStringContainsString('content="@first&quot;quote" name="twitter:creator"', $html);
    }

    #[Test]
    public function social_renders_a_flat_twitter_app_key(): void
    {
        $html = $this->metaForTestPage([
            'twitter' => ['card' => 'app', 'app:id:iphone' => '307234931'],
        ])->social();

        $this->assertStringContainsString('content="307234931" name="twitter:app:id:iphone"', $html);
    }

    #[Test]
    public function social_expands_a_nested_twitter_property(): void
    {
        $html = $this->metaForPageWithThumbnail([
            'twitter' => ['image' => ['alt' => 'Configured alt']],
        ])->social();

        $this->assertStringContainsString('content="Configured alt" name="twitter:image:alt"', $html);
        $this->assertStringNotContainsString('content="Configured alt" name="twitter:image"', $html);
    }

    #[Test]
    public function opensearch_renders_a_link_tag(): void
    {
        $html = (new PageMeta($this->app()->page('test')))->opensearch();

        $this->assertStringContainsString('rel="search"', $html);
        $this->assertStringContainsString('type="application/opensearchdescription+xml"', $html);
        $this->assertStringContainsString('open-search.xml', $html);
    }

    /** @return array<string, array{0: float|null, 1: float}> */
    public static function priorities(): array
    {
        return [
            'default' => [null, 0.5],
            'configured' => [0.8, 0.8],
            'clamped above one' => [1.5, 1.0],
            'clamped below zero' => [-0.5, 0.0],
        ];
    }

    #[Test]
    #[DataProvider('priorities')]
    public function priority_defaults_to_0_5_and_clamps_the_configured_value_between_0_and_1(float|null $configuredPriority, float $expectedPriority): void
    {
        $defaults = $configuredPriority === null ? [] : ['priority' => $configuredPriority];

        $this->assertSame($expectedPriority, $this->metaForTestPage($defaults)->priority());
    }
}

class PageWithMetadata extends Page
{
    public function metadata(): array
    {
        return [
            'author' => 'Page Author',
            'custom' => 'page-specific',
        ];
    }
}

class PageWithSameAs extends Page
{
    public function metadata(): array
    {
        return [
            'jsonld' => ['person' => ['sameAs' => ['https://c.example']]],
        ];
    }
}
