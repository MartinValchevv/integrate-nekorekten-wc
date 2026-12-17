<?php
/**
 * Loads the plugin files
 *
 * @since 1.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Loads the translations shipped in /languages.
 *
 * The bundled file is loaded first, so its strings win: it always matches the
 * text of this version. The language pack from translate.wordpress.org, if
 * any, is loaded after it and fills in what the bundled file does not cover.
 * Locales without a bundled file keep the normal WordPress behaviour.
 *
 * @since 2.0
 *
 * @param string $locale Optional. The locale switched to (from the change_locale action).
 */
function inwc_load_bundled_translations( $locale = '' ) {
    $domain  = 'integrate-nekorekten-wc';
    $locale  = is_string( $locale ) && '' !== $locale ? $locale : determine_locale();
    $bundled = INWC_DIR . 'languages/' . $domain . '-' . $locale . '.mo';

    if ( ! is_readable( $bundled ) && ! is_readable( substr( $bundled, 0, -3 ) . '.l10n.php' ) ) {
        return;
    }

    // Drop the language pack if WordPress already loaded it, so the bundled file goes first.
    if ( is_textdomain_loaded( $domain ) ) {
        // WordPress 6.5+ keeps loaded files per locale even after unload_textdomain(), so drop them for this locale.
        if ( class_exists( 'WP_Translation_Controller' ) ) {
            WP_Translation_Controller::get_instance()->unload_textdomain( $domain, $locale );
        }
        unload_textdomain( $domain, true );
    }

    load_textdomain( $domain, $bundled, $locale );

    $pack = WP_LANG_DIR . '/plugins/' . $domain . '-' . $locale . '.mo';
    if ( is_readable( $pack ) || is_readable( substr( $pack, 0, -3 ) . '.l10n.php' ) ) {
        load_textdomain( $domain, $pack, $locale );
    }
}
add_action( 'init', 'inwc_load_bundled_translations', 1 );
add_action( 'change_locale', 'inwc_load_bundled_translations' );

// Settings helpers and the nekorekten.com API client.
require_once( INWC_DIR . 'functions/api.php' );

// Load basic setup. Plugin list links, text domain, footer links etc.
require_once( INWC_DIR . 'admin/basic-setup.php' );

// Load admin setup. Register menus and settings
require_once( INWC_DIR . 'admin/admin-ui-setup.php' );

/**
 * Do plugin operations, only when WooCommerce is loaded.
 *
 * @since 2.0
 */
function inwc_load_operations() {
    if ( class_exists( 'WooCommerce' ) ) {
        require_once( INWC_DIR . 'functions/do.php' );
    }
}
add_action( 'plugins_loaded', 'inwc_load_operations', 20 );
