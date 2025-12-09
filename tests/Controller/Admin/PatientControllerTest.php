<?php

namespace App\Tests\Controller\Admin;

use App\Entity\Patient;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class PatientControllerTest extends WebTestCase
{
    private $client;
    private $entityManager;
    private $user;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = $this->client->getContainer()->get(EntityManagerInterface::class);
        
        // Создаем тестового пользователя (администратора)
        $this->user = new User();
        $this->user->setEmail('admin@test.com');
        $this->user->setPassword('password');
        $this->user->setFirstName('Admin');
        $this->user->setLastName('Test');
        $this->user->setUserType('admin');
        $this->user->setRoles(['ROLE_ADMIN']);
        
        $this->entityManager->persist($this->user);
        $this->entityManager->flush();
    }

    public function testIndexPage(): void
    {
        // Авторизуемся как администратор
        $this->client->loginUser($this->user);
        
        $crawler = $this->client->request('GET', '/admin/patient/');
        
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('h1', 'Пациенты');
    }

    public function testCreatePatient(): void
    {
        $this->client->loginUser($this->user);
        
        $crawler = $this->client->request('GET', '/admin/patient/new');
        $this->assertResponseIsSuccessful();
        
        // Заполняем форму
        $form = $crawler->selectButton('Сохранить')->form([
            'patient[firstName]' => 'Иван',
            'patient[lastName]' => 'Иванов',
            'patient[birthDate]' => '1990-01-01',
            'patient[gender]' => 'male',
            'patient[phone]' => '+79991234567',
            'patient[email]' => 'ivanov@test.com',
            'patient[medicalNumber]' => 'TEST-001',
        ]);
        
        $this->client->submit($form);
        
        // Проверяем редирект на страницу пациента
        $this->assertResponseRedirects('/admin/patient/\d+');
        
        // Следуем за редиректом
        $crawler = $this->client->followRedirect();
        
        $this->assertSelectorTextContains('.alert-success', 'Пациент успешно создан');
        $this->assertSelectorTextContains('h1', 'Иван Иванов');
    }

    public function testEditPatient(): void
    {
        $this->client->loginUser($this->user);
        
        // Создаем пациента для редактирования
        $patient = new Patient();
        $patient->setFirstName('Петр');
        $patient->setLastName('Петров');
        $patient->setBirthDate(new \DateTime('1985-05-05'));
        $patient->setGender('male');
        $patient->setPhone('+79998887766');
        $patient->setMedicalNumber('EDIT-001');
        
        $this->entityManager->persist($patient);
        $this->entityManager->flush();
        
        $crawler = $this->client->request('GET', '/admin/patient/' . $patient->getId() . '/edit');
        $this->assertResponseIsSuccessful();
        
        // Редактируем пациента
        $form = $crawler->selectButton('Сохранить')->form([
            'patient[firstName]' => 'Петр',
            'patient[lastName]' => 'Сидоров',
            'patient[phone]' => '+79998887755',
        ]);
        
        $this->client->submit($form);
        
        $this->assertResponseRedirects('/admin/patient/' . $patient->getId());
        
        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'Пациент успешно обновлён');
    }

    public function testDeletePatient(): void
    {
        $this->client->loginUser($this->user);
        
        // Создаем пациента для удаления
        $patient = new Patient();
        $patient->setFirstName('Удаляемый');
        $patient->setLastName('Пациент');
        $patient->setBirthDate(new \DateTime('1995-05-05'));
        $patient->setGender('female');
        $patient->setPhone('+79997776655');
        $patient->setMedicalNumber('DELETE-001');
        
        $this->entityManager->persist($patient);
        $this->entityManager->flush();
        $patientId = $patient->getId();
        
        // Отправляем запрос на удаление
        $this->client->request('POST', '/admin/patient/' . $patientId, [
            '_token' => $this->client->getContainer()->get('security.csrf.token_manager')->getToken('delete' . $patientId),
        ]);
        
        $this->assertResponseRedirects('/admin/patient/');
        
        // Проверяем, что пациент деактивирован
        $this->entityManager->clear();
        $deletedPatient = $this->entityManager->getRepository(Patient::class)->find($patientId);
        
        $this->assertFalse($deletedPatient->isActive());
    }

    public function testImportPatients(): void
    {
        $this->client->loginUser($this->user);
        
        $crawler = $this->client->request('GET', '/admin/patient/import');
        $this->assertResponseIsSuccessful();
        
        // Создаем тестовый CSV файл
        $csvContent = "first_name,last_name,birth_date,gender,phone,email,medical_number\n";
        $csvContent .= "Иван,Иванов,1990-01-01,male,+79991234567,ivanov@test.com,TEST-IMPORT-001\n";
        $csvContent .= "Мария,Петрова,1985-05-05,female,+79998887766,petrova@test.com,TEST-IMPORT-002\n";
        
        $tempFile = tempnam(sys_get_temp_dir(), 'test_import');
        file_put_contents($tempFile, $csvContent);
        
        $uploadedFile = new UploadedFile(
            $tempFile,
            'patients.csv',
            'text/csv',
            null,
            true
        );
        
        $crawler = $this->client->request('GET', '/admin/patient/import');
        $form = $crawler->selectButton('Импортировать')->form();
        $form['csv_file']->upload($uploadedFile);
        
        $this->client->submit($form);
        
        // Проверяем редирект
        $this->assertResponseRedirects('/admin/patient/');
        
        // Очищаем временный файл
        unlink($tempFile);
    }

    protected function tearDown(): void
    {
        // Очищаем базу данных после тестов
        $connection = $this->entityManager->getConnection();
        $connection->executeStatement('DELETE FROM patients');
        $connection->executeStatement('DELETE FROM users');
        
        parent::tearDown();
    }
}