<?php
namespace HHK\House\Report;

use DateTime;
use HHK\Common;
use HHK\HTMLControls\HTMLContainer;
use HHK\SysConst\{VisitStatus, ReservationStatus};
use HHK\sec\{Labels, Session};
use HHK\HTMLControls\HTMLTable;

class DailyOccupancyReport extends AbstractReport implements ReportInterface
{

    public static function getEmailReportTitle(): ?string {
        return 'Daily Occupancy';
    }

    public function __construct(\PDO $dbh, array $request = [])
    {
        $uS = Session::getInstance();

        $this->reportTitle = $uS->siteName . ' Daily Occupancy Report';
        $this->inputSetReportName = "dailyoccupancy";

        parent::__construct($dbh, $this->inputSetReportName, $request);
    }

    public function makeFilterMkup(): void
    {
    }

    public function usesTimePeriod(): bool
    {
        return false;
    }

    public function makeSummaryMkup(): string
    {
        $summaryData = $this->getMainSummaryData();

        $summaryTbl = new HTMLTable();
        $summaryTbl->addBodyTr($summaryTbl->makeTd("Prepared at", array("class" => "tdlabel")) . $summaryTbl->makeTd((new DateTime())->format("M j, Y h:i a")));

        foreach ($summaryData[0] as $key => $val) {
            if (in_array($key, ["Available Room Occupancy", "Total Room Occupancy"])) {
                $val .= "%";
            }

            $summaryTbl->addBodyTr($summaryTbl->makeTd($key . (isset($summaryData[1][$key]) ? '<span class="hhk-tooltip ui-icon ui-icon-help" title="' . $summaryData[1][$key] . '"></span>' : ''), array("class" => "tdlabel")) . $summaryTbl->makeTd($val));
        }

        return HTMLContainer::generateMarkup("div", $summaryTbl->generateMarkup(array("class" => "mr-3 mb-3", "style" => "min-width: fit-content")) . $this->makeLastNightDiagnosisMkup(), array("class" => "hhk-flex hhk-flex-wrap hhk-visitdialog"));

    }

    /**
     * Table of visits that stayed last night, by the patient's diagnosis category,
     * or by diagnosis when no diagnosis categories are configured.
     * Rows with no visits are not listed.
     */
    protected function makeLastNightDiagnosisMkup(): string
    {
        $lastNight = (new DateTime())->modify('-1 day');
        $byCategory = count(Common::readGenLookupsPDO($this->dbh, 'Diagnosis_Category')) > 0;
        $groupLabel = Labels::getString('hospital', 'diagnosis', 'Diagnosis') . ($byCategory ? ' Category' : '');

        $tbl = new HTMLTable();
        $tbl->addHeaderTr(HTMLTable::makeTh('Occupancy Last Night (' . $lastNight->format('M j') . ') by ' . $groupLabel, array('colspan' => 2)));
        $tbl->addHeaderTr(HTMLTable::makeTh($groupLabel) . HTMLTable::makeTh('Rooms'));

        $total = 0;
        foreach ($this->getLastNightDiagnosisData($lastNight, $byCategory) as $title => $count) {
            $tbl->addBodyTr(HTMLTable::makeTd($title) . HTMLTable::makeTd($count, array('style' => 'text-align:right;')));
            $total += $count;
        }

        if ($total == 0) {
            $tbl->addBodyTr(HTMLTable::makeTd('No visits stayed last night', array('colspan' => 2)));
        } else {
            $tbl->addBodyTr(HTMLTable::makeTd('Total', array('class' => 'tdlabel')) . HTMLTable::makeTd($total, array('style' => 'text-align:right; font-weight:bold;')));
        }

        return $tbl->generateMarkup(array("class" => "mr-3 mb-3", "style" => "min-width: fit-content"));
    }

    /**
     * Count visits with a stay covering the night that starts on $night, grouped by the patient's
     * diagnosis, or by its category when $byCategory is set.  Stays on leave are not counted.
     *
     * @param DateTime $night
     * @param bool $byCategory group by Diagnosis_Category instead of Diagnosis
     * @return array<string, int> title => number of visits, largest first
     */
    public function getLastNightDiagnosisData(DateTime $night, bool $byCategory = false): array
    {
        $diagLabel = Labels::getString('hospital', 'diagnosis', 'Diagnosis');

        $query = "SELECT
    IFNULL(`hs`.`Diagnosis`, '') AS `Diagnosis`,
    COUNT(DISTINCT `s`.`idVisit`) AS `Visits`
FROM `stays` `s`
    JOIN `visit` `v` ON `s`.`idVisit` = `v`.`idVisit` AND `s`.`Visit_Span` = `v`.`Span`
    LEFT JOIN `hospital_stay` `hs` ON `v`.`idHospital_stay` = `hs`.`idHospital_stay`
WHERE `s`.`On_Leave` = 0
    AND DATE(`s`.`Span_Start_Date`) <= :nightStart
    AND IFNULL(DATE(`s`.`Span_End_Date`), DATE(NOW())) > :nightEnd
GROUP BY IFNULL(`hs`.`Diagnosis`, '');";

        $stmt = $this->dbh->prepare($query);
        $stmt->execute([':nightStart' => $night->format('Y-m-d'), ':nightEnd' => $night->format('Y-m-d')]);

        $diags = Common::readGenLookupsPDO($this->dbh, 'Diagnosis', 'Description');
        $diagCats = Common::readGenLookupsPDO($this->dbh, 'Diagnosis_Category', 'Description');

        $counts = [];
        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {

            if ($r['Visits'] < 1) {
                continue;
            }

            if ($r['Diagnosis'] == '') {
                $title = 'No ' . $diagLabel;
            } else if ($byCategory) {
                $cat = $diags[$r['Diagnosis']]['Substitute'] ?? '';
                $title = isset($diagCats[$cat]) ? $diagCats[$cat][1] : 'No Category';
            } else if (isset($diags[$r['Diagnosis']])) {
                $title = $diags[$r['Diagnosis']][1];
            } else {
                // Code no longer in the lookup table
                $title = $r['Diagnosis'];
            }

            $counts[$title] = ($counts[$title] ?? 0) + (int) $r['Visits'];
        }

        // Largest first, then by name
        uksort($counts, function ($a, $b) use ($counts) {
            return ($counts[$b] <=> $counts[$a]) ?: strnatcasecmp($a, $b);
        });

        return $counts;
    }

    public function makeFields(): array
    {
        return array();
    }

    public function makeQuery(): void
    {
    }

    public function getMainSummaryData()
    {

        $roomTypes = Common::readGenLookupsPDO($this->dbh, "Resource_Type");
        $rmtroomTitle = (isset($roomTypes['rmtroom']['Description']) ? $roomTypes['rmtroom']['Description'] : "Remote Room");

        $todayDT = new DateTime();
        $retiredRescSql = "(r.Retired_At is null or r.Retired_At > '" . $todayDT->format('Y-m-d') . "')";

        $resvStatuses = Common::readLookups($this->dbh, "reservStatus", "Code");
        $resvStatusList = (isset($resvStatuses[ReservationStatus::Committed]['Title']) ? $resvStatuses[ReservationStatus::Committed]['Title'] . ", " : "") .
            (isset($resvStatuses[ReservationStatus::UnCommitted]['Title']) ? $resvStatuses[ReservationStatus::UnCommitted]['Title'] . ", " : "") .
            (isset($resvStatuses[ReservationStatus::Waitlist]['Title']) ? "and " . $resvStatuses[ReservationStatus::Waitlist]['Title'] : "");

        $query = "select
                    (select count(*) from resource r where r.Type = 'room' and $retiredRescSql ) as 'Total Rooms',".
/*                    (select count(*) from resource r
                        left join resource_use ru on
	                       r.idResource = ru.idResource and
                           date(ru.Start_Date) <= date(now()) and
                           date(ru.End_Date) > date(now())
                        where r.Type = 'rmtroom' and ru.idResource_use is null and $retiredRescSql ) as 'Total " . $rmtroomTitle . "s',*/
                    "(select count(*) from resource r
                        left join resource_use ru on
	                       r.idResource = ru.idResource and
                           date(ru.Start_Date) <= date(now()) and
                           date(ru.End_Date) > date(now())
                        where ru.idResource_use is not null and $retiredRescSql ) as 'Out of Order/unavailable Rooms',
                    (select count(distinct r.idResource) from resource r
                        left join visit v ON r.idResource = v.idResource and v.`Status` = '" . VisitStatus::CheckedIn . "'
                        where v.idVisit is null and $retiredRescSql) as 'Vacant Rooms',
                    (select count(distinct r.idResource) from resource r
                        left join visit v ON r.idResource = v.idResource and v.`Status` = '" . VisitStatus::CheckedIn . "'
                        where v.idVisit is not null) as 'Occupied Rooms',
                    (select count(*) from reservation where date(Expected_Arrival) = date(now()) and Status in ('" . ReservationStatus::Committed . "', '" . ReservationStatus::UnCommitted . "', '" . ReservationStatus::Waitlist . "')) as 'Anticipated Arrivals',
                   (select count(*) from visit where date(Expected_Departure) = date(now()) and Status = 'a') as 'Anticipated Departures',
                    (concat(ROUND((select count(distinct r.idResource) from resource r
                        left join visit v ON r.idResource = v.idResource and v.`Status` = '" . VisitStatus::CheckedIn . "'
                        where v.idVisit is not null)/(select count(*) from resource r
                        left join resource_use ru on
	                       r.idResource = ru.idResource and
                           date(ru.Start_Date) <= date(now()) and
                           date(ru.End_Date) > date(now())
                        where ru.idResource_use is null and r.Type = 'room' and $retiredRescSql)*100,2))) as 'Available Room Occupancy',
                    (concat(ROUND((select count(distinct r.idResource) from resource r
                        left join visit v ON r.idResource = v.idResource and v.`Status` = '" . VisitStatus::CheckedIn . "'
                        where v.idVisit is not null)/(select count(*) from resource r where r.Type = 'room' and $retiredRescSql )*100,2))) as 'Total Room Occupancy'

                ";
        $stmt = $this->dbh->prepare($query);
        $stmt->execute();

        $data = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $helptexts = array();

        //add help text
        $helptexts["Total Rooms"] = "Total regular rooms";
        //$helptexts["Total " . $rmtroomTitle . "s"] = "Total " . $rmtroomTitle . "s available";
        $helptexts["Vacant Rooms"] = "Number of vacant available rooms";
        $helptexts["Occupied Rooms"] = "Number of rooms with active visits";
        $helptexts["Anticipated Arrivals"] = "Number of " . $resvStatusList . " reservations with an arrival date of today";
        $helptexts["Anticipated Departures"] = "Number of checked in visits with an expected departure of today";
        $helptexts["Available Room Occupancy"] = "Total Occupied Rooms / (Total Regular Rooms - Out of service regular rooms)*100";
        $helptexts["Total Room Occupancy"] = "Total Occupied Rooms / Total Regular Rooms*100";

        return array($data[0], $helptexts);
    }


}

?>