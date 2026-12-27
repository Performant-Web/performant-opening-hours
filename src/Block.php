<?php
/**
 * The performant-opening-hours/hours block (SPEC F3, §9 component 7).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours;

use Performant\OpeningHours\Render\Table;

/**
 * A dynamic block: the editor previews it through core's block-renderer route, the page prints Render\Table.
 * It has no style file and no front-end script, so a page without it loads nothing of ours (SPEC §10).
 */
final class Block {

	/**
	 * Registers the block from blocks/hours/block.json.
	 */
	public static function register(): void {
		register_block_type(
			PERFHOURS_DIR . '/blocks/hours',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * The table; '' when there are no hours to show.
	 *
	 * @param array<string, mixed> $attributes The block's attributes, defaults filled in by core.
	 * @return string
	 */
	public static function render( array $attributes ): string {
		return Table::render(
			array(
				'label'      => (bool) ( $attributes['showLabel'] ?? true ),
				'exceptions' => (bool) ( $attributes['showExceptions'] ?? true ),
				'highlight'  => (bool) ( $attributes['highlightToday'] ?? false ),
				'soon'       => (bool) ( $attributes['showSoon'] ?? false ),
				'countdown'  => (bool) ( $attributes['showCountdown'] ?? false ),
				'until'      => (bool) ( $attributes['showUntil'] ?? false ),
			)
		);
	}
}
