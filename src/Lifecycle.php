<?php
/**
 * Install, upgrade and uninstall (SPEC §14, CORE C12).
 *
 * @package Performant\OpeningHours
 */

namespace Performant\OpeningHours;

/**
 * Knows every option the plugin can create; cleans them on uninstall unless "keep data" is on.
 */
final class Lifecycle {

	/** Every option the plugin can create (SPEC §9 Data). No tables, transients, events or uploads exist. */
	public const OPTIONS = array(
		'perfhours_week',
		'perfhours_exceptions',
		'perfhours_texts',
		'perfhours_schema',
		'perfhours_address',
		'perfhours_keep_data',
		'perfhours_db_version',
	);

	private const SITES_PER_PAGE = 100;

	/**
	 * Remove the options on this site, or on every site of a network, honouring each site's "keep data".
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::clean_site();
			return;
		}
		$offset = 0;
		do {
			$ids   = get_sites(
				array(
					'fields'  => 'ids',
					'number'  => self::SITES_PER_PAGE,
					'offset'  => $offset,
					'orderby' => 'id',
					'order'   => 'ASC',
				)
			);
			$found = count( $ids );
			foreach ( $ids as $id ) {
				switch_to_blog( (int) $id );
				self::clean_site();
				restore_current_blog();
			}
			$offset += self::SITES_PER_PAGE;
		} while ( self::SITES_PER_PAGE === $found );
	}

	/**
	 * Record the schema version. Called from the save path and our screen only, never on other page loads.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'perfhours_db_version' ) === PERFHOURS_VERSION ) {
			return;
		}
		// Migrations for the versions in between go here; none exist at 0.1.0.
		update_option( 'perfhours_db_version', PERFHOURS_VERSION, false );
	}

	/**
	 * Delete this site's options unless its "keep data" is on.
	 */
	private static function clean_site(): void {
		if ( get_option( 'perfhours_keep_data' ) ) {
			return;
		}
		foreach ( self::OPTIONS as $name ) {
			delete_option( $name );
		}
	}
}
