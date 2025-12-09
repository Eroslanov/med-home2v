<?php

namespace App\Service;

use App\Entity\Appointment;
use App\Entity\Invoice;
use App\Entity\Patient;
use App\Entity\Prescription;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Address;
use Twig\Environment;

class NotificationService
{
    public function __construct(
        private MailerInterface $mailer,
        private Environment $twig,
        private string $appName,
        private string $appEmail,
        private string $appUrl
    ) {}

    public function sendAppointmentConfirmation(Appointment $appointment): bool
    {
        try {
            $patient = $appointment->getPatient();
            $doctor = $appointment->getDoctor();

            $subject = 'Подтверждение записи на прием';
            $htmlContent = $this->twig->render('email/appointment_confirmation.html.twig', [
                'appointment' => $appointment,
                'patient' => $patient,
                'doctor' => $doctor,
                'appName' => $this->appName,
                'appUrl' => $this->appUrl,
            ]);

            $email = (new Email())
                ->from(new Address($this->appEmail, $this->appName))
                ->to($patient->getEmail())
                ->subject($subject)
                ->html($htmlContent);

            $this->mailer->send($email);

            return true;
        } catch (\Exception $e) {
            // Логирование ошибки
            error_log('Ошибка отправки email: ' . $e->getMessage());
            return false;
        }
    }

    public function sendAppointmentReminder(Appointment $appointment): bool
    {
        try {
            $patient = $appointment->getPatient();
            $doctor = $appointment->getDoctor();
            $dateTime = $appointment->getDatetime();

            $subject = 'Напоминание о приеме';
            $htmlContent = $this->twig->render('email/appointment_reminder.html.twig', [
                'appointment' => $appointment,
                'patient' => $patient,
                'doctor' => $doctor,
                'dateTime' => $dateTime,
                'appName' => $this->appName,
                'appUrl' => $this->appUrl,
            ]);

            $email = (new Email())
                ->from(new Address($this->appEmail, $this->appName))
                ->to($patient->getEmail())
                ->subject($subject)
                ->html($htmlContent);

            $this->mailer->send($email);

            return true;
        } catch (\Exception $e) {
            error_log('Ошибка отправки напоминания: ' . $e->getMessage());
            return false;
        }
    }

    public function sendInvoiceNotification(Invoice $invoice): bool
    {
        try {
            $patient = $invoice->getPatient();

            $subject = 'Новый счет на оплату';
            $htmlContent = $this->twig->render('email/invoice_notification.html.twig', [
                'invoice' => $invoice,
                'patient' => $patient,
                'appName' => $this->appName,
                'appUrl' => $this->appUrl,
            ]);

            $email = (new Email())
                ->from(new Address($this->appEmail, $this->appName))
                ->to($patient->getEmail())
                ->subject($subject)
                ->html($htmlContent);

            $this->mailer->send($email);

            return true;
        } catch (\Exception $e) {
            error_log('Ошибка отправки уведомления о счете: ' . $e->getMessage());
            return false;
        }
    }

    public function sendPrescriptionNotification(Prescription $prescription): bool
    {
        try {
            $patient = $prescription->getPatient();
            $doctor = $prescription->getDoctor();

            $subject = 'Новый рецепт';
            $htmlContent = $this->twig->render('email/prescription_notification.html.twig', [
                'prescription' => $prescription,
                'patient' => $patient,
                'doctor' => $doctor,
                'appName' => $this->appName,
                'appUrl' => $this->appUrl,
            ]);

            $email = (new Email())
                ->from(new Address($this->appEmail, $this->appName))
                ->to($patient->getEmail())
                ->subject($subject)
                ->html($htmlContent);

            $this->mailer->send($email);

            return true;
        } catch (\Exception $e) {
            error_log('Ошибка отправки уведомления о рецепте: ' . $e->getMessage());
            return false;
        }
    }

    public function sendPatientWelcome(Patient $patient, string $temporaryPassword = null): bool
    {
        try {
            $subject = 'Добро пожаловать в нашу клинику';
            $htmlContent = $this->twig->render('email/patient_welcome.html.twig', [
                'patient' => $patient,
                'temporaryPassword' => $temporaryPassword,
                'appName' => $this->appName,
                'appUrl' => $this->appUrl,
            ]);

            $email = (new Email())
                ->from(new Address($this->appEmail, $this->appName))
                ->to($patient->getEmail())
                ->subject($subject)
                ->html($htmlContent);

            $this->mailer->send($email);

            return true;
        } catch (\Exception $e) {
            error_log('Ошибка отправки приветственного письма: ' . $e->getMessage());
            return false;
        }
    }

    public function sendCustomEmail(array $recipients, string $subject, string $message): array
    {
        $results = [];

        foreach ($recipients as $recipient) {
            try {
                $email = (new Email())
                    ->from(new Address($this->appEmail, $this->appName))
                    ->to($recipient['email'])
                    ->subject($subject)
                    ->html(nl2br($message));

                $this->mailer->send($email);

                $results[$recipient['email']] = [
                    'success' => true,
                    'message' => 'Email отправлен успешно'
                ];
            } catch (\Exception $e) {
                $results[$recipient['email']] = [
                    'success' => false,
                    'message' => 'Ошибка отправки: ' . $e->getMessage()
                ];
            }
        }

        return $results;
    }

    public function sendSmsReminder(Appointment $appointment): bool
    {
        // Заглушка для SMS уведомлений
        // В реальном проекте здесь будет интеграция с SMS-сервисом
        
        $patient = $appointment->getPatient();
        $doctor = $appointment->getDoctor();
        $dateTime = $appointment->getDatetime();
        $phone = $patient->getPhone();

        if (!$phone) {
            return false;
        }

        $message = sprintf(
            'Напоминание: прием у %s %s в %s. Клиника "%s".',
            $doctor->getFirstName(),
            $doctor->getLastName(),
            $dateTime->format('d.m.Y H:i'),
            $this->appName
        );

        // Логируем отправку SMS
        error_log(sprintf('SMS отправлено на %s: %s', $phone, $message));

        // В реальном проекте:
        // $this->smsService->send($phone, $message);
        
        return true;
    }
}