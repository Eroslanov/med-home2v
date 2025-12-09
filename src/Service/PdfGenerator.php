<?php

namespace App\Service;

use App\Entity\Invoice;
use App\Entity\MedicalRecord;
use App\Entity\Prescription;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

class PdfGenerator
{
    public function __construct(
        private Environment $twig,
        private string $projectDir
    ) {}

    public function generateInvoicePdf(Invoice $invoice): string
    {
        $html = $this->twig->render('pdf/invoice.html.twig', [
            'invoice' => $invoice,
        ]);

        $pdf = $this->createPdf($html);
        
        // Сохраняем PDF во временный файл
        $filename = sprintf('invoice_%s_%s.pdf', $invoice->getInvoiceNumber(), date('YmdHis'));
        $tempPath = $this->projectDir . '/var/tmp/' . $filename;
        
        file_put_contents($tempPath, $pdf);
        
        return $tempPath;
    }

    public function generatePrescriptionPdf(Prescription $prescription): string
    {
        $html = $this->twig->render('pdf/prescription.html.twig', [
            'prescription' => $prescription,
        ]);

        $pdf = $this->createPdf($html);
        
        $filename = sprintf('prescription_%s_%s.pdf', 
            $prescription->getId(), 
            date('YmdHis')
        );
        $tempPath = $this->projectDir . '/var/tmp/' . $filename;
        
        file_put_contents($tempPath, $pdf);
        
        return $tempPath;
    }

    public function generateMedicalRecordPdf(MedicalRecord $record): string
    {
        $html = $this->twig->render('pdf/medical_record.html.twig', [
            'record' => $record,
        ]);

        $pdf = $this->createPdf($html);
        
        $filename = sprintf('medical_record_%s_%s.pdf', 
            $record->getId(), 
            date('YmdHis')
        );
        $tempPath = $this->projectDir . '/var/tmp/' . $filename;
        
        file_put_contents($tempPath, $pdf);
        
        return $tempPath;
    }

    public function generateAppointmentConfirmation(array $appointmentData): string
    {
        $html = $this->twig->render('pdf/appointment_confirmation.html.twig', [
            'appointment' => $appointmentData,
        ]);

        $pdf = $this->createPdf($html);
        
        $filename = sprintf('appointment_%s.pdf', date('YmdHis'));
        $tempPath = $this->projectDir . '/var/tmp/' . $filename;
        
        file_put_contents($tempPath, $pdf);
        
        return $tempPath;
    }

    private function createPdf(string $html): string
    {
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', true);
        $options->set('isHtml5ParserEnabled', true);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf->output();
    }

    public function cleanupTempFiles(int $maxAgeHours = 24): void
    {
        $tempDir = $this->projectDir . '/var/tmp';
        
        if (!is_dir($tempDir)) {
            return;
        }

        $files = glob($tempDir . '/*.pdf');
        $threshold = time() - ($maxAgeHours * 3600);

        foreach ($files as $file) {
            if (filemtime($file) < $threshold) {
                unlink($file);
            }
        }
    }

    public function getPdfAsResponse(string $pdfPath, string $filename = null): \Symfony\Component\HttpFoundation\Response
    {
        if (!file_exists($pdfPath)) {
            throw new \RuntimeException('PDF file not found: ' . $pdfPath);
        }

        $response = new \Symfony\Component\HttpFoundation\Response(file_get_contents($pdfPath));
        $response->headers->set('Content-Type', 'application/pdf');
        $response->headers->set('Content-Disposition', sprintf(
            'inline; filename="%s"',
            $filename ?: basename($pdfPath)
        ));

        return $response;
    }
}