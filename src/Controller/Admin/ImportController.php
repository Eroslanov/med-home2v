<?php

namespace App\Controller\Admin;

use App\Service\PatientImporter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/import')]
#[IsGranted('ROLE_ADMIN')]
class ImportController extends AbstractController
{
    #[Route('/patients', name: 'admin_import_patients', methods: ['GET', 'POST'])]
    public function importPatients(Request $request, PatientImporter $patientImporter): Response
    {
        if ($request->isMethod('POST')) {
            $file = $request->files->get('csv_file');

            if (!$file) {
                $this->addFlash('error', 'Пожалуйста, выберите файл');
                return $this->redirectToRoute('admin_import_patients');
            }

            if ($file->getClientOriginalExtension() !== 'csv') {
                $this->addFlash('error', 'Поддерживаются только CSV файлы');
                return $this->redirectToRoute('admin_import_patients');
            }

            $result = $patientImporter->importFromCsv($file->getRealPath(), [
                'user' => $this->getUser(),
                'ip' => $request->getClientIp(),
            ]);

            $this->addFlash('success', sprintf(
                'Импорт завершен. Успешно: %d, Ошибок: %d',
                $result['success'],
                count($result['errors'])
            ));

            if (!empty($result['errors'])) {
                $request->getSession()->set('import_errors', $result['errors']);
                return $this->redirectToRoute('admin_import_errors');
            }

            return $this->redirectToRoute('admin_patient_index');
        }

        $template = $patientImporter->getImportTemplate();

        return $this->render('admin/import/patients.html.twig', [
            'template' => $template,
        ]);
    }

    #[Route('/errors', name: 'admin_import_errors', methods: ['GET'])]
    public function importErrors(Request $request): Response
    {
        $errors = $request->getSession()->get('import_errors', []);

        return $this->render('admin/import/errors.html.twig', [
            'errors' => $errors,
        ]);
    }
}