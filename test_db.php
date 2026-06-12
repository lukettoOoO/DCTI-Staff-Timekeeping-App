<?php
require_once 'lib/Db/Activity.php';
$act = new \OCA\DCTIStaffTimekeepingApp\Db\Activity();
$act->setUserId("admin");
$act->setActivityName("Test");
$act->setStaff("Me");
$act->setLocation("Here");
$act->setType("Curs");
$act->setDay("Monday");
$act->setStartTime("10:00");
$act->setEndTime("12:00");
$act->setDurationHours(2.0);
$act->setParentActivityId(null);
$act->setWeekKey("2026-6-1");
var_dump($act);
