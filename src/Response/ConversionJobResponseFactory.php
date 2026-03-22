<?php

declare(strict_types=1);

namespace App\Response;

use App\Entity\ConversionJob;
use App\Enum\ConversionJobStatus;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class ConversionJobResponseFactory
{
    public function __construct(
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function createSubmission(ConversionJob $job): array
    {
        return [
            'id' => $job->getId(),
            'status' => $job->getStatus()->value,
            'statusUrl' => $this->statusUrl($job),
            'downloadUrl' => $this->downloadUrl($job),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function createDetails(ConversionJob $job): array
    {
        return [
            'id' => $job->getId(),
            'originalFilename' => $job->getOriginalFilename(),
            'inputFormat' => $job->getInputFormat()->value,
            'outputFormat' => $job->getOutputFormat()->value,
            'status' => $job->getStatus()->value,
            'errorMessage' => $job->getErrorMessage(),
            'createdAt' => $job->getCreatedAt()->format(\DATE_ATOM),
            'startedAt' => $job->getStartedAt()?->format(\DATE_ATOM),
            'completedAt' => $job->getCompletedAt()?->format(\DATE_ATOM),
            'failedAt' => $job->getFailedAt()?->format(\DATE_ATOM),
            'downloadUrl' => $job->getStatus() === ConversionJobStatus::Completed ? $this->downloadUrl($job) : null,
        ];
    }

    private function statusUrl(ConversionJob $job): string
    {
        return $this->urlGenerator->generate('conversion_job_show', ['id' => $job->getId()]);
    }

    private function downloadUrl(ConversionJob $job): string
    {
        return $this->urlGenerator->generate('conversion_job_download', ['id' => $job->getId()]);
    }
}
