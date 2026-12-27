<?php
/**
 * Render\Table: the hours table, the upcoming exceptions and the wrapper (SPEC F3, P3).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Table;
use WP_UnitTestCase;

/**
 * Fixed time zone and formats on the site, so every run reads the same.
 */
class RenderTest extends WP_UnitTestCase {

	private const ZONE = 'America/Toronto';

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', self::ZONE );
		update_option( 'start_of_week', 1 );
		update_option( 'time_format', 'H:i' );
		update_option( 'date_format', 'Y-m-d' );
	}

	/**
	 * Saves weekly hours.
	 *
	 * @param array<string, array<int, array<int, string>>> $days Day key => ranges.
	 */
	private function save_week( array $days ): void {
		$week = Week::from_array( $days );
		$this->assertInstanceOf( Week::class, $week );
		( new Store() )->save_week( $week );
	}

	/**
	 * Saves exceptions.
	 *
	 * @param array<int, array<string, mixed>> $items The exceptions.
	 */
	private function save_exceptions( array $items ): void {
		$exceptions = Exceptions::from_array( $items );
		$this->assertInstanceOf( Exceptions::class, $exceptions );
		( new Store() )->save_exceptions( $exceptions );
	}

	/**
	 * A date relative to today in the site's time zone, Y-m-d.
	 *
	 * @param int $days Days from today.
	 * @return string
	 */
	private function day( int $days ): string {
		$today = new DateTimeImmutable( 'today', new DateTimeZone( self::ZONE ) );
		return $today->modify( sprintf( '%+d days', $days ) )->format( 'Y-m-d' );
	}

	/**
	 * The rows of the table as [ day name, cell text ].
	 *
	 * @param string $html The markup.
	 * @return array<int, array<int, string>>
	 */
	private function rows( string $html ): array {
		preg_match_all( '/<tr><th scope="row">(.*?)<\/th><td>(.*?)<\/td><\/tr>/s', $html, $m, PREG_SET_ORDER );
		return array_map(
			static fn( array $row ): array => array(
				html_entity_decode( $row[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
				html_entity_decode( $row[2], ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			),
			$m
		);
	}

	public function test_rows_start_on_the_sites_first_day_of_the_week(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );

		$names = array_column( $this->rows( Table::render( array() ) ), 0 );
		$this->assertSame( array( 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday' ), $names );

		update_option( 'start_of_week', 0 );
		$names = array_column( $this->rows( Table::render( array() ) ), 0 );
		$this->assertSame( array( 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday' ), $names );
	}

	public function test_times_follow_the_sites_time_format(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );

		update_option( 'time_format', 'g:i a' );
		$this->assertSame( '9:00 am – 5:00 pm', $this->rows( Table::render( array() ) )[0][1] );

		update_option( 'time_format', 'H:i' );
		$this->assertSame( '09:00 – 17:00', $this->rows( Table::render( array() ) )[0][1] );
	}

	public function test_overnight_full_day_closed_and_several_ranges(): void {
		$this->save_week(
			array(
				'mon' => array( array( '22:00', '02:00' ) ),
				'tue' => array( array( '00:00', '24:00' ) ),
				'wed' => array( array( '09:00', '12:00' ), array( '13:00', '17:00' ) ),
				'thu' => array( array( '18:00', '24:00' ) ),
			)
		);

		$cells = array_column( $this->rows( Table::render( array() ) ), 1 );
		$this->assertSame( '22:00 – 02:00 (next day)', $cells[0] );
		$this->assertSame( 'Open 24 hours', $cells[1] );
		$this->assertSame( '09:00 – 12:00, 13:00 – 17:00', $cells[2] );
		$this->assertSame( '18:00 – 00:00', $cells[3] );
		$this->assertSame( 'Closed', $cells[4] );
	}

	public function test_exceptions_in_the_next_60_days_sorted_with_notes_and_expiry(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->save_exceptions(
			array(
				array(
					'from'   => $this->day( 61 ),
					'closed' => true,
					'note'   => 'Too far',
				),
				array(
					'from'   => $this->day( 10 ),
					'to'     => $this->day( 12 ),
					'closed' => true,
					'note'   => 'Vacation',
				),
				array(
					'from'   => $this->day( -2 ),
					'to'     => $this->day( 0 ),
					'ranges' => array( array( '10:00', '14:00' ) ),
					'note'   => 'Short days',
				),
				array(
					'from'   => $this->day( -5 ),
					'closed' => true,
					'note'   => 'Gone',
				),
			)
		);

		$html = Table::render( array( 'exceptions' => true ) );

		preg_match_all( '/<li data-perfhours-expires="(\d+)">(.*?)<\/li>/s', $html, $m );
		$this->assertCount( 2, $m[0] );
		$first  = wp_strip_all_tags( $m[2][0] );
		$second = wp_strip_all_tags( $m[2][1] );
		$this->assertSame( $this->day( -2 ) . ' – ' . $this->day( 0 ) . ': 10:00 – 14:00 Short days', $first );
		$this->assertSame( $this->day( 10 ) . ' – ' . $this->day( 12 ) . ': Closed Vacation', $second );

		$zone = new DateTimeZone( self::ZONE );
		$this->assertSame( ( new DateTimeImmutable( $this->day( 1 ), $zone ) )->getTimestamp(), (int) $m[1][0] );
		$this->assertSame( ( new DateTimeImmutable( $this->day( 13 ), $zone ) )->getTimestamp(), (int) $m[1][1] );
		$this->assertStringNotContainsString( 'Too far', $html );
		$this->assertStringNotContainsString( 'Gone', $html );

		$this->assertStringNotContainsString( '<ul', Table::render( array( 'exceptions' => false ) ) );
	}

	public function test_a_single_day_exception_shows_one_date(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->save_exceptions(
			array(
				array(
					'from'   => $this->day( 3 ),
					'closed' => true,
				),
			)
		);

		$html = Table::render( array( 'exceptions' => true ) );
		preg_match( '/<li [^>]*>(.*?)<\/li>/s', $html, $m );
		$this->assertSame( $this->day( 3 ) . ': Closed', wp_strip_all_tags( $m[1] ) );
	}

	public function test_a_note_with_markup_is_escaped(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->save_exceptions(
			array(
				array(
					'from'   => $this->day( 1 ),
					'closed' => true,
					'note'   => '<script>alert(1)</script>Cash & "cards" only',
				),
			)
		);

		$html = Table::render( array( 'exceptions' => true ) );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringContainsString( '<span class="perfhours-exception-note">Cash &amp; &quot;cards&quot; only</span>', $html );
	}

	public function test_label_is_inside_the_wrapper_only_when_asked(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );

		$with = Table::render( array( 'label' => true ) );
		$this->assertMatchesRegularExpression( '/^<div class="perfhours"><p class="perfhours-label"[^>]*>.*<\/p><table class="perfhours-table">/s', $with );
		$this->assertStringEndsWith( '</div>', $with );

		$without = Table::render( array( 'label' => false ) );
		$this->assertStringStartsWith( '<div class="perfhours"><table class="perfhours-table">', $without );
		$this->assertStringNotContainsString( 'perfhours-label', $without );
	}

	public function test_no_inline_styles(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertStringNotContainsString( 'style', Table::render( array() ) );
	}

	public function test_fresh_site_prints_nothing(): void {
		$this->assertSame( '', Table::render( array() ) );
	}

	public function test_closed_week_with_an_upcoming_closure_only_prints_nothing(): void {
		$this->save_exceptions(
			array(
				array(
					'from'   => $this->day( 2 ),
					'closed' => true,
				),
			)
		);
		$this->assertSame( '', Table::render( array() ) );
	}

	public function test_closed_week_with_upcoming_hours_prints_the_table(): void {
		$this->save_exceptions(
			array(
				array(
					'from'   => $this->day( 2 ),
					'ranges' => array( array( '10:00', '12:00' ) ),
				),
			)
		);
		$html = Table::render( array( 'exceptions' => true ) );
		$this->assertStringContainsString( '<table class="perfhours-table">', $html );
		$this->assertCount( 7, $this->rows( $html ) );
	}

	public function test_new_arguments_off_print_the_v01_markup(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$v01 = array(
			'label'      => true,
			'exceptions' => true,
		);
		$off = $v01 + array(
			'highlight' => false,
			'soon'      => false,
			'countdown' => false,
			'until'     => false,
		);
		$this->assertSame( Table::render( $v01 ), Table::render( $off ) );
		$this->assertStringNotContainsString( 'data-perfhours-days', Table::render( array() ) );
	}

	/**
	 * Highlight rows follow the start of the week.
	 *
	 * @dataProvider week_starts
	 * @param int $start The start_of_week option.
	 */
	public function test_highlight_carries_14_days_matching_the_row_order( int $start ): void {
		update_option( 'start_of_week', $start );
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$args = array(
			'highlight' => true,
			'label'     => false,
		);
		$html = Table::render( $args );

		$this->assertSame( 1, preg_match( '/<table[^>]* data-perfhours-days="([^"]*)"/', $html, $m ) );
		$days = json_decode( html_entity_decode( $m[1], ENT_QUOTES | ENT_HTML5 ), true );
		$this->assertCount( 14, $days );

		$today = (int) wp_date( 'w' );
		$this->assertSame( ( $today - $start + 7 ) % 7, $days[0][2] );
		$names = array_column( $this->rows( $html ), 0 );
		global $wp_locale;
		$this->assertSame( $wp_locale->get_weekday( $today ), $names[ $days[0][2] ] );
	}

	public static function week_starts(): array {
		return array(
			'sunday' => array( 0 ),
			'monday' => array( 1 ),
		);
	}

	public function test_exception_items_carry_no_row_index_with_highlight(): void {
		$this->save_week( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$item = array(
			'from'   => $this->day( 3 ),
			'to'     => $this->day( 3 ),
			'closed' => true,
			'ranges' => array(),
			'note'   => '',
		);
		$this->save_exceptions( array( $item ) );
		$args = array(
			'highlight'  => true,
			'exceptions' => true,
			'label'      => false,
		);
		$html = Table::render( $args );

		$this->assertStringContainsString( 'perfhours-exceptions', $html );
		$list = substr( $html, strpos( $html, '<ul' ) );
		$this->assertStringNotContainsString( 'perfhours-days', $list );
		$this->assertStringNotContainsString( 'data-perfhours-row', $list );
	}
}
