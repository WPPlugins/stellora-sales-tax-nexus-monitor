<?php
/**
 * Plugin Name:       Stellora Sales Tax Nexus Monitor
 * Description:       Track US economic nexus thresholds per state and build sales tax summary reports from your existing WooCommerce orders.
 * Version:           1.1.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Stellora Plugins
 * Author URI:        https://plugins.stellora.co.kr
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stellora-sales-tax-nexus-monitor
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @fs_premium_only /includes/pro/
 *
 * @package NexusSalesTaxReports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NEXUS_STR_VERSION', '1.1.1' );
define( 'NEXUS_STR_FILE', __FILE__ );
define( 'NEXUS_STR_DIR', plugin_dir_path( __FILE__ ) );
define( 'NEXUS_STR_URL', plugin_dir_url( __FILE__ ) );

/**
 * Option names read on every request (licensing SDK storage and this plugin's
 * own settings). Missing or non-autoloaded options would otherwise cost one
 * database query each.
 *
 * @return string[]
 */
function nexus_str_boot_option_names() {
	$names = array(
		'nexus_str_settings',
		'nexus_str_pro_settings',
		'nexus_str_pro_channels_db',
		'nexus_str_cache_ver',
		'fs_active_plugins',
		'fs_debug_mode',
		'fs_storage_logger',
	);
	$prefixes = array( 'fs_' );
	if ( defined( 'WP_FS__IS_PRODUCTION_MODE' ) && ! WP_FS__IS_PRODUCTION_MODE ) {
		$prefixes[] = 'fs_dbg_';
	}
	foreach ( $prefixes as $prefix ) {
		foreach ( array( 'accounts', 'api_cache', 'gdpr', 'options', 'clone_management', 'cache_46930' ) as $suffix ) {
			$names[] = $prefix . $suffix;
		}
	}
	return array_values( array_unique( $names ) );
}

/**
 * Load all boot options with a single query. Options already autoloaded are
 * skipped by core; missing ones are remembered so they are not queried again.
 */
function nexus_str_prime_options() {
	if ( is_multisite() || ! function_exists( 'wp_prime_option_caches' ) || wp_installing() ) {
		return;
	}
	wp_prime_option_caches( nexus_str_boot_option_names() );
}
nexus_str_prime_options();

require_once __DIR__ . '/includes/freemius-init.php';

/**
 * Whether the Pro code is bundled with this copy.
 *
 * @return bool
 */
function nexus_str_has_pro() {
	return is_dir( __DIR__ . '/includes/pro' );
}

/**
 * Whether Pro features may run (bundled + valid license).
 *
 * @return bool
 */
function nexus_str_is_pro() {
	return nexus_str_has_pro() && (bool) apply_filters( 'nexus_str_is_pro', stellora_sales_tax_nexus_monitor_fs()->can_use_premium_code() );
}

require_once __DIR__ . '/includes/class-nexus-str-states.php';
require_once __DIR__ . '/includes/class-nexus-str-settings.php';
require_once __DIR__ . '/includes/class-nexus-str-data.php';
require_once __DIR__ . '/includes/class-nexus-str-reports.php';
require_once __DIR__ . '/includes/class-nexus-str-admin.php';
require_once __DIR__ . '/includes/class-nexus-str-notices.php';

if ( nexus_str_has_pro() ) {
	foreach ( array( 'class-nexus-str-pro.php', 'class-nexus-str-pro-alerts.php', 'class-nexus-str-pro-report.php', 'class-nexus-str-pro-channels.php', 'class-nexus-str-pro-print.php' ) as $nexus_str_pro_file ) {
		if ( file_exists( __DIR__ . '/includes/pro/' . $nexus_str_pro_file ) ) {
			require_once __DIR__ . '/includes/pro/' . $nexus_str_pro_file;
		}
	}
	unset( $nexus_str_pro_file );
}

/**
 * Declare WooCommerce HPOS compatibility.
 */
function nexus_str_declare_compat() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'nexus_str_declare_compat' );

/**
 * Boot the plugin once all plugins are loaded.
 */
function nexus_str_boot() {
	if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_orders' ) ) {
		add_action( 'admin_notices', 'nexus_str_missing_wc_notice' );
		return;
	}
	Nexus_STR_Admin::init();
	Nexus_STR_Notices::init();
	do_action( 'nexus_str_loaded' );
}
add_action( 'plugins_loaded', 'nexus_str_boot', 20 );

/**
 * Notice shown when WooCommerce is not active.
 */
function nexus_str_missing_wc_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>' . esc_html__( 'Stellora Sales Tax Nexus Monitor requires WooCommerce to be installed and active.', 'stellora-sales-tax-nexus-monitor' ) . '</p></div>';
}

/**
 * Activation: store default settings.
 */
function nexus_str_activate() {
	if ( false === get_option( Nexus_STR_Settings::OPTION ) ) {
		add_option( Nexus_STR_Settings::OPTION, Nexus_STR_Settings::defaults() );
	}
}
register_activation_hook( __FILE__, 'nexus_str_activate' );

/**
 * Deactivation: remove scheduled events.
 */
function nexus_str_deactivate() {
	wp_clear_scheduled_hook( 'nexus_str_pro_daily' );
}
register_deactivation_hook( __FILE__, 'nexus_str_deactivate' );

/**
 * Remove all plugin data for the current site.
 */
function nexus_str_cleanup_site() {
	global $wpdb;
	$options = array(
		'nexus_str_settings',
		'nexus_str_pro_settings',
		'nexus_str_pro_alert_log',
		'nexus_str_pro_last_report',
		'nexus_str_cache_ver',
		'nexus_str_test_data',
		'nexus_str_pro_channels_db',
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	// Per-site notice dismissals stored as user options.
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'nexus_str_dismissed', '', true );
	// Other-channel sales table (created by Pro).
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'nexus_str_channel_sales' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_nexus_str_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_nexus_str_' ) . '%'
		)
	);
	wp_clear_scheduled_hook( 'nexus_str_pro_daily' );
}

/**
 * Freemius after_uninstall cleanup (multisite aware).
 */
function nexus_str_uninstall_cleanup() {
	if ( is_multisite() ) {
		$site_ids = get_sites(
			array(
				'fields' => 'ids',
				'number' => 0,
			)
		);
		foreach ( $site_ids as $site_id ) {
			switch_to_blog( $site_id );
			nexus_str_cleanup_site();
			restore_current_blog();
		}
	} else {
		nexus_str_cleanup_site();
	}
}
stellora_sales_tax_nexus_monitor_fs()->add_action( 'after_uninstall', 'nexus_str_uninstall_cleanup' );
