<?php

use HHK\sec\{WebInit, Session};
use HHK\SysConst\WebPageCode;
use HHK\House\Search\GlobalSearch;

/**
 * ws_search.php
 *
 * The house header search (js/globalSearch.js): people, PSGs, reservations, visits, hospital stays, invoices and
 * notes from the search_index table, limited to the types whose pages this user may open.
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2026 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

require "homeIncludes.php";

$wInit = new WebInit(WebPageCode::Service);
$dbh = $wInit->dbh;

$events = [];

$cmd = filter_input(INPUT_GET, 'cmd', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';

switch ($cmd) {

    case 'search':

        $term = (string)(filter_input(INPUT_GET, 'q', FILTER_UNSAFE_RAW) ?? '');

        try {
            $search = new GlobalSearch($term);
            $events = $search->search($dbh, GlobalSearch::allowedTypes(), GlobalSearch::hiddenNoteLinks(), (bool)Session::getInstance()->ShowGuestPhoto);
        } catch (\PDOException $e) {
            // most likely the search index isn't installed (a host that refused CREATE TRIGGER)
            $events = ['error' => 'Search is not available. Ask your administrator to run the site update.'];
        }

        break;

    default:
        $events = ['error' => 'Bad Command'];
}

header('Content-Type: application/json');
echo json_encode($events);
exit();
