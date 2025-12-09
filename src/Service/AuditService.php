<?php

namespace App\Service;

use App\Entity\AuditLog;
use App\Entity\Patient;
use App\Entity\Doctor;
use App\Entity\Appointment;
use App\Entity\MedicalRecord;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Security;

class AuditService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Security $security,
        private RequestStack $requestStack
    ) {}

    public function log(string $action, string $entityClass, $entityId = null, array $data = []): void
    {
        $log = new AuditLog();
        
        // Информация о пользователе
        $user = $this->security->getUser();
        if ($user instanceof User) {
            $log->setUserId((string) $user->getId());
            $log->setUserRole(implode(', ', $user->getRoles()));
        }
        
        // Информация о действии
        $log->setAction($action);
        $log->setEntityClass($entityClass);
        $log->setEntityId($entityId);
        
        // Данные изменений
        if (!empty($data)) {
            $log->setChanges($data);
        }
        
        // Информация о запросе
        $request = $this->requestStack->getCurrentRequest();
        if ($request) {
            $log->setIpAddress($request->getClientIp());
            $log->setUserAgent($request->headers->get('User-Agent'));
        }
        
        // Сохраняем
        $this->entityManager->persist($log);
        $this->entityManager->flush();
    }

    public function logPatientAction(Patient $patient, string $action, $user = null, $ip = null, array $changes = []): void
    {
        $this->logEntityAction($patient, $action, $user, $ip, $changes);
    }

    public function logDoctorAction(Doctor $doctor, string $action, $user = null, $ip = null, array $changes = []): void
    {
        $this->logEntityAction($doctor, $action, $user, $ip, $changes);
    }

    public function logAppointmentAction(Appointment $appointment, string $action, $user = null, $ip = null, array $changes = []): void
    {
        $this->logEntityAction($appointment, $action, $user, $ip, $changes);
    }

    public function logMedicalRecordAction(MedicalRecord $record, string $action, $user = null, $ip = null, array $changes = []): void
    {
        $this->logEntityAction($record, $action, $user, $ip, $changes);
    }

    private function logEntityAction($entity, string $action, $user = null, $ip = null, array $changes = []): void
    {
        $log = new AuditLog();
        
        // Информация о пользователе
        if ($user instanceof User) {
            $log->setUserId((string) $user->getId());
            $log->setUserRole(implode(', ', $user->getRoles()));
        } else {
            $currentUser = $this->security->getUser();
            if ($currentUser instanceof User) {
                $log->setUserId((string) $currentUser->getId());
                $log->setUserRole(implode(', ', $currentUser->getRoles()));
            }
        }
        
        // Информация о сущности
        $entityClass = get_class($entity);
        $log->setEntityClass($entityClass);
        $log->setEntityId((string) $entity->getId());
        
        // Имя сущности для удобства
        $entityName = method_exists($entity, '__toString') ? $entity->__toString() : null;
        $log->setEntityName($entityName);
        
        // Действие
        $log->setAction($action);
        
        // Изменения
        if (!empty($changes)) {
            $log->setChanges($changes);
        }
        
        // IP адрес
        if ($ip) {
            $log->setIpAddress($ip);
        } else {
            $request = $this->requestStack->getCurrentRequest();
            if ($request) {
                $log->setIpAddress($request->getClientIp());
            }
        }
        
        // User-Agent
        $request = $this->requestStack->getCurrentRequest();
        if ($request) {
            $log->setUserAgent($request->headers->get('User-Agent'));
        }
        
        // Описание
        $description = $this->getActionDescription($action, $entity);
        $log->setDescription($description);
        
        // Сохраняем
        $this->entityManager->persist($log);
        $this->entityManager->flush();
    }

    private function getActionDescription(string $action, $entity): string
    {
        $entityType = $this->getEntityType(get_class($entity));
        
        switch ($action) {
            case 'create':
                return sprintf('Создан %s: %s', $entityType, $this->getEntityIdentifier($entity));
            case 'update':
                return sprintf('Обновлен %s: %s', $entityType, $this->getEntityIdentifier($entity));
            case 'delete':
                return sprintf('Удален %s: %s', $entityType, $this->getEntityIdentifier($entity));
            case 'cancel':
                return sprintf('Отменен %s: %s', $entityType, $this->getEntityIdentifier($entity));
            case 'import':
                return sprintf('Импортирован %s: %s', $entityType, $this->getEntityIdentifier($entity));
            default:
                return sprintf('Действие "%s" над %s: %s', $action, $entityType, $this->getEntityIdentifier($entity));
        }
    }

    private function getEntityType(string $entityClass): string
    {
        $map = [
            Patient::class => 'пациент',
            Doctor::class => 'врач',
            Appointment::class => 'прием',
            MedicalRecord::class => 'медицинская запись',
        ];
        
        return $map[$entityClass] ?? 'сущность';
    }

    private function getEntityIdentifier($entity): string
    {
        if ($entity instanceof Patient) {
            return $entity->getFullName() . ' (' . $entity->getMedicalNumber() . ')';
        }
        
        if ($entity instanceof Doctor) {
            return $entity->getFullName() . ' (' . $entity->getSpecialization() . ')';
        }
        
        if ($entity instanceof Appointment) {
            return sprintf(
                'Прием %s у %s на %s',
                $entity->getPatient()->getFullName(),
                $entity->getDoctor()->getFullName(),
                $entity->getDatetime()->format('Y-m-d H:i')
            );
        }
        
        if ($entity instanceof MedicalRecord) {
            return sprintf(
                'Запись %s для %s',
                $entity->getRecordType(),
                $entity->getPatient()->getFullName()
            );
        }
        
        return method_exists($entity, '__toString') ? $entity->__toString() : 'ID: ' . $entity->getId();
    }

    public function logImportResult(string $entityType, array $results, $user = null, $ip = null): void
    {
        $log = new AuditLog();
        
        // Информация о пользователе
        if ($user instanceof User) {
            $log->setUserId((string) $user->getId());
            $log->setUserRole(implode(', ', $user->getRoles()));
        } else {
            $currentUser = $this->security->getUser();
            if ($currentUser instanceof User) {
                $log->setUserId((string) $currentUser->getId());
                $log->setUserRole(implode(', ', $currentUser->getRoles()));
            }
        }
        
        // Действие
        $log->setAction('import');
        $log->setEntityClass($entityType);
        
        // Описание
        $description = sprintf(
            'Импорт %s: успешно %d, ошибок %d, пропущено %d, всего %d',
            $entityType,
            $results['success'],
            count($results['errors']),
            $results['skipped'],
            $results['total']
        );
        $log->setDescription($description);
        
        // Изменения
        $log->setChanges($results);
        
        // IP адрес
        if ($ip) {
            $log->setIpAddress($ip);
        } else {
            $request = $this->requestStack->getCurrentRequest();
            if ($request) {
                $log->setIpAddress($request->getClientIp());
            }
        }
        
        // Сохраняем
        $this->entityManager->persist($log);
        $this->entityManager->flush();
    }

    public function getLogs(array $criteria = [], int $limit = 50, int $offset = 0): array
    {
        $qb = $this->entityManager->createQueryBuilder()
            ->select('l')
            ->from(AuditLog::class, 'l')
            ->orderBy('l.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        if (!empty($criteria['entityClass'])) {
            $qb->andWhere('l.entityClass = :entityClass')
               ->setParameter('entityClass', $criteria['entityClass']);
        }

        if (!empty($criteria['action'])) {
            $qb->andWhere('l.action = :action')
               ->setParameter('action', $criteria['action']);
        }

        if (!empty($criteria['userId'])) {
            $qb->andWhere('l.userId = :userId')
               ->setParameter('userId', $criteria['userId']);
        }

        if (!empty($criteria['startDate'])) {
            $qb->andWhere('l.createdAt >= :startDate')
               ->setParameter('startDate', $criteria['startDate']);
        }

        if (!empty($criteria['endDate'])) {
            $qb->andWhere('l.createdAt <= :endDate')
               ->setParameter('endDate', $criteria['endDate']);
        }

        if (!empty($criteria['search'])) {
            $qb->andWhere($qb->expr()->orX(
                $qb->expr()->like('l.entityName', ':search'),
                $qb->expr()->like('l.description', ':search'),
                $qb->expr()->like('l.userRole', ':search')
            ))
            ->setParameter('search', '%' . $criteria['search'] . '%');
        }

        return $qb->getQuery()->getResult();
    }

    public function getEntityChangeHistory(string $entityClass, $entityId): array
    {
        return $this->entityManager->createQueryBuilder()
            ->select('l')
            ->from(AuditLog::class, 'l')
            ->where('l.entityClass = :entityClass')
            ->andWhere('l.entityId = :entityId')
            ->orderBy('l.createdAt', 'DESC')
            ->setParameter('entityClass', $this->getShortClassName($entityClass))
            ->setParameter('entityId', (string) $entityId)
            ->getQuery()
            ->getResult();
    }

    private function getShortClassName(string $fullClassName): string
    {
        $parts = explode('\\', $fullClassName);
        return end($parts);
    }
}