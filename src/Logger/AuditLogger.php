<?php

namespace App\Logger;

use App\Entity\AuditLog;
use Doctrine\ORM\EntityManagerInterface;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\LogRecord;

class AuditLogger extends AbstractProcessingHandler
{
    private EntityManagerInterface $entityManager;

    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct();
        $this->entityManager = $entityManager;
    }

    protected function write(LogRecord $record): void
    {
        $context = $record->context;
        
        // Создаем запись аудита
        $auditLog = new AuditLog();
        
        // Заполняем данные из контекста
        if (isset($context['user_id'])) {
            $auditLog->setUserId($context['user_id']);
        }
        
        if (isset($context['user_role'])) {
            $auditLog->setUserRole($context['user_role']);
        }
        
        if (isset($context['action'])) {
            $auditLog->setAction($context['action']);
        }
        
        if (isset($context['entity_class'])) {
            $auditLog->setEntityClass($context['entity_class']);
        }
        
        if (isset($context['entity_id'])) {
            $auditLog->setEntityId($context['entity_id']);
        }
        
        if (isset($context['entity_name'])) {
            $auditLog->setEntityName($context['entity_name']);
        }
        
        if (isset($context['changes'])) {
            $auditLog->setChanges($context['changes']);
        }
        
        if (isset($context['ip_address'])) {
            $auditLog->setIpAddress($context['ip_address']);
        }
        
        if (isset($context['user_agent'])) {
            $auditLog->setUserAgent($context['user_agent']);
        }
        
        if (isset($context['description'])) {
            $auditLog->setDescription($context['description']);
        }
        
        // Сохраняем в базе данных
        $this->entityManager->persist($auditLog);
        $this->entityManager->flush();
    }
}