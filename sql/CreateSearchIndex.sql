-- @author    Will Ireland <wireland@nonprofitsoftwarecorp.org>
-- @copyright 2026 <nonprofitsoftwarecorp.org>
-- @license   MIT
-- @link      https://github.com/NPSC/HHK
--
-- Global search index (house-side header search).
--
-- One denormalized row per searchable record in `search_index`, with a FULLTEXT index on Search_Text, kept current by
-- triggers on the source tables. Loaded like CreateAllRoutines.sql (statements split on the dash-dash-semicolon marker), but as its
-- own step, so a host that refuses CREATE TRIGGER/FUNCTION (binary logging without log_bin_trust_function_creators)
-- only loses search, not every routine that would have followed it.
--
-- Builders:  si_person (individuals and organizations), si_psg, si_resv, si_visit, si_invoice, si_hstay, si_payment (pId, pName), si_note (pId)
--            pId = the record's own id, pName = only records shown under that person (search_index.idName);
--            (NULL, NULL) rebuilds the whole type. Each one deletes its rows, then re-inserts whatever still qualifies.
-- Rebuild:   si_rebuild_all(); si_backfill(version) rebuilds once per index version (bump it at the bottom of this
--            file whenever what gets indexed changes, so existing sites re-index on their next update)
--
-- Triggers swallow errors (CONTINUE HANDLER) so a search-index problem can never block a guest/visit/invoice save; the
-- nightly rebuild repairs anything missed. The builders themselves do raise errors, so a rebuild surfaces them.


-- --------------------------------------------------------
--
-- Table `search_index`. Stopwords are turned off while the FULLTEXT index is created (the setting is captured at
-- index creation), otherwise InnoDB's default list drops real search terms such as "will" or "com".
--
SET SESSION innodb_ft_enable_stopword = OFF; -- ;

CREATE TABLE IF NOT EXISTS `search_index` (
    `Entity_Type` VARCHAR(12) NOT NULL,
    `Entity_Id` INT NOT NULL,
    `idName` INT NOT NULL DEFAULT 0,
    `idPsg` INT NOT NULL DEFAULT 0,
    `Link_Type` VARCHAR(20) NOT NULL DEFAULT '',
    `Link_Id` INT NOT NULL DEFAULT 0,
    `Title` VARCHAR(255) NOT NULL DEFAULT '',
    `Subtitle` VARCHAR(255) NOT NULL DEFAULT '',
    `Status` VARCHAR(15) NOT NULL DEFAULT '',
    `Sort_Date` DATETIME NULL,   -- when the record last changed (Last_Updated, else when it was made); results sort on it
    `Detail` MEDIUMTEXT NULL,
    `Search_Text` MEDIUMTEXT NOT NULL,
    `Updated` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`Entity_Type`, `Entity_Id`),
    INDEX `idx_si_name` (`idName`),
    FULLTEXT INDEX `ft_search_text` (`Search_Text`)
) ENGINE = InnoDB; -- ;

-- a date before index version 6; now a date and time, so edits on the same day still sort
ALTER TABLE `search_index` MODIFY COLUMN `Sort_Date` DATETIME NULL; -- ;

SET SESSION innodb_ft_enable_stopword = ON; -- ;


-- --------------------------------------------------------
--
-- Text helpers
--
DROP function IF EXISTS `si_cmp`; -- ;

CREATE FUNCTION `si_cmp`(s VARCHAR(1000)) RETURNS VARCHAR(1000) CHARSET utf8mb4
    DETERMINISTIC NO SQL
BEGIN
    -- 'Smith-Jones' -> 'SmithJones', 'AB-123' -> 'AB123', 'jo.doe@x.org' -> 'jodoexorg', 'O&#39;Brien' -> 'OBrien'
    RETURN REGEXP_REPLACE(REGEXP_REPLACE(IFNULL(s, ''), '&#?[a-zA-Z0-9]+;', ''), '[[:punct:][:space:]]+', '');
END -- ;

DROP function IF EXISTS `si_w`; -- ;

CREATE FUNCTION `si_w`(s VARCHAR(1000)) RETURNS VARCHAR(2001) CHARSET utf8mb4
    DETERMINISTIC NO SQL
BEGIN
    -- the value itself (the FULLTEXT parser splits it on punctuation) plus its compact form when that differs, so
    -- both 'smith jones' and 'smithjones' / 'ab 123' and 'ab123' match. Stored html entities ('O&#39;Brien') are
    -- dropped first so they don't leave stray '39' tokens behind.
    IF s IS NULL OR s = '' THEN
        RETURN NULL;
    END IF;
    IF s REGEXP '[[:punct:]]' THEN
        RETURN CONCAT(REGEXP_REPLACE(s, '&#?[a-zA-Z0-9]+;', ' '), ' ', si_cmp(s));
    END IF;
    RETURN s;
END -- ;

DROP function IF EXISTS `si_phone`; -- ;

CREATE FUNCTION `si_phone`(p VARCHAR(45)) RETURNS VARCHAR(100) CHARSET utf8mb4
    DETERMINISTIC NO SQL
BEGIN
    -- all digits, without a leading US 1, last 7 and last 4: '(555) 123-4567' -> '5551234567 1234567 4567'
    DECLARE d VARCHAR(45);
    SET d = REGEXP_REPLACE(IFNULL(p, ''), '[^0-9]', '');
    IF d = '' THEN
        RETURN NULL;
    END IF;
    RETURN CONCAT_WS(' ', d,
        IF(LENGTH(d) = 11 AND LEFT(d, 1) = '1', SUBSTRING(d, 2), NULL),
        IF(LENGTH(d) > 7, RIGHT(d, 7), NULL),
        IF(LENGTH(d) > 4, RIGHT(d, 4), NULL));
END -- ;

DROP function IF EXISTS `si_dt`; -- ;

CREATE FUNCTION `si_dt`(d DATETIME) RETURNS VARCHAR(20) CHARSET utf8mb4
    DETERMINISTIC NO SQL
BEGIN
    -- '2026-11-12' -> '20261112 11122026' (searched as typed '11/12/2026' -> '11122026')
    IF d IS NULL THEN
        RETURN NULL;
    END IF;
    RETURN CONCAT(DATE_FORMAT(d, '%Y%m%d'), ' ', DATE_FORMAT(d, '%m%d%Y'));
END -- ;

DROP function IF EXISTS `si_strip`; -- ;

CREATE FUNCTION `si_strip`(t MEDIUMTEXT) RETURNS MEDIUMTEXT CHARSET utf8mb4
    DETERMINISTIC NO SQL
BEGIN
    -- note text without markup or html entities, whitespace collapsed
    RETURN TRIM(REGEXP_REPLACE(REGEXP_REPLACE(IFNULL(t, ''), '<[^>]*>|&[#a-zA-Z0-9]+;', ' '), '[[:space:]]+', ' '));
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_person`: guests, patients and other members (filtered to guest/patient at query time)
--
DROP procedure IF EXISTS `si_person`; -- ;

CREATE PROCEDURE `si_person`(IN pId INT, IN pName INT)
BEGIN
    -- individuals ('person') and organizations ('org', admin search only) from the same name records
    DELETE FROM `search_index` WHERE `Entity_Type` IN ('person', 'org') AND (pId IS NULL OR `Entity_Id` = pId) AND (pName IS NULL OR `idName` = pName);

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        IF(n.Record_Company = 1, 'org', 'person'), n.idName, n.idName, 0,
        LEFT(IF(n.Record_Company = 1 OR TRIM(CONCAT(n.Name_First, n.Name_Last)) = '', n.Company,
            CONCAT_WS(' ', NULLIF(n.Name_First, ''), IF(n.Name_Nickname <> '', CONCAT('(', n.Name_Nickname, ')'), NULL), NULLIF(n.Name_Last, ''))), 255),
        '',
        n.Member_Status,
        IFNULL(n.Last_Updated, n.`Timestamp`),
        JSON_OBJECT(
            'phone', (SELECT np.Phone_Num FROM name_phone np WHERE np.idName = n.idName AND np.Phone_Code = n.Preferred_Phone LIMIT 1),
            'phones', (SELECT GROUP_CONCAT(np.Phone_Num SEPARATOR '|') FROM name_phone np WHERE np.idName = n.idName AND np.Phone_Num <> ''),
            'emails', (SELECT GROUP_CONCAT(ne.Email SEPARATOR '|') FROM name_email ne WHERE ne.idName = n.idName AND ne.Email <> ''),
            'mrns', (SELECT GROUP_CONCAT(DISTINCT hs.MRN SEPARATOR '|') FROM hospital_stay hs WHERE hs.idPatient = n.idName AND hs.MRN <> ''),
            'city', (SELECT na.City FROM name_address na WHERE na.idName = n.idName AND na.Purpose = n.Preferred_Mail_Address LIMIT 1),
            'state', (SELECT na.State_Province FROM name_address na WHERE na.idName = n.idName AND na.Purpose = n.Preferred_Mail_Address LIMIT 1),
            'birth', DATE_FORMAT(n.BirthDate, '%m/%d/%Y'),
            'extId', NULLIF(n.External_Id, ''),
            'idName', n.idName
        ),
        CONCAT_WS(' ',
            si_w(n.Name_First), si_w(n.Name_Last), si_w(n.Name_Middle), si_w(n.Name_Nickname), si_w(n.Name_Previous),
            n.idName, si_w(n.Company), si_w(n.External_Id), si_dt(n.BirthDate),
            (SELECT GROUP_CONCAT(si_phone(np.Phone_Num) SEPARATOR ' ') FROM name_phone np WHERE np.idName = n.idName),
            (SELECT GROUP_CONCAT(si_w(ne.Email) SEPARATOR ' ') FROM name_email ne WHERE ne.idName = n.idName),
            (SELECT GROUP_CONCAT(si_w(hs.MRN) SEPARATOR ' ') FROM hospital_stay hs WHERE hs.idPatient = n.idName),
            (SELECT GROUP_CONCAT(CONCAT_WS(' ', na.Address_1, na.City, na.State_Province, si_w(na.Postal_Code)) SEPARATOR ' ')
                FROM name_address na WHERE na.idName = n.idName)
        )
    FROM `name` n
    WHERE n.idName > 0 AND (n.Record_Member = 1 OR n.Record_Company = 1) AND n.Member_Status NOT IN ('u', 'TBD')
        AND (pId IS NULL OR n.idName = pId) AND (pName IS NULL OR n.idName = pName);
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_psg`
--
DROP procedure IF EXISTS `si_psg`; -- ;

CREATE PROCEDURE `si_psg`(IN pId INT, IN pName INT)
BEGIN
    DELETE FROM `search_index` WHERE `Entity_Type` = 'psg' AND (pId IS NULL OR `Entity_Id` = pId) AND (pName IS NULL OR `idName` = pName);

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        'psg', p.idPsg, p.idPatient, p.idPsg,
        LEFT(CONCAT('PSG #', p.idPsg, ' - ', CONCAT_WS(' ', NULLIF(pt.Name_First, ''), NULLIF(pt.Name_Last, ''))), 255),
        LEFT(IFNULL((SELECT GROUP_CONCAT(CONCAT_WS(' ', m.Name_First, m.Name_Last) ORDER BY m.Name_Last SEPARATOR ', ')
            FROM name_guest ng JOIN `name` m ON m.idName = ng.idName WHERE ng.idPsg = p.idPsg AND ng.idName <> p.idPatient), ''), 255),
        p.`Status`,
        IFNULL(p.Last_Updated, p.`Timestamp`),
        NULL,
        CONCAT_WS(' ',
            p.idPsg, si_w(p.Title),
            si_w(pt.Name_First), si_w(pt.Name_Last), si_w(pt.Name_Nickname),
            (SELECT GROUP_CONCAT(CONCAT_WS(' ', si_w(m.Name_First), si_w(m.Name_Last), si_w(m.Name_Nickname)) SEPARATOR ' ')
                FROM name_guest ng JOIN `name` m ON m.idName = ng.idName WHERE ng.idPsg = p.idPsg),
            (SELECT GROUP_CONCAT(si_w(hs.MRN) SEPARATOR ' ') FROM hospital_stay hs WHERE hs.idPsg = p.idPsg)
        )
    FROM psg p
        LEFT JOIN `name` pt ON pt.idName = p.idPatient
    WHERE (pId IS NULL OR p.idPsg = pId) AND (pName IS NULL OR p.idPatient = pName);
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_resv`
--
DROP procedure IF EXISTS `si_resv`; -- ;

CREATE PROCEDURE `si_resv`(IN pId INT, IN pName INT)
BEGIN
    DELETE FROM `search_index` WHERE `Entity_Type` = 'resv' AND (pId IS NULL OR `Entity_Id` = pId) AND (pName IS NULL OR `idName` = pName);

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        'resv', r.idReservation, r.idGuest, IFNULL(rg.idPsg, 0),
        LEFT(CONCAT('Reservation #', r.idReservation, ' - ', CONCAT_WS(' ', NULLIF(g.Name_First, ''), NULLIF(g.Name_Last, ''))), 255),
        LEFT(CONCAT_WS(', ', NULLIF(rs.Title, ''),
            CONCAT(DATE_FORMAT(IFNULL(r.Actual_Arrival, r.Expected_Arrival), '%c/%e/%Y'), ' - ', IFNULL(DATE_FORMAT(IFNULL(r.Actual_Departure, r.Expected_Departure), '%c/%e/%Y'), '')),
            ls.Title), 255),
        r.`Status`,
        IFNULL(r.Last_Updated, r.`Timestamp`),
        NULL,
        CONCAT_WS(' ',
            r.idReservation,
            si_w(g.Name_First), si_w(g.Name_Last), si_w(g.Name_Nickname),
            si_w(pt.Name_First), si_w(pt.Name_Last),
            (SELECT GROUP_CONCAT(CONCAT_WS(' ', si_w(m.Name_First), si_w(m.Name_Last)) SEPARATOR ' ')
                FROM reservation_guest rgu JOIN `name` m ON m.idName = rgu.idGuest WHERE rgu.idReservation = r.idReservation),
            si_w(rs.Title), si_w(h.Title), si_w(hs.MRN),
            si_dt(IFNULL(r.Actual_Arrival, r.Expected_Arrival)), si_dt(IFNULL(r.Actual_Departure, r.Expected_Departure))
        )
    FROM reservation r
        LEFT JOIN `name` g ON g.idName = r.idGuest
        LEFT JOIN registration rg ON rg.idRegistration = r.idRegistration
        LEFT JOIN hospital_stay hs ON hs.idHospital_stay = r.idHospital_Stay
        LEFT JOIN `name` pt ON pt.idName = hs.idPatient
        LEFT JOIN hospital h ON h.idHospital = hs.idHospital
        LEFT JOIN resource rs ON rs.idResource = r.idResource
        LEFT JOIN lookups ls ON ls.Category = 'ReservStatus' AND ls.Code = r.`Status`
    WHERE (pId IS NULL OR r.idReservation = pId) AND (pName IS NULL OR r.idGuest = pName);
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_visit`: one row per visit, described by its latest span (spans are room/rate changes). Link_Id holds
-- that span for the visit dialog.
--
DROP procedure IF EXISTS `si_visit`; -- ;

CREATE PROCEDURE `si_visit`(IN pId INT, IN pName INT)
BEGIN
    DELETE FROM `search_index` WHERE `Entity_Type` = 'visit' AND (pId IS NULL OR `Entity_Id` = pId) AND (pName IS NULL OR `idName` = pName);

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Link_Id`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        'visit', v.idVisit, v.idPrimaryGuest, IFNULL(rg.idPsg, 0), v.Span,
        -- visit-span, as the visit viewer titles it ('Visit #10-1')
        LEFT(CONCAT('Visit #', v.idVisit, '-', v.Span, ' - ', CONCAT_WS(' ', NULLIF(g.Name_First, ''), NULLIF(g.Name_Last, ''))), 255),
        LEFT(CONCAT_WS(', ', NULLIF(rs.Title, ''),
            CONCAT(DATE_FORMAT(v.Arrival_Date, '%c/%e/%Y'), ' - ', IFNULL(DATE_FORMAT(IFNULL(v.Actual_Departure, v.Expected_Departure), '%c/%e/%Y'), '')),
            vs.Description), 255),
        v.`Status`,
        IFNULL(v.Last_Updated, v.`Timestamp`),
        NULL,
        CONCAT_WS(' ',
            -- the reservation number too: a checked-in reservation is only listed as its visit
            v.idVisit, si_w(CONCAT(v.idVisit, '-', v.Span)), NULLIF(v.idReservation, 0),
            si_w(g.Name_First), si_w(g.Name_Last), si_w(g.Name_Nickname),
            si_w(pt.Name_First), si_w(pt.Name_Last),
            (SELECT GROUP_CONCAT(DISTINCT r2.Title SEPARATOR ' ') FROM visit v2 JOIN resource r2 ON r2.idResource = v2.idResource WHERE v2.idVisit = v.idVisit),
            si_w(h.Title), si_w(hs.MRN),
            si_dt(v.Arrival_Date), si_dt(IFNULL(v.Actual_Departure, v.Expected_Departure))
        )
    FROM visit v
        LEFT JOIN `name` g ON g.idName = v.idPrimaryGuest
        LEFT JOIN registration rg ON rg.idRegistration = v.idRegistration
        LEFT JOIN hospital_stay hs ON hs.idHospital_stay = v.idHospital_stay
        LEFT JOIN `name` pt ON pt.idName = hs.idPatient
        LEFT JOIN hospital h ON h.idHospital = hs.idHospital
        LEFT JOIN resource rs ON rs.idResource = v.idResource
        LEFT JOIN gen_lookups vs ON vs.Table_Name = 'Visit_Status' AND vs.Code = v.`Status`
    WHERE v.Span = (SELECT MAX(v3.Span) FROM visit v3 WHERE v3.idVisit = v.idVisit)
        AND (pId IS NULL OR v.idVisit = pId) AND (pName IS NULL OR v.idPrimaryGuest = pName);
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_invoice`: deleted invoices are not indexed. Link_Id holds the visit (Order_Number).
--
DROP procedure IF EXISTS `si_invoice`; -- ;

CREATE PROCEDURE `si_invoice`(IN pId INT, IN pName INT)
BEGIN
    -- pName: invoices billed to that person, and those for visits where they're the primary guest (their name is in
    -- the search text either way, so a rename reaches both)
    DELETE FROM `search_index` WHERE `Entity_Type` = 'invoice' AND (pId IS NULL OR `Entity_Id` = pId)
        AND (pName IS NULL OR `idName` = pName OR `Entity_Id` IN (SELECT iv.idInvoice FROM invoice iv
            JOIN visit vv ON vv.idVisit = iv.Order_Number AND vv.Span = iv.Suborder_Number WHERE vv.idPrimaryGuest = pName));

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Link_Id`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        'invoice', i.idInvoice, i.Sold_To_Id, 0, i.Order_Number,
        LEFT(CONCAT('Invoice ', i.Invoice_Number, ' - ',
            IF(n.Record_Company = 1 AND n.Company <> '', n.Company, CONCAT_WS(' ', NULLIF(n.Name_First, ''), NULLIF(n.Name_Last, '')))), 255),
        LEFT(CONCAT_WS(', ', DATE_FORMAT(i.Invoice_Date, '%c/%e/%Y'), CONCAT('$', FORMAT(i.Amount, 2)),
            IF(i.Balance <> 0, CONCAT('balance $', FORMAT(i.Balance, 2)), NULL),
            -- billed to someone else (a company, an agent) for a guest's visit: whose visit it was
            IF(vg.idName IS NOT NULL AND vg.idName <> i.Sold_To_Id,
                CONCAT('for ', CONCAT_WS(' ', NULLIF(vg.Name_First, ''), NULLIF(vg.Name_Last, ''))), NULL)), 255),
        i.`Status`,
        IFNULL(i.Last_Updated, i.`Timestamp`),
        -- amount and balance give the paid / partially paid / unpaid pill (GlobalSearch::invoicePill)
        JSON_OBJECT('invoiceNumber', i.Invoice_Number, 'amount', i.Amount, 'balance', i.Balance),
        CONCAT_WS(' ',
            si_w(i.Invoice_Number),
            si_w(n.Name_First), si_w(n.Name_Last), si_w(n.Company),
            -- the visit's guest and patient too, so a visit's invoices are found by their names whoever was billed
            si_w(vg.Name_First), si_w(vg.Name_Last), si_w(vg.Name_Nickname),
            si_w(vp.Name_First), si_w(vp.Name_Last),
            si_w(CAST(i.Amount AS CHAR)), si_w(i.Description)
        )
    FROM invoice i
        LEFT JOIN `name` n ON n.idName = i.Sold_To_Id
        -- a visit's invoices: Order_Number is the visit, Suborder_Number its span
        LEFT JOIN visit v ON i.Order_Number > 0 AND v.idVisit = i.Order_Number AND v.Span = i.Suborder_Number
        LEFT JOIN `name` vg ON vg.idName = v.idPrimaryGuest
        LEFT JOIN hospital_stay vhs ON vhs.idHospital_stay = v.idHospital_stay
        LEFT JOIN `name` vp ON vp.idName = vhs.idPatient
    WHERE i.Deleted = 0
        AND (pId IS NULL OR i.idInvoice = pId) AND (pName IS NULL OR i.Sold_To_Id = pName OR v.idPrimaryGuest = pName);
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_hstay`
--
DROP procedure IF EXISTS `si_hstay`; -- ;

CREATE PROCEDURE `si_hstay`(IN pId INT, IN pName INT)
BEGIN
    DELETE FROM `search_index` WHERE `Entity_Type` = 'hstay' AND (pId IS NULL OR `Entity_Id` = pId) AND (pName IS NULL OR `idName` = pName);

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        'hstay', hs.idHospital_stay, hs.idPatient, hs.idPsg,
        LEFT(CONCAT_WS(' @ ', CONCAT_WS(' ', NULLIF(pt.Name_First, ''), NULLIF(pt.Name_Last, '')), NULLIF(h.Title, '')), 255),
        LEFT(CONCAT_WS(', ', IF(hs.MRN <> '', CONCAT('MRN ', hs.MRN), NULL),
            IF(hs.Arrival_Date IS NULL, NULL,
                CONCAT(DATE_FORMAT(hs.Arrival_Date, '%c/%e/%Y'), ' - ', IFNULL(DATE_FORMAT(IFNULL(hs.Actual_Departure, hs.Expected_Departure), '%c/%e/%Y'), ''))),
            dg.Description), 255),
        hs.`Status`,
        IFNULL(hs.Last_Updated, hs.`Timestamp`),
        JSON_OBJECT('mrns', NULLIF(hs.MRN, '')),
        CONCAT_WS(' ',
            si_w(hs.MRN),
            si_w(pt.Name_First), si_w(pt.Name_Last), si_w(pt.Name_Nickname),
            si_w(h.Title), si_w(a.Title), dg.Description, si_w(hs.Diagnosis2), si_w(hs.Doctor), si_w(hs.Room),
            si_dt(hs.Arrival_Date), si_dt(IFNULL(hs.Actual_Departure, hs.Expected_Departure))
        )
    FROM hospital_stay hs
        LEFT JOIN `name` pt ON pt.idName = hs.idPatient
        LEFT JOIN hospital h ON h.idHospital = hs.idHospital
        LEFT JOIN hospital a ON a.idHospital = hs.idAssociation
        LEFT JOIN gen_lookups dg ON dg.Table_Name = 'Diagnosis' AND dg.Code = hs.Diagnosis
    WHERE (pId IS NULL OR hs.idHospital_stay = pId) AND (pName IS NULL OR hs.idPatient = pName);
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_payment`: payments and refunds, not declined ones. Searchable by number, payor, amount, date, method,
-- check number, card last four, cardholder, external id and the invoices paid.
--
DROP procedure IF EXISTS `si_payment`; -- ;

CREATE PROCEDURE `si_payment`(IN pId INT, IN pName INT)
BEGIN
    DELETE FROM `search_index` WHERE `Entity_Type` = 'payment' AND (pId IS NULL OR `Entity_Id` = pId) AND (pName IS NULL OR `idName` = pName);

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        'payment', p.idPayment, p.idPayor, 0,
        LEFT(CONCAT(IF(p.Is_Refund = 1, 'Refund $', 'Payment $'), FORMAT(p.Amount, 2), ' - ',
            IF(n.Record_Company = 1 AND n.Company <> '', n.Company, CONCAT_WS(' ', NULLIF(n.Name_First, ''), NULLIF(n.Name_Last, '')))), 255),
        LEFT(CONCAT_WS(', ', DATE_FORMAT(p.Payment_Date, '%c/%e/%Y'),
            CONCAT_WS(' ', pm.Method_Name, IF(IFNULL(ck.Check_Number, '') <> '', CONCAT('#', ck.Check_Number), NULL),
                NULLIF(pa.Card_Type, ''), NULLIF(RIGHT(REGEXP_REPLACE(IFNULL(pa.Acct_Number, ''), '[^0-9]', ''), 4), '')),
            ps.Description,
            (SELECT CONCAT('Invoice ', GROUP_CONCAT(i.Invoice_Number SEPARATOR ', '))
                FROM payment_invoice pin JOIN invoice i ON i.idInvoice = pin.Invoice_Id WHERE pin.Payment_Id = p.idPayment)), 255),
        p.Status_Code,
        IFNULL(p.Last_Updated, p.`Timestamp`),
        NULL,
        CONCAT_WS(' ',
            p.idPayment,
            si_w(n.Name_First), si_w(n.Name_Last), si_w(n.Company),
            si_w(CAST(p.Amount AS CHAR)), si_dt(p.Payment_Date), pm.Method_Name,
            si_w(ck.Check_Number), NULLIF(REGEXP_REPLACE(IFNULL(pa.Acct_Number, ''), '[^0-9]', ''), ''),
            si_w(pa.Cardholder_Name), pa.Card_Type, si_w(p.External_Id),
            (SELECT GROUP_CONCAT(si_w(i.Invoice_Number) SEPARATOR ' ')
                FROM payment_invoice pin JOIN invoice i ON i.idInvoice = pin.Invoice_Id WHERE pin.Payment_Id = p.idPayment)
        )
    FROM payment p
        LEFT JOIN `name` n ON n.idName = p.idPayor
        LEFT JOIN payment_method pm ON pm.idPayment_method = p.idPayment_Method
        LEFT JOIN payment_info_check ck ON ck.idpayment_info_Check = (SELECT MAX(c2.idpayment_info_Check) FROM payment_info_check c2 WHERE c2.idPayment = p.idPayment)
        LEFT JOIN payment_auth pa ON pa.idPayment_auth = (SELECT MAX(a2.idPayment_auth) FROM payment_auth a2 WHERE a2.idPayment = p.idPayment)
        LEFT JOIN gen_lookups ps ON ps.Table_Name = 'Payment_Status' AND ps.Code = p.Status_Code
    WHERE p.Status_Code <> 'd'
        AND (pId IS NULL OR p.idPayment = pId) AND (pName IS NULL OR p.idPayor = pName);
END -- ;


-- --------------------------------------------------------
--
-- Procedure `si_note`: active notes, described by their first link (Link_Type/Link_Id from link_note). idName/idPsg
-- point at the guest page the note belongs to, when there is one.
--
DROP procedure IF EXISTS `si_note`; -- ;

CREATE PROCEDURE `si_note`(IN pId INT)
BEGIN
    DELETE FROM `search_index` WHERE `Entity_Type` = 'note' AND (pId IS NULL OR `Entity_Id` = pId);

    INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `idName`, `idPsg`, `Link_Type`, `Link_Id`, `Title`, `Subtitle`, `Status`, `Sort_Date`, `Detail`, `Search_Text`)
    SELECT
        'note', x.idNote, x.idName, x.idPsg, x.linkType, x.idLink,
        LEFT(IF(IFNULL(x.Title, '') <> '', x.Title, x.txt), 255),
        LEFT(CONCAT_WS(', ', NULLIF(CONCAT_WS(' ', NULLIF(nn.Name_First, ''), NULLIF(nn.Name_Last, '')), ''), NULLIF(x.User_Name, ''),
            DATE_FORMAT(x.`Timestamp`, '%c/%e/%Y')), 255),
        x.`Status`,
        IFNULL(x.Last_Updated, x.`Timestamp`),
        JSON_OBJECT('text', LEFT(x.txt, 4000)),
        CONCAT_WS(' ', x.Title, x.txt, si_w(nn.Name_First), si_w(nn.Name_Last))
    FROM (
        SELECT nt.idNote, nt.Title, nt.User_Name, nt.`Status`, nt.`Timestamp`, nt.Last_Updated, si_strip(nt.Note_Text) AS txt,
            IFNULL(ln.linkType, '') AS linkType, IFNULL(ln.idLink, 0) AS idLink,
            CASE ln.linkType
                WHEN 'reservation' THEN IFNULL(r.idGuest, 0)
                WHEN 'visit' THEN IFNULL(v.idPrimaryGuest, 0)
                WHEN 'psg' THEN IFNULL(p.idPatient, 0)
                WHEN 'member' THEN ln.idLink
                ELSE 0 END AS idName,
            CASE ln.linkType
                WHEN 'reservation' THEN IFNULL(rrg.idPsg, 0)
                WHEN 'visit' THEN IFNULL(vrg.idPsg, 0)
                WHEN 'psg' THEN ln.idLink
                ELSE 0 END AS idPsg
        FROM note nt
            LEFT JOIN link_note ln ON ln.id = (SELECT MIN(l2.id) FROM link_note l2 WHERE l2.idNote = nt.idNote)
            LEFT JOIN reservation r ON ln.linkType = 'reservation' AND r.idReservation = ln.idLink
            LEFT JOIN registration rrg ON rrg.idRegistration = r.idRegistration
            LEFT JOIN visit v ON ln.linkType = 'visit' AND v.idVisit = ln.idLink AND v.Span = 0
            LEFT JOIN registration vrg ON vrg.idRegistration = v.idRegistration
            LEFT JOIN psg p ON ln.linkType = 'psg' AND p.idPsg = ln.idLink
        WHERE nt.`Status` = 'a' AND (pId IS NULL OR nt.idNote = pId)
    ) x
        LEFT JOIN `name` nn ON nn.idName = x.idName AND x.idName > 0;
END -- ;


-- --------------------------------------------------------
--
-- Rebuild procedures
--
DROP procedure IF EXISTS `si_rebuild_all`; -- ;

CREATE PROCEDURE `si_rebuild_all`()
BEGIN
    DECLARE ver INT DEFAULT 0;

    -- keep the index version marker (see si_backfill) across the rebuild
    SELECT IFNULL(MAX(`Entity_Id`), 0) INTO ver FROM `search_index` WHERE `Entity_Type` = '_version';

    -- TRUNCATE also clears the deleted-document backlog the FULLTEXT index builds up from trigger churn. It recreates
    -- the FULLTEXT index, which takes the session's stopword setting, so turn stopwords off for it as the table's
    -- creation does (otherwise words like "will" or "com" stop matching after the first rebuild)
    SET @si_stopword = @@SESSION.innodb_ft_enable_stopword;
    SET SESSION innodb_ft_enable_stopword = OFF;
    TRUNCATE TABLE `search_index`;
    SET SESSION innodb_ft_enable_stopword = @si_stopword;

    IF ver > 0 THEN
        INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `Search_Text`) VALUES ('_version', ver, '');
    END IF;

    CALL si_person(NULL, NULL);
    CALL si_psg(NULL, NULL);
    CALL si_resv(NULL, NULL);
    CALL si_visit(NULL, NULL);
    CALL si_invoice(NULL, NULL);
    CALL si_hstay(NULL, NULL);
    CALL si_payment(NULL, NULL);
    CALL si_note(NULL);
END -- ;

DROP procedure IF EXISTS `si_rebuild_if_empty`; -- ;
DROP procedure IF EXISTS `si_backfill`; -- ;

CREATE PROCEDURE `si_backfill`(IN ver INT)
BEGIN
    -- Rebuilds once whenever this file's index version (the CALL at the bottom) is newer than the site's index: on
    -- the first load, and after a change to what gets indexed. The version is a row of its own ('_version'), which
    -- searches never return since they ask for real entity types only.
    IF NOT EXISTS (SELECT 1 FROM `search_index` WHERE `Entity_Type` = '_version' AND `Entity_Id` >= ver) THEN
        DELETE FROM `search_index` WHERE `Entity_Type` = '_version';
        INSERT INTO `search_index` (`Entity_Type`, `Entity_Id`, `Search_Text`) VALUES ('_version', ver, '');
        CALL si_rebuild_all();
    END IF;
END -- ;


-- --------------------------------------------------------
--
-- Triggers. Each body swallows errors so indexing can never fail the write that fired it.
--

-- name: the person row; when the name itself changes, the other rows that display it too
DROP TRIGGER IF EXISTS `si_name_ai`; -- ;
CREATE TRIGGER `si_name_ai` AFTER INSERT ON `name` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_au`; -- ;
CREATE TRIGGER `si_name_au` AFTER UPDATE ON `name` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
    IF NOT (OLD.Name_First <=> NEW.Name_First) OR NOT (OLD.Name_Last <=> NEW.Name_Last)
        OR NOT (OLD.Name_Nickname <=> NEW.Name_Nickname) OR NOT (OLD.Company <=> NEW.Company) THEN
        CALL si_psg(NULL, NEW.idName);
        CALL si_resv(NULL, NEW.idName);
        CALL si_visit(NULL, NEW.idName);
        CALL si_invoice(NULL, NEW.idName);
        CALL si_hstay(NULL, NEW.idName);
        CALL si_payment(NULL, NEW.idName);
    END IF;
END -- ;

DROP TRIGGER IF EXISTS `si_name_ad`; -- ;
CREATE TRIGGER `si_name_ad` AFTER DELETE ON `name` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(OLD.idName, NULL);
END -- ;

-- phones, emails, addresses: the person row
DROP TRIGGER IF EXISTS `si_name_phone_ai`; -- ;
CREATE TRIGGER `si_name_phone_ai` AFTER INSERT ON `name_phone` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_phone_au`; -- ;
CREATE TRIGGER `si_name_phone_au` AFTER UPDATE ON `name_phone` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_phone_ad`; -- ;
CREATE TRIGGER `si_name_phone_ad` AFTER DELETE ON `name_phone` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(OLD.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_email_ai`; -- ;
CREATE TRIGGER `si_name_email_ai` AFTER INSERT ON `name_email` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_email_au`; -- ;
CREATE TRIGGER `si_name_email_au` AFTER UPDATE ON `name_email` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_email_ad`; -- ;
CREATE TRIGGER `si_name_email_ad` AFTER DELETE ON `name_email` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(OLD.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_address_ai`; -- ;
CREATE TRIGGER `si_name_address_ai` AFTER INSERT ON `name_address` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_address_au`; -- ;
CREATE TRIGGER `si_name_address_au` AFTER UPDATE ON `name_address` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(NEW.idName, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_address_ad`; -- ;
CREATE TRIGGER `si_name_address_ad` AFTER DELETE ON `name_address` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_person(OLD.idName, NULL);
END -- ;

-- psg and its members
DROP TRIGGER IF EXISTS `si_psg_ai`; -- ;
CREATE TRIGGER `si_psg_ai` AFTER INSERT ON `psg` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_psg(NEW.idPsg, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_psg_au`; -- ;
CREATE TRIGGER `si_psg_au` AFTER UPDATE ON `psg` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_psg(NEW.idPsg, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_psg_ad`; -- ;
CREATE TRIGGER `si_psg_ad` AFTER DELETE ON `psg` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_psg(OLD.idPsg, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_guest_ai`; -- ;
CREATE TRIGGER `si_name_guest_ai` AFTER INSERT ON `name_guest` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_psg(NEW.idPsg, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_name_guest_au`; -- ;
CREATE TRIGGER `si_name_guest_au` AFTER UPDATE ON `name_guest` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_psg(NEW.idPsg, NULL);
    IF OLD.idPsg <> NEW.idPsg THEN
        CALL si_psg(OLD.idPsg, NULL);
    END IF;
END -- ;

DROP TRIGGER IF EXISTS `si_name_guest_ad`; -- ;
CREATE TRIGGER `si_name_guest_ad` AFTER DELETE ON `name_guest` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_psg(OLD.idPsg, NULL);
END -- ;

-- reservations and their guests
DROP TRIGGER IF EXISTS `si_reservation_ai`; -- ;
CREATE TRIGGER `si_reservation_ai` AFTER INSERT ON `reservation` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_resv(NEW.idReservation, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_reservation_au`; -- ;
CREATE TRIGGER `si_reservation_au` AFTER UPDATE ON `reservation` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_resv(NEW.idReservation, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_reservation_ad`; -- ;
CREATE TRIGGER `si_reservation_ad` AFTER DELETE ON `reservation` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_resv(OLD.idReservation, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_reservation_guest_ai`; -- ;
CREATE TRIGGER `si_reservation_guest_ai` AFTER INSERT ON `reservation_guest` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_resv(NEW.idReservation, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_reservation_guest_ad`; -- ;
CREATE TRIGGER `si_reservation_guest_ad` AFTER DELETE ON `reservation_guest` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_resv(OLD.idReservation, NULL);
END -- ;

-- visits (any span)
DROP TRIGGER IF EXISTS `si_visit_ai`; -- ;
CREATE TRIGGER `si_visit_ai` AFTER INSERT ON `visit` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_visit(NEW.idVisit, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_visit_au`; -- ;
CREATE TRIGGER `si_visit_au` AFTER UPDATE ON `visit` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_visit(NEW.idVisit, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_visit_ad`; -- ;
CREATE TRIGGER `si_visit_ad` AFTER DELETE ON `visit` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_visit(OLD.idVisit, NULL);
END -- ;

-- invoices
DROP TRIGGER IF EXISTS `si_invoice_ai`; -- ;
CREATE TRIGGER `si_invoice_ai` AFTER INSERT ON `invoice` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_invoice(NEW.idInvoice, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_invoice_au`; -- ;
CREATE TRIGGER `si_invoice_au` AFTER UPDATE ON `invoice` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_invoice(NEW.idInvoice, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_invoice_ad`; -- ;
CREATE TRIGGER `si_invoice_ad` AFTER DELETE ON `invoice` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_invoice(OLD.idInvoice, NULL);
END -- ;

-- hospital stays: the stay, plus the patient and PSG rows that carry its MRN
DROP TRIGGER IF EXISTS `si_hospital_stay_ai`; -- ;
CREATE TRIGGER `si_hospital_stay_ai` AFTER INSERT ON `hospital_stay` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_hstay(NEW.idHospital_stay, NULL);
    CALL si_person(NEW.idPatient, NULL);
    CALL si_psg(NEW.idPsg, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_hospital_stay_au`; -- ;
CREATE TRIGGER `si_hospital_stay_au` AFTER UPDATE ON `hospital_stay` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_hstay(NEW.idHospital_stay, NULL);
    IF NOT (OLD.MRN <=> NEW.MRN) OR OLD.idPatient <> NEW.idPatient OR OLD.idPsg <> NEW.idPsg THEN
        CALL si_person(NEW.idPatient, NULL);
        CALL si_psg(NEW.idPsg, NULL);
        IF OLD.idPatient <> NEW.idPatient THEN
            CALL si_person(OLD.idPatient, NULL);
        END IF;
        IF OLD.idPsg <> NEW.idPsg THEN
            CALL si_psg(OLD.idPsg, NULL);
        END IF;
    END IF;
END -- ;

DROP TRIGGER IF EXISTS `si_hospital_stay_ad`; -- ;
CREATE TRIGGER `si_hospital_stay_ad` AFTER DELETE ON `hospital_stay` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_hstay(OLD.idHospital_stay, NULL);
    CALL si_person(OLD.idPatient, NULL);
    CALL si_psg(OLD.idPsg, NULL);
END -- ;

-- payments, and the check, card and invoice rows saved after them
DROP TRIGGER IF EXISTS `si_payment_ai`; -- ;
CREATE TRIGGER `si_payment_ai` AFTER INSERT ON `payment` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(NEW.idPayment, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_au`; -- ;
CREATE TRIGGER `si_payment_au` AFTER UPDATE ON `payment` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(NEW.idPayment, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_ad`; -- ;
CREATE TRIGGER `si_payment_ad` AFTER DELETE ON `payment` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(OLD.idPayment, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_info_check_ai`; -- ;
CREATE TRIGGER `si_payment_info_check_ai` AFTER INSERT ON `payment_info_check` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(NEW.idPayment, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_info_check_au`; -- ;
CREATE TRIGGER `si_payment_info_check_au` AFTER UPDATE ON `payment_info_check` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(NEW.idPayment, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_auth_ai`; -- ;
CREATE TRIGGER `si_payment_auth_ai` AFTER INSERT ON `payment_auth` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(NEW.idPayment, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_auth_au`; -- ;
CREATE TRIGGER `si_payment_auth_au` AFTER UPDATE ON `payment_auth` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(NEW.idPayment, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_invoice_ai`; -- ;
CREATE TRIGGER `si_payment_invoice_ai` AFTER INSERT ON `payment_invoice` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(NEW.Payment_Id, NULL);
END -- ;

DROP TRIGGER IF EXISTS `si_payment_invoice_ad`; -- ;
CREATE TRIGGER `si_payment_invoice_ad` AFTER DELETE ON `payment_invoice` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_payment(OLD.Payment_Id, NULL);
END -- ;

-- notes and their links
DROP TRIGGER IF EXISTS `si_note_ai`; -- ;
CREATE TRIGGER `si_note_ai` AFTER INSERT ON `note` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_note(NEW.idNote);
END -- ;

DROP TRIGGER IF EXISTS `si_note_au`; -- ;
CREATE TRIGGER `si_note_au` AFTER UPDATE ON `note` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_note(NEW.idNote);
END -- ;

DROP TRIGGER IF EXISTS `si_note_ad`; -- ;
CREATE TRIGGER `si_note_ad` AFTER DELETE ON `note` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_note(OLD.idNote);
END -- ;

DROP TRIGGER IF EXISTS `si_link_note_ai`; -- ;
CREATE TRIGGER `si_link_note_ai` AFTER INSERT ON `link_note` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_note(NEW.idNote);
END -- ;

DROP TRIGGER IF EXISTS `si_link_note_ad`; -- ;
CREATE TRIGGER `si_link_note_ad` AFTER DELETE ON `link_note` FOR EACH ROW
BEGIN
    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION BEGIN END;
    CALL si_note(OLD.idNote);
END -- ;


-- --------------------------------------------------------
--
-- Backfill: the first load, and once more each time this version goes up.
--   1 people, PSGs, reservations, visits, invoices, hospital stays, notes
--   2 payments; person id
--   3 invoice amount and balance (payment status pill)
--   4 reservation number on visits
--   5 visit span in the title (Visit #10-1) and searchable as typed
--   6 Sort_Date is when each record last changed (results are listed newest first)
--   7 a visit's invoices also found by the visit's guest and patient, whoever was billed
--   8 organizations (Entity_Type 'org', for the admin search)
--   9 rebuild with stopwords off (rebuilds before this one recreated the FULLTEXT index with them on)
--
CALL si_backfill(9); -- ;
