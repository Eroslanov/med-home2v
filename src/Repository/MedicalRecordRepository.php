<?php

namespace App\Repository;

use App\Entity\MedicalRecord;
use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<MedicalRecord>
 */
class MedicalRecordRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MedicalRecord::class);
    }

    public function save(MedicalRecord $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(MedicalRecord $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByPatient(Patient $patient, array $options = []): array
    {
        $qb = $this->createQueryBuilder('mr')
            ->where('mr.patient = :patient')
            ->setParameter('patient', $patient);

        if (!empty($options['recordType'])) {
            $qb->andWhere('mr.recordType = :recordType')
               ->setParameter('recordType', $options['recordType']);
        }

        if (!empty($options['startDate'])) {
            $qb->andWhere('mr.createdAt >= :startDate')
               ->setParameter('startDate', $options['startDate']);
        }

        if (!empty($options['endDate'])) {
            $qb->andWhere('mr.createdAt <= :endDate')
               ->setParameter('endDate', $options['endDate']);
        }

        $sortField = $options['sort'] ?? 'mr.createdAt';
        $sortDirection = $options['direction'] ?? 'DESC';
        $qb->orderBy($sortField, $sortDirection);

        if (!empty($options['limit'])) {
            $qb->setMaxResults($options['limit']);
        }

        return $qb->getQuery()->getResult();
    }

    public function findRecentRecords(int $limit = 10): array
    {
        return $this->createQueryBuilder('mr')
            ->orderBy('mr.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countByType(string $recordType, \DateTimeInterface $startDate = null, \DateTimeInterface $endDate = null): int
    {
        $qb = $this->createQueryBuilder('mr')
            ->select('COUNT(mr.id)')
            ->where('mr.recordType = :recordType')
            ->setParameter('recordType', $recordType);

        if ($startDate) {
            $qb->andWhere('mr.createdAt >= :startDate')
               ->setParameter('startDate', $startDate);
        }

        if ($endDate) {
            $qb->andWhere('mr.createdAt <= :endDate')
               ->setParameter('endDate', $endDate);
        }

        return $qb->getQuery()->getSingleScalarResult();
    }

    public function findRecordsByDoctor(int $doctorId, array $options = []): array
    {
        $qb = $this->createQueryBuilder('mr')
            ->where('mr.doctor = :doctorId')
            ->setParameter('doctorId', $doctorId);

        if (!empty($options['recordType'])) {
            $qb->andWhere('mr.recordType = :recordType')
               ->setParameter('recordType', $options['recordType']);
        }

        if (!empty($options['startDate'])) {
            $qb->andWhere('mr.createdAt >= :startDate')
               ->setParameter('startDate', $options['startDate']);
        }

        if (!empty($options['endDate'])) {
            $qb->andWhere('mr.createdAt <= :endDate')
               ->setParameter('endDate', $options['endDate']);
        }

        $sortField = $options['sort'] ?? 'mr.createdAt';
        $sortDirection = $options['direction'] ?? 'DESC';
        $qb->orderBy($sortField, $sortDirection);

        return $qb->getQuery()->getResult();
    }

    public function searchRecords(string $query, int $limit = 20): array
    {
        return $this->createQueryBuilder('mr')
            ->where('mr.title LIKE :query')
            ->orWhere('mr.description LIKE :query')
            ->orWhere('mr.treatment LIKE :query')
            ->setParameter('query', '%' . $query . '%')
            ->orderBy('mr.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}