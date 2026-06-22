<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

/**
 * Data Access Layer (DAO) for the application.
 * Handles all direct database interactions (fetch, insert, update, delete) regarding the `Activity` entities.
 * Extends Nextcloud's `QBMapper` to securely map database rows to `Activity` objects using the QueryBuilder.
 */
class ActivityMapper extends QBMapper {
    /**
     * This class is responsible for all database operations related to the Activity entity, such as fetching, inserting, updating and deleting activities in the 'dctistaff_activities' table.
     * A link is created between this mapper and the Activity entity through the constructor, where we specify the table name and the class name of the entity it works with.
     * @param IDBConnection $db - database connection injected by Nextcloud's dependency injection container
     */
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'dctistaff_activities', Activity::class); // this creates the link to the database
    }

    /**
     *  Find all activities for a given user.
     *  @param string $userId
     *  @return array - returns an array of Activity entities that belong to the specified user
     * */
    public function findAllForUser(string $userId): array {
        $qb = $this->db->getQueryBuilder(); // get an instance of QueryBuilder class from the database connection
        $qb->select('*') // select all columns from the table
            ->from($this->getTableName()) // select from the 'dctistaff_activities' table
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId))); // createNamedParameter is used to safely bind parameters to the query and prevent SQL injection

        return $this->findEntities($qb); // findEntities is a method from QBMapper that executes the query and returns an array of entities (findEntities is used only in SELECT queries)
    }

    /**
     *  Delete all activities for a given user.
     *  @param string $userId
     *  @return void
     */
    public function deleteForUser(string $userId): void {
        $qb = $this->db->getQueryBuilder(); // get an instance of QueryBuilder class from the database connection
        $qb->delete($this->getTableName()) // delete from the 'dctistaff_activities' table
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId))); // createNamedParameter is used to safely bind parameters to the query and prevent SQL injection

        $qb->executeStatement(); // executeStatement is used for queries that modify data (like DELETE, UPDATE) and returns the number of affected rows
    }

    // methods like insert, update, delete are inherited from QBMapper and can be used directly

    /**
     * Find a specific activity by its ID and user ID to ensure security.
     * @param int $id - activity id
     * @param string $userId - user id
     * @return Activity - returns the activity with the given id and user id
     */
    public function findByIdAndUser(int $id, string $userId): ?Activity {
        $qb = $this->db->getQueryBuilder(); // get an instance of QueryBuilder class from the database connection
        $qb->select('*') // select all columns from the table
            ->from($this->getTableName()) // select from the 'dctistaff_activities' table
            ->where($qb->expr()->eq('id', $qb->createNamedParameter($id))) // createNamedParameter is used to safely bind parameters to the query and prevent SQL injection
            ->andWhere($qb->expr()->eq('user_id', $qb->createNamedParameter($userId))); // createNamedParameter is used to safely bind parameters to the query and prevent SQL injection
            
        try {
            return $this->findEntity($qb); // findEntity is a method from QBMapper that executes the query and returns the queried entity, by automatically mapping it to an Activity object. This method is only used in SELECT queries. If the entity is not found, it returns null, throwing a DoesNotExistException, which is caught by the try-catch block and null is returned instead.
        } catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
            return null;
        }
    }
}