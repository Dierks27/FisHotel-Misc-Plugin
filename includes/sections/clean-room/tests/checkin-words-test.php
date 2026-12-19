<?php
/**
 * The fish order page's check-in words of 0.46.38.1, with invented fish
 * and numbers on the in-memory Fake_Store:
 *
 *   - "lines already in a tank are skipped" was read as "fish going into a
 *     tank that already has fish are skipped": the question, the button's
 *     title and the result now say "lines of this order that were already
 *     checked in";
 *   - "50 groups checked in … QT started … for these 45 groups": the result
 *     says why the numbers differ — groups with no live fish (all dead on
 *     arrival) get no QT start;
 *   - the dosing sentence says since when the fish have been in that water
 *     when their Received day is before today ("These fish have been in
 *     that water since 12-14-26 …"), in its one shared place — the order
 *     page, the phone's bag read-back and the desk's Arrival.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/checkin-words-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tie;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$settings = Settings::get();
$root     = dirname( __DIR__ );

echo "1. \"Already checked in\", never \"already in a tank\"\n";
$words = Tie::js_words();
$said  = 'lines of this order that were already checked in are skipped';
check( 'the check-in question (Received date, today, a date to come) says which lines are skipped',
	false !== strpos( $words['confirmCheckinOn'], $said ) && false !== strpos( $words['confirmCheckinToday'], $said ) && false !== strpos( $words['confirmCheckinFuture'], $said ) );
$view  = (string) file_get_contents( $root . '/views/order.php' );
$admin = (string) file_get_contents( $root . '/class-admin.php' );
check( 'the button\'s title and the page\'s fallback question say it too', false !== strpos( $view, 'today when it is empty); ' . $said . '.' ) && false !== strpos( $admin, 'received today; ' . $said . '.' ) );
check( 'no "lines already in a tank are skipped" is left anywhere a person reads it', false === strpos( $view . $admin . (string) file_get_contents( $root . '/class-tie.php' ), 'lines already in a tank are skipped' ) );
$text = Orders::check_in_message( array( 'created' => array( array( 'tank' => 511, 'qty' => 2, 'doa' => 0, 'splits' => array() ) ), 'skipped' => 2, 'errors' => array() ) );
check( 'the result: "2 lines skipped (already checked in, or nothing received)"', '1 group checked in to Tank 511. 2 lines skipped (already checked in, or nothing received).' === $text, $text );
check( 'nothing made: "every line with fish was already checked in"', 'Nothing to check in: every line with fish was already checked in.' === Orders::check_in_message( array( 'created' => array(), 'skipped' => 0, 'errors' => array() ) ) );

echo "2. Why fewer groups start QT than were checked in\n";
$rows = array(
	array( 'tank' => 511, 'qty' => 4, 'doa' => 1, 'splits' => array(), 'qt_event_id' => 1 ),
	array( 'tank' => 512, 'qty' => 3, 'doa' => 0, 'splits' => array( array( 'tank' => 513, 'qty' => 1 ) ), 'qt_event_id' => 2 ),
	array( 'tank' => 514, 'qty' => 2, 'doa' => 2, 'splits' => array() ),
	array( 'tank' => 515, 'qty' => 1, 'doa' => 1, 'splits' => array() ),
);
check( 'no_live_groups(): the groups whose every fish died on arrival', 2 === Orders::no_live_groups( $rows ) && 0 === Orders::no_live_groups( array_slice( $rows, 0, 2 ) ) );
$text = Orders::check_in_message( array( 'created' => $rows, 'skipped' => 0, 'errors' => array(), 'qt_start' => '2026-12-16', 'today' => '2026-12-16' ) );
check( '"5 groups checked in … for these 3 groups. 2 groups came in with no live fish (all dead on arrival), so they have no QT start."',
	0 === strpos( $text, '5 groups checked in to Tank 511, 512, 514, 515.' ) && false !== strpos( $text, 'for these 3 groups.' ) && false !== strpos( $text, ' 2 groups came in with no live fish (all dead on arrival), so they have no QT start.' ), $text );
$text = Orders::check_in_message( array( 'created' => array( $rows[0], $rows[3] ), 'skipped' => 0, 'errors' => array(), 'qt_start' => '2026-12-16', 'today' => '2026-12-16' ) );
check( 'one such group: "1 group came in with no live fish …, so it has no QT start."', false !== strpos( $text, '1 group came in with no live fish (all dead on arrival), so it has no QT start.' ), $text );
$text = Orders::check_in_message( array( 'created' => array_slice( $rows, 0, 2 ), 'skipped' => 0, 'errors' => array(), 'qt_start' => '2026-12-16', 'today' => '2026-12-16' ) );
check( 'every group with live fish: nothing more said', false === strpos( $text, 'no live fish' ), $text );
$text = Orders::check_in_message( array( 'created' => $rows, 'skipped' => 0, 'errors' => array() ) );
check( 'no QT start sentence at all (QT starts on Received): nothing more said', false === strpos( $text, 'no live fish' ), $text );

echo "3. The dosing sentence says since when\n";
$old = 'Spa 500 is on day 9 of 14 Day CM for 1 other group. These fish are in that water from today; a later QT start only moves their own schedule.';
check( 'received today, or no day given (every older caller): as before', $old === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 9 ) ) && $old === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 9 ), '2026-12-16', '2026-12-16' ) );
check( 'received days ago: "These fish have been in that water since 12-14-26; …"',
	'Spa 500 is on day 9 of 14 Day CM for 1 other group. These fish have been in that water since 12-14-26; a later QT start only moves their own schedule.' === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 9 ), '2026-12-14', '2026-12-16' ),
	Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 9 ), '2026-12-14', '2026-12-16' ) );
check( 'a Received day still to come (the check-in is today) or not a day: "from today"', $old === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 9 ), '2026-12-18', '2026-12-16' ) && $old === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 9 ), 'soon', '2026-12-16' ) );
check( 'no group on day 1 or later: nothing, whatever the day', '' === Qt_Start::dosing_sentence( 'Spa 500', '14 Day CM', array( 0 ), '2026-12-14', '2026-12-16' ) );

// The order page: an order received 12-11-26 into a building already on day 9, opened on 12-13-26.
$store = new Fake_Store( array( 21 => 'Blonde Test Tang' ) );
$bid   = (int) $store->tank_by_number( 511 )['building']['id'];
$first = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-14', 'status' => 'ordered', 'received_date' => '2026-12-03', 'building_id' => $bid ) ) );
$store->save_order_lines( $first, array( Orders::normalize_line( array( 'species' => 'Test Anthias', 'qty_ordered' => 3, 'qty_received' => 3, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Admin_Workbook::checkin_request( $store, $store->order( $first ), array(), '2026-12-04', $settings, 8 );
$late = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-15', 'status' => 'ordered', 'received_date' => '2026-12-11', 'building_id' => $bid ) ) );
$store->save_order_lines( $late, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 5, 'worth' => 20 ) ) ) );
$panel = Qt_Start::order_panel( $store, $store->order( $late ), array(), '2026-12-13', $settings, Settings::protocols() );
check( 'the order page: fish received 12-11-26, checked in on 12-13-26 — "have been in that water since 12-11-26"', false !== strpos( $panel['dosing'], 'These fish have been in that water since 12-11-26;' ), $panel['dosing'] );
$panel = Qt_Start::order_panel( $store, $store->order( $late ), array(), '2026-12-11', $settings, Settings::protocols() );
check( '…and on the Received day itself: "from today"', false !== strpos( $panel['dosing'], 'These fish are in that water from today;' ), $panel['dosing'] );
$bag  = (string) file_get_contents( $root . '/class-unpack-bag.php' );
$desk = (string) file_get_contents( $root . '/class-front-desk.php' );
check( 'the phone\'s bag read-back passes the order\'s Received day, the desk\'s Arrival its own day (one shared sentence)',
	false !== strpos( $bag, 'Qt_Start::building_dosing( $store, $bid, $not_other, $today, $settings, $protocols, (string) ( $order[\'received_date\'] ?? \'\' ) )' )
	&& false !== strpos( $desk, 'Qt_Start::dosing_for_tank( $store, $tank, array( (int) $stay_id ), (string) $ctx[\'today\'], (array) $ctx[\'settings\'], $date )' ) );

fh_finish();
