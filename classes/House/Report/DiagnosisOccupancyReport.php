<?php
namespace HHK\House\Report;

use DateTime;
use HHK\Common;
use HHK\HTMLControls\HTMLContainer;
use HHK\HTMLControls\HTMLTable;
use HHK\sec\{Labels, Session};

/**
 * DiagnosisOccupancyReport.php
 *
 * Last night's occupancy by the patient's diagnosis category, or by diagnosis when no
 * diagnosis categories are configured.  Like DailyOccupancyReport, it has no filters or
 * columns: the whole report is its summary.
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2026 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */
class DiagnosisOccupancyReport extends AbstractReport implements ReportInterface
{

    public static function getEmailReportTitle(): ?string {
        return 'Occupancy by Diagnosis';
    }

    public function __construct(\PDO $dbh, array $request = [])
    {
        $uS = Session::getInstance();

        $this->reportTitle = $uS->siteName . ' Occupancy by ' . Labels::getString('hospital', 'diagnosis', 'Diagnosis') . ' Report';
        $this->inputSetReportName = "diagnosisoccupancy";

        parent::__construct($dbh, $this->inputSetReportName, $request);
    }

    public function makeFilterMkup(): void
    {
    }

    public function usesTimePeriod(): bool
    {
        return false;
    }

    /**
     * Summary only: no Excel export
     */
    public function supportsExcel(): bool
    {
        return false;
    }

    public function makeFields(): array
    {
        return array();
    }

    public function makeQuery(): void
    {
    }

    public function makeSummaryMkup(): string
    {
        return HTMLContainer::generateMarkup("p", "Prepared at " . (new DateTime())->format("M j, Y h:i a"), array("class" => "mb-2"))
            . HTMLContainer::generateMarkup("div", $this->makeLastNightDiagnosisMkup(), array("class" => "hhk-flex hhk-flex-wrap hhk-visitdialog"));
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
}
