<?php

require_once 'db_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';

    $database = $pdo;

    if (!($database instanceof PDO)) {
        $register_error = '資料庫尚未連線。';
    } elseif ($name === '' || $email === '' || $password === '') {
        $register_error = '請填寫姓名、Email 與密碼。';
    } else {
        $checkStmt = $database->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $checkStmt->execute([$email]);

        if ($checkStmt->fetch()) {
            $register_error = '此 Email 已經註冊過。';
        } else {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $avatarPath = null;

            if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
                $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
                $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

                if (in_array($ext, $allowedExts, true)) {
                    if (!is_dir('uploads')) {
                        mkdir('uploads', 0777, true);
                    }

                    $avatarPath = 'uploads/avatar_' . uniqid() . '.' . $ext;
                    move_uploaded_file($_FILES['avatar']['tmp_name'], $avatarPath);
                }
            }

            $stmt = $database->prepare('INSERT INTO users (name, email, password, phone, avatar_path) VALUES (?, ?, ?, ?, ?)');
            $stmt->execute([$name, $email, $hashedPassword, $phone ?: null, $avatarPath]);
            $register_success = true;
        }
    }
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

    <?php if (!empty($register_error)): ?>
        <p style="color:red; text-align:center; font-weight:bold;"><?php echo htmlspecialchars($register_error, ENT_QUOTES, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if (!empty($register_success)): ?>
        <p style="color:green; text-align:center; font-weight:bold;">註冊成功！請前往 <a href="login.html">登入</a>。</p>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data">
            <label>姓名：<input type="text" name="name" required></label><br>
            <label>Email：<input type="email" name="email" required></label><br>
            <label>電話：<input type="text" name="phone"></label><br>
            <label>密碼：<input type="password" name="password" required></label><br>
            <label>大頭貼：<input type="file" name="avatar" accept="image/*"></label><br>
            <button type="submit">送出申請</button>
        </form>
        <p>已有帳號？<a href="login.html">登入</a></p>
    <?php endif; ?>
</body>

</html>