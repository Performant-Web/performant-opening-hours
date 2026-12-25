<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\OpeningHours
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfhours_like  = '%' . $wpdb->esc_like( 'perfhours' ) . '%';
$perfhours_found = array();
$perfhours_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfhours_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfhours_found[] = $where . ':' . $name;
	}
};

$perfhours_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfhours_sites as $perfhours_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfhours_site );
	}
	$perfhours_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfhours_like ) );
	$perfhours_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfhours_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfhours_hooks ) {
		foreach ( array_keys( (array) $perfhours_hooks ) as $perfhours_hook ) {
			if ( false !== strpos( (string) $perfhours_hook, 'perfhours' ) ) {
				$perfhours_found[] = 'cron:' . $perfhours_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfhours_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfhours' ) . '%' ) );
	$perfhours_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfhours_groups ) ) ) ) {
		$perfhours_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfhours_groups} WHERE slug LIKE %s", $perfhours_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfhours_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfhours_like ) );
}
$perfhours_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfhours_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfhours*' ) as $perfhours_path ) {
	$perfhours_found[] = 'uploads:' . basename( (string) $perfhours_path );
}

$perfhours_found = array_values( array_unique( $perfhours_found ) );
sort( $perfhours_found );
echo wp_json_encode( $perfhours_found );
