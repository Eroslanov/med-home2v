<?php

namespace App\MessageHandler;

use App\Message\GenerateReport;
use App\Service\EmailService;
use App\Service\ReportService;
use App\Service\PdfGeneratorService;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
class GenerateReportHandler
{
    public function __construct(
        private ReportService $reportService,
        private EmailService $emailService,
        private PdfGeneratorService $pdfGenerator
    ) {}

    public function __invoke(GenerateReport $message): void
    {
        $report = $this->reportService->generateAppointmentReport(
            $message->getStartDate(),
            $message->getEndDate()
        );
        
        $financialReport = $this->reportService->generateFinancialReport(
            $message->getStartDate(),
            $message->getEndDate()
        );
        
        $data = [
            'report' => $report,
            'financial_report' => $financialReport,
            'report_type' => $message->getReportType(),
            'period' => [
                'start' => $message->getStartDate(),
                'end' => $message->getEndDate()
            ]
        ];
        
        // Генерация PDF
        $pdfContent = $this->pdfGenerator->generateReportPdf($data);
        
        // Сохранение файла
        $filename = sprintf(
            'report_%s_%s_%s.pdf',
            $message->getReportType(),
            $message->getStartDate()->format('Ymd'),
            $message->getEndDate()->format('Ymd')
        );
        
        $filepath = getcwd() . '/var/uploads/exports/' . $filename;
        file_put_contents($filepath, $pdfContent);
        
        // Отправка email
        if ($message->getEmail()) {
            $this->emailService->sendWithAttachment(
                $message->getEmail(),
                'Отчет клиники',
                'email/report_notification.html.twig',
                ['report' => $report],
                $filepath
            );
        }
    }
}