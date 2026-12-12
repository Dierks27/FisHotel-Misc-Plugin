<?php
/**
 * Kind "Top score in a game": what the two walks of the merged build found
 * (owner SHOULD 8, visitor point 8, owner SMALL).
 *
 *   1. two contests on one game: "Close the game now" on an ended one while
 *      another on the same game is open (that one not saved since its game
 *      was chosen): the open one's days still take scores, and its page
 *      gives the Play link
 *   2. a game closed by hand while a contest on it is open: its page never
 *      says to play (it says a round played now is not saved), and the
 *      contest's screen says plainly that the game is closed and what to do
 *   3. an upcoming contest whose game an earlier contest closed: the screen
 *      and the page say it takes scores again from its first day
 *   4. the owner's screen always says how the game is right now
 *   5. a round still being played at the closing time: the page says so
 *      before anyone plays (the game itself is not changed)
 *   6. Start fresh asks the archive to keep the practice rounds off "Past"
 *   7. the opening post says when the winner is announced
 *
 * Run from the plugin root:  php includes/sections/events/kinds/game/tests/walk-test.php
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
function fh_gw_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_gw_slash', $v ) : addslashes( (string) $v );
}
/** A press of one of the owner's buttons. */
function fh_gw_press( array $fields ) {
	$_POST    = fh_gw_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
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
function fh_gw_at( $t ) {
	Clock::freeze( new DateTimeImmutable( $t, new DateTimeZone( 'America/Chicago' ) ) );
	$GLOBALS['fh_now'] = $t . ':00';
	foreach ( Registry::kinds() as $k ) {
		if ( method_exists( $k, 'forget_request' ) ) {
			$k->forget_request();
		}
	}
}
/** A round, UTC. */
function fh_gw_score( $name, $score, $utc, $slug = 'frenzy' ) {
	$GLOBALS['wpdb']->insert( 'wp_fhe_scores', array( 'event' => $slug, 'name' => $name, 'score' => $score, 'ip_hash' => md5( $name ), 'created' => $utc ) );
}
/** A Ctx on the owner's screen. */
function fh_gw_ctx() {
	return new Ctx( Clock::now(), 'Shop Owner', function ( $a, $b ) { return 0; }, 'screen' );
}
/** The do names offered. */
function fh_gw_dos( $cid ) {
	$k = Registry::kinds()['game'];
	return array_map(
		function ( $a ) {
			return $a['do'];
		},
		$k->actions( Contest_Store::contest( $cid ), Contest_Store::state( $cid, Clock::now() ), fh_gw_ctx() )
	);
}

/** An event of its own (public unless said). */
function fh_gw_event( $short, $first, $last, $public = true ) {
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
function fh_gw_contest( $eid, array $over ) {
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
/** The contest's screen note and page lines now. */
function fh_gw_note( $cid ) {
	return Registry::kinds()['game']->owner_note( Contest_Store::contest( $cid ), Contest_Store::state( $cid, Clock::now() ) );
}
function fh_gw_facts( $cid ) {
	$st = Contest_Store::state( $cid, Clock::now() );
	return implode( ' | ', Registry::kinds()['game']->facts( Contest_Store::contest( $cid ), $st, $st['phase'] ) );
}

echo "1. Close the game now on an ended contest while another on the same game is open\n";
fh_gw_at( '2031-06-01 10:00' );
$fh_eid = fh_gw_event( 'rally', '2031-06-01', '2031-06-12' );
// Both made before the guard of the first fix round: no saved_at (the walk's "Frenzy Cup" and "Night Frenzy").
$fh_cup   = fh_gw_contest( $fh_eid, array( 'short' => 'cup', 'title' => 'Cup', 'from' => '2031-06-07', 'to' => '2031-06-08', 'closes_at' => '2031-06-08 21:00', 'settings' => array( 'game' => 'frenzy', 'how' => 'x' ) ) );
$fh_night = fh_gw_contest( $fh_eid, array( 'short' => 'night', 'title' => 'Night', 'from' => '2031-06-09', 'to' => '2031-06-12', 'closes_at' => '2031-06-12 21:00', 'settings' => array( 'game' => 'frenzy', 'how' => 'x' ) ) );
fh_gw_score( 'CupChamp', 700, '2031-06-08 15:00:00' );
fh_gw_at( '2031-06-12 10:00' );
$fh_r = Contest_Store::run_act( $fh_cup, 'close_now', array(), fh_gw_ctx() );
check( 'Close the game now on the ended contest: done, its standings kept', '' === $fh_r['error'] && array( 'CupChamp' ) === array_column( Contest_Store::read( Contest_Store::IN . $fh_cup )['standings'], 'name' ), json_encode( $fh_r ) );
fh_gw_at( '2031-06-12 10:01' );
check( 'the open contest on the same game: the game still takes scores', true === Store::is_open( 'frenzy' ) );
check( '… its page gives the Play link', false !== strpos( fh_gw_facts( $fh_night ), 'Play here: https://shop.test/play/frenzy/' ), fh_gw_facts( $fh_night ) );
check( '… its screen says the game takes scores now, and to Save once so it closes by itself', false !== strpos( fh_gw_note( $fh_night ), 'Right now the game takes scores.' ) && false !== strpos( fh_gw_note( $fh_night ), 'Press Save on this contest once' ), fh_gw_note( $fh_night ) );
$fh_tab = (string) apply_filters( 'fishotel_events_game_note', '', 'frenzy' );
check( '… the Games tab says it takes scores again for it', false !== strpos( $fh_tab, 'takes scores again for Event rally, contest 2 (Night)' ), $fh_tab );
fh_gw_at( '2031-06-12 21:30' );
check( 'after the open contest\'s closing time: closed again', false === Store::is_open( 'frenzy' ) );

echo "2. Closed by hand while a contest on it is open\n";
Store::reopen_game( 'frenzy' );
fh_gw_at( '2031-07-01 10:00' );
$fh_e2 = fh_gw_event( 'summer', '2031-07-01', '2031-07-10' );
$fh_c2 = fh_gw_contest( $fh_e2, array( 'short' => 'sum', 'title' => 'Summer', 'from' => '2031-07-01', 'to' => '2031-07-05', 'closes_at' => '2031-07-05 21:00' ) );
fh_gw_press( array( 'todo' => 'contest_save', 'event' => $fh_e2, 'contest' => $fh_c2, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
check( 'open, the game open: the Play link', false !== strpos( fh_gw_facts( $fh_c2 ), 'Play here:' ) );
Store::close_game( 'frenzy' );
fh_gw_at( '2031-07-01 10:05' );
check( 'closed by hand: the page never says to play', false === strpos( fh_gw_facts( $fh_c2 ), 'Play here' ), fh_gw_facts( $fh_c2 ) );
check( '… it says a round played now is not saved', false !== strpos( fh_gw_facts( $fh_c2 ), 'The game is not taking scores right now, so a round played now is not saved.' ), fh_gw_facts( $fh_c2 ) );
check( '… the screen says plainly the game is closed and what to do', 0 === strpos( fh_gw_note( $fh_c2 ), 'Right now the game is closed, so players\' scores are not saved. Reopen it on the Games and drawings tab' ) && false !== strpos( fh_gw_note( $fh_c2 ), 'It closes by itself at 9:00 PM CDT on 07-05-31' ), fh_gw_note( $fh_c2 ) );
Store::reopen_game( 'frenzy' );

echo "3. An upcoming contest whose game an earlier contest closed\n";
fh_gw_at( '2031-08-01 10:00' );
$fh_e3 = fh_gw_event( 'autumn', '2031-08-01', '2031-08-20' );
$fh_a1 = fh_gw_contest( $fh_e3, array( 'short' => 'a1', 'title' => 'Early', 'from' => '2031-08-02', 'to' => '2031-08-03', 'closes_at' => '2031-08-03 21:00' ) );
$fh_a2 = fh_gw_contest( $fh_e3, array( 'short' => 'a2', 'title' => 'Later', 'from' => '2031-08-10', 'to' => '2031-08-12', 'closes_at' => '2031-08-12 21:00' ) );
foreach ( array( $fh_a1, $fh_a2 ) as $fh_c ) {
	fh_gw_press( array( 'todo' => 'contest_save', 'event' => $fh_e3, 'contest' => $fh_c, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
}
fh_gw_at( '2031-08-04 10:00' );
check( 'the first closed the game by itself', false === Store::is_open( 'frenzy' ) );
check( 'the later one\'s screen: closed now, takes scores again by itself from its first day', false !== strpos( fh_gw_note( $fh_a2 ), 'Right now the game is closed: an earlier contest closed it. It takes scores again by itself for this contest from 08-10-31 12:00 AM CDT.' ), fh_gw_note( $fh_a2 ) );
check( 'the later one\'s page: no Play link yet, when it opens instead', false === strpos( fh_gw_facts( $fh_a2 ), 'Play here' ) && false !== strpos( fh_gw_facts( $fh_a2 ), 'The game is closed until this contest starts: it takes scores again from 08-10-31 12:00 AM CDT.' ), fh_gw_facts( $fh_a2 ) );
fh_gw_at( '2031-08-10 08:00' );
check( 'its first day: the Play link', false !== strpos( fh_gw_facts( $fh_a2 ), 'Play here:' ) );
Store::reopen_game( 'frenzy' );

echo "4. The screen always says how the game is right now\n";
fh_gw_at( '2031-08-10 09:00' );
check( 'open game, saved contest: takes scores, closes by itself at its time', 'Right now the game takes scores. It closes by itself at 9:00 PM CDT on 08-12-31 and keeps this contest\'s standings.' === fh_gw_note( $fh_a2 ), fh_gw_note( $fh_a2 ) );

echo "5. A round still being played at the closing time\n";
check( 'the page says it before anyone plays', false !== strpos( fh_gw_facts( $fh_a2 ), 'Rounds must be finished by 9:00 PM CDT on 08-12-31; a round still being played then is not saved.' ), fh_gw_facts( $fh_a2 ) );

echo "6. Start fresh: practice rounds\n";
$fh_src = (string) file_get_contents( dirname( __DIR__ ) . '/kind.php' );
check( 'Start fresh passes the archive "practice" (a Store that takes it keeps them off "Past"; see NEEDS)', 1 === preg_match( "/Store::start_over_game\\(\\s*\\\$game,\\s*array\\(\\s*'practice'\\s*=> true,/", $fh_src ) );

echo "7. The opening post\n";
$fh_cc = array_merge( Contest_Store::contest( $fh_a2 ), array( 'announce_on' => '2031-08-13' ) );
$fh_vo = View::build( $fh_cc, Contest_Store::event( $fh_e3 ), Contest_Store::state( $fh_a2, Clock::now() ), Clock::now() );
check( 'it says when the winner is announced, before the page link', false !== strpos( $fh_k->forum_text( $fh_cc, $fh_vo, array( 'contest' => 'https://shop.test/c' ), 'opening' ), "The winner is announced Wednesday, August 13.\nhttps://shop.test/c" ), $fh_k->forum_text( $fh_cc, $fh_vo, array( 'contest' => 'https://shop.test/c' ), 'opening' ) );

fh_finish();
