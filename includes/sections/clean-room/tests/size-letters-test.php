<?php
/**
 * A supplier's size letters (0.46.35): "I DONT USE THESE SIZES ANYMORE …
 * I use the measurements of the actual fish". Settings → Sizes has a
 * tick, "Turn a supplier's size letters (S, M, L …) into my Small /
 * Medium / Large sizes", OFF by default.
 *
 *   1. Order_Import::drop_letter() (pure): a letter loses its word size,
 *      an inch size or a measure keeps its own;
 *   2. analyse() with the tick off: no word size from a letter (in the
 *      name, in a size column, in the assistant's block), the name as the
 *      reader cleans it, a real inch size of the list still taken; with
 *      the tick on, exactly the 0.46.34 reading;
 *   3. a whole import, pasted and from a file, ORDERED and ARRIVED: the
 *      preview says once that sizes are set after measuring, the lines
 *      get no size and keep the letter in their notes; a line saved
 *      before is never changed;
 *   4. the setting: its default, its save, a form without it.
 *
 * Every supplier, fish, code and price here is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/size-letters-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/xlsx-builder.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Order_Import as AOI;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Order_Import as OI;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

// The shop's list holds both kinds, as the live shop's does: word sizes AND inch sizes.
update_option( Clean_Room::OPTION_KEY, array( 'size_list' => array( 'Small', 'Medium', 'Large', '1-2"', '2-3"', '3-4"', '4-5"' ) ) );
$today = '2026-12-12';
$sizes = array(
	array( 'slug' => 'small', 'label' => 'Small' ),
	array( 'slug' => 'medium', 'label' => 'Medium' ),
	array( 'slug' => 'large', 'label' => 'Large' ),
	array( 'slug' => '1-2', 'label' => '1-2"' ),
	array( 'slug' => '2-3', 'label' => '2-3"' ),
	array( 'slug' => '3-4', 'label' => '3-4"' ),
	array( 'slug' => '4-5', 'label' => '4-5"' ),
);

/* ================================================================== */
echo "1. drop_letter()\n";

$m = OI::drop_letter( OI::lift_size( 'Test Tang - M', '', $sizes ) );
check( '"Test Tang - M": no size; the name as the reader cleans it; the letter kept as written', null === $m['slug'] && null === $m['label'] && 'Test Tang' === $m['name'] && 'M' === $m['written'] && ! empty( $m['letter'] ) );
$j = OI::drop_letter( OI::lift_size( 'Test Goby (S/M)', '', $sizes ) );
check( '"(S/M)" (no size of the list either way), a size column "Small" or "L": no size', null === $j['slug'] && null === OI::drop_letter( OI::lift_size( 'Test Goby', 'Small', $sizes ) )['slug'] && ! empty( OI::drop_letter( OI::lift_size( 'Test Goby', 'L', $sizes ) )['letter'] ) );
$in = OI::drop_letter( OI::lift_size( 'Test Wrasse 2-3"', '', $sizes ) );
check( 'an inch size of the list is no letter: "Test Wrasse 2-3"" keeps 2-3"', '2-3' === $in['slug'] && empty( $in['letter'] ) && 'Test Wrasse' === $in['name'] );
check( '… nor a size column that writes 3-4"', '3-4' === OI::drop_letter( OI::lift_size( 'Test Wrasse', '3-4"', $sizes ) )['slug'] );
$none = OI::lift_size( 'Test Blenny', '', $sizes );
check( 'a row with no size: unchanged', $none === OI::drop_letter( $none ) );

/* ================================================================== */
echo "2. analyse(): off, and on\n";

$grid = array(
	array( 'fish', 'size', 'qty', 'price' ),
	array( 'Test Tang - M', '', '4', '20' ),
	array( 'Test Goby', 'S', '6', '8' ),
	array( 'Test Wrasse', '2-3"', '2', '15' ),
	array( 'Test Clam (INV) L', '', '1', '30' ),
);
$map = array( 0 => 'fish', 1 => 'size', 2 => 'qty', 3 => 'price' );
$off = OI::analyse( $grid, array( 'mode' => 'ordered', 'map' => $map, 'header_row' => 0, 'sizes' => $sizes, 'letters' => false ) );
$on  = OI::analyse( $grid, array( 'mode' => 'ordered', 'map' => $map, 'header_row' => 0, 'sizes' => $sizes, 'letters' => true ) );
$old = OI::analyse( $grid, array( 'mode' => 'ordered', 'map' => $map, 'header_row' => 0, 'sizes' => $sizes ) );
check( 'off: the letters give no size, the inch size stays', array( null, null, '2-3', null ) === array_map( static function ( $r ) { return $r['size']['slug']; }, $off['rows'] ) && 3 === $off['letters'] );
check( '… the names as the reader cleans them today', array( 'Test Tang', 'Test Goby', 'Test Wrasse', 'Test Clam (INV)' ) === array_column( $off['rows'], 'name' ) );
check( 'on: the 0.46.34 reading — Medium, Small, 2-3", Large', array( 'medium', 'small', '2-3', 'large' ) === array_map( static function ( $r ) { return $r['size']['slug']; }, $on['rows'] ) && 0 === $on['letters'] );
check( 'a caller that does not say (the pure tests, the workbook) reads as 0.46.34 did', $on === $old );

/* ================================================================== */
echo "3. A whole import\n";

function fh_form( $store, $id, array $header = array() ) {
	$order = $id > 0 ? $store->order( $id ) : null;
	$form  = array_merge(
		array(
			'order_id'      => $id,
			'ref'           => $order ? $order['ref'] : '',
			'supplier'      => 'Reef Supply Co',
			'origin'        => 'Test Island',
			'order_date'    => '2026-12-01',
			'received_date' => '',
			'status'        => $order ? $order['status'] : 'draft',
			'cost_mode'     => 'box',
			'lines'         => array(),
		),
		$header
	);
	foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
		$form['lines'][] = array(
			'id'           => (string) $line['id'],
			'species'      => $line['species'],
			'size_slug'    => (string) $line['size_slug'],
			'qty_ordered'  => (string) $line['qty_ordered'],
			'qty_received' => null !== $line['qty_received'] ? (string) $line['qty_received'] : '',
			'unit_price'   => null !== $line['unit_price'] ? (string) $line['unit_price'] : '',
		);
	}
	return $form;
}
function fh_ask( $store, array $form, $op, array $import, $letters ) {
	global $today;
	$settings                 = Settings::get();
	$settings['size_letters'] = $letters;
	return AOI::request(
		$store,
		array_merge( $form, array( 'op' => $op, 'import' => wp_json_encode( $import ) ) ),
		array(
			'today'    => $today,
			'settings' => $settings,
			'actor_id' => 1,
		)
	);
}

$paste = "fish\tsize\tordered\tprice\tcode\nTest Tang - M\t\t4\t20.00\tRS-1\nTest Goby\tS\t6\t8.00\tRS-2\nTest Wrasse\t2-3\"\t2\t15.00\tRS-3\nTest Blenny\t\t3\t5.00\tRS-4\n";
$store = new Fake_Store( array( 12 => 'Test Tang' ) );
$p     = fh_ask( $store, fh_form( $store, 0 ), 'preview', array( 'text' => $paste, 'mode' => 'ordered' ), false );
$said  = array_values(
	array_filter(
		$p['notes'],
		static function ( $note ) {
			return false !== strpos( $note, 'Sizes are set after measuring' );
		}
	)
);
check( 'the preview says it ONCE, plainly: sizes are set after measuring', 1 === count( $said ) && false !== strpos( $said[0], '2 rows have a supplier\'s size letter (S, M, L …)' ) && false !== strpos( $said[0], 'kept in each line\'s notes' ) );
$rows = array();
foreach ( $p['rows'] as $row ) {
	$rows[ $row['typed'] ] = $row['size'];
}
check( '… the rows of a letter show no size and no note of their own; the inch size is shown', '' === (string) $rows['Test Tang - M']['label'] && '' === $rows['Test Tang - M']['note'] && $rows['Test Tang - M']['letter'] && '' === (string) $rows['Test Goby']['label'] && '2-3"' === $rows['Test Wrasse']['label'] && ! $rows['Test Wrasse']['letter'] );
$c = fh_ask( $store, fh_form( $store, 0 ), 'confirm', array( 'text' => $paste, 'mode' => 'ordered', 'token' => $p['token'] ), false );
check( 'confirmed: the order is made', empty( $c['error'] ), json_encode( $c['error'] ?? '' ) );
$id    = (int) $c['order_id'];
$lines = array();
foreach ( $store->order( $id )['lines'] as $line ) {
	$lines[ $line['species'] ] = $line;
}
check( 'the tang and the goby: no size, the letter in the notes as written', null === $lines['Test Tang']['size_slug'] && false !== strpos( $lines['Test Tang']['notes'], OI::NOTE_SIZE . 'M]' ) && null === $lines['Test Goby']['size_slug'] && false !== strpos( $lines['Test Goby']['notes'], OI::NOTE_SIZE . 'S]' ) );
check( '… the wrasse: its inch size; the blenny: nothing', '2-3' === $lines['Test Wrasse']['size_slug'] && '2-3"' === $lines['Test Wrasse']['size_label'] && false === strpos( $lines['Test Wrasse']['notes'], OI::NOTE_SIZE ) && null === $lines['Test Blenny']['size_slug'] );
check( '… the name as the reader cleaned it ("Test Tang"), the code kept', 'RS-1' === OI::code_of( $lines['Test Tang']['notes'] ) );

// The walk of 0.46.35: "S/M" and "M/L" rows (no size of the list either way) got the older "not in your list of
// sizes" note, so the sentence counted 16 rows of 25. They are letters too: one sentence, one count.
$mixed = "fish\tsize\tordered\tprice\nTest Tang\tS/M\t4\t20.00\nTest Goby\tM/L\t6\t8.00\nTest Wrasse\tXL\t2\t15.00\nTest Blenny\tM\t3\t5.00\nTest Chromis\t2-3\"\t3\t5.00\n";
$store3 = new Fake_Store();
$p3     = fh_ask( $store3, fh_form( $store3, 0 ), 'preview', array( 'text' => $mixed, 'mode' => 'ordered' ), false );
$notes3 = implode( ' | ', $p3['notes'] );
$own3   = array();
foreach ( $p3['rows'] as $row ) {
	$own3[ $row['typed'] ] = $row['size'];
}
check( '"S/M", "M/L", "XL" and "M" are all counted as letters, in the one sentence', false !== strpos( $notes3, '4 rows have a supplier\'s size letter' ) && false === strpos( $notes3, 'not in your list of sizes' ), $notes3 );
check( '… no row of them has the older note of its own; the inch size keeps its size', '' === $own3['Test Tang']['note'] && '' === $own3['Test Goby']['note'] && $own3['Test Goby']['letter'] && '' === $own3['Test Wrasse']['note'] && '2-3"' === $own3['Test Chromis']['label'] );
$c3 = fh_ask( $store3, fh_form( $store3, 0 ), 'confirm', array( 'text' => $mixed, 'mode' => 'ordered', 'token' => $p3['token'] ), false );
$l3 = array();
foreach ( $store3->order( (int) $c3['order_id'] )['lines'] as $line ) {
	$l3[ $line['species'] ] = $line;
}
check( '… and each such line keeps its letter in its notes, as written', false !== strpos( $l3['Test Tang']['notes'], OI::NOTE_SIZE . 'S/M]' ) && false !== strpos( $l3['Test Goby']['notes'], OI::NOTE_SIZE . 'M/L]' ) && false !== strpos( $l3['Test Wrasse']['notes'], OI::NOTE_SIZE . 'XL]' ) && null === $l3['Test Goby']['size_slug'] );

// On: exactly as 0.46.34.
$store2 = new Fake_Store( array( 12 => 'Test Tang' ) );
$p2     = fh_ask( $store2, fh_form( $store2, 0 ), 'preview', array( 'text' => $paste, 'mode' => 'ordered' ), true );
$c2     = fh_ask( $store2, fh_form( $store2, 0 ), 'confirm', array( 'text' => $paste, 'mode' => 'ordered', 'token' => $p2['token'] ), true );
$on     = array();
foreach ( $store2->order( (int) $c2['order_id'] )['lines'] as $line ) {
	$on[ $line['species'] ] = $line;
}
check( 'with the tick on: Medium and Small, no note about measuring', 'medium' === $on['Test Tang']['size_slug'] && 'small' === $on['Test Goby']['size_slug'] && ! array_filter( $p2['notes'], static function ( $n ) { return false !== strpos( $n, 'measuring' ); } ) );

// A line saved before is never changed: the owner measured and set 3-4" on the tang; then the invoice comes, with "M".
$store->update_line_fields( (int) $lines['Test Tang']['id'], array( 'size_slug' => '3-4', 'size_label' => '3-4"' ) );
Admin_Workbook::save_order( $store, array_merge( fh_form( $store, $id ), array( 'status' => 'ordered' ) ), $id, $today );
$invoice = "fish\tsize\treceived\tprice\tcode\nTest Tang\tM\t4\t20.00\tRS-1\nTest Goby\tS\t5\t8.00\tRS-2\n";
$a       = fh_ask( $store, fh_form( $store, $id ), 'preview', array( 'text' => $invoice, 'mode' => 'arrived' ), false );
$ca      = fh_ask( $store, fh_form( $store, $id ), 'confirm', array( 'text' => $invoice, 'mode' => 'arrived', 'token' => $a['token'] ), false );
$after   = array();
foreach ( $store->order( $id )['lines'] as $line ) {
	$after[ $line['species'] ] = $line;
}
check( 'ARRIVED with letters: the rows find their lines by code, the received counts are written', empty( $ca['error'] ) && 4 === $after['Test Tang']['qty_received'] && 5 === $after['Test Goby']['qty_received'], json_encode( $ca['error'] ?? '' ) );
check( '… and the sizes already on the lines stay as they were: 3-4" (measured), none', '3-4' === $after['Test Tang']['size_slug'] && null === $after['Test Goby']['size_slug'] && 4 === count( $after ) );

// The assistant's block: its size column is a size column like any other.
$block = str_replace( ', ', "\t", OI::block_header() ) . "\nTest Anthias\t\tM\t3\t3\t6.00\t0\t1\t\t\tRS-9\t\t\n";
$store3 = new Fake_Store();
$b      = fh_ask( $store3, fh_form( $store3, 0 ), 'preview', array( 'text' => $block, 'mode' => 'ordered', 'arrived_too' => 1 ), false );
check( 'the assistant\'s block: "M" in its size column gives no size, and is said', null === $b['rows'][0]['size']['slug'] && $b['rows'][0]['size']['letter'] && 1 === count( array_filter( $b['notes'], static function ( $n ) { return false !== strpos( $n, 'measuring' ); } ) ) );

// A file: the same rule.
$cells = array();
foreach ( array( array( 'fish', 'size', 'qty', 'price' ), array( 'Test Tang', 'L', 2, 20 ), array( 'Test Goby', '1-2"', 3, 8 ) ) as $r => $values ) {
	foreach ( $values as $c => $value ) {
		$cells[ fh_test_col_letter( $c + 1 ) . ( $r + 1 ) ] = $value;
	}
}
$path = fh_test_write_xlsx( sys_get_temp_dir() . '/fh-letters-' . getmypid() . '.xlsx', array( 'Order' => $cells ) );
$read = AOI::read_file( $path, 'order.xlsx' );
unlink( $path );
$plan = AOI::plan( new Fake_Store(), fh_form( new Fake_Store(), 0 ), array( 'mode' => 'ordered' ), $read, null, array( 'today' => $today, 'settings' => array_merge( Settings::get(), array( 'size_letters' => false ) ) ) );
check( 'a file: "L" gives no size, 1-2" is 1-2"', null === $plan['rows'][0]['size']['slug'] && '1-2' === $plan['rows'][1]['size']['slug'] );

/* ================================================================== */
echo "4. The setting\n";

check( 'off by default (absent = off)', false === Settings::get()['size_letters'] && false === Settings::normalize( array() )['size_letters'] && true === Settings::normalize( array( 'size_letters' => 1 ) )['size_letters'] );
check( 'a save of the Numbers form keeps it (with_sizes())', true === Settings::with_sizes( array( 'sale_ready_days' => 20 ), array( 'size_letters' => true ) )['size_letters'] );
$GLOBALS['fh_user_caps'][ Clean_Room::SETTINGS_CAPABILITY ] = array( 1 );
$GLOBALS['fh_current_user']                                = 1;
$r = Settings::sizes_request( new Fake_Store(), array( '_wpnonce' => wp_create_nonce( Settings::NONCE_ACTION ), 'size_letters_said' => '1', 'size_letters' => '1' ) );
check( 'ticked and saved: on, and the answer says what it does', 200 === $r['status'] && true === Settings::get()['size_letters'] && false !== strpos( $r['message'], 'turned into your sizes' ) && array( 'Small', 'Medium', 'Large', '1-2"', '2-3"', '3-4"', '4-5"' ) === Settings::get()['size_list'] );
$r = Settings::sizes_request( new Fake_Store(), array( '_wpnonce' => wp_create_nonce( Settings::NONCE_ACTION ) ) );
check( 'a form without the tick (an older page) leaves it as it was', 200 === $r['status'] && true === Settings::get()['size_letters'] );
$r = Settings::sizes_request( new Fake_Store(), array( '_wpnonce' => wp_create_nonce( Settings::NONCE_ACTION ), 'size_letters_said' => '1' ) );
check( 'unticked and saved: off, and the answer says the letters go to the notes', false === Settings::get()['size_letters'] && false !== strpos( $r['message'], 'you set the size after measuring' ) );
$view = (string) file_get_contents( dirname( __DIR__ ) . '/views/settings.php' );
check( 'Settings → Sizes has the tick, in the owner\'s words, and its own Save', false !== strpos( $view, "Turn a supplier\\'s size letters (S, M, L …) into my Small / Medium / Large sizes" ) && false !== strpos( $view, 'name="size_letters"' ) && false !== strpos( $view, 'name="size_letters_said"' ) );

fh_finish();
