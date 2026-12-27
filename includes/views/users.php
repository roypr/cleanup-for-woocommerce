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

$cfw_export_url = CFW_Admin::export_url( 'cfw_export_users', CFW_Admin::user_filter_args( $filters ) );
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
		<?php esc_html_e( 'Filter inactive customers, review the list and delete them manually. Their orders are kept and anonymized, their posts, pages and media are reassigned to the selected user.', 'cleanup-for-woocommerce' ); ?>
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
					<th scope="row"><?php esc_html_e( 'Exclude roles', 'cleanup-for-woocommerce' ); ?></th>
					<td>
						<fieldset>
							<legend class="screen-reader-text"><?php esc_html_e( 'Roles excluded from the cleanup', 'cleanup-for-woocommerce' ); ?></legend>
							<?php foreach ( CFW_Users::role_options() as $cfw_role => $cfw_role_name ) : ?>
								<label>
									<input type="checkbox" name="cfw_exclude_roles[]" value="<?php echo esc_attr( $cfw_role ); ?>"<?php checked( in_array( $cfw_role, $filters['exclude_roles'], true ) ); ?> />
									<?php echo esc_html( $cfw_role_name ); ?>
								</label><br />
							<?php endforeach; ?>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Users with a checked role are excluded from the list and the CSV export.', 'cleanup-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="cfw_reassign_user"><?php esc_html_e( 'Reassign content to', 'cleanup-for-woocommerce' ); ?></label>
					</th>
					<td>
						<select id="cfw_reassign_user" name="cfw_reassign_user">
							<?php foreach ( CFW_Users::reassign_options() as $cfw_user_id => $cfw_user_label ) : ?>
								<option value="<?php echo esc_attr( $cfw_user_id ); ?>"<?php selected( (int) $filters['reassign_user'], (int) $cfw_user_id ); ?>><?php echo esc_html( $cfw_user_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Posts, pages and media of the deleted users are assigned to this user.', 'cleanup-for-woocommerce' ); ?></p>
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
