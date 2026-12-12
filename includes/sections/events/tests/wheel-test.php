<?php
/**
 * The drawing record: every spin is kept. A spin adds a line to the
 * history and never replaces one; "Pick another winner" needs a reason,
 * keeps the earlier winner (marked with the reason) and draws only among
 * people who have not won; "Name, 3" is three chances and winning takes
 * the whole person out; the old single-result shape becomes the first
 * history line; "Start a new drawing" archives the finished drawing.
 *
 * Run from the plugin root:  php includes/sections/events/tests/wheel-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
\FisHotel\Misc\Sections\Events\Events::load();

use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Wheel;

/** A draw that always takes ticket $n (1-based). */
function fh_rng( $n ) {
	return function ( $min, $max ) use ( $n ) {
		return min( $max, max( $min, $n ) );
	};
}

echo "1. Entrants\n";
$fh_e = Wheel::parse_entries( "ReefDad42, 3\nCoralCathy\n\n  TangTamer ,2\nBigNumber, 40\nComma, In Name" );
check( '"Name, 3" is three entries; no number is one; capped at 10', array( array( 'ReefDad42', 3 ), array( 'CoralCathy', 1 ), array( 'TangTamer', 2 ), array( 'BigNumber', 10 ), array( 'Comma, In Name', 1 ) ) === array_map( function ( $x ) { return array( $x['name'], $x['entries'] ); }, $fh_e ), json_encode( $fh_e ) );
check( 'total entries', 17 === Wheel::total( $fh_e ) );

echo "2. The old single result becomes the first history line\n";
$fh_old = array( 'entries' => array( array( 'name' => 'ReefDad42', 'entries' => 3 ), array( 'name' => 'CoralCathy', 'entries' => 1 ) ), 'result' => array( 'winner' => 'CoralCathy', 'total' => 4, 'time' => '2026-12-10 19:05:00' ) );
$fh_w   = Wheel::normalize( $fh_old );
check( 'one history line with the old winner, total and time', 1 === count( $fh_w['history'] ) && 'CoralCathy' === $fh_w['history'][0]['winner'] && 4 === $fh_w['history'][0]['total'] && '2026-12-10 19:05:00' === $fh_w['history'][0]['time'] );
check( '… the current winner is still the old result', 'CoralCathy' === $fh_w['result']['winner'] );
check( 'a stored history is never rebuilt', $fh_w === Wheel::normalize( $fh_w ) );
check( 'an empty option reads as an empty wheel', array( 'entries' => array(), 'result' => null, 'history' => array() ) === Wheel::normalize( false ) );

echo "3. A spin appends; a second spin is refused while there is a winner\n";
$w = Wheel::normalize( array( 'entries' => Wheel::parse_entries( "ReefDad42, 3\nCoralCathy\nTangTamer, 2" ) ) );
$r = Wheel::draw( $w, fh_rng( 4 ), '2026-12-16 20:34:00', 'Shop Owner' );
check( 'ticket 4 of 6 is CoralCathy (ReefDad42 holds 1-3)', empty( $r['error'] ) && 'CoralCathy' === $r['wheel']['result']['winner'] && 6 === $r['wheel']['result']['total'] );
$w = $r['wheel'];
check( 'history line 1: winner, entries drawn from, entrants as they were, time, who pressed', 1 === count( $w['history'] ) && 'CoralCathy' === $w['history'][0]['winner'] && 6 === $w['history'][0]['total'] && 3 === count( $w['history'][0]['entrants'] ) && '2026-12-16 20:34:00' === $w['history'][0]['time'] && 'Shop Owner' === $w['history'][0]['by'] );
$r2 = Wheel::draw( $w, fh_rng( 1 ), '2026-12-16 20:40:00', 'Shop Owner' );
check( 'spinning again while a winner stands: refused, nothing changes', 'fhe_done' === $r2['error'] && $w === $r2['wheel'] );

echo "4. Pick another winner\n";
$r = Wheel::set_aside( $w, '   ', '2026-12-18 09:00:00', 'Shop Owner' );
check( 'needs a reason', 'fhe_reason' === $r['error'] && $w === $r['wheel'] );
$r = Wheel::set_aside( $w, 'did not claim by 12-18-26', '2026-12-18 09:00:00', 'Shop Owner' );
check( 'with a reason: the earlier winner stays in the history, marked', empty( $r['error'] ) && 1 === count( $r['wheel']['history'] ) && 'CoralCathy' === $r['wheel']['history'][0]['winner'] && 'did not claim by 12-18-26' === $r['wheel']['history'][0]['reason'] && '2026-12-18 09:00:00' === $r['wheel']['history'][0]['set_aside_at'] );
check( '… and the wheel is ready for the next draw', null === $r['wheel']['result'] );
$w = $r['wheel'];
check( 'the earlier winner is no longer on the wheel; everyone else is, with all their entries', array( 'ReefDad42' => 3, 'TangTamer' => 2 ) === array_column( Wheel::eligible( $w ), 'entries', 'name' ) );
$fh_seen = array();
for ( $t = 1; $t <= 5; $t++ ) {
	$x                             = Wheel::draw( $w, fh_rng( $t ), '2026-12-18 20:00:00', 'Shop Owner' );
	$fh_seen[ $x['wheel']['result']['winner'] ] = ( $fh_seen[ $x['wheel']['result']['winner'] ] ?? 0 ) + 1;
}
check( 'every remaining entry is one ticket: 3 for ReefDad42, 2 for TangTamer, none for the earlier winner', array( 'ReefDad42' => 3, 'TangTamer' => 2 ) === $fh_seen, json_encode( $fh_seen ) );
$r = Wheel::draw( $w, fh_rng( 5 ), '2026-12-18 20:00:00', 'Shop Owner' );
$w = $r['wheel'];
check( 'the second winner is appended: two lines, the first unchanged', 2 === count( $w['history'] ) && 'CoralCathy' === $w['history'][0]['winner'] && 'did not claim by 12-18-26' === $w['history'][0]['reason'] && 'TangTamer' === $w['history'][1]['winner'] && 5 === $w['history'][1]['total'] );
$r = Wheel::set_aside( $w, 'no answer', '2026-12-19 09:00:00', 'Shop Owner' );
$w = $r['wheel'];
$r = Wheel::draw( $w, fh_rng( 1 ), '2026-12-19 20:00:00', 'Shop Owner' );
check( 'a person with three entries who wins is taken out whole', 'ReefDad42' === $r['wheel']['result']['winner'] && 3 === $r['wheel']['result']['total'] );
$w = $r['wheel'];
$r = Wheel::set_aside( $w, 'moved away', '2026-12-20 09:00:00', 'Shop Owner' );
check( 'Pick another winner when nobody is left: refused, nothing changes', 'fhe_none_left' === $r['error'] && $w === $r['wheel'] );
$fh_case = Wheel::normalize( array( 'entries' => Wheel::parse_entries( "reefdad42\nOther" ), 'history' => array( array( 'winner' => 'ReefDad42', 'total' => 2, 'time' => '2026-12-01 10:00:00', 'reason' => 'x' ) ) ) );
check( 'a past winner typed again in other letters is still out', array( 'Other' ) === array_column( Wheel::eligible( $fh_case ), 'name' ) );

echo "5. The lines people read\n";
$fh_lines = Wheel::lines( $w );
check( 'Winner 1 … drawn MM-DD-YY h:mm PM from N entries — reason', 'Winner 1: CoralCathy, drawn 12-16-26 8:34 PM from 6 entries — did not claim by 12-18-26' === $fh_lines[0], $fh_lines[0] );
check( 'the current winner has no reason', 'Winner 3: ReefDad42, drawn 12-19-26 8:00 PM from 3 entries' === $fh_lines[2], $fh_lines[2] );
$fh_pub = Wheel::public_view( $w );
check( 'the public view has no "who pressed" and no entrant snapshots', false === strpos( json_encode( $fh_pub ), 'Shop Owner' ) && ! isset( $fh_pub['history'][0]['entrants'] ) );
check( '… the wheel shows who can still win plus the current winner', array( 'ReefDad42' ) === array_column( $fh_pub['entries'], 'name' ) && 'ReefDad42' === $fh_pub['result']['winner'] );

echo "6. Through the REST route\n";
update_option( 'fhe_wheel_finale', array( 'entries' => Wheel::parse_entries( "ReefDad42, 3\nCoralCathy" ), 'result' => array( 'winner' => 'CoralCathy', 'total' => 4, 'time' => '2026-12-10 19:05:00' ) ), false );
$r = Api::spin( fh_req( 'finale' ) );
check( 'a spin with a winner standing: 409, the stored option untouched', 409 === fh_status( $r ) && ! isset( get_option( 'fhe_wheel_finale' )['history'] ) );
$v = Api::wheel( fh_req( 'finale' ) );
check( 'the public wheel shows the old winner as history line 1', 200 === fh_status( $v ) && 'CoralCathy' === $v->data['history'][0]['winner'] && 0 === strpos( $v->data['lines'][0], 'Winner 1: CoralCathy' ) );
$r = Store::pick_another( 'finale', 'did not claim by 12-18-26' );
check( 'Pick another winner through the store', empty( $r['error'] ) && null === Store::wheel( 'finale' )['result'] && 'did not claim by 12-18-26' === Store::wheel( 'finale' )['history'][0]['reason'] );
$r = Api::spin( fh_req( 'finale' ) );
check( 'the spin draws among the rest (only ReefDad42 is left)', 200 === fh_status( $r ) && 'ReefDad42' === $r->data['result']['winner'] && 2 === count( $r->data['history'] ) );
check( '… the option now holds both, for good', 2 === count( get_option( 'fhe_wheel_finale' )['history'] ) );
check( 'a game event has no wheel (404)', 404 === fh_status( Api::spin( fh_req( 'frenzy' ) ) ) && 404 === fh_status( Api::wheel( fh_req( 'frenzy' ) ) ) );

echo "7. Start a new drawing\n";
$fh_before = Store::wheel( 'finale' );
$fh_id     = Store::start_new_drawing( 'finale' );
check( 'the finished drawing is archived', is_string( $fh_id ) && '' !== $fh_id );
$fh_rec = Store::archive_item( $fh_id );
check( '… with its title, prize, entrants count and the whole history', 'Holiday Grand Finale Drawing' === $fh_rec['title'] && '$50 FisHotel gift card' === $fh_rec['prize'] && 2 === $fh_rec['people'] && 4 === $fh_rec['entries_total'] && $fh_before['history'] === $fh_rec['history'] );
check( 'the wheel is empty for the next one', array( 'entries' => array(), 'result' => null, 'history' => array() ) === Store::wheel( 'finale' ) );
check( 'an empty wheel is not archived again', null === Store::start_new_drawing( 'finale' ) && 1 === count( Store::archive_items() ) );
check( 'an unknown record: null', null === Store::archive_item( 'record-999' ) );

fh_finish();
