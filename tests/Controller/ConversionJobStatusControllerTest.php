<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\ConversionJob;
use App\Enum\InputFileFormat;
use App\Enum\OutputFileFormat;
use App\Repository\ConversionJobRepository;
use App\Tests\Support\WebIntegrationTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ConversionJobStatusControllerTest extends WebIntegrationTestCase
{
    public function testShowReturnsExpectedJobStructure(): void
    {
        $job = new ConversionJob(
            '123e4567-e89b-12d3-a456-426614174000',
            'input.csv',
            'input/job/source.csv',
            InputFileFormat::Csv,
            OutputFileFormat::Json,
            new \DateTimeImmutable('2026-03-20T10:00:00+00:00'),
        );

        $this->container->get(ConversionJobRepository::class)->save($job, true);

        $this->client->request('GET', '/api/v1/conversion-jobs/' . $job->getId());

        $this->assertSuccessfulResponse();
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame($job->getId(), $payload['id']);
        self::assertSame('input.csv', $payload['originalFilename']);
        self::assertSame('csv', $payload['inputFormat']);
        self::assertSame('json', $payload['outputFormat']);
        self::assertSame('queued', $payload['status']);
        self::assertNull($payload['downloadUrl']);
    }

    public function testShowReturnsNotFoundForUnknownJob(): void
    {
        $this->client->request('GET', '/api/v1/conversion-jobs/00000000-0000-0000-0000-000000000000');

        $this->assertStatusCode(Response::HTTP_NOT_FOUND);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('Conversion job not found.', $payload['message']);
    }
}
