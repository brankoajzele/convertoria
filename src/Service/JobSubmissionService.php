<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ConversionJob;
use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use App\Message\ProcessConversionJobMessage;
use App\Repository\ConversionJobRepository;
use App\Storage\FileStorageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Messenger\Exception\ExceptionInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Uid\Uuid;

final readonly class JobSubmissionService
{
    public function __construct(
        private FileStorageInterface $fileStorage,
        private ConversionJobRepository $jobs,
        private MessageBusInterface $messageBus,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws ExceptionInterface
     */
    public function submit(UploadedFile $file, string $requestedOutputFormat): ConversionJob
    {
        $jobId = Uuid::v7()->toRfc4122();
        $inputFormat = InputFileFormat::fromUploadedFile($file);
        $outputFormat = OutputFileFormat::fromString($requestedOutputFormat);
        $storedInputPath = $this->fileStorage->storeInput($file, $jobId, $inputFormat);

        $job = new ConversionJob(
            $jobId,
            $file->getClientOriginalName(),
            $storedInputPath,
            $inputFormat,
            $outputFormat,
        );

        $this->jobs->save($job, true);
        $this->messageBus->dispatch(new ProcessConversionJobMessage($job->getId()));

        $this->logger->info('Conversion job submitted.', [
            'jobId' => $job->getId(),
            'inputFormat' => $job->getInputFormat()->value,
            'outputFormat' => $job->getOutputFormat()->value,
        ]);

        return $job;
    }
}
