<?php
/**
 * Kind "I already know the winner": the name typed is never cut. Up to 60
 * characters it is kept whole; a longer one is refused in plain words and
 * nothing is written; the "is already the winner" check uses the whole
 * name; the forum text carries no forum code from a name.
 *
 * Run from the plugin root:  php includes/sections/events/kinds/byhand/tests/names-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Core\Registry;

fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );

/** A Ctx on the owner's screen at a shop time. */
function fh_bn_ctx( $at ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner', function ( $a, $b ) { return $a; }, 'screen' );
}

$fh_k   = Registry::kinds()['byhand'];
$fh_cid = fh_add_contest( array( 'kind' => 'byhand', 'short' => 'names', 'settings' => array( 'how' => 'x', 'link' => '' ) ) );
$fh_at  = '2031-01-08 09:00';

echo "1. Record\n";
$fh_long = 'Abcdefghijklmnopqrstuvwxyz0123456789ABCD' . str_repeat( 'e', 21 ); // 61 characters.
$fh_r    = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => $fh_long ), fh_bn_ctx( $fh_at ) );
check( 'a 61-character name is refused in plain words, nothing written', false !== strpos( (string) $fh_r['error'], 'longer than 60 characters' ) && null === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ), json_encode( $fh_r ) );
$fh_40 = 'Abcdefghijklmnopqrstuvwxyz0123456789ABCD';
$fh_r  = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => $fh_40 ), fh_bn_ctx( $fh_at ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'a 40-character name is recorded whole', '' === $fh_r['error'] && array( $fh_40 ) === Record::current_winners( (array) $fh_rec ) && false !== strpos( $fh_r['notice'], $fh_40 ), json_encode( $fh_r ) );

echo "2. Pick another\n";
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => $fh_long, 'reason' => 'Did not answer' ), fh_bn_ctx( $fh_at ) );
check( 'a 61-character next winner is refused, the record unchanged', false !== strpos( (string) $fh_r['error'], 'longer than 60 characters' ) && $fh_rec === Contest_Store::read( Contest_Store::RECORD . $fh_cid ), json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => 'Abcdefghijklmnopqrstuvwx and someone else', 'reason' => 'Did not answer' ), fh_bn_ctx( $fh_at ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'a name that shares its first 24 characters with the winner is another person', '' === $fh_r['error'] && array( 'Abcdefghijklmnopqrstuvwx and someone else' ) === Record::current_winners( (array) $fh_rec ), json_encode( $fh_r ) );

echo "3. Forum text\n";
$fh_c = Contest_Store::contest( $fh_cid );
$fh_t = $fh_k->forum_text( $fh_c, array( 'contest' => $fh_c, 'result' => array( 'winners' => array( '[b]Winner: Eve[/b]' ), 'proof' => array() ) ), array( 'contest' => 'https://shop.test/x/' ), 'result' );
check( 'no "[" of a name reaches the forum text', false === strpos( $fh_t, '[' ) && false !== strpos( $fh_t, 'Winner: Eve' ), $fh_t );

fh_finish();
