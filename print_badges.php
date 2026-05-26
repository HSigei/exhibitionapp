<?php
// print_badges.php - Bulk badge printing
session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

if (!isset($_GET['ids'])) {
    die("No attendee IDs provided");
}

$attendee_ids = array_map('intval', explode(',', $_GET['ids']));
$placeholders = implode(',', array_fill(0, count($attendee_ids), '?'));
$stmt = $conn->prepare("SELECT * FROM attendees WHERE id IN ($placeholders)");
$stmt->bind_param(str_repeat('i', count($attendee_ids)), ...$attendee_ids);
$stmt->execute();
$result = $stmt->get_result();
$attendees = $result->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Bulk Badge Printing</title>
    <style>
        @media print {
            body { margin: 0; padding: 0; }
            .badge-container { break-inside: avoid; page-break-inside: avoid; }
            .badges-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        }
        .badge {
            width: 3.5in;
            height: 2in;
            border: 2px solid #333;
            border-radius: 10px;
            padding: 15px;
            margin: 10px;
            font-family: Arial, sans-serif;
            background: white;
        }
        .badge-header {
            background: #2c3e50;
            color: white;
            padding: 10px;
            margin: -15px -15px 15px -15px;
            border-radius: 8px 8px 0 0;
            text-align: center;
            font-weight: bold;
        }
        .badge-name {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .badge-company {
            font-size: 14px;
            color: #666;
            margin-bottom: 5px;
        }
        .badge-type {
            background: #3498db;
            color: white;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 12px;
            display: inline-block;
        }
        .badges-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(3.5in, 1fr));
            gap: 15px;
            padding: 20px;
        }
    </style>
</head>
<body onload="window.print()">
    <div class="badges-grid">
        <?php foreach ($attendees as $attendee): ?>
        <div class="badge-container">
            <div class="badge">
                <div class="badge-header">EVENT BADGE</div>
                <div class="badge-name"><?= htmlspecialchars($attendee['first_name'] . ' ' . $attendee['last_name']) ?></div>
                <div class="badge-company"><?= htmlspecialchars($attendee['company']) ?></div>
                <div class="badge-position"><?= htmlspecialchars($attendee['position']) ?></div>
                <div class="badge-type"><?= strtoupper($attendee['type']) ?></div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</body>
</html>