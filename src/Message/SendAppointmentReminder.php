<?php

namespace App\Message;

class SendAppointmentReminder
{
    private int $appointmentId;
    private string $reminderType; // email, sms, push
    private array $options;

    public function __construct(int $appointmentId, string $reminderType = 'email', array $options = [])
    {
        $this->appointmentId = $appointmentId;
        $this->reminderType = $reminderType;
        $this->options = $options;
    }

    public function getAppointmentId(): int
    {
        return $this->appointmentId;
    }

    public function getReminderType(): string
    {
        return $this->reminderType;
    }

    public function getOptions(): array
    {
        return $this->options;
    }
}