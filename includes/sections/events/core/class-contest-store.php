<?php
/**
 * Everything the new Events stores, and the only way it is written
 * (ARCHITECTURE §1). Three primitives on the options table, never
 * update_option() / add_option() (add_option is INSERT … ON DUPLICATE KEY
 * UPDATE, so it overwrites):
 *
 *   raw( $name )                   SELECT, past every cache
 *   insert_once( $name, $value )   INSERT IGNORE — true only when it made the row
 *   swap( $name, $old_raw, $new )  UPDATE … WHERE the stored bytes are still $old_raw
 *
 * Rows (none autoloaded):
 *   fishotel_events_defs           { v, next_e, next_c, events{}, contests{} }  change_defs()
 *   fishotel_events_in_<cid>       the contest's input                          swap
 *   fishotel_events_commit_<cid>   a drawing's commit                           insert_once; never changed
 *   fishotel_events_record_<cid>   the record                                   insert_once; then only swap with Record::only_adds()
 *   fishotel_events_sum_<cid>      { phase, winners, decided, record_hash }     rebuilt from the record
 *   fishotel_events_settings       { check_page }                               the owner's setting (update_option)
 *
 * Every contest action runs inside GET_LOCK( 'fhe_c_' . prefix . cid, 5 ):
 * '0' refuses, NULL (no GET_LOCK on the host) goes ahead — insert_once and
 * swap are the real guards.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Contest_Store
 */
final class Contest_Store {

	const DEFS     = 'fishotel_events_defs';
	const SETTINGS = 'fishotel_events_settings';
	const IN       = 'fishotel_events_in_';
	const COMMIT   = 'fishotel_events_commit_';
	const RECORD   = 'fishotel_events_record_';
	const SUM      = 'fishotel_events_sum_';

	/**
	 * How many times change_defs() reads again after a lost race.
	 *
	 * @var int
	 */
	const TRIES = 5;

	/* ---- the three primitives ------------------------------------------- */

	/**
	 * The stored text of an option, past every cache.
	 *
	 * @param string $name Option name.
	 * @return string|null
	 */
	public static function raw( $name ) {
		global $wpdb;
		$v = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", (string) $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return null === $v ? null : (string) $v;
	}

	/**
	 * The stored value (unserialized), or null when there is no row.
	 *
	 * @param string $name Option name.
	 * @return mixed
	 */
	public static function read( $name ) {
		$raw = self::raw( $name );
		return null === $raw ? null : maybe_unserialize( $raw );
	}

	/**
	 * Whether the row exists (without reading its value).
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function exists( $name ) {
		global $wpdb;
		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", (string) $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Make the row, only when there is none. Never overwrites.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 * @return bool True only when this call made the row.
	 */
	public static function insert_once( $name, $value ) {
		global $wpdb;
		$n = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", (string) $name, maybe_serialize( $value ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( 1 !== (int) $n ) {
			return false;
		}
		self::forget( $name );
		return true;
	}

	/**
	 * Compare and swap: write $value only while the stored bytes are still
	 * $old_raw (BINARY, so the column's collation never calls two different
	 * texts equal). A missing row ($old_raw null) is insert_once(). A
	 * commit row never changes; a record row only by Record::only_adds().
	 * Writing the value already stored is no lost race (MySQL reports 0
	 * changed rows then): true while the row still holds $old_raw.
	 *
	 * @param string      $name    Option name.
	 * @param string|null $old_raw The text read before (raw()).
	 * @param mixed       $value   New value.
	 * @return bool
	 */
	public static function swap( $name, $old_raw, $value ) {
		global $wpdb;
		$name = (string) $name;
		if ( null === $old_raw ) {
			return self::insert_once( $name, $value );
		}
		if ( 0 === strpos( $name, self::COMMIT ) ) {
			return false;
		}
		if ( 0 === strpos( $name, self::RECORD ) ) {
			$old = maybe_unserialize( $old_raw );
			if ( ! is_array( $old ) || ! Record::only_adds( $old, $value ) ) {
				return false;
			}
		}
		$new_raw = maybe_serialize( $value );
		if ( $new_raw === $old_raw ) {
			return self::raw( $name ) === $old_raw;
		}
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND CAST(option_value AS BINARY) = %s", $new_raw, $name, (string) $old_raw ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( 1 !== (int) $n ) {
			return false;
		}
		self::forget( $name );
		return true;
	}

	/**
	 * After a write: the option caches forget the name.
	 *
	 * @param string $name Option name.
	 */
	private static function forget( $name ) {
		if ( ! function_exists( 'wp_cache_delete' ) ) {
			return;
		}
		wp_cache_delete( $name, 'options' );
		$no = wp_cache_get( 'notoptions', 'options' );
		if ( is_array( $no ) && isset( $no[ $name ] ) ) {
			unset( $no[ $name ] );
			wp_cache_set( 'notoptions', $no, 'options' );
		}
	}

	/* ---- the lock --------------------------------------------------------- */

	/**
	 * Run $fn holding the contest's lock.
	 *
	 * @param string   $cid Contest id.
	 * @param callable $fn  Work.
	 * @return array{error: string, value: mixed}
	 */
	public static function with_lock( $cid, callable $fn ) {
		global $wpdb;
		$name = 'fhe_c_' . $wpdb->prefix . $cid;
		$got  = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 5 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( null !== $got && '1' !== (string) $got ) {
			return array(
				'error' => __( 'Someone else is saving this contest. Try again.', 'fishotel-misc-plugin' ),
				'value' => null,
			);
		}
		try {
			$value = $fn();
		} finally {
			if ( null !== $got ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		return array(
			'error' => '',
			'value' => $value,
		);
	}

	/* ---- events and contests (the defs row) ------------------------------- */

	/**
	 * The defs in their one shape.
	 *
	 * @param mixed $d Stored value.
	 * @return array
	 */
	private static function shape( $d ) {
		$d = is_array( $d ) ? $d : array();
		return array(
			'v'        => 1,
			'next_e'   => max( 1, (int) ( $d['next_e'] ?? 1 ) ),
			'next_c'   => max( 1, (int) ( $d['next_c'] ?? 1 ) ),
			'events'   => isset( $d['events'] ) && is_array( $d['events'] ) ? $d['events'] : array(),
			'contests' => isset( $d['contests'] ) && is_array( $d['contests'] ) ? $d['contests'] : array(),
		);
	}

	/**
	 * Every event and contest (the empty shape when nothing is stored).
	 *
	 * @return array
	 */
	public static function defs() {
		return self::shape( self::read( self::DEFS ) );
	}

	/**
	 * Change the defs: $fn( $defs ) answers the new defs, or a sentence to
	 * refuse with. Read and written again on a lost race, at most 5 times.
	 *
	 * @param callable $fn Change.
	 * @return array{error: string, defs: array}
	 */
	public static function change_defs( callable $fn ) {
		$defs = self::defs();
		for ( $i = 0; $i < self::TRIES; $i++ ) {
			$raw  = self::raw( self::DEFS );
			$defs = self::shape( null === $raw ? null : maybe_unserialize( $raw ) );
			$new  = $fn( $defs );
			if ( is_string( $new ) ) {
				return array(
					'error' => $new,
					'defs'  => $defs,
				);
			}
			if ( ! is_array( $new ) ) {
				return array(
					'error' => __( 'Nothing was saved.', 'fishotel-misc-plugin' ),
					'defs'  => $defs,
				);
			}
			$new = self::shape( $new );
			if ( self::swap( self::DEFS, $raw, $new ) ) {
				return array(
					'error' => '',
					'defs'  => $new,
				);
			}
		}
		return array(
			'error' => __( 'Someone else saved the events at the same moment. Nothing was saved; try again.', 'fishotel-misc-plugin' ),
			'defs'  => $defs,
		);
	}

	/**
	 * A new id ('e3' / 'c7') taken inside a change_defs() change, so two
	 * presses can never share one.
	 *
	 * @param array  $defs The defs being changed (next_e / next_c move on).
	 * @param string $what 'e' (event) or 'c' (contest).
	 * @return string
	 */
	public static function take_id( array &$defs, $what ) {
		$what = 'e' === $what ? 'e' : 'c';
		$key  = 'next_' . $what;
		$list = 'e' === $what ? 'events' : 'contests';
		$n    = max( 1, (int) ( $defs[ $key ] ?? 1 ) );
		while ( isset( $defs[ $list ][ $what . $n ] ) ) {
			$n++;
		}
		$defs[ $key ] = $n + 1;
		return $what . $n;
	}

	/**
	 * An event.
	 *
	 * @param string $eid Event id.
	 * @return array|null
	 */
	public static function event( $eid ) {
		$d = self::defs();
		return isset( $d['events'][ $eid ] ) && is_array( $d['events'][ $eid ] ) ? $d['events'][ $eid ] : null;
	}

	/**
	 * A contest.
	 *
	 * @param string $cid Contest id.
	 * @return array|null
	 */
	public static function contest( $cid ) {
		$d = self::defs();
		return isset( $d['contests'][ $cid ] ) && is_array( $d['contests'][ $cid ] ) ? $d['contests'][ $cid ] : null;
	}

	/**
	 * An event by its web address word.
	 *
	 * @param string $short Word.
	 * @return array|null
	 */
	public static function event_by_short( $short ) {
		foreach ( self::defs()['events'] as $e ) {
			if ( is_array( $e ) && (string) ( $e['short'] ?? '' ) === (string) $short && '' !== (string) $short ) {
				return $e;
			}
		}
		return null;
	}

	/**
	 * A contest of an event by its web address word.
	 *
	 * @param string $eid   Event id.
	 * @param string $short Word.
	 * @return array|null
	 */
	public static function contest_by_short( $eid, $short ) {
		foreach ( self::defs()['contests'] as $c ) {
			if ( is_array( $c ) && (string) ( $c['event'] ?? '' ) === (string) $eid && (string) ( $c['short'] ?? '' ) === (string) $short && '' !== (string) $short ) {
				return $c;
			}
		}
		return null;
	}

	/**
	 * Every event's web address word.
	 *
	 * @return string[]
	 */
	public static function event_shorts() {
		$out = array();
		foreach ( self::defs()['events'] as $e ) {
			if ( is_array( $e ) && '' !== (string) ( $e['short'] ?? '' ) ) {
				$out[] = (string) $e['short'];
			}
		}
		return $out;
	}

	/* ---- a contest's state and phase -------------------------------------- */

	/**
	 * A state from stored texts.
	 *
	 * @param array|null         $c   Contest.
	 * @param string|null        $in  Input text.
	 * @param string|null        $cm  Commit text.
	 * @param string|null        $rec Record text.
	 * @param \DateTimeImmutable $now Now.
	 * @return array
	 */
	private static function state_of( $c, $in, $cm, $rec, \DateTimeImmutable $now ) {
		$in    = null === $in ? null : maybe_unserialize( $in );
		$cm    = null === $cm ? null : maybe_unserialize( $cm );
		$rec   = null === $rec ? null : maybe_unserialize( $rec );
		$state = array(
			'input'  => is_array( $in ) ? $in : array(),
			'commit' => is_array( $cm ) ? $cm : null,
			'record' => is_array( $rec ) ? $rec : null,
			'phase'  => '',
		);
		$state['phase'] = is_array( $c ) ? self::phase( $c, $state, $now ) : '';
		return $state;
	}

	/**
	 * A contest's state: input, commit, record, phase.
	 *
	 * @param string             $cid Contest id.
	 * @param \DateTimeImmutable $now Now.
	 * @return array{input: array, commit: array|null, record: array|null, phase: string}
	 */
	public static function state( $cid, \DateTimeImmutable $now ) {
		return self::state_of( self::contest( $cid ), self::raw( self::IN . $cid ), self::raw( self::COMMIT . $cid ), self::raw( self::RECORD . $cid ), $now );
	}

	/**
	 * upcoming | open | closed | started | decided — worked out in the
	 * shop's zone (Clock::at()), compared as instants.
	 *
	 * @param array              $c     Contest (from, closes_at).
	 * @param array              $state State (commit, record).
	 * @param \DateTimeImmutable $now   Now.
	 * @return string
	 */
	public static function phase( array $c, array $state, \DateTimeImmutable $now ) {
		if ( ! empty( $state['record'] ) ) {
			return 'decided';
		}
		if ( ! empty( $state['commit'] ) ) {
			return 'started';
		}
		$from = '' !== (string) ( $c['from'] ?? '' ) ? Clock::at( $c['from'] ) : null;
		if ( $from && $now < $from ) {
			return 'upcoming';
		}
		$closes = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		if ( ! $closes ) {
			return 'closed';
		}
		return $now < $closes ? 'open' : 'closed';
	}

	/**
	 * Why the contest's kind, settings, list, dates, number and removal
	 * are locked: '' when they are not.
	 *
	 * @param array $state State.
	 * @param Kind  $k     Its kind.
	 * @return string
	 */
	public static function locked( array $state, Kind $k ) {
		if ( ! empty( $state['record'] ) ) {
			return __( 'A winner is recorded, so this can no longer change.', 'fishotel-misc-plugin' );
		}
		if ( ! empty( $state['commit'] ) ) {
			return __( 'The drawing has started, so this can no longer change.', 'fishotel-misc-plugin' );
		}
		if ( isset( $state['input']['truth'] ) && '' !== (string) $state['input']['truth'] ) {
			return __( 'The true answer is entered, so this can no longer change.', 'fishotel-misc-plugin' );
		}
		try {
			return (string) $k->is_locked( $state );
		} catch ( \Throwable $e ) {
			Registry::fault( self::kind_id_of( $k ), 'is_locked' );
			return __( 'This contest\'s settings could not be checked, so they cannot change right now.', 'fishotel-misc-plugin' );
		}
	}

	/**
	 * A kind's id for the owner's screen ('' when asking it fails).
	 *
	 * @param Kind $k Kind.
	 * @return string
	 */
	private static function kind_id_of( Kind $k ) {
		try {
			return (string) $k->id();
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/* ---- acting on a contest ---------------------------------------------- */

	/**
	 * What the owner's page shows of a contest's stored rows, as a short
	 * text posted back with each button: "<lines on the record>-<hash>".
	 * A press whose page showed something else is refused (run_act()).
	 *
	 * @param string $cid Contest id.
	 * @return string
	 */
	public static function seen( $cid ) {
		$cid = (string) $cid;
		return self::seen_of( self::raw( self::IN . $cid ), self::raw( self::COMMIT . $cid ), self::raw( self::RECORD . $cid ) );
	}

	/**
	 * seen() from the three stored rows (null when a row is missing).
	 *
	 * @param string|null $in_raw  Input row.
	 * @param string|null $com_raw Commit row.
	 * @param string|null $rec_raw Record row.
	 * @return string
	 */
	private static function seen_of( $in_raw, $com_raw, $rec_raw ) {
		$rec   = null === $rec_raw ? null : maybe_unserialize( $rec_raw );
		$lines = is_array( $rec ) && isset( $rec['lines'] ) && is_array( $rec['lines'] ) ? count( $rec['lines'] ) : 0;
		return $lines . '-' . substr( md5( (string) $in_raw . "\n" . (string) $com_raw . "\n" . (string) $rec_raw ), 0, 12 );
	}

	/**
	 * An answer.
	 *
	 * @param string $error  Error.
	 * @param string $notice Notice.
	 * @return array{error: string, notice: string}
	 */
	private static function answer( $error, $notice = '' ) {
		return array(
			'error'  => (string) $error,
			'notice' => (string) $notice,
		);
	}

	/**
	 * Do one action: inside the lock, the state read again, the kind's
	 * act(), then the writes in the order commit, record, record_update,
	 * input — stopping at the first that fails. After a record or a
	 * record_update the summary is rebuilt and the page cache purged.
	 *
	 * @param string $cid   Contest id.
	 * @param string $do    The action.
	 * @param array  $input Posted fields (unslashed).
	 * @param Ctx    $ctx   Now, who, rng.
	 * @param string $seen  What the owner's page showed (seen()); null: not checked.
	 * @return array{error: string, notice: string}
	 */
	public static function run_act( $cid, $do, array $input, Ctx $ctx, $seen = null ) {
		$cid = (string) $cid;
		$c   = self::contest( $cid );
		if ( ! $c ) {
			return self::answer( __( 'That contest is not there any more.', 'fishotel-misc-plugin' ) );
		}
		$kinds = Registry::kinds();
		$kid   = (string) ( $c['kind'] ?? '' );
		if ( '' === $kid ) {
			return self::answer( __( 'How the winner is picked is not chosen yet for this contest, so nothing can be done to it. Choose it on the contest\'s screen and press Save.', 'fishotel-misc-plugin' ) );
		}
		if ( ! isset( $kinds[ $kid ] ) ) {
			/* translators: %s: the kind's folder name */
			return self::answer( sprintf( __( 'How the winner is picked for this contest ("%s") is not installed on this site, so nothing can be done to it.', 'fishotel-misc-plugin' ), $kid ) );
		}
		$k    = $kinds[ $kid ];
		$lock = self::with_lock(
			$cid,
			function () use ( $c, $k, $do, $input, $ctx, $seen ) {
				return self::act_locked( $c, $k, (string) $do, $input, $ctx, $seen );
			}
		);
		return '' !== $lock['error'] ? self::answer( $lock['error'] ) : $lock['value'];
	}

	/**
	 * The part of run_act() that runs inside the lock.
	 *
	 * @param array  $c     Contest.
	 * @param Kind   $k     Kind.
	 * @param string $do    Action.
	 * @param array  $input Posted fields.
	 * @param Ctx    $ctx   Ctx.
	 * @return array{error: string, notice: string}
	 */
	private static function act_locked( array $c, Kind $k, $do, array $input, Ctx $ctx, $seen = null ) {
		$cid     = (string) $c['id'];
		$in_raw  = self::raw( self::IN . $cid );
		$rec_raw = self::raw( self::RECORD . $cid );
		$com_raw = self::raw( self::COMMIT . $cid );
		if ( null !== $seen ) {
			// The page the button was pressed on showed an older contest (another tab, or the site
			// moved on): nothing is done to a result the owner is not looking at.
			$now_seen = self::seen_of( $in_raw, $com_raw, $rec_raw );
			if ( (string) $seen !== $now_seen ) {
				$then = explode( '-', (string) $seen, 2 );
				return self::answer(
					$then[0] !== explode( '-', $now_seen, 2 )[0]
						? __( 'The winner changed since this page was opened (in another tab, or by someone else), so nothing was done. Look again: the page now shows who stands.', 'fishotel-misc-plugin' )
						: __( 'This contest changed since this page was opened (in another tab, or by the site), so nothing was done. Look again at the page as it is now, then press the button again if it is still needed.', 'fishotel-misc-plugin' )
				);
			}
		}
		$state   = self::state_of( $c, $in_raw, $com_raw, $rec_raw, $ctx->now );
		try {
			$res = $k->act( $do, $c, $state, $input, $ctx );
		} catch ( \Throwable $e ) {
			return self::answer( __( 'The contest could not do that; nothing was saved.', 'fishotel-misc-plugin' ) );
		}
		if ( ! is_array( $res ) ) {
			return self::answer( __( 'The contest gave no answer; nothing was saved.', 'fishotel-misc-plugin' ) );
		}
		$res = array_merge(
			array(
				'error'         => '',
				'notice'        => '',
				'input'         => null,
				'commit'        => null,
				'record'        => null,
				'record_update' => null,
			),
			$res
		);
		if ( '' !== (string) $res['error'] ) {
			return self::answer( $res['error'] );
		}
		$race    = __( 'Someone else saved this contest at the same moment. Nothing more was saved; look again and try again.', 'fishotel-misc-plugin' );
		$changed = false;
		if ( null !== $res['commit'] ) {
			if ( ! is_array( $res['commit'] ) || ! self::insert_once( self::COMMIT . $cid, $res['commit'] ) ) {
				return self::answer( __( 'The drawing had already started.', 'fishotel-misc-plugin' ) );
			}
		}
		if ( null !== $res['record'] ) {
			$why = Record::check( $res['record'] );
			if ( '' === $why && ( $cid !== $res['record']['contest'] || (string) $c['kind'] !== $res['record']['kind'] ) ) {
				$why = __( 'The result names another contest; nothing was saved.', 'fishotel-misc-plugin' );
			}
			if ( '' !== $why ) {
				return self::answer( $why );
			}
			if ( ! self::insert_once( self::RECORD . $cid, $res['record'] ) ) {
				return self::answer( __( 'This contest already has a result.', 'fishotel-misc-plugin' ) );
			}
			$changed = true;
			$rec_raw = self::raw( self::RECORD . $cid );
		}
		if ( null !== $res['record_update'] ) {
			if ( null === $rec_raw ) {
				return self::answer( __( 'There is no result yet to change.', 'fishotel-misc-plugin' ) );
			}
			$old = maybe_unserialize( $rec_raw );
			if ( ! is_array( $old ) || ! Record::only_adds( $old, $res['record_update'] ) ) {
				return self::answer( __( 'A recorded result is kept for good: only a reason and the next winner can be added to it. Nothing was saved.', 'fishotel-misc-plugin' ) );
			}
			if ( ! self::swap( self::RECORD . $cid, $rec_raw, $res['record_update'] ) ) {
				return self::answer( $race );
			}
			$changed = true;
		}
		$error = '';
		if ( null !== $res['input'] ) {
			if ( ! is_array( $res['input'] ) || ! self::swap( self::IN . $cid, $in_raw, $res['input'] ) ) {
				$error = $changed
					? __( 'The result was saved, but someone else saved this contest at the same moment, so the rest was not. Look again.', 'fishotel-misc-plugin' )
					: $race;
			}
		}
		if ( $changed ) {
			// A record or record_update is stored: the lists and every cached page must follow it, whatever came after.
			self::rebuild_summary( $cid );
			if ( class_exists( '\FisHotel\Misc\Page_Purge' ) ) {
				\FisHotel\Misc\Page_Purge::clear_all( true );
			}
		}
		return '' !== $error ? self::answer( $error ) : self::answer( '', $res['notice'] );
	}

	/* ---- the summary ------------------------------------------------------ */

	/**
	 * The record's bytes hashed by the database ('' when there is no record).
	 * The stored summary keeps this same database hash (never PHP's md5()),
	 * so the two compare equal whatever the column's character set is.
	 *
	 * @param string $cid Contest id.
	 * @return string
	 */
	private static function record_hash( $cid ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT MD5(option_value) FROM {$wpdb->options} WHERE option_name = %s", self::RECORD . $cid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Write the summary again from the record.
	 *
	 * @param string $cid Contest id.
	 * @return array The stored summary.
	 */
	private static function rebuild_summary( $cid ) {
		$raw = self::raw( self::RECORD . $cid );
		$rec = null === $raw ? null : maybe_unserialize( $raw );
		$sum = array(
			'phase'       => is_array( $rec ) ? 'decided' : '',
			'winners'     => is_array( $rec ) ? Record::current_winners( $rec ) : array(),
			'decided'     => is_array( $rec ) ? (string) $rec['decided_at'] : '',
			'record_hash' => null === $raw ? '' : self::record_hash( $cid ),
		);
		self::swap( self::SUM . $cid, self::raw( self::SUM . $cid ), $sum );
		return $sum;
	}

	/**
	 * What a list needs without loading the record: phase, winners standing
	 * and decided_at (UTC). Rebuilt from the record whenever the stored
	 * summary is missing or its record_hash is not the record's.
	 *
	 * @param string $cid Contest id.
	 * @return array{phase: string, winners: string[], decided: string}
	 */
	public static function summary( $cid ) {
		$cid  = (string) $cid;
		$hash = self::record_hash( $cid );
		if ( '' === $hash ) {
			$c = self::contest( $cid );
			return array(
				'phase'   => $c ? self::phase(
					$c,
					array(
						'input'  => array(),
						'commit' => self::exists( self::COMMIT . $cid ) ? array( 'exists' => true ) : null,
						'record' => null,
					),
					Clock::now()
				) : '',
				'winners' => array(),
				'decided' => '',
			);
		}
		$sum = self::read( self::SUM . $cid );
		if ( ! is_array( $sum ) || ( $sum['record_hash'] ?? '' ) !== $hash ) {
			$sum = self::rebuild_summary( $cid );
		}
		return array(
			'phase'   => 'decided',
			'winners' => array_values( (array) $sum['winners'] ),
			'decided' => (string) $sum['decided'],
		);
	}

	/**
	 * The owner's settings: the Draw Check page address.
	 *
	 * @return array{check_page: string}
	 */
	public static function settings() {
		$s = get_option( self::SETTINGS, array() );
		return array(
			'check_page' => is_array( $s ) && isset( $s['check_page'] ) ? (string) $s['check_page'] : '',
		);
	}
}
