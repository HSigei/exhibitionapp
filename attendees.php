<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();
include 'db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: index.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$username = $_SESSION['username'];
$role = $_SESSION['role'];

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=attendees_export_' . date('Y-m-d_H-i-s') . '.csv');
    $output = fopen('php://output', 'w');
    
    fputs($output, $bom = (chr(0xEF) . chr(0xBB) . chr(0xBF)));
    
    fputcsv($output, ['First Name', 'Last Name', 'Company', 'Position', 'Type', 'Registered By', 'Registration Time', 'Check-in Time']);

    $query = "SELECT a.*, u.username FROM attendees a LEFT JOIN users u ON a.registered_by = u.id";
    $result = $conn->query($query);
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            $row['first_name'],
            $row['last_name'],
            $row['company'],
            $row['position'],
            $row['type'],
            $row['username'],
            $row['registration_time'],
            $row['checkin_time'] ?? '-'
        ]);
    }
    fclose($output);
    exit;
}

// Filtering logic
$where = [];
$params = [];
$sql = "SELECT a.*, u.username FROM attendees a LEFT JOIN users u ON a.registered_by = u.id";

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_GET['type'])) {
        $where[] = "a.type = ?";
        $params[] = $_GET['type'];
    }
    if (!empty($_GET['search'])) {
        $search = "%" . $_GET['search'] . "%";
        $where[] = "(a.first_name LIKE ? OR a.last_name LIKE ? OR a.company LIKE ? OR a.position LIKE ?)";
        $params = array_merge($params, [$search, $search, $search, $search]);
    }
    if ($role === 'admin' && !empty($_GET['user'])) {
        $where[] = "a.registered_by = ?";
        $params[] = $_GET['user'];
    }
}

if ($where) {
    $sql .= " WHERE " . implode(" AND ", $where);
}

$sql .= " ORDER BY a.registration_time DESC";

$stmt = $conn->prepare($sql);
if ($stmt === false) {
    die("Error preparing statement: " . $conn->error);
}

if ($params) {
    $types = str_repeat("s", count($params));
    $stmt->bind_param($types, ...$params);
}

if (!$stmt->execute()) {
    die("Error executing statement: " . $stmt->error);
}

$result = $stmt->get_result();

// Fetch all users for admin filter
$users = [];
if ($role === 'admin') {
    $users_res = $conn->query("SELECT id, username FROM users");
    while ($u = $users_res->fetch_assoc()) {
        $users[] = $u;
    }
}

// Get total counts for statistics
$total_attendees = $conn->query("SELECT COUNT(*) as total FROM attendees")->fetch_assoc()['total'];
$checked_in_count = $conn->query("SELECT COUNT(*) as total FROM attendees WHERE checkin_time IS NOT NULL")->fetch_assoc()['total'];

$conn->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Attendee Management | Event Platform</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #2c3e50;
            --secondary: #34495e;
            --success: #28a745;
            --info: #17a2b8;
            --warning: #ffc107;
            --danger: #dc3545;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f8f9fa;
        }
        
        .navbar-brand {
            font-weight: 700;
        }
        
        .stat-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            transition: transform 0.2s;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
        }
        
        .table-container {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
            overflow: hidden;
        }
        
        .table th {
            background: var(--primary);
            color: white;
            border: none;
            padding: 15px 12px;
            font-weight: 600;
        }
        
        .table td {
            padding: 12px;
            vertical-align: middle;
            border-color: #f1f2f6;
        }
        
        .badge-type {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 500;
        }
        
        .badge-delegate { background: #3498db; }
        .badge-speaker { background: #9b59b6; }
        .badge-exhibitor { background: #e67e22; }
        .badge-usher { background: #e74c3c; }
        .badge-staff { background: #2ecc71; }
        
        .attendee-photo {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea, #764ba2);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 0.9rem;
        }
        
        .print-queue-panel {
            border-left: 4px solid var(--info);
        }
        
        .progress {
            height: 8px;
        }
        
        .btn-print {
            background: linear-gradient(135deg, #fd7e14, #e8590c);
            border: none;
            color: white;
        }
        
        .btn-print:hover {
            background: linear-gradient(135deg, #e8590c, #fd7e14);
            color: white;
        }
        
        .selected-row {
            background-color: #e8f4fd !important;
            border-left: 4px solid var(--info);
        }
        
        .fixed-header {
            position: sticky;
            top: 0;
            z-index: 10;
        }
    </style>
</head>
<body>
    <!-- Navigation -->
    <nav class="navbar navbar-expand-lg navbar-dark bg-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="#">
                <i class="fas fa-calendar-alt me-2"></i>
                Event Manager
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="dashboard.php">
                            <i class="fas fa-tachometer-alt me-1"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="register.php">
                            <i class="fas fa-user-plus me-1"></i> Register
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="upload.php">
                            <i class="fas fa-upload me-1"></i> Upload CSV
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link active" href="attendees.php">
                            <i class="fas fa-users me-1"></i> Attendees
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="scan.php">
                            <i class="fas fa-qrcode me-1"></i> QR Scanner
                        </a>
                    </li>
                    <?php if ($role === 'admin'): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="users.php">
                            <i class="fas fa-cog me-1"></i> Users
                        </a>
                    </li>
                    <?php endif; ?>
                </ul>
                <div class="navbar-nav">
                    <a class="nav-link" href="logout.php">
                        <i class="fas fa-sign-out-alt me-1"></i> Logout
                    </a>
                </div>
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <div class="container-fluid mt-4">
        <!-- Header -->
        <div class="row mb-4">
            <div class="col">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 class="h3 mb-1 text-dark">Attendee Management</h2>
                        <p class="text-muted mb-0">Manage event attendees and print badges</p>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <div class="text-end">
                            <small class="text-muted d-block">Total Printed</small>
                            <strong class="h5 mb-0 text-success" id="totalPrintedCount">0</strong>
                        </div>
                        <a href="?export=csv" class="btn btn-success">
                            <i class="fas fa-file-export me-2"></i> Export CSV
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Statistics -->
        <div class="row mb-4">
            <div class="col-md-3">
                <div class="card stat-card bg-primary text-white">
                    <div class="card-body text-center">
                        <h3 class="card-title"><?= $total_attendees ?></h3>
                        <p class="card-text">Total Attendees</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card bg-success text-white">
                    <div class="card-body text-center">
                        <h3 class="card-title"><?= $checked_in_count ?></h3>
                        <p class="card-text">Checked In</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card bg-warning text-dark">
                    <div class="card-body text-center">
                        <h3 class="card-title"><?= $total_attendees - $checked_in_count ?></h3>
                        <p class="card-text">Pending Check-in</p>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card stat-card bg-info text-white">
                    <div class="card-body text-center">
                        <h3 class="card-title" id="queueTotalCount">0</h3>
                        <p class="card-text">In Print Queue</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Print Queue -->
        <div class="row mb-4">
            <div class="col">
                <div class="card print-queue-panel" id="printQueuePanel" style="display: none;">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">
                            <i class="fas fa-print me-2 text-info"></i>
                            Print Queue
                            <span class="badge bg-info ms-2" id="queueCount">0</span>
                        </h5>
                        <div class="d-flex gap-2">
                            <button class="btn btn-success btn-sm" id="startPrintQueue">
                                <i class="fas fa-play me-1"></i> Start Printing
                            </button>
                            <button class="btn btn-danger btn-sm" id="clearQueue">
                                <i class="fas fa-trash me-1"></i> Clear Queue
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-md-8">
                                <div class="mb-3">
                                    <div class="d-flex justify-content-between mb-2">
                                        <small class="text-muted">Printing Progress</small>
                                        <small class="text-muted" id="progressText">0/0</small>
                                    </div>
                                    <div class="progress">
                                        <div id="queueProgress" class="progress-bar progress-bar-striped progress-bar-animated bg-info" 
                                             style="width: 0%"></div>
                                    </div>
                                </div>
                                <div class="d-flex justify-content-between">
                                    <div>
                                        <small class="text-muted">Currently Printing:</small>
                                        <div class="fw-bold text-info" id="currentPrintingName">-</div>
                                    </div>
                                    <div class="text-end">
                                        <small class="text-muted">Next:</small>
                                        <div class="fw-bold" id="nextPrintingName">-</div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4 text-center">
                                <div class="border-start ps-4">
                                    <i class="fas fa-print fa-2x text-info mb-2"></i>
                                    <div class="fw-bold" id="printingStatus">Ready</div>
                                    <small class="text-muted">Automatic printing</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bulk Actions -->
        <div class="row mb-3">
            <div class="col">
                <div class="alert alert-info d-none" id="bulkActions">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <i class="fas fa-users me-2"></i>
                            <span id="selectedCount">0</span> attendees selected
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-primary btn-sm" id="addToPrintQueue">
                                <i class="fas fa-plus-circle me-1"></i> Add to Print Queue
                            </button>
                            <button class="btn btn-outline-secondary btn-sm" id="clearSelection">
                                <i class="fas fa-times me-1"></i> Clear Selection
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filters -->
        <div class="row mb-4">
            <div class="col">
                <div class="card">
                    <div class="card-body">
                        <form method="GET" id="filterForm">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <input type="text" name="search" class="form-control" 
                                           placeholder="Search by name, company, or position..." 
                                           value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                                </div>
                                <div class="col-md-2">
                                    <select name="type" class="form-select">
                                        <option value="">All Types</option>
                                        <?php
                                        $types = ['delegate', 'speaker', 'exhibitor', 'usher', 'staff'];
                                        foreach ($types as $t) {
                                            $sel = (isset($_GET['type']) && $_GET['type'] === $t) ? 'selected' : '';
                                            echo "<option value='$t' $sel>" . ucfirst($t) . "</option>";
                                        }
                                        ?>
                                    </select>
                                </div>
                                <?php if ($role === 'admin'): ?>
                                <div class="col-md-2">
                                    <select name="user" class="form-select">
                                        <option value="">All Users</option>
                                        <?php foreach ($users as $u): ?>
                                            <option value="<?= $u['id'] ?>" <?= (($_GET['user'] ?? '') == $u['id']) ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($u['username']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <?php endif; ?>
                                <div class="col-md-2">
                                    <button type="submit" class="btn btn-primary w-100">
                                        <i class="fas fa-filter me-1"></i> Filter
                                    </button>
                                </div>
                                <div class="col-md-2">
                                    <a href="attendees.php" class="btn btn-outline-secondary w-100">
                                        <i class="fas fa-refresh me-1"></i> Reset
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>

        <!-- Attendees Table -->
        <div class="row">
            <div class="col">
                <div class="table-container">
                    <div class="table-responsive" style="max-height: 60vh;">
                        <table class="table table-hover mb-0">
                            <thead class="fixed-header">
                                <tr>
                                    <th width="50">
                                        <input type="checkbox" class="form-check-input" id="selectAll">
                                    </th>
                                    <th width="60">#</th>
                                    <th>Attendee</th>
                                    <th>Company</th>
                                    <th>Position</th>
                                    <th>Type</th>
                                    <th>Registered By</th>
                                    <th>Registration Time</th>
                                    <th>Check-In Time</th>
                                    <th width="100">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($result->num_rows > 0): 
                                    $count = 1;
                                    while ($row = $result->fetch_assoc()): 
                                        $initials = strtoupper(substr($row['first_name'], 0, 1) . substr($row['last_name'], 0, 1));
                                ?>
                                <tr class="attendee-row" data-attendee-id="<?= $row['id'] ?>">
                                    <td>
                                        <input type="checkbox" class="form-check-input attendee-checkbox" 
                                               value="<?= $row['id'] ?>"
                                               data-name="<?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>"
                                               data-company="<?= htmlspecialchars($row['company']) ?>"
                                               data-position="<?= htmlspecialchars($row['position']) ?>"
                                               data-type="<?= $row['type'] ?>">
                                    </td>
                                    <td><?= $count++ ?></td>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="attendee-photo me-3">
                                                <?= $initials ?>
                                            </div>
                                            <div>
                                                <div class="fw-bold"><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></div>
                                                <small class="text-muted">ID: <?= $row['id'] ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td><?= htmlspecialchars($row['company']) ?></td>
                                    <td><?= htmlspecialchars($row['position']) ?></td>
                                    <td>
                                        <span class="badge badge-type badge-<?= $row['type'] ?> text-white">
                                            <?= ucfirst($row['type']) ?>
                                        </span>
                                    </td>
                                    <td><?= htmlspecialchars($row['username'] ?? 'N/A') ?></td>
                                    <td>
                                        <small class="text-muted">
                                            <?= date('M j, Y g:i A', strtotime($row['registration_time'])) ?>
                                        </small>
                                    </td>
                                    <td>
                                        <?php if ($row['checkin_time']): ?>
                                            <span class="badge bg-success">
                                                <?= date('M j, Y g:i A', strtotime($row['checkin_time'])) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">Not Checked In</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <button class="btn btn-print btn-sm print-single" 
                                                data-attendee-id="<?= $row['id'] ?>"
                                                data-name="<?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>"
                                                data-company="<?= htmlspecialchars($row['company']) ?>"
                                                data-position="<?= htmlspecialchars($row['position']) ?>"
                                                data-type="<?= $row['type'] ?>"
                                                title="Print Badge">
                                            <i class="fas fa-print"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endwhile; else: ?>
                                <tr>
                                    <td colspan="10" class="text-center py-4">
                                        <i class="fas fa-users fa-3x text-muted mb-3"></i>
                                        <h5 class="text-muted">No attendees found</h5>
                                        <p class="text-muted">Try adjusting your filters or register new attendees.</p>
                                    </td>
                                </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        class PrintQueue {
            constructor() {
                this.queue = [];
                this.currentIndex = 0;
                this.isPrinting = false;
                this.totalPrinted = 0;
                
                // DOM Elements
                this.printQueuePanel = document.getElementById('printQueuePanel');
                this.queueCount = document.getElementById('queueCount');
                this.queueTotalCount = document.getElementById('queueTotalCount');
                this.queueProgress = document.getElementById('queueProgress');
                this.progressText = document.getElementById('progressText');
                this.currentPrintingName = document.getElementById('currentPrintingName');
                this.nextPrintingName = document.getElementById('nextPrintingName');
                this.totalPrintedCount = document.getElementById('totalPrintedCount');
                this.printingStatus = document.getElementById('printingStatus');
            }

            addToQueue(attendees) {
                attendees.forEach(attendee => {
                    if (!this.queue.find(item => item.id === attendee.id)) {
                        this.queue.push(attendee);
                    }
                });
                this.updateQueueDisplay();
                this.showQueuePanel();
            }

            clearQueue() {
                this.queue = [];
                this.currentIndex = 0;
                this.isPrinting = false;
                this.updateQueueDisplay();
                this.hideQueuePanel();
            }

            updateQueueDisplay() {
                this.queueCount.textContent = this.queue.length;
                this.queueTotalCount.textContent = this.queue.length;
                this.queueProgress.style.width = '0%';
                this.progressText.textContent = `0/${this.queue.length}`;
            }

            showQueuePanel() {
                this.printQueuePanel.style.display = 'block';
            }

            hideQueuePanel() {
                this.printQueuePanel.style.display = 'none';
            }

            startPrinting() {
                if (this.queue.length === 0) return;

                this.isPrinting = true;
                this.currentIndex = 0;
                this.printingStatus.textContent = 'Printing...';
                this.printingStatus.className = 'fw-bold text-success';
                this.printNext();
            }

            printNext() {
                if (this.currentIndex >= this.queue.length || !this.isPrinting) {
                    if (this.currentIndex >= this.queue.length && this.isPrinting) {
                        this.isPrinting = false;
                        this.printingStatus.textContent = 'Completed';
                        this.printingStatus.className = 'fw-bold text-primary';
                    }
                    return;
                }

                const currentAttendee = this.queue[this.currentIndex];
                this.updatePrintingProgress(currentAttendee);
                this.printBadge(currentAttendee);
            }

            printBadge(attendee) {
                const badgeHTML = `
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>Badge - ${attendee.name}</title>
                        <style>
                            @media print {
                                body { margin: 0; padding: 0; }
                                .badge { page-break-after: always; }
                            }
                            .badge {
                                width: 3.5in;
                                height: 2in;
                                border: 2px solid #333;
                                border-radius: 10px;
                                padding: 15px;
                                margin: 0.5in auto;
                                font-family: Arial, sans-serif;
                                background: white;
                                box-shadow: 0 4px 8px rgba(0,0,0,0.1);
                            }
                            .badge-header {
                                background: #2c3e50;
                                color: white;
                                padding: 10px;
                                margin: -15px -15px 15px -15px;
                                border-radius: 8px 8px 0 0;
                                text-align: center;
                                font-weight: bold;
                                font-size: 16px;
                            }
                            .badge-name {
                                font-size: 18px;
                                font-weight: bold;
                                margin-bottom: 5px;
                                color: #2c3e50;
                            }
                            .badge-company {
                                font-size: 14px;
                                color: #666;
                                margin-bottom: 5px;
                            }
                            .badge-position {
                                font-size: 12px;
                                color: #888;
                                margin-bottom: 10px;
                            }
                            .badge-type {
                                background: #3498db;
                                color: white;
                                padding: 4px 12px;
                                border-radius: 15px;
                                font-size: 12px;
                                display: inline-block;
                                font-weight: bold;
                            }
                        </style>
                    </head>
                    <body onload="window.print(); setTimeout(() => window.close(), 500);">
                        <div class="badge">
                            <div class="badge-header">EVENT BADGE</div>
                            <div class="badge-name">${attendee.name}</div>
                            <div class="badge-company">${attendee.company}</div>
                            <div class="badge-position">${attendee.position}</div>
                            <div class="badge-type">${attendee.type.toUpperCase()}</div>
                        </div>
                    </body>
                    </html>
                `;

                const printWindow = window.open('', '_blank', 'width=400,height=300');
                printWindow.document.write(badgeHTML);
                printWindow.document.close();

                printWindow.onbeforeunload = () => {
                    this.onPrintComplete();
                };
            }

            onPrintComplete() {
                this.totalPrinted++;
                this.totalPrintedCount.textContent = this.totalPrinted;
                this.currentIndex++;
                
                // Automatically continue to next badge
                setTimeout(() => {
                    this.printNext();
                }, 1000);
            }

            updatePrintingProgress(currentAttendee) {
                const progress = ((this.currentIndex) / this.queue.length) * 100;
                this.queueProgress.style.width = `${progress}%`;
                this.progressText.textContent = `${this.currentIndex}/${this.queue.length}`;
                
                this.currentPrintingName.textContent = currentAttendee.name;
                
                const nextAttendee = this.queue[this.currentIndex + 1];
                this.nextPrintingName.textContent = nextAttendee ? nextAttendee.name : 'None';
            }
        }

        // Initialize the application
        document.addEventListener('DOMContentLoaded', function() {
            const printQueue = new PrintQueue();
            const selectAll = document.getElementById('selectAll');
            const attendeeCheckboxes = document.querySelectorAll('.attendee-checkbox');
            const bulkActions = document.getElementById('bulkActions');
            const selectedCount = document.getElementById('selectedCount');
            const addToPrintQueue = document.getElementById('addToPrintQueue');
            const clearSelection = document.getElementById('clearSelection');
            const startPrintQueue = document.getElementById('startPrintQueue');
            const clearQueue = document.getElementById('clearQueue');

            // Select All functionality
            selectAll.addEventListener('change', function() {
                attendeeCheckboxes.forEach(checkbox => {
                    checkbox.checked = this.checked;
                    updateRowSelection(checkbox);
                });
                updateBulkActions();
            });

            // Individual checkbox functionality
            attendeeCheckboxes.forEach(checkbox => {
                checkbox.addEventListener('change', function() {
                    updateRowSelection(this);
                    updateBulkActions();
                    updateSelectAll();
                });
            });

            // Clear selection
            clearSelection.addEventListener('click', function() {
                attendeeCheckboxes.forEach(checkbox => {
                    checkbox.checked = false;
                    updateRowSelection(checkbox);
                });
                updateBulkActions();
                updateSelectAll();
            });

            // Add to print queue
            addToPrintQueue.addEventListener('click', function() {
                const selectedAttendees = Array.from(attendeeCheckboxes)
                    .filter(cb => cb.checked)
                    .map(cb => ({
                        id: cb.value,
                        name: cb.getAttribute('data-name'),
                        company: cb.getAttribute('data-company'),
                        position: cb.getAttribute('data-position'),
                        type: cb.getAttribute('data-type')
                    }));
                
                if (selectedAttendees.length > 0) {
                    printQueue.addToQueue(selectedAttendees);
                    
                    // Clear selection after adding to queue
                    attendeeCheckboxes.forEach(cb => cb.checked = false);
                    updateBulkActions();
                    updateSelectAll();
                }
            });

            // Individual print buttons
            document.querySelectorAll('.print-single').forEach(btn => {
                btn.addEventListener('click', function() {
                    const attendee = {
                        id: this.getAttribute('data-attendee-id'),
                        name: this.getAttribute('data-name'),
                        company: this.getAttribute('data-company'),
                        position: this.getAttribute('data-position'),
                        type: this.getAttribute('data-type')
                    };
                    printQueue.printBadge(attendee);
                    printQueue.totalPrinted++;
                    printQueue.totalPrintedCount.textContent = printQueue.totalPrinted;
                });
            });

            // Print queue controls
            startPrintQueue.addEventListener('click', () => printQueue.startPrinting());
            clearQueue.addEventListener('click', () => printQueue.clearQueue());

            function updateRowSelection(checkbox) {
                const row = checkbox.closest('.attendee-row');
                if (checkbox.checked) {
                    row.classList.add('selected-row');
                } else {
                    row.classList.remove('selected-row');
                }
            }

            function updateBulkActions() {
                const selectedCountValue = Array.from(attendeeCheckboxes).filter(cb => cb.checked).length;
                selectedCount.textContent = selectedCountValue;
                
                if (selectedCountValue > 0) {
                    bulkActions.classList.remove('d-none');
                } else {
                    bulkActions.classList.add('d-none');
                }
            }

            function updateSelectAll() {
                const allChecked = Array.from(attendeeCheckboxes).every(cb => cb.checked);
                const someChecked = Array.from(attendeeCheckboxes).some(cb => cb.checked);
                
                selectAll.checked = allChecked;
                selectAll.indeterminate = someChecked && !allChecked;
            }
        });
    </script>
</body>
</html>