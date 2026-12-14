<?php
/**
 * Reports & Analytics Page.
 * Provides filterable, printable, and CSV-exportable reports backed by SQL views.
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../models/member.php';
require_once __DIR__ . '/../models/membership.php';
require_once __DIR__ . '/../models/gym_class.php';

// Enforce authentication before processing CSV export or page rendering
require_login();

$pdo_connection = getDbConnection();
$member_model = new Member($pdo_connection);
$membership_model = new Membership($pdo_connection);
$class_model = new GymClass($pdo_connection);

// Synchronize expired memberships so reports always show up-to-date statuses
$membership_model->syncExpiredMemberships();

$allowed_types = ['members', 'classes', 'registrations', 'revenue'];
$report_type = $_GET['type'] ?? 'members';
if (!in_array($report_type, $allowed_types, true)) {
    $report_type = 'members';
}

// Common filter inputs
$from_date   = sanitize_input($_GET['from_date'] ?? '');
$to_date     = sanitize_input($_GET['to_date'] ?? '');
$status_f    = sanitize_input($_GET['status'] ?? '');
$plan_id_f   = (int)($_GET['plan_id'] ?? 0);
$expiry_f    = sanitize_input($_GET['expiry'] ?? '');
$instructor_f = (int)($_GET['instructor_id'] ?? 0);
$room_f      = sanitize_input($_GET['room'] ?? '');
$avail_f     = sanitize_input($_GET['availability'] ?? '');
$class_id_f  = (int)($_GET['class_id'] ?? 0);
$keyword_f   = sanitize_input($_GET['keyword'] ?? '');

// Lookup options for filter dropdowns
$statuses    = $member_model->getAllStatuses();
$plans       = $membership_model->getAllPlans();
$instructors = $class_model->getInstructors();
$all_classes = $class_model->getAll();
$rooms_stmt  = $pdo_connection->query("SELECT DISTINCT room FROM v_class_availability WHERE room <> '' ORDER BY room ASC");
$rooms       = $rooms_stmt->fetchAll(PDO::FETCH_COLUMN);

$rows = [];
$summary = [];
$report_titles = [
    'members'       => 'Member Directory & Membership Status Report',
    'classes'       => 'Class Schedule & Capacity Utilization Report',
    'registrations' => 'Class Registrations & Attendance Report',
    'revenue'       => 'Membership Sales & Revenue Report',
];
$active_report_title = $report_titles[$report_type];

// Build filtered SQL queries strictly against our SQL views
$conditions = [];
$params = [];

if ($report_type === 'members') {
    if ($status_f !== '') {
        $conditions[] = "status_name = :status_name";
        $params[':status_name'] = $status_f;
    }
    if ($plan_id_f > 0) {
        $conditions[] = "plan_id = :plan_id";
        $params[':plan_id'] = $plan_id_f;
    }
    if ($expiry_f === 'expiring_7') {
        $conditions[] = "membership_status = 'Active' AND days_remaining BETWEEN 0 AND 7";
    } elseif ($expiry_f === 'expiring_30') {
        $conditions[] = "membership_status = 'Active' AND days_remaining BETWEEN 0 AND 30";
    } elseif ($expiry_f === 'expired') {
        $conditions[] = "(membership_status = 'Expired' OR days_remaining < 0)";
    }
    if ($from_date !== '') {
        $conditions[] = "joined_on >= :from_date";
        $params[':from_date'] = $from_date;
    }
    if ($to_date !== '') {
        $conditions[] = "joined_on <= :to_date";
        $params[':to_date'] = $to_date;
    }
    if ($keyword_f !== '') {
        $conditions[] = "(member_name LIKE :kw1 OR email LIKE :kw2 OR phone LIKE :kw3)";
        $kw = '%' . $keyword_f . '%';
        $params[':kw1'] = $kw;
        $params[':kw2'] = $kw;
        $params[':kw3'] = $kw;
    }

    $sql = "SELECT * FROM v_member_overview";
    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }
    $sql .= " ORDER BY last_name ASC, first_name ASC";
    $stmt = $pdo_connection->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $active_cnt = 0;
    $expiring_cnt = 0;
    $other_cnt = 0;
    foreach ($rows as $r) {
        if ($r['status_name'] === 'Active') {
            $active_cnt++;
        } else {
            $other_cnt++;
        }
        if ($r['membership_status'] === 'Active' && $r['days_remaining'] !== null && (int)$r['days_remaining'] >= 0 && (int)$r['days_remaining'] <= 7) {
            $expiring_cnt++;
        }
    }
    $summary = [
        ['label' => 'Total Matching Members', 'value' => count($rows), 'class' => ''],
        ['label' => 'Active Members', 'value' => $active_cnt, 'class' => 'stat-info'],
        ['label' => 'Expiring in 7 Days', 'value' => $expiring_cnt, 'class' => 'stat-warning'],
        ['label' => 'Expired / Suspended', 'value' => $other_cnt, 'class' => ''],
    ];
} elseif ($report_type === 'classes') {
    if ($from_date !== '') {
        $conditions[] = "class_date >= :from_date";
        $params[':from_date'] = $from_date;
    }
    if ($to_date !== '') {
        $conditions[] = "class_date <= :to_date";
        $params[':to_date'] = $to_date;
    }
    if ($instructor_f > 0) {
        $conditions[] = "instructor_id = :instructor_id";
        $params[':instructor_id'] = $instructor_f;
    }
    if ($room_f !== '') {
        $conditions[] = "room = :room";
        $params[':room'] = $room_f;
    }
    if ($avail_f === 'available') {
        $conditions[] = "seats_remaining > 0";
    } elseif ($avail_f === 'full') {
        $conditions[] = "seats_remaining <= 0";
    }

    $sql = "SELECT * FROM v_class_availability";
    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }
    $sql .= " ORDER BY class_date ASC, start_time ASC";
    $stmt = $pdo_connection->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $total_cap = 0;
    $total_reg = 0;
    foreach ($rows as $r) {
        $total_cap += (int)$r['capacity'];
        $total_reg += (int)$r['registered_count'];
    }
    $fill_rate = $total_cap > 0 ? round(($total_reg / $total_cap) * 100, 1) : 0;
    $summary = [
        ['label' => 'Total Classes', 'value' => count($rows), 'class' => ''],
        ['label' => 'Total Seat Capacity', 'value' => $total_cap, 'class' => 'stat-info'],
        ['label' => 'Total Bookings', 'value' => $total_reg, 'class' => ''],
        ['label' => 'Overall Fill Rate', 'value' => $fill_rate . '%', 'class' => 'stat-warning'],
    ];
} elseif ($report_type === 'registrations') {
    if ($from_date !== '') {
        $conditions[] = "class_date >= :from_date";
        $params[':from_date'] = $from_date;
    }
    if ($to_date !== '') {
        $conditions[] = "class_date <= :to_date";
        $params[':to_date'] = $to_date;
    }
    if ($class_id_f > 0) {
        $conditions[] = "class_id = :class_id";
        $params[':class_id'] = $class_id_f;
    }
    if ($instructor_f > 0) {
        $conditions[] = "instructor_id = :instructor_id";
        $params[':instructor_id'] = $instructor_f;
    }
    if ($status_f !== '') {
        $conditions[] = "attendance_status = :attendance_status";
        $params[':attendance_status'] = $status_f;
    }

    $sql = "SELECT * FROM v_registration_details";
    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }
    $sql .= " ORDER BY class_date DESC, start_time ASC, member_name ASC";
    $stmt = $pdo_connection->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $attended = 0;
    $registered = 0;
    $absent = 0;
    foreach ($rows as $r) {
        if ($r['attendance_status'] === 'Attended') {
            $attended++;
        } elseif ($r['attendance_status'] === 'Absent') {
            $absent++;
        } else {
            $registered++;
        }
    }
    $summary = [
        ['label' => 'Total Bookings', 'value' => count($rows), 'class' => ''],
        ['label' => 'Registered (Upcoming)', 'value' => $registered, 'class' => 'stat-info'],
        ['label' => 'Attended', 'value' => $attended, 'class' => ''],
        ['label' => 'Absent', 'value' => $absent, 'class' => 'stat-warning'],
    ];
} elseif ($report_type === 'revenue') {
    if ($from_date !== '') {
        $conditions[] = "start_date >= :from_date";
        $params[':from_date'] = $from_date;
    }
    if ($to_date !== '') {
        $conditions[] = "start_date <= :to_date";
        $params[':to_date'] = $to_date;
    }
    if ($plan_id_f > 0) {
        $conditions[] = "plan_id = :plan_id";
        $params[':plan_id'] = $plan_id_f;
    }
    if ($status_f !== '') {
        $conditions[] = "status = :status";
        $params[':status'] = $status_f;
    }

    $sql = "SELECT * FROM v_membership_history";
    if (!empty($conditions)) {
        $sql .= " WHERE " . implode(" AND ", $conditions);
    }
    $sql .= " ORDER BY start_date DESC, id DESC";
    $stmt = $pdo_connection->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $total_rev = 0.0;
    $active_subs = 0;
    $expired_subs = 0;
    foreach ($rows as $r) {
        $total_rev += (float)$r['price'];
        if ($r['status'] === 'Active') {
            $active_subs++;
        } else {
            $expired_subs++;
        }
    }
    $summary = [
        ['label' => 'Total Subscriptions', 'value' => count($rows), 'class' => ''],
        ['label' => 'Active Subscriptions', 'value' => $active_subs, 'class' => 'stat-info'],
        ['label' => 'Expired Subscriptions', 'value' => $expired_subs, 'class' => 'stat-warning'],
        ['label' => 'Total Revenue', 'value' => '$' . number_format($total_rev, 2), 'class' => ''],
    ];
}

// Handle CSV Export before sending any HTML output
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'gym_report_' . $report_type . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');

    if ($report_type === 'members') {
        fputcsv($out, ['ID', 'Member Name', 'Email', 'Phone', 'Status', 'Current Plan', 'Membership Start', 'Membership End', 'Days Remaining', 'Joined On']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['id'], $r['member_name'], $r['email'], $r['phone'], $r['status_name'], $r['plan_name'] ?? 'None', $r['membership_start'] ?? '', $r['membership_end'] ?? '', $r['days_remaining'] ?? '', $r['joined_on']]);
        }
    } elseif ($report_type === 'classes') {
        fputcsv($out, ['Class ID', 'Class Name', 'Date', 'Start Time', 'Room', 'Instructor', 'Capacity', 'Enrolled', 'Seats Remaining', 'Utilization %']);
        foreach ($rows as $r) {
            $pct = (int)$r['capacity'] > 0 ? round(((int)$r['registered_count'] / (int)$r['capacity']) * 100, 1) : 0;
            fputcsv($out, [$r['id'], $r['class_name'], $r['class_date'], substr($r['start_time'], 0, 5), $r['room'], $r['instructor_name'], $r['capacity'], $r['registered_count'], $r['seats_remaining'], $pct . '%']);
        }
    } elseif ($report_type === 'registrations') {
        fputcsv($out, ['Booking ID', 'Member Name', 'Member Email', 'Class', 'Class Date', 'Start Time', 'Instructor', 'Room', 'Attendance Status', 'Registered At']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['id'], $r['member_name'], $r['member_email'], $r['class_name'], $r['class_date'], substr($r['start_time'], 0, 5), $r['instructor_name'], $r['room'], $r['attendance_status'], $r['registered_at']]);
        }
    } elseif ($report_type === 'revenue') {
        fputcsv($out, ['Membership ID', 'Member Name', 'Email', 'Plan Name', 'Duration (Days)', 'Price ($)', 'Start Date', 'End Date', 'Status']);
        foreach ($rows as $r) {
            fputcsv($out, [$r['id'], $r['member_name'], $r['email'], $r['plan_name'], $r['duration_days'], number_format((float)$r['price'], 2, '.', ''), $r['start_date'], $r['end_date'], $r['status']]);
        }
    }

    fclose($out);
    exit;
}

// Build CSV export URL preserving current query filters
$export_params = $_GET;
$export_params['type'] = $report_type;
$export_params['export'] = 'csv';
$export_url = BASE_URL . '/pages/reports.php?' . http_build_query($export_params);

$page_title = 'Reports';
require_once __DIR__ . '/../includes/header.php';
$logged_user = current_user();
?>

<div class="page-title-row flex-header no-print" style="display: flex; justify-content: space-between; align-items: center;">
    <div>
        <h1>Reports &amp; Analytics</h1>
        <p class="subtitle">Filterable and printable reports powered by SQL database views</p>
    </div>
    <div class="report-actions">
        <a href="<?php echo escape($export_url); ?>" class="btn btn-secondary">Export CSV</a>
        <button type="button" onclick="window.print()" class="btn btn-primary">Print Report</button>
    </div>
</div>

<!-- Print-only Document Header -->
<div class="print-only-header">
    <h1>Apex Fitness Club — <?php echo escape($active_report_title); ?></h1>
    <p>
        Generated on <?php echo date('Y-m-d H:i'); ?>
        by <?php echo escape($logged_user['name'] ?? 'Admin'); ?>
        <?php if ($from_date !== '' || $to_date !== ''): ?>
            | Date Range: <?php echo escape($from_date ?: 'Any'); ?> to <?php echo escape($to_date ?: 'Any'); ?>
        <?php endif; ?>
    </p>
</div>

<!-- Report Category Tabs -->
<div class="report-tabs no-print">
    <a href="<?php echo escape(BASE_URL); ?>/pages/reports.php?type=members"
       class="report-tab <?php echo $report_type === 'members' ? 'active' : ''; ?>">Members &amp; Status</a>
    <a href="<?php echo escape(BASE_URL); ?>/pages/reports.php?type=classes"
       class="report-tab <?php echo $report_type === 'classes' ? 'active' : ''; ?>">Class Utilization</a>
    <a href="<?php echo escape(BASE_URL); ?>/pages/reports.php?type=registrations"
       class="report-tab <?php echo $report_type === 'registrations' ? 'active' : ''; ?>">Bookings &amp; Attendance</a>
    <a href="<?php echo escape(BASE_URL); ?>/pages/reports.php?type=revenue"
       class="report-tab <?php echo $report_type === 'revenue' ? 'active' : ''; ?>">Membership Revenue</a>
</div>

<!-- Filter Bar -->
<div class="card report-filter-card no-print">
    <div class="card-header">
        <h2>Filter Report</h2>
    </div>
    <div class="card-body">
        <form method="GET" action="<?php echo escape(BASE_URL); ?>/pages/reports.php" class="report-filter-form">
            <input type="hidden" name="type" value="<?php echo escape($report_type); ?>">

            <?php if ($report_type === 'members'): ?>
                <div class="filter-field">
                    <label for="keyword">Search</label>
                    <input type="text" id="keyword" name="keyword" class="form-control" placeholder="Name, email, phone..."
                           value="<?php echo escape($keyword_f); ?>">
                </div>
                <div class="filter-field">
                    <label for="status">Member Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Statuses</option>
                        <?php foreach ($statuses as $st): ?>
                            <option value="<?php echo escape($st['status_name']); ?>" <?php echo $status_f === $st['status_name'] ? 'selected' : ''; ?>>
                                <?php echo escape($st['status_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="plan_id">Plan</label>
                    <select id="plan_id" name="plan_id" class="form-control">
                        <option value="">All Plans</option>
                        <?php foreach ($plans as $pl): ?>
                            <option value="<?php echo escape($pl['id']); ?>" <?php echo $plan_id_f === (int)$pl['id'] ? 'selected' : ''; ?>>
                                <?php echo escape($pl['plan_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="expiry">Expiry Window</label>
                    <select id="expiry" name="expiry" class="form-control">
                        <option value="">Any</option>
                        <option value="expiring_7" <?php echo $expiry_f === 'expiring_7' ? 'selected' : ''; ?>>Expiring in 7 Days</option>
                        <option value="expiring_30" <?php echo $expiry_f === 'expiring_30' ? 'selected' : ''; ?>>Expiring in 30 Days</option>
                        <option value="expired" <?php echo $expiry_f === 'expired' ? 'selected' : ''; ?>>Already Expired</option>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="from_date">Joined From</label>
                    <input type="date" id="from_date" name="from_date" class="form-control" value="<?php echo escape($from_date); ?>">
                </div>
                <div class="filter-field">
                    <label for="to_date">Joined To</label>
                    <input type="date" id="to_date" name="to_date" class="form-control" value="<?php echo escape($to_date); ?>">
                </div>

            <?php elseif ($report_type === 'classes'): ?>
                <div class="filter-field">
                    <label for="from_date">Class Date From</label>
                    <input type="date" id="from_date" name="from_date" class="form-control" value="<?php echo escape($from_date); ?>">
                </div>
                <div class="filter-field">
                    <label for="to_date">Class Date To</label>
                    <input type="date" id="to_date" name="to_date" class="form-control" value="<?php echo escape($to_date); ?>">
                </div>
                <div class="filter-field">
                    <label for="instructor_id">Instructor</label>
                    <select id="instructor_id" name="instructor_id" class="form-control">
                        <option value="">All Instructors</option>
                        <?php foreach ($instructors as $inst): ?>
                            <option value="<?php echo escape($inst['id']); ?>" <?php echo $instructor_f === (int)$inst['id'] ? 'selected' : ''; ?>>
                                <?php echo escape($inst['full_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="room">Room</label>
                    <select id="room" name="room" class="form-control">
                        <option value="">All Rooms</option>
                        <?php foreach ($rooms as $rm): ?>
                            <option value="<?php echo escape($rm); ?>" <?php echo $room_f === $rm ? 'selected' : ''; ?>>
                                <?php echo escape($rm); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="availability">Seat Availability</label>
                    <select id="availability" name="availability" class="form-control">
                        <option value="">All Classes</option>
                        <option value="available" <?php echo $avail_f === 'available' ? 'selected' : ''; ?>>Seats Available</option>
                        <option value="full" <?php echo $avail_f === 'full' ? 'selected' : ''; ?>>Full Only</option>
                    </select>
                </div>

            <?php elseif ($report_type === 'registrations'): ?>
                <div class="filter-field">
                    <label for="from_date">Class Date From</label>
                    <input type="date" id="from_date" name="from_date" class="form-control" value="<?php echo escape($from_date); ?>">
                </div>
                <div class="filter-field">
                    <label for="to_date">Class Date To</label>
                    <input type="date" id="to_date" name="to_date" class="form-control" value="<?php echo escape($to_date); ?>">
                </div>
                <div class="filter-field">
                    <label for="class_id">Class</label>
                    <select id="class_id" name="class_id" class="form-control">
                        <option value="">All Classes</option>
                        <?php foreach ($all_classes as $cl): ?>
                            <option value="<?php echo escape($cl['id']); ?>" <?php echo $class_id_f === (int)$cl['id'] ? 'selected' : ''; ?>>
                                <?php echo escape($cl['class_name'] . ' (' . $cl['class_date'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="instructor_id">Instructor</label>
                    <select id="instructor_id" name="instructor_id" class="form-control">
                        <option value="">All Instructors</option>
                        <?php foreach ($instructors as $inst): ?>
                            <option value="<?php echo escape($inst['id']); ?>" <?php echo $instructor_f === (int)$inst['id'] ? 'selected' : ''; ?>>
                                <?php echo escape($inst['full_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="status">Attendance Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Statuses</option>
                        <option value="Registered" <?php echo $status_f === 'Registered' ? 'selected' : ''; ?>>Registered</option>
                        <option value="Attended" <?php echo $status_f === 'Attended' ? 'selected' : ''; ?>>Attended</option>
                        <option value="Absent" <?php echo $status_f === 'Absent' ? 'selected' : ''; ?>>Absent</option>
                    </select>
                </div>

            <?php elseif ($report_type === 'revenue'): ?>
                <div class="filter-field">
                    <label for="from_date">Start Date From</label>
                    <input type="date" id="from_date" name="from_date" class="form-control" value="<?php echo escape($from_date); ?>">
                </div>
                <div class="filter-field">
                    <label for="to_date">Start Date To</label>
                    <input type="date" id="to_date" name="to_date" class="form-control" value="<?php echo escape($to_date); ?>">
                </div>
                <div class="filter-field">
                    <label for="plan_id">Membership Plan</label>
                    <select id="plan_id" name="plan_id" class="form-control">
                        <option value="">All Plans</option>
                        <?php foreach ($plans as $pl): ?>
                            <option value="<?php echo escape($pl['id']); ?>" <?php echo $plan_id_f === (int)$pl['id'] ? 'selected' : ''; ?>>
                                <?php echo escape($pl['plan_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filter-field">
                    <label for="status">Subscription Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Statuses</option>
                        <option value="Active" <?php echo $status_f === 'Active' ? 'selected' : ''; ?>>Active</option>
                        <option value="Expired" <?php echo $status_f === 'Expired' ? 'selected' : ''; ?>>Expired</option>
                    </select>
                </div>
            <?php endif; ?>

            <div class="filter-actions">
                <button type="submit" class="btn btn-primary">Apply Filters</button>
                <a href="<?php echo escape(BASE_URL); ?>/pages/reports.php?type=<?php echo escape($report_type); ?>" class="btn btn-secondary">Reset</a>
            </div>
        </form>
    </div>
</div>

<!-- Summary KPIs -->
<div class="stats-grid">
    <?php foreach ($summary as $card): ?>
        <div class="stat-card <?php echo escape($card['class']); ?>">
            <div class="stat-number"><?php echo escape($card['value']); ?></div>
            <div class="stat-label"><?php echo escape($card['label']); ?></div>
        </div>
    <?php endforeach; ?>
</div>

<!-- Printable Report Table -->
<div class="card">
    <div class="card-header">
        <h2><?php echo escape($active_report_title); ?> (<?php echo count($rows); ?> records)</h2>
    </div>
    <div class="card-body">
        <?php if (empty($rows)): ?>
            <p class="text-muted">No matching records found for the selected filters.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <?php if ($report_type === 'members'): ?>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Member</th>
                                <th>Contact</th>
                                <th>Status</th>
                                <th>Latest Plan</th>
                                <th>Period</th>
                                <th>Days Left</th>
                                <th>Joined On</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td>#<?php echo escape($r['id']); ?></td>
                                    <td><strong><?php echo escape($r['member_name']); ?></strong></td>
                                    <td>
                                        <?php echo escape($r['email']); ?><br>
                                        <small class="text-muted"><?php echo escape($r['phone']); ?></small>
                                    </td>
                                    <td>
                                        <span class="badge <?php echo $r['status_name'] === 'Active' ? 'badge-success' : ($r['status_name'] === 'Suspended' ? 'badge-warning' : 'badge-danger'); ?>">
                                            <?php echo escape($r['status_name']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo escape($r['plan_name'] ?? '—'); ?></td>
                                    <td>
                                        <?php if (!empty($r['membership_start'])): ?>
                                            <?php echo escape($r['membership_start']); ?> to <?php echo escape($r['membership_end']); ?>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($r['days_remaining'] === null): ?>
                                            <span class="text-muted">—</span>
                                        <?php elseif ((int)$r['days_remaining'] < 0): ?>
                                            <span class="badge badge-danger">Expired</span>
                                        <?php elseif ((int)$r['days_remaining'] <= 7): ?>
                                            <span class="badge badge-warning"><?php echo escape($r['days_remaining']); ?> days</span>
                                        <?php else: ?>
                                            <span><?php echo escape($r['days_remaining']); ?> days</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?php echo escape($r['joined_on']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>

                    <?php elseif ($report_type === 'classes'): ?>
                        <thead>
                            <tr>
                                <th>Date &amp; Time</th>
                                <th>Class Name</th>
                                <th>Instructor</th>
                                <th>Room</th>
                                <th>Capacity</th>
                                <th>Enrolled</th>
                                <th>Seats Left</th>
                                <th>Utilization</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <?php $pct = (int)$r['capacity'] > 0 ? round(((int)$r['registered_count'] / (int)$r['capacity']) * 100, 1) : 0; ?>
                                <tr>
                                    <td>
                                        <strong><?php echo escape($r['class_date']); ?></strong>
                                        <small class="text-muted"><?php echo escape(substr($r['start_time'], 0, 5)); ?></small>
                                    </td>
                                    <td><strong><?php echo escape($r['class_name']); ?></strong></td>
                                    <td><?php echo escape($r['instructor_name']); ?></td>
                                    <td><?php echo escape($r['room']); ?></td>
                                    <td><?php echo escape($r['capacity']); ?></td>
                                    <td><?php echo escape($r['registered_count']); ?></td>
                                    <td>
                                        <span class="badge <?php echo (int)$r['seats_remaining'] > 0 ? 'badge-success' : 'badge-danger'; ?>">
                                            <?php echo escape($r['seats_remaining']); ?>
                                        </span>
                                    </td>
                                    <td><?php echo escape($pct); ?>%</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>

                    <?php elseif ($report_type === 'registrations'): ?>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Member</th>
                                <th>Class</th>
                                <th>Class Date &amp; Time</th>
                                <th>Instructor</th>
                                <th>Room</th>
                                <th>Attendance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <?php
                                    $att_badge = 'badge-info';
                                    if ($r['attendance_status'] === 'Attended') {
                                        $att_badge = 'badge-success';
                                    } elseif ($r['attendance_status'] === 'Absent') {
                                        $att_badge = 'badge-danger';
                                    }
                                ?>
                                <tr>
                                    <td>#<?php echo escape($r['id']); ?></td>
                                    <td>
                                        <strong><?php echo escape($r['member_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo escape($r['member_email']); ?></small>
                                    </td>
                                    <td><?php echo escape($r['class_name']); ?></td>
                                    <td>
                                        <?php echo escape($r['class_date']); ?>
                                        <small class="text-muted"><?php echo escape(substr($r['start_time'], 0, 5)); ?></small>
                                    </td>
                                    <td><?php echo escape($r['instructor_name']); ?></td>
                                    <td><?php echo escape($r['room']); ?></td>
                                    <td><span class="badge <?php echo $att_badge; ?>"><?php echo escape($r['attendance_status']); ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>

                    <?php elseif ($report_type === 'revenue'): ?>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Member</th>
                                <th>Plan</th>
                                <th>Duration</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Status</th>
                                <th>Price</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rows as $r): ?>
                                <tr>
                                    <td>#<?php echo escape($r['id']); ?></td>
                                    <td>
                                        <strong><?php echo escape($r['member_name']); ?></strong><br>
                                        <small class="text-muted"><?php echo escape($r['email']); ?></small>
                                    </td>
                                    <td><?php echo escape($r['plan_name']); ?></td>
                                    <td><?php echo escape($r['duration_days']); ?> days</td>
                                    <td><?php echo escape($r['start_date']); ?></td>
                                    <td><?php echo escape($r['end_date']); ?></td>
                                    <td>
                                        <span class="badge <?php echo $r['status'] === 'Active' ? 'badge-success' : 'badge-danger'; ?>">
                                            <?php echo escape($r['status']); ?>
                                        </span>
                                    </td>
                                    <td><strong>$<?php echo escape(number_format((float)$r['price'], 2)); ?></strong></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    <?php endif; ?>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
