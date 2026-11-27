<?php
require_once '../includes/config.php';
require_once __DIR__ . '/includes/admin_guard.php';   // login check, idle timeout, CSRF protection
require_once '../includes/image_helper.php';

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

ensureStudentLifeTables();
$types = studentLifeTypes();
$type = isset($types[$_GET['type'] ?? '']) ? $_GET['type'] : array_key_first($types);
$upload_dir = '../uploads/student-life/';
$message = '';
$is_error = false;

/** Delete one photo's files: the photo, its WebP copy, size copies and thumbnails (only inside uploads/student-life/). */
function deleteStudentLifePhotoFiles($path) {
    $path = (string) $path;
    if (strpos($path, 'uploads/student-life/') !== 0 || strpos($path, '..') !== false) {
        return;
    }
    foreach (imageFamilyPaths($path) as $file) {
        if (is_file('../' . $file)) {
            @unlink('../' . $file);
        }
    }
    foreach (glob('../uploads/student-life/thumbs/' . pathinfo($path, PATHINFO_FILENAME) . '-w*.webp') ?: [] as $thumb) {
        @unlink($thumb);
    }
}

/** Save the photos chosen in the "photos[]" field for a post; returns [saved count, problems]. */
function saveStudentLifePhotos($post_id, $upload_dir) {
    global $conn;
    if (empty($_FILES['photos']['name'][0])) {
        return [0, []];
    }
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    $next = (int) (mysqli_fetch_row(mysqli_query($conn, "SELECT COALESCE(MAX(display_order), 0) FROM student_life_photos WHERE post_id = " . (int) $post_id))[0] ?? 0);
    $saved = 0;
    $problems = [];
    foreach ($_FILES['photos']['name'] as $i => $name) {
        $err = $_FILES['photos']['error'][$i];
        if ($err === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        if ($err !== UPLOAD_ERR_OK || $_FILES['photos']['size'][$i] > 20 * 1024 * 1024) {
            $problems[] = $name . ' (too large or did not finish uploading)';
            continue;
        }
        $tmp = $_FILES['photos']['tmp_name'][$i];
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $problems[] = $name . ' (not a JPG, PNG or WebP photo)';
            continue;
        }
        $file = compressUploadedPhotoAsJpeg($tmp, $upload_dir, 'sl_' . (int) $post_id . '_' . time() . '_' . substr(uniqid(), -6), 1600, 85);
        if (!$file) {
            $problems[] = $name . ' (could not be processed)';
            continue;
        }
        $path = 'uploads/student-life/' . $file;
        mediaThumb($path, 960);
        mediaThumb($path, 300);
        $order = ++$next;
        $stmt = mysqli_prepare($conn, "INSERT INTO student_life_photos (post_id, image_path, display_order) VALUES (?, ?, ?)");
        mysqli_stmt_bind_param($stmt, 'isi', $post_id, $path, $order);
        mysqli_stmt_execute($stmt);
        $saved++;
    }
    return [$saved, $problems];
}

// Delete a whole post with its photos
if (($_GET['action'] ?? '') === 'delete' && isset($_GET['id'])) {
    $id = (int) $_GET['id'];
    $photos = mysqli_query($conn, "SELECT image_path FROM student_life_photos WHERE post_id = $id");
    while ($photos && ($p = mysqli_fetch_assoc($photos))) {
        deleteStudentLifePhotoFiles($p['image_path']);
    }
    mysqli_query($conn, "DELETE FROM student_life_photos WHERE post_id = $id");
    $message = mysqli_query($conn, "DELETE FROM student_life_posts WHERE id = $id") ? 'Post and its photos deleted.' : 'Error deleting the post.';
    $is_error = strpos($message, 'Error') === 0;
}

// Add / edit a post
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $post_id = (int) ($_POST['post_id'] ?? 0);
    $category = isset($types[$_POST['category'] ?? '']) ? $_POST['category'] : $type;
    $title = trim((string) ($_POST['title'] ?? ''));
    $event_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['event_date'] ?? '')) ? $_POST['event_date'] : null;
    $location = trim((string) ($_POST['location'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';

    if ($title === '') {
        $message = 'Error: please give the post a title.';
        $is_error = true;
    } else {
        if ($post_id > 0) {
            $stmt = mysqli_prepare($conn, "UPDATE student_life_posts SET category = ?, title = ?, event_date = ?, location = ?, description = ?, status = ? WHERE id = ?");
            mysqli_stmt_bind_param($stmt, 'ssssssi', $category, $title, $event_date, $location, $description, $status, $post_id);
            $ok = mysqli_stmt_execute($stmt);
        } else {
            $stmt = mysqli_prepare($conn, "INSERT INTO student_life_posts (category, title, event_date, location, description, status) VALUES (?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($stmt, 'ssssss', $category, $title, $event_date, $location, $description, $status);
            $ok = mysqli_stmt_execute($stmt);
            $post_id = $ok ? (int) mysqli_insert_id($conn) : 0;
        }

        if ($ok && $post_id > 0) {
            // Photos ticked "Remove"
            foreach (array_map('intval', (array) ($_POST['remove_photo'] ?? [])) as $photo_id) {
                $row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT image_path FROM student_life_photos WHERE id = $photo_id AND post_id = $post_id"));
                if ($row) {
                    deleteStudentLifePhotoFiles($row['image_path']);
                    mysqli_query($conn, "DELETE FROM student_life_photos WHERE id = $photo_id");
                }
            }
            [$added, $problems] = saveStudentLifePhotos($post_id, $upload_dir);

            // Cover photo: the one chosen, else keep the current one if it still exists, else the first photo
            $cover = (int) ($_POST['cover_photo'] ?? 0);
            $exists = $cover > 0 && mysqli_num_rows(mysqli_query($conn, "SELECT 1 FROM student_life_photos WHERE id = $cover AND post_id = $post_id")) > 0;
            if (!$exists) {
                $current = (int) (mysqli_fetch_row(mysqli_query($conn, "SELECT cover_photo_id FROM student_life_posts WHERE id = $post_id"))[0] ?? 0);
                $still = $current > 0 && mysqli_num_rows(mysqli_query($conn, "SELECT 1 FROM student_life_photos WHERE id = $current AND post_id = $post_id")) > 0;
                $cover = $still ? $current : (int) (mysqli_fetch_row(mysqli_query($conn, "SELECT id FROM student_life_photos WHERE post_id = $post_id ORDER BY display_order, id LIMIT 1"))[0] ?? 0);
            }
            mysqli_query($conn, "UPDATE student_life_posts SET cover_photo_id = " . ($cover > 0 ? $cover : 'NULL') . " WHERE id = $post_id");

            $message = 'Saved. It shows on the ' . $types[$category][0] . ' page' . ($status === 'inactive' ? ' once you set it to Show' : '') . '.'
                . ($added ? " $added photo" . ($added === 1 ? '' : 's') . ' added and compressed.' : '')
                . ($problems ? ' Not saved: ' . implode(', ', $problems) . '.' : '');
            $is_error = false;
            $type = $category;
            $_GET['edit'] = $post_id;   // stay on the post, so more photos or a cover can be chosen
        } else {
            $message = 'Error saving the post.';
            $is_error = true;
        }
    }
}

$edit_post = null;
if (isset($_GET['edit'])) {
    foreach (studentLifePosts($type, 0, true) as $p) {
        if ((int) $p['id'] === (int) $_GET['edit']) {
            $edit_post = $p;
        }
    }
    if (!$edit_post) {   // the post may belong to another tab
        foreach (array_keys($types) as $t) {
            foreach (studentLifePosts($t, 0, true) as $p) {
                if ((int) $p['id'] === (int) $_GET['edit']) {
                    $edit_post = $p;
                    $type = $t;
                }
            }
        }
    }
}
$posts = studentLifePosts($type, 0, true);
$counts = [];
foreach (array_keys($types) as $t) {
    $counts[$t] = (int) (mysqli_fetch_row(mysqli_query($conn, "SELECT COUNT(*) FROM student_life_posts WHERE category = '" . mysqli_real_escape_string($conn, $t) . "'"))[0] ?? 0);
}
$form_category = $edit_post['category'] ?? $type;
// The form starts hidden: open when editing, after a failed save, or with ?add=1
$show_form = $edit_post || $is_error || isset($_GET['add']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <title>Student Life - Admin Panel</title>
    <link rel="stylesheet" href="../css/style.css?v=<?php echo assetVersion('css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?php echo assetVersion('AdminCP/assets/admin.css'); ?>">
</head>
<body style="background: var(--bg-light);">
<div class="admin-shell">
<?php $active_page = 'manage_student_life.php'; include 'includes/sidebar.php'; ?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="main-content">
    <div class="container" style="padding: 30px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 15px;">
            <div class="admin-topbar-left">
                <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Open menu" aria-expanded="false" aria-controls="adminSidebar"><i class="fas fa-bars"></i></button>
                <h1 style="color: var(--primary-color); margin:0;"><i class="fas fa-person-hiking"></i> Student Life</h1>
            </div>
            <div class="admin-head-actions">
                <?php if (!$edit_post): ?><a href="?type=<?php echo $type; ?>&amp;add=1#formCard" class="btn btn-primary" data-opens="#formCard" aria-controls="formCard" aria-expanded="<?php echo $show_form ? 'true' : 'false'; ?>"<?php echo $show_form ? ' hidden' : ''; ?>><i class="fas fa-plus"></i> Add <?php echo htmlspecialchars(rtrim($types[$type][0], 's')); ?></a><?php endif; ?>
                <a href="../<?php echo $type; ?>" target="_blank" class="btn btn-outline-dark"><i class="fas fa-eye"></i> View <?php echo htmlspecialchars($types[$type][0]); ?> page</a>
            </div>
        </div>

        <p style="color: var(--text-light); margin-bottom: 20px;">Trips, functions and daily events with their photos, shown on the pages under <strong>Student Life</strong> in the website menu. Photos are compressed automatically. Page headings and banners are edited in Page Content.</p>

        <?php if ($message): ?>
            <div class="alert <?php echo $is_error ? 'alert-error' : 'alert-success'; ?>"><?php echo htmlspecialchars($message); ?></div>
        <?php endif; ?>

        <div class="sl-tabs" role="tablist">
            <?php foreach ($types as $key => [$label, $icon]): ?>
            <a href="?type=<?php echo $key; ?>" class="<?php echo $key === $type ? 'is-active' : ''; ?>"><i class="fas <?php echo $icon; ?>"></i> <?php echo htmlspecialchars($label); ?> <span><?php echo $counts[$key]; ?></span></a>
            <?php endforeach; ?>
        </div>

        <!-- Add / edit -->
        <div class="card" style="margin-bottom: 30px;" id="formCard"<?php echo $show_form ? '' : ' hidden'; ?>>
            <h2 style="color: var(--primary-color); margin-bottom: 20px;"><?php echo $edit_post ? 'Edit: ' . htmlspecialchars($edit_post['title']) : 'Add to ' . htmlspecialchars($types[$type][0]); ?></h2>
            <form method="POST" enctype="multipart/form-data" action="?type=<?php echo $type; ?>">
                <?php if ($edit_post): ?><input type="hidden" name="post_id" value="<?php echo (int) $edit_post['id']; ?>"><?php endif; ?>

                <div class="form-group">
                    <label>Page *</label>
                    <div class="fee-cat-choice">
                        <?php foreach ($types as $key => [$label, $icon]): ?>
                        <label class="fee-cat-option">
                            <input type="radio" name="category" value="<?php echo $key; ?>" <?php echo $form_category === $key ? 'checked' : ''; ?>>
                            <span><i class="fas <?php echo $icon; ?>"></i> <?php echo htmlspecialchars($label); ?></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label for="sl_title">Title *</label>
                    <input type="text" id="sl_title" name="title" required maxlength="200" value="<?php echo htmlspecialchars($edit_post['title'] ?? ''); ?>" placeholder="e.g., Study tour to Lahore Museum">
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 20px;">
                    <div class="form-group">
                        <label for="sl_date">Date</label>
                        <input type="date" id="sl_date" name="event_date" value="<?php echo htmlspecialchars($edit_post['event_date'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="sl_location">Place (optional)</label>
                        <input type="text" id="sl_location" name="location" maxlength="150" value="<?php echo htmlspecialchars($edit_post['location'] ?? ''); ?>" placeholder="e.g., Lahore">
                    </div>
                    <div class="form-group">
                        <label for="sl_status">Status</label>
                        <select id="sl_status" name="status">
                            <option value="active" <?php echo ($edit_post['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Show on website</option>
                            <option value="inactive" <?php echo ($edit_post['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Hidden</option>
                        </select>
                    </div>
                </div>

                <div class="form-group">
                    <label for="sl_description">Description</label>
                    <textarea id="sl_description" name="description" rows="5" placeholder="A few lines about the day: where the students went, what they did, who joined them..."><?php echo htmlspecialchars($edit_post['description'] ?? ''); ?></textarea>
                </div>

                <?php if ($edit_post && !empty($edit_post['photos'])): ?>
                <div class="form-group">
                    <label>Photos of this post <small style="font-weight: 500; color: var(--text-light);">(choose the cover; tick Remove to delete a photo)</small></label>
                    <div class="sl-admin-photos">
                        <?php foreach ($edit_post['photos'] as $photo): $is_cover = (int) $photo['id'] === (int) $edit_post['cover_photo_id']; ?>
                        <div class="sl-admin-photo<?php echo $is_cover ? ' is-cover' : ''; ?>">
                            <img src="../<?php echo htmlspecialchars(mediaThumb($photo['image_path'], 300)['src']); ?>" alt="" loading="lazy">
                            <label><input type="radio" name="cover_photo" value="<?php echo (int) $photo['id']; ?>" <?php echo $is_cover ? 'checked' : ''; ?>> Cover</label>
                            <label class="is-remove"><input type="checkbox" name="remove_photo[]" value="<?php echo (int) $photo['id']; ?>"> Remove</label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="sl_photos"><?php echo $edit_post ? 'Add more photos' : 'Photos'; ?></label>
                    <input type="file" id="sl_photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple>
                    <?php echo uploadSizeHint('1600 × 1200 px', 'landscape; the first photo becomes the cover', 20, 'JPG, PNG or WebP, several at once, each photo'); ?>
                </div>

                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?php echo $edit_post ? 'Save changes' : 'Add post'; ?></button>
                <a href="?type=<?php echo $type; ?>" class="btn btn-outline-dark" style="margin-left: 10px;"<?php echo $edit_post ? '' : ' data-closes'; ?>><?php echo $edit_post ? 'Done' : 'Cancel'; ?></a>
            </form>
        </div>

        <!-- Posts of this tab -->
        <div class="card" style="overflow-x: auto;">
            <h2 style="color: var(--primary-color); margin-bottom: 20px;"><i class="fas <?php echo $types[$type][1]; ?>"></i> <?php echo htmlspecialchars($types[$type][0]); ?> <span style="color: var(--text-light); font-size: 15px;">(<?php echo count($posts); ?>)</span></h2>
            <?php if ($posts): ?>
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: var(--primary-color); color: white;">
                        <th style="padding: 12px; text-align: left;">Cover</th>
                        <th style="padding: 12px; text-align: left;">Title</th>
                        <th style="padding: 12px; text-align: left;">Date</th>
                        <th style="padding: 12px; text-align: left;">Photos</th>
                        <th style="padding: 12px; text-align: left;">Status</th>
                        <th style="padding: 12px; text-align: left;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($posts as $p): ?>
                    <tr style="border-bottom: 1px solid #e0e0e0;">
                        <td style="padding: 10px 12px;">
                            <?php if (!empty($p['photos'])): ?>
                                <img src="../<?php echo htmlspecialchars(mediaThumb($p['photos'][0]['image_path'], 300)['src']); ?>" alt="" width="96" height="64" style="width: 96px; height: 64px; object-fit: cover; border-radius: 6px; display: block;">
                            <?php else: ?>
                                <span style="display: inline-flex; width: 96px; height: 64px; align-items: center; justify-content: center; border-radius: 6px; background: #E8EFFB; color: #0B1F4D;"><i class="fas fa-image"></i></span>
                            <?php endif; ?>
                        </td>
                        <td style="padding: 12px;"><strong><?php echo htmlspecialchars($p['title']); ?></strong><?php if ($p['location']): ?><br><span style="color: var(--text-light); font-size: 13px;"><?php echo htmlspecialchars($p['location']); ?></span><?php endif; ?></td>
                        <td style="padding: 12px; white-space: nowrap;"><?php echo $p['event_date'] ? date('d M Y', strtotime($p['event_date'])) : '&ndash;'; ?></td>
                        <td style="padding: 12px;"><?php echo count($p['photos']); ?></td>
                        <td style="padding: 12px;"><span style="background: <?php echo $p['status'] === 'active' ? '#28a745' : '#64748B'; ?>; color: white; padding: 4px 10px; border-radius: 20px; font-size: 11px;"><?php echo $p['status'] === 'active' ? 'Shown' : 'Hidden'; ?></span></td>
                        <td style="padding: 12px; white-space: nowrap;">
                            <a href="?type=<?php echo $type; ?>&edit=<?php echo (int) $p['id']; ?>#formCard" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; margin-right: 5px;">Edit</a>
                            <a href="?type=<?php echo $type; ?>&action=delete&id=<?php echo (int) $p['id']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; background: #dc3545;" onclick="return confirm('Delete this post and all its photos?')">Delete</a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
                <p style="text-align: center; padding: 30px; color: var(--text-light);">Nothing here yet. Press <strong>Add</strong> at the top to add the first one.</p>
            <?php endif; ?>
        </div>
    </div>
    </div>
</div>
<script src="assets/admin.js?v=<?php echo assetVersion('AdminCP/assets/admin.js'); ?>"></script>
</body>
</html>
