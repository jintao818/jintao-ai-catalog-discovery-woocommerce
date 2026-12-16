<?php
/**
 * Clean uninstall routine for JACD.
 *
 * Removes all plugin options and cached transients when the plugin is deleted.
 *
 * @package JACD
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'jacd_settings' );
delete_option( 'jacd_agent_stats' );
delete_transient( 'jacd_llms_txt_summary' );
delete_transient( 'jacd_llms_txt_full' );
