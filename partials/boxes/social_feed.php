<?php

$isEnabled = get_field('social_feed_enable', get_the_ID());
$shortcode = get_field('social_feed_shortcode', get_the_ID());

if (!$isEnabled || empty($shortcode)) {
    return;
}

$title = get_field('social_feed_title', get_the_ID());
$bgColor = get_field('social_feed_bg_color', get_the_ID());
if (empty($bgColor)) {
    $bgColor = 'default';
}

?>
<section id="social_feed" class="section social_feed <?php echo esc_attr($bgColor); ?>">
    <div class="container">
        <?php if (!empty($title)) { ?>
            <h1 class="section_title"><?php echo esc_html($title); ?></h1>
        <?php } ?>
        <div class="social_feed_embed">
            <?php echo do_shortcode($shortcode); ?>
        </div>
    </div>
</section>
