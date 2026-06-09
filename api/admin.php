<?php

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_config.php'; // 如需 DB，可在此使用

// 小型輸出輔助
function json_out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? null;


if ($action === 'sales') {
    // 驗證
    if (empty($_SESSION['user_id']) || empty($_SESSION['is_admin'])) {
        json_out(['success'=>false,'message'=>'unauthorized']);
    }
    $period = $_GET['period'] ?? 'monthly';
    if (!in_array($period,['daily','weekly','monthly'],true)) $period='monthly';
    if (!isset($pdo) || !($pdo instanceof PDO)) json_out(['success'=>false,'message'=>'db_missing']);
    // 範例 SQL（依 period 聚合）
    if ($period==='monthly') {
        $sql = "SELECT DATE_FORMAT(created_at,'%Y-%m') AS label, SUM(total) AS total
                FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                GROUP BY label ORDER BY label";
    } elseif ($period==='weekly') {
        $sql = "SELECT CONCAT(YEAR(created_at),'-W',LPAD(WEEK(created_at,1),2,'0')) AS label, SUM(total) AS total
                FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
                GROUP BY YEAR(created_at), WEEK(created_at,1)
                ORDER BY YEAR(created_at), WEEK(created_at,1)";
    } else {
        $sql = "SELECT DATE(created_at) AS label, SUM(total) AS total
                FROM orders WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                GROUP BY label ORDER BY label";
    }
    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $out = array_map(fn($r)=>['label'=>$r['label'],'total'=> (float)$r['total']], $rows);
    json_out(['success'=>true,'data'=>$out]);
}

// 登出：前端會呼叫 POST /admin.php?action=logout
if ($action === 'logout') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_out(['success' => false, 'message' => 'invalid_method']);
    }
    // 清除 session
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();
    json_out(['success' => true]);
}

// 回傳登入狀態供 admin.html 檢查
// 注意：下面的 session key (user_id / is_admin / user_email) 要與你的 login_process.php 一致
$logged_in = !empty($_SESSION['user_id']);
$is_admin = !empty($_SESSION['is_admin']); // 或檢查角色值

$user = null;
if ($logged_in) {
    $user = [
        'id' => $_SESSION['user_id'],
        'email' => $_SESSION['user_email'] ?? null,
        'name' => $_SESSION['user_name'] ?? null,
    ];
}

json_out([
    'success' => true,
    'logged_in' => $logged_in,
    'is_admin' => $is_admin,
    'user' => $user
]);

$action = $_GET['action'] ?? $_POST['action'] ?? null;

// ── 銷售統計 ──────────────────────────────────────────
if ($action === 'sales') {

    // 權限驗證
    if (empty($_SESSION['user_id']) || empty($_SESSION['is_admin'])) {
        json_out(['success' => false, 'message' => 'unauthorized']);
    }

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        json_out(['success' => false, 'message' => 'db_missing']);
    }

    $period = $_GET['period'] ?? 'monthly';
    if (!in_array($period, ['daily', 'weekly', 'monthly'], true)) {
        $period = 'monthly';
    }

    // 依週期組 SQL
    // 只統計已付款且非取消的訂單，避免虛灌數字
    $base_where = "WHERE order_status != 'cancelled'
                    AND payment_status = 'paid'";

    if ($period === 'monthly') {
        $sql = "SELECT DATE_FORMAT(created_at, '%Y-%m') AS label,
                    SUM(total) AS total,
                    COUNT(*) AS order_count
                FROM orders
                $base_where
                AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
                GROUP BY label
                ORDER BY label";

    } elseif ($period === 'weekly') {
        $sql = "SELECT CONCAT(YEAR(created_at), '-W',
                    LPAD(WEEK(created_at, 1), 2, '0')) AS label,
                    SUM(total) AS total,
                    COUNT(*) AS order_count
                FROM orders
                $base_where
                AND created_at >= DATE_SUB(CURDATE(), INTERVAL 12 WEEK)
                GROUP BY YEAR(created_at), WEEK(created_at, 1)
                ORDER BY YEAR(created_at), WEEK(created_at, 1)";

    } else { // daily
        $sql = "SELECT DATE(created_at) AS label,
                    SUM(total) AS total,
                    COUNT(*) AS order_count
                FROM orders
                $base_where
                AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                GROUP BY label
                ORDER BY label";
    }

    try {
        $stmt = $pdo->query($sql);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $out  = array_map(fn($r) => [
            'label'       => $r['label'],
            'total'       => (float) $r['total'],
            'order_count' => (int)   $r['order_count'],
        ], $rows);
        json_out(['success' => true, 'data' => $out]);

    } catch (PDOException $e) {
        json_out(['success' => false, 'message' => 'query_error']);
    }
}

json_out(['success' => false, 'message' => 'unknown_action']);
?>


