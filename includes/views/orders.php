<?php
/**
 * Orders cleanup page.
 *
 * @package CleanupForWooCommerce
 *
 * @var int                   $days  Age in days.
 * @var CFW_Orders_List_Table $table List table.
 */

defined( 'ABSPATH' ) || exit;

$cfw_export_url = CFW_Admin::export_url( 'cfw_export_orders', array( 'cfw_days' => (int) $days ) );
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Cleanup Orders', 'cleanup-for-woocommerce' ); ?></h1>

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
					/* translators: %s: number of deleted orders. */
					esc_html( _n( '%s order deleted.', '%s orders deleted.', $cfw_deleted, 'cleanup-for-woocommerce' ) ),
					esc_html( number_format_i18n( $cfw_deleted ) )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<?php
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( isset( $_GET['cfw_anonymized'] ) ) :
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cfw_anonymized = absint( wp_unslash( $_GET['cfw_anonymized'] ) );
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				printf(
					/* translators: %s: number of anonymized orders. */
					esc_html( _n( '%s order anonymized.', '%s orders anonymized.', $cfw_anonymized, 'cleanup-for-woocommerce' ) ),
					esc_html( number_format_i18n( $cfw_anonymized ) )
				);
				?>
			</p>
		</div>
	<?php endif; ?>

	<p class="description">
		<?php esc_html_e( 'List orders older than the selected number of days and delete or anonymize them manually. Deleted orders are removed permanently, anonymized orders keep their totals without the personal data and are no longer listed here.', 'cleanup-for-woocommerce' ); ?>
	</p>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
		<input type="hidden" name="page" value="cfw-orders" />
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="cfw_days"><?php esc_html_e( 'Older than (days)', 'cleanup-for-woocommerce' ); ?></label>
					</th>
					<td>
						<input type="number" min="1" step="1" class="small-text" id="cfw_days" name="cfw_days" value="<?php echo esc_attr( (int) $days ); ?>" />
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
			<button type="submit" class="button"><?php esc_html_e( 'Filter orders', 'cleanup-for-woocommerce' ); ?></button>
			<a class="button" href="<?php echo esc_url( $cfw_export_url ); ?>"><?php esc_html_e( 'Export CSV', 'cleanup-for-woocommerce' ); ?></a>
		</p>
	</form>

	<form method="post" action="<?php echo esc_url( CFW_Admin::orders_url( $days ) ); ?>">
		<?php $table->display(); ?>
	</form>
</div>
