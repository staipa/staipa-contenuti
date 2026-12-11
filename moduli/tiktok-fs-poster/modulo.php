<?php
/**
 * Modulo "Carosello su TikTok per FS Poster": per i canali TikTok FS Poster usa sempre
 * solo l'immagine in evidenza e non lascia sceglierne altre né nelle impostazioni
 * generali né in quelle del canale. Questo modulo, quando FS Poster crea le condivisioni,
 * fa usare a TikTok "Tutti i media allegati", come si può già scegliere per Instagram:
 * le immagini allegate all'articolo escono come carosello di foto.
 * Usa il filtro fsp_channel_custom_post_data di FS Poster (lo stesso con cui FS Poster
 * imposta l'immagine in evidenza per TikTok): non modifica il plugin, e spegnendo il
 * modulo torna il comportamento originale.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Tiktok_Fs_Poster {

	public static function init() {
		// Priorità 20: dopo il filtro di FS Poster per TikTok, che usa la 10.
		add_filter( 'fsp_channel_custom_post_data', array( __CLASS__, 'tutti_i_media' ), 20, 3 );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	/**
	 * @param mixed  $dati          Dati predefiniti delle condivisioni del canale.
	 * @param mixed  $canale        Canale di FS Poster.
	 * @param string $social_network Nome del social network del canale.
	 */
	public static function tutti_i_media( $dati, $canale = null, $social_network = '' ) {
		if ( ! is_array( $dati ) || 'tiktok' !== strtolower( (string) $social_network ) ) {
			return $dati;
		}
		// Cambia solo la scelta predefinita: un'immagine generata con l'IA o una scelta
		// personalizzata restano come sono.
		$tipo = (string) ( $dati['upload_media_type'] ?? '' );
		if ( '' === $tipo || 'featured_image' === $tipo ) {
			$dati['upload_media']      = true;
			$dati['upload_media_type'] = 'all_images';
		}
		return $dati;
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p>Serve solo se usi <strong>FS Poster</strong> con un canale <strong>TikTok</strong>. FS Poster manda a TikTok sempre e solo l'immagine in evidenza, e l'opzione per cambiarla non c'è né nelle impostazioni di TikTok né in quelle del canale.</p>
				<p>Con il modulo acceso, le condivisioni TikTok che FS Poster crea da quel momento usano <strong>Tutti i media allegati</strong>: le immagini allegate all'articolo (caricate dall'articolo o collegate a lui nella libreria media, anche se non compaiono nel testo) escono come carosello di foto, nell'ordine dei media.</p>
				<ul style="list-style:disc;padding-left:20px">
					<li>Vale per le condivisioni nuove: quelle già programmate restano come sono, e si cambiano a mano nel calendario di FS Poster (Carica media → Tutti i media allegati).</li>
					<li>Nella singola condivisione puoi sempre scegliere un'altra opzione: il modulo cambia solo il valore predefinito.</li>
					<li>Ha senso se i tuoi articoli hanno immagini allegate pensate per i social (per esempio un carosello 4:5); se un articolo non ne ha, controlla nel calendario cosa esce.</li>
				</ul>
				<p>Spegnendo il modulo torna il comportamento originale di FS Poster.</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Tiktok_Fs_Poster::init();
