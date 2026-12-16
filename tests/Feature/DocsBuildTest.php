<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DocsBuildTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Cover both local development and CI documentation settings.
     *
     * @return array<string, array{bool}>
     */
    public static function developmentToolsSettings(): array
    {
        return [
            'enabled' => [true],
            'disabled' => [false],
        ];
    }

    /**
     * Static documentation excludes development tools and preserves application configuration.
     */
    #[DataProvider('developmentToolsSettings')]
    public function test_static_documentation_build_excludes_scramble_development_tools(bool $enabled): void
    {
        config()->set('scramble.dev_tools.enabled', $enabled);
        $path = storage_path('framework/testing/scramble-docs');

        try {
            $this->assertSame(0, Artisan::call('docs:build', ['--path' => 'storage/framework/testing/scramble-docs']));

            $this->assertFileExists($path.'/api.json');
            $this->assertStringNotContainsString(
                'scramble-dev-tools-data',
                File::get($path.'/index.html'),
            );
            $this->assertStringNotContainsString('_scramble/dev-tools/', File::get($path.'/index.html'));
            $this->assertSame($enabled, config('scramble.dev_tools.enabled'));
        } finally {
            File::deleteDirectory($path);
        }
    }

    /**
     * Give Scramble a disposable schema without using the application database.
     */
    protected function beforeRefreshingDatabase(): void
    {
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('database.connections.sqlite.url', null);
    }
}
