<?php
/**
 * The v0.2 script and the highlight style: registered on init, enqueued only when F8 to F10 render
 * (SPEC §9b component 20, §10 v0.2).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Assets;

/**
 * One more small deferred script, printed after the v0.1 label script it depends on, and a tiny style
 * for the marked row. A page without a v0.2 option pays for neither (SPEC §10).
 */
final class LiveScript {

	public const HANDLE = 'perfhours-live';

	public const STYLE = 'perfhours-highlight';

	/**
	 * Register the script and the style (on init).
	 */
	public static function register(): void {
		$src = plugins_url( 'assets/live.js', PERFHOURS_FILE );
		if ( '' === $src ) {
			return;
		}
		wp_register_script(
			self::HANDLE,
			$src,
			array( LabelScript::HANDLE ),
			PERFHOURS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_style( self::STYLE, plugins_url( 'assets/highlight.css', PERFHOURS_FILE ), array(), PERFHOURS_VERSION );
	}

	/**
	 * Enqueue the script for this page (soon, countdown or until). Not in a REST request: the editor's
	 * preview keeps the neutral text, as LabelScript does.
	 */
	public static function enqueue(): void {
		if ( wp_is_serving_rest_request() ) {
			return;
		}
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Enqueue the script and the highlight style (F8).
	 */
	public static function enqueue_highlight(): void {
		if ( wp_is_serving_rest_request() ) {
			return;
		}
		wp_enqueue_script( self::HANDLE );
		wp_enqueue_style( self::STYLE );
	}
}
