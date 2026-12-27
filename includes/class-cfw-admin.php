<?php
/**
 * Admin pages, actions and CSV export.
 *
 * @package CleanupForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin UI.
 */
class CFW_Admin {

	const CAPABILITY       = 'manage_woocommerce';
	const DEFAULT_PER_PAGE = 20;

	/**
	 * Hook into WordPress.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_post_cfw_export_users', array( __CLASS__, 'export_users' ) );
		add_action( 'admin_post_cfw_export_orders', array( __CLASS__, 'export_orders' ) );
	}

	/**
	 * Register the admin pages.
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'Store Cleanup', 'cleanup-for-woocommerce' ),
			__( 'Store Cleanup', 'cleanup-for-woocommerce' ),
			self::CAPABILITY,
			'cfw-users',
			array( __CLASS__, 'render_users_page' ),
			'dashicons-trash'
		);

		add_submenu_page(
			'cfw-users',
			__( 'Cleanup Users', 'cleanup-for-woocommerce' ),
			__( 'Users', 'cleanup-for-woocommerce' ),
			self::CAPABILITY,
			'cfw-users',
			array( __CLASS__, 'render_users_page' )
		);

		add_submenu_page(
			'cfw-users',
			__( 'Cleanup Orders', 'cleanup-for-woocommerce' ),
			__( 'Orders', 'cleanup-for-woocommerce' ),
			self::CAPABILITY,
			'cfw-orders',
			array( __CLASS__, 'render_orders_page' )
		);
	}

	/**
	 * Load the confirm dialog script on plugin pages only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue_assets( $hook_suffix ) {
		$screen = get_current_screen();

		if ( ! $screen || false === strpos( (string) $screen->id, 'cfw-' ) ) {
			return;
		}

		wp_enqueue_script(
			'cfw-admin',
			plugins_url( 'assets/admin.js', CFW_FILE ),
			array(),
			CFW_VERSION,
			true
		);
	}

	/**
	 * Users page.
	 */
	public static function render_users_page() {
		self::check_access();

		$filters = self::user_filters();

		if ( 'delete' === self::current_action() ) {
			check_admin_referer( 'bulk-cfw-users' );
			$deleted = CFW_Users::delete( self::selected_ids( 'cfw_users' ), $filters );

			wp_safe_redirect( self::users_url( $filters, array( 'cfw_deleted' => $deleted ) ) );
			exit;
		}

		require_once CFW_PATH . 'includes/class-cfw-users-list-table.php';

		$table = new CFW_Users_List_Table();
		$table->prepare_items();

		include CFW_PATH . 'includes/views/users.php';
	}

	/**
	 * Orders page.
	 */
	public static function render_orders_page() {
		self::check_access();

		$days = self::order_days();

		if ( 'delete' === self::current_action() ) {
			check_admin_referer( 'bulk-cfw-orders' );
			$deleted = CFW_Orders::delete( self::selected_ids( 'cfw_orders' ) );

			wp_safe_redirect( self::orders_url( $days, array( 'cfw_deleted' => $deleted ) ) );
			exit;
		}

		if ( 'anonymize' === self::current_action() ) {
			check_admin_referer( 'bulk-cfw-orders' );
			$anonymized = CFW_Orders::anonymize( self::selected_ids( 'cfw_orders' ) );

			wp_safe_redirect( self::orders_url( $days, array( 'cfw_anonymized' => $anonymized ) ) );
			exit;
		}

		require_once CFW_PATH . 'includes/class-cfw-orders-list-table.php';

		$table = new CFW_Orders_List_Table();
		$table->prepare_items();

		include CFW_PATH . 'includes/views/orders.php';
	}

	/**
	 * Export the filtered users as CSV.
	 */
	public static function export_users() {
		self::check_access();
		check_admin_referer( 'cfw_export_users' );

		self::stream_csv(
			'cfw-users-' . gmdate( 'Y-m-d' ) . '.csv',
			CFW_Users::get_export_columns(),
			CFW_Users::get_export_rows( self::user_filters() )
		);
	}

	/**
	 * Export the filtered orders as CSV.
	 */
	public static function export_orders() {
		self::check_access();
		check_admin_referer( 'cfw_export_orders' );

		self::stream_csv(
			'cfw-orders-' . gmdate( 'Y-m-d' ) . '.csv',
			CFW_Orders::get_export_columns(),
			CFW_Orders::get_export_rows( self::order_days() )
		);
	}

	/**
	 * Sanitized user filters from the request.
	 *
	 * Read-only filtering, so no nonce is required.
	 *
	 * @return array
	 */
	public static function user_filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filters = CFW_Users::normalize(
			array(
				'max_orders'      => isset( $_GET['cfw_max_orders'] ) ? sanitize_text_field( wp_unslash( $_GET['cfw_max_orders'] ) ) : 0,
				'last_login_days' => isset( $_GET['cfw_last_login_days'] ) ? sanitize_text_field( wp_unslash( $_GET['cfw_last_login_days'] ) ) : 0,
				'last_order_days' => isset( $_GET['cfw_last_order_days'] ) ? sanitize_text_field( wp_unslash( $_GET['cfw_last_order_days'] ) ) : 0,
				'exclude_roles'   => isset( $_GET['cfw_exclude_roles'] ) ? (array) wp_unslash( $_GET['cfw_exclude_roles'] ) : array(), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in CFW_Users::normalize().
				'reassign_user'   => isset( $_GET['cfw_reassign_user'] ) ? absint( wp_unslash( $_GET['cfw_reassign_user'] ) ) : 0,
			)
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$filters['reassign_user'] = CFW_Users::reassign_user( $filters['reassign_user'] );

		return $filters;
	}

	/**
	 * Query arguments that keep the current user filters.
	 *
	 * @param array $filters Filters.
	 * @return array
	 */
	public static function user_filter_args( array $filters ) {
		$args = array(
			'cfw_max_orders'      => (int) $filters['max_orders'],
			'cfw_last_login_days' => (int) $filters['last_login_days'],
			'cfw_last_order_days' => (int) $filters['last_order_days'],
			'cfw_reassign_user'   => (int) $filters['reassign_user'],
		);

		if ( $filters['exclude_roles'] ) {
			$args['cfw_exclude_roles'] = $filters['exclude_roles'];
		}

		return $args;
	}

	/**
	 * Sanitized order age filter from the request.
	 *
	 * @return int Days.
	 */
	public static function order_days() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days = isset( $_GET['cfw_days'] ) ? absint( wp_unslash( $_GET['cfw_days'] ) ) : 365;

		return max( 1, $days );
	}

	/**
	 * Sanitized number of rows per page from the request.
	 *
	 * Read-only viewing preference, so no nonce is required.
	 *
	 * @return int Between 1 and CFW_MAX_PER_PAGE.
	 */
	public static function per_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = isset( $_GET['cfw_per_page'] ) ? absint( wp_unslash( $_GET['cfw_per_page'] ) ) : 0;

		if ( $per_page < 1 ) {
			$per_page = self::DEFAULT_PER_PAGE;
		}

		return min( $per_page, CFW_MAX_PER_PAGE );
	}

	/**
	 * Row counts offered in the rows per page selector.
	 *
	 * @return int[]
	 */
	public static function per_page_options() {
		$options = array( self::DEFAULT_PER_PAGE, 50, 100, 200, CFW_MAX_PER_PAGE );
		$current = self::per_page();

		if ( ! in_array( $current, $options, true ) ) {
			$options[] = $current;
			sort( $options );
		}

		return $options;
	}

	/**
	 * Query arguments that keep a non-default row count across pages.
	 *
	 * @return array
	 */
	private static function per_page_args() {
		$per_page = self::per_page();

		return self::DEFAULT_PER_PAGE === $per_page ? array() : array( 'cfw_per_page' => $per_page );
	}

	/**
	 * URL of the users page for the given filters.
	 *
	 * @param array $filters  Filters.
	 * @param array $extra    Extra query arguments.
	 * @param int   $paged    Page number.
	 * @return string
	 */
	public static function users_url( array $filters, array $extra = array(), $paged = 1 ) {
		$args = array_merge(
			array( 'page' => 'cfw-users' ) + self::user_filter_args( $filters ),
			self::per_page_args(),
			$paged > 1 ? array( 'paged' => (int) $paged ) : array(),
			$extra
		);

		return add_query_arg( self::encode_args( $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * URL-encode query arguments, including list values.
	 *
	 * @param array $args Query arguments.
	 * @return array
	 */
	private static function encode_args( array $args ) {
		return array_map(
			static function ( $value ) {
				return is_array( $value ) ? array_map( 'rawurlencode', $value ) : rawurlencode( $value );
			},
			$args
		);
	}

	/**
	 * URL of the orders page for the given age.
	 *
	 * @param int   $days  Age in days.
	 * @param array $extra Extra query arguments.
	 * @param int   $paged Page number.
	 * @return string
	 */
	public static function orders_url( $days, array $extra = array(), $paged = 1 ) {
		$args = array_merge(
			array(
				'page'     => 'cfw-orders',
				'cfw_days' => max( 1, (int) $days ),
			),
			self::per_page_args(),
			$paged > 1 ? array( 'paged' => (int) $paged ) : array(),
			$extra
		);

		return add_query_arg( self::encode_args( $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Nonced admin-post URL for a CSV export.
	 *
	 * @param string $action Export action.
	 * @param array  $args   Query arguments for the export.
	 * @return string
	 */
	public static function export_url( $action, array $args ) {
		$args['action'] = $action;

		return wp_nonce_url( add_query_arg( self::encode_args( $args ), admin_url( 'admin-post.php' ) ), $action );
	}

	/**
	 * URL that runs an action on a single row.
	 *
	 * @param string $page   Page slug.
	 * @param string $nonce  Nonce action.
	 * @param string $action Action name.
	 * @param string $key    Request key holding the IDs.
	 * @param int    $id     Object ID.
	 * @param array  $args   Extra query arguments to keep.
	 * @return string
	 */
	public static function row_action_url( $page, $nonce, $action, $key, $id, array $args = array() ) {
		$args = array_merge(
			$args,
			self::per_page_args(),
			array(
				'page'   => $page,
				'action' => $action,
				$key     => $id,
			)
		);

		return wp_nonce_url( add_query_arg( self::encode_args( $args ), admin_url( 'admin.php' ) ), $nonce );
	}

	/**
	 * Verify the current user may use the plugin pages.
	 */
	private static function check_access() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to access this page.', 'cleanup-for-woocommerce' ), 403 );
		}
	}

	/**
	 * Requested bulk or row action.
	 *
	 * WP_List_Table posts the top bulk dropdown as `action` and the bottom one as `action2`.
	 *
	 * @return string
	 */
	private static function current_action() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by the caller.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by the caller.
		$action2 = isset( $_REQUEST['action2'] ) ? sanitize_key( wp_unslash( $_REQUEST['action2'] ) ) : '';

		if ( '' === $action || '-1' === $action ) {
			return '-1' === $action2 ? '' : $action2;
		}

		return $action;
	}

	/**
	 * Requested object IDs.
	 *
	 * @param string $key Request key.
	 * @return int[]
	 */
	private static function selected_ids( $key ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by the caller.
		$ids = wp_parse_id_list( wp_unslash( $_REQUEST[ $key ] ?? array() ) );

		return array_filter( $ids );
	}

	/**
	 * Send rows as a CSV download.
	 *
	 * @param string  $filename File name.
	 * @param array[] $columns  Header row.
	 * @param array[] $rows     Rows.
	 */
	private static function stream_csv( $filename, array $columns, array $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );

		$output = fopen( 'php://output', 'w' );

		fputcsv( $output, $columns, ',', '"', '' );

		foreach ( $rows as $row ) {
			fputcsv( $output, $row, ',', '"', '' );
		}

		fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Streaming to php://output.
		exit;
	}
}
