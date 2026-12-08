<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;

require_once __DIR__ . '/vendor/autoload.php';

function createQuotationMailer($senderName)
{
    $password = getenv('MEGA_MODULARS_SMTP_APP_PASSWORD');
    $localConfig = __DIR__ . '/smtp.local.php';
    if (($password === false || trim($password) === '') && is_file($localConfig)) {
        $password = require $localConfig;
    }
    if (!is_string($password) || trim($password) === '') {
        throw new Exception('The quotation SMTP app password is missing.');
    }

    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = 'smtp.gmail.com';
    $mail->SMTPAuth = true;
    $mail->Username = 'reach.mmi26@gmail.com';
    $mail->Password = preg_replace('/\s+/', '', $password);
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = 587;
    $mail->CharSet = 'UTF-8';
    $mail->SMTPDebug = SMTP::DEBUG_CLIENT;
    $mail->Debugoutput = static function ($message) {
        // Log authentication status codes without logging the SMTP conversation.
        if (preg_match('/^SMTP ERROR: (?:AUTH|Username|Password|User & Password) command failed: ([45]\d{2})[ -]([45]\.\d+\.\d+)/', $message, $status)) {
            error_log("Quotation SMTP authentication rejected ({$status[1]} {$status[2]}).");
        }
    };
    $mail->setFrom($mail->Username, $senderName);

    return $mail;
}

/**
 * Send each quotation email separately over the same SMTP connection.
 */
function dispatchQuotationMails(array $messages): bool
{
    try {
        $mail = createQuotationMailer('Mega Modulars');
        $mail->SMTPKeepAlive = true;
        $mail->isHTML(true);
        $mail->smtpConnect();
    } catch (Exception $e) {
        error_log('Quotation SMTP connection failed: ' . $e->getMessage());
        return false;
    }

    $allSent = true;
    try {
        foreach ($messages as [$toEmail, $toName, $subject, $bodyHTML, $pdfAttachment]) {
            $mail->clearAddresses();
            $mail->clearAttachments();
            try {
                $mail->addAddress($toEmail, $toName);
                $mail->Subject = $subject;
                $mail->Body = $bodyHTML;
                $mail->AltBody = html_entity_decode(strip_tags(str_replace(['</p>', '</tr>', '<br>', '<br />'], "\n", $bodyHTML)), ENT_QUOTES, 'UTF-8');
                $mail->addStringAttachment($pdfAttachment, 'Mega-Modulars-Quotation.pdf', 'base64', 'application/pdf');
                $mail->send();
            } catch (Exception $e) {
                $allSent = false;
                error_log('Quotation email failed: ' . $e->getMessage());
            }
        }

        return $allSent;
    } finally {
        $mail->smtpClose();
    }
}
