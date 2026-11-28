<?php

namespace App\Http\Middleware;

use App\Domain\Billing\Services\BillingService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * @var string
     */
    protected $rootView = 'app';

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'app' => [
                'name' => config('app.name'),
                'version' => config('app.version'),
            ],
            'auth' => [
                'user' => $user === null ? null : [
                    'id' => $user->getKey(),
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_admin' => (bool) $user->is_admin,
                    'credit_balance_nano_usd' => (int) $user->credit_balance_nano_usd,
                    // What the user can actually spend: balance minus credit
                    // reserved for queued generations. The header shows this so
                    // it agrees with every page that gates on affordability.
                    'available_credit_nano_usd' => app(BillingService::class)->available($user)->value,
                ],
            ],
        ];
    }
}
