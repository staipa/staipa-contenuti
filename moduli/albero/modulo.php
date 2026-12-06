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
    wp_enqueue_style('staipa-child-pages-tree', plugins_url('staipa-child-pages-tree.css', __FILE__), array(), (string) filemtime(__DIR__ . '/staipa-child-pages-tree.css'));

    // Sanitizza e usa l'ID della pagina corrente, la lunghezza del testo e il colore del link
    $atts = shortcode_atts(array(
        'parent_id' => absint($post->ID),
        'word_limit' => 0, // 0: riassunto breve (sottotitolo della pagina e circa 50 parole)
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

    $output .= '<div class="staipa-group staipa-group-level-' . (int) $level . '">';

    foreach ($pages as $page) {
        if ($page->post_parent == $parent_id) {
            $featured_image = get_the_post_thumbnail($page->ID, 'medium', array('class' => 'staipa-cpt-img', 'loading' => 'lazy', 'alt' => ''));
            $content = staipa_get_truncated_content($page->ID, $word_limit);
            $header_tag = ($level == 0) ? 'h2' : 'h3'; // l'h1 è già il titolo della pagina

            $stile_link = '' !== trim((string) $link_color) ? ' style="color: ' . esc_attr($link_color) . ';"' : '';
            $sottotitolo = has_excerpt($page->ID) ? wp_strip_all_tags(get_the_excerpt($page->ID)) : '';

            $output .= '<div class="staipa-page-item' . ($featured_image ? ' staipa-has-thumb' : '') . '">';
            if ($featured_image) {
                $output .= '<a class="staipa-cpt-thumb" href="' . esc_url(get_permalink($page->ID)) . '" tabindex="-1" aria-hidden="true">' . $featured_image . '</a>';
            }
            $output .= '<div class="staipa-cpt-body">';
            $output .= '<' . $header_tag . ' class="staipa-cpt-title staipa-cpt-level-' . ($level == 0 ? 0 : 1) . '"><a href="' . esc_url(get_permalink($page->ID)) . '"' . $stile_link . '>' . esc_html($page->post_title) . '</a></' . $header_tag . '>';
            if ('' !== $sottotitolo) {
                $output .= '<p class="staipa-cpt-sottotitolo">' . esc_html($sottotitolo) . '</p>';
            }
            if ($content) {
                $output .= '<div class="staipa-excerpt"><p>' . implode('</p><p>', array_map('esc_html', $content)) . '</p></div>';
            }
            $output .= '<a class="staipa-view-link" href="' . esc_url(get_permalink($page->ID)) . '"' . $stile_link . '>Vai a vedere<span aria-hidden="true"> →</span></a>';
            $output .= '</div></div>';
            $children = get_pages(array('child_of' => $page->ID, 'sort_column' => 'menu_order, post_title', 'sort_order' => 'ASC'));
            if (!empty($children)) {
                $output .= staipa_generate_child_pages_list($children, $page->ID, $level + 1, $word_limit, $link_color);
            }
        }
    }

    $output .= '</div>';
    return $output;
}

/**
 * Inizio del testo della pagina, diviso in paragrafi come nell'originale.
 * Prende i paragrafi e gli elenchi (anche dentro gruppi, colonne e media-testo),
 * salta titoli, immagini e shortcode. Restituisce un array di paragrafi.
 * word_limit 0: circa 100 parole (80 se c'è il riassunto), ma solo se la pagina non ha un riassunto
 * (con il riassunto compare quello, più il primo paragrafo).
 */
function staipa_get_truncated_content($post_id, $word_limit) {
    $post = get_post($post_id);
    if (!$post) {
        return array();
    }
    $limite = (int) $word_limit > 0 ? (int) $word_limit : (has_excerpt($post_id) ? 80 : 100);

    $paragrafi = array();
    if (function_exists('parse_blocks') && has_blocks($post->post_content)) {
        staipa_cpt_raccogli_paragrafi(parse_blocks($post->post_content), $paragrafi);
    } else {
        foreach (preg_split('/\n\s*\n|<\/p>/i', $post->post_content) as $pezzo) {
            $t = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(strip_shortcodes(preg_replace('/<br\s*\/?>/i', ' ', $pezzo)))));
            if ('' !== $t) {
                $paragrafi[] = $t;
            }
        }
    }

    $usciti = array();
    $contate = 0;
    foreach ($paragrafi as $t) {
        $parole = preg_split('/\s+/u', $t);
        if ($contate + count($parole) > $limite) {
            $resto = $limite - $contate;
            if ($resto >= 8 || empty($usciti)) {
                $usciti[] = rtrim(implode(' ', array_slice($parole, 0, max(1, $resto))), " ,;:.") . '…';
            } elseif (!empty($usciti)) {
                $usciti[count($usciti) - 1] = rtrim($usciti[count($usciti) - 1], " .") . '…';
            }
            break;
        }
        $usciti[] = $t;
        $contate += count($parole);
    }
    return $usciti;
}

/** Raccoglie il testo di paragrafi ed elenchi, anche annidati. */
function staipa_cpt_raccogli_paragrafi($blocchi, &$out) {
    foreach ($blocchi as $b) {
        $nome = isset($b['blockName']) ? (string) $b['blockName'] : '';
        if (in_array($nome, array('core/paragraph', 'core/list-item'), true) || ('' === $nome && '' !== trim((string) $b['innerHTML']))) {
            $html = 'core/list-item' === $nome ? $b['innerHTML'] : implode('', array_filter($b['innerContent'], 'is_string'));
            $t = trim(preg_replace('/\s+/u', ' ', html_entity_decode(wp_strip_all_tags(strip_shortcodes(preg_replace('/<br\s*\/?>/i', ' ', $html))), ENT_QUOTES, 'UTF-8')));
            if ('' !== $t && !preg_match('/^\[.*\]$/', $t)) {
                $out[] = $t;
            }
            continue;
        }
        if (in_array($nome, array('core/heading', 'core/image', 'core/gallery', 'core/shortcode', 'core/buttons', 'core/embed', 'core/video', 'core/html'), true)) {
            continue;
        }
        if (!empty($b['innerBlocks'])) {
            staipa_cpt_raccogli_paragrafi($b['innerBlocks'], $out);
        }
    }
}

add_shortcode('child_pages_tree', 'staipa_child_pages_tree_shortcode');

function staipa_child_pages_tree_enqueue_styles() {
    // Prima il CSS veniva caricato su tutto il sito: ora solo nelle pagine con lo shortcode
    if (is_singular()) {
        $p = get_queried_object();
        if ($p instanceof WP_Post && has_shortcode($p->post_content, 'child_pages_tree')) {
            wp_enqueue_style('staipa-child-pages-tree', plugins_url('staipa-child-pages-tree.css', __FILE__), array(), (string) filemtime(__DIR__ . '/staipa-child-pages-tree.css'));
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
            <p><code>word_limit="100"</code> quante parole di testo mostrare per ogni pagina (se non lo indichi: il riassunto della pagina, se c'è, e circa 80-100 parole del testo, divise in paragrafi come nella pagina); <code>link_color="rgb(0, 0, 0)"</code> colore dei link (se non lo indichi, quello del tema).</p>
        </details>
    </td></tr>
    <?php
}
