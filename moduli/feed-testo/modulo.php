<?php
/**
 * Modulo "Feed in testo semplice": nei feed del sito riassunto e contenuto degli articoli
 * escono senza tag HTML; con ?html nell'indirizzo escono in HTML (con i paragrafi).
 * Era codice scritto in wp-config.php di stefanogiolo.it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Feed_Testo {

	public static function init() {
		// Registrati a wp_loaded, cioè dopo tema e plugin: tra i filtri con la stessa priorità
		// questi girano per ultimi, così nessun altro filtro rimette tag HTML dopo averli tolti.
		add_action( 'wp_loaded', array( __CLASS__, 'aggancia' ) );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	public static function aggancia() {
		add_filter( 'the_excerpt_rss', array( __CLASS__, 'testo' ) );
		add_filter( 'the_content_feed', array( __CLASS__, 'testo' ) );
	}

	public static function testo( $content ) {
		if ( isset( $_GET['html'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- parametro pubblico di sola lettura
			return wpautop( wp_kses_post( $content ) );
		}
		return wp_strip_all_tags( $content );
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p>Con il modulo acceso, nei feed del sito riassunto e contenuto degli articoli sono testo semplice, senza tag HTML: comodo per i lettori di feed che mostrano solo testo.</p>
				<p>Chi vuole l'HTML aggiunge <code>?html</code> all'indirizzo del feed (es. <code>/feed/?html</code>): il contenuto esce con i paragrafi e i tag ammessi negli articoli.</p>
				<p>Si combina con i parametri <code>?rand</code> e <code>?count</code> del modulo Parametri dei feed.</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Feed_Testo::init();
