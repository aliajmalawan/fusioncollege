<?php
/**
 * Shared page for the Student Life sections (trips.php, functions.php, daily-events.php).
 * The including file sets $student_life_type to a key of studentLifeTypes().
 * Posts and their photos are managed in AdminCP > Student Life; texts in Page Content.
 */
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/image_helper.php';

$sl_types = studentLifeTypes();
$sl_type = isset($sl_types[$student_life_type ?? '']) ? $student_life_type : 'trips';
[$sl_label, $sl_icon] = $sl_types[$sl_type];
$sl_posts = studentLifePosts($sl_type);

$page_title = content("seo_{$sl_type}_title");
$meta_description = content("seo_{$sl_type}_description");

/** <a> for one photo in a post's lightbox group (the WebP copy is used when there is one). */
$sl_photo_link = static function ($photo, $caption, $class, $inner) {
    $path = $photo['image_path'];
    $webp = preg_replace('/\.(jpe?g|png)$/i', '.webp', $path);
    $webp_attr = ($webp !== $path && is_file(dirname(__DIR__) . '/' . $webp)) ? ' data-webp="' . htmlspecialchars($webp) . '"' : '';
    return '<a href="' . htmlspecialchars($path) . '" class="gallery-link ' . $class . '"' . $webp_attr
        . ' data-caption="' . htmlspecialchars($caption) . '" aria-label="Open photo: ' . htmlspecialchars($caption) . '">' . $inner . '</a>';
};
?>
<?php include __DIR__ . '/header.php'; ?>

<!-- Page Header -->
<?php renderPageBanner($sl_type, false, $sl_icon); ?>

<section class="bg-light sl-section">
    <div class="container">
        <?php if (trim(content("{$sl_type}_intro")) !== ''): ?>
        <p class="sl-intro reveal"><?php echo htmlspecialchars(content("{$sl_type}_intro")); ?></p>
        <?php endif; ?>

        <?php if (empty($sl_posts)): ?>
            <?php renderEmptyState($sl_icon, $sl_label . ' coming soon', 'Photos and stories will be shared here soon. Meanwhile, see our photo gallery below.', 2); ?>
        <?php else: ?>
        <div class="sl-list">
            <?php foreach ($sl_posts as $i => $post):
                $title = $post['title'];
                $photos = $post['photos'];
                $date = !empty($post['event_date']) ? date('d M Y', strtotime($post['event_date'])) : '';
                $thumbs = array_slice($photos, 1, 4);
                $extra = array_slice($photos, 5);
            ?>
            <article class="sl-post reveal" id="post-<?php echo (int) $post['id']; ?>">
                <?php if (!empty($photos)): ?>
                <div class="sl-media" data-lightbox>
                    <?php
                    $cover = mediaThumb($photos[0]['image_path'], 960);
                    echo $sl_photo_link($photos[0], $title, 'sl-cover',
                        '<img src="' . htmlspecialchars($cover['src']) . '" alt="' . htmlspecialchars($title) . '"'
                        . ($cover['width'] ? ' width="' . $cover['width'] . '" height="' . $cover['height'] . '"' : '')
                        . ($i < 2 ? '' : ' loading="lazy"') . ' decoding="async">'
                        . (count($photos) > 1 ? '<span class="sl-count"><i class="fas fa-images" aria-hidden="true"></i> ' . count($photos) . ' photos</span>' : ''));
                    if ($thumbs): ?>
                    <div class="sl-thumbs">
                        <?php foreach ($thumbs as $t => $photo):
                            $thumb = mediaThumb($photo['image_path'], 300);
                            $more = ($t === count($thumbs) - 1 && $extra) ? '<span class="sl-more">+' . count($extra) . '</span>' : '';
                            echo $sl_photo_link($photo, $title, 'sl-thumb',
                                '<img src="' . htmlspecialchars($thumb['src']) . '" alt="' . htmlspecialchars($title) . ' photo ' . ($t + 2) . '" loading="lazy" decoding="async">' . $more);
                        endforeach; ?>
                    </div>
                    <?php endif;
                    // the rest open in the viewer too, without taking space on the page
                    foreach ($extra as $photo) {
                        echo $sl_photo_link($photo, $title, 'sl-extra', '');
                    }
                    ?>
                </div>
                <?php endif; ?>
                <div class="sl-body">
                    <div class="sl-meta">
                        <?php if ($date !== ''): ?><span><i class="fas fa-calendar-day" aria-hidden="true"></i> <?php echo $date; ?></span><?php endif; ?>
                        <?php if (trim((string) $post['location']) !== ''): ?><span><i class="fas fa-location-dot" aria-hidden="true"></i> <?php echo htmlspecialchars($post['location']); ?></span><?php endif; ?>
                    </div>
                    <h2><?php echo htmlspecialchars($title); ?></h2>
                    <?php if (trim((string) $post['description']) !== ''): ?>
                    <div class="sl-text"><?php echo nl2br(htmlspecialchars(trim($post['description']))); ?></div>
                    <?php endif; ?>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- The other Student Life pages -->
        <nav class="sl-switch" aria-label="Student Life">
            <?php foreach ($sl_types as $key => [$label, $icon]): ?>
            <a href="<?php echo $key; ?>"<?php echo $key === $sl_type ? ' class="is-active" aria-current="page"' : ''; ?>><i class="fas <?php echo $icon; ?>" aria-hidden="true"></i> <?php echo htmlspecialchars($label); ?></a>
            <?php endforeach; ?>
            <a href="gallery"><i class="fas fa-images" aria-hidden="true"></i> Photo Gallery</a>
        </nav>
    </div>
</section>

<?php include __DIR__ . '/footer.php'; ?>
