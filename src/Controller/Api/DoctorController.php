<?php

namespace App\Controller\Api;

use App\Entity\Doctor;
use App\Form\DoctorType;
use App\Repository\DoctorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\SerializerInterface;

#[Route('/api/doctors')]
class DoctorController extends AbstractController
{
    #[Route('', name: 'api_doctor_index', methods: ['GET'])]
    public function index(DoctorRepository $doctorRepository, SerializerInterface $serializer): JsonResponse
    {
        $doctors = $doctorRepository->findBy(['isActive' => true]);

        $data = $serializer->serialize($doctors, 'json', [
            'groups' => ['doctor:read'],
        ]);

        return new JsonResponse($data, Response::HTTP_OK, [], true);
    }

    #[Route('/{id}/schedule', name: 'api_doctor_schedule', methods: ['GET'])]
    public function schedule(Doctor $doctor, SerializerInterface $serializer): JsonResponse
    {
        $data = [
            'id' => $doctor->getId(),
            'name' => $doctor->getFullName(),
            'specialization' => $doctor->getSpecialization(),
            'schedule' => $doctor->getSchedule(),
        ];

        return new JsonResponse($data);
    }

    #[Route('/{id}/available-slots', name: 'api_doctor_available_slots', methods: ['GET'])]
    public function availableSlots(
        Doctor $doctor,
        Request $request,
        \App\Service\AppointmentService $appointmentService
    ): JsonResponse {
        $date = $request->query->get('date');

        if (!$date) {
            return new JsonResponse(['error' => 'Date parameter is required'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $dateObj = new \DateTime($date);
            $slots = $appointmentService->getAvailableSlots($doctor, $dateObj);

            return new JsonResponse([
                'date' => $date,
                'doctor_id' => $doctor->getId(),
                'slots' => $slots,
            ]);
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
        }
    }
}