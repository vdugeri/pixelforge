<?php

namespace Tests\Feature\Generation;

use App\Domain\Generation\Jobs\PollGenerationJob;
use App\Domain\Generation\Jobs\SubmitGenerationJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DuplicateJobTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config(['queue.default' => 'database']);
    }

    #[Test]
    public function repeated_poll_dispatches_for_one_generation_queue_a_single_job(): void
    {
        PollGenerationJob::dispatch(1);
        PollGenerationJob::dispatch(1);
        PollGenerationJob::dispatch(1);
        PollGenerationJob::dispatch(2);

        $this->assertSame(2, DB::table('jobs')->count());
    }

    #[Test]
    public function repeated_submit_dispatches_for_one_generation_queue_a_single_job(): void
    {
        SubmitGenerationJob::dispatch(1);
        SubmitGenerationJob::dispatch(1);
        SubmitGenerationJob::dispatch(2);

        $this->assertSame(2, DB::table('jobs')->count());
    }
}
