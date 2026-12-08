<?php
/**
 * Settings storage, sanitizing and Settings API fields.
 *
 * @package NexusSalesTaxReports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin settings.
 */
class Nexus_STR_Settings {

	const OPTION = 'nexus_str_settings';
	const GROUP  = 'nexus_str_settings_group';
	const PAGE   = 'stellora-sales-tax-nexus-monitor';

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'statuses'           => array( 'completed', 'processing' ),
			'basis'              => 'gross',
			'thresholds'         => Nexus_STR_States::default_thresholds(),
			'registered'         => array(),
			'thresholds_updated' => '',
			'include_shipping'   => 1,
			'exclude_exempt'     => 0,
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$defaults = self::defaults();
		$settings = wp_parse_args( $saved, $defaults );

		$thresholds = is_array( $settings['thresholds'] ) ? $settings['thresholds'] : array();
		foreach ( $defaults['thresholds'] as $code => $row ) {
			$thresholds[ $code ] = isset( $thresholds[ $code ] ) && is_array( $thresholds[ $code ] )
				? wp_parse_args( $thresholds[ $code ], $row )
				: $row;
		}
		$settings['thresholds'] = $thresholds;
		$settings['statuses']   = array_values( array_filter( (array) $settings['statuses'] ) );
		$settings['registered'] = array_values( array_filter( (array) $settings['registered'] ) );
		if ( empty( $settings['statuses'] ) ) {
			$settings['statuses'] = $defaults['statuses'];
		}
		$settings['include_shipping'] = empty( $settings['include_shipping'] ) ? 0 : 1;
		$settings['exclude_exempt']   = empty( $settings['exclude_exempt'] ) ? 0 : 1;
		return $settings;
	}

	/**
	 * Order statuses available for counting (without the wc- prefix).
	 *
	 * @return array<string,string>
	 */
	public static function available_statuses() {
		$out = array();
		if ( function_exists( 'wc_get_order_statuses' ) ) {
			foreach ( wc_get_order_statuses() as $key => $label ) {
				$slug = 0 === strpos( $key, 'wc-' ) ? substr( $key, 3 ) : $key;
				if ( in_array( $slug, array( 'refunded', 'failed', 'cancelled', 'checkout-draft' ), true ) ) {
					continue;
				}
				$out[ $slug ] = $label;
			}
		}
		return $out;
	}

	/**
	 * Parse a money/count threshold value.
	 *
	 * @param mixed $raw     Raw value.
	 * @param bool  $integer Whether to cast to integer.
	 * @return string|false '' for unused, numeric string, or false when invalid.
	 */
	public static function parse_threshold( $raw, $integer = false ) {
		$raw = trim( str_replace( array( ',', '$', ' ' ), '', sanitize_text_field( (string) $raw ) ) );
		if ( '' === $raw ) {
			return '';
		}
		if ( ! is_numeric( $raw ) || (float) $raw < 0 ) {
			return false;
		}
		if ( $integer ) {
			return (string) absint( round( (float) $raw ) );
		}
		return (string) round( (float) $raw, 2 );
	}

	/**
	 * Add a settings error when the admin API is loaded.
	 *
	 * @param string $code    Error code.
	 * @param string $message Message.
	 */
	private static function error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, $code, $message );
		}
	}

	/**
	 * Sanitize callback.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$current = self::get();
		if ( ! is_array( $input ) ) {
			return $current;
		}
		$out = $current;

		// Statuses.
		$available = array_keys( self::available_statuses() );
		$statuses  = isset( $input['statuses'] ) ? array_map( 'sanitize_key', (array) $input['statuses'] ) : array();
		$statuses  = array_values( array_intersect( $statuses, $available ) );
		if ( empty( $statuses ) ) {
			self::error( 'statuses', __( 'Select at least one valid order status. The previous selection was kept.', 'stellora-sales-tax-nexus-monitor' ) );
		} else {
			$out['statuses'] = $statuses;
		}

		// Basis.
		if ( isset( $input['basis'] ) ) {
			$basis        = sanitize_key( $input['basis'] );
			$out['basis'] = in_array( $basis, array( 'gross', 'net' ), true ) ? $basis : 'gross';
		}

		// Basis options (checkboxes: missing from a submitted form means off).
		foreach ( array( 'include_shipping', 'exclude_exempt' ) as $flag ) {
			if ( isset( $input[ $flag ] ) ) {
				$out[ $flag ] = empty( $input[ $flag ] ) ? 0 : 1;
			} elseif ( ! empty( $input['_form'] ) ) {
				$out[ $flag ] = 0;
			}
		}

		// Thresholds.
		if ( isset( $input['thresholds'] ) && is_array( $input['thresholds'] ) ) {
			$invalid = array();
			foreach ( array_keys( Nexus_STR_States::all() ) as $code ) {
				if ( ! isset( $input['thresholds'][ $code ] ) || ! is_array( $input['thresholds'][ $code ] ) ) {
					continue;
				}
				$row = $input['thresholds'][ $code ];
				foreach ( array( 'sales', 'transactions' ) as $field ) {
					if ( ! array_key_exists( $field, $row ) ) {
						continue;
					}
					$value = self::parse_threshold( $row[ $field ], 'transactions' === $field );
					if ( false === $value ) {
						$invalid[] = $code;
						continue;
					}
					$out['thresholds'][ $code ][ $field ] = $value;
				}
			}
			if ( $invalid ) {
				self::error(
					'thresholds',
					sprintf(
						/* translators: %s: list of state codes. */
						__( 'Invalid threshold values were ignored for: %s. Use a positive number or leave the field empty.', 'stellora-sales-tax-nexus-monitor' ),
						implode( ', ', array_unique( $invalid ) )
					)
				);
			}
			if ( $out['thresholds'] !== $current['thresholds'] ) {
				$out['thresholds_updated'] = current_time( 'Y-m-d' );
			}
		}

		// Registered states (only when the full form was submitted).
		if ( isset( $input['registered'] ) || ! empty( $input['_form'] ) ) {
			$registered        = isset( $input['registered'] ) ? array_map( 'strtoupper', array_map( 'sanitize_text_field', (array) $input['registered'] ) ) : array();
			$out['registered'] = array_values( array_filter( $registered, array( 'Nexus_STR_States', 'is_valid' ) ) );
		}

		unset( $out['_form'] );
		return $out;
	}

	/**
	 * Register the setting, sections and fields.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
			)
		);

		add_settings_section(
			'nexus_str_general',
			__( 'Order data', 'stellora-sales-tax-nexus-monitor' ),
			array( __CLASS__, 'render_general_intro' ),
			self::PAGE
		);
		add_settings_field( 'nexus_str_statuses', __( 'Counted order statuses', 'stellora-sales-tax-nexus-monitor' ), array( __CLASS__, 'render_statuses' ), self::PAGE, 'nexus_str_general' );
		add_settings_field( 'nexus_str_basis', __( 'Nexus sales basis', 'stellora-sales-tax-nexus-monitor' ), array( __CLASS__, 'render_basis' ), self::PAGE, 'nexus_str_general' );

		add_settings_section(
			'nexus_str_thresholds',
			__( 'State thresholds and registrations', 'stellora-sales-tax-nexus-monitor' ),
			array( __CLASS__, 'render_thresholds' ),
			self::PAGE
		);

		do_action( 'nexus_str_register_settings' );
	}

	/**
	 * General section intro.
	 */
	public static function render_general_intro() {
		echo '<p>' . esc_html__( 'Only orders shipped to (or billed to, when no shipping address exists) the United States are counted. Sales tax is never calculated; stored order totals are used.', 'stellora-sales-tax-nexus-monitor' ) . '</p>';
	}

	/**
	 * Status checkboxes.
	 */
	public static function render_statuses() {
		$settings = self::get();
		echo '<input type="hidden" name="' . esc_attr( self::OPTION ) . '[_form]" value="1" />';
		echo '<fieldset>';
		foreach ( self::available_statuses() as $slug => $label ) {
			printf(
				'<label><input type="checkbox" name="%1$s[statuses][]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( self::OPTION ),
				esc_attr( $slug ),
				checked( in_array( $slug, $settings['statuses'], true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset><p class="description">' . esc_html__( 'Default: Completed and Processing.', 'stellora-sales-tax-nexus-monitor' ) . '</p>';
	}

	/**
	 * Basis radios.
	 */
	public static function render_basis() {
		$settings = self::get();
		$options  = array(
			'gross' => __( 'Gross sales (order total excluding collected tax)', 'stellora-sales-tax-nexus-monitor' ),
			'net'   => __( 'Net sales (gross sales minus refunds)', 'stellora-sales-tax-nexus-monitor' ),
		);
		echo '<fieldset>';
		foreach ( $options as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s[basis]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( self::OPTION ),
				esc_attr( $value ),
				checked( $settings['basis'], $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset><p class="description">' . esc_html__( 'States differ on whether gross or retail sales count toward the threshold.', 'stellora-sales-tax-nexus-monitor' ) . '</p>';
		echo '<fieldset class="nexus-str-basis-options">';
		printf(
			'<label><input type="checkbox" name="%1$s[include_shipping]" value="1" %2$s /> %3$s</label><br />',
			esc_attr( self::OPTION ),
			checked( $settings['include_shipping'], 1, false ),
			esc_html__( 'Include shipping charges in the sales total', 'stellora-sales-tax-nexus-monitor' )
		);
		printf(
			'<label><input type="checkbox" name="%1$s[exclude_exempt]" value="1" %2$s /> %3$s</label>',
			esc_attr( self::OPTION ),
			checked( $settings['exclude_exempt'], 1, false ),
			esc_html__( 'Exclude orders with zero tax (exempt sales) from the sales total and transaction count', 'stellora-sales-tax-nexus-monitor' )
		);
		echo '</fieldset><p class="description">' . esc_html__( 'These options only change the nexus dashboard and threshold notices. The sales tax summary always shows every counted order. Defaults: shipping included, exempt orders included.', 'stellora-sales-tax-nexus-monitor' ) . '</p>';
	}

	/**
	 * Thresholds table.
	 */
	public static function render_thresholds() {
		$settings = self::get();
		Nexus_STR_Admin::render_disclaimer( $settings );
		echo '<p>' . esc_html__( 'Leave a field empty to ignore that criterion. A state is flagged when either configured threshold is reached.', 'stellora-sales-tax-nexus-monitor' ) . '</p>';
		echo '<table class="widefat striped nexus-str-thresholds"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'State', 'stellora-sales-tax-nexus-monitor' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Sales threshold ($)', 'stellora-sales-tax-nexus-monitor' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Transaction threshold', 'stellora-sales-tax-nexus-monitor' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Already registered', 'stellora-sales-tax-nexus-monitor' ) . '</th>';
		do_action( 'nexus_str_threshold_header_cells' );
		echo '</tr></thead><tbody>';
		foreach ( Nexus_STR_States::all() as $code => $name ) {
			$row = $settings['thresholds'][ $code ];
			echo '<tr><th scope="row">' . esc_html( $name . ' (' . $code . ')' ) . '</th>';
			if ( Nexus_STR_States::is_no_tax( $code ) ) {
				echo '<td colspan="3"><em>' . esc_html__( 'Not applicable — no statewide sales tax', 'stellora-sales-tax-nexus-monitor' ) . '</em></td>';
				do_action( 'nexus_str_threshold_row_cells', $code, true );
				echo '</tr>';
				continue;
			}
			printf(
				'<td><input type="text" inputmode="decimal" class="regular-text nexus-str-num" name="%1$s[thresholds][%2$s][sales]" value="%3$s" aria-label="%4$s" /></td>',
				esc_attr( self::OPTION ),
				esc_attr( $code ),
				esc_attr( $row['sales'] ),
				/* translators: %s: state name. */
				esc_attr( sprintf( __( 'Sales threshold for %s', 'stellora-sales-tax-nexus-monitor' ), $name ) )
			);
			printf(
				'<td><input type="text" inputmode="numeric" class="small-text nexus-str-num" name="%1$s[thresholds][%2$s][transactions]" value="%3$s" aria-label="%4$s" /></td>',
				esc_attr( self::OPTION ),
				esc_attr( $code ),
				esc_attr( $row['transactions'] ),
				/* translators: %s: state name. */
				esc_attr( sprintf( __( 'Transaction threshold for %s', 'stellora-sales-tax-nexus-monitor' ), $name ) )
			);
			printf(
				'<td><label><input type="checkbox" name="%1$s[registered][]" value="%2$s" %3$s /> %4$s</label></td>',
				esc_attr( self::OPTION ),
				esc_attr( $code ),
				checked( in_array( $code, $settings['registered'], true ), true, false ),
				esc_html__( 'Registered', 'stellora-sales-tax-nexus-monitor' )
			);
			do_action( 'nexus_str_threshold_row_cells', $code, false );
			echo '</tr>';
		}
		echo '</tbody></table>';
	}
}
