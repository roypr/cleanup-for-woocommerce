<?php
// phpcs:ignoreFile -- Test runner, not shipped in production code paths.
/**
 * Integration tests for Store Cleanup for WooCommerce.
 *
 * Runs inside a real WordPress + WooCommerce install against the active order
 * storage (legacy posts or HPOS):
 *
 *   php wp-cli.phar eval-file wp-content/plugins/cleanup-for-woocommerce/tests/test-cleanup-for-woocommerce.php
 *
 * Every fixture is created and removed by the tests themselves.
 *
 * @package CleanupForWooCommerce
 */

defined( 'ABSPATH' ) || die( 'Run these tests through WP-CLI eval-file.' );

require_once ABSPATH . 'wp-admin/includes/user.php';

$GLOBALS['cfw_test_results'] = array(
	'passed' => 0,
	'failed' => 0,
);

// The plugin checks capabilities, so act as an administrator for the whole run.
$cfw_admin_ids = get_users(
	array(
		'role'   => 'administrator',
		'number' => 1,
		'fields' => 'ID',
	)
);
wp_set_current_user( (int) reset( $cfw_admin_ids ) );

/**
 * Assert a condition.
 *
 * @param bool   $condition Condition.
 * @param string $message   Message.
 */
function cfw_assert( $condition, $message ) {
	if ( $condition ) {
		++$GLOBALS['cfw_test_results']['passed'];
	} else {
		++$GLOBALS['cfw_test_results']['failed'];
		echo "FAIL: {$message}\n";
	}
}

/**
 * Assert a strict equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @param string $message  Message.
 */
function cfw_assert_same( $expected, $actual, $message ) {
	cfw_assert(
		$expected === $actual,
		sprintf( '%s (expected %s, got %s)', $message, var_export( $expected, true ), var_export( $actual, true ) )
	);
}

/**
 * User IDs from a users query result.
 *
 * @param object[] $rows Query rows.
 * @return int[]
 */
function cfw_test_ids( $rows ) {
	return array_map( 'intval', wp_list_pluck( $rows, 'ID' ) );
}

/**
 * Create a test user.
 *
 * @param string $login Username prefix.
 * @param string $role  Role slug.
 * @return int User ID.
 */
function cfw_test_create_user( $login, $role = 'customer' ) {
	$user_id = wp_insert_user(
		array(
			'user_login' => $login . '_' . wp_rand( 1000, 99999 ),
			'user_pass'  => wp_generate_password(),
			'user_email' => $login . '_' . wp_rand( 1000, 99999 ) . '@example.com',
			'role'       => $role,
		)
	);

	if ( is_wp_error( $user_id ) ) {
		throw new RuntimeException( $user_id->get_error_message() );
	}

	return (int) $user_id;
}

/**
 * Set the WooCommerce last-active timestamp of a user.
 *
 * Must run after the fixtures' orders are created, because placing an order
 * refreshes `wc_last_active`.
 *
 * @param int $user_id  User ID.
 * @param int $days_ago Days since last login.
 */
function cfw_test_set_last_login( $user_id, $days_ago ) {
	update_user_meta( $user_id, 'wc_last_active', (string) ( time() - $days_ago * DAY_IN_SECONDS ) );
}

/**
 * Create an order for a customer with a given age.
 *
 * @param int $customer_id Customer ID, 0 for a guest order.
 * @param int $days_ago    Days since the order was created.
 * @return WC_Order
 */
function cfw_test_create_order( $customer_id, $days_ago ) {
	$order = wc_create_order( array( 'customer_id' => $customer_id ) );
	$order->set_billing_first_name( 'Test' );
	$order->set_billing_last_name( 'Customer' );
	$order->set_billing_email( 'test' . $customer_id . '@example.com' );
	$order->set_total( 12.5 );
	$order->set_date_created( gmdate( 'Y-m-d H:i:s', time() - $days_ago * DAY_IN_SECONDS ) );
	$order->set_status( 'completed' );
	$order->save();

	return $order;
}

/**
 * Delete an order no matter the storage.
 *
 * @param int $order_id Order ID.
 */
function cfw_test_drop_order( $order_id ) {
	$order = wc_get_order( $order_id );

	if ( $order ) {
		$order->delete( true );
	}
}

echo 'Storage: ' . ( CFW_Orders::hpos_enabled() ? 'HPOS' : 'legacy posts' ) . "\n";

/*
 * Fixtures.
 *
 * - old:      no orders, idle for 200 days.
 * - recent:   one recent order, active 2 days ago.
 * - loyal:    three recent orders, active yesterday.
 * - dormant:  one 300 days old order, idle for 150 days.
 */
$old_user     = cfw_test_create_user( 'cfw_old' );
$recent_user  = cfw_test_create_user( 'cfw_recent' );
$loyal_user   = cfw_test_create_user( 'cfw_loyal' );
$dormant_user = cfw_test_create_user( 'cfw_dormant' );

$cleanup_users  = array( $old_user, $recent_user, $loyal_user, $dormant_user );
$cleanup_orders = array();

$old_order      = cfw_test_create_order( $dormant_user, 300 );
$recent_order   = cfw_test_create_order( $recent_user, 3 );
$cleanup_orders = array( $old_order->get_id(), $recent_order->get_id() );

for ( $i = 0; $i < 3; $i++ ) {
	$loyal_order      = cfw_test_create_order( $loyal_user, 5 );
	$cleanup_orders[] = $loyal_order->get_id();
}

cfw_test_set_last_login( $old_user, 200 );
cfw_test_set_last_login( $dormant_user, 150 );
cfw_test_set_last_login( $recent_user, 2 );
cfw_test_set_last_login( $loyal_user, 1 );

/*
 * Users: order count filter.
 */
$ids = cfw_test_ids( CFW_Users::query( array( 'max_orders' => 0 ) ) );
cfw_assert( in_array( $old_user, $ids, true ), 'User without orders is listed with max_orders = 0.' );
cfw_assert( ! in_array( $loyal_user, $ids, true ), 'User with 3 orders is not listed with max_orders = 0.' );

$rows = CFW_Users::query( array( 'max_orders' => 3 ) );
$ids  = cfw_test_ids( $rows );
cfw_assert( in_array( $loyal_user, $ids, true ), 'User with 3 orders is listed with max_orders = 3.' );

$loyal_row = null;
foreach ( $rows as $item ) {
	if ( (int) $item->ID === $loyal_user ) {
		$loyal_row = $item;
	}
}
cfw_assert_same( '3', (string) ( $loyal_row->orders_count ?? '' ), 'Aggregated order count is reported.' );
cfw_assert( ! empty( $loyal_row->last_order_gmt ), 'Last order date is reported.' );

/*
 * Users: last login filter.
 */
$ids = cfw_test_ids( CFW_Users::query( array( 'max_orders' => 100, 'last_login_days' => 90 ) ) );
cfw_assert( in_array( $old_user, $ids, true ), 'User idle for 200 days is listed with last_login_days = 90.' );
cfw_assert( in_array( $dormant_user, $ids, true ), 'User idle for 150 days is listed with last_login_days = 90.' );
cfw_assert( ! in_array( $recent_user, $ids, true ), 'User active 2 days ago is not listed with last_login_days = 90.' );

/*
 * Users: last order filter.
 */
$ids = cfw_test_ids( CFW_Users::query( array( 'max_orders' => 100, 'last_order_days' => 90 ) ) );
cfw_assert( in_array( $dormant_user, $ids, true ), 'Customer whose last order is 300 days old is listed.' );
cfw_assert( in_array( $old_user, $ids, true ), 'User with no orders counts as an old last order.' );
cfw_assert( ! in_array( $loyal_user, $ids, true ), 'Customer with a recent order is not listed.' );

/*
 * Users: combined filters.
 */
$ids = cfw_test_ids(
	CFW_Users::query(
		array(
			'max_orders'      => 1,
			'last_login_days' => 90,
		)
	)
);
cfw_assert( in_array( $old_user, $ids, true ), 'Combined filters keep the matching user.' );
cfw_assert( ! in_array( $recent_user, $ids, true ), 'Combined filters drop the user with a recent login.' );

/*
 * Users: pagination.
 */
$args  = array( 'max_orders' => 100 );
$total = CFW_Users::count( $args );
cfw_assert( $total >= 4, 'count() counts all matching users.' );
cfw_assert_same( $total, count( CFW_Users::query( $args, 1, -1 ) ), 'query() with -1 per page returns every matching user.' );

$first_page  = CFW_Users::query( $args, 1, 2 );
$second_page = CFW_Users::query( $args, 2, 2 );
cfw_assert_same( 2, count( $first_page ), 'First page is limited to the requested size.' );
cfw_assert( ! array_intersect( cfw_test_ids( $first_page ), cfw_test_ids( $second_page ) ), 'Pages do not repeat users.' );
cfw_assert( count( CFW_Users::query( $args, 1, 5000 ) ) <= CFW_MAX_PER_PAGE, 'query() caps the rows per page.' );

/*
 * Rows per page: request handling and the shared cap.
 */
$_GET['cfw_per_page'] = '50';
cfw_assert_same( 50, CFW_Admin::per_page(), 'per_page() keeps a valid row count.' );
$_GET['cfw_per_page'] = '500';
cfw_assert_same( CFW_MAX_PER_PAGE, CFW_Admin::per_page(), 'per_page() caps the requested row count.' );
$_GET['cfw_per_page'] = '0';
cfw_assert_same( CFW_Admin::DEFAULT_PER_PAGE, CFW_Admin::per_page(), 'per_page() falls back to the default.' );
unset( $_GET['cfw_per_page'] );
cfw_assert( in_array( CFW_MAX_PER_PAGE, CFW_Admin::per_page_options(), true ), 'The selector never offers more than the cap.' );

/*
 * Users: CSV export rows.
 */
$csv_ids = array_map( 'intval', wp_list_pluck( CFW_Users::get_export_rows( array( 'max_orders' => 0 ) ), 0 ) );
cfw_assert( in_array( $old_user, $csv_ids, true ), 'User CSV export contains the matching user.' );
cfw_assert_same( 7, count( CFW_Users::get_export_columns() ), 'User CSV has 7 columns.' );

/*
 * Users: role exclusion filter.
 */
$manager_user    = cfw_test_create_user( 'cfw_manager', 'shop_manager' );
$cleanup_users[] = $manager_user;

$ids = cfw_test_ids( CFW_Users::query( array( 'max_orders' => 100 ) ) );
cfw_assert( in_array( $manager_user, $ids, true ), 'A shop manager is listed when no role is excluded.' );

$role_args = array(
	'max_orders'    => 100,
	'exclude_roles' => array( 'shop_manager' ),
);
$ids       = cfw_test_ids( CFW_Users::query( $role_args ) );
cfw_assert( ! in_array( $manager_user, $ids, true ), 'Users with an excluded role are not listed.' );
cfw_assert( in_array( $old_user, $ids, true ), 'Users without an excluded role are still listed.' );
cfw_assert_same( count( $ids ), CFW_Users::count( $role_args ), 'count() matches the role filtered query.' );
cfw_assert_same( array( 'shop_manager' ), CFW_Users::normalize( array( 'exclude_roles' => array( 'shop_manager', 'not_a_role' ) ) )['exclude_roles'], 'Unknown roles are dropped from the filter.' );

$ids = cfw_test_ids( CFW_Users::query( array( 'max_orders' => 100, 'exclude_roles' => array( 'not_a_role' ) ) ) );
cfw_assert( in_array( $manager_user, $ids, true ), 'Unknown roles exclude nobody.' );

$csv_ids = array_map( 'intval', wp_list_pluck( CFW_Users::get_export_rows( $role_args ), 0 ) );
cfw_assert( ! in_array( $manager_user, $csv_ids, true ), 'The CSV export skips users with an excluded role.' );

cfw_assert_same( 0, CFW_Users::delete( array( $manager_user ), $role_args ), 'Users with an excluded role are not deleted.' );
cfw_assert( get_userdata( $manager_user ), 'The excluded user is kept.' );

/*
 * Users: protected accounts.
 */
cfw_assert( ! CFW_Users::is_deletable( (int) reset( $cfw_admin_ids ) ), 'Administrators are never deletable.' );
cfw_assert( CFW_Users::is_deletable( $old_user ), 'A plain customer is deletable.' );

/*
 * Users: content reassignment target.
 */
cfw_assert_same( (int) reset( $cfw_admin_ids ), CFW_Users::reassign_user( 0 ), 'The current administrator is the default reassign target.' );
cfw_assert_same( (int) reset( $cfw_admin_ids ), CFW_Users::reassign_user( $old_user ), 'A deletable user is not accepted as a reassign target.' );
cfw_assert( array_key_exists( (int) reset( $cfw_admin_ids ), CFW_Users::reassign_options() ), 'Administrators are offered as reassign targets.' );

/*
 * Users: content of a deleted user is reassigned to an administrator.
 */
$author_user      = cfw_test_create_user( 'cfw_author' );
$cleanup_users[]  = $author_user;
$author_post      = wp_insert_post(
	array(
		'post_title'  => 'CFW test post',
		'post_type'   => 'post',
		'post_status' => 'publish',
		'post_author' => $author_user,
	)
);
$author_page      = wp_insert_post(
	array(
		'post_title'  => 'CFW test page',
		'post_type'   => 'page',
		'post_status' => 'publish',
		'post_author' => $author_user,
	)
);
$author_media     = wp_insert_attachment(
	array(
		'post_title'  => 'CFW test media',
		'post_status' => 'inherit',
		'post_author' => $author_user,
	)
);
$cleanup_posts    = array( $author_post, $author_page, $author_media );
$reassign_target  = (int) reset( $cfw_admin_ids );

cfw_assert_same( 1, CFW_Users::delete( array( $author_user ) ), 'The author user is deleted.' );
cfw_assert( ! get_userdata( $author_user ), 'The author user is gone.' );
cfw_assert_same( 'CFW test post', get_post_field( 'post_title', $author_post ), 'The post of the deleted user is kept.' );
cfw_assert_same( $reassign_target, (int) get_post_field( 'post_author', $author_post ), 'The post of the deleted user is reassigned.' );
cfw_assert_same( $reassign_target, (int) get_post_field( 'post_author', $author_page ), 'The page of the deleted user is reassigned.' );
cfw_assert_same( $reassign_target, (int) get_post_field( 'post_author', $author_media ), 'The media of the deleted user is reassigned.' );

$cleanup_users = array_diff( $cleanup_users, array( $author_user ) );

/*
 * User deletion keeps the orders and anonymizes them.
 */
cfw_assert_same( 1, CFW_Users::delete( array( $dormant_user ) ), 'One user is deleted.' );
cfw_assert( ! get_userdata( $dormant_user ), 'The deleted user is gone.' );
$cleanup_users = array_diff( $cleanup_users, array( $dormant_user ) );

$surviving_order = wc_get_order( $old_order->get_id() );
cfw_assert( $surviving_order instanceof WC_Order, 'Orders of the deleted user are kept.' );
cfw_assert_same( 0, $surviving_order->get_customer_id(), 'Customer ID is cleared on the order.' );
cfw_assert_same( 'yes', $surviving_order->get_meta( '_cfw_deleted_customer' ), 'Order is flagged as belonging to a deleted customer.' );
cfw_assert_same( true, CFW_Orders::is_anonymized( $surviving_order ), 'Orders of the deleted user are anonymized.' );
cfw_assert_same( 'deleted@site.invalid', $surviving_order->get_billing_email(), 'The billing email of the deleted user is replaced.' );
cfw_assert_same( 'Anonymized', CFW_Orders::filter_buyer_name( 'Test Customer', $surviving_order ), 'Orders list shows "Anonymized".' );
cfw_assert_same( 'Anonymized', CFW_Orders::customer_label( $surviving_order ), 'Customer column shows "Anonymized".' );
cfw_assert_same( '', wc_get_order( $recent_order->get_id() )->get_meta( '_cfw_deleted_customer' ), 'Other orders are not flagged.' );
cfw_assert( ! CFW_Orders::is_anonymized( wc_get_order( $recent_order->get_id() ) ), 'Orders of other customers are not anonymized.' );

/*
 * Users deleted outside the plugin are labelled only.
 */
$outside_user  = cfw_test_create_user( 'cfw_outside' );
$outside_order = cfw_test_create_order( $outside_user, 10 );
$cleanup_orders[] = $outside_order->get_id();

wp_delete_user( $outside_user );
cfw_assert_same( 'yes', wc_get_order( $outside_order->get_id() )->get_meta( '_cfw_deleted_customer' ), 'Orders are flagged for users deleted outside the plugin.' );
cfw_assert( ! CFW_Orders::is_anonymized( wc_get_order( $outside_order->get_id() ) ), 'Orders of users deleted outside the plugin are not anonymized.' );

/*
 * Orders: age filter.
 */
$guest_old_order   = cfw_test_create_order( 0, 300 );
$guest_older_order = cfw_test_create_order( 0, 320 );
$cleanup_orders[]  = $guest_old_order->get_id();
$cleanup_orders[]  = $guest_older_order->get_id();

$old_order_ids = CFW_Orders::get_ids( 250, 1, -1 );
cfw_assert( in_array( $guest_old_order->get_id(), $old_order_ids, true ), 'Old order is listed.' );
cfw_assert( ! in_array( $old_order->get_id(), $old_order_ids, true ), 'Anonymized orders are not listed.' );
cfw_assert( ! in_array( $recent_order->get_id(), $old_order_ids, true ), 'Recent order is not listed.' );

$total_old = CFW_Orders::count_older_than( 250 );
cfw_assert( $total_old >= 2, 'count_older_than() finds orders.' );
cfw_assert_same( $total_old, count( $old_order_ids ), 'count_older_than() matches the number of listed IDs.' );

/*
 * Orders: pagination.
 */
$page_one = CFW_Orders::get_ids( 250, 1, 1 );
$page_two = CFW_Orders::get_ids( 250, 2, 1 );
cfw_assert_same( 1, count( $page_one ), 'Orders page is limited to the requested size.' );
cfw_assert( ! array_intersect( $page_one, $page_two ), 'Order pages do not repeat orders.' );
cfw_assert( count( CFW_Orders::get_ids( 250, 1, 5000 ) ) <= CFW_MAX_PER_PAGE, 'get_ids() caps the rows per page.' );

/*
 * Orders: CSV export rows.
 */
$order_csv     = CFW_Orders::get_export_rows( 250 );
$order_csv_ids = array_map( 'intval', wp_list_pluck( $order_csv, 0 ) );
cfw_assert( in_array( $guest_old_order->get_id(), $order_csv_ids, true ), 'Order CSV export contains the old order.' );
cfw_assert( ! in_array( $old_order->get_id(), $order_csv_ids, true ), 'Order CSV export skips anonymized orders.' );
cfw_assert_same( 7, count( CFW_Orders::get_export_columns() ), 'Order CSV has 7 columns.' );

/*
 * Orders: anonymization keeps the order and drops the personal data.
 */
$anon_user        = cfw_test_create_user( 'cfw_anon' );
$anon_order       = cfw_test_create_order( $anon_user, 400 );
$cleanup_users[]  = $anon_user;
$cleanup_orders[] = $anon_order->get_id();

$anon_order->set_billing_first_name( 'Anon' );
$anon_order->set_billing_last_name( 'Ymous' );
$anon_order->set_billing_email( 'anon@example.com' );
$anon_order->set_billing_phone( '5550100' );
$anon_order->add_order_note( 'Called the customer on 555-0100.' );
$anon_order->save();

cfw_assert( ! CFW_Orders::is_anonymized( $anon_order ), 'A new order is not anonymized.' );
cfw_assert_same( 1, CFW_Orders::anonymize( array( $anon_order->get_id() ) ), 'One order is anonymized.' );

$anonymized = wc_get_order( $anon_order->get_id() );
cfw_assert( $anonymized instanceof WC_Order, 'Anonymized orders are kept.' );
cfw_assert_same( true, CFW_Orders::is_anonymized( $anonymized ), 'The order is flagged as anonymized.' );
cfw_assert_same( 0, $anonymized->get_customer_id(), 'Anonymized orders are detached from the customer.' );
cfw_assert( false === strpos( (string) $anonymized->get_billing_email(), 'anon@example.com' ), 'The billing email is replaced.' );
cfw_assert( false === strpos( (string) $anonymized->get_billing_last_name(), 'Ymous' ), 'The billing name is replaced.' );
cfw_assert_same( 12.5, (float) $anonymized->get_total(), 'The order total is kept.' );
cfw_assert_same( 'Anonymized', CFW_Orders::customer_label( $anonymized ), 'The customer column shows "Anonymized".' );
cfw_assert_same( 'Anonymized', CFW_Orders::filter_buyer_name( 'Anon Ymous', $anonymized ), 'The orders list shows "Anonymized".' );
cfw_assert(
	! in_array( 'Called the customer on 555-0100.', wp_list_pluck( wc_get_order_notes( array( 'order_id' => $anon_order->get_id() ) ), 'content' ), true ),
	'Order notes are removed.'
);
cfw_assert_same( 0, CFW_Orders::anonymize( array( $anon_order->get_id() ) ), 'Already anonymized orders are skipped.' );
cfw_assert( ! in_array( $anon_order->get_id(), CFW_Orders::get_ids( 250, 1, -1 ), true ), 'Anonymized orders are hidden from the list.' );

/*
 * Orders: deletion removes the order from the active storage.
 */
cfw_assert_same( 2, CFW_Orders::delete( array( $old_order->get_id(), $recent_order->get_id() ) ), 'Two orders are deleted.' );
cfw_assert( ! wc_get_order( $old_order->get_id() ), 'Deleted order is gone from the active storage.' );
cfw_assert( ! in_array( $old_order->get_id(), CFW_Orders::get_ids( 250, 1, -1 ), true ), 'Deleted order is no longer listed.' );

$cleanup_orders = array_diff( $cleanup_orders, array( $old_order->get_id(), $recent_order->get_id() ) );

/*
 * Clean up the remaining fixtures.
 */
foreach ( $cleanup_orders as $order_id ) {
	cfw_test_drop_order( $order_id );
}

foreach ( $cleanup_posts as $post_id ) {
	wp_delete_post( $post_id, true );
}

foreach ( $cleanup_users as $user_id ) {
	wp_delete_user( $user_id );
}

printf( "\n%d assertions passed, %d failed\n", $GLOBALS['cfw_test_results']['passed'], $GLOBALS['cfw_test_results']['failed'] );

if ( $GLOBALS['cfw_test_results']['failed'] > 0 ) {
	exit( 1 );
}
