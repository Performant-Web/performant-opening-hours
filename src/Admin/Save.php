<?php
/**
 * The settings form handler (SPEC F1, §9 component 14).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours\Admin;

use Performant\OpeningHours\Model\Store;
use Performant\OpeningHours\Model\Week;
use WP_Error;

/**
 * Checks the capability and nonce, validates everything, then saves all or nothing.
 */
final class Save {

	public const PAGE = 'options-general.php?page=performant-opening-hours';

	/**
	 * The admin-post.php entry: answers with a redirect to the screen.
	 */
	public static function handle(): void {
		self::require_capability();
		check_admin_referer( 'perfhours_save' );

		// Nonce checked just above.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$section = isset( $_POST['perfhours_section'] ) && is_string( $_POST['perfhours_section'] ) ? sanitize_key( wp_unslash( $_POST['perfhours_section'] ) ) : '';
		$store   = new Store();
		self::finish( 'exception' === $section ? self::add_exception( $store ) : self::process( $store ) );
	}

	/**
	 * The admin-post.php entry for Remove: an exception already gone is a no-op.
	 */
	public static function remove(): void {
		self::require_capability();
		check_admin_referer( 'perfhours_remove_exception' );

		// Nonce checked just above.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$from = isset( $_POST['from'] ) && is_string( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '';
		$to   = isset( $_POST['to'] ) && is_string( $_POST['to'] ) ? sanitize_text_field( wp_unslash( $_POST['to'] ) ) : '';
		// phpcs:enable
		$store = new Store();
		$store->save_exceptions( $store->stored_exceptions()->remove( $from, $to ) );
		self::finish( true );
	}

	/**
	 * Refuse anyone who may not manage options.
	 */
	private static function require_capability(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'performant-opening-hours' ), '', array( 'response' => 403 ) );
		}
	}

	/**
	 * Redirect to the screen with the saved notice, or the signed error.
	 *
	 * @param true|WP_Error $result The outcome.
	 */
	private static function finish( bool|WP_Error $result ): void {
		if ( $result instanceof WP_Error ) {
			$message = $result->get_error_message();
			$url     = add_query_arg(
				array(
					'perfhours_error' => rawurlencode( $message ),
					'perfhours_sig'   => wp_hash( $message ),
				),
				admin_url( self::PAGE )
			);
		} else {
			$url = add_query_arg( 'perfhours_notice', 'saved', admin_url( self::PAGE ) );
		}

		// False only when a wp_redirect filter stopped the redirect (tests).
		if ( wp_safe_redirect( $url ) ) {
			exit;
		}
	}

	/**
	 * Add the posted exception, or refuse it and change nothing.
	 *
	 * @param Store $store The settings store.
	 * @return true|WP_Error
	 */
	private static function add_exception( Store $store ): bool|WP_Error {
		// Nonce checked in handle().
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$posted = isset( $_POST['perfhours_exception'] ) && is_array( $_POST['perfhours_exception'] ) ? wp_unslash( $_POST['perfhours_exception'] ) : array();
		// phpcs:enable

		$text   = static fn( string $key ): string => is_string( $posted[ $key ] ?? null ) ? trim( $posted[ $key ] ) : '';
		$from   = $text( 'from' );
		$closed = ! empty( $posted['closed'] );
		$ranges = array();
		for ( $i = 0; ! $closed && $i < Week::MAX_RANGES; $i++ ) {
			$range = $posted['ranges'][ $i ] ?? null;
			$start = is_array( $range ) && is_string( $range['from'] ?? null ) ? trim( $range['from'] ) : '';
			$end   = is_array( $range ) && is_string( $range['to'] ?? null ) ? trim( $range['to'] ) : '';
			if ( '' !== $start || '' !== $end ) {
				$ranges[] = array( $start, $end );
			}
		}

		$result = $store->stored_exceptions()->add(
			array(
				'from'   => $from,
				'to'     => '' === $text( 'to' ) ? $from : $text( 'to' ),
				'closed' => $closed,
				'ranges' => $ranges,
				'note'   => $text( 'note' ),
			)
		);
		if ( $result instanceof WP_Error ) {
			return $result;
		}
		$store->save_exceptions( $result );
		return true;
	}

	/**
	 * Validate the posted form, and only if all of it passes save it.
	 *
	 * @param Store $store The settings store.
	 * @return true|WP_Error
	 */
	private static function process( Store $store ): bool|WP_Error {
		// Nonce checked in handle().
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$post  = wp_unslash( $_POST );
		$week  = Week::from_array( self::week_from_post( $post['perfhours_week'] ?? array() ) );
		$texts = isset( $post['perfhours_texts'] ) && is_array( $post['perfhours_texts'] ) ? $post['perfhours_texts'] : array();
		$place = isset( $post['perfhours_address'] ) && is_array( $post['perfhours_address'] ) ? $post['perfhours_address'] : array();
		// phpcs:enable

		if ( $week instanceof WP_Error ) {
			return $week;
		}
		$checked = $store->check_texts( $texts );
		if ( $checked instanceof WP_Error ) {
			return $checked;
		}

		$store->save_week( $week );
		$store->save_texts( $texts );
		$store->save_address( $place );
		$store->save_schema( isset( $post['perfhours_schema'] ) );
		$store->save_keep_data( isset( $post['perfhours_keep_data'] ) );
		return true;
	}

	/**
	 * The posted week in the shape Week::from_array() takes.
	 *
	 * @param mixed $posted perfhours_week as posted.
	 * @return array<string, array<int, array<int, string>>>|mixed
	 */
	private static function week_from_post( mixed $posted ): mixed {
		if ( ! is_array( $posted ) ) {
			return $posted;
		}
		$week = array();
		foreach ( $posted as $day => $fields ) {
			$week[ $day ] = array();
			if ( ! is_array( $fields ) || ! empty( $fields['closed'] ) ) {
				continue;
			}
			for ( $i = 0; $i < Week::MAX_RANGES; $i++ ) {
				$range = $fields[ $i ] ?? null;
				$from  = is_array( $range ) && is_string( $range['from'] ?? null ) ? trim( $range['from'] ) : '';
				$to    = is_array( $range ) && is_string( $range['to'] ?? null ) ? trim( $range['to'] ) : '';
				if ( '' !== $from || '' !== $to ) {
					$week[ $day ][ $i ] = array( $from, $to );
				}
			}
		}
		return $week;
	}
}
