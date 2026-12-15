<?php
/**
 * Groups take their fish order's supplier (0.46.36): an order checked in
 * while its Supplier box was empty left its groups without a supplier,
 * and typing the supplier on the order later did not reach them. Now a
 * Save with a supplier gives it to every group of the order (split-off
 * groups too) whose supplier is still empty; a supplier a group already
 * has is never overwritten; the save message says how many took it; an
 * order with no supplier changes nothing; a second Save changes nothing.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/supplier-fill-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

$today    = '2026-12-15';
$settings = Settings::get();
$store    = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );
$base     = array( 'actor_id' => 8, 'source' => 'manual' );

$oid = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-21', 'supplier' => '', 'status' => 'ordered', 'received_date' => '2026-12-11', 'cost_mode' => 'box' ) ) );
$store->save_order_lines(
	$oid,
	array(
		Orders::normalize_line( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 3, 'qty_received' => 3, 'unit_price' => 30, 'worth' => 120 ) ),
		Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 4, 'qty_received' => 4, 'unit_price' => 5, 'worth' => 20 ) ),
		Orders::normalize_line( array( 'species' => 'Test Wrasse', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 8, 'worth' => 30 ) ),
	)
);
$r = Orders::check_in( $store, $store->order( $oid ), $today, $settings, $base );
check( 'checked in with an empty Supplier box: three groups, none with a supplier', 3 === count( $r['created'] ) && array( null, null, null ) === array_map( static function ( $c ) use ( $store ) { return $store->stays[ $c['stay_id'] ]['supplier']; }, $r['created'] ) );
$tang  = $r['created'][0]['stay_id'];
$split = $store->split_stay( $store->stay( $tang, $today, $settings ), 1, $store->tank_by_number( 521 ), $base, $today, $settings );
$wrass = $r['created'][2]['stay_id'];
$store->update_stay_fields( $wrass, array( 'supplier' => 'Other Supply Co' ) ); // Typed on the Fish groups tab.

/** What the order page posts on Save: the header and every line as stored, with what is typed. */
function fill_raw( $store, $oid, array $over ) {
	$order = $store->order( $oid );
	$lines = array();
	foreach ( $order['lines'] as $line ) {
		$lines[] = array(
			'id'           => $line['id'],
			'species'      => $line['species'],
			'qty_ordered'  => $line['qty_ordered'],
			'qty_received' => $line['qty_received'],
			'unit_price'   => $line['unit_price'],
			'worth'        => $line['worth'],
			'qty_doa'      => $line['qty_doa'],
		);
	}
	return array_merge(
		array(
			'ref'           => $order['ref'],
			'supplier'      => $order['supplier'],
			'status'        => $order['status'],
			'received_date' => $order['received_date'],
			'cost_mode'     => $order['cost_mode'],
			'lines'         => $lines,
		),
		$over
	);
}

$res = Admin_Workbook::save_order( $store, fill_raw( $store, $oid, array( 'notes' => 'a note' ) ), $oid, $today );
check( 'a Save with no supplier: nothing changes, no words about it', empty( $res['error'] ) && false === strpos( (string) $res['message'], 'supplier' ) && null === $store->stays[ $tang ]['supplier'], json_encode( $res['error'] ?? '' ) );

$res = Admin_Workbook::save_order( $store, fill_raw( $store, $oid, array( 'supplier' => 'Reef Supply Co' ) ), $oid, $today );
check( 'a Save with the supplier: "3 groups of this order in the tanks took the supplier Reef Supply Co."', empty( $res['error'] ) && false !== strpos( (string) $res['message'], '3 groups of this order in the tanks took the supplier Reef Supply Co.' ), (string) ( $res['message'] ?? $res['error'] ) );
check( 'the tang, its split-off group and the goby took it', 'Reef Supply Co' === $store->stays[ $tang ]['supplier'] && 'Reef Supply Co' === $store->stays[ $split['stay_id'] ]['supplier'] && 'Reef Supply Co' === $store->stays[ $r['created'][1]['stay_id'] ]['supplier'] );
check( 'a supplier a group already had is never overwritten', 'Other Supply Co' === $store->stays[ $wrass ]['supplier'] );
$res = Admin_Workbook::save_order( $store, fill_raw( $store, $oid, array( 'supplier' => 'Reef Supply Co' ) ), $oid, $today );
check( 'a second Save: nothing left to fill, no words', empty( $res['error'] ) && false === strpos( (string) $res['message'], 'took the supplier' ) );
$res = Admin_Workbook::save_order( $store, fill_raw( $store, $oid, array( 'supplier' => 'Another Supply Co' ) ), $oid, $today );
check( 'the order\'s supplier changed later: groups that have one keep it', 'Reef Supply Co' === $store->stays[ $tang ]['supplier'] && false === strpos( (string) $res['message'], 'took the supplier' ) );
check( 'Admin_Workbook::supplier_to_groups(): an empty supplier fills nothing', 0 === Admin_Workbook::supplier_to_groups( $store, $store->order( $oid ), '  ', $today ) );
check( '… and nothing else about the groups changed (count, tank, Received day)', 2 === $store->stay( $tang, $today, $settings )['qty_live'] && '2026-12-11' === $store->stay( $tang, $today, $settings )['checkin_date'] );

echo "The supplier sentence stays on the page\n";
list( $s2, $o2 ) = array( $store, $store->save_order( Orders::normalize_order( array( 'ref' => '2026-22', 'supplier' => '', 'status' => 'ordered', 'received_date' => '2026-12-11', 'cost_mode' => 'box' ) ) ) );
$s2->save_order_lines( $o2, array( Orders::normalize_line( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 30, 'worth' => 120 ) ), Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Orders::check_in( $s2, $s2->order( $o2 ), $today, $settings, $base );
delete_transient( Admin_Workbook::FLASH_TRANSIENT . (int) get_current_user_id() );
$res = Admin_Workbook::save_order( $s2, fill_raw( $s2, $o2, array( 'supplier' => 'Reef Supply Co' ) ), $o2, $today );
check( 'the reply asks the page to keep the message (lasting), with the short words for beside Save', ! empty( $res['lasting'] ) && 'Fish order saved.' === ( $res['saved'] ?? '' ) && empty( $res['reload'] ) && false !== strpos( (string) $res['message'], '2 groups of this order in the tanks took the supplier Reef Supply Co.' ), json_encode( array( $res['lasting'] ?? null, $res['saved'] ?? null ) ) );
check( '…the words of the sentence did not change', 'Fish order saved. 2 groups of this order in the tanks took the supplier Reef Supply Co.' === $res['message'], (string) $res['message'] );
check( '…and no flash is kept: the page itself shows it', false === get_transient( Admin_Workbook::FLASH_TRANSIENT . (int) get_current_user_id() ) );
$res = Admin_Workbook::save_order( $s2, fill_raw( $s2, $o2, array( 'supplier' => 'Reef Supply Co' ) ), $o2, $today );
check( 'a Save with nothing to fill is not lasting', empty( $res['lasting'] ) && 'Fish order saved.' === $res['message'] );
$o3 = $s2->save_order( Orders::normalize_order( array( 'ref' => '2026-23', 'supplier' => '', 'status' => 'ordered', 'received_date' => '2026-12-11', 'cost_mode' => 'box' ) ) );
$s2->save_order_lines( $o3, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Orders::check_in( $s2, $s2->order( $o3 ), $today, $settings, $base );
$raw                       = fill_raw( $s2, $o3, array( 'supplier' => 'Reef Supply Co' ) );
$raw['lines'][0]['species'] = 'Test Wrasse'; // A correction: the page reloads after this Save.
$res                       = Admin_Workbook::save_order( $s2, $raw, $o3, $today );
$kept                      = get_transient( Admin_Workbook::FLASH_TRANSIENT . (int) get_current_user_id() );
check( 'a Save that reloads the page keeps the message for the reloaded page (a green flash)', ! empty( $res['reload'] ) && empty( $res['lasting'] ) && is_array( $kept ) && ! empty( $kept['ok'] ) && $res['message'] === $kept['message'] && false !== strpos( $kept['message'], 'took the supplier Reef Supply Co.' ), json_encode( array( $res['reload'] ?? null, $kept ) ) );

echo "0.46.37: the sentence survives the reload of Check in received fish, Tie and Correct the fish\n";
$oid2 = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-32', 'supplier' => '', 'status' => 'ordered', 'received_date' => '2026-12-11', 'cost_mode' => 'box' ) ) );
$store->save_order_lines( $oid2, array( Orders::normalize_line( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 30, 'worth' => 120 ) ), Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 4, 'qty_received' => 4, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Orders::check_in( $store, $store->order( $oid2 ), $today, $settings, $base );
Admin_Workbook::take_flash(); // Nothing pending.
$res = Admin_Workbook::save_order( $store, fill_raw( $store, $oid2, array( 'supplier' => 'Reef Supply Co', 'then' => 'checkin' ) ), $oid2, $today );
check( 'the Save that goes first for Check in: the sentence is in its answer', false !== strpos( (string) $res['message'], '2 groups of this order in the tanks took the supplier Reef Supply Co.' ), (string) ( $res['message'] ?? '' ) );
$flash = Admin_Workbook::take_flash();
check( '…and the reloaded page\'s message carries it, green', '2 groups of this order in the tanks took the supplier Reef Supply Co.' === $flash && Admin_Workbook::flash_ok(), $flash );
check( '…once', '' === Admin_Workbook::take_flash() );
$oid3 = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-33', 'supplier' => '', 'status' => 'ordered', 'received_date' => '2026-12-11', 'cost_mode' => 'box' ) ) );
$store->save_order_lines( $oid3, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 1, 'qty_received' => 1, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Orders::check_in( $store, $store->order( $oid3 ), $today, $settings, $base );
Admin_Workbook::save_order( $store, fill_raw( $store, $oid3, array( 'supplier' => 'Reef Supply Co', 'then' => 'tie' ) ), $oid3, $today );
Admin_Workbook::flash( '1 group tied to fish order 2026-33.', true ); // What Tie flashes for its reload.
$flash = Admin_Workbook::take_flash();
check( 'Tie: the reloaded page says what Tie did, then the supplier sentence', '1 group tied to fish order 2026-33. 1 group of this order in the tanks took the supplier Reef Supply Co.' === $flash && Admin_Workbook::flash_ok(), $flash );
$oid4 = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-34', 'supplier' => '', 'status' => 'ordered', 'received_date' => '2026-12-11', 'cost_mode' => 'box' ) ) );
$store->save_order_lines( $oid4, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 1, 'qty_received' => 1, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Orders::check_in( $store, $store->order( $oid4 ), $today, $settings, $base );
Admin_Workbook::save_order( $store, fill_raw( $store, $oid4, array( 'supplier' => 'Reef Supply Co' ) ), $oid4, $today );
check( 'a plain Save (the page stays): nothing carried — its notice stays on the page', '' === Admin_Workbook::take_flash() );
// The Check in that follows is refused (the page stays, the sentence was shown beside Save): it is not shown again (0.46.37).
$oid5 = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-35', 'supplier' => '', 'status' => 'ordered', 'received_date' => '2026-12-11', 'cost_mode' => 'box' ) ) );
$store->save_order_lines( $oid5, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 1, 'qty_received' => 1, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Orders::check_in( $store, $store->order( $oid5 ), $today, $settings, $base );
Admin_Workbook::save_order( $store, fill_raw( $store, $oid5, array( 'supplier' => 'Reef Supply Co', 'then' => 'checkin' ) ), $oid5, $today );
Admin_Workbook::follow_on_done( 'checkin', array( 'error' => 'Someone is tying or checking in fish right now. Try again in a moment.' ) );
check( 'Check in refused after the Save: the next page opened does not say the supplier sentence again', '' === Admin_Workbook::take_flash() );
Admin_Workbook::carry( 'A sentence kept.' );
Admin_Workbook::follow_on_done( 'tie', array( 'message' => 'Tied.' ) );
Admin_Workbook::follow_on_done( 'save', array( 'error' => 'x' ) );
check( '…one that went through, or another action: kept for the reload as before', 'A sentence kept.' === Admin_Workbook::take_flash() );
$js = (string) file_get_contents( dirname( __DIR__ ) . '/js/clean-room-admin.js' );
check( 'the page names the action its Save goes first for: checkin, tie, identify', false !== strpos( $js, "}, 'checkin');" ) && false !== strpos( $js, "}, 'tie');" ) && false !== strpos( $js, "}, 'identify');" ) && false !== strpos( $js, "data.push({ name: 'then', value: then });" ) );

fh_finish();
