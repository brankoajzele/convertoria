<?php

declare(strict_types=1);

namespace App\Tests\MessageHandler;

use App\Converter\FileConversionServiceInterface;
use App\Entity\ConversionJob;
use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use App\Message\ProcessConversionJobMessage;
use App\MessageHandler\ProcessConversionJobMessageHandler;
use App\Repository\ConversionJobRepository;
use App\Storage\LocalFileStorage;
use App\Tests\Support\KernelIntegrationTestCase;

final class ProcessConversionJobMessageHandlerTest extends KernelIntegrationTestCase
{
    public function testHandlerTransitionsQueuedJobToCompletedAndWritesOutput(): void
    {
        $job = $this->createQueuedJob();

        $this->container->get(ProcessConversionJobMessageHandler::class)(
            new ProcessConversionJobMessage($job->getId()),
        );

        $reloaded = $this->container->get(ConversionJobRepository::class)->find($job->getId());
        self::assertNotNull($reloaded);
        self::assertSame('completed', $reloaded->getStatus()->value);
        self::assertNotNull($reloaded->getStartedAt());
        self::assertNotNull($reloaded->getCompletedAt());
        self::assertNotNull($reloaded->getStoredOutputPath());
        $storage = $this->container->get(LocalFileStorage::class);
        self::assertTrue($storage->fileExists($reloaded->getStoredOutputPath()));

        $output = file_get_contents($storage->resolvePath($reloaded->getStoredOutputPath()));
        self::assertNotFalse($output);

        $payload = json_decode($output, true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($payload);
        self::assertTrue(array_is_list($payload));
        self::assertSame('Ada', $payload[0]['name']);
        self::assertSame('34', $payload[0]['age']);
    }

    public function testHandlerMarksJobAsFailedWhenConverterThrows(): void
    {
        $job = $this->createQueuedJob();
        $repository = $this->container->get(ConversionJobRepository::class);
        $storage = $this->container->get(LocalFileStorage::class);
        $logger = $this->container->get('logger');

        $handler = new ProcessConversionJobMessageHandler(
            $repository,
            $storage,
            new class() implements FileConversionServiceInterface {
                public function convert(ConversionJob $job, string $absoluteInputPath): string
                {
                    throw new \RuntimeException('Synthetic conversion failure.');
                }
            },
            $logger,
        );

        $handler(new ProcessConversionJobMessage($job->getId()));

        $reloaded = $repository->find($job->getId());
        self::assertNotNull($reloaded);
        self::assertSame('failed', $reloaded->getStatus()->value);
        self::assertSame('Synthetic conversion failure.', $reloaded->getErrorMessage());
        self::assertNotNull($reloaded->getFailedAt());
    }

    private function createQueuedJob(): ConversionJob
    {
        $uploadedFile = $this->createUploadedFile('input.csv', "name,age\nAda,34\n", 'text/csv');
        $storage = $this->container->get(LocalFileStorage::class);
        $jobId = '123e4567-e89b-12d3-a456-' . substr(bin2hex(random_bytes(6)), 0, 12);
        $storedInputPath = $storage->storeInput($uploadedFile, $jobId, InputFileFormat::Csv);

        $job = new ConversionJob(
            $jobId,
            'input.csv',
            $storedInputPath,
            InputFileFormat::Csv,
            OutputFileFormat::Json,
        );

        $this->container->get(ConversionJobRepository::class)->save($job, true);

        return $job;
    }
}
