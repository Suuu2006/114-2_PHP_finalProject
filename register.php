<?php
session_start();
// 若已登入，導向個人資料頁
if (isset($_SESSION['user_id'])) {
    header('Location: profile.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="zh-TW">

<head>
    <meta charset="UTF-8">
    <title>申請帳號</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 300px;
            margin: 50px auto;
            padding: 20px;
            border: 1px solid #ccc;
            border-radius: 5px;
        }

        h2 {
            text-align: center;
        }

        form {
            display: flex;
            flex-direction: column;
        }

        label {
            display: flex;
            flex-direction: row;
            justify-content: center;
            align-items: center;
            margin-bottom: 10px;
            width: 100%;
        }

        label>input {
            flex: 1;
            min-width: 120px;
        }

        input {
            padding: 8px;
            margin-top: 5px;
            border: 1px solid #ccc;
            border-radius: 3px;

        }

        button {
            padding: 10px;
            background-color: #4d6bb5;
            color: white;
            border: none;
            border-radius: 3px;
            cursor: pointer;
        }

        p {
            text-align: center;
        }

        a {
            color: #7e4bd4;
            text-decoration: underline;
        }
    </style>
</head>

<body>
    <h2>申請帳號</h2>

    <?php if (!empty($_GET['error'])): ?>
        <p style="color:red;"><?= htmlspecialchars($_GET['error']) ?></p>
    <?php endif; ?>

    <form action="register_process.php" method="post">
        <label>姓名：<input type="text" name="name" required></label><br>
        <label>帳號：<input type="text" name="username" required></label><br>
        <label>密碼：<input type="password" name="password" required></label><br>
        <label>電子郵件：<input type="email" name="email" required></label><br>
        <button type="submit">送出申請</button>
    </form>
    <p>已有帳號？<a href="login.html">登入</a></p>
</body>

</html>