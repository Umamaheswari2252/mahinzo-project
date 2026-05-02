<?php

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/email_helper.php';
require_once __DIR__ . '/order_bill_pdf_helper.php';

if (!function_exists('mhnz_ensure_order_bill_email_support')) {
    function mhnz_ensure_order_bill_email_support(PDO $pdo): void
    {
        static $checked = false;

        if ($checked) {
            return;
        }

        try {
            $columnStmt = $pdo->query("SHOW COLUMNS FROM orders LIKE 'customer_email'");
            if (!$columnStmt || !$columnStmt->fetch(PDO::FETCH_ASSOC)) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN customer_email VARCHAR(100) NULL AFTER customer_phone");
            }
        } catch (Throwable $exception) {
            error_log('Order bill email support column check failed: ' . $exception->getMessage());
        }

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS order_email_logs (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                    order_id INT NOT NULL,
                    email_type VARCHAR(80) NOT NULL,
                    recipient_email VARCHAR(190) NOT NULL,
                    email_subject VARCHAR(255) NULL,
                    transport VARCHAR(40) NULL,
                    status ENUM('sent', 'failed') NOT NULL DEFAULT 'sent',
                    error_message TEXT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    sent_at DATETIME NULL,
                    UNIQUE KEY uniq_order_email (order_id, email_type, recipient_email),
                    KEY idx_order_email_status (order_id, email_type, status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        } catch (Throwable $exception) {
            error_log('Order bill email log table creation failed: ' . $exception->getMessage());
        }

        $checked = true;
    }
}

if (!function_exists('mhnz_base64url_encode')) {
    function mhnz_base64url_encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}

if (!function_exists('mhnz_base64url_decode')) {
    function mhnz_base64url_decode(string $value)
    {
        $padding = strlen($value) % 4;
        if ($padding > 0) {
            $value .= str_repeat('=', 4 - $padding);
        }

        return base64_decode(strtr($value, '-_', '+/'), true);
    }
}

if (!function_exists('mhnz_normalize_email_address')) {
    function mhnz_normalize_email_address(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
    }
}

if (!function_exists('mhnz_order_bill_email_secret')) {
    function mhnz_order_bill_email_secret(): string
    {
        $configured = function_exists('mhnz_email_config_value')
            ? mhnz_email_config_value('MAHINZO_BILL_LINK_SECRET', '')
            : trim((string) getenv('MAHINZO_BILL_LINK_SECRET'));
        if ($configured !== '') {
            return $configured;
        }

        $seed = [
            defined('SITE_URL') ? SITE_URL : '',
            defined('RAZORPAY_KEY_SECRET') ? (string) RAZORPAY_KEY_SECRET : '',
            __DIR__,
        ];

        return hash('sha256', implode('|', $seed));
    }
}

if (!function_exists('mhnz_absolute_frontend_url')) {
    function mhnz_absolute_frontend_url(string $path = ''): string
    {
        $relativePath = function_exists('base_url') ? base_url($path) : ('/' . ltrim($path, '/'));
        $siteUrl = '';

        if (function_exists('mhnz_email_config_value')) {
            $siteUrl = rtrim(mhnz_email_config_value('MAHINZO_SITE_URL', ''), '/');
        }

        if ($siteUrl === '' && defined('SITE_URL')) {
            $siteUrl = SITE_URL;
        }

        if ($siteUrl === '') {
            $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $siteUrl = $protocol . '://' . $host;
        }

        return rtrim($siteUrl, '/') . '/' . ltrim($relativePath, '/');
    }
}

if (!function_exists('mhnz_generate_order_bill_download_token')) {
    function mhnz_generate_order_bill_download_token(int $orderId, string $customerEmail, int $expiresAt): string
    {
        $payload = [
            'order_id' => $orderId,
            'email' => mhnz_normalize_email_address($customerEmail),
            'exp' => $expiresAt,
        ];

        $payloadSegment = mhnz_base64url_encode(json_encode($payload, JSON_UNESCAPED_SLASHES));
        $signature = hash_hmac('sha256', $payloadSegment, mhnz_order_bill_email_secret(), true);

        return $payloadSegment . '.' . mhnz_base64url_encode($signature);
    }
}

if (!function_exists('mhnz_is_valid_order_bill_download_token')) {
    function mhnz_is_valid_order_bill_download_token(array $order, string $token): bool
    {
        $token = trim($token);
        if ($token === '' || strpos($token, '.') === false) {
            return false;
        }

        [$payloadSegment, $signatureSegment] = explode('.', $token, 2);
        if ($payloadSegment === '' || $signatureSegment === '') {
            return false;
        }

        $expectedSignature = mhnz_base64url_encode(
            hash_hmac('sha256', $payloadSegment, mhnz_order_bill_email_secret(), true)
        );

        if (!hash_equals($expectedSignature, $signatureSegment)) {
            return false;
        }

        $payloadJson = mhnz_base64url_decode($payloadSegment);
        if (!is_string($payloadJson) || $payloadJson === '') {
            return false;
        }

        $payload = json_decode($payloadJson, true);
        if (!is_array($payload)) {
            return false;
        }

        $tokenOrderId = (int) ($payload['order_id'] ?? 0);
        $tokenEmail = mhnz_normalize_email_address((string) ($payload['email'] ?? ''));
        $expiresAt = (int) ($payload['exp'] ?? 0);

        if ($tokenOrderId <= 0 || $expiresAt <= time()) {
            return false;
        }

        $orderId = (int) ($order['id'] ?? 0);
        $orderEmail = mhnz_normalize_email_address((string) ($order['customer_email'] ?? ''));

        return $tokenOrderId === $orderId && $tokenEmail !== '' && $tokenEmail === $orderEmail;
    }
}

if (!function_exists('mhnz_build_order_bill_download_url')) {
    function mhnz_build_order_bill_download_url(array $order, string $customerEmail, int $ttlSeconds = 172800): string
    {
        $orderId = (int) ($order['id'] ?? 0);
        $expiresAt = time() + max(300, $ttlSeconds);
        $token = mhnz_generate_order_bill_download_token($orderId, $customerEmail, $expiresAt);

        return mhnz_absolute_frontend_url(
            'download_bill.php?order_id=' . $orderId . '&token=' . rawurlencode($token)
        );
    }
}

if (!function_exists('mhnz_build_order_bill_attachment_name')) {
    function mhnz_build_order_bill_attachment_name(array $order): string
    {
        $orderNumber = mhnz_resolve_order_number(
            (int) ($order['id'] ?? 0),
            $order['created_at'] ?? null,
            $order['order_number'] ?? null
        );

        $safeOrderNumber = preg_replace('/[^A-Za-z0-9_-]+/', '-', $orderNumber) ?: ('order-' . (int) ($order['id'] ?? 0));
        return 'Mahinzo-Bill-' . $safeOrderNumber . '.pdf';
    }
}

if (!function_exists('mhnz_fetch_order_bill_email_log')) {
    function mhnz_fetch_order_bill_email_log(PDO $pdo, int $orderId, string $emailType, string $recipientEmail): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT status, sent_at
             FROM order_email_logs
             WHERE order_id = ? AND email_type = ? AND recipient_email = ?
             LIMIT 1"
        );
        $stmt->execute([$orderId, $emailType, $recipientEmail]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }
}

if (!function_exists('mhnz_store_order_bill_email_log')) {
    function mhnz_store_order_bill_email_log(
        PDO $pdo,
        int $orderId,
        string $emailType,
        string $recipientEmail,
        string $subject,
        string $status,
        ?string $errorMessage = null
    ): void {
        $transport = mhnz_email_transport_name();
        $sentAt = $status === 'sent' ? date('Y-m-d H:i:s') : null;

        $stmt = $pdo->prepare(
            "INSERT INTO order_email_logs
                (order_id, email_type, recipient_email, email_subject, transport, status, error_message, sent_at, created_at)
             VALUES
                (?, ?, ?, ?, ?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE
                email_subject = VALUES(email_subject),
                transport = VALUES(transport),
                status = VALUES(status),
                error_message = VALUES(error_message),
                sent_at = VALUES(sent_at),
                created_at = NOW()"
        );

        $stmt->execute([
            $orderId,
            $emailType,
            $recipientEmail,
            $subject,
            $transport,
            $status,
            $errorMessage,
            $sentAt,
        ]);
    }
}

if (!function_exists('mhnz_fetch_order_items_for_bill')) {
    function mhnz_fetch_order_items_for_bill(PDO $pdo, int $orderId): array
    {
        $stmt = $pdo->prepare(
            "SELECT *,
                    COALESCE(total_amount, qty * price) AS line_total
             FROM order_items
             WHERE order_id = ?
             ORDER BY id ASC"
        );
        $stmt->execute([$orderId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

if (!function_exists('mhnz_resolve_order_notification_email')) {
    function mhnz_resolve_order_notification_email(PDO $pdo, array &$order): string
    {
        $orderEmail = mhnz_normalize_email_address((string) ($order['customer_email'] ?? ''));
        if ($orderEmail !== '') {
            return $orderEmail;
        }

        $sessionEmail = mhnz_normalize_email_address((string) ($_SESSION['user_email'] ?? ''));
        if ($sessionEmail !== '') {
            $orderEmail = $sessionEmail;
        }

        $userId = (int) ($order['user_id'] ?? 0);
        if ($orderEmail === '' && $userId > 0) {
            $stmt = $pdo->prepare("SELECT email FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $userRow = $stmt->fetch(PDO::FETCH_ASSOC);
            $orderEmail = mhnz_normalize_email_address((string) ($userRow['email'] ?? ''));
        }

        if ($orderEmail === '') {
            return '';
        }

        try {
            $pdo->prepare("UPDATE orders SET customer_email = ? WHERE id = ?")->execute([
                $orderEmail,
                (int) ($order['id'] ?? 0),
            ]);
            $order['customer_email'] = $orderEmail;
        } catch (Throwable $exception) {
            error_log('Failed to sync order customer email: ' . $exception->getMessage());
        }

        if (!isset($_SESSION['user_email']) || $_SESSION['user_email'] === '') {
            $_SESSION['user_email'] = $orderEmail;
        }

        return $orderEmail;
    }
}

if (!function_exists('mhnz_send_order_bill_email')) {
    function mhnz_send_order_bill_email(PDO $pdo, int $orderId): array
    {
        $emailType = 'order_confirmation_bill';
        mhnz_ensure_order_bill_email_support($pdo);

        $orderStmt = $pdo->prepare(
            "SELECT *
             FROM orders
             WHERE id = ?
             LIMIT 1"
        );
        $orderStmt->execute([$orderId]);
        $order = $orderStmt->fetch(PDO::FETCH_ASSOC);

        if (!$order) {
            return [
                'success' => false,
                'message' => 'Order not found for email dispatch.',
            ];
        }

        $customerEmail = mhnz_resolve_order_notification_email($pdo, $order);
        if ($customerEmail === '') {
            return [
                'success' => false,
                'message' => 'No valid customer email found for this order.',
            ];
        }

        $existingLog = mhnz_fetch_order_bill_email_log($pdo, $orderId, $emailType, $customerEmail);
        if (($existingLog['status'] ?? '') === 'sent') {
            return [
                'success' => true,
                'skipped' => true,
                'message' => 'Order bill email already sent.',
                'recipient' => $customerEmail,
            ];
        }

        $items = mhnz_fetch_order_items_for_bill($pdo, $orderId);
        $pdfData = mhnz_order_bill_pdf_build($order, $items);
        $attachmentName = mhnz_build_order_bill_attachment_name($order);
        $orderNumber = mhnz_resolve_order_number(
            (int) $order['id'],
            $order['created_at'] ?? null,
            $order['order_number'] ?? null
        );
        $customerName = trim((string) ($order['customer_name'] ?? 'Customer'));
        $totalAmount = number_format((float) ($order['total_amount'] ?? 0), 2);
        $paymentMethod = strtoupper((string) ($order['payment_method'] ?? 'COD')) === 'COD'
            ? 'Cash on Delivery'
            : 'Online Payment';
        $downloadUrl = mhnz_build_order_bill_download_url($order, $customerEmail);
        $trackOrderUrl = mhnz_absolute_frontend_url('track-order.php');
        $linkValidityText = '48 hours';
        $subject = 'Your Mahinzo order is confirmed - invoice attached';

        $htmlBody = "
        <html>
        <body style='margin:0; padding:24px; background:#f4f6fb; font-family:Arial, sans-serif; color:#1f2937;'>
            <div style='max-width:640px; margin:0 auto; background:#ffffff; border-radius:20px; overflow:hidden; box-shadow:0 18px 48px rgba(15,23,42,0.12);'>
                <div style='padding:28px 32px; background:linear-gradient(135deg, #5b21b6 0%, #f97316 100%); color:#ffffff;'>
                    <p style='margin:0; font-size:12px; letter-spacing:0.14em; text-transform:uppercase; opacity:0.85;'>Mahinzo Order Update</p>
                    <h1 style='margin:12px 0 0; font-size:30px; line-height:1.2;'>Your order is confirmed</h1>
                    <p style='margin:10px 0 0; font-size:15px; line-height:1.7; opacity:0.92;'>Invoice attached and secure download link included for quick access.</p>
                </div>

                <div style='padding:32px;'>
                    <p style='margin:0 0 16px; font-size:16px;'>Hi " . htmlspecialchars($customerName, ENT_QUOTES) . ",</p>
                    <p style='margin:0 0 22px; font-size:15px; line-height:1.8; color:#4b5563;'>
                        Thank you for shopping with Mahinzo. Your order has been placed successfully, and your invoice PDF is attached with this email.
                    </p>

                    <div style='background:#f8fafc; border:1px solid #e2e8f0; border-radius:18px; padding:20px 22px; margin-bottom:24px;'>
                        <p style='margin:0 0 10px; font-size:14px;'><strong>Order ID:</strong> " . htmlspecialchars($orderNumber, ENT_QUOTES) . "</p>
                        <p style='margin:0 0 10px; font-size:14px;'><strong>Total:</strong> Rs. " . $totalAmount . "</p>
                        <p style='margin:0; font-size:14px;'><strong>Payment Method:</strong> " . htmlspecialchars($paymentMethod, ENT_QUOTES) . "</p>
                    </div>

                    <div style='margin:0 0 24px;'>
                        <a href='" . htmlspecialchars($downloadUrl, ENT_QUOTES) . "' style='display:inline-block; margin:0 12px 12px 0; padding:14px 22px; border-radius:14px; background:#5b21b6; color:#ffffff; text-decoration:none; font-weight:700;'>Download Invoice</a>
                        <a href='" . htmlspecialchars($trackOrderUrl, ENT_QUOTES) . "' style='display:inline-block; margin:0 12px 12px 0; padding:14px 22px; border-radius:14px; background:#f8fafc; color:#334155; text-decoration:none; font-weight:700; border:1px solid #cbd5e1;'>Track Order</a>
                    </div>

                    <p style='margin:0 0 14px; font-size:14px; line-height:1.8; color:#4b5563;'>
                        The download link is protected and valid for " . $linkValidityText . ". If it expires, you can still access your bill after logging in to your Mahinzo account.
                    </p>
                    <p style='margin:0; font-size:13px; line-height:1.8; color:#6b7280;'>
                        If the button does not work, copy and open this link:<br>
                        <a href='" . htmlspecialchars($downloadUrl, ENT_QUOTES) . "' style='color:#5b21b6; word-break:break-all;'>" . htmlspecialchars($downloadUrl, ENT_QUOTES) . "</a>
                    </p>
                </div>

                <div style='padding:20px 32px; background:#f8fafc; border-top:1px solid #e5e7eb; color:#6b7280; font-size:12px; line-height:1.7;'>
                    Need help? Reply to this email or contact Mahinzo support.
                </div>
            </div>
        </body>
        </html>";

        $plainTextBody = "Hi {$customerName},\n\n"
            . "Your Mahinzo order has been confirmed.\n"
            . "Order ID: {$orderNumber}\n"
            . "Total: Rs. {$totalAmount}\n"
            . "Payment Method: {$paymentMethod}\n\n"
            . "Your invoice PDF is attached with this email.\n"
            . "Secure download link (valid for {$linkValidityText}): {$downloadUrl}\n"
            . "Track your order: {$trackOrderUrl}\n";

        try {
            mhnz_email_autoload();

            $mail = new PHPMailer(true);
            mhnz_configure_mailer($mail, 'Mahinzo Billing');
            $mail->addAddress($customerEmail, $customerName !== '' ? $customerName : $customerEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = $plainTextBody;
            $mail->addStringAttachment($pdfData, $attachmentName, PHPMailer::ENCODING_BASE64, 'application/pdf');
            $mail->send();

            mhnz_store_order_bill_email_log($pdo, $orderId, $emailType, $customerEmail, $subject, 'sent');

            return [
                'success' => true,
                'message' => 'Order bill email sent successfully.',
                'recipient' => $customerEmail,
                'download_url' => $downloadUrl,
            ];
        } catch (Exception $exception) {
            mhnz_store_order_bill_email_log(
                $pdo,
                $orderId,
                $emailType,
                $customerEmail,
                $subject,
                'failed',
                $exception->getMessage()
            );

            error_log('Order bill email send failed: ' . $exception->getMessage());

            return [
                'success' => false,
                'message' => 'Order bill email send failed.',
                'recipient' => $customerEmail,
                'error' => $exception->getMessage(),
            ];
        }
    }
}