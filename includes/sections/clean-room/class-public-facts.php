<?php
/**
 * Public facts — PURE: what a fish page may say about a product's
 * quarantine, worked out from the Clean Room's records, as a small answer
 * that holds nothing private. Only wp-admin and cron call build(); the
 * shop page reads the stored answer (Public_Store) and never this.
 *
 * In this shop "cleared" is the MOVE from a QT (Spa) tank into an
 * observation (Clean Room) tank — about day 15 — and the 28 days end on the
 * group's SALE date (its own, else its fish order's "Goes on sale"). So:
 *
 *   released     every counted group moved into observation on a day after
 *                its check-in, has stayed in clean water since, and its sale
 *                date has come, is not before the cleared date and is at
 *                least 28 days after its check-in; and the shop's stock is
 *                not above the free fish of those groups;
 *   observation  (Coming Soon products only) the same move, the release is
 *                the product's Coming Soon moment, which is ahead, at most
 *                14 days away and at least 28 days after every check-in;
 *   in_quarantine every counted group is in a QT tank now;
 *   waiting      a group is known not to be released yet (its sale date is
 *                ahead, or it has none and checked in fewer than 28 days
 *                ago), or a Coming Soon product's record does not agree;
 *   mixed        anything the records cannot vouch for.
 *
 * The answer is built key by key in answer() and nowhere else: a state
 * word, four dates (Y-m-d or null) and, around them, 'all', 'sizes' and
 * 'unsized'. Tank paths, numbers, counts, suppliers, notes, reasons and
 * ids never go in. The reasons (why() — what the product's Clean Room box
 * says) are a second return value that is never stored.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Public_Facts
 */
class Public_Facts {

	/**
	 * The five state words.
	 */
	const RELEASED      = 'released';
	const OBSERVATION   = 'observation';
	const IN_QUARANTINE = 'in_quarantine';
	const WAITING       = 'waiting';
	const MIXED         = 'mixed';
	const STATES        = array( self::RELEASED, self::OBSERVATION, self::IN_QUARANTINE, self::WAITING, self::MIXED );

	/**
	 * The keys of an answer, in order — the allow-list.
	 */
	const ANSWER_KEYS = array( 'state', 'checkin_from', 'checkin_to', 'release_from', 'release_to' );

	/**
	 * The keys of a product's facts, in order.
	 */
	const FACTS_KEYS = array( 'all', 'sizes', 'unsized' );

	/**
	 * The full stay, in days: a release at least this long after check-in.
	 * One number, not a setting (filter fishotel_cleanroom_public_facts_days).
	 */
	const DAYS = 28;

	/**
	 * The owner's decision 1 of 0.46.36: the customers' "full 28 days"
	 * counts from the day QT STARTED when it started later than the fish
	 * arrived (it only ever makes the page stricter). False = from the
	 * Received day, as before 0.46.36. Flip it here; full_base() is the one
	 * place that reads it (judge() and Line_Dates::group()).
	 *
	 * @var bool
	 */
	const FULL_FROM_QT_START = true;

	/**
	 * A Coming Soon release at most this many days ahead may say
	 * "In Observation".
	 */
	const WINDOW_DAYS = 14;

	/**
	 * This many open groups or more for one product: no answer (the store
	 * reads at most this many, so some could be missing).
	 */
	const GROUP_LIMIT = 200;

	/**
	 * The kinds of a counted group (decided in this order).
	 */
	const KIND_Q = 'Q'; // In a QT tank now.
	const KIND_O = 'O'; // In observation, Coming Soon product only.
	const KIND_P = 'P'; // Not released yet.
	const KIND_R = 'R'; // Released.
	const KIND_X = 'X'; // Anything else.

	/**
	 * The product meta of the Coming Soon moment (UNIX time, UTC).
	 */
	const RELEASE_META = '_fh_release_datetime';

	/**
	 * The full stay in days (filterable, at least 1).
	 *
	 * @return int
	 */
	public static function days() {
		$days = function_exists( 'apply_filters' ) ? apply_filters( 'fishotel_cleanroom_public_facts_days', self::DAYS ) : self::DAYS;
		return max( 1, (int) $days );
	}

	/**
	 * The day the customers' full days count from (pure): the group's QT
	 * start when it is later than its Received day and FULL_FROM_QT_START is
	 * on, else the Received day. A group without a later QT start (every
	 * group checked in before 0.46.36) gives its Received day.
	 *
	 * @param array  $g       Group (qt_start_date, qt_start_late).
	 * @param string $checkin Its Received day.
	 * @return string
	 */
	public static function full_base( array $g, $checkin ) {
		if ( self::FULL_FROM_QT_START && ! empty( $g['qt_start_late'] ) && self::is_day( $g['qt_start_date'] ?? null ) && strcmp( (string) $g['qt_start_date'], (string) $checkin ) > 0 ) {
			return (string) $g['qt_start_date'];
		}
		return (string) $checkin;
	}

	/* ============================================================== */
	/*  Dates                                                          */
	/* ============================================================== */

	/**
	 * A stored day: YYYY-MM-DD and a real calendar day.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_day( $value ) {
		return Dates::is_ymd( $value );
	}

	/**
	 * A day plus some days, on the calendar (DateTimeImmutable, never a
	 * stored date turned into a time stamp).
	 *
	 * @param string $ymd  Y-m-d.
	 * @param int    $days Days (may be negative).
	 * @return string Y-m-d ('' when $ymd is no day).
	 */
	public static function add_days( $ymd, $days ) {
		if ( ! self::is_day( $ymd ) ) {
			return '';
		}
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $ymd, new \DateTimeZone( 'UTC' ) );
		if ( ! $date ) {
			return '';
		}
		return $date->modify( ( (int) $days >= 0 ? '+' : '' ) . (int) $days . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * The site day of a moment.
	 *
	 * @param int           $ts UNIX time.
	 * @param \DateTimeZone $tz Site zone.
	 * @return string Y-m-d ('' when there is none).
	 */
	public static function site_day( $ts, \DateTimeZone $tz ) {
		if ( (int) $ts <= 0 ) {
			return '';
		}
		return ( new \DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz )->format( 'Y-m-d' );
	}

	/**
	 * The site day of a stored UTC date-time ('Y-m-d H:i:s').
	 *
	 * @param string        $utc UTC date-time.
	 * @param \DateTimeZone $tz  Site zone.
	 * @return string Y-m-d ('' when it is none).
	 */
	public static function utc_day( $utc, \DateTimeZone $tz ) {
		if ( ! is_string( $utc ) || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $utc ) ) {
			return '';
		}
		try {
			return ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( $tz )->format( 'Y-m-d' );
		} catch ( \Exception $e ) {
			return '';
		}
	}

	/* ============================================================== */
	/*  The answer, key by key                                         */
	/* ============================================================== */

	/**
	 * One answer — the only place one is made. Dates are kept only on
	 * released / observation, and only when all four are days.
	 *
	 * @param string      $state        One of STATES.
	 * @param string|null $checkin_from Y-m-d.
	 * @param string|null $checkin_to   Y-m-d.
	 * @param string|null $release_from Y-m-d.
	 * @param string|null $release_to   Y-m-d.
	 * @return array{state: string, checkin_from: string|null, checkin_to: string|null, release_from: string|null, release_to: string|null}
	 */
	public static function answer( $state, $checkin_from = null, $checkin_to = null, $release_from = null, $release_to = null ) {
		$state = in_array( (string) $state, self::STATES, true ) ? (string) $state : self::MIXED;
		$dated = in_array( $state, array( self::RELEASED, self::OBSERVATION ), true );
		$days  = array( $checkin_from, $checkin_to, $release_from, $release_to );
		foreach ( $days as $day ) {
			if ( ! self::is_day( $day ) ) {
				$dated = false;
			}
		}
		if ( ! $dated && in_array( $state, array( self::RELEASED, self::OBSERVATION ), true ) ) {
			$state = self::OBSERVATION === $state ? self::WAITING : self::MIXED; // Never a dated state without its dates.
		}
		return array(
			'state'        => $state,
			'checkin_from' => $dated ? (string) $checkin_from : null,
			'checkin_to'   => $dated ? (string) $checkin_to : null,
			'release_from' => $dated ? (string) $release_from : null,
			'release_to'   => $dated ? (string) $release_to : null,
		);
	}

	/**
	 * A product's facts — the only place they are put together.
	 *
	 * @param array $all     answer().
	 * @param array $sizes   Size key => answer().
	 * @param bool  $unsized A counted group cannot be placed on a size.
	 * @return array{all: array, sizes: array, unsized: bool}
	 */
	public static function facts( array $all, array $sizes, $unsized ) {
		$out = array();
		foreach ( $sizes as $key => $answer ) {
			if ( is_string( $key ) && 1 === preg_match( '/^[a-z0-9-]+$/', $key ) && is_array( $answer ) ) {
				$out[ $key ] = self::copy_answer( $answer );
			}
		}
		return array(
			'all'     => self::copy_answer( $all ),
			'sizes'   => $out,
			'unsized' => true === $unsized,
		);
	}

	/**
	 * An answer copied through the allow-list (anything else dropped).
	 *
	 * @param array $answer An answer.
	 * @return array answer().
	 */
	private static function copy_answer( array $answer ) {
		return self::answer( $answer['state'] ?? '', $answer['checkin_from'] ?? null, $answer['checkin_to'] ?? null, $answer['release_from'] ?? null, $answer['release_to'] ?? null );
	}

	/**
	 * Stored facts read back: null unless they have the exact shape (the
	 * read side's own allow-list).
	 *
	 * @param mixed $facts What was stored.
	 * @return array|null
	 */
	public static function from_stored( $facts ) {
		if ( ! is_array( $facts ) || ! isset( $facts['all'] ) || ! is_array( $facts['all'] ) || ! in_array( $facts['all']['state'] ?? '', self::STATES, true ) ) {
			return null;
		}
		$sizes = isset( $facts['sizes'] ) && is_array( $facts['sizes'] ) ? $facts['sizes'] : array();
		foreach ( $sizes as $answer ) {
			if ( ! is_array( $answer ) || ! in_array( $answer['state'] ?? '', self::STATES, true ) ) {
				return null;
			}
		}
		return self::facts( $facts['all'], $sizes, ! empty( $facts['unsized'] ) && true === $facts['unsized'] );
	}

	/* ============================================================== */
	/*  Groups                                                         */
	/* ============================================================== */

	/**
	 * Whether a group stayed in clean water since it was cleared: no
	 * move of the whole group to a tank that is not clean after its
	 * cleared day (on the cleared day itself, only after a move into clean
	 * water). A split (part of the group moving on to a sister group) and
	 * the undo of one leave the group where it was.
	 *
	 * @param string        $cleared Y-m-d.
	 * @param array[]       $moves   The group's move events, oldest first (from_tank_id, to_tank_id,
	 *                               from_area, to_area, qty, note, event_at).
	 * @param array         $areas   Tank id => area.
	 * @param \DateTimeZone $tz      Site zone.
	 * @return bool
	 */
	public static function stayed_clean( $cleared, array $moves, array $areas, \DateTimeZone $tz ) {
		$in_clean = false;
		foreach ( Replay::sort_events( $moves ) as $move ) {
			if ( ! is_array( $move ) || 'move' !== (string) ( $move['type'] ?? 'move' ) || empty( $move['to_tank_id'] ) ) {
				continue;
			}
			$qty  = isset( $move['qty'] ) && null !== $move['qty'] ? (int) $move['qty'] : null;
			$note = (string) ( $move['note'] ?? '' );
			if ( ( null !== $qty && $qty < 0 ) || ( null !== $qty && $qty > 0 && 0 === strpos( $note, 'split to #' ) ) ) {
				continue; // A split, or its undo: this group stays put.
			}
			$day = self::utc_day( (string) ( $move['event_at'] ?? '' ), $tz );
			if ( '' === $day || strcmp( $day, (string) $cleared ) < 0 ) {
				continue; // Before it was cleared.
			}
			$clean = Replay::CLEAN_AREA === Replay::event_area( $move, 'to', $areas );
			if ( $clean ) {
				$in_clean = true;
			} elseif ( $in_clean || strcmp( $day, (string) $cleared ) > 0 ) {
				return false; // Out of clean water after it was cleared.
			}
		}
		return true;
	}

	/**
	 * Whether a move of the group on or after its cleared day went into or
	 * out of a tank whose kind of water changed AFTER that move (its
	 * building switched between Spa and clean, the tank moved to another
	 * building): the move is read with today's layout, so the records
	 * cannot say which water the fish were in then. A move that carries
	 * its own area (a temporary tank) is not in doubt.
	 *
	 * @param string        $cleared Y-m-d.
	 * @param array[]       $moves   The group's move events (event_at UTC).
	 * @param array         $relaid  Tank id => UTC 'Y-m-d H:i:s' of its last change (Public_Store::relaid()).
	 * @param \DateTimeZone $tz      Site zone.
	 * @return bool
	 */
	public static function relaid_since( $cleared, array $moves, array $relaid, \DateTimeZone $tz ) {
		if ( ! $relaid ) {
			return false;
		}
		foreach ( $moves as $move ) {
			if ( ! is_array( $move ) || 'move' !== (string) ( $move['type'] ?? 'move' ) ) {
				continue;
			}
			$at  = (string) ( $move['event_at'] ?? '' );
			$day = self::utc_day( $at, $tz );
			if ( '' === $day || strcmp( $day, (string) $cleared ) < 0 ) {
				continue;
			}
			foreach ( array( 'from', 'to' ) as $side ) {
				$tank = (int) ( $move[ $side . '_tank_id' ] ?? 0 );
				if ( $tank > 0 && empty( $move[ $side . '_area' ] ) && isset( $relaid[ $tank ] ) && strcmp( (string) $relaid[ $tank ], $at ) > 0 ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * One counted group judged: its kind and, unless released / in
	 * observation, why (a reason code with its dates — admin words only).
	 *
	 * @param array $g   Group: status, checkin_date, cleared_date, sale_ready_date (effective), clean (bool),
	 *                   stayed (bool), named (bool).
	 * @param array $ctx today, days, cs (bool), moment_day (Y-m-d|''), window_end (Y-m-d).
	 * @return array{kind: string, reason: string, data: array}
	 */
	public static function judge( array $g, array $ctx ) {
		$today   = (string) $ctx['today'];
		$days    = max( 1, (int) $ctx['days'] );
		$cs      = ! empty( $ctx['cs'] );
		$m       = (string) ( $ctx['moment_day'] ?? '' );
		$checkin = self::is_day( $g['checkin_date'] ?? null ) ? (string) $g['checkin_date'] : '';
		$cleared = self::is_day( $g['cleared_date'] ?? null ) ? (string) $g['cleared_date'] : '';
		$rd      = self::is_day( $g['sale_ready_date'] ?? null ) ? (string) $g['sale_ready_date'] : '';
		$named   = ! empty( $g['named'] );
		$base    = self::full_base( $g, $checkin ); // The full days count from here (QT start when later; decision 1).
		$out     = static function ( $kind, $reason = '', array $data = array() ) {
			return array(
				'kind'   => $kind,
				'reason' => $reason,
				'data'   => $data,
			);
		};

		// 1. In a QT tank now.
		if ( empty( $g['clean'] ) ) {
			return $out( self::KIND_Q, 'qt_tank' );
		}

		// Moved into observation: cleared, check-in known, cleared after the check-in day, not after today, stayed in clean water.
		$why_not = '';
		$data    = array();
		if ( '' === $checkin ) {
			$why_not = 'checkin_unknown';
		} elseif ( 'cleared' !== (string) ( $g['status'] ?? '' ) ) {
			$why_not = 'not_cleared';
		} elseif ( '' === $cleared ) {
			$why_not = 'cleared_no_date';
		} elseif ( $cleared === $checkin ) {
			$why_not = 'cleared_checkin_day';
			$data    = array( 'checkin' => $checkin );
		} elseif ( strcmp( $cleared, $checkin ) < 0 ) {
			$why_not = 'cleared_before_checkin';
			$data    = array(
				'cleared' => $cleared,
				'checkin' => $checkin,
			);
		} elseif ( strcmp( $cleared, $today ) > 0 ) {
			$why_not = 'cleared_future';
			$data    = array( 'cleared' => $cleared );
		} elseif ( empty( $g['stayed'] ) ) {
			$why_not = 'went_back';
		} elseif ( ! empty( $g['relaid'] ) ) {
			$why_not = 'relaid';
		}
		$moved = '' === $why_not;
		if ( $named ) {
			$why_not = 'named';
			$data    = array();
		}

		// 2. In observation (Coming Soon product only) — only for a group that was in the Clean Room by the day
		// the 14-day window opened (the moment less WINDOW_DAYS): the panel then switches on that day, one a
		// customer can work out from the countdown, never on the day the fish moved (a staff day).
		if ( $cs ) {
			$release = '' !== $rd ? $rd : $m;
			$opens   = '' !== $m ? self::add_days( $m, -self::WINDOW_DAYS ) : '';
			if ( $moved && ! $named && '' !== $m && ( '' === $rd || $rd === $m ) && strcmp( $m, $today ) >= 0 && strcmp( $m, (string) $ctx['window_end'] ) <= 0 && strcmp( $m, self::add_days( $base, $days ) ) >= 0 && strcmp( $cleared, $opens ) <= 0 ) {
				return $out( self::KIND_O, 'observation' );
			}
			// 3. A Coming Soon product: in clean water and not in observation is not released yet.
			if ( '' !== $why_not ) {
				return $out( self::KIND_P, $why_not, $data );
			}
			if ( '' !== $rd && $rd !== $m ) {
				return $out(
					self::KIND_P,
					'cs_differ',
					array(
						'sale'   => $rd,
						'moment' => $m,
					)
				);
			}
			if ( strcmp( $m, (string) $ctx['window_end'] ) > 0 ) {
				return $out( self::KIND_P, 'cs_far', array( 'moment' => $m ) );
			}
			if ( strcmp( $m, self::add_days( $base, $days ) ) >= 0 && strcmp( $cleared, $opens ) > 0 ) {
				return $out(
					self::KIND_P,
					'cs_moved_late',
					array(
						'cleared' => $cleared,
						'moment'  => $m,
					)
				);
			}
			return $out(
				self::KIND_P,
				'cs_short',
				array(
					'moment'  => $release,
					'checkin' => $checkin,
				)
			);
		}

		// 3. Not released yet: the sale date ahead, or none and checked in fewer than N days ago — whatever else.
		if ( '' !== $rd && strcmp( $rd, $today ) > 0 ) {
			return $out( self::KIND_P, 'not_released', array( 'sale' => $rd ) );
		}
		if ( '' === $rd && '' !== $checkin && strcmp( $today, self::add_days( $base, $days ) ) < 0 ) {
			return $out( self::KIND_P, 'not_released_new', array( 'checkin' => $checkin ) );
		}

		// 4. Released (never the name-match group).
		if ( '' !== $why_not ) {
			return $out( self::KIND_X, $why_not, $data );
		}
		// A group that moved into the Clean Room AFTER the day customers were told (its ready-to-ship day, or
		// with none, the end of the full stay): it shows exactly as it did in the Spa — no box — until a new
		// ready-to-ship day comes. Otherwise a box would appear on the move day itself, and anyone who looks
		// every day could work out the Clean Room day (a staff day: the owner's "wiggle room").
		if ( '' === $rd ) {
			if ( strcmp( $cleared, self::add_days( $base, $days ) ) > 0 ) {
				return $out(
					self::KIND_P,
					'moved_late_no_sale',
					array(
						'cleared' => $cleared,
						'checkin' => $checkin,
					)
				);
			}
			return $out( self::KIND_X, 'no_sale_old', array( 'checkin' => $checkin ) );
		}
		if ( strcmp( $rd, $cleared ) < 0 ) {
			return $out(
				self::KIND_P,
				'sale_before_cleared',
				array(
					'sale'    => $rd,
					'cleared' => $cleared,
				)
			);
		}
		if ( strcmp( $rd, self::add_days( $base, $days ) ) < 0 ) {
			return $out(
				self::KIND_X,
				'short',
				array(
					'sale'    => $rd,
					'checkin' => $checkin,
				)
			);
		}
		return $out( self::KIND_R, 'released' );
	}

	/**
	 * The state of a set of judged groups, first match wins.
	 *
	 * @param array[]  $set   Judged groups: kind, reason, data, free, checkin, release.
	 * @param int|null $stock The shop's stock for the set (null = not counted).
	 * @param array    $ctx   cs, moment_day, reserve.
	 * @return array{answer: array, why: array{reason: string, data: array}}
	 */
	public static function state( array $set, $stock, array $ctx ) {
		$kinds  = array_column( $set, 'kind' );
		$covers = static function ( array $groups ) use ( $stock ) {
			return null !== $stock && (int) $stock <= array_sum( array_column( $groups, 'free' ) );
		};
		$first  = static function ( $kind ) use ( $set ) {
			foreach ( $set as $g ) {
				if ( $kind === $g['kind'] ) {
					return array(
						'reason' => $g['reason'],
						'data'   => $g['data'],
					);
				}
			}
			return null;
		};
		$stock_why = array(
			'reason' => null === $stock ? 'stock_unknown' : 'stock_above',
			'data'   => array(),
		);
		$span      = static function ( array $groups, $key ) {
			$days = array_values( array_filter( array_column( $groups, $key ), array( self::class, 'is_day' ) ) );
			sort( $days );
			return $days ? array( $days[0], $days[ count( $days ) - 1 ] ) : array( null, null );
		};

		// 1. Every group in a QT tank.
		if ( count( array_keys( $kinds, self::KIND_Q, true ) ) === count( $kinds ) ) {
			return array(
				'answer' => self::answer( self::IN_QUARANTINE ),
				'why'    => array(
					'reason' => 'qt_tank',
					'data'   => array(),
				),
			);
		}

		// 2. A Coming Soon product: every group in observation and the stock covered, else waiting.
		if ( ! empty( $ctx['cs'] ) ) {
			if ( count( array_keys( $kinds, self::KIND_O, true ) ) === count( $kinds ) ) {
				if ( empty( $ctx['reserve'] ) ) {
					return array(
						'answer' => self::answer( self::WAITING ),
						'why'    => array(
							'reason' => 'reserve_off',
							'data'   => array(),
						),
					);
				}
				if ( $covers( $set ) ) {
					list( $in_from, $in_to ) = $span( $set, 'checkin' );
					$m                       = (string) $ctx['moment_day'];
					return array(
						'answer' => self::answer( self::OBSERVATION, $in_from, $in_to, $m, $m ),
						'why'    => array(
							'reason' => 'observation',
							'data'   => array(),
						),
					);
				}
				return array(
					'answer' => self::answer( self::WAITING ),
					'why'    => $stock_why,
				);
			}
			$why = null;
			foreach ( array( self::KIND_P, self::KIND_X, self::KIND_Q ) as $kind ) {
				$why = null === $why ? $first( $kind ) : $why;
			}
			return array(
				'answer' => self::answer( self::WAITING ),
				'why'    => $why,
			);
		}

		// 3. Released groups, the rest only in QT tanks or not released yet, the released ones covering the stock.
		$released = array_values(
			array_filter(
				$set,
				static function ( $g ) {
					return self::KIND_R === $g['kind'];
				}
			)
		);
		$others   = array_diff( $kinds, array( self::KIND_R, self::KIND_Q, self::KIND_P ) );
		if ( $released && ! $others ) {
			if ( empty( $ctx['reserve'] ) ) {
				$why = array(
					'reason' => 'reserve_off',
					'data'   => array(),
				);
			} elseif ( $covers( $released ) ) {
				list( $in_from, $in_to ) = $span( $released, 'checkin' );
				list( $rd_from, $rd_to ) = $span( $released, 'release' );
				return array(
					'answer' => self::answer( self::RELEASED, $in_from, $in_to, $rd_from, $rd_to ),
					'why'    => array(
						'reason' => 'released',
						'data'   => array(),
					),
				);
			} else {
				$why = $stock_why;
			}
		}

		// 4. Any group not released yet.
		$p = $first( self::KIND_P );
		if ( null !== $p ) {
			return array(
				'answer' => self::answer( self::WAITING ),
				'why'    => $p,
			);
		}

		// 5. Anything else.
		$x = $first( self::KIND_X );
		return array(
			'answer' => self::answer( self::MIXED ),
			'why'    => null !== $x ? $x : ( isset( $why ) ? $why : $stock_why ),
		);
	}

	/* ============================================================== */
	/*  A product                                                      */
	/* ============================================================== */

	/**
	 * A product's public facts from its records (pure).
	 *
	 * @param array $in {
	 *     @type string        $today     Site day (Y-m-d).
	 *     @type int           $now       UNIX time.
	 *     @type \DateTimeZone $tz        Site zone.
	 *     @type int           $moment    The product's Coming Soon moment (0 = none).
	 *     @type array[]       $stays     The product's stays (hydrated; closed ones are skipped).
	 *     @type array[]       $named     Open stays with no product and the product's exact name.
	 *     @type int[]         $clean_ids Stay ids in clean water now (Feeding::clean_stays()).
	 *     @type array         $moves     Stay id => its move events.
	 *     @type array         $areas     Tank id => area (Store::tank_areas()).
	 *     @type array         $counts    Stay id => { qty } held (Reserve_Shop::ensure()).
	 *     @type bool          $reserve   Whether held fish are known (the Reserve tick).
	 *     @type array         $stock     { all: int|null, sizes: { key: int|null } }.
	 *     @type string[]      $size_keys The size keys of the product's variations (empty: one size).
	 *     @type int           $days      The full stay (days()).
	 * }
	 * @return array{facts: array|null, why: array}
	 */
	public static function build( array $in ) {
		$today = (string) ( $in['today'] ?? '' );
		$tz    = isset( $in['tz'] ) && $in['tz'] instanceof \DateTimeZone ? $in['tz'] : new \DateTimeZone( 'UTC' );
		$now   = (int) ( $in['now'] ?? 0 );
		$days  = max( 1, (int) ( $in['days'] ?? self::DAYS ) );
		$none  = array(
			'facts' => null,
			'why'   => array(
				'none'   => true,
				'moment' => (int) ( $in['moment'] ?? 0 ),
			),
		);
		if ( ! self::is_day( $today ) ) {
			return $none;
		}

		$moment = (int) ( $in['moment'] ?? 0 );
		$cs     = $moment > $now;
		$ctx    = array(
			'today'      => $today,
			'days'       => $days,
			'cs'         => $cs,
			'moment_day' => $cs ? self::site_day( $moment, $tz ) : '',
			'window_end' => self::add_days( $today, self::WINDOW_DAYS ),
			'reserve'    => ! empty( $in['reserve'] ),
		);

		$clean_ids = array_flip( array_map( 'intval', (array) ( $in['clean_ids'] ?? array() ) ) );
		$moves     = (array) ( $in['moves'] ?? array() );
		$areas     = (array) ( $in['areas'] ?? array() );
		$relaid    = (array) ( $in['relaid'] ?? array() );
		$counts    = (array) ( $in['counts'] ?? array() );
		$size_keys = array_values( array_unique( array_filter( array_map( array( Sizes::class, 'slug' ), (array) ( $in['size_keys'] ?? array() ) ), 'strlen' ) ) );
		$sized     = (bool) $size_keys;

		$open = array();
		foreach ( array( 'stays' => false, 'named' => true ) as $source => $named ) {
			foreach ( (array) ( $in[ $source ] ?? array() ) as $stay ) {
				if ( is_array( $stay ) && 'closed' !== (string) ( $stay['status'] ?? '' ) ) {
					$stay['named'] = $named;
					$open[]        = $stay;
				}
			}
		}
		if ( count( $open ) >= self::GROUP_LIMIT ) { // The store reads at most 200: at 200 some may be missing.
			$none['why']['none_reason'] = 'too_many';
			return $none;
		}

		$groups  = array();
		$unsized = false;
		$labels  = array();
		foreach ( $open as $stay ) {
			$id   = (int) ( $stay['id'] ?? 0 );
			$live = (int) ( $stay['qty_live'] ?? 0 );
			$free = $ctx['reserve'] ? Reserve::free( $stay, $counts ) : $live;
			if ( $free <= 0 ) {
				continue; // Every fish is held (or none is alive): it lends nothing.
			}
			$cleared = self::is_day( $stay['cleared_date'] ?? null ) ? (string) $stay['cleared_date'] : '';
			$clean   = isset( $clean_ids[ $id ] );
			$g       = array(
				'status'          => (string) ( $stay['status'] ?? '' ),
				'checkin_date'    => $stay['checkin_date'] ?? null,
				'cleared_date'    => $cleared,
				'sale_ready_date' => $stay['sale_ready_date'] ?? null,
				'qt_start_date'   => $stay['qt_start_date'] ?? null,
				'qt_start_late'   => ! empty( $stay['qt_start_late'] ),
				'clean'           => $clean,
				'stayed'          => $clean && '' !== $cleared && self::stayed_clean( $cleared, (array) ( $moves[ $id ] ?? array() ), $areas, $tz ),
				'relaid'          => '' !== $cleared && self::relaid_since( $cleared, (array) ( $moves[ $id ] ?? array() ), $relaid, $tz ),
				'named'           => ! empty( $stay['named'] ),
			);
			$judged  = self::judge( $g, $ctx );
			if ( ! $ctx['reserve'] && in_array( $judged['kind'], array( self::KIND_R, self::KIND_O ), true ) ) {
				$judged = array(
					'kind'   => self::KIND_X,
					'reason' => 'reserve_off',
					'data'   => array(),
				);
			}
			$key = Sizes::slug( (string) ( $stay['size_slug'] ?? '' ) );
			if ( $sized && ( '' === $key || ! in_array( $key, $size_keys, true ) ) ) {
				$unsized = true;
				$key     = '';
			} elseif ( $sized && ! isset( $labels[ $key ] ) ) {
				$label          = trim( (string) ( $stay['size_label'] ?? '' ) );
				$labels[ $key ] = '' !== $label ? $label : $key;
			}
			$groups[] = array_merge(
				$judged,
				array(
					'free'    => $free,
					'key'     => $sized ? $key : '',
					'checkin' => self::is_day( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : null,
					'release' => self::KIND_O === $judged['kind'] ? $ctx['moment_day'] : ( self::is_day( $stay['sale_ready_date'] ?? null ) ? (string) $stay['sale_ready_date'] : null ),
				)
			);
		}
		if ( ! $groups ) {
			$none['why']['none_reason'] = $open ? 'all_held' : 'no_record';
			return $none;
		}

		$stock = isset( $in['stock'] ) && is_array( $in['stock'] ) ? $in['stock'] : array();
		$all   = self::state( $groups, self::stock_number( $stock['all'] ?? null ), $ctx );

		$sizes = array();
		$whys  = array();
		foreach ( $size_keys as $key ) {
			$set = array_values(
				array_filter(
					$groups,
					static function ( $g ) use ( $key ) {
						return $key === $g['key'];
					}
				)
			);
			if ( ! $set ) {
				continue;
			}
			$stock_sizes   = isset( $stock['sizes'] ) && is_array( $stock['sizes'] ) ? $stock['sizes'] : array();
			$one           = self::state( $set, self::stock_number( $stock_sizes[ $key ] ?? null ), $ctx );
			$sizes[ $key ] = $one['answer'];
			$whys[ $key ]  = $one['why'];
		}

		return array(
			'facts' => self::facts( $all['answer'], $sizes, $sized && $unsized ),
			'why'   => array(
				'none'    => false,
				'all'     => $all['why'],
				'sizes'   => $whys,
				'labels'  => $labels,
				'moment'  => $moment,
				'cs'      => $cs,
				'groups'  => self::sale_days( $groups ),
				'unsized' => $sized && $unsized,
			),
		);
	}

	/**
	 * A stock number, or null when the shop does not count one.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	private static function stock_number( $value ) {
		return null === $value || ! is_numeric( $value ) ? null : (int) $value;
	}

	/**
	 * The sale days of the counted groups (admin words: "were on different days").
	 *
	 * @param array[] $groups Groups.
	 * @return string[]
	 */
	private static function sale_days( array $groups ) {
		$out = array();
		foreach ( $groups as $g ) {
			if ( self::KIND_O !== $g['kind'] && self::is_day( $g['release'] ) ) {
				$out[] = (string) $g['release'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/* ============================================================== */
	/*  What the product's Clean Room box says (wp-admin only)         */
	/* ============================================================== */

	/**
	 * A moment as the owner reads it: "Sat 12-05-26 9:00 AM".
	 *
	 * @param int           $ts      UNIX time.
	 * @param \DateTimeZone $tz      Site zone.
	 * @param bool          $weekday With the weekday.
	 * @return string
	 */
	public static function moment_words( $ts, \DateTimeZone $tz, $weekday = true ) {
		if ( (int) $ts <= 0 ) {
			return '';
		}
		$at = ( new \DateTimeImmutable( '@' . (int) $ts ) )->setTimezone( $tz );
		return trim( ( $weekday ? $at->format( 'D' ) . ' ' : '' ) . Dates::day( (int) $ts, $tz ) . ' ' . $at->format( 'g:i A' ) );
	}

	/**
	 * A reason in plain words (no capital, no full stop).
	 *
	 * @param string $reason Code.
	 * @param array  $data   Its dates.
	 * @param int    $days   The full stay.
	 * @return string
	 */
	public static function reason_words( $reason, array $data, $days = self::DAYS ) {
		$d = static function ( $key ) use ( $data ) {
			return Dates::us( (string) ( $data[ $key ] ?? '' ) );
		};
		switch ( (string) $reason ) {
			case 'qt_tank':
				return __( 'a group of this fish is still in QT (a Spa tank)', 'fishotel-misc-plugin' );
			case 'named':
				return __( 'a group with this name has no product (link it on the Fish groups tab)', 'fishotel-misc-plugin' );
			case 'checkin_unknown':
				return __( 'the Received day of a group is not known', 'fishotel-misc-plugin' );
			case 'not_cleared':
				return __( 'a group in a Clean Room tank is not marked Finished QT', 'fishotel-misc-plugin' );
			case 'cleared_no_date':
				return __( 'a group is marked Finished QT with no date', 'fishotel-misc-plugin' );
			case 'cleared_checkin_day':
				/* translators: %s: date */
				return sprintf( __( 'a group finished QT on the day it was received (%s)', 'fishotel-misc-plugin' ), $d( 'checkin' ) );
			case 'cleared_before_checkin':
				/* translators: 1: cleared date, 2: check-in date */
				return sprintf( __( 'a Finished QT day (%1$s) is before its Received day (%2$s)', 'fishotel-misc-plugin' ), $d( 'cleared' ), $d( 'checkin' ) );
			case 'cleared_future':
				/* translators: %s: date */
				return sprintf( __( 'a Finished QT day (%s) is in the future', 'fishotel-misc-plugin' ), $d( 'cleared' ) );
			case 'went_back':
				return __( 'a group went back to a QT (Spa) tank after it finished QT', 'fishotel-misc-plugin' );
			case 'relaid':
				return __( 'a tank a group was in after it finished QT has since been switched between QT and clean, so the records cannot say which water the fish were in', 'fishotel-misc-plugin' );
			case 'sale_before_cleared':
				/* translators: 1: sale date, 2: cleared date */
				return sprintf( __( 'the Ready to ship day %1$s is before the Finished QT day (%2$s)', 'fishotel-misc-plugin' ), $d( 'sale' ), $d( 'cleared' ) );
			case 'short':
				/* translators: 1: sale date, 2: days, 3: check-in date */
				return sprintf( __( 'the Ready to ship day %1$s is fewer than %2$d days after Received (%3$s)', 'fishotel-misc-plugin' ), $d( 'sale' ), (int) $days, $d( 'checkin' ) );
			case 'moved_late_no_sale':
				/* translators: 1: the day it moved into the Clean Room, 2: days, 3: check-in date */
				return sprintf( __( 'no Ready to ship day is set and the fish moved into the Clean Room on %1$s, more than %2$d days after Received (%3$s)', 'fishotel-misc-plugin' ), $d( 'cleared' ), (int) $days, $d( 'checkin' ) );
			case 'cs_moved_late':
				/* translators: 1: the day it moved into the Clean Room, 2: the countdown's end */
				return sprintf( __( 'the fish moved into the Clean Room on %1$s, after the 14 days before the countdown ends began (it ends %2$s)', 'fishotel-misc-plugin' ), $d( 'cleared' ), $d( 'moment' ) );
			case 'no_sale_old':
				/* translators: %d: days */
				return sprintf( __( 'no Ready to ship day is set and the fish were received %d days ago or more', 'fishotel-misc-plugin' ), (int) $days );
			case 'not_released':
				/* translators: %s: sale date */
				return sprintf( __( 'not ready to ship yet (Ready to ship day %s)', 'fishotel-misc-plugin' ), $d( 'sale' ) );
			case 'not_released_new':
				/* translators: %s: check-in date */
				return sprintf( __( 'not ready to ship yet (no Ready to ship day, received %s)', 'fishotel-misc-plugin' ), $d( 'checkin' ) );
			case 'stock_above':
				return __( 'the shop\'s stock is more than the unsold fish in clean tanks', 'fishotel-misc-plugin' );
			case 'stock_unknown':
				return __( 'the shop does not count stock for it', 'fishotel-misc-plugin' );
			case 'reserve_off':
				return __( 'held fish are not known: "Reserve sold fish" is off (Systems → Settings)', 'fishotel-misc-plugin' );
			case 'no_size':
				return __( 'a group has no size, or a size this product does not have', 'fishotel-misc-plugin' );
			case 'cs_far':
				/* translators: %s: date */
				return sprintf( __( 'the Coming Soon countdown ends %s, more than 14 days away', 'fishotel-misc-plugin' ), $d( 'moment' ) );
			case 'cs_short':
				/* translators: 1: release date, 2: days, 3: check-in date */
				return sprintf( __( 'the Coming Soon countdown ends %1$s, fewer than %2$d days after Received (%3$s)', 'fishotel-misc-plugin' ), $d( 'moment' ), (int) $days, $d( 'checkin' ) );
			case 'cs_differ':
				/* translators: 1: Coming Soon release, 2: sale date */
				return sprintf( __( 'the Coming Soon countdown ends %1$s but this group\'s Ready to ship day is %2$s', 'fishotel-misc-plugin' ), $d( 'moment' ), $d( 'sale' ) );
			case 'none':
			case 'all_held':
				return __( 'every fish of it in the tanks is already sold or held', 'fishotel-misc-plugin' );
			case 'no_record':
				return __( 'Systems has no fish group for this fish', 'fishotel-misc-plugin' );
			case 'too_many':
				return __( 'it has 200 or more open groups, too many to check', 'fishotel-misc-plugin' );
			case 'backorders':
				return __( 'backorders are on, so the shop may sell fish that are not in the tanks yet', 'fishotel-misc-plugin' );
			case 'sold_out':
				return __( 'it is sold out or cannot be bought right now', 'fishotel-misc-plugin' );
		}
		return __( 'the records cannot vouch for it', 'fishotel-misc-plugin' );
	}

	/**
	 * "checked in 10-30-26, released 11-27-26" for a dated answer.
	 *
	 * @param array $answer answer().
	 * @return string
	 */
	public static function dates_words( array $answer ) {
		$in = $answer['checkin_from'] === $answer['checkin_to']
			/* translators: %s: date */
			? sprintf( __( 'received %s', 'fishotel-misc-plugin' ), Dates::us( $answer['checkin_from'] ) )
			: __( 'received on different days', 'fishotel-misc-plugin' );
		$out = $answer['release_from'] === $answer['release_to']
			/* translators: %s: date */
			? sprintf( __( 'ready to ship %s', 'fishotel-misc-plugin' ), Dates::us( $answer['release_to'] ) )
			/* translators: %s: date */
			: sprintf( __( 'all ready to ship by %s', 'fishotel-misc-plugin' ), Dates::us( $answer['release_to'] ) );
		return $in . ', ' . $out;
	}

	/**
	 * The one line of the product's Clean Room box: what the fish page
	 * shows and why.
	 *
	 * @param array $built build().
	 * @param array $opts  on (the switch), tz, now, days, past_moment (a moment that passed, 0 = none).
	 * @return string
	 */
	public static function admin_line( array $built, array $opts ) {
		$tz   = isset( $opts['tz'] ) && $opts['tz'] instanceof \DateTimeZone ? $opts['tz'] : new \DateTimeZone( 'UTC' );
		$days = max( 1, (int) ( $opts['days'] ?? self::DAYS ) );
		$line = self::describe( $built, $tz, $days, $opts );

		$why  = (array) ( $built['why'] ?? array() );
		$past = (int) ( $opts['past_moment'] ?? 0 );
		$now  = (int) ( $opts['now'] ?? 0 );
		if ( empty( $why['cs'] ) && $past > 0 && $past <= $now && $now - $past <= self::WINDOW_DAYS * DAY_IN_SECONDS ) {
			$m = self::site_day( $past, $tz );
			foreach ( (array) ( $why['groups'] ?? array() ) as $sale ) {
				if ( $sale !== $m ) {
					/* translators: 1: Coming Soon release, 2: sale date */
					$line .= ' ' . sprintf( __( 'The Coming Soon countdown ended %1$s but this group\'s Ready to ship day was %2$s.', 'fishotel-misc-plugin' ), Dates::us( $m ), Dates::us( $sale ) );
					break;
				}
			}
		}

		if ( empty( $opts['on'] ) ) {
			/* translators: %s: what the page would show */
			return sprintf( __( 'Fish page: as it is today, because "Show real quarantine dates on fish pages" is off (Systems → Settings). Switched on: %s', 'fishotel-misc-plugin' ), substr( $line, strlen( __( 'Fish page: ', 'fishotel-misc-plugin' ) ) ) );
		}
		return $line;
	}

	/**
	 * What the page shows, from build() (the switch aside).
	 *
	 * @param array         $built build().
	 * @param \DateTimeZone $tz    Site zone.
	 * @param int           $days  The full stay.
	 * @param array         $opts  sold_out, backorders (the shop's own state: the page then shows the usual box).
	 * @return string
	 */
	private static function describe( array $built, \DateTimeZone $tz, $days, array $opts = array() ) {
		$head  = __( 'Fish page: ', 'fishotel-misc-plugin' );
		$facts = $built['facts'] ?? null;
		$why   = (array) ( $built['why'] ?? array() );
		$cs    = (int) ( $why['moment'] ?? 0 ) > 0 && ! empty( $why['cs'] );
		if ( ! is_array( $facts ) ) {
			/* translators: %s: reason */
			return $head . sprintf( $cs ? self::panel_words() : self::box_words(), self::reason_words( (string) ( $why['none_reason'] ?? 'none' ), array(), $days ) );
		}
		$all     = $facts['all'];
		$all_why = (array) ( $why['all'] ?? array() );

		if ( $cs ) {
			$moment = (int) $why['moment'];
			if ( self::OBSERVATION === $all['state'] ) {
				$in = $all['checkin_from'] === $all['checkin_to']
					/* translators: %s: date */
					? sprintf( __( 'received %s', 'fishotel-misc-plugin' ), Dates::us( $all['checkin_from'] ) )
					: __( 'received on different days', 'fishotel-misc-plugin' );
				/* translators: 1: "checked in …", 2: release moment */
				return $head . sprintf( __( 'Coming Soon panel says "In Observation", %1$s, countdown ends %2$s.', 'fishotel-misc-plugin' ), $in, self::moment_words( $moment, $tz, false ) );
			}
			if ( 'cs_differ' === ( $all_why['reason'] ?? '' ) ) {
				/* translators: %s: the two dates */
				return $head . sprintf( self::panel_words(), self::reason_words( 'cs_differ', (array) $all_why['data'], $days ) ) . ' ' . self::differ_words( (array) $all_why['data'] );
			}
			/* translators: %s: reason */
			return $head . sprintf( self::panel_words(), self::reason_words( (string) ( $all_why['reason'] ?? '' ), (array) ( $all_why['data'] ?? array() ), $days ) );
		}

		if ( ! empty( $opts['sold_out'] ) ) {
			// The page shows today's box for a fish that cannot be bought, whatever the records say.
			return $head . sprintf( self::box_words(), self::reason_words( 'sold_out', array(), $days ) );
		}

		$sizes  = (array) ( $facts['sizes'] ?? array() );
		$labels = (array) ( $why['labels'] ?? array() );
		$label  = static function ( $key ) use ( $labels ) {
			return (string) ( $labels[ $key ] ?? $key );
		};

		if ( ! $sizes && empty( $facts['unsized'] ) ) {
			if ( self::RELEASED === $all['state'] && ! empty( $opts['backorders'] ) ) {
				return $head . sprintf( self::box_words(), self::reason_words( 'backorders', array(), $days ) );
			}
			return $head . self::one_answer_words( $all, $all_why, $days );
		}

		// A fish with sizes.
		foreach ( $sizes as $key => $answer ) {
			if ( in_array( $answer['state'], array( self::WAITING, self::OBSERVATION, self::IN_QUARANTINE ), true ) ) {
				$w = (array) ( $why['sizes'][ $key ] ?? array() );
				$r = (string) ( $w['reason'] ?? '' );
				if ( self::IN_QUARANTINE === $answer['state'] ) {
					/* translators: %s: size */
					return $head . sprintf( __( 'no quarantine box, because %s is still in QT (a Spa tank).', 'fishotel-misc-plugin' ), $label( $key ) );
				}
				if ( 'not_released' === $r || 'not_released_new' === $r ) {
					/* translators: 1: size, 2: "not released yet (sale date …)" */
					return $head . sprintf( __( 'no quarantine box, because %1$s is %2$s.', 'fishotel-misc-plugin' ), $label( $key ), self::reason_words( $r, (array) ( $w['data'] ?? array() ), $days ) );
				}
				/* translators: 1: size, 2: reason */
				return $head . sprintf( __( 'no quarantine box, because %1$s is not ready to ship yet: %2$s.', 'fishotel-misc-plugin' ), $label( $key ), self::reason_words( $r, (array) ( $w['data'] ?? array() ), $days ) );
			}
		}
		if ( ! empty( $facts['unsized'] ) ) {
			if ( in_array( $all['state'], array( self::WAITING, self::IN_QUARANTINE ), true ) ) {
				return $head . self::one_answer_words( $all, $all_why, $days );
			}
			/* translators: %s: reason */
			return $head . sprintf( self::box_words(), self::reason_words( 'no_size', array(), $days ) );
		}
		$dated = array();
		$plain = array();
		foreach ( $sizes as $key => $answer ) {
			if ( self::RELEASED === $answer['state'] && empty( $opts['backorders'] ) ) {
				$dated[] = $label( $key );
			} else {
				$w       = self::RELEASED === $answer['state'] ? array( 'reason' => 'backorders' ) : (array) ( $why['sizes'][ $key ] ?? array() );
				/* translators: 1: size, 2: reason */
				$plain[] = sprintf( __( '%1$s, because %2$s', 'fishotel-misc-plugin' ), $label( $key ), self::reason_words( (string) ( $w['reason'] ?? '' ), (array) ( $w['data'] ?? array() ), $days ) );
			}
		}
		if ( $dated && ! $plain ) {
			/* translators: %s: sizes */
			return $head . sprintf( __( 'real dates for %s.', 'fishotel-misc-plugin' ), self::and_list( $dated ) );
		}
		if ( $dated ) {
			/* translators: 1: sizes with dates, 2: the others and why */
			return $head . sprintf( __( 'real dates for %1$s; the usual box (Quarantine Complete, no dates) for %2$s. Before a size is picked, the usual box.', 'fishotel-misc-plugin' ), self::and_list( $dated ), self::and_list( $plain ) );
		}
		/* translators: %s: sizes and why */
		return $head . sprintf( __( 'the usual box (Quarantine Complete, no dates) for %s.', 'fishotel-misc-plugin' ), self::and_list( $plain ) );
	}

	/**
	 * One answer in words (a one-size fish, or the whole product).
	 *
	 * @param array $answer answer().
	 * @param array $why    reason, data.
	 * @param int   $days   The full stay.
	 * @return string
	 */
	private static function one_answer_words( array $answer, array $why, $days ) {
		$reason = (string) ( $why['reason'] ?? '' );
		$data   = (array) ( $why['data'] ?? array() );
		switch ( $answer['state'] ) {
			case self::RELEASED:
				/* translators: %s: the dates */
				return sprintf( __( 'real dates (%s).', 'fishotel-misc-plugin' ), self::dates_words( $answer ) );
			case self::IN_QUARANTINE:
				return __( 'no quarantine box: its unsold fish are still in QT (a Spa tank).', 'fishotel-misc-plugin' );
			case self::WAITING:
			case self::OBSERVATION:
				if ( 'not_released' === $reason ) {
					/* translators: %s: sale date */
					return sprintf( __( 'no quarantine box: this fish can be bought but is not ready to ship yet (Ready to ship day %s). Coming Soon is off.', 'fishotel-misc-plugin' ), Dates::us( (string) ( $data['sale'] ?? '' ) ) );
				}
				if ( 'sale_before_cleared' === $reason ) {
					/* translators: 1: sale date, 2: the day it moved into the Clean Room */
					return sprintf( __( 'no quarantine box, because the Ready to ship day %1$s is before the Finished QT day (%2$s). Customers are never shown the day it moved, so the box stays off: set a new Ready to ship day on or after %2$s and the box with real dates comes on that day.', 'fishotel-misc-plugin' ), Dates::us( (string) ( $data['sale'] ?? '' ) ), Dates::us( (string) ( $data['cleared'] ?? '' ) ) );
				}
				if ( 'moved_late_no_sale' === $reason ) {
					/* translators: 1: the reason, 2: the day it moved into the Clean Room */
					return sprintf( __( 'no quarantine box, because %1$s. Customers are never shown the day it moved, so the box stays off: set a Ready to ship day on or after %2$s and the box with real dates comes on that day.', 'fishotel-misc-plugin' ), self::reason_words( $reason, $data, $days ), Dates::us( (string) ( $data['cleared'] ?? '' ) ) );
				}
				if ( 'not_released_new' === $reason ) {
					/* translators: %s: check-in date */
					return sprintf( __( 'no quarantine box: this fish can be bought but is not ready to ship yet (no Ready to ship day, received %s). Coming Soon is off.', 'fishotel-misc-plugin' ), Dates::us( (string) ( $data['checkin'] ?? '' ) ) );
				}
				/* translators: %s: reason */
				return sprintf( __( 'no quarantine box: this fish can be bought but is not ready to ship yet: %s.', 'fishotel-misc-plugin' ), self::reason_words( $reason, $data, $days ) );
		}
		/* translators: %s: reason */
		return sprintf( self::box_words(), self::reason_words( $reason, $data, $days ) );
	}

	/**
	 * "the usual box (Quarantine Complete, no dates), because %s."
	 *
	 * @return string
	 */
	private static function box_words() {
		/* translators: %s: reason */
		return __( 'the usual box (Quarantine Complete, no dates), because %s.', 'fishotel-misc-plugin' );
	}

	/**
	 * "the usual Coming Soon panel (no "In Observation"), because %s."
	 *
	 * @return string
	 */
	private static function panel_words() {
		/* translators: %s: reason */
		return __( 'the usual Coming Soon panel (no "In Observation"), because %s.', 'fishotel-misc-plugin' );
	}

	/**
	 * What happens while the Coming Soon release and the sale date differ,
	 * and what to do.
	 *
	 * @param array $data moment, sale (Y-m-d).
	 * @return string
	 */
	public static function differ_words( array $data ) {
		$early = self::is_day( $data['moment'] ?? null ) && self::is_day( $data['sale'] ?? null ) && strcmp( (string) $data['moment'], (string) $data['sale'] ) < 0;
		return $early
			? __( 'Press Coming Soon on the Fish groups tab to move it. Until you do, the shop starts selling it when the countdown ends, before its Ready to ship day.', 'fishotel-misc-plugin' )
			: __( 'Press Coming Soon on the Fish groups tab to move it. Until you do, it stays Coming Soon until then, after its Ready to ship day.', 'fishotel-misc-plugin' );
	}

	/**
	 * "a", "a and b", "a, b and c".
	 *
	 * @param string[] $items Items.
	 * @return string
	 */
	private static function and_list( array $items ) {
		$items = array_values( $items );
		if ( count( $items ) <= 1 ) {
			return (string) ( $items[0] ?? '' );
		}
		$last = array_pop( $items );
		return implode( ', ', $items ) . ' ' . __( 'and', 'fishotel-misc-plugin' ) . ' ' . $last;
	}

	/* ============================================================== */
	/*  The sale-date save's reminder                                  */
	/* ============================================================== */

	/**
	 * The sentence a sale-date save adds when a linked product's Coming
	 * Soon moment is ahead on another day: "The Coming Soon release of
	 * Moonlit Chromis is still Sat 12-05-26 9:00 AM: press Coming Soon on
	 * Stays to move it." It only reminds, asks nothing new, and works with
	 * the real dates switched off. '' when there is nothing to say.
	 *
	 * @param int[]       $product_ids The products of the groups whose sale date was saved.
	 * @param string|null $sale_date   The sale date those groups go by now (Y-m-d; null or '' = none: nothing to say).
	 * @param int|null    $now         UNIX time (null = now).
	 * @return string
	 */
	public static function moment_mismatch_note( array $product_ids, $sale_date = null, $now = null ) {
		if ( ! self::is_day( $sale_date ) || ! function_exists( 'get_post_meta' ) ) {
			return '';
		}
		$now = null === $now ? time() : (int) $now;
		$tz  = Clean_Room::timezone();
		$out = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'intval', $product_ids ) ) ) ) as $product_id ) {
			$ts = (int) get_post_meta( $product_id, self::RELEASE_META, true );
			if ( $ts <= $now || self::site_day( $ts, $tz ) === (string) $sale_date ) {
				continue;
			}
			$title = function_exists( 'get_the_title' ) ? self::plain_title( (string) get_the_title( $product_id ) ) : '';
			/* translators: 1: product name, 2: moment */
			$out[] = sprintf( __( 'The Coming Soon countdown of %1$s still ends %2$s: press Coming Soon on the Fish groups tab (Systems) to move it.', 'fishotel-misc-plugin' ), '' !== $title ? $title : '#' . $product_id, self::moment_words( $ts, $tz ) )
				. ' ' . ( strcmp( self::site_day( $ts, $tz ), (string) $sale_date ) < 0
					? __( 'Until you do, the shop starts selling it then, before its Ready to ship day.', 'fishotel-misc-plugin' )
					: __( 'Until you do, it stays Coming Soon until then, after its Ready to ship day.', 'fishotel-misc-plugin' ) );
		}
		return implode( ' ', $out );
	}

	/**
	 * A title as plain text.
	 *
	 * @param string $text Title.
	 * @return string
	 */
	private static function plain_title( $text ) {
		$text = html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' );
		return trim( function_exists( 'wp_strip_all_tags' ) ? wp_strip_all_tags( $text ) : strip_tags( $text ) );
	}
}
