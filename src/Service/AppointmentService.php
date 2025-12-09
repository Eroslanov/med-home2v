<?php

namespace App\Service;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Message\SendAppointmentReminder;
use App\Repository\AppointmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Cache\Adapter\RedisAdapter;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

class AppointmentService
{
    private const CACHE_DURATION = 3600; // 1 час

    public function __construct(
        private EntityManagerInterface $entityManager,
        private AppointmentRepository $appointmentRepository,
        private CacheInterface $cache,
        private AuditService $auditService
    ) {}

    public function createAppointment(Appointment $appointment, array $context = []): Appointment
    {
        // Проверка доступности врача
        if (!$this->isDoctorAvailable($appointment->getDoctor(), $appointment->getDatetime())) {
            throw new \RuntimeException('Врач не доступен в это время');
        }

        try {
            // Сохраняем аудит
            $this->auditService->logAppointmentAction(
                $appointment,
                'create',
                $context['user'] ?? null,
                $context['ip'] ?? null
            );

            // Сохраняем в БД
            $this->entityManager->persist($appointment);
            $this->entityManager->flush();

            // Инвалидируем кэш
            $this->invalidateDoctorCache($appointment->getDoctor());

            return $appointment;

        } catch (\Exception $e) {
            throw new \RuntimeException('Ошибка при создании приёма: ' . $e->getMessage());
        }
    }

    public function updateAppointment(Appointment $appointment, array $data, array $context = []): Appointment
    {
        // Сохраняем старые значения для аудита
        $oldValues = [
            'doctor' => $appointment->getDoctor()?->getId(),
            'datetime' => $appointment->getDatetime(),
            'status' => $appointment->getStatus(),
            'reason' => $appointment->getReason(),
        ];

        // Обновляем данные
        if (isset($data['doctor'])) {
            $appointment->setDoctor($data['doctor']);
        }
        if (isset($data['datetime'])) {
            $appointment->setDatetime($data['datetime']);
        }
        if (isset($data['status'])) {
            $appointment->setStatus($data['status']);
        }
        if (isset($data['reason'])) {
            $appointment->setReason($data['reason']);
        }
        if (isset($data['notes'])) {
            $appointment->setNotes($data['notes']);
        }

        // Проверяем доступность, если изменился врач или время
        if (isset($data['doctor']) || isset($data['datetime'])) {
            if (!$this->isDoctorAvailable($appointment->getDoctor(), $appointment->getDatetime())) {
                throw new \RuntimeException('Врач не доступен в это время');
            }
        }

        // Логируем изменения
        $this->auditService->logAppointmentAction(
            $appointment,
            'update',
            $context['user'] ?? null,
            $context['ip'] ?? null,
            $oldValues
        );

        // Сохраняем
        $this->entityManager->flush();

        // Инвалидируем кэш
        $this->invalidateDoctorCache($appointment->getDoctor());

        return $appointment;
    }

    public function cancelAppointment(Appointment $appointment, string $reason, array $context = []): void
    {
        $oldStatus = $appointment->getStatus();
        
        $appointment->setStatus('cancelled');
        $appointment->setNotes(
            ($appointment->getNotes() ?? '') . "\nОтменено: " . $reason . ' (' . date('Y-m-d H:i') . ')'
        );

        // Логируем
        $this->auditService->logAppointmentAction(
            $appointment,
            'cancel',
            $context['user'] ?? null,
            $context['ip'] ?? null,
            ['status' => $oldStatus]
        );

        $this->entityManager->flush();
        $this->invalidateDoctorCache($appointment->getDoctor());
    }

    public function isDoctorAvailable(Doctor $doctor, \DateTimeInterface $dateTime): bool
    {
        // Проверяем рабочее время врача
        $dayOfWeek = strtolower($dateTime->format('l'));
        $workingHours = $doctor->getWorkingHours($dayOfWeek);
        
        if (!$workingHours) {
            return false; // Врач не работает в этот день
        }

        $time = $dateTime->format('H:i');
        $start = $workingHours['start'] ?? '09:00';
        $end = $workingHours['end'] ?? '17:00';

        if ($time < $start || $time > $end) {
            return false; // Вне рабочего времени
        }

        // Проверяем перерывы
        if (isset($workingHours['breaks'])) {
            foreach ($workingHours['breaks'] as $break) {
                $breakStart = $break['start'] ?? '13:00';
                $breakEnd = $break['end'] ?? '14:00';
                
                if ($time >= $breakStart && $time <= $breakEnd) {
                    return false; // Время попадает на перерыв
                }
            }
        }

        // Проверяем другие записи
        $existingAppointments = $this->appointmentRepository->findConflictingAppointments(
            $doctor,
            $dateTime,
            (clone $dateTime)->modify('+30 minutes')
        );

        return count($existingAppointments) === 0;
    }

    public function getDoctorSchedule(Doctor $doctor, \DateTimeInterface $date): array
    {
        $cacheKey = 'doctor_schedule_' . $doctor->getId() . '_' . $date->format('Y-m-d');
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($doctor, $date) {
            $item->expiresAfter(self::CACHE_DURATION);
            
            return $this->appointmentRepository->findByDoctorAndDate($doctor, $date);
        });
    }

    public function getAvailableSlots(Doctor $doctor, \DateTimeInterface $date): array
    {
        $cacheKey = 'available_slots_' . $doctor->getId() . '_' . $date->format('Y-m-d');
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($doctor, $date) {
            $item->expiresAfter(300); // 5 минут
            
            $workingHours = $doctor->getWorkingHours(strtolower($date->format('l')));
            
            if (!$workingHours) {
                return [];
            }

            $startTime = new \DateTime($date->format('Y-m-d') . ' ' . $workingHours['start']);
            $endTime = new \DateTime($date->format('Y-m-d') . ' ' . $workingHours['end']);
            
            $slots = [];
            $currentTime = clone $startTime;
            
            while ($currentTime < $endTime) {
                if ($this->isDoctorAvailable($doctor, $currentTime)) {
                    $slots[] = [
                        'time' => $currentTime->format('H:i'),
                        'datetime' => clone $currentTime,
                        'available' => true
                    ];
                }
                
                $currentTime->modify('+30 minutes');
            }
            
            return $slots;
        });
    }

    private function invalidateDoctorCache(Doctor $doctor): void
    {
        // Удаляем кэшированные данные врача
        $keys = [
            'doctor_schedule_' . $doctor->getId() . '_*',
            'available_slots_' . $doctor->getId() . '_*',
        ];

        // В реальном проекте используем Redis scan или устанавливаем TTL
        // Здесь упрощённая реализация
        foreach ($keys as $key) {
            $this->cache->delete($key);
        }
    }

    public function getUpcomingAppointments(int $limit = 10): array
    {
        $cacheKey = 'upcoming_appointments_' . $limit;
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($limit) {
            $item->expiresAfter(300); // 5 минут
            
            return $this->appointmentRepository->findUpcomingAppointments($limit);
        });
    }

    public function getDailyStats(\DateTimeInterface $date): array
    {
        $cacheKey = 'appointment_stats_' . $date->format('Y-m-d');
        
        return $this->cache->get($cacheKey, function (ItemInterface $item) use ($date) {
            $item->expiresAfter(self::CACHE_DURATION);
            
            return $this->appointmentRepository->getDailyStats($date);
        });
    }

    public function sendReminders(): array
    {
        $appointments = $this->appointmentRepository->findAppointmentsToRemind(24); // За 24 часа
        $sent = [];
        
        foreach ($appointments as $appointment) {
            // Здесь будет отправка уведомлений через Messenger
            $sent[] = [
                'appointment' => $appointment->getId(),
                'patient' => $appointment->getPatient()->getFullName(),
                'datetime' => $appointment->getDatetime()->format('Y-m-d H:i'),
                'email' => $appointment->getPatient()->getEmail()
            ];
        }
        
        return [
            'total' => count($appointments),
            'sent' => $sent
        ];
    }
}