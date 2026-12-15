<?php
namespace HHK\sec;
use HHK\Exception\RuntimeException;
use HHK\SysConst\{WebPageCode, Mode};
use HHK\Common;

/**
 * WebInit.php
 *
 * @author    Eric K. Crane <ecrane@nonprofitsoftwarecorp.org>
 * @copyright 2010-2017 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * WebInit Class
 *
 * Web page or service initialization and authorization
 *
 */
class WebInit {

    /**
     * Summary of page
     * @var SitePage
     */
    public SitePage $page;

    /**
     * Summary of menuTitle
     * @var string
     */
    public $menuTitle;

    /**
     * Summary of pageTitle
     * @var string
     */
    public $pageTitle = "";

    /**
     * Summary of pageHeading
     * @var string
     */
    public $pageHeading = '';

    /**
     * Summary of resourceURL
     * @var string
     */
    public $resourceURL;

    /**
     * Summary of siteName
     * @var string
     */
    public $siteName;

    /**
     * Summary of testVersion
     * @var string
     */
    public $testVersion;

    const SYS_CONFIG = 'sys_config';



    /**
     * @var \PDO
     */
    public $dbh;

    /**
     * Summary of __construct
     * @param string $page_Type
     * @param bool $addCSP
     */
    public function __construct($page_Type = WebPageCode::Page, $addCSP = TRUE) {

        $secComp = new SecurityComponent();
        $secComp->rerouteIfNotLoggedIn($page_Type, 'index.php');

        // define db connection obj
        try {

            $this->dbh = Common::initPDO(FALSE);

        } catch (RuntimeException $hex) {

            if ($page_Type == WebPageCode::Page) {
                echo('<h3>' . $hex->getMessage() . '; <a href="index.php">Continue</a></h3>');
            } else {
                $rtn = array("error" => $hex->getMessage());
                echo json_encode($rtn);
            }

            exit();
        }

        // Page authorization check
        $this->page = new SitePage($this->dbh);

        $this->page->Authorize_Or_Die();

        // get session instance
        $uS = Session::getInstance();

        // Run as test?
        $this->testVersion = $uS->testVersion;
        $this->siteName = $uS->siteName;

        $this->menuTitle = $this->siteName;
        $this->pageTitle = $this->siteName;

        // Demo or training version?
        if ($uS->mode !== Mode::Live) {
            $this->menuTitle = '*' . strtoupper($uS->mode) . "* " . $this->siteName;
            $this->pageTitle = strtoupper($uS->mode) . " - " . $this->siteName;
        }

        // Deprecated 7/23
        /*
        * if test version, put a big TEST on the page
        */
//        if ($this->testVersion !== FALSE) {
            //$this->menuTitle = "TEST VERSION";
           //$this->pageTitle = "TEST - " . $this->siteName;
//        }


        $this->pageHeading = $this->page->get_Page_Title();

        $this->sessionLoadGenLkUps();
        $this->sessionLoadGuestLkUps();

        // set timezone
        date_default_timezone_set($uS->tz);

        // Check session timeout
        if (isset($uS->SessionTimeout) === FALSE || $uS->SessionTimeout < 1 || $uS->SessionTimeout > 45) {
            $uS->SessionTimeout = 30;
        }

        if (!isset($uS->timeout_idle)) {
            $uS->timeout_idle = time() + ($uS->SessionTimeout * 60);
        } else {
            if ($uS->timeout_idle < time()) {
                $uS->logged = FALSE;
                $dbh = Common::initPDO(true);
                UserClass::insertUserLog($dbh, UserClass::LogoutInactivity, ($uS->username != "" ? $uS->username : "<empty>"));

                $this->page->die_if_not_Logged_In($page_Type, "index.php");
            } else {
                $uS->timeout_idle = time() + ($uS->SessionTimeout * 60);
            }
        }

        if ($addCSP) {
            $cspURL = $this->page->getHostName();
            header("Content-Security-Policy: "
                    . "default-src data: blob: $cspURL https://fonts.gstatic.com/ https://online.instamed.com https://pay.instamed.com https://cdn.instamed.com https://hostedform2.deluxe.com https://hostedpaymentform.deluxe.com; "
                    . "script-src $cspURL https://www.gstatic.com/charts/ https://online.instamed.com https://pay.instamed.com https://cdn.instamed.com https://hostedform2.deluxe.com https://hostedpaymentform.deluxe.com 'unsafe-inline' 'unsafe-eval'; "
                    . "style-src $cspURL https://fonts.googleapis.com https://fonts.gstatic.com/ https://www.gstatic.com https://online.instamed.com https://pay.instamed.com https://cdn.instamed.com 'unsafe-inline';"
                    . "connect-src data: blob: $cspURL tablet.sigwebtablet.com:47290 ;"
                    . "object-src $cspURL blob: ; "
                    . "frame-ancestors 'self'; "); // FF 23+ Chrome 25+ Safari 7+ Opera 19+

            header("X-Content-Security-Policy: "
                    . "default-src data: blob: $cspURL https://fonts.gstatic.com/ https://online.instamed.com https://pay.instamed.com https://cdn.instamed.com https://hostedform2.deluxe.com https://hostedpaymentform.deluxe.com; "
                    . "script-src $cspURL https://www.gstatic.com/charts/ https://online.instamed.com https://pay.instamed.com https://cdn.instamed.com https://hostedform2.deluxe.com https://hostedpaymentform.deluxe.com 'unsafe-inline'; "
                    . "style-src $cspURL https://fonts.googleapis.com https://fonts.gstatic.com/ https://www.gstatic.com https://online.instamed.com https://pay.instamed.com https://cdn.instamed.com 'unsafe-inline'; "
                    . "connect-src data: blob: $cspURL tablet.sigwebtablet.com:47290 ;"
                    . "object-src $cspURL blob: ;"
                    . "frame-ancestors 'self';"); // IE 10+

            // pages may be framed by this same origin only (the header search shows invoices in an iframe dialog);
            // frame-ancestors above is what current browsers enforce, this is for older ones
            header('X-Frame-Options: SAMEORIGIN');

            if (SecurityComponent::isHTTPS()) {
                header('Strict-Transport-Security: max-age=31536000'); // FF 4 Chrome 4.0.211 Opera 12
            }
        }

        //add cache control
        if ($page_Type == WebPageCode::Service){
            header("Cache-Control: must-revalidate,no-cache,no-store");
        }
    }



    /**
     * Summary of generatePageMenu
     * @return string
     */
    public function generatePageMenu() {
        // generate menu markup if page type = 'p'
        return $this->page->generateMenu($this->menuTitle, $this->dbh);

    }

    /**
     * Summary of sessionLoadGenLkUps
     * @return mixed
     */
    public function sessionLoadGenLkUps() {

        // get session instance
        $uS = Session::getInstance();

        // Load session if not already there
        if (isset($uS->nameLookups) === FALSE) {
            $this->reloadGenLkUps($uS);
        }
        return $uS->nameLookups;

    }

    /**
     * Summary of loadNameLookups
     * @param \PDO $dbh
     * @param Session $uS
     * @return void
     */
    public static function loadNameLookups(\PDO $dbh, Session $uS){
        $query = "SELECT `Table_Name`, `Code`, `Description`, `Substitute` FROM `gen_lookups`
            WHERE `Table_Name` IN ('Address_Purpose','Email_Purpose','rel_type', 'NoReturnReason', 'Member_Basis','mem_status','Name_Prefix','Name_Suffix','Phone_Type', 'Pay_Type', 'Salutation', 'Role_Codes', 'Referral_Form_Status') ORDER BY `Table_Name`, `Code`;";
        $stmt = $dbh->prepare($query);
        $stmt->execute();

        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $nameLookups = array();

        foreach ($rows as $r) {
            $nameLookups[$r['Table_Name']][$r['Code']] = array($r['Code'],$r['Description'],$r['Substitute']);
        }

        // Demographics
        $demos = Common::readGenLookupsPDO($dbh, 'Demographics', 'Order');

        foreach ($demos as $d) {

            $entries = Common::readGenLookupsPDO($dbh, $d[0], 'Order');

            foreach ($entries as $e) {
                $nameLookups[$d[0]][$e['Code']] = array($e['Code'],$e['Description'],$e['Substitute']);
            }
        }

        $uS->nameLookups = $nameLookups;

    }

    /**
     * Summary of reloadGenLkUps
     * @param Session $uS
     * @return mixed
     */
    public function reloadGenLkUps(Session $uS) {

        $this->loadNameLookups($this->dbh, $uS);

        SysConfig::getCategory($this->dbh, $uS, ["a", "d", "es", "f", "fg", "pr", "v", "ga"], WebInit::SYS_CONFIG);

        return $uS->nameLookups;

    }

    /**
     * Summary of sessionLoadGuestLkUps
     * @return mixed
     */
    public function sessionLoadGuestLkUps() {

        // get session instance
        $uS = Session::getInstance();

        // Load session if not already there
        if (isset($uS->guestLookups) === FALSE) {
            $this->reloadSessionGuestLUs();

        }
        return $uS->guestLookups;

    }

    /**
     * Summary of reloadSessionGuestLUs
     * @return mixed
     */
    public function reloadSessionGuestLUs() {
        return self::loadSessionGuestLookups($this->dbh);
    }

    /**
     * Load the house system config categories and guest lookups into the session.  Static so code
     * without a WebInit, such as a cron job, can load what house pages have.
     *
     * @param \PDO $dbh
     * @return mixed the session's guestLookups
     */
    public static function loadSessionGuestLookups(\PDO $dbh) {

        // get session instance
        $uS = Session::getInstance();

        SysConfig::getCategory($dbh, $uS, ["h", "ha", "hf", "c", "g", "p", "ga"], WebInit::SYS_CONFIG);

        $query = "SELECT `Table_Name`, `Code`, `Description`, `Substitute` FROM `gen_lookups`
            WHERE `Table_Name` IN ('Patient_Rel_Type', 'Key_Deposit_Code', 'Room_Category', 'Static_Room_Rate', 'Room_Rate_Adjustment', 'Room_Type', 'Resource_Type', 'Resource_Status', 'Room_Status', 'Visit_Status')
            UNION SELECT `Category` AS `Table_Name`, `Code`, `Title` AS `Description`, `Other` AS `Substitute` FROM `lookups` WHERE `Use` = 'y'
            ORDER BY `Table_Name`, `Description`;";
        $stmt = $dbh->prepare($query);
        $stmt->execute();

        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $nameLookups = array();

        foreach ($rows as $r) {
            $nameLookups[$r['Table_Name']][$r['Code']] = array($r['Code'],$r['Description'],$r['Substitute']);
        }

        //get hospitals with status
        $query = "SELECT `idHospital`, IF(`status`='r', CONCAT(`Title`, ' (Retired)'), `Title`) AS `Title`, `Type`, `Status`, `Reservation_Style`, `Stay_Style` FROM `hospital` WHERE `Status` IN ('a','r') ORDER BY `Status` ASC, `Title` ASC";
        $stmt = $dbh->prepare($query);
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as $r) {
        	$nameLookups["Hospitals"][$r['idHospital']] = array($r['idHospital'],$r['Title'],$r['Type'], $r['Status'], $r['Reservation_Style'], $r['Stay_Style']);
        }

        $uS->guestLookups = $nameLookups;

        return $uS->guestLookups;

    }

    /**
     * Summary of sessionLoadVolLkUps
     * @return mixed
     */
    public function sessionLoadVolLkUps() {

        // get session instance
        $uS = Session::getInstance();

        // Load session if not already there
        if (isset($uS->volLookups) === FALSE) {

            $this->reloadSessionVolLkUps();
        }

        return $uS->volLookups;

    }

    /**
     * Summary of reloadSessionVolLkUps
     * @return mixed
     */
    public function reloadSessionVolLkUps() {

        // get session instance
        $uS = Session::getInstance();

        $stmt = $this->dbh->prepare("SELECT `Table_Name`, `Code`, `Description`, `Substitute` FROM `gen_lookups`
            WHERE `Table_Name` IN ('Vol_Category', 'Vol_Rank') ORDER BY `Table_Name`, `Description`;");
        $stmt->execute();
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $nameLookups = array();

        foreach ($rows as $r) {
            $nameLookups[$r['Table_Name']][$r['Code']] = array($r['Code'],$r['Description'],$r['Substitute']);
        }

        $uS->volLookups = $nameLookups;

        SysConfig::getCategory($this->dbh, $uS, "v", WebInit::SYS_CONFIG);
        return $uS->volLookups;

    }

    /**
     * Summary of resetSessionIdle
     * @return void
     */
    public static function resetSessionIdle():void
    {
        $uS = Session::getInstance();
        if(isset($uS->SessionTimeout) && $uS->SessionTimeout > 0){
            $uS->timeout_idle = time() + ($uS->SessionTimeout * 60);
        }else{
            $uS->timeout_idle = time() + (30 * 60);
        }
    }

    public static function isAJAX(){
        return (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && $_SERVER['HTTP_X_REQUESTED_WITH'] == "XMLHttpRequest");
    }
}