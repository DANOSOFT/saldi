<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- payments/flatpay.php --- ver 5.1.1 --- 2026.12.14 ---
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2024-2026 Danosoft ApS
// ----------------------------------------------------------------------
// 20240209 PHR Added indbetaling
// 20240227 PHR Added $printfile and call to saldiprint.php
// 20250512 Updated to use new Flatpay API endpoints
// 20250523 printserver lookup
// 20250531 PHR added $flatpayPrint
// 20250912 PHR added print if canceled
// 20261006 CL/LH SST-848: Write disableTerminalPrints as a JavaScript boolean; PHP false printed as an empty token and broke the whole payment script when flatpay_terminal_print was set.
// 20261007 CL/SZ SST-843 The Flatpay ID (GUID) is no longer written into the page.
//                All Flatpay calls go through flatpay_proxy.php, which adds the ID on the server and builds the request.
//                flatpay_proxy.php also now builds disableTerminalPrints server-side as a real PHP
//                bool before json_encode, which was SST-848's fix and still applies, just moved.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3)
// 20261103 CL/ASR QA: $permission_key is 'pos.kasse|debitor.ordre', so a till user (pos.kasse) can pay by terminal once enforcement is 'deny'.
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261214 CL/MMR SST-1142 The payment runs in flatpayPayment.js, so one failed status read no longer ends a payment the terminal completes.
//                 The timeout reads the status once more, and an unconfirmed outcome tells the till to check the terminal.
//                 409 terminal.busy gets its own message, and errors show the HTTP status.
//                 A paid card payment goes on to the order even when the card receipt cannot be saved.
//                 Every call to flatpay_proxy.php has a time limit, so a hanging request cannot hold the payment page.
/**
 * Injected by ../../includes/online.php, included below:
 * @var string $db
 * @var string $regnaar
 */

@session_start();
$s_id = session_id();

$css = "../../css/flatpay.css";

include ("../../includes/connect.php");
$permission_key = 'pos.kasse|debitor.ordre'; // the till (pos.kasse) and the order page both pay by terminal
include ("../../includes/online.php");
include ("../../includes/std_func.php");
include ("../../includes/stdFunc/dkDecimal.php");
include ("../../includes/stdFunc/usDecimal.php");

$raw_amount = (float) usdecimal(if_isset($_GET['amount'], 0));
$pretty_amount = dkdecimal($raw_amount, 2);
$ordre_id = if_isset($_GET['id'], 0);
$indbetaling = if_isset($_GET['indbetaling'], 0);
$kasse = $_COOKIE['saldi_pos'];

print "<div id='container'>";
print "<span>Flatpay terminal startet, afventer kort.</span>";
print "<h3>$pretty_amount kr.</h3>";
print "<div id='status' style='background-color: #fbbc04' >Afventer kort...</div>";
print "<span>Terminalen timer ud om </span><span id='timestatus'>120</span><span> sekunder</span><br>";
print "<button id='continue' class='btn' onClick='failed();' disabled style='display: block'>Tilbage</button>";
print "<button id='continue-success' class='btn' onClick='successed();'>Tilbage</button>";
print "</div>";
print "<div id='bg'></div>";

# Session-bound token that flatpay_proxy.php checks; the Flatpay ID and flatpay_terminal_print are read there
if (!isset($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$csrf_token_js = json_encode($_SESSION['csrf_token']);

$q = db_select("select var_value from settings where var_name = 'flatpay_print'", __FILE__ . " linje " . __LINE__);
$flatpayPrint = db_fetch_array($q)[0];

// Fetch printserver
$r = db_fetch_array(db_select("select box3 from grupper where art = 'POS' and kodenr='2' and fiscal_year = '$regnaar'", __FILE__ . " linje " . __LINE__));
$x = $kasse - 1;
$tmp = explode(chr(9), $r['box3']);
$printserver = trim($tmp[$x]);
if (!$printserver) $printserver = 'localhost';
elseif ($printserver == 'box' || $printserver == 'saldibox') {
	$filnavn = "http://saldi.dk/kasse/" . $_SERVER['REMOTE_ADDR'] . ".ip";
	if ($fp = fopen($filnavn, 'r')) {
		$printserver = trim(fgets($fp));
		fclose($fp);
	}
}

// Get terminal ID
$qtxt = "SELECT box4 FROM grupper WHERE beskrivelse = 'Pos valg' AND kodenr = '2' and fiscal_year = '$regnaar'";
$q = db_select($qtxt, __FILE__ . " linje " . __LINE__);
$terminal_id = explode(chr(9), db_fetch_array($q)[0])[$kasse-1];

// Prepare transaction type and amount
$type = ($raw_amount < 0) ? "REFUND" : "SALE";
$amount = (string)(abs($raw_amount) * 100); // Convert to pennies as string

// Prepare printfile
if (file_exists("../../temp/$db/receipt_$kasse.txt")) unlink("../../temp/$db/receipt_$kasse.txt");
if ($flatpayPrint) {
  $printfile = 'https://'.$_SERVER['SERVER_NAME'];
  $printfile.= str_replace('debitor/payments/flatpay.php', "temp/$db/receipt_$kasse.txt", $_SERVER['PHP_SELF']);
} else $printfile = NULL;

print "
<script src='flatpayPayment.js?v=20261214'></script>
<script>
  // Generate a unique transaction reference (UUID)
  function generateUUID() {
    return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
      var r = Math.random() * 16 | 0, 
          v = c == 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  // flatpay_proxy.php adds the terminal, the Flatpay ID and the print setting on the server
  const transactionData = {
    transactionType: '$type',
    amount: '$amount',
    ordre_id: '$ordre_id',
    transactionReference: generateUUID()
  };

  // Flatpay is called through flatpay_proxy.php, which adds the Flatpay ID on the server.
  // It answers with Flatpay's own status and body, so the responses are read as before.
  // A call that hangs is aborted after 20 seconds (the proxy itself waits at most 30 seconds on Flatpay);
  // flatpayPayment.js gives up on it sooner when the payment's own deadline comes first.
  function flatpayApi(action, params) {
    const controller = new AbortController();
    const abortTimer = setTimeout(() => controller.abort(), 20000);
    return fetch('flatpay_proxy.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': $csrf_token_js
      },
      body: JSON.stringify(Object.assign({ action: action, transactionReference: transactionData.transactionReference }, params)),
      signal: controller.signal
    }).finally(() => clearTimeout(abortTimer));
  }

  // Transaction state variables
  let cardScheme = 'unknown';
  let count = 120 - 1;
  let paused = false;

  // Success callback
  const successed = (event) => {
    console.log('Transaction successful with card scheme:', cardScheme);
    window.location.replace(`../pos_ordre.php?id=$ordre_id&godkendt=OK&indbetaling=$indbetaling&amount=$raw_amount&cardscheme=\${cardScheme}`);
  };

  // Failure callback
  const failed = (event) => {
    console.log('Transaction failed');
    window.location.replace('../pos_ordre.php?id=$ordre_id&godkendt=afvist');
  };

  // Countdown function for auto-redirect after success
  function countdown(i) {
    setTimeout(() => {
      document.getElementById('continue-success').textContent = `Tilbage (\${i})`;
      console.log(`Tilbage (\${i})`);
      if (i == 0) {
        successed(null);
      } else {
        countdown(i-1);
      }
    }, 1000);
  }
  
  // Countdown on the screen; flatpayPayment.js keeps its own clock for the timeout
  function count_down() {
    setTimeout(() => {
      if (paused) {
        return;
      }
      document.getElementById('timestatus').innerText = String(count);
      if (count > 0) {
        count--;
        count_down();
      }
    }, 1000);
  }

  // While status reads fail the payment is still running, so the screen says so instead of an error
  function showWaiting(note) {
    document.getElementById('status').innerText = note ? note : 'Afventer kort...';
  }

  // Save the terminal's answer with the order, and print it when Saldi prints the card receipt.
  // Returns false when it could not be saved. No second try: save_receipt.php adds a new file per call.
  async function saveReceipt(transaction) {
    let saved = false;
    try {
      const response = await fetch('save_receipt.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/json',
        },
        body: JSON.stringify({
          data: transaction,
          id: '$ordre_id',
          type: 'flatpay',
          terminal_id: '$terminal_id'
        })
      });
      saved = response.ok;
    } catch (error) {
      console.error('Error saving the Flatpay receipt:', error);
    }

    if (saved && '$printfile' !== '') {
      window.open(\"http://$printserver/saldiprint.php?bruger_id=99&bonantal=1&printfil=$printfile&skuffe=0&gem=1\", '', 'width=200,height=100');
    }
    return saved;
  }

  // Run the payment (flatpayPayment.js) and show how it ended
  async function startTransaction() {
    let outcome;
    try {
      outcome = await runFlatpayPayment({
        api: flatpayApi,
        sleep: (ms) => new Promise(resolve => setTimeout(resolve, ms)),
        now: () => Date.now(),
        onWaiting: showWaiting,
        after: (ms) => new Promise(resolve => setTimeout(resolve, ms))
      }, { startParams: transactionData, timeoutMs: 120000, pollMs: 1000, requestMs: 15000 });
    } catch (error) {
      paused = true;
      console.error('Error running the Flatpay payment:', error);
      updateUIForFailure('Fejl: ' + error.message);
      return;
    }
    paused = true;
    console.log('Flatpay payment ended:', outcome);

    const transaction = outcome.transaction;
    if (outcome.result === 'COMPLETED') {
      cardScheme = transaction.cardScheme || 'unknown';
      // The card is paid, so the order goes on even when the card receipt could not be saved
      const saved = await saveReceipt(transaction);
      updateUIForSuccess(saved ? '' : 'Kortkvitteringen kunne ikke gemmes');
    } else if (outcome.result === 'FAILED') {
      await saveReceipt(transaction);
      updateUIForFailure('Fejl: ' + transaction.status, transaction.errorText);
    } else if (outcome.result === 'BUSY') {
      updateUIForFailure('Terminalen er stadig i gang med en tidligere betaling. Tjek terminalen, og pr\u00f8v igen, n\u00e5r den er f\u00e6rdig', outcome.message);
    } else if (outcome.result === 'START_FAILED') {
      updateUIForFailure('Fejl: Transaction start failed: ' + outcome.message);
    } else if (outcome.result === 'TIMEOUT') {
      updateUIForFailure('Timeout: Transaktion annulleret');
    } else {
      updateUIForFailure('Timeout: Intet svar fra terminalen', outcome.message);
    }
  }

  // Update UI for successful transaction; a note stays on the screen a little longer
  function updateUIForSuccess(note = '') {
    const elm = document.getElementById('status');
    elm.style.backgroundColor = '#51e87d';
    elm.innerText = note ? 'Success - ' + note : 'Success';
    countdown(note ? 5 : 1);
    document.getElementById('continue-success').style.display = 'block';
    document.getElementById('continue').style.display = 'none';
  }

  // Update UI for failed transaction
  function updateUIForFailure(message, additionalDetails = '') {
    const elm = document.getElementById('status');
    elm.style.backgroundColor = '#ea3a3a';
    elm.innerText = message;
    if (additionalDetails) {
      elm.innerText += ` - \${additionalDetails}`;
    }
    document.getElementById('bg').style.backgroundColor = '#fb9389';
    document.getElementById('continue').style.display = 'block';
    document.getElementById('continue').disabled = false;
  }
  
  // Start the countdown and the payment
  count_down();
  startTransaction();
</script>
";
?>
