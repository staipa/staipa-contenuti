<?php
/**
 * Era il plugin: Staipa Video Cards (Local) — Classic
 * Description: Griglia automatica (immagine locale + titolo sotto + bottone) da playlist, canale o singoli video YouTube. Nessun iframe né script esterno. Shortcode: [staipa_video_cards].
 * Version: 1.2.0
 * Author: Stefano Giolo
 * Text Domain: staipa-video-cards-classic
 */

if ( ! defined('ABSPATH') ) exit;

final class Staipa_Video_Cards_Classic {
    const CACHE_DIR = 'staipa-video-cards';

    /** Dopo un errore di YouTube aspettiamo prima di riprovare, per non rallentare ogni pagina. */
    const RETRY_AFTER = 30 * MINUTE_IN_SECONDS;

    /** Controllo giornaliero delle miniature: età oltre cui ricontrollarle e quante al giorno al massimo. */
    const CRON_HOOK      = 'svc_refresh_thumbs';
    const THUMB_MAX_AGE  = 30 * DAY_IN_SECONDS;
    const THUMB_PER_RUN  = 10;

    private static $printed_css = false;

    public function __construct() {
        add_shortcode('staipa_video_cards', [$this, 'shortcode']);
        add_action('after_plugin_row_' . plugin_basename(__FILE__), [$this, 'guide_row']);

        // Controllo giornaliero delle miniature
        add_action(self::CRON_HOOK, [$this, 'refresh_old_thumbs']);
        add_action('init', [$this, 'schedule']);
        register_deactivation_hook(__FILE__, [__CLASS__, 'unschedule']);

        // Svuota cache dalla pagina dei plugin
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'action_links']);
        add_action('admin_post_svc_flush', [$this, 'flush']);
        add_action('admin_notices', [$this, 'flush_notice']);
    }

    /**
     * Numero di "generazione" della cache: fa parte del nome di ogni dato salvato.
     * Svuotare la cache vuol dire aumentarlo: i dati vecchi non vengono più letti
     * e scadono da soli. Funziona anche con la cache a oggetti (SQLite) di stefanogiolo.
     */
    private function gen(){
        return (int) get_option('svc_cache_gen', 1);
    }

    /** Shortcode
     * [staipa_video_cards
     *   source="playlist|channel|video"
     *   id="PLxxxx | UCxxxx | dQw4w9WgXcQ[,ID2,ID3]"
     *   count="6"
     *   columns="1" columns_md="3" columns_lg="4"
     *   radius="12"
     *   button="Apri su YouTube"
     *   accent="#2aa8e8"
     *   class="custom-class"]
     */
    public function shortcode($atts){
        $a = shortcode_atts([
            'source'     => 'playlist', // playlist | channel | video
            'id'         => '',
            'count'      => 6,
            'columns'    => 2,
            'columns_md' => 3,
            'columns_lg' => 4,
            'radius'     => 12,
            'button'     => 'Apri su YouTube',
            'accent'     => '',   // vuoto = pulsante uguale ai pulsanti del tema
            'class'      => '',
        ], $atts, 'staipa_video_cards');

        $source = in_array($a['source'], ['playlist','channel','video'], true) ? $a['source'] : 'playlist';
        $id     = sanitize_text_field($a['id']);
        $count  = max(1, (int) $a['count']);
        if ( ! $id ) return '';

        if ( $source === 'video' ) {
            // id può essere uno o più ID separati da virgola o spazi
            $ids   = preg_split('~[\s,]+~', $id, -1, PREG_SPLIT_NO_EMPTY);
            $items = $this->fetch_video_items($ids, $count);
        } else {
            $items = $this->fetch_items($source, $id, $count);
        }
        if ( empty($items) ) return '';

        // Senza "accent" (o con il vecchio azzurro predefinito, che aveva poco contrasto)
        // il pulsante usa lo stile dei pulsanti del tema, come gli altri del sito.
        $accent       = strtolower(trim((string) $a['accent']));
        $theme_button = ($accent === '' || $accent === '#2aa8e8' || $accent === '2aa8e8');

        $style = sprintf(
            '--svc-cols:%d;--svc-cols-md:%d;--svc-cols-lg:%d;--svc-radius:%dpx;--svc-padding:56.25%%;',
            (int) $a['columns'], (int) $a['columns_md'], (int) $a['columns_lg'],
            max(0, (int) $a['radius'])
        );
        if ( ! $theme_button ) {
            $style .= '--svc-accent:' . esc_attr( $this->hex($accent) ) . ';';
        } else {
            // Lo stile dei pulsanti del tema viene caricato da WordPress solo nelle pagine
            // che contengono un blocco Pulsante: lo chiediamo esplicitamente.
            wp_enqueue_style('wp-block-button');
        }

        ob_start();

        // CSS minimale, stampato una sola volta per pagina
        if ( ! self::$printed_css ) {
            self::$printed_css = true;
            echo '<style>
.svc-grid{display:grid;gap:1rem;grid-template-columns:repeat(var(--svc-cols,2),minmax(0,1fr))}
@media(min-width:640px){.svc-grid{grid-template-columns:repeat(var(--svc-cols-md,3),minmax(0,1fr))}}
@media(min-width:1024px){.svc-grid{grid-template-columns:repeat(var(--svc-cols-lg,4),minmax(0,1fr))}}
.svc-item{display:flex;flex-direction:column}
.svc-card{display:block;text-decoration:none;border-radius:var(--svc-radius,12px);overflow:hidden}
.svc-media{position:relative;display:block;width:100%;background:#000;border-radius:var(--svc-radius,12px);overflow:hidden}
.svc-media::before{content:"";display:block;padding-bottom:var(--svc-padding,56.25%)}
.svc-media img,.svc-ph{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block;border-radius:var(--svc-radius,12px)}
.svc-ph{background:linear-gradient(135deg,#222,#111)}
.svc-title{font-weight:600;margin:.4rem 0 0;text-align:center}
.svc-under{margin:auto 0 0;padding-top:.6rem;text-align:center}
.svc-btn{display:inline-block;text-decoration:none}
.svc-under.wp-block-button .svc-btn{height:auto;margin:0;padding-left:clamp(.8em,12%,calc(1.333em + 2px));padding-right:clamp(.8em,12%,calc(1.333em + 2px))}
.svc-grid p:empty,.svc-grid br{display:none}
.svc-item{background:#212121;border-radius:20px;padding:14px;transition:transform .2s ease}
.svc-item:hover{transform:translateY(-3px)}
.svc-card,.svc-card:hover{color:#fff;text-decoration:none}
.svc-media img{transition:transform .35s ease}
.svc-card:hover .svc-media img{transform:scale(1.04)}
.svc-play{position:absolute;left:50%;top:50%;width:54px;height:54px;margin:-27px 0 0 -27px;border-radius:50%;background:rgba(0,0,0,.62);transition:background-color .2s ease}
.svc-play::after{content:"";position:absolute;left:21px;top:16px;border-style:solid;border-width:11px 0 11px 18px;border-color:transparent transparent transparent #fff}
.svc-card:hover .svc-play{background:#e62117}
.svc-grid .svc-title{display:block;text-align:left;font-family:Oswald,sans-serif;font-weight:500;font-size:1.05rem;line-height:1.3;margin:.85rem 2px 2px;color:#fff}
.svc-btn-accent{padding:.4rem .75rem;border-radius:999px;background:var(--svc-accent);color:#fff}
.svc-btn-accent:hover{opacity:.9}
'.$this->hover_css().'</style>';
        }

        $grid_class = 'svc-grid ' . sanitize_html_class($a['class']);
        echo '<div class="'.esc_attr(trim($grid_class)).'" style="'.esc_attr($style).'">';
        foreach ( $items as $it ){
            $vid   = sanitize_text_field($it['id']);
            $title = sanitize_text_field($it['title']);
            $thumb = $this->local_thumb($vid);
            $href  = 'https://www.youtube.com/watch?v=' . rawurlencode($vid);

            echo '<div class="svc-item">';
            echo '<a class="svc-card" href="'.esc_url($href).'" target="_blank" rel="noopener nofollow" aria-label="'.esc_attr($title).'">';
            echo '<span class="svc-media">';
            if ( $thumb ){
                // width/height: il browser riserva subito lo spazio giusto
                echo '<img src="'.esc_url($thumb).'" alt="'.esc_attr($title).'" width="480" height="360" loading="lazy" decoding="async" />';
            } else {
                echo '<span class="svc-ph"></span>';
            }
            echo '<span class="svc-play" aria-hidden="true"></span>';
            echo '</span>';
            // Il titolo sta dentro il link: si clicca tutta la scheda.
            echo '<span class="svc-title">'.esc_html($title).'</span>';
            echo '</a>';
            if ( $a['button'] === '' ) {
                // Nessun pulsante: la scheda intera e gia un link.
            } elseif ( $theme_button ) {
                // Stesse classi dei pulsanti creati con l'editor: colori, carattere e forma arrivano dal tema.
                echo '<div class="svc-under wp-block-button"><a class="svc-btn wp-block-button__link has-background-color has-text-color has-link-color wp-element-button" href="'.esc_url($href).'" target="_blank" rel="noopener nofollow">'.esc_html($a['button']).'</a></div>';
            } else {
                echo '<div class="svc-under"><a class="svc-btn svc-btn-accent" href="'.esc_url($href).'" target="_blank" rel="noopener nofollow">'.esc_html($a['button']).'</a></div>';
            }
            echo '</div>';
        }
        echo '</div>';

        return ob_get_clean();
    }

    /**
     * Playlist o canale (feed RSS di YouTube).
     * Copia fresca per 6 ore; se YouTube non risponde si usa l'ultima copia buona
     * e si riprova dopo 30 minuti, invece che a ogni pagina.
     */
    private function fetch_items($source, $id, $max){
        $max   = max(1, (int)$max);
        $hash  = md5($source.'|'.$id.'|'.$this->gen());
        $key   = 'svc_classic_' . $hash;
        $last  = 'svc_classic_last_' . md5($source.'|'.$id); // ultima copia buona: resta anche dopo uno svuotamento
        $retry = 'svc_classic_retry_' . $hash;

        $cached = get_transient($key);
        if ( is_array($cached) && $cached ) return array_slice($cached, 0, $max);

        $fallback = get_option($last, []);
        if ( get_transient($retry) ) {
            return is_array($fallback) ? array_slice($fallback, 0, $max) : [];
        }

        $out = $this->download_feed($source, $id);

        if ( empty($out) ) {
            set_transient($retry, 1, self::RETRY_AFTER);
            return is_array($fallback) ? array_slice($fallback, 0, $max) : [];
        }

        set_transient($key, $out, 6 * HOUR_IN_SECONDS);
        update_option($last, $out, false);
        return array_slice($out, 0, $max);
    }

    /** Scarica e legge il feed. Prende fino a 15 video, il massimo del feed di YouTube. */
    private function download_feed($source, $id){
        $url = ($source === 'channel')
            ? 'https://www.youtube.com/feeds/videos.xml?channel_id='.rawurlencode($id)
            : 'https://www.youtube.com/feeds/videos.xml?playlist_id='.rawurlencode($id);

        $res = wp_remote_get($url, ['timeout'=>8,'headers'=>['User-Agent'=>'StaipaVideoCardsClassic/1.2']]);
        if ( is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200 ) return [];

        $body = wp_remote_retrieve_body($res);
        if ( ! $body ) return [];

        $out = [];

        if ( function_exists('simplexml_load_string') ) {
            $xml = @simplexml_load_string($body);
            if ( $xml && isset($xml->entry) ) {
                $ns = $xml->getNamespaces(true);
                foreach ( $xml->entry as $entry ) {
                    $title = isset($entry->title) ? (string)$entry->title : '';
                    $vid   = '';
                    if ( isset($ns['yt']) ) {
                        $yt = $entry->children($ns['yt']);
                        if ( ! empty($yt->videoId) ) $vid = (string)$yt->videoId;
                    }
                    if ( $vid ) $out[] = ['id'=>$vid,'title'=>$title];
                }
            }
        }

        // Riserva se SimpleXML non c'è
        if ( empty($out) && preg_match_all('~<entry>.*?<yt:videoId>([^<]+)</yt:videoId>.*?<title>([^<]+)</title>.*?</entry>~is', $body, $m) ) {
            for ($i = 0; $i < count($m[1]); $i++){
                $vid   = trim($m[1][$i]);
                $title = trim(html_entity_decode($m[2][$i], ENT_QUOTES | ENT_XML1, 'UTF-8'));
                if ($vid) $out[] = ['id' => $vid, 'title' => $title];
            }
        }

        return $out;
    }

    /**
     * Sorgente "video": uno o più ID, con il titolo preso da oEmbed.
     * Il titolo viene conservato 30 giorni: prima veniva richiesto a YouTube a ogni pagina.
     */
    private function fetch_video_items($ids, $max){
        $out = [];
        if ( ! is_array($ids) || empty($ids) ) return $out;

        foreach ($ids as $vid){
            $vid = trim($vid);
            if ( ! $vid ) continue;
            $out[] = ['id'=>$vid,'title'=>$this->video_title($vid)];
            if ( count($out) >= $max ) break;
        }
        return $out;
    }

    private function video_title($vid){
        $key   = 'svc_title_' . md5($vid.'|'.$this->gen());
        $title = get_transient($key);
        if ( is_string($title) && $title !== '' ) return $title;

        $oembed = add_query_arg([
            'url'    => 'https://www.youtube.com/watch?v=' . rawurlencode($vid),
            'format' => 'json',
        ], 'https://www.youtube.com/oembed');

        $res = wp_remote_get($oembed, ['timeout'=>6,'headers'=>['User-Agent'=>'StaipaVideoCardsClassic/1.2']]);
        if ( ! is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200 ){
            $json = json_decode(wp_remote_retrieve_body($res), true);
            if ( is_array($json) && ! empty($json['title']) ) {
                set_transient($key, $json['title'], 30 * DAY_IN_SECONDS);
                return $json['title'];
            }
        }

        // Titolo non disponibile: titolo generico, si riprova tra 30 minuti.
        set_transient($key, 'Video YouTube', self::RETRY_AFTER);
        return 'Video YouTube';
    }

    /**
     * Miniatura salvata in locale. Viene scaricata la prima volta che serve;
     * poi il controllo giornaliero la ricontrolla ogni 30 giorni.
     * L'indirizzo contiene un'impronta del file (?v=...): se l'immagine cambia,
     * cambia anche l'indirizzo e Cloudflare e i browser sono costretti a riprenderla.
     */
    private function local_thumb($video_id){
        $file = sanitize_file_name($video_id).'.jpg';
        $path = $this->cache_dir().$file;

        if ( ! ( file_exists($path) && filesize($path) > 1000 ) ) {
            // Download fallito di recente: non riproviamo a ogni pagina.
            $retry = 'svc_thumb_retry_' . md5($video_id.'|'.$this->gen());
            if ( get_transient($retry) ) return '';

            $body = $this->download_thumb($video_id);
            if ( ! $body || false === @file_put_contents($path, $body) ) {
                set_transient($retry, 1, self::RETRY_AFTER);
                return '';
            }
        }
        return add_query_arg('v', substr((string) md5_file($path), 0, 8), $this->cache_url($file));
    }

    /** Scarica la miniatura da YouTube. Restituisce l'immagine, oppure '' se non c'è o non è valida. */
    private function download_thumb($video_id){
        $src = 'https://i.ytimg.com/vi/'.rawurlencode($video_id).'/hqdefault.jpg';
        $res = wp_remote_get($src, ['timeout'=>8,'headers'=>['User-Agent'=>'StaipaVideoCardsClassic/1.2']]);
        $body = ( ! is_wp_error($res) && wp_remote_retrieve_response_code($res) === 200 ) ? wp_remote_retrieve_body($res) : '';

        if ( $body && function_exists('getimagesizefromstring') ) {
            $info = @getimagesizefromstring($body);
            if ( ! $info || empty($info['mime']) || strpos($info['mime'],'image/') !== 0 ) $body = '';
        }
        return strlen($body) > 1000 ? $body : '';
    }

    /* ------------------------------------------------------------------
     * Controllo giornaliero
     * ------------------------------------------------------------------ */

    public function schedule(){
        if ( ! wp_next_scheduled(self::CRON_HOOK) ) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }
    }

    public static function unschedule(){
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /**
     * Ricontrolla al massimo 10 miniature al giorno, le più vecchie di 30 giorni,
     * a partire dalla più vecchia. La data del file indica l'ultimo controllo.
     * Se una miniatura è cambiata su YouTube la sostituisce e svuota la cache delle pagine.
     */
    public function refresh_old_thumbs(){
        $dir   = $this->cache_dir();
        $files = glob($dir.'*.jpg');
        if ( ! $files ) return;

        $limit = time() - self::THUMB_MAX_AGE;
        $old   = [];
        foreach ( $files as $f ) {
            $m = @filemtime($f);
            if ( $m && $m < $limit ) $old[$f] = $m;
        }
        if ( ! $old ) return;
        asort($old);

        $changed = 0;
        foreach ( array_slice(array_keys($old), 0, self::THUMB_PER_RUN) as $path ) {
            $body = $this->download_thumb(basename($path, '.jpg'));
            if ( $body !== '' && md5($body) !== md5_file($path) ) {
                if ( false !== @file_put_contents($path, $body) ) $changed++;
            } else {
                // Uguale, oppure YouTube non l'ha data (video tolto, errore): segniamo il controllo e passiamo oltre.
                @touch($path);
            }
        }

        if ( $changed ) $this->clear_page_cache();
        update_option('svc_last_refresh', ['time' => time(), 'checked' => min(count($old), self::THUMB_PER_RUN), 'changed' => $changed], false);
    }

    /** Svuota la cache delle pagine di WP Fastest Cache, se c'è. */
    private function clear_page_cache(){
        if ( function_exists('wpfc_clear_all_cache') ) {
            wpfc_clear_all_cache(true);
        } else {
            do_action('wpfc_clear_all_cache');
        }
    }

    /* ------------------------------------------------------------------
     * Svuota cache a mano
     * ------------------------------------------------------------------ */

    public function action_links($links){
        $url = wp_nonce_url(admin_url('admin-post.php?action=svc_flush'), 'svc_flush');
        $links[] = '<a href="'.esc_url($url).'" onclick="return confirm(\'Cancellare le miniature salvate e i dati dei video? Verranno riscaricati alla prima visita di ogni pagina.\')">Svuota cache e riscarica le anteprime</a>';
        return $links;
    }

    public function flush(){
        if ( ! current_user_can('manage_options') ) wp_die('Non hai i permessi per questa operazione.');
        check_admin_referer('svc_flush');

        // Cancella solo le miniature create da questo plugin, nella sua cartella.
        $removed = 0;
        foreach ( (array) glob($this->cache_dir().'*.jpg') as $f ) {
            if ( is_file($f) && @unlink($f) ) $removed++;
        }

        // Titoli, elenchi e tentativi falliti: con la nuova generazione non vengono più letti.
        update_option('svc_cache_gen', $this->gen() + 1, false);

        $this->clear_page_cache();

        wp_safe_redirect(add_query_arg('svc_flushed', $removed, admin_url('plugins.php')));
        exit;
    }

    public function flush_notice(){
        if ( ! isset($_GET['svc_flushed']) || ! current_user_can('manage_options') ) return;
        printf(
            '<div class="notice notice-success is-dismissible"><p>Staipa Video Cards: cache svuotata, %d miniature cancellate. Verranno riscaricate alla prima visita di ogni pagina.</p></div>',
            (int) $_GET['svc_flushed']
        );
    }

    /**
     * Al passaggio del mouse alcuni temi (Globetrotter su stefanogiolo) cambiano lo sfondo
     * dei pulsanti con un colore che non esiste: il pulsante diventa trasparente e il testo
     * bianco sparisce sulla pagina bianca. Teniamo il colore del pulsante preso dagli
     * stili del tema e lo schiariamo appena, così resta visibile e coerente.
     */
    private function hover_css(){
        $bg = '';
        if ( function_exists('wp_get_global_styles') ) {
            $bg = wp_get_global_styles(['blocks', 'core/button', 'color', 'background']);
            if ( ! is_string($bg) || $bg === '' ) {
                $bg = wp_get_global_styles(['elements', 'button', 'color', 'background']);
            }
        }
        if ( ! is_string($bg) || $bg === '' ) return '';
        if ( strpos($bg, 'var:') === 0 ) {
            $bg = 'var(--wp--' . str_replace('|', '--', substr($bg, 4)) . ')';
        }
        if ( ! preg_match('~^(#[0-9a-fA-F]{3,8}|var\(--[a-z0-9-]+\)|rgba?\([0-9.,\s%]+\))$~', $bg) ) return '';
        return '.svc-under.wp-block-button .svc-btn:hover,.svc-under.wp-block-button .svc-btn:focus{background:'.$bg.';opacity:.85}'."\n";
    }

    private function cache_dir(){
        $up  = wp_upload_dir();
        $dir = trailingslashit($up['basedir']).self::CACHE_DIR.'/';
        if ( ! is_dir($dir) ) {
            wp_mkdir_p($dir);
            if ( ! file_exists($dir.'.htaccess') ) @file_put_contents($dir.'.htaccess', "Options -Indexes\n");
            if ( ! file_exists($dir.'index.php') ) @file_put_contents($dir.'index.php', "<?php // Silence is golden.");
        }
        return $dir;
    }

    private function cache_url($file){
        $up = wp_upload_dir();
        return trailingslashit($up['baseurl']).self::CACHE_DIR.'/'.ltrim($file,'/');
    }

    private function hex($hex){
        $hex = trim($hex);
        if ($hex && $hex[0] !== '#') $hex = '#'.$hex;
        return preg_match('~^#[0-9A-Fa-f]{6}$~',$hex) ? $hex : '#2aa8e8';
    }

    /** Guida rapida nella pagina dei plugin. */
    public function guide_row(){
        $cols = isset($GLOBALS['wp_list_table']) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
        ?>
        <tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
            <details style="margin:4px 0 10px 40px">
                <summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
                <p><strong>Ultimi video di un canale:</strong> <code>[staipa_video_cards source="channel" id="UCxxxxxxxx" count="3"]</code></p>
                <p><strong>Video di una playlist:</strong> <code>[staipa_video_cards source="playlist" id="PLxxxxxxxx" count="6"]</code></p>
                <p><strong>Video scelti a mano:</strong> <code>[staipa_video_cards source="video" id="ID1,ID2,ID3"]</code> (l'ID è la parte dopo <code>watch?v=</code>)</p>
                <p><strong>Opzioni:</strong> <code>columns</code> colonne su telefono (2), <code>columns_md</code> su tablet (3), <code>columns_lg</code> su computer (4), <code>radius</code> arrotondamento in px (12), <code>button</code> testo del pulsante, <code>class</code> classe CSS aggiuntiva.</p>
                <p><strong>Pulsante:</strong> di serie ha lo stesso aspetto degli altri pulsanti del sito (colori e carattere del tema). Con <code>accent="#187cba"</code> diventa invece un pulsante arrotondato di quel colore, con testo bianco: scegli un colore abbastanza scuro da avere contrasto.</p>
                <p>Le miniature vengono salvate in <code>wp-content/uploads/staipa-video-cards/</code>. Canali e playlist vengono riletti ogni 6 ore, i titoli dei video scelti a mano ogni 30 giorni.</p>
                <p><strong>Aggiornamento delle miniature:</strong> una volta al giorno il plugin ricontrolla su YouTube le miniature più vecchie di 30 giorni, al massimo 10 per volta. Se una copertina è cambiata la sostituisce e svuota la cache delle pagine.<?php $r = get_option('svc_last_refresh'); if ( is_array($r) ) { echo ' Ultimo controllo: ' . esc_html(wp_date('j/n/Y H:i', (int) $r['time'])) . ', ' . (int) $r['checked'] . ' controllate, ' . (int) $r['changed'] . ' cambiate.'; } ?></p>
                <p><strong>Per forzare subito l'aggiornamento</strong> usa il link <em>Svuota cache e riscarica le anteprime</em> qui sopra: cancella miniature, titoli ed elenchi salvati e svuota la cache delle pagine. Tutto viene riscaricato alla prima visita di ogni pagina.</p>
            </details>
        </td></tr>
        <?php
    }
}

new Staipa_Video_Cards_Classic();
