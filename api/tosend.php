<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require_once __DIR__ . '/../vendor/autoload.php';

function buildAppUrl(string $path = ''): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/');
    $basePath = rtrim(dirname($scriptName), '/');

    if ($basePath === '.') {
        $basePath = '';
    }

    $url = $scheme . '://' . $host . $basePath;

    if ($path !== '') {
        $url .= '/' . ltrim($path, '/');
    }

    return $url;
}

function sendMailMessage(string $email, string $name, string $subject, string $body, string $altBody): bool
{
    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = 'smtp.gmail.com';
        $mail->SMTPAuth = true;
        $mail->Username = 'wenxuan91323@gmail.com';
        $mail->Password = 'qugz sccr qqij mlwk';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = 587;
        $mail->setFrom('wenxuan91323@gmail.com', '甜心小舖');
        $mail->addAddress($email, $name);
        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->AltBody = $altBody;
        $mail->send();

        return true;
    } catch (Exception $e) {
        error_log('郵件寄送失敗：' . $mail->ErrorInfo);
        return false;
    }
}

function sendVerifyMail($email, $username, $token)
{
    $verifyLink = buildAppUrl('verify.php?token=' . urlencode($token));
    $safeName = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');

    return sendMailMessage(
        $email,
        $username,
        '會員註冊驗證',
        "
            <h2>您好，{$safeName}</h2>
            <p>感謝您註冊本系統。</p>
            <p>請點擊下方連結完成驗證：</p>
            <p><a href='{$verifyLink}'>驗證帳號</a></p>
            <p>若非本人操作請忽略此信件。</p>
        ",
        "您好，{$username}\n請開啟下方連結完成驗證：\n{$verifyLink}\n若非本人操作請忽略此信件。"
    );
}

function sendResetPasswordMail(string $email, string $username, string $token): bool
{
    $resetLink = buildAppUrl('frontend/reset_password.html?token=' . urlencode($token));
    $safeName = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');

    return sendMailMessage(
        $email,
        $username,
        '重設密碼通知',
        "
            <h2>您好，{$safeName}</h2>
            <p>我們收到您的密碼重設請求。</p>
            <p>請點擊下方連結重設密碼：</p>
            <p><a href='{$resetLink}'>重設密碼</a></p>
            <p>若您未提出申請，請忽略此信件。</p>
        ",
        "您好，{$username}\n請開啟下方連結重設密碼：\n{$resetLink}\n若您未提出申請，請忽略此信件。"
    );
}
