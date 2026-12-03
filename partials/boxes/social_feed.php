<?php

$isEnabled = get_field('social_feed_enable', get_the_ID());

if (!$isEnabled) {
    return;
}

$count = (int) get_field('social_feed_count', get_the_ID());
$feed = acd_get_facebook_feed($count);
$posts = $feed['posts'];
$isAdmin = current_user_can('manage_options');

if (empty($posts) && (!$isAdmin || $feed['error'] === '')) {
    return;
}

wp_enqueue_script('social-feed-js');

$title = get_field('social_feed_title', get_the_ID());
$bgColor = get_field('social_feed_bg_color', get_the_ID());
if (empty($bgColor)) {
    $bgColor = 'default';
}

$pageId = function_exists('acd_facebook_normalize_page_id')
    ? acd_facebook_normalize_page_id(get_field('facebook_page_id', 'options'))
    : '';
$facebookUrl = $pageId !== ''
    ? 'https://www.facebook.com/' . rawurlencode($pageId)
    : 'https://www.facebook.com/acdsanstino';

?>
<section id="social_feed" class="section social_feed <?php echo esc_attr($bgColor); ?>">
    <div class="container">
        <?php if (!empty($title)) { ?>
            <h1 class="section_title"><?php echo esc_html($title); ?></h1>
        <?php } ?>

        <?php if ($isAdmin && $feed['error'] !== '') { ?>
            <p class="facebook_feed_notice"><?php echo esc_html($feed['error']); ?></p>
        <?php } ?>

        <?php if (!empty($posts)) { ?>
            <div class="facebook_feed_carousel">
                <div class="facebook_feed_slider swiper">
                    <div class="swiper-wrapper">
                        <?php foreach ($posts as $post) { ?>
                            <article class="facebook_feed_item swiper-slide">
                                <a class="thumb<?php echo empty($post['image']) ? ' is_empty' : ''; ?>" href="<?php echo esc_url($post['url']); ?>" target="_blank" rel="noopener noreferrer">
                                    <?php if (!empty($post['image'])) { ?>
                                        <img src="<?php echo esc_url($post['image']); ?>" alt="<?php echo esc_attr($post['title']); ?>" loading="lazy">
                                    <?php } ?>
                                </a>
                                <div class="description_wrap">
                                    <?php if (!empty($post['date'])) { ?>
                                        <div class="post_date"><?php echo esc_html($post['date']); ?></div>
                                    <?php } ?>
                                    <?php if (!empty($post['title'])) { ?>
                                        <a class="post_title" href="<?php echo esc_url($post['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($post['title']); ?></a>
                                    <?php } ?>
                                    <?php if (!empty($post['text'])) { ?>
                                        <div class="description"><?php echo nl2br(esc_html($post['text'])); ?></div>
                                    <?php } ?>
                                    <?php if (!empty($post['title']) || !empty($post['text'])) { ?>
                                        <button type="button" class="read_more" hidden>Leggi tutto</button>
                                    <?php } ?>
                                </div>
                            </article>
                        <?php } ?>
                    </div>
                </div>
                <div class="swiper-button-prev"></div>
                <div class="swiper-button-next"></div>
                <div class="swiper-pagination"></div>
            </div>

            <div class="btns">
                <div class="btn btn_external">
                    <a href="<?php echo esc_url($facebookUrl); ?>" target="_blank" rel="noopener noreferrer">Seguici su Facebook</a>
                </div>
            </div>
        <?php } ?>
    </div>
</section>
