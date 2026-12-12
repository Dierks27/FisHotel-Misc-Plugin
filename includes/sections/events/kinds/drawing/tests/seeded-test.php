<?php
/**
 * Kinds\Drawing\Seeded — the pure rules of a seeded drawing: the seed the
 * site makes, the rule that joins seed pieces, the tickets, every refusal
 * before the drawing starts (so no commit is ever made for a list that
 * cannot be finished), the commit, and the server's check of the order the
 * browser sends back (exact strings and positions only; PHP never decides
 * who is the same person). The last part reads fixtures/payloads.json,
 * written by admin.test.js from the real draw.js / draw-check.js, so PHP
 * checks real run() output.
 *
 * Run from the plugin root:  php includes/sections/events/kinds/drawing/tests/seeded-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';
require_once __DIR__ . '/../class-seeded.php';

use FisHotel\Misc\Sections\Events\Kinds\Drawing\Seeded;
use FisHotel\Misc\Sections\Events\Core\Clock;

fh_zone( 'America/Chicago' );
$fh_now = Clock::at( '2031-01-08 09:02' );

/** An rng that answers a fixed list, and records each call. */
function fh_rng( array $answers ) {
	$i = 0;
	return function ( $min, $max ) use ( $answers, &$i ) {
		$GLOBALS['fh_rng_calls'][] = array( $min, $max );
		$v = $answers[ $i % count( $answers ) ];
		$i++;
		return $v;
	};
}

echo "1. The seed the site makes\n";
$GLOBALS['fh_rng_calls'] = array();
$fh_seed = Seeded::site_seed( $fh_now, fh_rng( array( 0, 31, 8, 22, 23 ) ) );
check( 'FH-, the shop date, a dash, five characters from the alphabet (fixed rng)', 'FH-2031-01-08-A9JYZ' === $fh_seed, $fh_seed );
check( 'five calls, each rng( 0, 31 )', array( array( 0, 31 ), array( 0, 31 ), array( 0, 31 ), array( 0, 31 ), array( 0, 31 ) ) === $GLOBALS['fh_rng_calls'] );
check( 'the alphabet has no O, 0, I or 1 and is 32 long', 32 === strlen( Seeded::ALPHABET ) && 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789' === Seeded::ALPHABET );
$fh_late = new DateTimeImmutable( '2031-01-09 05:30:00', new DateTimeZone( 'UTC' ) );
check( 'the date is the shop\'s (11:30 PM CST the evening before is still the 8th)', 0 === strpos( Seeded::site_seed( $fh_late, fh_rng( array( 1 ) ) ), 'FH-2031-01-08-' ) );
$fh_ok = true;
foreach ( range( 0, 31 ) as $fh_i ) {
	$fh_ok = $fh_ok && 1 === preg_match( '/^FH-2031-01-08-[' . Seeded::ALPHABET . ']{5}$/', Seeded::site_seed( $fh_now, fh_rng( array( $fh_i ) ) ) );
}
check( 'every rng answer 0…31 gives a seed of that form', $fh_ok );

echo "2. Seed pieces joined by one fixed rule\n";
check( 'each piece with spaces at its ends removed, in the order given, joined with a dash', 'K7Q2-88-zebra 4' === Seeded::join_pieces( array( array( 'from' => 'GobyGal', 'gave' => ' K7Q2 ' ), array( 'from' => 'SumpThing', 'gave' => "88\t" ), array( 'from' => '', 'gave' => 'zebra 4' ) ) ) );
check( 'bare strings are pieces too', 'a-b' === Seeded::join_pieces( array( 'a ', ' b' ) ) );
check( 'one piece is itself', 'ONLY1' === Seeded::join_pieces( array( array( 'from' => '', 'gave' => 'ONLY1' ) ) ) );
check( 'the order is the order entered (never sorted)', 'Z-A' === Seeded::join_pieces( array( array( 'from' => 'b', 'gave' => 'Z' ), array( 'from' => 'a', 'gave' => 'A' ) ) ) );
check( 'the rule is stated in words for the record', false !== strpos( Seeded::JOIN_RULE, 'dash' ) && false !== strpos( Seeded::JOIN_RULE, 'order' ) );
$fh_p = Seeded::read_pieces( "GobyGal | K7Q2\n\n  SumpThing|88 \n| zebra 4\nReefRat | a|b" );
check( 'the pieces box: "who | what" per row, "| what" is a piece with no name, blank rows skipped, only the first | splits', array( array( 'from' => 'GobyGal', 'gave' => 'K7Q2' ), array( 'from' => 'SumpThing', 'gave' => '88' ), array( 'from' => '', 'gave' => 'zebra 4' ), array( 'from' => 'ReefRat', 'gave' => 'a|b' ) ) === $fh_p['pieces'] && array() === $fh_p['problems'], json_encode( $fh_p ) );
$fh_p = Seeded::read_pieces( "GobyGal | K7Q2\nzebra 4" );
check( 'a row without | is refused, naming the row and showing how to write it', array( array( 'from' => 'GobyGal', 'gave' => 'K7Q2' ) ) === $fh_p['pieces'] && 1 === count( $fh_p['problems'] ) && false !== strpos( $fh_p['problems'][0], 'Row 2' ) && false !== strpos( $fh_p['problems'][0], 'GobyGal | K7Q2' ), json_encode( $fh_p ) );
$fh_p = Seeded::read_pieces( "GobyGal |\nSumpThing | 88" );
check( 'an empty piece is refused, naming its row', array() !== $fh_p['problems'] && false !== strpos( $fh_p['problems'][0], 'Row 1' ), json_encode( $fh_p ) );
check( 'pieces_text() writes them back as the box shows them ("| what" for a piece with no name)', "GobyGal | K7Q2\n| zebra" === Seeded::pieces_text( array( array( 'from' => 'GobyGal', 'gave' => 'K7Q2' ), array( 'from' => '', 'gave' => 'zebra' ) ) ) );

echo "3. Tickets\n";
check( 'names repeated by their tickets, in order', array( 'Ann', 'Bob', 'Bob', 'Cy' ) === Seeded::tickets( array( array( 'name' => 'Ann', 'want' => 1 ), array( 'name' => 'Bob', 'want' => 2 ), array( 'name' => 'Cy', 'want' => 1 ), array( 'name' => 'Dee', 'want' => 0 ) ) ) );
$fh_e = Seeded::entrants( "Ann\nbob x2\nCy\nBOB" );
check( 'the list is read by Lottery Draw\'s own parse_entrants (merged by its rule, first spelling kept)', array( array( 'name' => 'Ann', 'want' => 1 ), array( 'name' => 'bob', 'want' => 3 ), array( 'name' => 'Cy', 'want' => 1 ) ) === $fh_e, json_encode( $fh_e ) );

echo "4. Refusals before the drawing starts (each one writes no commit)\n";
$fh_pc = function ( $text, $max = 0, $browser = '' ) {
	return Seeded::pre_commit_problems( $text, Seeded::entrants( $text ), $max, $browser );
};
$fh_good = "Ann\nBob x2\nCy";
check( 'a good list: no problems (no browser tickets sent)', array() === $fh_pc( $fh_good ) );
check( 'a good list with the browser\'s tickets the same: no problems', array() === $fh_pc( $fh_good, 0, json_encode( array( 'Ann', 'Bob', 'Bob', 'Cy' ) ) ) );
$fh_x = $fh_pc( "Ann\nCy\nBob, 2" );
check( '"Bob, 2": refused, naming the line and saying Bob x2', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], 'Line 3' ) && false !== strpos( $fh_x[0], 'Bob x2' ), json_encode( $fh_x ) );
$fh_x = $fh_pc( "Ann\nBob\t2\nCy" );
check( 'a tab and digits: refused, naming the line', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], 'Line 2' ), json_encode( $fh_x ) );
$fh_x = $fh_pc( "Ann\nBob,3 \nCy" );
check( '"Bob,3" with no space: refused too', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], 'Line 2' ) );
check( '"Bob x2", "Max5", "Reef 2 Reef" are fine', array() === $fh_pc( "Bob x2\nMax5\nReef 2 Reef" ) );
$fh_x = $fh_pc( implode( "\n", array_map( function ( $i ) { return 'P' . $i; }, range( 1, 5001 ) ) ) );
check( '5,001 lines: refused', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], '5,000' ), json_encode( $fh_x ) );
check( '5,000 lines: fine', array() === $fh_pc( implode( "\n", array_map( function ( $i ) { return 'P' . $i; }, range( 1, 5000 ) ) ) ) );
$fh_x = $fh_pc( "Ann x5001\nBob x5000" );
check( '10,001 tickets: refused', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], '10,000' ), json_encode( $fh_x ) );
check( '10,000 tickets: fine', array() === $fh_pc( "Ann x5000\nBob x5000" ) );
$fh_x = $fh_pc( "Ann\nann x2" );
check( 'one person: refused (fewer than 2 people)', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], '2 people' ), json_encode( $fh_x ) );
$fh_x = $fh_pc( "Ann\nBob x0" );
check( 'a person with 0 tickets is not a person in the drawing', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], '2 people' ) );
$fh_x = $fh_pc( "Ann\nBob x2\nCy\nbob", 2 );
check( 'over "most tickets per person": refused, naming the first line of that person', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], 'Line 2' ) && false !== strpos( $fh_x[0], '3 tickets' ), json_encode( $fh_x ) );
check( 'at the most: fine', array() === $fh_pc( "Ann\nBob x2\nCy", 2 ) );
$fh_x = $fh_pc( $fh_good, 0, json_encode( array( 'Ann', 'Bob', 'Cy' ) ) );
check( 'browser tickets that differ: refused, naming the line that reads differently', 1 === count( $fh_x ) && false !== strpos( $fh_x[0], 'Line 2' ) && false !== strpos( $fh_x[0], 'browser' ), json_encode( $fh_x ) );
$fh_x = $fh_pc( $fh_good, 0, json_encode( array( 'Ann', 'Bob', 'Bob', 'Cy', 'Dee' ) ) );
check( '… one ticket more in the browser: refused', 1 === count( $fh_x ) );
$fh_x = $fh_pc( $fh_good, 0, 'not json' );
check( '… a browser list that is not a list of names: refused', 1 === count( $fh_x ) );
$fh_x = $fh_pc( "Ann\nBob, 2", 1, json_encode( array( 'x' ) ) );
check( 'several problems are all named', count( $fh_x ) >= 2, json_encode( $fh_x ) );
check( 'an empty list: refused', array() !== $fh_pc( '' ) );

echo "5. The commit\n";
$fh_c        = array(
	'id'    => 'c4',
	'title' => '  Thank-you   draw ',
);
$fh_in       = array(
	'entries_text'     => "Ann\nBob x2\nCy",
	'entries_saved_at' => '2031-01-08T14:00:00Z',
);
$fh_settings = array(
	'seed_from'   => 'site',
	'seed_pieces' => array(),
	'seed'        => '',
	'seed_how'    => '',
	'seed_link'   => '',
	'seed_set_at' => '',
);
$fh_cm       = Seeded::make_commit( $fh_c, $fh_settings, $fh_in, $fh_now, 'Shop Owner', fh_rng( array( 2 ) ) );
check( 'site: the seed made now, its time the start', 'FH-2031-01-08-CCCCC' === $fh_cm['seed'] && 'site' === $fh_cm['seed_from'] && array() === $fh_cm['pieces'] && $fh_cm['seed_set_at'] === $fh_cm['started_at'] && '2031-01-08T15:02:00Z' === $fh_cm['started_at'], json_encode( $fh_cm ) );
check( 'the draw name is the title at this moment, cleaned', 'Thank-you draw' === $fh_cm['draw_name'] );
check( 'the list as saved, its tickets, people, n 1, once, when the list was saved, who', "Ann\nBob x2\nCy" === $fh_cm['entries_text'] && array( 'Ann', 'Bob', 'Bob', 'Cy' ) === $fh_cm['tickets'] && 3 === $fh_cm['people'] && 1 === $fh_cm['n'] && true === $fh_cm['once'] && '2031-01-08T14:00:00Z' === $fh_cm['entries_saved_at'] && 'Shop Owner' === $fh_cm['who'] && 'c4' === $fh_cm['contest'] );
$fh_pieces = array(
	array(
		'from' => 'GobyGal',
		'gave' => 'K7Q2',
	),
	array(
		'from' => 'SumpThing',
		'gave' => '88',
	),
);
$fh_cm     = Seeded::make_commit(
	$fh_c,
	array(
		'seed_from'   => 'pieces',
		'seed_pieces' => $fh_pieces,
		'seed'        => 'K7Q2-88',
		'seed_how'    => 'Two members posted a code each',
		'seed_link'   => 'https://forum.test/t/1',
		'seed_set_at' => '2031-01-07T10:00:00Z',
	),
	$fh_in,
	$fh_now,
	'Shop Owner',
	function () {
		throw new Exception( 'no rng for pieces' );
	}
);
check( 'pieces: the joined seed, the pieces { from, gave }, the how line and link, when the seed was set — no rng', 'K7Q2-88' === $fh_cm['seed'] && 'pieces' === $fh_cm['seed_from'] && $fh_pieces === $fh_cm['pieces'] && 'Two members posted a code each' === $fh_cm['seed_how'] && 'https://forum.test/t/1' === $fh_cm['seed_link'] && '2031-01-07T10:00:00Z' === $fh_cm['seed_set_at'], json_encode( $fh_cm ) );
$fh_cm = Seeded::make_commit( $fh_c, array( 'seed_from' => 'typed', 'typed_seed' => 'MY-SEED-1', 'seed' => 'MY-SEED-1', 'seed_set_at' => '2031-01-07T11:00:00Z' ), $fh_in, $fh_now, 'Shop Owner', fh_rng( array( 0 ) ) );
check( 'typed: one piece with no name', 'MY-SEED-1' === $fh_cm['seed'] && 'typed' === $fh_cm['seed_from'] && array( array( 'from' => '', 'gave' => 'MY-SEED-1' ) ) === $fh_cm['pieces'] );
check( 'a pieces / typed setting without its seed: seed_problem() says so', '' !== Seeded::seed_problem( array( 'seed_from' => 'pieces', 'seed' => '' ) ) && '' !== Seeded::seed_problem( array( 'seed_from' => 'typed', 'seed' => '' ) ) && '' === Seeded::seed_problem( array( 'seed_from' => 'site' ) ) && '' === Seeded::seed_problem( array() ) );

echo "6. check_finish: the server's check of the order sent back\n";
$fh_cm = Seeded::make_commit( $fh_c, $fh_settings, array( 'entries_text' => "Ann\nBob x2\nCy\nDee", 'entries_saved_at' => '2031-01-08T14:00:00Z' ), $fh_now, 'Shop Owner', fh_rng( array( 5 ) ) );
$fh_pay = array(
	'seed'         => $fh_cm['seed'],
	'drawName'     => $fh_cm['draw_name'],
	'n'            => 1,
	'entries_text' => $fh_cm['entries_text'],
	'order'        => array( 'Bob', 'Dee', 'Bob', 'Ann', 'Cy' ),
	'ranked'       => array( 'Bob', 'Dee', 'Ann', 'Cy' ),
);
check( 'the true payload is accepted', '' === Seeded::check_finish( $fh_cm, $fh_pay ) );
$fh_bad = function ( $k, $v ) use ( $fh_pay ) {
	$fh_pay[ $k ] = $v;
	return $fh_pay;
};
check( 'a stale seed is refused', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'seed', 'FH-2031-01-08-ZZZZZ' ) ) );
check( 'another draw name is refused', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'drawName', 'Photo' ) ) );
check( 'another list is refused (one character)', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'entries_text', "Ann\nBob x2\nCy\nDee " ) ) );
check( 'n other than the commit\'s is refused ("1" as text too)', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'n', 2 ) ) && '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'n', '1' ) ) );
check( 'an order that is not a rearrangement of the tickets is refused (one ticket dropped)', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'order', array( 'Bob', 'Dee', 'Ann', 'Cy' ) ) ) );
check( '… one ticket changed', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'order', array( 'Bob', 'Dee', 'Bob', 'Ann', 'Ann' ) ) ) );
check( '… a capital changed (exact strings)', '' !== Seeded::check_finish( $fh_cm, array_merge( $fh_pay, array( 'order' => array( 'bob', 'Dee', 'Bob', 'Ann', 'Cy' ), 'ranked' => array( 'bob', 'Dee', 'Ann', 'Cy' ) ) ) ) );
check( 'a duplicate in ranked is refused, saying so', false !== strpos( Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array( 'Bob', 'Dee', 'Bob', 'Ann', 'Cy' ) ) ), 'twice' ) );
check( 'a ranked[0] that is not order[0] is refused (Bob skipped, the rest in order)', false !== strpos( Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array( 'Dee', 'Ann', 'Cy' ) ) ), 'first ticket' ) );
check( '… and with Bob later', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array( 'Dee', 'Bob', 'Ann', 'Cy' ) ) ) );
check( 'ranked out of the order of first appearance is refused', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array( 'Bob', 'Ann', 'Dee', 'Cy' ) ) ) );
check( 'a ranked name that is not in the order is refused', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array( 'Bob', 'Dee', 'Ann', 'Cy', 'Eve' ) ) ) );
check( 'an empty ranked is refused', '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array() ) ) );
check( 'a payload that is not the right shape is refused (not an array, missing order, a number in ranked)', '' !== Seeded::check_finish( $fh_cm, array() ) && '' !== Seeded::check_finish( $fh_cm, array_diff_key( $fh_pay, array( 'order' => 1 ) ) ) && '' !== Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array( 'Bob', 5 ) ) ) );
check( 'a shorter ranked (the browser left people out) is not PHP\'s to judge: accepted, and every visitor\'s page re-runs it', '' === Seeded::check_finish( $fh_cm, $fh_bad( 'ranked', array( 'Bob', 'Ann' ) ) ) );
// The same person typed two ways (NFC / NFD): two names to PHP, one person to the browser.
$fh_nfc = "Jos\u{00e9}";
$fh_nfd = "Jose\u{0301}";
$fh_cm2 = Seeded::make_commit( $fh_c, $fh_settings, array( 'entries_text' => "$fh_nfc\nAnn\n$fh_nfd" ), $fh_now, 'Shop Owner', fh_rng( array( 3 ) ) );
check( 'NFC / NFD: PHP keeps two names (it never compares persons)', array( $fh_nfc, 'Ann', $fh_nfd ) === $fh_cm2['tickets'] );
$fh_pay2 = array(
	'seed'         => $fh_cm2['seed'],
	'drawName'     => $fh_cm2['draw_name'],
	'n'            => 1,
	'entries_text' => $fh_cm2['entries_text'],
	'order'        => array( $fh_nfd, 'Ann', $fh_nfc ),
	'ranked'       => array( $fh_nfd, 'Ann' ),
);
check( 'an NFC / NFD pair the browser counted as one person is accepted', '' === Seeded::check_finish( $fh_cm2, $fh_pay2 ) );

echo "7. The record\n";
$fh_rec = Seeded::record_from( $fh_cm, $fh_pay['ranked'], '2031-01-08T15:03:00Z', 'Shop Owner' );
check( 'a valid record of this contest and kind', '' === \FisHotel\Misc\Sections\Events\Core\Record::check( $fh_rec ) && 'c4' === $fh_rec['contest'] && 'drawing' === $fh_rec['kind'] );
check( 'ranked rows { name, note } in the order sent; a person with more than one ticket carries "2 tickets" (the read-back\'s words, for the Lobby Board), one ticket no note', array( array( 'name' => 'Bob', 'note' => '2 tickets' ), array( 'name' => 'Dee', 'note' => '' ), array( 'name' => 'Ann', 'note' => '' ), array( 'name' => 'Cy', 'note' => '' ) ) === $fh_rec['ranked'], json_encode( $fh_rec['ranked'] ) );
$fh_rec3 = Seeded::record_from( array_merge( $fh_cm, array( 'tickets' => array( 'Ann', 'Bob', 'Ann', 'Ann', 'Cy' ) ) ), array( 'Ann', 'Bob', 'Cy' ), '2031-01-08T15:03:00Z', 'Shop Owner' );
check( 'three tickets read "3 tickets"; the note never names who pressed', '3 tickets' === $fh_rec3['ranked'][0]['note'] && '' === $fh_rec3['ranked'][1]['note'] && false === strpos( json_encode( $fh_rec3['ranked'] ), 'Shop Owner' ), json_encode( $fh_rec3['ranked'] ) );
check( 'counts from the commit: 4 people, 5 tickets', array( 'people' => 4, 'entries' => 5 ) === $fh_rec['counts'] );
check( 'proof: method seeded, the commit without its ticket list and without who', 'seeded' === $fh_rec['proof']['method'] && $fh_cm['seed'] === $fh_rec['proof']['seed'] && 5 === $fh_rec['proof']['tickets'] && ! isset( $fh_rec['proof']['who'] ) && false === strpos( json_encode( $fh_rec['proof'] ), 'Shop Owner' ) && $fh_cm['entries_text'] === $fh_rec['proof']['entries_text'] && $fh_cm['started_at'] === $fh_rec['proof']['started_at'] );

echo "8. Real run() output from the browser files (fixtures/payloads.json, written by admin.test.js)\n";
$fh_file = __DIR__ . '/fixtures/payloads.json';
$fh_fx   = is_file( $fh_file ) ? json_decode( (string) file_get_contents( $fh_file ), true ) : null;
check( 'the fixture is there and has cases', is_array( $fh_fx ) && ! empty( $fh_fx['cases'] ) );
$fh_n = 0;
foreach ( (array) ( $fh_fx['cases'] ?? array() ) as $fh_case ) {
	$fh_commit = $fh_case['commit'];
	$fh_why    = Seeded::check_finish( $fh_commit, $fh_case['payload'] );
	check( 'accepted: ' . $fh_case['label'], '' === $fh_why, $fh_why );
	$fh_n++;
	if ( count( $fh_case['payload']['ranked'] ) > 1 ) {
		$fh_sw                 = $fh_case['payload'];
		$fh_t                  = $fh_sw['ranked'][0];
		$fh_sw['ranked'][0]    = $fh_sw['ranked'][1];
		$fh_sw['ranked'][1]    = $fh_t;
		check( '… with the first two swapped: refused', '' !== Seeded::check_finish( $fh_commit, $fh_sw ) );
	}
}
check( 'the lists of lottery-draw/tests/entry-lists.json and 6 / 3,000 entrants are among them', $fh_n >= 10 && in_array( '6 entrants', array_column( (array) $fh_fx['cases'], 'label' ), true ) && in_array( '3,000 entrants', array_column( (array) $fh_fx['cases'], 'label' ), true ) );

fh_finish();
