<?php
/**
 * Core\View::build() — the one thing pages, REST and styles get:
 *   - the exact keys of ARCHITECTURE §1.2
 *   - `result` null until the record row exists; in `started` no seed and
 *     no entry list anywhere in the view
 *   - no `by` / `who` / `set_aside_by` / e-mail / IP at any depth
 *   - proof keys limited to the kind's PUBLIC_PROOF_KEYS
 *   - names stay plain text in the view; the default record_html()
 *     escapes them once; the default forum text names no one who pressed
 *   - the fixture kind acted on through run_act() gives a public view
 *
 * Run from the plugin root:  php includes/sections/events/tests/view-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );

/** Every key at any depth. */
function fh_keys_deep( $a ) {
	$out = array();
	if ( is_array( $a ) ) {
		foreach ( $a as $k => $v ) {
			$out[] = (string) $k;
			$out   = array_merge( $out, fh_keys_deep( $v ) );
		}
	}
	return $out;
}

$fh_cid = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo' ) );
$fh_c   = Contest_Store::contest( $fh_cid );
$fh_e   = Contest_Store::event( $fh_c['event'] );
$fh_ctx = new Ctx( Clock::at( '2031-01-08 09:00' ), 'Shop Owner <owner@shop.test>', function ( $a, $b ) { return $a; } );

echo "1. Before the record\n";
Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => "<b>BoldBo</b>\nSumpThing\nhidden-list-name" ), $fh_ctx );
Contest_Store::run_act( $fh_cid, 'start', array(), $fh_ctx );
$fh_state = Contest_Store::state( $fh_cid, $fh_ctx->now );
$fh_v     = View::build( $fh_c, $fh_e, $fh_state, $fh_ctx->now );
$fh_json  = json_encode( $fh_v );
check( 'the top keys, exactly', array( 'v', 'contest', 'event', 'phase', 'style', 'shows', 'facts', 'result' ) === array_keys( $fh_v ), json_encode( array_keys( $fh_v ) ) );
check( 'phase started (a commit, no record)', 'started' === $fh_v['phase'] );
check( 'result is null', null === $fh_v['result'] );
check( 'no seed anywhere in the view', false === strpos( $fh_json, 'FIXTURE-SEED' ) );
check( 'no entry list anywhere in the view', false === strpos( $fh_json, 'hidden-list-name' ) && false === strpos( $fh_json, 'BoldBo' ) );
check( 'the contest keys, exactly', array( 'id', 'n', 'title', 'prize', 'url', 'closes', 'announce', 'how_to_enter', 'kind_label' ) === array_keys( $fh_v['contest'] ), json_encode( $fh_v['contest'] ) );
check( '… closes in shop time with the zone, announce in words', '01-07-31 9:00 PM CST' === $fh_v['contest']['closes'] && 'Wednesday, January 8' === $fh_v['contest']['announce'] );
check( '… its address (pretty)', 'https://shop.test/giveaways/winter-fun/photo/' === $fh_v['contest']['url'], $fh_v['contest']['url'] );
check( '… the kind\'s label', 'Test kind (fixture)' === $fh_v['contest']['kind_label'] );
check( 'the event keys, exactly', array( 'title', 'url', 'theme' ) === array_keys( $fh_v['event'] ) && 'https://shop.test/giveaways/winter-fun/' === $fh_v['event']['url'] && 'fixture' === $fh_v['event']['theme'] );
check( 'the style after the fall-back rules (plain), what the kind shows', 'plain' === $fh_v['style'] && 'names' === $fh_v['shows'] );
check( 'facts are the kind\'s plain sentences', array( 'Post one photo in the thread.' ) === $fh_v['facts'], json_encode( $fh_v['facts'] ) );
check( 'no event: null', null === View::build( $fh_c, null, $fh_state, $fh_ctx->now )['event'] );
update_option( 'permalink_structure', '' );
check( 'plain links without pretty permalinks', 'https://shop.test/?fhe_giveaways=winter-fun&fhe_contest=photo' === View::build( $fh_c, $fh_e, $fh_state, $fh_ctx->now )['contest']['url'] );
update_option( 'permalink_structure', '/%postname%/' );
$fh_closed = View::build( $fh_c, $fh_e, array( 'input' => array( 'truth' => 987654 ), 'commit' => null, 'record' => null, 'phase' => 'closed' ), $fh_ctx->now );
check( 'in closed: no result, no truth', null === $fh_closed['result'] && false === strpos( json_encode( $fh_closed ), '987654' ) );
check( 'a seed a kind put into its facts by mistake is still left out before the record', false === strpos( json_encode( View::build( $fh_c, $fh_e, array( 'input' => array( 'data' => array( 'leak' => 1 ) ), 'commit' => array( 'seed' => 'FIXTURE-SEED-LEAK' ), 'record' => null, 'phase' => 'started' ), $fh_ctx->now ) ), 'FIXTURE-SEED-LEAK' ) );

echo "2. After the record\n";
Contest_Store::run_act( $fh_cid, 'record', array(), $fh_ctx );
Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => 'Did not answer' ), $fh_ctx );
$fh_state = Contest_Store::state( $fh_cid, $fh_ctx->now );
$fh_v     = View::build( $fh_c, $fh_e, $fh_state, $fh_ctx->now );
$fh_json  = json_encode( $fh_v );
check( 'phase decided, result set', 'decided' === $fh_v['phase'] && is_array( $fh_v['result'] ) );
check( 'the result keys, exactly', array( 'decided', 'winners', 'lines', 'ranked', 'counts', 'label', 'proof' ) === array_keys( $fh_v['result'] ), json_encode( array_keys( (array) $fh_v['result'] ) ) );
check( 'decided in shop time', '01-08-31 9:00 AM CST' === $fh_v['result']['decided'] );
check( 'the winner standing', array( 'SumpThing' ) === $fh_v['result']['winners'] );
check( 'lines: n, name, at, reason only', array( 'n', 'name', 'at', 'reason' ) === array_keys( $fh_v['result']['lines'][0] ) && 'Did not answer' === $fh_v['result']['lines'][0]['reason'] && '01-08-31 9:00 AM CST' === $fh_v['result']['lines'][0]['at'] );
check( 'ranked: name, note', array( 'name', 'note' ) === array_keys( $fh_v['result']['ranked'][0] ) && '<b>BoldBo</b>' === $fh_v['result']['ranked'][0]['name'] );
check( 'names are plain text in the view (escaped by whoever prints them)', '<b>BoldBo</b>' === $fh_v['result']['lines'][0]['name'] );
check( 'counts: people, entries', array( 'people' => 3, 'entries' => 3 ) === $fh_v['result']['counts'] );
check( 'the kind\'s honest label', 'Picked by the fixture kind.' === $fh_v['result']['label'] );
check( 'proof: only the kind\'s public keys', array( 'method', 'how' ) === array_keys( $fh_v['result']['proof'] ), json_encode( $fh_v['result']['proof'] ) );
$fh_deep = fh_keys_deep( $fh_v );
foreach ( array( 'by', 'who', 'set_aside_by', 'ip', 'ip_hash', 'email' ) as $fh_k ) {
	check( 'no "' . $fh_k . '" key at any depth', ! in_array( $fh_k, $fh_deep, true ) );
}
check( 'no e-mail address, no one who pressed', false === strpos( $fh_json, '@' ) && false === strpos( $fh_json, 'Shop Owner' ) );
check( 'never a ticket order or the seed in the view', false === strpos( $fh_json, 'FIXTURE-SEED' ) && ! in_array( 'order', $fh_deep, true ) );

echo "3. strip(): core drops private keys at any depth, whatever a kind lets through\n";
$fh_s = View::strip( array( 'a' => array( 'b' => array( 'who' => 'x', 'name' => 'y', 'email' => 'e' ), 'ip_hash' => 'h' ), 'by' => 'z', 'list' => array( array( 'set_aside_by' => 'q', 'ip' => '1' ) ) ) );
check( 'by / who / set_aside_by / ip / ip_hash / email gone; the rest kept', array( 'a' => array( 'b' => array( 'name' => 'y' ) ), 'list' => array( array() ) ) === $fh_s, json_encode( $fh_s ) );
$fh_pieces = array(
	array(
		'from' => 'GobyGal',
		'gave' => '7Q',
	),
	array(
		'from' => '',
		'gave' => 'REEF',
	),
);
check( 'seed pieces are stored as { from, gave } (never "who"): the givers\' names reach the public view', array( 'pieces' => $fh_pieces ) === View::strip( array( 'pieces' => $fh_pieces ) ) );
check( '… View::PIECE_KEYS pins that shape', array( 'from', 'gave' ) === View::PIECE_KEYS && array() === array_intersect( View::PIECE_KEYS, View::PRIVATE_KEYS ) );

echo "4. The default record_html() and forum_text()\n";
$fh_kind = Registry::kinds()['fixture'];
$fh_html = $fh_kind->record_html( $fh_c, $fh_v );
check( 'the winner and the lines, each name escaped once', false !== strpos( $fh_html, '&lt;b&gt;BoldBo&lt;/b&gt;' ) && false === strpos( $fh_html, '<b>BoldBo' ) && false === strpos( $fh_html, '&amp;lt;' ) && false !== strpos( $fh_html, 'SumpThing' ) );
check( '… the reason shown', false !== strpos( $fh_html, 'Did not answer' ) );
check( 'nothing before a record', '' === $fh_kind->record_html( $fh_c, array( 'result' => null ) ) );
$fh_urls = array( 'contest' => 'https://shop.test/giveaways/winter-fun/photo/', 'watch' => 'https://shop.test/giveaways/winter-fun/photo/#watch', 'event' => 'https://shop.test/giveaways/winter-fun/', 'check_page' => '' );
$fh_ft   = $fh_kind->forum_text( $fh_c, $fh_v, $fh_urls, 'result' );
check( 'the result text: title, prize, winner, page link; plain text', false !== strpos( $fh_ft, 'Photo' ) && false !== strpos( $fh_ft, 'A test prize' ) && false !== strpos( $fh_ft, 'SumpThing' ) && false !== strpos( $fh_ft, $fh_urls['contest'] ) && false === strpos( $fh_ft, '&lt;' ) );
check( '… never who pressed', false === strpos( $fh_ft, 'Shop Owner' ) && false === strpos( $fh_ft, '@' ) );
$fh_op = $fh_kind->forum_text( $fh_c, View::build( $fh_c, $fh_e, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), Clock::at( '2031-01-06 10:00' ) ), $fh_urls, 'opening' );
check( 'the opening text: title, how to enter, closing time, page link', false !== strpos( $fh_op, 'Photo' ) && false !== strpos( $fh_op, 'Post one photo' ) && false !== strpos( $fh_op, '9:00 PM CST' ) && false !== strpos( $fh_op, $fh_urls['contest'] ) );
check( 'public_proof() keeps only the listed keys', array( 'method' => 'm' ) === \FisHotel\Misc\Sections\Events\Core\Kind_Base::keep( array( 'method' => 'm', 'by' => 'b' ), array( 'method' ) ) && array( 'method' => 'fixture', 'how' => 'h' ) === $fh_kind->public_proof( array( 'how' => 'h', 'method' => 'fixture', 'who' => 'w', 'secret' => 's' ) ) );

echo "5. A contest whose kind is gone still has a view\n";
$fh_gone = $fh_c;
$fh_gone['kind'] = 'not-installed';
$fh_g = View::build( $fh_gone, $fh_e, $fh_state, $fh_ctx->now );
check( 'the record shown with only its method as proof, no facts, no label', array( 'SumpThing' ) === $fh_g['result']['winners'] && array( 'method' ) === array_keys( $fh_g['result']['proof'] ) && array() === $fh_g['facts'] && '' === $fh_g['result']['label'] );

fh_finish();
