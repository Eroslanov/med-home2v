<?php

namespace App\Controller\Admin;

use App\Entity\Appointment;
use App\Entity\Doctor;
use App\Entity\Patient;
use App\Form\AppointmentType;
use App\Repository\AppointmentRepository;
use App\Service\AppointmentService;
use App\Service\AuditService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/appointment')]
#[IsGranted('ROLE_ADMIN')]
class AppointmentController extends AbstractController
{
    #[Route('/', name: 'admin_appointment_index', methods: ['GET'])]
    public function index(Request $request, AppointmentRepository $appointmentRepository): Response
    {
        $date = $request->query->get('date');
        $doctorId = $request->query->getInt('doctor_id');
        $status = $request->query->get('status', 'scheduled');
        
        $criteria = [];
        
        if ($date) {
            $startDate = new \DateTime($date . ' 00:00:00');
            $endDate = new \DateTime($date . ' 23:59:59');
            $criteria['datetime'] = ['start' => $startDate, 'end' => $endDate];
        }
        
        if ($doctorId) {
            $criteria['doctor'] = $doctorId;
        }
        
        if ($status && $status !== 'all') {
            $criteria['status'] = $status;
        }
        
        $appointments = $appointmentRepository->findByFilters($criteria);
        
        return $this->render('admin/appointment/index.html.twig', [
            'appointments' => $appointments,
            'date' => $date,
            'doctorId' => $doctorId,
            'status' => $status,
        ]);
    }

    #[Route('/new', name: 'admin_appointment_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request, 
        EntityManagerInterface $entityManager,
        AppointmentService $appointmentService,
        AuditService $auditService
    ): Response {
        $appointment = new Appointment();
        
        // Установка значений по умолчанию
        if ($patientId = $request->query->getInt('patient_id')) {
            $patient = $entityManager->getRepository(Patient::class)->find($patientId);
            if ($patient) {
                $appointment->setPatient($patient);
            }
        }
        
        if ($doctorId = $request->query->getInt('doctor_id')) {
            $doctor = $entityManager->getRepository(Doctor::class)->find($doctorId);
            if ($doctor) {
                $appointment->setDoctor($doctor);
            }
        }
        
        $form = $this->createForm(AppointmentType::class, $appointment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                // Создаем через сервис для проверки доступности
                $appointmentService->createAppointment($appointment, [
                    'user' => $this->getUser(),
                    'ip' => $request->getClientIp(),
                ]);
                
                $this->addFlash('success', 'Приём успешно создан');
                return $this->redirectToRoute('admin_appointment_show', ['id' => $appointment->getId()]);
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при создании приёма: ' . $e->getMessage());
            }
        }

        return $this->render('admin/appointment/new.html.twig', [
            'appointment' => $appointment,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_appointment_show', methods: ['GET'])]
    public function show(Appointment $appointment): Response
    {
        return $this->render('admin/appointment/show.html.twig', [
            'appointment' => $appointment,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_appointment_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request, 
        Appointment $appointment, 
        EntityManagerInterface $entityManager,
        AppointmentService $appointmentService,
        AuditService $auditService
    ): Response {
        $oldValues = [
            'doctor' => $appointment->getDoctor()?->getId(),
            'datetime' => $appointment->getDatetime(),
            'status' => $appointment->getStatus(),
        ];
        
        $form = $this->createForm(AppointmentType::class, $appointment);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $appointmentService->updateAppointment($appointment, [
                    'doctor' => $appointment->getDoctor(),
                    'datetime' => $appointment->getDatetime(),
                    'status' => $appointment->getStatus(),
                    'reason' => $appointment->getReason(),
                    'notes' => $appointment->getNotes(),
                ], [
                    'user' => $this->getUser(),
                    'ip' => $request->getClientIp(),
                ]);
                
                $this->addFlash('success', 'Приём успешно обновлён');
                return $this->redirectToRoute('admin_appointment_show', ['id' => $appointment->getId()]);
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при обновлении приёма: ' . $e->getMessage());
            }
        }

        return $this->render('admin/appointment/edit.html.twig', [
            'appointment' => $appointment,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_appointment_delete', methods: ['POST'])]
    public function delete(
        Request $request, 
        Appointment $appointment, 
        EntityManagerInterface $entityManager,
        AppointmentService $appointmentService,
        AuditService $auditService
    ): Response {
        if ($this->isCsrfTokenValid('delete'.$appointment->getId(), $request->request->get('_token'))) {
            try {
                $reason = 'Удалено администратором ' . $this->getUser()->getUserIdentifier();
                $appointmentService->cancelAppointment($appointment, $reason, [
                    'user' => $this->getUser(),
                    'ip' => $request->getClientIp(),
                ]);
                
                $this->addFlash('success', 'Приём успешно отменён');
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при отмене приёма: ' . $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_appointment_index');
    }

    #[Route('/{id}/complete', name: 'admin_appointment_complete', methods: ['POST'])]
    public function complete(
        Request $request, 
        Appointment $appointment, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        if ($this->isCsrfTokenValid('complete'.$appointment->getId(), $request->request->get('_token'))) {
            try {
                $oldStatus = $appointment->getStatus();
                $appointment->setStatus('completed');
                $appointment->setNotes(
                    ($appointment->getNotes() ?? '') . "\nЗавершено: " . date('Y-m-d H:i') . ' пользователем ' . $this->getUser()->getUserIdentifier()
                );
                
                $entityManager->flush();
                
                $auditService->logAppointmentAction(
                    $appointment,
                    'complete',
                    $this->getUser(),
                    $request->getClientIp(),
                    ['status' => $oldStatus]
                );
                
                $this->addFlash('success', 'Приём отмечен как завершённый');
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при завершении приёма: ' . $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_appointment_show', ['id' => $appointment->getId()]);
    }

    #[Route('/calendar', name: 'admin_appointment_calendar', methods: ['GET'])]
    public function calendar(): Response
    {
        return $this->render('admin/appointment/calendar.html.twig', [
            'today' => new \DateTime(),
        ]);
    }

    #[Route('/api/available-slots', name: 'admin_appointment_available_slots', methods: ['GET'])]
    public function availableSlots(
        Request $request,
        AppointmentService $appointmentService,
        EntityManagerInterface $entityManager
    ): JsonResponse {
        $doctorId = $request->query->getInt('doctor_id');
        $date = $request->query->get('date');
        
        if (!$doctorId || !$date) {
            return new JsonResponse(['error' => 'Требуется doctor_id и date'], 400);
        }
        
        $doctor = $entityManager->getRepository(Doctor::class)->find($doctorId);
        if (!$doctor) {
            return new JsonResponse(['error' => 'Врач не найден'], 404);
        }
        
        try {
            $dateObj = new \DateTime($date);
            $slots = $appointmentService->getAvailableSlots($doctor, $dateObj);
            
            $formattedSlots = array_map(function($slot) {
                return [
                    'time' => $slot['time'],
                    'datetime' => $slot['datetime']->format('Y-m-d H:i:s'),
                    'available' => $slot['available'],
                ];
            }, $slots);
            
            return new JsonResponse(['slots' => $formattedSlots]);
            
        } catch (\Exception $e) {
            return new JsonResponse(['error' => $e->getMessage()], 400);
        }
    }

    #[Route('/today', name: 'admin_appointment_today', methods: ['GET'])]
    public function today(AppointmentRepository $appointmentRepository): Response
    {
        $today = new \DateTime();
        $start = clone $today;
        $start->setTime(0, 0, 0);
        
        $end = clone $today;
        $end->setTime(23, 59, 59);
        
        $appointments = $appointmentRepository->createQueryBuilder('a')
            ->where('a.datetime BETWEEN :start AND :end')
            ->andWhere('a.status = :status')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->setParameter('status', 'scheduled')
            ->orderBy('a.datetime', 'ASC')
            ->getQuery()
            ->getResult();
        
        return $this->render('admin/appointment/today.html.twig', [
            'appointments' => $appointments,
            'today' => $today,
        ]);
    }

    #[Route('/upcoming', name: 'admin_appointment_upcoming', methods: ['GET'])]
    public function upcoming(AppointmentRepository $appointmentRepository): Response
    {
        $appointments = $appointmentRepository->findUpcomingAppointments(50);
        
        return $this->render('admin/appointment/upcoming.html.twig', [
            'appointments' => $appointments,
        ]);
    }
}