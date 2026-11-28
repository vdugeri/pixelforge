<?php

declare(strict_types=1);

namespace App\Domain\Pixelforge\Data;

final readonly class UsageReport
{
    /**
     * @param  list<UsageDay>  $days
     */
    public function __construct(
        public string $startDate,
        public string $endDate,
        public array $days,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            startDate: (string) $data['start_date'],
            endDate: (string) $data['end_date'],
            days: array_map(
                static fn (array $day): UsageDay => UsageDay::fromArray($day),
                array_values((array) $data['data']),
            ),
        );
    }
}
