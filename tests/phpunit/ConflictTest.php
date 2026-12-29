<?php
/**
 * Conflicts: results beside other plugins that use the hooks we use (SPEC §6 Must never 6, §11, QUALITY §9).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Block;
use Performant\OpeningHours\Block\Conditional as BlockConditional;
use Performant\OpeningHours\Admin\Save;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Schema\Output;
use Performant\OpeningHours\Shortcode;
use Performant\OpeningHours\Shortcode\Conditional;
use WP_UnitTestCase;

/**
 * Test doubles of other plugins are closures in this file; nothing third-party is loaded.
 */
class ConflictTest extends WP_UnitTestCase {

	/**
	 * Hooks the doubles added, removed in tearDown.
	 *
	 * @var array<int, array{string, callable, int}>
	 */
	private array $added = array();

	protected function setUp(): void {
		parent::setUp();
		Output::reset();
		update_option( 'timezone_string', 'America/Toronto' );
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		$store = new Store();
		$store->save_week( $week );
		$store->save_schema( true );
		$store->save_address(
			array(
				'streetAddress'   => '1 Main Street',
				'addressLocality' => 'Toronto',
				'addressRegion'   => 'ON',
				'postalCode'      => 'M5V 1A1',
				'addressCountry'  => 'CA',
			)
		);
	}

	protected function tearDown(): void {
		foreach ( $this->added as list( $hook, $callback, $priority ) ) {
			remove_filter( $hook, $callback, $priority );
		}
		remove_shortcode( 'opening_hours' );
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'other-plugin/hours' ) ) {
			unregister_block_type( 'other-plugin/hours' );
		}
		Output::reset();
		parent::tearDown();
	}

	/**
	 * Adds a hook and remembers it.
	 *
	 * @param string   $hook     Hook name.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 */
	private function hook( string $hook, callable $callback, int $priority = 10 ): void {
		add_filter( $hook, $callback, $priority );
		$this->added[] = array( $hook, $callback, $priority );
	}

	/**
	 * Another plugin's JSON-LD echo.
	 *
	 * @param string $type The schema.org type.
	 * @return callable
	 */
	private function json_ld( string $type ): callable {
		return static function () use ( $type ): void {
			echo '<script type="application/ld+json">{"@context":"https://schema.org","@type":"' . $type . '","name":"Other"}</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		};
	}

	/**
	 * What a hook prints.
	 *
	 * @param string $hook Hook name.
	 * @return string
	 */
	private function capture( string $hook ): string {
		// Core's deprecated skip-link callback would trip the test suite's deprecation check.
		remove_action( 'wp_footer', 'the_block_template_skip_link' );
		ob_start();
		do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound
		return (string) ob_get_clean();
	}

	/**
	 * The JSON-LD blocks in markup.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	private function blocks( string $html ): array {
		preg_match_all( '#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches );
		return $matches[1];
	}

	/**
	 * How many of our LocalBusiness blocks the markup holds.
	 *
	 * @param string $html Markup.
	 * @return int
	 */
	private function ours( string $html ): int {
		return substr_count( $html, '#perfhours-business' );
	}

	public function test_schema_plugin_turning_ours_off_leaves_one_block_its_own() {
		$this->hook( 'perfhours_print_schema', '__return_false' );
		$this->hook( 'wp_footer', $this->json_ld( 'LocalBusiness' ) );
		$this->assertNotSame( '', do_shortcode( '[performant_opening_hours]' ) );
		$blocks = $this->blocks( $this->capture( 'wp_footer' ) );
		$this->assertCount( 1, $blocks );
		$this->assertStringContainsString( '"name":"Other"', $blocks[0] );
		$this->assertStringNotContainsString( '#perfhours-business', $blocks[0] );
		$this->assertNotEmpty( perfhours_get_specification() );
	}

	public function test_unrelated_json_ld_is_left_alone_and_ours_prints_once() {
		$this->hook( 'wp_head', $this->json_ld( 'WebSite' ) );
		$this->hook( 'wp_footer', $this->json_ld( 'WebSite' ) );
		$this->assertNotSame( '', do_shortcode( '[performant_opening_hours]' ) );
		$html = $this->capture( 'wp_head' ) . $this->capture( 'wp_footer' );
		$this->assertCount( 3, $this->blocks( $html ) );
		$this->assertSame( 2, substr_count( $html, '"@type":"WebSite","name":"Other"' ) );
		$this->assertSame( 1, $this->ours( $html ) );
	}

	public function test_two_tables_and_the_conditional_shortcode_print_one_block() {
		$this->hook( 'wp_head', $this->json_ld( 'WebSite' ) );
		$this->hook( 'wp_footer', $this->json_ld( 'WebSite' ) );
		do_shortcode( '[performant_opening_hours][performant_opening_hours][performant_opening_hours_if state="open"]x[/performant_opening_hours_if]' );
		$html = $this->capture( 'wp_head' ) . $this->capture( 'wp_footer' );
		$this->assertSame( 1, $this->ours( $html ) );
		$this->assertCount( 3, $this->blocks( $html ) );
	}

	public function test_a_neighbouring_hours_plugin_does_not_displace_ours() {
		$register = static function (): void {
			add_shortcode( 'opening_hours', static fn(): string => '<p>other hours</p>' );
			if ( ! \WP_Block_Type_Registry::get_instance()->is_registered( 'other-plugin/hours' ) ) {
				register_block_type( 'other-plugin/hours', array( 'render_callback' => static fn(): string => '' ) );
			}
			if ( ! has_action( 'admin_post_save_hours' ) ) {
				add_action( 'admin_post_save_hours', '__return_true' );
			}
		};
		$this->hook( 'init', $register, 1 );
		$this->hook( 'init', $register, 99 );
		$this->added[] = array( 'admin_post_save_hours', '__return_true', 10 );
		$register();

		global $shortcode_tags;
		$this->assertSame( array( Shortcode::class, 'render' ), $shortcode_tags['performant_opening_hours'] );
		$this->assertSame( array( Conditional::class, 'render' ), $shortcode_tags['performant_opening_hours_if'] );
		$types = \WP_Block_Type_Registry::get_instance();
		$this->assertSame( array( Block::class, 'render' ), $types->get_registered( 'performant-opening-hours/hours' )->render_callback );
		$this->assertSame( array( BlockConditional::class, 'render' ), $types->get_registered( 'performant-opening-hours/if-open' )->render_callback );
		$this->assertNotFalse( has_action( 'admin_post_perfhours_save', array( Save::class, 'handle' ) ) );
		$this->assertNotFalse( has_action( 'admin_post_perfhours_remove_exception', array( Save::class, 'remove' ) ) );
		$this->assertTrue( shortcode_exists( 'opening_hours' ) );
		$this->assertTrue( $types->is_registered( 'other-plugin/hours' ) );
		$this->assertNotFalse( has_action( 'admin_post_save_hours' ) );

		$out = do_shortcode( '[performant_opening_hours][opening_hours]' );
		$this->assertSame( 1, substr_count( $out, '<table' ) );
		$this->assertSame( 1, substr_count( $out, 'other hours' ) );
	}

	public function test_content_filters_around_ours_keep_one_table_and_the_data_attributes() {
		$wrap = static fn( string $content ): string => '<div class="builder">' . $content . '</div>';
		$this->hook( 'the_content', $wrap, 1 );
		$this->hook( 'the_content', $wrap, 99 );
		$out = apply_filters( 'the_content', '[performant_opening_hours]' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertSame( 1, substr_count( $out, '<table' ) );
		$this->assertSame( 1, substr_count( $out, 'perfhours-label' ) );
		$this->assertMatchesRegularExpression( '/class="perfhours-label"[^>]*data-perfhours-intervals="/', $out );
		$this->assertStringContainsString( 'data-perfhours-text-open="', $out );
	}
}
