<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Billing\Services\BillingService;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepository;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly BillingService $billing,
    ) {}

    /**
     * @throws ValidationException
     */
    public function login(string $email, string $password, bool $remember = false): User
    {
        if (! Auth::attempt(['email' => $email, 'password' => $password], $remember)) {
            Log::warning('auth.failed', [
                'event' => 'auth.failed',
                'reason' => 'invalid_credentials',
            ]);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        Log::info('auth.login', [
            'event' => 'auth.login',
            'user_id' => $user->getAuthIdentifier(),
        ]);

        return $user;
    }

    /**
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        $user = DB::transaction(function () use ($data): User {
            $user = $this->users->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'is_admin' => false,
                'credit_balance_nano_usd' => 0,
            ]);

            $this->billing->grantWelcomeCredit($user);

            return $user;
        });

        Auth::login($user);

        Log::info('auth.registered', [
            'event' => 'auth.registered',
            'user_id' => $user->getAuthIdentifier(),
        ]);

        return $user;
    }

    public function logout(): void
    {
        $userId = Auth::id();

        Auth::logout();

        Log::info('auth.logout', [
            'event' => 'auth.logout',
            'user_id' => $userId,
        ]);
    }
}
