<?php

namespace Tests\Feature\Reporting;

use App\Domain\Identity\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdminReportAccessTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function regular_users_cannot_view_the_admin_report(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $this->actingAs($user)->get('/admin/report')->assertForbidden();
    }

    #[Test]
    public function admins_can_view_the_report(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)
            ->get('/admin/report')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Admin/Report')
                ->has('report.days')
                ->has('report.per_user')
                ->where('report.totals.revenue_nano_usd', 0));
    }
}
