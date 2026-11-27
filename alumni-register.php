<?php
require_once 'includes/config.php';
require_once 'includes/settings_helper.php';
require_once 'includes/image_helper.php';

$message = formFlash();   // set after a successful submission, see formDone()
$error = '';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && (isset($_POST['submit_alumni']) || isset($_POST['submit_review']))) {
    $form_problem = formGuardError();
    if ($form_problem === '' && isset($_POST['submit_alumni'])) {
        $form_problem = formValidate([
            'student_name' => ['Student name', 'required'],
            'father_name' => ['Father name', 'required'],
            'course' => ['Course passed', 'required'],
            'passing_year' => ['passing year', 'required', 'year'],
            'mobile_number' => ['mobile number', 'required', 'phone'],
            'whatsapp_number' => ['WhatsApp number', 'phone'],
            'review' => ['Your review / feedback', 'required'],
        ]);
    } elseif ($form_problem === '') {
        $form_problem = formValidate([
            'name' => ['Your name', 'required'],
            'passing_year' => ['passing year', 'year'],
            'review' => ['Your review', 'required'],
        ]);
        if ($form_problem === '' && (intval($_POST['rating'] ?? 0) < 1 || intval($_POST['rating'] ?? 0) > 5)) {
            $form_problem = 'Please choose a rating from 1 to 5 stars.';
        }
    }
    if ($form_problem !== '') {
        $error = $form_problem;
        unset($_POST['submit_alumni'], $_POST['submit_review']);   // nothing below runs
    }
}

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_alumni'])) {
    $student_name = mysqli_real_escape_string($conn, $_POST['student_name']);
    $father_name = mysqli_real_escape_string($conn, $_POST['father_name']);
    $current_job = mysqli_real_escape_string($conn, $_POST['current_job']);
    $job_department = mysqli_real_escape_string($conn, $_POST['job_department']);
    $job_city = mysqli_real_escape_string($conn, $_POST['job_city']);
    $course = mysqli_real_escape_string($conn, $_POST['course']);
    $passing_year = intval($_POST['passing_year']);
    $mobile_number = mysqli_real_escape_string($conn, $_POST['mobile_number']);
    $whatsapp_number = mysqli_real_escape_string($conn, $_POST['whatsapp_number']);
    $review = mysqli_real_escape_string($conn, $_POST['review']);

    // Photo upload: checked, resized and compressed (never stored under the visitor's own file name)
    $photo_path = null;
    $upload_error = '';
    $saved_photo = savePublicPhoto($_FILES['photo'] ?? null, 'uploads/alumni/', 'alumni_' . time() . '_' . substr(uniqid(), -5), 800, 85);
    if (!empty($saved_photo['error'])) {
        $upload_error = $saved_photo['error'];
    } elseif (!empty($saved_photo['name'])) {
        $photo_path = 'uploads/alumni/' . $saved_photo['name'];
    }

    $new_alumni_id = nextRowId('alumni');
    $sql = "INSERT INTO alumni (id, student_name, father_name, current_job, job_department, job_city, course, passing_year, photo, mobile_number, whatsapp_number, review)
            VALUES ($new_alumni_id, '$student_name', '$father_name', '$current_job', '$job_department', '$job_city', '$course', $passing_year, '$photo_path', '$mobile_number', '$whatsapp_number', '$review')";

    if ($upload_error !== '') {
        $error = $upload_error;
    } elseif (mysqli_query($conn, $sql)) {
        formDone('Thank you! Your alumni registration has been received. It will appear on the Our Alumni page once the college approves it.', 'form-status');
    } else {
        error_log('Alumni form save failed: ' . mysqli_error($conn));
        $error = 'Sorry, your submission could not be saved. Please try again later.';
    }
}

// Handle review submission
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['submit_review'])) {
    $name = mysqli_real_escape_string($conn, $_POST['name']);
    $passing_year = intval($_POST['passing_year']);
    $review = mysqli_real_escape_string($conn, $_POST['review']);
    $rating = intval($_POST['rating']);

    $sql = "INSERT INTO alumni_reviews (name, passing_year, review, rating) VALUES ('$name', $passing_year, '$review', $rating)";

    if (mysqli_query($conn, $sql)) {
        formDone('Thank you for your review! It will appear on the Our Alumni page once the college approves it.', 'form-status');
    } else {
        error_log('Alumni form save failed: ' . mysqli_error($conn));
        $error = 'Sorry, your submission could not be saved. Please try again later.';
    }
}

$page_title = content('seo_alumni_register_title');
$meta_description = content('seo_alumni_register_description');
$year_max = (int) date('Y') + 1;
?>
<?php include 'includes/header.php'; ?>

    <!-- Page Header (uses the Alumni page's banner photo) -->
    <?php renderPageHero(
        content('banner_alumni_image'),
        content('alumni_register_eyebrow'),
        content('alumni_register_title'),
        content('alumni_register_subtitle'),
        content('alumni_register_title'),
        true,
        'fa-user-plus'
    ); ?>

    <?php if ($message): ?>
        <div class="container" style="margin-top: 30px;">
            <div class="alert alert-success" id="form-status" role="status">
                <i class="fas fa-check-circle" aria-hidden="true"></i>
                <span><?php echo htmlspecialchars($message); ?> <a href="alumni">See our alumni</a></span>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="container" style="margin-top: 30px;">
            <div class="alert alert-error" id="form-error" role="alert" tabindex="-1">
                <i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <span><?php echo htmlspecialchars($error); ?></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Registration Form -->
    <section id="registration">
        <div class="container">
            <div class="alumni-register-steps reveal">
                <div><span>1</span><p><strong>Fill in the form</strong> with your batch, course and what you do now.</p></div>
                <div><span>2</span><p><strong>The college checks it</strong> and approves your profile.</p></div>
                <div><span>3</span><p><strong>Your profile appears</strong> on the <a href="alumni">Our Alumni</a> page.</p></div>
            </div>
            <div class="card form-card" style="max-width: 800px; margin: 0 auto;">
                <div class="text-center mb-30">
                    <span class="eyebrow"><?php echo htmlspecialchars(content('alumni_form_eyebrow')); ?></span>
                    <h2 style="color: var(--ink);"><?php echo htmlspecialchars(content('alumni_form_heading')); ?></h2>
                </div>
                <form method="POST" enctype="multipart/form-data" id="alumniForm" data-validate novalidate>
                    <?php echo formGuardFields(); ?>
                    <p class="form-required-note">Fields marked <span aria-hidden="true">*</span><span class="sr-only">with an asterisk</span> are required. Your phone numbers are only seen by the college, never shown on the website.</p>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="al_student_name">Student Name *</label>
                            <input type="text" id="al_student_name" name="student_name" required autocomplete="name" value="<?php echo old('student_name'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="al_father_name">Father's Name *</label>
                            <input type="text" id="al_father_name" name="father_name" required value="<?php echo old('father_name'); ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="al_course">Course Passed *</label>
                            <input type="text" id="al_course" name="course" required list="al_course_list" placeholder="e.g., F.Sc Pre-Medical" value="<?php echo old('course'); ?>">
                            <datalist id="al_course_list">
                                <option value="F.Sc Pre-Medical"></option>
                                <option value="F.Sc Pre-Engineering"></option>
                                <option value="ICS"></option>
                            </datalist>
                        </div>
                        <div class="form-group">
                            <label for="al_passing_year">Passing Year *</label>
                            <input type="number" id="al_passing_year" name="passing_year" required min="1950" max="<?php echo $year_max; ?>" inputmode="numeric" placeholder="e.g., 2024" value="<?php echo old('passing_year'); ?>">
                        </div>
                    </div>

                    <div class="form-row is-three">
                        <div class="form-group">
                            <label for="al_current_job">Current Job / Study</label>
                            <input type="text" id="al_current_job" name="current_job" placeholder="e.g., Doctor, MBBS student" autocomplete="organization-title" value="<?php echo old('current_job'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="al_job_department">Department / Institute</label>
                            <input type="text" id="al_job_department" name="job_department" placeholder="e.g., DHQ Hospital" value="<?php echo old('job_department'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="al_job_city">City</label>
                            <input type="text" id="al_job_city" name="job_city" placeholder="City" autocomplete="address-level2" value="<?php echo old('job_city'); ?>">
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="al_mobile_number">Mobile Number *</label>
                            <input type="tel" id="al_mobile_number" name="mobile_number" required placeholder="03001234567" autocomplete="tel" value="<?php echo old('mobile_number'); ?>">
                        </div>
                        <div class="form-group">
                            <label for="al_whatsapp_number">WhatsApp Number</label>
                            <input type="tel" id="al_whatsapp_number" name="whatsapp_number" placeholder="03001234567" value="<?php echo old('whatsapp_number'); ?>">
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="al_photo">Your Photo</label>
                        <input type="file" id="al_photo" name="photo" accept="image/jpeg,image/png,image/webp" aria-describedby="al_photo_hint" data-max-bytes="8388608" style="padding: 10px;">
                        <small class="form-hint" id="al_photo_hint">Optional. A square photo of your face looks best (about 600 &times; 600 px). JPG, PNG or WebP, up to 8 MB.</small>
                    </div>

                    <div class="form-group">
                        <label for="al_review">Your Review / Feedback *</label>
                        <textarea id="al_review" name="review" required rows="5" placeholder="Share your experience with <?php echo htmlspecialchars(getSiteName()); ?>..."><?php echo old('review'); ?></textarea>
                    </div>

                    <button type="submit" name="submit_alumni" class="btn btn-primary btn-block">
                        <i class="fas fa-paper-plane" aria-hidden="true"></i> Submit Registration
                    </button>
                </form>
            </div>
        </div>
    </section>

    <!-- Only a review (no registration) -->
    <section class="bg-light" id="review">
        <div class="container">
            <div class="card form-card" style="max-width: 600px; margin: 0 auto;">
                <div class="text-center mb-30">
                    <span class="eyebrow"><?php echo htmlspecialchars(content('alumni_review_form_eyebrow')); ?></span>
                    <h2 style="color: var(--ink);"><?php echo htmlspecialchars(content('alumni_review_form_heading')); ?></h2>
                </div>
                <form method="POST" id="reviewForm" data-validate novalidate>
                    <?php echo formGuardFields(); ?>
                    <p class="form-required-note">Fields marked <span aria-hidden="true">*</span><span class="sr-only">with an asterisk</span> are required.</p>
                    <div class="form-group">
                        <label for="rv_name">Your Name *</label>
                        <input type="text" id="rv_name" name="name" required autocomplete="name" value="<?php echo old('name'); ?>">
                    </div>

                    <div class="form-group">
                        <label for="rv_passing_year">Passing Year</label>
                        <input type="number" id="rv_passing_year" name="passing_year" min="1950" max="<?php echo $year_max; ?>" inputmode="numeric" placeholder="e.g., 2024" value="<?php echo old('passing_year'); ?>">
                    </div>

                    <div class="form-group">
                        <label for="rv_rating">Rating *</label>
                        <select id="rv_rating" name="rating" required>
                            <option value="5"<?php echo old('rating') === '5' ? ' selected' : ''; ?>>★★★★★ (5 stars)</option>
                            <option value="4"<?php echo old('rating') === '4' ? ' selected' : ''; ?>>★★★★ (4 stars)</option>
                            <option value="3"<?php echo old('rating') === '3' ? ' selected' : ''; ?>>★★★ (3 stars)</option>
                            <option value="2"<?php echo old('rating') === '2' ? ' selected' : ''; ?>>★★ (2 stars)</option>
                            <option value="1"<?php echo old('rating') === '1' ? ' selected' : ''; ?>>★ (1 star)</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="rv_review">Your Review *</label>
                        <textarea id="rv_review" name="review" required rows="4" placeholder="Share your thoughts..."><?php echo old('review'); ?></textarea>
                    </div>

                    <button type="submit" name="submit_review" class="btn btn-primary btn-block">
                        <i class="fas fa-star" aria-hidden="true"></i> Submit Review
                    </button>
                </form>
            </div>
        </div>
    </section>

    <?php include 'includes/footer.php'; ?>
