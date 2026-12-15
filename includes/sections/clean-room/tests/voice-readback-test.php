<?php
/**
 * 0.46.36: the phone reads a spoken arrival back with the same words as
 * the server — the size heard in inches, the day the fish arrived, the QT
 * start. The parser's answers for a set of phrases are kept in
 * fixtures/voice-readback.json; this test checks they are still what
 * Parser::parse() gives (FH_FIXTURE_WRITE=1 writes them again), and
 * qt-start-phone.test.js checks that js/front-desk.js previewSentence()
 * reads each of them exactly as Parser::summary() does.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/voice-readback-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Parser;

$tanks = array();
foreach ( array( 511, 512, 513, 521 ) as $n ) {
	$tanks[] = array( 'number' => $n, 'building' => 500, 'level' => 1, 'position' => 1, 'status' => 'active', 'area' => 'spa' );
}
$ctx = array(
	'tank'    => 521,
	'today'   => '2026-12-15',
	'tanks'   => $tanks,
	'sizes'   => array(
		array( 'slug' => 'small', 'label' => 'Small' ),
		array( 'slug' => '2-3', 'label' => '2-3"' ),
		array( 'slug' => '3-4', 'label' => '3-4"' ),
		array( 'slug' => '4-5', 'label' => '4-5"' ),
		array( 'slug' => '5-6', 'label' => '5-6"' ),
		array( 'slug' => '6-7', 'label' => '6-7"' ),
		array( 'slug' => '9-10', 'label' => '9-10"' ),
		array( 'slug' => '9-11', 'label' => '9-11"' ),
	),
	'species' => array(
		array( 'product_id' => 31, 'name' => 'Blonde Naso Tang', 'variants' => array( array( 'text' => 'Blonde Naso Tang', 'kind' => 'title' ) ) ),
		array( 'product_id' => 32, 'name' => 'Yellow Test Tang', 'variants' => array( array( 'text' => 'Yellow Test Tang', 'kind' => 'title' ) ) ),
	),
);
$said = array(
	'Check in a 6" Blonde naso into Tank 511',
	'check in a six inch blonde naso into 511',
	'check in a 4.5 inch blonde naso into tank 511',
	'check in a 10 inch blonde naso into tank 511',
	'check in a 12 inch blonde naso into tank 511',
	'two blonde nasos into tank 511, arrived Friday, start QT Monday',
	'three yellow test tangs into 512, start QT tomorrow',
	'a blonde naso into tank 511, start QT',
	'four yellow test tangs in 513',
	'start QT Monday for the whole system',
	'start QT',
	'start QT today in tank 512',
	// Unpack on the phone (0.46.36): the owner's sentence as a phone's dictation writes it, on a tank screen.
	'check in a six inches blonde naso into tank five eleven',
	'check in a 6-inch blonde naso in 511',
);
$got = array();
foreach ( $said as $text ) {
	$r = Parser::parse( $text, $ctx );
	$got[] = array(
		'said'    => $text,
		'p'       => array_intersect_key( $r, array_flip( array( 'intent', 'qty', 'tank', 'to_tank', 'species', 'needs', 'size', 'arrived', 'qt_start', 'all' ) ) ),
		'summary' => $r['summary'],
	);
}
$file = __DIR__ . '/fixtures/voice-readback.json';
if ( getenv( 'FH_FIXTURE_WRITE' ) ) {
	file_put_contents( $file, json_encode( $got, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION ) . "\n" );
	echo "written\n";
	exit( 0 );
}
$kept = json_decode( (string) file_get_contents( $file ), true );
check( 'the fixture is the parser\'s answer today', json_decode( json_encode( $got, JSON_PRESERVE_ZERO_FRACTION ), true ) === $kept );
check( 'the owner\'s sentence: one fish, measured 6 inches, Tank 511, the smaller of the two sizes on the line', '1 × Blonde Naso Tang · 5-6" arriving in Tank 511 today (measured 6": on the line between two sizes, the smaller; the other is a tap away)' === $got[0]['summary'], $got[0]['summary'] );
check( 'a size two labels hold (not on a line): asked, never guessed', false !== strpos( $got[3]['summary'], 'Size: 10" fits 9-10" and 9-11" — pick it on the fish.' ) || false !== strpos( $got[3]['summary'], 'fits' ), $got[3]['summary'] );
check( 'no size holds it: asked', false !== strpos( $got[4]['summary'], 'no size holds 12"' ), $got[4]['summary'] );
check( 'the day they arrived and the QT start are read back', '2 × Blonde Naso Tang arriving in Tank 511 on Fri 12-11-26 · QT starts Mon 12-21-26' === $got[5]['summary'], $got[5]['summary'] );
check( 'a count of fish with a QT start is an arrival with its QT start', '3 × Yellow Test Tang arriving in Tank 512 today · QT starts Wed 12-16-26' === $got[6]['summary'], $got[6]['summary'] );
check( 'a QT start alone moves the groups of a tank (read back, never written by itself)', 'qt_start' === $got[9]['p']['intent'] && 'QT start → Mon 12-21-26 for the whole system of Tank 521' === $got[9]['summary'] && 'qt_start' === $got[11]['p']['intent'] && 512 === $got[11]['p']['tank'], $got[9]['summary'] );
check( 'dictated in words, on a tank screen: the same bag', $got[0]['summary'] === $got[12]['summary'] && $got[0]['summary'] === $got[13]['summary'], $got[12]['summary'] . ' | ' . $got[13]['summary'] );
fh_finish();
