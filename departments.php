<?php
$hospitalId   = (int)($_SESSION['admin_hospital_id'] ?? 0);
$role         = $_SESSION['admin_role'] ?? '';
$isSuperAdmin = ($role == 'super_admin' || $role == 'superadmin');

// Handle Delete
if (isset($_GET['delete'])) {
    $id = (int)$_GET['delete'];
    $conn->query("DELETE FROM departments WHERE id = $id");
    header("Location: admin.php?view=departments&deleted=1");
    ob_end_flush(); exit;
}

// Handle Edit
if (isset($_POST['edit_id'])) {
    $id   = (int)$_POST['edit_id'];
    $name = $conn->real_escape_string($_POST['edit_name']);
    $conn->query("UPDATE departments SET department_name='$name' WHERE id=$id");
    header("Location: admin.php?view=departments&updated=1");
    ob_end_flush(); exit;
}

// Handle Add
if (isset($_POST['name']) && !empty($_POST['name']) && isset($_POST['hospital_id'])) {
    $name        = $conn->real_escape_string($_POST['name']);
    $hospital_id = (int)$_POST['hospital_id'];

    if (!$isSuperAdmin && $hospital_id != $hospitalId) {
        header("Location: admin.php?view=departments&error=permission");
        ob_end_flush(); exit;
    }

    $conn->query("INSERT INTO departments(hospital_id, department_name) VALUES('$hospital_id','$name')");
    header("Location: admin.php?view=departments&added=1");
    ob_end_flush(); exit;
}

// Fetch hospitals
if ($isSuperAdmin) {
    $hospitals = $conn->query("SELECT * FROM hospitals WHERE status='active' ORDER BY hospital_name");
} else {
    $hospitals = $conn->query("SELECT * FROM hospitals WHERE id=$hospitalId AND status='active'");
}

// Fetch departments
if ($isSuperAdmin) {
    $res = $conn->query("
        SELECT d.*, h.hospital_name,
               (SELECT COUNT(*) FROM departments d2 WHERE d2.hospital_id = d.hospital_id) as dept_count
        FROM departments d
        JOIN hospitals h ON d.hospital_id = h.id
        ORDER BY h.hospital_name, d.department_name
    ");
} else {
    $res = $conn->query("
        SELECT d.*, h.hospital_name,
               (SELECT COUNT(*) FROM departments d2 WHERE d2.hospital_id = d.hospital_id) as dept_count
        FROM departments d
        JOIN hospitals h ON d.hospital_id = h.id
        WHERE d.hospital_id = $hospitalId
        ORDER BY d.department_name
    ");
}

$deleted = isset($_GET['deleted']);
$added   = isset($_GET['added']);
$updated = isset($_GET['updated']);
$error   = isset($_GET['error']);
?>

<?php renderSidebar('departments'); ?>
<div class="main-content">
    <div class="topbar">
        <div>
            <button class="hamburger" onclick="toggleSidebar()">
                <i class="fas fa-bars"></i>
            </button>
            <span class="page-title"><i class="fas fa-building"></i> Departments</span>
        </div>
        <div class="user-info">
            <span>👋 <?= htmlspecialchars($_SESSION['admin_username'] ?? 'Admin') ?></span>
            <span style="font-size:12px;opacity:0.6;"><?= $isSuperAdmin ? 'Super Admin' : 'Hospital Admin' ?></span>
            <div class="avatar"><?= strtoupper(substr($_SESSION['admin_username'] ?? 'A', 0, 1)) ?></div>
        </div>
    </div>

    <div class="container">

        <?php if($deleted): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Department deleted successfully!</div>
        <?php endif; ?>
        <?php if($added): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Department added successfully!</div>
        <?php endif; ?>
        <?php if($updated): ?>
            <div class="success-message"><i class="fas fa-check-circle"></i> Department updated successfully!</div>
        <?php endif; ?>
        <?php if($error): ?>
            <div class="success-message" style="border-left-color:#ff6b6b;color:#ff6b6b;">
                <i class="fas fa-exclamation-circle"></i> Permission denied!
            </div>
        <?php endif; ?>

        <!-- ADD FORM -->
        <div class="form-card">
            <h3>➕ Add New Department</h3>
            <form method="POST">
                <div class="form-row">
                    <div class="form-group">
                        <label>Select Hospital</label>
                        <select name="hospital_id" required>
                            <option value="">-- Choose Hospital --</option>
                            <?php while($h = $hospitals->fetch_assoc()): ?>
                                <option value="<?= $h['id'] ?>"><?= htmlspecialchars($h['hospital_name']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Department Name</label>
                        <input name="name" placeholder="e.g. Cardiology, Pediatrics..." required>
                    </div>
                    <button type="submit"><i class="fas fa-plus"></i> Add Department</button>
                </div>
            </form>
        </div>

        <!-- SEARCH + TABLE -->
        <div class="table-container">
            <div style="padding:16px 20px;border-bottom:1px solid #1a3a5c;display:flex;align-items:center;gap:12px;">
                <div style="position:relative;flex:1;max-width:350px;">
                    <i class="fas fa-search" style="position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#aaa;font-size:13px;"></i>
                    <input type="text" id="dept-search" placeholder="Search department or hospital..."
                        oninput="filterTable()"
                        style="width:100%;padding:9px 12px 9px 34px;border-radius:8px;border:1px solid #1a3a5c;background:#001D39;color:#fff;font-size:13px;outline:none;">
                </div>
                <span id="dept-count" style="color:#aaa;font-size:13px;"></span>
            </div>

            <table id="dept-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Department</th>
                        <th>Hospital</th>
                        <th>Depts in Hospital</th>
                        <th style="text-align:center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if($res && $res->num_rows > 0):
                        $counter = 1;
                        while($d = $res->fetch_assoc()):
                    ?>
                        <tr class="dept-row"
                            data-name="<?= strtolower($d['department_name']) ?>"
                            data-hospital="<?= strtolower($d['hospital_name']) ?>">
                            <td><?= $counter++ ?></td>
                            <td>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <div style="width:34px;height:34px;border-radius:8px;background:#1a3a5c;display:flex;align-items:center;justify-content:center;font-size:14px;">
                                        🏥
                                    </div>
                                    <span><?= htmlspecialchars($d['department_name']) ?></span>
                                </div>
                            </td>
                            <td>
                                <span style="background:#0d2b45;padding:4px 12px;border-radius:20px;font-size:12px;color:#7B8DE8;">
                                    <?= htmlspecialchars($d['hospital_name']) ?>
                                </span>
                            </td>
                            <td>
                                <span style="background:#1a3a5c;padding:4px 12px;border-radius:20px;font-size:12px;color:#aaa;">
                                    <?= $d['dept_count'] ?> dept<?= $d['dept_count'] != 1 ? 's' : '' ?>
                                </span>
                            </td>
                            <td style="text-align:center;">
                                <button onclick="openEdit(<?= $d['id'] ?>, '<?= htmlspecialchars(addslashes($d['department_name'])) ?>')"
                                    class="action-btn" style="background:#1a3a5c;color:#7B8DE8;border:none;cursor:pointer;">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                                <a href="?view=departments&delete=<?= $d['id'] ?>"
                                   onclick="return confirm('Delete <?= htmlspecialchars(addslashes($d['department_name'])) ?>?')"
                                   class="action-btn delete">
                                    <i class="fas fa-trash-alt"></i> Delete
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="5" style="text-align:center;opacity:0.5;padding:40px;">
                                <i class="fas fa-building" style="font-size:32px;display:block;margin-bottom:10px;"></i>
                                No departments found
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- EDIT MODAL -->
<div id="edit-modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,0.6);z-index:9999;align-items:center;justify-content:center;">
    <div style="background:#0a1628;border:1px solid #1a3a5c;border-radius:16px;padding:32px;width:100%;max-width:420px;margin:20px;">
        <h3 style="color:#fff;margin:0 0 20px;"><i class="fas fa-edit"></i> Edit Department</h3>
        <form method="POST">
            <input type="hidden" name="edit_id" id="edit-id">
            <div class="form-group" style="margin-bottom:20px;">
                <label style="color:#aaa;font-size:13px;display:block;margin-bottom:8px;">Department Name</label>
                <input name="edit_name" id="edit-name" required
                    style="width:100%;padding:10px 14px;border-radius:8px;border:1px solid #1a3a5c;background:#001D39;color:#fff;font-size:14px;outline:none;box-sizing:border-box;">
            </div>
            <div style="display:flex;gap:10px;">
                <button type="submit"
                    style="flex:1;padding:10px;background:#7B8DE8;color:#fff;border:none;border-radius:8px;cursor:pointer;font-weight:600;">
                    <i class="fas fa-save"></i> Save Changes
                </button>
                <button type="button" onclick="closeEdit()"
                    style="flex:1;padding:10px;background:#1a3a5c;color:#aaa;border:none;border-radius:8px;cursor:pointer;">
                    Cancel
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function filterTable() {
    const q    = document.getElementById('dept-search').value.toLowerCase();
    const rows = document.querySelectorAll('.dept-row');
    let visible = 0;
    rows.forEach(row => {
        const match = row.dataset.name.includes(q) || row.dataset.hospital.includes(q);
        row.style.display = match ? '' : 'none';
        if (match) visible++;
    });
    document.getElementById('dept-count').textContent = visible + ' result(s)';
}

window.onload = () => {
    const total = document.querySelectorAll('.dept-row').length;
    document.getElementById('dept-count').textContent = total + ' result(s)';
}

function openEdit(id, name) {
    document.getElementById('edit-id').value   = id;
    document.getElementById('edit-name').value = name;
    document.getElementById('edit-modal').style.display = 'flex';
}

function closeEdit() {
    document.getElementById('edit-modal').style.display = 'none';
}

document.getElementById('edit-modal').addEventListener('click', function(e) {
    if (e.target === this) closeEdit();
});
</script>