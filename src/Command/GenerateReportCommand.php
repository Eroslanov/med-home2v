<?php

namespace App\Command;

use App\Message\GenerateReport;
use App\Repository\DoctorRepository;
use App\Service\ReportService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;

#[AsCommand(
    name: 'app:generate-report',
    description: 'Генерация отчетов',
)]
class GenerateReportCommand extends Command
{
    public function __construct(
        private ReportService $reportService,
        private MessageBusInterface $messageBus,
        private DoctorRepository $doctorRepository
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('type', InputArgument::REQUIRED, 'Тип отчета (daily, weekly, monthly)')
            ->addOption('async', null, InputOption::VALUE_NONE, 'Запустить асинхронно через Messenger')
            ->addOption('email', null, InputOption::VALUE_OPTIONAL, 'Email для отправки отчета')
            ->addOption('start-date', null, InputOption::VALUE_OPTIONAL, 'Дата начала периода')
            ->addOption('end-date', null, InputOption::VALUE_OPTIONAL, 'Дата окончания периода');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $type = $input->getArgument('type');
        $async = $input->getOption('async');
        $email = $input->getOption('email');
        
        $startDate = $input->getOption('start-date') 
            ? new \DateTime($input->getOption('start-date')) 
            : new \DateTime('first day of this month');
            
        $endDate = $input->getOption('end-date') 
            ? new \DateTime($input->getOption('end-date')) 
            : new \DateTime('last day of this month');
        
        $io->title("Генерация отчета: $type");
        $io->text("Период: {$startDate->format('d.m.Y')} - {$endDate->format('d.m.Y')}");
        
        if ($async) {
            $io->note('Задача отправлена в очередь обработки');
            
            $this->messageBus->dispatch(new GenerateReport(
                $type,
                $startDate,
                $endDate,
                $email
            ));
            
            $io->success('Задача успешно отправлена в очередь');
            return Command::SUCCESS;
        }
        
        $io->progressStart(3);
        
        // Генерация отчета
        $report = $this->reportService->generateAppointmentReport($startDate, $endDate);
        $io->progressAdvance();
        
        $financialReport = $this->reportService->generateFinancialReport($startDate, $endDate);
        $io->progressAdvance();
        
        $doctorStats = $this->doctorRepository->getDoctorWithMostAppointments($startDate, $endDate);
        $io->progressAdvance();
        
        $io->progressFinish();
        
        // Вывод результатов
        $io->section('Результаты отчета');
        $io->table(
            ['Показатель', 'Значение'],
            [
                ['Всего приемов', $report['total_appointments']],
                ['Завершено', array_sum(array_column($report['daily_stats'], 'completed'))],
                ['Отменено', array_sum(array_column($report['daily_stats'], 'cancelled'))],
                ['Доход', $financialReport['totals']['total'] . ' ₽'],
                ['Оплачено', $financialReport['totals']['paid'] . ' ₽'],
                ['В ожидании', $financialReport['totals']['pending'] . ' ₽'],
            ]
        );
        
        // Топ врачей
        if (!empty($doctorStats)) {
            $io->section('Топ врачей по количеству приемов');
            $tableRows = [];
            foreach ($doctorStats as $doctor) {
                $tableRows[] = [
                    $doctor['doctor_name'],
                    $doctor['specialization'],
                    $doctor['appointment_count']
                ];
            }
            $io->table(['Врач', 'Специализация', 'Приемов'], $tableRows);
        }
        
        // Генерация PDF
        if ($email) {
            $io->note("Отчет будет отправлен на email: $email");
            
            $data = [
                'appointment_report' => $report,
                'financial_report' => $financialReport,
                'doctor_stats' => $doctorStats,
                'period' => [
                    'start' => $startDate,
                    'end' => $endDate
                ]
            ];
            
            $pdfContent = $this->reportService->generatePdfReport(
                $data, 
                'report_template.php', 
                "Отчет $type"
            );
            
            // Сохранение файла
            $filename = sprintf(
                'report_%s_%s_%s.pdf',
                $type,
                $startDate->format('Ymd'),
                $endDate->format('Ymd')
            );
            
            $filepath = getcwd() . '/var/uploads/exports/' . $filename;
            file_put_contents($filepath, $pdfContent);
            
            $io->success("Отчет сохранен: $filepath");
        } else {
            $io->success('Отчет сгенерирован');
        }
        
        return Command::SUCCESS;
    }
}