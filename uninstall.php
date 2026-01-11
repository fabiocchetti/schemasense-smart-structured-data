<?php
/**
 * Uninstall Script
 *
 * Fired when the plugin is uninstalled.
 *
 * @package Smart_Structured_Data
 */

// Exit if accessed directly or not uninstalling
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Delete plugin options
 */
delete_option( 'schsmst_enable_collapsible' );
delete_option( 'schsmst_batch_processing' );
delete_option( 'schsmst_batch_offset' );
delete_option( 'schsmst_batch_total' );

/**
 * Delete all post meta created by the plugin
 */
global $wpdb;

// Delete all _schsmst_faq_schema meta
$wpdb->query(
	"DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_schsmst_faq_schema'"
);

// Delete all _schsmst_last_check meta
$wpdb->query(
	"DELETE FROM {$wpdb->postmeta} WHERE meta_key = '_schsmst_last_check'"
);
