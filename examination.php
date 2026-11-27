<?php
require_once 'includes/config.php';
require_once 'includes/settings_helper.php';

// Fetch active datesheets
$datesheets = mysqli_query($conn, "SELECT DISTINCT * FROM exam_datesheets WHERE status = 'active' ORDER BY exam_year DESC");

// Fetch active board results
ensureBoardResultFiles();   // results may be a photo, a PDF or both

/** One result card: the poster photo (opens the PDF when there is one, else the full photo), or a PDF tile. */
function renderBoardResultCard(array $result) {
    $files = boardResultFiles($result);
    $title = htmlspecialchars($result['title']);
    $open = $files['pdf'] !== '' ? $files['pdf'] : $files['image'];
    echo '<article class="card result-card">';
    if ($files['image'] !== '') {
        $thumb = mediaThumb($files['image'], 640);
        echo '<a class="result-media" href="' . htmlspecialchars($open) . '" target="_blank" rel="noopener" aria-label="Open ' . $title . '">'
            . '<img src="' . htmlspecialchars($thumb['src']) . '" alt="' . $title . '" loading="lazy" decoding="async">'
            . ($files['pdf'] !== '' ? '<span class="result-pdf-badge"><i class="fas fa-file-pdf" aria-hidden="true"></i> PDF</span>' : '')
            . '</a>';
    } elseif ($files['pdf'] !== '') {
        echo '<a class="result-media result-pdf-tile" href="' . htmlspecialchars($files['pdf']) . '" target="_blank" rel="noopener" aria-label="Open the PDF: ' . $title . '">'
            . '<i class="fas fa-file-pdf" aria-hidden="true"></i><span>PDF result</span></a>';
    }
    echo '<h4>' . $title . '</h4>';
    echo '<p class="result-year">Year: ' . (int) $result['year'] . '</p>';
    if ($files['pdf'] !== '') {
        echo '<div class="result-actions">'
            . '<a class="btn btn-primary" href="' . htmlspecialchars($files['pdf']) . '" target="_blank" rel="noopener"><i class="fas fa-eye" aria-hidden="true"></i> View PDF</a>'
            . '<a class="btn btn-outline-dark" href="' . htmlspecialchars($files['pdf']) . '" download><i class="fas fa-download" aria-hidden="true"></i> Download</a>'
            . '</div>';
    }
    echo '</article>';
}
$matric_results = mysqli_query($conn, "SELECT DISTINCT * FROM board_results WHERE status = 'active' AND board_type = 'Matric' ORDER BY year DESC, display_order ASC");
$inter_results = mysqli_query($conn, "SELECT DISTINCT * FROM board_results WHERE status = 'active' AND board_type = 'Intermediate' ORDER BY year DESC, display_order ASC");

$page_title = content('seo_examination_title');
$meta_description = content('seo_examination_description');
?>
<?php include 'includes/header.php'; ?>

    <!-- Page Header -->
    <?php renderPageBanner('examination', true, 'fa-file-alt'); ?>

    <!-- Datesheets Section -->
    <section>
        <div class="container">
            <div class="section-header reveal">
                <span class="eyebrow"><?php echo htmlspecialchars(content('exam_datesheet_eyebrow')); ?></span>
                <h2><?php echo htmlspecialchars(content('exam_datesheet_heading')); ?></h2>
            </div>

            <?php
            if ($datesheets && mysqli_num_rows($datesheets) > 0) {
                while ($datesheet = mysqli_fetch_assoc($datesheets)) {
                    echo '<div class="card" style="margin-bottom: 40px;">';
                    echo '<h3 style="color: var(--primary-color); margin-bottom: 20px; text-align: center;">' . htmlspecialchars($datesheet['exam_name']) . '</h3>';

                    // Fetch details
                    $details = mysqli_query($conn, "SELECT DISTINCT * FROM datesheet_details WHERE datesheet_id = {$datesheet['id']} ORDER BY exam_date ASC, class ASC");

                    if ($details && mysqli_num_rows($details) > 0) {
                        // Group by date
                        $dates = [];
                        while ($detail = mysqli_fetch_assoc($details)) {
                            $dates[$detail['exam_date']][] = $detail;
                        }

                        echo '<div style="overflow-x: auto;">';
                        echo '<table style="width: 100%; border-collapse: collapse;">';
                        echo '<thead><tr style="background: var(--primary-color); color: white;">';

                        // Get unique dates
                        $date_keys = array_keys($dates);
                        echo '<th style="padding: 15px; text-align: left; vertical-align: top;">Class</th>';
                        foreach ($date_keys as $date) {
                            $day = $dates[$date][0]['day_name'];
                            echo '<th style="padding: 15px; text-align: center;">' . date('d.m.Y', strtotime($date)) . '<br><small>' . $day . '</small></th>';
                        }

                        echo '</tr></thead><tbody>';

                        // Get unique classes
                        $classes = [];
                        foreach ($dates as $date => $entries) {
                            foreach ($entries as $entry) {
                                $classes[$entry['class']][$date] = $entry['subject'];
                            }
                        }

                        foreach ($classes as $class => $subjects_by_date) {
                            echo '<tr style="border-bottom: 1px solid var(--border-color);">';
                            echo '<td style="padding: 15px; font-weight: bold; background: var(--bg-light);">' . htmlspecialchars($class) . '</td>';
                            foreach ($date_keys as $date) {
                                echo '<td style="padding: 15px; text-align: center;">';
                                echo isset($subjects_by_date[$date]) ? htmlspecialchars($subjects_by_date[$date]) : '-';
                                echo '</td>';
                            }
                            echo '</tr>';
                        }

                        echo '</tbody></table></div>';
                    } else {
                        echo '<p style="text-align: center; color: var(--text-light);">Schedule not available yet</p>';
                    }

                    echo '</div>';
                }
            } else {
                renderEmptyState('fa-calendar-alt', 'No datesheets yet', 'Exam schedules will appear here as soon as they are announced.');
            }
            ?>
        </div>
    </section>

    <!-- Board Results Section -->
    <section class="bg-light">
        <div class="container">
            <div class="section-header reveal">
                <span class="eyebrow"><?php echo htmlspecialchars(content('exam_results_eyebrow')); ?></span>
                <h2><?php echo htmlspecialchars(content('exam_results_heading')); ?></h2>
            </div>

            <!-- Intermediate Results -->
            <div style="margin-bottom: 50px;">
                <h3 style="color: var(--primary-color); margin-bottom: 25px; border-left: 5px solid var(--primary-color); padding-left: 15px;">Intermediate Results</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 30px;">
                    <?php
                    if ($inter_results && mysqli_num_rows($inter_results) > 0) {
                        while ($result = mysqli_fetch_assoc($inter_results)) {
                            renderBoardResultCard($result);
                        }
                    } else {
                        echo '<div style="grid-column: 1 / -1;">'; renderEmptyState('fa-trophy', 'No Intermediate results yet', 'Results will be posted here once the board announces them.'); echo '</div>';
                    }
                    ?>
                </div>
            </div>

            <!-- Matric Results: a college rarely posts these, so the block only appears once some exist -->
            <?php if ($matric_results && mysqli_num_rows($matric_results) > 0): ?>
            <div>
                <h3 style="color: var(--primary-color); margin-bottom: 25px; border-left: 5px solid var(--primary-color); padding-left: 15px;">Matric Results</h3>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr)); gap: 30px;">
                    <?php
                    while ($result = mysqli_fetch_assoc($matric_results)) {
                        renderBoardResultCard($result);
                    }
                    ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </section>

    <?php include 'includes/footer.php'; ?>
