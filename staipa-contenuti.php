<?php
/**
 * Plugin Name: Staipa Contenuti
 * Description: Blocchi e shortcode per i contenuti, ognuno con il suo interruttore: albero delle pagine figlie, elenco e blocco delle categorie, siti amici, lettore di feed RSS, schede video, contenuto a tempo, leggi anche, compatibilità con i contenuti di Jetpack, anno e dominio, parametri dei feed, feed in testo semplice, ritocchi a Feedzy, hashtag e caroselli per FS Poster, icona Substack nelle icone social. Impostazioni e guida in Staipa → Contenuti.
 * Version: 1.16.2
 * Author: Stefano Giolo
 * Author URI: https://www.stefanogiolo.it
 * License: GPLv2 or later
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Text Domain: staipa-contenuti
 * GitHub Plugin URI: staipa/staipa-contenuti
 * Primary Branch: main
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/staipa-menu.php';

final class Staipa_Contenuti {

	const SLUG   = 'contenuti';
	const OPTION = 'staipa_contenuti';
	const PAGE   = 'staipa-contenuti';

	/** @var array<string,string> Moduli accesi ma fermi perché è ancora attivo il vecchio plugin. */
	private static $conflitti = array();

	/** @var array<string,bool> Moduli caricati in questa richiesta. */
	private static $caricati = array();

	/**
	 * I moduli: ogni modulo è una cartella in moduli/ con un file modulo.php.
	 * "vecchio" è il plugin separato che il modulo sostituisce.
	 */
	public static function moduli() {
		return array(
			'albero'            => array(
				'nome'        => 'Albero delle pagine figlie',
				'descrizione' => 'Elenco ad albero delle pagine figlie, a schede: immagine in evidenza, titolo, riassunto della pagina, inizio del testo diviso in paragrafi e link "Vai a vedere", con i colori del tema.',
				'shortcode'   => '[child_pages_tree]',
				'vecchio'     => 'staipa-child-pages-tree/staipa-child-pages-tree.php',
			),
			'categorie'         => array(
				'nome'        => 'Elenco delle categorie',
				'descrizione' => 'Tutte le categorie con le sottocategorie, con il numero di articoli.',
				'shortcode'   => '[staipa_categories]',
				'vecchio'     => 'staipa-categories-shortcode/staipa-categories-shortcode.php',
			),
			'blocco-categoria'  => array(
				'nome'        => 'Articoli di una categoria',
				'descrizione' => 'Gli articoli più recenti di una o più categorie scelte.',
				'shortcode'   => '[staipa_category]',
				'vecchio'     => 'staipa-custom-category-block/staipa-custom-category-block.php',
			),
			'siti-amici'        => array(
				'nome'        => 'Siti amici',
				'descrizione' => 'L’elenco dei siti amici (Link di WordPress) suddivisi per categoria.',
				'shortcode'   => '[staipa_friend_sites]',
				'vecchio'     => 'staipa-friend-sites-shortcode/staipa-friend-sites-shortcode.php',
			),
			'feed-rss'          => array(
				'nome'        => 'Lettore di feed RSS',
				'descrizione' => 'Mostra il contenuto di un feed RSS, con cache, immagini, modalità compatta e scorrimento interno; con filtra="…" solo gli articoli che contengono una frase (es. il tuo nome), ricordati anche quando escono dal feed; con stile="schede" ogni articolo in una scheda.',
				'shortcode'   => '[staipa_rss_feed]',
				'vecchio'     => 'staipa-rss-feed/staipa-rss-feed.php',
			),
			'schede-video'      => array(
				'nome'        => 'Schede video',
				'descrizione' => 'Griglia di video (da playlist o elenco) con miniatura salvata sul sito, titolo e pulsante.',
				'shortcode'   => '[staipa_video_cards]',
				'vecchio'     => 'staipa-video-cards-classic/staipa-video-cards-classic.php',
				'azioni'      => array( 'Svuota cache e riscarica le anteprime' => 'svc_flush' ),
			),
			'contenuto-a-tempo' => array(
				'nome'        => 'Contenuto a tempo',
				'descrizione' => 'Nasconde una parte di contenuto fino a una data e ora, mostrando un conto alla rovescia.',
				'shortcode'   => '[staipa_timed_reveal]',
				'vecchio'     => 'staipa-timed-reveal/staipa-timed-reveal.php',
			),
			'leggi-anche'       => array(
				'nome'        => 'Leggi anche',
				'descrizione' => 'Nella barra laterale degli articoli, gli ultimi articoli della stessa categoria principale con miniatura e titolo.',
				'shortcode'   => '[staipa_leggi_anche]',
				'vecchio'     => '',
			),
			'jetpack'           => array(
				'nome'        => 'Compatibilità contenuti Jetpack',
				'descrizione' => 'Fa funzionare senza Jetpack i contenuti creati con Jetpack: gallerie a mosaico, slideshow, articoli correlati, carosello. Se Jetpack è attivo resta fermo da solo.',
				'shortcode'   => '[staipa_related]',
				'vecchio'     => 'staipa-dopo-jetpack/staipa-dopo-jetpack.php',
			),
			'shortcode-semplici' => array(
				'nome'        => 'Anno e indirizzo',
				'descrizione' => 'L\'anno in corso (tipico nel piè di pagina) e il dominio del sito.',
				'shortcode'   => '[current-year] [site_url]',
				'vecchio'     => '',
			),
			'parametri-feed'    => array(
				'nome'        => 'Parametri dei feed',
				'descrizione' => 'Negli indirizzi dei feed del sito: ?rand per l\'ordine casuale, ?count=N per il numero di articoli.',
				'shortcode'   => '?rand ?count=N',
				'vecchio'     => '',
			),
			'feed-testo'        => array(
				'nome'        => 'Feed in testo semplice',
				'descrizione' => 'Nei feed del sito riassunto e contenuto escono senza HTML; con ?html escono in HTML.',
				'shortcode'   => '?html',
				'vecchio'     => '',
			),
			'feedzy'            => array(
				'nome'        => 'Ritocchi a Feedzy',
				'descrizione' => 'Per il plugin Feedzy RSS Feeds: riassunto completo, un elemento a caso con order=rand, descrizione senza HTML.',
				'shortcode'   => 'order=rand',
				'vecchio'     => '',
			),
			'hashtag-fs-poster' => array(
				'nome'        => 'Hashtag per FS Poster',
				'descrizione' => 'Per il plugin FS Poster: hashtag da categorie e tag con le iniziali maiuscole (#PensieroCritico), senza spazi né doppioni.',
				'shortcode'   => '{hashtags}',
				'vecchio'     => '',
			),
			'icona-substack'    => array(
				'nome'        => 'Icona Substack',
				'descrizione' => 'Aggiunge Substack alle icone del blocco Icone social: nell\'editor compare come le altre, sul sito mostra il logo di Substack invece dell\'icona generica. Richiede WordPress 6.9 o successivo.',
				'shortcode'   => 'Icone social',
				'vecchio'     => '',
			),
			'tiktok-fs-poster'  => array(
				'nome'        => 'Caroselli per FS Poster',
				'descrizione' => 'Per il plugin FS Poster: su TikTok tutte le immagini allegate invece della sola immagine in evidenza, e caroselli di Instagram e TikTok senza la copertina in testa (che taglia le slide verticali). Impostazioni in Staipa → Caroselli FS Poster.',
				'shortcode'   => 'Instagram, TikTok',
				'vecchio'     => '',
			),
		);
	}

	public static function init() {
		// Priorità 5: alcuni moduli si agganciano a loro volta a plugins_loaded.
		add_action( 'plugins_loaded', array( __CLASS__, 'carica' ), 5 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'registra' ) );
		add_action( 'admin_notices', array( __CLASS__, 'avviso_conflitti' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'link_azioni' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'link_meta' ), 10, 2 );
	}

	/**
	 * Interruttore di emergenza in wp-config.php:
	 * define( 'STAIPA_SPEGNI', 'contenuti' );                spegne tutto il plugin
	 * define( 'STAIPA_SPEGNI', 'contenuti/schede-video' );   spegne un solo modulo
	 * Più voci separate da virgola; "tutti" spegne tutti i plugin Staipa.
	 */
	public static function spento( $modulo = '' ) {
		if ( ! defined( 'STAIPA_SPEGNI' ) ) {
			return false;
		}
		$lista = array_map( 'trim', explode( ',', (string) STAIPA_SPEGNI ) );
		if ( in_array( 'tutti', $lista, true ) || in_array( self::SLUG, $lista, true ) ) {
			return true;
		}
		return '' !== $modulo && in_array( self::SLUG . '/' . $modulo, $lista, true );
	}

	public static function accesi() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) && isset( $o['moduli'] ) && is_array( $o['moduli'] ) ? $o['moduli'] : array();
		return array_values( array_intersect( $o, array_keys( self::moduli() ) ) );
	}

	public static function vecchio_attivo( $file ) {
		if ( '' === $file ) {
			return false;
		}
		$attivi = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$attivi = array_merge( $attivi, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return in_array( $file, $attivi, true );
	}

	public static function file_modulo( $slug ) {
		return __DIR__ . '/moduli/' . $slug . '/modulo.php';
	}

	/**
	 * Carica i moduli accesi. Un modulo non si carica finché è attivo il vecchio
	 * plugin che sostituisce: i due hanno le stesse funzioni e si scontrerebbero.
	 */
	public static function carica() {
		if ( self::spento() ) {
			return;
		}
		$accesi = self::accesi();
		foreach ( self::moduli() as $slug => $m ) {
			if ( ! in_array( $slug, $accesi, true ) || self::spento( $slug ) ) {
				continue;
			}
			if ( self::vecchio_attivo( $m['vecchio'] ) ) {
				self::$conflitti[ $slug ] = $m['vecchio'];
				continue;
			}
			require_once self::file_modulo( $slug );
			self::$caricati[ $slug ] = true;
		}
	}

	public static function avviso_conflitti() {
		if ( ! self::$conflitti || ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$nomi = array();
		foreach ( self::$conflitti as $slug => $file ) {
			$nomi[] = self::moduli()[ $slug ]['nome'] . ' (disattiva <code>' . esc_html( dirname( $file ) ) . '</code>)';
		}
		echo '<div class="notice notice-warning"><p><strong>Staipa Contenuti:</strong> questi moduli sono accesi ma restano fermi finché è attivo il vecchio plugin che sostituiscono: ' . wp_kses( implode( '; ', $nomi ), array( 'code' => array() ) ) . '.</p></div>';
	}

	public static function menu() {
		Staipa_Menu::pagina( 'Staipa Contenuti', 'Contenuti', 'manage_options', self::PAGE, array( __CLASS__, 'pagina' ), 10 );
	}

	public static function registra() {
		register_setting(
			self::PAGE,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'pulisci' ),
				'default'           => array(),
			)
		);
	}

	public static function pulisci( $valore ) {
		$moduli = array();
		if ( is_array( $valore ) && isset( $valore['moduli'] ) && is_array( $valore['moduli'] ) ) {
			$moduli = array_values( array_intersect( array_map( 'sanitize_key', $valore['moduli'] ), array_keys( self::moduli() ) ) );
		}
		return array( 'moduli' => $moduli );
	}

	/**
	 * Guida di un modulo: è la "guida rapida" che il vecchio plugin mostrava
	 * nella pagina dei plugin, recuperata dal modulo caricato.
	 */
	private static function guida_modulo( $slug ) {
		if ( empty( self::$caricati[ $slug ] ) ) {
			return '';
		}
		ob_start();
		do_action( 'after_plugin_row_' . plugin_basename( self::file_modulo( $slug ) ), '', array(), '' );
		$html = (string) ob_get_clean();
		$html = preg_replace( '#<summary[^>]*>.*?</summary>#s', '', $html );
		return trim( wp_kses_post( preg_replace( '#</?(tr|td|details)[^>]*>#', '', $html ) ) );
	}

	public static function url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	public static function pagina() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$accesi = self::accesi();
		?>
		<div class="wrap">
			<h1>Staipa Contenuti</h1>
			<?php if ( self::spento() ) : ?>
				<div class="notice notice-warning"><p>Il plugin è spento da <code>wp-config.php</code> (costante <code>STAIPA_SPEGNI</code>).</p></div>
			<?php endif; ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<p>Accendi solo i moduli che ti servono: quelli spenti non vengono caricati e i loro shortcode non funzionano (nella pagina compare lo shortcode così com'è).</p>
				<table class="widefat striped" style="max-width:1000px">
					<thead><tr><th style="width:70px">Acceso</th><th>Modulo</th><th style="width:180px">Shortcode</th><th style="width:220px">Stato</th></tr></thead>
					<tbody>
					<?php foreach ( self::moduli() as $slug => $m ) : ?>
						<?php
						$on    = in_array( $slug, $accesi, true );
						$stato = $on ? 'Acceso' : 'Spento';
						if ( $on && self::vecchio_attivo( $m['vecchio'] ) ) {
							$stato = 'Fermo: disattiva prima il vecchio plugin <code>' . esc_html( dirname( $m['vecchio'] ) ) . '</code>';
						} elseif ( $on && self::spento( $slug ) ) {
							$stato = 'Spento da wp-config';
						}
						?>
						<tr>
							<td><input type="checkbox" id="sc-<?php echo esc_attr( $slug ); ?>" name="<?php echo esc_attr( self::OPTION ); ?>[moduli][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( $on ); ?>></td>
							<td><label for="sc-<?php echo esc_attr( $slug ); ?>"><strong><?php echo esc_html( $m['nome'] ); ?></strong></label><br><?php echo esc_html( $m['descrizione'] ); ?> <a href="#guida-<?php echo esc_attr( $slug ); ?>">Guida</a></td>
							<td><code><?php echo esc_html( $m['shortcode'] ); ?></code></td>
							<td><?php echo wp_kses( $stato, array( 'code' => array() ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php submit_button( 'Salva' ); ?>
			</form>

			<h2 id="guida">Guida</h2>
			<p style="max-width:1000px"><strong>Emergenza:</strong> in <code>wp-config.php</code>, <code>define( 'STAIPA_SPEGNI', 'contenuti' );</code> spegne tutto il plugin; <code>define( 'STAIPA_SPEGNI', 'contenuti/schede-video' );</code> spegne un solo modulo. Più voci separate da virgola; <code>tutti</code> spegne tutti i plugin Staipa. I moduli usano le stesse impostazioni e gli stessi shortcode dei vecchi plugin separati.</p>
			<?php foreach ( self::moduli() as $slug => $m ) : ?>
				<div id="guida-<?php echo esc_attr( $slug ); ?>" style="max-width:1000px;background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:2px 16px 10px;margin:0 0 14px">
					<h3><?php echo esc_html( $m['nome'] ); ?> <code style="font-weight:400"><?php echo esc_html( $m['shortcode'] ); ?></code></h3>
					<?php
					$guida = self::guida_modulo( $slug );
					echo '' !== $guida ? $guida : '<p>' . esc_html( $m['descrizione'] ) . '</p><p><em>La guida completa compare qui quando il modulo è acceso.</em></p>'; // phpcs:ignore WordPress.Security.EscapeOutput
					if ( ! empty( $m['azioni'] ) && ! empty( self::$caricati[ $slug ] ) ) {
						foreach ( $m['azioni'] as $etichetta => $azione ) {
							echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=' . $azione ), $azione ) ) . '" onclick="return confirm(\'Confermi?\')">' . esc_html( $etichetta ) . '</a></p>';
						}
					}
					?>
				</div>
			<?php endforeach; ?>
		</div>
		<?php
	}

	public static function link_azioni( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">Impostazioni</a>' );
		return $links;
	}

	public static function link_meta( $meta, $file ) {
		if ( plugin_basename( __FILE__ ) === $file ) {
			$meta[] = '<a href="' . esc_url( self::url() ) . '#guida">Guida</a>';
		}
		return $meta;
	}
}

Staipa_Contenuti::init();
