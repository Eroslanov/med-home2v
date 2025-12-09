<?php

namespace App\Tests\Service;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Entity\Patient;
use App\Repository\AppointmentRepository;
use App\Service\AppointmentService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\CacheInterface;

class AppointmentServiceTest extends TestCase
{
    private $entityManager;
    private $appointmentRepository;
    private $cache;
    private $auditService;
    private $appointmentService;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->appointmentRepository = $this->createMock(AppointmentRepository::class);
        $this->cache = $this->createMock(CacheInterface::class);
        $this->auditService = $this->createMock(\App\Service\AuditService::class);
        
        $this->appointmentService = new AppointmentService(
            $this->entityManager,
            $this->appointmentRepository,
            $this->cache,
            $this->auditService
        );
    }

    public function testCreateAppointmentSuccess(): void
    {
        $doctor = new Doctor();
        $patient = new Patient();
        
        $appointment = new Appointment();
        $appointment->setDoctor($doctor);
        $appointment->setPatient($patient);
        $appointment->setDatetime(new \DateTime('tomorrow 10:00'));
        
        // Настраиваем моки
        $this->appointmentRepository->method('findConflictingAppointments')
            ->willReturn([]);
        
        $this->auditService->expects($this->once())
            ->method('logAppointmentAction');
        
        $this->entityManager->expects($this->once())
            ->method('persist');
        
        $this->entityManager->expects($this->once())
            ->method('flush');
        
        $result = $this->appointmentService->createAppointment($appointment);
        
        $this->assertInstanceOf(Appointment::class, $result);
    }

    public function testCreateAppointmentWhenDoctorBusy(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Врач не доступен в это время');
        
        $doctor = new Doctor();
        $patient = new Patient();
        
        $appointment = new Appointment();
        $appointment->setDoctor($doctor);
        $appointment->setPatient($patient);
        $appointment->setDatetime(new \DateTime('tomorrow 10:00'));
        
        // Настраиваем мок, чтобы вернуть существующий прием
        $existingAppointment = new Appointment();
        $this->appointmentRepository->method('findConflictingAppointments')
            ->willReturn([$existingAppointment]);
        
        $this->appointmentService->createAppointment($appointment);
    }

    public function testCancelAppointment(): void
    {
        $appointment = new Appointment();
        $appointment->setStatus('scheduled');
        $doctor = new Doctor();
        $appointment->setDoctor($doctor);
        
        $this->auditService->expects($this->once())
            ->method('logAppointmentAction');
        
        $this->entityManager->expects($this->once())
            ->method('flush');
        
        $this->appointmentService->cancelAppointment($appointment, 'Пациент отменил');
        
        $this->assertEquals('cancelled', $appointment->getStatus());
    }

    public function testIsDoctorAvailable(): void
    {
        $doctor = new Doctor();
        $dateTime = new \DateTime('tomorrow 14:00');
        
        // Настраиваем расписание врача
        $schedule = [
            'monday' => ['start' => '09:00', 'end' => '17:00'],
            'tuesday' => ['start' => '09:00', 'end' => '17:00'],
            'wednesday' => ['start' => '09:00', 'end' => '17:00'],
            'thursday' => ['start' => '09:00', 'end' => '17:00'],
            'friday' => ['start' => '09:00', 'end' => '17:00'],
            'saturday' => null,
            'sunday' => null,
        ];
        
        $doctor->setSchedule($schedule);
        
        // Настраиваем мок, чтобы не было конфликтующих приемов
        $this->appointmentRepository->method('findConflictingAppointments')
            ->willReturn([]);
        
        $result = $this->appointmentService->isDoctorAvailable($doctor, $dateTime);
        
        $this->assertTrue($result);
    }

    public function testGetAvailableSlots(): void
    {
        $doctor = new Doctor();
        $date = new \DateTime('2024-01-01');
        
        $schedule = [
            'monday' => ['start' => '09:00', 'end' => '12:00'],
            'tuesday' => null,
            'wednesday' => null,
            'thursday' => null,
            'friday' => null,
            'saturday' => null,
            'sunday' => null,
        ];
        
        $doctor->setSchedule($schedule);
        
        // Настраиваем кэш
        $this->cache->method('get')
            ->willReturnCallback(function($key, $callback) {
                return $callback();
            });
        
        $slots = $this->appointmentService->getAvailableSlots($doctor, $date);
        
        $this->assertIsArray($slots);
        // Должно быть 6 слотов (09:00, 09:30, 10:00, 10:30, 11:00, 11:30)
        $this->assertCount(6, $slots);
    }
}