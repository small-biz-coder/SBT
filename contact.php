<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// PHPMailer via Composer (checks next to this file, then one level up with the .env)
foreach ([__DIR__ . '/vendor/autoload.php', __DIR__ . '/../vendor/autoload.php'] as $autoload) {
    if (file_exists($autoload)) {
        require $autoload;
        break;
    }
}

function loadEnv($path) {
    if (!file_exists($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0 || strpos($line, '=') === false) continue;
        list($name, $value) = explode('=', $line, 2);
        $name = trim($name);
        $value = trim($value, " \t\"'");
        if (!array_key_exists($name, $_ENV)) {
            putenv("$name=$value");
            $_ENV[$name] = $value;
            $_SERVER[$name] = $value;
        }
    }
}

loadEnv(__DIR__ . '/../.env');

if (isset($_POST['submit'])) {
    $recaptchaToken = $_POST['g-recaptcha-response'] ?? '';
    $secretKey = getenv('RECAPTCHA_SECRET_KEY');

    // Verify the reCAPTCHA token
    $verifyURL = 'https://www.google.com/recaptcha/api/siteverify';
    $response = file_get_contents($verifyURL . '?secret=' . urlencode($secretKey) . '&response=' . urlencode($recaptchaToken));
    $responseData = json_decode($response);

    if (!$responseData || !$responseData->success) {
        echo "reCAPTCHA verification failed. Please try again.";
        exit;
    }

    $name    = trim($_POST['name'] ?? '');
    $phone   = trim($_POST['phone'] ?? '');
    $service = trim($_POST['service'] ?? '');
    $message = trim($_POST['message'] ?? '');
    $replyTo = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);

    if (!filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
        echo "Invalid email address";
        exit;
    }

    $mail = new PHPMailer(true);

    try {
        // SMTP settings from .env
        $mail->isSMTP();
        $mail->Host       = getenv('SMTP_HOST');
        $mail->SMTPAuth   = true;
        $mail->Username   = getenv('MAIL_FROM');      // send-only mailbox
        $mail->Password   = getenv('SMTP_PASSWORD');
        $mail->Port       = (int) (getenv('SMTP_PORT') ?: 587);
        $mail->SMTPSecure = ($mail->Port === 465)
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;

        $mail->setFrom(getenv('MAIL_FROM'), 'South Branch Website');
        $mail->addAddress(getenv('MAIL_TO'));
        $mail->addReplyTo($replyTo, $name);

        $mail->isHTML(false);
        $mail->Subject = 'New Message from Your Website';
        $mail->Body    = "You have received an E-mail from: $name\n\n"
                       . "E-MAIL: $replyTo\n"
                       . "PHONE: $phone\n"
                       . "Job type: $service\n\n"
                       . $message;

        $mail->send();
        header("Location: thank-you.html");
        exit;
    } catch (Exception $e) {
        error_log('Contact form mail error: ' . $mail->ErrorInfo);
        echo "Sorry, something went wrong. Please try again later";
    }
}
