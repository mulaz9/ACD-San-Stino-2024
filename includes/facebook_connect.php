<?php

/**
 * Collegamento dell'account Facebook da Opzioni sito.
 * L'app Meta (App ID e App Secret) va creata una volta: il pulsante
 * apre il login Facebook e salva da solo il token della Pagina.
 */

function acd_facebook_redirect_uri()
{
    return admin_url('admin-post.php?action=acd_facebook_oauth');
}

function acd_facebook_options_url($result)
{
    return admin_url('admin.php?page=options&acd_fb=' . rawurlencode($result));
}

function acd_facebook_require_admin()
{
    if (!current_user_can('manage_options')) {
        wp_die('Non hai i permessi per collegare Facebook.');
    }
}

function acd_facebook_fail($message)
{
    set_transient('acd_fb_error_' . get_current_user_id(), $message, 2 * MINUTE_IN_SECONDS);
    wp_safe_redirect(acd_facebook_options_url('error'));
    exit;
}

function acd_facebook_app_credentials()
{
    $app_id = trim((string) get_field('facebook_app_id', 'option'));
    $secret = trim((string) get_field('facebook_app_secret', 'option'));

    if ($secret === '') {
        $secret = trim((string) get_option('options_facebook_app_secret'));
    }

    return array($app_id, $secret);
}

function acd_facebook_request($url, $token = '')
{
    $args = array('timeout' => 20);
    if ($token !== '') {
        $args['headers'] = array('Authorization' => 'Bearer ' . $token);
    }

    $response = wp_remote_get($url, $args);
    if (is_wp_error($response)) {
        return new WP_Error('facebook_http', $response->get_error_message());
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($body)) {
        return new WP_Error('facebook_http', 'Risposta non valida da Facebook.');
    }

    if (!empty($body['error']['message'])) {
        return new WP_Error('facebook_api', (string) $body['error']['message']);
    }

    return $body;
}

function acd_facebook_exchange($body)
{
    $response = wp_remote_post('https://graph.facebook.com/v23.0/oauth/access_token', array(
        'timeout' => 20,
        'body' => $body,
    ));

    if (is_wp_error($response)) {
        return $response;
    }

    $data = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($data) || empty($data['access_token'])) {
        $message = 'Facebook non ha restituito un token.';
        if (!empty($data['error']['message'])) {
            $message = (string) $data['error']['message'];
        }
        return new WP_Error('facebook_api', $message);
    }

    return (string) $data['access_token'];
}

function acd_facebook_fetch_pages($user_token)
{
    $pages = array();
    $url = add_query_arg(
        array(
            'fields' => 'id,name,access_token',
            'limit' => 50,
        ),
        'https://graph.facebook.com/v23.0/me/accounts'
    );

    for ($i = 0; $i < 4 && $url; $i++) {
        $body = acd_facebook_request($url, $user_token);
        if (is_wp_error($body)) {
            return $body;
        }

        $rows = (isset($body['data']) && is_array($body['data'])) ? $body['data'] : array();
        foreach ($rows as $row) {
            if (!is_array($row) || empty($row['id']) || empty($row['access_token'])) {
                continue;
            }
            $pages[] = array(
                'id' => (string) $row['id'],
                'name' => (string) ($row['name'] ?? $row['id']),
                'token' => (string) $row['access_token'],
            );
        }

        $url = (!empty($body['paging']['next']) && is_string($body['paging']['next'])) ? $body['paging']['next'] : '';
    }

    return $pages;
}

function acd_facebook_store_page($page)
{
    update_field('facebook_page_id', $page['id'], 'option');
    update_field('facebook_page_token', $page['token'], 'option');
    update_option('acd_facebook_page_name', $page['name'], false);

    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_acd\\_fb\\_feed\\_%' OR option_name LIKE '\\_transient\\_timeout\\_acd\\_fb\\_feed\\_%'");

    delete_transient('acd_fb_pages_' . get_current_user_id());
}

function acd_facebook_connect_start()
{
    acd_facebook_require_admin();
    check_admin_referer('acd_facebook_connect');

    list($app_id, $secret) = acd_facebook_app_credentials();
    $config_id = trim((string) get_field('facebook_config_id', 'option'));
    if ($app_id === '' || $secret === '' || $config_id === '') {
        acd_facebook_fail('Salva App ID, App Secret e ID configurazione, poi clicca di nuovo Connetti con Facebook.');
    }

    $state = wp_generate_password(32, false, false);
    set_transient('acd_fb_state_' . get_current_user_id(), $state, 10 * MINUTE_IN_SECONDS);

    $url = add_query_arg(
        array(
            'client_id' => $app_id,
            'redirect_uri' => acd_facebook_redirect_uri(),
            'state' => $state,
            'response_type' => 'code',
            'override_default_response_type' => 'true',
            'config_id' => $config_id,
        ),
        'https://www.facebook.com/v23.0/dialog/oauth'
    );

    wp_redirect($url);
    exit;
}
add_action('admin_post_acd_facebook_connect', 'acd_facebook_connect_start');

function acd_facebook_oauth_callback()
{
    acd_facebook_require_admin();

    if (!empty($_GET['error'])) {
        $reason = isset($_GET['error_description']) ? sanitize_text_field(wp_unslash($_GET['error_description'])) : 'Autorizzazione annullata.';
        acd_facebook_fail($reason);
    }

    $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
    $saved = get_transient('acd_fb_state_' . get_current_user_id());
    delete_transient('acd_fb_state_' . get_current_user_id());

    if (!$saved || !is_string($saved) || !hash_equals($saved, $state)) {
        acd_facebook_fail('La sessione di collegamento non è valida. Clicca di nuovo Connetti con Facebook.');
    }

    $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
    if ($code === '') {
        acd_facebook_fail('Facebook non ha inviato il codice di autorizzazione.');
    }

    list($app_id, $secret) = acd_facebook_app_credentials();
    if ($app_id === '' || $secret === '') {
        acd_facebook_fail('App ID o App Secret mancanti.');
    }

    $short = acd_facebook_exchange(array(
        'client_id' => $app_id,
        'redirect_uri' => acd_facebook_redirect_uri(),
        'client_secret' => $secret,
        'code' => $code,
    ));
    if (is_wp_error($short)) {
        acd_facebook_fail($short->get_error_message());
    }

    $long = acd_facebook_exchange(array(
        'grant_type' => 'fb_exchange_token',
        'client_id' => $app_id,
        'client_secret' => $secret,
        'fb_exchange_token' => $short,
    ));
    $user_token = is_wp_error($long) ? $short : $long;

    $pages = acd_facebook_fetch_pages($user_token);
    if (is_wp_error($pages)) {
        acd_facebook_fail($pages->get_error_message());
    }
    if (!$pages) {
        acd_facebook_fail('Questo account non amministra nessuna Pagina. Entra con l\'account amministratore della pagina e, nell\'app Meta, abilita i permessi pages_show_list e pages_read_engagement.');
    }

    if (count($pages) === 1) {
        acd_facebook_store_page($pages[0]);
        wp_safe_redirect(acd_facebook_options_url('connected'));
        exit;
    }

    set_transient('acd_fb_pages_' . get_current_user_id(), $pages, 10 * MINUTE_IN_SECONDS);
    wp_safe_redirect(acd_facebook_options_url('pick'));
    exit;
}
add_action('admin_post_acd_facebook_oauth', 'acd_facebook_oauth_callback');

function acd_facebook_pick_page()
{
    acd_facebook_require_admin();

    $page_id = isset($_GET['page_id']) ? sanitize_text_field(wp_unslash($_GET['page_id'])) : '';
    check_admin_referer('acd_facebook_pick_' . $page_id);

    $pages = get_transient('acd_fb_pages_' . get_current_user_id());
    if (!is_array($pages)) {
        acd_facebook_fail('La scelta della pagina è scaduta. Clicca di nuovo Connetti con Facebook.');
    }

    foreach ($pages as $page) {
        if (!empty($page['id']) && hash_equals((string) $page['id'], $page_id)) {
            acd_facebook_store_page($page);
            wp_safe_redirect(acd_facebook_options_url('connected'));
            exit;
        }
    }

    acd_facebook_fail('Pagina non trovata. Clicca di nuovo Connetti con Facebook.');
}
add_action('admin_post_acd_facebook_pick', 'acd_facebook_pick_page');

function acd_facebook_disconnect()
{
    acd_facebook_require_admin();
    check_admin_referer('acd_facebook_disconnect');

    update_field('facebook_page_token', '', 'option');
    delete_option('acd_facebook_page_name');
    delete_transient('acd_fb_pages_' . get_current_user_id());

    wp_safe_redirect(acd_facebook_options_url('disconnected'));
    exit;
}
add_action('admin_post_acd_facebook_disconnect', 'acd_facebook_disconnect');

function acd_facebook_keep_secret($value)
{
    if (is_string($value) && trim($value) !== '') {
        return $value;
    }

    $existing = get_option('options_facebook_app_secret');
    if (is_string($existing) && $existing !== '') {
        return $existing;
    }

    return $value;
}
add_filter('acf/update_value/name=facebook_app_secret', 'acd_facebook_keep_secret', 10, 1);

function acd_facebook_connect_field($field)
{
    if (!current_user_can('manage_options')) {
        return;
    }

    $connect = wp_nonce_url(admin_url('admin-post.php?action=acd_facebook_connect'), 'acd_facebook_connect');
    $token = trim((string) get_field('facebook_page_token', 'option'));
    $page_id = trim((string) get_field('facebook_page_id', 'option'));
    $page_name = get_option('acd_facebook_page_name');

    echo '<div class="acd-facebook-connect">';

    if ($token !== '') {
        $label = is_string($page_name) && $page_name !== '' ? $page_name : $page_id;
        echo '<p><strong>Pagina collegata:</strong> ' . esc_html($label) . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url($connect) . '">Ricollega con Facebook</a> ';
        $disconnect = wp_nonce_url(admin_url('admin-post.php?action=acd_facebook_disconnect'), 'acd_facebook_disconnect');
        echo '<a class="button" href="' . esc_url($disconnect) . '">Scollega</a></p>';
    } else {
        echo '<p>Salva App ID, App Secret e ID configurazione, poi entra con l\'account che amministra la pagina.</p>';
        echo '<p><a class="button button-primary" href="' . esc_url($connect) . '">Connetti con Facebook</a></p>';
    }

    $pages = get_transient('acd_fb_pages_' . get_current_user_id());
    if (is_array($pages) && count($pages) > 1) {
        echo '<p><strong>Scegli la pagina da mostrare nel sito.</strong></p><p>';
        foreach ($pages as $page) {
            $url = wp_nonce_url(
                admin_url('admin-post.php?action=acd_facebook_pick&page_id=' . rawurlencode($page['id'])),
                'acd_facebook_pick_' . $page['id']
            );
            echo '<a class="button" style="margin:0 8px 8px 0" href="' . esc_url($url) . '">' . esc_html($page['name']) . '</a>';
        }
        echo '</p>';
    }

    echo '<p>In <strong>Facebook Login for Business → Configurazioni</strong> crea una configurazione e spunta i permessi della Pagina, tra cui <code>pages_show_list</code> e <code>pages_read_engagement</code>. L\'indirizzo di reindirizzamento resta:</p>';
    echo '<p><code>' . esc_html(acd_facebook_redirect_uri()) . '</code></p>';
    echo '</div>';
}
add_action('acf/render_field/key=facebook_connect', 'acd_facebook_connect_field');

function acd_facebook_admin_notice()
{
    if (!current_user_can('manage_options') || empty($_GET['page']) || $_GET['page'] !== 'options' || empty($_GET['acd_fb'])) {
        return;
    }

    $result = sanitize_key(wp_unslash($_GET['acd_fb']));
    $class = 'notice-success';
    $text = '';

    if ($result === 'connected') {
        $text = 'Facebook collegato. Il feed della pagina è pronto.';
    } elseif ($result === 'disconnected') {
        $text = 'Pagina Facebook scollegata.';
    } elseif ($result === 'pick') {
        $text = 'Account collegato. Scegli la pagina qui sotto, nella scheda Facebook.';
    } elseif ($result === 'error') {
        $class = 'notice-error';
        $stored = get_transient('acd_fb_error_' . get_current_user_id());
        delete_transient('acd_fb_error_' . get_current_user_id());
        $text = is_string($stored) && $stored !== '' ? $stored : 'Collegamento Facebook non riuscito.';
    }

    if ($text === '') {
        return;
    }

    echo '<div class="notice ' . esc_attr($class) . ' is-dismissible"><p>' . esc_html($text) . '</p></div>';
}
add_action('admin_notices', 'acd_facebook_admin_notice');
