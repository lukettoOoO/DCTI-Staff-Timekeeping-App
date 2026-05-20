<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use OCP\ITempManager;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class DocumentDataService {
    private ITempManager $tempManager;
    
    public function __construct(ITempManager $tempManager) {
        $this->tempManager = $tempManager;
    }

    /**
     * Calculates the week intervals for a given month.
     * Week 1 always starts with the monday that precedes or matches the date of 1st of the month.
     */
    private function getWeeksForMonth(int $year, int $month): array {
        $weeks = [];
        // find first day of the month
        $firstDayOfMonth = new \DateTime(sprintf('%04d-%02d-01', $year, $month));
        $lastDayOfMonth = (clone $firstDayOfMonth)->modify('last day of this month');

        $currentStart = clone $firstDayOfMonth;
        // if first day is not monday, going back to last day of monday
        $dayOfWeek = (int)$currentStart->format('N');
        if ($dayOfWeek !== 1) {
            $currentStart->modify('last monday');
        }

        $weekIndex = 0;
        // continue adding weeks as long as the monday of the current week is in the requested month (or earlier)
        while ($currentStart <= $lastDayOfMonth) {
            $weekDates = [];
            $dayIterator = clone $currentStart;
            for ($i = 0; $i < 7; $i++) {
                $weekDates[] = clone $dayIterator;
                $dayIterator->modify('+1 day');
            }
            $weeks[] = [
                'index' => $weekIndex,
                'key' => "{$year}-{$month}-{$weekIndex}", // this key matches week_key in db
                'dates' => $weekDates
            ];

            $currentStart->modify('+7 days');
            $weekIndex++;
        }

        return $weeks;

    }


    /**
     * Generates the annex template in Excel format based on the provided activities, observations and user name. 
     * The generated file is saved as a temporary file and its path is returned.
     * @param array $activities - an array of activities to be included in the template, each activity is an associative array with properties like 'day', 'start_time', 'duration_hours', 'type', etc.
     * @param array|string $observations - either a string with a single observation or an array of multiple observations to be included in the template
     * @param string|array $userName - either a string with the user's name or an array containing the user's name as its first element
     */
    public function generateAnnexTemplate(array $activities, array|string $observations = [], string|array $userName = '', ?int $month = null, ?int $year = null) {
        if (is_string($observations) && is_array($userName)) {
            $resolvedUserName = $observations;
            $resolvedObservations = $userName;
        } else {
            $resolvedUserName = is_string($userName) ? $userName : '';
            $resolvedObservations = is_array($observations) ? $observations : [];
        }

        if($month === null) {
            $month = (int)date('n');
        }
        if($year === null) {
            $year = (int)date('Y');
        }

        $weeks = $this->getWeeksForMonth($year, $month);
        $spreadsheet = new Spreadsheet();

        // iterating through each week and creating a separate sheet
        foreach ($weeks as $index => $week) {
            if($index === 0) {
                // for first week get the default created sheet
                $sheet = $spreadsheet->getActiveSheet();
            } else {
                // creating new sheets for the rest of the weeks
                $sheet = $spreadsheet->createSheet();
            }
            $sheet->setTitle('TCMDD-sapt-' . ($index + 1));

            // creating template and filling in the data for the current sheet
            $this->buildSheet($sheet, $week, $month, $year, $resolvedUserName, $resolvedObservations, $activities);
        }

        // setting the Excel file to always open with first sheet active
        $spreadsheet->setActiveSheetIndex(0);

        // save temp file
        $tempFile = $this->tempManager->getTemporaryFile('.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempFile);

        return $tempFile;
    }

    /**
     * Builds visual layout of the sheet while filling in the data. (for only one week)
     */
    private function buildSheet(Worksheet $sheet, array $week, int $month, int $year, string $userName, array $observations, array $activities) {
        $sheet->getRowDimension(4)->setRowHeight(40);
        $sheet->getRowDimension(7)->setRowHeight(30);
        $sheet->getRowDimension(8)->setRowHeight(35);

        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

        // set column widths
        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(18);
        $sheet->getColumnDimension('C')->setWidth(12);
        foreach (range('D', 'J') as $col) {
            $sheet->getColumnDimension($col)->setWidth(11);
        }
        $sheet->getColumnDimension('K')->setWidth(18);
        $sheet->getColumnDimension('L')->setWidth(16);
        $sheet->getColumnDimension('M')->setWidth(26);
        $sheet->getColumnDimension('N')->setWidth(10);

        // header
        $sheet->setCellValue('A1', 'Universitatea Politehnica Timișoara');
        $sheet->setCellValue('A2', 'Departamentul de Calculatoare si Tehnologia Informației');

        // title
        $sheet->mergeCells('C4:I4');
        $sheet->setCellValue('C4', "EVIDENȚA NUMĂRULUI DE ORE LUCRATE DE CĂTRE CADRELE DIDACTICE TITULARE\nSAU CU CONTRACT DE MUNCĂ PE DURATĂ DETERMINATĂ");
        $sheet->getStyle('C4')->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        // month
        $months = [
            1 => 'IANUARIE', 2 => 'FEBRUARIE', 3 => 'MARTIE', 4 => 'APRILIE',
            5 => 'MAI', 6 => 'IUNIE', 7 => 'IULIE', 8 => 'AUGUST',
            9 => 'SEPTEMBRIE', 10 => 'OCTOMBRIE', 11 => 'NOIEMBRIE', 12 => 'DECEMBRIE'
        ];
        $sheet->mergeCells('E5:F5');
        $sheet->setCellValue('E5', $months[$month] . ' ' . $year);
        $sheet->getStyle('E5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('E5')->getFont()->setBold(true);

        // table header
        $sheet->mergeCells('A7:B8');
        $sheet->setCellValue('A7', "Nume și prenume\ncadru didactic");
        $sheet->getStyle('A7')->getFont()->setBold(true);
        $sheet->getStyle('A7')->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->mergeCells('C7:C8');
        $sheet->setCellValue('C7', "Program\nde lucru");
        $sheet->getStyle('C7')->getFont()->setBold(true);
        $sheet->getStyle('C7')->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->mergeCells('D7:J7');
        $sheet->setCellValue('D7', 'Activități desfășurate');
        $sheet->getStyle('D7')->getFont()->setBold(true);
        $sheet->mergeCells('K7:K8');
        $sheet->setCellValue('K7', "Semnătură\ncadru didactic");
        $sheet->getStyle('K7')->getFont()->setBold(true);
        $sheet->getStyle('K7')->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->mergeCells('K9:K22');
        $sheet->getStyle('K9')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        // days of week
        $days = ['Luni', 'Marți', 'Miercuri', 'Joi', 'Vineri', 'Sâmbătă', 'Duminică'];
        $shortMonths = [1 => 'ian.', 2 => 'feb.', 3 => 'mar.', 4 => 'apr.', 5 => 'mai', 6 => 'iun.', 7 => 'iul.', 8 => 'aug.', 9 => 'sept.', 10 => 'oct.', 11 => 'nov.', 12 => 'dec.'];
        $holidays = ['01-01', '01-02', '01-06', '01-07', '01-24', '05-01', '06-01', '08-15', '11-30', '12-01', '12-25', '12-26'];
        $colLetters = ['D', 'E', 'F', 'G', 'H', 'I', 'J'];
        foreach ($week ['dates'] as $i => $dateObj) {
            $col = $colLetters[$i];
            $dayLabel = $days[$i] . "\n" . $dateObj->format('d') . ' ' . $shortMonths[(int)$dateObj->format('n')];
            $sheet->setCellValue($col . '8', $dayLabel);
            $sheet->getStyle($col . '8')->getFont()->setBold(true);
            $sheet->getStyle($col . '8')->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }        

        // time slots and filling with data
        $times = ['08-09','09-10','10-11','11-12','12-13','13-14','14-15','15-16','16-17','17-18','18-19','19-20','20-21','21-22'];
        $sheet->mergeCells('A9:B22');
        $sheet->setCellValue('A9', $userName !== '' ? $userName : "Nume și prenume\ncadru didactic");

        $row = 9;
        foreach($times as $time) {
            $sheet->setCellValue('C' . $row, $time);
            
            foreach ($week['dates'] as $i => $dateObj) {
                $col = $colLetters[$i];
                
                $isOtherMonth = (int)$dateObj->format('n') !== $month;
                $isHoliday = in_array($dateObj->format('m-d'), $holidays);
                
                if ($isHoliday) {
                    $sheet->setCellValue($col . $row, '-');
                } else {
                    $sheet->setCellValue($col . $row, '-');
                }
                
                $fontColor = ($col === 'I' || $col === 'J') ? '800080' : '0000FF';
                $sheet->getStyle($col . $row)->getFont()->getColor()->setARGB($fontColor);
            }
            $row++;
        }

        $dayColumnMap = [
            'Monday' => 'D', 'Tuesday' => 'E', 'Wednesday' => 'F', 'Thursday' => 'G', 'Friday' => 'H', 'Saturday' => 'I', 'Sunday' => 'J'
        ];

        $typeAbbreviationMap = [
            'Curs' => 'A I (C)', 'Seminar' => 'A I (S)', 'Laborator' => 'A I (L)', 'Proiect' => 'A I (P)',
            'cap. A II' => 'A II', 'cap. B' => 'B', 'cap. C' => 'C', 'Deplasare internă' => 'DI',
            'Deplasare externă' => 'DE', 'Nu se aplică' => '-', 'Concediu de odihnă' => 'CO',
            'Concediu medical' => 'CME', 'Concediu fără salariu' => 'CFS', 'Concediu creștere copil' => 'CCC',
            'Concediu de maternitate' => 'CMA', 'Absențe nemotivate' => 'ABS'
        ];

        $dailyTotals = ['D' => 0, 'E' => 0, 'F' => 0, 'G' => 0, 'H' => 0, 'I' => 0, 'J' => 0];
        $nonWorkingAbbreviations =['CO', 'CME', 'CFS', 'CCC', 'CMA', 'ABS', '-'];

        $weekActivities = array_filter($activities, function($a) use ($week) {
            return $a['week_key'] === $week['key'] || $a['week_key'] === null;
        });

        // fill activities
        foreach ($weekActivities as $act) {
            $dayName = $act['day'];
            if(!isset($dayColumnMap[$dayName])) {
                continue;
            }

            $dayIndex = array_search($dayName, array_keys($dayColumnMap));
            $dateObj = $week['dates'][$dayIndex];

            $isOtherMonth = (int)$dateObj->format('n') !== $month;
            $isHoliday = in_array($dateObj->format('m-d'), $holidays);
            if ($isOtherMonth || $isHoliday) {
                continue;
            }


            $colLetter = $dayColumnMap[$dayName];
            $time = $act['start_time'] ?? '08:00';
            $duration = (int)($act['duration_hours'] ?? 1);
            $type = $act['type'] ?? '';

            $startHour = (int)explode(':', $time)[0];
            $abbreviation = $typeAbbreviationMap[$type] ?? $type;

            for($i = 0; $i < $duration; $i++) {
                $currentHour = $startHour + $i;
                if($currentHour >= 8 && $currentHour <= 21) {
                    $targetRow = 9 + ($currentHour - 8);

                    $sheet->setCellValue($colLetter . $targetRow, $abbreviation);
                    $sheet->getStyle($colLetter . $targetRow)->getFont()->setBold(true);

                    if(!in_array($abbreviation, $nonWorkingAbbreviations)) {
                        $dailyTotals[$colLetter]++;
                    }
                }
            }
        }

        // total row (grand total)
        $sheet->mergeCells('A23:C23');
        $sheet->setCellValue('A23', 'Total ore lucrate:');
        $sheet->getStyle('A23')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('A23')->getFont()->setBold(true);

        $grandTotal = 0;
        foreach($dailyTotals as $c => $total) {
            $sheet->setCellValue($c . '23', $total);
            $sheet->getStyle($c . '23')->getFont()->setBold(true);
            $grandTotal += $total;
        }
        $sheet->setCellValue('K23', $grandTotal);
        $sheet->getStyle('K23')->getFont()->setBold(true);

        // legend
        $sheet->mergeCells('M7:N7');
        $sheet->setCellValue('M7', "Legenda");
        $sheet->getStyle('M7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('M7')->getFont()->setBold(true);

        $legend = [
            ['CURS', 'A I (C)'], ['SEMINAR', 'A I (S)'], ['LABORATOR', 'A I (L)'], ['PROIECT', 'A I (P)'],
            ['cap. A II', 'A II'], ['cap. B', 'B'], ['cap. C', 'C'], ['Deplasare internă', 'DI'],
            ['Deplasare externă', 'DE'], ['Nu se aplică', '-'], ['CONCEDIU DE ODIHNĂ', 'CO'],
            ['CONCEDIU MEDICAL', 'CME'], ['CONCEDIU FĂRĂ SALARIU', 'CFS'], ['CONCEDIU CREȘTERE COPIL', 'CCC'],
            ['CONCEDIU DE MATERNITATE', 'CMA'], ['ABSENȚE NEMOTIVATE', 'ABS']
        ];

        $sheet->mergeCells('L8:L17');
        $sheet->setCellValue('L8', "Activități\ndesfășurate în\nconformitate cu\nFișa Postului");
        $sheet->getStyle('L8')->getFont()->setBold(true);
        $sheet->mergeCells('L18:L23');
        $sheet->setCellValue('L18', "Întreruperi\nactivitate");
        $sheet->getStyle('L18')->getFont()->setBold(true);


        $r = 8;
        foreach($legend as $item) {
            $sheet->setCellValue('M' . $r, $item[0]);
            $sheet->setCellValue('N' . $r, $item[1]);
            $sheet->getStyle('M' . $r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $sheet->getStyle('N'. $r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle('N'. $r)->getFont()->setBold(true);
            $r++;
        }

        // styling
        $centerAlign = ['alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER]];
        $sheet->getStyle('A7:K23')->applyFromArray($centerAlign);
        $sheet->getStyle('L8:L23')->applyFromArray($centerAlign)->getAlignment()->setWrapText(true);

        $thinBorder = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]]];
        $sheet->getStyle('A7:K23')->applyFromArray($thinBorder);
        $sheet->getStyle('L7:N23')->applyFromArray($thinBorder);

        $bgOrange = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FCE4D6']]];
        $bgPink = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'F4CCCC']]];
        $sheet->getStyle('D9:H22')->applyFromArray($bgOrange);
        $sheet->getStyle('I9:J22')->applyFromArray($bgPink);

        $bgGray = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'E7E6E6']]];
        foreach ($week['dates'] as $i => $dateObj) {
            if ((int)$dateObj->format('n') !== $month) {
                $col = $colLetters[$i];
                $sheet->getStyle($col . '9:' . $col . '22')->applyFromArray($bgGray);
            }
        }

        $bgYellow = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFF00']]];
        $sheet->getStyle('L8:L23')->applyFromArray($bgYellow);

        // observations
        $sheet->setCellValue('A25', 'Observații:');
        $sheet->getStyle('A25')->getFont()->setBold(true)->getColor()->setARGB('FF0000');
        $sheet->getStyle('A25')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $allObservations = array_merge(['Cine a fost in delegație, să NU uite să completeze.'], array_values($observations));
        
        $startRow = 25;
        foreach ($allObservations as $index => $observation) {
            $row = $startRow + $index; // This ensures numbering starts from 1 at row 25

            $sheet->setCellValue('C' . $row, ($index + 1) . '.');
            $sheet->getStyle('C' . $row)->getFont()->setBold(true)->getColor()->setARGB('FF0000');
            $sheet->getStyle('C' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->mergeCells('D' . $row . ':K' . $row);
            $sheet->setCellValue('D' . $row, $observation);
            $sheet->getStyle('D' . $row)->getFont()->setBold(true)->getColor()->setARGB('FF0000');
            $sheet->getStyle('D' . $row . ':K' . $row)->getAlignment()->setWrapText(true);
        }
    }

    /**
     * Generates the monthly aggregated timesheet.
     */
    public function generateMonthlyTimesheetTemplate(array $activities, array $observations = [], string $userName = '', int $month = null, int $year = null, string $academicRank = '') {
        if ($month === null) $month = (int)date('n');
        if ($year === null) $year = (int)date('Y');

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Pontaj');

        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        // header
        $sheet->setCellValue('B1', 'Universitatea Politehnica Timișoara');
        $sheet->getStyle('B1')->getFont()->setBold(false);

        $sheet->setCellValue('B2', 'Departamentul Calculatoare și Tehnologia Informației');
        $sheet->getStyle('B2')->getFont()->setBold(false);
        
        $sheet->mergeCells('B4:V4');
        $sheet->setCellValue('B4', 'PONTAJUL CADRELOR DIDACTICE');
        $sheet->getStyle('B4:V4')->getFont()->setSize(9);
        $sheet->getStyle('B4:V4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $monthsRo = [
            1 => 'ianuarie', 2 => 'februarie', 3 => 'martie', 4 => 'aprilie',
            5 => 'mai', 6 => 'iunie', 7 => 'iulie', 8 => 'august',
            9 => 'septembrie', 10 => 'octombrie', 11 => 'noiembrie', 12 => 'decembrie'
        ];
        $monthName = $monthsRo[$month] ?? '';
        $dateString = $monthName . ' ' . $year;

        $sheet->mergeCells('B5:V5');
        $sheet->setCellValue('B5', $dateString);
        $sheet->getStyle('B5:V5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $firstDayOfMonthStr = sprintf('%04d-%02d-01', $year, $month);
        $lastDayOfMonthStr = date('Y-m-t', strtotime($firstDayOfMonthStr));

        // table header
        $headers = [
            'A' => 'Nr. Crt',
            'B' => "Zile / săptămâni",
            'C' => "Nume și prenume\n cadru didactic",
            'D' => "Grad didactic",
            'E' => 'ore Curs',
            'F' => 'ore Seminar',
            'G' => 'ore Lucrări',
            'H' => 'ore Proiecte',
            'I' => 'ore Îndrumare Doctoranzi',
            'J' => 'ore Consultații',
            'K' => 'ore Evaluare',
            'L' => 'ore Pregătire pentru activitatea didactică',
            'M' => 'ore Documentare pentru cercetare',
            'N' => 'ore Documentare oportunități de finanțare',
            'O' => 'ore Elaborare proiecte de cercetare',
            'P' => 'ore Execuție proiecte de cercetare',
            'Q' => 'ore Implicare neremunerată în problematica societății',
            'R' => 'ore Gestiune cooperări internaționale',
            'S' => 'Zile Delegație',
            'T' => 'ore Alte activități',
            'U' => "Observații\n( concediu medical, concediu de odihnă, plecați cu bursă, absențe nemotivate, etc. )",
            'V' => 'TOTAL ore',
            'W' => 'Ore normate'
        ];

        foreach ($headers as $col => $headerTitle) {
            $sheet->setCellValue($col . '7', $headerTitle);
            
            if ($col === 'A') {
                $sheet->getColumnDimension($col)->setWidth(9.1);
            } elseif ($col === 'B') {
                $sheet->getColumnDimension($col)->setWidth(7.33);
                $sheet->getStyle($col . '7')->getAlignment()->setTextRotation(90);
            } elseif ($col === 'C') {
                $sheet->getColumnDimension($col)->setWidth(15.55);
            } elseif ($col === 'D') {
                $sheet->getColumnDimension($col)->setWidth(6.88);
            } elseif (in_array($col, ['E', 'F', 'G', 'H'])) {
                $sheet->getColumnDimension($col)->setWidth(4.33);
                $sheet->getStyle($col . '7')->getAlignment()->setTextRotation(90);
                
                $richText = new \PhpOffice\PhpSpreadsheet\RichText\RichText();
                $richText->createTextRun('ore ')->getFont()->setBold(false);
                $boldPart = $richText->createTextRun(str_replace('ore ', '', $headerTitle));
                $boldPart->getFont()->setBold(true);
                $sheet->setCellValue($col . '7', $richText);
                continue;
            } elseif ($col === 'W') {
                $sheet->getColumnDimension($col)->setWidth(6.77);
                $sheet->setCellValue($col . '7', '');
                continue; // Skip other header styling for this column
            } elseif ($col === 'U') {
                $sheet->getColumnDimension($col)->setWidth(17.77);
            $richText = new \PhpOffice\PhpSpreadsheet\RichText\RichText();
            $boldPart = $richText->createTextRun("Observații\n");
            $boldPart->getFont()->setBold(true);
            
            $normalPart = $richText->createTextRun("( concediu medical, concediu de odihnă, plecați cu bursă, absențe nemotivate, etc. )");
            $normalPart->getFont()->setBold(false);
            
            $sheet->setCellValue($col . '7', $richText);
            continue;
            } elseif ($col === 'V') {
                $sheet->getColumnDimension($col)->setWidth(6.77);
                $sheet->getStyle($col . '7')->getFont()->setBold(true);
            } else {
                $sheet->getColumnDimension($col)->setWidth(4.33);
            }

            if (!in_array($col, ['A', 'B', 'C', 'D', 'U', 'V'])) {
                $sheet->getStyle($col . '7')->getAlignment()->setTextRotation(90);
                $parts = explode(' ', $headerTitle, 2);
                $richText = new \PhpOffice\PhpSpreadsheet\RichText\RichText();
                $richText->createTextRun($parts[0] . (isset($parts[1]) ? ' ' : ''))->getFont()->setBold(false);
                if (isset($parts[1])) {
                    $boldPart = $richText->createTextRun($parts[1]);
                    $boldPart->getFont()->setBold(true);
                }
                $sheet->setCellValue($col . '7', $richText);
            }
        }

        $sheet->getStyle('A7:W7')->getFont()->setSize(9);
        $sheet->getStyle('A7:W7')->getAlignment()
            ->setWrapText(true)
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(7)->setRowHeight(120);

        $sheet->mergeCells('B8:V8');
        $sheet->setCellValue('B8', "Perioada " . date('d.m.Y', strtotime($firstDayOfMonthStr)) . " ‒ " . date('d.m.Y', strtotime($lastDayOfMonthStr)));
        $sheet->getStyle('B8')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('B8')->getFont()->setBold(true)->setItalic(true)->setSize(9);
        $sheet->getStyle('B8:V8')->applyFromArray([
            'borders' => [
                'right' => [
                    'borderStyle' => Border::BORDER_THIN,
                ],
            ],
        ]);
        $sheet->getRowDimension(8)->setRowHeight(14);

        $colNumbers = range(0, 22);
        $colLetter = 'A';
        foreach ($colNumbers as $num) {
            $sheet->setCellValue($colLetter . '9', $num);
            $colLetter++;
        }
        $sheet->setCellValue('W9', '');
        
        $sheet->getStyle('A9:W9')->applyFromArray([
            'font' => [
                'italic' => true,
                'size' => 9
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER
            ]
        ]);
        $sheet->getRowDimension(9)->setRowHeight(14);

        // mapping activities
        $typeToColumn = [
            'Curs' => 'E',
            'Seminar' => 'F',
            'Laborator' => 'G',
            'Proiect' => 'H',

            'cap. A II' => 'T', 'cap. B' => 'T', 'cap. C' => 'T', 'Nu se aplică' => 'T'
        ];
        
        $leaveTypes = [
            'Concediu de odihnă' => 'CO',
            'Concediu medical' => 'CME',
            'Concediu fără salariu' => 'CFS',
            'Concediu creștere copil' => 'CCC',
            'Concediu de maternitate' => 'CMA',
            'Absențe nemotivate' => 'ABS'
        ];

        $delegationTypes = ['Deplasare internă', 'Deplasare externă'];

        // holidays
        $holidays = ['01-01', '01-02', '01-06', '01-07', '01-24', '05-01', '06-01', '08-15', '11-30', '12-01', '12-25', '12-26'];

        $dayColumnMap = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];


        $weeks = $this->getWeeksForMonth($year, $month);
        $currentRow = 10;
        

        $grandTotals = array_fill_keys(range('E', 'W'), 0);

        foreach ($weeks as $index => $week) {

            $validDates = array_filter($week['dates'], function($d) use ($month) {
                return (int)$d->format('n') === $month;
            });
            
            if (empty($validDates)) continue;

            $firstValid = reset($validDates);
            $lastValid = end($validDates);
            $intervalLabel = $firstValid->format('d') . '…' . $lastValid->format('d');


            $weekTotals = array_fill_keys(range('E', 'W'), 0);
            $weekLeaves = [];

            $workingDaysInWeek = 0;
            foreach ($week['dates'] as $i => $dateObj) {
                $dayOfWeek = (int)$dateObj->format('N'); // 1 for Monday, 7 for Sunday
                $isWorkingDay = $dayOfWeek >= 1 && $dayOfWeek <= 5;
                $isCurrentMonth = (int)$dateObj->format('n') === $month;
                $isHoliday = in_array($dateObj->format('m-d'), $holidays);

                if ($isWorkingDay && $isCurrentMonth && !$isHoliday) {
                    $workingDaysInWeek++;
                }
            }
            $expectedHours = $workingDaysInWeek * 8;
            $weekTotals['W'] = $expectedHours;

            $weekActivities = array_filter($activities, function($a) use ($week) {
                return $a['week_key'] === $week['key'] || $a['week_key'] === null;
            });

            foreach ($weekActivities as $act) {
                $dayName = $act['day'];
                $dayIndex = array_search($dayName, $dayColumnMap);
                if ($dayIndex === false) continue;
                
                $dateObj = $week['dates'][$dayIndex];
                
                if ((int)$dateObj->format('n') !== $month || in_array($dateObj->format('m-d'), $holidays)) {
                    continue;
                }

                $duration = (float)($act['duration_hours'] ?? 1);
                $type = $act['type'] ?? '';

                if (isset($typeToColumn[$type])) {
                    $col = $typeToColumn[$type];
                    $weekTotals[$col] += $duration;
                    $weekTotals['V'] += $duration;
                } elseif (in_array($type, $delegationTypes)) {
                    $weekTotals['S'] += ($duration / 8); 
                } elseif (isset($leaveTypes[$type])) {
                    $weekLeaves[] = $leaveTypes[$type];
                } else {
                    $weekTotals['T'] += $duration;
                    $weekTotals['V'] += $duration;
                }
            }

            $sheet->setCellValue('B' . $currentRow, $intervalLabel);
                $sheet->setCellValue('D' . $currentRow, $academicRank);

            foreach (range('E', 'T') as $col) {
                $sheet->setCellValue($col . $currentRow, $weekTotals[$col] > 0 ? $weekTotals[$col] : 0);
                $grandTotals[$col] += $weekTotals[$col];
            }
            
            $obsText = !empty($weekLeaves) ? implode(', ', array_unique($weekLeaves)) : '';
            $sheet->setCellValue('U' . $currentRow, $obsText);

            $sheet->setCellValue('V' . $currentRow, $weekTotals['V']);
            $grandTotals['V'] += $weekTotals['V'];

            $sheet->setCellValue('W' . $currentRow, $weekTotals['W']);
            $grandTotals['W'] += $weekTotals['W'];
            $sheet->getStyle('W' . $currentRow)->getFont()->setBold(true)->getColor()->setARGB('FFFF0000');
            $currentRow++;
        }

        $lastDataRow = $currentRow - 1;

        $sheet->mergeCells('A10:A' . $lastDataRow);
        $sheet->setCellValue('A10', '1');
        $sheet->getStyle('A10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->mergeCells('C10:C' . $lastDataRow);
        $sheet->setCellValue('C10', $userName);
        $sheet->getStyle('C10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->mergeCells('D10:D' . $lastDataRow);
        $sheet->setCellValue('D10', $academicRank);
        $sheet->getStyle('D10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->setCellValue('U' . $currentRow, 'TOTAL');
        $sheet->getStyle('U' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('U' . $currentRow)->getFont()->setBold(true);

        foreach (range('E', 'W') as $col) {
            if ($col !== 'U') {
                $sheet->setCellValue($col . $currentRow, $grandTotals[$col]);
                $sheet->getStyle($col . $currentRow)->getFont()->setBold(true);
            }
        }
        $sheet->getStyle('W' . $currentRow)->getFont()->getColor()->setARGB('FFFF0000');
        
        $sheet->getStyle('A10:W' . $currentRow)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A10:B' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('D10:T' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('V10:W' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        
        $sheet->getStyle('C10:C' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('D10:D' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
        $sheet->getStyle('U10:U' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);

        $thinBlackBorder = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => '000000']
                ]
            ]
        ];
        $sheet->getStyle('A7:V' . $currentRow)->applyFromArray($thinBlackBorder);
        
        $sheet->getStyle('W7:W' . $currentRow)->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_NONE,
                ]
            ]
        ]);

        $sheet->getStyle('A' . $currentRow . ':V' . $currentRow)->applyFromArray([
            'borders' => [
                'left' => ['borderStyle' => Border::BORDER_NONE],
                'right' => ['borderStyle' => Border::BORDER_NONE],
                'bottom' => ['borderStyle' => Border::BORDER_NONE],
                'vertical' => [
                    'borderStyle' => Border::BORDER_NONE,
                ],
            ]
        ]);

        $sheet->setShowGridlines(true);
        $currentRow += 2;

        $defaultObs = 'Cine a fost in DELEGATIE sa completeze (Coloana S s-au 18) si sa specifice ce tip de delegete este (interna/externa)';
        $allObservations = array_merge([$defaultObs], $observations);

        foreach ($allObservations as $index => $obs) {
            if ($index === 0) {
                $sheet->setCellValue('B' . $currentRow, 'Observații:');
                $sheet->getStyle('B' . $currentRow)->getFont()->setBold(true)->getColor()->setARGB('FFFF0000');
            }
            $sheet->setCellValue('C' . $currentRow, ($index + 1) . '.');
            $sheet->getStyle('C' . $currentRow)->getFont()->setBold(true)->getColor()->setARGB('FFFF0000');
            $sheet->getStyle('C' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

            $sheet->mergeCells('D' . $currentRow . ':T' . $currentRow);
            $sheet->setCellValue('D' . $currentRow, $obs);
            $sheet->getStyle('D' . $currentRow)->getFont()->setBold(true)->getColor()->setARGB('FFFF0000');
            $sheet->getStyle('D' . $currentRow)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $currentRow++;
        }

        $tempFile = $this->tempManager->getTemporaryFile('.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempFile);

        return $tempFile;
    }
}