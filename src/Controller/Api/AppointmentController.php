<?php

namespace App\Controller\Api;

use App\Entity\Appointment;
use App\Form\AppointmentType;
use App\Repository\AppointmentRepository;
use App\Service\AppointmentService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Serializer\SerializerInterface;

#[Route('/api/appointments')]
class AppointmentController extends AbstractController
{
    #[Route('', name: 'api_appointment_index', methods: ['GET'])]
    public function index(
        AppointmentRepository $appointmentRepository,
        SerializerInterface $serializer
    ): JsonResponse {
        $appointments = $appointmentRepository->findUpcomingAppointments(50);
        
        $data = $serializer->serialize($appointments, 'json', [
            'groups' => ['appointment:read']
        ]);
        
        return new JsonResponse($data, 200, [], true);
    }

    #[Route('', name: 'api_appointment_create', methods: ['POST'])]
    public function create(
        Request $request,
        AppointmentService $appointmentService,
        SerializerInterface $serializer,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        
        $appointment = new Appointment();
        $form = $this->createForm(AppointmentType::class, $appointment);
        
        $form->submit($data);
        
        if (!$form->isValid()) {
            $errors = [];
            foreach ($form->getErrors(true) as $error) {
                $errors[] = $error->getMessage();
            }
            
            return new JsonResponse([
                'success' => false,
                'errors' => $errors
            ], 400);
        }
        
        if (!$appointmentService->createAppointment($appointment)) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Врач не доступен в это время'
            ], 400);
        }
        
        $entityManager->persist($appointment);
        $entityManager->flush();
        
        return new JsonResponse([
            'success' => true,
            'id' => $appointment->getId()
        ], 201);
    }

    #[Route('/{id}', name: 'api_appointment_show', methods: ['GET'])]
    public function show(Appointment $appointment, SerializerInterface $serializer): JsonResponse
    {
        $data = $serializer->serialize($appointment, 'json', [
            'groups' => ['appointment:read', 'patient:read', 'doctor:read']
        ]);
        
        return new JsonResponse($data, 200, [], true);
    }

    #[Route('/{id}/cancel', name: 'api_appointment_cancel', methods: ['POST'])]
    public function cancel(
        Appointment $appointment,
        AppointmentService $appointmentService,
        Request $request
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);
        $reason = $data['reason'] ?? 'По запросу пользователя';
        
        $appointmentService->cancelAppointment($appointment, $reason);
        
        return new JsonResponse([
            'success' => true,
            'message' => 'Приём отменён'
        ]);
    }

    #[Route('/doctor/{doctorId}/available-slots', name: 'api_appointment_available_slots', methods: ['GET'])]
    public function availableSlots(
        int $doctorId,
        Request $request,
        AppointmentService $appointmentService,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $date = $request->query->get('date');
        
        if (!$date) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Дата не указана'
            ], 400);
        }
        
        $doctor = $entityManager->getRepository(\App\Entity\Doctor::class)->find($doctorId);
        
        if (!$doctor) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Врач не найден'
            ], 404);
        }
        
        try {
            $dateObj = new \DateTime($date);
            $slots = $appointmentService->findAvailableSlots($doctor, $dateObj);
            
            return new JsonResponse([
                'success' => true,
                'slots' => $slots
            ]);
        } catch (\Exception $e) {
            return new JsonResponse([
                'success' => false,
                'error' => 'Неверный формат даты'
            ], 400);
        }
    }
}