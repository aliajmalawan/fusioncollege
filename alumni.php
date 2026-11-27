<?php
require_once 'includes/config.php';
require_once 'includes/settings_helper.php';
require_once 'includes/image_helper.php';

// Old links to the forms (alumni#registration, alumni#review) now live on their own page
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Location: alumni-register', true, 303);
    exit;
}

// Every approved alumnus (the college approves registrations in AdminCP > Alumni), newest batch first
$alumni = [];
$alumni_result = mysqli_query($conn, "SELECT DISTINCT id, student_name, current_job, job_department, job_city, course, passing_year, photo, review FROM alumni WHERE status = 'approved' ORDER BY passing_year DESC, student_name ASC");
while ($alumni_result && ($row = mysqli_fetch_assoc($alumni_result))) {
    $alumni[$row['id']] = $row;   // keyed by id: the table can hold doubled rows
}
$alumni = array_values($alumni);
$alumni_courses = array_values(array_unique(array_filter(array_map(fn($a) => trim((string) $a['course']), $alumni))));
sort($alumni_courses);
$alumni_years = array_values(array_unique(array_map(fn($a) => (int) $a['passing_year'], $alumni)));
rsort($alumni_years);

// Approved reviews
$reviews = mysqli_query($conn, "SELECT DISTINCT * FROM alumni_reviews WHERE status = 'approved' ORDER BY created_at DESC LIMIT 6");

$page_title = content('seo_alumni_title');
$meta_description = content('seo_alumni_description');
?>
<?php include 'includes/header.php'; ?>

    <!-- Page Header -->
    <?php renderPageBanner('alumni', true, 'fa-user-graduate'); ?>

    <!-- Alumni directory -->
    <section id="alumni-list">
        <div class="container">
            <div class="section-header reveal">
                <span class="eyebrow"><?php echo htmlspecialchars(content('alumni_list_eyebrow')); ?></span>
                <h2><?php echo htmlspecialchars(content('alumni_list_heading')); ?></h2>
                <?php if (!empty($alumni)): ?>
                <p><?php echo count($alumni) === 1 ? '1 registered alumnus' : count($alumni) . ' registered alumni'; ?> of <?php echo htmlspecialchars(getSiteName()); ?></p>
                <?php endif; ?>
            </div>

            <?php if (!empty($alumni)): ?>
            <?php if (count($alumni) > 6): ?>
            <div class="alumni-filters" role="search">
                <label class="alumni-search">
                    <span class="sr-only">Search alumni by name, job or city</span>
                    <i class="fas fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" id="alumniSearch" placeholder="Search by name, job or city" autocomplete="off">
                </label>
                <?php if (count($alumni_courses) > 1): ?>
                <label>
                    <span class="sr-only">Course</span>
                    <select id="alumniCourse">
                        <option value="">All courses</option>
                        <?php foreach ($alumni_courses as $c): ?><option value="<?php echo htmlspecialchars(strtolower($c)); ?>"><?php echo htmlspecialchars($c); ?></option><?php endforeach; ?>
                    </select>
                </label>
                <?php endif; ?>
                <?php if (count($alumni_years) > 1): ?>
                <label>
                    <span class="sr-only">Batch</span>
                    <select id="alumniYear">
                        <option value="">All batches</option>
                        <?php foreach ($alumni_years as $y): ?><option value="<?php echo $y; ?>">Batch <?php echo $y; ?></option><?php endforeach; ?>
                    </select>
                </label>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <div class="alumni-grid" id="alumniGrid">
                <?php foreach ($alumni as $alum):
                    // the alumnus's own photo, or the default picture set in AdminCP -> Page Content -> Alumni page
                    $alum_photo = !empty($alum['photo']) ? $alum['photo'] : content('alumni_default_photo');
                    $job = trim((string) $alum['current_job']);
                    $dept = trim((string) $alum['job_department']);
                    $city = trim((string) $alum['job_city']);
                    $search = strtolower(implode(' ', [$alum['student_name'], $job, $dept, $city, $alum['course'], $alum['passing_year']]));
                ?>
                <article class="alumni-card reveal" data-search="<?php echo htmlspecialchars($search); ?>" data-course="<?php echo htmlspecialchars(strtolower(trim((string) $alum['course']))); ?>" data-year="<?php echo (int) $alum['passing_year']; ?>">
                    <img src="<?php echo htmlspecialchars(mediaThumb($alum_photo, 240)['src']); ?>" alt="<?php echo htmlspecialchars($alum['student_name']); ?>" loading="lazy" decoding="async" class="alumni-photo" width="112" height="112">
                    <div class="alumni-info">
                    <h3><?php echo htmlspecialchars($alum['student_name']); ?></h3>
                    <p class="alumni-batch"><?php echo htmlspecialchars($alum['course']); ?> &middot; Batch <?php echo (int) $alum['passing_year']; ?></p>
                    <?php if ($job !== '' || $dept !== ''): ?>
                    <p class="alumni-job"><i class="fas fa-briefcase" aria-hidden="true"></i> <?php echo htmlspecialchars(implode(', ', array_filter([$job, $dept]))); ?></p>
                    <?php endif; ?>
                    <?php if ($city !== ''): ?>
                    <p class="alumni-city"><i class="fas fa-location-dot" aria-hidden="true"></i> <?php echo htmlspecialchars($city); ?></p>
                    <?php endif; ?>
                    <?php if (trim((string) $alum['review']) !== ''): ?>
                    <blockquote class="alumni-quote">&ldquo;<?php echo htmlspecialchars(trim($alum['review'])); ?>&rdquo;</blockquote>
                    <?php endif; ?>
                    </div>
                </article>
                <?php endforeach; ?>
            </div>
            <p class="alumni-none" id="alumniNone" hidden>No alumni match your search.</p>
            <?php else: ?>
                <?php renderEmptyState('fa-user-graduate', 'Be the first on our alumni list', 'Studied at ' . getSiteName() . '? Register as an alumnus and your profile will appear here once the college approves it.', 3); ?>
            <?php endif; ?>
        </div>
    </section>

    <?php if ($reviews && mysqli_num_rows($reviews) > 0): ?>
    <!-- Alumni Reviews -->
    <section class="bg-light">
        <div class="container">
            <div class="section-header reveal">
                <span class="eyebrow"><?php echo htmlspecialchars(content('alumni_reviews_eyebrow')); ?></span>
                <h2><?php echo htmlspecialchars(content('alumni_reviews_heading')); ?></h2>
            </div>
            <div class="testimonial-carousel reveal">
                <div class="testimonial-track">
                    <?php while ($review = mysqli_fetch_assoc($reviews)): ?>
                        <div class="testimonial-card">
                            <div class="testimonial-stars">
                                <?php for ($i = 0; $i < $review['rating']; $i++) { echo '<i class="fas fa-star"></i>'; } ?>
                            </div>
                            <p class="testimonial-quote">"<?php echo htmlspecialchars($review['review']); ?>"</p>
                            <div class="testimonial-author">
                                <div class="testimonial-avatar"><i class="fas fa-user-graduate"></i></div>
                                <div>
                                    <strong><?php echo htmlspecialchars($review['name']); ?></strong>
                                    <?php if ($review['passing_year']): ?>
                                        <span>Batch <?php echo htmlspecialchars($review['passing_year']); ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endwhile; ?>
                </div>
                <button type="button" class="testimonial-nav prev" aria-label="Previous review"><i class="fas fa-chevron-left"></i></button>
                <button type="button" class="testimonial-nav next" aria-label="Next review"><i class="fas fa-chevron-right"></i></button>
            </div>
        </div>
    </section>
    <?php endif; ?>

    <!-- Invitation to register -->
    <section class="alumni-cta-section">
        <div class="container">
            <div class="alumni-cta reveal">
                <div>
                    <h2><?php echo htmlspecialchars(content('alumni_cta_heading')); ?></h2>
                    <p><?php echo htmlspecialchars(content('alumni_cta_text')); ?></p>
                </div>
                <div class="alumni-cta-actions">
                    <a href="alumni-register" class="btn btn-secondary"><i class="fas fa-user-plus" aria-hidden="true"></i> Register as Alumni</a>
                    <a href="alumni-register#review" class="btn btn-outline">Write a Review</a>
                </div>
            </div>
        </div>
    </section>

    <?php if (count($alumni) > 6): ?>
    <script>
    // Alumni directory: search box and course / batch filters (all on this page, no reload)
    (function () {
        const cards = [...document.querySelectorAll('#alumniGrid .alumni-card')];
        const search = document.getElementById('alumniSearch');
        const course = document.getElementById('alumniCourse');
        const year = document.getElementById('alumniYear');
        const none = document.getElementById('alumniNone');
        function apply() {
            const q = search.value.trim().toLowerCase();
            let shown = 0;
            cards.forEach(card => {
                const ok = (!q || card.dataset.search.includes(q))
                    && (!course || !course.value || card.dataset.course === course.value)
                    && (!year || !year.value || card.dataset.year === year.value);
                card.hidden = !ok;
                if (ok) { shown++; card.classList.add('is-visible'); }
            });
            none.hidden = shown > 0;
        }
        [search, course, year].forEach(el => el && el.addEventListener('input', apply));
    })();
    </script>
    <?php endif; ?>

    <?php include 'includes/footer.php'; ?>
