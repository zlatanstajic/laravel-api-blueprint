<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

/**
 * Application Service Provider
 */
class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Route::bind('todo', static function (string $value): int {
            abort_unless(ctype_digit($value), 404);

            $id = filter_var(mb_ltrim($value, '0'), FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);

            abort_unless(is_int($id), 404);

            return $id;
        });

        RateLimiter::for('tokens-email', static function (Request $request): Limit {
            $email = $request->input('email');

            return is_string($email)
                ? Limit::perMinute(5)->by('tokens-email:'.Str::lower($email))
                : Limit::none();
        });

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
    }
}
