<?php
/**
 * Users list table.
 *
 * @package CleanupForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Paged table of users matching the cleanup filters.
 */
class CFW_Users_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cfw-user',
				'plural'   => 'cfw-users',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Columns.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'         => '<input type="checkbox" />',
			'username'   => __( 'Username', 'cleanup-for-woocommerce' ),
			'email'      => __( 'Email', 'cleanup-for-woocommerce' ),
			'roles'      => __( 'Roles', 'cleanup-for-woocommerce' ),
			'registered' => __( 'Registered', 'cleanup-for-woocommerce' ),
			'orders'     => __( 'Orders placed', 'cleanup-for-woocommerce' ),
			'last_login' => __( 'Last login', 'cleanup-for-woocommerce' ),
			'last_order' => __( 'Last order', 'cleanup-for-woocommerce' ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array( 'delete' => __( 'Delete selected users', 'cleanup-for-woocommerce' ) );
	}

	/**
	 * Fetch the rows for the current page.
	 */
	public function prepare_items() {
		$per_page = CFW_Admin::per_page();
		$filters  = CFW_Admin::user_filters();
		$total    = CFW_Users::count( $filters );

		$this->items = CFW_Users::query( $filters, $this->get_pagenum(), $per_page );

		$this->_column_headers = array( $this->get_columns(), array(), array() );

		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
				'total_pages' => ceil( $total / $per_page ),
			)
		);
	}

	/**
	 * Checkbox column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		if ( ! CFW_Users::is_deletable( $item->ID ) ) {
			return '';
		}

		return sprintf( '<input type="checkbox" name="cfw_users[]" value="%d" />', (int) $item->ID );
	}

	/**
	 * Username column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_username( $item ) {
		$actions = array();
		$user    = get_userdata( $item->ID );

		if ( $user ) {
			$actions['edit'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( get_edit_user_link( $item->ID ) ),
				esc_html__( 'Edit', 'cleanup-for-woocommerce' )
			);
		}

		if ( CFW_Users::is_deletable( $item->ID ) ) {
			$filters = CFW_Admin::user_filters();

			$actions['delete'] = sprintf(
				'<a href="%s" class="submitdelete" data-cfw-confirm="%s">%s</a>',
				esc_url(
					CFW_Admin::row_action_url(
						'cfw-users',
						'bulk-cfw-users',
						'delete',
						'cfw_users[]',
						$item->ID,
						array(
							'cfw_max_orders'      => (int) $filters['max_orders'],
							'cfw_last_login_days' => (int) $filters['last_login_days'],
							'cfw_last_order_days' => (int) $filters['last_order_days'],
						)
					)
				),
				esc_attr__( 'Delete this user permanently? Their orders will be kept and anonymized.', 'cleanup-for-woocommerce' ),
				esc_html__( 'Delete', 'cleanup-for-woocommerce' )
			);
		}

		return esc_html( $item->user_login ) . $this->row_actions( $actions );
	}

	/**
	 * Email column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_email( $item ) {
		return esc_html( $item->user_email );
	}

	/**
	 * Roles column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_roles( $item ) {
		$user = get_userdata( $item->ID );

		if ( ! $user || empty( $user->roles ) ) {
			return esc_html__( 'None', 'cleanup-for-woocommerce' );
		}

		$wp_roles = wp_roles();
		$roles    = array();

		foreach ( $user->roles as $role ) {
			$roles[] = isset( $wp_roles->role_names[ $role ] )
				? translate_user_role( $wp_roles->role_names[ $role ] )
				: $role;
		}

		return esc_html( implode( ', ', $roles ) );
	}

	/**
	 * Registration date column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_registered( $item ) {
		return esc_html( $item->user_registered );
	}

	/**
	 * Order count column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_orders( $item ) {
		return esc_html( number_format_i18n( (int) $item->orders_count ) );
	}

	/**
	 * Last login column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_last_login( $item ) {
		return esc_html( CFW_Users::format_last_login( $item->last_active ) );
	}

	/**
	 * Last order column.
	 *
	 * @param object $item Row.
	 * @return string
	 */
	protected function column_last_order( $item ) {
		return esc_html( CFW_Users::format_last_order( $item->last_order_gmt ) );
	}

	/**
	 * Fallback column.
	 *
	 * @param object $item        Row.
	 * @param string $column_name Column name.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return '';
	}

	/**
	 * Shown when there are no matching users.
	 */
	public function no_items() {
		esc_html_e( 'No users match the current filters.', 'cleanup-for-woocommerce' );
	}
}
