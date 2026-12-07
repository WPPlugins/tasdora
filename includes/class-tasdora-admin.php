<?php
/**
 * Dashboard screens.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Tasdora page (dashboard, settings tabs, tracking import), the Tasdora column in the order
 * list, bulk confirmation and the Tasdora box on the order screen.
 */
class Tasdora_Admin {

	const PAGE = 'tasdora';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 60 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ) );
		add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_box' ), 50 );
		add_action( 'admin_post_tasdora_admin', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_tasdora_import', array( 'Tasdora_Import', 'handle' ) );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( __CLASS__, 'columns' ) );
		add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_filter( 'bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'bulk_actions' ), 20 );
		add_filter( 'bulk_actions-edit-shop_order', array( __CLASS__, 'bulk_actions' ), 20 );
		add_filter( 'handle_bulk_actions-woocommerce_page_wc-orders', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_filter( 'handle_bulk_actions-edit-shop_order', array( __CLASS__, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TASDORA_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * The Tasdora page under WooCommerce.
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'Tasdora – COD & Courier', 'tasdora' ), __( 'Tasdora', 'tasdora' ), 'manage_woocommerce', self::PAGE, array( __CLASS__, 'page' ) );
	}

	/**
	 * Registers the option.
	 */
	public static function register_settings() {
		register_setting(
			'tasdora',
			Tasdora_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Tasdora_Settings', 'sanitize' ),
				'default'           => Tasdora_Settings::defaults(),
			)
		);
	}

	/**
	 * Admin styles on order screens and the Tasdora page; the script only on the Tasdora page.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		$screen = get_current_screen();
		$ours   = false !== strpos( (string) $hook, self::PAGE );
		$orders = $screen && in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'shop_order', 'edit-shop_order' ), true );
		if ( $ours || $orders ) {
			wp_enqueue_style( 'tasdora-admin', TASDORA_URL . 'assets/css/admin.css', array(), TASDORA_VERSION );
		}
		if ( $ours ) {
			wp_enqueue_script( 'tasdora-admin', TASDORA_URL . 'assets/js/admin.js', array(), TASDORA_VERSION, true );
			$presets = array();
			foreach ( Tasdora_Couriers::presets() as $code => $p ) {
				$presets[ $code ] = implode( "\n", $p['list'] );
			}
			wp_add_inline_script( 'tasdora-admin', 'window.tasdoraPresets = ' . wp_json_encode( $presets ) . ';', 'before' );
		}
	}

	/**
	 * Link to the order list, filtered by status.
	 *
	 * @param string $status Status without "wc-".
	 * @return string
	 */
	public static function orders_url( $status = '' ) {
		$hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		if ( $hpos ) {
			return admin_url( 'admin.php?page=wc-orders' . ( '' !== $status ? '&status=wc-' . $status : '' ) );
		}
		return admin_url( 'edit.php?post_type=shop_order' . ( '' !== $status ? '&post_status=wc-' . $status : '' ) );
	}

	// ---------------------------------------------------------------------
	// Order list.
	// ---------------------------------------------------------------------

	/**
	 * Adds the Tasdora column after the status.
	 *
	 * @param string[] $columns Columns.
	 * @return string[]
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$out['tasdora'] = __( 'Customer check', 'tasdora' );
			}
		}
		if ( ! isset( $out['tasdora'] ) ) {
			$out['tasdora'] = __( 'Customer check', 'tasdora' );
		}
		return $out;
	}

	/**
	 * The Tasdora column.
	 *
	 * @param string       $column Column.
	 * @param int|WC_Order $order  Order (HPOS) or post ID.
	 */
	public static function column( $column, $order ) {
		if ( 'tasdora' !== $column ) {
			return;
		}
		$order = $order instanceof WC_Order ? $order : wc_get_order( $order );
		if ( ! $order ) {
			return;
		}
		if ( 'cod' === $order->get_payment_method() ) {
			echo Tasdora_Risk::badge( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
			echo '<br>';
		}
		echo self::history_badge( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		$country = $order->get_billing_country();
		if ( $order->has_status( Tasdora_Statuses::UNCONFIRMED ) ) {
			$wa = Tasdora_Phone::whatsapp_url( $order->get_billing_phone(), Tasdora_Settings::whatsapp_message( $order ), $country );
			if ( '' !== $wa ) {
				echo '<br><a class="tasdora-wa" href="' . esc_url( $wa ) . '" target="_blank" rel="noopener">' . esc_html__( 'Ask on WhatsApp', 'tasdora' ) . '</a>';
			}
		} elseif ( $order->has_status( Tasdora_Statuses::SHIPPED ) && '' !== Tasdora_Tracking::get( $order )['number'] ) {
			$wa = Tasdora_Phone::whatsapp_url( $order->get_billing_phone(), Tasdora_Settings::whatsapp_shipped_message( $order ), $country );
			if ( '' !== $wa ) {
				echo '<br><a class="tasdora-wa" href="' . esc_url( $wa ) . '" target="_blank" rel="noopener">' . esc_html__( 'Send tracking on WhatsApp', 'tasdora' ) . '</a>';
			}
		}
	}

	/**
	 * A short summary of the customer's earlier orders.
	 *
	 * @param WC_Order $order Order.
	 * @return string HTML.
	 */
	public static function history_badge( $order ) {
		$phone = Tasdora_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() );
		if ( '' === $phone ) {
			return '<span class="tasdora-badge">' . esc_html__( 'No phone number', 'tasdora' ) . '</span>';
		}
		$s = Tasdora_History::summary( $phone, $order->get_id() );
		if ( 0 === $s['total'] ) {
			return '<span class="tasdora-badge is-new">' . esc_html__( 'First order', 'tasdora' ) . '</span>';
		}
		$class = Tasdora_History::is_risky( $s ) ? 'is-risky' : ( $s['returned'] > 0 ? 'is-warn' : 'is-good' );
		$parts = array(
			/* translators: %d: number of earlier orders. */
			sprintf( _n( '%d earlier order', '%d earlier orders', $s['total'], 'tasdora' ), $s['total'] ),
			/* translators: %d: number of delivered orders. */
			sprintf( _n( '%d delivered', '%d delivered', $s['delivered'], 'tasdora' ), $s['delivered'] ),
		);
		if ( $s['returned'] ) {
			/* translators: %d: number of returned orders. */
			$parts[] = sprintf( _n( '%d returned', '%d returned', $s['returned'], 'tasdora' ), $s['returned'] );
		}
		return '<span class="tasdora-badge ' . esc_attr( $class ) . '">' . esc_html( implode( ' · ', $parts ) ) . '</span>';
	}

	/**
	 * Adds "Confirm" to the bulk actions.
	 *
	 * @param array $actions Actions.
	 * @return array
	 */
	public static function bulk_actions( $actions ) {
		$actions['tasdora_confirm'] = __( 'Confirm (Tasdora)', 'tasdora' );
		return $actions;
	}

	/**
	 * Confirms the selected orders that wait for confirmation.
	 *
	 * @param string $redirect URL to return to.
	 * @param string $action   Action.
	 * @param array  $ids      Order IDs.
	 * @return string
	 */
	public static function handle_bulk( $redirect, $action, $ids ) {
		if ( 'tasdora_confirm' !== $action || ! current_user_can( 'edit_shop_orders' ) ) {
			return $redirect;
		}
		$done = 0;
		foreach ( array_map( 'absint', (array) $ids ) as $id ) {
			$order = wc_get_order( $id );
			if ( $order && Tasdora_Confirm::confirm( $order, 'store' ) ) {
				++$done;
			}
		}
		return add_query_arg( 'tasdora_bulk_confirmed', $done, $redirect );
	}

	// ---------------------------------------------------------------------
	// Order screen.
	// ---------------------------------------------------------------------

	/**
	 * Adds the Tasdora box to the order screen (classic and HPOS).
	 */
	public static function meta_box() {
		$screen = function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'shop_order';
		add_meta_box( 'tasdora-order', __( 'Tasdora', 'tasdora' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
	}

	/**
	 * The Tasdora box.
	 *
	 * @param WP_Post|WC_Order $post_or_order Post (classic) or order (HPOS).
	 */
	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$t       = Tasdora_Tracking::get( $order );
		$phone   = $order->get_billing_phone();
		$country = $order->get_billing_country();
		$waiting = $order->has_status( Tasdora_Statuses::UNCONFIRMED );
		$wa      = Tasdora_Phone::whatsapp_url( $phone, $waiting ? Tasdora_Settings::whatsapp_message( $order ) : '', $country );
		$wa_ship = '' !== $t['number'] ? Tasdora_Phone::whatsapp_url( $phone, Tasdora_Settings::whatsapp_shipped_message( $order ), $country ) : '';
		$url     = function ( $task ) use ( $order ) {
			return wp_nonce_url( admin_url( 'admin-post.php?action=tasdora_admin&do=' . $task . '&order=' . $order->get_id() ), 'tasdora_admin_' . $order->get_id() );
		};
		$norm    = Tasdora_Phone::normalize( $phone, $country );
		?>
		<div class="tasdora-box-admin">
			<?php if ( $waiting ) : ?>
				<p class="tasdora-wait"><strong><?php esc_html_e( 'Waiting for the customer to confirm.', 'tasdora' ); ?></strong></p>
				<p class="tasdora-actions-row">
					<a class="button button-primary" href="<?php echo esc_url( $url( 'confirm' ) ); ?>"><?php esc_html_e( 'Confirm', 'tasdora' ); ?></a>
					<a class="button" href="<?php echo esc_url( $url( 'cancel' ) ); ?>"><?php esc_html_e( 'Cancel order', 'tasdora' ); ?></a>
				</p>
			<?php elseif ( $order->get_meta( Tasdora_Confirm::BY_META ) ) : ?>
				<p class="tasdora-done">
					<?php echo esc_html( 'customer' === $order->get_meta( Tasdora_Confirm::BY_META ) ? __( 'Confirmed by the customer.', 'tasdora' ) : __( 'Confirmed by the store.', 'tasdora' ) ); ?>
				</p>
			<?php endif; ?>

			<?php if ( '' !== $wa ) : ?>
				<p><a class="button tasdora-wa-button" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $waiting ? __( 'Ask on WhatsApp', 'tasdora' ) : __( 'WhatsApp the customer', 'tasdora' ) ); ?></a>
				<span class="tasdora-phone"><?php echo esc_html( Tasdora_Phone::display( $phone, $country ) ); ?></span></p>
			<?php endif; ?>

			<?php if ( 'cod' === $order->get_payment_method() ) : ?>
				<div class="tasdora-section">
					<strong><?php esc_html_e( 'Risk', 'tasdora' ); ?></strong>
					<?php echo Tasdora_Risk::badge( $order, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts. ?>
				</div>
			<?php endif; ?>

			<div class="tasdora-section"><strong><?php esc_html_e( 'Customer check', 'tasdora' ); ?></strong><br><?php echo self::history_badge( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts. ?></div>

			<div class="tasdora-section">
				<p><label for="tasdora-courier"><strong><?php esc_html_e( 'Courier', 'tasdora' ); ?></strong></label><br>
					<select id="tasdora-courier" name="tasdora_courier" class="widefat">
						<option value=""><?php esc_html_e( '— Choose —', 'tasdora' ); ?></option>
						<?php foreach ( Tasdora_Couriers::all() as $key => $courier ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $t['courier'], $key ); ?>><?php echo esc_html( $courier['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
				<p><label for="tasdora-number"><strong><?php esc_html_e( 'Tracking number', 'tasdora' ); ?></strong></label><br>
					<input type="text" id="tasdora-number" name="tasdora_tracking" class="widefat" value="<?php echo esc_attr( $t['number'] ); ?>" autocomplete="off"></p>
				<?php if ( ! $order->has_status( array( Tasdora_Statuses::SHIPPED, 'completed', Tasdora_Statuses::RETURNED, 'cancelled' ) ) ) : ?>
					<p><label><input type="checkbox" name="tasdora_mark_shipped" value="1"> <?php esc_html_e( 'Mark as shipped and email the customer', 'tasdora' ); ?></label></p>
				<?php endif; ?>
				<?php if ( '' !== $t['url'] ) : ?>
					<p><a href="<?php echo esc_url( $t['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the courier\'s tracking page', 'tasdora' ); ?></a></p>
				<?php endif; ?>
				<?php if ( '' !== $wa_ship ) : ?>
					<p><a class="button tasdora-wa-button" href="<?php echo esc_url( $wa_ship ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Send tracking on WhatsApp', 'tasdora' ); ?></a></p>
				<?php endif; ?>
				<?php wp_nonce_field( 'tasdora_box', 'tasdora_box_nonce' ); ?>
			</div>

			<?php if ( '' !== $norm && ! in_array( $norm, Tasdora_Settings::lines( 'block_phones' ), true ) ) : ?>
				<p class="tasdora-section"><a class="tasdora-block-link" href="<?php echo esc_url( $url( 'block' ) ); ?>"><?php esc_html_e( 'Block this phone number for future orders', 'tasdora' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Saves courier and tracking number with the order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function save_box( $order_id ) {
		if ( ! isset( $_POST['tasdora_box_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['tasdora_box_nonce'] ) ), 'tasdora_box' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$courier = isset( $_POST['tasdora_courier'] ) ? sanitize_title( wp_unslash( $_POST['tasdora_courier'] ) ) : '';
		$number  = isset( $_POST['tasdora_tracking'] ) ? sanitize_text_field( wp_unslash( $_POST['tasdora_tracking'] ) ) : '';
		Tasdora_Tracking::set( $order, $courier, $number );
		// WooCommerce has already saved the status from the form (priority 40), so it can change here.
		if ( ! empty( $_POST['tasdora_mark_shipped'] ) && ! $order->has_status( Tasdora_Statuses::SHIPPED ) ) {
			$order->update_status( Tasdora_Statuses::SHIPPED, __( 'Handed to the courier.', 'tasdora' ) );
		} else {
			$order->save();
		}
	}

	/**
	 * Confirm, cancel and block links on the order screen.
	 */
	public static function handle_action() {
		$order_id = isset( $_GET['order'] ) ? absint( $_GET['order'] ) : 0;
		check_admin_referer( 'tasdora_admin_' . $order_id );
		$order = wc_get_order( $order_id );
		if ( ! $order || ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'tasdora' ), 403 );
		}
		$do      = isset( $_GET['do'] ) ? sanitize_key( wp_unslash( $_GET['do'] ) ) : '';
		$message = '';
		if ( 'confirm' === $do && Tasdora_Confirm::confirm( $order, 'store' ) ) {
			$message = 'confirmed';
		} elseif ( 'cancel' === $do && Tasdora_Confirm::cancel( $order, __( 'Cancelled by the store: not confirmed.', 'tasdora' ), 'store' ) ) {
			$message = 'cancelled';
		} elseif ( 'block' === $do && current_user_can( 'manage_woocommerce' ) ) {
			$settings                 = Tasdora_Settings::all();
			$settings['block_phones'] = trim( $settings['block_phones'] . "\n" . Tasdora_Phone::normalize( $order->get_billing_phone(), $order->get_billing_country() ) );
			update_option( Tasdora_Settings::OPTION, Tasdora_Settings::sanitize( $settings ) );
			$order->add_order_note( __( 'Phone number blocked for future orders.', 'tasdora' ) );
			$message = 'blocked';
		}
		wp_safe_redirect( add_query_arg( 'tasdora_message', $message, $order->get_edit_order_url() ) );
		exit;
	}

	/**
	 * Notices after an action.
	 */
	public static function notices() {
		// Only on the order list and the order screen, where these actions happen.
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'woocommerce_page_wc-orders', 'shop_order', 'edit-shop_order' ), true ) ) {
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only selects a fixed message.
		$message = isset( $_GET['tasdora_message'] ) ? sanitize_key( wp_unslash( $_GET['tasdora_message'] ) ) : '';
		$bulk    = isset( $_GET['tasdora_bulk_confirmed'] ) ? absint( $_GET['tasdora_bulk_confirmed'] ) : null;
		// phpcs:enable
		$texts = array(
			'confirmed' => __( 'Order confirmed.', 'tasdora' ),
			'cancelled' => __( 'Order cancelled.', 'tasdora' ),
			'blocked'   => __( 'The phone number is blocked for future orders.', 'tasdora' ),
		);
		if ( isset( $texts[ $message ] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $texts[ $message ] ) . '</p></div>';
		}
		if ( null !== $bulk ) {
			/* translators: %d: number of orders. */
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( sprintf( _n( '%d order confirmed.', '%d orders confirmed.', $bulk, 'tasdora' ), $bulk ) ) . '</p></div>';
		}
	}

	// ---------------------------------------------------------------------
	// The Tasdora page.
	// ---------------------------------------------------------------------

	/**
	 * Tabs of the Tasdora page.
	 *
	 * @return array Key => label.
	 */
	public static function page_tabs() {
		return array(
			'dashboard'  => __( 'Dashboard', 'tasdora' ),
			'confirm'    => __( 'Confirmation', 'tasdora' ),
			'protection' => __( 'Fake order protection', 'tasdora' ),
			'cod'        => __( 'COD fee & rules', 'tasdora' ),
			'couriers'   => __( 'Couriers & tracking', 'tasdora' ),
			'import'     => __( 'Import tracking', 'tasdora' ),
			'advanced'   => __( 'Advanced', 'tasdora' ),
		);
	}

	/**
	 * Renders the Tasdora page.
	 */
	public static function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$tabs = self::page_tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only selects a tab.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'dashboard';
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'dashboard';
		?>
		<div class="wrap tasdora-wrap">
			<header class="tasdora-header">
				<div>
					<h1><?php esc_html_e( 'Tasdora', 'tasdora' ); ?></h1>
					<p><?php esc_html_e( 'Cash on delivery confirmation, fake order protection and courier tracking.', 'tasdora' ); ?></p>
				</div>
				<a class="button" href="<?php echo esc_url( self::orders_url( Tasdora_Statuses::UNCONFIRMED ) ); ?>"><?php esc_html_e( 'Orders awaiting confirmation', 'tasdora' ); ?></a>
			</header>
			<hr class="wp-header-end">
			<nav class="tasdora-tabs" aria-label="<?php esc_attr_e( 'Tasdora sections', 'tasdora' ); ?>">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a class="tasdora-tab<?php echo $key === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $key ) ); ?>"<?php echo $key === $tab ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>
			<?php
			settings_errors();
			if ( 'dashboard' === $tab ) {
				self::dashboard();
			} elseif ( 'import' === $tab ) {
				Tasdora_Import::page();
			} else {
				self::settings_tab( $tab );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The dashboard: what happened to cash on delivery orders in the last 30 days.
	 */
	private static function dashboard() {
		$t       = Tasdora_Stats::totals( 30 );
		$waiting = wc_get_orders(
			array(
				'status' => Tasdora_Statuses::UNCONFIRMED,
				'limit'  => -1,
				'return' => 'ids',
			)
		);
		$old     = wc_get_orders(
			array(
				'status'       => Tasdora_Statuses::UNCONFIRMED,
				'date_created' => '<' . ( time() - DAY_IN_SECONDS ),
				'limit'        => -1,
				'return'       => 'ids',
			)
		);
		$decided = $t['confirmed'] + $t['cancelled'];
		$rate    = $decided ? round( 100 * $t['confirmed'] / $decided ) : null;
		$sent    = $t['delivered'] + $t['returned'];
		$rto     = $sent ? round( 100 * $t['returned'] / $sent ) : null;
		$stopped = $t['cancelled'] + $t['blocked'];
		$cost    = (float) Tasdora_Settings::get( 'return_cost' );
		$daily   = Tasdora_Stats::daily( 30 );
		$max     = 1;
		foreach ( $daily as $e ) {
			$max = max( $max, isset( $e['cod'] ) ? (int) $e['cod'] : 0 );
		}
		$cards = array(
			array( __( 'COD orders', 'tasdora' ), number_format_i18n( $t['cod'] ), __( 'placed in the last 30 days', 'tasdora' ), '' ),
			/* translators: %s: number of orders. */
			array( __( 'Confirmed', 'tasdora' ), null === $rate ? '–' : $rate . '%', sprintf( __( '%s orders confirmed', 'tasdora' ), number_format_i18n( $t['confirmed'] ) ), 'is-good' ),
			/* translators: %s: number of orders. */
			array( __( 'Stopped before shipping', 'tasdora' ), number_format_i18n( $stopped ), sprintf( __( '%s cancelled, plus checkouts blocked', 'tasdora' ), number_format_i18n( $t['cancelled'] ) ), 'is-accent' ),
			/* translators: %s: number of parcels. */
			array( __( 'Return rate', 'tasdora' ), null === $rto ? '–' : $rto . '%', sprintf( __( '%s parcels returned', 'tasdora' ), number_format_i18n( $t['returned'] ) ), null !== $rto && $rto >= 20 ? 'is-bad' : '' ),
		);
		?>
		<div class="tasdora-cards">
			<?php foreach ( $cards as $c ) : ?>
				<div class="tasdora-card tasdora-stat <?php echo esc_attr( $c[3] ); ?>">
					<span class="tasdora-stat__label"><?php echo esc_html( $c[0] ); ?></span>
					<strong class="tasdora-stat__value"><?php echo esc_html( $c[1] ); ?></strong>
					<span class="tasdora-stat__note"><?php echo esc_html( $c[2] ); ?></span>
				</div>
			<?php endforeach; ?>
		</div>

		<div class="tasdora-grid">
			<div class="tasdora-card">
				<h2><?php esc_html_e( 'Money saved', 'tasdora' ); ?></h2>
				<?php if ( $cost > 0 ) : ?>
					<p class="tasdora-big"><?php echo wp_kses_post( wc_price( $stopped * $cost ) ); ?></p>
					<p class="description">
						<?php
						/* translators: 1: number of orders, 2: cost per return. */
						echo esc_html( sprintf( __( '%1$s orders stopped before shipping × %2$s shipping both ways that you did not pay.', 'tasdora' ), number_format_i18n( $stopped ), wp_strip_all_tags( wc_price( $cost ) ) ) );
						?>
					</p>
				<?php else : ?>
					<p><?php esc_html_e( 'Tell Tasdora what a returned parcel costs you, and it shows how much the stopped orders saved.', 'tasdora' ); ?></p>
					<p><a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=advanced' ) ); ?>"><?php esc_html_e( 'Set the return cost', 'tasdora' ); ?></a></p>
				<?php endif; ?>
			</div>
			<div class="tasdora-card">
				<h2><?php esc_html_e( 'Waiting now', 'tasdora' ); ?></h2>
				<p class="tasdora-big"><?php echo esc_html( number_format_i18n( count( $waiting ) ) ); ?></p>
				<p class="description">
					<?php
					/* translators: %s: number of orders. */
					echo esc_html( sprintf( __( 'orders awaiting confirmation, %s of them for more than a day.', 'tasdora' ), number_format_i18n( count( $old ) ) ) );
					?>
				</p>
				<p><a class="button button-primary" href="<?php echo esc_url( self::orders_url( Tasdora_Statuses::UNCONFIRMED ) ); ?>"><?php esc_html_e( 'Open these orders', 'tasdora' ); ?></a></p>
			</div>
			<div class="tasdora-card">
				<h2><?php esc_html_e( 'High-risk orders', 'tasdora' ); ?></h2>
				<p class="tasdora-big"><?php echo esc_html( number_format_i18n( $t['high_risk'] ) ); ?></p>
				<p class="description"><?php esc_html_e( 'COD orders with a risk score of 60 or more in the last 30 days. They always wait for confirmation when "Ask high-risk customers" is on.', 'tasdora' ); ?></p>
			</div>
		</div>

		<div class="tasdora-card">
			<h2><?php esc_html_e( 'COD orders per day', 'tasdora' ); ?></h2>
			<div class="tasdora-chart" role="img" aria-label="<?php esc_attr_e( 'COD orders and confirmations per day for the last 30 days', 'tasdora' ); ?>">
				<?php foreach ( $daily as $day => $e ) : ?>
					<?php
					$cod  = isset( $e['cod'] ) ? (int) $e['cod'] : 0;
					$conf = ( isset( $e['confirmed_customer'] ) ? (int) $e['confirmed_customer'] : 0 ) + ( isset( $e['confirmed_store'] ) ? (int) $e['confirmed_store'] : 0 );
					/* translators: 1: date, 2: orders, 3: confirmed. */
					$tip = sprintf( __( '%1$s: %2$d orders, %3$d confirmed', 'tasdora' ), date_i18n( get_option( 'date_format' ), strtotime( $day ) ), $cod, $conf );
					?>
					<span class="tasdora-bar" title="<?php echo esc_attr( $tip ); ?>"><i style="height:<?php echo esc_attr( (string) round( 100 * $cod / $max ) ); ?>%"></i><b style="height:<?php echo esc_attr( (string) round( 100 * min( $conf, $cod ) / $max ) ); ?>%"></b></span>
				<?php endforeach; ?>
			</div>
			<p class="tasdora-legend"><span class="is-orders"></span> <?php esc_html_e( 'COD orders', 'tasdora' ); ?> <span class="is-confirmed"></span> <?php esc_html_e( 'Confirmed', 'tasdora' ); ?></p>
		</div>
		<?php
		self::checklist();
	}

	/**
	 * A short setup checklist while something important is not set up.
	 */
	private static function checklist() {
		$s     = Tasdora_Settings::all();
		$items = array(
			array( '' !== $s['store_whatsapp'], __( 'Add your WhatsApp number, so customers can confirm by WhatsApp.', 'tasdora' ), 'confirm' ),
			array( (float) $s['return_cost'] > 0, __( 'Enter what a returned parcel costs you, to see the money saved.', 'tasdora' ), 'advanced' ),
			array( '' !== trim( (string) $s['couriers'] ), __( 'Check your courier list.', 'tasdora' ), 'couriers' ),
		);
		$open  = array_filter(
			$items,
			function ( $i ) {
				return ! $i[0];
			}
		);
		if ( ! $open ) {
			return;
		}
		echo '<div class="tasdora-card"><h2>' . esc_html__( 'Finish setting up', 'tasdora' ) . '</h2><ul class="tasdora-checklist">';
		foreach ( $open as $i ) {
			echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE . '&tab=' . $i[2] ) ) . '">' . esc_html( $i[1] ) . '</a></li>';
		}
		echo '</ul></div>';
	}

	/**
	 * A switch (styled checkbox).
	 *
	 * @param string $key   Setting key.
	 * @param string $label Label.
	 * @param array  $s     Settings.
	 */
	private static function toggle( $key, $label, array $s ) {
		printf(
			'<label class="tasdora-switch"><input type="checkbox" name="%1$s" value="1" %2$s><span class="tasdora-switch__track" aria-hidden="true"></span>%3$s</label>',
			esc_attr( Tasdora_Settings::OPTION . '[' . $key . ']' ),
			checked( ! empty( $s[ $key ] ), true, false ),
			esc_html( $label )
		);
	}

	/**
	 * Checkboxes shown as chips, for a list setting.
	 *
	 * @param string $key     Setting key.
	 * @param array  $choices Value => label.
	 * @param array  $s       Settings.
	 * @param string $legend  Legend for screen readers.
	 */
	private static function chips( $key, array $choices, array $s, $legend ) {
		$current = array_map( 'strval', (array) $s[ $key ] );
		echo '<fieldset class="tasdora-chips"><legend class="screen-reader-text">' . esc_html( $legend ) . '</legend>';
		foreach ( $choices as $value => $label ) {
			printf(
				'<label class="tasdora-chip"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label>',
				esc_attr( Tasdora_Settings::OPTION . '[' . $key . ']' ),
				esc_attr( (string) $value ),
				checked( in_array( (string) $value, $current, true ), true, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * Radio buttons for "everywhere / only / except".
	 *
	 * @param string $key Setting key.
	 * @param array  $s   Settings.
	 * @param array  $labels Labels for all, only, except.
	 */
	private static function mode( $key, array $s, array $labels ) {
		echo '<fieldset class="tasdora-modes"><legend class="screen-reader-text">' . esc_html( $labels['all'] ) . '</legend>';
		foreach ( $labels as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s" value="%2$s" %3$s> %4$s</label>',
				esc_attr( Tasdora_Settings::OPTION . '[' . $key . ']' ),
				esc_attr( $value ),
				checked( $s[ $key ], $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
	}

	/**
	 * A money or number field.
	 *
	 * @param string $key   Setting key.
	 * @param string $id    Field ID.
	 * @param array  $s     Settings.
	 * @param string $unit  Unit after the field.
	 */
	private static function number( $key, $id, array $s, $unit = '' ) {
		printf(
			'<input type="number" id="%1$s" class="small-text" min="0" step="any" name="%2$s" value="%3$s"> %4$s',
			esc_attr( $id ),
			esc_attr( Tasdora_Settings::OPTION . '[' . $key . ']' ),
			esc_attr( (string) $s[ $key ] ),
			esc_html( '' !== $unit ? $unit : get_woocommerce_currency_symbol() )
		);
	}

	/**
	 * A settings tab.
	 *
	 * @param string $tab Tab.
	 */
	private static function settings_tab( $tab ) {
		$s = Tasdora_Settings::all();
		$o = Tasdora_Settings::OPTION;
		?>
		<form method="post" action="options.php" class="tasdora-form">
			<?php settings_fields( 'tasdora' ); ?>
			<input type="hidden" name="<?php echo esc_attr( $o . '[_tab]' ); ?>" value="<?php echo esc_attr( $tab ); ?>">
			<?php
			$method = 'tab_' . $tab;
			self::$method( $s, $o );
			?>
			<div class="tasdora-savebar"><?php submit_button( __( 'Save changes', 'tasdora' ), 'primary', 'submit', false ); ?></div>
		</form>
		<?php
	}

	/**
	 * Confirmation settings.
	 *
	 * @param array  $s Settings.
	 * @param string $o Option name.
	 */
	private static function tab_confirm( array $s, $o ) {
		?>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Order confirmation', 'tasdora' ); ?></h2>
			<p class="tasdora-intro"><?php esc_html_e( 'New cash on delivery orders wait in "Awaiting confirmation" until the customer confirms them with one tap – on the thank-you page, in the email, or by WhatsApp. Then they move to "Processing". You can also confirm after a phone call.', 'tasdora' ); ?></p>
			<div class="tasdora-stack">
				<?php self::toggle( 'confirm', __( 'Ask customers to confirm cash on delivery orders', 'tasdora' ), $s ); ?>
				<?php self::toggle( 'risk_confirm', __( 'Always ask high-risk customers to confirm, whatever the amount', 'tasdora' ), $s ); ?>
			</div>
			<div class="tasdora-fields">
				<p><label for="tasdora-confirm-min"><?php esc_html_e( 'Only for orders from', 'tasdora' ); ?></label> <?php self::number( 'confirm_min', 'tasdora-confirm-min', $s ); ?>
					<span class="description"><?php esc_html_e( '0 = every cash on delivery order.', 'tasdora' ); ?></span></p>
				<p><label for="tasdora-auto-cancel"><?php esc_html_e( 'Cancel unconfirmed orders after', 'tasdora' ); ?></label> <?php self::number( 'auto_cancel', 'tasdora-auto-cancel', $s, __( 'hours', 'tasdora' ) ); ?>
					<span class="description"><?php esc_html_e( 'The stock comes back. 0 = never.', 'tasdora' ); ?></span></p>
			</div>
		</div>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'WhatsApp', 'tasdora' ); ?></h2>
			<p><label class="tasdora-label" for="tasdora-store-wa"><?php esc_html_e( 'Your WhatsApp number', 'tasdora' ); ?></label>
				<input type="tel" id="tasdora-store-wa" class="regular-text" name="<?php echo esc_attr( $o . '[store_whatsapp]' ); ?>" value="<?php echo esc_attr( '' !== $s['store_whatsapp'] ? Tasdora_Phone::display( $s['store_whatsapp'] ) : '' ); ?>" placeholder="0300 1234567"></p>
			<p class="description"><?php esc_html_e( 'Optional. Adds a "Confirm on WhatsApp" button for customers who prefer to message you.', 'tasdora' ); ?></p>
			<p><label class="tasdora-label" for="tasdora-wa-message"><?php esc_html_e( 'Message asking to confirm', 'tasdora' ); ?></label>
				<textarea id="tasdora-wa-message" class="large-text" rows="3" name="<?php echo esc_attr( $o . '[wa_message]' ); ?>" placeholder="<?php echo esc_attr( Tasdora_Settings::default_wa_message() ); ?>"><?php echo esc_textarea( $s['wa_message'] ); ?></textarea></p>
			<p class="description"><?php esc_html_e( 'Used by "Ask on WhatsApp" in your orders. Placeholders: {name}, {order}, {total}, {site}, {link}. Write it in any language, for example Roman Urdu or Bangla. WhatsApp opens with the message ready; you press send.', 'tasdora' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Fake order protection settings.
	 *
	 * @param array  $s Settings.
	 * @param string $o Option name.
	 */
	private static function tab_protection( array $s, $o ) {
		$names     = WC()->countries ? WC()->countries->countries : array();
		$countries = array();
		foreach ( Tasdora_Phone::countries() as $code => $c ) {
			/* translators: 1: country name, 2: example number. */
			$countries[ $code ] = sprintf( __( '%1$s (%2$s)', 'tasdora' ), isset( $names[ $code ] ) ? $names[ $code ] : $code, $c['example'] );
		}
		?>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Mobile numbers', 'tasdora' ); ?></h2>
			<?php self::toggle( 'phone_check', __( 'Require a valid mobile number for orders to these countries', 'tasdora' ), $s ); ?>
			<?php self::chips( 'phone_countries', $countries, $s, __( 'Countries', 'tasdora' ) ); ?>
			<p class="description"><?php esc_html_e( 'Customers can type the number in any form: local, with spaces or dashes, or with the country code. Tasdora recognizes the same customer however the number was typed.', 'tasdora' ); ?></p>
		</div>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Limits and risky customers', 'tasdora' ); ?></h2>
			<div class="tasdora-fields">
				<p><label for="tasdora-daily"><?php esc_html_e( 'Orders per number per day', 'tasdora' ); ?></label>
					<input type="number" id="tasdora-daily" class="small-text" min="0" max="100" name="<?php echo esc_attr( $o . '[daily_limit]' ); ?>" value="<?php echo esc_attr( $s['daily_limit'] ); ?>">
					<span class="description"><?php esc_html_e( 'Stops someone from placing many orders with one number. 0 = no limit.', 'tasdora' ); ?></span></p>
				<p><label for="tasdora-risky"><?php esc_html_e( 'Customers who returned', 'tasdora' ); ?></label>
					<input type="number" id="tasdora-risky" class="small-text" min="0" max="50" name="<?php echo esc_attr( $o . '[risky_returns]' ); ?>" value="<?php echo esc_attr( $s['risky_returns'] ); ?>"> <?php esc_html_e( 'or more parcels:', 'tasdora' ); ?>
					<select name="<?php echo esc_attr( $o . '[risky_action]' ); ?>" aria-label="<?php esc_attr_e( 'What happens to these customers', 'tasdora' ); ?>">
						<?php foreach ( Tasdora_Settings::risky_actions() as $key => $label ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $s['risky_action'], $key ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select></p>
				<p><label for="tasdora-first-limit"><?php esc_html_e( 'A first order above', 'tasdora' ); ?></label> <?php self::number( 'first_order_limit', 'tasdora-first-limit', $s ); ?>
					<span class="description"><?php esc_html_e( 'raises the risk score. 0 = off.', 'tasdora' ); ?></span></p>
			</div>
			<p class="description"><?php esc_html_e( 'Mark refused parcels as "Returned" so they count. Every COD order gets a risk score from 0 to 100 with the reasons, in the order list and on the order screen.', 'tasdora' ); ?></p>
		</div>
		<div class="tasdora-card tasdora-grid-2">
			<div>
				<h2><label for="tasdora-block-phones"><?php esc_html_e( 'Blocked phone numbers', 'tasdora' ); ?></label></h2>
				<textarea id="tasdora-block-phones" class="large-text code" rows="5" name="<?php echo esc_attr( $o . '[block_phones]' ); ?>"><?php echo esc_textarea( implode( "\n", array_map( array( 'Tasdora_Phone', 'display' ), Tasdora_Settings::lines( 'block_phones' ) ) ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'One per line, in any format. You can also block a number from an order.', 'tasdora' ); ?></p>
			</div>
			<div>
				<h2><label for="tasdora-block-emails"><?php esc_html_e( 'Blocked email addresses', 'tasdora' ); ?></label></h2>
				<textarea id="tasdora-block-emails" class="large-text code" rows="5" name="<?php echo esc_attr( $o . '[block_emails]' ); ?>"><?php echo esc_textarea( $s['block_emails'] ); ?></textarea>
			</div>
		</div>
		<?php
	}

	/**
	 * COD fee and rules.
	 *
	 * @param array  $s Settings.
	 * @param string $o Option name.
	 */
	private static function tab_cod( array $s, $o ) {
		$states = Tasdora_Cod_Rules::state_choices();
		$modes  = array(
			'all'    => __( 'Everywhere', 'tasdora' ),
			'only'   => __( 'Only in the places below', 'tasdora' ),
			'except' => __( 'Everywhere except the places below', 'tasdora' ),
		);
		?>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Cash on delivery fee', 'tasdora' ); ?></h2>
			<p class="tasdora-intro"><?php esc_html_e( 'An extra charge for cash on delivery, added to the order total when the customer chooses it. Works with the classic and the block checkout.', 'tasdora' ); ?></p>
			<div class="tasdora-fields">
				<p><label for="tasdora-fee-type"><?php esc_html_e( 'Fee', 'tasdora' ); ?></label>
					<select id="tasdora-fee-type" name="<?php echo esc_attr( $o . '[fee_type]' ); ?>">
						<option value="none" <?php selected( $s['fee_type'], 'none' ); ?>><?php esc_html_e( 'No fee', 'tasdora' ); ?></option>
						<option value="fixed" <?php selected( $s['fee_type'], 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'tasdora' ); ?></option>
						<option value="percent" <?php selected( $s['fee_type'], 'percent' ); ?>><?php esc_html_e( 'Percentage of the order', 'tasdora' ); ?></option>
					</select>
					<label class="screen-reader-text" for="tasdora-fee-amount"><?php esc_html_e( 'Fee amount', 'tasdora' ); ?></label>
					<input type="number" id="tasdora-fee-amount" class="small-text" min="0" step="any" name="<?php echo esc_attr( $o . '[fee_amount]' ); ?>" value="<?php echo esc_attr( (string) $s['fee_amount'] ); ?>">
					<span class="description"><?php echo esc_html( get_woocommerce_currency_symbol() . ' / %' ); ?></span></p>
				<p><label for="tasdora-fee-label"><?php esc_html_e( 'Name on the order', 'tasdora' ); ?></label>
					<input type="text" id="tasdora-fee-label" class="regular-text" name="<?php echo esc_attr( $o . '[fee_label]' ); ?>" value="<?php echo esc_attr( $s['fee_label'] ); ?>" placeholder="<?php esc_attr_e( 'Cash on delivery fee', 'tasdora' ); ?>"></p>
				<p><label for="tasdora-fee-free"><?php esc_html_e( 'No fee for orders from', 'tasdora' ); ?></label> <?php self::number( 'fee_free_above', 'tasdora-fee-free', $s ); ?>
					<span class="description"><?php esc_html_e( '0 = always charge the fee.', 'tasdora' ); ?></span></p>
			</div>
		</div>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Order amount', 'tasdora' ); ?></h2>
			<div class="tasdora-fields">
				<p><label for="tasdora-cod-min"><?php esc_html_e( 'Cash on delivery from', 'tasdora' ); ?></label> <?php self::number( 'cod_min', 'tasdora-cod-min', $s ); ?>
					<label for="tasdora-cod-max"><?php esc_html_e( 'up to', 'tasdora' ); ?></label> <?php self::number( 'cod_max', 'tasdora-cod-max', $s ); ?>
					<span class="description"><?php esc_html_e( '0 = no limit. Outside these amounts customers must pay in advance.', 'tasdora' ); ?></span></p>
			</div>
		</div>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Delivery area', 'tasdora' ); ?></h2>
			<?php
			self::mode(
				'area_mode',
				$s,
				array(
					'all'    => __( 'Cash on delivery everywhere', 'tasdora' ),
					'only'   => __( 'Only in the places below', 'tasdora' ),
					'except' => __( 'Everywhere except the places below', 'tasdora' ),
				)
			);
			?>
			<div class="tasdora-grid-3">
				<p><label class="tasdora-label" for="tasdora-states"><?php esc_html_e( 'Provinces and states', 'tasdora' ); ?></label>
					<select id="tasdora-states" multiple size="8" class="tasdora-multi" name="<?php echo esc_attr( $o . '[area_states][]' ); ?>">
						<?php foreach ( $states as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( in_array( $value, (array) $s['area_states'], true ) ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<span class="description"><?php esc_html_e( 'Hold Ctrl (Cmd on a Mac) to choose several.', 'tasdora' ); ?></span></p>
				<p><label class="tasdora-label" for="tasdora-cities"><?php esc_html_e( 'Cities', 'tasdora' ); ?></label>
					<textarea id="tasdora-cities" class="large-text" rows="7" name="<?php echo esc_attr( $o . '[area_cities]' ); ?>" placeholder="Lahore&#10;Karachi&#10;Islamabad"><?php echo esc_textarea( $s['area_cities'] ); ?></textarea>
					<span class="description"><?php esc_html_e( 'One per line. Capital letters and accents do not matter.', 'tasdora' ); ?></span></p>
				<p><label class="tasdora-label" for="tasdora-postcodes"><?php esc_html_e( 'Postcodes', 'tasdora' ); ?></label>
					<textarea id="tasdora-postcodes" class="large-text code" rows="7" name="<?php echo esc_attr( $o . '[area_postcodes]' ); ?>" placeholder="54000&#10;750*&#10;44000...44999"><?php echo esc_textarea( $s['area_postcodes'] ); ?></textarea>
					<span class="description"><?php esc_html_e( 'One per line. Use * as a wildcard or 44000...44999 for a range.', 'tasdora' ); ?></span></p>
			</div>
		</div>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Delivery method', 'tasdora' ); ?></h2>
			<?php
			self::mode(
				'ship_mode',
				$s,
				array(
					'all'    => __( 'With every delivery method', 'tasdora' ),
					'only'   => __( 'Only with the methods below', 'tasdora' ),
					'except' => __( 'Not with the methods below', 'tasdora' ),
				)
			);
			self::chips( 'ship_methods', Tasdora_Cod_Rules::shipping_choices(), $s, __( 'Delivery methods', 'tasdora' ) );
			?>
		</div>
		<div class="tasdora-card tasdora-grid-2">
			<div>
				<h2><?php esc_html_e( 'No cash on delivery for these products', 'tasdora' ); ?></h2>
				<?php
				$cats = Tasdora_Cod_Rules::category_choices();
				if ( $cats ) {
					self::chips( 'no_categories', $cats, $s, __( 'Product categories', 'tasdora' ) );
				} else {
					echo '<p class="description">' . esc_html__( 'You have no product categories yet.', 'tasdora' ) . '</p>';
				}
				?>
				<p class="description"><?php esc_html_e( 'When the cart has a product from one of these categories.', 'tasdora' ); ?></p>
			</div>
			<div>
				<h2><?php esc_html_e( 'No cash on delivery for these customers', 'tasdora' ); ?></h2>
				<?php self::chips( 'no_roles', Tasdora_Cod_Rules::role_choices(), $s, __( 'Customer roles', 'tasdora' ) ); ?>
			</div>
		</div>
		<?php
		unset( $modes );
	}

	/**
	 * Couriers and tracking.
	 *
	 * @param array  $s Settings.
	 * @param string $o Option name.
	 */
	private static function tab_couriers( array $s, $o ) {
		?>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Couriers', 'tasdora' ); ?></h2>
			<p class="tasdora-intro">
				<?php
				/* translators: %s: shortcode. */
				printf( esc_html__( 'Choose the courier and tracking number on each order, or import them from a file. Customers see them in their account and in emails. Put %s on a page for a tracking page with order number and phone.', 'tasdora' ), '<code>[tasdora_tracking]</code>' );
				?>
			</p>
			<p class="tasdora-preset">
				<label for="tasdora-preset"><?php esc_html_e( 'Start from the couriers of', 'tasdora' ); ?></label>
				<select id="tasdora-preset">
					<?php foreach ( Tasdora_Couriers::presets() as $code => $p ) : ?>
						<option value="<?php echo esc_attr( $code ); ?>" <?php selected( Tasdora_Phone::store_country(), $code ); ?>><?php echo esc_html( $p['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<button type="button" class="button" id="tasdora-preset-apply" data-confirm="<?php esc_attr_e( 'Replace the current courier list?', 'tasdora' ); ?>"><?php esc_html_e( 'Use this list', 'tasdora' ); ?></button>
			</p>
			<p><label class="tasdora-label" for="tasdora-couriers"><?php esc_html_e( 'Courier list', 'tasdora' ); ?></label>
				<textarea id="tasdora-couriers" class="large-text code" rows="10" name="<?php echo esc_attr( $o . '[couriers]' ); ?>"><?php echo esc_textarea( '' !== trim( $s['couriers'] ) ? $s['couriers'] : Tasdora_Couriers::default_list() ); ?></textarea></p>
			<p class="description"><?php esc_html_e( 'One courier per line: Name | tracking page. If the courier has a tracking address with the number in it, write {number} where the number goes, for example https://example.com/track?cn={number}. Without {number}, customers open the page and enter the number.', 'tasdora' ); ?></p>
		</div>
		<div class="tasdora-card">
			<h2><label for="tasdora-wa-shipped"><?php esc_html_e( 'WhatsApp message when an order is shipped', 'tasdora' ); ?></label></h2>
			<textarea id="tasdora-wa-shipped" class="large-text" rows="3" name="<?php echo esc_attr( $o . '[wa_shipped_message]' ); ?>" placeholder="<?php echo esc_attr( Tasdora_Settings::default_wa_shipped_message() ); ?>"><?php echo esc_textarea( $s['wa_shipped_message'] ); ?></textarea>
			<p class="description"><?php esc_html_e( 'Used by "Send tracking on WhatsApp" on shipped orders. Placeholders: {name}, {order}, {courier}, {tracking}, {track} (the tracking link), {site}.', 'tasdora' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Advanced settings.
	 *
	 * @param array  $s Settings.
	 * @param string $o Option name.
	 */
	private static function tab_advanced( array $s, $o ) {
		?>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Cost of a returned parcel', 'tasdora' ); ?></h2>
			<p><label for="tasdora-return-cost"><?php esc_html_e( 'Shipping both ways for a refused parcel', 'tasdora' ); ?></label> <?php self::number( 'return_cost', 'tasdora-return-cost', $s ); ?></p>
			<p class="description"><?php esc_html_e( 'Only used on the dashboard, to show how much the stopped orders saved.', 'tasdora' ); ?></p>
		</div>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'When deleting the plugin', 'tasdora' ); ?></h2>
			<?php self::toggle( 'delete_on_remove', __( 'Also delete the settings and the dashboard counts. Order statuses and tracking numbers stay with your orders.', 'tasdora' ), $s ); ?>
		</div>
		<?php
		unset( $o );
	}

	/**
	 * Plugins screen link.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Dashboard', 'tasdora' ) . '</a>' );
		return $links;
	}
}
