<?php
// Start output buffering to prevent header errors
ob_start();
session_start();
include "config.php";

/* =========================
   AUTH CHECK
========================= */
// Check if user is logged in
if (!isset($_SESSION['admin_id']) && (!isset($_GET['view']) || $_GET['view'] != "login")) {
    header("Location: admin.php?view=login");
    ob_end_flush();
    exit;
}

$view = $_GET['view'] ?? "dashboard";

/* =========================
   LOGIN PROCESS - Check Database ONLY (No Auto-Creation)
========================= */
if ($view == "login" && $_POST) {
    // IMPORTANT: Clear ALL session data before login attempt
    session_destroy();
    session_start();
    
    $username = $conn->real_escape_string($_POST['username']);
    $password = $conn->real_escape_string($_POST['password']);
    
    $loggedIn = false;
    $adminData = null;
    
    // Check in database for admin
    $result = $conn->query("SELECT * FROM admins WHERE username = '$username'");
    if ($result && $result->num_rows > 0) {
        $admin = $result->fetch_assoc();
        
        // Check password (support both plain text and hashed)
        $passwordMatch = false;
        
        // If password is hashed (MD5 - 32 characters)
        if (strlen($admin['password']) == 32) {
            $passwordMatch = (md5($password) == $admin['password']);
        } else {
            // Plain text password
            $passwordMatch = ($password == $admin['password']);
        }
        
        if ($passwordMatch) {
            $adminData = $admin;
            $loggedIn = true;
        }
    }
    
    // If logged in, set session
    if ($loggedIn && $adminData) {
        // Fix role format - convert 'superadmin' to 'super_admin' if needed
        $role = $adminData['role'];
        if ($role == 'superadmin') {
            $role = 'super_admin';
        }
        
        // Clear any existing session data completely
        $_SESSION = array();
        
        // Set new session data
        $_SESSION['admin_id'] = $adminData['id'];
        $_SESSION['admin_username'] = $adminData['username'];
        $_SESSION['admin_hospital_id'] = $adminData['hospital_id'];
        $_SESSION['admin_role'] = $role;
        $_SESSION['admin'] = true;
        
        header("Location: admin.php");
        ob_end_flush();
        exit;
    } else {
        $error = "Invalid login credentials";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Hospital Admin Dashboard</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="css/admin.css">
</head>
<body>

<?php
/* =========================
   SIDEBAR FUNCTION
========================= */
function renderSidebar($active = 'dashboard') {
    $role = $_SESSION['admin_role'] ?? '';
    $isSuperAdmin = ($role == 'super_admin' || $role == 'superadmin');
    
    $menuItems = [
        'dashboard' => ['icon' => 'fa-chart-pie', 'label' => 'Dashboard', 'view' => 'dashboard'],
    ];
    
    // Only super admin can see hospitals management
    if ($isSuperAdmin) {
        $menuItems['hospitals'] = ['icon' => 'fa-hospital', 'label' => 'Hospitals', 'view' => 'hospitals'];
    }
    
    $menuItems['departments'] = ['icon' => 'fa-building', 'label' => 'Departments', 'view' => 'departments'];
    $menuItems['slots'] = ['icon' => 'fa-clock', 'label' => 'Slots', 'view' => 'slots'];
    $menuItems['appointments'] = ['icon' => 'fa-calendar-check', 'label' => 'Appointments', 'view' => 'appointments'];
    
    // Only show admins menu to super admin
    if ($isSuperAdmin) {
        $menuItems['admins'] = ['icon' => 'fa-user-shield', 'label' => 'Admins', 'view' => 'admins'];
    }
?>
    <div class="sidebar" id="sidebar">
        <div class="sidebar-brand">
            <h2><span>🏥</span> Medi<span>Care</span></h2>
            <p>Hospital Management System</p>
        </div>

        <ul class="sidebar-menu">
            <li class="menu-label">Main Navigation</li>
            <?php foreach($menuItems as $key => $item): ?>
                <li>
                    <a href="?view=<?= $item['view'] ?>" class="<?= $active == $key ? 'active' : '' ?>">
                        <i class="fas <?= $item['icon'] ?>"></i>
                        <?= $item['label'] ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="sidebar-footer">
            <a href="?view=logout" onclick="return confirm('Are you sure you want to logout?')">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </div>
    </div>
<?php
}

/* =========================
   LOGIN PAGE
========================= */
if ($view == "login") {
    // Clear any session data
    session_destroy();
    session_start();
?>
    <div class="main-content">
        <div class="login-container">
            <h2>🏥 Welcome Back</h2>
            <p class="subtitle">Sign in to manage your hospital system</p>

            <form method="POST" autocomplete="off">
                <?php if(isset($error)): ?>
                    <div class="error">❌ <?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <input type="text" name="username" placeholder="Username" value="" required>
                <input type="password" name="password" placeholder="Password" value="" required>
                <button type="submit">Login →</button>
            </form>
            
            <div class="info">
            </div>
        </div>
    </div>

<?php
ob_end_flush();
exit;
}

/* =========================
   DASHBOARD
========================= */
if ($view == "dashboard") {
    $role = $_SESSION['admin_role'] ?? '';
    $isSuperAdmin = ($role == 'super_admin' || $role == 'superadmin');
    $hospitalId = (int)($_SESSION['admin_hospital_id'] ?? 0);
    
    // Super admin sees ALL data, Hospital admin sees only their hospital's data
    if ($isSuperAdmin) {
        // Super Admin - All data
        $hospitalCount = $conn->query("SELECT COUNT(*) as count FROM hospitals")->fetch_assoc()['count'] ?? 0;
        $deptCount = $conn->query("SELECT COUNT(*) as count FROM departments")->fetch_assoc()['count'] ?? 0;
        $slotCount = $conn->query("SELECT COUNT(*) as count FROM slots")->fetch_assoc()['count'] ?? 0;
        $apptCount = $conn->query("SELECT COUNT(*) as count FROM appointments")->fetch_assoc()['count'] ?? 0;
    } else {
        // Hospital Admin - Only their hospital data
        $hospitalCount = $conn->query("SELECT COUNT(*) as count FROM hospitals WHERE id = $hospitalId")->fetch_assoc()['count'] ?? 0;
        $deptCount = $conn->query("SELECT COUNT(*) as count FROM departments WHERE hospital_id = $hospitalId")->fetch_assoc()['count'] ?? 0;
        $slotCount = $conn->query("SELECT COUNT(*) as count FROM slots WHERE hospital_id = $hospitalId")->fetch_assoc()['count'] ?? 0;
        $apptCount = $conn->query("SELECT COUNT(*) as count FROM appointments a JOIN slots s ON a.slot_id = s.id WHERE s.hospital_id = $hospitalId")->fetch_assoc()['count'] ?? 0;
    }
?>

<?php renderSidebar('dashboard'); ?>
<div class="main-content">
    <div class="topbar">
        <div>
            <button class="hamburger" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title"><i class="fas fa-chart-pie"></i>Dashboard</span>
        </div>
        <div class="user-info">
            <span>👋 <?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></span>
            <span style="font-size:12px;opacity:0.6;"><?= $isSuperAdmin ? 'Super Admin' : 'Hospital Admin' ?></span>
            <div class="avatar"><?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?></div>
        </div>
    </div>

    <div class="container">
        <div class="dashboard-header">
            <h2>📊 Overview</h2>
            <p>Manage your hospital operations from one place</p>
        </div>

        <div class="card-grid">
            <div class="card">
                <span class="icon">🏥</span>
                <a href="?view=hospitals">Hospitals</a>
                <span class="badge"><?= $hospitalCount ?> total</span>
            </div>

            <div class="card">
                <span class="icon">🏢</span>
                <a href="?view=departments">Departments</a>
                <span class="badge"><?= $deptCount ?> total</span>
            </div>

            <div class="card">
                <span class="icon">⏰</span>
                <a href="?view=slots">Available Slots</a>
                <span class="badge"><?= $slotCount ?> total</span>
            </div>

            <div class="card">
                <span class="icon">📅</span>
                <a href="?view=appointments">Appointments</a>
                <span class="badge"><?= $apptCount ?> total</span>
            </div>
        </div>
    </div>
</div>

<?php 
ob_end_flush();
exit; 
}

/* =========================
   LOGOUT
========================= */
if ($view == "logout") {
    // Destroy all session data completely
    $_SESSION = array();
    session_destroy();
    
    // Clear any cookies
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    header("Location: admin.php?view=login");
    ob_end_flush();
    exit;
}

/* =========================
   HOSPITALS (with active/inactive toggle)
========================= */
if ($view == "hospitals") {
    $role = $_SESSION['admin_role'] ?? '';
    $isSuperAdmin = ($role == 'super_admin' || $role == 'superadmin');
    
    // Only super admin can manage hospitals
    if (!$isSuperAdmin) {
        header("Location: admin.php?view=dashboard");
        ob_end_flush();
        exit;
    }
    
    // Handle Delete
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        $conn->query("DELETE FROM hospitals WHERE id = $id");
        header("Location: admin.php?view=hospitals&deleted=1");
        ob_end_flush();
        exit;
    }
    
    // Handle Toggle Status
    if (isset($_GET['toggle'])) {
        $id = (int)$_GET['toggle'];
        $result = $conn->query("SELECT status FROM hospitals WHERE id = $id");
        $current = $result->fetch_assoc();
        $newStatus = ($current['status'] == 'active') ? 'inactive' : 'active';
        $conn->query("UPDATE hospitals SET status = '$newStatus' WHERE id = $id");
        header("Location: admin.php?view=hospitals&toggled=1");
        ob_end_flush();
        exit;
    }

    // Handle Add
    if (isset($_POST['name']) && !empty($_POST['name'])) {
        $name = $conn->real_escape_string($_POST['name']);
        $status = isset($_POST['status']) ? $conn->real_escape_string($_POST['status']) : 'active';
        $conn->query("INSERT INTO hospitals(hospital_name, status) VALUES('$name', '$status')");
        header("Location: admin.php?view=hospitals&added=1");
        ob_end_flush();
        exit;
    }

    $res = $conn->query("SELECT * FROM hospitals ORDER BY id DESC");
    $deleted = isset($_GET['deleted']);
    $added = isset($_GET['added']);
    $toggled = isset($_GET['toggled']);
?>

<?php renderSidebar('hospitals'); ?>
<div class="main-content">
    <div class="topbar">
        <div>
            <button class="hamburger" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title"><i class="fas fa-hospital"></i>Hospitals</span>
        </div>
        <div class="user-info">
            <span>👋 <?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></span>
            <span style="font-size:12px;opacity:0.6;">Super Admin</span>
            <div class="avatar"><?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?></div>
        </div>
    </div>

    <div class="container">
        <?php if($deleted): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Hospital deleted successfully!</div>
        <?php endif; ?>
        <?php if($added): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Hospital added successfully!</div>
        <?php endif; ?>
        <?php if($toggled): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Hospital status updated successfully!</div>
        <?php endif; ?>

        <div class="form-card">
            <h3>➕ Add New Hospital</h3>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>Hospital Name</label>
                        <input name="name" placeholder="Enter hospital name..." required>
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    <button type="submit"><i class="fas fa-plus"></i> Add Hospital</button>
                </div>
            </form>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Hospital Name</th>
                        <th>Status</th>
                        <th style="text-align:center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($res->num_rows > 0): 
                        $counter = 1;
                        while($h = $res->fetch_assoc()): 
                    ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td><?= htmlspecialchars($h['hospital_name']) ?></td>
                            <td>
                                <span class="status-badge <?= $h['status'] ?? 'active' ?>">
                                    <?= ucfirst($h['status'] ?? 'Active') ?>
                                </span>
                            </td>
                            <td style="text-align:center;">
                                <a href="?view=hospitals&toggle=<?= $h['id'] ?>" 
                                   class="action-btn toggle">
                                    <i class="fas fa-sync-alt"></i> Toggle
                                </a>
                                <a href="?view=hospitals&delete=<?= $h['id'] ?>" 
                                   onclick="return confirm('Are you sure you want to delete this hospital?')" 
                                   class="action-btn delete">
                                    <i class="fas fa-trash-alt"></i> Delete
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align:center; opacity:0.5;">No hospitals found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php 
ob_end_flush();
exit; 
}

/* =========================
   DEPARTMENTS
========================= */

if ($view == "departments") {
    include "departments.php";
    ob_end_flush();
    exit;
}

/* =========================
   SLOTS (with numbering)
========================= */
if ($view == "slots") {
    $hospitalId = (int)($_SESSION['admin_hospital_id'] ?? 0);
    $role = $_SESSION['admin_role'] ?? '';
    $isSuperAdmin = ($role == 'super_admin' || $role == 'superadmin');
    
    // Handle Delete
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        $conn->query("DELETE FROM slots WHERE id = $id");
        header("Location: admin.php?view=slots&deleted=1");
        ob_end_flush();
        exit;
    }

    if (isset($_POST['add'])) {
        $hospital_id = (int)$_POST['hospital_id'];
        $department_id = (int)$_POST['department_id'];
        $date = $conn->real_escape_string($_POST['date']);
        $time = $conn->real_escape_string($_POST['time']);
        
        // Check permission
        if (!$isSuperAdmin && $hospital_id != $hospitalId) {
            header("Location: admin.php?view=slots&error=permission");
            ob_end_flush();
            exit;
        }
        
        $conn->query("INSERT INTO slots(hospital_id, department_id, appointment_date, appointment_time) VALUES('$hospital_id','$department_id','$date','$time')");
        header("Location: admin.php?view=slots&added=1");
        ob_end_flush();
        exit;
    }

    // Build query based on role
    if ($isSuperAdmin) {
        $res = $conn->query("
            SELECT s.*, h.hospital_name, d.department_name 
            FROM slots s
            JOIN hospitals h ON s.hospital_id = h.id
            JOIN departments d ON s.department_id = d.id
            ORDER BY s.appointment_date DESC, s.appointment_time DESC
        ");
    } else {
        $res = $conn->query("
            SELECT s.*, h.hospital_name, d.department_name 
            FROM slots s
            JOIN hospitals h ON s.hospital_id = h.id
            JOIN departments d ON s.department_id = d.id
            WHERE s.hospital_id = $hospitalId
            ORDER BY s.appointment_date DESC, s.appointment_time DESC
        ");
    }
    
    $deleted = isset($_GET['deleted']);
    $added = isset($_GET['added']);
    $error = isset($_GET['error']);
?>

<?php renderSidebar('slots'); ?>
<div class="main-content">
    <div class="topbar">
        <div>
            <button class="hamburger" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title"><i class="fas fa-clock"></i>Slots</span>
        </div>
        <div class="user-info">
            <span>👋 <?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></span>
            <span style="font-size:12px;opacity:0.6;"><?= $isSuperAdmin ? 'Super Admin' : 'Hospital Admin' ?></span>
            <div class="avatar"><?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?></div>
        </div>
    </div>

    <div class="container">
        <?php if($deleted): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Slot deleted successfully!</div>
        <?php endif; ?>
        <?php if($added): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Slot added successfully!</div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="success-message" style="border-left-color:#ff6b6b;color:#ff6b6b;">
                <i class="fas fa-exclamation-circle"></i> Permission denied!
            </div>
        <?php endif; ?>

        <div class="form-card">
            <h3>➕ Add New Slot</h3>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>Select Hospital</label>
                        <select name="hospital_id" required>
                            <option value="">-- Choose Hospital --</option>
                            <?php 
                            if ($isSuperAdmin) {
                                $hospitals = $conn->query("SELECT * FROM hospitals WHERE status = 'active' ORDER BY hospital_name");
                            } else {
                                $hospitals = $conn->query("SELECT * FROM hospitals WHERE id = $hospitalId AND status = 'active' ORDER BY hospital_name");
                            }
                            while($h = $hospitals->fetch_assoc()): 
                            ?>
                                <option value="<?= $h['id'] ?>"><?= htmlspecialchars($h['hospital_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Select Department</label>
                        <select name="department_id" required>
                            <option value="">-- Choose Department --</option>
                            <?php 
                            if ($isSuperAdmin) {
                                $departments = $conn->query("SELECT * FROM departments ORDER BY department_name");
                            } else {
                                $departments = $conn->query("SELECT * FROM departments WHERE hospital_id = $hospitalId ORDER BY department_name");
                            }
                            while($d = $departments->fetch_assoc()): 
                            ?>
                                <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['department_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Date</label>
                        <input type="date" name="date" required>
                    </div>
                    <div class="form-group">
                        <label>Time</label>
                        <input type="time" name="time" required>
                    </div>
                    <button type="submit" name="add"><i class="fas fa-plus"></i> Add Slot</button>
                </div>
            </form>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Date</th>
                        <th>Time</th>
                        <th>Hospital</th>
                        <th>Department</th>
                        <th style="text-align:center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($res->num_rows > 0): 
                        $counter = 1;
                        while($s = $res->fetch_assoc()): 
                    ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td><?= date('M d, Y', strtotime($s['appointment_date'])) ?></td>
                            <td><?= date('h:i A', strtotime($s['appointment_time'])) ?></td>
                            <td><?= htmlspecialchars($s['hospital_name']) ?></td>
                            <td><?= htmlspecialchars($s['department_name']) ?></td>
                            <td style="text-align:center;">
                                <a href="?view=slots&delete=<?= $s['id'] ?>" 
                                   onclick="return confirm('Are you sure you want to delete this slot?')" 
                                   class="action-btn delete">
                                    <i class="fas fa-trash-alt"></i> Delete
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" style="text-align:center; opacity:0.5;">No slots available</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php 
ob_end_flush();
exit; 
}

/* =========================
   APPOINTMENTS
========================= */
if ($view == "appointments") {
    $hospitalId = (int)($_SESSION['admin_hospital_id'] ?? 0);
    $role = $_SESSION['admin_role'] ?? '';
    $isSuperAdmin = ($role == 'super_admin' || $role == 'superadmin');
    
    if (isset($_GET['approve'])) {
        $id = (int)$_GET['approve'];
        $conn->query("UPDATE appointments SET status='approved' WHERE id=$id");
        header("Location: admin.php?view=appointments&updated=1");
        ob_end_flush();
        exit;
    }

    if (isset($_GET['reject'])) {
        $id = (int)$_GET['reject'];
        $conn->query("UPDATE appointments SET status='rejected' WHERE id=$id");
        header("Location: admin.php?view=appointments&updated=1");
        ob_end_flush();
        exit;
    }

    // Build query based on role
    if ($isSuperAdmin) {
        $res = $conn->query("
            SELECT a.*, p.full_name
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            ORDER BY a.id DESC
        ");
    } else {
        $res = $conn->query("
            SELECT a.*, p.full_name
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            JOIN slots s ON a.slot_id = s.id
            WHERE s.hospital_id = $hospitalId
            ORDER BY a.id DESC
        ");
    }
    
    $updated = isset($_GET['updated']);
?>

<?php renderSidebar('appointments'); ?>
<div class="main-content">
    <div class="topbar">
        <div>
            <button class="hamburger" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title"><i class="fas fa-calendar-check"></i>Appointments</span>
        </div>
        <div class="user-info">
            <span>👋 <?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></span>
            <span style="font-size:12px;opacity:0.6;"><?= $isSuperAdmin ? 'Super Admin' : 'Hospital Admin' ?></span>
            <div class="avatar"><?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?></div>
        </div>
    </div>

    <div class="container">
        <?php if($updated): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Appointment updated successfully!</div>
        <?php endif; ?>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Patient</th>
                        <th>Code</th>
                        <th>Status</th>
                        <th style="text-align:center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($res->num_rows > 0): 
                        $counter = 1;
                        while($a = $res->fetch_assoc()): 
                    ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td><?= htmlspecialchars($a['full_name']) ?></td>
                            <td><code style="background:#001D39;padding:2px 10px;border-radius:4px;color:#7B8DE8;"><?= htmlspecialchars($a['appointment_code']) ?></code></td>
                            <td>
                                <span class="status-badge <?= $a['status'] ?>">
                                    <?= ucfirst($a['status']) ?>
                                </span>
                            </td>
                            <td style="text-align:center;">
                                <?php if($a['status'] == 'pending'): ?>
                                    <a href="?view=appointments&approve=<?= $a['id'] ?>" class="action-btn approve"><i class="fas fa-check"></i> Approve</a>
                                    <a href="?view=appointments&reject=<?= $a['id'] ?>" class="action-btn reject"><i class="fas fa-times"></i> Reject</a>
                                <?php else: ?>
                                    <span style="opacity:0.4;">No action</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align:center; opacity:0.5;">No appointments found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php 
ob_end_flush();
exit; 
}

/* =========================
   ADMINS MANAGEMENT (Super Admin only)
========================= */
if ($view == "admins") {
    $role = $_SESSION['admin_role'] ?? '';
    $isSuperAdmin = ($role == 'super_admin' || $role == 'superadmin');
    
    if (!$isSuperAdmin) {
        header("Location: admin.php?view=dashboard");
        ob_end_flush();
        exit;
    }
    
    // Handle Delete
    if (isset($_GET['delete'])) {
        $id = (int)$_GET['delete'];
        // Don't allow deleting super admin
        $check = $conn->query("SELECT role FROM admins WHERE id = $id");
        $admin = $check->fetch_assoc();
        if ($admin && $admin['role'] != 'super_admin' && $admin['role'] != 'superadmin') {
            $conn->query("DELETE FROM admins WHERE id = $id");
            header("Location: admin.php?view=admins&deleted=1");
        } else {
            header("Location: admin.php?view=admins&error=cannot_delete_super");
        }
        ob_end_flush();
        exit;
    }

    // Handle Add
    if (isset($_POST['username']) && isset($_POST['password']) && isset($_POST['hospital_id'])) {
        $username = $conn->real_escape_string($_POST['username']);
        $password = $conn->real_escape_string($_POST['password']);
        $hospital_id = (int)$_POST['hospital_id'];
        $role = $_POST['role'] ?? 'hospital_admin';
        
        // Check if username exists
        $check = $conn->query("SELECT id FROM admins WHERE username = '$username'");
        if ($check->num_rows > 0) {
            header("Location: admin.php?view=admins&error=username_exists");
            ob_end_flush();
            exit;
        }
        
        $conn->query("INSERT INTO admins(username, password, hospital_id, role) VALUES('$username', '$password', '$hospital_id', '$role')");
        header("Location: admin.php?view=admins&added=1");
        ob_end_flush();
        exit;
    }

    $res = $conn->query("
        SELECT a.*, h.hospital_name 
        FROM admins a
        LEFT JOIN hospitals h ON a.hospital_id = h.id
        ORDER BY a.id DESC
    ");
    $hospitals = $conn->query("SELECT * FROM hospitals ORDER BY hospital_name");
    $deleted = isset($_GET['deleted']);
    $added = isset($_GET['added']);
    $error = isset($_GET['error']);
?>

<?php renderSidebar('admins'); ?>
<div class="main-content">
    <div class="topbar">
        <div>
            <button class="hamburger" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title"><i class="fas fa-user-shield"></i>Admins Management</span>
        </div>
        <div class="user-info">
            <span>👋 <?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></span>
            <span style="font-size:12px;opacity:0.6;">Super Admin</span>
            <div class="avatar"><?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?></div>
        </div>
    </div>

    <div class="container">
        <?php if($deleted): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Admin deleted successfully!</div>
        <?php endif; ?>
        <?php if($added): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Admin added successfully!</div>
        <?php endif; ?>
        <?php if($error == 'username_exists'): ?>
            <div class="success-message" style="border-left-color:#ff6b6b;color:#ff6b6b;">
                <i class="fas fa-exclamation-circle"></i> Username already exists!
            </div>
        <?php endif; ?>
        <?php if($error == 'cannot_delete_super'): ?>
            <div class="success-message" style="border-left-color:#ff6b6b;color:#ff6b6b;">
                <i class="fas fa-exclamation-circle"></i> Cannot delete Super Admin!
            </div>
        <?php endif; ?>

        <div class="form-card">
            <h3>➕ Add New Admin</h3>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>Username</label>
                        <input name="username" placeholder="Enter username..." required>
                    </div>
                    <div class="form-group">
                        <label>Password</label>
                        <input type="password" name="password" placeholder="Enter password..." required>
                    </div>
                    <div class="form-group">
                        <label>Hospital</label>
                        <select name="hospital_id" required>
                            <option value="">-- Choose Hospital --</option>
                            <?php while($h = $hospitals->fetch_assoc()): ?>
                                <option value="<?= $h['id'] ?>"><?= htmlspecialchars($h['hospital_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Role</label>
                        <select name="role">
                            <option value="hospital_admin">Hospital Admin</option>
                            <option value="super_admin">Super Admin</option>
                        </select>
                    </div>
                    <button type="submit"><i class="fas fa-plus"></i> Add Admin</button>
                </div>
            </form>
        </div>

        <div class="table-container">
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Username</th>
                        <th>Hospital</th>
                        <th>Role</th>
                        <th style="text-align:center;">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($res->num_rows > 0): 
                        $counter = 1;
                        while($a = $res->fetch_assoc()): 
                    ?>
                        <tr>
                            <td><?= $counter++ ?></td>
                            <td><?= htmlspecialchars($a['username']) ?></td>
                            <td><?= htmlspecialchars($a['hospital_name'] ?? 'All Hospitals') ?></td>
                            <td>
                                <span class="status-badge <?= ($a['role'] == 'super_admin' || $a['role'] == 'superadmin') ? 'approved' : 'pending' ?>">
                                    <?= ucfirst(str_replace('_', ' ', $a['role'])) ?>
                                </span>
                            </td>
                            <td style="text-align:center;">
                                <?php if($a['role'] != 'super_admin' && $a['role'] != 'superadmin'): ?>
                                    <a href="?view=admins&delete=<?= $a['id'] ?>" 
                                       onclick="return confirm('Are you sure you want to delete this admin?')" 
                                       class="action-btn delete">
                                        <i class="fas fa-trash-alt"></i> Delete
                                    </a>
                                <?php else: ?>
                                    <span style="opacity:0.4;">Protected</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align:center; opacity:0.5;">No admins found</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php 
ob_end_flush();
exit; 
} 

?>

<script>
function toggleSidebar() {
    var sidebar = document.getElementById('sidebar');
    sidebar.classList.toggle('open');
}

// Close sidebar when clicking outside on mobile
document.addEventListener('click', function(event) {
    var sidebar = document.getElementById('sidebar');
    var hamburger = document.querySelector('.hamburger');
    
    if (window.innerWidth <= 1024) {
        if (sidebar && !sidebar.contains(event.target) && hamburger && !hamburger.contains(event.target)) {
            sidebar.classList.remove('open');
        }
    }
});

// Close sidebar when a link is clicked on mobile
document.querySelectorAll('.sidebar-menu a').forEach(function(link) {
    link.addEventListener('click', function() {
        if (window.innerWidth <= 1024) {
            document.getElementById('sidebar').classList.remove('open');
        }
    });
});
</script>

</body>
</html>