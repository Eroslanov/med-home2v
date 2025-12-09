<?php

namespace App\Repository;

use App\Entity\Invoice;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Invoice>
 */
class InvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invoice::class);
    }

    public function save(Invoice $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function remove(Invoice $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);

        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    public function findByFilters(array $filters): array
    {
        $qb = $this->createQueryBuilder('i');

        if (!empty($filters['status'])) {
            if (is_array($filters['status'])) {
                $qb->andWhere('i.status IN (:status)')
                   ->setParameter('status', $filters['status']);
            } else {
                $qb->andWhere('i.status = :status')
                   ->setParameter('status', $filters['status']);
            }
        }

        if (!empty($filters['patientId'])) {
            $qb->andWhere('i.patient = :patientId')
               ->setParameter('patientId', $filters['patientId']);
        }

        if (!empty($filters['search'])) {
            $search = $filters['search'];
            $qb->andWhere($qb->expr()->orX(
                $qb->expr()->like('i.invoiceNumber', ':search'),
                $qb->expr()->like('i.description', ':search')
            ))
            ->setParameter('search', '%' . $search . '%');
        }

        if (!empty($filters['minAmount'])) {
            $qb->andWhere('i.totalAmount >= :minAmount')
               ->setParameter('minAmount', $filters['minAmount']);
        }

        if (!empty($filters['maxAmount'])) {
            $qb->andWhere('i.totalAmount <= :maxAmount')
               ->setParameter('maxAmount', $filters['maxAmount']);
        }

        if (!empty($filters['issueDateFrom'])) {
            $qb->andWhere('i.issueDate >= :issueDateFrom')
               ->setParameter('issueDateFrom', $filters['issueDateFrom']);
        }

        if (!empty($filters['issueDateTo'])) {
            $qb->andWhere('i.issueDate <= :issueDateTo')
               ->setParameter('issueDateTo', $filters['issueDateTo']);
        }

        if (!empty($filters['dueDateFrom'])) {
            $qb->andWhere('i.dueDate >= :dueDateFrom')
               ->setParameter('dueDateFrom', $filters['dueDateFrom']);
        }

        if (!empty($filters['dueDateTo'])) {
            $qb->andWhere('i.dueDate <= :dueDateTo')
               ->setParameter('dueDateTo', $filters['dueDateTo']);
        }

        if (!empty($filters['overdueOnly'])) {
            $now = new \DateTime();
            $qb->andWhere('i.dueDate < :now')
               ->andWhere('i.status IN (:overdueStatuses)')
               ->setParameter('now', $now)
               ->setParameter('overdueStatuses', ['draft', 'issued']);
        }

        // Сортировка
        $sortField = $filters['sort'] ?? 'i.issueDate';
        $sortDirection = $filters['direction'] ?? 'DESC';
        $qb->orderBy($sortField, $sortDirection);

        return $qb->getQuery()->getResult();
    }

    public function findOverdueInvoices(): array
    {
        $now = new \DateTime();

        return $this->createQueryBuilder('i')
            ->where('i.dueDate < :now')
            ->andWhere('i.status IN (:statuses)')
            ->setParameter('now', $now)
            ->setParameter('statuses', ['draft', 'issued'])
            ->orderBy('i.dueDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findPendingInvoices(): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.status IN (:statuses)')
            ->setParameter('statuses', ['draft', 'issued'])
            ->orderBy('i.dueDate', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function getRevenueStats(\DateTimeInterface $startDate, \DateTimeInterface $endDate): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            SELECT 
                DATE(paid_date) as date,
                COUNT(*) as invoice_count,
                SUM(total_amount) as total_revenue,
                AVG(total_amount) as avg_invoice_amount
            FROM invoices
            WHERE paid_date BETWEEN :startDate AND :endDate
            AND status = 'paid'
            GROUP BY DATE(paid_date)
            ORDER BY date
        ";

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'startDate' => $startDate->format('Y-m-d 00:00:00'),
            'endDate' => $endDate->format('Y-m-d 23:59:59')
        ]);

        return $result->fetchAllAssociative();
    }

    public function getSummaryStats(): array
    {
        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            SELECT 
                COUNT(*) as total_invoices,
                SUM(CASE WHEN status = 'paid' THEN total_amount ELSE 0 END) as total_revenue,
                SUM(CASE WHEN status IN ('draft', 'issued') THEN total_amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN status = 'overdue' THEN total_amount ELSE 0 END) as overdue_amount,
                COUNT(CASE WHEN status = 'paid' THEN 1 END) as paid_count,
                COUNT(CASE WHEN status IN ('draft', 'issued') THEN 1 END) as pending_count,
                COUNT(CASE WHEN status = 'overdue' THEN 1 END) as overdue_count
            FROM invoices
        ";

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery();

        return $result->fetchAssociative();
    }

    public function findByPatient(int $patientId): array
    {
        return $this->createQueryBuilder('i')
            ->where('i.patient = :patientId')
            ->setParameter('patientId', $patientId)
            ->orderBy('i.issueDate', 'DESC')
            ->getQuery()
            ->getResult();
    }

    public function getMonthlyRevenue(int $year, int $month): float
    {
        $startDate = new \DateTime("{$year}-{$month}-01 00:00:00");
        $endDate = clone $startDate;
        $endDate->modify('last day of this month 23:59:59');

        $conn = $this->getEntityManager()->getConnection();

        $sql = "
            SELECT COALESCE(SUM(total_amount), 0) as revenue
            FROM invoices
            WHERE paid_date BETWEEN :startDate AND :endDate
            AND status = 'paid'
        ";

        $stmt = $conn->prepare($sql);
        $result = $stmt->executeQuery([
            'startDate' => $startDate->format('Y-m-d H:i:s'),
            'endDate' => $endDate->format('Y-m-d H:i:s')
        ]);

        return (float) $result->fetchOne();
    }
}