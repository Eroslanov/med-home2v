<?php

namespace App\Repository;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Appointment>
 */
class AppointmentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Appointment::class);
    }

    public function save(Appointment $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Appointment $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByDoctorAndDate(Doctor $doctor, \DateTimeInterface $date): array
    {
        $startDate = clone $date;
        $startDate->setTime(0, 0, 0);
        
        $endDate = clone $date;
        $endDate->setTime(23, 59, 59);

        return $this->createQueryBuilder('a')
            ->where('a.doctor = :doctor')
            ->andWhere('a.datetime BETWEEN :startDate AND :endDate')
            ->andWhere('a.status = :status')
            ->setParameter('doctor', $doctor)
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->setParameter('status', 'scheduled')
            ->orderBy('a.datetime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findByPatient(Patient $patient, array $options = []): array
    {
        $qb = $this->createQueryBuilder('a')
            ->where('a.patient = :patient')
            ->setParameter('patient', $patient);

        if (!empty($options['status'])) {
            $qb->andWhere('a.status = :status')
               ->setParameter('status', $options['status']);
        }

        if (!empty($options['startDate'])) {
            $qb->andWhere('a.datetime >= :startDate')
               ->setParameter('startDate', $options['startDate']);
        }

        if (!empty($options['endDate'])) {
            $qb->andWhere('a.datetime <= :endDate')
               ->setParameter('endDate', $options['endDate']);
        }

        $sortField = $options['sort'] ?? 'a.datetime';
        $sortDirection = $options['direction'] ?? 'DESC';
        $qb->orderBy($sortField, $sortDirection);

        if (!empty($options['limit'])) {
            $qb->setMaxResults($options['limit']);
        }

        return $qb->getQuery()->getResult();
    }

    public function findUpcomingAppointments(int $limit = 50): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.datetime > :now')
            ->andWhere('a.status = :status')
            ->setParameter('now', new \DateTime())
            ->setParameter('status', 'scheduled')
            ->orderBy('a.datetime', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findPastAppointments(int $limit = 50): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.datetime < :now')
            ->andWhere('a.status IN (:statuses)')
            ->setParameter('now', new \DateTime())
            ->setParameter('statuses', ['completed', 'cancelled', 'no_show'])
            ->orderBy('a.datetime', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function getDailyStats(\DateTimeInterface $date): array
    {
        $conn = $this->getEntityManager()->getConnection();
        
        $sql = "
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status = 'scheduled' THEN 1 ELSE 0 END) as scheduled,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                SUM(CASE WHEN status = 'no_show' THEN 1 ELSE 0 END) as no_show
            FROM appointments
            WHERE DATE(datetime) = :date
        ";
        
        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery(['date' => $date->format('Y-m-d')]);
        
        return $result->fetchAssociative();
    }

    public function getMonthlyStats(int $year, int $month): array
    {
        $conn = $this->getEntityManager()->getConnection();
        
        $sql = "
            SELECT 
                DAY(datetime) as day,
                COUNT(*) as total,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled
            FROM appointments
            WHERE YEAR(datetime) = :year AND MONTH(datetime) = :month
            GROUP BY DAY(datetime)
            ORDER BY day
        ";
        
        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'year' => $year,
            'month' => $month
        ]);
        
        return $result->fetchAllAssociative();
    }

    public function findConflictingAppointments(Doctor $doctor, \DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.doctor = :doctor')
            ->andWhere('a.status = :status')
            ->andWhere('a.datetime BETWEEN :start AND :end')
            ->setParameter('doctor', $doctor)
            ->setParameter('status', 'scheduled')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getResult();
    }

    public function findAppointmentsToRemind(int $hoursBefore = 24): array
    {
        $reminderTime = new \DateTime();
        $reminderTime->modify("+{$hoursBefore} hours");
        
        $startTime = clone $reminderTime;
        $startTime->modify('-1 hour');
        
        $endTime = clone $reminderTime;
        $endTime->modify('+1 hour');

        return $this->createQueryBuilder('a')
            ->where('a.datetime BETWEEN :startTime AND :endTime')
            ->andWhere('a.status = :status')
            ->andWhere('a.patient IS NOT NULL')
            ->setParameter('startTime', $startTime)
            ->setParameter('endTime', $endTime)
            ->setParameter('status', 'scheduled')
            ->getQuery()
            ->getResult();
    }
}