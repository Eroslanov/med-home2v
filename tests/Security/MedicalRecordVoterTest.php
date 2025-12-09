<?php

namespace App\Tests\Security;

use App\Entity\MedicalRecord;
use App\Entity\Patient;
use App\Entity\Doctor;
use App\Entity\User;
use App\Security\Voter\MedicalRecordVoter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\AnonymousToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

class MedicalRecordVoterTest extends TestCase
{
    private MedicalRecordVoter $voter;
    private MedicalRecord $medicalRecord;
    private Doctor $doctor;
    private Patient $patient;

    protected function setUp(): void
    {
        $this->voter = new MedicalRecordVoter();
        
        // Создаем тестовые сущности
        $this->patient = new Patient();
        $this->patient->setFirstName('Иван');
        $this->patient->setLastName('Иванов');
        
        $this->doctor = new Doctor();
        $this->doctor->setFirstName('Петр');
        $this->doctor->setLastName('Петров');
        $this->doctor->setSpecialization('Терапевт');
        
        $this->medicalRecord = new MedicalRecord();
        $this->medicalRecord->setPatient($this->patient);
        $this->medicalRecord->setDoctor($this->doctor);
        $this->medicalRecord->setRecordType('diagnosis');
    }

    public function testViewAccessForAdmin(): void
    {
        // Создаем пользователя с ролью администратора
        $user = new User();
        $user->setEmail('admin@clinic.ru');
        $user->setRoles(['ROLE_ADMIN']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Проверяем, что администратор может просматривать
        $this->assertSame(
            Voter::ACCESS_GRANTED,
            $this->voter->vote($token, $this->medicalRecord, ['view'])
        );
    }

    public function testViewAccessForDoctorOwner(): void
    {
        // Создаем пользователя-врача, который является владельцем записи
        $user = new User();
        $user->setEmail('doctor@clinic.ru');
        $user->setRoles(['ROLE_DOCTOR']);
        
        // Связываем врача с пользователем (в реальном приложении через связь)
        $this->doctor->setEmail('doctor@clinic.ru');
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Проверяем, что врач может просматривать свои записи
        $this->assertSame(
            Voter::ACCESS_GRANTED,
            $this->voter->vote($token, $this->medicalRecord, ['view'])
        );
    }

    public function testViewAccessForOtherDoctor(): void
    {
        // Создаем другого врача
        $user = new User();
        $user->setEmail('other_doctor@clinic.ru');
        $user->setRoles(['ROLE_DOCTOR']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Проверяем, что другой врач не может просматривать чужие записи
        $this->assertSame(
            Voter::ACCESS_DENIED,
            $this->voter->vote($token, $this->medicalRecord, ['view'])
        );
    }

    public function testViewAccessForNurse(): void
    {
        // Создаем медсестру
        $user = new User();
        $user->setEmail('nurse@clinic.ru');
        $user->setRoles(['ROLE_NURSE']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Проверяем, что медсестра не может просматривать медицинские записи
        $this->assertSame(
            Voter::ACCESS_DENIED,
            $this->voter->vote($token, $this->medicalRecord, ['view'])
        );
    }

    public function testViewAccessForUnauthenticated(): void
    {
        // Создаем анонимный токен
        $token = new AnonymousToken('secret', 'anonymous');
        
        // Проверяем, что неавторизованный пользователь не может просматривать
        $this->assertSame(
            Voter::ACCESS_DENIED,
            $this->voter->vote($token, $this->medicalRecord, ['view'])
        );
    }

    public function testEditAccessForAdmin(): void
    {
        $user = new User();
        $user->setEmail('admin@clinic.ru');
        $user->setRoles(['ROLE_ADMIN']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Администратор может редактировать
        $this->assertSame(
            Voter::ACCESS_GRANTED,
            $this->voter->vote($token, $this->medicalRecord, ['edit'])
        );
    }

    public function testEditAccessForDoctorOwner(): void
    {
        $user = new User();
        $user->setEmail('doctor@clinic.ru');
        $user->setRoles(['ROLE_DOCTOR']);
        
        $this->doctor->setEmail('doctor@clinic.ru');
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Врач может редактировать свои записи
        $this->assertSame(
            Voter::ACCESS_GRANTED,
            $this->voter->vote($token, $this->medicalRecord, ['edit'])
        );
    }

    public function testEditAccessForOtherDoctor(): void
    {
        $user = new User();
        $user->setEmail('other_doctor@clinic.ru');
        $user->setRoles(['ROLE_DOCTOR']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Другой врач не может редактировать чужие записи
        $this->assertSame(
            Voter::ACCESS_DENIED,
            $this->voter->vote($token, $this->medicalRecord, ['edit'])
        );
    }

    public function testUnsupportedAttribute(): void
    {
        $user = new User();
        $user->setEmail('admin@clinic.ru');
        $user->setRoles(['ROLE_ADMIN']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Проверяем неподдерживаемый атрибут
        $this->assertSame(
            Voter::ACCESS_ABSTAIN,
            $this->voter->vote($token, $this->medicalRecord, ['delete'])
        );
    }

    public function testUnsupportedSubject(): void
    {
        $user = new User();
        $user->setEmail('admin@clinic.ru');
        $user->setRoles(['ROLE_ADMIN']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Проверяем неподдерживаемый объект
        $this->assertSame(
            Voter::ACCESS_ABSTAIN,
            $this->voter->vote($token, new \stdClass(), ['view'])
        );
    }

    public function testMultipleAttributes(): void
    {
        $user = new User();
        $user->setEmail('admin@clinic.ru');
        $user->setRoles(['ROLE_ADMIN']);
        
        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        
        // Проверяем несколько атрибутов
        $this->assertSame(
            Voter::ACCESS_GRANTED,
            $this->voter->vote($token, $this->medicalRecord, ['view', 'edit'])
        );
    }
}