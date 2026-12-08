<?php
/**
 * Freemius SDK bootstrap (licensing, Pro updates and checkout).
 * In the free version is_premium is false.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Freemius SDK convention: the instance function, global and loaded hook are named after this plugin's unique slug.
if ( ! function_exists( 'stellora_sales_tax_nexus_monitor_fs' ) ) {
	/**
	 * Freemius instance.
	 *
	 * @return Freemius
	 */
	function stellora_sales_tax_nexus_monitor_fs() {
		global $stellora_sales_tax_nexus_monitor_fs;
		if ( ! isset( $stellora_sales_tax_nexus_monitor_fs ) ) {
			require_once dirname( __DIR__ ) . '/vendor/freemius/start.php';
			$stellora_sales_tax_nexus_monitor_fs = fs_dynamic_init(
				array(
					'id'                  => '46930',
					'slug'                => 'stellora-sales-tax-nexus-monitor',
					'type'                => 'plugin',
					'public_key'          => 'pk_d4f75be3321b7454297f281ad7638',
					'is_premium'          => false,
					'premium_suffix'      => 'Pro',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => true,
					'trial'               => array(
						'days'               => 14,
						'is_require_payment' => false,
					),
					'menu'                => array(
						'slug'    => 'stellora-sales-tax-nexus-monitor',
						'support' => false,
						'contact' => false,
						'parent'  => array( 'slug' => 'woocommerce' ),
					),
				)
			);
		}
		return $stellora_sales_tax_nexus_monitor_fs;
	}
	stellora_sales_tax_nexus_monitor_fs();
	do_action( 'stellora_sales_tax_nexus_monitor_fs_loaded' );
}
// phpcs:enable
