<?php

// Prevent direct access
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Hold whatever the code below prints before the page starts - the custom styles,
// and the odd <style> or <script> - and print it inside <head> instead. Printed
// before <!DOCTYPE html>, it put the whole portal in quirks mode, where browsers
// size tables, heights and inline images by old rules: distorted tables and
// layouts that do not scroll as they should, on phones especially.
ob_start();
// Initialize variables as in the shortcode
$urlid = "";
$postid = "";
$coupon_code = "";
$couponvisible = 0;
$wcusage_show_tabs = 1;
$wcusage_page_load = 0;
$singlecoupon = "";
$force_refresh_stats = 0;
$wcusage_field_load_ajax = 0;
$combined_commission = 0;
$user_no_coupons = 0;
$options = wcusage_get_options();
$wcusage_urlprivate = wcusage_get_setting_value( 'wcusage_field_urlprivate', '1' );
// Portal theme. "classic" keeps the original styling untouched; the other themes are
// extra stylesheets over the same markup and layout (see inc/portal/portal-themes/).
$wcusage_portal_theme = ( function_exists( 'wcusage_get_portal_theme' ) ? wcusage_get_portal_theme() : 'classic' );
$wcusage_portal_themed = 'classic' !== $wcusage_portal_theme;
// Check if user is logged in
$current_user_id = get_current_user_id();
// Check if admin is previewing another user's dashboard
$preview_user_id = $current_user_id;
$is_admin_preview = false;
if ( isset( $_GET['userid'] ) && isset( $_GET['preview_nonce'] ) && wcusage_check_admin_access() ) {
    $preview_user_id_param = intval( $_GET['userid'] );
    $preview_nonce = sanitize_text_field( $_GET['preview_nonce'] );
    // Verify the nonce
    if ( wp_verify_nonce( $preview_nonce, 'wcusage_preview_affiliate_' . $preview_user_id_param ) ) {
        $preview_user_id = $preview_user_id_param;
        $is_admin_preview = true;
    }
}
// Suspended affiliates keep their account and coupons, but lose access to the
// portal until an admin lifts the suspension. They still get the portal shell
// (header, profile menu, logout) with the suspension notice in place of the
// dashboard, rather than being dumped on a blank page.
$wcusage_portal_suspended = function_exists( 'wcusage_dashboard_access_suspended' ) && wcusage_dashboard_access_suspended( $current_user_id, $is_admin_preview );
if ( isset( $_GET['couponid'] ) ) {
    $coupon_code = strtolower( sanitize_text_field( wp_unslash( $_GET['couponid'] ) ) );
    $coupon_code = str_replace( "%20", " ", $coupon_code );
    // Get the coupon this dashboard is for. The couponid may include a trailing
    // "-<coupon ID>" suffix, which is what tells two coupons apart when they share
    // a code (codes are case-insensitive to WooCommerce, so "Summer" and "summer"
    // are one code and only one of them can be found by looking that code up).
    $the_coupon_id = wcusage_get_dashboard_coupon_id( $coupon_code );
    // Get the coupon post. Without an ID there is nothing to load - passing
    // 'p' => 0 would drop the constraint and return every coupon on the site.
    if ( $the_coupon_id ) {
        $args = array(
            'post_type' => 'shop_coupon',
            'p'         => $the_coupon_id,
        );
        $the_query = new WP_Query($args);
        while ( $the_query->have_posts() ) {
            $the_query->the_post();
            $postid = get_the_ID();
            $coupon_code = get_the_title();
            $couponvisible = 1;
        }
    }
    $coupons = get_posts( array(
        'post_type'  => 'shop_coupon',
        'meta_key'   => 'wcu_select_coupon_user',
        'meta_value' => $preview_user_id,
    ) );
    wp_reset_postdata();
} else {
    $coupons = get_posts( array(
        'post_type'   => 'shop_coupon',
        'meta_key'    => 'wcu_select_coupon_user',
        'meta_value'  => $preview_user_id,
        'numberposts' => 1,
    ) );
    if ( !empty( $coupons ) ) {
        $coupon_post = $coupons[0];
        $postid = $coupon_post->ID;
    } else {
        $user_no_coupons = 1;
    }
    if ( !empty( $coupons ) ) {
        $coupon_code = $coupon_post->post_title;
    } else {
        $coupon_code = '';
    }
}
$coupons_total = get_posts( array(
    'post_type'  => 'shop_coupon',
    'meta_key'   => 'wcu_select_coupon_user',
    'meta_value' => $preview_user_id,
    'fields'     => 'ids',
) );
$other_view = 0;
$user_info = get_userdata( $preview_user_id );
if ( isset( $_GET['couponid'] ) ) {
    $other_view = 1;
    // Use the coupon already resolved above rather than looking the parameter up
    // again as a code: it may carry a "-<coupon ID>" suffix, and a shared code
    // resolves to whichever coupon the lookup happens to return.
    $couponinfo = ( $postid ? wcusage_get_coupon_info_by_id( $postid ) : wcusage_get_coupon_info( sanitize_text_field( wp_unslash( $_GET['couponid'] ) ) ) );
    $couponuser = $couponinfo[1];
    $user_info = get_userdata( $couponuser );
} elseif ( $is_admin_preview ) {
    $other_view = 1;
} else {
    $couponinfo = wcusage_get_coupon_info( $coupon_code );
    if ( isset( $couponinfo[1] ) ) {
        $couponuser = $couponinfo[1];
    } else {
        $couponuser = '';
    }
}
$userlogin = ( $user_info ? $user_info->user_login : '' );
$username = ( $user_info ? $user_info->display_name : '' );
if ( $postid ) {
    // Prepare variables for dashboard, including force_refresh_stats
    $combined_commission = wcusage_commission_message( $postid );
    $current_commission_message = get_post_meta( $postid, 'wcu_commission_message', true );
    $wcusage_field_page_load = wcusage_get_setting_value( 'wcusage_field_page_load', '0' );
    $wcusage_field_load_ajax = wcusage_get_setting_value( 'wcusage_field_load_ajax', 1 );
    $wcusage_field_load_ajax_per_page = wcusage_get_setting_value( 'wcusage_field_load_ajax_per_page', 1 );
    if ( !$wcusage_field_load_ajax ) {
        $wcusage_field_load_ajax_per_page = 0;
    }
    $c = new WC_Coupon($postid);
    $the_coupon_usage = $c->get_usage_count();
} else {
    $postid = 0;
    $the_coupon_usage = 0;
}
if ( !$wcusage_field_load_ajax ) {
    $wcusage_page_load = wcusage_get_setting_value( 'wcusage_field_page_load', '0' );
    if ( $the_coupon_usage > 5000 ) {
        $wcusage_page_load = 1;
    }
} else {
    $wcusage_page_load = "0";
}
$is_mla_parent = '';
if ( $postid ) {
    // Check if user is a parent affiliate (for MLA)
    if ( function_exists( 'wcusage_network_check_sub_affiliate' ) ) {
        $is_mla_parent = wcusage_network_check_sub_affiliate( $current_user_id, get_post_meta( $postid, 'wcu_select_coupon_user', true ) );
    }
    // If GET set and not user's coupon, or not MLA parent, or not admin, show error message
    $couponinfo = wcusage_get_coupon_info_by_id( $postid );
    $couponuser = $couponinfo[1];
    // Check if user is parent affiliate
    if ( function_exists( 'wcusage_network_check_sub_affiliate' ) ) {
        $is_mla_parent = wcusage_network_check_sub_affiliate( $current_user_id, $couponuser );
        if ( $is_mla_parent ) {
            echo "<style>#tab-page-payouts, #tab-page-settings { display: none; }</style>";
        }
    }
    // If not user's coupon, or not MLA parent, or not admin, redirect away.
    //
    // This MUST fail closed. $postid comes straight from ?couponid= with no ownership
    // constraint, and the tab content below is rendered directly from it. Statistics,
    // Latest Orders, Monthly Summary and Payouts each re-check ownership themselves,
    // but Referral URL, Bonuses, Rates and Creatives do not - so falling through here
    // exposes another affiliate's click history, rewards log and negotiated per-product
    // commission rates to any visitor, including logged-out ones.
    if ( $preview_user_id != get_post_meta( $postid, 'wcu_select_coupon_user', true ) && !$is_mla_parent && !wcusage_check_admin_access() && !$is_admin_preview ) {
        // Prefer the registration page, so a non-affiliate is pushed towards signing up.
        $registration_page = ( isset( $options['wcusage_registration_page'] ) ? $options['wcusage_registration_page'] : '' );
        $redirect_url = ( $registration_page ? get_permalink( $registration_page ) : '' );
        // No registration page configured - a supported setup, since the portal can
        // register affiliates inline (see wcusage_affiliate_portal_redirect_registration()) -
        // or the configured page has since been deleted. Fall back to the portal root:
        // without ?couponid= it only ever loads the viewer's own coupons, so it cannot loop.
        if ( !$redirect_url ) {
            $wcusage_portal_slug = wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' );
            $redirect_url = home_url( '/' . $wcusage_portal_slug . '/' );
        }
        wp_safe_redirect( $redirect_url );
        exit;
    }
}
// Enqueue necessary styles and scripts
if ( !wp_script_is( 'woo-coupon-usage', 'enqueued' ) ) {
    if ( wp_script_is( 'woo-coupon-usage', 'registered' ) ) {
        wp_enqueue_script( 'woo-coupon-usage' );
    } else {
        wp_enqueue_script(
            'woo-coupon-usage',
            WCUSAGE_UNIQUE_PLUGIN_URL . 'js/woo-coupon-usage.js',
            array('jquery'),
            WCUSAGE_VERSION,
            false
        );
    }
}
wp_enqueue_script(
    'wcusage-portal',
    WCUSAGE_UNIQUE_PLUGIN_URL . 'js/portal.js',
    array('jquery', 'woo-coupon-usage'),
    filemtime( WCUSAGE_UNIQUE_PLUGIN_PATH . 'js/portal.js' ),
    false
);
wp_localize_script( 'wcusage-portal', 'wcusage_portal_vars', array(
    'copy_coupon_enabled' => ( wcusage_get_setting_value( 'wcusage_field_header_copy_coupon', '1' ) ? 1 : 0 ),
    'click_to_copy_text'  => __( 'Click to copy', 'woo-coupon-usage' ),
    'copied_text'         => __( 'Copied!', 'woo-coupon-usage' ),
) );
wp_enqueue_style(
    'wcusage-portal-font-awesome',
    WCUSAGE_UNIQUE_PLUGIN_URL . 'fonts/font-awesome/css/all.min.css',
    array(),
    '5.15.3'
);
wp_enqueue_style(
    'wcusage-portal-css',
    WCUSAGE_UNIQUE_PLUGIN_URL . 'inc/portal/style.css',
    array(),
    filemtime( WCUSAGE_UNIQUE_PLUGIN_PATH . 'inc/portal/style.css' )
);
if ( $wcusage_portal_themed ) {
    // Load the dashboard stylesheet first, so the theme is printed after it.
    if ( function_exists( 'wcusage_enqueue_frontend_style' ) ) {
        wcusage_enqueue_frontend_style();
    }
    $wcusage_portal_theme_path = plugin_dir_path( __FILE__ ) . 'portal-themes/';
    $wcusage_portal_theme_url = WCUSAGE_UNIQUE_PLUGIN_URL . 'inc/portal/portal-themes/';
    $wcusage_portal_theme_ver = function ( $file ) use($wcusage_portal_theme_path) {
        return ( file_exists( $wcusage_portal_theme_path . $file ) ? filemtime( $wcusage_portal_theme_path . $file ) : WCUSAGE_VERSION );
    };
    wp_enqueue_style(
        'wcusage-portal-theme-base',
        $wcusage_portal_theme_url . 'base.css',
        array('wcusage-portal-css'),
        $wcusage_portal_theme_ver( 'base.css' )
    );
    wp_enqueue_style(
        'wcusage-portal-theme-' . $wcusage_portal_theme,
        $wcusage_portal_theme_url . $wcusage_portal_theme . '.css',
        array('wcusage-portal-theme-base'),
        $wcusage_portal_theme_ver( $wcusage_portal_theme . '.css' )
    );
    wp_enqueue_script(
        'wcusage-portal-theme',
        $wcusage_portal_theme_url . 'theme.js',
        array('jquery'),
        $wcusage_portal_theme_ver( 'theme.js' ),
        true
    );
    // theme.js finds each table's Status column by its heading, in the site's language,
    // and maps each translated status name back to its slug to pick the badge colour.
    $wcusage_portal_status_names = array(
        'paid'      => __( 'Paid', 'woo-coupon-usage' ),
        'cancelled' => __( 'Cancelled', 'woo-coupon-usage' ),
        'pending'   => __( 'Pending', 'woo-coupon-usage' ),
        'created'   => __( 'Created', 'woo-coupon-usage' ),
    );
    if ( function_exists( 'wc_get_order_statuses' ) ) {
        foreach ( wc_get_order_statuses() as $wcusage_status_slug => $wcusage_status_name ) {
            $wcusage_portal_status_names[preg_replace( '/^wc-/', '', $wcusage_status_slug )] = $wcusage_status_name;
        }
    }
    $wcusage_portal_status_map = array();
    foreach ( $wcusage_portal_status_names as $wcusage_status_slug => $wcusage_status_name ) {
        $wcusage_status_name = trim( wp_strip_all_tags( (string) $wcusage_status_name ) );
        $wcusage_status_name = ( function_exists( 'mb_strtolower' ) ? mb_strtolower( $wcusage_status_name ) : strtolower( $wcusage_status_name ) );
        if ( '' !== $wcusage_status_name ) {
            $wcusage_portal_status_map[$wcusage_status_name] = $wcusage_status_slug;
        }
    }
    wp_localize_script( 'wcusage-portal-theme', 'wcusagePortalTheme', array(
        'statusLabel' => __( 'Status', 'woo-coupon-usage' ),
        'statusNames' => $wcusage_portal_status_map,
    ) );
}
do_action( 'wcusage_hook_custom_styles' );
// Enqueue custom scripts and styles for the registration form
wp_enqueue_script(
    'wcusage-register-ajax',
    WCUSAGE_UNIQUE_PLUGIN_URL . 'js/register-ajax.js',
    array('jquery'),
    filemtime( WCUSAGE_UNIQUE_PLUGIN_PATH . 'js/register-ajax.js' ),
    true
);
wp_localize_script( 'wcusage-register-ajax', 'wcusage_ajax_object', array(
    'ajax_url' => wcusage_ajax_url(),
    'nonce'    => wp_create_nonce( 'wcusage_verify_submit_registration_form1' ),
) );
// Enqueue custom settings script
wp_enqueue_script(
    'wcusage-tab-settings',
    WCUSAGE_UNIQUE_PLUGIN_URL . 'js/tab-settings.js',
    array('jquery'),
    '1.0.3',
    true
);
// Enqueue custom settings styles
wp_enqueue_style(
    'wcusage-tab-settings',
    WCUSAGE_UNIQUE_PLUGIN_URL . 'css/tab-settings.css',
    array(),
    '1.0.3'
);
// Localize custom settingsscript with necessary data
wp_localize_script( 'wcusage-tab-settings', 'wcusage_ajax', array(
    'ajax_url'      => wcusage_ajax_url(),
    'saving_text'   => __( 'Saving...', 'woo-coupon-usage' ),
    'save_text'     => __( 'Save changes', 'woo-coupon-usage' ),
    'required_text' => __( '%s is required.', 'woo-coupon-usage' ),
) );
/*** REFRESH STATS? ***/
$force_refresh_stats = wcusage_check_if_refresh_needed( $postid );
// Check if force refresh needed
if ( $force_refresh_stats ) {
    ?>
    <?php 
    if ( $wcusage_field_load_ajax ) {
        ?>
    <script>
    // Printed in <head>, before wp_head() loads jQuery, so wait for the page.
    document.addEventListener('DOMContentLoaded', function() {
    jQuery('#tab-page-monthly, #tab-page-orders').css("opacity", "0.5");
    jQuery('#tab-page-monthly, #tab-page-orders').css("pointer-events", "none");
    });
    </script>
    <?php 
    }
    ?>
    <?php 
}
// Check if batch refresh enabled
$wcusage_field_enable_coupon_all_stats_batch = wcusage_get_setting_value( 'wcusage_field_enable_coupon_all_stats_batch', '1' );
// Get tab colors
$tab_color = wcusage_get_setting_value( 'wcusage_field_color_tab', '#2c3e50' );
$tab_font_color = wcusage_get_setting_value( 'wcusage_field_color_tab_font', 'white' );
$tab_hover_color = wcusage_get_setting_value( 'wcusage_field_color_tab_hover', '#34495e' );
$tab_hover_font_color = wcusage_get_setting_value( 'wcusage_field_color_tab_hover_font', 'white' );
// Get portal title and footer text
$wcusage_portal_title = wcusage_get_setting_value( 'wcusage_portal_title', __( 'Affiliate Portal', 'woo-coupon-usage' ) );
$wcusage_portal_meta_description = apply_filters( 'wcusage_portal_meta_description', __( 'Access your affiliate portal to view your referral statistics, commission, payouts, and affiliate resources.', 'woo-coupon-usage' ), $wcusage_portal_title );
$wcusage_portal_meta_description = wp_strip_all_tags( htmlspecialchars_decode( $wcusage_portal_meta_description ) );
$wcusage_portal_url = home_url( '/' . wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' ) . '/' );
$portal_footer_text = wcusage_get_setting_value( 'wcusage_portal_footer_text', '' );
// Convert to html entities
$portal_footer_text = htmlspecialchars_decode( $portal_footer_text );
// A suspended affiliate gets the portal shell with the suspension notice in it:
// no coupon tabs, no statistics, no registration form. Reusing the "no coupons"
// branch keeps the sidebar collapsed and the header/profile menu intact.
if ( $wcusage_portal_suspended ) {
    $user_no_coupons = 1;
    $postid = 0;
    $coupons = array();
    $coupons_total = array();
    $other_view = 0;
    $user_info = get_userdata( $current_user_id );
    $userlogin = ( $user_info ? $user_info->user_login : '' );
    $username = ( $user_info ? $user_info->display_name : '' );
}
// Show login and registration forms
$register_loggedin = wcusage_get_setting_value( 'wcusage_field_registration_enable_register_loggedin', '1' );
$wcusage_portal_login_enabled = wcusage_get_setting_value( 'wcusage_field_loginform', '1' );
$wcusage_portal_registration_enabled = wcusage_get_setting_value( 'wcusage_field_enable_portal_registration', '1' );
$wcusage_portal_pre_head = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="<?php 
echo esc_attr( get_locale() );
?>">
<?php 
do_action( 'wcusage_portal_hook_before_head' );
?>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php 
// First in <head>, where browsers used to place it, so it overrides the same
// stylesheets it always has. Already-escaped markup from the plugin's own output.
echo $wcusage_portal_pre_head;
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
?>
    <title><?php 
echo esc_html( $wcusage_portal_title );
?></title>
    <meta name="description" content="<?php 
echo esc_attr( $wcusage_portal_meta_description );
?>">
    <meta property="og:title" content="<?php 
echo esc_attr( $wcusage_portal_title );
?>">
    <meta property="og:description" content="<?php 
echo esc_attr( $wcusage_portal_meta_description );
?>">
    <meta property="og:type" content="website">
    <meta property="og:url" content="<?php 
echo esc_url( $wcusage_portal_url );
?>">
    <meta name="twitter:card" content="summary">
    <meta name="twitter:title" content="<?php 
echo esc_attr( $wcusage_portal_title );
?>">
    <meta name="twitter:description" content="<?php 
echo esc_attr( $wcusage_portal_meta_description );
?>">

    <?php 
// Apply selected primary font to the portal via CSS variable
$wcusage_portal_font_family = wcusage_get_setting_value( 'wcusage_portal_font_family', '' );
if ( !empty( $wcusage_portal_font_family ) ) {
    // Allow only safe characters for CSS font-family lists
    $safe_font_family = preg_replace( '/[^a-zA-Z0-9\\s,\\-"\']/', '', $wcusage_portal_font_family );
    // Remove "quot" text
    $safe_font_family = str_replace( array("'", '"', 'quot'), '', $safe_font_family );
    if ( !empty( $safe_font_family ) ) {
        // html:root outranks the :root default in style.css, which wp_head() prints after this.
        echo '<style id="wcusage-portal-font">html:root{--primary-font: ' . esc_html( $safe_font_family ) . ';}</style>';
    }
}
// Themes read the dashboard colour settings from CSS variables, instead of the
// inline styles and hover scripts the classic theme puts on each tab.
if ( $wcusage_portal_themed ) {
    $wcusage_portal_theme_colors = array(
        '--wcu-tab'               => array('wcusage_field_color_tab', '#2c3e50'),
        '--wcu-tab-font'          => array('wcusage_field_color_tab_font', 'white'),
        '--wcu-tab-active'        => array('wcusage_field_color_tab_hover', '#34495e'),
        '--wcu-tab-active-font'   => array('wcusage_field_color_tab_hover_font', 'white'),
        '--wcu-table'             => array('wcusage_field_color_table', '#f4f4f4'),
        '--wcu-table-font'        => array('wcusage_field_color_table_font', '#0a0a0a'),
        '--wcu-button'            => array('wcusage_field_color_button', '#005d75'),
        '--wcu-button-font'       => array('wcusage_field_color_button_font', '#ffffff'),
        '--wcu-button-hover'      => array('wcusage_field_color_button_hover', '#1b3e47'),
        '--wcu-button-hover-font' => array('wcusage_field_color_button_font_hover', '#ffffff'),
        '--wcu-stats-icon'        => array('wcusage_field_color_stats_icon', '#bebebe'),
    );
    $wcusage_portal_theme_css = '';
    foreach ( $wcusage_portal_theme_colors as $wcusage_var => $wcusage_setting ) {
        $wcusage_value = trim( (string) wcusage_get_setting_value( $wcusage_setting[0], $wcusage_setting[1] ) );
        // Colour pickers store hex, but older saves can hold a colour name.
        if ( !preg_match( '/^(#[0-9a-fA-F]{3,8}|[a-zA-Z]+)$/', $wcusage_value ) ) {
            $wcusage_value = $wcusage_setting[1];
        }
        // The stats icon colour defaults to a pale grey chosen for the classic boxes.
        // Until it is changed, themes tint the icons with the button colour instead.
        if ( '--wcu-stats-icon' === $wcusage_var && '#bebebe' === strtolower( $wcusage_value ) ) {
            $wcusage_value = 'var(--wcu-button)';
        }
        $wcusage_portal_theme_css .= $wcusage_var . ':' . $wcusage_value . ';';
    }
    echo '<style id="wcusage-portal-theme-vars">:root{' . esc_html( $wcusage_portal_theme_css ) . '}</style>';
}
// Unenqueue any stylesheets from the site's theme before wp_head() prints them.
//
// Themes enqueue their stylesheets on "wp_enqueue_scripts", which only fires
// inside wp_head() - so going through the queue here, before it, missed them and
// the theme's CSS reached the portal on most sites: its fonts, colours and its
// rules for the page itself (body overflow and the like) distorted the layout and
// could stop it scrolling. It now also runs just before the styles are printed.
wcusage_portal_dequeue_theme_styles();
add_action( 'wp_print_styles', 'wcusage_portal_dequeue_theme_styles', 1 );
?>
    <?php 
wp_head();
// Include necessary WordPress head scripts
?>
</head>
<?php 
do_action( 'wcusage_portal_hook_before_body' );
?>
<body class="wcu-portal-theme-<?php 
echo esc_attr( $wcusage_portal_theme );
echo ( $wcusage_portal_themed ? ' wcu-portal-themed' : '' );
?>">
    <div class="affiliate-portal-container">
        <!-- Left Sidebar with Tabs -->
        <div class="sidebar<?php 
echo ( !$current_user_id || $user_no_coupons ? ' logged-out' : '' );
?>" style="background: <?php 
echo esc_attr( $tab_color );
?>;">
            <div class="sidebar-logo">
                <?php 
$portal_slug = wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' );
$portal_logo = wcusage_get_setting_value( 'wcusage_portal_logo', '' );
$portal_logo = apply_filters( 'wcusage_hook_portal_logo', $portal_logo );
if ( $portal_logo ) {
    echo '<a href="' . esc_url( home_url( $portal_slug ) ) . '">';
    echo '<img src="' . esc_url( $portal_logo ) . '" alt="Portal Logo">';
    echo '</a>';
}
?>
                <h2 style="color: <?php 
echo esc_attr( $tab_font_color );
?>; font-size: 18px; font-weight: bold; margin-top: 10px; margin-bottom: 10px; text-align: center;">
                    <?php 
echo esc_html( $wcusage_portal_title );
?>
                </h2>
            </div>
            <div class="portal-tabs">
                <?php 
wcusage_portal_tabs(
    $postid,
    $coupon_code,
    $wcusage_page_load,
    $is_mla_parent,
    $force_refresh_stats
);
?>
            </div>
            <?php 
do_action( 'wcusage_portal_hook_sidebar_bottom' );
?>

            <div class="wcu-mobile-menu-close-wrap">
                <button type="button" class="wcu-mobile-menu-close">
                    <?php 
echo esc_html__( 'Close Menu', 'woo-coupon-usage' );
?>
                </button>
            </div>
        </div>

        <!-- Right Content Area -->
        <div class="content">
            <?php 
if ( !$current_user_id ) {
    ?>
                <!-- Logged-out User: Login and Registration Forms -->
                <div class="content-header">
                    <i class="fas fa-bars hamburger-menu"></i>
                    <div class="welcome-header">
                        <h1 style="font-size: 24px; margin: 0; color: #2c3e50; font-weight: bold;">
                            <?php 
    echo esc_html( $wcusage_portal_title );
    ?>
                        </h1>
                    </div>
                    <?php 
    $wcusage_portal_dark_mode = wcusage_get_setting_value( 'wcusage_portal_dark_mode', '1' );
    if ( $wcusage_portal_dark_mode ) {
        ?>
                    <i class="fas fa-sun dark-mode-toggle" id="dark-mode-toggle" title="Toggle Dark Mode"></i>
                    <?php 
    }
    ?>
                </div>
                <?php 
    do_action( 'wcusage_portal_hook_after_header' );
    ?>
                <?php 
    $wcusage_field_registration_enable = wcusage_get_setting_value( 'wcusage_field_registration_enable', '1' );
    $wcusage_field_registration_enable_logout = wcusage_get_setting_value( 'wcusage_field_registration_enable_logout', '1' );
    $wcusage_field_registration_enable_login = wcusage_get_setting_value( 'wcusage_field_registration_enable_login', '1' );
    $wcusage_should_show_registration = $wcusage_portal_registration_enabled && $wcusage_field_registration_enable && $wcusage_field_registration_enable_logout && $wcusage_field_registration_enable_login;
    if ( $wcusage_portal_login_enabled || $wcusage_should_show_registration ) {
        ?>
                <div class="login-registration-container">
                    <?php 
        if ( $wcusage_portal_login_enabled ) {
            ?>
                    <div class="login-form">
                        <h2 class="wcusage-login-form-title"><?php 
            esc_html_e( 'Login', 'woo-coupon-usage' );
            ?></h2>
                        <?php 
            if ( function_exists( 'wc_print_notices' ) ) {
                woocommerce_output_all_notices();
            }
            if ( function_exists( 'woocommerce_login_form' ) ) {
                // Redirect back to the affiliate portal after login instead of the
                // default WooCommerce My Account page.
                $wcusage_portal_slug = wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' );
                woocommerce_login_form( array(
                    'redirect' => home_url( '/' . $wcusage_portal_slug . '/' ),
                ) );
            }
            ?>
                        <?php 
            do_action( 'wcusage_portal_hook_after_login_form' );
            ?>
                    </div>
                    <?php 
        }
        ?>
                    <?php 
        if ( $wcusage_should_show_registration ) {
            ?>
                    <div class="registration-form">
                        <?php 
            // Display couponaffiliates-register shortcode
            echo do_shortcode( '[couponaffiliates-register]' );
            ?>
                        <?php 
            do_action( 'wcusage_portal_hook_after_registration_form' );
            ?>
                    </div>
                    <?php 
        }
        ?>
                </div>
                <?php 
    } else {
        ?>
                    <p><?php 
        esc_html_e( 'You do not have permission to access the affiliate portal.', 'woo-coupon-usage' );
        ?></p>
                <?php 
    }
    ?>
                <?php 
    if ( $portal_footer_text ) {
        ?>
                <div class="content-footer">
                    <p><?php 
        echo wp_kses_post( $portal_footer_text );
        ?></p>
                </div>
                <?php 
    }
    ?>
            <?php 
} elseif ( $user_no_coupons ) {
    ?>
                <!-- Logged-out User: Login and Registration Forms -->
                <div class="content-header">
                    <i class="fas fa-bars hamburger-menu"></i>
                    <div class="welcome-header">
                        <h1 style="font-size: 24px; margin: 0; color: #2c3e50; font-weight: bold;">
                            <?php 
    echo esc_html( $wcusage_portal_title );
    ?>
                        </h1>
                    </div>
                    <?php 
    $wcusage_portal_dark_mode = wcusage_get_setting_value( 'wcusage_portal_dark_mode', '1' );
    if ( $wcusage_portal_dark_mode ) {
        ?>
                    <i class="fas fa-sun dark-mode-toggle" id="dark-mode-toggle" title="Toggle Dark Mode"></i>
                    <?php 
    }
    ?>
                    <div class="profile-dropdown">
                        <?php 
    $wcusage_field_show_username = wcusage_get_setting_value( 'wcusage_field_show_username', '1' );
    if ( is_user_logged_in() ) {
        $user_email = $user_info->user_email;
        $avatar_url = get_avatar_url( $user_email, array(
            'size' => 40,
        ) );
        ?>
                            <?php 
        if ( $wcusage_field_show_username ) {
            ?>
                            <div class="profile-trigger">
                                <span class="username-in-header"><?php 
            if ( $other_view && $username ) {
                esc_html_e( 'Viewing as', 'woo-coupon-usage' );
                ?>: <?php 
            }
            echo esc_html( $username );
            ?></span><img src="<?php 
            echo esc_url( $avatar_url );
            ?>" alt="<?php 
            echo esc_attr( $username );
            ?>" class="profile-image">
                                <i class="fas fa-caret-down dropdown-arrow"></i>
                            </div>
                            <?php 
        }
        ?>
                            <div class="dropdown-content">
                                <?php 
        $currentuserid = get_current_user_id();
        if ( $currentuserid == $couponuser ) {
            echo '<a href="javascript:void(0);" onclick="wcusage_portal_open_tab(event, \'tab-page-settings\', \'wcu6\', \'' . esc_js( $postid ) . '\', ' . wcusage_js_string_attr( $coupon_code ) . ', \'' . esc_js( $force_refresh_stats ) . '\');">' . esc_html__( 'Settings', 'woo-coupon-usage' ) . '</a>';
        }
        $wcusage_field_show_logout_link = wcusage_get_setting_value( 'wcusage_field_show_logout_link', '1' );
        if ( $wcusage_field_show_logout_link ) {
            $logoutredirectpage = get_page_link( wcusage_get_coupon_shortcode_page_id() );
            $wcusage_field_portal_enable = wcusage_get_setting_value( 'wcusage_field_portal_enable', '0' );
            $portal_slug = wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' );
            if ( $wcusage_field_portal_enable && $portal_slug ) {
                $logoutredirectpage = home_url( $portal_slug );
            }
            echo '<a href="' . esc_url( wp_logout_url( $logoutredirectpage ) ) . '">' . esc_html__( 'Logout', 'woo-coupon-usage' ) . '</a>';
        }
        ?>
                            </div>
                            <?php 
    }
    ?>
                    </div>
                    <?php 
    do_action( 'wcusage_portal_hook_after_profile_dropdown' );
    ?>
                </div>
                <?php 
    do_action( 'wcusage_portal_hook_after_header' );
    ?>
                <div class="login-registration-container">
                    <div class="registration-form">
                        <?php 
    if ( $wcusage_portal_suspended ) {
        echo wp_kses_post( wcusage_get_suspended_dashboard_notice() );
    } else {
        $wcusage_field_registration_enable = wcusage_get_setting_value( 'wcusage_field_registration_enable', '1' );
        if ( $wcusage_field_registration_enable ) {
            if ( $register_loggedin && is_user_logged_in() ) {
                echo do_shortcode( '[couponaffiliates-register]' );
                do_action( 'wcusage_portal_hook_after_registration_form' );
            } else {
                echo '<p>' . esc_html__( 'No affiliate coupons are assigned to your account.', 'woo-coupon-usage' ) . '</p>';
            }
            if ( !is_user_logged_in() ) {
                $wcusage_field_registration_enable_logout = wcusage_get_setting_value( 'wcusage_field_registration_enable_logout', '1' );
                $wcusage_field_registration_enable_login = wcusage_get_setting_value( 'wcusage_field_registration_enable_login', '1' );
                if ( $wcusage_field_registration_enable_logout && $wcusage_field_registration_enable_login ) {
                    echo do_shortcode( '[couponaffiliates-register]' );
                    do_action( 'wcusage_portal_hook_after_registration_form' );
                }
            }
        } else {
            echo '<p>' . esc_html__( 'No affiliate coupons are assigned to your account.', 'woo-coupon-usage' ) . '</p>';
        }
    }
    // End of the non-suspended branch.
    ?>
                    </div>
                </div>
                <?php 
    if ( $portal_footer_text ) {
        ?>
                <div class="content-footer">
                    <p><?php 
        echo wp_kses_post( $portal_footer_text );
        ?></p>
                </div>
                <?php 
    }
    ?>
            <?php 
} else {
    ?>
                <div class="content-header">
                    <i class="fas fa-bars hamburger-menu"></i>
                    <div class="welcome-header">
                        <?php 
    if ( $coupons_total && count( $coupons_total ) > 0 || isset( $_GET['couponid'] ) ) {
        // If multiple coupons, show dropdown with current coupon selected
        if ( $coupons_total && count( $coupons_total ) > 1 && !isset( $_GET['couponid'] ) ) {
            if ( isset( $_GET['couponid'] ) ) {
                $wcusage_before_title = wcusage_get_setting_value( 'wcusage_before_title', '' );
                $wcusage_before_title = "<span class='wcu-coupon-title-prefix'>" . esc_html( $wcusage_before_title ) . "</span>";
                if ( $wcusage_before_title ) {
                    echo wp_kses_post( $wcusage_before_title );
                }
                // Dropdown with all coupons, clicking one opens that coupon's dashboard, icon to right
                echo '<select id="wcu-coupon-select" style="margin-left: 0px; font-size: 24px; width: 250px;
                                    border: 0; background: #f0f0f0; color: #2c3e50; cursor: pointer;">';
                foreach ( $coupons as $coupon ) {
                    $coupon_id = $coupon->ID;
                    $coupon_title = $coupon->post_title;
                    $selected = ( $coupon_title == $coupon_code ? 'selected' : '' );
                    echo '<option value="' . esc_attr( $coupon_title ) . '" ' . esc_attr( $selected ) . '>' . esc_html( $coupon_title ) . '</option>';
                }
                echo '</select>';
                // Open selected coupon dashboard
                $wcusage_portal_slug = wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' );
                ?>
                                    <script>
                                    jQuery(document).ready(function() {
                                        jQuery('#wcu-coupon-select').on('change', function() {
                                            var couponid = jQuery(this).val();
                                            var current_page_url = '<?php 
                echo esc_js( $wcusage_portal_slug );
                ?>';
                                            window.location.href = '<?php 
                echo esc_url( home_url() );
                ?>/' + current_page_url + '?couponid=' + couponid;
                                        });
                                    });
                                    </script>

                                    <?php 
                // Hidden input field with title
                echo '<input type="hidden" id="wcu-coupon-title" value="' . esc_attr( $coupon_code ) . '">';
            } else {
                ?>

                                <style>
                                .portal-tabs .portal-tablink {
                                    display: none;
                                }
                                .portal-tabs #tab-page-back {
                                    opacity: 1;
                                    pointer-events: auto;
                                    display: block !important;
                                }
                                </style>
                                
                                <?php 
            }
        } else {
            // Coupon Dashboard Title
            $dashboard_title = get_the_title( $postid );
            // Hidden input field with title
            echo '<input type="hidden" id="wcu-coupon-title" value="' . esc_attr( $dashboard_title ) . '">';
            // Filter to customize title
            $dashboard_title = apply_filters( 'wcusage_hook_dashboard_title', $dashboard_title, $postid );
            echo '<i class="fas fa-tag" style="font-size: 0.8em;"></i> ';
            $dashboard_title = "<span class='wcu-coupon-title'>" . $dashboard_title . "</span>";
            $wcusage_before_title = wcusage_get_setting_value( 'wcusage_before_title', '' );
            $wcusage_before_title = "<span class='wcu-coupon-title-prefix'>" . $wcusage_before_title . "</span>";
            if ( $wcusage_before_title ) {
                $dashboard_title = $wcusage_before_title . " " . $dashboard_title;
            }
            echo wp_kses_post( $dashboard_title );
            // Coupon switcher: show the coupons belonging to the owner of the
            // coupon being viewed (not necessarily the logged-in user), so that
            // admins or parent affiliates viewing another user's dashboard get
            // that user's coupons. For an affiliate viewing their own dashboard
            // the owner is themselves, so this is unchanged.
            $wcusage_field_header_coupon_switcher = wcusage_get_setting_value( 'wcusage_field_header_coupon_switcher', '1' );
            $switcher_user_id = ( $wcusage_field_header_coupon_switcher && $postid ? get_post_meta( $postid, 'wcu_select_coupon_user', true ) : 0 );
            $switcher_coupons = array();
            if ( $switcher_user_id ) {
                $switcher_coupons = get_posts( array(
                    'post_type'   => 'shop_coupon',
                    'meta_key'    => 'wcu_select_coupon_user',
                    'meta_value'  => $switcher_user_id,
                    'numberposts' => -1,
                    'orderby'     => 'title',
                    'order'       => 'ASC',
                ) );
            }
            if ( is_array( $switcher_coupons ) && count( $switcher_coupons ) > 1 ) {
                $wcusage_portal_slug = wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' );
                $portal_base_url = home_url( '/' . $wcusage_portal_slug . '/' );
                ?>
                                    <span class="wcu-coupon-switcher">
                                        <button type="button" class="wcu-coupon-switcher-toggle" aria-haspopup="true" aria-expanded="false" aria-label="<?php 
                echo esc_attr__( 'Switch coupon', 'woo-coupon-usage' );
                ?>" title="<?php 
                echo esc_attr__( 'Switch coupon', 'woo-coupon-usage' );
                ?>">
                                            <i class="fas fa-chevron-down"></i>
                                        </button>
                                        <div class="wcu-coupon-switcher-menu" role="menu">
                                            <?php 
                foreach ( $switcher_coupons as $coupon ) {
                    $switch_title = $coupon->post_title;
                    // Skip the coupon currently being viewed. Compared by ID, since
                    // a coupon sharing its code with this one is still a different
                    // coupon and has to stay listed.
                    if ( (int) $coupon->ID === (int) $postid ) {
                        continue;
                    }
                    // Only the ID identifies a coupon whose code is shared.
                    $switch_id = ( wcusage_coupon_code_is_ambiguous( $coupon->ID ) ? $switch_title . '-' . $coupon->ID : $switch_title );
                    $switch_url = add_query_arg( 'couponid', $switch_id, $portal_base_url );
                    ?>
                                                <a href="<?php 
                    echo esc_url( $switch_url );
                    ?>" class="wcu-coupon-switcher-item" role="menuitem">
                                                    <i class="fas fa-tag"></i> <?php 
                    echo esc_html( $switch_title );
                    ?>
                                                </a>
                                                <?php 
                }
                ?>
                                        </div>
                                    </span>
                                    <?php 
            }
        }
    }
    ?>
                    </div>
                    <?php 
    do_action( 'wcusage_portal_hook_before_header_buttons' );
    ?>
                    <?php 
    $wcusage_portal_dark_mode = wcusage_get_setting_value( 'wcusage_portal_dark_mode', '1' );
    if ( $wcusage_portal_dark_mode ) {
        ?>
                    <i class="fas fa-sun dark-mode-toggle" id="dark-mode-toggle" title="Toggle Dark Mode"></i>
                    <?php 
    }
    ?>
                    <div class="profile-dropdown">
                        <?php 
    $wcusage_field_show_username = wcusage_get_setting_value( 'wcusage_field_show_username', '1' );
    if ( is_user_logged_in() && $wcusage_field_show_username ) {
        if ( !$user_info ) {
            $user_info = get_userdata( $current_user_id );
        }
        $user_email = $user_info->user_email;
        $avatar_url = get_avatar_url( $user_email, array(
            'size' => 40,
        ) );
        ?>
                            <div class="profile-trigger">
                                <span class="username-in-header"><?php 
        if ( $other_view && $username ) {
            esc_html_e( 'Viewing as', 'woo-coupon-usage' );
            ?>: <?php 
        }
        echo esc_html( $username );
        ?></span><img src="<?php 
        echo esc_url( $avatar_url );
        ?>" alt="<?php 
        echo esc_attr( $username );
        ?>" class="profile-image">
                                <i class="fas fa-caret-down dropdown-arrow"></i>
                            </div>
                            <div class="dropdown-content">
                                <?php 
        $currentuserid = get_current_user_id();
        if ( $currentuserid == $couponuser ) {
            echo '<a href="javascript:void(0);" onclick="wcusage_portal_open_tab(event, \'tab-page-settings\', \'wcu6\', \'' . esc_js( $postid ) . '\', ' . wcusage_js_string_attr( $coupon_code ) . ', \'' . esc_js( $force_refresh_stats ) . '\');">' . esc_html__( 'Settings', 'woo-coupon-usage' ) . '</a>';
        }
        $logoutredirectpage = get_page_link( wcusage_get_coupon_shortcode_page_id() );
        $wcusage_field_portal_enable = wcusage_get_setting_value( 'wcusage_field_portal_enable', '0' );
        $portal_slug = wcusage_get_setting_value( 'wcusage_portal_slug', 'affiliate-portal' );
        if ( $wcusage_field_portal_enable && $portal_slug ) {
            $logoutredirectpage = home_url( $portal_slug );
        }
        echo '<a href="' . esc_url( wp_logout_url( $logoutredirectpage ) ) . '">' . esc_html__( 'Logout', 'woo-coupon-usage' ) . '</a>';
        ?>
                            </div>
                            <?php 
    }
    ?>
                    </div>
                    <?php 
    do_action( 'wcusage_portal_hook_after_profile_dropdown' );
    ?>
                </div>
                <?php 
    do_action( 'wcusage_portal_hook_after_header' );
    ?>
                <div class="content-body">
                    <?php 
    // Refresh the stats via ajax in batches
    if ( $wcusage_field_load_ajax && $wcusage_field_enable_coupon_all_stats_batch && $force_refresh_stats ) {
        $force_refresh_stats = 0;
        ?>

                        <style>
                        .portal-tabs {
                            opacity: 0.5;
                            pointer-events: none;
                        }
                        </style>

                        <?php 
        do_action( 'wcusage_hook_before_dashboard', $coupon_code );
        // Custom Hook
        ?>

                        <div style="clear: both;"></div>
                        
                        <?php 
        do_action( 'wcusage_hook_update_all_stats_batch_ajax', $coupon_code, $the_coupon_usage );
        ?>

                        <?php 
    } elseif ( $coupons_total && count( $coupons_total ) > 1 && !isset( $_GET['couponid'] ) ) {
        echo do_shortcode( '[couponaffiliates-user]' );
    } else {
        wcusage_portal_tab_content(
            $postid,
            $coupon_code,
            $combined_commission,
            $wcusage_page_load,
            $force_refresh_stats,
            $is_mla_parent
        );
    }
    ?>
                </div>
                <?php 
    do_action( 'wcusage_portal_hook_after_body' );
    ?>
                <?php 
    if ( $portal_footer_text ) {
        ?>
                <div class="content-footer">
                    <p><?php 
        echo wp_kses_post( $portal_footer_text );
        ?></p>
                </div>
                <?php 
    }
    ?>
                <?php 
    do_action( 'wcusage_portal_hook_after_footer' );
    ?>
            <?php 
}
?>
        </div>
    </div>

    <script>
    function wcusage_update_complete_loading() {
        jQuery(".wcu-loading-image").hide();
        jQuery('.stuck-loading-message').hide();
        jQuery(".wcu-loading-hide").css({"visibility": "visible", "height": "auto"});
        jQuery('.wcusage-refresh-data i').removeClass('fa-spin wcusage-loading');
        jQuery(".wcusagechart").css("visibility", "visible");
        jQuery("#wcusagechartmonth path").click();
        jQuery('#generate-short-url').css('opacity', '1');
        jQuery('#generate-short-url').prop('disabled', false);
    }
    <?php 
if ( $wcusage_field_load_ajax ) {
    ?>
    jQuery(document).on({
        ajaxStart: function(){
            jQuery(".wcu-loading-image").show();
            jQuery('.wcusage-refresh-data i').addClass('fa-spin wcusage-loading');
        },
        ajaxStop: function(){
            wcusage_update_complete_loading();
        }
    });
    <?php 
} else {
    ?>
    jQuery( document ).ready(function() {
        wcusage_update_complete_loading();
    });
    <?php 
}
?>
    </script>

    <?php 
wcusage_portal_remove_theme_footer_output();
// The theme's styles are not loaded here, so neither is its footer markup.
?>
    <?php 
wp_footer();
// Include necessary WordPress footer scripts
?>
</body>
</html>

<?php 
// Define tab generation function
function wcusage_portal_tabs(
    $postid,
    $coupon_code,
    $wcusage_page_load,
    $is_mla_parent,
    $force_refresh_stats
) {
    $options = wcusage_get_options();
    $options = ( is_array( $options ) ? $options : array() );
    $custom_order = ( isset( $options['wcusage_dashboard_tabs_layout'] ) ? $options['wcusage_dashboard_tabs_layout'] : '' );
    $show_tabs_icons = wcusage_get_setting_value( 'wcusage_field_show_tabs_icons', '1' );
    // Helper: check whether the current user passes the role restriction for a built-in tab.
    // Returns true (show tab) when no roles are selected, or when the user has at least one of the selected roles.
    $wcusage_check_tab_roles = function ( $option_key ) use($options) {
        if ( empty( $options[$option_key] ) ) {
            return true;
        }
        $roles = wp_roles()->roles;
        foreach ( $roles as $key => $role ) {
            if ( isset( $options[$option_key][$key] ) && user_can( get_current_user_id(), $key ) ) {
                return true;
            }
        }
        return false;
    };
    $wcusage_field_show_statistics_tab = wcusage_get_setting_value( 'wcusage_field_show_statistics_tab', '1' );
    $wcusage_field_show_order_tab = wcusage_get_setting_value( 'wcusage_field_show_order_tab', '1' );
    $option_coupon_orders = wcusage_get_setting_value( 'wcusage_field_orders', '10' );
    $wcusage_field_urls_enable = wcusage_get_setting_value( 'wcusage_field_urls_enable', '1' );
    $wcusage_field_urls_tab_enable = wcusage_get_setting_value( 'wcusage_field_urls_tab_enable', '1' );
    $wcusage_field_creatives_enable = wcusage_get_setting_value( 'wcusage_field_creatives_enable', '1' );
    $wcusage_field_payouts_enable = wcusage_get_setting_value( 'wcusage_field_payouts_enable', '1' );
    $wcusage_field_rates_enable = wcusage_get_setting_value( 'wcusage_field_rates_enable', '0' );
    $wcusage_field_bonuses_enable = wcusage_get_setting_value( 'wcusage_field_bonuses_enable', '0' );
    $wcusage_field_bonuses_tab_enable = wcusage_get_setting_value( 'wcusage_field_bonuses_tab_enable', '1' );
    $wcusage_field_show_settings_tab_show = wcusage_get_setting_value( 'wcusage_field_show_settings_tab_show', '1' );
    $tab_color = wcusage_get_setting_value( 'wcusage_field_color_tab', '#2c3e50' );
    $tab_font_color = wcusage_get_setting_value( 'wcusage_field_color_tab_font', 'white' );
    $tab_hover_color = wcusage_get_setting_value( 'wcusage_field_color_tab_hover', '#34495e' );
    $tab_hover_font_color = wcusage_get_setting_value( 'wcusage_field_color_tab_hover_font', 'white' );
    // Themes colour the tabs from CSS variables, so they skip the inline colours and the
    // hover scripts below, which would otherwise override the theme's tab styling.
    $wcusage_portal_themed = function_exists( 'wcusage_get_portal_theme' ) && 'classic' !== wcusage_get_portal_theme();
    $tabs = [
        [
            'tab-id'          => 'tab-page-stats',
            'content-id'      => 'wcu1',
            'label'           => __( 'Statistics', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-chart-line',
            'condition'       => $wcusage_field_show_statistics_tab && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_stats' ),
            'custom_name_key' => 'wcusage_field_tab_name_stats',
        ],
        [
            'tab-id'          => 'tab-page-monthly',
            'content-id'      => 'wcu2',
            'label'           => __( 'Monthly Summary', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-calendar-alt',
            'condition'       => wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() && wcusage_get_setting_value( 'wcusage_field_show_months_table', '1' ) && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_monthly' ),
            'custom_name_key' => 'wcusage_field_tab_name_monthly',
        ],
        [
            'tab-id'          => 'tab-page-orders',
            'content-id'      => 'wcu3',
            'label'           => __( 'Referred Orders', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-shopping-cart',
            'condition'       => $wcusage_field_show_order_tab && ($option_coupon_orders > 0 || $option_coupon_orders == '') && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_orders' ),
            'custom_name_key' => 'wcusage_field_tab_name_orders',
        ],
        [
            'tab-id'          => 'tab-page-links',
            'content-id'      => 'wcu4',
            'label'           => __( 'Referral URL', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-link',
            'condition'       => $wcusage_field_urls_enable && $wcusage_field_urls_tab_enable && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_links' ),
            'custom_name_key' => 'wcusage_field_tab_name_links',
        ],
        [
            'tab-id'          => 'tab-page-creatives',
            'content-id'      => 'wcu7',
            'label'           => __( 'Creatives', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-photo-video',
            'condition'       => wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() && $wcusage_field_creatives_enable && wp_count_posts( 'wcu-creatives' )->publish > 0 && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_creatives' ),
            'custom_name_key' => 'wcusage_field_tab_name_creatives',
        ],
        [
            'tab-id'          => 'tab-page-rates',
            'content-id'      => 'wcu-rates',
            'label'           => __( 'Rates', 'woo-coupon-usage' ),
            'icon'            => 'fa-solid fa-percent',
            'condition'       => wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() && $wcusage_field_rates_enable && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_rates' ),
            'custom_name_key' => 'wcusage_field_rates_name',
        ],
        [
            'tab-id'          => 'tab-page-payouts',
            'content-id'      => 'wcu5',
            'label'           => __( 'Payouts', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-money-bill-wave',
            'condition'       => wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() && $wcusage_field_payouts_enable && (!$is_mla_parent || wcusage_check_admin_access()) && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_payouts' ),
            'custom_name_key' => 'wcusage_field_tab_name_payouts',
        ],
        [
            'tab-id'          => 'tab-page-bonuses',
            'content-id'      => 'wcubonuses',
            'label'           => __( 'Bonuses', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-gift',
            'condition'       => wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() && $wcusage_field_bonuses_enable && $wcusage_field_bonuses_tab_enable && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_bonuses' ),
            'custom_name_key' => 'wcusage_field_tab_name_bonuses',
        ],
        [
            'tab-id'          => 'tab-page-settings',
            'content-id'      => 'wcu6',
            'label'           => __( 'Settings', 'woo-coupon-usage' ),
            'icon'            => 'fas fa-cog',
            'condition'       => is_user_logged_in() && $wcusage_field_show_settings_tab_show && (!$is_mla_parent || wcusage_check_admin_access()) && $wcusage_check_tab_roles( 'wcusage_field_tab_roles_settings' ),
            'custom_name_key' => 'wcusage_field_tab_name_settings',
        ]
    ];
    // Apply custom tab names from settings (if set)
    foreach ( $tabs as &$tab ) {
        if ( !empty( $tab['custom_name_key'] ) ) {
            $custom_name = wcusage_get_setting_value( $tab['custom_name_key'], '' );
            if ( !empty( $custom_name ) ) {
                $tab['label'] = esc_html( $custom_name );
            }
        }
    }
    unset($tab);
    // Custom Tabs (Premium Only)
    if ( wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() ) {
        $tabsnumber = wcusage_get_setting_value( 'wcusage_field_custom_tabs_number', '2' );
        for ($i = 1; $i <= $tabsnumber; $i++) {
            $hide = 1;
            $thisid = 'wcusage_field_custom_tabs_roles_' . $i;
            if ( empty( $options[$thisid] ) ) {
                $hide = 0;
            } else {
                $roles = wp_roles()->roles;
                foreach ( $roles as $key => $role ) {
                    if ( isset( $options[$thisid][$key] ) && user_can( get_current_user_id(), $key ) ) {
                        $hide = 0;
                    }
                }
            }
            if ( isset( $options['wcusage_field_custom_tabs'][$i]['name'] ) ) {
                $custom_tab_name = $options['wcusage_field_custom_tabs'][$i]['name'];
                if ( !$hide && $custom_tab_name ) {
                    $legacy_icon = ( isset( $options['wcusage_field_custom_tabs'][$i]['icon'] ) ? $options['wcusage_field_custom_tabs'][$i]['icon'] : '' );
                    $custom_icon = ( isset( $options['wcusage_field_custom_tabs_icon_' . $i] ) ? $options['wcusage_field_custom_tabs_icon_' . $i] : $legacy_icon );
                    $custom_icon = trim( $custom_icon );
                    $custom_icon = preg_replace( '/[^a-zA-Z0-9\\-\\_\\s]/', '', $custom_icon );
                    if ( $custom_icon && strpos( $custom_icon, 'fa-' ) === false ) {
                        $custom_icon = 'fas fa-' . $custom_icon;
                    } elseif ( $custom_icon && strpos( $custom_icon, ' fa-' ) === false ) {
                        $custom_icon = 'fas ' . $custom_icon;
                    }
                    $legacy_external = ( isset( $options['wcusage_field_custom_tabs'][$i]['external'] ) ? $options['wcusage_field_custom_tabs'][$i]['external'] : '' );
                    $custom_external = wcusage_get_setting_value( 'wcusage_field_custom_tabs_external_' . $i, $legacy_external );
                    $legacy_external_url = ( isset( $options['wcusage_field_custom_tabs'][$i]['external_url'] ) ? $options['wcusage_field_custom_tabs'][$i]['external_url'] : '' );
                    $custom_external_url = wcusage_get_setting_value( 'wcusage_field_custom_tabs_external_url_' . $i, $legacy_external_url );
                    // If external + URL valid, mark with special content id 'external'
                    if ( $custom_external == '1' && $custom_external_url ) {
                        $tabs[] = [
                            'tab-id'       => 'tab-custom-' . $i,
                            'content-id'   => 'external',
                            'external_url' => esc_url( $custom_external_url ),
                            'label'        => $custom_tab_name,
                            'icon'         => $custom_icon,
                            'condition'    => true,
                        ];
                    } else {
                        $tabs[] = [
                            'tab-id'     => 'tab-custom-' . $i,
                            'content-id' => 'wcu0' . $i,
                            'label'      => $custom_tab_name,
                            'icon'       => $custom_icon,
                            'condition'  => true,
                        ];
                    }
                }
            }
        }
    }
    // Add Back to Site link at very bottom (always last regardless of order setting)
    $back_tab = [
        'tab-id'     => 'tab-page-back',
        'content-id' => 'wcu-back',
        'label'      => __( 'Back to site', 'woo-coupon-usage' ),
        'icon'       => 'fas fa-arrow-left',
        'condition'  => true,
    ];
    // Reorder according to custom order setting shared with dashboard
    if ( $custom_order ) {
        $order_keys = array_filter( array_map( 'trim', explode( ',', $custom_order ) ) );
        $reordered = [];
        foreach ( $order_keys as $key ) {
            foreach ( $tabs as $t ) {
                if ( $t['tab-id'] === $key ) {
                    $reordered[] = $t;
                    break;
                }
            }
        }
        // Append any tabs not captured (new ones)
        foreach ( $tabs as $t ) {
            $exists = false;
            foreach ( $reordered as $rt ) {
                if ( $rt['tab-id'] === $t['tab-id'] ) {
                    $exists = true;
                    break;
                }
            }
            if ( !$exists ) {
                $reordered[] = $t;
            }
        }
        $tabs = $reordered;
    }
    // Finally append back tab
    $tabs[] = $back_tab;
    // Filter out tabs disabled via new visibility toggles (wcusage_dashboard_tab_visible_<tab-id>)
    if ( is_array( $tabs ) ) {
        foreach ( $tabs as $idx => $t ) {
            $tid = ( isset( $t['tab-id'] ) ? $t['tab-id'] : $idx );
            $vis_opt_key = 'wcusage_dashboard_tab_visible_' . $tid;
            if ( isset( $options[$vis_opt_key] ) && (int) $options[$vis_opt_key] !== 1 ) {
                unset($tabs[$idx]);
            }
        }
    }
    // Determine first visible tab id to set active state dynamically
    $first_visible = '';
    $visible_tab_ids = array();
    foreach ( $tabs as $t ) {
        if ( $t['tab-id'] !== 'tab-page-back' && $t['condition'] ) {
            $visible_tab_ids[] = $t['tab-id'];
            if ( $first_visible === '' ) {
                $first_visible = $t['tab-id'];
            }
        }
    }
    // Decide which tab opens on initial render. Defaults to the first visible tab,
    // but when the page was reloaded by submitting a payout request we re-open the
    // Payouts tab instead of falling back to the default (Statistics) tab.
    $portal_initial_tab = $first_visible;
    if ( (isset( $_POST['submitpayout'] ) || isset( $_POST['page-payouts'] )) && in_array( 'tab-page-payouts', $visible_tab_ids, true ) ) {
        $portal_initial_tab = 'tab-page-payouts';
    }
    // Track whether we auto-clicked first tab via JS (will inject script after list rendered)
    $portal_first_tab_id = $portal_initial_tab;
    foreach ( $tabs as $tab ) {
        $wcusage_field_tracking_enable = wcusage_get_setting_value( 'wcusage_field_tracking_enable', '1' );
        $wcusage_field_payouts_enable = wcusage_get_setting_value( 'wcusage_field_payouts_enable', '1' );
        if ( $tab['tab-id'] == 'tab-page-payouts' && (!$wcusage_field_tracking_enable || !$wcusage_field_payouts_enable) ) {
            continue;
        }
        if ( $tab['tab-id'] == 'tab-page-back' ) {
            ?>
            <a href="<?php 
            echo esc_url( home_url( '/' ) );
            ?>" id="<?php 
            echo esc_attr( $tab['tab-id'] );
            ?>"
            class="portal-tablink"<?php 
            if ( $wcusage_portal_themed ) {
                ?> style="margin-top: 75px;"<?php 
            } else {
                ?> style="margin-top: 75px; background: <?php 
                echo esc_attr( $tab_color );
                ?>; color: <?php 
                echo esc_attr( $tab_font_color );
                ?>; border: none; padding: 15px 20px; text-align: left; cursor: pointer; font-size: 16px; transition: background 0.3s, color 0.3s; border-left: 4px solid transparent; outline: none;"<?php 
            }
            ?>>
                <?php 
            if ( $show_tabs_icons && $tab['icon'] ) {
                ?><i class="<?php 
                echo esc_attr( $tab['icon'] );
                ?> fa-xs"></i><?php 
            }
            ?>
                <?php 
            echo esc_html( $tab['label'] );
            ?>
            </a>
            <?php 
        } else {
            if ( $tab['condition'] ) {
                if ( isset( $tab['content-id'] ) && $tab['content-id'] === 'external' && isset( $tab['external_url'] ) ) {
                    ?>
                    <a id="<?php 
                    echo esc_attr( $tab['tab-id'] );
                    ?>" class="portal-tablink" href="<?php 
                    echo esc_url( $tab['external_url'] );
                    ?>" target="_blank" rel="noopener noreferrer"<?php 
                    if ( !$wcusage_portal_themed ) {
                        ?> style="background: <?php 
                        echo esc_attr( $tab_color );
                        ?>; color: <?php 
                        echo esc_attr( $tab_font_color );
                        ?>;"<?php 
                    }
                    ?>>
                        <?php 
                    if ( $show_tabs_icons && $tab['icon'] ) {
                        ?><i class="<?php 
                        echo esc_attr( $tab['icon'] );
                        ?> fa-xs"></i><?php 
                    }
                    ?>
                        <?php 
                    echo esc_html( $tab['label'] );
                    ?> <span class="fa-solid fa-arrow-up-right-from-square" style="font-size:10px;"></span>
                    </a>
                <?php 
                } else {
                    ?>
                    <button id="<?php 
                    echo esc_attr( $tab['tab-id'] );
                    ?>" class="portal-tablink <?php 
                    if ( $tab['tab-id'] == $portal_initial_tab ) {
                        echo 'active';
                    }
                    ?>"
                    data-content-id="<?php 
                    echo esc_attr( $tab['content-id'] );
                    ?>" onclick="wcusage_portal_open_tab(event, '<?php 
                    echo esc_attr( $tab['tab-id'] );
                    ?>', '<?php 
                    echo esc_attr( $tab['content-id'] );
                    ?>', '<?php 
                    echo esc_js( $postid );
                    ?>', <?php 
                    echo wcusage_js_string_attr( $coupon_code );
                    ?>, '<?php 
                    echo esc_js( $force_refresh_stats );
                    ?>')"<?php 
                    if ( !$wcusage_portal_themed ) {
                        ?> style="background: <?php 
                        echo esc_attr( $tab_color );
                        ?>; color: <?php 
                        echo esc_attr( $tab_font_color );
                        ?>;"<?php 
                    }
                    ?>>
                        <?php 
                    if ( $show_tabs_icons && $tab['icon'] ) {
                        ?><i class="<?php 
                        echo esc_attr( $tab['icon'] );
                        ?> fa-xs"></i><?php 
                    }
                    ?>
                        <?php 
                    echo esc_html( $tab['label'] );
                    ?>
                    </button>
                <?php 
                }
                if ( !$wcusage_portal_themed ) {
                    ?>
                <script>
                (function(){
                  var el = document.getElementById('<?php 
                    echo esc_js( $tab['tab-id'] );
                    ?>');
                  if(!el) return;
                  el.addEventListener('mouseover', function() {
                      this.style.background = '<?php 
                    echo esc_js( $tab_hover_color );
                    ?>';
                      this.style.color = '<?php 
                    echo esc_js( $tab_hover_font_color );
                    ?>';
                  });
                  el.addEventListener('mouseout', function() {
                      this.style.background = '<?php 
                    echo esc_js( $tab_color );
                    ?>';
                      this.style.color = '<?php 
                    echo esc_js( $tab_font_color );
                    ?>';
                  });
                  el.addEventListener('click', function() {
                      this.style.background = '<?php 
                    echo esc_js( $tab_hover_color );
                    ?>';
                      this.style.color = '<?php 
                    echo esc_js( $tab_hover_font_color );
                    ?>';
                      this.classList.add('active');
                  });
                })();
                </script>
                <style>
                .portal-tablink.active {
                    background: <?php 
                    echo esc_attr( $tab_hover_color );
                    ?> !important;
                    color: <?php 
                    echo esc_attr( $tab_hover_font_color );
                    ?> !important;
                }
                </style>
                <?php 
                }
            }
        }
    }
    // JS: ensure first visible tab triggers its click handler (loads content) if not statistics or if order changed
    if ( $portal_first_tab_id ) {
        echo '<script>document.addEventListener("DOMContentLoaded",function(){
        // Delay it by 100ms to ensure DOM ready
        setTimeout(function(){
            var el=document.getElementById("' . esc_js( $portal_first_tab_id ) . '");
            if(el && !el.classList.contains("portal-tab-init")){ el.classList.add("portal-tab-init"); el.click();
            }
        }, 100);
        });</script>';
    }
    do_action( 'wcusage_hook_after_normal_tabs', $wcusage_page_load );
    // Custom Hook
}

// Define tab content function
function wcusage_portal_tab_content(
    $postid,
    $coupon_code,
    $combined_commission,
    $wcusage_page_load,
    $force_refresh_stats,
    $is_mla_parent
) {
    ?>
    <div id="wcu1" class="portal-tabcontent">
        <?php 
    do_action(
        'wcusage_hook_dashboard_tab_content_statistics',
        $postid,
        $coupon_code,
        $combined_commission,
        $wcusage_page_load,
        $force_refresh_stats
    );
    ?>
    </div>
    <div id="wcu2" class="portal-tabcontent">
        <?php 
    if ( wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() ) {
        do_action(
            'wcusage_hook_dashboard_tab_content_monthly_summary',
            $postid,
            $coupon_code,
            $combined_commission,
            $wcusage_page_load,
            $force_refresh_stats
        );
    }
    ?>
    </div>
    <div id="wcu3" class="portal-tabcontent">
        <?php 
    do_action(
        'wcusage_hook_dashboard_tab_content_latest_orders',
        $postid,
        $coupon_code,
        $combined_commission,
        $wcusage_page_load
    );
    ?>
    </div>
    <div id="wcu4" class="portal-tabcontent">
        <?php 
    do_action(
        'wcusage_hook_dashboard_tab_content_referral_url_stats',
        $postid,
        $coupon_code,
        $combined_commission,
        $wcusage_page_load
    );
    ?>
    </div>
    <div id="wcu7" class="portal-tabcontent">
        <?php 
    if ( wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() ) {
        do_action(
            'wcusage_hook_dashboard_tab_content_creatives',
            $postid,
            $coupon_code,
            $combined_commission,
            $wcusage_page_load
        );
    }
    ?>
    </div>
    <div id="wcu5" class="portal-tabcontent">
        <?php 
    if ( wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() && (!$is_mla_parent || wcusage_check_admin_access()) ) {
        do_action(
            'wcusage_hook_dashboard_tab_content_payout',
            $postid,
            $coupon_code,
            $combined_commission,
            $wcusage_page_load,
            ''
        );
    }
    ?>
    </div>
    <div id="wcu-rates" class="portal-tabcontent">
        <?php 
    if ( wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() ) {
        do_action(
            'wcusage_hook_dashboard_tab_content_rates',
            $postid,
            $coupon_code,
            $wcusage_page_load
        );
    }
    ?>
    </div>
    <div id="wcubonuses" class="portal-tabcontent">
        <?php 
    if ( wcu_fs()->is__premium_only() && wcu_fs()->can_use_premium_code() && wcusage_get_setting_value( 'wcusage_field_bonuses_tab_enable', '1' ) ) {
        do_action(
            'wcusage_hook_dashboard_tab_content_bonuses',
            $postid,
            $coupon_code,
            $wcusage_page_load
        );
    }
    ?>
    </div>
    <div id="wcu6" class="portal-tabcontent">
        <?php 
    if ( is_user_logged_in() && (!$is_mla_parent || wcusage_check_admin_access()) ) {
        $couponinfo = wcusage_get_coupon_info_by_id( $postid );
        $coupon_user_id = $couponinfo[1];
        do_action(
            'wcusage_hook_dashboard_tab_content_settings',
            $postid,
            $coupon_code,
            $combined_commission,
            $wcusage_page_load,
            $coupon_user_id,
            ''
        );
    }
    ?>
    </div>
    <?php 
    do_action(
        'wcusage_hook_dashboard_tab_content_custom',
        $postid,
        $coupon_code,
        $combined_commission,
        $wcusage_page_load,
        1
    );
}
