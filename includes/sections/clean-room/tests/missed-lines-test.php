<?php
/**
 * Missed steps (0.46.39, round 2): the two lines and the water a group
 * really stood in. Every case below was a fault of the first build, kept
 * here as the owner would see it, with the working of each date by hand.
 *
 * - The ALERT line (the install day, "Count missed steps from today", a
 *   schedule save, the day a group was typed in) only decides what is
 *   LISTED in the red box. It never changes a walk, a shift, a finish day
 *   or the words "dose N of M".
 * - The ASSUMPTION line (the install day, a change of the schedule the
 *   water follows, the day the group was FIRST entered) is the only one
 *   that takes a missing plan dose as given — and a real dose closer than
 *   the rule's gap wins over an assumed one.
 * - A group is judged day by day in the water it stood in: a run line, a
 *   one-day step and the copper start belong to the water of their day;
 *   "log it now" writes there, once.
 * - The doses a run needs are read however long ago they went in.
 * - One red line per medication per water; the last-day line and the
 *   broken-run line are different lines.
 *
 * Spa 500 (Building 500, water b5, tanks 511, 512) and Spa 600 (b6, tanks
 * 611, 621) run 14 Day CM unless said otherwise; Tank 121 is in the Clean
 * Room (b1). A group checked in on 12-01-26 = day 1, so day N = 12-N-26:
 * copper to 2.0 day 1, to 2.4 day 2, copper test days 2–15, Metronidazole
 * days 2, 4 … 12 (5 in a run, the 6th the planned extra), the fluke
 * treatment days 8 and 14, the bath and move day 16. Rows are typed on
 * 11-20-26 (the fake clock) unless said otherwise; the first day judged
 * ('since') is 11-01-26.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-lines-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

/**
 * The fake store, with an answer's own rows dated on the fake clock (the
 * real Store dates them "now"; the fake would use the machine's clock).
 */
class Lines_Store extends Fake_Store {
	public function log_tank( $tank_id, array $log ) {
		if ( '' === (string) ( $log['logged_at'] ?? '' ) && null !== $this->clock ) {
			$log['logged_at'] = $this->clock;
		}
		return parent::log_tank( $tank_id, $log );
	}
	public function log_building( $building_id, array $log ) {
		if ( '' === (string) ( $log['logged_at'] ?? '' ) && null !== $this->clock ) {
			$log['logged_at'] = $this->clock;
		}
		return parent::log_building( $building_id, $log );
	}
}

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                       = 8;

$settings  = Settings::get();
$protocols = Settings::protocols();
$fk        = Courses::fluke_key();
$fname     = Protocol::medication_label( $fk );
$base      = array( 'actor_id' => 8, 'source' => 'manual' );

function d( $day ) {
	return Replay::add_days( '2026-12-01', (int) $day - 1 );
}

function fresh( array $option = array( 'since' => '2026-11-01' ) ) {
	update_option( Missed::OPTION, $option );
	$store        = new Lines_Store();
	$store->clock = '2026-11-20 18:00:00';
	return $store;
}

function opt( array $option ) {
	update_option( Missed::OPTION, $option );
}

function tank_id( Fake_Store $store, $number ) {
	return (int) $store->tank_by_number( $number )['id'];
}

function group( Fake_Store $store, $tank, $species, $qty, $date ) {
	global $settings;
	$id = $store->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => tank_id( $store, $tank ) ) );
	$store->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => tank_id( $store, $tank ), 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
	return $id;
}

function move( Fake_Store $store, $id, $from, $to, $date ) {
	global $settings;
	$store->record_event( $id, array( 'type' => 'move', 'from_tank_id' => tank_id( $store, $from ), 'to_tank_id' => tank_id( $store, $to ), 'event_at' => Store::site_noon_utc( $date ) ), $date, $settings );
}

function log_on( Fake_Store $store, $building_id, $date, $kind, $note, $value = null ) {
	return $store->log_building( $building_id, array( 'kind' => $kind, 'value' => $value, 'note' => $note, 'logged_at' => Store::site_noon_utc( $date ) ) );
}

function metro( Fake_Store $store, $bid, $date ) {
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
}

function fluke( Fake_Store $store, $bid, $date ) {
	global $fk;
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( $fk, 2, 'g' ), 2 );
}

function cu_dose( Fake_Store $store, $bid, $date ) {
	return log_on( $store, $bid, $date, 'dose', Protocol::dose_text( 'copper', 34, 'ml' ), 34 );
}

function cu_read( Fake_Store $store, $bid, $date, $value = 2.4 ) {
	return log_on( $store, $bid, $date, 'copper', '', $value );
}

/**
 * Everything 14 Day CM asks of a group started on $start, from $from to
 * $through (inclusive), on Building $bid — but what $skip names
 * ("metro@<date>", "fluke@…", "cudose@…", "cu@…"). Metro and the fluke
 * treatment on the plan's days only when $runs.
 */
function perfect( Fake_Store $store, $bid, $start, $from, $through, array $skip = array(), $runs = true ) {
	for ( $date = $from; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		$do  = static function ( $what ) use ( $skip, $date ) {
			return ! in_array( $what . '@' . $date, $skip, true );
		};
		if ( ( 1 === $day || 2 === $day ) && $do( 'cudose' ) ) {
			cu_dose( $store, $bid, $date );
		}
		if ( $day >= 2 && $day <= 15 && $do( 'cu' ) ) {
			cu_read( $store, $bid, $date );
		}
		if ( $runs && $day >= 2 && $day <= 12 && 0 === $day % 2 && $do( 'metro' ) ) {
			metro( $store, $bid, $date );
		}
		if ( $runs && ( 8 === $day || 14 === $day ) && $do( 'fluke' ) ) {
			fluke( $store, $bid, $date );
		}
	}
}

/** What every screen reads (the store's own reads, the stored option). */
function m( Fake_Store $store, $today ) {
	global $settings, $protocols;
	return Missed::for_request( $store, $today, $settings, $protocols );
}

function texts( array $m ) {
	return array_column( $m['items'], 'text' );
}

function walk( array $m, $water, $med, $stay ) {
	return $m['waters'][ $water ]['courses'][ $med ]['per_group'][ $stay ] ?? null;
}

/** "02 04a 08" — the counted days of a walk, an assumed one marked a. */
function counted( $walk ) {
	return implode( ' ', array_map( static function ( $c ) {
		return substr( (string) $c['date'], 5 ) . ( 'assumed' === $c['how'] ? 'a' : '' );
	}, (array) ( $walk['counted'] ?? array() ) ) );
}

/** The note of a group's step of one medication on today's list ('' none; null when no such step). */
function line_of( array $m, $stay, $med ) {
	foreach ( (array) ( $m['todo_steps'][ $stay ] ?? array() ) as $step ) {
		if ( 'dose' === (string) ( $step['kind'] ?? '' ) && $med === Protocol::medication_key( (string) $step['label'] ) && ! \FisHotel\Misc\Sections\Clean_Room\Todo::combo( (string) $step['label'] ) ) {
			return (string) ( $step['note'] ?? '' );
		}
	}
	return null;
}

/** Whether a group's line of a medication starts with these words (the schedule's own note follows them). */
function says( array $m, $stay, $med, $words ) {
	$line = line_of( $m, $stay, $med );
	return null !== $line && 0 === strpos( $line, $words );
}

function item_of( array $m, $kind, $water = '' ) {
	foreach ( $m['items'] as $item ) {
		if ( $kind === $item['kind'] && ( '' === $water || $water === $item['water'] ) ) {
			return $item;
		}
	}
	return null;
}

function verbs( array $item, $today ) {
	global $settings;
	return array_column( Missed::offers( $item, $today, $settings ), 'verb' );
}

function answer( Fake_Store $store, $today, array $item, $verb, array $more = array() ) {
	global $base, $settings, $protocols;
	$store->clock = $today . ' 15:00:00';
	return Missed::answer( $store, array_merge( array( 'verb' => $verb, 'id' => $item['id'], 'sig' => Missed::sig( $item ) ), $more ), $base, $today, $settings, $protocols );
}

/** The walk, the shift and the finish of every group: what no fence may change. */
function plan_facts( array $m ) {
	$out = array();
	foreach ( $m['waters'] as $key => $water ) {
		foreach ( $water['courses'] as $med => $run ) {
			foreach ( $run['per_group'] as $stay => $w ) {
				$out[ $key . '|' . $med . '|' . $stay ] = array( $w['state'], $w['n'], $w['run_no'], $w['next_due'], $w['shift'], $w['projected_last'], counted( $w ) );
			}
		}
	}
	$out['shift'] = $m['shift'];
	$out['held']  = $m['held'];
	$out['steps'] = $m['todo_steps'];
	return $out;
}

/* ------------------------------------------------------------------ */
echo "1. A fence never heals a broken run (REVIEW MUST 1)\n";

// Metro 02, 04 given; 06 missed; nothing by 12-08: broken (04 + 3 = 07 was the last day). A new run from the
// next dose: 08 + 4 × 2 = 16 against the planned 5th on 12-10 → shift 6; the bath day 16 + 6 = 22.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$before = m( $s, d( 8 ) );
$w      = walk( $before, 'b5', 'metro', $g );
check( 'on 12-08 the run is broken: one red line, the new run asked, shift 6', 'broken' === $w['state'] && 6 === $before['shift'][ $g ] && 1 === $before['count'], json_encode( texts( $before ) ) );
check( '…the block says a new run starts', says( $before, $g, 'metro', 'New run, dose 1 of 5 (no dose since 12-04-26).' ), (string) line_of( $before, $g, 'metro' ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 8 ) ) );
$after = m( $s, d( 8 ) );
check( '"Count missed steps from today" on 12-08: the red line goes', 0 === $after['count'], json_encode( texts( $after ) ) );
check_same( '…the walk, the shift and the block\'s words stay exactly as they were', plan_facts( $before ), plan_facts( $after ) );
// A metro dose that afternoon is dose 1 of a new run, not an on-time dose 3.
metro( $s, 5, d( 8 ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( '…the dose given that day is dose 1 of the new run (run 2), the next 12-10', 2 === $w['run_no'] && d( 10 ) === $w['next_due'] && '12-02 12-04 12-08' === counted( $w ), json_encode( $w ) );

// The same broken run with a later bag (one more fish of the line typed on 12-08) and with the Received day retyped.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$before   = plan_facts( m( $s, d( 8 ) ) );
$s->clock = d( 8 ) . ' 15:00:00';
$s->record_event( $g, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => tank_id( $s, 511 ), 'event_at' => Store::site_noon_utc( d( 8 ) ) ), d( 8 ), $settings );
check_same( 'a later bag typed on 12-08: the walk and the shift stay', $before, plan_facts( m( $s, d( 8 ) ) ) );
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . d( 1 ), 'event_at' => Store::site_noon_utc( d( 8 ) ) ), d( 8 ), $settings );
check_same( '…and the Received day retyped (the same day) on 12-08', $before, plan_facts( m( $s, d( 8 ) ) ) );

// Metro 06 missed, 08 given (4 apart): a new run 08, 10, 12, 14, 16 → shift 6. Pressing the button, or one more
// bag, on 12-09 changes none of it.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ) ) );
$m = m( $s, d( 9 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( '4 apart (04 → 08): a new run from 08, next 12-10, the finish 6 days later', 2 === $w['run_no'] && d( 10 ) === $w['next_due'] && 6 === $m['shift'][ $g ], json_encode( $w ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 9 ) ) );
check_same( '…"Count missed steps from today" on 12-09 changes nothing of it', plan_facts( $m ), plan_facts( m( $s, d( 9 ) ) ) );
// A change of the schedule itself is new plan: windows closed before it with no dose are taken as given.
opt( array( 'since' => '2026-11-01', 'plan' => array( 't:14 Day CM' => d( 9 ) ) ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( '…the schedule saved on 12-09 is new plan: the 06 window is taken as given (06a), the run whole', 1 === $w['run_no'] && '12-02 12-04 12-06a 12-08' === counted( $w ), json_encode( $w ) );

/* ------------------------------------------------------------------ */
echo "2. A real dose wins over an assumed one (FUZZ D)\n";

// The fluke treatment's first dose was planned for 12-08 and went in on 12-10 (2 days late). Day 7 after it is
// 12-16/12-17. Whatever is pressed on 12-11 (the button, the install day, a schedule save), the second is asked
// on 12-16, never 12-14.
foreach ( array(
	'no fence'                       => array( 'since' => '2026-11-01' ),
	'Count missed steps from today' => array( 'since' => '2026-11-01', 'reset' => d( 11 ) ),
	'the install day'                => array( 'since' => d( 11 ) ),
	'the schedule saved'             => array( 'since' => '2026-11-01', 'plan' => array( 'b5' => d( 11 ) ) ),
) as $label => $option ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array( 'fluke@' . d( 8 ), 'fluke@' . d( 14 ) ) );
	fluke( $s, 5, d( 10 ) );
	opt( $option );
	$w14 = walk( m( $s, d( 14 ) ), 'b5', $fk, $g );
	$m16 = m( $s, d( 16 ) );
	$w16 = walk( $m16, 'b5', $fk, $g );
	check( $label . ': the first dose is the real one of 12-10; nothing asked 12-14; the second due 12-16', '12-10' === counted( $w16 ) && 'upcoming' === $w14['state'] && 'due' === $w16['state'] && d( 16 ) === $w16['next_due'], json_encode( array( $w14['state'], $w16 ) ) );
	check( '…and asked on 12-16 as dose 2 of 2', null !== line_of( $m16, $g, $fk ) );
}
// The same with metro: a whole run assumed before the install day, then real doses: no dose is assumed within
// the gap of a real one (a schedule whose run was given on its days reads the same as without a fence).
$s = fresh( array( 'since' => d( 7 ) ) );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( 'every dose given on its day, install day 12-07: nothing assumed', '12-02 12-04 12-06 12-08' === counted( $w ) && 0 === m( $s, d( 9 ) )['shift'][ $g ], json_encode( $w ) );

/* ------------------------------------------------------------------ */
echo "3. The doses of a finished run are read however long ago (REVIEW MUST 2)\n";

$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ) );
foreach ( array( 17, 31, 61, 66, 70, 120, 200 ) as $day ) {
	$m = m( $s, d( $day ) );
	$w = walk( $m, 'b5', 'metro', $g );
	check( 'still in the Spa on day ' . $day . ' (' . d( $day ) . '): nothing listed, the run done, shift 0', 0 === $m['count'] && 'done' === $w['state'] && 0 === $m['shift'][ $g ] && 'done' === walk( $m, 'b5', $fk, $g )['state'], json_encode( array( texts( $m ), $m['shift'] ) ) );
}
// The read starts three days before the earliest open QT start, never more than 400 days back.
check( 'the read starts 3 days before the earliest QT start', method_exists( Store::class, 'missed_read_from' ) );
check( '…from it', ! method_exists( Store::class, 'missed_read_from' ) ? false : Replay::add_days( d( 1 ), -3 ) === Store::missed_read_from( d( 120 ), array( array( 'qt_start_date' => d( 1 ), 'checkin_date' => d( 1 ) ) ) ) );
check( '…never more than 400 days back', ! method_exists( Store::class, 'missed_read_from' ) ? false : Replay::add_days( d( 900 ), -400 ) === Store::missed_read_from( d( 900 ), array( array( 'qt_start_date' => d( 1 ), 'checkin_date' => d( 1 ) ) ) ) );

/* ------------------------------------------------------------------ */
echo "4. The copper start is judged in the water of its day (FUZZ A, A2, C)\n";

// A: in Spa 600 on its QT start day (12-01), nothing ever logged there; copper went into Spa 500 that day. Moved to
// Spa 500 on 12-02. Still held on 12-03: no copper in the water it stood in on 12-01.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
$m = m( $s, d( 2 ) );
check( 'A: held on 12-02 in Spa 600', array( $g ) === $m['held'] && 'b6' === $m['items'][0]['water'] );
move( $s, $g, 611, 511, d( 2 ) );
cu_read( $s, 5, d( 2 ) );
$m = m( $s, d( 3 ) );
check( 'A: moved to Spa 500 on 12-02: still held on 12-03, the line in Spa 600 (the water of 12-01)', array( $g ) === $m['held'] && 1 === $m['count'] && 'copper_start' === $m['items'][0]['kind'] && 'b6' === $m['items'][0]['water'] && d( 1 ) === $m['items'][0]['due'], json_encode( texts( $m ) ) );
// A2: the other way: held from the start (Spa 500 had nothing on 12-01; the copper went into Spa 600), moved to
// Spa 600 on 12-03. A reading logged later in Spa 500 changes nothing.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
move( $s, $g, 511, 611, d( 3 ) );
for ( $i = 3; $i <= 11; $i++ ) {
	cu_read( $s, 6, d( $i ) );
}
$m12 = m( $s, d( 12 ) );
cu_read( $s, 5, d( 12 ), 1.6 );
$m13 = m( $s, d( 13 ) );
check( 'A2: held on 12-12 and 12-13 alike, one line each day, in Spa 500', array( $g ) === $m12['held'] && array( $g ) === $m13['held'] && 1 === $m12['count'] && 1 === $m13['count'] && 'b5' === $m13['items'][0]['water'], json_encode( array( texts( $m12 ), texts( $m13 ) ) ) );
// A move on the QT start day: copper in the morning water counts.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
move( $s, $g, 511, 611, d( 1 ) );
check( 'moved to Spa 600 on its QT start day, copper went into Spa 500 that morning: started', array() === m( $s, d( 2 ) )['held'] );
// A group received into the Clean Room (no quarantine water) and moved into Spa 500 on 12-03: judged on 12-03.
$s = fresh();
$g = group( $s, 121, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 121, 511, d( 3 ) );
$m = m( $s, d( 4 ) );
check( 'in the Clean Room on its QT start day, into Spa 500 on 12-03 with no copper: held, judged on 12-03', array( $g ) === $m['held'] && d( 3 ) === $m['items'][0]['due'] && false !== strpos( $m['items'][0]['text'], '12-03-26' ), json_encode( texts( $m ) ) );
cu_dose( $s, 5, d( 3 ) );
check( '…copper in Spa 500 on 12-03: started', array() === m( $s, d( 4 ) )['held'] );
// C: "The water already had copper" ends the hold (it used to hide the line and leave the fish fed only, for good).
$s = fresh();
cu_read( $s, 5, '2026-11-30', 2.39 );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$m = m( $s, d( 2 ) );
$r = answer( $s, d( 2 ), $m['items'][0], 'hadcu' );
check( 'C: the answer is taken', isset( $r['message'] ), json_encode( $r ) );
cu_read( $s, 5, d( 2 ) );
$m = m( $s, d( 3 ) );
check( '…on 12-03 the group is not held: its copper test and runs are judged', array() === $m['held'] && 'upcoming' !== walk( $m, 'b5', 'metro', $g )['state'] && in_array( 'Copper test', array_column( $m['todo_steps'][ $g ], 'label' ), true ), json_encode( array( $m['held'], texts( $m ) ) ) );
// A held group is held however long ago its day was: 45 days on, still held, still one line.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$m = m( $s, d( 46 ) );
check( 'no copper ever, 45 days on: still held, one line', array( $g ) === $m['held'] && 1 === $m['count'] && 'copper_start' === $m['items'][0]['kind'], json_encode( texts( $m ) ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 46 ) ) );
check( '…"Count missed steps from today" does not start a QT: still held and listed', array( $g ) === m( $s, d( 46 ) )['held'] && 1 === m( $s, d( 46 ) )['count'] );
// "It went in on 12-01 — log it now" for a group that has moved since: written in the water of 12-01, once.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
move( $s, $g, 611, 511, d( 2 ) );
$m      = m( $s, d( 3 ) );
$item   = item_of( $m, 'copper_start' );
$before = count( $s->logs );
$r1     = answer( $s, d( 3 ), $item, 'logcu', array( 'amount' => '30', 'unit' => 'ml' ) );
$r2     = answer( $s, d( 3 ), $item, 'logcu', array( 'amount' => '30', 'unit' => 'ml' ) );
$rows   = array_slice( $s->logs, $before );
check( '"log it now" for the copper start: one copper row, in Spa 600 on 12-01; the same press again is refused', isset( $r1['message'] ) && isset( $r2['error'] ) && 1 === count( $rows ) && 6 === (int) $rows[0]['building_id'] && 0 === strpos( $rows[0]['logged_at'], d( 1 ) ), json_encode( array( $r1, $r2, $rows ) ) );
check( '…and the group is not held any more', array() === m( $s, d( 3 ) )['held'] );

/* ------------------------------------------------------------------ */
echo "5. A run line belongs to the water of its day (FUZZ B, B2)\n";

// B: Spa 600 on CQ (no Metronidazole) from 12-01, moved to Spa 500 (14 Day CM) on 12-08. Metro was never asked
// where it stood. On 12-09: ONE line says the run has to start, in Spa 500, with no "log it now" for a day it
// was in Spa 600. The fluke's first dose (12-08) was due the day it came: that line is Spa 500's, logged once.
$s                           = fresh();
$s->buildings[6]['schedule'] = 'CQ';
$g                           = group( $s, 611, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
for ( $i = 2; $i <= 7; $i++ ) {
	cu_read( $s, 6, d( $i ) );
}
move( $s, $g, 611, 511, d( 8 ) );
cu_read( $s, 5, d( 8 ) );
$m     = m( $s, d( 9 ) );
$runs  = array_values( array_filter( $m['items'], static function ( $i ) {
	return 'run' === $i['kind'] && 'metro' === $i['med'];
} ) );
check( 'B: one Metronidazole line, in Spa 500, broken (the run never started), no "log it now"', 1 === count( $runs ) && 'b5' === $runs[0]['water'] && 'broken' === $runs[0]['state'] && ! in_array( 'done', verbs( $runs[0], d( 9 ) ), true ), json_encode( texts( $m ) ) );
check_same( '…in words that name no day it stood elsewhere', 'Building 500 · Metronidazole: no dose is logged for this run; it was due before these fish came into this water. The next dose starts the run: it and 4 more, every other day.', $runs[0]['text'] );
check( '…the block says the next dose starts the run', says( $m, $g, 'metro', 'Dose 1 of 5, late (it was due 12-02-26): this dose starts the run.' ), (string) line_of( $m, $g, 'metro' ) );
$fl = null;
foreach ( $m['items'] as $i ) {
	if ( 'run' === $i['kind'] && $fk === $i['med'] ) {
		$fl = $i;
	}
}
$before = count( $s->logs );
$r1     = answer( $s, d( 9 ), $fl, 'done', array( 'amount' => '2', 'unit' => 'g' ) );
$r2     = answer( $s, d( 9 ), $fl, 'done', array( 'amount' => '2', 'unit' => 'g' ) );
$rows   = array_slice( $s->logs, $before );
check( '…the fluke line of 12-08 (it stood in Spa 500 that day): logged once in Spa 500, the same press refused', null !== $fl && isset( $r1['message'] ) && isset( $r2['error'] ) && 1 === count( $rows ) && 5 === (int) $rows[0]['building_id'], json_encode( array( $r1, $r2, $rows ) ) );
// B2: both on 14 Day CM. Metro due 12-02 missed in Spa 600; moved to Spa 500 on 12-03. On 12-03 nothing is listed
// (the day it was due it stood in Spa 600, where no group is now); on 12-04 one broken line in Spa 500.
$s = fresh();
$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 6, d( 1 ) );
cu_dose( $s, 6, d( 2 ) );
cu_read( $s, 6, d( 2 ) );
move( $s, $g, 611, 511, d( 3 ) );
cu_read( $s, 5, d( 3 ) );
$m3 = m( $s, d( 3 ) );
$m4 = m( $s, d( 4 ) );
check( 'B2: on 12-03 nothing about 12-02 in Spa 500', 0 === $m3['count'], json_encode( texts( $m3 ) ) );
$item = item_of( $m4, 'run' );
check( '…on 12-04 one broken line in Spa 500, no "log it now"', 1 === count( array_filter( $m4['items'], static function ( $i ) {
	return 'run' === $i['kind'];
} ) ) && 'b5' === $item['water'] && 'broken' === $item['state'] && ! in_array( 'done', verbs( $item, d( 4 ) ), true ), json_encode( texts( $m4 ) ) );
// A group moved the day after a missed dose (metro 06 missed in Spa 500, moved to Spa 600 on 12-07).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
move( $s, $g, 511, 611, d( 7 ) );
cu_read( $s, 6, d( 7 ) );
$m7 = m( $s, d( 7 ) );
check( 'moved the day after a missed dose: on 12-07 nothing is listed (the dose was Spa 500\'s); the block says today is its last day', 0 === $m7['count'] && says( $m7, $g, 'metro', 'Dose 3 of 5 was due 12-06-26: today is the last day this run holds.' ), json_encode( array( texts( $m7 ), line_of( $m7, $g, 'metro' ) ) ) );
cu_read( $s, 6, d( 8 ) );
$m8   = m( $s, d( 8 ) );
$item = item_of( $m8, 'run' );
check( '…on 12-08 one broken line in Spa 600, no "log it now"; the block: a new run', null !== $item && 'b6' === $item['water'] && 'broken' === $item['state'] && ! in_array( 'done', verbs( $item, d( 8 ) ), true ) && says( $m8, $g, 'metro', 'New run, dose 1 of 5 (no dose since 12-04-26).' ), json_encode( texts( $m8 ) ) );
// A run line of a day it stood here: "log it now" writes here, once; the row already there is never written twice.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
$m      = m( $s, d( 7 ) );
$item   = item_of( $m, 'run' );
$before = count( $s->logs );
$r1     = answer( $s, d( 7 ), $item, 'done', array( 'amount' => '5', 'unit' => 'g' ) );
$r2     = answer( $s, d( 7 ), $item, 'done', array( 'amount' => '5', 'unit' => 'g' ) );
check( 'metro due 12-06 logged late on 12-07: one row; the same press again refused', isset( $r1['message'] ) && isset( $r2['error'] ) && 1 === count( $s->logs ) - $before && 0 === m( $s, d( 7 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "6. The first dose of the water a group came into counts for it (FUZZ E)\n";

// G in Spa 500 from 12-01: metro 02, 04. H in Spa 600 from 12-02 (its metro days 03, 05, 07 …), dosed 03 and 05.
// G moves to Spa 600 on 12-05 (dosed that day): Spa 600's 05 counts for G in the place of its 04 — its next dose
// is 07 with H, never 06; its run is one day behind its plan (02, 05, 07, 09, 11 → shift 1).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 4 ) );
$h = group( $s, 611, 'Test Blenny', 2, d( 2 ) );
perfect( $s, 6, d( 2 ), d( 2 ), d( 5 ) );
move( $s, $g, 511, 611, d( 5 ) );
cu_read( $s, 6, d( 6 ) );
$m  = m( $s, d( 6 ) );
$wg = walk( $m, 'b6', 'metro', $g );
check( 'G (moved into Spa 600 on 12-05, dosed that day): next metro 12-07 with H, none asked on 12-06', d( 7 ) === $wg['next_due'] && d( 7 ) === walk( $m, 'b6', 'metro', $h )['next_due'] && null === line_of( $m, $g, 'metro' ) && 0 === $m['count'], json_encode( $wg ) );
check( '…the run counts two doses so far (02 and 05), the finish one day later', '12-02 12-05' === counted( $wg ) && 1 === $m['shift'][ $g ], json_encode( $wg ) );
// The same when the new water is dosed the day AFTER the group came in: G (Spa 500: 02, 04) moves to Spa 600 on
// 12-04; H there (from 12-02) is dosed 03, 05. Spa 600's 05 is G's first dose there: in the place of 04, next 07.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 4 ) );
$h = group( $s, 611, 'Test Blenny', 2, d( 2 ) );
perfect( $s, 6, d( 2 ), d( 2 ), d( 5 ) );
move( $s, $g, 511, 611, d( 4 ) );
cu_read( $s, 6, d( 6 ) );
$m  = m( $s, d( 6 ) );
$wg = walk( $m, 'b6', 'metro', $g );
check( 'G into Spa 600 on 12-04, Spa 600 dosed 12-05: next 12-07 with H, none asked on 12-06', '12-02 12-05' === counted( $wg ) && d( 7 ) === $wg['next_due'] && null === line_of( $m, $g, 'metro' ) && 0 === $m['count'], json_encode( array( $wg, texts( $m ) ) ) );

// Never further than the rule allows: G's first fluke dose 12-08 in Spa 500, moved to Spa 600 on 12-09, where H's
// first goes in on 12-12 (4 days after G's — closer than 6, more than one day later). G keeps its own second dose
// (12-14, 6 days after the dose it really had), it does not wait for Spa 600's 12-18.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ) );
$h = group( $s, 611, 'Test Blenny', 2, d( 5 ) );
perfect( $s, 6, d( 5 ), d( 5 ), d( 12 ) );
move( $s, $g, 511, 611, d( 9 ) );
$wg = walk( m( $s, d( 13 ) ), 'b6', $fk, $g );
check( 'G\'s fluke run keeps 12-08 (Spa 600\'s 12-12 is 4 days after it): its second due 12-14', '12-08' === counted( $wg ) && d( 14 ) === $wg['next_due'], json_encode( $wg ) );

// After the run, an extra follows the water's days: A's run is done on 12-10 (planned extra 12-12); C comes in on
// 12-11 and the water is dosed that day for C's first. A's extra moves to 12-13 with C — never asked on 12-12.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 11 ) );
$c = group( $s, 512, 'Test Blenny', 2, d( 11 ) );
metro( $s, 5, d( 11 ) );
$m  = m( $s, d( 12 ) );
$wa = walk( $m, 'b5', 'metro', $a );
check( 'A\'s planned extra follows the water (12-13 with C), nothing asked on 12-12', null === line_of( $m, $a, 'metro' ) && null === line_of( $m, $c, 'metro' ) && d( 13 ) === $wa['extras'][0]['date'] && d( 13 ) === walk( $m, 'b5', 'metro', $c )['next_due'], json_encode( array( $wa['extras'], walk( $m, 'b5', 'metro', $c ) ) ) );

/* ------------------------------------------------------------------ */
echo "7. One red line per medication per water; last day and broken are two lines (FUZZ F, G)\n";

// F: metro 02, 04; 06 not given. 12-07 the last-day line, answered "Not done". 12-08 the run is broken: its own line.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$item = item_of( m( $s, d( 7 ) ), 'run' );
$r    = answer( $s, d( 7 ), $item, 'skip', array( 'reason' => 'ran out of it' ) );
check( 'F: "Not done" on the last day is taken', isset( $r['message'] ) && 'last_day' === $item['state'] );
$m8 = m( $s, d( 8 ) );
check( '…12-08: the broken run is its own red line', 1 === $m8['count'] && 'broken' === $m8['items'][0]['state'] && $m8['items'][0]['id'] !== $item['id'], json_encode( texts( $m8 ) ) );
$r = $m8['items'] ? answer( $s, d( 8 ), $m8['items'][0], 'skip', array( 'reason' => 'still out of it' ) ) : array();
check( '…answered, it stays answered while the run waits (12-09, 12-10)', isset( $r['message'] ) && 0 === m( $s, d( 9 ) )['count'] && 0 === m( $s, d( 10 ) )['count'] );
check( '…and the block still asks a new run', says( m( $s, d( 10 ) ), $g, 'metro', 'New run, dose 1 of 5 (no dose since 12-04-26).' ) );
// G: two groups a day apart (QT 12-01 and 12-02), copper in each day, no metro at all. One Metronidazole line.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 1 ) );
$b = group( $s, 512, 'Test Blenny', 2, d( 2 ) );
cu_dose( $s, 5, d( 2 ) );
cu_read( $s, 5, d( 2 ) );
cu_read( $s, 5, d( 3 ) );
foreach ( array( 3, 4, 5 ) as $day ) {
	$m    = m( $s, d( $day ) );
	$runs = array_values( array_filter( $m['items'], static function ( $i ) {
		return 'run' === $i['kind'] && 'metro' === $i['med'];
	} ) );
	check( 'G: on ' . d( $day ) . ' one Metronidazole line for Spa 500, naming the groups it is for', 1 === count( $runs ) && ( 3 === $day || array( $a, $b ) === $runs[0]['groups'] ), json_encode( texts( $m ) ) );
	cu_read( $s, 5, d( $day ) );
}
metro( $s, 5, d( 5 ) );
$m = m( $s, d( 5 ) );
check( '…one dose on 12-05 answers it for both', 0 === count( array_filter( $m['items'], static function ( $i ) {
	return 'run' === $i['kind'];
} ) ) && d( 7 ) === walk( $m, 'b5', 'metro', $a )['next_due'] && d( 7 ) === walk( $m, 'b5', 'metro', $b )['next_due'], json_encode( texts( $m ) ) );

/* ------------------------------------------------------------------ */
echo "8. The owner's runs, worked by hand\n";

// Metro on time: 02 04 06 08 10, the 6th (12) the planned extra.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ) );
$m = m( $s, d( 16 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( 'metro on time: done 12-10, the planned extra 12-12 given, shift 0', 'done' === $w['state'] && d( 10 ) === $w['last'] && 0 === $m['shift'][ $g ] && 0 === $m['count'] );
// 3 apart: 02 04 07 (late, still holds) 09 11 → the rest one day later, one extra offered on 13 (bath 17).
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 16 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ), 'metro@' . d( 10 ), 'metro@' . d( 12 ) ) );
foreach ( array( 7, 9, 11 ) as $day ) {
	metro( $s, 5, d( $day ) );
}
$m = m( $s, d( 13 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( '3 apart (04 → 07): red that day, the rest one day later, done 12-11, shift 1', 'done' === $w['state'] && d( 11 ) === $w['last'] && 1 === $m['shift'][ $g ] && array( d( 7 ) ) === $w['late'], json_encode( $w ) );
check( '…the planned extra 12-13 and one offered extra 12-15, both before the bath (12-17)', array( array( d( 13 ), 'planned' ), array( d( 15 ), 'offered' ) ) === array_map( static function ( $e ) {
	return array( $e['date'], $e['kind'] );
}, $w['extras'] ), json_encode( $w['extras'] ) );
// 4 apart: 02 04 08 → dose 1 of a new run: 08 10 12 14 16 → shift 6.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 6 ) ) );
$w = walk( m( $s, d( 9 ) ), 'b5', 'metro', $g );
check( '4 apart (04 → 08): a new run of 5 from 12-08 (to 12-16), shift 6', 2 === $w['run_no'] && d( 16 ) === $w['projected_last'] && 6 === $w['shift'] );
// The fluke treatment, the second dose 6, 7 or 9 days after the first (12-08).
foreach ( array( 14 => array( 'done', 0, '' ), 15 => array( 'done', 1, '' ), 17 => array( 'upcoming', 9, d( 23 ) ) ) as $day => $want ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 17 ), array( 'fluke@' . d( 14 ) ) );
	fluke( $s, 5, d( $day ) );
	$m = m( $s, d( 18 ) );
	$w = walk( $m, 'b5', $fk, $g );
	check( 'fluke 12-08 then ' . d( $day ) . ': ' . $want[0] . ', shift ' . $want[1] . ( '' !== $want[2] ? ', the next 6–7 days later (' . $want[2] . ')' : '' ), $want[0] === $w['state'] && $want[1] === $w['shift'] && $want[2] === (string) $w['next_due'], json_encode( $w ) );
}
// The first fluke dose 2 days late (12-10), "Count missed steps from today" the next day: the second 12-16/12-17.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 17 ), array( 'fluke@' . d( 8 ), 'fluke@' . d( 14 ) ) );
fluke( $s, 5, d( 10 ) );
opt( array( 'since' => '2026-11-01', 'reset' => d( 11 ) ) );
$w = walk( m( $s, d( 17 ) ), 'b5', $fk, $g );
check( 'first fluke dose 12-10, the button on 12-11: on 12-17 the second is still asked (last day)', 'last_day' === $w['state'] && d( 16 ) === $w['next_due'] && d( 17 ) === $w['last_ok'] );
// Two groups a day apart in one water: one rhythm, never metro two days running.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$b = group( $s, 512, 'Test Blenny', 2, d( 2 ) );
cu_dose( $s, 5, d( 1 ) );
cu_dose( $s, 5, d( 2 ) );
$asked = array();
for ( $day = 2; $day <= 14; $day++ ) {
	cu_read( $s, 5, d( $day ) );
	$m = m( $s, d( $day ) );
	if ( null !== line_of( $m, $a, 'metro' ) || null !== line_of( $m, $b, 'metro' ) ) {
		$asked[] = $day;
		metro( $s, 5, d( $day ) );
	}
	if ( null !== line_of( $m, $a, $fk ) || null !== line_of( $m, $b, $fk ) ) {
		fluke( $s, 5, d( $day ) );
	}
	check( 'two groups a day apart, ' . d( $day ) . ': no red line', 0 === $m['count'], json_encode( texts( $m ) ) );
}
$two = false;
for ( $i = 1; $i < count( $asked ); $i++ ) {
	$two = $two || 1 === $asked[ $i ] - $asked[ $i - 1 ];
}
check( '…metro asked every other day, never two days running (five and the planned extra)', ! $two && array( 2, 4, 6, 8, 10, 12 ) === $asked, json_encode( $asked ) );

fh_finish();
