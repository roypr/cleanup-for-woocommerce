<?php
/**
 * User lookups and deletion.
 *
 * @package CleanupForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * User helpers.
 */
class CFW_Users {

	/**
	 * Sanitize the filter arguments.
	 *
	 * @param array $args Raw arguments.
	 * @return array
	 */
	public static function normalize( array $args ) {
		return array(
			'max_orders'      => isset( $args['max_orders'] ) ? absint( $args['max_orders'] ) : 0,
			'last_login_days' => isset( $args['last_login_days'] ) ? absint( $args['last_login_days'] ) : 0,
			'last_order_days' => isset( $args['last_order_days'] ) ? absint( $args['last_order_days'] ) : 0,
			'exclude_roles'   => self::sanitize_roles( $args['exclude_roles'] ?? array() ),
			'reassign_user'   => isset( $args['reassign_user'] ) ? absint( $args['reassign_user'] ) : 0,
		);
	}

	/**
	 * Roles offered in the role filter, keyed by role slug.
	 *
	 * @return array<string, string> Localized role names.
	 */
	public static function role_options() {
		$roles = array();

		foreach ( wp_roles()->role_names as $role => $name ) {
			$roles[ $role ] = translate_user_role( $name );
		}

		return $roles;
	}

	/**
	 * Users that can receive the content of a deleted user, keyed by user ID.
	 *
	 * The current user is always offered, so a deletion never has to drop content.
	 *
	 * @return array<int, string>
	 */
	public static function reassign_options() {
		$options = array();

		$admins = get_users(
			array(
				'capability' => 'manage_options',
				'orderby'    => 'display_name',
				'number'     => 100,
			)
		);

		foreach ( $admins as $admin ) {
			$options[ (int) $admin->ID ] = $admin->display_name . ' (' . $admin->user_login . ')';
		}

		$current = wp_get_current_user();

		if ( $current->exists() && ! isset( $options[ $current->ID ] ) ) {
			$options = array( (int) $current->ID => $current->display_name . ' (' . $current->user_login . ')' ) + $options;
		}

		return $options;
	}

	/**
	 * Resolve the user that receives the content of the deleted users.
	 *
	 * @param int $user_id Requested user ID.
	 * @return int A valid target ID, or 0 when none is available.
	 */
	public static function reassign_user( $user_id = 0 ) {
		$options = self::reassign_options();
		$user_id = absint( $user_id );

		if ( isset( $options[ $user_id ] ) ) {
			return $user_id;
		}

		$current = get_current_user_id();

		if ( isset( $options[ $current ] ) ) {
			return $current;
		}

		return (int) array_key_first( $options );
	}

	/**
	 * Count users matching the filters.
	 *
	 * @param array $args Filter arguments.
	 * @return int
	 */
	public static function count( array $args ) {
		global $wpdb;

		$query = self::build_query( self::normalize( $args ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Query is built by build_query() with placeholders only.
		return (int) $wpdb->get_var( $wpdb->prepare( $query['count'], $query['params'] ) );
	}

	/**
	 * Get one page of matching users.
	 *
	 * @param array $args     Filter arguments.
	 * @param int   $paged    Page number.
	 * @param int   $per_page Items per page, -1 for all. Capped at CFW_MAX_PER_PAGE.
	 * @return object[] Rows with ID, user_login, user_email, user_registered, orders_count, last_order_gmt, last_active.
	 */
	public static function query( array $args, $paged = 1, $per_page = 20 ) {
		global $wpdb;

		$query    = self::build_query( self::normalize( $args ) );
		$per_page = (int) $per_page;

		if ( $per_page > CFW_MAX_PER_PAGE ) {
			$per_page = CFW_MAX_PER_PAGE;
		}

		if ( $per_page > 0 ) {
			$query['select'] .= ' LIMIT %d OFFSET %d';
			$query['params'][] = $per_page;
			$query['params'][] = ( max( 1, (int) $paged ) - 1 ) * $per_page;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Query is built by build_query() with placeholders only.
		return (array) $wpdb->get_results( $wpdb->prepare( $query['select'], $query['params'] ) );
	}

	/**
	 * Permanently delete users.
	 *
	 * WooCommerce clears the customer id on their orders on `deleted_user`,
	 * so the orders stay in place as guest orders. The orders of the deleted
	 * users are anonymized in the same run. The posts, pages and media of the
	 * deleted users are reassigned to an administrator, never deleted.
	 *
	 * @param int[] $user_ids User IDs.
	 * @param array $args     Filter arguments: excluded roles and reassign target.
	 * @return int Number of users deleted.
	 */
	public static function delete( array $user_ids, array $args = array() ) {
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}

		$args     = self::normalize( $args );
		$reassign = self::reassign_user( $args['reassign_user'] );

		if ( ! $reassign ) {
			return 0;
		}

		$deleted = 0;

		foreach ( array_map( 'absint', $user_ids ) as $user_id ) {
			if ( ! self::is_deletable( $user_id ) || $reassign === $user_id || self::has_role( $user_id, $args['exclude_roles'] ) ) {
				continue;
			}

			// Read the orders before the deletion, which detaches them from the user.
			$order_ids = CFW_Orders::customer_order_ids( $user_id );

			if ( wp_delete_user( $user_id, $reassign ) ) {
				CFW_Orders::anonymize( $order_ids );
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Whether a user may be deleted through the plugin.
	 *
	 * The current user, super admins and any user who can manage the site are skipped.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function is_deletable( $user_id ) {
		$user_id = absint( $user_id );

		if ( ! $user_id || get_current_user_id() === $user_id || ! get_userdata( $user_id ) ) {
			return false;
		}

		if ( is_super_admin( $user_id ) ) {
			return false;
		}

		return ! user_can( $user_id, 'manage_options' ) && ! user_can( $user_id, 'edit_users' );
	}

	/**
	 * Rows for the CSV export.
	 *
	 * @param array $args Filter arguments.
	 * @return array[] Rows of scalars.
	 */
	public static function get_export_rows( array $args ) {
		$rows = array();

		foreach ( self::query( $args, 1, -1 ) as $row ) {
			$rows[] = array(
				$row->ID,
				$row->user_login,
				$row->user_email,
				$row->user_registered,
				(int) $row->orders_count,
				empty( $row->last_active ) ? '' : wp_date( 'Y-m-d H:i:s', (int) $row->last_active ),
				empty( $row->last_order_gmt ) ? '' : wp_date( 'Y-m-d H:i:s', strtotime( $row->last_order_gmt . ' UTC' ) ),
			);
		}

		return $rows;
	}

	/**
	 * CSV export column headers.
	 *
	 * @return string[]
	 */
	public static function get_export_columns() {
		return array(
			esc_html__( 'User ID', 'cleanup-for-woocommerce' ),
			esc_html__( 'Username', 'cleanup-for-woocommerce' ),
			esc_html__( 'Email', 'cleanup-for-woocommerce' ),
			esc_html__( 'Registered', 'cleanup-for-woocommerce' ),
			esc_html__( 'Orders placed', 'cleanup-for-woocommerce' ),
			esc_html__( 'Last login', 'cleanup-for-woocommerce' ),
			esc_html__( 'Last order', 'cleanup-for-woocommerce' ),
		);
	}

	/**
	 * Format the last login timestamp for display.
	 *
	 * @param string $timestamp Unix timestamp.
	 * @return string
	 */
	public static function format_last_login( $timestamp ) {
		if ( empty( $timestamp ) ) {
			return __( 'Never', 'cleanup-for-woocommerce' );
		}

		return wp_date( 'Y-m-d H:i:s', (int) $timestamp );
	}

	/**
	 * Format the last order date for display.
	 *
	 * @param string $gmt_date GMT datetime.
	 * @return string
	 */
	public static function format_last_order( $gmt_date ) {
		if ( empty( $gmt_date ) ) {
			return __( 'No orders', 'cleanup-for-woocommerce' );
		}

		return wp_date( 'Y-m-d H:i:s', strtotime( $gmt_date . ' UTC' ) );
	}

	/**
	 * Build the user query and its bound values.
	 *
	 * @param array $args Normalized filter arguments.
	 * @return array{select: string, count: string, params: array} SQL with placeholders and its parameters.
	 */
	private static function build_query( array $args ) {
		global $wpdb;

		$where  = array( 'COALESCE( cfw_orders.orders_count, 0 ) <= %d' );
		$params = array( (int) $args['max_orders'] );

		if ( $args['last_login_days'] > 0 ) {
			$where[]  = '( cfw_login.meta_value IS NULL OR CAST( cfw_login.meta_value AS UNSIGNED ) < %d )';
			$params[] = time() - ( (int) $args['last_login_days'] * DAY_IN_SECONDS );
		}

		if ( $args['last_order_days'] > 0 ) {
			$where[]  = '( cfw_orders.last_order_gmt IS NULL OR cfw_orders.last_order_gmt < %s )';
			$params[] = gmdate( 'Y-m-d H:i:s', time() - ( (int) $args['last_order_days'] * DAY_IN_SECONDS ) );
		}

		if ( $args['exclude_roles'] ) {
			$matches = array_fill( 0, count( $args['exclude_roles'] ), 'cfw_caps.meta_value LIKE %s' );

			$where[]  = "NOT EXISTS ( SELECT 1 FROM {$wpdb->usermeta} AS cfw_caps
				WHERE cfw_caps.user_id = u.ID
				AND cfw_caps.meta_key = %s
				AND ( " . implode( ' OR ', $matches ) . ' ) )';
			$params[] = $wpdb->get_blog_prefix() . 'capabilities';

			foreach ( $args['exclude_roles'] as $role ) {
				$params[] = '%"' . $wpdb->esc_like( $role ) . '"%';
			}
		}

		$from = "FROM {$wpdb->users} AS u
			LEFT JOIN ( " . self::orders_subquery() . ' ) AS cfw_orders ON cfw_orders.customer_id = u.ID'
			. " LEFT JOIN {$wpdb->usermeta} AS cfw_login ON cfw_login.user_id = u.ID AND cfw_login.meta_key = 'wc_last_active'"
			. ' WHERE ' . implode( ' AND ', $where );

		return array(
			'select' => 'SELECT u.ID, u.user_login, u.user_email, u.user_registered,
				COALESCE( cfw_orders.orders_count, 0 ) AS orders_count,
				cfw_orders.last_order_gmt,
				cfw_login.meta_value AS last_active ' . $from . ' ORDER BY u.ID ASC',
			'count'  => 'SELECT COUNT(*) ' . $from,
			'params' => $params,
		);
	}

	/**
	 * Keep only the requested roles that exist on the site.
	 *
	 * @param mixed $roles Requested role slugs.
	 * @return string[]
	 */
	private static function sanitize_roles( $roles ) {
		if ( ! is_array( $roles ) ) {
			return array();
		}

		$roles = array_map( 'sanitize_key', array_filter( $roles, 'is_string' ) );

		return array_values( array_intersect( $roles, array_keys( self::role_options() ) ) );
	}

	/**
	 * Whether a user has one of the given roles.
	 *
	 * @param int      $user_id User ID.
	 * @param string[] $roles   Role slugs.
	 * @return bool
	 */
	private static function has_role( $user_id, array $roles ) {
		if ( ! $roles ) {
			return false;
		}

		$user = get_userdata( $user_id );

		return $user && (bool) array_intersect( (array) $user->roles, $roles );
	}

	/**
	 * Orders aggregated per customer, for the active order storage.
	 *
	 * @return string SQL returning customer_id, orders_count and last_order_gmt.
	 */
	private static function orders_subquery() {
		global $wpdb;

		$statuses = "'" . implode( "','", CFW_Orders::statuses() ) . "'";

		if ( CFW_Orders::hpos_enabled() ) {
			return "SELECT customer_id, COUNT(*) AS orders_count, MAX( date_created_gmt ) AS last_order_gmt
				FROM {$wpdb->prefix}wc_orders
				WHERE type = 'shop_order' AND customer_id > 0 AND status IN ( {$statuses} )
				GROUP BY customer_id";
		}

		return "SELECT CAST( pm.meta_value AS UNSIGNED ) AS customer_id, COUNT(*) AS orders_count, MAX( p.post_date_gmt ) AS last_order_gmt
			FROM {$wpdb->posts} AS p
			INNER JOIN {$wpdb->postmeta} AS pm ON pm.post_id = p.ID AND pm.meta_key = '_customer_user'
			WHERE p.post_type = 'shop_order' AND pm.meta_value > 0 AND p.post_status IN ( {$statuses} )
			GROUP BY pm.meta_value";
	}
}
