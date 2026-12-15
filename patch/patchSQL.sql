INSERT IGNORE INTO `labels` (`Key`,`Value`,`Type`,`Category`, `Description`) VALUES ("RoomPhone","Phone","s","r",'Default: Phone');
INSERT IGNORE INTO `sys_config`(`Key`,`Value`,`Type`,`Category`,`Description`,`Show`) VALUES ("showRoomPhoneRcpt", "false","b","h","Show Room Phone on Receipt","1");

update `sys_config` set `Type` = 'ob' where `Key` = "SMTP_Password";
delete from `sys_config` where `Key` = 'Guest_Register_Email';


update `sys_config` set `Value` = 'true' where `Key` = 'SMTP_Auth_Required';
update `sys_config` set `Value` = 'smtp-relay.gmail.com' where `Key` = 'SMTP_Host';
update `sys_config` set `Value` = '587' where `Key` = 'SMTP_Port';
update `sys_config` set `Value` = 'tls' where `Key` = 'SMTP_Secure';
update `sys_config` set `Value` = 'no_reply@nonprofitsoftwarecorp.org' where `Key` = 'SMTP_Username';

INSERT IGNORE INTO `sys_config`(`Key`,`Value`,`Type`,`Category`,`Description`,`Show`) VALUES ("showCityOnRegister", "false","b","h","Show City and Distance on register tabs","1");

update `gen_lookups` set `Description` = "Log out for inactivity" where `Table_Name` = "Web_User_Actions" and `Code` = "LOI";

INSERT IGNORE INTO `w_groups` (`Group_Code`,`Title`,`Description`,`Default_Access_Level`,`Max_Level`,`Min_Access_Level`,`Cookie_Restricted`,`Password_Policy`)
VALUES
('h','Housekeeping','Housekeeping','','','','\0',''),
('ro','Read Only','Read Only','','','','\0','');

update `page` set `File_Name` = "_GuestReport.php" where `File_Name` = "GuestReport.php";

delete from `page_securitygroup` where `Group_Code` = 'gr';

INSERT IGNORE INTO `page_securitygroup` (`idPage`,`Group_Code`) 
select `idPage`, 'ro' from `page` where `File_Name` in ('ws_admin.php', 'register.php', 'ws_resc.php', 'ws_calendar.php', 'ws_session.php');

INSERT IGNORE INTO `page_securitygroup` (`idPage`,`Group_Code`)
select `idPage`, 'h' from `page` where `File_Name` in ('ws_admin.php', 'ws_resc.php', 'RoomStatus.php', '_register.php', 'ShowHsKpg.php', 'ws_resv.php', 'ws_session.php');

INSERT IGNORE INTO `page_securitygroup` (`idPage`,`Group_Code`)
select `idPage`, 'gr' from `page` where `File_Name` in ('ws_admin.php', 'ws_resc.php', 'ws_reportFilter.php', 'RecentActivity.php', 'ws_ckin.php', '_GuestReport.php', 'VisitInterval.php', 'PaymentReport.php', 'ShowInvoice.php', 'InvoiceReport.php', 'ItemReport.php', 'ws_session.php');



delete from `page_securitygroup` where `idPage` in (select idPage from `page` where `File_Name` = "PrtWaitList.php");
delete from `page` where `File_Name` = "PrtWaitList.php";

delete g from gen_lookups g 
  left join w_auth a on g.`Code` = a.`Role_Id`
where g.`Table_Name` = "Role_Codes" and g.`Code` = '700' and a.`idName` is null;

INSERT IGNORE INTO `payment_method` (`idPayment_method`, `Method_Name`)
VALUES ('6', 'External');

UPDATE gen_lookups
SET `Order` = CAST(`Substitute` AS UNSIGNED)
WHERE `Table_Name` = 'Pay_Type'
  AND `Substitute` REGEXP '^[0-9]+$';

UPDATE gen_lookups
SET `Order` = 5
WHERE `Table_Name` = 'Pay_Type'
  AND `Code` = 'in';

INSERT IGNORE INTO `gen_lookups` (
	`Table_Name`,
	`Code`,
	`Description`,
	`Substitute`,
	`Type`,
	`Order`
)
  VALUES (
		'Oauth_Scopes',
		'rooms:read',
		'Read rooms',
		'',
		'',
		0
	);

  INSERT IGNORE INTO `gen_lookups` (
	`Table_Name`,
	`Code`,
	`Description`,
	`Substitute`,
	`Type`,
	`Order`
)
  VALUES (
		'Oauth_Scopes',
		'rooms:write',
		'Write rooms',
		'',
		'',
		0
	);

    INSERT IGNORE INTO `gen_lookups` (
	`Table_Name`,
	`Code`,
	`Description`,
	`Substitute`,
	`Type`,
	`Order`
)
  VALUES (
		'Oauth_Scopes',
		'lookups:read',
		'Read lookups',
		'',
		'',
		0
	);
UPDATE gen_lookups
SET `Substitute` = 'Whole_Number',
`Order` = 1
WHERE `Table_Name` = 'Cm_Custom_Fields'
  AND `Code` = 'HHK_ID';

UPDATE gen_lookups
SET `Substitute` = 'Date',
`Order` = 4
WHERE `Table_Name` = 'Cm_Custom_Fields'
  AND `Code` = 'Deceased_Date';

UPDATE gen_lookups
SET `Substitute` = 'Text',
`Order` = 3
WHERE `Table_Name` = 'Cm_Custom_Fields'
  AND `Code` = 'Diagnosis';

UPDATE gen_lookups
SET `Substitute` = 'Text',
`Order` = 2
WHERE `Table_Name` = 'Cm_Custom_Fields'
  AND `Code` = 'Hospital';

INSERT IGNORE INTO `gen_lookups` (`Table_Name`,`Code`, `Description`,`Substitute`,`Order`) values
	('Cm_Custom_Fields', 'First_Visit','', 'Date', 5),
  ('Cm_Custom_Fields', 'Last_Visit','', 'Date', 6),
	('Cm_Custom_Fields', 'Nite_Counter', '', 'Text', 7),
  ('Cm_Custom_Fields', 'PSG_Number', '', 'Text', 8);

insert ignore into `neon_lists` (`Method`, `List_Name`, `List_Item`, `HHK_Lookup`) values ('account/listGenders', 'genders', 'gender', 'Gender');
insert ignore into `neon_lists` (`Method`, `List_Name`, `List_Item`, `HHK_Lookup`) values ('account/listPrefixes', 'prefixes', 'prefix', 'Name_Prefix');
insert ignore into `neon_lists` (`Method`, `List_Name`, `List_Item`, `HHK_Lookup`) values ('account/listRelationTypes', 'relationTypes', 'relationType', 'Patient_Rel_Type');



INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Order`) VALUES
    ('crm_exportable_fields', 'hhk_id',                   'HHK ID',                'Person',               5),
    ('crm_exportable_fields', 'prefix',                   'Prefix / Salutation',   'Person',              10),
    ('crm_exportable_fields', 'first_name',               'First Name',            'Person',              20),
    ('crm_exportable_fields', 'middle_name',              'Middle Name',           'Person',              30),
    ('crm_exportable_fields', 'last_name',                'Last Name',             'Person',              40),
    ('crm_exportable_fields', 'suffix',                   'Suffix',                'Person',              50),
    ('crm_exportable_fields', 'nickname',                 'Nickname',              'Person',              60),
    ('crm_exportable_fields', 'gender',                   'Gender',                'Person',              70),
    ('crm_exportable_fields', 'birthdate',                'Birthdate',             'Person',              80),
    ('crm_exportable_fields', 'email',                    'Email',                 'Person',              90),
    ('crm_exportable_fields', 'home_phone',               'Home Phone',            'Person',             100),
    ('crm_exportable_fields', 'address.home.street',      'Home Street',           'Person',             110),
    ('crm_exportable_fields', 'address.home.city',        'Home City',             'Person',             120),
    ('crm_exportable_fields', 'address.home.state',       'Home State',            'Person',             130),
    ('crm_exportable_fields', 'address.home.postal_code', 'Home Postal Code',      'Person',             140),
    ('crm_exportable_fields', 'address.home.country',     'Home Country',          'Person',             150),
    ('crm_exportable_fields', 'is_deceased',              'Deceased',              'Person',             160),
    ('crm_exportable_fields', 'psg_id',                   'PSG ID',                'PSG',             170),
    ('crm_exportable_fields', 'relationship_to_patient',  'Relationship to Patient', 'PSG', 180),
    ('crm_exportable_fields', 'legal_custody',            'Legal Custody',         'PSG', 190);

-- migrate sf_type_map List_Name to crm_object:crm_field format and add unique key
ALTER TABLE `sf_type_map`
    MODIFY COLUMN `List_Name`     VARCHAR(100) NOT NULL DEFAULT '',
    MODIFY COLUMN `SF_Type_Code`  VARCHAR(100) NULL DEFAULT '',
    MODIFY COLUMN `SF_Type_Name`  VARCHAR(100) NULL DEFAULT '',
    MODIFY COLUMN `HHK_Type_Code` VARCHAR(100) NULL DEFAULT '';

UPDATE `sf_type_map` SET `List_Name` = 'npe4__Relationship__c:npe4__Type__c' WHERE `List_Name` = 'relationTypes';
UPDATE `sf_type_map` SET `List_Name` = 'Contact:Salutation'                   WHERE `List_Name` = 'salutation';

ALTER TABLE `sf_type_map` ADD UNIQUE KEY IF NOT EXISTS `uq_sf_type_map` (`List_Name`, `HHK_Type_Code`);

-- add guest transfer web service
call `new_webpage`('ws_tran.php',31,'',0,'h','','','s','','',now(),'ga');

-- add Rooms oauth scopes
INSERT IGNORE INTO `gen_lookups` (`Table_Name`,`Code`,`Description`,`Substitute`,`Type`,`Order`)
  VALUES ('Oauth_Scopes','rooms:read','Read rooms','','',0);

INSERT IGNORE INTO `gen_lookups` (`Table_Name`,`Code`,`Description`,`Substitute`,`Type`,`Order`)
  VALUES ('Oauth_Scopes','rooms:write','Write rooms','','',0);

INSERT IGNORE INTO `gen_lookups` (`Table_Name`,`Code`,`Description`,`Substitute`,`Type`,`Order`)
  VALUES ('Oauth_Scopes','lookups:read','Read lookups','','',0);
ALTER TABLE `external_api_log` ADD COLUMN IF NOT EXISTS `requestHeaders` LONGTEXT NOT NULL DEFAULT '' AFTER `responseCode`;

-- add guest transfer web service
call `new_webpage`(
    'ws_tran.php',
    31,
    '',
    0,
    'h',
    '',
    '',
    's',
    '',
    '',
    now(),
    'ga'
);

-- Add hospital label if missing
INSERT IGNORE INTO `labels` (`Key`,`Value`,`Type`,`Category`,`Header`,`Description`)
VALUES ('hospital','Hospital','s','h','','Default: Hospital');


update `item` set `Description` = "Additional Charge" where `idItem` = 9 and `Description` = "";

INSERT IGNORE INTO `labels` (`Key`,`Value`,`Type`,`Category`,`Header`,`Description`)
VALUES ('adjustFees','Adjust Fees','s','vi','','');

INSERT IGNORE INTO `labels` (`Key`,`Value`,`Type`,`Category`,`Header`,`Description`)
SELECT 'hospitals', CONCAT(`Value`, 's'), 's', 'h', '', '' FROM `labels` WHERE `Key` = 'hospital';





INSERT IGNORE INTO `sys_config`(`Key`,`Value`,`Type`,`Category`,`Description`,`Show`) VALUES
("stmtShowBirthDate", "false","b","f","Show Patient Birthdate on Statements","1");


INSERT IGNORE INTO `sys_config`(`Key`,`Value`,`Type`,`Category`,`Description`,`Show`) VALUES 
('InsistMRN','false','b','p','Insist on user filling in the patients MRN',1);
update `sys_config` set `Description` = "Insist on user filling in birthdates for staying guests" where `Key` = "InsistGuestBD";

INSERT IGNORE INTO `sys_config`(`Key`,`Value`,`Type`,`Category`,`Description`,`Show`) VALUES 
("stmtShowHospital", "true","b","f","Show Hospital on Statements","1");

INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Type`, `Order`) VALUES
	('Web_User_Actions', 'RA', 'Identity Verified', '', '', 0),
	('Web_User_Actions', 'RAF', 'Identity Verification Failed', '', '', 0);

-- Allow more than one Cloudbeds custom field to map to the same note target (note.psg/note.reservation/note.member
-- collect lines from several fields - everything else holds one value and keeps the old per-hhk_field uniqueness)
ALTER TABLE `crm_field_map` DROP INDEX IF EXISTS `uq_gateway_object_field`;
ALTER TABLE `crm_field_map` ADD UNIQUE KEY IF NOT EXISTS `uq_gateway_object_field_crm` (`gateway_id`, `crm_object`, `hhk_field`, `crm_field`);
-- add Guest Census Report (hidden by default)
call `new_webpage`('GuestCensusReport.php',31,'Guest Census Report',1,'h','102','u','p','','',now(),'ga');

INSERT IGNORE INTO `page_securitygroup` (`idPage`,`Group_Code`)
select `idPage`, 'gr' from `page` where `File_Name` = 'GuestCensusReport.php';

-- add Import page (hidden by default)
call `new_webpage`('Import.php',2,'Import',1,'a','34','l','p','','',now(),'db');

-- Room standard occupants (Guest Census Report bednight percentage), renames the earlier Sleeping_Spaces column
ALTER TABLE `room` CHANGE COLUMN IF EXISTS `Sleeping_Spaces` `Standard_Occupants` INT(11) NOT NULL DEFAULT 0;
ALTER TABLE `room` ADD COLUMN IF NOT EXISTS `Standard_Occupants` INT(11) NOT NULL DEFAULT 0 AFTER `Min_Occupants`;
UPDATE `room` SET `Standard_Occupants` = `Max_Occupants` WHERE `Standard_Occupants` = 0;
delete from `sys_config` where `Key` = 'showSleepingSpaces';
INSERT IGNORE INTO `labels` (`Key`,`Value`,`Type`,`Category`,`Header`,`Description`)
VALUES ('bednight','bed night','s','vi','','Default: bed night');

INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Order`) VALUES
('cronJobTypes', 'PurgeAuditLogJob', 'Purge Old Audit Log', '', 0);

-- Retire DiagnosisBuilder.php: Diagnosis/Location lookups are edited on Resource Builder (the file is now a redirect)
delete from `page_securitygroup` where `idPage` in (select idPage from `page` where `File_Name` = "DiagnosisBuilder.php");
delete from `page` where `File_Name` = "DiagnosisBuilder.php";

-- Retire EventShells.php (volunteer "Repeat Events"): hidden since the volunteer removal in 2023, and new installs have no shell_events table
delete from `page_securitygroup` where `idPage` in (select idPage from `page` where `File_Name` = "EventShells.php");
delete from `page` where `File_Name` = "EventShells.php";

-- Login is shared at the site root (house/ and admin/ index.php redirect there)
UPDATE `page` SET `File_Name` = '_../index.php?log=lo' WHERE `File_Name` = '_index.php?log=lo';

-- Identity providers can be hidden from the login page and from non-Admin users
ALTER TABLE `w_idp`
  ADD COLUMN IF NOT EXISTS `Show` BOOL DEFAULT TRUE AFTER `IdP_ManageRoles`;

-- Directory mailing list is built by a single query now (MailList::queryMailList); drop its staging table
DROP VIEW IF EXISTS `vmailing_list`;
DROP TABLE IF EXISTS `mail_listing`;
delete from `gen_lookups` where `Table_Name` = 'Mail_List' and `Code` = 'Refresh_Date';

-- GL report settings (Admin > Configure > General Ledger). A site that already has a County Liability code
-- (Gorecki) gets its gross sales GL code and ledger name, which used to be hardcoded.
INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Type`, `Order`)
	SELECT 'Gl_Code', 'GrossSales', '200-1007582-500014', '', '', 4 FROM `gen_lookups`
	WHERE `Table_Name` = 'Gl_Code' AND `Code` = 'CountyLiability' AND `Description` <> '';
INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Type`, `Order`)
	SELECT 'Gl_Code', 'LedgerName', 'CentraCare US', '', '', 2 FROM `gen_lookups`
	WHERE `Table_Name` = 'Gl_Code' AND `Code` = 'CountyLiability' AND `Description` <> '';
INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Type`, `Order`) VALUES
	('Gl_Code', 'JournalCategory', '', '', '', 1),
	('Gl_Code', 'LedgerName', '', '', '', 2),
	('Gl_Code', 'Foundation', '', '', '', 3),
	('Gl_Code', 'GrossSales', '', '', '', 4),
	('Gl_Code', 'CountyLiability', '', '', '', 5),
	('Gl_Code', 'CountyPayment', '50', '', '', 6),
	('Gl_Code', 'SftpTitle', '', '', '', 7),
	('Gl_Code', 'Host', '', '', '', 8),
	('Gl_Code', 'Port', '22', '', '', 9),
	('Gl_Code', 'Username', '', '', '', 10),
	('Gl_Code', 'Password', '', '', '', 11),
	('Gl_Code', 'RemoteFilePath', '', '', '', 12);

-- Fiscal month start day moves from the GL settings to sys_config, like fy_diff_Months. Keeps a site's GL StartDay.
INSERT IGNORE INTO `sys_config`(`Key`,`Value`,`Type`,`Category`,`Description`,`Show`)
	SELECT 'fm_Start_Day', IFNULL((SELECT CAST(`Description` AS UNSIGNED) FROM `gen_lookups` WHERE `Table_Name` = 'Gl_Code' AND `Code` = 'StartDay' AND `Description` <> '' LIMIT 1), 1),
		'i', 'f', 'Fiscal month start day (1-28), used by the GL report', 1;
DELETE FROM `gen_lookups` WHERE `Table_Name` = 'Gl_Code' AND `Code` = 'StartDay';

-- Make the useGLCodes toggle visible to all sites; leave each site's current value alone.
UPDATE `sys_config` SET `Show` = '1', `Description` = 'Use General Ledger codes and enable the GL report' WHERE `Key` = 'useGLCodes';

-- add global search web service (header search box)
call `new_webpage`('ws_search.php',31,'',0,'h','','','s','','',now(),'g');
call `new_webpage`('ws_search.php',31,'',0,'h','','','s','','',now(),'ga');
INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Order`) VALUES
('cronJobTypes', 'RebuildSearchIndexJob', 'Rebuild Search Index', '', 0);

-- Campaign percentage cut allows 3 decimal places.
ALTER TABLE `campaign` MODIFY COLUMN `Percent_Cut` DECIMAL(15, 3) NOT NULL DEFAULT '0.000';

-- Register the Occupancy, Billing Agent and Additional Charges reports (hidden by default).
-- Sites that already have a page row for one of these are left completely untouched:
-- the page insert is skipped, and @newPage stays 0 so no security group is added either.
SET @newPage = 0;
INSERT INTO `page` (`File_Name`, `Login_Page_Id`, `Title`, `Hide`, `Web_Site`, `Menu_Parent`, `Menu_Position`, `Type`, `Validity_Code`, `Updated_By`, `Last_Updated`)
SELECT 'OccupancyReport.php', 31, 'Occupancy Report', 1, 'h', '102', 'h', 'p', '', '', NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `page` WHERE `File_Name` = 'OccupancyReport.php');
SET @newPage = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), 0);
INSERT IGNORE INTO `page_securitygroup` (`idPage`, `Group_Code`) SELECT @newPage, 'ga' FROM DUAL WHERE @newPage > 0 UNION ALL SELECT @newPage, 'gr' FROM DUAL WHERE @newPage > 0;

SET @newPage = 0;
INSERT INTO `page` (`File_Name`, `Login_Page_Id`, `Title`, `Hide`, `Web_Site`, `Menu_Parent`, `Menu_Position`, `Type`, `Validity_Code`, `Updated_By`, `Last_Updated`)
SELECT 'BillingAgentReport.php', 31, 'Billing Agent Report', 1, 'h', '102', 'o', 'p', '', '', NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `page` WHERE `File_Name` = 'BillingAgentReport.php');
SET @newPage = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), 0);
INSERT IGNORE INTO `page_securitygroup` (`idPage`, `Group_Code`) SELECT @newPage, 'ga' FROM DUAL WHERE @newPage > 0 UNION ALL SELECT @newPage, 'gr' FROM DUAL WHERE @newPage > 0;

SET @newPage = 0;
INSERT INTO `page` (`File_Name`, `Login_Page_Id`, `Title`, `Hide`, `Web_Site`, `Menu_Parent`, `Menu_Position`, `Type`, `Validity_Code`, `Updated_By`, `Last_Updated`)
SELECT 'AdditionalChargesReport.php', 31, 'Additional Charges Report', 1, 'h', '102', 'q', 'p', '', '', NOW() FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM `page` WHERE `File_Name` = 'AdditionalChargesReport.php');
SET @newPage = IF(ROW_COUNT() > 0, LAST_INSERT_ID(), 0);
INSERT IGNORE INTO `page_securitygroup` (`idPage`, `Group_Code`) SELECT @newPage, 'ga' FROM DUAL WHERE @newPage > 0 UNION ALL SELECT @newPage, 'gr' FROM DUAL WHERE @newPage > 0;

-- Lookups (reservation cancel codes) get a drag/drop display order.
ALTER TABLE `lookups` ADD COLUMN IF NOT EXISTS `Order` INT(11) NOT NULL DEFAULT 0 AFTER `Other`;

-- House waive of a partly paid invoice: cash basis reduces the tax charged, accrual keeps the tax as billed and waives it.
INSERT IGNORE INTO `gen_lookups` (`Table_Name`, `Code`, `Description`, `Substitute`, `Type`, `Order`) VALUES
	('Accounting_Basis', 'c', 'Cash', '', '', 10),
	('Accounting_Basis', 'a', 'Accrual', '', '', 20);
INSERT IGNORE INTO `sys_config` (`Key`, `Value`, `Type`, `Category`, `Header`, `Description`, `GenLookup`, `Show`) VALUES
	('AccountingBasis', 'c', 'lu', 'f', '', 'How taxes are reported.  Cash: a house waive reduces the tax charged.  Accrual: tax stays as billed and the waive covers it', 'Accounting_Basis', 1);
