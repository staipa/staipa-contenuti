<?php
/**
 * Modulo "Parametri dei feed": ?rand e ?count negli indirizzi dei feed di WordPress.
 * Era codice scritto in wp-config.php di staipa.it e stefanogiolo.it.
 *
 * …/feed/?rand          articoli in ordine casuale
 * …/feed/?count=5       quanti articoli (da 1 a 500), anche più del numero impostato in Impostazioni → Lettura
 * …/feed/?rand&count=1  un articolo a caso
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Parametri_Feed {

	const MASSIMO = 500;

	/** @var int Numero di articoli chiesto con ?count, 0 se non c'è. */
	private static $numero = 0;

	public static function init() {
		add_action( 'pre_get_posts', array( __CLASS__, 'query' ) );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	public static function query( $query ) {
		if ( ! $query->is_main_query() || ! $query->is_feed() ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- parametri pubblici di sola lettura
		if ( isset( $_GET['rand'] ) ) {
			$query->set( 'orderby', 'rand' );
		}
		if ( isset( $_GET['count'] ) && is_numeric( $_GET['count'] ) ) {
			self::$numero = max( 1, min( self::MASSIMO, (int) $_GET['count'] ) );
			$query->set( 'posts_per_page', self::$numero );
			// Nei feed WordPress usa comunque il numero di Impostazioni → Lettura: il limite va forzato.
			add_filter( 'post_limits', array( __CLASS__, 'limite' ), 10, 2 );
		}
		// phpcs:enable
	}

	public static function limite( $limits, $query ) {
		return $query->is_main_query() ? 'LIMIT ' . self::$numero : $limits;
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p>Aggiungi i parametri all'indirizzo di qualunque feed del sito (principale, di una categoria, di un tag):</p>
				<ul style="list-style:disc;padding-left:20px">
					<li><code>?rand</code>: articoli in ordine casuale.</li>
					<li><code>?count=5</code>: quanti articoli, da 1 a <?php echo (int) self::MASSIMO; ?>, anche più di quelli impostati in Impostazioni → Lettura.</li>
					<li>Insieme: <code>/category/poesia/feed/?rand&amp;count=1</code> dà una poesia a caso (utile per "una poesia a caso" con un lettore di feed).</li>
				</ul>
				<p>Se il feed passa dalla cache delle pagine, l'ordine casuale cambia solo quando la cache si rinnova.</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Parametri_Feed::init();
