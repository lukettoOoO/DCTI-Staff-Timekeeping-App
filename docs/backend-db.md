# Backend Database


## Table of Contents

- [Overview](#overview)
- [Migrations (`lib/Migration/`)](#migrations-libmigration)
- [Entity (`lib/Db/Activity.php`)](#entity-libdbactivityphp)
- [Mapper (`lib/Db/ActivityMapper.php`)](#mapper-libdbactivitymapperphp)
- [Service (`lib/Service/ActivityService.php`)](#service-libserviceactivityservicephp)
- [Controller (`lib/Controller/ActivityController.php`)](#controller-libcontrolleractivitycontrollerphp)

This section describes the database architecture and how the backend code interacts with it.
The Nextcloud app follows a clean, layered architectural pattern, separating the database schema, data models, query logic, and business rules.

### Overview

The interaction between the database and the backend PHP classes follows the standard Nextcloud AppFramework architecture (`Controller -> Service -> Mapper -> Entity/DB`):

```mermaid
classDiagram
    direction TB
    class dctistaff_activities {
        <<Database Table>>
        Stores all timekeeping activities
    }
    
    class Migration {
        <<Migration>>
        lib/Migration/
        +changeSchema()
    }

    class Activity {
        <<Entity>>
        lib/Db/Activity.php
        +getters()
        +setters()
    }

    class ActivityMapper {
        <<Mapper>>
        lib/Db/ActivityMapper.php
        +findAllForUser(userId)
        +findByIdAndUser(id, userId)
        +insert(Activity)
        +update(Activity)
        +delete(Activity)
    }

    class ActivityService {
        <<Service>>
        lib/Service/ActivityService.php
        -ActivityMapper mapper
        -array activityCache
        +clearUserCache(userId)
        +getActivitiesForUser(userId)
        +saveActivity(userId, courseData, fallbackStaff)
        +deleteActivity(id, userId, scope)
        +deleteAllActivitiesForUser(userId)
        -validateAndNormalizeCourseData()
        -rescheduleSeriesAcrossDayChange()
        -assertNoTimeOverlap()
    }

    class ActivityController {
        <<Controller>>
        lib/Controller/ActivityController.php
        -ActivityService activityService
        -ILockingProvider lockingProvider
        -IDBConnection dbConnection
        +getActivities()
        +saveActivity()
        +saveActivities()
        +deleteActivity()
        +deleteAllActivities()
    }

    Migration ..> dctistaff_activities : Defines Schema
    ActivityMapper --> dctistaff_activities : Executes SQL (QueryBuilder)
    ActivityMapper ..> Activity : Maps SQL results to objects
    ActivityService --> ActivityMapper : Uses for persistence
    ActivityService ..> Activity : Modifies / Validates
    ActivityController --> ActivityService : Calls business logic
```

### - Migrations (`lib/Migration/`)
The built-in migration system of Nextcloud is used to create and version the database schema. The app stores all timekeeping records in a single table named `dctistaff_activities`.
See Nextcloud docs regarding migrations: https://docs.nextcloud.com/server/stable/developer_manual/basics/storage/migrations.html

#### [lib/Migration/Version001001Date20261127.php](../lib/Migration/Version001001Date20261127.php), [lib/Migration/Version000000Date20260612.php](../lib/Migration/Version000000Date20260612.php), [lib/Migration/Version000000Date20260511.php](../lib/Migration/Version000000Date20260511.php), [lib/Migration/Version000000Date20260419.php](../lib/Migration/Version000000Date20260419.php)

These are the migration files of the app database that create and update the single table for the app `dctistaff_activities`. In Nextcloud, migrations manage schema changes during app installation and updates in different steps. Each migration file is versioned using a version/timestamp prefix (e.g., `Version001001Date20261127.php`). When the app is installed or updated, Nextcloud automatically runs all migration files in sequential order to ensure the database schema is consistent with the app version. (see more about updating in the backend API documentation: [./backend-api.md](./backend-api.md))
The class name follows Nextcloud’s versioning convention (`Version001001Date20261127`), where the version and timestamp help Nextcloud track which migrations have been applied. Nextcloud looks for migration files in the app's `lib/Migration` folder.
**The database single table structure:**

```mermaid
erDiagram
    dctistaff_activities {
        integer id PK "Auto-incremented primary key"
        string user_id "ID of the Nextcloud user (VARCHAR 64, supports 36-char AD/LDAP UUIDs)"
        string activity_name "Name of the course/activity (VARCHAR 255)"
        string staff "Staff member responsible (VARCHAR 255)"
        string location "Room or location (VARCHAR 255)"
        string type "Type of activity (e.g. Curs, Seminar)"
        string day "Day of the week (Monday..Sunday)"
        string start_time "Start time (e.g. 10:00)"
        string end_time "End time (e.g. 12:00)"
        float duration_hours "Duration of the activity in hours"
        integer parent_activity_id "ID of the parent activity for recurrent activities"
        string week_key "Identifier for the week (e.g. 2026-6-1)"
    }
```

The table also utilizes the following indexes to ensure high performance when querying the data:
- **Primary Key**: `id`
- **Composite Index**: `dctistaff_act_uid_week_index` on `(user_id, week_key)` to optimize retrieving activities for a given user across all weeks or within a specific week (via leftmost-prefix indexing in MariaDB/MySQL).

This is the initial database migration (`Version000000Date20260419.php`) that creates the table from scratch. It first retrieves the current state of the database schema using `$schemaClosure()` (a callback function from the `Closure` PHP library) and if the table does not already exist, it uses the `$schema->createTable()` and `$table->addColumn()` built-in methods provided by the database abstraction layer of Nextcloud to define the table columns, data types, and constraints (like `autoincrement` and `notnull`).
Writing a migration file is pretty straight-forward. Using the `SimpleMigrationStep` library, Nextcloud will automatically translate it into the correct SQL commands for whatever database the server runs (MariaDB/MySQL, PostgreSQL, etc.).
Multiple Nextcloud APIs are used for building the migrations. `OCP\DB\ISchemaWrapper` is an interface that defines the structure of the database and provides methods like `createTable()`, `getTable()`, etc., for interacting with the database. The `OCP\Migration\IOutput` API ensures internal Nextcloud communication with the terminal providing info and status updates regarding the database (Nextcloud does this internally) and `OCP\Migration\SimpleMigrationStep` is a base class that provides a simple way to create migrations handled internally by Nextcloud (connection, etc.).

The second migration (`Version000000Date20260511.php`) involves adding the `week_key` column and a composite index `dctistaff_act_uid_week_index` on `user_id` and `week_key` to speed up queries.

The third migration (`Version000000Date20260612.php`) drops three deprecated columns (`is_recurrent`, `weeks`, `specific_month_year`) that are no longer needed by the app logic, keeping the database clean.

The fourth migration (`Version001001Date20261127.php`) is the most recent one, and it non-destructively drops the legacy single-column `dctistaff_act_uid_index` on `(user_id)` whenever `dctistaff_act_uid_week_index` on `(user_id, week_key)` is present, eliminating redundant index maintenance overhead on inserts and bulk imports.

### - Entity (`lib/Db/Activity.php`)
#### [lib/Db/Activity.php](../lib/Db/Activity.php)
The `Activity` class represents a single row in the `dctistaff_activities` table. It extends the base `Entity` class of Nextcloud, which automatically maps database columns (like `user_id`) to class properties (like `userId`) using getters and setters.

Nextcloud uses an **Object-Relational Mapping (ORM)** system. Every row in the table is represented by an Entity which is being inherited by the Activity class, so each Activity corresponds to a row in the table. Getter and Setter methods like `$activity->getActivityName()` or `$activity->setActivityName("ABC")`, for example, are inherited from the Entity class so there is no need to write code for these methods. In the migration code, the columns are named using `snake_case` naming convention, but in the entity code, the columns are named using `camelCase` convention to respect Nextcloud documentation. 
As Nextcloud strictly stores the elements of the database as strings, the `addType()` method inherited from `Entity` class helps convert the data into the correct types. This ensures type safety (as we can’t do numerical operations on strings, for example, and we convert `durationHours` to `float`).

### - Mapper (`lib/Db/ActivityMapper.php`)
#### [lib/Db/ActivityMapper.php](../lib/Db/ActivityMapper.php)
This is the only file in the backend that creates a link from the physical Nextcloud database connection `$db` and the schema `‘dctistaff_activities’` and the rest of the code. All interactions with the database are managed by this code. In the `ActivityMapper` constructor this link is created by passing these parameters to the parent’s `QBMapper` class. By doing this, the `ActivityMapper` class also automatically inherits methods like `insert()`, `update()` or `delete()` to directly interact with the database.
Custom interactions with the database can also be created in methods that use the *Query Builder* like `findAllForUser()` and `deleteForUser()`. This is a good practice in general, in order to avoid malicious actions like SQL injection. The *Query Builder* builds the query based on object-oriented expressions that use parametrised queries by creating named parameters so the parameters of the query are transmitted as data directly, not as SQL commands. 
In `findAllForUser()` method, the `findEntities()` method is used in order to take the raw arrays retrieved by the Query Builder from the database and maps each one to an `Activity` entity. So the method returns an array of `Activity` objects.

##### `findAllForUser(string $userId): array`
The `findAllForUser()` method is used to retrieve all activities for a specific user. It uses the *Query Builder* to build a query that selects all activities for the given user from the `dctistaff_activities` table. (using *Query Builder*, the built *SQL* query is: `SELECT * FROM dctistaff_activities WHERE user_id = $userId`)
First, an instance of the `QueryBuilder` is retrieved from the database connection `$db`, then the query is built.
`findEntities()` method is used from `QBMapper` to execute the query and return the queried array of entities, by automatically mapping them to `Activity` objects. This method is only used in SELECT queries.

##### `deleteForUser(string $userId): void`
The `deleteForUser()` method is used to delete all activities for a specific user. It uses the *Query Builder* to build a query that deletes all activities for the given user from the `dctistaff_activities` table. (using *Query Builder*, the built *SQL* query is: `DELETE FROM dctistaff_activities WHERE user_id = $userId`)
First, an instance of the `QueryBuilder` is retrieved from the database connection `$db`, then the query is built.
`executeStatement()` method is used from `QBMapper` to execute the query and return the number of affected rows (which is 0 if no rows were deleted). This method is only used in queries that modify data (like DELETE, UPDATE).

##### `findByIdAndUser(int $id, string $userId): ?Activity`
The `findByIdAndUser()` method is used to find a specific activity by its ID and user ID to ensure security. It uses the *Query Builder* to build a query that selects a specific activity for the given user from the `dctistaff_activities` table. (using *Query Builder*, the built *SQL* query is: `SELECT * FROM dctistaff_activities WHERE id = $id AND user_id = $userId`)
First, an instance of the `QueryBuilder` is retrieved from the database connection `$db`, then the query is built.
`findEntity()` method is used from `QBMapper` to execute the query and return the queried entity, by automatically mapping it to an `Activity` object. This method is only used in SELECT queries. If the entity is not found, it throws a `DoesNotExistException`, which is caught by the `try-catch` block and `null` is returned instead.

### - Service (`lib/Service/ActivityService.php`)
#### [lib/Service/ActivityService.php](../lib/Service/ActivityService.php)
This acts as an intermediary class between the Controller and the Mapper. It uses the `ActivityMapper` to interact with the database and returns the data in the desired format for the frontend.
The `ActivityService` acts as the middleman between the Controller and the Mapper. It contains the core business logic, such as:
- **Server-Side Validation & Normalization**: Enforcing `VARCHAR(255)` UTF-8 length limits (for MariaDB strict mode), valid weekdays (`Monday`..`Sunday`), valid activity types, `08:00–22:00` time slot bounds, `start_time < end_time`, AD/LDAP UUID filtering on `staff`, and server-computed `duration_hours` via `validateAndNormalizeCourseData()`, as well as checking for overlapping activities using `assertNoTimeOverlap()`.
- **Per-User Caching**: Storing the activities of each user in memory keyed by `$userId` (`$activityCache[$userId]`) during a request lifecycle to minimize redundant database queries while preventing cross-user cache contamination, and exposing `clearUserCache($userId)` for locked transactions.
- **Formatting**: Preparing the data array before sending it back to the frontend.

##### `clearUserCache(string $userId): void`
Evicts the cached activity list for `$userId`. `ActivityController` calls this immediately after acquiring an exclusive per-user lock and before opening a transaction so overlap checks under MariaDB `READ-COMMITTED` isolation never rely on stale in-memory data.

##### `getCachedActivities(string $userId): array`
This method should be run by every method that needs to retrieve activities for a specific user. In the `ActivityService` class, there are several methods that use this method, and they are all documented in the next section. This method is used to get all activities for a specific user and store them in the per-user cache (`$this->activityCache[$userId]`), for efficiency. If the cache entry for `$userId` is not populated yet, it retrieves all activities for the given user from the database via `ActivityMapper::findAllForUser($userId)` and stores them in the cache. Otherwise, it returns the cached activities for that user.

##### `validateAndNormalizeCourseData(array $courseData, ?string $fallbackStaff = null): array`
Validates and normalizes incoming activity payloads before persistence, throwing `\InvalidArgumentException` (mapped to HTTP `422` by `ActivityController`) if the activity title is missing, any text column (`activity`, `staff`, `location`) exceeds 255 UTF-8 characters, the weekday/type/`edit_scope`/`week_key` is invalid, or the time slot is malformed/inverted/out of bounds. If `staff` is empty or looks like an AD/LDAP UUID (`UserIdentityHelper::isUuid()`), it replaces it with `$fallbackStaff` (or `'Unassigned'`). It also computes `duration_hours` server-side from `end_time - start_time` so clients cannot submit inconsistent durations.

##### `parseValidatedSlotTime(string $time, string $fieldName): int`
Parses hourly slot strings (`HH:00` or `H:00`) between `08:00` and `22:00` into minutes since midnight, throwing `\InvalidArgumentException` when a time value is outside the allowed schedule grid.

##### `getActivitiesForUser(string $userId): array`
This method is used to get all activities for a specific user and format them in the desired format for the frontend. It uses `getCachedActivities($userId)` to get all activities for the given user and then iterates over each activity to create a new associative array with the desired keys (`id`, `activity`, `staff`, `location`, `type`, `day`, `start_time`, `end_time`, `duration_hours`, `week_key`, `parent_activity_id`). (For example, the database column `activity_name` is returned as `activity` in the frontend.)

##### `saveActivity(string $userId, array $courseData, ?string $fallbackStaff = null): Activity`
This method is responsible for validating and creating or updating activities, taking care of overlapping (only current activity or all recurring activities of this type) using the `edit_scope` parameter. It begins by normalizing `$courseData` through `validateAndNormalizeCourseData($courseData, $fallbackStaff)`.
When the frontend sends an activity with no valid/existing `id`, that means it is a new activity added and not an existing one. In this case, `$existingActivity` will be `null`. `edit_scope` can have the following values: `all` if the user wants to edit or create all instances of the activity in **all** recurring weeks and `current` if the user wants to edit or create only the current instance of the activity in the **current** week. In the case of `all`, using `deleteOverlappingActivitiesForSlot()`, any colliding activities in that slot are deleted to make room for the new activity. I chose this logic for simplicity, and also because in the timekeeping documents there cannot be two overlapping activities. In the case of `current`, `assertNoTimeOverlap()` checks if there is already an activity at the time slot in the current week, ensuring that the requested activity does not overlap with another saved activity for the same user. After these verifications, the data is injected onto an `Activity` entity and is inserted into the database using `ActivityMapper::insert()`.

If the activity already exists (`$existingActivity !== null`), that means the user wants to edit the activity. In the case of `$editScope === 'all'`, **all** recurring activities in the series will be edited. This is done by calling `findMatchingActivitiesForUser()`, which searches for all recurring activities sharing the same `parent_activity_id` as the existing activity:
- If the weekday itself changed (`$normalizedData['day'] !== $existingActivity->getDay()`), `rescheduleSeriesAcrossDayChange()` is called to rebuild valid `week_key`s across all months covered by the series (so partial month-boundary weeks where the new weekday exists or no longer exists are properly added or pruned, and public holidays on the new weekday are skipped).
- Otherwise (in-place edit on the same weekday), overlapping activities are cleared using `deleteOverlappingActivitiesForSlot()`, data from the frontend is injected while preserving each instance's `week_key`, and each entity is updated via `ActivityMapper::update()`.

In the case of `$editScope === 'current'`, only the **current** activity is being edited (and `ActivityController` sets `parent_activity_id = null` to decouple it from its recurring series). The logic handles overlaps using `assertNoTimeOverlap()`, ensuring that the requested activity does not overlap with another saved activity for the same user in that week (excluding its own ID). After these verifications, the data is injected onto the `Activity` entity and updated in the database using `ActivityMapper::update()`.

##### `rescheduleSeriesAcrossDayChange(...): Activity`
Rebuilds `week_key`s whenever an existing recurring series (`edit_scope = 'all'`) is moved to a different weekday. It collects the sorted `(year, month)` span covered by the series, computes all valid `week_key`s for the new weekday via `getValidWeekKeysForDayInMonth()`, clears unrelated overlapping activities (excluding the series' own IDs), reuses existing database rows where available, inserts new rows if the target weekday occurs more times in the month span, and deletes any leftover excess rows while keeping the per-user cache synchronized.

##### `getValidWeekKeysForDayInMonth(int $year, int $month, string $dayName): array`
Computes Monday–Sunday week buckets in `Europe/Bucharest` for a given `(year, month)` and returns the `week_key`s where `$dayName` falls inside `$month` and does not land on a Romanian fixed or Orthodox public holiday (`getDefaultHolidayMonthDays()`).

##### `applyCourseDataToActivity(Activity $activity, array $courseData, bool $preserveWeekKey): void`
This is a helper function used to inject the validated activity data from the frontend into the `Activity` entity object. `$preserveWeekKey` is used to determine whether the activity should stay in its original week or be moved to a new week. If `true`, the `week_key` of the activity is not updated — this is used when editing an entire recurring activity series (`edit_scope = 'all'`) on the same weekday, ensuring that every instance keeps its respective week while details like time or location are changed. If `false`, the `week_key` is updated with the new value from the frontend — this is used when creating a new activity or moving a single existing activity to a different week. Additionally, if `parent_activity_id` is explicitly present in `$courseData`, it updates the entity's parent link (allowing `edit_scope = 'current'` to decouple an edited occurrence by setting `parent_activity_id = null`).

##### `getOverlappingActivities(string $userId, array $courseData, ?string $targetWeekKey, array $excludedIds = [], bool $strictWeekCheck = false): array`
This is a private helper method that handles the logic for detecting time slot collisions. It iterates through the cached activities of the user, filters out excluded IDs, checks if the day matches, and calculates intersections using the `timeToMinutes` helper. The `$strictWeekCheck` parameter allows callers to choose between strict week matching (for single activity validation) or flexible week matching (for recurring series validation). It returns an array of any `Activity` entities that overlap with the requested time.

##### `assertNoTimeOverlap(string $userId, array $courseData, array $excludedIds = []): void`
This method ensures that the requested activity does not overlap with any other saved activities for the same user. It calls the `getOverlappingActivities` helper with `$strictWeekCheck` set to `true` (strictly checking for overlaps within the exact same `week_key`). If the helper returns any overlapping activities, this method throws an `InvalidArgumentException`. The `$excludedIds` parameter is used when updating an existing activity, passing its own ID so it ignores its previous time slot during the check.

##### `timeToMinutes(string $time): ?int`
This helper method converts a time string in the `HH:MM` format (e.g. `08:30` or `17:15`) to the total number of minutes since midnight. It uses a regular expression to extract the hours and minutes, validates them, and then performs the conversion. If the input string does not match the expected format, it returns `null`.

**Regular Expression:** `/^(\d{1,2}):(\d{2})$/`

| Expression | Name | Description |
| :--- | :--- | :--- |
| **`/`** ... **`/`** | **Delimiters** | Indicate the start and end of the regular expression in PHP. |
| **`^`** | **Start Anchor** | Ensures that the match must start exactly at the beginning of the string. |
| **`(\d{1,2})`** | **1st Capturing Group** | Matches the **hours**. `\d` means any digit, `{1,2}` means 1 or 2 digits long. Saved into `$matches[1]`. |
| **`:`** | **Literal Character** | Matches the exact colon character `:` separating hours and minutes. |
| **`(\d{2})`** | **2nd Capturing Group** | Matches the **minutes**. `\d` means any digit, `{2}` means exactly 2 digits long. Saved into `$matches[2]`. |
| **`$`** | **End Anchor** | Ensures that the match must end exactly at the end of the string. |

##### `deleteOverlappingActivitiesForSlot(string $userId, array $courseData, ?string $targetWeekKey, array $excludedIds = []): void`
If a recurring activity overlaps with other activities in its target time slot across different weeks, those existing activities must be deleted to make room. This method calls the `getOverlappingActivities` helper with `$strictWeekCheck` set to `false`, allowing it to find overlaps using `weekKeysOverlap`. It then iterates through any detected collisions, actively deleting them from the database using `$this->mapper->delete()` and removing them from the per-user in-memory cache via `removeFromUserCache()`.

##### `weekKeysOverlap(?string $leftWeekKey, ?string $rightWeekKey): bool`
Returns `true` if either `week_key` is empty/null or if both trimmed week keys are equal, and `false` otherwise.

##### `deleteActivity(int $id, string $userId, string $scope = 'current'): void`
This method deletes an activity by `$id` and its `$userId`, checking for the scope of the deletion (`all` or `current`). If `$scope` is `'all'`, all activities returned by `findMatchingActivitiesForUser()` (sharing the same `parent_activity_id`) will be deleted across all weeks. If `$scope` is `'current'`, only the specific activity with `$id` will be deleted. Deleted IDs are also evicted from `$this->activityCache[$userId]`. This method is used when the delete button is pressed in the frontend.

##### `deleteAllActivitiesForUser(string $userId): void`
This method deletes every single activity belonging to a specific user. It uses `ActivityMapper::deleteForUser()` to execute the bulk deletion in the database and resets `$this->activityCache[$userId]`.

##### `findActivityForUserById(string $userId, int $id): ?Activity`
This method finds a specific activity for a user by checking `$this->activityCache[$userId]` first to avoid unnecessary database calls. If the user's cache is already populated, it iterates through it to find the matching ID. If the cache is not populated yet, it falls back to querying the database directly using `findByIdAndUser` from `ActivityMapper`.

##### `findMatchingActivitiesForUser(string $userId, Activity $referenceActivity): array`
This method finds all instances of a recurring activity series by matching cached activities that share the same `parent_activity_id` as the reference activity. If `$referenceActivity->getParentActivityId()` is `null` (meaning the activity is a standalone occurrence or was decoupled via `edit_scope = 'current'`), it intentionally returns strictly `[$referenceActivity]` rather than falling back to field-by-field matching, so a decoupled occurrence can never accidentally overwrite or delete rows belonging to its original recurring series.

### - Controller (`lib/Controller/ActivityController.php`)
#### [lib/Controller/ActivityController.php](../lib/Controller/ActivityController.php)
As mentioned in the API section, the `ActivityController` receives HTTP requests from the Vue.js frontend, enforces CSRF protection on all mutating routes, validates JSON payloads before opening transactions, serializes concurrent user writes via `OCP\Lock\ILockingProvider` + database transactions, and relies on `ActivityService` to process the data and return a JSON response.
**See its docs in [./backend-api.md](./backend-api.md)**
