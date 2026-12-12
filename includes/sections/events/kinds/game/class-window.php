<?php
/**
 * The contest's window on the score table: read only, never a write.
 *
 * A round counts for a contest only when its `created` (UTC, as the table
 * keeps it) is inside [ the first day 00:00, the closing time ], both in
 * the shop's zone and turned into UTC here, in the table's own form
 * `Y-m-d H:i:s` (not Clock::utc()). Both ends count. The board, the old
 * standings and every other reader of the table are left as they are.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Kinds\Game;

use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Store;
use FisHotel\Misc\Sections\Events\Wheel;

defined( 'ABSPATH' ) || exit;

/**
 * Class Window
 */
final class Window {

	/**
	 * The lines a contest keeps (as a closed game's record does).
	 */
	const TOP = 25;

	/**
	 * The earliest time, for a contest without a first day.
	 */
	const EVER = '1970-01-01 00:00:00';

	/**
	 * A shop time in the table's form, UTC.
	 *
	 * @param \DateTimeImmutable $t Time.
	 * @return string Y-m-d H:i:s
	 */
	public static function table_time( \DateTimeImmutable $t ) {
		return $t->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A table time (UTC) as people read it in the shop's zone: '01-07-31 9:00 PM CST'.
	 *
	 * @param string $utc Y-m-d H:i:s.
	 * @return string '' when it is not one.
	 */
	public static function shown( $utc ) {
		if ( ! is_string( $utc ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $utc ) ) {
			return '';
		}
		$t = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $utc, new \DateTimeZone( 'UTC' ) );
		return $t ? Clock::shown( $t->setTimezone( Clock::zone() ) ) : '';
	}

	/**
	 * The contest's window: from its first day 00:00 to its closing time,
	 * shop time, as UTC table times. Null when the closing time cannot be read.
	 *
	 * @param array $c The contest.
	 * @return array{from: string, to: string}|null
	 */
	public static function bounds( array $c ) {
		$to = Clock::at( (string) ( $c['closes_at'] ?? '' ) );
		if ( ! $to ) {
			return null;
		}
		$from = '' !== (string) ( $c['from'] ?? '' ) ? Clock::at( (string) $c['from'] ) : null;
		return array(
			'from' => $from ? self::table_time( $from ) : self::EVER,
			'to'   => self::table_time( $to ),
		);
	}

	/**
	 * "event IN (…)" for a game and its older slugs (frenzy also reads fishmas).
	 *
	 * @param string $slug Slug.
	 * @return string Prepared SQL.
	 */
	private static function in_events( $slug ) {
		global $wpdb;
		$slugs = Catalog::reads( (string) $slug );
		return $wpdb->prepare( 'event IN (' . implode( ', ', array_fill( 0, count( $slugs ), '%s' ) ) . ')', $slugs );
	}

	/**
	 * Whether there is a table to read (a site that never had a game has none).
	 *
	 * @param string $slug Slug.
	 * @return bool
	 */
	private static function readable( $slug ) {
		return '' !== (string) $slug && Store::table_exists();
	}

	/**
	 * Every player of the window, best round first: one line per player as
	 * the wheel compares names (Wheel::key(): letter case and spaces make no
	 * new player), under the spelling of the best round. A tie goes to the
	 * earlier round.
	 *
	 * @param string $slug     Slug.
	 * @param string $from_utc Y-m-d H:i:s.
	 * @param string $to_utc   Y-m-d H:i:s.
	 * @return array[] name, score, at.
	 */
	private static function all( $slug, $from_utc, $to_utc ) {
		global $wpdb;
		if ( ! self::readable( $slug ) ) {
			return array();
		}
		$t      = Store::table();
		$where  = self::in_events( $slug ) . $wpdb->prepare( ' AND created BETWEEN %s AND %s', (string) $from_utc, (string) $to_utc );
		// Each name's best score and the first time it reached it.
		$sql    = "SELECT s.name AS name, s.score AS score, MIN(s.created) AS at FROM $t s JOIN (SELECT name, MAX(score) AS best FROM $t WHERE $where GROUP BY name) b ON b.name = s.name AND b.best = s.score WHERE $where GROUP BY s.name, s.score"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows   = (array) $wpdb->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$by_key = array();
		foreach ( $rows as $r ) {
			$row = array(
				'name'  => (string) $r['name'],
				'score' => (int) $r['score'],
				'at'    => (string) $r['at'],
			);
			$key = Wheel::key( $row['name'] );
			if ( ! isset( $by_key[ $key ] ) || self::before( $row, $by_key[ $key ] ) ) {
				$by_key[ $key ] = $row;
			}
		}
		$out = array_values( $by_key );
		usort(
			$out,
			function ( $a, $b ) {
				return self::before( $a, $b ) ? -1 : ( self::before( $b, $a ) ? 1 : 0 );
			}
		);
		return $out;
	}

	/**
	 * Whether line $a ranks above line $b: the higher score, then the
	 * earlier round, then the name (so the order never depends on the database).
	 *
	 * @param array $a Line.
	 * @param array $b Line.
	 * @return bool
	 */
	private static function before( array $a, array $b ) {
		if ( $a['score'] !== $b['score'] ) {
			return $a['score'] > $b['score'];
		}
		if ( $a['at'] !== $b['at'] ) {
			return strcmp( $a['at'], $b['at'] ) < 0;
		}
		return strcmp( $a['name'], $b['name'] ) < 0;
	}

	/**
	 * The window standings: the best round of each player, highest first.
	 *
	 * @param string $slug     Slug.
	 * @param string $from_utc Y-m-d H:i:s (UTC, the table's form).
	 * @param string $to_utc   Y-m-d H:i:s.
	 * @param int    $limit    Lines (0 = all).
	 * @return array[] [ [ 'name', 'score', 'at' ] ] (at: the table's UTC time of that round).
	 */
	public static function standings( $slug, $from_utc, $to_utc, $limit = self::TOP ) {
		$all = self::all( $slug, $from_utc, $to_utc );
		return $limit ? array_slice( $all, 0, (int) $limit ) : $all;
	}

	/**
	 * How many players and rounds the window holds.
	 *
	 * @param string $slug     Slug.
	 * @param string $from_utc Y-m-d H:i:s.
	 * @param string $to_utc   Y-m-d H:i:s.
	 * @return array{people: int, entries: int}
	 */
	public static function counts( $slug, $from_utc, $to_utc ) {
		if ( ! self::readable( $slug ) ) {
			return array(
				'people'  => 0,
				'entries' => 0,
			);
		}
		return array(
			'people'  => count( self::all( $slug, $from_utc, $to_utc ) ),
			'entries' => self::rounds( $slug, $from_utc, $to_utc ),
		);
	}

	/**
	 * How many rounds the window holds.
	 *
	 * @param string $slug     Slug.
	 * @param string $from_utc Y-m-d H:i:s.
	 * @param string $to_utc   Y-m-d H:i:s.
	 * @return int
	 */
	public static function rounds( $slug, $from_utc, $to_utc ) {
		global $wpdb;
		if ( ! self::readable( $slug ) ) {
			return 0;
		}
		$t = Store::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE " . self::in_events( $slug ) . $wpdb->prepare( ' AND created BETWEEN %s AND %s', (string) $from_utc, (string) $to_utc ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * How many rounds were played before the window opened.
	 *
	 * @param string $slug     Slug.
	 * @param string $from_utc Y-m-d H:i:s.
	 * @return int
	 */
	public static function before_count( $slug, $from_utc ) {
		global $wpdb;
		if ( ! self::readable( $slug ) ) {
			return 0;
		}
		$t = Store::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE " . self::in_events( $slug ) . $wpdb->prepare( ' AND created < %s', (string) $from_utc ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Every round of the game (all its slugs), whenever played.
	 *
	 * @param string $slug Slug.
	 * @return int
	 */
	public static function all_count( $slug ) {
		global $wpdb;
		if ( ! self::readable( $slug ) ) {
			return 0;
		}
		$t = Store::table();
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE " . self::in_events( $slug ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}
}
