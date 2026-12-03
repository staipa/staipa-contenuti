<?php
/**
 * Modulo "Ritocchi a Feedzy": tre modifiche al plugin Feedzy RSS Feeds.
 * Era codice scritto in wp-config.php di stefanogiolo.it.
 *
 * 1. Il riassunto mostrato è il contenuto completo dell'elemento del feed.
 * 2. Se l'indirizzo del feed finisce con order=rand, Feedzy mostra un solo elemento scelto a caso.
 * 3. La descrizione viene presa dal contenuto, senza tag HTML e senza i puntini finali [&hellip;].
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Feedzy {

	public static function init() {
		add_filter( 'feedzy_summary_output', array( __CLASS__, 'riassunto' ), 10, 4 );
		add_filter( 'feedzy_feed_items', array( __CLASS__, 'a_caso' ), 9, 2 );
		add_action( 'init', array( __CLASS__, 'togli_filtro_feedzy' ), 99 );
		add_filter( 'feedzy_summary_input', array( __CLASS__, 'descrizione' ), 10, 3 );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	public static function riassunto( $summary, $link, $feed_url, $item ) {
		return is_object( $item ) && method_exists( $item, 'get_content' ) ? $item->get_content() : $summary;
	}

	public static function a_caso( $items, $feed_url ) {
		if ( is_array( $items ) && count( $items ) > 1 && is_string( $feed_url ) && preg_match( '/order=rand$/', $feed_url ) ) {
			shuffle( $items );
			$items = array( reset( $items ) );
		}
		return $items;
	}

	/** Toglie il filtro con cui Feedzy accorcia la descrizione: lo sostituisce descrizione(). */
	public static function togli_filtro_feedzy() {
		if ( class_exists( 'Feedzy_Rss_Feeds' ) && method_exists( 'Feedzy_Rss_Feeds', 'instance' ) ) {
			$istanza = Feedzy_Rss_Feeds::instance();
			if ( is_object( $istanza ) && method_exists( $istanza, 'get_admin' ) ) {
				remove_filter( 'feedzy_summary_input', array( $istanza->get_admin(), 'feedzy_summary_input_filter' ), 9 );
			}
		}
	}

	public static function descrizione( $description, $content, $feed_url ) {
		$testo = trim( wp_strip_all_tags( (string) $content ) );
		foreach ( array( '[&hellip;]', '[…]', '&hellip;', '…' ) as $fine ) {
			if ( substr( $testo, -strlen( $fine ) ) === $fine ) {
				$testo = rtrim( substr( $testo, 0, -strlen( $fine ) ) );
				break;
			}
		}
		return $testo;
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p>Serve solo se usi il plugin <strong>Feedzy RSS Feeds</strong>. Cambia tre cose nei blocchi e negli shortcode di Feedzy:</p>
				<ul style="list-style:disc;padding-left:20px">
					<li>il riassunto mostrato è il contenuto completo dell'elemento del feed;</li>
					<li>se l'indirizzo del feed finisce con <code>order=rand</code>, viene mostrato un solo elemento scelto a caso (Feedzy lo legge come un indirizzo qualsiasi; il parametro serve solo a questo modulo);</li>
					<li>la descrizione è presa dal contenuto, senza tag HTML e senza i puntini finali.</li>
				</ul>
				<p>Per avere un elemento a caso dai feed di questo sito o di un altro sito con Staipa Contenuti, puoi anche usare <code>?rand&amp;count=1</code> (modulo Parametri dei feed).</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Feedzy::init();
