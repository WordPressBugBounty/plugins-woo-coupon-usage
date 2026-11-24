<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Displays the statistics tab content on affiliate dashboard
 *
 * @param int $postid
 * @param string $coupon_code
 * @param int $combined_commission
 *
 * @return mixed
 *
 */
/**
 * The coupon's expiry date, as a bar under the "Coupon Info" boxes.
 *
 * Nothing for a coupon without an expiry date. The bar is amber in the last 7 days
 * and red once the coupon has expired. WooCommerce ends a coupon at the start of its
 * expiry date, which is the date shown here, as on the coupon's edit screen.
 *
 * @param int $coupon_id
 * @return string HTML
 */
if ( !function_exists( 'wcusage_dashboard_coupon_expiry_notice' ) ) {
    function wcusage_dashboard_coupon_expiry_notice(  $coupon_id  ) {
        $coupon_id = absint( $coupon_id );
        if ( !$coupon_id || !class_exists( 'WC_Coupon' ) ) {
            return '';
        }
        $coupon = new WC_Coupon($coupon_id);
        $expires = $coupon->get_date_expires();
        if ( !$expires ) {
            return '';
        }
        $now = time();
        $ends = $expires->getTimestamp();
        $date = '<strong>' . esc_html( wc_format_datetime( $expires ) ) . '</strong>';
        if ( $ends <= $now ) {
            $state = 'expired';
            /* translators: %s: the expiry date */
            $text = sprintf( esc_html__( 'This coupon expired on %s', 'woo-coupon-usage' ), $date );
            $badge = esc_html__( 'Expired', 'woo-coupon-usage' );
        } else {
            $state = ( $ends - $now <= 7 * DAY_IN_SECONDS ? 'soon' : 'active' );
            /* translators: %s: the expiry date */
            $text = sprintf( esc_html__( 'This coupon expires on %s', 'woo-coupon-usage' ), $date );
            /* translators: %s: time until the coupon expires, e.g. "5 days" */
            $badge = sprintf( esc_html__( '%s left', 'woo-coupon-usage' ), esc_html( human_time_diff( $now, $ends ) ) );
        }
        return '<div class="wcusage-coupon-expiry wcusage-coupon-expiry--' . esc_attr( $state ) . '">' . '<span class="wcusage-coupon-expiry-icon fas fa-calendar-alt" aria-hidden="true"></span>' . '<span class="wcusage-coupon-expiry-text">' . $text . '</span>' . '<span class="wcusage-coupon-expiry-badge">' . $badge . '</span>' . '</div>';
    }

}
if ( !function_exists( 'wcusage_tab_statistics' ) ) {
    function wcusage_tab_statistics(
        $postid,
        $coupon_code,
        $combined_commission,
        $force_refresh_stats = ""
    ) {
        $options = wcusage_get_options();
        $couponinfo = wcusage_get_coupon_info_by_id( $postid );
        $couponuser = $couponinfo[1];
        $currentuserid = get_current_user_id();
        $wcusage_page_load = wcusage_get_setting_value( 'wcusage_field_page_load', '' );
        $wcusage_field_load_ajax = wcusage_get_setting_value( 'wcusage_field_load_ajax', 1 );
        $discount_type_original = get_post_meta( $postid, 'discount_type', true );
        $option_text = wcusage_get_setting_value( 'wcusage_field_text', '' );
        $wcusage_show_commission = wcusage_get_setting_value( 'wcusage_field_show_commission', '' );
        $wcusage_show_tabs = wcusage_get_setting_value( 'wcusage_field_show_tabs', '1' );
        $wcusage_field_which_toggle = wcusage_get_setting_value( 'wcusage_field_which_toggle', '1' );
        $wcusage_show_graphs = wcusage_get_setting_value( 'wcusage_field_show_graphs', '1' );
        $wcusage_hide_all_time = wcusage_get_setting_value( 'wcusage_field_hide_all_time', '0' );
        $save_order_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_order_commission_meta', '1' );
        $save_coupon_all_stats_meta = wcusage_get_setting_value( 'wcusage_field_enable_coupon_all_stats_meta', '1' );
        $current_commission_message = get_post_meta( $postid, 'wcu_commission_message', true );
        $hide_commission = wcusage_coupon_disable_commission( $postid );
        $update_stats = "";
        if ( $force_refresh_stats ) {
            delete_post_meta( $postid, 'wcusage_monthly_summary_data_orders' );
            delete_post_meta( $postid, 'wcusage_monthly_cache_time_current' );
            $update_stats = wcusage_update_all_stats( $coupon_code, 1 );
        }
        $is_mla_parent = "";
        if ( function_exists( 'wcusage_network_check_sub_affiliate' ) ) {
            $is_mla_parent = wcusage_network_check_sub_affiliate( $currentuserid, $couponuser );
        }
        $thismonthorders = "";
        $pastmonthorders = "";
        $pastoldmonthorders = "";
        $sections = array(
            'section_couponinfo'        => esc_html__( 'Coupon Info', 'woo-coupon-usage' ),
            'section_commissionamounts' => esc_html__( 'Commission Earnings', 'woo-coupon-usage' ),
            'section_commissiongraphs'  => esc_html__( 'Commission Graph', 'woo-coupon-usage' ),
            'section_latestreferrals'   => esc_html__( 'Latest Referrals', 'woo-coupon-usage' ),
            'section_commissionpayouts' => esc_html__( 'Commission Payouts', 'woo-coupon-usage' ),
        );
        if ( $is_mla_parent || !$couponuser || $couponuser == $currentuserid || wcusage_check_admin_access() ) {
            $amount = get_post_meta( $postid, 'coupon_amount', true );
            $section_order = ( isset( $options['wcusage_statistics_layout'] ) ? $options['wcusage_statistics_layout'] : '' );
            if ( $section_order ) {
                $sections_order = explode( ',', $section_order );
            } else {
                $sections_order = array_keys( $sections );
            }
            ?>

          <?php 
            if ( $wcusage_hide_all_time ) {
                ?>
              <script>
                  jQuery(document).ready(function () {
                      jQuery('.wcusage-show-last-30').show();
                      jQuery('.wcusage-show-last-7').delay(1).fadeOut('fast');
                      jQuery('.wcusage-show-last-all').delay(1).fadeOut('fast');
                      jQuery('#wcusage-last-days30').css("color", "#333");
                  });
              </script>
          <?php 
            } else {
                ?>
              <script>
                  jQuery(document).ready(function () {
                      jQuery('.wcusage-show-last-all').show();
                      jQuery('.wcusage-show-last-7').delay(1).fadeOut('fast');
                      jQuery('.wcusage-show-last-30').delay(1).fadeOut('fast');
                      jQuery('.wcusage-show-last-all-30').show();
                  });
              </script>
          <?php 
            }
            ?>

          <br/>

          <?php 
            // Get statistics data
            if ( !$wcusage_field_which_toggle ) {
                $date7 = wcusage_local_date( '-7 days' );
                $date14 = wcusage_local_date( '-14 days' );
                $this7orders = wcusage_wh_getOrderbyCouponCode(
                    $coupon_code,
                    $date7,
                    wcusage_local_date(),
                    '',
                    1
                );
                $past14orders = wcusage_wh_getOrderbyCouponCode(
                    $coupon_code,
                    $date14,
                    $date7,
                    '',
                    1
                );
                $date30 = wcusage_local_date( '-30 days' );
                $date60 = wcusage_local_date( '-60 days' );
                $this30orders = wcusage_wh_getOrderbyCouponCode(
                    $coupon_code,
                    $date30,
                    wcusage_local_date(),
                    '',
                    1
                );
                $past60orders = wcusage_wh_getOrderbyCouponCode(
                    $coupon_code,
                    $date60,
                    $date30,
                    '',
                    1
                );
                // Text
                $this30text = esc_html__( "Last 30 Days", "woo-coupon-usage" );
                $this7text = esc_html__( "Last 7 Days", "woo-coupon-usage" );
            } else {
                // Current Month
                $date1month = wcusage_local_date( '', 'Y-m-01' );
                // Last Month
                $date2month = wcusage_local_date( 'first day of last month' );
                $date2monthend = wcusage_local_date( 'last day of last month' );
                // Month Before
                $date3month = wcusage_local_date( 'first day of -2 month' );
                $date3monthend = wcusage_local_date( 'last day of -2 month' );
                // Get Monthly Statistics
                $wcusage_monthly_summary_data_orders = get_post_meta( $postid, 'wcusage_monthly_summary_data_orders', true );
                if ( !$wcusage_monthly_summary_data_orders || !is_array( $wcusage_monthly_summary_data_orders ) ) {
                    $wcusage_monthly_summary_data_orders = array();
                }
                // Whether anything below actually changed. Without this the meta was
                // rewritten on every dashboard view, so simply LOOKING at the page
                // was a database write - and a large one, see the trim below.
                $monthly_cache_dirty = false;
                $month_keys = array(strtotime( $date1month ), strtotime( $date2month ), strtotime( $date3month ));
                // Delete old months that are not needed.
                // The keys here are already timestamps, so the unset has to use $key
                // as it stands. Running it back through strtotime() left every stale
                // month in place and added one junk entry instead, which is why this
                // meta could grow without bound.
                foreach ( array_keys( $wcusage_monthly_summary_data_orders ) as $key ) {
                    if ( !in_array( (int) $key, $month_keys, true ) ) {
                        unset($wcusage_monthly_summary_data_orders[$key]);
                        $monthly_cache_dirty = true;
                    }
                }
                // This Month - use a short TTL cache (10 minutes) since current month data changes
                $current_month_cache = $wcusage_monthly_summary_data_orders[strtotime( $date1month )] ?? null;
                $current_month_cache_time = get_post_meta( $postid, 'wcusage_monthly_cache_time_current', true );
                $current_month_cache_expired = !$current_month_cache_time || time() - (int) $current_month_cache_time > 600;
                // 10 min TTL
                if ( empty( $current_month_cache ) || $current_month_cache_expired ) {
                    $thismonthorders = wcusage_wh_getOrderbyCouponCode(
                        $coupon_code,
                        $date1month,
                        wcusage_local_date(),
                        '',
                        1,
                        0
                    );
                    $wcusage_monthly_summary_data_orders[strtotime( $date1month )] = wcusage_trim_monthly_summary( $thismonthorders );
                    update_post_meta( $postid, 'wcusage_monthly_cache_time_current', time() );
                    $monthly_cache_dirty = true;
                } else {
                    $thismonthorders = $current_month_cache;
                }
                // Last Month - cache permanently (past months don't change)
                if ( empty( $wcusage_monthly_summary_data_orders[strtotime( $date2month )] ) ) {
                    $pastmonthorders = wcusage_wh_getOrderbyCouponCode(
                        $coupon_code,
                        $date2month,
                        $date2monthend,
                        '',
                        1,
                        0
                    );
                    $wcusage_monthly_summary_data_orders[strtotime( $date2month )] = wcusage_trim_monthly_summary( $pastmonthorders );
                    $monthly_cache_dirty = true;
                } else {
                    $pastmonthorders = $wcusage_monthly_summary_data_orders[strtotime( $date2month )];
                }
                // 2 Months Ago - cache permanently (past months don't change)
                if ( empty( $wcusage_monthly_summary_data_orders[strtotime( $date3month )] ) ) {
                    $pastoldmonthorders = wcusage_wh_getOrderbyCouponCode(
                        $coupon_code,
                        $date3month,
                        $date3monthend,
                        '',
                        1,
                        0
                    );
                    $wcusage_monthly_summary_data_orders[strtotime( $date3month )] = wcusage_trim_monthly_summary( $pastoldmonthorders );
                    $monthly_cache_dirty = true;
                } else {
                    $pastoldmonthorders = $wcusage_monthly_summary_data_orders[strtotime( $date3month )];
                }
                // Persist the monthly summary data to post meta so it survives across
                // requests - but only when a month was actually recomputed.
                if ( $monthly_cache_dirty ) {
                    update_post_meta( $postid, 'wcusage_monthly_summary_data_orders', $wcusage_monthly_summary_data_orders );
                }
                $this7orders = $pastmonthorders;
                $past14orders = $pastoldmonthorders;
                $this30orders = $thismonthorders;
                $past60orders = $pastmonthorders;
                // Text
                $this30text = esc_html__( "This Month", "woo-coupon-usage" );
                $this7text = esc_html__( "Last Month", "woo-coupon-usage" );
            }
            if ( !$wcusage_hide_all_time ) {
                $wcu_alltime_stats = get_post_meta( $postid, 'wcu_alltime_stats', true );
                if ( !isset( $wcu_alltime_stats ) || $wcu_alltime_stats == "" ) {
                    if ( !$update_stats ) {
                        $fullorders = wcusage_wh_getOrderbyCouponCode(
                            $coupon_code,
                            "",
                            wcusage_local_date(),
                            '',
                            1,
                            1
                        );
                    } else {
                        $fullorders = $update_stats;
                    }
                    if ( !empty( $fullorders ) ) {
                        // Check if $fullorders is not empty
                        $fullorders = array_reverse( $fullorders );
                        $usage = $fullorders['total_count'];
                    }
                } else {
                    $fullorders = "";
                    $wcu_alltime_stats = get_post_meta( $postid, 'wcu_alltime_stats', true );
                    $usage = $wcu_alltime_stats['total_count'];
                }
            } else {
                global $woocommerce;
                $c = new WC_Coupon($coupon_code);
                $usage = $c->get_usage_count();
            }
            // Loop though sections
            echo '<div class="wcusage-tab-container">';
            $first_switch = true;
            foreach ( $sections_order as $section ) {
                echo '<div class="wcusage-tab-section">';
                switch ( $section ) {
                    case 'section_couponinfo':
                        // Section 1: Coupon Info
                        if ( !$first_switch ) {
                            $margintop = "margin-top: 40px";
                        } else {
                            $margintop = "";
                        }
                        if ( wcusage_get_setting_value( 'wcusage_field_statistics_couponinfo', '1' ) ) {
                            echo '<div style="width: 100%; clear: both;"></div>';
                            echo '<p class="wcusage-stats-title" style="' . esc_attr( $margintop ) . '">' . esc_html__( "Coupon Info", "woo-coupon-usage" ) . '</p>';
                            // Text
                            if ( $option_text ) {
                                echo '<p><span class="wcusage-info-box-title">' . esc_html( $option_text ) . '</p>';
                            }
                            // Usage
                            echo '<div class="wcusage-info-box wcusage-info-box-usage">';
                            echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Total Usage", "woo-coupon-usage" ) . ':</span> <span id="wcu-total-usage-number">' . wp_kses_post( $usage ) . '</span></p>';
                            echo '</div>';
                            // Type
                            echo '<div class="wcusage-info-box wcusage-info-box-discount">';
                            $amount = get_post_meta( $postid, 'coupon_amount', true );
                            if ( $amount ) {
                                if ( $discount_type_original == "percent" ) {
                                    echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Discount", "woo-coupon-usage" ) . ':</span> <span id="wcu-the-discount-type">' . wp_kses_post( $amount ) . '%</span></p>';
                                } elseif ( $discount_type_original == "fixed_cart" ) {
                                    echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Discount", "woo-coupon-usage" ) . ':</span> <span id="wcu-the-discount-type">' . wp_kses_post( wcusage_format_price( $amount ) ) . '</span></p>';
                                } else {
                                    if ( $discount_type_original == "recurring_percent" ) {
                                        echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Discount", "woo-coupon-usage" ) . ':</span> <span id="wcu-the-discount-type">' . wp_kses_post( $amount ) . '%</span></p>';
                                    } elseif ( $discount_type_original == "percent_per_product" ) {
                                        echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Discount", "woo-coupon-usage" ) . ':</span> <span id="wcu-the-discount-type">' . wp_kses_post( $amount ) . '%</span></p>';
                                    } else {
                                        echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Discount", "woo-coupon-usage" ) . ':</span> <span id="wcu-the-discount-type">' . wp_kses_post( wcusage_format_price( $amount ) ) . '</span></p>';
                                    }
                                }
                            } else {
                                // If free shipping enabled
                                $free_shipping = get_post_meta( $postid, 'free_shipping', true );
                                if ( $free_shipping == "yes" ) {
                                    echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Discount", "woo-coupon-usage" ) . ':</span> <span id="wcu-the-discount-type">' . esc_html__( "Free Shipping", "woo-coupon-usage" ) . '</span></p>';
                                } else {
                                    echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Discount", "woo-coupon-usage" ) . ':</span> <span id="wcu-the-discount-type">' . esc_html__( "No Discount", "woo-coupon-usage" ) . '</span></p>';
                                }
                            }
                            echo '</div>';
                            $multitypes = 0;
                            // Commission
                            if ( $wcusage_show_commission && !$hide_commission ) {
                                // Commission Type
                                echo '<div class="wcusage-info-box wcusage-info-box-percent">';
                                echo '<p>';
                                $commissionthisstyles = "";
                                if ( strlen( $combined_commission ) >= 19 ) {
                                    $commissionthisstyles = 'font-size: 18px; line-height: 18px;';
                                }
                                echo '<span class="wcusage-info-box-title">' . esc_html__( "Commission", "woo-coupon-usage" ) . ":</span> ";
                                echo '<span class="wcu-total-commission-text" style="' . esc_attr( $commissionthisstyles ) . '">' . wp_kses_post( $combined_commission ) . "</span> ";
                                echo "</p>";
                                echo '</div>';
                            }
                            // Expiry date, when switched on and the coupon has one.
                            if ( wcusage_get_setting_value( 'wcusage_field_statistics_coupon_expiry', '0' ) ) {
                                echo wcusage_dashboard_coupon_expiry_notice( $postid );
                                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where it is built.
                            }
                        }
                        break;
                    case 'section_commissionamounts':
                        // Section 2: Commission Amounts
                        if ( !$first_switch ) {
                            $margintop = "margin-top: 40px";
                        } else {
                            $margintop = "";
                        }
                        echo '<div style="width: 100%; clear: both;"></div>';
                        if ( wcusage_get_setting_value( 'wcusage_field_statistics_commissionearnings', '1' ) ) {
                            echo '<div class="wcusage-sales-stats-toggles" style="' . esc_attr( $margintop ) . '">';
                            echo '<p class="wcusage-last-days" style="margin-top: 0; margin-left: 5px; font-weight: bold;">';
                            if ( !$wcusage_hide_all_time ) {
                                echo '<a href="javascript:void(0);" id="wcusage-last-days-all">' . esc_html__( "All-time", "woo-coupon-usage" ) . '</a> <span style="color: #f3f3f3;">|</span> ';
                            }
                            echo '<a href="javascript:void(0);" id="wcusage-last-days30" style="color: #a6a6a6;">' . esc_html( $this30text ) . '</a> <span style="color: #f3f3f3;">|</span> <a href="javascript:void(0);" id="wcusage-last-days7" style="color: #a6a6a6;">' . esc_html( $this7text ) . '</a>';
                            $wcusage_show_refresh_stats = wcusage_get_setting_value( 'wcusage_field_show_refresh_stats', '1' );
                            $wcusage_show_refresh_button = wcusage_get_setting_value( 'wcusage_field_show_refresh_stats_button', '1' );
                            // Whether the hourly background re-check is actually due.
                            //
                            // wcusage_refresh_dashboard_stats() applies this same cooldown and
                            // answers "rate_limited" when it has not elapsed - but only after
                            // admin-ajax.php has booted the whole of WordPress in wp-admin
                            // context, which costs about a second more than a front-end request
                            // because every installed plugin loads its admin side. That was
                            // being paid on every dashboard view to be told there was nothing
                            // to do. The timestamp is readable here, so ask first and only
                            // print the request when the answer can be useful. Resolved the way
                            // the handler resolves it so the two cannot disagree
                            // (wcusage_get_coupon_info() is memoised per request).
                            $wcusage_refresh_check_info = wcusage_get_coupon_info( strtolower( $coupon_code ) );
                            $wcusage_refresh_check_postid = ( isset( $wcusage_refresh_check_info[2] ) ? (int) $wcusage_refresh_check_info[2] : (int) $postid );
                            $wcusage_last_fast_refresh = (int) get_post_meta( $wcusage_refresh_check_postid, 'wcu_last_fast_refresh', true );
                            $wcusage_refresh_check_due = !$wcusage_last_fast_refresh || time() - $wcusage_last_fast_refresh >= 3600;
                            if ( $wcusage_show_refresh_stats ) {
                                if ( $wcusage_refresh_check_due ) {
                                    echo ' <span id="wcusage-refresh-stats-check" class="wcusage-refresh-stats-icon" style="display:none;" title="' . esc_attr__( 'Checking statistics...', 'woo-coupon-usage' ) . '"><i class="fa-solid fa-arrows-rotate fa-spin"></i></span>';
                                }
                                if ( $wcusage_show_refresh_button ) {
                                    echo ' <a href="javascript:void(0);" id="wcusage-refresh-stats" class="wcusage-refresh-stats-btn" title="' . esc_attr__( 'Refresh Statistics', 'woo-coupon-usage' ) . '"><i class="fa-solid fa-arrows-rotate"></i></a>';
                                }
                            }
                            echo '</p>';
                            echo '</div>';
                            echo '<div class="wcusage-sales-stats">';
                            if ( !$wcusage_hide_all_time ) {
                                echo '<div class="wcusage-show-last-all">';
                                do_action(
                                    'wcusage_hook_get_main_info_boxes',
                                    $fullorders,
                                    '',
                                    $combined_commission,
                                    $postid
                                );
                                echo '</div>';
                            }
                            if ( !$wcusage_hide_all_time ) {
                                echo '<div class="wcusage-show-last-30" style="display: none;">';
                            } else {
                                echo '<div class="wcusage-show-last-30">';
                            }
                            do_action(
                                'wcusage_hook_get_main_info_boxes',
                                $this30orders,
                                $past60orders,
                                $combined_commission,
                                $postid
                            );
                            echo '</div>';
                            echo '<div class="wcusage-show-last-7" style="display: none;">';
                            do_action(
                                'wcusage_hook_get_main_info_boxes',
                                $this7orders,
                                $past14orders,
                                $combined_commission,
                                $postid
                            );
                            echo '</div>';
                            echo '</div>';
                            // Background stats check + manual refresh inline script
                            if ( $wcusage_show_refresh_stats ) {
                                ?>
                          <script>
                          jQuery(document).ready(function($) {
                              var $checkIcon = $('#wcusage-refresh-stats-check');
                              var $refreshBtn = $('#wcusage-refresh-stats');
                              var $statsContainer = $('.wcusage-sales-stats-toggles').next('.wcusage-sales-stats');

                              <?php 
                                if ( $wcusage_refresh_check_due ) {
                                    ?>
                              /* === Background auto-check (once per hour, on page load) ===
                                 Only printed at all when the hourly cooldown has actually
                                 elapsed - see where $wcusage_refresh_check_due is worked out.
                                 Otherwise this fired on every single dashboard view and spent
                                 a full admin-ajax.php boot to be answered "rate_limited". */
                              if ($checkIcon.length) {
                                  $refreshBtn.hide();
                                  $checkIcon.show();
                                  /* global:false keeps this out of jQuery's ajax counter
                                     and its global ajaxStart/ajaxStop events. Both stats
                                     requests here only re-render the info boxes - nothing
                                     else on the dashboard waits on their result - but while
                                     they counted, starting one re-fired ajaxStart, which puts
                                     the "Loading statistics" block back on a dashboard that
                                     had already finished loading, and delayed ajaxStop, which
                                     is what un-hides the Commission Graph. This one starts by
                                     itself on page load and recalculates all-time plus monthly
                                     figures, so it did that for seconds at a time, once an
                                     hour, with no user action to explain it. */
                                  $.ajax({
                                      global: false,
                                      type: 'POST',
                                      url: '<?php 
                                    echo esc_url( wcusage_ajax_url() );
                                    ?>',
                                      data: {
                                          action: 'wcusage_refresh_dashboard_stats',
                                          _ajax_nonce: '<?php 
                                    echo esc_js( wp_create_nonce( 'wcusage_dashboard_ajax_nonce' ) );
                                    ?>',
                                          postid: '<?php 
                                    echo esc_js( $postid );
                                    ?>',
                                          couponcode: '<?php 
                                    echo esc_js( $coupon_code );
                                    ?>'
                                      },
                                      dataType: 'json',
                                      success: function(response) {
                                          if (response.success && !response.data.rate_limited) {
                                              var d = response.data;
                                              var $alltime = $statsContainer.find('.wcusage-show-last-all');
                                              if ($alltime.length && d.html_alltime) $alltime.html(d.html_alltime);
                                              var $thismonth = $statsContainer.find('.wcusage-show-last-30');
                                              if ($thismonth.length && d.html_thismonth) $thismonth.html(d.html_thismonth);
                                              var $lastmonth = $statsContainer.find('.wcusage-show-last-7');
                                              if ($lastmonth.length && d.html_lastmonth) $lastmonth.html(d.html_lastmonth);
                                              if (d.total_count !== undefined) $('#wcu-total-usage-number').text(d.total_count);
                                          }
                                          $checkIcon.hide();
                                          $refreshBtn.show();
                                      },
                                      error: function() {
                                          $checkIcon.hide();
                                          $refreshBtn.show();
                                      }
                                  });
                              }
                              <?php 
                                }
                                ?>

                              /* === Manual refresh button (reads cached meta only — instant) === */
                              $refreshBtn.on('click', function(e) {
                                  e.preventDefault();
                                  var $btn = $(this);
                                  var $icon = $btn.find('i');
                                  if ($btn.hasClass('wcusage-refreshing')) return;
                                  $btn.addClass('wcusage-refreshing');
                                  $icon.addClass('fa-spin');
                                  $.ajax({
                                      global: false,
                                      type: 'POST',
                                      url: '<?php 
                                echo esc_url( wcusage_ajax_url() );
                                ?>',
                                      data: {
                                          action: 'wcusage_reload_dashboard_stats',
                                          _ajax_nonce: '<?php 
                                echo esc_js( wp_create_nonce( 'wcusage_dashboard_ajax_nonce' ) );
                                ?>',
                                          postid: '<?php 
                                echo esc_js( $postid );
                                ?>',
                                          couponcode: '<?php 
                                echo esc_js( $coupon_code );
                                ?>'
                                      },
                                      dataType: 'json',
                                      success: function(response) {
                                          if (response.success) {
                                              var d = response.data;
                                              var $alltime = $statsContainer.find('.wcusage-show-last-all');
                                              if ($alltime.length && d.html_alltime) $alltime.html(d.html_alltime);
                                              var $thismonth = $statsContainer.find('.wcusage-show-last-30');
                                              if ($thismonth.length && d.html_thismonth) $thismonth.html(d.html_thismonth);
                                              var $lastmonth = $statsContainer.find('.wcusage-show-last-7');
                                              if ($lastmonth.length && d.html_lastmonth) $lastmonth.html(d.html_lastmonth);
                                              if (d.total_count !== undefined) $('#wcu-total-usage-number').text(d.total_count);
                                              /* Update Latest Referrals */
                                              if (d.html_latest_referrals) {
                                                  var $referrals = $('.wcu-statistics-orders');
                                                  if ($referrals.length) $referrals.html(d.html_latest_referrals);
                                              }
                                          }
                                          $btn.removeClass('wcusage-refreshing');
                                          $icon.removeClass('fa-spin');
                                      },
                                      error: function() {
                                          $btn.removeClass('wcusage-refreshing');
                                          $icon.removeClass('fa-spin');
                                      }
                                  });
                              });
                          });
                          </script>
                          <?php 
                            }
                        }
                        break;
                    case 'section_commissiongraphs':
                        // Section 3: Graphs
                        if ( !$first_switch ) {
                            $margintop = "margin-top: 40px";
                        } else {
                            $margintop = "";
                        }
                        // Printed hidden only when something will later un-hide it.
                        // Rendered with the page there is no ajax response to do that,
                        // and the figures are already on screen, so it goes out visible.
                        $wcusage_graphs_hidden = $wcusage_field_load_ajax && !wcusage_statistics_render_inline( $postid, $coupon_code, $force_refresh_stats );
                        echo '<div ' . (( $wcusage_graphs_hidden ? 'class="wcu-loading-hide" style="visibility: hidden; height: 0;"' : '' )) . '>';
                        echo '</div>';
                        break;
                    case 'section_latestreferrals':
                        // Section 4: Latest Referrals
                        if ( !$first_switch ) {
                            $margintop = "margin-top: 40px;";
                        } else {
                            $margintop = "";
                        }
                        if ( wcusage_get_setting_value( 'wcusage_field_statistics_latest', '1' ) ) {
                            echo '<div style="width: 100%; clear: both;"></div>';
                            echo '<p class="wcusage-stats-title" style="' . esc_attr( $margintop ) . ' margin-bottom: 15px;">' . esc_html__( "Latest Referrals", "woo-coupon-usage" ) . ' <a href="javascript:void(0);" class="wcusage-orders-link" style="margin-left: 5px; font-size: 12px; font-weight: bold;">' . esc_html__( "View More", "woo-coupon-usage" ) . ' <i class="fa-solid fa-arrow-right"></i></a></p>';
                            echo '<script>
                        jQuery(document).ready(function($) {
                          $(".wcusage-orders-link").click(function() {
                            $("#tab-page-orders").click();
                            window.scrollTo(0, 0);
                          });
                        });
                        </script>';
                            echo '<style>.wcu-statistics-orders .wcuOrdersStatuses { display: none; }</style>';
                            echo '<div class="wcu-statistics-orders" div style="margin: 0 auto; width: calc(100% - 10px);">';
                            // No start date: the query is capped by a SQL LIMIT (see the
                            // $numberoforders argument of wcusage_wh_getOrderbyCouponCode), so
                            // the cost does not grow with the length of the coupon's history.
                            // A date floor here would hide referrals whenever an affiliate's
                            // most recent orders happen to span a longer period than the floor.
                            do_action(
                                'wcusage_hook_tab_latest_orders',
                                $postid,
                                $coupon_code,
                                '',
                                wcusage_local_date(),
                                false,
                                "",
                                5,
                                true,
                                false
                            );
                            echo '</div>';
                        }
                        break;
                    case 'section_commissionpayouts':
                        // Section 5: Latest Payouts
                        if ( !$first_switch ) {
                            $margintop = "margin-top: 40px;";
                        } else {
                            $margintop = "";
                        }
                        if ( wcu_fs()->can_use_premium_code__premium_only() && wcusage_get_setting_value( 'wcusage_field_statistics_commissionpayouts', '1' ) && wcusage_get_setting_value( 'wcusage_field_payouts_enable', '1' ) && wcusage_get_setting_value( 'wcusage_field_tracking_enable', '1' ) ) {
                            global $wpdb;
                            $table_name = $wpdb->prefix . 'wcusage_payouts';
                            $unpaid_commission = $couponinfo[2];
                            $pendingpayments = get_post_meta( $postid, 'wcu_text_pending_payment_commission', true );
                            $result2 = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE couponid = %d AND status = 'paid' ORDER BY id DESC", $postid ) );
                            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
                            $paid_amount = 0;
                            foreach ( $result2 as $row2 ) {
                                $paid_amount += $row2->amount;
                            }
                            echo '<div style="width: 100%; clear: both;"></div>';
                            echo '<div style="' . esc_attr( $margintop ) . '">';
                            echo '<p class="wcusage-stats-title">' . esc_html__( "Commission Payouts", "woo-coupon-usage" ) . ' <a href="javascript:void(0);" class="wcusage-payouts-link" style="margin-left: 5px; font-size: 12px; font-weight: bold;">' . esc_html__( "View More", "woo-coupon-usage" ) . ' <i class="fa-solid fa-arrow-right"></i></a></p>';
                            echo '<script>
                        jQuery(document).ready(function($) {
                          $(".wcusage-payouts-link").click(function() {
                            $("#tab-page-payouts").click();
                            window.scrollTo(0, 0);
                          });
                        });
                        </script>';
                            echo '<div class="wcusage-sales-stats">';
                            echo '<div class="wcusage-info-box wcusage-info-box-dollar2"><p><span class="wcusage-info-box-title">' . esc_html__( "Unpaid Commission:", "woo-coupon-usage" ) . '</span> <span id="wcu-the-discount-type">' . wp_kses_post( wcusage_format_price( number_format(
                                (float) $unpaid_commission,
                                2,
                                '.',
                                ''
                            ) ) ) . '</span></p></div>';
                            echo '<div class="wcusage-info-box wcusage-info-box-dollar3"><p><span class="wcusage-info-box-title">' . esc_html__( "Pending Payments:", "woo-coupon-usage" ) . '</span> <span id="wcu-the-discount-type">' . wp_kses_post( wcusage_format_price( number_format(
                                (float) $pendingpayments,
                                2,
                                '.',
                                ''
                            ) ) ) . '</span></p></div>';
                            echo '<div class="wcusage-info-box wcusage-info-box-dollar4"><p><span class="wcusage-info-box-title">' . esc_html__( "Completed Payments:", "woo-coupon-usage" ) . '</span> <span id="wcu-the-discount-type">' . wp_kses_post( wcusage_format_price( $paid_amount ) ) . '</span></p></div>';
                            echo '<div style="width: 100%; clear: both;"></div>';
                            echo '</div>';
                            echo '</div>';
                        }
                        break;
                }
                echo '</div>';
                $first_switch = false;
            }
            echo '</div>';
            ?>

            <div style="width: 100%; clear: both;"></div>

            <?php 
        }
    }

}
add_action(
    'wcusage_hook_tab_statistics',
    'wcusage_tab_statistics',
    10,
    4
);
/**
 * Get the info boxes for the statistics tab
 *
 * @param array $orders
 * @param array $past30orders
 * @param int $combined_commission
 *
 * @return mixed
 *
 */
if ( !function_exists( 'wcusage_get_main_info_boxes' ) ) {
    function wcusage_get_main_info_boxes(
        $orders,
        $past30orders,
        $combined_commission,
        $postid = ""
    ) {
        $hide_commission = wcusage_coupon_disable_commission( $postid );
        if ( !$orders ) {
            $orders = get_post_meta( $postid, 'wcu_alltime_stats', true );
        }
        if ( $orders && is_array( $orders ) ) {
            $options = wcusage_get_options();
            $wcusage_show_commission = wcusage_get_setting_value( 'wcusage_field_show_commission', '1' );
            $wcusage_show_tax = wcusage_get_setting_value( 'wcusage_field_show_tax', '' );
            if ( $wcusage_show_tax == 1 && isset( $orders['full_discount_tax'] ) ) {
                $full_discount = $orders['full_discount'] + $orders['full_discount_tax'];
            } else {
                $full_discount = $orders['full_discount'];
            }
            $full_discount = number_format(
                (float) $full_discount,
                2,
                '.',
                ''
            );
            $total_orders = $orders['total_orders'] - $orders['full_discount'];
            $total_orders = number_format(
                (float) $total_orders,
                2,
                '.',
                ''
            );
            $totalcommissionearned = number_format(
                (float) $orders['total_commission'],
                2,
                '.',
                ''
            );
            if ( $totalcommissionearned == "" || !$totalcommissionearned ) {
                $totalcommissionearned = 0;
            }
            // Past 30 Days
            if ( isset( $past30orders['full_discount'] ) ) {
                $full_discount_30 = $past30orders['full_discount'];
            } else {
                $full_discount_30 = 0;
            }
            if ( isset( $past30orders['full_discount_tax'] ) ) {
                $full_discount_30_tax = $past30orders['full_discount_tax'];
            } else {
                $full_discount_30_tax = 0;
            }
            if ( $wcusage_show_tax == 1 ) {
                $past30_full_discount = $full_discount_30 + $full_discount_30_tax;
            } else {
                $past30_full_discount = $full_discount_30;
            }
            $full_discount_diff = "";
            $past30_full_discount = number_format(
                (float) $past30_full_discount,
                2,
                '.',
                ''
            );
            if ( $past30orders ) {
                $full_discount_diff = wcusage_getPercentageChange( $full_discount, $past30_full_discount );
                $full_discount_diff = wcusage_show_pos_neg(
                    $full_discount_diff,
                    $past30_full_discount,
                    1,
                    2
                );
            }
            if ( isset( $past30orders['total_orders'] ) ) {
                $past30_total_orders = $past30orders['total_orders'] - $past30orders['full_discount'];
            } else {
                $past30_total_orders = 0;
            }
            $total_orders_diff = "";
            $past30_total_orders = number_format(
                (float) $past30_total_orders,
                2,
                '.',
                ''
            );
            if ( $past30orders ) {
                $total_orders_diff = wcusage_getPercentageChange( $total_orders, $past30_total_orders );
                $total_orders_diff = wcusage_show_pos_neg(
                    $total_orders_diff,
                    $past30_total_orders,
                    1,
                    2
                );
            }
            if ( isset( $past30orders['total_commission'] ) ) {
                $past30_totalcommissionearned = number_format(
                    (float) $past30orders['total_commission'],
                    2,
                    '.',
                    ''
                );
            } else {
                $past30_totalcommissionearned = 0;
            }
            $totalcommissionearned_diff = "";
            if ( $past30_totalcommissionearned == "" || !$past30_totalcommissionearned ) {
                $past30_totalcommissionearned = 0;
            }
            if ( $past30orders ) {
                $totalcommissionearned_diff = wcusage_getPercentageChangeNum( $totalcommissionearned, $past30_totalcommissionearned );
                $totalcommissionearned_diff = wcusage_show_pos_neg(
                    $totalcommissionearned_diff,
                    $past30_totalcommissionearned,
                    1,
                    0
                );
            }
            if ( wcusage_get_setting_value( 'wcusage_field_statistics_commissionearnings_total', '1' ) ) {
                echo '<div class="wcusage-info-box wcusage-info-box-sales">';
                echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Total Sales", "woo-coupon-usage" ) . ':</span> ' . wp_kses_post( wcusage_format_price( number_format(
                    (float) $total_orders,
                    2,
                    '.',
                    ''
                ) ) ) . wp_kses_post( $total_orders_diff ) . '</p>';
                echo '</div>';
            }
            if ( wcusage_get_setting_value( 'wcusage_field_statistics_commissionearnings_discounts', '1' ) ) {
                echo '<div class="wcusage-info-box wcusage-info-box-discounts">';
                echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Total Discounts", "woo-coupon-usage" ) . ':</span> ';
                echo '<span class="wcu-total-discount-saved">' . wp_kses_post( wcusage_format_price( number_format(
                    (float) $full_discount,
                    2,
                    '.',
                    ''
                ) ) ) . wp_kses_post( $full_discount_diff ) . '</span>';
                echo "</p>";
                echo '</div>';
            }
        }
        if ( wcusage_get_setting_value( 'wcusage_field_statistics_commissionearnings_commission', '1' ) ) {
            if ( $wcusage_show_commission && !$hide_commission ) {
                // Earned Commission
                echo '<div class="wcusage-info-box wcusage-info-box-dollar">';
                echo '<p><span class="wcusage-info-box-title">' . esc_html__( "Total Commission", "woo-coupon-usage" ) . ':</span> ' . wp_kses_post( wcusage_format_price( number_format(
                    (float) $totalcommissionearned,
                    2,
                    '.',
                    ''
                ) ) ) . wp_kses_post( $totalcommissionearned_diff ) . "</p>";
                echo '</div>';
            }
        }
    }

}
add_action(
    'wcusage_hook_get_main_info_boxes',
    'wcusage_get_main_info_boxes',
    10,
    4
);
/**
 * Reduce a wcusage_wh_getOrderbyCouponCode() result to what the monthly cache needs.
 *
 * The full result carries an 'orders' entry holding one row per order. Storing
 * three months of those in a single post meta value meant a coupon with a busy
 * quarter serialised a very large blob on write and unserialised it again on
 * every dashboard view, for rows nothing ever reads back out of this cache.
 *
 * Everything else is kept as-is, so any consumer reading another key still works.
 *
 * @param mixed $orders Result array from wcusage_wh_getOrderbyCouponCode().
 *
 * @return mixed
 */
if ( !function_exists( 'wcusage_trim_monthly_summary' ) ) {
    function wcusage_trim_monthly_summary(  $orders  ) {
        if ( !is_array( $orders ) ) {
            return $orders;
        }
        unset($orders['orders']);
        return $orders;
    }

}
/**
 * Whether the Statistics tab can just be printed with the page.
 *
 * The tab is normally fetched over a second request, and that request is the
 * "Loading statistics..." wait: the affiliate's browser asks for a page, gets
 * one, and then asks for the same WordPress to boot all over again. The tab
 * itself is 69 ms of work once its figures are cached - far less than the
 * bootstrap of the request that goes to collect it.
 *
 * So the spinner is kept for the case it was meant for - work that takes long
 * enough to be worth showing progress for - and everything else is rendered
 * inline. "Long enough" is decided from what is already stored, never by doing
 * the work first:
 *
 *   - a refresh is pending            -> ajax (this is the seconds-long path)
 *   - all-time figures not yet stored -> ajax (a full history walk)
 *   - the 7/30-day toggle             -> ajax (that mode keeps no cache at all,
 *                                        so every view walks 90 days of orders)
 *   - a month missing from the cache  -> ajax
 *   - current month cache still warm  -> INLINE, no work at all
 *   - current month cache expired     -> INLINE only if the month it last held
 *                                        was small enough that recomputing it
 *                                        cannot hold the page up
 *
 * Memoised per coupon because rendering populates the very caches this reads:
 * asked a second time, mid-render, it would answer differently, and the wrapper
 * and the tab body have to agree on whether the graph section is printed hidden.
 *
 * @param int    $postid
 * @param string $coupon_code
 * @param mixed  $force_refresh_stats
 *
 * @return bool
 *
 */
if ( !function_exists( 'wcusage_statistics_render_inline' ) ) {
    function wcusage_statistics_render_inline(  $postid, $coupon_code = '', $force_refresh_stats = ''  ) {
        static $decision = array();
        $postid = (int) $postid;
        if ( isset( $decision[$postid] ) ) {
            return $decision[$postid];
        }
        $decision[$postid] = false;
        if ( !$postid || $force_refresh_stats ) {
            return $decision[$postid];
        }
        // Inside the request that was sent to fetch this tab the question is moot -
        // and answering "yes" there would print the graph section un-hidden in a
        // response whose own success handler is about to reveal it.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading the routed action, not trusting it.
        $current_action = ( isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '' );
        if ( 'wcusage_load_page_statistics' === $current_action ) {
            return $decision[$postid];
        }
        // Ajax loading off already means inline; there is no decision to make.
        if ( !wcusage_get_setting_value( 'wcusage_field_load_ajax', 1 ) ) {
            return $decision[$postid];
        }
        if ( !apply_filters(
            'wcusage_statistics_render_inline',
            true,
            $postid,
            $coupon_code
        ) ) {
            return $decision[$postid];
        }
        // All-time figures have to be stored already - working them out means walking
        // the coupon's whole order history, which is the slowest thing the tab does.
        if ( !wcusage_get_setting_value( 'wcusage_field_hide_all_time', '0' ) ) {
            $alltime = get_post_meta( $postid, 'wcu_alltime_stats', true );
            if ( empty( $alltime ) ) {
                return $decision[$postid];
            }
        }
        // Only the monthly toggle keeps period figures; the last-7/last-30 mode
        // recalculates four windows on every single view.
        if ( !wcusage_get_setting_value( 'wcusage_field_which_toggle', '1' ) ) {
            return $decision[$postid];
        }
        $months = get_post_meta( $postid, 'wcusage_monthly_summary_data_orders', true );
        if ( !is_array( $months ) ) {
            return $decision[$postid];
        }
        $this_month = strtotime( wcusage_local_date( '', 'Y-m-01' ) );
        $needed = array($this_month, strtotime( wcusage_local_date( 'first day of last month' ) ), strtotime( wcusage_local_date( 'first day of -2 month' ) ));
        foreach ( $needed as $month_key ) {
            if ( empty( $months[$month_key] ) ) {
                return $decision[$postid];
            }
        }
        // Past months never change, so only the current one can need recalculating.
        $cache_time = (int) get_post_meta( $postid, 'wcusage_monthly_cache_time_current', true );
        if ( !$cache_time || time() - $cache_time > 600 ) {
            // Expired. Recomputing it costs roughly what it cost last time, and the
            // stored summary says how many orders that was. Under the limit it is
            // cheaper than the round trip it would take to do the same work elsewhere;
            // over it, the affiliate gets the spinner and the page is not held up.
            $last_count = ( isset( $months[$this_month]['total_count'] ) ? (int) $months[$this_month]['total_count'] : -1 );
            $limit = (int) apply_filters(
                'wcusage_statistics_inline_order_limit',
                250,
                $postid,
                $coupon_code
            );
            if ( $last_count < 0 || $last_count > $limit ) {
                return $decision[$postid];
            }
        }
        $decision[$postid] = true;
        return $decision[$postid];
    }

}
/**
 * Gets statistics tab for shortcode page
 *
 * @param int $postid
 * @param string $coupon_code
 * @param int $combined_commission
 *
 * @return mixed
 *
 */
add_action(
    'wcusage_hook_dashboard_tab_content_statistics',
    'wcusage_dashboard_tab_content_statistics',
    10,
    5
);
if ( !function_exists( 'wcusage_dashboard_tab_content_statistics' ) ) {
    function wcusage_dashboard_tab_content_statistics(
        $postid,
        $coupon_code,
        $combined_commission,
        $wcusage_page_load,
        $force_refresh_stats
    ) {
        // *** GET SETTINGS *** /
        $options = wcusage_get_options();
        $language = wcusage_get_language_code();
        $wcusage_field_load_ajax = wcusage_get_setting_value( 'wcusage_field_load_ajax', 1 );
        $wcusage_field_load_ajax_per_page = wcusage_get_setting_value( 'wcusage_field_load_ajax_per_page', 1 );
        if ( !$wcusage_field_load_ajax ) {
            $wcusage_field_load_ajax_per_page = 0;
        }
        // Everything this tab needs may already be worked out, in which case fetching
        // it over a second request costs a whole WordPress bootstrap to save 69 ms of
        // rendering. Decide once, here, before anything is printed.
        $wcusage_stats_inline = wcusage_statistics_render_inline( $postid, $coupon_code, $force_refresh_stats );
        $wcusage_stats_use_ajax = $wcusage_field_load_ajax && !$wcusage_stats_inline;
        $wcusage_show_tabs = wcusage_get_setting_value( 'wcusage_field_show_tabs', '1' );
        $wcusage_show_graphs = wcusage_get_setting_value( 'wcusage_field_show_graphs', '1' );
        $wcusage_justcoupon = wcusage_get_setting_value( 'wcusage_field_justcoupon', '1' );
        $wcusage_show_tax = wcusage_get_setting_value( 'wcusage_field_show_tax', '0' );
        $wcusage_hide_all_time = wcusage_get_setting_value( 'wcusage_field_hide_all_time', '0' );
        $wcusage_urlprivate = wcusage_get_setting_value( 'wcusage_field_urlprivate', '1' );
        if ( wcusage_check_admin_access() ) {
            $wcusage_urlprivate = 0;
        }
        $wcusage_field_which_toggle = wcusage_get_setting_value( 'wcusage_field_which_toggle', '1' );
        $current_commission_message = get_post_meta( $postid, 'wcu_commission_message', true );
        $ajaxerrormessage = wcusage_ajax_error();
        // *** DISPLAY CONTENT *** //
        ?>

    <?php 
        if ( isset( $_POST['page-stats'] ) || !isset( $_POST['load-page'] ) || $wcusage_page_load == false ) {
            ?>

      <?php 
            if ( isset( $_POST['page-stats'] ) || !isset( $_POST['load-page'] ) ) {
                ?>
      <style>#wcu1 { display: block; }</style>
      <?php 
            }
            ?>

      <div id="wcu1" <?php 
            if ( $wcusage_show_tabs == '1' || $wcusage_show_tabs == '' ) {
                ?>class="wcutabcontent"<?php 
            }
            ?>>

      <?php 
            if ( $wcusage_stats_use_ajax ) {
                ?>

        <script>
        /* Get & display data */
        jQuery(document).ready(function(){

          setTimeout(function(){
             jQuery('.stuck-loading-message').show();
          }, 45000);
          <?php 
                if ( $wcusage_field_load_ajax_per_page ) {
                    ?>
          wcusage_run_tab_page_stats();
          <?php 
                } else {
                    ?>
          jQuery( ".wcusage-refresh-data" ).on('click', wcusage_run_tab_page_stats);
          <?php 
                }
                ?>

        /* Load Page Statistics data & content */
        function wcusage_run_tab_page_stats() {

          var data = {
            action: 'wcusage_load_page_statistics',
            _ajax_nonce: '<?php 
                echo esc_html( wp_create_nonce( 'wcusage_dashboard_ajax_nonce' ) );
                ?>',
            postid: '<?php 
                echo esc_html( $postid );
                ?>',
            couponcode: '<?php 
                echo esc_html( $coupon_code );
                ?>',
            combinedcommission: '<?php 
                echo esc_html( wcusage_convert_symbols( $combined_commission ) );
                ?>',
            refresh: '<?php 
                echo esc_html( $force_refresh_stats );
                ?>',
            language: '<?php 
                echo esc_html( $language );
                ?>',
          };
              jQuery.ajax({
              type: 'POST',
              url: '<?php 
                echo esc_url( wcusage_ajax_url() );
                ?>',
              data: data,
              success: function(data) {
                jQuery('.show_statistics').html(data);
                jQuery('.wcutablinks').css("opacity", "1");
                jQuery('.wcutablinks').css("pointer-events", "auto");
                // The affiliate portal's tabs (dimmed by inc/portal/template.php).
                jQuery('.portal-tablink').css({"opacity": "", "pointer-events": ""});
                <?php 
                if ( wcu_fs()->can_use_premium_code() ) {
                    ?>
                  <?php 
                    if ( $wcusage_show_graphs ) {
                        ?>
                  /* The graph markup arrives with this response and reveals and
                     draws itself as soon as the charts loader is ready (see
                     wcusage_charts_reveal_and_draw in charts.php). Call it here too
                     so the reveal never depends on ajaxStop, and guard on typeof:
                     the graph section is not printed at all when commission
                     display is switched off for this coupon. */
                  if (typeof wcusage_charts_reveal_and_draw === 'function') {
                    wcusage_charts_reveal_and_draw();
                  }
                  <?php 
                    }
                    ?>
                <?php 
                }
                ?>
                jQuery('.wcu-loading-stats-main').hide();
              },
              error: function(jqXHR, textStatus, errorThrown){
                var errorMessage = 'AJAX error.';
                if (errorThrown) {
                  errorMessage += ', ' + errorThrown;
                }
                jQuery('.show_statistics').html('<?php 
                echo wp_kses_post( $ajaxerrormessage );
                ?><br/><br/>' + errorMessage);
                jQuery('.wcutablinks').css("opacity", "1");
                jQuery('.wcutablinks').css("pointer-events", "auto");
                jQuery('.portal-tablink').css({"opacity": "", "pointer-events": ""});
                jQuery('.wcu-loading-stats-main').hide();
              }
          });

        }

        });
        </script>

        <div class="show_statistics"></div>

      <?php 
            } else {
                ?>

        <div class="show_statistics">
          <?php 
                do_action(
                    'wcusage_hook_tab_statistics',
                    $postid,
                    $coupon_code,
                    $combined_commission,
                    $force_refresh_stats
                );
                ?>
        </div>

        <?php 
                if ( $wcusage_stats_inline ) {
                    ?>
        <script>
        /* Rendered with the page, so no request will finish to trigger the reveal.
           The graph section is printed visible in this mode (see the
           section_commissiongraphs case above), but Google Charts still has to be
           told to draw - normally the ajax success handler does that. */
        jQuery(document).ready(function(){
          if (typeof wcusage_charts_reveal_and_draw === 'function') {
            wcusage_charts_reveal_and_draw();
          }
        });
        </script>
        <?php 
                }
                ?>

      <?php 
            }
            ?>

        <div style="width: 100%; clear: both;"></div>

        <?php 
            if ( $wcusage_stats_use_ajax ) {
                ?>

        <div class="wcu-loading-image wcu-loading-stats wcu-loading-stats-main">
          <div class="wcu-loading-loader"></div>
          <p class="wcu-loading-loader-text"><?php 
                echo esc_html__( "Loading statistics", "woo-coupon-usage" );
                ?>...</p>
          <?php 
                if ( $force_refresh_stats ) {
                    ?>
          <p class="wcu-loading-loader-subtext"><?php 
                    echo esc_html__( "First visit - this will take a little longer than usual.", "woo-coupon-usage" );
                    ?></p>
          <?php 
                }
                ?>
          <?php 
                if ( current_user_can( 'administrator' ) ) {
                    ?>
          <p class="stuck-loading-message wcu-loading-loader-subtext" style="display:none; margin-top: 12px;">
            <?php 
                    echo esc_html__( "Notice (admin only): Page constantly loading? Try refreshing the page.", "woo-coupon-usage" );
                    ?> <a href='https://couponaffiliates.com/docs/affiliate-dashboard-is-not-showing' target='_blank'><?php 
                    echo esc_html__( "Or click here", "woo-coupon-usage" );
                    ?></a>.
          </p>
          <?php 
                }
                ?>
        </div>

        <?php 
            }
            ?>

      </div>

      <div style="width: 100%; clear: both;"></div>

    <?php 
        }
        ?>

  <?php 
    }

}