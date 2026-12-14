<?php

namespace HHK\Cron;


use Composer\Autoload\ClassLoader;
use HHK\Exception\RuntimeException;
use HHK\House\Report\ReportFieldSet;
use HHK\House\Report\ReportFilter;
use HHK\House\Report\ReportInput;
use HHK\House\Report\ReportInterface;
use HHK\sec\Session;
use HHK\sec\WebInit;

/**
 * EmailReportJob.php
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2022 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Description of EmailReportJob
 *
 * Sends an email of a specified report
 *
 * @author Will Ireland
 */

class EmailReportJob extends AbstractJob implements JobInterface{

    const REPORT_NAMESPACE = 'HHK\\House\\Report\\';

    public array $paramTemplate = [
        "report"=>[
            "label"=>"Report",
            "type"=>"select",
            "values"=>[],   // filled from reportOptions() in the constructor
            "required"=>true
        ],
        "emailAddress"=>[
            "label"=>"Email Address",
            "type" =>"email",
            "required"=>true
        ],
        "subject"=>[
            "label"=>"Subject",
            "type"=>"string",
            "required"=>true
        ],
        "fieldSet"=>[
            "label"=>"Field Set",
            "type"=>"select",
            "values"=>[],
            "required"=>false
        ],
        "dateRange"=>[
            "label"=>"Date Range",
            "type"=>"dateRange",
            "values"=>[],   // filled from dateRangeOptions() in the constructor
            "required"=>false
        ],
        "filters"=>[
            "label"=>"Filters",
            "type"=>"reportFilters",
            "required"=>false
        ],
        "filterOpts"=>[
            "label"=>"Filter Options",
            "type"=>"filterOpts",
            "required"=>false
        ],
        "attachExcel"=>[
            "label"=>"Attach Excel File",
            "type"=>"checkbox",
            "required"=>false
        ]
    ];

    /**
     * @param \PDO $dbh
     * @param int $idJob
     * @param array $params
     * @param bool $dryRun
     */
    public function __construct(\PDO $dbh, int $idJob, array $params = [], bool $dryRun = false){
        parent::__construct($dbh, $idJob, $params, $dryRun);
        $this->paramTemplate["report"]["values"] = self::reportOptions();
        $this->paramTemplate["dateRange"]["values"] = self::dateRangeOptions();
    }

    /**
     * Date ranges a job can give a report, relative to the day it runs.
     * '' leaves the report's own default period (the current month).
     *
     * @return array<string, array{0: string, 1: string}> code => [code, title], for HTMLSelector::doOptionsMkup()
     */
    public static function dateRangeOptions(): array {
        $ranges = [
            ''            => 'Report Default (This Month)',
            'today'       => 'Today',
            'yesterday'   => 'Yesterday',
            'tomorrow'    => 'Tomorrow',
            'last7'       => 'Last 7 Days',
            'next7'       => 'Next 7 Days',
            'last30'      => 'Last 30 Days',
            'next30'      => 'Next 30 Days',
            'thisWeek'    => 'This Week (Sun - Sat)',
            'lastWeek'    => 'Last Week (Sun - Sat)',
            'nextWeek'    => 'Next Week (Sun - Sat)',
            'monthToDate' => 'Month to Date',
            'thisMonth'   => 'This Month',
            'lastMonth'   => 'Last Month',
            'nextMonth'   => 'Next Month',
            'yearToDate'  => 'Year to Date',
            'thisYear'    => 'This Year',
            'lastYear'    => 'Last Year',
        ];

        if (self::fiscalYearDiffMonths() != 0) {
            $ranges['fiscalYearToDate'] = 'Fiscal Year to Date';
            $ranges['lastFiscalYear'] = 'Last Fiscal Year';
        }

        $options = [];
        foreach ($ranges as $code => $title) {
            $options[$code] = [$code, $title];
        }

        return $options;
    }

    /**
     * First and last day (inclusive) of a date range from dateRangeOptions().
     *
     * @param string $code
     * @param \DateTimeImmutable|null $today defaults to now
     * @return array{0: string, 1: string}|null [start, end] as Y-m-d, or null for an unknown code
     */
    public static function resolveDateRange(string $code, ?\DateTimeImmutable $today = null): ?array {
        $today = ($today ?? new \DateTimeImmutable())->setTime(0, 0);
        $sunday = $today->modify('-' . $today->format('w') . ' days');
        $firstOfMonth = $today->modify('first day of this month');
        $firstOfYear = $today->setDate((int) $today->format('Y'), 1, 1);

        // Fiscal year containing today: fiscal years start fy_diff_Months before Jan 1 (see ReportFilter)
        $fyStart = $firstOfYear->modify('-' . self::fiscalYearDiffMonths() . ' months');
        while ($fyStart > $today) {
            $fyStart = $fyStart->modify('-1 year');
        }
        while ($fyStart->modify('+1 year') <= $today) {
            $fyStart = $fyStart->modify('+1 year');
        }

        $range = match ($code) {
            'today'            => [$today, $today],
            'yesterday'        => [$today->modify('-1 day'), $today->modify('-1 day')],
            'tomorrow'         => [$today->modify('+1 day'), $today->modify('+1 day')],
            'last7'            => [$today->modify('-7 days'), $today->modify('-1 day')],
            'next7'            => [$today, $today->modify('+6 days')],
            'last30'           => [$today->modify('-30 days'), $today->modify('-1 day')],
            'next30'           => [$today, $today->modify('+29 days')],
            'thisWeek'         => [$sunday, $sunday->modify('+6 days')],
            'lastWeek'         => [$sunday->modify('-7 days'), $sunday->modify('-1 day')],
            'nextWeek'         => [$sunday->modify('+7 days'), $sunday->modify('+13 days')],
            'monthToDate'      => [$firstOfMonth, $today],
            'thisMonth'        => [$firstOfMonth, $firstOfMonth->modify('last day of this month')],
            'lastMonth'        => [$firstOfMonth->modify('-1 month'), $firstOfMonth->modify('-1 day')],
            'nextMonth'        => [$firstOfMonth->modify('+1 month'), $firstOfMonth->modify('+1 month')->modify('last day of this month')],
            'yearToDate'       => [$firstOfYear, $today],
            'thisYear'         => [$firstOfYear, $firstOfYear->modify('+1 year -1 day')],
            'lastYear'         => [$firstOfYear->modify('-1 year'), $firstOfYear->modify('-1 day')],
            'fiscalYearToDate' => [$fyStart, $today],
            'lastFiscalYear'   => [$fyStart->modify('-1 year'), $fyStart->modify('-1 day')],
            default            => null,
        };

        return ($range === null ? null : [$range[0]->format('Y-m-d'), $range[1]->format('Y-m-d')]);
    }

    protected static function fiscalYearDiffMonths(): int {
        return intval(Session::getInstance()->fy_diff_Months ?? 0);
    }

    /**
     * Report filter input for a date range: the "Dates" time period with the range's start and end.
     *
     * @param string $code a dateRangeOptions() code; '' for none
     * @return array<string, mixed> empty for ''
     * @throws RuntimeException for an unknown code
     */
    public static function dateRangeInput(string $code): array {
        if ($code === '') {
            return [];
        }

        $range = self::resolveDateRange($code);

        if ($range === null) {
            throw new RuntimeException($code . " is not a valid date range");
        }

        return ['selCalendar' => (string) ReportFilter::DATES, 'stDate' => $range[0], 'enDate' => $range[1]];
    }

    /**
     * Stored job filters, reduced to what a report filter can read: name => string or list of strings.
     *
     * @param mixed $filters the job's "filters" parameter
     * @return array<string, string|array<string>>
     */
    public static function cleanFilterInput(mixed $filters): array {
        $input = [];

        if (!is_array($filters)) {
            return $input;
        }

        foreach ($filters as $name => $value) {
            if (!is_string($name) || !preg_match('/^sel\w+$/', $name)) {
                continue;
            }

            if (is_array($value)) {
                $input[$name] = array_values(array_filter($value, 'is_scalar'));
                $input[$name] = array_map('strval', $input[$name]);
            } else if (is_scalar($value)) {
                $input[$name] = (string) $value;
            }
        }

        return $input;
    }

    /**
     * Report classes whose getEmailReportTitle() returns a title, found through the Composer classmap
     * (run `composer dump-autoload -o` after adding a report).  This list is the allow-list for the
     * user-supplied report name: only names in it are ever instantiated.
     *
     * @return array<string, class-string<ReportInterface>> short class name => fully qualified class name
     */
    public static function availableReports(): array {
        static $reports = null;

        if ($reports === null) {
            $reports = [];

            foreach (ClassLoader::getRegisteredLoaders() as $loader) {
                foreach ($loader->getClassMap() as $class => $file) {
                    // is_file() skips stale classmap entries, which would otherwise raise include warnings when autoloaded
                    if (str_starts_with($class, self::REPORT_NAMESPACE)
                        && is_file($file)
                        && is_subclass_of($class, ReportInterface::class)
                        && (new \ReflectionClass($class))->isInstantiable()
                        && $class::getEmailReportTitle() !== null) {
                        $reports[substr($class, strlen(self::REPORT_NAMESPACE))] = $class;
                    }
                }
            }

            ksort($reports);
        }

        return $reports;
    }

    /**
     * Report choices formatted for HTMLSelector::doOptionsMkup().  The short class name is the
     * stored job parameter value, so saved jobs keep working.
     *
     * @return array<string, array{0: string, 1: string}> short class name => [short class name, title]
     */
    public static function reportOptions(): array {
        $options = [];

        foreach (self::availableReports() as $name => $class) {
            $title = $class::getEmailReportTitle();
            if ($title !== null) {
                $options[$name] = [$name, $title];
            }
        }

        return $options;
    }

    /**
     * @param string $name short class name, as stored in the job's "report" parameter
     * @return bool
     */
    public static function isAvailableReport(string $name): bool {
        return isset(self::availableReports()[$name]);
    }

    /**
     * Instantiate an emailable report by its short class name.
     *
     * @param string $name short class name, as stored in the job's "report" parameter
     * @param \PDO $dbh
     * @param array $request filter options / request values passed to the report constructor
     * @param array $filterInput report filter selections (see cleanFilterInput(), dateRangeInput()), read
     *                           in place of the posted form, so the current request never reaches the report
     * @return ReportInterface|null null if $name is not an emailable report
     */
    public static function makeReport(string $name, \PDO $dbh, array $request = [], array $filterInput = []): ?ReportInterface {
        $class = self::availableReports()[$name] ?? null;

        if ($class === null) {
            return null;
        }

        return ReportInput::using($filterInput, fn() => new $class($dbh, $request));
    }

    /**
     * Report constructor request for stored filter options: a checkbox is stored as "on",
     * a radio group as its chosen value.
     *
     * @param mixed $filterOpts the job's "filterOpts" parameter
     * @return array<string, string>
     */
    public static function filterOptsRequest(mixed $filterOpts): array {
        $request = [];

        if (is_array($filterOpts)) {
            foreach ($filterOpts as $k => $v) {
                if (is_string($k) && is_scalar($v) && $v !== '') {
                    $request[$k] = (string) $v;
                }
            }
        }

        return $request;
    }

    public function tasks(): void{
        $emailAddress = (isset($this->params['emailAddress']) ? $this->params['emailAddress'] : '');
        $subject = (isset($this->params['subject']) ? $this->params['subject'] : '');
        $reportName = (isset($this->params['report']) ? (string) $this->params['report'] : '');
        $dateRange = (isset($this->params['dateRange']) && is_string($this->params['dateRange']) ? $this->params['dateRange'] : '');
        $attachExcel = (isset($this->params['attachExcel']) && $this->params['attachExcel'] === 'on');

        $request = self::filterOptsRequest($this->params['filterOpts'] ?? []);

        // AbstractReport moves 'selFld' to its own "<report>-selFld" column selector
        $fieldSet = null;
        if(isset($this->params['fieldSet']) && $this->params['fieldSet'] != ''){
            $fieldSet = ReportFieldSet::getFieldSetForJob($this->dbh, intval($this->params['fieldSet']));

            if ($fieldSet === null) {
                throw new RuntimeException("Field set " . $this->params['fieldSet'] . " no longer exists");
            }

            $request['selFld'] = $fieldSet['fields'];
        }

        // A cron session holds only the config categories Login::initHhkSession() loads; reports also need
        // what house pages load (eg. RoomPriceModel, CalResourceGroupBy, guestLookups).
        WebInit::loadSessionGuestLookups($this->dbh);

        $filterInput = self::cleanFilterInput($this->params['filters'] ?? []) + self::dateRangeInput($dateRange);

        $report = self::makeReport($reportName, $this->dbh, $request, $filterInput);

        if ($report === null) {
            throw new RuntimeException($reportName . " is not a valid report option");
        }

        if ($fieldSet !== null && $fieldSet['report'] !== $report->getInputSetReportName()) {
            throw new RuntimeException("Field set " . $this->params['fieldSet'] . " is not a " . $reportName . " field set");
        }

        // Without a "Dates" option the report would quietly fall back to its default period
        if ($dateRange !== '' && !$report->supportsDateRange()) {
            throw new RuntimeException($reportName . " does not take a date range");
        }

        if ($attachExcel && !$report->supportsExcel()) {
            throw new RuntimeException($reportName . " does not have an Excel file to attach");
        }

        $result = $report->sendEmail($this->dbh, $emailAddress, $subject, $this->dryRun, $attachExcel);

        if(isset($result['success'])){
            $this->logMsg = $result['success'];
        }elseif (isset($result['error'])){
            throw new RuntimeException($result['error']);
        }
    }
}
