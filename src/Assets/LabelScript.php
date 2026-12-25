<?php
/**
 * The open-now script: registered on init, enqueued only when a label renders (SPEC F4, §9 component 9).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Assets;

/**
 * One small deferred script per page however many labels it has, and none on a page without a label,
 * so pages that don't show the hours pay nothing (SPEC §10).
 */
final class LabelScript {

	public const HANDLE = 'perfhours-label';

	/**
	 * Register the script (on init).
	 */
	public static function register(): void {
		$src = plugins_url( 'assets/label.js', PERFHOURS_FILE );
		if ( '' === $src ) {
			return;
		}
		wp_register_script(
			self::HANDLE,
			$src,
			array(),
			PERFHOURS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Enqueue the script for this page. Not in a REST request: the block editor's preview keeps the neutral text.
	 */
	public static function enqueue(): void {
		if ( wp_is_serving_rest_request() ) {
			return;
		}
		wp_enqueue_script( self::HANDLE );
	}
}
