<?php

namespace Tests\Feature\Billing;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Repositories\UserRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserLockOrderingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Inserting a generation takes a FOR KEY SHARE lock on its user row through
     * the foreign key. A later FOR UPDATE on that row from two concurrent
     * requests deadlocks (each waits for the other's key-share lock), so the
     * balance lock must be FOR NO KEY UPDATE, which does not conflict with it.
     */
    #[Test]
    public function the_balance_lock_does_not_conflict_with_foreign_key_share_locks(): void
    {
        $user = User::factory()->create();

        DB::enableQueryLog();

        DB::transaction(fn () => app(UserRepository::class)->lockById($user->getKey()));

        $locking = collect(DB::getQueryLog())
            ->pluck('query')
            ->first(fn (string $sql): bool => str_contains(strtolower($sql), 'from "users"'));

        $this->assertNotNull($locking);
        $this->assertStringContainsString('for no key update', strtolower($locking));
        $this->assertStringNotContainsString('for update', strtolower($locking));
    }
}
