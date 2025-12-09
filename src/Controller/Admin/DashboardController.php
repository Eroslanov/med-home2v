<?php

namespace App\Controller\Admin;

use App\Service\ReportService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin')]
#[IsGranted('ROLE_ADMIN')]
class DashboardController extends AbstractController
{
    #[Route('/', name: 'admin_dashboard')]
    public function index(ReportService $reportService): Response
    {
        $stats = $reportService->getDashboardStats();
        
        return $this->render('admin/dashboard/index.html.twig', [
            'stats' => $stats,
            'today' => new \DateTime(),
        ]);
    }

    #[Route('/reports/appointments', name: 'admin_reports_appointments')]
    public function appointmentReports(ReportService $reportService): Response
    {
        $startDate = new \DateTime('first day of this month');
        $endDate = new \DateTime('last day of this month');
        
        $report = $reportService->getAppointmentsReport($startDate, $endDate);
        
        return $this->render('admin/dashboard/appointments_report.html.twig', [
            'report' => $report,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    #[Route('/reports/patients', name: 'admin_reports_patients')]
    public function patientReports(ReportService $reportService): Response
    {
        $filters = [
            'created_from' => (new \DateTime())->modify('-3 months'),
        ];
        
        $report = $reportService->getPatientsReport($filters);
        
        return $this->render('admin/dashboard/patients_report.html.twig', [
            'report' => $report,
        ]);
    }

    #[Route('/reports/financial', name: 'admin_reports_financial')]
    public function financialReports(ReportService $reportService): Response
    {
        $startDate = new \DateTime('first day of this month');
        $endDate = new \DateTime('last day of this month');
        
        $report = $reportService->generateFinancialReport($startDate, $endDate);
        
        return $this->render('admin/dashboard/financial_report.html.twig', [
            'report' => $report,
            'startDate' => $startDate,
            'endDate' => $endDate,
        ]);
    }

    #[Route('/calendar', name: 'admin_calendar')]
    public function calendar(): Response
    {
        return $this->render('admin/dashboard/calendar.html.twig', [
            'today' => new \DateTime(),
        ]);
    }

    #[Route('/activity', name: 'admin_activity')]
    public function activity(): Response
    {
        return $this->render('admin/dashboard/activity.html.twig');
    }

    #[Route('/settings', name: 'admin_settings')]
    public function settings(): Response
    {
        return $this->render('admin/dashboard/settings.html.twig');
    }

    #[Route('/clear-cache', name: 'admin_clear_cache', methods: ['POST'])]
    public function clearCache(ReportService $reportService): Response
    {
        $reportService->clearCache();
        
        $this->addFlash('success', 'Кэш успешно очищен');
        return $this->redirectToRoute('admin_dashboard');
    }
}