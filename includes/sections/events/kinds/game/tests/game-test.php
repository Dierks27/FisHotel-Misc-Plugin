<?php
/**
 * Kind "Top score in a game" (kinds/game): only scores whose `created`
 * (UTC) falls inside the contest's window count; the game closes itself
 * once, on the first request at or after the contest's closing time, and
 * keeps the window standings; the owner confirms a line of them.
 *
 *   1. the manifest, fields and clean()
 *   2. the window: scores before `from` 00:00 and after `closes_at` never
 *      count, whatever the board shows; fishmas rows are read for frenzy;
 *      names grouped as the wheel compares them; the zone of that day
 *   3. the self-close: nothing before the time; the first request at the
 *      time closes once (one auto_close, one copy of the standings); a
 *      second request and a second call change nothing; auto_close is
 *      refused from the screen; a held lock still answers closed
 *   4. Reopen afterwards works (the filter no longer overrides); a slug no
 *      contest claims and an open contest are left alone; the Games-tab note
 *   5. the owner confirms: the top needs no reason, another line needs a
 *      reason that shows on the record; once only; pick another = next
 *   6. the public view and forum text: names, scores and times only
 *   7. Start fresh archives the scores from before the contest
 *   8. 3,000 players: 25 lines kept, every player counted
 *   9. stand-down: with the old plugin loaded no filter is added (and
 *      without it, the same boot adds it)
 *
 * Run from the plugin root:  php includes/sections/events/kinds/game/tests/game-test.php
 */

if ( getenv( 'FHE_GAME_STANDDOWN' ) ) {
	// A child process: 'old' = the old plugin is loaded; 'new' = it is not.
	require_once __DIR__ . '/../../../tests/wp-stubs.php';
	if ( 'old' === getenv( 'FHE_GAME_STANDDOWN' ) && ! function_exists( 'fhe_events' ) ) {
		/** The old plugin's own function: its presence means it is loaded. */
		function fhe_events() {
			return array();
		}
	}
	require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
	\FisHotel\Misc\Sections\Events\Events::load();
	\FisHotel\Misc\Sections\Events\Events::boot();
	do_action( 'init' );
	echo json_encode( array( 'filter' => has_hook_named( 'fishotel_events_is_open' ), 'note' => has_hook_named( 'fishotel_events_game_note' ) ) );
	exit( 0 );
}

require_once __DIR__ . '/../../../tests/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;
use FisHotel\Misc\Sections\Events\Store;

fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
global $wpdb;
$wpdb->create_scores_table();

/** A score row, `created` in UTC as the table keeps it. */
function fh_g_score( $slug, $name, $score, $created_utc ) {
	$GLOBALS['wpdb']->insert(
		'wp_fhe_scores',
		array(
			'event'   => $slug,
			'name'    => $name,
			'score'   => $score,
			'ip_hash' => hash( 'sha256', 'ip-' . $name ),
			'created' => $created_utc,
		)
	);
}

/** A Ctx at a shop time. */
function fh_g_ctx( $at, $source = 'screen' ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner <owner@shop.test>', function ( $a, $b ) { throw new \RuntimeException( 'no randomness here' ); }, $source );
}

/** The do names of a list of actions. */
function fh_g_dos( array $acts ) {
	return array_map(
		function ( $a ) {
			return $a['do'];
		},
		$acts
	);
}

/** One action by its do name (null when absent). */
function fh_g_act( array $acts, $do ) {
	foreach ( $acts as $a ) {
		if ( $do === $a['do'] ) {
			return $a;
		}
	}
	return null;
}

/** How many times the old records option was written (Store::close_game() writes it). */
function fh_g_closes() {
	return count(
		array_filter(
			(array) ( $GLOBALS['fh_option_writes'] ?? array() ),
			function ( $k ) {
				return 'fishotel_events_records' === $k;
			}
		)
	);
}

/** Every key at any depth. */
function fh_g_keys( $a ) {
	$out = array();
	if ( is_array( $a ) ) {
		foreach ( $a as $k => $v ) {
			$out[] = (string) $k;
			$out   = array_merge( $out, fh_g_keys( $v ) );
		}
	}
	return $out;
}

$fh_kinds = Registry::kinds();
check( 'the kind is found in kinds/game, nothing skipped', isset( $fh_kinds['game'] ) && array() === Registry::skipped(), json_encode( Registry::skipped() ) );
if ( ! isset( $fh_kinds['game'] ) ) {
	fh_finish();
}
$fh_k = $fh_kinds['game'];

echo "1. The manifest, fields and clean()\n";
check( 'class Kinds\\Game\\Kind', 'FisHotel\\Misc\\Sections\\Events\\Kinds\\Game\\Kind' === get_class( $fh_k ) );
check( 'id game, the screen label, shows scores, ranked does not grow', 'game' === $fh_k->id() && 'Top score in a game' === $fh_k->label() && 'scores' === $fh_k->shows() && false === $fh_k->ranked_grows() );
check( 'the public proof keys', array( 'method', 'game', 'how', 'window_from', 'window_to', 'top' ) === constant( get_class( $fh_k ) . '::PUBLIC_PROOF_KEYS' ) );
$fh_f = $fh_k->fields();
check( 'two fields: game (a select of the games only) and how (text, prefilled)', array( 'game', 'how' ) === array_keys( $fh_f ) && 'select' === $fh_f['game']['type'] && isset( $fh_f['game']['options']['frenzy'] ) && ! isset( $fh_f['game']['options']['finale'] ) && 'text' === $fh_f['how']['type'] && 'Top score, checked against a forum screenshot' === $fh_f['how']['default'], json_encode( $fh_f ) );
check( 'no pasted list, no scripts, the honest label', '' === $fh_k->entries_help() && array() === $fh_k->assets() && 'Top score, confirmed by the shop' === $fh_k->label_for( array() ) );
$fh_cl = $fh_k->clean( array( 'game' => 'frenzy', 'how' => "  Top score,\n checked  " ), array(), false );
check( 'clean(): a game of the list, the how line one line', array() === $fh_cl['errors'] && 'frenzy' === $fh_cl['settings']['game'] && 'Top score, checked' === $fh_cl['settings']['how'], json_encode( $fh_cl ) );
$fh_cl = $fh_k->clean( array( 'game' => 'finale', 'how' => '' ), array(), false );
check( 'clean(): a drawing is not a game (refused in words); an empty how line takes the default', 1 === count( $fh_cl['errors'] ) && '' === $fh_cl['settings']['game'] && 'Top score, checked against a forum screenshot' === $fh_cl['settings']['how'], json_encode( $fh_cl ) );
$fh_cl = $fh_k->clean( array(), array(), false );
check( 'clean() with nothing posted: no game (never a default) and the default how line', array() === $fh_cl['errors'] && '' === $fh_cl['settings']['game'] && 'Top score, checked against a forum screenshot' === $fh_cl['settings']['how'], json_encode( $fh_cl ) );
add_filter(
	'fhe_events',
	function ( $all ) {
		$all['reef-race'] = array( 'title' => 'Reef race', 'file' => 'frenzy.html' );
		return $all;
	}
);
$fh_cl = $fh_k->clean( array( 'game' => 'reef-race' ), array( 'game' => 'frenzy', 'how' => 'x' ), false );
check( 'clean() before the lock: another game may be chosen', array() === $fh_cl['errors'] && 'reef-race' === $fh_cl['settings']['game'] );
$fh_cl = $fh_k->clean( array( 'game' => 'reef-race' ), array( 'game' => 'frenzy', 'how' => 'x' ), true );
check( 'clean() once locked: the game cannot change (said in words, the old one kept)', 1 === count( $fh_cl['errors'] ) && 'frenzy' === $fh_cl['settings']['game'] );

// The contest: window 01-05-31 00:00 CST (06:00 UTC) to 01-07-31 9:00 PM CST (01-08-31 03:00 UTC).
$fh_cid = fh_add_contest(
	array(
		'kind'         => 'game',
		'title'        => 'Frenzy week',
		'short'        => 'frenzy-week',
		'n'            => 3,
		'how_to_enter' => 'Play the game and post a screenshot of your best round.',
		'from'         => '2031-01-05',
		'to'           => '2031-01-07',
		'closes_at'    => '2031-01-07 21:00',
		'announce_on'  => '2031-01-08',
		'settings'     => array(
			'game'     => 'frenzy',
			'how'      => 'Top score, checked against a forum screenshot',
			'saved_at' => '2030-12-20T18:00:00Z', // Saved before the closing time (the guard-test covers the other case).
		),
	)
);
fh_g_score( 'fishmas', 'OldTimer', 99999, '2026-12-01 10:00:00' );   // Long before: never counts.
fh_g_score( 'frenzy', 'EarlyBird', 9999, '2031-01-05 05:59:59' );    // One second before from: never counts.
fh_g_score( 'frenzy', 'GobyGal', 500, '2031-01-05 06:00:00' );       // The first second: counts.
fh_g_score( 'frenzy', 'GobyGal', 700, '2031-01-06 12:00:00' );
fh_g_score( 'frenzy', 'gobygal ', 650, '2031-01-06 13:00:00' );       // The same player, as the wheel compares names.
fh_g_score( 'frenzy', 'SumpThing', 700, '2031-01-07 10:00:00' );     // Ties GobyGal, later: second.
fh_g_score( 'fishmas', 'TangTamer', 900, '2031-01-06 20:00:00' );    // The older slug: counts, as today's join.
fh_g_score( 'frenzy', 'ReefDad42', 300, '2031-01-08 03:00:00' );     // The last second: counts.
fh_g_score( 'frenzy', 'EarlyBird', 100, '2031-01-06 09:00:00' );
fh_g_score( 'frenzy', 'LateLarry', 8888, '2031-01-08 03:00:01' );    // One second late: never counts.
fh_g_score( 'other-slug', 'Outsider', 5000, '2031-01-06 09:00:00' ); // Another game: never counts.

echo "2. The window\n";
$fh_cls = 'FisHotel\\Misc\\Sections\\Events\\Kinds\\Game\\Window';
check( 'the Window class is loaded with the kind', class_exists( $fh_cls ) );
$fh_b = $fh_cls::bounds( Contest_Store::contest( $fh_cid ) );
check( 'the window in the score table\'s own form, UTC: from 00:00 shop time, to the closing time', array( 'from' => '2031-01-05 06:00:00', 'to' => '2031-01-08 03:00:00' ) === $fh_b, json_encode( $fh_b ) );
$fh_summer = $fh_cls::bounds( array( 'from' => '2031-07-01', 'closes_at' => '2031-07-03 21:00' ) );
check( 'in summer the same shop times are an hour earlier in UTC (CDT)', array( 'from' => '2031-07-01 05:00:00', 'to' => '2031-07-04 02:00:00' ) === $fh_summer, json_encode( $fh_summer ) );
$fh_st = $fh_cls::standings( 'frenzy', $fh_b['from'], $fh_b['to'] );
$fh_pairs = array_map( function ( $r ) { return array( $r['name'], $r['score'], $r['at'] ); }, $fh_st );
check(
	'standings: best per player inside the window only, highest first, a tie to the earlier round, fishmas read too',
	array(
		array( 'TangTamer', 900, '2031-01-06 20:00:00' ),
		array( 'GobyGal', 700, '2031-01-06 12:00:00' ),
		array( 'SumpThing', 700, '2031-01-07 10:00:00' ),
		array( 'ReefDad42', 300, '2031-01-08 03:00:00' ),
		array( 'EarlyBird', 100, '2031-01-06 09:00:00' ),
	) === $fh_pairs,
	json_encode( $fh_pairs )
);
check( 'the 9999 from one second before and the 8888 from one second after never count', false === strpos( json_encode( $fh_st ), '9999' ) && false === strpos( json_encode( $fh_st ), 'LateLarry' ) && false === strpos( json_encode( $fh_st ), 'Outsider' ) && false === strpos( json_encode( $fh_st ), 'OldTimer' ) );
check( 'rows carry name, score, at only (no address hash)', array( 'name', 'score', 'at' ) === array_keys( $fh_st[0] ) && false === strpos( json_encode( $fh_st ), 'ip' ) );
check( 'the board itself still shows the late and early scores (nothing on the board changed)', 'OldTimer' === Store::standings( 'frenzy', 1 )[0]['name'] );
check( 'a limit keeps the first lines', 2 === count( $fh_cls::standings( 'frenzy', $fh_b['from'], $fh_b['to'], 2 ) ) );
check( 'before_count: the rounds from before the contest (fishmas included)', 2 === $fh_cls::before_count( 'frenzy', $fh_b['from'] ) );
$fh_cn = $fh_cls::counts( 'frenzy', $fh_b['from'], $fh_b['to'] );
check( 'counts: 5 players, 7 rounds inside the window', array( 'people' => 5, 'entries' => 7 ) === $fh_cn, json_encode( $fh_cn ) );

echo "3. The game closes itself once, at the closing time\n";
Registry::boot_kinds();
check( 'boot() adds the two filters', has_hook_named( 'fishotel_events_is_open' ) && has_hook_named( 'fishotel_events_game_note' ) );
Clock::freeze( Clock::at( '2031-01-07 20:59' ) );
check( 'at 8:59 PM the game is open and nothing was written', true === Store::is_open( 'frenzy' ) && null === Contest_Store::raw( Contest_Store::IN . $fh_cid ) && 0 === fh_g_closes() );
$fh_note = (string) apply_filters( 'fishotel_events_game_note', '', 'frenzy' );
check( 'the Games tab note says the contest will close it', false !== strpos( $fh_note, 'Frenzy week' ) && false !== strpos( $fh_note, '9:00 PM CST on 01-07-31' ), $fh_note );
$fh_r = Contest_Store::run_act( $fh_cid, 'auto_close', array(), fh_g_ctx( '2031-01-07 21:05', 'screen' ) );
check( 'auto_close from the screen is refused, nothing written', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::IN . $fh_cid ) && 0 === fh_g_closes(), json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'auto_close', array(), fh_g_ctx( '2031-01-07 20:59', 'core' ) );
check( 'auto_close from the site before the time is refused', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::IN . $fh_cid ) );
$fh_acts = $fh_k->actions( Contest_Store::contest( $fh_cid ), Contest_Store::state( $fh_cid, Clock::at( '2031-01-07 20:59' ) ), fh_g_ctx( '2031-01-07 20:59' ) );
check( 'no confirm button while open', null === fh_g_act( $fh_acts, 'confirm' ), json_encode( fh_g_dos( $fh_acts ) ) );

$GLOBALS['fh_lock_answer'] = '0';
Clock::freeze( Clock::at( '2031-01-07 21:00' ) );
$fh_q0 = count( $wpdb->queries );
check( 'at 9:00 PM with the contest\'s lock held elsewhere: closed all the same, nothing written yet', false === Store::is_open( 'frenzy' ) && null === Contest_Store::raw( Contest_Store::IN . $fh_cid ) );
check( '… and asked again in the same request: still closed, the close not tried twice', false === Store::is_open( 'frenzy' ) && 1 === count( preg_grep( '/GET_LOCK/', array_slice( $wpdb->queries, $fh_q0 ) ) ) );
unset( $GLOBALS['fh_lock_answer'] );
$fh_k->forget_request(); // A new request.
$fh_before = fh_g_closes();
check( 'the first request at 9:00 PM: closed', false === Store::is_open( 'frenzy' ) );
$fh_in_raw = Contest_Store::raw( Contest_Store::IN . $fh_cid );
$fh_in     = Contest_Store::read( Contest_Store::IN . $fh_cid );
check( 'it wrote auto_closed_at (UTC) and the window standings into the contest', is_array( $fh_in ) && '2031-01-08T03:00:00Z' === ( $fh_in['auto_closed_at'] ?? '' ) && $fh_st === ( $fh_in['standings'] ?? null ), json_encode( $fh_in ) );
check( 'it kept the window and the counts with them', array( 'from' => '2031-01-05 06:00:00', 'to' => '2031-01-08 03:00:00' ) === ( $fh_in['window'] ?? null ) && array( 'people' => 5, 'entries' => 7 ) === ( $fh_in['counts'] ?? null ), json_encode( $fh_in ) );
check( 'it closed the game the old way once (fhe_closed, and the Games tab\'s record)', 1 === fh_g_closes() - $fh_before && ! empty( get_option( 'fhe_closed' )['frenzy'] ) && is_array( Store::record( 'frenzy' ) ) );
check( 'who was looking is not kept', false === strpos( (string) $fh_in_raw, 'Shop Owner' ) );
check( 'a second call in the same request changes nothing', false === Store::is_open( 'frenzy' ) && $fh_in_raw === Contest_Store::raw( Contest_Store::IN . $fh_cid ) && 1 === fh_g_closes() - $fh_before );
$fh_k->forget_request(); // The second request.
fh_g_score( 'frenzy', 'LateLarry', 9000, '2031-01-08 03:10:00' );
Clock::freeze( Clock::at( '2031-01-07 21:10' ) );
check( 'the second request: still closed, no second auto_close, the standings as copied', false === Store::is_open( 'frenzy' ) && $fh_in_raw === Contest_Store::raw( Contest_Store::IN . $fh_cid ) && 1 === fh_g_closes() - $fh_before );
$fh_r = Contest_Store::run_act( $fh_cid, 'auto_close', array(), fh_g_ctx( '2031-01-07 21:10', 'core' ) );
check( 'auto_close a second time is refused', '' !== $fh_r['error'] && $fh_in_raw === Contest_Store::raw( Contest_Store::IN . $fh_cid ) );
check( 'once closed, the window is locked (is_locked)', '' !== $fh_k->is_locked( Contest_Store::state( $fh_cid, Clock::now() ) ) );
$fh_note = (string) apply_filters( 'fishotel_events_game_note', '', 'frenzy' );
check( 'the Games tab note says the contest closed it', false !== strpos( $fh_note, 'Closed by' ) && false !== strpos( $fh_note, 'Frenzy week' ), $fh_note );

echo "4. Reopen afterwards; other games and open contests are left alone\n";
Store::reopen_game( 'frenzy' );
check( 'Reopen on the Games tab works: the filter no longer overrides', true === Store::is_open( 'frenzy' ) );
Store::close_game( 'frenzy' );
check( 'Close on the Games tab works as today', false === Store::is_open( 'frenzy' ) );
Store::reopen_game( 'frenzy' );
check( 'a slug no contest claims is never touched', true === Store::is_open( 'finale' ) && true === Store::is_open( 'other-slug' ) );
$fh_cid_open = fh_add_contest(
	array(
		'kind'      => 'game',
		'title'     => 'Later race',
		'short'     => 'later-race',
		'from'      => '2031-03-01',
		'closes_at' => '2031-03-03 21:00',
		'settings'  => array( 'game' => 'reef-race', 'how' => 'x', 'saved_at' => '2030-12-20T18:00:00Z' ),
	)
);
Store::set_open( 'reef-race', false );
check( 'an open contest does not open a game the owner closed by hand', false === Store::is_open( 'reef-race' ) && null === Contest_Store::raw( Contest_Store::IN . $fh_cid_open ) );
Store::set_open( 'reef-race', true );
check( '… nor close one', true === Store::is_open( 'reef-race' ) );

echo "5. The owner confirms\n";
$fh_now = '2031-01-08 09:00';
$fh_st8 = Contest_Store::state( $fh_cid, Clock::at( $fh_now ) );
$fh_acts = $fh_k->actions( Contest_Store::contest( $fh_cid ), $fh_st8, fh_g_ctx( $fh_now ) );
$fh_conf = fh_g_act( $fh_acts, 'confirm' );
check( 'closed, standings kept: a confirm button', 'closed' === $fh_st8['phase'] && is_array( $fh_conf ) && ! empty( $fh_conf['primary'] ) && '' !== (string) ( $fh_conf['confirm'] ?? '' ), json_encode( $fh_acts ) );
check( 'its pick is a radio over the window standings, the top ticked', 'radio' === $fh_conf['fields']['pick']['type'] && array( '0', '1', '2', '3', '4' ) === array_map( 'strval', array_keys( $fh_conf['fields']['pick']['options'] ) ) && '0' === (string) $fh_conf['fields']['pick']['default'] && false !== strpos( $fh_conf['fields']['pick']['options'][0], 'TangTamer' ) && false !== strpos( $fh_conf['fields']['pick']['options'][0], '900' ), json_encode( $fh_conf ) );
check( 'and a reason box', 'text' === $fh_conf['fields']['reason']['type'] );
check( 'no Start fresh once closed', null === fh_g_act( $fh_acts, 'start_fresh' ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'confirm', array( 'pick' => '1', 'reason' => '  ' ), fh_g_ctx( $fh_now ) );
check( 'confirming another line without a reason is refused in the kind\'s words, nothing written', false !== strpos( $fh_r['error'], 'top line is not the winner' ) && null === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ), json_encode( $fh_r ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'confirm', array( 'pick' => '9', 'reason' => 'x' ), fh_g_ctx( $fh_now ) );
check( 'a line that is not in the standings is refused', 'Pick a line of the standings.' === $fh_r['error'] && null === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'confirm', array( 'pick' => '1', 'reason' => 'Top round not in the forum screenshot' ), fh_g_ctx( $fh_now, 'core' ) );
check( 'the site never confirms by itself', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'confirm', array( 'pick' => '1', 'reason' => 'Top round not in the forum screenshot' ), fh_g_ctx( $fh_now ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'confirming the second line with a reason: recorded', '' === $fh_r['error'] && is_array( $fh_rec ) && '' === Record::check( $fh_rec ), json_encode( $fh_r ) );
check( 'the winner is that line; ranked is the window standings in order', array( 'GobyGal' ) === Record::current_winners( $fh_rec ) && array( 'TangTamer', 'GobyGal', 'SumpThing', 'ReefDad42', 'EarlyBird' ) === array_column( $fh_rec['ranked'], 'name' ) );
check( 'the top line stays on the record, set aside with the reason', 2 === count( $fh_rec['lines'] ) && 'TangTamer' === $fh_rec['lines'][0]['name'] && 'Top round not in the forum screenshot' === $fh_rec['lines'][0]['reason'] && 1 === $fh_rec['lines'][1]['rank'] );
check( 'the proof: method score, the game, the how line, the window, the top lines', 'score' === $fh_rec['proof']['method'] && 'frenzy' === $fh_rec['proof']['game'] && 'Top score, checked against a forum screenshot' === $fh_rec['proof']['how'] && '2031-01-05 06:00:00' === $fh_rec['proof']['window_from'] && '2031-01-08 03:00:00' === $fh_rec['proof']['window_to'] && $fh_st === $fh_rec['proof']['top'], json_encode( $fh_rec['proof'] ) );
check( 'counts: players and rounds in the window', array( 'people' => 5, 'entries' => 7 ) === $fh_rec['counts'] );
check( 'a ranked note gives the score', '900 points' === $fh_rec['ranked'][0]['note'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'confirm', array( 'pick' => '0' ), fh_g_ctx( $fh_now ) );
check( 'a second confirm is refused, the record unchanged', '' !== $fh_r['error'] && $fh_rec === Contest_Store::read( Contest_Store::RECORD . $fh_cid ) );
$fh_st9 = Contest_Store::state( $fh_cid, Clock::at( $fh_now ) );
check( 'decided: only Pick another', array( 'pick_another' ) === fh_g_dos( $fh_k->actions( Contest_Store::contest( $fh_cid ), $fh_st9, fh_g_ctx( $fh_now ) ) ) );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => '' ), fh_g_ctx( $fh_now ) );
check( 'pick another needs a reason (the kind says so before core would)', 'Say why another winner is picked.' === $fh_r['error'] );
$fh_r   = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => 'Did not answer' ), fh_g_ctx( '2031-01-09 09:00' ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'pick another = the next in the standings (SumpThing), with no randomness', '' === $fh_r['error'] && array( 'SumpThing' ) === Record::current_winners( $fh_rec ) && 2 === $fh_rec['lines'][2]['rank'], json_encode( $fh_r ) );
$fh_r   = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => 'Did not answer either' ), fh_g_ctx( '2031-01-10 09:00' ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( '… and then the next (ReefDad42)', array( 'ReefDad42' ) === Record::current_winners( $fh_rec ) && 4 === count( $fh_rec['lines'] ) );
check( 'after the record the filter still leaves the game alone', true === Store::is_open( 'frenzy' ) );

// A second contest on another game, confirmed at the top line.
add_filter(
	'fhe_events',
	function ( $all ) {
		$all['tank-dash'] = array( 'title' => 'Tank dash', 'file' => 'frenzy.html' );
		return $all;
	}
);
$fh_cid2 = fh_add_contest(
	array(
		'kind'      => 'game',
		'title'     => 'Tank dash',
		'short'     => 'tank-dash',
		'from'      => '2031-01-05',
		'closes_at' => '2031-01-07 21:00',
		'settings'  => array( 'game' => 'tank-dash', 'how' => 'Top score', 'saved_at' => '2030-12-20T18:00:00Z' ),
	)
);
foreach ( array( 'Ana' => 10, 'Ben' => 20, 'Cy' => 30, 'Di' => 40, 'Ed' => 50, 'Flo' => 60 ) as $fh_n => $fh_s ) {
	fh_g_score( 'tank-dash', $fh_n, $fh_s, '2031-01-06 1' . strlen( $fh_n ) . ':00:00' );
}
check( 'six players: the self-close of another game', false === Store::is_open( 'tank-dash' ) );
$fh_r   = Contest_Store::run_act( $fh_cid2, 'confirm', array( 'pick' => '0', 'reason' => '' ), fh_g_ctx( $fh_now ) );
$fh_rc2 = Contest_Store::read( Contest_Store::RECORD . $fh_cid2 );
check( 'confirming the top line needs no reason: one line, the top', '' === $fh_r['error'] && array( 'Flo' ) === Record::current_winners( $fh_rc2 ) && 1 === count( $fh_rc2['lines'] ) && 6 === count( $fh_rc2['ranked'] ), json_encode( $fh_r ) );

echo "6. The public view and forum text\n";
$fh_c   = Contest_Store::contest( $fh_cid );
$fh_ev  = Contest_Store::event( $fh_c['event'] );
$fh_v   = View::build( $fh_c, $fh_ev, Contest_Store::state( $fh_cid, Clock::at( $fh_now ) ), Clock::at( $fh_now ) );
$fh_js  = json_encode( $fh_v );
check( 'the view: the winner, the reasons, proof only the public keys', array( 'ReefDad42' ) === $fh_v['result']['winners'] && 'Top round not in the forum screenshot' === $fh_v['result']['lines'][0]['reason'] && array( 'method', 'game', 'how', 'window_from', 'window_to', 'top' ) === array_keys( $fh_v['result']['proof'] ), $fh_js );
check( 'nobody who pressed, no address hash, at any depth', array() === array_intersect( array( 'by', 'who', 'set_aside_by', 'ip', 'ip_hash', 'email' ), fh_g_keys( $fh_v ) ) && false === strpos( $fh_js, 'Shop Owner' ) && false === strpos( $fh_js, 'owner@shop.test' ) && false === strpos( $fh_js, hash( 'sha256', 'ip-GobyGal' ) ) );
$fh_html = $fh_k->record_html( $fh_c, $fh_v );
check( 'record_html: the reason, the standings with scores, the window in shop time', false !== strpos( $fh_html, 'Top round not in the forum screenshot' ) && false !== strpos( $fh_html, 'TangTamer' ) && false !== strpos( $fh_html, '900' ) && false !== strpos( $fh_html, '01-05-31 12:00 AM CST' ) && false !== strpos( $fh_html, '01-07-31 9:00 PM CST' ) && false === strpos( $fh_html, 'Shop Owner' ), $fh_html );
$fh_bad = $fh_v;
$fh_bad['result']['proof']['top'][0]['name'] = '<b>Bold</b>';
check( 'record_html escapes a name once', false === strpos( $fh_k->record_html( $fh_c, $fh_bad ), '<b>Bold' ) && false !== strpos( $fh_k->record_html( $fh_c, $fh_bad ), '&lt;b&gt;Bold' ) );
$fh_urls = array( 'contest' => 'https://shop.test/giveaways/winter-fun/frenzy-week/', 'watch' => '', 'event' => 'https://shop.test/giveaways/winter-fun/', 'check_page' => '' );
$fh_t    = $fh_k->forum_text( $fh_c, $fh_v, $fh_urls, 'result' );
check( 'forum text (result): winner with score, the top lines, the window, the link; nobody who pressed', false !== strpos( $fh_t, 'Winner: ReefDad42 (300 points)' ) && false !== strpos( $fh_t, 'TangTamer' ) && false !== strpos( $fh_t, '01-07-31 9:00 PM CST' ) && false !== strpos( $fh_t, $fh_urls['contest'] ) && false === strpos( $fh_t, 'Shop Owner' ) && false === strpos( $fh_t, '&lt;' ), $fh_t );
$fh_open_view = View::build( $fh_c, $fh_ev, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), Clock::at( '2031-01-06 10:00' ) );
$fh_facts     = $fh_open_view['facts'];
check( 'facts while open: the Play link, finished by 9 PM, the first time counted', in_array( 'Play here: https://shop.test/play/frenzy/', $fh_facts, true ) && in_array( 'Rounds must be finished by 9:00 PM CST on 01-07-31; a round still being played then is not saved.', $fh_facts, true ) && in_array( 'Only rounds played from 01-05-31 12:00 AM CST count.', $fh_facts, true ), json_encode( $fh_facts ) );
$fh_t = $fh_k->forum_text( $fh_c, $fh_open_view, $fh_urls, 'opening' );
check( 'forum text (opening): the Play link and the closing rule', false !== strpos( $fh_t, 'https://shop.test/play/frenzy/' ) && false !== strpos( $fh_t, 'Rounds must be finished by 9:00 PM CST on 01-07-31; a round still being played then is not saved.' ) && false !== strpos( $fh_t, $fh_urls['contest'] ), $fh_t );
$fh_cf = $fh_k->facts( $fh_c, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'closed' ), 'closed' );
check( 'facts once closed: no Play link, the winner day', ! in_array( 'Play here: https://shop.test/play/frenzy/', $fh_cf, true ) && in_array( 'Winner announced Wednesday, January 8.', $fh_cf, true ), json_encode( $fh_cf ) );
check( 'facts with no game chosen do not fail', is_array( $fh_k->facts( array( 'settings' => array() ), array( 'input' => array() ), 'open' ) ) );

echo "7. Start fresh\n";
$fh_cid3 = fh_add_contest(
	array(
		'kind'      => 'game',
		'title'     => 'Frenzy rematch',
		'short'     => 'frenzy-rematch',
		'from'      => '2031-02-01',
		'closes_at' => '2031-02-03 21:00',
		'settings'  => array( 'game' => 'frenzy', 'how' => 'Top score', 'saved_at' => '2030-12-20T18:00:00Z' ),
	)
);
$fh_c3    = Contest_Store::contest( $fh_cid3 );
$fh_total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE event IN ('frenzy','fishmas')" );
$fh_st3   = Contest_Store::state( $fh_cid3, Clock::at( '2031-01-20 10:00' ) );
$fh_sf    = fh_g_act( $fh_k->actions( $fh_c3, $fh_st3, fh_g_ctx( '2031-01-20 10:00' ) ), 'start_fresh' );
check( 'before the contest, with older scores: Start fresh, saying how many', 'upcoming' === $fh_st3['phase'] && is_array( $fh_sf ) && false !== strpos( $fh_sf['label'], 'Start fresh' ) && 'Clear ' . $fh_total . ' scores from before the contest? They are kept in the archive.' === $fh_sf['confirm'], json_encode( $fh_sf ) );
$fh_arch = count( Store::archive_items() );
$fh_r    = Contest_Store::run_act( $fh_cid3, 'start_fresh', array(), fh_g_ctx( '2031-01-20 10:00' ) );
check( 'Start fresh: the scores are cleared and their standings archived first', '' === $fh_r['error'] && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE event IN ('frenzy','fishmas')" ) && $fh_arch + 1 === count( Store::archive_items() ) && 'game' === array_slice( Store::archive_items(), -1 )[0]['kind'], json_encode( $fh_r ) );
check( 'other games keep their scores', 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE event = 'other-slug'" ) );
$fh_st3 = Contest_Store::state( $fh_cid3, Clock::at( '2031-01-20 10:00' ) );
check( 'no Start fresh when nothing is left from before', null === fh_g_act( $fh_k->actions( $fh_c3, $fh_st3, fh_g_ctx( '2031-01-20 10:00' ) ), 'start_fresh' ) );
$fh_r = Contest_Store::run_act( $fh_cid3, 'start_fresh', array(), fh_g_ctx( '2031-01-20 10:00' ) );
check( 'a posted Start fresh with nothing to clear is refused', '' !== $fh_r['error'] );
fh_g_score( 'frenzy', 'Practice', 10, '2031-01-21 10:00:00' );
fh_g_score( 'frenzy', 'Racer', 50, '2031-02-01 10:00:00' );
$fh_st3 = Contest_Store::state( $fh_cid3, Clock::at( '2031-02-02 10:00' ) );
$fh_sf  = fh_g_act( $fh_k->actions( $fh_c3, $fh_st3, fh_g_ctx( '2031-02-02 10:00' ) ), 'start_fresh' );
check( 'while open, after a round inside the contest\'s time: no Start fresh (those rounds count)', 'open' === $fh_st3['phase'] && null === $fh_sf, json_encode( $fh_sf ) );
$fh_r = Contest_Store::run_act( $fh_cid3, 'start_fresh', array(), fh_g_ctx( '2031-02-04 10:00' ) );
check( 'Start fresh after the closing time is refused', '' !== $fh_r['error'] && 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM wp_fhe_scores WHERE event = 'frenzy'" ) );

echo "8. 3,000 players\n";
add_filter(
	'fhe_events',
	function ( $all ) {
		$all['big-game'] = array( 'title' => 'Big game', 'file' => 'frenzy.html' );
		return $all;
	}
);
$wpdb->pdo->beginTransaction();
for ( $fh_i = 1; $fh_i <= 3000; $fh_i++ ) {
	fh_g_score( 'big-game', 'Player' . $fh_i, $fh_i, '2031-01-06 10:00:00' );
	fh_g_score( 'big-game', 'player' . $fh_i, 1, '2031-01-06 11:00:00' );
}
$wpdb->pdo->commit();
$fh_cid4 = fh_add_contest(
	array(
		'kind'      => 'game',
		'title'     => 'Big game',
		'short'     => 'big-game',
		'from'      => '2031-01-05',
		'closes_at' => '2031-01-07 21:00',
		'settings'  => array( 'game' => 'big-game', 'how' => 'Top score', 'saved_at' => '2030-12-20T18:00:00Z' ),
	)
);
$fh_t0 = microtime( true );
check( 'closes itself', false === Store::is_open( 'big-game' ) );
$fh_in4 = Contest_Store::read( Contest_Store::IN . $fh_cid4 );
check( '25 lines kept, every player counted (two spellings are one player)', 25 === count( $fh_in4['standings'] ) && array( 'people' => 3000, 'entries' => 6000 ) === $fh_in4['counts'] && 'Player3000' === $fh_in4['standings'][0]['name'], json_encode( $fh_in4['counts'] ) );
check( 'in good time (under 5 s here)', microtime( true ) - $fh_t0 < 5 );
$fh_conf = fh_g_act( $fh_k->actions( Contest_Store::contest( $fh_cid4 ), Contest_Store::state( $fh_cid4, Clock::at( $fh_now ) ), fh_g_ctx( $fh_now ) ), 'confirm' );
check( 'the confirm radio offers 25 lines', 25 === count( $fh_conf['fields']['pick']['options'] ) );
$fh_r  = Contest_Store::run_act( $fh_cid4, 'confirm', array( 'pick' => '0' ), fh_g_ctx( $fh_now ) );
$fh_v4 = View::build( Contest_Store::contest( $fh_cid4 ), $fh_ev, Contest_Store::state( $fh_cid4, Clock::at( $fh_now ) ), Clock::at( $fh_now ) );
check( 'recorded; the page lists 25 lines and says 3,000 players', '' === $fh_r['error'] && 25 === substr_count( $fh_k->record_html( Contest_Store::contest( $fh_cid4 ), $fh_v4 ), '<tr class="fhe-game__row' ) && false !== strpos( $fh_k->record_html( Contest_Store::contest( $fh_cid4 ), $fh_v4 ), '3,000 players' ) );

echo "9. Stand-down\n";
foreach ( array( 'old' => false, 'new' => true ) as $fh_mode => $fh_want ) {
	$fh_out = array();
	exec( 'FHE_GAME_STANDDOWN=' . $fh_mode . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' 2>&1', $fh_out, $fh_code );
	$fh_child = json_decode( (string) end( $fh_out ), true );
	check(
		'old' === $fh_mode ? 'the old plugin loaded: no filter is added' : 'without it, the same boot adds both filters',
		0 === $fh_code && is_array( $fh_child ) && $fh_want === $fh_child['filter'] && $fh_want === $fh_child['note'],
		implode( "\n", $fh_out )
	);
}

Clock::freeze( null );
fh_finish();
