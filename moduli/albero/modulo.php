<?php
/**
 * Era il plugin: Staipa Child Pages Tree
 * Description: Mostra un elenco ad albero delle pagine figlie, con titolo, immagine in evidenza, testo troncato senza shortcode e link "Vai a vedere". Aggiunge un link alla pagina superiore. Usare lo shortcode [child_pages_tree] o  [child_pages_tree parent_id="42"] o [child_pages_tree word_limit="100"] o [child_pages_tree link_color="rgb(0, 0, 0)"]
 * Version: 1.3
 * Author: Stefano Giolo
 */

// Previene l'accesso diretto al file
if (!defined('ABSPATH')) {
    exit; // Esci se viene acceduto direttamente
}

// Registra lo shortcode
function staipa_child_pages_tree_shortcode($atts) {
    global $post;
    if (!($post instanceof WP_Post)) {
        return '';
    }
    // Il CSS serve solo dove c'è lo shortcode
    wp_enqueue_style('staipa-child-pages-tree', plugins_url('staipa-child-pages-tree.css', __FILE__), array(), '1.3');

    // Sanitizza e usa l'ID della pagina corrente, la lunghezza del testo e il colore del link
    $atts = shortcode_atts(array(
        'parent_id' => absint($post->ID),
        'word_limit' => 500, // Limite predefinito di 500 parole
        'link_color' => '' // vuoto: il colore dei link del tema
    ), $atts, 'child_pages_tree');

    // Recupera la pagina superiore
    $parent_page = $post->post_parent ? get_post($post->post_parent) : null; // senza pagina superiore niente link (prima puntava alla pagina stessa)

    // Recupera le pagine figlie ordinandole per menu_order e titolo
    $child_pages = get_pages(array(
        'child_of' => $atts['parent_id'],
        'sort_column' => 'menu_order, post_title', // Ordina per 'menu_order' e 'post_title'
        'sort_order' => 'ASC'
    ));

    if (!$child_pages && !$parent_page) {
        return '<p>Non ci sono pagine figlie da mostrare.</p>';
    }

    // Genera il colore dei link se specificato
    $link_color_style = '' !== trim((string) $atts['link_color']) ? 'style="color: ' . esc_attr($atts['link_color']) . ';"' : '';

    // Genera il link alla pagina superiore (se esiste)
    $output = '';
    if ($parent_page) {
        $parent_link = get_permalink($parent_page->ID);
        $parent_title = esc_html($parent_page->post_title);
        $output .= '<div class="staipa-parent-link"><a href="' . esc_url($parent_link) . '" ' . $link_color_style . '>Vai a ' . $parent_title . '</a></div>';
    }

    // Genera la lista ad albero delle pagine figlie
    if ($child_pages) {
        $output .= '<div class="staipa-child-pages-tree">';
        $output .= staipa_generate_child_pages_list($child_pages, $atts['parent_id'], 0, $atts['word_limit'], $atts['link_color']);
        $output .= '</div>';
    }

    return $output;
}

// Funzione ricorsiva per generare la lista ad albero
function staipa_generate_child_pages_list($pages, $parent_id, $level, $word_limit, $link_color) {
    $output = '';

    $output .= '<div class="staipa-group" style="position: relative; margin-left: ' . ($level * 20) . 'px;">';
    $output .= '<div class="staipa-group-border" style="border-left: 1px solid rgba(25, 130, 196, 0.3); position: absolute; top: 0; bottom: 0; left: 0; width: 1px;"></div>';

    foreach ($pages as $page) {
        if ($page->post_parent == $parent_id) {
            $featured_image = get_the_post_thumbnail($page->ID, 'thumbnail', array('class' => 'alignleft'));
            $content = staipa_get_truncated_content($page->ID, $word_limit);
            $header_tag = ($level == 0) ? 'h2' : 'h3'; // l'h1 è già il titolo della pagina

            $output .= '<div class="staipa-page-item" style="margin-left: 20px;">';
            $output .= '<' . $header_tag . ' class="staipa-cpt-title staipa-cpt-level-' . ($level == 0 ? 0 : 1) . '"><a href="' . esc_url(get_permalink($page->ID)) . '"' . ('' !== trim((string) $link_color) ? ' style="color: ' . esc_attr($link_color) . ';"' : '') . '>' . esc_html($page->post_title) . '</a></' . $header_tag . '>';

            if ($featured_image) {
                $output .= '<div>' . $featured_image . '</div>';
            }

            if ($content) {
                $output .= '<div class="staipa-excerpt">' . esc_html($content) . '</div>';
            }

            $output .= '<div><a class="staipa-view-link" href="' . esc_url(get_permalink($page->ID)) . '"' . ('' !== trim((string) $link_color) ? ' style="color: ' . esc_attr($link_color) . ';"' : '') . '>Vai a vedere</a></div>';
            $output .= '<div class="staipa-separator" style="border-top: 1px solid currentColor; opacity: 0.2; margin-top: 10px; margin-bottom: 10px;"></div>';

            $children = get_pages(array('child_of' => $page->ID, 'sort_column' => 'menu_order, post_title', 'sort_order' => 'ASC'));
            if (!empty($children)) {
                $output .= staipa_generate_child_pages_list($children, $page->ID, $level + 1, $word_limit, $link_color);
            }

            $output .= '</div>';
        }
    }

    $output .= '</div>';
    return $output;
}

function staipa_get_truncated_content($post_id, $word_limit) {
    $post = get_post($post_id);
    $content = wp_strip_all_tags(strip_shortcodes($post->post_content));
    $words = explode(' ', $content);
    if (count($words) > $word_limit) {
        $words = array_slice($words, 0, $word_limit);
        return implode(' ', $words) . '...';
    }
    return $content;
}

add_shortcode('child_pages_tree', 'staipa_child_pages_tree_shortcode');

function staipa_child_pages_tree_enqueue_styles() {
    // Prima il CSS veniva caricato su tutto il sito: ora solo nelle pagine con lo shortcode
    if (is_singular()) {
        $p = get_queried_object();
        if ($p instanceof WP_Post && has_shortcode($p->post_content, 'child_pages_tree')) {
            wp_enqueue_style('staipa-child-pages-tree', plugins_url('staipa-child-pages-tree.css', __FILE__), array(), '1.3');
        }
    }
}
add_action('wp_enqueue_scripts', 'staipa_child_pages_tree_enqueue_styles');

/* Guida rapida nella pagina dei plugin */
add_action('after_plugin_row_' . plugin_basename(__FILE__), 'staipa_child_pages_tree_guide_row');
function staipa_child_pages_tree_guide_row() {
    $cols = isset($GLOBALS['wp_list_table']) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
    ?>
    <tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
        <details style="margin:4px 0 10px 40px">
            <summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
            <p><code>[child_pages_tree]</code> mostra l'albero delle sottopagine della pagina in cui lo metti, con immagine, testo e link "Vai a vedere", più il link alla pagina superiore.</p>
            <p><code>[child_pages_tree parent_id="42"]</code> mostra le sottopagine di un'altra pagina (ID 42).</p>
            <p><code>word_limit="100"</code> quante parole di testo mostrare per ogni pagina (500 se non lo indichi); <code>link_color="rgb(0, 0, 0)"</code> colore dei link (se non lo indichi, quello del tema).</p>
        </details>
    </td></tr>
    <?php
}
