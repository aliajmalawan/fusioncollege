<?php
require_once '../includes/config.php';
require_once __DIR__ . '/includes/admin_guard.php';   // login check, idle timeout, CSRF protection
require_once '../includes/image_helper.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

$success_message = '';
$error_message = '';

/** Delete a stored photo or signature (only inside images/leadership/ or images/signatures/). */
function deleteLeaderFile($path) {
    $path = (string) $path;
    if ($path === '' || strpos($path, '..') !== false || !preg_match('~^images/(leadership|signatures)/~', $path)) {
        return;
    }
    foreach ([$path, preg_replace('/\.(jpe?g|png)$/i', '.webp', $path)] as $file) {
        if (is_file('../' . $file)) {
            @unlink('../' . $file);
        }
    }
    foreach (glob('../' . dirname($path) . '/thumbs/' . pathinfo($path, PATHINFO_FILENAME) . '-w*.webp') ?: [] as $thumb) {
        @unlink($thumb);
    }
}

/**
 * Save an uploaded photo or signature. Returns [new path or null, problem or ''].
 * The image is checked to really be an image and resized/compressed in its own format
 * (a PNG signature keeps its transparent background).
 */
function saveLeaderImage($field, $folder, $prefix, $max_mb, $max_px, $quality) {
    if (empty($_FILES[$field]['name']) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return [null, ''];
    }
    $label = $field === 'photo' ? 'photo' : 'signature';
    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK || $_FILES[$field]['size'] > $max_mb * 1024 * 1024) {
        return [null, "The $label was not saved: please choose a file under $max_mb MB."];
    }
    $info = @getimagesize($_FILES[$field]['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];
    if (!$info || !isset($types[$info[2]])) {
        return [null, "The $label was not saved: please use a JPG, PNG or WebP image."];
    }
    $dir = '../images/' . $folder . '/';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    $name = $prefix . '_' . time() . '_' . substr(uniqid(), -6) . '.' . $types[$info[2]];
    if (!compressUploadedImage($_FILES[$field]['tmp_name'], $dir . $name, $max_px, $quality)) {
        return [null, "The $label could not be processed. Please try another file."];
    }
    return ['images/' . $folder . '/' . $name, ''];
}

// ---- Add or update a leader ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_leader'])) {
    $id = (int) ($_POST['leader_id'] ?? 0);
    $name = trim((string) ($_POST['name'] ?? ''));
    $designation = trim((string) ($_POST['designation'] ?? ''));
    $role_title = trim((string) ($_POST['role_title'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));
    $display_order = (int) ($_POST['display_order'] ?? 0);
    $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';

    $current = ['photo' => '', 'signature' => ''];
    if ($id > 0) {
        $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT photo, signature FROM leadership WHERE id = $id"));
        if (!$row) {
            $id = 0;
        } else {
            $current = ['photo' => (string) $row['photo'], 'signature' => (string) $row['signature']];
        }
    }

    if ($name === '' || $designation === '' || $message === '') {
        $error_message = 'Please fill in the name, designation and message.';
    } else {
        $notes = [];
        $paths = $current;
        foreach (['photo' => ['leadership', 'leader', 5, 800, 85], 'signature' => ['signatures', 'signature', 2, 800, 90]] as $field => [$folder, $prefix, $max_mb, $max_px, $quality]) {
            [$new_path, $problem] = saveLeaderImage($field, $folder, $prefix, $max_mb, $max_px, $quality);
            if ($problem !== '') {
                $notes[] = $problem;
            } elseif ($new_path !== null) {
                deleteLeaderFile($paths[$field]);
                $paths[$field] = $new_path;
                $notes[] = ucfirst($field) . ($current[$field] === '' ? ' added.' : ' updated.');
            } elseif (!empty($_POST['remove_' . $field]) && $paths[$field] !== '') {
                deleteLeaderFile($paths[$field]);
                $paths[$field] = '';
                $notes[] = ucfirst($field) . ' removed.';
            }
        }

        if ($id > 0) {
            $stmt = mysqli_prepare($conn, "UPDATE leadership SET name = ?, designation = ?, role_title = ?, photo = ?, signature = ?, message = ?, display_order = ?, status = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'ssssssisi', $name, $designation, $role_title, $paths['photo'], $paths['signature'], $message, $display_order, $status, $id);
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO leadership (name, designation, role_title, photo, signature, message, display_order, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'ssssssis', $name, $designation, $role_title, $paths['photo'], $paths['signature'], $message, $display_order, $status);
        }
        if (mysqli_stmt_execute($stmt)) {
            $success_message = ($id > 0 ? 'Message updated.' : 'Leader added.') . ' It shows on the About page' . ($status === 'inactive' ? ' once set to Show' : '') . '. ' . implode(' ', $notes);
            $id = $id > 0 ? $id : (int) mysqli_insert_id($conn);
        } else {
            error_log('Leadership save failed: ' . mysqli_error($conn));
            $error_message = 'The message could not be saved. Please try again.';
        }
    }
    if ($error_message !== '') {
        $_GET['edit'] = $id > 0 ? $id : null;   // keep the form open with what was typed
    }
}

// ---- Delete ----
if (isset($_GET['delete_id'])) {
    $id = (int) $_GET['delete_id'];
    $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT photo, signature FROM leadership WHERE id = $id"));
    if ($row && mysqli_query($conn, "DELETE FROM leadership WHERE id = $id")) {
        deleteLeaderFile($row['photo']);
        deleteLeaderFile($row['signature']);
        $success_message = 'Leader and their photo and signature deleted.';
    } else {
        $error_message = 'The entry could not be deleted.';
    }
}

// ---- Show / hide ----
if (isset($_GET['toggle_status'])) {
    $id = (int) $_GET['toggle_status'];
    mysqli_query($conn, "UPDATE leadership SET status = IF(status = 'active', 'inactive', 'active') WHERE id = $id");
    $success_message = 'Status updated.';
}

$leaders = [];
$result = mysqli_query($conn, "SELECT * FROM leadership ORDER BY display_order ASC, id ASC");
while ($result && ($row = mysqli_fetch_assoc($result))) {
    $leaders[] = $row;
}

$edit = null;
if (!empty($_GET['edit'])) {
    foreach ($leaders as $l) {
        if ((int) $l['id'] === (int) $_GET['edit']) {
            $edit = $l;
        }
    }
}
// After a failed save, show what was typed rather than the stored values
$posted = $error_message !== '' && isset($_POST['save_leader']);
$val = function ($key, $default = '') use ($edit, $posted) {
    if ($posted && isset($_POST[$key])) {
        return htmlspecialchars((string) $_POST[$key]);
    }
    return htmlspecialchars($edit ? (string) ($edit[$key] ?? $default) : $default);
};
$next_order = $leaders ? max(array_map(fn($l) => (int) $l['display_order'], $leaders)) + 1 : 1;
$show_form = $edit || $posted || isset($_GET['add']);

/** First paragraph of a message, cut to about $chars characters. */
function leaderExcerpt($text, $chars = 220) {
    $first = trim((string) preg_split('/\R{2,}/', trim((string) $text))[0]);
    return mb_strlen($first) > $chars ? rtrim(mb_substr($first, 0, $chars)) . '…' : $first;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <title>Leadership Messages - Admin Panel</title>
    <link rel="stylesheet" href="../css/style.css?v=<?php echo assetVersion('css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?php echo assetVersion('AdminCP/assets/admin.css'); ?>">
</head>
<body style="background: var(--bg-light);">
<div class="admin-shell">
<?php $active_page = 'manage_leadership.php'; include 'includes/sidebar.php'; ?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="main-content">
    <div class="container" style="padding: 30px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 15px;">
            <div class="admin-topbar-left">
                <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Open menu" aria-expanded="false" aria-controls="adminSidebar"><i class="fas fa-bars"></i></button>
                <h1 style="color: var(--primary-color); margin:0;"><i class="fas fa-users"></i> Leadership Messages</h1>
            </div>
            <div class="admin-head-actions">
                <?php if (!$edit): ?><a href="?add=1#formCard" class="btn btn-primary" data-opens="#formCard" aria-controls="formCard" aria-expanded="<?php echo $show_form ? 'true' : 'false'; ?>"<?php echo $show_form ? ' hidden' : ''; ?>><i class="fas fa-plus"></i> Add Leader</a><?php endif; ?>
                <a href="../about#leadership" target="_blank" class="btn btn-outline-dark"><i class="fas fa-eye"></i> View on website</a>
            </div>
        </div>

        <p style="color: var(--text-light); margin-bottom: 20px;">Messages from the chairman, principal and other leaders. The full message shows on the <strong>About</strong> page; the <strong>Home</strong> page shows its first paragraph with a "Read the full message" link.</p>

        <?php if ($success_message): ?>
            <div class="alert alert-success"><i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>
        <?php if ($error_message): ?>
            <div class="alert alert-error"><i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <!-- Add / edit: hidden until "Add Leader" or Edit is pressed -->
        <div class="card" style="margin-bottom: 30px;" id="formCard"<?php echo $show_form ? '' : ' hidden'; ?>>
            <h2 style="color: var(--primary-color); margin-bottom: 20px;"><?php echo $edit ? 'Edit: ' . htmlspecialchars($edit['name']) : 'Add a Leader'; ?></h2>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="save_leader" value="1">
                <?php if ($edit): ?><input type="hidden" name="leader_id" value="<?php echo (int) $edit['id']; ?>"><?php endif; ?>

                <div class="ld-section">Person</div>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 0 20px;">
                    <div class="form-group">
                        <label for="ld_name">Name *</label>
                        <input type="text" id="ld_name" name="name" required maxlength="100" value="<?php echo $val('name'); ?>" placeholder="e.g., Qasim Khan">
                    </div>
                    <div class="form-group">
                        <label for="ld_designation">Designation *</label>
                        <input type="text" id="ld_designation" name="designation" required maxlength="100" value="<?php echo $val('designation'); ?>" placeholder="e.g., Chairman, Fusion College of Sciences">
                    </div>
                    <div class="form-group">
                        <label for="ld_role">Heading of the message</label>
                        <input type="text" id="ld_role" name="role_title" maxlength="100" value="<?php echo $val('role_title'); ?>" placeholder="e.g., Chairman's Message">
                    </div>
                </div>

                <div class="ld-section">Photo &amp; signature</div>
                <div class="ld-images">
                    <?php foreach (['photo' => ['Photo', 'fa-user', '600 × 600 px', 'square, face in the middle', 5, 'JPG, PNG or WebP'], 'signature' => ['Signature', 'fa-signature', '600 × 200 px', 'wide; transparent background', 2, 'PNG (transparent) or JPG']] as $field => [$label, $icon, $size, $shape, $mb, $types]): ?>
                    <div class="ld-image-box">
                        <div class="ld-image-preview<?php echo $field === 'signature' ? ' is-signature' : ''; ?>">
                            <?php if ($edit && !empty($edit[$field])): ?>
                                <img src="../<?php echo htmlspecialchars($edit[$field]); ?>?v=<?php echo time(); ?>" alt="Current <?php echo strtolower($label); ?>" id="ld_<?php echo $field; ?>_img">
                            <?php else: ?>
                                <img src="" alt="" id="ld_<?php echo $field; ?>_img" hidden>
                                <span class="ld-image-empty" id="ld_<?php echo $field; ?>_empty"><i class="fas <?php echo $icon; ?>"></i> No <?php echo strtolower($label); ?> yet</span>
                            <?php endif; ?>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label for="ld_<?php echo $field; ?>"><?php echo $edit && !empty($edit[$field]) ? 'Replace ' . strtolower($label) : $label; ?> <small style="font-weight: 500; color: var(--text-light);">(optional)</small></label>
                            <input type="file" id="ld_<?php echo $field; ?>" name="<?php echo $field; ?>" accept="image/jpeg,image/png,image/webp" data-preview="ld_<?php echo $field; ?>_img">
                            <?php echo uploadSizeHint($size, $shape, $mb, $types); ?>
                            <?php if ($edit && !empty($edit[$field])): ?>
                                <label class="remove-image"><input type="checkbox" name="remove_<?php echo $field; ?>" value="1"> <i class="fas fa-trash-alt"></i> Remove this <?php echo strtolower($label); ?></label>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <div class="ld-section">Message</div>
                <div class="form-group">
                    <label for="ld_message">Message *</label>
                    <textarea id="ld_message" name="message" required rows="12" placeholder="Write the message here. Leave an empty line between paragraphs."><?php echo $val('message'); ?></textarea>
                    <div class="ld-message-meta">
                        <span><i class="fas fa-circle-info"></i> Leave an empty line between paragraphs. The <strong>first paragraph</strong> is what the Home page shows.</span>
                        <span id="ld_count"></span>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 0 20px;">
                    <div class="form-group">
                        <label for="ld_order">Display order</label>
                        <input type="number" id="ld_order" name="display_order" min="0" value="<?php echo $val('display_order', (string) $next_order); ?>">
                        <small style="color: var(--text-light);">Lower numbers come first.</small>
                    </div>
                    <div class="form-group">
                        <label for="ld_status">Status</label>
                        <select id="ld_status" name="status">
                            <?php $st = $posted ? ($_POST['status'] ?? 'active') : ($edit['status'] ?? 'active'); ?>
                            <option value="active" <?php echo $st === 'active' ? 'selected' : ''; ?>>Show on website</option>
                            <option value="inactive" <?php echo $st === 'inactive' ? 'selected' : ''; ?>>Hidden</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?php echo $edit ? 'Save changes' : 'Add Leader'; ?></button>
                <a href="manage_leadership.php" class="btn btn-primary" style="background: var(--text-light); margin-left: 10px;"<?php echo $edit ? '' : ' data-closes'; ?>>Cancel</a>
            </form>
        </div>

        <!-- Leaders -->
        <?php if ($leaders): ?>
        <div class="ld-list">
            <?php foreach ($leaders as $l): $words = str_word_count(strip_tags((string) $l['message'])); ?>
            <article class="ld-card<?php echo $l['status'] !== 'active' ? ' is-hidden-leader' : ''; ?>">
                <div class="ld-card-photo">
                    <?php if (!empty($l['photo'])): ?>
                        <img src="../<?php echo htmlspecialchars($l['photo']); ?>" alt="">
                    <?php else: ?>
                        <span><i class="fas fa-user"></i></span>
                    <?php endif; ?>
                </div>
                <div class="ld-card-body">
                    <div class="ld-card-top">
                        <div>
                            <span class="ld-role"><?php echo htmlspecialchars($l['role_title'] ?: 'Leadership Message'); ?></span>
                            <h3><?php echo htmlspecialchars($l['name']); ?></h3>
                            <p class="ld-designation"><?php echo htmlspecialchars($l['designation']); ?></p>
                        </div>
                        <span class="ld-status <?php echo $l['status'] === 'active' ? 'is-on' : 'is-off'; ?>"><?php echo $l['status'] === 'active' ? 'Shown' : 'Hidden'; ?></span>
                    </div>
                    <p class="ld-excerpt">&ldquo;<?php echo htmlspecialchars(leaderExcerpt($l['message'])); ?>&rdquo;</p>
                    <div class="ld-card-meta">
                        <span><i class="fas fa-align-left"></i> <?php echo $words; ?> word<?php echo $words === 1 ? "" : "s"; ?></span>
                        <span><i class="fas fa-sort"></i> Order <?php echo (int) $l['display_order']; ?></span>
                        <span><i class="fas fa-signature"></i> <?php echo !empty($l['signature']) ? 'Signature added' : 'No signature'; ?></span>
                    </div>
                    <div class="ld-card-actions">
                        <a href="?edit=<?php echo (int) $l['id']; ?>#formCard" class="btn btn-primary"><i class="fas fa-pen"></i> Edit</a>
                        <a href="?toggle_status=<?php echo (int) $l['id']; ?>" class="btn btn-outline-dark"><i class="fas <?php echo $l['status'] === 'active' ? 'fa-eye-slash' : 'fa-eye'; ?>"></i> <?php echo $l['status'] === 'active' ? 'Hide' : 'Show'; ?></a>
                        <a href="?delete_id=<?php echo (int) $l['id']; ?>" class="btn btn-primary" style="background: #dc3545;" onclick="return confirm('Delete this message, its photo and signature?')"><i class="fas fa-trash"></i> Delete</a>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="card" style="text-align: center; padding: 40px; color: var(--text-light);">No leadership messages yet. Press <strong>Add Leader</strong> to add the first one.</div>
        <?php endif; ?>
    </div>
</div>
</div>
<script src="assets/admin.js?v=<?php echo assetVersion('AdminCP/assets/admin.js'); ?>"></script>
<script>
// Preview a chosen photo / signature, and count the words of the message
(function () {
    document.querySelectorAll('input[type=file][data-preview]').forEach(input => {
        input.addEventListener('change', () => {
            const img = document.getElementById(input.dataset.preview);
            const empty = document.getElementById(input.dataset.preview.replace('_img', '_empty'));
            if (!img || !input.files || !input.files[0]) return;
            img.src = URL.createObjectURL(input.files[0]);
            img.hidden = false;
            if (empty) empty.hidden = true;
        });
    });
    const text = document.getElementById('ld_message');
    const count = document.getElementById('ld_count');
    if (text && count) {
        const update = () => {
            const words = (text.value.trim().match(/\S+/g) || []).length;
            const paras = text.value.split(/\n\s*\n/).filter(p => p.trim()).length;
            count.textContent = words + ' words · ' + paras + ' paragraph' + (paras === 1 ? '' : 's');
        };
        text.addEventListener('input', update);
        update();
    }
})();
</script>
</body>
</html>
