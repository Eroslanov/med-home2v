<?php

namespace App\Controller\Admin;

use App\Entity\Patient;
use App\Form\PatientType;
use App\Repository\PatientRepository;
use App\Service\AuditService;
use App\Service\PatientImporter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/patient')]
#[IsGranted('ROLE_ADMIN')]
class PatientController extends AbstractController
{
    #[Route('/', name: 'admin_patient_index', methods: ['GET'])]
    public function index(Request $request, PatientRepository $patientRepository): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 20);
        $search = $request->query->get('search', '');
        
        $filters = [
            'search' => $search,
            'isActive' => true,
        ];
        
        if ($request->query->has('inactive')) {
            $filters['isActive'] = false;
        }
        
        $patients = $patientRepository->findByFilters($filters);
        
        return $this->render('admin/patient/index.html.twig', [
            'patients' => $patients,
            'search' => $search,
            'page' => $page,
            'limit' => $limit,
        ]);
    }

    #[Route('/new', name: 'admin_patient_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        $patient = new Patient();
        $form = $this->createForm(PatientType::class, $patient);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->persist($patient);
                $entityManager->flush();
                
                // Логируем создание
                $auditService->logPatientAction(
                    $patient,
                    'create',
                    $this->getUser(),
                    $request->getClientIp()
                );
                
                $this->addFlash('success', 'Пациент успешно создан');
                return $this->redirectToRoute('admin_patient_show', ['id' => $patient->getId()]);
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при создании пациента: ' . $e->getMessage());
            }
        }

        return $this->render('admin/patient/new.html.twig', [
            'patient' => $patient,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_patient_show', methods: ['GET'])]
    public function show(Patient $patient): Response
    {
        return $this->render('admin/patient/show.html.twig', [
            'patient' => $patient,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_patient_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request, 
        Patient $patient, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        // Сохраняем старые значения для аудита
        $oldValues = [
            'firstName' => $patient->getFirstName(),
            'lastName' => $patient->getLastName(),
            'phone' => $patient->getPhone(),
            'email' => $patient->getEmail(),
        ];
        
        $form = $this->createForm(PatientType::class, $patient);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->flush();
                
                // Логируем изменения
                $auditService->logPatientAction(
                    $patient,
                    'update',
                    $this->getUser(),
                    $request->getClientIp(),
                    $oldValues
                );
                
                $this->addFlash('success', 'Пациент успешно обновлён');
                return $this->redirectToRoute('admin_patient_show', ['id' => $patient->getId()]);
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при обновлении пациента: ' . $e->getMessage());
            }
        }

        return $this->render('admin/patient/edit.html.twig', [
            'patient' => $patient,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_patient_delete', methods: ['POST'])]
    public function delete(
        Request $request, 
        Patient $patient, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        if ($this->isCsrfTokenValid('delete'.$patient->getId(), $request->request->get('_token'))) {
            try {
                // Логируем удаление
                $auditService->logPatientAction(
                    $patient,
                    'delete',
                    $this->getUser(),
                    $request->getClientIp()
                );
                
                // Мягкое удаление - деактивация
                $patient->setIsActive(false);
                $patient->setUpdatedAt(new \DateTimeImmutable());
                
                $entityManager->flush();
                
                $this->addFlash('success', 'Пациент успешно деактивирован');
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при удалении пациента: ' . $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_patient_index');
    }

    #[Route('/{id}/activate', name: 'admin_patient_activate', methods: ['POST'])]
    public function activate(
        Request $request, 
        Patient $patient, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        if ($this->isCsrfTokenValid('activate'.$patient->getId(), $request->request->get('_token'))) {
            try {
                $patient->setIsActive(true);
                $patient->setUpdatedAt(new \DateTimeImmutable());
                
                $entityManager->flush();
                
                // Логируем активацию
                $auditService->logPatientAction(
                    $patient,
                    'activate',
                    $this->getUser(),
                    $request->getClientIp()
                );
                
                $this->addFlash('success', 'Пациент успешно активирован');
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при активации пациента: ' . $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_patient_show', ['id' => $patient->getId()]);
    }

    #[Route('/{id}/medical-history', name: 'admin_patient_medical_history')]
    public function medicalHistory(Patient $patient): Response
    {
        return $this->render('admin/patient/medical_history.html.twig', [
            'patient' => $patient,
        ]);
    }

    #[Route('/import', name: 'admin_patient_import', methods: ['GET', 'POST'])]
    public function import(
        Request $request, 
        PatientImporter $importer,
        AuditService $auditService
    ): Response {
        if ($request->isMethod('POST')) {
            /** @var UploadedFile|null $file */
            $file = $request->files->get('csv_file');
            
            if (!$file) {
                $this->addFlash('error', 'Пожалуйста, выберите файл');
                return $this->redirectToRoute('admin_patient_import');
            }
            
            if ($file->getClientOriginalExtension() !== 'csv') {
                $this->addFlash('error', 'Поддерживаются только CSV файлы');
                return $this->redirectToRoute('admin_patient_import');
            }
            
            try {
                $tempFilePath = $file->getRealPath();
                
                $result = $importer->importFromCsv($tempFilePath, [
                    'user' => $this->getUser(),
                    'ip' => $request->getClientIp(),
                ]);
                
                if ($result['success'] > 0) {
                    $this->addFlash('success', sprintf(
                        'Успешно импортировано %d пациентов',
                        $result['success']
                    ));
                }
                
                if (!empty($result['errors'])) {
                    $this->addFlash('warning', sprintf(
                        'Найдено %d ошибок при импорте',
                        count($result['errors'])
                    ));
                    
                    // Сохраняем ошибки в сессию для просмотра
                    $request->getSession()->set('import_errors', $result['errors']);
                    return $this->redirectToRoute('admin_patient_import_errors');
                }
                
                return $this->redirectToRoute('admin_patient_index');
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при импорте: ' . $e->getMessage());
            }
        }
        
        $template = $importer->getImportTemplate();
        
        return $this->render('admin/patient/import.html.twig', [
            'template' => $template,
        ]);
    }

    #[Route('/import/errors', name: 'admin_patient_import_errors', methods: ['GET'])]
    public function importErrors(Request $request): Response
    {
        $errors = $request->getSession()->get('import_errors', []);
        
        return $this->render('admin/patient/import_errors.html.twig', [
            'errors' => $errors,
        ]);
    }
}