<?php
/**
 * The game's REST routes keep every guard of the old plugin — a one-time
 * token per round (also against a score posted twice at once), the
 * minimum round time, the maximum score, the per-visitor limits, closed
 * scores — and read the scores of an older slug (frenzy also reads
 * fishmas). Slugs in the table that no event claims are listed.
 *
 * Run from the plugin root:  php includes/sections/events/tests/scores-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
Events_Test_Boot::go();

use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Store;

/** Loads the classes without hooking anything. */
class Events_Test_Boot {
	public static function go() {
		\FisHotel\Misc\Sections\Events\Events::load();
	}
}

global $wpdb;
$wpdb->create_scores_table();
$fh_old = function ( $slug, $name, $score, $when ) use ( $wpdb ) {
	$wpdb->insert( 'wp_fhe_scores', array( 'event' => $slug, 'name' => $name, 'score' => $score, 'ip_hash' => hash( 'sha256', 'x' . $name ), 'created' => $when ) );
};
$fh_old( 'fishmas', 'ReefDad42', 900, '2026-12-01 10:00:00' );
$fh_old( 'fishmas', 'ReefDad42', 400, '2026-12-01 10:05:00' );
$fh_old( 'fishmas', 'TangTamer', 700, '2026-12-01 11:00:00' );
$fh_old( 'frenzy', 'TangTamer', 950, '2026-12-02 11:00:00' );
$fh_old( 'frenzy', 'GobyGal', 300, '2026-12-02 12:00:00' );
$fh_old( 'xmas-2025', 'OldTimer', 1200, '2025-12-20 12:00:00' );

/** Start a round and return its token. */
function fh_start( $slug = 'frenzy' ) {
	$r = Api::start( fh_req( $slug ) );
	return is_wp_error( $r ) ? $r : $r->data['token'];
}
/** Pretend the round began $secs ago. */
function fh_age( $tok, $secs ) {
	$GLOBALS['fh_transients'][ 'fhe_tok_' . $tok ]['t'] = microtime( true ) - $secs;
}

echo "1. Older slugs\n";
check( 'frenzy also reads fishmas', array( 'frenzy', 'fishmas' ) === Catalog::reads( 'frenzy' ) );
$fh_st = Store::standings( 'frenzy', 0 );
check( 'standings join both slugs, best score each, highest first', array( array( 'TangTamer', 950 ), array( 'ReefDad42', 900 ), array( 'GobyGal', 300 ) ) === array_map( function ( $r ) { return array( $r['name'], (int) $r['score'] ); }, $fh_st ), json_encode( $fh_st ) );
$fh_board = Api::board( fh_req( 'frenzy' ) );
check( 'the public board counts the players of both', 200 === fh_status( $fh_board ) && 3 === $fh_board->data['players'] && 'TangTamer' === $fh_board->data['top'][0]['name'] );
check( 'the board never carries an IP hash or a date', false === strpos( json_encode( $fh_board->data ), 'ip_hash' ) && false === strpos( json_encode( $fh_board->data ), hash( 'sha256', 'xReefDad42' ) ) && array( 'name', 'score' ) === array_keys( $fh_board->data['top'][0] ) );
check( 'the board is not cached', 'no-store, max-age=0' === $fh_board->headers['Cache-Control'] );
$fh_un = Store::unclaimed_slugs();
check( 'a slug no event claims is listed (xmas-2025), the claimed ones are not', array( 'xmas-2025' ) === array_column( $fh_un, 'event' ) && 1 === (int) $fh_un[0]['players'] && 1 === (int) $fh_un[0]['rounds'], json_encode( $fh_un ) );
check( 'an unknown event: 404', 404 === fh_status( Api::board( fh_req( 'nope' ) ) ) && 404 === fh_status( Api::start( fh_req( 'nope' ) ) ) );
check( 'the board of a drawing: 404 (a game route)', 404 === fh_status( Api::board( fh_req( 'finale' ) ) ) );

echo "2. A round: token once, minimum time, maximum score\n";
$tok = fh_start();
check( 'start gives a token', is_string( $tok ) && 32 === strlen( $tok ) );
$r = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 500 ) ) );
check( 'too quick (under 18 seconds): refused', 'fhe_fast' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) );
$r = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 500 ) ) );
check( '… and that token is used up', 'fhe_token' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) );
$tok = fh_start();
fh_age( $tok, 30 );
$r = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 10001 ) ) );
check( 'above the maximum score: refused', 'fhe_score' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) );
$tok = fh_start();
fh_age( $tok, 30 );
$r = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'G', 'score' => 50 ) ) );
check( 'a one-letter name: refused', 'fhe_name' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) );
$tok = fh_start();
fh_age( $tok, 30 );
$r = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 'lots' ) ) );
check( 'a score that is not a number: refused', 'fhe_score' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) );
$tok = fh_start( 'frenzy' );
fh_age( $tok, 30 );
$GLOBALS['fh_transients'][ 'fhe_tok_' . $tok ]['e'] = 'other';
$r = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 50 ) ) );
check( 'a token from another event: refused', 'fhe_token' === ( is_wp_error( $r ) ? $r->get_error_code() : '' ) );
$tok = fh_start();
fh_age( $tok, 30 );
$r = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => '  Goby<b>Gal</b> ', 'score' => 1000 ) ) );
check( 'a good round is saved, under the event\'s own slug', 200 === fh_status( $r ) && true === $r->data['saved'] && 1000 === $r->data['best'] && 1 === $r->data['rank'] && 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE event = 'frenzy' AND name = 'GobyGal' AND score = 1000" ) );
check( '… its IP stored only as a hash', 64 === strlen( (string) $wpdb->get_var( "SELECT ip_hash FROM wp_fhe_scores WHERE score = 1000" ) ) && false === strpos( (string) $wpdb->get_var( "SELECT ip_hash FROM wp_fhe_scores WHERE score = 1000" ), '203.0.113.7' ) );
$r2 = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 1000 ) ) );
check( 'the same token again: refused', 'fhe_token' === ( is_wp_error( $r2 ) ? $r2->get_error_code() : '' ) );

echo "3. A token claimed once even when two posts race\n";
$tok = fh_start();
fh_age( $tok, 30 );
// The second post read the token before the first one used it up: it must still lose.
$fh_info = $GLOBALS['fh_transients'][ 'fhe_tok_' . $tok ];
check( 'the claim is the delete itself (only one delete can succeed)', true === Api::claim_token( $tok, 'frenzy' ) && false === Api::claim_token( $tok, 'frenzy' ) );

echo "4. Closed scores\n";
Store::set_open( 'frenzy', false );
check( 'closing writes the old option fhe_closed', array( 'frenzy' => 1 ) === get_option( 'fhe_closed' ) );
check( 'start refused while closed (403)', 403 === fh_status( Api::start( fh_req( 'frenzy' ) ) ) );
$GLOBALS['fh_transients']['fhe_tok_abc'] = array( 'e' => 'frenzy', 't' => microtime( true ) - 60 );
check( 'submit refused while closed (403)', 403 === fh_status( Api::submit( fh_req( 'frenzy', array( 'token' => 'abc', 'name' => 'GobyGal', 'score' => 5 ) ) ) ) );
check( 'the board says closed', false === Api::board( fh_req( 'frenzy' ) )->data['open'] );
Store::set_open( 'frenzy', true );
check( 'reopened', array() === get_option( 'fhe_closed' ) && 200 === fh_status( Api::board( fh_req( 'frenzy' ) ) ) );

echo "5. Per-visitor limits\n";
$GLOBALS['fh_transients'] = array();
$fh_ok = 0;
for ( $i = 0; $i < 120; $i++ ) {
	$fh_ok += is_string( fh_start() ) ? 1 : 0;
}
$r = Api::start( fh_req( 'frenzy' ) );
check( '120 rounds an hour, the 121st refused (429)', 120 === $fh_ok && 429 === fh_status( $r ) );
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
check( '… another visitor is not', is_string( fh_start() ) );
$fh_saved = 0;
for ( $i = 0; $i < 61; $i++ ) {
	$GLOBALS['fh_transients'][ 'fhe_tok_t' . $i ] = array( 'e' => 'frenzy', 't' => microtime( true ) - 60 );
	$r = Api::submit( fh_req( 'frenzy', array( 'token' => 't' . $i, 'name' => 'Spammy', 'score' => $i ) ) );
	$fh_saved += 200 === fh_status( $r ) ? 1 : 0;
}
check( '60 scores an hour, the 61st refused (429)', 60 === $fh_saved && 429 === fh_status( $r ) );

echo "6. Remove and Start over cover the older slug too\n";
Store::delete_name( 'frenzy', 'ReefDad42' );
check( 'Remove takes a player\'s rounds under both slugs', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE name = 'ReefDad42'" ) );
check( '… and nobody else\'s', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE name = 'OldTimer'" ) );

fh_finish();
