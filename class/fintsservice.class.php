<?php
/* Copyright (C) 2024 FinTS Bank Module
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 */

/**
 * \file       class/fintsservice.class.php
 * \ingroup    fintsbank
 * \brief      FinTS connection and sync service (php-fints 4.x compatible)
 */

// Load php-fints library if available
$autoloadPath = dol_buildpath('/fintsbank/vendor/autoload.php', 0);
if (file_exists($autoloadPath)) {
    require_once $autoloadPath;
    // Psr\Log may already be loaded in another version by Dolibarr or another module (issue #2).
    // Registered after Composer, because Composer prepends its own autoloader.
    require_once dol_buildpath('/fintsbank/lib/psrlog_compat.php', 0);
}

dol_include_once('/fintsbank/class/fintsaccount.class.php');
dol_include_once('/fintsbank/class/fintstransaction.class.php');

use Fhp\FinTs;
use Fhp\Options\FinTsOptions;
use Fhp\Options\Credentials;

/**
 * Class FintsService - Handles FinTS connections and synchronization (php-fints 4.x)
 */
class FintsService
{
    /**
     * @var DoliDB Database handler
     */
    private $db;

    /**
     * @var FintsAccount Account configuration
     */
    private $account;

    /**
     * @var FinTs FinTS connection
     */
    protected $fints;

    /**
     * @var string Error message
     */
    public $error = '';

    /**
     * @var array Error messages
     */
    public $errors = array();

    /**
     * Session key for storing FinTS state
     */
    const SESSION_KEY = 'fintsbank_state';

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
     * Check if php-fints library is available
     *
     * @return bool
     */
    public static function isLibraryAvailable()
    {
        return class_exists('Fhp\FinTs');
    }

    /**
     * CAMT delivers bank codes such as "NDDT+105+97186" instead of a booking text. Translate the
     * German business transaction code, the payment type of the bank line is derived from the text.
     *
     * @param string|null $v Booking text or code
     * @return string|null
     */
    public static function bookingText($v)
    {
        if (!is_string($v) || !preg_match('/^N[A-Z]{3}\+(\d{3})/', $v, $m)) {
            return $v;
        }
        $texts = array(
            '104' => 'SEPA-Firmenlastschrift', '105' => 'SEPA-Basislastschrift', '106' => 'Kartenzahlung',
            '107' => 'Lastschrift (ELV)', '116' => 'SEPA-Überweisung', '117' => 'SEPA-Dauerauftrag',
            '152' => 'SEPA-Dauerauftragsgutschrift', '153' => 'SEPA-Lohn/Gehalt', '166' => 'SEPA-Gutschrift',
            '808' => 'Entgelt', '809' => 'Entgelt', '814' => 'Zinsen',
        );
        return isset($texts[$m[1]]) ? $texts[$m[1]].' ('.$v.')' : $v;
    }

    /**
     * Neutralise markup in texts chosen by the other party of a transfer: "<img" becomes
     * "< img", which no browser reads as a tag. These texts are copied into Dolibarr fields.
     *
     * @param string|null $v Text
     * @return string|null
     */
    public static function plainText($v)
    {
        return is_string($v) ? preg_replace('/<(?=[A-Za-z\/!?])/', '< ', $v) : $v;
    }

    /**
     * Initialize FinTS connection
     *
     * @param FintsAccount $account Account configuration
     * @param string $pin User's banking PIN
     * @param string|null $persistedInstance Persisted instance data
     * @return bool Success
     */
    public function initConnection($account, $pin, $persistedInstance = null)
    {
        if (!self::isLibraryAvailable()) {
            $this->error = 'php-fints library not installed';
            return false;
        }

        $this->account = $account;

        // Validate inputs
        if (empty($account->fints_url)) {
            $this->error = 'FinTS URL is not configured';
            return false;
        }

        // PIN and account data must never travel unencrypted
        if (stripos($account->fints_url, 'https://') !== 0) {
            $this->error = 'FinTS URL must start with https://';
            return false;
        }
        if (empty($account->bank_code) || !preg_match('/^[0-9]{8}$/', $account->bank_code)) {
            $this->error = 'Invalid bank code (BLZ). Must be 8 digits.';
            return false;
        }
        if (empty($account->username)) {
            $this->error = 'Username is not configured';
            return false;
        }
        if (empty($pin)) {
            $this->error = 'PIN is required';
            return false;
        }

        try {
            error_log("FinTS: Connecting to " . $account->fints_url);

            // Create FinTS options (php-fints 4.x API)
            $options = new FinTsOptions();
            $options->url = $account->fints_url;
            $options->bankCode = $account->bank_code;
            $options->productName = !empty($account->product_name) ? $account->product_name : '0F4CA8A225AC9799E6BE3F334';
            $options->productVersion = '1.0';

            // Create credentials
            $credentials = Credentials::create($account->username, $pin);

            // Create FinTS instance
            $this->fints = $this->createFinTs($options, $credentials, $persistedInstance);

            return true;
        } catch (\Exception $e) {
            $this->error = 'Connection error: ' . $e->getMessage();
            error_log("FinTS Exception: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Create the php-fints instance, new or restored from a persisted state
     *
     * @param FinTsOptions $options Connection options
     * @param Credentials $credentials User name and PIN
     * @param string|null $persistedInstance Persisted instance data
     * @return FinTs
     */
    protected function createFinTs($options, $credentials, $persistedInstance)
    {
        return $persistedInstance ? FinTs::new($options, $credentials, $persistedInstance) : FinTs::new($options, $credentials);
    }

    /**
     * Get the FinTs instance
     *
     * @return FinTs|null
     */
    public function getFinTs()
    {
        return $this->fints;
    }

    /**
     * Get available SEPA accounts from bank
     *
     * @return array|false Array of SEPAAccount or false on error
     */
    public function getSepaAccounts()
    {
        if (!$this->fints) {
            $this->error = 'Not connected';
            return false;
        }

        try {
            $getSepaAccounts = \Fhp\Action\GetSEPAAccounts::create();
            $this->fints->execute($getSepaAccounts);

            if ($getSepaAccounts->needsTan()) {
                $this->error = 'TAN required for account list';
                return false;
            }

            return $getSepaAccounts->getAccounts();
        } catch (\Exception $e) {
            $this->error = $e->getMessage();
            return false;
        }
    }

    /**
     * Start fetching bank statements
     *
     * @param string $pin User's banking PIN
     * @param \DateTime $fromDate Start date
     * @param \DateTime $toDate End date (optional)
     * @return array Status array
     */
    public function startSync($pin, $fromDate, $toDate = null)
    {
        if (!$this->account) {
            return array('success' => false, 'error' => 'No account configured');
        }

        if (!self::isLibraryAvailable()) {
            return array('success' => false, 'error' => 'php-fints library not installed');
        }

        try {
            // Always start with a fresh dialog. State left over from a cancelled or abandoned sync (e.g. a
            // confirmation in the banking app that never came) must not be reused.
            $this->clearState();

            if (!$this->initConnection($this->account, $pin)) {
                return array('success' => false, 'error' => $this->error);
            }

            // Store credentials and date range for the steps after a TAN or an app confirmation
            $_SESSION[self::SESSION_KEY . '_pin'] = $pin;
            $_SESSION[self::SESSION_KEY . '_account_id'] = $this->account->id;
            $_SESSION[self::SESSION_KEY . '_from_date'] = $fromDate->format('Y-m-d');
            $_SESSION[self::SESSION_KEY . '_to_date'] = $toDate ? $toDate->format('Y-m-d') : null;

            // Select TAN mode first (required for php-fints 4.x)
            $tanModes = $this->fints->getTanModes();
            if (empty($tanModes)) {
                $this->clearState();
                return array('success' => false, 'error' => 'No TAN modes available from bank');
            }

            $selectedTanMode = $this->chooseTanMode($tanModes);
            $this->fints->selectTanMode($selectedTanMode);
            $_SESSION[self::SESSION_KEY . '_tan_mode'] = $selectedTanMode->getId();

            error_log("FinTS: Selected TAN mode: " . $selectedTanMode->getName() . ($selectedTanMode->isDecoupled() ? ' (confirmation in app)' : ''));

            // Login first
            $login = $this->fints->login();
            if ($login->needsTan()) {
                return $this->tanRequired($login, 'login');
            }

            return $this->fetchAccounts();
        } catch (\Throwable $e) {
            $this->clearState();
            return array('success' => false, 'error' => $e->getMessage());
        }
    }

    /**
     * Submit TAN and continue sync
     *
     * @param string $tan The TAN entered by user
     * @return array Status array
     */
    public function submitTan($tan)
    {
        try {
            $state = $this->restoreState();
            if (!$state) {
                return array('success' => false, 'error' => $this->error);
            }
            list($action, $step) = $state;

            $tanMode = $this->fints->getSelectedTanMode();
            if ($tanMode && $tanMode->isDecoupled()) {
                // Nothing to type in: the bank waits for the confirmation in the app
                return $this->tanRequired($action, $step);
            }

            $this->fints->submitTan($action, $tan);

            if ($action->needsTan()) {
                // Another TAN required
                return $this->tanRequired($action, $step);
            }

            return $this->continueAfterTan($action, $step);
        } catch (\Throwable $e) {
            $this->clearState();
            return array('success' => false, 'error' => $e->getMessage());
        }
    }

    /**
     * Ask the bank whether the user has confirmed the pending step in the banking app (decoupled TAN modes such as
     * the DKB App, pushTAN 2.0 or SecureGo plus) and continue the sync once confirmed
     *
     * @return array Status array; 'pending' => true while the confirmation is still outstanding
     */
    public function checkDecoupled()
    {
        try {
            $state = $this->restoreState();
            if (!$state) {
                return array('success' => false, 'error' => $this->error);
            }
            list($action, $step) = $state;

            $tanMode = $this->fints->getSelectedTanMode();
            if (!$tanMode || !$tanMode->isDecoupled()) {
                // A TAN has to be entered for this TAN mode
                return $this->tanRequired($action, $step);
            }

            if (!$this->fints->checkDecoupledSubmission($action)) {
                // Not confirmed yet. php-fints requires persisting the instance and the action again after each check.
                $result = $this->tanRequired($action, $step);
                $result['pending'] = true;
                return $result;
            }

            if ($action->needsTan()) {
                return $this->tanRequired($action, $step);
            }

            return $this->continueAfterTan($action, $step);
        } catch (\Throwable $e) {
            $this->clearState();
            return array('success' => false, 'error' => $e->getMessage());
        }
    }

    /**
     * Cancel a sync that waits for a TAN or a confirmation in the banking app
     *
     * @return array Status array
     */
    public function cancelSync()
    {
        $this->clearState();
        return array('success' => true);
    }

    /**
     * Pick the TAN mode: app based modes first (photoTAN, pushTAN, DKB App, SecureGo plus, they need no extra
     * device), then any mode with a confirmation on another device, else the first one the bank offers
     *
     * @param \Fhp\Model\TanMode[] $tanModes TAN modes available to the user, indexed by their IDs
     * @return \Fhp\Model\TanMode
     */
    private function chooseTanMode($tanModes)
    {
        foreach ($tanModes as $mode) {
            $modeName = strtolower($mode->getName());
            foreach (array('photo', 'push', 'app', 'securego') as $hint) {
                if (strpos($modeName, $hint) !== false) {
                    return $mode;
                }
            }
        }
        foreach ($tanModes as $mode) {
            if ($mode->isDecoupled()) {
                return $mode;
            }
        }
        return reset($tanModes);
    }

    /**
     * Restore the connection and the pending action of this session after a TAN step
     *
     * @return array|null array($action, $step), or null with $this->error set
     */
    private function restoreState()
    {
        $pin = isset($_SESSION[self::SESSION_KEY . '_pin']) ? $_SESSION[self::SESSION_KEY . '_pin'] : null;
        $accountId = isset($_SESSION[self::SESSION_KEY . '_account_id']) ? $_SESSION[self::SESSION_KEY . '_account_id'] : null;
        $persistedInstance = isset($_SESSION[self::SESSION_KEY . '_persisted']) ? $_SESSION[self::SESSION_KEY . '_persisted'] : null;
        $serializedAction = isset($_SESSION[self::SESSION_KEY . '_action']) ? $_SESSION[self::SESSION_KEY . '_action'] : null;
        $step = isset($_SESSION[self::SESSION_KEY . '_step']) ? $_SESSION[self::SESSION_KEY . '_step'] : null;

        if (!$pin || !$accountId || !$persistedInstance || !$serializedAction || !$step) {
            $this->error = 'Session expired. Please start again.';
            return null;
        }

        $this->account = $this->loadAccount($accountId);
        if (!$this->account) {
            $this->error = 'Account not found';
            return null;
        }

        // Reinitialize connection with persisted state
        // Note: Do NOT call getTanModes() or selectTanMode() here!
        // The persisted state already contains the TAN mode selection.
        // Calling these methods would start a new dialog and break the signature.
        if (!$this->initConnection($this->account, $pin, $persistedInstance)) {
            return null;
        }

        return array(unserialize($serializedAction), $step);
    }

    /**
     * @param int $accountId FinTS account id
     * @return FintsAccount|null
     */
    protected function loadAccount($accountId)
    {
        $account = new FintsAccount($this->db);
        return $account->fetch($accountId) > 0 ? $account : null;
    }

    /**
     * Keep the pending action for the next request and tell the page what the bank asks for: a TAN (with the
     * photoTAN image if there is one) or a confirmation in the banking app
     *
     * @param \Fhp\BaseAction $action Action waiting for the TAN or the confirmation
     * @param string $step login, accounts or statement
     * @return array Status array
     */
    private function tanRequired($action, $step)
    {
        $_SESSION[self::SESSION_KEY . '_persisted'] = $this->fints->persist();
        $_SESSION[self::SESSION_KEY . '_action'] = serialize($action);
        $_SESSION[self::SESSION_KEY . '_step'] = $step;

        $tanRequest = $action->getTanRequest();
        $result = array(
            'success' => true,
            'needsTan' => true,
            'step' => $step,
            'challenge' => $tanRequest->getChallenge(),
            'tanMediumName' => $tanRequest->getTanMediumName(),
        );

        $tanMode = $this->fints->getSelectedTanMode();
        if ($tanMode && $tanMode->isDecoupled()) {
            // Confirmation in the banking app: the page asks the bank again until it is confirmed
            $result['decoupled'] = true;
            $result['tanModeName'] = $tanMode->getName();
            $result['autoPoll'] = $tanMode->allowsAutomatedPolling();
            $result['firstCheckDelay'] = max(1, (int) $tanMode->getFirstDecoupledCheckDelaySeconds());
            $result['checkInterval'] = max(2, (int) $tanMode->getPeriodicDecoupledCheckDelaySeconds());
            $result['maxChecks'] = (int) $tanMode->getMaxDecoupledChecks();
            return $result;
        }

        // Extract and encode challenge image
        $challengeHhdUc = $tanRequest->getChallengeHhdUc();
        $imageInfo = $this->extractChallengeImage($challengeHhdUc);
        if ($imageInfo) {
            $result['challengeImage'] = base64_encode($imageInfo['imageData']);
            $result['challengeMimeType'] = $imageInfo['mimeType'];
            $result['challengeType'] = 'phototan';
        }

        return $result;
    }

    /**
     * Continue after the bank accepted the TAN or the confirmation
     *
     * @param \Fhp\BaseAction $action Completed action
     * @param string $step login, accounts or statement
     * @return array Status array
     */
    private function continueAfterTan($action, $step)
    {
        if ($step === 'login') {
            return $this->fetchAccounts();
        }
        if ($step === 'accounts') {
            return $this->fetchStatements($action->getAccounts());
        }

        $this->clearState();
        if ($action instanceof \Fhp\Action\GetStatementOfAccountXML) {
            return $this->processCamt($action);
        }
        $statement = $action->getStatement();
        return $this->processStatements($statement ? array($statement) : array());
    }

    /**
     * Get the SEPA accounts of the user, then the statements
     *
     * @return array Status array
     */
    private function fetchAccounts()
    {
        $getSepaAccounts = \Fhp\Action\GetSEPAAccounts::create();
        $this->fints->execute($getSepaAccounts);

        if ($getSepaAccounts->needsTan()) {
            return $this->tanRequired($getSepaAccounts, 'accounts');
        }

        return $this->fetchStatements($getSepaAccounts->getAccounts());
    }

    /**
     * Get the statements of the configured account (matched by IBAN, else the first account)
     *
     * @param \Fhp\Model\SEPAAccount[] $sepaAccounts Accounts of the user at the bank
     * @return array Status array
     */
    private function fetchStatements($sepaAccounts)
    {
        if (!$sepaAccounts || count($sepaAccounts) == 0) {
            $this->clearState();
            return array('success' => false, 'error' => 'No accounts found at bank');
        }

        // Find matching account
        $targetAccount = null;
        foreach ($sepaAccounts as $sepaAccount) {
            if ($this->account->iban && $sepaAccount->getIban() === $this->account->iban) {
                $targetAccount = $sepaAccount;
                break;
            }
        }
        if (!$targetAccount) {
            $targetAccount = reset($sepaAccounts);
        }

        // Store selected account IBAN
        $_SESSION[self::SESSION_KEY . '_target_iban'] = $targetAccount->getIban();

        // Get date range from session
        $fromDateStr = isset($_SESSION[self::SESSION_KEY . '_from_date']) ? $_SESSION[self::SESSION_KEY . '_from_date'] : '-30 days';
        $toDateStr = isset($_SESSION[self::SESSION_KEY . '_to_date']) ? $_SESSION[self::SESSION_KEY . '_to_date'] : null;

        $fromDate = new \DateTime($fromDateStr);
        $toDate = $toDateStr ? new \DateTime($toDateStr) : new \DateTime();

        // Ask for CAMT first: some banks (Commerzbank) leave bookings out of the old MT940 format
        dol_syslog('FinTS statement request from '.$fromDate->format('Y-m-d').' to '.$toDate->format('Y-m-d'), LOG_INFO);
        try {
            $camt = \Fhp\Action\GetStatementOfAccountXML::create($targetAccount, $fromDate, $toDate);
            $this->fints->execute($camt);
            if ($camt->needsTan()) {
                return $this->tanRequired($camt, 'statement');
            }
            $this->clearState();
            return $this->processCamt($camt);
        } catch (\Fhp\UnsupportedException $e) {
            dol_syslog('FinTS: no CAMT from this bank, using MT940', LOG_INFO);
        }

        $getStatement = \Fhp\Action\GetStatementOfAccount::create($targetAccount, $fromDate, $toDate);
        $this->fints->execute($getStatement);

        if ($getStatement->needsTan()) {
            return $this->tanRequired($getStatement, 'statement');
        }

        // No TAN needed - process statements
        $this->clearState();
        $statement = $getStatement->getStatement();
        return $this->processStatements($statement ? array($statement) : array());
    }

    /**
     * Import the transactions of a CAMT answer
     *
     * @param \Fhp\Action\GetStatementOfAccountXML $action Completed action
     * @return array Status array
     */
    protected function processCamt($action)
    {
        $xml = $action->getBookedXML();
        if (empty($xml)) {
            return $this->processStatements(array());
        }
        $parser = new \Fhp\CAMT\CAMT();
        return $this->processStatements(array(\Fhp\Model\StatementOfAccount\StatementOfAccount::fromCAMTArray($parser->parse($xml))));
    }

    /**
     * Process statements and import transactions
     *
     * @param array $statementOfAccounts Array of StatementOfAccount objects
     * @return array Status array
     */
    protected function processStatements($statementOfAccounts)
    {
        $imported = 0;
        $skipped = 0;

        try {
            if (!$statementOfAccounts || count($statementOfAccounts) == 0) {
                return array(
                    'success' => true,
                    'needsTan' => false,
                    'imported' => 0,
                    'skipped' => 0,
                    'message' => 'No statements returned'
                );
            }

            $found = array();
            // StatementOfAccount contains Statements (daily), each Statement contains Transactions
            foreach ($statementOfAccounts as $statementOfAccount) {
                // Get daily statements from the StatementOfAccount
                foreach ($statementOfAccount->getStatements() as $statement) {
                    // Get transactions from each daily statement
                    foreach ($statement->getTransactions() as $transaction) {
                        $fintsTransaction = new FintsTransaction($this->db);
                        $fintsTransaction->fk_fintsbank_account = $this->account->id;

                        // Generate unique ID
                        $fintsTransaction->transaction_id = md5(
                            $transaction->getBookingDate()->format('Y-m-d') .
                            $transaction->getAmount() .
                            $transaction->getDescription1() .
                            $transaction->getAccountNumber()
                        );

                        // Fill data
                        $fintsTransaction->booking_date = $transaction->getBookingDate()->getTimestamp();
                        $fintsTransaction->value_date = $transaction->getValutaDate() ? $transaction->getValutaDate()->getTimestamp() : null;

                        // Get amount with correct sign based on credit/debit
                        $amount = $transaction->getAmount();
                        $creditDebit = $transaction->getCreditDebit();

                        // D = Debit (outgoing), C = Credit (incoming)
                        // RD = Reversal Debit, RC = Reversal Credit
                        $creditDebitUpper = strtoupper(trim($creditDebit));
                        if ($creditDebitUpper == 'D' || $creditDebitUpper == 'RC' || $creditDebitUpper == 'DEBIT') {
                            $amount = -abs($amount); // Outgoing = negative
                        } else {
                            $amount = abs($amount); // Incoming = positive
                        }
                        $fintsTransaction->amount = $amount;
                        $fintsTransaction->currency = 'EUR';
                        $fintsTransaction->name = self::plainText($transaction->getName());
                        $fintsTransaction->iban = $transaction->getAccountNumber();
                        $fintsTransaction->bic = $transaction->getBankCode();
                        $fintsTransaction->description = self::plainText($transaction->getDescription1() . ' ' . $transaction->getDescription2());
                        $fintsTransaction->booking_text = self::plainText(self::bookingText($transaction->getBookingText()));
                        $fintsTransaction->end_to_end_id = self::plainText($transaction->getEndToEndID());

                        $found[] = $fintsTransaction;
                    }
                }
            }

            // Compare everything with the stored rows before inserting anything
            foreach ($this->withoutKnown($found, $skipped) as $fintsTransaction) {
                // Two identical bookings on one day have the same fingerprint, which must be unique
                $probe = new FintsTransaction($this->db);
                for ($n = 2; $probe->fetchByTransactionId($fintsTransaction->transaction_id, $this->account->id); $n++) {
                    $fintsTransaction->transaction_id = md5($fintsTransaction->transaction_id.'-'.$n);
                }
                if ($fintsTransaction->create() > 0) {
                    $imported++;
                }
            }

            // Update last sync
            $this->account->updateLastSync();

            return array(
                'success' => true,
                'needsTan' => false,
                'imported' => $imported,
                'skipped' => $skipped,
                'message' => sprintf('%d Transaktionen importiert, %d bereits vorhanden', $imported, $skipped)
                    .($imported + $skipped == 0 ? '. Die Bank hat für den abgefragten Zeitraum keine Umsätze geliefert.' : '')
            );

        } catch (\Exception $e) {
            return array('success' => false, 'error' => $e->getMessage());
        }
    }

    /**
     * Sort out bookings that are already stored. First by their fingerprint; then by day and
     * amount, because CAMT and MT940 word purpose and counter account differently. Each stored
     * row accounts for one booking only, so a second payment of the same amount still comes in.
     *
     * @param FintsTransaction[] $found Bookings sent by the bank
     * @param int $skipped Counter of known bookings (in/out)
     * @return FintsTransaction[] Bookings to insert
     */
    protected function withoutKnown($found, &$skipped)
    {
        $table = MAIN_DB_PREFIX.'fintsbank_transaction';
        $account = (int) $this->account->id;
        $used = array(0);
        $open = array();
        foreach ($found as $t) {
            $sql = "SELECT rowid FROM ".$table." WHERE fk_fintsbank_account = ".$account;
            $sql .= " AND transaction_id = '".$this->db->escape($t->transaction_id)."' AND rowid NOT IN (".implode(',', $used).") LIMIT 1";
            $res = $this->db->query($sql);
            if ($res && ($o = $this->db->fetch_object($res))) {
                $used[] = (int) $o->rowid;
                $skipped++;
            } else {
                $open[] = $t;
            }
        }
        $new = array();
        foreach ($open as $t) {
            $sql = "SELECT rowid FROM ".$table." WHERE fk_fintsbank_account = ".$account;
            $sql .= " AND DATE(booking_date) = '".substr($this->db->idate($t->booking_date), 0, 10)."'";
            $sql .= " AND ROUND(amount, 2) = ".round((float) $t->amount, 2)." AND rowid NOT IN (".implode(',', $used).") ORDER BY rowid LIMIT 1";
            $res = $this->db->query($sql);
            if ($res && ($o = $this->db->fetch_object($res))) {
                $used[] = (int) $o->rowid;
                $skipped++;
            } else {
                $new[] = $t;
            }
        }
        return $new;
    }

    /**
     * Clear saved state
     */
    private function clearState()
    {
        unset($_SESSION[self::SESSION_KEY . '_pin']);
        unset($_SESSION[self::SESSION_KEY . '_account_id']);
        unset($_SESSION[self::SESSION_KEY . '_persisted']);
        unset($_SESSION[self::SESSION_KEY . '_action']);
        unset($_SESSION[self::SESSION_KEY . '_from_date']);
        unset($_SESSION[self::SESSION_KEY . '_to_date']);
        unset($_SESSION[self::SESSION_KEY . '_target_iban']);
        unset($_SESSION[self::SESSION_KEY . '_tan_mode']);
        unset($_SESSION[self::SESSION_KEY . '_step']);
    }

    /**
     * Set account for operations
     *
     * @param FintsAccount $account
     */
    public function setAccount($account)
    {
        $this->account = $account;
    }

    /**
     * Extract image data from FinTS challenge
     *
     * The challenge data format is:
     * - 2 bytes: MIME type length (big-endian)
     * - N bytes: MIME type string
     * - 2 bytes: Image data length (big-endian)
     * - M bytes: Image data
     *
     * @param mixed $challengeHhdUc Raw challenge data (may be Bin object)
     * @return array|null Array with 'mimeType' and 'imageData', or null on failure
     */
    private function extractChallengeImage($challengeHhdUc)
    {
        if (!$challengeHhdUc) {
            return null;
        }

        // Convert Bin object to string if needed
        if ($challengeHhdUc instanceof \Fhp\Syntax\Bin) {
            $rawData = $challengeHhdUc->getData();
        } else {
            $rawData = $challengeHhdUc;
        }

        if (empty($rawData)) {
            return null;
        }

        $mimeType = null;
        $imageData = null;

        // Try to parse structured format
        try {
            $dataLen = strlen($rawData);

            if ($dataLen >= 2) {
                // Read MIME type length (2 bytes, big-endian)
                $mimeTypeLen = ord($rawData[0]) * 256 + ord($rawData[1]);

                if ($mimeTypeLen > 0 && $mimeTypeLen < 50 && $dataLen >= 2 + $mimeTypeLen) {
                    $mimeType = substr($rawData, 2, $mimeTypeLen);

                    // Check if MIME type looks valid
                    if (strpos($mimeType, 'image/') === 0) {
                        $offset = 2 + $mimeTypeLen;

                        // Read image data length (2 bytes, big-endian)
                        if ($dataLen >= $offset + 2) {
                            $imageLen = ord($rawData[$offset]) * 256 + ord($rawData[$offset + 1]);
                            $offset += 2;
                            $remainingBytes = $dataLen - $offset;

                            if ($remainingBytes >= $imageLen && $imageLen > 0) {
                                $imageData = substr($rawData, $offset, $imageLen);
                            } else {
                                // Use all remaining data as image
                                $imageData = substr($rawData, $offset);
                            }
                        }
                    }
                }
            }
        } catch (\Exception $e) {
            error_log("FinTS: Challenge parse error: " . $e->getMessage());
        }

        // If structured parsing failed, try direct image detection
        if (!$imageData) {
            // Check raw magic bytes
            $magic = substr($rawData, 0, 8);

            // PNG magic: 89 50 4E 47 0D 0A 1A 0A
            if (substr($magic, 0, 8) === "\x89PNG\r\n\x1a\n") {
                $mimeType = 'image/png';
                $imageData = $rawData;
            }
            // JPEG magic: FF D8
            elseif (substr($magic, 0, 2) === "\xff\xd8") {
                $mimeType = 'image/jpeg';
                $imageData = $rawData;
            }
            // Try getimagesizefromstring as fallback
            else {
                $imgInfo = @getimagesizefromstring($rawData);
                if ($imgInfo !== false) {
                    $mimeType = $imgInfo['mime'];
                    $imageData = $rawData;
                }
            }
        }

        if ($imageData && $mimeType) {
            return array(
                'mimeType' => $mimeType,
                'imageData' => $imageData
            );
        }

        return null;
    }
}
