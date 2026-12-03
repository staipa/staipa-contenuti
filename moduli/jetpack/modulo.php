<?php
/**
 * Era il plugin: Staipa Dopo Jetpack
 * Description: Fa funzionare i contenuti creati con Jetpack anche senza Jetpack: Tiled Gallery, Slideshow, Articoli correlati, carosello delle immagini. Resta inattivo finché Jetpack è attivo.
 * Version: 1.0.2
 * Author: Stefano Giolo
 * License: GPLv2 or later
 * Text Domain: staipa-dopo-jetpack
 */

if (!defined('ABSPATH')) exit;

class StaipaDopoJetpack {

    const VERSION = '1.0.2';

    public function __construct() {
        // Tutto parte dopo il caricamento dei plugin, così sappiamo se Jetpack c'è.
        add_action('plugins_loaded', [$this, 'boot'], 20);
    }

    public function boot() {
        if (defined('JETPACK__VERSION')) {
            return; // Jetpack è attivo: non tocchiamo niente.
        }
        add_filter('render_block', [$this, 'render_block'], 10, 2);
        add_action('wp_enqueue_scripts', [$this, 'assets']);
        add_shortcode('staipa_related', [$this, 'related_shortcode']);
        add_action('save_post_post', [$this, 'flush_related_cache']);

        // Yoast ha memorizzato le immagini social con l'indirizzo del CDN di Jetpack.
        add_filter('wpseo_opengraph_image', [$this, 'local_url']);
        add_filter('wpseo_twitter_image', [$this, 'local_url']);
    }

    /** https://i1.wp.com/www.sito.it/foto.jpg?fit=1600%2C1073 -> https://www.sito.it/foto.jpg */
    public function local_url($url) {
        if (!is_string($url) || strpos($url, '.wp.com/') === false) {
            return $url;
        }
        return preg_replace('#^https?://i[0-3]\.wp\.com/([^?]+)(?:\?.*)?$#i', 'https://$1', $url);
    }

    /* ------------------------------------------------------------------
     * Blocchi di Jetpack rimasti nei contenuti e nei template
     * ------------------------------------------------------------------ */

    public function render_block($content, $block) {
        $name = $block['blockName'] ?? '';

        switch ($name) {
            case 'jetpack/tiled-gallery':
            case 'jetpack/slideshow':
                return $this->local_images($content);

            case 'jetpack/related-posts':
                $html = $this->related_html(get_the_ID());
                $head = apply_filters('staipa_related_heading', 'Articoli Correlati');
                return ($html && $head !== '') ? '<h2 class="sdj-related-heading">' . esc_html($head) . '</h2>' . $html : $html;

            case 'jetpack/subscriptions':
                return ''; // Il box di iscrizione non funziona senza Jetpack: lo nascondiamo.
        }
        return $content;
    }

    /**
     * Le gallerie di Jetpack salvano nel contenuto gli indirizzi del CDN di
     * WordPress.com (i0.wp.com). Li riportiamo ai file sul nostro server.
     */
    private function local_images($html) {
        if (strpos($html, '.wp.com/') === false) {
            return $html;
        }
        // src="https://i0.wp.com/www.sito.it/percorso.jpg?ssl=1&..." -> src="https://www.sito.it/percorso.jpg"
        $html = preg_replace_callback(
            '#(src|data-url|data-orig-file|data-medium-file|data-large-file)=(["\'])https?://i[0-3]\.wp\.com/([^"\'?]+)(?:\?[^"\']*)?\2#i',
            function ($m) {
                return $m[1] . '=' . $m[2] . 'https://' . $m[3] . $m[2];
            },
            $html
        );
        // srcset e sizes generati per il CDN non servono più: il browser userà src.
        $html = preg_replace('#\s(srcset|sizes)=(["\'])[^"\']*\.wp\.com/[^"\']*\2#i', '', $html);
        return $html;
    }

    /* ------------------------------------------------------------------
     * Articoli correlati
     * ------------------------------------------------------------------ */

    public function related_shortcode($atts) {
        $atts = shortcode_atts(['numero' => 3], $atts, 'staipa_related');
        return $this->related_html(get_the_ID(), (int) $atts['numero']);
    }

    private function related_html($post_id, $count = 3) {
        if (!$post_id || get_post_type($post_id) !== 'post') {
            return '';
        }
        $count = max(1, min(6, $count));
        $key   = 'staipa_rel_' . $post_id . '_' . $count;
        $ids   = get_transient($key);

        if ($ids === false) {
            $ids = $this->find_related($post_id, $count);
            set_transient($key, $ids, 12 * HOUR_IN_SECONDS);
        }
        if (empty($ids)) {
            return '';
        }

        $items = '';
        foreach ($ids as $id) {
            $thumb = get_the_post_thumbnail($id, 'medium', ['class' => 'sdj-rel-img', 'loading' => 'lazy', 'alt' => '']);
            $items .= sprintf(
                '<li class="sdj-rel-item"><a href="%1$s">%2$s<span class="sdj-rel-title">%3$s</span></a><time class="sdj-rel-date" datetime="%4$s">%5$s</time></li>',
                esc_url(get_permalink($id)),
                $thumb,
                esc_html(get_the_title($id)),
                esc_attr(get_the_date('c', $id)),
                esc_html(get_the_date('d/m/Y', $id))
            );
        }
        return '<nav class="sdj-related" aria-label="Articoli correlati"><ul>' . $items . '</ul></nav>';
    }

    /** Prima per tag in comune, poi per categoria; solo articoli pubblicati con immagine. */
    private function find_related($post_id, $count) {
        $found = [];
        foreach (['post_tag', 'category'] as $tax) {
            if (count($found) >= $count) {
                break;
            }
            $terms = wp_get_post_terms($post_id, $tax, ['fields' => 'ids']);
            if (is_wp_error($terms) || empty($terms)) {
                continue;
            }
            $q = new WP_Query([
                'post_type'           => 'post',
                'post_status'         => 'publish',
                'posts_per_page'      => $count - count($found),
                'post__not_in'        => array_merge([$post_id], $found),
                'tax_query'           => [['taxonomy' => $tax, 'field' => 'term_id', 'terms' => $terms]],
                'meta_query'          => [['key' => '_thumbnail_id', 'compare' => 'EXISTS']],
                'orderby'             => 'rand',
                'fields'              => 'ids',
                'no_found_rows'       => true,
                'ignore_sticky_posts' => true,
                'date_query'          => [['after' => '4 years ago']],
            ]);
            $found = array_merge($found, $q->posts);
        }
        return array_map('intval', $found);
    }

    public function flush_related_cache($post_id) {
        foreach (range(1, 6) as $n) {
            delete_transient('staipa_rel_' . $post_id . '_' . $n);
        }
    }

    /* ------------------------------------------------------------------
     * Stili e lightbox
     * ------------------------------------------------------------------ */

    public function assets() {
        if (!is_singular()) {
            return;
        }
        wp_register_style('staipa-dopo-jetpack', false, [], self::VERSION);
        wp_enqueue_style('staipa-dopo-jetpack');
        wp_add_inline_style('staipa-dopo-jetpack', $this->css());

        wp_register_script('staipa-dopo-jetpack', false, [], self::VERSION, ['in_footer' => true, 'strategy' => 'defer']);
        wp_enqueue_script('staipa-dopo-jetpack');
        wp_add_inline_script('staipa-dopo-jetpack', $this->js());
    }

    private function css() {
        $css = '
/* Tiled Gallery */
.wp-block-jetpack-tiled-gallery{margin:0 0 1.5em}
.wp-block-jetpack-tiled-gallery .tiled-gallery__gallery{display:flex;flex-direction:column;gap:4px;padding:0;margin:0}
.wp-block-jetpack-tiled-gallery .tiled-gallery__row{display:flex;gap:4px;margin:0}
.wp-block-jetpack-tiled-gallery .tiled-gallery__col{display:flex;flex-direction:column;gap:4px;min-width:0}
.wp-block-jetpack-tiled-gallery .tiled-gallery__item{margin:0;overflow:hidden}
.wp-block-jetpack-tiled-gallery .tiled-gallery__item img{display:block;width:100%;height:auto;margin:0;cursor:zoom-in}
.wp-block-jetpack-tiled-gallery.is-style-square .tiled-gallery__item img,.wp-block-jetpack-tiled-gallery.is-style-circle .tiled-gallery__item img{aspect-ratio:1;object-fit:cover}
.wp-block-jetpack-tiled-gallery.is-style-circle .tiled-gallery__item{border-radius:50%}
@media (max-width:600px){.wp-block-jetpack-tiled-gallery .tiled-gallery__row{flex-direction:column}.wp-block-jetpack-tiled-gallery .tiled-gallery__col{flex-basis:auto!important}}
/* Slideshow */
.wp-block-jetpack-slideshow{margin:0 0 1.5em}
.wp-block-jetpack-slideshow .wp-block-jetpack-slideshow_container{position:relative}
.wp-block-jetpack-slideshow .wp-block-jetpack-slideshow_swiper-wrapper{display:flex;overflow-x:auto;scroll-snap-type:x mandatory;scroll-behavior:smooth;gap:8px;list-style:none;margin:0;padding:0 0 .5em;scrollbar-width:thin}
.wp-block-jetpack-slideshow .wp-block-jetpack-slideshow_slide{flex:0 0 100%;scroll-snap-align:center;margin:0;list-style:none;display:flex;justify-content:center}
.wp-block-jetpack-slideshow .wp-block-jetpack-slideshow_slide figure{margin:0;text-align:center}
.wp-block-jetpack-slideshow .wp-block-jetpack-slideshow_image{display:block;max-width:100%;max-height:75vh;width:auto;height:auto;margin:0 auto;cursor:zoom-in}
.wp-block-jetpack-slideshow .wp-block-jetpack-slideshow_caption{font-size:.85em;opacity:.8;margin-top:.4em}
.wp-block-jetpack-slideshow .wp-block-jetpack-slideshow_button-pause,.wp-block-jetpack-slideshow .swiper-pagination,.wp-block-jetpack-slideshow .swiper-notification{display:none}
.wp-block-jetpack-slideshow .swiper-button-prev,.wp-block-jetpack-slideshow .swiper-button-next{position:absolute;top:50%;transform:translateY(-50%);width:2.4em;height:2.4em;border-radius:50%;background:rgba(0,0,0,.55);color:#fff;display:flex;align-items:center;justify-content:center;text-decoration:none;font-size:1.2em;z-index:2}
.wp-block-jetpack-slideshow .swiper-button-prev{left:.5em}.wp-block-jetpack-slideshow .swiper-button-next{right:.5em}
.wp-block-jetpack-slideshow .swiper-button-prev::before{content:"\2039"}.wp-block-jetpack-slideshow .swiper-button-next::before{content:"\203A"}
/* Articoli correlati */
.sdj-related ul{list-style:none;margin:0 0 2em;padding:0;display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:1em}
.sdj-related a{display:block;text-decoration:none;color:inherit}
.sdj-related .sdj-rel-img{display:block;width:100%;aspect-ratio:16/9;object-fit:cover;margin:0 0 .4em;height:auto}
.sdj-related .sdj-rel-title{text-decoration:underline;line-height:1.3}
.sdj-related .sdj-rel-date{display:block;font-size:.85em;opacity:.75;margin-top:.3em}
/* Lightbox */
.sdj-lb{position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.92);display:flex;align-items:center;justify-content:center}
.sdj-lb[hidden]{display:none}
.sdj-lb img{max-width:94vw;max-height:88vh;width:auto;height:auto;box-shadow:0 0 30px rgba(0,0,0,.6)}
.sdj-lb button{position:absolute;background:rgba(255,255,255,.12);color:#fff;border:0;border-radius:50%;width:2.6em;height:2.6em;font-size:1.4em;line-height:1;cursor:pointer}
.sdj-lb button:hover,.sdj-lb button:focus-visible{background:rgba(255,255,255,.3)}
.sdj-lb .sdj-close{top:.6em;right:.6em}.sdj-lb .sdj-prev{left:.6em;top:50%;transform:translateY(-50%)}.sdj-lb .sdj-next{right:.6em;top:50%;transform:translateY(-50%)}
.sdj-lb .sdj-cap{position:absolute;bottom:.8em;left:0;right:0;text-align:center;color:#ddd;font-size:.9em;padding:0 3em}
';
        // Angoli arrotondati delle Tiled Gallery (attributo roundedCorners 1-20).
        foreach (range(1, 20) as $n) {
            $css .= ".wp-block-jetpack-tiled-gallery.has-rounded-corners-$n .tiled-gallery__item img,"
                  . ".wp-block-jetpack-tiled-gallery .has-rounded-corners-$n .tiled-gallery__item img{border-radius:{$n}px}";
        }
        return $css;
    }

    private function js() {
        return <<<'JS'
(function(){
  var IMG = /\.(jpe?g|png|gif|webp|avif)(\?.*)?$/i;

  // Le frecce dello slideshow scorrono di una foto.
  document.querySelectorAll('.wp-block-jetpack-slideshow').forEach(function(s){
    var track = s.querySelector('.wp-block-jetpack-slideshow_swiper-wrapper');
    if (!track) return;
    [['.swiper-button-prev',-1],['.swiper-button-next',1]].forEach(function(b){
      var el = s.querySelector(b[0]);
      if (!el) return;
      el.setAttribute('role','button');
      el.setAttribute('aria-label', b[1] < 0 ? 'Foto precedente' : 'Foto successiva');
      el.addEventListener('click', function(e){ e.preventDefault(); track.scrollBy({left: b[1]*track.clientWidth, behavior:'smooth'}); });
    });
  });

  // Raccoglie le immagini da aprire nel lightbox (al posto del carosello di Jetpack).
  function full(img){
    var a = img.closest('a');
    if (a && IMG.test(a.getAttribute('href') || '')) return a.href;
    return img.getAttribute('data-orig-file') || img.getAttribute('data-url') || (img.closest('.wp-block-jetpack-slideshow, .wp-block-jetpack-tiled-gallery') ? img.currentSrc || img.src : null);
  }
  var items = [];
  document.querySelectorAll('.wp-block-jetpack-tiled-gallery img, .wp-block-jetpack-slideshow img, .entry-content a > img, .wp-block-post-content a > img').forEach(function(img){
    if (img.closest('[data-wp-interactive], .sdj-related, .staipa-share')) return; // lightbox di WordPress o elementi nostri
    var url = full(img);
    if (!url || items.some(function(i){ return i.img === img; })) return;
    items.push({img: img, url: url, cap: img.alt || ''});
  });
  if (!items.length) return;

  var box = document.createElement('div');
  box.className = 'sdj-lb'; box.hidden = true;
  box.setAttribute('role','dialog'); box.setAttribute('aria-modal','true'); box.setAttribute('aria-label','Immagine ingrandita');
  box.innerHTML = '<img alt=""><p class="sdj-cap"></p><button class="sdj-prev" aria-label="Precedente">&#8249;</button><button class="sdj-next" aria-label="Successiva">&#8250;</button><button class="sdj-close" aria-label="Chiudi">&times;</button>';
  document.body.appendChild(box);
  var big = box.querySelector('img'), cap = box.querySelector('.sdj-cap'), cur = 0, last = null;

  function show(i){
    cur = (i + items.length) % items.length;
    big.src = items[cur].url; big.alt = items[cur].cap; cap.textContent = items[cur].cap;
    var multi = items.length > 1;
    box.querySelector('.sdj-prev').hidden = !multi; box.querySelector('.sdj-next').hidden = !multi;
  }
  function open(i){ last = document.activeElement; show(i); box.hidden = false; document.documentElement.style.overflow = 'hidden'; box.querySelector('.sdj-close').focus(); }
  function close(){ box.hidden = true; big.removeAttribute('src'); document.documentElement.style.overflow = ''; if (last) last.focus(); }

  items.forEach(function(it, i){
    var target = it.img.closest('a') || it.img;
    if (target === it.img) { it.img.setAttribute('tabindex','0'); it.img.setAttribute('role','button'); }
    target.addEventListener('click', function(e){ e.preventDefault(); open(i); });
    target.addEventListener('keydown', function(e){ if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(i); } });
  });
  box.addEventListener('click', function(e){
    if (e.target.closest('.sdj-prev')) return show(cur - 1);
    if (e.target.closest('.sdj-next')) return show(cur + 1);
    if (e.target.closest('.sdj-close') || e.target === box) return close();
  });
  document.addEventListener('keydown', function(e){
    if (box.hidden) return;
    if (e.key === 'Escape') close();
    else if (e.key === 'ArrowLeft') show(cur - 1);
    else if (e.key === 'ArrowRight') show(cur + 1);
  });
})();
JS;
    }
}

new StaipaDopoJetpack();
