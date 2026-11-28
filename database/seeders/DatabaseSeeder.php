<?php

namespace Database\Seeders;

use App\Domain\Billing\Enums\LedgerEntryType;
use App\Domain\Billing\Models\LedgerEntry;
use App\Domain\Identity\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed demo accounts. Passwords are for local evaluation only.
     */
    public function run(): void
    {
        $this->seedAccount(
            email: (string) env('SEED_ADMIN_EMAIL', 'admin@example.com'),
            name: 'Operator',
            password: (string) env('SEED_ADMIN_PASSWORD', 'password'),
            isAdmin: true,
            balanceNanoUsd: 100_000_000_000,
        );

        $this->seedAccount(
            email: (string) env('SEED_USER_EMAIL', 'demo@example.com'),
            name: 'Demo User',
            password: (string) env('SEED_USER_PASSWORD', 'password'),
            isAdmin: false,
            balanceNanoUsd: 5_000_000_000,
        );
    }

    private function seedAccount(
        string $email,
        string $name,
        string $password,
        bool $isAdmin,
        int $balanceNanoUsd,
    ): void {
        $user = User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => $password,
                'is_admin' => $isAdmin,
                'credit_balance_nano_usd' => 0,
            ],
        );

        $user->forceFill([
            'name' => $name,
            'is_admin' => $isAdmin,
        ])->save();

        $hasLedger = LedgerEntry::query()->where('user_id', $user->getKey())->exists();

        if ($hasLedger || (int) $user->credit_balance_nano_usd !== 0) {
            return;
        }

        DB::transaction(function () use ($user, $balanceNanoUsd): void {
            $locked = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $locked->credit_balance_nano_usd = $balanceNanoUsd;
            $locked->save();

            LedgerEntry::query()->create([
                'user_id' => $locked->getKey(),
                'generation_id' => null,
                'type' => LedgerEntryType::Adjustment,
                'amount_nano_usd' => $balanceNanoUsd,
                'description' => 'Demo opening balance',
                'created_at' => now(),
            ]);
        });
    }
}
