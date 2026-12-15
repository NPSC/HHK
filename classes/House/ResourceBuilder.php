<?php
namespace HHK\House;

use HHK\Checklist;
use HHK\Common;
use HHK\House\Reservation\Reservation_1;
use HHK\sec\{Session, WebInit};
use HHK\SysConst\ChecklistType;
use HHK\Tables\{EditRS, GenLookupsRS};
use HHK\TableLog\HouseLog;
use HHK\SysConst\{ReservationStatusType, GLTypeCodes};
use HHK\HTMLControls\HTMLContainer;
use HHK\HTMLControls\{HTMLTable,HTMLInput, HTMLSelector};
use HHK\House\Insurance\Insurance;
use HHK\SysConst\ReservationStatus;
use HHK\Tables\LookupsRS;
use HHK\Tables\House\{ResourceRS, RoomRS};
use HHK\Tables\Name\{NameDemogRS, NameRS, Name_GuestRS};
use HHK\Tables\Registration\{Hospital_StayRS, NoteRS};
use HHK\Tables\Reservation\ReservationRS;


/**
 *
 * @author Eric
 *
 */
class ResourceBuilder
{

    /**
     * Reservation cancel codes the code itself sets (cancel, no show, turned away): they can't be deleted.
     */
    const BUILTIN_CANCEL_CODES = [ReservationStatus::Canceled, ReservationStatus::NoShow, ReservationStatus::TurnDown];

    /**
     * Standard gen_lookups categories (Table_Name => Type) for the Lookups and Discounts category dropdowns.
     * The dropdowns are built from the categories that have items, so without this a category whose items were
     * all deleted would drop out of the list and nothing new could be added to it.
     */
    const LOOKUP_CATEGORIES = [
        'Diagnosis' => 'h',
        'Diagnosis_Category' => 'h',
        'Location' => 'h',
        'NoReturnReason' => 'h',
        'OOS_Codes' => 'h',
        'Patient_Rel_Type' => 'h',
        'Room_Rpt_Cat' => 'h',
        'Staff_Note_Category' => 'h',
        'Utilization_Category' => 'h',
        'Room_Cleaning_Days' => 'ha',
        'registration' => 'm',
        'Calendar_Status_Colors' => 'u',
        'ExcessPays' => 'u',
        'Fund' => 'u',
        'Incident_Status' => 'u',
        'Room_Status' => 'u',
        'Addnl_Charge' => 'ca',
        'House_Discount' => 'ca',
        'Room_Rate_Adjustment' => 'ca',
    ];

    /**
     * Lookup categories of the given types for a category dropdown: those with items plus the standard ones
     * with no items left, as [Type, Table_Name] rows.
     *
     * @param \PDO $dbh
     * @param array $types gen_lookups Type values
     * @return array
     */
    public static function getLookupCategories(\PDO $dbh, array $types) {

        $placeholders = implode(',', array_fill(0, count($types), '?'));
        $stmt = $dbh->prepare("SELECT DISTINCT `Type`, `Table_Name` FROM `gen_lookups` WHERE `Type` IN ($placeholders) ORDER BY `Table_Name`;");
        $stmt->execute(array_values($types));

        $categories = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_NUM) as $r) {
            $categories[$r[1]] = $r;
        }

        foreach (self::LOOKUP_CATEGORIES as $tableName => $type) {
            if (in_array($type, $types) && !isset($categories[$tableName])) {
                $categories[$tableName] = [$type, $tableName];
            }
        }

        ksort($categories, SORT_STRING | SORT_FLAG_CASE);

        return array_values($categories);
    }

    /**
     * Seed an empty lookup list with a 'New Entry' row, for the Add buttons on the builder pages.
     * Does nothing if the list already has entries, so a refreshed or double-submitted form is harmless.
     *
     * @param \PDO $dbh
     * @param string $tableName gen_lookups Table_Name
     * @param string $type gen_lookups Type
     * @return void
     */
    public static function addNewLookupEntry(\PDO $dbh, $tableName, $type) {

        $glRs = new GenLookupsRS();
        $glRs->Table_Name->setStoredVal($tableName);
        $glRs->Type->setStoredVal($type);

        if (count(EditRS::select($dbh, $glRs, [$glRs->Table_Name, $glRs->Type])) > 0) {
            return;
        }

        // unique code, the same way the lookup editor makes new entries
        $glRs = new GenLookupsRS();
        $glRs->Table_Name->setNewVal($tableName);
        $glRs->Code->setNewVal('g' . Common::incCounter($dbh, 'codes'));
        $glRs->Description->setNewVal('New Entry');
        $glRs->Type->setNewVal($type);
        $glRs->Order->setNewVal(10);
        EditRS::insert($dbh, $glRs);
    }


    /**
     * Summary of saveArchive
     * @param \PDO $dbh
     * @param mixed $desc
     * @param mixed $subt
     * @param mixed $tblName
     * @return mixed
     */
    public static function saveArchive(\PDO $dbh, $desc, $subt, $tblName) {
        $defaultCode = '';

        if (isset($desc)) {

            $uS = Session::getInstance();

            foreach ($desc as $k => $r) {

                $code = trim(filter_var($k, FILTER_SANITIZE_FULL_SPECIAL_CHARS));

                if ($code == '' || $tblName == '') {
                    continue;
                }

                $glRs = new GenLookupsRS();
                $glRs->Table_Name->setStoredVal($tblName);
                $glRs->Code->setStoredVal($code);
                $rows = EditRS::select($dbh, $glRs, array(
                    $glRs->Table_Name,
                    $glRs->Code
                ));

                if (count($rows) < 1) {
                    continue;
                }

                EditRS::loadRow($rows[0], $glRs);

                $newDesc = '';

                if ($r != '') {
                    $newDesc = filter_var($r, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                } else {
                    continue;
                }

                if (isset($subt[$code])) {
                    $newSubt = filter_var($subt[$code], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION);
                } else {
                    continue;
                }

                // Check if value changed.
                if ($glRs->Substitute->getStoredVal() != $newSubt) {

                    // Create new entry
                    $newRs = new GenLookupsRS();
                    $defaultCode = Common::incCounter($dbh, 'codes');

                    $newRs->Table_Name->setNewVal($tblName);
                    $newRs->Code->setNewVal($defaultCode);
                    $newRs->Description->setNewVal($newDesc);
                    $newRs->Substitute->setNewVal($newSubt);

                    EditRS::insert($dbh, $newRs);
                    $logText = HouseLog::getInsertText($newRs);
                    HouseLog::logGenLookups($dbh, $tblName, $defaultCode, $logText, 'insert', $uS->username);

                    // Update Old
                    $glRs->Type->setNewVal(GLTypeCodes::Archive);

                    $ctr = EditRS::update($dbh, $glRs, array(
                        $glRs->Table_Name,
                        $glRs->Code
                    ));
                    $logTextu = HouseLog::getUpdateText($glRs);
                    HouseLog::logGenLookups($dbh, $tblName, $code, $logTextu, 'update', $uS->username);
                } else {

                    // update
                    if ($newDesc != '') {
                        $glRs->Description->setNewVal($newDesc);
                    }

                    $ctr = EditRS::update($dbh, $glRs, array(
                        $glRs->Table_Name,
                        $glRs->Code
                    ));

                    if ($ctr > 0) {
                        $logText = HouseLog::getUpdateText($glRs);
                        HouseLog::logGenLookups($dbh, $tblName, $code, $logText, 'update', $uS->username);
                    }
                }
            }
        }

        return $defaultCode;
    }

    /**
     * Summary of getSelections
     * @param \PDO $dbh
     * @param mixed $tableName
     * @param mixed $type
     * @param mixed $labels
     * @param array $descriptions optional item descriptions
     * @return HTMLTable
     */
    /**
     * Which sign an amount in a charge/adjustment (Type 'ca') lookup table must have.
     *
     * @param string $tableName Addnl_Charge, House_Discount or Room_Rate_Adjustment
     * @return string 'pos', 'neg' or 'any'
     */
    public static function chargeAmountSign(string $tableName): string {

        return match ($tableName) {
            'House_Discount' => 'neg',
            'Room_Rate_Adjustment' => 'any',
            default => 'pos',
        };
    }

    /**
     * Normalize an amount in a charge/adjustment (Type 'ca') lookup table.
     * Additional charges are positive and discounts are negative, both to 2 decimal places.
     * Room rate adjustment percentages keep their sign and are not rounded.
     * Empty/invalid amounts are 0.
     *
     * @param string $tableName Addnl_Charge, House_Discount or Room_Rate_Adjustment
     * @param mixed $amount
     * @return string
     */
    public static function formatChargeAmount(string $tableName, $amount): string {

        $amount = preg_replace('/[^0-9.\-]/', '', (string) $amount);
        $amt = (is_numeric($amount) ? floatval($amount) : 0.0);

        $sign = self::chargeAmountSign($tableName);

        if ($sign == 'any') {
            // rate adjustment percentage: any float, not rounded
            return ($amt == 0 ? '0' : (string) $amt);
        }

        $amt = ($sign == 'neg' ? 0 - abs($amt) : abs($amt));

        // round first so tiny values like -0.001 don't format as "-0.00"
        $amt = round($amt, 2);

        return number_format($amt == 0 ? 0 : $amt, 2, '.', '');
    }

    public static function getSelections(\PDO $dbh, $tableName, $type, $labels, array $descriptions = []) {

        $uS = Session::getInstance();
        $diags = array();
        $diagCats = array();

        if ($tableName == $labels->getString('hospital', 'diagnosis', DIAGNOSIS_TABLE_NAME)) {
            $tableName = DIAGNOSIS_TABLE_NAME;
        } else if ($tableName == $labels->getString('hospital', 'location', LOCATION_TABLE_NAME)) {
            $tableName = LOCATION_TABLE_NAME;
        }

        // Generate selectors.
        if ($tableName == RESERV_STATUS_TABLE_NAME) {

            $lookups = Common::readLookups($dbh, $type, 'Code', true);

            // get Cancel Codes
            foreach ($lookups as $lookup) {
                if ( isset ($lookup['Code']) && $lookup['Type'] == ReservationStatusType::Cancelled) {
                    $diags[] = $lookup;
                }
            }

        } else if($tableName == "insurance_type") {

            $stmt = $dbh->prepare("SELECT
    `t`.`idInsurance_type` AS 'Table_Name', `t`.`Title` AS 'Description', IF(`t`.`Status` = 'a','y',''),'', `t`.`List_Order` AS 'Order'
FROM
    `insurance_type` `t`
ORDER BY `t`.`List_Order`;");
            $stmt->execute();

            $diags = $stmt->fetchAll(\PDO::FETCH_NUM);


        } else if($tableName == DIAGNOSIS_TABLE_NAME){
            $diags = Common::readGenLookupsPDO($dbh, $tableName, 'Order');
            $diagCats = Common::readGenLookupsPDO($dbh, "Diagnosis_Category", "Description");
            foreach($diags as $key=>$diag){
                    if(!empty($diag['Substitute'])){
                        // a deleted category shows as no category
                        $diags[$key][2] = $diagCats[$diag['Substitute']][1] ?? '';
                    }
                }
        }else {
            $diags = Common::readGenLookupsPDO($dbh, $tableName, 'Order');
        }

        $isChecklist = ($type == GlTypeCodes::Demographics && Checklist::isChecklistTable($tableName));
        // "Replace With" options, built once.  Each row's dropdown is sent empty and filled from the hidden
        // template in the header when needed (rescBuilder.js) - a full copy per row was N x N options.
        $replaceOptions = $diags;
        if ($type == GLTypeCodes::CA || $tableName == RESERV_STATUS_TABLE_NAME) {
            // index 2 would make option groups (charge amount, cancel code Use flag)
            foreach ($replaceOptions as $k => $diag) {
                unset($replaceOptions[$k][2]);
            }
        }

        $hasReplaceCol = ($type != GlTypeCodes::m && $type != GlTypeCodes::U);
        $replaceTemplate = ($hasReplaceCol
            ? HTMLSelector::generateMarkup(HTMLSelector::doOptionsMkup($replaceOptions, ''), ['class' => 'hhk-replaceWithTemplate', 'style' => 'display:none;', 'disabled' => 'disabled'])
            : '');

        $tbl = new HTMLTable();

        $hdrTr =
        HTMLTable::makeTh('')
             . HTMLTable::makeTh(count($diags) . ' Entries')
              . ($tableName == DIAGNOSIS_TABLE_NAME ? HTMLTable::makeTh('Category') : '')
               . ($type == GlTypeCodes::CA ? HTMLTable::makeTh('Amount') : '')
                . ($type == GlTypeCodes::HA ? HTMLTable::makeTh('Days') : '')
                 . ((($type == GlTypeCodes::Demographics && !$isChecklist) || $tableName == "Calendar_Status_Colors") ? HTMLTable::makeTh('Font Color') . HTMLTable::makeTh('Background Color') : '')
                 . ($type == GlTypeCodes::Demographics ? HTMLTable::makeTh('Icon <a href="https://icons.getbootstrap.com/" target="_blank" class="ml-2" title="More Info"><i class="bi bi-info-circle-fill"></i></a>') : '')
                 . ($isChecklist ? HTMLTable::makeTh('Icon Color') . HTMLTable::makeTh('Required', ['title' => 'Unchecked required items show their icon on the calendar']) : '')
                  . ($tableName == RESERV_STATUS_TABLE_NAME ? HTMLTable::makeTh('Use') : '')
                  . ($type == GlTypeCodes::U ? '' : ($type == GlTypeCodes::m ? HTMLTable::makeTh('Use') : HTMLTable::makeTh('Delete') . HTMLTable::makeTh('Replace With' . $replaceTemplate, ['class' => 'hhk-replaceWithCol', 'style' => 'display:none;'])));

        $tbl->addHeaderTr($hdrTr);

        foreach ($diags as $d) {

            $cbDelMU = '';

            if ($tableName == RESERV_STATUS_TABLE_NAME) {

                // Use hides a cancel code without deleting it; built-in codes can't be deleted
                $useAttrs = [
                    'name' => 'cbDiagUse[' . $d[0] . ']',
                    'type' => 'checkbox'
                ];

                if (strtolower($d['Use']) == 'y') {
                    $useAttrs['checked'] = 'checked';
                }

                $cbDelMU = HTMLTable::makeTd(HTMLInput::generateMarkup('', $useAttrs))
                    . HTMLTable::makeTd(in_array($d[0], self::BUILTIN_CANCEL_CODES) ? '' : HTMLInput::generateMarkup('', [
                        'name' => 'cbDiagDel[' . $d[0] . ']',
                        'type' => 'checkbox',
                        'class' => 'hhkdiagdelcb',
                        'data-did' => 'selDiagDel[' . $d[0] . ']'
                    ]));

            } else if ($type == GlTypeCodes::m) {

                $ary = array(
                    'name' => 'cbDiagDel[' . $d[0] . ']',
                    'type' => 'checkbox',
                    'class' => 'hhkdiagdelcb'
                );

                if (strtolower($d[2]) == 'y') {
                    $ary['checked'] = 'checked';
                }

                $cbDelMU = HTMLTable::makeTd(HTMLInput::generateMarkup('', $ary));

            } else if ($type == GlTypeCodes::Demographics && $d[0] == 'z') {

                $cbDelMU = HTMLTable::makeTd('');
            } else if ($type != GlTypeCodes::U) {

                $cbDelMU = HTMLTable::makeTd(HTMLInput::generateMarkup('', array(
                    'name' => 'cbDiagDel[' . $d[0] . ']',
                    'type' => 'checkbox',
                    'class' => 'hhkdiagdelcb',
                    'data-did' => 'selDiagDel[' . $d[0] . ']'
                )));
            }

            $txtDiagAttrs = ['name' => 'txtDiag[' . $d[0] . ']', 'title' => (isset($descriptions[$d[0]]) ? $descriptions[$d[0]] : '')];

            if($tableName == "Calendar_Status_Colors"){
                $txtDiagAttrs["readonly"] = "readonly";
                $txtDiagAttrs["size"] = "30";
            }
            $tbl->addBodyTr(
                HTMLTable::makeTd(
                    HTMLContainer::generateMarkup("span", "", ["class" => "ui-icon ui-icon-arrowthick-2-n-s"]) .
                    HTMLInput::generateMarkup(($tableName == RESERV_STATUS_TABLE_NAME ? $d['Order'] : $d[4]), ["name" => 'txtDOrder[' . $d[0] . ']', "type" => "hidden"])
                    ,
                    ["class" => "sort-handle", "title" => "Drag to sort"]
                ) .
                HTMLTable::makeTd(
                    HTMLInput::generateMarkup($d[1], $txtDiagAttrs)
                ) .
                ($tableName == DIAGNOSIS_TABLE_NAME ?
                    HTMLTable::makeTd(
                        HTMLSelector::generateMarkup(HTMLSelector::doOptionsMkup($diagCats, $d['Substitute']), ['name' => 'selDiagCat[' . $d[0] . ']'])
                    ) : ''
                ) .

                ($type == GlTypeCodes::HA || $type == GlTypeCodes::CA
                    ? HTMLTable::makeTd(
                        HTMLInput::generateMarkup(
                            ($type == GlTypeCodes::CA ? self::formatChargeAmount($tableName, $d[2]) : $d[2]),
                            [
                                'size' => '10',
                                'style' => 'text-align:right;',
                                'name' => 'txtDiagAmt[' . $d[0] . ']'
                            ] + ($type == GlTypeCodes::CA ? ['class' => 'hhk-chargeAmt', 'data-sign' => self::chargeAmountSign($tableName)] : [])
                        )
                    )

                    : ''
                ) .

                self::makeRibbonColorMkup($type, $tableName, $d) .

                ($isChecklist ? self::makeChecklistMkup($d) : '') .

                $cbDelMU .

                ($hasReplaceCol ?
                    HTMLTable::makeTd(HTMLSelector::generateMarkup('', ['name' => 'selDiagDel[' . $d[0] . ']', 'class' => 'hhk-replaceWith', 'style' => 'display:none;']), ['class' => 'hhk-replaceWithCol', 'style' => 'display:none;'])
                    : '')

            );
        }

        // New Entry Markup?
        if ($type != GlTypeCodes::U && $type != GlTypeCodes::m) {
            // new entry row

            $newRibbonMkup = ($type == GlTypeCodes::Demographics && !$isChecklist ? self::makeRibbonColorMkup($type, $tableName, [0, '', '', 'Attributes' => '']) : '');
            $colspan = ($newRibbonMkup != '' ? 2 : ($type == GLTypeCodes::Demographics ? 5 : ($tableName == RESERV_STATUS_TABLE_NAME ? 3 : 2)));

            $tbl->addBodyTr(
                HTMLTable::makeTd(
                    HTMLContainer::generateMarkup("span", "", array("class"=>"ui-icon ui-icon-arrowthick-2-n-s")) .
                    HTMLInput::generateMarkup("", ["name"=>'txtDOrder[0]', "type"=>"hidden"])
                    , ["class"=>"sort-handle", "title"=>"Drag to sort"])
                . HTMLTable::makeTd(HTMLInput::generateMarkup('', ['name' => 'txtDiag[0]']))
                . ($tableName == DIAGNOSIS_TABLE_NAME && count($diagCats) > 0 ?
                    HTMLTable::makeTd(HTMLSelector::generateMarkup(HTMLSelector::doOptionsMkup($diagCats, ''), ['name' => 'selDiagCat[0]'])) : '')
                . ($type == GlTypeCodes::HA || $type == GlTypeCodes::CA ?
                    HTMLTable::makeTd(HTMLInput::generateMarkup('', ['size' => '10', 'style' => 'text-align:right;', 'name' => 'txtDiagAmt[0]']
                        + ($type == GlTypeCodes::CA ? ['class' => 'hhk-chargeAmt', 'data-sign' => self::chargeAmountSign($tableName)] : []))) : '')
                . $newRibbonMkup
                . HTMLTable::makeTd('New', ['colspan' => $colspan])
            );
        }

        return $tbl;
    }

    public static function makeRibbonColorMkup(string $type, string $tableName, array $d){
        $uS = Session::getInstance();
        $mkup = "";
        $fontColor = "";
        $backgroundColor = "";
        $iconClass = "";

        if(($type == GlTypeCodes::Demographics || $tableName == "Calendar_Status_Colors")){
            if($d["Attributes"]){
                $attributes = json_decode($d["Attributes"], true);
                $fontColor = isset($attributes['fontColor']) ? $attributes["fontColor"] : "";
                $backgroundColor = isset($attributes["backgroundColor"]) ? $attributes["backgroundColor"] : "";
                $iconClass = isset($attributes["iconClass"]) ? $attributes["iconClass"] : "";
            }

            if ($fontColor == "" && $backgroundColor == "") {
                $splits = explode(',', $d[2]);
                $fontColor = (isset($splits[0]) && $splits[0] != '' ? $splits[0] : ($uS->DefCalEventTextColor != '' ? $uS->DefCalEventTextColor : "#ffffff"));
                $backgroundColor = (isset($splits[1]) && $splits[1] != '' ? $splits[1] : ($uS->DefaultCalEventColor != '' ? $uS->DefaultCalEventColor : "#3788d8"));
            }

            // Checklist items only color their icon - see makeChecklistMkup()
            if (!Checklist::isChecklistTable($tableName)) {
                //font color
                $mkup .= HTMLTable::makeTd(
                    HTMLInput::generateMarkup($fontColor,
                    [
                        'size' => '10',
                        'name' => 'txtDiagFontColor[' . $d[0] . ']',
                        'type'=>'color'
                    ])
                );

                //background color
                $mkup .= HTMLTable::makeTd(
                    HTMLInput::generateMarkup($backgroundColor,
                    [
                        'size' => '10',
                        'name' => 'txtDiagBkColor[' . $d[0] . ']',
                        'type'=>'color'
                    ])
                );
            }

            if ($type == GlTypeCodes::Demographics) {
                //icon
                $mkup .= HTMLTable::makeTd(
                    HTMLInput::generateMarkup(
                        $iconClass,
                        [
                            'size' => '20',
                            'name' => 'txtDiagIconClass[' . $d[0] . ']',
                            'type' => 'text',
                            'class'=>"bs-icon"
                        ]
                    )
                    . HTMLContainer::generateMarkup(
                        "i",
                        "",
                        [
                            'style'=>'font-size: 1.1rem;',
                            'class' => 'demogIconPreview mx-2 ' . $iconClass
                        ]
                    )
                );
            }
        }
        return $mkup;
    }

    public static function makeChecklistMkup(array $d){
        $uS = Session::getInstance();

        $attributes = (!empty($d["Attributes"]) ? json_decode($d["Attributes"], true) : []);

        if (!is_array($attributes)) {
            $attributes = [];
        }

        // Older items stored the icon color as fontColor
        $iconColor = Checklist::getIconColor($attributes);
        if ($iconColor == '') {
            $iconColor = ($uS->DefCalEventTextColor != '' ? $uS->DefCalEventTextColor : "#ffffff");
        }

        $mkup = HTMLTable::makeTd(
            HTMLInput::generateMarkup($iconColor,
            [
                'size' => '10',
                'name' => 'txtDiagIconColor[' . $d[0] . ']',
                'type'=>'color'
            ])
        );

        $cbAttr = [
            'name' => 'cbDiagRequired[' . $d[0] . ']',
            'type' => 'checkbox',
        ];

        if (!empty($attributes[Checklist::RequiredAttr])) {
            $cbAttr['checked'] = 'checked';
        }

        return $mkup . HTMLTable::makeTd(HTMLInput::generateMarkup('', $cbAttr), ['style' => 'text-align:center;']);
    }

    /**
     * Summary of checkLookups
     * @param \PDO $dbh
     * @param mixed $post
     * @param mixed $labels
     * @return never
     */
    public static function checkLookups(\PDO $dbh, $post, $labels) {

        $uS = Session::getInstance();
        $tableName = filter_var($post['table'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

        if ($tableName == '') {
            echo '';
            exit();
        }

        if ($tableName == $labels->getString('hospital', 'diagnosis', DIAGNOSIS_TABLE_NAME)) {
            $tableName = DIAGNOSIS_TABLE_NAME;
        } else if ($tableName == $labels->getString('hospital', 'location', LOCATION_TABLE_NAME)) {
            $tableName = LOCATION_TABLE_NAME;
        } else if ($tableName == "ReservStatus") {
            $tableName = RESERV_STATUS_TABLE_NAME;
        }

        $cmd = '';
        $type = '';

        if (isset($post['cmd'])) {
            $cmd = filter_var($post['cmd'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        }

        if (isset($post['tp'])) {
            $type = filter_var($post['tp'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        }

        // Save
        if ($cmd == 'save') {

            $postLookups = (filter_has_var(INPUT_POST, "lookups")) ? json_decode(filter_input(INPUT_POST, "lookups", FILTER_UNSAFE_RAW), true) : [];

            // Reservation cancel codes live in the lookups table, not gen_lookups
            if (isset($postLookups['selmisc'])) {

                if (isset($postLookups['txtDiag'][0]) && $postLookups['txtDiag'][0] != '') {
                    $newOrder = (isset($postLookups['txtDOrder'][0]) && $postLookups['txtDOrder'][0] !== '' ? intval($postLookups['txtDOrder'][0]) : null);
                    static::addCancelCode($dbh, $postLookups['selmisc'], filter_var($postLookups['txtDiag'][0], FILTER_SANITIZE_FULL_SPECIAL_CHARS), $newOrder);
                }

                unset($postLookups['txtDiag'][0], $postLookups['txtDOrder'][0]);

                $miscMessages = static::replaceLookups(
                    $dbh,
                    $postLookups['selmisc'],
                    (isset($postLookups['txtDiag']) ? $postLookups['txtDiag'] : []),
                    (isset($postLookups['cbDiagUse']) ? $postLookups['cbDiagUse'] : []),
                    (isset($postLookups['txtDOrder']) ? $postLookups['txtDOrder'] : []),
                    (isset($postLookups['cbDiagDel']) ? $postLookups['cbDiagDel'] : []),
                    (isset($postLookups['selDiagDel']) ? $postLookups['selDiagDel'] : [])
                );

                // This user's session caches the statuses (Reservation_1::setStatus checks it), so reload it
                WebInit::loadSessionGuestLookups($dbh);

                $tbl = self::getSelections($dbh, RESERV_STATUS_TABLE_NAME, $postLookups['selmisc'], $labels);

                foreach ($miscMessages as $m) {
                    echo HTMLContainer::generateMarkup('p', $m, ['class' => 'ui-state-error ui-corner-all', 'style' => 'padding:3px; margin:3px 0;']);
                }

                echo $tbl->generateMarkup(array("class" => "sortable"));
                exit();
            }

            // Check for a new entry
            if (isset($postLookups['txtDiag'][0]) && $postLookups['txtDiag'][0] != '') {

                // new entry
                $dText = filter_var($postLookups['txtDiag'][0], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                $aText = '';

                if(isset($postLookups['selDiagCat'][0])){
                    $aText = filter_var($postLookups['selDiagCat'][0], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                }

                if ($tableName == 'Patient_Rel_Type') {
                    $aText = $labels->getString('MemberType', 'visitor', 'Guest').'s';
                }

                if (isset($postLookups['txtDiagAmt'][0])) {
                    if ($type == GlTypeCodes::CA) {
                        $aText = self::formatChargeAmount($tableName, $postLookups['txtDiagAmt'][0]);
                    } else {
                        $aText = filter_var($postLookups['txtDiagAmt'][0], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                    }
                }

                $orderNumber = 0;
                if (isset($postLookups['txtDOrder'][0])) {
                    $orderNumber = intval(filter_var($postLookups['txtDOrder'][0], FILTER_SANITIZE_NUMBER_INT), 10);
                }

                // Check for an entry with the same description
                $stmt = $dbh->prepare("SELECT COUNT(*) FROM `gen_lookups` WHERE `Table_Name` = :tableName AND LOWER(`Description`) = :description;");
                $stmt->execute([':tableName' => $tableName, ':description' => strtolower($dText)]);
                $rows = $stmt->fetchAll(\PDO::FETCH_NUM);

                if ($rows[0][0] == 0) {
                    // Not there.
                    $newCode = 'g' . Common::incCounter($dbh, 'codes');

                    $glRs = new GenLookupsRS();
                    $glRs->Table_Name->setNewVal($tableName);
                    $glRs->Code->setNewVal($newCode);
                    $glRs->Description->setNewVal($dText);
                    $glRs->Substitute->setNewVal($aText);
                    $glRs->Type->setNewVal($type);
                    $glRs->Order->setNewVal($orderNumber);

                    if (isset($postLookups['txtDiagFontColor'][0]) && isset($postLookups['txtDiagBkColor'][0])) {
                        $newAttributes = [
                            "fontColor" => $postLookups['txtDiagFontColor'][0],
                            "backgroundColor" => $postLookups['txtDiagBkColor'][0],
                        ];
                        if (isset($postLookups['txtDiagIconClass'][0])) {
                            $newAttributes["iconClass"] = $postLookups['txtDiagIconClass'][0];
                        }
                        $glRs->Attributes->setNewVal(json_encode($newAttributes));
                    }

                    EditRS::insert($dbh, $glRs);

                    $logText = HouseLog::getInsertText($glRs);
                    HouseLog::logGenLookups($dbh, $tableName, $newCode, $logText, "insert", $uS->username);
                }

                unset($postLookups['txtDiag'][0]);
            }

            $rep = NULL;

            $demos = Common::readGenLookupsPDO($dbh, 'Demographics');

            // Define the return functions.
            if (isset($demos[$tableName])) {

                if ($tableName == 'Gender') {
                    $rep = function ($dbh, $newId, $oldId, $tableName) {
                        return EditRS::replaceValue($dbh, new NameRS(), $tableName, $oldId, $newId);
                    };
                } else {
                    $rep = function ($dbh, $newId, $oldId, $tableName) {
                        if (property_exists(NameDemogRS::class, $tableName)) {
                            return EditRS::replaceValue($dbh, new NameDemogRS(), $tableName, $oldId, $newId);
                        }

                        // a demographic column NameDemogRS doesn't define
                        $stmt = $dbh->prepare("update name_demog set `" . str_replace('`', '', $tableName) . "` = :newId where `" . str_replace('`', '', $tableName) . "` = :oldId");
                        $stmt->execute([':newId' => $newId, ':oldId' => $oldId]);
                        return $stmt->rowCount();
                    };
                }
            } else {
                switch ($tableName) {

                    case 'Patient_Rel_Type':

                        $rep = function ($dbh, $newId, $oldId) {
                            return EditRS::replaceValue($dbh, new Name_GuestRS(), 'Relationship_Code', $oldId, $newId);
                        };

                        $verify = "SELECT `n`.`Relationship_Code` FROM `name_guest` `n` LEFT JOIN `gen_lookups` `g` ON `n`.`Relationship_Code` = `g`.`Code` WHERE `g`.`Table_Name` = 'Patient_Rel_Type' AND `g`.`Code` IS NULL;";
                        break;

                    case 'Diagnosis':

                        $rep = function ($dbh, $newId, $oldId) {
                            return EditRS::replaceValue($dbh, new Hospital_StayRS(), 'Diagnosis', $oldId, $newId);
                        };

                        $verify = "SELECT `hs`.`Diagnosis` FROM `hospital_stay` `hs` LEFT JOIN `gen_lookups` `g` ON `hs`.`Diagnosis` = `g`.`Code` WHERE `g`.`Table_Name` = 'Diagnosis' AND `g`.`Code` IS NULL;";
                        break;

                    case 'Diagnosis_Category':

                        $rep = function ($dbh, $newId, $oldId) {
                            $glRs = new GenLookupsRS();
                            $glRs->Table_Name->setStoredVal('Diagnosis');
                            $glRs->Substitute->setStoredVal($oldId);
                            $glRs->Substitute->setNewVal($newId);
                            return EditRS::update($dbh, $glRs, array($glRs->Table_Name, $glRs->Substitute));
                        };
                        break;

                    case 'Staff_Note_Category':

                        $rep = function ($dbh, $newId, $oldId) {
                            // staff notes only
                            $stmt = $dbh->prepare("select distinct n.idNote from note n join link_note sn on n.idNote = sn.idNote and sn.linkType = 'staff' where n.Category = :oldId");
                            $stmt->execute([':oldId' => $oldId]);

                            $count = 0;
                            foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $idNote) {
                                $count += EditRS::updateFields($dbh, new NoteRS(), ['idNote' => $idNote], ['Category' => $newId]);
                            }
                            return $count;
                        };

                        $verify = "SELECT `n`.`Category` FROM `note` `n` LEFT JOIN `gen_lookups` `g` ON `n`.`Category` = `g`.`Code` WHERE `g`.`Table_Name` = 'Staff_Note_Category' AND `g`.`Code` IS NULL;";
                        break;

                    case 'Location':

                        $rep = function ($dbh, $newId, $oldId) {
                            return EditRS::replaceValue($dbh, new Hospital_StayRS(), 'Location', $oldId, $newId);
                        };
                        break;

                    case 'Utilization_Category':

                        $rep = function ($dbh, $newId, $oldId) {
                            return EditRS::replaceValue($dbh, new ResourceRS(), 'Utilization_Category', $oldId, $newId);
                        };
                        break;

                    case 'Room_Cleaning_Days':

                        $rep = function ($dbh, $newId, $oldId) {
                            return EditRS::replaceValue($dbh, new RoomRS(), 'Cleaning_Cycle_Code', $oldId, $newId);
                        };
                        break;

                    case 'NoReturnReason':

                        $rep = function ($dbh, $newId, $oldId) {
                            return EditRS::replaceValue($dbh, new NameDemogRS(), 'No_Return', $oldId, $newId);
                        };
                        break;

                    case ChecklistType::PSG:
                    case ChecklistType::Reservation:
                    case ChecklistType::Visit:
                    case ChecklistType::Hospital:

                        $rep = function ($dbh, $newId, $oldId, $tblName) {
                            $rowCount = 0;

                            // IGNORE skips entities that already have the new item checked; their old rows are removed below.
                            if ($newId != '') {
                                $stmt = $dbh->prepare("update ignore checklist_item set `GL_Code` = :newId where `GL_TableName` = :tblName and `GL_Code` = :oldId;");
                                $stmt->execute([':newId' => $newId, ':tblName' => $tblName, ':oldId' => $oldId]);
                                $rowCount = $stmt->rowCount();
                            }

                            $stmt = $dbh->prepare("delete from checklist_item where `GL_TableName` = :tblName and `GL_Code` = :oldId;");
                            $stmt->execute([':tblName' => $tblName, ':oldId' => $oldId]);

                            return $rowCount + $stmt->rowCount();
                        };
                        break;
                }
            }

            $amounts = array();

            $attributes = [];
            if(isset($postLookups['txtDiagFontColor']) && isset($postLookups['txtDiagBkColor'])){
                foreach ($postLookups['txtDiagFontColor'] as $k =>$fontColor){
                    $attributes[$k] = ["fontColor"=>$fontColor];
                    if (isset($postLookups['txtDiagBkColor'][$k])) {
                        $attributes[$k]["backgroundColor"] = $postLookups['txtDiagBkColor'][$k];
                    }
                    if (isset($postLookups['txtDiagIconClass'][$k])) {
                        $attributes[$k]["iconClass"] = $postLookups['txtDiagIconClass'][$k];
                    }
                }
            }

            // Checklist items have an icon color instead of font/background colors
            if (Checklist::isChecklistTable($tableName) && isset($postLookups['txtDiagIconClass'])) {
                foreach ($postLookups['txtDiagIconClass'] as $k => $iconClass) {
                    $attributes[$k] = [
                        "iconClass" => $iconClass,
                        Checklist::IconColorAttr => ($postLookups['txtDiagIconColor'][$k] ?? ''),
                        Checklist::RequiredAttr => isset($postLookups['cbDiagRequired'][$k]),
                    ];
                }
            }

            if (isset($postLookups['txtDiagAmt'])) {

                foreach ($postLookups['txtDiagAmt'] as $k => $a) {
                    if ($type == GlTypeCodes::CA) {
                        $a = self::formatChargeAmount($tableName, $a);
                    } else if (is_numeric($a)) {
                        $a = floatval($a);
                    }

                    $amounts[$k] = $a;
                }
            }elseif(isset($postLookups['selDiagCat'])){
                $amounts = filter_var_array($postLookups['selDiagCat'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $codeArray = (isset($postLookups['txtDiag']) ? filter_var_array($postLookups['txtDiag'], FILTER_SANITIZE_FULL_SPECIAL_CHARS) : array());
            $orderNums = (isset($postLookups['txtDOrder']) ? filter_var_array($postLookups['txtDOrder'], FILTER_SANITIZE_NUMBER_INT) : array());

            if ($type === GlTypeCodes::m) {

                foreach ($codeArray as $c => $v) {

                    $gluRs = new GenLookupsRS();
                    $gluRs->Table_Name->setStoredVal($tableName);
                    $gluRs->Code->setStoredVal($c);

                    $rw = EditRS::select($dbh, $gluRs, array(
                        $gluRs->Table_Name,
                        $gluRs->Code
                    ));

                    if (count($rw) == 1) {

                        $gluRs = new GenLookupsRS();
                        EditRS::loadRow($rw[0], $gluRs);

                        $desc = '';
                        if (isset($postLookups['txtDiag'][$c])) {
                            $desc = filter_var($postLookups['txtDiag'][$c], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                        }

                        $orderNumber = 0;
                        if (isset($postLookups['txtDOrder'][$c])) {
                            $orderNumber = intval(filter_var($postLookups['txtDOrder'][$c], FILTER_SANITIZE_NUMBER_INT), 10);
                        }

                        $use = '';
                        if (isset($postLookups['cbDiagDel'][$c])) {
                            $use = 'y';
                            if (isset($demos[$tableName])) {
                                $ribbonRs = new GenLookupsRS();
                                $ribbonRs->Table_Name->setStoredVal('RibbonColors');
                                $ribbonRs->Code->setStoredVal($c);

                                if (count(EditRS::select($dbh, $ribbonRs, array($ribbonRs->Table_Name, $ribbonRs->Code))) == 0) {
                                    $ribbonRs->Table_Name->setNewVal('RibbonColors');
                                    $ribbonRs->Code->setNewVal($c);
                                    $ribbonRs->Description->setNewVal($desc);
                                    $ribbonRs->Order->setNewVal($orderNumber + 100);
                                    EditRS::insert($dbh, $ribbonRs);
                                }
                            }
                        } else {
                            $ribbonRs = new GenLookupsRS();
                            $ribbonRs->Table_Name->setStoredVal('RibbonColors');
                            $ribbonRs->Code->setStoredVal($c);
                            EditRS::delete($dbh, $ribbonRs, array($ribbonRs->Table_Name, $ribbonRs->Code));
                        }

                        $gluRs->Description->setNewVal($desc);
                        $gluRs->Substitute->setNewVal($use);
                        $gluRs->Order->setNewVal($orderNumber);

                        $upCtr = EditRS::update($dbh, $gluRs, array(
                            $gluRs->Table_Name,
                            $gluRs->Code
                        ));

                        if ($upCtr > 0) {

                            $logText = HouseLog::getUpdateText($gluRs);
                            HouseLog::logGenLookups($dbh, $tableName, $c, $logText, "update", $uS->username);
                        }


                    }
                }
            } else {
                static::replaceGenLk($dbh, $tableName, $codeArray, $amounts, $attributes, $orderNums, (isset($postLookups['cbDiagDel']) ? $postLookups['cbDiagDel'] : NULL), $rep, (isset($postLookups['cbDiagDel']) ? ($postLookups['selDiagDel'] ?? array()) : array()));
            }
        }

        if($cmd == "load" && $tableName == "insurance"){
            $insurance = new Insurance();
            $insurance->loadInsurances($dbh, $type);
            echo $insurance->generateTblMarkup();
            exit();
        }

        if($cmd == "save" && $tableName == "Checklist"){
            echo Checklist::createEditMarkup($dbh);
            exit();
        }


        // Generate selectors.
        $tbl = self::getSelections($dbh, $tableName, $type, $labels);

        echo ($tbl->generateMarkup(array("class"=>"sortable")));
        exit();

    }


    public static function saveGenLk(\PDO $dbh, $tblName, array $desc, array $subt, ?array $del, array $type = array())
    {
        foreach ($desc as $k => $r) {

            $code = trim(filter_var($k, FILTER_SANITIZE_FULL_SPECIAL_CHARS));

            if ($code == '') {
                continue;
            }

            $glRs = new GenLookupsRS();
            $glRs->Table_Name->setStoredVal($tblName);
            $glRs->Code->setStoredVal($code);

            $rates = EditRS::select($dbh, $glRs, array(
                $glRs->Table_Name,
                $glRs->Code
            ));

            if (count($rates) == 1) {

                $uS = Session::getInstance();

                EditRS::loadRow($rates[0], $glRs);

                if ($del != NULL && isset($del[$code])) {
                    // delete
                    EditRS::delete($dbh, $glRs, array(
                        $glRs->Table_Name,
                        $glRs->Code
                    ));
                    $logText = HouseLog::getDeleteText($glRs, $tblName . $code);
                    HouseLog::logGenLookups($dbh, $tblName, $code, $logText, 'delete', $uS->username);
                } else {
                    // update
                    if (isset($desc[$code])) {
                        $glRs->Description->setNewVal(filter_var($desc[$code], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
                    }
                    if (isset($subt[$code])) {
                        $glRs->Substitute->setNewVal(filter_var($subt[$code], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION));
                    }
                    if (isset($type[$code])) {
                        $glRs->Type->setNewVal(filter_var($type[$code], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION));
                    }

                    $ctr = EditRS::update($dbh, $glRs, array(
                        $glRs->Table_Name,
                        $glRs->Code
                    ));

                    if ($ctr > 0) {
                        $logText = HouseLog::getUpdateText($glRs);
                        HouseLog::logGenLookups($dbh, $tblName, $code, $logText, 'update', $uS->username);
                    }
                }
            }
        }
    }

    /**
     * Summary of replaceGenLk
     * @param \PDO $dbh
     * @param string $tblName
     * @param mixed $desc
     * @param mixed $subt
     * @param mixed $order
     * @param mixed $del
     * @param mixed $replace
     * @param mixed $replaceWith
     * @return float|int
     */
    public static function replaceGenLk(\PDO $dbh, $tblName, $desc, $subt, $attributes, $order, $del, $replace, $replaceWith)
    {
        $rowsAffected = 0;

        if (isset($desc)) {

            foreach ($desc as $k => $r) {

                $code = trim(filter_var($k, FILTER_SANITIZE_FULL_SPECIAL_CHARS));

                if ($code == '') {
                    continue;
                }

                $glRs = new GenLookupsRS();
                $glRs->Table_Name->setStoredVal($tblName);
                $glRs->Code->setStoredVal($code);

                $rates = EditRS::select($dbh, $glRs, array(
                    $glRs->Table_Name,
                    $glRs->Code
                ));

                if (count($rates) == 1) {
                    $uS = Session::getInstance();

                    EditRS::loadRow($rates[0], $glRs);

                    if ($del != NULL && isset($del[$code])) {

                        // delete
                        if (is_null($replace) === FALSE) {

                            // no choice made posts nothing now (the dropdowns start empty) - same as the old blank option
                            $rowCount = $replace($dbh, $replaceWith[$code] ?? '', $code, $tblName);

                            if ($rowCount !== FALSE) {
                                $rowsAffected += $rowCount;
                            }
                        }

                        EditRS::delete($dbh, $glRs, array(
                            $glRs->Table_Name,
                            $glRs->Code
                        ));
                        $logText = HouseLog::getDeleteText($glRs, $tblName . $code);
                        HouseLog::logGenLookups($dbh, $tblName, $code, $logText, 'delete', $uS->username);
                    } else {
                        // update
                        if (isset($desc[$code]) && $desc[$code] != '') {
                            $glRs->Description->setNewVal(filter_var($desc[$code], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
                        }

                        if (isset($subt[$code])) {

                            if (is_numeric($subt[$code])) {
                                $glRs->Substitute->setNewVal(filter_var($subt[$code], FILTER_SANITIZE_NUMBER_FLOAT, FILTER_FLAG_ALLOW_FRACTION));
                            } else {
                                $glRs->Substitute->setNewVal(filter_var($subt[$code], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
                            }
                        }

                        if (isset($attributes[$code])) {
                            $attributes[$code] = json_encode($attributes[$code]);
                            $glRs->Attributes->setNewVal($attributes[$code]);
                        }

                        if (isset($order[$code])) {

                            $glRs->Order->setNewVal(intval(filter_var($order[$code], FILTER_SANITIZE_NUMBER_INT), 10));
                        }

                        $ctr = EditRS::update($dbh, $glRs, array(
                            $glRs->Table_Name,
                            $glRs->Code
                        ));

                        if ($ctr > 0) {
                            $logText = HouseLog::getUpdateText($glRs);
                            HouseLog::logGenLookups($dbh, $tblName, $code, $logText, 'update', $uS->username);
                        }
                    }
                }
            }
        }

        return $rowsAffected;
    }

    /**
     * Add a reservation cancel code (lookups Category 'ReservStatus', Type cancelled).
     * Codes are c + the next number after the highest existing cN code; reservation.Status is VARCHAR(5).
     * Does nothing if a status with the same title already exists.
     *
     * @param \PDO $dbh
     * @param string $category lookups Category, must be 'ReservStatus'
     * @param string $title
     * @param int|null $order list position; null puts it at the end
     * @return string the new code, or '' if none was added
     */
    public static function addCancelCode(\PDO $dbh, $category, $title, ?int $order = null): string
    {
        $title = trim((string) $title);

        if ($category != 'ReservStatus' || $title == '') {
            return '';
        }

        $statuses = Common::readLookups($dbh, $category, 'Code', true);
        $maxNum = 0;
        $maxOrder = 0;

        foreach ($statuses as $s) {

            if (strtolower($s['Title']) == strtolower($title)) {
                return '';
            }

            if (preg_match('/^c(\d+)$/', $s['Code'], $m)) {
                $maxNum = max($maxNum, intval($m[1]));
            }

            $maxOrder = max($maxOrder, intval($s['Order']));
        }

        $newCode = 'c' . ($maxNum + 1);

        if (strlen($newCode) > 5) {
            return '';
        }

        $lookRs = new LookupsRS();
        $lookRs->Category->setNewVal($category);
        $lookRs->Code->setNewVal($newCode);
        $lookRs->Title->setNewVal($title);
        $lookRs->Use->setNewVal('y');
        $lookRs->Show->setNewVal('y');
        $lookRs->Type->setNewVal(ReservationStatusType::Cancelled);
        $lookRs->Other->setNewVal('ui-icon-cancel');
        $lookRs->Order->setNewVal($order ?? $maxOrder + 1);

        EditRS::insert($dbh, $lookRs);

        $uS = Session::getInstance();
        HouseLog::logGenLookups($dbh, $category, $newCode, HouseLog::getInsertText($lookRs), 'insert', $uS->username);

        return $newCode;
    }

    /**
     * Save the reservation cancel code list: titles, Use, drag/drop order and deletes.
     * A deleted code that reservations still have is replaced on them by the chosen Replace With cancel code;
     * with no valid choice the code is kept and a message says why.  Built-in codes can't be deleted.
     *
     * @param \PDO $dbh
     * @param string $category lookups Category, must be 'ReservStatus'
     * @param array $title code => title
     * @param array $use code => checked
     * @param array $order code => list position
     * @param array $del code => checked
     * @param array $replaceWith code => replacement code
     * @return string[] messages for the user
     */
    public static function replaceLookups(\PDO $dbh, $category, array $title, array $use, array $order = [], array $del = [], array $replaceWith = []): array
    {
        $uS = Session::getInstance();
        $messages = [];

        if ($category != 'ReservStatus') {
            return $messages;
        }

        $reserveStatuses = Common::readLookups($dbh, $category, "Code", true);

        // codes really being deleted - a replacement can't be one of these
        $deleting = [];
        foreach (array_keys($del) as $c) {
            if (Reservation_1::isRemovedStatus($c, $reserveStatuses) && !in_array($c, self::BUILTIN_CANCEL_CODES)) {
                $deleting[$c] = TRUE;
            }
        }

        foreach ($title as $k => $r) {

            $code = trim(filter_var($k, FILTER_SANITIZE_FULL_SPECIAL_CHARS));

            // only cancel codes are edited here
            if ($code == '' || Reservation_1::isRemovedStatus($code, $reserveStatuses) === FALSE) {
                continue;
            }

            $lookRs = new LookupsRS();
            $lookRs->Category->setStoredVal($category);
            $lookRs->Code->setStoredVal($code);

            $rows = EditRS::select($dbh, $lookRs, array(
                $lookRs->Category,
                $lookRs->Code
            ));

            if (count($rows) != 1) {
                continue;
            }

            EditRS::loadRow($rows[0], $lookRs);

            if (isset($deleting[$code])) {

                $stmt = $dbh->prepare("SELECT COUNT(*) FROM `reservation` WHERE `Status` = :code;");
                $stmt->execute([':code' => $code]);
                $inUse = intval($stmt->fetchColumn());

                if ($inUse > 0) {

                    $newCode = trim((string) ($replaceWith[$code] ?? ''));

                    if ($newCode == '' || $newCode == $code || isset($deleting[$newCode]) || Reservation_1::isRemovedStatus($newCode, $reserveStatuses) === FALSE) {
                        $messages[] = '"' . $lookRs->Title->getStoredVal() . '" is on ' . $inUse . ' reservation' . ($inUse == 1 ? '' : 's') . '. Choose another cancel code to Replace With before deleting it.';
                        continue;
                    }

                    EditRS::replaceValue($dbh, new ReservationRS(), 'Status', $code, $newCode);
                }

                EditRS::delete($dbh, $lookRs, array(
                    $lookRs->Category,
                    $lookRs->Code
                ));

                HouseLog::logGenLookups($dbh, $category, $code, HouseLog::getDeleteText($lookRs, $category . $code), 'delete', $uS->username);
                continue;
            }

            if (isset($use[$code])) {
                // activate
                $lookRs->Use->setNewVal("y");
                $lookRs->Show->setNewVal("y");
            } else if ($code != ReservationStatus::Canceled) {  // Make sure at least one code is available
                $lookRs->Use->setNewVal("n");
                $lookRs->Show->setNewVal("n");
            }

            if ($r != '') {
                $lookRs->Title->setNewVal(filter_var($r, FILTER_SANITIZE_FULL_SPECIAL_CHARS));
            }

            if (isset($order[$code]) && $order[$code] !== '') {
                $lookRs->Order->setNewVal(intval(filter_var($order[$code], FILTER_SANITIZE_NUMBER_INT), 10));
            }

            $ctr = EditRS::update($dbh, $lookRs, array(
                $lookRs->Category,
                $lookRs->Code
            ));

            if ($ctr > 0) {
                HouseLog::logGenLookups($dbh, $category, $code, HouseLog::getUpdateText($lookRs), 'update', $uS->username);
            }
        }

        return $messages;
    }

}