<?php 
/**
 * Basic setup functions for the plugin
 *
 * @since 1.0
 *
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;


/**
 * Plugin activatation
 *
 * This function runs when user activates the plugin. Used in register_activation_hook in the main plugin file. 
 * @since 1.0
 */
function inwc_activate_plugin() {
    // Keep saved values and fill in defaults for anything missing.
    $settings = array_map( 'sanitize_text_field', inwc_get_settings() );
    update_option( 'inwc_settings_group', $settings );
}


/**
 * Print direct link to plugin settings in plugins list in admin
 *
 * @since 1.0
 */
function inwc_settings_link( $links ) {
	return array_merge(
		array(
			'settings' => '<a href="' . esc_url( inwc_settings_url() ) . '">' . esc_html__( 'Settings', 'integrate-nekorekten-wc' ) . '</a>'
		),
		$links
	);
}
add_filter( 'plugin_action_links_' . INWC_PLUGIN . '/integrate-nekorekten-wc.php', 'inwc_settings_link' );

/**
 * Add donate and other links to plugins list
 *
 * @since 1.7
 */
function inwc_plugin_row_meta( $links, $file ) {
	if ( plugin_basename( INWC_FILE ) === $file ) {
		$new_links = array(
				'donate' 	=> '<a href="https://linktr.ee/martinvalchev" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Donate', 'integrate-nekorekten-wc' ) . '</a>',
				'hireme' 	=> '<a href="https://martinvalchev.com/#contact" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Hire Me For A Project', 'integrate-nekorekten-wc' ) . '</a>',
				);
		$links = array_merge( $links, $new_links );
	}
	return $links;
}
add_filter( 'plugin_row_meta', 'inwc_plugin_row_meta', 10, 2 );
