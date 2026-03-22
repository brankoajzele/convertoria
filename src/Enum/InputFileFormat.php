<?php

declare(strict_types=1);

namespace App\Enum;

use App\Exception\UnsupportedInputFormatException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

enum InputFileFormat: string
{
    case Csv = 'csv';
    case Json = 'json';
    case Xlsx = 'xlsx';
    case Ods = 'ods';

    public static function fromUploadedFile(UploadedFile $file): self
    {
        $extension = \strtolower((string) $file->getClientOriginalExtension());
        $format = self::tryFrom($extension);

        if ($format === null) {
            throw new UnsupportedInputFormatException(\sprintf(
                'Unsupported input file extension "%s". Supported input formats: %s.',
                $extension !== '' ? $extension : 'unknown',
                \implode(', ', self::values()),
            ));
        }

        $mimeType = \strtolower((string) $file->getMimeType());
        if (
            $mimeType !== ''
            && $mimeType !== 'application/octet-stream'
            && !\in_array($mimeType, $format->allowedMimeTypes(), true)
        ) {
            throw new UnsupportedInputFormatException(\sprintf(
                'Uploaded file MIME type "%s" does not match the expected "%s" format.',
                $mimeType,
                $format->value,
            ));
        }

        return $format;
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return \array_map(
            static fn (self $format): string => $format->value,
            self::cases(),
        );
    }

    /**
     * @return list<string>
     */
    public function allowedMimeTypes(): array
    {
        return match ($this) {
            self::Csv => ['application/csv', 'application/vnd.ms-excel', 'text/csv', 'text/plain', 'text/x-csv'],
            self::Json => ['application/json', 'text/plain'],
            self::Xlsx => [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
            ],
            self::Ods => [
                'application/vnd.oasis.opendocument.spreadsheet',
                'application/zip',
            ],
        };
    }
}
