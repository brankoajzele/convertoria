<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\ConversionJobStatus;
use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use App\Repository\ConversionJobRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ConversionJobRepository::class)]
#[ORM\Table(name: 'conversion_jobs')]
class ConversionJob
{
    #[ORM\Id]
    #[ORM\Column(type: Types::STRING, length: 36, unique: true)]
    private string $id;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $originalFilename;

    #[ORM\Column(type: Types::STRING, length: 512)]
    private string $storedInputPath;

    #[ORM\Column(type: Types::STRING, length: 512, nullable: true)]
    private ?string $storedOutputPath = null;

    #[ORM\Column(type: Types::STRING, length: 16, enumType: InputFileFormat::class)]
    private InputFileFormat $inputFormat;

    #[ORM\Column(type: Types::STRING, length: 16, enumType: OutputFileFormat::class)]
    private OutputFileFormat $outputFormat;

    #[ORM\Column(type: Types::STRING, length: 16, enumType: ConversionJobStatus::class)]
    private ConversionJobStatus $status;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $errorMessage = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $completedAt = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $failedAt = null;

    public function __construct(
        string $id,
        string $originalFilename,
        string $storedInputPath,
        InputFileFormat $inputFormat,
        OutputFileFormat $outputFormat,
        ?\DateTimeImmutable $createdAt = null,
    ) {
        $this->id = $id;
        $this->originalFilename = $originalFilename;
        $this->storedInputPath = $storedInputPath;
        $this->inputFormat = $inputFormat;
        $this->outputFormat = $outputFormat;
        $this->status = ConversionJobStatus::Queued;
        $this->createdAt = $createdAt ?? new \DateTimeImmutable();
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getOriginalFilename(): string
    {
        return $this->originalFilename;
    }

    public function getStoredInputPath(): string
    {
        return $this->storedInputPath;
    }

    public function getStoredOutputPath(): ?string
    {
        return $this->storedOutputPath;
    }

    public function getInputFormat(): InputFileFormat
    {
        return $this->inputFormat;
    }

    public function getOutputFormat(): OutputFileFormat
    {
        return $this->outputFormat;
    }

    public function getStatus(): ConversionJobStatus
    {
        return $this->status;
    }

    public function getErrorMessage(): ?string
    {
        return $this->errorMessage;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function getCompletedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
    }

    public function getFailedAt(): ?\DateTimeImmutable
    {
        return $this->failedAt;
    }

    public function markProcessing(?\DateTimeImmutable $now = null): void
    {
        $this->status = ConversionJobStatus::Processing;
        $this->startedAt = $now ?? new \DateTimeImmutable();
        $this->completedAt = null;
        $this->failedAt = null;
        $this->errorMessage = null;
        $this->storedOutputPath = null;
    }

    public function markCompleted(string $storedOutputPath, ?\DateTimeImmutable $now = null): void
    {
        $this->status = ConversionJobStatus::Completed;
        $this->storedOutputPath = $storedOutputPath;
        $this->completedAt = $now ?? new \DateTimeImmutable();
        $this->failedAt = null;
        $this->errorMessage = null;
    }

    public function markFailed(string $errorMessage, ?\DateTimeImmutable $now = null): void
    {
        $this->status = ConversionJobStatus::Failed;
        $this->errorMessage = \mb_substr($errorMessage, 0, 2000);
        $this->completedAt = null;
        $this->failedAt = $now ?? new \DateTimeImmutable();
        $this->storedOutputPath = null;
    }

    public function buildDownloadFilename(): string
    {
        $base = \pathinfo($this->originalFilename, \PATHINFO_FILENAME);
        $base = $base !== '' ? $base : $this->id;

        return \sprintf('%s.%s', $base, $this->outputFormat->extension());
    }
}
