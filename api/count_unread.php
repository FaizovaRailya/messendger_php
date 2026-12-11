<?php
session_start();
require_once '../config.php';
require_once '../includes/db_queries.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['total' => 0]);
    exit;
}

$total = count_total_unread($pdo, (int)$_SESSION['user_id']);
echo json_encode(['total' => $total]);
