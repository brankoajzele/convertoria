<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ConversionJob;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ConversionJob>
 */
final class ConversionJobRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ConversionJob::class);
    }

    public function save(ConversionJob $job, bool $flush = false): void
    {
        $this->getEntityManager()->persist($job);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * @return list<ConversionJob>
     */
    public function findLatest(int $limit = 50): array
    {
        return $this->createQueryBuilder('job')
            ->orderBy('job.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
