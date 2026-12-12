<?php
/**
 * The record: the one shape every kind ends in (ARCHITECTURE §1.1). Pure:
 * no database. A record is written once by core (insert_once) and only
 * ever added to afterwards: a filled reason on the standing line and lines
 * (and, for a kind whose ranked grows, ranked rows) appended — only_adds().
 *
 *   v, contest, kind, decided_at (UTC), by (never public),
 *   ranked  [ { name, note } ]   the full order, best first
 *   lines   [ { n, name, rank, at, by, reason, set_aside_at, set_aside_by } ]
 *   counts  { people, entries }
 *   proof   { method, … the kind's }
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class Record
 */
final class Record {

	/**
	 * The keys of a record, in order.
	 *
	 * @var string[]
	 */
	const KEYS = array( 'v', 'contest', 'kind', 'decided_at', 'by', 'ranked', 'lines', 'counts', 'proof' );

	/**
	 * The keys of a line, in order.
	 *
	 * @var string[]
	 */
	const LINE_KEYS = array( 'n', 'name', 'rank', 'at', 'by', 'reason', 'set_aside_at', 'set_aside_by' );

	/**
	 * A ranked row as { name, note } strings.
	 *
	 * @param mixed $row A row or a bare name.
	 * @return array
	 */
	private static function row( $row ) {
		if ( is_array( $row ) ) {
			return array(
				'name' => (string) ( $row['name'] ?? '' ),
				'note' => (string) ( $row['note'] ?? '' ),
			);
		}
		return array(
			'name' => (string) $row,
			'note' => '',
		);
	}

	/**
	 * A new line.
	 *
	 * @param int    $n    Line number (1…).
	 * @param string $name Name.
	 * @param int    $rank Its row in ranked.
	 * @param string $at   UTC.
	 * @param string $by   Who.
	 * @return array
	 */
	private static function line( $n, $name, $rank, $at, $by ) {
		return array(
			'n'            => (int) $n,
			'name'         => (string) $name,
			'rank'         => (int) $rank,
			'at'           => (string) $at,
			'by'           => (string) $by,
			'reason'       => '',
			'set_aside_at' => '',
			'set_aside_by' => '',
		);
	}

	/**
	 * A new record: one line, for ranked[0].
	 *
	 * @param string $cid    Contest id.
	 * @param string $kind   Kind id.
	 * @param array  $ranked Rows { name, note } (or bare names), best first.
	 * @param array  $proof  The kind's proof ('method' first).
	 * @param array  $counts people, entries.
	 * @param string $at     UTC (Clock::utc()).
	 * @param string $by     Who pressed (never public).
	 * @return array
	 */
	public static function make( $cid, $kind, array $ranked, array $proof, array $counts, $at, $by ) {
		$rows = array();
		foreach ( $ranked as $row ) {
			$rows[] = self::row( $row );
		}
		return array(
			'v'          => 1,
			'contest'    => (string) $cid,
			'kind'       => (string) $kind,
			'decided_at' => (string) $at,
			'by'         => (string) $by,
			'ranked'     => $rows,
			'lines'      => $rows ? array( self::line( 1, $rows[0]['name'], 0, $at, $by ) ) : array(),
			'counts'     => array(
				'people'  => (int) ( $counts['people'] ?? 0 ),
				'entries' => (int) ( $counts['entries'] ?? 0 ),
			),
			'proof'      => $proof,
		);
	}

	/**
	 * Whether a line was set aside: a reason that is not only spaces.
	 *
	 * @param mixed $l Line.
	 * @return bool
	 */
	private static function aside( $l ) {
		return is_array( $l ) && '' !== trim( (string) ( $l['reason'] ?? '' ) );
	}

	/**
	 * Whether the lines keep the rules against ranked: a list of lines in
	 * the LINE_KEYS shape, numbered on from 1, each naming its own ranked
	 * row (rank used once), set_aside_* only with a reason, and EXACTLY one
	 * line standing (the winner).
	 *
	 * @param mixed $ranked Ranked rows.
	 * @param mixed $lines  Lines.
	 * @return bool
	 */
	private static function lines_ok( $ranked, $lines ) {
		if ( ! is_array( $ranked ) || ! is_array( $lines ) || array_values( $lines ) !== $lines || ! $lines ) {
			return false;
		}
		$used     = array();
		$standing = 0;
		foreach ( $lines as $i => $l ) {
			if ( ! is_array( $l ) || self::LINE_KEYS !== array_keys( $l ) || $i + 1 !== $l['n'] || ! is_int( $l['rank'] ) || isset( $used[ $l['rank'] ] ) ) {
				return false;
			}
			if ( ! isset( $ranked[ $l['rank'] ] ) || ! is_array( $ranked[ $l['rank'] ] ) || ( $ranked[ $l['rank'] ]['name'] ?? null ) !== $l['name'] ) {
				return false;
			}
			foreach ( array( 'reason', 'set_aside_at', 'set_aside_by' ) as $k ) {
				if ( ! is_string( $l[ $k ] ) ) {
					return false;
				}
			}
			$used[ $l['rank'] ] = true;
			if ( self::aside( $l ) ) {
				continue;
			}
			if ( '' !== $l['reason'] || '' !== $l['set_aside_at'] || '' !== $l['set_aside_by'] ) {
				return false;
			}
			$standing++;
		}
		return 1 === $standing;
	}

	/**
	 * Whether a record can be written: '' or the sentence.
	 *
	 * @param mixed $r Record.
	 * @return string
	 */
	public static function check( $r ) {
		if ( ! is_array( $r ) || self::KEYS !== array_keys( $r ) || 1 !== $r['v'] ) {
			return __( 'The result is not in the shape a result must have; nothing was saved.', 'fishotel-misc-plugin' );
		}
		if ( ! $r['ranked'] || ! $r['lines'] ) {
			return __( 'A result needs a winner; nothing was saved.', 'fishotel-misc-plugin' );
		}
		foreach ( (array) $r['ranked'] as $row ) {
			if ( ! is_array( $row ) || '' === trim( (string) ( $row['name'] ?? '' ) ) ) {
				return __( 'A name in the result is empty; nothing was saved.', 'fishotel-misc-plugin' );
			}
		}
		if ( ! self::lines_ok( $r['ranked'], $r['lines'] ) ) {
			return __( 'A result needs exactly one winner standing, on a line of its own; nothing was saved.', 'fishotel-misc-plugin' );
		}
		if ( ! is_array( $r['proof'] ) || '' === (string) ( $r['proof']['method'] ?? '' ) ) {
			return __( 'The result does not say how it was decided; nothing was saved.', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * The names of the lines that have no reason (the winners standing).
	 * A reason of spaces only is no reason.
	 *
	 * @param array $r Record.
	 * @return string[]
	 */
	public static function current_winners( array $r ) {
		$out = array();
		foreach ( (array) ( $r['lines'] ?? array() ) as $l ) {
			if ( is_array( $l ) && ! self::aside( $l ) ) {
				$out[] = (string) $l['name'];
			}
		}
		return $out;
	}

	/**
	 * The first row of ranked, by position, that is not already a line.
	 * It never compares names.
	 *
	 * @param array $r Record.
	 * @return int|null
	 */
	public static function next_candidate( array $r ) {
		$used = array();
		foreach ( (array) ( $r['lines'] ?? array() ) as $l ) {
			$used[ (int) $l['rank'] ] = true;
		}
		foreach ( array_keys( (array) ( $r['ranked'] ?? array() ) ) as $i ) {
			if ( ! isset( $used[ $i ] ) ) {
				return (int) $i;
			}
		}
		return null;
	}

	/**
	 * Pick another winner: the standing line gets its reason, and a line is
	 * appended for next_candidate() — or, for a kind whose ranked grows (by
	 * hand), for the typed $next_name, appended to ranked too.
	 *
	 * @param array       $r         Record.
	 * @param string      $reason    Why (needed).
	 * @param string      $at        UTC.
	 * @param string      $by        Who.
	 * @param string|null $next_name The typed next winner (by hand only).
	 * @return array{error: string, record: array}
	 */
	public static function set_aside( array $r, $reason, $at, $by, $next_name = null ) {
		$refuse = function ( $why ) use ( $r ) {
			return array(
				'error'  => $why,
				'record' => $r,
			);
		};
		$reason = trim( (string) $reason );
		if ( '' === $reason ) {
			return $refuse( __( 'Say why another winner is picked.', 'fishotel-misc-plugin' ) );
		}
		$standing = null;
		foreach ( (array) ( $r['lines'] ?? array() ) as $i => $l ) {
			if ( ! self::aside( $l ) ) {
				$standing = $i;
			}
		}
		if ( null === $standing ) {
			return $refuse( __( 'No winner is standing, so there is nobody to set aside.', 'fishotel-misc-plugin' ) );
		}
		if ( null !== $next_name ) {
			$next_name = trim( (string) $next_name );
			if ( '' === $next_name ) {
				return $refuse( __( 'Type the name of the next winner.', 'fishotel-misc-plugin' ) );
			}
			$r['ranked'][] = array(
				'name' => $next_name,
				'note' => '',
			);
			$rank          = count( $r['ranked'] ) - 1;
		} else {
			$rank = self::next_candidate( $r );
			if ( null === $rank ) {
				return $refuse( __( 'Nobody is left to pick.', 'fishotel-misc-plugin' ) );
			}
		}
		$r['lines'][ $standing ]['reason']       = $reason;
		$r['lines'][ $standing ]['set_aside_at'] = (string) $at;
		$r['lines'][ $standing ]['set_aside_by'] = (string) $by;
		$r['lines'][]                            = self::line( count( $r['lines'] ) + 1, $r['ranked'][ $rank ]['name'], $rank, $at, $by );
		return array(
			'error'  => '',
			'record' => $r,
		);
	}

	/**
	 * Whether $new only adds to $old: v, contest, kind, decided_at, by,
	 * proof and counts identical; old ranked a prefix of new ranked (an
	 * appended row is { name, note } with a name); every old line unchanged
	 * except an empty reason filled (not spaces only) with set_aside_at /
	 * set_aside_by; new lines only appended, numbered on, each naming its
	 * own ranked row, no row picked twice; and after the change EXACTLY one
	 * line standing — so an update can never add a second winner, nor
	 * set the winner aside without the next one, nor re-pick a row.
	 *
	 * @param array $old Stored record.
	 * @param mixed $new Proposed record.
	 * @return bool
	 */
	public static function only_adds( array $old, $new ) {
		if ( ! is_array( $new ) || array_keys( $old ) !== array_keys( $new ) ) {
			return false;
		}
		foreach ( array( 'v', 'contest', 'kind', 'decided_at', 'by', 'proof', 'counts' ) as $k ) {
			if ( ! array_key_exists( $k, $old ) || $old[ $k ] !== $new[ $k ] ) {
				return false;
			}
		}
		$or = (array) $old['ranked'];
		$nr = $new['ranked'];
		$ol = (array) $old['lines'];
		$nl = $new['lines'];
		if ( ! is_array( $nr ) || ! is_array( $nl ) || array_values( $nr ) !== $nr || array_values( $nl ) !== $nl || count( $nr ) < count( $or ) || count( $nl ) < count( $ol ) ) {
			return false;
		}
		foreach ( $or as $i => $row ) {
			if ( $row !== $nr[ $i ] ) {
				return false;
			}
		}
		foreach ( array_slice( $nr, count( $or ) ) as $row ) {
			if ( ! is_array( $row ) || array( 'name', 'note' ) !== array_keys( $row ) || ! is_string( $row['name'] ) || ! is_string( $row['note'] ) || '' === trim( $row['name'] ) ) {
				return false;
			}
		}
		$filled = array( 'reason', 'set_aside_at', 'set_aside_by' );
		foreach ( $ol as $i => $line ) {
			$n = $nl[ $i ];
			if ( ! is_array( $line ) || ! is_array( $n ) || array_keys( $line ) !== array_keys( $n ) ) {
				return false;
			}
			foreach ( $line as $k => $v ) {
				if ( ! in_array( $k, $filled, true ) && $v !== $n[ $k ] ) {
					return false;
				}
			}
			if ( self::aside( $line ) || ! self::aside( $n ) ) {
				// Already set aside, or still standing: nothing of it may change.
				foreach ( $filled as $k ) {
					if ( $line[ $k ] !== $n[ $k ] ) {
						return false;
					}
				}
			}
		}
		return self::lines_ok( $nr, $nl );
	}
}
