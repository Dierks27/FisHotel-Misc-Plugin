<?php
/**
 * Missed steps (0.46.39, round 2, second part): what the rules check and
 * the round-2 list found after the two lines were built, each as the owner
 * would see it, with the working of each date by hand. Same world as
 * missed-lines-test.php (missed-helpers.php): Spa 500 (b5, tanks 511, 512)
 * and Spa 600 (b6, tanks 611, 621) on 14 Day CM; a group checked in on
 * 12-01-26 = day 1, so day N = 12-N-26: copper day 1 and 2, copper test
 * days 2–15, Metronidazole days 2, 4 … 12 (5 in a run, the 6th the planned
 * extra), the fluke treatment days 8 and 14, the bath and move day 16.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-alert-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once __DIR__ . '/missed-helpers.php';

use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Store;

/** The broken-run lines of one medication. */
function broken_lines( array $m, $med ) {
	return array_values(
		array_filter(
			$m['items'],
			static function ( $i ) use ( $med ) {
				return 'run' === $i['kind'] && $med === ( $i['med'] ?? '' ) && 'broken' === ( $i['state'] ?? '' );
			}
		)
	);
}

/* ------------------------------------------------------------------ */
echo "1. The alert line moves only by the four fences and a changed day 1 (RULES-CHECK-2)\n";

// Metro 02, 04 given; 06 missed; nothing on 07: on 12-08 the run is broken (04 + 3 = 07 was the last day it held).
// The broken line stays until answered, whatever is typed for the group afterwards that leaves its day 1 alone.
foreach ( array(
	'a bag of one more fish typed on 12-08 before the list is read' => static function ( $s, $g ) {
		global $settings;
		$s->clock = d( 8 ) . ' 13:00:00';
		$s->record_event( $g, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => tank_id( $s, 511 ), 'event_at' => Store::site_noon_utc( d( 8 ) ) ), d( 8 ), $settings );
	},
	'the Received day retyped to the same day on 12-09' => static function ( $s, $g ) {
		global $settings;
		$s->clock = d( 9 ) . ' 13:00:00';
		$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . d( 1 ), 'event_at' => Store::site_noon_utc( d( 9 ) ) ), d( 9 ), $settings );
	},
	'the QT start retyped to the same day on 12-09' => static function ( $s, $g ) {
		global $settings;
		$s->clock = d( 9 ) . ' 13:00:00';
		$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . d( 1 ), 'event_at' => Store::site_noon_utc( d( 9 ) ) ), d( 9 ), $settings );
	},
) as $label => $type ) {
	$s = fresh();
	$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	perfect( $s, 5, d( 1 ), d( 1 ), d( 10 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ), 'metro@' . d( 10 ) ) );
	$was = m( $s, d( 8 ) );
	$type( $s, $g );
	foreach ( array( 8, 9, 10 ) as $day ) {
		$m = m( $s, d( $day ) );
		check( $label . ': on ' . d( $day ) . ' the broken metro line is still listed (once)', 1 === count( broken_lines( $m, 'metro' ) ), json_encode( texts( $m ) ) );
	}
	check_same( '…and the walk, the shift and the block\'s words are those of 12-08 before it', plan_facts( $was ), plan_facts( m( $s, d( 8 ) ) ) );
}

// A changed day 1 is new plan for that group: a held group answered "Copper went in on this day" (12-03) on 12-06.
// Its days 12-04 and 12-05 were never shown with anything due (it was held: fed only), so no one-day step of them is
// listed. Its runs are read from the real doses (round 3: only the install day is ever assumed): Metronidazole dose
// 1 was due 12-04 (day 2 of 12-03), held to 12-05 — broken on 12-06, said in one red line.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
cu_dose( $s, 5, d( 3 ) );
$m = m( $s, d( 6 ) );
$r = answer( $s, d( 6 ), item_of( $m, 'copper_start' ), 'qt_on', array( 'date' => d( 3 ) ) );
check( 'held, answered on 12-06 "copper went in on 12-03": taken', isset( $r['message'] ), json_encode( $r ) );
$m    = m( $s, d( 6 ) );
$runs = array_values( array_filter( $m['items'], static function ( $i ) {
	return 'run' === $i['kind'];
} ) );
check( '…on 12-06 no one-day step of 12-04 or 12-05 is listed (QT start moved: day 1 is new); the metro run that got no dose is, once', array() === $m['held'] && 1 === $m['count'] && 1 === count( $runs ) && 'metro' === $runs[0]['med'] && d( 4 ) === $runs[0]['due'], json_encode( texts( $m ) ) );
$m = m( $s, d( 7 ) );
check( '…on 12-07 the copper test of 12-06 is (a day after the answer), no step before it', 1 === count( array_filter( $m['items'], static function ( $i ) {
	return 'copper_test' === $i['kind'] && d( 6 ) === $i['due'];
} ) ) && 0 === count( array_filter( $m['items'], static function ( $i ) {
	return 'run' !== $i['kind'] && strcmp( (string) $i['due'], d( 6 ) ) < 0;
} ) ), json_encode( texts( $m ) ) );

// day_one_changed() by itself: a bag, the same day retyped and a move never count; another day does; its undo too.
$s  = fresh();
$g  = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$ev = static function () use ( $s, $g ) {
	return $s->clock_events( array( $g ) );
};
$st = $s->stay( $g, d( 9 ), $settings );
check( 'day 1 never changed: ""', '' === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );
$s->clock = d( 3 ) . ' 15:00:00';
$s->record_event( $g, array( 'type' => 'arrival', 'qty' => 1, 'to_tank_id' => tank_id( $s, 511 ), 'event_at' => Store::site_noon_utc( d( 3 ) ) ), d( 3 ), $settings );
move( $s, $g, 511, 512, d( 3 ) );
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . d( 1 ), 'event_at' => Store::site_noon_utc( d( 3 ) ) ), d( 3 ), $settings );
check( '…a bag, a move and the QT start retyped to the same day: still ""', '' === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );
$s->clock = d( 5 ) . ' 15:00:00';
$s->record_event( $g, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . d( 2 ), 'event_at' => Store::site_noon_utc( d( 5 ) ) ), d( 5 ), $settings );
check( '…the QT start retyped to 12-02 on 12-05: 12-05', d( 5 ) === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );
$s->clock = d( 7 ) . ' 15:00:00';
$last     = $ev();
$s->undo_event( $s->stay( $g, d( 7 ), $settings ), end( $last ), $base, d( 7 ), $settings );
check( '…and taken back on 12-07: 12-07 (day 1 is 12-01 again: changed once more)', d( 7 ) === Missed::day_one_changed( $st, $ev(), d( 9 ), 'UTC' ) );

/* ------------------------------------------------------------------ */
echo "2. The desk To do and the phone Dose sheet read the room's history once (Other fix 3)\n";

/** The fake store, counting its two reads of open groups and tanks too. */
class Counting_Store extends Lines_Store {
	public $n = array();
	public function open_stays( array $filters, $today, array $settings ) {
		$this->n['open_stays'] = ( $this->n['open_stays'] ?? 0 ) + 1;
		return parent::open_stays( $filters, $today, $settings );
	}
}
// Four groups checked in on 12-09 (Spa 500 and Spa 600), copper on day 1: on 12-10 each water has the day-2 copper
// step to a level ("Copper Power to 2.4"), so the desk draws a dose line per water. 0.46.38 read the open groups
// 3 times for this page (the room, then once per dose line) and the phone's Dose sheet once; 2d31c11 read 5 and
// 2, and the tank log and the events 3 times on the desk.
$cost = static function () {
	global $settings;
	update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
	$s        = new Counting_Store();
	$s->clock = '2026-11-28 12:00:00';
	foreach ( array( 511, 512, 611, 621 ) as $num ) {
		$t  = $s->tank_by_number( $num );
		$id = $s->create_stay( array( 'species' => 'Test Goby', 'checkin_date' => d( 9 ), 'tank_id' => $t['id'] ) );
		$s->record_event( $id, array( 'type' => 'arrival', 'qty' => 3, 'to_tank_id' => $t['id'], 'event_at' => Store::site_noon_utc( d( 9 ) ) ), d( 9 ), $settings );
		cu_dose( $s, (int) $t['building_id'], d( 9 ) );
	}
	$s->n     = array();
	$s->reads = array();
	$r        = new ReflectionProperty( Missed::class, 'memo' );
	$r->setAccessible( true );
	$r->setValue( null, array() ); // A new request.
	return $s;
};
$s    = $cost();
$room = $s->room( d( 10 ), $settings, $protocols );
$desk = \FisHotel\Misc\Sections\Clean_Room\Admin_Temp::desk_doses( $s, \FisHotel\Misc\Sections\Clean_Room\Front_Desk::todo_screen( $room['todo'] ), d( 10 ), $settings, $protocols );
check( 'the desk To do with a dose line in each water: the history read once, the open groups no more than 0.46.38 (3)', 1 === ( $s->reads['logs_since'] ?? 0 ) && 1 === ( $s->reads['clock_events'] ?? 0 ) && ( $s->n['open_stays'] ?? 0 ) <= 3, json_encode( $s->n + $s->reads ) );
$s = $cost();
\FisHotel\Misc\Sections\Clean_Room\Dose::waters( $s, $s->tank_by_number( 511 ), d( 10 ), $settings, $protocols );
check( 'the phone Dose sheet: the history once, the open groups once (as 0.46.38)', 1 === ( $s->reads['logs_since'] ?? 0 ) && 1 === ( $s->reads['clock_events'] ?? 0 ) && 1 === ( $s->n['open_stays'] ?? 0 ), json_encode( $s->n + $s->reads ) );
// The answer never uses what the request read: after a write it reads again.
$s     = $cost();
$first = m( $s, d( 10 ) );
m( $s, d( 10 ) );
check( '…the same read twice in a request: the history once', 1 === ( $s->reads['logs_since'] ?? 0 ) );
cu_read( $s, 5, d( 10 ) );
m( $s, d( 10 ) );
check( '…a write in the same request (a reading) is seen by the next read', 2 === ( $s->reads['logs_since'] ?? 0 ) );

/* ------------------------------------------------------------------ */
echo "3. A temporary tank's \"copper went in on this day\": every check before any write (Other fix 4)\n";

/** A store that refuses to save a setup (the one refusal Temp_Tanks::edit() can still give after the checks). */
class Refusing_Store extends Lines_Store {
	public $refuse_setup = false;
	public function update_setup( $id, array $fields ) {
		return $this->refuse_setup ? false : parent::update_setup( $id, $fields );
	}
}
$temp_world = static function () use ( $settings ) {
	update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
	$s        = new Refusing_Store();
	$s->clock = '2026-11-20 18:00:00';
	\FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
	group( $s, 901, 'Test Wrasse', 1, d( 1 ) );
	return $s;
};
$s    = $temp_world();
$item = item_of( m( $s, d( 4 ) ), 'copper_start' );
$logs = count( $s->logs );
$s->refuse_setup = true;
$r    = answer( $s, d( 4 ), $item, 'qt_on', array( 'date' => d( 2 ), 'amount' => '1.4' ) );
check( 'the store refuses to move the first treatment day: refused, and no copper row written', isset( $r['error'] ) && $logs === count( $s->logs ) && d( 1 ) === $s->tank_by_number( 901 )['setup']['start_date'], json_encode( $r ) );
$s->refuse_setup = false;
$r    = answer( $s, d( 4 ), $item, 'qt_on', array( 'date' => d( 2 ), 'amount' => '1.4' ) );
check( '…taken once the store saves: the day moved, one copper row on 12-02 and the answer note (round 3: the record that it started)', isset( $r['message'] ) && $logs + 2 === count( $s->logs ) && 0 === strpos( (string) array_values( array_slice( $s->logs, $logs ) )[0]['logged_at'], d( 2 ) ) && d( 2 ) === $s->tank_by_number( 901 )['setup']['start_date'], json_encode( $r ) );

/* ------------------------------------------------------------------ */
echo "4. The copper-start answers stay answerable however long after Received (Other fix 2)\n";

// A group received 12-01 with no copper ever: on 01-15-27 (day 46) it is held. Each answer that sets a QT start is
// taken, whatever the distance to Received, and says how far it is; every other way of setting a QT start keeps
// the 14-day limit.
foreach ( array(
	'qt_today' => array( array(), '2027-01-15', 'That is 45 days after Received.' ),
	'qt_on'    => array( array( 'date' => '2027-01-10', 'amount' => '34' ), '2027-01-10', 'That is 40 days after Received.' ),
	'qt_later' => array( array( 'date' => '2027-01-16' ), '2027-01-16', 'That is 46 days after Received.' ),
) as $verb => $case ) {
	$s    = fresh();
	$g    = group( $s, 511, 'Test Goby', 3, d( 1 ) );
	$item = item_of( m( $s, '2027-01-15' ), 'copper_start' );
	$r    = answer( $s, '2027-01-15', $item, $verb, $case[0] );
	check( $verb . ' 45 days after Received: taken, the QT start set, the words say how far', isset( $r['message'] ) && false !== strpos( $r['message'], $case[2] ) && $case[1] === $s->stay( $g, '2027-01-15', $settings )['qt_start_date'], json_encode( $r ) );
	$r2 = answer( $s, '2027-01-15', $item, $verb, $case[0] );
	check( '…the same press again is refused and writes nothing', isset( $r2['error'] ) );
}
$s    = fresh();
$g    = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$done = \FisHotel\Misc\Sections\Clean_Room\Qt_Start::set( $s, array( $g ), '2027-01-15', $base, '2027-01-15', $settings );
check( 'Qt_Start::set() anywhere else: still refused more than 14 days after Received', array( $g => 'late' ) === $done['refused'] && array() === $done['event_ids'], json_encode( $done ) );
check( '…and Replay::qt_start_check() by default too', 'late' === Replay::qt_start_check( '2027-01-15', null, d( 1 ), '2027-01-15', 'in_qt' ) && 'ok' === Replay::qt_start_check( '2027-01-15', null, d( 1 ), '2027-01-15', 'in_qt', null ) );

/* ------------------------------------------------------------------ */
echo "5. The new bath and move day is said as soon as it moves (Other fix 1)\n";

/** The block of a building on a day's To do (the list the desk and the phone draw). */
function block_of( $store, $today, $building_id ) {
	global $settings, $protocols;
	foreach ( $store->room( $today, $settings, $protocols )['todo']['blocks'] as $block ) {
		if ( (int) ( $block['building_id'] ?? 0 ) === (int) $building_id ) {
			return $block;
		}
	}
	return null;
}
// Metro 02, 04 given, 06 missed. On 12-07 the dose still holds: given today, the doses after it move one day, and
// the bath (planned day 16 = 12-16) moves to 12-17. On 12-08 the run is broken: a new run 08 … 16, the bath on
// 12-16 + 6 = 12-22.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$m7 = m( $s, d( 7 ) );
check_same( 'the last-day line says the new bath day', array( 'Building 500 · Metronidazole dose 3 of 5 was due 12-06-26 and is not logged. Today is the last day this run holds; the doses after it move one day later. The bath moves to 12-17-26.' ), texts( $m7 ) );
$b7 = block_of( $s, d( 7 ), 5 );
check_same( '…and the block a grey line', 'Bath and move to the Clean Room: now 12-17-26 (planned 12-16-26).', $b7['moved']['text'] ?? null );
$phone = \FisHotel\Misc\Sections\Clean_Room\Front_Desk::todo_screen( $s->room( d( 7 ), $settings, $protocols )['todo'], $settings );
check( '…the phone\'s list carries the same block line', 'Bath and move to the Clean Room: now 12-17-26 (planned 12-16-26).' === ( $phone['blocks'][0]['moved']['text'] ?? ( $phone['blocks'][1]['moved']['text'] ?? '' ) ), json_encode( array_column( $phone['blocks'], 'moved' ) ) );
$m8 = m( $s, d( 8 ) );
check_same( 'broken on 12-08: the broken line says the bath moves to 12-22', array( 'Building 500 · Metronidazole: no dose since 12-04-26 — the run is broken. The next dose starts a new run: it and 4 more, every other day. The bath moves to 12-22-26.' ), texts( $m8 ) );
check_same( '…the block: now 12-22-26', 'Bath and move to the Clean Room: now 12-22-26 (planned 12-16-26).', block_of( $s, d( 8 ), 5 )['moved']['text'] ?? null );
// Nothing moved: no line, the block as before.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ) );
check( 'every dose on its day: no moved line in the block', ! isset( block_of( $s, d( 7 ), 5 )['moved'] ) );

/* ------------------------------------------------------------------ */
echo "6. The Board's tank card of a held group says \"QT not started\" (Other fix 5)\n";

$s    = fresh();
$g    = group( $s, 511, 'Test Goby', 3, d( 1 ) );
$room = $s->room( d( 2 ), $settings, $protocols );
$tank = null;
foreach ( $room['tanks'] as $t ) {
	if ( 511 === (int) $t['number'] ) {
		$tank = $t;
	}
}
$card = \FisHotel\Misc\Sections\Clean_Room\Board_Lines::card( (array) $tank['occupants'], array() );
check_same( 'held (no copper on 12-01): the card\'s day reads "QT not started", not "day 2"', 'QT not started', \FisHotel\Misc\Sections\Clean_Room\Board_Lines::day_text( $card['lines'][0] ) );
check_same( '…and the group\'s own day in the line\'s list', 'QT not started', \FisHotel\Misc\Sections\Clean_Room\Admin::day_text( $tank['occupants'][0] ) );
require_once dirname( __DIR__ ) . '/class-app-board.php';
$app = \FisHotel\Misc\Sections\Clean_Room\App_Board::collect( $s, d( 2 ) );
check( '…the phone\'s Board card too', false !== strpos( json_encode( $app ), 'QT not started' ) && false === strpos( json_encode( $app ), '"day 2"' ), substr( json_encode( $app ), 0, 300 ) );
cu_dose( $s, 5, d( 1 ) );
$room = $s->room( d( 2 ), $settings, $protocols );
foreach ( $room['tanks'] as $t ) {
	if ( 511 === (int) $t['number'] ) {
		$tank = $t;
	}
}
check_same( 'copper logged on 12-01: "day 2" again', 'day 2', \FisHotel\Misc\Sections\Clean_Room\Board_Lines::day_text( \FisHotel\Misc\Sections\Clean_Room\Board_Lines::card( (array) $tank['occupants'], array() )['lines'][0] ) );

/* ------------------------------------------------------------------ */
echo "7. The Board, Today and the phone's strip name the day the desk line names (Other fix 6)\n";

// Metro 02, 04; 06 missed. 12-07 (last day): the desk says "was due 12-06-26"; 12-08 (broken): "no dose since
// 12-04-26". The short texts say the same day, in the same words.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$m7 = m( $s, d( 7 ) );
check_same( '12-07: the Board line names 12-06-26 (the desk: "was due 12-06-26")', 'Missed: Metronidazole (12-06-26) — answer on To do', Missed::board_text( $m7, 'b5' ) );
$m8 = m( $s, d( 8 ) );
check_same( '12-08: the Board line names the day the desk names ("no dose since 12-04-26")', 'Missed: Metronidazole (no dose since 12-04-26) — answer on To do', Missed::board_text( $m8, 'b5' ) );
check( '…the phone\'s strip and the Today line too', false !== strpos( Missed::strip_text( $m8, 'b5' ), 'Metronidazole (no dose since 12-04-26)' ) && false !== strpos( (string) Missed::today_line( $m8, 'https://example.test/todo' )['text'] . ' ' . (string) ( Missed::today_line( $m8, 'https://example.test/todo' )['detail'] ?? '' ), 'Metronidazole in Building 500 (no dose since 12-04-26)' ), json_encode( array( Missed::strip_text( $m8, 'b5' ), Missed::today_line( $m8, 'https://example.test/todo' ) ) ) );

/* ------------------------------------------------------------------ */
echo "8. The grey day-7 words and the one-day range (Other fix 7)\n";

// The fluke treatment's first dose 12-08, none on 12-14. On 12-15 (day 7 after it, fine by the owner): the grey
// block line says so, never "was due".
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array( 'fluke@' . d( 14 ) ) );
$m = m( $s, d( 15 ) );
check( 'day 7: "Dose 2 of 2: today is day 7, the last day that still counts."', says( $m, $g, $fk, 'Dose 2 of 2: today is day 7, the last day that still counts.' ) && 0 === $m['count'], (string) line_of( $m, $g, $fk ) );
// Metro keeps its words: a red late dose.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
check( '…metro on its last day keeps "was due 12-06-26: today is the last day this run holds."', says( m( $s, d( 7 ) ), $g, 'metro', 'Dose 3 of 5 was due 12-06-26: today is the last day this run holds.' ) );
// A copper reading missed on 12-06, answered on 12-07: "Done late, on this day" can only be 12-07.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'cu@' . d( 6 ) ) );
$it = item_of( m( $s, d( 7 ) ), 'copper_test' );
$r  = answer( $s, d( 7 ), $it, 'late', array( 'date' => d( 5 ) ) );
check_same( 'a one-day range reads "Pick 12-07-26."', 'Pick 12-07-26.', $r['error'] ?? $r );
check_same( '…a longer one as before', 'Pick a day between 12-06-26 and 12-08-26.', Missed::pick_words( d( 6 ), d( 8 ) ) );

/* ------------------------------------------------------------------ */
echo "9. Never \"no dose since\" a day that was only assumed (Other fix 8)\n";

// Installed on 12-08 with no Metronidazole logged before it: the plan doses whose window closed before 12-08 count
// as given (02, 04, 06 — 06 held to 12-07); nothing on 08 or 09. On 12-10 the run is broken after the ASSUMED 06:
// no day is named. A new run from 12-10: 10 … 18 against the planned 5th on 12-10 → shift 8, the bath 12-16 + 8 =
// 12-24. (Round 3: only the install day is ever an assumption line; a schedule save is not.)
$s = fresh( array( 'since' => d( 8 ) ) );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 9 ), array( 'metro@' . d( 2 ), 'metro@' . d( 4 ), 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
$m = m( $s, d( 10 ) );
$w = walk( $m, 'b5', 'metro', $g );
check( 'the walk: 02a 04a 06a, broken on 12-10', '12-02a 12-04a 12-06a' === counted( $w ) && 'broken' === $w['state'], json_encode( $w ) );
// A real last dose keeps its day.
$s = fresh();
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
check( 'a real last dose (12-04): "no dose since 12-04-26" as before', false !== strpos( broken_lines( m( $s, d( 8 ) ), 'metro' )[0]['text'], 'no dose since 12-04-26' ) );
// The fluke treatment: its first dose (12-08) assumed before the install day 12-10; no second by 12-15.
$s = fresh( array( 'since' => d( 10 ) ) );
$g = group( $s, 511, 'Test Goby', 3, d( 1 ) );
perfect( $s, 5, d( 1 ), d( 1 ), d( 15 ), array( 'fluke@' . d( 8 ), 'fluke@' . d( 14 ) ) );
$m  = m( $s, d( 16 ) );
$it = null;
foreach ( $m['items'] as $i ) {
	if ( 'run' === $i['kind'] && $fk === $i['med'] ) {
		$it = $i;
	}
}
check( 'fluke after an assumed first dose: "was due by 12-15-26; no dose is logged for this run", never "7 days after 12-08-26"', null !== $it && false !== strpos( $it['text'], 'dose 2 was due by 12-15-26; no dose is logged for this run.' ) && false === strpos( $it['text'], '12-08-26' ), json_encode( texts( $m ) ) );

/* ------------------------------------------------------------------ */
echo "10. Every answer of every kind of line, pressed twice: taken once, the second refused, nothing written twice\n";

/** Rows and events of a store: what an answer writes. */
function written( $store ) {
	return count( $store->logs ) . '/' . count( $store->events );
}
$worlds = array(
	'copper reading (missed 12-06), on 12-07'           => static function () {
		$s = fresh();
		group( $s, 511, 'Test Goby', 3, d( 1 ) );
		perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'cu@' . d( 6 ) ) );
		return array( $s, d( 7 ), 'copper_test', 'b5' );
	},
	'copper step to 2.4 (missed 12-02), on 12-03'       => static function () {
		$s = fresh();
		group( $s, 511, 'Test Goby', 3, d( 1 ) );
		perfect( $s, 5, d( 1 ), d( 1 ), d( 3 ), array( 'cudose@' . d( 2 ), 'cu@' . d( 2 ), 'cu@' . d( 3 ) ) );
		return array( $s, d( 3 ), 'copper_step', 'b5' );
	},
	'metro on its last day (12-06 missed), on 12-07'    => static function () {
		$s = fresh();
		group( $s, 511, 'Test Goby', 3, d( 1 ) );
		perfect( $s, 5, d( 1 ), d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
		return array( $s, d( 7 ), 'run', 'b5' );
	},
	'metro broken (06 and 08 missed), on 12-08'         => static function () {
		$s = fresh();
		group( $s, 511, 'Test Goby', 3, d( 1 ) );
		perfect( $s, 5, d( 1 ), d( 1 ), d( 8 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ) ) );
		return array( $s, d( 8 ), 'run', 'b5' );
	},
	'metro broken in the water it left (moved 12-07)'   => static function () {
		$s = fresh();
		$g = group( $s, 611, 'Test Goby', 3, d( 1 ) );
		perfect( $s, 6, d( 1 ), d( 1 ), d( 6 ), array( 'metro@' . d( 6 ) ) );
		move( $s, $g, 611, 511, d( 7 ) );
		perfect( $s, 5, d( 1 ), d( 7 ), d( 8 ), array(), false );
		return array( $s, d( 8 ), 'run', 'b5' );
	},
	'a dose step that is not a run (Formalin, 14 Day CF)' => static function () {
		$s                           = fresh();
		$s->buildings[6]['schedule'] = '14 Day CF';
		group( $s, 611, 'Test Blenny', 2, d( 1 ) );
		cu_dose( $s, 6, d( 1 ) );
		cu_dose( $s, 6, d( 2 ) );
		for ( $i = 2; $i <= 6; $i++ ) {
			cu_read( $s, 6, d( $i ) );
		}
		log_on( $s, 6, d( 6 ), 'dose', \FisHotel\Misc\Sections\Clean_Room\Protocol::dose_text( 'formalin', 10, 'ml' ), 10 ); // So "done late, on 12-06" may be answered.
		return array( $s, d( 6 ), 'step', 'b6' );
	},
	'no copper on the QT start day (Spa 500)'           => static function () {
		$s = fresh();
		group( $s, 511, 'Test Goby', 3, d( 1 ) );
		cu_read( $s, 5, d( 0 ), 2.4 ); // The water had copper the day before: "already had copper" is offered.
		return array( $s, d( 4 ), 'copper_start', 'b5' );
	},
	'no copper on a temporary tank\'s first day'        => static function () {
		global $settings;
		$s = fresh();
		\FisHotel\Misc\Sections\Clean_Room\Front_Desk::perform( 'setup', array( 'store' => $s, 'settings' => $settings, 'today' => d( 1 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => d( 1 ) ) );
		group( $s, 901, 'Test Wrasse', 1, d( 1 ) );
		return array( $s, d( 4 ), 'copper_start', '' );
	},
);
$pressed = 0;
foreach ( $worlds as $label => $make ) {
	list( $s, $today, $kind, $water ) = $make();
	$item = item_of( m( $s, $today ), $kind, $water );
	if ( null === $item ) {
		check( $label . ': the line is there', false, json_encode( texts( m( $s, $today ) ) ) );
		continue;
	}
	foreach ( Missed::offers( $item, $today, $settings ) as $offer ) {
		list( $s, $today, $kind, $water ) = $make();
		$item = item_of( m( $s, $today ), $kind, $water );
		$more = array();
		if ( null !== $offer['date'] ) {
			$more['date'] = $offer['date']['value'];
		}
		if ( null !== $offer['amount'] ) {
			$more['amount'] = '34';
		}
		if ( $offer['value'] ) {
			$more['value'] = '2.4';
		}
		if ( $offer['reason'] ) {
			$more['reason'] = 'kit empty';
		}
		$r1   = answer( $s, $today, $item, $offer['verb'], $more );
		$once = written( $s );
		$r2   = answer( $s, $today, $item, $offer['verb'], $more );
		check( $label . ' — "' . $offer['label'] . '": taken once; again refused, nothing more written', isset( $r1['message'] ) && isset( $r2['error'] ) && written( $s ) === $once, json_encode( array( $r1, $r2 ) ) );
		$pressed++;
		if ( 'skip' === $offer['verb'] ) {
			// "Take back" pressed twice: the second is refused.
			$back = null;
			foreach ( m( $s, $today )['answered'] as $a ) {
				$back = $a;
			}
			$t1   = null === $back ? array() : answer( $s, $today, $item, 'off', array( 'row' => (string) $back['id'] ) );
			$once = written( $s );
			$t2   = null === $back ? array() : answer( $s, $today, $item, 'off', array( 'row' => (string) $back['id'] ) );
			check( $label . ' — "Take back" twice: taken once, again refused', isset( $t1['message'] ) && isset( $t2['error'] ) && written( $s ) === $once, json_encode( array( $t1, $t2 ) ) );
		}
	}
}
check( 'every answer of the eight kinds of line was pressed', $pressed >= 20, (string) $pressed );

fh_finish();
