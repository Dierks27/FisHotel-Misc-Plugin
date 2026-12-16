<?php
/**
 * The game's REST routes keep every guard of the old plugin — a one-time
 * token per round (also against a score posted twice at once), the
 * minimum round time, the maximum score, closed scores — and read the
 * scores of an older slug (frenzy also reads fishmas). Slugs in the table
 * that no event claims are listed.
 *
 * The rounds limit (0.46.36.1): 60 rounds an hour per internet connection,
 * counted when a round starts, per clock hour; the start says how many are
 * left and the minutes to wait; every round given a token is saved. The
 * address is REMOTE_ADDR, or behind the host's own proxy the right-most
 * public X-Forwarded-For entry. The owner's line on the game's panel counts
 * the rounds and connections of the last hour and 24 hours, never a hash.
 *
 * Run from the plugin root:  php includes/sections/events/tests/scores-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php'; // The game's panel (section 10).
Events_Test_Boot::go();

use FisHotel\Misc\Sections\Events\Api;
use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Core\Clock;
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

echo "5. 60 rounds an hour per internet connection, counted when a round starts\n";
// The owner's number (0.46.36.1): 60 an hour per address. 0.46.36 counted 120 starts and 60 saves in a
// rolling hour, the saves at the END of a round, so the 61st finished round was thrown away.
$GLOBALS['fh_transients'] = array();
$_SERVER['REMOTE_ADDR']   = '203.0.113.7';
unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
check( 'the number is one constant: 60', defined( Api::class . '::ROUNDS_PER_HOUR' ) && 60 === constant( Api::class . '::ROUNDS_PER_HOUR' ) );
/** Hold the section's clock at a UTC time. */
function fh_at( $when ) {
	Clock::freeze( new DateTimeImmutable( $when, new DateTimeZone( 'UTC' ) ) );
}
/** Start a round: [ status, data or error ]. */
function fh_start_full( $slug = 'frenzy' ) {
	$r = Api::start( fh_req( $slug ) );
	return array( fh_status( $r ), is_wp_error( $r ) ? $r : $r->data );
}
// Starts 1-20 at 20:00:00 (60 minutes to the hour mark), 21-40 at 20:37:10 (22 min 50 s: 23),
// 41-59 at 20:59:01 (59 s: 1), the 60th at 20:59:59 (1 s: 1).
$fh_tok20 = array();
$fh_left  = array();
$fh_wait  = array();
$fh_keys  = true;
for ( $i = 1; $i <= 60; $i++ ) {
	fh_at( $i <= 20 ? '2026-12-16 20:00:00' : ( $i <= 40 ? '2026-12-16 20:37:10' : ( $i <= 59 ? '2026-12-16 20:59:01' : '2026-12-16 20:59:59' ) ) );
	$r = fh_start_full();
	if ( 200 !== $r[0] ) {
		break;
	}
	$fh_tok20[] = $r[1]['token'];
	$fh_left[]  = $r[1]['left'] ?? null;
	$fh_wait[]  = $r[1]['wait'] ?? null;
	$fh_keys    = $fh_keys && array( 'token', 'left', 'wait' ) === array_keys( $r[1] );
}
check( 'starts 1 to 60 of one address in one hour all pass', 60 === count( $fh_tok20 ) && 60 === count( array_unique( $fh_tok20 ) ), count( $fh_tok20 ) . ' passed' );
check( '… each answers the token, "left" and "wait" (whole numbers)', $fh_keys && $fh_left === array_map( 'intval', $fh_left ) && $fh_wait === array_map( 'intval', $fh_wait ) );
check( '… "left" counts 59, 58 … 1, 0', range( 59, 0 ) === $fh_left, json_encode( $fh_left ) );
check( '… "wait" is the whole minutes to the hour mark: 60 at hh:00:00, 23 at hh:37:10, 1 at hh:59:01 and hh:59:59', array_merge( array_fill( 0, 20, 60 ), array_fill( 0, 20, 23 ), array_fill( 0, 19, 1 ), array( 1 ) ) === $fh_wait, json_encode( $fh_wait ) );
$fh_before = $GLOBALS['fh_transients'];
$r         = Api::start( fh_req( 'frenzy' ) );
check( 'the 61st start is refused: 429 fhe_slow', 429 === fh_status( $r ) && is_wp_error( $r ) && 'fhe_slow' === $r->get_error_code() );
check( '… with the number and the minutes ("in 1 minute")', is_wp_error( $r ) && '60 rounds have been played from your internet connection this hour. Scores save again in 1 minute.' === $r->get_error_message(), is_wp_error( $r ) ? $r->get_error_message() : '' );
check( '… a refused start writes no token and does not raise the count', $fh_before === $GLOBALS['fh_transients'] && 429 === fh_status( Api::start( fh_req( 'frenzy' ) ) ) && $fh_before === $GLOBALS['fh_transients'] );
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
$r = fh_start_full();
check( 'a second address in the same hour is not affected: left 59', 200 === $r[0] && 59 === ( $r[1]['left'] ?? null ) && 1 === ( $r[1]['wait'] ?? null ) );
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

// The next clock hour: the same address starts again from 59.
fh_at( '2026-12-16 21:05:00' );
$fh_tok21 = array();
$fh_left  = array();
for ( $i = 1; $i <= 60; $i++ ) {
	$r = fh_start_full();
	if ( 200 !== $r[0] ) {
		break;
	}
	$fh_tok21[] = $r[1]['token'];
	$fh_left[]  = $r[1]['left'] ?? null;
	$fh_wait    = $r[1]['wait'] ?? null;
}
check( 'the next hour: the same address starts again, left 59 … 0, wait 55 at 21:05:00', 60 === count( $fh_tok21 ) && range( 59, 0 ) === $fh_left && 55 === $fh_wait, json_encode( $fh_left ) );
$r = Api::start( fh_req( 'frenzy' ) );
check( '… its 61st refused with "in 55 minutes"', 429 === fh_status( $r ) && '60 rounds have been played from your internet connection this hour. Scores save again in 55 minutes.' === $r->get_error_message(), is_wp_error( $r ) ? $r->get_error_message() : '' );
$_SERVER['REMOTE_ADDR'] = '198.51.100.9';
$r = fh_start_full();
check( '… the second address, in its own new hour: left 59', 200 === $r[0] && 59 === ( $r[1]['left'] ?? null ) );
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

// Every token given is saved: the 60 of hour 20 after the hour mark and after 60 more were started
// in hour 21 (0.46.36 refused the 61st save in a rolling hour), then the 60 of hour 21.
$fh_saved = 0;
$fh_last  = null;
foreach ( $fh_tok20 as $i => $tok ) {
	fh_age( $tok, 30 );
	$fh_last   = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'TangFan', 'score' => 100 + $i ) ) );
	$fh_saved += 200 === fh_status( $fh_last ) ? 1 : 0;
}
check( 'all 60 rounds of hour 20 are saved, submitted in hour 21', 60 === $fh_saved, $fh_saved . ' saved' );
check( '… the 60th answers saved, best 159, rank 4 (behind GobyGal 1000, TangTamer 950, ReefDad42 900)', 200 === fh_status( $fh_last ) && true === $fh_last->data['saved'] && 159 === $fh_last->data['best'] && 4 === $fh_last->data['rank'], json_encode( is_wp_error( $fh_last ) ? $fh_last->get_error_message() : array( $fh_last->data['best'], $fh_last->data['rank'] ) ) );
foreach ( $fh_tok21 as $i => $tok ) {
	fh_age( $tok, 30 );
	$fh_last   = Api::submit( fh_req( 'frenzy', array( 'token' => $tok, 'name' => 'TangFan', 'score' => 200 + $i ) ) );
	$fh_saved += 200 === fh_status( $fh_last ) ? 1 : 0;
}
check( '… and the 60 of hour 21: 120 rounds of one address saved', 120 === $fh_saved && 120 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE name = 'TangFan'" ), $fh_saved . ' saved' );
check( '… best 259, rank 4; the board has 4 players with TangFan 4th', 259 === $fh_last->data['best'] && 4 === $fh_last->data['rank'] && 4 === $fh_last->data['board']['players'] && array( 'name' => 'TangFan', 'score' => 259 ) === $fh_last->data['board']['top'][3], json_encode( $fh_last->data['board'] ) );
fh_at( '2026-12-16 22:00:00' );
$r = fh_start_full();
check( 'hour 22 at 22:00:00: left 59, wait 60', 200 === $r[0] && 59 === ( $r[1]['left'] ?? null ) && 60 === ( $r[1]['wait'] ?? null ) );
Clock::freeze( null );

echo "6. Remove and Start over cover the older slug too\n";
Store::delete_name( 'frenzy', 'ReefDad42' );
check( 'Remove takes a player\'s rounds under both slugs', 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE name = 'ReefDad42'" ) );
check( '… and nobody else\'s', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE name = 'OldTimer'" ) );

echo "7. Submit's refusals, each with its code and words (no per-address count)\n";
$GLOBALS['fh_transients'] = array();
/** A token as start gives it, $secs old. */
function fh_tok( $secs = 30, $slug = 'frenzy' ) {
	$tok = fh_start( $slug );
	fh_age( $tok, $secs );
	return $tok;
}
/** [ code, message, status ] of a submit. */
function fh_sub( array $p, $slug = 'frenzy' ) {
	$r = Api::submit( fh_req( $slug, $p ) );
	return is_wp_error( $r ) ? array( $r->get_error_code(), $r->get_error_message(), fh_status( $r ) ) : array( '', '', fh_status( $r ) );
}
check( 'unknown event: 404 fhe_unknown "Unknown event."', array( 'fhe_unknown', 'Unknown event.', 404 ) === fh_sub( array( 'token' => 'abc', 'name' => 'GobyGal', 'score' => 5 ), 'nope' ) );
Store::set_open( 'frenzy', false );
$GLOBALS['fh_transients']['fhe_tok_closedtok'] = array( 'e' => 'frenzy', 't' => microtime( true ) - 60 );
check( 'closed: 403 fhe_closed "Scores are closed for this event." (the token is kept)', array( 'fhe_closed', 'Scores are closed for this event.', 403 ) === fh_sub( array( 'token' => 'closedtok', 'name' => 'GobyGal', 'score' => 5 ) ) && isset( $GLOBALS['fh_transients']['fhe_tok_closedtok'] ) );
Store::set_open( 'frenzy', true );
$fh_expired = array( 'fhe_token', 'This round expired. Play again to post a score.', 400 );
check( 'no token: fhe_token', $fh_expired === fh_sub( array( 'name' => 'GobyGal', 'score' => 5 ) ) );
check( 'a token never given: fhe_token', $fh_expired === fh_sub( array( 'token' => 'NeverGiven123', 'name' => 'GobyGal', 'score' => 5 ) ) );
$tok = fh_tok();
check( 'a used token: fhe_token', array( '', '', 200 ) === fh_sub( array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 5 ) ) && $fh_expired === fh_sub( array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 5 ) ) );
$tok = fh_tok();
$GLOBALS['fh_transients'][ 'fhe_tok_' . $tok ]['e'] = 'other';
check( 'a token of another event: fhe_token', $fh_expired === fh_sub( array( 'token' => $tok, 'name' => 'GobyGal', 'score' => 5 ) ) );
check( 'shorter than min_secs (17 s of 18): fhe_fast', array( 'fhe_fast', 'That round finished too quickly to count.', 400 ) === fh_sub( array( 'token' => fh_tok( 17 ), 'name' => 'GobyGal', 'score' => 5 ) ) );
check( 'a name under 2 characters: fhe_name', array( 'fhe_name', 'Please enter your screen name.', 400 ) === fh_sub( array( 'token' => fh_tok(), 'name' => 'G', 'score' => 5 ) ) );
check( 'a score that is not a number: fhe_score "Invalid score."', array( 'fhe_score', 'Invalid score.', 400 ) === fh_sub( array( 'token' => fh_tok(), 'name' => 'GobyGal', 'score' => 'lots' ) ) );
check( 'below 0: fhe_score "That score is not possible."', array( 'fhe_score', 'That score is not possible.', 400 ) === fh_sub( array( 'token' => fh_tok(), 'name' => 'GobyGal', 'score' => -1 ) ) );
check( 'above max_score (10001): fhe_score "That score is not possible."', array( 'fhe_score', 'That score is not possible.', 400 ) === fh_sub( array( 'token' => fh_tok(), 'name' => 'GobyGal', 'score' => 10001 ) ) );
check( 'max_score itself (10000) is saved', array( '', '', 200 ) === fh_sub( array( 'token' => fh_tok(), 'name' => 'ReefDad42', 'score' => 10000 ) ) );
$tok    = fh_tok();
$fh_was = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_fhe_scores' );
$fh_a   = fh_sub( array( 'token' => $tok, 'name' => 'TangFan', 'score' => 77 ) );
$fh_b   = fh_sub( array( 'token' => $tok, 'name' => 'TangFan', 'score' => 77 ) );
check( 'two posts of the same token save one row', array( '', '', 200 ) === $fh_a && $fh_expired === $fh_b && $fh_was + 1 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM wp_fhe_scores' ) );
$fh_noc = true;
foreach ( array_keys( $GLOBALS['fh_transients'] ) as $k ) {
	$fh_noc = $fh_noc && false === strpos( $k, 'submit' );
}
check( 'submit keeps no counter of its own', $fh_noc, implode( ', ', array_keys( $GLOBALS['fh_transients'] ) ) );

echo "8. The visitor's address: REMOTE_ADDR, or X-Forwarded-For behind the host's own proxy\n";
/** client_address() for a REMOTE_ADDR and an X-Forwarded-For (null = no header). */
function fh_addr( $remote, $xff = null ) {
	$s = array( 'REMOTE_ADDR' => $remote );
	if ( null !== $xff ) {
		$s['HTTP_X_FORWARDED_FOR'] = $xff;
	}
	return method_exists( Api::class, 'client_address' ) ? Api::client_address( $s ) : 'no client_address()';
}
foreach ( array( '203.0.113.7', '198.51.100.20', '172.15.255.1', '172.32.0.1', '2001:db8::5' ) as $fh_pub ) {
	check( "a public REMOTE_ADDR ($fh_pub) reads no header", $fh_pub === fh_addr( $fh_pub, '198.51.100.1' ) && $fh_pub === fh_addr( $fh_pub ) );
}
foreach ( array( '10.0.0.5', '172.16.0.1', '172.31.255.254', '192.168.1.10', '127.0.0.1', '127.8.9.10', '::1', '169.254.10.1', 'fe80::1', '0.0.0.0', '100.64.0.1', '240.0.0.1', 'fc00::1', 'fd12:3456::1', '::ffff:10.0.0.1', '::' ) as $fh_priv ) {
	check( "behind a proxy ($fh_priv): the forwarded address", '198.51.100.1' === fh_addr( $fh_priv, '198.51.100.1' ), fh_addr( $fh_priv, '198.51.100.1' ) );
}
check( 'the right-most public entry: "192.0.2.1, 198.51.100.2" → 198.51.100.2', '198.51.100.2' === fh_addr( '127.0.0.1', '192.0.2.1, 198.51.100.2' ) );
check( 'private entries on the right are skipped: "198.51.100.1, 10.0.0.2, 192.168.0.9"', '198.51.100.1' === fh_addr( '127.0.0.1', '198.51.100.1, 10.0.0.2, 192.168.0.9' ) );
check( 'spaces, empty and rubbish entries are skipped', '203.0.113.9' === fh_addr( '10.1.2.3', " \t203.0.113.9 ,  , , rubbish, 999.1.1.1, unknown, 203.0.113.9:4711, <b>" ) );
check( 'no header: REMOTE_ADDR', '127.0.0.1' === fh_addr( '127.0.0.1' ) );
check( 'an empty header: REMOTE_ADDR', '127.0.0.1' === fh_addr( '127.0.0.1', '' ) && '127.0.0.1' === fh_addr( '127.0.0.1', ' , ' ) );
check( 'only private entries: REMOTE_ADDR', '127.0.0.1' === fh_addr( '127.0.0.1', '10.0.0.1, 192.168.0.2, ::1, fe80::2' ) );
check( 'IPv6 forwarded, written the short way', '2001:db8::1' === fh_addr( '::1', '2001:DB8:0:0::1' ) && '2001:db8::1' === fh_addr( '10.0.0.1', '2001:db8::1, fe80::1' ) );
check( 'not-ASCII rubbish is skipped', '198.51.100.3' === fh_addr( '127.0.0.1', "198.51.100.3, \xC3\xA9\xC3\xA9, \xFF\xFE" ) );
$fh_t0 = microtime( true );
$fh_a  = fh_addr( '127.0.0.1', str_repeat( '10.0.0.1, ', 10000 ) . '198.51.100.7' );
$fh_b  = fh_addr( '127.0.0.1', '198.51.100.8, ' . str_repeat( 'rubbish, ', 10000 ) );
$fh_c  = fh_addr( '127.0.0.1', str_repeat( 'x', 100000 ) );
$fh_t1 = microtime( true ) - $fh_t0;
check( 'a header of 10,000 entries: the right-most still read, the far left cut off, quickly', '198.51.100.7' === $fh_a && '127.0.0.1' === $fh_b && '127.0.0.1' === $fh_c && $fh_t1 < 0.5, $fh_a . ' / ' . $fh_b . ' / ' . $fh_c . ' / ' . round( $fh_t1, 3 ) . ' s' );
// The header is cut to its last Api::FORWARDED_MAX_BYTES bytes; the piece the cut lands in is dropped,
// so the end of 198.51.100.25 ("8.51.100.25", a valid address) is never read.
$fh_max = defined( Api::class . '::FORWARDED_MAX_BYTES' ) ? (int) constant( Api::class . '::FORWARDED_MAX_BYTES' ) : 0;
$fh_cut = '198.51.100.25, ' . str_repeat( 'x', max( 0, $fh_max - 13 ) );
check( 'a long header cut in the middle of an address never reads the rest of it', '127.0.0.1' === fh_addr( '127.0.0.1', $fh_cut ) && '8.51.100.25, ' === substr( $fh_cut, -max( 1, $fh_max ), 13 ), fh_addr( '127.0.0.1', $fh_cut ) );
check( 'missing keys: an empty address (as 0.46.36)', '' === fh_addr( null ) && '' === fh_addr( null, '198.51.100.1' ) && ( ! method_exists( Api::class, 'client_address' ) || '' === Api::client_address( array() ) ) );
check( 'values that are not text', '' === fh_addr( array( '10.0.0.1' ), '198.51.100.1' ) && '' === fh_addr( null, '198.51.100.1' ) && '127.0.0.1' === fh_addr( '127.0.0.1', array( '198.51.100.1' ) ) && '127.0.0.1' === fh_addr( '127.0.0.1', 198 ) && '198.51.100.4' === fh_addr( '10.0.0.1', '198.51.100.4' ) );

echo "9. The stored hash\n";
$_SERVER['REMOTE_ADDR']          = '203.0.113.7';
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';
check( 'a public REMOTE_ADDR: the same hash as 0.46.36 (the header is not read)', hash_hmac( 'sha256', '203.0.113.7', wp_salt( 'auth' ) ) === Api::ip_hash() );
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
$fh_h1                  = Api::ip_hash();
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.2';
$fh_h2                           = Api::ip_hash();
check( 'two forwarded addresses behind one loopback REMOTE_ADDR: two hashes', $fh_h1 !== $fh_h2 && hash_hmac( 'sha256', '198.51.100.1', wp_salt( 'auth' ) ) === $fh_h1 && 64 === strlen( $fh_h2 ) );
unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
check( 'no header behind the proxy: the hash of REMOTE_ADDR, as 0.46.36', hash_hmac( 'sha256', '127.0.0.1', wp_salt( 'auth' ) ) === Api::ip_hash() );
// Behind the proxy, two forwarded visitors count apart; with no header they share one count.
$GLOBALS['fh_transients'] = array();
fh_at( '2026-12-16 21:00:00' );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.1';
for ( $i = 0; $i < 60; $i++ ) {
	fh_start();
}
check( 'behind the proxy: the first forwarded visitor used 60', 429 === fh_status( Api::start( fh_req( 'frenzy' ) ) ) );
$_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.2';
$r = fh_start_full();
check( '… the second still has 59 after this one', 200 === $r[0] && 59 === ( $r[1]['left'] ?? null ) );
unset( $_SERVER['HTTP_X_FORWARDED_FOR'] );
$r = fh_start_full();
check( '… no header: the proxy\'s own count, also 59', 200 === $r[0] && 59 === ( $r[1]['left'] ?? null ) );
Clock::freeze( null );
$_SERVER['REMOTE_ADDR'] = '203.0.113.7';

echo "10. The owner's line on the game's panel\n";
$wpdb->query( 'DELETE FROM wp_fhe_scores' );
$GLOBALS['fh_caps'] = array( 'manage_options' );
/** The Games tab as the owner sees it. */
function fh_games_tab() {
	$_GET = array( 'tab' => 'games' );
	ob_start();
	\FisHotel\Misc\Sections\Events\Admin::render_page();
	return (string) ob_get_clean();
}
/** The line on frenzy's panel ('' when there is none). */
function fh_rounds_line( $html ) {
	$card = strstr( $html, '<div class="card fhe-card" id="fhe-frenzy">' );
	return $card && preg_match( '#<p class="description fhe-rounds">([^<]*)</p>#', $card, $m ) ? $m[1] : '';
}
fh_at( '2026-12-16 21:00:00' );
$fh_html = fh_games_tab();
check( 'no rounds: "Rounds saved in the last hour: 0."', 'Rounds saved in the last hour: 0.' === fh_rounds_line( $fh_html ), fh_rounds_line( $fh_html ) );
$fh_card = (string) strstr( $fh_html, '<div class="card fhe-card" id="fhe-frenzy">' );
check( '… under the Status line, above the Standings', strpos( $fh_card, 'Status:' ) < strpos( $fh_card, 'fhe-rounds' ) && strpos( $fh_card, 'fhe-rounds' ) < strpos( $fh_card, 'Standings' ) );
$fh_row = function ( $slug, $when, $who ) use ( $wpdb ) {
	$wpdb->insert( 'wp_fhe_scores', array( 'event' => $slug, 'name' => 'TangFan', 'score' => 10, 'ip_hash' => hash( 'sha256', $who ), 'created' => $when ) );
};
$fh_row( 'frenzy', '2026-12-16 20:30:00', 'h1' );
$fh_html = fh_games_tab();
check( 'one round from one connection', 'Rounds saved in the last hour: 1, from 1 internet connection. In the last 24 hours: 1, from 1.' === fh_rounds_line( $fh_html ), fh_rounds_line( $fh_html ) );
$fh_row( 'frenzy', '2026-12-16 20:45:00', 'h2' );
$fh_row( 'fishmas', '2026-12-16 20:50:00', 'h3' );      // The older slug counts.
$fh_row( 'frenzy', '2026-12-16 20:00:00', 'h1' );       // Exactly an hour ago: in.
$fh_row( 'frenzy', '2026-12-16 19:59:59', 'h4' );       // Out of the hour, in the day.
$fh_row( 'fishmas', '2026-12-15 21:00:00', 'h5' );      // Exactly 24 hours ago: in.
$fh_row( 'frenzy', '2026-12-15 20:59:59', 'h6' );       // Out of the day.
$fh_row( 'xmas-2025', '2026-12-16 20:40:00', 'h7' );    // Another slug: never.
$wpdb->queries = array();
$fh_c          = method_exists( Store::class, 'recent_rounds' ) ? Store::recent_rounds( 'frenzy', Clock::now() ) : array();
check( 'one query', 1 === count( $wpdb->queries ), json_encode( $wpdb->queries ) );
$fh_html = fh_games_tab();
check( 'many: 4 rounds from 3 in the hour, 6 from 5 in 24 hours', 'Rounds saved in the last hour: 4, from 3 internet connections. In the last 24 hours: 6, from 5.' === fh_rounds_line( $fh_html ), fh_rounds_line( $fh_html ) );
fh_at( '2026-12-16 23:00:00' );
$fh_html = fh_games_tab();
check( 'none in the hour, some in the day', 'Rounds saved in the last hour: 0. In the last 24 hours: 5, from 4.' === fh_rounds_line( $fh_html ), fh_rounds_line( $fh_html ) );
$fh_hashes = $wpdb->get_col( 'SELECT ip_hash FROM wp_fhe_scores' );
$fh_clean  = 8 === count( $fh_hashes );
foreach ( $fh_hashes as $h ) {
	$fh_clean = $fh_clean && false === strpos( $fh_html, $h ) && false === strpos( $fh_html, substr( $h, 0, 16 ) );
}
check( 'the screen never shows a stored hash', $fh_clean );
check( 'the counts carry no hash either', array( 'hour', 'hour_from', 'day', 'day_from' ) === array_keys( $fh_c ) && array( 4, 3, 6, 5 ) === array_values( $fh_c ), json_encode( $fh_c ) );
Clock::freeze( null );

fh_finish();
