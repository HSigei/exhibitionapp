<?php
header('Content-Type: application/json');

require_once 'db.php';

echo json_encode([
    'status' => 'ok',
    'service' => 'attendeeapp',
    'database' => isset($conn) && $conn instanceof mysqli && !$conn->connect_error ? 'connected' : 'disconnected'
]);
