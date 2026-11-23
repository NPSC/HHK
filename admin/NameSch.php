<?php

use HHK\CreateMarkupFromDB;
use HHK\History;
use HHK\sec\{Session, WebInit};
use HHK\SysConst\{WebSiteCode};

/**
 * NameSch.php
 *
 * @author    Eric K. Crane <ecrane@nonprofitsoftwarecorp.org>
 * @copyright 2010-2017 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */
require ("AdminIncludes.php");

$wInit = new WebInit();

$dbh = $wInit->dbh;


$pageTitle = $wInit->pageTitle;
$testVersion = $wInit->testVersion;

$menuMarkup = $wInit->generatePageMenu();

$uS = Session::getInstance();

try {
    $recHistory = History::getMemberHistoryMarkup($dbh);

} catch (Exception $ex) {
    $recHistory = $ex->getMessage();
}


$volHistory = 'f';

try {

    if (isset($uS->siteList[WebSiteCode::Volunteer])) {
        // Vol history
        $now = new \DateTime();
        $volHistory = CreateMarkupFromDB::generateHTML_Table(History::getVolEventsMarkup($dbh, $now->sub(new \DateInterval('P3D'))), 'volH');
    }

} catch (Exception $ex) {
    $volHistory = $ex->getMessage();
}

?>
<!DOCTYPE html>
<html>
    <head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">
        <title><?php echo $pageTitle; ?></title>
        <?php echo JQ_UI_CSS; ?>

        <?php echo DEFAULT_CSS; ?>
        <?php echo FAVICON; ?>
        <?php echo NOTY_CSS; ?>
        <?php echo GRID_CSS; ?>
        <?php echo NAVBAR_CSS; ?>
        <?php echo BOOTSTRAP_ICONS_CSS; ?>

        <script type="text/javascript" src="<?php echo JQ_JS; ?>"></script>
        <script type="text/javascript" src="<?php echo JQ_UI_JS; ?>"></script>
        <script type="text/javascript" src="<?php echo BOOTSTRAP_JS; ?>"></script>

        <script type="text/javascript" src="<?php echo PAG_JS; ?>"></script>
        <script type="text/javascript" src="<?php echo CREATE_AUTO_COMPLETE_JS; ?>"></script>
        <script type="text/javascript" src="<?php echo NOTY_JS; ?>"></script>
        <script type="text/javascript" src="<?php echo NOTY_SETTINGS_JS; ?>"></script>

        <script type="text/javascript">
            function isNumber(n) {
                "use strict";
                return !isNaN(parseFloat(n)) && isFinite(n);
            }
            $(document).ready(function() {

                var d=new Date();
                $('#historyTabs').tabs();

                $(".fc-icon-wrap").append("\u00A0"); //fix short icon buttons
                $('#historyTabs').show();
                
            });
        </script>
    </head>
    <body <?php if ($testVersion) echo "class='testbody'"; ?> >
<?php echo $menuMarkup; ?>
        <div id="contentDiv">

            <h1><?php echo $wInit->pageHeading; ?></h1>
            <div id="historyTabs" class="hhk-widget-content mb-3" style="display:none;">
                <ul>
                    <li><a href="#memHistory">Member History</a></li>
                </ul>
                <div id="memHistory" class="hhk-tdbox">
                    <h3>Member History</h3>
                    <?php echo $recHistory ?>
                </div>
            </div>
        </div> <!-- div id="page"-->
    </body>
</html>
