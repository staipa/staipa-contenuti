<?php
/**
 * Era il plugin:       Staipa Timed Reveal
 * Description:       Nasconde una porzione di contenuto fino a una data/ora, mostrando un conto alla rovescia prima dello "sblocco".
 * Version: 1.1
 * Author:            Stefano Giolo
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       staipa-timed-reveal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Staipa_Timed_Reveal {

	const VERSION = '1.1';
	const SHORTCODE = 'staipa_timed_reveal';

	public static function init(): void {
		add_shortcode( self::SHORTCODE, [ __CLASS__, 'shortcode' ] );
		add_action( 'wp_enqueue_scripts', [ __CLASS__, 'register_assets' ] );
		// Allo scoccare dell'ora svuota la cache della pagina, così il contenuto compare a tutti.
		add_action( 'save_post', [ __CLASS__, 'schedule_flush' ], 20, 2 );
		add_action( 'staipa_timed_reveal_flush', [ __CLASS__, 'flush' ], 10, 2 );
		add_action( 'after_plugin_row_' . plugin_basename( __FILE__ ), [ __CLASS__, 'guide_row' ] );
	}

	public static function register_assets(): void {
		$handle = 'staipa-timed-reveal';
		wp_register_script(
			$handle,
			plugins_url( 'assets/staipa-timed-reveal.js', __FILE__ ),
			[],
			self::VERSION,
			true
		);

		wp_register_style(
			$handle,
			plugins_url( 'assets/staipa-timed-reveal.css', __FILE__ ),
			[],
			self::VERSION
		);
	}

	/**
	 * Shortcode:
	 * [staipa_timed_reveal at="2026-02-20 10:00" before="Arriva tra:" format="%D giorni %H:%M:%S" js_switch="0"]
	 *   Contenuto che appare dopo la data/ora
	 * [/staipa_timed_reveal]
	 *
	 * Attributes:
	 * - at (required): target datetime in site timezone, format "Y-m-d H:i" or "Y-m-d H:i:s"
	 * - before: text shown above countdown (optional)
	 * - after_title: text shown above revealed content (optional) (only when js_switch=1; otherwise ignored)
	 * - format: countdown format tokens: %D %H %M %S (optional)
	 * - js_switch: "1" to let JS switch visibility (helps with aggressive caching), default "0" (server-side reveal)
	 * - class: extra CSS classes (optional)
	 */
	public static function shortcode( $atts, $content = null ): string {
		$atts = shortcode_atts(
			[
				'at'          => '',
				'before'      => __( 'Mancano:', 'staipa-timed-reveal' ),
				'after_title' => '',
				'format'      => '%D giorni %H:%M:%S',
				'js_switch'   => '0',
				'class'       => '',
			],
			$atts,
			self::SHORTCODE
		);

		$target_raw = trim( (string) $atts['at'] );
		if ( $target_raw === '' ) {
			return self::render_error( __( 'Staipa Timed Reveal: manca l\'attributo "at" (es. 2026-02-20 10:00).', 'staipa-timed-reveal' ) );
		}

		$tz = wp_timezone(); // Site timezone
		$target = date_create_immutable( $target_raw, $tz );
		if ( ! $target ) {
			return self::render_error( __( 'Staipa Timed Reveal: data/ora non valida. Usa "YYYY-MM-DD HH:MM" (es. 2026-02-20 10:00).', 'staipa-timed-reveal' ) );
		}

		$now = new DateTimeImmutable( 'now', $tz );

		$js_switch = self::is_truthy( $atts['js_switch'] );
		$extra_class = sanitize_html_class( 'staipa-timed-reveal' );
		$user_class = trim( (string) $atts['class'] );
		if ( $user_class !== '' ) {
			// allow multiple classes
			$classes = preg_split( '/\s+/', $user_class );
			$classes = array_filter( array_map( 'sanitize_html_class', $classes ) );
			$user_class = implode( ' ', $classes );
		}

		$wrap_classes = $extra_class . ( $user_class ? ' ' . $user_class : '' );

		$target_iso = esc_attr( $target->format( DateTimeInterface::ATOM ) );
		$format = esc_attr( (string) $atts['format'] );
		$before_text = wp_kses_post( (string) $atts['before'] );
		$after_title = wp_kses_post( (string) $atts['after_title'] );

		$revealed = do_shortcode( $content ?? '' );
		$revealed = wp_kses_post( $revealed );

		// Enqueue assets only when shortcode is used.
		wp_enqueue_script( 'staipa-timed-reveal' );
		wp_enqueue_style( 'staipa-timed-reveal' );

		$id = 'str-' . wp_generate_uuid4();

		if ( ! $js_switch ) {
			// Server-side reveal (more secure). Beware page cache: if cached before target, it may keep showing countdown.
			if ( $now >= $target ) {
				return self::wrap(
					$id,
					$wrap_classes,
					'<div class="str-after" data-state="after">' . $revealed . '</div>',
					$target_iso,
					$format,
					$before_text,
					$after_title,
					'after'
				);
			}

			$countdown = self::render_countdown_box( $before_text, $target_iso, $format );
			return self::wrap(
				$id,
				$wrap_classes,
				'<div class="str-before" data-state="before">' . $countdown . '</div>', // il contenuto nascosto NON viene scritto nella pagina prima dell'ora
				$target_iso,
				$format,
				$before_text,
				$after_title,
				'before'
			);
		}

		// JS switch mode: output both, JS decides which one to show (helps with caching).
		$countdown = self::render_countdown_box( $before_text, $target_iso, $format );
		$after_head = $after_title ? '<div class="str-after-title">' . $after_title . '</div>' : '';
		$html =
			'<div class="str-before" data-state="before">' . $countdown . '</div>' .
			'<div class="str-after" data-state="after" style="display:none">' . $after_head . $revealed . '</div>';

		return self::wrap(
			$id,
			$wrap_classes,
			$html,
			$target_iso,
			$format,
			$before_text,
			$after_title,
			'auto'
		);
	}

	private static function wrap( string $id, string $classes, string $inner, string $target_iso, string $format, string $before_text, string $after_title, string $state ): string {
		return sprintf(
			'<div id="%1$s" class="%2$s" data-target="%3$s" data-format="%4$s" data-state="%5$s">%6$s</div>',
			esc_attr( $id ),
			esc_attr( $classes ),
			$target_iso,
			$format,
			esc_attr( $state ),
			$inner
		);
	}

	private static function render_countdown_box( string $before_text, string $target_iso, string $format ): string {
		// Countdown placeholder; JS will fill it.
		return sprintf(
			'<div class="str-box"><div class="str-label">%1$s</div><div class="str-countdown" aria-live="polite" data-target="%2$s" data-format="%3$s">--:--:--</div></div>',
			$before_text,
			$target_iso,
			$format
		);
	}

	private static function render_error( string $message ): string {
		return '<div class="staipa-timed-reveal str-error">' . esc_html( $message ) . '</div>';
	}

	private static function is_truthy( $value ): bool {
		$v = strtolower( trim( (string) $value ) );
		return in_array( $v, [ '1', 'true', 'yes', 'on' ], true );
	}
	/** Programma lo svuotamento della cache della pagina all'ora di ogni sblocco. */
	public static function schedule_flush( $post_id, $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( $post->post_status !== 'publish' || ! has_shortcode( $post->post_content, self::SHORTCODE ) ) {
			return;
		}
		if ( ! preg_match_all( '/' . get_shortcode_regex( [ self::SHORTCODE ] ) . '/s', $post->post_content, $m ) ) {
			return;
		}
		foreach ( $m[3] as $raw_atts ) {
			$atts   = shortcode_parse_atts( $raw_atts );
			$target = ! empty( $atts['at'] ) ? date_create_immutable( trim( (string) $atts['at'] ), wp_timezone() ) : false;
			if ( ! $target ) {
				continue;
			}
			$ts = $target->getTimestamp();
			if ( $ts > time() && ! wp_next_scheduled( 'staipa_timed_reveal_flush', [ (int) $post_id, $ts ] ) ) {
				wp_schedule_single_event( $ts + 5, 'staipa_timed_reveal_flush', [ (int) $post_id, $ts ] );
			}
		}
	}

	/** Svuota la cache della pagina (WordPress e WP Fastest Cache). */
	public static function flush( $post_id, $ts = 0 ): void {
		clean_post_cache( (int) $post_id );
		if ( function_exists( 'wpfc_clear_post_cache_by_id' ) ) {
			wpfc_clear_post_cache_by_id( (int) $post_id );
		}
		do_action( 'staipa_timed_reveal_flushed', (int) $post_id );
	}

	/** Guida rapida nella pagina dei plugin. */
	public static function guide_row(): void {
		$cols = isset( $GLOBALS['wp_list_table'] ) ? $GLOBALS['wp_list_table']->get_column_count() : 4;
		?>
		<tr class="plugin-update-tr active"><td colspan="<?php echo (int) $cols; ?>" class="plugin-update colspanchange">
			<details style="margin:4px 0 10px 40px">
				<summary style="cursor:pointer"><strong>Guida rapida</strong></summary>
				<p><code>[staipa_timed_reveal at="2026-12-01 10:00"]Testo che compare all'ora indicata[/staipa_timed_reveal]</code></p>
				<p>Prima dell'ora mostra un conto alla rovescia. <code>before="Mancano:"</code> cambia la scritta sopra il conto alla rovescia; <code>format="%D giorni %H:%M:%S"</code> cambia il formato; <code>class="..."</code> aggiunge classi CSS.</p>
				<p><strong>Modalità normale (consigliata):</strong> il testo nascosto non è nella pagina finché non arriva l'ora, quindi nessuno può leggerlo in anticipo. All'ora indicata la cache della pagina viene svuotata e chi la sta guardando la vede ricaricarsi da sola.</p>
				<p><strong>Modalità <code>js_switch="1"</code>:</strong> il testo è già nella pagina, nascosto, e il browser lo mostra all'ora giusta. Più semplice, ma chi guarda il codice lo legge prima. Con questa modalità si può usare <code>after_title="..."</code>.</p>
			</details>
		</td></tr>
		<?php
	}
}

Staipa_Timed_Reveal::init();
