<?php

declare(strict_types=1);

namespace App\Enum;

use InvalidArgumentException;

enum OutputFileFormat: string
{
    case Json = 'json';
    case Xml = 'xml';

    public static function fromString(string $value): self
    {
        return self::tryFrom(\strtolower(\trim($value))) ?? throw new InvalidArgumentException(\sprintf(
            'Unsupported output format "%s". Supported output formats: %s.',
            $value,
            \implode(', ', self::values()),
        ));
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

    public function extension(): string
    {
        return $this->value;
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Json => 'application/json',
            self::Xml => 'application/xml',
        };
    }
}
