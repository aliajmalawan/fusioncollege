<?php
require_once '../includes/config.php';
require_once __DIR__ . '/includes/admin_guard.php';   // login check, idle timeout, CSRF protection

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$message = '';

// Handle delete
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if (mysqli_query($conn, "DELETE FROM courses WHERE id = $id")) {
        $message = "Course deleted successfully!";
    }
}

// Handle add/edit
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $description = mysqli_real_escape_string($conn, $_POST['description']);
    $duration = mysqli_real_escape_string($conn, $_POST['duration'] ?? '');
    $level = array_key_exists($_POST['level'] ?? '', courseStages()) ? $_POST['level'] : '';
    $subjects = mysqli_real_escape_string($conn, trim(preg_replace('/\r\n|\r/', "\n", $_POST['subjects'] ?? '')));
    $icon = preg_replace('/[^a-z0-9-]/i', '', $_POST['icon'] ?? '') ?: 'fa-book';
    $display_order = intval($_POST['display_order'] ?? 0);
    $status = mysqli_real_escape_string($conn, $_POST['status']);

    if (isset($_POST['course_id']) && !empty($_POST['course_id'])) {
        // Update
        $id = intval($_POST['course_id']);
        $query = "UPDATE courses SET name='$name', description='$description', duration='$duration', level='$level', subjects='$subjects', icon='$icon', display_order=$display_order, status='$status' WHERE id=$id";
    } else {
        // Insert
        $query = "INSERT INTO courses (name, description, duration, level, subjects, icon, display_order, status) VALUES ('$name', '$description', '$duration', '$level', '$subjects', '$icon', $display_order, '$status')";
    }

    if (mysqli_query($conn, $query)) {
        $message = "Course saved successfully!";
    } else {
        $message = "Error saving course.";
    }
}

// Fetch course for editing
$edit_course = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $result = mysqli_query($conn, "SELECT * FROM courses WHERE id = $edit_id");
    $edit_course = mysqli_fetch_assoc($result);
}

// Fetch all courses
$courses = mysqli_query($conn, "SELECT * FROM courses ORDER BY id DESC");

$form_failed = strpos($message, 'Error') === 0;
$show_form = $edit_course || $form_failed || isset($_GET['add']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <title>Manage Courses - Admin Panel</title>
    <link rel="stylesheet" href="../css/style.css?v=<?php echo assetVersion('css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?php echo assetVersion('AdminCP/assets/admin.css'); ?>">
</head>
<body style="background: var(--bg-light);">
<div class="admin-shell">
<?php $active_page = 'manage_courses.php'; include 'includes/sidebar.php'; ?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="main-content">
    <div class="container" style="padding: 30px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px;">
            <div class="admin-topbar-left">
                <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Open menu" aria-expanded="false" aria-controls="adminSidebar"><i class="fas fa-bars"></i></button>
                <h1 style="color: var(--primary-color); margin:0;">Manage Courses</h1>
            </div>
            <?php if (!$edit_course): ?>
            <a href="?add=1#courseFormCard" class="btn btn-primary" id="addCourseBtn" aria-controls="courseFormCard" aria-expanded="<?php echo $show_form ? 'true' : 'false'; ?>"<?php echo $show_form ? ' hidden' : ''; ?>><i class="fas fa-plus"></i> Add Course</a>
            <?php endif; ?>
        </div>

        <?php if ($message): ?>
            <div style="background: <?php echo $form_failed ? '#f8d7da' : '#d4edda'; ?>; color: <?php echo $form_failed ? '#721c24' : '#155724'; ?>; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <!-- Add/Edit Form: hidden until "Add Course" or Edit is pressed -->
        <div class="card" style="margin-bottom: 30px;" id="courseFormCard"<?php echo $show_form ? '' : ' hidden'; ?>>
            <h2 style="color: var(--primary-color); margin-bottom: 20px;"><?php echo $edit_course ? 'Edit Course' : 'Add New Course'; ?></h2>
            <form method="POST">
                <?php if ($edit_course): ?>
                    <input type="hidden" name="course_id" value="<?php echo $edit_course['id']; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label>Course Name *</label>
                    <input type="text" name="name" required value="<?php echo $edit_course ? htmlspecialchars($edit_course['name']) : ''; ?>">
                </div>

                <div class="form-group">
                    <label>Description *</label>
                    <textarea name="description" required rows="3"><?php echo $edit_course ? htmlspecialchars($edit_course['description']) : ''; ?></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label>Program group *</label>
                        <select name="level" required>
                            <?php
                            foreach (courseStages() as $lv => [$lv_label]) {
                                $sel = ($edit_course && $edit_course['level'] === $lv) ? 'selected' : '';
                                echo '<option value="' . $lv . '" ' . $sel . '>' . $lv_label . '</option>';
                            }
                            ?>
                        </select>
                        <small style="color: var(--text-light); font-size: 12px;">Courses are grouped this way on the Courses page.</small>
                    </div>
                    <div class="form-group">
                        <label>Duration</label>
                        <input type="text" name="duration" value="<?php echo $edit_course ? htmlspecialchars($edit_course['duration']) : ''; ?>" placeholder="e.g., 2 Years (Part I & II)">
                    </div>
                </div>

                <div class="form-group">
                    <label>Subjects (one per line)</label>
                    <textarea name="subjects" rows="7" placeholder="Physics&#10;Chemistry&#10;Biology"><?php echo $edit_course ? htmlspecialchars($edit_course['subjects']) : ''; ?></textarea>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label>Icon</label>
                        <select name="icon">
                            <?php
                            $icons = ['fa-seedling' => 'Seedling', 'fa-book-reader' => 'Book reader', 'fa-lightbulb' => 'Light bulb', 'fa-graduation-cap' => 'Graduation cap', 'fa-flask' => 'Flask (science)', 'fa-laptop-code' => 'Laptop (computer)', 'fa-feather-pointed' => 'Feather (arts)', 'fa-book' => 'Book', 'fa-calculator' => 'Calculator', 'fa-palette' => 'Palette'];
                            $cur_icon = $edit_course ? $edit_course['icon'] : 'fa-book';
                            foreach ($icons as $ic => $ic_label) {
                                echo '<option value="' . $ic . '" ' . ($cur_icon === $ic ? 'selected' : '') . '>' . $ic_label . '</option>';
                            }
                            ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Display order</label>
                        <input type="number" name="display_order" value="<?php echo $edit_course ? intval($edit_course['display_order']) : 0; ?>">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="active" <?php echo (!$edit_course || $edit_course['status'] == 'active') ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo ($edit_course && $edit_course['status'] == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> <?php echo $edit_course ? 'Update Course' : 'Add Course'; ?>
                </button>
                <a href="manage_courses.php" class="btn btn-primary" id="cancelCourseBtn" style="background: var(--text-light); margin-left: 10px;">Cancel</a>
            </form>
        </div>

        <!-- Courses List -->
        <div class="card" style="overflow-x: auto;">
            <h2 style="color: var(--primary-color); margin-bottom: 20px;">All Courses</h2>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: var(--primary-color); color: white;">
                        <th style="padding: 15px; text-align: left;">ID</th>
                        <th style="padding: 15px; text-align: left;">Course Name</th>
                        <th style="padding: 15px; text-align: left;">Stage</th>
                        <th style="padding: 15px; text-align: left;">Classes</th>
                        <th style="padding: 15px; text-align: left;">Status</th>
                        <th style="padding: 15px; text-align: left;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    if ($courses && mysqli_num_rows($courses) > 0) {
                        while ($course = mysqli_fetch_assoc($courses)) {
                            echo '<tr style="border-bottom: 1px solid #e0e0e0;">';
                            echo '<td style="padding: 15px;">#' . $course['id'] . '</td>';
                            echo '<td style="padding: 15px;"><strong>' . htmlspecialchars($course['name']) . '</strong></td>';
                            echo '<td style="padding: 15px;">' . htmlspecialchars(courseStages()[$course['level']][0] ?? '-') . '</td>';
                            echo '<td style="padding: 15px;">' . htmlspecialchars($course['duration']) . '</td>';
                            echo '<td style="padding: 15px;"><span style="background: ' . ($course['status'] == 'active' ? '#28a745' : '#dc3545') . '; color: white; padding: 5px 12px; border-radius: 20px; font-size: 12px;">' . ucfirst($course['status']) . '</span></td>';
                            echo '<td style="padding: 15px;">';
                            echo '<a href="?edit=' . $course['id'] . '" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; margin-right: 5px;">Edit</a>';
                            echo '<a href="?action=delete&id=' . $course['id'] . '" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; background: #dc3545;" onclick="return confirm(\'Delete this course?\')">Delete</a>';
                            echo '</td>';
                            echo '</tr>';
                        }
                    } else {
                        echo '<tr><td colspan="6" style="padding: 30px; text-align: center; color: var(--text-light);">No courses yet</td></tr>';
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>
    </div>
</div>
<script src="assets/admin.js?v=<?php echo assetVersion('AdminCP/assets/admin.js'); ?>"></script>
<script>
// "Add Course" opens the form in place (the link also works without JavaScript: ?add=1)
(function () {
    const btn = document.getElementById('addCourseBtn');
    const card = document.getElementById('courseFormCard');
    const cancel = document.getElementById('cancelCourseBtn');
    if (!btn || !card) return;
    btn.addEventListener('click', e => {
        e.preventDefault();
        card.hidden = false;
        btn.hidden = true;
        btn.setAttribute('aria-expanded', 'true');
        const first = card.querySelector('input:not([type=hidden]), textarea, select');
        if (first) first.focus();
    });
    if (cancel && !document.querySelector('input[name="course_id"]')) {
        cancel.addEventListener('click', e => {
            e.preventDefault();
            card.querySelector('form').reset();
            card.hidden = true;
            btn.hidden = false;
            btn.setAttribute('aria-expanded', 'false');
            btn.focus();
        });
    }
})();
</script>
</body>
</html>
