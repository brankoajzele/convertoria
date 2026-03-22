<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Component\HttpFoundation\File\UploadedFile;

trait TemporaryFilesTrait
{
    /**
     * @var list<string>
     */
    private array $temporaryFiles = [];

    protected function createUploadedFile(
        string $clientFilename,
        string $contents,
        ?string $mimeType = null,
    ): UploadedFile {
        $path = tempnam(sys_get_temp_dir(), 'convertoria-test-');
        if ($path === false) {
            throw new \RuntimeException('Unable to create a temporary file.');
        }

        file_put_contents($path, $contents);
        $this->temporaryFiles[] = $path;

        return new UploadedFile(
            $path,
            $clientFilename,
            $mimeType,
            null,
            true,
        );
    }

    protected function cleanupTemporaryFiles(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        $this->temporaryFiles = [];
    }
}
