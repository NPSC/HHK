<?php

namespace HHK\Note;

use HHK\DataTableServer\SSP;
use HHK\Exception\NotFoundException;

/**
 * ListNotes.php
 *
 * @author    Eric K. Crane <ecrane@nonprofitsoftwarecorp.org>
 * @copyright 2018 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Description of ListNotes
 *
 * @author Eric
 */
class ListNotes {

    /**
     * Summary of loadList
     * @param \PDO $dbh
     * @param int $linkId
     * @param mixed $linkType
     * @param array $parms
     * @param mixed $concatNotes
     * @return array
     */
    public static function loadList (\PDO $dbh, int $linkId, $linkType, array $parms, $concatNotes = FALSE): array {

        $columns = [
            ['db' => 'Timestamp',  'dt' => 'Date'],
            ['db' => 'User_Name',   'dt' => 'User'],
            ['db' => 'Note_Text', 'dt' => 'Note'],
            ['db' => 'Title', 'dt' => 'Title'],
            ['db' => 'Note_Id', 'dt' => 'NoteId'],
            ['db' => 'Action', 'dt' => 'Action'],
            ['db' => 'flag', 'dt' => 'Flag'],
        ];

        $dbView = '';
        $whereField = '';
        $whereClause = '';
        $priKey = 'Note_Id';
        $idPsgs = LinkNote::findIdPsg($dbh, $linkType, $linkId);

        if ($concatNotes && count($idPsgs) > 0) {
            $linkType = "concat";
            $linkId = $idPsgs = implode(',',$idPsgs);
        }else if(count($idPsgs) > 0 ){
            $idPsgs = implode(',',$idPsgs);
        }else{
            $idPsgs = "''";
        }

        if ($linkType == '') {
            return array('error'=>'The Link Type is missing.');
        }

        switch ($linkType) {

            case Note::ResvLink:

                $dbView = 'vresv_notes';
                $whereField = 'Reservation_Id';
                $whereClause = "$whereField IN ($linkId, '') AND idPsg in ($idPsgs)";
                break;

            case "curguests":

                $dbView = 'vresv_notes';
                $whereField = 'Reservation_Status';
                $whereClause = "$whereField IN ('s')";
                $columns[] = array('db'=> 'Room', 'dt'=>'Room');
                $columns[] = array('db'=> 'Room', 'dt'=>'group');
                break;

            case "waitlist":

                $dbView = 'vresv_notes';
                $whereField = 'Reservation_Status';
                $whereClause = "$whereField IN ('w')";
                $columns[] = array('db'=> 'Primary Guest', 'dt'=>'Primary Guest');
                $columns[] = array('db'=> 'Primary Guest', 'dt'=>'group');
                break;

            case "confirmed":

                $dbView = 'vresv_notes';
                $whereField = 'Reservation_Status';
                $whereClause = "$whereField IN ('a')";
                $columns[] = array('db'=> 'Primary Guest', 'dt'=>'Primary Guest');
                $columns[] = array('db'=> 'Room', 'dt'=>'group');
                break;

            case "unconfirmed":

                $dbView = 'vresv_notes';
                $whereField = 'Reservation_Status';
                $whereClause = "$whereField IN ('uc')";
                $columns[] = array('db'=> 'Primary Guest', 'dt'=>'Primary Guest');
                $columns[] = array('db'=> 'Primary Guest', 'dt'=>'group');
                break;
            
            case Note::VisitLink:

                $dbView = 'vvisit_notes';
                $whereField = 'idVisit';
                $whereClause = "$whereField IN ($linkId, '') AND idPsg in ($idPsgs)";
                break;

            case Note::PsgLink:

                $dbView = 'vpsg_notes_concat';
                $whereField = 'Psg_Id';
                $whereClause = "$whereField = $linkId";
                break;

            case "concat":
                $dbView = 'vpsg_notes_concat';
                $whereField = 'Psg_Id';
                $whereClause = "$whereField in ($linkId)";
                $columns[] = array('db'=> 'Patient', 'dt'=>'group');
                break;

            case Note::DocumentLink:
                $dbView = 'vdoc_notes';
                $whereField = 'Doc_Id';
                $whereClause = "$whereField = $linkId";
                break;

            case Note::StaffLink:
                $dbView = 'vstaff_notes';
                $whereClause = "";
                $columns[] = array('db'=> 'Category', 'dt'=>'Category');
                $columns[] = array('db'=> 'PrimaryGuest', 'dt'=>'Guest');
                $columns[] = array('db'=> 'idGuest', 'dt'=>'idGuest');
                $columns[] = array('db'=> 'idPsg', 'dt'=>'idPsg');
                $columns[] = array('db'=> 'room', 'dt'=>'room');

                break;
            case Note::MemberLink:
                $dbView = 'vmem_notes';
                $whereField = 'idName';
                $whereClause = "$whereField = $linkId";
                break;

            case Note::RoomLink:

                $dbView = 'vroom_notes';
                $whereField = 'idRoom';
                $whereClause = "$whereField = $linkId";
                break;

            default:
                return array('error'=>'The Link Type is not found: ' . $linkType);
        }

        return SSP::complex ( $parms, $dbh, $dbView, $priKey, $columns, null, "$whereClause" );

    }

    /**
     * Where a note sits in a notes viewer's list: its index in the same query the viewer pages through (same view,
     * sort and search, from the viewer's own DataTables parameters), just without the page limit. The viewer turns to
     * index / page length and highlights it (opening a note from the header search).
     *
     * @param array $parms the viewer's DataTables request parameters (order, columns, search)
     * @return int the note's index, or -1 when it isn't in this list
     */
    public static function findNotePosition(\PDO $dbh, int $linkId, $linkType, array $parms, $concatNotes, int $idNote): int {

        if ($idNote < 1) {
            return -1;
        }

        $parms['start'] = 0;
        $parms['length'] = -1;

        $list = self::loadList($dbh, $linkId, $linkType, $parms, $concatNotes);

        foreach (array_values($list['data'] ?? []) as $i => $row) {
            if (intval($row['NoteId'] ?? 0) == $idNote) {
                return $i;
            }
        }

        return -1;
    }

}