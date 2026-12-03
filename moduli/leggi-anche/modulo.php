<?php
/**
 * Modulo "Leggi anche": shortcode [staipa_leggi_anche] per la barra laterale degli articoli.
 * Mostra gli articoli più recenti della stessa categoria principale (quella scelta in Yoast SEO,
 * altrimenti la prima), con miniatura e titolo. Fuori dagli articoli non mostra niente.
 * Era la seconda parte dello snippet WPCode "Testata interna" di staipa.it.
 *
 * Attributi: numero (4), titolo ("Leggi anche"), colore (colore dei titoli, es. #0b5d8f; vuoto = quello dei link).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Leggi_Anche {

	/** @var string|null CSS da stampare in <head> (temi a blocchi: lo shortcode gira prima di wp_head). */
	private static $css = null;

	public static function init() {
		add_shortcode( 'staipa_leggi_anche', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_head', array( __CLASS__, 'stile' ), 100 );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	private static function css( $colore ) {
		return '.staipa-related{margin:0 0 34px}'
			. '.staipa-related ul{list-style:none;margin:0;padding:0}'
			. '.staipa-related li{margin:0 0 14px}'
			. '.staipa-related a{display:flex;gap:12px;align-items:center;justify-content:flex-start;text-decoration:none}'
			. '.staipa-related span{text-align:left!important;flex:1' . ( $colore ? ';color:' . $colore : '' ) . '}'
			. '.staipa-related img{width:64px;height:64px;object-fit:cover;border-radius:6px;flex:0 0 64px}'
			. '.staipa-related span{font-weight:600;line-height:1.3;font-size:15px}';
	}

	public static function stile() {
		if ( null !== self::$css ) {
			echo '<style id="staipa-related-css">' . self::$css . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- colore passato da sanitize_hex_color
		}
	}

	public static function shortcode( $atts ) {
		$a = shortcode_atts(
			array(
				'numero' => 4,
				'titolo' => 'Leggi anche',
				'colore' => '',
			),
			$atts,
			'staipa_leggi_anche'
		);
		if ( ! is_singular( 'post' ) ) {
			return '';
		}
		$id  = get_queried_object_id();
		$cat = 0;
		if ( class_exists( 'WPSEO_Primary_Term' ) ) {
			$cat = (int) ( new WPSEO_Primary_Term( 'category', $id ) )->get_primary_term();
		}
		if ( ! $cat ) {
			$c   = get_the_category( $id );
			$cat = $c ? (int) $c[0]->term_id : 0;
		}
		if ( ! $cat ) {
			return '';
		}
		$posts = get_posts(
			array(
				'cat'                 => $cat,
				'post__not_in'        => array( $id ),
				'posts_per_page'      => max( 1, (int) $a['numero'] ),
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			)
		);
		if ( ! $posts ) {
			return '';
		}
		$css    = self::css( (string) sanitize_hex_color( trim( (string) $a['colore'] ) ) );
		$prima  = '';
		if ( did_action( 'wp_head' ) ) {
			$prima = '<style id="staipa-related-css">' . $css . '</style>'; // tema classico: <head> già stampato
		} else {
			self::$css = $css;
		}
		$o = $prima . '<div class="staipa-related">' . ( '' !== trim( $a['titolo'] ) ? '<h2 class="wp-block-heading">' . esc_html( $a['titolo'] ) . '</h2>' : '' ) . '<ul>';
		foreach ( $posts as $p ) {
			$img = has_post_thumbnail( $p ) ? get_the_post_thumbnail( $p, 'thumbnail', array( 'loading' => 'lazy', 'alt' => '' ) ) : '';
			$o  .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . $img . '<span>' . esc_html( html_entity_decode( get_the_title( $p ), ENT_QUOTES, 'UTF-8' ) ) . '</span></a></li>';
		}
		return $o . '</ul></div>';
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p><code>[staipa_leggi_anche numero="4" titolo="Leggi anche" colore="#0b5d8f"]</code></p>
				<p>Va nella barra laterale del modello degli articoli (Aspetto → Editor). Mostra gli ultimi articoli della stessa categoria principale (quella scelta in Yoast SEO, altrimenti la prima), con miniatura quadrata e titolo. Fuori dagli articoli non mostra niente.</p>
				<p><code>numero</code>: quanti articoli; <code>titolo</code>: il titoletto sopra l'elenco (vuoto per toglierlo); <code>colore</code>: colore dei titoli in esadecimale (senza, usa il colore dei link del tema).</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Leggi_Anche::init();
