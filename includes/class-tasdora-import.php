<?php
/**
 * Tracking number import.
 *
 * @package Tasdora
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds courier and tracking numbers to many orders at once from a CSV file, for example the
 * booking sheet a courier portal gives you: order number, courier, tracking number.
 */
class Tasdora_Import {

	const MAX_ROWS  = 500;
	const MAX_BYTES = 1048576;
	const RESULT    = 'tasdora_import_result_';

	/**
	 * The import tab.
	 */
	public static function page() {
		$result = get_transient( self::RESULT . get_current_user_id() );
		if ( is_array( $result ) ) {
			delete_transient( self::RESULT . get_current_user_id() );
			self::result( $result );
		}
		?>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'Import tracking numbers', 'tasdora' ); ?></h2>
			<p class="tasdora-intro"><?php esc_html_e( 'Booked many parcels in your courier\'s portal? Upload a CSV file with one parcel per line, and Tasdora adds the courier and tracking number to each order.', 'tasdora' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="tasdora-import">
				<input type="hidden" name="action" value="tasdora_import">
				<?php wp_nonce_field( 'tasdora_import', 'tasdora_import_nonce' ); ?>
				<p><label class="tasdora-label" for="tasdora-file"><?php esc_html_e( 'CSV file', 'tasdora' ); ?></label>
					<input type="file" id="tasdora-file" name="tasdora_file" accept=".csv,text/csv" required></p>
				<p><label class="tasdora-label" for="tasdora-default-courier"><?php esc_html_e( 'Courier when the file has none', 'tasdora' ); ?></label>
					<select id="tasdora-default-courier" name="tasdora_default_courier">
						<option value=""><?php esc_html_e( '— Choose —', 'tasdora' ); ?></option>
						<?php foreach ( Tasdora_Couriers::all() as $key => $courier ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $courier['name'] ); ?></option>
						<?php endforeach; ?>
					</select></p>
				<p><label class="tasdora-switch"><input type="checkbox" name="tasdora_mark_shipped" value="1" checked><span class="tasdora-switch__track" aria-hidden="true"></span><?php esc_html_e( 'Mark the orders as shipped and email the customers', 'tasdora' ); ?></label></p>
				<?php submit_button( __( 'Import', 'tasdora' ), 'primary', 'submit', false ); ?>
			</form>
		</div>
		<div class="tasdora-card">
			<h2><?php esc_html_e( 'File format', 'tasdora' ); ?></h2>
			<p><?php esc_html_e( 'Columns: order number, courier, tracking number. A first line with column names is skipped. The courier column may be left out when you choose a courier above. Up to 500 lines per file.', 'tasdora' ); ?></p>
<pre class="tasdora-sample">order,courier,tracking
1052,TCS,77412563201
1053,Leopards,KI7520145638
1054,,PX10023987</pre>
		</div>
		<?php
	}

	/**
	 * Shows the result of the last import.
	 *
	 * @param array $r done, skipped, rows.
	 */
	private static function result( array $r ) {
		$class = $r['done'] ? 'notice-success' : 'notice-warning';
		/* translators: 1: orders updated, 2: lines skipped. */
		echo '<div class="notice ' . esc_attr( $class ) . '"><p>' . esc_html( sprintf( __( 'Tracking added to %1$d orders. %2$d lines skipped.', 'tasdora' ), $r['done'], $r['skipped'] ) ) . '</p></div>';
		if ( empty( $r['rows'] ) ) {
			return;
		}
		echo '<div class="tasdora-card"><h2>' . esc_html__( 'Lines that need a look', 'tasdora' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Line', 'tasdora' ) . '</th><th>' . esc_html__( 'Order', 'tasdora' ) . '</th><th>' . esc_html__( 'Problem', 'tasdora' ) . '</th></tr></thead><tbody>';
		foreach ( $r['rows'] as $row ) {
			echo '<tr><td>' . esc_html( (string) $row[0] ) . '</td><td>' . esc_html( (string) $row[1] ) . '</td><td>' . esc_html( (string) $row[2] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Finds the courier key from a name in the file ("TCS", "tcs", "Leopards Courier").
	 *
	 * @param string $name Name.
	 * @return string Key or "".
	 */
	public static function courier_key( $name ) {
		$name = sanitize_title( $name );
		if ( '' === $name ) {
			return '';
		}
		$all = Tasdora_Couriers::all();
		if ( isset( $all[ $name ] ) ) {
			return $name;
		}
		foreach ( array_keys( $all ) as $key ) {
			if ( 0 === strpos( $name, $key ) || 0 === strpos( $key, $name ) ) {
				return $key;
			}
		}
		return '';
	}

	/**
	 * Finds an order by the number customers see (which may differ from the ID).
	 *
	 * @param string $number Order number.
	 * @return WC_Order|null
	 */
	public static function find_order( $number ) {
		$number = ltrim( trim( (string) $number ), '#' );
		if ( '' === $number ) {
			return null;
		}
		/**
		 * Filters the order ID for an order number from the import file. Plugins that change
		 * order numbers can map them here.
		 *
		 * @param int    $order_id Order ID (0 = not found yet).
		 * @param string $number   Order number from the file.
		 */
		$id    = (int) apply_filters( 'tasdora_import_order_id', ctype_digit( $number ) ? (int) $number : 0, $number );
		$order = $id ? wc_get_order( $id ) : false;
		return $order instanceof WC_Order && ! $order instanceof WC_Order_Refund ? $order : null;
	}

	/**
	 * Applies the rows of a file.
	 *
	 * @param array  $rows    Rows (arrays of cells).
	 * @param string $fallback  Courier key when a row has none.
	 * @param bool   $ship    Whether to mark the orders as shipped.
	 * @return array done, skipped, rows (problems: line, order, text).
	 */
	public static function apply( array $rows, $fallback, $ship ) {
		$done     = 0;
		$problems = array();
		$line     = 0;
		foreach ( $rows as $cells ) {
			++$line;
			$cells = array_map( 'trim', array_map( 'strval', (array) $cells ) );
			if ( ! array_filter( $cells, 'strlen' ) ) {
				continue;
			}
			if ( 1 === $line && ! preg_match( '/\d/', $cells[0] ) ) {
				continue; // Column names.
			}
			if ( count( $cells ) >= 3 ) {
				list( $number, $courier_name, $tracking ) = $cells;
			} else {
				$number       = $cells[0];
				$courier_name = '';
				$tracking     = isset( $cells[1] ) ? $cells[1] : '';
			}
			$order = self::find_order( $number );
			if ( ! $order ) {
				$problems[] = array( $line, $number, __( 'No order with this number.', 'tasdora' ) );
				continue;
			}
			$courier = '' !== $courier_name ? self::courier_key( $courier_name ) : $fallback;
			if ( '' === $courier ) {
				$problems[] = array( $line, $number, '' !== $courier_name ? __( 'Courier not in your courier list.', 'tasdora' ) : __( 'No courier.', 'tasdora' ) );
				continue;
			}
			if ( '' === preg_replace( '/[^A-Za-z0-9\-]/', '', $tracking ) ) {
				$problems[] = array( $line, $number, __( 'No tracking number.', 'tasdora' ) );
				continue;
			}
			Tasdora_Tracking::set( $order, $courier, $tracking );
			if ( $ship && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
				$order->update_status( Tasdora_Statuses::SHIPPED, __( 'Handed to the courier (imported).', 'tasdora' ) );
			} else {
				$order->save();
			}
			++$done;
		}
		return array(
			'done'    => $done,
			'skipped' => count( $problems ),
			'rows'    => array_slice( $problems, 0, 100 ),
		);
	}

	/**
	 * Handles the upload.
	 */
	public static function handle() {
		check_admin_referer( 'tasdora_import', 'tasdora_import_nonce' );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'tasdora' ), 403 );
		}
		$back  = admin_url( 'admin.php?page=' . Tasdora_Admin::PAGE . '&tab=import' );
		$error = '';
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the temporary path and size are used; the file is read as data.
		$file = isset( $_FILES['tasdora_file'] ) && is_array( $_FILES['tasdora_file'] ) ? $_FILES['tasdora_file'] : array();
		$tmp  = isset( $file['tmp_name'] ) ? (string) $file['tmp_name'] : '';
		$name = isset( $file['name'] ) ? sanitize_file_name( (string) $file['name'] ) : '';
		if ( empty( $file ) || ! empty( $file['error'] ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			$error = __( 'Please choose a CSV file.', 'tasdora' );
		} elseif ( (int) $file['size'] > self::MAX_BYTES ) {
			$error = __( 'The file is larger than 1 MB.', 'tasdora' );
		} elseif ( 'csv' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			$error = __( 'Please upload a .csv file.', 'tasdora' );
		}
		$rows = array();
		if ( '' === $error ) {
			$text = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading an uploaded file.
			$text = preg_replace( '/^\xEF\xBB\xBF/', '', $text );
			foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
				if ( count( $rows ) >= self::MAX_ROWS + 1 ) {
					break;
				}
				$delimiter = substr_count( $line, ';' ) > substr_count( $line, ',' ) ? ';' : ',';
				$rows[]    = str_getcsv( $line, $delimiter, '"', '\\' );
			}
		}
		if ( '' !== $error ) {
			add_settings_error( 'tasdora', 'tasdora_import', $error );
			set_transient( 'settings_errors', get_settings_errors(), 30 );
			wp_safe_redirect( add_query_arg( 'settings-updated', 'false', $back ) );
			exit;
		}
		$fallback = isset( $_POST['tasdora_default_courier'] ) ? sanitize_title( wp_unslash( $_POST['tasdora_default_courier'] ) ) : '';
		$fallback = isset( Tasdora_Couriers::all()[ $fallback ] ) ? $fallback : '';
		$result   = self::apply( $rows, $fallback, ! empty( $_POST['tasdora_mark_shipped'] ) );
		set_transient( self::RESULT . get_current_user_id(), $result, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( $back );
		exit;
	}
}
