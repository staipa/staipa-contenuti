<?php
/*
Era il plugin: Staipa Custom Category Block
Description: Un plugin che mostra gli articoli più recenti di una o più categorie selezionate tramite shortcode, disposti in una tabella responsive.
Version: 1.7
Author: Stefano Giolo
*/

if (!defined('ABSPATH')) {
    exit; // Impedisce l'accesso diretto ai file
}

// Funzione per generare lo shortcode
function staipa_custom_category_shortcode($atts) {
    // Imposta gli attributi di default
    $atts = shortcode_atts(array(
        'categories' => '',  // Una lista di ID di categorie separati da virgole
        'days' => 7,  // Numero di giorni di articoli recenti
    ), $atts, 'staipa_category');

    // Sanitizza e prepara i dati
    $categories = array_map('intval', explode(',', $atts['categories']));
    $days = intval($atts['days']);

    if (empty($categories)) {
        return ''; // Non mostra nulla se non ci sono categorie
    }

    // Query per ottenere i post
    /*$args = array(
        'category__in' => $categories,
        'date_query' => array(
            array(
                'after' => "$days days ago",
            ),
        ),
        'posts_per_page' => -1,
    );*/
    
    $args = array(
        'category__in' => $categories,
        'date_query' => array(
            array(
                'after' => date('Y-m-d', strtotime("-$days days")), // Data esatta di $days giorni fa
                'inclusive' => true,  // Include anche la data odierna
            ),
        ),
        'posts_per_page' => -1,
    );

    $query = new WP_Query($args);

    // Se non ci sono post, non restituisce nulla
    if (!$query->have_posts()) {
        return ''; // Non mostra nulla se non ci sono articoli
    }

    // Recupera i nomi delle categorie
    $category_names = array();
    foreach ($categories as $category_id) {
        $category = get_category($category_id);
        if ($category) {
            $category_names[] = $category->name;
        }
    }

    // Genera il titolo dinamico
    $title = '';
    if (count($category_names) == 1) {
        $title = '<h2>' . esc_html($category_names[0]) . '</h2>';
    } elseif (count($category_names) > 1) {
        $title = '<h2>' . implode(', ', array_map('esc_html', $category_names)) . '</h2>';
    }

    // Inizializza l'output con il titolo, fuori dal div degli articoli
    $output = $title;
    $output .= '<div class="staipa-category-posts">';
    while ($query->have_posts()) {
        $query->the_post();
        
        // Inizializza i dati dell'articolo
        $title = esc_html(get_the_title());
        $link = esc_url(get_permalink());
        $excerpt = esc_html(get_the_excerpt());
        $featured_image = get_the_post_thumbnail(null, 'medium'); // Immagine in evidenza (dimensione media)

        // Struttura HTML per ogni articolo
        $output .= '<div class="staipa-post">';
        $output .= '<h2><a href="' . $link . '">' . $title . '</a></h2>'; // Titolo con link
        if ($featured_image) {
            $output .= '<div class="staipa-featured-image">' . $featured_image . '</div>'; // Immagine in evidenza
        }
        $output .= '<div class="staipa-excerpt">' . $excerpt . '</div>'; // Riassunto
        $output .= '<a class="staipa-read-more" href="' . $link . '">Continua a leggere</a>'; // Pulsante "Continua a leggere"
        $output .= '</div>';
    }
    $output .= '</div>';

    wp_reset_postdata();

    // Il CSS serve solo quando lo shortcode mostra davvero degli articoli
    wp_enqueue_style('staipa-category-style', plugins_url('style.css', __FILE__), array(), (string) filemtime(__DIR__ . '/style.css'));
    return $output;
}

// Funzione per includere il file CSS
function staipa_custom_category_enqueue_styles() {
    // Prima il CSS veniva caricato su tutte le pagine: ora lo carica lo shortcode, solo quando serve.
    wp_register_style('staipa-category-style', plugins_url('style.css', __FILE__), array(), (string) filemtime(__DIR__ . '/style.css'));
}

// Aggiungi l'azione per includere il CSS solo nelle pagine del frontend
add_action('wp_enqueue_scripts', 'staipa_custom_category_enqueue_styles');

// Registrazione dello shortcode
add_shortcode('staipa_category', 'staipa_custom_category_shortcode');


/* Guida rapida nella pagina dei plugin */
add_action('after_plugin_row_' . plugin_basename(__FILE__), 'staipa_custom_category_guide_row');
function staipa_custom_category_guide_row() {
    $cols = isset($GLOBALS['wp_list_table']) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
    ?>
    <tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
        <details style="margin:4px 0 10px 40px">
            <summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
            <p><code>[staipa_category categories="12,34" days="7"]</code> mostra gli articoli delle categorie indicate (ID separati da virgola) pubblicati negli ultimi giorni, con titolo, immagine, riassunto e "Continua a leggere".</p>
            <p>Se nel periodo non ci sono articoli non mostra nulla, nemmeno il titolo. Il titolo della sezione è il nome della categoria (o delle categorie).</p>
            <p>Si usa nel template della home: <code>[staipa_category categories="1767" days="2"]</code>.</p>
        </details>
    </td></tr>
    <?php
}
