<?php

namespace App\Controller\Admin;

use App\Entity\MedicalRecord;
use App\Form\MedicalRecordType;
use App\Repository\MedicalRecordRepository;
use App\Service\AuditService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/medical-record')]
#[IsGranted('ROLE_ADMIN')]
class MedicalRecordController extends AbstractController
{
    #[Route('/', name: 'admin_medical_record_index', methods: ['GET'])]
    public function index(Request $request, MedicalRecordRepository $medicalRecordRepository): Response
    {
        $page = $request->query->getInt('page', 1);
        $limit = $request->query->getInt('limit', 20);
        $search = $request->query->get('search', '');
        $recordType = $request->query->get('type', '');

        $filters = [];
        if ($search) {
            $filters['search'] = $search;
        }
        if ($recordType) {
            $filters['recordType'] = $recordType;
        }

        $records = $medicalRecordRepository->findByFilters($filters, $page, $limit);

        return $this->render('admin/medical_record/index.html.twig', [
            'medical_records' => $records,
            'search' => $search,
            'recordType' => $recordType,
            'page' => $page,
            'limit' => $limit,
        ]);
    }

    #[Route('/new', name: 'admin_medical_record_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        $medicalRecord = new MedicalRecord();
        $form = $this->createForm(MedicalRecordType::class, $medicalRecord);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->persist($medicalRecord);
                $entityManager->flush();

                $auditService->logMedicalRecordAction(
                    $medicalRecord,
                    'create',
                    $this->getUser(),
                    $request->getClientIp()
                );

                $this->addFlash('success', 'Медицинская запись успешно создана');
                return $this->redirectToRoute('admin_medical_record_show', ['id' => $medicalRecord->getId()]);

            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при создании медицинской записи: ' . $e->getMessage());
            }
        }

        return $this->render('admin/medical_record/new.html.twig', [
            'medical_record' => $medicalRecord,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_medical_record_show', methods: ['GET'])]
    public function show(MedicalRecord $medicalRecord): Response
    {
        return $this->render('admin/medical_record/show.html.twig', [
            'medical_record' => $medicalRecord,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_medical_record_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request,
        MedicalRecord $medicalRecord,
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        $oldValues = [
            'recordType' => $medicalRecord->getRecordType(),
            'title' => $medicalRecord->getTitle(),
            'description' => $medicalRecord->getDescription(),
        ];

        $form = $this->createForm(MedicalRecordType::class, $medicalRecord);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->flush();

                $auditService->logMedicalRecordAction(
                    $medicalRecord,
                    'update',
                    $this->getUser(),
                    $request->getClientIp(),
                    $oldValues
                );

                $this->addFlash('success', 'Медицинская запись успешно обновлена');
                return $this->redirectToRoute('admin_medical_record_show', ['id' => $medicalRecord->getId()]);

            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при обновлении медицинской записи: ' . $e->getMessage());
            }
        }

        return $this->render('admin/medical_record/edit.html.twig', [
            'medical_record' => $medicalRecord,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_medical_record_delete', methods: ['POST'])]
    public function delete(
        Request $request,
        MedicalRecord $medicalRecord,
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        if ($this->isCsrfTokenValid('delete'.$medicalRecord->getId(), $request->request->get('_token'))) {
            try {
                $auditService->logMedicalRecordAction(
                    $medicalRecord,
                    'delete',
                    $this->getUser(),
                    $request->getClientIp()
                );

                $entityManager->remove($medicalRecord);
                $entityManager->flush();

                $this->addFlash('success', 'Медицинская запись успешно удалена');

            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при удалении медицинской записи: ' . $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_medical_record_index');
    }
}