<?php
/**
 * Everything stored, adopted from the old plugin in place:
 *
 *   {prefix}fhe_scores    the scores (event, name, score, ip_hash, created) —
 *                         created with the old plugin's own definition only
 *                         when it is missing
 *   fhe_closed            slug => 1 while a game's scores are closed
 *   fhe_wheel_<slug>      a drawing: entrants, the winner standing, and
 *                         (new) the history of every spin
 *
 * and the section's own:
 *
 *   fishotel_events_records   slug => a closed game's record (final
 *                             standings, the date closed, winners, how)
 *   fishotel_events_archive   { next, items: [ finished drawings / games ] }
 *   fishotel_events_custom    the owner's drawings (Catalog)
 *
 * Nothing here ever prints or returns an ip_hash.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Store
 */
class Store {

	const RECORDS_OPTION = 'fishotel_events_records';
	const ARCHIVE_OPTION = 'fishotel_events_archive';

	/**
	 * How many lines a game's record keeps.
	 *
	 * @var int
	 */
	const RECORD_TOP = 25;

	/**
	 * The old plugin's table.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'fhe_scores';
	}

	/**
	 * Whether the table is there.
	 *
	 * @return bool
	 */
	public static function table_exists() {
		global $wpdb;
		$t = self::table();
		return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t ) ) );
	}

	/**
	 * Create the table only when it is missing — with the old plugin's own
	 * definition, so the old plugin would read it as its own.
	 */
	public static function ensure_table() {
		if ( self::table_exists() ) {
			return;
		}
		global $wpdb;
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$t = self::table();
		$c = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE $t (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        event varchar(64) NOT NULL,
        name varchar(40) NOT NULL,
        score int(11) NOT NULL DEFAULT 0,
        ip_hash char(64) NOT NULL DEFAULT '',
        created datetime NOT NULL,
        PRIMARY KEY  (id),
        KEY event_score (event, score)
    ) $c;"
		);
	}

	/**
	 * "event IN (%s, %s)" for an event and its older slugs.
	 *
	 * @param string $slug Slug.
	 * @return string Prepared SQL fragment.
	 */
	private static function in_events( $slug ) {
		global $wpdb;
		$slugs = Catalog::reads( $slug );
		return $wpdb->prepare( 'event IN (' . implode( ', ', array_fill( 0, count( $slugs ), '%s' ) ) . ')', $slugs );
	}

	/**
	 * Best score per name, highest first (0 = all).
	 *
	 * @param string $slug  Slug.
	 * @param int    $limit Rows.
	 * @return array[] name, score, first.
	 */
	public static function standings( $slug, $limit = 10 ) {
		global $wpdb;
		$t   = self::table();
		$sql = "SELECT name, MAX(score) AS score, MIN(created) AS first FROM $t WHERE " . self::in_events( $slug ) . ' GROUP BY name ORDER BY score DESC, first ASC';
		if ( $limit ) {
			$sql .= ' LIMIT ' . (int) $limit;
		}
		$rows = $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- in_events() is prepared.
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array(
				'name'  => (string) $r['name'],
				'score' => (int) $r['score'],
				'first' => (string) $r['first'],
			);
		}
		return $out;
	}

	/**
	 * How many players.
	 *
	 * @param string $slug Slug.
	 * @return int
	 */
	public static function players( $slug ) {
		global $wpdb;
		$t = self::table();
		return (int) $wpdb->get_var( "SELECT COUNT(DISTINCT name) FROM $t WHERE " . self::in_events( $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * The public board, as the old plugin sent it.
	 *
	 * @param string $slug Slug.
	 * @return array
	 */
	public static function board( $slug ) {
		$top = array();
		foreach ( self::standings( $slug, 10 ) as $r ) {
			$top[] = array(
				'name'  => $r['name'],
				'score' => $r['score'],
			);
		}
		return array(
			'open'    => self::is_open( $slug ),
			'players' => self::players( $slug ),
			'top'     => $top,
		);
	}

	/**
	 * Save one round.
	 *
	 * @param string $slug    Slug.
	 * @param string $name    Screen name.
	 * @param int    $score   Score.
	 * @param string $ip_hash Hashed address.
	 */
	public static function add_score( $slug, $name, $score, $ip_hash ) {
		global $wpdb;
		$wpdb->insert(
			self::table(),
			array(
				'event'   => $slug,
				'name'    => $name,
				'score'   => (int) $score,
				'ip_hash' => $ip_hash,
				'created' => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%s', '%s' )
		);
	}

	/**
	 * Rounds saved for an event (and its older slugs) in the hour and the
	 * 24 hours before $now, and from how many addresses: counts only, one
	 * query (`created` is stored in UTC).
	 *
	 * @param string             $slug Slug.
	 * @param \DateTimeImmutable $now  Now.
	 * @return array{hour: int, hour_from: int, day: int, day_from: int}
	 */
	public static function recent_rounds( $slug, \DateTimeImmutable $now ) {
		global $wpdb;
		$t    = self::table();
		$utc  = $now->setTimezone( new \DateTimeZone( 'UTC' ) );
		$hour = $utc->modify( '-1 hour' )->format( 'Y-m-d H:i:s' );
		$day  = $utc->modify( '-24 hours' )->format( 'Y-m-d H:i:s' );
		$row  = $wpdb->get_results( $wpdb->prepare( "SELECT SUM(CASE WHEN created >= %s THEN 1 ELSE 0 END) AS hour, COUNT(DISTINCT CASE WHEN created >= %s THEN ip_hash END) AS hour_from, COUNT(*) AS day, COUNT(DISTINCT ip_hash) AS day_from FROM $t WHERE " . self::in_events( $slug ) . ' AND created >= %s', $hour, $hour, $day ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- in_events() is prepared.
		$row  = isset( $row[0] ) && is_array( $row[0] ) ? $row[0] : array();
		return array(
			'hour'      => (int) ( $row['hour'] ?? 0 ),
			'hour_from' => (int) ( $row['hour_from'] ?? 0 ),
			'day'       => (int) ( $row['day'] ?? 0 ),
			'day_from'  => (int) ( $row['day_from'] ?? 0 ),
		);
	}

	/**
	 * A name's best and its place.
	 *
	 * @param string $slug Slug.
	 * @param string $name Name.
	 * @return array{best: int, rank: int}
	 */
	public static function best_rank( $slug, $name ) {
		global $wpdb;
		$t     = self::table();
		$in    = self::in_events( $slug );
		$best  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(score) FROM $t WHERE $in AND name = %s", $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$above = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM (SELECT name, MAX(score) s FROM $t WHERE $in GROUP BY name) x WHERE x.s > %d", $best ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'best' => $best,
			'rank' => $above + 1,
		);
	}

	/**
	 * Remove one player's rounds (every slug of the event).
	 *
	 * @param string $slug Slug.
	 * @param string $name Name.
	 */
	public static function delete_name( $slug, $name ) {
		global $wpdb;
		foreach ( Catalog::reads( $slug ) as $s ) {
			$wpdb->delete( self::table(), array( 'event' => $s, 'name' => (string) $name ), array( '%s', '%s' ) );
		}
		// A closed game's record follows: the name leaves its final
		// standings and its winners (the date closed and the how-line stay).
		$records = self::records();
		if ( ! isset( $records[ $slug ] ) || ! is_array( $records[ $slug ] ) ) {
			return;
		}
		$rec            = $records[ $slug ];
		$rec['winners'] = array_values(
			array_filter(
				(array) ( $rec['winners'] ?? array() ),
				function ( $w ) use ( $name ) {
					return (string) $w !== (string) $name;
				}
			)
		);
		if ( ! self::is_open( $slug ) ) {
			$top = array();
			foreach ( self::standings( $slug, self::RECORD_TOP ) as $r ) {
				$top[] = array(
					'name'  => $r['name'],
					'score' => $r['score'],
				);
			}
			$rec['standings'] = $top;
			$rec['players']   = self::players( $slug );
		}
		$records[ $slug ] = $rec;
		update_option( self::RECORDS_OPTION, $records, false );
	}

	/**
	 * Clear every score of a game — its standings go to the archive first.
	 *
	 * @param string $slug Slug.
	 * @param array  $opts practice (bool): practice rounds a contest's "Start fresh" clears —
	 *                     archived, but not listed on the Giveaways page; practice_for: its contest id.
	 * @return string|null The archive id (null when there was nothing).
	 */
	public static function start_over_game( $slug, array $opts = array() ) {
		global $wpdb;
		$id = self::archive_game( $slug, $opts );
		foreach ( Catalog::reads( $slug ) as $s ) {
			$wpdb->delete( self::table(), array( 'event' => $s ), array( '%s' ) );
		}
		$records = self::records();
		unset( $records[ $slug ] );
		update_option( self::RECORDS_OPTION, $records, false );
		return $id;
	}

	/**
	 * Slugs in the table, with their rounds and players.
	 *
	 * @return array[] event, rounds, players, best.
	 */
	public static function table_slugs() {
		global $wpdb;
		if ( ! self::table_exists() ) {
			return array();
		}
		$t = self::table();
		return (array) $wpdb->get_results( "SELECT event, COUNT(*) AS rounds, COUNT(DISTINCT name) AS players, MAX(score) AS best FROM $t GROUP BY event ORDER BY event", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Slugs in the table that no event claims (so nothing is hidden).
	 *
	 * @return array[]
	 */
	public static function unclaimed_slugs() {
		$claimed = Catalog::claimed();
		return array_values(
			array_filter(
				self::table_slugs(),
				function ( $r ) use ( $claimed ) {
					return ! in_array( (string) $r['event'], $claimed, true );
				}
			)
		);
	}

	/**
	 * Top names of any slug (for the unclaimed list).
	 *
	 * @param string $event Raw slug.
	 * @param int    $limit Rows.
	 * @return array[]
	 */
	public static function raw_top( $event, $limit = 5 ) {
		global $wpdb;
		$t = self::table();
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT name, MAX(score) AS score FROM $t WHERE event = %s GROUP BY name ORDER BY score DESC LIMIT %d", $event, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/* ---- open / closed ---------------------------------------------------- */

	/**
	 * Whether scores are accepted.
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function is_open( $slug ) {
		$closed = (array) get_option( 'fhe_closed', array() );
		return (bool) apply_filters( 'fishotel_events_is_open', empty( $closed[ $slug ] ), $slug );
	}

	/**
	 * Open or close scores (the old option).
	 *
	 * @param string $slug Slug.
	 * @param bool   $open Open.
	 */
	public static function set_open( $slug, $open ) {
		$closed = (array) get_option( 'fhe_closed', array() );
		if ( $open ) {
			unset( $closed[ $slug ] );
		} else {
			$closed[ $slug ] = 1;
		}
		update_option( 'fhe_closed', $closed );
	}

	/**
	 * Close a game and keep its final standings as its record.
	 *
	 * @param string $slug Slug.
	 */
	public static function close_game( $slug ) {
		self::set_open( $slug, false );
		$records = self::records();
		$old     = isset( $records[ $slug ] ) ? $records[ $slug ] : array();
		$top     = array();
		foreach ( self::standings( $slug, self::RECORD_TOP ) as $r ) {
			$top[] = array(
				'name'  => $r['name'],
				'score' => $r['score'],
			);
		}
		$records[ $slug ] = array(
			'closed_at' => current_time( 'mysql' ),
			'players'   => self::players( $slug ),
			'standings' => $top,
			'winners'   => (array) ( $old['winners'] ?? array() ),
			'how'       => (string) ( $old['how'] ?? '' ),
		);
		update_option( self::RECORDS_OPTION, $records, false );
	}

	/**
	 * Reopen a game (its record waits for the next close).
	 *
	 * @param string $slug Slug.
	 */
	public static function reopen_game( $slug ) {
		self::set_open( $slug, true );
	}

	/**
	 * Every closed game's record.
	 *
	 * @return array
	 */
	public static function records() {
		$r = get_option( self::RECORDS_OPTION, array() );
		return is_array( $r ) ? $r : array();
	}

	/**
	 * One game's record (null when there is none).
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function record( $slug ) {
		$r = self::records();
		return isset( $r[ $slug ] ) && is_array( $r[ $slug ] ) ? $r[ $slug ] : null;
	}

	/**
	 * Mark the winner(s) of a closed game (names from its standings) and
	 * one line how they were decided.
	 *
	 * @param string   $slug  Slug.
	 * @param string[] $names Names.
	 * @param string   $how   One line.
	 * @return bool
	 */
	public static function mark_winners( $slug, array $names, $how ) {
		$records = self::records();
		if ( ! isset( $records[ $slug ] ) ) {
			return false;
		}
		$known   = array_column( (array) $records[ $slug ]['standings'], 'name' );
		$winners = array();
		foreach ( $names as $n ) {
			$n = (string) $n;
			if ( in_array( $n, $known, true ) && ! in_array( $n, $winners, true ) ) {
				$winners[] = $n;
			}
		}
		$records[ $slug ]['winners'] = $winners;
		$records[ $slug ]['how']     = Wheel::clean_text( $how, 160 );
		update_option( self::RECORDS_OPTION, $records, false );
		return true;
	}

	/* ---- the wheel -------------------------------------------------------- */

	/**
	 * A drawing (normalized; an old option gets its history line 1).
	 *
	 * @param string $slug Slug.
	 * @return array
	 */
	public static function wheel( $slug ) {
		return Wheel::normalize( get_option( 'fhe_wheel_' . $slug, array() ) );
	}

	/**
	 * Save a drawing (the old option, not autoloaded, as before).
	 *
	 * @param string $slug Slug.
	 * @param array  $w    Wheel.
	 */
	public static function save_wheel( $slug, array $w ) {
		update_option( 'fhe_wheel_' . $slug, $w, false );
	}

	/**
	 * Save the entrants (the history and winner stay).
	 *
	 * @param string $slug Slug.
	 * @param string $text "Name, 2" lines.
	 */
	public static function save_entries( $slug, $text ) {
		$locked       = self::lock( $slug );
		$w            = self::fresh_wheel( $slug );
		$w['entries'] = Wheel::parse_entries( $text );
		self::save_wheel( $slug, $w );
		if ( $locked ) {
			self::unlock( $slug );
		}
	}

	/**
	 * The drawing as stored now (read again under the lock, past the cache).
	 *
	 * @param string $slug Slug.
	 * @return array
	 */
	private static function fresh_wheel( $slug ) {
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( 'fhe_wheel_' . $slug, 'options' );
		}
		return self::wheel( $slug );
	}

	/**
	 * Hold the drawing while it is changed, so two presses at once cannot
	 * both draw (a database lock; without one the change goes ahead).
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	public static function lock( $slug ) {
		global $wpdb;
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', 'fhe_wheel_' . $wpdb->prefix . $slug, 5 ) );
	}

	/**
	 * Give the lock back.
	 *
	 * @param string $slug Slug.
	 */
	public static function unlock( $slug ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', 'fhe_wheel_' . $wpdb->prefix . $slug ) );
	}

	/**
	 * Who is pressing the button.
	 *
	 * @return string
	 */
	public static function who() {
		$u = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		return $u && ! empty( $u->display_name ) ? (string) $u->display_name : '';
	}

	/**
	 * Spin: draw among those who have not won, append to the history.
	 *
	 * @param string $slug Slug.
	 * @return array{error: string, wheel: array}
	 */
	public static function spin( $slug ) {
		$locked = self::lock( $slug );
		$r      = Wheel::draw( self::fresh_wheel( $slug ), 'random_int', current_time( 'mysql' ), self::who() );
		if ( '' === $r['error'] ) {
			self::save_wheel( $slug, $r['wheel'] );
		}
		if ( $locked ) {
			self::unlock( $slug );
		}
		return $r;
	}

	/**
	 * Pick another winner: the standing winner stays on record, marked.
	 *
	 * @param string $slug   Slug.
	 * @param string $reason Why.
	 * @return array{error: string, wheel: array}
	 */
	public static function pick_another( $slug, $reason ) {
		$locked = self::lock( $slug );
		$r      = Wheel::set_aside( self::fresh_wheel( $slug ), $reason, current_time( 'mysql' ), self::who() );
		if ( '' === $r['error'] ) {
			self::save_wheel( $slug, $r['wheel'] );
		}
		if ( $locked ) {
			self::unlock( $slug );
		}
		return $r;
	}

	/**
	 * Start a new drawing: the finished one goes to the archive, the wheel
	 * is emptied.
	 *
	 * @param string $slug Slug.
	 * @return string|null The archive id (null when there was nothing to keep).
	 */
	public static function start_new_drawing( $slug ) {
		$locked = self::lock( $slug );
		$id     = self::archive_drawing( $slug );
		if ( $locked ) {
			self::unlock( $slug );
		}
		return $id;
	}

	/**
	 * Start a new drawing, the lock held.
	 *
	 * @param string $slug Slug.
	 * @return string|null
	 */
	private static function archive_drawing( $slug ) {
		$w  = self::fresh_wheel( $slug );
		$ev = Catalog::get( $slug );
		if ( ! $w['entries'] && ! $w['history'] ) {
			return null;
		}
		$last = $w['history'] ? end( $w['history'] ) : null;
		$id   = self::add_archive(
			array(
				'kind'          => 'drawing',
				'slug'          => (string) $slug,
				'title'         => $ev ? (string) $ev['title'] : (string) $slug,
				'prize'         => $ev ? (string) ( $ev['prize'] ?? '' ) : '',
				'archived_at'   => current_time( 'mysql' ),
				'drawn_at'      => $last ? (string) $last['time'] : '',
				'people'        => count( $w['entries'] ),
				'entries_total' => Wheel::total( $w['entries'] ),
				'entrants'      => $w['entries'],
				'history'       => $w['history'],
				'winner'        => $w['result'] ? (string) $w['result']['winner'] : '',
			)
		);
		self::save_wheel(
			$slug,
			array(
				'entries' => array(),
				'result'  => null,
				'history' => array(),
			)
		);
		return $id;
	}

	/**
	 * Keep a game's standings in the archive (before its scores are cleared).
	 *
	 * @param string $slug Slug.
	 * @param array  $opts As start_over_game().
	 * @return string|null
	 */
	public static function archive_game( $slug, array $opts = array() ) {
		$ev  = Catalog::get( $slug );
		// The closed record only while the game is closed: after a reopen
		// the rounds played since then belong in the archive too.
		$rec = self::is_open( $slug ) ? null : self::record( $slug );
		$top = $rec ? (array) $rec['standings'] : array();
		if ( ! $rec ) {
			foreach ( self::standings( $slug, self::RECORD_TOP ) as $r ) {
				$top[] = array(
					'name'  => $r['name'],
					'score' => $r['score'],
				);
			}
		}
		if ( ! $top ) {
			return null;
		}
		return self::add_archive(
			array(
				'kind'        => 'game',
				'slug'        => (string) $slug,
				'title'       => $ev ? (string) $ev['title'] : (string) $slug,
				'prize'       => $ev ? (string) ( $ev['prize'] ?? '' ) : '',
				'archived_at' => current_time( 'mysql' ),
				'closed_at'   => $rec ? (string) $rec['closed_at'] : current_time( 'mysql' ),
				'people'      => $rec ? (int) ( $rec['players'] ?? count( $top ) ) : self::players( $slug ),
				'standings'   => $top,
				'winners'     => $rec ? (array) $rec['winners'] : array(),
				'how'         => $rec ? (string) $rec['how'] : '',
			) + ( empty( $opts['practice'] ) ? array() : array(
				// Practice rounds a contest's "Start fresh" clears: kept, but not listed on the Giveaways page.
				'practice'     => true,
				'practice_for' => isset( $opts['practice_for'] ) && is_scalar( $opts['practice_for'] ) ? (string) $opts['practice_for'] : '',
			) )
		);
	}

	/* ---- the archive ------------------------------------------------------ */

	/**
	 * The archive option.
	 *
	 * @return array{next: int, items: array}
	 */
	private static function archive() {
		$a = get_option( self::ARCHIVE_OPTION, array() );
		$a = is_array( $a ) ? $a : array();
		return array(
			'next'  => max( 1, (int) ( $a['next'] ?? 1 ) ),
			'items' => isset( $a['items'] ) && is_array( $a['items'] ) ? $a['items'] : array(),
		);
	}

	/**
	 * Add a record; it is kept for good.
	 *
	 * @param array $item Record.
	 * @return string Id.
	 */
	public static function add_archive( array $item ) {
		$a          = self::archive();
		$id         = 'record-' . $a['next'];
		$item['id'] = $id;
		$a['items'][] = $item;
		$a['next']++;
		update_option( self::ARCHIVE_OPTION, $a, false );
		return $id;
	}

	/**
	 * Every archived record, oldest first.
	 *
	 * @return array[]
	 */
	public static function archive_items() {
		return array_values( self::archive()['items'] );
	}

	/**
	 * One archived record (null when there is none).
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public static function archive_item( $id ) {
		foreach ( self::archive_items() as $item ) {
			if ( isset( $item['id'] ) && (string) $id === (string) $item['id'] ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Wheel options no event claims (fhe_wheel_<slug>), so nothing is hidden.
	 *
	 * @return array<string, array> slug => wheel.
	 */
	public static function unclaimed_wheels() {
		global $wpdb;
		$names = (array) $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'fhe%wheel%'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$all   = Catalog::all();
		$out   = array();
		foreach ( $names as $name ) {
			if ( 0 !== strpos( (string) $name, 'fhe_wheel_' ) ) {
				continue;
			}
			$slug = substr( (string) $name, strlen( 'fhe_wheel_' ) );
			if ( '' !== $slug && ! isset( $all[ $slug ] ) ) {
				$out[ $slug ] = self::wheel( $slug );
			}
		}
		return $out;
	}
}
