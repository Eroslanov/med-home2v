<?php

namespace App\Service;

use App\Entity\Patient;
use Doctrine\ORM\EntityManagerInterface;
use League\Csv\Reader;
use League\Csv\Statement;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class PatientImporter
{
    private array $requiredFields = [
        'first_name',
        'last_name',
        'birth_date',
        'gender',
        'phone'
    ];

    public function __construct(
        private EntityManagerInterface $entityManager,
        private ValidatorInterface $validator,
        private AuditService $auditService
    ) {}

    public function importFromCsv(string $filePath, array $context = []): array
    {
        $results = [
            'success' => 0,
            'errors' => [],
            'skipped' => 0,
            'total' => 0
        ];

        try {
            // Создаем CSV reader
            $csv = Reader::createFromPath($filePath, 'r');
            $csv->setDelimiter(';');
            $csv->setHeaderOffset(0);

            // Проверяем заголовки
            $headers = $csv->getHeader();
            $missingFields = array_diff($this->requiredFields, $headers);
            
            if (!empty($missingFields)) {
                throw new \RuntimeException('Отсутствуют обязательные поля: ' . implode(', ', $missingFields));
            }

            // Получаем записи
            $records = Statement::create()->process($csv);
            $results['total'] = count($records);

            // Импортируем каждую запись
            foreach ($records as $index => $record) {
                $rowNumber = $index + 2; // +2 потому что header = 1, и нумерация с 0
                
                try {
                    // Создаем пациента
                    $patient = $this->createPatientFromRecord($record);
                    
                    // Валидируем
                    $violations = $this->validator->validate($patient);
                    
                    if (count($violations) > 0) {
                        $errorMessages = [];
                        foreach ($violations as $violation) {
                            $errorMessages[] = $violation->getPropertyPath() . ': ' . $violation->getMessage();
                        }
                        
                        $results['errors'][] = [
                            'row' => $rowNumber,
                            'errors' => $errorMessages,
                            'data' => $record
                        ];
                        $results['skipped']++;
                        continue;
                    }

                    // Проверяем дубликаты
                    if ($this->isDuplicate($patient)) {
                        $results['errors'][] = [
                            'row' => $rowNumber,
                            'errors' => ['Дубликат пациента (медицинский номер или телефон)'],
                            'data' => $record
                        ];
                        $results['skipped']++;
                        continue;
                    }

                    // Сохраняем
                    $this->entityManager->persist($patient);
                    
                    // Логируем
                    $this->auditService->logPatientAction(
                        $patient,
                        'import',
                        $context['user'] ?? null,
                        $context['ip'] ?? null,
                        ['source' => 'csv', 'row' => $rowNumber]
                    );

                    $results['success']++;

                    // Периодически флашим
                    if ($results['success'] % 50 === 0) {
                        $this->entityManager->flush();
                    }

                } catch (\Exception $e) {
                    $results['errors'][] = [
                        'row' => $rowNumber,
                        'errors' => [$e->getMessage()],
                        'data' => $record
                    ];
                    $results['skipped']++;
                }
            }

            // Финальный flush
            $this->entityManager->flush();

            // Логируем результат импорта
            $this->auditService->logImportResult(
                'patient',
                $results,
                $context['user'] ?? null,
                $context['ip'] ?? null
            );

        } catch (\Exception $e) {
            $results['errors'][] = [
                'row' => 0,
                'errors' => ['Ошибка файла: ' . $e->getMessage()],
                'data' => null
            ];
        }

        return $results;
    }

    private function createPatientFromRecord(array $record): Patient
    {
        $patient = new Patient();
        
        // Обязательные поля
        $patient->setFirstName(trim($record['first_name']));
        $patient->setLastName(trim($record['last_name']));
        
        // Дата рождения
        $birthDate = $this->parseDate($record['birth_date']);
        $patient->setBirthDate($birthDate);
        
        // Пол
        $gender = strtolower(trim($record['gender']));
        $gender = in_array($gender, ['male', 'female']) ? $gender : 'other';
        $patient->setGender($gender);
        
        // Телефон
        $phone = $this->normalizePhone($record['phone']);
        $patient->setPhone($phone);
        
        // Опциональные поля
        if (!empty($record['email'])) {
            $patient->setEmail(trim($record['email']));
        }
        
        if (!empty($record['medical_number'])) {
            $patient->setMedicalNumber(trim($record['medical_number']));
        } else {
            // Генерируем уникальный номер
            $patient->setMedicalNumber($this->generateMedicalNumber());
        }
        
        if (!empty($record['address'])) {
            $patient->setAddress(trim($record['address']));
        }
        
        if (!empty($record['allergies'])) {
            $patient->setAllergies(trim($record['allergies']));
        }
        
        if (!empty($record['chronic_diseases'])) {
            $patient->setChronicDiseases(trim($record['chronic_diseases']));
        }
        
        if (!empty($record['notes'])) {
            $patient->setNotes(trim($record['notes']));
        }

        return $patient;
    }

    private function parseDate(string $dateString): \DateTimeInterface
    {
        // Пробуем разные форматы
        $formats = [
            'Y-m-d',
            'd.m.Y',
            'd/m/Y',
            'm/d/Y',
            'Y.m.d',
        ];
        
        foreach ($formats as $format) {
            $date = \DateTime::createFromFormat($format, $dateString);
            if ($date !== false) {
                return $date;
            }
        }
        
        throw new \RuntimeException('Неверный формат даты: ' . $dateString);
    }

    private function normalizePhone(string $phone): string
    {
        // Удаляем все нецифровые символы, кроме +
        $phone = preg_replace('/[^\d+]/', '', $phone);
        
        // Если номер начинается с 8, заменяем на +7
        if (str_starts_with($phone, '8')) {
            $phone = '+7' . substr($phone, 1);
        }
        
        // Если номер начинается с 7, добавляем +
        if (str_starts_with($phone, '7') && !str_starts_with($phone, '+7')) {
            $phone = '+' . $phone;
        }
        
        // Если номер слишком короткий
        if (strlen($phone) < 10) {
            throw new \RuntimeException('Номер телефона слишком короткий: ' . $phone);
        }
        
        return $phone;
    }

    private function generateMedicalNumber(): string
    {
        $prefix = 'PAT';
        $year = date('y');
        $month = date('m');
        $random = strtoupper(substr(md5(uniqid()), 0, 6));
        
        return sprintf('%s-%s%s-%s', $prefix, $year, $month, $random);
    }

    private function isDuplicate(Patient $patient): bool
    {
        // Проверяем по медицинскому номеру
        if ($patient->getMedicalNumber()) {
            $existing = $this->entityManager->getRepository(Patient::class)
                ->findOneBy(['medicalNumber' => $patient->getMedicalNumber()]);
            
            if ($existing) {
                return true;
            }
        }
        
        // Проверяем по телефону
        if ($patient->getPhone()) {
            $existing = $this->entityManager->getRepository(Patient::class)
                ->findOneBy(['phone' => $patient->getPhone()]);
            
            if ($existing) {
                return true;
            }
        }
        
        // Проверяем по email
        if ($patient->getEmail()) {
            $existing = $this->entityManager->getRepository(Patient::class)
                ->findOneBy(['email' => $patient->getEmail()]);
            
            if ($existing) {
                return true;
            }
        }
        
        return false;
    }

    public function getImportTemplate(): array
    {
        return [
            'headers' => array_merge($this->requiredFields, [
                'email',
                'medical_number',
                'address',
                'allergies',
                'chronic_diseases',
                'notes'
            ]),
            'example' => [
                'first_name' => 'Иван',
                'last_name' => 'Иванов',
                'birth_date' => '1990-01-15',
                'gender' => 'male',
                'phone' => '+79991234567',
                'email' => 'ivanov@example.com',
                'medical_number' => 'PAT-2401-ABC123',
                'address' => 'г. Москва, ул. Ленина, д. 1',
                'allergies' => 'Пенициллин, арахис',
                'chronic_diseases' => 'Гипертония',
                'notes' => 'Примечания'
            ]
        ];
    }
}