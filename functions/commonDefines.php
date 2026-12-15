<?php

/*
 * Find my place and determine paths.
 */
define( 'DS', DIRECTORY_SEPARATOR );
define('P_ROOT', __DIR__ . DS );
define('REL_BASE_DIR', dirname(P_ROOT) . DS);
define('REL_BASE_SITE', '..'.DS);

// Find the vendor directory
$dirxx = 'vendor';
if (file_exists(REL_BASE_DIR . $dirxx) === FALSE) {
    $dirxx = '..'.DS . $dirxx;
    if (file_exists(REL_BASE_DIR . $dirxx) === FALSE) {
        $dirxx = '..'.DS . $dirxx;
        if (file_exists(REL_BASE_DIR . $dirxx) === FALSE) {
            $dirxx = '..'.DS . $dirxx;
            if (file_exists(REL_BASE_DIR . $dirxx) === FALSE) {
                throw new Exception('Cannot find the vendor directory.');
            }
        }
    }
}

define('THIRD_PARTY', REL_BASE_DIR . $dirxx . DS);


require(REL_BASE_DIR . 'functions' . DS . 'errorHandler.php');
require (THIRD_PARTY . 'autoload.php');

// Site configuration comes from .env in the project root (above public/).
HHK\Config\Env::load(REL_BASE_DIR);
HHK\Debug\DebugBarSupport::bootstrap();

define('JSV', '?v=' . HHK\SysConst\CodeVersion::BUILD);

// Third-party libraries (jQuery, jQuery UI, DataTables, Bootstrap, toastr, ...), built by Vite
// from resources/js/vendor.js into public/build (npm run build).
define('VENDOR_JS', HHK\Vite\Vite::script('resources/js/vendor.js'));
define('VENDOR_CSS', HHK\Vite\Vite::css());

// Page header links and scripts
define('JQ_UI_CSS', '<link href="css/jqui/jquery-ui.min.css' . JSV . '" rel="stylesheet" type="text/css" />');
define('MULTISELECT_CSS', '<link href="css/jquery.multiselect.css' . JSV . '" rel="stylesheet" type="text/css" />');
define('FAVICON', '<link rel="icon" type="image/svg+xml" href="../favicon.svg' . JSV . '" />');
define('DR_PICKER_CSS', '<link rel="stylesheet" href="css/daterangepicker.min.css' . JSV . '">');
define('FULLC_CSS', '<link href="css/fullcalendar.min.css' . JSV . '" rel="stylesheet" type="text/css" />');
define('SELECT2_CSS', '<link href="css/select2.min.css' . JSV . '" rel="stylesheet" type="text/css" />');
define('NOTY_CSS', "<link href='../css/toastr.css" . JSV . "' rel='stylesheet' type='text/css' />");
define('INCIDENT_CSS', '<link href="css/incidentReports.css' . JSV . '" rel="stylesheet" type="text/css" />');
define('UPPLOAD_CSS', '<link rel="stylesheet" href="../js/uppload/uppload.css' . JSV . '"><link rel="stylesheet" href="../js/uppload/light.css' . JSV . '">');

define('NOTY_SETTINGS_JS', '../js/toastrSettings.js' . JSV);  //These are local
define('JQ_DT_SETTINGS', '../js/datatablesSettings.js' . JSV);
define('DIRRTY_JS', '../js/jquery.dirrty.js' . JSV);
define('JSIGNATURE_JS', '../js/jSignature.min.js' . JSV);

define('PRINT_AREA_JS', '../js/jquery.PrintArea.js' . JSV);
define('CREATE_AUTO_COMPLETE_JS', '../js/createAutoComplete.js' . JSV);
define('ADDR_PREFS_JS', '../js/addrPrefs-min.js' . JSV);
define('STATE_COUNTRY_JS', '../js/stateCountry.js' . JSV);
define('PAG_JS', '../js/pag.js' . JSV);
define('DR_PICKER_JS', '../js/daterangepicker.hhk.min.js' . JSV);
define('FULLC_JS', 'js/fullcalendarold.min.js' . JSV);
define('NOTES_VIEWER_JS', '../js/notesViewer.js' . JSV);
define('API_LOG_VIEWER_JS', '../js/apiLogViewer.js' . JSV);
define('SELECT2_JS', '../js/select2.min.js' . JSV);
define('UPPLOAD_JS', '../js/uppload/uppload-3.2.1.min.js' . JSV);
