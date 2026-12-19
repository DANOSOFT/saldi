<?php
// This file is used to send invoices to EasyUBL
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- debitor/api.php --- ver 5.1.1 --- 2026-12-07 ---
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
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY.
// See GNU General Public License for more details.
// http://www.saldi.dk/dok/GNU_GPL_v2.html
//
// Copyright (c) 2003-2026 Danosoft ApS
// ----------------------------------------------------------------------
//
// 20260518 NTR - Changed address fetch logic, such that multiple spaces doesn't result in a incorrect address
// &&           - Changed the total logic, such that values above a thousand doesn't cut it to the thousands. aka. 27,010.40 became 27 due to the ,
// 20260609 CL/PHR - Null-check på EasyUBL-svar: tomt svar (HTTP 500) ved kreditnotaer giver nu dansk fejlbesked i stedet for "null"
// 20260619 NTR - Added more info to error files and changed the random string logic with orderId so it's easier to know which file comes from which order.
// &&           - Added the logic from ordre.php about fetching ean numbers from konto instead if it's not in the ordrer.
// 20260623 NTR - Added a , check on Addresses as sometimes people write extra information that is useless to us.
// 20260701 NTR - Added the moms logic from formfunk to api.php. Ideally this should be moved to a separate shared function, but for now it's here.
// 20260703 CDX/NTR - Added a function to take care of streetnames as the edgecases was making it too complex to handle in a oneliner, due to people writing addresses in a non-standard way. This function will split the streetname and buildingnumber into two separate fields, and also handle additional streetname if it exists.
// 20260703 NTR - Added var_grp to db_select for companyID and updatedCompany to avoid conflicts with other modules that might use the same var_name in settings table.
// 20260703 NTR - Added filtering out lines with 0 amount and not just empty description, so if either is empty, the line will be skipped. This is to avoid sending empty lines to EasyUBL, which I suspect crashes their code.
// 20260706 CL/NTR - Changed the way headers are captured from EasyUBL responses, using CURLOPT_HEADERFUNCTION instead of splitting the header string, which can mis-split on HTTP/2 responses. This should improve reliability of header capture.
// 20260722 NTR - Changed logic of antal 0 lines, from dropping the lines to changing their antal to 1 as well as changing price to 0, to try and avoid errors.
// 20260825 NTR - Set isAllowanceCharge based on price sign (negative price indicates allowance/charge)
// 20260825 CL/NTR - Added 0184 (Danish CVR) to the Peppol scheme map so an "0184:xxxxxxxx" EAN gets the DK prefix and correct country code instead of falling through unprefixed.
// &&       Also added "0088" as a swedish prefix.
// 20260914 Sawaneh    JOB-141: getInvoicesOrder() classifies EasyUBL's reply with
//                     easyubl_interpret_response() (includes/stdFunc/easyUblResponse.php) - the
//                     error branch looked for errorMessage/error, which EasyUBL never sends
//                     (it returns errNo/message), so real API errors showed as "Uventet svar".
//                     Every failure now logs one fakture-error file, sets ordrer.digital_status
//                     to SendFailed so the order shows it and a resend asks first, and reports
//                     through findtekst(); an HTTP 500 with a document is no longer a success.
// 20260916 SS Declared $permission_key (roles & permissions, phase 3).
// 20261007 MJ SST-860 sendInvoice() no longer sends an empty accountingCustomerParty
//                  companyId. A customer registered with an EAN/GLN and no CVR took the
//                  GLN branch, which leaves $cvrnr_with_prefix empty, and the payload
//                  carried "companyId": "". Brondby Kommune rejected faktura 12034 on
//                  Schematron rule DK-R-017 because the sent XML had the GLN in
//                  PartyLegalEntity/CompanyID under schemeID 0088 instead of a CVR under
//                  0184. The key is omitted when no CVR is known; routing on the GLN and
//                  the GLN exemptions in both missing-CVR guards are unchanged.
// 20261008 CDX/PHR Route locator requests to the PostgreSQL service on ssl3.
// 20261019 CL/MJ SST-870 sendInvoice() reads the country code off the invoice's own land field (countryCodeIso2()), and only falls back to the prefix in the CVR field and then DK.
//                A foreign customer without a prefixed CVR was sent as DK whatever the address said - 33 of MEDSHOP's invoices in a year, all Swedish or Norwegian.
//                lev_land gives the delivery address its own code when it is filled.
//                Greenland and the Faroe Islands are still sent as DK.
// 20261023 CL/MMR SST-884 sendInvoice() falls back to the customer card's CVR when the order has none, like EAN.
// 20261023 CL/MMR SD-774 sendInvoice() stops before sending when a Danish receiver is reached on a GLN and neither the order nor the debitor card has a CVR, and the popup window says why (easyUblCvrMissing()).
//                 Receivers reject such invoices (DK-R-017 / E-APS24003); EasyUBL requires the CVR since 2026-10-22.
//                 An order EAN or CVR holding only spaces now counts as empty, so the card's value is used instead.
// 20261026 CL/MMR SD-774 An order or card CVR field holding the EAN/GLN, or no real number such as "-" or "N/A", is not used as the CVR (einvoice_cvr_present()), so the card's real CVR is sent, or the send is blocked when neither has one.
//                 A Danish receiver on a GLN scheme like "GLN:5798..." without a CVR gets the same explanation instead of the old alert, and a missing card row no longer raises warnings.
// 20261026 CL/MMR SD-774 easyUblCvrMissing() takes the database, encoding and language as parameters instead of globals; sendInvoice() gets them from its caller in $context.
// 20261028 CL/MMR SST-905 An EAN written with the Peppol scheme 0088 ("0088:7350043510008") is sent as a GLN, like a plain EAN, and companyId comes from the order's or card's CVR.
//                 0088 is the GS1 GLN; it was mapped to the Swedish organisation number (SE:ORGNR) and sent as "SE<gln>", also as companyId (MEDSHOP faktura 238877, Error 2026-07-07).
// 20261029 CL/MJ SST-885 sendInvoice() and sendOrder() send "Bemærkning til ordre" (ordrer.notes) as the note only when the company has ticked "Send 'Bemærkning til ordre' med på e-fakturaer" (easyUblOrderNote()).
//                 It is meant for internal remarks and the PDF only prints it when the form has the field, but every e-invoice carried it (MEDSHOP: 92 of 844 since April).
// 20261030 CL/MJ SST-873 sendInvoice() leaves the Danish reg.nr./account out of the
//                  paymentMeans when the invoice is foreign and an IBAN is on file, so
//                  EasyUBL writes PaymentMeansCode 30/58 with IBAN and BIC instead of a
//                  Danish 42 the recipient's bank cannot act on. IBAN and BIC are sent
//                  without the spaces Stamdata stores them with.
// 20261102 CL/MMR SST-746 sendInvoice() sends a line with a negative unit price (a discount line) as a negative quantity at a positive price, never as an allowance.
//                 EasyUBL rejected those lines (BR-S-08, UNCL 5189), and Peppol does not allow a negative price (BR-27).
//                 A credit note's lines get their quantity negated instead of abs() on quantity and price, so its discount line is no longer credited as a charge.
//                 In sendInvoice() "global $db;" is indented like the other statements, and the order id is cast in both queries.
// 20261104 CL/MMR SST-746 Review (PR #998): the SST-746 history line no longer names a customer's item number.
// 20261030 CL/MJ SST-882 easyUblSendFailed() stores the failure and EasyUBL's message in einvoice_events, so the invoice can show it.
// 20261109 CL/SZ SST-987 createCompany() registers the webhook URL with the account's webhook key (easyubl_webhook_url()), which debitor/easyUBL.php checks.
//                The debug files for a failed or done company registration or update get the key replaced (easyubl_webhook_redact()), as temp/ is under the web root.
// 20261110 CL/MJ SST-865 getInvoicesOrder() sends the invoice when EasyUBL refuses the company update, instead of stopping with die().
//                updateCompany() saves EasyUBL's answer to temp/<db>/Update-company-error-*.json when it answers hasEndpointPeppol false.
// 20261111 CL/MJ SST-865 That file leaves out the contact and bank details (defaultContact, payment), as temp/ is under the web root (CodeRabbit).
// 20261113 CDX/NTR Align the file header with the release version and history conventions.
// 20261118 CL/MMR SST-1003 The other error logs of updateCompany() and the NemHandel creation leave out the contact and bank details too.
// 20261118 CL/MMR SST-1007 updateCompany() counts an answer that is not 2xx as a failure, so updatedCompany is not set on a 401 or 5xx.
// 20261118 CL/MMR SST-1003 easyUblLogSafe() removes the contact and bank details at any depth and masks them in texts (Codex).
// 20261118 CL/MMR SST-1003 easyUblLogAnswer() writes no text from EasyUBL's answer: known fields with checkable values, the rest by kind and size or counted (Codex).
// 20261118 CL/MMR SST-1003 A code is compared as a number with the private values that are numbers (phone, reg. no., account, not digits in an e-mail address), so «0042» sent is not kept as 42 (Codex).
// 20261118 CL/MMR SST-1038 The success log of the company update is written through easyUblLogAnswer() too, so no contact or bank details from EasyUBL's answer.
// 20261203 CL/MMR SST-1003 The log masking converts a LATIN9 regnskab's texts to UTF-8 first, so they are no longer logged empty with PHP warnings (CodeRabbit, PR #1163).
//                 The NemHandel refusal log keeps the HTTP status code, like the company update logs (CodeRabbit, PR #1163).
// 20261203 CL/SZ SST-987 (master merge): SST-865's Update-company-error file for a refused update gets the key replaced too (easyubl_webhook_redact()).
// 20261207 CL/SZ SST-987 (master merge): the SST-1003/SST-1038 logs (easyUblLogSafe(), easyUblLogAnswer()) also go through easyubl_webhook_redact().
//                The new non-2xx log of updateCompany() does too, so no log keeps the webhook key.
    @session_start();
    $s_id=session_id();
    include("../includes/connect.php");
    include("../includes/var2str.php");

    // Getting the api key and tenant id from the database
    $query = db_select("SELECT var_value FROM settings WHERE var_name = 'apiKey' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
    $res = db_fetch_array($query);
    $apiKey = $res["var_value"];
    //echo $apiKey . "<br>";

    $permission_key = 'debitor.ordre';
    include("../includes/online.php");
    include("../includes/forfaldsdag.php");
    include_once(__DIR__ . "/../includes/stdFunc/easyUblResponse.php");
    include_once(__DIR__ . "/../includes/stdFunc/countryCode.php");
    include_once(__DIR__ . "/../includes/stdFunc/einvoiceCvr.php");
    include_once(__DIR__ . "/../includes/stdFunc/einvoiceEvents.php");
    include_once(__DIR__ . "/../includes/stdFunc/einvoiceLineSign.php");
    include_once(__DIR__ . "/../includes/stdFunc/easyUblWebhookKey.php");

    /**
     * @param string $address The full street address to split
     * @param string $additionalStreetName Additional street name information
     * @return array An array containing the split address components
     */
    function splitStreetAddress($address, $additionalStreetName = '') {
        $address = trim((string)$address);
        $additionalStreetName = trim((string)$additionalStreetName);

        $addressParts = array_map('trim', explode(',', $address, 2));
        $mainAddress = $addressParts[0];
        $commaAddressExtra = isset($addressParts[1]) ? $addressParts[1] : '';

        if ($commaAddressExtra !== '' && $additionalStreetName !== '') {
            $additionalStreetName = $commaAddressExtra . ', ' . $additionalStreetName;
        } elseif ($commaAddressExtra !== '') {
            $additionalStreetName = $commaAddressExtra;
        }

        $streetName = $mainAddress;
        $buildingNumber = '';
        if (preg_match('/^(.*\S)\s+(\d+\p{L}?(?:\s*[-\/]\s*\d+\p{L}?)?(?:\s+\p{L}{1,3})?)$/u', $mainAddress, $matches)) {
            $streetName = trim($matches[1]);
            $buildingNumber = trim($matches[2]);
        }

        return [
            'streetName' => $streetName,
            'buildingNumber' => $buildingNumber,
            'additionalStreetName' => $additionalStreetName,
        ];
    }

    // Setting up the user as a company at easyUBL
    function createCompany($apiKey){
        $query = db_select("SELECT * FROM adresser WHERE art = 'S'", __FILE__ . " linje " . __LINE__);
        $res = db_fetch_array($query);
        // check if there is alraedy "DK" before the cvr number
        if(substr($res["cvrnr"], 0, 2) == "DK"){
            $res["cvrnr"] = substr($res["cvrnr"], 2);
        }
        // get domain name
        $domain = "https://".$_SERVER['SERVER_NAME'];
        $path = trim($_SERVER['REQUEST_URI'], '/');
        $firstFolder = explode('/', $path)[0];
        $webhookUrl = easyubl_webhook_url($domain, $firstFolder);
        $companyAddress = splitStreetAddress($res["addr1"], $res["addr2"]);
        $data = [
            "name" => $res["firmanavn"],
            "cvr" => "DK".$res["cvrnr"],
            "orgNo" => "", //TODO find out what string to put here
            "currency" => "DKK",
            "country" => "DK",
            "webhookUrl" => $webhookUrl,
            "defaultEndpoint" => [
                "endpointType" => "DK:CVR",
                "endpointIdentifier" => "DK".$res["cvrnr"],
                "registerAsRecipient" => true
            ],
            "defaultAddress" => [
                "name" => $res["firmanavn"],
                "department" => "",
                "streetName" => $companyAddress['streetName'],
                "buildingNumber" => $companyAddress['buildingNumber'],
                "additionalStreetName" => $companyAddress['additionalStreetName'],
                "inhouseMail" => "",
                "cityName" => $res["bynavn"],
                "postalCode" => $res["postnr"],
                "countrySubentity" => "",
                "countryCode" => "DK"
            ],
            "defaultContact" => [
                "id" => "",
                "name" => $res["firmanavn"],
                "email" => $res["email"],
                "sms" => $res["tlf"]
            ],
            "payment" => [
                "bankName" => $res["bank_navn"],
                "bankRegNo" => $res["bank_reg"],
                "bankAccount" => $res["bank_konto"],
                "bic" => "",
                "iban" => "",
                "creditorIdentifier" => ""
            ],
            "doNotReceiveUBL" => false,
        ];

        // echo json_encode($data, JSON_PRETTY_PRINT) . "<br>";

        return $data;

    }

    /**
     * The contact and bank values in what is sent to EasyUBL (e-mail, phone, bank and account numbers,
     * see easyUblIsPrivateKey()), so they can be masked where EasyUBL echoes them as text.
     *
     * @param mixed $data What is sent to EasyUBL (createCompany()).
     * @return list<string>
     */
    function easyUblPrivateValues($data) {
        $values = array();
        $walk = function ($value) use (&$walk, &$values) {
            if (!is_array($value)) {
                return;
            }
            foreach ($value as $key => $item) {
                // Only the contact and bank fields themselves: the blocks also hold the company name.
                $field = is_string($key) && easyUblIsPrivateKey($key) && !in_array(strtolower($key), array('defaultcontact', 'payment', 'contact', 'contacts'), true);
                if ($field && (is_string($item) || is_int($item) || is_float($item)) && trim((string)$item) !== '') {
                    $values[] = easyUblUtf8(trim((string)$item));
                } else {
                    $walk($item);
                }
            }
        };
        $walk($data);
        return array_values(array_unique($values));
    }

    /**
     * Whether a key in EasyUBL data holds contact or bank details (the whole defaultContact and
     * payment blocks, and those fields wherever they turn up).
     *
     * @param string $key
     * @return bool
     */
    function easyUblIsPrivateKey($key) {
        return in_array(strtolower($key), array('defaultcontact', 'payment', 'contact', 'contacts', 'email', 'sms', 'phone',
            'mobile', 'telephone', 'bankname', 'bankregno', 'bankaccount', 'iban', 'bic', 'creditoridentifier'), true);
    }

    /**
     * A text as UTF-8 for the log masking: a LATIN9 regnskab's database texts arrive as ISO-8859-15 bytes, which
     * the /u patterns in easyUblMaskValue() refuse (preg_replace() returns null). Valid UTF-8 is kept as it is.
     *
     * @param string $text
     * @return string
     */
    function easyUblUtf8($text) {
        $text = (string)$text;
        return mb_check_encoding($text, 'UTF-8') ? $text : mb_convert_encoding($text, 'UTF-8', 'ISO-8859-15');
    }

    /**
     * A text or number for a log file with the contact and bank values masked: a value that is one of them
     * becomes «[removed]», and in a text each of them (3 characters or more) is masked where it stands as a
     * word of its own, as is anything that looks like an e-mail address.
     *
     * @param mixed $value
     * @param list<string> $privateValues From easyUblPrivateValues().
     * @return mixed
     */
    function easyUblMaskValue($value, array $privateValues) {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return $value;
        }
        if (is_string($value)) {
            $value = easyUblUtf8($value);
        }
        $privateValues = array_map('easyUblUtf8', $privateValues);
        if (in_array(trim((string)$value), $privateValues, true)) {
            return '[removed]';
        }
        if (!is_string($value)) {
            return $value;
        }
        // Should a pattern still fail (preg_replace() returns null), the text is not written at all, never unmasked.
        $failed = '[text, ' . mb_strlen($value) . ' characters]';
        foreach ($privateValues as $private) {
            if (strlen($private) >= 3) {
                $value = preg_replace('/(?<![\p{L}\p{N}])' . preg_quote($private, '/') . '(?![\p{L}\p{N}])/u', '[removed]', $value);
                if ($value === null) {
                    return $failed;
                }
            }
        }
        $value = preg_replace('/[^\s@"\'<>(),;:]+@[^\s@"\'<>(),;:]+\.[a-z]{2,}/i', '[e-mail removed]', $value);
        return $value === null ? $failed : $value;
    }

    /**
     * What Saldi sent to EasyUBL, made safe for a log file in temp/<db>/, which is under the web root
     * (SST-1003): the contact and bank fields are left out at any depth, and the other values are masked.
     *
     * @param mixed $value What was sent (createCompany()), or a part of it.
     * @param list<string> $privateValues From easyUblPrivateValues() on what was sent.
     * @return mixed The same structure without the contact and bank details.
     */
    function easyUblLogSafe($value, array $privateValues = array()) {
        if (!is_array($value)) {
            return easyUblMaskValue($value, $privateValues);
        }
        $safe = array();
        foreach ($value as $key => $item) {
            if (is_string($key) && easyUblIsPrivateKey($key)) {
                continue;
            }
            $safe[$key] = easyUblLogSafe($item, $privateValues);
        }
        return $safe;
    }

    /**
     * EasyUBL's answer for a log file in temp/<db>/ (SST-1003). The answer can echo what was sent in any
     * form, so no text from it is written: only known field names, and of those only values whose meaning
     * can be checked (the refusal flag as a boolean, numeric error codes 0-99999, ids in GUID form). Other
     * known fields are logged by their kind and size, unknown fields only counted, and a bare text answer
     * by its length.
     *
     * @param mixed $response The decoded answer.
     * @param list<string> $privateValues From easyUblPrivateValues() on what was sent.
     * @return array<string, mixed>|string
     */
    function easyUblLogAnswer($response, array $privateValues = array()) {
        if (!is_array($response)) {
            return easyUblAnswerSummary($response);
        }
        // Only these field names are written; any other key is counted, never written, as a key can carry data too.
        $known = array('hasEndpointPeppol', 'errorNumber', 'status', 'code', 'companyID', 'id', 'error', 'errors',
            'errorMessage', 'message', 'title', 'detail', 'type', 'traceId');
        $kept = array();
        $unknown = 0;
        // The private values that are numbers (phone, reg. no., account: digits with spaces, +, -, ., /, parentheses)
        // also as plain numbers without leading zeros, so «0042» sent is not kept as code 42. Text such as an
        // e-mail address is not a number, so digits in it do not count.
        $privateNumbers = array();
        foreach ($privateValues as $private) {
            if (!preg_match('/^[0-9\s+\-().\/]*[0-9][0-9\s+\-().\/]*$/', (string)$private)) {
                continue;
            }
            $digits = ltrim(preg_replace('/[^0-9]/', '', (string)$private), '0');
            $privateNumbers[] = $digits === '' ? '0' : $digits;
        }
        foreach ($response as $field => $value) {
            if (!in_array($field, $known, true)) {
                $unknown++;
                continue;
            }
            $number = is_int($value) ? $value : ((is_string($value) && preg_match('/^[0-9]{1,5}$/', $value)) ? (int)$value : null);
            if ($field === 'hasEndpointPeppol' && is_bool($value)) {
                $kept[$field] = $value;
            } elseif (in_array($field, array('errorNumber', 'status', 'code'), true) && $number !== null && $number >= 0 && $number <= 99999
                && !in_array((string)$number, $privateNumbers, true)) {
                $kept[$field] = $number;
            } elseif (in_array($field, array('companyID', 'id'), true) && is_string($value)
                && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value)) {
                $kept[$field] = $value;
            } else {
                $kept[$field] = easyUblAnswerSummary($value);
            }
        }
        if ($unknown > 0) {
            $kept['otherFields'] = $unknown;
        }
        return $kept;
    }

    /**
     * A value from EasyUBL's answer described without its content: «[text, 42 characters]», «[3 entries]», «[number]».
     *
     * @param mixed $value
     * @return string|bool|null
     */
    function easyUblAnswerSummary($value) {
        if ($value === null || is_bool($value)) {
            return $value;
        }
        if (is_array($value)) {
            return '[' . count($value) . ' entries]';
        }
        if (is_int($value) || is_float($value)) {
            return '[number]';
        }
        return '[text, ' . mb_strlen((string)$value) . ' characters]';
    }

    // Update company data at EasyUBL with new data from database
    function updateCompany() {
        global $apiKey, $db;

        // Get the existing company ID from the database
        $query = db_select("SELECT var_value FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);

        if(db_num_rows($query) === 0) {
            // No company ID exists, cannot update - need to create first
            return ['success' => false, 'message' => 'No company ID found. Please create a company first.'];
        }

        $res = db_fetch_array($query);
        $companyId = $res["var_value"];

        // Get fresh company data from the database
        $data = createCompany($apiKey);

        // Send update request to EasyUBL with the actual company ID
        $ch = curl_init();
        // 20260902 CL/LH  L4 finding integration-flows DEVY-1/3: bound the call so a hung EasyUBL/locator endpoint cannot wedge the request
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_URL, "https://easyubl.net/api/Company/Update/$companyId");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", "Authorization: ".$apiKey));
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $response = json_decode($response, true);
        curl_close($ch);

        $timestamp = date("Y-m-d-H-i-s");
        // The error logs below are written to temp/, which is under the web root, so they leave out the
        // contact and bank details, from what was sent and from EasyUBL's answer (SST-1003).
        $privateValues = easyUblPrivateValues($data);

        if ($response === false || isset($response["error"]) || isset($response["errorNumber"]) || $response === null || $response === "") {
            // An error occurred
            $errorNumber = curl_errno($ch);
            $errorMessage = curl_error($ch);
            $error = ['error' => $errorNumber, 'message' => $errorMessage, 'response' => easyUblLogAnswer($response, $privateValues), 'status code' => $httpCode];

            // Save error response in temp folder
            file_put_contents("../temp/$db/Update-company-error-$timestamp.json", easyubl_webhook_redact(json_encode($error, JSON_UNESCAPED_UNICODE)."\n".json_encode(easyUblLogSafe($data, $privateValues), JSON_UNESCAPED_UNICODE)));

            return ['success' => false, 'message' => 'Error updating company: ' . (is_string($errorMessage) ? $errorMessage : json_encode($errorMessage))];
        } else if (isset($response["hasEndpointPeppol"]) && (false === $response["hasEndpointPeppol"])) {
            $errorNumber = curl_errno($ch);
            $errorMessage = curl_error($ch);
            // The update registers the company as a recipient; EasyUBL refuses that when the CVR is a
            // Peppol endpoint elsewhere. Keep its answer, as the other error branches do, but not the
            // contact and bank details: temp/ is under the web root.
            $logged = json_encode(['response' => easyUblLogAnswer($response, $privateValues), 'status code' => $httpCode], JSON_UNESCAPED_UNICODE);
            file_put_contents("../temp/$db/Update-company-error-$timestamp.json", easyubl_webhook_redact($logged . "\n" . json_encode(easyUblLogSafe($data, $privateValues), JSON_UNESCAPED_UNICODE)));
            return ['success' => false,
                'message' => 'CVR is already registered in Semantics elsewhere, you have to cancel that first.',
                'easyUBL_message' => 'Error updating company: ' . json_encode($errorMessage, JSON_PRETTY_PRINT),
                'response' => $response,
                'status code' => $httpCode
            ];
        } else if ($httpCode < 200 || $httpCode >= 300) {
            // A 401 or 5xx without error fields in the body is a failure too, so updatedCompany is not set
            // and the update is tried again on the next send.
            $logged = json_encode(['response' => easyUblLogAnswer($response, $privateValues), 'status code' => $httpCode], JSON_UNESCAPED_UNICODE);
            file_put_contents("../temp/$db/Update-company-error-$timestamp.json", easyubl_webhook_redact($logged . "\n" . json_encode(easyUblLogSafe($data, $privateValues), JSON_UNESCAPED_UNICODE)));
            return ['success' => false, 'message' => "Error updating company: EasyUBL answered HTTP $httpCode", 'response' => $response, 'status code' => $httpCode];
        }

        // Save successful response in temp folder for debugging: like the error logs, only what easyUblLogAnswer()
        // keeps (e.g. id and hasEndpointPeppol), as an echo of the contact and bank details would sit under the web root.
        file_put_contents("../temp/$db/Update-company-success-$timestamp.json", easyubl_webhook_redact(json_encode(easyUblLogAnswer($response, $privateValues), JSON_UNESCAPED_UNICODE)));

        return ['success' => true, 'companyId' => $companyId, 'response' => $response];
    }

    // Getting the company id from the database
    function getCompanyID(){
        global $apiKey, $db;
        $sql = <<<SQL
            SELECT var_value 
            FROM settings 
            WHERE var_name = 'companyID' 
              AND var_grp = 'easyUBL'
        SQL;
        $query = db_select($sql, __FILE__ . " linje " . __LINE__);
        if(db_num_rows($query) === 0){
            // If the company id is not in the database, create it
            $guid = "00000000-0000-0000-0000-000000000000";
            $data = createCompany($apiKey);
            $ch = curl_init();
            // 20260902 CL/LH  L4 finding integration-flows DEVY-1/3: bound the call so a hung EasyUBL/locator endpoint cannot wedge the request
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            curl_setopt($ch, CURLOPT_URL, "https://easyubl.net/api/Company/Update/$guid");
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", "Authorization: ".$apiKey));
            curl_setopt($ch, CURLOPT_POST, 1);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            $response = curl_exec($ch);
            $response = json_decode($response, true);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            $timestamp = date("Y-m-d-H-i-s");
            // temp/ is under the web root: the error logs leave out the contact and bank details (SST-1003).
            $privateValues = easyUblPrivateValues($data);
            if ($response === false || isset($response["error"]) || isset($response["errorNumber"]) || $response === null || $response === ""){
				// An error occurred
				$errorNumber = curl_errno($ch);
				$errorMessage = curl_error($ch);
				$error = ['error' => $errorNumber, 'message' => $errorMessage, 'statusCode' => $httpCode];

				// save response in file in temp folder
				file_put_contents("../temp/$db/Create-in-nemhandel-error-$timestamp.json", easyubl_webhook_redact(json_encode($error, JSON_UNESCAPED_UNICODE)."\n".json_encode(easyUblLogSafe($data, $privateValues), JSON_UNESCAPED_UNICODE)));
				?>
				<script>
					alert("Der opstod en fejl under oprettelsen (Nemhandel). Prøv igen senere eller kontakt support.");
				</script>
				<?php
				exit;
			} elseif(isset($response["companyID"]) && $response["companyID"] === "00000000-0000-0000-0000-000000000000" || $httpCode >= 400) {
				// The locally observed status code tells a 503 from a 400 refusal, as in updateCompany()'s logs.
				$logged = json_encode(['response' => easyUblLogAnswer($response, $privateValues), 'status code' => $httpCode], JSON_UNESCAPED_UNICODE);
				file_put_contents("../temp/$db/Create-in-nemhandel-error-$timestamp.json", easyubl_webhook_redact($logged."\n".json_encode(easyUblLogSafe($data, $privateValues), JSON_UNESCAPED_UNICODE)));
				?>
				<script>
					alert("Der opstod en fejl under oprettelsen (Nemhandel). Prøv igen senere eller kontakt support");
				</script>
				<?php
				exit;
			}else{
                // Request successful
                $query = db_select("SELECT * FROM settings WHERE var_name = 'globalId'", __FILE__ . " linje " . __LINE__);
                $globalid = db_fetch_array($query)["var_value"];
                $companyId = $response["companyID"];
                $query = db_modify("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('companyID', 'easyUBL', '$companyId')", __FILE__ . " linje " . __LINE__);

                // Send the company id to ssl2.saldi.dk for storage
                $ch = curl_init();
                // 20260902 CL/LH  L4 finding integration-flows DEVY-1/3: bound the call so a hung EasyUBL/locator endpoint cannot wedge the request
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                curl_setopt($ch, CURLOPT_URL, "https://ssl3.saldi.dk/locator/locator.php?action=insertCompanyId&companyId=$companyId&globalId=$globalid");
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
                curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json"));
                $res = curl_exec($ch);

                // save response in file in temp folder
                $timestamp = date("Y-m-d-H-i-s");
                file_put_contents("../temp/$db/$timestamp.json", $res);
                curl_close($ch);
                return $companyId;
            }
        }else{
            $res = db_fetch_array($query);
            return $res["var_value"];
        }
    }

    // Sending the invoice to the recipient through easyUBL
    /**
     * @param array $data The invoice data to send
     * @param string $url The EasyUBL API endpoint URL
     * @param string $orderId The order ID for logging purposes
     */
    function getInvoicesOrder($data, $url, $orderId) {
        global $bruger_id, $db, $apiKey;
        $query = db_select("SELECT var_value FROM settings WHERE var_name = 'updatedCompany' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
        if(db_num_rows($query) == 0){
            $query = db_select("SELECT var_value FROM settings WHERE var_name = 'companyID' AND var_grp = 'easyUBL'", __FILE__ . " linje " . __LINE__);
            if(db_num_rows($query) > 0){
                $update_return_object = updateCompany();
                // Sending an invoice does not need the sender registered as a recipient, so a refused
                // update does not stop it: the answer is in temp/<db>/, and updatedCompany stays unset,
                // so the update is tried again on the next send.
                if($update_return_object['success']) {
                    $query = db_modify("INSERT INTO settings (var_name, var_grp, var_value) VALUES ('updatedCompany', 'easyUBL', 'true')", __FILE__ . " linje " . __LINE__);
                }
            }
        }
        $companyID = getCompanyID();
        if($companyID == "error"){
            die("Der er sket en fejl. Kontakt support.");
        }
        /* // For manual testing
        die(
            'URL: https://EasyUBL.net/api/SendDocuments/InvoiceCreditnote/' . htmlspecialchars($companyID) .
            '<pre>' .
            htmlspecialchars(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) .
            '</pre>'
        );
        */
        $ch = curl_init();

        $fullUrl = $url.$companyID;
        curl_setopt($ch, CURLOPT_URL, $fullUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data, JSON_UNESCAPED_UNICODE));
        curl_setopt($ch, CURLOPT_TIMEOUT, 30); // 20260604 - Add timeout to prevent hanging
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10); // 20260604 - Connection timeout

        $headers = array();
        $headers[] = 'Authorization: '.$apiKey;
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        // 20260706 - Capture headers via CURLOPT_HEADERFUNCTION instead of CURLOPT_HEADER +
        // CURLINFO_HEADER_SIZE substr()-splitting, which can mis-split on HTTP/2 responses.
        $responseHeaders = '';
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function($curl, $header) use (&$responseHeaders) {
            $responseHeaders .= $header;
            return strlen($header);
        });

        $result = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $fileId = !empty($orderId) ? $orderId : "no-id-" . substr(str_shuffle($characters), 0, 5);

        // 20260604 - Save raw response before JSON decoding for better error diagnosis
        file_put_contents("../temp/$db/fakture-result-raw-$fileId.txt", "URL: $fullUrl\nHTTP Code: $httpCode\nCompanyID: $companyID\n---HEADERS---\n" . $responseHeaders . "\n---RAW RESPONSE---\n" . $result);

        $outcome = easyubl_interpret_response($httpCode, $result, curl_errno($ch), curl_error($ch));
        curl_close($ch);
        if ($outcome['kind'] != 'ok') {
            easyUblSendFailed($outcome, $data, $fileId, $orderId);
        }
        $xml = $outcome['xml'];
        file_put_contents("../temp/$db/xml-$fileId.xml", $xml);
        $ch = curl_init();
        // 20260902 CL/LH  L4 finding integration-flows DEVY-1/3: bound the call so a hung EasyUBL/locator endpoint cannot wedge the request
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        $data = [
            "language" => "",
            "base64EncodedDocumentXml" => $outcome['base64']
        ];

        curl_setopt($ch, CURLOPT_URL, 'https://easyubl.net/api/HumanReadable/HTMLDocument');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, array("Content-Type: application/json", "Authorization: ".$apiKey));

        $result = curl_exec($ch);
        if (curl_errno($ch)) {
            echo 'Error:' . curl_error($ch);
        }
        file_put_contents("../temp/$db/$fileId.html", $result);
        curl_close($ch);

        return $fileId;
    }

    /**
     * A send to EasyUBL did not produce a document: log it, mark the order so the failure is
     * visible and a resend asks first, tell the user why, and stop. Never returns.
     *
     * @param array  $outcome From easyubl_interpret_response()
     * @param array  $data    The payload that was sent, kept in the log for support
     * @param string $fileId  Log file id (order id, or a random id when unknown)
     * @param int    $orderId ordrer.id, 0 when unknown
     */
    function easyUblSendFailed($outcome, $data, $fileId, $orderId) {
        global $db, $sprog_id;

        file_put_contents("../temp/$db/fakture-error-$fileId.txt",
            "HTTP $outcome[http_code] kind=$outcome[kind] errNo=" . var_export($outcome['err_no'], true)
            . "\nmessage: $outcome[message]\ndetail: $outcome[detail]"
            . "\n---SENT DATA---\n" . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        if ((int) $orderId > 0) {
            db_modify("UPDATE ordrer SET digital_status = 'SendFailed' WHERE id = " . (int) $orderId, __FILE__ . " linje " . __LINE__);
            // SST-882: keep EasyUBL's reason in the invoice's e-invoice history
            $failed = db_fetch_array(db_select("SELECT fakturanr, cvrnr FROM ordrer WHERE id = " . (int) $orderId, __FILE__ . " linje " . __LINE__));
            $failText = trim($outcome['message'] . ' ' . $outcome['detail']);
            einvoice_log_event((int) $orderId, (string) ($failed['fakturanr'] ?? ''), 'send', 'SendFailed',
                $failText !== '' ? $failText : "HTTP $outcome[http_code] $outcome[kind]", (string) ($failed['cvrnr'] ?? ''));
        }

        $txt = findtekst('5155|Digital afsendelse fejlede', $sprog_id) . "\n\n";
        switch ($outcome['kind']) {
            case 'transport':
                $txt .= findtekst('5158|Forbindelsesfejl til EasyUBL:', $sprog_id) . " $outcome[message]";
                break;
            case 'api_error':
                $txt .= findtekst('5157|EasyUBL afviste dokumentet:', $sprog_id) . " $outcome[message]";
                if ($outcome['err_no'] !== null) $txt .= " (errNo $outcome[err_no])";
                break;
            default:
                $txt .= str_replace('<variable>', (string) $outcome['http_code'],
                    findtekst('5156|EasyUBL svarede tomt eller ugyldigt (HTTP <variable>). Fakturaen er ikke registreret som sendt.', $sprog_id));
                if ($outcome['detail'] !== '') $txt .= "\n$outcome[detail]";
        }
        $txt .= "\n\n" . findtekst('5159|Kontrollér hos EasyUBL om dokumentet alligevel er modtaget, før du sender igen. Kontakt saldi.dk support med oplysningerne nedenfor.', $sprog_id);
        $txt .= "\nDB: $db\nFil-ID: $fileId";
        ?>
        <script>
            alert(<?php echo json_encode($txt, JSON_UNESCAPED_UNICODE); ?>);
        </script>
        <?php
        exit;
    }

    /**
     * SD-774: the document would go to a GLN of a Danish receiver, and neither the order nor the
     * debitor card has a CVR (einvoice_cvr_missing()). Receivers reject that, so nothing is sent:
     * no payload log, no EasyUBL call, digital_status untouched. The popup window opened by
     * window.open() shows why, with the NemHandel lookup link. Never returns.
     *
     * @param string     $ean      The EAN the document would have been sent to
     * @param int        $orderId  ordrer.id
     * @param string     $db       The tenant database, names the temp/<db>/ folder for the log file
     * @param string     $dbEncode $db_encode; 'UTF8' or the ISO-8859-1 page charset
     * @param int|string $sprogId  $sprog_id for findtekst()
     * @return never
     */
    function easyUblCvrMissing($ean, $orderId, $db, $dbEncode, $sprogId) {
        $charset = ($dbEncode == 'UTF8') ? 'UTF-8' : 'ISO-8859-1';
        file_put_contents("../temp/$db/cvr-missing-" . (int)$orderId . "-" . date("Y-m-d-H-i-s") . ".json",
            json_encode(array('error' => 'CVR missing for a GLN receiver (SD-774)', 'order_id' => (int)$orderId, 'ean' => (string)$ean)));

        $title = findtekst('5166|Fakturaen kan ikke sendes digitalt', $sprogId);
        $text = str_replace('%s', (string)$ean, findtekst('5167|Modtageren har EAN-nummer %s, men der er ikke angivet noget CVR-nummer, eller CVR-feltet indeholder EAN-nummeret. E-fakturaer til et EAN-nummer skal have modtagerens CVR-nummer, ellers bliver de afvist. Indtast CVR-nummeret på ordren eller debitorkortet, og send igen.', $sprogId));
        $link = findtekst('5163|Slå CVR op i NemHandelsregisteret', $sprogId);
        $close = findtekst('2172|Luk', $sprogId);
        $flags = ENT_QUOTES | ENT_SUBSTITUTE;
        print "<div style='max-width:640px;margin:40px auto;padding:20px 24px;border:1px solid #c33;border-radius:6px;background:#fff6f6;font-family:Arial,Helvetica,sans-serif;'>";
        print "<h2 style='margin-top:0;color:#a00;'>" . htmlspecialchars($title, $flags, $charset) . "</h2>";
        print "<p>" . htmlspecialchars($text, $flags, $charset) . "</p>";
        print "<p><a href='" . htmlspecialchars(einvoice_nemhandel_lookup_url(), $flags, $charset) . "' target='_blank' rel='noopener'>" . htmlspecialchars($link, $flags, $charset) . "</a></p>";
        print "<p><button type='button' onclick='window.close();'>" . htmlspecialchars($close, $flags, $charset) . "</button></p>";
        print "</div>";
        exit;
    }

    /**
     * SST-885: "Bemærkning til ordre" (ordrer.notes) is where customers keep internal remarks, and the
     * PDF prints it only when the form has the field. An e-document carries it as its note only when
     * the company has ticked "Send 'Bemærkning til ordre' med på e-fakturaer" (Ordrerelaterede valg).
     *
     * @param string|null $notes ordrer.notes
     * @return string The note to send; empty unless the setting is on
     */
    function easyUblOrderNote($notes) {
        if (get_settings_value("sendOrderNote", "easyUBL", "off") !== "on") {
            return "";
        }
        return (string)$notes;
    }

    // Setting up the invoice data
    /**
     * @param int $id The Orders ID
     * @param string $type The type of document (invoice or creditnote)
     * @param array $context SD-774: 'db_encode' and 'sprog_id' of the caller, for the missing-CVR page
     */
    function sendInvoice($id, $type, array $context = array()) {
        global $db;
        $query = db_select("SELECT * FROM adresser WHERE art = 'S'", __FILE__ . " linje " . __LINE__);
        $adresse = db_fetch_array($query);
        $query = db_select("SELECT * FROM ordrer WHERE id = " . (int)$id, __FILE__ . " linje " . __LINE__);
        $r_faktura = db_fetch_array($query);

        // get momssats of the order so that the moms can get reduced to that number.
        $ordre_moms = $r_faktura['momssats'];

        // Fall back to customer record (adresser) for EAN and CVR if the order row has none
        // (SST-884: CVR too, so a receiver validating DK-R-017 gets the card's CVR)
        // SD-774: a field holding only spaces counts as empty, so the card's value is used for it too
        if(trim((string)$r_faktura["ean"]) === ""){
            $r_faktura["ean"] = "";
        }
        // SD-774: a CVR field holding the EAN/GLN is no CVR either (einvoice_cvr_present()), so the card's CVR is used
        if(!einvoice_cvr_present($r_faktura["cvrnr"])){
            $r_faktura["cvrnr"] = "";
        }
        if((empty($r_faktura["ean"]) || empty($r_faktura["cvrnr"])) && !empty($r_faktura["konto_id"])){
            $q = db_select("SELECT ean, cvrnr FROM adresser WHERE id = " . intval($r_faktura["konto_id"]), __FILE__ . " linje " . __LINE__);
            $adresser_row = db_fetch_array($q) ?: array(); // SD-774: the card may be gone
            if(empty($r_faktura["ean"]) && trim((string)($adresser_row["ean"] ?? "")) !== ""){
                $r_faktura["ean"] = $adresser_row["ean"];
            }
            if(empty($r_faktura["cvrnr"]) && einvoice_cvr_present($adresser_row["cvrnr"] ?? "")){
                $r_faktura["cvrnr"] = $adresser_row["cvrnr"];
            }
        }

        $initials = explode(" ", $r_faktura["firmanavn"]);
        foreach($initials as $key => $value){
            $initials[$key] = mb_substr($value, 0, 1, "UTF-8");
        }
        $initials = implode("", $initials);

        $type = strtolower(trim($type));
        if($type == "creditnote"){
            $creditNote = "Cre";
        }else{
            $creditNote = "Inv";
        }
        $cvrnr_with_prefix = "";
        // plain EAN/GLN (no colon) vs formatted "schemeId:value"
        if(!empty($r_faktura["ean"]) && strpos($r_faktura["ean"], ":") === false){
            $endpointId = $r_faktura["ean"];
            $endpointType = "GLN";
        } else if(!empty($r_faktura["ean"]) && strpos($r_faktura["ean"], ":") !== false){
            // Change === true to !== false
            $endpointId = trim(explode(":", $r_faktura["ean"])[1]);
            $endpointType = trim(explode(":", $r_faktura["ean"])[0]);
            if($endpointType === "0088"){
                // SST-905: ICD 0088 is the GS1 GLN, so "0088:<gln>" is routed like a plain EAN, and companyId comes from the CVR below
                $endpointType = "GLN";
            } else if(is_numeric($endpointType)){
                $peppolSchemes = [
                    "0184" => ["prefix" => "DK", "type" => "DK:CVR"],
                    "0007" => ["prefix" => "SE", "type" => "SE:ORGNR"],
                    "9908" => ["prefix" => "NO", "type" => "NO:ORGNR"],
                    "0192" => ["prefix" => "NO", "type" => "NO:ORG"],
                    "0037" => ["prefix" => "FI", "type" => "FI:OVT"],
                    "0106" => ["prefix" => "NL", "type" => "NL:KVK"],
                    "0190" => ["prefix" => "NL", "type" => "NL:OINO"],
                    "0204" => ["prefix" => "DE", "type" => "DE:LWID"],
                    "9958" => ["prefix" => "DE", "type" => "DE:LID"],
                    "9920" => ["prefix" => "ES", "type" => "ES:VAT"],
                ];
                if(isset($peppolSchemes[$endpointType])){
                    $endpointId = $peppolSchemes[$endpointType]["prefix"] . $endpointId;
                    $endpointType = $peppolSchemes[$endpointType]["type"];
                } else {
                    $endpointType = "DK:CVR";
                }
                $cvrnr_with_prefix = $endpointId;
            }
        } else {
            if(preg_match('/^\d/', $r_faktura["cvrnr"])){
                $endpointId = "DK".$r_faktura["cvrnr"];
                $endpointType = "DK:CVR";
            } else {
                // CVR already has country prefix (e.g. SE123456789, NO987654321)
                $cvrTypes = [
                    "SE" => "SE:ORGNR", "NO" => "NO:ORG", "FI" => "FI:OVT",
                    "NL" => "NL:KVK",   "DE" => "DE:LWID", "ES" => "ES:VAT",
                ];
                $endpointId = $r_faktura["cvrnr"];
                $countryPrefix = strtoupper(substr($r_faktura["cvrnr"], 0, 2));
                $endpointType = $cvrTypes[$countryPrefix] ?? "DK:CVR";
            }
        }
        if($cvrnr_with_prefix == ""){
            if($r_faktura["cvrnr"]) {
                // Check if CVR number starts with digits only (Danish CVR)
                if (preg_match('/^\d/', $r_faktura["cvrnr"])) {
                    // Danish CVR - add DK prefix
                    $cvrnr_with_prefix = "DK" . $r_faktura["cvrnr"];
                } else {
                    // Already has country prefix (SE, NO, etc.) - use as is
                    $cvrnr_with_prefix = $r_faktura["cvrnr"];
                }
            }elseif($endpointType !== "GLN" && !einvoice_cvr_missing($r_faktura["ean"], $r_faktura["cvrnr"], $r_faktura["land"] ?? "")){
                // SD-774: a Danish receiver on a GLN scheme ("GLN:...") goes on to easyUblCvrMissing() below, which says what is missing
                // No CVR and no GLN — cannot route via Peppol
                file_put_contents("../temp/$db/missing-cvr-error-" . date("Y-m-d-H-i-s") . ".json", json_encode(["error" => "Missing CVR number", "order_id" => $id, "customer" => $r_faktura["firmanavn"]], JSON_PRETTY_PRINT));
                ?>
                <script>
                    alert("Fejl: Kunden mangler både CVR-nummer og EAN/GLN-nummer. Mindst ét af disse kræves til Peppol-transmission. Venligst opdater kundeoplysningerne og prøv igen.");
                </script>
                <?php
                exit;
            }
        }
        // 20261019 CL/MJ SST-870 The prefix in the CVR field still decides companyId, including
        // the Greenland/Faroe rewrite, because that is a statement about the number itself. It is
        // only the weaker source for the address: a customer can be Swedish and have no CVR on
        // file at all, which is how 33 of MEDSHOP's invoices went out saying Denmark.
        $cvrCountry = ($cvrnr_with_prefix !== "") ? strtoupper(substr($cvrnr_with_prefix, 0, 2)) : "";

        // Greenland (GL) and Faroe Islands (FO) should be sent as DK in companyId
        if($cvrCountry == "GL" || $cvrCountry == "FO"){
            $cvrnr_with_prefix = "DK" . substr($cvrnr_with_prefix, 2);
            $cvrCountry = "DK";
        }

        // The invoice's own country field decides the address; the CVR prefix is the fallback, and
        // DK the last resort when the field is empty or holds something unrecognised. Keeping DK
        // last means an unexpected value behaves exactly as it did before SST-870.
        $countryCode = countryCodeIso2($r_faktura["land"] ?? "", $cvrCountry);
        if($countryCode === ""){
            $countryCode = "DK";
        }
        // Both are inside the Danish VAT area for e-invoicing, as the companyId rewrite above says.
        if($countryCode === "GL" || $countryCode === "FO"){
            $countryCode = "DK";
        }

        // The delivery address carries its own country when lev_land is filled - goods can go to
        // one country while the invoice goes to another - and otherwise follows the customer's.
        $deliveryCountryCode = countryCodeIso2($r_faktura["lev_land"] ?? "", $countryCode);
        if($deliveryCountryCode === "GL" || $deliveryCountryCode === "FO"){
            $deliveryCountryCode = "DK";
        }
        // 20260604 - Validate recipient address to prevent E-APS24003 transmission errors
        // Prepare customer address with fallback logic
        $customerAddr1 = trim($r_faktura["addr1"]);
        $customerBynavn = trim($r_faktura["bynavn"]);
        $customerPostnr = trim($r_faktura["postnr"]);
        $customerAddr2 = trim($r_faktura["addr2"]);
        $customerKontakt = trim($r_faktura["kontakt"]);
        
        $levAddr1 = trim($r_faktura["lev_addr1"]);
        $levBynavn = trim($r_faktura["lev_bynavn"]);
        $levPostnr = trim($r_faktura["lev_postnr"]);
        $levAddr2 = trim($r_faktura["lev_addr2"]);
        $levKontakt = trim($r_faktura["lev_kontakt"]);
        
        // If customer main address is empty, use delivery address for customer postal address
        if(empty($customerAddr1) || empty($customerBynavn) || empty($customerPostnr)){
            if(!empty($levAddr1) && !empty($levBynavn) && !empty($levPostnr)){
                // Use delivery address as fallback for customer address
                $customerAddr1 = $levAddr1;
                $customerBynavn = $levBynavn;
                $customerPostnr = $levPostnr;
                $customerAddr2 = $levAddr2;
                $customerKontakt = $levKontakt;
            }
        }

        $customerAddress = splitStreetAddress($customerAddr1, $customerAddr2);
        $deliveryAddress = splitStreetAddress($levAddr1, $levAddr2);

        // Delivery address - use best available address
        if($levAddr1 !== "" && $levBynavn !== "" && $levPostnr !== ""){
            $deliverAddress = [
                
                "streetName" => $deliveryAddress['streetName'],
                "buildingNumber" => $deliveryAddress['buildingNumber'],
                "inhouseMail" => $r_faktura["email"],
                "additionalStreetName" => $deliveryAddress['additionalStreetName'],
                "attentionName" => $levKontakt,
                "cityName" => $levBynavn,
                "postalCode" => $levPostnr,
                "countrySubentity" => "",
                "addressLine" => "",
                "countryCode" => $deliveryCountryCode
            ];
        }else if($customerAddr1 !== "" && $customerBynavn !== "" && $customerPostnr !== ""){
            // 20260604 - Fallback to main address if delivery address is incomplete
            $deliverAddress = [
                "streetName" => $customerAddress['streetName'],
                "buildingNumber" => $customerAddress['buildingNumber'],
                "inhouseMail" => $r_faktura["email"],
                "additionalStreetName" => $customerAddress['additionalStreetName'],
                "attentionName" => $customerKontakt,
                "cityName" => $customerBynavn,
                "postalCode" => $customerPostnr,
                "countrySubentity" => "",
                "addressLine" => "",
                "countryCode" => $countryCode
            ];
        }else{
            $deliverAddress = [
                "streetName" => "",
                "buildingNumber" => "",
                "inhouseMail" => "",
                "additionalStreetName" => "",
                "attentionName" => "",
                "cityName" => "",
                "postalCode" => "",
                "countrySubentity" => "",
                "addressLine" => "",
                "countryCode" => ""
            ];
        }
        // SD-774: a Danish receiver reached on a GLN needs its CVR on the invoice. The order's EAN/CVR
        // already fall back to the debitor card above (SST-884), so this is the value that would be sent.
        if (einvoice_cvr_missing($r_faktura["ean"], $r_faktura["cvrnr"], $r_faktura["land"] ?? "")) {
            easyUblCvrMissing(trim((string)$r_faktura["ean"]), $id, $db, (string)($context["db_encode"] ?? "UTF8"), $context["sprog_id"] ?? 1);
        }

        // 20261021 CL/MJ SST-873 EasyUBL's API has no field for PaymentMeansCode and takes one
        // paymentMeans object rather than a list, so the code it writes is decided entirely by
        // which of the fields are filled. Reg.nr. and account number give a Danish 42, which is
        // the format a foreign recipient's bank cannot act on. Leaving them out when the invoice
        // is foreign and an IBAN is on file is the only lever Saldi has for asking for 30 or 58,
        // and it is safe in exactly that case because IBAN and BIC are then left to identify the
        // account. Without an IBAN nothing changes and the invoice keeps its 42.
        $invoiceCurrency = strtoupper(trim($r_faktura["valuta"] ?? ""));
        // An empty currency is this install's own, not a foreign one.
        $foreignPayment = ($countryCode !== "DK") || ($invoiceCurrency !== "" && $invoiceCurrency !== "DKK");

        // Stamdata stores both exactly as typed and an IBAN is usually written in groups of four.
        // The legacy OIOUBL generator in includes/oioublfunk.php strips the spaces for the same
        // reason; EasyUBL is only given the account identifiers, so they have to be usable ones.
        $paymentIban = preg_replace('/\s+/', '', (string)($adresse["iban"] ?? ""));
        $paymentBic = preg_replace('/\s+/', '', (string)($adresse["swift"] ?? ""));
        $paymentRegNo = $adresse["bank_reg"];
        $paymentAccount = $adresse["bank_konto"];

        if($foreignPayment && $paymentIban !== ""){
            $paymentRegNo = "";
            $paymentAccount = "";
        }

        $data = [
            "invoiceCreditnote" => $creditNote,
            "id" => $r_faktura["fakturanr"],
            "issueDate" => date("c", strtotime($r_faktura["fakturadate"])),
            "dueDate" => usdate(forfaldsdag($r_faktura['fakturadate'], $r_faktura['betalingsbet'], $r_faktura['betalingsdage']))."T00:00:00.000Z",
            "deliveryDate" => date("c", strtotime($r_faktura["levdate"])),
            "orderReference" => $r_faktura['id'] ?? "", //TODO
            "invoiceReference" => "", //TODO
            "salesOrderID" => $r_faktura["ordrenr"],
            "note" => easyUblOrderNote($r_faktura["notes"]), // 20261029 CL/MJ SST-885
            "buyerReference" => $r_faktura["kundeordnr"],
            "accountingCost" => "0",
            "externalReference" => "",
            "accountingCustomerParty" => [
                "endpointId" =>  $endpointId, //$r_faktura["ean"], // 5790002747557
                "endpointIdType" => $endpointType, // GLN = Global Location Number (EAN)
                "name" => $r_faktura["firmanavn"],
                "companyId" => $cvrnr_with_prefix,
                "postalAddress" => [
                    "streetName" => $customerAddress['streetName'],
                    "buildingNumber" => $customerAddress['buildingNumber'],
                    "inhouseMail" => $r_faktura["email"],
                    "additionalStreetName" => $customerAddress['additionalStreetName'],
                    "attentionName" => $customerKontakt,
                    "cityName" => $customerBynavn,
                    "postalCode" => $customerPostnr,
                    "countrySubentity" => "",
                    "addressLine" => "",
                    "countryCode" => $countryCode
                ],
                "contact" => [
                    "initials" => ($initials !== null && $initials !== "") ? $initials : "",
                    "name" => ($customerKontakt !== "") ? $customerKontakt : $r_faktura["firmanavn"],
                    "telephone" => strval($r_faktura["phone"]),
                    "electronicMail" => $r_faktura["email"]
                ]
            ],
            // Not needed when Customer and Payer are the same
            // "buyerCustomerParty" => [
            //     "endpointId" => "", 
            //     "endpointIdType" => "", 
            //     "name" => "", 
            //     "companyId" => "", 
            //     "postalAddress" => [
            //         "streetName" => "", 
            //         "buildingNumber" => "", 
            //         "inhouseMail" => "", 
            //         "additionalStreetName" => "", 
            //         "attentionName" => "", 
            //         "cityName" => "", 
            //         "postalCode" => "", 
            //         "countrySubentity" => "", 
            //         "addressLine" => "", 
            //         "countryCode" => "", 
            //     ], 
            //     "contact" => [
            //         "initials" => "", 
            //         "name" => "", 
            //         "telephone" => "", 
            //         "electronicMail" => "", 
            //     ]
            // ], 
            "documentCurrencyCode" => $r_faktura["valuta"],
            //(float)number_format((float)$r_faktura["sum"], 2)
            "totalAmount" => round((float)$r_faktura["sum"], 2), ## 20260518 - NTR - Fix values over a thousand being truncated to the thousands.

            "deliverAddress" => $deliverAddress,
            "paymentMeans" => [
                "bankName" => $adresse["bank_navn"],
                "bankRegNo" => $paymentRegNo,
                "bankAccount" => $paymentAccount,
                "bic" => $paymentBic,
                "iban" => $paymentIban,
                "creditorIdentifier" => "",
                "paymentID" => ""
            ],
            "additionalDocuments" => [
                // Template
                // [
                // "iD" => "",
                // "documentType" => "",
                // "documentDescription" => "",
                // "fileName" => "",
                // "base64Object" => "",
                // ],
            ],
            "allowanceCharges" => [
                //Template
                //I don't think this needs to be filled unless it's actually has charges
                //[
                //    "isCharge" => true,
                //    "reasonCode" => "",
                //    "reason": => "",
                //    "percentage"=> 0,
                //    "amount" => 0,
                //    "baseAmount" => 0
                //],
            ],
        ];

        $query = db_select("SELECT * FROM ordrelinjer WHERE ordre_id = " . (int)$id . " ORDER BY posnr", __FILE__ . " linje " . __LINE__);
        $line = [];
        while ($res = db_fetch_array($query)) {

            $res["rabat"] = abs((float)$res["rabat"]);
            // SST-746: a negative unit price (a discount line) goes out as a negative quantity at a positive price
            $linePrice = einvoice_line_quantity_price($res["antal"], $res["pris"], $creditNote == "Cre");
            $res["antal"] = $linePrice["quantity"];
            $res["pris"] = $linePrice["price"];
            $res["momssats"] = min(abs((float)$res["momssats"]), abs((float)$ordre_moms));
            if ($res["momsfri"] == 'on' || $res["omvbet"]) {
                $res["momssats"] = 0;
            }
            $res["beskrivelse"] = strip_tags($res["beskrivelse"]);
            if(trim($res["beskrivelse"]) == ""){
                continue;
            }
            if((float)$res["antal"] == 0) {
                $res["antal"] = 1;
                $res["pris"] = 0;
                $res["rabat"] = 0;
            }
            file_put_contents("../temp/$db/ordrelinjer.json", json_encode($res, JSON_PRETTY_PRINT), FILE_APPEND);
            if($res["rabat"] > 0) {
                $price = $res["pris"];
                $price *= ($res["procent"]/100);
                $discPrct = $res["rabat"];
                $discAmount = $price * ($discPrct / 100) * $res["antal"];
                $lineAmount = $res["antal"] * ($price - ($price/100 * $discPrct));
            }else{
                $price = $res["pris"];
                $price *= ($res["procent"]/100);
                $discAmount = 0;
                $discPrct = 0;
                $lineAmount = $res["antal"] * $price;
            }
            if($res["momssats"] == null){
                $res["momssats"] = 0;
            }
            // remove html tags from the description (beskrivelse)

            $beskrivelse = var2str($res["beskrivelse"], $id, $res['posnr'], $res["varenr"], $res["antal"], $res["enhed"], $price, $res["rabat"], $res["procent"], $res["serienr"], $res["momssats"]);
            $line[] = array(
                "id" => strval($res["posnr"]),
                "quantity" => $res["antal"],
                "quantityUnitCode" => "EA",
                "price" => $price,
                "discountPercent" => $discPrct,
                "discountAmount" => round($discAmount, 2), ## 20260518 - NTR - Fix imprecision that leads to 0 and 9 trails. 20260604 - Removed duplicate discountAmount
                "vatPercent" => ($res["momssats"] != "" && $res["momssats"] != null) ? min(abs((float)$res["momssats"]), abs((float)$ordre_moms)): 0,
                "lineAmount" => $lineAmount,
                "priceInclTax" => false,
                "taxOnProfit" => false,
                "name" => ($res["varenr"] != "" && $res["varenr"] != null && $res["varenr"] != "null") ? $res["varenr"] : "txt",
                "description" => $beskrivelse,
                "accountingCost" => "",
                "commodityCode" => "",
                "isAllowanceCharge" => false, // SST-746: a discount is a line with a negative quantity, never an allowance (EasyUBL rejected those, BR-S-08 / UNCL 5189)
                "item" => [
                    "buyersItemID" => "",
                    "sellersItemID" => ($res["varenr"] != "" && $res["varenr"] != null && $res["varenr"] != "null") ? strval($res["varenr"]) : "",
                    "standardItemID" => "",
                    "standardItemScheme" => "",
                    "cN8" => "",
                    "additionalItemProperti" => [],
                ],
            );
        }
        $data["invoiceLines"] = $line;
        // 20261007 MJ SST-860 An empty string is not a legal-entity identifier. Customers
        // registered with an EAN/GLN and no CVR take the GLN branch above, which leaves
        // $cvrnr_with_prefix empty, and the payload then carried "companyId": "". Schematron
        // rule DK-R-017 requires schemeID 0184 (CVR) whenever PartyLegalEntity/CompanyID is
        // present for a Danish customer, and Brøndby Kommune rejected faktura 12034 because
        // the sent XML carried the GLN there under schemeID 0088 instead. Omit the key when
        // we have no CVR, so there is no empty value downstream to substitute for. A bare
        // "DK" is the same case with only the prefix applied.
        if ($cvrnr_with_prefix === "" || $cvrnr_with_prefix === "DK") {
            unset($data["accountingCustomerParty"]["companyId"]);
        }
        file_put_contents("../temp/$db/data.json", json_encode($data, JSON_PRETTY_PRINT), FILE_APPEND);

        // 20260604 - Validate required fields before transmission to prevent E-APS24003 errors
        $missingFields = [];
        
        if((empty($cvrnr_with_prefix) || $cvrnr_with_prefix === "DK") && $endpointType !== "GLN"){
            $missingFields[] = "CVR-nummer";
        }
        // Check customer address (which may have been set to delivery address as fallback)
        if(empty($customerAddr1)){
            $missingFields[] = "Gadeadresse";
        }
        if(empty($customerBynavn)){
            $missingFields[] = "By";
        }
        if(empty($customerPostnr)){
            $missingFields[] = "Postnummer";
        }
        if(empty($data["invoiceLines"]) || count($data["invoiceLines"]) === 0){
            $missingFields[] = "Ordrelinjer";
        }
        
        if(!empty($missingFields)){
            error_log(json_encode(["error" => "Påkrævede felter mangler", "missing_fields" => $missingFields, "order_id" => $id], JSON_PRETTY_PRINT));
            ?>
            <script>
                alert("Fejl ved sending til Peppol:\n\nManglende felter: <?php echo htmlspecialchars(implode(', ', $missingFields)); ?>\n\nKontroller venligst ordren og kundeoplysningerne før transmission.");
            </script>
            <?php
            exit;
        }

        $name = getInvoicesOrder($data, "https://EasyUBL.net/api/SendDocuments/InvoiceCreditnote/", $id);

        return $name;
    }
    // dosen't get used
    /**
     * @param int $id The Orders ID
     */
    function sendOrder($id){
        $query = db_select("SELECT * FROM ordrer WHERE id = $id", __FILE__ . " linje " . __LINE__);
        $r_faktura = db_fetch_array($query);
        $orderAddress = splitStreetAddress($r_faktura["addr1"], $r_faktura["addr2"]);
        $orderDeliveryAddress = splitStreetAddress($r_faktura["lev_addr1"], $r_faktura["lev_addr2"]);
        if($r_faktura["lev_addr1"] !== ""){
            $deliverAddress = [
                "streetName" => $orderDeliveryAddress['streetName'],
                "buildingNumber" => $orderDeliveryAddress['buildingNumber'],
                "inhouseMail" => $r_faktura["email"],
                "additionalStreetName" => $orderDeliveryAddress['additionalStreetName'],
                "attentionName" => $r_faktura["lev_kontakt"],
                "cityName" => $r_faktura["lev_bynavn"],
                "postalCode" => $r_faktura["lev_postnr"],
                "countrySubentity" => "",
                "addressLine" => "",
                "countryCode" => "DK"
            ];
            $deliverParty = [
                "endpointId" => "DK $r_faktura[ean]",
                "endpointIdType" => "0184",
                "name" => $r_faktura["firmanavn"],
                "companyId" => "DK $r_faktura[ean]",
                "postalAddress" => [
                    "streetName" => $orderAddress['streetName'],
                    "buildingNumber" => $orderAddress['buildingNumber'],
                    "inhouseMail" => $r_faktura["email"],
                    "additionalStreetName" => $orderAddress['additionalStreetName'],
                    "attentionName" => $r_faktura["firmanavn"],
                    "cityName" => $r_faktura["bynavn"],
                    "postalCode" => $r_faktura["postnr"],
                    "countrySubentity" => "",
                    "addressLine" => "",
                    "countryCode" => "DK"
                ],
                "contact" => [
                    "initials" => "",
                    "name" => ($r_faktura["kontakt"] !== "") ? $r_faktura["kontakt"] : $r_faktura["firmanavn"],
                    "telephone" => strval($r_faktura["phone"]),
                    "electronicMail" => $r_faktura["email"]
                ]
            ];
        }else{
            $deliverAddress = [
                "streetName" => "",
                "buildingNumber" => "",
                "inhouseMail" => "",
                "additionalStreetName" => "",
                "attentionName" => "",
                "cityName" => "",
                "postalCode" => "",
                "countrySubentity" => "",
                "addressLine" => "",
                "countryCode" => ""
            ];
            $deliverParty = [
                "endpointId" => "",
                "endpointIdType" => "",
                "name" => "",
                "companyId" => "",
                "postalAddress" => [
                    "streetName" => "",
                    "buildingNumber" => "",
                    "inhouseMail" => "",
                    "additionalStreetName" => "",
                    "attentionName" => "",
                    "cityName" => "",
                    "postalCode" => "",
                    "countrySubentity" => "",
                    "addressLine" => "",
                    "countryCode" => ""
                ],
                "contact" => [
                    "initials" => "",
                    "name" => "",
                    "telephone" => "",
                    "electronicMail" => ""
                ]
            ];
        }
        $data = [
            "id" => "",
            "issueDate" => $r_faktura["fakturadate"]."T00:00:00.000Z",
            "dueDate" => usdate(forfaldsdag($r_faktura['fakturadate'], $r_faktura['betalingsbet'], $r_faktura['betalingsdage']))."T00:00:00.000Z",
            "deliveryDate" => $r_faktura["levdate"]."T00:00:00.000Z",
            "salesOrderID" => $r_faktura["id"],
            "note" => easyUblOrderNote($r_faktura["notes"]), // 20261029 CL/MJ SST-885
            "buyerReference" => $r_faktura["firmanavn"],
            "accountingCost" => "0",
            "accountingCustomerParty" => [
                "endpointId" => "DK$r_faktura[cvrnr]",
                "endpointIdType" => "0184",
                "name" => $r_faktura["firmanavn"],
                "companyId" => "DK$r_faktura[cvrnr]",
                "postalAddress" => [
                    "streetName" => $orderAddress['streetName'],
                    "buildingNumber" => $orderAddress['buildingNumber'],
                    "inhouseMail" => $r_faktura["email"],
                    "additionalStreetName" => $orderAddress['additionalStreetName'],
                    "attentionName" => $r_faktura["firmanavn"],
                    "cityName" => $r_faktura["bynavn"],
                    "postalCode" => $r_faktura["postnr"],
                    "countrySubentity" => "",
                    "addressLine" => "",
                    "countryCode" => "DK"
                ],
                "contact" => [
                    "initials" => "",
                    "name" => ($r_faktura["kontakt"] !== "") ? $r_faktura["kontakt"] : $r_faktura["firmanavn"],
                    "telephone" => strval($r_faktura["tlf"]),
                    "electronicMail" => $r_faktura["email"]
                ]
            ],
            "buyerCustomerParty" => [
                "endpointId" => "DK$r_faktura[cvrnr]33557799",
                "endpointIdType" => "0184",
                "name" => $r_faktura["firmanavn"],
                "companyId" => "DK$r_faktura[cvrnr]33557799",
                "postalAddress" => [
                    "streetName" => $orderAddress['streetName'],
                    "buildingNumber" => $orderAddress['buildingNumber'],
                    "inhouseMail" => $r_faktura["email"],
                    "additionalStreetName" => $orderAddress['additionalStreetName'],
                    "attentionName" => $r_faktura["firmanavn"],
                    "cityName" => $r_faktura["bynavn"],
                    "postalCode" => $r_faktura["postnr"],
                    "countrySubentity" => "",
                    "addressLine" => "",
                    "countryCode" => "DK"
                ],
                "contact" => [
                    "initials" => "",
                    "name" => ($r_faktura["kontakt"] !== "") ? $r_faktura["kontakt"] : $r_faktura["firmanavn"],
                    "telephone" => strval($r_faktura["phone"]),
                    "electronicMail" => $r_faktura["email"]
                ]
            ],
            "deliveryParty" => $deliverParty,
            "documentCurrencyCode" => $r_faktura["valuta"],
            "deliverAddress" => $deliverAddress,
        ];
        $query = db_select("SELECT * FROM ordrelinjer WHERE ordre_id = $id ORDER BY posnr", __FILE__ . " linje " . __LINE__);
        $line = [];
        while ($res = db_fetch_array($query)) {
            if ($res["rabat"] > 0) {
                $discAmount = round((float)$res["pris"] * ((float)$res["rabat"] / 100), 0);
                $price = $res["pris"] - $discAmount;
                $price = $price - ($price*0.20);
                $discPrct = $res["rabat"];
            } else {
                $price = (float)$res["pris"];
                $discAmount = 0;
                $discPrct = 0;
            }
            $beskrivelse = var2str($res["beskrivelse"], $id, $res['posnr'], $res["varenr"], $res["antal"], $res["enhed"], $price, $res["rabat"], $res["procent"], $res["serienr"], $res["momssats"]);
            $line[] = array(
                "id" => $res["id"],
                "quantity" => round($res["antal"], 0),
                "quantityUnitCode" => "EA",
                "price" => $price,
                "discountPercent" => round((float)$discPrct, 0),
                "discountAmount" => round($discAmount, 2), ## 20260518 - NTR - Fix imprecision that leads to 0 and 9 trails.
                "vatPercent" => round($res["momssats"], 0),
                "lineAmount" => $price,
                "priceInclTax" => true,
                "taxOnProfit" => true,
                "name" => $res["varenr"],
                "description" => $beskrivelse,
                "accountingCost" => "",
                "commodityCode" => ""
            );
        }
        $data["invoiceLines"] = $line;
        $name = getInvoicesOrder($data, "https://easyubl.net/api/SendDocuments/Order/", $id);
        return $name;
    }
?>
