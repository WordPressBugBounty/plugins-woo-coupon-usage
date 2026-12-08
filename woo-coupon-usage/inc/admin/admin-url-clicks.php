<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* 
* Create Clicks Admin Page
*/
function wcusage_admin_clicks_page_html() {
if ( ! wcusage_check_admin_access() ) {
  return;
}
?>

<?php wcusage_enqueue_font_awesome(); ?>

<!-- Check Website Field Enabled -->
<?php
$wcusage_click_enable_website = wcusage_get_setting_value('wcusage_field_click_enable_website', '0');
$wcusage_field_track_click_ip = wcusage_get_setting_value('wcusage_field_track_click_ip', '1');
$wcusage_store_cookies = wcusage_get_setting_value('wcusage_field_store_cookies', '1');
?>

<?php if(!$wcusage_click_enable_website) { ?>
<style>.column-website { display: none; }</style>
<?php } ?>
<?php if(!$wcusage_store_cookies) { ?>
<style>.column-converted { display: none; }</style>
<?php } ?>

<!-- Delete Click Entry When Click Delete Button -->
<?php
if(isset($_POST['_wpnonce'])) {
  $nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
  if(isset($_POST['wcu-status-delete']) && wp_verify_nonce( $nonce, 'delete_url' )  ){
  	$postid = sanitize_text_field( $_POST['wcu-id'] );
  	$delete = wcusage_delete_click_entry($postid);
  }
}
?>

<!-- Add BlackList IP/ID When When Click Button -->
<?php
if(isset($_POST['_wpnonce'])) {
  $nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
  if(isset($_POST['wcu-blacklist-ipaddress']) && wp_verify_nonce( $nonce, 'blacklist_url' )  ){
    $option_group = get_option('wcusage_options');
    $existing_block_ips = isset($option_group['wcusage_field_fraud_block_ips']) ? $option_group['wcusage_field_fraud_block_ips'] : '';
    $wcusage_field_fraud_block_ips = wc_sanitize_textarea($existing_block_ips . "\n" . sanitize_text_field( wp_unslash( $_POST['wcu-blacklist-ipaddress'] ) ));
    $wcusage_field_fraud_block_ips = preg_replace("/(^[\r\n]*|[\r\n]+)[\s\t]*[\r\n]+/", "\n", $wcusage_field_fraud_block_ips); /* Remove Empty Lines */
    $option_group['wcusage_field_fraud_block_ips'] = $wcusage_field_fraud_block_ips;
    update_option( 'wcusage_options', $option_group );
  }
}
?>

<!-- Remove BlackList IP/ID When When Click Button -->
<?php
if(isset($_POST['_wpnonce'])) {
  $nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
  if(isset($_POST['wcu-blacklist-ipaddress-remove']) && wp_verify_nonce( $nonce, 'blacklist_url' )  ){
    $option_group = get_option('wcusage_options');
    // Remove only the line that exactly matches. A plain text replace would also
    // cut it out of other entries (removing "1.2.3.4" broke "11.2.3.45").
    $remove_ip = trim( sanitize_text_field( wp_unslash( $_POST['wcu-blacklist-ipaddress-remove'] ) ) );
    $existing_block_ips = isset($option_group['wcusage_field_fraud_block_ips']) ? $option_group['wcusage_field_fraud_block_ips'] : '';
    $block_lines = preg_split( "/\r\n|\r|\n/", (string) $existing_block_ips );
    $block_lines = array_filter( array_map( 'trim', $block_lines ), function( $line ) use ( $remove_ip ) {
      return $line !== '' && $line !== $remove_ip;
    } );
    $wcusage_field_fraud_block_ips = wc_sanitize_textarea( implode( "\n", $block_lines ) );
    $option_group['wcusage_field_fraud_block_ips'] = $wcusage_field_fraud_block_ips;
    update_option( 'wcusage_options', $option_group );
  }
}
?>

<?php if( !wcu_fs()->can_use_premium_code() ) { ?>
<style type="text/css">.column-campaign { display: none; }</style>
<?php } ?>

<?php
$input_coupon    = isset( $_GET['coupon'] ) ? sanitize_text_field( wp_unslash( $_GET['coupon'] ) ) : '';
$input_campaign  = isset( $_GET['campaign'] ) ? sanitize_text_field( wp_unslash( $_GET['campaign'] ) ) : '';
$input_referrer  = isset( $_GET['referrer'] ) ? sanitize_text_field( wp_unslash( $_GET['referrer'] ) ) : '';
$input_converted = isset( $_GET['converted'] ) ? sanitize_text_field( wp_unslash( $_GET['converted'] ) ) : '';
$has_filters     = '' !== $input_coupon || '' !== $input_campaign || '' !== $input_referrer || '' !== $input_converted;
?>

<!-- Output Page -->
<div class="wrap wcusage-admin-page wcu-clicks-page">

  <?php do_action( 'wcusage_hook_dashboard_page_header', ''); ?>

  <?php
  wcusage_admin_page_title(
    get_admin_page_title(),
    esc_html__( 'Track and manage all affiliate referral URL visits.', 'woo-coupon-usage' ),
    current_user_can( 'manage_options' ) ? array(
      array(
        'label' => __( 'Referral Link Settings', 'woo-coupon-usage' ),
        'url'   => admin_url( 'admin.php?page=wcusage_settings&section=tab-urls' ),
        'icon'  => 'fa-solid fa-gear',
      ),
    ) : array(),
    'fas fa-mouse-pointer'
  );
  ?>

  <form method="get" class="wcu-clicks-filters">
    <input type="hidden" name="page" value="wcusage_clicks">
    <span class="wcu-clicks-filters-label"><i class="fas fa-filter" aria-hidden="true"></i> <?php echo esc_html__( 'Filters', 'woo-coupon-usage' ); ?></span>
    <input type="search" name="coupon" value="<?php echo esc_attr( $input_coupon ); ?>" placeholder="<?php echo esc_attr__( 'Coupon Code', 'woo-coupon-usage' ); ?>..." aria-label="<?php echo esc_attr__( 'Coupon Code', 'woo-coupon-usage' ); ?>">
    <?php if( wcu_fs()->can_use_premium_code() ) { ?>
    <input type="search" name="campaign" value="<?php echo esc_attr( $input_campaign ); ?>" placeholder="<?php echo esc_attr__( 'Campaign', 'woo-coupon-usage' ); ?>..." aria-label="<?php echo esc_attr__( 'Campaign', 'woo-coupon-usage' ); ?>">
    <?php } ?>
    <input type="search" name="referrer" value="<?php echo esc_attr( $input_referrer ); ?>" placeholder="<?php echo esc_attr__( 'Referrer URL', 'woo-coupon-usage' ); ?>..." aria-label="<?php echo esc_attr__( 'Referrer URL', 'woo-coupon-usage' ); ?>">
    <?php if($wcusage_store_cookies) { ?>
    <select name="converted" aria-label="<?php echo esc_attr__( 'Converted', 'woo-coupon-usage' ); ?>">
      <option value=""><?php echo esc_html__( 'Converted', 'woo-coupon-usage' ); ?>...</option>
      <option value="1" <?php selected( $input_converted, '1' ); ?>><?php echo esc_html__( 'Yes', 'woo-coupon-usage' ); ?></option>
      <option value="0" <?php selected( $input_converted, '0' ); ?>><?php echo esc_html__( 'No', 'woo-coupon-usage' ); ?></option>
    </select>
    <?php } ?>
    <button type="submit" class="button"><?php echo esc_html__( 'Filter', 'woo-coupon-usage' ); ?></button>
    <?php if ( $has_filters ) { ?>
    <a href="<?php echo esc_url( admin_url( 'admin.php?page=wcusage_clicks' ) ); ?>" class="wcu-clicks-filters-reset"><?php echo esc_html__( 'Reset', 'woo-coupon-usage' ); ?></a>
    <?php } ?>
  </form>

  <?php
  $ListTable = new WCUsage_Clicks_List_Table();
  $ListTable->prepare_items();
  $ListTable->display();
  ?>

</div>

<?php
}

/***** Function to Delete Click Entry *****/
function wcusage_delete_click_entry($id) {
  global $wpdb;
  $table_name = $wpdb->prefix . 'wcusage_clicks';
  $query = $wpdb->prepare("DELETE FROM $table_name WHERE id = %d", $id); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
  return $wpdb->query($query); // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter
}