<?php
/**
 * Kind "Top score in a game": the settle round after the release proof.
 *
 *   1. Start fresh on a contest while another contest on the same game is
 *      running (its time begun, no result, standings not kept): not
 *      offered, refused if pressed anyway, the other contest's rounds kept
 *      and the game left open for it; the screen says why
 *   2. once that contest has kept its standings, Start fresh is offered
 *      again and works
 *
 * Run from the plugin root:  php includes/sections/events/kinds/game/tests/settle-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Kinds\Game\Window;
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


echo "1. Start fresh while another contest on the same game is running\n";
fh_gw_at( '2031-09-01 10:00' );
$fh_eid = fh_gw_event( 'rally', '2031-09-01', '2031-09-20' );
$fh_run = fh_gw_contest( $fh_eid, array( 'short' => 'now', 'title' => 'Running', 'from' => '2031-09-05', 'to' => '2031-09-07', 'closes_at' => '2031-09-07 21:00' ) );
$fh_lat = fh_gw_contest( $fh_eid, array( 'short' => 'later', 'title' => 'Later', 'from' => '2031-09-10', 'to' => '2031-09-12', 'closes_at' => '2031-09-12 21:00' ) );
foreach ( array( $fh_run, $fh_lat ) as $fh_c ) {
	$fh_r = fh_gw_press( array( 'todo' => 'contest_save', 'event' => $fh_eid, 'contest' => $fh_c, 'k' => array( 'game' => 'frenzy', 'how' => '' ) ) );
	check( 'contest saved on the game', $fh_r['ok'], $fh_r['text'] );
}
fh_gw_score( 'OldTimer', 300, '2031-09-01 15:00:00' );
fh_gw_at( '2031-09-06 10:00' );
fh_gw_score( 'RallyRay', 650, '2031-09-06 14:00:00' );
check( 'the running contest has its round; the game takes scores', 1 === Window::rounds( 'frenzy', Window::bounds( Contest_Store::contest( $fh_run ) )['from'], Window::bounds( Contest_Store::contest( $fh_run ) )['to'] ) && true === Store::is_open( 'frenzy' ) );
check( 'the later contest: Start fresh is not offered', ! in_array( 'start_fresh', fh_gw_dos( $fh_lat ), true ), implode( ',', fh_gw_dos( $fh_lat ) ) );
check( '… its screen says why, naming the running contest', false !== strpos( fh_gw_note( $fh_lat ), 'Start fresh is not offered while Event rally, contest 1 (Running), on the same game, is running' ), fh_gw_note( $fh_lat ) );
$fh_r = Contest_Store::run_act( $fh_lat, 'start_fresh', array(), fh_gw_ctx() );
check( 'pressed anyway (an older page): refused in words, nothing cleared', false !== strpos( $fh_r['error'], 'Start fresh is not offered while Event rally, contest 1 (Running)' ) && false !== strpos( $fh_r['error'], 'Nothing was cleared.' ), json_encode( $fh_r ) );
check( '… every round is still there, the running contest\'s included', 2 === Window::all_count( 'frenzy' ) );
check( '… the game still takes scores for the running contest', true === Store::is_open( 'frenzy' ) );

echo "2. Once the running contest has kept its standings\n";
fh_gw_at( '2031-09-08 10:00' );
check( 'the running contest closed the game by itself and kept RallyRay', false === Store::is_open( 'frenzy' ) && array( 'RallyRay' ) === array_column( (array) Contest_Store::read( Contest_Store::IN . $fh_run )['standings'], 'name' ) );
check( 'the later contest: Start fresh is offered again', in_array( 'start_fresh', fh_gw_dos( $fh_lat ), true ), implode( ',', fh_gw_dos( $fh_lat ) ) );
check( '… and its screen no longer says it is held back', false === strpos( fh_gw_note( $fh_lat ), 'Start fresh is not offered' ), fh_gw_note( $fh_lat ) );
$fh_r = Contest_Store::run_act( $fh_lat, 'start_fresh', array(), fh_gw_ctx() );
check( 'Start fresh works: the rounds cleared', '' === $fh_r['error'] && 0 === Window::all_count( 'frenzy' ), json_encode( $fh_r ) );
check( '… the running contest keeps its standings', array( 'RallyRay' ) === array_column( (array) Contest_Store::read( Contest_Store::IN . $fh_run )['standings'], 'name' ) );
fh_gw_at( '2031-09-10 09:00' );
check( '… and the later contest\'s days take scores', true === Store::is_open( 'frenzy' ) );

fh_finish();
