<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Data;

use OCA\DCTIStaffTimekeepingApp\Util\UserIdentityHelper;
use OCP\ITempManager;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\NamedFormula;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * This class is used to generate Excel files (annex and monthly timesheet).
 * It uses the PhpSpreadsheet library to generate the Excel files.
 * It contains methods for calculating the Orthodox and Catholic Easter dates.
 * It also contains methods for calculating the working days between two dates, excluding weekends and specific holidays.
 * It is used by the `DocumentController` class to generate the annex and monthly timesheet documents.
 */
class DocumentDataService {
	private ITempManager $tempManager;

	public function __construct(ITempManager $tempManager) {
		$this->tempManager = $tempManager;
	}

	/**
	 * Safely writes user-controlled strings into a worksheet cell, neutralizing Excel formula injection
	 * and preventing PhpSpreadsheet's formula evaluator from crashing on leading '=' characters.
	 *
	 * @param Worksheet $sheet Target worksheet
	 * @param string $coord Cell coordinate (e.g. 'A9', 'D26')
	 * @param string $value Untrusted string value from request/database
	 */
	private function setSafeUserCell(Worksheet $sheet, string $coord, string $value): void {
		// strip null bytes and normalize line endings to LF for consistent Excel cell wrapping
		$clean = str_replace("\0", '', $value);
		$clean = str_replace(["\r\n", "\r"], "\n", $clean);
		// force explicit string storage so values starting with '=' are never treated as formulas
		$sheet->setCellValueExplicit($coord, $clean, DataType::TYPE_STRING);
		// mark OOXML quotePrefix when the string starts with formula triggers (=, +, -, @)
        // so spreadsheet clients treat it as literal text rather than a formula without altering the cell value
		if ($clean !== '' && preg_match('/^[\s]*[=+\-@]/u', $clean) === 1) {
			$sheet->getStyle($coord)->setQuotePrefix(true);
		}
	}

	/**
	 * Returns all active Romanian public holidays for a given year, optionally including Catholic Easter/Pentecost.
	 * Returns all active Romanian public holidays for a given year, sorted chronologically.
	 * Fixed holidays and Orthodox Easter/Pentecost are always included; Catholic Easter/Pentecost
	 * are added only when `$includeCatholicEaster` is enabled.
	 *
	 * @param int $year Target calendar year
	 * @param bool $includeCatholicEaster Whether to include Catholic Easter/Pentecost holidays
	 * @return array<string, array{
	 *   date: \DateTimeImmutable,
	 *   md: string,
	 *   name: string,
	 *   bgColor: string,
	 *   textColor: string,
	 *   isFixed: bool,
	 *   month: int,
	 *   day: int,
	 *   timestamp: int
	 * }>
	 * }> Keyed by `Y-m-d`
	 */
	private function getPublicHolidaysForYear(int $year, bool $includeCatholicEaster = false): array {
		$tz = new \DateTimeZone('Europe/Bucharest');
		$monthsRo = [
			1 => 'ianuarie', 2 => 'februarie', 3 => 'martie', 4 => 'aprilie',
			5 => 'mai', 6 => 'iunie', 7 => 'iulie', 8 => 'august',
			9 => 'septembrie', 10 => 'octombrie', 11 => 'noiembrie', 12 => 'decembrie',
		];

		$holidays = [];
		$addHoliday = static function(string $dateStr, string $name, string $bgColor, string $textColor = '0000FF', bool $isFixed = false) use (&$holidays, $monthsRo, $tz): void {
			try {
				$dt = new \DateTimeImmutable($dateStr . ' 00:00:00', $tz);
				$day = (int)$dt->format('j');
				$month = (int)$dt->format('n');
				$formattedName = "{$day} {$monthsRo[$month]}: {$name}";
				$key = $dt->format('Y-m-d');
				if (isset($holidays[$key])) {
					// combine overlapping holiday names (e.g., when Orthodox and Catholic Easter coincide)
					$holidays[$key]['name'] .= ' / ' . $name;
					$holidays[$key]['bgColor'] = $bgColor;
					$holidays[$key]['textColor'] = $textColor;
				} else {
					$holidays[$key] = [
						'date' => $dt,
						'md' => $dt->format('m-d'),
						'name' => $formattedName,
						'bgColor' => $bgColor,
						'textColor' => $textColor,
						'isFixed' => $isFixed,
						'month' => $month,
						'day' => $day,
						'timestamp' => $dt->getTimestamp(),
					];
				}
			} catch (\Throwable $e) {
			}
		};

		// fixed romanian public holidays
		// fixed romanian legal holidays (marked isFixed=true so Luna can reference =DATE(anul, m, d))
		$addHoliday("$year-01-01", 'Anul Nou', 'C9DAF8', '0000FF', true);
		$addHoliday("$year-01-02", 'A doua zi după Anul Nou', 'D9EAD3', '0000FF', true);
		$addHoliday("$year-01-06", 'Botezul Domnului - Boboteaza', 'FCE5CD', '0000FF', true);
		$addHoliday("$year-01-07", 'Soborul Sfântului Proroc Ioan Botezătorul', 'D9D2E9', '0000FF', true);
		$addHoliday("$year-01-24", 'Ziua Unirii Principatelor României', 'CFE2F3', '0000FF', true);
		$addHoliday("$year-05-01", 'Ziua Muncii', 'FFFF00', '0000FF', true);
		$addHoliday("$year-06-01", 'Ziua Copilului', 'F3F3F3', '0000FF', true);
		$addHoliday("$year-08-15", 'Adormirea Maicii Domnului', 'E06666', '0000FF', true);
		$addHoliday("$year-11-30", 'Sfântul Andrei', 'B4A7D6', '0000FF', true);
		$addHoliday("$year-12-01", 'Ziua Marii Uniri', '93C47D', '0000FF', true);
		$addHoliday("$year-12-25", 'Crăciunul', '93C47D', '0000FF', true);
		$addHoliday("$year-12-26", 'A doua zi de Crăciun', '93C47D', '0000FF', true);

		// optional Catholic Easter / Pentecost holidays
		// optional Catholic Easter / Pentecost holidays (included only when explicitly requested)
		if ($includeCatholicEaster) {
			try {
				$ce = $this->getCatholicEasterDate($year);
				$gf = (clone $ce)->modify('-2 days');
				$e2 = (clone $ce)->modify('+1 day');
				$r1 = (clone $ce)->modify('+49 days');
				$r2 = (clone $ce)->modify('+50 days');

				$addHoliday($gf->format('Y-m-d'), 'Vinerea Mare (Catolic)', '785E2F', '00FF00');
				$addHoliday($ce->format('Y-m-d'), 'Paște (Catolic)', '785E2F', '00FF00');
				$addHoliday($e2->format('Y-m-d'), 'A doua zi de Paște (Catolic)', '785E2F', '00FF00');
				$addHoliday($r1->format('Y-m-d'), 'Rusalii HU', '785E2F', '00FF00');
				$addHoliday($r2->format('Y-m-d'), 'A doua zi de Rusalii HU', '785E2F', '00FF00');
			} catch (\Throwable $e) {
			}
		}

		// Orthodox Easter / Pentecost holidays (always active)
		// Orthodox Easter / Pentecost holidays (added last so Orthodox styling takes precedence on overlap)
		try {
			$oe = $this->getOrthodoxEasterDate($year);
			$gf = (clone $oe)->modify('-2 days');
			$e2 = (clone $oe)->modify('+1 day');
			$r1 = (clone $oe)->modify('+49 days');
			$r2 = (clone $oe)->modify('+50 days');

			$addHoliday($gf->format('Y-m-d'), 'Vinerea Mare', 'F6B26B');
			$addHoliday($oe->format('Y-m-d'), 'Paște ortodox', 'F6B26B');
			$addHoliday($e2->format('Y-m-d'), 'A doua zi de Paște ortodox', 'F6B26B');
			$addHoliday($r1->format('Y-m-d'), 'Rusalii RO', 'F6B26B');
			$addHoliday($r2->format('Y-m-d'), 'A doua zi de Rusalii RO', 'F6B26B');
		} catch (\Throwable $e) {
		}

		uasort($holidays, static fn(array $a, array $b): int => $a['timestamp'] <=> $b['timestamp']);

		return $holidays;
	}

    /**
     * Calculates the weeks for a given month and year by the following rule:
     * The first week starts on the first monday of the month, and each subsequent week starts on the following monday
     * and continues until the last day of the month is included in a week.
     * The function uses the `DateTime` class to calculate the weeks and stores the results in an array of weeks.
     * @param int $year - The year for which to calculate the weeks
     * @param int $month - The month for which to calculate the weeks
     * @return array - An array of weeks, where each week is an array of dates, starting from monday and ending on sunday.
     */
    private function getWeeksForMonth(int $year, int $month): array {
        $weeks = [];
        $tz = new \DateTimeZone('Europe/Bucharest');
        // find first day of the month
        $firstDayOfMonth = new \DateTime(sprintf('%04d-%02d-01', $year, $month), $tz);
        // find last day of the month
        $lastDayOfMonth = (clone $firstDayOfMonth)->modify('last day of this month');

        $currentStart = clone $firstDayOfMonth;
        // if first day is not monday, going back to last day of monday
        if ($currentStart->format('N') != 1) { // 1-7, where 1 is monday and 7 is sunday
            $currentStart->modify('last monday');
        }

        $weekIndex = 0;
        // loop through weeks until the last day of the month is included in a week
        while ($currentStart <= $lastDayOfMonth) {
            $weekDates = [];
            // loop through days of the week
            for ($i = 0; $i < 7; $i++) {
                $weekDates[] = (clone $currentStart)->modify("+{$i} days"); // each element in the week is a `DateTime` object representing a day of the week (from monday to sunday)
            }

            $weeks[] = [
                'index' => $weekIndex, // index of the week, starting from 0
                'key' => "{$year}-{$month}-{$weekIndex}", // unique key for the week
                'dates' => $weekDates // array of `DateTime` objects representing the days of the week (from monday to sunday)
            ];

            $currentStart->modify('+7 days'); // go to next week
            $weekIndex++;
        }

        return $weeks;
    }

    /**
     * Calculates the date of Orthodox Easter Sunday for a given year.
     * It uses the Computus algorithm for the Julian calendar and converts the result to the Gregorian calendar.
     * (https://en.wikipedia.org/wiki/Date_of_Easter#Gauss'_Easter_algorithm)
     * @param int $year The year for which to calculate the Easter date
     * @return \DateTime The calculated date of Orthodox Easter Sunday
     */
    private function getOrthodoxEasterDate(int $year): \DateTime {
        // constants for the Julian calendar (M = 15, N = 6)
        $a = $year % 19; // position of the year in the 19-year lunar cycle (Golden Number)
        $b = $year % 4; // leap year cycle
        $c = $year % 7; // weekday cycle
        $d = (19 * $a + 15) % 30; // days to be added to March 21 to find the Paschal Full Moon
        $e = (2 * $b + 4 * $c + 6 * $d + 6) % 7; // days to add to the full moon to reach the next Sunday
        $f = $d + $e; // total offset in days
        
        // if the offset is small, easter is in march, otherwise it's in april
        $month = ($f <= 9) ? 3 : 4;
        $day = ($f <= 9) ? (22 + $f) : ($f - 9);
        
        // this result is in the julian calendar
        $julianDate = new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day), new \DateTimeZone('Europe/Bucharest'));
        // convert julian date to gregorian date by adding the 13 days offset (valid from 1900 to 2099)
        $julianDate->modify('+13 days');
        
        return $julianDate;
    }

    /**
     * Calculates the date of Catholic (Gregorian) Easter Sunday for a given year.
     * It uses the Meeus/Jones/Butcher algorithm for the Gregorian calendar.
     * (https://en.wikipedia.org/wiki/Date_of_Easter#Anonymous_Gregorian_algorithm)
     * @param int $year The year for which to calculate the Easter date
     * @return \DateTime The calculated date of Catholic Easter Sunday
     */
    private function getCatholicEasterDate(int $year): \DateTime {
        // Meeus/Jones/Butcher Gregorian algorithm
        $a = $year % 19;
        $b = (int)($year / 100);
        $c = $year % 100;
        $d = (int)($b / 4);
        $e = $b % 4;
        $f = (int)(($b + 8) / 25);
        $g = (int)(($b - $f + 1) / 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = (int)($c / 4);
        $k = $c % 4;
        $L = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = (int)(($a + 11 * $h + 22 * $L) / 451);
        
        // extract month and day
        $month = (int)(($h + $L - 7 * $m + 114) / 31);
        $day = (($h + $L - 7 * $m + 114) % 31) + 1;
        
        return new \DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day), new \DateTimeZone('Europe/Bucharest'));
    }

    /**
     * Calculates working days between two dates, excluding weekends and specific holidays.
     */
    private function getWorkingDays(string $start, string $end, array $holidayDates): int {
        try {
            $tz = new \DateTimeZone('Europe/Bucharest');
            $startDate = new \DateTime($start, $tz);
            $endDate = new \DateTime($end, $tz);
            $startDate->setTime(0, 0, 0);
            $endDate->setTime(0, 0, 0);
        } catch (\Exception $e) {
            return 0;
        }

        if ($startDate > $endDate) {
            return 0;
        }

        $workingDays = 0;
        while ($startDate <= $endDate) {
            $dayOfWeek = (int)$startDate->format('N');
            $dateStr = $startDate->format('Y-m-d');

            if ($dayOfWeek < 6 && !in_array($dateStr, $holidayDates, true)) {
                $workingDays++;
            }
            $startDate->modify('+1 day');
        }
        return $workingDays;
    }

    /**
     * Helper method to build "Zile Libere" sheet, which represents the public holidays and displays the official faculty leaves and number of leave days dynamically.
     * @param Worksheet $sheet - The sheet to build
     * @param int $year - The year for which to calculate the holidays
     * @param string $orthodoxEaster - The date of Orthodox Easter Sunday in the format 'Y-m-d'
     * @param string $catholicEaster - Flag/date enabling optional Catholic Easter/Pentecost holidays
     * @param array $leaves - An array of leave periods with 'start' and 'end' in 'Y-m-d' format
     */
    private function buildHolidaysSheet(Worksheet $sheet, int $year, string $orthodoxEaster, string $catholicEaster, array $leaves) {
        $daysRo = [
            1 => 'luni', 2 => 'marți', 3 => 'miercuri', 4 => 'joi',
            5 => 'vineri', 6 => 'sâmbătă', 7 => 'duminică'
        ];
        $tz = new \DateTimeZone('Europe/Bucharest');
        $includeCatholic = UserIdentityHelper::isTruthyParam($catholicEaster);

        $holidays = $this->getPublicHolidaysForYear($year, $includeCatholic);
        $holidayDatesByYear = [$year => array_keys($holidays)];

        // validate leaves strictly (require valid start/end dates with start <= end)
        // validate leave intervals strictly: require parseable dates and start <= end
        $validLeaves = [];
        foreach ($leaves as $leave) {
            if (!is_array($leave)) {
                continue;
            }
            $start = trim((string)($leave['start'] ?? ''));
            $end = trim((string)($leave['end'] ?? ''));
            if ($start === '' || $end === '') {
                continue;
            }
            try {
                $startDt = new \DateTimeImmutable($start, $tz);
                $endDt = new \DateTimeImmutable($end, $tz);
            } catch (\Throwable $e) {
                continue;
            }
            if ($startDt > $endDt) {
                continue;
            }

            // collect holidays across every year touched by the leave range (handles Dec -> Jan leaves)
            $startYear = (int)$startDt->format('Y');
            $endYear = (int)$endDt->format('Y');
            $spanHolidays = [];
            for ($y = $startYear; $y <= $endYear; $y++) {
                if (!isset($holidayDatesByYear[$y])) {
                    $holidayDatesByYear[$y] = array_keys($this->getPublicHolidaysForYear($y, $includeCatholic));
                }
                foreach ($holidayDatesByYear[$y] as $hd) {
                    $spanHolidays[] = $hd;
                }
            }

            $validLeaves[] = [
                'start' => $startDt->format('Y-m-d'),
                'end' => $endDt->format('Y-m-d'),
                'label' => $startDt->format('d.m.Y') . ' - ' . $endDt->format('d.m.Y'),
                'days' => $this->getWorkingDays($startDt->format('Y-m-d'), $endDt->format('Y-m-d'), $spanHolidays),
            ];
        }

        // formatting and styling
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(11);

        // headers setup
        $sheet->mergeCells('A2:B2');
        $sheet->setCellValue('A2', "Zile Libere $year în România:");
        $sheet->getStyle('A2:B2')->getFont()->setBold(true);
        $sheet->getStyle('A2:B2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('C2', "Concedii Cd $year");
        $sheet->getStyle('C2')->getFont()->setBold(true);
        $sheet->getStyle('C2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('D2', "Nr. Zile");
        $sheet->getStyle('D2')->getFont()->setBold(true);
        $sheet->getStyle('D2')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // column dimension styling
        $sheet->getColumnDimension('A')->setWidth(15);
        $sheet->getColumnDimension('B')->setWidth(45);
        $sheet->getColumnDimension('C')->setWidth(30);
        $sheet->getColumnDimension('D')->setWidth(15);

        $maxRows = max(count($holidays), count($validLeaves));
        $holidayKeys = array_keys($holidays);

        $thinBlackBorder = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => '000000']
                ]
            ]
        ];
        
        $leaveColors = ['CFE2F3', 'B6D7A8', 'F6B26B', 'B7B7B7', 'FFE599', 'D9D2E9', 'F4CCCC'];

        for ($i = 0; $i < $maxRows; $i++) {
            $row = $i + 4; // starting filling the holiday and leave data at row 4

            // holiday data (columns A and B only)
            if (isset($holidayKeys[$i])) {
                $dateStr = $holidayKeys[$i];
                $hol = $holidays[$dateStr];

                $dayOfWeek = (int)$hol['date']->format('N');
                $sheet->setCellValue('A' . $row, $daysRo[$dayOfWeek]);
                $sheet->setCellValue('B' . $row, $hol['name']);

                $bgColor = $hol['bgColor'];
                $textColor = $hol['textColor'];

                $sheet->getStyle("A{$row}:B{$row}")->getFont()->getColor()->setARGB('FF' . $textColor);
                $sheet->getStyle("A{$row}:B{$row}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FF' . $bgColor);
                $sheet->getStyle("A{$row}:B{$row}")->applyFromArray($thinBlackBorder);
            }

            // leave data (columns C and D only)
            if (isset($validLeaves[$i])) {
                $leaveItem = $validLeaves[$i];
                $this->setSafeUserCell($sheet, 'C' . $row, $leaveItem['label']);
                $sheet->setCellValue('D' . $row, $leaveItem['days']);

                $sheet->getStyle("C{$row}:D{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                $lColor = $leaveColors[$i % count($leaveColors)];
                $sheet->getStyle("C{$row}:D{$row}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FF' . $lColor);

                $sheet->getStyle("C{$row}:D{$row}")->applyFromArray($thinBlackBorder);
            }
        }

        // render Total row specifically on the block where leaves end
        if (count($validLeaves) > 0) {
            $totalRow = 4 + count($validLeaves);

            $sheet->setCellValue('D' . $totalRow, '=SUM(D4:D' . ($totalRow - 1) . ')');
            $sheet->getStyle('D' . $totalRow)->applyFromArray([
                'fill' => [
                    'fillType' => Fill::FILL_SOLID,
                    'startColor' => ['argb' => 'FF000000']
                ],
                'font' => [
                    'color' => ['argb' => 'FFFFFFFF'],
                    'bold' => true,
                    'size' => 16
                ],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER
                ],
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => '000000']
                    ]
                ]
            ]);
        }
    }

    /**
     * Builds "Luna" sheet with week intervals and DL dates (Duminică / Luni)
     * This sheet displays the year, month, first day of month, the date of sunday and monday of each week in the month.
     * @param Worksheet $sheet The sheet to build
     * @param array $weeks The array containing the weeks of the month
     * @param int $month The month number (1-12)
     * @param int $year The year
     */
    private function buildCustomMonthSheet(Worksheet $sheet, array $weeks, int $month, int $year): void {
        $tz = new \DateTimeZone('Europe/Bucharest');
        // default font for consistency with other sheets
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        // top metadata
        $sheet->setCellValue('A1', 'An');
        $sheet->setCellValue('B1', $year);
        $sheet->setCellValue('A2', 'Luna');
        $sheet->setCellValue('B2', $month);
        $sheet->setCellValue('A3', 'Prima zi din lună');
        $sheet->setCellValue('B3', '=DATE(anul,luna,1)');
        $sheet->getStyle('B3')->getNumberFormat()->setFormatCode('dd.mm.yyyy');

        // styles for metadata
        $sheet->getStyle('A1:A3')->getFont()->setBold(true);
        $sheet->getStyle('A1:A3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('B1:B3')->getFont()->setBold(true);
        $sheet->getStyle('B1:B2')->getFont()->setBold(false);
        $sheet->getStyle('B1:B3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('B3')->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $orangeFill = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFCE4D6']]];
        $darkerOrangeFill = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF4B084']]];
        $grayFill = ['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE7E6E6']]];
        $sheet->getStyle('B1')->applyFromArray($darkerOrangeFill);
        $sheet->getStyle('B2')->applyFromArray($darkerOrangeFill);
        $sheet->getStyle('B3')->applyFromArray($grayFill);
        $sheet->getStyle('B3')->getFont()->getColor()->setARGB('FFFF9900');
        $sheet->getStyle('B1:B3')->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['argb' => '000000'],
                ],
            ],
        ]);

        // The reference workbook keeps Sunday dates on row 6 and Monday dates
        // on row 7. Only the Monday row has a label.
        $startCol = 'B';
        $thinBorder = ['borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['argb' => '000000']]]];
        $sheet->setCellValue('A7', 'Luni');
        $sheet->setCellValue('A6', 'Duminică');
        $sheet->getStyle('A7')->getFont()->setBold(true);
        $sheet->getStyle('A7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('A6')->getFont()->setBold(true);
        $sheet->getStyle('A6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setVertical(Alignment::VERTICAL_CENTER);

        // fill DL dates (row6 = Sunday, row7 = Monday); only populated cells get styled
        $firstDayOfMonth = new \DateTime(sprintf('%04d-%02d-01', $year, $month), $tz);
        $lastDayOfMonth = (clone $firstDayOfMonth)->modify('last day of this month');

        // extracting the Sundays of the month
        $sundays = [];
        $cursor = clone $firstDayOfMonth;
        while ((int)$cursor->format('N') !== 7) {
            $cursor->modify('+1 day');
        }
        while ($cursor <= $lastDayOfMonth) {
            $sundays[] = clone $cursor;
            $cursor->modify('+7 days');
        }

        // extracting the Mondays of the month
        $mondays = [];
        $cursor = clone $firstDayOfMonth;
        while ((int)$cursor->format('N') !== 1) {
            $cursor->modify('+1 day');
        }
        while ($cursor <= $lastDayOfMonth) {
            $mondays[] = clone $cursor;
            $cursor->modify('+7 days');
        }

        // Format the date rows. Their values are written as formulas below.
        $dlColumns = min(6, max(count($sundays), count($mondays)));
        $colIndex = Coordinate::columnIndexFromString($startCol); // get the integer index of the starting column (e.g., 'B' -> 2)
        for ($i = 0; $i < $dlColumns; $i++) {
            $currentCol = Coordinate::stringFromColumnIndex($colIndex + $i); // convert the integer index back to a column letter
            $hasSunday = isset($sundays[$i]);
            $hasMonday = isset($mondays[$i]);

            if ($hasSunday) {
                $sheet->getStyle($currentCol . '6')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle($currentCol . '6')->getFont()->setBold(true)->getColor()->setARGB('FFFF9900');
                $sheet->getStyle($currentCol . '6')->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFE7E6E6'],
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => '000000'],
                        ],
                    ],
                ]);
            }

            if ($hasMonday) {
                $sheet->getStyle($currentCol . '7')->getAlignment()
                    ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                    ->setVertical(Alignment::VERTICAL_CENTER);
                $sheet->getStyle($currentCol . '7')->getFont()->setBold(true)->getColor()->setARGB('FFFF9900');
                $sheet->getStyle($currentCol . '7')->applyFromArray([
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['argb' => 'FFE7E6E6'],
                    ],
                    'borders' => [
                        'allBorders' => [
                            'borderStyle' => Border::BORDER_THIN,
                            'color' => ['argb' => '000000'],
                        ],
                    ],
                ]);
            }
        }

        // weeks list starts at row 10, matching the reference workbook and the
        // named ranges used by the Pontaj sheet.
        $row = 10;
        $weekIndex = 1;
        foreach ($weeks as $week) {
            $validDates = array_filter($week['dates'], function($d) use ($month) {
                return (int)$d->format('n') === $month;
            });
            if (empty($validDates)) continue;

            $firstValid = reset($validDates);
            $lastValid = end($validDates);
            $intervalLabel = $firstValid->format('d') . '…' . $lastValid->format('d');

            $sheet->setCellValue('A' . $row, 'Săptămâna ' . $weekIndex);
            $sheet->setCellValue('B' . $row, $intervalLabel);

            $sheet->getStyle('A' . $row)->getFont()->setBold(true);
            $sheet->getStyle('A' . $row)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);
            
            // apply thin border to column B
            $sheet->getStyle('B' . $row)->applyFromArray($thinBorder);
            // apply only right border to column A
            $sheet->getStyle('A' . $row)->applyFromArray([
                'borders' => [
                    'right' => [
                        'borderStyle' => Border::BORDER_THIN,
                        'color' => ['argb' => '000000']
                    ]
                ]
            ]);
            // make interval visually orange by default, but use gray for rows B11:B16 when they have content
            $sheet->getStyle('B' . $row)->getFont()->setBold(true);
            $sheet->getStyle('B' . $row)->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER);
            $sheet->getStyle('B' . $row)->getFont()->getColor()->setARGB('FFFF9900');
            if ($row >= 11 && $row <= 16 && $intervalLabel !== '') {
                $sheet->getStyle('B' . $row)->applyFromArray($grayFill);
            } else {
                $sheet->getStyle('B' . $row)->applyFromArray($orangeFill);
            }

            $row++; // move to next row
            $weekIndex++; // increment week index (Săptămâna 1, Săptămâna 2, ...)
        }

        // keep the original workbook formulas active instead of storing calculated dates as text
        // the values above are still used for the visual layout.
        $monthFormulas = [
            'B6' => '=IF(WEEKDAY(primazi,1)=1,primazi,primazi-WEEKDAY(primazi,1)+8)',
            'B7' => '=IFERROR(IF(MONTH(duminică1+1)=luna,duminică1+1,""),"")',
            'B10' => '=IFERROR(TEXT(DAY(primazi),"00")&"…"&TEXT(DAY(duminică1),"00"),"")',
            'B11' => '=IFERROR(TEXT(DAY(luni2),"00")&"…"&TEXT(DAY(duminică2),"00"),"")',
            'B12' => '=IFERROR(TEXT(DAY(luni3),"00")&"…"&TEXT(DAY(duminică3),"00"),"")',
            'B13' => '=IFERROR(TEXT(DAY(luni4),"00")&"…"&TEXT(DAY(duminică4),"00"),"")',
            'B14' => '=IF(luni5="","",TEXT(DAY(luni5),"00")&"…"&IF(duminică5="",TEXT(DAY(EOMONTH(primazi,0)),"00"),TEXT(DAY(duminică5),"00")))',
            'B15' => '=IF(luni6="","",TEXT(DAY(luni6),"00")&"…"&IF(duminică6="",TEXT(DAY(EOMONTH(primazi,0)),"00"),TEXT(DAY(duminică6),"00")))',
        ];
        foreach (range(3, 7) as $index) {
            $column = Coordinate::stringFromColumnIndex($index);
            $previousColumn = Coordinate::stringFromColumnIndex($index - 1);
            if (isset($sundays[$index - 2])) {
                $monthFormulas[$column . '6'] = '=IF(MONTH(' . $previousColumn . '6+7)=luna,' . $previousColumn . '6+7,"")';
            }
            if (isset($mondays[$index - 2])) {
                $monthFormulas[$column . '7'] = '=IF(MONTH(' . $previousColumn . '7+7)=luna,' . $previousColumn . '7+7,"")';
            }
        }
        foreach ($monthFormulas as $cell => $formula) {
            $sheet->setCellValue($cell, $formula);
        }
        foreach (range(3, 7) as $index) {
            $column = Coordinate::stringFromColumnIndex($index);
            if (!isset($sundays[$index - 2])) {
                $sheet->setCellValue($column . '6', null);
            }
            if (!isset($mondays[$index - 2]) && $column !== 'G') {
                $sheet->setCellValue($column . '7', null);
            }
        }
        $sheet->getStyle('B6:G7')->getNumberFormat()->setFormatCode('dd.mm.yyyy');

        // column widths and alignment
        $sheet->getColumnDimension('A')->setWidth(25);
        $sheet->getColumnDimension('B')->setWidth(14);
        foreach (range('C', 'H') as $c) $sheet->getColumnDimension($c)->setWidth(14);
        $sheet->getStyle('A1:A' . ($row))->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_RIGHT)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('B1:H' . ($row))->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
    }


    /**
     * Generates the annex template in Excel format based on the provided activities, observations and user name. 
     * The generated file is saved as a temporary file and its path is returned.
     * @param array $activities - an array of activities to be included in the template, each activity is an associative array with properties like 'day', 'start_time', 'duration_hours', 'type', etc.
     * @param array $observations - an array of multiple observations to be included in the template
     * @param string $userName - a string with the user's name
     * @param int|null $month - the month for which the template should be generated (default: current month)
     * @param int|null $year - the year for which the template should be generated (default: current year)
     * @param bool|string $catholicEaster - whether to include Catholic Easter/Pentecost holidays
     * @return string - the path to the generated temporary file
     */
    public function generateAnnexTemplate(array $activities, array $observations = [], string $userName = '', ?int $month = null, ?int $year = null, bool|string $catholicEaster = false) {
        $now = UserIdentityHelper::bucharestNow();
        if($month === null) { // setting month to current month if not specified
            $month = (int)$now->format('n');
        }
        if($year === null) { // setting year to current year if not specified
            $year = (int)$now->format('Y');
        }
        $includeCatholic = UserIdentityHelper::isTruthyParam($catholicEaster);

        // getting the weeks of the month
        $weeks = $this->getWeeksForMonth($year, $month);
        // instantiate a new spreadsheet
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
            $sheet->setTitle('TCMDD-săpt-' . ($index + 1));

            // creating template and filling in the data for the current sheet
            $this->buildSheet($sheet, $week, $month, $year, $userName, $observations, $activities, $includeCatholic);
        }

        $firstSheet = $spreadsheet->getSheet(0);
        $spreadsheet->addNamedRange(new NamedRange('upt', $firstSheet, '$A$1'));
        $spreadsheet->addNamedRange(new NamedRange('dep', $firstSheet, '$A$2'));
        $spreadsheet->addNamedRange(new NamedRange('titular', $firstSheet, '$A$9'));

        // adding formulas to the first cell of each sheet (except the first one) to reference the named ranges in the first sheet
        foreach ($spreadsheet->getWorksheetIterator() as $index => $sheet) {
            if ($index > 0) {
                $sheet->setCellValue('A1', '=upt');
                $sheet->setCellValue('A2', '=dep');
                $sheet->setCellValue('A9', '=titular');
            }
        }

        // setting the Excel file to always open with first sheet active
        $spreadsheet->setActiveSheetIndex(0);

        // save temp file
        // save temp file; disable formula pre-calculation so leading '=' user strings never crash PhpSpreadsheet
        // and force Excel/LibreOffice to recalculate all COUNTIF/SUM formulas when opened
        $tempFile = $this->tempManager->getTemporaryFile('.xlsx');
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->setForceFullCalc(true);
        $writer->save($tempFile);

        return $tempFile;
    }

    /**
     * Builds visual layout of the sheet in the annex while filling in the data. (for only one week)
     * @param Worksheet $sheet - The sheet to build
     * @param array $week - The week to build, each element of the array is a `DateTime` object representing a day of the week (from monday to sunday)
     * @param int $month - The month of the week
     * @param int $year - The year of the week
     * @param string $userName - The name of the user
     * @param array $observations - The observations of the user
     * @param array $activities - The activities of the user
     * @param bool $includeCatholic - Whether to exclude Catholic Easter/Pentecost holidays
     */
    private function buildSheet(Worksheet $sheet, array $week, int $month, int $year, string $userName, array $observations, array $activities, bool $includeCatholic = false) {
        // setting row heights
        $sheet->getRowDimension(4)->setRowHeight(40);
        $sheet->getRowDimension(7)->setRowHeight(30);
        $sheet->getRowDimension(8)->setRowHeight(35);

        // setting default style for the sheet
        $sheet->getParent()->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

        // set column widths
        $sheet->getColumnDimension('A')->setWidth(18);
        $sheet->getColumnDimension('B')->setWidth(18);
        foreach (range('C', 'I') as $c) $sheet->getColumnDimension($c)->setWidth(14);
        foreach (range('D', 'J') as $col) {
            $sheet->getColumnDimension($col)->setWidth(11);
        }
        $sheet->getColumnDimension('K')->setWidth(18);
        $sheet->getColumnDimension('L')->setWidth(16);
        $sheet->getColumnDimension('M')->setWidth(26);
        $sheet->getColumnDimension('N')->setWidth(10);

        // header
        $sheet->setCellValue('A1', 'Universitatea Politehnica Timișoara');
        $sheet->setCellValue('A2', 'Departamentul de Calculatoare și Tehnologia Informației');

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
        $sheet->getStyle('B10:B15')->applyFromArray([
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['argb' => 'FFE7E6E6'],
            ],
        ]);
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
        $holidays = array_column($this->getPublicHolidaysForYear($year, $includeCatholic), 'md');
        $colLetters = ['D', 'E', 'F', 'G', 'H', 'I', 'J']; // these are the columns which contain the headers of the days of the week (ex. 'D' for monday, ..., 'J' for sunday)
        
        // filling in the days of the week headers
        foreach ($week['dates'] as $i => $dateObj) {
            $col = $colLetters[$i];
            $dayLabel = $days[$i] . "\n" . $dateObj->format('d') . ' ' . $shortMonths[(int)$dateObj->format('n')];
            $sheet->setCellValue($col . '8', $dayLabel);
            $sheet->getStyle($col . '8')->getFont()->setBold(true);
            $sheet->getStyle($col . '8')->getAlignment()->setWrapText(true)->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }        

        // time slots and filling with data
        $times = ['08-09','09-10','10-11','11-12','12-13','13-14','14-15','15-16','16-17','17-18','18-19','19-20','20-21','21-22'];
        $sheet->mergeCells('A9:B22'); // cell where the name of the staff is going to be written
        $this->setSafeUserCell($sheet, 'A9', $userName !== '' ? $userName : "Nume și prenume\ncadru didactic");

        $row = 9;
        foreach($times as $time) {
            $sheet->setCellValue('C' . $row, $time);
            
            // initialize with "-" the time slots
            foreach ($week['dates'] as $i => $dateObj) {
                $col = $colLetters[$i];
                $sheet->setCellValue($col . $row, '-');
                
                $fontColor = ($col === 'I' || $col === 'J') ? '800080' : '0000FF'; // red for weekends, yellow for weekdays
                $sheet->getStyle($col . $row)->getFont()->getColor()->setARGB($fontColor);
            }
            $row++;
        }

        $dayColumnMap = [
            'Monday' => 'D', 'Tuesday' => 'E', 'Wednesday' => 'F', 'Thursday' => 'G', 'Friday' => 'H', 'Saturday' => 'I', 'Sunday' => 'J'
        ];

        $typeAbbreviationMap = [
            'Curs' => 'A I (C)', 'Seminar' => 'A I (S)', 'Laborator' => 'A I (L)', 'Proiect' => 'A I (P)',
            'Îndrumare doctoranzi' => 'A II', 'Consultații' => 'A II', 'Evaluare' => 'A II', 'Pregătire pentru activitatea didactică' => 'A II',
            'Documentare pentru cercetare' => 'B', 'Documentare oportunități de finanțare proiecte' => 'B', 'Elaborare de cercetare' => 'B', 'Proiecte de cercetare' => 'B',
            'Implicare neremunerată în problematica societății' => 'C', 'Gestiune cooperări internaționale' => 'C', 'Alte activități' => 'C',
            'cap. A II' => 'A II', 'cap. B' => 'B', 'cap. C' => 'C', 'Deplasare internă' => 'DI',
            'Deplasare externă' => 'DE', 'Nu se aplică' => '-', 'Concediu de odihnă' => 'CO',
            'Concediu medical' => 'CME', 'Concediu fără salariu' => 'CFS', 'Concediu creștere copil' => 'CCC',
            'Concediu de maternitate' => 'CMA', 'Absențe nemotivate' => 'ABS'
        ];

        $dailyTotals = ['D' => 0, 'E' => 0, 'F' => 0, 'G' => 0, 'H' => 0, 'I' => 0, 'J' => 0]; // each day of the week (ex. 'D' for monday, ..., 'J' for sunday)
        $nonWorkingAbbreviations =['CO', 'CME', 'CFS', 'CCC', 'CMA', 'ABS', '-']; // the hours for these will not be counted

        $weekActivities = array_filter($activities, function($a) use ($week) {
            return $a['week_key'] === $week['key'];
        });

        // Identify delegation days in the current week (only valid days in the current month, not holidays)
        // A delegation day overrides any other activities on that day.
        $delegationTypes = ['Deplasare internă', 'Deplasare externă'];
        $delegationDays = [];
        foreach ($weekActivities as $act) {
            $dayName = $act['day'] ?? '';
            $type = $act['type'] ?? '';
            if (in_array($type, $delegationTypes)) {
                if (isset($dayColumnMap[$dayName])) {
                    $dayIndex = array_search($dayName, array_keys($dayColumnMap));
                    $dateObj = $week['dates'][$dayIndex];
                    $isOtherMonth = (int)$dateObj->format('n') !== $month;
                    $isHoliday = in_array($dateObj->format('m-d'), $holidays);
                    if (!$isOtherMonth && !$isHoliday) {
                        $abbr = ($type === 'Deplasare externă') ? 'DE' : 'DI';
                        if (!isset($delegationDays[$dayName]) || $abbr === 'DE') {
                            $delegationDays[$dayName] = $abbr;
                        }
                    }
                }
            }
        }

        // fill activities
        foreach ($weekActivities as $act) {
            $dayName = $act['day'];
            if(!isset($dayColumnMap[$dayName])) {
                continue; // if not a valid name of day, skip
            }

            // If day is a delegation day, skip regular activity processing (delegation overrides the entire day)
            if (isset($delegationDays[$dayName])) {
                continue;
            }

            $dayIndex = array_search($dayName, array_keys($dayColumnMap)); // returns the index of the day of the week (0-6)
            $dateObj = $week['dates'][$dayIndex]; // returns the date of the day of the week

            $isOtherMonth = (int)$dateObj->format('n') !== $month; // if the month is not the same as the one in the method parameter, skip
            $isHoliday = in_array($dateObj->format('m-d'), $holidays); // if the day is a holiday, skip
            if ($isOtherMonth || $isHoliday) {
                continue; // if it's another month or a holiday, skip
            }

            $colLetter = $dayColumnMap[$dayName]; // returns the column letter for the day of the week
            $time = $act['start_time'] ?? '08:00'; // returns the start time of the activity
            $duration = (int)($act['duration_hours'] ?? 1); // returns the duration of the activity in hours
            $type = $act['type'] ?? ''; // returns the type of the activity

            $startHour = (int)explode(':', $time)[0]; // returns the start hour of the activity
            $abbreviation = $typeAbbreviationMap[$type] ?? $type; // returns the abbreviation of the activity type

            // injecting the activities in the cells
            // iterate over each hour in the activity
            for($i = 0; $i < $duration; $i++) {
                $currentHour = $startHour + $i; // calculates the current hour of the activity
                // if the current hour is within the working hours of the timekeeping annex and calendar (08:00 - 21:00)
                if($currentHour >= 8 && $currentHour <= 21) {
                    $targetRow = 9 + ($currentHour - 8); // calculates the target row for the current hour, where it should be in the annex table

                    // injects the abbreviation safely in the appropriate cell
                    if ($abbreviation === '-') {
                        $sheet->setCellValue($colLetter . $targetRow, '-');
                    } else {
                        $this->setSafeUserCell($sheet, $colLetter . $targetRow, (string)$abbreviation);
                    }
                    $sheet->getStyle($colLetter . $targetRow)->getFont()->setBold(true);
                    
                    // if the activity is not a non-working activity, it adds the duration to the daily total for that day of the week (if it's within the working hours)
                    if(!in_array($abbreviation, $nonWorkingAbbreviations)) {
                        $dailyTotals[$colLetter]++;
                    }
                }
            }
        }

        // Inject 8-hour block for delegation days (08:00 - 16:00, rows 9 to 16)
        foreach ($delegationDays as $dayName => $abbr) {
            $colLetter = $dayColumnMap[$dayName];
            for ($targetRow = 9; $targetRow <= 16; $targetRow++) {
                $sheet->setCellValue($colLetter . $targetRow, $abbr);
                $sheet->getStyle($colLetter . $targetRow)->getFont()->setBold(true);
            }
            for ($targetRow = 17; $targetRow <= 22; $targetRow++) {
                $sheet->setCellValue($colLetter . $targetRow, '-');
            }
            $dailyTotals[$colLetter] = 8;
        }

        // total row (grand total)
        $sheet->mergeCells('A23:C23');
        $sheet->setCellValue('A23', 'Total ore lucrate:');
        $sheet->getStyle('A23')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('A23')->getFont()->setBold(true);

        foreach (range('D', 'J') as $c) {
            $sheet->setCellValue(
                $c . '23',
                '=COUNTIF(' . $c . '9:' . $c . '22, "A I*")+COUNTIF(' . $c . '9:' . $c . '22, "B")+COUNTIF(' . $c . '9:' . $c . '22, "C")+COUNTIF(' . $c . '9:' . $c . '22, "D*")'
            );
            $sheet->getStyle($c . '23')->getFont()->setBold(true);
        }
        $sheet->setCellValue('K23', '=SUM(D23:J23)');
        $sheet->getStyle('K23')->getFont()->setBold(true);

        // legend
        $sheet->mergeCells('M7:N7');
        $sheet->setCellValue('M7', "Legenda");
        $sheet->getStyle('M7')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('M7')->getFont()->setBold(true);

        $legend = [
            ['CURS', 'A I (C)'], ['SEMINAR', 'A I (S)'], ['LABORATOR', 'A I (L)'], ['PROIECT', 'A I (P)'],
            ['ACTIVITĂȚI CAP. A II', 'A II'], ['ACTIVITĂȚI CAP. B', 'B'], ['ACTIVITĂȚI CAP. C', 'C'], ['Deplasare internă', 'DI'],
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

        $allObservations = array_merge(['Cine a fost în delegație, să NU uite să completeze.'], array_values($observations));
        
        $startRow = 25;
        foreach ($allObservations as $index => $observation) {
            $row = $startRow + $index; // this ensures numbering starts from 1 at row 25

            $sheet->setCellValue('C' . $row, ($index + 1) . '.');
            $sheet->getStyle('C' . $row)->getFont()->setBold(true)->getColor()->setARGB('FF0000');
            $sheet->getStyle('C' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $sheet->mergeCells('D' . $row . ':K' . $row);
            $this->setSafeUserCell($sheet, 'D' . $row, (string)$observation);
            $sheet->getStyle('D' . $row)->getFont()->setBold(true)->getColor()->setARGB('FF0000');
            $sheet->getStyle('D' . $row . ':K' . $row)->getAlignment()->setWrapText(true);
        }
    }

    /**
     * Generates the monthly aggregated timesheet.
     * @param array $activities - Array of activities to be included in the timesheet
     * @param array $observations - Array of observations to be included in the timesheet
     * @param string $userName - Name of the user
     * @param int $month - Month of the timesheet
     * @param int $year - Year of the timesheet
     * @param string $academicRank - Academic rank of the user
     * @param string $crtNumber - Number of the timesheet
     * @param string $orthodoxEaster - Date of the Orthodox Easter
     * @param string $catholicEaster - Flag/date enabling optional Catholic Easter/Pentecost holidays
     * @param array $leaves - Array of leaves to be included in the timesheet
     * @return string|null - Path to the generated timesheet
     */
    public function generateMonthlyTimesheetTemplate(array $activities, array $observations = [], string $userName = '', ?int $month = null, ?int $year = null, string $academicRank = '', string $crtNumber = '1', string $orthodoxEaster = '', string $catholicEaster = '', array $leaves = []) {
        $now = UserIdentityHelper::bucharestNow();
        if ($month === null) $month = (int)$now->format('n');
        if ($year === null) $year = (int)$now->format('Y');
        $includeCatholic = UserIdentityHelper::isTruthyParam($catholicEaster);

        $spreadsheet = new Spreadsheet();
        
        // main sheet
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

        $tz = new \DateTimeZone('Europe/Bucharest');
        $firstDayObj = new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $tz);
        $lastDayObj = $firstDayObj->modify('last day of this month');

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

        // filling in the table column headers + formatting and styling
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
                continue; // skip other header styling for this column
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

        // more table header formatting
        $sheet->getStyle('A7:W7')->getFont()->setSize(9);
        $sheet->getStyle('A7:W7')->getAlignment()
            ->setWrapText(true)
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getRowDimension(7)->setRowHeight(120);

        // setting the period of the month and filling it in the row under the table column headers + formatting
        $sheet->mergeCells('B8:V8');
        $sheet->setCellValue('B8', "Perioada " . $firstDayObj->format('d.m.Y') . " ‒ " . $lastDayObj->format('d.m.Y'));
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

        // setting the numbers 0 - 22 under the table column headers + formatting and styling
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
            'Îndrumare doctoranzi' => 'I',
            'Consultații' => 'J',
            'Evaluare' => 'K',
            'Pregătire pentru activitatea didactică' => 'L',
            'Documentare pentru cercetare' => 'M',
            'Documentare oportunități de finanțare proiecte' => 'N',
            'Elaborare de cercetare' => 'O',
            'Proiecte de cercetare' => 'P',
            'Implicare neremunerată în problematica societății' => 'Q',
            'Gestiune cooperări internaționale' => 'R',
            'Alte activități' => 'T',

            'cap. A II' => 'T', 'cap. B' => 'T', 'cap. C' => 'T'
        ];
        
        $leaveTypes = [
            'Nu se aplică' => 'nu se aplică',
            'Concediu de odihnă' => 'concediu de odihnă',
            'Concediu medical' => 'concediu medical',
            'Concediu fără salariu' => 'concediu fără salariu',
            'Concediu creștere copil' => 'concediu creștere copil',
            'Concediu de maternitate' => 'concediu de maternitate',
            'Absențe nemotivate' => 'absențe nemotivate'
        ];

        $delegationTypes = ['Deplasare internă', 'Deplasare externă'];

        $holidays = array_column($this->getPublicHolidaysForYear($year, $includeCatholic), 'md');

        $dayColumnMap = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

        $weeks = $this->getWeeksForMonth($year, $month);
        $currentRow = 10;
        
        $grandTotals = array_fill_keys(range('E', 'W'), 0);

        foreach ($weeks as $index => $week) {

            // filter out dates that are not in the current month (only days of the week of the current month must be included in the current week row header)
            $validDates = array_filter($week['dates'], function($d) use ($month) {
                return (int)$d->format('n') === $month;
            });
            
            // if no dates of the current week are in the current month, skip to the next week
            if (empty($validDates)) continue;

            $firstValid = reset($validDates); // gets the first valid date of the week that is in the current month
            $lastValid = end($validDates); // gets the last valid date of the week that is in the current month
            
            // sets the interval label for the current week
            $intervalLabel = $firstValid->format('d') . '…' . $lastValid->format('d');

            $weekTotals = array_fill_keys(range('E', 'W'), 0);
            $weekLeaves = [];

            // calculate the number of working days in the current week, for the current month, excluding holidays
            $workingDaysInWeek = 0;
            foreach ($week['dates'] as $i => $dateObj) {
                $dayOfWeek = (int)$dateObj->format('N'); // 1 for monday, 7 for sunday
                $isWorkingDay = $dayOfWeek >= 1 && $dayOfWeek <= 5;
                $isCurrentMonth = (int)$dateObj->format('n') === $month;
                $isHoliday = in_array($dateObj->format('m-d'), $holidays);

                // if the current day is a working day, in the current month and not a holiday, increment the number of working days in the current week
                if ($isWorkingDay && $isCurrentMonth && !$isHoliday) {
                    $workingDaysInWeek++;
                }
            }
            // set the expected hours for the current week
            $expectedHours = $workingDaysInWeek * 8;
            $weekTotals['W'] = $expectedHours;

            // filter activities that match their week_key assigned to them to the current week key that the sheet in the annex is generated for
            $weekActivities = array_filter($activities, function($a) use ($week) {
                return $a['week_key'] === $week['key'];
            });

            // Identify delegation days in the current week (only valid days in the current month, not holidays)
            // A delegation day overrides any other activities on that day.
            $delegationDaysInWeek = [];
            foreach ($weekActivities as $act) {
                $dayName = $act['day'] ?? '';
                $type = $act['type'] ?? '';
                if (in_array($type, $delegationTypes)) {
                    $dayIndex = array_search($dayName, $dayColumnMap);
                    if ($dayIndex !== false) {
                        $dateObj = $week['dates'][$dayIndex];
                        if ((int)$dateObj->format('n') === $month && !in_array($dateObj->format('m-d'), $holidays)) {
                            $delNote = strtolower($type);
                            if (!isset($delegationDaysInWeek[$dayName]) || $type === 'Deplasare externă') {
                                $delegationDaysInWeek[$dayName] = $delNote;
                            }
                        }
                    }
                }
            }

            // iterate through each activity in the current week
            foreach ($weekActivities as $act) {
                $dayName = $act['day'] ?? '';
                // If this day is a delegation day, skip regular activity processing (delegation overrides the entire day)
                if (isset($delegationDaysInWeek[$dayName])) {
                    continue;
                }

                $dayIndex = array_search($dayName, $dayColumnMap); // get the index of the day of the week in the `dayColumnMap` array
                if ($dayIndex === false) continue; // if day is not valid, skip
                
                $dateObj = $week['dates'][$dayIndex]; // get the date object for the current day of the week
                
                // if not in current month or is holiday, skip 
                if ((int)$dateObj->format('n') !== $month || in_array($dateObj->format('m-d'), $holidays)) {
                    continue;
                }

                $duration = (float)($act['duration_hours'] ?? 1);
                $type = $act['type'] ?? '';

                if (isset($typeToColumn[$type])) { // if the current activity type is found in the `typeToColumn` abbreviation array
                    $col = $typeToColumn[$type]; // get the column letter for the current activity type
                    $weekTotals[$col] += $duration; // add the duration to the total hours for the current column
                    $weekTotals['V'] += $duration; // add the duration to the total hours for the current week
                } elseif (isset($leaveTypes[$type])) { // if the current activity type is found in the `leaveTypes` array
                    $weekLeaves[] = $leaveTypes[$type]; // add the leave type to the `weekLeaves` array
                } else { // if the current activity type is not found in any of the above arrays (other activites => 'ore Alte Activitati')
                    $weekTotals['T'] += $duration; // add the duration to the total hours for the current column
                    $weekTotals['V'] += $duration; // add the duration to the total hours for the current week
                }
            }

            // Apply delegation days for the current week:
            // 1 day in Column S ("Zile Delegație"), 8 hours in Column V ("TOTAL ore"), and note in Column U ("Observații")
            $delegationDayCount = count($delegationDaysInWeek);
            if ($delegationDayCount > 0) {
                $weekTotals['S'] += $delegationDayCount;
                $weekTotals['V'] += $delegationDayCount * 8;
                foreach ($delegationDaysInWeek as $delNote) {
                    $weekLeaves[] = $delNote;
                }
            }

            $sheet->setCellValue('B' . $currentRow, $intervalLabel);
            $this->setSafeUserCell($sheet, 'D' . $currentRow, $academicRank);

            // fill in the hours
            foreach (range('E', 'T') as $col) {
                $sheet->setCellValue($col . $currentRow, $weekTotals[$col] > 0 ? $weekTotals[$col] : 0);
                $grandTotals[$col] += $weekTotals[$col]; // add the hours to the grand totals
            }
            
            // observations for non-working hours (leaves, etc.)
            $obsText = !empty($weekLeaves) ? implode(', ', array_unique($weekLeaves)) : '';
            $this->setSafeUserCell($sheet, 'U' . $currentRow, $obsText);

            // Keep the weekly total as an Excel formula so edits to E:T or S
            // are reflected immediately in the downloaded workbook.
            $sheet->setCellValue(
                'V' . $currentRow,
                '=SUM(E' . $currentRow . ':R' . $currentRow . ',T' . $currentRow . ',8*S' . $currentRow . ')'
            );
            $grandTotals['V'] += $weekTotals['V'];

            $grandTotals['W'] += $weekTotals['W'];
            $sheet->getStyle('W' . $currentRow)->getFont()->setBold(true)->getColor()->setARGB('FFFF0000');
            $currentRow++;
        }

        $lastDataRow = $currentRow - 1;

        // more formatting and injecting the crt. number, user name, academic rank, grand totals, etc.
        $sheet->mergeCells('A10:A' . $lastDataRow);
        $trimmedCrt = trim($crtNumber);
        if ($trimmedCrt !== '' && preg_match('/^\d+$/', $trimmedCrt) === 1) {
            $sheet->setCellValueExplicit('A10', (int)$trimmedCrt, DataType::TYPE_NUMERIC);
        } else {
            $this->setSafeUserCell($sheet, 'A10', $crtNumber);
        }
        $sheet->getStyle('A10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->mergeCells('C10:C' . $lastDataRow);
        $this->setSafeUserCell($sheet, 'C10', $userName);
        $sheet->getStyle('C10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->mergeCells('D10:D' . $lastDataRow);
        $this->setSafeUserCell($sheet, 'D10', $academicRank);
        $sheet->getStyle('D10')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

        $sheet->setCellValue('U' . $currentRow, 'TOTAL');
        $sheet->getStyle('U' . $currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT)->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->getStyle('U' . $currentRow)->getFont()->setBold(true);

        foreach (range('E', 'W') as $col) {
            if ($col !== 'U') {
                $sheet->setCellValue(
                    $col . $currentRow,
                    '=SUM(' . $col . '10:' . $col . $lastDataRow . ')'
                );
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

        // general observations
        $defaultObs = 'Cine a fost în DELEGAȚIE să completeze (Coloana S sau 18) și să specifice ce tip de delegație este (internă/externă)';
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
            $this->setSafeUserCell($sheet, 'D' . $currentRow, (string)$obs);
            $sheet->getStyle('D' . $currentRow)->getFont()->setBold(true)->getColor()->setARGB('FFFF0000');
            $sheet->getStyle('D' . $currentRow)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $currentRow++;
        }

        // add "Luna" sheet (intervals + DL dates)
        $lunaSheet = $spreadsheet->createSheet();
        $lunaSheet->setTitle('Luna');
        $this->buildCustomMonthSheet($lunaSheet, $weeks, $month, $year);

        // add "Zile Libere" sheet (holidays + leaves)
        $holidaysSheet = $spreadsheet->createSheet();
        $holidaysSheet->setTitle('Zile_libere+CO');
        $this->buildHolidaysSheet($holidaysSheet, $year, $orthodoxEaster, $includeCatholic ? '1' : '', $leaves);

        // recreate the workbook's global names so formulas remain portable and continue to recalculate when users change the month or year
        $spreadsheet->addNamedRange(new NamedRange('anul', $lunaSheet, '$B$1'));
        $spreadsheet->addNamedRange(new NamedRange('luna', $lunaSheet, '$B$2'));
        $spreadsheet->addNamedRange(new NamedRange('primazi', $lunaSheet, '$B$3'));

        // define `sarbatori` as a workbook-level NamedFormula array constant of Excel serial dates
        // so NETWORKDAYS(..., sarbatori) deducts active public holidays without adding extra cells to `Luna`
        $holidaySerials = [];
        foreach ($this->getPublicHolidaysForYear($year, $includeCatholic) as $hol) {
            $dt = $hol['date'];
            $holidaySerials[] = (string)(int)Date::formattedPHPToExcel(
                (int)$dt->format('Y'),
                (int)$dt->format('n'),
                (int)$dt->format('j')
            );
        }
        $spreadsheet->addNamedFormula(
            new NamedFormula('sarbatori', null, '{' . implode(',', $holidaySerials) . '}')
        );
        foreach (range(1, 5) as $index) {
            $spreadsheet->addNamedRange(new NamedRange('duminică' . $index, $lunaSheet, '$' . chr(65 + $index) . '$6'));
            $spreadsheet->addNamedRange(new NamedRange('luni' . ($index + 1), $lunaSheet, '$' . chr(65 + $index) . '$7'));
        }
        $spreadsheet->addNamedRange(new NamedRange('duminică6', $lunaSheet, '$G$6'));
        $spreadsheet->addNamedRange(new NamedRange('săptămâna1', $lunaSheet, '$B$10'));
        foreach (range(2, 6) as $index) {
            $spreadsheet->addNamedRange(new NamedRange('săptămâna' . $index, $lunaSheet, '$B$' . (9 + $index)));
        }

        $pontajFormulas = [
            'B5' => '=primazi',
            'B8' => '="Perioada "&TEXT(primazi,"dd.mm.yyyy")&" ‒ "&TEXT(EOMONTH(primazi,0),"dd.mm.yyyy")',
        ];
        $weekRows = 0;
        foreach ($weeks as $week) {
            if (array_filter($week['dates'], static function ($date) use ($month): bool {
                return (int)$date->format('n') === $month;
            }) !== []) {
                $weekRows++;
            }
        }
        for ($weekNumber = 1; $weekNumber <= $weekRows; $weekNumber++) {
            $pontajFormulas['B' . (9 + $weekNumber)] = '=săptămâna' . $weekNumber;
        }
        foreach ($pontajFormulas as $cell => $formula) {
            $sheet->setCellValue($cell, $formula);
        }
        // populate Column W ("Ore normate") once using sequential row indices and NETWORKDAYS(..., sarbatori)
        $validWeekRow = 10;
        foreach ($weeks as $weekIndex => $week) {
            $validDates = array_values(array_filter($week['dates'], static function ($date) use ($month) {
                return (int)$date->format('n') === $month;
            }));
            if ($validDates === [] || $validWeekRow > 15) {
                continue;
            }

            $start = $validWeekRow === 10 ? 'primazi' : 'luni' . ($weekIndex + 1);
            $endsOnSunday = (int)end($validDates)->format('N') === 7;
            $end = $endsOnSunday ? 'duminică' . ($weekIndex + 1) : 'EOMONTH(primazi,0)';
            $sheet->setCellValue('W' . $validWeekRow, '=NETWORKDAYS(' . $start . ',' . $end . ',sarbatori)*8');
            $validWeekRow++;
        }
        $sheet->getStyle('B5')->getNumberFormat()->setFormatCode('[$-ro-RO]mmmm yyyy');

        $spreadsheet->setActiveSheetIndex(0);

        $tempFile = $this->tempManager->getTemporaryFile('.xlsx');
        $writer = new Xlsx($spreadsheet);
        // php will not calculate formulas, but Excel will recalculate them when the user opens the file
        $writer->setPreCalculateFormulas(false);
        $writer->setForceFullCalc(true);
        $writer->save($tempFile);

        return $tempFile;
    }
}