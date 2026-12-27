<?php
/**
 * The open-now label element: its intervals, its texts and the neutral text (SPEC F4, §9 component 6).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Render;

use Performant\OpeningHours\Assets\LabelScript;
use Performant\OpeningHours\Assets\LiveScript;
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
	 * @param int                 $now     Unix time.
	 * @param array<string, bool> $options soon, countdown, until: each adds only its own data attributes (SPEC F9, F10).
	 * @return string
	 */
	public static function render( int $now, array $options = array() ): string {
		$store = new Store();
		if ( ! $store->has_saved_hours() ) {
			return '';
		}

		$intervals = new Intervals( $store->week(), $store->exceptions(), wp_timezone() );
		$window    = $intervals->absolute( $now, self::DAYS );
		$texts     = self::texts( $store );
		$soon      = ! empty( $options['soon'] );
		$countdown = ! empty( $options['countdown'] );
		$until     = ! empty( $options['until'] );

		LabelScript::enqueue();
		if ( $soon || $countdown || $until ) {
			LiveScript::enqueue();
		}

		$extra = self::extra_attributes( $store, $texts, $window['intervals'], $soon, $countdown, $until );

		// A live region would announce every minute or every soon change; v0.1 keeps it only without those.
		return sprintf(
			'<p class="perfhours-label"%1$s data-perfhours-intervals="%2$s" data-perfhours-until="%3$s" data-perfhours-text-open="%4$s" data-perfhours-text-closed="%5$s"%6$s>%7$s</p>',
			$soon || $countdown ? '' : ' aria-live="polite"',
			esc_attr( (string) wp_json_encode( $window['intervals'], self::JSON_FLAGS ) ),
			esc_attr( (string) $window['until'] ),
			esc_attr( $texts['open'] ),
			esc_attr( $texts['closed'] ),
			$extra,
			esc_html( $texts['neutral'] )
		);
	}

	/**
	 * The data attributes of the options that are on, each once, as ' name="value"' pieces.
	 *
	 * @param Store                       $store     The settings.
	 * @param array<string, string>       $texts     The label texts.
	 * @param array<int, array<int, int>> $intervals The label's intervals.
	 * @param bool                        $soon      The soon option.
	 * @param bool                        $countdown The countdown option.
	 * @param bool                        $until     The until option.
	 * @return string
	 */
	private static function extra_attributes( Store $store, array $texts, array $intervals, bool $soon, bool $countdown, bool $until ): string {
		$attrs = array();
		if ( $soon || $countdown ) {
			$attrs['soon-window'] = (string) Live::soon_window( $store->soon_minutes() );
		}
		if ( $soon ) {
			$attrs['text-closing-soon'] = $texts['closing_soon'];
			$attrs['text-opening-soon'] = $texts['opening_soon'];
		}
		if ( $countdown ) {
			$attrs['text-closes-in'] = $texts['closes_in'];
			$attrs['text-opens-in']  = $texts['opens_in'];
			$attrs['units']          = (string) wp_json_encode( Live::units(), self::JSON_FLAGS );
		}
		if ( $until ) {
			$attrs['text-open-until'] = $texts['open_until'];
			$attrs['text-opens-at']   = $texts['opens_at'];
			$attrs['labels']          = (string) wp_json_encode( Live::labels( $intervals, wp_timezone(), (string) get_option( 'time_format' ) ), self::JSON_FLAGS );
			$attrs['long-after']      = (string) Live::LONG_AFTER;
		}

		$html = '';
		foreach ( $attrs as $name => $value ) {
			$html .= ' data-perfhours-' . $name . '="' . esc_attr( $value ) . '"';
		}
		return $html;
	}

	/**
	 * The label texts: the stored ones, each replaced by the perfhours_label_texts filter when it gives a non-empty string.
	 *
	 * @param Store $store The settings.
	 * @return array<string, string>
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
