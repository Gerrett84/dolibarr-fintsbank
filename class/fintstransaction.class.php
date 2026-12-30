<?php
/* Copyright (C) 2024 FinTS Bank Module
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/fintstransaction.class.php
 * \ingroup    fintsbank
 * \brief      FinTS Transaction management class
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonobject.class.php';

/**
 * Class FintsTransaction - Manages imported bank transactions
 */
class FintsTransaction extends CommonObject
{
    /**
     * @var DoliDB Database handler
     */
    public $db;

    /**
     * @var string Element type
     */
    public $element = 'fintstransaction';

    /**
     * @var string Table name
     */
    public $table_element = 'fintsbank_transaction';

    // Fields
    public $fk_fintsbank_account;
    public $fk_bank_line;
    public $transaction_id;
    public $booking_date;
    public $value_date;
    public $amount;
    public $currency = 'EUR';
    public $name;
    public $iban;
    public $bic;
    public $description;
    public $booking_text;
    public $primanota;
    public $end_to_end_id;
    public $mandate_id;
    public $creditor_id;
    public $raw_data;
    public $status = 'new';
    public $fk_facture;
    public $fk_societe;
    public $date_import;
    public $date_match;

    // Status constants
    const STATUS_NEW = 'new';
    const STATUS_MATCHED = 'matched';
    const STATUS_IMPORTED = 'imported';
    const STATUS_IGNORED = 'ignored';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct($db)
    {
        $this->db = $db;
    }

    /**
     * Create transaction record
     *
     * @return int <0 if KO, >0 if OK
     */
    public function create()
    {
        global $conf;

        $sql = "INSERT INTO ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " (fk_fintsbank_account, transaction_id, booking_date, value_date, amount, currency,";
        $sql .= " name, iban, bic, description, booking_text, end_to_end_id, raw_data, status, date_import, entity)";
        $sql .= " VALUES (";
        $sql .= " ".(int)$this->fk_fintsbank_account.",";
        $sql .= " '".$this->db->escape($this->transaction_id)."',";
        $sql .= " '".$this->db->idate($this->booking_date)."',";
        $sql .= " ".($this->value_date ? "'".$this->db->idate($this->value_date)."'" : "NULL").",";
        $sql .= " ".(float)$this->amount.",";
        $sql .= " '".$this->db->escape($this->currency)."',";
        $sql .= " ".($this->name ? "'".$this->db->escape($this->name)."'" : "NULL").",";
        $sql .= " ".($this->iban ? "'".$this->db->escape($this->iban)."'" : "NULL").",";
        $sql .= " ".($this->bic ? "'".$this->db->escape($this->bic)."'" : "NULL").",";
        $sql .= " ".($this->description ? "'".$this->db->escape($this->description)."'" : "NULL").",";
        $sql .= " ".($this->booking_text ? "'".$this->db->escape($this->booking_text)."'" : "NULL").",";
        $sql .= " ".($this->end_to_end_id ? "'".$this->db->escape($this->end_to_end_id)."'" : "NULL").",";
        $sql .= " ".($this->raw_data ? "'".$this->db->escape($this->raw_data)."'" : "NULL").",";
        $sql .= " '".$this->db->escape($this->status)."',";
        $sql .= " '".$this->db->idate(dol_now())."',";
        $sql .= " ".(int)$conf->entity;
        $sql .= ")";

        $resql = $this->db->query($sql);
        if ($resql) {
            $this->id = $this->db->last_insert_id(MAIN_DB_PREFIX.$this->table_element);
            return $this->id;
        } else {
            $this->error = $this->db->lasterror();
            return -1;
        }
    }

    /**
     * Fetch transaction by ID
     *
     * @param int $id Row ID
     * @return int <0 if KO, >0 if OK, 0 if not found
     */
    public function fetch($id)
    {
        $sql = "SELECT * FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE rowid = ".(int)$id;

        $resql = $this->db->query($sql);
        if ($resql) {
            $obj = $this->db->fetch_object($resql);
            if ($obj) {
                $this->id = $obj->rowid;
                $this->fk_fintsbank_account = $obj->fk_fintsbank_account;
                $this->fk_bank_line = $obj->fk_bank_line;
                $this->transaction_id = $obj->transaction_id;
                $this->booking_date = $this->db->jdate($obj->booking_date);
                $this->value_date = $this->db->jdate($obj->value_date);
                $this->amount = $obj->amount;
                $this->currency = $obj->currency;
                $this->name = $obj->name;
                $this->iban = $obj->iban;
                $this->bic = $obj->bic;
                $this->description = $obj->description;
                $this->booking_text = $obj->booking_text;
                $this->end_to_end_id = $obj->end_to_end_id;
                $this->raw_data = $obj->raw_data;
                $this->status = $obj->status;
                $this->fk_facture = $obj->fk_facture;
                $this->fk_societe = $obj->fk_societe;
                $this->date_import = $this->db->jdate($obj->date_import);
                $this->date_match = $this->db->jdate($obj->date_match);

                $this->db->free($resql);
                return 1;
            }
            return 0;
        }
        $this->error = $this->db->lasterror();
        return -1;
    }

    /**
     * Check if transaction already exists
     *
     * @param string $transactionId Transaction ID
     * @param int $accountId FinTS account ID
     * @return bool True if exists
     */
    public function fetchByTransactionId($transactionId, $accountId)
    {
        $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE transaction_id = '".$this->db->escape($transactionId)."'";
        $sql .= " AND fk_fintsbank_account = ".(int)$accountId;

        $resql = $this->db->query($sql);
        if ($resql && $this->db->num_rows($resql) > 0) {
            $obj = $this->db->fetch_object($resql);
            return $this->fetch($obj->rowid) > 0;
        }
        return false;
    }

    /**
     * Update transaction status
     *
     * @param string $status New status
     * @return int <0 if KO, >0 if OK
     */
    public function setStatus($status)
    {
        $sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " SET status = '".$this->db->escape($status)."'";
        if ($status == self::STATUS_MATCHED || $status == self::STATUS_IMPORTED) {
            $sql .= ", date_match = '".$this->db->idate(dol_now())."'";
        }
        $sql .= " WHERE rowid = ".(int)$this->id;

        if ($this->db->query($sql)) {
            $this->status = $status;
            return 1;
        }
        return -1;
    }

    /**
     * Link to invoice
     *
     * @param int $fk_facture Invoice ID
     * @return int <0 if KO, >0 if OK
     */
    public function linkToInvoice($fk_facture)
    {
        $sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " SET fk_facture = ".(int)$fk_facture;
        // Only change status to matched if not already imported
        if ($this->status != self::STATUS_IMPORTED) {
            $sql .= ", status = 'matched'";
        }
        $sql .= ", date_match = '".$this->db->idate(dol_now())."'";
        $sql .= " WHERE rowid = ".(int)$this->id;

        if ($this->db->query($sql)) {
            $this->fk_facture = $fk_facture;
            if ($this->status != self::STATUS_IMPORTED) {
                $this->status = 'matched';
            }
            return 1;
        }
        return -1;
    }

    /**
     * Link to third party
     *
     * @param int $fk_societe Third party ID
     * @return int <0 if KO, >0 if OK
     */
    public function linkToThirdParty($fk_societe)
    {
        $sql = "UPDATE ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " SET fk_societe = ".(int)$fk_societe;
        $sql .= " WHERE rowid = ".(int)$this->id;

        if ($this->db->query($sql)) {
            $this->fk_societe = $fk_societe;
            return 1;
        }
        return -1;
    }

    /**
     * Get transactions for an account
     *
     * @param int $accountId FinTS account ID
     * @param string $status Filter by status (optional)
     * @param int $limit Limit results
     * @param int $offset Offset
     * @return array Array of FintsTransaction objects
     */
    public function fetchByAccount($accountId, $status = '', $limit = 100, $offset = 0)
    {
        global $conf;

        $transactions = array();

        $sql = "SELECT rowid FROM ".MAIN_DB_PREFIX.$this->table_element;
        $sql .= " WHERE fk_fintsbank_account = ".(int)$accountId;
        $sql .= " AND entity = ".(int)$conf->entity;
        if ($status) {
            $sql .= " AND status = '".$this->db->escape($status)."'";
        }
        $sql .= " ORDER BY booking_date DESC, rowid DESC";
        $sql .= " LIMIT ".(int)$limit." OFFSET ".(int)$offset;

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $trans = new FintsTransaction($this->db);
                $trans->fetch($obj->rowid);
                $transactions[] = $trans;
            }
        }

        return $transactions;
    }

    /**
     * Try to auto-match transaction with an invoice
     * Matches by amount and optionally by reference in description
     *
     * @param float $tolerance Amount tolerance (default 0.01)
     * @return int Invoice ID if matched, 0 if no match
     */
    public function autoMatch($tolerance = 0.01)
    {
        global $conf;

        // Search for unpaid invoices with matching amount
        if ($this->amount > 0) {
            // Customer invoice (incoming payment)
            $sql = "SELECT f.rowid, f.ref, f.total_ttc, f.ref_client";
            $sql .= " FROM ".MAIN_DB_PREFIX."facture as f";
            $sql .= " WHERE f.entity = ".(int)$conf->entity;
            $sql .= " AND f.fk_statut = 1"; // Validated
            $sql .= " AND f.paye = 0"; // Not paid
            $sql .= " AND ABS(f.total_ttc - ".(float)$this->amount.") < ".(float)$tolerance;
        } else {
            // Supplier invoice (outgoing payment)
            $sql = "SELECT f.rowid, f.ref, f.total_ttc, f.ref_supplier as ref_client";
            $sql .= " FROM ".MAIN_DB_PREFIX."facture_fourn as f";
            $sql .= " WHERE f.entity = ".(int)$conf->entity;
            $sql .= " AND f.fk_statut = 1"; // Validated
            $sql .= " AND f.paye = 0"; // Not paid
            $sql .= " AND ABS(f.total_ttc - ".abs((float)$this->amount).") < ".(float)$tolerance;
        }

        $resql = $this->db->query($sql);
        if ($resql) {
            $matches = array();
            while ($obj = $this->db->fetch_object($resql)) {
                $score = 0;

                // Check if invoice ref appears in description
                if ($this->description && $obj->ref) {
                    if (stripos($this->description, $obj->ref) !== false) {
                        $score += 100;
                    }
                }

                // Check if client ref appears in description
                if ($this->description && $obj->ref_client) {
                    if (stripos($this->description, $obj->ref_client) !== false) {
                        $score += 50;
                    }
                }

                // Check if end-to-end ID matches invoice ref
                if ($this->end_to_end_id && $obj->ref) {
                    if (stripos($this->end_to_end_id, $obj->ref) !== false) {
                        $score += 80;
                    }
                }

                $matches[] = array('id' => $obj->rowid, 'ref' => $obj->ref, 'score' => $score);
            }

            // Sort by score descending
            usort($matches, function($a, $b) {
                return $b['score'] - $a['score'];
            });

            // Return best match if score > 0, or first exact amount match
            if (!empty($matches)) {
                if ($matches[0]['score'] > 0) {
                    return $matches[0]['id'];
                }
                // Only one exact amount match = good enough
                if (count($matches) == 1) {
                    return $matches[0]['id'];
                }
            }
        }

        return 0;
    }

    /**
     * Get potential invoice matches for manual selection
     *
     * @param float $tolerance Amount tolerance
     * @param int $limit Max results
     * @return array Array of potential matches
     */
    public function getPotentialMatches($tolerance = 5.0, $limit = 20)
    {
        global $conf;

        $matches = array();

        // For positive amounts, search customer invoices
        if ($this->amount > 0) {
            $sql = "SELECT f.rowid, f.ref, f.ref_client, f.total_ttc, f.datef,";
            $sql .= " s.nom as thirdparty_name";
            $sql .= " FROM ".MAIN_DB_PREFIX."facture as f";
            $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON f.fk_soc = s.rowid";
            $sql .= " WHERE f.entity = ".(int)$conf->entity;
            $sql .= " AND f.fk_statut = 1"; // Validated
            $sql .= " AND f.paye = 0"; // Not paid
            $sql .= " AND ABS(f.total_ttc - ".(float)$this->amount.") < ".(float)$tolerance;
            $sql .= " ORDER BY ABS(f.total_ttc - ".(float)$this->amount.") ASC";
            $sql .= " LIMIT ".(int)$limit;
        } else {
            // For negative amounts, search supplier invoices
            $sql = "SELECT f.rowid, f.ref, f.ref_supplier as ref_client, f.total_ttc, f.datef,";
            $sql .= " s.nom as thirdparty_name";
            $sql .= " FROM ".MAIN_DB_PREFIX."facture_fourn as f";
            $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe as s ON f.fk_soc = s.rowid";
            $sql .= " WHERE f.entity = ".(int)$conf->entity;
            $sql .= " AND f.fk_statut = 1"; // Validated
            $sql .= " AND f.paye = 0"; // Not paid
            $sql .= " AND ABS(f.total_ttc - ".abs((float)$this->amount).") < ".(float)$tolerance;
            $sql .= " ORDER BY ABS(f.total_ttc - ".abs((float)$this->amount).") ASC";
            $sql .= " LIMIT ".(int)$limit;
        }

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $matches[] = array(
                    'id' => $obj->rowid,
                    'ref' => $obj->ref,
                    'ref_client' => $obj->ref_client,
                    'amount' => $obj->total_ttc,
                    'date' => $obj->datef,
                    'thirdparty' => $obj->thirdparty_name,
                    'type' => $this->amount > 0 ? 'customer' : 'supplier'
                );
            }
        }

        return $matches;
    }

    /**
     * Get split invoice assignments for this transaction
     *
     * @return array
     */
    public function getInvoiceAssignments()
    {
        $assignments = array();

        $sql = "SELECT rowid, fk_facture, invoice_type, amount, fk_paiement";
        $sql .= " FROM ".MAIN_DB_PREFIX."fintsbank_transaction_invoice";
        $sql .= " WHERE fk_transaction = ".(int)$this->id;

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                if ($obj->invoice_type === 'supplier') {
                    $sql2 = "SELECT f.ref, s.nom as thirdparty_name, f.total_ttc as invoice_amount";
                    $sql2 .= " FROM ".MAIN_DB_PREFIX."facture_fourn f";
                    $sql2 .= " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON f.fk_soc = s.rowid";
                    $sql2 .= " WHERE f.rowid = ".(int)$obj->fk_facture;
                } else {
                    $sql2 = "SELECT f.ref, s.nom as thirdparty_name, f.total_ttc as invoice_amount";
                    $sql2 .= " FROM ".MAIN_DB_PREFIX."facture f";
                    $sql2 .= " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON f.fk_soc = s.rowid";
                    $sql2 .= " WHERE f.rowid = ".(int)$obj->fk_facture;
                }
                $resql2 = $this->db->query($sql2);
                $inv = ($resql2) ? $this->db->fetch_object($resql2) : null;

                $assignments[] = array(
                    'id' => $obj->rowid,
                    'fk_facture' => $obj->fk_facture,
                    'invoice_type' => $obj->invoice_type,
                    'amount' => $obj->amount,
                    'fk_paiement' => $obj->fk_paiement,
                    'ref' => $inv ? $inv->ref : '',
                    'thirdparty' => $inv ? $inv->thirdparty_name : '',
                    'invoice_amount' => $inv ? $inv->invoice_amount : 0,
                );
            }
        }
        return $assignments;
    }

    /**
     * Clear all split invoice assignments for this transaction
     *
     * @return int <0 KO, 1 OK
     */
    /**
     * Amount of the transaction already assigned to invoices
     *
     * @return float
     */
    public function getAssignedAmount()
    {
        $res = $this->db->query("SELECT COUNT(*) AS nb, COALESCE(SUM(amount), 0) AS total FROM ".MAIN_DB_PREFIX."fintsbank_transaction_invoice WHERE fk_transaction = ".(int) $this->id);
        $o = $res ? $this->db->fetch_object($res) : null;
        if ($o && (int) $o->nb > 0) {
            return round((float) $o->total, 2);
        }
        // Matches from before 2.3.3 have no assignment rows and always used the full amount
        return ($this->status == 'matched' && $this->fk_facture > 0) ? round(abs((float) $this->amount), 2) : 0.0;
    }

    /**
     * Amount of the transaction not yet assigned to invoices
     *
     * @return float
     */
    public function getRemainingAmount()
    {
        return round(abs((float) $this->amount) - $this->getAssignedAmount(), 2);
    }

    /**
     * Delete all invoice assignment rows of this transaction
     *
     * @return int
     */
    public function clearInvoiceAssignments()
    {
        $sql = "DELETE FROM ".MAIN_DB_PREFIX."fintsbank_transaction_invoice WHERE fk_transaction = ".(int)$this->id;
        return $this->db->query($sql) ? 1 : -1;
    }

    /**
     * Search open invoices (customer + supplier) by ref or thirdparty name
     *
     * @param string $query Search term
     * @param int $limit Max results
     * @return array
     */
    public function searchInvoices($query, $limit = 20)
    {
        global $conf;

        $esc = '%'.$this->db->escape($query).'%';
        $matches = array();

        // Customer invoices (fk_statut=1 validated, paye=0 unpaid)
        $sql = "SELECT f.rowid, f.ref, f.ref_client, f.total_ttc, f.datef, s.nom as thirdparty_name,";
        $sql .= " COALESCE((SELECT SUM(pf.amount) FROM ".MAIN_DB_PREFIX."paiement_facture pf WHERE pf.fk_facture = f.rowid), 0) as amount_paid";
        $sql .= " FROM ".MAIN_DB_PREFIX."facture f";
        $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON f.fk_soc = s.rowid";
        $sql .= " WHERE f.entity = ".(int)$conf->entity." AND f.fk_statut = 1 AND f.paye = 0";
        $sql .= " AND (f.ref LIKE '".$esc."' OR f.ref_client LIKE '".$esc."' OR s.nom LIKE '".$esc."')";
        $sql .= " ORDER BY f.datef DESC LIMIT ".(int)$limit;

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $remaining = round($obj->total_ttc - $obj->amount_paid, 8);
                $matches[] = array(
                    'id' => $obj->rowid,
                    'ref' => $obj->ref,
                    'ref_client' => $obj->ref_client,
                    'amount' => $obj->total_ttc,
                    'amount_remaining' => $remaining,
                    'date' => $obj->datef,
                    'thirdparty' => $obj->thirdparty_name,
                    'type' => 'customer',
                );
            }
        }

        // Supplier invoices (fk_statut=1 validated, paye=0 unpaid)
        $sql = "SELECT f.rowid, f.ref, f.ref_supplier as ref_client, f.total_ttc, f.datef, s.nom as thirdparty_name,";
        $sql .= " COALESCE((SELECT SUM(pf.amount) FROM ".MAIN_DB_PREFIX."paiementfourn_facturefourn pf WHERE pf.fk_facturefourn = f.rowid), 0) as amount_paid";
        $sql .= " FROM ".MAIN_DB_PREFIX."facture_fourn f";
        $sql .= " LEFT JOIN ".MAIN_DB_PREFIX."societe s ON f.fk_soc = s.rowid";
        $sql .= " WHERE f.entity = ".(int)$conf->entity." AND f.fk_statut = 1 AND f.paye = 0";
        $sql .= " AND (f.ref LIKE '".$esc."' OR f.ref_supplier LIKE '".$esc."' OR s.nom LIKE '".$esc."')";
        $sql .= " ORDER BY f.datef DESC LIMIT ".(int)$limit;

        $resql = $this->db->query($sql);
        if ($resql) {
            while ($obj = $this->db->fetch_object($resql)) {
                $remaining = round($obj->total_ttc - $obj->amount_paid, 8);
                $matches[] = array(
                    'id' => $obj->rowid,
                    'ref' => $obj->ref,
                    'ref_client' => $obj->ref_client,
                    'amount' => $obj->total_ttc,
                    'amount_remaining' => $remaining,
                    'date' => $obj->datef,
                    'thirdparty' => $obj->thirdparty_name,
                    'type' => 'supplier',
                );
            }
        }

        // Sort combined results by date descending
        usort($matches, function($a, $b) {
            return strcmp($b['date'], $a['date']);
        });

        return array_slice($matches, 0, $limit);
    }

    /**
     * Get status label
     *
     * @param string $status Status code
     * @return string HTML badge
     */
    public static function getStatusLabel($status)
    {
        global $langs;
        $langs->load('fintsbank@fintsbank');

        switch ($status) {
            case self::STATUS_NEW:
                return '<span class="badge badge-status0">'.$langs->trans("StatusNew").'</span>';
            case self::STATUS_MATCHED:
                return '<span class="badge badge-status4">'.$langs->trans("StatusMatched").'</span>';
            case self::STATUS_IMPORTED:
                return '<span class="badge badge-status6">'.$langs->trans("StatusImported").'</span>';
            case self::STATUS_IGNORED:
                return '<span class="badge badge-status5">'.$langs->trans("StatusIgnored").'</span>';
            default:
                return '<span class="badge badge-status0">'.$status.'</span>';
        }
    }

    /**
     * Mark the bank line as reconciled: it came from the bank itself and now has its invoice.
     * The statement number starts with FINTS-, which tells our mark from a manual one.
     *
     * @param User $user User
     * @return int 1 done, 0 nothing to do, <0 on error ($this->error set)
     */
    public function reconcileBankLine($user)
    {
        require_once DOL_DOCUMENT_ROOT.'/compta/bank/class/account.class.php';

        $line = new AccountLine($this->db);
        if (!($this->fk_bank_line > 0) || $line->fetch($this->fk_bank_line) <= 0 || $line->rappro) {
            return 0;
        }
        if (empty($line->num_releve)) {
            $line->num_releve = 'FINTS-'.dol_print_date($this->booking_date, '%Y-%m-%d');
        }
        if ($line->update_conciliation($user, 0, 1) < 0) {
            $this->error = implode(', ', $line->errors);
            return -1;
        }
        return 1;
    }

    /**
     * Remove the payments this transaction created (when a match is undone), so the
     * invoices are open again and a new assignment does not pay them twice. The bank
     * line itself is kept. Refused when the bank line is reconciled or already
     * transferred to accounting.
     *
     * @param User $user User
     * @return int Number of removed payments, <0 on error ($this->error set)
     */
    public function revertPayments($user)
    {
        require_once DOL_DOCUMENT_ROOT.'/compta/facture/class/facture.class.php';
        require_once DOL_DOCUMENT_ROOT.'/fourn/class/fournisseur.facture.class.php';

        $bankLine = (int) $this->fk_bank_line;
        $payments = array(); // id => 'customer'|'supplier'

        $res = $this->db->query("SELECT fk_paiement, invoice_type FROM ".MAIN_DB_PREFIX."fintsbank_transaction_invoice WHERE fk_transaction = ".(int) $this->id." AND fk_paiement > 0");
        while ($res && ($o = $this->db->fetch_object($res))) {
            $payments[(int) $o->fk_paiement] = ($o->invoice_type === 'supplier') ? 'supplier' : 'customer';
        }
        if ($bankLine > 0) {
            $chk = $this->db->query("SELECT rappro, num_releve FROM ".MAIN_DB_PREFIX."bank WHERE rowid = ".$bankLine);
            // Our own FINTS- mark is lifted again below, a manual reconciliation stays untouched
            if ($chk && ($o = $this->db->fetch_object($chk)) && (int) $o->rappro > 0) {
                $ownMark = strpos((string) $o->num_releve, 'FINTS-') === 0;
            }
            if (!empty($o->rappro) && empty($ownMark)) {
                $this->error = 'BankLineReconciled';
                return -1;
            }
            $chk = $this->db->query("SELECT COUNT(*) AS nb FROM ".MAIN_DB_PREFIX."accounting_bookkeeping WHERE doc_type = 'bank' AND fk_doc = ".$bankLine);
            if ($chk && ($o = $this->db->fetch_object($chk)) && (int) $o->nb > 0) {
                $this->error = 'BankLineInAccounting';
                return -1;
            }
            $res = $this->db->query("SELECT url_id, type FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".$bankLine." AND type IN ('payment', 'payment_supplier')");
            while ($res && ($o = $this->db->fetch_object($res))) {
                $payments[(int) $o->url_id] = ($o->type === 'payment_supplier') ? 'supplier' : 'customer';
            }
        }

        $removed = 0;
        $this->db->begin();
        if (!empty($ownMark) && !getDolGlobalInt('FINTSBANK_AUTO_RECONCILE')) {
            // With the setting on, imported lines stay reconciled with or without invoice
            if (!$this->db->query("UPDATE ".MAIN_DB_PREFIX."bank SET rappro = 0, num_releve = NULL, fk_user_rappro = NULL WHERE rowid = ".$bankLine)) {
                $this->db->rollback();
                $this->error = $this->db->lasterror();
                return -1;
            }
        }
        foreach ($payments as $pid => $type) {
            $linkTable = ($type === 'supplier') ? 'paiementfourn_facturefourn' : 'paiement_facture';
            $payTable = ($type === 'supplier') ? 'paiementfourn' : 'paiement';
            $invCol = ($type === 'supplier') ? 'fk_facturefourn' : 'fk_facture';
            $payCol = ($type === 'supplier') ? 'fk_paiementfourn' : 'fk_paiement';
            $urlType = ($type === 'supplier') ? 'payment_supplier' : 'payment';

            $invoices = array();
            $res = $this->db->query("SELECT ".$invCol." AS fid FROM ".MAIN_DB_PREFIX.$linkTable." WHERE ".$payCol." = ".(int) $pid);
            while ($res && ($o = $this->db->fetch_object($res))) {
                $invoices[] = (int) $o->fid;
            }

            $ok = $this->db->query("DELETE FROM ".MAIN_DB_PREFIX.$linkTable." WHERE ".$payCol." = ".(int) $pid)
                && $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."bank_url WHERE url_id = ".(int) $pid." AND type = '".$urlType."'")
                && $this->db->query("DELETE FROM ".MAIN_DB_PREFIX.$payTable." WHERE rowid = ".(int) $pid);
            if (!$ok) {
                $this->db->rollback();
                $this->error = $this->db->lasterror();
                return -1;
            }
            $removed++;

            foreach ($invoices as $fid) {
                $inv = ($type === 'supplier') ? new FactureFournisseur($this->db) : new Facture($this->db);
                if ($inv->fetch($fid) > 0 && !empty($inv->paye)) {
                    $inv->setUnpaid($user);
                }
            }
        }
        if ($bankLine > 0) {
            $this->db->query("DELETE FROM ".MAIN_DB_PREFIX."bank_url WHERE fk_bank = ".$bankLine." AND type = 'company'");
        }
        $this->db->commit();
        return $removed;
    }
}
