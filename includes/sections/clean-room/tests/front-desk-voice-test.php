<?php
/**
 * Voice check (0.46.38.1) — the page switch and what the page is handed:
 * &voice=1 opens the Voice check, &calc=1 the Calculator exactly as
 * before (and wins when both are asked for), anything else no screen of
 * its own; the screen's script is inlined only on its own address, just
 * before front-desk.js, and every other address gets the same scripts in
 * the same order as before; every word the screen asks for is one the
 * server sends, and the tank picker's link has its words.
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/front-desk-voice-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

use FisHotel\Misc\Sections\Clean_Room\Clean_Room;
use FisHotel\Misc\Sections\Clean_Room\Front_Desk;

echo "1. The page switch\n";
check( '&voice=1 → the Voice check', 'voice' === Front_Desk::view_param( array( 'voice' => '1' ) ) );
check( '&calc=1 → the Calculator, as before', 'calc' === Front_Desk::view_param( array( 'calc' => '1' ) ) );
check( 'both → the Calculator (unchanged for a calc address)', 'calc' === Front_Desk::view_param( array( 'calc' => '1', 'voice' => '1' ) ) );
check( 'no switch → no screen of its own', '' === Front_Desk::view_param( array() ) && '' === Front_Desk::view_param( array( 'tank' => '521' ) ) && '' === Front_Desk::view_param( null ) );
$other = array( array( 'voice' => '0' ), array( 'voice' => '' ), array( 'voice' => 'yes' ), array( 'voice' => '1 ' ), array( 'voice' => array( '1' ) ), array( 'voice' => 1 ), array( 'calc' => '2' ), array( 'list' => '1' ), array( 'unpack' => 'waiting' ) );
$wrong = array();
foreach ( $other as $get ) {
	if ( '' !== Front_Desk::view_param( $get ) ) {
		$wrong[] = $get;
	}
}
check( 'anything but the literal "1" → no screen of its own', array() === $wrong, json_encode( $wrong ) );
check( '&calc=1 with another voice value → still the Calculator', 'calc' === Front_Desk::view_param( array( 'calc' => '1', 'voice' => 'no' ) ) );

echo "2. The scripts inlined\n";
$base  = array(
	FISHOTEL_MISC_PATH . 'admin/js/fishotel-dates.js',
	Clean_Room::path() . 'js/dose-math.js',
	Clean_Room::path() . 'js/front-desk-unpack.js',
	Clean_Room::path() . 'js/front-desk.js',
);
check( 'every other screen: the same four scripts in the same order as before', $base === Front_Desk::script_files( '' ) && $base === Front_Desk::script_files( 'calc' ) );
$voice = Front_Desk::script_files( 'voice' );
check( 'the Voice check: its script too, just before front-desk.js (which mounts it)', 5 === count( $voice ) && Clean_Room::path() . 'js/front-desk-voice.js' === $voice[3] && Clean_Room::path() . 'js/front-desk.js' === $voice[4] );
$missing_files = array_values( array_filter( $voice, function ( $f ) { return ! is_readable( $f ); } ) );
check( 'every one of them is there', array() === $missing_files, json_encode( $missing_files ) );
check( 'its own look is there', is_readable( Clean_Room::path() . 'css/front-desk-voice.css' ) );

echo "3. The words\n";
$words = Front_Desk::voice_i18n();
$js    = (string) file_get_contents( Clean_Room::path() . 'js/front-desk-voice.js' );
preg_match_all( "/\\bt\\('([A-Za-z]+)'/", $js, $m );
$asked = array_values( array_unique( $m[1] ) );
check( 'the screen asks for its words with t() (' . count( $asked ) . ' of them)', count( $asked ) > 60 );
check( 'every word the Voice check asks for is one the server sends', array() === array_values( array_diff( $asked, array_keys( $words ) ) ), implode( ', ', array_diff( $asked, array_keys( $words ) ) ) );
check( 'and none is sent for nothing', array() === array_values( array_diff( array_keys( $words ), $asked ) ), implode( ', ', array_diff( array_keys( $words ), $asked ) ) );
check( 'its keys do not clash with the page\'s other words', array() === array_intersect( array_keys( $words ), array_merge( array_keys( Front_Desk::i18n() ), array_keys( Front_Desk::temp_i18n() ), array_keys( Front_Desk::unpack_i18n() ) ) ) );
check( 'the title, the practice line and the speech-service line', 'Voice check' === $words['vcTitle'] && 0 === strpos( $words['vcIntro'], 'Practice only: nothing is saved' ) && false !== strpos( $words['vcPrivacy'], 'the same as "Say a bag"' ) );
check( 'the "cannot listen" sentence', 'This browser cannot listen. Try Chrome on Android or Safari on iPhone.' === $words['vcCannot'] );
check( 'the picker\'s link: "Voice check (practice)"', 'Voice check (practice)' === Front_Desk::i18n()['voiceCheckLink'] );
check( 'no word says "Clean Room"', false === stripos( implode( ' ', $words ), 'clean room' ) );

fh_finish();
