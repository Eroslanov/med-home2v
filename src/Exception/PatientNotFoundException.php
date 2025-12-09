<?php

namespace App\Exception;

class PatientNotFoundException extends \RuntimeException
{
    public function __construct(string $message = 'Пациент не найден', int $code = 404)
    {
        parent::__construct($message, $code);
    }
}