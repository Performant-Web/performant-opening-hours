<?php
/**
 * Plugin entry point.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		add_action( 'init', array( Shortcode::class, 'register' ) );
		add_action( 'init', array( Shortcode\Conditional::class, 'register' ) );
		add_action( 'init', array( Block::class, 'register' ) );
		add_action( 'init', array( Block\Conditional::class, 'register' ) );
		add_action( 'init', array( Assets\LabelScript::class, 'register' ) );
		add_action( 'init', array( Assets\LiveScript::class, 'register' ) );

		add_action( 'admin_menu', array( Admin\Screen::class, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( Admin\Screen::class, 'enqueue_styles' ) );
		add_action( 'admin_post_perfhours_save', array( Admin\Save::class, 'handle' ) );
		add_action( 'admin_post_perfhours_remove_exception', array( Admin\Save::class, 'remove' ) );
		Diagnostics::register();
		Schema\Output::register();

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfhours_loaded' );
	}
}
