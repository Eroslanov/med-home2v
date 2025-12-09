<?php

namespace App\Message;

class GenerateReport
{
    private string $reportType;
    private \DateTimeInterface $startDate;
    private \DateTimeInterface $endDate;
    private ?string $email;

    public function __construct(
        string $reportType,
        \DateTimeInterface $startDate,
        \DateTimeInterface $endDate,
        ?string $email = null
    ) {
        $this->reportType = $reportType;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->email = $email;
    }

    public function getReportType(): string
    {
        return $this->reportType;
    }

    public function getStartDate(): \DateTimeInterface
    {
        return $this->startDate;
    }

    public function getEndDate(): \DateTimeInterface
    {
        return $this->endDate;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }
}