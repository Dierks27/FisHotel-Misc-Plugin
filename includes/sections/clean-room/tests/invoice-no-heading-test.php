<?php
/**
 * An invoice spreadsheet with no heading row (0.46.35): a SUMMARY sheet
 * in front, then the fish of one origin with no heading at all — box code,
 * box number once per box, item code, common name, scientific name, an
 * empty size column, quantity, price, line total —, the fee lines and
 * two totals under the last box (fixtures/invoice-no-heading.json, built
 * into an .xlsx by the section's own writer).
 *
 *   1. the guess, as rules (Order_Import::guess_columns()): the line total
 *      tells the three number columns apart; a column of codes is never a
 *      quantity; the longer of two columns of scientific names is the
 *      scientific name; a box number written once per box;
 *   2. the sheet with the fish is picked, never the SUMMARY;
 *   3. the reader: the box carried down, the fees with their kinds, the
 *      fish subtotal and the invoice total;
 *   4. the whole import under "This is what ARRIVED" on an order entered
 *      from an order sheet: the columns said to be a guess, with the way
 *      to change them; every row paired by its code; the sums checked;
 *      the confirm;
 *   5. the shapes of before read exactly as before.
 *
 * Every supplier, fish, code and price here is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/invoice-no-heading-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Order_Import as AOI;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Order_Import as OI;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;
use FisHotel\Misc\Sections\Clean_Room\Xlsx;

update_option( Clean_Room::OPTION_KEY, array( 'size_list' => array( 'Small', 'Medium', 'Large', '1-2"', '2-3"', '3-4"' ) ) );
$today   = '2026-12-12';
$ctx     = array( 'today' => $today, 'settings' => Settings::get(), 'actor_id' => 1 );
$fixture = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/invoice-no-heading.json' ), true );

/** The fixture as the .xlsx a supplier sends, written by the section's own writer. */
function fh_invoice_file( array $sheets ) {
	$path = sys_get_temp_dir() . '/fh-invoice-' . getmypid() . '-' . mt_rand() . '.xlsx';
	file_put_contents( $path, Xlsx::build( $sheets ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents -- a test file.
	return $path;
}

if ( ! Xlsx::available() ) {
	check( 'the zip extension is here (the workbook reader and writer need it)', false );
	/* ================================================================== */
echo "6. What the review of 0.46.35 found\n";

// A sparse number column is no box number: a DOA count, a size in inches.
$doa = array( array( 'Test Tang', '2', '4.25', '8.50', '' ), array( 'Test Goby', '6', '3.25', '19.50', '1' ), array( 'Test Wrasse', '3', '12.40', '37.20', '' ), array( 'Test Anthias', '10', '4.00', '40.00', '2' ) );
check_same( 'a DOA column filled here and there is nobody\'s (as in 0.46.34), never the box', array( 0 => 'fish', 1 => 'qty', 2 => 'price', 3 => 'amount' ), OI::guess_columns( $doa ) );
$a = OI::analyse( $doa, array( 'mode' => 'arrived', 'map' => OI::guess_columns( $doa ), 'header_row' => null ) );
check( '… so no line gets a box number from it', array( null, null, null, null ) === array_column( $a['rows'], 'box' ) );
$inch = array( array( 'Test Tang', '2', '4.25', '8.50', '3' ), array( 'Test Goby', '6', '3.25', '19.50', '' ), array( 'Test Wrasse', '3', '12.40', '37.20', '4' ), array( 'Test Anthias', '10', '4.00', '40.00', '' ) );
check_same( 'a size in inches written on some rows is no box either', array( 0 => 'fish', 1 => 'qty', 2 => 'price', 3 => 'amount' ), OI::guess_columns( $inch ) );
$boxed = array( array( 'TIS', '8', 'Test Tang', '2', '4.25', '8.50' ), array( '', '', 'Test Goby', '6', '3.25', '19.50' ), array( 'TIS', '9', 'Test Wrasse', '3', '12.40', '37.20' ), array( '', '', 'Test Anthias', '10', '4.00', '40.00' ) );
check_same( 'a box number beside a box code on the same rows (no code column): the box', array( 1 => 'box', 2 => 'fish', 3 => 'qty', 4 => 'price', 5 => 'amount' ), OI::guess_columns( $boxed ) );
$down = $boxed;
$down[0][1] = '9';
$down[2][1] = '8';
check_same( '… but box numbers that go down are no box numbers', array( 2 => 'fish', 3 => 'qty', 4 => 'price', 5 => 'amount' ), OI::guess_columns( $down ) );
$late = $boxed;
$late[0][0] = '';
$late[0][1] = '';
check( '… nor a number missing on the first row of fish', ! in_array( 'box', OI::guess_columns( $late ), true ) );

// A code column of digits with leading zeros that happens to equal the quantity is still the code.
$code_qty = array( array( '02', 'Test Tang', '2', '4.50', '9.00' ), array( '03', 'Test Goby', '3', '2.00', '6.00' ), array( '05', 'Test Wrasse', '5', '1.10', '5.50' ) );
check_same( 'codes "02", "03", "05" beside a quantity 2, 3, 5: the code is the code, the quantity the quantity', array( 0 => 'code', 1 => 'fish', 2 => 'qty', 3 => 'price', 4 => 'amount' ), OI::guess_columns( $code_qty ) );
check( 'code_column(): most cells codes, not one odd cell ("2pc")', OI::code_column( array( 'codes' => 3, 'filled' => 3 ) ) && ! OI::code_column( array( 'codes' => 1, 'filled' => 3 ) ) && ! OI::code_column( array( 'codes' => 0, 'filled' => 3 ) ) );
check_same( 'a count column with one "2pc" in it is still the quantity, as in 0.46.34', array( 0 => 'fish', 1 => 'qty', 2 => 'price' ), OI::guess_columns( array( array( 'Test Tang', '2pc', '4.50' ), array( 'Test Goby', '6', '3.00' ), array( 'Test Wrasse', '3', '2.00' ) ) ) );

// Whole-dollar prices beside whole quantities read as well either way round: no rule picks one (as 0.46.34 did).
$whole = array( array( 'Test Tang', '45', '2', '90' ), array( 'Test Goby', '12', '3', '36' ), array( 'Test Wrasse', '20', '2', '40' ) );
check_same( 'price 45 · quantity 2 · total 90 in whole numbers: the guess of before (fish, the first whole column), never a price written from the quantities', array( 0 => 'fish', 1 => 'qty' ), OI::guess_columns( $whole ) );
check_same( '… and the other way round the same', array( 0 => 'fish', 1 => 'qty' ), OI::guess_columns( array_map( static function ( $r ) { return array( $r[0], $r[2], $r[1], $r[3] ); }, $whole ) ) );

// A TOTAL under some boxes, a fee, more fish, then TOTAL / TOTAL DUE: the first TOTAL is no subtotal of them all.
$two = array( array( 'Test Tang', '2', '4.25', '8.50' ), array( 'Test Goby', '6', '3.25', '19.50' ), array( '', '', 'TOTAL', '28.00' ), array( '', '', 'FREIGHT', '20.00' ), array( 'Test Wrasse', '3', '12.40', '37.20' ), array( '', '', 'TOTAL', '65.20' ), array( '', '', 'TOTAL DUE', '85.20' ) );
$a   = OI::analyse( $two, array( 'mode' => 'arrived', 'map' => array( 0 => 'fish', 1 => 'qty', 2 => 'price', 3 => 'amount' ), 'header_row' => null ) );
check( 'fish after the first TOTAL: no subtotal made up (as in 0.46.34), the invoice total kept', null === $a['subtotal'] && 85.2 === $a['total'] && 3 === count( $a['rows'] ) );

fh_finish();
}

/* ================================================================== */
echo "1. The guess, as rules\n";

$path = fh_invoice_file( $fixture['sheets'] );
$read = AOI::read_file( $path, 'invoice.xlsx' );
unlink( $path );
$grid = $read['grid'];
$map  = OI::guess_columns( $grid );
check_same( 'box number, code, fish, scientific name, quantity, price, line total — the box code and the empty size column are nobody\'s', array( 1 => 'box', 2 => 'code', 3 => 'fish', 4 => 'sci', 6 => 'qty', 7 => 'price', 8 => 'amount' ), $map );
check( 'no heading row is found on it (a guess it is)', null === OI::find_header( $grid )['row'] );

$common_lower = array();
foreach ( $grid as $row ) {
	if ( isset( $row[3] ) && '' !== $row[3] && 0 === strpos( $row[3], 'Test ' ) ) {
		$row[3] = 'Test ' . strtolower( substr( $row[3], 5 ) ); // "Test tang": common names that look like scientific ones.
	}
	$common_lower[] = $row;
}
check( 'two columns of names that both read as scientific names: the longer one is the scientific name', 'fish' === OI::guess_columns( $common_lower )[3] && 'sci' === OI::guess_columns( $common_lower )[4] );
$codes = array(
	array( '0059', 'Test Tang', '4', '4.56', '18.24' ),
	array( '0060', 'Test Goby', '6', '3.25', '19.50' ),
	array( '0071', 'Test Blenny', '2', '2.75', '5.50' ),
);
check_same( 'a column of codes with leading zeros is never the quantity', array( 0 => 'code', 1 => 'fish', 2 => 'qty', 3 => 'price', 4 => 'amount' ), OI::guess_columns( $codes ) );
check_same( '… nor without a line total (the 0.46.34 guess, the code column left out)', array( 1 => 'fish', 2 => 'qty', 3 => 'price' ), OI::guess_columns( array_map( static function ( $r ) { return array_slice( $r, 0, 4 ); }, $codes ) ) );
$swapped = array(
	array( 'Test Tang', '4.56', '2', '9.12' ),
	array( 'Test Goby', '3.25', '6', '19.50' ),
	array( 'Test Blenny', '2.75', '4', '11.00' ),
);
check_same( 'price before quantity: quantity × price = total still tells them apart', array( 0 => 'fish', 1 => 'price', 2 => 'qty', 3 => 'amount' ), OI::guess_columns( $swapped ) );
$ones = array(
	array( 'Test Tang', '1', '45.00', '45.00' ),
	array( 'Test Goby', '1', '12.00', '12.00' ),
	array( 'Test Blenny', '2', '2.75', '5.50' ),
	array( 'Test Wrasse', '3', '12.40', '37.20' ),
);
check_same( 'one-fish rows (price = total) say nothing; the other rows decide', array( 0 => 'fish', 1 => 'qty', 2 => 'price', 3 => 'amount' ), OI::guess_columns( $ones ) );
check( 'what a code is: letters and digits in one word, or a leading zero', OI::is_code_like( 'XA0101' ) && OI::is_code_like( '0059' ) && OI::is_code_like( 'XA0020' ) && OI::is_code_like( 'RS-10' ) && ! OI::is_code_like( '4101' ) && ! OI::is_code_like( 'TIS' ) && ! OI::is_code_like( '4.56' ) && ! OI::is_code_like( '$4.56' ) && ! OI::is_code_like( 'Test Tang' ) && ! OI::is_code_like( '0' ) );
check( 'what a scientific name is', OI::is_binomial( 'Testus tangus' ) && OI::is_binomial( 'Centropyge sp.' ) && OI::is_binomial( 'Chaetodon testarius var' ) && ! OI::is_binomial( 'Test Tang' ) && ! OI::is_binomial( 'TEST TANG' ) && ! OI::is_binomial( 'Tang' ) );

/* ================================================================== */
echo "2. The sheet with the fish, never the SUMMARY\n";

check( 'read_file() picks the origin\'s sheet; both are offered', 'TEST ISLAND' === $read['sheet'] && array( 'SUMMARY', 'TEST ISLAND' ) === $read['sheets'] );
check( 'guess_score(): the SUMMARY reads as no fish; the fish sheet as its 8 rows', OI::guess_score( $grid ) === 8 && OI::guess_score( array_map( static function ( $r ) { return array_pad( array_map( 'strval', $r ), 3, '' ); }, $fixture['sheets']['SUMMARY'] ) ) < 8 );
$path  = fh_invoice_file( array( 'TEST ISLAND' => $fixture['sheets']['TEST ISLAND'], 'SUMMARY' => $fixture['sheets']['SUMMARY'] ) );
$again = AOI::read_file( $path, 'invoice.xlsx' );
unlink( $path );
check( 'the same whichever comes first', 'TEST ISLAND' === $again['sheet'] );
$path   = fh_invoice_file( array( 'SUMMARY' => $fixture['sheets']['SUMMARY'], 'TEST ISLAND' => $fixture['sheets']['TEST ISLAND'] ) );
$asked  = AOI::read_file( $path, 'invoice.xlsx', 'SUMMARY' );
unlink( $path );
check( 'a sheet asked for by name (a saved layout, or the owner\'s pick) is still the one read', 'SUMMARY' === $asked['sheet'] );

/* ================================================================== */
echo "3. The reader\n";

$a     = OI::analyse( $grid, array( 'mode' => 'arrived', 'map' => $map, 'header_row' => null, 'sizes' => array() ) );
$boxes = array();
foreach ( $a['rows'] as $row ) {
	$boxes[ $row['name'] ] = $row['box'];
}
check_same( 'the box number carried down to every row of its box', array( 'Test Tang' => 7, 'Test Goby' => 7, 'Test Blenny' => 7, 'Test Wrasse' => 8, 'Test Anthias' => 8, 'Test Cardinal' => 8, 'Test Butterfly' => 9, 'Test Angel' => 9 ), $boxes );
check( 'each row: its code, its scientific name, its count and its price', 'XA0101' === $a['rows'][0]['code'] && 'Testus tangus' === $a['rows'][0]['sci'] && 2 === $a['rows'][0]['arrived'] && 4.56 === $a['rows'][0]['price'] && '0059' === $a['rows'][2]['code'] );
check_same( 'the fee lines, with their kinds', array( array( 'TARIFF', 11.96, 'tariffs' ), array( 'PACKING', 24.0, 'import' ), array( 'FREIGHT', 120.0, 'import' ), array( 'HEAT PACKS', 6.0, 'import' ) ), array_map( static function ( $f ) { return array( $f['name'], $f['amount'], $f['kind'] ); }, $a['fees'] ) );
check( '"TOTAL" before the fees is the fish subtotal, "TOTAL DUE" after them the invoice total', 231.12 === $a['subtotal'] && 393.08 === $a['total'] && (float) $fixture['fish_total'] === $a['subtotal'] && (float) $fixture['total_due'] === $a['total'] );
check( 'no fee and no total is a fish line', 8 === count( $a['rows'] ) );

/* ================================================================== */
echo "4. \"This is what ARRIVED\" on an order entered from an order sheet\n";

function fh_form( $store, $id ) {
	$order = $id > 0 ? $store->order( $id ) : null;
	$form  = array(
		'order_id'      => $id,
		'ref'           => $order ? $order['ref'] : '',
		'supplier'      => 'Reef Supply Co',
		'origin'        => 'Test Island',
		'order_date'    => '2026-12-01',
		'received_date' => '',
		'status'        => $order ? $order['status'] : 'draft',
		'cost_mode'     => 'box',
		'tariffs'       => '0.00',
		'import_fees'   => '0.00',
		'lines'         => array(),
	);
	foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
		$form['lines'][] = array(
			'id'           => (string) $line['id'],
			'species'      => $line['species'],
			'size_slug'    => (string) $line['size_slug'],
			'qty_ordered'  => (string) $line['qty_ordered'],
			'qty_received' => null !== $line['qty_received'] ? (string) $line['qty_received'] : '',
			'unit_price'   => null !== $line['unit_price'] ? (string) $line['unit_price'] : '',
			'box_no'       => null !== $line['box_no'] ? (string) $line['box_no'] : '',
			'notes'        => (string) $line['notes'],
		);
	}
	return $form;
}

$store = new Fake_Store();
$sheet = "code\tfish\torder\tprice\nXA0101\tTest Tang\t2\t4.56\nXA0102\tTest Goby\t6\t3.25\n59\tTest Blenny\t4\t2.75\n4102\tTest Wrasse\t3\t12.40\nXA0104\tTest Anthias\t12\t4.15\n4200\tTest Cardinal\t5\t6.00\n5001\tTest Butterfly\t2\t18.90\nXA0108\tTest Angel\t1\t45.00\n";
$p     = AOI::request( $store, array_merge( fh_form( $store, 0 ), array( 'op' => 'preview', 'import' => wp_json_encode( array( 'text' => $sheet, 'mode' => 'ordered' ) ) ) ), $ctx );
$c     = AOI::request( $store, array_merge( fh_form( $store, 0 ), array( 'op' => 'confirm', 'import' => wp_json_encode( array( 'text' => $sheet, 'mode' => 'ordered', 'token' => $p['token'] ) ) ) ), $ctx );
$id    = (int) $c['order_id'];
check( 'the order, entered from the order sheet: 8 lines, ordered', empty( $c['error'] ) && 8 === count( $store->order( $id )['lines'] ) && 'ordered' === $store->order( $id )['status'] );

$file = fh_invoice_file( $fixture['sheets'] );
$pv   = AOI::request( $store, array_merge( fh_form( $store, $id ), array( 'op' => 'preview', 'import' => wp_json_encode( array( 'mode' => 'arrived' ) ) ) ), array_merge( $ctx, array( 'file' => array( 'path' => $file, 'name' => 'invoice.xlsx' ) ) ) );
check( 'the upload is read once and goes', ! file_exists( $file ) );
check( 'ARRIVED is the button that is on; the sheet with the fish was read', 'arrived' === $pv['mode'] && 'TEST ISLAND' === $pv['sheet'] );
check( 'the preview still says the columns were a guess, and shows them with their dropdowns to change', 'guess' === $pv['columns']['source'] && true === $pv['columns']['open'] && $pv['columns']['complete'] && array( 1 => 'box', 2 => 'code', 3 => 'fish', 4 => 'sci', 6 => 'qty', 7 => 'price', 8 => 'amount' ) === (array) $pv['columns']['map'] );
$came = array();
foreach ( $pv['arrived']['groups'] as $group ) {
	foreach ( $group['entries'] as $entry ) {
		$came[ $group['key'] ][] = $entry['text'];
	}
}
check( 'every row found its ordered line by its code — "59" and "0059" are one code; the anthias came short (10 of 12)', 7 === count( $came['same'] ?? array() ) && array( 'Test Anthias' ) === ( $came['diff'] ?? array() ) && array( 'same', 'diff' ) === array_keys( $came ), json_encode( $came ) );
check( 'the fees: tariffs 11.96, everything else 150.00', 'Fees on this invoice: tariffs $11.96 · everything else $150.00' === $pv['arrived']['fees']['text'] );
check( 'the fish subtotal checked against the rows: they agree', 'The rows add up to $231.12 — the invoice says $231.12. They agree.' === $pv['arrived']['sum'] && $pv['arrived']['sum_ok'] );
check( 'the invoice total checked against the rows and the fees: they agree', 'With the fees ($161.96) that makes $393.08 — the invoice\'s total is $393.08. They agree.' === $pv['arrived']['total'] && $pv['arrived']['total_ok'] );
check( 'the foot as the owner says it', false !== strpos( $pv['foot'], 'Ordered 35 · arrived 33' ) );

$cf = AOI::request( $store, array_merge( fh_form( $store, $id ), array( 'op' => 'confirm', 'import' => wp_json_encode( array( 'mode' => 'arrived', 'grid' => $pv['grid'], 'token' => $pv['token'], 'fees' => 1 ) ) ) ), $ctx );
check( 'confirmed', empty( $cf['error'] ), json_encode( $cf['error'] ?? '' ) );
$lines = array();
foreach ( $store->order( $id )['lines'] as $line ) {
	$lines[ $line['species'] ] = $line;
}
check( 'received written on each line, the box numbers too', 2 === $lines['Test Tang']['qty_received'] && 10 === $lines['Test Anthias']['qty_received'] && 7 === $lines['Test Tang']['box_no'] && 8 === $lines['Test Cardinal']['box_no'] && 9 === $lines['Test Angel']['box_no'] );
check( 'the fees on the order (they were empty): tariffs 11.96, import & re-ox 150.00', 11.96 === (float) $store->order( $id )['tariffs'] && 150.0 === (float) $store->order( $id )['import_fees'] );
check( 'no fee became a line', 8 === count( $lines ) );

/* ================================================================== */
echo "5. The shapes of before\n";

$bare = array( array( 'Blue Test Wrasse', '4', '2.50' ), array( 'Red Test Goby', '6', '3.00' ) );
check_same( 'fish, quantity, price: as before', array( 0 => 'fish', 1 => 'qty', 2 => 'price' ), OI::guess_columns( $bare ) );
check_same( 'a code column in front (letters): as before, the code is nobody\'s', array( 1 => 'fish', 2 => 'qty' ), OI::guess_columns( array( array( 'XA1', 'Blue Test Wrasse', '4' ), array( 'XA2', 'Red Test Goby', '6' ) ) ) );
check_same( 'a row number in front: as before', array( 1 => 'fish', 2 => 'qty', 3 => 'price' ), OI::guess_columns( array( array( '1', 'Blue Test Wrasse', '4', '2.50' ), array( '2', 'Red Test Goby', '6', '3.00' ), array( '3', 'Green Test Chromis', '2', '1.25' ) ) ) );
$one_total = OI::analyse( array( array( 'Test Tang', '2', '4.56' ), array( 'TOTAL', '', '9.12' ) ), array( 'mode' => 'arrived', 'map' => array( 0 => 'fish', 1 => 'qty', 2 => 'price' ), 'header_row' => null ) );
check( 'one TOTAL and no fees: the invoice total, as before (no subtotal made up)', null === $one_total['subtotal'] && 9.12 === $one_total['total'] );
$named = OI::analyse( array( array( 'Test Tang', '2', '4.56' ), array( 'Livestock subtotal', '', '9.12' ), array( 'Freight', '', '20' ), array( 'Total', '', '29.12' ) ), array( 'mode' => 'arrived', 'map' => array( 0 => 'fish', 1 => 'qty', 2 => 'price' ), 'header_row' => null ) );
check( 'a subtotal the invoice names: as before', 9.12 === $named['subtotal'] && 29.12 === $named['total'] );

/* ================================================================== */
echo "6. What the review of 0.46.35 found\n";

// A sparse number column is no box number: a DOA count, a size in inches.
$doa = array( array( 'Test Tang', '2', '4.25', '8.50', '' ), array( 'Test Goby', '6', '3.25', '19.50', '1' ), array( 'Test Wrasse', '3', '12.40', '37.20', '' ), array( 'Test Anthias', '10', '4.00', '40.00', '2' ) );
check_same( 'a DOA column filled here and there is nobody\'s (as in 0.46.34), never the box', array( 0 => 'fish', 1 => 'qty', 2 => 'price', 3 => 'amount' ), OI::guess_columns( $doa ) );
$a = OI::analyse( $doa, array( 'mode' => 'arrived', 'map' => OI::guess_columns( $doa ), 'header_row' => null ) );
check( '… so no line gets a box number from it', array( null, null, null, null ) === array_column( $a['rows'], 'box' ) );
$inch = array( array( 'Test Tang', '2', '4.25', '8.50', '3' ), array( 'Test Goby', '6', '3.25', '19.50', '' ), array( 'Test Wrasse', '3', '12.40', '37.20', '4' ), array( 'Test Anthias', '10', '4.00', '40.00', '' ) );
check_same( 'a size in inches written on some rows is no box either', array( 0 => 'fish', 1 => 'qty', 2 => 'price', 3 => 'amount' ), OI::guess_columns( $inch ) );
$boxed = array( array( 'TIS', '8', 'Test Tang', '2', '4.25', '8.50' ), array( '', '', 'Test Goby', '6', '3.25', '19.50' ), array( 'TIS', '9', 'Test Wrasse', '3', '12.40', '37.20' ), array( '', '', 'Test Anthias', '10', '4.00', '40.00' ) );
check_same( 'a box number beside a box code on the same rows (no code column): the box', array( 1 => 'box', 2 => 'fish', 3 => 'qty', 4 => 'price', 5 => 'amount' ), OI::guess_columns( $boxed ) );
$down = $boxed;
$down[0][1] = '9';
$down[2][1] = '8';
check_same( '… but box numbers that go down are no box numbers', array( 2 => 'fish', 3 => 'qty', 4 => 'price', 5 => 'amount' ), OI::guess_columns( $down ) );
$late = $boxed;
$late[0][0] = '';
$late[0][1] = '';
check( '… nor a number missing on the first row of fish', ! in_array( 'box', OI::guess_columns( $late ), true ) );

// A code column of digits with leading zeros that happens to equal the quantity is still the code.
$code_qty = array( array( '02', 'Test Tang', '2', '4.50', '9.00' ), array( '03', 'Test Goby', '3', '2.00', '6.00' ), array( '05', 'Test Wrasse', '5', '1.10', '5.50' ) );
check_same( 'codes "02", "03", "05" beside a quantity 2, 3, 5: the code is the code, the quantity the quantity', array( 0 => 'code', 1 => 'fish', 2 => 'qty', 3 => 'price', 4 => 'amount' ), OI::guess_columns( $code_qty ) );
check( 'code_column(): most cells codes, not one odd cell ("2pc")', OI::code_column( array( 'codes' => 3, 'filled' => 3 ) ) && ! OI::code_column( array( 'codes' => 1, 'filled' => 3 ) ) && ! OI::code_column( array( 'codes' => 0, 'filled' => 3 ) ) );
check_same( 'a count column with one "2pc" in it is still the quantity, as in 0.46.34', array( 0 => 'fish', 1 => 'qty', 2 => 'price' ), OI::guess_columns( array( array( 'Test Tang', '2pc', '4.50' ), array( 'Test Goby', '6', '3.00' ), array( 'Test Wrasse', '3', '2.00' ) ) ) );

// Whole-dollar prices beside whole quantities read as well either way round: no rule picks one (as 0.46.34 did).
$whole = array( array( 'Test Tang', '45', '2', '90' ), array( 'Test Goby', '12', '3', '36' ), array( 'Test Wrasse', '20', '2', '40' ) );
check_same( 'price 45 · quantity 2 · total 90 in whole numbers: the guess of before (fish, the first whole column), never a price written from the quantities', array( 0 => 'fish', 1 => 'qty' ), OI::guess_columns( $whole ) );
check_same( '… and the other way round the same', array( 0 => 'fish', 1 => 'qty' ), OI::guess_columns( array_map( static function ( $r ) { return array( $r[0], $r[2], $r[1], $r[3] ); }, $whole ) ) );

// A TOTAL under some boxes, a fee, more fish, then TOTAL / TOTAL DUE: the first TOTAL is no subtotal of them all.
$two = array( array( 'Test Tang', '2', '4.25', '8.50' ), array( 'Test Goby', '6', '3.25', '19.50' ), array( '', '', 'TOTAL', '28.00' ), array( '', '', 'FREIGHT', '20.00' ), array( 'Test Wrasse', '3', '12.40', '37.20' ), array( '', '', 'TOTAL', '65.20' ), array( '', '', 'TOTAL DUE', '85.20' ) );
$a   = OI::analyse( $two, array( 'mode' => 'arrived', 'map' => array( 0 => 'fish', 1 => 'qty', 2 => 'price', 3 => 'amount' ), 'header_row' => null ) );
check( 'fish after the first TOTAL: no subtotal made up (as in 0.46.34), the invoice total kept', null === $a['subtotal'] && 85.2 === $a['total'] && 3 === count( $a['rows'] ) );

fh_finish();
