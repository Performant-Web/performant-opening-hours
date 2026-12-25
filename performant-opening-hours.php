<?php
/**
 * Plugin Name:       Performant Opening Hours
 * Description:       Weekly hours, holiday closures and an “open now” label that stays right behind page caches, with structured data. No outside service.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-opening-hours
 *
 * @package Performant\OpeningHours
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFHOURS_VERSION', '0.1.0' );
define( 'PERFHOURS_FILE', __FILE__ );
define( 'PERFHOURS_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\OpeningHours\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\OpeningHours\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\OpeningHours\Autoloader::register( __DIR__ . '/src' );
require_once __DIR__ . '/src/functions.php';

add_action( 'plugins_loaded', array( Performant\OpeningHours\Plugin::class, 'boot' ) );
