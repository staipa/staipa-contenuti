<?php
/*
Era il plugin: Staipa Categories Shortcode
Description: Mostra tutte le categorie con le sottocategorie in colonna, con il numero di articoli, ordinate per numero di articoli o in ordine alfabetico, con la possibilità di fissare alcune categorie in cima. L'elenco viene conservato e ricalcolato solo quando cambiano articoli o categorie.
Version: 1.10
Author: Stefano Giolo
*/

if (!defined('ABSPATH')) exit;

/*
 * Cache.
 * Fino alla 1.7 il plugin usava wp_cache, che senza Redis o Memcached dura
 * una sola richiesta: in pratica ricalcolava tutto ogni volta.
 * Ora l'HTML pronto viene salvato in un transient. Ogni modifica a categorie
 * o articoli cambia un numero di versione, e le copie vecchie smettono di valere.
 */
function staipa_categories_cache_version() {
    return (int) get_option('staipa_categories_cache_ver', 1);
}

function staipa_categories_cache_bump() {
    update_option('staipa_categories_cache_ver', staipa_categories_cache_version() + 1, false);
}

foreach (array('created_category', 'edited_category', 'delete_category') as $staipa_cat_hook) {
    add_action($staipa_cat_hook, 'staipa_categories_cache_bump');
}
unset($staipa_cat_hook);

// I conteggi cambiano quando un articolo entra o esce da "pubblicato" o cambia categoria.
add_action('transition_post_status', function ($new, $old, $post) {
    if ($post instanceof WP_Post && $post->post_type === 'post' && ($new === 'publish' || $old === 'publish')) {
        staipa_categories_cache_bump();
    }
}, 10, 3);

add_action('set_object_terms', function ($object_id, $terms, $tt_ids, $taxonomy) {
    if ($taxonomy === 'category') {
        staipa_categories_cache_bump();
    }
}, 10, 4);

/** Totale articoli di una categoria più tutte le sue sottocategorie. */
function staipa_calculate_total_count($category_id) {
    // Articoli pubblicati nella categoria e nelle sue sottocategorie, contati una volta sola
    // (prima si sommavano i conteggi, e un articolo in due sottocategorie valeva due).
    $q = new WP_Query(array(
        'post_type'      => 'post',
        'post_status'    => 'publish',
        'cat'            => (int) $category_id,
        'fields'         => 'ids',
        'posts_per_page' => 1,
    ));
    return (int) $q->found_posts;
}

function staipa_categories_shortcode($atts) {
    $atts = shortcode_atts(
        array(
            'sort'           => 'COUNT',   // "COUNT" (predefinito) oppure "ALF"
            'cache_duration' => 604800,    // durata massima della copia salvata: 1 settimana
            'pinned'         => '',        // ID o slug delle categorie da fissare in alto, separati da virgola
        'format'         => 'list',    // "list" (predefinito) oppure "dropdown" (tendina)
        'exclude'        => '',        // ID o slug di categorie di primo livello da nascondere, separati da virgola
        ),
        $atts,
        'staipa_categories'
    );

    $sort = strtoupper((string) $atts['sort']) === 'ALF' ? 'ALF' : 'COUNT';

    $cache_key = 'staipa_categories_' . md5(staipa_categories_cache_version() . '|' . $sort . '|' . $atts['pinned'] . '|' . $atts['format'] . '|' . $atts['exclude']);
    $cached    = get_transient($cache_key);
    if (is_string($cached) && $cached !== '') {
        return $cached;
    }

    // 1. Categorie fissate
    $pinned_ids = array();
    foreach (array_filter(array_map('trim', explode(',', (string) $atts['pinned']))) as $pin) {
        if (is_numeric($pin)) {
            $pinned_ids[] = (int) $pin;
        } else {
            $cat = get_category_by_slug($pin);
            if ($cat) {
                $pinned_ids[] = (int) $cat->term_id;
            }
        }
    }

    // 2. Categorie di primo livello con il totale
    $categories = get_categories(array(
        'orderby'    => 'name',
        'parent'     => 0,
        'hide_empty' => false,
    ));

    $map = array();
    foreach ($categories as $category) {
        $map[(int) $category->term_id] = array(
            'category'    => $category,
            'total_count' => staipa_calculate_total_count($category->term_id),
        );
    }

    // 2b. Categorie escluse
    foreach (array_filter(array_map('trim', explode(',', (string) $atts['exclude']))) as $ex) {
        $ex_cat = is_numeric($ex) ? get_category((int) $ex) : get_category_by_slug($ex);
        if ($ex_cat && !is_wp_error($ex_cat)) {
            unset($map[(int) $ex_cat->term_id]);
        }
    }

    // 3. Prima le fissate, nell'ordine indicato
    $pinned_items = array();
    foreach ($pinned_ids as $pid) {
        if (isset($map[$pid])) {
            $pinned_items[] = $map[$pid];
            unset($map[$pid]);
        }
    }

    // 4. Poi le altre
    $other_items = array_values($map);
    if ($sort === 'ALF') {
        usort($other_items, function ($a, $b) {
            return strcmp($a['category']->name, $b['category']->name);
        });
    } else {
        usort($other_items, function ($a, $b) {
            return $b['total_count'] - $a['total_count'];
        });
    }

    // 5a. Tendina: stesso ordine dell'elenco, fissate in un gruppo a parte
    if (strtolower((string) $atts['format']) === 'dropdown') {
        $output = staipa_categories_dropdown_html($pinned_items, $other_items, $sort);
        set_transient($cache_key, $output, max(HOUR_IN_SECONDS, (int) $atts['cache_duration']));
        return $output;
    }

    // 5. HTML
    $output = '<ul class="staipa-categories">';
    foreach (array_merge($pinned_items, $other_items) as $item) {
        $category  = $item['category'];
        $is_pinned = in_array((int) $category->term_id, $pinned_ids, true);

        $output .= '<li' . ($is_pinned ? ' class="staipa-pinned"' : '') . '>';
        $output .= '<a href="' . esc_url(get_category_link($category->term_id)) . '">' . esc_html($category->name) . '</a> (' . (int) $item['total_count'] . ')';

        $subcategories = get_categories(array(
            'child_of' => $category->term_id,
            'orderby'  => $sort === 'ALF' ? 'name' : 'count',
            'order'    => $sort === 'ALF' ? 'ASC' : 'DESC',
        ));

        if (!empty($subcategories)) {
            $output .= '<ul class="staipa-subcategories">';
            foreach ($subcategories as $subcategory) {
                $output .= '<li><a href="' . esc_url(get_category_link($subcategory->term_id)) . '">' . esc_html($subcategory->name) . '</a> (' . (int) $subcategory->count . ')</li>';
            }
            $output .= '</ul>';
        }
        $output .= '</li>';
    }
    $output .= '</ul>';

    set_transient($cache_key, $output, max(HOUR_IN_SECONDS, (int) $atts['cache_duration']));
    return $output;
}
add_shortcode('staipa_categories', 'staipa_categories_shortcode');

/** Opzioni della tendina per le sottocategorie, rientrate per livello. */
function staipa_categories_dropdown_children($parent_id, $depth, $sort) {
    $children = get_categories(array(
        'parent'     => $parent_id,
        'hide_empty' => true,
        'orderby'    => $sort === 'ALF' ? 'name' : 'count',
        'order'      => $sort === 'ALF' ? 'ASC' : 'DESC',
    ));
    $out = '';
    foreach ($children as $child) {
        $out .= '<option value="' . esc_url(get_category_link($child->term_id)) . '">'
            . str_repeat('&nbsp;&nbsp;&nbsp;', $depth) . esc_html($child->name) . ' (' . staipa_calculate_total_count($child->term_id) . ')</option>';
        $out .= staipa_categories_dropdown_children($child->term_id, $depth + 1, $sort);
    }
    return $out;
}

/** Tendina delle categorie: usa le classi del blocco Categorie, così ne eredita lo stile. */
function staipa_categories_dropdown_html($pinned_items, $other_items, $sort) {
    static $n = 0;
    $n++;
    $id = 'staipa-cat-select-' . $n;

    $render = function ($items) use ($sort) {
        $out = '';
        foreach ($items as $item) {
            if ((int) $item['total_count'] < 1) {
                continue;
            }
            $cat  = $item['category'];
            $out .= '<option value="' . esc_url(get_category_link($cat->term_id)) . '">' . esc_html($cat->name) . ' (' . (int) $item['total_count'] . ')</option>';
            $out .= staipa_categories_dropdown_children($cat->term_id, 1, $sort);
        }
        return $out;
    };

    $html  = '<div class="wp-block-categories-dropdown staipa-categories-dropdown">';
    $html .= '<label class="screen-reader-text" for="' . $id . '">Categorie</label>';
    $html .= '<select id="' . $id . '" onchange="if(this.value){window.location.href=this.value;}">';
    $html .= '<option value="">Seleziona una categoria</option>';
    if (!empty($pinned_items)) {
        $html .= '<optgroup label="In evidenza">' . $render($pinned_items) . '</optgroup>';
        $html .= '<optgroup label="Tutte le altre">' . $render($other_items) . '</optgroup>';
    } else {
        $html .= $render($other_items);
    }
    $html .= '</select></div>';
    return $html;
}

/* Stili di base + evidenza delle categorie fissate */
function staipa_categories_styles() {
    echo '<style>
.staipa-categories{list-style-type:none;padding-left:0}
.staipa-categories li{margin-bottom:10px}
.staipa-subcategories{list-style-type:none;padding-left:20px}
.staipa-categories a{text-decoration:none;color:#0073aa}
.staipa-categories a:hover{color:#005177}
.staipa-pinned > a{font-weight:bold}
</style>';
}
add_action('wp_head', 'staipa_categories_styles');

/* Guida rapida nella pagina dei plugin */
add_action('after_plugin_row_' . plugin_basename(__FILE__), function () {
    $cols = isset($GLOBALS['wp_list_table']) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
    ?>
    <tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
        <details style="margin:4px 0 10px 40px">
            <summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
            <p><code>[staipa_categories]</code> elenca le categorie con le sottocategorie, ordinate per numero di articoli.</p>
            <p><code>[staipa_categories sort="ALF"]</code> le ordina in ordine alfabetico.</p>
            <p><code>[staipa_categories pinned="cultura,racconti"]</code> mette in cima queste categorie, nell'ordine scritto (slug o ID separati da virgola).</p>
            <p><code>cache_duration="604800"</code> è la durata massima della copia salvata, in secondi. L'elenco si aggiorna comunque da solo quando pubblichi, togli un articolo o modifichi le categorie.</p>
        </details>
    </td></tr>
    <?php
});
