<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
use Automattic\WooCommerce\Utilities\OrderUtil;
/**
 * Gets the order meta data
 *
 * @param int $orderid
 *
 * @return mixed
 *
 */
if ( !function_exists( 'wcusage_order_meta' ) ) {
    function wcusage_order_meta(  $order_id, $item = '', $single = false  ) {
        if ( $order_id && $item ) {
            $order = wc_get_order( $order_id );
            // If order exists
            if ( $order && is_a( $order, 'WC_Order' ) ) {
                $meta_data = $order->get_meta( $item );
                // If $meta_data is a string and a valid JSON
                if ( is_string( $meta_data ) ) {
                    $json_decoded_data = json_decode( sanitize_text_field( $meta_data ), true );
                    if ( json_last_error() === JSON_ERROR_NONE ) {
                        return $json_decoded_data;
                    }
                }
                // Return $meta_data if it's not a valid JSON string
                return sanitize_text_field( $meta_data );
            } else {
                return "";
            }
        } else {
            return "";
        }
    }

}
/*
* Edit Meta
*
* @param int $orderid
* @param string $item
* @param string $value
*/
if ( !function_exists( 'wcusage_edit_order_meta' ) ) {
    function wcusage_edit_order_meta(  $order_id, $meta_key = '', $meta_value = ''  ) {
        // Check if empty
        if ( empty( $order_id ) || empty( $meta_key ) ) {
            return;
        }
        // Get order object
        $order = wc_get_order( $order_id );
        if ( !$order ) {
            return;
        }
        // If Array
        if ( is_array( $meta_value ) ) {
            $meta_value = json_encode( $meta_value );
        }
        // Make lowercase if certain meta
        $meta_value = wcusage_order_meta_lowercase( $meta_key, $meta_value );
        // Nothing to do if the stored value already matches.
        $current_value = $order->get_meta( $meta_key, true );
        if ( $current_value === $meta_value ) {
            return;
        }
        // Update meta (HPOS compatible)
        $order->update_meta_data( $meta_key, $meta_value );
        $order->save_meta_data();
    }

}
/**
 * Updates the order meta data
 *
 * @param int $orderid
 */
if ( !function_exists( 'wcusage_update_order_meta' ) ) {
    function wcusage_update_order_meta(
        $order_id,
        $item = '',
        $value = '',
        $force_update = 0
    ) {
        $order = wc_get_order( $order_id );
        if ( !$order || !is_a( $order, 'WC_Order' ) ) {
            return;
        }
        $force_commission_meta_update = $force_update && ($order->get_status() == "refunded" || !empty( $order->get_refunds() ));
        $never_update_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_never_update_commission_meta', '0' );
        if ( $never_update_commission_meta && !$force_commission_meta_update ) {
            if ( $item == "wcusage_commission_summary" || $item == "wcusage_total_commission" || $item == "wcusage_product_commission" || $item == "wcusage_fixed_order_commission" || $item == "wcusage_stats" || $item == "wcusage_currency_conversion" || $item == "wcu_mla_commission" ) {
                $existing = $order->get_meta( $item, true );
                if ( $existing !== '' && $existing !== null ) {
                    return;
                }
            }
        }
        wcusage_edit_order_meta( $order_id, $item, $value );
    }

}
/**
 * Updates the order meta data for multiple items
 *
 * @param int $orderid
 */
function wcusage_update_order_meta_bulk(  $order_id, $meta_data = [], $force_update = 0  ) {
    $order = wc_get_order( $order_id );
    if ( !$order || !is_a( $order, 'WC_Order' ) ) {
        return;
    }
    $force_commission_meta_update = $force_update && ($order->get_status() == "refunded" || !empty( $order->get_refunds() ));
    $never_update_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_never_update_commission_meta', '0' );
    $protected_keys = array(
        'wcusage_commission_summary',
        'wcusage_total_commission',
        'wcusage_product_commission',
        'wcusage_fixed_order_commission',
        'wcusage_stats',
        'wcusage_currency_conversion',
        'wcu_mla_commission'
    );
    // Write into the one order object and save once at the end.
    //
    // This used to call wcusage_edit_order_meta() per key, and each of those
    // loaded the order again with wc_get_order() and called save_meta_data() -
    // so a "bulk" update of six keys was six order reads and six saves. On a
    // full stats refresh that happens for every order in the result set.
    $changed = false;
    foreach ( $meta_data as $key => $value ) {
        if ( $never_update_commission_meta && !$force_commission_meta_update && in_array( $key, $protected_keys, true ) ) {
            // Same "already written" test as wcusage_update_order_meta().
            $existing = $order->get_meta( $key, true );
            if ( $existing !== '' && $existing !== null ) {
                continue;
            }
        }
        if ( empty( $key ) ) {
            continue;
        }
        // Same normalisation wcusage_edit_order_meta() applies.
        if ( is_array( $value ) ) {
            $value = json_encode( $value );
        }
        $value = wcusage_order_meta_lowercase( $key, $value );
        if ( $order->get_meta( $key, true ) === $value ) {
            continue;
        }
        $order->update_meta_data( $key, $value );
        $changed = true;
    }
    if ( $changed ) {
        $order->save_meta_data();
    }
}

/**
 * The commission rates set on a product's categories.
 *
 * Memoised per product for the request. The category terms and their two rate
 * meta values were previously re-read for every line item of every order, and
 * the same handful of products recur throughout an affiliate's order history.
 *
 * Where a product sits in several categories that each set a rate, the last one
 * iterated wins - the same behaviour as before.
 *
 * @param int $product_id Parent product ID.
 *
 * @return array
 */
if ( !function_exists( 'wcusage_get_product_category_rates' ) ) {
    function wcusage_get_product_category_rates(  $product_id  ) {
        static $cache = array();
        $product_id = (int) $product_id;
        if ( isset( $cache[$product_id] ) ) {
            return $cache[$product_id];
        }
        $rates = array(
            'percent' => "",
            'fixed'   => "",
        );
        if ( $product_id ) {
            $product_cats = get_the_terms( $product_id, 'product_cat' );
            if ( is_array( $product_cats ) || is_object( $product_cats ) ) {
                foreach ( $product_cats as $product_cat ) {
                    if ( !isset( $product_cat->term_id ) ) {
                        continue;
                    }
                    $product_cat_percent = get_term_meta( $product_cat->term_id, 'wcu_product_cat_commission_percent', true );
                    $product_cat_fixed = get_term_meta( $product_cat->term_id, 'wcu_product_cat_commission_fixed', true );
                    if ( $product_cat_percent != "" ) {
                        $rates['percent'] = $product_cat_percent;
                    }
                    if ( $product_cat_fixed != "" ) {
                        $rates['fixed'] = $product_cat_fixed;
                    }
                }
            }
        }
        $cache[$product_id] = $rates;
        return $rates;
    }

}
/**
 * A commission rate returned by the "wcusage_product_commission_rates" filter, in
 * the form the rate checks expect.
 *
 * Those checks test `!= ""`, and on PHP 7 a number 0 equals "", so a filter
 * returning 0 would read as "no rate". Numbers become strings; strings are kept
 * exactly as they are.
 *
 * @param mixed $value Rate.
 *
 * @return string|mixed
 */
if ( !function_exists( 'wcusage_normalise_filtered_rate' ) ) {
    function wcusage_normalise_filtered_rate(  $value  ) {
        if ( is_int( $value ) || is_float( $value ) ) {
            return (string) $value;
        }
        if ( null === $value || false === $value ) {
            return "";
        }
        return $value;
    }

}
/*
 * Make order meta lower case if certain meta
 *
 * @param int $orderid
 *
 * @return mixed
 *
 */
function wcusage_order_meta_lowercase(  $key, $value  ) {
    if ( $key == "wcusage_referrer_coupon" || $key == "lifetime_affiliate_coupon_referrer" ) {
        if ( $value ) {
            $value = strtolower( $value );
        }
    }
    return sanitize_text_field( $value );
}

/**
 * Deletes the order meta data
 *
 * @param int $orderid
 *
 * @return mixed
 *
 */
if ( !function_exists( 'wcusage_delete_order_meta' ) ) {
    function wcusage_delete_order_meta(  $order_id, $item = ''  ) {
        if ( !$order_id || !$item ) {
            return;
        }
        $order = wc_get_order( $order_id );
        if ( !$order instanceof WC_Order ) {
            return;
        }
        // meta_exists(), not the value. A key holding "0" is still a key, and reading it
        // back through wcusage_order_meta() json_decodes "0" to int 0, so the old
        // !empty() guard quietly left those rows behind - and loaded the whole order a
        // second time to decide. wcusage_delete_order_meta_bulk() has always used
        // meta_exists(), so the two helpers disagreed on the same input.
        if ( !$order->meta_exists( $item ) ) {
            return;
        }
        $order->delete_meta_data( $item );
        // save_meta_data(), not save(). Nothing but meta has changed, and a full save
        // fires woocommerce_update_order and everything hooked to it - measured at 58
        // queries per delete against 7 for the meta-only save.
        $order->save_meta_data();
    }

}
/**
 * Deletes several order meta keys in one load and one save.
 *
 * Order meta does NOT live in the post meta table once High-Performance Order
 * Storage is on, so delete_post_meta() silently does nothing for an order there
 * - it reports success while the value stays exactly where it was. Anything
 * clearing order meta has to go through the order object.
 *
 * @param int   $order_id
 * @param array $keys
 *
 */
if ( !function_exists( 'wcusage_delete_order_meta_bulk' ) ) {
    function wcusage_delete_order_meta_bulk(  $order_id, $keys = array()  ) {
        if ( !$order_id || empty( $keys ) || !is_array( $keys ) ) {
            return;
        }
        $order = wc_get_order( $order_id );
        if ( !$order instanceof WC_Order ) {
            return;
        }
        $changed = false;
        foreach ( $keys as $key ) {
            if ( !$key ) {
                continue;
            }
            if ( $order->meta_exists( $key ) ) {
                $order->delete_meta_data( $key );
                $changed = true;
            }
        }
        if ( $changed ) {
            // Meta only - see wcusage_delete_order_meta() for why this is not save().
            $order->save_meta_data();
        }
    }

}
/**
 * The one coupon on an order that owns the order's commission.
 *
 * An order's commission is saved in order-scoped meta ("wcusage_stats",
 * "wcusage_total_commission", "wcusage_commission_summary" ...) rather than per
 * coupon, so where several coupons are stacked on one order only one of them can
 * be the author of those values. Every caller that loops an order's coupons - the
 * new-order hook, refunds, payouts, the all-time stats - used to let each coupon
 * overwrite them in turn, so the last coupon applied won.
 *
 * That mattered because a coupon with no affiliate assigned still calculates a
 * commission: its rate falls back to the shop-wide default. Stacking an ordinary
 * coupon after an affiliate's own therefore replaced the affiliate's rate with the
 * default one, and the order was saved paying the wrong amount.
 *
 * Preference order: the lifetime referrer, then a manually set referrer coupon
 * (both already documented as overriding everything else), then the first coupon
 * that actually has an affiliate assigned, then the first coupon.
 *
 * @param int|WC_Order $order_id
 *
 * @return string Coupon code, or "" when there is nothing to choose between.
 *
 */
if ( !function_exists( 'wcusage_get_order_commission_coupon' ) ) {
    function wcusage_get_order_commission_coupon(  $order_id  ) {
        if ( $order_id instanceof WC_Order ) {
            $order_id = $order_id->get_id();
        }
        if ( !$order_id ) {
            return "";
        }
        $order = wc_get_order( $order_id );
        if ( !$order instanceof WC_Order ) {
            return "";
        }
        // Read straight off the order rather than through wcusage_order_meta(), which
        // runs values through json_decode() and so hands back an int for a numeric
        // coupon code such as "2025". This is also the one and only wc_get_order()
        // call the lookup needs - it runs on every recalculation.
        $coupon_code = $order->get_meta( 'lifetime_affiliate_coupon_referrer', true );
        if ( !$coupon_code ) {
            $coupon_code = $order->get_meta( 'wcusage_referrer_coupon', true );
        }
        if ( !$coupon_code ) {
            $order_coupons = $order->get_coupon_codes();
            if ( !empty( $order_coupons ) ) {
                // Only a coupon with an affiliate assigned to it can pay anyone, so
                // one without an affiliate must never decide the order's commission.
                foreach ( $order_coupons as $order_coupon_code ) {
                    $coupon_info = wcusage_get_coupon_info( $order_coupon_code );
                    if ( !empty( $coupon_info[1] ) && get_userdata( $coupon_info[1] ) ) {
                        $coupon_code = $order_coupon_code;
                        break;
                    }
                }
                // No affiliate coupon on the order at all - keep the previous
                // behaviour of the first coupon standing for the order.
                if ( !$coupon_code ) {
                    $coupon_code = reset( $order_coupons );
                }
            }
        }
        // Coupon codes are compared as strings, and wcusage_coupon_codes_match()
        // rejects anything that is not one.
        if ( !is_scalar( $coupon_code ) ) {
            return "";
        }
        return (string) $coupon_code;
    }

}
/**
 * Whether a coupon is the one allowed to write an order's commission meta.
 *
 * See wcusage_get_order_commission_coupon(). Coupons that lose are still
 * calculated and still keep their own all-time statistics - they just no longer
 * overwrite what the owning coupon saved on the order itself.
 *
 * @param int|WC_Order $order_id
 * @param string $coupon_code
 *
 * @return bool
 *
 */
if ( !function_exists( 'wcusage_coupon_owns_order_commission' ) ) {
    function wcusage_coupon_owns_order_commission(  $order_id, $coupon_code  ) {
        // Callers read the code straight out of order meta, which can hand back an
        // int for a numeric coupon code - see wcusage_get_order_commission_coupon().
        if ( !is_scalar( $coupon_code ) ) {
            return true;
        }
        $coupon_code = (string) $coupon_code;
        $owner = wcusage_get_order_commission_coupon( $order_id );
        // Nothing to choose between: an order with no coupons on it at all is still
        // calculated (lifetime commission, manually assigned referrers), and must
        // still be able to save what it worked out.
        if ( !$owner ) {
            return true;
        }
        // Some read-only screens calculate an order without naming a coupon at all.
        // That falls back to the shop-wide default rate and no affiliate, so it must
        // not be saved over an order that does have an affiliate's coupon on it.
        if ( $coupon_code === "" ) {
            return false;
        }
        return wcusage_coupon_codes_match( $owner, $coupon_code );
    }

}
/**
 * Whether more than one coupon can ever hold a commission amount against an order.
 *
 * Every caller that records commission - granted, pending or all-time - processes the
 * lifetime coupon, else the referrer coupon, else every coupon on the order, and the
 * admin's "change the affiliate" screens remove one while adding another, so a
 * referrer counts even when it is not applied to the order itself.
 *
 * The per-coupon meta keys exist only to tell those coupons apart. With a single
 * possible holder there is nothing to tell apart: that coupon owns the order's
 * commission by definition (this is the same priority order as
 * wcusage_get_order_commission_coupon()), so the order-scoped key already holds its
 * figure and every read falls back to it. Writing a per-coupon copy as well would
 * leave a permanent duplicate row on every ordinary single-coupon order in the shop.
 *
 * Only the write side asks - reads fall back on their own - so being conservative
 * here (anything unrecognised counts as ambiguous) can never lose an amount, it only
 * writes a row that goes unread.
 *
 * @param int|WC_Order $order
 * @param string       $coupon_code
 *
 * @return bool
 *
 */
if ( !function_exists( 'wcusage_order_has_multiple_commission_coupons' ) ) {
    function wcusage_order_has_multiple_commission_coupons(  $order, $coupon_code  ) {
        if ( !$order instanceof WC_Order ) {
            $order = wc_get_order( $order );
        }
        if ( !$order instanceof WC_Order ) {
            return true;
        }
        $holders = $order->get_coupon_codes();
        // Read straight off the order, not through wcusage_order_meta(), which runs
        // values through json_decode() and hands back an int for a numeric code.
        foreach ( array('lifetime_affiliate_coupon_referrer', 'wcusage_referrer_coupon') as $referrer_key ) {
            $referrer = $order->get_meta( $referrer_key, true );
            if ( is_scalar( $referrer ) && (string) $referrer !== '' ) {
                $holders[] = (string) $referrer;
            }
        }
        $unique = array();
        foreach ( $holders as $holder ) {
            if ( !is_scalar( $holder ) || (string) $holder === '' ) {
                continue;
            }
            $unique[( function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( (string) $holder ) : strtolower( (string) $holder ) )] = true;
        }
        if ( count( $unique ) !== 1 ) {
            return true;
        }
        // The one holder has to be this coupon. Anything else - a referrer being
        // assigned for the first time, say - is a second holder the order does not
        // know about yet, and its own amount has to be recorded separately.
        $own = ( function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( (string) $coupon_code ) : strtolower( (string) $coupon_code ) );
        return !isset( $unique[$own] );
    }

}
/**
 * Gets an order's saved commission, combining every part of it.
 *
 * The calculation splits an order's commission across separate meta keys:
 * "wcusage_total_commission" (the percentage part only), "wcusage_fixed_order_commission"
 * (the fixed amount per order) and "wcusage_product_commission" (the fixed amount per
 * product). Reading only the first shows less than the affiliate actually earned, and
 * shows nothing at all where commission is a fixed amount with no percentage, since that
 * key is not written when the percentage part is zero.
 *
 * "wcusage_stats" already stores the three combined, so it is used when available, with
 * the individual keys as the fallback. The fallback finishes with the same capping,
 * filtering and rounding wcusage_calculate_order_data() applies before it writes
 * "wcusage_stats", so the two paths cannot report different amounts for one order.
 *
 * @param int  $order_id
 * @param bool $respect_status Return 0 for cancelled/refunded/failed orders, matching
 *                             wcusage_calculate_order_data() and the affiliate dashboard.
 *
 * @return float
 *
 */
if ( !function_exists( 'wcusage_get_order_saved_commission' ) ) {
    function wcusage_get_order_saved_commission(  $order_id, $respect_status = true  ) {
        if ( !$order_id ) {
            return 0;
        }
        $order = wc_get_order( $order_id );
        if ( $respect_status ) {
            if ( $order && is_a( $order, 'WC_Order' ) ) {
                $status = $order->get_status();
                if ( $status == "refunded" || $status == "cancelled" || $status == "failed" ) {
                    return 0;
                }
            }
        }
        $stats = wcusage_order_meta( $order_id, 'wcusage_stats', true );
        if ( is_array( $stats ) && isset( $stats['commission'] ) && $stats['commission'] !== "" ) {
            return (float) $stats['commission'];
        }
        // "wcusage_stats" is in the base currency. Of the parts, the percentage is saved in
        // the order's currency and the fixed amounts in the base, so it is converted first.
        $commission = (float) wcusage_order_meta( $order_id, 'wcusage_total_commission', true );
        if ( $commission && $order instanceof WC_Order ) {
            $commission = (float) wcusage_convert_order_value_to_currency( $order, $commission );
        }
        $commission += (float) wcusage_order_meta( $order_id, 'wcusage_fixed_order_commission', true );
        $commission += (float) wcusage_order_meta( $order_id, 'wcusage_product_commission', true );
        // The three keys hold the raw parts. "wcusage_stats" holds them capped, filtered
        // and rounded, so the fallback has to repeat that or an order whose commission
        // exceeds the per-order maximum would be reported above the cap purely because
        // its saved stats happened to be missing.
        $max_commission = wcusage_get_setting_value( 'wcusage_field_order_max_commission', '' );
        if ( $max_commission && $commission > (float) $max_commission ) {
            $commission = (float) $max_commission;
        }
        if ( $commission && has_filter( 'wcusage_calculate_edit_commission' ) ) {
            // Resolved the same way, and in the same order of preference, as the paths
            // that credit the commission - the coupon that owns the order's commission.
            // Only looked up when something is actually listening, so the ordinary case
            // stays a plain meta read - this runs per row on the referrals list and its
            // CSV export.
            $coupon_code = wcusage_get_order_commission_coupon( $order_id );
            $couponid = 0;
            $couponuser = 0;
            if ( $coupon_code ) {
                $coupon_info = wcusage_get_coupon_info( $coupon_code );
                $couponuser = ( isset( $coupon_info[1] ) ? $coupon_info[1] : 0 );
                $couponid = ( isset( $coupon_info[2] ) ? $coupon_info[2] : 0 );
            }
            // "saved": the order's whole commission, rebuilt from its saved parts. See the
            // "total" call in wcusage_calculate_order_data() for why the figure is named.
            $commission = apply_filters(
                'wcusage_calculate_edit_commission',
                $commission,
                $order_id,
                $couponid,
                $couponuser,
                'saved'
            );
        }
        return (float) wcusage_round_commission_amount( $commission, 2 );
    }

}
/**
 * Check if commission disabled for coupon id
 *
 * @param int $coupon_id
 *
 * @return mixed
 *
 */
function wcusage_coupon_disable_commission(  $coupon_id  ) {
    if ( $coupon_id == 0 ) {
        return false;
    }
    $wcusage_field_show_commission = wcusage_get_setting_value( 'wcusage_field_show_commission', '1' );
    if ( !$wcusage_field_show_commission ) {
        return true;
    }
    $disable_non_affiliate = wcusage_get_setting_value( 'wcusage_field_commission_disable_non_affiliate', '0' );
    if ( $disable_non_affiliate ) {
        $wcu_select_coupon_user = get_post_meta( $coupon_id, 'wcu_select_coupon_user', true );
        $user = get_userdata( $wcu_select_coupon_user );
        if ( !$user ) {
            return true;
        }
        if ( !$wcu_select_coupon_user ) {
            return true;
        } else {
            return false;
        }
    } else {
        return false;
    }
}

/**
 * Coupon discount types that are a gift card or store credit balance being spent,
 * rather than a discount the shop is giving away.
 *
 * @return string[]
 *
 */
if ( !function_exists( 'wcusage_get_gift_card_coupon_types' ) ) {
    function wcusage_get_gift_card_coupon_types() {
        /**
         * Filters the coupon discount types that count as gift cards / store credit.
         *
         * @param string[] $types "store_credit" (WebToffee Smart Coupons) and
         *                        "smart_coupon" (WooCommerce Smart Coupons) by default.
         */
        $types = apply_filters( 'wcusage_gift_card_coupon_types', array('store_credit', 'smart_coupon') );
        return ( is_array( $types ) ? array_values( array_filter( array_map( 'strval', $types ) ) ) : array() );
    }

}
/**
 * With gift cards treated as a payment, spend them after every discount coupon.
 *
 * WooCommerce applies cart coupons in order of type: fixed product, then percent,
 * then fixed cart, and any type it does not know - which is what gift card types
 * are - before all of them. A gift card spent first leaves nothing for a % coupon
 * to come off once it covers the whole price, so the customer loses the affiliate
 * coupon's discount and spends that much more of their balance, and the order no
 * longer shows the discount commission is meant to leave out. Applying the gift
 * card last is how store credit is normally spent: on what is left to pay.
 *
 * Only while "Treat gift card & store credit coupons as a payment" is on, so the
 * checkout is not changed for shops that have not chosen it.
 *
 * @param int|float $sort   Position WooCommerce or another plugin gave the coupon.
 * @param WC_Coupon $coupon Coupon.
 *
 * @return int|float
 *
 */
add_filter(
    'woocommerce_coupon_sort',
    'wcusage_sort_gift_card_coupons_last',
    20,
    2
);
if ( !function_exists( 'wcusage_sort_gift_card_coupons_last' ) ) {
    function wcusage_sort_gift_card_coupons_last(  $sort, $coupon  ) {
        if ( !$coupon instanceof WC_Coupon || !wcusage_get_setting_value( 'wcusage_field_commission_gift_cards_payment', '0' ) ) {
            return $sort;
        }
        $type = (string) $coupon->get_discount_type();
        $is_gift_card = in_array( $type, wcusage_get_gift_card_coupon_types(), true );
        /** This filter is documented in wcusage_get_order_gift_card_discounts(). */
        $is_gift_card = (bool) apply_filters(
            'wcusage_is_gift_card_coupon',
            $is_gift_card,
            (string) $coupon->get_code(),
            $type,
            null
        );
        if ( !$is_gift_card ) {
            return $sort;
        }
        // After WooCommerce's own types (up to 3) and other plugins' sort
        // priorities, keeping a later position a plugin has already given it.
        return ( is_numeric( $sort ) ? max( $sort, 1000 ) : 1000 );
    }

}
/**
 * The discount type a coupon had when it was applied to an order.
 *
 * Read from the order's own coupon line first, so it still answers once the coupon
 * has been edited, used up or deleted - which is what happens to a gift card.
 *
 * @param WC_Order_Item_Coupon $coupon_item
 *
 * @return string Empty when it cannot be told.
 *
 */
if ( !function_exists( 'wcusage_get_order_coupon_item_type' ) ) {
    function wcusage_get_order_coupon_item_type(  $coupon_item  ) {
        if ( !$coupon_item instanceof WC_Order_Item_Coupon ) {
            return '';
        }
        // WooCommerce 8.7+: [ id, code, type, amount ], with the type left out (null)
        // for a "fixed_cart" coupon.
        $coupon_info = $coupon_item->get_meta( 'coupon_info', true );
        if ( is_string( $coupon_info ) && $coupon_info !== '' ) {
            $coupon_info = json_decode( $coupon_info, true );
            if ( is_array( $coupon_info ) ) {
                return ( !empty( $coupon_info[2] ) ? (string) $coupon_info[2] : 'fixed_cart' );
            }
        }
        // Before 8.7: the whole coupon.
        $coupon_data = $coupon_item->get_meta( 'coupon_data', true );
        if ( is_object( $coupon_data ) ) {
            $coupon_data = (array) $coupon_data;
        }
        if ( is_array( $coupon_data ) && !empty( $coupon_data['discount_type'] ) ) {
            return (string) $coupon_data['discount_type'];
        }
        // Neither saved: ask the coupon itself, if it is still there.
        $code = (string) $coupon_item->get_code();
        if ( $code !== '' ) {
            $coupon = new WC_Coupon($code);
            if ( $coupon->get_id() || $coupon->get_virtual() ) {
                return (string) $coupon->get_discount_type();
            }
        }
        return '';
    }

}
/**
 * The gift card / store credit coupons spent on an order, and how much of each
 * product line's discount they account for.
 *
 * A gift card applied as a coupon lowers the line totals exactly like a discount
 * does, so the order alone cannot tell the two apart. WooCommerce saves what each
 * coupon took off the order, but not which lines it took it from, so the gift card
 * amount is shared across the lines in proportion to each line's discount. That is
 * exact whenever every line earns the same rate.
 *
 * Only what actually came off the lines is counted: a plugin that takes its credit
 * off the order total after tax (and leaves the lines alone) reports nothing here,
 * because that credit never reduced the value commission is worked out on.
 *
 * Does not look at any setting - callers decide what to do with the answer.
 *
 * @param WC_Order $order
 *
 * @return array {
 *     @type string[] $codes     Gift card / store credit coupon codes on the order.
 *     @type float    $total     What they took off the product lines, before tax.
 *     @type float    $total_tax The tax on that.
 *     @type array[]  $lines     Order item ID => array( 'amount' => float, 'tax' => float ).
 * }
 *
 */
if ( !function_exists( 'wcusage_get_order_gift_card_discounts' ) ) {
    function wcusage_get_order_gift_card_discounts(  $order  ) {
        $result = array(
            'codes'     => array(),
            'total'     => 0.0,
            'total_tax' => 0.0,
            'lines'     => array(),
        );
        if ( !$order instanceof WC_Order ) {
            return $result;
        }
        $coupon_items = $order->get_items( 'coupon' );
        if ( empty( $coupon_items ) ) {
            return $result;
        }
        $gift_card_types = wcusage_get_gift_card_coupon_types();
        // WebToffee Smart Coupons also names the credit codes it spent on the order
        // (code => amount), which identifies them whatever their coupon type says.
        $credit_codes = array();
        $wt_store_credit_used = $order->get_meta( 'wt_store_credit_used' );
        if ( is_array( $wt_store_credit_used ) ) {
            foreach ( array_keys( $wt_store_credit_used ) as $credit_code ) {
                if ( is_string( $credit_code ) && $credit_code !== '' ) {
                    $credit_codes[] = $credit_code;
                }
            }
        }
        $gift_card_discount = 0.0;
        $other_discount = 0.0;
        foreach ( $coupon_items as $coupon_item ) {
            $code = (string) $coupon_item->get_code();
            $type = wcusage_get_order_coupon_item_type( $coupon_item );
            $is_gift_card = in_array( $type, $gift_card_types, true );
            if ( !$is_gift_card ) {
                foreach ( $credit_codes as $credit_code ) {
                    if ( wcusage_coupon_codes_match( $credit_code, $code ) ) {
                        $is_gift_card = true;
                        break;
                    }
                }
            }
            /**
             * Filters whether a coupon on an order is a gift card / store credit
             * balance being spent, for plugins that cannot be told by coupon type.
             *
             * @param bool          $is_gift_card
             * @param string        $code  Coupon code.
             * @param string        $type  Discount type it had when applied ("" if unknown).
             * @param WC_Order|null $order Order. Null in the cart, where it decides
             *                             whether the coupon is applied after the others
             *                             (see wcusage_sort_gift_card_coupons_last()).
             */
            $is_gift_card = (bool) apply_filters(
                'wcusage_is_gift_card_coupon',
                $is_gift_card,
                $code,
                $type,
                $order
            );
            if ( $is_gift_card ) {
                $result['codes'][] = $code;
                $gift_card_discount += (float) $coupon_item->get_discount();
            } else {
                $other_discount += (float) $coupon_item->get_discount();
            }
        }
        if ( $gift_card_discount <= 0 ) {
            return $result;
        }
        // What the coupons took off each product line between them.
        $line_discounts = array();
        $lines_discount = 0.0;
        foreach ( $order->get_items() as $item_id => $item ) {
            $line_discount = (float) $item->get_subtotal() - (float) $item->get_total();
            if ( $line_discount <= 0 ) {
                continue;
            }
            $line_discounts[$item_id] = array(
                'amount' => $line_discount,
                'tax'    => max( 0, (float) $item->get_subtotal_tax() - (float) $item->get_total_tax() ),
            );
            $lines_discount += $line_discount;
        }
        // Whatever the ordinary coupons do not explain is the gift cards' part, and it
        // can be no more than they were worth. Each line and each coupon is rounded to
        // the cent on its own, hence the tolerance.
        $tolerance = 0.01 * (count( $line_discounts ) + count( $coupon_items ));
        $on_lines = $lines_discount - $other_discount;
        if ( $lines_discount <= 0 || $on_lines < $tolerance ) {
            return $result;
        }
        if ( $on_lines > $gift_card_discount - $tolerance ) {
            $on_lines = $gift_card_discount;
        }
        $share = min( 1, $on_lines / $lines_discount );
        foreach ( $line_discounts as $item_id => $line_discount ) {
            $result['lines'][$item_id] = array(
                'amount' => $line_discount['amount'] * $share,
                'tax'    => $line_discount['tax'] * $share,
            );
            $result['total'] += $line_discount['amount'] * $share;
            $result['total_tax'] += $line_discount['tax'] * $share;
        }
        return $result;
    }

}
/**
 * What has been refunded on each line item of an order.
 *
 * A refund's line points at the order line it refunds ("_refunded_item_id"), and that
 * is what ties the two together here. They used to be matched on the product ID,
 * which goes wrong in two ways: a refunded variation carries its parent's ID as the
 * product ID, so a comparison against the variation ID never matched and the refund
 * was ignored, and two lines for the same product (sibling variations compared on the
 * parent ID) each had the other's refund taken off as well.
 *
 * A refund line with no such pointer is given to the first order line holding the
 * same variation or product.
 *
 * @param WC_Order $order
 *
 * @return array Order item ID => array( 'qty', 'total', 'tax' ), all positive numbers.
 *               Only lines with something refunded are listed.
 *
 */
if ( !function_exists( 'wcusage_get_order_refunded_lines' ) ) {
    function wcusage_get_order_refunded_lines(  $order  ) {
        $refunded = array();
        if ( !$order instanceof WC_Order ) {
            return $refunded;
        }
        $refunds = $order->get_refunds();
        if ( empty( $refunds ) ) {
            return $refunded;
        }
        $order_items = null;
        foreach ( $refunds as $refund ) {
            foreach ( $refund->get_items() as $refund_item ) {
                $item_id = absint( $refund_item->get_meta( '_refunded_item_id', true ) );
                if ( !$item_id ) {
                    if ( null === $order_items ) {
                        $order_items = $order->get_items();
                    }
                    $refund_product = ( $refund_item->get_variation_id() ? $refund_item->get_variation_id() : $refund_item->get_product_id() );
                    foreach ( $order_items as $order_item_id => $order_item ) {
                        $order_product = ( $order_item->get_variation_id() ? $order_item->get_variation_id() : $order_item->get_product_id() );
                        if ( $refund_product && $order_product == $refund_product ) {
                            $item_id = $order_item_id;
                            break;
                        }
                    }
                }
                if ( !$item_id ) {
                    continue;
                }
                if ( !isset( $refunded[$item_id] ) ) {
                    $refunded[$item_id] = array(
                        'qty'   => 0,
                        'total' => 0,
                        'tax'   => 0,
                    );
                }
                $refunded[$item_id]['qty'] += abs( (float) $refund_item->get_quantity() );
                $refunded[$item_id]['total'] += abs( (float) $refund_item->get_total() );
                $refunded[$item_id]['tax'] += abs( (float) $refund_item->get_total_tax() );
            }
        }
        return $refunded;
    }

}
/**
 * Gets the order totals based on settings for an order ID
 *
 * @param int $orderid
 *
 * @return mixed
 *
 */
if ( !function_exists( 'wcusage_get_order_totals' ) ) {
    function wcusage_get_order_totals(  $orderid  ) {
        // Callers that already hold the order hand the object in. Keep it: this
        // used to reduce it to an ID and immediately load the order again, which
        // is one of the ways a single order got read several times per loop pass.
        $order = ( $orderid instanceof WC_Order ? $orderid : null );
        if ( $order ) {
            $orderid = $order->get_id();
        }
        // Static cache to avoid recalculating totals for the same order
        static $order_totals_cache = array();
        if ( isset( $order_totals_cache[$orderid] ) ) {
            return $order_totals_cache[$orderid];
        }
        // Check if order ID is valid
        if ( !is_numeric( $orderid ) ) {
            return [
                'error' => 'Invalid order ID',
            ];
        }
        if ( !$order ) {
            $order = wc_get_order( $orderid );
        }
        // Check if order object is valid
        if ( !$order instanceof WC_Order ) {
            return [
                'error' => 'Invalid order object',
            ];
        }
        // Retrieve settings
        $wcusage_show_tax = wcusage_get_setting_value( 'wcusage_field_show_tax', '' );
        $commission_include_shipping = wcusage_get_setting_value( 'wcusage_field_commission_include_shipping', '0' );
        // Get order items
        $items = $order->get_items();
        // Get order totals
        $get_total = $order->get_total();
        $get_total_tax = $order->get_total_tax();
        // Get order discounts
        $total_discount = $order->get_total_discount();
        // Get order tax
        $total_tax = ( $wcusage_show_tax ? 0 : $get_total_tax );
        $remove_tax = wcusage_get_tax_to_remove( $orderid );
        // Gift card / store credit coupons, when they count as payment: their part
        // of each line's discount is not a discount at all (see below).
        $gift_card_lines = array();
        $gift_card_discount = 0;
        if ( wcusage_get_setting_value( 'wcusage_field_commission_gift_cards_payment', '0' ) ) {
            $gift_card_discounts = wcusage_get_order_gift_card_discounts( $order );
            $gift_card_lines = $gift_card_discounts['lines'];
        }
        // Get order refunds, by the line each one was made against
        $refunded_lines = wcusage_get_order_refunded_lines( $order );
        $refunded_quantity = 0;
        foreach ( $items as $item_id => $item ) {
            $line_gift_card = ( isset( $gift_card_lines[$item_id] ) ? $gift_card_lines[$item_id] : null );
            $line_subtotal = $item->get_subtotal();
            $line_total = $item->get_total();
            $line_subtotal_tax = $item->get_subtotal_tax();
            $line_total_tax = $item->get_total_tax();
            $line_discount = (float) $line_total - (float) $line_subtotal;
            // (Negative number)
            $quantity = $item->get_quantity();
            $line_discount_per_item = ( $quantity > 0 ? (float) $line_discount / (float) $quantity : 0 );
            $line_discount_tax = (float) $line_total_tax - (float) $line_subtotal_tax;
            // (Negative number)
            // Get Refunded Quantity
            $refunded_quantity = ( isset( $refunded_lines[$item_id] ) ? $refunded_lines[$item_id]['qty'] : 0 );
            $refunded_discount = $line_discount_per_item * $refunded_quantity;
            $refunded_discount_tax = $line_discount_tax * $refunded_quantity;
            // The gift card's part of this line, for the items that were not refunded.
            if ( $line_gift_card ) {
                $line_gift_card_kept = ( $quantity > 0 ? max( 0, ((float) $quantity - (float) $refunded_quantity) / (float) $quantity ) : 1 );
                $line_gift_card_amount = (float) $line_gift_card['amount'];
                if ( $wcusage_show_tax == 1 ) {
                    $line_gift_card_amount += (float) $line_gift_card['tax'];
                }
                $gift_card_discount += $line_gift_card_amount * $line_gift_card_kept;
            }
            // How many of this item in order
            $line_items = $item->get_quantity();
            $refunded_tax = 0;
            if ( $refunded_quantity > 0 ) {
                if ( $line_items > 1 ) {
                    $refunded_tax = (float) $line_total_tax / (float) $line_items;
                    $total_discount += (float) $refunded_discount / (float) $line_items;
                } else {
                    $refunded_tax = $line_total_tax;
                    $total_discount += $refunded_discount;
                }
                $refunded_tax = $refunded_tax * $refunded_quantity;
            } else {
                $refunded_tax = 0;
            }
            if ( !$wcusage_show_tax ) {
                $total_tax -= $refunded_tax;
            }
        }
        // Get order shipping
        $shipping = ( $commission_include_shipping ? 0 : $order->get_total_shipping() );
        // Check if tax is included in the order total
        if ( $wcusage_show_tax == 1 ) {
            $total_discount += $order->get_discount_tax();
        }
        // Calculate tax percentage and refunds
        $taxpercent = ( $get_total > 0 ? (float) $get_total_tax / (float) $get_total : 0 );
        $ordertotalrefunded = $order->get_total_refunded();
        // Calculate final order total
        $ordertotal = (float) $get_total + (float) $total_discount - (float) $shipping - (float) $total_tax - (float) $remove_tax - (float) $ordertotalrefunded;
        // A gift card spent on the order is how part of it was paid, not a discount.
        // The total before discounts above is unchanged by that; only what counts
        // as discount is, and so the discounted total it leaves.
        if ( $gift_card_discount > 0 ) {
            $total_discount = max( 0, (float) $total_discount - (float) $gift_card_discount );
        }
        $ordertotaldiscounted = $ordertotal - (float) $total_discount;
        // Format totals
        $ordertotal = number_format(
            (float) $ordertotal,
            2,
            '.',
            ''
        );
        $ordertotaldiscounted = number_format(
            (float) $ordertotaldiscounted,
            2,
            '.',
            ''
        );
        // Return totals
        $result = [
            'total_discount'       => $total_discount,
            'ordertotal'           => $ordertotal,
            'ordertotaldiscounted' => $ordertotaldiscounted,
            'total_shipping'       => $shipping,
        ];
        $order_totals_cache[$orderid] = $result;
        return $result;
    }

}
/**
 * Calculates all the order data for a order ID, including commission, based on settings.
 *
 * @param int $orderid
 * @param string $coupon_code
 * @param bool $refresh
 * @param bool $use_saved
 * @param bool $force_update
 *
 * @return array
 *
 */
/**
 * Drop an order's figures from wcusage_calculate_order_data()'s cache.
 *
 * That cache lasts for the rest of the request, so code that changes what an
 * order's commission is mid-request - the migration tool crediting it to an
 * affiliate, for one - calls this, or a later calculation in the same request
 * would hand back the figures from before the change.
 *
 * @param int $order_id
 */
if ( !function_exists( 'wcusage_forget_order_calculation' ) ) {
    function wcusage_forget_order_calculation(  $order_id  ) {
        $order_id = absint( $order_id );
        if ( $order_id ) {
            $GLOBALS['wcusage_forget_order_calculations'][$order_id] = true;
        }
    }

}
if ( !function_exists( 'wcusage_calculate_order_data' ) ) {
    function wcusage_calculate_order_data(
        $orderid,
        $coupon_code,
        $refresh = "1",
        $use_saved = "0",
        $force_update = "0"
    ) {
        // Callers that already hold the order hand the object in; keep it rather than
        // reducing it to an ID and reloading the order further down.
        $order = ( $orderid instanceof WC_Order ? $orderid : null );
        if ( $order ) {
            $orderid = $order->get_id();
        }
        // Use static cache for this request - no database writes
        static $calculation_cache = array();
        // Orders whose commission changed since they were cached (see
        // wcusage_forget_order_calculation()) are worked out again.
        if ( !empty( $GLOBALS['wcusage_forget_order_calculations'] ) ) {
            foreach ( array_keys( $GLOBALS['wcusage_forget_order_calculations'] ) as $forget_id ) {
                foreach ( array_keys( $calculation_cache ) as $cached_key ) {
                    if ( 0 === strpos( (string) $cached_key, $forget_id . '_' ) ) {
                        unset($calculation_cache[$cached_key]);
                    }
                }
            }
            $GLOBALS['wcusage_forget_order_calculations'] = array();
        }
        if ( !$force_update ) {
            $cache_key = $orderid . '_' . md5( $coupon_code . $refresh . $use_saved );
            if ( isset( $calculation_cache[$cache_key] ) ) {
                return $calculation_cache[$cache_key];
            }
        }
        if ( isset( $coupon_code ) ) {
            $getcoupon = wcusage_get_coupon_info( $coupon_code );
            if ( isset( $getcoupon[1] ) ) {
                $couponuser = $getcoupon[1];
            } else {
                $couponuser = "";
            }
            if ( isset( $getcoupon[2] ) ) {
                $couponid = $getcoupon[2];
            } else {
                $couponid = "";
            }
        } else {
            $couponuser = "";
            $couponid = "";
        }
        if ( !$order ) {
            $order = wc_get_order( $orderid );
        }
        // if is order
        if ( $order instanceof WC_Order ) {
            $save_order_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_order_commission_meta', '1' );
            $never_update_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_never_update_commission_meta', '0' );
            if ( !$save_order_commission_meta && !$never_update_commission_meta ) {
                wcusage_delete_order_meta( $orderid, 'wcusage_commission_summary' );
                wcusage_delete_order_meta( $orderid, 'wcusage_stats' );
                wcusage_delete_order_meta( $orderid, 'wcu_mla_commission' );
            }
            $get_affstats = wcusage_order_meta( $orderid, 'wcusage_stats', true );
            if ( is_array( $get_affstats ) && !empty( $get_affstats ) && !empty( $get_affstats['order'] ) && $get_affstats['order'] > 0 && !empty( $get_affstats['commission'] ) && $get_affstats['commission'] > 0 && !$refresh && !$force_update && $use_saved && $save_order_commission_meta && ((string) $coupon_code === '' || wcusage_coupon_owns_order_commission( $orderid, $coupon_code )) ) {
                $commission_summary = wcusage_order_meta( $orderid, 'wcusage_commission_summary', true );
                $totalorders = ( $get_affstats['order'] ?: 0 );
                $totalordersexcl = ( $get_affstats['orderexcl'] ?: 0 );
                $totaldiscounts = ( $get_affstats['discount'] ?: 0 );
                $totalcommission = ( $get_affstats['commission'] ?: 0 );
                // Return Values
                $return_array = [
                    'totalcommission'    => $totalcommission,
                    'totalorders'        => $totalorders,
                    'totalordersexcl'    => $totalordersexcl,
                    'totaldiscounts'     => $totaldiscounts,
                    'commission_summary' => $commission_summary,
                ];
            } else {
                if ( $refresh != "0" ) {
                    $refresh = 1;
                }
                $wcusage_show_tax = wcusage_get_setting_value( 'wcusage_field_show_tax', '' );
                $wcusage_show_tax_fixed = wcusage_get_setting_value( 'wcusage_field_show_tax_fixed', '0' );
                $totalorders = 0;
                $totaldiscounts = 0;
                $wcusage_get_order_calculate_data = wcusage_get_order_calculate_data(
                    $order,
                    $coupon_code,
                    'orders',
                    $refresh,
                    $force_update
                );
                // One get_refunds() call, not three in the same condition.
                $order_refunds = ( $order instanceof WC_Order ? $order->get_refunds() : array() );
                if ( is_array( $order_refunds ) && sizeof( $order_refunds ) > 0 ) {
                    $wcusage_get_order_calculate_data_refunds = wcusage_get_order_calculate_data(
                        $order,
                        $coupon_code,
                        'refunds',
                        $refresh,
                        $force_update
                    );
                } else {
                    $wcusage_get_order_calculate_data_refunds = array();
                }
                $wcusage_get_order_totals = wcusage_get_order_totals( $order );
                if ( isset( $wcusage_get_order_totals['total_discount'] ) ) {
                    $total_discount = $wcusage_get_order_totals['total_discount'];
                } else {
                    $total_discount = 0;
                }
                // Get Any Fees (Positives) Added
                $wcusage_field_commission_include_fees = wcusage_get_setting_value( 'wcusage_field_commission_include_fees', '0' );
                $fee_total_added = 0;
                if ( !$wcusage_field_commission_include_fees ) {
                    $total_fees = wcusage_get_total_fees( $orderid );
                    if ( isset( $total_fees['fee_total_add'] ) ) {
                        $fee_total_added = $total_fees['fee_total_add'];
                    } else {
                        $fee_total_added = 0;
                    }
                }
                // Get Discount Fees (Negatives) if Enabled
                $wcusage_field_commission_before_discount_custom = wcusage_get_setting_value( 'wcusage_field_commission_before_discount_custom', '0' );
                $fee_total_removed = 0;
                if ( $wcusage_field_commission_before_discount_custom ) {
                    $total_fees = wcusage_get_total_fees( $orderid );
                    $fee_total_removed_tax = 0;
                    if ( $wcusage_show_tax ) {
                        $fee_total_removed_tax = (float) $total_fees['fee_total_remove'] * (float) wcusage_get_order_tax_percent( $orderid );
                    }
                    $fee_total_removed = (float) $total_fees['fee_total_remove'] + (float) $fee_total_removed_tax;
                }
                // Get The Totals
                $ordertotal = 0;
                if ( isset( $wcusage_get_order_totals['ordertotal'] ) ) {
                    $ordertotal = (float) $wcusage_get_order_totals['ordertotal'] - (float) $fee_total_added + (float) $fee_total_removed;
                }
                if ( !$ordertotal || $ordertotal < 0 ) {
                    $ordertotal = 0;
                }
                $ordertotaldiscounted = 0;
                if ( isset( $wcusage_get_order_totals['ordertotaldiscounted'] ) ) {
                    $ordertotaldiscounted = (float) $wcusage_get_order_totals['ordertotaldiscounted'] - (float) $fee_total_added + (float) $fee_total_removed;
                }
                if ( !$ordertotaldiscounted || $ordertotaldiscounted < 0 ) {
                    $ordertotaldiscounted = 0;
                }
                $option_coupon_orders = wcusage_get_setting_value( 'wcusage_field_orders', '10' );
                $affiliate_commission_amount = $wcusage_get_order_calculate_data['affiliate_commission_amount'];
                if ( !$affiliate_commission_amount ) {
                    $affiliate_commission_amount = 0;
                }
                $never_update_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_never_update_commission_meta', '0' );
                $force_refund_recalculation = $force_update && ($order->get_status() == "refunded" || !empty( $order->get_refunds() ));
                if ( $force_refund_recalculation ) {
                    $never_update_commission_meta = 0;
                }
                $current_commission = wcusage_order_meta( $orderid, 'wcusage_total_commission', true );
                if ( !$never_update_commission_meta || !$current_commission ) {
                    $affiliatecommission = (float) $ordertotal * (float) $affiliate_commission_amount;
                } else {
                    $affiliatecommission = $current_commission;
                }
                // Apply rounding mode to percentage-based affiliate commission
                $affiliatecommission = wcusage_round_commission_amount( $affiliatecommission, 2 );
                $totalorders += $ordertotal;
                $totalorders = number_format(
                    (float) $totalorders,
                    2,
                    '.',
                    ''
                );
                $totaldiscounts += $total_discount;
                $totaldiscounts = number_format(
                    (float) $totaldiscounts,
                    2,
                    '.',
                    ''
                );
                $totalordersexcl = $totalorders - $totaldiscounts;
                $totalordersexcl = number_format(
                    (float) $totalordersexcl,
                    2,
                    '.',
                    ''
                );
                $fixed_product_commission_total = 0;
                $totalcommission = 0;
                // Get Refund Totals
                if ( isset( $wcusage_get_order_calculate_data_refunds['totalcommission'] ) ) {
                    $refunds_totalcommission = $wcusage_get_order_calculate_data_refunds['totalcommission'];
                } else {
                    $refunds_totalcommission = 0;
                }
                if ( isset( $wcusage_get_order_calculate_data_refunds['fixed_product_commission_total'] ) ) {
                    $refunds_fixed_product_commission_total = $wcusage_get_order_calculate_data_refunds['fixed_product_commission_total'];
                } else {
                    $refunds_fixed_product_commission_total = 0;
                }
                if ( isset( $wcusage_get_order_calculate_data_refunds['refunded_qty'] ) ) {
                    $refunded_qty = $wcusage_get_order_calculate_data_refunds['refunded_qty'];
                } else {
                    $refunded_qty = "";
                }
                $totalrefundedcommission = (float) $refunds_totalcommission + (float) $refunds_fixed_product_commission_total;
                // Get Totals
                $fixed_order_commission = 0;
                $fixed_product_commission_total = 0;
                if ( $wcusage_get_order_calculate_data['totalcommission'] ) {
                    $totalcommission = $wcusage_get_order_calculate_data['totalcommission'];
                }
                if ( $wcusage_get_order_calculate_data['fixed_order_commission'] ) {
                    $fixed_order_commission = $wcusage_get_order_calculate_data['fixed_order_commission'];
                }
                if ( $wcusage_get_order_calculate_data['fixed_product_commission_total'] ) {
                    $fixed_product_commission_total = $wcusage_get_order_calculate_data['fixed_product_commission_total'];
                }
                // Deduct custom percent
                $deduct_percent_show = wcusage_get_setting_value( 'wcusage_field_affiliate_deduct_percent_show', '0' );
                $deduct_percent = wcusage_get_setting_value( 'wcusage_field_affiliate_deduct_percent', '0' );
                $deduct_percent = (100 - (float) $deduct_percent) / 100;
                if ( $deduct_percent && $deduct_percent_show ) {
                    $ordertotal = $ordertotal * $deduct_percent;
                    $ordertotaldiscounted = $ordertotaldiscounted * $deduct_percent;
                    $totalorders = $totalorders * $deduct_percent;
                    $totaldiscounts = $totaldiscounts * $deduct_percent;
                    $totalordersexcl = $totalordersexcl * $deduct_percent;
                }
                // Currency Conversion
                $enablecurrency = wcusage_get_setting_value( 'wcusage_field_enable_currency', '0' );
                if ( $enablecurrency ) {
                    $wcusage_currency_conversion = wcusage_get_order_saved_currency_rate( $orderid );
                    if ( !empty( $order->get_currency() ) ) {
                        $currencycode = $order->get_currency();
                        $ordertotal = wcusage_calculate_currency( $currencycode, $ordertotal, $wcusage_currency_conversion );
                        $ordertotaldiscounted = wcusage_calculate_currency( $currencycode, $ordertotaldiscounted, $wcusage_currency_conversion );
                        $affiliatecommission = wcusage_calculate_currency( $currencycode, $affiliatecommission, $wcusage_currency_conversion );
                        //$totalrefunds = wcusage_calculate_currency($currencycode, $totalrefunds, $wcusage_currency_conversion);
                        $totalorders = wcusage_calculate_currency( $currencycode, $totalorders, $wcusage_currency_conversion );
                        $totaldiscounts = wcusage_calculate_currency( $currencycode, $totaldiscounts, $wcusage_currency_conversion );
                        $totalordersexcl = wcusage_calculate_currency( $currencycode, $totalordersexcl, $wcusage_currency_conversion );
                        $totalcommission = wcusage_calculate_currency( $currencycode, $totalcommission, $wcusage_currency_conversion );
                        // The refunded percentage commission too: the payouts subtract it from the
                        // converted commission above. The fixed parts are in the base currency already.
                        $refunds_totalcommission = wcusage_calculate_currency( $currencycode, $refunds_totalcommission, $wcusage_currency_conversion );
                    }
                }
                $allstats = [];
                $allstats['order'] = number_format(
                    (float) $ordertotal,
                    2,
                    '.',
                    ''
                );
                $allstats['discount'] = number_format(
                    (float) $totaldiscounts,
                    2,
                    '.',
                    ''
                );
                $all_commission = (float) $totalcommission + (float) $fixed_order_commission + (float) $fixed_product_commission_total;
                $max_commission = wcusage_get_setting_value( 'wcusage_field_order_max_commission', '' );
                if ( $max_commission ) {
                    if ( $all_commission > $max_commission ) {
                        $all_commission = $max_commission;
                    }
                }
                // Filter to edit all_commission
                //
                // The percentage part was already filtered on its own in
                // wcusage_get_order_calculate_data() ("percentage"), and is part of this total
                // ("total"), so the figure is named for callbacks that must only act once per
                // order. The order's totals are passed for the ones that need them - asking
                // this function for them from inside the filter would run it again.
                // An order whose commission is set by other means (an amount imported from
                // another affiliate plugin) is passed through even when none is worked out.
                if ( $all_commission || apply_filters(
                    'wcusage_filter_zero_order_commission',
                    false,
                    $orderid,
                    $couponid
                ) ) {
                    $all_commission = apply_filters(
                        'wcusage_calculate_edit_commission',
                        $all_commission,
                        $orderid,
                        $couponid,
                        $couponuser,
                        'total',
                        array(
                            'totalorders'    => $totalorders,
                            'totaldiscounts' => $totaldiscounts,
                        )
                    );
                }
                // Filter to edit allstats
                // Apply rounding mode to combined commission value
                $allstats['commission'] = wcusage_round_commission_amount( $all_commission, 2 );
                $all_orderexcl = (float) $ordertotal - (float) $totaldiscounts;
                if ( $all_orderexcl < 0 ) {
                    $all_orderexcl = 0;
                }
                $allstats['orderexcl'] = number_format(
                    (float) $all_orderexcl,
                    2,
                    '.',
                    ''
                );
                // Only the coupon that owns this order's commission may save it. Callers
                // loop every coupon on an order, and these keys are order-scoped, so
                // without this a stacked non-affiliate coupon would overwrite the
                // affiliate's amount with one worked out at the shop-wide default rate.
                $owns_order_commission = wcusage_coupon_owns_order_commission( $orderid, $coupon_code );
                if ( $save_order_commission_meta && $owns_order_commission ) {
                    wcusage_update_order_meta(
                        $orderid,
                        'wcusage_stats',
                        $allstats,
                        $force_refund_recalculation
                    );
                }
                $commission_summary = $wcusage_get_order_calculate_data['commission_summary'];
                $get_commission_summary = wcusage_order_meta( $orderid, 'wcusage_commission_summary', true );
                if ( !$get_commission_summary && $save_order_commission_meta && $owns_order_commission ) {
                    wcusage_update_order_meta(
                        $orderid,
                        'wcusage_commission_summary',
                        $commission_summary,
                        $force_refund_recalculation
                    );
                }
                // Return Values
                $return_array = [];
                $return_array['ordertotal'] = $ordertotal;
                $return_array['orderdiscount'] = $total_discount;
                $return_array['ordertotaldiscounted'] = $ordertotaldiscounted;
                $return_array['affiliatecommission'] = $affiliatecommission;
                $return_array['totalorders'] = $totalorders;
                $return_array['totaldiscounts'] = $totaldiscounts;
                $return_array['totalordersexcl'] = $totalordersexcl;
                $return_array['totalcommission'] = $all_commission;
                $return_array['commissionpercentage'] = $wcusage_get_order_calculate_data['option_affiliate'];
                $return_array['affiliate_commission_amount'] = $affiliate_commission_amount;
                $return_array['refund_commission_total'] = $refunds_totalcommission;
                $return_array['refund_commission_product'] = $refunds_fixed_product_commission_total;
                $return_array['refunded_qty'] = $refunded_qty;
                $return_array['fixed_order_commission'] = $fixed_order_commission;
                $return_array['commission_summary'] = $commission_summary;
            }
            // If order status is refunded, cancelled or failed return 0 values
            $order_status = "";
            if ( !empty( $order->get_status() ) ) {
                $order_status = $order->get_status();
            }
            if ( isset( $order_status ) && ($order_status == "refunded" || $order_status == "cancelled" || $order_status == "failed") ) {
                $return_array = [];
                $return_array['ordertotal'] = 0;
                $return_array['orderdiscount'] = 0;
                $return_array['ordertotaldiscounted'] = 0;
                $return_array['affiliatecommission'] = 0;
                $return_array['totalorders'] = 0;
                $return_array['totaldiscounts'] = 0;
                $return_array['totalordersexcl'] = 0;
                $return_array['totalcommission'] = 0;
                $return_array['commissionpercentage'] = 0;
                $return_array['affiliate_commission_amount'] = 0;
                $return_array['refund_commission_total'] = 0;
                $return_array['refund_commission_product'] = 0;
                $return_array['refunded_qty'] = 0;
                $return_array['fixed_order_commission'] = 0;
                $return_array['commission_summary'] = [];
            }
            $return_array = apply_filters(
                'wcusage_get_calculate_order_data',
                $return_array,
                $orderid,
                $coupon_code
            );
            // Store in static cache for this request
            if ( !$force_update ) {
                $cache_key = $orderid . '_' . md5( $coupon_code . $refresh . $use_saved );
                $calculation_cache[$cache_key] = $return_array;
            }
            return $return_array;
        } else {
            $return_array = [];
            return $return_array;
        }
    }

}
/**
 * Centralized rounding for commission amounts, honoring plugin setting.
 * Modes:
 * - standard (default): round half up to N decimals
 * - down: round down (floor/truncate) to N decimals
 */
if ( !function_exists( 'wcusage_round_commission_amount' ) ) {
    function wcusage_round_commission_amount(  $amount, $decimals = 2  ) {
        $mode = wcusage_get_setting_value( 'wcusage_field_commission_rounding_mode', 'standard' );
        $amount = (float) $amount;
        $decimals = (int) $decimals;
        if ( $decimals < 0 ) {
            $decimals = 0;
        }
        if ( $mode === 'down' ) {
            $mult = pow( 10, $decimals );
            // Commissions should be non-negative; floor is fine. For negatives, still floor for consistency.
            $amount = floor( $amount * $mult ) / $mult;
        } else {
            $amount = round( $amount, $decimals );
        }
        // Always return normalized string with dot separator for consistent storage
        return number_format(
            (float) $amount,
            $decimals,
            '.',
            ''
        );
    }

}
/**
 * Whether an affiliate earns commission on orders they place themselves.
 *
 * Only with the defaults: "Allow affiliate user to apply their own coupon code at
 * cart / checkout" (wcusage_field_allow_assigned_user) on, and "Do not give the
 * affiliate commission when they use their own coupon code"
 * (wcusage_field_assigned_user_no_commission) off. Blocking their own coupon means
 * their own orders are not referrals either, however the order reached them - a
 * referral link, a lifetime link, or an order another plugin creates (an upsell).
 *
 * @return bool
 */
if ( !function_exists( 'wcusage_affiliate_earns_on_own_orders' ) ) {
    function wcusage_affiliate_earns_on_own_orders() {
        $allow_assigned_user = wcusage_get_setting_value( 'wcusage_field_allow_assigned_user', 1 );
        $no_commission = wcusage_get_setting_value( 'wcusage_field_assigned_user_no_commission', 0 );
        $earns = $allow_assigned_user && !$no_commission;
        /**
         * Filters whether affiliates earn commission on orders they place themselves.
         *
         * When false, an affiliate's own orders earn them no commission, are not
         * credited to them through their referral link, and do not make them their
         * own lifetime customer.
         *
         * @param bool $earns From the "own coupon" settings in Fraud Prevention.
         */
        return (bool) apply_filters( 'wcusage_affiliate_earns_on_own_orders', $earns );
    }

}
/**
 * Whether an order was placed by the affiliate it would be credited to.
 *
 * The order's customer account is the affiliate, or its billing email is the
 * affiliate's account email or saved billing email (a guest checkout, or an order
 * another plugin created from one, such as an upsell).
 *
 * @param WC_Order|int $order        Order or order ID.
 * @param int          $affiliate_id User ID of the affiliate.
 *
 * @return bool
 */
if ( !function_exists( 'wcusage_is_affiliates_own_order' ) ) {
    function wcusage_is_affiliates_own_order(  $order, $affiliate_id  ) {
        $affiliate_id = (int) $affiliate_id;
        if ( !$affiliate_id ) {
            return false;
        }
        if ( !$order instanceof WC_Order ) {
            $order = ( $order ? wc_get_order( $order ) : false );
        }
        if ( !$order instanceof WC_Order ) {
            return false;
        }
        $customer_id = (int) $order->get_customer_id();
        if ( $customer_id && $customer_id === $affiliate_id ) {
            return true;
        }
        $billing_email = strtolower( trim( (string) $order->get_billing_email() ) );
        if ( '' === $billing_email ) {
            return false;
        }
        $affiliate = get_userdata( $affiliate_id );
        if ( !$affiliate ) {
            return false;
        }
        $affiliate_emails = array_filter( array(strtolower( trim( (string) $affiliate->user_email ) ), strtolower( trim( (string) get_user_meta( $affiliate_id, 'billing_email', true ) ) )) );
        return in_array( $billing_email, $affiliate_emails, true );
    }

}
/**
 * Whether an order is an affiliate's own purchase that must not be credited to them.
 *
 * @param WC_Order|int $order       Order or order ID.
 * @param string       $coupon_code Affiliate coupon the order would be credited to.
 *
 * @return bool True when the coupon's affiliate placed the order and the settings
 *              say affiliates earn nothing on their own orders.
 */
if ( !function_exists( 'wcusage_is_blocked_own_order' ) ) {
    function wcusage_is_blocked_own_order(  $order, $coupon_code  ) {
        if ( !$coupon_code || wcusage_affiliate_earns_on_own_orders() ) {
            return false;
        }
        $coupon_id = wc_get_coupon_id_by_code( $coupon_code );
        $affiliate_id = ( $coupon_id ? (int) get_post_meta( $coupon_id, 'wcu_select_coupon_user', true ) : 0 );
        return $affiliate_id && wcusage_is_affiliates_own_order( $order, $affiliate_id );
    }

}
/**
 * When this site started running the 8.7.2 rules for affiliates' own orders and the
 * Performance Bonus commission increase, as a Unix timestamp.
 *
 * Recorded on the first request after updating (on "init"). Orders placed before it
 * keep what they earned under the earlier rules when they are recalculated - a stats
 * refresh, a partial refund - so commission that may already have been paid is never
 * taken back, nor handed out, after the event.
 *
 * @return int
 */
if ( !function_exists( 'wcusage_get_own_order_rules_since' ) ) {
    function wcusage_get_own_order_rules_since() {
        $since = (int) get_option( 'wcusage_own_order_rules_since', 0 );
        if ( !$since ) {
            $since = time();
            add_option( 'wcusage_own_order_rules_since', $since );
        }
        return $since;
    }

    add_action( 'init', 'wcusage_get_own_order_rules_since', 1 );
}
/**
 * Remove affiliate commission on an affiliate's own purchases.
 *
 * Applies unless affiliates earn on their own orders (see
 * wcusage_affiliate_earns_on_own_orders()): that is, when "Allow affiliate user to
 * apply their own coupon code" is off, or "Do not give the affiliate commission when
 * they use their own coupon code" is on.
 *
 * With the coupon allowed, the affiliate still gets the customer discount; this only
 * zeroes the commission when the buyer is the affiliate the coupon is assigned to.
 * With it blocked, it catches the orders that never went through the cart check: an
 * order another plugin creates on its own, such as a funnel's upsell order.
 * Purchases made by other customers using the same coupon are unaffected.
 *
 * Hooked to the same filter used in both commission calculation paths
 * (wcusage_calculate_order_data and wcusage_get_order_calculate_data), so it covers
 * every way an order is credited to the coupon: the coupon itself, the referral
 * link and a lifetime link.
 *
 * Orders placed before 8.7.2 was installed keep the earlier rule: only with both
 * settings on, and only for orders from the affiliate's account or account email
 * (see wcusage_get_own_order_rules_since()).
 *
 * @param float $commission Calculated commission for this order/coupon.
 * @param int   $orderid    Order ID.
 * @param int   $couponid   Coupon ID.
 * @param int   $couponuser User ID of the affiliate assigned to the coupon.
 *
 * @return float
 */
if ( !function_exists( 'wcusage_remove_own_coupon_commission' ) ) {
    function wcusage_remove_own_coupon_commission(
        $commission,
        $orderid,
        $couponid,
        $couponuser
    ) {
        if ( empty( $commission ) || empty( $couponuser ) || empty( $orderid ) ) {
            return $commission;
        }
        if ( wcusage_affiliate_earns_on_own_orders() ) {
            return $commission;
        }
        $order = wc_get_order( $orderid );
        if ( !$order instanceof WC_Order || !wcusage_is_affiliates_own_order( $order, $couponuser ) ) {
            return $commission;
        }
        if ( wcusage_get_order_rate_timestamp( $order ) < wcusage_get_own_order_rules_since() ) {
            $allow_assigned_user = wcusage_get_setting_value( 'wcusage_field_allow_assigned_user', 1 );
            $no_commission = wcusage_get_setting_value( 'wcusage_field_assigned_user_no_commission', 0 );
            $affiliate = get_userdata( $couponuser );
            $earlier_rule = $allow_assigned_user && $no_commission && ((int) $order->get_customer_id() === (int) $couponuser || $affiliate && $order->get_billing_email() && strtolower( $order->get_billing_email() ) === strtolower( $affiliate->user_email ));
            if ( !$earlier_rule ) {
                return $commission;
            }
        }
        return 0;
    }

    add_filter(
        'wcusage_calculate_edit_commission',
        'wcusage_remove_own_coupon_commission',
        10,
        4
    );
}
/**
 * When an order was placed, as a Unix timestamp, for looking up the rates in force then.
 *
 * @param WC_Order|null $order
 *
 * @return int The current time when there is no order or it has no date yet.
 */
if ( !function_exists( 'wcusage_get_order_rate_timestamp' ) ) {
    function wcusage_get_order_rate_timestamp(  $order  ) {
        $date = ( $order instanceof WC_Order ? $order->get_date_created() : null );
        return ( $date ? (int) $date->getTimestamp() : time() );
    }

}
/**
 * A coupon's own commission rates, as they were when an order was placed.
 *
 * A Performance Bonus with "Set New Commission Rates" replaces the coupon's rates
 * from the moment it is earned. Orders placed before then keep the rates they were
 * earned at: the rates it replaced are kept in "wcu_commission_rate_history", each
 * entry holding the rates that applied until its "until" time (see
 * wcusage_record_coupon_commission_rates()). Recalculating an older order - a stats
 * refresh, a refund - used to pay it at the bonus rate, so every order the affiliate
 * ever had moved to the new tier.
 *
 * Changing the rates by hand is not recorded: that still applies to every order the
 * stats refresh recalculates, as it always has (see "Never update the saved
 * commission value for past orders" in the Debug settings).
 *
 * @param int           $coupon_id
 * @param WC_Order|null $order Order to resolve the rates for. Without one, the current rates.
 *
 * @return array {
 *     @type string $percent       "wcu_text_coupon_commission", "" when not set.
 *     @type string $fixed_order   "wcu_text_coupon_commission_fixed_order", "" when not set.
 *     @type string $fixed_product "wcu_text_coupon_commission_fixed_product", "" when not set.
 * }
 */
if ( !function_exists( 'wcusage_get_coupon_commission_rates' ) ) {
    function wcusage_get_coupon_commission_rates(  $coupon_id, $order = null  ) {
        $rates = array(
            'percent'       => get_post_meta( $coupon_id, 'wcu_text_coupon_commission', true ),
            'fixed_order'   => get_post_meta( $coupon_id, 'wcu_text_coupon_commission_fixed_order', true ),
            'fixed_product' => get_post_meta( $coupon_id, 'wcu_text_coupon_commission_fixed_product', true ),
        );
        if ( !$order instanceof WC_Order || !$coupon_id ) {
            return $rates;
        }
        $history = get_post_meta( $coupon_id, 'wcu_commission_rate_history', true );
        if ( empty( $history ) || !is_array( $history ) ) {
            return $rates;
        }
        $placed = wcusage_get_order_rate_timestamp( $order );
        // Oldest first: the first change made after the order was placed holds the
        // rates the order was placed under. An order placed in the same second as the
        // change counts as placed before it: the order that earns a bonus is checked
        // in the same request when it is paid at checkout, and keeps its rates.
        foreach ( $history as $entry ) {
            if ( is_array( $entry ) && isset( $entry['until'] ) && $placed <= (int) $entry['until'] ) {
                foreach ( array_keys( $rates ) as $key ) {
                    $rates[$key] = ( isset( $entry[$key] ) ? (string) $entry[$key] : '' );
                }
                break;
            }
        }
        return $rates;
    }

}
/**
 * Keep a coupon's current commission rates as the rates of orders placed until now.
 *
 * Call it right before replacing the coupon's rates in a way that must not reach
 * back to orders already placed. See wcusage_get_coupon_commission_rates().
 *
 * @param int $coupon_id
 */
if ( !function_exists( 'wcusage_record_coupon_commission_rates' ) ) {
    function wcusage_record_coupon_commission_rates(  $coupon_id  ) {
        $coupon_id = (int) $coupon_id;
        if ( !$coupon_id ) {
            return;
        }
        $history = get_post_meta( $coupon_id, 'wcu_commission_rate_history', true );
        if ( empty( $history ) || !is_array( $history ) ) {
            $history = array();
        }
        $entry = wcusage_get_coupon_commission_rates( $coupon_id );
        $entry['until'] = time();
        $history[] = $entry;
        update_post_meta( $coupon_id, 'wcu_commission_rate_history', $history );
    }

}
/**
 * The percentage a Performance Bonus increases an affiliate's commission by, on an order.
 *
 * "Increase Commission %" saves the percentage as the affiliate's
 * "wcusage_reward_commission_increase" (also editable as "Bonus Commission
 * Percentage" on their user profile): 5 turns $100 of commission into $105. Every
 * change to it is recorded with the time it was made in
 * "wcusage_reward_commission_increase_history", so an order gets the increase that
 * applied when it was placed: earning the bonus never reaches back to the orders
 * that earned it. Before 8.7.2 the percentage was saved and shown to the affiliate
 * but never added to their commission.
 *
 * @param int           $affiliate_id User ID of the affiliate.
 * @param WC_Order|null $order        Order to resolve it for. Without one, the current increase.
 *
 * @return float Percentage to increase the order's commission by.
 */
if ( !function_exists( 'wcusage_get_bonus_commission_increase' ) ) {
    function wcusage_get_bonus_commission_increase(  $affiliate_id, $order = null  ) {
        $affiliate_id = (int) $affiliate_id;
        if ( !$affiliate_id ) {
            return 0.0;
        }
        $history = get_user_meta( $affiliate_id, 'wcusage_reward_commission_increase_history', true );
        if ( empty( $history ) || !is_array( $history ) ) {
            $current = get_user_meta( $affiliate_id, 'wcusage_reward_commission_increase', true );
            if ( '' === $current || !is_numeric( $current ) || !(float) $current ) {
                return 0.0;
            }
            // Set before changes were recorded, when it was never applied: it applies
            // to orders placed since this version was installed, never to earlier ones.
            $history = wcusage_record_bonus_commission_increase( $affiliate_id, $current, wcusage_get_own_order_rules_since() - 1 );
        }
        $at = ( $order instanceof WC_Order ? wcusage_get_order_rate_timestamp( $order ) : time() );
        // An order placed in the same second as a change counts as placed before it,
        // as in wcusage_get_coupon_commission_rates(): the order that earns a bonus is
        // never paid at the bonus rate.
        $increase = 0.0;
        foreach ( $history as $entry ) {
            if ( !is_array( $entry ) || !isset( $entry['from'] ) ) {
                continue;
            }
            if ( ( $order instanceof WC_Order ? (int) $entry['from'] >= $at : (int) $entry['from'] > $at ) ) {
                continue;
            }
            $increase = ( isset( $entry['increase'] ) && is_numeric( $entry['increase'] ) ? (float) $entry['increase'] : 0.0 );
        }
        /**
         * Filters the percentage a Performance Bonus increases an affiliate's commission by.
         *
         * @param float         $increase     Percentage the order's commission is increased by.
         * @param int           $affiliate_id User ID of the affiliate.
         * @param WC_Order|null $order        Order being calculated, or null for the current rate.
         */
        return (float) apply_filters(
            'wcusage_bonus_commission_increase',
            $increase,
            $affiliate_id,
            $order
        );
    }

}
/**
 * Record a change to an affiliate's bonus commission percentage, from now on.
 *
 * Runs whenever "wcusage_reward_commission_increase" is written or deleted, by a
 * Performance Bonus or by hand on the user profile.
 *
 * @param int          $affiliate_id
 * @param string|float $increase     The new percentage; "" or 0 for none.
 *
 * @return array The history now saved.
 */
if ( !function_exists( 'wcusage_record_bonus_commission_increase' ) ) {
    function wcusage_record_bonus_commission_increase(  $affiliate_id, $increase, $from = null  ) {
        $history = get_user_meta( $affiliate_id, 'wcusage_reward_commission_increase_history', true );
        if ( empty( $history ) || !is_array( $history ) ) {
            $history = array();
        }
        $increase = ( is_numeric( $increase ) ? (float) $increase : 0.0 );
        $last = end( $history );
        if ( is_array( $last ) && isset( $last['increase'] ) && (float) $last['increase'] === $increase ) {
            return $history;
        }
        if ( !$history && !$increase ) {
            return $history;
        }
        $history[] = array(
            'from'     => ( null === $from ? time() : (int) $from ),
            'increase' => $increase,
        );
        update_user_meta( $affiliate_id, 'wcusage_reward_commission_increase_history', $history );
        return $history;
    }

}
/**
 * Record every write of "wcusage_reward_commission_increase". See
 * wcusage_record_bonus_commission_increase().
 *
 * @param int|array $meta_id
 * @param int       $user_id
 * @param string    $meta_key
 * @param mixed     $meta_value
 */
if ( !function_exists( 'wcusage_on_bonus_commission_increase_meta' ) ) {
    function wcusage_on_bonus_commission_increase_meta(
        $meta_id,
        $user_id,
        $meta_key,
        $meta_value = ''
    ) {
        if ( 'wcusage_reward_commission_increase' !== $meta_key ) {
            return;
        }
        $value = ( doing_action( 'deleted_user_meta' ) ? '' : $meta_value );
        wcusage_record_bonus_commission_increase( (int) $user_id, $value );
    }

    add_action(
        'added_user_meta',
        'wcusage_on_bonus_commission_increase_meta',
        10,
        4
    );
    add_action(
        'updated_user_meta',
        'wcusage_on_bonus_commission_increase_meta',
        10,
        4
    );
    add_action(
        'deleted_user_meta',
        'wcusage_on_bonus_commission_increase_meta',
        10,
        4
    );
}
/**
 * Add the affiliate's Performance Bonus commission increase to an order's commission.
 *
 * Acts on the order's whole commission - the percentage and fixed parts together,
 * after the per-order maximum - so only on the "total" figure and the "saved" one
 * rebuilt from the order's saved parts. The "percentage" part is filtered first and
 * is already included in "total", so increasing it too would count it twice.
 *
 * Runs first (priority 5): before Multi-Level Affiliates takes the parents' share out
 * of the sub-affiliate's commission (10), so that share is worked out on the
 * increased figure the parents' grant is later built from; before the own-purchase
 * rule (10), which zeroes it either way; and before a migrated order's imported
 * amount (99), which replaces it.
 *
 * @param float  $commission
 * @param int    $orderid
 * @param int    $couponid
 * @param int    $couponuser User ID of the affiliate assigned to the coupon.
 * @param string $context    "percentage", "total" or "saved".
 *
 * @return float
 */
if ( !function_exists( 'wcusage_apply_bonus_commission_increase' ) ) {
    function wcusage_apply_bonus_commission_increase(
        $commission,
        $orderid = 0,
        $couponid = 0,
        $couponuser = 0,
        $context = ''
    ) {
        if ( !$commission || !$couponuser || !$orderid || !in_array( $context, array('total', 'saved'), true ) ) {
            return $commission;
        }
        // Part of Performance Bonuses: with the module switched off, its screens and the
        // "Bonus Commission Percentage" profile field are gone, so no increase applies.
        if ( !wcusage_get_setting_value( 'wcusage_field_bonuses_enable', '0' ) ) {
            return $commission;
        }
        $order = wc_get_order( $orderid );
        if ( !$order instanceof WC_Order ) {
            return $commission;
        }
        $increase = wcusage_get_bonus_commission_increase( $couponuser, $order );
        if ( !$increase ) {
            return $commission;
        }
        $increased = (float) $commission + (float) $commission * ($increase / 100);
        // Both callers apply "Maximum commission per order" before this filter, so the
        // increase must not take the order above it either.
        $max_commission = wcusage_get_setting_value( 'wcusage_field_order_max_commission', '' );
        if ( $max_commission && $increased > (float) $max_commission ) {
            $increased = max( (float) $commission, (float) $max_commission );
        }
        return $increased;
    }

    add_filter(
        'wcusage_calculate_edit_commission',
        'wcusage_apply_bonus_commission_increase',
        5,
        5
    );
}
/**
 * Loops through all orders for coupon and calculates order data including commission. Will only loop through data if $refresh true otherwise uses saved meta data.
 *
 * @param int $orderid
 * @param string $coupon_code
 * @param string $type
 * @param bool $refresh
 *
 * @return mixed
 *
 */
if ( !function_exists( 'wcusage_get_order_calculate_data' ) ) {
    function wcusage_get_order_calculate_data(
        $orderid,
        $coupon_code,
        $type,
        $refresh,
        $force_update = "0"
    ) {
        // Callers that already hold the order hand the object in; keep it.
        $order = ( $orderid instanceof WC_Order ? $orderid : null );
        if ( $order ) {
            $orderid = $order->get_id();
        }
        if ( $refresh != "0" ) {
            $refresh = true;
        }
        if ( !$order ) {
            $order = wc_get_order( $orderid );
        }
        if ( !$order instanceof WC_Order ) {
            return array();
        }
        $options = wcusage_get_options();
        $totalcommission = 0;
        $commission_base_total = 0;
        // Sum of product value that % commission was based on (used for blended custom-discount deduction)
        $fixed_product_commission_total = 0;
        $totalrefunds = 0;
        $refunded_quantity = 0;
        $itemcount = 0;
        $this_quantity2 = 0;
        $fixed_order_commission = 0;
        $affiliate_commission_amount = 0;
        $this_line_total = 0;
        $this_line_subtotal = 0;
        $this_line_total_tax = 0;
        $return_array = [];
        $affiliatedone = false;
        $affiliatedone2 = false;
        $meta_data = [];
        $getcoupon = wcusage_get_coupon_info( $coupon_code );
        $couponuser = ( isset( $getcoupon[1] ) ? sanitize_text_field( $getcoupon[1] ) : "" );
        $user = get_userdata( $couponuser );
        $couponid = ( isset( $getcoupon[2] ) ? sanitize_text_field( $getcoupon[2] ) : "" );
        $wcusage_show_commission_before_discount = wcusage_get_setting_value( 'wcusage_field_commission_before_discount', '0' );
        $wcusage_field_commission_before_discount_custom = wcusage_get_setting_value( 'wcusage_field_commission_before_discount_custom', '0' );
        $wcusage_field_commission_include_fees = wcusage_get_setting_value( 'wcusage_field_commission_include_fees', '0' );
        $save_order_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_order_commission_meta', '1' );
        $wcusage_show_tax = wcusage_get_setting_value( 'wcusage_field_show_tax', '' );
        $wcusage_show_tax_fixed = wcusage_get_setting_value( 'wcusage_field_show_tax_fixed', '0' );
        $taxpercent = wcusage_get_order_tax_percent( $orderid );
        $never_update_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_never_update_commission_meta', '0' );
        $force_refund_recalculation = false;
        // check if order status refunded
        $order_status = "";
        if ( !empty( $order->get_status() ) ) {
            $order_status = $order->get_status();
        }
        if ( $force_update && ($order_status == "refunded" || !empty( $order->get_refunds() )) ) {
            // When an order has refunds it needs to update commission amounts.
            $never_update_commission_meta = 0;
            $force_refund_recalculation = true;
        }
        $affiliate_per_user = wcusage_get_setting_value( 'wcusage_field_affiliate_per_user', '0' );
        // ***** Get Affiliate Fixed Per Order Amount ***** //
        $fixed_order_commission = wcusage_get_setting_value( 'wcusage_field_affiliate_fixed_order', '0' );
        // The coupon's own rates, as they were when this order was placed - a Performance
        // Bonus that replaced them later must not reach back to it.
        $coupon_rates = wcusage_get_coupon_commission_rates( $couponid, $order );
        // Overwrite with custom coupon amount
        $wcu_text_coupon_commission_fixed_order = $coupon_rates['fixed_order'];
        if ( $wcu_text_coupon_commission_fixed_order !== "" && is_numeric( $wcu_text_coupon_commission_fixed_order ) && $wcu_text_coupon_commission_fixed_order >= 0 ) {
            if ( (float) $wcu_text_coupon_commission_fixed_order > 0 || (float) $fixed_order_commission <= 0 ) {
                $fixed_order_commission = $wcu_text_coupon_commission_fixed_order;
            }
        }
        // Get Default Commission %
        $option_affiliate = wcusage_get_setting_value( 'wcusage_field_affiliate', '0' );
        // Was a rate actually chosen for THIS affiliate, as opposed to falling back to the
        // shop-wide default? "Commission Priority" only decides the winner when a custom
        // amount exists on both the coupon side and the product side - see its description
        // in Settings > Commission. The default rate is not a custom amount, so it must not
        // beat a per-product rate. Tested against $option_affiliate being empty instead,
        // which it never is (the default is "0"), so a per-product percentage was ignored
        // on every order unless priority was set to "product".
        $has_custom_affiliate_rate = false;
        $wcu_text_coupon_commission = $coupon_rates['percent'];
        if ( $wcu_text_coupon_commission != "" && $wcu_text_coupon_commission >= 0 ) {
            $option_affiliate = $wcu_text_coupon_commission;
            $has_custom_affiliate_rate = true;
        }
        // Save Currency Conversion Rate?
        $enable_save_rate = wcusage_get_setting_value( 'wcusage_field_enable_currency_save_rate', '0' );
        // Check product priority. Product is the default, so only an explicit "coupon"
        // switches it off - testing for == "product" instead meant every other value fell
        // through to coupon priority. That included the "" this used to default to, and the
        // "0" the settings page can save from the hidden input that shares the select's
        // name, so a store showing "Product Commission Settings" could be calculating the
        // other way round.
        $priority_commission = wcusage_get_setting_value( 'wcusage_field_priority_commission', 'product' );
        $productpriority = $priority_commission !== "coupon";
        // Withhold commission on line items the coupon's own usage restrictions excluded?
        // Off by default - the long-standing behaviour is to pay on the whole order, since
        // the affiliate drove the sale regardless of which lines the discount touched.
        $exclude_restricted_products = wcusage_get_setting_value( 'wcusage_field_commission_exclude_restricted_products', '0' );
        // Gift card / store credit coupons spent on the order, and what they took off each
        // product line. Worked out whatever the setting says: the store credit deduction
        // further down needs it as well, so the same credit is never taken off twice.
        $gift_cards_are_payment = wcusage_get_setting_value( 'wcusage_field_commission_gift_cards_payment', '0' );
        $gift_card_discounts = wcusage_get_order_gift_card_discounts( ( $type != "refunds" ? $order : null ) );
        // If order data type is refund
        if ( $order instanceof WC_Order ) {
            if ( $type == "refunds" ) {
                $order_type = $order->get_refunds();
            } else {
                $order_type = $order->get_items();
            }
        } else {
            $order_type = array();
        }
        if ( $type == "refunds" ) {
            foreach ( $order_type as $refund ) {
                foreach ( $refund->get_items() as $item_id => $item ) {
                    $refunded_quantity = $item->get_quantity();
                    // returns negative number e.g. -1
                    $refunded_quantity = substr( $refunded_quantity, 1 );
                    // trim the negative "-" from the string
                    if ( is_numeric( $refunded_quantity ) ) {
                        $totalrefunds += (float) $refunded_quantity;
                    }
                }
            }
            $refunded_quantity = substr( $refunded_quantity, 1 );
        }
        // Get Order Commission Meta
        $meta_total_commission = "";
        $meta_product_commission = "";
        if ( $type != "refunds" ) {
            $meta_total_commission = wcusage_order_meta( $orderid, 'wcusage_total_commission', true );
            $meta_product_commission = wcusage_order_meta( $orderid, 'wcusage_product_commission', true );
        }
        $commission_summary = wcusage_order_meta( $orderid, 'wcusage_commission_summary', true );
        if ( empty( $commission_summary ) ) {
            $commission_summary = array();
        }
        if ( $type != "refunds" ) {
            $wcusage_field_enable_order_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_order_commission_meta', '1' );
            $owns_order_commission = wcusage_coupon_owns_order_commission( $orderid, $coupon_code );
            // !$owns_order_commission is part of this test, not just of the write
            // below: the saved wcusage_total_commission / wcusage_commission_summary
            // belong to the ONE coupon that owns the order's commission. Without it,
            // any other coupon on a stacked order read those saved figures back as
            // its own, so two affiliates were each credited the full amount and the
            // dashboard's Referred Orders total came out higher than the Statistics
            // total for the same period - Statistics recalculates, and recalculation
            // already applied this rule. Same guard as the saved-value fast path in
            // wcusage_calculate_order_data().
            if ( $refresh || !$owns_order_commission || !isset( $commission_summary ) || empty( $commission_summary ) || $meta_total_commission == "" || $meta_product_commission == "" || $wcusage_field_enable_order_commission_meta == 0 ) {
                // Values that cannot change between line items, read once here rather
                // than once per item. On an order with a dozen lines this was a dozen
                // post-meta reads, a dozen role-rate lookups and a dozen settings reads
                // that all returned the same answer.
                $wcu_text_coupon_commission_fixed_product = $coupon_rates['fixed_product'];
                // Get Coupon Fixed Per Product (as when the order was placed)
                $fixed_product_role_amount = "";
                if ( wcu_fs()->is__premium_only() && $affiliate_per_user ) {
                    $fixed_product_role_amount = wcusage_get_role_rate( $user, 'wcusage_field_affiliate_fixed_product_role_' );
                }
                $deduct_percent = wcusage_get_setting_value( 'wcusage_field_affiliate_deduct_percent', '0' );
                $deduct_percent = (100 - (float) $deduct_percent) / 100;
                // What was refunded on each line, worked out once for the whole loop
                // instead of once per line item. (On the "refunds" pass the loop is over
                // the refunds themselves, which have nothing refunded against them.)
                $this_order_refunded_lines = ( $type != "refunds" ? wcusage_get_order_refunded_lines( $order ) : array() );
                // Products whose row of the commission breakdown this pass has written.
                $commission_summary_products = array();
                $this_total_refunded_quantity = 0;
                // ***** ORDER ITEMS LOOP - START ***** //
                foreach ( $order_type as $item_key => $item_values ) {
                    $item_data = $item_values->get_data();
                    if ( $item_key && $item_data ) {
                        $refunded_line_subtotal = 0;
                        $this_refunded_quantity = 0;
                        $this_total_refunded_quantity = 0;
                        $this_line_total_commission = 0;
                        $parent_id = $item_data['product_id'];
                        // Get the product or variation ID
                        if ( isset( $item_data['variation_id'] ) && $item_data['variation_id'] != 0 ) {
                            // If it's a variation, use the variation ID
                            $this_id = $item_data['variation_id'];
                        } else {
                            if ( isset( $item_data['product_id'] ) ) {
                                // Otherwise, use the product ID
                                $this_id = $item_data['product_id'];
                            } else {
                                $this_id = 0;
                            }
                        }
                        // Does the coupon's own product/category restrictions cover this line?
                        // When the setting is off this stays false and nothing below changes.
                        $item_coupon_restricted = false;
                        if ( $exclude_restricted_products && $coupon_code && $this_id ) {
                            $item_coupon_restricted = !wcusage_coupon_restrictions_allow_product( $coupon_code, $this_id, $parent_id );
                        }
                        // Count this line's refunds. Matched on the line itself, not on the
                        // product: see wcusage_get_order_refunded_lines().
                        if ( isset( $this_order_refunded_lines[$item_key] ) ) {
                            $this_refunded_quantity = $this_order_refunded_lines[$item_key]['qty'];
                            $this_total_refunded_quantity = $this_refunded_quantity;
                            $refunded_line_subtotal = $this_order_refunded_lines[$item_key]['total'];
                            // Match tax handling of $this_line_total/$this_line_subtotal so partial-refund
                            // commission deductions include tax when "Include taxes in % commission" is on.
                            if ( $wcusage_show_tax == 1 ) {
                                $refunded_line_subtotal += $this_order_refunded_lines[$item_key]['tax'];
                            }
                        }
                        if ( isset( $item_data['quantity'] ) ) {
                            $this_quantity2 = $item_data['quantity'] - $this_total_refunded_quantity;
                        }
                        //$this_quantity2 = $this_quantity2 - $this_total_refunded_quantity;
                        if ( isset( $item_data['subtotal_tax'] ) ) {
                            $item_subtotal_tax = $item_data['subtotal_tax'];
                        } else {
                            $item_subtotal_tax = "";
                        }
                        if ( isset( $item_data['total_tax'] ) ) {
                            $item_total_tax = $item_data['total_tax'];
                        } else {
                            $item_total_tax = "";
                        }
                        if ( isset( $item_data['total'] ) ) {
                            if ( $wcusage_show_tax == 1 ) {
                                $this_line_total = $item_data['total'] + $item_total_tax;
                            } else {
                                $this_line_total = $item_data['total'];
                            }
                        }
                        if ( isset( $item_data['subtotal'] ) ) {
                            if ( $wcusage_show_tax == 1 ) {
                                $this_line_subtotal = $item_data['subtotal'] + $item_subtotal_tax;
                            } else {
                                $this_line_subtotal = $item_data['subtotal'];
                            }
                        }
                        if ( $type == "refunds" && isset( $item_data['total_tax'] ) ) {
                            $this_line_total_tax = $item_data['total_tax'];
                        } else {
                            $this_line_total_tax = 0;
                        }
                        // Same rule as the percentage: a fixed amount set on the affiliate's user
                        // role / group counts as a coupon-side amount, so it competes with a
                        // per-product one and "Commission Priority" decides. Only the coupon's own
                        // override used to count, so a group's fixed amount was quietly beaten by
                        // any product that had one, whatever the priority was set to.
                        // (Both amounts are read once above the loop.)
                        $has_custom_fixed_product = $fixed_product_role_amount !== "" || $wcu_text_coupon_commission_fixed_product != "" && $wcu_text_coupon_commission_fixed_product >= 0;
                        // Category rates for this product, resolved once per product for the
                        // request. The same products recur constantly across an affiliate's
                        // orders, and this was a term lookup plus two term-meta reads for
                        // every line item of every order.
                        $product_cat_rates = wcusage_get_product_category_rates( $parent_id );
                        $product_percent = $product_cat_rates['percent'];
                        $fixed_product_commission = $product_cat_rates['fixed'];
                        // Default Per Product Rates
                        $this_product_percent = get_post_meta( $this_id, 'wcu_product_commission_percent', true );
                        $this_product_percent_parent = get_post_meta( $parent_id, 'wcu_product_commission_percent', true );
                        if ( is_numeric( $this_product_percent ) && $this_product_percent != "" ) {
                            $product_percent = $this_product_percent;
                        } elseif ( is_numeric( $this_product_percent_parent ) && $this_product_percent_parent != "" ) {
                            $product_percent = $this_product_percent_parent;
                        }
                        $this_product_fixed = get_post_meta( $this_id, 'wcu_product_commission_fixed', true );
                        $this_product_fixed_parent = get_post_meta( $parent_id, 'wcu_product_commission_fixed', true );
                        if ( is_numeric( $this_product_fixed ) && $this_product_fixed != "" ) {
                            $fixed_product_commission = $this_product_fixed;
                        } elseif ( is_numeric( $this_product_fixed_parent ) && $this_product_fixed_parent != "" ) {
                            $fixed_product_commission = $this_product_fixed_parent;
                        }
                        // Per Affiliate Product Rates
                        $product_per_user_rates = get_post_meta( $parent_id, 'wcu_product_per_user_rates', true );
                        // Check if $product_per_user_rates is array
                        if ( is_array( $product_per_user_rates ) ) {
                            foreach ( $product_per_user_rates as $product_per_user_rate ) {
                                // If $product_per_user_rate['affiliate'] empty, skip
                                if ( $product_per_user_rate['affiliate'] == "" ) {
                                    continue;
                                }
                                if ( isset( $product_per_user_rate['type'] ) ) {
                                    $product_per_user_rates_type = $product_per_user_rate['type'];
                                } else {
                                    $product_per_user_rates_type = "coupon";
                                }
                                if ( !$product_per_user_rates_type || $product_per_user_rates_type == "coupon" ) {
                                    if ( $product_per_user_rate['affiliate'] == $coupon_code ) {
                                        if ( $product_per_user_rate['commission_percent'] != "" ) {
                                            $product_percent = $product_per_user_rate['commission_percent'];
                                        }
                                        if ( $product_per_user_rate['commission_fixed'] != "" ) {
                                            $fixed_product_commission = $product_per_user_rate['commission_fixed'];
                                        }
                                    }
                                }
                                if ( $product_per_user_rates_type == "user" ) {
                                    $username = $user->user_login;
                                    if ( $product_per_user_rate['affiliate'] == $username ) {
                                        if ( $product_per_user_rate['commission_percent'] != "" ) {
                                            $product_percent = $product_per_user_rate['commission_percent'];
                                        }
                                        if ( $product_per_user_rate['commission_fixed'] != "" ) {
                                            $fixed_product_commission = $product_per_user_rate['commission_fixed'];
                                        }
                                    }
                                }
                                if ( $product_per_user_rates_type == "role" ) {
                                    if ( $user && isset( $user->roles ) ) {
                                        $user_roles = $user->roles;
                                        if ( is_array( $user_roles ) || is_object( $user_roles ) ) {
                                            foreach ( $user_roles as $role ) {
                                                if ( $product_per_user_rate['affiliate'] == $role ) {
                                                    if ( $product_per_user_rate['commission_percent'] != "" ) {
                                                        $product_percent = $product_per_user_rate['commission_percent'];
                                                    }
                                                    if ( $product_per_user_rate['commission_fixed'] != "" ) {
                                                        $fixed_product_commission = $product_per_user_rate['commission_fixed'];
                                                    }
                                                    break;
                                                }
                                            }
                                        }
                                    }
                                }
                            }
                        }
                        /**
                         * Filters the commission rates set for a product.
                         *
                         * Runs once per line item, after the category, product and per-affiliate
                         * product rates have been resolved. An empty string means no rate is set
                         * for the product, so the coupon's or the shop-wide rate applies. A rate
                         * that is set is used when "Commission Priority" is "product", or when
                         * the coupon has no custom rate of its own.
                         *
                         * @param array         $rates {
                         *     @type string|float $percent Percentage rate for the product, or "".
                         *     @type string|float $fixed   Fixed amount per item, or "".
                         * }
                         * @param int           $product_id  Product (or variation) ID on the line.
                         * @param int           $parent_id   Parent product ID.
                         * @param string        $coupon_code Affiliate coupon being calculated.
                         * @param WC_Order|null $order       Order, or null when the affiliate's
                         *                                   "Product Rates" tab shows the rate.
                         */
                        $product_rates = apply_filters(
                            'wcusage_product_commission_rates',
                            array(
                                'percent' => $product_percent,
                                'fixed'   => $fixed_product_commission,
                            ),
                            (int) $this_id,
                            (int) $parent_id,
                            $coupon_code,
                            $order
                        );
                        if ( is_array( $product_rates ) ) {
                            $product_percent = wcusage_normalise_filtered_rate( ( isset( $product_rates['percent'] ) ? $product_rates['percent'] : "" ) );
                            $fixed_product_commission = wcusage_normalise_filtered_rate( ( isset( $product_rates['fixed'] ) ? $product_rates['fixed'] : "" ) );
                        }
                        // Deduct custom percent - $deduct_percent is computed once above the loop.
                        // Get Commission Amount Percentage (Decimal)
                        if ( is_numeric( $option_affiliate ) ) {
                            $affiliate_commission_amount = (float) $option_affiliate / 100;
                        } else {
                            $affiliate_commission_amount = 0;
                        }
                        // Get Line Totals
                        if ( !$this_line_total ) {
                            $this_line_total = 0;
                        }
                        if ( !$this_line_subtotal ) {
                            $this_line_subtotal = 0;
                        }
                        if ( !$refunded_line_subtotal ) {
                            $refunded_line_subtotal = 0;
                        }
                        // A gift card applied as a coupon lowers the line total like any discount,
                        // but it is money the customer had already paid the shop. With the setting
                        // on, its part goes back into the value the percentage is taken from, while
                        // the affiliate coupon's own discount stays off - and only for what was not
                        // refunded: by value, or by quantity on a line the gift card paid for in full.
                        $this_line_gift_card = 0;
                        if ( $gift_cards_are_payment && isset( $gift_card_discounts['lines'][$item_key] ) ) {
                            $this_line_gift_card = (float) $gift_card_discounts['lines'][$item_key]['amount'];
                            if ( $wcusage_show_tax == 1 ) {
                                $this_line_gift_card += (float) $gift_card_discounts['lines'][$item_key]['tax'];
                            }
                            if ( $refunded_line_subtotal > 0 && $this_line_total > 0 ) {
                                $this_line_gift_card = $this_line_gift_card * max( 0, 1 - (float) $refunded_line_subtotal / (float) $this_line_total );
                            } elseif ( $this_total_refunded_quantity > 0 && !empty( $item_data['quantity'] ) ) {
                                $this_line_gift_card = $this_line_gift_card * max( 0, 1 - (float) $this_total_refunded_quantity / (float) $item_data['quantity'] );
                            }
                        }
                        $this_line_total = $this_line_total - $refunded_line_subtotal + $this_line_gift_card;
                        $this_line_subtotal = $this_line_subtotal - $refunded_line_subtotal;
                        // ***** Get Commission Percentage Amount ***** //
                        if ( $item_coupon_restricted ) {
                            // Coupon's usage restrictions excluded this product - it earns no % commission.
                            // A rate set on the product wins whenever product priority is chosen, or when
                            // nothing on the coupon side competes with it. Note ">= 0", not "> 0": a
                            // product deliberately set to 0% is a rate, not an absent one, and must not
                            // fall through to the shop-wide default.
                        } elseif ( $product_percent != "" && $product_percent >= 0 && ($productpriority || !$has_custom_affiliate_rate) ) {
                            // If product priority or product commission set but no other commmission options available.
                            // Cast to float, not int - the per-product/per-category rate fields use
                            // step="0.01", so an integer cast silently truncated rates like 2.5% to 2%.
                            $product_percent = (float) $product_percent;
                            $product_commission_amount = (float) $product_percent / 100;
                            if ( $wcusage_show_commission_before_discount ) {
                                $this_line_total_commission += $this_line_subtotal * $deduct_percent * $product_commission_amount;
                            } else {
                                $this_line_total_commission += $this_line_total * $deduct_percent * $product_commission_amount;
                            }
                        } else {
                            // If per coupon commission priority
                            if ( $option_affiliate == "" ) {
                                $option_affiliate == 0;
                            }
                            if ( $wcusage_show_commission_before_discount ) {
                                if ( $this_line_subtotal ) {
                                    $this_line_total_commission += $this_line_subtotal * $deduct_percent * $affiliate_commission_amount;
                                }
                            } else {
                                if ( $this_line_total ) {
                                    $this_line_total_commission += $this_line_total * $deduct_percent * $affiliate_commission_amount;
                                }
                            }
                        }
                        // Track the product value this line's percentage commission was based on, so
                        // order-level custom discounts / store credit can later be deducted at the blended
                        // effective rate instead of the flat coupon rate (which over-deducts when products
                        // use lower per-product commission rates). Restricted lines earned nothing, so
                        // they must stay out of the base or they would dilute the blended rate.
                        if ( !$item_coupon_restricted ) {
                            if ( $wcusage_show_commission_before_discount ) {
                                $commission_base_total += (float) $this_line_subtotal * (float) $deduct_percent;
                            } else {
                                $commission_base_total += (float) $this_line_total * (float) $deduct_percent;
                            }
                        }
                        $affiliate_commission_amount = 0;
                        // Reset Value
                        // What the fixed per-product total held before this line, so the line's
                        // own fixed amount can be told apart for the item filter below.
                        $fixed_product_commission_total_before = $fixed_product_commission_total;
                        //  ***** Get Per Product Commission ***** //
                        if ( $item_coupon_restricted ) {
                            // Coupon's usage restrictions excluded this product - no fixed per-product
                            // commission either, and it must not fall through to the global default below.
                            $fixed_product_commission = 0;
                        } elseif ( $fixed_product_commission != "" && $fixed_product_commission >= 0 && ($productpriority || !$has_custom_fixed_product) ) {
                            if ( $deduct_percent ) {
                                $fixed_product_commission = $fixed_product_commission * $deduct_percent;
                            }
                            $fixed_product_commission_total += $fixed_product_commission * $this_quantity2;
                        } else {
                            // Get default Fixed Per Product
                            $fixed_product_commission = wcusage_get_setting_value( 'wcusage_field_affiliate_fixed_product', '0' );
                            // Overwrite with custom coupon amount
                            if ( $wcu_text_coupon_commission_fixed_product != "" && $wcu_text_coupon_commission_fixed_product >= 0 ) {
                                $fixed_product_commission = $wcu_text_coupon_commission_fixed_product;
                            }
                            // Update Total
                            if ( is_numeric( $fixed_product_commission ) && is_numeric( $this_quantity2 ) ) {
                                if ( $deduct_percent ) {
                                    $fixed_product_commission = $fixed_product_commission * $deduct_percent;
                                }
                                $fixed_product_commission_total += $fixed_product_commission * $this_quantity2;
                            }
                            $iscommissionproduct = true;
                        }
                        $this_line_fixed_commission = (float) $fixed_product_commission_total - (float) $fixed_product_commission_total_before;
                        /**
                         * Filters the commission one line item of an order earns.
                         *
                         * Runs for every product line, after the rates are applied and before the
                         * order-level adjustments (fees, shipping, store credit, the per-order cap
                         * and "wcusage_calculate_edit_commission"). Refunded quantities are
                         * already taken off.
                         *
                         * @param array                 $line_commission {
                         *     @type float $percentage Commission from the percentage rate.
                         *     @type float $fixed      Fixed per-product commission, for the whole quantity.
                         * }
                         * @param WC_Order_Item_Product $item        Line item.
                         * @param WC_Order              $order       Order.
                         * @param string                $coupon_code Affiliate coupon being calculated.
                         * @param int                   $quantity    Quantity left after refunds.
                         */
                        if ( has_filter( 'wcusage_order_item_commission' ) ) {
                            $line_commission = apply_filters(
                                'wcusage_order_item_commission',
                                array(
                                    'percentage' => (float) $this_line_total_commission,
                                    'fixed'      => $this_line_fixed_commission,
                                ),
                                $item_values,
                                $order,
                                $coupon_code,
                                (int) $this_quantity2
                            );
                            if ( is_array( $line_commission ) ) {
                                $this_line_total_commission = ( isset( $line_commission['percentage'] ) ? (float) $line_commission['percentage'] : 0 );
                                $this_line_fixed_commission = ( isset( $line_commission['fixed'] ) ? (float) $line_commission['fixed'] : 0 );
                                $fixed_product_commission_total = $fixed_product_commission_total_before + $this_line_fixed_commission;
                            }
                        }
                        $totalcommission += $this_line_total_commission;
                        // Count Items
                        if ( is_numeric( $this_quantity2 ) ) {
                            $itemcount += $this_quantity2;
                        }
                    }
                    // Update Commission Summary
                    if ( $type != "refunds" ) {
                        if ( isset( $item_data['variation_id'] ) && $item_data['variation_id'] != 0 ) {
                            $this_product_id = $item_data['variation_id'];
                        } else {
                            $this_product_id = $item_data['product_id'];
                        }
                        if ( $this_quantity2 > 0 ) {
                            // The breakdown is saved in the order's currency and converted when it is
                            // shown, but a fixed amount is set in the base currency, so it is put into
                            // the order's currency first or showing it would convert it a second time.
                            $this_line_fixed_in_order_currency = $this_line_fixed_commission;
                            if ( $this_line_fixed_commission ) {
                                $this_line_fixed_in_order_currency = $this_line_fixed_commission / wcusage_get_order_currency_rate( $order );
                            }
                            $this_product_total_combined_commission = $this_line_total_commission + $this_line_fixed_in_order_currency;
                            if ( !is_array( $commission_summary ) || empty( $commission_summary ) ) {
                                $commission_summary = array();
                            }
                            $commission_summary[$this_product_id]['subtotal'] = number_format(
                                (float) $this_line_subtotal,
                                4,
                                '.',
                                ''
                            );
                            $commission_summary[$this_product_id]['total'] = number_format(
                                (float) $this_line_total,
                                4,
                                '.',
                                ''
                            );
                            $this_line_discount = $this_line_subtotal - $this_line_total;
                            $commission_summary[$this_product_id]['discount'] = number_format(
                                (float) $this_line_discount,
                                4,
                                '.',
                                ''
                            );
                            if ( !isset( $commission_summary[$this_product_id]['commission'] ) || !$never_update_commission_meta ) {
                                $commission_summary[$this_product_id]['commission'] = number_format(
                                    (float) $this_product_total_combined_commission,
                                    4,
                                    '.',
                                    ''
                                );
                            }
                            $commission_summary[$this_product_id]['number'] = $this_quantity2;
                            $commission_summary[$this_product_id]['id'] = $item_data['product_id'];
                            // How much of "total" is gift card / store credit counted as payment,
                            // so the breakdown can say why it is more than the line on the order.
                            if ( isset( $this_line_gift_card ) && $this_line_gift_card > 0 ) {
                                $commission_summary[$this_product_id]['gift_card'] = number_format(
                                    (float) $this_line_gift_card,
                                    4,
                                    '.',
                                    ''
                                );
                            } else {
                                unset($commission_summary[$this_product_id]['gift_card']);
                            }
                            $commission_summary_products[$this_product_id] = true;
                        } elseif ( $this_total_refunded_quantity > 0 && !isset( $commission_summary_products[$this_product_id] ) && is_array( $commission_summary ) ) {
                            // Refunded in full: the row an earlier calculation saved for it goes,
                            // or the breakdown keeps listing commission the line no longer earns.
                            // (Unless another line of the same product has just written the row.)
                            unset($commission_summary[$this_product_id]);
                        }
                    }
                }
                // End of Order Items Loop
                // ***** Add Tax To Fixed Commission Amounts ***** //
                // Applied once to the finished totals. This previously ran inside the order items
                // loop, so on an order with more than one line item the tax was applied again on
                // every pass - compounding to total * (1 + tax)^number_of_line_items. The per-order
                // fixed amount was worst affected, as it is not per-item at all.
                if ( $wcusage_show_tax_fixed ) {
                    $fixed_product_commission_total += (float) $fixed_product_commission_total * (float) $taxpercent;
                    $fixed_order_commission += (float) $fixed_order_commission * (float) $taxpercent;
                }
                // ***** Deduct Custom Discounts Commission ***** //
                $total_fees = wcusage_get_total_fees( $orderid );
                if ( is_numeric( $option_affiliate ) ) {
                    $affiliate_commission_amount = (float) $option_affiliate / 100;
                } else {
                    $affiliate_commission_amount = 0;
                }
                // Blended effective commission rate across all line items. When products use
                // per-product rates that differ from the coupon rate, this reflects the rate
                // actually earned, so order-level custom discounts / store credit are deducted
                // proportionally instead of at the flat coupon rate (which could push commission
                // negative). Falls back to the coupon rate when there is no percentage base.
                // NOTE: must be read before any fees are added to $totalcommission below.
                if ( $commission_base_total > 0 ) {
                    $blended_commission_rate = (float) $totalcommission / (float) $commission_base_total;
                } else {
                    $blended_commission_rate = $affiliate_commission_amount;
                }
                // Setting gate: when disabled, revert to deducting custom discounts / store credit
                // at the flat coupon/global commission rate (pre-8.1.0 behaviour). Enabled by default.
                $use_blended_discount_rate = wcusage_get_setting_value( 'wcusage_field_commission_blended_discount_rate', '1' );
                if ( !$use_blended_discount_rate ) {
                    $blended_commission_rate = $affiliate_commission_amount;
                }
                // ***** Add Fees Commission ***** //
                $wcusage_field_commission_include_fees = wcusage_get_setting_value( 'wcusage_field_commission_include_fees', '0' );
                if ( $wcusage_field_commission_include_fees ) {
                    $fee_total_added = 0;
                    $fee_total_added = $total_fees['fee_total_add'];
                    $total_fees_add_commission = $fee_total_added * $affiliate_commission_amount;
                    $totalcommission = $totalcommission + $total_fees_add_commission;
                    if ( $wcusage_show_tax ) {
                        $total_fees_add_tax = $fee_total_added * $taxpercent;
                        $total_fees_add_tax_commission = $total_fees_add_tax * $affiliate_commission_amount;
                        if ( $total_fees_add_tax_commission > 0 ) {
                            $totalcommission = $totalcommission + $total_fees_add_tax_commission;
                        }
                    }
                    // Update Commission Summary
                    if ( is_array( $commission_summary ) && $total_fees_add_commission > 0 ) {
                        $commission_summary['Fees']['commission'] = number_format(
                            (float) $total_fees_add_tax_commission,
                            4,
                            '.',
                            ''
                        );
                    } else {
                        $commission_summary['Fees']['commission'] = "0";
                    }
                }
                // ***** Remove custom discounts from total for commission calculations (if disabled) ***** //
                $total_fees_remove = $total_fees['fee_total_remove'];
                if ( !$wcusage_field_commission_before_discount_custom ) {
                    $total_fees_remove_commission = $total_fees_remove * $blended_commission_rate;
                    if ( $wcusage_show_tax ) {
                        $total_fees_remove_commission_tax = $total_fees_remove_commission * $taxpercent;
                        $total_fees_remove_commission += $total_fees_remove_commission_tax;
                    }
                    $totalcommission = $totalcommission - $total_fees_remove_commission;
                    // Update Commission Summary
                    if ( is_array( $commission_summary ) ) {
                        $commission_summary['Custom Discounts']['commission'] = "-" . number_format(
                            (float) $total_fees_remove_commission,
                            4,
                            '.',
                            ''
                        );
                    }
                }
                // ***** Include Shipping In Commission If Enabled ***** //
                $commission_include_shipping = wcusage_get_setting_value( 'wcusage_field_commission_include_shipping', '0' );
                if ( $commission_include_shipping && $order->get_total_shipping() ) {
                    $include_shipping_tax = 0;
                    if ( $wcusage_show_tax ) {
                        $include_shipping_tax = $order->get_total_shipping() * $taxpercent;
                    }
                    $included_shipping = $order->get_total_shipping() + $include_shipping_tax;
                    $included_shipping_commission = $included_shipping * $affiliate_commission_amount;
                    $totalcommission = $totalcommission + $included_shipping_commission;
                    // Update Commission Summary
                    if ( is_array( $commission_summary ) ) {
                        $commission_summary['Shipping']['commission'] = "-" . $included_shipping_commission;
                    }
                }
                // ***** Deduct Store Credit Commission ***** //
                $store_credit_used = 0;
                // WebToffee Smart Coupons
                $wt_store_credit_used = $order->get_meta( 'wt_store_credit_used' );
                if ( !empty( $wt_store_credit_used ) ) {
                    if ( is_array( $wt_store_credit_used ) ) {
                        foreach ( $wt_store_credit_used as $credit ) {
                            if ( is_numeric( $credit ) ) {
                                $store_credit_used += $credit;
                            }
                        }
                    } elseif ( is_numeric( $wt_store_credit_used ) ) {
                        $store_credit_used += $wt_store_credit_used;
                    }
                }
                // Credit that was spent as a coupon has already come off the product lines, and
                // so off the commission worked out on them. Only what is left over is deducted
                // here - taking all of it off again would deduct the same credit twice.
                if ( $store_credit_used > 0 && $gift_card_discounts['total'] > 0 ) {
                    $store_credit_used -= (float) $gift_card_discounts['total'] + (float) $gift_card_discounts['total_tax'];
                    if ( $store_credit_used < 0.01 ) {
                        $store_credit_used = 0;
                    }
                }
                // Filter for other store credit plugins
                $store_credit_used = apply_filters( 'wcusage_order_store_credit', $store_credit_used, $order );
                // Store credit is a custom discount (see the setting's description), so the
                // "Include custom discounts in % commission calculations" setting skips it too.
                // So does treating gift cards and store credit as payment: it is then not a
                // discount of any kind.
                if ( $store_credit_used > 0 && !$wcusage_field_commission_before_discount_custom && !$gift_cards_are_payment ) {
                    $store_credit_commission_deduction = $store_credit_used * $blended_commission_rate;
                    $totalcommission = $totalcommission - $store_credit_commission_deduction;
                    // Update Commission Summary
                    if ( is_array( $commission_summary ) ) {
                        $commission_summary['Store Credit']['commission'] = "-" . number_format(
                            (float) $store_credit_commission_deduction,
                            4,
                            '.',
                            ''
                        );
                    }
                } elseif ( is_array( $commission_summary ) ) {
                    // Nothing deducted this time: drop the row an earlier calculation saved, or
                    // the breakdown would go on listing a deduction that is no longer made.
                    unset($commission_summary['Store Credit']);
                }
                // ***** Currency Convert ***** //
                // Amounts here stay in the order's currency (wcusage_calculate_order_data()
                // converts them); this only saves the order's conversion rate, the first time.
                $currency_rate_to_save = wcusage_get_order_currency_rate_to_save( $order );
                if ( null !== $currency_rate_to_save ) {
                    $meta_data['wcusage_currency_conversion'] = $currency_rate_to_save;
                }
                // ***** Check Max Commission ***** //
                $max_commission = wcusage_get_setting_value( 'wcusage_field_order_max_commission', '' );
                if ( $max_commission ) {
                    // The maximum is in the base currency and this commission in the order's, so
                    // the maximum is turned into the order's currency to compare them.
                    $max_commission = (float) $max_commission / wcusage_get_order_currency_rate( $order );
                    if ( $totalcommission > $max_commission ) {
                        $totalcommission = $max_commission;
                    }
                }
                // Filter to edit totalcommission (mirrors wcusage_calculate_edit_commission applied to $all_commission above)
                if ( $totalcommission ) {
                    $totalcommission = apply_filters(
                        'wcusage_calculate_edit_commission',
                        $totalcommission,
                        $orderid,
                        $couponid,
                        $couponuser,
                        'percentage'
                    );
                }
                // Floor negative commission at 0 BEFORE writing to meta, so large custom discounts /
                // store credit can never surface a negative value in the admin order email, reports,
                // or saved order meta. (The returned value is also floored again further below.)
                if ( $totalcommission < 0 ) {
                    $totalcommission = 0;
                }
                // ***** Update Meta ***** //
                $meta_total_commission = wcusage_order_meta( $orderid, 'wcusage_total_commission', true );
                $meta_product_commission = wcusage_order_meta( $orderid, 'wcusage_product_commission', true );
                $wcusage_field_enable_order_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_order_commission_meta', '1' );
                if ( $wcusage_field_enable_order_commission_meta ) {
                    if ( $type != "refunds" && $owns_order_commission ) {
                        if ( $totalcommission || $meta_total_commission ) {
                            if ( $meta_total_commission == "" || !$never_update_commission_meta ) {
                                if ( $save_order_commission_meta ) {
                                    // Store commission with selected rounding mode
                                    $meta_data['wcusage_total_commission'] = wcusage_round_commission_amount( $totalcommission, 2 );
                                }
                            }
                        }
                        if ( $fixed_product_commission_total || $meta_product_commission ) {
                            if ( $meta_product_commission == "" || !$never_update_commission_meta ) {
                                if ( $save_order_commission_meta ) {
                                    $meta_data['wcusage_product_commission'] = $fixed_product_commission_total;
                                }
                            }
                        }
                        // Store fixed_order_commission separately so it is available when reading from meta-cache
                        $meta_fixed_order_commission = wcusage_order_meta( $orderid, 'wcusage_fixed_order_commission', true );
                        if ( $fixed_order_commission || $meta_fixed_order_commission !== '' ) {
                            if ( $meta_fixed_order_commission === '' || !$never_update_commission_meta ) {
                                if ( $save_order_commission_meta ) {
                                    $meta_data['wcusage_fixed_order_commission'] = $fixed_order_commission;
                                }
                            }
                        }
                        if ( $save_order_commission_meta ) {
                            $meta_data['wcusage_commission_summary'] = $commission_summary;
                        }
                        // Keep the freshly computed per-product commission. Reading it back from meta here
                        // would return the previous value (the bulk write happens later), causing the
                        // coupon refresh vs order recalculate flip-flop
                        if ( !$fixed_product_commission_total ) {
                            $fixed_product_commission_total = "0";
                        }
                    }
                } else {
                    if ( $meta_total_commission && !$never_update_commission_meta ) {
                        wcusage_delete_order_meta( $orderid, 'wcusage_total_commission' );
                    }
                    if ( $meta_product_commission && !$never_update_commission_meta ) {
                        wcusage_delete_order_meta( $orderid, 'wcusage_product_commission' );
                    }
                    if ( !$never_update_commission_meta ) {
                        wcusage_delete_order_meta( $orderid, 'wcusage_fixed_order_commission' );
                    }
                }
            } else {
                $totalcommission = wcusage_order_meta( $orderid, 'wcusage_total_commission', true );
                $fixed_product_commission_total = wcusage_order_meta( $orderid, 'wcusage_product_commission', true );
                $fixed_order_commission = wcusage_order_meta( $orderid, 'wcusage_fixed_order_commission', true );
                if ( $fixed_order_commission === '' ) {
                    $fixed_order_commission = 0;
                }
                $commission_summary = wcusage_order_meta( $orderid, 'wcusage_commission_summary', true );
            }
            if ( $orderid && $owns_order_commission ) {
                $wcusage_affiliate_user = wcusage_order_meta( $orderid, 'wcusage_affiliate_user', true );
                if ( isset( $getcoupon[1] ) && $getcoupon[1] != "" ) {
                    if ( $wcusage_affiliate_user != $getcoupon[1] ) {
                        $meta_data['wcusage_affiliate_user'] = $getcoupon[1];
                    }
                }
            }
        }
        if ( !empty( $meta_data ) ) {
            wcusage_update_order_meta_bulk( $orderid, $meta_data, $force_refund_recalculation );
        }
        // Ensure we get current commission, no matter what, if never update meta enabled.
        $never_update_commission_meta = wcusage_get_setting_value( 'wcusage_field_enable_never_update_commission_meta', '0' );
        if ( $force_refund_recalculation ) {
            $never_update_commission_meta = 0;
        }
        $current_commission = wcusage_order_meta( $orderid, 'wcusage_total_commission', true );
        if ( $type != "refunds" && $never_update_commission_meta && $current_commission ) {
            $current_totalcommission = wcusage_order_meta( $orderid, 'wcusage_total_commission', true );
            $current_fixed_product_commission_total = wcusage_order_meta( $orderid, 'wcusage_product_commission', true );
            $current_commission_summary = wcusage_order_meta( $orderid, 'wcusage_commission_summary', true );
            $affiliate_commission_amount = wcusage_order_meta( $orderid, 'wcusage_affiliate_commission_amount', true );
            if ( $current_totalcommission ) {
                $totalcommission = wcusage_order_meta( $orderid, 'wcusage_total_commission', true );
            }
            if ( $current_fixed_product_commission_total ) {
                $fixed_product_commission_total = wcusage_order_meta( $orderid, 'wcusage_product_commission', true );
            }
            $current_fixed_order_commission = wcusage_order_meta( $orderid, 'wcusage_fixed_order_commission', true );
            if ( $current_fixed_order_commission !== '' ) {
                $fixed_order_commission = (float) $current_fixed_order_commission;
            }
            if ( $current_commission_summary ) {
                $commission_summary = wcusage_order_meta( $orderid, 'wcusage_commission_summary', true );
            }
        }
        // Final rounding for returned commission (pre-currency conversion in this function)
        $totalcommission = wcusage_round_commission_amount( $totalcommission, 2 );
        // If less than 0, set to 0
        if ( $totalcommission < 0 ) {
            $totalcommission = 0;
        }
        // Return Values
        $return_array['totalcommission'] = $totalcommission;
        $return_array['fixed_product_commission_total'] = $fixed_product_commission_total;
        $return_array['affiliate_commission_amount'] = $affiliate_commission_amount;
        // Commission Decimal %
        $return_array['refunded_qty'] = $totalrefunds;
        $return_array['fixed_order_commission'] = $fixed_order_commission;
        $return_array['option_affiliate'] = $option_affiliate;
        $return_array['commission_summary'] = $commission_summary;
        // If order status is refunded, return 0 values
        if ( $order_status == "refunded" ) {
            $return_array['totalcommission'] = 0;
            $return_array['fixed_product_commission_total'] = 0;
            $return_array['affiliate_commission_amount'] = 0;
            $return_array['fixed_order_commission'] = 0;
            $return_array['commission_summary'] = array();
        }
        return $return_array;
    }

}
/**
 * Calculates and converts the totals to base currency, based on order currency
 *
 * @param string $currency
 * @param string $coupon_code
 * @param string $type
 * @param bool $refresh
 *
 * @return int
 *
 */
if ( !function_exists( 'wcusage_calculate_currency' ) ) {
    function wcusage_calculate_currency(  $currency, $amount, $default  ) {
        // Calculate the new total for an amount based on currency code
        if ( $default ) {
            return (float) $amount * $default;
        }
        $options = wcusage_get_options();
        $currencynumber = wcusage_get_setting_value( 'wcusage_field_currency_number', '5' );
        // The configured currencies are the same for every value converted in a
        // request, but this used to rebuild them from wcusage_get_default_currency_settings()
        // on every call - one call per configured currency, each re-reading the
        // settings blob and get_woocommerce_currency(). The stats loops convert
        // tens of thousands of values, so the table is built once and reused.
        //
        // The table stays an ordered list of [code, rate] pairs compared with ==,
        // rather than a map keyed by code: the original compared loosely, so a
        // blank configured name matches an empty or null $currency, and a code
        // configured twice is applied twice, in order. Keeping the list and the
        // comparison identical preserves both - and the multiplications happen in
        // the same sequence, so the floating point result is unchanged too. The
        // cost that mattered was rebuilding the list, not walking it.
        static $rate_table = null;
        static $key_currencies = null;
        static $key_number = null;
        static $key_default = null;
        $currencies = ( isset( $options['wcusage_field_currencies'] ) ? $options['wcusage_field_currencies'] : null );
        // The default rows depend on the base currency, so it is part of the key.
        $defaultcurrency = wcusage_get_base_currency();
        if ( null === $rate_table || $key_currencies !== $currencies || $key_number !== $currencynumber || $key_default !== $defaultcurrency ) {
            $rate_table = array();
            for ($i = 1; $i <= $currencynumber; $i++) {
                $get_default_currency_settings = wcusage_get_default_currency_settings( $i );
                $wcusage_field_currency_name = $get_default_currency_settings['wcusage_field_currency_name'];
                $wcusage_field_currency_rate = $get_default_currency_settings['wcusage_field_currency_rate'];
                if ( $wcusage_field_currency_rate ) {
                    $rate_table[] = array($wcusage_field_currency_name, $wcusage_field_currency_rate);
                }
            }
            $key_currencies = $currencies;
            $key_number = $currencynumber;
            $key_default = $defaultcurrency;
        }
        foreach ( $rate_table as $wcusage_rate_entry ) {
            if ( $wcusage_rate_entry[0] == $currency ) {
                $amount = (float) $amount * $wcusage_rate_entry[1];
            }
        }
        return $amount;
    }

}
/**
 * Gets the currency rate for currency code
 *
 * @param string $currency
 *
 * @return int
 *
 */
if ( !function_exists( 'wcusage_get_currency_rate' ) ) {
    function wcusage_get_currency_rate(  $currency  ) {
        // Get the set rates for currency code
        $options = wcusage_get_options();
        $currencynumber = wcusage_get_setting_value( 'wcusage_field_currency_number', '5' );
        $rate = "";
        for ($i = 0; $i <= $currencynumber; $i++) {
            $get_default_currency_settings = wcusage_get_default_currency_settings( $i );
            $wcusage_field_currency_name = $get_default_currency_settings['wcusage_field_currency_name'];
            $wcusage_field_currency_rate = $get_default_currency_settings['wcusage_field_currency_rate'];
            if ( $wcusage_field_currency_name == $currency && $wcusage_field_currency_rate ) {
                $rate = $wcusage_field_currency_rate;
            }
        }
        // Always return a valid float rate, default to 1 if not found or invalid
        $rate = floatval( $rate );
        if ( $rate <= 0 ) {
            $rate = 1.0;
        }
        return $rate;
    }

}
/**
 * The store's base currency: the one stats, commission and payouts are in.
 *
 * Read from the option rather than get_woocommerce_currency(), which currency
 * switchers filter to the shopper's currency on the front end.
 *
 * @return string
 */
if ( !function_exists( 'wcusage_get_base_currency' ) ) {
    function wcusage_get_base_currency() {
        return (string) get_option( 'woocommerce_currency' );
    }

}
/**
 * The rate set for a currency on the "Currencies" settings tab, or 0 when it has none.
 *
 * Unlike wcusage_get_currency_rate() this does not fall back to 1, so "no rate" can be
 * told apart from "worth the same as the base currency". The base currency itself is
 * always 1.
 *
 * @param string $currency
 *
 * @return float
 */
if ( !function_exists( 'wcusage_get_configured_currency_rate' ) ) {
    function wcusage_get_configured_currency_rate(  $currency  ) {
        $currency = (string) $currency;
        if ( '' === $currency ) {
            return 0.0;
        }
        $rate = 0.0;
        $currencynumber = wcusage_get_setting_value( 'wcusage_field_currency_number', '5' );
        for ($i = 1; $i <= $currencynumber; $i++) {
            $row = wcusage_get_default_currency_settings( $i );
            if ( $row['wcusage_field_currency_name'] == $currency && is_numeric( $row['wcusage_field_currency_rate'] ) && (float) $row['wcusage_field_currency_rate'] > 0 ) {
                $rate = (float) $row['wcusage_field_currency_rate'];
            }
        }
        if ( !$rate && $currency === wcusage_get_base_currency() ) {
            $rate = 1.0;
        }
        return $rate;
    }

}
/**
 * Whether each order keeps the conversion rate it was placed with.
 *
 * On when "Save the conversion rate for each order" is ticked, and always while rates
 * are synced daily from a multi-currency plugin: otherwise each day's new rate would
 * change the commission of every order placed before it.
 *
 * @return bool
 */
if ( !function_exists( 'wcusage_currency_save_rate_enabled' ) ) {
    function wcusage_currency_save_rate_enabled() {
        if ( wcusage_get_setting_value( 'wcusage_field_enable_currency_save_rate', '0' ) ) {
            return true;
        }
        return function_exists( 'wcusage_currency_sync_is_enabled' ) && wcusage_currency_sync_is_enabled();
    }

}
/**
 * The conversion rate saved on an order, or "" when it has none or saved rates are off.
 *
 * @param int|WC_Order $order
 *
 * @return string|float
 */
if ( !function_exists( 'wcusage_get_order_saved_currency_rate' ) ) {
    function wcusage_get_order_saved_currency_rate(  $order  ) {
        if ( !wcusage_currency_save_rate_enabled() ) {
            return "";
        }
        $order_id = ( $order instanceof WC_Order ? $order->get_id() : $order );
        $rate = wcusage_order_meta( $order_id, 'wcusage_currency_conversion', true );
        return ( is_numeric( $rate ) && (float) $rate > 0 ? $rate : "" );
    }

}
/**
 * The conversion rate to save on an order now, or null when nothing should be saved.
 *
 * A rate is saved once and then kept: this used to write the current rate again on
 * every status change and every admin save, so the "saved" rate followed the settings
 * after all. Nothing is saved for a currency with no rate set either - the old
 * fallback saved 1, which then stopped the order ever being converted, even once a
 * rate was added for its currency.
 *
 * @param WC_Order $order
 *
 * @return float|null
 */
if ( !function_exists( 'wcusage_get_order_currency_rate_to_save' ) ) {
    function wcusage_get_order_currency_rate_to_save(  $order  ) {
        if ( !$order instanceof WC_Order ) {
            return null;
        }
        if ( !wcusage_get_setting_value( 'wcusage_field_enable_currency', '0' ) || !wcusage_currency_save_rate_enabled() ) {
            return null;
        }
        $saved = wcusage_order_meta( $order->get_id(), 'wcusage_currency_conversion', true );
        if ( is_numeric( $saved ) && (float) $saved > 0 ) {
            return null;
        }
        $rate = wcusage_get_configured_currency_rate( $order->get_currency() );
        return ( $rate > 0 ? $rate : null );
    }

}
/**
 * What one unit of an order's currency is worth in the base currency, as the
 * statistics convert it: 1 when its amounts are not converted.
 *
 * @param WC_Order $order
 *
 * @return float
 */
if ( !function_exists( 'wcusage_get_order_currency_rate' ) ) {
    function wcusage_get_order_currency_rate(  $order  ) {
        $rate = (float) wcusage_convert_order_value_to_currency( $order, 1 );
        return ( $rate > 0 ? $rate : 1.0 );
    }

}
/**
 * Gets the default settings for each currency code, if not settings set.
 *
 * @param int $i
 *
 * @return mixed
 *
 */
if ( !function_exists( 'wcusage_get_default_currency_settings' ) ) {
    function wcusage_get_default_currency_settings(  $i  ) {
        // Get the default settings for currency
        $return_array = [];
        $options = wcusage_get_options();
        // Not get_woocommerce_currency(): currency switchers filter it to the shopper's
        // currency on the front end, which gave that currency's blank row a rate of 1.
        $defaultcurrency = wcusage_get_base_currency();
        if ( isset( $options['wcusage_field_currencies'][$i]['name'] ) ) {
            $wcusage_field_currency_name = $options['wcusage_field_currencies'][$i]['name'];
        } else {
            $wcusage_field_currency_name = "";
        }
        if ( isset( $options['wcusage_field_currencies'][$i]['rate'] ) ) {
            $wcusage_field_currency_rate = $options['wcusage_field_currencies'][$i]['rate'];
        } else {
            $wcusage_field_currency_rate = "";
        }
        // The starter currencies fill rows whose code has never been saved (a new store, or
        // only the rate typed in - autosave stores one field at a time). A row added with
        // "Add New Currency", or one whose code was cleared, stays blank.
        $row_saved = isset( $options['wcusage_field_currencies'][$i] ) && is_array( $options['wcusage_field_currencies'][$i] ) && array_key_exists( 'name', $options['wcusage_field_currencies'][$i] );
        $defaultnum = 1;
        if ( $i == $defaultnum && !$wcusage_field_currency_name && !$row_saved ) {
            $wcusage_field_currency_name = "USD";
        }
        if ( $wcusage_field_currency_name == "USD" && $defaultcurrency == "USD" && !$wcusage_field_currency_rate ) {
            $wcusage_field_currency_rate = 1;
        }
        $defaultnum++;
        if ( $i == $defaultnum && !$wcusage_field_currency_name && !$row_saved ) {
            $wcusage_field_currency_name = "GBP";
        }
        if ( $wcusage_field_currency_name == "GBP" && $defaultcurrency == "GBP" && !$wcusage_field_currency_rate ) {
            $wcusage_field_currency_rate = 1;
        }
        $defaultnum++;
        if ( $i == $defaultnum && !$wcusage_field_currency_name && !$row_saved ) {
            $wcusage_field_currency_name = "EUR";
        }
        if ( $wcusage_field_currency_name == "EUR" && $defaultcurrency == "EUR" && !$wcusage_field_currency_rate ) {
            $wcusage_field_currency_rate = 1;
        }
        $defaultnum++;
        if ( $i == $defaultnum && !$wcusage_field_currency_name && !$row_saved ) {
            $wcusage_field_currency_name = "AUD";
        }
        if ( $wcusage_field_currency_name == "AUD" && $defaultcurrency == "AUD" && !$wcusage_field_currency_rate ) {
            $wcusage_field_currency_rate = 1;
        }
        $defaultnum++;
        if ( $i == $defaultnum && !$wcusage_field_currency_name && !$row_saved ) {
            $wcusage_field_currency_name = "JPY";
        }
        if ( $wcusage_field_currency_name == "JPY" && $defaultcurrency == "JPY" && !$wcusage_field_currency_rate ) {
            $wcusage_field_currency_rate = 1;
        }
        $defaultnum++;
        $return_array['wcusage_field_currency_name'] = $wcusage_field_currency_name;
        $return_array['wcusage_field_currency_rate'] = $wcusage_field_currency_rate;
        return $return_array;
    }

}
/**
 * Gets the base currency symbol for the store
 *
 * @return string
 *
 */
if ( !function_exists( 'wcusage_get_base_currency_symbol' ) ) {
    function wcusage_get_base_currency_symbol() {
        // Gets the base store currency symbol
        $enablecurrency = wcusage_get_setting_value( 'wcusage_field_enable_currency', '0' );
        if ( $enablecurrency && class_exists( 'NumberFormatter' ) ) {
            $currency = get_option( 'woocommerce_currency' );
            $locale = get_locale();
            $formatter = new \NumberFormatter($locale . '@currency=' . $currency, \NumberFormatter::CURRENCY);
            return $formatter->getSymbol( \NumberFormatter::CURRENCY_SYMBOL );
        } else {
            $currency = get_option( 'woocommerce_currency' );
            return get_woocommerce_currency_symbol( $currency );
        }
    }

}
/**
 * Formats the price properly based on WooCommerce settings
 * function code copied and modified version of wc_price() to only format in base store currency code
 *
 * @return string
 *
 */
if ( !function_exists( 'wcusage_format_price' ) ) {
    function wcusage_format_price(  $price, $args = array()  ) {
        $args = apply_filters( 'wc_price_args', wp_parse_args( $args, array(
            'ex_tax_label'       => false,
            'currency'           => get_option( 'woocommerce_currency' ),
            'decimal_separator'  => wc_get_price_decimal_separator(),
            'thousand_separator' => wc_get_price_thousand_separator(),
            'decimals'           => wc_get_price_decimals(),
            'price_format'       => get_woocommerce_price_format(),
        ) ) );
        // Convert to float to avoid issues on PHP 8.
        $price = (float) $price;
        // if $price is int or float
        if ( $price ) {
            $price = round( $price, 2 );
        }
        $original_price = $price;
        $unformatted_price = $price;
        $negative = $price < 0;
        $price = apply_filters( 'raw_woocommerce_price', ( $negative ? $price * -1 : $price ), $original_price );
        $price = apply_filters(
            'formatted_woocommerce_price',
            number_format(
                (float) $price,
                $args['decimals'],
                $args['decimal_separator'],
                $args['thousand_separator']
            ),
            $price,
            $args['decimals'],
            $args['decimal_separator'],
            $args['thousand_separator'],
            $original_price
        );
        if ( apply_filters( 'woocommerce_price_trim_zeros', false ) && $args['decimals'] > 0 ) {
            $price = wc_trim_zeros( $price );
        }
        $formatted_price = (( $negative ? '-' : '' )) . sprintf( $args['price_format'], '<span class="woocommerce-Price-currencySymbol">' . wcusage_get_base_currency_symbol() . '</span>', $price );
        $return = '<span>' . $formatted_price . '</span>';
        if ( $args['ex_tax_label'] && wc_tax_enabled() ) {
            $return .= ' <small class="woocommerce-Price-taxLabel tax_label">' . WC()->countries->ex_tax_or_vat() . '</small>';
        }
        return apply_filters(
            'wc_price',
            $return,
            $price,
            $args,
            $unformatted_price,
            $original_price
        );
    }

}
/**
 * Formats the price with on HTML
 *
 *
 */
function wcusage_format_price_plain(  $price  ) {
    $price = html_entity_decode( strip_tags( wc_price( $price ) ) );
    return $price;
}

/**
 * Gets the total fees for order to add to affiliate dashboard and calculations, if certain certains enabled/disabled.
 *
 * @return array
 *
 */
if ( !function_exists( 'wcusage_get_order_tax_percent' ) ) {
    function wcusage_get_order_tax_percent(  $orderid  ) {
        // Keep the object when one is handed in, rather than reloading it below.
        $passed_order = ( $orderid instanceof WC_Order ? $orderid : null );
        if ( $passed_order ) {
            $orderid = $passed_order->get_id();
        }
        // Static cache to avoid redundant wc_get_order() calls for the same order
        static $tax_percent_cache = array();
        if ( isset( $tax_percent_cache[$orderid] ) ) {
            return $tax_percent_cache[$orderid];
        }
        $order = ( $passed_order ? $passed_order : wc_get_order( $orderid ) );
        if ( $order ) {
            $theordertotal = $order->get_total();
            $theordertotaltax = $order->get_total_tax();
            if ( $theordertotaltax > 0 && $theordertotal > $theordertotaltax ) {
                $taxpercent = (float) $theordertotaltax / ((float) $theordertotal - (float) $theordertotaltax);
            } else {
                $taxpercent = 0;
            }
        } else {
            $taxpercent = 0;
        }
        $tax_percent_cache[$orderid] = $taxpercent;
        return $taxpercent;
    }

}
/**
 * Gets the total fees for order to add to affiliate dashboard and calculations, if certain certains enabled/disabled.
 *
 * @return array
 *
 */
if ( !function_exists( 'wcusage_get_total_fees' ) ) {
    function wcusage_get_total_fees(  $orderid  ) {
        // Keep the object when one is handed in, rather than reloading it below.
        $passed_order = ( $orderid instanceof WC_Order ? $orderid : null );
        if ( $passed_order ) {
            $orderid = $passed_order->get_id();
        }
        // Static cache to avoid redundant wc_get_order() and fee iteration
        static $fees_cache = array();
        if ( isset( $fees_cache[$orderid] ) ) {
            return $fees_cache[$orderid];
        }
        $order = ( $passed_order ? $passed_order : wc_get_order( $orderid ) );
        $taxpercent = wcusage_get_order_tax_percent( $orderid );
        $fee_total_remove = 0;
        $fee_total_add = 0;
        if ( $order instanceof WC_Order ) {
            foreach ( $order->get_items( 'fee' ) as $item_id => $item_fee ) {
                // Negative Fees (Extra Discounts)
                if ( $item_fee->get_total() <= 0 ) {
                    $fee_total_remove += (float) $item_fee->get_total();
                }
                // Positive Fees
                if ( $item_fee->get_total() >= 0 ) {
                    $fee_total_add += (float) $item_fee->get_total();
                }
            }
        }
        $fee_total_remove = abs( $fee_total_remove );
        $fee_total_add = abs( $fee_total_add );
        $return_array = [];
        $return_array['fee_total_remove'] = $fee_total_remove;
        $return_array['fee_total_add'] = $fee_total_add;
        $fees_cache[$orderid] = $return_array;
        return $return_array;
    }

}
/**
 * Gets the total tax that should be removed from order total in statistics (due to calculation statistics settings).
 *
 * @return array
 *
 */
if ( !function_exists( 'wcusage_get_tax_to_remove' ) ) {
    function wcusage_get_tax_to_remove(  $orderid  ) {
        // Ensure $orderid is an integer ID, not a WC_Order object
        if ( $orderid instanceof WC_Order ) {
            $orderid = $orderid->get_id();
        }
        $order = wc_get_order( $orderid );
        $wcusage_show_tax = wcusage_get_setting_value( 'wcusage_field_show_tax', '0' );
        $taxpercent = wcusage_get_order_tax_percent( $orderid );
        if ( $wcusage_show_tax ) {
            // Get Tax To Remove
            $wcusage_field_commission_include_shipping = wcusage_get_setting_value( 'wcusage_field_commission_include_shipping', '0' );
            $shipping_tax = 0;
            if ( !$wcusage_field_commission_include_shipping ) {
                $shipping = $order->get_total_shipping();
                $shipping_tax = $shipping * $taxpercent;
            }
            $wcusage_field_commission_include_fees = wcusage_get_setting_value( 'wcusage_field_commission_include_fees', '0' );
            $fees_tax = 0;
            if ( !$wcusage_field_commission_include_fees ) {
                $total_fees = wcusage_get_total_fees( $orderid );
                $fee_total_added = $total_fees['fee_total_add'];
                $fees_tax = $fee_total_added * $taxpercent;
            }
            $remove_tax = $shipping_tax + $fees_tax;
        } else {
            $remove_tax = 0;
        }
        return $remove_tax;
    }

}