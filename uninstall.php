<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Everything in uninstall.php will be executed when user decides to delete the plugin. 
 * @since		1.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

// If uninstall not called from WordPress, then die.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) die;

/**
 * Delete database settings
 *
 * @since		1.0
 */
delete_option( 'abl_inwc_version' );
delete_option( 'inwc_settings_group' );
/**
 * Delete cached nekorekten.com searches
 *
 * @since 2.0
 */
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like( '_transient_inwc_lookup_' ) . '%',
        $wpdb->esc_like( '_transient_timeout_inwc_lookup_' ) . '%'
    )
);

/**
 * Remove pending background checks
 *
 * @since 2.0
 */
if ( function_exists( 'as_unschedule_all_actions' ) ) {
    as_unschedule_all_actions( 'inwc_check_order_async' );
}
delete_option( 'inwc_max_report_images' );
