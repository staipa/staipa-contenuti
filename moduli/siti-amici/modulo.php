<?php
/*
Era il plugin: Staipa Friend Sites Shortcode
Description: Mostra l'elenco dei siti amici (Link di WordPress) suddivisi per categoria tramite uno shortcode. L'elenco viene conservato e ricalcolato solo quando modifichi i link.
Version: 1.5
Author: Stefano Giolo
*/

if (!defined('ABSPATH')) exit;

// Riattiva il gestore dei Link di WordPress, nascosto di serie dalla 3.5.
add_filter('pre_option_link_manager_enabled', '__return_true');

/*
 * Cache.
 * Fino alla 1.4 il plugin usava wp_cache, che senza Redis o Memcached dura
 * una sola richiesta. Ora l'HTML viene salvato in un transient e cancellato
 * appena aggiungi, modifichi o elimini un link o una categoria di link.
 */
define('STAIPA_FRIEND_SITES_CACHE', 'staipa_friend_sites_html');

function staipa_friend_sites_flush() {
    delete_transient(STAIPA_FRIEND_SITES_CACHE);
}
foreach (array('add_link', 'edit_link', 'delete_link', 'created_link_category', 'edited_link_category', 'delete_link_category') as $staipa_fs_hook) {
    add_action($staipa_fs_hook, 'staipa_friend_sites_flush');
}
unset($staipa_fs_hook);

function staipa_friend_sites_shortcode($atts) {
    $atts = shortcode_atts(
        array(
            'cache_duration' => 604800, // durata massima della copia salvata: 1 settimana
        ),
        $atts,
        'staipa_friend_sites'
    );

    $output = get_transient(STAIPA_FRIEND_SITES_CACHE);
    if (is_string($output) && $output !== '') {
        return $output;
    }

    $categories = get_terms(array(
        'taxonomy'   => 'link_category',
        'hide_empty' => false,
    ));

    $output = '<div class="staipa-friend-sites">';

    if (!empty($categories) && !is_wp_error($categories)) {
        foreach ($categories as $category) {
            $output .= '<h3>' . esc_html($category->name) . '</h3>';
            $output .= '<ul>';

            $bookmarks = get_bookmarks(array(
                'category' => $category->term_id,
                'orderby'  => 'name',
                'order'    => 'ASC',
            ));

            if (!empty($bookmarks)) {
                foreach ($bookmarks as $bookmark) {
                    $output .= '<li><a href="' . esc_url($bookmark->link_url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($bookmark->link_name) . '</a></li>';
                }
            } else {
                $output .= '<li>Nessun sito amico in questa categoria.</li>';
            }

            $output .= '</ul>';
        }
    } else {
        $output .= '<p>Nessuna categoria di siti amici trovata.</p>';
    }

    $output .= '</div>';

    set_transient(STAIPA_FRIEND_SITES_CACHE, $output, max(HOUR_IN_SECONDS, (int) $atts['cache_duration']));
    return $output;
}
add_shortcode('staipa_friend_sites', 'staipa_friend_sites_shortcode');

function staipa_friend_sites_styles() {
    echo '<style>
.staipa-friend-sites{margin-bottom:30px}
.staipa-friend-sites h3{margin-bottom:10px;color:#333;font-size:1.5em}
.staipa-friend-sites ul{list-style-type:none;padding-left:0}
.staipa-friend-sites li{margin-bottom:10px}
.staipa-friend-sites a{text-decoration:none;color:#0073aa}
.staipa-friend-sites a:hover{color:#005177}
</style>';
}
add_action('wp_head', 'staipa_friend_sites_styles');

/* Guida rapida nella pagina dei plugin */
add_action('after_plugin_row_' . plugin_basename(__FILE__), function () {
    $cols = isset($GLOBALS['wp_list_table']) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
    ?>
    <tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
        <details style="margin:4px 0 10px 40px">
            <summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
            <p><code>[staipa_friend_sites]</code> mostra i siti amici divisi per categoria.</p>
            <p>I siti si gestiscono da <a href="<?php echo esc_url(admin_url('link-manager.php')); ?>">Link</a>: ogni categoria di link diventa un titolo, ogni link una voce dell'elenco.</p>
            <p>L'elenco viene salvato e si aggiorna da solo quando aggiungi, modifichi o elimini un link. <code>cache_duration="604800"</code> è la durata massima della copia, in secondi.</p>
        </details>
    </td></tr>
    <?php
});
