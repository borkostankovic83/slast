<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;

function email_html_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function email_html_layout(string $brand, string $title, string $intro, string $content): string
{
    $template = <<<'HTML'
<!doctype html>
<html lang="en">
<body style="margin:0;padding:24px;background-color:#f5f0ea;color:#29231f;font-family:Arial,Helvetica,sans-serif;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;">
        <tr><td align="center">
            <table role="presentation" width="600" cellspacing="0" cellpadding="0" border="0" style="width:100%;max-width:600px;border-collapse:collapse;background-color:#fffefa;">
                <tr><td style="height:5px;background-color:#a67527;font-size:0;line-height:0;">&nbsp;</td></tr>
                <tr><td style="padding:28px 32px 22px;border-bottom:1px solid #e8dfd3;">
                    <p style="margin:0 0 16px;"><img src="cid:slast-logo" width="84" alt="{{BRAND}} logo" style="display:block;width:84px;height:auto;"></p>
                    <p style="margin:0 0 16px;color:#a67527;font-size:12px;font-weight:bold;letter-spacing:3px;text-transform:uppercase;">{{BRAND}}</p>
                    <h1 style="margin:0 0 9px;color:#29231f;font-family:Georgia,'Times New Roman',serif;font-size:28px;font-weight:normal;line-height:1.2;">{{TITLE}}</h1>
                    <p style="margin:0;color:#756e66;font-size:14px;line-height:1.6;">{{INTRO}}</p>
                </td></tr>
                <tr><td style="padding:26px 32px 30px;">{{CONTENT}}</td></tr>
                <tr><td style="padding:17px 32px;border-top:1px solid #e8dfd3;color:#756e66;font-size:11px;line-height:1.6;">
                    Sent from the {{BRAND}} website.
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
HTML;

    return strtr($template, [
        '{{BRAND}}' => email_html_escape($brand),
        '{{TITLE}}' => email_html_escape($title),
        '{{INTRO}}' => email_html_escape($intro),
        '{{CONTENT}}' => $content,
    ]);
}

function render_contact_email_html(array $form, string $brand): string
{
    $name = email_html_escape((string) $form['name']);
    $email = email_html_escape((string) $form['email']);
    $message = nl2br(email_html_escape((string) $form['message']), false);
    $content = sprintf(
        '<table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;margin-bottom:22px;">'
        . '<tr><td style="padding:10px 0;color:#756e66;font-size:12px;">Name</td><td align="right" style="padding:10px 0;color:#29231f;font-size:14px;font-weight:bold;">%s</td></tr>'
        . '<tr><td style="padding:10px 0;border-top:1px solid #e8dfd3;color:#756e66;font-size:12px;">Email</td><td align="right" style="padding:10px 0;border-top:1px solid #e8dfd3;font-size:14px;"><a href="mailto:%s" style="color:#805719;text-decoration:underline;">%s</a></td></tr>'
        . '</table><h2 style="margin:0 0 10px;color:#29231f;font-family:Georgia,\'Times New Roman\',serif;font-size:19px;font-weight:normal;">Message</h2>'
        .         '<div style="padding:16px;background-color:#f5f0ea;color:#29231f;font-size:14px;line-height:1.7;">%s</div>',
        $name,
        $email,
        $email,
        $message
    );

    return email_html_layout($brand, 'A new message', 'Someone sent a message through your contact form.', $content);
}

function render_order_request_email_html(array $form, string $brand): string
{
    $currency = (string) ($form['currency'] ?? 'USD');
    $items = is_array($form['items'] ?? null) ? $form['items'] : [];
    $rows = '';
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = email_html_escape((string) ($item['name'] ?? 'Cake'));
        $size = email_html_escape((string) ($item['size'] ?? ''));
        $quantity = max(1, (int) ($item['quantity'] ?? 1));
        $unitPrice = $item['unit_price'] ?? null;
        if ($unitPrice === null || !is_numeric($unitPrice)) {
            $price = 'Price on request';
            $lineTotal = 'To be confirmed';
        } else {
            $unitPrice = (float) $unitPrice;
            $price = format_money($unitPrice, $currency) . ' each';
            $lineTotal = format_money($unitPrice * $quantity, $currency);
        }
        $rows .= sprintf(
            '<tr><td style="padding:12px 8px;border-top:1px solid #e8dfd3;color:#29231f;font-size:13px;font-weight:bold;">%s<br><span style="color:#756e66;font-size:11px;font-weight:normal;">%s-inch · %s</span></td>'
            . '<td align="right" style="padding:12px 8px;border-top:1px solid #e8dfd3;color:#756e66;font-size:12px;">%s</td>'
            . '<td align="right" style="padding:12px 8px;border-top:1px solid #e8dfd3;color:#29231f;font-size:12px;font-weight:bold;">%s</td></tr>',
            $name,
            $size,
            $quantity,
            email_html_escape($price),
            email_html_escape($lineTotal)
        );
    }

    $phone = trim((string) ($form['phone'] ?? ''));
    $notes = trim((string) ($form['notes'] ?? ''));
    $subtotal = !empty($form['has_unpriced'])
        ? 'Some prices need confirmation'
        : format_money((float) ($form['subtotal'] ?? 0), $currency);
    $content = sprintf(
        '<div style="margin-bottom:20px;padding:12px 14px;background-color:#f5f1e9;color:#805719;font-size:12px;font-weight:bold;letter-spacing:.5px;">ORDER REQUEST · NOT CONFIRMED · NO PAYMENT TAKEN</div>'
        . '<table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;margin-bottom:20px;">'
        . '<tr><td style="padding:7px 0;color:#756e66;font-size:12px;">Customer</td><td align="right" style="padding:7px 0;color:#29231f;font-size:13px;font-weight:bold;">%s</td></tr>'
        . '<tr><td style="padding:7px 0;color:#756e66;font-size:12px;">Email</td><td align="right" style="padding:7px 0;font-size:13px;"><a href="mailto:%s" style="color:#805719;">%s</a></td></tr>'
        . '<tr><td style="padding:7px 0;color:#756e66;font-size:12px;">Phone</td><td align="right" style="padding:7px 0;color:#29231f;font-size:13px;">%s</td></tr>'
        . '</table>'
        . '<h2 style="margin:0 0 8px;color:#29231f;font-family:Georgia,\'Times New Roman\',serif;font-size:19px;font-weight:normal;">Requested cakes</h2>'
        . '<table role="presentation" width="100%%" cellspacing="0" cellpadding="0" border="0" style="border-collapse:collapse;">'
        . '<tr><th align="left" style="padding:8px;color:#756e66;font-size:10px;font-weight:normal;text-transform:uppercase;">Cake</th><th align="right" style="padding:8px;color:#756e66;font-size:10px;font-weight:normal;text-transform:uppercase;">Price</th><th align="right" style="padding:8px;color:#756e66;font-size:10px;font-weight:normal;text-transform:uppercase;">Total</th></tr>%s'
        . '<tr><td colspan="2" align="right" style="padding:13px 8px;border-top:1px solid #e8dfd3;color:#756e66;font-size:12px;">Estimated subtotal</td><td align="right" style="padding:13px 8px;border-top:1px solid #e8dfd3;color:#29231f;font-size:14px;font-weight:bold;">%s</td></tr>'
        . '</table>%s',
        email_html_escape((string) $form['name']),
        email_html_escape((string) $form['email']),
        email_html_escape((string) $form['email']),
        email_html_escape($phone !== '' ? $phone : 'Not provided'),
        $rows,
        email_html_escape($subtotal),
        $notes === ''
            ? ''
            : '<h2 style="margin:22px 0 9px;color:#29231f;font-family:Georgia,\'Times New Roman\',serif;font-size:19px;font-weight:normal;">Customer notes</h2><div style="padding:14px;background-color:#f5f0ea;color:#29231f;font-size:13px;line-height:1.7;">'
                . nl2br(email_html_escape($notes), false) . '</div>'
    );

    return email_html_layout(
        $brand,
        'A new cake request',
        'A customer sent a cake order inquiry for your review.',
        $content
    );
}

function send_contact_email(
    array $form,
    array $recipients,
    string $brand,
    string $subjectPrefix = 'Website cake inquiry',
    string $template = 'contact'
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
    $projectParent = dirname(APP_ROOT);
    $smtpConfigPath = $projectParent . DIRECTORY_SEPARATOR . 'smtpConfig.php';
    if (!is_file($smtpConfigPath)) {
        $smtpConfigPath = APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'mail-config.local.php';
    }
    if (is_file($smtpConfigPath)) {
        $localConfig = require $smtpConfigPath;
        if (!is_array($localConfig)) {
            throw new RuntimeException('Email configuration is invalid.');
        }
        if (array_key_exists('smtp_secure', $localConfig) && !array_key_exists('encryption', $localConfig)) {
            $localConfig['encryption'] = $localConfig['smtp_secure'];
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
        $mail->addEmbeddedImage(
            APP_ROOT . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'slast-logo.png',
            'slast-logo',
            'slast-logo.png',
            PHPMailer::ENCODING_BASE64,
            'image/png'
        );
        if ($template === 'contact') {
            $mail->Body = render_contact_email_html($form, $brand);
            $mail->AltBody = sprintf(
                "New website message\n\nName: %s\nEmail: %s\n\nMessage:\n%s",
                (string) $form['name'],
                (string) $form['email'],
                (string) $form['message']
            );
        } elseif ($template === 'order_request') {
            $mail->Body = render_order_request_email_html($form, $brand);
            $mail->AltBody = (string) $form['message'];
        } else {
            throw new InvalidArgumentException('Unknown email template.');
        }
        $mail->send();
    } catch (MailerException $exception) {
        error_log('Slast contact form email failed: ' . $exception->getMessage());
        throw new RuntimeException('Your message could not be sent right now. Please try again later.');
    }
}
