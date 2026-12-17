<?php
/**
 * Orders list table.
 *
 * @package CleanupForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/**
 * Paged table of orders older than the selected number of days.
 */
class CFW_Orders_List_Table extends WP_List_Table {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'cfw-order',
				'plural'   => 'cfw-orders',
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
			'cb'       => '<input type="checkbox" />',
			'order'    => __( 'Order', 'cleanup-for-woocommerce' ),
			'date'     => __( 'Date created', 'cleanup-for-woocommerce' ),
			'status'   => __( 'Status', 'cleanup-for-woocommerce' ),
			'customer' => __( 'Customer', 'cleanup-for-woocommerce' ),
			'total'    => __( 'Total', 'cleanup-for-woocommerce' ),
		);
	}

	/**
	 * Bulk actions.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'anonymize' => __( 'Anonymize selected orders', 'cleanup-for-woocommerce' ),
			'delete'    => __( 'Delete selected orders', 'cleanup-for-woocommerce' ),
		);
	}

	/**
	 * Fetch the rows for the current page.
	 */
	public function prepare_items() {
		$days     = CFW_Admin::order_days();
		$per_page = CFW_Admin::per_page();
		$total    = CFW_Orders::count_older_than( $days );
		$orders   = array();

		foreach ( CFW_Orders::get_ids( $days, $this->get_pagenum(), $per_page ) as $order_id ) {
			$order = wc_get_order( $order_id );

			if ( $order ) {
				$orders[] = $order;
			}
		}

		$this->items = $orders;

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
	 * @param WC_Order $item Order.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="cfw_orders[]" value="%d" />', (int) $item->get_id() );
	}

	/**
	 * Order column.
	 *
	 * @param WC_Order $item Order.
	 * @return string
	 */
	protected function column_order( $item ) {
		$days    = CFW_Admin::order_days();
		$actions = array();

		if ( ! CFW_Orders::is_anonymized( $item ) ) {
			$actions['anonymize'] = sprintf(
				'<a href="%s" data-cfw-confirm="%s">%s</a>',
				esc_url(
					CFW_Admin::row_action_url(
						'cfw-orders',
						'bulk-cfw-orders',
						'anonymize',
						'cfw_orders[]',
						$item->get_id(),
						array( 'cfw_days' => $days )
					)
				),
				esc_attr__( 'Anonymize this order? Personal data is replaced and the order notes are removed. The order itself is kept.', 'cleanup-for-woocommerce' ),
				esc_html__( 'Anonymize', 'cleanup-for-woocommerce' )
			);
		}

		$actions['delete'] = sprintf(
			'<a href="%s" class="submitdelete" data-cfw-confirm="%s">%s</a>',
			esc_url(
				CFW_Admin::row_action_url(
					'cfw-orders',
					'bulk-cfw-orders',
					'delete',
					'cfw_orders[]',
					$item->get_id(),
					array( 'cfw_days' => $days )
				)
			),
			esc_attr__( 'Delete this order permanently? This cannot be undone.', 'cleanup-for-woocommerce' ),
			esc_html__( 'Delete', 'cleanup-for-woocommerce' )
		);

		return sprintf(
			'<a href="%s"><strong>#%s</strong></a>',
			esc_url( $item->get_edit_order_url() ),
			esc_html( $item->get_order_number() )
		) . $this->row_actions( $actions );
	}

	/**
	 * Creation date column.
	 *
	 * @param WC_Order $item Order.
	 * @return string
	 */
	protected function column_date( $item ) {
		$created = $item->get_date_created();

		return esc_html( $created ? wc_format_datetime( $created ) : '' );
	}

	/**
	 * Status column.
	 *
	 * @param WC_Order $item Order.
	 * @return string
	 */
	protected function column_status( $item ) {
		return esc_html( wc_get_order_status_name( $item->get_status() ) );
	}

	/**
	 * Customer column.
	 *
	 * @param WC_Order $item Order.
	 * @return string
	 */
	protected function column_customer( $item ) {
		return esc_html( CFW_Orders::customer_label( $item ) );
	}

	/**
	 * Total column.
	 *
	 * @param WC_Order $item Order.
	 * @return string
	 */
	protected function column_total( $item ) {
		return wp_kses_post( $item->get_formatted_order_total() );
	}

	/**
	 * Fallback column.
	 *
	 * @param WC_Order $item        Order.
	 * @param string   $column_name Column name.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return '';
	}

	/**
	 * Shown when there are no matching orders.
	 */
	public function no_items() {
		esc_html_e( 'No orders are older than the selected number of days.', 'cleanup-for-woocommerce' );
	}
}
