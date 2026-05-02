<?php
// Shared PHPMailer bootstrap/config for frontend mail flows.

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

if (!function_exists('mhnz_email_autoload')) {
    function mhnz_email_autoload(): void
    {
        static $loaded = false;

        if ($loaded) {
            return;
        }

        $autoloadPath = __DIR__ . '/../../vendor/autoload.php';
        if (file_exists($autoloadPath)) {
            require_once $autoloadPath;
        }

        $loaded = true;
    }
}

if (!function_exists('mhnz_email_project_root')) {
    function mhnz_email_project_root(): string
    {
        return dirname(__DIR__, 2);
    }
}

if (!function_exists('mhnz_email_parse_env_file')) {
    function mhnz_email_parse_env_file(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            return [];
        }

        $values = [];
        $lines = file($filePath, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            return [];
        }

        foreach ($lines as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, '#') || str_starts_with($line, ';')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $separatorPosition = strpos($line, '=');
            if ($separatorPosition === false) {
                continue;
            }

            $key = trim(substr($line, 0, $separatorPosition));
            $value = trim(substr($line, $separatorPosition + 1));

            if ($key === '') {
                continue;
            }

            if (
                strlen($value) >= 2 &&
                (
                    ($value[0] === '"' && substr($value, -1) === '"') ||
                    ($value[0] === "'" && substr($value, -1) === "'")
                )
            ) {
                $quote = $value[0];
                $value = substr($value, 1, -1);
                if ($quote === '"') {
                    $value = strtr($value, [
                        '\n' => "\n",
                        '\r' => "\r",
                        '\t' => "\t",
                        '\"' => '"',
                        '\\\\' => '\\',
                    ]);
                }
            } else {
                $commentPosition = strpos($value, ' #');
                if ($commentPosition !== false) {
                    $value = rtrim(substr($value, 0, $commentPosition));
                }
            }

            $values[$key] = $value;
        }

        return $values;
    }
}

if (!function_exists('mhnz_email_file_config')) {
    function mhnz_email_file_config(): array
    {
        static $config = null;

        if (is_array($config)) {
            return $config;
        }

        $root = mhnz_email_project_root();
        $config = [];

        foreach ([$root . '/.env', $root . '/.env.local'] as $filePath) {
            $config = array_merge($config, mhnz_email_parse_env_file($filePath));
        }

        return $config;
    }
}

if (!function_exists('mhnz_email_config_value')) {
    function mhnz_email_config_value(string $key, string $default = ''): string
    {
        $envValue = getenv($key);
        if ($envValue !== false) {
            return trim((string) $envValue);
        }

        if (isset($_ENV[$key])) {
            return trim((string) $_ENV[$key]);
        }

        if (isset($_SERVER[$key])) {
            return trim((string) $_SERVER[$key]);
        }

        $fileConfig = mhnz_email_file_config();
        if (array_key_exists($key, $fileConfig)) {
            return trim((string) $fileConfig[$key]);
        }

        return $default;
    }
}

if (!function_exists('mhnz_email_config')) {
    function mhnz_email_config(): array
    {
        static $config = null;

        if (is_array($config)) {
            return $config;
        }

        $smtpSecure = strtolower(mhnz_email_config_value('MAHINZO_SMTP_SECURE', 'tls'));
        $smtpPortDefault = $smtpSecure === 'ssl' ? '465' : '587';

        $smtpHost = mhnz_email_config_value('MAHINZO_SMTP_HOST', 'smtp.gmail.com');
        $smtpUser = mhnz_email_config_value('MAHINZO_SMTP_USER', 'mahinzo2026@gmail.com');
        $smtpPass = mhnz_email_config_value('MAHINZO_SMTP_PASS', '');
        $smtpPort = (int) mhnz_email_config_value('MAHINZO_SMTP_PORT', $smtpPortDefault);
        $fromAddress = mhnz_email_config_value(
            'MAHINZO_FROM_EMAIL',
            $smtpUser !== '' ? $smtpUser : 'mahinzo2026@gmail.com'
        );

        $config = [
            'smtp_host' => $smtpHost,
            'smtp_user' => $smtpUser,
            'smtp_pass' => $smtpPass,
            'smtp_port' => $smtpPort > 0 ? $smtpPort : (int) $smtpPortDefault,
            'smtp_secure' => $smtpSecure,
            'site_url' => rtrim(mhnz_email_config_value('MAHINZO_SITE_URL', ''), '/'),
            'from_address' => $fromAddress,
            'from_name' => mhnz_email_config_value('MAHINZO_FROM_NAME', 'Mahinzo'),
            'timeout' => max(5, (int) mhnz_email_config_value('MAHINZO_SMTP_TIMEOUT', '20')),
            'debug' => in_array(
                strtolower(mhnz_email_config_value('MAHINZO_SMTP_DEBUG', '0')),
                ['1', 'true', 'yes', 'on'],
                true
            ),
            'has_explicit_smtp_config' => (
                mhnz_email_config_value('MAHINZO_SMTP_HOST', '') !== '' ||
                mhnz_email_config_value('MAHINZO_SMTP_USER', '') !== '' ||
                mhnz_email_config_value('MAHINZO_SMTP_PASS', '') !== '' ||
                mhnz_email_config_value('MAHINZO_SMTP_PORT', '') !== '' ||
                mhnz_email_config_value('MAHINZO_SMTP_SECURE', '') !== ''
            ),
        ];

        $config['smtp_ready'] = (
            $config['smtp_host'] !== '' &&
            $config['smtp_user'] !== '' &&
            $config['smtp_pass'] !== ''
        );

        return $config;
    }
}

if (!function_exists('mhnz_email_default_from_address')) {
    function mhnz_email_default_from_address(): string
    {
        $config = mhnz_email_config();
        return $config['from_address'];
    }
}

if (!function_exists('mhnz_email_transport_name')) {
    function mhnz_email_transport_name(): string
    {
        $config = mhnz_email_config();
        if ($config['smtp_ready']) {
            return 'smtp';
        }

        if ($config['has_explicit_smtp_config']) {
            return 'smtp_incomplete';
        }

        return 'mail';
    }
}

if (!function_exists('mhnz_configure_mailer')) {
    function mhnz_configure_mailer(PHPMailer $mail, string $fromName = 'Mahinzo'): void
    {
        $config = mhnz_email_config();
        $fromAddress = mhnz_email_default_from_address();

        $mail->CharSet = 'UTF-8';
        $mail->Timeout = $config['timeout'];

        if ($config['smtp_ready']) {
            $mail->isSMTP();
            $mail->Host = $config['smtp_host'];
            $mail->SMTPAuth = true;
            $mail->Username = $config['smtp_user'];
            $mail->Password = $config['smtp_pass'];
            $mail->Port = $config['smtp_port'];

            if ($config['smtp_secure'] === 'ssl' || $config['smtp_secure'] === 'smtps') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } else {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            }
        } elseif ($config['has_explicit_smtp_config']) {
            throw new RuntimeException(
                'SMTP configuration is incomplete. Update MAHINZO_SMTP_* values in .env.local before sending mail.'
            );
        } else {
            $mail->isMail();
        }

        if ($config['debug']) {
            $mail->SMTPDebug = 2;
            $mail->Debugoutput = static function (string $message, int $level): void {
                error_log('PHPMailer[' . $level . ']: ' . $message);
            };
        }

        $mail->setFrom($fromAddress, $fromName);
    }
}

if (!function_exists('sendContactEmail')) {
    function sendContactEmail($to, $name, $phone, $email, $subject, $message)
    {
        mhnz_email_autoload();

        $mail = new PHPMailer(true);

        try {
            mhnz_configure_mailer($mail, 'Mahinzo Contact Form');
            $mail->addAddress((string) $to);
            $mail->addReplyTo((string) $email, (string) $name);

            $mail->isHTML(true);
            $mail->Subject = 'New Contact Form Message: ' . $subject;

            $mail->Body = "
            <html>
            <body style='font-family: Arial, sans-serif; padding: 20px; background: #f5f5f5;'>
                <div style='max-width: 600px; margin: 0 auto; background: white; padding: 30px; border-radius: 10px; box-shadow: 0 2px 10px rgba(0,0,0,0.1);'>
                    <h2 style='color: #4CAF50; margin-bottom: 20px;'>New Contact Form Message</h2>

                    <div style='background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 20px;'>
                        <p style='margin: 10px 0;'><strong>Name:</strong> {$name}</p>
                        <p style='margin: 10px 0;'><strong>Phone:</strong> {$phone}</p>
                        <p style='margin: 10px 0;'><strong>Email:</strong> <a href='mailto:{$email}'>{$email}</a></p>
                        <p style='margin: 10px 0;'><strong>Subject:</strong> {$subject}</p>
                    </div>

                    <div style='background: #fff8dc; padding: 20px; border-left: 4px solid #4CAF50; margin-bottom: 20px;'>
                        <p style='margin: 0;'><strong>Message:</strong></p>
                        <p style='margin: 10px 0 0 0; line-height: 1.6;'>" . nl2br(htmlspecialchars((string) $message)) . "</p>
                    </div>

                    <p style='color: #666; font-size: 12px; text-align: center; margin-top: 30px;'>
                        This email was sent from Mahinzo Contact Form
                    </p>
                </div>
            </body>
            </html>
            ";

            $mail->AltBody = "Name: $name\nPhone: $phone\nEmail: $email\nSubject: $subject\n\nMessage:\n$message";

            $mail->send();
            return true;
        } catch (Exception $e) {
            error_log("Email Error: {$mail->ErrorInfo}");
            return false;
        }
    }
}