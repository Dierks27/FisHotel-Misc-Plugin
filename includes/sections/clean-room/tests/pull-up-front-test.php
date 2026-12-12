<?php
/**
 * Pull today, up front (0.46.28.1).
 *
 * A. "Where is this order line's fish?" — fishotel_cleanroom_line_tanks():
 *    for any order line, from its reservation (`_fh_stay`) and the Systems
 *    groups: the building, the tank and how many; nothing listed for a line
 *    with no reservation or whose group is gone. One grouped read for many
 *    orders, kept for the request, never a write; null while Systems is
 *    switched off or reserving is off (the caller then prints nothing).
 * C. The day's count for the Today page: how many fish from how many tanks
 *    for how many boxes, how many are still to pull, where the list is.
 * D. The To do tab: on a day with a pull list, Pull today is its first block.
 *
 * Invented orders, fish and ids; a stand-in $wpdb for the grouped read and
 * the stand-in shop for the rest. No WordPress, no database.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/pull-up-front-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/fake-shop-orders.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Reserve;
use FisHotel\Misc\Sections\Clean_Room\Reserve_Shop;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Todo;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

/* ------------------------------------------------------------------ */
echo "A1. The pure answer: a reservation and the groups' tanks\n";

$tanks_of = array(
	7  => array( 'tank' => 121, 'building_id' => 1, 'building_number' => 1, 'building' => 'Building 1' ),
	8  => array( 'tank' => 204, 'building_id' => 2, 'building_number' => 2, 'building' => 'North room' ),
	9  => array( 'tank' => 121, 'building_id' => 1, 'building_number' => 1, 'building' => 'Building 1' ), // A second group in the same tank.
	10 => array( 'tank' => 0, 'building_id' => 0, 'building_number' => 0, 'building' => '' ),             // Its tank was removed.
);
check( 'Reserve::line_tanks() is there', method_exists( Reserve::class, 'line_tanks' ) );
if ( method_exists( Reserve::class, 'line_tanks' ) ) {
	check_same(
		'one tank: the building, the tank and how many',
		array( array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 2 ) ),
		Reserve::line_tanks( array( 7 => 2 ), $tanks_of )
	);
	check_same(
		'a line spread over two tanks: both, building by building then tank by tank, whatever order it was reserved in',
		array(
			array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 2 ),
			array( 'building' => 'North room', 'building_id' => 2, 'tank' => 204, 'qty' => 1 ),
		),
		Reserve::line_tanks( array( 8 => 1, 7 => 2 ), $tanks_of )
	);
	check_same(
		'two groups in the same tank are one tank to pull from',
		array( array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 3 ) ),
		Reserve::line_tanks( array( 7 => 2, 9 => 1 ), $tanks_of )
	);
	check_same( 'no reservation: nothing listed', array(), Reserve::line_tanks( array(), $tanks_of ) );
	check_same( 'a group that is gone, or has no tank: not listed (its fish are "tank not known")', array( array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 1 ) ), Reserve::line_tanks( array( 7 => 1, 44 => 2, 10 => 1 ), $tanks_of ) );
}

echo "A1b. The reservation in the order it was made (a refunded fish must come off the same tank on both lists)\n";
check( 'Reserve::line_held() is there', method_exists( Reserve::class, 'line_held' ) );
if ( method_exists( Reserve::class, 'line_held' ) ) {
	check_same(
		'group by group, in the order the reservation lists them; a group that is gone or has no tank: tank 0 (not known)',
		array(
			array( 'building' => 'North room', 'building_id' => 2, 'tank' => 204, 'qty' => 2 ),
			array( 'building' => '', 'building_id' => 0, 'tank' => 0, 'qty' => 1 ),
			array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 1 ),
			array( 'building' => '', 'building_id' => 0, 'tank' => 0, 'qty' => 1 ),
		),
		Reserve::line_held( array( 8 => 2, 44 => 1, 7 => 1, 10 => 1 ), $tanks_of )
	);
	check_same( 'no reservation: nothing', array(), Reserve::line_held( array(), $tanks_of ) );
	// Pull today places the fish still shipping in that same order: 3 reserved (2 in tank 204, then 1 in 121), 1 refunded.
	$fh_pulled = Reserve::pull(
		array( array( 'qty' => 2, 'held' => array( 8 => 2, 7 => 1 ), 'order_id' => 1290, 'ref' => 'r1', 'name' => 'Test Tang', 'number' => '1290' ) ),
		array(
			8 => array( 'building_id' => 2, 'tank_number' => 204, 'building_label' => 'North room', 'species' => 'Test Tang' ),
			7 => array( 'building_id' => 1, 'tank_number' => 121, 'building_label' => 'Building 1', 'species' => 'Test Tang' ),
		),
		array()
	);
	$fh_where = array();
	foreach ( $fh_pulled['buildings'] as $fh_b ) {
		foreach ( $fh_b['tanks'] as $fh_t ) {
			$fh_where[ $fh_t['number'] ] = array_sum( array_column( $fh_t['rows'], 'qty' ) );
		}
	}
	check_same( '… Pull today: a refund leaves both fish in tank 204, none from 121 — the first fish of line_held()', array( 204 => 2 ), $fh_where );
}

/* ------------------------------------------------------------------ */
echo "A2. The grouped read (a stand-in \$wpdb)\n";

/**
 * The three tables this reads, and every query it was sent.
 */
class Fh_Line_Tanks_Wpdb {
	public $prefix  = 'wp_';
	public $queries = array();
	public $writes  = 0;
	public $meta    = array(
		array( 'order_item_id' => '501', 'meta_value' => '{"7":2}' ),
		array( 'order_item_id' => '502', 'meta_value' => '{"7":2,"8":1}' ),
		array( 'order_item_id' => '504', 'meta_value' => '{"44":1}' ),
	);
	public $stays   = array(
		array( 'id' => '7', 'tank_number' => '121', 'building_id' => '1', 'building_number' => '1', 'building_name' => '' ),
		array( 'id' => '8', 'tank_number' => '204', 'building_id' => '2', 'building_number' => '2', 'building_name' => 'North room' ),
	);
	public $buildings = 2;
	public function prepare( $query, ...$args ) {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return vsprintf( str_replace( array( '%d', '%s' ), array( '%d', "'%s'" ), $query ), $args );
	}
	private function ids( $query ) {
		preg_match( '/IN \(([0-9, ]+)\)/', (string) $query, $m );
		return isset( $m[1] ) ? array_map( 'intval', explode( ',', $m[1] ) ) : array();
	}
	public function get_results( $query, $output = null ) {
		$this->queries[] = (string) $query;
		$ids             = $this->ids( $query );
		$rows            = false !== strpos( $query, 'order_itemmeta' ) ? $this->meta : $this->stays;
		$key             = false !== strpos( $query, 'order_itemmeta' ) ? 'order_item_id' : 'id';
		return array_values( array_filter( $rows, static function ( $row ) use ( $ids, $key ) {
			return in_array( (int) $row[ $key ], $ids, true );
		} ) );
	}
	public function get_var( $query ) {
		$this->queries[] = (string) $query;
		return (string) $this->buildings;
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
	public function delete() {
		$this->writes++;
		return 0;
	}
}

defined( 'ARRAY_A' ) || define( 'ARRAY_A', 'ARRAY_A' );
$fh_real_wpdb    = $GLOBALS['wpdb'] ?? null;
$GLOBALS['wpdb'] = new Fh_Line_Tanks_Wpdb();
$tables          = new \ReflectionProperty( Store::class, 'tables_exist' );
if ( PHP_VERSION_ID < 80100 ) {
	$tables->setAccessible( true );
}
$tables_before = $tables->getValue();
$tables->setValue( null, true );

$store = new Store();
check( 'Store::item_reservations(), stay_tanks() and building_count() are there', method_exists( $store, 'item_reservations' ) && method_exists( $store, 'stay_tanks' ) && method_exists( $store, 'building_count' ) );
if ( method_exists( $store, 'item_reservations' ) && method_exists( $store, 'stay_tanks' ) && method_exists( $store, 'building_count' ) ) {
	check_same( 'the reservations of many order lines: one read', array( 501 => array( 7 => 2 ), 502 => array( 7 => 2, 8 => 1 ), 504 => array( 44 => 1 ) ), $store->item_reservations( array( 501, '502', 503, 504, 0, 'x', 501 ) ) );
	check_same( '… one query of the order line details, for the ids that are ids', 1, count( $GLOBALS['wpdb']->queries ) );
	check( '… naming only the reservation', false !== strpos( $GLOBALS['wpdb']->queries[0], "meta_key = '_fh_stay'" ) && false !== strpos( $GLOBALS['wpdb']->queries[0], 'IN (501,502,503,504)' ), $GLOBALS['wpdb']->queries[0] );
	$GLOBALS['wpdb']->queries = array();
	check_same(
		'the groups\' tanks: one read; a group that is not there is left out',
		array(
			7 => array( 'tank' => 121, 'building_id' => 1, 'building_number' => 1, 'building' => 'Building 1' ),
			8 => array( 'tank' => 204, 'building_id' => 2, 'building_number' => 2, 'building' => 'North room' ),
		),
		$store->stay_tanks( array( 8, 7, 44 ) )
	);
	check_same( '… one query', 1, count( $GLOBALS['wpdb']->queries ) );
	check( '… of the groups with their tank and building', false !== strpos( $GLOBALS['wpdb']->queries[0], 'wp_fh_stays' ) && false !== strpos( $GLOBALS['wpdb']->queries[0], 'wp_fh_tanks' ) && false !== strpos( $GLOBALS['wpdb']->queries[0], 'wp_fh_buildings' ), $GLOBALS['wpdb']->queries[0] );
	$GLOBALS['wpdb']->queries = array();
	check_same( 'nothing asked: nothing, and no query', array( array(), array(), array() ), array( $store->item_reservations( array( 0 ) ), $store->stay_tanks( array() ), $GLOBALS['wpdb']->queries ) );
	check_same( 'the buildings the shop has', 2, $store->building_count() );
	$fh_count_sql = (string) end( $GLOBALS['wpdb']->queries );
	check( '… counting only the clean-room buildings in use (not one marked "coming soon" or taken offline, not a quarantine or temporary-tank building): reserved fish are only ever in those', false !== strpos( $fh_count_sql, "status = 'active'" ) && false !== strpos( $fh_count_sql, "area = 'clean'" ), $fh_count_sql );
}

echo "A3. The contract: fishotel_cleanroom_line_tanks()\n";
check( 'fishotel_cleanroom_line_tanks() is there', function_exists( 'fishotel_cleanroom_line_tanks' ) );
if ( function_exists( 'fishotel_cleanroom_line_tanks' ) && method_exists( Clean_Room::class, 'line_tanks_reset' ) ) {
	$booted = new \ReflectionProperty( Clean_Room::class, 'booted' );
	if ( PHP_VERSION_ID < 80100 ) {
		$booted->setAccessible( true );
	}
	$was_booted = $booted->getValue();
	add_filter( Clean_Room::LINE_TANKS_FILTER, array( Clean_Room::class, 'filter_line_tanks' ), 10, 2 ); // As boot() hooks it.
	$GLOBALS['fh_options']['fishotel_cleanroom_settings'] = array( 'reserve_sold_fish' => true );

	$booted->setValue( null, false );
	Clean_Room::line_tanks_reset();
	$GLOBALS['wpdb']->queries = array();
	check_same( 'Systems switched off: null, and no query', array( null, array() ), array( fishotel_cleanroom_line_tanks( array( 501 ) ), $GLOBALS['wpdb']->queries ) );
	check_same( '… and the filter stays null', null, apply_filters( 'fishotel_cleanroom_line_tanks', null, array( 501 ) ) );
	$booted->setValue( null, true );

	$GLOBALS['fh_options']['fishotel_cleanroom_settings'] = array( 'reserve_sold_fish' => false );
	Clean_Room::line_tanks_reset();
	check_same( 'reserving switched off (no line has a reservation to read): null', null, fishotel_cleanroom_line_tanks( array( 501 ) ) );
	$GLOBALS['fh_options']['fishotel_cleanroom_settings'] = array( 'reserve_sold_fish' => true );
	Clean_Room::line_tanks_reset();
	$GLOBALS['wpdb']->queries = array();

	// One order line handed over as the object (its details are already loaded), the others by id.
	$item = new Fh_Shop_Item( 600, 'Test Tang', 1 );
	$item->set_meta( '_fh_stay', '{"8":1}' );
	$answer = fishotel_cleanroom_line_tanks( array( 501, 502, 503, 504, $item ) );
	check_same(
		'many lines in one call: each line\'s tanks; a line with no reservation or a group that is gone has none',
		array(
			'buildings' => 2,
			'lines'     => array(
				501 => array( 'tanks' => array( array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 2 ) ), 'fish' => 2, 'held' => array( array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 2 ) ) ),
				502 => array(
					'tanks' => array(
						array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 2 ),
						array( 'building' => 'North room', 'building_id' => 2, 'tank' => 204, 'qty' => 1 ),
					),
					'fish'  => 3,
					'held'  => array(
						array( 'building' => 'Building 1', 'building_id' => 1, 'tank' => 121, 'qty' => 2 ),
						array( 'building' => 'North room', 'building_id' => 2, 'tank' => 204, 'qty' => 1 ),
					),
				),
				503 => array( 'tanks' => array(), 'fish' => 0, 'held' => array() ),
				504 => array( 'tanks' => array(), 'fish' => 0, 'held' => array( array( 'building' => '', 'building_id' => 0, 'tank' => 0, 'qty' => 1 ) ) ),
				600 => array( 'tanks' => array( array( 'building' => 'North room', 'building_id' => 2, 'tank' => 204, 'qty' => 1 ) ), 'fish' => 1, 'held' => array( array( 'building' => 'North room', 'building_id' => 2, 'tank' => 204, 'qty' => 1 ) ) ),
			),
		),
		$answer
	);
	$count = count( $GLOBALS['wpdb']->queries );
	check( 'one grouped read: the details of the lines asked by id, their groups, the buildings — three queries whatever the number of orders', 3 === $count, implode( "\n", $GLOBALS['wpdb']->queries ) );
	$again = fishotel_cleanroom_line_tanks( array( 502, 501 ) );
	check_same( 'asked again in the same request: the same answer, no new query', array( $answer['lines'][502], $answer['lines'][501], $count ), array( $again['lines'][502], $again['lines'][501], count( $GLOBALS['wpdb']->queries ) ) );
	check_same( 'the filter gives the same answer', $answer['lines'][501], apply_filters( 'fishotel_cleanroom_line_tanks', null, array( 501 ) )['lines'][501] );
	// A new line whose groups were already read this request: its groups are not read again.
	$fh_new = new Fh_Shop_Item( 601, 'Test Tang', 2 );
	$fh_new->set_meta( '_fh_stay', '{"8":1,"7":1}' );
	$fh_before = count( $GLOBALS['wpdb']->queries );
	$fh_more   = fishotel_cleanroom_line_tanks( array( $fh_new ) );
	check_same( 'a new line in groups already read: its tanks, and no new query (a group is read once a request)', array( 2, $fh_before ), array( (int) ( $fh_more['lines'][601]['fish'] ?? -1 ), count( $GLOBALS['wpdb']->queries ) ), implode( "\n", array_slice( $GLOBALS['wpdb']->queries, $fh_before ) ) );
	check_same( 'something else answered the filter first: its answer passes through untouched', array( 'from' => 'elsewhere' ), Clean_Room::filter_line_tanks( array( 'from' => 'elsewhere' ), array( 501 ) ) );
	/** An order line that breaks when its details are read. */
	class Fh_Broken_Item {
		public function get_id() {
			return 700;
		}
		public function get_meta( $key ) {
			throw new \RuntimeException( 'broken line' );
		}
	}
	check_same( 'an order line that breaks when read: null, never an error for the page that asked', null, fishotel_cleanroom_line_tanks( array( new Fh_Broken_Item() ) ) );
	check_same( 'nothing to ask: no lines', array( 'buildings' => 2, 'lines' => array() ), fishotel_cleanroom_line_tanks( array() ) );
	check_same( 'something that is not a list: null', null, fishotel_cleanroom_line_tanks( 'x' ) );
	check_same( 'it never writes', 0, $GLOBALS['wpdb']->writes );

	Clean_Room::line_tanks_reset();
	$tables->setValue( null, false );
	check_same( 'the tables not there: null', null, fishotel_cleanroom_line_tanks( array( 501 ) ) );

	// The Today page asks for the day's count twice (its line and its Pull today block): the room is built once.
	$fh_memo = new \ReflectionProperty( Clean_Room::class, 'memo' );
	if ( PHP_VERSION_ID < 80100 ) {
		$fh_memo->setAccessible( true );
	}
	$fh_memo->setValue( null, array( 'summary' => array( 'already' => 'read' ) ) );
	check_same( 'the day\'s count asked twice in one request: the first answer, nothing read again', array( 'already' => 'read' ), Clean_Room::todo_summary() );
	// line_tanks_reset() forgets the room it read as well, so the next count reads the room again.
	$fh_room = new \ReflectionProperty( Clean_Room::class, 'today_room' );
	if ( PHP_VERSION_ID < 80100 ) {
		$fh_room->setAccessible( true );
	}
	$fh_room->setValue( null, array( 'read' => 'before the reset' ) );
	Clean_Room::line_tanks_reset();
	check_same( 'line_tanks_reset(): the stored room and the stored count are both forgotten (the next count reads the room again)', array( null, array() ), array( $fh_room->getValue(), $fh_memo->getValue() ) );
	Clean_Room::line_tanks_reset();
	$booted->setValue( null, $was_booted );
	unset( $GLOBALS['fh_options']['fishotel_cleanroom_settings'] );
	Clean_Room::line_tanks_reset();
}
$tables->setValue( null, $tables_before );
$GLOBALS['wpdb'] = $fh_real_wpdb;

/* ------------------------------------------------------------------ */
echo "C1. The day's count (pure)\n";

$pull = array(
	'buildings' => array(
		array( 'id' => 1, 'label' => 'Building 1', 'tanks' => array(
			array( 'number' => 121, 'rows' => array( array( 'order_id' => 1234, 'qty' => 2, 'shipped' => false ), array( 'order_id' => 1240, 'qty' => 1, 'shipped' => true ) ) ),
			array( 'number' => 124, 'rows' => array( array( 'order_id' => 1240, 'qty' => 1, 'shipped' => true ) ) ),
		) ),
		array( 'id' => 2, 'label' => 'Building 2', 'tanks' => array(
			array( 'number' => 221, 'rows' => array( array( 'order_id' => 1234, 'qty' => 1, 'shipped' => false ) ) ),
		) ),
	),
	'unknown'   => array( array( 'order_id' => 1251, 'qty' => 1, 'shipped' => false ) ),
	'loose'     => array( array( 'order_id' => 1251, 'qty' => 2, 'shipped' => false ) ),
	'fish'      => 8,
	'shipped'   => 2,
	'left'      => 6,
	'boxes'     => 3,
);
check( 'Reserve::pull_count() is there', method_exists( Reserve::class, 'pull_count' ) );
if ( method_exists( Reserve::class, 'pull_count' ) ) {
	check_same(
		'every fish, the tanks they come out of, the boxes, the fish still to pull and those with no tank known',
		array( 'fish' => 8, 'tanks' => 3, 'boxes' => 3, 'left' => 6, 'unknown' => 1 ),
		Reserve::pull_count( $pull )
	);
	$no_boxes = $pull;
	unset( $no_boxes['boxes'] );
	check_same( 'a list kept from before this version has no box count: its orders are counted', 3, Reserve::pull_count( $no_boxes )['boxes'] );
	check_same( 'no list, or a day with no fish: nothing', array( null, null ), array( Reserve::pull_count( array() ), Reserve::pull_count( array( 'buildings' => array(), 'unknown' => array(), 'loose' => array(), 'fish' => 0, 'left' => 0 ) ) ) );
	check_same( 'the words: "8 fish from 3 tanks for 3 boxes"', '8 fish from 3 tanks for 3 boxes', Reserve::pull_count_text( Reserve::pull_count( $pull ) ) );
	check_same( '… one of each', '1 fish from 1 tank for 1 box', Reserve::pull_count_text( array( 'fish' => 1, 'tanks' => 1, 'boxes' => 1, 'left' => 1, 'unknown' => 0 ) ) );
	check_same( '… no tank known at all', '2 fish for 1 box', Reserve::pull_count_text( array( 'fish' => 2, 'tanks' => 0, 'boxes' => 1, 'left' => 2, 'unknown' => 2 ) ) );
	check_same( 'not shipped yet (nothing on the list is ticked by hand: a fish counts once its order ships)', '6 not shipped yet', Reserve::pull_left_text( Reserve::pull_count( $pull ) ) );
	check_same( '… one of them', '1 not shipped yet', Reserve::pull_left_text( array( 'fish' => 8, 'left' => 1 ) ) );
	check_same( '… every one shipped', 'All shipped', Reserve::pull_left_text( array( 'fish' => 8, 'left' => 0 ) ) );
	$fh_gone = $pull;
	$fh_gone['unknown'][] = array( 'order_id' => 1252, 'qty' => 2, 'shipped' => true );
	check_same( 'a fish with no known tank that has already shipped is not counted as one to find', 1, Reserve::pull_count( $fh_gone )['unknown'] );
	check_same( 'the fish with no known tank: says what to do', '1 fish has no known tank. Open the list and, under "It is in a tank already", pick its tank.', Reserve::pull_unknown_text( Reserve::pull_count( $pull ) ) );
	check_same( '… two of them', '2 fish have no known tank. Open the list and, under "It is in a tank already", pick their tanks.', Reserve::pull_unknown_text( array( 'unknown' => 2 ) ) );
	check_same( '… none: nothing said', '', Reserve::pull_unknown_text( array( 'unknown' => 0 ) ) );
}

/* ------------------------------------------------------------------ */
echo "C2/D. On the shop: the count beside the list, and the list first on To do\n";

class FST_Shipment {
	public static function get_by_order( $order_id ) {
		return array();
	}
}
add_filter( 'fishotel_cleanroom_batch_present', '__return_true_for_pull_first' );
function __return_true_for_pull_first() {
	return true;
}

$GLOBALS['fh_now'] = '2026-04-01 09:00:00';
$today             = (string) current_time( 'Y-m-d' );
$tomorrow          = Replay::add_days( $today, 1 );
$settings          = Settings::get();
$protocols         = Settings::protocols();

function fh_place( Fake_Store $store, $tank_number, $species, $qty, array $more = array() ) {
	global $today, $settings;
	$tank = $store->tank_by_number( $tank_number );
	$date = Replay::add_days( $today, -40 );
	$id   = $store->create_stay( array_merge( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => (int) $tank['id'] ), $more ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => (int) $tank['id'], 'event_at' => Front_Desk::event_at_for_date( $date, $today ) ), $today, $settings );
	$store->record_event( $id, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . Replay::add_days( $today, -10 ), 'event_at' => gmdate( 'Y-m-d H:i:s' ) ), $today, $settings );
	return $id;
}
function fh_fresh() {
	Reserve_Shop::reset();
	Reserve_Shop::flush();
	Ship_Lines::flush();
}

$store  = new Fake_Store();
$tang   = new Fh_Shop_Product( 501, 'Test Tang', array( 'quarantined-fish' ) );
$tang_m = new Fh_Shop_Product( 502, 'Test Tang - Medium', array(), 501, array( 'pa_size' => 'medium' ) );
$s121   = fh_place( $store, 121, 'Test Tang', 2, array( 'product_id' => 501, 'size_slug' => 'medium', 'size_label' => 'Medium' ) );
$s221   = fh_place( $store, 221, 'Test Tang', 4, array( 'product_id' => 501, 'size_slug' => 'medium', 'size_label' => 'Medium' ) );

$o1 = fh_shop_order( new WC_Order( 1301, 'processing', array( '_fishotel_shipping_date' => $tomorrow ), time() - 7200 ) );
$o1->add_item( 'Test Tang - Medium', 3, $tang_m, array( 'pa_size' => 'medium' ) ); // 2 from 121, 1 from 221.
$o2 = fh_shop_order( new WC_Order( 1302, 'processing', array( '_fishotel_shipping_date' => $tomorrow ), time() - 3600 ) );
$o2->add_item( 'Test Tang - Medium', 1, $tang_m, array( 'pa_size' => 'medium' ) );
fh_fresh();
$room = $store->room( $today, $settings, $protocols );
check( 'the day has a pull list', ! empty( $room['todo']['pull']['fish'] ) );

$summary = Todo::summary( $room['todo'], 'https://example.test/wp-admin/admin.php?page=fishotel-misc-clean-room&tab=todo' );
check_same(
	'the To do count carries the pull count: 4 fish from 2 tanks for 2 boxes, 4 still to pull',
	array( 'fish' => 4, 'tanks' => 2, 'boxes' => 2, 'left' => 4, 'unknown' => 0 ),
	isset( $summary['pull'] ) && is_array( $summary['pull'] ) ? array_intersect_key( $summary['pull'], array_flip( array( 'fish', 'tanks', 'boxes', 'left', 'unknown' ) ) ) : null
);
check_same( '… with its words and the list itself as the link (straight to it, not the top of the page)', array( '4 fish from 2 tanks for 2 boxes', '4 not shipped yet', 'https://example.test/wp-admin/admin.php?page=fishotel-misc-clean-room&tab=todo#fh-pull-today' ), array( $summary['pull']['text'] ?? '', $summary['pull']['left_text'] ?? '', $summary['pull']['url'] ?? '' ) );
check_same( 'a day with nothing to pull: no pull count', null, Todo::summary( array( 'left' => 0, 'total' => 0 ), 'u' )['pull'] ?? null );

// A combined box: two orders packed in one box are one box, not two.
$fh_box = fh_shop_order( new WC_Order( 1310, 'fulfillment', array( '_fishotel_shipping_date' => $tomorrow, '_fishotel_is_fulfillment' => '1', '_fishotel_fulfillment_sources' => '1311,1312' ), time() - 1800 ) );
$fh_s1  = fh_shop_order( new WC_Order( 1311, 'processing', array( '_fishotel_fulfilled_by_order' => '1310' ), time() - 5000 ) );
$fh_s1->add_item( 'Test Tang - Medium', 1, $tang_m, array( 'pa_size' => 'medium' ) );
$fh_s2  = fh_shop_order( new WC_Order( 1312, 'processing', array( '_fishotel_fulfilled_by_order' => '1310' ), time() - 4000 ) );
$fh_s2->add_item( 'Test Tang - Medium', 1, $tang_m, array( 'pa_size' => 'medium' ) );
fh_fresh();
$fh_boxed = Todo::summary( $store->room( $today, $settings, $protocols )['todo'], 'u' );
check_same( '… 6 fish for 3 boxes: the two orders inside the combined box are one box', array( 6, 3 ), array( (int) ( $fh_boxed['pull']['fish'] ?? 0 ), (int) ( $fh_boxed['pull']['boxes'] ?? 0 ) ), json_encode( $fh_boxed['pull'] ?? null ) );
$fh_box->set_status( 'cancelled' );
$fh_s1->set_status( 'cancelled' );
$fh_s2->set_status( 'cancelled' );

// The To do tab as it renders.
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce' ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_create_nonce( $action ) ) . '">';
	}
}
foreach ( array( 'selected', 'checked', 'disabled' ) as $fh_word ) {
	if ( ! function_exists( $fh_word ) ) {
		eval( 'function ' . $fh_word . '( $a, $b = true, $echo = true ) { if ( (string) $a === (string) $b ) { echo " ' . $fh_word . '=\"' . $fh_word . '\""; } }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- three one-line template stubs.
	}
}
function fh_render_todo( array $list ) {
	global $today, $store, $settings;
	$tab          = 'todo';
	$can_settings = false;
	$tables_ok    = true;
	$flash        = '';
	ob_start();
	include FISHOTEL_MISC_PATH . 'includes/sections/clean-room/views/todo.php';
	return (string) ob_get_clean();
}
fh_fresh();
$list = Front_Desk::todo_screen( $store->room( $today, $settings, $protocols )['todo'] );
$html = fh_render_todo( $list );
$pull_at = strpos( $html, '<h2>Pull today (fish that ship today)</h2>' );
$top_at  = strpos( $html, 'fh-cr-todo-top' );
$tabs_at = strpos( $html, 'fh-cr-tabs' );
check( 'the To do tab has Pull today', false !== $pull_at );
check( '… as its first block: above the count of things to do and every water system', false !== $pull_at && false !== $top_at && $pull_at < $top_at, 'pull at ' . var_export( $pull_at, true ) . ', count at ' . var_export( $top_at, true ) );
check( '… under the tabs', false !== $tabs_at && false !== $pull_at && $tabs_at < $pull_at );
check_same( '… once', 1, substr_count( $html, '<h2>Pull today (fish that ship today)</h2>' ) );
check_contains( '… with the anchor the Today button opens', 'id="fh-pull-today"', $html );
check( '… named Pull today, as on the Today page and the phone — never "Take out today"', false === stripos( $html, 'Take out today' ) );
check_same( 'the phone\'s To do tab names the same list Pull today', 'Pull today', Front_Desk::i18n()['pullToday'] );
check( '… and its fallback words say Pull today too', false !== strpos( (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/js/front-desk.js' ), "t('pullToday', 'Pull today')" ) );
check_contains( '… its words and buttons as they were (0.46.30\'s words)', 'Taken from a different tank', $html );
check_contains( '… its rows as they were', '2 × Test Tang Medium (#1301)', $html );

// A day with nothing to pull: where it always was (after the count), with its own words.
$o1->set_status( 'cancelled' );
$o2->set_status( 'cancelled' );
fh_fresh();
$list    = Front_Desk::todo_screen( $store->room( $today, $settings, $protocols )['todo'] );
$html    = fh_render_todo( $list );
$pull_at = strpos( $html, '<h2>Pull today (fish that ship today)</h2>' );
$top_at  = strpos( $html, 'fh-cr-todo-top' );
check( 'a day with nothing to pull: not moved up — the count of things to do comes first', false === $pull_at || ( false !== $top_at && $top_at < $pull_at ) );

fh_finish();
