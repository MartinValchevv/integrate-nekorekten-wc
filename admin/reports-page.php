<?php
/**
 * WooCommerce > nekorekten.com: an overview of the customer checks in this shop.
 *
 * - Totals: checked orders, orders with reports, orders put on hold, reports sent.
 * - "Orders with reports": orders whose customer has reports on nekorekten.com.
 * - "Reports sent": the reports sent from this shop, with edit and delete.
 *   nekorekten.com has no API to list your reports, so this list comes from the
 *   orders the reports were sent from (order meta "inwc_reports").
 *
 * @since 2.0
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Register the page under WooCommerce.
 *
 * @since 2.0
 */
function inwc_register_reports_page() {
    add_submenu_page(
        'woocommerce',
        __( 'nekorekten.com customer checks', 'integrate-nekorekten-wc' ),
        __( 'nekorekten.com', 'integrate-nekorekten-wc' ),
        'edit_shop_orders',
        'inwc-reports',
        'inwc_render_reports_page'
    );
}
add_action( 'admin_menu', 'inwc_register_reports_page', 60 );

/**
 * URL of the page.
 *
 * @since 2.0
 * @param string $tab Optional. 'orders' or 'sent'.
 * @return string
 */
function inwc_reports_page_url( $tab = '' ) {
    $url = admin_url( 'admin.php?page=inwc-reports' );
    return '' !== $tab ? add_query_arg( 'tab', $tab, $url ) : $url;
}

/**
 * Whether WooCommerce stores orders in its own tables (HPOS).
 *
 * @since 2.0
 * @return bool
 */
function inwc_hpos_enabled() {
    return class_exists( 'Automattic\\WooCommerce\\Utilities\\OrderUtil' )
        && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
}

/**
 * wc_get_orders() with meta conditions, for both order storages.
 *
 * HPOS supports "meta_query" directly. The posts storage does not (WooCommerce
 * ignores it with a notice), so there it is passed as "inwc_meta_query" and
 * added to the WP_Query by inwc_cpt_orders_meta_query().
 *
 * @since 2.0
 * @param array $args       wc_get_orders() arguments.
 * @param array $meta_query Meta query clauses.
 * @return array|object
 */
function inwc_get_orders_with_meta( $args, $meta_query ) {
    $key          = inwc_hpos_enabled() ? 'meta_query' : 'inwc_meta_query';
    $args[ $key ] = $meta_query;
    return wc_get_orders( $args );
}

/**
 * Posts storage: turn "inwc_meta_query" into a WP_Query meta_query.
 *
 * @since 2.0
 * @param array $query      WP_Query arguments.
 * @param array $query_vars wc_get_orders() arguments.
 * @return array
 */
function inwc_cpt_orders_meta_query( $query, $query_vars ) {
    if ( ! empty( $query_vars['inwc_meta_query'] ) && is_array( $query_vars['inwc_meta_query'] ) ) {
        $query['meta_query'] = isset( $query['meta_query'] ) ? (array) $query['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only page.
        foreach ( $query_vars['inwc_meta_query'] as $clause ) {
            $query['meta_query'][] = $clause;
        }
    }
    return $query;
}
add_filter( 'woocommerce_order_data_store_cpt_get_orders_query', 'inwc_cpt_orders_meta_query', 10, 2 );

/**
 * Number of orders that match one meta condition.
 *
 * @since 2.0
 * @param array $meta_query One meta_query clause.
 * @return int
 */
function inwc_count_orders( $meta_query ) {
    $result = inwc_get_orders_with_meta( array(
        'limit'    => 1,
        'return'   => 'ids',
        'type'     => 'shop_order',
        'paginate' => true,
    ), array( $meta_query ) );
    return isset( $result->total ) ? (int) $result->total : 0;
}

/**
 * Orders whose customer has reports on nekorekten.com, newest first.
 *
 * @since 2.0
 * @param int $page     Page number.
 * @param int $per_page Orders per page.
 * @return object { orders: WC_Order[], total: int, max_num_pages: int }
 */
function inwc_get_flagged_orders( $page, $per_page ) {
    return inwc_get_orders_with_meta( array(
        'limit'    => $per_page,
        'paged'    => $page,
        'type'     => 'shop_order',
        'paginate' => true,
        'orderby'  => 'date',
        'order'    => 'DESC',
    ), array(
        array(
            'key'   => 'inwc_correct_customer_status_data',
            'value' => 'incorrect',
        ),
    ) );
}

/**
 * URL of the orders list filtered by nekorekten.com status, or '' when the filter is off.
 *
 * @since 2.0
 * @param string $status 'incorrect', 'correct' or 'unchecked'.
 * @return string
 */
function inwc_orders_list_url( $status ) {
    if ( ! inwc_setting_enabled( 'inwc_settings_colum_orders_page' ) ) {
        return '';
    }
    $base = inwc_hpos_enabled() ? admin_url( 'admin.php?page=wc-orders' ) : admin_url( 'edit.php?post_type=shop_order' );
    return add_query_arg( 'inwc_status', $status, $base );
}

/**
 * All sent reports, newest first.
 *
 * @since 2.0
 * @return array List of { order: WC_Order, record: array }.
 */
function inwc_get_all_sent_reports() {
    $order_ids = inwc_get_orders_with_meta( array(
        'limit'  => -1,
        'return' => 'ids',
        'type'   => 'shop_order',
    ), array(
        array(
            'key'     => 'inwc_reports',
            'compare' => 'EXISTS',
        ),
    ) );

    $rows = array();
    foreach ( $order_ids as $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) {
            continue;
        }
        foreach ( inwc_get_report_records( $order ) as $record ) {
            $rows[] = array(
                'order'  => $order,
                'record' => $record,
            );
        }
    }

    usort( $rows, function ( $a, $b ) {
        $a_time = isset( $a['record']['created'] ) ? (int) $a['record']['created'] : 0;
        $b_time = isset( $b['record']['created'] ) ? (int) $b['record']['created'] : 0;
        return $b_time - $a_time;
    } );

    return $rows;
}

/**
 * Render the page.
 *
 * @since 2.0
 */
function inwc_render_reports_page() {
    if ( ! current_user_can( 'edit_shop_orders' ) ) {
        wp_die( esc_html__( 'You are not allowed to do this.', 'integrate-nekorekten-wc' ) );
    }

    // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Tabs and pagination only.
    $tab     = isset( $_GET['tab'] ) && 'sent' === sanitize_key( wp_unslash( $_GET['tab'] ) ) ? 'sent' : 'orders';
    $current = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
    // phpcs:enable

    $sent  = inwc_get_all_sent_reports();
    $stats = array(
        'checked' => inwc_count_orders( array( 'key' => 'inwc_correct_customer_status_data', 'compare' => 'EXISTS' ) ),
        'flagged' => inwc_count_orders( array( 'key' => 'inwc_correct_customer_status_data', 'value' => 'incorrect' ) ),
        'held'    => inwc_count_orders( array( 'key' => 'inwc_hold_applied', 'compare' => 'EXISTS' ) ),
        'sent'    => count( $sent ),
    );
    $has_key = '' !== inwc_get_setting( 'inwc_settings_API_key' );
    ?>
    <div class="wrap inwc-reports-page">
        <h1 class="wp-heading-inline"><?php echo esc_html__( 'nekorekten.com customer checks', 'integrate-nekorekten-wc' ); ?></h1>
        <a href="<?php echo esc_url( inwc_settings_url() ); ?>" class="page-title-action"><?php echo esc_html__( 'Settings', 'integrate-nekorekten-wc' ); ?></a>
        <hr class="wp-header-end">

        <p class="inwc-intro">
            <?php echo esc_html__( 'Every new order is checked on nekorekten.com by the billing email and phone. Here you can see which customers have reports and the reports you sent.', 'integrate-nekorekten-wc' ); ?>
        </p>

        <?php if ( ! $has_key ) : ?>
            <div class="notice notice-warning inline">
                <p>
                    <?php echo esc_html__( 'Orders are not checked yet, because no API key is set.', 'integrate-nekorekten-wc' ); ?>
                    <a href="<?php echo esc_url( inwc_settings_url() ); ?>"><?php echo esc_html__( 'Add your API key', 'integrate-nekorekten-wc' ); ?></a>
                </p>
            </div>
        <?php endif; ?>

        <ul class="inwc-stats">
            <li class="inwc-stat">
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <span class="inwc-stat__value"><?php echo esc_html( number_format_i18n( $stats['checked'] ) ); ?></span>
                <span class="inwc-stat__label"><?php echo esc_html__( 'Checked orders', 'integrate-nekorekten-wc' ); ?></span>
            </li>
            <li class="inwc-stat inwc-stat--bad">
                <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                <span class="inwc-stat__value"><?php echo esc_html( number_format_i18n( $stats['flagged'] ) ); ?></span>
                <span class="inwc-stat__label"><?php echo esc_html__( 'Orders with reports', 'integrate-nekorekten-wc' ); ?></span>
            </li>
            <li class="inwc-stat">
                <span class="dashicons dashicons-clock" aria-hidden="true"></span>
                <span class="inwc-stat__value"><?php echo esc_html( number_format_i18n( $stats['held'] ) ); ?></span>
                <span class="inwc-stat__label"><?php echo esc_html__( 'Put on hold automatically', 'integrate-nekorekten-wc' ); ?></span>
            </li>
            <li class="inwc-stat">
                <span class="dashicons dashicons-flag" aria-hidden="true"></span>
                <span class="inwc-stat__value" data-inwc-count="sent"><?php echo esc_html( number_format_i18n( $stats['sent'] ) ); ?></span>
                <span class="inwc-stat__label"><?php echo esc_html__( 'Reports sent', 'integrate-nekorekten-wc' ); ?></span>
            </li>
        </ul>

        <nav class="nav-tab-wrapper inwc-tabs" aria-label="<?php echo esc_attr__( 'nekorekten.com customer checks', 'integrate-nekorekten-wc' ); ?>">
            <a href="<?php echo esc_url( inwc_reports_page_url( 'orders' ) ); ?>" class="nav-tab<?php echo 'orders' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'orders' === $tab ? ' aria-current="page"' : ''; ?>>
                <?php echo esc_html__( 'Orders with reports', 'integrate-nekorekten-wc' ); ?>
                <span class="inwc-count"><?php echo esc_html( number_format_i18n( $stats['flagged'] ) ); ?></span>
            </a>
            <a href="<?php echo esc_url( inwc_reports_page_url( 'sent' ) ); ?>" class="nav-tab<?php echo 'sent' === $tab ? ' nav-tab-active' : ''; ?>"<?php echo 'sent' === $tab ? ' aria-current="page"' : ''; ?>>
                <?php echo esc_html__( 'Reports sent', 'integrate-nekorekten-wc' ); ?>
                <span class="inwc-count" data-inwc-count="sent"><?php echo esc_html( number_format_i18n( $stats['sent'] ) ); ?></span>
            </a>
        </nav>

        <?php
        if ( 'sent' === $tab ) {
            inwc_render_sent_reports_tab( $sent, $current );
        } else {
            inwc_render_flagged_orders_tab( $stats, $has_key, $current );
        }

        inwc_plugin_info( 'wide' );
        ?>
    </div>
    <?php
    inwc_render_edit_report_modal();
}

/**
 * Pagination below a table.
 *
 * @since 2.0
 * @param int $current Current page.
 * @param int $pages   Number of pages.
 */
function inwc_render_reports_pagination( $current, $pages ) {
    if ( $pages < 2 ) {
        return;
    }
    ?>
    <div class="tablenav bottom">
        <div class="tablenav-pages">
            <?php
            echo wp_kses_post( paginate_links( array(
                'base'    => add_query_arg( 'paged', '%#%' ),
                'format'  => '',
                'current' => $current,
                'total'   => $pages,
            ) ) );
            ?>
        </div>
    </div>
    <?php
}

/**
 * Tab: orders whose customer has reports on nekorekten.com.
 *
 * @since 2.0
 * @param array $stats   Totals.
 * @param bool  $has_key Whether an API key is set.
 * @param int   $current Current page.
 */
function inwc_render_flagged_orders_tab( $stats, $has_key, $current ) {
    $result = inwc_get_flagged_orders( $current, 20 );
    $orders = isset( $result->orders ) ? $result->orders : array();
    ?>
    <p class="inwc-tab-intro">
        <?php echo esc_html__( 'Orders whose customer has reports on nekorekten.com. Check them before you ship.', 'integrate-nekorekten-wc' ); ?>
        <?php $list_url = inwc_orders_list_url( 'incorrect' ); ?>
        <?php if ( '' !== $list_url && $stats['flagged'] > 0 ) : ?>
            <a href="<?php echo esc_url( $list_url ); ?>"><?php echo esc_html__( 'Open in the orders list', 'integrate-nekorekten-wc' ); ?></a>
        <?php endif; ?>
    </p>

    <?php if ( empty( $orders ) ) : ?>
        <div class="inwc-empty-state inwc-empty-state--page">
            <?php if ( ! $has_key ) : ?>
                <span class="dashicons dashicons-admin-network" aria-hidden="true"></span>
                <p><strong><?php echo esc_html__( 'Add your API key to start checking orders', 'integrate-nekorekten-wc' ); ?></strong></p>
                <p><a href="<?php echo esc_url( inwc_settings_url() ); ?>" class="button button-primary"><?php echo esc_html__( 'Open settings', 'integrate-nekorekten-wc' ); ?></a></p>
            <?php elseif ( 0 === $stats['checked'] ) : ?>
                <span class="dashicons dashicons-search" aria-hidden="true"></span>
                <p><strong><?php echo esc_html__( 'No orders checked yet', 'integrate-nekorekten-wc' ); ?></strong></p>
                <p><?php echo esc_html__( 'New orders are checked automatically. Older orders are checked when you open them.', 'integrate-nekorekten-wc' ); ?></p>
            <?php else : ?>
                <span class="dashicons dashicons-yes-alt inwc-good" aria-hidden="true"></span>
                <p><strong><?php echo esc_html__( 'No customers with reports', 'integrate-nekorekten-wc' ); ?></strong></p>
                <p>
                    <?php
                    /* translators: %s: number of checked orders */
                    echo esc_html( sprintf( _n( '%s order was checked and its customer has no reports on nekorekten.com.', '%s orders were checked and none of the customers has reports on nekorekten.com.', $stats['checked'], 'integrate-nekorekten-wc' ), number_format_i18n( $stats['checked'] ) ) );
                    ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
        return;
    endif;
    ?>

    <table class="wp-list-table widefat fixed striped inwc-flagged-table">
        <thead>
        <tr>
            <th scope="col" class="column-order"><?php echo esc_html__( 'Order', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-customer"><?php echo esc_html__( 'Customer', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-found"><?php echo esc_html__( 'Reports found', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-state"><?php echo esc_html__( 'What was done', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-actions"><span class="screen-reader-text"><?php echo esc_html__( 'Actions', 'integrate-nekorekten-wc' ); ?></span></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ( $orders as $order ) : ?>
            <?php
            $name    = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
            $counts  = $order->get_meta( 'inwc_report_counts', true );
            $checked = (int) $order->get_meta( 'inwc_checked_at', true );
            $held    = $order->get_meta( 'inwc_hold_applied', true );
            $reports = count( inwc_get_report_records( $order ) );
            $created = $order->get_date_created();
            ?>
            <tr>
                <td class="column-order" data-colname="<?php echo esc_attr__( 'Order', 'integrate-nekorekten-wc' ); ?>">
                    <a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong></a>
                    <?php if ( $created ) : ?>
                        <br><span class="inwc-muted"><?php echo esc_html( wc_format_datetime( $created ) ); ?></span>
                    <?php endif; ?>
                    <br><span class="inwc-order-status inwc-order-status--<?php echo esc_attr( $order->get_status() ); ?>"><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></span>
                </td>
                <td class="column-customer" data-colname="<?php echo esc_attr__( 'Customer', 'integrate-nekorekten-wc' ); ?>">
                    <?php if ( '' !== $name ) : ?>
                        <strong><?php echo esc_html( $name ); ?></strong><br>
                    <?php endif; ?>
                    <?php if ( '' !== $order->get_billing_phone() ) : ?>
                        <?php echo esc_html( $order->get_billing_phone() ); ?><br>
                    <?php endif; ?>
                    <?php echo esc_html( $order->get_billing_email() ); ?>
                </td>
                <td class="column-found" data-colname="<?php echo esc_attr__( 'Reports found', 'integrate-nekorekten-wc' ); ?>">
                    <?php if ( is_array( $counts ) ) : ?>
                        <?php if ( ! empty( $counts['email'] ) ) : ?>
                            <span class="inwc-found">
                                <span class="dashicons dashicons-email" aria-hidden="true"></span>
                                <?php
                                /* translators: %d: number of reports */
                                echo esc_html( sprintf( _n( '%d report by email', '%d reports by email', (int) $counts['email'], 'integrate-nekorekten-wc' ), (int) $counts['email'] ) );
                                ?>
                            </span>
                        <?php endif; ?>
                        <?php if ( ! empty( $counts['phone'] ) ) : ?>
                            <span class="inwc-found">
                                <span class="dashicons dashicons-phone" aria-hidden="true"></span>
                                <?php
                                /* translators: %d: number of reports */
                                echo esc_html( sprintf( _n( '%d report by phone', '%d reports by phone', (int) $counts['phone'], 'integrate-nekorekten-wc' ), (int) $counts['phone'] ) );
                                ?>
                            </span>
                        <?php endif; ?>
                    <?php else : ?>
                        <span class="inwc-found"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html__( 'Has reports', 'integrate-nekorekten-wc' ); ?></span>
                    <?php endif; ?>
                    <?php if ( $checked ) : ?>
                        <br><span class="inwc-muted">
                            <?php
                            /* translators: %s: time since the check, e.g. "5 mins" */
                            echo esc_html( sprintf( __( 'Checked %s ago', 'integrate-nekorekten-wc' ), human_time_diff( $checked ) ) );
                            ?>
                        </span>
                    <?php endif; ?>
                </td>
                <td class="column-state" data-colname="<?php echo esc_attr__( 'What was done', 'integrate-nekorekten-wc' ); ?>">
                    <?php if ( $held ) : ?>
                        <span class="inwc-tag"><span class="dashicons dashicons-clock" aria-hidden="true"></span><?php echo esc_html__( 'Put on hold automatically', 'integrate-nekorekten-wc' ); ?></span>
                    <?php endif; ?>
                    <?php if ( $reports > 0 ) : ?>
                        <span class="inwc-tag"><span class="dashicons dashicons-flag" aria-hidden="true"></span><?php echo esc_html__( 'You reported this customer', 'integrate-nekorekten-wc' ); ?></span>
                    <?php endif; ?>
                    <?php if ( ! $held && 0 === $reports ) : ?>
                        <span class="inwc-muted">&ndash;</span>
                    <?php endif; ?>
                </td>
                <td class="column-actions">
                    <a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>" class="button"><?php echo esc_html__( 'View reports', 'integrate-nekorekten-wc' ); ?></a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    inwc_render_reports_pagination( $current, isset( $result->max_num_pages ) ? (int) $result->max_num_pages : 1 );
}

/**
 * Tab: reports sent from this shop.
 *
 * @since 2.0
 * @param array $rows    All sent reports (see inwc_get_all_sent_reports()).
 * @param int   $current Current page.
 */
function inwc_render_sent_reports_tab( $rows, $current ) {
    $per_page = 20;
    $total    = count( $rows );
    $pages    = max( 1, (int) ceil( $total / $per_page ) );
    $current  = min( $pages, $current );
    $rows     = array_slice( $rows, ( $current - 1 ) * $per_page, $per_page );
    ?>
    <p class="inwc-tab-intro">
        <?php echo esc_html__( 'Reports sent from your orders. You can correct the text or delete a report you sent by mistake. Reports sent before version 2.0 or directly on nekorekten.com are not listed, because nekorekten.com does not offer a list of them.', 'integrate-nekorekten-wc' ); ?>
    </p>

    <?php if ( 0 === $total ) : ?>
        <div class="inwc-empty-state inwc-empty-state--page">
            <span class="dashicons dashicons-flag" aria-hidden="true"></span>
            <p><strong><?php echo esc_html__( 'No reports sent yet', 'integrate-nekorekten-wc' ); ?></strong></p>
            <p><?php echo esc_html__( 'Open an order and use "Report it" in the nekorekten.com box to report a customer.', 'integrate-nekorekten-wc' ); ?></p>
        </div>
        <?php
        return;
    endif;
    ?>
    <table class="wp-list-table widefat fixed striped inwc-reports-table">
        <thead>
        <tr>
            <th scope="col" class="column-date"><?php echo esc_html__( 'Date', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-order"><?php echo esc_html__( 'Order', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-customer"><?php echo esc_html__( 'Customer', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-report"><?php echo esc_html__( 'Report', 'integrate-nekorekten-wc' ); ?></th>
            <th scope="col" class="column-author"><?php echo esc_html__( 'Sent by', 'integrate-nekorekten-wc' ); ?></th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ( $rows as $row ) : ?>
            <?php
            $order  = $row['order'];
            $record = $row['record'];
            $id     = isset( $record['id'] ) ? (string) $record['id'] : '';
            $user   = ! empty( $record['user_id'] ) ? get_userdata( (int) $record['user_id'] ) : false;
            $name   = trim( ( isset( $record['firstName'] ) ? $record['firstName'] : '' ) . ' ' . ( isset( $record['lastName'] ) ? $record['lastName'] : '' ) );
            $files  = isset( $record['files'] ) ? (int) $record['files'] : 0;
            ?>
            <tr class="inwc-sent-item" data-order-id="<?php echo esc_attr( $order->get_id() ); ?>" data-report-id="<?php echo esc_attr( $id ); ?>">
                <td class="column-date" data-colname="<?php echo esc_attr__( 'Date', 'integrate-nekorekten-wc' ); ?>">
                    <?php echo ! empty( $record['created'] ) ? esc_html( wp_date( get_option( 'date_format' ) . ', ' . get_option( 'time_format' ), (int) $record['created'] ) ) : '&ndash;'; ?>
                    <?php if ( ! empty( $record['edited'] ) ) : ?>
                        <br><em class="inwc-muted"><?php echo esc_html__( 'edited', 'integrate-nekorekten-wc' ); ?></em>
                    <?php endif; ?>
                </td>
                <td class="column-order" data-colname="<?php echo esc_attr__( 'Order', 'integrate-nekorekten-wc' ); ?>">
                    <a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>">#<?php echo esc_html( $order->get_order_number() ); ?></a>
                    <br><span class="inwc-muted"><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></span>
                </td>
                <td class="column-customer" data-colname="<?php echo esc_attr__( 'Customer', 'integrate-nekorekten-wc' ); ?>">
                    <?php if ( '' !== $name ) : ?>
                        <strong><?php echo esc_html( $name ); ?></strong><br>
                    <?php endif; ?>
                    <?php if ( ! empty( $record['phone'] ) ) : ?>
                        <?php echo esc_html( $record['phone'] ); ?><br>
                    <?php endif; ?>
                    <?php if ( ! empty( $record['email'] ) ) : ?>
                        <?php echo esc_html( $record['email'] ); ?>
                    <?php endif; ?>
                </td>
                <td class="column-report" data-colname="<?php echo esc_attr__( 'Report', 'integrate-nekorekten-wc' ); ?>">
                    <div class="inwc-sent-item__text"><?php echo nl2br( esc_html( isset( $record['text'] ) ? $record['text'] : '' ) ); ?></div>
                    <?php if ( ! empty( $record['file_ids'] ) ) : ?>
                        <?php inwc_render_photos( $record['file_ids'] ); ?>
                    <?php elseif ( $files > 0 ) : ?>
                        <div class="inwc-muted">
                            <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
                            <?php
                            /* translators: %d: number of photos */
                            echo esc_html( sprintf( _n( '%d photo', '%d photos', $files, 'integrate-nekorekten-wc' ), $files ) );
                            ?>
                        </div>
                    <?php endif; ?>
                    <?php if ( '' !== $id ) : ?>
                        <div class="row-actions visible">
                            <span class="edit"><button type="button" class="button-link inwc-edit-report"><?php echo esc_html__( 'Edit', 'integrate-nekorekten-wc' ); ?></button> | </span>
                            <span class="delete"><button type="button" class="button-link button-link-delete inwc-delete-report"><?php echo esc_html__( 'Delete', 'integrate-nekorekten-wc' ); ?></button></span>
                        </div>
                    <?php endif; ?>
                </td>
                <td class="column-author" data-colname="<?php echo esc_attr__( 'Sent by', 'integrate-nekorekten-wc' ); ?>">
                    <?php echo $user ? esc_html( $user->display_name ) : '&ndash;'; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php
    inwc_render_reports_pagination( $current, $pages );
}
