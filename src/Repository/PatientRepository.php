<?php

namespace App\Repository;

use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Patient>
 */
class PatientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Patient::class);
    }

    public function save(Patient $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Patient $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByFilters(array $filters): array
    {
        $qb = $this->createQueryBuilder('p');

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $qb->andWhere($qb->expr()->orX(
                $qb->expr()->like('p.firstName', ':search'),
                $qb->expr()->like('p.lastName', ':search'),
                $qb->expr()->like('p.medicalNumber', ':search'),
                $qb->expr()->like('p.phone', ':search'),
                $qb->expr()->like('p.email', ':search')
            ))
            ->setParameter('search', '%' . $search . '%');
        }

        if (!empty($filters['gender'])) {
            $qb->andWhere('p.gender = :gender')
               ->setParameter('gender', $filters['gender']);
        }

        if (!empty($filters['isActive'])) {
            $qb->andWhere('p.isActive = :isActive')
               ->setParameter('isActive', $filters['isActive']);
        }

        if (!empty($filters['createdFrom'])) {
            $qb->andWhere('p.createdAt >= :createdFrom')
               ->setParameter('createdFrom', $filters['createdFrom']);
        }

        if (!empty($filters['createdTo'])) {
            $qb->andWhere('p.createdAt <= :createdTo')
               ->setParameter('createdTo', $filters['createdTo']);
        }

        // Сортировка
        $sortField = $filters['sort'] ?? 'p.lastName';
        $sortDirection = $filters['direction'] ?? 'ASC';
        $qb->orderBy($sortField, $sortDirection);

        return $qb->getQuery()->getResult();
    }

    public function findActivePatients(): array
    {
        return $this->createQueryBuilder('p')
            ->where('p.isActive = :isActive')
            ->setParameter('isActive', true)
            ->orderBy('p.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countNewPatientsThisMonth(): int
    {
        $startOfMonth = new \DateTime('first day of this month 00:00:00');
        $endOfMonth = new \DateTime('last day of this month 23:59:59');

        return $this->createQueryBuilder('p')
            ->select('COUNT(p.id)')
            ->where('p.createdAt BETWEEN :start AND :end')
            ->setParameter('start', $startOfMonth)
            ->setParameter('end', $endOfMonth)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findPatientsWithUpcomingAppointments(): array
    {
        $today = new \DateTime();
        $nextWeek = clone $today;
        $nextWeek->modify('+7 days');

        return $this->createQueryBuilder('p')
            ->innerJoin('p.appointments', 'a')
            ->where('a.datetime BETWEEN :today AND :nextWeek')
            ->andWhere('a.status = :status')
            ->setParameter('today', $today)
            ->setParameter('nextWeek', $nextWeek)
            ->setParameter('status', 'scheduled')
            ->orderBy('a.datetime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findPatientsByDoctor(int $doctorId): array
    {
        return $this->createQueryBuilder('p')
            ->innerJoin('p.appointments', 'a')
            ->innerJoin('a.doctor', 'd')
            ->where('d.id = :doctorId')
            ->setParameter('doctorId', $doctorId)
            ->groupBy('p.id')
            ->getQuery()
            ->getResult();
    }
}