<?php
/**
 * The open-now label element: its intervals, its texts and the neutral text (SPEC F4, §9 component 6).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Render;

use Performant\OpeningHours\Assets\LabelScript;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Time\Intervals;

/**
 * Prints the label with the intervals for the next 14 days; the visitor's browser decides open or closed,
 * so a cached page stays right (P5). The server never prints "Open now" or "Closed now" as element text.
 */
final class Label {

	/** Encodes the intervals so no character in them can end the attribute or the element. */
	private const JSON_FLAGS = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

	/** How many days of intervals the label carries. */
	private const DAYS = 14;

	/**
	 * The label markup, or an empty string when the owner has saved no hours.
	 *
	 * @param int $now Unix time.
	 * @return string
	 */
	public static function render( int $now ): string {
		$store = new Store();
		if ( ! $store->has_saved_hours() ) {
			return '';
		}

		$intervals = new Intervals( $store->week(), $store->exceptions(), wp_timezone() );
		$window    = $intervals->absolute( $now, self::DAYS );
		$texts     = self::texts( $store );

		LabelScript::enqueue();

		return sprintf(
			'<p class="perfhours-label" aria-live="polite" data-perfhours-intervals="%1$s" data-perfhours-until="%2$s" data-perfhours-text-open="%3$s" data-perfhours-text-closed="%4$s">%5$s</p>',
			esc_attr( (string) wp_json_encode( $window['intervals'], self::JSON_FLAGS ) ),
			esc_attr( (string) $window['until'] ),
			esc_attr( $texts['open'] ),
			esc_attr( $texts['closed'] ),
			esc_html( $texts['neutral'] )
		);
	}

	/**
	 * The three texts: the stored ones, each replaced by the perfhours_label_texts filter when it gives a non-empty string.
	 *
	 * @param Store $store The settings.
	 * @return array{neutral: string, open: string, closed: string}
	 */
	private static function texts( Store $store ): array {
		$texts    = $store->texts();
		$filtered = apply_filters( 'perfhours_label_texts', $texts );
		if ( ! is_array( $filtered ) ) {
			return $texts;
		}

		foreach ( array_keys( $texts ) as $key ) {
			if ( isset( $filtered[ $key ] ) && is_string( $filtered[ $key ] ) && '' !== $filtered[ $key ] ) {
				$texts[ $key ] = $filtered[ $key ];
			}
		}
		return $texts;
	}
}
