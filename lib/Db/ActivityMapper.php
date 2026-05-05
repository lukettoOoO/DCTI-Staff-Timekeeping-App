<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\IDBConnection;

class ActivityMapper extends QBMapper {
    /**
     * This class is responsible for all database operations related to the Activity entity, such as fetching, inserting, updating and deleting activities in the 'dctistaff_activities' table.
     * A link is created between this mapper and the Activity entity through the constructor, where we specify the table name and the class name of the entity it works with.
     * @param IDBConnection $db - database connection injected by Nextcloud's dependency injection container
     * @param string $tableName - name of the database table this mapper works with
     * @param string $className - name of the class that represents an entity in the database
     */
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'dctistaff_activities', Activity::class);
    }

    /**
     *  Find all activities for a given user.
     *  @param string $userId
     *  @return array - returns an array of Activity entities that belong to the specified user
     * */
    public function findAllForUser(string $userId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId))); // createNamedParameter is used to safely bind parameters to the query and prevent SQL injection

        return $this->findEntities($qb);
    }

    /**
     *  Delete all activities for a given user.
     *  @param string $userId
     * */
    public function deleteForUser(string $userId): void {
        $qb = $this->db->getQueryBuilder();
        $qb->delete($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));

        $qb->executeStatement();
    }

    // methods like insert, update, delete are inherited from QBMapper and can be used directly
}