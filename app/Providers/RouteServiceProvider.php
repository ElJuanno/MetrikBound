<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/dashboard';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // Envio de encuestas publicas. Sin esto, el unico freno era el guard de
        // respuesta duplicada, que solo actua si allow_multiple_responses esta
        // en false y se esquiva cambiando de IP.
        //
        // Dos ventanas: la corta corta el envio automatizado, la diaria acota
        // cuanto puede ensuciar una sola fuente aunque vaya despacio.
        RateLimiter::for('survey-submit', function (Request $request) {
            $quien = $request->user()?->id ?: $request->ip();

            return [
                Limit::perMinute(6)->by('submit-min:'.$quien),
                Limit::perDay(60)->by('submit-day:'.$quien),
            ];
        });

        // Lectura: generosa, solo frena el raspado del formulario.
        RateLimiter::for('survey-view', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }
}
