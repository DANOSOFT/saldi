<?php
// 20261210 CL/MMR SST-1045: The confirmation goes out only for a booking this visitor's session made through Mit salg, while Mit salg has the booking's customer signed in at this regnskab, as updateBooking in api.php asks; any other id is answered 403 before the booking is read.
//                 It goes to the booking's customer, not to a customer the request names.
// 20261218 CDX/ASR Require the requested tenant to have booking enabled before public booking access.
// 20261219 CDX/ASR Complete confirmation for an owned, bound and invoiced booking after its licence ends.
    $header = "nix";
    $bg = "nix";
    include(__DIR__ . "/../includes/connect.php");
    include(__DIR__ . "/../includes/std_func.php");
    include_once(__DIR__ . "/../includes/publicTenantDb.php");
    include_once(__DIR__ . "/../includes/bookingAccess.php");
    include_once(__DIR__ . "/../includes/bookingPaymentCompletion.php");
    include_once(__DIR__ . "/shopLookup.php"); // mySaleBookingAccess(); it loads includes/stdFunc/rentalBookingCustomer.php

    $data = json_decode(file_get_contents('php://input'), true);
    $startDate = $data['start_date'];
    $endDate = $data['end_date'];
    $price = $data['price'];
    $db = public_tenant_db($data['db'] ?? '');
    $bookingEnabled = booking_enabled_for_database($db);
    if (!$bookingEnabled) {
        $bookingCompletionIds = booking_completion_session_ids($db, true, $data['booking_id'] ?? 0);
        require_booking_access((bool)$bookingCompletionIds, true);
    }
    $bookingId = (int)($data['booking_id'] ?? 0);

    $connection = db_connect($sqhost, $squser, $sqpass, $db);
    if (!$bookingEnabled) {
        require_booking_access(booking_completion_bound($db, $bookingCompletionIds, true, null, true), true);
    }
    // Only a booking this visitor's session made through Mit salg, while Mit salg has the booking's customer signed in at
    // this regnskab, as updateBooking in api.php asks (mySaleBookingAccess()).
    $access = mySaleBookingAccess(rental_booking_session_read(), session_id(), ifset($data, "booking_id", 0), $db, 'rental_booking_cust_id');
    if ($access !== 'ok') {
        http_response_code(403);
        echo json_encode(["sent" => false, "error" => $access === 'unknown' ? "Unknown booking" : "Not signed in"]);
        exit;
    }

    $query = db_select("SELECT * FROM adresser WHERE art = 'S'", __FILE__ . " linje " . __LINE__);
    $row = db_fetch_array($query);

    $query = db_select("SELECT * FROM rentalperiod WHERE id = $bookingId", __FILE__ . " linje " . __LINE__);
    $periodRow = db_fetch_array($query);
    // The confirmation goes to the booking's customer; a booking gone since the check above has none, and nothing is sent.
    $custId = $periodRow ? (int)$periodRow['cust_id'] : 0;
    if ($custId <= 0) {
        echo json_encode(["sent" => false, "error" => "Unknown booking"]);
        exit;
    }
    $itemId = $periodRow ? (int)$periodRow['item_id'] : 0;
    $orderId = $periodRow ? (int)$periodRow['order_id'] : 0;
    $query = db_select("SELECT * FROM rentalitems WHERE id = $itemId", __FILE__ . " linje " . __LINE__);
    $itemRow = db_fetch_array($query);
    $query = db_select("SELECT * FROM ordrer WHERE id = $orderId", __FILE__ . " linje " . __LINE__);
    $orderRow = db_fetch_array($query);
    $query = db_select("SELECT * FROM adresser WHERE id = $custId", __FILE__ . " linje " . __LINE__);
    $userRow = db_fetch_array($query);
    $userEmail = $userRow["email"];
    $query = db_select("SELECT * FROM ordrelinjer WHERE ordre_id = $orderId", __FILE__ . " linje " . __LINE__);
    // Calculate total including moms
    $total = $orderRow["sum"] + $orderRow["moms"];

    // Format total to have 2 decimals and change dot to comma
    $total = number_format($total, 2, ',', '');

    // include email template
    include(__DIR__ . '/new-email.php');

    // autoload phpmailer through composer
    require __DIR__ . '/../../vendor/autoload.php';
    use PHPMailer\PHPMailer\PHPMailer;
    use PHPMailer\PHPMailer\SMTP;
    use PHPMailer\PHPMailer\Exception;
    $query = db_select("SELECT * FROM rentalmail WHERE id = 1", __FILE__ . " linje " . __LINE__);
    if(db_num_rows($query) > 0){
       $mailRow = db_fetch_array($query);
       try{
            $mail = new PHPMailer(true);
            $mail->SMTPDebug = SMTP::DEBUG_OFF;                      // Enable verbose debug output
            $mail->isSMTP();                                            // Send using SMTP
            $mail->Host     = $mailRow["host"];                       // Set the SMTP server to send through                       
            $mail->Username = $mailRow["username"];           // SMTP username
            $mail->Password = $mailRow["password"];                    // SMTP password
            $mail->SMTPSecure = 'tls';         // Enable TLS encryption; `PHPMailer::ENCRYPTION_SMTPS` also accepted
            $mail->Port       = 587;                                    // TCP port to connect to
            //Recipients
            $mail->setFrom($row["email"], $row["firmanavn"]);
            $mail->AddAddress($userEmail);     // Add a recipient
            // Content
            $mail->AddEmbeddedImage('images/okok.gif', 'okok'); // Specify the image file path and a unique CID
            $mail->isHTML(true);                                  // Set email format to HTML
            $mail->Subject = 'Ordrebekraeftelse';
            $mail->Body    =  $emailTemp;
            $mail->AltBody = "Hej du har betalt for leje af $itemRow[item_name] fra $startDate til $endDate.\n Venlig hilsen $row[firmanavn]";
            $mail->send();
        }catch(Exception $e){
            file_put_contents("../temp/$db/error-$timestamp.json", $e->errorMessage());
            echo json_encode(["sent" => false, "msg" => "Mail kunne ikke sendes til $userEmail"]);
            exit;
        }
    }else{
        try{
            $mail = new PHPMailer(true);
            $mail->SMTPDebug = SMTP::DEBUG_OFF;                      // Enable verbose debug output
            $mail->isSMTP();                                            // Send using SMTP
            $mail->Host       = $_SERVER['SERVER_NAME'];                       // Set the SMTP server to send through                       
            //$mail->SMTPSecure = 'tls';         // Enable TLS encryption; `PHPMailer::ENCRYPTION_SMTPS` also accepted
            //$mail->Port       = 587;                                    // TCP port to connect to
            //Recipients
            $mail->setFrom("$db@$_SERVER[SERVER_NAME]", 'Saldi');
            $mail->AddAddress($userEmail);     // Add a recipient
            // Content
            $mail->AddEmbeddedImage('images/okok.gif', 'okok'); // Specify the image file path and a unique CID
            $mail->isHTML(true);                                  // Set email format to HTML
            $mail->Subject = 'Ordrebekraeftelse';
            $mail->Body    =  $emailTemp;
            $mail->AltBody = "Hej du har betalt for leje af $itemRow[item_name] fra $startDate til $endDate.\n Venlig hilsen $row[firmanavn]";
            $mail->send();
        }catch(Exception $e){
            file_put_contents("../temp/$db/error-$timestamp.json", $e->errorMessage());
            echo json_encode(["sent" => false, "msg" => "Mail kunne ikke sendes til $userEmail"]);
            exit;
        }
    }
   
   echo json_encode(["sent" => true, "msg" => "Mail sendt til $userEmail"]);
