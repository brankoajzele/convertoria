<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Message\ProcessConversionJobMessage;
use App\Repository\ConversionJobRepository;
use App\Tests\Support\WebIntegrationTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class SubmitConversionJobControllerTest extends WebIntegrationTestCase
{
    public function testSubmitReturnsAcceptedAndDispatchesAsyncMessage(): void
    {
        $this->client->request(
            'POST',
            '/api/v1/conversion-jobs',
            ['outputFormat' => 'json'],
            ['file' => $this->createUploadedFile('input.csv', "name,age\nAda,34\n", 'text/csv')],
        );

        $this->assertStatusCode(Response::HTTP_ACCEPTED);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('queued', $payload['status']);
        self::assertStringStartsWith('/api/v1/conversion-jobs/', $payload['statusUrl']);
        self::assertStringStartsWith('/api/v1/conversion-jobs/', $payload['downloadUrl']);

        $job = $this->container->get(ConversionJobRepository::class)->find($payload['id']);
        self::assertNotNull($job);
        self::assertSame('input.csv', $job->getOriginalFilename());

        /** @var InMemoryTransport $transport */
        $transport = $this->container->get('messenger.transport.async');
        $envelopes = $transport->getSent();

        self::assertCount(1, $envelopes);
        self::assertInstanceOf(ProcessConversionJobMessage::class, $envelopes[0]->getMessage());
        self::assertSame($payload['id'], $envelopes[0]->getMessage()->jobId);
    }

    public function testSubmitRejectsUnsupportedInputExtension(): void
    {
        $this->client->request(
            'POST',
            '/api/v1/conversion-jobs',
            ['outputFormat' => 'json'],
            ['file' => $this->createUploadedFile('input.txt', 'not supported', 'text/plain')],
        );

        $this->assertStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertStringContainsString('Unsupported input file extension', $payload['message']);
    }

    public function testSubmitRejectsUnsupportedOutputFormat(): void
    {
        $this->client->request(
            'POST',
            '/api/v1/conversion-jobs',
            ['outputFormat' => 'yaml'],
            ['file' => $this->createUploadedFile('input.csv', "name,age\nAda,34\n", 'text/csv')],
        );

        $this->assertStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('Validation failed.', $payload['message']);
        self::assertSame('outputFormat', $payload['errors'][0]['field']);
    }

    public function testSubmitRejectsMissingFile(): void
    {
        $this->client->request(
            'POST',
            '/api/v1/conversion-jobs',
            ['outputFormat' => 'json'],
        );

        $this->assertStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
        $payload = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('Validation failed.', $payload['message']);
        self::assertSame('file', $payload['errors'][0]['field']);
    }
}
