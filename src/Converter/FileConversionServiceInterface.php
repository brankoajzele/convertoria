<?php

declare(strict_types=1);

namespace App\Converter;

use App\Entity\ConversionJob;

interface FileConversionServiceInterface
{
    public function convert(ConversionJob $job, string $absoluteInputPath): string;
}
