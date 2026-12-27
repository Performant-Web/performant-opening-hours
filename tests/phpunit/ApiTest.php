<?php
/**
 * Api: the four public functions (SPEC F5, F3, §9 component 12).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use DateTimeImmutable;
use Performant\OpeningHours\Model\Exceptions;
use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use Performant\OpeningHours\Render\Table;
use Performant\OpeningHours\Schema\Specification;
use WP_UnitTestCase;

/**
 * Covers the shape, the clamps, the filter, the empty state and multisite.
 */
class ApiTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		update_option( 'timezone_string', 'America/Toronto' );
	}

	/**
	 * Saves Monday 09:00 to 17:00 and a closed 2027-12-25 with a note.
	 */
	private function save_hours(): void {
		$week = Week::from_array( array( 'mon' => array( array( '09:00', '17:00' ) ) ) );
		$this->assertInstanceOf( Week::class, $week );
		$exceptions = Exceptions::from_array(
			array(
				array(
					'from'   => '2027-12-25',
					'closed' => true,
					'note'   => 'Christmas',
				),
			)
		);
		$this->assertInstanceOf( Exceptions::class, $exceptions );
		$store = new Store();
		$store->save_week( $week );
		$store->save_exceptions( $exceptions );
	}

	/**
	 * One range in the F5 shape.
	 *
	 * @param string $open  Open.
	 * @param string $close Close.
	 * @return array<int, array<string, string>>
	 */
	private function range( string $open, string $close ): array {
		return array(
			array(
				'open'  => $open,
				'close' => $close,
			),
		);
	}

	public function test_get_hours_has_the_shape_and_the_exception() {
		$this->save_hours();
		$hours = perfhours_get_hours( '2027-12-20', 7 );
		$this->assertCount( 7, $hours );
		$this->assertSame( '2027-12-20', $hours[0]['date'] );
		$this->assertSame( $this->range( '09:00', '17:00' ), $hours[0]['ranges'] );
		$this->assertNull( $hours[0]['exception'] );
		$this->assertSame( '2027-12-25', $hours[5]['date'] );
		$this->assertSame( array(), $hours[5]['ranges'] );
		$this->assertSame( array( 'note' => 'Christmas' ), $hours[5]['exception'] );
	}

	public function test_bad_date_and_many_days_are_clamped() {
		$hours = perfhours_get_hours( 'not-a-date', 1000 );
		$this->assertCount( 366, $hours );
		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$this->assertSame( $today, $hours[0]['date'] );
	}

	public function test_is_open_inside_and_outside_monday() {
		$this->save_hours();
		$zone = new \DateTimeZone( 'America/Toronto' );
		$in   = ( new DateTimeImmutable( '2027-12-20 10:00', $zone ) )->getTimestamp();
		$out  = ( new DateTimeImmutable( '2027-12-20 18:00', $zone ) )->getTimestamp();
		$this->assertTrue( perfhours_is_open( $in ) );
		$this->assertFalse( perfhours_is_open( $out ) );
	}

	public function test_filter_changes_all_four_functions() {
		$this->save_hours();
		add_filter(
			'perfhours_hours',
			static function ( $data ) {
				$data['week'] = array( 'tue' => array( array( '10:00', '12:00' ) ) );
				return $data;
			}
		);
		$hours = perfhours_get_hours( '2027-12-20', 2 );
		$this->assertSame( array(), $hours[0]['ranges'] );
		$this->assertSame( $this->range( '10:00', '12:00' ), $hours[1]['ranges'] );
		$zone = new \DateTimeZone( 'America/Toronto' );
		$this->assertFalse( perfhours_is_open( ( new DateTimeImmutable( '2027-12-20 10:00', $zone ) )->getTimestamp() ) );
		$this->assertTrue( perfhours_is_open( ( new DateTimeImmutable( '2027-12-21 11:00', $zone ) )->getTimestamp() ) );
		$this->assertSame( 'Tuesday', perfhours_get_specification()[0]['dayOfWeek'][0] );
		$this->assertStringContainsString( 'Tuesday', perfhours_render() );
	}

	public function test_garbage_filter_keeps_the_stored_data() {
		$this->save_hours();
		add_filter( 'perfhours_hours', static fn() => 'garbage' );
		$old   = ini_set( 'error_log', '/dev/null' ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$hours = perfhours_get_hours( '2027-12-20', 1 );
		ini_set( 'error_log', (string) $old ); // phpcs:ignore WordPress.PHP.IniSet.Risky
		$this->assertSame( '09:00', $hours[0]['ranges'][0]['open'] );
	}

	public function test_render_and_specification_match_their_classes() {
		$this->save_hours();
		$this->assertSame(
			Table::render(
				array(
					'label'      => true,
					'exceptions' => true,
				)
			),
			perfhours_render()
		);
		$store = new Store();
		$today = ( new DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$this->assertSame( Specification::build( $store->week(), $store->exceptions(), $today ), perfhours_get_specification() );
	}

	public function test_fresh_site_is_empty() {
		$hours = perfhours_get_hours();
		$this->assertCount( 7, $hours );
		foreach ( $hours as $day ) {
			$this->assertSame( array(), $day['ranges'] );
		}
		$this->assertFalse( perfhours_is_open() );
		$this->assertSame( array(), perfhours_get_specification() );
		$this->assertSame( '', perfhours_render() );
	}

	public function test_each_site_has_its_own_hours() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$this->save_hours();
		$other = self::factory()->blog->create();
		switch_to_blog( $other );
		update_option( 'timezone_string', 'Asia/Tokyo' );
		$week = Week::from_array( array( 'tue' => array( array( '08:00', '09:00' ) ) ) );
		( new Store() )->save_week( $week );
		$hours = perfhours_get_hours( '2027-12-20', 2 );
		$this->assertSame( array(), $hours[0]['ranges'] );
		$this->assertSame( '08:00', $hours[1]['ranges'][0]['open'] );
		$tokyo = ( new DateTimeImmutable( '2027-12-21 08:30', new \DateTimeZone( 'Asia/Tokyo' ) ) )->getTimestamp();
		$this->assertTrue( perfhours_is_open( $tokyo ) );
		restore_current_blog();
		$this->assertSame( '09:00', perfhours_get_hours( '2027-12-20', 1 )[0]['ranges'][0]['open'] );
		$this->assertFalse( perfhours_is_open( $tokyo ) );
	}

	public function test_render_options_default_off_and_turn_on() {
		$this->save_hours();
		$this->assertStringNotContainsString( 'data-perfhours-labels', perfhours_render() );
		$this->assertStringContainsString( 'data-perfhours-labels', perfhours_render( array( 'until' => true ) ) );
		$this->assertStringContainsString( 'data-perfhours-days', perfhours_render( array( 'highlight' => true ) ) );
	}
}
