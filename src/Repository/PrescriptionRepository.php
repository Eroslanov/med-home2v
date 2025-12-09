<?php

namespace App\Repository;

use App\Entity\Prescription;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Prescription>
 */
class PrescriptionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Prescription::class);
    }

    public function save(Prescription $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Prescription $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findActivePrescriptions(): array
    {
        $now = new \DateTime();

        return $this->createQueryBuilder('p')
            ->where('p.validFrom <= :now')
            ->andWhere('p.validTo >= :now')
            ->setParameter('now', $now)
            ->orderBy('p.validTo', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByPatient(int $patientId, array $options = []): array
    {
        $qb = $this->createQueryBuilder('p')
            ->where('p.patient = :patientId')
            ->setParameter('patientId', $patientId);

        if (!empty($options['activeOnly'])) {
            $now = new \DateTime();
            $qb->andWhere('p.validFrom <= :now')
               ->andWhere('p.validTo >= :now')
               ->setParameter('now', $now);
        }

        if (!empty($options['expiringSoon'])) {
            $threshold = new \DateTime();
            $threshold->modify('+7 days');
            $qb->andWhere('p.validTo <= :threshold')
               ->setParameter('threshold', $threshold);
        }

        $qb->orderBy('p.createdAt', 'DESC');

        return $qb->getQuery()->getResult();
    }

    public function findByDoctor(int $doctorId, array $options = []): array
    {
        $qb = $this->createQueryBuilder('p')
            ->where('p.doctor = :doctorId')
            ->setParameter('doctorId', $doctorId);

        if (!empty($options['activeOnly'])) {
            $now = new \DateTime();
            $qb->andWhere('p.validFrom <= :now')
               ->andWhere('p.validTo >= :now')
               ->setParameter('now', $now);
        }

        if (!empty($options['startDate'])) {
            $qb->andWhere('p.createdAt >= :startDate')
               ->setParameter('startDate', $options['startDate']);
        }

        if (!empty($options['endDate'])) {
            $qb->andWhere('p.createdAt <= :endDate')
               ->setParameter('endDate', $options['endDate']);
        }

        $qb->orderBy('p.createdAt', 'DESC');

        return $qb->getQuery()->getResult();
    }

    public function findExpiringSoon(int $days = 7): array
    {
        $now = new \DateTime();
        $threshold = clone $now;
        $threshold->modify("+{$days} days");

        return $this->createQueryBuilder('p')
            ->where('p.validTo BETWEEN :now AND :threshold')
            ->setParameter('now', $now)
            ->setParameter('threshold', $threshold)
            ->orderBy('p.validTo', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function getPrescriptionStats(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as total,
                COUNT(DISTINCT patient_id) as unique_patients,
                COUNT(DISTINCT doctor_id) as unique_doctors
            FROM prescriptions
            WHERE created_at BETWEEN :startDate AND :endDate
            GROUP BY DATE(created_at)
            ORDER BY date
        ";

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'startDate' => $startDate->format('Y-m-d 00:00:00'),
            'endDate' => $endDate->format('Y-m-d 23:59:59')
        ]);

        return $result->fetchAllAssociative();
    }

    public function findMostPrescribedMedications(int $limit = 10): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            SELECT 
                medication,
                COUNT(*) as prescription_count,
                COUNT(DISTINCT patient_id) as patient_count
            FROM prescriptions
            WHERE medication IS NOT NULL AND medication != ''
            GROUP BY medication
            ORDER BY prescription_count DESC
            LIMIT :limit
        ";

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery(['limit' => $limit]);

        return $result->fetchAllAssociative();
    }
}