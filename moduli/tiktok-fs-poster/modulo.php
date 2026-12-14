<?php
/**
 * Modulo "Caroselli per FS Poster".
 *
 * 1. TikTok: FS Poster manda a TikTok sempre e solo l'immagine in evidenza e non lascia
 *    scegliere altro. Con il filtro fsp_channel_custom_post_data (lo stesso che usa FS Poster)
 *    le condivisioni TikTok nuove usano "Tutti i media allegati".
 * 2. Caroselli senza copertina: con "Tutti i media allegati" FS Poster mette in testa anche
 *    l'immagine in evidenza. Su Instagram la prima immagine decide il formato di tutto il
 *    carosello, quindi una copertina orizzontale taglia le slide verticali. Il modulo passa le
 *    condivisioni non ancora inviate delle reti scelte a "Personalizzato", con le sole immagini
 *    allegate all'articolo (senza l'immagine in evidenza), nell'ordine dei media.
 *
 * Non modifica FS Poster: legge le sue tabelle, controlla che abbiano le colonne attese e,
 * se qualcosa non torna (per esempio dopo un aggiornamento di FS Poster), non fa nulla e lo
 * segnala nella sua pagina. Gli orari delle condivisioni non cambiano.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Tiktok_Fs_Poster {

	const OPTION = 'staipa_caroselli_fsp';
	const PAGE   = 'staipa-caroselli-fsp';
	const HOOK   = 'staipa_caroselli_fsp_sistema';
	const LOG    = 'staipa_caroselli_fsp_ultimo';

	public static function init() {
		// Priorità 20: dopo il filtro di FS Poster per TikTok, che usa la 10.
		add_filter( 'fsp_channel_custom_post_data', array( __CLASS__, 'tutti_i_media' ), 20, 3 );
		add_filter( 'cron_schedules', array( __CLASS__, 'intervallo' ) );
		add_action( self::HOOK, array( __CLASS__, 'sistema' ) );
		add_action( self::HOOK . '_dopo', array( __CLASS__, 'sistema' ) );
		add_action( 'init', array( __CLASS__, 'pianifica' ) );
		// Dopo il salvataggio di un articolo FS Poster crea le condivisioni: un controllo poco dopo.
		add_action( 'wp_after_insert_post', array( __CLASS__, 'dopo_salvataggio' ), 999, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'registra' ) );
		add_action( 'admin_post_staipa_caroselli_fsp_ora', array( __CLASS__, 'sistema_ora' ) );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), array( __CLASS__, 'guide_row' ) );
	}

	/* ---------- impostazioni ---------- */

	public static function impostazioni() {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'tiktok'  => ! isset( $o['tiktok'] ) || ! empty( $o['tiktok'] ),
			'reti'    => isset( $o['reti'] ) && is_array( $o['reti'] ) ? $o['reti'] : array( 'instagram', 'tiktok' ),
			'minimo'  => isset( $o['minimo'] ) ? max( 1, (int) $o['minimo'] ) : 2,
		);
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

	public static function pulisci( $v ) {
		$v    = is_array( $v ) ? $v : array();
		$reti = isset( $v['reti'] ) ? preg_split( '/[\s,;]+/', strtolower( (string) $v['reti'] ), -1, PREG_SPLIT_NO_EMPTY ) : array();
		return array(
			'tiktok' => ! empty( $v['tiktok'] ) ? 1 : 0,
			'reti'   => array_values( array_unique( array_map( 'sanitize_key', $reti ) ) ),
			'minimo' => isset( $v['minimo'] ) ? max( 1, min( 20, (int) $v['minimo'] ) ) : 2,
		);
	}

	/* ---------- 1. TikTok con tutti i media ---------- */

	/**
	 * @param mixed  $dati           Dati predefiniti delle condivisioni del canale.
	 * @param mixed  $canale         Canale di FS Poster.
	 * @param string $social_network Social network del canale.
	 */
	public static function tutti_i_media( $dati, $canale = null, $social_network = '' ) {
		if ( ! is_array( $dati ) || 'tiktok' !== strtolower( (string) $social_network ) || ! self::impostazioni()['tiktok'] ) {
			return $dati;
		}
		$tipo = (string) ( $dati['upload_media_type'] ?? '' );
		if ( '' === $tipo || 'featured_image' === $tipo ) {
			$dati['upload_media']      = true;
			$dati['upload_media_type'] = 'all_images';
		}
		return $dati;
	}

	/* ---------- 2. caroselli senza copertina ---------- */

	public static function intervallo( $s ) {
		$s['staipa_5_minuti'] = array( 'interval' => 300, 'display' => 'Ogni 5 minuti (Staipa)' );
		return $s;
	}

	public static function pianifica() {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 60, 'staipa_5_minuti', self::HOOK );
		}
	}

	public static function dopo_salvataggio( $post_id, $post ) {
		if ( is_object( $post ) && 'attachment' !== $post->post_type && ! wp_is_post_revision( $post_id ) && ! wp_next_scheduled( self::HOOK . '_dopo' ) ) {
			wp_schedule_single_event( time() + 20, self::HOOK . '_dopo' );
		}
	}

	/**
	 * Trova le tabelle di FS Poster e controlla le colonne. Restituisce null se qualcosa non torna.
	 *
	 * @return array{schedules:string,channels:string,post:string,canale:string}|null
	 */
	public static function tabelle( &$motivo = '' ) {
		global $wpdb;
		$tutte  = (array) $wpdb->get_col( 'SHOW TABLES' );
		$sched  = null;
		$canali = null;
		$visti  = array();
		foreach ( $tutte as $t ) {
			if ( 0 !== strpos( $t, $wpdb->prefix ) || false === stripos( substr( $t, strlen( $wpdb->prefix ) ), 'fs' ) ) {
				continue;
			}
			$col       = (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$t}`", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL
			$visti[ $t ] = $col;
			if ( ! $sched && in_array( 'customization_data', $col, true ) && in_array( 'status', $col, true ) && in_array( 'channel_id', $col, true ) && in_array( 'send_time', $col, true ) ) {
				$post = in_array( 'wp_post_id', $col, true ) ? 'wp_post_id' : ( in_array( 'post_id', $col, true ) ? 'post_id' : '' );
				if ( '' !== $post ) {
					$sched = array( $t, $post );
				}
			}
			if ( ! $canali && in_array( 'social_network', $col, true ) && in_array( 'id', $col, true ) && preg_match( '/channels$/', $t ) ) {
				$canali = $t;
			}
		}
		if ( ! $sched || ! $canali ) {
			$elenco = array();
			foreach ( $visti as $t => $col ) {
				$elenco[] = $t . ' (' . implode( ', ', array_slice( $col, 0, 14 ) ) . ')';
			}
			$motivo = 'Tabelle di FS Poster non trovate o con colonne diverse da quelle attese. Tabelle viste: ' . ( $elenco ? implode( '; ', $elenco ) : 'nessuna con "fs" nel nome' ) . '.';
			return null;
		}
		return array( 'schedules' => $sched[0], 'post' => $sched[1], 'channels' => $canali );
	}

	/** Immagini allegate all'articolo, senza l'immagine in evidenza, nell'ordine dei media. */
	public static function slide( $post_id ) {
		$copertina = (int) get_post_thumbnail_id( $post_id );
		$ids       = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_parent'    => (int) $post_id,
				'post_mime_type' => 'image',
				'post_status'    => 'inherit',
				'posts_per_page' => 20,
				'orderby'        => array( 'menu_order' => 'ASC', 'ID' => 'ASC' ),
				'fields'         => 'ids',
			)
		);
		return array_values( array_diff( array_map( 'intval', $ids ), array( $copertina ) ) );
	}

	/**
	 * Passa a "Personalizzato" le condivisioni in attesa delle reti scelte.
	 *
	 * @param bool $prova Se vero non scrive nulla: restituisce solo cosa cambierebbe.
	 */
	public static function sistema( $prova = false ) {
		global $wpdb;
		$imp    = self::impostazioni();
		$motivo = '';
		$tab    = self::tabelle( $motivo );
		$esito  = array( 'quando' => time(), 'motivo' => $motivo, 'trovate' => 0, 'cambiate' => 0, 'dettaglio' => array() );
		if ( ! $tab || ! $imp['reti'] ) {
			if ( ! $prova ) {
				update_option( self::LOG, $esito, false );
			}
			return $esito;
		}
		$in     = implode( ',', array_fill( 0, count( $imp['reti'] ), '%s' ) );
		$canali = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, social_network FROM `{$tab['channels']}` WHERE social_network IN ($in)", $imp['reti'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL
		if ( ! $canali ) {
			return $esito;
		}
		$rete = array();
		foreach ( $canali as $c ) {
			$rete[ (int) $c->id ] = $c->social_network;
		}
		$ids  = implode( ',', array_map( 'intval', array_keys( $rete ) ) );
		$righe = (array) $wpdb->get_results( "SELECT id, channel_id, `{$tab['post']}` AS wp_post_id, customization_data FROM `{$tab['schedules']}` WHERE status = 'not_sent' AND channel_id IN ($ids)" ); // phpcs:ignore WordPress.DB.PreparedSQL

		foreach ( $righe as $r ) {
			$dati = json_decode( (string) $r->customization_data, true );
			if ( ! is_array( $dati ) || 'all_images' !== ( $dati['upload_media_type'] ?? '' ) ) {
				continue;
			}
			++$esito['trovate'];
			$slide = self::slide( (int) $r->wp_post_id );
			if ( count( $slide ) < $imp['minimo'] ) {
				continue;
			}
			$dati['upload_media']         = true;
			$dati['upload_media_type']    = 'custom';
			$dati['media_list_to_upload'] = $slide;
			$esito['dettaglio'][]         = array( (int) $r->id, (int) $r->wp_post_id, $rete[ (int) $r->channel_id ], count( $slide ) );
			if ( ! $prova ) {
				$ok = $wpdb->update( $tab['schedules'], array( 'customization_data' => wp_json_encode( $dati ) ), array( 'id' => (int) $r->id, 'status' => 'not_sent' ) );
				if ( $ok ) {
					++$esito['cambiate'];
				}
			}
		}
		if ( ! $prova ) {
			update_option( self::LOG, $esito, false );
		}
		return $esito;
	}

	public static function sistema_ora() {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'staipa_caroselli_fsp_ora' ) ) {
			wp_die( 'Non permesso.' );
		}
		self::sistema();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&fatto=1' ) );
		exit;
	}

	/* ---------- pagina ---------- */

	public static function menu() {
		Staipa_Menu::pagina( 'Caroselli per FS Poster', 'Caroselli FS Poster', 'manage_options', self::PAGE, array( __CLASS__, 'pagina' ), 11 );
	}

	public static function pagina() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$imp    = self::impostazioni();
		$motivo = '';
		$tab    = self::tabelle( $motivo );
		$prova  = self::sistema( true );
		$ultimo = get_option( self::LOG );
		?>
		<div class="wrap">
			<h1>Caroselli per FS Poster</h1>
			<?php if ( isset( $_GET['fatto'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification ?>
				<div class="notice notice-success"><p>Controllo eseguito.</p></div>
			<?php endif; ?>
			<form method="post" action="options.php" style="max-width:900px">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<tr><th scope="row">TikTok</th><td><label><input type="checkbox" name="<?php echo esc_attr( self::OPTION ); ?>[tiktok]" value="1" <?php checked( $imp['tiktok'] ); ?>> Le nuove condivisioni TikTok usano "Tutti i media allegati" invece della sola immagine in evidenza</label></td></tr>
					<tr><th scope="row"><label for="cfsp-reti">Reti senza copertina</label></th><td><input id="cfsp-reti" class="regular-text" name="<?php echo esc_attr( self::OPTION ); ?>[reti]" value="<?php echo esc_attr( implode( ', ', $imp['reti'] ) ); ?>"><p class="description">Nomi delle reti di FS Poster, separati da virgola (es. <code>instagram, tiktok</code>). Lascia vuoto per spegnere questa parte.</p></td></tr>
					<tr><th scope="row"><label for="cfsp-min">Immagini minime</label></th><td><input id="cfsp-min" type="number" min="1" max="20" name="<?php echo esc_attr( self::OPTION ); ?>[minimo]" value="<?php echo (int) $imp['minimo']; ?>"><p class="description">Sotto questo numero di immagini allegate (senza contare l'immagine in evidenza) la condivisione resta com'è.</p></td></tr>
				</table>
				<?php submit_button( 'Salva' ); ?>
			</form>

			<h2>Stato</h2>
			<ul style="list-style:disc;padding-left:20px;max-width:900px">
				<li>Tabelle di FS Poster: <?php echo $tab ? 'trovate (<code>' . esc_html( $tab['schedules'] ) . '</code>, <code>' . esc_html( $tab['channels'] ) . '</code>)' : '<strong>' . esc_html( $motivo ) . ' Il modulo non cambia nulla.</strong>'; ?></li>
				<li>Condivisioni in attesa con "Tutti i media allegati" sulle reti scelte: <?php echo (int) $prova['trovate']; ?>, di cui da sistemare ora: <?php echo count( $prova['dettaglio'] ); ?>.</li>
				<li>Ultimo controllo automatico: <?php echo is_array( $ultimo ) ? esc_html( wp_date( 'j/n/Y H:i', (int) $ultimo['quando'] ) ) . ', condivisioni cambiate: ' . (int) $ultimo['cambiate'] : 'non ancora eseguito'; ?>. Il controllo gira ogni 5 minuti e poco dopo ogni salvataggio di un articolo.</li>
			</ul>
			<?php if ( $prova['dettaglio'] ) : ?>
				<table class="widefat striped" style="max-width:900px"><thead><tr><th>Condivisione</th><th>Articolo</th><th>Rete</th><th>Immagini</th></tr></thead><tbody>
				<?php foreach ( $prova['dettaglio'] as $d ) : ?>
					<tr><td><?php echo (int) $d[0]; ?></td><td><a href="<?php echo esc_url( get_edit_post_link( $d[1] ) ); ?>"><?php echo esc_html( get_the_title( $d[1] ) ); ?></a></td><td><?php echo esc_html( $d[2] ); ?></td><td><?php echo (int) $d[3]; ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
			<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=staipa_caroselli_fsp_ora' ), 'staipa_caroselli_fsp_ora' ) ); ?>">Controlla e sistema ora</a></p>
		</div>
		<?php
	}

	public static function guide_row() {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p>Serve solo se usi <strong>FS Poster</strong> e alleghi agli articoli immagini pensate per i social (per esempio un carosello 4:5). Fa due cose, che si regolano in <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ); ?>">Staipa → Caroselli FS Poster</a>:</p>
				<ul style="list-style:disc;padding-left:20px">
					<li><strong>TikTok con tutte le immagini:</strong> FS Poster manda a TikTok sempre e solo l'immagine in evidenza e non lascia cambiarlo. Con il modulo le nuove condivisioni TikTok usano "Tutti i media allegati", come si può già scegliere per Instagram.</li>
					<li><strong>Caroselli senza copertina:</strong> con "Tutti i media allegati" FS Poster mette per prima anche l'immagine in evidenza. Su Instagram la prima immagine decide il formato di tutto il carosello, quindi una copertina orizzontale taglia le slide verticali. Ogni 5 minuti, e poco dopo ogni salvataggio di un articolo, il modulo passa le condivisioni in attesa delle reti scelte a "Personalizzato", con le sole immagini allegate all'articolo (senza l'immagine in evidenza), nell'ordine della libreria media. Gli orari non cambiano.</li>
				</ul>
				<p>Le immagini allegate sono quelle caricate dall'articolo o collegate a lui nella libreria media, anche se non compaiono nel testo. Se un articolo ne ha meno del minimo impostato, la condivisione resta com'è.</p>
				<p>Il modulo non modifica FS Poster: legge le sue tabelle e, se dopo un aggiornamento non le riconosce più, non cambia nulla e lo scrive nella sua pagina. Spegnendo il modulo torna il comportamento originale di FS Poster (le condivisioni già cambiate restano come sono).</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Tiktok_Fs_Poster::init();
