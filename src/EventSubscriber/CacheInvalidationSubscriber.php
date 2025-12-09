<?php

namespace App\EventSubscriber;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Service\CacheService;
use Doctrine\Common\EventSubscriber;
use Doctrine\ORM\Events;
use Doctrine\Persistence\Event\LifecycleEventArgs;

class CacheInvalidationSubscriber implements EventSubscriber
{
    public function __construct(
        private CacheService $cacheService
    ) {}

    public function getSubscribedEvents(): array
    {
        return [
            Events::postPersist,
            Events::postUpdate,
            Events::postRemove,
        ];
    }

    public function postPersist(LifecycleEventArgs $args): void
    {
        $this->invalidateCache($args->getObject());
    }

    public function postUpdate(LifecycleEventArgs $args): void
    {
        $this->invalidateCache($args->getObject());
    }

    public function postRemove(LifecycleEventArgs $args): void
    {
        $this->invalidateCache($args->getObject());
    }

    private function invalidateCache(object $entity): void
    {
        if ($entity instanceof Appointment) {
            $doctor = $entity->getDoctor();
            if ($doctor) {
                $this->cacheService->invalidateDoctorCache($doctor);
            }
        } elseif ($entity instanceof Doctor) {
            $this->cacheService->invalidateDoctorCache($entity);
        }
        
        // Инвалидируем общий кэш
        $this->cacheService->invalidate(['doctors_list', 'appointments_list', 'recent_appointments']);
    }
}