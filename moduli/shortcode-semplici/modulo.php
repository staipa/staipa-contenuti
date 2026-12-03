<?php
/**
 * Modulo "Anno e indirizzo": shortcode [current-year] (anno in corso) e [site_url]
 * (nome del dominio del sito, es. www.staipa.it). Era codice scritto in wp-config.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Shortcode_Semplici {

	public static function init() {
		add_shortcode( 'current-year', array( __CLASS__, 'anno' ) );
		add_shortcode( 'site_url', array( __CLASS__, 'dominio' ) );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	public static function anno() {
		return esc_html( wp_date( 'Y' ) );
	}

	/** Il dominio preso dall'indirizzo del sito (Impostazioni → Generali), non dalla richiesta. */
	public static function dominio() {
		return esc_html( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<ul style="list-style:disc;padding-left:20px">
					<li><code>[current-year]</code>: l'anno in corso, secondo il fuso orario del sito. Tipico nel piè di pagina: <code>© 2010-[current-year]</code>.</li>
					<li><code>[site_url]</code>: il dominio del sito (es. <code>www.staipa.it</code>), preso da Impostazioni → Generali. Senza <code>https://</code> e senza barra finale.</li>
				</ul>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Shortcode_Semplici::init();
