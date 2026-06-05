<?php


session_start();
require 'db.php';
require 'vendor/autoload.php';
require 'pmail.inc.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\OAuth;
use League\OAuth2\Client\Provider\Google;



if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: admin.php');
    exit;
}

$subject = trim($_POST['subject'] ?? '');
$body    = trim($_POST['body']    ?? '');

if (!$subject || !$body) {
    header('Location: admin.php?status=' . urlencode('主旨與內容不可為空'));
    exit;
}

// 取得所有已啟用使用者的 email
$result = $conn->query('SELECT name, email FROM musers WHERE is_active = 1');
$users  = $result->fetch_all(MYSQLI_ASSOC);

if (empty($users)) {
    header('Location: admin.php?status=' . urlencode('目前沒有已啟用的使用者'));
    exit;
}

// 取得目前登入管理員的 email
$admin_email = 'winkyzhuang@gmail.com';
if (!empty($_SESSION['user_id']) && !empty($_SESSION['is_admin']) && $_SESSION['is_admin'] == 1) {
    $stmt = $conn->prepare('SELECT email FROM musers WHERE id = ?');
    $stmt->bind_param('i', $_SESSION['user_id']);
    $stmt->execute();
    $stmt->bind_result($admin_email_db);
    if ($stmt->fetch()) {
        $admin_email = $admin_email_db;
    }
    $stmt->close();
}

// 處理附圖（可選）
$image_part = '';
$boundary   = '----=_Part_' . md5(uniqid());

if (!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
    $img_data     = chunk_split(base64_encode(file_get_contents($_FILES['image']['tmp_name'])));
    $img_name     = basename($_FILES['image']['name']);
    $img_mime     = mime_content_type($_FILES['image']['tmp_name']);
    $image_part   = "--{$boundary}\r\n"
        . "Content-Type: {$img_mime}; name=\"{$img_name}\"\r\n"
        . "Content-Transfer-Encoding: base64\r\n"
        . "Content-Disposition: attachment; filename=\"{$img_name}\"\r\n\r\n"
        . "{$img_data}\r\n";
}

$sent = 0;
foreach ($users as $user) {
    if ($user['email'] === $admin_email) {
    continue;
    }
    $mail= getmail();
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($admin_email, '管理員');
    $mail->addAddress($user['email'], $user['name']);
    $mail->Subject = $subject;
    $mail->Body    = $body;     
    $mail->isHTML(false); // 設定為純文字郵件
    // 注意：實際部署時應使用可靠的郵件服務，並處理可能的寄信失敗

    if(!empty($_FILES['image']['tmp_name']) && is_uploaded_file($_FILES['image']['tmp_name'])) {
        $mail->addAttachment($_FILES['image']['tmp_name'], $_FILES['image']['name']);
    }

    if ($mail->send()) {
        $sent++;
    }

}

header('Location: admin.php?status=' . urlencode("成功寄送 {$sent} 封通知信"));
exit;
