<?php
/**
 * Remove saved settings when the plugin is deleted.
 *
 * @package Headless_WP
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'headless_wp_settings' );

flush_rewrite_rules( false );
