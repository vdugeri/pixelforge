<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        RateLimiter::for('generations', function (Request $request): Limit {
            return Limit::perMinute((int) config('generation.rate_limits.create_per_minute', 30))
                ->by('generations:'.$this->throttleKey($request))
                ->response(function (Request $request, array $headers): RedirectResponse {
                    $seconds = max(1, (int) ($headers['Retry-After'] ?? 60));

                    return back()->withErrors([
                        'throttle' => "You're creating images too quickly. Please wait {$seconds} seconds and try again.",
                    ]);
                });
        });

        RateLimiter::for('estimates', function (Request $request): Limit {
            return Limit::perMinute((int) config('generation.rate_limits.estimate_per_minute', 120))
                ->by('estimates:'.$this->throttleKey($request))
                ->response(function (Request $request, array $headers): JsonResponse {
                    $seconds = max(1, (int) ($headers['Retry-After'] ?? 60));

                    return response()->json([
                        'message' => "Too many price estimates. Please wait {$seconds} seconds and try again.",
                    ], 429, $headers);
                });
        });
    }

    private function throttleKey(Request $request): string
    {
        return (string) ($request->user()?->getAuthIdentifier() ?? $request->ip());
    }
}
