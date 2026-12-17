<?php
/**
 * Order lookups and deletion.
 *
 * @package CleanupForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order helpers.
 */
class CFW_Orders {

	/**
	 * Hook into WooCommerce.
	 */
	public static function init() {
		add_filter( 'woocommerce_admin_order_buyer_name', array( __CLASS__, 'filter_buyer_name' ), 10, 2 );
		add_action( 'delete_user', array( __CLASS__, 'flag_deleted_customer' ) );
	}

	/**
	 * Whether orders are stored in the WooCommerce custom order tables.
	 *
	 * @return bool
	 */
	public static function hpos_enabled() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) ) {
			return false;
		}

		return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
	}

	/**
	 * Orders table name.
	 *
	 * @return string
	 */
	private static function orders_table() {
		global $wpdb;

		return $wpdb->prefix . 'wc_orders';
	}

	/**
	 * Registered order statuses, as stored by both the posts and the HPOS storage.
	 *
	 * @return string[] Escaped statuses, safe for direct use in SQL.
	 */
	public static function statuses() {
		return array_map( 'esc_sql', array_keys( wc_get_order_statuses() ) );
	}

	/**
	 * Count orders older than the given number of days.
	 *
	 * @param int $days Age in days.
	 * @return int
	 */
	public static function count_older_than( $days ) {
		global $wpdb;

		$cutoff = self::cutoff( $days );

		if ( self::hpos_enabled() ) {
			$sql = 'SELECT COUNT(*) FROM %i AS cfw_order WHERE cfw_order.type = %s AND cfw_order.date_created_gmt < %s' . self::hide_anonymized_sql( 'cfw_order.id' );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names are interpolated, values are bound.
			return (int) $wpdb->get_var( $wpdb->prepare( $sql, self::orders_table(), 'shop_order', $cutoff ) );
		}

		$sql = "SELECT COUNT(*) FROM {$wpdb->posts} AS cfw_order WHERE cfw_order.post_type = %s AND cfw_order.post_status <> %s AND cfw_order.post_date_gmt < %s" . self::hide_anonymized_sql( 'cfw_order.ID' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names are interpolated, values are bound.
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, 'shop_order', 'auto-draft', $cutoff ) );
	}

	/**
	 * Get one page of order IDs older than the given number of days, oldest first.
	 *
	 * @param int $days     Age in days.
	 * @param int $paged    Page number.
	 * @param int $per_page Items per page, -1 for all. Capped at CFW_MAX_PER_PAGE.
	 * @return int[]
	 */
	public static function get_ids( $days, $paged = 1, $per_page = 20 ) {
		global $wpdb;

		$cutoff      = self::cutoff( $days );
		$limit       = '';
		$limit_param = array();
		$per_page    = (int) $per_page;

		if ( $per_page > CFW_MAX_PER_PAGE ) {
			$per_page = CFW_MAX_PER_PAGE;
		}

		if ( $per_page > 0 ) {
			$limit       = ' LIMIT %d OFFSET %d';
			$limit_param = array( $per_page, ( max( 1, (int) $paged ) - 1 ) * $per_page );
		}

		if ( self::hpos_enabled() ) {
			$sql    = 'SELECT cfw_order.id FROM %i AS cfw_order WHERE cfw_order.type = %s AND cfw_order.date_created_gmt < %s' . self::hide_anonymized_sql( 'cfw_order.id' ) . ' ORDER BY cfw_order.date_created_gmt ASC, cfw_order.id ASC' . $limit;
			$params = array_merge( array( self::orders_table(), 'shop_order', $cutoff ), $limit_param );
		} else {
			$sql    = "SELECT cfw_order.ID FROM {$wpdb->posts} AS cfw_order WHERE cfw_order.post_type = %s AND cfw_order.post_status <> %s AND cfw_order.post_date_gmt < %s" . self::hide_anonymized_sql( 'cfw_order.ID' ) . ' ORDER BY cfw_order.post_date_gmt ASC, cfw_order.ID ASC' . $limit;
			$params = array_merge( array( 'shop_order', 'auto-draft', $cutoff ), $limit_param );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Only table names are interpolated, values are bound.
		return array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $sql, $params ) ) );
	}

	/**
	 * Permanently delete orders.
	 *
	 * Uses the WooCommerce CRUD API so HPOS tables, legacy posts, lookup tables and
	 * analytics data are all removed by WooCommerce itself.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return int Number of orders deleted.
	 */
	public static function delete( array $order_ids ) {
		$deleted = 0;

		foreach ( array_map( 'absint', $order_ids ) as $order_id ) {
			if ( ! $order_id || ! current_user_can( 'delete_shop_orders' ) ) {
				continue;
			}

			$order = wc_get_order( $order_id );

			if ( $order && $order->delete( true ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Whether an order has been anonymized.
	 *
	 * WooCommerce uses the same flag when its privacy tools anonymize an order.
	 *
	 * @param WC_Order $order Order.
	 * @return bool
	 */
	public static function is_anonymized( $order ) {
		return 'yes' === $order->get_meta( '_anonymized' );
	}

	/**
	 * Anonymize orders, keeping the order and its totals.
	 *
	 * Uses the WooCommerce privacy routine, so the same personal data as the
	 * built-in privacy tools is replaced and the order notes are dropped.
	 *
	 * @param int[] $order_ids Order IDs.
	 * @return int Number of orders anonymized.
	 */
	public static function anonymize( array $order_ids ) {
		if ( ! function_exists( 'wc_get_order' ) || ! method_exists( 'WC_Privacy_Erasers', 'remove_order_personal_data' ) ) {
			return 0;
		}

		if ( ! function_exists( 'wp_privacy_anonymize_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/privacy-tools.php';
		}

		$anonymized = 0;

		foreach ( array_map( 'absint', $order_ids ) as $order_id ) {
			if ( ! $order_id || ! current_user_can( 'edit_shop_orders' ) ) {
				continue;
			}

			$order = wc_get_order( $order_id );

			if ( ! $order || self::is_anonymized( $order ) ) {
				continue;
			}

			WC_Privacy_Erasers::remove_order_personal_data( $order );
			++$anonymized;
		}

		return $anonymized;
	}

	/**
	 * Rows for the CSV export.
	 *
	 * @param int $days Age in days.
	 * @return array[] Rows of scalars.
	 */
	public static function get_export_rows( $days ) {
		$rows = array();

		foreach ( self::get_ids( $days, 1, -1 ) as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				continue;
			}

			$created = $order->get_date_created();

			$rows[] = array(
				$order->get_id(),
				$order->get_order_number(),
				$created ? $created->date_i18n( 'Y-m-d H:i:s' ) : '',
				wc_get_order_status_name( $order->get_status() ),
				self::customer_label( $order ),
				$order->get_billing_email(),
				wp_strip_all_tags( html_entity_decode( $order->get_formatted_order_total(), ENT_QUOTES, 'UTF-8' ) ),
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
			esc_html__( 'Order ID', 'cleanup-for-woocommerce' ),
			esc_html__( 'Order number', 'cleanup-for-woocommerce' ),
			esc_html__( 'Date created', 'cleanup-for-woocommerce' ),
			esc_html__( 'Status', 'cleanup-for-woocommerce' ),
			esc_html__( 'Customer', 'cleanup-for-woocommerce' ),
			esc_html__( 'Billing email', 'cleanup-for-woocommerce' ),
			esc_html__( 'Total', 'cleanup-for-woocommerce' ),
		);
	}

	/**
	 * Customer label for an order.
	 *
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function customer_label( $order ) {
		if ( self::is_anonymized( $order ) ) {
			return __( 'Anonymized', 'cleanup-for-woocommerce' );
		}

		if ( 'yes' === $order->get_meta( '_cfw_deleted_customer' ) ) {
			return __( 'Deleted Customer', 'cleanup-for-woocommerce' );
		}

		$name = trim( $order->get_formatted_billing_full_name() );

		return '' !== $name ? $name : __( 'Guest', 'cleanup-for-woocommerce' );
	}

	/**
	 * Order IDs belonging to a customer.
	 *
	 * @param int $user_id Customer ID.
	 * @return int[]
	 */
	public static function customer_order_ids( $user_id ) {
		$user_id = absint( $user_id );

		if ( ! $user_id || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		return array_map(
			'absint',
			wc_get_orders(
				array(
					'type'     => 'shop_order',
					'customer' => $user_id,
					'status'   => array_keys( wc_get_order_statuses() ),
					'limit'    => -1,
					'return'   => 'ids',
				)
			)
		);
	}

	/**
	 * Flag a deleted customer on their orders.
	 *
	 * @param int $user_id Deleted user ID.
	 */
	public static function flag_deleted_customer( $user_id ) {
		foreach ( self::customer_order_ids( $user_id ) as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( ! $order ) {
				continue;
			}

			$order->update_meta_data( '_cfw_deleted_customer', 'yes' );
			$order->save();
		}
	}

	/**
	 * Show "Deleted Customer" in the orders list for orders left by deleted customers.
	 *
	 * Works for both the posts and the HPOS orders list, which share this filter.
	 *
	 * @param string   $buyer Buyer name.
	 * @param WC_Order $order Order.
	 * @return string
	 */
	public static function filter_buyer_name( $buyer, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $buyer;
		}

		if ( self::is_anonymized( $order ) ) {
			return __( 'Anonymized', 'cleanup-for-woocommerce' );
		}

		if ( 'yes' === $order->get_meta( '_cfw_deleted_customer' ) ) {
			return __( 'Deleted Customer', 'cleanup-for-woocommerce' );
		}

		return $buyer;
	}

	/**
	 * UTC cut-off date for the given age in days.
	 *
	 * @param int $days Age in days.
	 * @return string MySQL datetime.
	 */
	private static function cutoff( $days ) {
		return gmdate( 'Y-m-d H:i:s', time() - ( max( 1, (int) $days ) * DAY_IN_SECONDS ) );
	}

	/**
	 * SQL condition that skips anonymized orders in a lookup.
	 *
	 * @param string $order_id_column Qualified order ID column of the outer query.
	 * @return string Condition to append to a WHERE clause.
	 */
	private static function hide_anonymized_sql( $order_id_column ) {
		global $wpdb;

		$hpos       = self::hpos_enabled();
		$meta_table = $hpos ? $wpdb->prefix . 'wc_orders_meta' : $wpdb->postmeta;
		$meta_key   = $hpos ? 'order_id' : 'post_id';

		return " AND NOT EXISTS ( SELECT 1 FROM {$meta_table} AS cfw_meta"
			. " WHERE cfw_meta.{$meta_key} = {$order_id_column}"
			. " AND cfw_meta.meta_key = '_anonymized' AND cfw_meta.meta_value = 'yes' )";
	}
}
