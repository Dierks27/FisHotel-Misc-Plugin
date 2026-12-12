<?php
/**
 * Core\Contest_Store — the three write primitives and everything built on
 * them:
 *   - insert_once() twice: true, then false, and the first value is kept
 *   - raw() reads past every cache; a write clears the option caches
 *   - a stale swap() fails; a swap to the same value is not a lost race
 *   - change_defs(): two racing adds get two different ids; an error from
 *     the change writes nothing; a sixth lost race gives up in words
 *   - with_lock(): '0' refuses, NULL proceeds, '1' proceeds and releases
 *   - run_act(): state read inside the lock, writes in the order commit,
 *     record, record_update, input; stops at the first failed write
 *   - a record row is never overwritten by any primitive
 *   - the summary and the page purge after a record
 *   - Store::is_open() asks fishotel_events_is_open; Catalog refuses
 *     'list', 'contest' and event shorts for a new drawing
 *
 * Run from the plugin root:  php includes/sections/events/tests/store-write-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Record;
use FisHotel\Misc\Sections\Events\Store;

global $wpdb;
fh_core_fixtures();
fh_zone( 'America/Chicago' );

// The site's page purge, counted (the real class is not loaded in tests).
eval( 'namespace FisHotel\Misc; class Page_Purge { public static function clear_all( $urgent = false, $now = 0 ) { $GLOBALS["fh_purges"][] = $urgent; } }' );
$GLOBALS['fh_purges'] = array();

echo "1. insert_once() and raw()\n";
check( 'the first insert: true', true === Contest_Store::insert_once( 'fishotel_events_test', array( 'a' => 1 ) ) );
check( 'the second: false', false === Contest_Store::insert_once( 'fishotel_events_test', array( 'a' => 2 ) ) );
check( '… and the first value is kept', array( 'a' => 1 ) === Contest_Store::read( 'fishotel_events_test' ) );
check( 'stored not autoloaded', 'no' === $wpdb->get_var( "SELECT autoload FROM wp_options WHERE option_name = 'fishotel_events_test'" ) );
check( 'raw() is the stored text; null when there is no row', serialize( array( 'a' => 1 ) ) === Contest_Store::raw( 'fishotel_events_test' ) && null === Contest_Store::raw( 'fishotel_events_none' ) && null === Contest_Store::read( 'fishotel_events_none' ) );
wp_cache_set( 'fishotel_events_test', 'stale', 'options' );
check( 'raw() reads past the object cache', serialize( array( 'a' => 1 ) ) === Contest_Store::raw( 'fishotel_events_test' ) );
wp_cache_set( 'notoptions', array( 'fishotel_events_new' => true, 'other' => true ), 'options' );
wp_cache_set( 'fishotel_events_new', 'stale', 'options' );
Contest_Store::insert_once( 'fishotel_events_new', array( 1 ) );
$fh_no = wp_cache_get( 'notoptions', 'options' );
check( 'a write removes the name from notoptions (and keeps the others)', is_array( $fh_no ) && ! isset( $fh_no['fishotel_events_new'] ) && isset( $fh_no['other'] ) );
check( '… and deletes its cached value', false === wp_cache_get( 'fishotel_events_new', 'options' ) );

echo "2. swap()\n";
$fh_raw = Contest_Store::raw( 'fishotel_events_test' );
check( 'with the stored text: true', true === Contest_Store::swap( 'fishotel_events_test', $fh_raw, array( 'a' => 3 ) ) && array( 'a' => 3 ) === Contest_Store::read( 'fishotel_events_test' ) );
check( 'with the old (stale) text: false, nothing changed', false === Contest_Store::swap( 'fishotel_events_test', $fh_raw, array( 'a' => 4 ) ) && array( 'a' => 3 ) === Contest_Store::read( 'fishotel_events_test' ) );
$fh_raw = Contest_Store::raw( 'fishotel_events_test' );
check( 'to the same value with the stored text: true (MySQL reports 0 changed rows; not a lost race)', true === Contest_Store::swap( 'fishotel_events_test', $fh_raw, array( 'a' => 3 ) ) );
check( 'to the same value with a stale text: false', false === Contest_Store::swap( 'fishotel_events_test', serialize( array( 'a' => 1 ) ), array( 'a' => 3 ) ) );
check( 'the compare is byte for byte (BINARY), not by the column\'s collation', false !== strpos( implode( "\n", $wpdb->queries ), 'WHERE option_name = \'fishotel_events_test\' AND CAST(option_value AS BINARY) = ' ) );
check( 'a missing row with a null old text: inserted once', true === Contest_Store::swap( 'fishotel_events_test2', null, array( 'b' ) ) && false === Contest_Store::swap( 'fishotel_events_test2', null, array( 'c' ) ) && array( 'b' ) === Contest_Store::read( 'fishotel_events_test2' ) );

echo "3. change_defs()\n";
$fh_d = Contest_Store::defs();
check( 'missing: the empty shape', array( 'v' => 1, 'next_e' => 1, 'next_c' => 1, 'events' => array(), 'contests' => array() ) === $fh_d, json_encode( $fh_d ) );
$fh_inner = null;
$fh_calls = 0;
$fh_r     = Contest_Store::change_defs(
	function ( array $defs ) use ( &$fh_inner, &$fh_calls ) {
		$fh_calls++;
		$id = Contest_Store::take_id( $defs, 'c' );
		if ( 1 === $fh_calls ) {
			// Another press saves between this read and this write.
			$fh_inner = Contest_Store::change_defs(
				function ( array $d ) {
					$id                    = Contest_Store::take_id( $d, 'c' );
					$d['contests'][ $id ] = array( 'id' => $id, 'title' => 'Second press' );
					return $d;
				}
			);
		}
		$defs['contests'][ $id ] = array( 'id' => $id, 'title' => 'First press' );
		return $defs;
	}
);
$fh_d = Contest_Store::defs();
check( 'the other press saved c1', '' === $fh_inner['error'] && 'Second press' === $fh_d['contests']['c1']['title'] );
check( 'this one lost the race once, read again and took c2', '' === $fh_r['error'] && 2 === $fh_calls && 'First press' === $fh_d['contests']['c2']['title'] );
check( 'both kept; next_c is 3', 2 === count( $fh_d['contests'] ) && 3 === $fh_d['next_c'] );
check( 'the answer carries the saved defs', $fh_d === $fh_r['defs'] );
$fh_before = Contest_Store::raw( Contest_Store::DEFS );
$fh_r      = Contest_Store::change_defs(
	function () {
		return 'That web address word is taken.';
	}
);
check( 'a sentence from the change: refused with it, nothing written', 'That web address word is taken.' === $fh_r['error'] && $fh_before === Contest_Store::raw( Contest_Store::DEFS ) );
$fh_calls = 0;
$fh_r     = Contest_Store::change_defs(
	function ( array $defs ) use ( &$fh_calls ) {
		global $wpdb;
		$fh_calls++;
		$wpdb->query( "UPDATE wp_options SET option_value = option_value || ' ' WHERE option_name = 'fishotel_events_defs'" ); // Someone always saves in between.
		$defs['next_e']++;
		return $defs;
	}
);
check( 'five lost races: gives up with a sentence, after at most 5 tries', '' !== $fh_r['error'] && 5 === $fh_calls, $fh_calls . ' ' . $fh_r['error'] );
$wpdb->query( "UPDATE wp_options SET option_value = rtrim( option_value, ' ' ) WHERE option_name = 'fishotel_events_defs'" );
check( 'take_id() for an event: e1, then e2', 'e1' === Contest_Store::take_id( $fh_d, 'e' ) && 'e2' === Contest_Store::take_id( $fh_d, 'e' ) );
delete_option( Contest_Store::DEFS );

echo "4. with_lock()\n";
$fh_ran = 0;
$GLOBALS['fh_lock_answer'] = '0';
$fh_l = Contest_Store::with_lock( 'c1', function () use ( &$fh_ran ) { $fh_ran++; return 'x'; } );
check( "answer '0': refused, the work not done", 'Someone else is saving this contest. Try again.' === $fh_l['error'] && 0 === $fh_ran );
$GLOBALS['fh_lock_answer'] = null;
$fh_l = Contest_Store::with_lock( 'c1', function () use ( &$fh_ran ) { $fh_ran++; return 'x'; } );
check( 'answer NULL (no GET_LOCK on this host): the work goes ahead', '' === $fh_l['error'] && 'x' === $fh_l['value'] && 1 === $fh_ran );
$GLOBALS['fh_lock_answer'] = '1';
$wpdb->queries = array();
$fh_l = Contest_Store::with_lock( 'c1', function () use ( &$fh_ran ) { $fh_ran++; return 'y'; } );
check( "answer '1': done, under the lock name fhe_c_<prefix><cid>", 'y' === $fh_l['value'] && false !== strpos( implode( "\n", $wpdb->queries ), "GET_LOCK('fhe_c_wp_c1', 5)" ) );
check( '… and the lock is given back', false !== strpos( implode( "\n", $wpdb->queries ), "RELEASE_LOCK('fhe_c_wp_c1')" ) );
$wpdb->queries = array();
try {
	Contest_Store::with_lock( 'c1', function () { throw new RuntimeException( 'boom' ); } );
} catch ( RuntimeException $e ) {
	unset( $e );
}
check( 'given back even when the work throws', false !== strpos( implode( "\n", $wpdb->queries ), 'RELEASE_LOCK' ) );

echo "5. run_act() with the fixture kind\n";
$fh_cid = fh_add_contest();
$fh_ctx = new Ctx( Clock::at( '2031-01-08 09:00' ), 'Shop Owner', function ( $a, $b ) { return $a; } );
check( 'a Ctx holds now, who and the rng', $fh_ctx->now instanceof DateTimeImmutable && 'Shop Owner' === $fh_ctx->who && 3 === call_user_func( $fh_ctx->rng, 3, 9 ) );
$fh_a = Contest_Store::run_act( $fh_cid, 'save_entries', array( 'entries' => "GobyGal\nSumpThing\nTangTamer" ), $fh_ctx );
check( 'save_entries: the input row written', '' === $fh_a['error'] && "GobyGal\nSumpThing\nTangTamer" === Contest_Store::read( 'fishotel_events_in_' . $fh_cid )['entries_text'], json_encode( $fh_a ) );
check( 'the kind saw the state read inside the lock (phase closed at 9 AM the next day)', 'closed' === $GLOBALS['fhe_fixture_seen_phase'] );
check( 'an answer has error and notice', array( 'error', 'notice' ) === array_keys( $fh_a ) );
$wpdb->queries = array();
$fh_a = Contest_Store::run_act( $fh_cid, 'all_at_once', array(), $fh_ctx );
$fh_q = array();
foreach ( $wpdb->queries as $q ) {
	if ( preg_match( "/^(INSERT IGNORE|UPDATE) .*'(fishotel_events_(?:commit|record|in)_c\d+)'/s", $q, $m ) ) {
		$fh_q[] = $m[2];
	}
}
check( 'writes in order: commit, record, input', array( 'fishotel_events_commit_' . $fh_cid, 'fishotel_events_record_' . $fh_cid, 'fishotel_events_in_' . $fh_cid ) === $fh_q, json_encode( $fh_q ) . ' ' . $fh_a['error'] );
$fh_get = $fh_rel = $fh_first = $fh_last = -1;
foreach ( $wpdb->queries as $i => $q ) {
	if ( 0 === strpos( $q, 'SELECT GET_LOCK' ) ) {
		$fh_get = $i;
	} elseif ( 0 === strpos( $q, 'SELECT RELEASE_LOCK' ) ) {
		$fh_rel = $i;
	} elseif ( preg_match( '/^(INSERT|UPDATE)/', $q ) ) {
		$fh_first = $fh_first < 0 ? $i : $fh_first;
		$fh_last  = $i;
	}
}
check( 'all inside the lock (GET_LOCK before the first write, RELEASE_LOCK after the last)', $fh_get >= 0 && $fh_get < $fh_first && $fh_last < $fh_rel );
$fh_rec = Contest_Store::read( 'fishotel_events_record_' . $fh_cid );
check( 'the record is the kind\'s, valid', is_array( $fh_rec ) && '' === Record::check( $fh_rec ) && array( 'GobyGal' ) === Record::current_winners( $fh_rec ) );
check( 'the summary was rebuilt: decided, the winner', 'decided' === Contest_Store::summary( $fh_cid )['phase'] && array( 'GobyGal' ) === Contest_Store::summary( $fh_cid )['winners'] && $fh_rec['decided_at'] === Contest_Store::summary( $fh_cid )['decided'] );
check( 'the page cache purged once, urgently', array( true ) === $GLOBALS['fh_purges'] );
check( 'a notice from the kind is passed on', 'Recorded.' === $fh_a['notice'] );

echo "6. Stops at the first failed write\n";
$fh_c2  = fh_add_contest( array( 'title' => 'Weigh-in' ) );
Contest_Store::insert_once( 'fishotel_events_commit_' . $fh_c2, array( 'seed' => 'EARLIER' ) );
$fh_in0 = Contest_Store::raw( 'fishotel_events_in_' . $fh_c2 );
$fh_a   = Contest_Store::run_act( $fh_c2, 'all_at_once', array(), $fh_ctx );
check( 'a commit already there: "The drawing had already started."', 'The drawing had already started.' === $fh_a['error'] );
check( '… the commit kept, no record written, the input not written', array( 'seed' => 'EARLIER' ) === Contest_Store::read( 'fishotel_events_commit_' . $fh_c2 ) && null === Contest_Store::raw( 'fishotel_events_record_' . $fh_c2 ) && $fh_in0 === Contest_Store::raw( 'fishotel_events_in_' . $fh_c2 ) );
$fh_c3 = fh_add_contest( array( 'title' => 'Frenzy week' ) );
$fh_a  = Contest_Store::run_act( $fh_c3, 'error_only', array(), $fh_ctx );
check( 'an error from the kind: passed on, nothing written', 'The fixture says no.' === $fh_a['error'] && null === Contest_Store::raw( 'fishotel_events_in_' . $fh_c3 ) && null === Contest_Store::raw( 'fishotel_events_commit_' . $fh_c3 ) );
$GLOBALS['fh_lock_answer'] = '0';
$fh_a = Contest_Store::run_act( $fh_c3, 'save_entries', array( 'entries' => 'A' ), $fh_ctx );
$GLOBALS['fh_lock_answer'] = '1';
check( 'the lock held elsewhere: refused, nothing written', 'Someone else is saving this contest. Try again.' === $fh_a['error'] && null === Contest_Store::raw( 'fishotel_events_in_' . $fh_c3 ) );
check( 'an unknown contest: refused in words', '' !== Contest_Store::run_act( 'c99', 'save_entries', array(), $fh_ctx )['error'] );
$fh_c4 = fh_add_contest( array( 'kind' => 'not-installed' ) );
check( 'a kind that is not installed: refused in words', '' !== Contest_Store::run_act( $fh_c4, 'save_entries', array(), $fh_ctx )['error'] );
$fh_c5 = fh_add_contest( array( 'title' => 'Thank-you draw' ) );
$fh_a  = Contest_Store::run_act( $fh_c5, 'record_empty', array(), $fh_ctx );
check( 'a record without a winner is refused before it is written', '' !== $fh_a['error'] && null === Contest_Store::raw( 'fishotel_events_record_' . $fh_c5 ) );

echo "7. A record row is never overwritten\n";
$fh_rn  = 'fishotel_events_record_' . $fh_cid;
$fh_old = Contest_Store::raw( $fh_rn );
check( 'insert_once on it: false', false === Contest_Store::insert_once( $fh_rn, array( 'v' => 1 ) ) && $fh_old === Contest_Store::raw( $fh_rn ) );
check( 'swap() with the stored text to anything that is not only adding: false', false === Contest_Store::swap( $fh_rn, $fh_old, array( 'v' => 1 ) ) && $fh_old === Contest_Store::raw( $fh_rn ) );
$fh_x           = $fh_rec;
$fh_x['ranked'] = array( array( 'name' => 'Someone else', 'note' => '' ) );
check( '… a changed winner: false', false === Contest_Store::swap( $fh_rn, $fh_old, $fh_x ) && $fh_old === Contest_Store::raw( $fh_rn ) );
check( 'a commit row never changes, even by swap()', false === Contest_Store::swap( 'fishotel_events_commit_' . $fh_c2, Contest_Store::raw( 'fishotel_events_commit_' . $fh_c2 ), array( 'seed' => 'LATER' ) ) );
$fh_a = Contest_Store::run_act( $fh_cid, 'all_at_once', array(), $fh_ctx );
check( 'run_act with a second record: "This contest already has a result."', 'The drawing had already started.' === $fh_a['error'] || 'This contest already has a result.' === $fh_a['error'], $fh_a['error'] );
$fh_a = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => 'Other' ), $fh_ctx );
check( '… a record alone: "This contest already has a result."', 'This contest already has a result.' === $fh_a['error'] && $fh_old === Contest_Store::raw( $fh_rn ) );
$fh_a = Contest_Store::run_act( $fh_cid, 'bad_update', array(), $fh_ctx );
check( 'a record_update that changes the winner: refused, kept', '' !== $fh_a['error'] && $fh_old === Contest_Store::raw( $fh_rn ) );
$GLOBALS['fh_purges'] = array();
$fh_a = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'reason' => 'Did not answer' ), $fh_ctx );
$fh_new = Contest_Store::read( $fh_rn );
check( 'Pick another (only adds): written', '' === $fh_a['error'] && array( 'SumpThing' ) === Record::current_winners( $fh_new ) && Record::only_adds( $fh_rec, $fh_new ), $fh_a['error'] );
check( '… the summary follows, the page purged', array( 'SumpThing' ) === Contest_Store::summary( $fh_cid )['winners'] && array( true ) === $GLOBALS['fh_purges'] );
check( 'a record_update with no record yet: refused', '' !== Contest_Store::run_act( $fh_c3, 'pick_another', array( 'reason' => 'x' ), $fh_ctx )['error'] );

echo "8. The summary\n";
update_option( 'fishotel_events_sum_' . $fh_cid, array( 'phase' => 'decided', 'winners' => array( 'Wrong' ), 'decided' => 'x', 'record_hash' => 'stale' ), false );
check( 'a stale summary is rebuilt from the record (never trusted over it)', array( 'SumpThing' ) === Contest_Store::summary( $fh_cid )['winners'] );
check( 'keys: phase, winners, decided', array( 'phase', 'winners', 'decided' ) === array_keys( Contest_Store::summary( $fh_cid ) ) );
Clock::freeze( Clock::at( '2031-01-06 12:00' ) );
check( 'no record: the phase now, no winners', array( 'phase' => 'open', 'winners' => array(), 'decided' => '' ) === Contest_Store::summary( $fh_c3 ), json_encode( Contest_Store::summary( $fh_c3 ) ) );
check( 'a commit and no record: started', 'started' === Contest_Store::summary( $fh_c2 )['phase'] );
Clock::freeze( null );

echo "9. settings(), contest() and the lookups\n";
check( 'settings: check_page empty by default', array( 'check_page' => '' ) === Contest_Store::settings() );
update_option( 'fishotel_events_settings', array( 'check_page' => 'https://shop.test/check/' ) );
check( '… the stored address', 'https://shop.test/check/' === Contest_Store::settings()['check_page'] );
check( 'contest() and event()', 'Weigh-in' === Contest_Store::contest( $fh_c2 )['title'] && 'Winter Fun' === Contest_Store::event( 'e1' )['title'] && null === Contest_Store::contest( 'c99' ) && null === Contest_Store::event( 'e9' ) );
check( 'by short', 'e1' === Contest_Store::event_by_short( 'winter-fun' )['id'] && $fh_c2 === Contest_Store::contest_by_short( 'e1', 'photo-' . $fh_c2 )['id'] && null === Contest_Store::contest_by_short( 'e2', 'photo-' . $fh_c2 ) && null === Contest_Store::event_by_short( 'nope' ) );
check( 'event_shorts()', array( 'winter-fun' ) === Contest_Store::event_shorts() );
$fh_s = Contest_Store::state( $fh_c2, Clock::at( '2031-01-08 09:00' ) );
check( 'state(): input, commit, record, phase', array( 'input', 'commit', 'record', 'phase' ) === array_keys( $fh_s ) && array( 'seed' => 'EARLIER' ) === $fh_s['commit'] && null === $fh_s['record'] && 'started' === $fh_s['phase'] && array() === $fh_s['input'] );
$fh_k = \FisHotel\Misc\Sections\Events\Core\Registry::kinds()['fixture'];
check( 'locked(): a commit locks', '' !== Contest_Store::locked( $fh_s, $fh_k ) );
check( '… a truth locks', '' !== Contest_Store::locked( array( 'input' => array( 'truth' => 1234 ), 'commit' => null, 'record' => null, 'phase' => 'closed' ), $fh_k ) );
check( '… nothing held: the kind\'s own is_locked()', '' === Contest_Store::locked( array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), $fh_k ) && 'Locked by the fixture.' === Contest_Store::locked( array( 'input' => array( 'data' => array( 'lock' => 1 ) ), 'commit' => null, 'record' => null, 'phase' => 'open' ), $fh_k ) );

echo "10. The one line in Store::is_open() and the drawings' namespace\n";
check( 'no filter: as before', true === Store::is_open( 'frenzy' ) );
update_option( 'fhe_closed', array( 'frenzy' => 1 ) );
check( 'closed in fhe_closed: as before', false === Store::is_open( 'frenzy' ) );
$fh_seen = array();
add_filter(
	'fishotel_events_is_open',
	function ( $open, $slug ) use ( &$fh_seen ) {
		$fh_seen[] = array( $open, $slug );
		return 'frenzy' === $slug ? true : $open;
	},
	10,
	2
);
check( 'the filter gets ( open, slug ) and its answer counts', true === Store::is_open( 'frenzy' ) && array( false, 'frenzy' ) === $fh_seen[0] );
check( 'an answer is always a bool', true === Store::is_open( 'other' ) );
check( '"list" and "contest" are reserved', 'fhe_slug_taken' === Catalog::add_drawing( 'X', 'Y', 'list' )['error'] && 'fhe_slug_taken' === Catalog::add_drawing( 'X', 'Y', 'contest' )['error'] );
check( 'an event\'s web address word cannot be a new drawing', 'fhe_slug_taken' === Catalog::add_drawing( 'X', 'Y', 'winter-fun' )['error'] );
check( 'any other word still can', '' === Catalog::add_drawing( 'X', 'Y', 'spring-thing' )['error'] );

echo "11. What the review found\n";
$fh_c6 = fh_add_contest( array( 'title' => 'Record as' ) );
Contest_Store::run_act( $fh_c6, 'save_entries', array( 'entries' => "GobyGal\nSumpThing" ), $fh_ctx );
$fh_a = Contest_Store::run_act( $fh_c6, 'record_as', array( 'cid' => 'c999' ), $fh_ctx );
check( 'a record naming another contest: refused, nothing written', '' !== $fh_a['error'] && null === Contest_Store::raw( 'fishotel_events_record_' . $fh_c6 ), $fh_a['error'] );
$fh_a = Contest_Store::run_act( $fh_c6, 'record_as', array( 'kid' => 'byhand' ), $fh_ctx );
check( 'a record naming another kind: refused, nothing written', '' !== $fh_a['error'] && null === Contest_Store::raw( 'fishotel_events_record_' . $fh_c6 ), $fh_a['error'] );
check( '… its own contest and kind: written', '' === Contest_Store::run_act( $fh_c6, 'record_as', array(), $fh_ctx )['error'] && null !== Contest_Store::raw( 'fishotel_events_record_' . $fh_c6 ) );

// Another writer changes the input row while the kind works (a host without GET_LOCK).
$fh_c7 = fh_add_contest( array( 'title' => 'Race' ) );
Contest_Store::run_act( $fh_c7, 'save_entries', array( 'entries' => 'GobyGal' ), $fh_ctx );
$GLOBALS['fh_lock_answer']          = null;
$GLOBALS['fhe_fixture_during_act'] = function () use ( $fh_c7 ) {
	Contest_Store::swap( 'fishotel_events_in_' . $fh_c7, Contest_Store::raw( 'fishotel_events_in_' . $fh_c7 ), array( 'entries_text' => 'Other writer' ) );
};
$fh_a = Contest_Store::run_act( $fh_c7, 'save_entries', array( 'entries' => 'Mine' ), $fh_ctx );
check( 'the input changed by someone else meanwhile: refused (compared with the text read before act())', '' !== $fh_a['error'] && 'Other writer' === Contest_Store::read( 'fishotel_events_in_' . $fh_c7 )['entries_text'], json_encode( $fh_a ) );

// A record written, then the input write lost to the other writer: the purge and the summary still happen.
$fh_c8                = fh_add_contest( array( 'title' => 'Race two' ) );
Contest_Store::run_act( $fh_c8, 'save_entries', array( 'entries' => "GobyGal\nSumpThing" ), $fh_ctx );
$GLOBALS['fh_purges'] = array();
$GLOBALS['fhe_fixture_during_act'] = function () use ( $fh_c8 ) {
	Contest_Store::swap( 'fishotel_events_in_' . $fh_c8, Contest_Store::raw( 'fishotel_events_in_' . $fh_c8 ), array( 'entries_text' => "GobyGal\nOther writer" ) );
};
$fh_a = Contest_Store::run_act( $fh_c8, 'all_at_once', array(), $fh_ctx );
unset( $GLOBALS['fhe_fixture_during_act'] );
$GLOBALS['fh_lock_answer'] = '1';
check( '… the record is kept and the answer says the result was saved', null !== Contest_Store::raw( 'fishotel_events_record_' . $fh_c8 ) && false !== strpos( $fh_a['error'], 'result was saved' ), json_encode( $fh_a ) );
check( '… the page cache was purged and the summary written all the same', array( true ) === $GLOBALS['fh_purges'] && null !== Contest_Store::raw( 'fishotel_events_sum_' . $fh_c8 ) );

// A kind that throws: a sentence, not a fatal error, and the lock given back.
$fh_c9                             = fh_add_contest( array( 'title' => 'Throws' ) );
$GLOBALS['fhe_fixture_during_act'] = function () {
	throw new RuntimeException( 'kind broke' );
};
$wpdb->queries = array();
$fh_a          = null;
try {
	$fh_a = Contest_Store::run_act( $fh_c9, 'save_entries', array( 'entries' => 'A' ), $fh_ctx );
} catch ( \Throwable $e ) {
	$fh_a = array( 'error' => 'THREW: ' . $e->getMessage() );
}
unset( $GLOBALS['fhe_fixture_during_act'] );
check( 'an error inside the kind\'s act(): answered in words, nothing written', is_array( $fh_a ) && 'The contest could not do that; nothing was saved.' === $fh_a['error'] && null === Contest_Store::raw( 'fishotel_events_in_' . $fh_c9 ), json_encode( $fh_a ) );
check( '… and the lock given back', false !== strpos( implode( "\n", $wpdb->queries ), 'RELEASE_LOCK' ) );

echo "12. Who runs an action: the owner's screen or the site itself (Ctx::\$source)\n";
check( 'a Ctx made with three arguments is the screen\'s', 'screen' === $fh_ctx->source );
$fh_core = new Ctx( Clock::at( '2031-01-08 09:00' ), '', function ( $a, $b ) { return $a; }, 'core' );
check( '… a fourth argument "core" is the site\'s; anything else is the screen\'s', 'core' === $fh_core->source && 'screen' === ( new Ctx( Clock::at( '2031-01-08 09:00' ), '', 'random_int', 'robot' ) )->source );
check( 'Ctx::live() is the screen\'s, Ctx::live( "core" ) the site\'s', 'screen' === Ctx::live()->source && 'core' === Ctx::live( 'core' )->source );
$fh_c10 = fh_add_contest( array( 'title' => 'Core only' ) );
check( 'an action only the site may run: refused from the screen', 'Only the site does that by itself.' === Contest_Store::run_act( $fh_c10, 'core_only', array(), $fh_ctx )['error'] && null === Contest_Store::raw( 'fishotel_events_in_' . $fh_c10 ) );
check( '… done when the site runs it', '' === Contest_Store::run_act( $fh_c10, 'core_only', array(), $fh_core )['error'] && null !== Contest_Store::raw( 'fishotel_events_in_' . $fh_c10 ) );

echo "13. Locks, ids and the summary\n";
$fh_open = array( 'commit' => null, 'record' => null, 'phase' => 'closed' );
check( 'a truth of 0 locks (a real answer), so does "0"', '' !== Contest_Store::locked( $fh_open + array( 'input' => array( 'truth' => 0 ) ), $fh_k ) && '' !== Contest_Store::locked( $fh_open + array( 'input' => array( 'truth' => '0' ) ), $fh_k ) );
check( '… an empty truth does not', '' === Contest_Store::locked( $fh_open + array( 'input' => array( 'truth' => '' ) ), $fh_k ) );
$fh_d = array(
	'v'        => 1,
	'next_e'   => 1,
	'next_c'   => 2,
	'events'   => array( 'e1' => array() ),
	'contests' => array(
		'c2' => array(),
		'c3' => array(),
	),
);
check( 'take_id() never gives an id already in use (a hand-edited row)', 'c4' === Contest_Store::take_id( $fh_d, 'c' ) && 5 === $fh_d['next_c'] && 'e2' === Contest_Store::take_id( $fh_d, 'e' ) && 3 === $fh_d['next_e'] );
// A database whose MD5 of the record is not PHP's (column and connection character sets differ).
$GLOBALS['fh_sql_md5'] = function ( $s ) {
	return md5( 'latin1:' . $s );
};
Contest_Store::summary( $fh_cid );
$wpdb->queries = array();
Contest_Store::summary( $fh_cid );
Contest_Store::summary( $fh_cid );
$fh_reads = preg_grep( "/^SELECT option_value FROM wp_options WHERE option_name = 'fishotel_events_record_/", $wpdb->queries );
unset( $GLOBALS['fh_sql_md5'] );
check( 'where the database hashes the record differently from PHP, a list read does not rebuild the summary every time (the record is not read)', array() === $fh_reads, json_encode( array_values( $fh_reads ) ) );
check( '… and still follows the record', array( 'SumpThing' ) === Contest_Store::summary( $fh_cid )['winners'] );

fh_finish();
