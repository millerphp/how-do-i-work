<?php

namespace App\Providers;

use App\Contracts\FrameworkDetector;
use App\Contracts\PhpAstParser;
use App\Contracts\SourceFetcher;
use App\Services\FrameworkExtractor;
use App\Services\GitSourceFetcher;
use App\Services\LaravelEndpointExtractor;
use App\Services\LaravelFrameworkDetector;
use App\Services\LaravelModelExtractor;
use App\Services\NikicPhpAstParser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SourceFetcher::class, GitSourceFetcher::class);
        $this->app->bind(PhpAstParser::class, NikicPhpAstParser::class);
        $this->app->bind(FrameworkDetector::class, LaravelFrameworkDetector::class);

        // The framework-extraction registry (M6, ADR-0007): one detector plus the
        // per-framework extractors. New frameworks register more extractors here.
        $this->app->singleton(FrameworkExtractor::class, fn ($app): FrameworkExtractor => new FrameworkExtractor(
            $app->make(FrameworkDetector::class),
            [$app->make(LaravelEndpointExtractor::class)],
            [$app->make(LaravelModelExtractor::class)],
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
