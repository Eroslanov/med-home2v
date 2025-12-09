<?php

namespace App\Exception;

class AppointmentConflictException extends \RuntimeException
{
    public function __construct(string $message = 'Конфликт времени приема', int $code = 409)
    {
        parent::__construct($message, $code);
    }
}