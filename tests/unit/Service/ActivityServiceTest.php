<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Tests\Unit\Service;

use OCA\DCTIStaffTimekeepingApp\Db\Activity;
use OCA\DCTIStaffTimekeepingApp\Db\ActivityMapper;
use OCA\DCTIStaffTimekeepingApp\Service\ActivityService;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for server-side validation, AD UUID sanitization, duration calculation,
 * and time-overlap rejection in ActivityService.
 */
final class ActivityServiceTest extends TestCase {
	/** @var array<int, Activity> */
	private array $storedActivities = [];

	private int $nextId = 1;

	private function createServiceWithInMemoryMapper(): ActivityService {
		$this->storedActivities = [];
		$this->nextId = 1;

		$mapper = $this->createStub(ActivityMapper::class);
		$mapper->method('findAllForUser')->willReturnCallback(
			fn (string $userId): array => array_values(array_filter(
				$this->storedActivities,
				static fn (Activity $a): bool => $a->getUserId() === $userId
			))
		);
		$mapper->method('findByIdAndUser')->willReturnCallback(
			function (int $id, string $userId): ?Activity {
				foreach ($this->storedActivities as $activity) {
					if ($activity->getId() === $id && $activity->getUserId() === $userId) {
						return $activity;
					}
				}
				return null;
			}
		);
		$mapper->method('insert')->willReturnCallback(
			function (Entity $entity): Entity {
				/** @var Activity $entity */
				$entity->setId($this->nextId++);
				$this->storedActivities[] = $entity;
				return $entity;
			}
		);
		$mapper->method('update')->willReturnCallback(
			static fn (Entity $entity): Entity => $entity
		);
		$mapper->method('delete')->willReturnCallback(
			function (Entity $entity): Entity {
				$id = $entity->getId();
				$this->storedActivities = array_values(array_filter(
					$this->storedActivities,
					static fn (Activity $a): bool => $a->getId() !== $id
				));
				return $entity;
			}
		);

		return new ActivityService($mapper);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function validCoursePayload(array $overrides = []): array {
		return array_merge([
			'activity_name' => 'Algoritmi și Structuri de Date',
			'type' => 'Curs',
			'location' => 'A101',
			'staff' => 'Prof. dr. ing. Ion Popescu',
			'day' => 'Monday',
			'start_time' => '8:00',
			'end_time' => '10:00',
			'duration_hours' => 99,
			'week_key' => '2026-4-1',
			'edit_scope' => 'current',
		], $overrides);
	}

	public function testSaveActivityNormalizesTimeComputesDurationAndSanitizesUuidStaff(): void {
		$service = $this->createServiceWithInMemoryMapper();
		$adUid = 'E2A78E33-0C83-4361-857D-7600B4482301';

		$saved = $service->saveActivity($adUid, $this->validCoursePayload([
			'staff' => $adUid,
		]), 'Conf. Maria Ionescu');

		$this->assertSame('08:00', $saved->getStartTime());
		$this->assertSame('10:00', $saved->getEndTime());
		$this->assertSame(2.0, $saved->getDurationHours());
		$this->assertSame('Conf. Maria Ionescu', $saved->getStaff());

		// When fallback is also a UUID or empty, fallback safely to 'Unassigned'
		$savedUnassigned = $service->saveActivity($adUid, $this->validCoursePayload([
			'day' => 'Tuesday',
			'staff' => '',
		]), $adUid);
		$this->assertSame('Unassigned', $savedUnassigned->getStaff());
	}

	public function testSaveActivityRejectsOverlappingSlot(): void {
		$service = $this->createServiceWithInMemoryMapper();
		$userId = 'user-1';

		$service->saveActivity($userId, $this->validCoursePayload([
			'start_time' => '10:00',
			'end_time' => '12:00',
		]));

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Another activity already exists in the same time slot.');
		$service->saveActivity($userId, $this->validCoursePayload([
			'activity_name' => 'Laborator TP',
			'type' => 'Laborator',
			'start_time' => '11:00',
			'end_time' => '13:00',
		]));
	}

	/**
	 * @dataProvider invalidPayloadProvider
	 * @param array<string, mixed> $overrides
	 */
	public function testSaveActivityRejectsInvalidInputs(array $overrides): void {
		$service = $this->createServiceWithInMemoryMapper();

		$this->expectException(\InvalidArgumentException::class);
		$service->saveActivity('user-1', $this->validCoursePayload($overrides), 'Ion Popescu');
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function invalidPayloadProvider(): array {
		return [
			'empty activity name' => [['activity_name' => '   ']],
			'activity name over 255 UTF-8 chars' => [['activity_name' => str_repeat('Ă', 256)]],
			'location over 255 UTF-8 chars' => [['location' => str_repeat('B', 256)]],
			'staff over 255 UTF-8 chars' => [['staff' => str_repeat('Ș', 256)]],
			'invalid activity type' => [['type' => 'ArbitraryUnknownType']],
			'invalid day of week' => [['day' => 'Luni']],
			'non-hourly start minutes' => [['start_time' => '08:30']],
			'start hour before 08:00' => [['start_time' => '07:00']],
			'end hour after 22:00' => [['end_time' => '23:00']],
			'end before start' => [['start_time' => '12:00', 'end_time' => '10:00']],
			'invalid week_key format' => [['week_key' => '2026-13-1']],
			'invalid edit_scope' => [['edit_scope' => 'semester']],
		];
	}
}
