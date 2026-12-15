<?php

namespace HHK\House\Report;

use HHK\Checklist;
use HHK\Common;
use HHK\HTMLControls\HTMLContainer;
use HHK\HTMLControls\HTMLSelector;
use HHK\sec\Session;
use HHK\sec\Labels;
use HHK\HTMLControls\HTMLTable;
use HHK\SysConst\{ReservationStatus, ItemId};
use HHK\SysConst\ChecklistType;
use HHK\SysConst\InvoiceStatus;


/**
 * ReservationReport.php
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2022 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Description of ReservationReport
 *
 * @author Will
 */

class ReservationReport extends AbstractReport implements ReportInterface {

    public static function getEmailReportTitle(): ?string {
        return 'Reservations';
    }

    public array $locations;
    public array $diags;
    public array $resvStatuses;
    public array $selectedResvStatuses;
    public array $checklistItems;
    public array $checklistTypes;

    /** @var array<string, string> checklist date column => its completed-flag column */
    protected array $checklistDoneCols = [];


    public function __construct(\PDO $dbh, array $request = []){
        $uS = Session::getInstance();

        $this->reportTitle = $uS->siteName . ' ' . Labels::getString('guestEdit', 'reservationTitle', 'Reservation') . ' Report';
        $this->inputSetReportName = "reserv";
        $this->locations = Common::readGenLookupsPDO($dbh, 'Location');
        $this->diags = Common::readGenLookupsPDO($dbh, 'Diagnosis');
        $this->resvStatuses = HTMLSelector::removeOptionGroups(Common::readLookups($dbh, "ReservStatus", "Code", FALSE));

        $this->checklistItems = Common::readGenLookupsPDO($dbh, ChecklistType::PSG);
        $this->checklistTypes = Common::readGenLookupsPDO($dbh, Checklist::ChecklistRootTablename);

        if (ReportInput::has('selResvStatus')) {
            $this->selectedResvStatuses = ReportInput::get('selResvStatus', FILTER_SANITIZE_FULL_SPECIAL_CHARS, FILTER_REQUIRE_ARRAY);
        }else{
            $this->selectedResvStatuses = [];
        }

        parent::__construct($dbh, $this->inputSetReportName, $request);
    }

    public function makeQuery(): void{
        $uS = Session::getInstance();

        $whDates = " date(ifnull(r.Actual_Arrival, r.Expected_Arrival)) <= '" . $this->filter->getReportEnd() . "' and date(ifnull(r.Actual_Departure, r.Expected_Departure)) >= '" . $this->filter->getReportStart() . "' ";

        // Hospitals
        $whHosp = implode(",", $this->filter->getSelectedHosptials());
        $whAssoc = implode(",", $this->filter->getSelectedAssocs());

        if ($whHosp != '') {
            $whHosp = " and hs.idHospital in (".$whHosp.") ";
        }

        if ($whAssoc != '') {
            $whAssoc = " and hs.idAssociation in (".$whAssoc.") ";
        }

        // Reservation status selections
        $whStatus = implode(",", preg_filter(["/^(?!($))/", "/(?!(^))$/"], ["'", "'"], $this->selectedResvStatuses)); //add quotes to selected non empty statuses and build comma delimited string

        if ($whStatus != '') {
            $whStatus = "and r.Status in (" . $whStatus . ") ";
        }

        // Reservation Prepayments
        $prePayQuery = '';

        if ($uS->AcceptResvPaymt) {
            $prePayQuery = "  case when s.Value = 'true' AND r.`Status` in ('" . ReservationStatus::Committed . "', '" . ReservationStatus::UnCommitted . "', '" . ReservationStatus::Waitlist . "') THEN
                ifnull(
	        (select sum(invoice_line.Amount)
			from
	        invoice_line
	            join
	        invoice ON invoice_line.Invoice_Id = invoice.idInvoice
			        AND invoice_line.Item_Id = " . ItemId::LodgingMOA . "
			        AND invoice_line.Deleted = 0
	            join
	    	reservation_invoice_line ON invoice_line.idInvoice_Line = reservation_invoice_line.Invoice_Line_Id
		    where
		        invoice.Deleted = 0
		        AND invoice.Order_Number = 0
                AND reservation_invoice_line.Reservation_Id = r.idReservation
		        AND invoice.`Status` = '" .InvoiceStatus::Paid . "'), 0)
            ELSE 0 END  as `PrePaymt`, ";

        }

        
        //checklist items
        $checklistJoin = "";
        $checklistFields = "";
        $this->checklistDoneCols = [];
        if ($uS->useChecklists) {
            foreach (array_values($this->checklistItems) as $i => $item) {
                $checklistJoin .= " left join gen_lookups g" . $item[0] . " on g" . $item[0] . ".Code = '" . $item[0] . "' and g" . $item[0] . ".Table_Name = '" . ChecklistType::PSG . "'" .
                    " left join checklist_item ci" . $item[0] . " on hs.idPsg = ci" . $item[0] . ".Entity_Id and ci" . $item[0] . ".GL_TableName = '" . ChecklistType::PSG . "' and ci" . $item[0] . ".GL_Code = '" . $item[0] . "'";
                $checklistFields .= " ifnull(ci" . $item[0] . ".Value_Date, '') as `" . $item[1] . "`,";

                // Completed flag, since an item can be checked off without a date
                $doneCol = 'ciDone' . $i;
                $checklistFields .= " ifnull(ci" . $item[0] . ".`Value`, 0) as `" . $doneCol . "`,";
                $this->checklistDoneCols[$item[1]] = $doneCol;
            }
        }

        $groupBy = " Group By r.idReservation";

        $this->query = "select
    r.idReservation,
    rg.idGuest,
    hs.idPatient,
    concat(ifnull(na.Address_1, ''), '', ifnull(na.Address_2, ''))  as gAddr,
    ifnull(na.City, '') as gCity,
    ifnull(na.County, '') as gCounty,
    ifnull(na.State_Province, '') as gState,
    ifnull(na.Country_Code, '') as gCountry,
    ifnull(na.Postal_Code, '') as gZip,
    CASE WHEN n.Preferred_Phone = 'no' THEN 'No Phone' ELSE ifnull(np.Phone_Num, '') END as Phone_Num,
    CASE WHEN n.Preferred_Email = 'no' THEN 'No Email' ELSE ifnull(ne.Email, '') END as Email,
    rm.Phone,
    ifnull(r.Actual_Arrival, r.Expected_Arrival) as `Arrival`,
    ifnull(r.Actual_Departure, r.Expected_Departure) as `Departure`,
    r.Fixed_Room_Rate,
    r.`Status` as `ResvStatus`,
    DATEDIFF(ifnull(r.Actual_Departure, r.Expected_Departure), ifnull(r.Actual_Arrival, r.Expected_Arrival)) as `Nights`,
    (DATEDIFF(ifnull(r.Actual_Departure, r.Expected_Departure), ifnull(r.Actual_Arrival, r.Expected_Arrival))+1) as `Days`,
    ifnull(n.Name_Last, '') as Name_Last,
    ifnull(n.Name_First, '') as Name_First,
    ifnull(n.Name_Middle, '') as Name_Middle,
    ifnull(gpre.`Description`, '') as Name_Prefix,
    ifnull(gsuf.`Description`, '') as Name_Suffix,
    ifnull(n.BirthDate, '') as BirthDate,
    re.Title as `Room`,
    re.`Type`,
    re.`Status` as `RescStatus`,
    re.`Category`,
    IF(rr.FA_Category='f', r.Fixed_Room_Rate, rr.`Title`) as `FA_Category`,
    rr.`Title` as `Rate`,
    g.Title as 'Status_Title',
    hs.idPsg,
    hs.idHospital,
    ifnull(h.Title, '') as 'Hospital',
    hs.idAssociation,
    ifnull(a.Title, '') as 'Assoc',
    nd.Name_Full as `Name_Doctor`,
    nr.Name_Full as `Name_Agent`,
    npat.Name_First as `Name_First_Patient`,
    npat.Name_Last as `Name_Last_Patient`,
    ifnull(gl.`Description`, hs.Diagnosis) as `Diagnosis`,
    hs.Diagnosis2,
    ifnull(group_concat(i.Title order by it.List_Order separator ', '), '') as Insurance,
    ifnull(g2.`Description`, '') as `Location`,
    $checklistFields
    r.`Timestamp` as `Created_Date`,
    $prePayQuery
    r.Last_Updated,
    if(v.idVisit > 0, 1,0) as `hasVisit`
from
    reservation r
        left join
	reservation_guest rg on r.idReservation = rg.idReservation and rg.Primary_Guest = 1
		left join
    resource re ON re.idResource = r.idResource
        left join
    name n ON rg.idGuest = n.idName
        left join
    gen_lookups gpre ON gpre.`Table_Name` = 'Name_Prefix' and gpre.`Code` = n.Name_Prefix
        left join
    gen_lookups gsuf ON gsuf.`Table_Name` = 'Name_Suffix' and gsuf.`Code` = n.Name_Suffix
        left join
    name_address na ON n.idName = na.idName and n.Preferred_Mail_Address = na.Purpose
        left join
    name_phone np ON n.idName = np.idName and n.Preferred_Phone = np.Phone_Code
        left join
    name_email ne ON n.idName = ne.idName and n.Preferred_Email = ne.Purpose
        left join
    hospital_stay hs ON r.idHospital_Stay = hs.idHospital_stay
        left join
    name nd ON hs.idDoctor = nd.idName
        left join
	name_insurance ni on hs.idPatient = ni.idName
		left join
	insurance i on ni.Insurance_Id = i.idInsurance
		left join
	insurance_type it on i.idInsuranceType = it.idInsurance_type
        left join
    name nr ON hs.idReferralAgent = nr.idName
        left join
    name npat ON hs.idPatient = npat.idName
        left join
    room_rate rr ON r.idRoom_rate = rr.idRoom_rate
        left join resource_room rer on r.idResource = rer.idResource
        left join room rm on rer.idRoom = rm.idRoom
        left join
    lookups g ON g.Category = 'ReservStatus'
        and g.`Code` = r.`Status`
        left join
    gen_lookups gl ON gl.Table_Name = 'Diagnosis'
        and gl.`Code` = hs.Diagnosis
        LEFT JOIN
    gen_lookups g2 ON g2.Table_Name = 'Location'
        and g2.`Code` = hs.`Location`
    LEFT JOIN hospital h on hs.idHospital = h.idHospital and h.Type = 'h'
    LEFT JOIN hospital a on hs.idAssociation = a.idHospital and a.Type = 'a'
    LEFT JOIN visit v on r.idReservation = v.idReservation
    $checklistJoin
    , sys_config s
where s.Key = 'AcceptResvPaymt' AND " . $whDates . $whHosp . $whAssoc . $whStatus . $groupBy . " order by r.idRegistration";
    }

    public function makeFilterMkup():void{
        $this->filterMkup .= $this->filter->timePeriodMarkup()->generateMarkup();
        $this->filterMkup .= $this->makeSelectorsMkup();
        $this->filterMkup .= $this->getColSelectorMkup();
    }

    public function makeSelectorsMkup(): string {
        return $this->getResvStatusMkup()->generateMarkup() . $this->filter->hospitalMarkup()->generateMarkup();
    }

    protected function getResvStatusMkup(){

        $resvStatusSelector = HTMLSelector::generateMarkup(HTMLSelector::doOptionsMkup($this->resvStatuses, $this->selectedResvStatuses), array('name' => 'selResvStatus[]', 'size'=>(count($this->resvStatuses) < 13 ? count($this->resvStatuses) + 1 : '13'), 'multiple'=>'multiple'));

        $tbl = new HTMLTable();
        $tr = '';

        $tbl->addHeaderTr(HTMLTable::makeTh(Labels::getString('referral', 'statusLabel', 'Reservation Status')));

        $tbl->addBodyTr($tr . HTMLTable::makeTd($resvStatusSelector, array('style'=>'vertical-align: top;')));

        return $tbl;

    }

    public function makeFields():array{
        $labels = Labels::getLabels();
        $uS = Session::getInstance();

        $fields[] = array('Resv Id', 'idReservation', 'checked', 'f', 'string', '10');
        $fields[] = array("Room", 'Room', 'checked', '', 'string', '15');

        if ((count($this->filter->getAList()) + count($this->filter->getHList())) > 1) {

            $fields[] = array($labels->getString('hospital', 'hospital', 'Hospital'), 'Hospital', 'checked', '', 'string', '20');

            if (count($this->filter->getAList()) > 0) {
                $fields[] = array($labels->getString('hospital', 'association', 'Association'), 'Assoc', 'checked', '', 'string', '20');
            }
        }


        if (count($this->locations) > 0) {
            $fields[] = array($labels->getString('hospital', 'location', 'Location'), 'Location', 'checked', '', 'string', '20', array());
        }


        if (count($this->diags) > 0) {
            $fields[] = array($labels->getString('hospital', 'diagnosis', 'Diagnosis'), 'Diagnosis', 'checked', '', 'string', '20', array());
        }

        if($uS->ShowDiagTB){
            $fields[] = array($labels->getString('hospital', 'diagnosisDetail', 'Diagnosis Details'), 'Diagnosis2', 'checked', '', 'string', '20', array());
        }

        if ($uS->Doctor) {
            $fields[] = array("Doctor", 'Name_Doctor', '', '', 'string', '20');
        }

        if ($uS->InsuranceChooser) {
            $fields[] = array($labels->getString('MemberType', 'patient', 'Patient') . " Insurance", 'Insurance', '', '', 's', '', array());
        }

        if ($uS->ReferralAgent) {
            $fields[] = array($labels->getString('hospital', 'referralAgent', 'Referral Agent'), 'Name_Agent', '', '', 'string', '20');
        }

        $fields[] = array($labels->getString('MemberType', 'patient', 'Patient') . " First", 'Name_First_Patient', '', '', 'string', '20');
        $fields[] = array($labels->getString('MemberType', 'patient', 'Patient') . " Last", 'Name_Last_Patient', '', '', 'string', '20');

        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest') . " Id", 'idGuest', '', '', 'string', '10');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest') . " Prefix", 'Name_Prefix', '', '', 'string', '15');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest') . " First", 'Name_First', 'checked', '', 'string', '20');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest') . " Middle", 'Name_Middle', '', '', 'string', '20');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest') . " Last", 'Name_Last', 'checked', '', 'string', '20');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest') . " Suffix", 'Name_Suffix', '', '', 'string', '15');

        // Address.
        $pFields = array('gAddr', 'gCity');
        $pTitles = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest') . ' Address', 'City');

        if ($uS->county) {
            $pFields[] = 'gCounty';
            $pTitles[] = 'County';
        }

        $pFields = array_merge($pFields, array('gState', 'gCountry', 'gZip'));
        $pTitles = array_merge($pTitles, array('State', 'Country', 'Zip'));

        $fields[] = array($pTitles, $pFields, '', '', 'string', '15', array());

        $fields[] = array("Room Phone", 'Phone', '', '', 'string', '20');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest')." Phone", 'Phone_Num', '', '', 'string', '20');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest')." Email", 'Email', '', '', 'string', '20');
        $fields[] = array("Primary " . $labels->getString('MemberType', 'visitor', 'Guest')." Birth Date", 'BirthDate', '', '', 'MM/DD/YYYY', '15', array(), 'date');
        $fields[] = array("Arrive", 'Arrival', 'checked', '', 'MM/DD/YYYY', '15', array(), 'date');
        $fields[] = array("Depart", 'Departure', 'checked', '', 'MM/DD/YYYY', '15', array(), 'date');
        $fields[] = array("Nights", 'Nights', 'checked', '', 'integer', '10');
        $fields[] = array("Days", 'Days', '', '', 'integer', '10');
        $fields[] = array("Rate", 'FA_Category', 'checked', '', 'string', '20');

        // Reservation pre-payment
        if ($uS->AcceptResvPaymt) {
            $fields[] = array('Pre-Paymt', 'PrePaymt', 'checked', '', 's', '_(* #,##0.00_);_(* \(#,##0.00\);_(* "-"??_);_(@_)');
        }

        if ($uS->useChecklists && count($this->checklistItems) > 0) {
            //checklist items
            $ciFields = [];
            $ciTitles = [];

            foreach ($this->checklistItems as $item) {
                $ciFields[] = $item[1];
                $ciTitles[] = $item[1];
            }

            // Excel type 'string', not a date format: a date-formatted column can't hold "Completed" (see getCellValue)
            $fields[] = array($ciTitles, $ciFields, '', '', 'string', '15', array(), 'date','selOptionTitle' => (isset($this->checklistTypes[ChecklistType::PSG]["Description"]) ? $this->checklistTypes[ChecklistType::PSG]["Description"] . " Checklist" : "PSG Checklist"));
        }
        
        $fields[] = array("Status", 'Status_Title', 'checked', '', 'string', '15');
        $fields[] = array("Created Date", 'Created_Date', 'checked', '', 'MM/DD/YYYY h:mm AM/PM', '25', array(), 'datetime');
        $fields[] = array("Last Updated", 'Last_Updated', '', '', 'MM/DD/YYYY h:mm AM/PM', '25', array(), 'datetime');

        return $fields;
    }

    public function makeSummaryMkup():string {

        $mkup = HTMLContainer::generateMarkup('p', 'Report Generated: ' . date('M j, Y'));

        $mkup .= HTMLContainer::generateMarkup('p', 'Report Period: ' . date('M j, Y', strtotime($this->filter->getReportStart())) . ' thru ' . date('M j, Y', strtotime($this->filter->getReportEnd())));

        if(isset($this->request["cbShowAll"])){
            $mkup .= HTMLContainer::generateMarkup("p", "Showing All Guests");
        }else{
            $mkup .= HTMLContainer::generateMarkup("p", "Showing Primary Guests Only");
        }

        $hospitalTitles = '';
        $hospList = $this->filter->getHospitals();

        foreach ($this->filter->getSelectedAssocs() as $h) {
            if (isset($hospList[$h])) {
                $hospitalTitles .= $hospList[$h][1] . ', ';
            }
        }
        foreach ($this->filter->getSelectedHosptials() as $h) {
            if (isset($hospList[$h])) {
                $hospitalTitles .= $hospList[$h][1] . ', ';
            }
        }

        if ($hospitalTitles != '') {
            $h = trim($hospitalTitles);
            $hospitalTitles = substr($h, 0, strlen($h) - 1);
            $mkup .= HTMLContainer::generateMarkup('p', Labels::getString('hospital', 'hospitals', 'Hospitals') . ': ' . $hospitalTitles);
        } else {
            $mkup .= HTMLContainer::generateMarkup('p', 'All '. Labels::getString('hospital', 'hospitals', 'Hospitals'));
        }

        $statusTitles = '';
        foreach ($this->selectedResvStatuses as $s) {
            if (isset($this->resvStatuses[$s])) {
                $statusTitles .= $this->resvStatuses[$s][1] . ', ';
            }
        }

        if ($statusTitles != '') {
            $s = trim($statusTitles);
            $statusTitles = substr($s, 0, strlen($s) - 1);
            $mkup .= HTMLContainer::generateMarkup('p', 'Statuses: ' . $statusTitles);
        } else {
            $mkup .= HTMLContainer::generateMarkup('p', 'All Statuses');
        }

        return $mkup;

    }

    /**
     * Checklist items completed without a date show "Completed" in email and Excel (the page shows an icon
     * instead, see getCellAttrs). Excel checklist dates are written as text, since the column is a text column.
     */
    protected function getCellValue(array $field, array $row, string $outputType = "") {

        $doneCol = (is_string($field[1]) ? ($this->checklistDoneCols[$field[1]] ?? null) : null);

        if ($doneCol === null || ($outputType != 'email' && $outputType != 'excel')) {
            return parent::getCellValue($field, $row, $outputType);
        }

        $date = $row[$field[1]];

        if ($date == '') {
            return (($row[$doneCol] ?? 0) == 1 ? 'Completed' : '');
        }

        return ($outputType == 'excel' ? (new \DateTime($date))->format('m/d/Y') : parent::getCellValue($field, $row, $outputType));
    }

    /**
     * Mark completed checklist items with a check icon. It goes on the cell (not in its content) so the
     * column stays a plain date for the date renderer and sorting, and still shows when there's no date.
     * Skipped for email, which doesn't load the icon font.
     */
    protected function getCellAttrs(array $field, array $row = [], string $outputType = ""): array {

        $doneCol = (is_string($field[1]) ? ($this->checklistDoneCols[$field[1]] ?? null) : null);

        if ($outputType == 'email' || $doneCol === null) {
            return [];
        }

        if (($row[$doneCol] ?? 0) == 1) {
            return ['class' => 'hhk-checklist-item bi bi-check2-circle', 'title' => 'Completed'];
        }

        return ['class' => 'hhk-checklist-item'];
    }

    public function generateMarkup(string $outputType = ""){
        $this->getResultSet();
        $uS = Session::getInstance();

        foreach($this->resultSet as &$r) {
            $r['Insurance'] = ($r['Insurance'] != '' ? HTMLContainer::generateMarkup('span','', array('class'=>'ui-icon ui-icon-comment insAction', 'style'=>'cursor:pointer;', 'data-idName'=>$r['idPatient'], 'id'=>'insAction' . $r['idPatient'], 'title'=>'View Insurance')) . $r["Insurance"] : $r["Insurance"]);
            $r['Status_Title'] = $r["hasVisit"] ? $r['Status_Title'] : HTMLContainer::generateMarkup('a', $r['Status_Title'], array('href'=>$uS->resourceURL . 'house/Reserve.php?rid=' . $r['idReservation']));
            $r['Name_Last'] = HTMLContainer::generateMarkup('a', $r['Name_Last'], array('href'=>$uS->resourceURL . 'house/GuestEdit.php?id=' . $r['idGuest'] . '&psg=' . $r['idPsg']));
            $r['Name_Last_Patient'] = HTMLContainer::generateMarkup('a', $r['Name_Last_Patient'], array('href'=>$uS->resourceURL . 'house/GuestEdit.php?id=' . $r['idPatient'] . '&psg=' . $r['idPsg']));
            if($uS->AcceptResvPaymt){ $r['PrePaymt'] = ($r['PrePaymt'] == 0 ? '' : '$' . number_format($r['PrePaymt'], 0)); }
        }

        return parent::generateMarkup($outputType);
    }
}