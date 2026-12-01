<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * The exchange rate API selected on the "Currencies" tab: "apilayer", "exchangeratesapi" or "".
 *
 * Stores set up before the provider select existed only have an API key saved, so the
 * provider is worked out from whichever key is there - the settings screen always did
 * this, but the rate update and its cron did not, so for those stores nothing updated.
 *
 * @return string
 */
if ( !function_exists( 'wcusage_get_exchange_source' ) ) {
    function wcusage_get_exchange_source() {
        $source = wcusage_get_setting_value( 'wcusage_field_exchange_source', '' );
        if ( !$source && wcusage_get_setting_value( 'wcusage_field_exchangeratesapi', '' ) ) {
            $source = "exchangeratesapi";
        } elseif ( !$source && wcusage_get_setting_value( 'wcusage_field_apilayer', '' ) ) {
            $source = "apilayer";
        }
        return $source;
    }

}
/**
 * The API key for the selected exchange rate API, or "" when there is none.
 *
 * @return string
 */
if ( !function_exists( 'wcusage_get_exchange_api_key' ) ) {
    function wcusage_get_exchange_api_key() {
        $source = wcusage_get_exchange_source();
        if ( $source == "apilayer" ) {
            return (string) wcusage_get_setting_value( 'wcusage_field_apilayer', '' );
        }
        if ( $source == "exchangeratesapi" ) {
            return (string) wcusage_get_setting_value( 'wcusage_field_exchangeratesapi', '' );
        }
        return '';
    }

}
/**
 * One currency on the "Currencies" tab: its code, its conversion rate and a remove button.
 *
 * Also rendered with $i = "__i__" as the template "Add New Currency" copies.
 *
 * @param int|string $i               Row number.
 * @param string     $name            Currency code.
 * @param string     $rate            Value of one unit in the base currency.
 * @param string     $defaultcurrency The base currency.
 *
 * @return string
 */
if ( !function_exists( 'wcusage_currency_row_html' ) ) {
    function wcusage_currency_row_html(
        $i,
        $name,
        $rate,
        $defaultcurrency
    ) {
        ob_start();
        ?>
    <div class="wcu-currency-row">
      <h3><span class="dashicons dashicons-admin-generic" style="margin-top: 2px;"></span> <?php 
        echo esc_html__( 'Currency', 'woo-coupon-usage' );
        ?> #<span class="wcu-currency-number"><?php 
        echo esc_html( $i );
        ?></span></h3>
      <span style="display: block; float: left;"><span style="margin-left: 35px; font-size: 12px;"><?php 
        echo esc_html__( 'Currency Code:', 'woo-coupon-usage' );
        ?></span><br/> <span style="font-size: 12px;">1.00 x</span> <input type="text" style="max-width: 82px;" id="wcusage_field_currencies_name_<?php 
        echo esc_attr( $i );
        ?>" customid="wcusage_field_currencies" name="wcusage_options[wcusage_field_currencies][<?php 
        echo esc_attr( $i );
        ?>][name]" checktype="customnumber" custom1="<?php 
        echo esc_attr( $i );
        ?>" custom2="name" placeholder="" value="<?php 
        echo esc_attr( $name );
        ?>"></span>
      <span style="display: block; float: left;"><span style="margin-left: 18px; font-size: 12px;"><?php 
        echo esc_html__( 'Conversion:', 'woo-coupon-usage' );
        ?></span><br/>&nbsp;= <input type="number"
      style="max-width: 82px;" lang="en" id="wcusage_field_currencies_rate_<?php 
        echo esc_attr( $i );
        ?>"
      customid="wcusage_field_currencies" name="wcusage_options[wcusage_field_currencies][<?php 
        echo esc_attr( $i );
        ?>][rate]"
      checktype="customnumber" custom1="<?php 
        echo esc_attr( $i );
        ?>" custom2="rate" placeholder="1.00"
      step="any" min="0"
      value="<?php 
        echo esc_attr( $rate );
        ?>" oninput="this.value = this.value.replace(/,/g, '')"> <span style="font-size: 12px;"><?php 
        echo esc_html( $defaultcurrency );
        ?></span></span>
      <span style="display: block; float: left; margin: 17px 0 0 15px;"><button type="button" class="button wcu-currency-remove" title="<?php 
        echo esc_attr__( 'Remove this currency', 'woo-coupon-usage' );
        ?>"><span class="dashicons dashicons-trash" style="margin-top: 4px; font-size: 16px;"></span> <?php 
        echo esc_html__( 'Remove', 'woo-coupon-usage' );
        ?></button></span>
      <div style="clear: both;"></div><br/><hr/>
    </div>
    <?php 
        return ob_get_clean();
    }

}
/**
 * Saves the whole currency list after "Add New Currency" or "Remove" (automatic saving).
 *
 * Every field of a row autosaves by its row number, so removing a row renumbers the
 * ones after it; the list is stored in one go, numbered 1, 2, 3..., with its count.
 */
if ( !function_exists( 'wcusage_ajax_save_currency_rows' ) ) {
    function wcusage_ajax_save_currency_rows() {
        if ( !current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array(
                'message' => 'Unauthorized',
            ), 403 );
        }
        check_ajax_referer( 'wcusage_dashboard_settings_ajax_nonce' );
        $rows = ( isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ? wp_unslash( $_POST['rows'] ) : array() );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field is sanitised below.
        $table = array();
        $i = 0;
        foreach ( $rows as $row ) {
            if ( !is_array( $row ) ) {
                continue;
            }
            $i++;
            $name = ( isset( $row['name'] ) ? strtoupper( trim( sanitize_text_field( $row['name'] ) ) ) : '' );
            $rate = ( isset( $row['rate'] ) ? str_replace( ',', '', trim( sanitize_text_field( $row['rate'] ) ) ) : '' );
            if ( '' !== $rate && (!is_numeric( $rate ) || (float) $rate < 0) ) {
                $rate = '';
            }
            $table[$i] = array(
                'name' => $name,
                'rate' => $rate,
            );
        }
        $saved = wcusage_update_options_merge( array(
            'wcusage_field_currencies'      => $table,
            'wcusage_field_currency_number' => (string) $i,
        ) );
        if ( false === $saved ) {
            wp_send_json_error( array(
                'message' => ( function_exists( 'wcusage_settings_write_failed_message' ) ? wcusage_settings_write_failed_message() : __( 'The currencies could not be saved.', 'woo-coupon-usage' ) ),
            ) );
        }
        wp_send_json_success( array(
            'count' => $i,
        ) );
    }

}
add_action( 'wp_ajax_wcusage_save_currency_rows', 'wcusage_ajax_save_currency_rows' );
if ( !function_exists( 'wcusage_field_cb_currency' ) ) {
    function wcusage_field_cb_currency(  $args  ) {
        $options = wcusage_get_options();
        ?>

	<h1><?php 
        echo esc_html__( 'Multi-Currency Settings', 'woo-coupon-usage' );
        ?></h1>

  <hr/>

	<p>- <?php 
        echo esc_html__( 'In this section, you can manage multi-currency settings, if you are using a multi currency plugin.', 'woo-coupon-usage' );
        ?></p>

  <p>- <?php 
        echo esc_html__( 'This will then automatically convert all the stats, order totals and commission on the affiliate dashboard into your base store currency, even if the order is made in a different currency.', 'woo-coupon-usage' );
        ?></p>

  <p>- <?php 
        echo esc_html__( 'NOTE: Updating the conversion rates below will only update the totals for NEW orders (if the affiliate dashboard has been viewed at-least once).', 'woo-coupon-usage' );
        ?></p>

    <p>
      - <?php 
        printf( wp_kses_post( __( 'To completely refresh each of your affiliate dashboards stats for past orders, with the new conversion rates, %s and click "refresh all data". (The first page load for each dashboard may take slightly longer.)', 'woo-coupon-usage' ) ), '<a href="#" onclick="wcusage_go_to_settings(\'#tab-debug\', \'#wcusage_field_enable_coupon_all_stats_meta_p\');">go to the debug settings tab</a>' );
        ?>
  </p>

  <br/><hr/>

  <?php 
        $wcusage_field_currencies = wcusage_get_setting_value( 'wcusage_field_currencies', '' );
        ?>

  <!-- Main Currency -->
  <?php 
        wcusage_setting_toggle_option(
            'wcusage_field_enable_currency',
            0,
            esc_html__( 'Enable multi currency settings.', 'woo-coupon-usage' ),
            '0px'
        );
        ?>

  <?php 
        wcusage_setting_toggle( '.wcusage_field_enable_currency', '.wcu-field-section-currency' );
        // Show or Hide
        ?>
  <span class="wcu-field-section-currency">

  <br/><br/>

  <!-- Main Currency -->
  <?php 
        // The base currency, not get_woocommerce_currency(), which a currency switcher can change.
        $defaultcurrency = wcusage_get_base_currency();
        ?>
  <strong><?php 
        echo esc_html__( 'Base Store Currency:', 'woo-coupon-usage' );
        ?></strong> <?php 
        echo esc_html( $defaultcurrency );
        echo wcusage_setting_info_icon( esc_html__( 'This is the base currency for your store, in which totals/commission will be converted to. You can change this in the WooCommerce settings.', 'woo-coupon-usage' ) );
        ?><br/>

  <br/><br/>

  <!-- Sync rates from the store's multi-currency plugin -->
  <?php 
        $wcusage_sync_available = function_exists( 'wcusage_currency_sync_detect' ) && wcu_fs()->can_use_premium_code();
        $wcusage_sync_provider = ( $wcusage_sync_available ? wcusage_currency_sync_detect() : '' );
        $wcusage_sync_label = ( $wcusage_sync_provider ? wcusage_currency_sync_provider_label( $wcusage_sync_provider ) : '' );
        $wcusage_sync_supported = 'CURCY, FOX (WOOCS), WPML Multicurrency (WCML), WooPayments Multi-Currency, Aelia Currency Switcher, YayCurrency, Price Based on Country';
        ?>
  <div class="wcu-currency-sync-section"<?php 
        if ( !$wcusage_sync_available ) {
            ?> style="opacity: 0.5; pointer-events: none;"<?php 
        }
        ?>>

    <h3><span class="dashicons dashicons-update" style="margin-top: 2px;"></span> <?php 
        echo esc_html__( 'Sync Rates From Your Currency Plugin', 'woo-coupon-usage' );
        if ( !wcu_fs()->can_use_premium_code() ) {
            ?> (Pro)<?php 
        }
        echo wcusage_setting_info_icon( 
            /* translators: %s: list of supported plugins */
            sprintf( esc_html__( 'Use the exchange rates your multi-currency plugin already keeps, instead of entering them below or fetching them from an exchange rate API. Supported: %s.', 'woo-coupon-usage' ), esc_html( $wcusage_sync_supported ) )
         );
        ?></h3>

    <?php 
        if ( $wcusage_sync_label ) {
            ?>
    <p class="wcu-currency-sync-detected" style="display: inline-flex; align-items: center; gap: 8px; margin: 2px 0 14px; padding: 8px 14px 8px 10px; border: 1px solid var(--wcu-st-accent, #1c7a38); border-left-width: 4px; border-radius: 6px; background: var(--wcu-st-accent-soft, #edf8f0); color: var(--wcu-st-text-2, #344054); line-height: 1.4;">
      <span class="dashicons dashicons-yes-alt" style="flex: none; color: var(--wcu-st-accent, #1c7a38); font-size: 20px; width: 20px; height: 20px;" aria-hidden="true"></span>
      <span><?php 
            echo esc_html__( 'Detected:', 'woo-coupon-usage' );
            ?> <strong style="color: var(--wcu-st-text, #101828);"><?php 
            echo esc_html( $wcusage_sync_label );
            ?></strong></span>
    </p>
    <?php 
        } else {
            ?>
    <p class="wcu-currency-sync-detected wcu-currency-sync-not-detected" style="display: inline-flex; align-items: flex-start; gap: 8px; margin: 2px 0 14px; padding: 8px 14px 8px 10px; border: 1px solid var(--wcu-st-border-strong, #d0d5dd); border-left-width: 4px; border-radius: 6px; background: var(--wcu-st-surface, #f9fafb); color: var(--wcu-st-muted, #475467); line-height: 1.4;">
      <span class="dashicons dashicons-info-outline" style="flex: none; color: var(--wcu-st-subtle, #667085); font-size: 20px; width: 20px; height: 20px;" aria-hidden="true"></span>
      <span>
        <strong style="color: var(--wcu-st-text-2, #344054);"><?php 
            echo esc_html__( 'No supported multi-currency plugin is active.', 'woo-coupon-usage' );
            ?></strong><br/>
        <?php 
            /* translators: %s: list of supported plugins */
            printf( esc_html__( 'Supported: %s.', 'woo-coupon-usage' ), esc_html( $wcusage_sync_supported ) );
            ?>
      </span>
    </p>
    <?php 
        }
        ?>

    <?php 
        $wcusage_sync_toggle_label = ( $wcusage_sync_label ? sprintf( __( 'Sync conversion rates daily from %s.', 'woo-coupon-usage' ), $wcusage_sync_label ) : __( 'Sync conversion rates daily from your multi-currency plugin.', 'woo-coupon-usage' ) );
        wcusage_setting_toggle_option(
            'wcusage_field_currency_sync',
            0,
            esc_html( $wcusage_sync_toggle_label ),
            '0px',
            esc_html__( 'Once a day, and straight away when you turn this on, the conversion rates below are updated from your currency plugin\'s exchange rates (including any exchange fee it adds), and any currency it has that is not listed below is added.', 'woo-coupon-usage' ) . ' ' . esc_html__( 'While this is on, each order also keeps the conversion rate it was placed with, so a later change in the rates does not change commission already earned.', 'woo-coupon-usage' )
        );
        ?>

    <?php 
        wcusage_setting_toggle( '.wcusage_field_currency_sync', '.wcu-field-section-currency-sync' );
        // Show or Hide
        ?>
    <div class="wcu-field-section-currency-sync">
      <?php 
        $wcusage_sync_status = ( $wcusage_sync_available ? get_option( 'wcusage_currency_sync_status' ) : false );
        if ( is_array( $wcusage_sync_status ) && !empty( $wcusage_sync_status['time'] ) ) {
            $wcusage_sync_when = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $wcusage_sync_status['time'] );
            if ( !empty( $wcusage_sync_status['success'] ) ) {
                $wcusage_sync_parts = array();
                if ( !empty( $wcusage_sync_status['updated'] ) ) {
                    /* translators: %s: currency codes */
                    $wcusage_sync_parts[] = sprintf( __( 'Updated: %s.', 'woo-coupon-usage' ), implode( ', ', (array) $wcusage_sync_status['updated'] ) );
                }
                if ( !empty( $wcusage_sync_status['added'] ) ) {
                    /* translators: %s: currency codes */
                    $wcusage_sync_parts[] = sprintf( __( 'Added: %s.', 'woo-coupon-usage' ), implode( ', ', (array) $wcusage_sync_status['added'] ) );
                }
                if ( !$wcusage_sync_parts ) {
                    $wcusage_sync_parts[] = __( 'No rates had changed.', 'woo-coupon-usage' );
                }
                echo '<p style="color: green;">' . esc_html( 
                    /* translators: 1: plugin name, 2: date and time */
                    sprintf( __( 'Last synced from %1$s: %2$s.', 'woo-coupon-usage' ), wcusage_currency_sync_provider_label( $wcusage_sync_status['provider'] ), $wcusage_sync_when ) . ' ' . implode( ' ', $wcusage_sync_parts )
                 ) . '</p>';
            } else {
                echo '<p style="color: red;">' . esc_html( 
                    /* translators: 1: date and time, 2: error message */
                    sprintf( __( 'The last sync (%1$s) did not work: %2$s The rates below were left as they were.', 'woo-coupon-usage' ), $wcusage_sync_when, $wcusage_sync_status['message'] )
                 ) . '</p>';
            }
        } else {
            echo '<p>' . esc_html__( 'Not synced yet.', 'woo-coupon-usage' ) . '</p>';
        }
        if ( $wcusage_sync_provider ) {
            $wcusage_sync_now_url = wp_nonce_url( admin_url( 'admin-post.php?action=wcusage_currency_sync_now' ), 'wcusage_currency_sync_now' );
            echo '<p><a href="' . esc_url( $wcusage_sync_now_url ) . '" class="button">' . esc_html__( 'Sync now', 'woo-coupon-usage' ) . '</a></p>';
        }
        ?>
    </div>

  </div>

  <br/>

  <!-- Conversion Rates -->
  <h3><span class="dashicons dashicons-money-alt" style="margin-top: 2px;"></span> <?php 
        echo esc_html__( 'Conversion Rates', 'woo-coupon-usage' );
        echo wcusage_setting_info_icon( 
            /* translators: %s: base currency code */
            sprintf( esc_html__( 'What one unit of each currency is worth in your base store currency (%s). Orders placed in these currencies are converted with these rates for commission and statistics.', 'woo-coupon-usage' ), esc_html( $defaultcurrency ) )
         );
        ?></h3>

  <!-- Save Rate -->
  <?php 
        wcusage_setting_toggle_option(
            'wcusage_field_enable_currency_save_rate',
            0,
            esc_html__( 'Save the conversion rate for each order.', 'woo-coupon-usage' ),
            '0px',
            esc_html__( 'With this enabled, it will permanently save and use the conversion rate that was set at the time the order is created, even if you update the rates below.', 'woo-coupon-usage' ) . ' ' . esc_html__( '(This is saved as meta data "wcusage_currency_conversion" for the order.)', 'woo-coupon-usage' ) . ' ' . esc_html__( 'Note: When enabled, any existing orders that do not currently have a conversion rate set, will save the rate as the rate set below (when the affiliate dashboard is next loaded).', 'woo-coupon-usage' )
        );
        ?>
  <p class="wcu-currency-save-rate-forced" style="display: none; margin-top: 5px;"><i><?php 
        echo esc_html__( 'Always on while rates are synced from your currency plugin.', 'woo-coupon-usage' );
        ?></i></p>

  <br/>

  <hr/>

  <?php 
        if ( isset( $_GET['update_conversion_rates'] ) ) {
            // A plain link used to run this, so any page could make an admin's browser do it.
            if ( isset( $_GET['_wcunonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wcunonce'] ) ), 'wcusage_update_conversion_rates' ) ) {
                do_action( 'wcusage_hook_update_conversion_rates' );
            } else {
                echo '<div class="notice notice-error is-dismissable"><p>' . esc_html__( 'The link to update the conversion rates has expired. Please click "Get Rates" again.', 'woo-coupon-usage' ) . '</p></div>';
            }
        }
        if ( $wcusage_sync_label ) {
            /* translators: %s: plugin name */
            echo '<p class="wcu-currency-synced-note" style="display: none;"><i>' . esc_html( sprintf( __( 'The conversion rates below are synced from %s, so they cannot be edited here.', 'woo-coupon-usage' ), $wcusage_sync_label ) ) . '</i></p>';
        }
        // The currencies, added and removed with the buttons below. The count is still stored
        // (everything that reads the rates loops up to it), kept in step from the list.
        $currencynumber = (int) wcusage_get_setting_value( 'wcusage_field_currency_number', '5' );
        ?>
  <input type="hidden" id="wcusage_field_currency_number" name="wcusage_options[wcusage_field_currency_number]" value="<?php 
        echo esc_attr( $currencynumber );
        ?>">

  <div id="wcu-currency-rows">
  <?php 
        for ($i = 1; $i <= $currencynumber; $i++) {
            $get_default_currency_settings = wcusage_get_default_currency_settings( $i );
            echo wcusage_currency_row_html(
                $i,
                $get_default_currency_settings['wcusage_field_currency_name'],
                $get_default_currency_settings['wcusage_field_currency_rate'],
                $defaultcurrency
            );
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
        }
        ?>
  </div>

  <p class="wcu-currency-empty"<?php 
        if ( $currencynumber > 0 ) {
            ?> style="display: none;"<?php 
        }
        ?>><i><?php 
        echo esc_html__( 'No currencies added yet.', 'woo-coupon-usage' );
        ?></i></p>

  <p><button type="button" class="button wcu-currency-add"><span class="dashicons dashicons-plus-alt2" style="margin-top: 4px; font-size: 16px;"></span> <?php 
        echo esc_html__( 'Add New Currency', 'woo-coupon-usage' );
        ?></button></p>

  <script type="text/html" id="wcu-currency-row-template"><?php 
        echo wcusage_currency_row_html(
            '__i__',
            '',
            '',
            $defaultcurrency
        );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the function.
        ?></script>

  <br/>

  </span>

  <script type="text/javascript">
  jQuery(document).ready(function($) {
    var $rows = $('#wcu-currency-rows');

    // While rates are synced, the next sync would overwrite any rate typed in, and the
    // exchange rate API would compete with the sync, so both are put out of reach. The
    // sync decides which currencies are listed, so adding and removing them is too.
    function wcuCurrencySyncState() {
      var on = $('#wcusage_field_currency_sync').prop('checked') && $('#wcusage_field_currency_sync').closest('.wcu-currency-sync-section').css('pointer-events') !== 'none';
      $('input[id^="wcusage_field_currencies_rate_"]').prop('readonly', on).css('opacity', on ? 0.6 : '');
      $('.wcu-currency-synced-note, .wcu-currency-save-rate-forced').toggle(on);
      $('.wcu-currency-api-section').toggle(!on);
      $('.wcu-currency-add, .wcu-currency-remove').toggle(!on);
    }
    $('#wcusage_field_currency_sync').on('change', wcuCurrencySyncState);
    wcuCurrencySyncState();

    function wcuCurrencyManualSaving() {
      var $select = $('#wcusage_field_settings_legacy');
      if ($select.length) { return $select.val() === '1'; }
      return $('.wcusage_field_settings_legacy').is(':checked');
    }

    // Rows are numbered 1, 2, 3... with no gaps, in the field names and in the custom1
    // attribute each field autosaves with, so they are renumbered after every change.
    function wcuCurrencyRenumber() {
      var $list = $rows.children('.wcu-currency-row');
      $list.each(function(n) {
        var i = n + 1;
        $(this).find('.wcu-currency-number').text(i);
        $(this).find('input[customid="wcusage_field_currencies"]').each(function() {
          var part = $(this).attr('custom2');
          $(this).attr({
            id: 'wcusage_field_currencies_' + part + '_' + i,
            name: 'wcusage_options[wcusage_field_currencies][' + i + '][' + part + ']',
            custom1: i
          });
        });
      });
      $('#wcusage_field_currency_number').val($list.length);
      $('.wcu-currency-empty').toggle(!$list.length);
    }

    // Automatic saving stores the whole list at once. With manual saving the list is
    // posted with the form, and the change only marks the page as having unsaved changes
    // (a native event, which the settings script counts; a jQuery-triggered one it ignores).
    function wcuCurrencySave() {
      if (wcuCurrencyManualSaving() || !window.wcusageUpdate) {
        document.getElementById('wcusage_field_currency_number').dispatchEvent(new Event('change', { bubbles: true }));
        return;
      }
      var rows = [];
      $rows.children('.wcu-currency-row').each(function() {
        rows.push({ name: $(this).find('[custom2="name"]').val(), rate: $(this).find('[custom2="rate"]').val() });
      });
      $(document).trigger('wcusage:settings-saving', ['wcusage_field_currencies']);
      $.post(window.wcusageUpdate.ajax_url, { action: 'wcusage_save_currency_rows', _ajax_nonce: window.wcusageUpdate.nonce, rows: rows })
        .done(function(response) {
          var ok = response && response.success;
          $(document).trigger(ok ? 'wcusage:settings-saved' : 'wcusage:settings-save-failed', ['wcusage_field_currencies']);
          if (!ok) { alert((response && response.data && response.data.message) ? response.data.message : <?php 
        echo wp_json_encode( __( 'The currencies could not be saved.', 'woo-coupon-usage' ) );
        ?>); }
        })
        .fail(function() {
          $(document).trigger('wcusage:settings-save-failed', ['wcusage_field_currencies']);
          alert(<?php 
        echo wp_json_encode( __( 'The currencies could not be saved.', 'woo-coupon-usage' ) );
        ?>);
        });
    }

    $('.wcu-currency-add').on('click', function() {
      var i = $rows.children('.wcu-currency-row').length + 1;
      var $row = $($('#wcu-currency-row-template').html().replace(/__i__/g, i));
      $rows.append($row);
      // Styled as a card like the rows that were there when the page loaded.
      if (typeof window.wcusageBuildSettingsCards === 'function') {
        window.wcusageBuildSettingsCards($row[0]);
      }
      wcuCurrencyRenumber();
      wcuCurrencySyncState();
      wcuCurrencySave();
      $row.find('[custom2="name"]').trigger('focus');
    });

    $rows.on('click', '.wcu-currency-remove', function() {
      $(this).closest('.wcu-currency-row').remove();
      wcuCurrencyRenumber();
      wcuCurrencySave();
    });
  });
  </script>

  <span class="wcu-currency-api-section" <?php 
        if ( !wcu_fs()->can_use_premium_code() ) {
            ?>style="opacity: 0.5; pointer-events: none;"<?php 
        }
        ?>>

    <h3><span class="dashicons dashicons-admin-generic" style="margin-top: 2px;"></span> <?php 
        echo esc_html__( 'Automated Conversion Rates', 'woo-coupon-usage' );
        if ( !wcu_fs()->can_use_premium_code() ) {
            ?> (Pro)<?php 
        }
        ?></h3>

    <p><?php 
        echo esc_html__( 'This feature allows you to collect the conversion rates automatically from an Exchange Rates API.', 'woo-coupon-usage' );
        ?></p>

    <p><?php 
        echo esc_html__( 'Exchange rates will be updated automatically every 12 hours, or you can click the button below to update it now.', 'woo-coupon-usage' );
        ?><br/></p>

    <br/>

    <!-- Conversion Rates API -->
    <?php 
        $wcusage_field_exchange_source = wcusage_get_exchange_source();
        ?>

    <strong><?php 
        echo esc_html__( 'Select an API Provider:', 'woo-coupon-usage' );
        ?></strong><br/>

    <select name="wcusage_options[wcusage_field_exchange_source]" id="wcusage_field_exchange_source" class="wcusage_field_exchange_source">
        <option value="">-</option>
        <option value="apilayer" <?php 
        if ( $wcusage_field_exchange_source == "apilayer" ) {
            ?>selected<?php 
        }
        ?>><?php 
        echo esc_html__( 'apilayer.com', 'woo-coupon-usage' ) . " " . esc_html__( '(Recommended)', 'woo-coupon-usage' );
        ?></option>
        <option value="exchangeratesapi" <?php 
        if ( $wcusage_field_exchange_source == "exchangeratesapi" ) {
            ?>selected<?php 
        }
        ?>><?php 
        echo esc_html__( 'exchangeratesapi.io', 'woo-coupon-usage' );
        ?></option>
    </select>

    <script type="text/javascript">
    jQuery(document).ready(function($) {

        // Hide all divs
        $('.show_field_exchangeratesapi').hide();
        $('.show_field_apilayer').hide();

        // Initial check on page load
        toggleRatesDivs($('#wcusage_field_exchange_source').val());

        // On select change
        $('#wcusage_field_exchange_source').on('change', function() {
            toggleRatesDivs($(this).val());
        });

        function toggleRatesDivs(value) {
            if (value == 'exchangeratesapi') {
                $('.show_field_exchangeratesapi').show();
                $('.show_field_apilayer').hide();
                $('.show_field_currency_button').show();
            } else if (value == 'apilayer') {
                $('.show_field_apilayer').show();
                $('.show_field_exchangeratesapi').hide();
                $('.show_field_currency_button').show();
            } else {
                $('.show_field_exchangeratesapi').hide();
                $('.show_field_apilayer').hide();
                $('.show_field_currency_button').hide();
            }
        }
    });
    </script>

    <br/><br/>

    <div class="show_field_exchangeratesapi">

      <p><?php 
        echo esc_html__( 'Signup for a free "Exchangerates API" account to get your API key', 'woo-coupon-usage' );
        ?>: <a href="https://exchangeratesapi.io/#pricing_plan" target="_blank">https://exchangeratesapi.io</a><br/></p>

      <?php 
        if ( $defaultcurrency != "EUR" ) {
            ?>

      <br/>

      <p style="font-weight: bold;"><?php 
            echo esc_html__( 'Note: Currently only the "EUR" base store currency is supported on the free API plan.', 'woo-coupon-usage' );
            ?></p>

      <p style="font-weight: bold;"><?php 
            echo sprintf( esc_html__( 'If you need to use a different base currency (%s), you will need to upgrade to the "Basic" API plan.', 'woo-coupon-usage' ), esc_html( $defaultcurrency ) );
            ?></p>

      <?php 
        }
        ?>

      <br/>

      <?php 
        $exchangeratesapi = wcusage_get_setting_value( 'wcusage_field_exchangeratesapi', '' );
        ?>
      <?php 
        wcusage_setting_text_option(
            'wcusage_field_exchangeratesapi',
            $exchangeratesapi,
            esc_html__( 'Exchangerates API Key', 'woo-coupon-usage' ) . ":",
            '0px'
        );
        ?>

    </div>

    <div class="show_field_apilayer">

      <p><?php 
        echo esc_html__( 'Signup for a free "APILayer" account to get your API key', 'woo-coupon-usage' );
        ?>: <a href="https://apilayer.com/marketplace/exchangerates_data-api" target="_blank">https://apilayer.com/marketplace/exchangerates_data-api</a><br/></p>

      <br/>

      <p style="font-weight: bold;"><?php 
        echo esc_html__( 'The APILayer free plan should support all base currencies and 100 requests/month which is all that is required.', 'woo-coupon-usage' );
        ?></p>

      <br/>

      <?php 
        $apilayer = wcusage_get_setting_value( 'wcusage_field_apilayer', '' );
        ?>
      <?php 
        wcusage_setting_text_option(
            'wcusage_field_apilayer',
            $apilayer,
            esc_html__( 'APILayer API Key', 'woo-coupon-usage' ) . ":",
            '0px'
        );
        ?>

    </div>

    <!-- Add a form with an 'Update Conversion Rates' button -->
    <br/><a onclick="window.location.href='<?php 
        echo esc_attr( add_query_arg( array(
            'update_conversion_rates' => '1',
            '_wcunonce'               => wp_create_nonce( 'wcusage_update_conversion_rates' ),
        ) ) );
        ?>';"
    class="show_field_currency_button button button-primary" style="background: green; font-size: 12px; font-weight: bold;"><?php 
        echo esc_html__( 'Get Rates', 'woo-coupon-usage' );
        ?></a>

  </span>

	</div>

 <?php 
    }

}
// end function_exists wcusage_field_cb_currency