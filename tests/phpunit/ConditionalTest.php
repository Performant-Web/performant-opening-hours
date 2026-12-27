<?php
/**
 * Render\Conditional, Shortcode\Conditional and perfhours_render_if() (SPEC F7, §9b components 16 and 19).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Assets\LabelScript;
use Performant\OpeningHours\Assets\LiveScript;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Shortcode;
use WP_UnitTestCase;

/**
 * The wrapper is hidden until the script says the state matches.
 */
class ConditionalTest extends WP_UnitTestCase {

	/**
	 * The captured error log's path.
	 *
	 * @var string
	 */
	private string $log = '';

	/**
	 * The error_log setting to restore.
	 *
	 * @var string
	 */
	private string $old_log = '';

	protected function setUp(): void {
		parent::setUp();
		Shortcode::register();
		Shortcode\Conditional::register();
		LabelScript::register();
		LiveScript::register();
		$this->log     = (string) tempnam( sys_get_temp_dir(), 'perfhours' );
		$this->old_log = (string) ini_get( 'error_log' );
		ini_set( 'error_log', $this->log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Captures the one log line.
	}

	protected function tearDown(): void {
		ini_set( 'error_log', $this->old_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restores it.
		wp_delete_file( $this->log );
		wp_dequeue_script( LiveScript::HANDLE );
		wp_deregister_script( LiveScript::HANDLE );
		wp_dequeue_script( LabelScript::HANDLE );
		wp_deregister_script( LabelScript::HANDLE );
		parent::tearDown();
	}

	private function save_hours(): void {
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );
	}

	private function attribute( string $html, string $name ): string {
		$this->assertSame( 1, preg_match( '/ ' . preg_quote( $name, '/' ) . '="([^"]*)"/', $html, $m ), $name );
		return html_entity_decode( $m[1] );
	}

	public function test_prints_a_hidden_wrapper_with_the_labels_intervals(): void {
		$this->save_hours();
		$html  = do_shortcode( '[performant_opening_hours_if state="open"]Hi[/performant_opening_hours_if]' );
		$label = do_shortcode( '[performant_opening_hours]' );

		$this->assertStringStartsWith( '<div data-perfhours-if="open"', $html );
		$this->assertStringContainsString( ' hidden style="display:none">Hi</div>', $html );
		$this->assertStringNotContainsString( 'class=', $html );
		$this->assertSame( $this->attribute( $label, 'data-perfhours-intervals' ), $this->attribute( $html, 'data-perfhours-intervals' ) );
		$this->assertSame( $this->attribute( $label, 'data-perfhours-until' ), $this->attribute( $html, 'data-perfhours-until' ) );
	}

	public function test_a_bad_state_prints_nothing_and_logs_one_line(): void {
		$this->assertSame( '', do_shortcode( '[performant_opening_hours_if state="maybe"]Hi[/performant_opening_hours_if]' ) );
		$lines = array_filter( explode( "\n", (string) file_get_contents( $this->log ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
		$this->assertCount( 1, $lines );
		$this->assertStringContainsString( 'Performant Opening Hours: perfhours_render_if needs state "open" or "closed".', reset( $lines ) );
	}

	public function test_the_state_is_trimmed_and_lower_cased(): void {
		$this->assertStringContainsString( 'data-perfhours-if="closed"', perfhours_render_if( ' Closed ', 'x' ) );
	}

	public function test_an_inner_shortcode_is_rendered(): void {
		$this->save_hours();
		$html = do_shortcode( '[performant_opening_hours_if state="closed"][performant_opening_hours label="no"][/performant_opening_hours_if]' );
		$this->assertStringContainsString( '<table', $html );
		$this->assertStringNotContainsString( '[performant_opening_hours', $html );
	}

	public function test_with_no_saved_hours_the_wrapper_prints_with_empty_intervals(): void {
		$html = do_shortcode( '[performant_opening_hours_if state="closed"]Hi[/performant_opening_hours_if]' );
		$this->assertSame( '[]', $this->attribute( $html, 'data-perfhours-intervals' ) );
	}

	public function test_no_inner_content_prints_an_empty_wrapper(): void {
		$this->assertStringContainsString( '></div>', perfhours_render_if( 'open', '' ) );
	}

	public function test_the_function_matches_the_shortcode(): void {
		$this->save_hours();
		$this->assertSame(
			do_shortcode( '[performant_opening_hours_if state="closed"]<p>x</p>[/performant_opening_hours_if]' ),
			perfhours_render_if( 'closed', '<p>x</p>' )
		);
	}

	public function test_the_wrapper_enqueues_the_live_script(): void {
		perfhours_render_if( 'open', 'x' );
		$this->assertTrue( wp_script_is( LiveScript::HANDLE, 'enqueued' ) );
	}

	/**
	 * Nothing is enqueued in a REST request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_nothing_is_enqueued_in_a_rest_request(): void {
		define( 'REST_REQUEST', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, in a separate process.
		LiveScript::register();
		perfhours_render_if( 'open', 'x' );
		$this->assertFalse( wp_script_is( LiveScript::HANDLE, 'enqueued' ) );
	}
}
