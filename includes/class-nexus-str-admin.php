<?php
/**
 * Admin screens: WooCommerce > Sales Tax Nexus.
 *
 * @package NexusSalesTaxReports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin UI.
 */
class Nexus_STR_Admin {

	const SLUG = 'stellora-sales-tax-nexus-monitor';
	const CAP  = 'manage_woocommerce';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( 'Nexus_STR_Settings', 'register' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_nexus_str_export_csv', array( __CLASS__, 'handle_export' ) );
		add_filter( 'option_page_capability_' . Nexus_STR_Settings::GROUP, array( __CLASS__, 'capability' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( NEXUS_STR_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Capability used for the settings form.
	 *
	 * @return string
	 */
	public static function capability() {
		return self::CAP;
	}

	/**
	 * Plugin list link.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Dashboard', 'stellora-sales-tax-nexus-monitor' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin page URL.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra args.
	 * @return string
	 */
	public static function url( $tab = '', $args = array() ) {
		$query = array( 'page' => self::SLUG );
		if ( $tab ) {
			$query['tab'] = $tab;
		}
		return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Add submenu under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page(
			'woocommerce',
			__( 'Sales Tax Nexus', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Sales Tax Nexus', 'stellora-sales-tax-nexus-monitor' ),
			self::CAP,
			self::SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Enqueue assets on our page only.
	 *
	 * @param string $hook Hook suffix.
	 */
	public static function assets( $hook ) {
		if ( ! self::is_own_screen( $hook ) ) {
			return;
		}
		wp_enqueue_style( 'nexus-str-admin', NEXUS_STR_URL . 'assets/admin.css', array(), NEXUS_STR_VERSION );
		// The period picker script is only needed on the summary tab.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab check.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( 'summary' === $tab ) {
			wp_enqueue_script(
				'nexus-str-admin',
				NEXUS_STR_URL . 'assets/admin.js',
				array(),
				NEXUS_STR_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Whether an admin hook suffix belongs to this plugin's page.
	 *
	 * @param string $hook Hook suffix.
	 * @return bool
	 */
	public static function is_own_screen( $hook ) {
		$hook = (string) $hook;
		return '' !== $hook && ( 'woocommerce_page_' . self::SLUG === $hook || '_page_' . self::SLUG === substr( $hook, -strlen( '_page_' . self::SLUG ) ) );
	}

	/**
	 * Tabs.
	 *
	 * @return array<string,string>
	 */
	public static function tabs() {
		$base = self::builtin_tabs();
		$tabs = apply_filters( 'nexus_str_admin_tabs', $base );
		$tabs = is_array( $tabs ) ? $tabs : $base;
		// Settings always stays last.
		unset( $tabs['settings'] );
		$tabs['settings'] = $base['settings'];
		return $tabs;
	}

	/**
	 * Tabs rendered by this class.
	 *
	 * @return array<string,string>
	 */
	public static function builtin_tabs() {
		return array(
			'dashboard' => __( 'Nexus Dashboard', 'stellora-sales-tax-nexus-monitor' ),
			'summary'   => __( 'Sales Tax Summary', 'stellora-sales-tax-nexus-monitor' ),
			'settings'  => __( 'Settings', 'stellora-sales-tax-nexus-monitor' ),
		);
	}

	/**
	 * Compact money for notices ($538k, $1.2M).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money_short( $amount ) {
		$amount = (float) $amount;
		$abs    = abs( $amount );
		$sign   = $amount < 0 ? '-$' : '$';
		if ( $abs >= 1000000 ) {
			return $sign . number_format_i18n( floor( $abs / 100000 ) / 10, 1 ) . 'M';
		}
		if ( $abs >= 1000 ) {
			return $sign . number_format_i18n( floor( $abs / 1000 ) ) . 'k';
		}
		return $sign . number_format_i18n( $abs, 0 );
	}

	/**
	 * Drill-down URL listing the orders counted for a state.
	 *
	 * @param string     $code   State code.
	 * @param string     $from   dashboard|summary.
	 * @param array|null $period Parsed period (summary only).
	 * @return string
	 */
	public static function orders_url( $code, $from = 'dashboard', $period = null ) {
		$args = array(
			'state' => $code,
			'from'  => 'summary' === $from ? 'summary' : 'dashboard',
		);
		if ( 'summary' === $from && is_array( $period ) ) {
			$args['period'] = $period['type'];
			$args['y']      = $period['year'];
			$args['m']      = $period['month'];
			$args['q']      = $period['quarter'];
		}
		return self::url( 'orders', $args );
	}

	/**
	 * Money formatting (thresholds are USD).
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		$amount = (float) $amount;
		return ( $amount < 0 ? '-$' : '$' ) . number_format_i18n( abs( $amount ), 2 );
	}

	/**
	 * Disclaimer box.
	 *
	 * @param array|null $settings Settings.
	 */
	public static function render_disclaimer( $settings = null ) {
		$settings = $settings ? $settings : Nexus_STR_Settings::get();
		$reviewed = wp_date( get_option( 'date_format' ), strtotime( Nexus_STR_States::DEFAULTS_REVIEWED . ' 12:00:00' ) );
		echo '<div class="notice notice-info inline nexus-str-disclaimer"><p><strong>' . esc_html__( 'For reference only — not tax advice.', 'stellora-sales-tax-nexus-monitor' ) . '</strong> ';
		echo esc_html__( 'Thresholds, measurement periods and what counts toward them change and differ by state. Confirm every value with each state\'s tax authority or a tax professional.', 'stellora-sales-tax-nexus-monitor' ) . '</p><p>';
		/* translators: %s: date. */
		echo esc_html( sprintf( __( 'Default thresholds last reviewed: %s. Defaults are sales amounts only; transaction-count tests (for example New York and Connecticut, where both tests apply) are not prefilled.', 'stellora-sales-tax-nexus-monitor' ), $reviewed ) );
		if ( ! empty( $settings['thresholds_updated'] ) ) {
			echo ' ';
			/* translators: %s: date. */
			echo esc_html( sprintf( __( 'Your thresholds last updated: %s.', 'stellora-sales-tax-nexus-monitor' ), wp_date( get_option( 'date_format' ), strtotime( $settings['thresholds_updated'] . ' 12:00:00' ) ) ) );
		}
		echo '</p></div>';
	}

	/**
	 * Page router.
	 */
	public static function render_page() {
		if ( ! current_user_can( self::CAP ) ) {
			echo '<div class="wrap"><p>' . esc_html__( 'Sorry, you are not allowed to access this page.', 'stellora-sales-tax-nexus-monitor' ) . '</p></div>';
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$tabs = self::tabs();
		$args = array();
		if ( 'orders' === $tab ) {
			$args   = self::orders_args_from_request();
			$active = $args['from'];
		} else {
			if ( ! isset( $tabs[ $tab ] ) ) {
				$tab = 'dashboard';
			}
			$active = $tab;
		}

		echo '<div class="wrap nexus-str-wrap"><h1>' . esc_html__( 'Sales Tax Nexus', 'stellora-sales-tax-nexus-monitor' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab %2$s">%3$s</a>',
				esc_url( self::url( $key ) ),
				esc_attr( $key === $active ? 'nav-tab-active' : '' ),
				esc_html( $label )
			);
		}
		echo '</nav>';

		if ( 'orders' === $tab ) {
			self::render_orders( $args );
		} elseif ( 'summary' === $tab ) {
			self::render_summary( Nexus_STR_Reports::period_from_request() );
		} elseif ( 'settings' === $tab ) {
			self::render_settings();
		} elseif ( 'dashboard' === $tab ) {
			self::render_dashboard();
		} else {
			do_action( 'nexus_str_render_tab', $tab );
		}
		echo '</div>';
	}

	/**
	 * Drill-down arguments from the current request (read-only view).
	 *
	 * @return array{state:string,from:string,period:array,paged:int}
	 */
	public static function orders_args_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filters.
		$state = isset( $_GET['state'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_GET['state'] ) ) ) : '';
		$from  = isset( $_GET['from'] ) ? sanitize_key( wp_unslash( $_GET['from'] ) ) : 'dashboard';
		$paged = isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return array(
			'state'  => $state,
			'from'   => 'summary' === $from ? 'summary' : 'dashboard',
			'period' => Nexus_STR_Reports::period_from_request(),
			'paged'  => max( 1, $paged ),
		);
	}

	/**
	 * Drill-down view: orders counted for one state and period.
	 *
	 * @param array $args state, from, period, paged.
	 */
	public static function render_orders( $args ) {
		$args     = wp_parse_args(
			$args,
			array(
				'state'  => '',
				'from'   => 'dashboard',
				'period' => Nexus_STR_Reports::parse_period( array() ),
				'paged'  => 1,
			)
		);
		$code     = strtoupper( (string) $args['state'] );
		$from     = 'summary' === $args['from'] ? 'summary' : 'dashboard';
		$back_url = 'summary' === $from
			? self::url(
				'summary',
				array(
					'period' => $args['period']['type'],
					'y'      => $args['period']['year'],
					'm'      => $args['period']['month'],
					'q'      => $args['period']['quarter'],
				)
			)
			: self::url( 'dashboard' );
		$back     = '<a href="' . esc_url( $back_url ) . '">' . ( 'summary' === $from ? esc_html__( '← Back to the sales tax summary', 'stellora-sales-tax-nexus-monitor' ) : esc_html__( '← Back to the nexus dashboard', 'stellora-sales-tax-nexus-monitor' ) ) . '</a>';

		if ( ! Nexus_STR_States::is_valid( $code ) ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'Unknown state. Choose a state from the dashboard or the summary.', 'stellora-sales-tax-nexus-monitor' ) . '</p></div>';
			echo '<p>' . wp_kses_post( $back ) . '</p>';
			return;
		}

		$settings = Nexus_STR_Settings::get();
		if ( 'summary' === $from ) {
			$range   = Nexus_STR_Reports::range_for( $args['period'] );
			$exclude = false;
		} else {
			$range   = Nexus_STR_Data::measurement_range( $code );
			$exclude = ! empty( $settings['exclude_exempt'] );
		}
		$per_page = max( 10, min( 200, (int) apply_filters( 'nexus_str_drilldown_per_page', 50 ) ) );
		$list     = Nexus_STR_Data::state_orders(
			$code,
			$range['start'],
			$range['end'],
			array(
				'page'           => $args['paged'],
				'per_page'       => $per_page,
				'exclude_exempt' => $exclude,
			)
		);

		echo '<p>' . wp_kses_post( $back ) . '</p>';
		/* translators: 1: state name, 2: period label. */
		echo '<h2>' . esc_html( sprintf( __( 'Orders counted for %1$s — %2$s', 'stellora-sales-tax-nexus-monitor' ), Nexus_STR_States::name( $code ), isset( $range['label'] ) ? $range['label'] : '' ) ) . '</h2>';
		$statuses = array();
		foreach ( $settings['statuses'] as $slug ) {
			$statuses[] = function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $slug ) : $slug;
		}
		/* translators: %s: comma separated order statuses. */
		$intro = sprintf( __( 'Orders with the statuses %s, grouped by shipping state (billing state when there is no shipping address).', 'stellora-sales-tax-nexus-monitor' ), implode( ', ', $statuses ) );
		if ( $exclude ) {
			$intro .= ' ' . __( 'Orders with zero tax are excluded, as set in the nexus basis options.', 'stellora-sales-tax-nexus-monitor' );
		}
		echo '<p class="description">' . esc_html( $intro ) . '</p>';

		printf(
			'<p class="nexus-str-drill-sum">%s</p>',
			esc_html(
				sprintf(
					/* translators: 1: number of orders, 2: gross sales, 3: tax. */
					_n( '%1$s order · gross sales %2$s · tax %3$s', '%1$s orders · gross sales %2$s · tax %3$s', $list['total'], 'stellora-sales-tax-nexus-monitor' ),
					number_format_i18n( $list['total'] ),
					self::money( $list['sum']['gross'] ),
					self::money( $list['sum']['tax'] )
				)
			)
		);

		echo '<table class="widefat striped nexus-str-orders"><thead><tr>';
		foreach ( array(
			'order'   => __( 'Order', 'stellora-sales-tax-nexus-monitor' ),
			'date'    => __( 'Date', 'stellora-sales-tax-nexus-monitor' ),
			'status'  => __( 'Status', 'stellora-sales-tax-nexus-monitor' ),
			'gross'   => __( 'Gross sales', 'stellora-sales-tax-nexus-monitor' ),
			'tax'     => __( 'Tax', 'stellora-sales-tax-nexus-monitor' ),
			'refunds' => __( 'Refunds', 'stellora-sales-tax-nexus-monitor' ),
		) as $key => $heading ) {
			echo '<th scope="col"' . ( in_array( $key, array( 'gross', 'tax', 'refunds' ), true ) ? ' class="num"' : '' ) . '>' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $list['rows'] ) ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No orders were counted for this state and period.', 'stellora-sales-tax-nexus-monitor' ) . '</td></tr>';
		}
		$date_format = get_option( 'date_format' );
		foreach ( $list['rows'] as $row ) {
			echo '<tr>';
			/* translators: %s: order number. */
			echo '<td><a href="' . esc_url( $row['edit_url'] ) . '">' . esc_html( sprintf( __( '#%s', 'stellora-sales-tax-nexus-monitor' ), $row['number'] ) ) . '</a></td>';
			echo '<td>' . esc_html( $row['date'] ? wp_date( $date_format, $row['date'] ) : '—' ) . '</td>';
			echo '<td>' . esc_html( function_exists( 'wc_get_order_status_name' ) ? wc_get_order_status_name( $row['status'] ) : $row['status'] ) . '</td>';
			echo '<td class="num">' . esc_html( self::money( $row['gross'] ) ) . '</td>';
			echo '<td class="num">' . esc_html( self::money( $row['tax'] ) ) . '</td>';
			echo '<td class="num">' . esc_html( $row['refunds'] > 0 ? self::money( -1 * $row['refunds'] ) : '—' ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ( $list['pages'] > 1 ) {
			$base_args = array(
				'state' => $code,
				'from'  => $from,
			);
			if ( 'summary' === $from ) {
				$base_args['period'] = $args['period']['type'];
				$base_args['y']      = $args['period']['year'];
				$base_args['m']      = $args['period']['month'];
				$base_args['q']      = $args['period']['quarter'];
			}
			$links = paginate_links(
				array(
					'base'      => add_query_arg( 'paged', '%#%', self::url( 'orders', $base_args ) ),
					'format'    => '',
					'current'   => $list['page'],
					'total'     => $list['pages'],
					'prev_text' => '&lsaquo;',
					'next_text' => '&rsaquo;',
				)
			);
			if ( $links ) {
				echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( $links ) . '</div></div>';
			}
		}
	}

	/**
	 * Status labels.
	 *
	 * @return array<string,string>
	 */
	public static function level_labels() {
		return array(
			'na'       => __( 'Not applicable', 'stellora-sales-tax-nexus-monitor' ),
			'none'     => __( 'No threshold set', 'stellora-sales-tax-nexus-monitor' ),
			'ok'       => __( 'Below threshold', 'stellora-sales-tax-nexus-monitor' ),
			'warning'  => __( 'Approaching', 'stellora-sales-tax-nexus-monitor' ),
			'exceeded' => __( 'Exceeded', 'stellora-sales-tax-nexus-monitor' ),
		);
	}

	/**
	 * Dashboard tab.
	 */
	public static function render_dashboard() {
		$status = Nexus_STR_Data::nexus_status();
		Nexus_STR_Notices::store_from_status( $status );
		$labels = self::level_labels();
		$counts = array(
			'exceeded'   => 0,
			'warning'    => 0,
			'registered' => 0,
		);
		$orders = 0;
		foreach ( $status as $row ) {
			$orders += (int) $row['orders'];
			if ( $row['registered'] ) {
				++$counts['registered'];
			} elseif ( isset( $counts[ $row['level'] ] ) ) {
				++$counts[ $row['level'] ];
			}
		}

		uasort(
			$status,
			function ( $a, $b ) {
				$pa = null === $a['pct'] ? -1 : $a['pct'];
				$pb = null === $b['pct'] ? -1 : $b['pct'];
				if ( $pa === $pb ) {
					return strcmp( $a['name'], $b['name'] );
				}
				return $pa < $pb ? 1 : -1;
			}
		);

		self::render_disclaimer();
		if ( 0 === $orders ) {
			echo '<div class="notice notice-info inline nexus-str-empty"><p><strong>' . esc_html__( 'No US orders are counted in the current measurement period yet.', 'stellora-sales-tax-nexus-monitor' ) . '</strong> ';
			echo esc_html__( 'Progress appears here as soon as orders with a counted status ship to a US state. If you already have such orders, check which order statuses are counted.', 'stellora-sales-tax-nexus-monitor' ) . '</p><p>';
			echo '<a class="button" href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Review counted statuses', 'stellora-sales-tax-nexus-monitor' ) . '</a></p></div>';
		}
		echo '<div class="nexus-str-cards">';
		foreach ( array(
			'exceeded'   => array( 'dashicons-warning', __( 'unregistered states over a threshold', 'stellora-sales-tax-nexus-monitor' ) ),
			'warning'    => array( 'dashicons-chart-bar', __( 'states at 70% or more', 'stellora-sales-tax-nexus-monitor' ) ),
			'registered' => array( 'dashicons-yes-alt', __( 'states marked registered', 'stellora-sales-tax-nexus-monitor' ) ),
		) as $key => $card ) {
			printf(
				'<div class="nexus-str-card is-%1$s"><span class="dashicons %2$s" aria-hidden="true"></span><span class="num">%3$s</span> %4$s</div>',
				esc_attr( $key ),
				esc_attr( $card[0] ),
				esc_html( number_format_i18n( $counts[ $key ] ) ),
				esc_html( $card[1] )
			);
		}
		echo '</div>';

		echo '<table class="widefat striped nexus-str-dashboard"><thead><tr>';
		foreach ( array(
			__( 'State', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Measurement period', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Sales / threshold', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Orders / threshold', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Progress', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Status', 'stellora-sales-tax-nexus-monitor' ),
		) as $heading ) {
			echo '<th scope="col">' . esc_html( $heading ) . '</th>';
		}
		echo '</tr></thead><tbody>';

		foreach ( $status as $row ) {
			$level = $row['level'];
			echo '<tr class="nexus-str-level-' . esc_attr( $level ) . '">';
			echo '<th scope="row"><a href="' . esc_url( self::orders_url( $row['code'], 'dashboard' ) ) . '" title="' . esc_attr__( 'View the orders counted for this state', 'stellora-sales-tax-nexus-monitor' ) . '">' . esc_html( $row['name'] ) . '</a> <span class="nexus-str-code">' . esc_html( $row['code'] ) . '</span></th>';
			if ( $row['not_applicable'] ) {
				echo '<td>&mdash;</td><td>' . esc_html( self::money( $row['sales'] ) ) . '</td><td>' . esc_html( number_format_i18n( $row['orders'] ) ) . '</td>';
				echo '<td><em>' . esc_html__( 'No statewide sales tax', 'stellora-sales-tax-nexus-monitor' ) . '</em></td>';
				echo '<td><span class="nexus-str-badge is-na">' . esc_html( $labels['na'] ) . '</span></td></tr>';
				continue;
			}
			echo '<td>' . esc_html( $row['range']['label'] ) . '</td>';
			echo '<td>' . esc_html( self::money( $row['sales'] ) ) . ' / ' . ( $row['sales_thr'] > 0 ? esc_html( self::money( $row['sales_thr'] ) ) : '<span class="description">' . esc_html__( 'unused', 'stellora-sales-tax-nexus-monitor' ) . '</span>' );
			do_action( 'nexus_str_dashboard_after_sales', $row );
			echo '</td>';
			echo '<td>' . esc_html( number_format_i18n( $row['orders'] ) ) . ' / ' . ( $row['tx_thr'] > 0 ? esc_html( number_format_i18n( $row['tx_thr'] ) ) : '<span class="description">' . esc_html__( 'unused', 'stellora-sales-tax-nexus-monitor' ) . '</span>' ) . '</td>';
			echo '<td>';
			if ( null !== $row['pct'] ) {
				$width = min( 100, max( 0, $row['pct'] ) );
				printf(
					'<div class="nexus-str-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="%1$s"><span class="is-%2$s" style="width:%3$s%%"></span></div><span class="nexus-str-pct">%4$s%%</span>',
					esc_attr( (string) round( $width ) ),
					esc_attr( $level ),
					esc_attr( (string) round( $width, 1 ) ),
					esc_html( number_format_i18n( $row['pct'], 1 ) )
				);
			} else {
				echo '&mdash;';
			}
			echo '</td><td><span class="nexus-str-badge is-' . esc_attr( $level ) . '">' . esc_html( $labels[ $level ] ) . '</span>';
			if ( $row['registered'] ) {
				echo ' <span class="nexus-str-badge is-registered">' . esc_html__( 'Registered', 'stellora-sales-tax-nexus-monitor' ) . '</span>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<p class="description">' . esc_html__( 'Bars turn amber at 70% and red at 100% of the higher of the sales or transaction threshold. Select a state name to see the orders counted for it. Edit thresholds, registrations and the nexus basis on the Settings tab.', 'stellora-sales-tax-nexus-monitor' ) . '</p>';
	}

	/**
	 * Summary tab.
	 *
	 * @param array $period Parsed period.
	 */
	public static function render_summary( $period ) {
		$range   = Nexus_STR_Reports::range_for( $period );
		$summary = Nexus_STR_Reports::summary( $range );
		$columns = Nexus_STR_Reports::columns();
		$current = (int) current_time( 'Y' );

		echo '<form method="get" class="nexus-str-period">';
		echo '<input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '" /><input type="hidden" name="tab" value="summary" />';
		echo '<label for="nexus-str-period-type">' . esc_html__( 'Period', 'stellora-sales-tax-nexus-monitor' ) . '</label> <select id="nexus-str-period-type" name="period">';
		foreach ( array(
			'month'   => __( 'Month', 'stellora-sales-tax-nexus-monitor' ),
			'quarter' => __( 'Quarter', 'stellora-sales-tax-nexus-monitor' ),
			'year'    => __( 'Year', 'stellora-sales-tax-nexus-monitor' ),
		) as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '" ' . selected( $period['type'], $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> <select name="y" aria-label="' . esc_attr__( 'Year', 'stellora-sales-tax-nexus-monitor' ) . '">';
		for ( $y = $current; $y >= $current - 6; $y-- ) {
			echo '<option value="' . esc_attr( (string) $y ) . '" ' . selected( $period['year'], $y, false ) . '>' . esc_html( (string) $y ) . '</option>';
		}
		echo '</select> <select name="m" class="nexus-str-month" aria-label="' . esc_attr__( 'Month', 'stellora-sales-tax-nexus-monitor' ) . '">';
		for ( $m = 1; $m <= 12; $m++ ) {
			echo '<option value="' . esc_attr( (string) $m ) . '" ' . selected( $period['month'], $m, false ) . '>' . esc_html( wp_date( 'F', gmmktime( 12, 0, 0, $m, 15, 2000 ), new DateTimeZone( 'UTC' ) ) ) . '</option>';
		}
		echo '</select> <select name="q" class="nexus-str-quarter" aria-label="' . esc_attr__( 'Quarter', 'stellora-sales-tax-nexus-monitor' ) . '">';
		for ( $q = 1; $q <= 4; $q++ ) {
			echo '<option value="' . esc_attr( (string) $q ) . '" ' . selected( $period['quarter'], $q, false ) . '>' . esc_html( 'Q' . $q ) . '</option>';
		}
		echo '</select> <button type="submit" class="button">' . esc_html__( 'Show report', 'stellora-sales-tax-nexus-monitor' ) . '</button> ';

		$export = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'nexus_str_export_csv',
					'period' => $period['type'],
					'y'      => $period['year'],
					'm'      => $period['month'],
					'q'      => $period['quarter'],
				),
				admin_url( 'admin-post.php' )
			),
			'nexus_str_export'
		);
		echo '<a class="button button-primary" href="' . esc_url( $export ) . '">' . esc_html__( 'Export CSV', 'stellora-sales-tax-nexus-monitor' ) . '</a>';
		do_action( 'nexus_str_summary_actions', $period, $range );
		echo '</form>';

		/* translators: %s: period label. */
		echo '<h2>' . esc_html( sprintf( __( 'Sales tax summary — %s', 'stellora-sales-tax-nexus-monitor' ), $range['label'] ) ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Figures come from stored order data for the counted order statuses, grouped by shipping state. Refunds are applied to the period of the original order. Not tax advice — verify before filing.', 'stellora-sales-tax-nexus-monitor' ) . '</p>';

		echo '<table class="widefat striped nexus-str-summary"><thead><tr><th scope="col">' . esc_html__( 'State', 'stellora-sales-tax-nexus-monitor' ) . '</th>';
		foreach ( $columns as $label ) {
			echo '<th scope="col" class="num">' . esc_html( $label ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		if ( empty( $summary['rows'] ) ) {
			echo '<tr><td colspan="' . esc_attr( (string) ( count( $columns ) + 1 ) ) . '">' . esc_html__( 'No US orders found for this period.', 'stellora-sales-tax-nexus-monitor' ) . ' ';
			echo wp_kses(
				sprintf(
					/* translators: %s: URL of the settings tab. */
					__( 'Pick another period above, or <a href="%s">check the counted order statuses</a>.', 'stellora-sales-tax-nexus-monitor' ),
					esc_url( self::url( 'settings' ) )
				),
				array( 'a' => array( 'href' => array() ) )
			);
			echo '</td></tr>';
		}
		foreach ( $summary['rows'] as $code => $row ) {
			echo '<tr><th scope="row"><a href="' . esc_url( self::orders_url( $code, 'summary', $period ) ) . '" title="' . esc_attr__( 'View the orders counted for this state', 'stellora-sales-tax-nexus-monitor' ) . '">' . esc_html( Nexus_STR_States::name( $code ) . ' (' . $code . ')' ) . '</a></th>';
			foreach ( array_keys( $columns ) as $key ) {
				echo '<td class="num">' . esc_html( 'orders' === $key ? number_format_i18n( $row[ $key ] ) : self::money( $row[ $key ] ) ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody><tfoot><tr><th scope="row">' . esc_html__( 'Total', 'stellora-sales-tax-nexus-monitor' ) . '</th>';
		foreach ( array_keys( $columns ) as $key ) {
			$raw = 'orders' === $key ? (string) (int) $summary['totals'][ $key ] : number_format( (float) $summary['totals'][ $key ], 2, '.', '' );
			echo '<td class="num" data-nexus-str-value="' . esc_attr( $raw ) . '"><strong>' . esc_html( 'orders' === $key ? number_format_i18n( $summary['totals'][ $key ] ) : self::money( $summary['totals'][ $key ] ) ) . '</strong></td>';
		}
		echo '</tr></tfoot></table>';

		self::render_reconciliation( Nexus_STR_Data::reconcile( $range['start'], $range['end'] ) );

		do_action( 'nexus_str_after_summary', $range, $period );
	}

	/**
	 * Reconciliation sentences for a period.
	 *
	 * @param array $rec Reconciliation figures (Nexus_STR_Data::reconcile()).
	 * @return string[] Plain-text lines.
	 */
	public static function reconciliation_lines( $rec ) {
		$rec   = wp_parse_args( $rec, Nexus_STR_Data::empty_reconcile() );
		$lines = array(
			sprintf(
				/* translators: 1: counted orders, 2: counted gross, 3: all orders, 4: all gross. */
				__( 'Counted in a US state: %1$s orders, %2$s gross sales. All orders with the counted statuses in this period: %3$s orders, %4$s gross sales.', 'stellora-sales-tax-nexus-monitor' ),
				number_format_i18n( $rec['counted_orders'] ),
				self::money( $rec['counted_gross'] ),
				number_format_i18n( $rec['all_orders'] ),
				self::money( $rec['all_gross'] )
			),
		);
		if ( $rec['unassigned_orders'] > 0 ) {
			$lines[] = sprintf(
				/* translators: 1: orders, 2: gross sales. */
				_n( 'Not counted: %1$s order (%2$s) without a US shipping or billing state, for example international orders.', 'Not counted: %1$s orders (%2$s) without a US shipping or billing state, for example international orders.', $rec['unassigned_orders'], 'stellora-sales-tax-nexus-monitor' ),
				number_format_i18n( $rec['unassigned_orders'] ),
				self::money( $rec['unassigned_gross'] )
			);
		} else {
			$lines[] = __( 'Every order with a counted status is included above — nothing is missing.', 'stellora-sales-tax-nexus-monitor' );
		}
		return $lines;
	}

	/**
	 * Reconciliation line below the summary.
	 *
	 * @param array $rec Reconciliation figures.
	 */
	public static function render_reconciliation( $rec ) {
		$rec   = wp_parse_args( $rec, Nexus_STR_Data::empty_reconcile() );
		$class = $rec['unassigned_orders'] > 0 ? 'is-partial' : 'is-complete';
		echo '<p class="nexus-str-reconcile ' . esc_attr( $class ) . '">';
		foreach ( self::reconciliation_lines( $rec ) as $i => $line ) {
			echo ( $i ? '<br />' : '<strong>' . esc_html__( 'Reconciliation:', 'stellora-sales-tax-nexus-monitor' ) . '</strong> ' ) . esc_html( $line );
		}
		echo '</p>';
	}

	/**
	 * Settings tab.
	 */
	public static function render_settings() {
		settings_errors( Nexus_STR_Settings::OPTION );
		echo '<form method="post" action="' . esc_url( admin_url( 'options.php' ) ) . '">';
		settings_fields( Nexus_STR_Settings::GROUP );
		do_settings_sections( Nexus_STR_Settings::PAGE );
		submit_button();
		echo '</form>';
		self::render_upgrade_box();
	}

	/**
	 * Short Pro feature box for non-paying users.
	 */
	public static function render_upgrade_box() {
		if ( nexus_str_is_pro() || ! stellora_sales_tax_nexus_monitor_fs()->is_not_paying() ) {
			return;
		}
		echo '<div class="nexus-str-upgrade card"><h2>' . esc_html__( 'Stellora Sales Tax Nexus Monitor Pro', 'stellora-sales-tax-nexus-monitor' ) . '</h2><ul>';
		foreach ( array(
			__( 'Daily email alerts when a state approaches or crosses a threshold (sent once per event)', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Per-state measurement period: calendar year, previous year or rolling 12 months', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Filing detail by tax rate: state, county, city and district with partial refunds', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Monthly CSV report emailed automatically', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Other sales channels (marketplaces, POS, other stores) added to nexus progress, with CSV import', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Print / Save as PDF view of the summary and copy buttons for each total', 'stellora-sales-tax-nexus-monitor' ),
			__( 'Cached, batched aggregation for stores with many orders', 'stellora-sales-tax-nexus-monitor' ),
		) as $feature ) {
			echo '<li>' . esc_html( $feature ) . '</li>';
		}
		echo '</ul><p><a class="button button-primary" href="' . esc_url( stellora_sales_tax_nexus_monitor_fs()->get_upgrade_url() ) . '">' . esc_html__( 'Upgrade to Pro', 'stellora-sales-tax-nexus-monitor' ) . '</a></p></div>';
	}

	/**
	 * Whether an export request is allowed.
	 *
	 * @param string $nonce Nonce.
	 * @param string $action Nonce action.
	 * @return bool
	 */
	public static function export_request_allowed( $nonce, $action = 'nexus_str_export' ) {
		return current_user_can( self::CAP ) && false !== wp_verify_nonce( $nonce, $action );
	}

	/**
	 * CSV export handler.
	 */
	public static function handle_export() {
		$verified = isset( $_GET['_wpnonce'] ) && false !== wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nexus_str_export' );
		if ( ! $verified || ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to export this report.', 'stellora-sales-tax-nexus-monitor' ), '', array( 'response' => 403 ) );
		}
		$period  = Nexus_STR_Reports::period_from_request();
		$range   = Nexus_STR_Reports::range_for( $period );
		$summary = Nexus_STR_Reports::summary( $range );
		$csv     = Nexus_STR_Reports::to_csv( Nexus_STR_Reports::csv_rows( $summary, $range ) );
		Nexus_STR_Reports::send_csv( 'sales-tax-summary-' . $range['key'] . '.csv', $csv );
	}
}
