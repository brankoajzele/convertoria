<?php

declare(strict_types=1);

namespace App\Message;

final readonly class ProcessConversionJobMessage
{
    public function __construct(
        public string $jobId,
    ) {
    }
}
