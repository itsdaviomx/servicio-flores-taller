<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\FrontendBuild;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(FrontendBuild::class, fn (): FrontendBuild => new FrontendBuild(
            public_path('build/manifest.json'),
            Vite::hotFile(),
        ));
    }

    public function boot(): void
    {
        // 5 intentos de inicio de sesión por minuto por correo e IP.
        RateLimiter::for('login', function (Request $request): Limit {
            $email = $request->input('email');

            return Limit::perMinute(5)->by(
                mb_strtolower(is_string($email) ? $email : '').'|'.$request->ip(),
            );
        });
    }
}
