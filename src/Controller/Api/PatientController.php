<?php

namespace App\Controller\Api;

use App\Entity\Patient;
use App\Form\PatientType;
use App\Repository\PatientRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\SerializerInterface;

#[Route('/api/patients')]
class PatientController extends AbstractController
{
    #[Route('', name: 'api_patient_index', methods: ['GET'])]
    public function index(PatientRepository $patientRepository, SerializerInterface $serializer): JsonResponse
    {
        $patients = $patientRepository->findBy(['isActive' => true]);

        $data = $serializer->serialize($patients, 'json', [
            'groups' => ['patient:read'],
        ]);

        return new JsonResponse($data, Response::HTTP_OK, [], true);
    }

    #[Route('', name: 'api_patient_create', methods: ['POST'])]
    public function create(
        Request $request,
        EntityManagerInterface $entityManager,
        SerializerInterface $serializer
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);

        $patient = new Patient();
        $form = $this->createForm(PatientType::class, $patient);

        $form->submit($data);

        if (!$form->isValid()) {
            $errors = [];
            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }

            return new JsonResponse([
                'success' => false,
                'errors' => $errors,
            ], Response::HTTP_BAD_REQUEST);
        }

        $entityManager->persist($patient);
        $entityManager->flush();

        $responseData = $serializer->serialize($patient, 'json', [
            'groups' => ['patient:read'],
        ]);

        return new JsonResponse($responseData, Response::HTTP_CREATED, [], true);
    }

    #[Route('/{id}', name: 'api_patient_show', methods: ['GET'])]
    public function show(Patient $patient, SerializerInterface $serializer): JsonResponse
    {
        $data = $serializer->serialize($patient, 'json', [
            'groups' => ['patient:read', 'patient:details'],
        ]);

        return new JsonResponse($data, Response::HTTP_OK, [], true);
    }

    #[Route('/{id}', name: 'api_patient_update', methods: ['PUT'])]
    public function update(
        Request $request,
        Patient $patient,
        EntityManagerInterface $entityManager,
        SerializerInterface $serializer
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);

        $form = $this->createForm(PatientType::class, $patient);
        $form->submit($data, false); // false для частичного обновления

        if (!$form->isValid()) {
            $errors = [];
            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }

            return new JsonResponse([
                'success' => false,
                'errors' => $errors,
            ], Response::HTTP_BAD_REQUEST);
        }

        $entityManager->flush();

        $responseData = $serializer->serialize($patient, 'json', [
            'groups' => ['patient:read'],
        ]);

        return new JsonResponse($responseData, Response::HTTP_OK, [], true);
    }

    #[Route('/{id}', name: 'api_patient_delete', methods: ['DELETE'])]
    public function delete(Patient $patient, EntityManagerInterface $entityManager): JsonResponse
    {
        $patient->setIsActive(false);
        $entityManager->flush();

        return new JsonResponse([
            'success' => true,
            'message' => 'Patient deactivated successfully',
        ]);
    }
}