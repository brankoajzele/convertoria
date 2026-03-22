<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\ConversionJob;
use App\Repository\ConversionJobRepository;

final readonly class JobStatusService
{
    public function __construct(
        private ConversionJobRepository $jobs,
    ) {
    }

    public function find(string $id): ?ConversionJob
    {
        return $this->jobs->find($id);
    }

    /**
     * @return list<ConversionJob>
     */
    public function listLatest(int $limit = 50): array
    {
        return $this->jobs->findLatest($limit);
    }
}
