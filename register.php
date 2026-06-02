<?php
require 'db_config.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = $_POST['username'] ?? '';
    $nickname = $_POST['nickname'] ?? '';
    $password = $_POST['password'] ?? '';
    $favorite_color = $_POST['favorite_color'] ?? '';

    // 密碼加密
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);

    // 處理大頭貼上傳
    $avatar_url = '';
    if (isset($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION);
        $avatar_url = 'uploads/avatar_' . uniqid() . '.' . $ext;
        if (!is_dir('uploads')) {
            mkdir('uploads', 0777, true);
        }
        move_uploaded_file($_FILES['avatar']['tmp_name'], $avatar_url);
    }

    try {
        $conn = new PDO("mysql:host=$host;dbname=$db;charset=utf8", $user, $db_password);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } catch (PDOException $e) {
        die("連線失敗: " . $e->getMessage());
    }

    // 使用 PDO 寫入資料
    try {
        $sql = "INSERT INTO users (username, password, nickname, favorite_color, avatar_url) VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        $result = $stmt->execute([$username, $hashed_password, $nickname, $favorite_color, $avatar_url]);
        if ($result) {
            $register_success = true;
        } else {
            echo "Error: 註冊失敗";
        }
        // PDO 會自動釋放資源，不用close();
    } catch (PDOException $e) {
        die("資料寫入失敗: " . $e->getMessage());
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

    <?php if (!empty($_GET['error'])): ?>
        <p style="color:red;"><?= htmlspecialchars($_GET['error']) ?></p>
    <?php endif; ?>

    <?php if (!empty($register_success)): ?>
        <p style="color:green; text-align:center; font-weight:bold;">註冊成功！請前往 <a href="login.html">登入</a>。</p>
    <?php else: ?>
        <form method="post" enctype="multipart/form-data">
            <label>帳號：<input type="text" name="username" required></label><br>
            <label>密碼：<input type="password" name="password" required></label><br>
            <label>暱稱：<input type="text" name="nickname" required></label><br>
            <label>喜歡的顏色：<input type="text" name="favorite_color" required></label><br>
            <label>大頭貼：<input type="file" name="avatar" accept="image/*" required></label><br>
            <button type="submit">送出申請</button>
        </form>
        <p>已有帳號？<a href="login.html">登入</a></p>
    <?php endif; ?>
</body>

</html>