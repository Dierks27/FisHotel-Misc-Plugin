<?php
/**
 * Kind "Top score in a game": the live game is never closed by mistake.
 *
 *   1. no silent default: switching a contest to this kind picks no game;
 *      saving with no game chosen is refused in plain words
 *   2. a contest saved after its closing time never closes the game by
 *      itself (the owner's Save on the Events tab, past dates as an event
 *      entered mid-run); the owner can still close it with the button
 *   3. a contest of an event that is not public never closes the game
 *   4. two contests on one game: the second one's days take scores again
 *      after the first closed the game; a Close by hand is respected
 *      (also when the later contest's Start fresh cleared the game's record)
 *   5. Start fresh only before the first round inside the contest's time
 *   6. forum text: a name cannot carry forum code
 *
 * Run from the plugin root:  php includes/sections/events/kinds/game/tests/guard-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;
use FisHotel\Misc\Sections\Events\Store;

fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
global $wpdb;
$wpdb->create_scores_table();
Registry::reset();
do_action( 'init' );
Registry::boot_kinds();

/** Add slashes as WordPress does to $_POST. */
function fh_gg_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_gg_slash', $v ) : addslashes( (string) $v );
}
/** A press of one of the owner's buttons. */
function fh_gg_press( array $fields ) {
	$_POST    = fh_gg_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		unset( $e );
	}
	$msg = isset( $GLOBALS['fh_transients']['fhe_msg_1'] ) ? $GLOBALS['fh_transients']['fhe_msg_1'] : null;
	return array(
		'text' => is_array( $msg ) ? (string) $msg['text'] : '',
		'ok'   => is_array( $msg ) && 'success' === $msg['type'],
	);
}
/** A shop time now. */
function fh_gg_at( $t ) {
	Clock::freeze( new DateTimeImmutable( $t, new DateTimeZone( 'America/Chicago' ) ) );
	$GLOBALS['fh_now'] = $t . ':00';
	foreach ( Registry::kinds() as $k ) {
		if ( method_exists( $k, 'forget_request' ) ) {
			$k->forget_request();
		}
	}
}
/** A round, UTC. */
function fh_gg_score( $name, $score, $utc, $slug = 'frenzy' ) {
	$GLOBALS['wpdb']->insert( 'wp_fhe_scores', array( 'event' => $slug, 'name' => $name, 'score' => $score, 'ip_hash' => md5( $name ), 'created' => $utc ) );
}
/** A Ctx on the owner's screen. */
function fh_gg_ctx() {
	return new Ctx( Clock::now(), 'Shop Owner', function ( $a, $b ) { return 0; }, 'screen' );
}
/** The do names offered. */
function fh_gg_dos( $cid ) {
	$k = Registry::kinds()['game'];
	return array_map(
		function ( $a ) {
			return $a['do'];
		},
		$k->actions( Contest_Store::contest( $cid ), Contest_Store::state( $cid, Clock::now() ), fh_gg_ctx() )
	);
}

/** An event of its own (public unless said). */
function fh_gg_event( $short, $first, $last, $public = true ) {
	$eid = '';
	Contest_Store::change_defs(
		function ( array $defs ) use ( $short, $first, $last, $public, &$eid ) {
			$eid                    = Contest_Store::take_id( $defs, 'e' );
			$defs['events'][ $eid ] = array(
				'id'        => $eid,
				'title'     => 'Event ' . $short,
				'short'     => $short,
				'theme'     => 'fixture',
				'tagline'   => '',
				'first_day' => $first,
				'last_day'  => $last,
				'closes'    => '21:00',
				'public'    => $public,
				'contests'  => array(),
				'made_at'   => '2030-12-20T18:00:00Z',
				'ended'     => false,
			);
			return $defs;
		}
	);
	return $eid;
}
/** A contest in that event. */
function fh_gg_contest( $eid, array $over ) {
	$cid = '';
	Contest_Store::change_defs(
		function ( array $defs ) use ( $eid, $over, &$cid ) {
			$cid                      = Contest_Store::take_id( $defs, 'c' );
			$defs['contests'][ $cid ] = array_merge(
				array(
					'id'           => $cid,
					'event'        => $eid,
					'n'            => count( $defs['events'][ $eid ]['contests'] ) + 1,
					'title'        => 'Contest',
					'short'        => 'c-' . $cid,
					'kind'         => 'game',
					'style'        => 'plain',
					'prize'        => 'A test prize',
					'how_to_enter' => '',
					'announce_on'  => '',
					'replaces'     => '',
					'settings'     => array(),
				),
				$over
			);
			$defs['events'][ $eid ]['contests'][] = $cid;
			return $defs;
		}
	);
	return $cid;
}

$fh_k = Registry::kinds()['game'];
$fh_games = $fh_k::games();

echo "1. No silent default\n";
$fh_f = $fh_k->fields();
check( 'the game box starts on "Choose the game", not on a game', '' === (string) $fh_f['game']['default'] && isset( $fh_f['game']['options'][''] ) && 'Choose the game' === $fh_f['game']['options'][''], json_encode( $fh_f['game'] ) );
$fh_cl = $fh_k->clean( array(), array(), false );
check( 'switching a contest to this kind (nothing posted) picks no game and says nothing yet', '' === $fh_cl['settings']['game'] && array() === $fh_cl['errors'], json_encode( $fh_cl ) );
$fh_cl = $fh_k->clean( array( 'game' => '' ), array(), false );
check( 'a Save with no game chosen is refused in plain words', array( 'Choose the game this contest uses.' ) === $fh_cl['errors'], json_encode( $fh_cl ) );
check( 'the note for a contest with no game says to pick one', false !== strpos( $fh_k->owner_note( array( 'settings' => array() ), array( 'phase' => 'open' ) ), 'No game is chosen yet' ) );
$fh_cl = $fh_k->clean( array( 'entries' => 'x', 'how' => 'y' ), array(), false );
check( 'the fields of another kind posted on the switch pick no game either', '' === $fh_cl['settings']['game'], json_encode( $fh_cl ) );
fh_gg_at( '2031-01-13 10:00' );
$fh_e0  = fh_gg_event( 'no-game', '2031-01-01', '2031-01-12' );
$fh_c0  = fh_gg_contest( $fh_e0, array( 'from' => '2031-01-10', 'to' => '2031-01-12', 'closes_at' => '2031-01-12 21:00', 'settings' => array( 'game' => '', 'how' => '' ) ) );
check( 'closed with no game chosen: "Close the game now" is not offered (it could only be refused)', array() === fh_gg_dos( $fh_c0 ), json_encode( fh_gg_dos( $fh_c0 ) ) );

echo "2. A contest saved after its closing time never closes the game by itself\n";
fh_gg_at( '2031-01-09 10:00' ); // The event is entered mid-run: contest 5 closed last night.
$fh_eid = fh_gg_event( 'mid-run', '2031-01-01', '2031-01-12' );
$fh_c5  = fh_gg_contest( $fh_eid, array( 'kind' => 'byhand', 'short' => 'late', 'title' => 'Late one', 'from' => '2031-01-07', 'to' => '2031-01-08', 'closes_at' => '2031-01-08 21:00', 'settings' => array( 'how' => '', 'link' => '' ) ) );
fh_gg_score( 'Inside', 700, '2031-01-08 12:00:00' );
check( 'the live game takes scores before', true === Store::is_open( 'frenzy' ) );
$fh_r = fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_eid, 'contest' => $fh_c5, 'kind' => 'game', 'k' => array( 'how' => '', 'link' => '' ) ) );
check( 'the owner switches the kind to a game: saved, no game chosen', $fh_r['ok'] && 'game' === Contest_Store::contest( $fh_c5 )['kind'] && '' === (string) ( Contest_Store::contest( $fh_c5 )['settings']['game'] ?? '' ), $fh_r['text'] . ' ' . json_encode( Contest_Store::contest( $fh_c5 )['settings'] ) );
fh_gg_at( '2031-01-09 10:01' );
check( '… and the live game still takes scores (no game, nothing to close)', true === Store::is_open( 'frenzy' ) && array() === (array) get_option( 'fhe_closed', array() ) );
$fh_r = fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_eid, 'contest' => $fh_c5, 'k' => array( 'game' => '', 'how' => '' ) ) );
check( 'Save with the game box left on "Choose the game": refused', ! $fh_r['ok'] && false !== strpos( $fh_r['text'], 'Choose the game this contest uses.' ), $fh_r['text'] );
$fh_r = fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_eid, 'contest' => $fh_c5, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
check( 'the owner then picks the live game and saves (its closing time has passed)', $fh_r['ok'] && 'frenzy' === Contest_Store::contest( $fh_c5 )['settings']['game'], $fh_r['text'] );
fh_gg_at( '2031-01-09 10:02' ); // The next visitor opens the game.
check( 'the next visitor: the live game still takes scores', true === Store::is_open( 'frenzy' ) );
check( '… nothing was closed or written: no fhe_closed, no record of the game, no contest input', array() === (array) get_option( 'fhe_closed', array() ) && null === Store::record( 'frenzy' ) && null === Contest_Store::raw( Contest_Store::IN . $fh_c5 ) );
$fh_note = (string) apply_filters( 'fishotel_events_game_note', '', 'frenzy' );
check( 'the Games tab says it will not close the game by itself, and what to press', false !== strpos( $fh_note, 'does not close this game by itself' ) && false !== strpos( $fh_note, 'Close the game now' ), $fh_note );
check( 'the note for the contest screen says the same', false !== strpos( $fh_k->owner_note( Contest_Store::contest( $fh_c5 ), Contest_Store::state( $fh_c5, Clock::now() ) ), 'does not close the game by itself' ) );
check( 'the contest still offers "Close the game now" (the owner\'s own choice)', in_array( 'close_now', fh_gg_dos( $fh_c5 ), true ), json_encode( fh_gg_dos( $fh_c5 ) ) );
$fh_r = Contest_Store::run_act( $fh_c5, 'close_now', array(), fh_gg_ctx() );
check( 'pressing it closes the game and keeps the contest\'s standings', '' === $fh_r['error'] && false === Store::is_open( 'frenzy' ) && 'Inside' === ( Contest_Store::read( Contest_Store::IN . $fh_c5 )['standings'][0]['name'] ?? '' ), json_encode( $fh_r ) );
Store::reopen_game( 'frenzy' );

echo "3. A contest of an event that is not public never closes the game\n";
fh_gg_at( '2031-02-01 10:00' );
$fh_heid = fh_gg_event( 'hidden-ev', '2031-02-01', '2031-02-05', false );
$fh_hid  = fh_gg_contest( $fh_heid, array( 'short' => 'hidden', 'title' => 'Hidden', 'from' => '2031-02-01', 'to' => '2031-02-02', 'closes_at' => '2031-02-02 21:00' ) );
$fh_r = fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_heid, 'contest' => $fh_hid, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
check( 'saved before its closing time, on the live game', $fh_r['ok'], $fh_r['text'] );
fh_gg_at( '2031-02-02 21:30' );
check( 'past its closing time, its event not public: the live game still takes scores', true === Store::is_open( 'frenzy' ) && null === Contest_Store::raw( Contest_Store::IN . $fh_hid ) );
$fh_note = (string) apply_filters( 'fishotel_events_game_note', '', 'frenzy' );
check( 'the Games tab says why', false !== strpos( $fh_note, 'not on the Giveaways page' ), $fh_note );
check( '… and so does the note for the contest screen', false !== strpos( $fh_k->owner_note( Contest_Store::contest( $fh_hid ), Contest_Store::state( $fh_hid, Clock::now() ) ), 'not on the Giveaways page' ) );
// Done with it: a later contest of the same game should not be held by it.
Contest_Store::change_defs(
	function ( array $defs ) use ( $fh_hid ) {
		$defs['contests'][ $fh_hid ]['settings']['game'] = '';
		return $defs;
	}
);

echo "4. Two contests on one game\n";
fh_gg_at( '2031-03-01 10:00' );
$fh_teid = fh_gg_event( 'two-ev', '2031-03-01', '2031-03-20' );
$fh_ca   = fh_gg_contest( $fh_teid, array( 'short' => 'first-run', 'title' => 'First run', 'from' => '2031-03-07', 'to' => '2031-03-09', 'closes_at' => '2031-03-09 21:00' ) );
$fh_cb   = fh_gg_contest( $fh_teid, array( 'short' => 'second-run', 'title' => 'Second run', 'from' => '2031-03-10', 'to' => '2031-03-12', 'closes_at' => '2031-03-12 21:00' ) );
foreach ( array( $fh_ca, $fh_cb ) as $fh_c ) {
	$fh_r = fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_teid, 'contest' => $fh_c, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
	check( 'contest saved on the live game, before it opens', $fh_r['ok'], $fh_r['text'] );
}
fh_gg_score( 'ArunA', 500, '2031-03-08 15:00:00' );
fh_gg_at( '2031-03-09 21:05' );
check( '9:05 PM on the first one\'s last day: the game closed by itself', false === Store::is_open( 'frenzy' ) && '' !== (string) ( Contest_Store::read( Contest_Store::IN . $fh_ca )['auto_closed_at'] ?? '' ) );
fh_gg_at( '2031-03-09 22:00' );
check( 'the evening between them: the second contest\'s screen says the game takes scores again by itself from its first day', false !== strpos( $fh_k->owner_note( Contest_Store::contest( $fh_cb ), Contest_Store::state( $fh_cb, Clock::now() ) ), 'takes scores again by itself for this contest from 03-10-31' ), $fh_k->owner_note( Contest_Store::contest( $fh_cb ), Contest_Store::state( $fh_cb, Clock::now() ) ) );
fh_gg_at( '2031-03-10 12:00' );
check( 'noon on the second one\'s first day: the game takes scores again', true === Store::is_open( 'frenzy' ) );
check( '… nothing written for the second contest by that', null === Contest_Store::raw( Contest_Store::IN . $fh_cb ) );
$fh_note = (string) apply_filters( 'fishotel_events_game_note', '', 'frenzy' );
check( 'the Games tab says the game takes scores again for the second contest', false !== strpos( $fh_note, 'Second run' ) && false !== strpos( $fh_note, 'takes scores again' ), $fh_note );
fh_gg_score( 'BrunB', 900, '2031-03-11 15:00:00' );
fh_gg_at( '2031-03-12 21:01' );
check( '9:01 PM on the second one\'s last day: closed by itself, its own standings kept', false === Store::is_open( 'frenzy' ) && array( 'BrunB' ) === array_column( (array) ( Contest_Store::read( Contest_Store::IN . $fh_cb )['standings'] ?? array() ), 'name' ) );
fh_gg_at( '2031-03-13 09:00' );
check( 'the morning after: still closed (no contest is open on it)', false === Store::is_open( 'frenzy' ) );
// A Close by hand while a later contest is open is respected.
Store::reopen_game( 'frenzy' );
$fh_cc = fh_gg_contest( $fh_teid, array( 'short' => 'third-run', 'title' => 'Third run', 'from' => '2031-03-14', 'to' => '2031-03-16', 'closes_at' => '2031-03-16 21:00' ) );
$fh_r = fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_teid, 'contest' => $fh_cc, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
fh_gg_at( '2031-03-14 10:00' );
check( 'a third contest open, the game open', $fh_r['ok'] && true === Store::is_open( 'frenzy' ) );
Store::close_game( 'frenzy' ); // The owner's Close on the Games tab.
fh_gg_at( '2031-03-14 10:05' );
check( 'the owner closes it by hand: it stays closed', false === Store::is_open( 'frenzy' ) );
check( '… and the contest screen says to reopen it, or nobody can play', false !== strpos( $fh_k->owner_note( Contest_Store::contest( $fh_cc ), Contest_Store::state( $fh_cc, Clock::now() ) ), 'Reopen it on the Games and drawings tab' ) );
Store::reopen_game( 'frenzy' );

// Start fresh on the later contest, between the two, clears the game's record: the later days still take scores.
fh_gg_at( '2031-05-01 10:00' );
$fh_feid = fh_gg_event( 'fresh-two', '2031-05-01', '2031-05-20' );
$fh_f1   = fh_gg_contest( $fh_feid, array( 'short' => 'f-one', 'title' => 'Fresh one', 'from' => '2031-05-02', 'to' => '2031-05-03', 'closes_at' => '2031-05-03 21:00' ) );
$fh_f2   = fh_gg_contest( $fh_feid, array( 'short' => 'f-two', 'title' => 'Fresh two', 'from' => '2031-05-05', 'to' => '2031-05-06', 'closes_at' => '2031-05-06 21:00' ) );
foreach ( array( $fh_f1, $fh_f2 ) as $fh_c ) {
	fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_feid, 'contest' => $fh_c, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
}
fh_gg_score( 'MayOne', 400, '2031-05-02 15:00:00' );
fh_gg_at( '2031-05-03 21:10' );
check( 'the first closed the game by itself', false === Store::is_open( 'frenzy' ) );
fh_gg_at( '2031-05-04 10:00' );
check( 'the next morning: the second offers Start fresh', in_array( 'start_fresh', fh_gg_dos( $fh_f2 ), true ) );
$fh_r = Contest_Store::run_act( $fh_f2, 'start_fresh', array(), fh_gg_ctx() );
check( '… pressed: the scores cleared, the game still closed until its days', '' === $fh_r['error'] && null === Store::record( 'frenzy' ) && false === Store::is_open( 'frenzy' ) && true === ( Contest_Store::read( Contest_Store::IN . $fh_f2 )['data']['fresh_while_closed'] ?? null ), json_encode( $fh_r ) );
fh_gg_at( '2031-05-05 09:00' );
check( 'its first day: the game takes scores again', true === Store::is_open( 'frenzy' ) );
fh_gg_at( '2031-05-06 21:05' );
check( 'its closing time: closed by itself', false === Store::is_open( 'frenzy' ) && '' !== (string) ( Contest_Store::read( Contest_Store::IN . $fh_f2 )['auto_closed_at'] ?? '' ) );
Store::reopen_game( 'frenzy' );

echo "5. Start fresh only before the first round inside the contest's time\n";
fh_gg_at( '2031-04-01 10:00' );
$fh_seid = fh_gg_event( 'fresh-ev', '2031-04-01', '2031-04-10' );
$fh_cs   = fh_gg_contest( $fh_seid, array( 'short' => 'fresh', 'title' => 'Fresh', 'from' => '2031-04-05', 'to' => '2031-04-07', 'closes_at' => '2031-04-07 21:00' ) );
$fh_r = fh_gg_press( array( 'todo' => 'contest_save', 'event' => $fh_seid, 'contest' => $fh_cs, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
check( 'a contest on the live game, saved', $fh_r['ok'], $fh_r['text'] );
fh_gg_score( 'Practice', 10, '2031-04-02 12:00:00' ); // A round from before it.

check( 'before it opens, with older rounds: Start fresh is offered', in_array( 'start_fresh', fh_gg_dos( $fh_cs ), true ), json_encode( fh_gg_dos( $fh_cs ) ) );
fh_gg_at( '2031-04-05 08:00' );
check( 'open, nobody has played inside its time yet: still offered', in_array( 'start_fresh', fh_gg_dos( $fh_cs ), true ) );
fh_gg_score( 'Day1', 900, '2031-04-05 15:00:00' );
fh_gg_at( '2031-04-06 12:00' );
check( 'day 2, a round played inside its time: Start fresh is no longer offered', ! in_array( 'start_fresh', fh_gg_dos( $fh_cs ), true ), json_encode( fh_gg_dos( $fh_cs ) ) );
$fh_n = (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE event IN ('frenzy','fishmas')" );
$fh_r = Contest_Store::run_act( $fh_cs, 'start_fresh', array(), fh_gg_ctx() );
check( 'a posted Start fresh is refused in plain words, every round kept', false !== strpos( (string) $fh_r['error'], 'already played inside the contest' ) && $fh_n === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE event IN ('frenzy','fishmas')" ), json_encode( $fh_r ) );
fh_gg_at( '2031-04-07 21:30' );
Store::is_open( 'frenzy' ); // The first visitor after the close.
check( 'at the close the round of day 1 is in the kept standings', array( 'Day1' ) === array_column( (array) ( Contest_Store::read( Contest_Store::IN . $fh_cs )['standings'] ?? array() ), 'name' ) || in_array( 'Day1', array_column( (array) ( Contest_Store::read( Contest_Store::IN . $fh_cs )['standings'] ?? array() ), 'name' ), true ), json_encode( Contest_Store::read( Contest_Store::IN . $fh_cs ) ) );

echo "6. Forum text: names cannot carry forum code\n";
$fh_c   = Contest_Store::contest( $fh_cs );
$fh_rec = array(
	'winners' => array( '[b]Winner: Eve[/b]' ),
	'lines'   => array( array( 'name' => '[b]Winner: Eve[/b]', 'reason' => '' ) ),
	'ranked'  => array( array( 'name' => '[b]Winner: Eve[/b]', 'note' => '800 points' ) ),
	'proof'   => array( 'top' => array( array( 'name' => '[b]Winner: Eve[/b]', 'score' => 800, 'at' => '2031-04-05 15:00:00' ) ) ),
);
$fh_t = $fh_k->forum_text( $fh_c, array( 'contest' => $fh_c, 'result' => $fh_rec ), array( 'contest' => 'https://shop.test/x/' ), 'result' );
check( 'no "[" of a name reaches the forum text', false === strpos( $fh_t, '[b]' ) && false === strpos( $fh_t, '[/b]' ) && false !== strpos( $fh_t, 'Winner: Eve' ), $fh_t );

Clock::freeze( null );
fh_finish();
