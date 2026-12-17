<?php
/**
 * Admin setup for the plugin
 *
 * @since 1.0
 */

// Exit if accessed directly
if ( ! defined('ABSPATH') ) exit;

/**
 * Which plugin screen is being shown: 'settings', 'order' (edit order), 'orders' (order list) or ''.
 *
 * @since 2.0
 * @return string
 */
function inwc_current_admin_screen() {
    if ( ! function_exists( 'get_current_screen' ) ) {
        return '';
    }
    $screen = get_current_screen();
    if ( ! $screen ) {
        return '';
    }

    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reading which screen is shown.
    if ( 'woocommerce_page_wc-settings' === $screen->id ) {
        return ( isset( $_GET['tab'] ) && 'inwc_tab' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ) ? 'settings' : '';
    }

    if ( 'shop_order' === $screen->id ) {
        return 'order';
    }

    if ( 'edit-shop_order' === $screen->id ) {
        return 'orders';
    }

    if ( 'woocommerce_page_inwc-reports' === $screen->id ) {
        return 'reports';
    }

    if ( 'woocommerce_page_wc-orders' === $screen->id ) {
        $action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
        return in_array( $action, array( 'edit', 'new' ), true ) ? 'order' : 'orders';
    }
    // phpcs:enable

    return '';
}

/**
 * Enqueue Admin CSS and JS, only on the plugin's own screens.
 *
 * @since 1.5
 */
function inwc_enqueue_css_js() {

    $screen = inwc_current_admin_screen();
    if ( '' === $screen ) {
        return;
    }

    // CSS
    wp_enqueue_style( 'inwc-admin-css', INWC_URL . 'includes/css/admin/admin.css', array( 'dashicons' ), INWC_VERSION_NUM );

    if ( 'orders' === $screen ) {
        return; // The order list only needs the column styles.
    }

    $deps = array( 'jquery' );
    if ( 'order' === $screen ) {
        wp_enqueue_style( 'intl-tel-input-css', INWC_URL . 'includes/intl-tel-input/build/css/intlTelInput.min.css', array(), '18.2.1' );
        wp_enqueue_script( 'sweetalert2', INWC_URL . 'includes/sweetalert2/sweetalert2.all.min.js', array(), '11.4.8', true );
        wp_enqueue_script( 'intl-tel-input', INWC_URL . 'includes/intl-tel-input/build/js/intlTelInput-jquery.min.js', array( 'jquery' ), '18.2.1', true );
        wp_enqueue_script( 'intl-tel-input-utils', INWC_URL . 'includes/intl-tel-input/build/js/utils.js', array( 'intl-tel-input' ), '18.2.1', true );
        $deps = array( 'jquery', 'sweetalert2', 'intl-tel-input-utils' );
    }
    if ( 'reports' === $screen ) {
        wp_enqueue_script( 'sweetalert2', INWC_URL . 'includes/sweetalert2/sweetalert2.all.min.js', array(), '11.4.8', true );
        $deps = array( 'jquery', 'sweetalert2' );
    }

    wp_enqueue_script( 'inwc-admin', INWC_URL . 'includes/js/inwc-admin.js', $deps, INWC_VERSION_NUM, true );

    /**
     * Data and translations for inwc-admin.js
     *
     * @since 1.1
     */
    wp_localize_script( 'inwc-admin', 'inwcAdmin', array(
        'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
        'testNonce'  => wp_create_nonce( 'inwc_test_connection' ),
        'reportNonce' => current_user_can( 'edit_shop_orders' ) ? wp_create_nonce( 'inwc_form_submission_nonce' ) : '',
        'maxImages'  => function_exists( 'inwc_max_report_images' ) ? inwc_max_report_images() : 10,
        'maxBytes'   => function_exists( 'inwc_max_image_bytes' ) ? inwc_max_image_bytes() : 25 * MB_IN_BYTES,
        'i18n'       => array(
            'required'            => __( 'This field is required', 'integrate-nekorekten-wc' ),
            'oops'                => __( 'Oops..', 'integrate-nekorekten-wc' ),
            'validateFB_URL'      => __( 'Must contain a valid Facebook URL', 'integrate-nekorekten-wc' ),
            'validateWebsite_URL' => __( 'Must contain a valid url (https:// or http://)', 'integrate-nekorekten-wc' ),
            'validatePhone'       => __( 'Please enter a valid phone number', 'integrate-nekorekten-wc' ),
            'needContact'         => __( 'Enter at least a phone, email, website or Facebook URL.', 'integrate-nekorekten-wc' ),
            'ip_copied'           => __( 'Copied!', 'integrate-nekorekten-wc' ),
            'copyFailed'          => __( 'Could not copy, please select and copy the address manually.', 'integrate-nekorekten-wc' ),
            'sending'             => __( 'Sending…', 'integrate-nekorekten-wc' ),
            'testing'             => __( 'Testing…', 'integrate-nekorekten-wc' ),
            'requestFailed'       => __( 'The request failed. Please check your connection and try again.', 'integrate-nekorekten-wc' ),
            'show'                => __( 'Show', 'integrate-nekorekten-wc' ),
            'hide'                => __( 'Hide', 'integrate-nekorekten-wc' ),
            'saving'              => __( 'Saving…', 'integrate-nekorekten-wc' ),
            'confirmDelete'       => __( 'Delete this report from nekorekten.com? This cannot be undone.', 'integrate-nekorekten-wc' ),
            'deleteButton'        => __( 'Delete', 'integrate-nekorekten-wc' ),
            'cancelButton'        => __( 'Cancel', 'integrate-nekorekten-wc' ),
            'removePhoto'         => __( 'Remove photo', 'integrate-nekorekten-wc' ),
            'photoViewer'         => __( 'Report photos', 'integrate-nekorekten-wc' ),
            'closeViewer'         => __( 'Close', 'integrate-nekorekten-wc' ),
            'prevPhoto'           => __( 'Previous photo', 'integrate-nekorekten-wc' ),
            'nextPhoto'           => __( 'Next photo', 'integrate-nekorekten-wc' ),
            /* translators: 1: photo number, 2: number of photos */
            'photoOf'             => __( 'Photo %1$d of %2$d', 'integrate-nekorekten-wc' ),
            /* translators: %d: number of images */
            'tooManyImages'       => __( 'You can attach up to %d images.', 'integrate-nekorekten-wc' ),
            /* translators: %s: file name */
            'imageTooBig'         => __( '%s is too large.', 'integrate-nekorekten-wc' ),
            /* translators: %s: file name */
            'imageWrongType'      => __( '%s is not a JPG, PNG or WebP image.', 'integrate-nekorekten-wc' ),
        ),
    ) );

}
add_action( 'admin_enqueue_scripts', 'inwc_enqueue_css_js' );

/**
 * Save settings
 *
 * WooCommerce already checks its own nonce and the manage_woocommerce capability before this runs.
 *
 * @since 1.0
 */
function inwc_save_settings() {

    // Verify nonce
    if ( ! isset( $_POST['inwc_settings_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['inwc_settings_nonce'] ) ), 'inwc_settings_nonce' ) ) {
        wp_die( esc_html__( 'Nonce verification failed.', 'integrate-nekorekten-wc' ), '', array( 'response' => 403, 'back_link' => true ) );
    }

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_die( esc_html__( 'You are not allowed to change these settings.', 'integrate-nekorekten-wc' ), '', array( 'response' => 403 ) );
    }

    $hold     = isset( $_POST['inwc_settings_hold_orders'] ) ? sanitize_key( wp_unslash( $_POST['inwc_settings_hold_orders'] ) ) : '';
    $settings = array(
        'inwc_settings_turn_on'             => ! empty( $_POST['inwc_settings_turn_on'] ) ? '1' : '',
        'inwc_settings_API_key'             => isset( $_POST['inwc_settings_API_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['inwc_settings_API_key'] ) ) ) : '',
        'inwc_settings_colum_orders_page'   => ! empty( $_POST['inwc_settings_colum_orders_page'] ) ? '1' : '',
        'inwc_settings_show_in_admin_email' => ! empty( $_POST['inwc_settings_show_in_admin_email'] ) ? '1' : '',
        'inwc_settings_hold_orders'         => in_array( $hold, array( 'cod', 'all' ), true ) ? $hold : '',
    );
    update_option( 'inwc_settings_group', $settings );

}
add_action( 'woocommerce_settings_save_inwc_tab', 'inwc_save_settings' );

/**
 * Add a new tab to WooCommerce settings page.
 * @since 1.0
 */
function inwc_add_custom_settings_tab( $tabs ) {
    $tabs['inwc_tab'] = __( 'Integrate nekorekten.com', 'integrate-nekorekten-wc' );
    return $tabs;
}
add_filter( 'woocommerce_settings_tabs_array', 'inwc_add_custom_settings_tab', 50 );


/**
 * Settings view
 * @since 1.0
 */
function inwc_custom_settings() {
    $settings  = inwc_get_settings();
    $has_key   = '' !== $settings['inwc_settings_API_key'];
    $server_ip = inwc_get_server_ipv4();
    $public_ip = '' !== $server_ip && inwc_is_public_ip( $server_ip );
    ?>
    <div class="inwc-settings-layout">
    <div class="inwc-settings">
        <h2><?php echo esc_html__( 'Integrate nekorekten.com for WooCommerce Settings', 'integrate-nekorekten-wc' ); ?></h2>
        <p class="inwc-intro">
            <?php echo esc_html__( 'Checks the billing email and phone of every new order against the reports on nekorekten.com, shows the results on the order screen and lets you report incorrect customers.', 'integrate-nekorekten-wc' ); ?>
            <?php if ( inwc_setting_enabled( 'inwc_settings_turn_on' ) ) : ?>
                <a href="<?php echo esc_url( admin_url( 'admin.php?page=inwc-reports' ) ); ?>"><?php echo esc_html__( 'See checked orders and reports', 'integrate-nekorekten-wc' ); ?></a>
            <?php endif; ?>
        </p>

        <?php if ( ! $has_key ) : ?>
            <div class="inwc-callout inwc-callout--warning">
                <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                <div>
                    <strong><?php echo esc_html__( 'Almost there: add your API key.', 'integrate-nekorekten-wc' ); ?></strong>
                    <ol>
                        <li><?php
                            printf(
                                /* translators: %s: link to the API keys page on nekorekten.com */
                                esc_html__( 'Create an API key in your %s.', 'integrate-nekorekten-wc' ),
                                '<a href="https://nekorekten.com/bg/profile/api-keys" target="_blank" rel="noopener noreferrer">' . esc_html__( 'nekorekten.com profile', 'integrate-nekorekten-wc' ) . '</a>'
                            );
                        ?></li>
                        <li><?php echo esc_html__( 'Allow this server\'s IP address for the key (shown below).', 'integrate-nekorekten-wc' ); ?></li>
                        <li><?php echo esc_html__( 'Paste the key below, test the connection and save.', 'integrate-nekorekten-wc' ); ?></li>
                    </ol>
                </div>
            </div>
        <?php endif; ?>

        <table class="form-table" role="presentation">
            <tbody>
            <tr>
                <th scope="row"><?php echo esc_html__( 'Turn on nekorekten.com', 'integrate-nekorekten-wc' ); ?></th>
                <td>
                    <label class="inwc-switch" for="inwc_settings_turn_on">
                        <input type="checkbox" id="inwc_settings_turn_on" name="inwc_settings_turn_on" value="1" <?php checked( $settings['inwc_settings_turn_on'], '1' ); ?> />
                        <span class="inwc-switch__track" aria-hidden="true"></span>
                        <span class="inwc-switch__label"><?php echo esc_html__( 'Check customers on nekorekten.com', 'integrate-nekorekten-wc' ); ?></span>
                    </label>
                    <p class="description"><?php echo esc_html__( 'When off, no requests are sent to nekorekten.com and nothing is shown in orders or emails.', 'integrate-nekorekten-wc' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><label for="inwc_settings_API_key"><?php echo esc_html__( 'API Key', 'integrate-nekorekten-wc' ); ?></label></th>
                <td>
                    <div class="inwc-key-field">
                        <input type="password" id="inwc_settings_API_key" name="inwc_settings_API_key" class="regular-text code" value="<?php echo esc_attr( $settings['inwc_settings_API_key'] ); ?>" autocomplete="off" spellcheck="false" aria-describedby="inwc-api-key-description" />
                        <button type="button" class="button inwc-toggle-key" aria-controls="inwc_settings_API_key" aria-pressed="false"><?php echo esc_html__( 'Show', 'integrate-nekorekten-wc' ); ?></button>
                        <button type="button" class="button button-secondary" id="inwc-test-connection"><?php echo esc_html__( 'Test connection', 'integrate-nekorekten-wc' ); ?></button>
                    </div>
                    <div id="inwc-test-result" class="inwc-test-result" role="status" aria-live="polite" hidden></div>
                    <p class="description" id="inwc-api-key-description">
                        <?php
                        printf(
                            /* translators: 1: link to the API keys page, 2: link to the API documentation */
                            esc_html__( 'Create or manage your key at %1$s. See the %2$s for limits.', 'integrate-nekorekten-wc' ),
                            '<a href="https://nekorekten.com/bg/profile/api-keys" target="_blank" rel="noopener noreferrer">nekorekten.com</a>',
                            '<a href="https://nekorekten.com/bg/api/doc" target="_blank" rel="noopener noreferrer">' . esc_html__( 'API documentation', 'integrate-nekorekten-wc' ) . '</a>'
                        );
                        ?>
                    </p>

                    <div class="inwc-server-ip">
                        <?php if ( '' !== $server_ip ) : ?>
                            <span><?php echo esc_html__( 'Server IPv4 Address:', 'integrate-nekorekten-wc' ); ?></span>
                            <code id="inwc_server_ip"><?php echo esc_html( $server_ip ); ?></code>
                            <button type="button" class="button button-small inwc-copy-ip" data-copy="<?php echo esc_attr( $server_ip ); ?>">
                                <span class="dashicons dashicons-clipboard" aria-hidden="true"></span>
                                <span class="inwc-copy-ip__text"><?php echo esc_html__( 'Copy', 'integrate-nekorekten-wc' ); ?></span>
                            </button>
                            <span class="description"><?php echo esc_html__( '( use for API key configuration at nekorekten.com )', 'integrate-nekorekten-wc' ); ?></span>
                        <?php endif; ?>
                        <?php if ( ! $public_ip ) : ?>
                            <p class="inwc-hint inwc-hint--warning">
                                <?php echo esc_html__( 'This looks like a local or private address. nekorekten.com sees your public IP address, so use that one for the API key. You can check your public ip address', 'integrate-nekorekten-wc' ); ?>
                                <a href="https://www.ipaddress.my/" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'here', 'integrate-nekorekten-wc' ); ?></a>.
                            </p>
                        <?php else : ?>
                            <p class="description"><?php echo esc_html__( 'If the connection test says the IP address is not allowed, your host may send requests from a different address. Ask your host for the outgoing IP address.', 'integrate-nekorekten-wc' ); ?></p>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php echo esc_html__( 'Orders list', 'integrate-nekorekten-wc' ); ?></th>
                <td>
                    <label for="inwc_settings_colum_orders_page">
                        <input type="checkbox" id="inwc_settings_colum_orders_page" name="inwc_settings_colum_orders_page" value="1" <?php checked( $settings['inwc_settings_colum_orders_page'], '1' ); ?> />
                        <?php echo esc_html__( 'Show the "Correct Customer Status" column', 'integrate-nekorekten-wc' ); ?>
                    </label>
                    <p class="description"><?php echo esc_html__( 'A thumbs up or down next to each order. Orders placed before the plugin was set up show a dash until you open them.', 'integrate-nekorekten-wc' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><?php echo esc_html__( 'New order email', 'integrate-nekorekten-wc' ); ?></th>
                <td>
                    <label for="inwc_settings_show_in_admin_email">
                        <input type="checkbox" id="inwc_settings_show_in_admin_email" name="inwc_settings_show_in_admin_email" value="1" <?php checked( $settings['inwc_settings_show_in_admin_email'], '1' ); ?> />
                        <?php echo esc_html__( 'Show if there are incorrect alerts in the email for a new admin order', 'integrate-nekorekten-wc' ); ?>
                    </label>
                    <p class="description"><?php echo esc_html__( 'The reports are added to the "New order" email sent to the shop, only when some are found. Customers never see them.', 'integrate-nekorekten-wc' ); ?></p>
                </td>
            </tr>

            <tr>
                <th scope="row"><label for="inwc_settings_hold_orders"><?php echo esc_html__( 'Hold risky orders', 'integrate-nekorekten-wc' ); ?></label></th>
                <td>
                    <select id="inwc_settings_hold_orders" name="inwc_settings_hold_orders" aria-describedby="inwc-hold-description">
                        <option value="" <?php selected( $settings['inwc_settings_hold_orders'], '' ); ?>><?php echo esc_html__( 'Off', 'integrate-nekorekten-wc' ); ?></option>
                        <option value="cod" <?php selected( $settings['inwc_settings_hold_orders'], 'cod' ); ?>><?php echo esc_html__( 'Cash on delivery orders only', 'integrate-nekorekten-wc' ); ?></option>
                        <option value="all" <?php selected( $settings['inwc_settings_hold_orders'], 'all' ); ?>><?php echo esc_html__( 'All orders', 'integrate-nekorekten-wc' ); ?></option>
                    </select>
                    <p class="description" id="inwc-hold-description"><?php echo esc_html__( 'When the customer has reports, a "Processing" order is changed to "On hold" with a note, so it is not shipped by mistake. It happens once per order: if you change the status back, it stays.', 'integrate-nekorekten-wc' ); ?></p>
                </td>
            </tr>
            </tbody>
        </table>
        <?php wp_nonce_field( 'inwc_settings_nonce', 'inwc_settings_nonce' ); ?>
    </div>
    <aside class="inwc-settings-aside">
        <?php inwc_plugin_info(); ?>
    </aside>
    </div>
    <?php
}
add_action( 'woocommerce_settings_tabs_inwc_tab', 'inwc_custom_settings' );

/**
 * Plugin info box: name, version and links (rate, donate, support, translate).
 * Shown next to the settings and below the overview page.
 *
 * @since 1.7
 *
 * @param string $layout 'side' for a narrow column, 'wide' for a row below the content.
 */
function inwc_plugin_info( $layout = 'side' ) {
    $links = array(
        array(
            'url'   => 'https://wordpress.org/support/plugin/integrate-nekorekten-wc/reviews/?rate=5#new-post',
            'icon'  => 'dashicons-star-filled',
            'label' => __( 'Rate the plugin', 'integrate-nekorekten-wc' ),
        ),
        array(
            'url'   => 'https://linktr.ee/martinvalchev',
            'icon'  => 'dashicons-heart',
            'label' => __( 'Donate', 'integrate-nekorekten-wc' ),
        ),
        array(
            'url'   => 'https://wordpress.org/support/plugin/integrate-nekorekten-wc/#new-post',
            'icon'  => 'dashicons-sos',
            'label' => __( 'Get support', 'integrate-nekorekten-wc' ),
        ),
        array(
            'url'   => 'https://translate.wordpress.org/projects/wp-plugins/integrate-nekorekten-wc/',
            'icon'  => 'dashicons-translation',
            'label' => __( 'Translate the plugin', 'integrate-nekorekten-wc' ),
        ),
    );
    ?>
    <div class="inwc-info-box<?php echo 'wide' === $layout ? ' inwc-info-box--wide' : ''; ?>">
        <div class="inwc-info-box__main">
        <div class="inwc-info-box__head">
            <img class="inwc-info-box__logo" src="<?php echo esc_url( INWC_URL . 'includes/images/logo.png' ); ?>" width="40" height="40" alt="" />
            <strong class="inwc-info-box__name"><?php echo esc_html__( 'Integrate nekorekten.com for WooCommerce', 'integrate-nekorekten-wc' ); ?></strong>
            <span class="inwc-info-box__version">
                <?php
                /* translators: %s: plugin version */
                echo esc_html( sprintf( __( 'Version %s', 'integrate-nekorekten-wc' ), INWC_VERSION_NUM ) );
                ?>
            </span>
        </div>
        <p class="inwc-info-box__text"><?php echo esc_html__( 'Do you like the plugin? A rating or a donation helps keep it free and up to date. Thank you!', 'integrate-nekorekten-wc' ); ?></p>
        </div>
        <ul class="inwc-info-box__links">
            <?php foreach ( $links as $link ) : ?>
                <li>
                    <a href="<?php echo esc_url( $link['url'] ); ?>" class="inwc-info-link" target="_blank" rel="noopener noreferrer">
                        <span class="dashicons <?php echo esc_attr( $link['icon'] ); ?>" aria-hidden="true"></span>
                        <?php echo esc_html( $link['label'] ); ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
}

/**
 * AJAX: test the API key and show the plan usage.
 *
 * Uses the key typed in the field, so it can be tested before saving.
 *
 * @since 2.0
 */
function inwc_ajax_test_connection() {
    check_ajax_referer( 'inwc_test_connection', 'nonce' );

    if ( ! current_user_can( 'manage_woocommerce' ) ) {
        wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'integrate-nekorekten-wc' ) ), 403 );
    }

    $api_key = isset( $_POST['apiKey'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['apiKey'] ) ) ) : '';
    if ( '' === $api_key ) {
        $api_key = inwc_get_setting( 'inwc_settings_API_key' );
    }
    if ( '' === $api_key ) {
        wp_send_json_error( array( 'message' => __( 'Enter an API key first.', 'integrate-nekorekten-wc' ) ) );
    }

    $response = wp_remote_get( INWC_API_BASE . '/api-keys/current/usage', array(
        'headers' => inwc_api_headers( $api_key ),
        'timeout' => 10,
    ) );

    if ( is_wp_error( $response ) ) {
        /* translators: %s: error message */
        wp_send_json_error( array( 'message' => sprintf( __( 'Could not connect to nekorekten.com: %s', 'integrate-nekorekten-wc' ), $response->get_error_message() ) ) );
    }

    $code = (int) wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( 200 !== $code ) {
        wp_send_json_error( array( 'message' => inwc_api_error_message( $code, $body ) ) );
    }

    // The usage is returned in "items".
    $usage = ( is_array( $body ) && isset( $body['items'] ) && is_array( $body['items'] ) ) ? $body['items'] : array();

    $lines = array();
    if ( ! empty( $usage['plan']['name'] ) && is_string( $usage['plan']['name'] ) ) {
        /* translators: %s: plan name */
        $lines[] = sprintf( __( 'Plan: %s', 'integrate-nekorekten-wc' ), $usage['plan']['name'] );
    }
    if ( isset( $usage['searchRequests']['used'], $usage['searchRequests']['limit'] ) ) {
        $lines[] = 'day' === ( isset( $usage['searchRequests']['period'] ) ? $usage['searchRequests']['period'] : '' )
            /* translators: 1: used searches, 2: search limit */
            ? sprintf( __( 'Searches today: %1$d of %2$d (each order uses up to 2)', 'integrate-nekorekten-wc' ), (int) $usage['searchRequests']['used'], (int) $usage['searchRequests']['limit'] )
            /* translators: 1: used searches, 2: search limit */
            : sprintf( __( 'Searches used: %1$d of %2$d (each order uses up to 2)', 'integrate-nekorekten-wc' ), (int) $usage['searchRequests']['used'], (int) $usage['searchRequests']['limit'] );
    }
    if ( isset( $usage['maxReportImages'] ) && (int) $usage['maxReportImages'] > 0 ) {
        update_option( 'inwc_max_report_images', (int) $usage['maxReportImages'], false );
    }
    if ( isset( $usage['apiRequests']['limit'] ) && 'minute' === ( isset( $usage['apiRequests']['period'] ) ? $usage['apiRequests']['period'] : 'minute' ) ) {
        /* translators: %d: requests per minute */
        $lines[] = sprintf( __( 'Requests per minute: %d', 'integrate-nekorekten-wc' ), (int) $usage['apiRequests']['limit'] );
    }

    wp_send_json_success( array(
        'message' => __( 'Connection works. The API key is valid for this server.', 'integrate-nekorekten-wc' ),
        'details' => $lines,
    ) );
}
add_action( 'wp_ajax_inwc_test_connection', 'inwc_ajax_test_connection' );

/**
 * Function return Server IPv4 Address
 *
 * Prefers a public address; falls back to the first valid one.
 *
 * @since 1.1
 * @return string
 */
function inwc_get_server_ipv4() {
    $candidates = array();

    if ( ! empty( $_SERVER['SERVER_ADDR'] ) ) {
        $candidates[] = sanitize_text_field( wp_unslash( $_SERVER['SERVER_ADDR'] ) );
    }

    $hostname = gethostname();
    if ( $hostname ) {
        $candidates[] = gethostbyname( $hostname );
    }

    $first_valid = '';
    foreach ( $candidates as $ip ) {
        if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            continue;
        }
        if ( inwc_is_public_ip( $ip ) ) {
            return $ip;
        }
        if ( '' === $first_valid ) {
            $first_valid = $ip;
        }
    }

    return $first_valid;
}

/**
 * Whether an IPv4 address is public (not private, loopback or reserved).
 *
 * @since 2.0
 * @param string $ip IP address.
 * @return bool
 */
function inwc_is_public_ip( $ip ) {
    return (bool) filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
}

/**
 * Suggested text for the site's privacy policy (Settings > Privacy).
 *
 * The nekorekten.com API terms ask you to mention the platform in your privacy policy.
 *
 * @since 2.0
 */
function inwc_add_privacy_policy_content() {
    if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
        return;
    }

    $content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'Integrate nekorekten.com for WooCommerce sends order data to nekorekten.com. Edit the text below to match how you use it.', 'integrate-nekorekten-wc' ) . '</p>';
    $content .= '<strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'integrate-nekorekten-wc' ) . ' </strong>';
    $content .= '<p>' . sprintf(
        /* translators: 1: link to nekorekten.com, 2: link to the nekorekten.com privacy policy */
        esc_html__( 'To prevent fraud and refused deliveries, we check the email address and phone number of each order on %1$s, a public database of reports about incorrect customers. If an order is not completed in good faith (for example a refused parcel), we may publish a report on nekorekten.com with your name, phone, email and a description of what happened. See the %2$s.', 'integrate-nekorekten-wc' ),
        '<a href="https://nekorekten.com/" target="_blank" rel="noopener noreferrer">nekorekten.com</a>',
        '<a href="https://nekorekten.com/bg/privacy" target="_blank" rel="noopener noreferrer">' . esc_html__( 'nekorekten.com privacy policy', 'integrate-nekorekten-wc' ) . '</a>'
    ) . '</p>';

    wp_add_privacy_policy_content( __( 'Integrate nekorekten.com for WooCommerce', 'integrate-nekorekten-wc' ), wp_kses_post( $content ) );
}
add_action( 'admin_init', 'inwc_add_privacy_policy_content' );
