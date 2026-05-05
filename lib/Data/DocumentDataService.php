<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use OCP\ITempManager;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class DocumentDataService {
    private ITempManager $tempManager;
    
    public function __construct(ITempManager $tempManager) {
        $this->tempManager = $tempManager;
    }

    /**
     * Generates the annex template in Excel format based on the provided activities, observations and user name. 
     * The generated file is saved as a temporary file and its path is returned.
     * @param array $activities - an array of activities to be included in the template, each activity is an associative array with properties like 'day', 'start_time', 'duration_hours', 'type', etc.
     * @param array|string $observations - either a string with a single observation or an array of multiple observations to be included in the template
     * @param string|array $userName - either a string with the user's name or an array containing the user's name as its first element
     */
    public function generateAnnexTemplate(array $activities, array|string $observations = [], string|array $userName = '') {
        if (is_string($observations) && is_array($userName)) {
            $resolvedUserName = $observations;
            $resolvedObservations = $userName;
        } else {
            $resolvedUserName = is_string($userName) ? $userName : '';
            $resolvedObservations = is_array($observations) ? $observations : [];
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('TCMDD-sapt-1');
        $sheet->getRowDimension(4)->setRowHeight(40);
        $sheet->getRowDimension(7)->setRowHeight(30);
        $sheet->getRowDimension(8)->setRowHeight(25);

        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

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
        $sheet->mergeCells('E5:F5');
        $sheet->setCellValue('E5', '***LUNA***'); // to be changed
        $sheet->getStyle('E5')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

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
        $sheet->setCellValue('K9', '***'); // to be changed
        $sheet->getStyle('K9')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        // days of week
        $days = ['***Luni***', '***Marți***', '***Miercuri***', '***Joi***', '***Vineri***', '***Sâmbătă***', '***Duminică***']; // (to be changed) will be replaced with: 23 feb., 24 feb.,  
        $col = 'D';
        foreach($days as $day) {
            $sheet->setCellValue($col .'8', $day);
            $sheet->getStyle($col . '8')->getFont()->setBold(true);
            $col++;
        }

        // time slots and filling with data
        $times = ['08-09','09-10','10-11','11-12','12-13','13-14','14-15','15-16','16-17','17-18','18-19','19-20','20-21','21-22'];
        $sheet->mergeCells('A9:B22');
        $sheet->setCellValue('A9', $resolvedUserName !== '' ? $resolvedUserName : "Nume și prenume\ncadru didactic");

        $row = 9;
        foreach($times as $time) {
            $sheet->setCellValue('C' . $row, $time);
            foreach (range('D', 'J') as $c) {
                $sheet->setCellValue($c . $row, '-');
                $fontColor = ($c === 'I' || $c === 'J') ? '800080' : '0000FF';
                $sheet->getStyle($c . $row)->getFont()->getColor()->setARGB($fontColor);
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

        // fill activities
        foreach ($activities as $act) {
            $dayName = $act['day'];
            if(!isset($dayColumnMap[$dayName])) {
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

        $bgYellow = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFF00']]];
        $sheet->getStyle('L8:L23')->applyFromArray($bgYellow);

        // observations
        $sheet->setCellValue('A25', 'Observații:');
        $sheet->getStyle('A25')->getFont()->setBold(true)->getColor()->setARGB('FF0000');
        $sheet->getStyle('A25')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        $allObservations = array_merge(['Cine a fost in delegație, să NU uite să completeze.'], $resolvedObservations);
        
        $startRow = 25;
        foreach ($allObservations as $index => $observation) {
            $row = $startRow + $index;

            $sheet->setCellValue('C' . $row, ($index + 1) . '.');
            $sheet->getStyle('C' . $row)->getFont()->setBold(true)->getColor()->setARGB('FF0000');
            $sheet->getStyle('C' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->mergeCells('D' . $row . ':K' . $row);
            $sheet->setCellValue('D' . $row, $observation);
            $sheet->getStyle('D' . $row)->getFont()->setBold(true)->getColor()->setARGB('FF0000');
            $sheet->getStyle('D' . $row . ':K' . $row)->getAlignment()->setWrapText(true);
        }

        // save temp file
        $tempFile = $this->tempManager->getTemporaryFile('.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->save($tempFile);

        return $tempFile;
    }
}