<?php
/**
 * Modulo "Hashtag per FS Poster": sostituisce le parole chiave {hashtags}, {hashtags_categories}
 * e {hashtags_tags} di FS Poster con una versione più leggibile:
 *  - iniziali maiuscole: "Pensiero critico" → #PensieroCritico (FS Poster scriverebbe #Pensierocritico);
 *  - niente spazi, apostrofi o simboli dentro l'hashtag (accenti e numeri restano);
 *  - niente doppioni nello stesso messaggio, anche tra categorie e tag con lo stesso nome.
 * Usa il filtro fsp_add_short_code di FS Poster: non modifica il plugin, e spegnendo il modulo
 * torna il comportamento originale.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Hashtag_Fs_Poster {

	/** @var WeakMap|null Hashtag già scritti per ogni condivisione (oggetto di FS Poster). */
	private static $visti = null;

	public static function init() {
		add_filter( 'fsp_add_short_code', array( __CLASS__, 'sostituisci' ), 20 );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	public static function sostituisci( $codici ) {
		if ( ! is_array( $codici ) ) {
			return $codici;
		}
		$codici['hashtags']            = function ( $oggetto, $props = array() ) {
			return self::hashtag( $oggetto, (array) $props, null );
		};
		$codici['hashtags_categories'] = function ( $oggetto, $props = array() ) {
			return self::hashtag( $oggetto, (array) $props, 'category' );
		};
		$codici['hashtags_tags']       = function ( $oggetto, $props = array() ) {
			return self::hashtag( $oggetto, (array) $props, 'post_tag' );
		};
		return $codici;
	}

	/**
	 * @param object      $oggetto  ScheduleObject di FS Poster.
	 * @param array       $props    Opzioni scritte nella parola chiave (taxonomies, uppercase, encoded).
	 * @param string|null $tassonomia Tassonomia fissa, o null per quelle indicate nelle opzioni (vuoto = tutte).
	 */
	private static function hashtag( $oggetto, array $props, $tassonomia ) {
		if ( ! is_object( $oggetto ) || ! method_exists( $oggetto, 'getWpPostTerms' ) ) {
			return '';
		}
		$tax   = null !== $tassonomia ? $tassonomia : (string) ( $props['taxonomies'] ?? '' );
		$nomi  = array_column( (array) $oggetto->getWpPostTerms( $tax ), 'name' );
		$maiu  = 'true' === ( $props['uppercase'] ?? 'false' );
		$visti = self::visti( $oggetto );
		$out   = array();

		foreach ( $nomi as $nome ) {
			$tag = self::componi( (string) $nome, $maiu );
			if ( '' === $tag ) {
				continue;
			}
			$chiave = mb_strtolower( $tag );
			if ( isset( $visti[ $chiave ] ) ) {
				continue;
			}
			$visti[ $chiave ] = true;
			$out[]            = '#' . $tag;
		}
		self::$visti[ $oggetto ] = $visti;

		$testo = implode( ' ', $out );
		return 'true' === ( $props['encoded'] ?? 'false' ) ? rawurlencode( $testo ) : $testo;
	}

	/** "Come riconoscere una Fake News" → "ComeRiconoscereUnaFakeNews"; "L'Appello" → "LAppello". */
	private static function componi( $nome, $maiuscolo ) {
		$nome   = html_entity_decode( wp_strip_all_tags( $nome ), ENT_QUOTES, 'UTF-8' );
		$parole = preg_split( '/[^\p{L}\p{N}]+/u', $nome, -1, PREG_SPLIT_NO_EMPTY );
		$tag    = '';
		foreach ( (array) $parole as $p ) {
			$tag .= mb_strtoupper( mb_substr( $p, 0, 1 ) ) . mb_substr( $p, 1 );
		}
		return $maiuscolo ? mb_strtoupper( $tag ) : $tag;
	}

	private static function visti( $oggetto ) {
		if ( null === self::$visti ) {
			self::$visti = new WeakMap();
		}
		return self::$visti[ $oggetto ] ?? array();
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p>Serve solo se usi <strong>FS Poster</strong>. Cambia il modo in cui le parole chiave <code>{hashtags}</code>, <code>{hashtags_categories}</code> e <code>{hashtags_tags}</code> trasformano categorie e tag in hashtag:</p>
				<ul style="list-style:disc;padding-left:20px">
					<li>iniziali maiuscole, più leggibili: "Pensiero critico" diventa <code>#PensieroCritico</code> (FS Poster scriverebbe <code>#Pensierocritico</code>);</li>
					<li>spazi, apostrofi e simboli tolti; accenti e numeri restano;</li>
					<li>nessun doppione nello stesso messaggio, anche se una categoria e un tag hanno lo stesso nome o se nel modello ci sono sia <code>{hashtags_categories}</code> sia <code>{hashtags_tags}</code>.</li>
				</ul>
				<p>Le opzioni delle parole chiave restano valide: <em>Tassonomie</em> sceglie da dove prendere gli hashtag, <em>Maiuscolo</em> li scrive tutti in maiuscolo. L'opzione <code>separator</code> invece viene ignorata, perché lasciava gli spazi dentro gli hashtag.</p>
				<p>Spegnendo il modulo torna il comportamento originale di FS Poster.</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Hashtag_Fs_Poster::init();
