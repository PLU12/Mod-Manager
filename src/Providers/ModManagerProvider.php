<?php

namespace PelicanModManager\Providers;

use Illuminate\Support\ServiceProvider;

class ModManagerProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/mod-manager.php', 'mod-manager');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../../lang', 'mod-manager');
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'mod-manager');
    }
}
