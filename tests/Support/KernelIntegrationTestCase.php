<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Kernel;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

abstract class KernelIntegrationTestCase extends TestCase
{
    use TemporaryFilesTrait;

    protected Kernel $kernel;
    protected ContainerInterface $container;

    protected function setUp(): void
    {
        parent::setUp();

        $this->primeTestEnvironment();

        $this->kernel = new Kernel('test', true);
        $this->kernel->boot();

        $kernelContainer = $this->kernel->getContainer();
        $this->container = $kernelContainer->has('test.service_container')
            ? $kernelContainer->get('test.service_container')
            : $kernelContainer;

        $this->resetDatabase();
        $this->resetStorage();
        $this->resetMessengerTransports();
    }

    protected function tearDown(): void
    {
        $this->cleanupTemporaryFiles();
        $this->kernel->shutdown();

        parent::tearDown();
    }

    private function resetDatabase(): void
    {
        $entityManager = $this->container->get('doctrine')->getManager();
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();
        if ($metadata === []) {
            return;
        }

        $schemaTool = new SchemaTool($entityManager);
        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);
        $entityManager->clear();
    }

    private function resetStorage(): void
    {
        $filesystem = new Filesystem();
        $projectDir = (string) $this->container->getParameter('kernel.project_dir');
        $filesystem->remove($projectDir . '/var/test-storage');
        $filesystem->mkdir($projectDir . '/var/test-storage');
    }

    private function resetMessengerTransports(): void
    {
        if (!$this->container->has('messenger.transport.async')) {
            return;
        }

        $transport = $this->container->get('messenger.transport.async');
        if ($transport instanceof InMemoryTransport) {
            $transport->reset();
        }
    }

    private function primeTestEnvironment(): void
    {
        $projectDir = dirname(__DIR__, 2);
        $variables = [
            'APP_ENV' => 'test',
            'APP_DEBUG' => '1',
            'APP_SECRET' => 'test-secret',
            'DATABASE_URL' => 'sqlite:///' . $projectDir . '/var/convertoria_test.db',
            'MESSENGER_TRANSPORT_DSN' => 'in-memory://',
            'DEFAULT_URI' => 'http://localhost',
            'STORAGE_ROOT' => $projectDir . '/var/test-storage',
            'CONVERSION_SIMULATED_DELAY_MS' => '0',
        ];

        foreach ($variables as $name => $value) {
            putenv(sprintf('%s=%s', $name, $value));
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}
