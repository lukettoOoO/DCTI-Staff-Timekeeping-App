<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Tests\Unit\Data;

use OCA\DCTIStaffTimekeepingApp\Data\DocumentDataService;
use OCP\ITempManager;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for DocumentDataService covering Excel formula-injection neutralization,
 * Orthodox vs. optional Catholic Easter/Pentecost holidays, NETWORKDAYS formula generation,
 * and strict leave interval working-day calculation.
 */
final class DocumentDataServiceTest extends TestCase {
	/** @var string[] */
	private array $tempFiles = [];

	protected function tearDown(): void {
		foreach ($this->tempFiles as $path) {
			if (is_file($path)) {
				@unlink($path);
			}
		}
		$this->tempFiles = [];
		parent::tearDown();
	}

	private function createService(): DocumentDataService {
		$tempManager = $this->createStub(ITempManager::class);
		$tempManager->method('getTemporaryFile')->willReturnCallback(
			function (string $postFix = ''): string {
				$base = tempnam(sys_get_temp_dir(), 'dcti_test_');
				$this->assertIsString($base);
				$path = $base . $postFix;
				if ($postFix !== '') {
					@rename($base, $path);
				}
				$this->tempFiles[] = $path;
				return $path;
			}
		);

		return new DocumentDataService($tempManager);
	}

	public function testFormulaInjectionIsNeutralizedInAnnexAndMonthlyWorkbooks(): void {
		$service = $this->createService();

		$evilName = "=CMD|' /C calc'!A0";
		$evilRank = '+SUM(A1:A10)';
		$evilCrt = '@IMPORTXML(A1,B1)';
		$evilObservation = "  -1+2+cmd|' /C calc'!A0";

		$annexPath = $service->generateAnnexTemplate(
			[],
			[$evilObservation],
			$evilName,
			4,
			2026,
			false
		);
		$this->assertFileExists($annexPath);

		$reader = new Xlsx();
		$annexSpreadsheet = $reader->load($annexPath);
		$firstSheet = $annexSpreadsheet->getSheet(0);

		$nameCell = $firstSheet->getCell('A9');
		$this->assertSame(DataType::TYPE_STRING, $nameCell->getDataType());
		$this->assertSame($evilName, $nameCell->getValue());
		$this->assertTrue($firstSheet->getStyle('A9')->getQuotePrefix());

		$obsCell = $firstSheet->getCell('D26');
		$this->assertSame(DataType::TYPE_STRING, $obsCell->getDataType());
		$this->assertSame($evilObservation, $obsCell->getValue());
		$this->assertTrue($firstSheet->getStyle('D26')->getQuotePrefix());

		// Real Annex formulas (week sheet summary/references) remain valid formulas
		$secondSheet = $annexSpreadsheet->getSheet(1);
		$this->assertSame(DataType::TYPE_FORMULA, $secondSheet->getCell('A1')->getDataType());
		$annexSpreadsheet->disconnectWorksheets();

		$monthlyPath = $service->generateMonthlyTimesheetTemplate(
			[],
			[$evilObservation],
			$evilName,
			4,
			2026,
			$evilRank,
			$evilCrt,
			'',
			'',
			[]
		);
		$this->assertNotNull($monthlyPath);
		$this->assertFileExists($monthlyPath);

		$monthlySpreadsheet = $reader->load($monthlyPath);
		$pontajSheet = $monthlySpreadsheet->getSheetByName('Pontaj');
		$this->assertNotNull($pontajSheet);

		foreach (['A10' => $evilCrt, 'C10' => $evilName, 'D10' => $evilRank] as $coord => $expected) {
			$cell = $pontajSheet->getCell($coord);
			$this->assertSame(DataType::TYPE_STRING, $cell->getDataType(), "Expected string cell at {$coord}");
			$this->assertSame($expected, $cell->getValue(), "Expected uncorrupted value at {$coord}");
			$this->assertTrue($pontajSheet->getStyle($coord)->getQuotePrefix(), "Expected quotePrefix at {$coord}");
		}

		// Column W ("Ore normate") must keep its NETWORKDAYS(..., sarbatori) formula intact
		$normedCell = $pontajSheet->getCell('W10');
		$this->assertSame(DataType::TYPE_FORMULA, $normedCell->getDataType());
		$this->assertStringContainsString('NETWORKDAYS', (string)$normedCell->getValue());
		$this->assertStringContainsString('sarbatori', (string)$normedCell->getValue());

		// Workbook-level `sarbatori` named formula must be defined
		$this->assertNotNull($monthlySpreadsheet->getNamedFormula('sarbatori'));
		$monthlySpreadsheet->disconnectWorksheets();
	}

	public function testOrthodoxHolidaysActiveByDefaultAndCatholicEasterOptional(): void {
		$service = $this->createService();
		$reader = new Xlsx();

		// Leave covering Catholic Easter Monday & Tuesday (2026-04-06..2026-04-07)
		// plus Orthodox Good Friday through Tuesday (2026-04-10..2026-04-14)
		// plus invalid reversed interval (must be ignored safely).
		$leaves = [
			['start' => '2026-04-06', 'end' => '2026-04-07'],
			['start' => '2026-04-10', 'end' => '2026-04-14'],
			['start' => '2026-04-20', 'end' => '2026-04-10'],
		];

		// 1. Default (Orthodox only; Catholic disabled)
		$defaultPath = $service->generateMonthlyTimesheetTemplate(
			[],
			[],
			'Ion Popescu',
			4,
			2026,
			'profesor universitar',
			'1',
			'',
			'0',
			$leaves
		);
		$this->assertNotNull($defaultPath);
		$defaultBook = $reader->load($defaultPath);
		$defaultHolSheet = $defaultBook->getSheetByName('Zile_libere+CO');
		$this->assertNotNull($defaultHolSheet);

		$defaultHolidayNames = [];
		for ($r = 4; $r <= 30; $r++) {
			$val = trim((string)$defaultHolSheet->getCell('B' . $r)->getValue());
			if ($val !== '') {
				$defaultHolidayNames[] = $val;
			}
		}
		$joinedDefault = implode("\n", $defaultHolidayNames);
		$this->assertStringContainsString('12 aprilie: Paște ortodox', $joinedDefault);
		$this->assertStringNotContainsString('Paște (Catolic)', $joinedDefault);

		// Catholic Easter leave has 2 working days when Catholic Easter is off
		$this->assertSame('06.04.2026 - 07.04.2026', $defaultHolSheet->getCell('C4')->getValue());
		$this->assertSame(2, (int)$defaultHolSheet->getCell('D4')->getValue());
		// Orthodox Good Friday (10) + Sat (11) + Sun (12) + Mon (13) + Tue (14) => 1 working day
		$this->assertSame('10.04.2026 - 14.04.2026', $defaultHolSheet->getCell('C5')->getValue());
		$this->assertSame(1, (int)$defaultHolSheet->getCell('D5')->getValue());
		// Invalid reversed leave in row 6 must not be written
		$this->assertSame('', (string)$defaultHolSheet->getCell('C6')->getValue());
		$defaultBook->disconnectWorksheets();

		// 2. Catholic Easter explicitly enabled
		$catholicPath = $service->generateMonthlyTimesheetTemplate(
			[],
			[],
			'Ion Popescu',
			4,
			2026,
			'profesor universitar',
			'1',
			'',
			'1',
			$leaves
		);
		$this->assertNotNull($catholicPath);
		$catholicBook = $reader->load($catholicPath);
		$catholicHolSheet = $catholicBook->getSheetByName('Zile_libere+CO');
		$this->assertNotNull($catholicHolSheet);

		$catholicHolidayNames = [];
		for ($r = 4; $r <= 35; $r++) {
			$val = trim((string)$catholicHolSheet->getCell('B' . $r)->getValue());
			if ($val !== '') {
				$catholicHolidayNames[] = $val;
			}
		}
		$joinedCatholic = implode("\n", $catholicHolidayNames);
		$this->assertStringContainsString('5 aprilie: Paște (Catolic)', $joinedCatholic);
		$this->assertStringContainsString('12 aprilie: Paște ortodox', $joinedCatholic);

		// When Catholic Easter is enabled, 2026-04-06 is excluded so only 2026-04-07 counts as 1 working day
		$this->assertSame(1, (int)$catholicHolSheet->getCell('D4')->getValue());
		$catholicBook->disconnectWorksheets();
	}

	public function testAnnexShadesPublicHolidaysGrayAndRespectsCatholicToggle(): void {
		$service = $this->createService();
		$reader = new Xlsx();

		// 1. Default (Orthodox + legal holidays active; Catholic Easter disabled) for April 2026
		// Week 1 (30 Mar - 5 Apr 2026): D=30 Mar (out-of-month), F=1 Apr (workday), H=3 Apr (Catholic Good Friday), I=4 Apr (Saturday)
		// Week 2 (6 Apr - 12 Apr 2026): D=6 Apr (Catholic Easter Monday), E=7 Apr (workday), H=10 Apr (Orthodox Good Friday)
		$defaultAnnexPath = $service->generateAnnexTemplate([], [], 'Ion Popescu', 4, 2026, false);
		$this->assertFileExists($defaultAnnexPath);

		$defaultBook = $reader->load($defaultAnnexPath);
		$week1Default = $defaultBook->getSheet(0);
		$week2Default = $defaultBook->getSheet(1);

		$this->assertSame('E7E6E6', $week1Default->getStyle('D9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('FCE4D6', $week1Default->getStyle('F9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('FCE4D6', $week1Default->getStyle('H9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('F4CCCC', $week1Default->getStyle('I9')->getFill()->getStartColor()->getRGB());

		$this->assertSame('FCE4D6', $week2Default->getStyle('D9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('FCE4D6', $week2Default->getStyle('E9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('E7E6E6', $week2Default->getStyle('H9')->getFill()->getStartColor()->getRGB());
		$defaultBook->disconnectWorksheets();

		// 2. Catholic Easter enabled for April 2026 -> 3 Apr (Week 1 col H) and 6 Apr (Week 2 col D) become gray (#E7E6E6)
		$catholicAnnexPath = $service->generateAnnexTemplate([], [], 'Ion Popescu', 4, 2026, true);
		$this->assertFileExists($catholicAnnexPath);

		$catholicBook = $reader->load($catholicAnnexPath);
		$week1Catholic = $catholicBook->getSheet(0);
		$week2Catholic = $catholicBook->getSheet(1);

		$this->assertSame('E7E6E6', $week1Catholic->getStyle('H9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('E7E6E6', $week2Catholic->getStyle('D9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('FCE4D6', $week2Catholic->getStyle('E9')->getFill()->getStartColor()->getRGB());
		$this->assertSame('E7E6E6', $week2Catholic->getStyle('H9')->getFill()->getStartColor()->getRGB());
		$catholicBook->disconnectWorksheets();
	}
}
