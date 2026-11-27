<?php
require_once '../includes/config.php';
require_once __DIR__ . '/includes/admin_guard.php';   // login check, idle timeout, CSRF protection
require_once '../includes/image_helper.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$message = '';
$error = '';

ensureBoardResultFiles();   // PDF column, repaired paths (first run only)

/** Delete a stored result file (path relative to the site root, only inside uploads/results/). */
function deleteResultFile($path) {
    $path = (string) $path;
    if (strpos($path, 'uploads/results/') !== 0 || strpos($path, '..') !== false) {
        return;
    }
    foreach ([$path, preg_replace('/\.(jpe?g|png)$/i', '.webp', $path)] as $file) {
        if (is_file('../' . $file)) {
            @unlink('../' . $file);
        }
    }
    foreach (glob('../uploads/results/thumbs/' . pathinfo($path, PATHINFO_FILENAME) . '-w*.webp') ?: [] as $thumb) {
        @unlink($thumb);
    }
}

// Add board result: a poster photo, a PDF, or both
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_result'])) {
    $title = trim((string) ($_POST['title'] ?? ''));
    $board_type = ($_POST['board_type'] ?? '') === 'Matric' ? 'Matric' : 'Intermediate';
    $year = intval($_POST['year'] ?? date('Y'));
    $display_order = intval($_POST['display_order'] ?? 0);
    $upload_dir = '../uploads/results/';
    $base_filename = 'result_' . time() . '_' . substr(uniqid(), -6);
    $has_image = !empty($_FILES['image']['name']) && $_FILES['image']['error'] !== UPLOAD_ERR_NO_FILE;
    $has_pdf = !empty($_FILES['pdf']['name']) && $_FILES['pdf']['error'] !== UPLOAD_ERR_NO_FILE;
    $image_path = '';
    $pdf_path = '';
    $notes = [];

    if ($title === '') {
        $error = 'Please give the result a title.';
    } elseif (!$has_image && !$has_pdf) {
        $error = 'Please choose a result photo, a PDF, or both.';
    }

    if ($error === '' && $has_image) {
        $file_ext = strtolower(pathinfo($_FILES['image']['name'], PATHINFO_EXTENSION));
        if ($_FILES['image']['error'] !== UPLOAD_ERR_OK || $_FILES['image']['size'] > 20 * 1024 * 1024) {
            $error = 'The photo did not upload. Please choose one under 20 MB.';
        } elseif (!in_array($file_ext, ['jpg', 'jpeg', 'png', 'webp'], true) || !@getimagesize($_FILES['image']['tmp_name'])) {
            $error = 'The photo must be a JPG, PNG or WebP image. (For a PDF, use the PDF field.)';
        } else {
            $image_name = compressUploadedPhotoAsJpeg($_FILES['image']['tmp_name'], $upload_dir, $base_filename, 2000, 88);
            if ($image_name) {
                $image_path = 'uploads/results/' . $image_name;
                $notes[] = 'photo compressed' . describeCompressionSavings($_FILES['image']['tmp_name'], $upload_dir . $image_name);
            } else {
                $error = 'The photo could not be processed. Please try another file.';
            }
        }
    }

    if ($error === '' && $has_pdf) {
        if (strtolower(pathinfo($_FILES['pdf']['name'], PATHINFO_EXTENSION)) !== 'pdf') {
            $error = 'The PDF field only takes .pdf files.';
        } else {
            $saved = savePublicDocument($_FILES['pdf'], $upload_dir, $base_filename, 20 * 1024 * 1024);
            if (!empty($saved['error'])) {
                $error = $saved['error'];
            } else {
                $pdf_path = 'uploads/results/' . $saved['name'];
                $notes[] = 'PDF saved (' . formatFileSize(filesize($upload_dir . $saved['name'])) . ')';
            }
        }
    }

    if ($error === '') {
        $stmt = mysqli_prepare($conn, "INSERT INTO board_results (title, board_type, year, image_path, file_path, display_order) VALUES (?, ?, ?, ?, ?, ?)");
        $pdf_value = $pdf_path !== '' ? $pdf_path : null;
        mysqli_stmt_bind_param($stmt, 'ssissi', $title, $board_type, $year, $image_path, $pdf_value, $display_order);
        if (mysqli_stmt_execute($stmt)) {
            $message = 'Board result added: ' . implode(', ', $notes) . '.';
        } else {
            $error = 'Database error!';
        }
    }
    if ($error !== '') {   // nothing half-saved: remove a file already stored for this attempt
        deleteResultFile($image_path);
        deleteResultFile($pdf_path);
    }
}

// Delete result (its photo and PDF too)
if (isset($_GET['delete'])) {
    $id = intval($_GET['delete']);
    $result = mysqli_query($conn, "SELECT * FROM board_results WHERE id = $id");
    if ($row = mysqli_fetch_assoc($result)) {
        $files = boardResultFiles($row);
        deleteResultFile($files['image']);
        deleteResultFile($files['pdf']);
    }
    mysqli_query($conn, "DELETE FROM board_results WHERE id = $id");
    $message = 'Result deleted!';
}

// Toggle status
if (isset($_GET['toggle'])) {
    $id = intval($_GET['toggle']);
    mysqli_query($conn, "UPDATE board_results SET status = IF(status='active','inactive','active') WHERE id = $id");
    $message = 'Status updated!';
}

// Fetch all results
$results = mysqli_query($conn, "SELECT * FROM board_results ORDER BY year DESC, display_order ASC");
// The form starts hidden: open after a failed upload, or with ?add=1
$show_form = $error !== '' || isset($_GET['add']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <title>Manage Board Results - Admin Panel</title>
    <link rel="stylesheet" href="../css/style.css?v=<?php echo assetVersion('css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?php echo assetVersion('AdminCP/assets/admin.css'); ?>">
</head>
<body style="background: var(--bg-light);">
<div class="admin-shell">
<?php $active_page = 'manage_board_results.php'; include 'includes/sidebar.php'; ?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="main-content">
    <div class="container" style="padding: 30px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px;">
            <div class="admin-topbar-left">
                <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Open menu" aria-expanded="false" aria-controls="adminSidebar"><i class="fas fa-bars"></i></button>
                <h1 style="color: var(--primary-color); margin:0;">Manage Board Results</h1>
            </div>
            <a href="?add=1#formCard" class="btn btn-primary" data-opens="#formCard" aria-controls="formCard" aria-expanded="<?php echo $show_form ? 'true' : 'false'; ?>"<?php echo $show_form ? ' hidden' : ''; ?>><i class="fas fa-plus"></i> Add Result</a>
        </div>

        <?php if ($message): ?>
            <div style="background: #28a745; color: white; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div style="background: #dc3545; color: white; padding: 15px; border-radius: 5px; margin-bottom: 20px;">
                <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <!-- Add Result Form -->
        <div class="card" style="margin-bottom: 30px;" id="formCard"<?php echo $show_form ? '' : ' hidden'; ?>>
            <h2 style="color: var(--primary-color); margin-bottom: 20px;">Add Board Result</h2>
            <form method="POST" enctype="multipart/form-data">
                <div style="display: grid; grid-template-columns: 2fr 1fr 1fr 1fr; gap: 15px; margin-bottom: 15px;">
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Title:</label>
                        <input type="text" name="title" required placeholder="e.g., HSSC Annual Results 2025" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Board Type:</label>
                        <select name="board_type" required style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                            <option value="Intermediate">Intermediate</option>
                            <option value="Matric">Matric</option>
                        </select>
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Year:</label>
                        <input type="number" name="year" required min="2000" max="2050" value="2025" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;">Display Order:</label>
                        <input type="number" name="display_order" value="0" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                    </div>
                </div>

                <p style="color: var(--text-light); margin: 0 0 14px;">Upload the result <strong>photo</strong> (poster), the result <strong>PDF</strong>, or both. With both, the photo is shown and the PDF opens from it.</p>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 20px; margin-bottom: 20px;">
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;"><i class="fas fa-image" style="color: var(--primary-color);"></i> Result photo (JPG, PNG or WebP)</label>
                        <input type="file" name="image" accept="image/jpeg,image/png,image/webp" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                        <?php echo uploadSizeHint('1200 × 1600 px or larger', 'portrait poster; keep the text sharp'); ?>
                    </div>
                    <div>
                        <label style="display: block; margin-bottom: 5px; font-weight: bold;"><i class="fas fa-file-pdf" style="color: #E31E24;"></i> Result PDF</label>
                        <input type="file" name="pdf" accept="application/pdf,.pdf" style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                        <?php echo uploadSizeHint('A4 pages', 'the full result sheet or gazette', 20, 'PDF'); ?>
                    </div>
                </div>

                <button type="submit" name="add_result" class="btn btn-primary">
                    <i class="fas fa-plus"></i> Add Result
                </button>
                <a href="manage_board_results.php" class="btn btn-primary" style="background: var(--text-light); margin-left: 10px;" data-closes>Cancel</a>
            </form>
        </div>

        <!-- Results List -->
        <div class="card">
            <h2 style="color: var(--primary-color); margin-bottom: 20px;">All Board Results</h2>

            <?php
            $by_board = ['Intermediate' => [], 'Matric' => []];
            mysqli_data_seek($results, 0);
            while ($result = mysqli_fetch_assoc($results)) {
                $by_board[$result['board_type'] === 'Matric' ? 'Matric' : 'Intermediate'][] = $result;
            }
            ?>
            <?php foreach ($by_board as $board => $rows): ?>
            <h3 style="color: var(--primary-color); margin: 20px 0 15px;"><?php echo $board; ?> Results</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: 20px; margin-bottom: 30px;">
                <?php if (!$rows): ?>
                    <p style="color: var(--text-light);">No <?php echo $board; ?> results yet</p>
                <?php endif; ?>
                <?php foreach ($rows as $result): $files = boardResultFiles($result); ?>
                <div style="border: 1px solid #ddd; border-radius: 8px; padding: 15px;">
                    <?php if ($files['image'] !== ''): ?>
                        <img src="../<?php echo htmlspecialchars($files['image']); ?>" alt="" style="width: 100%; height: 200px; object-fit: cover; border-radius: 6px; margin-bottom: 10px;">
                    <?php else: ?>
                        <a href="../<?php echo htmlspecialchars($files['pdf']); ?>" target="_blank" style="display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 8px; height: 200px; border-radius: 6px; margin-bottom: 10px; background: #FDECEC; color: #B9161B; text-decoration: none; font-weight: 700;"><i class="fas fa-file-pdf" style="font-size: 54px;"></i> PDF result</a>
                    <?php endif; ?>
                    <h4 style="color: var(--primary-color); margin-bottom: 5px;"><?php echo htmlspecialchars($result['title']); ?></h4>
                    <p style="color: var(--text-light); margin-bottom: 10px;">Year: <?php echo (int) $result['year']; ?>
                        <?php if ($files['pdf'] !== ''): ?> &middot; <a href="../<?php echo htmlspecialchars($files['pdf']); ?>" target="_blank" style="color: #B9161B; font-weight: 600;"><i class="fas fa-file-pdf"></i> PDF</a><?php endif; ?>
                    </p>
                    <span style="background: <?php echo $result['status'] == 'active' ? '#28a745' : '#dc3545'; ?>; color: white; padding: 5px 10px; border-radius: 20px; font-size: 11px; margin-right: 5px;"><?php echo ucfirst($result['status']); ?></span>
                    <div style="margin-top: 10px;">
                        <a href="?toggle=<?php echo (int) $result['id']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; margin-right: 5px;" title="Show / hide on the website"><i class="fas fa-toggle-on"></i></a>
                        <a href="?delete=<?php echo (int) $result['id']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; background: #dc3545;" onclick="return confirm('Delete this result and its files?')" title="Delete"><i class="fas fa-trash"></i></a>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    </div>
</div>
<script src="assets/admin.js?v=<?php echo assetVersion('AdminCP/assets/admin.js'); ?>"></script>
</body>
</html>
