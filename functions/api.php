<?php
/**
 * Settings helpers and the nekorekten.com API client.
 *
 * API documentation: https://nekorekten.com/bg/api/doc
 *
 * @since 2.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Default values for the settings.
 *
 * @since 2.0
 * @return array
 */
function inwc_default_settings() {
    return array(
        'inwc_settings_turn_on'             => '1',
        'inwc_settings_API_key'             => '',
        'inwc_settings_colum_orders_page'   => '1',
        'inwc_settings_show_in_admin_email' => '',
        'inwc_settings_hold_orders'         => '',
    );
}

/**
 * All settings, with defaults for anything missing.
 *
 * @since 2.0
 * @return array
 */
function inwc_get_settings() {
    $option = get_option( 'inwc_settings_group', array() );
    if ( ! is_array( $option ) ) {
        $option = array();
    }
    return wp_parse_args( $option, inwc_default_settings() );
}

/**
 * One setting value.
 *
 * @since 2.0
 * @param string $key Setting key.
 * @return string
 */
function inwc_get_setting( $key ) {
    $settings = inwc_get_settings();
    return isset( $settings[ $key ] ) ? (string) $settings[ $key ] : '';
}

/**
 * Whether a checkbox setting is on.
 *
 * @since 2.0
 * @param string $key Setting key.
 * @return bool
 */
function inwc_setting_enabled( $key ) {
    return '1' === inwc_get_setting( $key );
}

/**
 * URL of the plugin settings tab.
 *
 * @since 2.0
 * @return string
 */
function inwc_settings_url() {
    return admin_url( 'admin.php?page=wc-settings&tab=inwc_tab' );
}

/**
 * Normalize a phone number for the API: digits only, with a leading "00" turned into the country code.
 *
 * The API accepts "359888888888", "+359888888888" and Bulgarian "08…"/"09…" numbers,
 * and ignores spaces. Sending digits only also avoids the "+" being read as a space in the query string.
 *
 * @since 2.0
 * @param string $phone Phone as entered by the customer.
 * @return string
 */
function inwc_normalize_phone( $phone ) {
    $phone = trim( (string) $phone );
    $digits = preg_replace( '/\D+/', '', $phone );
    if ( 0 === strpos( $digits, '00' ) ) {
        $digits = substr( $digits, 2 );
    }
    return $digits;
}

/**
 * Phone in a form the country picker understands: international numbers get a "+".
 *
 * "359888123456" would otherwise be read as a Bulgarian national number. Numbers that start
 * with "0" are national and are left for the picker's default country.
 *
 * @since 2.0
 * @param string $phone Phone as entered by the customer.
 * @return string
 */
function inwc_phone_for_input( $phone ) {
    $phone  = trim( (string) $phone );
    $digits = inwc_normalize_phone( $phone );
    if ( '' === $digits ) {
        return $phone;
    }
    if ( 0 === strpos( $phone, '+' ) || 0 === strpos( ltrim( $phone, '( ' ), '00' ) ) {
        return '+' . $digits;
    }
    if ( 0 === strpos( $digits, '0' ) || strlen( $digits ) < 11 ) {
        return $phone;
    }
    return '+' . $digits;
}

/**
 * Request headers for the API.
 *
 * @since 2.0
 * @param string $api_key API key; the saved one when empty.
 * @return array
 */
function inwc_api_headers( $api_key = '' ) {
    if ( '' === $api_key ) {
        $api_key = inwc_get_setting( 'inwc_settings_API_key' );
    }
    return array(
        'Content-Type' => 'application/json',
        'Accept'       => 'application/json',
        'Api-Key'      => $api_key,
    );
}

/**
 * Human readable message for a failed API response.
 *
 * @since 2.0
 * @param int   $code HTTP status code.
 * @param mixed $body Decoded JSON body.
 * @return string
 */
function inwc_api_error_message( $code, $body ) {
    $api_message = ( is_array( $body ) && ! empty( $body['message'] ) && is_string( $body['message'] ) ) ? $body['message'] : '';

    switch ( (int) $code ) {
        case 401:
            $message = __( 'The API key is missing, invalid or inactive. Check the key in the plugin settings.', 'integrate-nekorekten-wc' );
            break;
        case 403:
            $message = __( 'nekorekten.com refused the request from this server\'s IP address. Add the server IP address to the API key at nekorekten.com.', 'integrate-nekorekten-wc' );
            break;
        case 429:
            $message = __( 'The nekorekten.com request limit was reached (per minute or per day for your plan). Please try again later.', 'integrate-nekorekten-wc' );
            break;
        default:
            /* translators: %d: HTTP status code */
            $message = sprintf( __( 'nekorekten.com returned an error (HTTP %d).', 'integrate-nekorekten-wc' ), (int) $code );
    }

    if ( '' !== $api_message ) {
        $message .= ' ' . $api_message;
    }

    return $message;
}

/**
 * Search nekorekten.com reports by phone or email.
 *
 * Results are cached, because every search counts towards the plan's per-minute and per-day limits.
 *
 * @since 2.0
 * @param string $field "phone" or "email".
 * @param string $value Value to search for.
 * @param bool   $force Skip the cache.
 * @return array {
 *     @type bool   $ok         Whether the search ran successfully.
 *     @type bool   $skipped    True when there was nothing to search for.
 *     @type int    $count      Number of reports.
 *     @type array  $items      Reports.
 *     @type string $message    Error message when not ok.
 *     @type int    $checked_at Timestamp of the search.
 * }
 */
function inwc_lookup_reports( $field, $value, $force = false ) {
    $result = array(
        'ok'         => false,
        'skipped'    => false,
        'count'      => 0,
        'items'      => array(),
        'message'    => '',
        'checked_at' => time(),
    );

    $value = 'phone' === $field ? inwc_normalize_phone( $value ) : sanitize_email( $value );
    if ( '' === $value ) {
        $result['ok']      = true;
        $result['skipped'] = true;
        return $result;
    }

    $api_key = inwc_get_setting( 'inwc_settings_API_key' );
    if ( '' === $api_key ) {
        $result['message'] = __( 'No API key is set. Add your nekorekten.com API key in the plugin settings.', 'integrate-nekorekten-wc' );
        return $result;
    }

    $cache_key = 'inwc_lookup_' . md5( $field . '|' . strtolower( $value ) . '|' . $api_key );
    if ( ! $force ) {
        $cached = get_transient( $cache_key );
        if ( is_array( $cached ) && isset( $cached['ok'] ) ) {
            return $cached;
        }
    }

    $url      = add_query_arg( array( $field => rawurlencode( $value ) ), INWC_API_BASE . '/reports' );
    $response = wp_remote_get( $url, array(
        'headers' => inwc_api_headers( $api_key ),
        'timeout' => 10,
    ) );

    if ( is_wp_error( $response ) ) {
        /* translators: %s: error message */
        $result['message'] = sprintf( __( 'Could not connect to nekorekten.com: %s', 'integrate-nekorekten-wc' ), $response->get_error_message() );
        return $result;
    }

    $code = (int) wp_remote_retrieve_response_code( $response );
    $body = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( 200 !== $code || ! is_array( $body ) ) {
        $result['message'] = inwc_api_error_message( $code, $body );
        return $result;
    }

    $items = ( isset( $body['items'] ) && is_array( $body['items'] ) ) ? array_values( array_filter( $body['items'], 'is_array' ) ) : array();

    $result['ok']    = true;
    $result['items'] = $items;
    $result['count'] = isset( $body['count'] ) ? max( (int) $body['count'], count( $items ) ) : count( $items );

    /**
     * How long a search result is cached, in seconds.
     *
     * @since 2.0
     * @param int $ttl Default one hour.
     */
    $ttl = (int) apply_filters( 'inwc_lookup_cache_ttl', HOUR_IN_SECONDS );
    if ( $ttl > 0 ) {
        set_transient( $cache_key, $result, $ttl );
    }

    return $result;
}

/**
 * Forget the cached search for a phone or email (for example after reporting it).
 *
 * @since 2.0
 * @param string $field "phone" or "email".
 * @param string $value Value.
 */
function inwc_forget_lookup( $field, $value ) {
    $value   = 'phone' === $field ? inwc_normalize_phone( $value ) : sanitize_email( $value );
    $api_key = inwc_get_setting( 'inwc_settings_API_key' );
    if ( '' !== $value ) {
        delete_transient( 'inwc_lookup_' . md5( $field . '|' . strtolower( $value ) . '|' . $api_key ) );
    }
}

/**
 * Check an order's customer by billing email and phone and store the result on the order.
 *
 * @since 2.0
 * @param WC_Order $order Order.
 * @param bool     $force Skip the cache.
 * @return array { email: lookup result, phone: lookup result, status: 'correct'|'incorrect'|'' }
 */
function inwc_check_order( $order, $force = false ) {
    $email = inwc_lookup_reports( 'email', $order->get_billing_email(), $force );
    $phone = inwc_lookup_reports( 'phone', $order->get_billing_phone(), $force );

    $status = '';
    if ( ( $email['ok'] && ! $email['skipped'] ) || ( $phone['ok'] && ! $phone['skipped'] ) ) {
        $status = ( $email['count'] > 0 || $phone['count'] > 0 ) ? 'incorrect' : 'correct';

        $order->update_meta_data( 'inwc_correct_customer_status_data', $status );
        $order->update_meta_data( 'inwc_checked_at', time() );
        $order->update_meta_data( 'inwc_report_counts', array(
            'email' => (int) $email['count'],
            'phone' => (int) $phone['count'],
        ) );
        $order->save_meta_data();
    }

    return array(
        'email'  => $email,
        'phone'  => $phone,
        'status' => $status,
    );
}

/**
 * Public URL of a file on nekorekten.com (the one their own site uses; no API key needed).
 *
 * @since 2.0
 * @param string $file_id File ID.
 * @return string
 */
function inwc_file_url( $file_id ) {
    return (string) apply_filters( 'inwc_file_url', INWC_API_BASE . '/files/download/' . rawurlencode( $file_id ), $file_id );
}

/**
 * Whether a value looks like a nekorekten.com file ID.
 *
 * @since 2.0
 * @param mixed $file_id Value.
 * @return bool
 */
function inwc_is_file_id( $file_id ) {
    return is_scalar( $file_id ) && (bool) preg_match( '/^[A-Za-z0-9_-]{1,64}$/', (string) $file_id );
}

/**
 * The images attached to a report and to its follow-ups ("children").
 *
 * @since 2.0
 * @param array $report Report from the API.
 * @return array List of file IDs.
 */
function inwc_report_image_ids( $report ) {
    $lists = array( isset( $report['files'] ) ? $report['files'] : array() );
    if ( ! empty( $report['children'] ) && is_array( $report['children'] ) ) {
        foreach ( $report['children'] as $child ) {
            if ( is_array( $child ) && isset( $child['files'] ) ) {
                $lists[] = $child['files'];
            }
        }
    }

    $ids = array();
    foreach ( $lists as $files ) {
        if ( ! is_array( $files ) ) {
            continue;
        }
        foreach ( $files as $entry ) {
            $file = ( is_array( $entry ) && isset( $entry['file'] ) && is_array( $entry['file'] ) ) ? $entry['file'] : $entry;
            if ( ! is_array( $file ) || ! isset( $file['id'] ) || ! inwc_is_file_id( $file['id'] ) ) {
                continue;
            }
            if ( isset( $file['mimeType'] ) && 0 !== strpos( (string) $file['mimeType'], 'image/' ) ) {
                continue;
            }
            $ids[] = (string) $file['id'];
        }
    }

    return array_values( array_unique( $ids ) );
}

/**
 * Read a text field from a report safely.
 *
 * @since 2.0
 * @param array  $report Report.
 * @param string $key    Field, e.g. "firstName" or "user.firstName".
 * @return string
 */
function inwc_report_field( $report, $key ) {
    foreach ( explode( '.', $key ) as $part ) {
        if ( ! is_array( $report ) || ! isset( $report[ $part ] ) ) {
            return '';
        }
        $report = $report[ $part ];
    }
    return is_scalar( $report ) ? trim( (string) $report ) : '';
}

/**
 * Format a report date for display in the site's timezone.
 *
 * @since 2.0
 * @param string $date Date from the API.
 * @return string
 */
function inwc_format_report_date( $date ) {
    if ( '' === $date ) {
        return '';
    }
    $timestamp = strtotime( $date );
    if ( false === $timestamp ) {
        return '';
    }
    return wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), $timestamp );
}

/**
 * Send a request to the API and decode the JSON answer.
 *
 * @since 2.0
 * @param string     $method HTTP method.
 * @param string     $path   Path after the API base, e.g. "/reports".
 * @param array|null $body   JSON body.
 * @return array|WP_Error Decoded body, or an error with a readable message.
 */
function inwc_api_request( $method, $path, $body = null ) {
    $api_key = inwc_get_setting( 'inwc_settings_API_key' );
    if ( '' === $api_key ) {
        return new WP_Error( 'inwc_no_key', __( 'No API key is set. Add your nekorekten.com API key in the plugin settings.', 'integrate-nekorekten-wc' ) );
    }

    $args = array(
        'method'  => $method,
        'headers' => inwc_api_headers( $api_key ),
        'timeout' => 15,
    );
    if ( null !== $body ) {
        $args['body'] = wp_json_encode( $body );
    }

    return inwc_api_handle_response( wp_remote_request( INWC_API_BASE . $path, $args ) );
}

/**
 * Turn an HTTP response into decoded data or a WP_Error with a readable message.
 *
 * @since 2.0
 * @param array|WP_Error $response Response.
 * @return array|WP_Error
 */
function inwc_api_handle_response( $response ) {
    if ( is_wp_error( $response ) ) {
        /* translators: %s: error message */
        return new WP_Error( 'inwc_http', sprintf( __( 'Could not connect to nekorekten.com: %s', 'integrate-nekorekten-wc' ), $response->get_error_message() ) );
    }

    $code = (int) wp_remote_retrieve_response_code( $response );
    $data = json_decode( wp_remote_retrieve_body( $response ), true );

    if ( $code < 200 || $code >= 300 ) {
        return new WP_Error( 'inwc_api', inwc_api_error_message( $code, $data ), array( 'status' => $code ) );
    }

    return is_array( $data ) ? $data : array();
}

/**
 * Most images allowed on one report (depends on the nekorekten.com plan).
 *
 * The value is refreshed by "Test connection" in the settings.
 *
 * @since 2.0
 * @return int
 */
function inwc_max_report_images() {
    $max = (int) get_option( 'inwc_max_report_images', 10 );
    return max( 1, $max );
}

/**
 * Largest image size accepted, in bytes: 25 MB (API) or less if the server allows less.
 *
 * @since 2.0
 * @return int
 */
function inwc_max_image_bytes() {
    return (int) min( 25 * MB_IN_BYTES, wp_max_upload_size() );
}

/**
 * Validate the images uploaded with a report.
 *
 * @since 2.0
 * @param string $field Name of the $_FILES field.
 * @return array|WP_Error List of { path, name, type }.
 */
function inwc_collect_uploaded_images( $field ) {
    // phpcs:disable WordPress.Security.NonceVerification.Missing -- Called after the nonce check in the AJAX handler.
    if ( empty( $_FILES[ $field ] ) || ! isset( $_FILES[ $field ]['name'] ) || ! is_array( $_FILES[ $field ]['name'] ) ) {
        return array();
    }

    $files   = $_FILES[ $field ]; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is checked below.
    // phpcs:enable
    $allowed = array(
        'jpg|jpeg|jpe' => 'image/jpeg',
        'png'          => 'image/png',
        'webp'         => 'image/webp',
    );
    $images  = array();

    foreach ( $files['name'] as $i => $name ) {
        if ( '' === (string) $name && UPLOAD_ERR_NO_FILE === (int) $files['error'][ $i ] ) {
            continue;
        }

        $name = sanitize_file_name( (string) $name );
        $tmp  = (string) $files['tmp_name'][ $i ];

        if ( UPLOAD_ERR_OK !== (int) $files['error'][ $i ] || ! is_uploaded_file( $tmp ) ) {
            /* translators: %s: file name */
            return new WP_Error( 'inwc_upload', sprintf( __( 'The image %s could not be uploaded. It may be larger than the server allows.', 'integrate-nekorekten-wc' ), $name ) );
        }

        if ( (int) $files['size'][ $i ] > inwc_max_image_bytes() ) {
            /* translators: 1: file name, 2: size limit like "25 MB" */
            return new WP_Error( 'inwc_upload', sprintf( __( 'The image %1$s is larger than %2$s.', 'integrate-nekorekten-wc' ), $name, size_format( inwc_max_image_bytes() ) ) );
        }

        $check = wp_check_filetype_and_ext( $tmp, $name, $allowed );
        if ( empty( $check['type'] ) || false === @getimagesize( $tmp ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid images only need a "false".
            /* translators: %s: file name */
            return new WP_Error( 'inwc_upload', sprintf( __( '%s is not a JPG, PNG or WebP image.', 'integrate-nekorekten-wc' ), $name ) );
        }

        $images[] = array(
            'path' => $tmp,
            'name' => ! empty( $check['proper_filename'] ) ? $check['proper_filename'] : $name,
            'type' => $check['type'],
        );
    }

    if ( count( $images ) > inwc_max_report_images() ) {
        /* translators: %d: number of images */
        return new WP_Error( 'inwc_upload', sprintf( _n( 'You can attach up to %d image.', 'You can attach up to %d images.', inwc_max_report_images(), 'integrate-nekorekten-wc' ), inwc_max_report_images() ) );
    }

    return $images;
}

/**
 * Upload images to nekorekten.com in one request.
 *
 * @since 2.0
 * @param array $images List of { path, name, type } from inwc_collect_uploaded_images().
 * @return array|WP_Error File IDs.
 */
function inwc_api_upload_images( $images ) {
    if ( empty( $images ) ) {
        return array();
    }

    $api_key = inwc_get_setting( 'inwc_settings_API_key' );
    if ( '' === $api_key ) {
        return new WP_Error( 'inwc_no_key', __( 'No API key is set. Add your nekorekten.com API key in the plugin settings.', 'integrate-nekorekten-wc' ) );
    }

    $boundary = 'inwc' . wp_generate_password( 24, false, false );
    $body     = '';

    foreach ( $images as $image ) {
        $content = file_get_contents( $image['path'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local uploaded file.
        if ( false === $content ) {
            /* translators: %s: file name */
            return new WP_Error( 'inwc_upload', sprintf( __( 'The image %s could not be read.', 'integrate-nekorekten-wc' ), $image['name'] ) );
        }
        $body .= '--' . $boundary . "\r\n";
        $body .= 'Content-Disposition: form-data; name="files[]"; filename="' . str_replace( array( '"', "\r", "\n" ), '', $image['name'] ) . '"' . "\r\n";
        $body .= 'Content-Type: ' . $image['type'] . "\r\n\r\n";
        $body .= $content . "\r\n";
    }
    $body .= '--' . $boundary . "--\r\n";

    $headers                 = inwc_api_headers( $api_key );
    $headers['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;

    $data = inwc_api_handle_response( wp_remote_post( INWC_API_BASE . '/files', array(
        'headers' => $headers,
        'body'    => $body,
        'timeout' => 60,
    ) ) );

    if ( is_wp_error( $data ) ) {
        return $data;
    }

    $ids = array();
    if ( isset( $data['items'] ) && is_array( $data['items'] ) ) {
        foreach ( $data['items'] as $item ) {
            if ( is_array( $item ) && ! empty( $item['id'] ) && is_scalar( $item['id'] ) ) {
                $ids[] = (string) $item['id'];
            }
        }
    }

    if ( count( $ids ) !== count( $images ) ) {
        return new WP_Error( 'inwc_upload', __( 'nekorekten.com did not accept all images. Please try again.', 'integrate-nekorekten-wc' ) );
    }

    return $ids;
}

/**
 * Reports sent from this shop for an order (kept locally: the API cannot list them).
 *
 * @since 2.0
 * @param WC_Order $order Order.
 * @return array
 */
function inwc_get_report_records( $order ) {
    $records = $order->get_meta( 'inwc_reports', true );
    return is_array( $records ) ? array_values( array_filter( $records, 'is_array' ) ) : array();
}

/**
 * Save the reports list of an order.
 *
 * @since 2.0
 * @param WC_Order $order   Order.
 * @param array    $records Records.
 */
function inwc_save_report_records( $order, $records ) {
    if ( empty( $records ) ) {
        $order->delete_meta_data( 'inwc_reports' );
    } else {
        $order->update_meta_data( 'inwc_reports', array_values( $records ) );
    }
    $order->save_meta_data();
}

/**
 * Find a report record by its nekorekten.com ID.
 *
 * @since 2.0
 * @param WC_Order $order     Order.
 * @param string   $report_id Report ID.
 * @return int|false Index in the list.
 */
function inwc_find_report_record( $order, $report_id ) {
    foreach ( inwc_get_report_records( $order ) as $index => $record ) {
        if ( isset( $record['id'] ) && '' !== $report_id && (string) $record['id'] === (string) $report_id ) {
            return $index;
        }
    }
    return false;
}
