<?php

declare(strict_types=1);

namespace App\DTO;

use App\Enum\OutputFileFormat;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final readonly class SubmitConversionJobRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'outputFormat is required.')]
        #[Assert\Choice(callback: [OutputFileFormat::class, 'values'], message: 'outputFormat must be one of: {{ choices }}.')]
        public string $outputFormat,
        #[Assert\NotNull(message: 'file is required.')]
        #[Assert\File(maxSize: '1G')]
        public ?UploadedFile $file,
    ) {
    }

    #[Assert\Callback]
    public function validate(ExecutionContextInterface $context): void
    {
        if ($this->file instanceof UploadedFile && ((int) $this->file->getSize()) <= 0) {
            $context->buildViolation('Uploaded file must be non-empty.')
                ->atPath('file')
                ->addViolation();
        }
    }
}
