<?php
/**
 * Unpack::parse_bag_note() without a pattern over "·" (0.46.37): the
 * same answers as the patterns it replaces, over every note a bag can
 * write and a large set of other and odd ones.
 *
 * The old body is kept below as the reference (old_parse_bag_note()). The
 * corpus holds no letter or digit outside ASCII: those are read one way or
 * the other by a PCRE library that treats letters by their Unicode class,
 * so the reference itself could answer differently on another machine.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/unpack-bag-note-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Unpack;

/** The body of Unpack::parse_bag_note() up to 0.46.37's fix round 4, as it was. */
function old_parse_bag_note( $note ) {
	$note = (string) $note;
	if ( 1 !== preg_match( '/^bag:([A-Za-z0-9]{6,32})((?: · [^·]+)*)$/u', $note, $m ) ) {
		return null;
	}
	$out = array(
		'key'    => $m[1],
		'inches' => null,
		'cost'   => null,
	);
	if ( 1 === preg_match( '/ · (\d+(?:\.\d+)?) in\b/u', $m[2], $i ) ) {
		$out['inches'] = (float) $i[1];
	}
	if ( 1 === preg_match( '/ · cost (\d+(?:\.\d+)?)/u', $m[2], $c ) ) {
		$out['cost'] = (float) $c[1];
	}
	return $out;
}

$corpus = array( '', 'bag:', 'bag:abc', 'bag:abcdef', 'bag:ABCdef12', 'bag:' . str_repeat( 'a', 32 ), 'bag:' . str_repeat( 'a', 33 ), 'Bag:abcdef', ' bag:abcdef', 'bag:abcdef ', 'bag:abcdef\n', "bag:abcdef\n", "bag:abcdef\n\n", "bag:abcdef \xC2\xB7 6 in\n", "bag:abcdef \xC2\xB7 \n", "bag:abcdef \xC2\xB7 ", "bag:abcdef \xC2\xB7", "bag:abcdef\xC2\xB7 6 in", "bag:abcdef \xC2\xB76 in", "bag:abcdef  \xC2\xB7 6 in", "bag:abcdef \xC2\xB7  6 in", "bag:abcdef \xC2\xB7 6 in \xC2\xB7 \xC2\xB7 x", "bag:abcdef \xC2\xB7 6 inches", "bag:abcdef \xC2\xB7 6 in_", "bag:abcdef \xC2\xB7 6 in2", "bag:abcdef \xC2\xB7 6 in.", "bag:abcdef \xC2\xB7 6.5.3 in", "bag:abcdef \xC2\xB7 6. in", "bag:abcdef \xC2\xB7 .5 in", "bag:abcdef \xC2\xB7 cost 12.", "bag:abcdef \xC2\xB7 cost 12.3.4", "bag:abcdef \xC2\xB7 cost x", "bag:abcdef \xC2\xB7 cost  12", "bag:abcdef \xC2\xB7 costs 12", "bag:abcdef \xC2\xB7 cost 12 \xC2\xB7 cost 15", "bag:abcdef \xC2\xB7 7 in \xC2\xB7 6 in", "bag:abcdef \xC2\xB7 x \xC2\xB7 6 in", "bag:abcdef \xC2\xB7 6 in \xE2\x86\x92 x", "bag:abcdef \xC2\xB7 6 in \xC3\x97 2", "bag:abcdef \xFF", "bag:abcdef \xC2", "bag:abcdef \xB7 6 in", "bag:abcdef \xC2\xB7 6 in \xED\xA0\x80", 'qt_start:2026-12-16', 'checkin:2026-12-14', 'undo of #12', 'split from #4', 'arrived:unknown · split from #4', 'doa', 'bag:abcdef12 · received 2026-12-14', 'bag:abcdef12 · did not come before', 'bag:abcdef12 · 6 in · cost 12.34 · did not come before · received 2026-12-14' );

// Every shape bag_note() and Replay::with_received() can write, with the "did not come before" part.
foreach ( array( 'abcdef', 'AbC123xyz0', str_repeat( 'Z9', 16 ) ) as $key ) {
	foreach ( array( null, 6, 2.5, 0.25, 10, 3.75, 12.125 ) as $inches ) {
		foreach ( array( null, 0, 12.34, 1200, 7.5 ) as $cost ) {
			$note = Unpack::bag_note( $key, $inches, $cost );
			foreach ( array( '', ' · ' . Unpack::NOT_CAME_BEFORE ) as $tail ) {
				$corpus[] = $note . $tail;
				$corpus[] = Replay::with_received( $note . $tail, '2026-12-14' );
			}
		}
	}
}

// Random notes from pieces that matter, and random bytes.
mt_srand( 4637 );
$pieces = array( 'bag:', 'abc', 'DEF', '123', 'xyz9', ' · ', "\xC2\xB7", ' ', '  ', 'in', ' in', 'cost ', 'cost', '6', '2.5', '.', '12', '0', "\n", 'x', '_', 'received 2026-12-14', 'did not come before', "\xE2\x86\x92", "\xC3\x97", "\xC2", "\xB7", "\xFF", 'qt_start:', 'checkin:', 'undo of #', '#' );
for ( $n = 0; $n < 40000; $n++ ) {
	$note = 0 === $n % 3 ? 'bag:' . substr( 'abcdefghijKLMNOP0123456789abcdefghijKLM', mt_rand( 0, 5 ), mt_rand( 4, 34 ) ) : '';
	$len  = mt_rand( 0, 9 );
	for ( $i = 0; $i < $len; $i++ ) {
		$note .= $pieces[ mt_rand( 0, count( $pieces ) - 1 ) ];
	}
	$corpus[] = $note;
}
for ( $n = 0; $n < 5000; $n++ ) {
	$note = 'bag:abcdef';
	$len  = mt_rand( 0, 12 );
	for ( $i = 0; $i < $len; $i++ ) {
		$note .= chr( mt_rand( 0, 1 ) ? mt_rand( 32, 126 ) : array( 0xC2, 0xB7, 0x0A, 0x20, 0xFF, 0xC3, 0x97 )[ mt_rand( 0, 6 ) ] );
	}
	$corpus[] = $note;
}

echo "1. The same answer as the old patterns, note for note\n";
$differ = array();
$bags   = 0;
$inches = 0;
$costs  = 0;
foreach ( $corpus as $note ) {
	$old = old_parse_bag_note( $note );
	$new = Unpack::parse_bag_note( $note );
	if ( $old !== $new ) {
		$differ[] = bin2hex( $note ) . ' old ' . json_encode( $old ) . ' new ' . json_encode( $new );
	}
	if ( null !== $old ) {
		$bags++;
		$inches += null !== $old['inches'] ? 1 : 0;
		$costs  += null !== $old['cost'] ? 1 : 0;
	}
}
check( count( $corpus ) . ' notes, ' . $bags . ' of them read as bags: every answer the same', array() === $differ, implode( "\n       ", array_slice( $differ, 0, 8 ) ) );
check( 'the corpus holds notes read as bags with inches (' . $inches . '), with a cost (' . $costs . ') and with neither', $bags > 500 && $inches > 100 && $costs > 100 && $bags > $inches + $costs );

echo "2. The raw bytes\n";
$note = "bag:abcdef12 \xC2\xB7 6 in \xC2\xB7 cost 12.34 \xC2\xB7 did not come before \xC2\xB7 received 2026-12-14";
check( 'a note of every part, as bytes: key, inches and cost', array( 'key' => 'abcdef12', 'inches' => 6.0, 'cost' => 12.34 ) === Unpack::parse_bag_note( $note ), json_encode( Unpack::parse_bag_note( $note ) ) );
check( '"·" is the two bytes C2 B7 in Replay::NOTE_PART', ' ' . "\xC2\xB7" . ' ' === Replay::NOTE_PART );
$method = new ReflectionMethod( Unpack::class, 'parse_bag_note' );
$lines  = array_slice( file( $method->getFileName() ), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1 );
$body   = implode( '', $lines );
check( 'the new body holds no "·" byte pair and no pattern but the UTF-8 check', false === strpos( $body, "\xC2\xB7" ) && 1 === substr_count( $body, 'preg_' ) && false !== strpos( $body, "preg_match( '//u', \$note )" ) );

fh_finish();
