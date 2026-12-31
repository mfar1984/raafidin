<?php

namespace App\Providers;

use App\Assistant\Assistant;
use App\Assistant\ClaudeAssistant;
use App\Assistant\FakeAssistant;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The sample assistant is for tests and local trials only; the live server always asks Claude.
        $this->app->bind(Assistant::class, fn ($app) => config('assistant.driver') === 'fake' && ! $app->environment('production')
            ? new FakeAssistant
            : new ClaudeAssistant);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
