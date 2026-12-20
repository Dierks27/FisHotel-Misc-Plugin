<?php
/**
 * Missed steps (0.46.39), step 10: Past_Due's case finish_after_ready.
 * A late medication run moves the bath and the move to the Clean Room (a
 * staff day). When that moves the move past the Ready to ship day
 * customers read, the group is ACTION NEEDED: "Clean Room move now
 * 12-22-26 (the Metronidazole run started over) — after Ready to ship
 * 12-20-26, which customers read. Change the Ready to ship day, or keep
 * it." Nothing changes by itself: the Ready to ship day stays as it is.
 * It never shows when the schedule itself put the move there (0.46.38
 * read the same), when the Ready to ship day is not later than today (the
 * older cases say so), or once the fish are in the Clean Room.
 *
 * Spa 500 (b5) runs 14 Day CM; a group checked in on 12-01-26 = day 1
 * (its planned move 12-16-26); the first day judged is 11-01-26. Every
 * fish is invented.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-past-due-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                       = 8;

$settings  = Settings::get();
$protocols = Settings::protocols();
$base      = array( 'actor_id' => 8, 'source' => 'qr' );

function d( $day ) {
	return sprintf( '2026-12-%02d', $day );
}

function fresh() {
	$store        = new Fake_Store();
	$store->clock = '2026-11-20 18:00:00';
	return $store;
}

function group( Fake_Store $store, $tank, $species, $qty, $date ) {
	global $settings;
	$tid = (int) $store->tank_by_number( $tank )['id'];
	$id  = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => $tid ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => $tid, 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
	return $id;
}

function log_on( Fake_Store $store, $date, $kind, $note, $value = null, $bid = 5 ) {
	return $store->log_building( $bid, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function perfect( Fake_Store $store, $start, $through, array $skip = array() ) {
	for ( $date = $start; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		$do  = static function ( $what ) use ( $skip, $date ) {
			return ! in_array( $what . '@' . $date, $skip, true );
		};
		if ( ( 1 === $day || 2 === $day ) && $do( 'cudose' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'copper', 34, 'ml' ), 34 );
		}
		if ( $day >= 2 && $day <= 15 && $do( 'cu' ) ) {
			log_on( $store, $date, 'copper', '', 2.4 );
		}
		if ( $day >= 2 && $day <= 12 && 0 === $day % 2 && $do( 'metro' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
		}
		if ( ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			log_on( $store, $date, 'dose', Protocol::dose_text( Courses::fluke_key(), 2, 'g' ), 2 );
		}
	}
}

/** A group of the room on a day, as the room annotates it. */
function occupant( Fake_Store $store, $today, $stay_id ) {
	global $settings, $protocols;
	foreach ( $store->room( $today, $settings, $protocols )['tanks'] as $tank ) {
		foreach ( (array) $tank['occupants'] as $stay ) {
			if ( (int) $stay['id'] === (int) $stay_id ) {
				return $stay;
			}
		}
	}
	return array();
}

/* ------------------------------------------------------------------ */
echo "1. The rule (pure)\n";

$stay = array( 'status' => 'in_qt', 'qty_live' => 4, 'checkin_date' => d( 1 ), 'stand_area' => 'spa', 'sale_ready_date' => d( 20 ), 'sale_ready' => false, 'sale_ready_suggested' => '2026-12-29' );
$r    = Past_Due::reasons( $stay, d( 12 ), d( 22 ), 'spa', null, array( 'shift' => 6, 'why' => 'the Metronidazole run started over' ) );
check_same( 'moved past the Ready to ship day customers read: one reason', array( Past_Due::FINISH_AFTER_READY ), array_column( $r, 'case' ) );
check_same( '…its words', 'Clean Room move now 12-22-26 (the Metronidazole run started over) — after Ready to ship 12-20-26, which customers read. Change the Ready to ship day, or keep it.', $r[0]['text'] ?? '' );
check_same( '…its short words and what to do', array( 'Clean Room move now 12-22-26 — after Ready to ship 12-20-26', 'Change the Ready to ship day, or keep it.', d( 22 ) ), array( $r[0]['head'] ?? '', $r[0]['todo'] ?? '', $r[0]['due'] ?? '' ) );
check_same( 'the move moved, but not past the Ready to ship day: nothing', array(), Past_Due::reasons( $stay, d( 12 ), d( 19 ), 'spa', null, array( 'shift' => 3, 'why' => 'x' ) ) );
check_same( 'on the Ready to ship day itself: nothing new (not after it)', array(), Past_Due::reasons( $stay, d( 12 ), d( 20 ), 'spa', null, array( 'shift' => 4, 'why' => 'x' ) ) );
check_same( 'the schedule itself put the move after it (nothing moved): nothing new — as 0.46.38', array(), Past_Due::reasons( $stay, d( 12 ), d( 22 ), 'spa' ) );
check_same( '…nor when it was already after it before the run moved it', array(), Past_Due::reasons( $stay, d( 12 ), d( 22 ), 'spa', null, array( 'shift' => 1, 'why' => 'x' ) ) );
$set = $stay;
unset( $set['sale_ready_date'] );
$r = Past_Due::reasons( array_merge( $set, array( 'sale_ready_suggested' => d( 20 ) ) ), d( 12 ), d( 22 ), 'spa', null, array( 'shift' => 6, 'why' => 'the Metronidazole run started over' ) );
check_same( 'no Ready to ship day set: the suggested day customers read counts', array( Past_Due::FINISH_AFTER_READY ), array_column( $r, 'case' ) );
check_same( 'the Ready to ship day already passed: only the older case (b), not this one', array( Past_Due::READY_SPA ), array_column( Past_Due::reasons( array_merge( $stay, array( 'sale_ready_date' => d( 11 ) ) ), d( 12 ), d( 16 ), 'spa', null, array( 'shift' => 6, 'why' => 'x' ) ), 'case' ) );
check_same( 'in a Clean Room tank already: nothing', array(), Past_Due::reasons( array_merge( $stay, array( 'stand_area' => 'clean', 'status' => 'cleared', 'cleared_date' => d( 11 ) ) ), d( 12 ), d( 22 ), 'clean', null, array( 'shift' => 6, 'why' => 'x' ) ) );
check( 'it is ACTION NEEDED like the other cases', in_array( Past_Due::FINISH_AFTER_READY, Past_Due::CASES, true ) );

echo "2. The room: a broken metro run\n";
$s = fresh();
$g = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . d( 20 ), 'event_at' => Store::site_noon_utc( d( 1 ) ) ), d( 1 ), $settings );
perfect( $s, d( 1 ), d( 12 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ), 'metro@' . d( 10 ), 'metro@' . d( 12 ) ) );
log_on( $s, d( 8 ), 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
log_on( $s, d( 10 ), 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
log_on( $s, d( 12 ), 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
$o = occupant( $s, d( 12 ), $g );
check_same( 'metro 12-02, 04, then 12-08: a new run, the move 12-22 (planned 12-16)', d( 22 ), $o['finish_planned'] ?? '' );
check_same( 'its Ready to ship day stays 12-20 (nothing changes by itself)', d( 20 ), (string) ( $o['sale_ready_date'] ?? '' ) );
$cases = array_column( Past_Due::of( $o ), 'text' );
check( 'ACTION NEEDED: the brief\'s words', in_array( 'Clean Room move now 12-22-26 (the Metronidazole run started over) — after Ready to ship 12-20-26, which customers read. Change the Ready to ship day, or keep it.', $cases, true ), json_encode( $cases ) );
$from_store = Past_Due::annotate_from_store( $s, array( $s->stay( $g, d( 12 ), $settings ) ), d( 12 ) );
check_same( 'the Fish groups tab (without the room) says the same', $cases, array_column( Past_Due::of( $from_store[0] ), 'text' ) );
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . d( 23 ), 'event_at' => Store::site_noon_utc( d( 12 ) ) ), d( 12 ), $settings );
$o = occupant( $s, d( 12 ), $g );
check( 'the Ready to ship day changed to 12-23: it goes away', ! in_array( Past_Due::FINISH_AFTER_READY, array_column( Past_Due::of( $o ), 'case' ), true ), json_encode( Past_Due::of( $o ) ) );

echo "3. On time: nothing new\n";
$q  = fresh();
$gq = group( $q, 511, 'Test Goby', 4, d( 1 ) );
$q->record_event( $gq, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . d( 16 ), 'event_at' => Store::site_noon_utc( d( 1 ) ) ), d( 1 ), $settings );
perfect( $q, d( 1 ), d( 12 ) );
$oq = occupant( $q, d( 12 ), $gq );
check_same( 'every dose on time: the move on its planned day, no reason', array( d( 16 ), array() ), array( $oq['finish_planned'] ?? '', Past_Due::of( $oq ) ) );

fh_finish();
