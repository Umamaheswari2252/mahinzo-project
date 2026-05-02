<?php

declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;

$projectRoot = dirname(__DIR__);

require_once $projectRoot . '/frontend/includes/email_helper.php';

mhnz_email_autoload();

$config = mhnz_email_config();
$recipient = trim((string) ($argv[1] ?? $config['from_address']));

if ($recipient === '') {
    fwrite(STDERR, "Recipient email missing.\n");
    exit(1);
}

if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Invalid recipient email: {$recipient}\n");
    exit(1);
}

try {
    $mail = new PHPMailer(true);
    mhnz_configure_mailer($mail, $config['from_name']);
    $mail->addAddress($recipient);
    $mail->isHTML(true);
    $mail->Subject = 'Mahinzo SMTP test';
    $mail->Body = '<p>This is a test email from Mahinzo SMTP configuration.</p>';
    $mail->AltBody = 'This is a test email from Mahinzo SMTP configuration.';
    $mail->send();

    fwrite(STDOUT, "Mail sent successfully to {$recipient}\n");
    fwrite(STDOUT, 'Transport: ' . mhnz_email_transport_name() . "\n");
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, "Mail send failed: " . $exception->getMessage() . "\n");
    fwrite(STDERR, 'Transport: ' . mhnz_email_transport_name() . "\n");
    fwrite(STDERR, 'SMTP host: ' . $config['smtp_host'] . "\n");
    fwrite(STDERR, 'SMTP user: ' . $config['smtp_user'] . "\n");
    fwrite(STDERR, 'SMTP password: ' . ($config['smtp_pass'] === '' ? 'blank' : 'set') . "\n");
    exit(1);
}