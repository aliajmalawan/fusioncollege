<?php
require_once 'includes/config.php';

// Rows from AdminCP > Fee & Scholarships, split into fees and scholarships
$fee_groups = feeItemsByCategory();
$fees = $fee_groups['fee'];
$scholarships = $fee_groups['scholarship'];

$page_title = content('seo_fees_title');
$meta_description = content('seo_fees_description');
?>
<?php include 'includes/header.php'; ?>

<!-- Page Header -->
<?php renderPageBanner('fees', false, 'fa-money-bill-wave'); ?>

<?php if (empty($fees) && empty($scholarships)): ?>
<section>
    <div class="container">
        <?php renderEmptyState('fa-money-bill-wave', 'Fee details coming soon', 'Please contact the admissions office for the current fee structure and scholarships.', 2); ?>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($fees) && !empty($scholarships)): ?>
<!-- Jump links -->
<div class="fees-jump">
    <div class="container">
        <a href="#fees"><i class="fas fa-money-bill-wave" aria-hidden="true"></i> Fee Structure</a>
        <a href="#scholarships"><i class="fas fa-award" aria-hidden="true"></i> Scholarships</a>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($fees)): ?>
<!-- Fee structure -->
<section id="fees">
    <div class="container">
        <div class="section-header reveal">
            <span class="eyebrow"><?php echo htmlspecialchars(content('adm_fee_eyebrow')); ?></span>
            <h2><?php echo htmlspecialchars(content('adm_fee_heading')); ?></h2>
            <p><?php echo htmlspecialchars(content('adm_fee_subtitle')); ?></p>
        </div>

        <div class="card fee-card fee-table reveal">
            <ul>
                <?php foreach ($fees as $row): ?>
                <li>
                    <span class="fee-label">
                        <span class="fee-icon"><i class="fas <?php echo htmlspecialchars($row['icon'] ?: 'fa-money-bill-wave'); ?>" aria-hidden="true"></i></span>
                        <?php echo htmlspecialchars($row['label']); ?>
                    </span>
                    <span class="fee-amount"><?php echo htmlspecialchars($row['amount']); ?></span>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php if (trim(content('adm_fee_note')) !== ''): ?>
            <div class="fee-note"><i class="fas fa-circle-info" aria-hidden="true"></i><p><?php echo nl2br(htmlspecialchars(content('adm_fee_note'))); ?></p></div>
            <?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<?php if (!empty($scholarships)): ?>
<!-- Scholarships -->
<section class="bg-light" id="scholarships">
    <div class="container">
        <div class="section-header reveal">
            <span class="eyebrow"><?php echo htmlspecialchars(content('fees_scholarship_eyebrow')); ?></span>
            <h2><?php echo htmlspecialchars(content('fees_scholarship_heading')); ?></h2>
            <p><?php echo htmlspecialchars(content('fees_scholarship_subtitle')); ?></p>
        </div>

        <div class="scholarship-grid">
            <?php foreach ($scholarships as $row): ?>
            <article class="scholarship-card reveal">
                <span class="scholarship-icon"><i class="fas <?php echo htmlspecialchars($row['icon'] ?: 'fa-award'); ?>" aria-hidden="true"></i></span>
                <h3><?php echo htmlspecialchars($row['label']); ?></h3>
                <p class="scholarship-benefit"><?php echo htmlspecialchars($row['amount']); ?></p>
            </article>
            <?php endforeach; ?>
        </div>

        <?php if (trim(content('fees_scholarship_note')) !== ''): ?>
        <div class="scholarship-rules reveal">
            <h3><i class="fas fa-clipboard-check" aria-hidden="true"></i> Scholarship rules</h3>
            <p><?php echo nl2br(htmlspecialchars(content('fees_scholarship_note'))); ?></p>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<!-- Apply / contact -->
<section>
    <div class="container">
        <div class="cta-banner reveal">
            <h2><?php echo htmlspecialchars(content('fees_cta_heading')); ?></h2>
            <p><?php echo htmlspecialchars(content('fees_cta_text')); ?></p>
            <div class="btn-group" style="justify-content: center;">
                <a href="admission" class="btn btn-secondary"><i class="fas fa-file-signature" aria-hidden="true"></i> Apply for Admission</a>
                <?php $fees_phone = trim(explode(',', getSitePhone())[0]); ?>
                <?php if ($fees_phone !== ''): ?>
                <a href="tel:<?php echo htmlspecialchars(str_replace([' ', '-'], '', $fees_phone)); ?>" class="btn btn-outline"><i class="fas fa-phone" aria-hidden="true"></i> Call Admissions</a>
                <?php else: ?>
                <a href="contact" class="btn btn-outline">Contact Us</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<?php include 'includes/footer.php'; ?>
