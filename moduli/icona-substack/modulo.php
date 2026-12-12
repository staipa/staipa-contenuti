<?php
/**
 * Modulo "Icona Substack": aggiunge Substack ai servizi del blocco Icone social (core/social-link).
 * WordPress non ha l'icona di Substack: senza questo modulo un link con service "substack"
 * mostra l'icona generica di condivisione.
 * Lato sito usa il filtro block_core_social_link_get_services (WordPress 6.9 e successivi);
 * nell'editor registra la variante "Substack", così si può scegliere dal blocco come le altre icone.
 * Icona: Simple Icons (CC0).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Icona_Substack {

	const PATH = 'M22.539 8.242H1.46V5.406h21.08v2.836zM1.46 10.812V24L12 18.11 22.54 24V10.812H1.46zM22.54 0H1.46v2.836h21.08V0z';

	public static function init() {
		add_filter( 'block_core_social_link_get_services', array( __CLASS__, 'servizio' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor' ) );
	}

	public static function svg() {
		return '<svg width="24" height="24" viewBox="0 0 24 24" version="1.1" xmlns="http://www.w3.org/2000/svg" aria-hidden="true" focusable="false"><path d="' . self::PATH . '"></path></svg>';
	}

	public static function servizio( $servizi ) {
		if ( is_array( $servizi ) && ! isset( $servizi['substack'] ) ) {
			$servizi['substack'] = array(
				'name' => 'Substack',
				'icon' => self::svg(),
			);
		}
		return $servizi;
	}

	public static function editor() {
		$js = 'wp.domReady(function(){var el=wp.element.createElement;'
			. 'var icona=el("svg",{width:24,height:24,viewBox:"0 0 24 24",xmlns:"http://www.w3.org/2000/svg"},el("path",{d:' . wp_json_encode( self::PATH ) . '}));'
			. 'if(!wp.blocks.getBlockVariations("core/social-link").some(function(v){return v.name==="substack";})){'
			. 'wp.blocks.registerBlockVariation("core/social-link",{name:"substack",title:"Substack",icon:icona,attributes:{service:"substack"},isActive:["service"]});}});';
		wp_add_inline_script( 'wp-blocks', $js );
	}
}

Staipa_Icona_Substack::init();
