<?php
/**
 * Missed steps (0.46.39), step 6: the answers (Missed::answer(), the desk's
 * act todo_missed). Each answer writes exactly the rows it says and ends
 * the alert; a line no longer open, or shown otherwise by a stale page, is
 * refused and nothing is written; only someone allowed may answer (the
 * desk's request(): the Systems right and the nonce); a late
 * dose is a real dose row on its day, which the run and the Dose sheet both
 * read; the first-day copper answers move the QT start through Qt_Start
 * (its refusals in its own words, the alert staying); History shows every
 * answer in plain words, never the marker; nothing is answered twice;
 * "Take back" opens it again; "No extra dose" takes the offered extra off
 * the day's list. The 0.46.38 desk lines (the Copper reading row, the
 * level words and "Log this dose") work on a group whose QT start moved.
 *
 * Spa 500 (Building 500, water b5, tanks 511 #18, 512 #19) runs 14 Day CM;
 * Spa 600 (b6) runs 14 Day CF in part 3. A group checked in on 12-01-26 =
 * day 1. The first day judged is 11-01-26.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/missed-answer-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Admin;
use FisHotel\Misc\Sections\Clean_Room\Admin_Temp;
use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Courses;
use FisHotel\Misc\Sections\Clean_Room\Dose;
use FisHotel\Misc\Sections\Clean_Room\Missed;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Tests\Fake_Store;

// What WordPress has and the stubs do not: enough to draw the tab here (as todo-missed-golden-test.php).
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

update_option( Store::DB_VERSION_OPTION, Store::DB_VERSION );
update_option( Missed::OPTION, array( 'since' => '2026-11-01' ) );
$GLOBALS['fh_user_caps'][ Clean_Room::CAPABILITY ] = array( 8 );
$GLOBALS['fh_current_user']                       = 8;

$settings  = Settings::get();
$protocols = Settings::protocols();
$base      = array( 'actor_id' => 8, 'source' => 'manual' );

function d( $day ) {
	return sprintf( '2026-12-%02d', $day );
}

function fresh() {
	// A new store is another shop: its schedules have no history yet (0.46.39 round 4: the plan log lives in the
	// option, beside the first day judged, which stays).
	$option = get_option( Missed::OPTION );
	if ( is_array( $option ) ) {
		unset( $option['plans'], $option['bodies'] );
		update_option( Missed::OPTION, $option );
	}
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

/** The room's missed part on a day, fresh. */
function room_on( Fake_Store $store, $today ) {
	global $settings, $protocols;
	return Missed::for_request( $store, $today, $settings, $protocols );
}

/** The open item with that id (null when none). */
function item( array $room, $id ) {
	foreach ( $room['items'] as $item ) {
		if ( $item['id'] === $id ) {
			return $item;
		}
	}
	return null;
}

/** Post an answer for an item as the page showed it. */
function answer( Fake_Store $store, $today, array $item, $verb, array $fields = array() ) {
	global $settings, $protocols, $base;
	$store->clock = $today . ' 20:00:00'; // Typed on the afternoon of $today (UTC 20:00 = 14:00 shop time).
	return Missed::answer( $store, array_merge( array( 'verb' => $verb, 'id' => $item['id'], 'sig' => Missed::sig( $item ) ), $fields ), $base, $today, $settings, $protocols );
}

/** The rows written since a count. */
function since( Fake_Store $store, $count ) {
	return array_values( array_slice( $store->logs, $count, null, true ) );
}

/* ------------------------------------------------------------------ */
echo "1. A copper test not read: each answer, its rows, the alert ended\n";

// No copper reading on 12-05; on 12-06 "No copper reading on 12-05-26."
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ) ) );
$m  = room_on( $s, d( 6 ) );
$it = item( $m, 'b5|copper test|' . d( 5 ) );
check( 'the alert is there, with its answers: log it now (a reading), done late, not done', null !== $it && array( 'done', 'late', 'skip' ) === array_column( Missed::offers( $it, d( 6 ), $settings ), 'verb' ) );
$n = count( $s->logs );
$r = answer( $s, d( 6 ), $it, 'done', array( 'value' => '' ) );
check( '"log it now" without a reading: refused, nothing written', 'Type the reading (0 to 10).' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
$r   = answer( $s, d( 6 ), $it, 'done', array( 'value' => '2.31' ) );
$new = since( $s, $n );
check_same( '…with 2.31: the toast says which day it wrote', 'Logged for 12-05-26: copper 2.31 (entered 12-06-26).', $r['message'] ?? $r );
check( '…one row: a copper reading 2.31 ON 12-05 (noon shop time), typed today, "logged late 12-06-26"', 1 === count( $new ) && 'copper' === $new[0]['kind'] && 2.31 === $new[0]['value'] && Store::site_noon_utc( d( 5 ) ) === $new[0]['logged_at'] && 'logged late 12-06-26' === $new[0]['note'] && 5 === (int) $new[0]['building_id'] );
check( '…the alert has ended', null === item( room_on( $s, d( 6 ) ), 'b5|copper test|' . d( 5 ) ) );
check_same( 'History: the row on its day, and the day it was entered', 'copper 2.31 · Building 500, whole system (entered 12-06-26)', Admin::log_text( $new[0] + array( 'building_number' => 500 ) ) );
$r = answer( $s, d( 6 ), $it, 'done', array( 'value' => '2.31' ) );
check( 'the same answer again: no longer open, nothing written', 'That is no longer open — the list was redrawn.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n + 1 );

// Not done, with a reason.
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ) ) );
$it = item( room_on( $s, d( 6 ) ), 'b5|copper test|' . d( 5 ) );
$n  = count( $s->logs );
$r  = answer( $s, d( 6 ), $it, 'skip', array( 'reason' => 'no' ) );
check( '"Not done" with two letters: refused, nothing written', 'Why was it not done? A few words.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
$r   = answer( $s, d( 6 ), $it, 'skip', array( 'reason' => 'test kit empty' ) );
$new = since( $s, $n );
check_same( '…with a reason: the toast', 'Answered: Copper test of 12-05-26 — not done: test kit empty.', $r['message'] ?? $r );
check_same( '…one note row on the building, the sentence and its marker', array( 'note', 'Not done: test kit empty (Copper test, due 12-05-26) · missed:skip|b5|copper%20test|2026-12-05' ), array( $new[0]['kind'], $new[0]['note'] ) );
check( '…the alert has ended, and it is listed as answered lately', null === item( room_on( $s, d( 6 ) ), 'b5|copper test|' . d( 5 ) ) && 'Not done: test kit empty (Copper test, due 12-05-26)' === room_on( $s, d( 6 ) )['answered'][0]['text'] );
check_same( 'History: the answer in plain words, no marker, no "note:"', 'Not done: test kit empty (Copper test, due 12-05-26) · Building 500, whole system', Admin::log_text( array( 'building_number' => 500, 'created_at' => $new[0]['logged_at'] ) + $new[0] ) ); // An answer is written now: logged_at = created_at.
// Take back: open again; twice: refused.
$row = (int) $new[0]['id'];
$s->clock = d( 6 ) . ' 21:00:00';
$r   = Missed::answer( $s, array( 'verb' => 'off', 'row' => (string) $row ), $base, d( 6 ), $settings, $protocols );
check( '"Take back": one note row, the alert is open again', 'Taken back. It is open again.' === ( $r['message'] ?? '' ) && null !== item( room_on( $s, d( 6 ) ), 'b5|copper test|' . d( 5 ) ) && 0 === strpos( end( $s->logs )['note'], 'Taken back: Not done: test kit empty (Copper test, due 12-05-26) · missed:off|#' . $row ) );
$n = count( $s->logs );
$r = Missed::answer( $s, array( 'verb' => 'off', 'row' => (string) $row ), $base, d( 6 ), $settings, $protocols );
check( '…taken back twice: refused, nothing written', 'That is no longer open — the list was redrawn.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
check_same( 'History of the take-back: plain words', 'Taken back: Not done: test kit empty (Copper test, due 12-05-26) · Building 500, whole system', Admin::log_text( array( 'building_number' => 500, 'created_at' => end( $s->logs )['logged_at'] ) + end( $s->logs ) ) );

// Done late.
$it = item( room_on( $s, d( 7 ) ), 'b5|copper test|' . d( 5 ) );
$n  = count( $s->logs );
$r  = answer( $s, d( 7 ), $it, 'late', array( 'date' => d( 5 ) ) );
check( '"Done late" on its own due day: refused (between 12-06 and today)', 'Pick a day between 12-06-26 and 12-07-26.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
$r = answer( $s, d( 7 ), $it, 'late', array( 'date' => d( 6 ) ) );
check_same( '"Done late, on 12-06": the toast', 'Answered: Copper test of 12-05-26 — done late, 12-06-26.', $r['message'] ?? $r );
check( '…one note row with the marker; the alert has ended', 1 === count( since( $s, $n ) ) && 'Done late on 12-06-26 (Copper test, due 12-05-26) · missed:late|b5|copper%20test|2026-12-05|2026-12-06' === end( $s->logs )['note'] && null === item( room_on( $s, d( 7 ) ), 'b5|copper test|' . d( 5 ) ) );

/* ------------------------------------------------------------------ */
echo "2. Refused, nothing written: no longer missed, a stale page, nobody allowed\n";

$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 6 ), array( 'cu@' . d( 5 ) ) );
$it = item( room_on( $s, d( 6 ) ), 'b5|copper test|' . d( 5 ) );
$s->log_building( 5, array( 'kind' => 'copper', 'value' => 2.4, 'note' => '', 'logged_at' => Store::site_noon_utc( d( 5 ) ) ) ); // Another phone logged it.
$n = count( $s->logs );
$r = answer( $s, d( 6 ), $it, 'skip', array( 'reason' => 'test kit empty' ) );
check( 'no longer missed (logged meanwhile): refused, nothing written', 'That is no longer open — the list was redrawn.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 7 ), array( 'cu@' . d( 5 ) ) );
$it = item( room_on( $s, d( 7 ) ), 'b5|copper test|' . d( 5 ) );
$n  = count( $s->logs );
$r  = Missed::answer( $s, array( 'verb' => 'skip', 'id' => $it['id'], 'sig' => 'abcdef012345', 'reason' => 'test kit empty' ), $base, d( 7 ), $settings, $protocols );
check( 'a stale page (it showed the line otherwise): refused, nothing written', 'That is no longer open — the list was redrawn.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
$r = Missed::answer( $s, array( 'verb' => 'skip', 'id' => $it['id'], 'reason' => 'test kit empty' ), $base, d( 7 ), $settings, $protocols );
check( '…a post without the fingerprint: refused', 'That is no longer open — the list was redrawn.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
$GLOBALS['fh_current_user'] = 9;
$out                        = Admin_Temp::request( $s, array( 'act' => 'todo_missed', 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ), 'verb' => 'skip', 'id' => $it['id'], 'sig' => Missed::sig( $it ), 'reason' => 'test kit empty' ), d( 7 ), $settings );
check( 'someone without the Systems right, at the desk: refused, nothing written', 403 === $out['status'] && 'Unauthorized.' === $out['message'] && count( $s->logs ) === $n );
$GLOBALS['fh_current_user'] = 8;
$r                          = answer( $s, d( 7 ), $it, 'qt_today' );
check( 'an answer not offered for the line: refused', 'That answer is not offered for this line.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
$src = file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-admin-temp.php' );
check( 'the desk act todo_missed goes through request() (capability and nonce first) to Missed::answer()', in_array( 'todo_missed', Admin_Temp::DESK_ACTS, true ) && false !== strpos( $src, "\$result = Missed::answer( \$ctx['store'], \$raw, (array) \$ctx['base'], (string) \$ctx['today'], (array) \$ctx['settings'] );" ) );
$out = Admin_Temp::request( $s, array( 'act' => 'todo_missed', 'verb' => 'skip', 'id' => $it['id'], 'sig' => Missed::sig( $it ), 'reason' => 'test kit empty' ), d( 7 ), $settings );
check( '…without the nonce: refused, nothing written', 403 === $out['status'] && count( $s->logs ) === $n );
$out = Admin_Temp::request( $s, array( 'act' => 'todo_missed', 'nonce' => wp_create_nonce( Admin::NONCE_AJAX ), 'verb' => 'skip', 'id' => $it['id'], 'sig' => Missed::sig( $it ), 'reason' => 'test kit empty' ), d( 7 ), $settings );
check( '…with it: written, the page reloads with the answer', 200 === $out['status'] && ! empty( $out['reload'] ) && count( $s->logs ) === $n + 1 && 0 === strpos( $out['message'], 'Answered: Copper test of 12-05-26 — not done' ), json_encode( $out ) );

/* ------------------------------------------------------------------ */
echo "3. A medication run: a late dose is the real dose on its day\n";

// Metro 02, 04; not on 06. Today 12-07: dose 3 of 5 was due 12-06. It went in on 12-06 and was not logged.
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$m  = room_on( $s, d( 7 ) );
$it = item( $m, 'b5|course:metro|' . d( 6 ) );
check( 'the run alert, with log it now (an amount) and not done — never "done late" (the run follows real doses)', null !== $it && array( 'done', 'skip' ) === array_column( Missed::offers( $it, d( 7 ), $settings ), 'verb' ) && 1 === $m['shift'][ $a ] );
check( '…the amount in the unit a dose of it is logged in (g, as "Metronidazole 5.1 g"), not the rate\'s', 'g' === Missed::offers( $it, d( 7 ), $settings )[0]['amount']['unit'] );
$n   = count( $s->logs );
$r   = answer( $s, d( 7 ), $it, 'done', array( 'amount' => '5.1', 'unit' => 'g' ) );
$new = since( $s, $n );
check_same( '"It was done on 12-06-26 — log it now": the toast', 'Logged for 12-06-26: Metronidazole 5.1 g (entered 12-07-26).', $r['message'] ?? $r );
check( '…one dose row ON 12-06, "Metronidazole 5.1 g · logged late 12-07-26"', 1 === count( $new ) && 'dose' === $new[0]['kind'] && Store::site_noon_utc( d( 6 ) ) === $new[0]['logged_at'] && 'Metronidazole 5.1 g · logged late 12-07-26' === $new[0]['note'] );
$m    = room_on( $s, d( 7 ) );
$walk = $m['waters']['b5']['courses']['metro']['per_group'][ $a ];
check( '…the run reads it: 02, 04, 06 — on time again, the finish back where it was, no alert', array( d( 2 ), d( 4 ), d( 6 ) ) === array_column( $walk['counted'], 'date' ) && 0 === $m['shift'][ $a ] && 0 === $m['count'] );
$w = Dose::waters( $s, $s->tank_by_number( 511 ), d( 6 ), $settings, $protocols );
check( '…and so does the Dose sheet: the water\'s doses of 12-06 hold it', in_array( 'Metronidazole 5.1 g', array_column( $w['system']['doses'], 'text' ), true ) || false !== strpos( json_encode( $w['system']['doses'] ), 'Metronidazole' ), json_encode( $w['system']['doses'] ) );
$r = answer( $s, d( 7 ), $it, 'done', array( 'amount' => '5.1' ) );
check( '…answered twice: refused', 'That is no longer open — the list was redrawn.' === ( $r['error'] ?? '' ) );
// Without an amount: refused.
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 7 ), array( 'metro@' . d( 6 ) ) );
$it = item( room_on( $s, d( 7 ) ), 'b5|course:metro|' . d( 6 ) );
$n  = count( $s->logs );
$r  = answer( $s, d( 7 ), $it, 'done' );
check( 'a dose logged late without an amount: refused, nothing written', 'How much went in? Type the amount.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
// "Not done": the alert for 12-06 ends; the run is unchanged (it follows real doses).
$r = answer( $s, d( 7 ), $it, 'skip', array( 'reason' => 'ran out, ordered more' ) );
$m = room_on( $s, d( 7 ) );
check( '"Not done": the alert ends, the run is unchanged (dose 3 still due, the finish 1 day later)', isset( $r['message'] ) && 0 === $m['count'] && 1 === $m['shift'][ $a ] && 'last_day' === $m['waters']['b5']['courses']['metro']['per_group'][ $a ]['state'] );

/* ------------------------------------------------------------------ */
echo "4. A dose that is not a run: done late needs the dose on that day\n";

// Spa 600 on 14 Day CF: Formalin daily from day 5. Group in 611 from 12-01; copper in; Formalin not on 12-05.
$s                              = fresh();
$s->buildings[6]['schedule']    = '14 Day CF';
$g                              = group( $s, 611, 'Test Blenny', 2, d( 1 ) );
log_on( $s, d( 1 ), 'dose', Protocol::dose_text( 'copper', 17, 'ml' ), 17, 6 );
log_on( $s, d( 2 ), 'dose', Protocol::dose_text( 'copper', 17, 'ml' ), 17, 6 );
for ( $i = 2; $i <= 6; $i++ ) {
	log_on( $s, d( $i ), 'copper', '', 2.4, 6 );
}
$it = null;
foreach ( room_on( $s, d( 6 ) )['items'] as $candidate ) {
	if ( 'step' === $candidate['kind'] && 'Formalin' === $candidate['step'] ) {
		$it = $candidate;
	}
}
check( 'Formalin not dosed on 12-05: an alert on 12-06 (log it now with an amount, done late, not done)', null !== $it && array( 'done', 'late', 'skip' ) === array_column( Missed::offers( $it, d( 6 ), $settings ), 'verb' ) && null !== Missed::offers( $it, d( 6 ), $settings )[0]['amount'] );
$n = count( $s->logs );
$r = answer( $s, d( 6 ), $it, 'late', array( 'date' => d( 6 ) ) );
check( '"Done late, on 12-06" with no Formalin logged that day: refused, nothing written', 'Log the Formalin dose first, then answer.' === ( $r['error'] ?? '' ) && count( $s->logs ) === $n );
log_on( $s, d( 6 ), 'dose', Protocol::dose_text( 'formalin', 10, 'ml' ), 10, 6 );
$it = item( room_on( $s, d( 6 ) ), $it['id'] );
$r  = answer( $s, d( 6 ), $it, 'late', array( 'date' => d( 6 ) ) );
check( '…with the dose logged: answered, the alert ends', isset( $r['message'] ) && null === item( room_on( $s, d( 6 ) ), $it['id'] ) );

/* ------------------------------------------------------------------ */
echo "5. No copper on the QT start day: the answers move the QT start through Qt_Start\n";

// No copper on 12-01 (the QT start). 12-02: held.
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$it = item( room_on( $s, d( 2 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a );
check( 'held on 12-02: the answers offered', null !== $it && array( 'qt_today', 'logcu', 'qt_later' ) === array_column( Missed::offers( $it, d( 2 ), $settings ), 'verb' ) );
ob_start();
Admin_Temp::render_todo(
	array(
		'store'        => $s,
		'settings'     => $settings,
		'today'        => d( 2 ),
		'tables_ok'    => true,
		'can_settings' => true,
	)
);
$html = (string) ob_get_clean();
check( '…the desk\'s block says why the group has nothing due, and points to the answer', false !== strpos( $html, '<p class="fh-cr-fast fh-cr-qt-held">QT not started (no copper yet): 4 × Test Goby, Tank 511. Fed; nothing else is due for them. <a href="#fh-missed">' ) );
$n = count( $s->logs );
$e = count( $s->events );
$r = answer( $s, d( 2 ), $it, 'qt_today' );
// Round 3: the answer is the record that the QT started (it ends the hold by itself, with or without a copper row): one
// note row; and with no copper logged today it says to log it.
check_same( '"Copper went in today — QT starts today": Qt_Start\'s own words, how far after Received, and to log today\'s copper', 'QT started today for 1 group (4 fish). Received stays 12-01-26. That is 1 day after Received. Log today\'s copper on the To do list.', $r['message'] ?? $r );
$stay = $s->stay( $a, d( 2 ), $settings );
check( '…one qt_start note event (12-02) and one answer note; the QT start is 12-02, Received stays 12-01', count( $s->events ) === $e + 1 && count( $s->logs ) === $n + 1 && 'note' === end( $s->logs )['kind'] && false !== strpos( end( $s->logs )['note'], 'missed:started|b5|copper%20start|2026-12-02|' . $a ) && d( 2 ) === $stay['qt_start_date'] && d( 1 ) === $stay['checkin_date'] && Replay::NOTE_QT_START . d( 2 ) === end( $s->events )['note'] );
check( '…the alert has ended (12-02 is its day 1 now)', null === item( room_on( $s, d( 2 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a ) && 0 === room_on( $s, d( 2 ) )['count'] );
$sold = Replay::add_days( d( 2 ), (int) $settings['sale_ready_days'] );
check( '…the suggested Ready to ship day moved with the QT start (QT start + ' . (int) $settings['sale_ready_days'] . ' days)', false !== strpos( json_encode( $stay ), $sold ), json_encode( array_intersect_key( $stay, array_flip( array_filter( array_keys( $stay ), static function ( $k ) { return false !== strpos( $k, 'sale' ); } ) ) ) ) );
// The 0.46.38 desk lines on the moved day 1: "Copper Power to 2.0" due today with its level words and "Log this dose".
log_on( $s, d( 2 ), 'copper', '', 1.6 );
ob_start();
Admin_Temp::render_todo(
	array(
		'store'        => $s,
		'settings'     => $settings,
		'today'        => d( 2 ),
		'tables_ok'    => true,
		'can_settings' => true,
	)
);
$html = (string) ob_get_clean();
check( '…the desk on 12-02: the Copper reading row, "Copper Power to 2.0" for the moved day 1 with its level words and "Log this dose"', false !== strpos( $html, 'fh-cr-reading' ) && false !== strpos( $html, 'Copper Power to 2.0' ) && false !== strpos( $html, 'fh-cr-todo-dose' ) && false !== strpos( $html, '1.60' ) && false === strpos( $html, 'fh-cr-missed__item' ) ); // No red line (the answer is under "Answered lately").
// History's Undo of that QT start: the alert is back.
$event = end( $s->events );
$s->undo_event( $s->stay( $a, d( 3 ), $settings ), $event, $base, d( 3 ), $settings );
check( 'History\'s Undo of the QT start: held again on 12-03', null !== item( room_on( $s, d( 3 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a ) );

// Three days on, copper went in on 12-03 with nothing logged: "on 12-03" needs the amount.
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$it = item( room_on( $s, d( 4 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a );
check( 'on 12-04: "went in on <day>" offered for 12-02 … 12-03', in_array( 'qt_on', array_column( Missed::offers( $it, d( 4 ), $settings ), 'verb' ), true ) );
$n = count( $s->logs );
$e = count( $s->events );
$r = answer( $s, d( 4 ), $it, 'qt_on', array( 'date' => d( 3 ) ) );
check( '"Copper went in on 12-03" with no copper logged that day and no amount: refused, nothing written', 0 === strpos( (string) ( $r['error'] ?? '' ), 'No copper is logged on 12-03-26.' ) && count( $s->logs ) === $n && count( $s->events ) === $e );
$r   = answer( $s, d( 4 ), $it, 'qt_on', array( 'date' => d( 3 ), 'amount' => '34', 'unit' => 'ml' ) );
$new = since( $s, $n );
check_same( '…with 34 ml: the toast', 'QT now starts 12-03-26 for 1 group. Received stays 12-01-26. That is 2 days after Received.', $r['message'] ?? $r );
check( '…a copper dose ON 12-03 first, then the QT start 12-03 (one note event) and the answer note; the alert ends', 2 === count( $new ) && 'Copper Power 34 ml · logged late 12-04-26' === $new[0]['note'] && 'note' === $new[1]['kind'] && Store::site_noon_utc( d( 3 ) ) === $new[0]['logged_at'] && count( $s->events ) === $e + 1 && d( 3 ) === $s->stay( $a, d( 4 ), $settings )['qt_start_date'] && null === item( room_on( $s, d( 4 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a ) );

// "It went in on 12-01 — log it now": the QT start stays.
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$it = item( room_on( $s, d( 2 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a );
$r  = answer( $s, d( 2 ), $it, 'logcu', array( 'amount' => '34', 'unit' => 'ml' ) );
check_same( '"It went in on 12-01-26 — log it now": the toast', 'Logged for 12-01-26: Copper Power 34 ml. QT start stays 12-01-26.', $r['message'] ?? $r );
$dose = array_values( array_filter( $s->logs, static function ( $row ) { return 'dose' === $row['kind']; } ) );
check( '…the copper dose ON 12-01 (and the answer note); no QT start note; the alert ends', 1 === count( $dose ) && Store::site_noon_utc( d( 1 ) ) === $dose[0]['logged_at'] && 'note' === end( $s->logs )['kind'] && '' === (string) ( $s->stay( $a, d( 2 ), $settings )['qt_start_override'] ?? '' ) && 0 === room_on( $s, d( 2 ) )['count'] );

// The water already had copper (2.31 on 11-30): offered only then.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
log_on( $s, '2026-11-30', 'copper', '', 2.31 );
$it = item( room_on( $s, d( 2 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a );
$o  = array_column( Missed::offers( $it, d( 2 ), $settings ), 'label', 'verb' );
check_same( '"The water already had copper" offered with its reading', 'The water already had copper (2.31 on 11-30-26)', $o['hadcu'] ?? '' );
$r = answer( $s, d( 2 ), $it, 'hadcu' );
check( '…answered: one note row with the groups; the QT start stays; the alert ends', 'Noted: the water already had copper. QT start stays 12-01-26.' === ( $r['message'] ?? '' ) && 'The water already had copper, 2.31 on 11-30-26 (QT start 12-01-26) · missed:hadcu|b5|copper%20start|2026-12-01|' . $a === end( $s->logs )['note'] && 0 === room_on( $s, d( 2 ) )['count'] );

// Past 14 days after Received (round 2, Other fix 2): the answer is still taken — the fish were held all along —
// and says how far after Received the QT start is. (Every other way of setting a QT start keeps its limit:
// missed-alert-test.php.)
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$it = item( room_on( $s, d( 17 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a );
$n  = count( $s->logs );
$e  = count( $s->events );
$r  = answer( $s, d( 17 ), $it, 'qt_on', array( 'date' => d( 16 ), 'amount' => '34' ) );
check_same( 'on 12-17 (16 days after Received): "went in on 12-16" with an amount is taken', 'QT now starts 12-16-26 for 1 group. Received stays 12-01-26. That is 15 days after Received.', $r['message'] ?? $r );
check( '…one copper row on 12-16, the answer note and one QT start event; the alert ends', count( $s->logs ) === $n + 2 && count( $s->events ) === $e + 1 && null === item( room_on( $s, d( 17 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a ) );

// QT starts later.
$s  = fresh();
$a  = group( $s, 511, 'Test Goby', 4, d( 1 ) );
$it = item( room_on( $s, d( 2 ) ), 'b5|copper start|' . d( 1 ) . '|' . $a );
$r  = answer( $s, d( 2 ), $it, 'qt_later', array( 'date' => d( 4 ) ) );
check( '"QT starts later, on 12-04": the QT start is 12-04, the group waits, nothing is held', isset( $r['message'] ) && d( 4 ) === $s->stay( $a, d( 2 ), $settings )['qt_start_date'] && 0 === room_on( $s, d( 2 ) )['count'] );

/* ------------------------------------------------------------------ */
echo "6. No extra dose\n";

// Metro 02, 04, 07 (late), 09, 11: on 12-15 the extra offered for the late dose is on the day's list.
$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 15 ), array( 'metro@' . d( 6 ), 'metro@' . d( 8 ), 'metro@' . d( 10 ), 'metro@' . d( 12 ) ) );
foreach ( array( 7, 9, 11, 13 ) as $day ) {
	log_on( $s, d( $day ), 'dose', Protocol::dose_text( 'metro', 5.1, 'g' ), 5.1 );
}
$m = room_on( $s, d( 15 ) );
check( 'the offered extra is there on 12-15', array( 'b5|course:metro|' . d( 15 ) ) === array_column( $m['extras'], 'id' ) );
$r = Missed::answer( $s, array( 'verb' => 'noextra', 'id' => 'b5|course:metro|' . d( 15 ) ), $base, d( 15 ), $settings, $protocols );
check_same( '"No extra dose": the toast', 'No extra Metronidazole dose.', $r['message'] ?? $r );
check( '…one note row; the line is off the day\'s list', 'No extra dose (Metronidazole, offered for 12-15-26) · missed:noextra|b5|course%3Ametro|2026-12-15' === end( $s->logs )['note'] && array() === room_on( $s, d( 15 ) )['extras'] );
$room = $s->room( d( 15 ), $settings, $protocols );
$labels = array();
foreach ( $room['todo']['blocks'] as $block ) {
	if ( 500 === (int) $block['number'] && 'system' === $block['type'] ) {
		$labels = array_column( $block['items'], 'label' );
	}
}
check( '…the desk list of 12-15 has no Metronidazole', ! in_array( 'Metronidazole', $labels, true ), json_encode( $labels ) );
$r = Missed::answer( $s, array( 'verb' => 'noextra', 'id' => 'b5|course:metro|' . d( 15 ) ), $base, d( 15 ), $settings, $protocols );
check( '…answered twice: refused', 'That is no longer open — the list was redrawn.' === ( $r['error'] ?? '' ) );

/* ------------------------------------------------------------------ */
echo "7. The desk's red box: the answers as small forms, held to their days\n";

$s = fresh();
$a = group( $s, 511, 'Test Goby', 4, d( 1 ) );
perfect( $s, d( 1 ), d( 7 ), array( 'cu@' . d( 5 ) ) );
ob_start();
Admin_Temp::render_todo(
	array(
		'store'        => $s,
		'settings'     => $settings,
		'today'        => d( 7 ),
		'tables_ok'    => true,
		'can_settings' => true,
	)
);
$html = (string) ob_get_clean();
$dom  = new DOMDocument();
libxml_use_internal_errors( true );
$dom->loadHTML( '<?xml encoding="utf-8"?>' . $html );
libxml_clear_errors();
$xp    = new DOMXPath( $dom );
$forms = $xp->query( '//section[@id="fh-missed"]//form[@data-id="b5|copper test|' . d( 5 ) . '"]' );
$verbs = array();
foreach ( $forms as $form ) {
	$verbs[] = $form->getAttribute( 'data-verb' );
}
check( 'three forms for the copper test: log it now, done late, not done', array( 'done', 'late', 'skip' ) === $verbs );
$date = $xp->query( '//form[@data-verb="late" and @data-id="b5|copper test|' . d( 5 ) . '"]//input[@type="date"]' )->item( 0 );
check( '…"done late" has a native date box held to 12-06 … 12-07', $date && d( 6 ) === $date->getAttribute( 'min' ) && d( 7 ) === $date->getAttribute( 'max' ) );
$reason = $xp->query( '//form[@data-verb="skip"]//input[@name="reason"]' )->item( 0 );
check( '…"not done" asks for a reason of 3 to 200 letters', $reason && '3' === $reason->getAttribute( 'minlength' ) && '200' === $reason->getAttribute( 'maxlength' ) && $reason->hasAttribute( 'required' ) );
check( '…each form carries the line\'s fingerprint', $forms->length > 0 && Missed::sig( item( room_on( $s, d( 7 ) ), 'b5|copper test|' . d( 5 ) ) ) === $forms->item( 0 )->getAttribute( 'data-sig' ) );

fh_finish();
