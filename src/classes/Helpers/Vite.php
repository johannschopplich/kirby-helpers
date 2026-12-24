<?php

declare(strict_types = 1);

namespace JohannSchopplich\Helpers;

use Kirby\Cms\App;
use Kirby\Cms\Html;
use Kirby\Data\Data;
use Kirby\Http\Uri;
use Kirby\Toolkit\A;

final class Vite
{
    protected static Vite|null $instance = null;
    protected readonly App $kirby;
    protected readonly bool $isDev;
    protected bool $hasInjectedClient = false;

    public const MANIFEST_FILE_NAME = 'manifest.json';
    /** The stylesheet extensions that Vite compiles. */
    protected const STYLESHEET_PATTERN = '/\.(?:css|less|sass|scss|styl|stylus|pcss|postcss|sss)$/';
    public array|null $manifest = null;

    public static function instance(): Vite
    {
        return self::$instance ??= new self();
    }

    public function __construct()
    {
        $this->kirby = App::instance();

        $path = implode('/', array_filter([
            $this->kirby->root(),
            $this->kirby->option('johannschopplich.helpers.vite.build.outDir', 'dist'),
            '.vite',
            self::MANIFEST_FILE_NAME
        ], strlen(...)));

        try {
            $this->manifest = Data::read($path);
        } catch (\Throwable) {
            // A missing manifest means Vite is serving the assets in development mode.
        }

        $this->isDev = $this->manifest === null;
    }

    public function isDev(): bool
    {
        return $this->isDev;
    }

    public function devUrl(string $path): string
    {
        $uri = new Uri([
            'scheme' => $this->kirby->option('johannschopplich.helpers.vite.server.https', false) ? 'https' : 'http',
            'host'   => $this->kirby->option('johannschopplich.helpers.vite.server.host', 'localhost'),
            'port'   => $this->kirby->option('johannschopplich.helpers.vite.server.port', 5173),
            'path'   => $path
        ]);

        return $uri->toString();
    }

    public function prodUrl(string $path): string
    {
        return implode('/', array_filter([
            $this->kirby->url(),
            $this->kirby->option('johannschopplich.helpers.vite.build.outDir', 'dist'),
            $path
        ], strlen(...)));
    }

    public function getEntryFile(string $entry): string|null
    {
        return $this->manifest[$entry]['file'] ?? null;
    }

    /**
     * Returns `<link>` tags for CSS files of an entry point,
     * including CSS from imported modules.
     */
    public function css(string $entry): string|null
    {
        $urls = $this->cssUrls($entry);

        return $urls !== [] ? Html::css($urls) : null;
    }

    /**
     * Returns a `<script>` tag for an entry point,
     * including the Vite client in development mode.
     */
    public function js(string $entry): string
    {
        $tags = [];

        // The Vite client drives HMR and must not be injected twice per response.
        if ($this->isDev && !$this->hasInjectedClient) {
            $tags[] = Html::js($this->devUrl('@vite/client'), ['type' => 'module']);
            $this->hasInjectedClient = true;
        }

        $url = $this->file($entry);
        if ($url !== null) {
            $tags[] = Html::js($url, ['type' => 'module']);
        }

        return implode("\n", $tags);
    }

    /**
     * Returns the processed asset URL for an entry point.
     */
    public function file(string $entry): string|null
    {
        if ($this->isDev) {
            return $this->devUrl($entry);
        }

        $file = $this->getEntryFile($entry);
        return $file !== null ? $this->prodUrl($file) : null;
    }

    /**
     * Returns the asset paths for Kirby's `panel.js` option,
     * including the Vite client in development mode.
     */
    public function panelJs(string|array $entries): array|null
    {
        $urls = [];

        if ($this->isDev) {
            $urls[] = $this->devUrl('@vite/client');
        }

        foreach (A::wrap($entries) as $entry) {
            $url = $this->file($entry);
            if ($url !== null) {
                $urls[] = $url;
            }
        }

        return $urls !== [] ? $urls : null;
    }

    /**
     * Returns the asset paths for Kirby's `panel.css` option,
     * including CSS from imported modules.
     */
    public function panelCss(string|array $entries): array|null
    {
        $urls = [];

        foreach (A::wrap($entries) as $entry) {
            $urls = [...$urls, ...$this->cssUrls($entry)];
        }

        return $urls !== [] ? $urls : null;
    }

    protected function cssUrls(string $entry): array
    {
        if ($this->isDev) {
            // Vite injects the CSS of a script entry through JS.
            return preg_match(self::STYLESHEET_PATTERN, $entry) === 1
                ? [$this->devUrl($entry)]
                : [];
        }

        return array_map($this->prodUrl(...), $this->collectCss($entry));
    }

    /**
     * Collects all CSS files for an entry, including CSS from imported modules.
     */
    protected function collectCss(string $entry, array &$visitedEntries = []): array
    {
        // Rollup emits circular chunk imports, so each entry is visited once.
        if ($this->manifest === null || isset($visitedEntries[$entry])) {
            return [];
        }

        $visitedEntries[$entry] = true;

        $manifestEntry = $this->manifest[$entry] ?? null;

        if ($manifestEntry === null) {
            return [];
        }

        $cssFiles = $manifestEntry['css'] ?? [];

        // A stylesheet entry is built into a CSS file of its own.
        if (str_ends_with($manifestEntry['file'] ?? '', '.css')) {
            array_unshift($cssFiles, $manifestEntry['file']);
        }

        foreach ($manifestEntry['imports'] ?? [] as $import) {
            $cssFiles = array_merge($cssFiles, $this->collectCss($import, $visitedEntries));
        }

        return array_unique($cssFiles);
    }
}
