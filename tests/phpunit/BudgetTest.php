<?php
/**
 * The query budgets (SPEC §10): the page with the block, and our screen with 200 exceptions.
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use Performant\OpeningHours\Admin\Screen;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Schema\Output;
use WP_UnitTestCase;

/**
 * Counts $wpdb queries from a cold request. What WordPress reads before any page (the autoloaded options and the signed-in user) is loaded first and not counted: it is the baseline.
 */
class BudgetTest extends WP_UnitTestCase {

	private const BLOCK = '<!-- wp:performant-opening-hours/hours /-->';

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
		$store->save_exceptions( $this->two_hundred_exceptions() );
	}

	protected function tearDown(): void {
		Output::reset();
		parent::tearDown();
	}

	/**
	 * 200 one-day closures on consecutive dates from 2027-01-01, the most the screen allows.
	 *
	 * @return Exceptions
	 */
	private function two_hundred_exceptions(): Exceptions {
		$exceptions = Exceptions::from_array( array() );
		$this->assertInstanceOf( Exceptions::class, $exceptions );
		$start = new DateTimeImmutable( '2027-01-01' );
		for ( $i = 0; $i < 200; $i++ ) {
			$day        = $start->modify( "+{$i} day" )->format( 'Y-m-d' );
			$exceptions = $exceptions->add(
				array(
					'from'   => $day,
					'to'     => $day,
					'closed' => true,
				)
			);
			$this->assertInstanceOf( Exceptions::class, $exceptions );
		}
		$this->assertSame( 200, $exceptions->count() );
		return $exceptions;
	}

	/**
	 * Empties the object cache, then loads what WordPress loads before any page: the autoloaded options and the signed-in user.
	 */
	private function cold_request(): void {
		wp_cache_flush();
		get_option( 'timezone_string' );
		wp_get_current_user();
	}

	/**
	 * Queries that $callback runs, after a cold request.
	 *
	 * @param callable $callback What to run.
	 * @return int
	 */
	private function queries_for( callable $callback ): int {
		global $wpdb;
		$this->cold_request();
		$before = $wpdb->num_queries;
		$callback();
		return $wpdb->num_queries - $before;
	}

	/**
	 * Renders the block and the schema print, as a page with the block does.
	 */
	private function render_page(): void {
		ob_start();
		do_blocks( self::BLOCK );
		Output::print();
		ob_end_clean();
	}

	/**
	 * Prints one measurement line in the test output; it is never asserted (DECISIONS row 109).
	 *
	 * @param string $label   What was measured.
	 * @param int    $queries Queries counted.
	 * @param float  $started microtime( true ) at the start.
	 */
	private function report( string $label, int $queries, float $started ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite, WordPress.Security.EscapeOutput.OutputNotEscaped
		fwrite( STDERR, sprintf( "\nBudget: %s, %d queries, %.1f ms\n", $label, $queries, ( microtime( true ) - $started ) * 1000 ) );
	}

	public function test_page_with_the_block_reads_options_at_most_once() {
		$started = microtime( true );
		$queries = $this->queries_for( array( $this, 'render_page' ) );
		$this->report( 'block page, first render', $queries, $started );

		$this->assertLessThanOrEqual( 1, $queries );
	}

	public function test_a_second_render_in_the_same_request_reads_nothing() {
		global $wpdb;
		$this->cold_request();
		$this->render_page();

		$before = $wpdb->num_queries;
		$this->render_page();

		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	public function test_our_screen_with_200_exceptions_runs_at_most_8_queries() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$started = microtime( true );
		$queries = $this->queries_for(
			static function () {
				ob_start();
				Screen::render();
				ob_end_clean();
			}
		);
		$this->report( 'settings screen with 200 exceptions', $queries, $started );

		$this->assertLessThanOrEqual( 8, $queries );
	}

	/**
	 * Renders shortcode markup and the schema print, as a page does; returns the HTML.
	 *
	 * @param string $content Post content with the shortcode.
	 * @return string
	 */
	private function render_content( string $content ): string {
		ob_start();
		$html = do_shortcode( $content );
		Output::print();
		ob_end_clean();
		return $html;
	}

	private function reset_assets(): void {
		wp_dequeue_script( 'perfhours-live' );
		wp_dequeue_script( 'perfhours-label' );
		wp_dequeue_style( 'perfhours-highlight' );
	}

	/**
	 * Every day with three ranges, the most the screen allows (14 days x 3 ranges in the label window).
	 */
	private function save_three_ranges_a_day(): void {
		$ranges = array( array( '06:00', '08:00' ), array( '10:00', '12:00' ), array( '14:00', '16:00' ) );
		$days   = array();
		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ) as $day ) {
			$days[ $day ] = $ranges;
		}
		$week = Week::from_array( $days );
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );
		( new Store() )->save_exceptions( Exceptions::from_array( array() ) );
	}

	/**
	 * One attribute's decoded JSON from rendered HTML.
	 *
	 * @param string $html The HTML.
	 * @param string $name The attribute, without data-perfhours-.
	 * @return array<int, mixed>
	 */
	private function json_attribute( string $html, string $name ): array {
		$this->assertSame( 1, preg_match( '/data-perfhours-' . $name . '="([^"]*)"/', $html, $m ), "data-perfhours-$name is missing" );
		$data = json_decode( html_entity_decode( $m[1] ), true );
		$this->assertIsArray( $data );
		return $data;
	}

	public function test_v01_shortcode_page_enqueues_no_v02_asset_and_costs_the_v01_queries() {
		$this->reset_assets();
		$queries = $this->queries_for(
			function () {
				$this->render_content( '[performant_opening_hours]' );
			}
		);

		$this->assertTrue( wp_script_is( 'perfhours-label', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfhours-live', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'perfhours-highlight', 'enqueued' ) );
		$this->assertLessThanOrEqual( 1, $queries );
	}

	public function test_each_v02_option_costs_no_query_beyond_the_label_page() {
		$contents = array(
			'highlight' => '[performant_opening_hours highlight="yes"]',
			'soon'      => '[performant_opening_hours soon="yes"]',
			'countdown' => '[performant_opening_hours countdown="yes"]',
			'until'     => '[performant_opening_hours until="yes"]',
			'if'        => '[performant_opening_hours_if state="open"]Open now[/performant_opening_hours_if]',
		);
		$this->reset_assets();
		$baseline = $this->queries_for(
			function () {
				$this->render_content( '[performant_opening_hours]' );
			}
		);
		foreach ( $contents as $name => $content ) {
			$this->reset_assets();
			$queries = $this->queries_for(
				function () use ( $content ) {
					$this->render_content( $content );
				}
			);
			$this->assertLessThanOrEqual( $baseline, $queries, "$name costs more queries than the label page" );
		}
	}

	public function test_the_highlight_style_loads_only_with_highlight_on() {
		$this->reset_assets();
		$this->render_content( '[performant_opening_hours soon="yes"]' );
		$this->assertFalse( wp_style_is( 'perfhours-highlight', 'enqueued' ) );

		$this->render_content( '[performant_opening_hours highlight="yes"]' );
		$this->assertTrue( wp_style_is( 'perfhours-highlight', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'perfhours-live', 'enqueued' ) );
	}

	public function test_the_v02_files_stay_within_their_byte_budgets() {
		$script = (string) file_get_contents( PERFHOURS_DIR . '/assets/live.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$style  = (string) file_get_contents( PERFHOURS_DIR . '/assets/highlight.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertLessThanOrEqual( 1024, strlen( (string) gzencode( $script, 9 ) ), 'live.js gzipped' );
		$this->assertLessThanOrEqual( 300, strlen( (string) gzencode( $style, 9 ) ), 'highlight.css gzipped' );
	}

	public function test_the_largest_input_keeps_the_label_and_day_data_small() {
		$this->save_three_ranges_a_day();
		$html = $this->render_content( '[performant_opening_hours highlight="yes" soon="yes" countdown="yes" until="yes"]' );

		$labels = $this->json_attribute( $html, 'labels' );
		$this->assertLessThanOrEqual( 42, count( $labels ) );
		$this->assertGreaterThan( 0, count( $labels ) );
		foreach ( $labels as $entry ) {
			foreach ( $entry as $moment ) {
				foreach ( $moment as $text ) {
					$this->assertLessThanOrEqual( 24, mb_strlen( $text ) );
				}
			}
		}
		$this->assertLessThanOrEqual( 14, count( $this->json_attribute( $html, 'days' ) ) );
	}
}
