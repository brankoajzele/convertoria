<?php

declare(strict_types=1);

namespace App\Storage;

use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final readonly class LocalFileStorage implements FileStorageInterface
{
    private Filesystem $filesystem;
    private string $absoluteStorageRoot;

    public function __construct(
        string $storageRoot,
        string $projectDir,
    ) {
        $this->filesystem = new Filesystem();
        $this->absoluteStorageRoot = \str_starts_with($storageRoot, '/')
            ? \rtrim($storageRoot, '/')
            : \rtrim($projectDir . '/' . $storageRoot, '/');
    }

    public function storeInput(UploadedFile $file, string $jobId, InputFileFormat $format): string
    {
        $relativePath = \sprintf('input/%s/source.%s', $jobId, $format->value);
        $absolutePath = $this->resolvePath($relativePath);

        $this->filesystem->mkdir(\dirname($absolutePath));
        $file->move(\dirname($absolutePath), \basename($absolutePath));

        return $relativePath;
    }

    public function writeOutput(string $jobId, OutputFileFormat $format, string $contents): string
    {
        $relativePath = \sprintf('output/%s/converted.%s', $jobId, $format->extension());
        $absolutePath = $this->resolvePath($relativePath);

        $this->filesystem->mkdir(\dirname($absolutePath));
        $this->filesystem->dumpFile($absolutePath, $contents);

        return $relativePath;
    }

    public function resolvePath(string $storedPath): string
    {
        return \sprintf('%s/%s', $this->absoluteStorageRoot, \ltrim($storedPath, '/'));
    }

    public function fileExists(string $storedPath): bool
    {
        return \is_file($this->resolvePath($storedPath));
    }
}
