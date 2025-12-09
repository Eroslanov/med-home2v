<?php

namespace App\Service;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Entity\Patient;
use App\Repository\AppointmentRepository;
use App\Repository\DoctorRepository;
use App\Repository\PatientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class ReportService
{
    private const CACHE_DURATION = 1800; // 30 минут

    public function __construct(
        private EntityManagerInterface $entityManager,
        private CacheInterface $cache,
        private AppointmentRepository $appointmentRepository,
        private DoctorRepository $doctorRepository,
        private PatientRepository $patientRepository
    ) {}

    public function getDashboardStats(): array
    {
        $cacheKey = 'dashboard_stats';
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) {
            $item->expiresAfter(self::CACHE_DURATION);
            
            $today = new \DateTime();
            
            return [
                'patients' => [
                    'total' => $this->patientRepository->count(['isActive' => true]),
                    'new_this_month' => $this->patientRepository->countNewPatientsThisMonth(),
                    'with_upcoming_appointments' => count($this->patientRepository->findPatientsWithUpcomingAppointments()),
                ],
                'doctors' => [
                    'total' => $this->doctorRepository->countActiveDoctors(),
                    'with_upcoming_appointments' => count($this->doctorRepository->findDoctorsWithUpcomingAppointments()),
                    'specializations' => $this->doctorRepository->getSpecializations(),
                ],
                'appointments' => [
                    'today' => $this->getAppointmentsForDate($today),
                    'upcoming' => $this->appointmentRepository->findUpcomingAppointments(10),
                    'stats_today' => $this->appointmentRepository->getDailyStats($today),
                ],
                'financial' => [
                    'revenue_today' => $this->getRevenueForDate($today),
                    'revenue_month' => $this->getRevenueForMonth($today),
                    'pending_invoices' => $this->countPendingInvoices(),
                ]
            ];
        });
    }

    public function getAppointmentsReport(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        $cacheKey = 'appointments_report_' . $startDate->format('Ymd') . '_' . $endDate->format('Ymd');
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($startDate, $endDate) {
            $item->expiresAfter(self::CACHE_DURATION);
            
            $conn = $this->entityManager->getConnection();
            
            $sql = "
                SELECT 
                    DATE(a.datetime) as date,
                    COUNT(*) as total,
                    SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed,
                    SUM(CASE WHEN a.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                    SUM(CASE WHEN a.status = 'no_show' THEN 1 ELSE 0 END) as no_show,
                    GROUP_CONCAT(DISTINCT d.specialization) as specializations
                FROM appointments a
                LEFT JOIN doctors d ON a.doctor_id = d.id
                WHERE a.datetime BETWEEN :startDate AND :endDate
                GROUP BY DATE(a.datetime)
                ORDER BY date
            ";
            
            $stmt = $conn->prepare($sql);
            $result = $stmt->executeQuery([
                'startDate' => $startDate->format('Y-m-d 00:00:00'),
                'endDate' => $endDate->format('Y-m-d 23:59:59')
            ]);
            
            $data = $result->fetchAllAssociative();
            
            // Дополнительная статистика
            $totalStats = [
                'total' => 0,
                'completed' => 0,
                'cancelled' => 0,
                'no_show' => 0,
                'completion_rate' => 0
            ];
            
            foreach ($data as $row) {
                $totalStats['total'] += $row['total'];
                $totalStats['completed'] += $row['completed'];
                $totalStats['cancelled'] += $row['cancelled'];
                $totalStats['no_show'] += $row['no_show'];
            }
            
            if ($totalStats['total'] > 0) {
                $totalStats['completion_rate'] = round(($totalStats['completed'] / $totalStats['total']) * 100, 2);
            }
            
            return [
                'period' => [
                    'start' => $startDate->format('Y-m-d'),
                    'end' => $endDate->format('Y-m-d')
                ],
                'daily_data' => $data,
                'summary' => $totalStats,
                'doctors_stats' => $this->getDoctorsStatsForPeriod($startDate, $endDate)
            ];
        });
    }

    private function getAppointmentsForDate(\DateTimeInterface $date): array
    {
        $start = clone $date;
        $start->setTime(0, 0, 0);
        
        $end = clone $date;
        $end->setTime(23, 59, 59);
        
        return $this->entityManager->createQueryBuilder()
            ->select('a', 'p', 'd')
            ->from(Appointment::class, 'a')
            ->join('a.patient', 'p')
            ->join('a.doctor', 'd')
            ->where('a.datetime BETWEEN :start AND :end')
            ->andWhere('a.status = :status')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('status', 'scheduled')
            ->orderBy('a.datetime', 'ASC')
            ->getQuery()
            ->getResult();
    }

    private function getRevenueForDate(\DateTimeInterface $date): float
    {
        $start = clone $date;
        $start->setTime(0, 0, 0);
        
        $end = clone $date;
        $end->setTime(23, 59, 59);
        
        $conn = $this->entityManager->getConnection();
        
        $sql = "
            SELECT COALESCE(SUM(total_amount), 0) as revenue
            FROM invoices
            WHERE paid_date BETWEEN :start AND :end
            AND status = 'paid'
        ";
        
        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s')
        ]);
        
        return (float) $result->fetchOne();
    }

    private function getRevenueForMonth(\DateTimeInterface $date): float
    {
        $start = new \DateTime($date->format('Y-m-01 00:00:00'));
        $end = new \DateTime($date->format('Y-m-t 23:59:59'));
        
        $conn = $this->entityManager->getConnection();
        
        $sql = "
            SELECT COALESCE(SUM(total_amount), 0) as revenue
            FROM invoices
            WHERE paid_date BETWEEN :start AND :end
            AND status = 'paid'
        ";
        
        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'start' => $start->format('Y-m-d H:i:s'),
            'end' => $end->format('Y-m-d H:i:s')
        ]);
        
        return (float) $result->fetchOne();
    }

    private function countPendingInvoices(): int
    {
        $conn = $this->entityManager->getConnection();
        
        $sql = "
            SELECT COUNT(*) as count
            FROM invoices
            WHERE status IN ('draft', 'issued')
            AND (due_date IS NULL OR due_date >= CURDATE())
        ";
        
        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery();
        
        return (int) $result->fetchOne();
    }

    private function getDoctorsStatsForPeriod(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        $conn = $this->entityManager->getConnection();
        
        $sql = "
            SELECT 
                d.id,
                d.first_name,
                d.last_name,
                d.specialization,
                COUNT(a.id) as total_appointments,
                SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN a.status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
                ROUND(
                    SUM(CASE WHEN a.status = 'completed' THEN 1 ELSE 0 END) * 100.0 / 
                    NULLIF(COUNT(a.id), 0), 
                    2
                ) as completion_rate
            FROM doctors d
            LEFT JOIN appointments a ON d.id = a.doctor_id 
                AND a.datetime BETWEEN :startDate AND :endDate
            WHERE d.is_active = 1
            GROUP BY d.id
            HAVING total_appointments > 0
            ORDER BY total_appointments DESC
        ";
        
        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'startDate' => $startDate->format('Y-m-d 00:00:00'),
            'endDate' => $endDate->format('Y-m-d 23:59:59')
        ]);
        
        return $result->fetchAllAssociative();
    }

    public function getPatientsReport(array $filters = []): array
    {
        $cacheKey = 'patients_report_' . md5(serialize($filters));
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($filters) {
            $item->expiresAfter(self::CACHE_DURATION);
            
            $qb = $this->entityManager->createQueryBuilder()
                ->select('p', 'COUNT(a.id) as appointment_count')
                ->from(Patient::class, 'p')
                ->leftJoin('p.appointments', 'a')
                ->where('p.isActive = :isActive')
                ->setParameter('isActive', true)
                ->groupBy('p.id');

            // Применяем фильтры
            if (!empty($filters['gender'])) {
                $qb->andWhere('p.gender = :gender')
                   ->setParameter('gender', $filters['gender']);
            }

            if (!empty($filters['age_from'])) {
                $minBirthDate = (new \DateTime())->modify('-' . $filters['age_from'] . ' years');
                $qb->andWhere('p.birthDate <= :minBirthDate')
                   ->setParameter('minBirthDate', $minBirthDate);
            }

            if (!empty($filters['age_to'])) {
                $maxBirthDate = (new \DateTime())->modify('-' . $filters['age_to'] . ' years');
                $qb->andWhere('p.birthDate >= :maxBirthDate')
                   ->setParameter('maxBirthDate', $maxBirthDate);
            }

            if (!empty($filters['created_from'])) {
                $qb->andWhere('p.createdAt >= :createdFrom')
                   ->setParameter('createdFrom', $filters['created_from']);
            }

            if (!empty($filters['created_to'])) {
                $qb->andWhere('p.createdAt <= :createdTo')
                   ->setParameter('createdTo', $filters['created_to']);
            }

            $patients = $qb->getQuery()->getResult();

            // Агрегированные данные
            $stats = [
                'total' => count($patients),
                'by_gender' => [],
                'by_age_group' => [],
                'avg_appointments' => 0
            ];

            $totalAppointments = 0;
            $ageGroups = [
                '0-17' => 0,
                '18-30' => 0,
                '31-45' => 0,
                '46-60' => 0,
                '61+' => 0
            ];

            foreach ($patients as $result) {
                /** @var Patient $patient */
                $patient = $result[0];
                $appointmentCount = $result['appointment_count'];
                
                // Статистика по полу
                $gender = $patient->getGender();
                $stats['by_gender'][$gender] = ($stats['by_gender'][$gender] ?? 0) + 1;
                
                // Статистика по возрастным группам
                $age = $patient->getAge();
                if ($age < 18) {
                    $ageGroups['0-17']++;
                } elseif ($age <= 30) {
                    $ageGroups['18-30']++;
                } elseif ($age <= 45) {
                    $ageGroups['31-45']++;
                } elseif ($age <= 60) {
                    $ageGroups['46-60']++;
                } else {
                    $ageGroups['61+']++;
                }
                
                $totalAppointments += $appointmentCount;
            }

            $stats['by_age_group'] = $ageGroups;
            $stats['avg_appointments'] = $stats['total'] > 0 
                ? round($totalAppointments / $stats['total'], 2) 
                : 0;

            return [
                'patients' => array_map(function($result) {
                    /** @var Patient $patient */
                    $patient = $result[0];
                    return [
                        'id' => $patient->getId(),
                        'full_name' => $patient->getFullName(),
                        'age' => $patient->getAge(),
                        'gender' => $patient->getGender(),
                        'medical_number' => $patient->getMedicalNumber(),
                        'appointment_count' => $result['appointment_count'],
                        'last_visit' => $this->getLastVisitDate($patient)
                    ];
                }, $patients),
                'statistics' => $stats
            ];
        });
    }

    private function getLastVisitDate(Patient $patient): ?string
    {
        $lastAppointment = $this->entityManager->createQueryBuilder()
            ->select('a.datetime')
            ->from(Appointment::class, 'a')
            ->where('a.patient = :patient')
            ->andWhere('a.status = :status')
            ->setParameter('patient', $patient)
            ->setParameter('status', 'completed')
            ->orderBy('a.datetime', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
        
        return $lastAppointment ? $lastAppointment['datetime']->format('Y-m-d') : null;
    }

    public function generateFinancialReport(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        $cacheKey = 'financial_report_' . $startDate->format('Ymd') . '_' . $endDate->format('Ymd');
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($startDate, $endDate) {
            $item->expiresAfter(self::CACHE_DURATION);
            
            $conn = $this->entityManager->getConnection();
            
            // Доходы по дням
            $sql = "
                SELECT 
                    DATE(paid_date) as date,
                    COUNT(*) as invoice_count,
                    SUM(total_amount) as total_revenue,
                    AVG(total_amount) as avg_invoice_amount
                FROM invoices
                WHERE paid_date BETWEEN :startDate AND :endDate
                AND status = 'paid'
                GROUP BY DATE(paid_date)
                ORDER BY date
            ";
            
            $stmt = $conn->prepare($sql);
            $result = $stmt->executeQuery([
                'startDate' => $startDate->format('Y-m-d 00:00:00'),
                'endDate' => $endDate->format('Y-m-d 23:59:59')
            ]);
            
            $dailyRevenue = $result->fetchAllAssociative();
            
            // Общая статистика
            $sql = "
                SELECT 
                    COUNT(*) as total_invoices,
                    SUM(total_amount) as total_revenue,
                    MIN(total_amount) as min_amount,
                    MAX(total_amount) as max_amount,
                    AVG(total_amount) as avg_amount,
                    SUM(CASE WHEN payment_method = 'cash' THEN total_amount ELSE 0 END) as cash_total,
                    SUM(CASE WHEN payment_method = 'card' THEN total_amount ELSE 0 END) as card_total,
                    SUM(CASE WHEN payment_method = 'insurance' THEN total_amount ELSE 0 END) as insurance_total
                FROM invoices
                WHERE paid_date BETWEEN :startDate AND :endDate
                AND status = 'paid'
            ";
            
            $stmt = $conn->prepare($sql);
            $result = $stmt->executeQuery([
                'startDate' => $startDate->format('Y-m-d 00:00:00'),
                'endDate' => $endDate->format('Y-m-d 23:59:59')
            ]);
            
            $summary = $result->fetchAssociative();
            
            // Задолженности
            $sql = "
                SELECT 
                    COUNT(*) as pending_count,
                    SUM(total_amount) as pending_amount
                FROM invoices
                WHERE status IN ('draft', 'issued')
                AND (due_date IS NULL OR due_date < CURDATE())
            ";
            
            $stmt = $conn->prepare($sql);
            $result = $stmt->executeQuery();
            $pending = $result->fetchAssociative();
            
            return [
                'period' => [
                    'start' => $startDate->format('Y-m-d'),
                    'end' => $endDate->format('Y-m-d')
                ],
                'daily_revenue' => $dailyRevenue,
                'summary' => $summary,
                'pending' => $pending
            ];
        });
    }

    public function clearCache(): void
    {
        // Очищаем все кэшированные отчеты
        $keys = [
            'dashboard_stats',
            'patients_report_*',
            'appointments_report_*',
            'financial_report_*'
        ];
        
        // В реальном проекте используем Redis для удаления по паттерну
        // Здесь упрощенная реализация
        $this->cache->delete('dashboard_stats');
    }
}