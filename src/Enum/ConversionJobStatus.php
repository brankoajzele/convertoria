<?php

declare(strict_types=1);

namespace App\Enum;

enum ConversionJobStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';
}
