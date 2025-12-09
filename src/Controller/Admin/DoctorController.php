<?php

namespace App\Controller\Admin;

use App\Entity\Doctor;
use App\Form\DoctorType;
use App\Repository\DoctorRepository;
use App\Service\AuditService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/admin/doctor')]
#[IsGranted('ROLE_ADMIN')]
class DoctorController extends AbstractController
{
    #[Route('/', name: 'admin_doctor_index', methods: ['GET'])]
    public function index(Request $request, DoctorRepository $doctorRepository): Response
    {
        $search = $request->query->get('search', '');
        $specialization = $request->query->get('specialization', '');
        $activeOnly = $request->query->getBoolean('active', true);
        
        $doctors = $doctorRepository->findAvailableDoctors();
        
        if ($search) {
            $doctors = array_filter($doctors, function($doctor) use ($search) {
                return stripos($doctor->getFullName(), $search) !== false ||
                       stripos($doctor->getSpecialization(), $search) !== false;
            });
        }
        
        if ($specialization) {
            $doctors = array_filter($doctors, function($doctor) use ($specialization) {
                return $doctor->getSpecialization() === $specialization;
            });
        }
        
        if ($activeOnly) {
            $doctors = array_filter($doctors, function($doctor) {
                return $doctor->isActive();
            });
        }
        
        $specializations = $doctorRepository->getSpecializations();
        
        return $this->render('admin/doctor/index.html.twig', [
            'doctors' => $doctors,
            'search' => $search,
            'specialization' => $specialization,
            'specializations' => $specializations,
            'activeOnly' => $activeOnly,
        ]);
    }

    #[Route('/new', name: 'admin_doctor_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        $doctor = new Doctor();
        $form = $this->createForm(DoctorType::class, $doctor);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->persist($doctor);
                $entityManager->flush();
                
                $auditService->logDoctorAction(
                    $doctor,
                    'create',
                    $this->getUser(),
                    $request->getClientIp()
                );
                
                $this->addFlash('success', 'Врач успешно создан');
                return $this->redirectToRoute('admin_doctor_show', ['id' => $doctor->getId()]);
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при создании врача: ' . $e->getMessage());
            }
        }

        return $this->render('admin/doctor/new.html.twig', [
            'doctor' => $doctor,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_doctor_show', methods: ['GET'])]
    public function show(Doctor $doctor): Response
    {
        return $this->render('admin/doctor/show.html.twig', [
            'doctor' => $doctor,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_doctor_edit', methods: ['GET', 'POST'])]
    public function edit(
        Request $request, 
        Doctor $doctor, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        $oldValues = [
            'firstName' => $doctor->getFirstName(),
            'lastName' => $doctor->getLastName(),
            'specialization' => $doctor->getSpecialization(),
            'phone' => $doctor->getPhone(),
            'email' => $doctor->getEmail(),
        ];
        
        $form = $this->createForm(DoctorType::class, $doctor);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $entityManager->flush();
                
                $auditService->logDoctorAction(
                    $doctor,
                    'update',
                    $this->getUser(),
                    $request->getClientIp(),
                    $oldValues
                );
                
                $this->addFlash('success', 'Врач успешно обновлён');
                return $this->redirectToRoute('admin_doctor_show', ['id' => $doctor->getId()]);
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при обновлении врача: ' . $e->getMessage());
            }
        }

        return $this->render('admin/doctor/edit.html.twig', [
            'doctor' => $doctor,
            'form' => $form->createView(),
        ]);
    }

    #[Route('/{id}', name: 'admin_doctor_delete', methods: ['POST'])]
    public function delete(
        Request $request, 
        Doctor $doctor, 
        EntityManagerInterface $entityManager,
        AuditService $auditService
    ): Response {
        if ($this->isCsrfTokenValid('delete'.$doctor->getId(), $request->request->get('_token'))) {
            try {
                // Логируем удаление
                $auditService->logDoctorAction(
                    $doctor,
                    'delete',
                    $this->getUser(),
                    $request->getClientIp()
                );
                
                // Деактивируем врача
                $doctor->setIsActive(false);
                $entityManager->flush();
                
                $this->addFlash('success', 'Врач успешно деактивирован');
                
            } catch (\Exception $e) {
                $this->addFlash('error', 'Ошибка при удалении врача: ' . $e->getMessage());
            }
        }

        return $this->redirectToRoute('admin_doctor_index');
    }

    #[Route('/{id}/schedule', name: 'admin_doctor_schedule', methods: ['GET', 'POST'])]
    public function schedule(
        Request $request, 
        Doctor $doctor, 
        EntityManagerInterface $entityManager
    ): Response {
        if ($request->isMethod('POST')) {
            $schedule = $request->request->all('schedule');
            
            // Валидация и преобразование данных
            $validatedSchedule = [];
            $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
            
            foreach ($days as $day) {
                if (!empty($schedule[$day]['enabled'])) {
                    $start = $schedule[$day]['start'] ?? '09:00';
                    $end = $schedule[$day]['end'] ?? '17:00';
                    
                    $validatedSchedule[$day] = [
                        'start' => $start,
                        'end' => $end,
                        'breaks' => []
                    ];
                    
                    // Обработка перерывов
                    if (!empty($schedule[$day]['breaks'])) {
                        foreach ($schedule[$day]['breaks'] as $break) {
                            if (!empty($break['start']) && !empty($break['end'])) {
                                $validatedSchedule[$day]['breaks'][] = [
                                    'start' => $break['start'],
                                    'end' => $break['end']
                                ];
                            }
                        }
                    }
                } else {
                    $validatedSchedule[$day] = null;
                }
            }
            
            $doctor->setSchedule($validatedSchedule);
            $entityManager->flush();
            
            $this->addFlash('success', 'Расписание успешно обновлено');
            return $this->redirectToRoute('admin_doctor_schedule', ['id' => $doctor->getId()]);
        }
        
        return $this->render('admin/doctor/schedule.html.twig', [
            'doctor' => $doctor,
        ]);
    }

    #[Route('/{id}/appointments', name: 'admin_doctor_appointments')]
    public function appointments(Doctor $doctor): Response
    {
        $today = new \DateTime();
        $startOfWeek = clone $today;
        $startOfWeek->modify('Monday this week');
        
        $appointments = [];
        for ($i = 0; $i < 7; $i++) {
            $date = clone $startOfWeek;
            $date->modify("+$i days");
            $appointments[$date->format('Y-m-d')] = $doctor->getAppointments()->filter(
                fn($apt) => $apt->getDatetime()->format('Y-m-d') === $date->format('Y-m-d')
            );
        }
        
        return $this->render('admin/doctor/appointments.html.twig', [
            'doctor' => $doctor,
            'appointments' => $appointments,
            'startOfWeek' => $startOfWeek,
        ]);
    }
}