<?php

use HHK\API\OAuth\CRUD\Client;
use HHK\Cron\SendConfirmationEmailJob;
use HHK\Payment\PaymentGateway\AbstractPaymentGateway;
use HHK\sec\Pages;
use HHK\sec\{Session, SecurityComponent, UserClass, WebInit};
use HHK\SysConst\WebPageCode;
use HHK\Tables\EditRS;
use HHK\DataTableServer\SSP;
use HHK\AuditLog\AuditLogViewer;
use HHK\Exception\RuntimeException;
use HHK\Member\WebUser;
use HHK\Member\Relation\AbstractRelation;
use HHK\Cron\JobFactory;
use HHK\Tables\CronRS;
use HHK\Cron\AbstractJob;
use HHK\Cron\EmailReportJob;
use HHK\CrmExport\AbstractExportManager;
use HHK\House\GLCodes\GLParameters;
use HHK\CrmExport\Salesforce\SalesforceManager;
use HHK\House\Distance\ZipDistance;
use HHK\TableLog\ExternalAPILog;
use HHK\Payment\PaymentGateway\Deluxe\DeluxeGateway;
use HHK\Payment\PaymentGateway\Deluxe\Request\SearchPaymentRequest;
use HHK\Payment\PaymentGateway\Deluxe\Request\VoidRequest;

/**
 * ws_gen.php
 *
 * @author    Eric K. Crane <ecrane@nonprofitsoftwarecorp.org>
 * @copyright 2010-2018 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */
require ("AdminIncludes.php");

$wInit = new WebInit(WebPageCode::Service);

$dbh = $wInit->dbh;

$uS = Session::getInstance();

$maintFlag = SecurityComponent::is_Authorized("ws_gen_Maint");
$donationsFlag = SecurityComponent::is_Authorized("NameEdit_Donations");


if (isset($_REQUEST["cmd"])) {
    $c = filter_var($_REQUEST["cmd"], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
} else {
    $c = 'bad command';
}

$events = array();
try {


    switch ($c) {

        case "zipd":

            $post = filter_input_array(INPUT_POST, [
                'zipf' => FILTER_SANITIZE_NUMBER_INT,
                'zipt' => FILTER_SANITIZE_NUMBER_INT
            ]);

            try{
                $distanceCalculator = new ZipDistance();
                $events['success'] = number_format($distanceCalculator->getDistance($dbh, ['zip'=>$post['zipf']], ['zip'=>$post['zipt']], 'miles'), 0);
            } catch (RuntimeException $hex) {
                $events['error'] = "Zip code not found. " . $hex->getMessage();
            }

            break;

        case 'schzip':

            if (isset($_GET['zip'])) {
                $zip = filter_input(INPUT_GET, 'zip', FILTER_SANITIZE_NUMBER_INT);
                $events = searchZip($dbh, $zip);
            }
            break;

        case "save":

            $parms = array();
            $post = filter_input_array(INPUT_POST, [
                "parms" => [
                    'filter' => FILTER_SANITIZE_FULL_SPECIAL_CHARS,
                    'flags'=>FILTER_FORCE_ARRAY
                ]
            ]);
            $parms = $post['parms'] ?? [];

            if (!\HHK\sec\ReauthGuard::check(\HHK\sec\ReauthGuard::PURPOSE_WEB_USER)) {
                $events = \HHK\sec\ReauthGuard::requiredResponse(\HHK\sec\ReauthGuard::PURPOSE_WEB_USER);
                break;
            }

            $events = WebUser::saveUname($dbh, $uS->username, $parms, $maintFlag);

            break;

        case "gpage":

            $site = filter_var($_REQUEST["page"], FILTER_SANITIZE_FULL_SPECIAL_CHARS);

            if ($maintFlag) {
                $pages = new Pages();
                $events = $pages->getPages($dbh, $site);
            } else {
                $events = array("error" => "Unauthorized");
            }

            break;

        case "edsite":

            $parms = $_REQUEST["parms"];

            if (($parms = filter_var_array($parms)) === false) {
                $events = array("error" => "Bad input");
            } else if (SecurityComponent::is_TheAdmin()) {
                $pages = new Pages();
                $events = $pages->editSite($dbh, $parms);
            } else {
                $events = array("error" => "Sites Access denied");
            }

            break;


        case "recent":

            $events = recentReport($dbh, $_POST, $donationsFlag);
            break;

        case "chglog" :

            $id = filter_var(urldecode($_REQUEST["uid"]), FILTER_VALIDATE_INT);

            $events = changeLog($dbh, $id, $_GET);
            break;

        case 'showLog':

            $logSel = '';
            $where = '';
            $edRows = array();

            $dbView = 'vsyslog';
            $whereField = '';
            $priKey = 'Log_Type';

            $columns = array(
                array( 'db' => 'Log_Type',  'dt' => 'Log_Type' ),
                array( 'db' => 'Sub_Type',   'dt' => 'Sub_Type' ),
                array( 'db' => 'User_Name', 'dt' => 'User_Name'),
                array( 'db' => 'Id1', 'dt' => 'Id1'),
                array( 'db' => 'Str1', 'dt' => 'Str1'),
                array( 'db' => 'Str2', 'dt' => 'Str2'),
                array( 'db' => 'Log_Text', 'dt' => 'Log_Text'),
                array( 'db' => 'Timestamp', 'dt' => 'Timestamp'),

            );

            if (isset($_REQUEST['logId'])) {
                $logSel = filter_var($_REQUEST['logId'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            if ($logSel == 'liss') {
                $where = " `Log_Type` in ('sys_config', 'Site_Config_File') ";
            } else if ($logSel == 'lirr') {
                $where = " `Log_Type` in ('resource', 'room_rate', 'room') ";
            } else if ($logSel == 'lill') {
                $where = " `Log_Type` = 'gen_lookups' ";
            }

            $events = SSP::complex ( $_GET, $dbh, $dbView, $priKey, $columns, null, $where );

            break;

        case "showNotificationLog":

            $columns = array(
                array( 'db' => 'Log_Type',  'dt' => 'Log_Type' ),
                array( 'db' => 'Sub_Type',   'dt' => 'Sub_Type' ),
                array( 'db' => 'username', 'dt' => 'username'),
                array( 'db' => 'To', 'dt' => 'To'),
                array( 'db' => 'From', 'dt' => 'From'),
                array( 'db' => 'Log_Text', 'dt' => 'Log_Text'),
                array( 'db' => 'Log_Details', 'dt' => 'Log_Details'),
                array( 'db' => 'Timestamp', 'dt' => 'Timestamp'),
                );
            $events = SSP::complex ( $_GET, $dbh, "notification_log", "idLog", $columns, null, null );
    
            break;

        case "showAPIAccessLog":
            $where = "";
            if(isset($_REQUEST['clientId'])) {
                $clientId = filter_var($_REQUEST['clientId'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                $where = ["condition"=>"`oauth_client_id` = :clientId", "bindings"=>[":clientId"=>$clientId]];
            }

            $columns = array(
                array( 'db' => 'requestPath',  'dt' => 'requestPath' ),
                array( 'db' => 'responseCode',   'dt' => 'responseCode' ),
                array( 'db' => 'request', 'dt' => 'request'),
                array( 'db' => 'response', 'dt' => 'response'),
                array( 'db' => 'ip_address', 'dt' => 'ip_address'),
                array( 'db' => 'oauth_client_id', 'dt' => 'oauth_client_id'),
                array( 'db' => 'oauth_user_id', 'dt' => 'oauth_user_id'),
                array( 'db' => 'oauth_access_token_id', 'dt' => 'oauth_access_token_id'),
                array( 'db' => 'Timestamp', 'dt' => 'Timestamp'),
                );
            $events = SSP::complex ( $_GET, $dbh, "api_access_log", "idLog", $columns, null, $where);

            break;

        case "showAuditLog":

            $events = AuditLogViewer::dataTable($dbh, $_GET);

            break;

        case "auditLogUsers":

            $events = AuditLogViewer::userSearch($dbh, (string)filter_input(INPUT_GET, 'letters', FILTER_UNSAFE_RAW));

            break;

        case "showOauthClients":

            $columns = array(
                array( 'db' => 'client_id',  'dt' => 'client_id' ),
                array( 'db' => 'name',   'dt' => 'name' ),
                array( 'db' => 'revoked', 'dt' => 'revoked'),
                array( 'db' => 'scopes', 'dt' => 'scopes'),
                array( 'db' => 'issuedTo', 'dt' => 'issuedTo'),
                array( 'db' => 'LastUsed', 'dt' => 'LastUsed'),
                array( 'db' => 'Timestamp', 'dt' => 'Timestamp'),
                );

            $events = SSP::complex ( $_GET, $dbh, "v_oauth_clients", "client_id", $columns, null, null );
    
            break;

        case "getOauthClient":
            $clientId = false;
            if (isset($_REQUEST['clientId'])) {
                $clientId = filter_var($_REQUEST['clientId'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            if ($clientId){
                $client = new Client($dbh, $clientId);
                $events = ["client"=>$client->getClient(), "accessTokens"=>$client->getAccessTokens()];
            }else{
                throw new RuntimeException("clientId is required");
            }
            break;

        case 'getOauthClientSecret':
            $clientId = false;
            if (isset($_GET['clientId'])) {
                $clientId = filter_var($_GET['clientId'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            if ($clientId){
                $client = new Client($dbh, $clientId);
                $events = ["client_secret"=>$client->getClientSecret()];
            }else{
                throw new RuntimeException("clientId is required");
            }
            break;

        case "generateOauthClient":
            
            if(SecurityComponent::is_TheAdmin()){
                $name = "";
                if (isset($_POST['client_name'])) {
                    $name = filter_var($_POST['client_name'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                }
                $scopes = [];
                if (isset($_POST['client_scopes'])) {
                    $scopes = filter_input(INPUT_POST, 'client_scopes', FILTER_SANITIZE_FULL_SPECIAL_CHARS, FILTER_FORCE_ARRAY);
                }

                $client = new Client($dbh);
                $events = $client->generateNewClient($name, $scopes);
            }else{
                throw new RuntimeException("You must be the admin to generate a new client");
            }
            
            break;

        case "updateOauthClient":
            
            if(SecurityComponent::is_TheAdmin()){
                $args = [
                    'client_id'=>FILTER_SANITIZE_FULL_SPECIAL_CHARS,
                    'client_name'=>FILTER_SANITIZE_FULL_SPECIAL_CHARS,
                    'client_scopes'=>['filter'=>FILTER_SANITIZE_FULL_SPECIAL_CHARS, 'flags'=>FILTER_FORCE_ARRAY],
                    'client_revoked'=>FILTER_VALIDATE_BOOL
                ];

                $input = filter_input_array(INPUT_POST, $args);

                $client = new Client($dbh, $input["client_id"]);
                $events = $client->updateClient($input["client_name"], $input['client_scopes'],  $input['client_revoked']);
            }else{
                throw new RuntimeException("You must be the admin to update a client");
            }
            
            break;

        case "deleteOauthClient":
            
            if(SecurityComponent::is_TheAdmin()){
                $clientId = false;
                if (isset($_POST['client_id'])) {
                    $clientId = filter_var($_POST['client_id'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                }

                $client = new Client($dbh, $clientId);
                $events = $client->deleteClient();
            }else{
                throw new RuntimeException("You must be the admin to delete a client");
            }
            
            break;

        case "showCron":

            $columns = array(
            array( 'db' => 'idJob',  'dt' => 'ID' ),
            array( 'db' => 'Title',   'dt' => 'Title' ),
            array( 'db' => 'Code', 'dt' => 'Type'),
            array( 'db' => 'Params', 'dt' => 'Params'),
            array( 'db' => 'Interval', 'dt' => 'Interval'),
            array( 'db' => 'Day', 'dt' => 'Day'),
            array( 'db' => 'Hour', 'dt' => 'Hour'),
            array( 'db' => 'Minute', 'dt' => 'Minute'),
            array( 'db' => 'Status', 'dt' => 'Status'),
            array( 'db' => 'LastRun', 'dt' => 'Last Run'),
            );
            $events = SSP::complex ( $_GET, $dbh, "cronjobs", "idJob", $columns, null, '`Status` in ("a","d")' );

            break;

        case "showCronLog":

            $columns = array(
            array( 'db' => 'idJob',  'dt' => 'Job ID' ),
            array( 'db' => 'Job',   'dt' => 'Job' ),
            array( 'db' => 'Log_Text', 'dt' => 'Log Text'),
            array( 'db' => 'Status', 'dt' => 'Status'),
            array( 'db' => 'timestamp', 'dt' => 'Run Time'),
            );
            $events = SSP::complex ( $_GET, $dbh, "vcron_log", "idLog", $columns, null, null );

            break;

        case "forceRunCron":
            $idJob = 0;
            if (isset($_REQUEST['idJob'])) {
                $idJob = intval(filter_var($_REQUEST['idJob'], FILTER_SANITIZE_NUMBER_INT), 10);
            }

            $dryRun = true;
            if (isset($_REQUEST['dryRun'])) {
                $dryRun = boolval(filter_var($_REQUEST['dryRun'], FILTER_SANITIZE_NUMBER_INT));
            }

            $job = JobFactory::make($dbh, $idJob, $dryRun);
            $job->run();
            $events = ["idJob"=>$idJob, 'status'=>$job->getStatus(), 'logMsg'=>($dryRun ? "<strong>Dry Run: </strong>": "") . $job->getLogMsg()];

            break;

        case "getCronParamMkup":
            $idJob = 0;
            if (isset($_REQUEST['idJob'])) {
                $idJob = intval(filter_var($_REQUEST['idJob'], FILTER_SANITIZE_NUMBER_INT), 10);
            }

            $jobType = '';
            if (isset($_REQUEST['jobType'])) {
                $jobType = filter_var($_REQUEST['jobType'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $job = JobFactory::make($dbh, $idJob, false, $jobType);
            $events = ["idJob"=>$idJob, "paramMkup"=>$job->getParamEditMkup()];
            break;

        case "getCronLookups":
            $events = ["inputSets"=>[], "docs"=>[], "resvStatus"=>"", "filterOpts"=>[], "dateRanges"=>EmailReportJob::dateRangeOptions()];

            //input sets
            $query = "select `idFieldSet`, `Title` from `report_field_sets`";
            $stmt = $dbh->prepare($query);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach($rows as $row){
                $events["inputSets"][$row["idFieldSet"]] = $row;
            }

            //docs
            $query = "Select d.`idDocument`,concat(d.`Title`, ': ', g.`Description`) as `Title` from `document` d join gen_lookups g on d.idDocument = g.`Substitute` join gen_lookups fu on fu.`Substitute` = g.`Table_Name` where fu.`Table_Name` = 'Form_Upload'";
            $stmt = $dbh->prepare($query);
            $stmt->execute();
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            foreach($rows as $row){
                $events["docs"][$row["idDocument"]] = $row;
            }

            //resv Status
            $events["resvStatus"] = SendConfirmationEmailJob::getResvStatusList($dbh);

            //filterOpts
            foreach(array_keys(EmailReportJob::availableReports()) as $reportName){
                $reportObj = EmailReportJob::makeReport($reportName, $dbh);
                if ($reportObj !== null) {
                    $events['filterOpts'][$reportName] = ["data"=>$reportObj->getFilterOpts(), "mkup"=>$reportObj->makeFilterOptsMkup(), "selectorsMkup"=>$reportObj->makeSelectorsMkup()];
                }
            }

            break;
        
        case "updateCronJob":
            $idJob = 0;
            if (isset($_REQUEST['idJob'])) {
                $idJob = intval(filter_var($_REQUEST['idJob'], FILTER_SANITIZE_NUMBER_INT), 10);
            }

            $title = "";
            if (isset($_REQUEST['title'])) {
                $title = substr(filter_var($_REQUEST['title'], FILTER_SANITIZE_FULL_SPECIAL_CHARS), 0, 45);
            }

            $jobType = "";
            if (isset($_REQUEST['jobType'])) {
                $jobType = substr(filter_var($_REQUEST['jobType'], FILTER_SANITIZE_FULL_SPECIAL_CHARS), 0, 45);
            }

            $params = array();
            if (isset($_REQUEST['params']) && is_array($_REQUEST['params'])) {
                foreach($_REQUEST['params'] as $key=>$val){
                    if (is_array($val)){
                        foreach($val as $k=>$v){
                            // one more level for multi-select report filters (params[filters][selHospital][])
                            $params[$key][$k] = (is_array($v) ? filter_var_array($v, FILTER_SANITIZE_FULL_SPECIAL_CHARS) : filter_var($v, FILTER_SANITIZE_FULL_SPECIAL_CHARS));
                        }
                    }else{
                        $params[$key] = filter_var($val, FILTER_SANITIZE_FULL_SPECIAL_CHARS);
                    }
                }
            }

            $interval = '';
            if (isset($_REQUEST['interval'])) {
                $interval = filter_var($_REQUEST['interval'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $day = '';
            if (isset($_REQUEST['day'])) {
                $day = filter_var($_REQUEST['day'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $weekday = '';
            if (isset($_REQUEST['weekday'])) {
                $weekday = filter_var($_REQUEST['weekday'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $hour = '';
            if (isset($_REQUEST['hour'])) {
                $hour = filter_var($_REQUEST['hour'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $minute = '';
            if (isset($_REQUEST['minute'])) {
                $minute = filter_var($_REQUEST['minute'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $status = '';
            if (isset($_REQUEST['status'])) {
                $status = filter_var($_REQUEST['status'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            $events = updateCronJob($dbh, $idJob, $title, $jobType, $params, $interval, $day, $weekday, $hour, $minute, $status);
            break;

        case "delRel":

            $post = filter_input_array(INPUT_POST, [
                "id" => FILTER_SANITIZE_NUMBER_INT,
                "rId" => FILTER_SANITIZE_NUMBER_INT,
                "rc" => FILTER_SANITIZE_FULL_SPECIAL_CHARS
            ]);
            
            $events = deleteRelationLink($dbh, $post['id'], $post['rId'], $post['rc']);
            break;

        case "newRel":
            
            $post = filter_input_array(INPUT_POST, [
                "id" => FILTER_SANITIZE_NUMBER_INT,
                "rId" => FILTER_SANITIZE_NUMBER_INT,
                "rc" => FILTER_SANITIZE_FULL_SPECIAL_CHARS
            ]);

            $rId = intval($post['rId'], 10);

            // the search's "No one found" row has no id
            if ($rId <= 0) {
                $events = array('error' => 'Please select a valid person from the search results.');
                break;
            }

            $events = newRelationLink($dbh, $post['id'], $rId, $post['rc']);
            break;

        case "addcareof":

            $post = filter_input_array(INPUT_POST, [
                "id" => FILTER_SANITIZE_NUMBER_INT,
                "rId" => FILTER_SANITIZE_NUMBER_INT,
                "rc" => FILTER_SANITIZE_FULL_SPECIAL_CHARS
            ]);

            $events = changeCareOfFlag($dbh, $post['id'], $post['rId'], $post['rc'], TRUE);
            break;

        case "delcareof":

            $post = filter_input_array(INPUT_POST, [
                "id" => FILTER_SANITIZE_NUMBER_INT,
                "rId" => FILTER_SANITIZE_NUMBER_INT,
                "rc" => FILTER_SANITIZE_FULL_SPECIAL_CHARS
            ]);

            $events = changeCareOfFlag($dbh, $post['id'], $post['rId'], $post['rc'], FALSE);
            break;

        case "accesslog":
            $events = AccessLog($dbh, $_GET);

            break;

        case "adresetpw":

            $post = filter_input_array(INPUT_POST, [
                "uid" => FILTER_SANITIZE_NUMBER_INT,
                "newpw" => FILTER_UNSAFE_RAW,
                "confirmpw" => FILTER_UNSAFE_RAW
            ]);

            $events = adminResetPW($dbh, $post['uid'], $post['newpw'] ?? '', $post['confirmpw'] ?? '');

            break;

        case 'shoCmConf':

            $exportManager = AbstractExportManager::factory($dbh, $uS->ContactManager);

            if ($exportManager !== NULL) {

                $events = $exportManager->showConfig($dbh);
            }

            break;

        case 'shoGlConf':

            if ($uS->useGLCodes) {
                $events = (new GLParameters($dbh, 'Gl_Code'))->getChooserMarkup($dbh, 'gl_', FALSE, 'formgl');
            }

            break;

        case 'sfPicklistMap':

            $exportManager = AbstractExportManager::factory($dbh, $uS->ContactManager);

            if ($exportManager instanceof SalesforceManager) {
                $sfObject = filter_input(INPUT_GET, 'sfObject', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
                $sfField  = filter_input(INPUT_GET, 'sfField',  FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
                $hhkField = filter_input(INPUT_GET, 'hhkField', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';
                $events = $exportManager->getPicklistMapMarkup($dbh, $sfObject, $sfField, $hhkField);
            }

            break;

        case 'savePicklistMap':

            $exportManager = AbstractExportManager::factory($dbh, $uS->ContactManager);

            if ($exportManager instanceof SalesforceManager) {
                $events = $exportManager->savePicklistMap($dbh);
            }

            break;

        case 'resetFieldMap':

            $exportManager = AbstractExportManager::factory($dbh, $uS->ContactManager);

            if ($exportManager instanceof SalesforceManager) {
                $events = $exportManager->resetFieldMap($dbh);
            }

            break;

        case 'viewLog':

            $arguments = [
                'service' => FILTER_SANITIZE_FULL_SPECIAL_CHARS,
            ];
            $filtered = filter_input_array(INPUT_GET, $arguments);

            $allowedServices = [AbstractPaymentGateway::DELUXE, AbstractPaymentGateway::INSTAMED];

            if (in_array($filtered["service"], $allowedServices)) {
                $events = ExternalAPILog::getLog($dbh, $filtered["service"]);
            } else {
                throw new RuntimeException("Invalid service name: " . $filtered["service"]);
            }

            break;

        case 'searchDeluxePayment':

            if (!SecurityComponent::is_TheAdmin()) {
                throw new RuntimeException("Insufficient authorization.");
            }

            if (strtolower($uS->PaymentGateway) !== AbstractPaymentGateway::DELUXE) {
                throw new RuntimeException("Search payment is only available for the Deluxe payment gateway.");
            }

            $paymentId = '';
            if (isset($_POST['paymentId'])) {
                $paymentId = filter_var($_POST['paymentId'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            if ($paymentId === '') {
                throw new RuntimeException("Payment ID is required.");
            }

            if (!preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $paymentId)) {
                throw new RuntimeException("Payment ID must be a valid UUID.");
            }

            $gwStmt = $dbh->prepare("SELECT `cc_name` FROM `cc_hosted_gateway` WHERE `Gateway_Name` = :gatewayName LIMIT 1");
            $gwStmt->execute([':gatewayName' => AbstractPaymentGateway::DELUXE]);
            $gwRow = $gwStmt->fetch(\PDO::FETCH_ASSOC);
            if ($gwRow === false) {
                throw new RuntimeException("No Deluxe payment gateway merchant found.");
            }
            $gway = new DeluxeGateway($dbh, $gwRow['cc_name']);
            $searchRequest = new SearchPaymentRequest($dbh, $gway);
            $result = $searchRequest->submit($paymentId);
            $events = ['success' => true, 'payment' => $result];

            break;

        case 'voidDeluxePayment':

            if (!SecurityComponent::is_TheAdmin()) {
                throw new RuntimeException("Insufficient authorization.");
            }

            if (strtolower($uS->PaymentGateway) !== AbstractPaymentGateway::DELUXE) {
                throw new RuntimeException("Void payment is only available for the Deluxe payment gateway.");
            }

            $paymentId = '';
            if (isset($_POST['paymentId'])) {
                $paymentId = filter_var($_POST['paymentId'], FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            }

            if ($paymentId === '') {
                throw new RuntimeException("Payment ID is required.");
            }

            if (!preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $paymentId)) {
                throw new RuntimeException("Payment ID must be a valid UUID.");
            }

            $gwStmt = $dbh->prepare("SELECT `cc_name` FROM `cc_hosted_gateway` WHERE `Gateway_Name` = :gatewayName LIMIT 1");
            $gwStmt->execute([':gatewayName' => AbstractPaymentGateway::DELUXE]);
            $gwRow = $gwStmt->fetch(\PDO::FETCH_ASSOC);
            if ($gwRow === false) {
                throw new RuntimeException("No Deluxe payment gateway merchant found.");
            }
            $gway = new DeluxeGateway($dbh, $gwRow['cc_name']);
            $voidRequest = new VoidRequest($dbh, $gway);
            $gatewayResponse = $voidRequest->submit($paymentId);
            $events = [
                'success' => true,
                'responseCode' => $gatewayResponse->getResponseCode(),
                'message' => $gatewayResponse->getMessage(),
                'paymentId' => $gatewayResponse->getAcqRefData(),
            ];

            break;

        default:
            $events = array("error" => "Bad Command");
    }

} catch (\ErrorException $ex) {

    $events = array("error" => "<strong>Error</strong> " . $ex->getMessage());
} catch (PDOException $ex) {

    $events = array("error" => "Database Error " . $ex->getMessage());
} catch (RuntimeException $ex) {

    $events = array("error" => "HouseKeeper Error " . $ex->getMessage());
}



if (is_array($events)) {
    echo (json_encode($events));
} else {
    echo $events;
}

exit();


function searchZip(PDO $dbh, $zip) {

    $query = "select * from postal_codes where Zip_Code like :zip LIMIT 10";
    $stmt = $dbh->prepare($query);
    $stmt->execute(array(':zip'=>$zip . "%"));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $events = array();
    foreach ($rows as $r) {
        $ent = array();

        $ent['value'] = $r['Zip_Code'];
        $ent['label'] = $r['City'] . ', ' . $r['State'] . ', ' . $r['Zip_Code'];
        $ent['City'] = $r['City'];
        $ent['County'] = $r['County'];
        $ent['State'] = $r['State'];

        $events[] = $ent;
    }

    return $events;
}

function changeCareOfFlag(PDO $dbh, $id, $rId, $relCode, $flag) {

    $rel = AbstractRelation::instantiateRelation($dbh, $relCode, $id);

    if (is_null($rel) === FALSE) {
        $uS = Session::getInstance();
        $msh = $rel->setCareOf($dbh, $rId, $flag, $uS->username);

        $rel = AbstractRelation::instantiateRelation($dbh, $relCode, $id);

        return array('success' => $msh, 'rc' => $relCode, 'markup' => $rel->createMarkup());
    }
    return array('error' => 'Relationship is Undefined.');
}

function deleteRelationLink(PDO $dbh, $id, $rId, $relCode) {

    $rel = AbstractRelation::instantiateRelation($dbh, $relCode, $id);

    if (is_null($rel) === FALSE) {

        $msh = $rel->removeRelationship($dbh, $rId);

        $rel = AbstractRelation::instantiateRelation($dbh, $relCode, $id);

        return array('success' => $msh, 'rc' => $relCode, 'markup' => $rel->createMarkup());
    }
    return array('error' => 'Relationship is Undefined.');
}

function newRelationLink(PDO $dbh, $id, $rId, $relCode) {

    $uS = Session::getInstance();

    $rel = AbstractRelation::instantiateRelation($dbh, $relCode, $id);

    if (is_null($rel) === FALSE) {
        $msh = $rel->addRelationship($dbh, $rId, $uS->username);

        $rel = AbstractRelation::instantiateRelation($dbh, $relCode, $id);
        return array('success' => $msh, 'rc' => $relCode, 'markup' => $rel->createMarkup());
    }

    return array('error' => 'Relationship is Undefined.');
}

function changeLog(PDO $dbh, $id, $get) {

    // vw becomes the table name in SSP's SQL, so only the known audit views are allowed
    $allowedViews = ['vaudit_log', 'vguest_audit_log'];
    $view = 'vaudit_log';

    if (isset($get['vw']) && in_array($get['vw'], $allowedViews, true)) {
        $view = $get['vw'];
    }

    $columns = array(

        array( 'db' => 'LogDate',  'dt' => 'Date' ),
        array( 'db' => 'LogType',   'dt' => 'Type' ),
        array( 'db' => 'Subtype',     'dt' => 'Sub-Type' ),
        array( 'db'  => 'User', 'dt' => 'User' ),
        array( 'db'  => 'idName', 'dt' => 'Id' ),
        array( 'db' => 'LogText', 'dt' => 'Log Text')
    );

    return SSP::complex ( $get, $dbh, $view, 'idName', $columns, null, ["condition" => "`idName` = :idName", "bindings" => [":idName" => intval($id)]] );

}

function recentReport(PDO $dbh, $parms, $donationsFlag) {

    // exit on bad dates
    if (isset($parms["sdate"]) === FALSE || $parms["sdate"] == "") {
        return array("error" => "Fill in Start Date");
    }

    // strtotime() returns false for an unparseable date, which date() would turn into 1970-01-01
    $startTs = strtotime(filter_var($parms["sdate"], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
    if ($startTs === FALSE) {
        return array("error" => "Start Date is not a valid date");
    }
    $dStart = date("Y-m-d", $startTs);

    if (isset($parms["edate"]) && $parms["edate"] != '') {
        $endTs = strtotime(filter_var($parms["edate"], FILTER_SANITIZE_FULL_SPECIAL_CHARS));
        if ($endTs === FALSE) {
            return array("error" => "End Date is not a valid date");
        }
        $dEnd = date("Y-m-d 23:59:59", $endTs);
    } else {
        $dEnd = date("Y-m-d 23:59:59");
    }

    $incNew = false;
    $incUpd = false;
    $sParms = array();

    $incNew = filter_has_var(INPUT_POST, "incnew");
    $incUpd = filter_has_var(INPUT_POST, "incupd");

    // exit if neither is checked
    if (!$incUpd && !$incNew) {
        return array("error" => "Check 'Include Updates to Existing Members' or 'New'");
    }

//    $members = array();
//    $member = array();
    $newWClause = "";
    $uptWClause = "";

    // set up where clauses ($dStart and $dEnd always come from date(), so are never empty)
    if ($incNew) {
        $newWClause = " (`Created On` >= :dstart and `Created On` <= :dEnd) ";
        $sParms[':dstart'] = $dStart;
        $sParms[':dEnd'] = $dEnd;
    }

    if ($incUpd) {
        $uptWClause = " (Last_Updated >= :upstart and Last_Updated <= :upEnd) ";
        $sParms[':upstart'] = $dStart;
        $sParms[':upEnd'] = $dEnd;
    }

    // Combine the where clauses
    if ($newWClause != "" && $uptWClause != "") {
        $whereClause = " (" . $newWClause . " or " . $uptWClause . ") ";
    } else {
        // one of these is empty, or both
        $whereClause = $newWClause . $uptWClause;
    }

    // Exit if no where clause?
    if ($whereClause == "") {
        return array("success" => "Check one of Categories");
    }


    // Create an array to store data in order to orient data to names instead of tables.
    $tableNames = array(
        'name'=>["title"=>'Name',"view"=>"vdump_name"],
        'addr'=>["title"=>'Address', "view"=>"vdump_address"],
        'phone'=>["title"=>"Phone", "view"=>"vdump_phone"],
        'email'=>["title"=>"Email", "view"=>"vdump_email"],
        'vol'=>["title"=>"Volunteer", "view"=>"vdump_volunteer"],
        'web'=>["title"=>"Web", "view"=>"vdump_webuser"],
        'events'=>["title"=>"Calendar", "view"=>"vdump_events"],
        'donations'=>["title"=>"Donations", "view"=>"vdump_donations"]
    );
    $names = array();

    $includeTbls = filter_input(INPUT_POST, "includeTbl", FILTER_SANITIZE_FULL_SPECIAL_CHARS, FILTER_FORCE_ARRAY);

    // run through checkboxes
    foreach($includeTbls as $tbl) {

        if (isset($tableNames[$tbl])) {
            if ($tbl == "donations" && !$donationsFlag) {
                continue;
            }
            $query = "select * from " . $tableNames[$tbl]["view"] . " where $whereClause;";
            $stmt = $dbh->prepare($query, array(PDO::ATTR_CURSOR => PDO::CURSOR_FWDONLY));
            $stmt->execute($sParms);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $names = makeTable($names, $rows, $tableNames[$tbl]["title"]);
        }
    }

    $markup = createRecentReportMU($dbh, $names);
    return array("success" => $markup);
}

function makeTable(array $names, array $rows, string $tableName) {

    foreach ($rows as $rw) {

        $names[$rw["Id"]][$tableName][] = $rw;
    }
    return $names;
}

function createRecentReportMU(PDO $dbh, array $names) {
    $markup = "";

    // array have data?
    if (empty($names)) {
        return "No Data";
    }

    // header
    //$markup .= "<p>" . count($names) . " Members Listed</p><br/>";

    foreach ($names as $id => $data) {
        // get member name
        $stmt = $dbh->prepare("select case when Record_Member = 1 then concat(Name_First,' ',Name_Last)
                else Company end as `name` from name where idName = :id;");
        $stmt->execute(array(':id' => $id));
//        $res = queryDB($dbcon, "select case when Record_Member = 1 then concat(Name_First,' ',Name_Last)
//                else Company end as `name` from name where idName = $id;");
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        $nameStr = "";
        if (count($rows) > 0) {
            $nameStr = $rows[0][0];
        }

        // member id and name
        $markup .= "<a style='display:block; background-color: #459e00; color: white; padding:5px;' class='ui-corner-top' href='NameEdit.php?id=$id'>$id: $nameStr</a><div class='hhk-recent ui-corner-bottom'>";


        foreach ($data as $tname => $rows) {
            $numcols = count($rows[0]);

            $markup .= "<table>";
            $markup .= "<tr><td colspan='$numcols'><span class='hhk-recent-tablenames'>$tname</span></td></tr>";

            // make the column titles
            $markup .= "<tr>";
            foreach ($rows[0] as $title => $val) {
                if ($title != "") {
                    $markup .= "<th>" . $title . "</th>";
                } else {
                    //$markup .= "<th></td>";
                }
            }

            $markup .= "</tr><tr>";
            foreach ($rows as $row) {

                $markup .= "<tr>";
                foreach ($row as $title => $val) {
                    if($title != ""){
                        $markup .= "<td>" . $val . "</td>";
                    }
                }
                $markup .= "</tr>";
            }
            $markup .= "</table>";
        }
        $markup .= "</div>";
    }

    return $markup;
}

function AccessLog(\PDO $dbh, array $request): array {

    $columns = array(

        //array( 'db' => 'id',  'dt' => 'id' ),
        array( 'db' => 'Username',   'dt' => 'Username' ),
        array( 'db' => 'IP',     'dt' => 'IP' ),
        array( 'db'  => 'Action', 'dt' => 'Action' ),
        array( 'db' => 'Access_Date',   'dt' => 'Date' ),
        array( 'db' => 'Browser', 'dt' => 'Browser' ),
        array( 'db' => 'OS', 'dt' => 'OS' )
    );

    return SSP::complex($request, $dbh, "w_user_log", 'Username', $columns);
}

function updateCronJob(\PDO $dbh, $idJob, $title, $type, array $params, $interval, $day, $weekday, $hour, $minute, $status){

    $validIntervals = AbstractJob::AllowedIntervals;
    $validStatuses = array('a','d', 'del');
    $errors = array();

    if(strlen($title) == 0){
        $errors[] = "Title is required";
    }
    if($idJob != -1 && $idJob <= 0){
        $errors[] = "Job ID is invalid";
    }

    //$param validation
    if(count($params) > 0){
        try{
            $job = JobFactory::make($dbh, $idJob, true, $type);
            $paramTemplate = $job->getParamTemplate();

            foreach($params as $k=>$v){
                if(isset($paramTemplate[$k])){
                    if($paramTemplate[$k]['required'] && empty($v)){
                        $errors[] = $paramTemplate[$k]['label'] . " is required";
                    }
                    if($paramTemplate[$k]['type'] == 'checkbox'){
                        $params[$k] = ($v === 'on' ? 'on' : '');
                    }
                    if(!empty($v)){
                        switch($paramTemplate[$k]['type']){
                            case 'select':
                            case 'dateRange':
                                if(count($paramTemplate[$k]['values']) > 0 && !array_key_exists($v, $paramTemplate[$k]['values'])){
                                    $errors[] = $v . " is not a valid option for " . $paramTemplate[$k]['label'];
                                }
                                break;
                            case 'email':
                                $addresses = explode(',', $v);
                                foreach($addresses as $key=>$address){
                                    $addresses[$key] = trim($address);
                                    if(!filter_var(trim($address), FILTER_VALIDATE_EMAIL)){
                                        $errors[] = $paramTemplate[$k]['label'] . " value " . $address . " must be an email address";
                                    }
                                }
                                $params[$k] = implode(",", $addresses);
                                break;
                            case "number":
                                if(!filter_var($v, FILTER_VALIDATE_INT)){
                                    $errors[] = $paramTemplate[$k]['label'] . " must be a number";
                                }

                                if(isset($paramTemplate[$k]['min']) && $v < $paramTemplate[$k]['min']){
                                    $errors[] = $paramTemplate[$k]['label'] . " must be greater than or equal to " . $paramTemplate[$k]['min'];
                                }

                                if(isset($paramTemplate[$k]['max']) && $v > $paramTemplate[$k]['max']){
                                    $errors[] = $paramTemplate[$k]['label'] . " must be less than or equal to " . $paramTemplate[$k]['min'];
                                }
                                break;
                        }
                    }
                }
            }

        }catch(\Exception $e){
            $errors[] = $e->getMessage();
        }
    }

    if(!in_array($interval, $validIntervals)){
        $errors[] = "Interval must be Hourly, Daily, Weekly or Monthly";
    }

    switch($interval){
        case 'weekly':
            if($day > 7){
                $errors[] = "Day must be Sunday - Saturday";
            }
            break;
        case 'monthly':
            if($day > 31){
                $errors[] = "Day must be 1 - 31";
            }
            break;
    }

    if(!in_array($status, $validStatuses)){
        $errors[] = "Status must be Active or Disabled";
    }

    if(count($errors) == 0){

        switch ($interval){
            case 'hourly':
                $day = '';
                $hour = '';
                break;
            case 'daily':
                $day = '';
                break;
            case 'weekly':
                $day = $weekday;
            default:
                break;
        }

        $cronRS = new CronRS();
        $rows = [];
        if($idJob > 0){
            $cronRS->idJob->setStoredVal($idJob);

            $rows = EditRS::select($dbh, $cronRS, array($cronRS->idJob));
            if (count($rows) == 1) {
                EditRS::loadRow($rows[0], $cronRS);
            }
        }
        $cronRS->Title->setNewVal($title);
        $cronRS->Params->setNewVal(json_encode($params));
        $cronRS->Interval->setNewVal($interval);
        $cronRS->Day->setNewVal($day);
        $cronRS->Hour->setNewVal($hour);
        $cronRS->Minute->setNewVal($minute);
        $cronRS->Status->setNewVal($status);

        if(count($rows) == 1){
            EditRS::update($dbh, $cronRS, array($cronRS->idJob));
            return array("status"=>"success", "msg"=>"Job " . $cronRS->Title->getNewVal() . " updated successfully", "job"=>array("idJob"=>$cronRS->idJob->getStoredVal(), "Title"=>$cronRS->Title->getNewVal(), "Params"=> $cronRS->Params->getNewVal(), "Interval"=>$cronRS->Interval->getNewVal(), "Day"=>$cronRS->Day->getNewVal(), "Hour"=>$cronRS->Hour->getNewVal(), "Minute"=>$cronRS->Minute->getNewVal(), "Status"=>$cronRS->Status->getNewVal()));
        }else{
            $cronRS->Code->setNewVal($type);
            $idJob = EditRS::insert($dbh, $cronRS);
            return array("status"=>"success", "msg"=>"Job " . $cronRS->Title->getNewVal() . " created successfully", "job"=>array("idJob"=>$idJob, "Title"=>$cronRS->Title->getNewVal(), "Params"=> $cronRS->Params->getNewVal(), "Interval"=>$cronRS->Interval->getNewVal(), "Day"=>$cronRS->Day->getNewVal(), "Hour"=>$cronRS->Hour->getNewVal(), "Minute"=>$cronRS->Minute->getNewVal(), "Status"=>$cronRS->Status->getNewVal()));

        }
    }
    return array("error"=>"<strong>Error</strong><br>" . implode("<br>", $errors));
}

/**
 * Admin password reset from the Web Account dialog.  The admin re-authenticated when opening it (see ReauthGuard).
 * A password the admin types must meet the password rules; with none, a random one is generated.
 * @param PDO $dbh
 * @param int $wUserId
 * @param string $newPw
 * @param string $confirmPw
 * @return array
 */
function adminResetPW(PDO $dbh, $wUserId, $newPw = '', $confirmPw = '') {

    if (!SecurityComponent::is_Admin()) {
        return array('error' => 'Insufficient authorization.  Password is unchanged.');
    }

    if (!\HHK\sec\ReauthGuard::check(\HHK\sec\ReauthGuard::PURPOSE_WEB_USER)) {
        return \HHK\sec\ReauthGuard::requiredResponse(\HHK\sec\ReauthGuard::PURPOSE_WEB_USER);
    }

    $u = new UserClass();
    $uS = Session::getInstance();

    $isCustomPw = ($newPw !== '');

    if (!$isCustomPw) {
        $minPassLength = ($uS->minPassLength > 8 ? $uS->minPassLength : 8);
        $newPw = $u->generateStrongPassword($minPassLength);
    }

    if ($u->adminResetPassword($dbh, intval($wUserId), $newPw, $isCustomPw ? $confirmPw : null) === TRUE) {
        return ($isCustomPw ? array('success' => 'Password updated.') : array('success' => 'Password updated.', 'tempPW' => $newPw));
    }

    // validation problems are shown on their fields
    if (count($u->passwordErrors) > 0) {
        return array('error' => 'Password is unchanged.', 'fieldErrors' => $u->passwordErrors);
    }

    return array('error' => $u->logMessage . '.  Password is unchanged.');
}
