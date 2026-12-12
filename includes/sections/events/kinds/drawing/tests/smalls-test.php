<?php
/**
 * Kind "Random drawing": the owner walk's small points.
 *
 *   1. a set-aside line keeps the reason apart from the time, and the time
 *      says what it is (when that line became the winner)
 *   2. the opening post says when the winner is announced
 *   3. the typed seed's help says what is really accepted
 *
 * Run from the plugin root:  php includes/sections/events/kinds/drawing/tests/smalls-test.php
 */

require_once __DIR__ . '/screen.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

$k = Registry::kinds()['drawing'];
/** A Ctx at a shop time. */
function fh_ds_ctx( $at ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner', function ( $a, $b ) { return 7; }, 'screen' );
}

echo "1. A set-aside line\n";
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00:00', new DateTimeZone( 'America/Chicago' ) ) );
$cid = fh_ks_drawing();
Contest_Store::run_act( $cid, 'draw', array( 'browser_tickets' => wp_json_encode( array( 'Ann', 'Bob', 'Bob', 'Cy' ) ) ), fh_ds_ctx( '2031-01-08 10:00' ) );
$fh_cm = Contest_Store::state( $cid, Clock::at( '2031-01-08 10:00' ) )['commit'];
Contest_Store::run_act( $cid, 'finish', array( 'payload' => wp_json_encode( array( 'seed' => $fh_cm['seed'], 'drawName' => $fh_cm['draw_name'], 'n' => 1, 'entries_text' => $fh_cm['entries_text'], 'order' => array( 'Bob', 'Cy', 'Ann', 'Bob' ), 'ranked' => array( 'Bob', 'Cy', 'Ann' ) ) ) ), fh_ds_ctx( '2031-01-08 10:00' ) );
Contest_Store::run_act( $cid, 'pick_another', array( 'reason' => 'Bob did not claim by 01-10-31' ), fh_ds_ctx( '2031-01-11 09:00' ) );
Clock::freeze( new DateTimeImmutable( '2031-01-11 09:30:00', new DateTimeZone( 'America/Chicago' ) ) );
$fh_c = Contest_Store::contest( $cid );
$fh_v = View::build( $fh_c, Contest_Store::event( $fh_c['event'] ), Contest_Store::state( $cid, Clock::now() ), Clock::now() );
$fh_h = $k->record_html( $fh_c, $fh_v );
check( 'the set-aside line: the name, when it became the winner, then the reason apart', false !== strpos( $fh_h, '<li><span class="fhe-record__name">Bob</span> <span class="fhe-record__at">(winner from 01-08-31 10:00 AM CST)</span> — <span class="fhe-record__reason">set aside: Bob did not claim by 01-10-31</span></li>' ), $fh_h );
check( 'the next line: its own time, no reason', false !== strpos( $fh_h, '<li><span class="fhe-record__name">Cy</span> <span class="fhe-record__at">(winner from 01-11-31 9:00 AM CST)</span></li>' ) );
check( 'the reason never runs into a time', false === strpos( $fh_h, '01-10-31 01-' ) );

echo "2. The opening post\n";
$fh_vo = View::build( $fh_c, Contest_Store::event( $fh_c['event'] ), array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), Clock::at( '2031-01-06 10:00' ) );
$fh_t  = $k->forum_text( $fh_c, $fh_vo, array( 'contest' => 'https://shop.test/c' ), 'opening' );
check( 'it says when the winner is announced, before the page link', false !== strpos( $fh_t, "The winner is announced Wednesday, January 8.\nhttps://shop.test/c" ), $fh_t );

echo "3. The typed seed's help\n";
$fh_help = $k->fields()['typed_seed']['help'];
check( 'it says any one line of up to 200 characters (a lottery result as posted is fine), and what is not', false === strpos( $fh_help, 'Letters, numbers and dashes' ) && false !== strpos( $fh_help, 'One line of up to 200 characters' ) && false !== strpos( $fh_help, 'two spaces in a row, a tab or < >' ), $fh_help );
check( '… which is what clean() accepts', array() === $k->clean( array( 'seed_from' => 'typed', 'typed_seed' => 'Lottery 01-07-31: 05 18 22 41 63 PB 09' ), array(), false )['errors'] );

fh_finish();
