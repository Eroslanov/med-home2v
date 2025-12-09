<?php

namespace App\Repository;

use App\Entity\Doctor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Doctor>
 */
class DoctorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Doctor::class);
    }

    public function save(Doctor $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Doctor $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findBySpecialization(string $specialization): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.specialization = :specialization')
            ->andWhere('d.isActive = :isActive')
            ->setParameter('specialization', $specialization)
            ->setParameter('isActive', true)
            ->orderBy('d.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findAvailableDoctors(): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.isActive = :isActive')
            ->setParameter('isActive', true)
            ->orderBy('d.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findDoctorsWithSchedule(): array
    {
        return $this->createQueryBuilder('d')
            ->where('d.isActive = :isActive')
            ->andWhere('JSON_LENGTH(d.schedule) > 0')
            ->setParameter('isActive', true)
            ->orderBy('d.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function getSpecializations(): array
    {
        $result = $this->createQueryBuilder('d')
            ->select('DISTINCT d.specialization')
            ->where('d.isActive = :isActive')
            ->setParameter('isActive', true)
            ->orderBy('d.specialization', 'ASC')
            ->getQuery()
            ->getScalarResult();

        return array_column($result, 'specialization');
    }

    public function countActiveDoctors(): int
    {
        return $this->createQueryBuilder('d')
            ->select('COUNT(d.id)')
            ->where('d.isActive = :isActive')
            ->setParameter('isActive', true)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findDoctorsWithUpcomingAppointments(): array
    {
        $today = new \DateTime();
        $nextWeek = clone $today;
        $nextWeek->modify('+7 days');

        return $this->createQueryBuilder('d')
            ->innerJoin('d.appointments', 'a')
            ->where('a.datetime BETWEEN :today AND :nextWeek')
            ->andWhere('a.status = :status')
            ->andWhere('d.isActive = :isActive')
            ->setParameter('today', $today)
            ->setParameter('nextWeek', $nextWeek)
            ->setParameter('status', 'scheduled')
            ->setParameter('isActive', true)
            ->groupBy('d.id')
            ->orderBy('d.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }
}