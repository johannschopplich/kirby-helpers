<?php

declare(strict_types = 1);

use JohannSchopplich\Helpers\Vite;
use Kirby\Cms\App;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ViteTest extends TestCase
{
    private string $prodRoot;

    protected function setUp(): void
    {
        $this->prodRoot = __DIR__ . '/tmp-vite';
        $manifestDir = $this->prodRoot . '/dist/.vite';
        if (!is_dir($manifestDir)) {
            mkdir($manifestDir, 0755, true);
        }

        file_put_contents($manifestDir . '/manifest.json', json_encode([
            'src/main.js' => [
                'file' => 'assets/main-abc.js',
                'css' => ['assets/main-abc.css'],
                'imports' => ['_shared-xyz.js'],
            ],
            '_shared-xyz.js' => [
                'file' => 'assets/shared-xyz.js',
                'css' => ['assets/shared-xyz.css'],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        @unlink($this->prodRoot . '/dist/.vite/manifest.json');
        @rmdir($this->prodRoot . '/dist/.vite');
        @rmdir($this->prodRoot . '/dist');
        @rmdir($this->prodRoot);
        App::destroy();
    }

    private function prodVite(array $options = []): Vite
    {
        new App([
            'roots' => ['index' => $this->prodRoot],
            'urls' => ['index' => 'https://example.com'],
            'options' => $options,
        ]);

        return new Vite();
    }

    private function devVite(array $options = []): Vite
    {
        new App([
            'roots' => ['index' => __DIR__ . '/tmp-vite-dev'],
            'options' => $options,
        ]);

        return new Vite();
    }

    #[Test]
    public function builds_the_devUrl_from_server_options(): void
    {
        $vite = $this->devVite([
            'johannschopplich.helpers.vite.server.host' => '0.0.0.0',
            'johannschopplich.helpers.vite.server.port' => 3000,
            'johannschopplich.helpers.vite.server.https' => true,
        ]);

        $this->assertSame('https://0.0.0.0:3000/src/main.js', $vite->devUrl('src/main.js'));
    }

    #[Test]
    public function injects_the_vite_client_once_in_dev(): void
    {
        $vite = $this->devVite();

        $first = $vite->js('src/main.js');
        $second = $vite->js('src/other.js');

        $this->assertStringContainsString('http://localhost:5173/@vite/client', $first);
        $this->assertStringContainsString('http://localhost:5173/src/main.js', $first);
        $this->assertStringNotContainsString('@vite/client', $second);
    }

    #[Test]
    public function emits_the_hashed_entry_file_in_prod(): void
    {
        $html = $this->prodVite()->js('src/main.js');

        $this->assertStringContainsString('https://example.com/dist/assets/main-abc.js', $html);
        $this->assertStringNotContainsString('@vite/client', $html);
    }

    #[Test]
    public function skips_a_missing_entry_in_prod_instead_of_crashing(): void
    {
        $this->assertSame('', $this->prodVite()->js('src/missing.js'));
    }

    #[Test]
    public function panelJs_skips_a_missing_entry_in_prod(): void
    {
        $this->assertSame(
            ['https://example.com/dist/assets/main-abc.js'],
            $this->prodVite()->panelJs(['src/main.js', 'src/missing.js'])
        );
    }

    #[Test]
    public function collects_imported_module_css_in_prod(): void
    {
        $html = $this->prodVite()->css('src/main.js');

        $this->assertStringContainsString('https://example.com/dist/assets/main-abc.css', $html);
        $this->assertStringContainsString('https://example.com/dist/assets/shared-xyz.css', $html);
    }

    #[Test]
    public function collects_css_from_circular_chunk_imports_once(): void
    {
        file_put_contents($this->prodRoot . '/dist/.vite/manifest.json', json_encode([
            'src/main.js' => [
                'file' => 'assets/main-abc.js',
                'imports' => ['_a.js'],
            ],
            '_a.js' => [
                'file' => 'assets/a.js',
                'css' => ['assets/a.css'],
                'imports' => ['_b.js'],
            ],
            '_b.js' => [
                'file' => 'assets/b.js',
                'css' => ['assets/b.css'],
                'imports' => ['_a.js'],
            ],
        ]));

        $this->assertSame(
            ['https://example.com/dist/assets/a.css', 'https://example.com/dist/assets/b.css'],
            $this->prodVite()->panelCss('src/main.js')
        );
    }

    #[Test]
    public function css_returns_null_for_a_script_entry_in_dev(): void
    {
        $this->assertNull($this->devVite()->css('src/main.js'));
    }

    #[Test]
    public function css_links_a_stylesheet_entry_from_the_dev_server(): void
    {
        $this->assertSame(
            '<link href="http://localhost:5173/src/main.scss" rel="stylesheet">',
            $this->devVite()->css('src/main.scss')
        );
    }

    #[Test]
    public function css_links_the_built_file_of_a_stylesheet_entry_in_prod(): void
    {
        file_put_contents($this->prodRoot . '/dist/.vite/manifest.json', json_encode([
            'src/main.css' => [
                'file' => 'assets/main-def.css',
                'src' => 'src/main.css',
                'isEntry' => true,
            ],
        ]));

        $this->assertSame(
            '<link href="https://example.com/dist/assets/main-def.css" rel="stylesheet">',
            $this->prodVite()->css('src/main.css')
        );
    }

    #[Test]
    public function panelCss_returns_the_dev_server_url_of_a_stylesheet_entry(): void
    {
        $this->assertSame(
            ['http://localhost:5173/src/panel.css'],
            $this->devVite()->panelCss(['src/panel.js', 'src/panel.css'])
        );
    }
}
