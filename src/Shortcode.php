<?php
/**
 * The [performant_opening_hours] shortcode (SPEC F3, §9 component 8).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours;

use Performant\OpeningHours\Render\Table;

/**
 * Prints the hours table in the classic editor and in text widgets (core runs shortcodes in widget_text_content).
 */
final class Shortcode {

	public const TAG = 'performant_opening_hours';

	/**
	 * Registers the shortcode. Nothing runs until a page uses it.
	 */
	public static function register(): void {
		add_shortcode( self::TAG, array( self::class, 'render' ) );
	}

	/**
	 * The table; '' when there are no hours to show.
	 *
	 * @param array<string, string>|string $atts The shortcode's attributes ('' when there are none).
	 * @return string
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'label'      => 'yes',
				'exceptions' => 'yes',
				'highlight'  => 'no',
				'soon'       => 'no',
				'countdown'  => 'no',
				'until'      => 'no',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		return Table::render(
			array(
				'label'      => self::is_on( $atts['label'] ),
				'exceptions' => self::is_on( $atts['exceptions'] ),
				'highlight'  => self::is_yes( $atts['highlight'] ),
				'soon'       => self::is_yes( $atts['soon'] ),
				'countdown'  => self::is_yes( $atts['countdown'] ),
				'until'      => self::is_yes( $atts['until'] ),
			)
		);
	}

	/**
	 * Only "no" turns a part off, so a typo never hides it.
	 *
	 * @param mixed $value The attribute's value.
	 * @return bool
	 */
	private static function is_on( $value ): bool {
		return 'no' !== strtolower( trim( (string) $value ) );
	}

	/**
	 * Only "yes" turns a new option on, so a typo keeps the v0.1 output.
	 *
	 * @param mixed $value The attribute's value.
	 * @return bool
	 */
	private static function is_yes( $value ): bool {
		return 'yes' === strtolower( trim( (string) $value ) );
	}
}
