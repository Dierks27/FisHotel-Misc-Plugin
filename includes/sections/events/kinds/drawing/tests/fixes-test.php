<?php
/**
 * Kind "Random drawing": the review's fixes.
 *
 *   1. an e-mail address in the list is refused, naming its line, at Save
 *      and again at Draw (it would be on the public record for good)
 *   2. with "seed pieces" chosen, a row without "|" is refused with a
 *      sentence that shows how to write it; "| K7Q2" is a piece with no name
 *   3. Pick another: the reason is one line, at most 200 characters
 *   4. after the draw the page says the seed WAS put together (no future)
 *   5. the label never says "your browser confirms" (true only with script)
 *   6. the entries box does not repeat the help printed above it
 *   7. forum text: a name cannot carry forum code
 *
 * Run from the plugin root:  php includes/sections/events/kinds/drawing/tests/fixes-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Kinds\Drawing\Seeded;

fh_zone( 'America/Chicago' );
fh_core_fixtures();
$k = Registry::kinds()['drawing'];

/** A Ctx at a shop time. */
function fh_dx_ctx( $at ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner', function ( $a, $b ) { return 7; } );
}

echo "1. An e-mail address in the list\n";
$fh_list = "GobyGal\nbob@example.com x2\nTangTamer";
$fh_p    = Seeded::pre_commit_problems( $fh_list, Seeded::entrants( $fh_list ), 0, '' );
check( 'the check names line 2 and says why', 1 === count( $fh_p ) && false !== strpos( $fh_p[0], 'Line 2' ) && false !== strpos( $fh_p[0], 'e-mail address' ), json_encode( $fh_p ) );
$cid = fh_add_contest( array( 'kind' => 'drawing', 'short' => 'mail', 'settings' => $k->clean( array(), array(), false )['settings'] ) );
$fh_r = Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => $fh_list ), fh_dx_ctx( '2031-01-06 10:00' ) );
check( 'Save the list: refused, nothing written', false !== strpos( (string) $fh_r['error'], 'e-mail address' ) && null === Contest_Store::raw( Contest_Store::IN . $cid ), json_encode( $fh_r ) );
// A list saved before this rule (or written some other way) is refused again at Draw.
Contest_Store::insert_once( Contest_Store::IN . $cid, array( 'entries_text' => $fh_list, 'entries_saved_at' => '2031-01-06T16:00:00Z' ) );
$fh_r = Contest_Store::run_act( $cid, 'draw', array( 'browser_tickets' => json_encode( Seeded::tickets( Seeded::entrants( $fh_list ) ) ) ), fh_dx_ctx( '2031-01-08 09:00' ) );
check( 'Draw: refused, nothing started', false !== strpos( (string) $fh_r['error'], 'e-mail address' ) && null === Contest_Store::raw( Contest_Store::COMMIT . $cid ), json_encode( $fh_r ) );
$fh_rows = $k->read_entries( $fh_list, array() );
check( 'the read-back on the screen lists the same problem', false !== strpos( implode( ' ', $fh_rows['problems'] ), 'e-mail address' ) );

echo "2. Seed pieces without \"|\"\n";
$fh_cl = $k->clean( array( 'seed_from' => 'pieces', 'pieces' => "GobyGal | K7Q2\nSumpThing 88" ), array(), false );
check( 'with "seed pieces" chosen, row 2 without "|" is refused with how to write it', 1 === count( $fh_cl['errors'] ) && false !== strpos( $fh_cl['errors'][0], 'Row 2' ) && false !== strpos( $fh_cl['errors'][0], 'GobyGal | K7Q2' ), json_encode( $fh_cl['errors'] ) );
$fh_cl = $k->clean( array( 'seed_from' => 'pieces', 'pieces' => "GobyGal | K7Q2\n| 88" ), array(), false );
check( '"| 88" is a piece with no name', array() === $fh_cl['errors'] && 'K7Q2-88' === $fh_cl['settings']['seed'] && '' === $fh_cl['settings']['seed_pieces'][1]['from'], json_encode( $fh_cl ) );
check( '… and it is written back the same way', "GobyGal | K7Q2\n| 88" === $fh_cl['settings']['pieces'] );
$fh_cl = $k->clean( array( 'seed_from' => 'site', 'pieces' => 'SumpThing 88' ), array(), false );
check( 'with the site making the seed, a filled pieces box is refused for that, not read for "|" (owner walk: the record must not say the site made it)', 1 === count( $fh_cl['errors'] ) && false !== strpos( $fh_cl['errors'][0], 'the seed pieces box is filled in' ) && false === strpos( $fh_cl['errors'][0], '"|"' ), json_encode( $fh_cl ) );

echo "3. Pick another: the reason\n";
$cid2  = fh_add_contest( array( 'kind' => 'drawing', 'short' => 'reason', 'settings' => $k->clean( array(), array(), false )['settings'] ) );
$fh_l2 = "Ann\nBob\nCy";
Contest_Store::run_act( $cid2, 'save_entries', array( 'entries' => $fh_l2 ), fh_dx_ctx( '2031-01-06 10:00' ) );
Contest_Store::run_act( $cid2, 'draw', array( 'browser_tickets' => json_encode( array( 'Ann', 'Bob', 'Cy' ) ) ), fh_dx_ctx( '2031-01-08 09:00' ) );
$fh_cm = Contest_Store::read( Contest_Store::COMMIT . $cid2 );
$fh_js = sys_get_temp_dir() . '/fhe-dx-' . getmypid() . '.js';
file_put_contents(
	$fh_js,
	'var path = require( "path" ); var LD = ' . json_encode( dirname( __DIR__, 4 ) . '/lottery-draw/js/' ) . ';
var c = require( LD + "draw-check.js" ); var a = require( ' . json_encode( dirname( __DIR__ ) . '/js/admin.js' ) . ' );
process.stdout.write( JSON.stringify( a.buildPayload( c, ' . json_encode( array( 'seed' => $fh_cm['seed'], 'draw_name' => $fh_cm['draw_name'], 'entries_text' => $fh_cm['entries_text'], 'tickets' => array( 'Ann', 'Bob', 'Cy' ), 'n' => 1 ) ) . ' ).payload ) );'
);
$fh_pay = (string) shell_exec( 'node ' . escapeshellarg( $fh_js ) . ' 2>&1' );
unlink( $fh_js );
$fh_r = Contest_Store::run_act( $cid2, 'finish', array( 'payload' => $fh_pay ), fh_dx_ctx( '2031-01-08 09:01' ) );
check( 'drawn and finished (with the real draw script)', '' === $fh_r['error'], json_encode( $fh_r ) . ' ' . $fh_pay );
$fh_r   = Contest_Store::run_act( $cid2, 'pick_another', array( 'reason' => "Did not\nanswer\t" . str_repeat( 'x', 300 ) ), fh_dx_ctx( '2031-01-09 10:00' ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $cid2 );
$fh_why = (string) ( $fh_rec['lines'][0]['reason'] ?? '' );
check( 'the reason is kept as one line of at most 200 characters', '' === $fh_r['error'] && false === strpos( $fh_why, "\n" ) && 0 === strpos( $fh_why, 'Did not answer x' ) && 200 === ( function_exists( 'mb_strlen' ) ? mb_strlen( $fh_why ) : strlen( $fh_why ) ), json_encode( $fh_why ) );

echo "4. After the draw, the past tense\n";
$fh_set = array( 'seed_from' => 'pieces', 'seed' => 'K7Q2-88' );
$fh_f   = $k->facts( array( 'settings' => $fh_set ), array( 'record' => array( 'x' => 1 ) ), 'decided' );
check( 'decided: "The seed was put together from pieces …"', in_array( 'The seed was put together from pieces given by members, in the order they are listed.', $fh_f, true ) && ! preg_grep( '/will be put together/', $fh_f ), json_encode( $fh_f ) );
$fh_f = $k->facts( array( 'settings' => $fh_set ), array(), 'open' );
check( 'still open: "will be put together"', (bool) preg_grep( '/will be put together/', $fh_f ), json_encode( $fh_f ) );

echo "5. The label without a browser\n";
$fh_ok = true;
foreach ( array( 'site', 'pieces', 'typed', '' ) as $fh_from ) {
	$fh_lab = $k->label_for( array( 'proof' => array( 'seed_from' => $fh_from, 'pieces' => array( array( 'from' => 'GobyGal', 'gave' => 'K7Q2' ) ) ) ) );
	$fh_ok  = $fh_ok && false === stripos( $fh_lab, 'your browser confirms' ) && false !== stripos( $fh_lab, 'browser' );
}
check( 'no label claims a check that did not run; each says a browser can check it', $fh_ok );

echo "6. The entries box\n";
$fh_a = array_column( $k->actions( Contest_Store::contest( $cid ), array( 'phase' => 'open', 'input' => array() ), fh_dx_ctx( '2031-01-06 10:00' ) ), null, 'do' );
check( 'the help above the box is not printed again under it', false === strpos( (string) ( $fh_a['save_entries']['fields']['entries']['help'] ?? '' ), $k->entries_help() ), json_encode( $fh_a['save_entries']['fields']['entries'] ?? null ) );

echo "7. Forum text\n";
$fh_t = $k->forum_text(
	Contest_Store::contest( $cid ),
	array(
		'result' => array(
			'winners' => array( '[b]Winner: Eve[/b]' ),
			'lines'   => array( array( 'name' => '[url=x]Bo[/url]', 'reason' => 'Did not answer' ), array( 'name' => '[b]Winner: Eve[/b]', 'reason' => '' ) ),
			'counts'  => array( 'people' => 2, 'entries' => 2 ),
			'proof'   => array(),
		),
	),
	array( 'contest' => 'https://shop.test/x/' ),
	'result'
);
check( 'no "[" of a name reaches the forum text', false === strpos( $fh_t, '[' ) && false !== strpos( $fh_t, 'Winner: Eve' ), $fh_t );

fh_finish();
