<?php
/**
 * Start QT late (0.46.36) — the writers, on the in-memory Store: the
 * check-in with a QT start (arrival, DOA, the note, then the split moves;
 * refused → nothing written; without it exactly the old events), a split
 * carries the QT start to its sister, Qt_Start::set() writes only where
 * the value changes, the order card's acts reach split and tied groups,
 * "Received day was earlier?" writes qt_start before checkin so a run
 * cut off after any single write leaves every day number as it was, and
 * Finish; the 1.9 upgrade (column, gate, fence only on an older site);
 * the typed-note guard; nothing is written while Systems is updating.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/qt-start-store-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Qt_Start;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tie;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

$today    = '2026-12-15';
$settings = Settings::get();
$base     = array( 'actor_id' => 3, 'source' => 'manual' );

/** A fresh store with one order received on $received: lines of [species, received, doa]. */
function qt_store_order( $received, array $lines, $supplier = 'Reef Supply Co' ) {
	$store = new Fake_Store( array( 21 => 'Blonde Test Tang', 22 => 'Test Goby' ) );
	$id    = $store->save_order( Orders::normalize_order( array( 'ref' => '2026-9', 'supplier' => $supplier, 'status' => 'ordered', 'received_date' => $received ) ) );
	$rows  = array();
	foreach ( $lines as $line ) {
		$rows[] = Orders::normalize_line( array( 'species' => $line[0], 'qty_ordered' => $line[1], 'qty_received' => $line[1], 'qty_doa' => $line[2] ?? 0, 'unit_price' => 10, 'worth' => 40 ) );
	}
	$store->save_order_lines( $id, $rows );
	return array( $store, $id );
}

function qt_types( $store, $stay_id ) {
	return array_map(
		static function ( $e ) {
			return $e['type'] . ( '' !== (string) $e['note'] ? ':' . $e['note'] : '' );
		},
		$store->events( $stay_id )
	);
}

echo "1. The check-in with Start QT late\n";
list( $store, $oid ) = qt_store_order( '2026-12-11', array( array( 'Blonde Test Tang', 3, 1 ), array( 'Test Goby', 4, 0 ) ) );
$r = Orders::check_in( $store, $store->order( $oid ), $today, $settings, $base, 8, array( 'qt_start' => '2026-12-14' ) );
check( 'two groups, no errors, the QT start said back', 2 === count( $r['created'] ) && array() === $r['errors'] && '2026-12-14' === $r['qt_start'], json_encode( $r['errors'] ) );
$id1 = $r['created'][0]['stay_id'];
check( 'events in order: arrival, DOA loss, then the QT start note', array( 'arrival', 'loss:doa', 'note:qt_start:2026-12-14' ) === qt_types( $store, $id1 ), implode( ' | ', qt_types( $store, $id1 ) ) );
$s1 = $store->stay( $id1, $today, $settings );
check( 'Received stays 12-11 (the order\'s day); QT start 12-14; day 2 on 12-15', '2026-12-11' === $s1['checkin_date'] && '2026-12-14' === $s1['qt_start_date'] && 2 === $s1['day'] && '2026-12-14' === $s1['qt_start_override'] );
check( 'the cached column holds the own day', '2026-12-14' === $store->stays[ $id1 ]['qt_start_date'] );
check( 'each created row carries its QT note id', $r['created'][0]['qt_event_id'] > 0 && $r['created'][1]['qt_event_id'] > 0 );
$text = Orders::check_in_message( $r );
check( 'the answer adds "QT started Mon 12-14-26 for these 2 groups."', false !== strpos( $text, 'QT started Mon 12-14-26 for these 2 groups.' ), $text );
check( 'the order\'s Received day did not move', '2026-12-11' === $store->order( $oid )['received_date'] );

echo "2. Without it: exactly the old events\n";
list( $store2, $oid2 ) = qt_store_order( '2026-12-11', array( array( 'Blonde Test Tang', 3, 1 ) ) );
$r2 = Orders::check_in( $store2, $store2->order( $oid2 ), $today, $settings, $base );
check( 'arrival and DOA only, no qt_start, no qt_event_id, no extra words', array( 'arrival', 'loss:doa' ) === qt_types( $store2, $r2['created'][0]['stay_id'] ) && '' === $r2['qt_start'] && ! isset( $r2['created'][0]['qt_event_id'] ) && false === strpos( Orders::check_in_message( $r2 ), 'QT' ) );
$r2b = Orders::check_in( $store2, $store2->order( $oid2 ), $today, $settings, $base, 8, array( 'qt_start' => '2026-12-11' ) );
check( 'the Received day as QT start = none (nothing to write, nothing more created)', '' === $r2b['qt_start'] && array() === $r2b['created'] );

echo "2b. A line whose fish all came dead gets no QT start note\n";
list( $s2c, $o2c ) = qt_store_order( '2026-12-11', array( array( 'Blonde Test Tang', 3, 3 ), array( 'Test Goby', 3, 2 ) ) );
$r2c               = Orders::check_in( $s2c, $s2c->order( $o2c ), $today, $settings, $base, 8, array( 'qt_start' => '2026-12-14' ) );
check( 'all dead: arrival and DOA only, no QT start note, no qt_event_id', array( 'arrival', 'loss:doa' ) === qt_types( $s2c, $r2c['created'][0]['stay_id'] ) && empty( $r2c['created'][0]['qt_event_id'] ), implode( ' | ', qt_types( $s2c, $r2c['created'][0]['stay_id'] ) ) );
check( 'one fish alive: the note is written', array( 'arrival', 'loss:doa', 'note:qt_start:2026-12-14' ) === qt_types( $s2c, $r2c['created'][1]['stay_id'] ), implode( ' | ', qt_types( $s2c, $r2c['created'][1]['stay_id'] ) ) );

echo "3. Refused: nothing written\n";
foreach ( array( array( '2026-12-10', 'before the fish were received' ), array( '2026-12-26', 'at most 14 days' ), array( 'Monday', 'Pick a date' ) ) as $case ) {
	list( $s3, $o3 ) = qt_store_order( '2026-12-11', array( array( 'Test Goby', 2, 0 ) ) );
	$r3              = Orders::check_in( $s3, $s3->order( $o3 ), $today, $settings, $base, 8, array( 'qt_start' => $case[0] ) );
	check( $case[0] . ' → refused, no group made, the order untouched', array() === $r3['created'] && 1 === count( $r3['errors'] ) && false !== strpos( $r3['errors'][0], $case[1] ) && 0 === count( $s3->stays ) && 'ordered' === $s3->order( $o3 )['status'], json_encode( $r3['errors'] ) );
}
update_option( Store::DB_VERSION_OPTION, '1.8' );
list( $s4, $o4 ) = qt_store_order( '2026-12-11', array( array( 'Test Goby', 2, 0 ) ) );
$r4              = Orders::check_in( $s4, $s4->order( $o4 ), $today, $settings, $base, 8, array( 'qt_start' => '2026-12-14' ) );
check( 'while Systems is still updating (DB 1.8): refused, nothing written', array() === $r4['created'] && array( Qt_Start::updating_text() ) === $r4['errors'] && 0 === count( $s4->stays ) );
$r4b = Orders::check_in( $s4, $s4->order( $o4 ), $today, $settings, $base );
check( '…while a check-in without it works as always', 1 === count( $r4b['created'] ) );
$set = Qt_Start::set( $s4, array( $r4b['created'][0]['stay_id'] ), '2026-12-14', $base, $today, $settings );
check( '…and Qt_Start::set() writes nothing', Qt_Start::updating_text() === $set['error'] && array() === $set['event_ids'] );
update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );

echo "4. A split carries the QT start to its sister\n";
$own   = $store->stay( $id1, $today, $settings );
$t512  = $store->tank_by_number( 513 );
$split = $store->split_stay( $own, 1, $t512, $base, $today, $settings );
$sis   = $store->stay( $split['stay_id'], $today, $settings );
check( 'the sister: same Received, same QT start, same day', '2026-12-11' === $sis['checkin_date'] && '2026-12-14' === $sis['qt_start_date'] && 2 === $sis['day'] && in_array( 'note:qt_start:2026-12-14', qt_types( $store, $split['stay_id'] ), true ) );
check( 'the split\'s Undo ids are the three of before (the note is not one of them)', 3 === count( $split['event_ids'] ) );

echo "5. Qt_Start::set(): only where it changes\n";
$id2 = $r['created'][1]['stay_id'];
$set = Qt_Start::set( $store, array( $id1, $id2, $split['stay_id'] ), '2026-12-14', $base, $today, $settings );
check( 'all three already on 12-14 → same, nothing written', array() === $set['event_ids'] && 3 === count( $set['same'] ) );
$set = Qt_Start::set( $store, array( $id1 ), '2026-12-15', $base, $today, $settings );
check( 'a new day → one note', 1 === count( $set['event_ids'] ) && 1 === $store->stay( $id1, $today, $settings )['day'] );
$set = Qt_Start::set( $store, array( $id1 ), '', $base, $today, $settings );
check( '"" → back to the Received day ("qt_start:")', 1 === count( $set['event_ids'] ) && 5 === $store->stay( $id1, $today, $settings )['day'] && null === $store->stays[ $id1 ]['qt_start_date'] );
$set = Qt_Start::set( $store, array( $id1 ), '2026-12-09', $base, $today, $settings );
check( 'before Received → refused, named', array( $id1 => 'before' ) === $set['refused'] && array() === $set['event_ids'] );
$store->record_event( $id2, array_merge( $base, array( 'type' => 'clear', 'note' => 'cleared:2026-12-15' ) ), $today, $settings );
$set = Qt_Start::set( $store, array( $id2 ), '2026-12-13', $base, $today, $settings );
check( 'a finished group → refused (finished)', array( $id2 => 'finished' ) === $set['refused'] );

echo "6. The order card\n";
list( $s6, $o6 ) = qt_store_order( '2026-12-11', array( array( 'Blonde Test Tang', 4, 0 ), array( 'Test Goby', 2, 0 ) ) );
$r6              = Orders::check_in( $s6, $s6->order( $o6 ), $today, $settings, $base );
$g6              = Qt_Start::order_groups( $s6, $s6->order( $o6 ), $today, $settings );
$card            = Qt_Start::card( $s6->order( $o6 ), $g6, $today );
check( 'all on their Received day: "QT started on the Received day (12-11-26)."; Received day was earlier? offered', 'received' === $card['state'] && 'QT started on the Received day (12-11-26).' === $card['text'] && $card['earlier'] && '2026-12-25' === $card['max'], $card['text'] );
$sp6  = $s6->split_stay( $s6->stay( $r6['created'][0]['stay_id'], $today, $settings ), 2, $s6->tank_by_number( 521 ), $base, $today, $settings );
$done = Qt_Start::set_for_order( $s6, $s6->order( $o6 ), '2026-12-14', array( 'actor_id' => 3 ), $today, $settings );
check( 'Start QT late reaches the split-off group too: 3 groups', '' === $done['error'] && 3 === count( $done['event_ids'] ) && '2026-12-14' === $s6->stay( $sp6['stay_id'], $today, $settings )['qt_start_date'], $done['message'] );
check( 'the answer names the new suggested Ready to ship day', false !== strpos( $done['message'], 'QT start set to 12-14-26 for 3 groups.' ) && false !== strpos( $done['message'], 'suggested Ready to ship day is now 01-11-27' ), $done['message'] );
$card = Qt_Start::card( $s6->order( $o6 ), Qt_Start::order_groups( $s6, $s6->order( $o6 ), $today, $settings ), $today );
check( 'after: "Received Fri 12-11-26. QT started Mon 12-14-26, 3 days later. 3 groups."; no Received-earlier offer', 'late' === $card['state'] && 'Received Fri 12-11-26. QT started Mon 12-14-26, 3 days later. 3 groups.' === $card['text'] && ! $card['earlier'], $card['text'] );
$again = Qt_Start::set_for_order( $s6, $s6->order( $o6 ), '2026-12-14', array( 'actor_id' => 3 ), $today, $settings );
check( 'a second press: "Nothing changed: these groups already start QT on 12-14-26."', 'Nothing changed: these groups already start QT on 12-14-26.' === $again['message'] && array() === $again['event_ids'] );
check( 'every event the card wrote has source order', 'order' === end( $s6->events )['source'] );
$n = count( $s6->events );
Qt_Start::set( $s6, array( $sp6['stay_id'] ), '', $base, $today, $settings );
$card = Qt_Start::card( $s6->order( $o6 ), Qt_Start::order_groups( $s6, $s6->order( $o6 ), $today, $settings ), $today );
check( 'mixed: "QT start: 1 group on its Received day (Tank 521), 2 groups Mon 12-14-26."', 'mixed' === $card['state'] && 'QT start: 1 group on its Received day (Tank 521), 2 groups Mon 12-14-26.' === $card['text'], $card['text'] );
$back = Qt_Start::set_for_order( $s6, $s6->order( $o6 ), '', array( 'actor_id' => 3 ), $today, $settings );
check( 'Same as Received: one note per group with an own day', 2 === count( $back['event_ids'] ) && false !== strpos( $back['message'], 'back to the Received day for 2 groups' ), $back['message'] );

echo "7. Received day was earlier?\n";
list( $s7, $o7 ) = qt_store_order( '2026-12-14', array( array( 'Blonde Test Tang', 4, 0 ), array( 'Test Goby', 2, 0 ) ) );
$r7              = Orders::check_in( $s7, $s7->order( $o7 ), $today, $settings, $base );
$days            = array();
foreach ( $r7['created'] as $c ) {
	$days[] = $s7->stay( $c['stay_id'], $today, $settings )['day'];
}
check( 'before: received 12-14 (typed as the day QT started), day 2', array( 2, 2 ) === $days );
$out = Qt_Start::received_earlier( $s7, $s7->order( $o7 ), '2026-12-11', array( 'actor_id' => 3 ), $today, $settings );
check( 'answer', '' === $out['error'] && 4 === count( $out['event_ids'] ) && 0 === strpos( $out['message'], 'Received day set to 12-11-26 for 2 groups and this order; QT start stays 12-14-26.' ), $out['message'] . $out['error'] );
$g = $s7->stay( $r7['created'][0]['stay_id'], $today, $settings );
check( 'the group: Received 12-11, QT start 12-14, still day 2; the order says 12-11', '2026-12-11' === $g['checkin_date'] && '2026-12-14' === $g['qt_start_date'] && 2 === $g['day'] && '2026-12-11' === $s7->order( $o7 )['received_date'] );
check( 'qt_start first, checkin second', array( 'arrival', 'note:qt_start:2026-12-14', 'note:checkin:2026-12-11' ) === qt_types( $s7, $r7['created'][0]['stay_id'] ) );
$card = Qt_Start::card( $s7->order( $o7 ), Qt_Start::order_groups( $s7, $s7->order( $o7 ), $today, $settings ), $today );
check( 'the card now reads late, and offers it no more', 'late' === $card['state'] && ! $card['earlier'] && '' === $card['mismatch'] );
$twice = Qt_Start::received_earlier( $s7, $s7->order( $o7 ), '2026-12-10', array( 'actor_id' => 3 ), $today, $settings );
check( 'refused once a group has its own QT start', '' !== $twice['error'] );

// A run cut off after each single write: every day number unchanged.
list( $s8, $o8 ) = qt_store_order( '2026-12-14', array( array( 'Test Goby', 2, 0 ) ) );
$r8              = Orders::check_in( $s8, $s8->order( $o8 ), $today, $settings, $base );
$sid             = $r8['created'][0]['stay_id'];
$s8->record_event( $sid, array( 'type' => 'note', 'note' => 'qt_start:2026-12-14', 'source' => 'order' ), $today, $settings );
check( 'cut off after the first write: still day 2, Received still 12-14', 2 === $s8->stay( $sid, $today, $settings )['day'] && '2026-12-14' === $s8->stay( $sid, $today, $settings )['checkin_date'] );
$s8->record_event( $sid, array( 'type' => 'note', 'note' => 'checkin:2026-12-11', 'source' => 'order' ), $today, $settings );
check( 'cut off after the second (order not written): still day 2', 2 === $s8->stay( $sid, $today, $settings )['day'] );
$card = Qt_Start::card( $s8->order( $o8 ), Qt_Start::order_groups( $s8, $s8->order( $o8 ), $today, $settings ), $today );
check( 'the card says so: "The groups say Received 12-11-26; this order says 12-14-26."', 'The groups say Received 12-11-26; this order says 12-14-26.' === $card['mismatch'], $card['mismatch'] );
$fin = Qt_Start::finish( $s8, $s8->order( $o8 ), $today, $settings );
check( 'Finish writes the order\'s day; still day 2', '' === $fin['error'] && '2026-12-11' === $s8->order( $o8 )['received_date'] && 2 === $s8->stay( $sid, $today, $settings )['day'] );
list( $s9, $o9 ) = qt_store_order( '2026-12-14', array( array( 'Test Goby', 2, 0 ) ) );
Orders::check_in( $s9, $s9->order( $o9 ), $today, $settings, $base );
check( 'refused: a day not before Received, a day more than 14 before it', '' !== Qt_Start::received_earlier( $s9, $s9->order( $o9 ), '2026-12-14', array(), $today, $settings )['error'] && '' !== Qt_Start::received_earlier( $s9, $s9->order( $o9 ), '2026-11-29', array(), $today, $settings )['error'] );
$s9->locks[ Tie::LOCK ] = true;
check( 'refused while a check-in or tie holds the lock', Tie::busy_text() === Qt_Start::received_earlier( $s9, $s9->order( $o9 ), '2026-12-11', array(), $today, $settings )['error'] );

echo "8. The 1.9 upgrade\n";
$stays_sql        = '';
$GLOBALS['wpdb'] = (object) array( 'prefix' => 'wp_' );
foreach ( Store::schema() as $sql ) {
	if ( false !== strpos( $sql, 'fh_stays (' ) ) {
		$stays_sql = $sql;
	}
}
unset( $GLOBALS['wpdb'] );
check( 'DB 1.9 or later; fh_stays.qt_start_date DATE NULL right after sale_ready_date', version_compare( Store::DB_VERSION, '1.9', '>=' ) && 1 === preg_match( "/sale_ready_date DATE NULL,\n\t+qt_start_date DATE NULL,\n/", $stays_sql ) );
check( 'the gate waits for the column', in_array( 'qt_start_date', Store::REQUIRED_COLUMNS['stays'], true ) && array( 'stays.qt_start_date' ) === Store::missing_columns( array( 'orders' => array( 'sale_date', 'forum_url' ), 'order_lines' => Store::REQUIRED_COLUMNS['order_lines'], 'stays' => array( 'size_slug', 'size_label', 'needs_id' ), 'buildings' => array( 'own_water' ), 'tank_logs' => array( 'setup_id' ), 'stay_events' => array( 'from_setup_id', 'to_setup_id' ) ) ) );
check( 'the fence is looked for only on a site that had an older Systems', Store::needs_qt_start_fence( '1.8' ) && Store::needs_qt_start_fence( '1.2' ) && ! Store::needs_qt_start_fence( '1.9' ) && ! Store::needs_qt_start_fence( false ) && ! Store::needs_qt_start_fence( '' ) );
$state = Replay::state( array(), array( array( 'id' => 1, 'type' => 'arrival', 'qty' => 2, 'to_tank_id' => 5, 'note' => '', 'event_at' => '2026-12-11 18:00:00' ) ), $today );
check( 'the replay writes the column only once it is there', ! array_key_exists( 'qt_start_date', Store::cached_row( $state, 'now', false ) ) && array_key_exists( 'qt_start_date', Store::cached_row( $state, 'now', true ) ) && null === Store::cached_row( $state, 'now', true )['qt_start_date'] );
$src = (string) file_get_contents( dirname( __DIR__ ) . '/class-store.php' );
check( 'no backfill: the install step only looks for the fence, never replays', false !== strpos( $src, 'self::settle_qt_start_fence( $installed )' ) && false === strpos( $src, 'UPDATE ' . "' . self::table( 'stays' ) . ' SET qt_start_date" ) );
check( 'the replay reads the fence from the option', array_key_exists( 'qt_start_fence', Settings::replay_opts( $settings ) ) );

echo "9. Typed notes cannot pose as a QT start\n";
check( 'Tie::typed_note() puts a space in front of "qt_start:…"', ' qt_start:2026-12-14' === Tie::typed_note( 'qt_start:2026-12-14' ) && 'QT looks fine' === Tie::typed_note( 'QT looks fine' ) );

fh_finish();
