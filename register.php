<?php

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
	require_once __DIR__ . '/register_process.php';
	exit;
}

header('Location: frontend/register.html');
exit;
