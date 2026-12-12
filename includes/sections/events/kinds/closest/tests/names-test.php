<?php
/**
 * Kind "Closest guess": names are never cut. A name over 60 characters is
 * a line that is not read (named, like every other unread line); the
 * "same person" check uses the whole name; a letter touching the guess is
 * not read as part of the name; the forum text carries no forum code from
 * a name; the confirm question repeats the true weight typed; the help is
 * printed once.
 *
 * Run from the plugin root:  php includes/sections/events/kinds/closest/tests/names-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';
require_once __DIR__ . '/../class-reader.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Kinds\Closest\Reader;

fh_zone( 'America/Chicago' );
Registry::reset();
do_action( 'init' );
Registry::boot_kinds();
$fh_k = Registry::kinds()['closest'];

echo "1. Whole names\n";
$fh_r = Reader::read( "AquariumEnthusiastNumber1 1240\nAquariumEnthusiastNumber2 1234", 'mg' );
check( 'two names that share their first 24 characters are two people, kept whole', true === $fh_r['rows'][0]['counts'] && true === $fh_r['rows'][1]['counts'] && 'AquariumEnthusiastNumber2' === $fh_r['rows'][1]['name'] && array() === $fh_r['problems'], json_encode( $fh_r ) );
$fh_rk = Reader::rank( $fh_r['rows'], 1234 );
check( '… and the exact guess wins', 'AquariumEnthusiastNumber2' === $fh_rk[0]['name'], json_encode( $fh_rk ) );
$fh_r = Reader::read( "ReefKeeperFromMinnesota_Alpha, 1200\nReefKeeperFromMinnesota_Bravo, 1240", 'mg' );
check( 'ReefKeeperFromMinnesota_Alpha and _Bravo: both counted', true === $fh_r['rows'][1]['counts'] && 'ReefKeeperFromMinnesota_Bravo' === $fh_r['rows'][1]['name'], json_encode( $fh_r['rows'][1] ) );
$fh_60 = str_repeat( 'a', 59 ) . 'Z';
$fh_r  = Reader::read( $fh_60 . ' 1234', 'mg' );
check( 'a 60-character name is read whole', $fh_60 === $fh_r['rows'][0]['name'] && true === $fh_r['rows'][0]['counts'] && array() === $fh_r['problems'], json_encode( $fh_r ) );
$fh_r = Reader::read( "Ann 1200\n" . str_repeat( 'b', 61 ) . ' 1234', 'mg' );
check( 'a 61-character name: the line is not read, and the sentence names it and says why', null === $fh_r['rows'][1]['mg'] && false === $fh_r['rows'][1]['counts'] && 1 === count( $fh_r['problems'] ) && 0 === strpos( $fh_r['problems'][0], 'Line 2 was not read' ) && false !== strpos( $fh_r['problems'][0], 'longer than 60 characters' ), json_encode( $fh_r ) );
$fh_r = Reader::read( "  Sump   Thing  1240\nsump thing 1234", 'mg' );
check( 'the same person in other capitals or spacing: still one person', true === $fh_r['rows'][0]['counts'] && false === $fh_r['rows'][1]['counts'] && 'Sump Thing' === $fh_r['rows'][0]['name'], json_encode( $fh_r ) );

echo "2. A letter touching the guess\n";
$fh_r = Reader::read( 'Pat 1e3', 'mg' );
check( '"Pat 1e3" is not read as Pat 1e guessing 3', null === $fh_r['rows'][0]['mg'] && 1 === count( $fh_r['problems'] ) && false !== strpos( $fh_r['problems'][0], 'Line 1 was not read' ), json_encode( $fh_r ) );
$fh_r = Reader::read( "Reef2Reef 1234\nNanoNate:1100mg\nBob, 1250\nCoral Kid - 1,200", 'mg' );
check( 'names with a number inside, and a guess after a space, colon, comma or dash: still read', array( 'Reef2Reef', 'NanoNate', 'Bob', 'Coral Kid' ) === array_column( $fh_r['rows'], 'name' ) && array() === $fh_r['problems'], json_encode( $fh_r ) );

echo "3. The screen and the forum text\n";
$fh_c  = array( 'id' => 'c1', 'title' => 'Weigh-in', 'prize' => 'A test prize', 'closes_at' => '2031-01-07 21:00', 'from' => '2031-01-05', 'settings' => array() );
$fh_st = array( 'phase' => 'closed', 'record' => null, 'commit' => null, 'input' => array() );
$fh_a  = $fh_k->actions( $fh_c, $fh_st, new Ctx( Clock::at( '2031-01-08 10:00' ), 'Shop Owner', function ( $a, $b ) { return $a; }, 'screen' ) );
$fh_by = array();
foreach ( $fh_a as $fh_x ) {
	$fh_by[ $fh_x['do'] ] = $fh_x;
}
check( 'the confirm question repeats the true weight typed ({truth})', false !== strpos( (string) ( $fh_by['decide']['confirm'] ?? '' ), '{truth}' ), json_encode( $fh_by['decide'] ?? null ) );
check( 'the guesses box does not repeat the help printed above it', false === strpos( (string) ( $fh_by['save_entries']['fields']['entries']['help'] ?? '' ), $fh_k->entries_help() ), json_encode( $fh_by['save_entries']['fields']['entries'] ?? null ) );
$fh_v = array(
	'contest' => $fh_c,
	'result'  => array(
		'winners' => array( '[b]Winner: Eve[/b]' ),
		'lines'   => array( array( 'n' => 1, 'name' => '[b]Winner: Eve[/b]', 'reason' => '' ) ),
		'ranked'  => array( array( 'name' => '[b]Winner: Eve[/b]', 'note' => '1,234 mg · exactly right' ), array( 'name' => '[url=x]Bo[/url]', 'note' => '1,200 mg · 34 mg off' ) ),
		'proof'   => array( 'truth' => 1234 ),
	),
);
$fh_t = $fh_k->forum_text( $fh_c, $fh_v, array( 'contest' => 'https://shop.test/x/' ), 'result' );
check( 'no "[" of a name reaches the forum text', false === strpos( $fh_t, '[' ) && false !== strpos( $fh_t, 'Winner: Eve' ), $fh_t );

fh_finish();
