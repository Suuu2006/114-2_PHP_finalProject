<?php
session_start();
// 若已登入，導向個人資料頁
if (isset($_SESSION['user_id'])) {
    header('Location: profile.php');
    exit;
}

// 轉向前端 SPA 註冊頁面（保留此檔案以維持舊路徑相容性）
header('Location: frontend/register.html');
exit;
?>