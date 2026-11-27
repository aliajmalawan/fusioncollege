<?php
require_once '../includes/config.php';
require_once __DIR__ . '/includes/admin_guard.php';   // login check, idle timeout, CSRF protection

if (!isset($_SESSION['admin_logged_in'])) {
    header('Location: login.php');
    exit;
}

$message = '';

// Adds the fee / scholarship `category` column the first time (and files existing rows)
feeItemsByCategory(true);
$categories = ['fee' => 'Fee', 'scholarship' => 'Scholarship'];

if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = intval($_GET['id']);
    if (mysqli_query($conn, "DELETE FROM fee_items WHERE id = $id")) {
        $message = "Item deleted.";
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $icon = mysqli_real_escape_string($conn, trim($_POST['icon']));
    $label = mysqli_real_escape_string($conn, $_POST['label']);
    $amount = mysqli_real_escape_string($conn, $_POST['amount']);
    $display_order = intval($_POST['display_order']);
    $status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
    $category = isset($categories[$_POST['category'] ?? '']) ? $_POST['category'] : 'fee';

    if (isset($_POST['fee_id']) && !empty($_POST['fee_id'])) {
        $id = intval($_POST['fee_id']);
        $query = "UPDATE fee_items SET category='$category', icon='$icon', label='$label', amount='$amount', display_order=$display_order, status='$status' WHERE id=$id";
    } else {
        $query = "INSERT INTO fee_items (category, icon, label, amount, display_order, status) VALUES ('$category', '$icon', '$label', '$amount', $display_order, '$status')";
    }

    $message = mysqli_query($conn, $query) ? $categories[$category] . " saved. It shows on the Fee & Scholarships page." : "Error saving the item.";
}

$edit_item = null;
if (isset($_GET['edit'])) {
    $edit_id = intval($_GET['edit']);
    $result = mysqli_query($conn, "SELECT * FROM fee_items WHERE id = $edit_id");
    $edit_item = mysqli_fetch_assoc($result);
}

// All rows (active and inactive), split into fees and scholarships
$fee_groups = feeItemsByCategory(true);
$new_category = isset($categories[$_GET['category'] ?? '']) ? $_GET['category'] : 'fee';
// The form starts hidden: open when editing, after a failed save, or from an Add link (?add=1)
$show_form = $edit_item || strpos($message, 'Error') === 0 || isset($_GET['add']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <title>Fee &amp; Scholarships - Admin Panel</title>
    <link rel="stylesheet" href="../css/style.css?v=<?php echo assetVersion('css/style.css'); ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="assets/admin.css?v=<?php echo assetVersion('AdminCP/assets/admin.css'); ?>">
</head>
<body style="background: var(--bg-light);">
<div class="admin-shell">
<?php $active_page = 'manage_fee_items.php'; include 'includes/sidebar.php'; ?>
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
<div class="main-content">
    <div class="container" style="padding: 30px 20px;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; gap: 15px;">
            <div class="admin-topbar-left">
                <button type="button" class="sidebar-toggle" id="sidebarToggle" aria-label="Open menu" aria-expanded="false" aria-controls="adminSidebar"><i class="fas fa-bars"></i></button>
                <h1 style="color: var(--primary-color); margin:0;"><i class="fas fa-money-bill-wave"></i> Fee &amp; Scholarships</h1>
            </div>
            <div class="admin-head-actions">
                <?php if (!$edit_item): ?><a href="?add=1#formCard" class="btn btn-primary" data-opens="#formCard" aria-controls="formCard" aria-expanded="<?php echo $show_form ? 'true' : 'false'; ?>"<?php echo $show_form ? ' hidden' : ''; ?>><i class="fas fa-plus"></i> Add Fee or Scholarship</a><?php endif; ?>
                <a href="../fee-scholarships" target="_blank" class="btn btn-outline-dark"><i class="fas fa-eye"></i> View on website</a>
            </div>
        </div>

        <?php if ($message): ?>
            <div style="background: <?php echo strpos($message, 'Error') !== false ? '#f8d7da' : '#d4edda'; ?>; color: <?php echo strpos($message, 'Error') !== false ? '#721c24' : '#155724'; ?>; padding: 15px; border-radius: 8px; margin-bottom: 20px;">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <p style="color: var(--text-light); margin-bottom: 20px;">Everything on the <strong>Fee &amp; Scholarships</strong> page (Admissions &rsaquo; Fee &amp; Scholarships in the menu). Choose <strong>Fee</strong> for charges and monthly fees, <strong>Scholarship</strong> for scholarships and concessions. Headings and the notes under each list are edited in Page Content &rsaquo; Fee &amp; Scholarships page.</p>

        <div class="card" style="margin-bottom: 30px;" id="formCard"<?php echo $show_form ? '' : ' hidden'; ?>>
            <h2 style="color: var(--primary-color); margin-bottom: 20px;"><?php echo $edit_item ? 'Edit ' . $categories[$edit_item['category'] ?? 'fee'] : 'Add a Fee or Scholarship'; ?></h2>
            <form method="POST">
                <?php if ($edit_item): ?>
                    <input type="hidden" name="fee_id" value="<?php echo $edit_item['id']; ?>">
                <?php endif; ?>

                <?php $form_category = $edit_item ? ($edit_item['category'] ?? 'fee') : $new_category; ?>
                <div class="form-group">
                    <label>Category *</label>
                    <div class="fee-cat-choice">
                        <?php foreach ($categories as $key => $name): ?>
                        <label class="fee-cat-option">
                            <input type="radio" name="category" value="<?php echo $key; ?>" <?php echo $form_category === $key ? 'checked' : ''; ?>>
                            <span><i class="fas <?php echo $key === 'fee' ? 'fa-money-bill-wave' : 'fa-award'; ?>"></i> <?php echo $name; ?><small><?php echo $key === 'fee' ? 'Charges and monthly fees' : 'Scholarships and concessions'; ?></small></span>
                        </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label>Label *</label>
                        <input type="text" name="label" required value="<?php echo $edit_item ? htmlspecialchars($edit_item['label']) : ''; ?>" placeholder="e.g., Monthly fee or Scholarship test, top 1-5">
                    </div>
                    <div class="form-group">
                        <label>Amount / benefit *</label>
                        <input type="text" name="amount" required value="<?php echo $edit_item ? htmlspecialchars($edit_item['amount']) : ''; ?>" placeholder="e.g., Rs. 8,000 or Free, no annual charges">
                    </div>
                </div>

                <div class="form-group">
                    <label>Icon</label>
                    <div class="icon-picker">
                        <span class="icon-picker-preview"><i class="fas <?php echo htmlspecialchars(preg_replace('/^fa[sb] /', '', ($edit_item && $edit_item['icon'] !== '' ? $edit_item['icon'] : 'fa-money-bill-wave')) ?: 'fa-star'); ?>" aria-hidden="true"></i></span>
                        <select name="icon" onchange="this.previousElementSibling.firstElementChild.className = 'fas ' + this.value.replace(/^fa[sb] /, '')"><?php echo iconOptions(($edit_item && $edit_item['icon'] !== '' ? $edit_item['icon'] : 'fa-money-bill-wave'), ''); ?></select>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px;">
                    <div class="form-group">
                        <label>Display Order</label>
                        <input type="number" name="display_order" value="<?php echo $edit_item ? intval($edit_item['display_order']) : 0; ?>">
                    </div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            <option value="active" <?php echo (!$edit_item || $edit_item['status'] == 'active') ? 'selected' : ''; ?>>Active</option>
                            <option value="inactive" <?php echo ($edit_item && $edit_item['status'] == 'inactive') ? 'selected' : ''; ?>>Inactive</option>
                        </select>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?php echo $edit_item ? 'Update' : 'Add'; ?></button>
                <a href="manage_fee_items.php" class="btn btn-primary" style="background: var(--text-light); margin-left: 10px;"<?php echo $edit_item ? '' : ' data-closes'; ?>>Cancel</a>
            </form>
        </div>

        <?php foreach ($categories as $key => $name): $rows = $fee_groups[$key]; ?>
        <div class="card" style="margin-bottom: 30px; overflow-x: auto;">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 20px;">
                <h2 style="color: var(--primary-color); margin: 0;"><i class="fas <?php echo $key === 'fee' ? 'fa-money-bill-wave' : 'fa-award'; ?>"></i> <?php echo $key === 'fee' ? 'Fees' : 'Scholarships'; ?> <span style="color: var(--text-light); font-size: 15px; font-weight: 600;">(<?php echo count($rows); ?>)</span></h2>
                <a href="?category=<?php echo $key; ?>&amp;add=1#formCard" class="btn btn-outline-dark" style="padding: 8px 14px; font-size: 13px;"><i class="fas fa-plus"></i> Add <?php echo strtolower($name); ?></a>
            </div>
            <?php if (!empty($rows)): ?>
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--primary-color); color: white;">
                            <th style="padding: 12px; text-align: left;">Order</th>
                            <th style="padding: 12px; text-align: left;">Icon</th>
                            <th style="padding: 12px; text-align: left;">Label</th>
                            <th style="padding: 12px; text-align: left;"><?php echo $key === 'fee' ? 'Amount' : 'Benefit'; ?></th>
                            <th style="padding: 12px; text-align: left;">Status</th>
                            <th style="padding: 12px; text-align: left;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $item): ?>
                            <tr style="border-bottom: 1px solid #e0e0e0;">
                                <td style="padding: 12px;"><?php echo intval($item['display_order']); ?></td>
                                <td style="padding: 12px;"><i class="fas <?php echo htmlspecialchars($item['icon']); ?>" style="color: var(--primary-color);"></i></td>
                                <td style="padding: 12px;"><strong><?php echo htmlspecialchars($item['label']); ?></strong></td>
                                <td style="padding: 12px;"><?php echo htmlspecialchars($item['amount']); ?></td>
                                <td style="padding: 12px;"><span style="background: <?php echo $item['status'] == 'active' ? '#28a745' : '#dc3545'; ?>; color: white; padding: 4px 10px; border-radius: 20px; font-size: 11px;"><?php echo ucfirst($item['status']); ?></span></td>
                                <td style="padding: 12px; white-space: nowrap;">
                                    <a href="?edit=<?php echo (int) $item['id']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; margin-right: 5px;">Edit</a>
                                    <a href="?action=delete&id=<?php echo (int) $item['id']; ?>" class="btn btn-primary" style="padding: 5px 10px; font-size: 12px; background: #dc3545;" onclick="return confirm('Delete this item?')">Delete</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p style="text-align: center; padding: 24px; color: var(--text-light);">No <?php echo $key === 'fee' ? 'fees' : 'scholarships'; ?> yet.</p>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    </div>
</div>
<script src="assets/admin.js?v=<?php echo assetVersion('AdminCP/assets/admin.js'); ?>"></script>
</body>
</html>
