<?php

namespace App\Command;

use App\Repository\DoctorRepository;
use App\Service\AppointmentService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Cache\CacheInterface;

#[AsCommand(
    name: 'app:warm-cache',
    description: 'Прогрев кэша системы',
)]
class WarmCacheCommand extends Command
{
    public function __construct(
        private CacheInterface $cache,
        private DoctorRepository $doctorRepository,
        private AppointmentService $appointmentService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setHelp('Эта команда прогревает кэш для ускорения работы системы');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Прогрев кэша системы');

        $doctors = $this->doctorRepository->findAll();
        $today = new \DateTime();
        
        $io->progressStart(count($doctors) * 7);

        foreach ($doctors as $doctor) {
            for ($i = 0; $i < 7; $i++) {
                $date = clone $today;
                $date->modify("+$i days");
                
                // Прогреваем расписание врача
                try {
                    $this->appointmentService->getDoctorSchedule($doctor, $date);
                    $this->appointmentService->getAvailableSlots($doctor, $date);
                } catch (\Exception $e) {
                    // Игнорируем ошибки для дней, когда врач не работает
                }
                
                $io->progressAdvance();
            }
        }

        $io->progressFinish();
        $io->success('Кэш успешно прогрет');

        return Command::SUCCESS;
    }
}