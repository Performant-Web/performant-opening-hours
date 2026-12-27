<?php
/**
 * The [performant_opening_hours_if] enclosing shortcode (SPEC F7, §9b component 19).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Shortcode;

use Performant\OpeningHours\Render\Conditional as Wrapper;

/**
 * Wraps its content for the open or closed state; inner shortcodes run as they do outside.
 */
final class Conditional {

	public const TAG = 'performant_opening_hours_if';

	/**
	 * Registers the shortcode.
	 */
	public static function register(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * The wrapper; '' for a bad state.
	 *
	 * @param array<string, string>|string $atts    The attributes ('' when there are none).
	 * @param string|null                  $content The enclosed content.
	 * @return string
	 */
	public static function render( $atts, ?string $content = null ): string {
		$atts = shortcode_atts( array( 'state' => '' ), is_array( $atts ) ? $atts : array(), self::TAG );
		return Wrapper::render( (string) $atts['state'], do_shortcode( (string) $content ), time() );
	}
}
