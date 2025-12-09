<?php

namespace App\Tests\Service;

use App\Entity\Patient;
use App\Service\PatientImporter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class PatientImporterTest extends TestCase
{
    private $entityManager;
    private $validator;
    private $auditService;
    private $importer;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->validator = $this->createMock(ValidatorInterface::class);
        $this->auditService = $this->createMock(\App\Service\AuditService::class);
        
        $this->importer = new PatientImporter(
            $this->entityManager,
            $this->validator,
            $this->auditService
        );
    }

    public function testImportFromCsvSuccess(): void
    {
        // Создаем временный CSV файл
        $csvContent = "first_name,last_name,birth_date,gender,phone,email,medical_number\n";
        $csvContent .= "Иван,Иванов,1990-01-01,male,+79991234567,ivanov@test.com,TEST-001\n";
        $csvContent .= "Мария,Петрова,1985-05-15,female,+79998887766,petrova@test.com,TEST-002\n";
        
        $tempFile = tempnam(sys_get_temp_dir(), 'test_import');
        file_put_contents($tempFile, $csvContent);
        
        // Настраиваем моки
        $this->validator->method('validate')
            ->willReturn([]); // Нет ошибок валидации
        
        $this->entityManager->expects($this->exactly(2))
            ->method('persist');
        
        $this->entityManager->expects($this->exactly(2))
            ->method('flush');
        
        $this->auditService->expects($this->exactly(2))
            ->method('logPatientAction');
        
        $this->auditService->expects($this->once())
            ->method('logImportResult');
        
        $result = $this->importer->importFromCsv($tempFile);
        
        $this->assertEquals(2, $result['success']);
        $this->assertEquals(0, count($result['errors']));
        $this->assertEquals(0, $result['skipped']);
        $this->assertEquals(2, $result['total']);
        
        // Удаляем временный файл
        unlink($tempFile);
    }

    public function testImportFromCsvWithErrors(): void
    {
        $csvContent = "first_name,last_name,birth_date,gender,phone,email,medical_number\n";
        $csvContent .= "Иван,Иванов,1990-01-01,male,+79991234567,ivanov@test.com,TEST-001\n";
        $csvContent .= ",,invalid-date,,invalid-phone,invalid-email,\n"; // Неверные данные
        
        $tempFile = tempnam(sys_get_temp_dir(), 'test_import');
        file_put_contents($tempFile, $csvContent);
        
        // Первая запись валидна, вторая - нет
        $this->validator->method('validate')
            ->willReturnOnConsecutiveCalls(
                [], // Первая запись валидна
                $this->createMock(\Symfony\Component\Validator\ConstraintViolationList::class) // Вторая с ошибками
            );
        
        $this->entityManager->expects($this->once())
            ->method('persist');
        
        $this->entityManager->expects($this->once())
            ->method('flush');
        
        $result = $this->importer->importFromCsv($tempFile);
        
        $this->assertEquals(1, $result['success']);
        $this->assertEquals(1, count($result['errors']));
        $this->assertEquals(1, $result['skipped']);
        $this->assertEquals(2, $result['total']);
        
        unlink($tempFile);
    }

    public function testImportFromCsvMissingRequiredFields(): void
    {
        $csvContent = "first_name,last_name,birth_date\n"; // Отсутствуют обязательные поля
        $csvContent .= "Иван,Иванов,1990-01-01\n";
        
        $tempFile = tempnam(sys_get_temp_dir(), 'test_import');
        file_put_contents($tempFile, $csvContent);
        
        $result = $this->importer->importFromCsv($tempFile);
        
        $this->assertEquals(0, $result['success']);
        $this->assertGreaterThan(0, count($result['errors']));
        
        unlink($tempFile);
    }

    public function testCreatePatientFromRecord(): void
    {
        $record = [
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'birth_date' => '1990-01-01',
            'gender' => 'male',
            'phone' => '+79991234567',
            'email' => 'ivanov@test.com',
            'medical_number' => 'TEST-001',
            'address' => 'г. Москва',
            'allergies' => 'Пыльца',
            'chronic_diseases' => 'Астма',
            'notes' => 'Тестовый пациент'
        ];
        
        $patient = $this->callPrivateMethod($this->importer, 'createPatientFromRecord', [$record]);
        
        $this->assertInstanceOf(Patient::class, $patient);
        $this->assertEquals('Иван', $patient->getFirstName());
        $this->assertEquals('Иванов', $patient->getLastName());
        $this->assertEquals('1990-01-01', $patient->getBirthDate()->format('Y-m-d'));
        $this->assertEquals('male', $patient->getGender());
        $this->assertEquals('+79991234567', $patient->getPhone());
        $this->assertEquals('ivanov@test.com', $patient->getEmail());
        $this->assertEquals('TEST-001', $patient->getMedicalNumber());
        $this->assertEquals('г. Москва', $patient->getAddress());
        $this->assertEquals('Пыльца', $patient->getAllergies());
        $this->assertEquals('Астма', $patient->getChronicDiseases());
        $this->assertEquals('Тестовый пациент', $patient->getNotes());
    }

    public function testNormalizePhone(): void
    {
        $testCases = [
            '89991234567' => '+79991234567',
            '79991234567' => '+79991234567',
            '+79991234567' => '+79991234567',
            '8 (999) 123-45-67' => '+79991234567',
            '+7 (999) 123-45-67' => '+79991234567',
        ];
        
        foreach ($testCases as $input => $expected) {
            $result = $this->callPrivateMethod($this->importer, 'normalizePhone', [$input]);
            $this->assertEquals($expected, $result);
        }
    }

    public function testParseDate(): void
    {
        $testCases = [
            '1990-01-01' => '1990-01-01',
            '01.01.1990' => '1990-01-01',
            '01/01/1990' => '1990-01-01',
            '1990.01.01' => '1990-01-01',
        ];
        
        foreach ($testCases as $input => $expected) {
            $result = $this->callPrivateMethod($this->importer, 'parseDate', [$input]);
            $this->assertEquals($expected, $result->format('Y-m-d'));
        }
    }

    public function testParseDateInvalid(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->callPrivateMethod($this->importer, 'parseDate', ['invalid-date']);
    }

    private function callPrivateMethod($object, string $method, array $args = [])
    {
        $reflection = new \ReflectionClass(get_class($object));
        $method = $reflection->getMethod($method);
        $method->setAccessible(true);
        
        return $method->invokeArgs($object, $args);
    }
}