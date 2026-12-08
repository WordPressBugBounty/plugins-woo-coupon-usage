<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
function wcusage_options_page() {
    $admin_perms = wcusage_get_admin_menu_capability();
    // add top level menu page
    add_menu_page(
        esc_html__( 'Coupon Affiliates', 'woo-coupon-usage' ),
        esc_html__( 'Coupon Affiliates', 'woo-coupon-usage' ),
        $admin_perms,
        'wcusage',
        'wcusage_dashboard_page_html',
        WCUSAGE_UNIQUE_PLUGIN_URL . 'images/icon.png',
        58
    );
    add_submenu_page(
        'wcusage',
        esc_html__( 'Dashboard', 'woo-coupon-usage' ),
        esc_html__( 'Dashboard', 'woo-coupon-usage' ),
        $admin_perms,
        'wcusage',
        ''
    );
    add_submenu_page(
        'wcusage_hide',
        esc_html__( 'Coupon Affiliates: Info & Help', 'woo-coupon-usage' ),
        esc_html__( 'Info & Help', 'woo-coupon-usage' ),
        $admin_perms,
        'wcusage_help',
        'wcusage_admin_list_page_html'
    );
    add_submenu_page(
        'wcusage_hide',
        esc_html__( 'Coupon Affiliates: Setup Wizard', 'woo-coupon-usage' ),
        esc_html__( 'Setup Wizard', 'woo-coupon-usage' ),
        $admin_perms,
        'wcusage_setup',
        'wcusage_setup_page_html'
    );
    add_submenu_page(
        'wcusage',
        esc_html__( 'Plugin Settings', 'woo-coupon-usage' ),
        esc_html__( 'Settings', 'woo-coupon-usage' ),
        'manage_options',
        'wcusage_settings',
        'wcusage_options_page_html'
    );
    if ( class_exists( 'WooCommerce' ) ) {
        add_submenu_page(
            'wcusage',
            '',
            '<hr style="width:100%;height:1px;background:#ddd;border:none;margin: 1px 0 1px 0;">',
            $admin_perms,
            'wcu_dummy_page1',
            '__return_null'
        );
        add_submenu_page(
            'wcusage',
            sprintf( esc_html__( '%s Coupons', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            esc_html__( 'Coupons', 'woo-coupon-usage' ),
            $admin_perms,
            'wcusage_coupons',
            'wcusage_coupons_page'
        );
        add_submenu_page(
            'wcusage',
            sprintf( esc_html__( '%s Orders', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            sprintf( esc_html__( '%s Orders', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            $admin_perms,
            'wcusage_referrals',
            'wcusage_orders_page'
        );
        add_submenu_page(
            'wcusage',
            '',
            '<hr style="width:100%;height:1px;background:#ddd;border:none;margin: 2px 0 0px 0;">',
            $admin_perms,
            'wcu_dummy_page2',
            '__return_null'
        );
        $wcusage_field_registration_enable = wcusage_get_setting_value( 'wcusage_field_registration_enable', '1' );
        $wcusage_register_role = wcusage_get_setting_value( 'wcusage_field_register_role', '1' );
        $wcusage_field_registration_accepted_role = wcusage_get_setting_value( 'wcusage_field_registration_accepted_role', 'coupon_affiliate' );
        add_submenu_page(
            'wcusage',
            sprintf( esc_html__( '%s Users', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            sprintf( esc_html__( '%s Users', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            $admin_perms,
            'wcusage_affiliates',
            'wcusage_coupon_users_page'
        );
        add_submenu_page(
            'wcusage',
            sprintf( esc_html__( 'Add New %s', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            sprintf( esc_html__( 'Add New %s', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            $admin_perms,
            'wcusage_add_affiliate',
            'wcusage_admin_new_registration_page'
        );
        add_submenu_page(
            'wcusage_hide',
            // Hidden to prevent display in menu
            sprintf( esc_html__( 'View %s', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            sprintf( esc_html__( 'View %s', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            $admin_perms,
            'wcusage_view_affiliate',
            'wcusage_view_affiliate_page'
        );
        if ( $wcusage_field_registration_enable ) {
            add_submenu_page(
                'wcusage',
                sprintf( esc_html__( '%s Registrations', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
                esc_html__( 'Registrations', 'woo-coupon-usage' ),
                $admin_perms,
                'wcusage_registrations',
                'wcusage_admin_registrations_page_html'
            );
        }
        add_submenu_page(
            'wcusage',
            '',
            '<hr style="width:100%;height:1px;background:#ddd;border:none;margin: 2px 0 0px 0;">',
            $admin_perms,
            'wcu_dummy_page3',
            '__return_null'
        );
        $wcusage_field_urls_enable = wcusage_get_setting_value( 'wcusage_field_urls_enable', '1' );
        $wcusage_field_show_click_history = wcusage_get_setting_value( 'wcusage_field_show_click_history', '1' );
        if ( $wcusage_field_urls_enable && $wcusage_field_show_click_history ) {
            add_submenu_page(
                'wcusage',
                esc_html__( 'Referral URL Visits (Clicks)', 'woo-coupon-usage' ),
                esc_html__( 'Referral URL Visits', 'woo-coupon-usage' ),
                $admin_perms,
                'wcusage_clicks',
                'wcusage_admin_clicks_page_html'
            );
        }
        // If wcusage_admin_reports_page_html function exists
        if ( function_exists( 'wcusage_admin_reports_page_html' ) ) {
            add_submenu_page(
                'wcusage',
                esc_html__( 'Admin Reports & Analytics', 'woo-coupon-usage' ),
                esc_html__( 'Reports & Analytics', 'woo-coupon-usage' ),
                $admin_perms,
                'wcusage_admin_reports',
                'wcusage_admin_reports_page_html'
            );
        }
        $enable_activity_log = wcusage_get_setting_value( 'wcusage_enable_activity_log', '1' );
        if ( $enable_activity_log ) {
            // Make this hidden
            add_submenu_page(
                'wcusage_tools',
                esc_html__( 'Coupon Affiliates: Activity Log', 'woo-coupon-usage' ),
                esc_html__( 'Activity Log', 'woo-coupon-usage' ),
                $admin_perms,
                'wcusage_activity',
                'wcusage_admin_activity_page_html'
            );
        }
        add_submenu_page(
            'wcusage_tools',
            esc_html__( 'Import/Export Custom Tables', 'woo-coupon-usage' ),
            esc_html__( 'Import/Export Custom Tables', 'woo-coupon-usage' ),
            $admin_perms,
            'wcusage-data-import-export',
            'wcusage_data_import_export_page'
        );
        add_submenu_page(
            'wcusage_tools',
            sprintf( esc_html__( 'Bulk Create: %s Coupons', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            sprintf( esc_html__( 'Bulk Create: %s Coupons', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            $admin_perms,
            'wcusage-bulk-coupon-creator',
            'wcusage_bulk_coupon_creator_page'
        );
        add_submenu_page(
            'wcusage_tools',
            esc_html__( 'Bulk Assign: Coupons to Orders', 'woo-coupon-usage' ),
            esc_html__( 'Bulk Assign: Coupons to Orders', 'woo-coupon-usage' ),
            $admin_perms,
            'wcusage-bulk-assign-coupons',
            'wcusage_bulk_assign_coupons_page'
        );
        add_submenu_page(
            'wcusage_tools',
            sprintf( esc_html__( 'Bulk Assign: Per-%s Product Rates', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            sprintf( esc_html__( 'Bulk Assign: Per-%s Product Rates', 'woo-coupon-usage' ), wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) ) ),
            $admin_perms,
            'wcusage-bulk-product-rates',
            'wcusage_bulk_assign_rates_page'
        );
        add_submenu_page(
            'wcusage_tools',
            esc_html__( 'Bulk Edit: Product Settings', 'woo-coupon-usage' ),
            esc_html__( 'Bulk Edit: Product Settings', 'woo-coupon-usage' ),
            $admin_perms,
            'wcusage-bulk-edit-product',
            'wcusage_bulk_product_page'
        );
        add_submenu_page(
            'wcusage_tools',
            esc_html__( 'Bulk Edit: Coupon Settings', 'woo-coupon-usage' ),
            esc_html__( 'Bulk Edit: Coupon Settings', 'woo-coupon-usage' ),
            $admin_perms,
            'wcusage-bulk-edit-coupon',
            'wcusage_bulk_coupon_page'
        );
        // One-off recovery tool. Registered only while there are answers left to
        // copy, so it disappears once it has been run (see
        // wcusage_custom_fields_backfill_needed()).
        if ( function_exists( 'wcusage_custom_fields_backfill_needed' ) && wcusage_custom_fields_backfill_needed() ) {
            add_submenu_page(
                'wcusage_tools',
                esc_html__( 'Restore Registration Field Answers', 'woo-coupon-usage' ),
                esc_html__( 'Restore Registration Field Answers', 'woo-coupon-usage' ),
                $admin_perms,
                'wcusage-restore-registration-fields',
                'wcusage_restore_registration_fields_page'
            );
        }
        add_submenu_page(
            'wcusage',
            esc_html__( 'Coupon Affiliates Admin Tools', 'woo-coupon-usage' ),
            esc_html__( 'Admin Tools', 'woo-coupon-usage' ),
            $admin_perms,
            'wcusage_tools',
            'wcusage_tools_page'
        );
        add_submenu_page(
            'wcusage',
            '',
            '<hr style="width:100%;height:1px;background:#ddd;border:none;margin: 2px 0 0px 0;">',
            $admin_perms,
            'wcu_dummy_page6',
            '__return_null'
        );
        add_submenu_page(
            'wcusage',
            esc_html__( 'Coupon Affiliates: PRO Modules', 'woo-coupon-usage' ),
            '<span class="dashicons dashicons-star-filled" style="font-size: 17px; color: green;"></span>' . esc_html__( 'PRO Modules', 'woo-coupon-usage' ),
            $admin_perms,
            'admin.php?page=wcusage_settings&section=tab-pro-details',
            ''
        );
    }
}

add_action( 'admin_menu', 'wcusage_options_page', 1 );
// Remove submenus
function wcusage_admin_submenu_filter(  $submenu_file  ) {
    global $plugin_page;
    $hidden_submenus = array(
        'wcusage_help'  => false,
        'wcusage_setup' => false,
    );
    foreach ( $hidden_submenus as $submenu => $unused ) {
        remove_submenu_page( 'wcusage', $submenu );
    }
    return $submenu_file;
}

add_filter( 'submenu_file', 'wcusage_admin_submenu_filter' );
/**
 * The visible menu item each hidden plugin screen belongs to.
 *
 * These screens are registered without a menu item of their own (under
 * "wcusage_tools", "wcusage_hide" or no parent), so WordPress would otherwise
 * collapse the Coupon Affiliates menu while one of them is open.
 *
 * @return array Hidden page slug => submenu slug to highlight.
 */
function wcusage_admin_hidden_page_parents() {
    return array(
        'wcusage_help'                        => 'wcusage_tools',
        'wcusage_setup'                       => 'wcusage_tools',
        'wcusage_activity'                    => 'wcusage_tools',
        'wcusage-data-import-export'          => 'wcusage_tools',
        'wcusage-bulk-coupon-creator'         => 'wcusage_tools',
        'wcusage-bulk-assign-coupons'         => 'wcusage_tools',
        'wcusage-bulk-product-rates'          => 'wcusage_tools',
        'wcusage-bulk-edit-product'           => 'wcusage_tools',
        'wcusage-bulk-edit-coupon'            => 'wcusage_tools',
        'wcusage-restore-registration-fields' => 'wcusage_tools',
        'wcusage-refund-corrections'          => 'wcusage_tools',
        'wcusage-terms-generator'             => 'wcusage_tools',
        'signup-page-generator'               => 'wcusage_tools',
        'wcusage_view_affiliate'              => 'wcusage_affiliates',
        'wcusage_groups_add_new'              => 'wcusage_groups',
        'wcusage_groups_edit'                 => 'wcusage_groups',
        'wcusage_payouts_bulk_pay'            => 'wcusage_payouts',
        'wcusage_rewards_log'                 => 'edit.php?post_type=wcu-bonuses',
    );
}

// Open the Coupon Affiliates menu on hidden plugin screens...
function wcusage_admin_hidden_page_parent_file(  $parent_file  ) {
    global $plugin_page, $_parent_pages, $_wp_real_parent_file;
    if ( $plugin_page && isset( wcusage_admin_hidden_page_parents()[$plugin_page] ) ) {
        // get_admin_page_parent() runs after this filter and works the parent out
        // again from the slug the page was registered under ("wcusage_tools",
        // "wcusage_hide" or none), so map that slug to the plugin menu for this request.
        $registered_parent = ( isset( $_parent_pages[$plugin_page] ) ? (string) $_parent_pages[$plugin_page] : '' );
        if ( 'wcusage' !== $registered_parent ) {
            $_wp_real_parent_file[$registered_parent] = 'wcusage';
        }
        return 'wcusage';
    }
    return $parent_file;
}

add_filter( 'parent_file', 'wcusage_admin_hidden_page_parent_file' );
// ...and highlight the item the screen belongs to.
function wcusage_admin_hidden_page_submenu_file(  $submenu_file  ) {
    global $plugin_page;
    $parents = wcusage_admin_hidden_page_parents();
    if ( $plugin_page && isset( $parents[$plugin_page] ) ) {
        return $parents[$plugin_page];
    }
    return $submenu_file;
}

add_filter( 'submenu_file', 'wcusage_admin_hidden_page_submenu_file', 20 );
// Screens registered with no parent get no title from WordPress, which left the browser tab blank.
function wcusage_admin_hidden_page_title(  $admin_title, $title  ) {
    global $plugin_page;
    if ( '' !== $title || !$plugin_page ) {
        return $admin_title;
    }
    $affiliate = wcusage_get_affiliate_text( __( 'Affiliate', 'woo-coupon-usage' ) );
    $titles = array(
        'wcusage_groups_add_new'   => sprintf( __( 'Add New %s Group', 'woo-coupon-usage' ), $affiliate ),
        'wcusage_groups_edit'      => sprintf( __( 'Edit %s Group', 'woo-coupon-usage' ), $affiliate ),
        'wcusage_payouts_bulk_pay' => __( 'Bulk Payouts', 'woo-coupon-usage' ),
    );
    if ( isset( $titles[$plugin_page] ) ) {
        return esc_html( $titles[$plugin_page] ) . $admin_title;
    }
    return $admin_title;
}

add_filter(
    'admin_title',
    'wcusage_admin_hidden_page_title',
    10,
    2
);
// JavaScript solution to highlight parent menu on view affiliate page and MLA pages
function wcusage_admin_menu_highlight_script() {
    if ( isset( $_GET['page'] ) && in_array( $_GET['page'], array('wcusage_view_affiliate'), true ) ) {
        ?>
    <script type="text/javascript">
    jQuery(document).ready(function($) {
      // Target only the top-level menu item, not submenu items
      $('#adminmenu > li > a[href="admin.php?page=wcusage"]').each(function() {
        $(this).parent('li').addClass('wp-menu-open wp-has-current-submenu');
      });
    });
    </script>
    <style>
    #adminmenu .wp-has-current-submenu .wp-submenu {
      min-width: auto !important;
    }
    </style>
    <?php 
    }
}

add_action( 'admin_footer', 'wcusage_admin_menu_highlight_script' );