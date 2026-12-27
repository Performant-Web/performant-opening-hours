<?php
/**
 * The editor script's dependencies (no build step, so this file is written by hand).
 *
 * @package Performant\OpeningHours
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
	'version'      => '0.2.0',
);
