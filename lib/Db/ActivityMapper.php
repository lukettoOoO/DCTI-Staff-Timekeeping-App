<?php

declare(strict_types=1);

namespace OCA\DCTIStaffTimekeepingApp\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class ActivityMapper extends QBMapper {
    public function __construct(IDBConnection $db) {
        parent::__construct($db, 'dctistaff_activities', Activity::class);
    }

    /**
     *  find all activities for a given user
     *  @param string $userId
     * @return array
     * */
    public function findAllForUser(string $userId): array {
        $qb = $this->db->getQueryBuilder();
        $qb->select('*')
            ->from($this->getTableName())
            ->where($qb->expr()->eq('user_id', $qb->createNamedParameter($userId)));

        return $this->findEntities($qb);
    }

    /**
     *  delete all activities for a given user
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