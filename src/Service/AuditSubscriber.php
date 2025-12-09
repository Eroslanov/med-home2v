<?php

namespace App\EventSubscriber;

use App\Entity\AuditLog;
use App\Service\AuditService;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;
use Symfony\Component\Security\Core\Security;

class AuditSubscriber implements EventSubscriber
{
    public function __construct(
        private Security $security,
        private AuditService $auditService
    ) {}

    public function getSubscribedEvents(): array
    {
        return [
            Events::onFlush,
        ];
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $entityManager = $args->getEntityManager();
        $unitOfWork = $entityManager->getUnitOfWork();

        // Обрабатываем создание сущностей
        foreach ($unitOfWork->getScheduledEntityInsertions() as $entity) {
            $this->logEntityAction($entity, 'create', $unitOfWork);
        }

        // Обрабатываем обновление сущностей
        foreach ($unitOfWork->getScheduledEntityUpdates() as $entity) {
            $this->logEntityAction($entity, 'update', $unitOfWork);
        }

        // Обрабатываем удаление сущностей
        foreach ($unitOfWork->getScheduledEntityDeletions() as $entity) {
            $this->logEntityAction($entity, 'delete', $unitOfWork);
        }
    }

    private function logEntityAction(object $entity, string $action, UnitOfWork $unitOfWork): void
    {
        // Пропускаем сущности, которые не нужно логировать
        if ($entity instanceof AuditLog) {
            return;
        }

        // Определяем класс сущности
        $entityClass = get_class($entity);
        
        // Логируем только определенные сущности
        $trackedEntities = [
            'App\Entity\Patient',
            'App\Entity\Doctor',
            'App\Entity\Appointment',
            'App\Entity\MedicalRecord',
            'App\Entity\Prescription',
            'App\Entity\Invoice',
            'App\Entity\User',
        ];

        if (!in_array($entityClass, $trackedEntities)) {
            return;
        }

        // Получаем изменения
        $changes = [];
        if ($action === 'update') {
            $changes = $this->getEntityChanges($entity, $unitOfWork);
        }

        // Если нет изменений при обновлении - пропускаем
        if ($action === 'update' && empty($changes)) {
            return;
        }

        // Получаем текущего пользователя
        $user = $this->security->getUser();

        // Логируем действие
        $this->auditService->log(
            $action,
            $entityClass,
            $entity->getId(),
            $changes
        );
    }

    private function getEntityChanges(object $entity, UnitOfWork $unitOfWork): array
    {
        $changes = $unitOfWork->getEntityChangeSet($entity);
        $filteredChanges = [];

        foreach ($changes as $field => $change) {
            // Пропускаем технические поля
            if (in_array($field, ['updatedAt', 'createdAt', 'lastLoginAt'])) {
                continue;
            }

            // Фильтруем пароли и другие чувствительные данные
            if (strpos($field, 'password') !== false || strpos($field, 'token') !== false) {
                $filteredChanges[$field] = ['***', '***'];
                continue;
            }

            // Форматируем значения
            $oldValue = $this->formatValue($change[0]);
            $newValue = $this->formatValue($change[1]);

            $filteredChanges[$field] = [
                'old' => $oldValue,
                'new' => $newValue,
            ];
        }

        return $filteredChanges;
    }

    private function formatValue($value): string
    {
        if ($value === null) {
            return '(null)';
        }

        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }

        if (is_object($value)) {
            if (method_exists($value, '__toString')) {
                return (string) $value;
            }
            if (method_exists($value, 'getId')) {
                return get_class($value) . '#' . $value->getId();
            }
            return get_class($value);
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        return (string) $value;
    }
}