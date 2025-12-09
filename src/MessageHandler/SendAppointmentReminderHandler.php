<?php

namespace App\MessageHandler;

use App\Entity\Appointment;
use App\Message\SendAppointmentReminder;
use App\Repository\AppointmentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Mime\Email;

#[AsMessageHandler]
class SendAppointmentReminderHandler
{
    public function __construct(
        private AppointmentRepository $appointmentRepository,
        private EntityManagerInterface $entityManager,
        private MailerInterface $mailer
    ) {}

    public function __invoke(SendAppointmentReminder $message): void
    {
        $appointment = $this->appointmentRepository->find($message->getAppointmentId());
        
        if (!$appointment || $appointment->getStatus() !== 'scheduled') {
            // Прием не найден или уже не активен
            return;
        }

        $patient = $appointment->getPatient();
        $doctor = $appointment->getDoctor();
        
        if (!$patient || !$doctor) {
            return;
        }

        switch ($message->getReminderType()) {
            case 'email':
                $this->sendEmailReminder($appointment, $patient, $doctor, $message->getOptions());
                break;
            case 'sms':
                $this->sendSmsReminder($appointment, $patient, $doctor, $message->getOptions());
                break;
            // Можно добавить другие типы уведомлений
        }

        // Помечаем, что напоминание отправлено
        $appointment->setNotes(
            ($appointment->getNotes() ?? '') . "\nНапоминание отправлено: " . date('Y-m-d H:i')
        );
        
        $this->entityManager->flush();
    }

    private function sendEmailReminder(Appointment $appointment, $patient, $doctor, array $options): void
    {
        $email = (new Email())
            ->from('noreply@clinic-system.ru')
            ->to($patient->getEmail())
            ->subject('Напоминание о приеме в клинике')
            ->html($this->getEmailTemplate($appointment, $patient, $doctor));

        try {
            $this->mailer->send($email);
        } catch (\Exception $e) {
            // Логируем ошибку отправки
            error_log('Ошибка отправки email: ' . $e->getMessage());
        }
    }

    private function getEmailTemplate(Appointment $appointment, $patient, $doctor): string
    {
        $dateTime = $appointment->getDatetime()->format('d.m.Y H:i');
        $doctorName = $doctor->getFullName();
        $specialization = $doctor->getSpecialization();
        $patientName = $patient->getFullName();
        
        return <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Напоминание о приеме</title>
    <style>
        body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
        .container { max-width: 600px; margin: 0 auto; padding: 20px; }
        .header { background-color: #4CAF50; color: white; padding: 20px; text-align: center; }
        .content { padding: 20px; background-color: #f9f9f9; }
        .footer { text-align: center; padding: 20px; font-size: 12px; color: #666; }
        .appointment-details { background-color: white; padding: 15px; border-left: 4px solid #4CAF50; margin: 15px 0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>Клиника Здоровья</h1>
        </div>
        
        <div class="content">
            <h2>Уважаемый(ая) {$patientName}!</h2>
            
            <p>Напоминаем вам о записи на прием:</p>
            
            <div class="appointment-details">
                <p><strong>Дата и время:</strong> {$dateTime}</p>
                <p><strong>Врач:</strong> {$doctorName}</p>
                <p><strong>Специализация:</strong> {$specialization}</p>
            </div>
            
            <p>Пожалуйста, приезжайте за 10-15 минут до назначенного времени.</p>
            
            <p>Если вы не сможете прийти на прием, пожалуйста, отмените запись 
            в личном кабинете или по телефону: +7 (XXX) XXX-XX-XX.</p>
        </div>
        
        <div class="footer">
            <p>Это письмо отправлено автоматически. Пожалуйста, не отвечайте на него.</p>
            <p>© "Клиника Здоровья" {$dateTime}</p>
        </div>
    </div>
</body>
</html>
HTML;
    }

    private function sendSmsReminder(Appointment $appointment, $patient, $doctor, array $options): void
    {
        // Здесь будет логика отправки SMS
        // Можно использовать сторонний сервис (SMS.ru, Twilio и т.д.)
        
        $phone = $patient->getPhone();
        $dateTime = $appointment->getDatetime()->format('d.m.Y H:i');
        $doctorName = $doctor->getFullName();
        
        $message = "Напоминание о приеме у {$doctorName} {$dateTime}. Клиника Здоровья.";
        
        // Пример отправки через абстрактный сервис
        // $this->smsService->send($phone, $message);
        
        // Пока просто логируем
        error_log("SMS отправлено на {$phone}: {$message}");
    }
}