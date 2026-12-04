<?php
/**
 * Disinstallazione: cancella impostazioni, copie in cache e miniature dei video salvate da questo plugin.
 * Non tocca articoli e pagine: gli shortcode rimasti nei testi restano scritti così come sono.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'staipa_contenuti', 'staipa_categories_cache_ver', 'svc_cache_gen', 'svc_last_refresh' ) as $o ) {
	delete_option( $o );
}
delete_transient( 'staipa_friend_sites_html' );

// Opzioni e transient con nome variabile (una per feed, playlist, video o articolo).
staipa_contenuti_cancella_prefissi( array( 'staipa_rss_last_', 'staipa_rss_match_', 'svc_classic_last_', '_transient_staipa_categories_', '_transient_timeout_staipa_categories_', '_transient_rss_feed_', '_transient_timeout_rss_feed_', '_transient_staipa_rel_', '_transient_timeout_staipa_rel_', '_transient_svc_', '_transient_timeout_svc_' ) );

wp_clear_scheduled_hook( 'svc_refresh_thumbs' );

// Miniature dei video salvate in uploads/staipa-video-cards/.
$up  = wp_upload_dir( null, false );
$dir = trailingslashit( $up['basedir'] ) . 'staipa-video-cards/';
if ( is_dir( $dir ) ) {
	foreach ( (array) glob( $dir . '*' ) as $f ) {
		if ( is_file( $f ) ) {
			@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
	}
	foreach ( (array) glob( $dir . '.htaccess' ) as $f ) {
		@unlink( $f ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}
	@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
}

/** Cancella le opzioni (e i transient) il cui nome comincia esattamente con uno dei prefissi. */
function staipa_contenuti_cancella_prefissi( $prefissi ) {
	global $wpdb;
	foreach ( $prefissi as $prefisso ) {
		$nomi = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", str_replace( '_', '%', $prefisso ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $nomi as $nome ) {
			if ( 0 === strpos( $nome, $prefisso ) ) {
				delete_option( $nome );
			}
		}
	}
}
