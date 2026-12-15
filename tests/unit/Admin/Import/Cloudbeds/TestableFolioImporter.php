<?php
namespace Tests\Unit\Admin\Import\Cloudbeds;

use HHK\Admin\Import\Cloudbeds\CloudbedsFolioImporter;

/**
 * Exposes CloudbedsFolioImporter's protected line building, partitioning and notes, which don't touch the database
 */
class TestableFolioImporter extends CloudbedsFolioImporter
{
    public function split(array $t, array &$w): array { return $this->partition($t, $w); }
    public function lines(array $c, array &$w = []): array { return $this->buildLines($c, $w); }
    public function notes(string $folioId, string $reservationId, array $c): string { return $this->invoiceNotes($folioId, $reservationId, $c); }
}
