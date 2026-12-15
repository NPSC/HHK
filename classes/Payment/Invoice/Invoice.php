<?php

namespace HHK\Payment\Invoice;

use HHK\Common;
use HHK\HTMLControls\HTMLInput;
use HHK\Payment\Receipt;
use HHK\Payment\Invoice\InvoiceLine\{AbstractInvoiceLine, InvoiceInvoiceLine, ReimburseInvoiceLine, TaxInvoiceLine};
use HHK\Purchase\Item;
use HHK\SysConst\{InvoiceStatus, InvoiceLineType, ItemId, GLTableNames, BillStatus, PaymentMethod, VolMemberType, VolStatus};
use HHK\Tables\EditRS;
use HHK\Tables\Payment\{InvoiceRS, InvoiceLineRS, PaymentRS, PaymentInvoiceRS};
use HHK\HTMLControls\{HTMLTable, HTMLContainer};
use HHK\House\Registration;
use HHK\Exception\{RuntimeException, PaymentException};
use HHK\sec\Session;
use HHK\sec\Labels;
use Mpdf\Mpdf;

/**
 * Invoice.php
 *
 * @author    Eric K. Crane <ecrane@nonprofitsoftwarecorp.org>
 * @copyright 2010-2017 <nonprofitsoftwarecorp.org>
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

/**
 * Description of Invoice
 *
 * @author Eric
 */
class Invoice {

	protected InvoiceRS $invRs;


	protected $invoiceNum;

	protected $idInvoice;

	protected $amountToPay;

	protected $delegatedInvoiceNumber;

	protected $delegatedStatus;

	protected $tax_exempt;
	
	/**
	 * Summary of __construct
	 * @param \PDO $dbh
	 * @param mixed $invoiceNumber
	 * @throws \RuntimeException
	 */
	function __construct(\PDO $dbh, $invoiceNumber = '') {
		$this->invRs = new InvoiceRS ();
		$this->idInvoice = 0;
		$this->amountToPay = 0;
		$this->invoiceNum = '';
		$this->delegatedStatus = '';
		$this->delegatedInvoiceNumber = '';
		$this->tax_exempt = 0;

		if ($invoiceNumber != '') {

			$this->invoiceNum = $invoiceNumber;

			$stmt = $dbh->prepare ( "SELECT `i`.*, IFNULL(`di`.`Invoice_Number`, '') AS `Delegated_Invoice_Number`, IFNULL(`di`.`Status`, '') AS `Delegated_Invoice_Status`
                FROM `invoice` `i` LEFT JOIN `invoice` `di` ON `i`.`Delegated_Invoice_Id` = `di`.`idInvoice`
                WHERE `i`.`Invoice_Number` = :invoiceNumber" );
			$stmt->execute ( [':invoiceNumber' => $invoiceNumber] );
			$rows = $stmt->fetchAll ( \PDO::FETCH_ASSOC );

			if (count ( $rows ) == 1) {
				$this->loadFromRow ( $rows [0] );
			} else {
				throw new \RuntimeException( 'Invoice number not found: ' . $invoiceNumber );
			}
		}
	}
	/**
	 * Summary of load1stPartyUnpaidInvoices
	 * @param \PDO $dbh
	 * @param mixed $orderNumber
	 * @param mixed $returnId
	 * @return array
	 */
	public static function load1stPartyUnpaidInvoices(\PDO $dbh, $orderNumber, $returnId = 0) {

		$orderNum = str_replace ( "'", '', $orderNumber );

		if ($orderNum == '' || $orderNum == '0') {
			return array ();
		}

		$stmt = $dbh->prepare ( "SELECT
    `i`.`idInvoice`, `i`.`Invoice_Number`, `i`.`Balance`, `i`.`Amount`, IFNULL(`n`.`Name_Full`, '') AS `Payor`
FROM
    `invoice` `i`
        LEFT JOIN
    `name_volunteer2` `nv` ON `i`.`Sold_To_Id` = `nv`.`idName`
        AND `nv`.`Vol_Category` = 'Vol_Type'
        AND `nv`.`Vol_Code` = 'ba'
		LEFT JOIN
	`name` `n` ON `i`.`Sold_To_Id` = `n`.`idName`
WHERE
    `i`.`Order_Number` = :orderNum AND `i`.`Status` = :status
        AND `i`.`Deleted` = 0
        AND `nv`.`idName` IS NULL;" );
		$stmt->execute ( [':orderNum' => $orderNum, ':status' => InvoiceStatus::Unpaid] );

		return $stmt->fetchAll ( \PDO::FETCH_ASSOC );
	}

 /**
  * Summary of loadPrePayUnpaidInvoices
  * @param \PDO $dbh
  * @param mixed $idReservation
  * @param mixed $returnId
  * @return array
  */
	public static function loadPrePayUnpaidInvoices(\PDO $dbh, $idReservation, $returnId = 0) {

	    if ($idReservation < 1) {
	        return array ();
	    }

	    $stmt = $dbh->prepare ( "SELECT
    `i`.`idInvoice`, `i`.`Invoice_Number`, `i`.`Balance`, `i`.`Amount`
FROM
    `invoice` `i`
		LEFT JOIN
	`invoice_line` `il` ON `i`.`idInvoice` = `il`.`Invoice_Id`
        LEFT JOIN
    `reservation_invoice_line` `ri` ON `il`.`idInvoice_Line` = `ri`.`Invoice_Line_Id`

WHERE
    `ri`.`Reservation_Id` = :idReservation AND `i`.`Status` = :status
        AND `i`.`Deleted` = 0 GROUP BY `i`.`idInvoice`" );
	    $stmt->execute ( [':idReservation' => $idReservation, ':status' => InvoiceStatus::Unpaid] );

	    return $stmt->fetchAll ( \PDO::FETCH_ASSOC );
	}

	/**
	 * Summary of loadUnpaidInvoices
	 * @param \PDO $dbh
	 * @param mixed $orderNumber
	 * @return array
	 */
	public static function loadUnpaidInvoices(\PDO $dbh, $orderNumber) {
		$invRs = new InvoiceRs ();
		$invRs->Order_Number->setStoredVal ( $orderNumber );
		$invRs->Status->setStoredVal ( InvoiceStatus::Unpaid );
		$invRs->Deleted->setStoredVal ( 0 );

		$rows = EditRS::select ( $dbh, $invRs, array (
				$invRs->Order_Number,
				$invRs->Status,
				$invRs->Deleted
		), 'and', array (
				$invRs->Invoice_Date
		) );

		return $rows;
	}
	/**
	 * Summary of getIdFromInvNum
	 * @param \PDO $dbh
	 * @param mixed $invNum
	 * @return mixed
	 */
	public static function getIdFromInvNum(\PDO $dbh, $invNum) {
		$idInvoice = 0;

		if ($invNum < 1) {
			return $idInvoice;
		}

		$invRs = new InvoiceRs ();
		$invRs->Invoice_Number->setStoredVal ( $invNum );
		$rows = EditRS::select ( $dbh, $invRs, array (
				$invRs->Invoice_Number
		) );

		if (count ( $rows ) == 1) {
			EditRS::loadRow ( $rows [0], $invRs );
			$idInvoice = $invRs->idInvoice->getStoredVal ();
		}

		return $idInvoice;
	}
	/**
	 * Summary of loadInvoice
	 * @param \PDO $dbh
	 * @param mixed $idInvoice
	 * @param mixed $idPayment
	 * @throws RuntimeException
	 * @return void
	 */
	public function loadInvoice(\PDO $dbh, $idInvoice = 0, $idPayment = 0) {
		$this->invoiceNum = '';
		$rows = array ();

		if ($idInvoice > 0) {

			$stmt = $dbh->prepare ( "SELECT `i`.*, IFNULL(`di`.`Invoice_Number`, '') AS `Delegated_Invoice_Number`, IFNULL(`di`.`Status`, '') AS `Delegated_Invoice_Status`
 FROM `invoice` `i` LEFT JOIN `invoice` `di` ON `i`.`Delegated_Invoice_Id` = `di`.`idInvoice`
 WHERE `i`.`idInvoice` = :idInvoice" );
			$stmt->execute ( [':idInvoice' => $idInvoice] );

			$rows = $stmt->fetchAll ( \PDO::FETCH_ASSOC );
		} else if ($idPayment > 0) {

			$stmt = $dbh->prepare ( "SELECT `i`.*, IFNULL(`di`.`Invoice_Number`, '') AS `Delegated_Invoice_Number`, IFNULL(`di`.`Status`, '') AS `Delegated_Invoice_Status` " . "FROM `payment_invoice` `pi` JOIN `invoice` `i` ON `pi`.`Invoice_Id` = `i`.`idInvoice` " . "LEFT JOIN `invoice` `di` ON `i`.`Delegated_Invoice_Id` = `di`.`idInvoice` " . "WHERE `pi`.`Payment_Id` = :idPayment" );
			$stmt->execute ( [':idPayment' => $idPayment] );
			$rows = $stmt->fetchAll ( \PDO::FETCH_ASSOC );
		}

		if (count ( $rows ) == 1) {
			$this->loadFromRow ( $rows [0] );
		} else {
			throw new RuntimeException( 'Invoice Id not found: ' . $idInvoice );
		}
	}
	/**
	 * Summary of loadFromRow
	 * @param mixed $row
	 * @return void
	 */
	protected function loadFromRow($row) {
		$this->invRs = new InvoiceRs ();

		EditRS::loadRow ( $row, $this->invRs );
		$this->invoiceNum = $this->invRs->Invoice_Number->getStoredVal ();
		$this->idInvoice = $this->invRs->idInvoice->getStoredVal ();
		$this->delegatedStatus = $row ['Delegated_Invoice_Status'];
		$this->delegatedInvoiceNumber = $row ['Delegated_Invoice_Number'];
		$this->tax_exempt = $this->invRs->tax_exempt->getStoredVal();
	}

	/**
	 * Summary of getLines
	 *
	 * Deleted lines are left out of a live invoice.  A deleted invoice keeps its lines (they were deleted
	 * along with it) so it can still be viewed.
	 *
	 * @param \PDO $dbh
	 * @param bool $includeDeletedLines also return deleted lines of a live invoice
	 * @return array
	 */
	public function getLines(\PDO $dbh, $includeDeletedLines = false) {
		$lines = array ();
		$includeDeleted = ($includeDeletedLines === true || $this->isDeleted ());

		$stmt = $dbh->prepare ( "SELECT `il`.*
FROM `invoice_line` `il` LEFT JOIN `invoice_line_type` `ilt` ON `il`.`Type_Id` = `ilt`.`id`
WHERE `il`.`Invoice_Id` = :idInvoice ORDER BY `ilt`.`Order_Position`" );
		$stmt->execute ( [':idInvoice' => $this->idInvoice] );

		while ( $r = $stmt->fetch ( \PDO::FETCH_ASSOC ) ) {

			$ilRs = new InvoiceLineRS ();
			EditRS::loadRow ( $r, $ilRs );

			// Skip deleted lines unless asked for them.
			if ($ilRs->Deleted->getStoredVal () != 1 || $includeDeleted) {
				$iLine = AbstractInvoiceLine::invoiceLineFactory ( $ilRs->Type_Id->getStoredVal () );
				$iLine->loadRecord ( $ilRs );
				$lines [] = $iLine;
			}
		}

		return $lines;
	}
	/**
	 * Summary of addLine
	 * @param \PDO $dbh
	 * @param AbstractInvoiceLine $invLine
	 * @param mixed $user
	 * @throws RuntimeException
	 * @return void
	 */
	public function addLine(\PDO $dbh, AbstractInvoiceLine $invLine, $user) {
		if ($this->isDeleted ()) {
			throw new RuntimeException( 'Cannot add a line to a deleted Invoice.  ' );
		}

		$invLine->setInvoiceId ( $this->getIdInvoice () );
		$invLine->save ( $dbh );
		$this->updateInvoiceAmount ( $dbh, $user );

	}
	/**
	 * Summary of deleteLine
	 * @param \PDO $dbh
	 * @param mixed $idInvoiceLine
	 * @param mixed $username
	 * @return bool
	 */
	public function deleteLine(\PDO $dbh, $idInvoiceLine, $username) {
		$lines = $this->getLines ( $dbh );
		$result = FALSE;

		foreach ( $lines as $line ) {

			if ($line->getLineId () == $idInvoiceLine) {

				$line->setDeleted ();
				$ct = $line->updateLine ( $dbh );

				if ($ct > 0) {
					$this->updateInvoiceAmount ( $dbh, $username );
					$this->updateInvoiceStatus ( $dbh, $username );

					// Delete any zero amount payments for this Invoice.
					$stmt = $dbh->prepare ( "SELECT `p`.`idPayment`, `pi`.`idPayment_Invoice` FROM `payment_invoice` `pi` JOIN `payment` `p` ON `pi`.`Payment_Id` = `p`.`idPayment` AND `p`.`Amount` = 0
WHERE `pi`.`Invoice_Id` = :idInvoice" );
					$stmt->execute ( [':idInvoice' => $this->getIdInvoice ()] );

					$rows = $stmt->fetchAll ( \PDO::FETCH_NUM );
					if (count ( $rows ) > 0) {
						$idPayment = intval ( $rows [0] [0] );
						$idPayInv = intval ( $rows [0] [1] );

						if ($idPayment > 0) {
							$payRs = new PaymentRS ();
							$payRs->idPayment->setStoredVal ( $idPayment );
							EditRS::delete ( $dbh, $payRs, array (
									$payRs->idPayment
							) );

							$piRs = new PaymentInvoiceRS ();
							$piRs->idPayment_Invoice->setStoredVal ( $idPayInv );
							EditRS::delete ( $dbh, $piRs, array (
									$piRs->idPayment_Invoice
							) );
						}
					}

					$result = TRUE;
				}

				break;
			}
		}

		return $result;
	}
	/**
	 * House-waive what is left of an invoice's balance after a payment, the same way the house waive at checkout does.
	 *
	 * Called before the payment is taken: afterwards the invoice's balance is $payingNow.  With $payingNow = 0
	 * the whole remaining balance is waived and the invoice is paid.
	 *
	 * The tax on the unpaid share of the invoice (everything but earlier payments plus $payingNow) is handled
	 * by the house's accounting basis:
	 *  - Cash ($keepTax FALSE): tax is owed on what is collected.  Each tax line is replaced by one that
	 *    taxes only the paid share, as the checkout house waive does, and a waive line covers the rest.
	 *  - Accrual ($keepTax TRUE): tax is owed on what was billed.  The tax lines stay as billed; a waive
	 *    line per tax line covers that tax's unpaid share (Source_Item_Id = the taxing item, so the tax
	 *    written off can be found for a bad-debt credit), and a waive line covers the rest.
	 *
	 * Tax is never reversed with a negative tax line: the GL report would not balance.
	 *
	 * @param \PDO $dbh
	 * @param string $user
	 * @param float $payingNow the amount about to be paid on this invoice
	 * @param bool $keepTax TRUE on accrual basis: leave the tax as billed and waive its unpaid share
	 * @return float the amount written off (old balance - $payingNow)
	 * @throws PaymentException when the invoice cannot be waived
	 */
	public function waiveBalance(\PDO $dbh, string $user, float $payingNow = 0.0, bool $keepTax = FALSE): float {

		$amount = round(floatval($this->getAmount()), 2);
		$balance = round(floatval($this->getBalance()), 2);

		if ($this->isDeleted() || $this->getStatus() != InvoiceStatus::Unpaid) {
			throw new PaymentException('Invoice ' . $this->getInvoiceNumber() . ' is not an unpaid invoice.');
		}

		$payingNow = round($payingNow, 2);
		$paid = round($amount - $balance + $payingNow, 2);

		if ($payingNow < 0 || $payingNow >= $balance) {
			throw new PaymentException('Nothing to waive on invoice ' . $this->getInvoiceNumber() . ': paying ' . number_format($payingNow, 2) . ' of a ' . number_format($balance, 2) . ' balance.');
		}

		// Something must be paid, or the GL report would never see the waive (it maps payments).
		if ($paid <= 0) {
			throw new PaymentException('Invoice ' . $this->getInvoiceNumber() . ' has no payments; pay part of it to waive the rest.');
		}

		// Share of the invoice that is paid; tax is kept on this share only.
		$paidShare = $paid / $amount;

		$stmt = $dbh->prepare("SELECT * FROM `invoice_line` WHERE `Invoice_Id` = :idInvoice AND `Deleted` = 0 AND `Type_Id` = :taxType");
		$stmt->execute([':idInvoice' => $this->getIdInvoice(), ':taxType' => InvoiceLineType::Tax]);
		$taxRows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

		$waiveDescription = (new Item($dbh, ItemId::Waive))->getDescription();
		$newTaxLines = [];
		$taxWaiveLines = [];
		$taxReduction = 0.0;

		foreach ($taxRows as $r) {

			// Price holds the taxable base and Quantity the decimal rate.
			$base = round(floatval($r['Price']) * $paidShare, 2);

			// save() stores round(quantity * price, 2), so measure the unpaid tax against that.
			$unpaidTax = round(floatval($r['Amount']) - round(floatval($r['Quantity']) * $base, 2), 2);
			$taxReduction += $unpaidTax;

			if ($keepTax) {
				// Accrual: waive this tax's unpaid share, leaving the tax line as billed.
				if ($unpaidTax != 0) {
					$taxWaive = new ReimburseInvoiceLine();
					$taxWaive->createNewLine(new Item($dbh, ItemId::Waive, (0 - $unpaidTax)), 1);
					$taxWaive->setSourceItemId($r['Item_Id']);
					$taxWaive->setDescription($waiveDescription . ' - ' . $r['Description']);
					$taxWaiveLines[] = $taxWaive;
				}
			} else {
				// Cash: tax only the paid share.
				$taxLine = new TaxInvoiceLine();
				$taxLine->createNewLine(new Item($dbh, $r['Item_Id'], $base), $r['Quantity']);
				$taxLine->setSourceItemId($r['Source_Item_Id']);
				$taxLine->setDescription($r['Description']);
				$newTaxLines[] = $taxLine;
			}
		}

		// The rounding remainder lands on the waive, so tax reduction + waive = the written-off amount exactly.
		$waiveAmt = round($balance - $payingNow - $taxReduction, 2);

		if ($waiveAmt <= 0) {
			throw new PaymentException('Nothing left to waive on invoice ' . $this->getInvoiceNumber() . ' after adjusting its tax.');
		}

		$ownTransaction = !$dbh->inTransaction();
		if ($ownTransaction) {
			$dbh->beginTransaction();
		}

		try {
			if ($keepTax) {
				foreach ($taxWaiveLines as $taxWaive) {
					$this->addLine($dbh, $taxWaive, $user);
				}
			} else {
				// Retire the old tax lines; addLine() below folds their removal into the invoice amount and balance.
				foreach ($taxRows as $r) {
					$ilRs = new InvoiceLineRS();
					EditRS::loadRow($r, $ilRs);
					$ilRs->Deleted->setNewVal(1);
					EditRS::update($dbh, $ilRs, [$ilRs->idInvoice_Line]);
				}

				foreach ($newTaxLines as $taxLine) {
					$this->addLine($dbh, $taxLine, $user);
				}
			}

			// Same item and line type as the checkout house waive.
			$waiveLine = new ReimburseInvoiceLine();
			$waiveLine->createNewLine(new Item($dbh, ItemId::Waive, (0 - $waiveAmt)), 1);
			$this->addLine($dbh, $waiveLine, $user);

			// Reload so the status check sees the stored balance rather than float residue.
			$this->loadInvoice($dbh, $this->getIdInvoice());

			if (round(floatval($this->getBalance()), 2) != $payingNow) {
				throw new PaymentException('Waive left invoice ' . $this->getInvoiceNumber() . ' with a balance of ' . $this->getBalance() . ' instead of ' . number_format($payingNow, 2));
			}

			$this->updateInvoiceStatus($dbh, $user);

			if ($ownTransaction) {
				$dbh->commit();
			}

		} catch (\Throwable $ex) {
			if ($ownTransaction && $dbh->inTransaction()) {
				$dbh->rollBack();
			}
			throw $ex;
		}

		return round($balance - $payingNow, 2);
	}
	/**
	 * Summary of updateInvoiceLineDates
	 * @param \PDO $dbh
	 * @param mixed $idVisit
	 * @param mixed $startDeltaDays
	 * @return void
	 */
	public static function updateInvoiceLineDates(\PDO $dbh, $idVisit, $startDeltaDays) {
		$uS = Session::getInstance ();

		if ($uS->ShowLodgDates == FALSE || $startDeltaDays == 0) {
			return;
		}

		$lines = array ();
		$itemDesc = '';
		$stmt = $dbh->prepare ( "SELECT `il`.*, `it`.`Description` AS `Item_Description` FROM
            `invoice` `i` LEFT JOIN `invoice_line` `il` ON `i`.`idInvoice` = `il`.`Invoice_Id`
            LEFT JOIN `item` `it` ON `il`.`Item_Id` = `it`.`idItem`
    WHERE `i`.`Deleted` = 0 AND `il`.`Deleted` = 0 AND `il`.`Item_Id` = :itemId AND `i`.`Order_Number` = :idVisit" );
		$stmt->execute ( [':itemId' => ItemId::Lodging, ':idVisit' => $idVisit] );

		while ( $r = $stmt->fetch ( \PDO::FETCH_ASSOC ) ) {

			$ilRs = new InvoiceLineRS ();
			EditRS::loadRow ( $r, $ilRs );

			$iLine = AbstractInvoiceLine::invoiceLineFactory ( $ilRs->Type_Id->getStoredVal () );
			$iLine->loadRecord ( $ilRs );
			$lines [] = $iLine;
			$itemDesc = $r ['Item_Description'];
		}

		if (count ( $lines ) > 0) {

			$startIntervalDays = new \DateInterval ( 'P' . abs ( $startDeltaDays ) . 'D' );

			foreach ( $lines as $il ) {

				$stDT = new \DateTime ( $il->getPeriodStart () );
				$edDT = new \DateTime ( $il->getPeriodEnd () );

				if ($startDeltaDays > 0) {
					$stDT->add ( $startIntervalDays );
					$edDT->add ( $startIntervalDays );
				} else {
					$stDT->sub ( $startIntervalDays );
					$edDT->sub ( $startIntervalDays );
				}

				$il->setPeriodStart ( $stDT->format ( 'Y-m-d' ) );
				$il->setPeriodEnd ( $edDT->format ( 'Y-m-d' ) );
				$il->setDescription ( $itemDesc );

				$il->updateLine ( $dbh );
			}
		}
	}

	/**
	 * Create Markup for Invoice
	 * @param \PDO $dbh
	 * @return string
	 */
	public function createMarkup(\PDO $dbh) {
		$uS = Session::getInstance ();

		$hospital = '';
		$roomTitle = '';
		$idGuest = 0;
		$idPatient = 0;
		$idAssoc = 0;
		$idHosp = 0;
		$patientName = '';

		// Find Hospital and Room
		$pstmt = $dbh->prepare ( "SELECT
    `hs`.`idHospital`, `hs`.`idAssociation`, `re`.`Title`, `v`.`idPrimaryGuest`, `hs`.`idPatient`, `n`.`Name_Full`
FROM
    `visit` `v`
	LEFT JOIN
    `resource` `re` ON `v`.`idResource` = `re`.`idResource`
        LEFT JOIN
    `hospital_stay` `hs` ON `v`.`idHospital_stay` = `hs`.`idHospital_stay`
        LEFT JOIN
    `name` `n` ON `n`.`idName` = `hs`.`idPatient`
WHERE
    `v`.`idVisit` = :idVisit AND `v`.`Span` = :span" );
		$pstmt->execute ( [':idVisit' => $this->getOrderNumber (), ':span' => $this->getSuborderNumber ()] );

		$rows = $pstmt->fetchAll ( \PDO::FETCH_ASSOC );

		if (count ( $rows ) > 0) {
			$idAssoc = $rows [0] ['idAssociation'];
			$idGuest = $rows [0] ['idPrimaryGuest'];
			$idHosp = $rows [0] ['idHospital'];
			$idPatient = $rows [0] ['idPatient'];
			$roomTitle = $rows [0] ['Title'];
			$patientName = $rows [0] ['Name_Full'];
		}

		// Hospital
		if ($idAssoc > 0 && isset ( $uS->guestLookups [GLTableNames::Hospital] [$idAssoc] ) && $uS->guestLookups [GLTableNames::Hospital] [$idAssoc] [1] != '(None)') {
			$hospital .= $uS->guestLookups [GLTableNames::Hospital] [$idAssoc] [1] . ' / ';
		}
		if ($idHosp > 0 && isset ( $uS->guestLookups [GLTableNames::Hospital] [$idHosp] )) {
			$hospital .= $uS->guestLookups [GLTableNames::Hospital] [$idHosp] [1];
		}

		// Items
		$tbl = new HTMLTable ();

		$tbl->addHeaderTr ( HTMLTable::makeTh ( 'Room' ) . HTMLTable::makeTh ( 'Item' ) . HTMLTable::makeTh ( 'Amount' ) );

		foreach ( $this->getLines ( $dbh ) as $line ) {
			$tbl->addBodyTr ( HTMLTable::makeTd ( $roomTitle , ['class'=>'invLineRoom']) . HTMLTable::makeTd ( $line->getDisplayDescription () , ['class'=>'invLineDesc']) . HTMLTable::makeTd ( number_format ( $line->getAmount (), 2 ), array (
					'class' => 'tdlabel invLineAmt'
			) ) );
		}

		// totals
		$tbl->addFooterTr ( HTMLTable::makeTd ( "Total:", array (
				'class' => 'tdlabel hhk-tdTotals',
				'colspan' => '2'
		) ) . HTMLTable::makeTd ( '$' . number_format ( $this->getAmount (), 2 ), array (
				'class' => 'hhk-tdTotals tdlabel'
		) ) );
		$tbl->addFooterTr ( HTMLTable::makeTd ( "Previous Payments:", array (
				'class' => 'tdlabel',
				'colspan' => '2'
		) ) . HTMLTable::makeTd ( number_format ( ($this->getAmount () - $this->getBalance ()), 2 ), array (
				'class' => 'hhk-tdTotals tdlabel'
		) ) );

		if ($this->getDelegatedStatus () == InvoiceStatus::Paid) {
			$tbl->addFooterTr ( HTMLTable::makeTd ( "Balance Due:", array (
					'class' => 'tdlabel',
					'colspan' => '2'
			) ) . HTMLTable::makeTd ( '$0.00', array (
					'class' => 'hhk-tdTotals tdlabel'
			) ) );
		} else {
			$tbl->addFooterTr ( HTMLTable::makeTd ( "Balance Due:", array (
					'class' => 'tdlabel',
					'colspan' => '2'
			) ) . HTMLTable::makeTd ( '$' . number_format ( $this->getBalance (), 2 ), array (
					'class' => 'hhk-tdTotals tdlabel'
			) ) );
		}

		// House Icon and address
		$headerTbl = new HTMLTable();
		$headerTbl->addBodyTr(
			HTMLTable::makeTd(Receipt::getHouseIconMarkup (), ['style'=>'width: 30%;']) .
			HTMLTable::makeTd(Receipt::getAddressTable ( $dbh, $uS->sId ))
		);
		$rec = $headerTbl->generateMarkup(['class'=>'mb-3 fullWidth']);

		// Invoice dates
		$invDate = new \DateTime ( $this->getDate () );
		$invDateString = $invDate->format ( 'M jS, Y' );
		$invDate->add ( new \DateInterval ( 'P' . $uS->InvoiceTerm . 'D' ) );

		$invTbl = new HTMLTable ();

		if ($this->isDeleted ()) {
			$rec .= HTMLContainer::generateMarkup ( 'h2', 'INVOICE - DELETED', array (
					'class'=>'mb-3', 'style' => 'color:darkred;'
			) );
		} else if ($this->getStatus () == InvoiceStatus::Carried) {
			$rec .= HTMLContainer::generateMarkup ( 'h2', 'INVOICE - (Delegated To Invoice #' . $this->getDelegatedInvoiceNumber () . ')', array (
					'class'=>'mb-3', 'style' => 'color:blue;'
			) );
		} else {
			$rec .= HTMLContainer::generateMarkup ( 'h2', 'INVOICE', array (
					'class' => 'mb-3'
			) );
		}

		$invTbl->addBodyTr ( HTMLTable::makeTd ( 'INVOICE #:', array (
				'class' => 'tdlabel'
		) ) . HTMLTable::makeTd ( $this->getInvoiceNumber () ) );

		$invTbl->addBodyTr ( HTMLTable::makeTd ( 'DATE:', array (
				'class' => 'tdlabel'
		) ) . HTMLTable::makeTd ( $invDateString ) );

		if ($uS->InvoiceTerm > 0) {
			$invTbl->addBodyTr ( HTMLTable::makeTd ( 'TERMS NET:', array (
					'class' => 'tdlabel'
			) ) . HTMLTable::makeTd ( $uS->InvoiceTerm ) );
			$invTbl->addBodyTr ( HTMLTable::makeTd ( 'DUE DATE:', array (
					'class' => 'tdlabel'
			) ) . HTMLTable::makeTd ( $invDate->format ( 'M jS, Y' ) ) );
		}

		if ($this->getDelegatedStatus () == InvoiceStatus::Paid) {
			$invTbl->addBodyTr ( HTMLTable::makeTd ( 'BALANCE DUE:', array (
					'class' => 'tdlabel'
			) ) . HTMLTable::makeTd ( '$0.00' ) );
		} else {
			$invTbl->addBodyTr ( HTMLTable::makeTd ( 'BALANCE DUE:', array (
					'class' => 'tdlabel'
			) ) . HTMLTable::makeTd ( '$' . number_format ( $this->getBalance (), 2 ) ) );
		}

		$billTbl = new HTMLTable ();
		$billTbl->addBodyTr ( HTMLTable::makeTd ( HTMLContainer::generateMarkup('h4', 'Bill To')));
		$billTbl->addBodyTr ( HTMLTable::makeTd ( $this->getBillToAddress ( $dbh, $this->getSoldToId () )->generateMarkup () ) );


		$rec .= (new HTMLTable())->addBodyTr(
			HTMLTable::makeTd($invTbl->generateMarkup(['class'=>'hhk-tdbox-noborder'])) .
			HTMLTable::makeTd($billTbl->generateMarkup())
		)->generateMarkup(['class'=>'mb-3 fullWidth']);

		// Patient and guest
		if ($idPatient != $idGuest && $patientName != '') {
			$rec .= HTMLContainer::generateMarkup ( 'h4', Labels::getString('memberType', 'patient', 'Patient')  . ':  ' . $patientName, array (
					'class' => 'mt-3'
			) );
		}

		$rec .= HTMLContainer::generateMarkup ( 'h4', Labels::getString('memberType', 'primaryGuest', 'Primary Guest'), array (
				'class' => 'mt-3'
		) );
		$rec .= $this->getGuestAddress ( $dbh, $idGuest );

		$rec .= HTMLContainer::generateMarkup ( 'h4', Labels::getString('hospital', 'hospital', 'Hospital') . ':  ' . $hospital, array (
				'class' => 'my-3'
		) );

		//invoice table
		$rec .= HTMLContainer::generateMarkup ( 'div', $tbl->generateMarkup(['width'=>'100%']), array (
				'class' => 'hhk-tdbox invoiceItemTbl'
		) );

		if ($this->getInvoiceNotes () != '') {
			$rec .= HTMLContainer::generateMarkup("div", 
				HTMLContainer::generateMarkup("h4", "Notes")
				. HTMLContainer::generateMarkup ( 'p', $this->getInvoiceNotes ())
			, ['class' => 'my-3']);
		}

		if ($this->isDeleted ()) {
			$rec = HTMLContainer::generateMarkup ( 'div', $rec, array (
					'style' => 'background-color:pink;'
			) );
		}

		return $rec;
	}

	/**
	 * Generate PDF of Invoice
	 * @param \PDO $dbh
	 * @param bool $download When true: initialize download; false: return string of pdf content
	 * @return string|void
	 */
	public function makePDF(\PDO $dbh, bool $download = false)
	{
		$stmtMarkup = $this->createMarkup($dbh);

		$mpdf = new Mpdf(['tempDir' => sys_get_temp_dir() . "/mpdf", 'shrink-tables-to-fit'=>0]);
		$mpdf->showImageErrors = true;
		$mpdf->WriteHTML(
			'<html><head>' . HOUSE_CSS . INVOICE_CSS . '</head><body><div class="PrintArea">' . $stmtMarkup . '</div></body></html>'
		);

		if($download == true){
			$mpdf->OutputHttpDownload("Invoice.pdf");
		} else {
			return $mpdf->Output('', 'S');
		}
	}

	/**
	 * Summary of getGuestAddress
	 * @param \PDO $dbh
	 * @param mixed $idName
	 * @return string
	 */
	public static function getGuestAddress(\PDO $dbh, $idName) {
		$mkup = '';

		if ($idName > 0) {

			$stmt = $dbh->prepare ( "SELECT
    IFNULL(`a`.`Address_1`,'') AS `Address_1`,
    IFNULL(`a`.`Address_2`,'') AS `Address_2`,
    IFNULL(`a`.`City`,'') AS `City`,
    IFNULL(`a`.`State_Province`,'') AS `State`,
    IFNULL(`a`.`Postal_Code`,'') AS `Zip`,
    IFNULL(`p`.`Phone_Num`,'') AS `Phone_Num`,
    IFNULL(`e`.`Email`,'') AS `Email`,
	`n`.`Name_Full`
FROM
	`name` `n` LEFT JOIN
    `name_address` `a` ON `n`.`idName` = `a`.`idName` AND `a`.`Purpose` = `n`.`Preferred_Mail_Address`
        LEFT JOIN
    `name_phone` `p` ON `n`.`idName` = `p`.`idName` AND `n`.`Preferred_Phone` = `p`.`Phone_Code`
        LEFT JOIN
    `name_email` `e` ON `n`.`idName` = `e`.`idName` AND `n`.`Preferred_Email` = `e`.`Purpose`
WHERE
    `n`.`idName` = :idName" );
			$stmt->execute ( [':idName' => $idName] );

			$rows = $stmt->fetchAll ( \PDO::FETCH_ASSOC );

			if (count ( $rows ) == 1) {

				$street = $rows [0] ['Address_1'];
				$city = '';

				if ($street != '') {

					if ($rows [0] ['Address_2'] != '') {
						$street .= ', ' . $rows [0] ['Address_2'];
					}

					$city = $rows [0] ['City'] . ', ' . $rows [0] ['State'] . '  ' . $rows [0] ['Zip'];
				}

				$adrTbl = new HTMLTable ();

				$adrTbl->addBodyTr ( HTMLTable::makeTd ( $rows [0] ['Name_Full'] ) );
				$adrTbl->addBodyTr ( HTMLTable::makeTd ( $street ) );
				$adrTbl->addBodyTr ( HTMLTable::makeTd ( $city ) );

				if ($rows [0] ['Phone_Num'] != '') {
					$adrTbl->addBodyTr ( HTMLTable::makeTd ( 'Phone: ' . $rows [0] ['Phone_Num'] ) );
				}
				if ($rows [0] ['Email'] != '') {
					$adrTbl->addBodyTr ( HTMLTable::makeTd ( 'Email: ' . $rows [0] ['Email'] ) );
				}

				$mkup = $adrTbl->generateMarkup ();
			}
		}

		return $mkup;
	}

	public function makeEmailTbl($emFrom = "", $emSubject = "", $emAddrs = [], $emBody = "", $invNum = null){
        $emtableMarkup = "";
        $emTbl = new HTMLTable();

        $emTbl->addBodyTr(
			HTMLTable::makeTd('From', ['class'=>"tdlabel", 'style'=>"width: 110px"]) . 
			HTMLTable::makeTd($emFrom)
		);
		$emTbl->addBodyTr(
			HTMLTable::makeTd('Subject', ['class'=>"tdlabel", 'style'=>"width: 110px"]) . 
			HTMLTable::makeTd(HTMLInput::generateMarkup($emSubject, array('name' => 'txtSubject', 'style' => 'width: 100%;')))
		);
        $emTbl->addBodyTr(
			HTMLTable::makeTd('To', ['class'=>"tdlabel"]) . 
            HTMLTable::makeTd(HTMLInput::generateMarkup(implode(", ", $emAddrs), array('name' => 'txtEmail', 'style' => 'width: 100%;'))
            . ($invNum !== null ? HTMLInput::generateMarkup($invNum, array('name' => 'hdninvnum', 'type' => 'hidden')): ""))
		);
        $emTbl->addBodyTr(
			HTMLTable::makeTd('Body', ['class'=>"tdlabel"]) . 
            HTMLTable::makeTd(HTMLContainer::generateMarkup("textarea", $emBody, array('name' => 'txtBody', 'class' => 'hhk-autosize', 'style' => 'width: 100%;')))
		);
		$emTbl->addBodyTr(
			HTMLTable::makeTd('Attachment', ['class'=>"tdlabel"]) . 
			HTMLTable::makeTd(HTMLContainer::generateMarkup("a", 'Invoice.pdf <i class="ml-1 bi bi-cloud-arrow-down-fill"></i>', array('href' => 'ShowInvoice.php?invnum='.$invNum.'&pdfDownload', 'class' => 'hhk-autosize')))
		);

		if($this->invRs->EmailDate->getStoredVal()){
			$emailDT = new \DateTime($this->invRs->EmailDate->getStoredVal());
			$emTbl->addBodyTr(
				HTMLTable::makeTd('Last Sent', ['class'=>"tdlabel"]) . 
				HTMLTable::makeTd($emailDT->format("M j, Y g:i a"))
			);
		}

		$emtableMarkup .= HTMLContainer::generateMarkup("div", HTMLContainer::generateMarkup("h4", 'Email Invoice'), ['class' => "ui-widget ui-widget-header align-center ui-corner-top"]);

        $emtableMarkup .= HTMLContainer::generateMarkup("div", 
			$emTbl->generateMarkup(array("class"=>"emTbl mb-2", "style"=>"width: 100%;")) . 
			HTMLContainer::generateMarkup("div", 
				HTMLContainer::generateMarkup('button', 'Send <i class="ml-2 bi bi-send-fill"></i>', array('style'=>'font-size: 0.9em;', 'class'=>'ui-button ui-corner-all ui-widget', 'name' => 'btnEmail', 'type' => 'submit')), ['class'=>'align-center']), ["class"=>"p-2 hhk-tdbox mb-3 ui-widget ui-widget-content ui-corner-bottom hhk-visitdialog"]);

        $emtableMarkup .= HTMLContainer::generateMarkup("div",
			HTMLInput::generateMarkup('Print', ["type" => "button", "id" => "btnPrint", "class" => "ui-button ui-corner-all ui-widget mr-3"])
        	//. HTMLInput::generateMarkup("Download MS Word", ["type"=>"submit", "name"=>"btnWord", "id"=>"btnWord", "class"=>"ui-button ui-corner-all ui-widget mr-3"])
			,
		["class"=>'mb-3']);

        return $emtableMarkup;
    }

	/**
	 * Summary of getBillToEmail
	 * @param \PDO $dbh
	 * @return string
	 */
	public function getBillToEmail(\PDO $dbh):string{
		$idName = $this->getSoldToId();
		if ($idName > 0) {

			$stmt = $dbh->prepare("SELECT IFNULL(`e`.`Email`, '') FROM `name` `n` LEFT JOIN `name_email` `e` ON `n`.`idName` = `e`.`idName` AND `n`.`Preferred_Email` = `e`.`Purpose` WHERE `n`.`idName` = :idName");
			$stmt->execute ( [':idName' => $idName] );

			$rows = $stmt->fetchAll ( \PDO::FETCH_NUM );

			if (count($rows) == 1) {
				return $rows[0][0];
			}
		};
		return "";
	}

	/**
	 * Get billTo info from `name` table
	 * @param \PDO $dbh
	 * @return array
	 */
	public function getBillTo(\PDO $dbh):array{
		$idName = $this->getSoldToId();
		if ($idName > 0) {

			$stmt = $dbh->prepare("SELECT `n`.*, IFNULL(`e`.`Email`, '') FROM `name` `n` LEFT JOIN `name_email` `e` ON `n`.`idName` = `e`.`idName` AND `n`.`Preferred_Email` = `e`.`Purpose` WHERE `n`.`idName` = :idName");
			$stmt->execute ( [':idName' => $idName] );

			$rows = $stmt->fetchAll ( \PDO::FETCH_ASSOC );

			if (count($rows) == 1) {
				return $rows[0];
			}
		};
		return [];
	}

	/**
	 * get name, phone and email of billing contact
	 * @param \PDO $dbh
	 * @param int $idName
	 * @return array
	 */
	public static function getBillToName(\PDO $dbh, int $idName){
		if ($idName > 0) {

			$stmt = $dbh->prepare("SELECT
    IFNULL(`n`.`Company`,'') AS `Company`,
    IFNULL(`p`.`Phone_Num`,'') AS `Phone_Num`,
    IFNULL(`e`.`Email`,'') AS `Email`,
	`n1`.`Name_First`,
	`n1`.`Name_Last`,
	`n1`.`Company` AS `Company_Name`
FROM
	`name` `n1` LEFT JOIN
    `name` `n` ON `n1`.`Company_Id` = `n`.`idName`
        LEFT JOIN
    `name_phone` `p` ON `n1`.`idName` = `p`.`idName` AND `n1`.`Preferred_Phone` = `p`.`Phone_Code`
        LEFT JOIN
    `name_email` `e` ON `n1`.`idName` = `e`.`idName` AND `n1`.`Preferred_Email` = `e`.`Purpose`
WHERE
    `n1`.`idName` = :idName");
			$stmt->execute ( [':idName' => $idName] );

			$rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

			if (count($rows) == 1) {

				return $rows[0];
			}
		}
		return [];
	}

	/**
	 * Summary of getBillToAddress
	 * @param \PDO $dbh
	 * @param mixed $idName
	 * @return HTMLTable
	 */
	public static function getBillToAddress(\PDO $dbh, $idName) {
		$adrTbl = new HTMLTable ();

		if ($idName > 0) {

			$stmt = $dbh->prepare ( "SELECT
    IFNULL(`n`.`Company`,'') AS `Company`,
    IFNULL(`a`.`Address_1`,'') AS `Address_1`,
    IFNULL(`a`.`Address_2`,'') AS `Address_2`,
    IFNULL(`a`.`City`,'') AS `City`,
    IFNULL(`a`.`State_Province`,'') AS `State`,
    IFNULL(`a`.`Postal_Code`,'') AS `Zip`,
    IFNULL(`ab`.`Address_1`,'') AS `Billing_1`,
    IFNULL(`ab`.`Address_2`,'') AS `Billing_2`,
    IFNULL(`ab`.`City`,'') AS `Billing_City`,
    IFNULL(`ab`.`State_Province`,'') AS `Billing_State`,
    IFNULL(`ab`.`Postal_Code`,'') AS `Billing_Zip`,
    IFNULL(`ac`.`Address_1`,'') AS `Company_1`,
    IFNULL(`ac`.`Address_2`,'') AS `Company_2`,
    IFNULL(`ac`.`City`,'') AS `Company_City`,
    IFNULL(`ac`.`State_Province`,'') AS `Company_State`,
    IFNULL(`ac`.`Postal_Code`,'') AS `Company_Zip`,
    IFNULL(`p`.`Phone_Num`,'') AS `Phone_Num`,
    IFNULL(`e`.`Email`,'') AS `Email`,
	`n1`.`Name_Full`,
	`n1`.`Company` AS `Company_Name`
FROM
	`name` `n1` LEFT JOIN
    `name` `n` ON `n1`.`Company_Id` = `n`.`idName`
        LEFT JOIN
    `name_address` `ab` ON `n`.`idName` = `ab`.`idName` AND `ab`.`Purpose` = 'b'
        LEFT JOIN
    `name_address` `a` ON `n`.`idName` = `a`.`idName` AND `a`.`Purpose` = `n`.`Preferred_Mail_Address`
        LEFT JOIN
    `name_address` `ac` ON `n1`.`idName` = `ac`.`idName` AND `ac`.`Purpose` = `n1`.`Preferred_Mail_Address`
        LEFT JOIN
    `name_phone` `p` ON `n1`.`idName` = `p`.`idName` AND `n1`.`Preferred_Phone` = `p`.`Phone_Code`
        LEFT JOIN
    `name_email` `e` ON `n1`.`idName` = `e`.`idName` AND `n1`.`Preferred_Email` = `e`.`Purpose`
WHERE
    `n1`.`idName` = :idName" );
			$stmt->execute ( [':idName' => $idName] );

			$rows = $stmt->fetchAll ( \PDO::FETCH_ASSOC );

			if (count ( $rows ) == 1) {

				if ($rows [0] ['Billing_1'] != '') {
					// Use billing address
					$street = $rows [0] ['Billing_1'];

					if ($rows [0] ['Billing_2'] != '') {
						$street .= ', ' . $rows [0] ['Billing_2'];
					}

					$city = $rows [0] ['Billing_City'];
					$state = $rows [0] ['Billing_State'];
					$zip = $rows [0] ['Billing_Zip'];
					$careOf = $rows [0] ['Name_Full'];
					$company = $rows [0] ['Company'];
				} else if ($rows [0] ['Address_1'] != '') {

					$street = $rows [0] ['Address_1'];

					if ($rows [0] ['Address_2'] != '') {
						$street .= ', ' . $rows [0] ['Address_2'];
					}

					$city = $rows [0] ['City'];
					$state = $rows [0] ['State'];
					$zip = $rows [0] ['Zip'];
					$careOf = $rows [0] ['Name_Full'];
					$company = $rows [0] ['Company'];
				} else {

					$street = $rows [0] ['Company_1'];

					if ($rows [0] ['Company_2'] != '') {
						$street .= ', ' . $rows [0] ['Company_2'];
					}

					$city = $rows [0] ['Company_City'];
					$state = $rows [0] ['Company_State'];
					$zip = $rows [0] ['Company_Zip'];
					$careOf = '';
					$company = $rows [0] ['Company_Name'];

					if ($company == '') {
						$company = $rows [0] ['Name_Full'];
					}
				}

				$adrTbl->addBodyTr ( HTMLTable::makeTd ( $company ) );

				if ($careOf != '') {
					$adrTbl->addBodyTr ( HTMLTable::makeTd ( 'c/o: ' . $careOf ) );
				}

				$cityLine = "";
				if($city != ""){
					$cityLine = $city . ', ';
				}
				$cityLine .= $state . ' ' . $zip;

				$adrTbl->addBodyTr ( HTMLTable::makeTd ( $street ) );
				$adrTbl->addBodyTr ( HTMLTable::makeTd ( $cityLine ) );
				if ($rows [0] ['Phone_Num'] != '') {
					$adrTbl->addBodyTr ( HTMLTable::makeTd ( 'Phone: ' . $rows [0] ['Phone_Num'] ) );
				}
				if ($rows [0] ['Email'] != '') {
					$adrTbl->addBodyTr ( HTMLTable::makeTd ( 'Email: ' . $rows [0] ['Email'] ) );
				}
			}
		}

		return $adrTbl;
	}
 /**
  * Summary of delegateTo - Delegate (carry) $this invoice to the $delegatedToInvoice.
  * @param \PDO $dbh
  * @param \HHK\Payment\Invoice\Invoice $delegatedToInvoice
  * @param mixed $user 
  * @return bool
  */
	public function delegateTo(\PDO $dbh, Invoice $delegatedToInvoice, $user) {

		// only delegate to invoices with the same order number
		if ($this->getOrderNumber () != $delegatedToInvoice->getOrderNumber ()) {
			return FALSE;
		}

		// set this invoice as delegated
		if ($this->getStatus () == InvoiceStatus::Unpaid) {

			// update delegated invoice
			//
			$carriedAmt = $delegatedToInvoice->invRs->Carried_Amount->getStoredVal ();
			$delegatedToInvoice->invRs->Carried_Amount->setNewVal ( $carriedAmt + $this->getBalance () );

			$invItem = new Item ( $dbh, ItemId::InvoiceDue, $this->getBalance () );
			$invLine = new InvoiceInvoiceLine ();
			$invLine->createNewLine ( $invItem, 1, $this->getInvoiceNumber () );

			$delegatedToInvoice->addLine ( $dbh, $invLine, $user );

			// Update this invoice to Carried.
			//
			$this->invRs->Delegated_Invoice_Id->setNewVal ( $delegatedToInvoice->idInvoice );
			$this->invRs->Status->setNewVal ( InvoiceStatus::Carried );
			$this->invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );
			$this->invRs->Updated_By->setNewVal ( $user );

			EditRS::update ( $dbh, $this->invRs, array (
					$this->invRs->Invoice_Number
			) );
			EditRS::updateStoredVals ( $this->invRs );

			return TRUE;
		} else {
			return FALSE;
		}
	}

	/**
	 * Sums invoice line amounts and updates invoice amount total and balance
	 *
	 * @param \PDO $dbh
	 * @param string $user
	 */
	protected function updateInvoiceAmount(\PDO $dbh, $user) {
		$stmt = $dbh->prepare ( "SELECT SUM(`Amount`) FROM `invoice_line` WHERE `Deleted` = 0 AND `Invoice_Id` = :idInvoice" );
		$stmt->execute ( [':idInvoice' => $this->idInvoice] );
		$rows = $stmt->fetchAll ();

		if (count ( $rows ) == 1) {

			$newAmount = $rows [0] [0];
			$oldAmount = $this->invRs->Amount->getStoredVal ();
			$oldBalance = $this->invRs->Balance->getStoredVal ();

			$difAmount = $newAmount - $oldAmount;
			$newBalance = $oldBalance + $difAmount;

			$this->invRs->Amount->setNewVal ( $newAmount );
			$this->invRs->Balance->setNewVal ( $newBalance );
			$this->invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );
			$this->invRs->Updated_By->setNewVal ( $user );

			EditRS::update ( $dbh, $this->invRs, array (
					$this->invRs->Invoice_Number
			) );

			EditRS::updateStoredVals ( $this->invRs );
		}
	}
	/**
	 * Summary of updateInvoiceStatus
	 * @param \PDO $dbh
	 * @param mixed $username
	 * @return void
	 */
	public function updateInvoiceStatus(\PDO $dbh, $username) {
		if ($this->invRs->Amount->getStoredVal () != 0 && $this->invRs->Balance->getStoredVal () == 0) {
			$this->invRs->Status->setNewVal ( InvoiceStatus::Paid );
		} else {
			$this->invRs->Status->setNewVal ( InvoiceStatus::Unpaid );
		}

		$this->invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );
		$this->invRs->Updated_By->setNewVal ( $username );

		EditRS::update ( $dbh, $this->invRs, array (
				$this->invRs->Invoice_Number
		) );

		EditRS::updateStoredVals ( $this->invRs );
	}
	/**
	 * Summary of newInvoice
	 * @param \PDO $dbh
	 * @param mixed $amount
	 * @param mixed $soldToId
	 * @param mixed $idGroup
	 * @param mixed $orderNumber
	 * @param mixed $suborderNumber
	 * @param mixed $notes
	 * @param mixed $invoiceDate
	 * @param mixed $username
	 * @param mixed $description
	 * @param mixed $tax_exempt
	 * @return int|mixed
	 */
	public function newInvoice(\PDO $dbh, $amount, $soldToId, $idGroup, $orderNumber, $suborderNumber, $notes, $invoiceDate, $username, $description = '', $tax_exempt = 0) {
		$invRs = new InvoiceRs ();
		$invRs->Amount->setNewVal ( $amount );
		$invRs->Balance->setNewVal ( $amount );
		$invRs->Invoice_Number->setNewVal ( self::createNewInvoiceNumber ( $dbh ) );
		$invRs->Sold_To_Id->setNewVal ( $soldToId );
		$invRs->idGroup->setNewVal ( $idGroup );
		$invRs->Order_Number->setNewVal ( $orderNumber );
		$invRs->Suborder_Number->setNewVal ( $suborderNumber );
		$invRs->Notes->setNewVal ( $notes );
		$invRs->Invoice_Date->setNewVal ( $invoiceDate );
		$invRs->Status->setNewVal ( InvoiceStatus::Unpaid );
		$invRs->Description->setNewVal ( $description );
        $invRs->tax_exempt->setNewVal($tax_exempt);

		$invRs->Updated_By->setNewVal ( $username );
		$invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );

		$this->idInvoice = EditRS::insert ( $dbh, $invRs );
		$invRs->idInvoice->setNewVal ( $this->idInvoice );

		EditRS::updateStoredVals ( $invRs );

		$this->invRs = $invRs;
		$this->invoiceNum = $invRs->Invoice_Number->getStoredVal ();
		$this->delegatedStatus = '';
		$this->delegatedInvoiceNumber = '';

		return $this->idInvoice;
	}
	/**
	 * Summary of setBillDate
	 * @param \PDO $dbh
	 * @param mixed $billDT
	 * @param mixed $user
	 * @param mixed $notes
	 * @return bool
	 */
	public function setBillDate(\PDO $dbh, $billDT, $user, $notes) {
		if (is_null ( $billDT ) === FALSE) {
			$this->invRs->BillDate->setNewVal ( $billDT->format ( 'Y-m-d' ) );
			$this->invRs->BillStatus->setNewVal ( BillStatus::Billed );
		}

		if ($notes != '') {
			$this->invRs->Notes->setNewVal ( $notes );
		}

		if ($this->idInvoice > 0) {

			$this->invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );
			$this->invRs->Updated_By->setNewVal ( $user );

			EditRS::update ( $dbh, $this->invRs, array (
					$this->invRs->Invoice_Number
			) );

			EditRS::updateStoredVals ( $this->invRs );

			return TRUE;
		}

		return FALSE;
	}

	/**
	 * Summary of setEmailDate
	 * @param \PDO $dbh
	 * @param \DateTimeInterface $emailDT
	 * @param mixed $user
	 * @return bool
	 */
	public function setEmailDate(\PDO $dbh, \DateTimeInterface $emailDT, $user): bool {
		$this->invRs->EmailDate->setNewVal ( $emailDT->format ( 'Y-m-d H:i:s' ) );

		if ($this->idInvoice > 0) {

			$this->invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );
			$this->invRs->Updated_By->setNewVal ( $user );

			EditRS::update ( $dbh, $this->invRs, array (
					$this->invRs->Invoice_Number
			) );

			EditRS::updateStoredVals ( $this->invRs );

			return TRUE;
		}

		return FALSE;
	}
	
	/**
	 * Summary of setAmountToPay
	 * @param mixed $amt
	 * @return static
	 */
	public function setAmountToPay($amt) {
		$this->amountToPay = $amt;
		return $this;
	}
	/**
	 * Summary of getAmountToPay
	 * @return int|mixed
	 */
	public function getAmountToPay() {
		return $this->amountToPay;
	}

	// Call on payment only.
	/**
	 * Summary of updateInvoiceBalance
	 * @param \PDO $dbh
	 * @param mixed $paymentAmount
	 * @param mixed $user
	 * @throws PaymentException
	 * @return void
	 */
	public function updateInvoiceBalance(\PDO $dbh, $paymentAmount, $user) {
		// positive payment amounts reduce a balance.
		// Neg payments increase a bal.
		if ($this->idInvoice > 0) {

			$balAmt = $this->invRs->Balance->getStoredVal ();
			$newBal = $balAmt - $paymentAmount;

			$this->invRs->Balance->setNewVal ( $newBal );

			$attempts = $this->invRs->Payment_Attempts->getStoredVal ();
			$this->invRs->Payment_Attempts->setNewVal ( ++ $attempts );

			if ($newBal == 0) {
				$this->invRs->Status->setNewVal ( InvoiceStatus::Paid );
			} else {
				$this->invRs->Status->setNewVal ( InvoiceStatus::Unpaid );
			}

			$this->invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );
			$this->invRs->Updated_By->setNewVal ( $user );

			EditRS::update ( $dbh, $this->invRs, array (
					$this->invRs->idInvoice
			) );
			EditRS::updateStoredVals ( $this->invRs );
		} else {
			throw new PaymentException( 'Cannot make payments on a blank invoice record.  ' );
		}
	}
	/**
	 * Summary of unwindCarriedInv
	 * @param \PDO $dbh
	 * @param mixed $id
	 * @param mixed $invIds
	 * @return void
	 */
	protected function unwindCarriedInv(\PDO $dbh, $id, &$invIds) {
		$stmt = $dbh->prepare ( "SELECT `idInvoice` FROM `invoice` WHERE `Delegated_Invoice_Id` = :id" );
		$stmt->execute ( [':id' => $id] );
		$rows = $stmt->fetchAll ( \PDO::FETCH_NUM );

		foreach ( $rows as $r ) {

			$invIds [] = $r [0];
			$this->unwindCarriedInv ( $dbh, $r [0], $invIds );
		}
	}
	/**
	 * Summary of deleteCarriedInvoice
	 * @param \PDO $dbh
	 * @param mixed $user
	 * @throws PaymentException
	 * @return bool
	 */
	protected function deleteCarriedInvoice(\PDO $dbh, $user) {
		if ($this->invRs->Carried_Amount->getStoredVal () == 0) {
			throw new PaymentException( 'This invoice has no carried amount. ' );
		}

		// Get all the carried invoices
		$invIds = array ();
		$this->unwindCarriedInv ( $dbh, $this->idInvoice, $invIds );

		$idPlaceholders = [];
		$idParams = [];
		foreach ( $invIds as $idx => $a ) {

			if ($a != 0) {
				$ph = ':id' . $idx;
				$idPlaceholders [] = $ph;
				$idParams [$ph] = $a;
			}
		}

		$query = "SELECT COUNT(`p`.`idPayment`)
FROM `payment` `p` JOIN `payment_invoice` `pi` ON `p`.`idPayment` = `pi`.`Payment_Id` AND `p`.`Status_Code` = 's' AND `p`.`Is_Refund` = 0
WHERE `pi`.`Invoice_Id` IN (" . implode ( ',', $idPlaceholders ) . ")";

		$stmn = $dbh->prepare ( $query );
		$stmn->execute ( $idParams );
		$rows = $stmn->fetchAll ( \PDO::FETCH_NUM );

		if (count ( $rows ) > 0 && $rows [0] [0] > 0) {
			throw new PaymentException( 'Unpaid or partially paid invoices cannot be deleted. Remove the payments first.' );
		}

		$bolDeld = TRUE;
		foreach ( $invIds as $id ) {

			if ($this->_deleteInvoice ( $dbh, $id, $user ) === FALSE) {
				$bolDeld = FALSE;
			}
		}

		// Dekete delegated invoice
		if ($bolDeld) {
			return $this->deleteMe ( $dbh, $user );
		}

		return FALSE;
	}
 /**
  * Summary of deleteInvoice
  * @param \PDO $dbh
  * @param mixed $user
  * @throws PaymentException
  * @return mixed
  */
	public function deleteInvoice(\PDO $dbh, $user) {

		//
		if ($this->invRs->Carried_Amount->getStoredVal () != 0) {
			return $this->deleteCarriedInvoice ( $dbh, $user );
		}

		switch ($this->getStatus ()) {

			case InvoiceStatus::Paid :

				if ($this->getAmount () == 0) {
					// Delete any 0-amount CASH payment records...
					$dbh->prepare ( "CALL `delete_Invoice_payments`(:idInvoice, :paymentMethod);" )
						->execute ( [':idInvoice' => $this->idInvoice, ':paymentMethod' => PaymentMethod::Cash] );
				}

				if ($this->countPayments ( $dbh ) == 0) {
					return $this->deleteMe ( $dbh, $user );
				}

				break;

			case InvoiceStatus::Unpaid :

				if ($this->getAmount () != 0 && $this->getBalance () != $this->getAmount ()) {
					throw new PaymentException( 'Partially paid invoices cannot be deleted. Remove the payments first.' );
				}

				$lines = $this->getLines ( $dbh );

				foreach ( $lines as $l ) {

					if ($l->getItemId () == ItemId::LodgingMOA && $this->is3rdParty ( $dbh, $this->getSoldToId () ) && $l->getAmount () > 0) {

						$moaAmt = Registration::loadLodgingBalance ( $dbh, $this->getIdGroup () );

						if ($l->getAmount () > $moaAmt) {
							throw new PaymentException( 'Cannot delete.  The Money On Account (MOA) balance for this guest is not enough: ' . number_format ( $moaAmt, 2 ) );
						}
					}
				}

				return $this->deleteMe ( $dbh, $user );
		}

		throw new PaymentException( 'Only unpaid invoices can be deleted. ' );
	}
	/**
	 * Summary of deleteMe
	 * @param \PDO $dbh
	 * @param mixed $user
	 * @return bool
	 */
	protected function deleteMe(\PDO $dbh, $user) {
		$result = $this->_deleteInvoice ( $dbh, $this->idInvoice, $user );

		if ($result) {
			$this->loadInvoice ( $dbh, $this->idInvoice );
		}

		return $result;
	}
	/**
	 * Summary of _deleteInvoice
	 * @param \PDO $dbh
	 * @param mixed $id
	 * @param mixed $user
	 * @return bool
	 */
	private function _deleteInvoice(\PDO $dbh, $id, $user) {
		if ($id > 0) {

			// Deleted's default stored value is 0, so setting 1 is always written
			$invRs = new InvoiceRS ();
			$invRs->idInvoice->setStoredVal ( $id );
			$invRs->Deleted->setNewVal ( 1 );
			$invRs->Last_Updated->setNewVal ( date ( 'Y-m-d H:i:s' ) );
			$invRs->Updated_By->setNewVal ( $user );
			EditRS::update ( $dbh, $invRs, array (
					$invRs->idInvoice
			) );

			// all of the invoice's lines
			$ilRs = new InvoiceLineRS ();
			$ilRs->Invoice_Id->setStoredVal ( $id );
			$ilRs->Deleted->setNewVal ( 1 );
			EditRS::update ( $dbh, $ilRs, array (
					$ilRs->Invoice_Id
			) );

			return TRUE;
		}

		return FALSE;
	}
	/**
	 * Summary of is3rdParty
	 * @param \PDO $dbh
	 * @param mixed $idName
	 * @return bool
	 */
	protected function is3rdParty(\PDO $dbh, $idName) {
		$stmt = $dbh->prepare ( "SELECT COUNT(*) FROM `name_volunteer2` WHERE `idName` = :idName AND `Vol_Category` = 'Vol_Type' AND `Vol_Code` = :volCode AND `Vol_Status` = :volStatus" );
		$stmt->execute ( [':idName' => $idName, ':volCode' => VolMemberType::ReferralAgent, ':volStatus' => VolStatus::Active] );
		$rows = $stmt->fetchAll ( \PDO::FETCH_NUM );

		if (count ( $rows ) > 0 && $rows [0] [0] > 0) {
			return TRUE;
		}

		return FALSE;
	}
	/**
	 * Summary of countPayments
	 * @param \PDO $dbh
	 * @return mixed
	 */
	protected function countPayments(\PDO $dbh) {
		$cnt = 0;
		$stmt = $dbh->prepare ( "SELECT COUNT(*) FROM `payment_invoice` `pi` WHERE `pi`.`Invoice_Id` = :idInvoice" );
		$stmt->execute ( [':idInvoice' => $this->idInvoice] );
		$rows = $stmt->fetchAll ( \PDO::FETCH_NUM );

		if (count ( $rows ) > 0) {
			$cnt = $rows [0] [0];
		}

		return $cnt;
	}
	/**
	 * Summary of createNewInvoiceNumber
	 * @param \PDO $dbh
	 * @return mixed
	 */
	private function createNewInvoiceNumber(\PDO $dbh) {
		return Common::incCounter ( $dbh, 'invoice' );
	}
	/**
	 * Summary of getIdInvoice
	 * @return mixed
	 */
	public function getIdInvoice() {
		return $this->invRs->idInvoice->getStoredVal ();
	}
	/**
	 * Summary of getInvoiceNumber
	 * @return mixed
	 */
	public function getInvoiceNumber() {
		return $this->invRs->Invoice_Number->getStoredVal ();
	}
	/**
	 * Summary of getAmount
	 * @return mixed
	 */
	public function getAmount() {
		return $this->invRs->Amount->getStoredVal ();
	}
	/**
	 * Summary of getBalance
	 * @return mixed
	 */
	public function getBalance() {
		return $this->invRs->Balance->getStoredVal();
	}
	/**
	 * Summary of getDate
	 * @return mixed
	 */
	public function getDate() {
		return $this->invRs->Invoice_Date->getStoredVal();
	}
	/**
	 * Summary of getNotes
	 * @return mixed
	 */
	public function getNotes() {
		return $this->invRs->Notes->getStoredVal();
	}
	/**
	 * Summary of getStatus
	 * @return mixed
	 */
	public function getStatus() {
		return $this->invRs->Status->getStoredVal();
	}
	/**
	 * Summary of getPayAttemtps
	 * @return mixed
	 */
	public function getPayAttemtps() {
		return $this->invRs->Payment_Attempts->getStoredVal();
	}
	/**
	 * Summary of getSoldToId
	 * @return mixed
	 */
	public function getSoldToId() {
		return $this->invRs->Sold_To_Id->getStoredVal();
	}
	/**
	 * Summary of setSoldToId
	 * @param mixed $id
	 * @return static
	 */
	public function setSoldToId($id) {
		$this->invRs->Sold_To_Id->setNewVal($id);
		return $this;
	}
	/**
	 * Summary of getIdGroup
	 * @return mixed
	 */
	public function getIdGroup() {
		return $this->invRs->idGroup->getStoredVal();
	}
	/**
	 * Summary of getOrderNumber
	 * @return mixed
	 */
	public function getOrderNumber() {
		return $this->invRs->Order_Number->getStoredVal();
	}
	/**
	 * Summary of getSuborderNumber
	 * @return mixed
	 */
	public function getSuborderNumber() {
		return $this->invRs->Suborder_Number->getStoredVal();
	}
	/**
	 * Summary of getDelegatedInvoiceNumber
	 * @return mixed|string
	 */
	public function getDelegatedInvoiceNumber() {
		return $this->delegatedInvoiceNumber;
	}
	/**
	 * Summary of getDelegatedStatus
	 * @return mixed|string
	 */
	public function getDelegatedStatus() {
		return $this->delegatedStatus;
	}
	/**
	 * Summary of getInvoiceNotes
	 * @return mixed
	 */
	public function getInvoiceNotes() {
		return $this->invRs->Notes->getStoredVal();
	}
	/**
	 * Summary of getBillDate
	 * @return mixed
	 */
	public function getBillDate() {
		return $this->invRs->BillDate->getStoredVal();
	}
	/**
	 * Summary of getDescription
	 * @return mixed
	 */
	public function getDescription() {
		return $this->invRs->Description->getStoredVal();
	}
	/**
	 * Summary of setDescription
	 * @param mixed $desc
	 * @return static
	 */
	public function setDescription($desc) {
		$this->invRs->Description->setNewVal($desc);
		return $this;
	}
	/**
	 * Summary of setDelegatedInvoiceNumber
	 * @param mixed $delegatedInvoiceNumber
	 * @return static
	 */
	public function setDelegatedInvoiceNumber($delegatedInvoiceNumber) {
		$this->delegatedInvoiceNumber = $delegatedInvoiceNumber;
		return $this;
	}
	/**
	 * Summary of setDelegatedStatus
	 * @param mixed $delegatedStatus
	 * @return static
	 */
	public function setDelegatedStatus($delegatedStatus) {
		$this->delegatedStatus = $delegatedStatus;
		return $this;
	}
	/**
	 * Summary of getInvRecordSet
	 * @return InvoiceRS
	 */
	public function getInvRecordSet(): InvoiceRS {
		return $this->invRs;
	}
	/**
	 * Summary of isDeleted
	 * @return bool
	 */
	public function isDeleted(): bool {
		if ($this->invRs->Deleted->getStoredVal() == 0) {
			return FALSE;
		} else {
			return TRUE;
		}
	}
}