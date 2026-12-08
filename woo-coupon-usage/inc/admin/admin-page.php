<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function wcusage_admin_list_page_html() {
// check user capabilities
if ( ! wcusage_check_admin_access() ) {
return;
}
$coupon_shortcode_page = wcusage_get_coupon_shortcode_page('0');
$registration_shortcode_page = wcusage_get_registration_shortcode_page('0');
?>

<!--- Font Awesome -->
<?php wcusage_enqueue_font_awesome(); ?>

<style>
.wcusage-help-grid { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 20px; align-items: start; }
@media screen and (max-width: 1100px) { .wcusage-help-grid { grid-template-columns: minmax(0, 1fr); } }
.wcusage-help-page .wcusage-page { margin: 0 0 20px 0; }
.wcusage-help-page .wcusage-page > h2 { font-size: 18px; font-weight: 600; color: #1d2327; margin: 0 0 16px 0; padding-bottom: 12px; border-bottom: 1px solid #e5e7eb; }
.wcusage-help-intro { font-size: 14px; color: #1d2327; margin: 0 0 18px 0; }
.wcusage-help-pages { display: grid; gap: 12px; margin-bottom: 24px; }
.wcusage-help-pages > div { padding: 12px 16px; background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 5px; }
.wcusage-help-pages strong { display: block; font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px; color: #50575e; margin-bottom: 4px; }
.wcusage-help-guide { line-height: 1.6; color: #3c434a; }
.wcusage-help-guide strong { color: #1d2327; font-size: 15px; font-weight: 600; }
.wcusage-help-guide h1 { font-size: 18px; font-weight: 600; color: #1d2327; }
.wcusage-help-guide .dashicons-arrow-right { color: #8c8f94; }
.wcusage-help-guide hr { border: 0; border-top: 1px solid #e5e7eb; margin: 16px 0; }
.wcusage-quicklinks { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
@media screen and (max-width: 600px) { .wcusage-quicklinks { grid-template-columns: minmax(0, 1fr); } }
.wcusage-quicklink {
	display: flex;
	align-items: center;
	justify-content: space-between;
	gap: 8px;
	padding: 12px 16px;
	background: #fff;
	border: 1px solid #e5e7eb;
	border-radius: 5px;
	color: #1d2327;
	font-size: 14px;
	font-weight: 600;
	text-decoration: none;
	box-shadow: 0 1px 3px rgba(0,0,0,0.04);
	transition: all 0.2s ease;
}
.wcusage-quicklink::after { content: "\2192"; color: #a7aaad; transition: color 0.2s ease, transform 0.2s ease; }
.wcusage-quicklink:hover { border-color: #2271b1; color: #2271b1; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
.wcusage-quicklink:hover::after { color: #2271b1; transform: translateX(2px); }
.wcusage-quicklink:focus { box-shadow: 0 0 0 2px #2271b1; outline: none; }
.wcusage-quicklink.is-locked { opacity: 0.5; pointer-events: none; }
.wcusage-quicklink.is-wide { grid-column: 1 / -1; }
.wcusage-help-news p { margin: 0 0 14px 0; }
.wcusage-help-news p strong a { font-size: 14px; font-weight: 600; text-decoration: none; }
.wcusage-help-news small { color: #646970; }
</style>

<div class="wrap wcusage-admin-page wcusage-help-page">

	<?php do_action( 'wcusage_hook_dashboard_page_header', '' ); ?>

	<?php
	wcusage_admin_page_title(
		__( 'Instructions & Plugin Details', 'woo-coupon-usage' ),
		esc_html__( "Create a coupon based affiliate program for your WooCommerce website, and view coupon usage statistics.", "woo-coupon-usage" ),
		array(
			array(
				'label' => __( 'Setup Guide', 'woo-coupon-usage' ),
				'url'   => 'https://couponaffiliates.com/docs/setup-guide-free?utm_source=dashboard-link&utm_medium=getting-started',
				'icon'   => 'fa-solid fa-book-open',
				'target' => '_blank',
			),
			array(
				'label' => __( 'Setup Wizard', 'woo-coupon-usage' ),
				'url'   => admin_url( 'admin.php?page=wcusage_setup' ),
				'icon'  => 'fa-solid fa-wand-magic-sparkles',
			),
		)
	);
	?>

	<div class="wcusage-help-grid">

	<div class="wcusage-page">

		<h2><?php echo esc_html__( "Getting Started", "woo-coupon-usage" ); ?></h2>

		<p class="wcusage-help-intro">Need help with setup? Follow our step-by-step setup guide (<a href="https://couponaffiliates.com/docs/setup-guide-free?utm_source=dashboard-link&amp;utm_medium=getting-started" target="_blank">click here</a>), or see a list of instructions below.</p>

		<?php if(!$coupon_shortcode_page) {

			do_action('wcusage_hook_getting_started_create');
			do_action('wcusage_hook_getting_started2');

		} else { ?>

		<div class="wcusage-help-pages">
			<div>
				<strong><?php echo esc_html__( "Affiliate dashboard page", "woo-coupon-usage" ); ?></strong>
				<a href="<?php echo esc_url($coupon_shortcode_page); ?>" target="_blank"><?php echo esc_url($coupon_shortcode_page); ?></a>
			</div>
			<div>
				<strong><?php echo esc_html__( "Affiliate registration page", "woo-coupon-usage" ); ?></strong>
				<a href="<?php echo esc_url($registration_shortcode_page); ?>" target="_blank"><?php echo esc_url($registration_shortcode_page); ?></a>
			</div>
		</div>

		<?php } ?>

		<div class="wcusage-help-guide">
			<?php echo wp_kses_post(wcusage_how_to_use_content()); ?>
		</div>

	</div>

	<div class="wcusage-help-side">

		<div class="wcusage-page">

		<h2><?php echo esc_html__( "Admin Quicklinks", "woo-coupon-usage" ); ?></h2>

		<div class="wcusage-quicklinks">

		<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_settings')); ?>" class="wcusage-quicklink">
			<?php echo esc_html__( "Plugin Settings", "woo-coupon-usage" ); ?>
		</a>

		<a href="<?php echo esc_url(admin_url("admin.php?page=wcusage_coupons")); ?>" class="wcusage-quicklink">
			<?php echo esc_html__( "Coupons List", "woo-coupon-usage" ); ?>
		</a>

		<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_payouts')); ?>" class="wcusage-quicklink<?php echo ! wcu_fs()->can_use_premium_code() ? ' is-locked' : ''; ?>">
			<?php echo esc_html__( "Commission Payouts", "woo-coupon-usage" ); ?> <?php if ( !wcu_fs()->can_use_premium_code() ) { ?>(Pro)<?php } ?>
		</a>

		<a href="<?php echo esc_url(admin_url("admin.php?page=wcusage_coupons")); ?>" class="wcusage-quicklink">
			<?php echo esc_html__( "Affiliate Dashboard URLs", "woo-coupon-usage" ); ?>
		</a>

		<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_registrations')); ?>" class="wcusage-quicklink<?php echo ! wcu_fs()->can_use_premium_code() ? ' is-locked' : ''; ?>">
			<?php echo esc_html__( "Affiliate Registrations", "woo-coupon-usage" ); ?> <?php if ( !wcu_fs()->can_use_premium_code() ) { ?>(Pro)<?php } ?>
		</a>

		<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_admin_reports')); ?>" class="wcusage-quicklink">
			<?php echo esc_html__( "Reports & Analytics", "woo-coupon-usage" ); ?>
		</a>

		</div>

		</div>

		<div class="wcusage-page">

		<h2><?php echo esc_html__( "Other Useful Links", "woo-coupon-usage" ); ?></h2>

		<div class="wcusage-quicklinks">

		<?php if ( wcu_fs()->can_use_premium_code() ) { ?>
			<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage-contact')); ?>" class="wcusage-quicklink" target="_blank">
		<?php } else { ?>
			<a href="https://wordpress.org/support/plugin/woo-coupon-usage/#new-topic-0" class="wcusage-quicklink" target="_blank">
		<?php } ?>
			<?php echo esc_html__( "Create Support Ticket", "woo-coupon-usage" ); ?>
		</a>

		<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage-account')); ?>" class="wcusage-quicklink" target="_blank">
			<?php echo esc_html__( "Your Account", "woo-coupon-usage" ); ?>
		</a>

		<a href="https://couponaffiliates.com/docs" target="_blank" class="wcusage-quicklink">
			<?php echo esc_html__( "Help Documentation", "woo-coupon-usage" ); ?>
		</a>

		<a href="https://twitter.com/CouponAffs" target="_blank" class="wcusage-quicklink">
			Twitter/X @CouponAffs
		</a>

		<?php if ( !wcu_fs()->can_use_premium_code() ) { ?>
		<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage-pricing&trial=true')); ?>" target="_blank" class="wcusage-quicklink is-wide">
			Try PRO free for 7 days!
		</a>
		<?php } ?>

		</div>

		</div>

		<div class="wcusage-page wcusage-help-news">

		<h2><?php echo esc_html__( "Latest News & Updates", "woo-coupon-usage" ); ?></h2>

		<?php
			global $text, $maxchar, $end;
			function substrwords($text, $maxchar, $end='...') {
				if (strlen($text) > $maxchar || $text == '') {
					$words = preg_split('/\s/', $text);
					$output = '';
					$i      = 0;
					while (1) {
						$length = strlen($output)+strlen($words[$i]);
						if ($length > $maxchar) {
							break;
						} else {
							$output .= " " . $words[$i];
							++$i;
						}
					}
					$output .= $end;
				} else {
					$output = $text;
				}
				return $output;
			}

			$rss = new DOMDocument();
			$rss->load('https://couponaffiliates.com/feed/');
			$feed = array();
			foreach ($rss->getElementsByTagName('item') as $node) {
				$item = array (
					'title' => $node->getElementsByTagName('title')->item(0)->nodeValue,
					'desc' => $node->getElementsByTagName('description')->item(0)->nodeValue,
					'link' => $node->getElementsByTagName('link')->item(0)->nodeValue,
					'date' => $node->getElementsByTagName('pubDate')->item(0)->nodeValue,
				);
				array_push($feed, $item);
			}

			$limit = 8;
			for ($x=0; $x<$limit; $x++) {
				$title = str_replace(' & ', ' &amp; ', $feed[$x]['title']);
				$link = $feed[$x]['link'] . "?utm_campaign=plugin&utm_source=dashboard-link&utm_medium=dashboard-news";
				$description = $feed[$x]['desc'];
				$description = substrwords($description, 100);
				$date = date_i18n('l F d, Y', strtotime($feed[$x]['date']));
				echo '<p><strong><a href="'.esc_url($link).'" title="'.esc_attr($title).'">'.esc_html($title).'</a></strong><br />';
				echo '<small><em>Posted on '.esc_html($date).'</em></small>';
				echo '<br/>'.esc_html($description).'</p>';
			}
		?>

		<p style="margin-bottom: 0;">Follow us on Twitter <a href="https://twitter.com/CouponAffs" target="_blank">@CouponAffs</a> to keep up to date with the latest news, and new features.</p>

		</div>

	</div>

	</div>

</div>

<?php
}

function wcusage_how_to_use_content() {
?>

<p>

    <strong><?php echo esc_html__( 'Setup Guide', 'woo-coupon-usage' ); ?></strong><br/>

    <br/><span class="dashicons dashicons-arrow-right"></span>  Follow our step-by-step setup guide: <a href="https://couponaffiliates.com/docs/setup-guide-free?utm_campaign=plugin&utm_source=dashboard-link&utm_medium=getting-started" style="text-decoration: none;" target="_blank">Click Here<span class="dashicons dashicons-external"></span></a>

    <br/>

    <br/><span class="dashicons dashicons-arrow-right"></span>  Watch our 5 minute setup video: <a href="https://couponaffiliates.com/docs/setup-guide-free?utm_campaign=plugin&utm_source=dashboard-link&utm_medium=getting-started" style="text-decoration: none;" target="_blank">Click Here<span class="dashicons dashicons-external"></span></a>

    <br/>

		<br/><strong><?php echo esc_html__( 'Settings & Customization', 'woo-coupon-usage' ); ?></strong><br/>

		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'You can customize the plugin to meet your requirements on ', 'woo-coupon-usage' ); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_settings')); ?>" target="_blank"><?php echo esc_html__( 'settings page', 'woo-coupon-usage' ); ?></a>.<br/>

    <?php
    if ( function_exists('wc_coupons_enabled') ) {
      if ( !wc_coupons_enabled() ) {
        update_option( 'woocommerce_enable_coupons', 'yes' );
        ?>

        <br/><strong><?php echo esc_html__( 'Enable Coupon Codes', 'woo-coupon-usage' ); ?></strong><br/>

    		<br/><span class="dashicons dashicons-arrow-right"></span> Note: For this plugin to work, coupons need to be enabled in WooCommerce. This has been enabled automatically for you, in your "WooCommerce > Settings > General".<br/>

        <?php
      }
    }
    ?>

		<br/><strong><?php echo esc_html__( 'Creating Affiliates & Coupons', 'woo-coupon-usage' ); ?></strong><br/>

		<br/><span class="dashicons dashicons-arrow-right"></span> <a href="<?php echo esc_url(admin_url('post-new.php?post_type=shop_coupon')); ?>" target="_blank"><?php echo esc_html__( 'Create a coupon code', 'woo-coupon-usage' ); ?></a> <?php echo esc_html__( 'as normal in WooCommerce. You can then assign affiliate users to these coupons (see below) to make them an affiliate.', 'woo-coupon-usage' ); ?>

		<br/><br/>

		<strong><?php echo esc_html__( 'Assign Affiliates to Coupons', 'woo-coupon-usage' ); ?></strong><br/>

		
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To assign users to a specific coupon, go to the', 'woo-coupon-usage' ); ?> <a href="<?php echo esc_url(admin_url("admin.php?page=wcusage_coupons")); ?>"><?php echo esc_html__( 'coupons management page', 'woo-coupon-usage' ); ?></a>, <?php echo esc_html__( 'edit a coupon and assign users under the "coupon affiliates" tab', 'woo-coupon-usage' ); ?>. (<a href="https://couponaffiliates.com/docs/how-do-i-assign-users-to-coupons" target="_blank"><?php echo esc_html__( 'Learn More.', 'woo-coupon-usage' ); ?></a>)
		
		<br/><br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'The affiliate user can then visit the "affiliate dashboard page" to view their affiliate statistics, commissions, referral URLs, etc, for the coupon(s) they are assigned to.', 'woo-coupon-usage' ); ?>
		
		<br/><br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'Alternatively, you can allow affiliates to register as an affiliate. When accepted, this will then automatically create the coupon and assign them to it.', 'woo-coupon-usage' ); ?> <a href="https://couponaffiliates.com/docs/pro-affiliate-registration" target="_blank"><?php echo esc_html__( 'Learn More.', 'woo-coupon-usage' ); ?></a>

		<br/>

		<br/><strong><?php echo esc_html__( 'Affiliate Dashboard', 'woo-coupon-usage' ); ?></strong><br/>

		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To display the affiliate dashboard for the coupon(s) assigned to the logged in user use shortcode:', 'woo-coupon-usage' ); ?> <span style="font-weight: bold; color: blue;">[couponaffiliates]</span>
		
		<br/>
		
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'Affiliate users will then just need to visit this page to see their affiliate dashboard.', 'woo-coupon-usage' ); ?>
		
		<br/>
		
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'If you are getting the "Failed to load ajax request" error on the affiliate dashboard', 'woo-coupon-usage' ); ?>, <a href="https://couponaffiliates.com/docs/error-ajax-request" target="_blank"><?php echo esc_html__( 'click here', 'woo-coupon-usage' ); ?></a> <?php echo esc_html__( 'for a solution.', 'woo-coupon-usage' ); ?>

		<br/><br/>

		<strong><?php echo esc_html__( 'Shortcodes', 'woo-coupon-usage' ); ?></strong><br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To view a list of all the different shortcodes available to use with this plugin', 'woo-coupon-usage' ); ?>, <a href="https://couponaffiliates.com/docs/shortcodes?utm_campaign=plugin&utm_source=dashboard-link&utm_medium=textlink" target="_blank"><?php echo esc_html__( 'click here', 'woo-coupon-usage' ); ?></a>.

		<br/>

		<br/><strong><?php echo esc_html__( 'Affiliate Login Form', 'woo-coupon-usage' ); ?></strong><br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'A login form will be displayed on the affiliate dashboard for users to login to their account, and directly access their dashboard without needing to use the unique link.', 'woo-coupon-usage' ); ?>

		<br/><br/><strong><?php echo esc_html__( 'Set Your Commission Rates', 'woo-coupon-usage' ); ?></strong><br/>

		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'You can set your custom commission rates in the "commission" tab of the', 'woo-coupon-usage' ); ?> <a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_settings')); ?>" target="_blank"><?php echo esc_html__( 'settings page', 'woo-coupon-usage' ); ?></a>.
		<br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'You can set fixed commission amounts (either per order, or per product), alongside percentage of the total order. You can set all 3 of these for a combined total if required.', 'woo-coupon-usage' ); ?>
    	<br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'With the PRO version can also set commission rates per each individual affiliate/coupon, or product.', 'woo-coupon-usage' ); ?> <a href="https://couponaffiliates.com/docs/flexible-commission-settings/" target="_blank"><?php echo esc_html__( 'Learn More.', 'woo-coupon-usage' ); ?></a>

		<br/>

		<br/><strong><?php echo esc_html__( 'View Coupons List & Unique Links', 'woo-coupon-usage' ); ?></strong><br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'You can also view a full list of the coupons, with the assigned user, pending payments, and unique affiliate dashboard links for each coupon (to view yourself) on the WooCommerce', 'woo-coupon-usage' ); ?> <a href="<?php echo esc_url(admin_url("admin.php?page=wcusage_coupons")); ?>" target="_blank"><?php echo esc_html__( 'coupon list page', 'woo-coupon-usage' ); ?>.</a>

		<br/>

		<br/><strong><?php echo esc_html__( 'Referral Links', 'woo-coupon-usage' ); ?></strong><br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'You can enable referral URLs, and customise the settings for these, in the "Referral Links" tab on the settings tab.', 'woo-coupon-usage' ); ?></br>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'Referral Links can be generated by the affiliate on the affiliate dashboard page.', 'woo-coupon-usage' ); ?></br>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'If the referral URL is clicked, the coupon code will automatically be applied to the users checkout. The coupon must be used for commission to be tracked.', 'woo-coupon-usage' ); ?></br>

		<br/>

		<strong><?php echo esc_html__( 'Basic Admin Reports', 'woo-coupon-usage' ); ?></strong><br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'The free version gives access to admin reports for the past 4 weeks. Reports allow you to see the overall statistics for all affiliates/coupons, and each individual affiliate/coupon, on a single page', 'woo-coupon-usage' ); ?>: <a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_admin_reports')); ?>"><?php echo esc_html__( 'View Reports', 'woo-coupon-usage' ); ?></a>

		<br/><br/>

		<strong><?php echo esc_html__( 'Multi-Currency Support', 'woo-coupon-usage' ); ?></strong><br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To get started with Multi-Currency support, simply enable "multi-currency settings" under the "General" settings tab. A new tab will the appear labeled "currencies" to customise your currencies and conversion rates.', 'woo-coupon-usage' ); ?>
		
		<br/><br/>

		<strong><?php echo esc_html__( 'Display Affiliate Registration Form', 'woo-coupon-usage' ); ?></strong><br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'The affiliate registration form will be shown as default for logged out users on the affiliate dashboard page, next to the login form.', 'woo-coupon-usage' ); ?>
		<br/>
		<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To display the affiliate application form on a custom page, use the shortcode: ', 'woo-coupon-usage' ); ?> <span style="font-weight: bold; color: blue;">[couponaffiliates-register]</span>

	</p>

	<div <?php
    if ( !wcu_fs()->can_use_premium_code() ) {
        ?>title="Available with Pro version." style="opacity: 0.6;"<?php
    }
    ?>>

		<br/><hr/>

		<h1><?php echo esc_html__( 'Pro Features', 'woo-coupon-usage' ); ?> <?php
    if ( !wcu_fs()->can_use_premium_code() ) {
		?><strong style="color: green;"><a href="<?php echo esc_url(admin_url('admin.php?page=wcusage-pricing&trial=true')); ?>"><?php echo esc_html__( 'UPGRADE', 'woo-coupon-usage' ); ?></a></strong><?php
    }
    ?></h1>

	<br/>

		<p>

			<strong><?php echo esc_html__( 'Advanced Admin Reports', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'With the Pro version get access to unlimited date range on the admin reports, export to CSV, and access to date comparison features, to compare analytics between 2 sets of dates', 'woo-coupon-usage' ); ?>: <a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_admin_reports')); ?>"><?php echo esc_html__( 'View Reports', 'woo-coupon-usage' ); ?></a>

      <br/><br/>

      <strong><?php echo esc_html__( 'Manage/Track Payouts', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'Affiliates can request payouts for coupons they are assigned to in the "Payouts" tab on the coupon affiliate dashboard page.', 'woo-coupon-usage' ); ?>
			<br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'You can track and manage payouts on the', 'woo-coupon-usage' ); ?> "<a href="<?php echo esc_url(admin_url('admin.php?page=wcusage_payouts')); ?>"><?php echo esc_html__( 'Commission Payouts', 'woo-coupon-usage' ); ?></a>" <?php echo esc_html__( 'admin page', 'woo-coupon-usage' ); ?>.
			<br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'For detailed information regarding the payouts features, and setting up one-click payout methods such as Stripe and PayPal,', 'woo-coupon-usage' ); ?> <a href="https://couponaffiliates.com/docs-category/features-commission" target="_blank"><?php echo esc_html__( 'click here', 'woo-coupon-usage' ); ?>.</a>

			<br/><br/>

		<strong><?php echo esc_html__( 'Edit Unpaid Commission', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To manually edit/change "unpaid commission" for a coupon, go to the', 'woo-coupon-usage' ); ?> <a href="<?php echo esc_url(admin_url("admin.php?page=wcusage_coupons")); ?>"><?php echo esc_html__( 'coupons management page', 'woo-coupon-usage' ); ?></a>, <?php echo esc_html__( 'click "edit" on the coupon, then go to "Coupon Affiliates & Commission" data settings tab.', 'woo-coupon-usage' ); ?>

			<br/><br/>

      <strong><?php echo esc_html__( 'Creatives', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To get started with creatives, first go to the "Creatives" settings to to enable and customise the settings.', 'woo-coupon-usage' ); ?>
			<br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo sprintf(esc_html__( 'Next, simply <a href="%s">add new creatives</a> and they will be displayed in the new "Creatives" tab on the affiliate dashboard.', 'woo-coupon-usage' ), esc_url(admin_url('edit.php?post_type=wcu-creatives')) ); ?>

			<br/><br/>

      <strong><?php echo esc_html__( 'Affiliate Email Reports', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To get started with affiliate email reports, first enable it in the "PRO Modules" section of the settings, then setup and customise the settings in the new "Reports" settings tab that will appear.', 'woo-coupon-usage' ); ?>

			<br/><br/>

      <strong><?php echo esc_html__( 'Flexible Commission - Per Product or Coupon', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'Flexible commission settings can also be set at product level, as well as coupon level. To do this, simply edit a product, or coupon, and visit the "Coupon Affiliates & Commission" data settings tab.', 'woo-coupon-usage' ); ?>

			<br/><br/>

      <strong><?php echo esc_html__( 'Lifetime Commission', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'Give your affiliates lifetime commission for ALL future purchases from all their referred users.', 'woo-coupon-usage' ); ?> <?php echo esc_html__( 'To do this go to "Pro Settings" and toggle on "Enable lifetime commission features." option.', 'woo-coupon-usage' ); ?>

			<br/><br/>

      <strong><?php echo esc_html__( 'Affiliate Landing Pages', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'Ability to link a landing page to an affiliate coupon, which will then work the same as a referral URL.', 'woo-coupon-usage' ); ?> <?php echo esc_html__( 'To get started, simply enable the "Affiliate Landing Pages" option in "Pro Settings" then you will see a new meta box when editing pages, to assign an affiliate coupon to that page.', 'woo-coupon-usage' ); ?>

			<br/><br/>

			<strong><?php echo esc_html__( 'Commission Line Graphs', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'You can enable line graphs in the "Pro Settings" tab. This will show some nice line graphs on the statistics tab of the affiliate dashboard.', 'woo-coupon-usage' ); ?>

      <br/><br/>

			<strong><?php echo esc_html__( 'Other PRO Modules', 'woo-coupon-usage' ); ?></strong><br/>
			<br/><span class="dashicons dashicons-arrow-right"></span> <?php echo esc_html__( 'To view all available PRO modules, simply visit the "Pro Modules" tab on the settings page, and enable the modules you want to use.', 'woo-coupon-usage' ); ?>

		</p>

	</div>

	<br/>

	<h1><?php echo esc_html__( 'Other Information', 'woo-coupon-usage' ); ?></h1>

	<hr/>

	<?php echo esc_html__( 'To view all features available with PRO, visit our website:', 'woo-coupon-usage' ); ?> <a href="https://couponaffiliates.com" target="_blank">https://couponaffiliates.com</a>
	
	<br/>
	
	<h2>Documentation</h2>

	<?php echo esc_html__( 'For more in-depth tutorials and guides, see our plugin documentation:', 'woo-coupon-usage' ); ?> <a href="https://couponaffiliates.com/docs" target="_blank">https://couponaffiliates.com/docs</a>

<?php
}

/**
 * View Affiliate Admin Page
 */
function wcusage_view_affiliate_page() {
    // Include the affiliate view page from separate file
    require_once plugin_dir_path(__FILE__) . 'admin-view-affiliate.php';
}

/**
 * MLA Users Admin Page
 */
function wcusage_mla_users_page_html() {
    require_once plugin_dir_path(__FILE__) . 'class-mla-users-table.php';
    wcusage_mla_users_page();
}



