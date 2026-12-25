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
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'performant-opening-hours' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'perfhours_save' );

		$result = self::process( new Store() );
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
					$week[ $day ][] = array( $from, $to );
				}
			}
		}
		return $week;
	}
}
