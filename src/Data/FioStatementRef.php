<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Data;

/**
 * Year and number of an official statement. The `lastStatement` body is unverified;
 * the client reads the text form `year,number` assumed in the API extract.
 */
final readonly class FioStatementRef
{
    public function __construct(
        public int $year,
        public int $number,
    ) {}

    /**
     * @return array{year: int, number: int}
     */
    public function toArray(): array
    {
        return [
            'year' => $this->year,
            'number' => $this->number,
        ];
    }
}
