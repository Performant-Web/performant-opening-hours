<?php
/**
 * Uninstall: removes every option unless "keep data" is ticked (SPEC §14).
 *
 * @package Performant\OpeningHours
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Requirements.php';

// When the requirements weren't met the plugin never booted, so nothing of ours exists.
if ( Performant\OpeningHours\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	require_once __DIR__ . '/src/Autoloader.php';
	Performant\OpeningHours\Autoloader::register( __DIR__ . '/src' );
	Performant\OpeningHours\Lifecycle::uninstall();
}
