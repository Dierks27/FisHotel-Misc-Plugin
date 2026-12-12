<?php
/**
 * Kind "I already know the winner": the owner walk's small points.
 *
 *   1. the result post names a winner set aside, and why (as the
 *      drawing's does)
 *   2. the opening post says when the winner is announced
 *
 * Run from the plugin root:  php includes/sections/events/kinds/byhand/tests/smalls-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

fh_zone( 'America/Chicago' );
fh_core_fixtures();
$k = Registry::kinds()['byhand'];
/** A Ctx on the owner's screen at a shop time. */
function fh_bs_ctx( $at ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner', function ( $a, $b ) { return 0; }, 'screen' );
}

$cid = fh_add_contest( array( 'kind' => 'byhand', 'short' => 'tank', 'settings' => $k->clean( array( 'how' => 'Most likes in the thread' ), array(), false )['settings'] ) );
$fh_acts = array_column( $k->actions( Contest_Store::contest( $cid ), Contest_Store::state( $cid, Clock::at( '2031-01-08 10:00' ) ), fh_bs_ctx( '2031-01-08 10:00' ) ), null, 'do' );
$fh_do   = (string) array_keys( $fh_acts )[0];
$fh_r    = Contest_Store::run_act( $cid, $fh_do, array( 'name' => 'O\'Reefer', 'winner' => 'O\'Reefer' ), fh_bs_ctx( '2031-01-08 10:00' ) );
$fh_p    = array_column( $k->actions( Contest_Store::contest( $cid ), Contest_Store::state( $cid, Clock::at( '2031-01-09 10:00' ) ), fh_bs_ctx( '2031-01-09 10:00' ) ), null, 'do' );
$fh_pf   = array_keys( (array) ( $fh_p['pick_another']['fields'] ?? array() ) );
$fh_in   = array( 'reason' => 'Did not answer in 3 days' );
foreach ( $fh_pf as $fh_f ) {
	if ( 'reason' !== $fh_f ) {
		$fh_in[ $fh_f ] = 'KelpBo';
	}
}
$fh_r2 = Contest_Store::run_act( $cid, 'pick_another', $fh_in, fh_bs_ctx( '2031-01-09 10:00' ) );
check( 'set up: a winner recorded, then set aside for KelpBo', '' === (string) ( $fh_r['error'] ?? '' ) && '' === (string) ( $fh_r2['error'] ?? '' ), json_encode( array( $fh_do, $fh_r, $fh_r2, $fh_pf ) ) );

echo "1. The result post\n";
$fh_c = Contest_Store::contest( $cid );
$fh_v = View::build( $fh_c, Contest_Store::event( $fh_c['event'] ), Contest_Store::state( $cid, Clock::at( '2031-01-09 10:05' ) ), Clock::at( '2031-01-09 10:05' ) );
$fh_t = $k->forum_text( $fh_c, $fh_v, array( 'contest' => 'https://shop.test/c' ), 'result' );
check( 'the winner, then the one set aside and why', false !== strpos( $fh_t, "Winner: KelpBo\nSet aside: O'Reefer (Did not answer in 3 days)" ), $fh_t );

echo "2. The opening post\n";
$fh_vo = View::build( $fh_c, Contest_Store::event( $fh_c['event'] ), array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), Clock::at( '2031-01-06 10:00' ) );
$fh_t  = $k->forum_text( $fh_c, $fh_vo, array( 'contest' => 'https://shop.test/c' ), 'opening' );
check( 'it says when the winner is announced, before the page link', false !== strpos( $fh_t, "The winner is announced Wednesday, January 8.\nhttps://shop.test/c" ), $fh_t );

fh_finish();
