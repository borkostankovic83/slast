<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

function send_contact_email(
    array $form,
    array $recipients,
    string $brand,
    string $subjectPrefix = 'Website cake inquiry'
): void
{
    $autoload = APP_ROOT . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('Email is not set up yet. Please try another way to reach us.');
    }
    require_once $autoload;

    $config = [
        'host' => getenv('SLAST_SMTP_HOST') ?: '',
        'port' => getenv('SLAST_SMTP_PORT') ?: '587',
        'username' => getenv('SLAST_SMTP_USERNAME') ?: '',
        'password' => getenv('SLAST_SMTP_PASSWORD') ?: '',
        'encryption' => getenv('SLAST_SMTP_ENCRYPTION') ?: 'tls',
        'from_email' => getenv('SLAST_SMTP_FROM_EMAIL') ?: '',
    ];
    $localConfigPath = APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'mail-config.local.php';
    if (is_file($localConfigPath)) {
        $localConfig = require $localConfigPath;
        if (!is_array($localConfig)) {
            throw new RuntimeException('Email configuration is invalid.');
        }
        $config = array_replace($config, $localConfig);
    }

    $host = trim((string) $config['host']);
    $username = trim((string) $config['username']);
    $fromEmail = trim((string) ($config['from_email'] ?: $username));
    $port = filter_var($config['port'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    $encryption = strtolower(trim((string) $config['encryption']));
    if (
        $host === ''
        || $username === ''
        || (string) $config['password'] === ''
        || $port === false
        || !in_array($encryption, ['tls', 'ssl'], true)
        || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)
        || $recipients === []
    ) {
        throw new RuntimeException('Email is not set up yet. Please try another way to reach us.');
    }
    foreach ($recipients as $recipient) {
        if (!is_string($recipient) || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Email is not set up yet. Please try another way to reach us.');
        }
    }

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host = $host;
        $mail->SMTPAuth = true;
        $mail->Username = $username;
        $mail->Password = (string) $config['password'];
        $mail->SMTPSecure = $encryption === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = $port;
        $mail->Timeout = 12;
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->setFrom($fromEmail, $brand);
        foreach ($recipients as $recipient) {
            $mail->addAddress($recipient);
        }
        $mail->addReplyTo((string) $form['email'], (string) $form['name']);
        $mail->Subject = $subjectPrefix . ' from ' . (string) $form['name'];
        $mail->isHTML(true);
        $mail->Body = sprintf(
            '<h2>New cake inquiry</h2><p><strong>Name:</strong> %s</p><p><strong>Email:</strong> %s</p><p><strong>Message:</strong><br>%s</p>',
            htmlspecialchars((string) $form['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            htmlspecialchars((string) $form['email'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            nl2br(htmlspecialchars((string) $form['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'))
        );
        $mail->AltBody = sprintf(
            "New cake inquiry\n\nName: %s\nEmail: %s\n\nMessage:\n%s",
            (string) $form['name'],
            (string) $form['email'],
            (string) $form['message']
        );
        $mail->send();
    } catch (MailerException $exception) {
        error_log('Slast contact form email failed: ' . $exception->getMessage());
        throw new RuntimeException('Your message could not be sent right now. Please try again later.');
    }
}
