<?php

declare(strict_types=1);

use Dedoc\Scramble\Generator;
use Dedoc\Scramble\Scramble;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schedule;

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Artisan::command('docs:build {--path=build/docs : The directory to build the documentation into}', function (Generator $generator, string $path): void {
    $config = Scramble::getGeneratorConfig('default');
    $result = $generator->generate($config);
    $specification = $result->spec();

    $path = base_path($path);

    File::ensureDirectoryExists($path);
    File::put($path.'/api.json', json_encode($specification, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    File::copy(base_path('assets/img/docs-favicon.svg'), $path.'/favicon.svg');

    $devToolsEnabled = config('scramble.dev_tools.enabled');
    config()->set('scramble.dev_tools.enabled', false);

    try {
        $html = view('scramble::docs', [
            'spec' => $specification,
            'config' => $config,
            'result' => $result,
        ])->render();
    } finally {
        config()->set('scramble.dev_tools.enabled', $devToolsEnabled);
    }

    File::put($path.'/index.html', str_replace('</head>', '<link rel="icon" type="image/svg+xml" href="./favicon.svg">'.PHP_EOL.'</head>', $html));

    $this->info("Static API documentation built in {$path}.");
})->purpose('Build the static, deployable API documentation');
