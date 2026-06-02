<?php
session_start();
$account = $_POST['username'] ?? '';
$password = $_POST['password'] ?? '';

require 'db_config.php';
try {
	$dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
	$options = [
		PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
		PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
	];
	$pdo = new PDO($dsn, $user, $db_password, $options);

	$stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
	$stmt->execute([$account]);
	$user = $stmt->fetch();

} catch (PDOException $e) {
	die("連線失敗: " . $e->getMessage());
}


// 登入判斷與紀錄
$success = 0;
if ($user && isset($user['password']) && password_verify($password, $user['password'])) {
	// 登入成功
	$_SESSION['username'] = $account;
	$_SESSION['user_id'] = $user['id'];
	// 判斷是否為管理員
	if (isset($user['is_admin']) && $user['is_admin']==1) {
		$_SESSION['is_admin'] = true;
		header('Location: admin.php'); 
		exit;
	} else {
		$_SESSION['is_admin'] = false;
	}
	$success = 1;
	// 寫入登入紀錄
	try {
		$stmt2 = $pdo->prepare("INSERT INTO dblog (username, login_time, success) VALUES (?, NOW(), ?)");
		$stmt2->execute([$account, $success]);
	} catch (PDOException $e) {
		// 可選：記錄錯誤或忽略
	}
	// 釋放資源
	$stmt = null;
	$stmt2 = null;
	$pdo = null;
	header('Location: discussion.php');
	exit;
} else {
	// 登入失敗
	$success = 0;
	try {
		$stmt2 = $pdo->prepare("INSERT INTO dblog (username, login_time, success) VALUES (?, NOW(), ?)");
		$stmt2->execute([$account, $success]);
	} catch (PDOException $e) {
		// 可選：記錄錯誤或忽略
	}
	$stmt = null;
	$stmt2 = null;
	$pdo = null;
	echo "<script>alert('帳號或密碼錯誤');location.href='login.html';</script>";
	exit;
}
?>