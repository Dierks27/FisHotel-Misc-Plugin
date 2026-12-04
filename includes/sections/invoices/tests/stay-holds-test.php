<?php
/**
 * Store::stay_holds() — the Clean Room's door to the invoice builder's own
 * lookup ("N on other open invoices", Store::stay_reservations()), narrowed
 * to the invoices a customer can actually pay: PUBLISHED (not a draft, not
 * paid, not withdrawn, not in the Trash) and whose product is published in
 * the shop (a product put in the Trash by hand holds nothing at once). One
 * row per tank group and invoice: the fish, who it is for (the customer's
 * name, else the handle), the day it was published (site date) and the
 * invoice's own page. stay_reservations() is unchanged (drafts and
 * published, as the builder has always counted).
 *
 * A stand-in $wpdb records the SQL and answers with canned rows.
 *
 * Run from the plugin root:  php includes/sections/invoices/tests/stay-holds-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Invoices\Store;

if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

class Fh_Holds_Wpdb {
	public $prefix     = 'wp_';
	public $posts      = 'wp_posts';
	public $last_error = '';
	public $queries    = array();
	public $answer     = array();

	public function prepare( $sql, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		foreach ( $args as $arg ) {
			$sql = preg_replace( '/%[sdf]/', is_numeric( $arg ) ? (string) $arg : "'" . $arg . "'", $sql, 1 );
		}
		return $sql;
	}

	public function get_results( $sql, $output = null ) {
		$this->queries[] = $sql;
		return $this->answer;
	}
}

$GLOBALS['wpdb'] = new Fh_Holds_Wpdb();
update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
$store = new Store();

echo "1. The query: the builder's lookup, narrowed to what a customer can pay\n";
$has = method_exists( $store, 'stay_holds' );
check( 'Store::stay_holds() exists', $has );
$GLOBALS['wpdb']->answer = array(
	array(
		'stay_id'       => '11',
		'invoice_id'    => '501',
		'qty'           => '1',
		'customer_name' => 'Maria Testwell',
		'handle'        => 'mariatest',
		'published_at'  => '2026-12-02 03:30:00', // UTC: still 12/1 on the site's clock (America/Chicago).
	),
	array(
		'stay_id'       => '13',
		'invoice_id'    => '502',
		'qty'           => '2',
		'customer_name' => '',
		'handle'        => 'ottosample',
		'published_at'  => '2026-11-28 18:00:00',
	),
);
$rows = $has ? $store->stay_holds( array( 11, 13, 0, 'x' ) ) : array();
$sql  = (string) end( $GLOBALS['wpdb']->queries );
check( 'fish lines of these groups only', false !== strpos( $sql, "l.kind = 'fish'" ) && false !== strpos( $sql, 'l.stay_id IN (11,13)' ) );
check( 'published invoices only: not drafts, not paid, not withdrawn, not in the Trash', false !== strpos( $sql, "i.state = 'published'" ) && false === strpos( $sql, "'draft'" ) );
check( 'and only while the invoice\'s product is published in the shop', 1 === preg_match( "/INNER JOIN wp_posts p ON p\.ID = i\.product_id/", $sql ) && false !== strpos( $sql, "p.post_status = 'publish'" ) );
check( 'one row per group and invoice', false !== strpos( $sql, 'GROUP BY l.stay_id, l.invoice_id' ) );
check_same(
	'the rows: group, invoice, fish, who (name, else handle), whose invoice (account, e-mail), site date, the invoice\'s page',
	array(
		array(
			'stay_id'    => 11,
			'invoice_id' => 501,
			'qty'        => 1,
			'who'        => 'Maria Testwell',
			'customer_id' => 0,
			'email'       => '',
			'date'       => '2026-12-01',
			'url'        => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=501',
		),
		array(
			'stay_id'    => 13,
			'invoice_id' => 502,
			'qty'        => 2,
			'who'        => 'ottosample',
			'customer_id' => 0,
			'email'       => '',
			'date'       => '2026-11-28',
			'url'        => 'https://example.test/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=502',
		),
	),
	$rows
);
$before = count( $GLOBALS['wpdb']->queries );
check_same( 'no groups: nothing asked', array( array(), $before ), array( $has ? $store->stay_holds( array() ) : array(), count( $GLOBALS['wpdb']->queries ) ) );

echo "2. The builder's own count is unchanged\n";
$GLOBALS['wpdb']->answer = array( array( 'stay_id' => '11', 'qty' => '3' ) );
check_same( 'stay_reservations(): drafts and published, as before', array( 11 => 3 ), $store->stay_reservations( array( 11 ), 7 ) );
$sql = (string) end( $GLOBALS['wpdb']->queries );
check( '… its query still counts drafts and published, and leaves out the invoice being built', false !== strpos( $sql, "i.state IN ('draft','published')" ) && false !== strpos( $sql, 'i.id <> 7' ) );

echo "3. Before the tables exist: nothing\n";
update_option( Store::DB_VERSION_OPTION, '' );
check_same( 'no tables: no rows, no error', array(), $has ? $store->stay_holds( array( 11 ) ) : array() );

fh_finish();
