<?php
/**
 * Clean Room replay — PURE: a stay's events, in order, → its current
 * state. The stays table only caches what this computes; nothing is ever
 * edited in place and nothing is ever deleted — an undo is a compensating
 * event (compensating()).
 *
 * The rules, as Jeff runs the room:
 *   - every arrival lands in a Spa (QT) tank; day 1 is the check-in day,
 *     day number = floor( (today − checkin) / 86400 ) + 1 over the two
 *     calendar dates (never stored, untouched by DST);
 *   - alive = received − losses − sold/shipped; a 'count' (full recount)
 *     overrides, because fish hide and Jeff counts bodies, not heads;
 *   - 'cleared' is the day a stay first MOVES from a Spa tank (or an
 *     unknown one) into a Clean Room tank (the day it comes off copper); a
 *     'clear' event sets or corrects that date by hand — the date in its
 *     note ("cleared:YYYY-MM-DD"), else the event's own date — and a clear
 *     with qty −1 unsets it. A temporary tank counts as what it was set up
 *     as WHEN THE MOVE HAPPENED — a quarantine one as the Spa, a clean one
 *     as the Clean Room: the move event carries that (from_area / to_area)
 *     and it wins over the layout's own area, because a slot is quarantine
 *     this month and clean the next;
 *   - the check-in date is the SITE date of the first arrival, corrected
 *     by a note event "checkin:YYYY-MM-DD"; fish that were already here
 *     before the room was on the site (added by hand, "Add fish already
 *     here") may have an UNKNOWN check-in: their first arrival carries the
 *     note "arrived:unknown" and gives no date — the check-in stays empty
 *     (no day number, no suggested sale date) until a "checkin:" note sets
 *     one. Unknown is a state, never a guessed date;
 *   - likewise a 'clear' noted "cleared:unknown" clears the stay with an
 *     unknown date (cleared_unknown): it counts as cleared, its date
 *     stays empty until one is set, and a later move out of the Spa does
 *     not clear it again;
 *   - the sale date is CHOSEN, never computed: the stay's own date (a note
 *     event "sale_ready:YYYY-MM-DD"; "sale_ready:" clears it) when set,
 *     else its batch's date (the fish order it was checked in from —
 *     the Store hands it in as the stay's batch_sale_date), else none;
 *     a stay is ready (for sale) once that date is set, the site-local
 *     today is that date or later and the stay is not closed — cleared or
 *     not. One that is ready while still in the Spa (not cleared) says so
 *     (ready_in_spa), so every screen can warn. Without a date a stay is
 *     not for sale; check-in + N days (the sale_ready_days setting) is
 *     only the suggestion the screens show;
 *   - a move with a quantity smaller than the group splits it: that many
 *     leave this stay (the Store creates the sister stay), the rest stay
 *     put; a negative quantity is the undo of a split;
 *   - qty_live reaching 0 closes the stay (closed_date = that event's
 *     site date); a later compensating event re-opens it;
 *   - a negative qty on arrival / loss / sold reverses that much;
 *   - qty_live is never reported below 0, but 'overdrawn' says when the
 *     events add up to less (two phones recorded a loss against the same
 *     count) so the screen can ask for a recount;
 *   - QT may start later than the fish arrived (0.46.36): a note event
 *     "qt_start:YYYY-MM-DD" sets the day treatment began ("qt_start:" with
 *     nothing after it: back to the Received day). Everything that counts
 *     treatment — the day number, the suggested Ready to ship day — counts
 *     from it (qt_start()); Received keeps meaning the arrival. A QT start
 *     before the Received day or after the Finished QT day is ignored and
 *     flagged, never moved. Between the two days a group is waiting: its
 *     day is below 1, so no step of the schedule is due for it (fed, nothing
 *     dosed). A group without such a note counts from Received, as before.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Replay
 */
class Replay {

	/**
	 * Event types the table accepts.
	 *
	 * @var string[]
	 */
	const TYPES = array( 'arrival', 'move', 'loss', 'clear', 'sold', 'count', 'note' );

	/**
	 * Stay statuses (stored).
	 *
	 * @var string[]
	 */
	const STATUSES = array( 'in_qt', 'cleared', 'closed' );

	/**
	 * Default number of days after check-in the SUGGESTED sale date falls
	 * on (the hint and the date pickers' "suggested" fill — never what puts
	 * a stay on sale).
	 *
	 * @var int
	 */
	const DEFAULT_SALE_READY_DAYS = 28;

	/**
	 * A note event starting with this sets (or, with nothing after it,
	 * clears) the stay's own sale date.
	 *
	 * @var string
	 */
	const NOTE_SALE_READY = 'sale_ready:';

	/**
	 * Where a stay's sale date comes from (sale_date_source()): its own
	 * date, its batch's, or '' (none).
	 *
	 * @var string
	 */
	const SALE_OWN   = 'own';
	const SALE_BATCH = 'batch';

	/**
	 * The earliest sale date a screen accepts (the latest is two years
	 * after today, sale_date_max()). A date field turns a typed "26" into
	 * the year 0026, which would put a group on sale at once.
	 *
	 * @var string
	 */
	const SALE_DATE_MIN = '2000-01-01';

	/**
	 * A clear event whose note starts with this carries the cleared date
	 * (the event itself is recorded when the date was typed, so a later
	 * correction always wins — even to an earlier date).
	 *
	 * @var string
	 */
	const NOTE_CLEARED = 'cleared:';

	/**
	 * A note event starting with this corrects the check-in date (with
	 * nothing after it: back to the first arrival's date).
	 *
	 * @var string
	 */
	const NOTE_CHECKIN = 'checkin:';

	/**
	 * A note event starting with this sets the day QT (treatment) started
	 * (with nothing after it: back to the Received day). 0.46.36.
	 *
	 * @var string
	 */
	const NOTE_QT_START = 'qt_start:';

	/**
	 * A note event starting with this says the group's QT ran before it was
	 * checked in (0.46.42, Early_Qt::group_note()): the days its order's
	 * record was known since. The replay reads nothing of it.
	 *
	 * @var string
	 */
	const NOTE_EARLY = 'early_qt:';

	/**
	 * How many days after the Received day QT may start (a WRITE check of
	 * qt_start_check() only — never a replay rule, so changing it never
	 * re-reads history). The owner's decision 2 of 0.46.36: 14. Change it
	 * here.
	 *
	 * @var int
	 */
	const QT_START_MAX_LATE = 14;

	/**
	 * How many days ahead of today a QT start may be planned (write check).
	 *
	 * @var int
	 */
	const QT_START_MAX_AHEAD = 14;

	/**
	 * Why a group's own QT start is not used (qt_start()['ignored']).
	 *
	 * @var string
	 */
	const QT_IGNORED_BEFORE = 'before_received';
	const QT_IGNORED_AFTER  = 'after_finished';

	/**
	 * The note of an arrival whose date nobody knows (fish already here,
	 * added by hand): the stay's check-in stays unknown. Anything after it
	 * (" · split from #12") is only words.
	 *
	 * @var string
	 */
	const NOTE_ARRIVED_UNKNOWN = 'arrived:unknown';

	/**
	 * The note of a clear whose date nobody knows: the stay counts as
	 * cleared, its cleared date stays empty.
	 *
	 * @var string
	 */
	const NOTE_CLEARED_UNKNOWN = 'cleared:unknown';

	/**
	 * The note a compensating event carries: 'undo of #<id>'.
	 *
	 * @var string
	 */
	const NOTE_UNDO = 'undo of #';

	/**
	 * The part of an arrival's note that carries its Received day when the
	 * arrival is dated later than that day (0.46.37): "received 2026-12-15",
	 * the whole note or one " · " part of it. A bag received yesterday and
	 * put into a group that already holds events of today is written after
	 * them (Replay::after_events()), so its event_at is today: its day is
	 * read from here (Replay::event_day()).
	 *
	 * @var string
	 */
	const NOTE_RECEIVED = 'received ';

	/**
	 * The separator between the parts of a note (a space, U+00B7, a
	 * space): with_received() writes it, carried_day() splits on it.
	 *
	 * @var string
	 */
	const NOTE_PART = ' · ';

	/**
	 * The area whose tanks mean "cleared" when a stay moves into them.
	 *
	 * @var string
	 */
	const CLEAN_AREA = 'clean';

	/* ============================================================== */
	/*  Dates                                                          */
	/* ============================================================== */

	/**
	 * Y-m-d → true when it is a real calendar date.
	 *
	 * @param mixed $ymd Date.
	 * @return bool
	 */
	public static function is_date( $ymd ) {
		if ( ! is_string( $ymd ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * The calendar date of a UTC timestamp in a zone.
	 *
	 * @param int                      $timestamp UNIX timestamp.
	 * @param \DateTimeZone|string|null $tz       Zone (null = UTC).
	 * @return string Y-m-d
	 */
	public static function date_in_zone( $timestamp, $tz = null ) {
		try {
			$zone = $tz instanceof \DateTimeZone ? $tz : new \DateTimeZone( is_string( $tz ) && '' !== $tz ? $tz : 'UTC' );
			$dt   = new \DateTimeImmutable( '@' . (int) $timestamp );
			return $dt->setTimezone( $zone )->format( 'Y-m-d' );
		} catch ( \Exception $e ) {
			return gmdate( 'Y-m-d', (int) $timestamp );
		}
	}

	/**
	 * The site date of an event_at (UTC 'Y-m-d H:i:s').
	 *
	 * @param string                   $event_at UTC datetime.
	 * @param \DateTimeZone|string|null $tz      Zone.
	 * @return string Y-m-d ('' when unparseable)
	 */
	public static function event_date( $event_at, $tz = null ) {
		$ts = is_string( $event_at ) && '' !== $event_at ? strtotime( $event_at . ' UTC' ) : false;
		if ( false === $ts ) {
			return '';
		}
		return self::date_in_zone( (int) $ts, $tz );
	}

	/**
	 * The site day of an event (0.46.37): an arrival whose note carries its
	 * Received day ("received Y-m-d", NOTE_RECEIVED) is that day; any other
	 * event is the day of its event_at (event_date()). Events written before
	 * 0.46.37 never carry one, so they read exactly as before.
	 *
	 * @param array                     $event Event (type, note, event_at).
	 * @param \DateTimeZone|string|null $tz    Zone.
	 * @return string Y-m-d ('' when unparseable)
	 */
	public static function event_day( array $event, $tz = null ) {
		if ( 'arrival' === (string) ( $event['type'] ?? '' ) ) {
			$day = self::carried_day( (string) ( $event['note'] ?? '' ) );
			if ( '' !== $day ) {
				return $day;
			}
		}
		return self::event_date( (string) ( $event['event_at'] ?? '' ), $tz );
	}

	/**
	 * The Received day a note carries ("received Y-m-d" as the whole note
	 * or as one " · " part of it), '' when none.
	 *
	 * @param string $note Note.
	 * @return string Y-m-d or ''.
	 */
	public static function carried_day( $note ) {
		$note = (string) $note;
		if ( false === strpos( $note, self::NOTE_RECEIVED ) ) {
			return '';
		}
		// Plain string functions on purpose: no pattern with a non-ASCII
		// character, which a PCRE library may read differently.
		$skip = strlen( self::NOTE_RECEIVED );
		foreach ( explode( self::NOTE_PART, $note ) as $part ) {
			if ( 0 !== strpos( $part, self::NOTE_RECEIVED ) ) {
				continue;
			}
			$day = (string) substr( $part, $skip );
			if ( 10 === strlen( $day ) && self::is_date( $day ) ) {
				return $day;
			}
		}
		return '';
	}

	/**
	 * A note with the Received day added as its last part (" · received
	 * Y-m-d"; the whole note when it was empty).
	 *
	 * @param string $note Note.
	 * @param string $day  Y-m-d.
	 * @return string
	 */
	public static function with_received( $note, $day ) {
		$note = (string) $note;
		if ( ! self::is_date( $day ) || '' !== self::carried_day( $note ) ) {
			return $note;
		}
		return ( '' !== $note ? $note . self::NOTE_PART : '' ) . self::NOTE_RECEIVED . $day;
	}

	/**
	 * When a write onto a group that already holds events happens (pure,
	 * 0.46.37): at $at — noon of a Received day before today, or now — when
	 * nothing on the group sorts after it; else after the group's last
	 * event (now, or that event's own time when it is later than now). A
	 * group's fish are worked out from its events in this order, so a bag
	 * received yesterday and put in today after a count goes in after the
	 * count, never under it. Its Received day goes in its note
	 * (with_received()).
	 *
	 * @param array[] $events The group's events (any order; empty for a new group).
	 * @param string  $at     UTC 'Y-m-d H:i:s' the write would take.
	 * @param string  $now    UTC now.
	 * @return string UTC 'Y-m-d H:i:s'.
	 */
	public static function after_events( array $events, $at, $now ) {
		$latest = '';
		foreach ( $events as $event ) {
			$when = (string) ( $event['event_at'] ?? '' );
			if ( strcmp( $when, $latest ) > 0 ) {
				$latest = $when;
			}
		}
		if ( '' === $latest || strcmp( (string) $at, $latest ) >= 0 ) {
			return (string) $at; // The same second sorts by id: after.
		}
		return strcmp( (string) $now, $latest ) >= 0 ? (string) $now : $latest;
	}

	/**
	 * Day number: floor( (today − checkin) / 86400 ) + 1 over the two
	 * calendar dates (both read as UTC midnights, so a DST change between
	 * them changes nothing). Day 1 is the check-in day.
	 *
	 * @param string $checkin Y-m-d.
	 * @param string $today   Y-m-d.
	 * @return int|null Null when either date is not a date.
	 */
	public static function day_number( $checkin, $today ) {
		if ( ! self::is_date( $checkin ) || ! self::is_date( $today ) ) {
			return null;
		}
		$from = (int) strtotime( $checkin . ' 00:00:00 UTC' );
		$to   = (int) strtotime( $today . ' 00:00:00 UTC' );

		return (int) floor( ( $to - $from ) / 86400 ) + 1;
	}

	/**
	 * A date plus N calendar days (UTC date math, DST-proof).
	 *
	 * @param string $ymd  Y-m-d.
	 * @param int    $days Days (may be negative).
	 * @return string Y-m-d ('' when the input is not a date)
	 */
	public static function add_days( $ymd, $days ) {
		if ( ! self::is_date( $ymd ) ) {
			return '';
		}
		return gmdate( 'Y-m-d', (int) strtotime( $ymd . ' 00:00:00 UTC' ) + (int) $days * 86400 );
	}

	/**
	 * The SUGGESTED sale date: N days after check-in (check-in + N: the
	 * full N days have passed). Only a hint and what the "suggested" fill
	 * of a date picker puts in — never saved by itself, never what makes
	 * a stay ready.
	 *
	 * @param string $checkin Y-m-d.
	 * @param int    $days    N (the sale_ready_days setting).
	 * @return string Y-m-d ('' when there is no check-in)
	 */
	public static function suggested_sale_date( $checkin, $days = self::DEFAULT_SALE_READY_DAYS ) {
		return self::add_days( $checkin, max( 1, (int) $days ) );
	}

	/**
	 * The effective sale date: the stay's own date when set, else its
	 * batch's date, else none.
	 *
	 * @param string|null $own   The stay's own date (the note event's).
	 * @param string|null $batch The batch's date (its fish order's).
	 * @return string|null Y-m-d, or null when neither is set.
	 */
	public static function sale_date( $own, $batch ) {
		if ( self::is_date( $own ) ) {
			return (string) $own;
		}
		if ( self::is_date( $batch ) ) {
			return (string) $batch;
		}
		return null;
	}

	/**
	 * Where the effective sale date comes from.
	 *
	 * @param string|null $own   The stay's own date.
	 * @param string|null $batch The batch's date.
	 * @return string SALE_OWN, SALE_BATCH or '' (none).
	 */
	public static function sale_date_source( $own, $batch ) {
		if ( self::is_date( $own ) ) {
			return self::SALE_OWN;
		}
		if ( self::is_date( $batch ) ) {
			return self::SALE_BATCH;
		}
		return '';
	}

	/**
	 * The latest sale date a screen accepts: two years after today (Feb 29
	 * → Feb 28).
	 *
	 * @param string $today Site date.
	 * @return string Y-m-d ('' when today is not a date).
	 */
	public static function sale_date_max( $today ) {
		if ( ! self::is_date( $today ) ) {
			return '';
		}
		$max = sprintf( '%04d', (int) substr( (string) $today, 0, 4 ) + 2 ) . substr( (string) $today, 4 );
		return self::is_date( $max ) ? $max : substr( $max, 0, 8 ) . '28';
	}

	/**
	 * Whether a chosen sale date is a real date from SALE_DATE_MIN to two
	 * years after today (no upper bound when today is not a date).
	 *
	 * @param mixed  $ymd   The date typed.
	 * @param string $today Site date.
	 * @return bool
	 */
	public static function is_sale_date_in_range( $ymd, $today ) {
		if ( ! self::is_date( $ymd ) || strcmp( (string) $ymd, self::SALE_DATE_MIN ) < 0 ) {
			return false;
		}
		$max = self::sale_date_max( $today );
		return '' === $max || strcmp( (string) $ymd, $max ) <= 0;
	}

	/**
	 * What a typed own sale date means for a stay (pure): 'invalid' (not
	 * a date), 'range' (a real date outside is_sale_date_in_range()),
	 * 'same' (what the stay already has — nothing to write; '' = no own
	 * date) or 'ok'.
	 *
	 * @param string      $typed   The date typed ('' = no own date).
	 * @param string|null $current The stay's own date now.
	 * @param string      $today   Site date.
	 * @return string
	 */
	public static function own_sale_date_check( $typed, $current, $today ) {
		$typed   = (string) $typed;
		$current = self::is_date( $current ) ? (string) $current : '';
		if ( '' !== $typed && ! self::is_date( $typed ) ) {
			return 'invalid';
		}
		if ( '' !== $typed && ! self::is_sale_date_in_range( $typed, $today ) ) {
			return 'range';
		}
		return $typed === $current ? 'same' : 'ok';
	}

	/**
	 * Whether a stay is for sale: a sale date is set, the site-local today
	 * is that date or later (the date itself counts), and the stay is not
	 * closed. Cleared or not does not matter — the chosen date rules.
	 *
	 * @param string|null $sale_date The effective sale date.
	 * @param string      $today     Site date Y-m-d.
	 * @param string      $status    in_qt|cleared|closed.
	 * @return bool
	 */
	public static function is_sale_ready( $sale_date, $today, $status ) {
		return 'closed' !== (string) $status
			&& self::is_date( $sale_date )
			&& self::is_date( $today )
			&& strcmp( (string) $today, (string) $sale_date ) >= 0;
	}

	/**
	 * Every sale field of a stay, from its own date, its batch's date, the
	 * day its QT started (the Received day unless QT started later — the
	 * base of the suggestion), today and its status (pure; state() and
	 * effective() both return these).
	 *
	 * @param string|null $own     The stay's own date.
	 * @param string|null $batch   The batch's date.
	 * @param string      $checkin The QT start day (qt_start()['date']; the Received day for every group without one).
	 * @param string      $today   Site date.
	 * @param string      $status  in_qt|cleared|closed.
	 * @param int         $days    The sale_ready_days setting (the suggestion only).
	 * @return array{sale_ready_override: string|null, batch_sale_date: string|null, sale_ready_date: string|null,
	 *               sale_date_source: string, sale_ready_suggested: string, sale_ready: bool, ready_in_spa: bool}
	 */
	public static function sale_fields( $own, $batch, $checkin, $today, $status, $days = self::DEFAULT_SALE_READY_DAYS ) {
		$own   = self::is_date( $own ) ? (string) $own : null;
		$batch = self::is_date( $batch ) ? (string) $batch : null;
		$date  = self::sale_date( $own, $batch );
		$ready = self::is_sale_ready( $date, $today, $status );

		return array(
			'sale_ready_override'  => $own,
			'batch_sale_date'      => $batch,
			'sale_ready_date'      => $date,
			'sale_date_source'     => self::sale_date_source( $own, $batch ),
			'sale_ready_suggested' => self::suggested_sale_date( $checkin, $days ),
			'sale_ready'           => $ready,
			'ready_in_spa'         => $ready && 'in_qt' === (string) $status,
		);
	}

	/**
	 * The day a group's QT (treatment) started (pure; 0.46.36):
	 *   1. no own day → the Received day ('' when that is unknown);
	 *   2. an own day before a known Received day → ignored (Received counts);
	 *   3. an own day after a known Finished QT day → ignored;
	 *   4. otherwise the own day — also when Received is unknown.
	 *
	 * @param string      $checkin The Received day ('' = unknown).
	 * @param string|null $own     The group's own QT start (its latest qt_start: note).
	 * @param string|null $cleared The Finished QT day (null / '' = none or unknown).
	 * @return array{date: string, ignored: string} ignored: '' | QT_IGNORED_BEFORE | QT_IGNORED_AFTER.
	 */
	public static function qt_start( $checkin, $own, $cleared = null ) {
		$checkin = self::is_date( $checkin ) ? (string) $checkin : '';
		if ( ! self::is_date( $own ) ) {
			return array(
				'date'    => $checkin,
				'ignored' => '',
			);
		}
		$own = (string) $own;
		if ( '' !== $checkin && strcmp( $own, $checkin ) < 0 ) {
			return array(
				'date'    => $checkin,
				'ignored' => self::QT_IGNORED_BEFORE,
			);
		}
		if ( self::is_date( $cleared ) && strcmp( $own, (string) $cleared ) > 0 ) {
			return array(
				'date'    => $checkin,
				'ignored' => self::QT_IGNORED_AFTER,
			);
		}
		return array(
			'date'    => $own,
			'ignored' => '',
		);
	}

	/**
	 * The QT keys every reader gets (pure): the own day, the day used,
	 * whether it is later than Received, whether the group is still
	 * waiting for it (in QT, day below 1) and why an own day is ignored.
	 *
	 * @param string      $checkin The Received day ('' = unknown).
	 * @param string|null $own     The own QT start.
	 * @param string|null $cleared The Finished QT day.
	 * @param string      $status  in_qt|cleared|closed.
	 * @param string      $today   Site date.
	 * @return array{qt_start_override: string|null, qt_start_date: string, qt_start_late: bool, qt_waiting: bool, qt_start_ignored: string}
	 */
	public static function qt_fields( $checkin, $own, $cleared, $status, $today ) {
		$qt  = self::qt_start( $checkin, $own, $cleared );
		$day = self::day_number( $qt['date'], (string) $today );
		return array(
			'qt_start_override' => self::is_date( $own ) ? (string) $own : null,
			'qt_start_date'     => $qt['date'],
			'qt_start_late'     => '' !== $qt['date'] && self::is_date( $checkin ) && strcmp( $qt['date'], (string) $checkin ) > 0,
			// Waiting = its own QT start is later than Received and still to come (a group without one never waits).
			'qt_waiting'        => 'in_qt' === (string) $status && null !== $day && $day < 1 && self::is_date( $own ) && '' === $qt['ignored'] && ( ! self::is_date( $checkin ) || strcmp( (string) $own, (string) $checkin ) > 0 ),
			'qt_start_ignored'  => $qt['ignored'],
		);
	}

	/**
	 * What a typed QT start means for a group (pure; every writer asks it
	 * first). A day equal to the Received day means "no own day" (it is
	 * written as "qt_start:" with nothing after it).
	 *
	 * @param string      $typed   The day typed ('' = back to the Received day).
	 * @param string|null $current The group's own QT start now (null / '' = none).
	 * @param string      $checkin The Received day ('' = unknown).
	 * @param string      $today   Site date.
	 * @param string      $status  in_qt|cleared|closed.
	 * @param int|null    $max_late The most days after Received (QT_START_MAX_LATE; null = no limit — only
	 *                              the answer to a QT that never started, Missed::answer(), 0.46.39).
	 * @return string invalid | finished | before | late | ahead | same | ok.
	 */
	public static function qt_start_check( $typed, $current, $checkin, $today, $status, $max_late = self::QT_START_MAX_LATE ) {
		$typed   = trim( (string) $typed );
		$current = self::is_date( $current ) ? (string) $current : '';
		$checkin = self::is_date( $checkin ) ? (string) $checkin : '';
		if ( '' !== $typed && ! self::is_date( $typed ) ) {
			return 'invalid';
		}
		if ( 'in_qt' !== (string) $status ) {
			return 'finished';
		}
		if ( '' !== $typed && '' !== $checkin ) {
			if ( strcmp( $typed, $checkin ) < 0 ) {
				return 'before';
			}
			if ( null !== $max_late && strcmp( $typed, self::add_days( $checkin, (int) $max_late ) ) > 0 ) {
				return 'late';
			}
		}
		if ( '' !== $typed && self::is_date( $today ) && strcmp( $typed, self::add_days( (string) $today, self::QT_START_MAX_AHEAD ) ) > 0 ) {
			return 'ahead';
		}
		if ( '' !== $typed && '' === $checkin && strcmp( $typed, self::SALE_DATE_MIN ) < 0 ) {
			return 'invalid';
		}
		return self::qt_start_value( $typed, $checkin ) === $current ? 'same' : 'ok';
	}

	/**
	 * What a QT start note carries for a typed day (pure): '' when it is
	 * the Received day (no own day), else the day.
	 *
	 * @param string $typed   The day typed.
	 * @param string $checkin The Received day.
	 * @return string
	 */
	public static function qt_start_value( $typed, $checkin ) {
		$typed = trim( (string) $typed );
		return self::is_date( $typed ) && $typed !== (string) $checkin ? $typed : '';
	}

	/**
	 * The date carried by a note of the form "<prefix>YYYY-MM-DD".
	 *
	 * @param string $note   The note.
	 * @param string $prefix NOTE_CLEARED / NOTE_CHECKIN / NOTE_SALE_READY.
	 * @return string Y-m-d ('' when the note has no (valid) date).
	 */
	public static function note_date( $note, $prefix ) {
		$note = (string) $note;
		if ( '' === $prefix || 0 !== strpos( $note, $prefix ) ) {
			return '';
		}
		$value = trim( substr( $note, strlen( $prefix ) ) );
		return self::is_date( $value ) ? $value : '';
	}

	/* ============================================================== */
	/*  Events → state                                                 */
	/* ============================================================== */

	/**
	 * Events in the order they happened: event_at, then id.
	 *
	 * @param array[] $events Events.
	 * @return array[]
	 */
	public static function sort_events( array $events ) {
		$events = array_values( $events );
		usort(
			$events,
			static function ( $a, $b ) {
				$t = strcmp( (string) ( $a['event_at'] ?? '' ), (string) ( $b['event_at'] ?? '' ) );
				return 0 !== $t ? $t : (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);
		return $events;
	}

	/**
	 * Rebuild a stay's state from its events.
	 *
	 * @param array   $stay   The stay row (checkin_date as a fallback, tank_id as a fallback,
	 *                        batch_sale_date = its fish order's sale date, when it has one).
	 * @param array[] $events Its events (any order).
	 * @param string  $today  Site date Y-m-d.
	 * @param array   $opts   sale_ready_days (int, default 28 — the suggested date only),
	 *                        tz (DateTimeZone|string|null) for event dates,
	 *                        tank_areas (array tank_id => 'clean'|'spa') to spot a move into the Clean Room,
	 *                        qt_start_fence (int): "qt_start:" notes with an id up to this one are plain
	 *                        notes (typed before 0.46.36 — Store::QT_START_FENCE_OPTION).
	 * @return array{
	 *   qty_arrived: int, qty_live: int, qty_lost: int, qty_sold: int, overdrawn: bool,
	 *   checkin_date: string ('' = unknown), checkin_unknown: bool, cleared_date: string|null,
	 *   cleared_unknown: bool (cleared, the date not known), closed_date: string|null,
	 *   sale_ready_override: string|null, batch_sale_date: string|null, sale_ready_date: string|null,
	 *   sale_date_source: string, sale_ready_suggested: string, sale_ready: bool, ready_in_spa: bool,
	 *   tank_id: int|null, status: string, stored_status: string, day: int|null (counted from the QT start),
	 *   state_label: string, last_event_at: string, qt_start_override: string|null, qt_start_date: string,
	 *   qt_start_late: bool, qt_waiting: bool, qt_start_ignored: string
	 * }
	 */
	public static function state( array $stay, array $events, $today, array $opts = array() ) {
		$days  = max( 1, (int) ( $opts['sale_ready_days'] ?? self::DEFAULT_SALE_READY_DAYS ) );
		$tz    = $opts['tz'] ?? null;
		$areas = isset( $opts['tank_areas'] ) && is_array( $opts['tank_areas'] ) ? $opts['tank_areas'] : array();
		$fence = max( 0, (int) ( $opts['qt_start_fence'] ?? 0 ) );

		$qty_arrived  = 0;
		$qty_live     = 0;
		$qty_lost     = 0;
		$qty_sold     = 0;
		$checkin      = self::is_date( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : '';
		$checkin_set  = null; // A "checkin:" note, which wins over the arrival's date.
		$cleared_date = null;
		$cleared_unk  = false; // Cleared, the date unknown ("cleared:unknown").
		$closed_date  = null;
		$override     = null;
		$qt_own       = null; // The group's own QT start (its latest "qt_start:" note).
		$tank_id      = isset( $stay['tank_id'] ) && (int) $stay['tank_id'] > 0 ? (int) $stay['tank_id'] : null;
		$had_arrival  = false;
		$last_at      = '';
		$first_seen   = false;

		foreach ( self::sort_events( $events ) as $event ) {
			$type = (string) ( $event['type'] ?? '' );
			$qty  = isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : null;
			$date = self::event_date( (string) ( $event['event_at'] ?? '' ), $tz );
			if ( '' !== (string) ( $event['event_at'] ?? '' ) ) {
				$last_at = (string) $event['event_at'];
			}

			switch ( $type ) {
				case 'arrival':
					$n            = null === $qty ? 0 : $qty;
					$qty_arrived += $n;
					$qty_live    += $n;
					if ( $n > 0 ) {
						$had_arrival = true;
						if ( ! $first_seen && self::is_arrived_unknown( $event ) ) {
							$checkin    = ''; // Already here, nobody knows since when: no date, not a guessed one.
							$first_seen = true;
						} elseif ( ! $first_seen && '' !== $date ) {
							$checkin    = self::event_day( $event, $tz ); // Its Received day, when its note carries one (0.46.37).
							$first_seen = true;
						}
						if ( ! empty( $event['to_tank_id'] ) ) {
							$tank_id = (int) $event['to_tank_id'];
						}
					} elseif ( $n < 0 && ! empty( $event['to_tank_id'] ) && 0 === strpos( (string) ( $event['note'] ?? '' ), self::NOTE_UNDO ) ) {
						// The Undo of the arrival that took an emptied group into another tank puts the
						// group back where it was (0.46.37; an undo written before carries no tank).
						$tank_id = (int) $event['to_tank_id'];
					}
					break;

				case 'loss':
					$n         = null === $qty ? 1 : $qty;
					$qty_live -= $n;
					$qty_lost += $n;
					break;

				case 'sold':
					$n         = null === $qty ? 1 : $qty;
					$qty_live -= $n;
					$qty_sold += $n;
					break;

				case 'count':
					if ( null !== $qty && $qty >= 0 ) {
						$qty_live = $qty;
					}
					if ( ! empty( $event['to_tank_id'] ) && 0 === strpos( (string) ( $event['note'] ?? '' ), self::NOTE_UNDO ) ) {
						// The Undo of a count whose group stands, empty, in another tank brings the fish back
						// in the tank they were counted in (0.46.37; an undo written before carries no tank).
						$tank_id = (int) $event['to_tank_id'];
					}
					break;

				case 'move':
					if ( null !== $qty && $qty < 0 ) {
						$qty_live += -$qty; // The undo of a split: they are back.
					} elseif ( null !== $qty && $qty > 0 && $qty < $qty_live ) {
						$qty_live -= $qty; // A split: that many continue in a sister stay.
					} elseif ( ! empty( $event['to_tank_id'] ) ) {
						// The first move INTO the Clean Room clears — but only out
						// of the Spa (or an unknown tank): after a hand unset, a
						// Clean → Clean move must not re-clear.
						$from_area = self::event_area( $event, 'from', $areas );
						$tank_id   = (int) $event['to_tank_id'];
						if ( null === $cleared_date && ! $cleared_unk && '' !== $date && self::CLEAN_AREA === self::event_area( $event, 'to', $areas ) && self::CLEAN_AREA !== $from_area ) {
							$cleared_date = $date;
						}
					}
					break;

				case 'clear':
					if ( null !== $qty && $qty < 0 ) {
						$cleared_date = null;
						$cleared_unk  = false;
					} elseif ( self::is_cleared_unknown( $event ) ) {
						$cleared_date = null; // Cleared, nobody knows when.
						$cleared_unk  = true;
					} else {
						// The date typed (in the note) wins; an old-shape event
						// without one is dated by its event_at.
						$typed = self::note_date( (string) ( $event['note'] ?? '' ), self::NOTE_CLEARED );
						if ( '' !== $typed ) {
							$cleared_date = $typed;
							$cleared_unk  = false;
						} elseif ( '' !== $date ) {
							$cleared_date = $date;
							$cleared_unk  = false;
						}
					}
					break;

				case 'note':
					$note = (string) ( $event['note'] ?? '' );
					if ( 0 === strpos( $note, self::NOTE_SALE_READY ) ) {
						$value    = trim( substr( $note, strlen( self::NOTE_SALE_READY ) ) );
						$override = self::is_date( $value ) ? $value : null;
					} elseif ( 0 === strpos( $note, self::NOTE_CHECKIN ) ) {
						$value       = self::note_date( $note, self::NOTE_CHECKIN );
						$checkin_set = '' !== $value ? $value : null; // Empty: back to the arrival's date.
					} elseif ( 0 === strpos( $note, self::NOTE_QT_START ) && ( 0 === $fence || (int) ( $event['id'] ?? 0 ) > $fence ) ) {
						$value  = self::note_date( $note, self::NOTE_QT_START );
						$qt_own = '' !== $value ? $value : null; // Empty: back to the Received day.
					}
					break;

				default:
					break;
			}

			// Reaching zero closes the stay on that event's date; climbing
			// back above zero (an undo) re-opens it.
			if ( $had_arrival && $qty_live <= 0 && null === $closed_date ) {
				$closed_date = '' !== $date ? $date : (string) $today;
			} elseif ( $qty_live > 0 && null !== $closed_date ) {
				$closed_date = null;
			}
		}

		$overdrawn   = $had_arrival && $qty_live < 0;
		$qty_arrived = max( 0, $qty_arrived );
		$qty_lost    = max( 0, $qty_lost );
		$qty_sold    = max( 0, $qty_sold );
		$qty_live    = max( 0, $qty_live );

		if ( null !== $checkin_set ) {
			$checkin = $checkin_set;
		}

		$status = null !== $closed_date ? 'closed' : ( null !== $cleared_date || $cleared_unk ? 'cleared' : 'in_qt' );
		$qt     = self::qt_fields( $checkin, $qt_own, $cleared_date, $status, (string) $today );
		$day    = self::day_number( $qt['qt_start_date'], (string) $today );
		$sale   = self::sale_fields( $override, $stay['batch_sale_date'] ?? null, $qt['qt_start_date'], (string) $today, $status, $days );

		return array_merge(
			array(
				'qty_arrived'     => $qty_arrived,
				'qty_live'        => $qty_live,
				'qty_lost'        => $qty_lost,
				'qty_sold'        => $qty_sold,
				'overdrawn'       => $overdrawn,
				'checkin_date'    => $checkin,
				'checkin_unknown' => '' === $checkin,
				'cleared_date'    => $cleared_date,
				'cleared_unknown' => null === $cleared_date && $cleared_unk,
				'closed_date'     => $closed_date,
			),
			$sale,
			array(
				'tank_id'       => $tank_id,
				'status'        => $status,
				'stored_status' => $status,
				'day'           => $day,
				'state_label'   => self::state_label( $status, $sale['sale_ready'] ),
				'last_event_at' => $last_at,
			),
			$qt
		);
	}

	/**
	 * Whether an arrival says nobody knows when the fish came in (its note
	 * starts with NOTE_ARRIVED_UNKNOWN).
	 *
	 * @param array $event Event.
	 * @return bool
	 */
	public static function is_arrived_unknown( array $event ) {
		return 'arrival' === (string) ( $event['type'] ?? '' ) && 0 === strpos( (string) ( $event['note'] ?? '' ), self::NOTE_ARRIVED_UNKNOWN );
	}

	/**
	 * The group a stay was split off (pure): its first arrival is noted
	 * "split from #<id>" (after "arrived:unknown · " when nobody knows the
	 * check-in) — Store::split_events() writes it and nothing edits it,
	 * unlike the stay's notes. 0 for a group that came in on its own.
	 *
	 * @param array[] $events The stay's events (any order).
	 * @return int
	 */
	public static function split_from( array $events ) {
		foreach ( self::sort_events( $events ) as $event ) {
			if ( 'arrival' !== (string) ( $event['type'] ?? '' ) ) {
				continue;
			}
			return preg_match( '/^(?:' . preg_quote( self::NOTE_ARRIVED_UNKNOWN, '/' ) . ' · )?split from #(\d+)$/u', (string) ( $event['note'] ?? '' ), $m ) ? (int) $m[1] : 0;
		}
		return 0;
	}

	/**
	 * Whether a clear says the stay is cleared on an unknown date.
	 *
	 * @param array $event Event.
	 * @return bool
	 */
	public static function is_cleared_unknown( array $event ) {
		$qty = isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : null;
		return 'clear' === (string) ( $event['type'] ?? '' ) && ( null === $qty || $qty >= 0 ) && 0 === strpos( (string) ( $event['note'] ?? '' ), self::NOTE_CLEARED_UNKNOWN );
	}

	/**
	 * The area one end of a move was in: what the event itself says
	 * (from_area / to_area — a temporary tank, by the kind of what was set
	 * up in it at the time), else the layout's area of that tank, else ''.
	 *
	 * @param array  $event Event (from_tank_id / to_tank_id, from_area / to_area).
	 * @param string $side  from|to.
	 * @param array  $areas tank id => area.
	 * @return string
	 */
	public static function event_area( array $event, $side, array $areas ) {
		if ( ! empty( $event[ $side . '_area' ] ) ) {
			return (string) $event[ $side . '_area' ];
		}
		$tank_id = ! empty( $event[ $side . '_tank_id' ] ) ? (int) $event[ $side . '_tank_id' ] : 0;
		return $tank_id > 0 ? (string) ( $areas[ $tank_id ] ?? '' ) : '';
	}

	/**
	 * The effective state of a cached row today — the stored status plus
	 * the day number and the sale fields (the only parts that move without
	 * an event: today, and the batch's date on its fish order).
	 *
	 * @param array  $row   Stay row (status, checkin_date, cleared_date, sale_ready_date = the stay's
	 *                      own date, batch_sale_date = its fish order's, qt_start_override = its own QT
	 *                      start — the cached fh_stays.qt_start_date).
	 * @param string $today Site date.
	 * @param array  $opts  sale_ready_days (the suggested date only).
	 * @return array{status: string, day: int|null, checkin_unknown: bool, cleared_unknown: bool,
	 *               sale_ready_override: string|null, batch_sale_date: string|null,
	 *               sale_ready_date: string|null, sale_date_source: string, sale_ready_suggested: string,
	 *               sale_ready: bool, ready_in_spa: bool, state_label: string, qt_start_override: string|null,
	 *               qt_start_date: string, qt_start_late: bool, qt_waiting: bool, qt_start_ignored: string}
	 */
	public static function effective( array $row, $today, array $opts = array() ) {
		$days    = max( 1, (int) ( $opts['sale_ready_days'] ?? self::DEFAULT_SALE_READY_DAYS ) );
		$checkin = (string) ( $row['checkin_date'] ?? '' );
		$status  = (string) ( $row['status'] ?? 'in_qt' );

		if ( 'closed' !== $status ) {
			// A stay cleared on an unknown date is stored 'cleared' without a date.
			$status = ! empty( $row['cleared_date'] ) || 'cleared' === $status ? 'cleared' : 'in_qt';
		}
		$qt   = self::qt_fields( $checkin, $row['qt_start_override'] ?? null, $row['cleared_date'] ?? null, $status, (string) $today );
		$day  = self::day_number( $qt['qt_start_date'], (string) $today );
		$sale = self::sale_fields( $row['sale_ready_date'] ?? null, $row['batch_sale_date'] ?? null, $qt['qt_start_date'], (string) $today, $status, $days );

		return array_merge(
			array(
				'status'          => $status,
				'day'             => $day,
				'checkin_unknown' => ! self::is_date( $checkin ),
				'cleared_unknown' => 'cleared' === $status && empty( $row['cleared_date'] ),
			),
			$sale,
			array( 'state_label' => self::state_label( $status, $sale['sale_ready'] ) ),
			$qt
		);
	}

	/**
	 * 'in QT' / 'cleared' / 'ready' / 'closed'. A stay whose sale date has
	 * come is 'ready' whether it is cleared or not (the screens add the
	 * "still in the Spa" warning from ready_in_spa).
	 *
	 * @param string $status Status.
	 * @param bool   $ready  For sale (is_sale_ready()).
	 * @return string
	 */
	public static function state_label( $status, $ready ) {
		if ( 'closed' === $status ) {
			return 'closed';
		}
		if ( $ready ) {
			return 'ready';
		}
		return 'cleared' === $status ? 'cleared' : 'in QT';
	}

	/* ============================================================== */
	/*  Undo                                                           */
	/* ============================================================== */

	/**
	 * The event that reverses another one. Never a delete: the history
	 * keeps both. Null when there is nothing to reverse (a plain note).
	 *
	 * @param array $event        The event to undo (type, qty, from_tank_id, to_tank_id, note).
	 * @param array $state_before The state just before that event (for a count's previous
	 *                            qty_live, a sale-date note's previous own date, a QT start
	 *                            note's previous own QT start and an un-clear's previous
	 *                            cleared date or cleared_unknown).
	 * @param array $state_now    The state now, with every event (0.46.37): a count is then
	 *                            undone by its change — the fish that came or went after it
	 *                            stay (count_undo_qty()). Empty: the number before the count,
	 *                            as until 0.46.37.
	 * @return array|null type, qty, from_tank_id, to_tank_id, note.
	 */
	public static function compensating( array $event, array $state_before = array(), array $state_now = array() ) {
		$type = (string) ( $event['type'] ?? '' );
		$qty  = isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : null;
		$id   = (int) ( $event['id'] ?? 0 );
		$note = $id > 0 ? self::NOTE_UNDO . $id : 'undo';

		switch ( $type ) {
			case 'arrival':
			case 'loss':
			case 'sold':
				$n = null === $qty ? ( 'arrival' === $type ? 0 : 1 ) : $qty;
				if ( 0 === $n ) {
					return null;
				}
				return array(
					'type'         => $type,
					'qty'          => -$n,
					'from_tank_id' => null,
					'to_tank_id'   => 'arrival' === $type ? self::arrival_undo_tank( $event, $state_before, $state_now ) : null,
					'note'         => $note,
				);

			case 'move':
				if ( null !== $qty && 0 !== $qty ) {
					// A split (or its undo): give the fish back (or take them again).
					return array(
						'type'         => 'move',
						'qty'          => -$qty,
						'from_tank_id' => isset( $event['to_tank_id'] ) ? (int) $event['to_tank_id'] : null,
						'to_tank_id'   => isset( $event['from_tank_id'] ) ? (int) $event['from_tank_id'] : null,
						'note'         => $note,
					);
				}
				return array(
					'type'         => 'move',
					'qty'          => null,
					'from_tank_id' => isset( $event['to_tank_id'] ) ? (int) $event['to_tank_id'] : null,
					'to_tank_id'   => isset( $event['from_tank_id'] ) ? (int) $event['from_tank_id'] : null,
					'note'         => $note,
				);

			case 'clear':
				if ( null !== $qty && $qty < 0 ) {
					// The undo of an un-clear writes back what the stay held
					// just before: cleared on an unknown date, or on its date.
					// Nothing to give back when it was not cleared.
					if ( ! empty( $state_before['cleared_unknown'] ) ) {
						$back = self::NOTE_CLEARED_UNKNOWN;
					} elseif ( self::is_date( (string) ( $state_before['cleared_date'] ?? '' ) ) ) {
						$back = self::NOTE_CLEARED . $state_before['cleared_date'];
					} else {
						return null;
					}
					return array(
						'type'         => 'clear',
						'qty'          => null,
						'from_tank_id' => null,
						'to_tank_id'   => null,
						'note'         => $back,
					);
				}
				return array(
					'type'         => 'clear',
					'qty'          => -1,
					'from_tank_id' => null,
					'to_tank_id'   => null,
					'note'         => $note,
				);

			case 'count':
				return array(
					'type'         => 'count',
					'qty'          => self::count_undo_qty( $qty, $state_before, $state_now ),
					'from_tank_id' => null,
					'to_tank_id'   => null,
					'note'         => $note,
				);

			case 'note':
				$text = (string) ( $event['note'] ?? '' );
				if ( 0 === strpos( $text, self::NOTE_SALE_READY ) ) {
					return array(
						'type'         => 'note',
						'qty'          => null,
						'from_tank_id' => null,
						'to_tank_id'   => null,
						'note'         => self::NOTE_SALE_READY . (string) ( $state_before['sale_ready_override'] ?? '' ),
					);
				}
				if ( 0 === strpos( $text, self::NOTE_CHECKIN ) ) {
					return array(
						'type'         => 'note',
						'qty'          => null,
						'from_tank_id' => null,
						'to_tank_id'   => null,
						'note'         => self::NOTE_CHECKIN . (string) ( $state_before['checkin_date'] ?? '' ),
					);
				}
				if ( 0 === strpos( $text, self::NOTE_QT_START ) ) {
					// Back to the QT start the group held just before (none: back to the Received day).
					return array(
						'type'         => 'note',
						'qty'          => null,
						'from_tank_id' => null,
						'to_tank_id'   => null,
						'note'         => self::NOTE_QT_START . (string) ( $state_before['qt_start_override'] ?? '' ),
					);
				}
				return null;

			default:
				return null;
		}
	}

	/**
	 * The number a count's Undo writes (pure, 0.46.37): a step back. What
	 * the count changed (counted − the fish just before it) is taken off
	 * the fish in the group now, so a bag put in, or a fish lost, after
	 * the count stays as it is. Never below 0. A count that is the group's
	 * last entry gives the number before it, as it always did. Without the
	 * state now: the number before the count (until 0.46.37 always so, and
	 * every fish that came in after the count was gone from the group
	 * while its line still counted it).
	 *
	 * @param int|null $counted      The count's number.
	 * @param array    $state_before The state just before the count.
	 * @param array    $state_now    The state now (qty_live), or empty.
	 * @return int
	 */
	public static function count_undo_qty( $counted, array $state_before, array $state_now = array() ) {
		$before = max( 0, (int) ( $state_before['qty_live'] ?? 0 ) );
		if ( null === $counted || (int) $counted < 0 || ! isset( $state_now['qty_live'] ) ) {
			return $before;
		}
		return max( 0, (int) $state_now['qty_live'] - ( (int) $counted - $before ) );
	}

	/**
	 * The tank an arrival's Undo puts its group back in (pure, 0.46.37),
	 * or null (the group stays where it is, as before). Only for the
	 * arrival that opened an emptied group in another tank (a bag of the
	 * line after a count of 0, the desk's check-in that takes an emptied
	 * group again): the group was empty just before it, stands in the
	 * arrival's tank now, and is empty again after the Undo. The Undo then
	 * takes back everything that arrival did, the tank too; a count's Undo
	 * after it brings the fish back in the tank they were counted in.
	 *
	 * @param array $event        The arrival.
	 * @param array $state_before The state just before it.
	 * @param array $state_now    The state now (empty: not known, null).
	 * @return int|null
	 */
	public static function arrival_undo_tank( array $event, array $state_before, array $state_now ) {
		$to   = (int) ( $event['to_tank_id'] ?? 0 );
		$was  = (int) ( $state_before['tank_id'] ?? 0 );
		$qty  = (int) ( $event['qty'] ?? 0 );
		if ( $to <= 0 || $was <= 0 || $was === $to || $qty <= 0 || ! isset( $state_now['qty_live'], $state_now['tank_id'] ) ) {
			return null;
		}
		if ( (int) ( $state_before['qty_live'] ?? 0 ) > 0 || (int) $state_now['tank_id'] !== $to || (int) $state_now['qty_live'] - $qty > 0 ) {
			return null;
		}
		return $was;
	}

	/**
	 * Where a count's Undo would put its change, when that is not the tank
	 * the group stands in now (pure, 0.46.37) — else null. The fish a count
	 * took off (or found) were in the tank it was made in; they go on with
	 * the group only by a whole move made while the group still stood in
	 * their tank with fish in it. A group emptied by the count and opened
	 * again elsewhere by a later bag, or moved while empty, stands in
	 * another tank than those fish: the Undo would add them to (or take
	 * them from) a tank they were never in. Null too when the Undo changes
	 * nothing.
	 *
	 * @param array   $stay     The group (its row: the replay's fallbacks).
	 * @param array[] $events   Its events.
	 * @param int     $count_id The count.
	 * @param string  $today    Site date.
	 * @return array{counted: int, tank: int, now: int, live: int, change: int, at: int}|null
	 *         counted = the tank it was counted in, tank = where those fish are, now = the group's
	 *         tank now, live = its fish now, change = fish the Undo adds (below 0: takes),
	 *         at = the entry that put those fish in that tank (the count, or a whole move).
	 */
	public static function count_undo_elsewhere( array $stay, array $events, $count_id, $today ) {
		$sorted = self::sort_events( $events );
		$upto   = array();
		$count  = null;
		$after  = array();
		foreach ( $sorted as $event ) {
			if ( null !== $count ) {
				$after[] = $event;
				continue;
			}
			if ( (int) ( $event['id'] ?? 0 ) === (int) $count_id ) {
				$count = $event;
				continue;
			}
			$upto[] = $event;
		}
		if ( ! $count || 'count' !== (string) ( $count['type'] ?? '' ) || null === ( $count['qty'] ?? null ) || (int) $count['qty'] < 0 || 0 === strpos( (string) ( $count['note'] ?? '' ), self::NOTE_UNDO ) ) {
			return null;
		}
		$then    = self::state( $stay, $upto, $today );
		$counted = (int) ( $then['tank_id'] ?? 0 );
		$fish    = $counted;
		$at      = (int) $count['id'];
		$upto[]  = $count;
		foreach ( $after as $event ) {
			if ( self::is_whole_move( $event ) && ! empty( $event['to_tank_id'] ) ) {
				$prev = self::state( $stay, $upto, $today );
				if ( (int) ( $prev['tank_id'] ?? 0 ) === $fish && (int) $prev['qty_live'] > 0 ) {
					$fish = (int) $event['to_tank_id']; // The fish went with the group.
					$at   = (int) ( $event['id'] ?? 0 );
				}
			}
			$upto[] = $event;
		}
		$now = self::state( $stay, $events, $today );
		if ( $fish <= 0 || empty( $now['tank_id'] ) || (int) $now['tank_id'] === $fish ) {
			return null;
		}
		$change = self::count_undo_qty( (int) $count['qty'], $then, $now ) - (int) $now['qty_live'];
		if ( 0 === $change ) {
			return null;
		}
		return array(
			'counted' => $counted,
			'tank'    => $fish,
			'now'     => (int) $now['tank_id'],
			'live'    => (int) $now['qty_live'],
			'change'  => $change,
			'at'      => $at,
		);
	}

	/**
	 * Whether a count's Undo would take more fish than the group holds
	 * (pure, 0.46.37): the count added fish and some of them died, were
	 * sold or moved since, so the step back (count_undo_qty()) would have
	 * to go below 0. Undoing it at 0 would make fish up when what came
	 * after is undone in turn: what came after is undone first.
	 *
	 * @param array   $stay     The group (its row: the replay's fallbacks).
	 * @param array[] $events   Its events.
	 * @param int     $count_id The count.
	 * @param string  $today    Site date.
	 * @return bool
	 */
	public static function count_undo_short( array $stay, array $events, $count_id, $today ) {
		$count  = null;
		$before = array();
		foreach ( self::sort_events( $events ) as $event ) {
			if ( (int) ( $event['id'] ?? 0 ) === (int) $count_id ) {
				$count = $event;
				break;
			}
			$before[] = $event;
		}
		if ( ! $count || 'count' !== (string) ( $count['type'] ?? '' ) || null === ( $count['qty'] ?? null ) || (int) $count['qty'] < 0 ) {
			return false;
		}
		$then = max( 0, (int) self::state( $stay, $before, $today )['qty_live'] );
		$now  = max( 0, (int) self::state( $stay, $events, $today )['qty_live'] );
		return $now - ( (int) $count['qty'] - $then ) < 0;
	}

	/**
	 * Whether a full recount was replaced by a later one (pure, 0.46.37):
	 * a count that is not an undo and not undone, and sorts after it
	 * (event_at, then id). The later count set the number on its own, so
	 * the earlier one's Undo would take its change off a number it never
	 * made: the later count is undone first.
	 *
	 * @param array[] $events   The group's events.
	 * @param int     $count_id The count.
	 * @return bool
	 */
	public static function count_replaced( array $events, $count_id ) {
		$seen = false;
		foreach ( self::sort_events( $events ) as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( $id === (int) $count_id ) {
				$seen = true;
				continue;
			}
			if ( ! $seen || 'count' !== (string) ( $event['type'] ?? '' ) || null === ( $event['qty'] ?? null ) || (int) $event['qty'] < 0 ) {
				continue;
			}
			if ( 0 !== strpos( (string) ( $event['note'] ?? '' ), self::NOTE_UNDO ) && ! self::is_undone( $events, $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether one event sorts after another (pure): by event_at, then id —
	 * the order a group's fish are worked out in (sort_events()).
	 *
	 * @param array $a An event.
	 * @param array $b Another one.
	 * @return bool True when $a comes after $b.
	 */
	public static function sorts_after( array $a, array $b ) {
		$t = strcmp( (string) ( $a['event_at'] ?? '' ), (string) ( $b['event_at'] ?? '' ) );
		return 0 !== $t ? $t > 0 : (int) ( $a['id'] ?? 0 ) > (int) ( $b['id'] ?? 0 );
	}

	/**
	 * Whether an event was already undone: a later event of the stay
	 * carries the note 'undo of #<id>'. The undo button can be tapped
	 * twice (or the same ids posted twice); the second must write nothing.
	 *
	 * @param array[] $events   The stay's events (any order).
	 * @param int     $event_id The event.
	 * @return bool
	 */
	public static function is_undone( array $events, $event_id ) {
		$event_id = (int) $event_id;
		if ( $event_id <= 0 ) {
			return false;
		}
		$note = self::NOTE_UNDO . $event_id;
		foreach ( $events as $event ) {
			if ( $note === (string) ( $event['note'] ?? '' ) && (int) ( $event['id'] ?? 0 ) !== $event_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The ids every 'undo of #<id>' note in a list points at (so a list
	 * can hide the Undo button on events already undone).
	 *
	 * @param array[] $events Events.
	 * @return int[]
	 */
	public static function undone_ids( array $events ) {
		$out = array();
		foreach ( $events as $event ) {
			$note = (string) ( $event['note'] ?? '' );
			if ( 0 === strpos( $note, self::NOTE_UNDO ) && ctype_digit( substr( $note, strlen( self::NOTE_UNDO ) ) ) ) {
				$out[] = (int) substr( $note, strlen( self::NOTE_UNDO ) );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Whether an event looks like a reversal (so the lists can mark it).
	 *
	 * @param array $event Event.
	 * @return bool
	 */
	public static function is_reversal( array $event ) {
		$qty = isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : null;
		if ( null !== $qty && $qty < 0 && in_array( (string) ( $event['type'] ?? '' ), array( 'arrival', 'loss', 'sold', 'clear', 'move' ), true ) ) {
			return true;
		}
		return 0 === strpos( (string) ( $event['note'] ?? '' ), 'undo' );
	}

	/**
	 * Whether a move event moved a whole group (as opposed to a split).
	 *
	 * @param array $event Event.
	 * @return bool
	 */
	public static function is_whole_move( array $event ) {
		$qty = isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : null;
		return 'move' === (string) ( $event['type'] ?? '' ) && ( null === $qty || 0 === $qty );
	}
}
