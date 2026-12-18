<?php
/**
 * Start QT late (0.46.36) — the readers, with a late QT start: To do (the
 * waiting line, Feed only, "QT starts today" and the day-1 steps on the
 * right day, the header, the counts), the Board's lines (waiting never
 * gathered with a started group, never "day 0"), the day texts, the
 * stays exports (the QT start column last, only when a group has one;
 * the day blank while waiting), the product facts, the planned Clean
 * Room move, the customers' full days (decision 1), the early note, the
 * suggested Ready to ship day and History. Old groups: see
 * qt-start-golden-test.php.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-readers-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Workbook;
use FisHotel\Misc\Sections\Clean_Room\Board_Lines;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates;
use FisHotel\Misc\Sections\Clean_Room\Line_Dates_Shop;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Public_Facts;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$settings  = Settings::get();
$protocols = Settings::protocols();
$base      = array( 'actor_id' => 3, 'source' => 'manual' );
$store     = new Fake_Store( array( 41 => 'Blonde Test Tang', 42 => 'Test Anthias' ) );
$spa500    = (int) $store->tank_by_number( 511 )['building']['id'];

// An earlier order in Spa 500, received 12-03: on 12-11 it is on day 9.
$o1 = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-13', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => '2026-12-03', 'building_id' => $spa500 ) ) );
$store->save_order_lines( $o1, array( Orders::normalize_line( array( 'species' => 'Test Anthias', 'qty_ordered' => 5, 'qty_received' => 5, 'unit_price' => 10, 'worth' => 40 ) ) ) );
$r1 = Orders::check_in( $store, $store->order( $o1 ), '2026-12-04', $settings, $base ); // Checked in the next day: the arrival is dated its Received day.
// Order 2026-14, received Fri 12-11, QT starts Mon 12-14.
$o2 = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-14', 'supplier' => 'Reef Supply Co', 'status' => 'ordered', 'received_date' => '2026-12-11', 'building_id' => $spa500 ) ) );
$store->save_order_lines(
	$o2,
	array(
		Orders::normalize_line( array( 'species' => 'Blonde Test Tang', 'qty_ordered' => 2, 'qty_received' => 2, 'unit_price' => 30, 'worth' => 120 ) ),
		Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 4, 'qty_received' => 4, 'unit_price' => 5, 'worth' => 20 ) ),
	)
);
$r2 = Orders::check_in( $store, $store->order( $o2 ), '2026-12-12', $settings, $base, 8, array( 'qt_start' => '2026-12-14' ) );
check( 'set up: two orders checked in, the second with QT start 12-14', 1 === count( $r1['created'] ) && 2 === count( $r2['created'] ) && '2026-12-14' === $r2['qt_start'], json_encode( $r2['errors'] ) );

/** The Spa 500 block of the day's list. */
function qt_block( $store, $day, $settings, $protocols ) {
	$room = $store->room( $day, $settings, $protocols );
	foreach ( $room['todo']['blocks'] as $block ) {
		if ( 'system' === $block['type'] && 500 === (int) $block['number'] ) {
			return array( $block, $room );
		}
	}
	return array( null, $room );
}
function qt_labels( array $block ) {
	return array_map(
		static function ( $item ) {
			return $item['label'] . ( '' !== $item['for'] ? ' [' . $item['for'] . ']' : '' );
		},
		$block['items']
	);
}

echo "1. To do while they wait\n";
list( $b, $room ) = qt_block( $store, '2026-12-12', $settings, $protocols );
check( 'the header counts only the started group: "day 10"', 'day 10' === $b['day_text'] && array( 10 ) === $b['days'], $b['day_text'] );
check( 'the waiting line: "Waiting to start QT: 2 groups of fish order 2026-14 (Tank 512, 513) — QT starts Mon 12-14-26. Fed; nothing is dosed for them yet."', 'Waiting to start QT: 2 groups of fish order 2026-14 (Tank 512, 513) — QT starts Mon 12-14-26. Fed; nothing is dosed for them yet.' === $b['waiting']['text'], $b['waiting']['text'] );
check( '… it names the waiting groups for Start QT today', 2 === count( $b['waiting']['stay_ids'] ) && 6 === $b['waiting']['fish'] && '' === $b['waiting']['start_text'] );
$labels = qt_labels( $b );
check( 'no step "for the day 0 / -1 group"; Feed lists every tank', ! preg_grep( '/day -?\d+ group\]|day 0/', $labels ) && in_array( 'Feed', $labels, true ), implode( ', ', $labels ) );
$feed = null;
foreach ( $b['items'] as $item ) {
	if ( 'feed' === $item['kind'] ) {
		$feed = $item;
	}
}
check( 'the waiting fish are fed: their tanks are on the Feed line', $feed && 3 === (int) $feed['count'] );
check( 'the line is in no count: left / total are the items\' own', (int) $b['left'] === count( $b['items'] ) && (int) $room['todo']['total'] >= count( $b['items'] ) );

echo "2. The QT start day\n";
list( $b ) = qt_block( $store, '2026-12-14', $settings, $protocols );
check( 'header "days 1 and 12"', 'days 1 and 12' === $b['day_text'], $b['day_text'] );
check( '"QT starts today: 2 groups of fish order 2026-14."', 'QT starts today: 2 groups of fish order 2026-14.' === $b['waiting']['start_text'] && '' === $b['waiting']['text'], json_encode( $b['waiting'] ) );
check( 'the day-1 steps "for the day 1 group" on the right day', in_array( 'Copper Power to 2.0 [day 1 group]', qt_labels( $b ), true ), implode( ', ', qt_labels( $b ) ) );
list( $b13 ) = qt_block( $store, '2026-12-13', $settings, $protocols );
check( 'the day before: no day-1 steps yet', ! in_array( 'Copper Power to 2.0 [day 1 group]', qt_labels( $b13 ), true ) && ! in_array( 'Copper Power to 2.0', qt_labels( $b13 ), true ) );
list( $b15 ) = qt_block( $store, '2026-12-15', $settings, $protocols );
// 0.46.39: copper starts the QT — but these two groups start their QT in a building whose quarantine runs since
// 12-03 (they came into a running quarantine, ROUND-5 Addendum B1): they are not judged and read as 0.46.38, with
// nothing logged on 12-14 too: "days 2 and 13", no held line.
check( 'the day after, with no copper logged on the QT start day: as 0.46.38 (they joined a running quarantine), "days 2 and 13"', null === $b15['waiting'] && 'days 2 and 13' === $b15['day_text'] && ! isset( $b15['held'] ), $b15['day_text'] . ' / ' . json_encode( $b15['held'] ?? null ) );
$store->log_building( $spa500, array( 'kind' => 'dose', 'value' => 34, 'note' => Protocol::dose_text( 'copper', 34, 'ml' ), 'logged_at' => Store::site_noon_utc( '2026-12-14' ) ) );
list( $b15 ) = qt_block( $store, '2026-12-15', $settings, $protocols );
check( 'the day after, copper in on 12-14: no line at all; day 2 and 13', null === $b15['waiting'] && 'days 2 and 13' === $b15['day_text'] && ! isset( $b15['held'] ) );

echo "3. A building with only waiting fish\n";
$only = new Fake_Store( array() );
$o3   = $only->save_order( Orders::normalize_order( array( 'ref' => '2026-15', 'status' => 'ordered', 'received_date' => '2026-12-11', 'building_id' => (int) $only->tank_by_number( 611 )['building']['id'] ) ) );
$only->save_order_lines( $o3, array( Orders::normalize_line( array( 'species' => 'Test Goby', 'qty_ordered' => 3, 'qty_received' => 3, 'unit_price' => 5, 'worth' => 20 ) ) ) );
Orders::check_in( $only, $only->order( $o3 ), '2026-12-12', $settings, $base, 8, array( 'qt_start' => '2026-12-14' ) );
$room6 = $only->room( '2026-12-12', $settings, $protocols );
$b6    = null;
foreach ( $room6['todo']['blocks'] as $blk ) {
	if ( 600 === (int) $blk['number'] && 'system' === $blk['type'] ) {
		$b6 = $blk;
	}
}
check( 'its header reads "waiting — QT starts 12-14-26", its list is Feed only', $b6 && 'waiting — QT starts 12-14-26' === $b6['day_text'] && array( 'Feed' ) === qt_labels( $b6 ), $b6 ? $b6['day_text'] . ' / ' . implode( ', ', qt_labels( $b6 ) ) : 'none' );

echo "4. The Board, the day texts, the product facts\n";
$tanks = array();
foreach ( $room['tanks'] as $tank ) {
	$tanks[ (int) $tank['number'] ] = $tank;
}
$open12 = $store->open_stays( array(), '2026-12-12', $settings );
$tang   = null;
foreach ( $open12 as $stay ) {
	if ( 'Blonde Test Tang' === $stay['species'] ) {
		$tang = $stay;
	}
}
check( 'a waiting group\'s day text is "waiting", never day 0 or -1', 'waiting' === Admin::day_text( $tang ) && 'waiting' === Admin::day_text( $tang, true ) );
$card = Board_Lines::card( array_merge( $open12, array( array_merge( $tang, array( 'id' => 999, 'qt_waiting' => false, 'qt_start_late' => true, 'day' => 3 ) ) ) ) );
$lines = array();
foreach ( $card['lines'] as $line ) {
	if ( 'Blonde Test Tang' === $line['species'] ) {
		$lines[] = Board_Lines::day_text( $line ) . ' / ' . Board_Lines::day_text( $line, true );
	}
}
sort( $lines );
check( 'the Board: a waiting group and a started one of the same fish are two lines: "waiting · QT starts 12-14-26" and "day 3" ("QT day 3" on a temporary tank)', array( 'day 3 / QT day 3', 'waiting · QT starts 12-14-26 / waiting · QT starts 12-14-26' ) === $lines, implode( ' | ', $lines ) );
$facts = Store::facts_from_stays( array( $tang ) );
check( 'product facts: day null while waiting (never a day below 1); the keys of the facts are unchanged', null === $facts['in_qt'][0]['day'] && ! array_key_exists( 'qt_start_date', $facts['in_qt'][0] ) );
$meta = Admin::system_meta( $tanks[511]['building'], array_values( array_filter( $room['tanks'], static function ( $t ) { return 500 === (int) $t['building']['number']; } ) ), $protocols );
check( 'the Board\'s building header: every group still counted IN QT', in_array( '3 groups in QT', $meta, true ), implode( ' · ', $meta ) );

echo "5. The exports\n";
$csv = fopen( 'php://memory', 'w+' );
Admin::write_csv( $csv, $open12 );
rewind( $csv );
$rows = array();
while ( false !== ( $r = fgetcsv( $csv, 0, ',', '"', '\\' ) ) ) {
	$rows[] = $r;
}
$col_day = array_search( 'day', $rows[0], true );
$found   = null;
foreach ( $rows as $r ) {
	if ( 'Blonde Test Tang' === $r[1] ) {
		$found = $r;
	}
}
check( 'the CSV: qt_start_date last, the day blank while waiting, Received unchanged', 'qt_start_date' === end( $rows[0] ) && '' === $found[ $col_day ] && '2026-12-14' === end( $found ) && '2026-12-11' === $found[5] );
$old_only = array_values( array_filter( $open12, static function ( $s ) { return 'Test Anthias' === $s['species']; } ) );
check( 'an export with no late group has exactly the old columns', Admin::csv_header() === Admin_Workbook::stays_rows( $old_only )[0] && 21 === count( Admin_Workbook::stays_rows( $old_only )[1] ) );
$x = Admin_Workbook::stays_rows( $open12 );
check( 'the spreadsheet the same: the column last, null day while waiting', 'qt_start_date' === end( $x[0] ) && 22 === count( $x[1] ) );

echo "6. The planned Clean Room move, the customers' days, the early note\n";
$st14 = $store->stay( $tang['id'], '2026-12-20', $settings );
$ctx  = Line_Dates_Shop::plan_ctx( $protocols, $store->tanks(), $store->buildings() );
check( 'planned Clean Room move = QT start + 15 (14 Day CM moves on day 16): 12-29-26, not 12-26', '2026-12-29' === Line_Dates_Shop::plan_for( $ctx, $st14, (int) $st14['tank_id'] ) );
check( 'decision 1 in one constant: on', true === Public_Facts::FULL_FROM_QT_START );
check( 'the full days count from the QT start', '2026-12-14' === Public_Facts::full_base( $st14, '2026-12-11' ) && '2026-12-11' === Public_Facts::full_base( array(), '2026-12-11' ) );
$g = Line_Dates::group( $st14, array( 'today' => '2026-12-20', 'days' => 28 ) );
check( 'the customers\' Received stays 12-11 (checkin), never the QT start', is_array( $g ) && '2026-12-11' === $g['checkin'], json_encode( $g ) );
check( 'the suggested Ready to ship day: QT start + 28 = 01-11-27', '2027-01-11' === $st14['sale_ready_suggested'] && '2027-01-11' === Admin_Workbook::suggested_batch_date( $store->order( $o2 ), Qt_Start::order_groups( $store, $store->order( $o2 ), '2026-12-20', $settings ), $settings ) );
$early = Past_Due::notes( array_merge( $st14, array( 'status' => 'cleared', 'cleared_date' => '2027-01-02', 'sale_ready_date' => '2027-01-05', 'stand_area' => 'clean', 'area' => 'clean' ) ), '2027-01-06', 'clean' );
check( 'a Ready to ship day 26 days after QT started: "earlier than 28 days after QT started (your choice)"', $early && false !== strpos( $early[0]['text'], 'earlier than 28 days after QT started (your choice)' ), json_encode( $early ) );
$ok = Past_Due::notes( array_merge( $st14, array( 'qt_start_late' => false, 'qt_start_date' => '2026-12-11', 'status' => 'cleared', 'cleared_date' => '2027-01-02', 'sale_ready_date' => '2027-01-08', 'stand_area' => 'clean', 'area' => 'clean' ) ), '2027-01-09', 'clean' );
check( 'without a late QT start the same day is 28 days after Received: no note', array() === $ok );
$judge = Public_Facts::judge( array( 'status' => 'cleared', 'checkin_date' => '2026-12-11', 'cleared_date' => '2027-01-02', 'sale_ready_date' => '2027-01-09', 'clean' => true, 'stayed' => true, 'named' => false, 'qt_start_date' => '2026-12-14', 'qt_start_late' => true ), array( 'today' => '2027-01-09', 'days' => 28, 'cs' => false, 'moment_day' => '', 'window_end' => '2027-01-23' ) );
$judge_old = Public_Facts::judge( array( 'status' => 'cleared', 'checkin_date' => '2026-12-11', 'cleared_date' => '2027-01-02', 'sale_ready_date' => '2027-01-09', 'clean' => true, 'stayed' => true, 'named' => false ), array( 'today' => '2027-01-09', 'days' => 28, 'cs' => false, 'moment_day' => '', 'window_end' => '2027-01-23' ) );
check( 'the fish page: a Ready to ship day 29 days after Received but 26 after QT started does not yet read as ready to ship (stricter); the same group counted from Received does', Public_Facts::KIND_R === $judge_old['kind'] && Public_Facts::KIND_R !== $judge['kind'], $judge['kind'] . '/' . $judge_old['kind'] );

echo "7. History\n";
$ev = null;
foreach ( $store->events( $tang['id'] ) as $e ) {
	if ( 'note' === $e['type'] ) {
		$ev = $e;
	}
}
check( 'History: tag "QT start", "QT start set to 12-14-26"', 'QT start' === Admin::event_tag( $ev ) && 'QT start set to 12-14-26' === Admin::event_text( $ev ) );
check( '"qt_start:" reads "QT start back to the Received day"', 'QT start back to the Received day' === Admin::event_text( array( 'id' => 5, 'type' => 'note', 'note' => 'qt_start:' ) ) );
update_option( Store::QT_START_FENCE_OPTION, 10 );
check( 'a note at or below the fence is a plain note', 'Note' === Admin::event_tag( array( 'id' => 9, 'type' => 'note', 'note' => 'qt_start:2026-12-14' ) ) && 'QT start' === Admin::event_tag( array( 'id' => 11, 'type' => 'note', 'note' => 'qt_start:2026-12-14' ) ) );
delete_option( Store::QT_START_FENCE_OPTION );
$box = (string) file_get_contents( dirname( __DIR__ ) . '/views/meta-box.php' );
check( 'the product screen\'s Systems box says "QT started 12-14-26" beside Received, only for a group whose QT started later', 1 === preg_match( "/if \\( ! empty\\( \\\$fh_stay\\['qt_start_late'\\] \\) \\).*\\n.*Qt_Start::phrase\\( \\(string\\) \\\$fh_stay\\['qt_start_date'\\], \\(string\\) \\\$today \\)/", $box ) && 'QT started 12-14-26' === Qt_Start::phrase( '2026-12-14', '2026-12-20' ) && 'QT starts 12-14-26' === Qt_Start::phrase( '2026-12-14', '2026-12-12' ) );
check( 'a QT start ignored (before Received) is said, grey, for staff', 'QT start 12-10-26 is before Received 12-11-26 — counted from Received.' === Qt_Start::ignored_text( array( 'qt_start_ignored' => Replay::QT_IGNORED_BEFORE, 'qt_start_override' => '2026-12-10', 'checkin_date' => '2026-12-11' ) ) );

fh_finish();
