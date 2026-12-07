<?php

declare(strict_types=1);

namespace SloukaPetr\Fio\Data;

use SloukaPetr\Fio\Enums\StatementFormat;

final readonly class FioFile
{
    public function __construct(
        public string $content,
        public StatementFormat $format,
        public string $filename,
        public string $mimeType,
    ) {}
}
