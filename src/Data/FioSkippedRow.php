<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Data;

/**
 * A movement row that could not be mapped. The reason is `invalid_amount`,
 * `invalid_date`, or `missing_id`.
 */
final readonly class FioSkippedRow
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $reason,
        public array $raw,
    ) {}
}
