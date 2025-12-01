<?php
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require __DIR__ . "/PHPMailer/PHPMailer.php";
require __DIR__ . "/PHPMailer/SMTP.php";
require __DIR__ . "/PHPMailer/Exception.php";

function sendAppMail($to, $subject, $htmlBody, $from = "no-reply@eaclothing.com") {
    $mail = new PHPMailer(true);

    try {
        // SMTP Settings
        $mail->isSMTP();
        $mail->Host = "smtp.gmail.com"; 
        $mail->SMTPAuth = true;
        $mail->Username = "hariharanhgs6575@gmail.com";    // YOUR GMAIL
        $mail->Password = "knvouhrlgdtwquto";     // APP PASSWORD below
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; 
        $mail->Port = 587;

        // Senders
        $mail->setFrom($mail->Username, "EA Clothing");
        $mail->addAddress($to);

        // Email content
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $htmlBody;

        return $mail->send();
    } catch (Exception $e) {
        error_log("Mail Error: {$e->getMessage()}");
        return false;
    }
}
