<?php

namespace HHK\House;

use HHK\Common;
use HHK\House\Attribute\Attributes;
use HHK\Purchase\RoomRate;
use HHK\SysConst\AttributeTypes;
use HHK\HTMLControls\HTMLContainer;
use HHK\HTMLControls\HTMLInput;
use HHK\CreateMarkupFromDB;
use HHK\SysConst\ResourceStatus;
use HHK\HTMLControls\HTMLTable;
use HHK\HTMLControls\HTMLSelector;
use HHK\sec\Labels;
use HHK\sec\Session;
use HHK\Tables\House\ResourceUseRS;
use HHK\Tables\EditRS;
use HHK\SysConst\ReservationStatus;
use HHK\House\Reservation\ReservationSvcs;
use HHK\House\Room\Room;
use HHK\House\Resource\AbstractResource;
use HHK\House\Attribute\RoomAttribute;
use HHK\House\Resource\ResourceTypes;
use HHK\House\Attribute\ResourceAttribute;
use HHK\Tables\House\RoomRS;
use HHK\SysConst\VisitStatus;
use HHK\SysConst\RoomState;
use HHK\DataTableServer\SSP;
use HHK\Purchase\PriceModel\AbstractPriceModel;

/**
 * ResourceView.php
 *
 * @author    Eric K. Crane <ecrane@nonprofitsoftwarecorp.org>
 * @copyright 2010-2017 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Description of ResourceView
 * @author Eric
 */
class ResourceView
{

    public static function resourceTable(\PDO $dbh)
    {

        $uS = Session::getInstance();

        $rooms = array();

        $attribute = new Attributes($dbh);
        $attrs = $attribute->getAttributesByType(AttributeTypes::Resource);

        $rmAtrStmt = $dbh->prepare("SELECT `idEntity`, `idAttribute` FROM `attribute_entity` WHERE `Type` = :type");
        $rmAtrStmt->execute([':type' => AttributeTypes::Resource]);
        $roomAttrs = $rmAtrStmt->fetchAll(\PDO::FETCH_ASSOC);


        $stmt = $dbh->prepare("SELECT
    '' AS `Edit`,
    `r`.`idResource` AS `Id`,
    `r`.`Title`,
    IFNULL(`g`.`Description`,'') AS `Type`,
    IFNULL(`rm`.`Title`, '') AS `Room`,
    `r`.`Util_Priority` AS `Priority`,
    `r`.`Background_Color` AS `Bkgrd Color`,
    `r`.`Text_Color` AS `Text Color`,
    `r`.`Retired_At` AS `Retired At`,
    IF(DATE(NOW()) >= DATE(`r`.`Retired_At`), 'hhk-retired', '') AS `isRetired`
FROM
    `resource` `r`
        LEFT JOIN
    `gen_lookups` `g` ON `g`.`Table_Name` = 'Resource_Type' AND `g`.`Code` = `r`.`Type`
        LEFT JOIN
    `resource_room` `rr` ON `r`.`idResource` = `rr`.`idResource`
        LEFT JOIN
    `room` `rm` ON `rr`.`idRoom` = `rm`.`idRoom`
ORDER BY `r`.`Retired_At`, `r`.`Title`;");
        $stmt->execute();

        $idResc = 0;
        $numResc = $stmt->rowCount();

        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

            if ($idResc != $r['Id']) {

                $r["Retired At"] = (!empty($r["Retired At"]) ? (new \DateTime($r["Retired At"]))->format('M j, Y') : "");

                $ra = array();
                foreach ($roomAttrs as $ras) {
                    if ($ras['idEntity'] == $r['Id']) {
                        $ra[$ras['idAttribute']] = 'x';
                    }
                }

                foreach ($attrs as $a) {
                    $r[$a['Title']] = (isset($ra[$a['idAttribute']]) ? HTMLContainer::generateMarkup('span', '', array('class' => 'ui-icon ui-icon-check')) . HTMLContainer::generateMarkup('span', 'x', array('class' => 'hhk-printmedia')) : '');
                }

                $r['Edit'] = HTMLInput::generateMarkup('', array('id' => $r['Id'] . 'rebtn', 'name' => $r['Id'], 'type' => 'button', 'data-enty' => 'resc', 'class' => 'reEditBtn ui-icon ui-icon-pencil', 'style' => 'width:20px;height:20px;margin-right:.5em;display:inline;', 'title' => 'Edit This Resource'));

                $r['Status'] = HTMLInput::generateMarkup('', array('id' => $r['Id'] . 'reStatbtn', 'name' => $r['Id'], 'type' => 'button', 'data-enty' => 'resc', 'data-title' => $r['Title'], 'class' => 'reStatBtn ui-icon ui-icon-wrench', 'style' => 'width:20px;height:20px;margin-left:.5em;display:inline;', 'title' => 'View Status Events'));

                if ($uS->Room_Colors != "room") {
                    unset($r["Bkgrd Color"]);
                    unset($r["Text Color"]);
                }

                $rooms[] = $r;

            } else {
                // collect room numbers
                $rm = array_pop($rooms);
                $rm['Room'] .= ', ' . $r['Room'];
                $rooms[] = $rm;
            }

            $idResc = $r['Id'];
        }

        // New Room
        $newRow = array(
            'Edit' => HTMLInput::generateMarkup('New', array('id' => '0btnreNew', 'name' => '0', 'type' => 'button', 'data-enty' => 'resc', 'class' => 'reNewBtn')),
            'Id' => '',
            'Title' => '',
            'Type' => '',
            'Room' => '',
            'Priority' => '',
            'Bkgrd Color' => '',
            'Text Color' => '',
            'Retired_At' => '',
            'status' => ''
        );

        if ($uS->Room_Colors != "room") {
            unset($newRow["Bkgrd Color"]);
            unset($newRow["Text Color"]);
        }


        $rooms[] = $newRow;

        return HTMLContainer::generateMarkup('h3', 'Showing ' . $numResc . ' Resources') . CreateMarkupFromDB::generateHTML_Table($rooms, 'tblresc', 'isRetired');

    }

    public static function roomTable(\PDO $dbh, $keyDeposit = FALSE, $payGW = '')
    {

        $uS = Session::getInstance();
        $rooms = array();
        // Get labels
        $labels = Labels::getLabels();

        $attribute = new Attributes($dbh);
        $attrs = $attribute->getAttributesByType(AttributeTypes::Room);

        $rmAtrStmt = $dbh->prepare("SELECT `idEntity`, `idAttribute` FROM `attribute_entity` WHERE `Type` = :type");
        $rmAtrStmt->execute([':type' => AttributeTypes::Room]);
        $roomAttrs = $rmAtrStmt->fetchAll(\PDO::FETCH_ASSOC);

        $depositCol = '';
        $depositTitle = $labels->getString('resourceBuilder', 'keyDepositLabel', 'Deposit');

        if ($keyDeposit) {
            $depositCol .= ", `g5`.`Description` AS `$depositTitle` ";
        }

        if ($payGW != '') {
            $depositCol .= ", IFNULL(`l`.`Merchant`, '') AS `Merchant` ";
        }

        $phoneLabel = $labels->getString("ResourceBuilder","RoomPhone","Phone");

        $stmt = $dbh->prepare("SELECT '' AS `Edit`, `r`.`idRoom` AS `Id`, `r`.`Title`, `g`.`Description` AS `Type`, `g3`.`Description` AS `Category`, `g7`.`Description` AS `Report Category`, `r`.`Max_Occupants` AS `Max Occupancy`, `r`.`Standard_Occupants` AS `Standard Occupancy`,
`r`.`Floor`, `r`.`Phone` AS `$phoneLabel`, `g4`.`Description` AS `Static Rate`, IFNULL(`rr`.`Title`, '') AS `Default Rate` , `g6`.`Description` AS `Clean Cycle`, IF(COUNT(`rcr`.`idResource_room`) = COUNT(`resc`.`idResource`), 'hhk-retired', '') AS `isRetired` $depositCol
FROM `room` `r`
LEFT JOIN `gen_lookups` `g` ON `g`.`Table_Name`='Room_Type' AND `g`.`Code` = `r`.`Type`
LEFT JOIN `gen_lookups` `g3` ON `g3`.`Table_Name`='Room_Category' AND `g3`.`Code`=`r`.`Category`
LEFT JOIN `gen_lookups` `g4` ON `g4`.`Table_Name`='Static_Room_Rate' AND `g4`.`Code`=`r`.`Rate_Code`
LEFT JOIN `gen_lookups` `g5` ON `g5`.`Table_Name`='Key_Deposit_Code' AND `g5`.`Code`=`r`.`Key_Deposit_Code`
LEFT JOIN `gen_lookups` `g6` ON `g6`.`Table_Name` = 'Room_Cleaning_Days' AND `g6`.`Code` = `r`.`Cleaning_Cycle_Code`
LEFT JOIN `gen_lookups` `g7` ON `g7`.`Table_Name` = 'Room_Rpt_Cat' AND `g7`.`Code` = `r`.`Report_Category`
LEFT JOIN `location` `l` ON `r`.`idLocation` = `l`.`idLocation`
LEFT JOIN `room_rate` `rr` ON `r`.`Default_Rate_Category` = `rr`.`FA_Category` AND `rr`.`Status` = 'a'
LEFT JOIN `resource_room` `rcr` ON `r`.`idRoom` = `rcr`.`idRoom`
LEFT JOIN `resource` `resc` ON `rcr`.`idResource` = `resc`.`idResource` AND DATE(NOW()) >= DATE(`resc`.`Retired_At`)
GROUP BY `r`.`idRoom`
ORDER BY `r`.`Title`;");
        $stmt->execute();

        $numResc = $stmt->rowCount();

        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

            $ra = array();
            foreach ($roomAttrs as $ras) {
                if ($ras['idEntity'] == $r['Id']) {
                    $ra[$ras['idAttribute']] = 'x';
                }
            }

            foreach ($attrs as $a) {
                $r[$a['Title']] = (isset($ra[$a['idAttribute']]) ? HTMLContainer::generateMarkup('span', '', array('class' => 'ui-icon ui-icon-check')) . HTMLContainer::generateMarkup('span', 'x', array('class' => 'hhk-printmedia')) : '');
            }

            $r['Edit'] = HTMLInput::generateMarkup('', array('id' => $r['Id'] . 'rmbtn', 'name' => $r['Id'], 'type' => 'button', 'data-enty' => 'room', 'class' => 'reEditBtn ui-icon ui-icon-pencil', 'style' => 'width:20px;height:20px;margin-right:.5em;display:inline;', 'title' => 'Edit This Room'));


            $rooms[] = $r;
        }


        // New Room
        $newRow = array(
            'Edit' => HTMLInput::generateMarkup('New', array('id' => '0btnrmNew', 'name' => '0', 'type' => 'button', 'data-enty' => 'room', 'class' => 'reNewBtn')),
            'Id' => '',
            'Title' => '',
            'Type' => '',
            'Category' => '',
            'Report Category' => '',
            'Max' => '',
            'Standard Occupants' => '',
            'Floor' => '',
            $labels->getString("ResourceBuilder","RoomPhone","Phone") => '',
            'Static Rate' => '',
            'Default Rate' => '',
            'Clean Cycle' => ''
        );

        if ($keyDeposit) {
            $newRow[$depositTitle] = '';
        }

        if ($payGW != '') {
            $newRow['Merchant'] = '';
        }

        foreach ($attrs as $a) {
            $newRow[$a['Title']] = '';
        }


        $rooms[] = $newRow;  // array('Edit' => HTMLInput::generateMarkup('New', array('id'=>'0btnrmNew', 'name'=>'0', 'type'=>'button', 'data-enty'=>'room', 'class'=>'reNewBtn')));


        return HTMLContainer::generateMarkup('h3', 'Showing ' . $numResc . ' Rooms') . CreateMarkupFromDB::generateHTML_Table($rooms, 'tblroom', 'isRetired');

    }

    public static function saveResc_Room(\PDO $dbh, $id, $type, $post, $user, $showPartitions, $keyDeposit)
    {

        if ($type == 'room') {

            return self::saveRoom($dbh, $id, $post, $user, $keyDeposit);

        } else if ($type == 'resc') {

            return self::saveResc($dbh, $id, $post, $user, $showPartitions);
        }

        return array("error" => 'Bad Builder Parameters');

    }

    public static function getStatusEvents(\PDO $dbh, $id, $type, $title, $resourceStatuses, $oosCodes)
    {

        $id = intval($id, 10);

        if ($id < 1) {
            return array('error' => 'Invalid resource id: ' . $id);
        }

        if ($type == 'resc') {
            $whid = 'idResource';
            $title = 'Room ' . $title;
        } else {
            $whid = 'idRoom';
            $title = 'Room ' . $title;
        }

        // Remove "Available" from resource statusus
        $rStts = array();
        foreach ($resourceStatuses as $r) {
            if ($r[0] != ResourceStatus::Available) {
                $rStts[$r[0]] = $r;
            }
        }

        $stmt = $dbh->prepare("SELECT * FROM `resource_use` WHERE `$whid` = :id ORDER BY `Start_Date` DESC");
        $stmt->execute([':id' => $id]);


        /* var \HTMLTable */
        $tbl = new HTMLTable();

        // New event
        $tbl->addBodyTr(
            HTMLTable::makeTd('New:')
            . HTMLTable::makeTd(HTMLInput::generateMarkup('', array('name' => 'txtstart[0]', 'class' => 'ckdate')))
            . HTMLTable::makeTd(HTMLInput::generateMarkup('', array('name' => 'txtend[0]', 'class' => 'ckdate')))
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup($rStts, '', TRUE),
                array('name' => 'selStatus[0]')
            ))
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup($oosCodes, '', TRUE),
                array('name' => 'selOos[0]')
            ))
            . HTMLTable::makeTd(HTMLInput::generateMarkup('', array('name' => 'txtNotes[0]')))
            . HTMLTable::makeTd('', array('colspan' => '2'))
        );

        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

            $tbl->addBodyTr(
                HTMLTable::makeTd(HTMLInput::generateMarkup('', array('name' => 'cbDel[' . $r['idResource_use'] . ']', 'type' => 'checkbox')))
                . HTMLTable::makeTd(HTMLInput::generateMarkup($r['Start_Date'] == '' ? '' : date('M j, Y', strtotime($r['Start_Date'])), array('name' => 'txtstart[' . $r['idResource_use'] . ']', 'class' => 'ckdate')))
                . HTMLTable::makeTd(HTMLInput::generateMarkup($r['End_Date'] == '' ? '' : date('M j, Y', strtotime($r['End_Date'])), array('name' => 'txtend[' . $r['idResource_use'] . ']', 'class' => 'ckdate')))
                . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                    HTMLSelector::doOptionsMkup($rStts, $r['Status'], FALSE),
                    array('name' => 'selStatus[' . $r['idResource_use'] . ']')
                ))
                . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                    HTMLSelector::doOptionsMkup($oosCodes, $r['OOS_Code'], TRUE),
                    array('name' => 'selOos[' . $r['idResource_use'] . ']')
                ))
                . HTMLTable::makeTd(HTMLInput::generateMarkup($r["Notes"], array('name' => 'txtNotes[' . $r['idResource_use'] . ']')))
                . HTMLTable::makeTd($r['Updated_By'])
                . HTMLTable::makeTd($r['Last_Updated'] == '' ? '' : date('M j, Y H:i', strtotime($r['Last_Updated'])))
            );
        }


        $tbl->addHeaderTr(HTMLTable::makeTh('Delete') . HTMLTable::makeTh('Start') . HTMLTable::makeTh('End') . HTMLTable::makeTh('Status') . HTMLTable::makeTh('Reason') . HTMLTable::makeTh('Notes') . HTMLTable::makeTh('User') . HTMLTable::makeTh('Last Updated'));

        $mkup = HTMLContainer::generateMarkup('div', HTMLContainer::generateMarkup('h3', $title) . HTMLContainer::generateMarkup('form', $tbl->generateMarkup(), array('name' => 'statForm')), array('style' => 'font-size:.9em; max-height: 450px; overflow: auto;'));
        return array('tbl' => $mkup);

    }

    public static function saveStatusEvents(\PDO $dbh, $idResource, $type, $post)
    {

        $uS = Session::getInstance();
        $reload = FALSE;
        $reply = '';
        $id = intval($idResource, 10);

        foreach ($post['selStatus'] as $k => $v) {

            $startDate = filter_var($post['txtstart'][$k], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $endDate = filter_var($post['txtend'][$k], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $stat = filter_var($v, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $oosCode = filter_var($post['selOos'][$k], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $notes = filter_var($post['txtNotes'][$k], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $idRescUse = intval($k, 10);

            if ($idRescUse == 0 && ($stat == '' || $startDate == '' || $endDate == '')) {
                continue;
            }

            $ruRs = new ResourceUseRS();

            if ($idRescUse > 0) {
                $ruRs->idResource_use->setStoredVal($idRescUse);
                $rows = EditRS::select($dbh, $ruRs, array($ruRs->idResource_use));

                if (count($rows) > 0) {
                    EditRS::loadRow($rows[0], $ruRs);
                } else {
                    return array('error' => 'Status Event not found. ');
                }

                // Delete?
                if (isset($post['cbDel'][$k])) {
                    EditRS::delete($dbh, $ruRs, array($ruRs->idResource_use));
                    $reload = TRUE;
                    continue;
                }
            }

            $stDT = new \DateTime($startDate);
            $enDT = new \DateTime($endDate);

            // Check for resource in use
            $query = "SELECT
    `r`.`idResource`
FROM
    `reservation` `r`
WHERE
CASE WHEN `r`.`Status` = :stStaying THEN
		DATE(`r`.`Actual_Arrival`) < DATE(:rsend)
                AND DATE(datedefaultnow(`r`.`Expected_Departure`)) > DATE(:dtstart)
	WHEN `r`.`Status` = :stCheckedout THEN
        DATE(`r`.`Actual_Arrival`) < DATE(:dtend)
        AND DATE(`r`.`Actual_Departure`) > DATE(:start)
        AND DATEDIFF(`r`.`Actual_Departure`, `r`.`Actual_Arrival`) > 0
	ELSE 1=2
END
UNION
SELECT
    `resc`.`idResource`
FROM `resource` `resc`
WHERE
    `resc`.`Retired_At` IS NOT NULL
    AND DATE(`resc`.`Retired_At`) <= DATE(:retend)
UNION
SELECT
    `ru`.`idResource`
FROM `resource_use` `ru`
WHERE
    `ru`.`idResource_use` != :idRu
    AND DATE(`ru`.`Start_Date`) < DATE(:ruend)
    AND IFNULL(DATE(`ru`.`End_Date`), DATE(NOW())) > DATE(:rustart)";

            $stmt = $dbh->prepare($query);
            $stmt->execute(array(
                ':idRu' => $idRescUse,
                ':start' => $stDT->format('Y-m-d'),
                ':dtstart' => $stDT->format('Y-m-d'),
                ':dtend' => $enDT->format('Y-m-d'),
                ':rsend' => $enDT->format('Y-m-d'),
                ':rustart' => $stDT->format('Y-m-d'),
                ':ruend' => $enDT->format('Y-m-d'),
                ':retend' => $enDT->format('Y-m-d'),
                ':stStaying' => ReservationStatus::Staying,
                ':stCheckedout' => ReservationStatus::Checkedout,
            ));

            $inUse = FALSE;

            while ($r = $stmt->fetch(\PDO::FETCH_NUM)) {
                if ($r[0] == $id) {
                    $inUse = TRUE;
                }
            }

            if ($inUse) {

                if ($idRescUse == 0) {
                    $reply .= 'An existing reservation or room status record conflicts with the dates entered.  ';
                }
                continue;
            }

            $ruRs->Start_Date->setNewVal($stDT->format('Y-m-d 10:00:00'));
            $ruRs->End_Date->setNewVal($enDT->format('Y-m-d 10:00:00'));

            if ($type == 'resc') {

                $ruRs->idResource->setNewVal($id);
                $ruRs->Status->setNewVal($stat);
                $ruRs->OOS_Code->setNewVal($oosCode);
                $ruRs->Notes->setNewVal($notes);

            } else if ($type == 'room') {
                $reply .= 'Room status is unsupported.  ';
                continue;
            }

            $ruRs->Last_Updated->setNewVal(date('Y-m-d H:i:s'));
            $ruRs->Updated_By->setNewVal($uS->username);

            $enDT->setTime(10, 0, 0);
            $stDT->setTime(10, 0, 0);
            $now = new \DateTime();
            $now->setTime(10, 0, 0);

            $moveResv = FALSE;

            if ($enDT >= $now) {
                $moveResv = TRUE;
            }

            if ($idRescUse > 0) {
                // Update
                $num = EditRS::update($dbh, $ruRs, array($ruRs->idResource_use));
                if ($num > 0) {
                    $reload = TRUE;
                    if ($moveResv) {
                        $reply .= ReservationSvcs::moveResvAway($dbh, $stDT, $enDT, $id, $uS->username);
                    }
                }

            } else {
                //Insert
                $idRescUse = EditRS::insert($dbh, $ruRs);
                $reload = TRUE;
                if ($moveResv) {
                    $reply .= ReservationSvcs::moveResvAway($dbh, $stDT, $enDT, $id, $uS->username);
                }
            }
        }

        return array('reload' => $reload, 'msg' => $reply);
    }

    public static function deleteResc_Room(\PDO $dbh, $id, $type, $user)
    {


        if ($type == 'room') {

            // Delete Room
            if ($id > 0) {

                $room = new Room($dbh, $id);

                if ($room->deleteRoom($dbh, $user)) {

                    return array('success' => 'Room Deleted.');
                }

                return array('error' => 'Room not deleted.');

            }


        } else if ($type == 'resc') {

            // Delete Resource
            if ($id > 0) {

                $resc = AbstractResource::getResourceObj($dbh, $id);

                if ($resc->deleteResource($dbh, $user)) {
                    return array('success' => 'Resource Deleted.');
                }

                return array('error' => 'Resource not deleted.');

            }

        }

    }

    public static function saveRoom(\PDO $dbh, $idRoom, $post, $user, $keyDeposit)
    {

        $uS = Session::getInstance();
        $room = new Room($dbh, $idRoom);
        $rTitle = '';

        // alias
        $roomRs = $room->getRoomRS();

        if (isset($post['txtReTitle'])) {
            $rTitle = filter_var($post['txtReTitle'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $roomRs->Title->setNewVal($rTitle);
        }


        if ($rTitle == '') {
            return array("roomList" => self::roomTable($dbh, $keyDeposit));
        }

        if (isset($post['txtPhone'])) {
            $roomRs->Phone->setNewVal(filter_var($post['txtPhone'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }

        if (isset($post['txtFloor'])) {
            $roomRs->Floor->setNewVal(filter_var($post['txtFloor'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }

        if (isset($post['txtRePriority'])) {
            $roomRs->Util_Priority->setNewVal(filter_var($post['txtRePriority'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }

        if (isset($post['txtKing'])) {
            $roomRs->Beds_King->setNewVal(intval(filter_var($post['txtKing'], FILTER_SANITIZE_NUMBER_INT), 10));
        }

        if (isset($post['txtQueen'])) {
            $roomRs->Beds_Queen->setNewVal(intval(filter_var($post['txtQueen'], FILTER_SANITIZE_NUMBER_INT), 10));
        }

        if (isset($post['txtFull'])) {
            $roomRs->Beds_Full->setNewVal(intval(filter_var($post['txtFull'], FILTER_SANITIZE_NUMBER_INT), 10));
        }

        if (isset($post['txtTwin'])) {
            $roomRs->Beds_Twin->setNewVal(intval(filter_var($post['txtTwin'], FILTER_SANITIZE_NUMBER_INT), 10));
        }

        if (isset($post['txtMax'])) {
            $roomRs->Max_Occupants->setNewVal(intval(filter_var($post['txtMax'], FILTER_SANITIZE_NUMBER_INT), 10));
        }

        if (isset($post['txtStdOcc'])) {
            $roomRs->Standard_Occupants->setNewVal(max(0, intval(filter_var($post['txtStdOcc'], FILTER_SANITIZE_NUMBER_INT), 10)));
        }

        if (isset($post['selReType'])) {
            $roomRs->Type->setNewVal(filter_var($post['selReType'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }

        if (isset($post['selReCategory'])) {
            $roomRs->Category->setNewVal(filter_var($post['selReCategory'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }

        if (isset($post['selRptCategory'])) {
            $roomRs->Report_Category->setNewVal(filter_var($post['selRptCategory'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }
        if (isset($post['selRateCode'])) {
            $code = filter_var($post['selRateCode'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $roomRs->Rate_Code->setNewVal($code);

        }

        if (isset($post['selRateCat'])) {
            $code = filter_var($post['selRateCat'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $roomRs->Default_Rate_Category->setNewVal($code);

        }

        if (isset($post['selLocId'])) {
            $idLoc = intval(filter_var($post['selLocId'], FILTER_SANITIZE_NUMBER_INT));
            $roomRs->idLocation->setNewVal($idLoc);
        }

        if (isset($post['selKeyCode'])) {
            $code = filter_var($post['selKeyCode'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $roomRs->Key_Deposit_Code->setNewVal($code);

        }

        if (isset($post['selCleanCode'])) {
            $code = filter_var($post['selCleanCode'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $roomRs->Cleaning_Cycle_Code->setNewVal($code);

        }

        if (isset($post['selVisitCode'])) {
            $code = filter_var($post['selVisitCode'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            $roomRs->Visit_Fee_Code->setNewVal($code);

        }

        if (isset($post['selReClean'])) {
            $room->setStatus(filter_var($post['selReClean'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }

        $room->saveRoom($dbh, $user);


        // Run through the posts to find any attributes
        $capturedAttributes = array();
        foreach ($post as $k => $p) {

            if (stristr($k, 'cbat_')) {

                $parts = explode('_', $k);

                $capturedAttributes[intval($parts[1])] = intval($parts[1]);

            }
        }

        $roomAttr = new RoomAttribute($dbh, $room->getIdRoom());
        $roomAttr->saveAttributes($dbh, $capturedAttributes);

        return array("roomList" => self::roomTable($dbh, $keyDeposit, $uS->PaymentGateway));
    }

    public static function saveResc(\PDO $dbh, $idResc, $post, $username, $showPartitions)
    {

        $rType = '';
        $rTitle = '';

        if (isset($post["selReType"])) {
            $rType = filter_var($post["selReType"], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        }

        /* @var $resc AbstractResource */
        $resc = AbstractResource::getResourceObj($dbh, $idResc, $rType);

        if (is_null($resc)) {
            return array("error" => 'Resource not found');
        }

        if (isset($post["txtReTitle"])) {
            $rTitle = filter_var($post["txtReTitle"], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $resc->resourceRS->Title->setNewVal($rTitle);
        }

        if ($rTitle == '') {
            return array("rescList" => self::resourceTable($dbh));
        }

        if (isset($post["selReType"])) {
            $resc->resourceRS->Type->setNewVal(filter_var($post["selReType"], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }
        if (isset($post["txtRePriority"])) {
            $resc->resourceRS->Util_Priority->setNewVal(filter_var($post["txtRePriority"], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }
        if (isset($post['txtReBgc'])) {
            $resc->resourceRS->Background_Color->setNewVal(filter_var($post['txtReBgc'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }
        if (isset($post['txtReBc'])) {
            $resc->resourceRS->Border_Color->setNewVal(filter_var($post['txtReBc'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }
        if (isset($post['txtReTc'])) {
            $resc->resourceRS->Text_Color->setNewVal(filter_var($post['txtReTc'], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        }
        if (isset($post['txtRetired'])) {
            $retiredAt = filter_var($post['txtRetired'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            if ($retiredAt == '') {
                // saved with the rest of the record by saveRecord() below
                $resc->resourceRS->Retired_At->setNewVal(null);
            } else {
                try {
                    $retiredDT = new \DateTime($retiredAt);
                    $resc->resourceRS->Retired_At->setNewVal($retiredDT->format("Y-m-d H:i:s"));
                } catch (\Exception $e) {

                }
            }
        }

        $setUna = FALSE;
        if ($resc->isNewResource() && isset($post['cbSetUna'])) {
            // Set resource unavailable
            $setUna = TRUE;
        }

        $resc->saveRecord($dbh, $username);


        // Set new resource unavailable
        if ($setUna) {
            // set resource unavailable
            $ruRs = new ResourceUseRS();

            $now = new \DateTime();
            $now->add(new \DateInterval('P1Y'));

            $ruRs->Start_Date->setNewVal('2010-01-01');
            $ruRs->End_Date->setNewVal($now->format('Y-m-d'));
            $ruRs->idResource->setNewVal($resc->getIdResource());
            $ruRs->Status->setNewVal(ResourceStatus::Unavailable);

            $ruRs->Last_Updated->setNewVal(date('Y-m-d H:i:s'));
            $ruRs->Updated_By->setNewVal($username);

            EditRS::insert($dbh, $ruRs);

        }

        // Run through the posts to find any attributes
        $capturedAttributes = array();
        foreach ($post as $k => $p) {

            if (stristr($k, 'cbat_')) {

                $parts = explode('_', $k);

                $capturedAttributes[intval($parts[1])] = intval($parts[1]);

            }
        }

        $rescAttr = new ResourceAttribute($dbh, $resc->getIdResource());
        $rescAttr->saveAttributes($dbh, $capturedAttributes);


        // Linked rooms
        if (isset($post['selRooms'])) {

            $roomId = intval(filter_var($post['selRooms'], FILTER_SANITIZE_NUMBER_INT));

            $resc->saveRooms($dbh, $roomId);

        }

        return array("rescList" => self::resourceTable($dbh));

    }

    public static function roomDialog(\PDO $dbh, $idRoom, $roomTypes, $roomCategories, $reportCategories, $rateCodes, $keyDepositCodes, $keyDeposit)
    {

        $uS = Session::getInstance();

        $roomRs = new RoomRS();
        $roomRs->idRoom->setStoredVal($idRoom);

        if ($idRoom > 0) {
            $rows = EditRS::select($dbh, $roomRs, array($roomRs->idRoom));
            if (count($rows) != 1) {
                return array('error' => 'Room not found.');
            }

            EditRS::loadRow($rows[0], $roomRs);
        }

        $cleaningCodes = Common::readGenLookupsPDO($dbh, 'Room_Cleaning_Days');

        $room = new Room($dbh, 0, $roomRs);

        $rateCategories = RoomRate::makeSelectorOptions(AbstractPriceModel::priceModelFactory($dbh, $uS->RoomPriceModel));


        $cls = 'rmSave' . $room->getIdRoom();

        $saveBtn = HTMLInput::generateMarkup('Save', array('id' => 'savebtn', 'class' => 'mr-2', 'data-id' => $room->getIdRoom(), 'data-type' => 'room', 'data-cls' => $cls, 'type' => 'button'));
        $saveBtn .= HTMLInput::generateMarkup('Cancel', array('id' => 'cancelbtn', 'style' => 'margin-top:.2em;', 'data-id' => $room->getIdRoom(), 'data-type' => 'room', 'data-cls' => $cls, 'type' => 'button'));

        $tr = HTMLTable::makeTd($saveBtn) . HTMLTable::makeTd($room->getIdRoom())
            . HTMLTable::makeTd(HTMLInput::generateMarkup($room->getTitle(), array('id' => 'txtReTitle', 'size' => '12', 'class' => $cls)))
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup($roomTypes, $room->getType(), TRUE),
                array('id' => 'selReType', 'class' => $cls)
            ))
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup($roomCategories, $room->getRoomCategory(), TRUE),
                array('id' => 'selReCategory', 'class' => $cls)
            ))
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup($reportCategories, $room->getReportCategory(), TRUE),
                array('id' => 'selRptCategory', 'class' => $cls)
            ))
            // max occ
            . HTMLTable::makeTd(HTMLInput::generateMarkup($room->getMaxOccupants(), array('id' => 'txtMax', 'class' => $cls, 'size' => '3')))
            // standard occupants
            . HTMLTable::makeTd(HTMLInput::generateMarkup($room->getStandardOccupants(), array('id' => 'txtStdOcc', 'class' => $cls, 'size' => '3')))
            . HTMLTable::makeTd(HTMLInput::generateMarkup($roomRs->Floor->getStoredVal(), array('id' => 'txtFloor', 'class' => $cls, 'size' => '4')))
            // phone
            . HTMLTable::makeTd(HTMLInput::generateMarkup($roomRs->Phone->getStoredVal(), array('id' => 'txtPhone', 'name' => 'txtPhone', 'type' => 'text', 'autocomplete' => "off", 'class' => $cls . ' hhk-phoneInput', 'size' => '10')))
            // Static rate
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup(HTMLSelector::removeOptionGroups($rateCodes), $room->getRateCode(), FALSE),
                array('id' => 'selRateCode', 'class' => $cls)
            ))
            // Default rate category
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup(HTMLSelector::removeOptionGroups($rateCategories), $room->getDefaultRateCategory(), TRUE),
                array('id' => 'selRateCat', 'class' => $cls)
            ))
            // Cleaning days
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup(HTMLSelector::removeOptionGroups($cleaningCodes), $room->getCleaningCycleCode(), FALSE),
                array('id' => 'selCleanCode', 'class' => $cls)
            ));

        if ($keyDeposit) {
            $tr .= HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup(HTMLSelector::removeOptionGroups($keyDepositCodes), $room->getKeyDepositCode(), FALSE),
                array('id' => 'selKeyCode', 'class' => $cls)
            ));
        }

        if ($uS->PaymentGateway != '') {

            $gstmt = $dbh->prepare("SELECT `idLocation`, `Title` FROM `location` WHERE IFNULL(`Merchant`, '') != '';");
            $gstmt->execute();
            $ccGateways = $gstmt->fetchAll(\PDO::FETCH_NUM);

            $opts = array();

            // Furn into options
            foreach ($ccGateways as $l) {
                $opts[] = array(0 => $l[0], 1 => ucfirst($l[1]));
            }

            $tr .= HTMLTable::makeTd(HTMLSelector::generateMarkup(
                HTMLSelector::doOptionsMkup($opts, $room->getIdLocation(), FALSE),
                array('id' => 'selLocId', 'class' => $cls)
            ));

        }

        $roomAttr = new RoomAttribute($dbh, $room->getIdRoom());
        $rattribute = $roomAttr->getAttributes();

        foreach ($rattribute as $a) {

            $parms = array('id' => 'cbat_' . $a['idAttribute'], 'type' => 'checkbox', 'data-idat' => $a['idAttribute'], 'class' => $cls);

            if ($a['isActive'] > 0) {
                $parms['checked'] = 'checked';
            }

            $tr .= HTMLTable::makeTd(HTMLInput::generateMarkup('', $parms), array('style' => 'text-align:center;'));
        }


        return array('row' => $tr);
    }

    public static function resourceDialog(\PDO $dbh, $idResc, $resourceTypes, $hospitals)
    {

        $uS = Session::getInstance();

        $resc = AbstractResource::getResourceObj($dbh, $idResc, ResourceTypes::Room);

        $cls = 'reDiag' . $resc->getIdResource();

        $saveBtn = HTMLInput::generateMarkup('Save', array('id' => 'savebtn', 'class' => 'mr-2', 'data-id' => $resc->getIdResource(), 'data-type' => 'resc', 'data-cls' => $cls, 'type' => 'button'));
        $saveBtn .= HTMLInput::generateMarkup('Cancel', array('id' => 'cancelbtn', 'style' => 'margin-top:.2em;', 'type' => 'button'));

        // New Resource?
        $stat = HTMLTable::makeTd();
        if ($resc->isNewResource()) {
            $stat = HTMLTable::makeTd(HTMLInput::generateMarkup('', array('id' => 'cbSetUna', 'type' => 'checkbox', 'class' => $cls, 'title' => 'Check to set room as unavailable from the beginning of time. '))
                . HTMLContainer::generateMarkup('label', 'Set Unavailable', array('for' => 'cbSetUna', 'style' => 'margin-left:.3em;')));
        }

        $partition = '';
        if ($resc->getType() == ResourceTypes::Partition) {
            $partition = HTMLTable::makeTd(HTMLInput::generateMarkup($resc->getMaxOccupants(), array('id' => 'txtPartSize', 'class' => $cls, 'size' => '3')));
        }

        // Get rooms
        $stmt = $dbh->prepare("SELECT `idRoom` AS `Code`, `Title` FROM `room` ORDER BY `Title`");
        $stmt->execute();

        $options = array();
        while ($r = $stmt->fetch()) {

            $options[$r['Code']] = $r;
        }

        $rms = $resc->getRooms();
        $useRooms = array();
        foreach ($rms as $k => $x) {
            $useRooms[] = $k;
        }

        $retiredAt = ($resc->getRetiredAtDT() instanceof \DateTimeInterface ? $resc->getRetiredAtDT()->format("M j, Y") : '');

        $tr = HTMLTable::makeTd($saveBtn) . HTMLTable::makeTd($resc->getIdResource())
            . HTMLTable::makeTd(HTMLInput::generateMarkup($resc->getTitle(), array('id' => 'txtReTitle', 'size' => '10', 'class' => $cls)))
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(HTMLSelector::doOptionsMkup(HTMLSelector::removeOptionGroups($resourceTypes), $resc->getType(), TRUE), array('id' => 'selReType', 'class' => $cls)))
            . HTMLTable::makeTd(HTMLSelector::generateMarkup(HTMLSelector::doOptionsMkup($options, $useRooms, TRUE), array('id' => 'selRooms', 'class' => $cls)))
            . HTMLTable::makeTd(HTMLInput::generateMarkup($resc->getUtilPriority(), array('id' => 'txtRePriority', 'class' => $cls, 'size' => '7')))
            . ($uS->Room_Colors == "room" ?
                HTMLTable::makeTd(HTMLInput::generateMarkup($resc->resourceRS->Background_Color->getStoredVal(), array('id' => 'txtReBgc', 'class' => $cls, 'size' => '8')))
                . HTMLTable::makeTd(HTMLInput::generateMarkup($resc->resourceRS->Text_Color->getStoredVal(), array('id' => 'txtReTc', 'class' => $cls, 'size' => '8')))
                : '')
            . HTMLTable::makeTd(HTMLInput::generateMarkup($retiredAt, array('id' => 'txtRetired', 'size' => '15', 'class' => "ckdate " . $cls)))
            . $partition . $stat;

        $rescAttr = new ResourceAttribute($dbh, $resc->getIdResource());
        $rattribute = $rescAttr->getAttributes();

        foreach ($rattribute as $a) {

            $parms = array('id' => 'cbat_' . $a['idAttribute'], 'type' => 'checkbox', 'data-idat' => $a['idAttribute'], 'class' => $cls);


            if ($a['isActive'] > 0) {
                $parms['checked'] = 'checked';
            }

            $tr .= HTMLTable::makeTd(HTMLInput::generateMarkup('', $parms), array('style' => 'text-align:center;'));
        }

        return array('row' => $tr);
    }

    /**
     * Summary of dirtyOccupiedRooms: Implements the automatic Cleaning Cycle for each occupied room
     *
     * @param \PDO $dbh
     * @return void
     */
    public static function dirtyOccupiedRooms(\PDO $dbh)
    {

        $cleanDays = Common::readGenLookupsPDO($dbh, 'Room_Cleaning_Days');

        $today = new \DateTime();
        $today->setTime(0, 0, 0);

        $stmt = $dbh->prepare("SELECT
    `r`.*,
    `v`.`idVisit`,
    IFNULL(`v`.`Arrival_Date`, '') AS `Arrival`
FROM
    `room` `r`
        LEFT JOIN
    `resource_room` `rr` ON `r`.`idRoom` = `rr`.`idRoom`
        JOIN
    `visit` `v` ON `rr`.`idResource` = `v`.`idResource` AND `v`.`Status` = :status;");
        $stmt->execute([':status' => VisitStatus::CheckedIn]);

        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

            $roomRs = new RoomRs();
            EditRS::loadRow($r, $roomRs);
            $rm = new Room($dbh, 0, $roomRs);

            // Put dirty if room active for longer than days.
            if ($r['idVisit'] > 0 && ($r['Status'] == RoomState::Clean || $r['Status'] == RoomState::Ready) && isset($cleanDays[$rm->getCleaningCycleCode()])) {

                $arrDT = $today;
                $lastCleanedDT = $today;

                if ($r['Arrival'] != '') {
                    $arrDT = new \DateTime($r['Arrival']);
                    $arrDT->setTime(0, 0, 0);
                }

                if ($r['Last_Cleaned'] != '') {
                    $lastCleanedDT = new \DateTime($r['Last_Cleaned']);
                    $lastCleanedDT->setTime(0, 0, 0);
                } else {
                    $lastCleanedDT = $arrDT;
                }

                // Start from the visit date if cleaned earlier...
                if ($arrDT > $lastCleanedDT) {
                    $lastCleanedDT = $arrDT;
                }

                $cycleDays = intval($cleanDays[$rm->getCleaningCycleCode()][2], 10);

                if ($cycleDays > 0 && $today->diff($lastCleanedDT, TRUE)->days >= $cycleDays) {
                    // Set room dirty
                    $rm->putDirty();
                    $rm->saveRoom($dbh, 'CleanCycle', TRUE);
                }
            }
        }
    }

    public static function roomsClean(\PDO $dbh, $filter = '', $guestAdmin = FALSE, $printOnly = FALSE)
    {

        $uS = Session::getInstance();
        $today = new \DateTime();
        $today->setTime(0, 0, 0);

        $returnRows = array();

        $beginDT = new \DateTime();

        $endDT = new \DateTime();
        //$endDT->add(new \DateInterval('P2D'));

        $roomStatuses = Common::readGenLookupsPDO($dbh, 'Room_Status');

        //Resource grouping controls
        $rescGroups = Common::readGenLookupsPDO($dbh, 'Room_Group');

        $rescGroupBy = '';
        $genJoin = '';
        $orderBy = '`r`.`Util_Priority`';
        $genJoinParams = [];

        if (isset($rescGroups[$uS->CalResourceGroupBy])) {
            $rescGroupBy = $uS->CalResourceGroupBy;
        }


        foreach ($rescGroups as $g) {

            if ($rescGroupBy === $g[0]) {

                $genJoin = " LEFT JOIN `gen_lookups` `gr` ON `gr`.`Table_Name` = :genJoinTableName AND `gr`.`Code` = `r`.`" . $g[0] . "` ";
                $genJoinParams[':genJoinTableName'] = $g[2];
                $orderBy = "`gr`.`Order`, " . $orderBy;
                break;
            }
        }

        $stmt = $dbh->prepare("SELECT
    `r`.`idRoom`,
    IFNULL(`v`.`idVisit`, 0) AS `idVisit`,
    `r`.`Title`,
    `gr`.`Description` AS `Group_Title`,
    `re`.`Util_Priority`,
    `r`.`Status`,
    IFNULL(`g`.`Description`, 'Unknown') AS `Status_Text`,
    `r`.`Cleaning_Cycle_Code`,
    IFNULL(`n`.`Name_Full`, '') AS `Name`,
    IF(COUNT(`s`.`idName`) > 0, COUNT(`s`.`idName`), '') AS `numGuests`,
    IFNULL(`v`.`Arrival_Date`, '') AS `Arrival`,
    IFNULL(`v`.`Expected_Departure`, '') AS `Expected_Departure`,
    IFNULL(`res`.`Expected_Arrival`, '') AS `Next_Expected_Arrival`,
    `r`.`Last_Cleaned`,
    `r`.`Last_Deep_Clean`,
    IFNULL(DATE_FORMAT(`nt`.`Timestamp`, '%b %d, %Y'), '') AS `noteDate`,
    IFNULL(`nt`.`Note_Text`, '') AS `Notes`
FROM
    `room` `r`
        LEFT JOIN
    `resource_room` `rr` ON `r`.`idRoom` = `rr`.`idRoom`
        LEFT JOIN
    `resource` `re` ON `rr`.`idResource` = `re`.`idResource`
        LEFT JOIN
    `visit` `v` ON `rr`.`idResource` = `v`.`idResource` AND `v`.`Status` = :visitStatus
        LEFT JOIN
        (SELECT `reservation`.*, ROW_NUMBER() OVER (PARTITION BY `idResource` ORDER BY `Expected_Arrival`) AS `rn` FROM `reservation` WHERE DATE(`Expected_Arrival`) >= DATE(NOW()) AND `Status` IN (:stCommitted, :stUnCommitted))
        `res` ON `rr`.`idResource` = `res`.`idResource` && `res`.`rn` = 1
        LEFT JOIN
    `name` `n` ON `v`.`idPrimaryGuest` = `n`.`idName`
        LEFT JOIN
    `stays` `s` ON `v`.`idVisit` = `s`.`idVisit` AND `v`.`Span` = `s`.`Visit_Span` AND `s`.`Status` = 'a'
        LEFT JOIN
    `gen_lookups` `g` ON `g`.`Table_Name` = 'Room_Status' AND `g`.`Code` = `r`.`Status`
        LEFT JOIN
    `gen_lookups` `g3` ON `g3`.`Table_Name` = 'Room_Cleaning_Days' AND `g3`.`Code` = `r`.`Cleaning_Cycle_Code`
        LEFT JOIN
    `resource_use` `ru` ON `rr`.`idResource` = `ru`.`idResource`  AND `ru`.`Status` = :resourceStatus  AND DATE(`ru`.`Start_Date`) <= DATE(:endDate) AND DATE(`ru`.`End_Date`) > DATE(:beginDate)
        LEFT JOIN
    `note` `nt` ON `nt`.`idNote` = (SELECT `ln`.`idNote` FROM `link_note` `ln` JOIN `note` `n` ON `ln`.`idNote` = `n`.`idNote` WHERE `ln`.`idLink` = `r`.`idRoom` AND `ln`.`linkType` = 'room' AND `n`.`Status` = 'a' ORDER BY `ln`.`idNote` DESC LIMIT 1)
    $genJoin
WHERE `g3`.`Substitute` > 0 AND `ru`.`idResource_use` IS NULL
    AND (`re`.`Retired_At` IS NULL OR `re`.`Retired_At` > DATE(NOW()))
GROUP BY `rr`.`idResource`
ORDER BY $orderBy;");
        $stmt->execute($genJoinParams + [
            ':visitStatus' => VisitStatus::CheckedIn,
            ':stCommitted' => ReservationStatus::Committed,
            ':stUnCommitted' => ReservationStatus::UnCommitted,
            ':resourceStatus' => ResourceStatus::Unavailable,
            ':endDate' => $endDT->format('Y-m-d'),
            ':beginDate' => $beginDT->format('Y-m-d'),
        ]);

        // For the Set Clean date picker's lower limit.
        $lastVacated = ($printOnly ? [] : Room::loadLastVacated($dbh));

        // Loop rooms.
        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

            if (
                $filter == RoomState::Dirty &&
                !($r['Status'] == RoomState::Dirty || $r['Status'] == RoomState::TurnOver || ($uS->HouseKeepingSteps > 1 && $r['Status'] == RoomState::Clean && $r['idVisit'] == 0))
            ) {
                continue;
            }


            $expDeparture = $r['Expected_Departure'];
            $arrival = $r['Arrival'];
            $lastCleaned = $r['Last_Cleaned'];
            $lastDeepClean = $r['Last_Deep_Clean'];
            $notes = '';
            $action = '';

            $fixedRows = array();
            $stat = '';
            $isDirty = FALSE;
            $isClean = FALSE;

            // Mangle room status
            if ($r['idVisit'] > 0) {
                // active room
                $stat = 'Active-' . $r['Status_Text'];
                $statColor = self::getRoomStatusColor($r['Status'], true);
                $isDirty = in_array($r['Status'], [RoomState::Dirty, RoomState::TurnOver]);

            } else {
                // Inactive room
                $stat = $r['Status_Text'];
                $statColor = self::getRoomStatusColor($r['Status'], false);

                $isDirty = in_array($r['Status'], [RoomState::TurnOver, RoomState::Dirty]);
                $isClean = $r["Status"] == RoomState::Clean;
            }

            $lastDeepClean = $r['Last_Deep_Clean'] == '' ? '' : date('M d, Y', strtotime($r['Last_Deep_Clean']));

            if ($printOnly) {

                $stat = strip_tags($stat);

                // reverse notes output
                $notes = implode('  ||', array_reverse(explode("\n", $r['Notes'])));

                // format dates
                $expDeparture = $r['Expected_Departure'] == '' ? '' : date('M d, Y', strtotime($expDeparture));
                $arrival = $r['Arrival'] == '' ? '' : date('M d, Y', strtotime($arrival));
                $lastCleaned = $r['Last_Cleaned'] == '' ? '' : date('M d, Y', strtotime($r['Last_Cleaned']));
                $lastDeepClean = $r['Last_Deep_Clean'] == '' ? '' : date('M d, Y', strtotime($r['Last_Deep_Clean']));

            } else {
                $notes = HTMLContainer::generateMarkup(
                    "div",
                    HTMLContainer::generateMarkup("div", (strlen($r["Notes"]) > 0 ? "<strong>" . $r["noteDate"] . "</strong> - " . $r["Notes"] : ""), ["class" => "p-2 mr-3", "style" => "width: 100%; text-wrap: auto;"])
                    . HTMLContainer::generateMarkup("button", "View Room Notes", ['type' => 'button', 'class' => "roomDetails ui-button ui-corner-all hhk-noprint", "data-idRoom" => $r['idRoom'], "data-title" => "Housekeeping Details for Room " . $r["Title"]])
                    ,
                    ["class" => "hhk-flex align-items-center"]
                );

                $lastDeepClean = HTMLInput::generateMarkup($lastDeepClean, array("type" => "text", "class" => "ckdate", "name" => $filter . 'deepCleanDate[' . $r['idRoom'] . ']'));

                if ($isDirty) {
                    $earliestClean = Room::earliestCleanDate($lastVacated[$r['idRoom']] ?? '', $r['Last_Cleaned'] ?? '');
                    $action = HTMLContainer::generateMarkup("button", 'Set ' . $roomStatuses[RoomState::Clean][1], [
                        'type' => 'button',
                        'name' => $filter . 'cbClean[' . $r['idRoom'] . ']',
                        'data-idRoom' => $r['idRoom'],
                        'data-setstatus' => RoomState::Clean,
                        'data-askdate' => '1',
                        'data-mindate' => (is_null($earliestClean) ? '' : $earliestClean['date']->format('Y-m-d')),
                        'data-minreason' => (is_null($earliestClean) ? '' : $earliestClean['reason']),
                        'class' => 'ui-button ui-corner-all setRoomStat'
                    ]);
                } else if ($isClean && $uS->HouseKeepingSteps > 1) {

                    $action = HTMLContainer::generateMarkup("button", 'Set ' . $roomStatuses[RoomState::Ready][1], ['type' => 'button', 'name' => $filter . 'cbReady[' . $r['idRoom'] . ']', 'data-idRoom' => $r['idRoom'], 'data-setstatus' => RoomState::Ready, 'class' => 'ui-button ui-corner-all setRoomStat']);
                    $action .= HTMLContainer::generateMarkup("button", 'Set ' . $roomStatuses[RoomState::Dirty][1], ['type' => 'button', 'name' => $filter . 'cbDirty[' . $r['idRoom'] . ']', 'data-idRoom' => $r['idRoom'], 'data-setstatus' => RoomState::Dirty, 'class' => 'ui-button ui-corner-all setRoomStat']);
                } else {
                    $action .= HTMLContainer::generateMarkup("button", 'Set ' . $roomStatuses[RoomState::Dirty][1], ['type' => 'button', 'name' => $filter . 'cbDirty[' . $r['idRoom'] . ']', 'data-idRoom' => $r['idRoom'], 'data-setstatus' => RoomState::Dirty, 'class' => 'ui-button ui-corner-all setRoomStat']);
                }

            }

            $fixedRows['Group_Title'] = $r['Group_Title'];
            $fixedRows['Room'] = $r['Title'];
            $fixedRows['Status'] = $stat;
            if ($printOnly == false) {
                $fixedRows['StatusColor'] = $statColor;
                $fixedRows['Action'] = $action;
            }
            $fixedRows['Occupant'] = $r['Name'];
            $fixedRows['numGuests'] = $r['numGuests'];
            $fixedRows['Checked_In'] = $arrival;
            $fixedRows['Expected_Checkout'] = $expDeparture;
            $fixedRows['Next_Expected_Arrival'] = $r['Next_Expected_Arrival'];
            $fixedRows['Last_Cleaned'] = $lastCleaned;
            $fixedRows['Last_Deep_Clean'] = $lastDeepClean;
            $fixedRows['Notes'] = $notes;

            $returnRows[] = $fixedRows;
        }

        return $returnRows;
    }

    public static function showCiList(\PDO $dbh, $startCiDate, $endCiDate)
    {

        $returnRows = array();

        if ($endCiDate == '') {
            $returnRows[] = array(
                'Primary Guest' => '',
                'Guests' => '',
                'Arrival Date' => '',
                'Expected Departure' => '',
                'Room' => '',
                'Nights' => '',
            );
            return $returnRows;
        }

        $stmt = $dbh->prepare("
        	SELECT `pg`.`Name_Full` AS 'Primary Guest', `rp`.`Number_Guests` AS 'Guests', DATE(`rp`.`Expected_Arrival`) AS 'Arrival Date', DATE(`rp`.`Expected_Departure`) AS 'Expected Departure', `rp`.`Title` AS 'Room', DATEDIFF(`rp`.`Expected_Departure`, `rp`.`Expected_Arrival`) AS 'Nights'
			FROM `vresv_patient` `rp`
			LEFT JOIN `name` `pg` ON `rp`.`idGuest` = `pg`.`idName`
			WHERE `rp`.`Status` IN (:stCommitted, :stUnCommitted, :stWaitlist)
            AND DATE(`Expected_Arrival`) <= DATE(:endCiDate) ORDER BY `Expected_Arrival`;
        ");
        $stmt->execute([
            ':stCommitted' => ReservationStatus::Committed,
            ':stUnCommitted' => ReservationStatus::UnCommitted,
            ':stWaitlist' => ReservationStatus::Waitlist,
            ':endCiDate' => $endCiDate,
        ]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function showCoList(\PDO $dbh, $startCoDate, $endCoDate)
    {

        $returnRows = array();

        if ($startCoDate == '' || $endCoDate == '') {
            $returnRows[] = array(
                'Room' => "",
                'Visit Status' => "",
                'Primary Guest' => "",
                'Guests' => "",
                'Arrival Date' => "",
                'Expected Checkout' => "",
                'Notes' => ""
            );
            return $returnRows;
        }

        $stmt = $dbh->prepare("SELECT
        `r`.`idRoom`,
        IFNULL(`v`.`idVisit`, 0) AS `idVisit`,
        `r`.`Title`,
        IFNULL(`n`.`Name_Full`, '') AS `Name`,
        `v`.`Arrival_Date`,
        IFNULL(DATE(`v`.`Span_End`), DATE(datedefaultnow(`v`.`Expected_Departure`))) AS `Departure_Date`,
        `g`.`Description` AS `Visit_Status`,
        `r`.`Last_Cleaned`,
        CONCAT('<strong>', IFNULL(DATE_FORMAT(`nt`.`Timestamp`, '%b %d, %Y'), ''), '</strong>','  ', IFNULL(`nt`.`Note_Text`, '')) AS `Notes`
    FROM
        `room` `r`
            LEFT JOIN
        `resource_room` `rr` ON `r`.`idRoom` = `rr`.`idRoom`
            JOIN
        `visit` `v` ON `rr`.`idResource` = `v`.`idResource` AND `v`.`Status` IN (:stCheckedIn, :stCheckedOut, :stNewSpan)
            LEFT JOIN
        `name` `n` ON `v`.`idPrimaryGuest` = `n`.`idName`
            LEFT JOIN
        `gen_lookups` `g` ON `g`.`Table_Name` = 'Visit_Status' AND `g`.`Code` = `v`.`Status`
            LEFT JOIN
        `note` `nt` ON `nt`.`idNote` = (SELECT `ln`.`idNote` FROM `link_note` `ln` JOIN `note` `n` ON `ln`.`idNote` = `n`.`idNote` WHERE `ln`.`idLink` = `r`.`idRoom` AND `ln`.`linkType` = 'room' AND `n`.`Status` = 'a' ORDER BY `ln`.`idNote` DESC LIMIT 1)
    WHERE IFNULL(DATE(`v`.`Span_End`), DATE(datedefaultnow(`v`.`Expected_Departure`))) BETWEEN DATE(:startCoDate) AND DATE(:endCoDate);");
        $stmt->execute([
            ':stCheckedIn' => VisitStatus::CheckedIn,
            ':stCheckedOut' => VisitStatus::CheckedOut,
            ':stNewSpan' => VisitStatus::NewSpan,
            ':startCoDate' => $startCoDate,
            ':endCoDate' => $endCoDate,
        ]);


        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

            // reverse output
            $lines = explode("\n", $r['Notes']);
            $reverse = "";

            for ($i = (count($lines) - 1); $i >= 0; $i--) {
                $reverse .= $lines[$i] . "<br/>";
            }


            $returnRows[] = array(
                'Room' => $r['Title'],
                'Visit Status' => $r['Visit_Status'],
                'Primary Guest' => $r['Name'],
                'Arrival Date' => $r['Arrival_Date'] == '' ? '' : $r['Arrival_Date'],
                'Expected Checkout' => $r['Departure_Date'] == '' ? '' : $r['Departure_Date'],
                'Notes' => $reverse
            );

        }

        //reservations
        $uS = Session::getInstance();
        if ($uS->showResvHousekeeping) {
            $stmt = $dbh->prepare("SELECT
            `r`.`idRoom`,
            `r`.`Title`,
            IFNULL(`n`.`Name_Full`, '') AS `Name`,
            `resv`.`Expected_Arrival` AS `Arrival_Date`,
            DATE(`resv`.`Expected_Departure`) AS `Departure_Date`,
            `l`.`Title` AS `Status`,
            `r`.`Last_Cleaned`,
            IFNULL(`r`.`Notes`, '') AS `Notes`
        FROM
            `room` `r`
                LEFT JOIN
            `resource_room` `rr` ON `r`.`idRoom` = `rr`.`idRoom`
                JOIN
            `reservation` `resv` ON `rr`.`idResource` = `resv`.`idResource` AND `resv`.`Status` IN (:stCommitted, :stUnCommitted)
                LEFT JOIN
            `name` `n` ON `resv`.`idGuest` = `n`.`idName`
                LEFT JOIN
            `lookups` `l` ON `l`.`Category` = 'ReservStatus' AND `l`.`Code` = `resv`.`Status`
        WHERE DATE(`resv`.`Expected_Departure`) BETWEEN DATE(:startCoDate) AND DATE(:endCoDate);");
            $stmt->execute([
                ':stCommitted' => ReservationStatus::Committed,
                ':stUnCommitted' => ReservationStatus::UnCommitted,
                ':startCoDate' => $startCoDate,
                ':endCoDate' => $endCoDate,
            ]);


            while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

                // reverse output
                $lines = explode("\n", $r['Notes']);
                $reverse = "";

                for ($i = (count($lines) - 1); $i >= 0; $i--) {
                    $reverse .= $lines[$i] . "<br/>";
                }


                $returnRows[] = array(
                    'Room' => $r['Title'],
                    'Visit Status' => $r['Status'],
                    'Primary Guest' => $r['Name'],
                    'Arrival Date' => $r['Arrival_Date'] == '' ? '' : $r['Arrival_Date'],
                    'Expected Checkout' => $r['Departure_Date'] == '' ? '' : $r['Departure_Date'],
                    'Notes' => $reverse
                );

            }
        }

        return $returnRows;
    }

    public static function CleanLog(\PDO $dbh, $id, $get)
    {

        $columns = array(

            array('db' => 'Title', 'dt' => 'Room'),
            array('db' => 'Type', 'dt' => 'Type'),
            array('db' => 'Status_Text', 'dt' => 'Status'),
            array('db' => 'Last_Cleaned', 'dt' => 'Last Cleaned'),
            array('db' => 'Last_Deep_Clean', 'dt' => 'Last Deep Clean'),
            array('db' => 'Notes', 'dt' => 'Notes'),
            array('db' => 'Username', 'dt' => 'User'),
            array('db' => 'Timestamp', 'dt' => 'Timestamp')
        );

        return SSP::simple($get, $dbh, "vcleaning_log", 'idRoom', $columns);
    }

    /**
     * Returns the proper room status hex color based on housekeeping status and occupied vs vacant
     * @param string|null $status
     * @param bool $isActive
     * @return string
     */
    public static function getRoomStatusColor(string|null $status, bool $isActive): string
    {
        $statColor = "transparent";

        if ($isActive) {
            // Occupied room

            if (in_array($status, [RoomState::Dirty, RoomState::TurnOver])) {
                $statColor = "#fff67d";
            }

        } else {
            // vacant room

            if (in_array($status, [RoomState::Dirty, RoomState::TurnOver])) {
                $statColor = "#fff67d";
            } else if ($status == RoomState::Ready) {
                $statColor = "#99ff99";
            }
        }

        return $statColor;
    }

}