<?php
/**
 * fishotel_cleanroom_stay_sizes(): the product and the size of tank groups
 * by id — what the Packing section asks for a fish that was reserved from
 * a group (`_fh_stay`) and has no product of its own on the order. One
 * query for every id asked, read only; nothing while the section is
 * switched off or its tables are not there.
 *
 * A stand-in $wpdb answering the one query, invented groups.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/stay-sizes-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-store.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Store;

/**
 * The one table this reads, and every query it was sent.
 */
class Fh_Stays_Wpdb {
	public $prefix  = 'wp_';
	public $queries = array();
	public $writes  = 0;
	public $rows    = array(
		array( 'id' => '7', 'product_id' => '100', 'size_slug' => 'mid' ),
		array( 'id' => '8', 'product_id' => null, 'size_slug' => 'small' ),
		array( 'id' => '9', 'product_id' => '110', 'size_slug' => null ),
	);
	public function prepare( $query, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return vsprintf( str_replace( array( '%d', '%s' ), array( '%d', "'%s'" ), $query ), $args );
	}
	public function get_results( $query, $output = null ) {
		$this->queries[] = (string) $query;
		preg_match( '/IN \(([0-9, ]+)\)/', (string) $query, $m );
		$ids = isset( $m[1] ) ? array_map( 'intval', explode( ',', $m[1] ) ) : array();
		return array_values( array_filter( $this->rows, static function ( $row ) use ( $ids ) {
			return in_array( (int) $row['id'], $ids, true );
		} ) );
	}
	public function query( $query ) {
		$this->writes++;
		return 0;
	}
	public function insert() {
		$this->writes++;
		return 0;
	}
	public function update() {
		$this->writes++;
		return 0;
	}
}

defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' ); // As WordPress has it.
$GLOBALS['wpdb'] = new Fh_Stays_Wpdb();
$tables          = new \ReflectionProperty( Store::class, 'tables_exist' );
if ( PHP_VERSION_ID < 80100 ) {
	$tables->setAccessible( true );
}
$tables->setValue( null, true );

echo "1. The store: one read for every group asked\n";
$store = new Store();
check( 'the method is there', method_exists( $store, 'stay_sizes' ) );
if ( method_exists( $store, 'stay_sizes' ) ) {
	$out = $store->stay_sizes( array( 9, '7', 7, 0, -3, 'x', 8, 44 ) );
	check_same(
		'each group found: its product (0 without one) and its size slug (\'\' without one); a group that is not there is left out',
		array(
			7 => array( 'product_id' => 100, 'size_slug' => 'mid' ),
			8 => array( 'product_id' => 0, 'size_slug' => 'small' ),
			9 => array( 'product_id' => 110, 'size_slug' => '' ),
		),
		$out
	);
	check_same( 'one query, of the stays table, for the ids that are ids', 1, count( $GLOBALS['wpdb']->queries ) );
	check( '… naming only id, product and size', false !== strpos( $GLOBALS['wpdb']->queries[0], 'SELECT id, product_id, size_slug FROM wp_fh_stays WHERE id IN (9,7,8,44)' ), $GLOBALS['wpdb']->queries[0] );
	$GLOBALS['wpdb']->queries = array();
	check_same( 'nothing asked: no query', array(), $store->stay_sizes( array( 0, 'x' ) ) );
	check_same( '… and no query sent', array(), $GLOBALS['wpdb']->queries );
	check_same( 'it never writes', 0, $GLOBALS['wpdb']->writes );
}

echo "2. The contract\n";
check( 'fishotel_cleanroom_stay_sizes() is there', function_exists( 'fishotel_cleanroom_stay_sizes' ) );
if ( function_exists( 'fishotel_cleanroom_stay_sizes' ) ) {
	$booted = new \ReflectionProperty( Clean_Room::class, 'booted' );
	if ( PHP_VERSION_ID < 80100 ) {
		$booted->setAccessible( true );
	}
	$booted->setValue( null, false );
	$GLOBALS['wpdb']->queries = array();
	check_same( 'the section switched off: nothing, and no query', array( array(), array() ), array( fishotel_cleanroom_stay_sizes( array( 7 ) ), $GLOBALS['wpdb']->queries ) );
	$booted->setValue( null, true );
	check_same( 'switched on: the groups', array( 7 => array( 'product_id' => 100, 'size_slug' => 'mid' ) ), fishotel_cleanroom_stay_sizes( array( 7 ) ) );
	check_same( 'something that is not a list: nothing', array(), fishotel_cleanroom_stay_sizes( 'x' ) );
	$tables->setValue( null, false );
	check_same( 'the tables not there: nothing', array(), fishotel_cleanroom_stay_sizes( array( 7 ) ) );
	$booted->setValue( null, false );
}

fh_finish();
