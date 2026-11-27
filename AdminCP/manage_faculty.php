<?php
require_once '../includes/config.php';
require_once __DIR__ . '/includes/admin_guard.php';   // login check, idle timeout, CSRF protection
require_once '../includes/image_helper.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$message = '';
$upload_dir = '../uploads/faculty/';

/** Delete a stored faculty photo file (path as saved in the database, relative to the site root). */
function deleteFacultyPhoto($path) {
    if ($path !== '' && $path !== null && strpos($path, '..') === false && is_file('../' . $path)) {
        unlink('../' . $path);
    }
}

// Handle delete (the photo file goes too)
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    $old = mysqli_fetch_assoc(mysqli_query($conn, "SELECT photo FROM faculty WHERE id = $id"));
    if (mysqli_query($conn, "DELETE FROM faculty WHERE id = $id")) {
        deleteFacultyPhoto($old['photo'] ?? '');
        $message = "Faculty member deleted successfully!";
    }
}

// Save the order from "Arrange order": faculty_order = "12,10,11,..." (ids, first shown first)
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['faculty_order'])) {
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) $_POST['faculty_order'])))));
    $stmt = mysqli_prepare($conn, "UPDATE faculty SET display_order = ? WHERE id = ?");
    $saved = 0;
    foreach ($ids as $position => $member_id) {
        $order = $position + 1;
        mysqli_stmt_bind_param($stmt, 'ii', $order, $member_id);
        $saved += mysqli_stmt_execute($stmt) ? 1 : 0;
    }
    $message = $saved > 0 ? 'Order saved. The Faculty page now shows the members in this order.' : 'Nothing to save.';
}
// Handle add/edit
elseif ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $designation = mysqli_real_escape_string($conn, $_POST['designation']);
    $subjects = mysqli_real_escape_string($conn, $_POST['subjects']);
    $qualification = mysqli_real_escape_string($conn, $_POST['qualification']);
    $experience = intval($_POST['experience']);
    $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
    $id = intval($_POST['faculty_id'] ?? 0);

    // Current photo (when editing)
    $current_photo = '';
    if ($id > 0) {
        $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT photo FROM faculty WHERE id = $id"));
        $current_photo = (string) ($row['photo'] ?? '');
    }
    $photo = $current_photo;
    $photo_note = '';

    // New photo chosen: compress, save, and replace the old one
    if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        if ($_FILES['photo']['size'] > 20 * 1024 * 1024) {
            $photo_note = ' The photo was not saved: it is larger than 20 MB.';
        } else {
            $saved = compressUploadedPhotoAsJpeg($_FILES['photo']['tmp_name'], $upload_dir, 'teacher_' . time() . '_' . substr(uniqid(), -6), 800, 85);
            if ($saved) {
                deleteFacultyPhoto($current_photo);
                $photo = 'uploads/faculty/' . $saved;
                $photo_note = ' Photo updated, compressed' . describeCompressionSavings($_FILES['photo']['tmp_name'], $upload_dir . $saved) . '.';
            } else {
                $photo_note = ' The photo was not saved: please use a JPG, PNG or WebP image.';
            }
        }
    } elseif (!empty($_POST['remove_photo']) && $current_photo !== '') {
        // "Remove this photo" ticked: the website shows the default icon instead
        deleteFacultyPhoto($current_photo);
        $photo = '';
        $photo_note = ' Photo removed.';
    }
    $photo_sql = mysqli_real_escape_string($conn, $photo);

    if ($id > 0) {
        $query = "UPDATE faculty SET name='$name', designation='$designation', subjects='$subjects', qualification='$qualification', experience=$experience, photo='$photo_sql', status='$status' WHERE id=$id";
    } else {
        // New members go to the end of the list; move them with "Arrange order"
        $next_order = (int) (mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(MAX(display_order), 0) + 1 FROM faculty"))[0] ?? 1);
        $query = "INSERT INTO faculty (name, designation, subjects, qualification, experience, photo, status, display_order) VALUES ('$name', '$designation', '$subjects', '$qualification', $experience, '$photo_sql', '$status', $next_order)";
    }

    if (mysqli_query($conn, $query)) {
        $message = "Faculty member saved successfully!" . $photo_note;
    } else {
        $message = "Error saving faculty member.";
    }
}

// Fetch faculty for editing
$edit_faculty = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $result = mysqli_query($conn, "SELECT * FROM faculty WHERE id = $edit_id");
    $edit_faculty = mysqli_fetch_assoc($result);
}

// Fetch all faculty, in the order the website shows them
$faculty_rows = [];
$faculty_result = mysqli_query($conn, "SELECT * FROM faculty ORDER BY display_order ASC, id ASC");
while ($faculty_result && ($row = mysqli_fetch_assoc($faculty_result))) {
    $faculty_rows[] = $row;
}
// The form starts hidden: open when editing, after a failed save, or with ?add=1
$show_form = $edit_faculty || strpos($message, 'Error') === 0 || isset($_GET['add']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <title>Manage Faculty - Admin Panel</title>
    <link rel="stylesheet" href="../css/style.css?v=<?php echo assetVersion('css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?php echo assetVersion('AdminCP/assets/admin.css'); ?>">
</head>
<body style="background: var(--bg-light);">
<div class="admin-shell">
<?php $active_page = 'manage_faculty.php'; include 'includes/sidebar.php'; ?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="main-content">
    <div class="container" style="padding: 30px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px;">
            <div class="admin-topbar-left">
                <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Open menu" aria-expanded="false" aria-controls="adminSidebar"><i class="fas fa-bars"></i></button>
                <h1 style="color: var(--primary-color); margin:0;">Manage Faculty</h1>
            </div>
            <?php if (!$edit_faculty): ?><a href="?add=1#formCard" class="btn btn-primary" data-opens="#formCard" aria-controls="formCard" aria-expanded="<?php echo $show_form ? 'true' : 'false'; ?>"<?php echo $show_form ? ' hidden' : ''; ?>><i class="fas fa-plus"></i> Add Faculty Member</a><?php endif; ?>
        </div>

        <?php if ($message): ?>
            <div style="background: #d4edda; color: #155724; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Add/Edit Form -->
        <div class="card" style="margin-bottom: 30px;" id="formCard"<?php echo $show_form ? '' : ' hidden'; ?>>
            <h2 style="color: var(--primary-color); margin-bottom: 20px;"><?php echo $edit_faculty ? 'Edit Faculty Member' : 'Add New Faculty Member'; ?></h2>
            <form method="POST" enctype="multipart/form-data">
                <?php if ($edit_faculty): ?>
                    <input type="hidden" name="faculty_id" value="<?php echo $edit_faculty['id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label>Full Name *</label>
                    <input type="text" name="name" required value="<?php echo $edit_faculty ? htmlspecialchars($edit_faculty['name']) : ''; ?>">
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label>Designation *</label>
                        <input type="text" name="designation" required value="<?php echo $edit_faculty ? htmlspecialchars($edit_faculty['designation']) : ''; ?>" placeholder="e.g., Senior Teacher">
                    </div>

                    <div class="form-group">
                        <label>Subjects *</label>
                        <input type="text" name="subjects" required value="<?php echo $edit_faculty ? htmlspecialchars($edit_faculty['subjects']) : ''; ?>" placeholder="e.g., Physics, Mathematics">
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label>Qualification *</label>
                        <input type="text" name="qualification" required value="<?php echo $edit_faculty ? htmlspecialchars($edit_faculty['qualification']) : ''; ?>" placeholder="e.g., MSc Physics">
                    </div>

                    <div class="form-group">
                        <label>Experience (Years) *</label>
                        <input type="number" name="experience" required value="<?php echo $edit_faculty ? htmlspecialchars($edit_faculty['experience']) : ''; ?>" placeholder="e.g., 10">
                    </div>

                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="active" <?php echo ($edit_faculty && $edit_faculty['status'] == 'active') ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo ($edit_faculty && $edit_faculty['status'] == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="faculty_photo">Photo <?php echo ($edit_faculty && !empty($edit_faculty['photo'])) ? '(choose a new file to replace it)' : '(optional)'; ?></label>
                    <?php if ($edit_faculty && !empty($edit_faculty['photo'])): ?>
                        <img src="../<?php echo htmlspecialchars($edit_faculty['photo']); ?>" alt="Current photo" class="faculty-photo-preview">
                    <?php endif; ?>
                    <input type="file" id="faculty_photo" name="photo" accept="image/jpeg,image/png,image/webp">
                    <?php echo uploadSizeHint('600 × 600 px', 'square, face in the middle'); ?>
                    <small style="color: var(--text-light); display: block; margin-top: 6px;">The photo is compressed automatically.</small>
                    <?php if ($edit_faculty && !empty($edit_faculty['photo'])): ?>
                        <label class="remove-image">
                            <input type="checkbox" name="remove_photo" value="1"> <i class="fas fa-trash-alt"></i> Remove this photo (the website shows a default icon instead)
                        </label>
                    <?php endif; ?>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> <?php echo $edit_faculty ? 'Update Faculty' : 'Add Faculty'; ?>
                </button>
                <a href="manage_faculty.php" class="btn btn-primary" style="background: var(--text-light); margin-left: 10px;"<?php echo $edit_faculty ? '' : ' data-closes'; ?>>Cancel</a>
            </form>
        </div>

        <!-- Arrange order: drag a row (or use the arrows), then Save order -->
        <?php if (count($faculty_rows) > 1): ?>
        <div class="card fo-card" style="margin-bottom: 30px;">
            <div class="fo-head">
                <h2 style="color: var(--primary-color); margin: 0 0 6px;"><i class="fas fa-arrow-down-up-across-line"></i> Arrange order</h2>
                <p style="color: var(--text-light); margin: 0;">This is the order of the Faculty page. Drag a member by the <i class="fas fa-grip-vertical"></i> handle, or use the arrows, then press <strong>Save order</strong>.</p>
            </div>
            <form method="POST" id="facultyOrderForm">
                <input type="hidden" name="faculty_order" id="facultyOrderInput" value="<?php echo htmlspecialchars(implode(',', array_column($faculty_rows, 'id'))); ?>">
                <ol class="fo-list" id="facultyOrderList">
                    <?php foreach ($faculty_rows as $member): ?>
                    <li class="fo-item<?php echo $member['status'] !== 'active' ? ' is-hidden-member' : ''; ?>" draggable="true" data-id="<?php echo (int) $member['id']; ?>">
                        <span class="fo-handle" aria-hidden="true"><i class="fas fa-grip-vertical"></i></span>
                        <span class="fo-num"></span>
                        <?php if (!empty($member['photo'])): ?>
                            <img src="../<?php echo htmlspecialchars($member['photo']); ?>" alt="" class="fo-photo" loading="lazy">
                        <?php else: ?>
                            <span class="fo-photo is-empty"><i class="fas fa-user"></i></span>
                        <?php endif; ?>
                        <span class="fo-text">
                            <strong><?php echo htmlspecialchars($member['name']); ?></strong>
                            <small><?php echo htmlspecialchars((string) $member['designation']); ?><?php echo $member['status'] !== 'active' ? ' &middot; inactive (not shown on the website)' : ''; ?></small>
                        </span>
                        <span class="fo-moves">
                            <button type="button" class="fo-move" data-move="-1" aria-label="Move <?php echo htmlspecialchars($member['name']); ?> up"><i class="fas fa-arrow-up"></i></button>
                            <button type="button" class="fo-move" data-move="1" aria-label="Move <?php echo htmlspecialchars($member['name']); ?> down"><i class="fas fa-arrow-down"></i></button>
                        </span>
                    </li>
                    <?php endforeach; ?>
                </ol>
                <div class="fo-actions">
                    <button type="submit" class="btn btn-primary" id="facultyOrderSave"><i class="fas fa-save"></i> Save order</button>
                    <span class="fo-status" id="facultyOrderStatus" aria-live="polite"></span>
                </div>
            </form>
        </div>
        <?php endif; ?>

        <!-- Faculty List (in the website's order) -->
        <div class="card" style="overflow-x: auto;">
            <h2 style="color: var(--primary-color); margin-bottom: 20px;">All Faculty Members</h2>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: var(--primary-color); color: white;">
                        <th style="padding: 15px; text-align: left;">#</th>
                        <th style="padding: 15px; text-align: left;">Photo</th>
                        <th style="padding: 15px; text-align: left;">Name</th>
                        <th style="padding: 15px; text-align: left;">Designation</th>
                        <th style="padding: 15px; text-align: left;">Subjects</th>
                        <th style="padding: 15px; text-align: left;">Qualification</th>
                        <th style="padding: 15px; text-align: left;">Experience</th>
                        <th style="padding: 15px; text-align: left;">Status</th>
                        <th style="padding: 15px; text-align: left;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($faculty_rows)): ?>
                        <?php foreach ($faculty_rows as $position => $member): ?>
                        <tr style="border-bottom: 1px solid #e0e0e0;">
                            <td style="padding: 15px; color: var(--text-light); font-weight: 600;"><?php echo $position + 1; ?></td>
                            <td style="padding: 10px 15px;">
                                <?php if (!empty($member['photo'])): ?>
                                    <img src="../<?php echo htmlspecialchars($member['photo']); ?>" alt="" class="faculty-photo-thumb">
                                <?php else: ?>
                                    <span class="faculty-photo-thumb is-empty"><i class="fas fa-user"></i></span>
                                <?php endif; ?>
                            </td>
                            <td style="padding: 15px;"><strong><?php echo htmlspecialchars($member['name']); ?></strong></td>
                            <td style="padding: 15px;"><?php echo htmlspecialchars((string) $member['designation']); ?></td>
                            <td style="padding: 15px;"><?php echo htmlspecialchars((string) $member['subjects']); ?></td>
                            <td style="padding: 15px;"><?php echo htmlspecialchars((string) $member['qualification']); ?></td>
                            <td style="padding: 15px;"><?php echo (int) $member['experience']; ?> years</td>
                            <td style="padding: 15px;"><span style="background: <?php echo $member['status'] == 'active' ? '#28a745' : '#dc3545'; ?>; color: white; padding: 5px 12px; border-radius: 20px; font-size: 12px;"><?php echo ucfirst($member['status']); ?></span></td>
                            <td style="padding: 15px;">
                                <a href="?edit=<?php echo (int) $member['id']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; margin-right: 5px;">Edit</a>
                                <a href="?action=delete&id=<?php echo (int) $member['id']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; background: #dc3545;" onclick="return confirm('Delete this faculty member?')">Delete</a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" style="padding: 30px; text-align: center; color: var(--text-light);">No faculty members yet</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    </div>
</div>
<script src="assets/admin.js?v=<?php echo assetVersion('AdminCP/assets/admin.js'); ?>"></script>
<script>
// Arrange order: drag and drop (mouse) or the arrow buttons (any device); the hidden field holds the ids in order
(function () {
    const list = document.getElementById('facultyOrderList');
    if (!list) return;
    const form = document.getElementById('facultyOrderForm');
    const input = document.getElementById('facultyOrderInput');
    const status = document.getElementById('facultyOrderStatus');
    const saved = input.value;
    let dragged = null;

    function refresh() {
        const items = [...list.children];
        items.forEach((li, i) => {
            li.querySelector('.fo-num').textContent = i + 1;
            li.querySelector('[data-move="-1"]').disabled = i === 0;
            li.querySelector('[data-move="1"]').disabled = i === items.length - 1;
        });
        input.value = items.map(li => li.dataset.id).join(',');
        const changed = input.value !== saved;
        status.textContent = changed ? 'Order changed - press Save order to show it on the website.' : '';
        form.closest('.fo-card').classList.toggle('is-changed', changed);
    }

    list.addEventListener('click', e => {
        const btn = e.target.closest('.fo-move');
        if (!btn) return;
        const li = btn.closest('.fo-item');
        if (btn.dataset.move === '-1' && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
        if (btn.dataset.move === '1' && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
        refresh();
        if (!btn.disabled) btn.focus();
        li.classList.add('is-moved');
        setTimeout(() => li.classList.remove('is-moved'), 500);
    });

    list.addEventListener('dragstart', e => {
        dragged = e.target.closest('.fo-item');
        if (!dragged) return;
        dragged.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', dragged.dataset.id);
    });
    list.addEventListener('dragover', e => {
        if (!dragged) return;
        e.preventDefault();
        const over = e.target.closest('.fo-item');
        if (!over || over === dragged) return;
        const box = over.getBoundingClientRect();
        list.insertBefore(dragged, e.clientY > box.top + box.height / 2 ? over.nextElementSibling : over);
    });
    list.addEventListener('dragend', () => {
        if (dragged) dragged.classList.remove('is-dragging');
        dragged = null;
        refresh();
    });

    // Leaving the page with an unsaved order asks first
    form.addEventListener('submit', () => { form.dataset.submitting = '1'; });
    window.addEventListener('beforeunload', e => {
        if (input.value !== saved && !form.dataset.submitting) { e.preventDefault(); e.returnValue = ''; }
    });
    refresh();
})();
</script>
</body>
</html>
