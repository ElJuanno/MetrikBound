<?php

namespace App\Providers;

use App\Models\Survey;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        // Contador de borradores del menu lateral. Va por composer y no desde
        // cada controlador: el menu vive en el layout, asi que toda vista
        // nueva lo necesitaria y seria facil olvidarlo en alguna.
        View::composer('layouts.app', function ($view) {
            $view->with('navBorradores', auth()->check()
                ? Survey::where('user_id', auth()->id())->where('status', 'draft')->count()
                : 0);
        });
    }
}
