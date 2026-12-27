<?php
/**
 * The performant-opening-hours/if-open block (SPEC F7, §9b component 18).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Block;

/**
 * A container block: its inner blocks print inside the open or closed wrapper, through perfhours_render_if().
 */
final class Conditional {

	/**
	 * Registers the block from blocks/if-open/block.json.
	 */
	public static function register(): void {
		register_block_type(
			PERFHOURS_DIR . '/blocks/if-open',
			array( 'render_callback' => array( self::class, 'render' ) )
		);
	}

	/**
	 * The wrapper around the inner blocks' HTML.
	 *
	 * @param array<string, mixed> $attributes The block's attributes, defaults filled in by core.
	 * @param string               $content    The inner blocks, rendered.
	 * @return string
	 */
	public static function render( array $attributes, string $content = '' ): string {
		return perfhours_render_if( (string) ( $attributes['state'] ?? 'open' ), $content );
	}
}
