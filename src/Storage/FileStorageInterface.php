<?php

declare(strict_types=1);

namespace App\Storage;

use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use Symfony\Component\HttpFoundation\File\UploadedFile;

interface FileStorageInterface
{
    public function storeInput(UploadedFile $file, string $jobId, InputFileFormat $format): string;

    public function writeOutput(string $jobId, OutputFileFormat $format, string $contents): string;

    public function resolvePath(string $storedPath): string;

    public function fileExists(string $storedPath): bool;
}
