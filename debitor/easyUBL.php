<?php
// 20261008 CDX/PHR Route locator requests to the PostgreSQL service on ssl3.
// 20261030 CL/MJ SST-882 Each status is stored with its message in einvoice_events, and externalIdentifier is escaped before it reaches SQL.
// 20261104 CL/MJ SST-882 externalIdentifier is trimmed for the status update too, as einvoice_record_webhook() trims it (CodeRabbit).
// 20261109 CL/MMR SST-983 Values from the webhook body are escaped or URL-encoded, and only an account on this installation is used.
//                 Nothing runs for a company the locator does not know, and an order is only updated when the webhook names its invoice number.
//                 The saved webhook files get a .ht_ name, which the web server does not hand out.
// 20261109 CL/SZ SST-987 A call must carry the account's webhook key (?key=), which is now part of the webhook URL registered at EasyUBL.
//                Without it the call is logged, and refused with 403 once webhookKeyRequired is set for the account.
// 20261109 CL/MMR SST-984 The e-invoice counter is updated here instead of by an HTTP call to debitor/increaseInvoiceNumber.php, which is removed.
//                 That file needed no login and put ?db= unescaped into SQL against the master database.
//                 A failed counter update is logged and reported by mail but does not stop the webhook, so an incoming invoice is still stored and mailed.
// 20261110 CDX/ASR Update the resolved tenant invoice counter internally.
// 20261124 CL/ASR Comments state the current rule; no code change.
// 20261130 CL/MMR SST-984 The counter also catches an error that db_modify() throws (for example when the master connection cannot be opened).
//                 It is logged and reported by the same rate-limited mail, and the webhook goes on to store and mail the invoice.
// 20261204 CL/LH Merge of master into #1199: the counter is master's increaseEinvoiceCount() (SST-984); the include of includes/easyUblInvoiceCounter.php, no longer called here, is removed.
// 20261209 CL/SZ SST-987 A call refused for its webhook key (403) removes the copy of its body saved at the start.
//                The copy is still made first, so a call the locator can't place keeps its body for diagnosis.
//                Each copy gets a random suffix, so two calls in the same second no longer share a file and a refused call can't remove another call's copy.
//
    // This file is used to receive webhooks from EasyUBL

    include(__DIR__ . '/../includes/connect.php');
    include_once(__DIR__ . "/../includes/std_func.php");
    include_once(__DIR__ . "/../includes/stdFunc/einvoiceEvents.php");
    include_once(__DIR__ . "/../includes/stdFunc/easyUblWebhookKey.php");
    // Mail function
    function sendSimpleMail($to, $subject, $message, $from = null) {
        // Set default sender if not provided
        if ($from === null) {
            $from = 'noreply@' . $_SERVER['HTTP_HOST'];
        }
        
        // Email headers
        $headers = array(
            'From' => $from,
            'Reply-To' => $from,
            'X-Mailer' => 'PHP/' . phpversion(),
            'Content-Type' => 'text/html; charset=UTF-8'
        );
        
        // Convert headers array to string
        $headerString = '';
        foreach ($headers as $key => $value) {
            $headerString .= $key . ': ' . $value . "\r\n";
        }
        
        // Send email
        return mail($to, $subject, $message, $headerString);
    }

    /**
     * Counts one e-invoice for the account in the master database (regnskab.invoices).
     * SST-984: this used to be an HTTP call to debitor/increaseInvoiceNumber.php, which anyone could call.
     * The webhook calls it in webservice mode, so a failed update is logged and reported by mail but does not stop the webhook.
     * If db_modify() throws instead (no master connection, or a driver that throws on errors), the error is caught here,
     * logged in the account's .ht_modify.log and reported by the same mail as db_modify(), at most once per second per account.
     *
     * @param string $db The account database name the locator answered with.
     * @param string $sqdb The master database name from includes/connect.php; 'develop' prints the report instead of mailing it, as db_modify() does.
     * @return void
     */
    function increaseEinvoiceCount($db, $sqdb) {
        $qtxt = "UPDATE regnskab SET invoices = COALESCE(invoices, 0) + 1 WHERE db = '" . db_escape_string($db) . "'";
        $spor = __FILE__ . " linje " . __LINE__;
        try {
            db_modify($qtxt, $spor, true);
        } catch (Throwable $error) {
            $errtxt = get_class($error) . ': ' . $error->getMessage();
            error_log("E-invoice counter update failed for $db: $errtxt");
            $temp = get_relative() . 'temp/' . $db;
            db_log_append("$temp/.ht_modify.log", [
                "-- webhook " . date("Y-m-d H:i:s") . ": " . $spor . "\n",
                "-- Fejl!! " . $qtxt . " | $errtxt;\n",
            ]);
            $message = $db . " | " . $qtxt . " | " . $spor . " | webhook " . date("Y-m-d H:i:s") . " | $errtxt";
            $lastmail = file_exists("$temp/modifyfejl.txt") ? trim((string)file_get_contents("$temp/modifyfejl.txt")) : 0;
            if ($lastmail != date("U")) {
                if ($sqdb == 'develop') {
                    echo $message . "\n";
                } else {
                    $headers = 'From: fejl@saldi.dk' . "\r\n" . 'Reply-To: fejl@saldi.dk' . "\r\n" . 'X-Mailer: PHP/' . phpversion();
                    mail('fejl@saldi.dk', 'SALDI Fejl - modify', $message, $headers);
                }
                db_log_append("$temp/modifyfejl.txt", date("U") . "\n", 'w');
            }
        }
    }

    // Retrieving webhook data
    $webhookData = file_get_contents('php://input');
    /* echo $randomString; */
    // save webhook data on server
    $timestamp = date("Y-m-d-H-i-s");
    // SST-983: temp/ is under the web root, so the saved files are named .ht_*, which the web server refuses to hand out
    $webhookDump = "../temp/.ht_webhook-$timestamp-" . bin2hex(random_bytes(4)) . ".json"; // its own name, so a refused call removes only its own copy
    file_put_contents($webhookDump, $webhookData);
    // get timestamp
    $timestamp = date("Y-m-d-H-i-s");
    if($webhookData == ""){
        exit;
    }
    // get base64 encoded msg
    $base64 = json_decode($webhookData, true);

    // get db name
    // SST-983: companyId comes from the request body, so it must be a plain value, and it is URL-encoded for the locator
    $companyId = is_scalar(ifset($base64, 'companyId')) ? trim((string)ifset($base64, 'companyId')) : '';
    if ($companyId === '') {
        exit;
    }
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, "https://ssl3.saldi.dk/locator/locator.php?action=getDBNameByCompanyId&companyId=" . urlencode($companyId));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
    $output = curl_exec($ch);
    $jsonOutPut = $output;
    curl_close($ch);
    $output = json_decode($output, true);
    if(ifset($output, 'msg') == "OK"){
        // SST-983: only an account database that exists on this installation is used, never the master database.
        // The name is checked before it becomes $db, as db_select() also uses $db for a folder under temp/.
        $dbName = ifset($output, 'db_name');
        $dbName = is_scalar($dbName) ? trim((string)$dbName) : '';
        $qtxt = "SELECT id FROM regnskab WHERE db = '" . db_escape_string($dbName) . "'";
        if ($dbName === '' || $dbName === $sqdb || !db_fetch_array(db_select($qtxt, __FILE__ . " linje " . __LINE__))) {
            exit;
        }
        $db = $dbName;
        $dbLocation = $output["db_location"];
        $connection=db_connect($sqhost,$squser,$sqpass,$db);
        // SST-987: the webhook URL registered at EasyUBL carries the account's key, so a call without it does not come from EasyUBL.
        // Until webhookKeyRequired is set, such a call is only logged, so no incoming invoice is lost while accounts are registered again.
        $keyCheck = easyubl_webhook_key_check(ifset($_GET, 'key'));
        if (!$keyCheck['valid']) {
            error_log("SST-987 easyUBL.php: call for $db without a valid webhook key (" . $keyCheck['reason'] . "), " . ($keyCheck['required'] ? "refused" : "let through"));
            if ($keyCheck['required']) {
                // a refused call leaves no copy of its body on disk
                @unlink($webhookDump);
                http_response_code(403);
                exit;
            }
        }
        $query = db_select("SELECT email FROM adresser WHERE art = 'S'", __FILE__ . " linje " . __LINE__);
        $r = db_fetch_array($query);
        $email = $r["email"];
        if(!file_exists("../temp/$db")){
            mkdir("../temp/$db");
        }
        file_put_contents("../temp/$db/.ht_db-$timestamp.json", $jsonOutPut);
        
        // send notification to user
        $decoded = base64_decode($base64["base64EncodedMessage"]);
        
        
        /* if($decoded != ""){
            db_modify("INSERT INTO notifications (msg, read_status) VALUES ('$decoded', 0)",  __FILE__ . " linje " . __LINE__);
        }

        if($base64["documentStatusCode"] == 5210){
            db_modify("INSERT INTO notifications (msg, read_status) VALUES ('Du har modtaget en faktura', 0)",  __FILE__ . " linje " . __LINE__);
        } */

        // update digital status
        $incStatus = array(
            0 => 'NoStatus',
            5101 => 'Error',
            5110 => 'Pending',
            5115 => 'PendingValidating',
            5120 => 'PendingValid',
            5130 => 'Sending',
            5140 => 'Sent',
            5150 => 'Received',
            5160 => 'Confirmed',
            5170 => 'Rejected',
            5180 => 'Approved',
            5199 => 'Parked',
            5130 => "Sending",
            5135 => "Error",
        );
        
        // SST-983: externalIdentifier comes from the request body, so it is escaped, and without one no order is touched
        $externalIdentifier = is_scalar(ifset($base64, 'externalIdentifier')) ? trim((string)ifset($base64, 'externalIdentifier')) : '';
        if ($externalIdentifier !== '' && array_key_exists((int)ifset($base64, 'documentStatusCode', 0), $incStatus)) {
            $statusName = $incStatus[(int)ifset($base64, 'documentStatusCode', 0)];
            db_modify("UPDATE ordrer SET digital_status = '$statusName' WHERE fakturanr = '" . db_escape_string($externalIdentifier) . "'", __FILE__ . " linje " . __LINE__);
            // SST-882: keep the message that came with the status (it used to go only to temp/), so the invoice can show why it was rejected
            einvoice_record_webhook($externalIdentifier, $statusName, (string)$decoded);
        }

        if($base64["documentStatusCode"] == 5110 || $base64["documentStatusCode"] == 5210){
            // decode base64
            $decoded = base64_decode($base64["base64EncodedMessage"]);
            file_put_contents("../temp/$db/.ht_msg-$timestamp.json", ["message" => $decoded]);
            // SST-984: the incoming invoice is stored and mailed after the count, so a failed count must not stop the webhook.
            // In webservice mode db_modify() logs the error and reports it by mail, then returns instead of exiting.
            $previousWebservice = isset($webservice) ? $webservice : null;
            $webservice = true;
            increaseEinvoiceCount($db, $sqdb);
            $webservice = $previousWebservice;
        }
        file_put_contents("../temp/$db/.ht_res-$timestamp.json", $webhookData);
    } else {
        // SST-983: a company the locator does not know has no account here, so the invoice part below must not run
        exit;
    }

    if($base64 == "" || $base64['documentXmlBase64Content'] == ""){
        exit;
    }

    // decode base64
    $decoded = base64_decode($base64["documentXmlBase64Content"]);

    // save document on server
    // if an invoice is sent from the webhook, save it in the folder "bilag/$db/pulje"
     
    if($base64["actionCode"] == 5010 && $base64["documentStatusCode"] == 5210){
        // increase invoice number
        $newData = ["db" => $db, "db_location" => explode("/", $dbLocation)[2], "invoice" => $decoded];
        $newData = json_encode($newData);

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, "https://storage.saldi.dk/getInvoice.php");
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $newData);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        $res = curl_exec($ch);
        curl_close($ch);
        // send mail to reciever of invoice 
        $res = json_decode($res, true);
        if($res["msg"] == "File saved"){
            if($base64["documentStatusCode"] == 5210){
                $emailSubject = "Ny faktura modtaget";
                $emailMessage = "
                <html>
                <head>
                    <title>Faktura notification</title>
                </head>
                <body>
                    <h2>Du har modtaget en ny elektronisk faktura</h2>
                    <p>Du kan se den i din dokument pulje</p>
                    <p>Du finder dokument puljen under kassekladder -> gå ind på en kladde -> papirklips ikonet</p>
                    <p>Tidspunkt: " . date('Y-m-d H:i:s') . "</p>
                </body>
                </html>
                ";
                
                // Send the email
                $mailSent = sendSimpleMail($email, $emailSubject, $emailMessage);
                
                // Log the result
                if($mailSent) {
                    error_log("Email notification sent successfully for invoice: " . $base64['externalIdentifier']);
                } else {
                    error_log("Failed to send email notification for invoice: " . $base64['externalIdentifier']);
                }
            }
        }
        file_put_contents("../temp/$db/.ht_storage-$timestamp.json", $res);
    }else{
        // not sure what to do here yet (other responses) 
        file_put_contents("../temp/$db/.ht_other-$timestamp.json", $webhookData);
    }
?>