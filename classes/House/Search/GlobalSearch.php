<?php

namespace HHK\House\Search;

use HHK\sec\SecurityComponent;
use HHK\SysConst\{InvoiceStatus, VolMemberType};

/**
 * GlobalSearch.php
 *
 * @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
 * @copyright 2010-2026 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * The house header search: one query against `search_index` (sql/CreateSearchIndex.sql) returning people, PSGs,
 * reservations, visits, hospital stays, invoices and notes, a few of each, with where each one opens.
 *
 * Input is split on whitespace and each word compacted to letters and digits ('555-1234' -> '5551234',
 * 'jo.smith@ex' -> 'josmithex'), the same compact forms the index stores beside the originals. Words of 3+ characters
 * go to the FULLTEXT index as required prefixes ('+word*'); shorter ones (below InnoDB's minimum token size) are
 * matched as word prefixes with REGEXP instead.
 */
class GlobalSearch {

    /** Display order; each type's results stay together. */
    public const TYPES = ['person', 'org', 'psg', 'resv', 'visit', 'hstay', 'invoice', 'payment', 'note'];

    public const TYPE_LABELS = [
        'person' => 'People',
        'org' => 'Organizations',
        'psg' => 'Patient Support Groups',
        'resv' => 'Reservations',
        'visit' => 'Visits',
        'hstay' => 'Hospital Stays',
        'invoice' => 'Invoices',
        'payment' => 'Payments',
        'note' => 'Notes',
    ];

    /** The page each type opens on, which the user must be allowed to see. */
    protected const TYPE_PAGES = [
        'person' => 'GuestEdit.php',
        'psg' => 'GuestEdit.php',
        'resv' => 'Reserve.php',
        'visit' => 'GuestEdit.php',
        'hstay' => 'GuestEdit.php',
        'invoice' => 'ShowInvoice.php',
        // receipts come from ws_ckin.php (getPrx)
        'payment' => 'ws_ckin.php',
        'note' => 'GuestEdit.php',
    ];

    /** Which site is searching: the house header search, or the admin one. */
    public const SITE_HOUSE = 'house';
    public const SITE_ADMIN = 'admin';

    /**
     * The admin search: people (every member, not only guests and patients) and the notes attached to a person, both
     * opening on NameEdit, which the user must be allowed to see.
     */
    protected const ADMIN_TYPE_PAGES = [
        'person' => 'NameEdit.php',
        'org' => 'NameEdit.php',
        'note' => 'NameEdit.php',
    ];

    /** The admin search's create rows, after the results (as the old member search offered). */
    protected const ADMIN_NEW = [
        'New Individual' => 'NameEdit.php?cmd=newind',
        'New Organization' => 'NameEdit.php?cmd=neworg',
    ];

    /** Notes of these link types open somewhere other than GuestEdit. */
    protected const NOTE_LINK_PAGES = [
        'staff' => 'register.php',
        'room' => 'RoomStatus.php',
    ];

    /** GuestEdit's lower tab holding the PSG and its notes (#vpsg). */
    protected const PSG_TAB = 1;

    protected const MIN_FT_TOKEN = 3;
    protected const MAX_INPUT = 100;

    protected string $input;
    protected int $perType;
    protected string $site;
    protected bool $showPhotos = false;

    /** @var string[] compacted words */
    protected array $tokens = [];

    public function __construct(string $input, int $perType = 5, string $site = self::SITE_HOUSE) {
        $this->site = $site == self::SITE_ADMIN ? self::SITE_ADMIN : self::SITE_HOUSE;
        $this->input = mb_substr(trim(html_entity_decode($input, ENT_QUOTES | ENT_HTML5, 'UTF-8')), 0, self::MAX_INPUT);
        $this->perType = max(1, min($perType, 25));
        $this->tokens = self::tokenize($this->input);
    }

    /**
     * Compacted search words. Phone-shaped input ('(555) 123-4567', '555 1234') is one all-digits word, like the
     * index's phone forms; anything else is one word per whitespace-separated piece, punctuation removed.
     *
     * @return string[]
     */
    public static function tokenize(string $input): array {

        if (preg_match('/^[\d\s().+\-]+$/', $input) && preg_match_all('/\d/', $input) >= 4) {
            $digits = preg_replace('/\D/', '', $input);
            if (strlen($digits) == 11 && $digits[0] == '1') {
                $digits = substr($digits, 1);
            }
            return [$digits];
        }

        $tokens = [];
        foreach (preg_split('/\s+/u', $input, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $c = mb_strtolower(preg_replace('/[\p{P}\p{S}]+/u', '', $word));
            if ($c !== '' && !in_array($c, $tokens, true)) {
                $tokens[] = $c;
            }
        }

        return array_slice($tokens, 0, 8);
    }

    /** @return string[] */
    public function getTokens(): array {
        return $this->tokens;
    }

    /**
     * The types this user may see, from page authorization.
     *
     * @return string[]
     */
    public static function allowedTypes(string $site = self::SITE_HOUSE): array {
        $pages = $site == self::SITE_ADMIN ? self::ADMIN_TYPE_PAGES : self::TYPE_PAGES;
        $allowed = [];
        foreach (self::TYPES as $t) {
            if (isset($pages[$t]) && SecurityComponent::is_Authorized($pages[$t])) {
                $allowed[] = $t;
            }
        }
        return $allowed;
    }

    /**
     * Note link types this user may not see (their page isn't authorized).
     *
     * @return string[]
     */
    public static function hiddenNoteLinks(string $site = self::SITE_HOUSE): array {
        if ($site == self::SITE_ADMIN) {
            // the admin search only has person notes, which NameEdit (already required) shows
            return [];
        }
        $hidden = [];
        foreach (self::NOTE_LINK_PAGES as $linkType => $page) {
            if (!SecurityComponent::is_Authorized($page)) {
                $hidden[] = $linkType;
            }
        }
        return $hidden;
    }

    /**
     * @param string[] $allowedTypes from allowedTypes()
     * @param string[] $hiddenNoteLinks from hiddenNoteLinks()
     * @param bool $showPhotos people results carry their guest photo ($uS->ShowGuestPhoto)
     * @return array{tokens: string[], total: int, results: array<int, array<string, mixed>>}
     */
    public function search(\PDO $dbh, array $allowedTypes, array $hiddenNoteLinks = [], bool $showPhotos = false): array {

        $this->showPhotos = $showPhotos;

        $types = array_values(array_intersect(self::TYPES, $allowedTypes));

        if (count($this->tokens) == 0 || count($types) == 0) {
            return ['tokens' => $this->tokens, 'total' => 0, 'results' => []];
        }

        $params = [];
        $where = [];

        // FULLTEXT words and short-word fallbacks
        $ftTerms = [];
        foreach ($this->tokens as $i => $tok) {
            if (mb_strlen($tok) >= self::MIN_FT_TOKEN) {
                $ftTerms[] = '+' . $tok . '*';
            } else {
                $where[] = "si.`Search_Text` REGEXP :rx$i";
                $params[":rx$i"] = '\\b' . $tok;
            }
        }

        $score = '0';
        if (count($ftTerms) > 0) {
            $where[] = "MATCH(si.`Search_Text`) AGAINST (:ftw IN BOOLEAN MODE)";
            $score = "MATCH(si.`Search_Text`) AGAINST (:fts IN BOOLEAN MODE)";
            $params[':ftw'] = implode(' ', $ftTerms);
            $params[':fts'] = implode(' ', $ftTerms);
        }

        $typeIn = [];
        foreach ($types as $i => $t) {
            $typeIn[] = ":ty$i";
            $params[":ty$i"] = $t;
        }
        $where[] = "si.`Entity_Type` IN (" . implode(',', $typeIn) . ")";

        if ($this->site == self::SITE_ADMIN) {
            // admin: every member the index holds (not duplicates or to-be-deleted), and only notes on a person
            $where[] = "(si.`Entity_Type` <> 'note' OR si.`Link_Type` = 'member')";
        } else {
            // people: guests and patients that aren't inactive, as the guest search does
            $where[] = "(si.`Entity_Type` <> 'person' OR (si.`Status` IN ('a', 'd') AND EXISTS (SELECT 1 FROM `name_volunteer2` nv
                WHERE nv.`idName` = si.`Entity_Id` AND nv.`Vol_Category` = :volCat AND nv.`Vol_Code` IN (:volGuest, :volPatient))))";
            $params[':volCat'] = VolMemberType::VolCategoryCode;
            $params[':volGuest'] = VolMemberType::Guest;
            $params[':volPatient'] = VolMemberType::Patient;
        }

        // reservations that checked in are shown as their visit instead (the visit row also matches the reservation
        // number); checked at search time so it never waits on the index
        $where[] = "(si.`Entity_Type` <> 'resv' OR NOT EXISTS (SELECT 1 FROM `visit` vr WHERE vr.`idReservation` = si.`Entity_Id`))";

        if (count($hiddenNoteLinks) > 0) {
            $hideIn = [];
            foreach (array_values($hiddenNoteLinks) as $i => $lt) {
                $hideIn[] = ":hn$i";
                $params[":hn$i"] = $lt;
            }
            $where[] = "NOT (si.`Entity_Type` = 'note' AND si.`Link_Type` IN (" . implode(',', $hideIn) . "))";
        }

        $params[':perType'] = $this->perType;

        $query = "SELECT x.*,
            IF(x.`Entity_Type` = 'person', (SELECT r.`Title` FROM `stays` s
                JOIN `visit` v ON v.`idVisit` = s.`idVisit` AND v.`Span` = s.`Visit_Span`
                JOIN `resource` r ON r.`idResource` = v.`idResource`
                WHERE s.`idName` = x.`Entity_Id` AND s.`Status` = 'a' LIMIT 1), NULL) AS `Room`,
            IF(x.`Entity_Type` = 'person', (SELECT g.`Description` FROM `name_demog` nd JOIN `gen_lookups` g
                ON g.`Table_Name` = 'NoReturnReason' AND g.`Code` = nd.`No_Return` WHERE nd.`idName` = x.`Entity_Id` LIMIT 1), NULL) AS `No_Return`,
            IF(x.`Entity_Type` = 'person', (SELECT nd.`Guest_Photo_Id` FROM `name_demog` nd WHERE nd.`idName` = x.`Entity_Id` LIMIT 1), 0) AS `Photo_Id`,
            -- a reservation note whose reservation checked in opens on its latest visit: 'idVisit,span,idPrimaryGuest'
            IF(x.`Entity_Type` = 'note' AND x.`Link_Type` = 'reservation', (SELECT CONCAT_WS(',', vn.`idVisit`, vn.`Span`, vn.`idPrimaryGuest`)
                FROM `visit` vn WHERE vn.`idReservation` = x.`Link_Id` ORDER BY vn.`idVisit` DESC, vn.`Span` DESC LIMIT 1), NULL) AS `Note_Visit`
        FROM (
            SELECT si.`Entity_Type`, si.`Entity_Id`, si.`idName`, si.`idPsg`, si.`Link_Type`, si.`Link_Id`, si.`Title`, si.`Subtitle`,
                si.`Status`, si.`Detail`,
                -- each section newest first (when the record last changed), the closer match first on a tie
                ROW_NUMBER() OVER (PARTITION BY si.`Entity_Type` ORDER BY si.`Sort_Date` DESC, $score DESC, si.`Entity_Id` DESC) AS `rn`,
                COUNT(*) OVER (PARTITION BY si.`Entity_Type`) AS `Type_Total`
            FROM `search_index` si
            WHERE " . implode("\n AND ", $where) . "
        ) x
        WHERE x.`rn` <= :perType
        ORDER BY FIELD(x.`Entity_Type`, '" . implode("','", self::TYPES) . "'), x.`rn`";

        $stmt = $dbh->prepare($query);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, is_int($v) ? \PDO::PARAM_INT : \PDO::PARAM_STR);
        }
        $stmt->execute();

        $results = [];
        $total = 0;
        $typeTotals = [];

        while ($r = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $typeTotals[$r['Entity_Type']] = intval($r['Type_Total']);
            $results[] = $this->formatRow($r);
        }

        foreach ($typeTotals as $t) {
            $total += $t;
        }

        foreach ($results as &$res) {
            $res['typeTotal'] = $typeTotals[$res['type']];
        }
        unset($res);

        // admin: New Individual / New Organization after whatever was found
        if ($this->site == self::SITE_ADMIN && in_array('person', $types, true)) {
            foreach (self::ADMIN_NEW as $label => $url) {
                $results[] = ['type' => 'new', 'typeLabel' => 'Create', 'id' => 0, 'title' => $label, 'subtitle' => '',
                    'url' => $url, 'typeTotal' => count(self::ADMIN_NEW)];
            }
        }

        return ['tokens' => $this->tokens, 'total' => $total, 'results' => $results];
    }

    /**
     * @param array<string, mixed> $r
     * @return array<string, mixed>
     */
    protected function formatRow(array $r): array {

        $type = $r['Entity_Type'];
        $detail = json_decode($r['Detail'] ?? '', true);
        if (!is_array($detail)) {
            $detail = [];
        }

        $item = [
            'type' => $type,
            'typeLabel' => self::TYPE_LABELS[$type],
            'id' => intval($r['Entity_Id']),
            'title' => self::decode($r['Title']),
            'subtitle' => self::decode($r['Subtitle']),
            'url' => $this->url($r),
        ];

        if ($type == 'invoice') {
            // opens in pag.js showInvoice()'s dialog, like every other invoice link
            $item['invoiceNumber'] = (string)($detail['invoiceNumber'] ?? '');
            $item['pill'] = self::invoicePill((string)$r['Status'], $detail);
        }

        if ($type == 'payment') {
            // opens the receipt dialog (payments.js reprintReceipt()) rather than a page
            $item['receipt'] = $item['id'];
        }

        // people and organizations (admin) come from the same index builder: the same contact line and status chip
        if ($type == 'person' || $type == 'org') {
            $item['subtitle'] = implode(' · ', array_filter([
                self::decode($detail['phone'] ?? ''),
                implode(', ', array_filter([self::decode($detail['city'] ?? ''), self::decode($detail['state'] ?? '')])),
                ($detail['birth'] ?? '') != '' ? 'DOB ' . $detail['birth'] : '',
            ]));
            // admin lists inactive members too, so it says so
            $item['memberStatus'] = $r['Status'] == 'd' ? 'Deceased' : ($this->site == self::SITE_ADMIN && $r['Status'] == 'in' ? 'Inactive' : '');
        }

        if ($type == 'person') {
            $item['room'] = $r['Room'] ?? '';
            $item['noReturn'] = $r['No_Return'] ?? '';

            if ($this->showPhotos) {
                // only guests with a photo get a url (the photo id busts the browser cache when it's replaced);
                // the rest are drawn with a placeholder, saving a request per row
                $photoId = intval($r['Photo_Id'] ?? 0);
                $item['photo'] = $photoId > 0
                    // ../house/ so the admin search (admin/liveNameSearch.php) can show them too, as NameEdit does
                    ? '../house/ws_resc.php?' . http_build_query(['cmd' => 'getguestphoto', 'guestId' => $item['id'], 'p' => $photoId])
                    : '';
            }
        }

        if ($type == 'person' || $type == 'org' || $type == 'hstay') {
            $match = $this->matchedOn($r['Title'], $detail);
            if ($match !== null) {
                $item['matchedOn'] = $type == 'org' && $match[0] == 'Person ID' ? 'Organization ID' : $match[0];
                $item['matchedValue'] = $match[1];
            }
        }

        if ($type == 'note') {
            // an untitled note is titled with its own text; keep that to one line
            $item['title'] = mb_strimwidth($item['title'], 0, 70, '…');
            $item['snippet'] = $this->snippet(self::decode($detail['text'] ?? ''));
        }

        return $item;
    }

    /**
     * Which non-name field a person/hospital stay matched on, for the "matched on" chip, or null when the name did.
     *
     * @param array<string, mixed> $detail
     * @return array{0: string, 1: string}|null
     */
    protected function matchedOn(string $title, array $detail): ?array {

        $titleCmp = self::compact($title);
        $unmatched = [];
        foreach ($this->tokens as $tok) {
            if (!preg_match('/(^|[^\p{L}\p{N}])' . preg_quote($tok, '/') . '/iu', self::decode($title)) && !str_contains($titleCmp, $tok)) {
                $unmatched[] = $tok;
            }
        }

        if (count($unmatched) == 0) {
            return null;
        }

        // label => [detail key, how it's compared]: 'digits' (anywhere in the digits), 'text' (anywhere in the compact
        // text), 'start' (from the beginning, so searching person id 13 doesn't claim id 113)
        $fields = [
            'Person ID' => ['idName', 'start'],
            'phone' => ['phones', 'digits'],
            'email' => ['emails', 'text'],
            'MRN' => ['mrns', 'text'],
            'External ID' => ['extId', 'text'],
            'DOB' => ['birth', 'text'],
        ];

        foreach ($fields as $label => [$key, $mode]) {
            foreach (explode('|', (string)($detail[$key] ?? '')) as $val) {
                if ($val === '') {
                    continue;
                }
                $cmp = $mode == 'digits' ? preg_replace('/\D/', '', $val) : self::compact($val);
                foreach ($unmatched as $tok) {
                    if ($tok !== '' && ($mode == 'start' ? str_starts_with($cmp, $tok) : str_contains($cmp, $tok))) {
                        return [$label, self::decode($val)];
                    }
                }
            }
        }

        return null;
    }

    /**
     * The payment-status pill for an invoice: carried (rolled into another invoice), paid (status paid, or nothing
     * left owing), unpaid (the whole amount owing) or partially paid (some of it owing).
     *
     * @param array<string, mixed> $detail the invoice's search_index Detail (amount, balance)
     * @return array{label: string, style: string}
     */
    public static function invoicePill(string $status, array $detail): array {

        if ($status == InvoiceStatus::Carried) {
            return ['label' => 'Carried', 'style' => 'carried'];
        }

        // compared in cents, so 25.00 and '25.0000' agree
        $balance = (int)round(floatval($detail['balance'] ?? 0) * 100);
        $amount = (int)round(floatval($detail['amount'] ?? 0) * 100);

        if ($status == InvoiceStatus::Paid || $balance == 0) {
            return ['label' => 'Paid', 'style' => 'paid'];
        }

        if ($balance == $amount) {
            return ['label' => 'Unpaid', 'style' => 'unpaid'];
        }

        return ['label' => 'Partially Paid', 'style' => 'partial'];
    }

    /** About 140 characters of note text around the first word matched. */
    protected function snippet(string $text): string {

        $len = 140;
        if (mb_strlen($text) <= $len) {
            return $text;
        }

        $pos = false;
        foreach ($this->tokens as $tok) {
            $p = mb_stripos($text, $tok);
            if ($p !== false && ($pos === false || $p < $pos)) {
                $pos = $p;
            }
        }

        $start = $pos === false ? 0 : max(0, $pos - 50);
        $snip = mb_substr($text, $start, $len);

        return ($start > 0 ? '…' : '') . trim($snip) . ($start + $len < mb_strlen($text) ? '…' : '');
    }

    /** @param array<string, mixed> $r */
    protected function url(array $r): string {

        if ($this->site == self::SITE_ADMIN) {
            // admin: everything opens on NameEdit; a note on its Notes tab, paged to the note (nameEd.js, notesViewer.js)
            if ($r['Entity_Type'] == 'note') {
                return 'NameEdit.php?' . http_build_query(['id' => intval($r['Link_Id']), 'note' => intval($r['Entity_Id']), 'noteIn' => 'member']);
            }
            return 'NameEdit.php?id=' . intval($r['Entity_Id']);
        }

        $id = intval($r['Entity_Id']);
        $idName = intval($r['idName']);
        $idPsg = intval($r['idPsg']);
        $linkId = intval($r['Link_Id']);

        $guest = fn(array $extra = []) => $idName > 0
            ? 'GuestEdit.php?' . http_build_query(array_merge(['id' => $idName], $idPsg > 0 ? ['psg' => $idPsg] : [], $extra))
            : '';

        switch ($r['Entity_Type']) {
            case 'person':
                return 'GuestEdit.php?id=' . $id;
            case 'psg':
                return $guest(['tab' => self::PSG_TAB]);
            case 'resv':
                return 'Reserve.php?rid=' . $id;
            case 'visit':
                return $guest(['vid' => $id, 'span' => $linkId]);
            case 'hstay':
                return $guest(['hsid' => $id]);
            case 'invoice':
                $detail = json_decode($r['Detail'] ?? '', true);
                return 'ShowInvoice.php?invnum=' . urlencode((string)($detail['invoiceNumber'] ?? ''));
            case 'note':
                // to what the note is attached, with note/noteIn for the notes viewer there to page to it and
                // highlight it (notesViewer.js)
                $note = fn(string $viewer) => ['note' => $id, 'noteIn' => $viewer];

                switch ($r['Link_Type']) {
                    case 'reservation':
                        // checked in: the latest visit, whose dialog lists the reservation's notes
                        if (!empty($r['Note_Visit'])) {
                            [$idVisit, $span, $idPrimary] = array_map('intval', explode(',', $r['Note_Visit']) + [0, 0, 0]);
                            return 'GuestEdit.php?' . http_build_query(['id' => $idPrimary > 0 ? $idPrimary : $idName]
                                + ($idPsg > 0 ? ['psg' => $idPsg] : []) + ['vid' => $idVisit, 'span' => $span] + $note('visit'));
                        }
                        return 'Reserve.php?' . http_build_query(['rid' => $linkId] + $note('reservation'));
                    case 'staff':
                        return 'register.php?' . http_build_query(['tab' => 'staffnotes'] + $note('staff'));
                    case 'room':
                        return 'RoomStatus.php';
                    case 'member':
                        return 'GuestEdit.php?id=' . $linkId;
                    case 'psg':
                        return $guest(['tab' => self::PSG_TAB] + $note('psg'));
                    default:
                        return $guest(['tab' => self::PSG_TAB]);
                }
        }

        return '';
    }

    protected static function decode(?string $s): string {
        return html_entity_decode((string)$s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    protected static function compact(string $s): string {
        return mb_strtolower(preg_replace('/[\p{P}\p{S}\s]+/u', '', self::decode($s)));
    }
}
