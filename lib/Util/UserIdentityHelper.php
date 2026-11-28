<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Util;

use OCP\IUser;

/**
 * Utility helpers for Active Directory / LDAP UUID detection, display name sanitization,
 * safe download filename generation, boolean request parameter parsing, and Bucharest time.
 */
class UserIdentityHelper {
	// matches canonical 36-character UUID/GUID strings (8-4-4-4-12 hex), optionally wrapped in curly braces
	// as returned by Active Directory objectGUID / Nextcloud user_ldap uid attributes.
	private const UUID_REGEX = '/^\{?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\}?$/i';

	/**
	 * Checks whether the provided string is a 36-character UUID/GUID (optionally wrapped in braces).
	 *
	 * @param string|null $value Raw identifier or display string to inspect
	 * @return bool True when the trimmed value matches the UUID pattern
	 */
	public static function isUuid(?string $value): bool {
		if ($value === null) {
			return false;
		}
		$trimmed = trim($value);
		if ($trimmed === '') {
			return false;
		}
		return preg_match(self::UUID_REGEX, $trimmed) === 1;
	}

	/**
	 * Sanitizes a display name so AD/LDAP UUIDs and control characters never leak to UI or Excel exports.
	 *
	 * @param string|null $name Candidate display name from request parameters or LDAP profile
	 * @param string|null $uid Optional user UID used to detect user_ldap fallback when displayName is empty
	 * @return string Clean display name, or empty string if missing or equal to a UUID
	 */
	public static function sanitizeDisplayName(?string $name, ?string $uid = null): string {
		// strip ASCII control characters (newlines, tabs, null bytes) to prevent header/cell injection
		$cleaned = preg_replace('/[\x00-\x1F\x7F]+/u', '', (string)($name ?? ''));
		$trimmed = trim((string)$cleaned);

		// reject empty values or raw UUID strings
		if ($trimmed === '' || self::isUuid($trimmed)) {
			return '';
		}

		// also reject cases where user_ldap populated displayName with the user's own UUID UID
		if ($uid !== null) {
			$trimmedUid = trim($uid);
			if (self::isUuid($trimmedUid) && strcasecmp($trimmed, $trimmedUid) === 0) {
				return '';
			}
		}

		return $trimmed;
	}

	/**
	 * Resolves a safe display name from a Nextcloud user without ever falling back to a UUID UID.
	 *
	 * @param IUser|null $user Currently authenticated Nextcloud user
	 * @return string Sanitized display name, or empty string if unavailable or UUID-shaped
	 */
	public static function resolveUserDisplayName(?IUser $user): string {
		if ($user === null) {
			return '';
		}
		// intentionally do NOT fall back to $user->getUID() because AD/LDAP UIDs are opaque 36-char UUIDs
		return self::sanitizeDisplayName($user->getDisplayName(), $user->getUID());
	}

	/**
	 * Produces a safe download filename segment without path separators, quotes, control characters, or UUIDs.
	 *
	 * @param string|null $value Raw staff display name
	 * @param string $fallback Safe ASCII fallback when the name is empty or a UUID
	 * @return string Sanitized filename-safe segment (at most 80 UTF-8 characters)
	 */
	public static function sanitizeFilenamePart(?string $value, string $fallback = 'Cadru_Didactic'): string {
		// reuse display name sanitization so UUIDs and control bytes never appear in exported filenames
		$displayName = self::sanitizeDisplayName($value);
		if ($displayName === '') {
			return $fallback;
		}
		// replace HTTP header delimiters, path traversal characters, OS-reserved symbols, and whitespace with '_'
		$replaced = preg_replace('/[\r\n\t\/\\\\:*"<>|;\s]+/u', '_', $displayName);
		// collapse consecutive underscores into a single separator
		$collapsed = preg_replace('/_+/', '_', (string)$replaced);
		$trimmed = trim((string)$collapsed, "._ \t\r\n");
		if ($trimmed === '') {
			return $fallback;
		}
		// cap filename segment length to avoid filesystem path length issues
		$limited = mb_substr($trimmed, 0, 80, 'UTF-8');
		$limited = trim($limited, "._ \t\r\n");
		return $limited !== '' ? $limited : $fallback;
	}

	/**
	 * Interprets boolean or date query parameters consistently (e.g. "0"/"false"/"off" -> false, "1"/"true" -> true).
	 *
	 * @param mixed $value Raw parameter value from query string or method call
	 * @return bool Normalized boolean flag
	 */
	public static function isTruthyParam(mixed $value): bool {
		if ($value === null || is_bool($value)) {
			return (bool)$value;
		}
		if (is_int($value) || is_float($value)) {
			return (int)$value !== 0; // zero becomes false, nonzero becomes true
		}
		if (!is_string($value)) {
			return false; // non-string, non-numeric values are treated as false (unsupported types like arrays, objects, resources)
		}
		$normalized = strtolower(trim($value));
		if (in_array($normalized, ['', '0', 'false', 'no', 'off', 'null'], true)) {
			return false;
		}
		return true;
	}

	/**
	 * Returns the current date/time in the Europe/Bucharest timezone.
	 * Nextcloud configures PHP's default timezone to UTC, so explicit conversion prevents
	 * off-by-one month/year rollovers between 00:00 and 03:00 Romanian local time.
	 *
	 * @return \DateTimeImmutable Current local timestamp in Europe/Bucharest
	 */
	public static function bucharestNow(): \DateTimeImmutable {
		return new \DateTimeImmutable('now', new \DateTimeZone('Europe/Bucharest'));
	}
}
