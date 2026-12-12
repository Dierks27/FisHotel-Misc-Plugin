<?php
/**
 * The drawing rules (pure: no database, no WordPress call but text
 * cleaning). A wheel is the old option's shape plus a history:
 *
 *   entries  [ { name, entries } ]       who is on the wheel ("Name, 2")
 *   result   { winner, total, time }     the winner standing now (or null)
 *   history  [ { winner, total, time, by, entrants, reason, set_aside_at, set_aside_by } ]
 *
 * Every spin appends one history line and never replaces one. "Pick
 * another winner" marks the standing winner's line with a reason and
 * clears `result`; the next spin draws among the people who have not won
 * yet (random_int over their entries: every remaining entry one equal
 * chance). A stored option from the old plugin ({entries, result}, no
 * history) reads with its result as history line 1.
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Wheel
 */
class Wheel {

	/**
	 * A screen name as the old plugin cleaned it (24 characters).
	 *
	 * @param mixed $n Name.
	 * @return string
	 */
	public static function clean_name( $n ) {
		return self::clean_text( $n, 24 );
	}

	/**
	 * One line of plain text, cut to $max characters.
	 *
	 * @param mixed $t   Text.
	 * @param int   $max Characters.
	 * @return string
	 */
	public static function clean_text( $t, $max ) {
		$t = sanitize_text_field( is_scalar( $t ) ? (string) $t : '' );
		$t = (string) preg_replace( '/\s+/u', ' ', trim( $t ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $t, 0, $max ) : substr( $t, 0, $max );
	}

	/**
	 * "Name, 2" lines → entrants (1 by default, at most 10), as before. The
	 * same name typed twice (in any capitals) is one person: the entries
	 * are added up under the first spelling, still at most 10.
	 *
	 * @param string $text Lines.
	 * @return array
	 */
	public static function parse_entries( $text ) {
		$out = array();
		$at  = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			$n = 1;
			if ( preg_match( '/^(.*?)\s*,\s*(\d{1,2})$/u', $line, $m ) ) {
				$line = $m[1];
				$n    = (int) $m[2];
			}
			$name = self::clean_name( $line );
			if ( '' === $name ) {
				continue;
			}
			$n = max( 1, min( 10, $n ) );
			$k = self::key( $name );
			if ( isset( $at[ $k ] ) ) {
				$out[ $at[ $k ] ]['entries'] = min( 10, $out[ $at[ $k ] ]['entries'] + $n );
				continue;
			}
			$at[ $k ] = count( $out );
			$out[]    = array(
				'name'    => $name,
				'entries' => $n,
			);
		}
		return $out;
	}

	/**
	 * Entrants back as the lines the owner typed.
	 *
	 * @param array $entries Entrants.
	 * @return string
	 */
	public static function entries_text( array $entries ) {
		$txt = '';
		foreach ( $entries as $e ) {
			$txt .= $e['name'] . ( $e['entries'] > 1 ? ', ' . $e['entries'] : '' ) . "\n";
		}
		return $txt;
	}

	/**
	 * Total entries.
	 *
	 * @param array $entries Entrants.
	 * @return int
	 */
	public static function total( array $entries ) {
		$n = 0;
		foreach ( $entries as $e ) {
			$n += (int) ( $e['entries'] ?? 0 );
		}
		return $n;
	}

	/**
	 * A stored wheel in the full shape (an old one gets its history).
	 *
	 * @param mixed $stored The option.
	 * @return array
	 */
	public static function normalize( $stored ) {
		$w       = is_array( $stored ) ? $stored : array();
		$entries = array();
		foreach ( (array) ( $w['entries'] ?? array() ) as $e ) {
			if ( is_array( $e ) && isset( $e['name'] ) && '' !== (string) $e['name'] ) {
				$entries[] = array(
					'name'    => (string) $e['name'],
					'entries' => max( 1, (int) ( $e['entries'] ?? 1 ) ),
				);
			}
		}
		$result = null;
		if ( isset( $w['result'] ) && is_array( $w['result'] ) && isset( $w['result']['winner'] ) ) {
			$result = array(
				'winner' => (string) $w['result']['winner'],
				'total'  => (int) ( $w['result']['total'] ?? 0 ),
				'time'   => (string) ( $w['result']['time'] ?? '' ),
			);
		}
		if ( array_key_exists( 'history', $w ) && is_array( $w['history'] ) ) {
			$history = array();
			foreach ( $w['history'] as $h ) {
				if ( is_array( $h ) && isset( $h['winner'] ) ) {
					$history[] = self::line( $h );
				}
			}
		} else {
			$history = array();
		}
		// A winner standing that the history never got becomes the next
		// line, so it is on record and is not drawn again: the old plugin's
		// single result (its line 1), or a spin the old plugin made while it
		// was switched back on.
		if ( $result ) {
			$last = $history ? $history[ count( $history ) - 1 ] : null;
			if ( ! $last || '' !== $last['reason'] || self::key( $last['winner'] ) !== self::key( $result['winner'] ) ) {
				$history[] = self::line(
					array(
						'winner'   => $result['winner'],
						'total'    => $result['total'],
						'time'     => $result['time'],
						'entrants' => $entries,
					)
				);
			}
		}
		return array(
			'entries' => $entries,
			'result'  => $result,
			'history' => $history,
		);
	}

	/**
	 * One history line in full shape.
	 *
	 * @param array $h Line.
	 * @return array
	 */
	private static function line( array $h ) {
		return array(
			'winner'       => (string) $h['winner'],
			'total'        => (int) ( $h['total'] ?? 0 ),
			'time'         => (string) ( $h['time'] ?? '' ),
			'by'           => (string) ( $h['by'] ?? '' ),
			'entrants'     => array_values( (array) ( $h['entrants'] ?? array() ) ),
			'reason'       => (string) ( $h['reason'] ?? '' ),
			'set_aside_at' => (string) ( $h['set_aside_at'] ?? '' ),
			'set_aside_by' => (string) ( $h['set_aside_by'] ?? '' ),
		);
	}

	/**
	 * A name as compared (letter case and spaces do not make a new person).
	 *
	 * @param string $name Name.
	 * @return string
	 */
	public static function key( $name ) {
		$name = trim( (string) preg_replace( '/\s+/u', ' ', (string) $name ) );
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name ) : strtolower( $name );
	}

	/**
	 * The entrants who have not won yet.
	 *
	 * @param array $w Wheel (normalized).
	 * @return array
	 */
	public static function eligible( array $w ) {
		$won = array();
		foreach ( $w['history'] as $h ) {
			$won[ self::key( $h['winner'] ) ] = true;
		}
		$out = array();
		foreach ( $w['entries'] as $e ) {
			if ( ! isset( $won[ self::key( $e['name'] ) ] ) ) {
				$out[] = $e;
			}
		}
		return $out;
	}

	/**
	 * Draw a winner among the people who have not won.
	 *
	 * @param array    $w    Wheel (normalized).
	 * @param callable $rng  ( min, max ) → int; random_int in use.
	 * @param string   $time Local time, Y-m-d H:i:s.
	 * @param string   $by   Who pressed Spin.
	 * @return array{error: string, wheel: array}
	 */
	public static function draw( array $w, $rng, $time, $by ) {
		if ( $w['result'] ) {
			return array( 'error' => 'fhe_done', 'wheel' => $w );
		}
		if ( ! $w['entries'] ) {
			return array( 'error' => 'fhe_empty', 'wheel' => $w );
		}
		$pool  = self::eligible( $w );
		$total = self::total( $pool );
		if ( $total < 1 ) {
			return array( 'error' => 'fhe_none_left', 'wheel' => $w );
		}
		$pick   = (int) call_user_func( $rng, 1, $total );
		$winner = null;
		foreach ( $pool as $e ) {
			$pick -= $e['entries'];
			if ( $pick <= 0 ) {
				$winner = $e['name'];
				break;
			}
		}
		if ( null === $winner ) {
			return array( 'error' => 'fhe_empty', 'wheel' => $w );
		}
		$w['result']    = array(
			'winner' => $winner,
			'total'  => $total,
			'time'   => (string) $time,
		);
		$w['history'][] = self::line(
			array(
				'winner'   => $winner,
				'total'    => $total,
				'time'     => (string) $time,
				'by'       => (string) $by,
				'entrants' => $w['entries'],
			)
		);
		return array( 'error' => '', 'wheel' => $w );
	}

	/**
	 * "Pick another winner": the standing winner keeps their line, marked
	 * with the reason; the wheel is ready to draw again.
	 *
	 * @param array  $w      Wheel (normalized).
	 * @param string $reason Why ("did not claim by …").
	 * @param string $time   Local time.
	 * @param string $by     Who.
	 * @return array{error: string, wheel: array}
	 */
	public static function set_aside( array $w, $reason, $time, $by ) {
		$reason = self::clean_text( $reason, 120 );
		if ( ! $w['result'] || ! $w['history'] ) {
			return array( 'error' => 'fhe_no_winner', 'wheel' => $w );
		}
		if ( '' === $reason ) {
			return array( 'error' => 'fhe_reason', 'wheel' => $w );
		}
		if ( self::total( self::eligible( $w ) ) < 1 ) {
			return array( 'error' => 'fhe_none_left', 'wheel' => $w );
		}
		$last = count( $w['history'] ) - 1;
		if ( '' !== (string) ( $w['history'][ $last ]['reason'] ?? '' ) || self::key( $w['history'][ $last ]['winner'] ) !== self::key( $w['result']['winner'] ) ) {
			return array( 'error' => 'fhe_no_winner', 'wheel' => $w );
		}
		$w['history'][ $last ]['reason']       = $reason;
		$w['history'][ $last ]['set_aside_at'] = (string) $time;
		$w['history'][ $last ]['set_aside_by'] = (string) $by;
		$w['result']                           = null;
		return array( 'error' => '', 'wheel' => $w );
	}

	/**
	 * A stored local time as people read it: 12-16-26 8:34 PM.
	 *
	 * @param string $time Y-m-d H:i:s.
	 * @return string
	 */
	public static function shown_time( $time ) {
		if ( ! preg_match( '/^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2})/', (string) $time, $m ) ) {
			return (string) $time;
		}
		$h    = (int) $m[2];
		$ampm = $h >= 12 ? 'PM' : 'AM';
		$h12  = 0 === $h % 12 ? 12 : $h % 12;
		return \FisHotel\Misc\Dates::us( $m[1] ) . ' ' . $h12 . ':' . $m[3] . ' ' . $ampm;
	}

	/**
	 * The history in plain lines.
	 *
	 * @param array $w Wheel (normalized, or an archived record with history).
	 * @return string[]
	 */
	public static function lines( array $w ) {
		$out = array();
		foreach ( (array) ( $w['history'] ?? array() ) as $i => $h ) {
			$total = (int) $h['total'];
			$line  = sprintf( 'Winner %d: %s, drawn %s from %d %s', $i + 1, $h['winner'], self::shown_time( $h['time'] ), $total, 1 === $total ? 'entry' : 'entries' );
			if ( '' !== (string) ( $h['reason'] ?? '' ) ) {
				$line .= ' — ' . $h['reason'];
			}
			$out[] = $line;
		}
		return $out;
	}

	/**
	 * What the public wheel page reads: the people who can still win
	 * (plus the winner standing, so the wheel can rest on them), the
	 * result, the history without who pressed and without entrant lists.
	 *
	 * @param array $w Wheel (normalized).
	 * @return array
	 */
	public static function public_view( array $w ) {
		$entries = self::eligible( $w );
		if ( $w['result'] ) {
			foreach ( $w['entries'] as $e ) {
				if ( self::key( $e['name'] ) === self::key( $w['result']['winner'] ) ) {
					$entries[] = $e;
					break;
				}
			}
			// Keep the wheel's order as typed.
			$keep    = array_map( array( self::class, 'key' ), array_column( $entries, 'name' ) );
			$entries = array_values(
				array_filter(
					$w['entries'],
					function ( $e ) use ( $keep ) {
						return in_array( Wheel::key( $e['name'] ), $keep, true );
					}
				)
			);
		}
		$history = array();
		foreach ( $w['history'] as $i => $h ) {
			$history[] = array(
				'n'      => $i + 1,
				'winner' => $h['winner'],
				'total'  => (int) $h['total'],
				'time'   => self::shown_time( $h['time'] ),
				'reason' => $h['reason'],
			);
		}
		return array(
			'entries' => $entries,
			'result'  => $w['result'],
			'history' => $history,
			'lines'   => self::lines( $w ),
			'people'  => count( $w['entries'] ),
		);
	}
}
