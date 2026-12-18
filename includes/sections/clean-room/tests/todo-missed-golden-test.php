<?php
/**
 * Missed steps (0.46.39) change NOTHING when nothing was missed: four
 * invented rooms where every step goes in on its day — the fake store's
 * seeded layout with three groups in Spa 500 (two QT days) and one in the
 * Clean Room; a 14 Day CF building beside a 14 Day CM one; a temporary
 * quarantine tank beside a Trifecta building; a group waiting for its QT
 * start, a group moved to another building mid-run and a loss — are read
 * on every day from the day before the first QT start to the day after
 * the last bath, and the room (every tank with its occupants and its own
 * to-do) and the day's list are compared with
 * tests/fixtures/todo-missed-golden.json, which was WRITTEN BY THE
 * 0.46.38 CODE (this same file run inside a copy of 0.46.38 with
 * FH_GOLDEN_WRITE=<path>). The list's new 'missed' place is the only
 * difference allowed, and it must be empty. The desk's To do page is then
 * drawn with and without the missed reads: the same page, and no red box.
 * One more room with a miss shows the box, first, with no button in it.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/todo-missed-golden-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Todo;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

// What WordPress has and the stubs do not: enough to draw the tab here (as todo-dose-test.php).
if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = null ) {
		echo esc_html( $text );
	}
}
if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = null ) {
		echo esc_attr( $text );
	}
}
foreach ( array( 'selected', 'checked', 'disabled' ) as $fh_word ) {
	if ( ! function_exists( $fh_word ) ) {
		eval( 'function ' . $fh_word . '( $a, $b = true, $echo = true ) { $o = (string) $a === (string) $b ? " ' . $fh_word . '=\"' . $fh_word . '\"" : ""; if ( $echo ) { echo $o; } return $o; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- three one-line template stubs.
	}
}

$fh_settings  = Settings::get();
$fh_protocols = Settings::protocols();
// Days far ahead of any real clock: every "logged … ago" reads the same whenever this runs.
$fh_start = '2031-03-03';

function fh_day( $offset ) {
	global $fh_start;
	return Replay::add_days( $fh_start, $offset );
}

function fh_store() {
	$s        = new Fake_Store();
	$s->clock = '2031-02-20 18:00:00';
	return $s;
}

function fh_tank( Fake_Store $s, $number ) {
	return (int) $s->tank_by_number( $number )['id'];
}

function fh_group( Fake_Store $s, $tank, $species, $qty, $date ) {
	global $fh_settings;
	$id = $s->create_stay( array( 'species' => $species, 'checkin_date' => $date, 'tank_id' => fh_tank( $s, $tank ) ) );
	$s->record_event( $id, array( 'type' => 'arrival', 'qty' => $qty, 'to_tank_id' => fh_tank( $s, $tank ), 'event_at' => Store::site_noon_utc( $date ) ), $date, $fh_settings );
	return $id;
}

/**
 * Every step of a schedule logged on its day for a group on $start's clock, from $from to $through, on a
 * building (the whole water) or a tank (a temporary one): a dose of the medication a dose step names (a combo or
 * a dose naming none: its tick), a copper reading for the copper test, a tick for anything else; the feeding
 * never. The same day and the same entry are logged once.
 */
function fh_perfect( Fake_Store $s, array $where, array $steps, $area, $start, $from, $through ) {
	static $logged = array();
	for ( $date = $from; strcmp( $date, $through ) <= 0; $date = Replay::add_days( $date, 1 ) ) {
		$day = Replay::day_number( $start, $date );
		foreach ( Protocol::due( $steps, $day, $area ) as $step ) {
			$label = (string) $step['label'];
			$kind  = (string) $step['kind'];
			$log   = array( 'kind' => $kind, 'note' => Protocol::tick_key( $label ), 'value' => null );
			if ( 'feed' === $kind ) {
				continue;
			}
			if ( 'dose' === $kind && ! Todo::combo( $label ) && null !== Protocol::medication_key( $label ) ) {
				$med = Protocol::medication_key( $label );
				$log = 'copper' === $med ? array( 'kind' => 'dose', 'note' => Protocol::dose_text( 'copper', 30, 'ml' ), 'value' => 30 ) : array( 'kind' => 'dose', 'note' => Protocol::dose_text( $med, 2, 'g' ), 'value' => 2 );
			} elseif ( Protocol::is_copper_test( $step ) ) {
				$log = array( 'kind' => 'copper', 'note' => '', 'value' => 2.4 );
			}
			$key = spl_object_id( $s ) . '|' . json_encode( $where ) . '|' . $date . '|' . $log['kind'] . '|' . $log['note'];
			if ( isset( $logged[ $key ] ) ) {
				continue;
			}
			$logged[ $key ] = true;
			$log['logged_at'] = Store::site_noon_utc( $date );
			if ( isset( $where['tank'] ) ) {
				$s->log_tank( (int) $where['tank'], $log );
			} else {
				$s->log_building( (int) $where['building'], $log );
			}
		}
	}
}

/** Drop the write times (the clock of the run), at every depth. */
function fh_untimed( $value ) {
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$out = array();
	foreach ( $value as $k => $v ) {
		if ( in_array( (string) $k, array( 'created_at', 'updated_at' ), true ) ) {
			continue;
		}
		$out[ $k ] = fh_untimed( $v );
	}
	return $out;
}

$cm = $fh_protocols['templates']['14 Day CM'];
$cf = $fh_protocols['templates']['14 Day CF'];
$tf = $fh_protocols['templates']['Trifecta'];

// Room 1 — the seeded layout: Spa 500 with three groups (two QT days), a group in the Clean Room.
$r1 = fh_store();
fh_group( $r1, 511, 'Test Goby', 4, fh_day( 0 ) );
fh_group( $r1, 512, 'Test Blenny', 3, fh_day( 0 ) );
fh_group( $r1, 513, 'Test Clownfish', 2, fh_day( 2 ) );
fh_group( $r1, 121, 'Blue Test Wrasse', 1, fh_day( -10 ) );
fh_perfect( $r1, array( 'building' => 5 ), $cm, 'spa', fh_day( 0 ), fh_day( 0 ), fh_day( 18 ) );
fh_perfect( $r1, array( 'building' => 5 ), $cm, 'spa', fh_day( 2 ), fh_day( 2 ), fh_day( 18 ) );

// Room 2 — 14 Day CM in Spa 500 and 14 Day CF in Spa 600.
$r2                          = fh_store();
$r2->buildings[6]['schedule'] = '14 Day CF';
fh_group( $r2, 521, 'Test Goby', 5, fh_day( 1 ) );
fh_group( $r2, 611, 'Test Blenny', 2, fh_day( 0 ) );
fh_perfect( $r2, array( 'building' => 5 ), $cm, 'spa', fh_day( 1 ), fh_day( 1 ), fh_day( 18 ) );
fh_perfect( $r2, array( 'building' => 6 ), $cf, 'spa', fh_day( 0 ), fh_day( 0 ), fh_day( 18 ) );

// Room 3 — a temporary quarantine tank on 14 Day CM; Spa 600 on Trifecta.
$r3                          = fh_store();
$r3->buildings[6]['schedule'] = 'Trifecta';
Front_Desk::perform( 'setup', array( 'store' => $r3, 'settings' => $fh_settings, 'today' => fh_day( 0 ), 'tank' => null, 'base' => array( 'actor_id' => 8, 'source' => 'qr' ) ), array( 'slot' => 901, 'name' => 'Hospital', 'kind' => 'quarantine', 'gallons' => 10, 'template' => '14 Day CM', 'start_date' => fh_day( 0 ) ) );
fh_group( $r3, 901, 'Test Wrasse', 1, fh_day( 0 ) );
fh_group( $r3, 621, 'Test Goby', 2, fh_day( 1 ) );
fh_perfect( $r3, array( 'tank' => fh_tank( $r3, 901 ) ), $r3->tank_by_number( 901 )['setup']['steps'], '', fh_day( 0 ), fh_day( 0 ), fh_day( 18 ) );
fh_perfect( $r3, array( 'building' => 6 ), $tf, 'spa', fh_day( 1 ), fh_day( 1 ), fh_day( 18 ) );

// Room 4 — a group waiting for its QT start (it starts three days after it arrived), a group moved from Spa 500
// to Spa 600 on its day 5, a group with a loss.
$r4 = fh_store();
$w  = fh_group( $r4, 511, 'Test Goby', 6, fh_day( 0 ) );
$r4->record_event( $w, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . fh_day( 3 ), 'event_at' => Store::site_noon_utc( fh_day( 0 ) ) ), fh_day( 0 ), $fh_settings );
$m = fh_group( $r4, 512, 'Test Blenny', 2, fh_day( 0 ) );
$r4->record_event( $m, array( 'type' => 'move', 'from_tank_id' => fh_tank( $r4, 512 ), 'to_tank_id' => fh_tank( $r4, 611 ), 'event_at' => Store::site_noon_utc( fh_day( 4 ) ) ), fh_day( 4 ), $fh_settings );
$l = fh_group( $r4, 513, 'Test Clownfish', 3, fh_day( 0 ) );
$r4->record_event( $l, array( 'type' => 'loss', 'qty' => 1, 'event_at' => Store::site_noon_utc( fh_day( 6 ) ) ), fh_day( 6 ), $fh_settings );
fh_perfect( $r4, array( 'building' => 5 ), $cm, 'spa', fh_day( 0 ), fh_day( 0 ), fh_day( 18 ) );
fh_perfect( $r4, array( 'building' => 5 ), $cm, 'spa', fh_day( 3 ), fh_day( 3 ), fh_day( 18 ) );
fh_perfect( $r4, array( 'building' => 6 ), $cm, 'spa', fh_day( 0 ), fh_day( 4 ), fh_day( 18 ) );

$fh_rooms = array(
	'seeded' => $r1,
	'cm-cf'  => $r2,
	'temp'   => $r3,
	'moves'  => $r4,
);

// The medications this schedule runs as a treatment run (0.46.39): every plain dose that is not copper. Found from
// the template, so the same code runs inside a copy of 0.46.38 to write the fixture.
$fh_run_keys = array();
foreach ( $cm as $fh_step ) {
	$fh_key = 'dose' === (string) $fh_step['kind'] ? Protocol::medication_key( (string) $fh_step['label'] ) : null;
	if ( null !== $fh_key && 'copper' !== $fh_key ) {
		$fh_run_keys[ $fh_key ] = true;
	}
}

/**
 * The same data without the lines of those medications and without the counts they are in (left, total,
 * all_done): what must stay as 0.46.38 built it where two QT days share one water — there the runs follow the
 * water's one rhythm on purpose (a group counts every dose the water got on or after its QT start).
 */
function fh_norun( $value ) {
	global $fh_run_keys;
	if ( ! is_array( $value ) ) {
		return $value;
	}
	$list = array_keys( $value ) === range( 0, count( $value ) - 1 );
	$out  = array();
	foreach ( $value as $k => $v ) {
		if ( in_array( (string) $k, array( 'left', 'total', 'all_done' ), true ) ) {
			continue;
		}
		if ( is_array( $v ) && 'dose' === ( $v['kind'] ?? '' ) && isset( $v['label'] ) && isset( $fh_run_keys[ (string) Protocol::medication_key( (string) $v['label'] ) ] ) ) {
			continue;
		}
		$out[ $k ] = fh_norun( $v );
	}
	return $list ? array_values( $out ) : $out;
}

/** What the Dose sheet finds due in every water with fish (Dose::waters(): the system's and the tank's). */
function fh_dose_items( Fake_Store $s, array $tanks, $today ) {
	global $fh_settings, $fh_protocols;
	$out = array();
	foreach ( $tanks as $tank ) {
		if ( ! $tank['occupants'] ) {
			continue;
		}
		$w                               = Dose::waters( $s, $tank, $today, $fh_settings, $fh_protocols );
		$out[ (int) $tank['number'] ] = array( $w['system']['items'], $w['tank']['items'] );
	}
	return $out;
}

$got     = array();
$missing = array();
foreach ( $fh_rooms as $name => $store ) {
	for ( $i = -1; $i <= 19; $i++ ) {
		$today = fh_day( $i );
		$room  = $store->room( $today, $fh_settings, $fh_protocols );
		$todo  = $room['todo'];
		if ( array_key_exists( 'missed', $todo ) ) {
			if ( 0 !== (int) ( $todo['missed']['count'] ?? -1 ) ) {
				$missing[] = "$name $today: " . json_encode( array_column( $todo['missed']['items'], 'text' ) );
			}
			unset( $todo['missed'] );
		}
		$dose                   = fh_dose_items( $store, $room['tanks'], $today );
		$got[ $name ][ $today ] = array(
			'tanks'        => sha1( json_encode( fh_untimed( $room['tanks'] ) ) ),
			'todo'         => sha1( json_encode( fh_untimed( $todo ) ) ),
			'dose'         => sha1( json_encode( $dose ) ),
			'tanks_norun'  => sha1( json_encode( fh_norun( fh_untimed( $room['tanks'] ) ) ) ),
			'todo_norun'   => sha1( json_encode( fh_norun( fh_untimed( $todo ) ) ) ),
			'dose_norun'   => sha1( json_encode( fh_norun( $dose ) ) ),
		);
	}
}

$fixture = __DIR__ . '/fixtures/todo-missed-golden.json';
$write   = getenv( 'FH_GOLDEN_WRITE' );
if ( is_string( $write ) && '' !== $write ) {
	file_put_contents( $write, json_encode( $got, JSON_PRETTY_PRINT ) . "\n" );
	echo "written: $write\n";
	exit( 0 );
}

echo "1. Nothing missed: the room and the list as 0.46.38 built them\n";

$old = json_decode( (string) file_get_contents( $fixture ), true );
// One QT day per water (cm-cf, temp): everything as 0.46.38 built it — every tank, its occupants (with their
// planned Clean Room day and ACTION NEEDED) and its own to-do, the day's list, what the Dose sheet finds due.
// Two QT days in one water (seeded, moves): everything but the treatment-run lines as 0.46.38 built it; those
// follow the water's one rhythm (checked below).
$fh_shared = array( 'seeded', 'moves' );
$bad       = array();
$moved     = array();
foreach ( $old as $name => $days ) {
	foreach ( $days as $today => $parts ) {
		foreach ( $parts as $part => $sha ) {
			if ( ( $got[ $name ][ $today ][ $part ] ?? '' ) === $sha ) {
				continue;
			}
			if ( in_array( $name, $fh_shared, true ) && false === strpos( $part, '_norun' ) ) {
				$moved[ "$name $today" ] = true;
				continue;
			}
			$bad[] = "$name $today $part";
		}
	}
}
check( 'four rooms, 21 days each: every tank, its occupants and its own to-do, the day\'s list and the Dose sheet\'s due doses, as 0.46.38 (' . count( $old ) . ' rooms; the run lines of two QT days in one water apart)', 4 === count( $old ) && 84 === array_sum( array_map( 'count', $old ) ) && ! $bad, implode( ', ', array_slice( $bad, 0, 12 ) ) );
check( '…one QT day per water: not one difference at all', ! array_filter( array_keys( $moved ), static function ( $k ) { return 0 === strpos( $k, 'cm-cf' ) || 0 === strpos( $k, 'temp' ); } ) );
// Two QT days in one water, the seeded room: the first group starts 03-03 (its fluke doses 03-10 and 03-16), the
// second 03-05 (its own plan: 03-12 and 03-18). The second counts the water's 03-10 and 03-16 doses (on or after
// its QT start, 6 days apart): the fluke treatment is listed on those two days only, for both groups.
$fh_fluke = array();
for ( $i = -1; $i <= 19; $i++ ) {
	$room = $r1->room( fh_day( $i ), $fh_settings, $fh_protocols );
	foreach ( $room['todo']['blocks'] as $block ) {
		if ( 'system' !== $block['type'] || 500 !== (int) $block['number'] ) {
			continue; // Spa 500's water only (the Clean Room's group is on day 14 on 03-06: its own line, as before).
		}
		foreach ( $block['items'] as $item ) {
			if ( 'dose' === $item['kind'] && isset( $fh_run_keys[ (string) Protocol::medication_key( $item['label'] ) ] ) && 'metro' !== Protocol::medication_key( $item['label'] ) ) {
				$fh_fluke[] = fh_day( $i ) . ' ' . $item['label'] . ( '' !== $item['for'] ? ' [' . $item['for'] . ']' : '' );
			}
		}
	}
}
$fh_p = $cm[5]['label'];
$fh_q = $cm[6]['label'];
check_same( '…the seeded room\'s shared water: the fluke treatment on the water\'s two days only, for both groups (never on the second group\'s own 03-12 / 03-18)', array( '2031-03-10 ' . $fh_p, '2031-03-16 ' . $fh_q ), $fh_fluke );
check( '…the days that changed are days of the two shared waters\' runs: ' . implode( ', ', array_keys( $moved ) ), array( 'seeded 2031-03-10', 'seeded 2031-03-12', 'seeded 2031-03-16', 'seeded 2031-03-18', 'moves 2031-03-06', 'moves 2031-03-07', 'moves 2031-03-08', 'moves 2031-03-09', 'moves 2031-03-10', 'moves 2031-03-11', 'moves 2031-03-12', 'moves 2031-03-13', 'moves 2031-03-14', 'moves 2031-03-15', 'moves 2031-03-16', 'moves 2031-03-19' ) === array_keys( $moved ) );
check( '…and on every one of those days the new place is there and empty: nothing missed', ! $missing, implode( "\n       ", array_slice( $missing, 0, 6 ) ) );

echo "2. The desk's To do page: the same with and without the missed reads\n";

function fh_desk( Fake_Store $s, $today ) {
	global $fh_settings;
	ob_start();
	Admin_Temp::render_todo(
		array(
			'store'        => $s,
			'settings'     => $fh_settings,
			'today'        => $today,
			'tables_ok'    => true,
			'can_settings' => true,
		)
	);
	return (string) ob_get_clean();
}

/**
 * The page without its "Not checked for missed steps" block (round 5, S4: fish in or back from a temporary tank are
 * not checked; that block is the one thing the page may add for them). Cut by plain string search.
 */
function fh_without_unchecked( $html ) {
	$at = strpos( $html, '<p class="fh-cr-missed-unchecked">' );
	if ( false === $at ) {
		return $html;
	}
	$to = strpos( $html, "</p>\n", $at );
	return substr( $html, 0, $at ) . substr( $html, $to + 5 );
}

$same = array();
foreach ( $fh_rooms as $name => $store ) {
	foreach ( array( 0, 1, 2, 5, 8, 9, 14, 16, 17 ) as $i ) {
		$store->missed_off = false;
		$with              = fh_without_unchecked( fh_desk( $store, fh_day( $i ) ) );
		$store->missed_off = true;
		$without           = fh_desk( $store, fh_day( $i ) );
		$store->missed_off = false;
		// A day a shared water's run moved a line (above) draws that line where the run has it.
		if ( ( $with !== $without && ! isset( $moved[ $name . ' ' . fh_day( $i ) ] ) ) || false !== strpos( $with, 'fh-missed' ) ) {
			$same[] = $name . ' ' . fh_day( $i );
		}
	}
}
check( 'every room on nine days: the page is byte for byte the page without the reads (the shared water\'s run days apart), and no red box', ! $same, implode( ', ', $same ) );

echo "3. With a miss: the red box first, with its answers\n";

$s = fh_store();
fh_group( $s, 511, 'Test Goby', 4, fh_day( 0 ) );
fh_perfect( $s, array( 'building' => 5 ), $cm, 'spa', fh_day( 0 ), fh_day( 0 ), fh_day( 4 ) );
// Metro is due on day 6 (fh_day( 5 )) and not given; on day 7 (fh_day( 6 )) the run holds its last day.
$html = fh_desk( $s, fh_day( 6 ) );
$dom  = new DOMDocument();
libxml_use_internal_errors( true );
$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
libxml_clear_errors();
$xp  = new DOMXPath( $dom );
$box = $xp->query( '//section[@id="fh-missed"]' );
check( 'one red box, an alert, titled with the count', 1 === $box->length && 'alert' === $box->item( 0 )->getAttribute( 'role' ) && 'Missed — each one needs an answer (2)' === trim( $xp->query( './/h2', $box->item( 0 ) )->item( 0 )->textContent ), $html );
$lines = array();
$verbs = array();
foreach ( $xp->query( './/li[contains(@class,"fh-cr-missed__item")]', $box->item( 0 ) ) as $li ) {
	$lines[] = trim( $li->firstChild->textContent ); // The line's own words; its answers follow (step 6).
	$one     = array();
	foreach ( $xp->query( './/form', $li ) as $form ) {
		$one[] = $form->getAttribute( 'data-verb' );
	}
	$verbs[] = implode( ',', $one );
}
check_same( '…the lines: the run first, then the copper test of the day it was not read', array( 'Building 500 · Metronidazole dose 3 of 5 was due 03-08-31 and is not logged. Today is the last day this run holds; the doses after it move one day later. The bath moves to 03-19-31.', 'Building 500 · No copper reading on 03-08-31.' ), $lines );
check_same( '…each line with its answers (0.46.39 step 6): the run — log it now, not done; the copper test — log it now, done late, not done', array( 'done,skip', 'done,late,skip' ), $verbs );
check( '…first on the page: before the count line and every block', false !== strpos( $html, 'id="fh-missed"' ) && strpos( $html, 'id="fh-missed"' ) < strpos( $html, 'fh-cr-todo-top' ) );
check( '…and the count line says "· 2 missed", linked to the box', 1 === $xp->query( '//a[@class="fh-cr-todo-missed" and @href="#fh-missed" and normalize-space(.)="· 2 missed"]' )->length );

fh_finish();
