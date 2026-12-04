<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\RegisterResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;
use Laravel\Fortify\Fortify;

// Conecta Fortify con nuestras vistas y respuestas
class FortifyServiceProvider extends ServiceProvider
{
    // Reemplaza las respuestas de login y registro
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(RegisterResponseContract::class, RegisterResponse::class);
    }

    // Configura vistas, registro y límite de intentos
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);

        Fortify::loginView(fn () => view('auth.login'));
        Fortify::registerView(fn () => view('auth.registro'));

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        // Registro: máx. 5 cuentas por minuto por IP
        RateLimiter::for('registro', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        // Fortify no limita el registro: se lo agregamos
        $this->app->booted(function () {
            $rutas = Route::getRoutes();
            $rutas->refreshNameLookups();
            $rutas->getByName('register.store')?->middleware('throttle:registro');
        });
    }
}
