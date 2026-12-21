<?php
/**
 * Missed steps (0.46.39): the invariants, checked every morning of random
 * quarantines, the seven faults of round 2, the faults the checks of
 * round 3 found (Part A2: a fact judged on the schedule of the water and
 * day it is about) and those of round 4 (Part A3: a past day is judged on
 * the schedule its water had THAT day — the plan log —, a temporary
 * tank's stint is a stint, finished is finished), as small cases worked by
 * hand with their dates on paper.
 *
 * The invariants:
 * - I1 every group whose run is broken, or red on its last day, and not
 *   answered, is covered by exactly one listed line of that kind, until
 *   answered or it leaves quarantine ("Count missed steps from today"
 *   excepted: it takes red lines out by itself);
 *   and a red run line not answered stays listed, however its group moves
 *   (into water whose schedule has no such run, into or out of the
 *   temporary tank) and whatever schedule changes, until a dose of it is
 *   logged — one exemption: an answer that logs a late dose re-reads the
 *   run (real doses are the record; ROUND-4 "known": the steps asked only
 *   because the run had stretched go);
 * - I2 the ids on a screen are unique (desk, phone, the room read);
 * - I3 every listed line has an answer that is accepted; an accepted
 *   answer closes or changes that line; the same press again is refused
 *   and writes nothing;
 * - I4 every row an answer writes is in a water its group stood in on the
 *   row's day (a dated row: every group of the line; the answer note,
 *   written today: a water one of them stands in today);
 * - I5 a held group is listed, in one line, every day until an answer
 *   other than "QT starts later"; after that answer it is never held
 *   again, however it moves;
 * - I6 these presses change no line, walk, shift, hold, finish day or dose
 *   words: a schedule template saved unchanged, a building's schedule
 *   changed and changed back (a page read in between or not), a later
 *   bag, Received or the QT start retyped to the same day ("Count missed
 *   steps from today" changes no walk);
 * - I7 a one-day line listed yesterday and not answered is listed today,
 *   unless it was logged, its groups left quarantine, it passed the
 *   look-back, or "Count missed steps from today" was pressed — a real
 *   schedule change, a move, a tank are no reason;
 * - I8 with nothing missed, nothing is listed (the golden tests hold the
 *   payloads);
 * - I9 a real schedule change (a building to another template, a template
 *   edited; for good, undone the same day or three days later) changes
 *   nothing about any day before it: the lines of the morning stay (I7,
 *   I1), a group not held is not held (I9-held: a group's hold never
 *   starts without a new QT start), a finished group stays finished (I11);
 * - I10 no line names a group for a due day on which it did not stand in
 *   the water the line is about, or before its QT start;
 * - I11 a finished group's Clean Room day is the same every later morning,
 *   through every move, change and Save made on a later day, and no new
 *   line names it (ROUND-6D D6.3: the finish follows the schedule the day
 *   ended on — a group first seen finished on the morning of its finish
 *   day whose schedule then changed later that day is read again the next
 *   morning, as 0.46.38 reads it). ROUND-6E R7 amended, a known limit:
 *   when its building's schedule (its steps, a medication's numbers set
 *   to other numbers, the finish tick) was changed two times or more after
 *   the finish day — on one later day or on several — the day may move
 *   ONE day later, once — never back, never two days, never again after
 *   that, never with a line or a hold that appears with it (R13: first
 *   listed on the morning the move is first seen or later; a line listed
 *   before that morning does not count) (seed 992558); with fewer changes
 *   it never moves;
 * - I12 (round 5, S6.5) a one-day line is about a step that the To do of
 *   its water showed on its day.
 *
 * The worlds are invented: Spa 500 (b5, tanks 511–513) and Spa 600 (b6,
 * 611, 621), each on 14 Day CM, 14 Day CF, CQ or Trifecta (changed now and
 * then, and templates edited), the temporary tank 901 set up for quarantine
 * on any of them, Tank 121 in the Clean Room. Groups come in on random
 * days, some typed in late, some with no copper on their first day; each
 * day the To do is done with a few steps left out; groups move between the
 * two Spas, into and out of the temporary tank both ways, and to the Clean
 * Room. Each world is the same every run (its seed).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-invariants-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Todo;

$GLOBALS['fh_user_caps'][ \FisHotel\Misc\Sections\Clean_Room\Clean_Room::SETTINGS_CAPABILITY ] = array( 8 );

/** The template the Spas run (they run the default). */
function inv_template( $s, $bid ) {
	global $protocols;
	return 't:' . Protocol::template_for( $s->buildings[ $bid ], $protocols );
}

/** Ids of the lines of a read. */
function inv_ids( array $m ) {
	return array_map( 'strval', array_column( (array) $m['items'], 'id' ) );
}

/** The line of an id ('' none). */
function inv_line( array $m, $id ) {
	foreach ( (array) $m['items'] as $item ) {
		if ( (string) $item['id'] === (string) $id ) {
			return $item;
		}
	}
	return null;
}

/** The water a log row is in ('b5', 's3'). */
function inv_row_water( $s, array $row ) {
	$tank = (int) ( $row['tank_id'] ?? 0 );
	if ( $tank > 0 ) {
		$t = $s->tanks[ $tank ] ?? null;
		if ( null === $t ) {
			return '';
		}
		return Layout::is_slot( $t ) ? 's' . (int) ( $row['setup_id'] ?? 0 ) : 'b' . (int) $t['building_id'];
	}
	return 'b' . (int) ( $row['building_id'] ?? 0 );
}

/** A group's timeline as Missed reads it (events up to the day). */
function inv_timeline( $s, $stay_id, $day ) {
	global $settings;
	$stay = $s->stay( (int) $stay_id, $day, $settings );
	if ( ! $stay ) {
		return array();
	}
	$events = array();
	foreach ( $s->clock_events( array( (int) $stay_id ) ) as $e ) {
		if ( strcmp( Replay::event_day( $e, 'UTC' ), $day ) <= 0 ) {
			$events[] = $e;
		}
	}
	return Missed::timeline( $stay, $events, array_values( $s->tanks() ), 'UTC' );
}

/** Whether a group stands in quarantine water today (open, alive, a Spa tank or a quarantine slot). */
function inv_in_qt( $s, $stay_id, $day ) {
	global $settings;
	$stay = $s->stay( (int) $stay_id, $day, $settings );
	if ( ! $stay || 'in_qt' !== (string) ( $stay['status'] ?? '' ) || (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
		return false;
	}
	$tank = $s->tank( (int) $stay['tank_id'] );
	if ( ! $tank ) {
		return false;
	}
	if ( Layout::is_slot( $tank ) ) {
		return ! empty( $tank['setup'] ) && Temp_Tanks::KIND_QUARANTINE === Temp_Tanks::kind( $tank['setup']['kind'] ?? '' );
	}
	return 'spa' === (string) ( $tank['building']['area'] ?? '' );
}

/** Everything a write may change. */
function inv_hash( $s ) {
	return md5( serialize( array( $s->logs, $s->events, $s->stays, $s->setups, get_option( Missed::OPTION ) ) ) );
}

/** What no press of I6 may change: every walk, shift, hold, finish day and the steps (dose words) of today. */
function inv_facts( array $m ) {
	$out          = plan_facts( $m );
	$out['moves'] = $m['moves'];
	ksort( $out );
	return $out;
}

/** The answer an offer is pressed with. */
function inv_raw( array $item, array $offer ) {
	$raw = array(
		'verb' => $offer['verb'],
		'id'   => $item['id'],
		'sig'  => Missed::sig( $item ),
	);
	if ( null !== $offer['date'] ) {
		$raw['date'] = $offer['date']['value'];
	}
	if ( null !== $offer['amount'] ) {
		$raw['amount'] = empty( $offer['amount']['optional'] ) || mt_rand( 0, 1 ) ? '5' : '';
		$raw['unit']   = (string) $offer['amount']['unit'];
	}
	if ( ! empty( $offer['value'] ) ) {
		$raw['value'] = '2.4';
	}
	if ( ! empty( $offer['reason'] ) ) {
		$raw['reason'] = 'pump was down';
	}
	return $raw;
}

/** Missed::answer() at 3 PM of the day. */
function inv_press( $s, $day, array $raw ) {
	global $base, $settings, $protocols;
	$s->clock = $day . ' 15:00:00';
	return Missed::answer( $s, $raw, $base, $day, $settings, $protocols );
}

/** The ids the desk's To do and the phone's red box show. */
function inv_places( $s, $day ) {
	global $settings, $protocols;
	$room = $s->room( $day, $settings, $protocols );
	$desk = isset( $room['todo']['missed'] ) && is_array( $room['todo']['missed'] ) ? $room['todo']['missed'] : array( 'items' => array() );
	return array(
		'desk'  => inv_ids( $desk ),
		'phone' => array_map( 'strval', array_column( (array) ( Missed::screen( $desk, $day, $settings )['items'] ?? array() ), 'id' ) ),
		'room'  => $room,
	);
}

/** What a world did, day by day, when FH_INV_TRACE is set (by hand only). */
function inv_trace( $line ) {
	if ( getenv( 'FH_INV_TRACE' ) ) {
		echo '    · ' . $line . "\n";
	}
}

/** Record the schedules as a save does (round 4: the plan log; round 3 had a plan fence for the keys). */
function inv_note( $s, $day, array $keys ) {
	global $protocols;
	if ( method_exists( Missed::class, 'note_plans' ) ) {
		Missed::note_plans( $s, $day, $protocols );
	} else {
		Missed::mark_plan( $keys, $day );
	}
	// Every schedule each Spa building had, as the test made them (I1: the schedules a day's To do may be drawn on).
	foreach ( array( 5, 6 ) as $bid ) {
		$steps = Protocol::steps_for( $s->buildings[ $bid ], $protocols );
		$all   = (array) ( $GLOBALS['inv_day_scheds'][ 'b' . $bid ] ?? array() );
		$last  = $all ? $all[ count( $all ) - 1 ] : null;
		if ( null === $last || $last[1] !== $steps ) {
			$GLOBALS['inv_day_scheds'][ 'b' . $bid ][] = array( (string) $day, $steps );
		}
	}
}

/**
 * I1's model of ROUND-5 S6.5 for a run (from the brief, not the code): a dose is red only when a To do of its days
 * could show it. A day a Spa building's schedule changed on (inv_note()'s record): the To do may have been drawn on
 * the schedule the day began with or on any it had before its last one — every one of those must have the run.
 * A day with no change: yes.
 */
function inv_run_shown( $w, $med, $from, $to, $start = '' ) {
	$all = (array) ( $GLOBALS['inv_day_scheds'][ (string) $w ] ?? array() );
	for ( $day = (string) $from; strcmp( $day, (string) $to ) <= 0; $day = Replay::add_days( $day, 1 ) ) {
		$cands = array();
		$began = null;
		foreach ( $all as $entry ) {
			if ( strcmp( $entry[0], $day ) < 0 ) {
				$began = $entry[1];
			} elseif ( $entry[0] === $day ) {
				$cands[] = $entry[1];
			}
		}
		if ( ! $cands ) {
			return true;
		}
		array_pop( $cands ); // The schedule the day ended on: the stints'.
		if ( null !== $began ) {
			$cands[] = $began;
		}
		$ok = true;
		$dn = Replay::is_date( $start ) ? (int) Replay::day_number( (string) $start, $day ) : 0;
		foreach ( $cands as $steps ) {
			$asked = inv_has_run( array( $w => array( array( '0000-00-00', $steps ) ) ), $w, $day, $med );
			foreach ( $asked || $dn < 1 ? array() : (array) $steps as $step ) {
				// A schedule without the run (switched off in Settings) still lists its own dose days.
				$asked = $asked || ( 'dose' === (string) ( $step['kind'] ?? '' ) && $med === Protocol::medication_key( (string) $step['label'] ) && ! Todo::combo( (string) $step['label'] ) && Protocol::is_due( $step, $dn ) );
			}
			$ok = $ok && $asked;
		}
		if ( $ok ) {
			return true;
		}
	}
	return false;
}

/** Building $bid runs $tpl ('' = the default, 14 Day CM) from $day on: changed in Settings at 3 PM (or $time). */
function inv_sched( $s, $bid, $tpl, $day, $time = '15:00:00' ) {
	$s->clock = $day . ' ' . $time;
	inv_note( $s, $day, array() ); // The page the owner saved from had read the schedules as they were.
	$s->buildings[ $bid ]['schedule'] = $tpl;
	inv_note( $s, $day, array( 'b' . $bid ) );
}

/**
 * I11: one change of the schedule of buildings $bids on $day (a building to another template, a template it runs edited
 * or put back, a medication's numbers set to other numbers, or the finish tick). Changes are counted, not days: a change
 * and back the same day is two. The I6 press (inv_change_back()) and a Save that sets the same numbers are not counted.
 */
function inv_mark_change( $day, array $bids ) {
	foreach ( $bids as $bid ) {
		$GLOBALS['inv_chg'][ (int) $bid ][] = $day;
	}
}

/** The Spa buildings that run template $name now. */
function inv_runs_template( $s, $name ) {
	global $protocols;
	$out = array();
	foreach ( array( 5, 6 ) as $bid ) {
		if ( Protocol::template_for( $s->buildings[ $bid ], $protocols ) === $name ) {
			$out[] = $bid;
		}
	}
	return $out;
}

/**
 * I11 (ROUND-6E R7 amended): a finished group's day first seen moved on morning $on, to $to, is accepted only when it is
 * ONE day later and its building's schedule was changed two times or more after its finish day, before that morning's
 * read (the changes made so far: that morning's own To do is read before the day's other changes); quiet = no line
 * first listed that morning names it and no hold appears that morning (R13: a line listed before it, or a hold already
 * there the morning before, is no fault of the move). Else (a move back, two days, a line or a hold with it, fewer changes) it is a break.
 * Returns the record kept for the later mornings ('ok' true: it must stay $to; false: it must show its finish day).
 */
function inv_judge_move( $seed, $stay, $on, $to, $bid, $fin, $quiet ) {
	$changes = 0;
	foreach ( (array) ( $GLOBALS['inv_chg'][ $bid ] ?? array() ) as $cd ) {
		$changes += strcmp( (string) $cd, $fin ) > 0 ? 1 : 0;
	}
	$mv = array( 'to' => $to, 'on' => $on, 'bid' => $bid, 'ok' => false );
	if ( $quiet && $to === Replay::add_days( $fin, 1 ) && in_array( $bid, array( 5, 6 ), true ) && $changes >= 2 ) {
		$mv['ok']                            = true;
		$GLOBALS['INV_R7'][ $seed ][ $stay ] = true;
		inv_trace( "$on group $stay: finish $fin → $to, the schedule changed $changes times after it (accepted once)" );
		return $mv;
	}
	inv_break( 'I11', "seed $seed $on: finished group $stay shows $to, it finished on $fin (its schedule changed $changes time" . ( 1 === $changes ? '' : 's' ) . ' after it' . ( $quiet ? '' : '; with a new line or a hold' ) . ')' );
	return $mv; // Refused: never accepted later (a change after the move is no reason for it).
}

/** The Clean Room day every screen shows for a group (Line_Dates_Shop::plan_for() with the room's shift). */
function inv_finish( $s, array $m, $g, $day ) {
	global $settings, $protocols;
	$stay = $s->stay( (int) $g, $day, $settings );
	if ( ! $stay ) {
		return '';
	}
	$ctx          = \FisHotel\Misc\Sections\Clean_Room\Line_Dates_Shop::plan_ctx( $protocols, $s->tanks(), $s->buildings() );
	$ctx['shift'] = (array) $m['shift'];
	return (string) \FisHotel\Misc\Sections\Clean_Room\Line_Dates_Shop::plan_for( $ctx, $stay, (int) $stay['tank_id'] );
}

/** The steps a group's To do asks today besides feeding (labels), on its own day number from $start. */
function inv_asks( array $m, $g, $start, $day ) {
	$out = array();
	foreach ( Protocol::due( (array) ( $m['todo_steps'][ $g ] ?? array() ), (int) Replay::day_number( $start, $day ) ) as $step ) {
		if ( 'feed' !== (string) $step['kind'] ) {
			$out[] = (string) $step['label'];
		}
	}
	return $out;
}

/** The lines that name a group: "id" each. */
function inv_named( array $m, $g ) {
	$out = array();
	foreach ( $m['items'] as $item ) {
		if ( in_array( (int) $g, array_map( 'intval', (array) $item['groups'] ), true ) ) {
			$out[] = (string) $item['id'];
		}
	}
	return $out;
}

/** The temporary tank 901 set up for quarantine on $tpl from $day. */
function inv_tank( $s, $tpl, $day ) {
	global $settings;
	$s->clock = $day . ' 07:30:00';
	Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => $day, 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => $tpl, 'start_date' => $day ) );
	return $s->tank_by_number( 901 );
}

/** A row in the temporary tank 901. */
function inv_tank_log( $s, $day, $kind, $note, $value ) {
	$s->log_tank( tank_id( $s, 901 ), array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $day ) ) );
}


/** The template a building's schedule is saved with nothing changed (Settings → Schedules, Save). */
function inv_save_unchanged( $s, $day ) {
	global $protocols;
	$s->clock = $day . ' 15:00:00';
	$name     = Protocol::template_for( $s->buildings[5], $protocols );
	if ( ! method_exists( Missed::class, 'note_plans' ) ) {
		Missed::mark_plan( array( 't:' . $name ), $day );
		return;
	}
	inv_note( $s, $day, array() );
	$r         = \FisHotel\Misc\Sections\Clean_Room\Settings::apply_protocol_op( $protocols, 'save', array( 'template' => $name, 'steps' => $protocols['templates'][ $name ] ) );
	$protocols = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $r['protocols'] );
	inv_note( $s, $day, array() );
}

/** A building's schedule changed to another and back (a page read in between when $read). */
function inv_change_back( $s, $bid, $day, $read = false ) {
	$s->clock = $day . ' 15:00:00';
	if ( ! method_exists( Missed::class, 'note_plans' ) ) {
		Missed::mark_plan( array( 'b' . $bid ), $day );
		return;
	}
	$was = (string) $s->buildings[ $bid ]['schedule'];
	inv_sched( $s, $bid, 'CQ' === $was ? 'Trifecta' : 'CQ', $day );
	if ( $read ) {
		m( $s, $day );
	}
	inv_sched( $s, $bid, $was, $day );
}

/* ================================================================== */
/*  Invariant breaks: counted, the first few shown                     */
/* ================================================================== */
$INV = array();
function inv_break( $kind, $detail ) {
	global $INV;
	if ( ! isset( $INV[ $kind ] ) ) {
		$INV[ $kind ] = array();
	}
	if ( count( $INV[ $kind ] ) < 4 ) {
		$INV[ $kind ][] = $detail;
	} else {
		$INV[ $kind ][4] = ( $INV[ $kind ][4] ?? 0 ) + 1;
	}
	$GLOBALS['INV_N'][ $kind ] = ( $GLOBALS['INV_N'][ $kind ] ?? 0 ) + 1;
}

/* ================================================================== */
/*  Part A — the seven faults of round 2, worked by hand               */
/* ================================================================== */
// Spa 500 (b5) and Spa 600 (b6) run 14 Day CM. A group checked in on 12-01-26 is day 1, so day N = 12-N-26:
// copper to 2.0 day 1, to 2.4 day 2, copper test days 2–15, Metronidazole days 2, 4 … 12 (5 in a run, every other
// day, 3 apart still holds), the fluke treatment days 8 and 14, the bath and move day 16. Installed 11-01-26.

echo "A1. A template saved with nothing changed never heals a broken run (FUZZ-2 TS)\n";
// Metro 12-02 and 12-04 given, 12-06 not: 12-04 + 3 = 12-07 was the last day it held, so on 12-08 the run is broken.
// The next dose (12-08 at the earliest) starts a new run: 08, 10, 12, 14, 16 against the planned 5th on 12-10 → the
// finish moves 6 days (bath 12-16 → 12-22). Saving the template on 12-08 changes none of that.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$before = m( $s, d( 8 ) );
inv_save_unchanged( $s, d( 8 ) );
$after = m( $s, d( 8 ) );
check( 'on 12-08: broken, shift 6, one red line', 'broken' === walk( $before, 'b5', 'metro', $g )['state'] && 6 === $before['shift'][ $g ] && 1 === $before['count'], json_encode( texts( $before ) ) );
check_same( '…the template saved unchanged: walk, shift, finish and words the same', inv_facts( $before ), inv_facts( $after ) );
check_same( '…and the red line stays', inv_ids( $before ), inv_ids( $after ) );

echo "A2. The same Save never ends a hold (FUZZ-2 HS, HS2)\n";
// No copper on 12-01, its QT start: held from 12-02, one line, every day, until answered.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
inv_save_unchanged( $s, d( 8 ) );
$m8 = m( $s, d( 8 ) );
$m9 = m( $s, d( 9 ) );
check( 'held on 12-08 after the Save and on 12-09, one line each day', array( $g ) === $m8['held'] && array( $g ) === $m9['held'] && 1 === $m8['count'] && 1 === $m9['count'], json_encode( array( $m8['held'], $m9['held'], texts( $m9 ) ) ) );
// Held in 611 (its QT start day there), moved to 621 (the same building) on 12-03; Building 600's schedule changed
// and changed back on 12-09: still held on 12-10, one line, nothing listed for the days it was held.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 621, d( 3 ) );
inv_change_back( $s, 6, d( 9 ) );
$m = m( $s, d( 10 ) );
check( 'Building 600\'s schedule changed and back on 12-09: still held on 12-10, one line', array( $g ) === $m['held'] && 1 === $m['count'], json_encode( texts( $m ) ) );
// (Round 6: moved to 511 — another Spa building — on 12-03 instead, it is not judged: never held, listed "moved",
// read as on 0.46.38 — on 12-04 and on 12-10 after the same change and back.)
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 3 ) );
inv_change_back( $s, 6, d( 9 ) );
check_same( '…moved to Building 500 on 12-03 instead: not judged, listed, as 0.46.38 on 12-04 and 12-10', '', apart_on( $s, $g, array( d( 4 ), d( 10 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-03-26' ) );

echo "A3. One group's \"Not done\" never hides another group's break in the same water (REVIEW-2 p9, FUZZ-2 G2)\n";
// Group A (611, day 1 = 12-01) never gets Metronidazole: dose 1 due 12-02, holds to 12-03, broken 12-04 — answered
// "Not done" on 12-04. On 12-05 A moves into 511 and group B's QT starts in 512 (its day 1, copper in; neither came
// into a running quarantine, ROUND-5 B1): B's dose 1 is due 12-06 (its day 2), the last day it holds is 12-07 (red),
// and on 12-08 B's run is broken. Both must be listed, for B.
$s = fresh();
$a = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 4 ), array(), false );
$it = null;
foreach ( m( $s, d( 4 ) )['items'] as $i ) {
	$it = 'run' === $i['kind'] && 'metro' === $i['med'] ? $i : $it;
}
$r = null !== $it ? answer( $s, d( 4 ), $it, 'skip', array( 'reason' => 'out of stock' ) ) : array();
check( 'A\'s broken Metronidazole line answered "Not done" on 12-04', isset( $r['message'] ), json_encode( $r ) );
$s->clock = d( 5 ) . ' 08:00:00';
move( $s, $a, 611, 511, d( 5 ) );
$b        = group( $s, 512, 'Test Blenny', 2, d( 5 ) );
cu_dose( $s, 5, d( 5 ) );
perfect( $s, 5, d( 1 ), d( 5 ), d( 7 ), array(), false );
cu_dose( $s, 5, d( 6 ) );
$runs = static function ( array $m, $state ) use ( $b ) {
	$out = array();
	foreach ( $m['items'] as $i ) {
		if ( 'run' === $i['kind'] && 'metro' === $i['med'] && $state === $i['state'] && in_array( $b, $i['groups'], true ) ) {
			$out[] = $i;
		}
	}
	return $out;
};
check( '12-07: one red line for B\'s dose 1 (due 12-06, last day 12-07)', 1 === count( $runs( m( $s, d( 7 ) ), 'last_day' ) ), json_encode( texts( m( $s, d( 7 ) ) ) ) );
check( '12-08: one broken line for B (A\'s answer stays A\'s)', 1 === count( $runs( m( $s, d( 8 ) ), 'broken' ) ), json_encode( texts( m( $s, d( 8 ) ) ) ) );

echo "A4. Two groups held from one day, one moved to the other Spa (round 6: that one is not judged) (REVIEW-2 p7, FUZZ-2 H2)\n";
// 611 and 621 (both Spa 600) start 12-01 with no copper; 621's group moves to 511 on 12-03. Round 6: Test Blenny moved
// between Spa buildings — not judged: never held, listed, as 0.46.38. On 12-04 one copper-start line, Test Goby's,
// with an id of its own, answerable.
$s  = fresh();
$g1 = group( $s, 611, 'Test Goby', 3, d( 1 ) );
$g2 = group( $s, 621, 'Test Blenny', 3, d( 1 ) );
move( $s, $g2, 621, 511, d( 3 ) );
$m   = m( $s, d( 4 ) );
$ids = inv_ids( $m );
check( 'one copper-start line, Goby\'s', array( 'b6|copper start|' . d( 1 ) . '|' . $g1 ) === $ids && array( $g1 ) === $m['held'], json_encode( $ids ) );
check_same( '…Blenny not judged, listed, as 0.46.38', '', apart_on( $s, $g2, array( d( 4 ) ), 'Test Blenny · moved from Building 600 to Building 500 on 12-03-26' ) );
$r = answer( $s, d( 4 ), inv_line( m( $s, d( 4 ) ), $ids[0] ), 'qt_today' );
check( '…"QT starts today" accepted on it', isset( $r['message'] ), json_encode( $r ) );

echo "A5. \"The water already had copper\" keeps counting after the group moves again (REVIEW-2 p2 H1)\n";
// The group came into 611 and was moved to 621 (the same building) on 12-01 (its QT start): no copper that day, a
// reading of 2.40 in Spa 600 on 11-30. Held on 12-02; answered "the water already had copper" on 12-02; moved back to
// 611 on 12-03: not held on 12-03 or 12-04. (Round 6: moved to 511 — another Spa building — on its QT start day, it
// stood in two waters that day: not judged, never held, listed, as 0.46.38.)
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 621, d( 1 ) );
cu_read( $s, 6, d( 0 ), 2.4 );
$it = item_of( m( $s, d( 2 ) ), 'copper_start' );
$r  = null !== $it ? answer( $s, d( 2 ), $it, 'hadcu' ) : array();
check( 'answered on 12-02', isset( $r['message'] ), json_encode( $r ) );
move( $s, $g, 621, 611, d( 3 ) );
check( 'moved back to 611 on 12-03: not held on 12-03 nor 12-04', array() === m( $s, d( 3 ) )['held'] && array() === m( $s, d( 4 ) )['held'], json_encode( texts( m( $s, d( 4 ) ) ) ) );
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 1 ) );
cu_read( $s, 5, d( 0 ), 2.4 );
check_same( '…moved to Building 500 on its QT start day instead: not judged, listed, as 0.46.38 on 12-02 … 12-04', '', apart_on( $s, $g, array( d( 2 ), d( 3 ), d( 4 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-01-26' ) );

echo "A6. A missed one-day step stays listed when the group moves to another tank (REVIEW-2 p1 M1; round 6: of the same building)\n";
// In 611 from 12-01, everything done but the copper reading of 12-05. Moved to 621 on 12-06 morning, everything done
// there. The 12-05 reading is listed on 12-06, 12-07 and 12-08, until answered. (Round 6: moved to 511 — another Spa
// building — instead, the line goes with the group's checking: it names only that group (ROUND-6 D5); the group is
// listed "moved", as 0.46.38.)
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 5 ), array( 'cu@' . d( 5 ) ) );
move( $s, $g, 611, 621, d( 6 ) );
perfect( $s, 6, d( 1 ), d( 6 ), d( 7 ) );
$seen = array();
foreach ( array( 6, 7, 8 ) as $n ) {
	$seen[] = implode( ',', inv_ids( m( $s, d( $n ) ) ) );
}
check( 'the 12-05 reading listed on 12-06, 12-07, 12-08 (same id each day)', 1 === count( array_unique( $seen ) ) && 'b6|copper test|' . d( 5 ) === $seen[0], json_encode( $seen ) );
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 5 ), array( 'cu@' . d( 5 ) ) );
move( $s, $g, 611, 511, d( 6 ) );
perfect( $s, 5, d( 1 ), d( 6 ), d( 7 ) );
check_same( '…moved to Building 500 on 12-06 instead: no line, listed, as 0.46.38 on 12-06 … 12-08', '', apart_on( $s, $g, array( d( 6 ), d( 7 ), d( 8 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-06-26' ) );

echo "A7. \"Copper went in on this day\" writes in the water the group stood in that day (REVIEW-2 p5, FUZZ-2 QO)\n";
// Held: QT start 12-01 in 511 (Spa 500) with no copper. On 12-05 the answer "copper went in on 12-04", 5 ml: the
// group stood in Spa 500 on 12-04, so the dose is written in Spa 500 on 12-04, the QT start is 12-04, and the group
// is not held on 12-05 or 12-06. (Round 6: a group held in 611 and moved to 511 on 12-03 is not judged — never held,
// so nothing is asked of it.)
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$it = item_of( m( $s, d( 5 ) ), 'copper_start' );
$n0 = count( $s->logs );
$r  = null !== $it ? answer( $s, d( 5 ), $it, 'qt_on', array( 'date' => d( 4 ), 'amount' => '5', 'unit' => 'ml' ) ) : array();
$new = array_slice( array_values( $s->logs ), $n0 );
$cu  = array_values( array_filter( $new, static function ( $row ) { return 'dose' === $row['kind']; } ) );
check( 'accepted; the copper dose is written in Spa 500 on 12-04', isset( $r['message'] ) && 1 === count( $cu ) && 5 === (int) $cu[0]['building_id'] && 0 === strpos( (string) $cu[0]['logged_at'], d( 4 ) ), json_encode( array( $r, $cu ) ) );
check( '…QT start 12-04; not held on 12-05 nor 12-06', d( 4 ) === $s->stay( $g, d( 5 ), $settings )['qt_start_date'] && array() === m( $s, d( 5 ) )['held'] && array() === m( $s, d( 6 ) )['held'] );
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 3 ) );
check_same( '…held in 611, moved to 511 on 12-03: not judged, listed, as 0.46.38 on 12-05', '', apart_on( $s, $g, array( d( 5 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-03-26' ) );

/* ================================================================== */
/*  Part A2 — round 3's checks: a fact is judged in the water and on    */
/*  the plan of the day it is about, never of the water it is in now    */
/* ================================================================== */

/** Everything the To do asks on a day, done (the shop's work with nothing left out). */
function inv_all( $s, $day ) {
	global $settings, $protocols;
	$s->clock = $day . ' 15:00:00';
	inv_work( $s, $day, $s->room( $day, $settings, $protocols ), 1.0, 1.0 );
}

/**
 * Every walk's counted doses of the run it is in: "water|med|group" => [ "date how run", … ] (the doses of a run
 * broken before are read by nothing: the run is numbered on from them).
 */
function inv_counted( array $m ) {
	$out = array();
	foreach ( (array) ( $m['waters'] ?? array() ) as $w => $water ) {
		foreach ( (array) ( $water['courses'] ?? array() ) as $med => $course ) {
			foreach ( (array) ( $course['per_group'] ?? array() ) as $g => $walk ) {
				$run = (int) ( $walk['run_no'] ?? 0 );
				foreach ( (array) ( $walk['counted'] ?? array() ) as $c ) {
					if ( (int) ( $c['run'] ?? 0 ) === $run ) {
						$out[ "$w|$med|$g" ][] = $c['date'] . ' ' . $c['how'] . ' ' . $run;
					}
				}
			}
		}
	}
	ksort( $out );
	return $out;
}

/** The run lines of a medication that cover a group: "subject|due" each. */
function inv_runs( array $m, $stay, $med ) {
	$out = array();
	foreach ( $m['items'] as $item ) {
		if ( 'run' === $item['kind'] && $med === $item['med'] && in_array( (int) $stay, array_map( 'intval', $item['groups'] ), true ) ) {
			$out[] = $item['subject'] . '|' . $item['due'];
		}
	}
	return $out;
}

/** Building 600's schedule (a template name; '' = the default 14 Day CM), set before anything happened. */
function inv_b6( $s, $template ) {
	$s->buildings[6]['schedule'] = $template;
	if ( ! method_exists( Missed::class, 'note_plans' ) ) {
		Missed::mark_plan( array( 'b6' ), '2026-11-02' ); // Round 3: a fence before anything happened.
	}
}

echo "A8. A hold moved about between the Spas (REVIEW-3 MUST-1, READY-3 W9; round 6: such a group is not judged)\n";
// Building 600 on Trifecta (it starts without copper). The group came into 611 and was moved to 511 on 12-01 (its QT
// start), no copper anywhere; to 621 on 12-03, to 512 on 12-05. Round 3 held it, one line each day, wherever it
// stood. Round 6: it stood in two Spa buildings from its QT start — not judged: never held, no line, listed "moved
// from Building 600 to Building 500 on 12-01-26", its card and To do as 0.46.38, 12-02 … 12-05.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 1 ) );
$seen = array( apart_on( $s, $g, array( d( 2 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-01-26' ) );
move( $s, $g, 511, 621, d( 3 ) );
$seen[] = apart_on( $s, $g, array( d( 3 ), d( 4 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-01-26' );
move( $s, $g, 621, 512, d( 5 ) );
$seen[] = apart_on( $s, $g, array( d( 5 ) ), 'Test Goby · moved from Building 600 to Building 500 on 12-01-26' );
check_same( 'moved about from its QT start: not judged, listed, as 0.46.38 on 12-02, 12-03, 12-04, 12-05', array( '', '', '' ), $seen );
// The reverse: into 511 and moved to 611 the same day, to 512 on 12-03.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 511, 611, d( 1 ) );
$seen = array( apart_on( $s, $g, array( d( 2 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-01-26' ) );
move( $s, $g, 611, 512, d( 3 ) );
$seen[] = apart_on( $s, $g, array( d( 3 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-01-26' );
check_same( 'into 500 and on to Trifecta 600 on its QT start: not judged, listed, as 0.46.38 on 12-02 and 12-03', array( '', '' ), $seen );
// One water: held in 611 on Trifecta's neighbour schedule… a group that stays in Building 500 with no copper on its QT
// start is held every day, one line, however it moves between 511 and 512.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$seen = array( m( $s, d( 2 ) ) );
move( $s, $g, 511, 512, d( 3 ) );
$seen[] = m( $s, d( 3 ) );
move( $s, $g, 512, 513, d( 4 ) );
$seen[] = m( $s, d( 4 ) );
$ok     = true;
foreach ( $seen as $m ) {
	$ok = $ok && array( $g ) === $m['held'] && 1 === $m['count'];
}
check( 'held in Building 500, moved 511 → 512 → 513: held 12-02, 12-03, 12-04, one line each day', $ok, json_encode( array_map( static function ( $m ) { return array( $m['held'], texts( $m ) ); }, $seen ) ) );

echo "A9. A run's red line when the group moves to the other Spa (REVIEW-3 MUST-2, FUZZ-3 R3W, READY-3 W8; round 6: the line goes with it)\n";
// Building 600 on 14 Day CF or CQ (no Metronidazole run). In 511 from 12-01, everything done but Metronidazole on 12-06
// and 12-08: on 12-10 the run is broken (due 12-06), one line. Round 3 kept the line after a move to 611. Round 6: a
// group moved from one Spa building to another is not judged (ROUND-6 D5: a line that names only it goes); from the
// move on (12-10) no line names it, no shift, listed "moved from Building 500 to Building 600 on 12-10-26", its bath day
// and To do as 0.46.38 — 12-10, 12-11, 12-14.
foreach ( array( '14 Day CF', 'CQ' ) as $tpl ) {
	$s = fresh();
	inv_b6( $s, $tpl );
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
	$before = m( $s, d( 10 ) );
	move( $s, $g, 511, 611, d( 10 ) );
	check( "Building 600 on $tpl: the broken Metronidazole line of 12-06 listed on 12-10 before the move, shift 8", array( 'broken:metro|' . d( 6 ) ) === inv_runs( $before, $g, 'metro' ) && 8 === (int) ( $before['shift'][ $g ] ?? 0 ), json_encode( texts( $before ) ) );
	check_same( '…moved to 611 on 12-10: not judged, listed, as 0.46.38 on 12-10, 12-11, 12-14', '', apart_on( $s, $g, array( d( 10 ), d( 11 ), d( 14 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-10-26' ) );
}
// The last day: Metronidazole of 12-08 missed, red on 12-09 (the last day it holds), moved to 611 on 12-09: not judged
// from 12-09 on.
$s = fresh();
inv_b6( $s, '14 Day CF' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ), array( 'metro@' . d( 8 ) ) );
$m9 = m( $s, d( 9 ) );
move( $s, $g, 511, 611, d( 9 ) );
check( 'the dose of 12-08: red on 12-09 before the move', array( 'course:metro|' . d( 8 ) ) === inv_runs( $m9, $g, 'metro' ), json_encode( texts( $m9 ) ) );
check_same( '…moved to 611 on 12-09: not judged, listed, as 0.46.38 on 12-09 and 12-10', '', apart_on( $s, $g, array( d( 9 ), d( 10 ) ), 'Test Goby · moved from Building 500 to Building 600 on 12-09-26' ) );
// Within one building the line stays: Metronidazole of 12-06 and 12-08 missed, moved 511 → 512 on 12-10: the broken
// line of 12-06 listed on 12-10 before and after the move (shift 8 both), 12-11 and 12-14 (the shift as without
// the move: the run still waits in Building 500); answered "Not done", it goes.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$before = m( $s, d( 10 ) );
move( $s, $g, 511, 512, d( 10 ) );
$after = array( m( $s, d( 10 ) ), m( $s, d( 11 ) ), m( $s, d( 14 ) ) );
$twin  = fresh();
group( $twin, 511, 'Test Goby', 3, d( 1 ) );
perfect( $twin, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$want = array( 'broken:metro|' . d( 6 ) );
$ok   = $want === inv_runs( $before, $g, 'metro' ) && 8 === (int) ( $after[0]['shift'][ $g ] ?? 0 );
foreach ( $after as $at => $m ) {
	$ok = $ok && $want === inv_runs( $m, $g, 'metro' ) && ( $m['shift'][ $g ] ?? null ) === ( m( $twin, d( array( 10, 11, 14 )[ $at ] ) )['shift'][ $g ] ?? null );
}
m( $s, d( 14 ) ); // (The twin's reads wrote its own plan log: this world reads again before it goes on.)
check( 'moved 511 → 512: the broken line of 12-06 listed on 12-10 before and after the move (shift 8), 12-11 and 12-14, the shift as without the move', $ok, json_encode( array_map( static function ( $m ) { return array( $m['shift'], texts( $m ) ); }, $after ) ) );
$it = null;
foreach ( $after[1]['items'] as $i ) {
	$it = 'run' === $i['kind'] && 'metro' === $i['med'] ? $i : $it;
}
$r = null !== $it ? answer( $s, d( 11 ), $it, 'skip', array( 'reason' => 'out of stock' ) ) : array();
check( '…answered "Not done" on 12-11: gone on 12-12', isset( $r['message'] ) && array() === inv_runs( m( $s, d( 12 ) ), $g, 'metro' ), json_encode( array( $r, texts( m( $s, d( 12 ) ) ) ) ) );
// A run that was on time when the group moved is never red for a dose the new water's To do never asked.
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 5 ) );
move( $s, $g, 511, 611, d( 5 ) );
check( 'on time when moved to CQ 600 on 12-05: no Metronidazole line on 12-09 or 12-15', array() === inv_runs( m( $s, d( 9 ) ), $g, 'metro' ) && array() === inv_runs( m( $s, d( 15 ) ), $g, 'metro' ), json_encode( texts( m( $s, d( 15 ) ) ) ) );

echo "A10. A copper test missed in the temporary tank (round 5: not checked — the tank and its groups as 0.46.38)\n";
// TEMP 1 · 901 on 14 Day CM from 12-01. Test Goby in it on 12-01, moved to 611 on 12-02; Test Blenny comes from 511
// into the tank on 12-20; the tank's tests of 12-20 and 12-21 are not logged; moved out to 621 on 12-22. Round 4
// listed the two tests; round 5 judges neither group (both stood in the tank): no line names them, ever.
$s        = fresh();
$s->clock = d( 1 ) . ' 07:30:00';
Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
$t = $s->tank_by_number( 901 );
$a = group( $s, 901, 'Test Goby', 3, d( 1 ) );
$s->log_tank( $t['id'], array( 'kind' => 'dose', 'value' => 30, 'note' => Protocol::dose_text( 'copper', 30, 'ml' ), 'logged_at' => Store::site_noon_utc( d( 1 ) ) ) );
move( $s, $a, 901, 611, d( 2 ) );
perfect( $s, 6, d( 1 ), d( 1 ), d( 23 ) );
$b = group( $s, 511, 'Test Blenny', 2, d( 10 ) );
perfect( $s, 5, d( 10 ), d( 10 ), d( 23 ) );
move( $s, $b, 511, 901, d( 20 ) );
$named = array( inv_named( m( $s, d( 22 ) ), $a ), inv_named( m( $s, d( 22 ) ), $b ) );
move( $s, $b, 901, 621, d( 22 ) );
$named[] = inv_named( m( $s, d( 23 ) ), $b );
check( 'no line names either group, in the tank or after; both on the Not checked list while their quarantine runs', array( array(), array(), array() ) === $named && array( $b ) === array_map( 'intval', array_column( m( $s, d( 23 ) )['not_checked'], 'id' ) ), json_encode( array( $named, m( $s, d( 23 ) )['not_checked'] ) ) );

echo "A11. Missed one-day steps of a water stay listed after a move within its building, on its shift (FUZZ-3 R3V)\n";
// No Metronidazole or fluke treatment ever in 511: the runs wait, the finish moves, the copper tests run on past
// day 15. The tests of 12-16 and 12-17 not logged; moved to 512 on 12-18: on 12-19 the four lines are still listed, the
// shift the same. (Round 6: moved to 611 — Building 600 — instead, the group is not judged from 12-18: no line names
// it, listed "moved", as 0.46.38.)
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array(), false ); // The finish moved: the tests of 12-16 and 12-17 are asked too.
$m18 = m( $s, d( 18 ) );
move( $s, $g, 511, 512, d( 18 ) );
$m19 = m( $s, d( 19 ) );
check( '12-18 before the move: four lines; 12-19 after it: the same four still listed', 4 === $m18['count'] && array() === array_diff( inv_ids( $m18 ), inv_ids( $m19 ) ), json_encode( array( texts( $m18 ), texts( $m19 ) ) ) );
$twin = fresh();
group( $twin, 511, 'Test Goby', 3, d( 1 ) );
perfect( $twin, 5, d( 1 ), d( 1 ), d( 15 ), array(), false );
check( '…and the shift is the one without the move', (int) m( $twin, d( 19 ) )['shift'][ $g ] === (int) ( $m19['shift'][ $g ] ?? -1 ), json_encode( array( $m18['shift'], $m19['shift'] ) ) );
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array(), false );
move( $s, $g, 511, 611, d( 18 ) );
check_same( '…moved to 611 (CQ) on 12-18 instead: not judged, as 0.46.38 on 12-19 (its planned days over: not listed)', '', apart_on( $s, $g, array( d( 19 ) ), null ) );

echo "A12. Done is done: a group that finished in CQ water is judged for nothing more when it moves (FUZZ-3 R3X)\n";
// The whole QT in 611 on CQ (no runs), everything done; its bath day (12-16) passes; moved to 511 (14 Day CM) on
// 12-18, back to 611 on 12-20: nothing listed on 12-19, 12-20, 12-21, and its finish stays.
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 17; $n++ ) {
	inv_all( $s, d( $n ) );
}
$m17 = m( $s, d( 17 ) );
move( $s, $g, 611, 511, d( 18 ) );
inv_all( $s, d( 18 ) );
$m19 = m( $s, d( 19 ) );
inv_all( $s, d( 19 ) );
$m20 = m( $s, d( 20 ) );
move( $s, $g, 511, 611, d( 20 ) );
$m21 = m( $s, d( 21 ) );
check( 'nothing listed on 12-17, 12-19, 12-20, 12-21', 0 === $m17['count'] + $m19['count'] + $m20['count'] + $m21['count'], json_encode( array( texts( $m19 ), texts( $m20 ), texts( $m21 ) ) ) );
check( '…and the shift stays 0 in Building 500', 0 === (int) ( $m19['shift'][ $g ] ?? 0 ) && 0 === (int) ( $m20['shift'][ $g ] ?? 0 ), json_encode( array( $m19['shift'], $m20['shift'] ) ) );

echo "A13. The steps of the bath and move day itself are judged (FUZZ-3 R3Y)\n";
// 14 Day CF in 611 (no runs), everything done to 12-14; on 12-15 the To do asks the copper test (and the move); not
// logged: listed on 12-16 and 12-17.
$s = fresh();
inv_b6( $s, '14 Day CF' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 14; $n++ ) {
	inv_all( $s, d( $n ) );
}
$want = 'b6|copper test|' . d( 15 );
check( 'the copper test of 12-15 listed on 12-16 and 12-17', in_array( $want, inv_ids( m( $s, d( 16 ) ) ), true ) && in_array( $want, inv_ids( m( $s, d( 17 ) ) ), true ), json_encode( array( texts( m( $s, d( 16 ) ) ), texts( m( $s, d( 17 ) ) ) ) ) );

echo "A14. A held group in water dosed for others stays held past its bath day, a Save pressed or not (FUZZ-3 R3Z, decided)\n";
// 512's group came in with 511's on 12-01, no copper on its QT start: held. Building 500 is dosed for 511's group on
// every day of the plan (those doses would count for it too). On 12-20 the template is saved unchanged: still held on
// 12-20 and 12-21, one line. (A schedule that really changed after a group finished is read against the new plan,
// as ROUND-3 T2.4 says: the plan fences are never read by the copper-start check, T2.6.)
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$g = group( $s, 512, 'Test Blenny', 2, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 2 ), d( 19 ), array(), true );
$before = m( $s, d( 20 ) );
inv_save_unchanged( $s, d( 20 ) );
$after = array( m( $s, d( 20 ) ), m( $s, d( 21 ) ) );
check( 'held on 12-20 before and after the Save, and on 12-21', in_array( $g, $before['held'], true ) && in_array( $g, $after[0]['held'], true ) && in_array( $g, $after[1]['held'], true ), json_encode( array( $before['held'], $after[0]['held'], $after[1]['held'] ) ) );
check_same( '…the Save changes no walk, shift or hold', inv_facts( $before ), inv_facts( $after[0] ) );

echo "A15. Done is done on a schedule with no move step: Trifecta ends on its last step's day (FUZZ-3 R3X family)\n";
// The whole of Trifecta in 611 (its last step on day 15, 12-15), everything done; moved to 511 (14 Day CM) on 12-18:
// nothing listed on 12-19 or 12-22, and its To do there asks no Metronidazole or fluke treatment.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 17; $n++ ) {
	inv_all( $s, d( $n ) );
}
move( $s, $g, 611, 511, d( 18 ) );
$m19 = m( $s, d( 19 ) );
$m22 = m( $s, d( 22 ) );
check( 'nothing listed on 12-19 nor 12-22; no run dose asked', 0 === $m19['count'] + $m22['count'] && null === line_of( $m19, $g, 'metro' ) && null === line_of( $m22, $g, $fk ), json_encode( array( texts( $m19 ), texts( $m22 ), $m22['todo_steps'][ $g ] ?? null ) ) );

/* ================================================================== */
/*  Part A3 — round 4: a past day is judged on the schedule its water   */
/*  had that day (the plan log); a temporary tank's stint is a stint;   */
/*  finished is finished                                                */
/* ================================================================== */
// 14 Day CM: copper to 2.0 day 1, to 2.4 day 2, copper test days 2–15, Metronidazole days 2, 4 … 12 (a run of 5,
// every other day, holds 3 days), the fluke treatment days 8 and 14 (a run of 2, 6 to 7 days apart), bath and move
// day 16. 14 Day CF and CQ: copper as CM, no run (their fluke doses are 5 and 2, 4 and 2 days apart: day by day);
// CF's Formalin daily days 5–14, move day 15; CQ's bath and move day 16. Trifecta: no copper at all, no run, its
// last step on day 15. A group in on 12-01 is day 1, so day N = 12-N-26.

echo "A16. A finished group stays finished when the schedule of the building it started in changes (FUZZ-3 R3Z, with a move)\n";
// Building 600 on Trifecta (no copper start). In 611 on 12-01 (its QT start, nothing to start it), moved to 511 on
// 12-02; everything done there: its Metronidazole run 02, 04 … 10 (+ the planned extra 12-12), the fluke treatment 08
// and 14, the bath day 12-16 — finished. On 12-22 Building 600 is changed to 14 Day CM (copper on day 1). Its QT start
// day 12-01 is judged on the schedule Building 600 had on 12-01 (Trifecta): it started. Not held, nothing listed, the
// Clean Room day stays 12-16, and its To do asks nothing.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
inv_all( $s, d( 1 ) );
move( $s, $g, 611, 511, d( 2 ) );
for ( $n = 2; $n <= 21; $n++ ) {
	inv_all( $s, d( $n ) );
}
$m22 = m( $s, d( 22 ) );
$f22 = inv_finish( $s, $m22, $g, d( 22 ) );
inv_sched( $s, 6, '', d( 22 ) );
$m23 = m( $s, d( 23 ) );
check( 'on 12-22: not held, nothing listed, Clean Room day 12-16', array() === $m22['held'] && 0 === $m22['count'] && d( 16 ) === $f22, json_encode( array( $m22['held'], texts( $m22 ), $f22 ) ) );
check( 'Building 600 changed to 14 Day CM on 12-22: on 12-23 not held, nothing listed', array() === $m23['held'] && 0 === $m23['count'], json_encode( array( $m23['held'], texts( $m23 ) ) ) );
check( '…the Clean Room day stays 12-16 and its To do asks nothing', d( 16 ) === inv_finish( $s, $m23, $g, d( 23 ) ) && array() === inv_asks( $m23, $g, d( 1 ), d( 23 ) ), json_encode( array( inv_finish( $s, $m23, $g, d( 23 ) ), inv_asks( $m23, $g, d( 1 ), d( 23 ) ) ) ) );

echo "A17. The same with no move at all (fuzz seed 30274): the schedule of the building it stands in changes\n";
// Building 600 on Trifecta; the group in 611 from 12-01, everything done: Trifecta's last step is day 15 (12-15), its
// Clean Room day. On 12-18 Building 600 is changed to 14 Day CM: the days 12-01 … 12-17 keep Trifecta. On 12-19 and
// 12-20 it is not held, nothing is listed (no Metronidazole run of CM's days 2 … 12, no copper test of days 2 … 15),
// the Clean Room day stays 12-15 and the To do asks nothing.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 17; $n++ ) {
	inv_all( $s, d( $n ) );
}
$m18 = m( $s, d( 18 ) );
$f18 = inv_finish( $s, $m18, $g, d( 18 ) );
inv_sched( $s, 6, '', d( 18 ) );
$m19 = m( $s, d( 19 ) );
inv_all( $s, d( 19 ) );
$m20 = m( $s, d( 20 ) );
check( 'on 12-18: nothing listed, Clean Room day 12-15', 0 === $m18['count'] && d( 15 ) === $f18, json_encode( array( texts( $m18 ), $f18 ) ) );
check( 'changed to 14 Day CM on 12-18: 12-19 and 12-20 not held, nothing listed', array() === $m19['held'] && array() === $m20['held'] && 0 === $m19['count'] + $m20['count'], json_encode( array( $m19['held'], texts( $m19 ), texts( $m20 ) ) ) );
check( '…the Clean Room day stays 12-15 and the To do asks nothing', d( 15 ) === inv_finish( $s, $m19, $g, d( 19 ) ) && d( 15 ) === inv_finish( $s, $m20, $g, d( 20 ) ) && array() === inv_asks( $m20, $g, d( 1 ), d( 20 ) ), json_encode( array( inv_finish( $s, $m19, $g, d( 19 ) ), inv_finish( $s, $m20, $g, d( 20 ) ), inv_asks( $m20, $g, d( 1 ), d( 20 ) ) ) ) );

echo "A18. A run line stays when the building's schedule changes to one with no such run (VERIFY-3 seed 32536)\n";
// Building 600 on 14 Day CM; the group in 611 from 12-01, everything done but Metronidazole of 12-06 (dose 3) and the
// copper test of 12-05. On 12-07 dose 3 is red (12-04 + 3 = 12-07 is its last day) and the 12-05 test is listed.
// After the morning of 12-07 the building is changed to CQ, or to Trifecta (no Metronidazole run on either). 12-01 …
// 12-06 keep 14 Day CM: on 12-08 and 12-09 the run line is still listed, now broken (as it would be on CM), naming
// the dose of 12-06; the 12-05 test still listed. Its words say the schedule it is on now has no Metronidazole, and
// never "The next dose starts a new run". The shift it had on the day of the change stays: on 12-07 dose 3 was on
// its last day, so 07, 09, 11 against the planned fifth on 12-10: 1 (bath 12-17).
foreach ( array( 'CQ', 'Trifecta' ) as $tpl ) {
	$s = fresh();
	$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 6, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ), 'cu@' . d( 5 ) ) );
	$m7 = m( $s, d( 7 ) );
	inv_sched( $s, 6, $tpl, d( 7 ) );
	$m8 = m( $s, d( 8 ) );
	$m9 = m( $s, d( 9 ) );
	check( "on 12-07 (14 Day CM): the dose of 12-06 red, the 12-05 test listed", array( 'course:metro|' . d( 6 ) ) === inv_runs( $m7, $g, 'metro' ) && in_array( 'b6|copper test|' . d( 5 ), inv_ids( $m7 ), true ), json_encode( texts( $m7 ) ) );
	$line = null;
	foreach ( $m9['items'] as $i ) {
		$line = 'run' === $i['kind'] && 'metro' === $i['med'] ? $i : $line;
	}
	check( "changed to $tpl on 12-07: 12-08 and 12-09 the run line still listed (broken, due 12-06) and the 12-05 test", array( 'broken:metro|' . d( 6 ) ) === inv_runs( $m8, $g, 'metro' ) && array( 'broken:metro|' . d( 6 ) ) === inv_runs( $m9, $g, 'metro' ) && in_array( 'b6|copper test|' . d( 5 ), inv_ids( $m8 ), true ) && in_array( 'b6|copper test|' . d( 5 ), inv_ids( $m9 ), true ), json_encode( array( texts( $m8 ), texts( $m9 ) ) ) );
	check( '…its words: no "next dose starts a new run", the schedule now has no Metronidazole; shift 1', null !== $line && false === strpos( $line['text'], 'next dose starts' ) && false !== strpos( $line['text'], 'no Metronidazole' ) && 1 === (int) ( $m9['shift'][ $g ] ?? -1 ), json_encode( array( $line['text'] ?? null, $m9['shift'] ) ) );
}

echo "A19. A run the new schedule has is read from the real doses from the day it came in force: nothing red before it\n";
// Building 600 on CQ (no Metronidazole, no fluke run). The group in 611 from 12-01, everything done. On the morning
// of 12-07 (its day 7, before its work) the building is changed to 14 Day CM. CM's Metronidazole of days 2, 4, 6 and
// its days 1–6 are not this group's: nothing red. The run starts on CM's next planned day on or after 12-07: 12-08; five doses 08,
// 10, 12, 14, 16 (the To do asks them) against the plan's fifth on 12-10: shift 6, bath 12-22. The fluke treatment
// from CM's day 8 (12-08) and 14 (12-14), on time.
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 6; $n++ ) {
	inv_all( $s, d( $n ) );
}
inv_sched( $s, 6, '', d( 7 ) ); // From 12-07 on: CM.
$red  = array();
$seen = array();
for ( $n = 7; $n <= 23; $n++ ) {
	$mn = m( $s, d( $n ) );
	foreach ( $mn['items'] as $i ) {
		$red[] = d( $n ) . ' ' . $i['text'];
	}
	inv_all( $s, d( $n ) );
	$seen[ $n ] = $mn;
}
$w = walk( $seen[23], 'b6', 'metro', $g );
check( 'nothing listed on any morning 12-07 … 12-23', array() === $red, json_encode( $red ) );
check( '…the Metronidazole run 08 10 12 14 16, shift 6, Clean Room day 12-22', '12-08 12-10 12-12 12-14 12-16' === counted( $w ) && 6 === (int) ( $seen[17]['shift'][ $g ] ?? -1 ) && d( 22 ) === inv_finish( $s, $seen[17], $g, d( 17 ) ), json_encode( array( counted( $w ), $seen[17]['shift'], inv_finish( $s, $seen[17], $g, d( 17 ) ) ) ) );

echo "A20. A QT start is judged on the schedule its water had that day; a group that starts after the change on the new one\n";
// Building 600 on Trifecta. Group A in 611 from 12-01 (no copper: Trifecta starts without). On 12-05 (A's day 5) the
// building is changed to 14 Day CM; A moves to Spa 500 that day. A is not held on 12-06 … 12-08. Group B comes into
// 621 on 12-06 with no copper (no quarantine runs there then: not one that joined, ROUND-5 B1): it is judged on CM
// (copper on day 1) and held from 12-07.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$a = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 4; $n++ ) {
	inv_all( $s, d( $n ) );
}
inv_sched( $s, 6, '', d( 5 ) );
move( $s, $a, 611, 511, d( 5 ) );
$b    = group( $s, 621, 'Test Blenny', 2, d( 6 ) );
$held = array();
foreach ( array( 6, 7, 8 ) as $n ) {
	$held[ $n ] = m( $s, d( $n ) )['held'];
}
check( 'A not held on 12-06, 12-07, 12-08', ! in_array( $a, $held[6], true ) && ! in_array( $a, $held[7], true ) && ! in_array( $a, $held[8], true ), json_encode( $held ) );
check( '…B (in on 12-06, no copper, CM) held on 12-07 and 12-08', in_array( $b, $held[7], true ) && in_array( $b, $held[8], true ), json_encode( $held ) );

echo "A21. A held group stays held when its building changes to a schedule with no copper start\n";
// Building 600 on 14 Day CM; the group in 611 on 12-01 with no copper: held from 12-02. On 12-03 the building is
// changed to Trifecta. Its QT start day (12-01) was a CM day: held on 12-04 and 12-05, one line, until answered.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
$m3 = m( $s, d( 3 ) );
inv_sched( $s, 6, 'Trifecta', d( 3 ) );
$m4 = m( $s, d( 4 ) );
$m5 = m( $s, d( 5 ) );
$one = static function ( array $m ) {
	return count( array_filter( $m['items'], static function ( $i ) { return 'copper_start' === $i['kind']; } ) );
};
check( 'held on 12-03, and after the change on 12-04 and 12-05, one line each day', array( $g ) === $m3['held'] && array( $g ) === $m4['held'] && array( $g ) === $m5['held'] && 1 === $one( $m4 ) && 1 === $one( $m5 ), json_encode( array( $m4['held'], texts( $m4 ), $m5['held'] ) ) );

echo "A22. A Save with nothing changed, a rename, a change made and undone change nothing (I6)\n";
// Building 600 on 14 Day CF. The group in 611 from 12-01, everything done but the copper test of 12-03 and the
// Formalin of 12-05; on 12-06 both are listed. Each of these, pressed on 12-06, changes no line and no walk, shift,
// hold, finish or dose words: the template saved as it is; the template renamed (the building follows the name);
// the building changed to CQ and back before any page was read; changed to CQ, a page read, changed back.
$world = static function () {
	$s = fresh();
	inv_b6( $s, '14 Day CF' );
	$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
	for ( $n = 1; $n <= 5; $n++ ) {
		inv_all( $s, d( $n ) );
	}
	foreach ( array_keys( $s->logs ) as $id ) {
		$row = $s->logs[ $id ];
		if ( ( 0 === strpos( (string) $row['logged_at'], d( 3 ) ) && 'copper' === $row['kind'] ) || ( 0 === strpos( (string) $row['logged_at'], d( 5 ) ) && false !== stripos( (string) $row['note'], 'formalin' ) ) ) {
			unset( $s->logs[ $id ] );
		}
	}
	return array( $s, $g );
};
foreach ( array( 'save', 'rename', 'back', 'back-read' ) as $press ) {
	list( $s, $g ) = $world();
	$before        = m( $s, d( 6 ) );
	$keep          = $GLOBALS['protocols'];
	$s->clock      = d( 6 ) . ' 15:00:00';
	if ( 'save' === $press || 'rename' === $press ) {
		$op = 'save' === $press ? array( 'op' => 'save', 'template' => '14 Day CF', 'steps' => $GLOBALS['protocols']['templates']['14 Day CF'] ) : array( 'op' => 'rename', 'template' => '14 Day CF', 'name' => 'CF Renamed' );
		inv_note( $s, d( 6 ), array() );
		$r = \FisHotel\Misc\Sections\Clean_Room\Settings::apply_protocol_op( $GLOBALS['protocols'], $op['op'], $op );
		$GLOBALS['protocols'] = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $r['protocols'] );
		if ( 'rename' === $press ) {
			$s->buildings[6]['schedule'] = 'CF Renamed';
		}
		inv_note( $s, d( 6 ), 'save' === $press ? array( 't:14 Day CF' ) : array( 't:14 Day CF', 't:CF Renamed', 'b6' ) );
	} elseif ( 'back' === $press ) {
		inv_note( $s, d( 6 ), array() );
		$s->buildings[6]['schedule'] = 'CQ';
		inv_note( $s, d( 6 ), array( 'b6' ) );
		$s->buildings[6]['schedule'] = '14 Day CF';
		inv_note( $s, d( 6 ), array( 'b6' ) );
	} else {
		inv_sched( $s, 6, 'CQ', d( 6 ) );
		m( $s, d( 6 ) );
		inv_sched( $s, 6, '14 Day CF', d( 6 ) );
	}
	$after = m( $s, d( 6 ) );
	$next  = m( $s, d( 7 ) );
	check( "$press: the same lines on 12-06 and still on 12-07", inv_ids( $before ) === inv_ids( $after ) && array() === array_diff( inv_ids( $before ), inv_ids( $next ) ) && 2 === count( inv_ids( $before ) ), json_encode( array( inv_ids( $before ), inv_ids( $after ), inv_ids( $next ) ) ) );
	check_same( "…$press: no walk, shift, hold or steps change", inv_facts( $before ), inv_facts( $after ) );
	$GLOBALS['protocols'] = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $keep );
}

echo "A23. Three days on another schedule and back: those days are judged on the schedule they had\n";
// Building 600 on 14 Day CM; the group in 611 from 12-01, everything done to 12-04 (Metronidazole 02, 04). From
// 12-05 to 12-07 the building runs 14 Day CF (Formalin daily from day 5), back to CM on 12-08. Everything done but the
// Formalin of 12-06. On 12-09: the Formalin of 12-06 is listed (a CF day); no Metronidazole line for 12-06 (CF has
// none, and the run of 02, 04 broke on a day no water of it asked): the run starts again from CM — CM came back at
// 3 PM on 12-08, and that morning's To do (CF) had no Metronidazole: its first dose is asked on 12-09 (ROUND-5 S6.5:
// only what a To do could show), five doses 09 … 17 against the plan's fifth on 12-10: shift 7.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 4; $n++ ) {
	inv_all( $s, d( $n ) );
}
inv_sched( $s, 6, '14 Day CF', d( 5 ) );
for ( $n = 5; $n <= 7; $n++ ) {
	$s->clock = d( $n ) . ' 15:00:00';
	inv_work( $s, d( $n ), $s->room( d( $n ), $settings, $protocols ), 1.0, 1.0 );
	if ( 6 === $n ) {
		foreach ( array_keys( $s->logs ) as $id ) {
			if ( 0 === strpos( (string) $s->logs[ $id ]['logged_at'], d( 6 ) ) && false !== stripos( (string) $s->logs[ $id ]['note'], 'formalin' ) ) {
				unset( $s->logs[ $id ] );
			}
		}
	}
}
inv_sched( $s, 6, '', d( 8 ) );
inv_all( $s, d( 8 ) );
$m9 = m( $s, d( 9 ) );
check( 'on 12-09: only the Formalin of 12-06 listed', array( 'b6|formalin|' . d( 6 ) ) === inv_ids( $m9 ), json_encode( texts( $m9 ) ) );
check( '…the Metronidazole run starts 12-09 (CM back in the afternoon of 12-08), shift 7', 'due' === walk( $m9, 'b6', 'metro', $g )['state'] && d( 9 ) === walk( $m9, 'b6', 'metro', $g )['next_due'] && 7 === (int) ( $m9['shift'][ $g ] ?? -1 ), json_encode( array( walk( $m9, 'b6', 'metro', $g ), $m9['shift'] ) ) );

echo "A24. A finished group is not reopened when a building it stood in changes its schedule (VERIFY-3 seed 30013)\n";
// Building 600 on CQ; the group's whole quarantine in 611, everything done: CQ's bath and move day 16 (12-16).
// Moved to 511 on 12-18. On 12-20 Building 600 is changed to 14 Day CM: on 12-21 nothing is listed (no
// Metronidazole of CM's days in Building 600), the Clean Room day stays 12-16.
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 17; $n++ ) {
	inv_all( $s, d( $n ) );
}
move( $s, $g, 611, 511, d( 18 ) );
inv_all( $s, d( 18 ) );
inv_all( $s, d( 19 ) );
$m20 = m( $s, d( 20 ) );
inv_sched( $s, 6, '', d( 20 ) );
$m21 = m( $s, d( 21 ) );
check( 'on 12-20 nothing listed, Clean Room day 12-16', 0 === $m20['count'] && d( 16 ) === inv_finish( $s, $m20, $g, d( 20 ) ), json_encode( array( texts( $m20 ), inv_finish( $s, $m20, $g, d( 20 ) ) ) ) );
check( 'Building 600 changed to 14 Day CM: on 12-21 nothing listed, not held, the Clean Room day stays 12-16', 0 === $m21['count'] && array() === $m21['held'] && d( 16 ) === inv_finish( $s, $m21, $g, d( 21 ) ), json_encode( array( texts( $m21 ), inv_finish( $s, $m21, $g, d( 21 ) ) ) ) );

echo "A25. A finished group's Clean Room day after a move to the other Spa (VERIFY-3 should 4; round 6: as 0.46.38)\n";
// (a) 14 Day CM in 511, everything done: Clean Room day 12-16. Moved to 611 on 12-18 with Building 600 on Trifecta (no
// move step; its last step day 15). (b) Trifecta in 611, everything done: its day is 12-15. Moved to 511 (14 Day CM,
// move day 16) on 12-17. Round 4 kept the day it finished. Round 6: a group moved between Spa buildings is not judged —
// its day is 0.46.38's (the water it stands in: (a) 12-15, (b) 12-16), no line names it, and its planned days being
// over it is not listed.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 17; $n++ ) {
	inv_all( $s, d( $n ) );
}
$f17 = inv_finish( $s, m( $s, d( 17 ) ), $g, d( 17 ) );
move( $s, $g, 511, 611, d( 18 ) );
$m19 = m( $s, d( 19 ) );
check( '(a) CM 12-16, moved into Trifecta water: 0.46.38\'s day 12-15, nothing listed', d( 16 ) === $f17 && d( 15 ) === inv_finish( $s, $m19, $g, d( 19 ) ) && 0 === $m19['count'], json_encode( array( $f17, inv_finish( $s, $m19, $g, d( 19 ) ), texts( $m19 ) ) ) );
check_same( '…not judged, as 0.46.38', '', apart_on( $s, $g, array( d( 19 ) ), null ) );
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 16; $n++ ) {
	inv_all( $s, d( $n ) );
}
$f16 = inv_finish( $s, m( $s, d( 16 ) ), $g, d( 16 ) );
move( $s, $g, 611, 511, d( 17 ) );
$m18 = m( $s, d( 18 ) );
check( '(b) Trifecta 12-15, moved into CM water: 0.46.38\'s day 12-16, nothing listed', d( 15 ) === $f16 && d( 16 ) === inv_finish( $s, $m18, $g, d( 18 ) ) && 0 === $m18['count'], json_encode( array( $f16, inv_finish( $s, $m18, $g, d( 18 ) ), texts( $m18 ) ) ) );
check_same( '…not judged, as 0.46.38', '', apart_on( $s, $g, array( d( 18 ) ), null ) );
// Within one building: (c) Trifecta in 611, everything done: 12-15; moved to 621 on 12-17: still 12-15 on 12-18.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 16; $n++ ) {
	inv_all( $s, d( $n ) );
}
move( $s, $g, 611, 621, d( 17 ) );
$m18 = m( $s, d( 18 ) );
check( '(c) Trifecta 12-15, moved 611 → 621: still 12-15, nothing listed', d( 15 ) === inv_finish( $s, $m18, $g, d( 18 ) ) && 0 === $m18['count'] && d( 15 ) === ( $m18['finished'][ $g ] ?? null ), json_encode( array( inv_finish( $s, $m18, $g, d( 18 ) ), $m18['finished'], texts( $m18 ) ) ) );

echo "A26. A run line of the temporary tank (round 5: a tank is not judged — VERIFY-3 must 1 is out of this update)\n";
// TEMP 1 · 901 on 14 Day CM from 12-01 (its day 1 = the group's QT start): copper 12-01, Metronidazole 12-02 given,
// 12-04 not. Round 4 listed dose 2 red on 12-05 and kept it after a move to 611. Round 5: the group stood in the tank,
// it is not judged — no line on 12-05, nor on 12-06 and 12-08 after the move, on any schedule of Building 600.
foreach ( array( '14 Day CF', 'CQ', 'Trifecta', '' ) as $tpl ) {
	$s = fresh();
	inv_b6( $s, $tpl );
	inv_tank( $s, '14 Day CM', d( 1 ) );
	$g = group( $s, 901, 'Test Goby', 3, d( 1 ) );
	inv_tank_log( $s, d( 1 ), 'dose', Protocol::dose_text( 'copper', 30, 'ml' ), 30 );
	inv_tank_log( $s, d( 2 ), 'dose', Protocol::dose_text( 'metro', 2, 'g' ), 2 );
	$m5 = m( $s, d( 5 ) );
	move( $s, $g, 901, 611, d( 5 ) );
	$m6 = m( $s, d( 6 ) );
	$m8 = m( $s, d( 8 ) );
	$name = '' === $tpl ? '14 Day CM' : $tpl;
	check( "in the tank on 12-05, moved into Building 600 on $name: no line names it on 12-05, 12-06, 12-08", array( array(), array(), array() ) === array( inv_named( $m5, $g ), inv_named( $m6, $g ), inv_named( $m8, $g ) ), json_encode( array( texts( $m5 ), texts( $m6 ), texts( $m8 ) ) ) );
}

echo "A27. A Spa run line when the group moves into the temporary tank (round 5 S3: it goes; the group is not checked)\n";
// In 511 from 12-01; Metronidazole 12-02 given, 12-04 not: on 12-05 red (dose 2 due 12-04). Moved into TEMP 1 · 901
// (its day 1 12-01, on each schedule) on 12-05: from 12-06 the group is not judged — the line that named only it goes
// (the one allowed way, S3), the Not checked list names it, the tank's To do is 0.46.38's.
foreach ( array( '14 Day CM', '14 Day CF', 'CQ', 'Trifecta' ) as $tpl ) {
	$s = fresh();
	inv_tank( $s, $tpl, d( 1 ) );
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 4 ), array( 'metro@' . d( 4 ) ) );
	$m5 = m( $s, d( 5 ) );
	move( $s, $g, 511, 901, d( 5 ) );
	$m6 = m( $s, d( 6 ) );
	$m8 = m( $s, d( 8 ) );
	$same = inv_temp_blocks( $s, d( 6 ) );
	$s->missed_off = true;
	$same = $same === inv_temp_blocks( $s, d( 6 ) );
	$s->missed_off = false;
	check( "on $tpl: red on 12-05; in the tank from 12-06: no line, on the Not checked list, the tank's To do as 0.46.38", array( 'course:metro|' . d( 4 ) ) === inv_runs( $m5, $g, 'metro' ) && array() === inv_named( $m6, $g ) && array() === inv_named( $m8, $g ) && array( $g ) === array_map( 'intval', array_column( $m6['not_checked'], 'id' ) ) && $same, json_encode( array( texts( $m6 ), texts( $m8 ) ) ) );
}

echo "A28. A group that finished its runs in a Spa moves into a temporary tank (round 5: not judged from then; READY-3B must3 is out)\n";
// TEMP 1 · 901 on 14 Day CM from 12-01. Test Blenny in 511 from 12-10, everything done to 12-19. Moved into the tank on
// 12-20: from then not judged — no line names it, no shift, its Clean Room day is what 0.46.38 shows (the tank's plan,
// 12-16, already passed: not on the Not checked list).
$s = fresh();
inv_tank( $s, '14 Day CM', d( 1 ) );
$b = group( $s, 511, 'Test Blenny', 2, d( 10 ) );
perfect( $s, 5, d( 10 ), d( 10 ), d( 19 ) );
move( $s, $b, 511, 901, d( 20 ) );
$m22 = m( $s, d( 22 ) );
check( 'on 12-22 no line, no shift, 0.46.38\'s Clean Room day, not on the Not checked list', array() === inv_named( $m22, $b ) && ! isset( $m22['shift'][ $b ] ) && inv_finish( $s, array( 'shift' => array() ), $b, d( 22 ) ) === inv_finish( $s, $m22, $b, d( 22 ) ) && array() === $m22['not_checked'], json_encode( array( texts( $m22 ), $m22['not_checked'] ) ) );

echo "A29. A newcomer to the temporary tank (round 5: the tank's To do is 0.46.38's every day)\n";
// TEMP 1 · 901 on 14 Day CM from 12-01, Test Goby in it from 12-01, everything on the To do done; Test Blenny comes into
// the tank on 12-05. Nothing is listed on any morning, nobody has a shift, and the tank's block is what the To do
// builds with the missed-steps code switched off, every day 12-01 … 12-18.
$s = fresh();
inv_tank( $s, '14 Day CM', d( 1 ) );
$a   = group( $s, 901, 'Test Goby', 3, d( 1 ) );
$red = array();
for ( $n = 1; $n <= 18; $n++ ) {
	if ( 5 === $n ) {
		$s->clock = d( 5 ) . ' 08:00:00';
		$b        = group( $s, 901, 'Test Blenny', 2, d( 5 ) );
	}
	$mn = m( $s, d( $n ) );
	foreach ( $mn['items'] as $i ) {
		$red[] = d( $n ) . ' ' . $i['text'];
	}
	if ( $mn['shift'] ) {
		$red[] = d( $n ) . ' shift ' . json_encode( $mn['shift'] );
	}
	$with = inv_temp_blocks( $s, d( $n ) );
	$s->missed_off = true;
	if ( $with !== inv_temp_blocks( $s, d( $n ) ) ) {
		$red[] = d( $n ) . ' the tank block differs';
	}
	$s->missed_off = false;
	inv_all( $s, d( $n ) );
}
check( 'nothing listed, no shift, the tank\'s block as 0.46.38 on every morning 12-01 … 12-18', array() === $red, json_encode( $red ) );

echo "A30. The words (round 4)\n";
// (2) Two groups in Spa 500 at different doses, one line (round 6: one water each, neither came into a running
// quarantine). Test Goby (511, day 1 = 12-01): Metronidazole 02, 04, then none until 12-12 — a new run 12-12, 14, 16;
// its planned move day 12-16 has passed when Test Blenny comes into 512 on 12-17 with its copper (D1: beside a
// quarantine running late — judged). The water's dose of 12-18 not given: Goby's dose 4 and Blenny's dose 1 were both
// due 12-18. On 12-19 (12-16 + 3, the last day Goby's run holds) one line names each with its own dose — never one
// number for both.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 26 ), array(), false );
foreach ( array( 2, 4, 12, 14, 16 ) as $n ) {
	metro( $s, 5, d( $n ) );
}
fluke( $s, 5, d( 8 ) );
fluke( $s, 5, d( 14 ) );
$b = group( $s, 512, 'Test Blenny', 2, d( 17 ) );
cu_dose( $s, 5, d( 17 ) );
$m19  = m( $s, d( 19 ) );
$runs = array_values( array_filter( $m19['items'], static function ( $i ) {
	return 'run' === $i['kind'] && 'metro' === $i['med'];
} ) );
check( 'one Metronidazole line for both, each group with its own dose (4 of 5, 1 of 5), no one number for both', 1 === count( $runs ) && false !== strpos( $runs[0]['text'], 'Test Goby, Tank 511: dose 4 of 5' ) && false !== strpos( $runs[0]['text'], 'Test Blenny, Tank 512: dose 1 of 5' ) && false === strpos( $runs[0]['text'], 'of 5 was due' ), json_encode( texts( $m19 ) ) );
// (3) The A19 world: the run began on 12-08 (the day 14 Day CM came in force on 12-07 was a day of no Metronidazole);
// nothing was late. On 12-10 the To do's words give the true reason, not "after a late dose".
$s = fresh();
inv_b6( $s, 'CQ' );
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
for ( $n = 1; $n <= 6; $n++ ) {
	inv_all( $s, d( $n ) );
}
inv_sched( $s, 6, '', d( 7 ) );
for ( $n = 7; $n <= 9; $n++ ) {
	inv_all( $s, d( $n ) );
}
$line = (string) line_of( m( $s, d( 10 ) ), $g, 'metro' );
check( 'the To do on 12-10: "Dose 2 of 5 (planned 12-04-26; this run began on 12-08-26)." — no late dose named', 0 === strpos( $line, 'Dose 2 of 5 (planned 12-04-26; this run began on 12-08-26).' ) && false === strpos( $line, 'late dose' ), $line );
// …and a dose really logged late still says so: 14 Day CM in 511, Metronidazole 12-02, then 12-05 (one day late).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 4 ), 'metro@' . d( 6 ) ) );
metro( $s, 5, d( 5 ) );
$line = (string) line_of( m( $s, d( 7 ) ), $g, 'metro' );
check( '…a late dose (12-05 for 12-04): on 12-07 "Dose 3 of 5 (planned 12-06-26; the run moved after a late dose)."', 0 === strpos( $line, 'Dose 3 of 5 (planned 12-06-26; the run moved after a late dose).' ), $line );
// (4) W9 mirror: the group came into 611 (Building 600 on Trifecta) and was moved to 511 on 12-01, back to 611 on
// 12-02, to 511 on 12-03, to 621 on 12-05, back to 512 on 12-06. Round 4 held it and judged its run in Spa 500 from
// its answered QT start. Round 6: moved between Spa buildings from its QT start — not judged: never held, no line
// (none says a dose was due "before these fish came into this water"), listed, as 0.46.38 on 12-04 … 12-07.
$s = fresh();
inv_b6( $s, 'Trifecta' );
$g = group( $s, 611, 'Test Wrasse', 2, d( 1 ) );
move( $s, $g, 611, 511, d( 1 ) );
move( $s, $g, 511, 611, d( 2 ) );
move( $s, $g, 611, 511, d( 3 ) );
$seen = array( apart_on( $s, $g, array( d( 4 ) ), 'Test Wrasse · moved from Building 600 to Building 500 on 12-01-26' ) );
move( $s, $g, 511, 621, d( 5 ) );
move( $s, $g, 621, 512, d( 6 ) );
$seen[] = apart_on( $s, $g, array( d( 6 ), d( 7 ) ), 'Test Wrasse · moved from Building 600 to Building 500 on 12-01-26' );
check_same( 'moved about from its QT start: not judged, listed, as 0.46.38 on 12-04, 12-06, 12-07', array( '', '' ), $seen );

/* ================================================================== */
/*  Part B — random quarantines                                        */
/* ================================================================== */
// 32 worlds in CI (about 20 seconds); FH_INV_WORLDS / FH_INV_FROM run more by hand. FH_INV_HOT=1 (by hand only, off in
// CI): worlds with many schedule changes — a real change on 45 % of the days in every world that is not a perfect one,
// and a medication's numbers or the finish tick changed on 12 % of the days of the plain ones (other worlds than
// without it, for the same seeds).
define( 'INV_WORLDS', max( 1, (int) ( getenv( 'FH_INV_WORLDS' ) ?: 32 ) ) );
define( 'INV_FROM', max( 1, (int) ( getenv( 'FH_INV_FROM' ) ?: 1 ) ) );
define( 'INV_HOT', '' !== (string) getenv( 'FH_INV_HOT' ) && '0' !== (string) getenv( 'FH_INV_HOT' ) );
const INV_DAYS = 24;

/** Today's To do done (all but what $p leaves out), as the shop would: a dose logged, a reading, or a tick. */
function inv_work( $s, $day, array $room, $p, $p_cu1 ) {
	foreach ( (array) ( $room['todo']['blocks'] ?? array() ) as $block ) {
		$bid  = 'system' === $block['type'] ? (int) $block['building_id'] : 0;
		$slot = 0;
		if ( 'system' !== $block['type'] ) {
			foreach ( $s->tanks() as $t ) {
				if ( Layout::is_slot( $t ) && ! empty( $t['setup']['id'] ) && (int) $t['setup']['id'] === (int) ( $block['setup_id'] ?? 0 ) ) {
					$slot = (int) $t['id'];
				}
			}
			if ( 0 === $slot ) {
				continue;
			}
		}
		foreach ( (array) $block['items'] as $item ) {
			if ( 'feed' === $item['kind'] || ! empty( $item['done'] ) ) {
				continue;
			}
			$label = (string) $item['label'];
			$med   = Protocol::medication_key( $label );
			$roll  = mt_rand( 0, 999 ) / 1000;
			if ( $roll >= ( 0 === strpos( $label, 'Copper Power to 2.0' ) ? $p_cu1 : $p ) ) {
				continue;
			}
			$log = array( 'actor_id' => 8, 'source' => 'manual', 'logged_at' => Store::site_noon_utc( $day ) );
			if ( 'test' === $item['kind'] ) {
				$log += array( 'kind' => 'copper', 'value' => mt_rand( 225, 260 ) / 100, 'note' => '' );
			} elseif ( 'dose' === $item['kind'] && null !== $med && ! Todo::combo( $label ) ) {
				$log += array( 'kind' => 'dose', 'value' => 2, 'note' => Protocol::dose_text( $med, 2, 'g' ) );
			} else {
				$log += array( 'kind' => in_array( $item['kind'], Todo::TICK_KINDS, true ) ? $item['kind'] : 'other', 'value' => null, 'note' => Protocol::tick_key( $label ) );
			}
			if ( $slot > 0 ) {
				$s->log_tank( $slot, $log );
			} else {
				$s->log_building( $bid, $log );
			}
		}
	}
}

/** Set up the temporary tank 901 for quarantine (on $tpl) from a day. */
function inv_setup( $s, $day, $tpl = '14 Day CM' ) {
	global $settings;
	if ( ! empty( $s->tank_by_number( 901 )['setup'] ) ) {
		return;
	}
	$s->clock = $day . ' 07:30:00';
	Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => $day, 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => $tpl, 'start_date' => $day ) );
}

/** The schedules as the tests start them (a world may edit a template for a while). */
$GLOBALS['inv_protocols'] = $protocols;

/**
 * A template really edited (Settings → Schedules): $how = 'nometro' (its Metronidazole steps taken out), 'nocopper'
 * (its first-day copper taken out) or 'metro' (Metronidazole on days 2, 4 … 12 added when it has none).
 */
function inv_edit_template( $s, $name, $how, $day ) {
	global $protocols;
	$steps = array();
	$has   = false;
	foreach ( $protocols['templates'][ $name ] as $step ) {
		$med = Protocol::medication_key( (string) $step['label'] );
		$has = $has || ( 'metro' === $med && ! Todo::combo( (string) $step['label'] ) );
		if ( ( 'nometro' === $how && 'metro' === $med && ! Todo::combo( (string) $step['label'] ) ) || ( 'nocopper' === $how && 'copper' === $med && 1 === (int) $step['day'] ) ) {
			continue;
		}
		$steps[] = $step;
	}
	if ( 'metro' === $how && ! $has ) {
		$steps[] = array( 'label' => 'Metronidazole', 'kind' => 'dose', 'day' => 2, 'every' => 2, 'until' => 12, 'where' => 'spa', 'note' => '' );
	}
	$s->clock = $day . ' 15:00:00';
	inv_note( $s, $day, array() );
	$r         = \FisHotel\Misc\Sections\Clean_Room\Settings::apply_protocol_op( $protocols, 'save', array( 'template' => $name, 'steps' => $steps ) );
	$protocols = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $r['protocols'] );
	inv_note( $s, $day, array( 't:' . $name ) );
}

/** A template back as it was. */
function inv_restore_template( $s, $name, $day ) {
	global $protocols;
	$s->clock = $day . ' 15:00:00';
	inv_note( $s, $day, array() );
	$r         = \FisHotel\Misc\Sections\Clean_Room\Settings::apply_protocol_op( $protocols, 'save', array( 'template' => $name, 'steps' => $GLOBALS['inv_protocols']['templates'][ $name ] ) );
	$protocols = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $r['protocols'] );
	inv_note( $s, $day, array( 't:' . $name ) );
}

/**
 * The schedules each water had, day by day, as the test itself made them (never read back from Missed): water =>
 * [ [ from, steps ], … ], appended whenever a building's schedule, a template or the tank changes.
 */
function inv_log_scheds( $s, $day, array &$log ) {
	global $protocols;
	$now = array(
		'b5' => Protocol::steps_for( $s->buildings[5], $protocols ),
		'b6' => Protocol::steps_for( $s->buildings[6], $protocols ),
	);
	$tank = $s->tank_by_number( 901 );
	if ( ! empty( $tank['setup']['id'] ) ) {
		$now[ 's' . (int) $tank['setup']['id'] ] = (array) $tank['setup']['steps'];
	}
	foreach ( $now as $w => $steps ) {
		$last = isset( $log[ $w ] ) ? $log[ $w ][ count( $log[ $w ] ) - 1 ] : null;
		if ( null !== $last && $last[1] === $steps ) {
			continue;
		}
		if ( null !== $last && $last[0] === $day ) {
			array_pop( $log[ $w ] ); // The day's last schedule counts.
			$last = $log[ $w ] ? $log[ $w ][ count( $log[ $w ] ) - 1 ] : null;
			if ( null !== $last && $last[1] === $steps ) {
				continue;
			}
		}
		$log[ $w ][] = array( null === $last ? '0000-00-00' : $day, $steps );
	}
}

/** Whether a water's schedule on a day (inv_log_scheds()) has a run of a medication. */
function inv_has_run( array $log, $w, $day, $med ) {
	$steps = array();
	foreach ( (array) ( $log[ $w ] ?? array() ) as $entry ) {
		if ( strcmp( $entry[0], $day ) <= 0 ) {
			$steps = $entry[1];
		}
	}
	$rule = Courses::rule( (string) $med, Missed::option() );
	$plan = null !== $rule ? Courses::plan( $steps, (string) $med, 0 === strpos( (string) $w, 's' ) ? '' : 'spa', $rule ) : null;
	return null !== $plan && ! empty( $plan['fits'] );
}

/**
 * ROUND-6 G1, the model (from the brief, not the code): why a group is NOT judged ('' = judged). Worked from the
 * stays, their events, the stored QT starts and the schedules each water had ($scheds) only — never from a row of
 * the tank log.
 * - a QT start still to come: judged ('' — nothing of it is judged yet);
 * - 'past' (ROUND-4 A1): its planned bath / move day, on the schedule its water had on the install day's morning,
 *   came before the install day;
 * - one water: every water it stood in on a day from its QT start to today (began on or before today, ended on or
 *   after the QT start day): a temporary tank among them → 'tank'; else more than one → 'moved' (a move between two
 *   tanks of one building is the same water);
 * - 'join': with its one water W and its QT start D, another group H (any: open, out of quarantine, closed) with its
 *   QT start before D stood in W at the end of D − 1 with fish, and D is not after H's planned bath / move day there
 *   (H's QT start + the end day − 1 of the schedule W had on D − 1; no shift; no copper asked);
 * - typed later (the merged build, 0.46.39 on 0.46.38.1): H counts only when its first record was typed no later than
 *   this group's first record or its QT start D, whichever is later (a group typed the same day as this one always
 *   counts: the QT starts decide); a group first typed on K after its own D is also a joiner when such an H typed before
 *   K started before K, stood in W at the end of K − 1 with fish, and K is not after H's planned day (the same test,
 *   K for D). A typing day not known reads as before.
 */
function inv_judged( $s, $stay_id, $day, array $scheds ) {
	global $settings;
	$row = $s->stay( (int) $stay_id, $day, $settings );
	if ( ! $row ) {
		return 'gone';
	}
	$start = Replay::is_date( $row['qt_start_date'] ?? null ) ? (string) $row['qt_start_date'] : (string) $row['checkin_date'];
	if ( strcmp( $start, $day ) > 0 ) {
		return '';
	}
	$line = inv_timeline( $s, (int) $stay_id, $day );
	if ( ! $line ) {
		$line = array( array( $start, inv_water_now( $s, $row ) ) );
	}
	$sched = static function ( $water, $on ) use ( $scheds ) {
		$steps = array();
		foreach ( (array) ( $scheds[ $water ] ?? array() ) as $entry ) {
			if ( strcmp( $entry[0], $on ) <= 0 ) {
				$steps = $entry[1];
			}
		}
		return $steps;
	};
	$end_of = static function ( array $steps ) {
		$end = \FisHotel\Misc\Sections\Clean_Room\Line_Dates::move_day( $steps );
		return $end > 0 ? $end : \FisHotel\Misc\Sections\Clean_Room\Line_Dates::plan_end( $steps );
	};
	// A1: its planned bath / move day on the schedule its water had on the morning of the install day.
	$since = (string) ( Missed::option()['since'] ?? '' );
	if ( Replay::is_date( $since ) && strcmp( $start, $since ) < 0 ) {
		$eve = Replay::add_days( $since, -1 );
		$w   = Missed::water_on( $line, $eve );
		$w   = '' !== $w ? $w : (string) $line[0][1];
		$end = $end_of( $sched( $w, $eve ) );
		if ( $end > 0 && strcmp( Replay::add_days( $start, $end - 1 ), $since ) < 0 ) {
			return 'past';
		}
	}
	// One water from its QT start to today.
	$span = array();
	foreach ( $line as $i => $entry ) {
		$to = isset( $line[ $i + 1 ] ) ? (string) $line[ $i + 1 ][0] : $day;
		if ( strcmp( (string) $entry[0], $day ) <= 0 && strcmp( $to, $start ) >= 0 ) {
			$span[ (string) $entry[1] ] = true;
		}
	}
	foreach ( array_keys( $span ) as $w ) {
		if ( 0 === strpos( (string) $w, 's' ) ) {
			return 'tank';
		}
	}
	if ( count( $span ) > 1 ) {
		return 'moved';
	}
	if ( ! $span ) {
		return '';
	}
	$w     = (string) array_keys( $span )[0];
	$known = inv_typed( $s, (int) $stay_id );
	$came  = array( $start => false );
	if ( '' !== $known && strcmp( $known, $start ) > 0 ) {
		$came[ $known ] = true;
	}
	foreach ( $came as $in => $late ) {
		$in  = (string) $in;
		$eve = Replay::add_days( $in, -1 );
		$end = $end_of( $sched( $w, $eve ) );
		foreach ( array_keys( $s->stays ) as $other ) {
			if ( (int) $other === (int) $stay_id ) {
				continue;
			}
			$o = $s->stay( (int) $other, $day, $settings );
			if ( ! $o ) {
				continue;
			}
			$typed = inv_typed( $s, (int) $other );
			if ( '' !== $typed && '' !== $known && ( $late ? $typed >= $known : $typed > max( $known, $start ) ) ) {
				continue;
			}
			$os = Replay::is_date( $o['qt_start_date'] ?? null ) ? (string) $o['qt_start_date'] : (string) $o['checkin_date'];
			if ( $late && $os === $start ) {
				continue; // 0.46.39.1: one QT start in one water is one batch, whenever it was typed.
			}
			$ol = inv_timeline( $s, (int) $other, $day );
			$ol = $ol ? $ol : array( array( $os, inv_water_now( $s, $o ) ) );
			if ( strcmp( $os, $in ) < 0 && Missed::water_on( $ol, $eve ) === $w && inv_live_on( $s, (int) $other, $eve ) && ( $end <= 0 || strcmp( $in, Replay::add_days( $os, $end - 1 ) ) <= 0 ) ) {
				return 'join';
			}
		}
	}
	return '';
}

/** The day a group's first record was typed (the earliest created_at of its events, UTC as the worlds run; '' none). */
function inv_typed( $s, $stay_id ) {
	$out = '';
	foreach ( $s->clock_events( array( (int) $stay_id ) ) as $e ) {
		$at = substr( (string) ( $e['created_at'] ?? '' ), 0, 10 );
		if ( Replay::is_date( $at ) && ( '' === $out || strcmp( $at, $out ) < 0 ) ) {
			$out = $at;
		}
	}
	return $out;
}

/** Whether a group had fish at the end of a day (its arrivals less its losses and sales by then). */
function inv_live_on( $s, $stay_id, $day ) {
	$live = 0;
	foreach ( $s->clock_events( array( (int) $stay_id ) ) as $e ) {
		if ( strcmp( Replay::event_day( $e, 'UTC' ), (string) $day ) > 0 ) {
			continue;
		}
		$type  = (string) ( $e['type'] ?? '' );
		$live += 'arrival' === $type ? (int) $e['qty'] : ( in_array( $type, array( 'loss', 'sold', 'sale' ), true ) ? -(int) $e['qty'] : 0 );
	}
	return $live > 0;
}

/** The water a group stands in now ('b5', 's3'). */
function inv_water_now( $s, array $row ) {
	$tank = $s->tank( (int) $row['tank_id'] );
	if ( ! $tank ) {
		return '';
	}
	return Layout::is_slot( $tank ) ? ( ! empty( $tank['setup']['id'] ) ? 's' . (int) $tank['setup']['id'] : '' ) : 'b' . (int) $tank['building_id'];
}

/**
 * Put the stored option back as it was before a read on a copy: an option that was not there yet is taken away
 * again (written back as false, a later first read could never add it — the install day would move every day).
 */
function inv_put_option( $keep ) {
	if ( false === $keep || null === $keep ) {
		delete_option( Missed::OPTION );
	} else {
		update_option( Missed::OPTION, $keep );
	}
}

/**
 * ROUND-5 J2, first half: what the missed-steps reads say about the judged groups, as a read of the same world with
 * the not-judged groups' stays (and their events) taken out says it. The stored option is put back after (that
 * read must write nothing the real one sees).
 */
function inv_without( $s, $day, array $gone ) {
	$keep  = get_option( Missed::OPTION, null );
	$c     = unserialize( serialize( $s ) );
	foreach ( $gone as $stay ) {
		unset( $c->stays[ (int) $stay ] );
	}
	foreach ( $c->events as $eid => $e ) {
		if ( in_array( (int) ( $e['stay_id'] ?? 0 ), array_map( 'intval', $gone ), true ) ) {
			unset( $c->events[ $eid ] );
		}
	}
	$m = m( $c, $day );
	inv_put_option( $keep );
	return $m;
}

/** What a read says about one group: its shift, hold, finish, To do steps, walks and the lines naming it (ids). */
function inv_about( array $m, $g ) {
	$walks = array();
	foreach ( (array) $m['waters'] as $w => $water ) {
		foreach ( (array) ( $water['courses'] ?? array() ) as $med => $run ) {
			if ( isset( $run['per_group'][ $g ] ) ) {
				$x                     = $run['per_group'][ $g ];
				$walks[ $w . '|' . $med ] = array( $x['state'], $x['next_due'], counted( $x ), $x['shift'] );
			}
		}
	}
	return array(
		'shift'    => $m['shift'][ $g ] ?? null,
		'held'     => in_array( (int) $g, array_map( 'intval', (array) $m['held'] ), true ),
		'finished' => $m['finished'][ $g ] ?? null,
		'steps'    => $m['todo_steps'][ $g ] ?? null,
		'walks'    => $walks,
		'lines'    => inv_named( $m, $g ),
	);
}

/** Each group's share of a room read: its card (the occupant record) and its tank's To do lines. */
function inv_shares( array $room, array $ids ) {
	$out = array();
	foreach ( (array) $room['tanks'] as $tank ) {
		foreach ( (array) ( $tank['occupants'] ?? array() ) as $occ ) {
			if ( in_array( (int) $occ['id'], array_map( 'intval', $ids ), true ) ) {
				$todo = array_values( array_filter( (array) ( $tank['todo'] ?? array() ), static function ( $item ) use ( $occ ) {
					return (int) ( $item['stay_id'] ?? 0 ) === (int) $occ['id'];
				} ) );
				$out[ (int) $occ['id'] ] = array( $occ, $todo );
			}
		}
	}
	return $out;
}

/** A temporary tank's To do blocks of the room ('temp' blocks), as drawn. */
function inv_temp_blocks( $s, $day ) {
	global $settings, $protocols;
	$out = array();
	foreach ( (array) ( $s->room( $day, $settings, $protocols )['todo']['blocks'] ?? array() ) as $b ) {
		if ( 'temp' === $b['type'] ) {
			$out[] = $b;
		}
	}
	return $out;
}

/**
 * J6: what a move between two tanks of one building may not change — the lines (ids, kinds, due days, groups,
 * members, the words with tank numbers left out, the answers offered), shifts, holds, finishes, To do steps, moves,
 * the count and the Not checked list.
 */
function inv_j6_view( array $m, $day ) {
	global $settings;
	$items = array();
	foreach ( $m['items'] as $item ) {
		$groups  = array_map( 'intval', (array) $item['groups'] );
		sort( $groups ); // (The order the groups are listed in follows the tanks: not part of the line.)
		$members = $item['members'] ?? null;
		if ( is_array( $members ) ) {
			ksort( $members );
		}
		// The words name each group with its tank, in the order of the tanks: the tank numbers and that order left out.
		$words = explode( ' ', str_replace( array( '511', '512', '513', '611', '621' ), '#', (string) $item['text'] ) );
		sort( $words );
		$items[] = array( $item['id'], $item['kind'], $item['due'] ?? '', $groups, $members, implode( ' ', $words ), array_column( Missed::offers( $item, $day, $settings ), 'verb' ) );
	}
	$out = array( 'items' => $items, 'count' => $m['count'] );
	foreach ( array( 'shift', 'held', 'finished', 'todo_steps', 'moves' ) as $part ) {
		$out[ $part ] = (array) $m[ $part ];
		'held' === $part ? sort( $out[ $part ] ) : ksort( $out[ $part ] );
	}
	$out['not_checked'] = array_column( (array) $m['not_checked'], 'id' );
	sort( $out['not_checked'] );
	return $out;
}

/** One random world, checked every morning. */
function inv_world( $seed ) {
	global $settings, $protocols, $fk;
	mt_srand( $seed );
	// ROUND-6: six worlds in ten are "plain" — what the owner does: each Spa building holds one batch (one to four
	// groups with one QT start) from its QT start to the bath, moves only between tanks of one building; steps skipped,
	// typed in late, answered and taken back, a QT start moved, the schedule and a medication's numbers changed, the
	// finish tick switched, the install day mid-run, a past order still in the building, the next batch after the
	// first one's planned days.
	$plain   = 6 > $seed % 10;
	$install = $plain && 0 === mt_rand( 0, 3 ) ? mt_rand( 3, 6 ) : 0; // 0.46.39 installed on this day (0: before the world)
	$since   = $install > 0 ? d( $install ) : d( -2 );
	if ( $install > 0 ) {
		delete_option( Missed::OPTION );
	} else {
		update_option( Missed::OPTION, array( 'since' => $since ) );
	}
	$protocols = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $GLOBALS['inv_protocols'] );
	$s        = new Lines_Store();
	$s->clock = d( -2 ) . ' 07:00:00';
	$perfect  = 0 === $seed % 8;
	$p        = $perfect ? 1.0 : 0.86;
	$p_cu1    = $perfect ? 1.0 : 0.75;
	$p_move   = $perfect ? 0.0 : ( mt_rand( 0, 99 ) < 30 ? 0.35 : 0.14 );
	$use_temp = ! $plain && ! $perfect && mt_rand( 0, 99 ) < 30 && 1 === $seed % 4; // (ROUND-5 B: three worlds in four judged only)
	$p_rule   = $plain && ! $perfect ? ( INV_HOT ? 0.12 : 0.03 ) : 0.0; // a medication's numbers, or the finish tick, changed in Settings
	// Building 600 on its own schedule in some worlds (runs and a copper start that Building 500's 14 Day CM has
	// not, or none): a group moved between them is judged on the schedule of each day's water.
	$b6 = array( '', '', '14 Day CF', 'CQ', 'Trifecta' )[ mt_rand( 0, 4 ) ];
	if ( '' !== $b6 ) {
		inv_b6( $s, $b6 );
	}
	// Real changes (round 4): in some worlds a building's schedule or a template really changes now and then — for
	// good, back the same day (a page read in between or not), or back three days later. The temporary tank on any
	// schedule, set up on one of the first days.
	$p_sched  = $perfect ? 0.0 : ( INV_HOT ? 0.45 : ( mt_rand( 0, 99 ) < 45 ? 0.12 : 0.0 ) );
	$tank_tpl = array( '14 Day CM', '14 Day CM', '14 Day CF', 'CQ', 'Trifecta' )[ mt_rand( 0, 4 ) ];
	$tank_on  = $use_temp ? mt_rand( 1, 4 ) : 0;
	$undo     = array(); // day => [ 'b', bid, template ] | [ 't', name ]
	$changed  = '';      // the day of a real change since yesterday's morning ('' none)
	$morning  = array(); // day => [ building, schedule ] changed before that morning's To do
	$finished = array(); // stay => the Clean Room day it showed the morning it was first seen finished
	$finished_on = array(); // stay => the morning it was first seen finished
	$named    = array(); // stay => [ line id => true ] of every line that named it
	$where_was = array(); // stay => tank number yesterday morning
	$tank_was  = '';      // the temporary tank's first treatment day yesterday morning
	$scheds   = array(); // water => [ [ from, steps ] ] (inv_log_scheds())
	$GLOBALS['inv_day_scheds'] = array(); // inv_note(): every schedule each Spa building had, with its day
	$redosed_ever = array(); // groups a late dose was logged for by an answer (a finished group's day may move back)
	$GLOBALS['inv_chg'] = array(); // building => [ day, … ]: one entry per change of its schedule's steps, a run's numbers or the finish tick
	$moved    = array(); // stay => [ 'to' => day, 'on' => morning, 'bid' => building, 'ok' => true | false, 'old' => line ids ] (I11, the one-day move)
	$held_was = array(); // stay => true: held on yesterday's morning (I11, R13: a hold that APPEARS with the move)

	$plan = array();
	$n    = mt_rand( 2, 4 );
	for ( $k = 0; $k < $n; $k++ ) {
		$enter  = mt_rand( 1, 8 );
		$tank   = $use_temp && 0 === $k ? 901 : array( 511, 512, 513, 611, 621 )[ mt_rand( 0, 4 ) ];
		$plan[] = array(
			'enter' => $enter,
			'typed' => 901 !== $tank && ! $perfect && mt_rand( 0, 99 ) < 20 ? $enter + mt_rand( 1, 3 ) : $enter,
			'tank'  => $tank,
			'name'  => array( 'Test Goby', 'Test Blenny', 'Test Wrasse', 'Test Tang' )[ $k ],
		);
	}
	if ( $plain || 1 !== $seed % 4 ) {
		// ROUND-5 B: three worlds in four keep every Spa building's groups on one day in (no group comes into a quarantine
		// already running when it comes in), so the Spa rules keep being exercised with judged groups only.
		$first = array();
		foreach ( $plan as $k => $pg ) {
			$b                    = 901 === $pg['tank'] ? 9 : intdiv( $pg['tank'], 100 );
			$first[ $b ]          = $first[ $b ] ?? $pg['enter'];
			$plan[ $k ]['typed'] += $first[ $b ] - $pg['enter'];
			$plan[ $k ]['enter']  = $first[ $b ];
		}
	}
	// ROUND-5 J4: in every fifth world a past order (ROUND-4 A1): in a Spa since 23 days before the install day (its
	// bath and move day, day 16, came 9 days before it), typed in on the first day, nothing of it ever logged.
	if ( 0 === $seed % 5 && ( $plain || 1 === $seed % 4 ) ) {
		$plan[] = array(
			'enter' => -24,
			'typed' => 1,
			'tank'  => 0 === intdiv( $seed, 5 ) % 2 ? 511 : 611,
			'name'  => 'Test Chromis',
		);
	}
	if ( $plain && mt_rand( 0, 99 ) < 40 ) {
		// The next batch into a building, after the first one's planned days there (its day 17 or later).
		$k      = mt_rand( 0, count( $plan ) - 1 );
		$after  = $plan[ $k ]['enter'] + 16 + mt_rand( 0, 3 );
		$b      = intdiv( $plan[ $k ]['tank'], 100 );
		if ( $plan[ $k ]['enter'] > 0 && $after <= INV_DAYS - 2 ) {
			$plan[] = array(
				'enter' => $after,
				'typed' => $after,
				'tank'  => 5 === $b ? 513 : 621,
				'name'  => 'Test Damsel',
			);
		}
	}

	$where      = array(); // stay => tank number
	$todo_shown = array(); // day => water => the labels its To do showed ('#test' for a copper reading)
	$why_prev   = array(); // stay => judged()'s answer yesterday morning
	$starts_was = null;    // stay => its QT start (else Received) yesterday morning (J5)
	$lines_was  = array(); // stay => its timeline yesterday morning (J5)
	$nc_was     = array(); // the Not checked list yesterday morning (J5)
	$ever_held  = array();
	$ended     = array(); // stay => true once a copper-start answer other than "later" was accepted
	$answered  = array(); // "stay|kind|due" of run lines answered Not done
	$asked     = array(); // ids answered today
	$yesterday = array(); // one-day lines listed this morning: id => item
	$run_was   = array(); // "stay|med" => the id of the run line that covered it this morning
	$logs_was  = 0;
	$held_was  = array();
	$qt_was    = array();
	$reset     = '';
	$fenced    = false;   // something that moves the alert line was pressed (or a hold ended) since yesterday
	$renumbered = array(); // medication => true: its numbers changed in Settings since yesterday (a run follows them)
	$copper_by = false;   // an answer since yesterday wrote copper on a past day (it may start another group too)
	$redosed   = array(); // groups whose run an answer since yesterday logged a dose for (their finish may move back)
	for ( $n = 1; $n <= INV_DAYS; $n++ ) {
		$day      = d( $n );
		$s->clock = $day . ' 07:00:00';
		// Groups typed in today (some days after they came).
		foreach ( $plan as $k => $pg ) {
			if ( $pg['typed'] !== $n ) {
				continue;
			}
			$in = d( $pg['enter'] );
			if ( 901 === $pg['tank'] ) {
				inv_setup( $s, $in, $tank_tpl );
			}
			$s->clock = $day . ' 07:40:00';
			$id       = $s->create_stay( array( 'species' => $pg['name'], 'checkin_date' => $in, 'tank_id' => tank_id( $s, $pg['tank'] ) ) );
			$s->record_event( $id, array( 'type' => 'arrival', 'qty' => 3, 'to_tank_id' => tank_id( $s, $pg['tank'] ), 'event_at' => Store::site_noon_utc( $in ) ), $in, $settings );
			$where[ $id ] = $pg['tank'];
			inv_trace( "$day typed group $id into {$pg['tank']}, in on $in" );
			if ( $pg['typed'] > $pg['enter'] && mt_rand( 0, 1 ) ) {
				// The copper of its first day went in and is typed now, on its day.
				log_on( $s, (int) $s->tank_by_number( $pg['tank'] )['building_id'], $in, 'dose', Protocol::dose_text( 'copper', 30, 'ml' ), 30 );
				$copper_by = true; // It may start another group of that water on that day too.
			}
		}

		if ( $tank_on === $n ) {
			inv_setup( $s, $day, $tank_tpl );
		}
		if ( isset( $morning[ $n ] ) ) {
			// A change made before the morning's To do is drawn; another schedule follows that evening (FUZZ-5 FR, seed
			// 52912; the next morning reads the schedule the day ended on — ROUND-6D D6).
			inv_sched( $s, $morning[ $n ][0], $morning[ $n ][1], $day, '06:30:00' );
			inv_mark_change( $day, array( $morning[ $n ][0] ) );
			$changed = $day;
			inv_trace( "$day morning: building {$morning[ $n ][0]} → '{$morning[ $n ][1]}'" );
		}
		inv_log_scheds( $s, $day, $scheds );
		$pre = $install > $n; // 0.46.38 still runs: nothing of the missed steps is read; the day's work and moves only.
		$s->missed_off = $pre;
		if ( ! $pre ) {

		// ---- The morning: what every screen shows.
		$read_steps = array(); // building => its schedule as this morning read it (D6.3)
		foreach ( array( 5, 6 ) as $bid ) {
			$read_steps[ $bid ] = Protocol::steps_for( $s->buildings[ $bid ], $protocols );
		}
		$rule_today = false;
		$m          = m( $s, $day );
		inv_trace( "$day held " . json_encode( $m['held'] ) . ' lines ' . json_encode( inv_ids( $m ) ) );
		$places = inv_places( $s, $day );
		$ids    = inv_ids( $m );
		if ( count( $ids ) !== count( array_unique( $ids ) ) ) {
			inv_break( 'I2', "seed $seed $day: " . json_encode( $ids ) );
		}
		if ( $places['desk'] !== $ids || $places['phone'] !== $ids ) {
			inv_break( 'places', "seed $seed $day: room " . json_encode( $ids ) . ' desk ' . json_encode( $places['desk'] ) . ' phone ' . json_encode( $places['phone'] ) );
		}
		if ( $perfect && $m['count'] > 0 ) {
			inv_break( 'I8', "seed $seed $day: " . json_encode( texts( $m ) ) );
		}
		$open = array();
		foreach ( array_keys( $where ) as $id ) {
			if ( inv_in_qt( $s, $id, $day ) ) {
				$open[ $id ] = true;
			}
		}

		// ROUND-5 S1–S4 (J1–J4): only judged groups are judged. I1–I11 below check the judged groups (the S3 exemption: a
		// group that went into a temporary tank leaves every line that named only it).
		$why_not = array();
		foreach ( array_keys( $where ) as $id ) {
			$why_not[ $id ] = inv_judged( $s, $id, $day, $scheds );
			if ( '' !== $why_not[ $id ] ) {
				unset( $open[ $id ] );
			}
		}
		foreach ( $why_not as $id => $why ) {
			if ( in_array( $why, array( 'tank', 'moved', 'join' ), true ) ) {
				$GLOBALS['INV_WORLD_KIND'][ $seed ][ $why ] = true;
			}
			if ( '' === $why ) {
				$GLOBALS['INV_WORLD_KIND'][ $seed ]['judged'][ $id ] = true;
			}
			if ( '' === $why || 'gone' === $why ) {
				continue;
			}
			$kind = 'past' === $why ? 'J4' : 'J1';
			foreach ( $m['items'] as $item ) {
				$members = 'copper_start' === $item['kind'] ? (array) ( $item['members'] ?? array() ) : array_keys( (array) ( $item['members'] ?? array() ) ); // (A held line lists its members; a run line keys them.)
				if ( in_array( (int) $id, array_map( 'intval', (array) $item['groups'] ), true ) || in_array( (string) $id, array_map( 'strval', $members ), true ) ) {
					inv_break( $kind, "seed $seed $day: not judged ($why) group $id named by {$item['id']}" );
				}
			}
			foreach ( array( 'shift', 'shift_why', 'finished', 'todo_steps', 'moves' ) as $part ) {
				if ( isset( $m[ $part ][ $id ] ) ) {
					inv_break( $kind, "seed $seed $day: not judged ($why) group $id has $part" );
				}
			}
			if ( in_array( (int) $id, array_map( 'intval', (array) $m['held'] ), true ) ) {
				inv_break( $kind, "seed $seed $day: not judged ($why) group $id held" );
			}
		}
		foreach ( $m['items'] as $item ) {
			if ( 0 === strpos( (string) $item['water'], 's' ) || 0 === strpos( (string) ( $item['at'] ?? '' ), 's' ) ) {
				inv_break( 'J1', "seed $seed $day: a line of a temporary tank: {$item['id']}" );
			}
		}
		if ( ! empty( $m['water_steps'] ) ) {
			inv_break( 'J1', "seed $seed $day: a temporary tank's steps worked out by the missed-steps code" );
		}
		// J3: the Not checked list = the groups not judged because of a tank whose quarantine still runs (in quarantine
		// water, 0.46.38's own bath / move day not passed).
		$want = array();
		foreach ( $why_not as $id => $why ) {
			if ( in_array( $why, array( 'tank', 'moved', 'join' ), true ) && inv_in_qt( $s, $id, $day ) ) {
				$plain = inv_finish( $s, array( 'shift' => array() ), $id, $day );
				if ( '' === $plain || strcmp( $day, $plain ) <= 0 ) {
					$want[] = (int) $id;
				}
			}
		}
		$got = array_map( 'intval', array_column( (array) ( $m['not_checked'] ?? array() ), 'id' ) );
		sort( $want );
		sort( $got );
		if ( $want !== $got ) {
			inv_break( 'J3', "seed $seed $day: Not checked " . json_encode( $got ) . ', the model says ' . json_encode( $want ) );
		}
		// J5 (ROUND-6 D3): with every QT start as it was yesterday morning, a verdict of tank / moved / join never goes
		// back to judged, whatever left, closed, died or was changed in Settings; a judged group becomes not judged
		// only by its own move. (The verdict is the model's; J1–J3 hold the code to it.)
		$starts = array();
		foreach ( array_keys( $s->stays ) as $id ) {
			$row           = $s->stay( (int) $id, $day, $settings );
			$starts[ $id ] = $row ? (string) ( $row['qt_start_date'] ?: $row['checkin_date'] ) : '';
		}
		$lines = array();
		foreach ( array_keys( $why_not ) as $id ) {
			$lines[ $id ] = json_encode( inv_timeline( $s, (int) $id, $day ) );
		}
		if ( null !== $starts_was && $starts_was === $starts ) {
			foreach ( $why_not as $id => $why ) {
				$was = $why_prev[ $id ] ?? null;
				if ( in_array( $was, array( 'tank', 'moved', 'join' ), true ) && '' === $why ) {
					inv_break( 'J5', "seed $seed $day: group $id judged again (was $was)" );
				}
				if ( '' === $was && in_array( $why, array( 'tank', 'moved', 'join' ), true ) && ( $lines_was[ $id ] ?? '' ) === $lines[ $id ] ) {
					inv_break( 'J5', "seed $seed $day: group $id not judged ($why) without a move of its own" );
				}
			}
			// The code's side: a group on the Not checked list yesterday stays on it while its quarantine runs by
			// 0.46.38's own day (VERIFY-5C M1: a group leaving or closing took it off).
			$now_nc = array_map( 'intval', array_column( (array) ( $m['not_checked'] ?? array() ), 'id' ) );
			foreach ( $nc_was as $id ) {
				$plain_day = inv_finish( $s, array( 'shift' => array() ), $id, $day );
				if ( ! in_array( (int) $id, $now_nc, true ) && inv_in_qt( $s, $id, $day ) && ( '' === $plain_day || strcmp( $day, $plain_day ) <= 0 ) ) {
					inv_break( 'J5', "seed $seed $day: group $id off the Not checked list, its quarantine still running" );
				}
			}
		}
		$nc_was     = array_map( 'intval', array_column( (array) ( $m['not_checked'] ?? array() ), 'id' ) );
		$starts_was = $starts;
		$lines_was  = $lines;
		// J6: a move between two tanks of one building changes no line, id, answer, shift, finish or count (the same
		// read with the move, on a copy, against the read without it).
		if ( mt_rand( 0, 99 ) < 30 ) {
			$cands = array();
			foreach ( $where as $id => $at ) {
				if ( inv_in_qt( $s, $id, $day ) && 901 !== (int) $at ) {
					$cands[] = $id;
				}
			}
			if ( $cands ) {
				$id   = $cands[ mt_rand( 0, count( $cands ) - 1 ) ];
				$from = (int) $where[ $id ];
				$own  = $from >= 600 ? array_values( array_diff( array( 611, 621 ), array( $from ) ) ) : array_values( array_diff( array( 511, 512, 513 ), array( $from ) ) );
				$to   = $own[ mt_rand( 0, count( $own ) - 1 ) ];
				$keep = get_option( Missed::OPTION );
				$c    = clone $s;
				$c->clock = $day . ' 07:30:00';
				$c->record_event( (int) $id, array( 'type' => 'move', 'from_tank_id' => tank_id( $c, $from ), 'to_tank_id' => tank_id( $c, $to ), 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
				$mc = m( $c, $day );
				inv_put_option( $keep );
				if ( inv_j6_view( $m, $day ) !== inv_j6_view( $mc, $day ) ) {
					$v0   = inv_j6_view( $m, $day );
					$v1   = inv_j6_view( $mc, $day );
					$diff = array();
					foreach ( $v0 as $k => $v ) {
						if ( $v1[ $k ] !== $v ) {
							$diff[ $k ] = array( $v, $v1[ $k ] );
						}
					}
					inv_break( 'J6', "seed $seed $day: group $id $from → $to: " . substr( json_encode( $diff ), 0, 700 ) );
				}
			}
		}
		// J2: the judged groups read the same with the not-judged groups' stays taken out; a temporary tank's To do is
		// what the To do builds with the missed-steps code switched off.
		$gone = array_keys( array_filter( $why_not, static function ( $why ) {
			return '' !== $why && 'gone' !== $why;
		} ) );
		if ( $gone && $open ) {
			$mw = inv_without( $s, $day, $gone );
			foreach ( array_keys( $open ) as $id ) {
				if ( inv_about( $m, $id ) !== inv_about( $mw, $id ) ) {
					inv_break( 'J2', "seed $seed $day: group $id reads otherwise without the not-judged groups: " . substr( json_encode( array( inv_about( $m, $id ), inv_about( $mw, $id ) ) ), 0, 700 ) );
				}
			}
		}
		// D4 (ROUND-6): a group not judged reads as 0.46.38 — also in a Spa building it shares with judged groups: its
		// share of the To do (its tank's To do lines), its day number, bath / move day, card and past-due lines are
		// what the room shows with the missed-steps code switched off.
		$share = array_keys( array_filter( $why_not, static function ( $why ) {
			return '' !== $why && 'gone' !== $why;
		} ) );
		if ( $share ) {
			$keep_o = get_option( Missed::OPTION );
			$on     = inv_shares( $s->room( $day, $settings, $protocols ), $share );
			$s->missed_off = true;
			$off    = inv_shares( $s->room( $day, $settings, $protocols ), $share );
			$s->missed_off = false;
			inv_put_option( $keep_o );
			foreach ( $share as $id ) {
				if ( ( $on[ $id ] ?? null ) !== ( $off[ $id ] ?? null ) ) {
					inv_break( 'J2', "seed $seed $day: not judged ({$why_not[ $id ]}) group $id reads otherwise than 0.46.38: " . substr( json_encode( array( $on[ $id ] ?? null, $off[ $id ] ?? null ) ), 0, 700 ) );
				}
			}
		}
		if ( ! empty( $s->tank_by_number( 901 )['setup'] ) ) {
			$with      = inv_temp_blocks( $s, $day );
			$s->missed_off = true;
			$without   = inv_temp_blocks( $s, $day );
			$s->missed_off = false;
			if ( $with !== $without ) {
				inv_break( 'J2', "seed $seed $day: the temporary tank's To do differs from 0.46.38's" );
			}
		}

		// I12 (ROUND-5 S6.5): a one-day line is about a step the To do of its water showed on its day.
		foreach ( $m['items'] as $item ) {
			if ( ! in_array( $item['kind'], array( 'step', 'copper_test', 'copper_step' ), true ) || ! isset( $todo_shown[ $item['due'] ] ) ) {
				continue;
			}
			$want = 'copper_test' === $item['kind'] ? '#test' : (string) $item['step'];
			if ( ! in_array( $want, (array) ( $todo_shown[ $item['due'] ][ (string) $item['at'] ] ?? array() ), true ) ) {
				inv_break( 'I12', "seed $seed $day: {$item['id']} — never on that day's To do of {$item['at']}" );
			}
		}

		// I1: every broken (or red last-day) run not answered is in exactly one line of its kind.
		foreach ( (array) $m['waters'] as $w => $water ) {
			foreach ( (array) ( $water['courses'] ?? array() ) as $med => $run ) {
				foreach ( (array) $run['per_group'] as $stay => $walk ) {
					$red = 'broken' === $walk['state'] || ( 'last_day' === $walk['state'] && ( ! empty( $run['rule']['late_red'] ) || '' === (string) $walk['last'] ) );
					if ( ! $red || ! isset( $open[ $stay ] ) || ( '' !== $reset && strcmp( (string) $walk['last_ok'], $reset ) < 0 ) ) {
						continue;
					}
					if ( isset( $answered[ $stay . '|' . $walk['state'] . '|' . $walk['next_due'] ] ) ) {
						continue;
					}
					$qt_row = $s->stay( (int) $stay, $day, $settings );
					if ( 0 === strpos( (string) $w, 'b' ) && ! inv_run_shown( $w, $med, (string) $walk['next_due'], 'broken' === $walk['state'] ? (string) $walk['last_ok'] : Replay::add_days( $day, -1 ), $qt_row ? (string) $qt_row['qt_start_date'] : '' ) ) {
						continue; // No To do of those days could show the dose (S6.5): never listed (A34).
					}
					$cover = 0;
					foreach ( $m['items'] as $item ) {
						if ( 'run' === $item['kind'] && $med === $item['med'] && in_array( (int) $stay, array_map( 'intval', $item['groups'] ), true ) && 0 === strpos( $item['subject'], 'broken' === $walk['state'] ? 'broken:' : 'course:' ) ) {
							$cover++;
						}
					}
					if ( 1 !== $cover ) {
						inv_break( 'I1', "seed $seed $day: group $stay $med {$walk['state']} due {$walk['next_due']} covered by $cover lines: " . json_encode( texts( $m ) ) );
					}
				}
			}
		}

		// I5: a held group is in exactly one line, every day, until answered; never held again after an answer.
		foreach ( (array) $m['held'] as $stay ) {
			$ever_held[ $stay ] = true;
			if ( isset( $ended[ $stay ] ) ) {
				inv_break( 'I5-again', "seed $seed $day: group $stay held again after its answer" );
			}
			$cover = 0;
			foreach ( $m['items'] as $item ) {
				$cover += 'copper_start' === $item['kind'] && in_array( (int) $stay, array_map( 'intval', $item['groups'] ), true ) ? 1 : 0;
			}
			if ( 1 !== $cover ) {
				inv_break( 'I5-lines', "seed $seed $day: held group $stay in $cover lines" );
			}
		}
		foreach ( $held_was as $stay => $true ) {
			$stay_row = $s->stay( (int) $stay, $day, $settings );
			$waiting  = $stay_row && strcmp( (string) $stay_row['qt_start_date'], $day ) >= 0;
			// A group in the temporary tank runs on the tank's own clock (the owner's rule): the tank's start is its.
			// (Held by the temporary tank's own clock yesterday — in it, or in it then: the owner's rule.)
			if ( ! in_array( (int) $stay, array_map( 'intval', $m['held'] ), true ) && ! isset( $ended[ $stay ] ) && isset( $open[ $stay ] ) && ! $waiting && ! $copper_by && 901 !== (int) $where[ $stay ] && 901 !== (int) ( $where_was[ $stay ] ?? 0 ) ) {
				inv_break( 'I5-ended', "seed $seed $day: group $stay no longer held, no answer" );
			}
		}

		// I9 (held): a group not held yesterday is not held today, unless its QT start is new (an answer moved it, or it
		// was typed in since) — a real schedule change above all never holds a group whose QT start was before it.
		foreach ( (array) $m['held'] as $stay ) {
			$row = $s->stay( (int) $stay, $day, $settings );
			// (The temporary tank's first treatment day moved by an answer: the tank's own clock, the owner's rule.)
			// (In the temporary tank yesterday: its hold was the tank's clock's then — the owner's rule —, its own from today.)
			$tank_moved = 901 === (int) ( $where_was[ $stay ] ?? 0 ) || ( 901 === (int) ( $where[ $stay ] ?? 0 ) && $tank_was !== (string) ( $s->tank_by_number( 901 )['setup']['start_date'] ?? '' ) );
			$day_one    = (string) ( $row['qt_start_date'] ?? '' ); // In the temporary tank: the later of it and the tank's first day.
			$day_one    = 901 === (int) ( $where[ $stay ] ?? 0 ) && strcmp( (string) ( $s->tank_by_number( 901 )['setup']['start_date'] ?? '' ), $day_one ) > 0 ? (string) $s->tank_by_number( 901 )['setup']['start_date'] : $day_one;
			// (Not judged yesterday — it came into a running quarantine by the QT starts then: another group's QT start
			// moved later by an answer can make it the first one there, judged from today.)
			$joined_was = 'join' === (string) ( $why_prev[ $stay ] ?? '' );
			if ( isset( $qt_was[ $stay ] ) && ! isset( $held_was[ $stay ] ) && $row && ! $tank_moved && ! $joined_was && $qt_was[ $stay ] === (string) $row['qt_start_date'] && strcmp( $day_one, Replay::add_days( $day, -1 ) ) < 0 ) {
				inv_break( 'I9-held', "seed $seed $day: group $stay held, not held yesterday" . ( '' !== $changed ? " (schedule changed $changed)" : '' ) );
			}
		}

		// I10: a line names a group only for a day it stood in the water the line is about, on or after its QT start.
		foreach ( $m['items'] as $item ) {
			if ( 'copper_start' === $item['kind'] ) {
				continue; // A held group: its own QT start (I5).
			}
			$due_of = array();
			foreach ( (array) $item['groups'] as $stay ) {
				$due_of[ (int) $stay ] = (string) $item['due'];
			}
			foreach ( (array) ( $item['members'] ?? array() ) as $member => $due ) {
				if ( ctype_digit( (string) $member ) ) {
					$due_of[ (int) $member ] = (string) $due;
				}
			}
			foreach ( $due_of as $stay => $due ) {
				$row  = $s->stay( (int) $stay, $day, $settings );
				$line = inv_timeline( $s, (int) $stay, $day );
				$was  = Missed::water_on( $line, $due );
				$ok   = $row && strcmp( $due, (string) $row['qt_start_date'] ) >= 0 && '' !== $was;
				if ( $ok && 'run' !== $item['kind'] ) {
					// A one-day step: a water it stood in that day (round 5: a move day is judged in the morning's water).
					$ok = in_array( (string) ( $item['at'] ?? $item['water'] ), Missed::waters_on( $line, $due ), true );
				}
				if ( $ok && 'run' === $item['kind'] ) {
					// A run's fact: the water it stood in that day had that run on its schedule then.
					$ok = inv_has_run( $scheds, $was, $due, (string) $item['med'] );
				}
				if ( ! $ok ) {
					inv_break( 'I10', "seed $seed $day: {$item['id']} names group $stay, due $due, it stood in '$was'" . ( $row ? ', QT start ' . $row['qt_start_date'] : '' ) );
				}
			}
		}
		$why_prev = $why_not;

		// I11: a finished group's Clean Room day stays the day it finished, it is judged again for nothing, and no new
		// line names it for a day after it.
		foreach ( array_keys( $open ) as $stay ) {
			$fin   = inv_finish( $s, $m, $stay, $day );
			inv_trace( "$day group $stay finish $fin shift " . ( $m['shift'][ $stay ] ?? '-' ) . ' in ' . ( $where[ $stay ] ?? '' ) . ( getenv( 'FH_INV_WALKS' ) ? ' ' . json_encode( array_map( static function ( $w ) use ( $stay ) { $out = array(); foreach ( (array) $w['courses'] as $med => $r ) { if ( isset( $r['per_group'][ $stay ] ) ) { $x = $r['per_group'][ $stay ]; $out[ $med ] = $x['state'] . ' ' . $x['next_due'] . ' ' . counted( $x ) . ' sh' . $x['shift']; } } return $out; }, (array) $m['waters'] ) ) : '' ) );
			$lines = inv_named( $m, $stay );
			if ( isset( $finished[ $stay ] ) && ! isset( $redosed_ever[ $stay ] ) ) {
				// ROUND-6E R7 amended: the day stays the same every later morning; only when the building's schedule was
				// changed two times or more after it may it move ONE day later, once (inv_judge_move()) — never back, never
				// two days, never again after that, never with a line or a hold that APPEARS with it (R13: a line first
				// listed on the morning the move is first seen or on a later morning, a hold that was not there the
				// morning before; a line already listed before that morning, or a hold already there, is no fault of it).
				$held_now = in_array( (int) $stay, array_map( 'intval', (array) $m['held'] ), true );
				if ( isset( $moved[ $stay ] ) && false === $moved[ $stay ]['ok'] ) {
					if ( $fin !== $finished[ $stay ] ) {
						inv_break( 'I11', "seed $seed $day: finished group $stay shows $fin, it finished on {$finished[ $stay ]}" );
					}
				} elseif ( isset( $moved[ $stay ] ) ) {
					$quiet = array() === array_diff( $lines, $moved[ $stay ]['old'] ) && ! ( $held_now && empty( $held_was[ $stay ] ) );
					if ( $fin !== $moved[ $stay ]['to'] || ! $quiet ) {
						inv_break( 'I11', "seed $seed $day: finished group $stay shows $fin, it finished on {$finished[ $stay ]} and moved once to {$moved[ $stay ]['to']}" . ( $quiet ? '' : ' (with a new line or a hold)' ) );
					}
				} elseif ( $fin !== $finished[ $stay ] ) {
					$old            = array_map( 'strval', array_keys( (array) ( $named[ $stay ] ?? array() ) ) ); // Listed before this morning.
					$quiet          = array() === array_diff( $lines, $old ) && ! ( $held_now && empty( $held_was[ $stay ] ) );
					$moved[ $stay ] = inv_judge_move( $seed, $stay, $day, $fin, (int) floor( (int) ( $where[ $stay ] ?? 0 ) / 100 ), $finished[ $stay ], $quiet );
					$moved[ $stay ]['old'] = $old;
				}
				if ( ! isset( $m['finished'][ $stay ] ) ) {
					inv_break( 'I11', "seed $seed $day: finished group $stay ({$finished[ $stay ]}) is judged again" );
				}
				foreach ( $m['items'] as $item ) {
					// Judged for nothing after its finish day (the steps of that day itself are judged: R3Y).
					if ( in_array( (int) $stay, array_map( 'intval', (array) $item['groups'] ), true ) && ! isset( $named[ $stay ][ $item['id'] ] ) && strcmp( (string) $item['due'], $finished[ $stay ] ) > 0 ) {
						inv_break( 'I11', "seed $seed $day: finished group $stay ({$finished[ $stay ]}) named by a new line {$item['id']}" );
					}
				}
			}
			foreach ( $lines as $id ) {
				$named[ $stay ][ $id ] = true;
			}
			$held_was[ $stay ] = in_array( (int) $stay, array_map( 'intval', (array) $m['held'] ), true );
			// Finished as the room says it (judged for nothing more from that day).
			if ( ! isset( $finished[ $stay ] ) && isset( $m['finished'][ $stay ] ) ) {
				$finished[ $stay ]    = $fin;
				$finished_on[ $stay ] = $day;
				if ( $fin !== (string) $m['finished'][ $stay ] ) {
					inv_break( 'I11', "seed $seed $day: finished group $stay finished on {$m['finished'][ $stay ]}, shows $fin" );
				}
			}
		}

		// I1 (a run fact stays): a group's red run line of yesterday, not answered, is covered by a line of that
		// medication today — unless a dose of it was logged since in a water the group stood in, or it left quarantine.
		foreach ( $run_was as $k => $id ) {
			list( $stay, $med ) = explode( '|', $k );
			// (A late dose an answer logged re-reads the run: real doses are the record — the one exemption kept.)
			// (A medication's numbers changed since: the run in progress is read with them — A35, missed-settings-test 3.)
			if ( isset( $asked[ $id ] ) || $fenced || isset( $renumbered[ $med ] ) || isset( $redosed[ (int) $stay ] ) || ! isset( $open[ (int) $stay ] ) || array() !== inv_runs( $m, (int) $stay, $med ) ) {
				continue;
			}
			$dosed = false;
			$line  = inv_timeline( $s, (int) $stay, $day );
			foreach ( $s->logs as $lid => $row ) {
				$rday = substr( (string) $row['logged_at'], 0, 10 );
				if ( $lid > $logs_was && 'dose' === $row['kind'] && $med === Protocol::medication_key( (string) $row['note'] ) && in_array( inv_row_water( $s, $row ), Missed::waters_on( $line, $rday ), true ) ) {
					$dosed = true;
				}
			}
			if ( ! $dosed ) {
				inv_break( 'I1-stays', "seed $seed $day: $id (group $stay) vanished unanswered" );
			}
		}
		$run_was  = array();
		$logs_was = $s->logs ? max( array_keys( $s->logs ) ) : 0; // The rows written from here on (today's, or dated earlier).
		foreach ( $m['items'] as $item ) {
			if ( 'run' === $item['kind'] ) {
				foreach ( (array) $item['groups'] as $stay ) {
					$run_was[ (int) $stay . '|' . $item['med'] ] = $item['id'];
				}
			}
		}

		// I7: yesterday's one-day lines.
		foreach ( $yesterday as $id => $item ) {
			if ( null !== inv_line( $m, $id ) || isset( $asked[ $id ] ) || $fenced ) {
				continue;
			}
			$at    = (string) ( $item['at'] ?? $item['water'] );
			$gone  = true;
			foreach ( (array) $item['groups'] as $stay ) {
				$gone = $gone && ! isset( $open[ (int) $stay ] );
			}
			$logged = false;
			foreach ( $s->logs as $row ) {
				if ( inv_row_water( $s, $row ) === $at && ( 0 === strpos( (string) $row['logged_at'], $item['due'] ) || ( 'copper' === $row['kind'] && strcmp( substr( (string) $row['logged_at'], 0, 10 ), $item['due'] ) > 0 ) ) ) {
					$logged = true;
				}
			}
			$moved_day = false;
			foreach ( (array) $item['groups'] as $stay ) {
				$row       = $s->stay( (int) $stay, $day, $settings );
				$moved_day = $moved_day || ( $row && ( $qt_was[ $stay ] ?? '' ) !== (string) $row['qt_start_date'] );
			}
			foreach ( (array) $item['groups'] as $stay ) {
				$moved_day = $moved_day || isset( $redosed[ (int) $stay ] ); // A late dose logged: the steps after it moved.
			}
			if ( ! $gone && ! $logged && ! $moved_day && strcmp( $item['due'], Replay::add_days( $day, -Missed::LOOK_BACK ) ) >= 0 ) {
				inv_break( 'I7', "seed $seed $day: $id vanished unanswered" );
			}
		}
		$yesterday = array();
		foreach ( $m['items'] as $item ) {
			if ( in_array( $item['kind'], array( 'step', 'copper_test', 'copper_step' ), true ) ) {
				$yesterday[ $item['id'] ] = $item;
			}
		}
		$held_was = array_fill_keys( array_map( 'intval', $m['held'] ), true );
		$qt_was    = array();
		$where_was = $where;
		$tank_was  = (string) ( $s->tank_by_number( 901 )['setup']['start_date'] ?? '' );
		foreach ( array_keys( $where ) as $stay ) {
			$row             = $s->stay( (int) $stay, $day, $settings );
			$qt_was[ $stay ] = $row ? (string) $row['qt_start_date'] : '';
		}
		$asked     = array();
		$fenced    = false;
		$renumbered = array();
		$copper_by = false;
		$redosed   = array();
		$changed   = '';

		// ---- I3 / I4 on a copy of the store, for every line; then some answers for real.
		foreach ( $m['items'] as $item ) {
			// As the page now shows it (an answer kept for real a moment ago may have closed or changed it).
			$item = inv_line( m( $s, $day ), $item['id'] );
			if ( null === $item ) {
				continue;
			}
			$offers = Missed::offers( $item, $day, $settings );
			shuffle( $offers );
			$taken = null;
			$why   = array();
			foreach ( $offers as $offer ) {
				$keep_o = get_option( Missed::OPTION ); // A copy shares the site's options: what its reads write is undone.
				$c      = clone $s;
				$raw    = inv_raw( $item, $offer );
				$h0     = inv_hash( $c );
				$logs0  = array_keys( $c->logs );
				$r      = inv_press( $c, $day, $raw );
				if ( ! isset( $r['message'] ) ) {
					$why[] = $offer['verb'] . ': ' . (string) ( $r['error'] ?? '' );
					if ( inv_hash( $c ) !== $h0 ) {
						inv_break( 'I3-refused-wrote', "seed $seed $day {$item['id']} {$offer['verb']}: " . json_encode( $r ) );
					}
					inv_put_option( $keep_o );
					continue;
				}
				$taken = array( $offer, $raw );
				// I4: the rows it wrote.
				foreach ( array_diff( array_keys( $c->logs ), $logs0 ) as $lid ) {
					$row  = $c->logs[ $lid ];
					$rw   = inv_row_water( $c, $row );
					$rday = substr( (string) $row['logged_at'], 0, 10 );
					if ( 'note' === $row['kind'] ) {
						$ok = false;
						foreach ( (array) $item['groups'] as $stay ) {
							$ok = $ok || Missed::water_on( inv_timeline( $c, $stay, $day ), $day ) === $rw;
						}
						$ok = $ok || ( 0 === strpos( $rw, 's' ) && 0 === strpos( (string) $item['water'], 's' ) );
					} elseif ( in_array( $rw, array_keys( (array) ( $item['members'] ?? array() ) ), true ) || in_array( $rw, array_map( 'strval', (array) ( $item['members'] ?? array() ) ), true ) ) {
						$ok = true; // A temporary tank on its own clock: the line is the tank's (its treatment day 1).
					} else {
						$every = in_array( $item['kind'], array( 'run', 'copper_start' ), true );
						$ok    = $every;
						foreach ( (array) $item['groups'] as $stay ) {
							$stood = in_array( $rw, Missed::waters_on( inv_timeline( $c, $stay, $day ), $rday ), true );
							$ok    = $every ? $ok && $stood : $ok || $stood;
						}
					}
					if ( ! $ok ) {
						inv_break( 'I4', "seed $seed $day {$item['id']} {$offer['verb']}: row in $rw on $rday, groups " . json_encode( $item['groups'] ) );
					}
				}
				// I3: the line closed or changed; the same press again refused and nothing written.
				$again = inv_line( m( $c, $day ), $item['id'] );
				if ( null !== $again && Missed::sig( $again ) === Missed::sig( $item ) ) {
					inv_break( 'I3-still-open', "seed $seed $day {$item['id']} {$offer['verb']}" );
				}
				$h1 = inv_hash( $c );
				$r2 = inv_press( $c, $day, $raw );
				if ( isset( $r2['message'] ) || inv_hash( $c ) !== $h1 ) {
					inv_break( 'I3-twice', "seed $seed $day {$item['id']} {$offer['verb']}" );
				}
				inv_put_option( $keep_o );
				break;
			}
			if ( null === $taken ) {
				inv_break( 'I3-unanswerable', "seed $seed $day {$item['id']}: " . $item['text'] . ' — ' . implode( ' | ', $why ) );
				continue;
			}
			if ( mt_rand( 0, 99 ) < 35 ) {
				$now = inv_line( m( $s, $day ), $item['id'] );
				if ( null === $now ) {
					continue; // An earlier answer of today closed it too.
				}
				$raw = inv_raw( $now, $taken[0] );
				$r   = inv_press( $s, $day, $raw );
				inv_trace( "$day answered {$now['id']} " . json_encode( $raw ) . ' → ' . json_encode( $r ) );
				if ( isset( $r['message'] ) ) {
					$asked[ $item['id'] ] = true;
					foreach ( (array) ( $r['log_ids'] ?? array() ) as $lid ) {
						$row       = $s->logs[ (int) $lid ] ?? array();
						$copper_by = $copper_by || ( 'copper' === ( $row['kind'] ?? '' ) || ( 'dose' === ( $row['kind'] ?? '' ) && 'copper' === Protocol::medication_key( (string) $row['note'] ) ) );
						// A dose logged by an answer for an earlier day (a run's line, or a one-day step of a medication with a
						// run): real doses are the record, the run is read again from it.
						if ( 'dose' === ( $row['kind'] ?? '' ) && ! in_array( Protocol::medication_key( (string) ( $row['note'] ?? '' ) ), array( null, 'copper' ), true ) && ( 'run' === $item['kind'] || substr( (string) $row['logged_at'], 0, 10 ) < $day ) ) {
							foreach ( (array) $now['groups'] as $stay ) {
								$redosed[ (int) $stay ]      = true;
								$redosed_ever[ (int) $stay ] = true;
							}
							// The dose is a fact of its water: a group that came into that water after the dose's day
							// joins its rhythm from it (the late dose re-reads its days too — the same exemption).
							$rday = substr( (string) $row['logged_at'], 0, 10 );
							foreach ( array_keys( $open ) as $other ) {
								for ( $on = $rday; strcmp( $on, $day ) <= 0; $on = Replay::add_days( $on, 1 ) ) {
									if ( in_array( inv_row_water( $s, $row ), Missed::waters_on( inv_timeline( $s, (int) $other, $day ), $on ), true ) ) {
										$redosed[ (int) $other ]      = true;
										$redosed_ever[ (int) $other ] = true;
										break;
									}
								}
							}
						}
					}
					if ( 'copper_start' === $item['kind'] ) {
						foreach ( (array) $item['groups'] as $stay ) {
							if ( 'qt_later' !== $raw['verb'] ) {
								$ended[ (int) $stay ] = true;
							}
							unset( $held_was[ (int) $stay ] );
						}
					}
					if ( 'run' === $item['kind'] && 'skip' === $raw['verb'] ) {
						foreach ( (array) $now['groups'] as $stay ) {
							$seen = false;
							foreach ( (array) $m['waters'] as $water ) {
								$walk = $water['courses'][ $now['med'] ]['per_group'][ $stay ] ?? null;
								if ( null !== $walk ) {
									$answered[ $stay . '|' . $walk['state'] . '|' . $walk['next_due'] ] = true;
									$seen = true;
								}
							}
							if ( ! $seen ) {
								// Answered on a day no walk of the group is read (it reached its bath and move day): the line
								// itself says which dose (the answer is kept by it), for a walk read again later.
								$answered[ $stay . '|' . ( 0 === strpos( (string) $now['subject'], 'broken:' ) ? 'broken' : 'last_day' ) . '|' . $now['due'] ] = true;
							}
						}
					}
				}
			}
		}

		// ---- I6: the presses that change nothing, on a copy.
		if ( ! $perfect && $where && mt_rand( 0, 99 ) < 25 ) {
			$kinds  = array( 'template', 'schedule', 'button', 'bag', 'received', 'qtstart' );
			$kind   = $kinds[ mt_rand( 0, count( $kinds ) - 1 ) ];
			$stays  = array_keys( $where );
			$stay   = $stays[ mt_rand( 0, count( $stays ) - 1 ) ];
			$real   = mt_rand( 0, 99 ) < 40;
			$c      = $real ? $s : clone $s;
			$keep   = get_option( Missed::OPTION );
			$before = inv_facts( m( $c, $day ) );
			$row    = $c->stay( (int) $stay, $day, $settings );
			$c->clock = $day . ' 09:00:00';
			$keep_p = $protocols;
			$ids0   = inv_ids( m( $c, $day ) );
			if ( 'template' === $kind ) {
				inv_save_unchanged( $c, $day );
			} elseif ( 'schedule' === $kind ) {
				inv_change_back( $c, mt_rand( 0, 1 ) ? 5 : 6, $day, (bool) mt_rand( 0, 1 ) );
			} elseif ( 'button' === $kind ) {
				$o          = Missed::option();
				$o['reset'] = $day;
				Missed::store( $o );
			} elseif ( $row && 'bag' === $kind ) {
				$c->record_event( (int) $stay, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => (int) $row['tank_id'], 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
			} elseif ( $row && 'received' === $kind ) {
				$c->record_event( (int) $stay, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . $row['checkin_date'], 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
			} elseif ( $row && 'qtstart' === $kind ) {
				$c->record_event( (int) $stay, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . $row['qt_start_date'], 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
			}
			$after = inv_facts( m( $c, $day ) );
			if ( in_array( $kind, array( 'template', 'schedule', 'bag', 'received', 'qtstart' ), true ) && inv_ids( m( $c, $day ) ) !== $ids0 ) {
				inv_break( 'I6', "seed $seed $day $kind: lines " . json_encode( $ids0 ) . ' → ' . json_encode( inv_ids( m( $c, $day ) ) ) );
			}
			if ( $before !== $after ) {
				$diff = array();
				foreach ( $before as $k => $v ) {
					if ( ( $after[ $k ] ?? null ) !== $v ) {
						$diff[ $k ] = array( $v, $after[ $k ] ?? null );
					}
				}
				foreach ( $after as $k => $v ) {
					if ( ! array_key_exists( $k, $before ) ) {
						$diff[ $k ] = array( null, $v );
					}
				}
				inv_break( 'I6', "seed $seed $day $kind: " . substr( json_encode( $diff ), 0, 600 ) );
			}
			if ( $real ) {
				inv_trace( "$day pressed $kind (group $stay)" );
				if ( 'button' === $kind ) {
					$fenced = true; // "Count missed steps from today" takes lines out by itself.
					$reset  = $day;
				}
			} else {
				inv_put_option( $keep );
				$protocols = \FisHotel\Misc\Sections\Clean_Room\Settings::save_protocols( $keep_p );
			}
		}

		// ---- Real changes of a schedule (I9 the next morning): a building to another template, or a template edited;
		// some undone the same day, some three days later.
		if ( isset( $undo[ $n ] ) ) {
			$u = $undo[ $n ];
			if ( 'b' === $u[0] ) {
				inv_sched( $s, $u[1], $u[2], $day );
				inv_mark_change( $day, array( $u[1] ) );
			} else {
				inv_restore_template( $s, $u[1], $day );
				inv_mark_change( $day, inv_runs_template( $s, $u[1] ) );
			}
			$changed = $day;
			inv_log_scheds( $s, $day, $scheds );
			inv_trace( "$day undone " . json_encode( $u ) );
		}
		if ( $p_sched > 0 && mt_rand( 0, 999 ) / 1000 < $p_sched ) {
			$roll = mt_rand( 0, 99 );
			$back = array( 0, 0, 3, 3, -1 )[ mt_rand( 0, 4 ) ]; // 0 = the same day, 3 = three days later, -1 = for good
			if ( $roll < 70 ) {
				$bid = mt_rand( 0, 2 ) ? 6 : 5;
				$was = (string) $s->buildings[ $bid ]['schedule'];
				$to  = array_values( array_diff( array( '', '14 Day CF', 'CQ', 'Trifecta' ), array( $was ) ) )[ mt_rand( 0, 2 ) ];
				inv_sched( $s, $bid, $to, $day );
				inv_mark_change( $day, array( $bid ) );
				inv_trace( "$day building $bid: '$was' → '$to'" );
				if ( 0 === $back ) {
					if ( mt_rand( 0, 1 ) ) {
						m( $s, $day ); // A page read in between.
					}
					inv_sched( $s, $bid, $was, $day );
					inv_mark_change( $day, array( $bid ) ); // Changed back: a second change.
				} elseif ( $back > 0 && ! isset( $undo[ $n + $back ] ) ) {
					$undo[ $n + $back ] = array( 'b', $bid, $was );
				} elseif ( $back < 0 && ! isset( $undo[ $n + 1 ] ) && ! isset( $morning[ $n + 1 ] ) && mt_rand( 0, 1 ) ) {
					// The next morning, before its To do: a third schedule; that evening a fourth (or back to this one).
					$third              = array_values( array_diff( array( '', '14 Day CF', 'CQ', 'Trifecta' ), array( $to ) ) )[ mt_rand( 0, 2 ) ];
					$fourth             = array_values( array_diff( array( '', '14 Day CF', 'CQ', 'Trifecta' ), array( $third ) ) )[ mt_rand( 0, 2 ) ];
					$morning[ $n + 1 ]  = array( $bid, $third );
					$undo[ $n + 1 ]     = array( 'b', $bid, $fourth );
				}
			} else {
				$name = array( '14 Day CM', '14 Day CF', 'CQ' )[ mt_rand( 0, 2 ) ];
				$how  = array( 'nometro', 'nocopper', 'metro' )[ mt_rand( 0, 2 ) ];
				if ( $protocols['templates'][ $name ] === $GLOBALS['inv_protocols']['templates'][ $name ] ) {
					inv_edit_template( $s, $name, $how, $day );
					inv_mark_change( $day, inv_runs_template( $s, $name ) );
					inv_trace( "$day template $name edited: $how" );
					if ( 0 === $back ) {
						inv_restore_template( $s, $name, $day );
						inv_mark_change( $day, inv_runs_template( $s, $name ) ); // Put back: a second change.
					} elseif ( $back > 0 && ! isset( $undo[ $n + $back ] ) ) {
						$undo[ $n + $back ] = array( 't', $name );
					}
				}
			}
			$changed = $day;
		}
		if ( $p_rule > 0 && mt_rand( 0, 999 ) / 1000 < $p_rule ) {
			// Settings: Metronidazole's numbers (as Medications saves them), or the finish tick.
			$s->clock = $day . ' 15:30:00';
			inv_note( $s, $day, array() );
			$o    = Missed::stored();
			$same    = false; // A Save that sets the numbers it already had is no change (I11).
			$is_tick = false;
			if ( mt_rand( 0, 1 ) ) {
				$rule = array( 'gap' => 2, 'slack' => mt_rand( 3, 4 ), 'run' => mt_rand( 5, 6 ), 'late_red' => true, 'extra' => true );
				$o_was = $o;
				$o     = Missed::with_rule( $o, 'metro', $rule );
				$same  = Missed::normalize_option( $o_was ) === Missed::normalize_option( $o );
				$renumbered['metro'] = true;
				inv_trace( "$day metro rule " . json_encode( $rule ) );
			} else {
				$o['finish_follows'] = ! $o['finish_follows'];
				$is_tick             = true;
				inv_trace( "$day finish tick " . ( $o['finish_follows'] ? 'on' : 'off' ) );
				$tick_was = inv_counted( m( $s, $day ) );
			}
			$had_metro = array();
			foreach ( array( 5, 6 ) as $bid ) {
				$had_metro[ $bid ] = inv_has_run( array( 'b' . $bid => array( array( '0000-00-00', Protocol::steps_for( $s->buildings[ $bid ], $protocols ) ) ) ), 'b' . $bid, $day, 'metro' );
			}
			Missed::store( $o );
			inv_note( $s, $day, array() );
			if ( ! $same ) {
				inv_mark_change( $day, array( 5, 6 ) );
				// I1's model of S6.5 (ROUND-6D D6.2): this Save is a schedule of the day too for a building whose plan it
				// changes (the finish tick: every one; a run's numbers: one with that run). The To do may have been drawn
				// before it, on whatever the building had just before: that one stays among the day's schedules.
				foreach ( array( 5, 6 ) as $bid ) {
					$steps = Protocol::steps_for( $s->buildings[ $bid ], $protocols );
					if ( $is_tick || $had_metro[ $bid ] || inv_has_run( array( 'b' . $bid => array( array( '0000-00-00', $steps ) ) ), 'b' . $bid, $day, 'metro' ) ) {
						$GLOBALS['inv_day_scheds'][ 'b' . $bid ][] = array( (string) $day, $steps, 'settings' );
					}
				}
			}
			$rule_today = true;
			if ( isset( $tick_was ) ) {
				// I6: the finish tick moves only bath days — never a dose counted, given or taken as given (ROUND-3 T2.2).
				$tick_now = inv_counted( m( $s, $day ) );
				if ( $tick_now !== $tick_was ) {
					inv_break( 'I6', "seed $seed $day finish tick: counted " . substr( json_encode( array( $tick_was, $tick_now ) ), 0, 600 ) );
				}
				unset( $tick_was );
			}
			$changed = $day;
		}
		inv_log_scheds( $s, $day, $scheds );
		foreach ( array( 5, 6 ) as $bid ) {
			// D6.3 (ROUND-6D): the finish follows the schedule the day ended on. A group first seen finished this
			// morning on its finish day, whose building's schedule (or a medication's numbers, or the finish tick)
			// changed after that read and stayed changed at the day's end, is read again the next morning — the owner's
			// own change on the finish day itself. A change on any later day moves no finish (done is done).
			if ( ! $rule_today && Protocol::steps_for( $s->buildings[ $bid ], $protocols ) === $read_steps[ $bid ] ) {
				continue;
			}
			foreach ( $finished_on as $stay => $on ) {
				if ( $on === $day && $finished[ $stay ] === $day && isset( $where[ $stay ] ) && (int) floor( (int) $where[ $stay ] / 100 ) === (int) $bid ) {
					unset( $finished[ $stay ], $finished_on[ $stay ], $moved[ $stay ] );
					inv_trace( "$day group $stay: finished on this morning's read, the schedule changed later today" );
				}
			}
		}
		} // ! $pre

		// ---- The day's work, then moves.
		$room = $s->room( $day, $settings, $protocols );
		// I12: what each Spa building's To do showed today (drawn before the day's work and moves).
		foreach ( (array) ( $room['todo']['blocks'] ?? array() ) as $block ) {
			if ( 'system' === $block['type'] ) {
				foreach ( (array) $block['items'] as $item ) {
					$todo_shown[ $day ][ 'b' . (int) $block['building_id'] ][] = 'test' === $item['kind'] ? '#test' : (string) $item['label'];
				}
			}
		}
		inv_work( $s, $day, $room, $p, $p_cu1 );
		if ( $where && mt_rand( 0, 999 ) / 1000 < $p_move ) {
			$stays = array_keys( $where );
			$stay  = $stays[ mt_rand( 0, count( $stays ) - 1 ) ];
			$from  = $where[ $stay ];
			$roll  = mt_rand( 0, 99 );
			$row   = $s->stay( (int) $stay, $day, $settings );
			$own   = $from >= 600 ? array_values( array_diff( array( 611, 621 ), array( $from ) ) ) : array_values( array_diff( array( 511, 512, 513 ), array( $from ) ) );
			if ( $plain ) {
				// Plain: another tank of the same building; out to the Clean Room only from its planned move day on.
				$to = $roll < 8 && $row && strcmp( $day, Replay::add_days( (string) ( $row['qt_start_date'] ?: $row['checkin_date'] ), 14 ) ) >= 0 ? 121 : $own[ mt_rand( 0, count( $own ) - 1 ) ];
			} elseif ( $roll < 8 ) {
				$to = 121; // Out to the Clean Room: it leaves quarantine.
			} elseif ( $roll < 20 && ! empty( $s->tank_by_number( 901 )['setup'] ) && 901 !== $from ) {
				$to = 901;
			} else {
				$to = $from >= 600 && $from < 900 ? array( 511, 512, 513 )[ mt_rand( 0, 2 ) ] : ( 901 === $from ? array( 511, 512, 611, 621 )[ mt_rand( 0, 3 ) ] : array( 611, 621 )[ mt_rand( 0, 1 ) ] );
				if ( 1 !== $seed % 4 ) {
					// Those worlds (ROUND-5 B): into the other Spa only when no other group stands there.
					foreach ( $where as $other => $at ) {
						if ( (int) $other !== (int) $stay && intdiv( (int) $at, 100 ) === intdiv( (int) $to, 100 ) && intdiv( (int) $to, 100 ) !== intdiv( (int) $from, 100 ) ) {
							$to = $from >= 600 ? array( 611, 621 )[ mt_rand( 0, 1 ) ] : array( 511, 512, 513 )[ mt_rand( 0, 2 ) ];
						}
					}
				}
			}
			if ( 121 !== $from && $to !== $from ) {
				$s->clock = $day . ' 16:00:00';
				$s->record_event( (int) $stay, array( 'type' => 'move', 'from_tank_id' => tank_id( $s, $from ), 'to_tank_id' => tank_id( $s, $to ), 'event_at' => Store::site_noon_utc( $day ) ), $day, $settings );
				inv_trace( "$day moved group $stay $from → $to" );
				$where[ $stay ] = $to;
			}
		}
		$s->missed_off = false;
	}
}

echo "A31. A schedule changed before the To do was drawn, and back (or on) that evening: only what that To do showed is red (ROUND-5 S6.5)\n";
// Building 600 on 14 Day CF; the Goby in 621 from 12-05 (QT start), every step the To do shows is done. Day 15 is
// 12-19: CF asks a copper test that day, Trifecta does not ("25 % water change, then the combo").
// - back:  12-19 at 6:30 AM the building goes to Trifecta, the To do (Trifecta) is done, at 7 PM back to 14 Day CF.
// - cq:    12-18 at 7 PM to CQ; 12-19 at 6:30 AM to Trifecta, the To do done, at 7 PM back to CQ.
// - on:    12-19 at 6:30 AM to Trifecta, the To do done, at 7 PM on to CQ (a day with three schedules).
// - eve:   (control) 12-18 at 7 PM to Trifecta, 12-19 the To do (Trifecta) done, at 7 PM back to 14 Day CF.
// - after: 12-19 the To do (CF) done at 3 PM, then to Trifecta and back at 4 PM: nothing to list either.
// The 12-19 To do never showed a copper test: no "No copper reading on 12-19-26." on 12-20 or 12-21 (0.46.38 has
// none). The Clean Room day is the one each world had before: a change made and undone moves no finish (I6); "on"
// reads CQ's 12-20, the schedule the day ended on (ROUND-6D D6: a schedule a day had only in passing finishes nobody).
foreach ( array( 'back', 'cq', 'on', 'eve', 'after' ) as $how ) {
	$s = fresh();
	inv_b6( $s, '14 Day CF' );
	$g = group( $s, 621, 'Test Goby', 2, d( 5 ) );
	for ( $n = 5; $n <= 18; $n++ ) {
		m( $s, d( $n ) );
		inv_all( $s, d( $n ) );
	}
	if ( 'cq' === $how ) {
		inv_sched( $s, 6, 'CQ', d( 18 ), '19:00:00' );
	} elseif ( 'eve' === $how ) {
		inv_sched( $s, 6, 'Trifecta', d( 18 ), '19:00:00' );
	}
	if ( in_array( $how, array( 'back', 'cq', 'on' ), true ) ) {
		inv_sched( $s, 6, 'Trifecta', d( 19 ), '06:30:00' );
	}
	m( $s, d( 19 ) );
	$shown = array();
	foreach ( (array) ( $s->room( d( 19 ), $settings, $protocols )['todo']['blocks'] ?? array() ) as $block ) {
		if ( 'system' === $block['type'] && 6 === (int) $block['building_id'] ) {
			foreach ( (array) $block['items'] as $item ) {
				$shown[] = (string) $item['kind'];
			}
		}
	}
	inv_all( $s, d( 19 ) );
	if ( 'after' === $how ) {
		inv_sched( $s, 6, 'Trifecta', d( 19 ), '16:00:00' );
		inv_sched( $s, 6, '14 Day CF', d( 19 ), '16:05:00' );
	} else {
		inv_sched( $s, 6, array( 'back' => '14 Day CF', 'cq' => 'CQ', 'on' => 'CQ', 'eve' => '14 Day CF' )[ $how ], d( 19 ), '19:00:00' );
	}
	$m20 = m( $s, d( 20 ) );
	$m21 = m( $s, d( 21 ) );
	check( "$how: the To do of 12-19 " . ( 'after' === $how ? 'asked' : 'did not ask' ) . ' a copper test', ( 'after' === $how ) === in_array( 'test', $shown, true ), json_encode( $shown ) );
	check( "…$how: nothing listed on 12-20 and 12-21", array() === inv_ids( $m20 ) && array() === inv_ids( $m21 ), json_encode( array( texts( $m20 ), texts( $m21 ) ) ) );
	$f = inv_finish( $s, $m20, $g, d( 20 ) );
	$cq = in_array( $how, array( 'cq', 'on' ), true );
	check( "…$how: the Clean Room day " . ( $cq ? '12-20 (CQ)' : '12-19' ), ( $cq ? d( 20 ) : d( 19 ) ) === $f, $f );
}

echo "A32. The finish tick switched while a run is broken: the run keeps its number (VERIFY-6B, driver seed 651910)\n";
// Building 600 on 14 Day CM, the Goby in 611 from 12-01 (QT start), copper every day. Metronidazole on 12-02 (run 1),
// none on 12-04 / 12-05: broken; a new run 12-06, then 12-09 (late, last day), none on 12-11 / 12-12: run 2 broken
// on 12-13. The finish tick off on the evening of 12-08, on 12-09, off again on 12-13 (each a change of the plan):
// 12-14 … 12-16 read run 2, broken, as the same world with the tick left alone (the bath no longer follows the runs:
// only the line's last sentence differs).
$runs = array();
foreach ( array( 'tick', 'none' ) as $how ) {
	$s = fresh();
	$s->buildings[6]['schedule'] = '';
	$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
	for ( $n = 1; $n <= 16; $n++ ) {
		cu_dose( $s, 6, d( $n ) );
		cu_read( $s, 6, d( $n ) );
		if ( in_array( $n, array( 2, 6, 9 ), true ) ) {
			metro( $s, 6, d( $n ) );
		}
		$m = m( $s, d( $n ) );
		if ( $n >= 14 ) {
			$w                       = walk( $m, 'b6', 'metro', $g );
			$runs[ $how ][ d( $n ) ] = array( $w['state'] ?? '', (int) ( $w['run_no'] ?? 0 ), inv_ids( $m ) );
		}
		if ( 'tick' === $how && in_array( $n, array( 8, 9, 13 ), true ) ) {
			$s->clock = d( $n ) . ' 19:00:00';
			inv_note( $s, d( $n ), array() );
			$o                   = Missed::stored();
			$o['finish_follows'] = ! $o['finish_follows'];
			Missed::store( $o );
			inv_note( $s, d( $n ), array() );
		}
	}
}
check( 'run 2, broken, on 12-14 … 12-16 with the tick switched', array( 'broken', 2 ) === array_slice( $runs['tick'][ d( 14 ) ], 0, 2 ) && array( 'broken', 2 ) === array_slice( $runs['tick'][ d( 16 ) ], 0, 2 ), json_encode( $runs['tick'] ) );
check_same( '…the same lines, run state and number as with the tick left alone', $runs['none'], $runs['tick'] );

echo "A33. One run line for groups at different doses names them in the order they were entered (VERIFY-6B should 2)\n";
// Building 600 on 14 Day CM. Test Goby (entered first) in 621 from 12-01, no Metronidazole until a new run 12-16, 12-18;
// dose 3 due 12-20 not given. Test Blenny checked in 12-19 into 621; its dose 1 due 12-20 not given. On 12-22 one
// broken line names both: Goby (dose 3 of 5) first, Blenny (dose 1 of 5) second — also when the Goby was moved to 611
// on 12-13, or the Blenny on the evening of 12-19 (one building: only the tank named changes, J6).
$texts = array();
foreach ( array( 'none', 'moveA', 'moveB' ) as $how ) {
	$s = fresh();
	$a = group( $s, 621, 'Test Goby', 5, d( 1 ) );
	perfect( $s, 6, d( 1 ), d( 1 ), d( 23 ), array(), false );
	metro( $s, 6, d( 16 ) );
	metro( $s, 6, d( 18 ) );
	$s->clock = d( 19 ) . ' 10:00:00';
	$b        = group( $s, 621, 'Test Blenny', 5, d( 19 ) );
	cu_dose( $s, 6, d( 19 ) );
	cu_dose( $s, 6, d( 20 ) );
	if ( 'moveA' === $how ) {
		$s->clock = d( 13 ) . ' 18:00:00';
		move( $s, $a, 621, 611, d( 13 ) );
	} elseif ( 'moveB' === $how ) {
		$s->clock = d( 19 ) . ' 18:00:00';
		move( $s, $b, 621, 611, d( 19 ) );
	}
	$s->clock = d( 22 ) . ' 09:00:00';
	$line     = inv_line( m( $s, d( 22 ) ), 'b6|broken:metro|' . d( 20 ) );
	$texts[ $how ] = null === $line ? '' : str_replace( array( 'Tank 611', 'Tank 621' ), 'Tank 6x1', (string) $line['text'] );
}
check( 'the Goby (dose 3 of 5) named before the Blenny (dose 1 of 5)', false !== strpos( $texts['none'], 'Test Goby, Tank 6x1: dose 3 of 5; 5 × Test Blenny, Tank 6x1: dose 1 of 5' ), $texts['none'] );
check( '…the same words after either move, the tank aside', $texts['none'] === $texts['moveA'] && $texts['none'] === $texts['moveB'], json_encode( $texts ) );

echo "A34. A run's dose due on a day whose To do was drawn on a schedule without that run is never red (ROUND-5 S6.5)\n";
// Building 600 on its own schedule (Metronidazole every other day); the Goby in 621 from 12-05 (QT start), every step
// the To do shows is done. Dose 3 is due 12-10 (day 6). 14 Day CF has no Metronidazole run.
// - morning: 12-10 at 6:30 AM the building goes to 14 Day CF, the To do (CF) is done, at 7 PM back.
// - evening: 12-09 at 7 PM to 14 Day CF, 12-10 the To do (CF) is done, at 7 PM back.
// - none:    (control) no change; the 12-10 To do asked the dose and it was not given: red on 12-11.
// - off:     (control) 12-09 at 7 PM Metronidazole's run switched off in Settings, 12-10 at 7 PM on again: the 12-10
//            To do lists the schedule's own Metronidazole step (day 6) — it was shown, not given: red on 12-11.
// The 12-10 To do of the first two never showed a Metronidazole dose: no "dose 3 of 5 was due 12-10-26" on 12-11.
foreach ( array( 'morning', 'evening', 'none', 'off' ) as $how ) {
	$s = fresh();
	inv_b6( $s, '' );
	$g = group( $s, 621, 'Test Goby', 2, d( 5 ) );
	for ( $n = 5; $n <= 9; $n++ ) {
		m( $s, d( $n ) );
		inv_all( $s, d( $n ) );
	}
	if ( 'evening' === $how ) {
		inv_sched( $s, 6, '14 Day CF', d( 9 ), '19:00:00' );
	} elseif ( 'off' === $how ) {
		$s->clock = d( 9 ) . ' 19:00:00';
		inv_note( $s, d( 9 ), array() );
		Missed::store( Missed::with_rule( Missed::stored(), 'metro', null ) );
		inv_note( $s, d( 9 ), array() );
	} elseif ( 'morning' === $how ) {
		inv_sched( $s, 6, '14 Day CF', d( 10 ), '06:30:00' );
	}
	m( $s, d( 10 ) );
	$s->clock = d( 10 ) . ' 15:00:00';
	$room     = $s->room( d( 10 ), $settings, $protocols );
	$asked    = false;
	foreach ( $room['todo']['blocks'] as $bk => $block ) {
		foreach ( (array) $block['items'] as $ik => $item ) {
			if ( 0 === strpos( (string) $item['label'], 'Metronidazole' ) ) {
				$asked = true;
				unset( $room['todo']['blocks'][ $bk ]['items'][ $ik ] ); // Never given.
			}
		}
	}
	inv_work( $s, d( 10 ), $room, 1.0, 1.0 );
	if ( 'off' === $how ) {
		$s->clock = d( 10 ) . ' 19:00:00';
		inv_note( $s, d( 10 ), array() );
		Missed::store( Missed::with_rule( Missed::stored(), 'metro', Courses::rule( 'metro', array( 'rules' => array() ) ) ) );
		inv_note( $s, d( 10 ), array() );
	} elseif ( 'none' !== $how ) {
		inv_sched( $s, 6, '', d( 10 ), '19:00:00' );
	}
	$m11 = m( $s, d( 11 ) );
	$red = array_values( array_filter( texts( $m11 ), static function ( $t ) {
		return false !== strpos( $t, 'Metronidazole dose 3 of 5 was due 12-10-26' );
	} ) );
	$shown = in_array( $how, array( 'none', 'off' ), true );
	check( "$how: the To do of 12-10 " . ( $shown ? 'asked' : 'did not ask' ) . ' a Metronidazole dose', $shown === $asked, json_encode( $asked ) );
	check( "…$how: " . ( $shown ? 'red on 12-11' : 'no red on 12-11' ), $shown === ( array() !== $red ), json_encode( texts( $m11 ) ) );
}

echo "A35. A medication's numbers changed on the last day of a missed dose: the run in progress follows them (seed 941570)\n";
// Building 500 on its own schedule; Metronidazole's numbers 6 doses, 2 days apart, 3 days' slack (from 12-04). The Goby
// in 511 from 12-05 (QT start), every step the To do shows done but Metronidazole dose 6 of 6, due 12-16, and on
// 12-17 (its last day). On 12-17 at 3:30 PM the numbers become 5 doses, 4 days' slack.
// - rule:  the run in progress is read with the numbers saved (missed-settings-test 3, "the alerts follow the numbers";
//          the Save says "from today these numbers count"): its five doses make it done — no Metronidazole line on
//          12-18. The invariant I1 lets a run line of a medication whose numbers changed since the day before go.
// - none:  (control) no change: the dose of 12-16 still listed on 12-18 (the run broken).
// - dosed: no change, Metronidazole given 12-18: on 12-19 no Metronidazole line (a real dose closes it).
$a35_rule = static function ( $s, $day, $rule ) {
	$s->clock = $day . ' 15:30:00';
	inv_note( $s, $day, array() );
	Missed::store( Missed::with_rule( Missed::stored(), 'metro', $rule ) );
	inv_note( $s, $day, array() );
};
$a35_work = static function ( $s, $day, $metro ) use ( $settings, $protocols ) {
	$s->clock = $day . ' 15:00:00';
	$room     = $s->room( $day, $settings, $protocols );
	foreach ( $room['todo']['blocks'] as $bk => $block ) {
		foreach ( (array) $block['items'] as $ik => $item ) {
			if ( ! $metro && 0 === strpos( (string) $item['label'], 'Metronidazole' ) ) {
				unset( $room['todo']['blocks'][ $bk ]['items'][ $ik ] );
			}
		}
	}
	inv_work( $s, $day, $room, 1.0, 1.0 );
};
$a35 = array();
foreach ( array( 'rule', 'none', 'dosed' ) as $how ) {
	$s = fresh();
	$s->buildings[5]['schedule'] = '';
	$a35_rule( $s, d( 4 ), array( 'gap' => 2, 'slack' => 3, 'run' => 6, 'late_red' => true, 'extra' => true ) );
	$g = group( $s, 511, 'Test Goby', 2, d( 5 ) );
	for ( $n = 5; $n <= 17; $n++ ) {
		m( $s, d( $n ) );
		$a35_work( $s, d( $n ), $n < 16 );
	}
	if ( 'rule' === $how ) {
		$a35_rule( $s, d( 17 ), array( 'gap' => 2, 'slack' => 4, 'run' => 5, 'late_red' => true, 'extra' => true ) );
	}
	$m18 = m( $s, d( 18 ) );
	$a35[ $how ] = array_values( array_filter( inv_ids( $m18 ), static function ( $id ) {
		return false !== strpos( $id, 'metro|' . d( 16 ) );
	} ) );
	if ( 'dosed' === $how ) {
		$a35_work( $s, d( 18 ), true );
		$m19 = m( $s, d( 19 ) );
		check( '…dosed: no Metronidazole line on 12-19 after the dose of 12-18', array() === array_filter( inv_ids( $m19 ), static function ( $id ) {
			return false !== strpos( $id, 'metro' );
		} ), json_encode( texts( $m19 ) ) );
	} elseif ( 'rule' === $how ) {
		$w = walk( $m18, 'b5', 'metro', $g );
		check( 'rule: no Metronidazole line on 12-18, the run done with its five doses', array() === $a35['rule'] && 'done' === ( $w['state'] ?? '' ), json_encode( array( texts( $m18 ), $w['state'] ?? '' ) ) );
	} else {
		check( 'none: the dose of 12-16 still listed on 12-18', array() !== $a35['none'], json_encode( texts( $m18 ) ) );
	}
}

echo "A36. A day with more than one schedule: the finish follows the schedule the day ended on (ROUND-6D D6)\n";
// Building 600, the Goby in 621 from 12-05 (QT start, day N = 12-(N+4)), every step each morning's To do shows is done
// (at 3 PM). Day 15 is 12-19, day 16 12-20. 14 Day CF moves on day 15 (12-19), 14 Day CM and CQ on day 16 (12-20).
// What 0.46.38 (f9ffa4a) shows on the same data is written out below; the To do is drawn at 9 AM.
// - a1: on 14 Day CM; 12-19 at 6:30 AM to CQ, at 3:30 PM to 14 Day CF, at 3:31 PM back to CQ (an afternoon flip).
// - a2: on 14 Day CM; 12-19 at 6:30 AM to CQ, 6:40 AM to 14 Day CF, 6:50 AM back to CQ (all before the To do).
// - a3: on 14 Day CF; 12-19 at 6:30 AM to CQ (CF's own move day; one change).
//   The day ends on CQ each time: the To do of 12-19 is CQ's "Copper test", of 12-20 "Freshwater bath, then move to
//   the Clean Room"; the Clean Room day is 12-20 on every morning, nothing is past due on 12-19 or 12-20, and on 12-21
//   "Clean Room move was due 12-20-26 — still in the Spa" (card, Fish groups tab and Today alike). Nothing listed.
// - b1 … b3: the same, the copper test of 12-19 not done (every schedule those days had asks it on day 15): the same
//   days and notes, and "Building 600 · No copper reading on 12-19-26." listed on 12-20 and 12-21.
// - c1 (the FR shape, FUZZ-5 seed 52912): on 14 Day CF; 12-19 at 6:30 AM "the bath day follows the runs" switched off
//   (that morning the Goby reads finished on 12-19, CF's day 15), at 7 PM Building 600 to CQ. The day ended on CQ:
//   from 12-20 the Clean Room day is CQ's 12-20, the To do of 12-20 asks the bath, nothing is past due on 12-20 and
//   nothing is listed or held (0.46.38, CF to CQ at 7 PM: the same days).
// - c2 / c3: on 14 Day CF, everything done, the Goby left in 621; Building 600 to 14 Day CM (it has a Metronidazole
//   run, CF has none) at 7 PM of CF's move day 12-19 (c2) or at 6:30 AM that day (c3). The day ended on CM: CM's
//   day 16 (12-20) is the Clean Room day — the To do of 12-20 asks "Bath, then move to the Clean Room", no
//   Metronidazole is asked (every run of CF was finished when it reached that day: no new run starts), nothing past
//   due on 12-20, nothing listed (0.46.38 on the same data: the same days; in c3 the To do of 12-19 is CM's day 15).
// - d1 / d2 (rule 5): on 14 Day CF; 12-19 the To do (copper test, move) done, the Goby moved to the Clean Room (121) at
//   noon, at 7 PM Building 600 to CQ / to 14 Day CM (a longer one): on 12-20 and 12-21 nothing is listed, Building
//   600's To do asks nothing, its card (in 121) has nothing past due (and the day 0.46.38 shows there, 12-20).
// - e1 / e2 (done is done): on 14 Day CF, everything done, the Goby left in 621 past its move day (12-19); e1 12-21 at
//   7 PM to CQ, e2 12-20 at 6:30 AM to CQ (a change on a later day): the Clean Room day stays 12-19 on 12-20 … 12-23,
//   "Clean Room move was due 12-19-26 — still in the Spa", nothing listed. (0.46.38 reads CQ's 12-20 from the change
//   on; D6.3: a finish seen on a morning stays through every change made on a later day.)
$a36 = static function ( $init, array $changes, $skip, $move, $last ) use ( $settings, $protocols ) {
	$sched = static function ( $s, $tpl, $day, $time ) {
		if ( 'tick' !== $tpl ) {
			inv_sched( $s, 6, $tpl, $day, $time );
			return;
		}
		// "The bath day follows the runs" switched (Settings → Medications): a change of every schedule.
		$s->clock = $day . ' ' . $time;
		inv_note( $s, $day, array() );
		$o                   = Missed::stored();
		$o['finish_follows'] = ! $o['finish_follows'];
		Missed::store( $o );
		inv_note( $s, $day, array() );
	};
	$s = fresh();
	inv_b6( $s, $init );
	$g   = group( $s, 621, 'Test Goby', 2, d( 5 ) );
	$out = array();
	for ( $n = 5; $n <= $last; $n++ ) {
		$day   = d( $n );
		$later = array();
		foreach ( $changes as $c ) {
			if ( $n === $c[0] && strcmp( $c[1], '09:00:00' ) < 0 ) {
				$sched( $s, $c[2], $day, $c[1] );
			} elseif ( $n === $c[0] ) {
				$later[] = $c;
			}
		}
		$s->clock = $day . ' 09:00:00';
		$mm       = m( $s, $day );
		$room     = $s->room( $day, $settings, $protocols );
		if ( $n >= 19 ) {
			$todo = array();
			foreach ( (array) $room['todo']['blocks'] as $block ) {
				foreach ( 'system' === $block['type'] && 6 === (int) $block['building_id'] ? (array) $block['items'] : array() as $item ) {
					if ( 'feed' !== $item['kind'] && empty( $item['done'] ) ) {
						$todo[] = (string) $item['label'];
					}
				}
			}
			$card = array( '', array() );
			foreach ( $room['tanks'] as $t ) {
				foreach ( $t['occupants'] as $o ) {
					if ( (int) $o['id'] === (int) $g ) {
						$card = array( (string) ( $o['finish_planned'] ?? '' ), array_map( static function ( $p ) {
							return $p['case'] . ':' . ( $p['due'] ?? '' );
						}, (array) ( $o['past_due'] ?? array() ) ) );
					}
				}
			}
			$tab   = array_map( static function ( $p ) {
				return $p['case'] . ':' . ( $p['due'] ?? '' );
			}, \FisHotel\Misc\Sections\Clean_Room\Past_Due::of( \FisHotel\Misc\Sections\Clean_Room\Past_Due::annotate_from_store( $s, array( $s->stay( $g, $day, $settings ) ), $day )[0] ) );
			$today = array_column( \FisHotel\Misc\Sections\Clean_Room\Past_Due::today_lines( $room['tanks'] ), 'text' );
			$out[] = substr( $day, 5 ) . ' todo ' . json_encode( $todo ) . ' card ' . $card[0] . ' ' . json_encode( $card[1] ) . ( $tab === $card[1] ? '' : ' TAB ' . json_encode( $tab ) ) . ' today ' . json_encode( $today, JSON_UNESCAPED_UNICODE ) . ' red ' . json_encode( texts( $mm ), JSON_UNESCAPED_UNICODE ) . ( array() !== (array) ( $mm['held'] ?? array() ) ? ' HELD ' . json_encode( $mm['held'] ) : '' );
		}
		if ( $skip && 19 === $n ) {
			foreach ( $room['todo']['blocks'] as $bk => $block ) {
				foreach ( (array) $block['items'] as $ik => $item ) {
					if ( 'test' === $item['kind'] ) {
						unset( $room['todo']['blocks'][ $bk ]['items'][ $ik ] ); // Never done.
					}
				}
			}
		}
		$s->clock = $day . ' 11:00:00';
		inv_work( $s, $day, $room, 1.0, 1.0 );
		if ( null !== $move && $n === $move[0] ) {
			$s->clock = $day . ' ' . $move[1];
			move( $s, $g, 621, $move[2], $day );
		}
		foreach ( $later as $c ) {
			$sched( $s, $c[2], $day, $c[1] );
		}
	}
	return $out;
};
$a36_cq   = array(
	'12-19 todo ["Copper test"] card 2026-12-20 [] today [] red []',
	'12-20 todo ["Freshwater bath, then move to the Clean Room"] card 2026-12-20 [] today [] red []',
	'12-21 todo [] card 2026-12-20 ["finish:2026-12-20"] today ["Action needed: Test Goby, tank 621: Clean Room move was due 12-20-26 — still in the Spa"] red []',
);
$a36_red  = array(
	$a36_cq[0],
	str_replace( 'red []', 'red ["Building 600 · No copper reading on 12-19-26."]', $a36_cq[1] ),
	str_replace( 'red []', 'red ["Building 600 · No copper reading on 12-19-26."]', $a36_cq[2] ),
);
$a36_days = array(
	'a1' => array( '14 Day CM', array( array( 19, '06:30:00', 'CQ' ), array( 19, '15:30:00', '14 Day CF' ), array( 19, '15:31:00', 'CQ' ) ) ),
	'a2' => array( '14 Day CM', array( array( 19, '06:30:00', 'CQ' ), array( 19, '06:40:00', '14 Day CF' ), array( 19, '06:50:00', 'CQ' ) ) ),
	'a3' => array( '14 Day CF', array( array( 19, '06:30:00', 'CQ' ) ) ),
);
foreach ( $a36_days as $k => $w ) {
	check_same( "$k: the day ended on CQ — the Clean Room day 12-20, the To do, card and Today as 0.46.38, nothing listed", $a36_cq, $a36( $w[0], $w[1], false, null, 21 ) );
	$b = 'b' . substr( $k, 1 );
	check_same( "$b: the copper test of 12-19 not done (every schedule of the day asked it): the same days, and it is listed", $a36_red, $a36( $w[0], $w[1], true, null, 21 ) );
}
$got = $a36( '14 Day CF', array( array( 19, '06:30:00', 'tick' ), array( 19, '19:00:00', 'CQ' ) ), false, null, 21 );
check_same(
	'c1: the tick off before the To do, CQ that evening: the next mornings read CQ — no past due on 12-20, nothing listed or held',
	array( '12-19 todo ["Copper test","Move to the Clean Room"] card 2026-12-19 [] today [] red []', $a36_cq[1], $a36_cq[2] ),
	$got
);
$a36_cm = array( 1 => '12-20 todo ["Bath, then move to the Clean Room"] card 2026-12-20 [] today [] red []', 2 => '12-21 todo [] card 2026-12-20 ["finish:2026-12-20"] today ["Action needed: Test Goby, tank 621: Clean Room move was due 12-20-26 — still in the Spa"] red []' );
check_same(
	'c2: 14 Day CM at 7 PM of CF\'s move day: CM\'s day 16 the next morning, no new Metronidazole run, nothing listed',
	array( '12-19 todo ["Copper test","Move to the Clean Room"] card 2026-12-19 [] today [] red []', $a36_cm[1], $a36_cm[2] ),
	$a36( '14 Day CF', array( array( 19, '19:00:00', '14 Day CM' ) ), false, null, 21 )
);
check_same(
	'c3: 14 Day CM at 6:30 AM of CF\'s move day: the To do of 12-19 is CM\'s day 15, then CM\'s day 16, no new run',
	array( '12-19 todo ["Copper test"] card 2026-12-20 [] today [] red []', $a36_cm[1], $a36_cm[2] ),
	$a36( '14 Day CF', array( array( 19, '06:30:00', '14 Day CM' ) ), false, null, 21 )
);
// - g1 (pass D check, must A): on CQ, everything done; 12-19 (CQ's day 15) at 7:45 AM to 14 Day CF (the To do of
//   12-19 is CF's day 15: "Copper test", "Move to the Clean Room"), at 3:30 PM to 14 Day CM. The day ended on CM.
//   CM's Metronidazole days are 2, 4, … 12 (12-06 … 12-16): every one is gone by 12-19, so the change asks none of
//   them (ROUND-4 P1.7) and starts no run — CM's day 16 (12-20) is the Clean Room day, as 0.46.38: the To do of 12-20
//   asks "Bath, then move to the Clean Room", nothing past due on 12-20, on 12-21 "move was due 12-20-26".
// - g2: the same with CQ to 14 Day CM at 3:30 PM only (no CF that morning; the To do of 12-19 is CQ's "Copper test"):
//   the same days (0.46.38: the same).
// - g3 (pass D check, must B): on 14 Day CF, everything done; 12-19 (CF's move day, the To do asked the move) at 7 PM
//   to CQ, 12-20 at 8:50 AM back to 14 Day CF. 12-19 ended on CQ, whose day 15 is no move day, so 12-19 finished
//   nobody (D6); but the Goby reached a bath and move day that day (CF's, the day its schedule changed), and CF's
//   move day is that same 12-19: from 12-20 CF reads as 0.46.38 does — "Clean Room move was due 12-19-26 — still in
//   the Spa", the To do of 12-20 asks nothing (never CF's day-15 steps again on day 16).
// - g4: on 14 Day CF; 12-19 at 1 PM to CQ, 12-20 at 1 PM to Xtra 14 Day CF (move day 15, 12-19). The To do of 12-20 is
//   CQ's day 16 (the bath; the Clean Room day that morning is 12-20); 12-20 ended on Xtra CF: on 12-21 the move was due
//   12-19-26, as 0.46.38 (D6.3: the owner changed the schedule on that finish day, after that morning's read).
$a36_g = '12-19 todo ["Copper test","Move to the Clean Room"] card 2026-12-19 [] today [] red []';
$a36_19 = '12-%s todo [] card 2026-12-19 ["finish:2026-12-19"] today ["Action needed: Test Goby, tank 621: Clean Room move was due 12-19-26 — still in the Spa"] red []';
check_same(
	'g1: CQ, CF at 7:45 AM and CM at 3:30 PM of CQ\'s day 15: CM\'s day 16 the next morning, no Metronidazole asked',
	array( $a36_g, $a36_cm[1], $a36_cm[2] ),
	$a36( 'CQ', array( array( 19, '07:45:00', '14 Day CF' ), array( 19, '15:30:00', '14 Day CM' ) ), false, null, 21 )
);
check_same(
	'g2: CQ to 14 Day CM at 3:30 PM of CQ\'s day 15 (its Metronidazole days all gone): CM\'s day 16, no run started',
	array( '12-19 todo ["Copper test"] card 2026-12-20 [] today [] red []', $a36_cm[1], $a36_cm[2] ),
	$a36( 'CQ', array( array( 19, '15:30:00', '14 Day CM' ) ), false, null, 21 )
);
check_same(
	'g3: CF, CQ at 7 PM of its move day, CF again at 8:50 AM the next day: the move was due 12-19, nothing asked again',
	array( $a36_g, sprintf( $a36_19, '20' ), sprintf( $a36_19, '21' ) ),
	$a36( '14 Day CF', array( array( 19, '19:00:00', 'CQ' ), array( 20, '08:50:00', '14 Day CF' ) ), false, null, 21 )
);
check_same(
	'g4: CF, CQ at 1 PM of its move day, Xtra 14 Day CF at 1 PM the next day: the bath that morning, then due 12-19',
	array( $a36_g, '12-20 todo ["Freshwater bath, then move to the Clean Room"] card 2026-12-20 [] today [] red []', sprintf( $a36_19, '21' ) ),
	$a36( '14 Day CF', array( array( 19, '13:00:00', 'CQ' ), array( 20, '13:00:00', 'Xtra 14 Day CF' ) ), false, null, 21 )
);
foreach ( array( 'd1' => 'CQ', 'd2' => '14 Day CM' ) as $k => $tpl ) {
	$got = $a36( '14 Day CF', array( array( 19, '19:00:00', $tpl ) ), false, array( 19, '12:00:00', 121 ), 21 );
	check_same(
		"$k: moved to the Clean Room at noon of its move day, Building 600 to $tpl at 7 PM: nothing listed, nothing asked, nothing past due",
		array(
			'12-19 todo ["Copper test","Move to the Clean Room"] card 2026-12-19 [] today [] red []',
			'12-20 todo [] card 2026-12-20 [] today [] red []',
			'12-21 todo [] card 2026-12-20 [] today [] red []',
		),
		$got
	);
}
$a36_e = static function ( $from, $to ) {
	$out = array();
	for ( $n = $from; $n <= $to; $n++ ) {
		$out[] = d( $n );
	}
	return $out;
};
foreach ( array( 'e1' => array( 21, '19:00:00' ), 'e2' => array( 20, '06:30:00' ) ) as $k => $c ) {
	$got  = $a36( '14 Day CF', array( array( $c[0], $c[1], 'CQ' ) ), false, null, 23 );
	$fins = array();
	foreach ( array_slice( $got, 1 ) as $line ) {
		$card   = explode( ' today ', explode( ' card ', $line, 2 )[1], 2 )[0];
		$fins[] = $card . ' ' . explode( ' red ', $line, 2 )[1];
	}
	check_same( "$k: a change on a later day (12-" . $c[0] . '): the Clean Room day stays 12-19, past due, nothing listed, 12-20 … 12-23', array_fill( 0, 4, '2026-12-19 ["finish:2026-12-19"] []' ), $fins );
}
// - h1 (fix pass E, driver seed 946061): on 14 Day CM, the Goby in 621 from 12-10 (day N = 12-(N+9)); every step each
//   morning's To do shows is done but the Metronidazole of 12-17 (day 8: doses 12-11, 12-13, 12-15 given). 12-17 at
//   7 PM Building 600 to Trifecta (12-17 is Trifecta's day, so that dose was due on no day the run's schedule ended
//   on: never red); 12-23 (day 14) at 7 PM back to 14 Day CM — its Metronidazole days 2 … 12 are all gone, so no run
//   starts; 12-25 at 7 PM "the bath day follows the runs" switched off (a change of every schedule). Nothing is ever
//   listed: never "Metronidazole: no dose since 12-15-26 — the run is broken" (its due day 12-17 was Trifecta's).
$h1 = static function () use ( $settings, $protocols ) {
	$s = fresh();
	inv_b6( $s, '14 Day CM' );
	group( $s, 621, 'Test Goby', 2, d( 10 ) );
	$red = array();
	for ( $n = 10; $n <= 28; $n++ ) {
		$day      = d( $n );
		$s->clock = $day . ' 09:00:00';
		$mm       = m( $s, $day );
		foreach ( texts( $mm ) as $t ) {
			$red[] = substr( $day, 5 ) . ' ' . $t;
		}
		$room = $s->room( $day, $settings, $protocols );
		if ( 17 === $n ) {
			foreach ( $room['todo']['blocks'] as $bk => $block ) {
				foreach ( (array) $block['items'] as $ik => $item ) {
					if ( 'dose' === $item['kind'] && 'metro' === Protocol::medication_key( (string) $item['label'] ) ) {
						unset( $room['todo']['blocks'][ $bk ]['items'][ $ik ] ); // Never given.
					}
				}
			}
		}
		$s->clock = $day . ' 11:00:00';
		inv_work( $s, $day, $room, 1.0, 1.0 );
		if ( 17 === $n || 23 === $n ) {
			inv_sched( $s, 6, 17 === $n ? 'Trifecta' : '14 Day CM', $day, '19:00:00' );
		}
		if ( 25 === $n ) {
			$s->clock = $day . ' 19:00:00';
			inv_note( $s, $day, array() );
			$o                   = Missed::stored();
			$o['finish_follows'] = false;
			Missed::store( $o );
			inv_note( $s, $day, array() );
		}
	}
	return $red;
};
check_same( 'h1: CM, Trifecta from the day of a missed dose, CM again after its Metronidazole days, the tick off: nothing listed', array(), $h1() );

echo "\nB. Random quarantines: " . INV_WORLDS . ' worlds × ' . INV_DAYS . " days, every morning\n";
$GLOBALS['INV_N'] = array();
$GLOBALS['INV_R7'] = array(); // seed => [ stay => true ]: a finish day moved once (I11, ROUND-6E R7)
$t0               = microtime( true );
for ( $seed = INV_FROM; $seed < INV_FROM + INV_WORLDS; $seed++ ) {
	inv_world( $seed );
}
$names = array(
	'I1'               => 'I1 every broken or red last-day run not answered is in exactly one line of its kind',
	'I1-stays'         => 'I1 a red run line not answered stays listed while its group is in quarantine, however it moves',
	'I2'               => 'I2 the ids of a screen are unique',
	'places'           => 'the desk, the phone and the room read show the same lines, same ids',
	'I3-unanswerable'  => 'I3 every listed line has an answer that is accepted',
	'I3-still-open'    => 'I3 an accepted answer closes or changes its line',
	'I3-twice'         => 'I3 the same press again is refused and writes nothing',
	'I3-refused-wrote' => 'I3 a refused answer writes nothing',
	'I4'               => 'I4 every row an answer writes is in a water its group stood in that day',
	'I5-lines'         => 'I5 a held group is in exactly one line',
	'I5-ended'      => 'I5 a hold ends only by an answer',
	'I5-again'         => 'I5 never held again after its answer',
	'I6'               => 'I6 template Save, schedule changed back, the button, a bag, a day retyped: no walk, shift, hold or finish changes; the finish tick: no dose of a run changes',
	'I7'               => 'I7 an unanswered one-day line stays listed',
	'I8'               => 'I8 nothing missed: nothing listed',
	'I9-held'          => 'I9 a group not held yesterday is not held today (a real schedule change never holds one)',
	'I10'              => 'I10 a line names a group only for a day it stood in that water, on or after its QT start',
	'I11'              => 'I11 a finished group keeps its Clean Room day and no new line names it',
	'I12'              => 'I12 a one-day line is about a step the To do of its water showed on its day',
	'J1'               => 'J1 a group that is or was in a temporary tank, moved between Spa buildings, or came into a running quarantine: no line, hold, shift or finish; a tank has no line',
	'J2'               => 'J2 the judged groups read the same without the others; a tank\'s To do is 0.46.38\'s',
	'J3'               => 'J3 the Not checked list holds exactly the groups in or back from a tank, moved between Spa buildings, or come into a running quarantine, still in quarantine',
	'J4'               => 'J4 a past order has no line, hold, shift or finish',
	'J5'               => 'J5 with the QT starts unchanged, not judged stays not judged; judged becomes not judged only by its own move',
	'J6'               => 'J6 a move between two tanks of one building changes no line, id, answer, shift, finish or count',
);
foreach ( $names as $kind => $label ) {
	$n    = (int) ( $GLOBALS['INV_N'][ $kind ] ?? 0 );
	$show = array();
	foreach ( (array) ( $INV[ $kind ] ?? array() ) as $at => $detail ) {
		$show[] = 4 === $at ? '… and ' . $detail . ' more' : $detail;
	}
	check( $label . " ($n breaks)", 0 === $n, implode( "\n       ", $show ) );
}
$fh_only = 0;
$fh_two  = 0;
foreach ( (array) ( $GLOBALS['INV_WORLD_KIND'] ?? array() ) as $kinds ) {
	$fh_only += empty( $kinds['tank'] ) && empty( $kinds['moved'] ) && empty( $kinds['join'] ) ? 1 : 0;
	$fh_two  += count( (array) ( $kinds['judged'] ?? array() ) ) >= 2 ? 1 : 0;
}
echo '  (' . round( microtime( true ) - $t0, 1 ) . ' s; worlds with judged groups only: ' . $fh_only . ' of ' . INV_WORLDS . '; with two judged groups or more: ' . $fh_two . '; a finish day moved one day later once, its schedule changed two times or more after it: ' . count( (array) ( $GLOBALS['INV_R7'] ?? array() ) ) . ")\n";

fh_finish();
