<?php

/**
 * Ultimi post della Pagina Facebook, letti con il Page Access Token
 * salvato nelle opzioni del sito. Il token non viene mai stampato in pagina.
 */

function acd_facebook_normalize_page_id($value)
{
    $value = trim((string) $value);

    if (preg_match('~facebook\.com/(?:profile\.php\?id=)?([^/?&#]+)~i', $value, $matches)) {
        $value = $matches[1];
    }

    return trim($value, '/');
}

function acd_facebook_attachment($post)
{
    $attachment = $post['attachments']['data'][0] ?? array();

    return is_array($attachment) ? $attachment : array();
}

function acd_facebook_image_data($post)
{
    $attachment = acd_facebook_attachment($post);
    $candidates = array();

    if (!empty($attachment['media']['image']) && is_array($attachment['media']['image'])) {
        $candidates[] = $attachment['media']['image'];
    }

    $sub = $attachment['subattachments']['data'][0]['media']['image'] ?? array();
    if (is_array($sub) && !empty($sub['src'])) {
        $candidates[] = $sub;
    }

    foreach ($candidates as $image) {
        if (!empty($image['src']) && !empty($image['width']) && !empty($image['height'])) {
            return $image;
        }
    }

    if (!empty($post['full_picture'])) {
        return array(
            'src' => $post['full_picture'],
            'width' => 0,
            'height' => 0,
        );
    }

    foreach ($candidates as $image) {
        if (!empty($image['src'])) {
            return $image;
        }
    }

    return array();
}

function acd_facebook_aspect_ratio($width, $height)
{
    $width = (int) $width;
    $height = (int) $height;

    if ($width < 1 || $height < 1) {
        return '4 / 5';
    }

    $ratio = $width / $height;

    if ($ratio < 0.8) {
        return '4 / 5';
    }

    if ($ratio > 1.91) {
        return '1.91 / 1';
    }

    return $width . ' / ' . $height;
}

function acd_facebook_post_parts($post)
{
    $attachment = acd_facebook_attachment($post);
    $message = trim((string) ($post['message'] ?? ''));

    if ($message === '' && !empty($attachment['description'])) {
        $message = trim((string) $attachment['description']);
    }

    $attachmentTitle = trim((string) ($attachment['title'] ?? ''));
    $title = '';
    $text = $message;
    $lines = preg_split("/\R/u", $message, 2);
    $firstLine = trim((string) ($lines[0] ?? ''));
    $rest = trim((string) ($lines[1] ?? ''));

    if ($attachmentTitle !== '' && strcasecmp($attachmentTitle, $message) !== 0) {
        $title = $attachmentTitle;
    } elseif ($firstLine !== '' && $rest !== '') {
        $title = $firstLine;
        $text = $rest;
    }

    $image = acd_facebook_image_data($post);

    return array(
        'title' => $title,
        'text' => $text,
        'image' => (string) ($image['src'] ?? ''),
        'ratio' => acd_facebook_aspect_ratio($image['width'] ?? 0, $image['height'] ?? 0),
    );
}

/**
 * @return array{posts: array<int, array>, error: string}
 */
function acd_get_facebook_feed($limit)
{
    $empty = array(
        'posts' => array(),
        'error' => '',
    );

    $limit = (int) $limit;
    if ($limit < 1) {
        $limit = 6;
    }
    if ($limit > 12) {
        $limit = 12;
    }

    $page = acd_facebook_normalize_page_id(get_field('facebook_page_id', 'options'));
    $token = trim((string) get_field('facebook_page_token', 'options'));

    if ($page === '' || $token === '') {
        $empty['error'] = 'In Opzioni sito, scheda Facebook, inserisci l\'ID della Pagina e il token di accesso.';
        return $empty;
    }

    if (!preg_match('/^[A-Za-z0-9._-]{2,120}$/', $page)) {
        $empty['error'] = 'L\'ID della Pagina non è valido. Usa lo username (es. acdsanstino) oppure l\'ID numerico, senza l\'indirizzo completo.';
        return $empty;
    }

    $cache_key = 'acd_fb_feed_' . md5($page . '|' . $limit . '|v3|' . hash('sha256', $token));
    $cached = get_transient($cache_key);

    if (is_array($cached) && isset($cached['posts'])) {
        return $cached;
    }

    $url = add_query_arg(
        array(
            'fields' => 'id,message,created_time,permalink_url,full_picture,attachments{media_type,media,title,description,url,subattachments}',
            'limit' => $limit,
            'access_token' => $token,
        ),
        'https://graph.facebook.com/v23.0/' . rawurlencode($page) . '/posts'
    );

    $response = wp_remote_get($url, array(
        'timeout' => 15,
    ));

    if (is_wp_error($response)) {
        $empty['error'] = 'Facebook non ha risposto. Riprova tra qualche minuto.';
        set_transient($cache_key, $empty, 2 * MINUTE_IN_SECONDS);
        return $empty;
    }

    $code = (int) wp_remote_retrieve_response_code($response);
    $body = json_decode(wp_remote_retrieve_body($response), true);

    if ($code !== 200 || !is_array($body) || !empty($body['error'])) {
        $message = 'Facebook ha rifiutato la richiesta. Controlla che il token sia un Page Access Token della Pagina, con i permessi pages_show_list e pages_read_engagement, e che non sia scaduto.';
        if (!empty($body['error']['message']) && is_string($body['error']['message'])) {
            $message .= ' Dettaglio: ' . $body['error']['message'];
        }
        $empty['error'] = $message;
        set_transient($cache_key, $empty, 2 * MINUTE_IN_SECONDS);
        return $empty;
    }

    $posts = array();
    $rows = (isset($body['data']) && is_array($body['data'])) ? $body['data'] : array();

    foreach ($rows as $post) {
        if (!is_array($post) || empty($post['permalink_url'])) {
            continue;
        }

        $timestamp = !empty($post['created_time']) ? strtotime($post['created_time']) : false;
        $parts = acd_facebook_post_parts($post);

        $posts[] = array(
            'title' => $parts['title'],
            'text' => $parts['text'],
            'date' => $timestamp ? date_i18n('j F Y', $timestamp) : '',
            'url' => $post['permalink_url'],
            'image' => $parts['image'],
            'ratio' => $parts['ratio'],
        );

        if (count($posts) >= $limit) {
            break;
        }
    }

    $result = array(
        'posts' => $posts,
        'error' => empty($posts) ? 'La Pagina non ha post da mostrare.' : '',
    );

    set_transient($cache_key, $result, 30 * MINUTE_IN_SECONDS);

    return $result;
}
