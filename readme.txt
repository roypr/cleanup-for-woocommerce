=== Store Cleanup for WooCommerce ===
Contributors: storecleanup
Tags: woocommerce, cleanup, users, orders, hpos
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 7.1
WC tested up to: 11.1
Stable tag: 1.1.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Review old customers and orders and delete them manually, without breaking the store.

== Description ==

Store Cleanup for WooCommerce helps you get rid of data you no longer need.

**Cleanup Users**

* Filter customers by the number of orders they placed, the days since their last login and the days since their last order.
* Exclude whole roles from the cleanup, for example shop managers or subscribers.
* Review the results in a paged table with the order count, last login and last order date.
* Show 20, 50, 100, 200, 500 rows per page.
* Delete selected users manually, one row action or bulk.
* Posts, pages and media of a deleted user are reassigned to an administrator, never deleted.
* Orders of a deleted customer are kept and anonymized automatically.

**Cleanup Orders**

* List orders older than a chosen number of days.
* Review them in a paged table and delete them manually.
* Show 20, 50, 100, 200, 500 rows per page.
* Anonymize selected orders: the personal data is replaced, the customer link and the order notes are removed, the order and its totals are kept.
* Anonymized orders are hidden from the list and the CSV export.
* Deleted orders are removed permanently, together with their WooCommerce lookup and analytics data.

**CSV export**

Both sections export the current filtered result as CSV.

**Compatibility**

Works with the legacy posts order storage, with High-Performance Order Storage (HPOS)
and in compatibility (sync) mode. All lookups and deletions go through the
WooCommerce CRUD API, so custom order tables, lookup tables, analytics data and
privacy data stay in sync.

== Installation ==

1. Upload the plugin to `/wp-content/plugins/`.
2. Activate the plugin through the *Plugins* screen.
3. Open **Store Cleanup** in the WordPress admin menu.

== Frequently Asked Questions ==

= Does the plugin delete anything automatically? =

No. It only lists data. Users and orders are deleted when you select them and confirm
the deletion.

= Are administrator accounts safe? =

The current user, administrators and super admins can never be deleted from the plugin.
Roles you check under *Exclude roles* are left out of the list, the CSV export and the
deletion, so editors or shop managers can be protected with one click.

= What happens to the posts, pages and media of a deleted user? =

They are kept and reassigned to the user selected under *Reassign content to*, which
offers the administrators of the site and defaults to the current user. A deletion is
skipped when no such user exists, so content is never dropped.

= What happens to the orders of a deleted customer? =

They are kept and anonymized: the personal data is replaced, the customer link and the
order notes are removed. Users deleted outside the plugin only get the "Deleted Customer"
label and can still be anonymized manually from the Cleanup Orders screen.

= Can a deleted order be restored? =

No. Orders are force deleted, together with their analytics data. Export a CSV of the
list first if you need a record.

= What does anonymizing an order do? =

It replaces the billing and shipping personal data, the IP address and the user agent,
detaches the customer and removes the order notes. The order itself, its items and its
totals are kept.

== Changelog ==

= 1.1.1 =
* Github action fix

= 1.1.0 =
* Added a role filter: users with an excluded role are left out of the cleanup
* Content of a deleted user is reassigned to an administrator instead of being deleted

= 1.0.3 =
* Display user roles

= 1.0.2 =
* Added manual order anonymization
* Orders of users deleted from the plugin are anonymized automatically
* Anonymized orders are hidden from the orders list

= 1.0.1 =
* Added selectable rows per page

= 1.0.0 =
* First release.
