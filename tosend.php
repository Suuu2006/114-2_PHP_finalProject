<?php

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

require 'vendor/autoload.php';

function sendVerifyMail($email, $username, $token)
{
    $mail = new PHPMailer(true);

    try {

        // SMTP 設定
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;

        // 你的 Gmail
        $mail->Username   = 'yourgmail@gmail.com';

        // Google 應用程式密碼
        $mail->Password   = 'abcdefghijklmnop';

        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // 寄件者
        $mail->setFrom(
            'yourgmail@gmail.com',
            '投票系統'
        );

        // 收件者
        $mail->addAddress($email, $username);

        $mail->isHTML(true);
        $mail->CharSet = 'UTF-8';

        $mail->Subject = '會員註冊驗證';

        $verify_link =
            "http://localhost/vote_system/verify.php?token=$token";

        $mail->Body = "
            <h2>您好，{$username}</h2>

            <p>感謝您註冊本系統</p>

            <p>請點擊下方連結完成驗證：</p>

            <a href='$verify_link'>
                驗證帳號
            </a>

            <br><br>

            <p>若非本人操作請忽略此信件。</p>
        ";

        $mail->send();

        return true;

    } catch (Exception $e) {

        echo '寄信失敗：' . $mail->ErrorInfo;

        return false;
    }
}
?>