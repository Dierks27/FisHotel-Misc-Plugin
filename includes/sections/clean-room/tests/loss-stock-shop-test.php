<?php
/**
 * Loss and the shop's stock — the WooCommerce side itself
 * (Loss_Stock_Shop), against stand-ins for WordPress's options table,
 * WooCommerce's product and the Shop App's person:
 *
 *   - the per-product lock is taken by one request only, also when two
 *     ask in the same moment and when an old lock is taken over;
 *   - a live lock is never taken over; a lock older than 30 seconds is;
 *   - a product in the Trash reads as in the Trash;
 *   - the product note names the person whose PIN opened the Shop App,
 *     not the shared "Shop staff" account.
 *
 * Every name is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/loss-stock-shop-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Loss_Stock_Shop;

/**
 * The options table, as the lock's three queries use it.
 */
class Test_Options_Db {
	public $options = 'wp_options';
	public $rows    = array();   // option_name => option_value.
	public $queries = array();
	public $before_insert = null; // A callable run just before an INSERT lands (another request).

	public function prepare( $sql, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		foreach ( $args as $arg ) {
			$sql = preg_replace( '/%s/', "'" . addslashes( (string) $arg ) . "'", $sql, 1 );
		}
		return $sql;
	}
	public function query( $sql ) {
		$this->queries[] = $sql;
		if ( preg_match( "/^INSERT IGNORE INTO wp_options \(option_name, option_value, autoload\) VALUES \('([^']*)', '([^']*)', '(no|off)'\)$/", $sql, $m ) ) {
			if ( is_callable( $this->before_insert ) ) {
				$run                 = $this->before_insert;
				$this->before_insert = null;
				$run();
			}
			if ( isset( $this->rows[ $m[1] ] ) ) {
				return 0;
			}
			$this->rows[ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'$/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[2] ] ) && $this->rows[ $m[2] ] === $m[3] ) {
				$this->rows[ $m[2] ] = $m[1];
				return 1;
			}
			return 0;
		}
		if ( preg_match( "/^DELETE FROM wp_options WHERE option_name = '([^']*)'$/", $sql, $m ) ) {
			$had = isset( $this->rows[ $m[1] ] );
			unset( $this->rows[ $m[1] ] );
			return $had ? 1 : 0;
		}
		throw new RuntimeException( 'unexpected query: ' . $sql );
	}
	public function get_var( $sql ) {
		$this->queries[] = $sql;
		if ( preg_match( "/^SELECT option_value FROM wp_options WHERE option_name = '([^']*)'( LIMIT 1)?$/", $sql, $m ) ) {
			return $this->rows[ $m[1] ] ?? null;
		}
		throw new RuntimeException( 'unexpected query: ' . $sql );
	}
}

$GLOBALS['fh_ls_status'] = array( 12 => 'publish', 14 => 'trash' );
function wc_get_product( $id = 0 ) {
	if ( ! isset( $GLOBALS['fh_ls_status'][ (int) $id ] ) ) {
		return false;
	}
	return new class( (int) $id ) {
		private $id;
		public function __construct( $id ) {
			$this->id = $id;
		}
		public function get_name() {
			return 'Test Fish ' . $this->id;
		}
		public function get_status() {
			return $GLOBALS['fh_ls_status'][ $this->id ];
		}
		public function is_type( $type ) {
			return 'simple' === $type;
		}
		public function managing_stock() {
			return true;
		}
		public function get_stock_quantity() {
			return 2;
		}
	};
}

$GLOBALS['fh_ls_person'] = null;
function fishotel_shop_app_person() {
	return $GLOBALS['fh_ls_person'];
}
function get_userdata( $id ) {
	$names = array( 1 => 'Owner Admin', 5 => 'Shop staff' );
	return isset( $names[ (int) $id ] ) ? (object) array( 'ID' => (int) $id, 'display_name' => $names[ (int) $id ] ) : false;
}

$shop = new Loss_Stock_Shop();
$key  = Loss_Stock_Shop::LOCK_PREFIX . '12';

echo "1. The lock: one request at a time\n";
$GLOBALS['wpdb'] = new Test_Options_Db();
check( 'free: taken', true === $shop->lock( 12 ) && isset( $GLOBALS['wpdb']->rows[ $key ] ) );
check( 'held a moment ago by someone else: not taken', false === $shop->lock( 12 ) );
$GLOBALS['wpdb']->rows[ $key ] = (string) ( time() - 5 );
check( 'held 5 seconds ago: still not taken over', false === $shop->lock( 12 ) && (string) ( time() - 5 ) === $GLOBALS['wpdb']->rows[ $key ] );
$shop->unlock( 12 );
check( 'given back: gone, and free again', ! isset( $GLOBALS['wpdb']->rows[ $key ] ) && true === $shop->lock( 12 ) );
$shop->unlock( 12 );
check( 'another product has its own lock', true === $shop->lock( 12 ) && true === $shop->lock( 13 ) );
$shop->unlock( 12 );
$shop->unlock( 13 );

echo "2. Two requests in the same moment: only one gets it\n";
$GLOBALS['wpdb']                = new Test_Options_Db();
$GLOBALS['wpdb']->before_insert = function () use ( $key ) {
	$GLOBALS['wpdb']->rows[ $key ] = (string) ( time() - 1 ); // The other request's insert landed first.
};
check( 'the second one finds it taken', false === $shop->lock( 12 ) );

echo "3. An old lock (a request that died): taken over by one request only\n";
$GLOBALS['wpdb']               = new Test_Options_Db();
$GLOBALS['wpdb']->rows[ $key ] = (string) ( time() - 120 );
check( 'older than 30 seconds: taken over', true === $shop->lock( 12 ) && (string) time() === $GLOBALS['wpdb']->rows[ $key ] );
$GLOBALS['wpdb']->rows[ $key ] = (string) ( time() - 120 );
$stale                         = $GLOBALS['wpdb']->rows[ $key ];
// Another request took it over between this one's read and its take-over.
$GLOBALS['wpdb']->before_insert = function () use ( $key ) {
	$GLOBALS['wpdb']->rows[ $key ] = (string) ( time() - 120 );
};
$db = $GLOBALS['wpdb'];
$GLOBALS['wpdb'] = new class( $db, $key ) extends Test_Options_Db {
	private $inner;
	private $k;
	public function __construct( $inner, $k ) {
		$this->inner = $inner;
		$this->k     = $k;
	}
	public function prepare( $sql, ...$args ) {
		return $this->inner->prepare( $sql, ...$args );
	}
	public function query( $sql ) {
		if ( 0 === strpos( $sql, 'UPDATE' ) ) {
			$this->inner->rows[ $this->k ] = (string) time(); // The other request won the take-over.
		}
		return $this->inner->query( $sql );
	}
	public function get_var( $sql ) {
		return $this->inner->get_var( $sql );
	}
};
check( 'two take over the same old lock: the later one does not get it', false === $shop->lock( 12 ) );

echo "4. The product as Loss_Stock reads it\n";
$GLOBALS['wpdb'] = new Test_Options_Db();
$p               = $shop->product( 14 );
check( 'a product in the Trash reads as in the Trash', is_array( $p ) && 'trash' === $p['status'] );
$p = $shop->product( 12 );
check( 'a published one reads as published', is_array( $p ) && 'publish' === $p['status'] && 'Test Fish 12' === $p['name'] );
check( 'no product: null', null === $shop->product( 99 ) );

echo "5. Who the product note names\n";
check_same( 'a person in wp-admin', 'Owner Admin', $shop->who( 1 ) );
$GLOBALS['fh_ls_person'] = array( 'id' => 3, 'name' => 'Pat Example', 'user_id' => 5, 'device_id' => 2, 'device' => 'Fish room phone' );
check_same( 'the Shop App with a PIN, the shared account: the person whose PIN it was', 'Pat Example', $shop->who( 5 ) );
check_same( 'the Shop App person does not rename someone else', 'Owner Admin', $shop->who( 1 ) );
$GLOBALS['fh_ls_person'] = null;
check_same( 'no Shop App person: the account', 'Shop staff', $shop->who( 5 ) );

fh_finish();
