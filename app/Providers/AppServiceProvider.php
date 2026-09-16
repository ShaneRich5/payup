<?php

namespace App\Providers;

use App\Ocr\ClaudeReceiptOcrProvider;
use App\Ocr\FakeReceiptOcrProvider;
use App\Ocr\ReceiptOcrProvider;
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
        $this->app->singleton(ReceiptOcrProvider::class, function (): ReceiptOcrProvider {
            return match (config('services.ocr.driver')) {
                'anthropic' => new ClaudeReceiptOcrProvider(
                    apiKey: config('services.ocr.anthropic.key'),
                    model: config('services.ocr.anthropic.model'),
                ),
                default => new FakeReceiptOcrProvider,
            };
        });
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
