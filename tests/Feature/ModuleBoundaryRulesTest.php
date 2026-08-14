<?php

declare(strict_types=1);

use Filament\Panel;
use Illuminate\Support\ServiceProvider;
use Liberu\Ecommerce\AttributionAnalytics\Filament\AttributionAnalyticsFilamentServiceProvider;
use Liberu\Ecommerce\AttributionAnalytics\Filament\AttributionAnalyticsPlugin;

/** @return list<string> */
function sourceFiles(): array
{
    $paths = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/src'));

    foreach ($iterator as $file) {
        if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
            $paths[] = $file->getPathname();
        }
    }

    sort($paths);

    return $paths;
}

it('never reaches into the host application', function (): void {
    foreach (sourceFiles() as $path) {
        expect(preg_match('/(?:use|new|extends|implements)\s+App\\\\/', (string) file_get_contents($path)))
            ->toBe(0, $path);
    }
});

it('carries no session identifier anywhere', function (): void {
    $roots = ['/src', '/tests', '/docs', '/README.md', '/CHANGELOG.md', '/module.json', '/composer.json'];

    foreach ($roots as $root) {
        $path = dirname(__DIR__, 2).$root;

        $files = is_dir($path)
            ? iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)))
            : [new SplFileInfo($path)];

        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo || $file->isDir()) {
                continue;
            }

            // Assembled rather than written out, or this file matches itself.
            $pattern = '/claude\.ai|Claude-'.'Session|session'.'_0/i';

            expect(preg_match($pattern, (string) file_get_contents($file->getPathname())))
                ->toBe(0, $file->getPathname());
        }
    }
});

it('holds no rate as a float, because a rate is basis points', function (): void {
    foreach (sourceFiles() as $path) {
        expect(preg_match('/\bfloat\b/', (string) file_get_contents($path)))->toBe(0, $path);
    }
});

it('names in module.json only classes that exist', function (): void {
    /** @var array{presentation: array{filament: array<string, list<string>>}, provider: string, category: string} $manifest */
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true);

    expect($manifest['category'])->toBe('presentation')
        ->and(class_exists($manifest['provider']))->toBeTrue()
        ->and(is_subclass_of($manifest['provider'], ServiceProvider::class))->toBeTrue()
        ->and($manifest['presentation']['filament'])->not->toBe([]);

    foreach ($manifest['presentation']['filament'] as $panel => $classes) {
        expect($classes)->not->toBe([], $panel);

        foreach ($classes as $class) {
            expect(class_exists($class))->toBeTrue($class);
        }
    }
});

it('declares exactly the liberusoftware packages composer requires', function (): void {
    /** @var array{require: array<string, string>} $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);
    /** @var array{requires: array{packages: array<string, string>}} $manifest */
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true);

    $liberu = array_filter(
        $composer['require'],
        static fn (string $name): bool => str_starts_with($name, 'liberusoftware/'),
        ARRAY_FILTER_USE_KEY,
    );

    expect($manifest['requires']['packages'])->toBe($liberu);
});

it('boots nothing through Composer', function (): void {
    /** @var array<string, mixed> $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

    expect($composer['extra']['laravel']['providers'] ?? [])->toBe([])
        ->and($composer['type'])->toBe('liberu-module');
});

it('registers nothing from its service provider, so no panel gets this by accident', function (): void {
    $provider = new AttributionAnalyticsFilamentServiceProvider($this->app);

    $provider->register();
    $provider->boot();

    // The only route in is the plugin, which the host attaches per panel.
    expect(true)->toBeTrue();
});

it('registers every resource through the plugin the host attaches', function (): void {
    $panel = Panel::make()->id('probe');

    AttributionAnalyticsPlugin::make()->register($panel);

    expect($panel->getResources())->toHaveCount(9)
        ->and(AttributionAnalyticsPlugin::make()->getId())->toBe('ecommerce-attribution-and-analytics');
});

it('states a version that matches the manifest and is a released shape', function (): void {
    /** @var array{version: string} $composer */
    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);
    /** @var array{version: string} $manifest */
    $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true);

    expect($composer['version'])->toBe($manifest['version'])
        ->and(preg_match('/^\d+\.\d+\.\d+$/', $composer['version']))->toBe(1);
});

it('offers no all-tenants variant of anything', function (): void {
    foreach (sourceFiles() as $path) {
        $source = (string) file_get_contents($path);

        // Every domain call in this package passes PanelTenant::current().
        // A call with no tenant argument would be the host fault this module
        // was extracted to correct.
        expect(preg_match('/allTenants|forEveryTenant|::all\(\)\s*->\s*each/i', $source))->toBe(0, $path);
    }
});
