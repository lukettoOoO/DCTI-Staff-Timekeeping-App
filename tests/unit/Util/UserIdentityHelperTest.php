<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Tests\Unit\Util;

use OCA\DCTIStaffTimekeepingApp\Util\UserIdentityHelper;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for Active Directory / LDAP UUID filtering, filename sanitization,
 * boolean parameter normalization, and Bucharest timezone handling.
 */
final class UserIdentityHelperTest extends TestCase {
	public function testIsUuidDetectsValidAndInvalidValues(): void {
		// Valid 36-character AD/LDAP UUIDs (canonical, uppercase, braced, whitespace-padded)
		$this->assertTrue(UserIdentityHelper::isUuid('E2A78E33-0C83-4361-857D-7600B4482301'));
		$this->assertTrue(UserIdentityHelper::isUuid('e2a78e33-0c83-4361-857d-7600b4482301'));
		$this->assertTrue(UserIdentityHelper::isUuid('  {E2A78E33-0C83-4361-857D-7600B4482301}  '));

		// Invalid / normal human display names
		$this->assertFalse(UserIdentityHelper::isUuid(null));
		$this->assertFalse(UserIdentityHelper::isUuid(''));
		$this->assertFalse(UserIdentityHelper::isUuid('   '));
		$this->assertFalse(UserIdentityHelper::isUuid('Ion Popescu-Ionescu'));
		$this->assertFalse(UserIdentityHelper::isUuid('E2A78E33-0C83-4361-857D-7600B448230')); // 35 chars
		$this->assertFalse(UserIdentityHelper::isUuid('G2A78E33-0C83-4361-857D-7600B4482301')); // non-hex G
	}

	public function testSanitizeDisplayNameRejectsUuidsAndStripsControlBytes(): void {
		$uid = 'E2A78E33-0C83-4361-857D-7600B4482301';

		$this->assertSame('', UserIdentityHelper::sanitizeDisplayName(null, $uid));
		$this->assertSame('', UserIdentityHelper::sanitizeDisplayName('', $uid));
		$this->assertSame('', UserIdentityHelper::sanitizeDisplayName($uid, $uid));
		$this->assertSame('', UserIdentityHelper::sanitizeDisplayName('e2a78e33-0c83-4361-857d-7600b4482301', $uid));
		$this->assertSame('Prof. Ștefan Ionescu', UserIdentityHelper::sanitizeDisplayName("  Prof.\t Ștefan\r\n Ionescu\0 ", $uid));
	}

	public function testResolveUserDisplayNameNeverFallsBackToUid(): void {
		$adUid = 'E2A78E33-0C83-4361-857D-7600B4482301';

		$this->assertSame('', UserIdentityHelper::resolveUserDisplayName(null));

		$userWithoutDisplayName = $this->createStub(IUser::class);
		$userWithoutDisplayName->method('getUID')->willReturn($adUid);
		$userWithoutDisplayName->method('getDisplayName')->willReturn($adUid);
		$this->assertSame('', UserIdentityHelper::resolveUserDisplayName($userWithoutDisplayName));

		$validUser = $this->createStub(IUser::class);
		$validUser->method('getUID')->willReturn($adUid);
		$validUser->method('getDisplayName')->willReturn('Conf. dr. ing. Maria Pop');
		$this->assertSame('Conf. dr. ing. Maria Pop', UserIdentityHelper::resolveUserDisplayName($validUser));
	}

	public function testSanitizeFilenamePartStripsUnsafeCharactersAndUuids(): void {
		$this->assertSame('Cadru_Didactic', UserIdentityHelper::sanitizeFilenamePart('E2A78E33-0C83-4361-857D-7600B4482301'));
		$this->assertSame('Cadru_Didactic', UserIdentityHelper::sanitizeFilenamePart('   '));
		$this->assertSame('Ion_Popescu_test.xlsx', UserIdentityHelper::sanitizeFilenamePart("../../Ion: Popescu*;\r\ntest.xlsx"));
		$this->assertSame('Test_User', UserIdentityHelper::sanitizeFilenamePart('../../Test/User:*?"<>|'));

		$longName = str_repeat('Ș', 100);
		$sanitized = UserIdentityHelper::sanitizeFilenamePart($longName);
		$this->assertSame(80, mb_strlen($sanitized, 'UTF-8'));
	}

	public function testIsTruthyParamAndBucharestNow(): void {
		$this->assertFalse(UserIdentityHelper::isTruthyParam(null));
		$this->assertFalse(UserIdentityHelper::isTruthyParam(false));
		$this->assertFalse(UserIdentityHelper::isTruthyParam(0));
		$this->assertFalse(UserIdentityHelper::isTruthyParam(''));
		$this->assertFalse(UserIdentityHelper::isTruthyParam('0'));
		$this->assertFalse(UserIdentityHelper::isTruthyParam('FALSE'));
		$this->assertFalse(UserIdentityHelper::isTruthyParam('off'));

		$this->assertTrue(UserIdentityHelper::isTruthyParam(true));
		$this->assertTrue(UserIdentityHelper::isTruthyParam(1));
		$this->assertTrue(UserIdentityHelper::isTruthyParam('true'));
		$this->assertTrue(UserIdentityHelper::isTruthyParam('2026-04-05'));

		$now = UserIdentityHelper::bucharestNow();
		$this->assertSame('Europe/Bucharest', $now->getTimezone()->getName());
	}
}
