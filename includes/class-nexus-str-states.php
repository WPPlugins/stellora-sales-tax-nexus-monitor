<?php
/**
 * US states, no-tax states and default nexus thresholds.
 *
 * @package NexusSalesTaxReports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * State reference data.
 */
class Nexus_STR_States {

	/**
	 * Date the bundled default thresholds were last reviewed.
	 */
	const DEFAULTS_REVIEWED = '2026-11-30';

	/**
	 * 50 states + DC.
	 *
	 * @return array<string,string> code => name.
	 */
	public static function all() {
		return array(
			'AL' => __( 'Alabama', 'stellora-sales-tax-nexus-monitor' ),
			'AK' => __( 'Alaska', 'stellora-sales-tax-nexus-monitor' ),
			'AZ' => __( 'Arizona', 'stellora-sales-tax-nexus-monitor' ),
			'AR' => __( 'Arkansas', 'stellora-sales-tax-nexus-monitor' ),
			'CA' => __( 'California', 'stellora-sales-tax-nexus-monitor' ),
			'CO' => __( 'Colorado', 'stellora-sales-tax-nexus-monitor' ),
			'CT' => __( 'Connecticut', 'stellora-sales-tax-nexus-monitor' ),
			'DE' => __( 'Delaware', 'stellora-sales-tax-nexus-monitor' ),
			'DC' => __( 'District of Columbia', 'stellora-sales-tax-nexus-monitor' ),
			'FL' => __( 'Florida', 'stellora-sales-tax-nexus-monitor' ),
			'GA' => __( 'Georgia', 'stellora-sales-tax-nexus-monitor' ),
			'HI' => __( 'Hawaii', 'stellora-sales-tax-nexus-monitor' ),
			'ID' => __( 'Idaho', 'stellora-sales-tax-nexus-monitor' ),
			'IL' => __( 'Illinois', 'stellora-sales-tax-nexus-monitor' ),
			'IN' => __( 'Indiana', 'stellora-sales-tax-nexus-monitor' ),
			'IA' => __( 'Iowa', 'stellora-sales-tax-nexus-monitor' ),
			'KS' => __( 'Kansas', 'stellora-sales-tax-nexus-monitor' ),
			'KY' => __( 'Kentucky', 'stellora-sales-tax-nexus-monitor' ),
			'LA' => __( 'Louisiana', 'stellora-sales-tax-nexus-monitor' ),
			'ME' => __( 'Maine', 'stellora-sales-tax-nexus-monitor' ),
			'MD' => __( 'Maryland', 'stellora-sales-tax-nexus-monitor' ),
			'MA' => __( 'Massachusetts', 'stellora-sales-tax-nexus-monitor' ),
			'MI' => __( 'Michigan', 'stellora-sales-tax-nexus-monitor' ),
			'MN' => __( 'Minnesota', 'stellora-sales-tax-nexus-monitor' ),
			'MS' => __( 'Mississippi', 'stellora-sales-tax-nexus-monitor' ),
			'MO' => __( 'Missouri', 'stellora-sales-tax-nexus-monitor' ),
			'MT' => __( 'Montana', 'stellora-sales-tax-nexus-monitor' ),
			'NE' => __( 'Nebraska', 'stellora-sales-tax-nexus-monitor' ),
			'NV' => __( 'Nevada', 'stellora-sales-tax-nexus-monitor' ),
			'NH' => __( 'New Hampshire', 'stellora-sales-tax-nexus-monitor' ),
			'NJ' => __( 'New Jersey', 'stellora-sales-tax-nexus-monitor' ),
			'NM' => __( 'New Mexico', 'stellora-sales-tax-nexus-monitor' ),
			'NY' => __( 'New York', 'stellora-sales-tax-nexus-monitor' ),
			'NC' => __( 'North Carolina', 'stellora-sales-tax-nexus-monitor' ),
			'ND' => __( 'North Dakota', 'stellora-sales-tax-nexus-monitor' ),
			'OH' => __( 'Ohio', 'stellora-sales-tax-nexus-monitor' ),
			'OK' => __( 'Oklahoma', 'stellora-sales-tax-nexus-monitor' ),
			'OR' => __( 'Oregon', 'stellora-sales-tax-nexus-monitor' ),
			'PA' => __( 'Pennsylvania', 'stellora-sales-tax-nexus-monitor' ),
			'RI' => __( 'Rhode Island', 'stellora-sales-tax-nexus-monitor' ),
			'SC' => __( 'South Carolina', 'stellora-sales-tax-nexus-monitor' ),
			'SD' => __( 'South Dakota', 'stellora-sales-tax-nexus-monitor' ),
			'TN' => __( 'Tennessee', 'stellora-sales-tax-nexus-monitor' ),
			'TX' => __( 'Texas', 'stellora-sales-tax-nexus-monitor' ),
			'UT' => __( 'Utah', 'stellora-sales-tax-nexus-monitor' ),
			'VT' => __( 'Vermont', 'stellora-sales-tax-nexus-monitor' ),
			'VA' => __( 'Virginia', 'stellora-sales-tax-nexus-monitor' ),
			'WA' => __( 'Washington', 'stellora-sales-tax-nexus-monitor' ),
			'WV' => __( 'West Virginia', 'stellora-sales-tax-nexus-monitor' ),
			'WI' => __( 'Wisconsin', 'stellora-sales-tax-nexus-monitor' ),
			'WY' => __( 'Wyoming', 'stellora-sales-tax-nexus-monitor' ),
		);
	}

	/**
	 * States without a statewide sales tax.
	 *
	 * @return string[]
	 */
	public static function no_tax() {
		return array( 'AK', 'DE', 'MT', 'NH', 'OR' );
	}

	/**
	 * Whether a state has no statewide sales tax.
	 *
	 * @param string $code State code.
	 * @return bool
	 */
	public static function is_no_tax( $code ) {
		return in_array( $code, self::no_tax(), true );
	}

	/**
	 * Whether the code is a known state.
	 *
	 * @param string $code State code.
	 * @return bool
	 */
	public static function is_valid( $code ) {
		return array_key_exists( $code, self::all() );
	}

	/**
	 * State name.
	 *
	 * @param string $code State code.
	 * @return string
	 */
	public static function name( $code ) {
		$all = self::all();
		return isset( $all[ $code ] ) ? $all[ $code ] : $code;
	}

	/**
	 * Default thresholds (editable by the admin).
	 *
	 * @return array<string,array{sales:string,transactions:string}>
	 */
	public static function default_thresholds() {
		$special = array(
			'CA' => '500000',
			'TX' => '500000',
			'NY' => '500000',
			'AL' => '250000',
			'MS' => '250000',
		);
		$out     = array();
		foreach ( array_keys( self::all() ) as $code ) {
			if ( self::is_no_tax( $code ) ) {
				$out[ $code ] = array(
					'sales'        => '',
					'transactions' => '',
				);
				continue;
			}
			$out[ $code ] = array(
				'sales'        => isset( $special[ $code ] ) ? $special[ $code ] : '100000',
				'transactions' => '',
			);
		}
		return $out;
	}
}
