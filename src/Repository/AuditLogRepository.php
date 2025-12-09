<?php

namespace App\Repository;

use App\Entity\AuditLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AuditLog>
 */
class AuditLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuditLog::class);
    }

    public function save(AuditLog $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(AuditLog $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findRecentLogs(int $limit = 100): array
    {
        return $this->createQueryBuilder('a')
            ->orderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findByEntity(string $entityClass, $entityId): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.entityClass = :entityClass')
            ->andWhere('a.entityId = :entityId')
            ->setParameter('entityClass', $entityClass)
            ->setParameter('entityId', (string) $entityId)
            ->orderBy('a.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function findByUser($userId, int $limit = 50): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.userId = :userId')
            ->setParameter('userId', (string) $userId)
            ->orderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findByAction(string $action, int $limit = 50): array
    {
        return $this->createQueryBuilder('a')
            ->where('a.action = :action')
            ->setParameter('action', $action)
            ->orderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function getActivityStats(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            SELECT 
                DATE(created_at) as date,
                COUNT(*) as total_actions,
                COUNT(DISTINCT user_id) as unique_users,
                COUNT(CASE WHEN action = 'create' THEN 1 END) as creates,
                COUNT(CASE WHEN action = 'update' THEN 1 END) as updates,
                COUNT(CASE WHEN action = 'delete' THEN 1 END) as deletes
            FROM audit_logs
            WHERE created_at BETWEEN :startDate AND :endDate
            GROUP BY DATE(created_at)
            ORDER BY date
        ";

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'startDate' => $startDate->format('Y-m-d 00:00:00'),
            'endDate' => $endDate->format('Y-m-d 23:59:59')
        ]);

        return $result->fetchAllAssociative();
    }

    public function getEntityActivity(string $entityClass, \DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        return $this->createQueryBuilder('a')
            ->select([
                'DATE(a.createdAt) as date',
                'COUNT(a.id) as action_count',
                'COUNT(DISTINCT a.userId) as unique_users'
            ])
            ->where('a.entityClass = :entityClass')
            ->andWhere('a.createdAt BETWEEN :startDate AND :endDate')
            ->setParameter('entityClass', $entityClass)
            ->setParameter('startDate', $startDate)
            ->setParameter('endDate', $endDate)
            ->groupBy('date')
            ->orderBy('date', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function getTopActiveUsers(int $limit = 10): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            SELECT 
                user_id,
                user_role,
                COUNT(*) as action_count,
                COUNT(DISTINCT entity_class) as unique_entities
            FROM audit_logs
            WHERE user_id IS NOT NULL
            GROUP BY user_id, user_role
            ORDER BY action_count DESC
            LIMIT :limit
        ";

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery(['limit' => $limit]);

        return $result->fetchAllAssociative();
    }

    public function searchLogs(array $criteria, int $limit = 50, int $offset = 0): array
    {
        $qb = $this->createQueryBuilder('a');

        if (!empty($criteria['entityClass'])) {
            $qb->andWhere('a.entityClass = :entityClass')
               ->setParameter('entityClass', $criteria['entityClass']);
        }

        if (!empty($criteria['action'])) {
            $qb->andWhere('a.action = :action')
               ->setParameter('action', $criteria['action']);
        }

        if (!empty($criteria['userId'])) {
            $qb->andWhere('a.userId = :userId')
               ->setParameter('userId', $criteria['userId']);
        }

        if (!empty($criteria['startDate'])) {
            $qb->andWhere('a.createdAt >= :startDate')
               ->setParameter('startDate', $criteria['startDate']);
        }

        if (!empty($criteria['endDate'])) {
            $qb->andWhere('a.createdAt <= :endDate')
               ->setParameter('endDate', $criteria['endDate']);
        }

        if (!empty($criteria['search'])) {
            $qb->andWhere($qb->expr()->orX(
                $qb->expr()->like('a.entityName', ':search'),
                $qb->expr()->like('a.description', ':search'),
                $qb->expr()->like('a.userRole', ':search')
            ))
            ->setParameter('search', '%' . $criteria['search'] . '%');
        }

        return $qb->orderBy('a.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->getQuery()
            ->getResult();
    }

    public function cleanupOldLogs(int $days = 90): int
    {
        $threshold = new \DateTime();
        $threshold->modify("-{$days} days");

        $qb = $this->createQueryBuilder('a')
            ->delete()
            ->where('a.createdAt < :threshold')
            ->setParameter('threshold', $threshold);

        return $qb->getQuery()->execute();
    }
}