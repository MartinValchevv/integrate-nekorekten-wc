<?php
/**
 * Operations of the plugin are included here.
 *
 * Loaded on plugins_loaded, only when WooCommerce is active.
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Settings turn on / turn off global
 */
if ( ! inwc_setting_enabled( 'inwc_settings_turn_on' ) ) {
    return;
}

/**
 * Get the order from a meta box / column argument (WP_Post on the legacy screens, WC_Order with HPOS, or an ID).
 *
 * @since 2.0
 * @param mixed $post_or_order Post, order or ID.
 * @return WC_Order|false
 */
function inwc_resolve_order( $post_or_order ) {
    if ( $post_or_order instanceof WC_Order ) {
        return $post_or_order;
    }
    if ( $post_or_order instanceof WP_Post ) {
        return wc_get_order( $post_or_order->ID );
    }
    if ( is_numeric( $post_or_order ) ) {
        return wc_get_order( (int) $post_or_order );
    }
    return false;
}

/**
 * Add Signals from nekorekten.com meta box to WooCommerce order edit page
 *
 * @since 1.5
 */
function inwc_add_signals_meta_box_to_order_edit_page() {
    $screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';

    add_meta_box(
        'signals_meta_box',
        __( 'Signals from nekorekten.com', 'integrate-nekorekten-wc' ),
        'inwc_render_signals_meta_box',
        $screen,
        'advanced',
        'high'
    );
}
add_action( 'add_meta_boxes', 'inwc_add_signals_meta_box_to_order_edit_page' );


/**
 * Render content for the Signals from nekorekten.com meta box
 *
 * @since 1.5
 * @param WP_Post|WC_Order $post_or_order Post (legacy) or order (HPOS).
 */
function inwc_render_signals_meta_box( $post_or_order ) {
    $order = inwc_resolve_order( $post_or_order );
    if ( ! $order ) {
        return;
    }

    if ( '' === inwc_get_setting( 'inwc_settings_API_key' ) ) {
        ?>
        <div class="inwc-empty-state">
            <span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
            <p><?php echo esc_html__( 'Add your nekorekten.com API key to check customers.', 'integrate-nekorekten-wc' ); ?></p>
            <a class="button button-primary" href="<?php echo esc_url( inwc_settings_url() ); ?>"><?php echo esc_html__( 'Open settings', 'integrate-nekorekten-wc' ); ?></a>
        </div>
        <?php
        return;
    }

    $check = inwc_check_order( $order );
    ?>
    <div class="inwc-meta" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>" data-refresh-nonce="<?php echo esc_attr( wp_create_nonce( 'inwc_refresh_' . $order->get_id() ) ); ?>">
        <div class="inwc-meta__results">
            <?php
            // Everything in the results is escaped inside inwc_get_order_results_html().
            echo inwc_get_order_results_html( $order, $check ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            ?>
        </div>
    </div>
    <?php

    // The meta box sits inside the order's own <form>, and a form inside a form is dropped by the browser
    // (the Report button would then submit the order). So the dialog is printed at the end of the page.
    add_action( 'admin_footer', function () use ( $order ) {
        inwc_render_report_modal( $order );
        inwc_render_edit_report_modal();
    } );
}

/**
 * HTML of the check results for an order: summary bar, then reports by email and by phone.
 *
 * @since 2.0
 * @param WC_Order $order Order.
 * @param array    $check Result of inwc_check_order().
 * @return string
 */
function inwc_get_order_results_html( $order, $check ) {
    $email_result = $check['email'];
    $phone_result = $check['phone'];
    $total        = inwc_count_unique_reports( $email_result, $phone_result );
    $all_skipped  = $email_result['skipped'] && $phone_result['skipped'];
    $any_ok       = ( $email_result['ok'] && ! $email_result['skipped'] ) || ( $phone_result['ok'] && ! $phone_result['skipped'] );

    if ( $total > 0 ) {
        $state = 'bad';
        $icon  = 'dashicons-warning';
        /* translators: %d: number of reports */
        $title = sprintf( _n( '%d report found for this customer', '%d reports found for this customer', $total, 'integrate-nekorekten-wc' ), $total );
    } elseif ( $all_skipped ) {
        $state = 'neutral';
        $icon  = 'dashicons-info';
        $title = __( 'This order has no billing email or phone to check.', 'integrate-nekorekten-wc' );
    } elseif ( $any_ok ) {
        $state = 'good';
        $icon  = 'dashicons-yes-alt';
        $title = __( 'No reports found for this customer', 'integrate-nekorekten-wc' );
    } else {
        $state = 'error';
        $icon  = 'dashicons-dismiss';
        $title = __( 'Could not check this customer', 'integrate-nekorekten-wc' );
    }

    $checked_at = min( (int) $email_result['checked_at'], (int) $phone_result['checked_at'] );

    ob_start();
    ?>
    <div class="inwc-summary inwc-summary--<?php echo esc_attr( $state ); ?>">
        <span class="dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
        <div class="inwc-summary__text">
            <strong><?php echo esc_html( $title ); ?></strong>
            <?php if ( ! $all_skipped ) : ?>
                <span class="inwc-summary__meta">
                    <?php
                    /* translators: %s: time since the check, e.g. "5 mins" */
                    echo esc_html( sprintf( __( 'Checked %s ago', 'integrate-nekorekten-wc' ), human_time_diff( $checked_at, time() ) ) );
                    ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="inwc-summary__actions">
            <button type="button" class="button inwc-refresh">
                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                <?php echo esc_html__( 'Check again', 'integrate-nekorekten-wc' ); ?>
            </button>
            <button type="button" class="button inwc-btn-danger inwc-open-report" aria-haspopup="dialog">
                <span class="dashicons dashicons-flag" aria-hidden="true"></span>
                <?php echo esc_html__( 'Report it', 'integrate-nekorekten-wc' ); ?>
            </button>
        </div>
    </div>

    <?php if ( $order->get_meta( 'inwc_hold_applied', true ) && $order->has_status( 'on-hold' ) ) : ?>
        <p class="inwc-hold-note">
            <span class="dashicons dashicons-lock" aria-hidden="true"></span>
            <?php echo esc_html__( 'This order was put on hold automatically because of the reports. Change the status when you have checked it.', 'integrate-nekorekten-wc' ); ?>
        </p>
    <?php endif; ?>

    <?php inwc_render_sent_reports( $order ); ?>

    <div class="inwc-columns">
        <?php
        inwc_render_result_column(
            $email_result,
            $order->get_billing_email(),
            __( 'Results by email:', 'integrate-nekorekten-wc' ),
            __( 'No results found for this email:', 'integrate-nekorekten-wc' ),
            __( 'This order has no billing email.', 'integrate-nekorekten-wc' )
        );
        inwc_render_result_column(
            $phone_result,
            $order->get_billing_phone(),
            __( 'Results by phone:', 'integrate-nekorekten-wc' ),
            __( 'No results found for this phone:', 'integrate-nekorekten-wc' ),
            __( 'This order has no billing phone.', 'integrate-nekorekten-wc' )
        );
        ?>
    </div>
    <p class="inwc-source">
        <?php
        printf(
            /* translators: %s: link to nekorekten.com */
            esc_html__( 'Data from %s. Some details are partly hidden by nekorekten.com.', 'integrate-nekorekten-wc' ),
            '<a href="https://nekorekten.com/" target="_blank" rel="noopener noreferrer">nekorekten.com</a>'
        );
        ?>
    </p>
    <?php
    return ob_get_clean();
}

/**
 * Reports sent from this shop for an order, with edit and delete buttons.
 *
 * @since 2.0
 * @param WC_Order $order Order.
 */
function inwc_render_sent_reports( $order ) {
    $records = inwc_get_report_records( $order );
    if ( empty( $records ) ) {
        return;
    }
    ?>
    <div class="inwc-sent">
        <h4 class="inwc-sent__title">
            <span class="dashicons dashicons-flag" aria-hidden="true"></span>
            <?php echo esc_html__( 'Reported from this shop', 'integrate-nekorekten-wc' ); ?>
        </h4>
        <ul class="inwc-sent__list">
            <?php foreach ( array_reverse( $records ) as $record ) : ?>
                <li><?php inwc_render_sent_report_item( $order, $record ); ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
}

/**
 * One sent report: date, author, text and actions.
 *
 * @since 2.0
 * @param WC_Order $order  Order.
 * @param array    $record Record.
 */
function inwc_render_sent_report_item( $order, $record ) {
    $id     = isset( $record['id'] ) ? (string) $record['id'] : '';
    $user   = ! empty( $record['user_id'] ) ? get_userdata( (int) $record['user_id'] ) : false;
    $text   = isset( $record['text'] ) ? (string) $record['text'] : '';
    $files  = isset( $record['files'] ) ? (int) $record['files'] : 0;
    $date   = ! empty( $record['created'] ) ? wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), (int) $record['created'] ) : '';
    ?>
    <div class="inwc-sent-item" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>" data-report-id="<?php echo esc_attr( $id ); ?>">
        <div class="inwc-sent-item__meta">
            <?php echo esc_html( $date ); ?>
            <?php if ( $user ) : ?>
                &middot; <?php echo esc_html( $user->display_name ); ?>
            <?php endif; ?>
            <?php if ( $files > 0 ) : ?>
                &middot; <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
                <?php
                /* translators: %d: number of photos */
                echo esc_html( sprintf( _n( '%d photo', '%d photos', $files, 'integrate-nekorekten-wc' ), $files ) );
                ?>
            <?php endif; ?>
            <?php if ( ! empty( $record['edited'] ) ) : ?>
                &middot; <em><?php echo esc_html__( 'edited', 'integrate-nekorekten-wc' ); ?></em>
            <?php endif; ?>
        </div>
        <div class="inwc-sent-item__text"><?php echo nl2br( esc_html( $text ) ); ?></div>
        <?php inwc_render_photos( isset( $record['file_ids'] ) ? $record['file_ids'] : array() ); ?>
        <?php if ( '' !== $id ) : ?>
            <div class="inwc-sent-item__actions">
                <button type="button" class="button-link inwc-edit-report"><?php echo esc_html__( 'Edit', 'integrate-nekorekten-wc' ); ?></button>
                <span aria-hidden="true">|</span>
                <button type="button" class="button-link button-link-delete inwc-delete-report"><?php echo esc_html__( 'Delete', 'integrate-nekorekten-wc' ); ?></button>
            </div>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * The "Edit report" dialog (meta box and Reports page).
 *
 * @since 2.0
 */
function inwc_render_edit_report_modal() {
    ?>
    <div class="inwc-modal" id="inwc-edit-modal" hidden>
        <div class="inwc-modal__overlay" data-inwc-close></div>
        <div class="inwc-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="inwc-edit-title">
            <div class="inwc-modal__header">
                <h2 id="inwc-edit-title"><?php echo esc_html__( 'Edit report', 'integrate-nekorekten-wc' ); ?></h2>
                <button type="button" class="inwc-modal__close" data-inwc-close>
                    <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php echo esc_html__( 'Close', 'integrate-nekorekten-wc' ); ?></span>
                </button>
            </div>
            <form id="inwc-edit-form" class="inwc-modal__body" novalidate>
                <div class="inwc-field">
                    <label for="inwc-edit-text">
                        <?php echo esc_html__( 'Description', 'integrate-nekorekten-wc' ); ?>
                        <span class="inwc-required" aria-hidden="true">*</span>
                    </label>
                    <textarea id="inwc-edit-text" rows="6" aria-required="true"></textarea>
                </div>
                <div class="inwc-modal__footer">
                    <button type="button" class="button" data-inwc-close><?php echo esc_html__( 'Cancel', 'integrate-nekorekten-wc' ); ?></button>
                    <button type="submit" class="button button-primary" id="inwc-edit-submit"><?php echo esc_html__( 'Save changes', 'integrate-nekorekten-wc' ); ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php
}

/**
 * One column of results (by email or by phone).
 *
 * @since 2.0
 * @param array  $result      Lookup result.
 * @param string $value       Searched email or phone.
 * @param string $found_label Heading when reports exist.
 * @param string $empty_label Heading when there are none.
 * @param string $skip_label  Text when there was nothing to search.
 */
function inwc_render_result_column( $result, $value, $found_label, $empty_label, $skip_label ) {
    $count = (int) $result['count'];
    ?>
    <section class="inwc-column">
        <?php if ( $result['skipped'] ) : ?>
            <div class="inwc-column__empty inwc-column__empty--neutral">
                <span class="dashicons dashicons-minus" aria-hidden="true"></span>
                <p><?php echo esc_html( $skip_label ); ?></p>
            </div>
        <?php elseif ( ! $result['ok'] ) : ?>
            <h4 class="inwc-column__title"><code><?php echo esc_html( $value ); ?></code></h4>
            <div class="inwc-notice-inline inwc-notice-inline--error" role="alert">
                <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                <p><?php echo esc_html( $result['message'] ); ?></p>
            </div>
        <?php elseif ( 0 === $count ) : ?>
            <div class="inwc-column__empty inwc-column__empty--good">
                <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                <p><?php echo esc_html( $empty_label ); ?><br><strong><?php echo esc_html( $value ); ?></strong></p>
            </div>
        <?php else : ?>
            <h4 class="inwc-column__title">
                <?php echo esc_html( $found_label ); ?>
                <code class="inwc-bad-value"><?php echo esc_html( $value ); ?></code>
                <span class="inwc-badge"><?php echo esc_html( number_format_i18n( $count ) ); ?></span>
            </h4>
            <?php
            foreach ( $result['items'] as $report ) {
                inwc_render_report_card( $report );
            }
            if ( $count > count( $result['items'] ) ) {
                echo '<p class="description">' . esc_html__( 'Only the most recent reports are shown. See all of them on nekorekten.com.', 'integrate-nekorekten-wc' ) . '</p>';
            }
            ?>
        <?php endif; ?>
    </section>
    <?php
}

/**
 * A row of photo thumbnails from nekorekten.com. A click opens a larger view (see inwc-admin.js).
 *
 * @since 2.0
 * @param array $file_ids File IDs.
 */
function inwc_render_photos( $file_ids ) {
    $file_ids = array_values( array_filter( (array) $file_ids, 'inwc_is_file_id' ) );
    $total    = count( $file_ids );
    if ( 0 === $total ) {
        return;
    }
    ?>
    <ul class="inwc-photos">
        <?php foreach ( $file_ids as $index => $file_id ) : ?>
            <?php
            $url = inwc_file_url( $file_id );
            /* translators: 1: photo number, 2: number of photos */
            $label = sprintf( __( 'Photo %1$d of %2$d', 'integrate-nekorekten-wc' ), $index + 1, $total );
            ?>
            <li>
                <a href="<?php echo esc_url( $url ); ?>" class="inwc-photo" target="_blank" rel="noopener noreferrer">
                    <img src="<?php echo esc_url( $url ); ?>" alt="<?php echo esc_attr( $label ); ?>" loading="lazy" decoding="async" referrerpolicy="no-referrer" />
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

/**
 * Number of different reports for a customer.
 *
 * A report that matches both the email and the phone is counted once. Reports the
 * API did not return (only the newest are listed) are added from its "count".
 *
 * @since 2.0
 * @param array $email_result Email search result.
 * @param array $phone_result Phone search result.
 * @return int
 */
function inwc_count_unique_reports( $email_result, $phone_result ) {
    $ids    = array();
    $hidden = 0;
    foreach ( array( $email_result, $phone_result ) as $result ) {
        $items = isset( $result['items'] ) && is_array( $result['items'] ) ? $result['items'] : array();
        foreach ( $items as $index => $item ) {
            $ids[] = ( is_array( $item ) && isset( $item['id'] ) && is_scalar( $item['id'] ) ) ? 'id:' . $item['id'] : 'n:' . count( $ids ) . ':' . $index;
        }
        $hidden += max( 0, (int) ( isset( $result['count'] ) ? $result['count'] : 0 ) - count( $items ) );
    }
    return count( array_unique( $ids ) ) + $hidden;
}

/**
 * One report card.
 *
 * @since 2.0
 * @param array $report Report from the API.
 */
function inwc_render_report_card( $report ) {
    $name     = trim( inwc_report_field( $report, 'firstName' ) . ' ' . inwc_report_field( $report, 'lastName' ) );
    $email    = inwc_report_field( $report, 'email' );
    $phone    = inwc_report_field( $report, 'phone' );
    $facebook = inwc_report_field( $report, 'facebookUrl' );
    $site     = inwc_report_field( $report, 'siteUrl' );
    $text     = inwc_report_field( $report, 'text' );
    $author   = trim( inwc_report_field( $report, 'user.firstName' ) . ' ' . inwc_report_field( $report, 'user.lastName' ) );
    $date     = inwc_format_report_date( inwc_report_field( $report, 'createDate' ) );
    $views    = inwc_report_field( $report, 'views' );
    ?>
    <article class="inwc-report">
        <header class="inwc-report__header">
            <ul class="inwc-report__who">
                <?php if ( '' !== $name ) : ?>
                    <li><span class="dashicons dashicons-admin-users" aria-hidden="true"></span><?php echo esc_html( $name ); ?></li>
                <?php endif; ?>
                <?php if ( '' !== $email ) : ?>
                    <li><span class="dashicons dashicons-email" aria-hidden="true"></span><?php echo esc_html( $email ); ?></li>
                <?php endif; ?>
                <?php if ( '' !== $phone ) : ?>
                    <li><span class="dashicons dashicons-phone" aria-hidden="true"></span><?php echo esc_html( $phone ); ?></li>
                <?php endif; ?>
            </ul>
            <?php if ( '' !== $facebook || '' !== $site ) : ?>
                <div class="inwc-report__links">
                    <?php if ( '' !== $facebook && wp_http_validate_url( $facebook ) ) : ?>
                        <a href="<?php echo esc_url( $facebook ); ?>" target="_blank" rel="noopener noreferrer nofollow" title="<?php echo esc_attr__( 'Facebook URL', 'integrate-nekorekten-wc' ); ?>">
                            <span class="dashicons dashicons-facebook" aria-hidden="true"></span>
                            <span class="screen-reader-text"><?php echo esc_html__( 'Facebook URL', 'integrate-nekorekten-wc' ); ?></span>
                        </a>
                    <?php endif; ?>
                    <?php if ( '' !== $site && wp_http_validate_url( $site ) ) : ?>
                        <a href="<?php echo esc_url( $site ); ?>" target="_blank" rel="noopener noreferrer nofollow" title="<?php echo esc_attr__( 'Website URL', 'integrate-nekorekten-wc' ); ?>">
                            <span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
                            <span class="screen-reader-text"><?php echo esc_html__( 'Website URL', 'integrate-nekorekten-wc' ); ?></span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </header>
        <?php if ( '' !== $text ) : ?>
            <div class="inwc-report__text"><?php echo nl2br( esc_html( $text ) ); ?></div>
        <?php endif; ?>
        <?php inwc_render_photos( inwc_report_image_ids( $report ) ); ?>
        <footer class="inwc-report__footer">
            <span>
                <?php if ( '' !== $author ) : ?>
                    <span class="inwc-report__author"><?php echo esc_html( $author ); ?></span>
                <?php endif; ?>
                <?php if ( '' !== $date ) : ?>
                    <time class="inwc-report__date"><?php echo esc_html( $date ); ?></time>
                <?php endif; ?>
            </span>
            <?php if ( '' !== $views ) : ?>
                <span class="inwc-report__views" title="<?php echo esc_attr__( 'Views', 'integrate-nekorekten-wc' ); ?>">
                    <span class="dashicons dashicons-visibility" aria-hidden="true"></span>
                    <?php echo esc_html( $views ); ?>
                </span>
            <?php endif; ?>
        </footer>
    </article>
    <?php
}

/**
 * Quick reasons for the report dialog. Each fills the description with a ready text about this order.
 *
 * @since 2.0
 * @param WC_Order $order Order.
 * @return array List of { label, text }.
 */
function inwc_report_reasons( $order ) {
    $number = $order->get_order_number();
    $date   = $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '';
    $total  = html_entity_decode( wp_strip_all_tags( wc_price( $order->get_total(), array( 'currency' => $order->get_currency() ) ) ), ENT_QUOTES, 'UTF-8' );

    $reasons = array(
        array(
            'label' => __( 'Refused the parcel', 'integrate-nekorekten-wc' ),
            /* translators: 1: order number, 2: order date, 3: order total */
            'text'  => sprintf( __( 'Refused the parcel at delivery. Order #%1$s from %2$s, total %3$s.', 'integrate-nekorekten-wc' ), $number, $date, $total ),
        ),
        array(
            'label' => __( 'Did not collect', 'integrate-nekorekten-wc' ),
            /* translators: 1: order number, 2: order date, 3: order total */
            'text'  => sprintf( __( 'Did not collect the parcel from the courier office or locker. Order #%1$s from %2$s, total %3$s.', 'integrate-nekorekten-wc' ), $number, $date, $total ),
        ),
        array(
            'label' => __( 'False details', 'integrate-nekorekten-wc' ),
            /* translators: 1: order number, 2: order date, 3: order total */
            'text'  => sprintf( __( 'Gave a false name, phone or address. Order #%1$s from %2$s, total %3$s.', 'integrate-nekorekten-wc' ), $number, $date, $total ),
        ),
        array(
            'label' => __( 'Did not pay', 'integrate-nekorekten-wc' ),
            /* translators: 1: order number, 2: order date, 3: order total */
            'text'  => sprintf( __( 'Did not pay for the order. Order #%1$s from %2$s, total %3$s.', 'integrate-nekorekten-wc' ), $number, $date, $total ),
        ),
    );

    /**
     * Quick reasons in the report dialog.
     *
     * @since 2.0
     * @param array    $reasons List of { label, text }.
     * @param WC_Order $order   Order.
     */
    return (array) apply_filters( 'inwc_report_reasons', $reasons, $order );
}

/**
 * The "Report as incorrect" dialog.
 *
 * @since 2.0
 * @param WC_Order $order Order.
 */
function inwc_render_report_modal( $order ) {
    $order_id = $order->get_id();
    ?>
    <div class="inwc-modal" id="inwc-report-modal" hidden>
        <div class="inwc-modal__overlay" data-inwc-close></div>
        <div class="inwc-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="inwc-report-title" aria-describedby="inwc-report-intro">
            <div class="inwc-modal__header">
                <h2 id="inwc-report-title"><?php echo esc_html__( 'Report as incorrect', 'integrate-nekorekten-wc' ); ?></h2>
                <button type="button" class="inwc-modal__close" data-inwc-close>
                    <span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
                    <span class="screen-reader-text"><?php echo esc_html__( 'Close', 'integrate-nekorekten-wc' ); ?></span>
                </button>
            </div>
            <form id="inwc-report-form" class="inwc-modal__body" novalidate>
                <p id="inwc-report-intro" class="inwc-modal__intro">
                    <?php echo esc_html__( 'The report is published on nekorekten.com under your account. Describe only facts about this order.', 'integrate-nekorekten-wc' ); ?>
                </p>
                <input type="hidden" name="order_id" value="<?php echo esc_attr( $order_id ); ?>" />
                <input type="hidden" id="inwc_submission_nonce" name="nonce" value="<?php echo esc_attr( wp_create_nonce( 'inwc_form_submission_nonce' ) ); ?>" />

                <div class="inwc-row">
                    <div class="inwc-field">
                        <label for="inwc-first-name"><?php echo esc_html__( 'First Name', 'integrate-nekorekten-wc' ); ?></label>
                        <input type="text" id="inwc-first-name" name="firstName" value="<?php echo esc_attr( $order->get_billing_first_name() ); ?>" autocomplete="off" />
                    </div>
                    <div class="inwc-field">
                        <label for="inwc-last-name"><?php echo esc_html__( 'Last Name', 'integrate-nekorekten-wc' ); ?></label>
                        <input type="text" id="inwc-last-name" name="lastName" value="<?php echo esc_attr( $order->get_billing_last_name() ); ?>" autocomplete="off" />
                    </div>
                </div>

                <div class="inwc-row">
                    <div class="inwc-field">
                        <label for="inwc-phone"><?php echo esc_html__( 'Phone', 'integrate-nekorekten-wc' ); ?></label>
                        <input type="tel" id="inwc-phone" name="phone" value="<?php echo esc_attr( inwc_phone_for_input( $order->get_billing_phone() ) ); ?>" autocomplete="off" />
                    </div>
                    <div class="inwc-field">
                        <label for="inwc-email"><?php echo esc_html__( 'Email', 'integrate-nekorekten-wc' ); ?></label>
                        <input type="email" id="inwc-email" name="email" value="<?php echo esc_attr( $order->get_billing_email() ); ?>" autocomplete="off" />
                    </div>
                </div>

                <div class="inwc-row">
                    <div class="inwc-field">
                        <label for="inwc-website-url"><?php echo esc_html__( 'Website URL', 'integrate-nekorekten-wc' ); ?></label>
                        <input type="url" id="inwc-website-url" name="websiteUrl" placeholder="https://" autocomplete="off" />
                    </div>
                    <div class="inwc-field">
                        <label for="inwc-facebook-url"><?php echo esc_html__( 'Facebook URL', 'integrate-nekorekten-wc' ); ?></label>
                        <input type="url" id="inwc-facebook-url" name="facebookUrl" placeholder="https://www.facebook.com/" autocomplete="off" />
                    </div>
                </div>

                <div class="inwc-field">
                    <label for="inwc-description">
                        <?php echo esc_html__( 'Description', 'integrate-nekorekten-wc' ); ?>
                        <span class="inwc-required" aria-hidden="true">*</span>
                    </label>
                    <div class="inwc-reasons" role="group" aria-label="<?php echo esc_attr__( 'Quick reasons', 'integrate-nekorekten-wc' ); ?>">
                        <?php foreach ( inwc_report_reasons( $order ) as $reason ) : ?>
                            <button type="button" class="inwc-reason" aria-pressed="false" data-text="<?php echo esc_attr( $reason['text'] ); ?>"><?php echo esc_html( $reason['label'] ); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <textarea id="inwc-description" name="description" rows="5" aria-required="true"
                              placeholder="<?php echo esc_attr__( 'What happened? For example: the order was refused at delivery.', 'integrate-nekorekten-wc' ); ?>"></textarea>
                </div>

                <div class="inwc-field">
                    <span class="inwc-label" id="inwc-photos-label"><?php echo esc_html__( 'Photos', 'integrate-nekorekten-wc' ); ?></span>
                    <label class="inwc-dropzone" for="inwc-photos">
                        <span class="dashicons dashicons-camera" aria-hidden="true"></span>
                        <span>
                            <strong><?php echo esc_html__( 'Add photos', 'integrate-nekorekten-wc' ); ?></strong>
                            <?php echo esc_html__( 'or drop them here', 'integrate-nekorekten-wc' ); ?>
                        </span>
                        <span class="inwc-dropzone__hint">
                            <?php
                            echo esc_html( sprintf(
                                /* translators: 1: number of images, 2: size like "25 MB" */
                                __( 'JPG, PNG or WebP. Up to %1$d images, %2$s each. For example a returned parcel or a chat.', 'integrate-nekorekten-wc' ),
                                inwc_max_report_images(),
                                size_format( inwc_max_image_bytes() )
                            ) );
                            ?>
                        </span>
                    </label>
                    <input type="file" id="inwc-photos" class="screen-reader-text" accept="image/jpeg,image/png,image/webp" multiple aria-labelledby="inwc-photos-label" />
                    <ul class="inwc-thumbs" aria-live="polite"></ul>
                </div>

                <div class="inwc-modal__footer">
                    <button type="button" class="button" data-inwc-close><?php echo esc_html__( 'Cancel', 'integrate-nekorekten-wc' ); ?></button>
                    <button type="submit" class="button button-primary inwc-btn-danger" id="inwc-report-submit"><?php echo esc_html__( 'Send report', 'integrate-nekorekten-wc' ); ?></button>
                </div>
            </form>
        </div>
    </div>
    <?php
}

/**
 * AJAX: check an order again, bypassing the cache.
 *
 * @since 2.0
 */
function inwc_ajax_refresh_signals() {
    $order_id = isset( $_POST['orderId'] ) ? absint( $_POST['orderId'] ) : 0;
    check_ajax_referer( 'inwc_refresh_' . $order_id, 'nonce' );

    if ( ! current_user_can( 'edit_shop_orders' ) ) {
        wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'integrate-nekorekten-wc' ) ), 403 );
    }

    $order = wc_get_order( $order_id );
    if ( ! $order ) {
        wp_send_json_error( array( 'message' => __( 'Order not found.', 'integrate-nekorekten-wc' ) ), 404 );
    }

    $check = inwc_check_order( $order, true );
    wp_send_json_success( array( 'html' => inwc_get_order_results_html( $order, $check ) ) );
}
add_action( 'wp_ajax_inwc_refresh_signals', 'inwc_ajax_refresh_signals' );


/**
 *  Hook the function to the WooCommerce new order action and update customer correct status
 *
 *  Runs in the background through Action Scheduler so the customer's checkout is not slowed down
 *  by the two requests to nekorekten.com. WooCommerce does not fire this hook for checkout drafts,
 *  so it covers the classic checkout, the block checkout and orders created in the admin.
 *
 * @since 1.5
 * @param int $order_id Order ID.
 */
function inwc_new_order_received_update_signals_data( $order_id ) {
    if ( function_exists( 'as_enqueue_async_action' ) ) {
        as_enqueue_async_action( 'inwc_check_order_async', array( (int) $order_id ), 'integrate-nekorekten-wc' );
        return;
    }
    inwc_run_order_check( $order_id );
}
add_action( 'woocommerce_new_order', 'inwc_new_order_received_update_signals_data' );

/**
 * Check an order by ID and store the result (background job).
 *
 * @since 2.0
 * @param int $order_id Order ID.
 */
function inwc_run_order_check( $order_id ) {
    $order = wc_get_order( $order_id );
    if ( $order ) {
        $check = inwc_check_order( $order );
        inwc_maybe_hold_order( $order, $check['status'] );
    }
}
add_action( 'inwc_check_order_async', 'inwc_run_order_check' );

/**
 * Put an order with reports on hold, when the "Hold risky orders" setting is on.
 *
 * Only orders in "Processing" are changed, and only once: when you release an order it stays released.
 *
 * @since 2.0
 * @param WC_Order $order  Order.
 * @param string   $status 'incorrect', 'correct' or ''.
 */
function inwc_maybe_hold_order( $order, $status ) {
    $mode = inwc_get_setting( 'inwc_settings_hold_orders' );
    if ( 'incorrect' !== $status || '' === $mode || $order->get_meta( 'inwc_hold_applied', true ) ) {
        return;
    }

    /**
     * Order statuses that may be put on hold automatically.
     *
     * @since 2.0
     * @param string[] $statuses Default: processing.
     */
    $statuses = (array) apply_filters( 'inwc_hold_order_statuses', array( 'processing' ) );
    if ( ! in_array( $order->get_status(), $statuses, true ) ) {
        return;
    }

    if ( 'cod' === $mode && 'cod' !== $order->get_payment_method() ) {
        return;
    }

    $order->update_meta_data( 'inwc_hold_applied', time() );
    $order->update_status(
        'on-hold',
        __( 'Put on hold automatically: the customer has reports on nekorekten.com. Check the order before shipping.', 'integrate-nekorekten-wc' )
    );
}

/**
 * Orders that reach "Processing" after the check (for example a card payment completing later).
 *
 * Uses the stored result, so it does not send a new search.
 *
 * @since 2.0
 * @param int      $order_id Order ID.
 * @param WC_Order $order    Order.
 */
function inwc_hold_on_processing( $order_id, $order = null ) {
    $order = $order instanceof WC_Order ? $order : wc_get_order( $order_id );
    if ( $order ) {
        inwc_maybe_hold_order( $order, (string) $order->get_meta( 'inwc_correct_customer_status_data', true ) );
    }
}
add_action( 'woocommerce_order_status_processing', 'inwc_hold_on_processing', 20, 2 );


/**
 * Common checks for the report AJAX handlers: nonce, capability, API key.
 *
 * @since 2.0
 */
function inwc_report_ajax_guard() {
    if ( ! check_ajax_referer( 'inwc_form_submission_nonce', 'nonce', false ) ) {
        wp_send_json_error( array( 'message' => __( 'Your session has expired. Please reload the page and try again.', 'integrate-nekorekten-wc' ) ), 403 );
    }

    if ( ! current_user_can( 'edit_shop_orders' ) ) {
        wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'integrate-nekorekten-wc' ) ), 403 );
    }

    if ( '' === inwc_get_setting( 'inwc_settings_API_key' ) ) {
        wp_send_json_error( array( 'message' => __( 'No API key is set. Add your nekorekten.com API key in the plugin settings.', 'integrate-nekorekten-wc' ) ) );
    }
}

/**
 * AJAX handler for processing form submission signal
 *
 * @since 1.0
 */
function inwc_form_submission_signal() {
    inwc_report_ajax_guard();

    $order_id     = isset( $_POST['orderId'] ) ? absint( $_POST['orderId'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in inwc_report_ajax_guard().
    $first_name   = isset( $_POST['firstName'] ) ? sanitize_text_field( wp_unslash( $_POST['firstName'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $last_name    = isset( $_POST['lastName'] ) ? sanitize_text_field( wp_unslash( $_POST['lastName'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $phone        = isset( $_POST['phone'] ) ? inwc_normalize_phone( sanitize_text_field( wp_unslash( $_POST['phone'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $email        = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $website_url  = isset( $_POST['websiteUrl'] ) ? esc_url_raw( wp_unslash( $_POST['websiteUrl'] ), array( 'http', 'https' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $facebook_url = isset( $_POST['facebookUrl'] ) ? esc_url_raw( wp_unslash( $_POST['facebookUrl'] ), array( 'https' ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    $description  = isset( $_POST['description'] ) ? sanitize_textarea_field( wp_unslash( $_POST['description'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

    if ( '' !== $facebook_url && ! preg_match( '#^https://([a-z0-9-]+\.)?facebook\.com/#i', $facebook_url ) ) {
        wp_send_json_error( array( 'message' => __( 'Must contain a valid Facebook URL', 'integrate-nekorekten-wc' ) ) );
    }
    if ( '' === trim( $description ) ) {
        wp_send_json_error( array( 'message' => __( 'Please add a description.', 'integrate-nekorekten-wc' ) ) );
    }
    if ( '' === $phone && '' === $email && '' === $website_url && '' === $facebook_url ) {
        wp_send_json_error( array( 'message' => __( 'Enter at least a phone, email, website or Facebook URL.', 'integrate-nekorekten-wc' ) ) );
    }

    // Images first: the report needs their IDs.
    $images = inwc_collect_uploaded_images( 'photos' );
    if ( is_wp_error( $images ) ) {
        wp_send_json_error( array( 'message' => $images->get_error_message() ) );
    }
    $file_ids = inwc_api_upload_images( $images );
    if ( is_wp_error( $file_ids ) ) {
        wp_send_json_error( array( 'message' => $file_ids->get_error_message() ) );
    }

    $body = array_filter( array(
        'firstName'   => $first_name,
        'lastName'    => $last_name,
        'phone'       => $phone,
        'email'       => $email,
        'siteUrl'     => $website_url,
        'facebookUrl' => $facebook_url,
        'text'        => $description,
    ), 'strlen' );
    if ( $file_ids ) {
        $body['files'] = $file_ids;
    }

    $response_body = inwc_api_request( 'POST', '/reports', $body );
    if ( is_wp_error( $response_body ) ) {
        wp_send_json_error( array( 'message' => $response_body->get_error_message() ) );
    }

    // The customer has a new report now: drop the cached searches.
    inwc_forget_lookup( 'phone', $phone );
    inwc_forget_lookup( 'email', $email );

    $order = $order_id ? wc_get_order( $order_id ) : false;
    if ( $order ) {
        $records   = inwc_get_report_records( $order );
        $records[] = array(
            'id'          => ( isset( $response_body['details']['id'] ) && is_scalar( $response_body['details']['id'] ) ) ? (string) $response_body['details']['id'] : '',
            'created'     => time(),
            'user_id'     => get_current_user_id(),
            'text'        => $description,
            'firstName'   => $first_name,
            'lastName'    => $last_name,
            'phone'       => $phone,
            'email'       => $email,
            'siteUrl'     => $website_url,
            'facebookUrl' => $facebook_url,
            'files'       => count( $file_ids ),
            'file_ids'    => array_values( array_filter( (array) $file_ids, 'inwc_is_file_id' ) ),
        );
        $order->update_meta_data( 'inwc_correct_customer_status_data', 'incorrect' );
        inwc_save_report_records( $order, $records );
        $order->add_order_note( sprintf(
            /* translators: %s: user display name */
            __( 'Customer reported to nekorekten.com by %s.', 'integrate-nekorekten-wc' ),
            wp_get_current_user()->display_name
        ) );
    }

    $message = ( ! empty( $response_body['message'] ) && is_string( $response_body['message'] ) )
        ? $response_body['message']
        : __( 'The report was sent successfully.', 'integrate-nekorekten-wc' );

    wp_send_json_success( array( 'message' => $message ) );
}
add_action( 'wp_ajax_inwc_form_submission_signal', 'inwc_form_submission_signal' );

/**
 * Get the order and record index for the edit / delete handlers, or stop with an error.
 *
 * @since 2.0
 * @return array { WC_Order, int index, string report id }
 */
function inwc_report_ajax_target() {
    $order_id  = isset( $_POST['orderId'] ) ? absint( $_POST['orderId'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in inwc_report_ajax_guard().
    $report_id = isset( $_POST['reportId'] ) ? sanitize_text_field( wp_unslash( $_POST['reportId'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

    $order = $order_id ? wc_get_order( $order_id ) : false;
    $index = $order ? inwc_find_report_record( $order, $report_id ) : false;

    // Only reports sent from this shop can be changed here.
    if ( ! $order || false === $index || ! preg_match( '/^[A-Za-z0-9_-]+$/', $report_id ) ) {
        wp_send_json_error( array( 'message' => __( 'Report not found.', 'integrate-nekorekten-wc' ) ), 404 );
    }

    return array( $order, $index, $report_id );
}

/**
 * AJAX: change the text of a report sent from this shop.
 *
 * @since 2.0
 */
function inwc_ajax_update_report() {
    inwc_report_ajax_guard();
    list( $order, $index, $report_id ) = inwc_report_ajax_target();

    $text = isset( $_POST['text'] ) ? sanitize_textarea_field( wp_unslash( $_POST['text'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
    if ( '' === trim( $text ) ) {
        wp_send_json_error( array( 'message' => __( 'Please add a description.', 'integrate-nekorekten-wc' ) ) );
    }

    $result = inwc_api_request( 'PATCH', '/reports/' . rawurlencode( $report_id ), array( 'text' => $text ) );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    $records                     = inwc_get_report_records( $order );
    $records[ $index ]['text']   = $text;
    $records[ $index ]['edited'] = time();
    inwc_save_report_records( $order, $records );
    inwc_forget_lookup( 'phone', isset( $records[ $index ]['phone'] ) ? $records[ $index ]['phone'] : '' );
    inwc_forget_lookup( 'email', isset( $records[ $index ]['email'] ) ? $records[ $index ]['email'] : '' );

    wp_send_json_success( array(
        'message' => ( ! empty( $result['message'] ) && is_string( $result['message'] ) ) ? $result['message'] : __( 'The report was updated.', 'integrate-nekorekten-wc' ),
        'text'    => $text,
    ) );
}
add_action( 'wp_ajax_inwc_update_report', 'inwc_ajax_update_report' );

/**
 * AJAX: delete a report sent from this shop.
 *
 * @since 2.0
 */
function inwc_ajax_delete_report() {
    inwc_report_ajax_guard();
    list( $order, $index, $report_id ) = inwc_report_ajax_target();

    $result = inwc_api_request( 'DELETE', '/reports/' . rawurlencode( $report_id ) );
    if ( is_wp_error( $result ) ) {
        wp_send_json_error( array( 'message' => $result->get_error_message() ) );
    }

    $records = inwc_get_report_records( $order );
    $record  = $records[ $index ];
    unset( $records[ $index ] );
    inwc_save_report_records( $order, $records );
    inwc_forget_lookup( 'phone', isset( $record['phone'] ) ? $record['phone'] : '' );
    inwc_forget_lookup( 'email', isset( $record['email'] ) ? $record['email'] : '' );

    $order->add_order_note( sprintf(
        /* translators: %s: user display name */
        __( 'Report on nekorekten.com deleted by %s.', 'integrate-nekorekten-wc' ),
        wp_get_current_user()->display_name
    ) );

    wp_send_json_success( array(
        'message' => ( ! empty( $result['message'] ) && is_string( $result['message'] ) ) ? $result['message'] : __( 'The report was deleted.', 'integrate-nekorekten-wc' ),
    ) );
}
add_action( 'wp_ajax_inwc_delete_report', 'inwc_ajax_delete_report' );

/**
 * Settings show column
 */
if ( inwc_setting_enabled( 'inwc_settings_colum_orders_page' ) ) {

    /**
     * Add column after "Status" column in shop_order admin page
     *
     * @since 1.5
     */
    function inwc_add_order_column( $columns ) {
        // Add the custom column after the "Status" column
        $new_columns = array();

        foreach ( $columns as $key => $column ) {
            $new_columns[ $key ] = $column;
            if ( 'order_status' === $key ) {
                $new_columns['correct_customer_status'] = __( 'Correct Customer status', 'integrate-nekorekten-wc' );
            }
        }

        if ( ! isset( $new_columns['correct_customer_status'] ) ) {
            $new_columns['correct_customer_status'] = __( 'Correct Customer status', 'integrate-nekorekten-wc' );
        }

        return $new_columns;
    }

    add_filter( 'manage_edit-shop_order_columns', 'inwc_add_order_column' );
    add_filter( 'manage_woocommerce_page_wc-orders_columns', 'inwc_add_order_column' ); // Support HPOS functions


    /**
     * View column Correct Customer Status
     *
     * @since 1.5
     * @param string       $column        Column ID.
     * @param int|WC_Order $post_or_order Post ID (legacy) or order (HPOS).
     */
    function inwc_view_order_column_correct_customer_status( $column, $post_or_order ) {
        if ( 'correct_customer_status' !== $column ) {
            return;
        }

        $order = inwc_resolve_order( $post_or_order );
        if ( ! $order ) {
            return;
        }

        $status = $order->get_meta( 'inwc_correct_customer_status_data', true );

        if ( 'incorrect' === $status ) {
            $label = __( 'Reports found on nekorekten.com', 'integrate-nekorekten-wc' );
            echo '<span class="inwc-status inwc-status--bad dashicons dashicons-thumbs-down" title="' . esc_attr( $label ) . '"></span><span class="screen-reader-text">' . esc_html( $label ) . '</span>';
        } elseif ( 'correct' === $status ) {
            $label = __( 'No reports on nekorekten.com', 'integrate-nekorekten-wc' );
            echo '<span class="inwc-status inwc-status--good dashicons dashicons-thumbs-up" title="' . esc_attr( $label ) . '"></span><span class="screen-reader-text">' . esc_html( $label ) . '</span>';
        } else {
            $label = __( 'Not checked yet. Open the order to check it.', 'integrate-nekorekten-wc' );
            echo '<span class="inwc-status inwc-status--unknown" title="' . esc_attr( $label ) . '" aria-hidden="true">&ndash;</span><span class="screen-reader-text">' . esc_html( $label ) . '</span>';
        }
    }

    add_action( 'manage_shop_order_posts_custom_column', 'inwc_view_order_column_correct_customer_status', 25, 2 );
    add_action( 'manage_woocommerce_page_wc-orders_custom_column', 'inwc_view_order_column_correct_customer_status', 25, 2 ); // Support HPOS functions

} /** END Settings show column */

/**
 * Settings show signal in admin email for new order
 */
if ( inwc_setting_enabled( 'inwc_settings_show_in_admin_email' ) ) {

    /**
     * Add the reports after the order table in the new order email for admin, only when some were found.
     *
     * @since 1.5
     * @param WC_Order $order         Order.
     * @param bool     $sent_to_admin Whether the email goes to the shop.
     * @param bool     $plain_text    Plain text email.
     * @param WC_Email $email         Email object.
     */
    function inwc_new_order_email_content_for_admin( $order, $sent_to_admin, $plain_text, $email ) {
        // Check if the email is sent to the admin and if it's the 'new_order' email
        if ( ! $sent_to_admin || ! is_object( $email ) || ! isset( $email->id ) || 'new_order' !== $email->id || ! $order instanceof WC_Order ) {
            return;
        }

        $check = inwc_check_order( $order );
        if ( 'incorrect' !== $check['status'] ) {
            return;
        }

        $sections = array(
            array( __( 'Results by email:', 'integrate-nekorekten-wc' ), $order->get_billing_email(), $check['email'] ),
            array( __( 'Results by phone:', 'integrate-nekorekten-wc' ), $order->get_billing_phone(), $check['phone'] ),
        );
        $edit_url = $order->get_edit_order_url();

        if ( $plain_text ) {
            echo "\n==========\n" . esc_html( strtoupper( __( 'Information from nekorekten.com', 'integrate-nekorekten-wc' ) ) ) . "\n\n";
            foreach ( $sections as $section ) {
                if ( empty( $section[2]['items'] ) ) {
                    continue;
                }
                echo esc_html( $section[0] . ' ' . $section[1] ) . "\n\n";
                foreach ( $section[2]['items'] as $report ) {
                    echo esc_html( trim( inwc_report_field( $report, 'firstName' ) . ' ' . inwc_report_field( $report, 'lastName' ) ) ) . "\n";
                    echo esc_html( inwc_report_field( $report, 'email' ) ) . "\n";
                    echo esc_html( inwc_report_field( $report, 'phone' ) ) . "\n";
                    echo esc_html( inwc_report_field( $report, 'text' ) ) . "\n----------\n";
                }
            }
            echo esc_html__( 'See more', 'integrate-nekorekten-wc' ) . ': ' . esc_url_raw( $edit_url ) . "\n==========\n\n";
            return;
        }

        echo '<div style="margin: 0 0 32px; padding: 16px; border: 1px solid #d63638; border-left-width: 4px; border-radius: 4px;">';
        echo '<h3 style="margin: 0 0 8px; color: #d63638;">' . esc_html__( 'Information from nekorekten.com', 'integrate-nekorekten-wc' ) . '</h3>';

        foreach ( $sections as $section ) {
            if ( empty( $section[2]['items'] ) ) {
                continue;
            }
            echo '<p style="margin: 16px 0 8px;">' . esc_html( $section[0] ) . ' <b style="color: #d63638">' . esc_html( $section[1] ) . '</b></p>';
            foreach ( $section[2]['items'] as $report ) {
                echo '<div style="margin: 0 0 12px; padding: 12px; background: #f6f7f7; border-radius: 4px;">';
                echo '<p style="margin: 0; font-weight: bold;">' . esc_html( trim( inwc_report_field( $report, 'firstName' ) . ' ' . inwc_report_field( $report, 'lastName' ) ) ) . '</p>';
                echo '<p style="margin: 0;">' . esc_html( inwc_report_field( $report, 'email' ) ) . '</p>';
                echo '<p style="margin: 0;">' . esc_html( inwc_report_field( $report, 'phone' ) ) . '</p>';
                echo '<p style="margin: 8px 0 0;">' . nl2br( esc_html( inwc_report_field( $report, 'text' ) ) ) . '</p>';
                echo '</div>';
            }
        }

        // Provide a link to view more details in the admin order page
        echo '<p style="text-align: center; margin: 16px 0 0;"><a href="' . esc_url( $edit_url ) . '" style="display: inline-block; background-color: #d63638; color: #fff; padding: 8px 16px; text-decoration: none; border-radius: 4px;" target="_blank">' . esc_html__( 'See more', 'integrate-nekorekten-wc' ) . '</a></p>';
        echo '</div>';
    }

    add_action( 'woocommerce_email_after_order_table', 'inwc_new_order_email_content_for_admin', 10, 4 );

} /** END Settings show signal in admin email for new order */

// "nekorekten.com reports" page (reports sent from this shop).
require_once INWC_DIR . 'admin/reports-page.php';

/**
 * Filter the orders list by customer status
 */
if ( inwc_setting_enabled( 'inwc_settings_colum_orders_page' ) ) {

    /**
     * Selected filter value.
     *
     * @since 2.0
     * @return string 'incorrect', 'correct', 'unchecked' or ''.
     */
    function inwc_orders_filter_value() {
        $value = isset( $_GET['inwc_status'] ) ? sanitize_key( wp_unslash( $_GET['inwc_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- List filter.
        return in_array( $value, array( 'incorrect', 'correct', 'unchecked' ), true ) ? $value : '';
    }

    /**
     * Meta query for the selected filter.
     *
     * @since 2.0
     * @return array|null
     */
    function inwc_orders_filter_meta_query() {
        $value = inwc_orders_filter_value();
        if ( '' === $value ) {
            return null;
        }
        if ( 'unchecked' === $value ) {
            return array(
                'key'     => 'inwc_correct_customer_status_data',
                'compare' => 'NOT EXISTS',
            );
        }
        return array(
            'key'   => 'inwc_correct_customer_status_data',
            'value' => $value,
        );
    }

    /**
     * The filter dropdown above the orders list.
     *
     * @since 2.0
     */
    function inwc_orders_filter_dropdown() {
        $current = inwc_orders_filter_value();
        $options = array(
            ''          => __( 'All customers (nekorekten.com)', 'integrate-nekorekten-wc' ),
            'incorrect' => __( 'With reports', 'integrate-nekorekten-wc' ),
            'correct'   => __( 'Without reports', 'integrate-nekorekten-wc' ),
            'unchecked' => __( 'Not checked', 'integrate-nekorekten-wc' ),
        );
        ?>
        <label for="inwc-status-filter" class="screen-reader-text"><?php echo esc_html__( 'Filter by nekorekten.com status', 'integrate-nekorekten-wc' ); ?></label>
        <select name="inwc_status" id="inwc-status-filter">
            <?php foreach ( $options as $value => $label ) : ?>
                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <?php
    }

    // HPOS orders list.
    add_action( 'woocommerce_order_list_table_restrict_manage_orders', function ( $order_type, $which = 'top' ) {
        if ( 'shop_order' === $order_type && 'top' === $which ) {
            inwc_orders_filter_dropdown();
        }
    }, 20, 2 );

    add_filter( 'woocommerce_order_list_table_prepare_items_query_args', function ( $args ) {
        $meta_query = inwc_orders_filter_meta_query();
        if ( $meta_query ) {
            $args['meta_query']   = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            $args['meta_query'][] = $meta_query;
        }
        return $args;
    } );

    // Legacy (posts) orders list.
    add_action( 'restrict_manage_posts', function ( $post_type, $which = 'top' ) {
        if ( 'shop_order' === $post_type && 'top' === $which ) {
            inwc_orders_filter_dropdown();
        }
    }, 20, 2 );

    add_filter( 'request', function ( $vars ) {
        global $typenow;
        $meta_query = inwc_orders_filter_meta_query();
        if ( is_admin() && 'shop_order' === $typenow && $meta_query ) {
            $vars['meta_query']   = isset( $vars['meta_query'] ) ? (array) $vars['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
            $vars['meta_query'][] = $meta_query;
        }
        return $vars;
    } );

} /** END Filter the orders list */
