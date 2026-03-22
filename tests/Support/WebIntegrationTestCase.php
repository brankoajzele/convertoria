<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Response;

abstract class WebIntegrationTestCase extends KernelIntegrationTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = new KernelBrowser($this->kernel);
    }

    protected function assertStatusCode(int $expected): void
    {
        self::assertSame($expected, $this->client->getResponse()->getStatusCode());
    }

    protected function assertSuccessfulResponse(): void
    {
        $statusCode = $this->client->getResponse()->getStatusCode();

        self::assertGreaterThanOrEqual(Response::HTTP_OK, $statusCode);
        self::assertLessThan(Response::HTTP_MULTIPLE_CHOICES, $statusCode);
    }
}
