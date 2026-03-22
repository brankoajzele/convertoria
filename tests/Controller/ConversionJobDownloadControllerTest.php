<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ConversionJob;
use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use App\Repository\ConversionJobRepository;
use App\Storage\LocalFileStorage;
use App\Tests\Support\WebIntegrationTestCase;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

final class ConversionJobDownloadControllerTest extends WebIntegrationTestCase
{
    public function testDownloadReturnsCompletedFile(): void
    {
        $job = new ConversionJob(
            '123e4567-e89b-12d3-a456-426614174001',
            'input.csv',
            'input/job/source.csv',
            InputFileFormat::Csv,
            OutputFileFormat::Json,
        );

        $outputPath = $this->container->get(LocalFileStorage::class)->writeOutput(
            $job->getId(),
            OutputFileFormat::Json,
            "{\"ok\":true}\n",
        );

        $job->markCompleted($outputPath);
        $this->container->get(ConversionJobRepository::class)->save($job, true);

        $this->client->request('GET', '/api/v1/conversion-jobs/' . $job->getId() . '/download');

        $this->assertSuccessfulResponse();
        self::assertSame('application/json', (string) $this->client->getResponse()->headers->get('content-type'));
        self::assertStringContainsString('attachment; filename=input.json', (string) $this->client->getResponse()->headers->get('content-disposition'));
        self::assertInstanceOf(BinaryFileResponse::class, $this->client->getResponse());
        self::assertSame("{\"ok\":true}\n", file_get_contents($this->client->getResponse()->getFile()->getPathname()));
    }

    public function testDownloadReturnsConflictWhenJobIsIncomplete(): void
    {
        $job = new ConversionJob(
            '123e4567-e89b-12d3-a456-426614174002',
            'input.csv',
            'input/job/source.csv',
            InputFileFormat::Csv,
            OutputFileFormat::Json,
        );

        $this->container->get(ConversionJobRepository::class)->save($job, true);

        $this->client->request('GET', '/api/v1/conversion-jobs/' . $job->getId() . '/download');

        $this->assertStatusCode(Response::HTTP_CONFLICT);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('Conversion job is not completed yet.', $payload['message']);
    }
}
