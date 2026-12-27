<?php
/**
 * Capability and nonce on the settings handler (SPEC §12).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Tests;

use Performant\OpeningHours\Admin\Save;
use WP_UnitTestCase;

/**
 * Nobody without the capability and a good nonce changes an option.
 */
class SecurityTest extends WP_UnitTestCase {

	/**
	 * The HTTP status wp_die() was called with; 0 when it was not given.
	 *
	 * @var int
	 */
	private int $status = 0;

	public function set_up(): void {
		parent::set_up();
		$this->status = 0;
		add_filter(
			'wp_die_handler',
			function () {
				return function ( $message, $title = '', $args = array() ) {
					$this->status = (int) ( $args['response'] ?? 0 );
					throw new \RuntimeException( is_string( $message ) ? $message : 'died' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				};
			}
		);
	}

	public function tear_down(): void {
		$_POST    = array();
		$_REQUEST = array();
		parent::tear_down();
	}

	/**
	 * The callers that must be refused.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function refused(): array {
		return array(
			'subscriber'           => array( 'subscriber', 'good' ),
			'editor'               => array( 'editor', 'good' ),
			'admin without nonce'  => array( 'administrator', 'none' ),
			'admin with bad nonce' => array( 'administrator', 'bad' ),
		);
	}

	/**
	 * Each refused caller changes no option.
	 *
	 * @dataProvider refused
	 *
	 * @param string $role  The user's role.
	 * @param string $nonce good, bad or none.
	 */
	public function test_changes_no_option( string $role, string $nonce ): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		// phpcs:disable WordPress.Security
		$_POST = array(
			'perfhours_week'   => array(
				'mon' => array(
					array(
						'from' => '09:00',
						'to'   => '17:00',
					),
				),
			),
			'perfhours_texts'  => array(
				'open'         => 'Hacked',
				'soon_minutes' => '15',
				'closing_soon' => 'Hacked',
				'opening_soon' => 'Hacked',
				'closes_in'    => 'Hacked {time}',
				'opens_in'     => 'Hacked {time}',
				'open_until'   => 'Hacked {time}',
				'opens_at'     => 'Hacked {time}',
			),
			'perfhours_schema' => '1',
		);
		if ( 'good' === $nonce ) {
			$_POST['_wpnonce'] = wp_create_nonce( 'perfhours_save' );
		} elseif ( 'bad' === $nonce ) {
			$_POST['_wpnonce'] = 'nope';
		}
		$_REQUEST = $_POST;
		// phpcs:enable WordPress.Security

		try {
			Save::handle();
			$this->fail( 'The handler did not refuse.' );
		} catch ( \RuntimeException $e ) {
			$this->assertNotSame( '', $e->getMessage() );
		}
		$this->assertSame( 403, $this->status, 'A refused save must answer 403.' );
		foreach ( array( 'perfhours_week', 'perfhours_texts', 'perfhours_schema', 'perfhours_keep_data' ) as $name ) {
			$this->assertFalse( get_option( $name ) );
		}
	}
}
