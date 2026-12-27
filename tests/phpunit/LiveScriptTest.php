<?php
/**
 * Assets\LiveScript: the v0.2 script and the highlight style are on a page only when F8 to F10 render
 * (SPEC §9b component 20, §10 v0.2).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Assets\LabelScript;
use Performant\OpeningHours\Assets\LiveScript;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use WP_UnitTestCase;

/**
 * Each test starts with the handles registered, as `init` does, and nothing enqueued.
 */
class LiveScriptTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		LabelScript::register();
		LiveScript::register();
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );
	}

	protected function tearDown(): void {
		wp_dequeue_script( LabelScript::HANDLE );
		wp_deregister_script( LabelScript::HANDLE );
		wp_dequeue_script( LiveScript::HANDLE );
		wp_deregister_script( LiveScript::HANDLE );
		wp_dequeue_style( LiveScript::STYLE );
		wp_deregister_style( LiveScript::STYLE );
		parent::tearDown();
	}

	private function script_queued(): bool {
		return wp_script_is( LiveScript::HANDLE, 'enqueued' );
	}

	private function style_queued(): bool {
		return wp_style_is( LiveScript::STYLE, 'enqueued' );
	}

	public function test_registers_a_deferred_footer_script_after_the_label_script(): void {
		$script = wp_scripts()->query( LiveScript::HANDLE, 'registered' );
		$this->assertInstanceOf( \_WP_Dependency::class, $script );
		$this->assertSame( array( LabelScript::HANDLE ), $script->deps );
		$this->assertStringEndsWith( 'assets/live.js', $script->src );
		$this->assertSame( 'defer', wp_scripts()->get_data( LiveScript::HANDLE, 'strategy' ) );
		$this->assertSame( 1, wp_scripts()->get_data( LiveScript::HANDLE, 'group' ) );
		$this->assertTrue( wp_style_is( LiveScript::STYLE, 'registered' ) );
	}

	public function test_the_v01_shortcode_enqueues_neither(): void {
		$this->assertNotSame( '', do_shortcode( '[performant_opening_hours]' ) );
		$this->assertTrue( wp_script_is( LabelScript::HANDLE, 'enqueued' ) );
		$this->assertFalse( $this->script_queued() );
		$this->assertFalse( $this->style_queued() );
	}

	/**
	 * Soon, countdown or until on the label: the script, not the style.
	 *
	 * @dataProvider label_options
	 *
	 * @param string $option The shortcode attribute.
	 */
	public function test_a_label_option_enqueues_the_script_but_not_the_style( string $option ): void {
		do_shortcode( '[performant_opening_hours ' . $option . '="yes"]' );
		$this->assertTrue( $this->script_queued() );
		$this->assertFalse( $this->style_queued() );
	}

	/**
	 * The three label options.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function label_options(): array {
		return array(
			'soon'      => array( 'soon' ),
			'countdown' => array( 'countdown' ),
			'until'     => array( 'until' ),
		);
	}

	public function test_highlight_enqueues_the_script_and_the_style(): void {
		do_shortcode( '[performant_opening_hours highlight="yes" label="no"]' );
		$this->assertTrue( $this->script_queued() );
		$this->assertTrue( $this->style_queued() );
	}

	public function test_a_page_with_nothing_rendered_enqueues_nothing(): void {
		$this->assertFalse( $this->script_queued() );
		$this->assertFalse( $this->style_queued() );
	}

	/**
	 * The editor's preview keeps the neutral text: nothing in a REST request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_nothing_is_enqueued_in_a_rest_request(): void {
		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, in a separate process.
		do_shortcode( '[performant_opening_hours highlight="yes" soon="yes" countdown="yes" until="yes"]' );
		$this->assertFalse( $this->script_queued() );
		$this->assertFalse( $this->style_queued() );
	}

	public function test_the_script_is_at_most_one_kilobyte_gzipped(): void {
		$source = file_get_contents( PERFHOURS_DIR . '/assets/live.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertIsString( $source );
		$this->assertLessThanOrEqual( 1024, strlen( (string) gzencode( $source, 9 ) ) );
	}

	public function test_the_style_is_at_most_300_bytes(): void {
		$this->assertLessThanOrEqual( 300, (int) filesize( PERFHOURS_DIR . '/assets/highlight.css' ) );
	}
}
