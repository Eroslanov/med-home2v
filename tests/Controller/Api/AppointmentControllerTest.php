<?php

namespace App\Tests\Controller\Api;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Entity\Patient;
use App\Repository\AppointmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

class AppointmentControllerTest extends WebTestCase
{
    private $client;
    private $entityManager;
    private $appointmentRepository;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = $this->client->getContainer()
            ->get('doctrine')
            ->getManager();
        $this->appointmentRepository = $this->entityManager
            ->getRepository(Appointment::class);
        
        // Очистка базы данных перед каждым тестом
        $this->entityManager->getConnection()->executeQuery('SET FOREIGN_KEY_CHECKS=0');
        $this->entityManager->getConnection()->executeQuery('TRUNCATE TABLE appointment');
        $this->entityManager->getConnection()->executeQuery('TRUNCATE TABLE patient');
        $this->entityManager->getConnection()->executeQuery('TRUNCATE TABLE doctor');
        $this->entityManager->getConnection()->executeQuery('SET FOREIGN_KEY_CHECKS=1');
    }

    public function testCreateAppointment(): void
    {
        // Создаем тестовые данные
        $doctor = new Doctor();
        $doctor->setFirstName('Test');
        $doctor->setLastName('Doctor');
        $doctor->setSpecialization('therapist');
        $doctor->setPhone('+79991234567');
        $doctor->setEmail('doctor@test.com');
        
        $patient = new Patient();
        $patient->setFirstName('Test');
        $patient->setLastName('Patient');
        $patient->setBirthDate(new \DateTime('1990-01-01'));
        $patient->setGender('male');
        $patient->setPhone('+79997654321');
        $patient->setEmail('patient@test.com');
        $patient->setMedicalNumber('TEST123');
        
        $this->entityManager->persist($doctor);
        $this->entityManager->persist($patient);
        $this->entityManager->flush();
        
        // Отправляем запрос на создание приема
        $this->client->request('POST', '/api/appointments', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'patient_id' => $patient->getId(),
            'doctor_id' => $doctor->getId(),
            'datetime' => '2024-12-31 10:00:00',
            'reason' => 'Тестовый прием',
            'status' => 'scheduled'
        ]));
        
        $response = $this->client->getResponse();
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        
        $responseData = json_decode($response->getContent(), true);
        $this->assertTrue($responseData['success']);
        $this->assertArrayHasKey('id', $responseData);
    }

    public function testCreateAppointmentWithConflict(): void
    {
        // Создаем тестовые данные
        $doctor = new Doctor();
        $doctor->setFirstName('Test');
        $doctor->setLastName('Doctor');
        $doctor->setSpecialization('therapist');
        $doctor->setPhone('+79991234567');
        $doctor->setEmail('doctor@test.com');
        
        $patient = new Patient();
        $patient->setFirstName('Test');
        $patient->setLastName('Patient');
        $patient->setBirthDate(new \DateTime('1990-01-01'));
        $patient->setGender('male');
        $patient->setPhone('+79997654321');
        $patient->setEmail('patient@test.com');
        $patient->setMedicalNumber('TEST123');
        
        // Создаем существующий прием
        $existingAppointment = new Appointment();
        $existingAppointment->setDoctor($doctor);
        $existingAppointment->setPatient($patient);
        $existingAppointment->setDatetime(new \DateTime('2024-12-31 10:00:00'));
        $existingAppointment->setStatus('scheduled');
        
        $this->entityManager->persist($doctor);
        $this->entityManager->persist($patient);
        $this->entityManager->persist($existingAppointment);
        $this->entityManager->flush();
        
        // Пытаемся создать прием на то же время
        $this->client->request('POST', '/api/appointments', [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], json_encode([
            'patient_id' => $patient->getId(),
            'doctor_id' => $doctor->getId(),
            'datetime' => '2024-12-31 10:00:00',
            'reason' => 'Конфликтующий прием',
            'status' => 'scheduled'
        ]));
        
        $this->assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
        
        $responseData = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertFalse($responseData['success']);
        $this->assertEquals('Врач не доступен в это время', $responseData['error']);
    }

    public function testGetAvailableSlots(): void
    {
        $doctor = new Doctor();
        $doctor->setFirstName('Test');
        $doctor->setLastName('Doctor');
        $doctor->setSpecialization('therapist');
        $doctor->setPhone('+79991234567');
        $doctor->setEmail('doctor@test.com');
        
        $this->entityManager->persist($doctor);
        $this->entityManager->flush();
        
        $this->client->request('GET', '/api/appointments/doctor/' . $doctor->getId() . '/available-slots?date=2024-12-31');
        
        $this->assertResponseIsSuccessful();
        
        $responseData = json_decode($this->client->getResponse()->getContent(), true);
        $this->assertTrue($responseData['success']);
        $this->assertArrayHasKey('slots', $responseData);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $this->entityManager->close();
        $this->entityManager = null;
    }
}