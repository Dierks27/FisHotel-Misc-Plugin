<?php
/**
 * Missed steps (0.46.39), step 5: the medication runs drive what is due
 * today, and every screen that shows due steps gives the SAME answer —
 * the desk's To do (the day's list), the phone's list, a tank's own screen
 * on the phone, the Dose sheet's due doses and the Board's tank card. Each
 * run situation is read on all of them and they must agree, and agree with
 * the day worked out by hand. Then the finish: the bath and the move wait
 * for a late run, the copper test runs on to the day before the moved
 * bath, the planned Clean Room day (ACTION NEEDED) follows, and the Ready
 * to ship day customers read does not move.
 *
 * Spa 500 (Building 500, tanks 511 #18, 512 #19) runs 14 Day CM. A group
 * checked in on 12-01-26 = day 1: copper to 2.0 day 1, to 2.4 day 2, copper
 * test days 2–15, Metronidazole days 2, 4 … 12 (a run is 5; the 6th is the
 * planned extra), the fluke treatment days 8 and 14, the bath and the move
 * day 16. The first day judged is 11-01-26.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-agree-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once dirname( __DIR__ ) . '/class-app-board.php';

use FisHotel\Misc\Sections\Clean_Room\App_Board;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Past_Due;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );

$settings  = Settings::get();
$protocols = Settings::protocols();
$fk        = Courses::fluke_key();
$cm        = $protocols['templates']['14 Day CM'];
$p1        = $cm[5]['label'];
$p2        = $cm[6]['label'];
$runs      = array( 'metro' => true, $fk => true );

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

function log_on( Fake_Store $store, $date, $kind, $note, $value = null ) {
	return $store->log_building( 5, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function metro( Fake_Store $store, $date ) {
	return log_on( $store, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
}

function fluke( Fake_Store $store, $date ) {
	global $fk;
	return log_on( $store, $date, 'dose', Protocol::dose_text( $fk, 2, 'g' ), 2 );
}

/**
 * Everything 14 Day CM asks of a group started on $start, on its day, from $start to $through, but what $skip
 * names ("metro@2026-12-06", "fluke@…", "cudose@…", "cu@…"); the bath is ticked on its day.
 */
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
			metro( $store, $date );
		}
		if ( ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			fluke( $store, $date );
		}
	}
}

/** "Label" or "Label (done)" for the run lines of a list of to-do items, each label once, sorted. */
function run_lines( array $items ) {
	global $runs;
	$out = array();
	foreach ( $items as $item ) {
		if ( 'dose' !== (string) ( $item['kind'] ?? '' ) || ! isset( $runs[ (string) Protocol::medication_key( (string) $item['label'] ) ] ) ) {
			continue;
		}
		$key = (string) $item['label'];
		$out[ $key ] = ( $out[ $key ] ?? false ) || ! empty( $item['done'] );
	}
	ksort( $out );
	$lines = array();
	foreach ( $out as $label => $done ) {
		$lines[] = $label . ( $done ? ' (done)' : '' );
	}
	return $lines;
}

/** The labels only (no done mark): what the Dose sheet lists (it has no ticks). */
function bare( array $lines ) {
	return array_values( array_unique( array_map( static function ( $line ) {
		return str_replace( ' (done)', '', $line );
	}, $lines ) ) );
}

/**
 * Every screen's answer for Spa 500 on a day: desk (the day's list), phone (its list), tank (the phone's screen of
 * each tank with fish), dose (the Dose sheet of that tank, the system's due doses), board (the Board's tank card
 * count, from that tank's to-do).
 */
function screens( Fake_Store $store, $today, array $tanks = array( 511 ) ) {
	global $settings, $protocols;
	$room  = $store->room( $today, $settings, $protocols );
	$block = null;
	foreach ( $room['todo']['blocks'] as $b ) {
		if ( 'system' === $b['type'] && 500 === (int) $b['number'] ) {
			$block = $b;
		}
	}
	$phone = null;
	foreach ( Front_Desk::todo_screen( $room['todo'] )['blocks'] as $b ) {
		if ( 'system' === $b['type'] && 500 === (int) $b['number'] ) {
			$phone = $b;
		}
	}
	$tank  = array();
	$dose  = array();
	$cards = array();
	$board = App_Board::collect( $store, $today );
	foreach ( $tanks as $number ) {
		$screen = Front_Desk::screen_from( $store, $number, $settings, $today );
		foreach ( $screen['tank']['todo'] as $item ) {
			$tank[] = $item;
		}
		$w = Dose::waters( $store, $store->tank_by_number( $number ), $today, $settings, $protocols );
		foreach ( $w['system']['items'] as $item ) {
			$dose[] = $item;
		}
		$own       = null;
		$room_tank = null;
		foreach ( $room['tanks'] as $t ) {
			if ( (int) $t['number'] === (int) $number ) {
				$room_tank = $t;
			}
		}
		$open = count( array_filter( $room_tank['todo'], static function ( $i ) { return empty( $i['done'] ); } ) );
		$want = sprintf( 'to do: %1$d of %2$d left', $open, count( $room_tank['todo'] ) );
		foreach ( $board['areas'] ?? array() as $area ) {
			foreach ( $area['systems'] ?? array() as $system ) {
				foreach ( $system['tanks'] ?? array() as $card ) {
					if ( (int) ( $card['number'] ?? 0 ) === (int) $number ) {
						$own = $card;
					}
				}
			}
		}
		// The card's count is the tank's own to-do, and what it names as due holds the open run lines.
		$due = array();
		foreach ( null !== $own && '' !== (string) $own['due'] ? explode( ' · ', (string) $own['due'] ) : array() as $label ) {
			$due[] = array(
				'label' => $label,
				'kind'  => 'dose',
				'done'  => false,
			);
		}
		$cards[ $number ] = null !== $own && $want === (string) $own['todo'] ? run_lines( $due ) : array( 'no card' );
	}
	return array(
		'desk'  => run_lines( $block['items'] ),
		'phone' => run_lines( $phone['items'] ),
		'tank'  => run_lines( $tank ),
		'dose'  => bare( run_lines( $dose ) ),
		'board' => $cards,
		'block' => $block,
		'room'  => $room,
	);
}

/** Every screen agrees, and the answer is $want. */
function agree( $label, Fake_Store $store, $today, array $want, array $tanks = array( 511 ) ) {
	$s  = screens( $store, $today, $tanks );
	$open = array_values( array_filter( $want, static function ( $line ) {
		return false === strpos( $line, ' (done)' );
	} ) );
	$ok   = $s['desk'] === $want && $s['phone'] === $want && $s['tank'] === $want && $s['dose'] === bare( $want );
	foreach ( $s['board'] as $lines ) {
		$ok = $ok && $lines === $open;
	}
	check( $label . ' — desk, phone, tank screen, Dose sheet and Board: ' . ( $want ? implode( ', ', $want ) : 'nothing' ), $ok, json_encode( array_intersect_key( $s, array_flip( array( 'desk', 'phone', 'tank', 'dose', 'board' ) ) ) ) );
	return $s;
}

/** The note of the block's line with that label ('' when none). */
function note_of( array $block, $label ) {
	foreach ( $block['items'] as $item ) {
		if ( $label === $item['label'] ) {
			return (string) $item['note'];
		}
	}
	return '';
}

/** The labels of a block's lines of a day (every kind but the feeding). */
function labels( array $block ) {
	$out = array();
	foreach ( $block['items'] as $item ) {
		if ( 'feed' !== $item['kind'] ) {
			$out[] = $item['label'];
		}
	}
	return $out;
}

$metro_note = $cm[4]['note'];

/* ------------------------------------------------------------------ */
echo "1. On time: every screen lists the schedule's own days, with the schedule's own words\n";

$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 16 ) );
$x = agree( '12-06 (dose 3, logged)', $s, d( 6 ), array( 'Metronidazole (done)' ) );
check( '…its words are the schedule\'s note, nothing added', $metro_note === note_of( $x['block'], 'Metronidazole' ) );
agree( '12-07 (no dose day)', $s, d( 7 ), array() );
agree( '12-08 (dose 4 and the first fluke dose)', $s, d( 8 ), array( 'Metronidazole (done)', $p1 . ' (done)' ) );
$x = agree( '12-12 (the planned extra, the 6th, on its day)', $s, d( 12 ), array( 'Metronidazole (done)' ) );
check( '…the planned extra on its day: the schedule\'s note, nothing added', $metro_note === note_of( $x['block'], 'Metronidazole' ) );
agree( '12-14 (the second fluke dose)', $s, d( 14 ), array( $p2 . ' (done)' ) );
$x = screens( $s, d( 16 ) );
check( '12-16: the bath on its day, no copper test (it ends day 15)', in_array( 'Bath, then move to the Clean Room', labels( $x['block'] ), true ) && ! in_array( 'Copper test', labels( $x['block'] ), true ) );
$on_time_sale = array();
foreach ( $s->open_stays( array(), d( 10 ), $settings ) as $stay ) {
	if ( (int) $stay['id'] === $a ) {
		$on_time_sale = $stay;
	}
}

/* ------------------------------------------------------------------ */
echo "2. Metronidazole one day late: red on the last day it holds, the rest one day later, an extra offered\n";

// Metro 02, 04; not on 06. On 12-07 the dose is still due (04 + 3) with the words; logged on 07, then 09 and 11.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 16 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ), 'metro@' . d( 10 ), 'metro@' . d( 12 ) ) );
$x = agree( '12-06 (not given yet: due)', $s, d( 6 ), array( 'Metronidazole' ) );
$x = agree( '12-07, before the late dose: due, the last day it holds', $s, d( 7 ), array( 'Metronidazole' ) );
check_same( '…with the words before the schedule\'s note', 'Dose 3 of 5 was due 12-06-26: today is the last day this run holds. ' . $metro_note, note_of( $x['block'], 'Metronidazole' ) );
metro( $s, d( 7 ) );
$x = agree( '12-07, dosed: done', $s, d( 7 ), array( 'Metronidazole (done)' ) );
check_same( '…said to be given late, the rest one day later', 'Dose 3 of 5, given late (planned 12-06-26): the doses after it move one day later. ' . $metro_note, note_of( $x['block'], 'Metronidazole' ) );
agree( '12-08: no metro (the schedule\'s day 8 moved to 12-09); the first fluke dose', $s, d( 8 ), array( $p1 . ' (done)' ) );
$x = agree( '12-09: dose 4', $s, d( 9 ), array( 'Metronidazole' ) );
check_same( '…its words', 'Dose 4 of 5 (planned 12-08-26; the run moved after a late dose). ' . $metro_note, note_of( $x['block'], 'Metronidazole' ) );
metro( $s, d( 9 ) );
agree( '12-10: nothing of metro', $s, d( 10 ), array() );
metro( $s, d( 11 ) );
agree( '12-11: dose 5, logged', $s, d( 11 ), array( 'Metronidazole (done)' ) );
agree( '12-12: nothing of metro (the run is done)', $s, d( 12 ), array() );
$x = agree( '12-13: the planned extra (two days after the last)', $s, d( 13 ), array( 'Metronidazole' ) );
check_same( '…said to be the planned extra, optional', 'The planned extra (dose 6), not part of the run; optional. ' . $metro_note, note_of( $x['block'], 'Metronidazole' ) );
$x = agree( '12-15: the extra offered for the late dose (before the bath)', $s, d( 15 ), array( 'Metronidazole' ) );
check_same( '…its words', 'One extra dose today, because of the late dose on 12-07-26; optional. ' . $metro_note, note_of( $x['block'], 'Metronidazole' ) );
$x = screens( $s, d( 16 ) );
check( '12-16: no bath (it moved one day), the copper test runs on to the day before the bath', ! in_array( 'Bath, then move to the Clean Room', labels( $x['block'] ), true ) && in_array( 'Copper test', labels( $x['block'] ), true ), json_encode( labels( $x['block'] ) ) );
$x = screens( $s, d( 17 ) );
check( '12-17: the bath, with its planned day in its words; no copper test', in_array( 'Bath, then move to the Clean Room', labels( $x['block'] ), true ) && ! in_array( 'Copper test', labels( $x['block'] ), true ) && 0 === strpos( note_of( $x['block'], 'Bath, then move to the Clean Room' ), 'Planned for 12-16-26; it waits for the late medication run. ' ), note_of( $x['block'], 'Bath, then move to the Clean Room' ) );
// The planned Clean Room day (a staff day; ACTION NEEDED reads it): on the room's groups and on a screen without the room.
$room_planned = '';
foreach ( $x['room']['tanks'] as $t ) {
	foreach ( $t['occupants'] as $stay ) {
		if ( (int) $stay['id'] === $a ) {
			$room_planned = (string) $stay['finish_planned'];
		}
	}
}
$late_stays = $s->open_stays( array(), d( 10 ), $settings );
$from_store = '';
foreach ( Past_Due::annotate_from_store( $s, $late_stays, d( 10 ) ) as $stay ) {
	if ( (int) $stay['id'] === $a ) {
		$from_store = (string) $stay['finish_planned'];
	}
}
check( 'the planned Clean Room day is 12-17 on the room and on a screen without it (Past_Due agrees)', d( 17 ) === $room_planned && d( 17 ) === $from_store, $room_planned . ' / ' . $from_store );
$late_sale = array();
foreach ( $late_stays as $stay ) {
	if ( (int) $stay['id'] === $a ) {
		$late_sale = $stay;
	}
}
$sale_keys = array_filter(
	array_keys( $on_time_sale ),
	static function ( $k ) {
		return false !== strpos( $k, 'sale' ) || false !== strpos( $k, 'qt_start' ) || false !== strpos( $k, 'ready' );
	}
);
check( 'the customers\' days do not move: the Ready to ship day and the QT start are those of the group on time', $sale_keys && array_intersect_key( $on_time_sale, array_flip( $sale_keys ) ) === array_intersect_key( $late_sale, array_flip( $sale_keys ) ), json_encode( array_intersect_key( $late_sale, array_flip( $sale_keys ) ) ) );

/* ------------------------------------------------------------------ */
echo "3. Metronidazole two days late: the run starts over\n";

$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 8 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$x = agree( '12-08, no dose since 12-04: a new run, dose 1, and the first fluke dose', $s, d( 8 ), array( 'Metronidazole', $p1 . ' (done)' ) );
check_same( '…its words', 'New run, dose 1 of 5 (no dose since 12-04-26). ' . $metro_note, note_of( $x['block'], 'Metronidazole' ) );
metro( $s, d( 8 ) );
$x = agree( '12-10: dose 2 of the new run', $s, d( 10 ), array( 'Metronidazole' ) );
check_same( '…its words', 'Dose 2 of 5 of the new run. ' . $metro_note, note_of( $x['block'], 'Metronidazole' ) );
check( '…the finish moves 6 days: the planned Clean Room day 12-22', 6 === $x['room']['todo']['missed']['shift'][ $a ] );

/* ------------------------------------------------------------------ */
echo "4. The fluke treatment: day 7 still holds, day 8 starts it over\n";

$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 15 ), array( 'fluke@' . d( 14 ) ) );
$x = agree( '12-15 (7 days after 12-08): the second dose still due', $s, d( 15 ), array( $p2 ) );
check( '…said to be day 7, the last day that still counts (round 2: never "was due" for a day that is fine)', 0 === strpos( note_of( $x['block'], $p2 ), 'Dose 2 of 2: today is day 7, the last day that still counts.' ), note_of( $x['block'], $p2 ) );
$x = agree( '12-16: the dose starts it over (a new first dose); the bath is not today', $s, d( 16 ), array( $p1 ) );
check( '…no bath on 12-16', ! in_array( 'Bath, then move to the Clean Room', labels( $x['block'] ), true ) );

/* ------------------------------------------------------------------ */
echo "5. No copper on the QT start day: QT has not started, nothing but the feeding\n";

$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 2 ), array( 'cudose@' . d( 1 ), 'cudose@' . d( 2 ), 'metro@' . d( 2 ) ) );
$x = agree( '12-02: no run line anywhere', $s, d( 2 ), array() );
check( '…the block counts no day and says why; its only line is the feeding', array() === $x['block']['days'] && array() === labels( $x['block'] ) && 'QT not started (no copper yet): 4 × Test Goby, Tank 511. Fed; nothing else is due for them.' === ( $x['block']['held']['text'] ?? '' ), json_encode( array( $x['block']['days'], labels( $x['block'] ), $x['block']['held'] ?? null ) ) );
$tank_items = array();
foreach ( $x['room']['tanks'] as $t ) {
	if ( 511 === (int) $t['number'] ) {
		$tank_items = array_column( $t['todo'], 'kind' );
	}
}
check( '…the tank\'s own to-do: the feeding only', array( 'feed' ) === $tank_items, json_encode( $tank_items ) );
$w = Dose::waters( $s, $s->tank_by_number( 511 ), d( 2 ), $settings, $protocols );
check( '…the Dose sheet finds nothing due', array() === $w['system']['items'] && array() === $w['tank']['items'] );

/* ------------------------------------------------------------------ */
echo "6. Two QT days in one water: the later one came into a running quarantine (ROUND-5 B): as before 0.46.39\n";

// A starts 12-01 in 511, B starts 12-04 in 512 — Building 500's quarantine ran since 12-01: B joined it. The owner never
// does that (ROUND-5 Addendum B), so B is not judged: every screen reads as 0.46.38 for both, and B is on the Not
// checked list.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$b = group( $s, 512, 'Test Blenny', 2, d( 4 ) );
perfect( $s, d( 1 ), d( 12 ) );
foreach ( array( 5, 6, 7, 9, 11, 12 ) as $day ) {
	$on            = screens( $s, d( $day ), array( 511, 512 ) );
	$s->missed_off = true;
	$off           = screens( $s, d( $day ), array( 511, 512 ) );
	$s->missed_off = false;
	$keys          = array_flip( array( 'desk', 'phone', 'tank', 'dose', 'board' ) );
	check( d( $day ) . ': desk, phone, tank screen, Dose sheet and Board as 0.46.38', array_intersect_key( $on, $keys ) === array_intersect_key( $off, $keys ), json_encode( array( array_intersect_key( $on, $keys ), array_intersect_key( $off, $keys ) ) ) );
}
$m = \FisHotel\Misc\Sections\Clean_Room\Missed::for_request( $s, d( 6 ), $settings, $protocols );
check( '…B is on the Not checked list, nothing names it', array( $b ) === array_map( 'intval', array_column( $m['not_checked'], 'id' ) ) && array() === $m['items'] && ! isset( $m['shift'][ $b ] ), json_encode( $m['not_checked'] ) );

fh_finish();
