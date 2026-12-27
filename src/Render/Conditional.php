<?php
/**
 * The wrapper for conditional content: hidden until the visitor's browser says the state matches
 * (SPEC F7, §9b component 16).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Render;

use Performant\OpeningHours\Assets\LiveScript;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Time\Intervals;

/**
 * Prints the content in an element that carries the label's intervals. Both `hidden` and an inline
 * `display:none` are set, so a theme's CSS on the element cannot show it; the script removes both.
 * The content is in the page's HTML either way: this is not a way to keep anything private.
 */
final class Conditional {

	/** How many days of intervals the wrapper carries, as the label does. */
	private const DAYS = 14;

	/**
	 * The wrapper, or '' (and one log line) when the state is not "open" or "closed".
	 *
	 * @param string $state   open or closed.
	 * @param string $content The HTML to show when the state matches.
	 * @param int    $now     Unix time.
	 * @return string
	 */
	public static function render( string $state, string $content, int $now ): string {
		$state = strtolower( trim( $state ) );
		if ( 'open' !== $state && 'closed' !== $state ) {
			error_log( 'Performant Opening Hours: perfhours_render_if needs state "open" or "closed".' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The one line SPEC F7 asks for.
			return '';
		}

		$store  = new Store();
		$window = array(
			'intervals' => array(),
			'until'     => $now + self::DAYS * DAY_IN_SECONDS, // No hours: still covered, so closed content shows (SPEC F7).
		);
		if ( $store->has_saved_hours() ) {
			$window = ( new Intervals( $store->week(), $store->exceptions(), wp_timezone() ) )->absolute( $now, self::DAYS );
		}

		LiveScript::enqueue();

		return sprintf(
			'<div data-perfhours-if="%1$s" data-perfhours-intervals="%2$s" data-perfhours-until="%3$s" hidden style="display:none">%4$s</div>',
			esc_attr( $state ),
			esc_attr( (string) wp_json_encode( $window['intervals'], Label::JSON_FLAGS ) ),
			esc_attr( (string) $window['until'] ),
			$content
		);
	}
}
