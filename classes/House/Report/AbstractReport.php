<?php

namespace HHK\House\Report;

use HHK\HTMLControls\HTMLContainer;
use HHK\HTMLControls\HTMLInput;
use HHK\Notification\Mail\HHKMailer;
use PHPMailer\PHPMailer\PHPMailer;
use HHK\sec\Session;
use HHK\HTMLControls\HTMLTable;
use HHK\Excel\ExcelHelper;
use HHK\sec\Labels;
use HHK\TableLog\HouseLog;

/**
 * AbtractReport.php
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2023 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Description of AbtractReport
 *
 * @author Will
 */
abstract class AbstractReport {

    protected \PDO $dbh;
    public ReportFilter $filter;
    public array $filteredFields;
    public array $filteredTitles;
    public ColumnSelectors $colSelector;
    protected $defaultFields;
    protected array $fields;
    public array $fieldSets;
    public array $resultSet = [];
    protected string $query = "";
    protected array $queryParams = [];
    public string $filterMkup = "";
    public string $filterOptsMkup = "";
    public array $filterOpts = [];
    protected array $request;
    protected string $reportTitle = "";
    protected string $description = "";
    protected string $inputSetReportName = "";
    protected bool $rendered = false;
    protected string $statsMkup = "";
    protected int $defaultSortCol = 0;
    protected bool $printKeepHtml = false;  // cells with a data-print attribute applies markup (e.g. colored text)
    protected bool $pdfButton = false;      // add a PDF button next to Print, with the #repSummary section above the table; the page can define pdfCustomize(doc, dt) to adjust the document

    /**
     * @param \PDO $dbh
     * @param string $report - used to build fieldset list (ReportFieldSet::listFieldSets())
     * @param array $request
     */
    public function __construct(\PDO $dbh, string $report = "", array $request = []){

        // A scheduled job (EmailReportJob) can't know $report before the report is built, so it sends its field set's columns as 'selFld'
        if (isset($request['selFld']) && !isset($request[$report . '-selFld'])) {
            $request[$report . '-selFld'] = $request['selFld'];
        }

        $this->dbh = $dbh;
        $this->request = $request;
        // subclasses may build their filter before calling parent::__construct()
        $this->filter ??= new ReportFilter();
        $this->makeTimePeriod();
        $this->filter->createHospitals();

        $this->fields = $this->makeFields();

        $this->fieldSets = ReportFieldSet::listFieldSets($this->dbh, $report, true);
        $fieldSetSelection = (isset($request['fieldset']) ? $request['fieldset']: '');
        $this->colSelector = new ColumnSelectors($this->fields, $report . '-selFld', true, $this->fieldSets, $fieldSetSelection);

        // set the selected filters
        $this->colSelector->setColumnSelectors($request);
        $this->filter->loadSelectedTimePeriod();
        $this->filter->loadSelectedHospitals();
        $this->filteredTitles = $this->colSelector->getFilteredTitles();
        $this->filteredFields = $this->colSelector->getFilteredFields();

        //default fields
        foreach($this->fields as $field){
            if($field[2] == 'checked'){
                $this->defaultFields[] = $field[1];
            }
        }

        //register actions
        $this->actions($dbh, $request);
    }

    /**
     * Set up the filter's time period choices. Subclasses can override this to change the default interval or the options.
     */
    protected function makeTimePeriod(): void {
        $uS = Session::getInstance();
        $this->filter->createTimePeriod(date('Y'), ReportFilter::MONTHS, $uS->fy_diff_Months);
    }

    /**
     * Builds entire filters markup + submit buttons + wrapper div
     *
     * @return string
     */
    public function generateFilterMarkup(bool $excelDownload = true){
        $this->makeFilterMkup();
        $this->makeFilterOptsMkup();
        $filterOptsMkup = "";
        $descriptionMkup = "";

        if($this->filterOptsMkup != ""){
            $filterOptsMkup = HTMLContainer::generateMarkup("div","<strong>Filter Options:</strong>". $this->filterOptsMkup, array("class"=>"ui-widget-content ui-corner-all d-flex mr-5", "id"=>"filterOpts"));
        }

        if($this->description != ""){
            $descriptionMkup = HTMLContainer::generateMarkup("p", $this->description, array("class"=>"ui-widget ui-widget-content ui-corner-all mb-3 p-2", "style"=>"font-weight:500"));
        }

        $this->filterMkup = $descriptionMkup . HTMLContainer::generateMarkup("div", $this->filterMkup, array("id"=>"filterSelectors", "class"=>"hhk-flex hhk-flex-wrap"));
        $btnMkup = HTMLContainer::generateMarkup("div",
            $filterOptsMkup .
            HTMLContainer::generateMarkup("div",
            $this->makeExtraButtonsMkup() .
            HTMLInput::generateMarkup("Run Here", array("type"=>"submit", "name"=>"btnHere-" . $this->getInputSetReportName(), "class"=>"ui-button ui-corner-all ui-widget")) .
            ($excelDownload ? HTMLInput::generateMarkup("Download to Excel", array("type"=>"submit", "name"=>"btnExcel-" . $this->getInputSetReportName(), "class"=>"ui-button ui-corner-all ui-widget")) : '')
            , [])
        , array("id"=>"filterBtns", "class"=>"mt-3 hhk-flex-wrap"));

        $emDialog = $this->generateEmailDialog();

        //wrap in ui-widget + form
        return HTMLContainer::generateMarkup("div",
                HTMLContainer::generateMarkup("form",
                    $this->filterMkup . $btnMkup . $emDialog
                , array("method"=>"POST", "action"=>htmlspecialchars($_SERVER["PHP_SELF"]), "id"=>$this->inputSetReportName . "RptFilterForm"))
            , array("class"=>"ui-widget ui-widget-content ui-corner-all hhk-tdbox hhk-visitdialog filterWrapper"));
    }

    /**
     * Run the report query and return result set based on selected fields
     *
     * @return array $resultSet
     */
    public function getResultSet():array {
        $this->makeQuery();
        if($this->query != ''){
            $stmt = $this->dbh->prepare($this->query);
            $stmt->execute($this->queryParams);

            $this->resultSet = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        }else{
            $this->resultSet = [];
        }
        return $this->resultSet;
    }

    /**
     * Generate HTML markup
     *
     * @param string $outputType if sending email, set to "email" to format fields for email
     * @return string
     */
    public function generateMarkup(string $outputType = "") {

        if(count($this->resultSet) == 0){
            $this->getResultSet();
        }

        $tbl = new HTMLTable();
        $th = '';

        foreach ($this->filteredTitles as $t) {
            $th .= HTMLTable::makeTh($t);
        }
        $tbl->addHeaderTr($th);

        foreach($this->resultSet as $r){
            $tr = '';
            foreach ($this->filteredFields as $f) {
                $tr .= HTMLTable::makeTd($this->getCellValue($f, $r, $outputType), $this->getCellAttrs($f, $r, $outputType));
            }

            $tbl->addBodyTr($tr);
        }

        $this->makeFooterMkup($tbl);

        $this->rendered = true;

        // Summary-only reports (no columns, eg. DailyOccupancyReport) get no empty table
        $tblMkup = (count($this->filteredFields) > 0 ? $tbl->generateMarkup(array('id'=>'tbl' . $this->inputSetReportName . 'rpt', 'class'=>'display', 'style'=>'width:100%;')) : '');

        return HTMLContainer::generateMarkup('form', HTMLContainer::generateMarkup("div", $this->generateSummaryMkup() . $tblMkup, array('class'=>"ui-widget ui-widget-content ui-corner-all hhk-tdbox", 'id'=>'hhk-reportWrapper')), array('autocomplete'=>'off'));
    }

    /**
     * Optional hook for subclasses to add a footer row (eg. totals) to the report table.
     * No-op by default.
     */
    protected function makeFooterMkup(HTMLTable $tbl): void {
    }

    /**
     * The value written to a field's cell. Dates are formatted for email, since the email
     * has no client-side date renderer; otherwise the row value is used as is.
     * Subclasses can override to change a cell's value per output.
     *
     * @param array $field the field definition
     * @param array $row the result row the cell belongs to
     * @param string $outputType "" (page), "email", or "excel"
     * @return mixed
     */
    protected function getCellValue(array $field, array $row, string $outputType = "") {

        $value = $row[$field[1]];

        if ($outputType == "email" && isset($field[7]) && $field[7] == "date" && $value != '') {
            $value = (new \DateTime($value))->format("M j, Y");
        }

        return $value;
    }

    /**
     * Optional hook for subclasses to set attributes (eg. alignment) on a field's body cells.
     * None by default.
     *
     * @param array $field the field definition
     * @param array $row the result row the cell belongs to
     * @param string $outputType "" (page) or "email"
     */
    protected function getCellAttrs(array $field, array $row = [], string $outputType = ""): array {
        return [];
    }

    /**
     * Optional hook for subclasses to add submit buttons before "Run Here".
     * None by default.
     */
    protected function makeExtraButtonsMkup(): string {
        return '';
    }

    /**
     * Optional hook for subclasses to write rows (eg. totals) or sheets after the data rows of the Excel download.
     * No-op by default.
     *
     * @param ExcelHelper $writer
     */
    protected function writeExcelFooter(ExcelHelper $writer): void {
    }

    public function generateSummaryMkup():string {

        $uS = Session::getInstance();
        $summaryMkup = $this->makeSummaryMkup();
        $statsMkup = $this->statsMkup;

        $titleMkup = HTMLContainer::generateMarkup('h3', $this->reportTitle, array('class'=>'mt-2'));
        $bodyMkup = HTMLContainer::generateMarkup("div", HTMLContainer::generateMarkup("div", $summaryMkup, array('class'=>'ml-2')) . HTMLContainer::generateMarkup("img", "", array('src'=> $uS->resourceURL . "conf/" . $uS->statementLogoFile, "width"=>$uS->statementLogoWidth)), array('id'=>'repSummary', 'class'=>'hhk-flex mb-3', 'style'=>'justify-content: space-between'));
        return $titleMkup . $bodyMkup . $statsMkup;

    }

    public function generateReportScript(){
        $jsonColumnDefs = json_encode($this->colSelector->getColumnDefs());
        $dateTimeColumnDefs = json_encode($this->colSelector->getDateTimeColumnDefs());
        $dayColumnDefs = json_encode($this->colSelector->getDayColumnDefs());

        // Report title as quoted, escaped JS strings. pdfmake and the jQuery UI dialog title write plain text, so they
        // get the decoded title; the print view writes the title as HTML, so it keeps the entities.
        $jsonFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
        $textTitle = json_encode(html_entity_decode($this->reportTitle, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $jsonFlags);

        $uS = Session::getInstance();

        return '
        $("#' . $this->inputSetReportName . '-includeFields").fieldSets({"reportName": "' . $this->inputSetReportName .  '", "defaultFields": ' . json_encode($this->getDefaultFields()) . '});' .

        ($this->rendered ? '
        var dtOptions = {
            "columnDefs": [
            {"targets": ' . $jsonColumnDefs . ',
            "type": "date",
            "render": function ( data, type, row ) {return dateRender(data, type, dateFormat);}
            },
            {"targets": ' . $dateTimeColumnDefs . ',
            "type": "date",
            "render": function ( data, type, row ) {return dateRender(data, type, dateFormat + " h:mm a");}
            },
            {"targets": ' . $dayColumnDefs . ',
            "type": "date",
            "render": function ( data, type, row ) {return dayRender(data, type, "MMM Do");}
            }
            ],
            "pageLength": 50,
            "lengthMenu": [[25, 50, 100, -1], [25, 50, 100, "All"]],
            "order": [[' . $this->defaultSortCol . ', "asc"]],
            "layout": {"top2Start": ["buttons"]},
            "buttons": [
            {
                extend: "print",
                className: "ui-corner-all",
                autoPrint: true,' . ($this->printKeepHtml ? '
                exportOptions: {
                    stripHtml: false,
                    format: {
                        body: function (data) {
                            var cell = $("<div>").html(data);
                            var alt = cell.children("[data-print]");
                            return alt.length ? alt.attr("data-print") : $("<div>").text(cell.text()).html();
                        }
                    }
                },' : '') . '
                paperSize: "letter",
                title: function(){
                    return ' . $textTitle . ';
                },
                messageTop: function(){
                    return document.getElementById("repSummary").outerHTML;
                },
                messageBottom: function(){
                    var now = moment().format("' . Labels::getString("momentFormats", 'dateTime', 'MMM D, YYYY h:mm a') . '");

                    return "<div style=\"padding-top: 10px; position: fixed; bottom: 0; right: 0\">Generated by <strong>' . $uS->username . '</strong> on " + now + "</div>";
                },
                customize: function (win) {
                    $(win.document.body)
                        .css("font-size", "0.9em");

                    $(win.document.body).find("table")
                        //.addClass("compact")
                        .css("font-size", "inherit");
                }
            },' . ($this->pdfButton ? '
            {
                extend: "pdf",
                className: "ui-corner-all",
                orientation: "landscape",
                pageSize: "LETTER",
                text: "Download to PDF",
                title: ' . $textTitle . ',
                filename: ' . $textTitle . ',
                footer: true,
                customize: function (doc, config, dt) {

                    // Summary section above the report table: #repSummary paragraphs as text lines, its tables as
                    // borderless tables with bold right-aligned labels. The logo is left out.
                    var summary = $("#repSummary");
                    var stack = [];

                    summary.find("p, table").filter(function () { return $(this).parents("table").length === 0; }).each(function () {

                        if (this.nodeName === "P") {
                            stack.push({text: $(this).text(), margin: [0, 0, 0, 2]});
                            return;
                        }

                        var body = [];
                        $(this).children("thead, tbody, tfoot").children("tr").each(function () {
                            var row = $(this).children("th, td").map(function (i) {
                                return {text: $(this).text().trim(), bold: (i === 0 || this.nodeName === "TH"), alignment: (i === 0 ? "right" : "left")};
                            }).get();
                            if (row.length > 0) {
                                body.push(row);
                            }
                        });

                        if (body.length === 0) {
                            return;
                        }

                        // pdfmake needs every row to have the same number of cells.
                        var cols = Math.max.apply(null, body.map(function (r) { return r.length; }));
                        body.forEach(function (r) { while (r.length < cols) { r.push({text: ""}); } });

                        stack.push({
                            table: {widths: body[0].map(function (c, i) { return (i === cols - 1 ? "*" : "auto"); }), body: body},
                            layout: "noBorders",
                            margin: [0, 4, 0, 4]
                        });
                    });

                    if (stack.length > 0) {
                        var tableIdx = doc.content.findIndex(function (c) { return c.table; });
                        doc.content.splice(tableIdx, 0, {stack: stack, margin: [0, 0, 0, 8]});
                    }

                    if(typeof pdfCustomize === "function"){
                        pdfCustomize(doc, dt);
                    }
                }
            },' : '') . '
            {
                text: "Email",
                className: "ui-corner-all",
                action: function (e) {
                    $("#em' . $this->inputSetReportName . 'RptDialog").dialog("open");
                }
            },
            ],
        }

        if(typeof drawCallback === "function"){
            dtOptions["drawCallback"] = drawCallback;
        }

        $("#tbl' . $this->inputSetReportName . 'rpt").dataTable(dtOptions);

        $("#em' . $this->inputSetReportName . 'RptDialog").dialog({
            autoOpen:false,
            modal:true,
            title: "Email " + ' . $textTitle . ',
            width: "auto",
            buttons: {
                "Send":function(){
                    var data = $("#' . $this->inputSetReportName . 'RptFilterForm").serializeArray();
                        data.push({"name":"btn' . $this->inputSetReportName . 'Email", "value":"true"});
                        data.push({"name":"txtSubject", "value":$(this).find("#txtSubject").val()});
                        data.push({"name":"txtEmail", "value":$(this).find("#txtEmail").val()});
                    $.ajax({
                        type:"post",
                        data:data,
                        dataType: "json",
                        success: function(data){
                            if(data.success){
                                flagAlertMessage(data.success,false);
                                $("#em' . $this->inputSetReportName . 'RptDialog").dialog("close");
                            }else if(data.error){
                                flagAlertMessage(data.error, true);
                            }else{
                                flagAlertMessage("An unknown error occurred", true);
                            }
                        }
                    });
                }
            }
        });
': '')  . $this->filter->getTimePeriodScript();

    }

    /**
     * House stylesheets the report markup's classes come from (ui-widget, hhk-flex, hhk-tdbox, mb-3, ...),
     * relative to the HHK root directory.
     */
    const EMAIL_STYLESHEETS = [
        'house/css/jqui/jquery-ui.min.css',
        'house/css/house.css',
        'css/bootstrap-grid.min.css',
    ];

    public function generateEmailStyles():string {

        // Absolute paths: a cron job's working directory isn't the house directory
        $rootDir = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR;
        $siteCss = '';

        foreach (self::EMAIL_STYLESHEETS as $sheet) {
            $css = @file_get_contents($rootDir . $sheet);
            if ($css !== false) {
                $siteCss .= $css . "\n";
            }
        }

        return '<style type="text/css">' . $siteCss . '</style>
<style>
    p{
        margin:0;
        padding:0;
    }

    #hhk-reportWrapper {
        width: max-content;
    }

    #repSummary{
        margin-bottom: 1rem;
    }

    #repSummary>div {
        display:inline-block;
    }

    #repSummary>img {
        float:right;
    }

    div#summaryAccordion table, table#tbl' . $this->inputSetReportName . 'rpt {
        border-collapse: collapse;
    }

    div#summaryAccordion table td, table#tbl' . $this->inputSetReportName . 'rpt td {
        border:1px solid #c1c1c1;
        padding: 10px;
    }

    div#summaryAccordion table thead th, table#tbl' . $this->inputSetReportName . 'rpt thead th {
        padding:10px;
        border-bottom: 2px solid #111;
    }

    div#summaryAccordion .hhk-flex>table {
        margin: 0 0.5rem 0.5rem 0.5rem;
    }

</style>

';
    }

    /**
     * Whether the report has an Excel export, so a scheduled email can attach it
     */
    public function supportsExcel(): bool {
        return true;
    }

    /**
     * Build the report's Excel workbook, for download or as an email attachment
     *
     * @param string $fileName
     * @return ExcelHelper
     */
    protected function buildExcel(string $fileName = "HHKReport"): ExcelHelper {

        $uS = Session::getInstance();
        $writer = new ExcelHelper($fileName);
        $writer->setAuthor($uS->username);
        $writer->setTitle($this->reportTitle);

        // build header
        $hdr = array();
        $flds = array();
        $colWidths = array();


        foreach($this->filteredFields as $field){
            $hdr[$field[0]] = $field[4]; //set column header name and type;
            $colWidths[] = $field[5]; //set column width
        }

        $hdrStyle = $writer->getHdrStyle($colWidths);
        $writer->writeSheetHeader("Sheet1", $hdr, $hdrStyle);

        $this->getResultSet();

        foreach($this->resultSet as $r){

            $flds = array();

            foreach ($this->filteredFields as $f) {
                $flds[] = $this->getCellValue($f, $r, 'excel');
            }

            $row = $writer->convertStrings($hdr, $flds);
            $writer->writeSheetRow("Sheet1", $row);
        }
        
        $this->writeExcelFooter($writer);

        return $writer;
    }

    public function downloadExcel(string $fileName = "HHKReport"):void {

        $uS = Session::getInstance();
        $writer = $this->buildExcel($fileName);

        HouseLog::logDownload($this->dbh, $this->reportTitle, "Excel", $this->reportTitle . " for " . $this->filter->getReportStart() . " - " . $this->filter->getReportEnd() . " downloaded", $uS->username);

        $writer->download();
    }

    public function generateEmailDialog(){
        $emTbl = new HTMLTable();
        $emTbl->addBodyTr(HTMLTable::makeTd('Subject: ') . HTMLTable::makeTd(HTMLInput::generateMarkup($this->reportTitle, array('name' => 'txtSubject', "style"=>"width: 100%"))));
        $emTbl->addBodyTr(HTMLTable::makeTd('Email: ') . HTMLTable::makeTd(HTMLInput::generateMarkup('', array('name' => 'txtEmail', 'style'=>'width: 100%')) . HTMLInput::generateMarkup('', array('type'=>"hidden", "name"=>"btnEmail"))));

        return HTMLContainer::generateMarkup("div", $emTbl->generateMarkup(), array("id"=>"em" . $this->inputSetReportName . "RptDialog", "class"=>"emRptDialog", "style"=>"display:none;"));
    }

    /**
     * Email the report to one or more comma separated addresses
     *
     * @param \PDO $dbh
     * @param string $emailAddress
     * @param string $subject
     * @param bool $cronDryRun build everything, but don't send
     * @param bool $attachExcel attach the report's Excel file (see supportsExcel())
     * @return array ["success"=>msg] or ["error"=>msg]
     */
    public function sendEmail(\PDO $dbh, string $emailAddress = "", string $subject = "", bool $cronDryRun = false, bool $attachExcel = false): array{
        $uS = Session::getInstance();

        $errors = array();

        $subject = html_entity_decode($subject, ENT_QUOTES);

        $body = "<html><head>" . $this->generateEmailStyles() . "</head><body>" . $this->generateMarkup("email") . "</body></html>";

        if ($emailAddress == ''){
            $errors[] = "Email Address is required";
        }else{
            $addresses = explode(",", $emailAddress);

            foreach($addresses as $k=>$address){
                $addresses[$k] = trim($address);
                if(!filter_var($addresses[$k], FILTER_VALIDATE_EMAIL)){
                    $errors[] = "Email Address " . $addresses[$k] . " is not a valid Email Address";
                }
            }
            $emailAddress = implode(", ", $addresses);
        }

        if($subject == ''){
            $errors[] = "Subject is required";
        }

        if(count($errors) > 0){
            return array("error"=>implode("<br>", $errors));
        }

        if(count($errors) == 0 && $body !='' && isset($addresses) &&is_array($addresses)){

            try{
                $mail = new HHKMailer($dbh);

                $mail->From = $uS->NoReplyAddr;
                $mail->FromName = htmlspecialchars_decode($uS->siteName, ENT_QUOTES);

                foreach ($addresses as $t) {
                    $mail->addAddress($t);
                }

                $mail->isHTML(true);

                $mail->Subject = $subject;

                $mail->msgHTML($body);

                // Built after the body, so a report's Excel formatting (eg. InvoiceReport::$forExcel) can't change the email
                if ($attachExcel) {
                    $fileName = $this->excelAttachmentName();
                    $mail->addStringAttachment($this->buildExcel($fileName)->writeToString(), $fileName . '.xlsx', PHPMailer::ENCODING_BASE64, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                }

                if($cronDryRun == false){
                    $mail->send();
                    return array("success"=>"Email sent to " . $emailAddress . " successfully" . ($attachExcel ? " with Excel attachment" : ""));
                }else{
                    return array("success"=>"Email would be sent to " . $emailAddress . ($attachExcel ? " with Excel attachment" : ""));
                }

            }catch(\Exception $e){
                return array("error"=>"Email failed!  " . $e->getMessage());
            }

        }
        return [];
    }

    /**
     * File name (without extension) for an emailed Excel attachment: the report's email title, then its period
     * if it has one (eg. GuestCensus_2026-11-01_to_2026-11-30)
     */
    protected function excelAttachmentName(): string {
        $name = preg_replace('/[^A-Za-z0-9]+/', '', ucwords(ExcelHelper::convertString(static::getEmailReportTitle() ?? $this->reportTitle)));

        if ($this->usesTimePeriod() && isset($this->filter) && $this->filter->getReportStart() != '') {
            $name .= '_' . date('Y-m-d', strtotime($this->filter->getReportStart()));
            if ($this->filter->getReportEnd() != '' && $this->filter->getReportEnd() != $this->filter->getReportStart()) {
                $name .= '_to_' . date('Y-m-d', strtotime($this->filter->getReportEnd()));
            }
        }

        return ($name == '' ? 'HHKReport' : $name);
    }

    protected function actions(\PDO $dbh, array $request):void{
        $result = array();

        if (isset($this->request['btn' . $this->inputSetReportName . 'Email']) && $this->request['btn' . $this->inputSetReportName . 'Email'] == 'true') {

            $emailAddress = '';
            $subject = '';

            if (isset($this->request['txtEmail'])) {
                $emailAddress = filter_input(INPUT_POST, 'txtEmail', FILTER_SANITIZE_EMAIL);
            }

            if (isset($this->request['txtSubject'])) {
                $subject = filter_input(INPUT_POST, 'txtSubject', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $result = $this->sendEmail($dbh, $emailAddress, $subject);
        }

        if(count($result) > 0){
            echo json_encode($result);
            exit();
        }

    }

    public abstract function makeFilterMkup();

    public abstract function makeSummaryMkup();

    public abstract function makeFields();

    public abstract function makeQuery();

    public function getDefaultFields(){
        return $this->defaultFields;
    }

    /**
     * Reports are left out of the Email Report cron job unless they override this with a title
     * (see ReportInterface::getEmailReportTitle())
     *
     * @return string|null
     */
    public static function getEmailReportTitle(): ?string {
        return null;
    }

    /**
     * Filter option definitions, keyed by option name (see makeFilterOptsMkup() for the formats)
     *
     * @return array
     */
    public function getFilterOpts(): array {
        return $this->filterOpts;
    }

    /**
     * The report's filter selectors (hospitals, diagnoses, statuses...), without the time period
     * or column chooser.  makeFilterMkup() places them on the report page; the Email Report job
     * shows them so a scheduled report can be filtered the same way.  None by default.
     */
    public function makeSelectorsMkup(): string {
        return '';
    }

    /**
     * Whether the report uses its time period filter.  Reports showing only current data return false.
     */
    public function usesTimePeriod(): bool {
        return true;
    }

    /**
     * Whether a scheduled job can set this report's time period to a date range, which needs
     * the filter's "Dates" calendar option.
     */
    public function supportsDateRange(): bool {
        return $this->usesTimePeriod() && isset($this->filter->getCalendarOptions()[ReportFilter::DATES]);
    }

    /**
     * Filter option inputs. A checkbox is ["title"=>..., "type"=>"checkbox"]; a radio group is
     * ["type"=>"radio", "options"=>[value=>label, ...], "default"=>value] and posts the chosen value under its key.
     * A radio option can be ["label"=>..., "title"=>...] to give it a hover tip.
     */
    public function makeFilterOptsMkup(): string{
        $this->filterOptsMkup = '';  // rebuild rather than append if called twice

        foreach($this->filterOpts as $key=>$opt) {

            switch ($opt["type"]) {
                case "radio":
                    $selected = $this->request[$key] ?? ($opt["default"] ?? '');
                    $radios = '';

                    foreach ($opt["options"] as $value => $option) {
                        $label = (is_array($option) ? $option["label"] : $option);
                        $attrs = array("type"=>"radio", "id"=>$key . '-' . $value, "name"=>$key, "class"=>"ml-2");
                        $labelAttrs = array("for"=>$key . '-' . $value);

                        if (is_array($option) && isset($option["title"])) {
                            $attrs['title'] = $option["title"];
                            $labelAttrs['title'] = $option["title"];
                        }

                        if ($selected == $value) {
                            $attrs['checked'] = 'checked';
                        }

                        $radios .= HTMLInput::generateMarkup($value, $attrs)
                            . HTMLContainer::generateMarkup("label", $label, $labelAttrs);
                    }

                    $this->filterOptsMkup .= HTMLContainer::generateMarkup("div", $radios);
                    break;
            
                case "divider":
                    $this->filterOptsMkup .= HTMLContainer::generateMarkup("div", "", array("class"=>"divider"));
                    break;

                default:

                    $attrs = array("type"=>$opt["type"], "id"=>$key, "name"=>$key);
                    if(isset($this->request[$key])){
                        $attrs['checked'] = 'checked';
                    }

                    $this->filterOptsMkup .= HTMLContainer::generateMarkup("div",
                        HTMLInput::generateMarkup("", $attrs) .
                        HTMLContainer::generateMarkup("label", $opt['title'], array("for"=>$key))
                    );
            }
        }
        return $this->filterOptsMkup;
    }

    public function getInputSetReportName(): string{
        return $this->inputSetReportName;
    }

    public function getColSelectorMkup(){
        return $this->colSelector->makeSelectorTable(TRUE)->generateMarkup(array('id'=>$this->inputSetReportName . '-includeFields'));
    }

}