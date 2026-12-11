<?php
/*
Era il plugin: Staipa RSS Feed Reader
Plugin URI: https://www.staipa.it
Description: Mostra il contenuto di un feed RSS con opzioni di caching, formattazione HTML o testo semplice, immagini, modalità widget compatta, scroll interno, ordinamento personalizzato, gestione separata di autore e data, e pulizia robusta di JSON-LD/schema.org.
Version: 3.6
Author: Stefano Giolo
Author URI: https://www.stefanogiolo.it
License: GPL2
*/

if (!defined('ABSPATH')) exit;

// Limita il numero di parole
function staipa_limit_words($text, $limit) {
    $text = trim($text);

    if ($limit <= 0) {
        return $text;
    }

    $words = preg_split('/\s+/', $text);

    if (count($words) > $limit) {
        return implode(' ', array_slice($words, 0, $limit)) . '...';
    }

    return $text;
}

// Formatta la data in italiano
function staipa_format_date_italian($date) {
    $mesi = array(
        "",
        "Gennaio",
        "Febbraio",
        "Marzo",
        "Aprile",
        "Maggio",
        "Giugno",
        "Luglio",
        "Agosto",
        "Settembre",
        "Ottobre",
        "Novembre",
        "Dicembre"
    );

    $timestamp = strtotime($date);

    if (!$timestamp) {
        return 'Data sconosciuta';
    }

    $giorno = date('j', $timestamp);
    $mese = $mesi[date('n', $timestamp)];
    $anno = date('Y', $timestamp);

    return "$giorno $mese $anno";
}

// Rimuove un eventuale blocco JSON iniziale se è schema.org
function staipa_remove_leading_schema_json($content) {
    if (empty($content)) {
        return '';
    }

    $content = ltrim($content);

    // Deve iniziare con {
    if (substr($content, 0, 1) !== '{') {
        return $content;
    }

    // Deve sembrare davvero uno schema.org JSON-LD
    if (
        stripos(substr($content, 0, 3000), '"@context"') === false ||
        stripos(substr($content, 0, 3000), 'schema.org') === false
    ) {
        return $content;
    }

    $length = strlen($content);
    $depth = 0;
    $in_string = false;
    $escape = false;

    for ($i = 0; $i < $length; $i++) {
        $char = $content[$i];

        if ($in_string) {
            if ($escape) {
                $escape = false;
                continue;
            }

            if ($char === '\\') {
                $escape = true;
                continue;
            }

            if ($char === '"') {
                $in_string = false;
            }

            continue;
        }

        if ($char === '"') {
            $in_string = true;
            continue;
        }

        if ($char === '{') {
            $depth++;
            continue;
        }

        if ($char === '}') {
            $depth--;

            if ($depth === 0) {
                // Rimuove tutto il JSON iniziale
                $content = substr($content, $i + 1);
                return ltrim($content);
            }
        }
    }

    return $content;
}

// Pulisce il contenuto del feed
function staipa_clean_feed_content($content) {
    if (empty($content)) {
        return '';
    }

    // 1. Rimuove eventuale JSON-LD iniziale come nel tuo feed
    $content = staipa_remove_leading_schema_json($content);

    // 2. Rimuove script, style, noscript e commenti HTML
    $content = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $content);
    $content = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $content);
    $content = preg_replace('#<noscript\b[^>]*>.*?</noscript>#is', '', $content);
    $content = preg_replace('/<!--(.|\s)*?-->/', '', $content);

    // 3. Rimuove eventuali frasi finali standard del feed WordPress
    $content = preg_replace('/L\'articolo .*? proviene da .*?\./iu', '', $content);

    // 4. Normalizza un po’ gli spazi
    $content = preg_replace("/(\r\n|\r)/", "\n", $content);
    $content = preg_replace("/\n{3,}/", "\n\n", $content);

    return trim($content);
}

/**
 * Un elemento del feed come array semplice (titolo, link, data, autore, immagini, contenuto),
 * da poter salvare nel database e mostrare anche quando non è più nel feed.
 */
function staipa_rss_record($item) {
    $thumb = '';
    $media_content = $item->get_item_tags(SIMPLEPIE_NAMESPACE_MEDIARSS, 'content');
    if (!empty($media_content[0]['attribs']['']['url'])) {
        $thumb = $media_content[0]['attribs']['']['url'];
    }
    $enclosure = $item->get_enclosure();
    $author_obj = $item->get_author();
    return array(
        'title'     => (string) $item->get_title(),
        'link'      => (string) $item->get_permalink(),
        'date'      => (int) $item->get_date('U'),
        'author'    => $author_obj ? (string) $author_obj->get_name() : '',
        'thumb'     => (string) $thumb,
        'enclosure' => ($enclosure && $enclosure->get_thumbnail()) ? (string) $enclosure->get_thumbnail() : '',
        'content'   => (string) $item->get_content(),
    );
}

// Funzione principale shortcode
function display_rss_feed($atts) {
    $atts = shortcode_atts(
        array(
            'url' => '',
            'items' => 5,
            'cache' => 'true',
            'cache_duration' => 43200,
            'format' => 'html',
            'show_image' => 'true',
            'words_limit' => 50,
            'show_author_date' => 'true', // retrocompatibilità
            'show_author' => '',
            'show_date' => '',
            'widget' => 'false',
            'scroll' => 'false',
            'max_height' => '400',
            'order' => 'desc',
            'link_label' => "Vai all'articolo originale",
            'filtra' => '',
            'ricorda' => 'false',
            'stile' => '',
            'togli_inizio' => '',
            'togli_titolo' => 'false',
            'titolo' => '',
            'se_vuoto' => 'Nessun elemento trovato nel feed RSS.'
        ),
        $atts,
        'staipa_rss_feed'
    );

    if (empty($atts['url'])) {
        return 'Nessun URL specificato per il feed RSS.';
    }

    $items_limit      = max(1, intval($atts['items']));
    $cache_duration   = max(1, intval($atts['cache_duration']));
    $words_limit      = max(0, intval($atts['words_limit']));
    $max_height       = max(100, intval($atts['max_height']));
    $format           = strtolower(trim($atts['format']));
    $order            = strtolower(trim($atts['order']));
    $show_image       = filter_var($atts['show_image'], FILTER_VALIDATE_BOOLEAN);
    $use_cache        = filter_var($atts['cache'], FILTER_VALIDATE_BOOLEAN);
    $is_widget        = filter_var($atts['widget'], FILTER_VALIDATE_BOOLEAN);
    $is_scrollable    = filter_var($atts['scroll'], FILTER_VALIDATE_BOOLEAN);
    $show_author_date = filter_var($atts['show_author_date'], FILTER_VALIDATE_BOOLEAN);

    if (!in_array($format, array('html', 'plain'), true)) {
        $format = 'html';
    }

    if (!in_array($order, array('asc', 'desc'), true)) {
        $order = 'desc';
    }

    // Retrocompatibilità
    if ($atts['show_author'] === '' && $atts['show_date'] === '') {
        $show_author = $show_author_date;
        $show_date   = $show_author_date;
    } else {
        $show_author = ($atts['show_author'] === '')
            ? $show_author_date
            : filter_var($atts['show_author'], FILTER_VALIDATE_BOOLEAN);

        $show_date = ($atts['show_date'] === '')
            ? $show_author_date
            : filter_var($atts['show_date'], FILTER_VALIDATE_BOOLEAN);
    }

    // In widget è meglio plain
    if ($is_widget && $format === 'html') {
        $format = 'plain';
    }

    $cache_key = 'rss_feed_' . md5(serialize(array(
        'url' => $atts['url'],
        'items' => $items_limit,
        'cache_duration' => $cache_duration,
        'format' => $format,
        'show_image' => $show_image,
        'words_limit' => $words_limit,
        'show_author_date' => $show_author_date,
        'show_author' => $show_author,
        'show_date' => $show_date,
        'widget' => $is_widget,
        'scroll' => $is_scrollable,
        'max_height' => $max_height,
        'order' => $order,
            'link_label' => (string) $atts['link_label'],
        'filtra' => (string) $atts['filtra'],
        'ricorda' => (string) $atts['ricorda'],
        'stile' => (string) $atts['stile'],
        'togli_inizio' => (string) $atts['togli_inizio'],
        'togli_titolo' => (string) $atts['togli_titolo'],
        'titolo' => (string) $atts['titolo'],
        'se_vuoto' => (string) $atts['se_vuoto']
    )));
    // titolo="…": titolo della sezione, mostrato solo se ci sono articoli. se_vuoto="": senza articoli non mostra niente.
    $titolo_sezione = trim((string) $atts['titolo']);
    $se_vuoto = (string) $atts['se_vuoto'];
    // togli_titolo="true": se il testo dell'articolo comincia con il suo stesso titolo, il titolo ripetuto si toglie.
    $togli_titolo = filter_var($atts['togli_titolo'], FILTER_VALIDATE_BOOLEAN);
    // stile="schede": ogni articolo in una scheda, con titoli più piccoli dei titoli della pagina.
    $is_schede = strtolower(trim((string) $atts['stile'])) === 'schede';
    // togli_inizio="…": frase da togliere se il testo dell'articolo comincia così (es. la firma che alcuni feed mettono nel testo).
    $togli_inizio = trim((string) $atts['togli_inizio']);
    $filtra = trim((string) $atts['filtra']);
    // Con un filtro gli articoli trovati si ricordano sempre; senza, solo se richiesto (ricorda="true").
    $ricorda = $filtra !== '' || filter_var($atts['ricorda'], FILTER_VALIDATE_BOOLEAN);

    if ($use_cache) {
        $cached_feed = get_transient($cache_key);
        if ($cached_feed !== false) {
            return $cached_feed;
        }
    }

    include_once(ABSPATH . WPINC . '/feed.php');

    // Durata della cache di SimplePie solo per questo feed (prima il filtro restava attivo per tutta la pagina).
    $staipa_lifetime = function () use ($cache_duration) { return $cache_duration; };
    add_filter('wp_feed_cache_transient_lifetime', $staipa_lifetime);
    $rss = fetch_feed($atts['url']);
    remove_filter('wp_feed_cache_transient_lifetime', $staipa_lifetime);

    if (is_wp_error($rss)) {
        // Feed irraggiungibile: mostriamo l'ultima copia buona e riproviamo tra 30 minuti,
        // invece di ritentare (e aspettare) a ogni pagina generata.
        $last_good = (string) get_option('staipa_rss_last_' . md5($cache_key), '');
        $error_out = $last_good !== '' ? $last_good : ($se_vuoto === '' ? '' : 'Errore nel recupero del feed RSS.');
        if ($use_cache) {
            set_transient($cache_key, $error_out, 30 * MINUTE_IN_SECONDS);
        }
        return $error_out;
    }

    $total_items = $rss->get_item_quantity();

    // Gli elementi del feed diventano semplici array: così si possono filtrare e ricordare.
    $records = array();
    foreach ($rss->get_items(0, $total_items) as $item) {
        $records[] = staipa_rss_record($item);
    }

    if ($filtra !== '') {
        // Solo gli articoli che contengono la frase (titolo o testo).
        $records = array_values(array_filter($records, function ($r) use ($filtra) {
            return stripos(wp_strip_all_tags($r['title'] . ' ' . $r['content']), $filtra) !== false;
        }));
    }

    if ($ricorda) {
        // Gli articoli trovati restano salvati: il feed mostra solo gli ultimi post, così i più vecchi non spariscono.
        $memoria_key = 'staipa_rss_match_' . md5($atts['url'] . '|' . $filtra);
        $memoria = get_option($memoria_key, array());
        $memoria = is_array($memoria) ? $memoria : array();
        foreach ($records as $r) {
            $memoria[$r['link']] = $r;
        }
        uasort($memoria, function ($a, $b) {
            return $b['date'] <=> $a['date'];
        });
        $memoria = array_slice($memoria, 0, 200, true);
        update_option($memoria_key, $memoria, false);
        $records = array_values($memoria);
    }

    if (empty($records)) {
        return $se_vuoto === '' ? '' : '<div class="rss-feed">' . esc_html($se_vuoto) . '</div>';
    }

    if ($order === 'asc') {
        $records = array_slice(array_reverse($records), 0, $items_limit);
    } else {
        $records = array_slice($records, 0, $items_limit);
    }

    $wrapper_classes = array('rss-feed');

    if ($is_widget) {
        $wrapper_classes[] = 'rss-feed-widget';
    }

    if ($is_widget && $is_scrollable) {
        $wrapper_classes[] = 'rss-scrollable';
    }

    if ($is_schede && !$is_widget) {
        $wrapper_classes[] = 'rss-feed-schede';
    }

    $output = '';
    if ($titolo_sezione !== '') {
        $output .= '<h2 class="wp-block-heading rss-feed-titolo">' . esc_html($titolo_sezione) . '</h2>';
    }
    $output .= '<div class="' . esc_attr(implode(' ', $wrapper_classes)) . '"';

    if ($is_widget && $is_scrollable) {
        $output .= ' style="max-height:' . esc_attr($max_height) . 'px;"';
    }

    $output .= '>';

    foreach ($records as $item) {
        $item_classes = array('rss-item');

        if ($is_widget) {
            $item_classes[] = 'rss-item-widget';
        }

        $output .= '<div class="' . esc_attr(implode(' ', $item_classes)) . '">';

        $title = $item['title'];
        $permalink = $item['link'];

        $output .= '<h3 class="rss-title"><a href="' . esc_url($permalink) . '">' . esc_html($title) . '</a></h3>';

        // Immagine principale da media:content
        $thumbnail = $item['thumb'];

        if ($show_image && !empty($thumbnail)) {
            $output .= '<div class="rss-featured-image"><img src="' . esc_url($thumbnail) . '" alt="' . esc_attr($title) . '" loading="lazy" /></div>';
        }

        // Meta autore/data
        if ($show_author || $show_date) {
            $meta_parts = array();

            if ($show_author) {
                $author = $item['author'] !== '' ? $item['author'] : 'Autore sconosciuto';
                $meta_parts[] = 'di ' . esc_html($author);
            }

            if ($show_date) {
                $pub_date = $item['date'] ? staipa_format_date_italian(gmdate('Y-m-d H:i:s', $item['date'])) : 'Data sconosciuta';
                $meta_parts[] = esc_html($pub_date);
            }

            $output .= '<p class="rss-meta">' . implode(' - ', $meta_parts) . '</p>';
        }

        // Immagine enclosure solo se non c’è già la thumbnail
        if ($show_image && empty($thumbnail) && $item['enclosure'] !== '') {
            $output .= '<div class="rss-image"><img src="' . esc_url($item['enclosure']) . '" alt="' . esc_attr($title) . '" loading="lazy" /></div>';
        }

        $raw_content = $item['content'];
        $clean_content = staipa_clean_feed_content($raw_content);

        if ($togli_inizio !== '') {
            // Toglie la frase solo se è all'inizio del testo (dopo eventuali tag di apertura).
            $clean_content = preg_replace('/^((?:\s*<[^>]+>)*)\s*' . preg_quote($togli_inizio, '/') . '[\s,:.\-–—]*/iu', '$1', $clean_content, 1);
        }

        if ($togli_titolo && $title !== '') {
            // Il titolo può arrivare scritto in modi diversi (entità HTML, apostrofi tipografici): si provano tutte le forme.
            $forme = array_unique(array_filter(array(
                $title,
                html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                esc_html($title),
                wptexturize($title),
            )));
            foreach ($forme as $forma) {
                $nuovo = preg_replace('/^((?:\s*<[^>]+>)*)\s*' . preg_quote($forma, '/') . '\s*/iu', '$1', $clean_content, 1, $fatti);
                if ($fatti) {
                    $clean_content = $nuovo;
                    break;
                }
            }
        }

        if ($format === 'html' && !$is_widget) {
            $output .= '<div class="rss-content">' . wp_kses_post($clean_content) . '</div>';
        } else {
            // Uno spazio dopo paragrafi e a capo, perché le parole di righe diverse non si attacchino.
            $plain_text = wp_strip_all_tags(preg_replace('#(</(p|div|h[1-6]|li|blockquote)>|<br\s*/?>)#i', '$1 ', $clean_content));
            $plain_text = trim(preg_replace('/\s+/u', ' ', $plain_text));
            $plain_text = html_entity_decode($plain_text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $plain_text_limited = staipa_limit_words($plain_text, $words_limit);
            $output .= '<div class="rss-content">' . esc_html($plain_text_limited) . '</div>';
        }

        $output .= '<p class="rss-read-more"><a href="' . esc_url($permalink) . '" target="_blank" rel="noopener noreferrer">' . esc_html($atts['link_label']) . '</a></p>';

        $output .= '</div>';
    }

    $output .= '</div>';

    if ($use_cache) {
        set_transient($cache_key, $output, $cache_duration);
    }

    // Ultima copia buona, usata se il feed in futuro non risponde.
    update_option('staipa_rss_last_' . md5($cache_key), $output, false);

    return $output;
}

// CSS
function staipa_rss_feed_styles() {
    echo '
    <style>
        .rss-feed {
            width: 100%;
        }

        .rss-item {
            margin-bottom: 30px;
            padding: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
            box-shadow: none;
            box-sizing: border-box;
            color: inherit;
        }

        .rss-title {
            margin-top: 0;
            margin-bottom: 12px;
            line-height: 1.3;
            color: inherit;
        }

        .rss-title a {
            text-decoration: none;
            color: inherit;
        }

        .rss-meta {
            font-size: 0.95em;
            opacity: 0.9;
            margin-bottom: 12px;
            color: inherit;
        }

        .rss-content {
            line-height: 1.6;
            color: inherit;
        }

        .rss-content a {
            color: inherit;
        }

        .rss-read-more {
            margin-top: 15px;
            margin-bottom: 0;
        }

        .rss-read-more a {
            color: inherit;
        }

        .rss-featured-image img,
.rss-image img,
.rss-content img {
            max-width: 100% !important;
            height: auto !important;
            display: block !important;
            margin: 0 auto 15px auto !important;
            border-radius: 20px !important;
        }

/* Immagini in evidenza di tutto il sito: angoli arrotondati (scelta voluta, non riguarda solo il feed) */
img.wp-post-image {
            max-width: 100% !important;
            height: auto !important;
            display: block !important;
            margin: 0 auto 15px auto !important;
            border-radius: 20px !important;
        }

        .rss-feed-titolo {
            margin: 30px 0 20px;
        }

        /* stile="schede" */
        .rss-feed-schede {
            display: grid;
            gap: 16px;
        }

        .rss-feed-schede .rss-item {
            margin: 0;
            padding: 18px 22px;
            border: 1px solid rgba(127,127,127,0.25);
            border-radius: 14px;
            background: rgba(127,127,127,0.04);
        }

        .rss-feed-schede .rss-item .rss-title {
            font-size: 1.3rem !important;
            line-height: 1.3 !important;
            margin: 0 0 4px !important;
        }

        .rss-feed-schede .rss-meta {
            font-size: 0.875rem;
            opacity: 0.7;
            margin: 0 0 8px;
        }

        .rss-feed-schede .rss-content {
            font-size: 1rem;
        }

        .rss-feed-schede .rss-read-more {
            margin-top: 10px;
            font-size: 0.95rem;
        }

        .rss-feed-widget {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            width: 100%;
        }

        .rss-item-widget {
            flex: 1 1 220px;
            max-width: 100%;
            padding: 14px;
            margin-bottom: 0;
            border: 1px solid #e5e5e5;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            background: #fff;
            box-sizing: border-box;
            color: #444;
        }

        .rss-item-widget .rss-title {
            font-size: 1rem;
            margin-bottom: 8px;
            color: #222;
        }

        .rss-item-widget .rss-title a {
            color: inherit;
        }

        .rss-item-widget .rss-meta {
            font-size: 0.8rem;
            margin-bottom: 8px;
            color: #666;
            opacity: 1;
        }

        .rss-item-widget .rss-content {
            font-size: 0.92rem;
            line-height: 1.45;
            color: #666;
        }

        .rss-item-widget .rss-content a {
            color: inherit;
        }

        .rss-item-widget .rss-read-more {
            margin-top: 10px;
            font-size: 0.9rem;
        }

        .rss-item-widget .rss-read-more a {
            color: inherit;
        }

        .rss-feed-widget .rss-featured-image img,
        .rss-feed-widget .rss-image img,
        .rss-feed-widget .rss-content img {
            border-radius: 14px !important;
            margin-bottom: 10px !important;
        }

        .rss-feed-widget.rss-scrollable {
            display: block;
            overflow-y: auto;
            overflow-x: hidden;
            padding-right: 6px;
            scrollbar-width: thin;
        }

        .rss-feed-widget.rss-scrollable .rss-item-widget {
            display: block;
            width: 100%;
            margin-bottom: 12px;
        }

        .rss-feed-widget.rss-scrollable .rss-item-widget:last-child {
            margin-bottom: 0;
        }

        @media (max-width: 900px) {
            .rss-feed-widget:not(.rss-scrollable) .rss-item-widget {
                flex: 1 1 calc(50% - 6px);
            }
        }

        @media (max-width: 600px) {
            .rss-feed-widget:not(.rss-scrollable) .rss-item-widget {
                flex: 1 1 100%;
            }
        }
    </style>
    ';
}
add_action('wp_head', 'staipa_rss_feed_styles');

// Registrazione shortcode
function register_rss_feed_shortcode() {
    add_shortcode('staipa_rss_feed', 'display_rss_feed');
}
add_action('init', 'register_rss_feed_shortcode');

/* Guida rapida nella pagina dei plugin */
add_action('after_plugin_row_' . plugin_basename(__FILE__), 'staipa_rss_feed_guide_row');
function staipa_rss_feed_guide_row() {
    $cols = isset($GLOBALS['wp_list_table']) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
    ?>
    <tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
        <details style="margin:4px 0 10px 40px">
            <summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
            <p><code>[staipa_rss_feed url="https://sito.it/feed/" items="3"]</code> mostra gli ultimi articoli di un feed.</p>
            <p><strong>Aspetto:</strong> <code>format="html"</code> testo completo, <code>format="plain"</code> testo semplice tagliato a <code>words_limit="50"</code> parole; <code>show_image="false"</code> senza immagini; <code>show_author="false"</code> e <code>show_date="false"</code> nascondono autore e data; <code>order="asc"</code> dal più vecchio.</p>
            <p><strong>Riquadro compatto:</strong> <code>widget="true"</code> mostra schede piccole; con <code>scroll="true" max_height="400"</code> diventano una colonna scorrevole.</p>
            <p><strong>Solo alcuni articoli:</strong> <code>filtra="Stefano Giolo"</code> mostra solo gli articoli che contengono quella frase nel titolo o nel testo. Gli articoli trovati restano salvati sul sito, così compaiono anche quando non sono più tra gli ultimi del feed (utile per raccogliere i propri pezzi in una pubblicazione con più autori). Senza filtro, <code>ricorda="true"</code> fa lo stesso con tutti gli articoli del feed (es. il feed della propria pagina autore).</p>
            <p><strong>Schede:</strong> <code>stile="schede"</code> mette ogni articolo in una scheda con un bordo leggero e titoli più piccoli, così si distinguono dai titoli della pagina. <code>togli_inizio="di Mario Rossi"</code> toglie quella frase se il testo dell'articolo comincia così (alcuni feed mettono la firma dentro il testo). <code>togli_titolo="true"</code> toglie il titolo quando il testo dell'articolo lo ripete all'inizio (es. poesie con il titolo dentro il testo).</p>
            <p><strong>Sezione che compare solo se piena:</strong> <code>titolo="Esercizi"</code> mostra un titolo sopra gli articoli, solo se ce ne sono; <code>se_vuoto=""</code> non mostra niente quando il feed è vuoto (di serie compare "Nessun elemento trovato nel feed RSS.").</p>
            <p><strong>Cache:</strong> <code>cache_duration="43200"</code> secondi (12 ore). Se le pagine del sito sono già in cache, valori bassi non servono: il contenuto resta quello salvato nella pagina. Se il feed non risponde viene mostrata l'ultima copia buona e si riprova dopo 30 minuti.</p>
        </details>
    </td></tr>
    <?php
}
?>
