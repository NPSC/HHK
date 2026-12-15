<?php
namespace HHK\SysConst;

/**
 * AccountingBasis.php
 *
 * Values of the AccountingBasis site setting (gen_lookups Accounting_Basis): how the house reports taxes.
 *
 * @license   MIT
 * @link      https://github.com/NPSC/HHK
 */

class AccountingBasis {
    /** Tax is owed on what is collected: a waive reduces the tax charged. */
    const Cash = 'c';

    /** Tax is owed on what is billed: tax stays as billed and a waive line covers its unpaid share. */
    const Accrual = 'a';
}
