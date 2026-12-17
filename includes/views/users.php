<?php
/**
 * Users cleanup page.
 *
 * @package CleanupForWooCommerce
 *
 * @var array                $filters Filters.
 * @var CFW_Users_List_Table $table   List table.
 */

defined( 'ABSPATH' ) || exit;

$cfw_export_url = CFW_Admin::export_url(
	'cfw_export_users',
	array(
		'cfw_max_orders'      => (int) $filters['max_orders'],
		'cfw_last_login_days' => (int) $filters['last_login_days'],
		'cfw_last_order_days' => (int) $filters['last_order_days'],
	)
);
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Cleanup Users', 'cleanup-for-woocommerce' ); ?></h1>

	<?php
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['cfw_deleted'] ) ) :
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cfw_deleted = absint( wp_unslash( $_GET['cfw_deleted'] ) );
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				printf(
					/* translators: %s: number of deleted users. */
					esc_html( _n( '%s user deleted.', '%s users deleted.', $cfw_deleted, 'cleanup-for-woocommerce' ) ),
					esc_html( number_format_i18n( $cfw_deleted ) )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'Filter inactive customers, review the list and delete them manually. Their orders are kept and labelled "Deleted Customer".', 'cleanup-for-woocommerce' ); ?>
	</p>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="cfw-users" />
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="cfw_max_orders"><?php esc_html_e( 'Orders placed (max)', 'cleanup-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="number" min="0" step="1" class="small-text" id="cfw_max_orders" name="cfw_max_orders" value="<?php echo esc_attr( (int) $filters['max_orders'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Show users with this many orders or fewer.', 'cleanup-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="cfw_last_login_days"><?php esc_html_e( 'Last login', 'cleanup-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="number" min="0" step="1" class="small-text" id="cfw_last_login_days" name="cfw_last_login_days" value="<?php echo esc_attr( (int) $filters['last_login_days'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Days since last login. 0 disables this filter.', 'cleanup-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="cfw_last_order_days"><?php esc_html_e( 'Last order', 'cleanup-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="number" min="0" step="1" class="small-text" id="cfw_last_order_days" name="cfw_last_order_days" value="<?php echo esc_attr( (int) $filters['last_order_days'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Days since the last order. 0 disables this filter.', 'cleanup-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="cfw_per_page"><?php esc_html_e( 'Rows per page', 'cleanup-for-woocommerce' ); ?></label>
					</th>
					<td>
						<select id="cfw_per_page" name="cfw_per_page">
							<?php foreach ( CFW_Admin::per_page_options() as $cfw_option ) : ?>
								<option value="<?php echo esc_attr( $cfw_option ); ?>"<?php selected( CFW_Admin::per_page(), $cfw_option ); ?>><?php echo esc_html( number_format_i18n( $cfw_option ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
			</tbody>
		</table>

		<p class="submit">
			<button type="submit" class="button"><?php esc_html_e( 'Filter users', 'cleanup-for-woocommerce' ); ?></button>
			<a class="button" href="<?php echo esc_url( $cfw_export_url ); ?>"><?php esc_html_e( 'Export CSV', 'cleanup-for-woocommerce' ); ?></a>
		</p>
	</form>

	<form method="post" action="<?php echo esc_url( CFW_Admin::users_url( $filters ) ); ?>">
		<?php $table->display(); ?>
	</form>
</div>
