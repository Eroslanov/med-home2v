<?php

namespace App\EventSubscriber;

use App\Service\AuditService;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Event\LifecycleEventArgs;

class AuditSubscriber implements EventSubscriber
{
    public function __construct(
        private AuditService $auditService
    ) {}

    public function getSubscribedEvents(): array
    {
        return [
            Events::postPersist,
            Events::postUpdate,
            Events::preRemove,
        ];
    }

    public function postPersist(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();
        
        // Не логируем сами AuditLog записи
        if ($entity instanceof \App\Entity\AuditLog) {
            return;
        }
        
        $this->auditService->logCreate($entity);
    }

    public function postUpdate(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();
        
        if ($entity instanceof \App\Entity\AuditLog) {
            return;
        }
        
        $changes = $this->auditService->getEntityChanges($entity);
        
        if (!empty($changes)) {
            $this->auditService->logUpdate($entity, $changes);
        }
    }

    public function preRemove(LifecycleEventArgs $args): void
    {
        $entity = $args->getObject();
        
        if ($entity instanceof \App\Entity\AuditLog) {
            return;
        }
        
        $this->auditService->logDelete($entity);
    }
}