<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Commands;

use App\Domain\Reporting\Services\IntegrationHealthService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

final class IntegrationDoctorCommand extends Command
{
    protected $signature = 'pixelforge:doctor';

    protected $description = 'Check the Pixelforge key, webhook delivery and reconciliation health';

    public function handle(IntegrationHealthService $health): int
    {
        $snapshot = $health->snapshot();

        Log::info('integration.health', ['event' => 'integration.health', ...$snapshot]);

        foreach ($snapshot as $key => $value) {
            $display = match (true) {
                $value === null => '—',
                is_bool($value) => $value ? 'yes' : 'no',
                default => (string) $value,
            };

            $this->line(sprintf('%-40s %s', $key, $display));
        }

        if (! $snapshot['webhook_healthy']) {
            $this->newLine();
            $this->warn('No webhooks received for generations created with the current key in the last 24 hours.');
            $this->line('Check that the Pixelforge dashboard key matches PIXELFORGE_API_KEY, that its webhook URL is https://<host>/webhooks/pixelforge, and send a test event.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('Pixelforge integration looks healthy.');

        return self::SUCCESS;
    }
}
