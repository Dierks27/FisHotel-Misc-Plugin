<?php
/**
 * Start QT late (0.46.36) at the desk: the check-in request with the tick
 * (qt_start goes to Orders::check_in(); a refused day writes nothing and
 * says why), the QT start card's three ops (qt_start, qt_received,
 * qt_finish — flashed, the page reloads), To do's "Start QT today"
 * (Admin::qt_today()), a group's own QT start on the Fish groups Edit
 * (edit_stay_fields()), the dosing warning (decision 3: said, nothing
 * refused) and the order page's panel; the hooks are registered.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-desk-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$today    = '2026-12-15';
$settings = Settings::get();

function qt_desk_order( $received, $supplier = 'Reef Supply Co' ) {
	$store = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );
	$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-14', 'supplier' => $supplier, 'status' => 'ordered', 'received_date' => $received, 'building_id' => (int) $store->tank_by_number( 511 )['building']['id'] ) ) );
	$store->save_order_lines(
		$id,
		array(
			Orders::normalize_line( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 30, 'worth' => 120 ) ),
			Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 4, 'qty_received' => 4, 'qty_doa' => 1, 'unit_price' => 5, 'worth' => 20 ) ),
		)
	);
	return array( $store, $id );
}

echo "1. Check in received fish with Start QT late\n";
list( $store, $oid ) = qt_desk_order( '2026-12-11' );
$res = Admin_Workbook::checkin_request( $store, $store->order( $oid ), array( 'qt_start' => '2026-12-14' ), $today, $settings, 8 );
check( 'two groups; the answer says "QT started Mon 12-14-26 for these 2 groups."', 2 === $res['created'] && false !== strpos( $res['message'], 'QT started Mon 12-14-26 for these 2 groups.' ), $res['message'] ?? $res['error'] );
$groups = Qt_Start::order_groups( $store, $store->order( $oid ), $today, $settings );
$ok     = 2 === count( $groups );
foreach ( $groups as $g ) {
	$ok = $ok && '2026-12-11' === $g['checkin_date'] && '2026-12-14' === $g['qt_start_date'];
}
check( 'every group: Received 12-11, QT start 12-14; the order says received on 12-11', $ok && 'received' === $store->order( $oid )['status'] && '2026-12-11' === $store->order( $oid )['received_date'] );
list( $s2, $o2 ) = qt_desk_order( '2026-12-11' );
$res2            = Admin_Workbook::checkin_request( $s2, $s2->order( $o2 ), array( 'qt_start' => '2026-12-27' ), $today, $settings, 8 );
check( 'a day more than 14 after Received: refused with the reason, nothing written, the order still ordered', isset( $res2['error'] ) && false !== strpos( $res2['error'], 'at most 14 days' ) && 0 === count( $s2->stays ) && 'ordered' === $s2->order( $o2 )['status'] );
$res3 = Admin_Workbook::checkin_request( $s2, $s2->order( $o2 ), array( 'qt_start' => '2026-12-10' ), $today, $settings, 8 );
check( 'a day before Received: "QT cannot start before the fish were received (12-11-26)."', isset( $res3['error'] ) && 'QT cannot start before the fish were received (12-11-26).' === $res3['error'] && 0 === count( $s2->stays ) );
$res4 = Admin_Workbook::checkin_request( $s2, $s2->order( $o2 ), array(), $today, $settings, 8 );
check( 'without the tick: the check-in as always, no QT words', 2 === $res4['created'] && false === strpos( $res4['message'], 'QT' ) );

echo "1b. History's Undo of a QT start entry: once\n";
$gid   = (int) array_keys( $groups )[0];
$stay  = $store->stay( $gid, $today, $settings );
$note  = null;
foreach ( $stay['events'] as $e ) {
	if ( 'note' === $e['type'] && 0 === strpos( (string) $e['note'], 'qt_start:' ) ) {
		$note = $e;
	}
}
$first = Admin::stay_undo( $store, $stay, $note, array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
check( 'the first Undo takes the QT start back to Received', ! empty( $first['ok'] ) && '2026-12-11' === $store->stay( $gid, $today, $settings )['qt_start_date'], json_encode( $first ) );
$count  = count( $store->events( $gid ) );
$second = Admin::stay_undo( $store, $store->stay( $gid, $today, $settings ), $note, array( 'actor_id' => 8, 'source' => 'manual' ), $today, $settings );
check( 'the same entry again: refused, nothing written', '' !== $second['error'] && $count === count( $store->events( $gid ) ), json_encode( $second ) );
$listed = array_map( static function ( $e ) use ( $gid ) { return array_merge( $e, array( 'stay_id' => $gid ) ); }, $store->events( $gid ) );
check( 'History offers the Undo of the group\'s latest QT start entry only', in_array( (int) $note['id'], Qt_Start::superseded_ids( $listed ), true ) && 1 === count( Qt_Start::superseded_ids( $listed ) ) );

echo "2. The QT start card\n";
$arr = Admin_Workbook::qt_request( $store, $store->order( $oid ), 'qt_start', array( 'date' => array( '2026-12-15' ) ), $today, $settings, 8 );
check( 'a date posted as a list is refused, never read as "Same as Received"', 'Pick a date.' === ( $arr['error'] ?? '' ), json_encode( $arr ) );
$r = Admin_Workbook::qt_request( $s2, $s2->order( $o2 ), 'qt_start', array( 'date' => '2026-12-14' ), $today, $settings, 8 );
check( 'Start QT late: flashed, the page reloads on it', ! empty( $r['flashed'] ) && 0 === strpos( $r['message'], 'QT start set to 12-14-26 for 2 groups.' ), $r );
$r = Admin_Workbook::qt_request( $s2, $s2->order( $o2 ), 'qt_start', array( 'date' => '2026-12-14' ), $today, $settings, 8 );
check( 'again: "Nothing changed: these groups already start QT on 12-14-26."', 'Nothing changed: these groups already start QT on 12-14-26.' === $r['message'] );
$r = Admin_Workbook::qt_request( $s2, $s2->order( $o2 ), 'qt_start', array( 'date' => '' ), $today, $settings, 8 );
check( 'Same as Received', false !== strpos( $r['message'], 'back to the Received day for 2 groups' ) );
$r = Admin_Workbook::qt_request( $s2, $s2->order( $o2 ), 'qt_start', array( 'date' => 'soon' ), $today, $settings, 8 );
check( 'not a date: refused', isset( $r['error'] ) );
$n = $s2->event_count();
$r = Admin_Workbook::qt_request( $s2, $s2->order( $o2 ), 'qt_start', array( 'date' => '2026-12-10' ), $today, $settings, 8 );
check( 'a day every group refuses (before Received): a refusal naming them, nothing written, nothing flashed', isset( $r['error'] ) && false !== strpos( $r['error'], 'QT cannot start before the fish were received (12-11-26).' ) && $s2->event_count() === $n, json_encode( $r ) );
$r = Admin_Workbook::qt_request( $s2, $s2->order( $o2 ), 'qt_start', array( 'date' => '2026-12-27' ), $today, $settings, 8 );
check( '… and more than 14 days after Received: the same', isset( $r['error'] ) && false !== strpos( $r['error'], 'at most 14 days after' ) && $s2->event_count() === $n, json_encode( $r ) );
list( $s3, $o3 ) = qt_desk_order( '2026-12-14' );
Admin_Workbook::checkin_request( $s3, $s3->order( $o3 ), array(), $today, $settings, 8 );
$r = Admin_Workbook::qt_request( $s3, $s3->order( $o3 ), 'qt_received', array( 'arrived' => '2026-12-11' ), $today, $settings, 8 );
check( 'Received day was earlier?: the order and its groups say 12-11, QT start stays 12-14', ! empty( $r['flashed'] ) && '2026-12-11' === $s3->order( $o3 )['received_date'] && 0 === strpos( $r['message'], 'Received day set to 12-11-26 for 2 groups and this order; QT start stays 12-14-26.' ), $r );
$r = Admin_Workbook::qt_request( $s3, $s3->order( $o3 ), 'qt_finish', array(), $today, $settings, 8 );
check( 'Finish with nothing to finish: refused', isset( $r['error'] ) );

echo "3. To do: Start QT today\n";
list( $s4, $o4 ) = qt_desk_order( '2026-12-11' );
Admin_Workbook::checkin_request( $s4, $s4->order( $o4 ), array( 'qt_start' => '2026-12-17' ), $today, $settings, 8 );
$ids = array_keys( Qt_Start::order_groups( $s4, $s4->order( $o4 ), $today, $settings ) );
$out = Admin::qt_today( $s4, implode( ',', $ids ), 8, $today, $settings );
check( '"QT started today for 2 groups (5 fish). Received stays 12-11-26."', '' === $out['error'] && 'QT started today for 2 groups (5 fish). Received stays 12-11-26.' === $out['message'] && 2 === count( $out['event_ids'] ), $out );
$out = Admin::qt_today( $s4, implode( ',', $ids ), 8, $today, $settings );
check( 'pressed twice: nothing changed', 'Nothing changed: these groups already start QT today.' === $out['message'] && array() === $out['event_ids'] );
check( 'no ids: refused', '' !== Admin::qt_today( $s4, '', 8, $today, $settings )['error'] );
list( $s4b, $o4b ) = qt_desk_order( '2026-12-11' );
Admin_Workbook::checkin_request( $s4b, $s4b->order( $o4b ), array(), $today, $settings, 8 );
$run = array_keys( Qt_Start::order_groups( $s4b, $s4b->order( $o4b ), $today, $settings ) );
$out = Admin::qt_today( $s4b, implode( ',', $run ), 8, $today, $settings );
check( 'ids of running groups (not waiting) posted by hand: refused, their schedule untouched', '' !== $out['error'] && array() === $out['event_ids'] && '2026-12-11' === $s4b->stay( $run[0], $today, $settings )['qt_start_date'], $out );

echo "4. A group's own QT start on the Fish groups Edit\n";
$stay = $s4->stay( $ids[0], $today, $settings );
$base = array( 'actor_id' => 8, 'source' => 'manual' );
$keep = array( 'supplier' => (string) $stay['supplier'], 'order_ref' => (string) $stay['order_ref'], 'landed_cost' => '', 'product_id' => '0', 'checkin_date' => '2026-12-11' );
$out  = Admin::edit_stay_fields( $s4, $stay, $keep + array( 'qt_start_date' => '2026-12-13' ), $base, $today, $settings );
check( 'a day typed: saved; the group counts from it', $out['ok'] && '2026-12-13' === $s4->stay( $ids[0], $today, $settings )['qt_start_date'], $out );
$n   = count( $s4->events );
$out = Admin::edit_stay_fields( $s4, $s4->stay( $ids[0], $today, $settings ), $keep + array( 'qt_start_date' => '2026-12-13' ), $base, $today, $settings );
check( 'the same day again: nothing written', $out['ok'] && count( $s4->events ) === $n );
$out = Admin::edit_stay_fields( $s4, $s4->stay( $ids[0], $today, $settings ), $keep + array( 'qt_start_date' => '2026-12-01' ), $base, $today, $settings );
check( 'before Received: refused, nothing written', ! $out['ok'] && count( $s4->events ) === $n );
$out = Admin::edit_stay_fields( $s4, $s4->stay( $ids[0], $today, $settings ), $keep + array( 'qt_start_date' => '' ), $base, $today, $settings );
check( 'emptied: back to the Received day', $out['ok'] && '2026-12-11' === $s4->stay( $ids[0], $today, $settings )['qt_start_date'] && null === $s4->stay( $ids[0], $today, $settings )['qt_start_override'] );
$out = Admin::edit_stay_fields( $s4, $s4->stay( $ids[1], $today, $settings ), array( 'supplier' => 'Reef Supply Co', 'order_ref' => '2026-14', 'landed_cost' => '', 'product_id' => '0' ), $base, $today, $settings );
check( 'a form without the field (an older page) changes no QT start', $out['ok'] && $s4->stay( $ids[1], $today, $settings )['qt_start_date'] === $today );

echo "5. The order page's panel and the dosing warning (decision 3)\n";
check( 'dosing_sentence: said only when a group there is on day 1 or later', 'Spa 500 is on day 9 of 14 Day CM for 1 other group. These fish are in that water from today; a later QT start only moves their own schedule.' === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 9 ) ) && '' === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 0, -2 ) ) && 0 === strpos( Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 3, 9 ) ), 'Spa 500 is on days 3 and 9 of 14 Day CM for 2 other groups.' ) );
list( $s5, $o5 ) = qt_desk_order( '2026-12-03' );
$s5->save_order_lines( $o5, array( Orders::normalize_line( array( 'species' => 'Test Anthias', 'qty_ordered' => 3, 'qty_received' => 3, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Admin_Workbook::checkin_request( $s5, $s5->order( $o5 ), array(), '2026-12-04', $settings, 8 );
$o6 = $s5->save_order( Orders::normalize_order( array( 'ref' => '2026-15', 'status' => 'ordered', 'received_date' => '2026-12-11', 'building_id' => (int) $s5->tank_by_number( 511 )['building']['id'] ) ) );
$s5->save_order_lines( $o6, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20 ) ) ) );
$panel = Qt_Start::order_panel( $s5, $s5->order( $o6 ), array(), '2026-12-11', $settings, Settings::protocols() );
check( 'a new order into a building already on day 9: the warning names it; the card waits for groups', 0 === strpos( $panel['dosing'], 'Spa 500 is on day 9 of 14 Day CM for 1 other group.' ) && false === $panel['card']['show'] && '' === $panel['other'], $panel['dosing'] );
$res = Admin_Workbook::checkin_request( $s5, $s5->order( $o6 ), array( 'qt_start' => '2026-12-14' ), '2026-12-12', $settings, 8 );
check( '… and the check-in into that water is never refused (warn only)', 1 === $res['created'] );
$panel = Qt_Start::order_panel( $s5, $s5->order( $o6 ), $s5->open_stays( array( 'order_id' => $o6 ), '2026-12-12', $settings ), '2026-12-12', $settings, Settings::protocols() );
check( 'a second check-in of that order: the tick comes pre-ticked with its day', '2026-12-14' === $panel['other'] && 'late' === $panel['card']['state'] );
// An order with no building ("any") whose lines name tanks: the warning comes from those tanks' buildings.
$o7 = $s5->save_order( Orders::normalize_order( array( 'ref' => '2026-16', 'status' => 'ordered', 'received_date' => '2026-12-11' ) ) );
$s5->save_order_lines( $o7, array( Orders::normalize_line( array( 'species' => 'Test Wrasse', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20, 'tank_id' => (int) $s5->tank_by_number( 512 )['id'] ) ) ) );
$panel = Qt_Start::order_panel( $s5, $s5->order( $o7 ), array(), '2026-12-11', $settings, Settings::protocols() );
check( 'an order with building "any": the tanks its lines name give the warning', 0 === strpos( $panel['dosing'], 'Spa 500 is on day' ), $panel['dosing'] );
$o8 = $s5->save_order( Orders::normalize_order( array( 'ref' => '2026-17', 'status' => 'ordered', 'received_date' => '2026-12-11' ) ) );
$s5->save_order_lines( $o8, array( Orders::normalize_line( array( 'species' => 'Test Wrasse', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20 ) ) ) );
$panel = Qt_Start::order_panel( $s5, $s5->order( $o8 ), array(), '2026-12-11', $settings, Settings::protocols() );
check( '…and with no building and no tank named: nothing said (nothing known)', '' === $panel['dosing'], $panel['dosing'] );
// 0.46.37: an order of one building whose lines name tanks of another: both buildings are named.
$o9 = $s5->save_order( Orders::normalize_order( array( 'ref' => '2026-18', 'status' => 'ordered', 'received_date' => '2026-12-11', 'building_id' => (int) $s5->tank_by_number( 611 )['building']['id'] ) ) );
$s5->save_order_lines( $o9, array( Orders::normalize_line( array( 'species' => 'Test Wrasse', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20, 'tank_id' => (int) $s5->tank_by_number( 512 )['id'] ) ), Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 1, 'qty_received' => 1, 'unit_price' => 5, 'worth' => 20 ) ) ) );
$panel = Qt_Start::order_panel( $s5, $s5->order( $o9 ), array(), '2026-12-11', $settings, Settings::protocols() );
check( 'an order of Spa 600 with a line into Tank 512: the warning names Spa 500 too (every building its tanks are in)', false !== strpos( $panel['dosing'], 'Spa 500 is on day' ), $panel['dosing'] );
// A line checked in at the desk and its arrival undone in History is checked in again: its tank counts too.
$o10 = $s5->save_order( Orders::normalize_order( array( 'ref' => '2026-19', 'status' => 'ordered', 'received_date' => '2026-12-11', 'building_id' => (int) $s5->tank_by_number( 611 )['building']['id'] ) ) );
$s5->save_order_lines( $o10, array( Orders::normalize_line( array( 'species' => 'Test Wrasse', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20, 'tank_id' => (int) $s5->tank_by_number( 512 )['id'] ) ) ) );
Orders::check_in( $s5, $s5->order( $o10 ), '2026-12-11', $settings, array( 'actor_id' => 8 ) );
$gid10 = (int) $s5->order( $o10 )['lines'][0]['stay_id'];
$s5->undo_event( $s5->stay( $gid10, '2026-12-11', $settings ), $s5->events( $gid10 )[0], array( 'actor_id' => 8, 'source' => 'manual' ), '2026-12-11', $settings );
$panel = Qt_Start::order_panel( $s5, $s5->order( $o10 ), array(), '2026-12-11', $settings, Settings::protocols() );
check( 'a line whose arrival was undone (its group emptied, to be checked in again): its tank\'s building is named too', $gid10 > 0 && false !== strpos( $panel['dosing'], 'Spa 500 is on day' ), $panel['dosing'] );
check( 'the words of the question reach the page (Tie::js_words() + Qt_Start::js_words())', isset( \FisHotel\Misc\Sections\Clean_Room\Tie::js_words()['qtConfirm'], \FisHotel\Misc\Sections\Clean_Room\Tie::js_words()['qtAgo'] ) );

echo "6. The hooks\n";
$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-admin.php' );
check( 'wp_ajax_fishotel_cleanroom_qt_today → ajax_qt_today (capability + the page nonce)', false !== strpos( $src, "add_action( 'wp_ajax_fishotel_cleanroom_qt_today', array( \$this, 'ajax_qt_today' ) );" ) && method_exists( Admin::class, 'ajax_qt_today' ) && 1 === preg_match( '/function ajax_qt_today\(\) \{\s*if \( ! current_user_can\( Clean_Room::CAPABILITY \) \)[\s\S]{0,200}check_ajax_referer\( self::NONCE_AJAX, \'nonce\' \);/', $src ) );
$wsrc = (string) file_get_contents( dirname( __DIR__ ) . '/class-admin-workbook.php' );
check( 'the card\'s ops go through the order page\'s own guarded AJAX action', false !== strpos( $wsrc, "case 'qt_start':\n\t\t\t\tcase 'qt_received':\n\t\t\t\tcase 'qt_finish':" ) );

fh_finish();
