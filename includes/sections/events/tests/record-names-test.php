<?php
/**
 * The records of the drawing and closest-guess kinds print names the way
 * core does (Event_Pages::h): an entity such as &#10; or &#x202E; typed in
 * a name is shown as typed, and right-to-left override characters are left
 * out, so a name can neither add a line to "The list of entries, as drawn"
 * nor turn the text after it around. The view (what the browser check
 * reads) keeps the names exactly as they were drawn.
 *
 * Run from the plugin root:  php includes/sections/events/tests/record-names-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Registry;

fh_zone( 'America/Chicago' );
Registry::reset();
do_action( 'init' );
Registry::boot_kinds();
$fh_kinds = Registry::kinds();

$fh_nl  = 'Tom&#10;Fake line';
$fh_rlo = "Evil\u{202E}gnp.exe";
$fh_hex = 'Ann&#x202E;exe';
$fh_ok  = 'Amp &amp; Co';

$fh_bad_in = function ( $html ) use ( $fh_rlo ) {
	$bad = array();
	if ( preg_match( '/(?<!&amp;)&#10;|(?<!&amp;)&#x202E;/i', $html ) ) {
		$bad[] = 'an entity the browser turns into a line break or an override';
	}
	if ( preg_match( '/[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $html ) ) {
		$bad[] = 'a right-to-left override character';
	}
	return $bad;
};

echo "1. The drawing's record\n";
$fh_list = implode( "\n", array( $fh_nl, $fh_rlo, $fh_hex, $fh_ok ) );
$fh_v    = array(
	'result' => array(
		'winners' => array( $fh_nl ),
		'lines'   => array(
			array( 'n' => 1, 'name' => $fh_rlo, 'at' => '01-08-31 9:00 AM CST', 'reason' => 'no answer' ),
			array( 'n' => 2, 'name' => $fh_nl, 'at' => '01-08-31 9:00 AM CST', 'reason' => '' ),
		),
		'ranked'  => array( array( 'name' => $fh_rlo ), array( 'name' => $fh_nl ), array( 'name' => $fh_hex ), array( 'name' => $fh_ok ) ),
		'counts'  => array( 'people' => 4, 'entries' => 4 ),
		'label'   => 'Seeded draw.',
		'proof'   => array( 'method' => 'seeded', 'seed' => 'FH-1', 'seed_from' => 'site', 'draw_name' => 'D', 'entries_text' => $fh_list ),
	),
);
$fh_h = $fh_kinds['drawing']->record_html( array( 'id' => 'c1' ), $fh_v );
check( 'no entity that makes a line break or an override, and no override character', array() === $fh_bad_in( $fh_h ), implode( '; ', $fh_bad_in( $fh_h ) ) );
check( 'an entity typed in a name is shown as typed', false !== strpos( $fh_h, 'Tom&amp;#10;Fake line' ) && false !== strpos( $fh_h, 'Ann&amp;#x202E;exe' ), $fh_h );
check( 'an ordinary entity is still escaped once ("Amp &amp; Co" reads "Amp & Co")', false !== strpos( $fh_h, 'Amp &amp; Co' ) && false === strpos( $fh_h, '&amp;amp;' ), $fh_h );
check( 'the list as drawn keeps one line per entry', 1 === preg_match( '#<pre class="fhe-record__entries">([^<]*)</pre>#', $fh_h, $fh_m ) && 4 === count( explode( "\n", $fh_m[1] ) ), $fh_h );
check( 'the name with the override still shows its letters', false !== strpos( $fh_h, 'Evilgnp.exe' ), $fh_h );

echo "2. The closest guess's record\n";
$fh_v = array(
	'result' => array(
		'winners' => array( $fh_nl ),
		'lines'   => array( array( 'n' => 1, 'name' => $fh_nl, 'reason' => '' ) ),
		'ranked'  => array(
			array( 'name' => $fh_nl, 'note' => '1,234 mg · exactly right' ),
			array( 'name' => $fh_rlo, 'note' => '1,200 mg · 34 mg off' ),
		),
		'proof'   => array(
			'truth'       => 1234,
			'not_counted' => array( array( 'line' => 3, 'name' => $fh_hex, 'mg' => 1300, 'why' => 'second guess' ) ),
		),
	),
);
$fh_h = $fh_kinds['closest']->record_html( array( 'id' => 'c2' ), $fh_v );
check( 'no entity that makes a line break or an override, and no override character', array() === $fh_bad_in( $fh_h ), implode( '; ', $fh_bad_in( $fh_h ) ) . ' ' . $fh_h );
check( 'the winner and the not-counted name are shown as typed', false !== strpos( $fh_h, 'Tom&amp;#10;Fake line' ) && false !== strpos( $fh_h, 'Ann&amp;#x202E;exe' ), $fh_h );

fh_finish();
