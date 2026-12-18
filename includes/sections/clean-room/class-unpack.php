<?php
/**
 * Unpack a fish order on the phone (0.46.36) — the PURE rules. One bag
 * at a time: the owner taps the fish (or says the bag), the phone reads
 * back what it understood, and nothing is written before the one big
 * Yes. A bag writes what "Check in received fish" writes for one line:
 * the first bag of a line IS Orders::check_in() for that line; a later
 * bag is one more arrival on the line's own group (its DOA a loss noted
 * "doa", a split for each further tank). The only new text is the
 * arrival's note, "bag:<key>" (+ " · 6 in" when measured, + " · cost
 * 12.34" on a line's first bag: what that bag wrote as the landed cost
 * per fish). No table, column, option or upgrade step.
 *
 * The note does three jobs: the line's received / DOA counts are worked
 * out again from the events ONLY for a line whose own group has such an
 * arrival (a line checked in at the desk, or reconciled by "This is what
 * ARRIVED", keeps its typed numbers); a bag sent twice (the same key) is
 * written once; History says "unpacked on the phone".
 *
 * The owner's three decisions of this feature, one place each:
 *  - a fish measured exactly on the line between two sizes: the smaller
 *    one, the other a tap away — Parser::BOUNDARY_PICKS_SMALLER;
 *  - a bag more than LATE_BAG_DAYS days after the order's Received day:
 *    refused, "make a fish order of its own" (0.46.38.1: 14 days, the
 *    same number as a late QT start; was 1);
 *  - a later bag of a line measured at another size: it goes in at the
 *    line's size, the inches in its history — LATER_BAG_TAKES_LINE_SIZE.
 *
 * The store-bound half is Unpack_Bag; the sentence reader Unpack_Parser.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Unpack
 */
class Unpack {

	/**
	 * The arrival note of a bag: "bag:<key>".
	 *
	 * @var string
	 */
	const BAG_NOTE = 'bag:';

	/**
	 * A bag goes into at most this many tanks: a bag of N tanks takes back
	 * 2 + 3 × (N − 1) events with its Undo (+ a QT start note), and Undo
	 * takes at most 20.
	 *
	 * @var int
	 */
	const MAX_TANKS = 6;

	/**
	 * The owner's decision 5 (0.46.36, changed 0.46.38.1): a bag may come
	 * in up to this many days after the order's Received day — the fish
	 * were unpacked at the desk on the day and are confirmed later on the
	 * phone, tank by tank. The bags are still dated the Received day (noon,
	 * or the day kept in the note), so the fish count their quarantine days
	 * from the day they came in, never from the day they were confirmed.
	 * Until 0.46.38.1 this was 1 ("its fish would count their quarantine
	 * days from the wrong day"); the one escape it left — answering "Today"
	 * to "When did these fish come in?" — moved the order's Received day,
	 * which is what that rule feared. The same number as a late QT start
	 * (Replay::QT_START_MAX_LATE), so one number says how late is late.
	 * Later than that: refused with late_text().
	 *
	 * @var int
	 */
	const LATE_BAG_DAYS = Replay::QT_START_MAX_LATE;

	/**
	 * A Received day more than this many days before today is said on the
	 * phone wherever a bag is read back (late_note()): "Received 12-14-26,
	 * 4 days ago". Today and yesterday (unpacking past midnight) say nothing
	 * more, as before.
	 *
	 * @var int
	 */
	const LATE_NOTE_DAYS = 1;

	/**
	 * The owner's decision 6 (0.46.36): a later bag of a line measured at
	 * another size goes in at the size of the line (its first bag); the
	 * measured inches are written in its history and the read-back says
	 * so. False = such a bag is refused ("add it as a fish not on this
	 * order"), so the other size gets a line of its own.
	 *
	 * @var bool
	 */
	const LATER_BAG_TAKES_LINE_SIZE = true;

	/**
	 * The most lines an order holds (Orders::normalize_lines()'s limit).
	 *
	 * @var int
	 */
	const MAX_LINES = 400;

	/**
	 * At most this many waiting orders on the tank picker.
	 *
	 * @var int
	 */
	const PICKER_ROWS = 3;

	/* ============================================================== */
	/*  The note                                                       */
	/* ============================================================== */

	/**
	 * A retry key as the phone makes it: letters and digits, 6 to 32.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function key_ok( $key ) {
		return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9]{6,32}$/', $key );
	}

	/**
	 * The arrival note of a bag.
	 *
	 * @param string     $key    The bag's key.
	 * @param float|null $inches Measured inches (null = not measured).
	 * @param float|null $cost   The landed cost per fish this (first) bag wrote on the group.
	 * @return string
	 */
	public static function bag_note( $key, $inches = null, $cost = null ) {
		$note = self::BAG_NOTE . (string) $key;
		if ( null !== $inches && (float) $inches > 0 ) {
			$note .= ' · ' . self::inches_text( $inches ) . ' in';
		}
		if ( null !== $cost && is_numeric( $cost ) ) {
			$note .= ' · cost ' . number_format( (float) $cost, 2, '.', '' );
		}
		return $note;
	}

	/**
	 * A bag note read back: its key, the inches and the cost, or null
	 * for any other note.
	 *
	 * @param string $note An event note.
	 * @return array{key: string, inches: float|null, cost: float|null}|null
	 */
	public static function parse_bag_note( $note ) {
		// Plain string functions on purpose (0.46.37): no pattern holding a
		// non-ASCII character, which a PCRE library may read differently.
		// The same answers as the pattern it replaces: "bag:", a key of 6
		// to 32 letters and digits, then parts, each Replay::NOTE_PART and
		// a text (no middle dot in it, never empty), up to the end (a last
		// line break allowed).
		$note = (string) $note;
		if ( 0 !== strpos( $note, self::BAG_NOTE ) || 1 !== preg_match( '//u', $note ) ) {
			return null; // Not a bag's, or not UTF-8 text.
		}
		$rest = (string) substr( $note, strlen( self::BAG_NOTE ) );
		$len  = strspn( $rest, 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789' );
		if ( $len < 6 || $len > 32 ) {
			return null;
		}
		$key   = (string) substr( $rest, 0, $len );
		$parts = (string) substr( $rest, $len );
		if ( "\n" === $parts ) {
			$parts = '';
		} elseif ( '' !== $parts ) {
			$dot    = trim( Replay::NOTE_PART );
			$pieces = explode( $dot, $parts );
			$last   = count( $pieces ) - 1;
			if ( $last < 1 || ' ' !== $pieces[0] ) {
				return null;
			}
			for ( $i = 1; $i <= $last; $i++ ) {
				$text = (string) $pieces[ $i ];
				if ( $i < $last ) {
					if ( strlen( $text ) < 3 || ' ' !== $text[0] || ' ' !== substr( $text, -1 ) ) {
						return null;
					}
				} elseif ( strlen( $text ) < 2 || ' ' !== $text[0] ) {
					return null;
				}
			}
		}
		$out = array(
			'key'    => $key,
			'inches' => null,
			'cost'   => null,
		);
		foreach ( explode( Replay::NOTE_PART, $parts ) as $index => $part ) {
			if ( 0 === $index ) {
				continue; // Before the first part: nothing.
			}
			if ( null === $out['inches'] ) {
				$number = self::leading_number( $part );
				$after  = (string) substr( $part, strlen( $number ) );
				if ( '' !== $number && 0 === strpos( $after, ' in' ) && ( 3 === strlen( $after ) || false === strpos( 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789_', $after[3] ) ) ) {
					$out['inches'] = (float) $number;
				}
			}
			if ( null === $out['cost'] && 0 === strpos( $part, 'cost ' ) ) {
				$number = self::leading_number( (string) substr( $part, 5 ) );
				if ( '' !== $number ) {
					$out['cost'] = (float) $number;
				}
			}
		}
		return $out;
	}

	/**
	 * The number a text starts with (pure): digits, then a point and
	 * digits when a digit follows the point — '' when it does not start
	 * with a digit.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function leading_number( $text ) {
		$text  = (string) $text;
		$whole = strspn( $text, '0123456789' );
		if ( 0 === $whole ) {
			return '';
		}
		$fraction = '.' === substr( $text, $whole, 1 ) ? strspn( $text, '0123456789', $whole + 1 ) : 0;
		return (string) substr( $text, 0, $whole + ( $fraction > 0 ? 1 + $fraction : 0 ) );
	}

	/**
	 * The part of a first bag's note that says its line was marked "did
	 * not come" before it (0.46.37): when every bag of the line is taken
	 * back, the line is "did not come" again, not "still to unpack".
	 *
	 * @var string
	 */
	const NOT_CAME_BEFORE = 'did not come before';

	/**
	 * Whether a line whose bags were all taken back was marked "did not
	 * come" before them (pure): the latest bag that came into an empty
	 * group (its line's first bag) says so in its note (NOT_CAME_BEFORE).
	 * A group with no such bag: false, as before.
	 *
	 * @param array[] $events The line's own group's events.
	 * @return bool
	 */
	public static function not_came_before( array $events ) {
		usort(
			$events,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);
		$net  = 0;
		$mark = false;
		foreach ( $events as $event ) {
			$note = (string) ( $event['note'] ?? '' );
			if ( 'arrival' !== (string) ( $event['type'] ?? '' ) || 0 === strpos( $note, 'split from #' ) || false !== strpos( $note, ' · split from #' ) ) {
				continue;
			}
			$qty = (int) ( $event['qty'] ?? 0 );
			if ( $qty > 0 && $net <= 0 && self::is_bag_note( $note ) ) {
				$mark = in_array( self::NOT_CAME_BEFORE, explode( ' · ', $note ), true ); // The line's latest first bag.
			}
			$net += $qty;
		}
		return $mark;
	}

	/**
	 * The part of a first bag's note that keeps the Received number typed
	 * at the desk for its line (0.46.38.1 review): "typed at the desk 4".
	 *
	 * @var string
	 */
	const TYPED_BEFORE = 'typed at the desk ';

	/**
	 * The Received number typed at the desk before a line's bags (pure):
	 * the latest bag that came into an empty group (its line's first bag)
	 * keeps it in its note (TYPED_BEFORE). Null when it holds none — every
	 * bag taken back then leaves the line with no Received number, as
	 * before.
	 *
	 * @param array[] $events The line's own group's events.
	 * @return int|null
	 */
	public static function typed_before( array $events ) {
		usort(
			$events,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);
		$net   = 0;
		$typed = null;
		foreach ( $events as $event ) {
			$note = (string) ( $event['note'] ?? '' );
			if ( 'arrival' !== (string) ( $event['type'] ?? '' ) || 0 === strpos( $note, 'split from #' ) || false !== strpos( $note, ' · split from #' ) ) {
				continue;
			}
			$qty = (int) ( $event['qty'] ?? 0 );
			if ( $qty > 0 && $net <= 0 && self::is_bag_note( $note ) ) {
				$typed = null; // The line's latest first bag.
				foreach ( explode( Replay::NOTE_PART, $note ) as $part ) {
					if ( 0 === strpos( $part, self::TYPED_BEFORE ) && ctype_digit( (string) substr( $part, strlen( self::TYPED_BEFORE ) ) ) ) {
						$typed = (int) substr( $part, strlen( self::TYPED_BEFORE ) );
					}
				}
			}
			$net += $qty;
		}
		return $typed;
	}

	/**
	 * Whether a note is a bag's.
	 *
	 * @param string $note Note.
	 * @return bool
	 */
	public static function is_bag_note( $note ) {
		return null !== self::parse_bag_note( $note );
	}

	/**
	 * Inches as a person reads them: 6, 2.5.
	 *
	 * @param float $inches Inches.
	 * @return string
	 */
	public static function inches_text( $inches ) {
		return rtrim( rtrim( number_format( (float) $inches, 2, '.', '' ), '0' ), '.' );
	}

	/* ============================================================== */
	/*  A group's events                                               */
	/* ============================================================== */

	/**
	 * Whether a group has an arrival noted "bag:" (undone or not).
	 *
	 * @param array[] $events The group's events.
	 * @return bool
	 */
	public static function has_bag_arrival( array $events ) {
		foreach ( $events as $event ) {
			if ( 'arrival' === (string) ( $event['type'] ?? '' ) && self::is_bag_note( (string) ( $event['note'] ?? '' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The cost a line's first bag wrote on its groups (the earliest bag
	 * arrival's note), or null.
	 *
	 * @param array[] $events The line's own group's events.
	 * @return float|null
	 */
	public static function bag_cost( array $events ) {
		foreach ( Replay::sort_events( $events ) as $event ) {
			if ( 'arrival' !== (string) ( $event['type'] ?? '' ) ) {
				continue;
			}
			$bag = self::parse_bag_note( (string) ( $event['note'] ?? '' ) );
			if ( $bag && null !== $bag['cost'] ) {
				return $bag['cost'];
			}
		}
		return null;
	}

	/**
	 * The fish that came in on a group, net: every arrival (an undone one
	 * counts its negative undo) — what its line arrived.
	 *
	 * @param array[] $events The group's events.
	 * @return int
	 */
	public static function net_arrived( array $events ) {
		$net = 0;
		foreach ( $events as $event ) {
			if ( 'arrival' === (string) ( $event['type'] ?? '' ) && 0 !== strpos( (string) ( $event['note'] ?? '' ), 'split from #' ) && false === strpos( (string) ( $event['note'] ?? '' ), ' · split from #' ) ) {
				$net += (int) ( $event['qty'] ?? 0 );
			}
		}
		return max( 0, $net );
	}

	/**
	 * Whether the Undo of an arrival is refused because fish of its group
	 * were split on into other tanks (pure). Until 0.46.36 any standing
	 * split refused it (Front_Desk::split_on()): the fish that moved on
	 * would be left as groups of a line that never arrived. With two bags
	 * on one group, bag 2's arrival must be undoable while bag 1's split
	 * stands: refused only when a split stands AND the group's OTHER
	 * arrivals (net, without this one) are fewer than the fish in its
	 * standing splits. A group with one arrival — all data before this
	 * version, every desk check-in — gets exactly the old answer.
	 * Also refused while a split made right after this arrival (before
	 * the group's next arrival — the bag's own split) still stands: its
	 * fish came out of this bag, so taking the bag back alone would leave
	 * them counted in the wrong tanks.
	 *
	 * @param array[] $events     The group's events.
	 * @param int     $arrival_id The arrival to undo.
	 * @return bool
	 */
	public static function arrival_undo_blocked( array $events, $arrival_id ) {
		$split = 0;
		foreach ( $events as $event ) {
			if ( 'move' === (string) ( $event['type'] ?? '' ) && 0 === strpos( (string) ( $event['note'] ?? '' ), 'split to #' ) && ! Replay::is_undone( $events, (int) ( $event['id'] ?? 0 ) ) ) {
				$split += max( 1, (int) ( $event['qty'] ?? 0 ) );
			}
		}
		if ( $split <= 0 ) {
			return false;
		}
		$next = 0; // The group's next arrival after this one (0: none).
		foreach ( $events as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( 'arrival' === (string) ( $event['type'] ?? '' ) && $id > (int) $arrival_id && 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && ( 0 === $next || $id < $next ) ) {
				$next = $id;
			}
		}
		foreach ( $events as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( 'move' === (string) ( $event['type'] ?? '' ) && 0 === strpos( (string) ( $event['note'] ?? '' ), 'split to #' ) && $id > (int) $arrival_id && ( 0 === $next || $id < $next ) && ! Replay::is_undone( $events, $id ) ) {
				return true; // A split of this bag's own fish still stands.
			}
		}
		$others = 0;
		foreach ( $events as $event ) {
			if ( 'arrival' !== (string) ( $event['type'] ?? '' ) || (int) ( $event['id'] ?? 0 ) === (int) $arrival_id ) {
				continue;
			}
			$note = (string) ( $event['note'] ?? '' );
			if ( Replay::NOTE_UNDO . (int) $arrival_id === $note ) {
				continue; // This arrival's own undo (it is not undone here, or the caller would not ask).
			}
			$others += (int) ( $event['qty'] ?? 0 );
		}
		return $others < $split;
	}

	/**
	 * Whether the Undo of an arrival is refused because fewer fish are in
	 * its group than it brought (pure): some died, were sold or were moved
	 * on since, so taking all of them back would make fish up or leave the
	 * group's books below 0. Since 0.46.37 for every arrival: until then a
	 * group with one arrival that was not a bag (a desk check-in) kept the
	 * old answer, so History took back a check-in whose fish had died on
	 * arrival or were lost, the loss stayed, and the group held fewer than
	 * 0 inside while the screens showed 0 — the next fish into that group
	 * filled the hole (the phone or the desk said 3 went in, the tank held
	 * 1). The loss is undone first, then the arrival.
	 *
	 * @param array[] $events     The group's events.
	 * @param int     $arrival_id The arrival to undo.
	 * @param int     $live       Fish in the group when this arrival would be undone.
	 * @return bool
	 */
	public static function arrival_undo_short( array $events, $arrival_id, $live ) {
		$arrival = null;
		foreach ( $events as $event ) {
			if ( 'arrival' !== (string) ( $event['type'] ?? '' ) || 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) || (int) ( $event['qty'] ?? 0 ) <= 0 ) {
				continue;
			}
			if ( (int) ( $event['id'] ?? 0 ) === (int) $arrival_id ) {
				$arrival = $event;
			}
		}
		if ( ! $arrival ) {
			return false;
		}
		return (int) $live < (int) $arrival['qty'];
	}

	/**
	 * The words of arrival_undo_short().
	 *
	 * @return string
	 */
	public static function undo_short_text() {
		return __( 'Some of these fish died, were sold or were moved since they came in. Undo that first, then the arrival.', 'fishotel-misc-plugin' );
	}

	/**
	 * The row that took fish out of an arrival's group after it and still
	 * stands (pure, 0.46.37, fix round 7), or null: a loss of any reason
	 * (dead on arrival included, the bag's own too), a sale, a shipment or
	 * a pull — after the arrival in the order the group's fish are worked
	 * out (event_at, then id), not an undo, not undone, and not among the
	 * rows this Undo takes back. While it stands the arrival is not taken
	 * back: nobody can tell whose fish died or went, so another bag's fish
	 * must never fill the gap (arrival_undo_short() counts every live fish
	 * of the group). A row that sorts before the arrival does not count.
	 * Nor (fix round 8) the dead-on-arrival row ANOTHER arrival of the group
	 * wrote with itself (own_dead_arrival()) while that arrival stands:
	 * those fish came out of that arrival's own number.
	 *
	 * @param array[] $events     The group's events.
	 * @param int     $arrival_id The arrival to undo.
	 * @param int[]   $ids        The rows this Undo takes back.
	 * @return array|null The row.
	 */
	public static function arrival_undo_taken( array $events, $arrival_id, array $ids = array() ) {
		$arrival = null;
		foreach ( $events as $event ) {
			if ( (int) ( $event['id'] ?? 0 ) === (int) $arrival_id && 'arrival' === (string) ( $event['type'] ?? '' ) ) {
				$arrival = $event;
			}
		}
		if ( ! $arrival || 0 === strpos( (string) ( $arrival['note'] ?? '' ), Replay::NOTE_UNDO ) ) {
			return null;
		}
		$ids = array_map( 'intval', $ids );
		foreach ( Replay::sort_events( $events ) as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( ! in_array( (string) ( $event['type'] ?? '' ), array( 'loss', 'sold' ), true ) || ! Replay::sorts_after( $event, $arrival ) || in_array( $id, $ids, true ) ) {
				continue;
			}
			if ( null !== ( $event['qty'] ?? null ) && (int) $event['qty'] <= 0 ) {
				continue; // An undo row gives fish back; a row of 0 took none.
			}
			if ( 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) || Replay::is_undone( $events, $id ) ) {
				continue;
			}
			$own = self::own_dead_arrival( $events, $id );
			if ( $own > 0 && $own !== (int) $arrival_id && ! in_array( $own, $ids, true ) && ! Replay::is_undone( $events, $own ) ) {
				continue; // Fix round 8: another bag's own dead fish came out of that bag's number, not this one's.
			}
			return $event;
		}
		return null;
	}

	/**
	 * The words of arrival_undo_taken().
	 *
	 * @return string
	 */
	public static function undo_taken_text() {
		return __( 'A fish of this group died, was lost, sold or shipped after these fish came in. Undo that entry first, then this one.', 'fishotel-misc-plugin' );
	}

	/**
	 * Whether the Undo of an arrival is refused because its group was
	 * counted after it (pure, 0.46.37): a full recount sets how many fish
	 * are in the group, so taking the bag back after it would leave fish
	 * in a group no arrival brought — the line would look waiting while its
	 * group still holds fish, and its next bag could not be read back
	 * truly. The count is undone first, then the arrival. A count that was
	 * undone, or the undo of a count, does not stand. The same arrivals as
	 * arrival_undo_short() (noted "bag:", or a group with two or more
	 * arrivals); a group with one arrival from anywhere else keeps the old
	 * answer.
	 *
	 * @param array[] $events     The group's events.
	 * @param int     $arrival_id The arrival to undo.
	 * @return bool
	 */
	public static function arrival_undo_counted( array $events, $arrival_id ) {
		$arrival = null;
		$count   = 0;
		foreach ( $events as $event ) {
			if ( 'arrival' !== (string) ( $event['type'] ?? '' ) || 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) || (int) ( $event['qty'] ?? 0 ) <= 0 ) {
				continue;
			}
			if ( (int) ( $event['id'] ?? 0 ) === (int) $arrival_id ) {
				$arrival = $event;
			}
			if ( ! Replay::is_undone( $events, (int) ( $event['id'] ?? 0 ) ) ) {
				$count++;
			}
		}
		if ( ! $arrival || ( $count < 2 && ! self::is_bag_note( (string) ( $arrival['note'] ?? '' ) ) ) ) {
			return false;
		}
		foreach ( $events as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			// After it in the order the group's fish are worked out (event_at, then id), not by id
			// alone: a later bag 0.46.36 wrote at noon of its Received day has a larger id than the
			// count it went in under, yet sorts before it — the count stands over it too.
			if ( 'count' !== (string) ( $event['type'] ?? '' ) || $id === (int) $arrival_id || ! Replay::sorts_after( $event, $arrival ) ) {
				continue;
			}
			if ( 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) || Replay::is_undone( $events, $id ) ) {
				continue;
			}
			if ( null !== ( $event['qty'] ?? null ) && (int) $event['qty'] >= 0 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a full recount that still stands sorts after an entry (pure,
	 * 0.46.37): a count, not an undo and not undone, later in the order a
	 * group's fish are worked out (event_at, then id). The count set the
	 * number on its own: a loss or sale taken back from under it would
	 * make a fish up, and an arrival short of fish because a count lowered
	 * them is refused with the count's words, not with "died, were sold
	 * or were moved".
	 *
	 * @param array[] $events   The group's events.
	 * @param int     $event_id The entry.
	 * @return bool
	 */
	public static function counted_since( array $events, $event_id ) {
		$entry = null;
		foreach ( $events as $event ) {
			if ( (int) ( $event['id'] ?? 0 ) === (int) $event_id ) {
				$entry = $event;
			}
		}
		if ( ! $entry ) {
			return false;
		}
		foreach ( $events as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( 'count' !== (string) ( $event['type'] ?? '' ) || $id === (int) $event_id || ! Replay::sorts_after( $event, $entry ) || null === ( $event['qty'] ?? null ) || (int) $event['qty'] < 0 ) {
				continue;
			}
			if ( 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && ! Replay::is_undone( $events, $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The whole move that took a group on after another whole move and
	 * still stands (pure, 0.46.37), or null: the first one's Undo would put
	 * the group back in a tank it left twice ago, while it stands in the
	 * later move's tank.
	 *
	 * @param array[] $events  The group's events.
	 * @param int     $move_id The move.
	 * @return array|null The later move.
	 */
	public static function moved_on_since( array $events, $move_id ) {
		$move = null;
		foreach ( $events as $event ) {
			if ( (int) ( $event['id'] ?? 0 ) === (int) $move_id ) {
				$move = $event;
			}
		}
		if ( ! $move || ! Replay::is_whole_move( $move ) ) {
			return null;
		}
		$later = null;
		foreach ( Replay::sort_events( $events ) as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( $id === (int) $move_id || ! Replay::is_whole_move( $event ) || ! Replay::sorts_after( $event, $move ) ) {
				continue;
			}
			if ( 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && ! Replay::is_undone( $events, $id ) ) {
				$later = $event;
			}
		}
		return $later;
	}

	/**
	 * The words that refuse the Undo of a loss or a sale while a count
	 * made after it stands (counted_since()). The way out: the count's
	 * Undo, then this one. A new Full recount only sets the number of
	 * fish (the entry still stands), so the words offer it for that only
	 * (fix round 8; unpack-split-undo-test.php 13).
	 *
	 * @return string
	 */
	public static function loss_counted_text() {
		return __( 'This group was counted after this entry. Undo the count first, then this one. If only the number of fish is wrong, do a new Full recount instead.', 'fishotel-misc-plugin' );
	}

	/**
	 * The words that refuse the Undo of a move while the group was moved
	 * on since (moved_on_since()).
	 *
	 * @param int $tank The tank the group stands in now.
	 * @return string
	 */
	public static function moved_on_text( $tank ) {
		/* translators: %d: tank number */
		return sprintf( __( 'This group was moved on since, to Tank %d. Undo that move first, then this one.', 'fishotel-misc-plugin' ), (int) $tank );
	}

	/**
	 * The words that refuse an arrival's Undo while fish of its group
	 * were split on into other tanks and that split is not part of the
	 * Undo (arrival_undo_blocked()).
	 *
	 * @return string
	 */
	public static function split_on_text() {
		return __( 'Some of these fish were split on into other tanks. Undo those moves first, then the arrival.', 'fishotel-misc-plugin' );
	}

	/**
	 * The words of arrival_undo_counted().
	 *
	 * @return string
	 */
	public static function undo_counted_text() {
		return __( 'These fish were counted since they came in. Undo the count first, then the arrival.', 'fishotel-misc-plugin' );
	}

	/* ============================================================== */
	/*  A split's rows (0.46.37, fix round 5)                          */
	/* ============================================================== */

	/**
	 * The group a split row names (pure): a move noted "split to #N" names
	 * the split-off group N; 0 for any other event.
	 *
	 * @param array $event An event.
	 * @return int
	 */
	public static function split_sister( array $event ) {
		$note = (string) ( $event['note'] ?? '' );
		if ( 'move' !== (string) ( $event['type'] ?? '' ) || 0 !== strpos( $note, 'split to #' ) ) {
			return 0;
		}
		$rest   = substr( $note, strlen( 'split to #' ) );
		$digits = strspn( $rest, '0123456789' );
		return $digits > 0 ? (int) substr( $rest, 0, $digits ) : 0;
	}

	/**
	 * The split-off group's two rows of a split (pure): its arrival noted
	 * "split from #<first>" and its move, the first move written after that
	 * arrival (Store::split_events() writes only a clear or notes between
	 * them). Null when the group holds no such pair.
	 *
	 * @param array[] $sister_events The split-off group's events.
	 * @param int     $first_id      The group it was split off.
	 * @return array{arrival: array, move: array}|null
	 */
	public static function split_off_rows( array $sister_events, $first_id ) {
		$by_id = $sister_events;
		usort(
			$by_id,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);
		$arrival = null;
		foreach ( $by_id as $event ) {
			$type = (string) ( $event['type'] ?? '' );
			if ( null === $arrival ) {
				if ( 'arrival' === $type && (int) ( $event['qty'] ?? 0 ) > 0 && (int) $first_id === Replay::split_from( array( $event ) ) ) {
					$arrival = $event;
				}
				continue;
			}
			if ( 'move' === $type && 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) ) {
				return array(
					'arrival' => $arrival,
					'move'    => $event,
				);
			}
			if ( ! in_array( $type, array( 'clear', 'note' ), true ) ) {
				return null;
			}
		}
		return null;
	}

	/**
	 * The first entry on a split-off group, after the split's own rows,
	 * that changed its fish and still stands (pure): a count, a loss, a
	 * sale or shipment, a move, a further split, more fish. Taking the
	 * split back after it would leave fish in two tanks, or lose some. An
	 * entry that was undone, an undo, and the ids being undone now do not
	 * count. Null when there is none.
	 *
	 * @param array[] $sister_events The split-off group's events.
	 * @param int     $after_id      The split's last row on it (its move).
	 * @param int[]   $ids           The ids this Undo takes back.
	 * @return array|null The entry.
	 */
	public static function split_off_change( array $sister_events, $after_id, array $ids = array() ) {
		$by_id = $sister_events;
		usort(
			$by_id,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);
		foreach ( $by_id as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( $id <= (int) $after_id || in_array( $id, array_map( 'intval', $ids ), true ) ) {
				continue;
			}
			if ( ! in_array( (string) ( $event['type'] ?? '' ), array( 'arrival', 'loss', 'sold', 'move', 'count' ), true ) ) {
				continue;
			}
			if ( 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) || Replay::is_undone( $sister_events, $id ) ) {
				continue;
			}
			return $event;
		}
		return null;
	}

	/**
	 * The sentence that refuses to take a split back because its split-off
	 * group changed since (split_off_change()).
	 *
	 * @param array $change The entry.
	 * @param int   $tank   The tank the fish were split off to.
	 * @return string
	 */
	public static function split_changed_text( array $change, $tank ) {
		switch ( (string) ( $change['type'] ?? '' ) ) {
			case 'count':
				/* translators: %d: tank number */
				return sprintf( __( 'The fish split off to Tank %d were counted since. Undo that count first, then the split.', 'fishotel-misc-plugin' ), (int) $tank );
			case 'loss':
			case 'sold':
				/* translators: %d: tank number */
				return sprintf( __( 'Some of the fish split off to Tank %d died, were sold or were shipped since. Undo that first, then the split.', 'fishotel-misc-plugin' ), (int) $tank );
			case 'move':
				if ( 0 < self::split_sister( $change ) ) {
					/* translators: %d: tank number */
					return sprintf( __( 'The fish split off to Tank %d were split again since. Undo that split first, then this one.', 'fishotel-misc-plugin' ), (int) $tank );
				}
				/* translators: %d: tank number */
				return sprintf( __( 'The fish split off to Tank %d were moved on since. Undo that move first, then the split.', 'fishotel-misc-plugin' ), (int) $tank );
		}
		/* translators: %d: tank number */
		return sprintf( __( 'More fish came into the group split off to Tank %d since. Undo that first, then the split.', 'fishotel-misc-plugin' ), (int) $tank );
	}

	/**
	 * The sentence that refuses a bag's Undo because the part it split off
	 * was counted since (0.46.37): the tank that was counted.
	 *
	 * @param int $tank Tank number.
	 * @return string
	 */
	public static function undo_counted_split_text( $tank ) {
		/* translators: %d: tank number */
		return sprintf( __( 'These fish were counted in Tank %d since they came in. Undo the count first, then the arrival.', 'fishotel-misc-plugin' ), (int) $tank );
	}

	/**
	 * How many seconds apart a bag's arrival and the splits it made may be
	 * written: the same request writes them within a second or two.
	 *
	 * @var int
	 */
	const BAG_SPLIT_SECONDS = 120;

	/**
	 * The splits a phone bag made (pure): the moves noted "split to #…"
	 * written right after a bag's arrival, by the same person, in the same
	 * request, as a check-in writes them (source "order") — with only the bag's own dead-on-arrival loss and notes (its
	 * QT start, the kept Received day) between them. A split made by hand
	 * later is not the bag's. Undone ones are listed too.
	 *
	 * @param array[] $events     The group's events.
	 * @param int     $arrival_id The bag's arrival.
	 * @return array[] The split moves, oldest first.
	 */
	public static function bag_splits( array $events, $arrival_id ) {
		$by_id = $events;
		usort(
			$by_id,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);
		$arrival = null;
		foreach ( $by_id as $event ) {
			if ( (int) ( $event['id'] ?? 0 ) === (int) $arrival_id ) {
				$arrival = $event;
			}
		}
		if ( ! $arrival || 'arrival' !== (string) ( $arrival['type'] ?? '' ) || (int) ( $arrival['qty'] ?? 0 ) <= 0 || ! self::is_bag_note( (string) ( $arrival['note'] ?? '' ) ) ) {
			return array();
		}
		$at  = strtotime( (string) ( $arrival['created_at'] ?? '' ) . ' UTC' );
		$out = array();
		foreach ( $by_id as $event ) {
			if ( (int) ( $event['id'] ?? 0 ) <= (int) $arrival_id ) {
				continue;
			}
			$type = (string) ( $event['type'] ?? '' );
			$note = (string) ( $event['note'] ?? '' );
			$same = (int) ( $event['actor_id'] ?? 0 ) === (int) ( $arrival['actor_id'] ?? 0 ) && false !== $at && abs( (int) strtotime( (string) ( $event['created_at'] ?? '' ) . ' UTC' ) - (int) $at ) <= self::BAG_SPLIT_SECONDS;
			if ( ! $same ) {
				break;
			}
			if ( 0 < self::split_sister( $event ) && 'order' === (string) ( $event['source'] ?? '' ) ) {
				$out[] = $event; // Written by the bag (a check-in's source), not by the tank screen's Move.
				continue;
			}
			if ( 'note' === $type || ( 'loss' === $type && Orders::DOA_NOTE === $note ) ) {
				continue;
			}
			break;
		}
		return $out;
	}

	/**
	 * The arrival a "doa" loss was written with (pure, 0.46.37, fix round
	 * 8), or 0: a bag or a desk check-in writes its dead fish as a loss
	 * noted "doa" in the same request as its arrival — right after it by
	 * id, by the same person, within BAG_SPLIT_SECONDS, from the same
	 * source ('order' for the phone's bag and the check-in button, 'import'
	 * for the workbook) and with the arrival's own event_at, with only that
	 * arrival's notes and split rows between (as bag_splits()). The tank
	 * screen's "Lost … dead on arrival" is written from 'qr', 'voice' or
	 * 'manual' and is never paired.
	 *
	 * @param array[] $events  The group's events.
	 * @param int     $loss_id The loss.
	 * @return int The arrival's id, or 0.
	 */
	public static function own_dead_arrival( array $events, $loss_id ) {
		$by_id = $events;
		usort(
			$by_id,
			static function ( $a, $b ) {
				return (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 );
			}
		);
		$loss = null;
		foreach ( $by_id as $event ) {
			if ( (int) ( $event['id'] ?? 0 ) === (int) $loss_id ) {
				$loss = $event;
			}
		}
		if ( ! $loss || 'loss' !== (string) ( $loss['type'] ?? '' ) || Orders::DOA_NOTE !== (string) ( $loss['note'] ?? '' ) || (int) ( $loss['qty'] ?? 0 ) <= 0 || ! in_array( (string) ( $loss['source'] ?? '' ), array( 'order', 'import' ), true ) ) {
			return 0;
		}
		$at = strtotime( (string) ( $loss['created_at'] ?? '' ) . ' UTC' );
		for ( $i = count( $by_id ) - 1; $i >= 0; $i-- ) {
			$event = $by_id[ $i ];
			$id    = (int) ( $event['id'] ?? 0 );
			if ( $id >= (int) $loss_id ) {
				continue;
			}
			$type = (string) ( $event['type'] ?? '' );
			$same = (int) ( $event['actor_id'] ?? 0 ) === (int) ( $loss['actor_id'] ?? 0 ) && false !== $at && abs( (int) strtotime( (string) ( $event['created_at'] ?? '' ) . ' UTC' ) - (int) $at ) <= self::BAG_SPLIT_SECONDS && (string) ( $event['source'] ?? '' ) === (string) $loss['source'];
			if ( ! $same ) {
				return 0;
			}
			if ( 'note' === $type || 0 < self::split_sister( $event ) ) {
				continue; // The arrival's own notes (its QT start, the kept Received day) and the splits it made.
			}
			if ( 'arrival' === $type && (int) ( $event['qty'] ?? 0 ) > 0 && 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && (string) ( $event['event_at'] ?? '' ) === (string) ( $loss['event_at'] ?? '' ) ) {
				return $id;
			}
			return 0;
		}
		return 0;
	}

	/**
	 * The bag arrival whose splits (bag_splits()) hold a split move (pure),
	 * or 0 when a person made that split.
	 *
	 * @param array[] $events  The first group's events.
	 * @param int     $move_id The split move.
	 * @return int
	 */
	public static function bag_of_split( array $events, $move_id ) {
		$best = 0;
		foreach ( $events as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( 'arrival' === (string) ( $event['type'] ?? '' ) && $id < (int) $move_id && $id > $best && (int) ( $event['qty'] ?? 0 ) > 0 && self::is_bag_note( (string) ( $event['note'] ?? '' ) ) ) {
				$best = $id;
			}
		}
		if ( $best <= 0 ) {
			return 0;
		}
		return in_array( (int) $move_id, array_map( 'intval', array_column( self::bag_splits( $events, $best ), 'id' ) ), true ) ? $best : 0;
	}

	/**
	 * The words for a History Undo of a row of a split a phone bag made.
	 *
	 * @param int $from The bag's tank.
	 * @param int $to   The tank part of it was split off to.
	 * @return string
	 */
	public static function bag_split_text( $from, $to ) {
		/* translators: 1: the bag's tank, 2: the tank part of it went to */
		return sprintf( __( 'This split came with a bag of fish (Tank %1$d → Tank %2$d). Undo the bag instead: its RECEIVED row, on the group in Tank %1$d, takes back the whole bag with its split.', 'fishotel-misc-plugin' ), (int) $from, (int) $to );
	}

	/**
	 * The words for the Undo of a count that a later count replaced
	 * (Replay::count_replaced(), 0.46.37).
	 *
	 * @return string
	 */
	public static function count_replaced_text() {
		return __( 'This group was counted again after this count. Undo the later count first, then this one.', 'fishotel-misc-plugin' );
	}

	/**
	 * The words that refuse a count's Undo while its group holds fish in
	 * another tank than the one it was counted in (0.46.37): both tanks,
	 * what the Undo would do there, and the ways out.
	 *
	 * @param int $was    The tank it was counted in.
	 * @param int $now    The tank the group stands in now.
	 * @param int $live   Fish in it now.
	 * @param int $change Fish the Undo would add (below 0: take).
	 * @return string
	 */
	public static function count_elsewhere_text( $was, $now, $live, $change ) {
		if ( (int) $change > 0 ) {
			/* translators: 1: tank counted in, 2: fish now, 3: tank now, 4: fish the Undo would add */
			return sprintf( __( 'This group was counted in Tank %1$d and now holds %2$d fish in Tank %3$d. Undoing the count would add %4$d fish to Tank %3$d. If those %4$d fish are in Tank %1$d, use Add fish already here on Tank %1$d. If they are in Tank %3$d, do a Full recount there. Nothing was changed.', 'fishotel-misc-plugin' ), (int) $was, (int) $live, (int) $now, (int) $change );
		}
		/* translators: 1: tank counted in, 2: fish now, 3: tank now, 4: fish the Undo would take */
		return sprintf( __( 'This group was counted in Tank %1$d and now holds %2$d fish in Tank %3$d. Undoing the count would take %4$d fish from Tank %3$d. If the number in Tank %3$d is wrong, do a Full recount there. Nothing was changed.', 'fishotel-misc-plugin' ), (int) $was, (int) $live, (int) $now, abs( (int) $change ) );
	}

	/**
	 * The words that refuse a count's Undo because the tank it was counted
	 * in cannot take fish now (a temporary tank taken down, or offline).
	 *
	 * @param int $was The tank it was counted in.
	 * @param int $now The tank the group stands in now.
	 * @return string
	 */
	public static function count_tank_closed_text( $was, $now ) {
		/* translators: 1: tank counted in, 2: tank the group stands in now */
		return sprintf( __( 'This group was counted in Tank %1$d and now stands empty in Tank %2$d. Tank %1$d cannot take fish now, so the fish cannot come back there. If they are still here, use Add fish already here on the tank they are in. Nothing was changed.', 'fishotel-misc-plugin' ), (int) $was, (int) $now );
	}

	/**
	 * The words that refuse a count's Undo because the tank it was counted
	 * in is no longer in the layout.
	 *
	 * @param int $now The tank the group stands in now.
	 * @return string
	 */
	public static function count_tank_gone_text( $now ) {
		/* translators: %d: tank the group stands in now */
		return sprintf( __( 'This group was counted in a tank that is no longer in the layout, and now stands empty in Tank %d. If the fish are still here, use Add fish already here on the tank they are in. Nothing was changed.', 'fishotel-misc-plugin' ), (int) $now );
	}

	/**
	 * The words for the Undo of a count whose added fish are no longer
	 * all there (Replay::count_undo_short(), 0.46.37).
	 *
	 * @return string
	 */
	public static function count_short_text() {
		return __( 'Fewer fish are in this group now than this count added. Undo what came after the count first, then the count.', 'fishotel-misc-plugin' );
	}

	/* ============================================================== */
	/*  Lines and orders                                               */
	/* ============================================================== */

	/**
	 * Where a line stands on the phone (pure, nothing stored).
	 *  - in:      its own group arrived fish (net);
	 *  - none:    "did not come" — received 0 with nothing arrived, or a
	 *             fish that was not ordered whose bag was taken back;
	 *  - waiting: anything else (still in the bags).
	 * A line checked in at the desk (a group, typed counts) is in.
	 *
	 * @param array $line        The line (qty_ordered, qty_received, stay_id).
	 * @param int   $net_arrived Its own group's net arrivals (0 without a group).
	 * @return string in | none | waiting
	 */
	public static function line_state( array $line, $net_arrived ) {
		$has_group = ! empty( $line['stay_id'] );
		if ( $has_group && (int) $net_arrived > 0 ) {
			return 'in';
		}
		$received = isset( $line['qty_received'] ) && null !== $line['qty_received'] ? (int) $line['qty_received'] : null;
		if ( 0 === $received ) {
			return 'none';
		}
		if ( 0 === (int) ( $line['qty_ordered'] ?? 0 ) && $has_group ) {
			return 'none'; // A fish that was not ordered, its bag taken back.
		}
		return 'waiting';
	}

	/**
	 * How many fish a waiting line still expects: the count typed at the
	 * desk ("This is what ARRIVED"), else what was ordered.
	 *
	 * @param array $line The line.
	 * @return int
	 */
	public static function expected( array $line ) {
		if ( isset( $line['qty_received'] ) && null !== $line['qty_received'] && (int) $line['qty_received'] > 0 && empty( $line['stay_id'] ) ) {
			return (int) $line['qty_received'];
		}
		return (int) ( $line['qty_ordered'] ?? 0 );
	}

	/**
	 * The counts of an order's lines by state.
	 *
	 * @param string[] $states line id → line_state().
	 * @return array{in: int, none: int, waiting: int, total: int}
	 */
	public static function counts( array $states ) {
		$out = array(
			'in'      => 0,
			'none'    => 0,
			'waiting' => 0,
			'total'   => count( $states ),
		);
		foreach ( $states as $state ) {
			if ( isset( $out[ $state ] ) ) {
				$out[ $state ]++;
			}
		}
		return $out;
	}

	/**
	 * Whether an order is still worth unpacking on its status alone.
	 *
	 * @param array $order The header.
	 * @return bool
	 */
	public static function open_status( array $order ) {
		return in_array( (string) ( $order['status'] ?? '' ), array( 'draft', 'ordered', 'received' ), true );
	}

	/**
	 * Whether a bag may come in today for an order received on a day
	 * (decision 5, LATE_BAG_DAYS): no Received day, today, a day still to
	 * come (it is today, as at the desk: Tie::checkin_day()), or up to
	 * LATE_BAG_DAYS days before today (14 since 0.46.38.1).
	 *
	 * @param string|null $received The order's Received day.
	 * @param string      $today    Site date.
	 * @return bool
	 */
	public static function day_ok( $received, $today ) {
		if ( ! Replay::is_date( $received ) || strcmp( (string) $received, (string) $today ) >= 0 ) {
			return true;
		}
		return strcmp( (string) $received, Replay::add_days( (string) $today, -self::LATE_BAG_DAYS ) ) >= 0;
	}

	/**
	 * The refusal of a bag that comes too long after its order's Received
	 * day (more than LATE_BAG_DAYS days).
	 *
	 * @param string $ref      The order's ref.
	 * @param string $received Its Received day.
	 * @return string
	 */
	public static function late_text( $ref, $received ) {
		/* translators: 1: order ref, 2: date, 3: days */
		return sprintf( __( 'Fish order %1$s was received on %2$s, more than %3$d days ago. Fish that came on another day go on a fish order of their own.', 'fishotel-misc-plugin' ), (string) $ref, Dates::us( (string) $received ), self::LATE_BAG_DAYS );
	}

	/**
	 * Whole days from a Received day to today (pure): 0 for today, a day
	 * still to come or no day.
	 *
	 * @param string|null $received The Received day.
	 * @param string      $today    Site date.
	 * @return int
	 */
	public static function days_ago( $received, $today ) {
		if ( ! Replay::is_date( $received ) || ! Replay::is_date( $today ) || strcmp( (string) $received, (string) $today ) >= 0 ) {
			return 0;
		}
		$from = strtotime( (string) $received . ' 12:00:00 UTC' );
		$to   = strtotime( (string) $today . ' 12:00:00 UTC' );
		return false === $from || false === $to ? 0 : (int) round( ( $to - $from ) / 86400 );
	}

	/**
	 * What the phone says about an old Received day (pure, 0.46.38.1):
	 * "Received 12-14-26, 4 days ago" when it is more than LATE_NOTE_DAYS
	 * days before today, else ''. Shown on the order's Unpack screen and in
	 * every bag's read-back, so a late confirmation is never silent.
	 *
	 * @param string|null $received The Received day.
	 * @param string      $today    Site date.
	 * @return string
	 */
	public static function late_note( $received, $today ) {
		$days = self::days_ago( $received, $today );
		if ( $days <= self::LATE_NOTE_DAYS ) {
			return '';
		}
		/* translators: 1: date, 2: days */
		return sprintf( __( 'Received %1$s, %2$d days ago', 'fishotel-misc-plugin' ), Dates::us( (string) $received ), $days );
	}

	/**
	 * The token that says a line is as the phone drew it: its group, its
	 * received count and what its group arrived. A bag whose token differs
	 * is asked about first ("changed since this screen was drawn").
	 *
	 * @param array $line        The line.
	 * @param int   $net_arrived Its own group's net arrivals.
	 * @return string
	 */
	public static function seen_token( array $line, $net_arrived ) {
		$received = isset( $line['qty_received'] ) && null !== $line['qty_received'] ? (string) (int) $line['qty_received'] : 'n';
		return (int) ( $line['stay_id'] ?? 0 ) . '-' . $received . '-' . (int) $net_arrived;
	}

	/**
	 * The supplier's code a line carries in its notes ("[code AB-12]") —
	 * Order_Import::code_of()'s rule, here so the phone needs no admin class.
	 *
	 * @param string $notes Notes.
	 * @return string
	 */
	public static function code_of( $notes ) {
		return 1 === preg_match( '/\[code ([^\]]{1,40})\]/', (string) $notes, $m ) ? trim( $m[1] ) : '';
	}

	/**
	 * What a line's notes say the supplier wrote ("[as written: …]").
	 *
	 * @param string $notes Notes.
	 * @return string
	 */
	public static function written_of( $notes ) {
		return 1 === preg_match( '/\[as written: ([^\]]{1,200})\]/', (string) $notes, $m ) ? trim( $m[1] ) : '';
	}

	/**
	 * A code as it is compared: lower case, letters and digits only, no
	 * leading zeros ("ZX-221" = "zx221").
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function code_key( $code ) {
		$key  = strtolower( (string) preg_replace( '/[^A-Za-z0-9]+/', '', (string) $code ) );
		$bare = ltrim( $key, '0' );
		return '' !== $bare ? $bare : $key;
	}

	/**
	 * Each line as a match candidate (pure): its name, the scientific name,
	 * what the supplier wrote (label_name, "[as written: …]") and the
	 * learned aliases of its product or name.
	 *
	 * @param array[] $lines   The order's lines (id, species, sci_name, label_name, notes, species_product_id).
	 * @param array[] $aliases Learned aliases (alias, product_id, species).
	 * @return array[] Parser::match_species() candidates (+ line_id).
	 */
	public static function candidates( array $lines, array $aliases = array() ) {
		$out = array();
		foreach ( $lines as $line ) {
			$variants = array(
				array(
					'text' => (string) ( $line['species'] ?? '' ),
					'kind' => 'title',
				),
			);
			if ( '' !== trim( (string) ( $line['sci_name'] ?? '' ) ) ) {
				$variants[] = array(
					'text' => (string) $line['sci_name'],
					'kind' => 'sci',
				);
			}
			foreach ( array( (string) ( $line['label_name'] ?? '' ), self::written_of( (string) ( $line['notes'] ?? '' ) ) ) as $written ) {
				if ( '' !== trim( $written ) ) {
					$variants[] = array(
						'text' => $written,
						'kind' => 'common',
					);
				}
			}
			$product = (int) ( $line['species_product_id'] ?? 0 );
			foreach ( $aliases as $alias ) {
				$same = ( $product > 0 && (int) ( $alias['product_id'] ?? 0 ) === $product ) || ( '' !== (string) ( $alias['species'] ?? '' ) && Species::key( (string) $alias['species'] ) === Species::key( (string) ( $line['species'] ?? '' ) ) );
				if ( $same && '' !== trim( (string) ( $alias['alias'] ?? '' ) ) ) {
					$variants[] = array(
						'text' => (string) $alias['alias'],
						'kind' => 'alias',
					);
				}
			}
			$out[] = array(
				'line_id'    => (int) ( $line['id'] ?? 0 ),
				'product_id' => $product > 0 ? $product : null,
				'name'       => (string) ( $line['species'] ?? '' ),
				'variants'   => $variants,
			);
		}
		return $out;
	}

	/* ============================================================== */
	/*  A bag as the phone posts it                                    */
	/* ============================================================== */

	/**
	 * A posted bag, cleaned (pure). parts: [ {tank (number), qty} ] — the
	 * live fish per tank; the first tank takes what the others do not.
	 *
	 * @param array $raw key, line_id, species, product_id, qty, dead, inches, size, parts (JSON or array),
	 *                   seen, another, different, received, qt_start, readback (what the phone read back,
	 *                   0.46.37: readback_in()).
	 * @return array
	 */
	public static function bag_in( array $raw ) {
		$int   = static function ( $key, $default = 0 ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ? (int) $raw[ $key ] : (int) $default;
		};
		$text  = static function ( $key, $max ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? substr( trim( (string) $raw[ $key ] ), 0, $max ) : '';
		};
		$parts = $raw['parts'] ?? array();
		if ( is_string( $parts ) ) {
			$parts = json_decode( $parts, true );
		}
		$clean = array();
		foreach ( is_array( $parts ) ? $parts : array() as $part ) {
			if ( ! is_array( $part ) ) {
				continue;
			}
			$tank = isset( $part['tank'] ) && is_numeric( $part['tank'] ) ? (int) $part['tank'] : 0;
			$qty  = isset( $part['qty'] ) && is_numeric( $part['qty'] ) ? (int) $part['qty'] : 0;
			if ( $tank <= 0 && $qty <= 0 ) {
				continue;
			}
			$clean[] = array(
				'tank' => $tank,
				'qty'  => max( 0, $qty ),
			);
			if ( count( $clean ) > self::MAX_TANKS ) {
				break; // One more than allowed: refused by name (check()).
			}
		}
		$inches = isset( $raw['inches'] ) && is_scalar( $raw['inches'] ) && is_numeric( $raw['inches'] ) && (float) $raw['inches'] > 0 && (float) $raw['inches'] < 100 ? round( (float) $raw['inches'], 2 ) : null;
		$day    = static function ( $key ) use ( $raw ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? Dates::field( (string) $raw[ $key ] ) : '';
			return Replay::is_date( $value ) ? (string) $value : '';
		};
		return array(
			'key'        => self::key_ok( $text( 'key', 32 ) ) ? $text( 'key', 32 ) : '',
			'line_id'    => max( 0, $int( 'line_id' ) ),
			'species'    => self::clean_name( $raw['species'] ?? '' ),
			'product_id' => max( 0, $int( 'product_id' ) ),
			'qty'        => $int( 'qty', 1 ),
			'dead'       => max( 0, $int( 'dead' ) ),
			'inches'     => $inches,
			'size'       => sanitize_key( $text( 'size', 100 ) ),
			'parts'      => $clean,
			'seen'       => $text( 'seen', 40 ),
			'another'    => ! empty( $raw['another'] ) && '0' !== (string) $raw['another'],
			'different'  => ! empty( $raw['different'] ) && '0' !== (string) $raw['different'],
			'received'   => $day( 'received' ),
			'qt_start'   => $day( 'qt_start' ),
			'readback'   => self::readback_in( $raw['readback'] ?? null ),
		);
	}

	/**
	 * What the phone read back, as it posts it with the bag (0.46.37):
	 * {size, qty, dead, tanks: [{tank, qty}], qt} — JSON or an array; null
	 * when it is not there (a phone from before 0.46.37: no check) or not
	 * that shape (pure).
	 *
	 * @param mixed $raw Posted.
	 * @return array{size: string, qty: int, dead: int, tanks: array[], qt: string}|null
	 */
	public static function readback_in( $raw ) {
		if ( is_string( $raw ) ) {
			$raw = '' !== trim( $raw ) ? json_decode( $raw, true ) : null;
		}
		if ( ! is_array( $raw ) || ! isset( $raw['qty'] ) || ! is_numeric( $raw['qty'] ) ) {
			return null;
		}
		$tanks = array();
		foreach ( isset( $raw['tanks'] ) && is_array( $raw['tanks'] ) ? array_slice( $raw['tanks'], 0, self::MAX_TANKS + 1 ) : array() as $part ) {
			if ( is_array( $part ) && isset( $part['tank'] ) && is_numeric( $part['tank'] ) ) {
				$tanks[] = array(
					'tank' => (int) $part['tank'],
					'qty'  => isset( $part['qty'] ) && is_numeric( $part['qty'] ) ? (int) $part['qty'] : 0,
				);
			}
		}
		$qt = isset( $raw['qt'] ) && is_scalar( $raw['qt'] ) ? (string) $raw['qt'] : '';
		return array(
			'size'  => isset( $raw['size'] ) && is_scalar( $raw['size'] ) ? sanitize_key( (string) $raw['size'] ) : '',
			'qty'   => (int) $raw['qty'],
			'dead'  => isset( $raw['dead'] ) && is_numeric( $raw['dead'] ) ? (int) $raw['dead'] : 0,
			'tanks' => $tanks,
			'qt'    => Replay::is_date( $qt ) ? $qt : '',
		);
	}

	/**
	 * Whether what a bag would store differs from what the phone read back
	 * (pure): the size, how many, the dead, each tank with its count (in
	 * any order), the QT start day.
	 *
	 * @param array $readback readback_in().
	 * @param array $would    Unpack_Bag::would_store().
	 * @return bool
	 */
	public static function readback_differs( array $readback, array $would ) {
		$key = static function ( array $tanks ) {
			$out = array();
			foreach ( $tanks as $part ) {
				$out[] = (int) $part['tank'] . ':' . (int) $part['qty'];
			}
			sort( $out );
			return implode( ',', $out );
		};
		return (string) $readback['size'] !== sanitize_key( (string) $would['size'] )
			|| (int) $readback['qty'] !== (int) $would['qty']
			|| (int) $readback['dead'] !== (int) $would['dead']
			|| $key( (array) $readback['tanks'] ) !== $key( (array) $would['tanks'] )
			|| (string) $readback['qt'] !== (string) $would['qt'];
	}

	/**
	 * The refusal when the read-back differs: what the bag would have
	 * stored, in plain words, and "look again" (pure).
	 *
	 * @param array  $would Unpack_Bag::would_store().
	 * @param string $today Site date ('' = "QT starts" whatever the day).
	 * @return string
	 */
	public static function readback_text( array $would, $today = '' ) {
		$qty  = (int) $would['qty'];
		/* translators: %d: fish */
		$bits = array( sprintf( _n( '%d fish', '%d fish', $qty, 'fishotel-misc-plugin' ), $qty ) );
		/* translators: %s: size */
		$bits[] = '' !== (string) $would['size'] ? sprintf( __( 'size %s', 'fishotel-misc-plugin' ), (string) $would['size_label'] ) : __( 'no size', 'fishotel-misc-plugin' );
		if ( (int) $would['dead'] > 0 ) {
			/* translators: %d: fish */
			$bits[] = sprintf( __( '%d dead', 'fishotel-misc-plugin' ), (int) $would['dead'] );
		}
		foreach ( (array) $would['tanks'] as $part ) {
			/* translators: 1: fish, 2: tank number */
			$bits[] = sprintf( __( '%1$d into Tank %2$d', 'fishotel-misc-plugin' ), (int) $part['qty'], (int) $part['tank'] );
		}
		if ( '' !== (string) $would['qt'] ) {
			$bits[] = '' !== (string) $today ? Qt_Start::phrase( (string) $would['qt'], (string) $today ) : sprintf( /* translators: %s: date */ __( 'QT starts %s', 'fishotel-misc-plugin' ), Dates::us( (string) $would['qt'] ) );
		}
		/* translators: %s: what the bag would store */
		return sprintf( __( 'Nothing was saved. This bag would have gone in as %s — not what the phone read back. Look at the bag again, then press Yes.', 'fishotel-misc-plugin' ), implode( ' · ', $bits ) );
	}

	/**
	 * The numbers of a bag checked (pure): how many (1–999), dead (0 to
	 * all), at most MAX_TANKS tanks, and dead + placed = the bag — the
	 * first tank's count may be left 0: it takes the rest.
	 *
	 * @param array $bag bag_in().
	 * @return array{error: string, parts: array[]} parts with the first tank's count filled in.
	 */
	public static function check_numbers( array $bag ) {
		$qty   = (int) $bag['qty'];
		$dead  = (int) $bag['dead'];
		$parts = array_values( (array) $bag['parts'] );
		if ( $qty < 1 || $qty > Front_Desk::MAX_QTY ) {
			return array(
				'error' => __( 'How many were in the bag? 1 to 999.', 'fishotel-misc-plugin' ),
				'parts' => array(),
			);
		}
		if ( $dead > $qty ) {
			/* translators: 1: dead, 2: in the bag */
			return array(
				'error' => sprintf( __( '%1$d dead — the bag held %2$d. Fix the numbers.', 'fishotel-misc-plugin' ), $dead, $qty ),
				'parts' => array(),
			);
		}
		if ( count( $parts ) > self::MAX_TANKS ) {
			/* translators: %d: tanks */
			return array(
				'error' => sprintf( __( 'A bag goes into at most %d tanks. Use Split on the order page for more.', 'fishotel-misc-plugin' ), self::MAX_TANKS ),
				'parts' => array(),
			);
		}
		$alive = $qty - $dead;
		if ( 0 === $alive ) {
			return array(
				'error' => '',
				'parts' => array(),
			);
		}
		if ( ! $parts ) {
			return array(
				'error' => __( 'Which tank? Pick one.', 'fishotel-misc-plugin' ),
				'parts' => array(),
			);
		}
		$rest = 0;
		foreach ( array_slice( $parts, 1 ) as $part ) {
			if ( (int) $part['qty'] < 1 ) {
				/* translators: %d: tank number */
				return array(
					'error' => sprintf( __( 'How many go into Tank %d?', 'fishotel-misc-plugin' ), (int) $part['tank'] ),
					'parts' => array(),
				);
			}
			$rest += (int) $part['qty'];
		}
		if ( 0 === (int) $parts[0]['qty'] ) {
			$parts[0]['qty'] = $alive - $rest; // The first tank takes the rest.
		}
		$placed = $rest + (int) $parts[0]['qty'];
		if ( (int) $parts[0]['qty'] < 1 || $placed !== $alive ) {
			/* translators: 1: dead, 2: placed, 3: dead + placed, 4: in the bag */
			return array(
				'error' => sprintf( __( '%1$d dead and %2$d in tanks makes %3$d — the bag held %4$d. Fix the numbers.', 'fishotel-misc-plugin' ), $dead, $placed, $dead + $placed, $qty ),
				'parts' => array(),
			);
		}
		$seen = array();
		foreach ( $parts as $part ) {
			if ( isset( $seen[ (int) $part['tank'] ] ) ) {
				/* translators: %d: tank number */
				return array(
					'error' => sprintf( __( 'Tank %d is named twice. Put its fish together.', 'fishotel-misc-plugin' ), (int) $part['tank'] ),
					'parts' => array(),
				);
			}
			$seen[ (int) $part['tank'] ] = true;
		}
		return array(
			'error' => '',
			'parts' => $parts,
		);
	}

	/**
	 * Why a tank takes no bag, in words ('' = it takes one).
	 *
	 * @param array|null $tank   The tank row (null = not in the layout).
	 * @param int        $number The number asked for.
	 * @return string
	 */
	public static function tank_refusal( $tank, $number ) {
		if ( ! $tank || 'offline' === (string) ( $tank['status'] ?? '' ) ) {
			/* translators: %d: tank number */
			return sprintf( __( 'Tank %d is not in the layout.', 'fishotel-misc-plugin' ), (int) $number );
		}
		if ( Temp_Tanks::takes_arrivals( $tank ) ) {
			return '';
		}
		if ( 'clean' === (string) ( $tank['building']['area'] ?? '' ) ) {
			/* translators: %d: tank number */
			return sprintf( __( 'Tank %d is a Clean Room tank. Bags go into a Spa tank.', 'fishotel-misc-plugin' ), (int) $number );
		}
		/* translators: %d: tank number */
		return sprintf( __( 'Tank %d takes no arrivals. Bags go into a Spa tank.', 'fishotel-misc-plugin' ), (int) $number );
	}

	/* ============================================================== */
	/*  Words                                                          */
	/* ============================================================== */

	/**
	 * "Line 7 Blonde naso: 1 in Tank 511, 1 dead · 2 of 3 in · 16 lines to
	 * go". With no line waiting, a short line says so (0.46.37): "2 of 4 in
	 * — 2 still to come", never "nothing left to unpack".
	 *
	 * @param int     $no      The line's number on the order.
	 * @param string  $name    The fish.
	 * @param array[] $parts   tank, qty.
	 * @param int     $dead    Dead on arrival.
	 * @param int     $in      What the line has in now.
	 * @param int     $of      What it expects.
	 * @param int     $left    Lines still to unpack.
	 * @param int     $short   Lines in but short of what they expect, this one included.
	 * @return string
	 */
	public static function bag_message( $no, $name, array $parts, $dead, $in, $of, $left, $short = 0 ) {
		$bits = array();
		foreach ( $parts as $part ) {
			/* translators: 1: fish, 2: tank number */
			$bits[] = sprintf( __( '%1$d in Tank %2$d', 'fishotel-misc-plugin' ), (int) $part['qty'], (int) $part['tank'] );
		}
		if ( (int) $dead > 0 ) {
			/* translators: %d: fish */
			$bits[] = sprintf( __( '%d dead', 'fishotel-misc-plugin' ), (int) $dead );
		}
		/* translators: 1: line number, 2: fish, 3: what went where */
		$text = sprintf( __( 'Line %1$d %2$s: %3$s', 'fishotel-misc-plugin' ), (int) $no, (string) $name, implode( ', ', $bits ) );
		/* translators: 1: in, 2: expected */
		$text .= ' · ' . sprintf( __( '%1$d of %2$d in', 'fishotel-misc-plugin' ), (int) $in, (int) $of );
		$here  = (int) $in < (int) $of;
		if ( (int) $left <= 0 && $here ) {
			/* translators: %d: fish */
			$text .= ' — ' . sprintf( __( '%d still to come', 'fishotel-misc-plugin' ), (int) $of - (int) $in );
			$others = max( 0, (int) $short - 1 );
			return $others > 0 ? $text . ' · ' . self::left_text( 0, $others ) : $text;
		}
		return $text . ' · ' . self::left_text( $left, $short );
	}

	/**
	 * "16 lines to go" / "1 line to go" (lines, never fish: 0.46.37); with
	 * none waiting, "1 line short" while a line is in but short of what it
	 * expects (it is still to unpack); else "nothing left to unpack".
	 *
	 * @param int $left  Lines still waiting.
	 * @param int $short Lines in but short.
	 * @return string
	 */
	public static function left_text( $left, $short = 0 ) {
		if ( (int) $left > 0 ) {
			/* translators: %d: lines */
			return sprintf( _n( '%d line to go', '%d lines to go', (int) $left, 'fishotel-misc-plugin' ), (int) $left );
		}
		if ( (int) $short > 0 ) {
			/* translators: %d: lines */
			return sprintf( _n( '%d line short', '%d lines short', (int) $short, 'fishotel-misc-plugin' ), (int) $short );
		}
		return __( 'nothing left to unpack', 'fishotel-misc-plugin' );
	}

	/**
	 * The last bag's words: the order is received.
	 *
	 * @param array $order  The order (ref, received_date, sale_date).
	 * @param array $counts counts().
	 * @param int   $doa    Dead on arrival over the whole order.
	 * @param int   $short  Lines in but short of what they expect (0.46.37): the order is received all
	 *                      the same, but it is not "the last line" — "1 line is short: its next bag can
	 *                      still go in."
	 * @return string
	 */
	public static function done_text( array $order, array $counts, $doa, $short = 0 ) {
		/* translators: %d: lines */
		$lines_in = sprintf( _n( '%d line in', '%d lines in', (int) $counts['in'], 'fishotel-misc-plugin' ), (int) $counts['in'] );
		/* translators: 1: order ref, 2: "3 lines in", 3: lines that did not come, 4: dead on arrival, 5: date */
		$text = sprintf( __( 'Fish order %1$s is received: %2$s, %3$d did not come, %4$d dead on arrival. Received %5$s.', 'fishotel-misc-plugin' ), (string) ( $order['ref'] ?? '' ), $lines_in, (int) $counts['none'], (int) $doa, Dates::us( (string) ( $order['received_date'] ?? '' ) ) );
		if ( (int) $short > 0 ) {
			/* translators: %d: lines */
			$text .= ' ' . sprintf( _n( '%d line is short: its next bag can still go in.', '%d lines are short: their next bags can still go in.', (int) $short, 'fishotel-misc-plugin' ), (int) $short );
		} else {
			$text = __( 'That was the last line.', 'fishotel-misc-plugin' ) . ' ' . $text;
		}
		if ( Replay::is_date( $order['sale_date'] ?? null ) ) {
			/* translators: %s: date */
			return $text . ' ' . sprintf( __( 'Ready to ship %s.', 'fishotel-misc-plugin' ), Dates::us( (string) $order['sale_date'] ) );
		}
		return $text . ' ' . __( 'Ready to ship day: not set — set it on the fish order at the desk.', 'fishotel-misc-plugin' );
	}

	/**
	 * A fish name typed on the phone, as a line keeps it: one line of
	 * plain text — no control characters, no invisible or direction marks
	 * (they would make the name read backwards on the Board and in
	 * exports), runs of space as one, at most 120 letters (never cut
	 * inside a letter); '' for text that is not UTF-8.
	 *
	 * @param mixed $raw Posted.
	 * @return string
	 */
	public static function clean_name( $raw ) {
		$value = is_scalar( $raw ) ? (string) $raw : '';
		if ( '' === $value || 1 !== preg_match( '//u', $value ) ) {
			return '';
		}
		$value = (string) preg_replace( '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}]/u', '', $value );
		$value = trim( (string) preg_replace( '/[\p{Cc}\p{Zl}\p{Zp}\s]+/u', ' ', $value ) );
		return preg_match( '/^.{0,120}/us', $value, $m ) ? trim( $m[0] ) : '';
	}

	/**
	 * The desk's progress line: "Being unpacked on the phone — 12 of 31
	 * lines in, 2 did not come, 17 to go."
	 *
	 * @param array $counts counts().
	 * @return string
	 */
	public static function progress_text( array $counts ) {
		/* translators: 1: lines in, 2: lines, 3: did not come, 4: still waiting */
		return sprintf( __( 'Being unpacked on the phone — %1$d of %2$d lines in, %3$d did not come, %4$d to go.', 'fishotel-misc-plugin' ), (int) $counts['in'], (int) $counts['total'], (int) $counts['none'], (int) $counts['waiting'] );
	}
}
