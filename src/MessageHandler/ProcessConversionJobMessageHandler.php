<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Converter\FileConversionServiceInterface;
use App\Enum\ConversionJobStatus;
use App\Message\ProcessConversionJobMessage;
use App\Repository\ConversionJobRepository;
use App\Storage\FileStorageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final readonly class ProcessConversionJobMessageHandler
{
    public function __construct(
        private ConversionJobRepository $jobs,
        private FileStorageInterface $fileStorage,
        private FileConversionServiceInterface $converter,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(ProcessConversionJobMessage $message): void
    {
        $job = $this->jobs->find($message->jobId);
        if ($job === null) {
            $this->logger->warning('Discarded conversion message for missing job.', ['jobId' => $message->jobId]);

            return;
        }

        if ($job->getStatus() !== ConversionJobStatus::Queued) {
            $this->logger->info('Skipping conversion message for job in non-queued state.', [
                'jobId' => $job->getId(),
                'status' => $job->getStatus()->value,
            ]);

            return;
        }

        try {
            $job->markProcessing();
            $this->jobs->save($job, true);

            $outputContents = $this->converter->convert($job, $this->fileStorage->resolvePath($job->getStoredInputPath()));
            $storedOutputPath = $this->fileStorage->writeOutput($job->getId(), $job->getOutputFormat(), $outputContents);

            $job->markCompleted($storedOutputPath);
            $this->jobs->save($job, true);

            $this->logger->info('Conversion job completed.', ['jobId' => $job->getId()]);
        } catch (\Throwable $exception) {
            $job->markFailed($exception->getMessage());
            $this->jobs->save($job, true);

            $this->logger->error('Conversion job failed.', [
                'jobId' => $job->getId(),
                'exception' => $exception,
            ]);
        }
    }
}
