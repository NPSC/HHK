<?php

namespace HHK\Cron;

/**
 * RebuildSearchIndexJob.php
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2026 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Rebuilds the global search index from scratch (sql/CreateSearchIndex.sql, si_rebuild_all()).  Triggers keep it
 * current between runs; this repairs anything they missed (a hospital or room renamed, a trigger error) and clears
 * the FULLTEXT index's deleted-document backlog.  Meant to run nightly.
 */
class RebuildSearchIndexJob extends AbstractJob implements JobInterface {

    public function tasks(): void {

        if ($this->dryRun) {
            $this->logMsg = "Would rebuild the search index";
            return;
        }

        $this->dbh->exec("CALL si_rebuild_all()");

        $count = $this->dbh->query("SELECT COUNT(*) FROM `search_index`")->fetchColumn();

        $this->logMsg = "Rebuilt the search index: " . $count . " records";
    }
}
