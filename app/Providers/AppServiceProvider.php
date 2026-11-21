<?php

namespace App\Providers;

use App\Ocr\AiReceiptOcrProvider;
use App\Ocr\FakeReceiptOcrProvider;
use App\Ocr\ReceiptOcrProvider;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // An explicit driver rather than the AI SDK's own faking: `fake` is the
        // default everywhere, so a local or CI run never spends money on a scan
        // unless OCR_DRIVER=anthropic is set on purpose.
        $this->app->singleton(ReceiptOcrProvider::class, function (): ReceiptOcrProvider {
            return match (config('services.ocr.driver')) {
                'anthropic' => new AiReceiptOcrProvider(
                    model: config('services.ocr.anthropic.model'),
                    disk: config('filesystems.receipts_disk'),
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
        $this->configureRateLimiting();
    }

    /**
     * Limits for the token API and for OCR, which costs money per call.
     * Fortify's web login limiters live in FortifyServiceProvider.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api-token', fn (Request $request): Limit => Limit::perMinute(5)->by(
            Str::transliterate(Str::lower($request->string('email')->toString())).'|'.$request->ip()
        ));

        RateLimiter::for('api-register', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('receipt-scans', fn (Request $request): Limit => Limit::perMinute(10)->by(
            $request->user()?->id ?: $request->ip()
        ));

        RateLimiter::for('payment-request-reports', fn (Request $request): Limit => Limit::perMinute(5)->by(
            $request->ip().'|'.$request->route('token')
        ));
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
