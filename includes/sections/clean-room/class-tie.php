<?php
/**
 * Systems — fish already in tanks, tied to their fish order after the
 * fact.
 *
 * Fish that came on a fish order but were put in tanks by hand ("Add fish
 * already here", or the phone's Arrival) stand in groups that belong to
 * no order: the order's Ready to ship day does not reach them, and the
 * order's figures and the stats per batch do not count them. A tie links
 * such a group — with every group split off it (its "family") — to the
 * order LINE its fish came on, exactly as a check-in would have linked
 * it, WITHOUT moving a fish:
 *
 *   - each group of the family gets the line (order_line_id) and the
 *     order's supplier, ref and landed cost per fish;
 *   - the line, when it has no group yet, gets the family's first group
 *     as its own (order_lines.stay_id) and the tank where most of its fish
 *     stand — so "Check in received fish" skips that line;
 *   - one History entry on that group (a note "tied:" + JSON: what was
 *     there before, what the tie wrote) — written FIRST, so a tie never
 *     exists without its Undo — and a short pointer on every split-off.
 *
 * Never written: the tank, the counts, the Received / Finished QT / own
 * Ready to ship days, the group's source, reservations, holds, shipped
 * records, the order row, any product, stock, price or shop order.
 *
 * The Undo (Tie::undo(), from the History tab or the order page) puts
 * every field back where it still holds what the tie wrote, gives the
 * line its old group and tank back, and marks the entry undone with the
 * usual "undo of #<id>" note. It is safe to press twice.
 *
 * The same "could these be the same fish?" test (could_be()) drives the
 * order page's panel and the guard on "Check in received fish": a line
 * whose fish could already stand in a tank is not checked in until the
 * owner ties it or says they are different fish.
 *
 * Everything that decides is pure; tie() and undo() go through the
 * store's own methods (the real Store or the tests' stand-in).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Tie
 */
class Tie {

	/**
	 * The History entry of a tie: this prefix + JSON.
	 *
	 * @var string
	 */
	const NOTE = 'tied:';

	/**
	 * The short entry on every other group of a tied family: this prefix +
	 * the id of the tie's entry.
	 *
	 * @var string
	 */
	const NOTE_WITH = 'tied with #';

	/**
	 * The one lock every tie, every Undo of a tie and every check-in takes.
	 *
	 * @var string
	 */
	const LOCK = 'tie-orders';

	/**
	 * Groups tied in one press at most.
	 *
	 * @var int
	 */
	const MAX_PER_PRESS = 200;

	/**
	 * The sources of a group put in a tank by hand.
	 *
	 * @var string[]
	 */
	const HAND_SOURCES = array( 'existing', 'manual', 'qr', 'voice' );

	/**
	 * A likely group was received at most this many days after the order's
	 * Received date.
	 *
	 * @var int
	 */
	const LIKELY_DAYS = 7;

	/**
	 * An order with no order date: groups made up to this many days before
	 * its Received date are considered.
	 *
	 * @var int
	 */
	const NO_ORDER_DATE_DAYS = 60;

	/**
	 * The fields of a group a tie writes.
	 *
	 * @var string[]
	 */
	const FIELDS = array( 'supplier', 'order_ref', 'landed_cost' );

	/* ============================================================== */
	/*  The note (pure)                                                */
	/* ============================================================== */

	/**
	 * A tie's History entry.
	 *
	 * @param array $data order, line, members, own, … (see tie()).
	 * @return string
	 */
	public static function encode( array $data ) {
		$data = array_merge( array( 'v' => 1 ), $data, array( 'v' => 1 ) );
		return self::NOTE . (string) json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * A tie's data from its History entry; null for anything that is not a
	 * real tie (version 1, an order, a line and at least one group, all
	 * whole numbers) — a note someone typed never reads as one.
	 *
	 * @param string $note Event note.
	 * @return array|null
	 */
	public static function decode( $note ) {
		$note = (string) $note;
		if ( 0 !== strpos( $note, self::NOTE ) ) {
			return null;
		}
		$data = json_decode( substr( $note, strlen( self::NOTE ) ), true );
		if ( ! is_array( $data ) || 1 !== ( $data['v'] ?? null ) || ! is_int( $data['order'] ?? null ) || ! is_int( $data['line'] ?? null ) || $data['order'] <= 0 || $data['line'] <= 0 ) {
			return null;
		}
		$members = $data['members'] ?? null;
		if ( ! is_array( $members ) || ! $members ) {
			return null;
		}
		foreach ( $members as $id ) {
			if ( ! is_int( $id ) || $id <= 0 ) {
				return null;
			}
		}
		$int_or_null = static function ( $value ) {
			return is_int( $value ) && $value > 0 ? $value : null;
		};
		return array(
			'v'                => 1,
			'order'            => $data['order'],
			'line'             => $data['line'],
			'ref'              => (string) ( $data['ref'] ?? '' ),
			'line_no'          => (int) ( $data['line_no'] ?? 0 ),
			'label'            => (string) ( $data['label'] ?? '' ),
			'own'              => ! empty( $data['own'] ),
			'head'             => (int) $members[0],
			'members'          => array_values( $members ),
			'before'           => isset( $data['before'] ) && is_array( $data['before'] ) ? $data['before'] : array(),
			'wrote'            => isset( $data['wrote'] ) && is_array( $data['wrote'] ) ? $data['wrote'] : array(),
			'line_stay_before' => $int_or_null( $data['line_stay_before'] ?? null ),
			'line_tank_before' => $int_or_null( $data['line_tank_before'] ?? null ),
			'line_tank'        => $int_or_null( $data['line_tank'] ?? null ),
		);
	}

	/**
	 * Whether a note is a tie's History entry.
	 *
	 * @param string $note Note.
	 * @return bool
	 */
	public static function is_note( $note ) {
		return null !== self::decode( $note );
	}

	/**
	 * The tie entry a split-off's pointer names (0 for any other note).
	 *
	 * @param string $note Note.
	 * @return int
	 */
	public static function member_of( $note ) {
		return preg_match( '/^' . preg_quote( self::NOTE_WITH, '/' ) . '(\d+)(?: · group #(\d+))?$/', (string) $note, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * The group whose History entry holds the tie, from a split-off's
	 * pointer (0 when the pointer does not say).
	 *
	 * @param string $note Note.
	 * @return int
	 */
	public static function member_head( $note ) {
		return preg_match( '/^' . preg_quote( self::NOTE_WITH, '/' ) . '(\d+) · group #(\d+)$/', (string) $note, $m ) ? (int) $m[2] : 0;
	}

	/**
	 * A split-off's pointer to the tie entry on its group.
	 *
	 * @param int $entry_id The tie entry.
	 * @param int $head     The group that holds it.
	 * @return string
	 */
	public static function member_note( $entry_id, $head ) {
		return self::NOTE_WITH . (int) $entry_id . ' · group #' . (int) $head;
	}

	/**
	 * A note someone typed, kept from posing as a tie, its pointer, an
	 * undo marker ("undo of #…" would end a tie by its text alone) or a QT
	 * start ("qt_start:…" would move a group's schedule) or a bag's arrival
	 * note ("bag:…" would re-count its line, 0.46.36): a space in front.
	 * Any other text as it is.
	 *
	 * @param string $text Typed text.
	 * @return string
	 */
	public static function typed_note( $text ) {
		$text = str_ireplace( 'logedit:', 'logedit :', (string) $text ); // The mark of a corrected entry of the tank log (0.46.44, Log_Edit).
		if ( 0 === strpos( $text, self::NOTE ) || 0 === strpos( $text, self::NOTE_WITH ) || 0 === strpos( $text, Replay::NOTE_UNDO ) || 0 === strpos( $text, Replay::NOTE_QT_START ) || 0 === strpos( $text, Replay::NOTE_EARLY ) || 0 === strpos( $text, Unpack::BAG_NOTE ) ) {
			return ' ' . $text;
		}
		return $text;
	}

	/**
	 * The tie that stands on a group: its LATEST tie entry, when that is
	 * not undone and the group still stands on that entry's line. Null when
	 * none does.
	 *
	 * @param array[]  $events  The group's events.
	 * @param int|null $line_id The group's order line now.
	 * @return array{event: array, data: array}|null
	 */
	public static function active_tie( array $events, $line_id ) {
		$latest = null;
		foreach ( $events as $event ) {
			if ( 'note' !== (string) ( $event['type'] ?? '' ) || 0 !== strpos( (string) ( $event['note'] ?? '' ), self::NOTE ) ) {
				continue;
			}
			if ( null === $latest || (int) $event['id'] > (int) $latest['id'] ) {
				$latest = $event;
			}
		}
		if ( ! $latest ) {
			return null;
		}
		$data = self::decode( $latest['note'] );
		if ( ! $data || (int) $line_id !== $data['line'] || Replay::is_undone( $events, (int) $latest['id'] ) ) {
			return null;
		}
		return array(
			'event' => $latest,
			'data'  => $data,
		);
	}

	/**
	 * Whether one tie entry is in force: not undone, the latest tie of its
	 * group, and the group still on its line.
	 *
	 * @param array    $event   The tie entry.
	 * @param array[]  $events  The group's events.
	 * @param int|null $line_id The group's order line now.
	 * @return bool
	 */
	public static function in_force( array $event, array $events, $line_id ) {
		$tie = self::active_tie( $events, $line_id );
		return $tie && (int) $tie['event']['id'] === (int) ( $event['id'] ?? 0 );
	}

	/**
	 * The fish orders a group's ties were taken back from (pure): the order
	 * of every tie entry that is undone. The panel does not tick such a
	 * group again by itself.
	 *
	 * @param array[] $events The group's events.
	 * @return int[]
	 */
	public static function untied_orders( array $events ) {
		$out = array();
		foreach ( $events as $event ) {
			$data = 'note' === (string) ( $event['type'] ?? '' ) ? self::decode( (string) ( $event['note'] ?? '' ) ) : null;
			if ( $data && Replay::is_undone( $events, (int) ( $event['id'] ?? 0 ) ) ) {
				$out[] = (int) $data['order'];
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * The latest tie entry of a group made after one entry (0 when none):
	 * an older entry's Undo then only marks it, the later tie stands.
	 *
	 * @param array[] $events   The group's events.
	 * @param int     $event_id The older entry.
	 * @return int
	 */
	public static function later_tie( array $events, $event_id ) {
		$later = 0;
		foreach ( $events as $event ) {
			$id = (int) ( $event['id'] ?? 0 );
			if ( $id > (int) $event_id && $id > $later && 'note' === (string) ( $event['type'] ?? '' ) && self::is_note( (string) ( $event['note'] ?? '' ) ) ) {
				$later = $id;
			}
		}
		return $later;
	}

	/**
	 * The groups of a tie's family that stand on its line (pure): the
	 * groups the tie wrote, and any group split off them since, in the
	 * order given.
	 *
	 * @param array<int, array|null> $on_line Stay id → the stay with its events (Store::stay()).
	 * @param int[]                  $members The tie's members.
	 * @return int[]
	 */
	public static function family_on_line( array $on_line, array $members ) {
		$members = array_map( 'intval', $members );
		$family  = array();
		foreach ( $on_line as $id => $row ) {
			$walk = (int) $id;
			for ( $step = 0; $step < 50 && $walk > 0; $step++ ) {
				if ( in_array( $walk, $members, true ) ) {
					$family[] = (int) $id;
					break;
				}
				$walk = isset( $on_line[ $walk ] ) && is_array( $on_line[ $walk ] ) ? Replay::split_from( (array) ( $on_line[ $walk ]['events'] ?? array() ) ) : 0;
			}
		}
		return $family;
	}

	/**
	 * Whether the History tab offers Undo on an entry for a tie: a tie entry
	 * not marked undone (a pointer never: its Undo is the tie's).
	 *
	 * @param array $event  The entry.
	 * @param int[] $undone Replay::undone_ids() of the listed entries.
	 * @return bool
	 */
	public static function history_can_undo( array $event, array $undone ) {
		return self::is_note( $event['note'] ?? '' ) && ! in_array( (int) ( $event['id'] ?? 0 ), array_map( 'intval', $undone ), true );
	}

	/* ============================================================== */
	/*  The figures of a line (pure)                                   */
	/* ============================================================== */

	/**
	 * The live figures of lines by their own group, the sister groups (same
	 * line) counted in — Orders::with_sisters() — with what a tie adds:
	 * the own group of a tied line is marked 'tied' (its fish dead in the
	 * bag never reached a tank: Orders::resolve() counts them, line_doa()),
	 * and a sister that is itself a tied group — a second group of the same
	 * line put in a tank by hand — brings its own arrival ('own_arrival'),
	 * which a split-off never does. Without a tie the figures are exactly
	 * Orders::with_sisters()'s.
	 *
	 * @param int[]             $own_ids    The lines' own groups.
	 * @param array<int, array> $events     Stay id → events (own and sisters).
	 * @param array<int, int>   $line_of    Stay id → its order line now (only needed with tie entries).
	 * @param array<int, int[]> $sisters_of Own stay id → its sisters' ids.
	 * @return array<int, array>
	 */
	public static function line_figures( array $own_ids, array $events, array $line_of, array $sisters_of ) {
		$out = array();
		foreach ( $own_ids as $id ) {
			$id   = (int) $id;
			$own  = Orders::figures_from_events( isset( $events[ $id ] ) ? $events[ $id ] : array() );
			$list = array();
			foreach ( isset( $sisters_of[ $id ] ) ? $sisters_of[ $id ] : array() as $sister ) {
				$sister  = (int) $sister;
				$figures = Orders::figures_from_events( isset( $events[ $sister ] ) ? $events[ $sister ] : array() );
				$tie     = self::active_tie( isset( $events[ $sister ] ) ? $events[ $sister ] : array(), $line_of[ $sister ] ?? null );
				if ( $tie && ! $tie['data']['own'] ) {
					$figures['own_arrival'] = true;
				}
				$list[] = $figures;
			}
			$figures = Orders::with_sisters( $own, $list );
			if ( self::active_tie( isset( $events[ $id ] ) ? $events[ $id ] : array(), $line_of[ $id ] ?? null ) ) {
				$figures['tied'] = true;
			}
			$out[ $id ] = $figures;
		}
		return $out;
	}

	/**
	 * A linked line's DOA. A checked-in line's dead fish are a loss noted
	 * "doa" on its group. A tied line's group never had the fish that died
	 * in the bag — unless they were put in and then logged dead on arrival:
	 * so the fish of the typed DOA that never reached a tank (received −
	 * arrived, at most the typed DOA) are added to the losses noted "doa".
	 * A dead fish is counted once either way.
	 *
	 * @param array $line    The line (qty_received, qty_doa as stored).
	 * @param array $figures The line's figures (line_figures()).
	 * @return int
	 */
	public static function line_doa( array $line, array $figures ) {
		$doa = (int) ( $figures['doa'] ?? 0 );
		if ( empty( $figures['tied'] ) ) {
			return $doa;
		}
		$bag = min( max( 0, (int) ( $line['qty_doa_typed'] ?? ( $line['qty_doa'] ?? 0 ) ) ), max( 0, (int) ( $line['qty_received'] ?? 0 ) - (int) ( $figures['arrived'] ?? 0 ) ) );
		return $doa + $bag;
	}

	/* ============================================================== */
	/*  Groups added by hand, and the lines they could be (pure)       */
	/* ============================================================== */

	/**
	 * The groups added by hand, as families: a group whose fish came in on
	 * their own (source existing / manual / qr / voice) with every group
	 * split off it at any depth. A split-off whose group is not in the
	 * list (cut off by the read's limit) is left out rather than offered
	 * alone. Keyed by the head's id, in the order given.
	 *
	 * A group whose Received day nobody knows counts as made on the day it
	 * was typed in: its created_at (UTC) read as the shop's own day in $tz
	 * — the same calendar as the order's dates it is compared with (UTC
	 * when no zone is given).
	 *
	 * @param array[]                $stays Store::hand_stays(): hydrated, with figures and split_from.
	 * @param \DateTimeZone|null     $tz    The shop's time zone (Clean_Room::timezone()).
	 * @return array<int, array> head, members, arrived, live, sold, lost, open, closed_date, tank_id,
	 *                           tanks (open members: id, tank, live, head), received, made, product_id,
	 *                           species, size_slug, size_label, needs_id, source, supplier, order_ref,
	 *                           landed_cost, own_day (member id → own Ready to ship day or null),
	 *                           untied (orders its ties were taken back from: Store::hand_stays()), fish_key.
	 */
	public static function families( array $stays, $tz = null ) {
		$by_id = array();
		foreach ( $stays as $stay ) {
			if ( is_array( $stay ) && (int) ( $stay['id'] ?? 0 ) > 0 && empty( $stay['order_line_id'] ) ) {
				$by_id[ (int) $stay['id'] ] = $stay;
			}
		}

		$root_of = static function ( $id ) use ( $by_id ) {
			for ( $step = 0; $step < 50; $step++ ) {
				$from = (int) ( $by_id[ $id ]['split_from'] ?? 0 );
				if ( $from <= 0 ) {
					return $id;
				}
				if ( ! isset( $by_id[ $from ] ) ) {
					return 0; // Its group is not in the list: never offered alone.
				}
				$id = $from;
			}
			return 0;
		};

		$members = array();
		foreach ( $by_id as $id => $stay ) {
			$root = $root_of( $id );
			if ( $root > 0 && in_array( (string) ( $by_id[ $root ]['source'] ?? '' ), self::HAND_SOURCES, true ) ) {
				$members[ $root ][] = $id;
			}
		}

		$out = array();
		foreach ( $by_id as $id => $stay ) {
			if ( ! isset( $members[ $id ] ) ) {
				continue;
			}
			$ids = $members[ $id ];
			sort( $ids );
			$fam = array(
				'head'        => $id,
				'members'     => $ids,
				'arrived'     => (int) ( $stay['figures']['arrived'] ?? $stay['qty_arrived'] ?? 0 ),
				'live'        => 0,
				'sold'        => 0,
				'lost'        => 0,
				'open'        => false,
				'closed_date' => '',
				'tank_id'     => ! empty( $stay['tank_id'] ) ? (int) $stay['tank_id'] : null,
				'tanks'       => array(),
				'received'    => Replay::is_date( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : '',
				'made'        => '',
				'product_id'  => ! empty( $stay['product_id'] ) ? (int) $stay['product_id'] : null,
				'species'     => (string) ( $stay['species'] ?? '' ),
				'size_slug'   => $stay['size_slug'] ?? null,
				'size_label'  => $stay['size_label'] ?? null,
				'needs_id'    => ! empty( $stay['needs_id'] ),
				'source'      => (string) ( $stay['source'] ?? '' ),
				'supplier'    => $stay['supplier'] ?? null,
				'order_ref'   => $stay['order_ref'] ?? null,
				'landed_cost' => $stay['landed_cost'] ?? null,
				'own_day'     => array(),
				'untied'      => array_map( 'intval', (array) ( $stay['untied'] ?? array() ) ),
				'fish_key'    => Species::key( (string) ( $stay['species'] ?? '' ) ),
			);
			$fam['made'] = '' !== $fam['received'] ? $fam['received'] : Replay::event_date( (string) ( $stay['created_at'] ?? '' ), $tz ); // The shop's day it was typed in.
			$best        = -1;
			foreach ( $ids as $member ) {
				$row  = $by_id[ $member ];
				$live = (int) ( $row['figures']['live'] ?? $row['qty_live'] ?? 0 );
				$open = 'closed' !== (string) ( $row['stored_status'] ?? ( $row['status'] ?? '' ) );
				$fam['sold'] += (int) ( $row['figures']['sold'] ?? 0 );
				$fam['lost'] += (int) ( $row['figures']['lost'] ?? 0 );
				$fam['own_day'][ $member ] = Replay::is_date( $row['sale_ready_override'] ?? null ) ? (string) $row['sale_ready_override'] : null;
				if ( $open ) {
					$fam['open']  = true;
					$fam['live'] += $live;
					if ( $live > 0 ) {
						$fam['tanks'][] = array(
							'id'   => $member,
							'tank' => (int) ( $row['tank_number'] ?? 0 ),
							'live' => $live,
							'head' => $member === $id,
						);
					}
					if ( $live > $best && ! empty( $row['tank_id'] ) ) {
						$best           = $live;
						$fam['tank_id'] = (int) $row['tank_id']; // Where most of its fish stand.
					}
				} elseif ( Replay::is_date( $row['closed_date'] ?? null ) && strcmp( (string) $row['closed_date'], $fam['closed_date'] ) > 0 ) {
					$fam['closed_date'] = (string) $row['closed_date'];
				}
			}
			$out[ $id ] = $fam;
		}
		return $out;
	}

	/**
	 * The earliest day a group of this order's fish can have been made: the
	 * order date; with none, 60 days before its Received date; with none
	 * either, 60 days before the order was typed in. '' when nothing says.
	 *
	 * @param array $order order_date, received_date, created_at.
	 * @return string
	 */
	public static function lower_bound( array $order ) {
		if ( Replay::is_date( $order['order_date'] ?? null ) ) {
			return (string) $order['order_date'];
		}
		if ( Replay::is_date( $order['received_date'] ?? null ) ) {
			return Replay::add_days( (string) $order['received_date'], -self::NO_ORDER_DATE_DAYS );
		}
		$created = substr( (string) ( $order['created_at'] ?? '' ), 0, 10 );
		return Replay::is_date( $created ) ? Replay::add_days( $created, -self::NO_ORDER_DATE_DAYS ) : '';
	}

	/**
	 * The last day a group of this order's fish can have been made: 60 days
	 * after its Received date (else its order date, else the day it was
	 * typed in). Fish put in a tank later than that are another delivery —
	 * so old orders do not list every later group of the same fish. ''
	 * when nothing says.
	 *
	 * @param array $order order_date, received_date, created_at.
	 * @return string
	 */
	public static function upper_bound( array $order ) {
		foreach ( array( $order['received_date'] ?? null, $order['order_date'] ?? null, substr( (string) ( $order['created_at'] ?? '' ), 0, 10 ) ) as $day ) {
			if ( Replay::is_date( $day ) ) {
				return Replay::add_days( (string) $day, self::NO_ORDER_DATE_DAYS );
			}
		}
		return '';
	}

	/**
	 * Whether a line and a family name the same fish: the same product, or
	 * the same name (the line's, or what its label said) — case and spacing
	 * aside. A fish still to identify ("??") matches only another "??" of
	 * the same words.
	 *
	 * @param array    $line         The order line.
	 * @param array    $family       families() entry.
	 * @param int|null $line_product The line's product (Orders::line_product_id()).
	 * @return bool
	 */
	public static function same_fish( array $line, array $family, $line_product ) {
		$keys = array_filter( array( Species::key( (string) ( $line['species'] ?? '' ) ), Species::key( (string) ( $line['label_name'] ?? '' ) ) ), 'strlen' );
		$key  = Species::key( (string) ( $family['species'] ?? '' ) );
		if ( ! empty( $line['needs_id'] ) || ! empty( $family['needs_id'] ) ) {
			return ! empty( $line['needs_id'] ) && ! empty( $family['needs_id'] ) && '' !== $key && in_array( $key, $keys, true );
		}
		if ( (int) $line_product > 0 && (int) ( $family['product_id'] ?? 0 ) === (int) $line_product ) {
			return true;
		}
		return '' !== $key && in_array( $key, $keys, true );
	}

	/**
	 * Whether a family COULD hold a line's fish — what the guard on Check in
	 * and the panel's list use: the same fish (any size), made on or after
	 * the order was placed (its Received day, else the day it was typed
	 * in) and no more than 60 days after the order arrived, and open or
	 * closed no earlier than the order was placed.
	 *
	 * @param array    $line         The order line.
	 * @param array    $family       families() entry.
	 * @param array    $order        The order (order_date, received_date, created_at).
	 * @param int|null $line_product The line's product.
	 * @param string   $today        Site date.
	 * @return bool
	 */
	public static function could_be( array $line, array $family, array $order, $line_product, $today ) {
		unset( $today );
		if ( ! self::same_fish( $line, $family, $line_product ) ) {
			return false;
		}
		$made  = (string) ( $family['made'] ?? '' );
		$upper = self::upper_bound( $order );
		if ( '' !== $upper && Replay::is_date( $made ) && strcmp( $made, $upper ) > 0 ) {
			return false; // Put in a tank more than 60 days after the order arrived: another delivery.
		}
		$lower = self::lower_bound( $order );
		if ( '' === $lower ) {
			return true;
		}
		if ( Replay::is_date( $made ) && strcmp( $made, $lower ) < 0 ) {
			return false;
		}
		if ( empty( $family['open'] ) && '' !== (string) ( $family['closed_date'] ?? '' ) && strcmp( (string) $family['closed_date'], $lower ) < 0 ) {
			return false;
		}
		return true;
	}

	/**
	 * Why a family that could be a line's fish is not LIKELY — what keeps it
	 * from being ticked by itself (pure words). Empty = likely: the same
	 * size (a line with no size takes any), a known Received day between
	 * the order date and a week after the order's Received date, not a fish
	 * still to identify.
	 *
	 * @param array  $line   The order line.
	 * @param array  $family families() entry.
	 * @param array  $order  The order.
	 * @param string $today  Site date.
	 * @return string[]
	 */
	public static function not_likely( array $line, array $family, array $order, $today ) {
		$why = array();
		if ( ! empty( $line['needs_id'] ) || ! empty( $family['needs_id'] ) ) {
			$why[] = __( 'fish still to identify: pick the group yourself', 'fishotel-misc-plugin' );
		}
		$line_size = Store::size_or_null( $line['size_slug'] ?? null );
		if ( null !== $line_size && Store::size_or_null( $family['size_slug'] ?? null ) !== $line_size ) {
			$line_label = (string) ( $line['size_label'] ?? $line_size );
			if ( null === Store::size_or_null( $family['size_slug'] ?? null ) ) {
				/* translators: %s: the line's size */
				$why[] = sprintf( __( 'no size recorded on the group, the line is %s', 'fishotel-misc-plugin' ), $line_label );
			} else {
				/* translators: 1: the group's size, 2: the line's size */
				$why[] = sprintf( __( 'size %1$s here, the line is %2$s', 'fishotel-misc-plugin' ), (string) ( $family['size_label'] ?? $family['size_slug'] ), $line_label );
			}
		}
		if ( (int) ( $order['id'] ?? 0 ) > 0 && in_array( (int) $order['id'], (array) ( $family['untied'] ?? array() ), true ) ) {
			$why[] = __( 'its tie to this order was taken back (Undo): tick it again only if that was a mistake', 'fishotel-misc-plugin' );
		}
		$received = (string) ( $family['received'] ?? '' );
		if ( '' === $received ) {
			$why[] = __( 'Received day unknown', 'fishotel-misc-plugin' );
		} else {
			$upto = Replay::add_days( Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : (string) $today, self::LIKELY_DAYS );
			if ( strcmp( $received, $upto ) > 0 ) {
				/* translators: %s: date */
				$why[] = sprintf( __( 'received %s, more than a week after this order', 'fishotel-misc-plugin' ), Dates::us( $received ) );
			}
		}
		return $why;
	}

	/**
	 * The lines of an order whose fish could already stand in tanks: line
	 * id → the heads of the families that could be them. Only lines with
	 * received fish and no group of their own — what the check-in would
	 * make a group for.
	 *
	 * @param array             $order    The order with its lines.
	 * @param array<int, array> $families families().
	 * @param array             $products Fish product id → title (Store::fish_product_names()).
	 * @param string            $today    Site date.
	 * @return array<int, int[]>
	 */
	public static function looks_here( array $order, array $families, array $products, $today ) {
		$out = array();
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			if ( ! empty( $line['stay_id'] ) || (int) ( $line['qty_received'] ?? 0 ) < 1 ) {
				continue;
			}
			$product = self::line_product( $line, $products );
			foreach ( $families as $head => $family ) {
				if ( self::could_be( $line, $family, $order, $product, $today ) ) {
					$out[ (int) $line['id'] ][] = (int) $head;
				}
			}
		}
		return $out;
	}

	/**
	 * A line's product without a store (Orders::line_product_id()'s rule).
	 *
	 * @param array $line     The line.
	 * @param array $products Product id → title.
	 * @return int|null
	 */
	public static function line_product( array $line, array $products ) {
		if ( ! empty( $line['species_product_id'] ) ) {
			return (int) $line['species_product_id'];
		}
		return Orders::product_named( (string) ( $line['species'] ?? '' ), $products );
	}

	/**
	 * A line in words: "Test Tang · M".
	 *
	 * @param array $line The line.
	 * @return string
	 */
	public static function line_label( array $line ) {
		$label = (string) ( $line['species'] ?? '' );
		if ( null !== Store::size_or_null( $line['size_slug'] ?? null ) && '' !== (string) ( $line['size_label'] ?? '' ) ) {
			$label .= ' · ' . (string) $line['size_label'];
		}
		return $label;
	}

	/**
	 * Where a group came from, in words.
	 *
	 * @param string $source Stored source.
	 * @return string
	 */
	public static function source_words( $source ) {
		switch ( (string) $source ) {
			case 'existing':
				return __( 'added as already here', 'fishotel-misc-plugin' );
			case 'qr':
				return __( 'Arrival on the phone', 'fishotel-misc-plugin' );
			case 'voice':
				return __( 'Arrival by voice', 'fishotel-misc-plugin' );
		}
		return __( 'added by hand', 'fishotel-misc-plugin' );
	}

	/**
	 * A family in words: "#45 Test Tang · M · 3 in Tank 121 + 2 split off
	 * into Tank 122 · received 12-01-26 · added as already here".
	 *
	 * @param array $family       families() entry.
	 * @param bool  $with_species Name the fish (the Another group… list).
	 * @return string
	 */
	public static function family_text( array $family, $with_species = false ) {
		$parts = array();
		$name  = '#' . (int) $family['head'];
		if ( $with_species ) {
			$name .= ' ' . (string) $family['species'];
		}
		$parts[] = $name;
		if ( $with_species && '' !== (string) ( $family['size_label'] ?? '' ) ) {
			$parts[] = (string) $family['size_label'];
		}
		if ( ! empty( $family['open'] ) ) {
			$where = array();
			$extra = array();
			foreach ( (array) $family['tanks'] as $tank ) {
				if ( ! empty( $tank['head'] ) ) {
					/* translators: 1: fish, 2: tank number */
					$where[] = sprintf( __( '%1$d in Tank %2$d', 'fishotel-misc-plugin' ), (int) $tank['live'], (int) $tank['tank'] );
				} else {
					/* translators: 1: fish, 2: tank number */
					$extra[] = sprintf( __( '+ %1$d split off into Tank %2$d', 'fishotel-misc-plugin' ), (int) $tank['live'], (int) $tank['tank'] );
				}
			}
			$parts[] = trim( implode( ', ', $where ) . ' ' . implode( ' ', $extra ) );
		} else {
			/* translators: 1: fish shipped, 2: fish lost */
			$parts[] = sprintf( __( 'closed: %1$d shipped, %2$d lost', 'fishotel-misc-plugin' ), (int) $family['sold'], (int) $family['lost'] );
		}
		/* translators: %s: date */
		$parts[] = '' !== (string) $family['received'] ? sprintf( __( 'received %s', 'fishotel-misc-plugin' ), Dates::us( (string) $family['received'] ) ) : __( 'Received day unknown', 'fishotel-misc-plugin' );
		$parts[] = self::source_words( (string) $family['source'] );
		return implode( ' · ', array_filter( $parts, 'strlen' ) );
	}

	/**
	 * What the owner should know about one family before tying it to a line
	 * (pure words): its own Ready to ship day, a different fish or size, an
	 * unknown Received day, a supplier typed differently, fish shipped.
	 *
	 * @param array $line   The line.
	 * @param array $family families() entry.
	 * @param array $order  The order (ref, supplier, sale_date, received_date).
	 * @param int   $line_no The line's number on the order.
	 * @param int|null $line_product The line's product.
	 * @return string[]
	 */
	public static function warnings( array $line, array $family, array $order, $line_no, $line_product ) {
		$out   = array();
		$head  = (int) $family['head'];
		$batch = Replay::is_date( $order['sale_date'] ?? null ) ? (string) $order['sale_date'] : '';
		$own   = $family['own_day'][ $head ] ?? null;
		if ( null !== $own ) {
			$out[] = '' !== $batch
				/* translators: 1: date, 2: the order's date */
				? sprintf( __( 'Its own Ready to ship day %1$s stays; this order\'s day (%2$s) will not apply to it.', 'fishotel-misc-plugin' ), Dates::us( $own ), Dates::us( $batch ) )
				/* translators: %s: date */
				: sprintf( __( 'Its own Ready to ship day %s stays.', 'fishotel-misc-plugin' ), Dates::us( $own ) );
		} elseif ( '' !== $batch ) {
			/* translators: %s: date */
			$out[] = sprintf( __( 'Ready to ship becomes %s, this order\'s day.', 'fishotel-misc-plugin' ), Dates::us( $batch ) );
		}
		foreach ( (array) $family['own_day'] as $member => $day ) {
			if ( (int) $member !== $head && null !== $day ) {
				/* translators: 1: group id, 2: date */
				$out[] = sprintf( __( '#%1$d (split off) keeps its own Ready to ship day %2$s.', 'fishotel-misc-plugin' ), (int) $member, Dates::us( (string) $day ) );
			}
		}
		$mismatch = self::mismatch_text( $line, $family, $line_no, $line_product );
		if ( '' !== $mismatch ) {
			$out[] = $mismatch;
		}
		if ( '' === (string) $family['received'] ) {
			$out[] = Replay::is_date( $order['received_date'] ?? null )
				/* translators: %s: date */
				? sprintf( __( 'Received day unknown — the tie does not set it. This order was received %s: if that is right, set it on the Fish groups tab (Edit → Received).', 'fishotel-misc-plugin' ), Dates::us( (string) $order['received_date'] ) )
				: __( 'Received day unknown — the tie does not set it.', 'fishotel-misc-plugin' );
		}
		$theirs = self::norm_text( $family['supplier'] ?? null );
		$ours   = self::norm_text( $order['supplier'] ?? null );
		if ( null !== $theirs && $theirs !== $ours ) {
			/* translators: 1: the group's supplier, 2: the order's supplier */
			$out[] = sprintf( __( 'Its supplier %1$s becomes this order\'s: %2$s (Undo puts it back).', 'fishotel-misc-plugin' ), $theirs, null !== $ours ? $ours : '—' );
		}
		if ( (int) $family['sold'] > 0 ) {
			/* translators: %d: fish shipped */
			$out[] = sprintf( _n( '%d shipped — the shipped record stays as it is.', '%d shipped — the shipped records stay as they are.', (int) $family['sold'], 'fishotel-misc-plugin' ), (int) $family['sold'] );
		}
		return $out;
	}

	/**
	 * When a family holds another fish or size than a line says, that in
	 * one sentence (pure); '' when it is the line's fish. The same test as
	 * the page's script (tieSameFish()) for a group picked with "Another
	 * group…", and the tie's answer says it again.
	 *
	 * @param array    $line         The line.
	 * @param array    $family       families() entry.
	 * @param int      $line_no      The line's number on the order.
	 * @param int|null $line_product The line's product.
	 * @return string
	 */
	public static function mismatch_text( array $line, array $family, $line_no, $line_product ) {
		$same_name = in_array( Species::key( (string) $family['species'] ), array_filter( array( Species::key( (string) ( $line['species'] ?? '' ) ), Species::key( (string) ( $line['label_name'] ?? '' ) ) ), 'strlen' ), true );
		$same_prod = (int) $line_product > 0 && (int) ( $family['product_id'] ?? 0 ) === (int) $line_product;
		$line_size = Store::size_or_null( $line['size_slug'] ?? null );
		$fam_size  = Store::size_or_null( $family['size_slug'] ?? null );
		if ( ( $same_name || $same_prod ) && ( null === $line_size || null === $fam_size || $line_size === $fam_size ) ) {
			return '';
		}
		$what = (string) $family['species'] . ( null !== $fam_size ? ' (' . (string) ( $family['size_label'] ?? $fam_size ) . ')' : '' );
		$says = (string) ( $line['species'] ?? '' ) . ( null !== $line_size ? ' (' . (string) ( $line['size_label'] ?? $line_size ) . ')' : '' );
		/* translators: 1: group id, 2: its fish, 3: line number, 4: the line's fish */
		return sprintf( __( '#%1$d is %2$s; line %3$d says %4$s. Tie it only if these are the line\'s fish: the names are not changed, and "Correct the fish…" on the line will reach this group too.', 'fishotel-misc-plugin' ), (int) $family['head'], $what, (int) $line_no, $says );
	}

	/**
	 * The order page's panel "Fish of this order that are already in
	 * tanks" (pure): for every line with received fish and no group of its
	 * own — or tied already (it may take a further group), or whose own
	 * group is an empty check-in (replaceable) — the families that could be
	 * its fish, best first, the one clean match ticked; and every family
	 * for "Another group…".
	 *
	 * Best first: likely; the group's typed order ref is this order's; its
	 * count is what went into tanks; Received day nearest the order's
	 * (unknown last); open before closed; newest.
	 *
	 * A group is ticked by itself only when it is the line's ONLY likely
	 * group, likely for no other line, and holds no more fish than the line
	 * received.
	 *
	 * @param array             $order    The order with its lines (resolved: 'tied', 'replaceable' may be set).
	 * @param array<int, array> $families families().
	 * @param array             $products Fish product id → title.
	 * @param string            $today    Site date.
	 * @return array{lines: array[], others: array<int, string>, arrived: array<int, int>, fish: array<int, array>, any: bool}
	 */
	public static function panel( array $order, array $families, array $products, $today ) {
		$lines    = array();
		$likely   = array(); // head → line ids it is likely for.
		$position = 0;
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			$position++;
			$received = (int) ( $line['qty_received'] ?? 0 );
			$tied     = ! empty( $line['tied'] );
			if ( $received < 1 || ( ! empty( $line['stay_id'] ) && ! $tied && empty( $line['replaceable'] ) ) ) {
				continue;
			}
			$product = self::line_product( $line, $products );
			$doa     = (int) ( $line['qty_doa_typed'] ?? $line['qty_doa'] ?? 0 );
			$row     = array(
				'id'       => (int) $line['id'],
				'no'       => $position,
				'label'    => self::line_label( $line ),
				'received' => $received,
				'doa'      => $doa,
				'went_in'  => max( 0, $received - $doa ),
				'tied'     => $tied,
				'could'    => array(),
				'note'     => '',
				// What the page's script compares a group picked with "Another group…" with (tieSameFish()).
				'fish'     => implode( '|', array_values( array_unique( array_filter( array( Species::key( (string) ( $line['species'] ?? '' ) ), Species::key( (string) ( $line['label_name'] ?? '' ) ) ), 'strlen' ) ) ) ),
				'product'  => (int) $product > 0 ? (string) (int) $product : '',
				'size'     => (string) Store::size_or_null( $line['size_slug'] ?? null ),
				'says'     => (string) ( $line['species'] ?? '' ) . ( null !== Store::size_or_null( $line['size_slug'] ?? null ) ? ' (' . (string) ( $line['size_label'] ?? $line['size_slug'] ) . ')' : '' ),
			);
			foreach ( $families as $head => $family ) {
				if ( ! self::could_be( $line, $family, $order, $product, $today ) ) {
					continue;
				}
				$why             = self::not_likely( $line, $family, $order, $today );
				$row['could'][]  = array(
					'head'    => (int) $head,
					'members' => $family['members'],
					'arrived' => (int) $family['arrived'],
					'text'    => self::family_text( $family ),
					'likely'  => ! $why,
					'ticked'  => false,
					'why'     => $why,
					'warn'    => self::warnings( $line, $family, $order, $position, $product ),
					'_ref'    => null !== self::norm_text( $family['order_ref'] ?? null ) && self::norm_text( $family['order_ref'] ) === self::norm_text( $order['ref'] ?? null ),
					'_fit'    => (int) $family['arrived'] === max( 0, $received - $doa ) || (int) $family['arrived'] === $received,
					'_gap'    => '' !== (string) $family['received'] && Replay::is_date( $order['received_date'] ?? null ) ? abs( (int) round( ( strtotime( (string) $family['received'] . ' 00:00:00 UTC' ) - strtotime( (string) $order['received_date'] . ' 00:00:00 UTC' ) ) / 86400 ) ) : PHP_INT_MAX,
					'_open'   => ! empty( $family['open'] ),
				);
				if ( ! $why ) {
					$likely[ (int) $head ][] = (int) $line['id'];
				}
			}
			usort(
				$row['could'],
				static function ( $a, $b ) {
					foreach ( array( 'likely', '_ref', '_fit' ) as $key ) {
						if ( $a[ $key ] !== $b[ $key ] ) {
							return $a[ $key ] ? -1 : 1;
						}
					}
					if ( $a['_gap'] !== $b['_gap'] ) {
						return $a['_gap'] <=> $b['_gap'];
					}
					if ( $a['_open'] !== $b['_open'] ) {
						return $a['_open'] ? -1 : 1;
					}
					return $b['head'] <=> $a['head'];
				}
			);
			$lines[] = $row;
		}

		foreach ( $lines as $i => $row ) {
			$mine = array_values( array_filter( $row['could'], static function ( $c ) {
				return $c['likely'];
			} ) );
			if ( ! $row['tied'] && 1 === count( $mine ) && array( $row['id'] ) === $likely[ $mine[0]['head'] ] && $mine[0]['arrived'] <= $row['received'] ) {
				foreach ( $lines[ $i ]['could'] as $j => $c ) {
					if ( $c['head'] === $mine[0]['head'] ) {
						$lines[ $i ]['could'][ $j ]['ticked'] = true;
					}
				}
			}
			foreach ( $lines[ $i ]['could'] as $j => $c ) {
				unset( $lines[ $i ]['could'][ $j ]['_ref'], $lines[ $i ]['could'][ $j ]['_fit'], $lines[ $i ]['could'][ $j ]['_gap'], $lines[ $i ]['could'][ $j ]['_open'] );
				if ( $c['likely'] && ! $lines[ $i ]['could'][ $j ]['ticked'] && $c['arrived'] > $row['received'] ) {
					// Likely, but more fish than the line received: never ticked by itself — and said.
					/* translators: 1: fish in the group, 2: received */
					$lines[ $i ]['could'][ $j ]['why'][] = sprintf( __( 'it holds %1$d fish, more than the %2$d this line received', 'fishotel-misc-plugin' ), $c['arrived'], $row['received'] );
				}
			}
			if ( ! $row['could'] ) {
				if ( $row['tied'] ) {
					$lines[ $i ]['note'] = $families ? __( 'Another group of these fish? Pick it with Another group…', 'fishotel-misc-plugin' ) : '';
				} else {
					$lines[ $i ]['note'] = __( 'No group in the tanks looks like these fish (the same fish, added by hand, on no fish order, put in a tank after this order was placed).', 'fishotel-misc-plugin' ) . ( $families ? ' ' . __( 'If they are in a tank, pick the group with Another group…', 'fishotel-misc-plugin' ) : '' );
				}
			} elseif ( count( $mine ) > 1 ) {
				/* translators: %d: groups */
				$lines[ $i ]['note'] = sprintf( __( '%d groups look like these fish. Tick the ones that came on this order.', 'fishotel-misc-plugin' ), count( $mine ) );
			} elseif ( 1 === count( $mine ) && count( $likely[ $mine[0]['head'] ] ) > 1 ) {
				/* translators: %d: group id */
				$lines[ $i ]['note'] = sprintf( __( '#%d could be the fish of more than one line of this order. Tick it on one line only.', 'fishotel-misc-plugin' ), $mine[0]['head'] );
			} elseif ( ! $mine ) {
				$lines[ $i ]['note'] = __( 'Nothing is ticked: check the group below before you tick it.', 'fishotel-misc-plugin' );
			}
		}

		// Another group…: by fish name, newest first within a fish.
		$heads = array_map( 'intval', array_keys( $families ) );
		usort(
			$heads,
			static function ( $a, $b ) use ( $families ) {
				$by = strcmp( (string) ( $families[ $a ]['fish_key'] ?? Species::key( (string) $families[ $a ]['species'] ) ), (string) ( $families[ $b ]['fish_key'] ?? Species::key( (string) $families[ $b ]['species'] ) ) );
				return 0 !== $by ? $by : $b <=> $a;
			}
		);
		$others  = array();
		$arrived = array();
		$fish    = array();
		foreach ( $heads as $head ) {
			$family           = $families[ $head ];
			$others[ $head ]  = self::family_text( $family, true );
			$arrived[ $head ] = (int) $family['arrived'];
			$fish[ $head ]    = array(
				'fish'    => (string) ( $family['fish_key'] ?? Species::key( (string) $family['species'] ) ),
				'product' => ! empty( $family['product_id'] ) ? (string) (int) $family['product_id'] : '',
				'size'    => (string) Store::size_or_null( $family['size_slug'] ?? null ),
				'label'   => (string) $family['species'] . ( null !== Store::size_or_null( $family['size_slug'] ?? null ) ? ' (' . (string) ( $family['size_label'] ?? $family['size_slug'] ) . ')' : '' ),
			);
		}

		// Shown only when it has something to say: a line tied already, or a group that could be a line's fish.
		$any = false;
		foreach ( $lines as $row ) {
			$any = $any || $row['tied'] || $row['could'];
		}

		return array(
			'lines'   => $lines,
			'others'  => $others,
			'arrived' => $arrived,
			'fish'    => $fish,
			'any'     => $any,
		);
	}

	/**
	 * How the ticked groups' fish compare with a line (pure): 'none',
	 * 'fits' (between what went into tanks — received − DOA — and what was
	 * received: the dead may have been put in and logged), 'more', 'fewer'.
	 *
	 * @param int $received Received on the line.
	 * @param int $doa      DOA typed on the line.
	 * @param int $total    Fish that came in, in the ticked groups.
	 * @return string
	 */
	public static function count_kind( $received, $doa, $total ) {
		$received = max( 0, (int) $received );
		$went_in  = max( 0, $received - max( 0, (int) $doa ) );
		$total    = max( 0, (int) $total );
		if ( 0 === $total ) {
			return 'none';
		}
		if ( $total > $received ) {
			return 'more';
		}
		return $total < $went_in ? 'fewer' : 'fits';
	}

	/**
	 * The count sentences, as templates — the same the page's script fills
	 * (tieCount(); fixtures/tie-counts.json holds both to the same words).
	 *
	 * @return array<string, string>
	 */
	public static function count_words() {
		return array(
			'none'       => __( 'Nothing ticked for this line.', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the group, 2: received, 3: DOA */
			'fits1'      => __( '%1$d fish in the ticked group — this line received %2$d (%3$d DOA). That fits.', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the groups, 2: received, 3: DOA */
			'fits'       => __( '%1$d fish in the ticked groups — this line received %2$d (%3$d DOA). That fits.', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the group, 2: received, 3: DOA */
			'fitsOther1' => __( '%1$d fish in the ticked group — this line received %2$d (%3$d DOA).', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the groups, 2: received, 3: DOA */
			'fitsOther'  => __( '%1$d fish in the ticked groups — this line received %2$d (%3$d DOA).', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the group, 2: received */
			'more1'      => __( '%1$d fish in the ticked group, more than the %2$d this line received. Tie it only if all of them came on this order: the order will then count %1$d.', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the groups, 2: received */
			'more'       => __( '%1$d fish in the ticked groups, more than the %2$d this line received. Tie them only if all of them came on this order: the order will then count %1$d.', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the group, 2: went into tanks, 3: received, 4: DOA, 5: missing */
			'fewer1'     => __( '%1$d fish in the ticked group; %2$d went into tanks from this line (%3$d received, %4$d DOA). %5$d more may stand in another group (Another group…), or were lost before they were logged.', 'fishotel-misc-plugin' ),
			/* translators: 1: fish in the groups, 2: went into tanks, 3: received, 4: DOA, 5: missing */
			'fewer'      => __( '%1$d fish in the ticked groups; %2$d went into tanks from this line (%3$d received, %4$d DOA). %5$d more may stand in another group (Another group…), or were lost before they were logged.', 'fishotel-misc-plugin' ),
			/* translators: %d: groups */
			'lead'       => __( '%d groups for this line: ', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The count of a line in one plain sentence (pure; the page's script
	 * says the same: tieCount()).
	 *
	 * @param int  $received Received.
	 * @param int  $doa      DOA typed.
	 * @param int  $total    Fish in the ticked groups.
	 * @param int  $groups   Groups ticked.
	 * @param bool $other    A ticked group holds another fish or size than
	 *                       the line says: the count is said, never "That fits.".
	 * @return string
	 */
	public static function count_text( $received, $doa, $total, $groups, $other = false ) {
		$w        = self::count_words();
		$received = max( 0, (int) $received );
		$doa      = max( 0, (int) $doa );
		$total    = max( 0, (int) $total );
		$groups   = max( 0, (int) $groups );
		$went_in  = max( 0, $received - $doa );
		$one      = $groups <= 1 ? '1' : '';
		$lead     = $groups > 1 ? sprintf( $w['lead'], $groups ) : '';
		switch ( self::count_kind( $received, $doa, $total ) ) {
			case 'none':
				return $w['none'];
			case 'more':
				return $lead . sprintf( $w[ 'more' . $one ], $total, $received );
			case 'fewer':
				return $lead . sprintf( $w[ 'fewer' . $one ], $total, $went_in, $received, $doa, $went_in - $total );
		}
		return $lead . sprintf( $w[ ( $other ? 'fitsOther' : 'fits' ) . $one ], $total, $received, $doa );
	}

	/**
	 * The words the order page's script needs for the panel and the guard
	 * (Admin's script config).
	 *
	 * @return array<string, mixed>
	 */
	public static function js_words() {
		return array(
			'tieCount'             => self::count_words(),
			/* translators: %s: date */
			'confirmCheckinOn'     => __( 'Check the received fish in? Each line with fish becomes a group in a Spa (quarantine) tank, received on %s (this order\'s Received date); lines of this order that were already checked in are skipped. The order becomes "received".', 'fishotel-misc-plugin' ),
			/* translators: %s: today's date */
			'confirmCheckinToday'  => __( 'Check the received fish in? Each line with fish becomes a group in a Spa (quarantine) tank, received today, %s (this order has no Received date yet: it will be set to today); lines of this order that were already checked in are skipped. The order becomes "received".', 'fishotel-misc-plugin' ),
			/* translators: 1: today's date, 2: the order's Received date */
			'confirmCheckinFuture' => __( 'Check the received fish in? Each line with fish becomes a group in a Spa (quarantine) tank, received today, %1$s (the Received date %2$s is still to come, and a check-in cannot be in the future); lines of this order that were already checked in are skipped. The order becomes "received".', 'fishotel-misc-plugin' ),
			/* translators: 1: groups, 2: fish order ref */
			'tieConfirm'           => __( 'Tie %1$d groups to fish order %2$s? Their fish stay where they are; each tie has its own Undo.', 'fishotel-misc-plugin' ),
			/* translators: %s: fish order ref */
			'tieConfirm1'          => __( 'Tie 1 group to fish order %s? Its fish stay where they are; the tie has its own Undo.', 'fishotel-misc-plugin' ),
			'tieNothing'           => __( 'Tick a group to tie first.', 'fishotel-misc-plugin' ),
			'tieAlready'           => __( 'That group is listed already: it is ticked now.', 'fishotel-misc-plugin' ),
			'tieUndo'              => __( 'Take this tie back? The groups leave this order again: the supplier, order ref and landed cost they had come back, and the line gets back what it had. The fish stay where they are.', 'fishotel-misc-plugin' ),
			'guardNone'            => __( 'Nothing else to check in', 'fishotel-misc-plugin' ),
			/* translators: %d: lines */
			'guardGo'              => __( 'Check in %d lines', 'fishotel-misc-plugin' ),
			'guardGo1'             => __( 'Check in 1 line', 'fishotel-misc-plugin' ),
			/* translators: 1: "Check in 2 lines", 2: the lines */
			'guardNamed'           => __( '%1$s (%2$s)', 'fishotel-misc-plugin' ),
			/* translators: 1: group id, 2: its fish, 3: line number, 4: the line's fish */
			'tieOtherFish'         => __( '#%1$d is %2$s; line %3$d says %4$s. Tie it only if these are the line\'s fish.', 'fishotel-misc-plugin' ),
			/* translators: 1: group id, 2: line numbers */
			'tieDoubled'           => __( '#%1$d is ticked on lines %2$s. Untick it on all but one line.', 'fishotel-misc-plugin' ),
			'tieUndoHistory'       => __( 'Take this tie to a fish order back? The groups leave the order again: the supplier, order ref and landed cost they had come back, and the line gets back what it had. The fish stay where they are.', 'fishotel-misc-plugin' ),
		) + Qt_Start::js_words();
	}

	/**
	 * What customers may see change after a tie, said before it (pure).
	 * Nothing on the shop changes; two things follow the order once a group
	 * is tied, exactly as after a check-in: the customer requests that
	 * follow the line (Requests), and — only with Settings → "Show real
	 * quarantine dates" on — the fish pages' Ready to ship day (for a group
	 * without its own) and the origin on invoice lines.
	 *
	 * @param array  $settings Settings (public_dates, public_origin).
	 * @param int    $requests Customer requests that follow the lines.
	 * @param string $batch    The order's Ready to ship day ('' = none).
	 * @param string $origin   The order's origin.
	 * @return string
	 */
	public static function customer_text( array $settings, $requests, $batch, $origin ) {
		// Stock, products, prices and shop orders are never written. What follows the order once a group is tied —
		// as after a check-in — is its Ready to ship day: a group without a day of its own was never ready, and
		// from that day on it can be held and sold like a checked-in group.
		$text  = __( 'For customers: stock, products, prices and shop orders stay as they are.', 'fishotel-misc-plugin' );
		$text .= ' ' . ( Replay::is_date( $batch )
			/* translators: %s: date */
			? sprintf( __( 'Nothing already sold or held changes; a tied group without its own Ready to ship day can be held and sold from this order\'s Ready to ship day (%s), as a checked-in group would.', 'fishotel-misc-plugin' ), Dates::us( $batch ) )
			: __( 'Nothing already sold or held changes; a tied group without its own Ready to ship day can be held and sold from this order\'s Ready to ship day once it has one, as a checked-in group would.', 'fishotel-misc-plugin' ) );
		if ( (int) $requests > 0 ) {
			/* translators: %d: requests */
			$text .= ' ' . sprintf( _n( '%d customer request follows these lines (Requests): after the tie it moves on as after a check-in — to "in quarantine", and once the fish are ready to ship the customer can be told by e-mail, as the Requests settings say.', '%d customer requests follow these lines (Requests): after the tie they move on as after a check-in — to "in quarantine", and once the fish are ready to ship the customers can be told by e-mail, as the Requests settings say.', (int) $requests, 'fishotel-misc-plugin' ), (int) $requests );
		}
		if ( ! empty( $settings['public_dates'] ) ) {
			$text .= ' ' . ( Replay::is_date( $batch )
				/* translators: %s: date */
				? sprintf( __( 'Fish pages show real quarantine dates (Settings): a tied group without its own Ready to ship day shows this order\'s day, %s.', 'fishotel-misc-plugin' ), Dates::us( $batch ) )
				: __( 'Fish pages show real quarantine dates (Settings): a tied group without its own Ready to ship day will show this order\'s day once it has one.', 'fishotel-misc-plugin' ) );
			if ( ! empty( $settings['public_origin'] ) && '' !== trim( (string) $origin ) ) {
				/* translators: %s: origin */
				$text .= ' ' . sprintf( __( 'Invoice lines of these fish will say where they came from: %s.', 'fishotel-misc-plugin' ), trim( (string) $origin ) );
			}
		}
		return $text;
	}

	/**
	 * The day "Check in received fish" really uses (pure; the page's script
	 * says the same: checkinDay()): the order's Received date when it is
	 * filled and not still to come; else today.
	 *
	 * @param string|null $received The order's Received date.
	 * @param string      $today    Site date.
	 * @return array{ymd: string, why: string} why: order | today | future.
	 */
	public static function checkin_day( $received, $today ) {
		if ( ! Replay::is_date( $received ) ) {
			return array(
				'ymd' => (string) $today,
				'why' => 'today',
			);
		}
		if ( strcmp( (string) $received, (string) $today ) > 0 ) {
			return array(
				'ymd' => (string) $today,
				'why' => 'future',
			);
		}
		return array(
			'ymd' => (string) $received,
			'why' => 'order',
		);
	}

	/**
	 * The lines a check-in held back, in words (pure).
	 *
	 * @param array<int, int[]> $held  Line id → heads.
	 * @param array             $order The order with its lines.
	 * @return string
	 */
	public static function held_text( array $held, array $order ) {
		if ( ! $held ) {
			return '';
		}
		$no = array();
		$n  = 0;
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			$no[ (int) $line['id'] ] = ++$n;
		}
		$parts = array();
		foreach ( $held as $line_id => $heads ) {
			/* translators: 1: line number, 2: group ids */
			$parts[] = sprintf( __( 'line %1$d → %2$s', 'fishotel-misc-plugin' ), (int) ( $no[ (int) $line_id ] ?? 0 ), implode( ', ', array_map( static function ( $id ) {
				return '#' . (int) $id;
			}, (array) $heads ) ) );
		}
		/* translators: 1: lines, 2: the lines and groups */
		return sprintf( _n( '%1$d line not checked in: its fish look like a group already in a tank (%2$s). Tie it under "Fish of this order that are already in tanks", or check in again and say they are different fish.', '%1$d lines not checked in: their fish look like groups already in tanks (%2$s). Tie them under "Fish of this order that are already in tanks", or check in again and say they are different fish.', count( $held ), 'fishotel-misc-plugin' ), count( $held ), implode( '; ', $parts ) );
	}

	/* ============================================================== */
	/*  Values                                                         */
	/* ============================================================== */

	/**
	 * Text as the store keeps it: trimmed, at most 80 characters, empty =
	 * none.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	public static function norm_text( $value ) {
		if ( null === $value ) {
			return null;
		}
		$value = trim( (string) $value );
		return '' !== $value ? substr( $value, 0, 80 ) : null;
	}

	/**
	 * Money as the store keeps it: to the cent, not a number = none.
	 *
	 * @param mixed $value Value.
	 * @return float|null
	 */
	public static function norm_money( $value ) {
		return null !== $value && is_numeric( $value ) ? round( (float) $value, 2 ) : null;
	}

	/**
	 * Whether two values of a field are the same as the store keeps them
	 * ("12.40" read back is the 12.4 written; '' is none).
	 *
	 * @param mixed  $a     One.
	 * @param mixed  $b     Other.
	 * @param string $field supplier | order_ref | landed_cost.
	 * @return bool
	 */
	public static function same_value( $a, $b, $field ) {
		if ( 'landed_cost' === $field ) {
			$a = self::norm_money( $a );
			$b = self::norm_money( $b );
			return null === $a || null === $b ? $a === $b : abs( $a - $b ) < 0.005;
		}
		return self::norm_text( $a ) === self::norm_text( $b );
	}

	/**
	 * A field's name in words.
	 *
	 * @param string $field Field.
	 * @return string
	 */
	private static function field_word( $field ) {
		switch ( $field ) {
			case 'supplier':
				return __( 'supplier', 'fishotel-misc-plugin' );
			case 'order_ref':
				return __( 'fish order ref', 'fishotel-misc-plugin' );
		}
		return __( 'landed cost', 'fishotel-misc-plugin' );
	}

	/* ============================================================== */
	/*  The tie (through the store)                                    */
	/* ============================================================== */

	/**
	 * Why a group cannot be tied (it is not a family head added by hand
	 * and on no order). '' when nothing is wrong.
	 *
	 * @param object $store    Store.
	 * @param int    $id       Group id.
	 * @param int    $order_id The order being tied to.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return string
	 */
	private static function not_a_hand_group( $store, $id, $order_id, $today, array $settings ) {
		$stay = $store->stay( (int) $id, $today, $settings );
		if ( ! $stay ) {
			/* translators: %d: group id */
			return sprintf( __( 'Group #%d is no longer there.', 'fishotel-misc-plugin' ), (int) $id );
		}
		if ( ! empty( $stay['order_line_id'] ) ) {
			$ref = (string) ( $stay['batch_order_ref'] ?? '' );
			if ( (int) ( $stay['batch_order_id'] ?? 0 ) === (int) $order_id || '' !== $ref ) {
				/* translators: 1: group id, 2: fish order ref */
				return sprintf( __( 'Group #%1$d is already tied to fish order %2$s. Undo that first (History tab) to tie it elsewhere.', 'fishotel-misc-plugin' ), (int) $id, $ref );
			}
			/* translators: %d: group id */
			return sprintf( __( 'Group #%d is already on a fish order line.', 'fishotel-misc-plugin' ), (int) $id );
		}
		$from = Replay::split_from( (array) ( $stay['events'] ?? array() ) );
		if ( $from > 0 ) {
			/* translators: 1: group id, 2: the group it was split off */
			return sprintf( __( 'Group #%1$d was split off group #%2$d: tick #%2$d — a group and what was split off it are tied together.', 'fishotel-misc-plugin' ), (int) $id, $from );
		}
		if ( ! in_array( (string) $stay['source'], self::HAND_SOURCES, true ) ) {
			/* translators: %d: group id */
			return sprintf( __( 'Group #%d came from a fish order; only groups added by hand can be tied.', 'fishotel-misc-plugin' ), (int) $id );
		}
		/* translators: %d: group id */
		return sprintf( __( 'Group #%d has no fish (its arrival was undone).', 'fishotel-misc-plugin' ), (int) $id );
	}

	/**
	 * The busy sentence.
	 *
	 * @return string
	 */
	public static function busy_text() {
		return __( 'Someone is tying or checking in fish right now. Try again in a moment.', 'fishotel-misc-plugin' );
	}

	/**
	 * Tie groups added by hand to the lines of one order. $ties: line id →
	 * the heads ticked for it. Under the one lock (a database that cannot
	 * lock: the conditional write is the guard). Every group and line is
	 * read again here; the page is never trusted.
	 *
	 * @param object $store    Store or stand-in: order(), stay(), hand_stays(), claim_stay(), unclaim_stay(),
	 *                         set_line_stay(), record_event(), line_figures(), fish_product_names(), lock().
	 * @param int    $order_id The order.
	 * @param array  $ties     Line id → head ids.
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{tied: array[], refused: string[], error: string, message: string}
	 */
	public static function tie( $store, $order_id, array $ties, array $base, $today, array $settings ) {
		$out = array(
			'tied'    => array(),
			'refused' => array(),
			'error'   => '',
			'message' => '',
		);

		$lock = $store->lock( self::LOCK );
		if ( false === $lock ) {
			$out['error'] = self::busy_text();
			return $out;
		}

		try {
			$order = $store->order( (int) $order_id );
			if ( ! $order ) {
				$out['error'] = __( 'That order no longer exists.', 'fishotel-misc-plugin' );
				return $out;
			}

			$stay_ids = array();
			$lines    = array();
			$numbers  = array();
			$n        = 0;
			foreach ( (array) $order['lines'] as $line ) {
				$lines[ (int) $line['id'] ]   = $line;
				$numbers[ (int) $line['id'] ] = ++$n;
				if ( ! empty( $line['stay_id'] ) ) {
					$stay_ids[] = (int) $line['stay_id'];
				}
			}
			$costed = array();
			foreach ( Orders::resolve( $order, Orders::figures_for( $store, $stay_ids ) )['lines'] as $line ) {
				$costed[ (int) $line['id'] ] = $line;
			}
			$families = self::families( $store->hand_stays( $today, $settings ) );

			$seen = array();
			foreach ( $ties as $line_id => $heads ) {
				foreach ( (array) $heads as $head ) {
					$seen[ (int) $head ][] = (int) $line_id;
				}
			}
			$said = array(); // A group ticked on two lines is refused once, not once per line.

			foreach ( $ties as $line_id => $heads ) {
				$line_id = (int) $line_id;
				foreach ( array_values( array_unique( array_map( 'intval', (array) $heads ) ) ) as $head ) {
					if ( count( array_unique( $seen[ $head ] ) ) > 1 ) {
						if ( isset( $said[ $head ] ) ) {
							continue;
						}
						$said[ $head ] = true;
						$nos           = array();
						foreach ( array_unique( $seen[ $head ] ) as $other ) {
							$nos[] = isset( $numbers[ $other ] ) ? (string) $numbers[ $other ] : '?';
						}
						/* translators: 1: group id, 2: line numbers */
						$out['refused'][] = sprintf( __( 'Group #%1$d is ticked on two lines (%2$s). Tick it on one line only.', 'fishotel-misc-plugin' ), $head, implode( ', ', $nos ) );
						continue;
					}
					if ( ! isset( $lines[ $line_id ] ) ) {
						/* translators: %d: group id */
						$out['refused'][] = sprintf( __( 'Group #%d: that is not a line of this order.', 'fishotel-misc-plugin' ), $head );
						continue;
					}
					$line = $lines[ $line_id ];
					if ( (int) ( $line['qty_received'] ?? 0 ) < 1 ) {
						/* translators: 1: group id, 2: line number */
						$out['refused'][] = sprintf( __( 'Group #%1$d: line %2$d received no fish. Type its received count and save first.', 'fishotel-misc-plugin' ), $head, $numbers[ $line_id ] );
						continue;
					}
					if ( ! isset( $families[ $head ] ) ) {
						$out['refused'][] = self::not_a_hand_group( $store, $head, (int) $order['id'], $today, $settings );
						continue;
					}

					// Whose the line is now: no group (this tie makes it its own), a tie in force (a further
					// group), or an empty checked-in group (this tie takes over; its Undo gives it back).
					$own         = true;
					$stay_before = null;
					if ( ! empty( $line['stay_id'] ) ) {
						$current = $store->stay( (int) $line['stay_id'], $today, $settings );
						$events  = $current ? (array) $current['events'] : array();
						$figures = Orders::figures_from_events( $events );
						if ( $current && self::active_tie( $events, $current['order_line_id'] ) ) {
							$own = false;
						} elseif ( ! $current || ( 0 === $figures['arrived'] && 0 === $figures['lost'] && 0 === $figures['sold'] && 0 === $figures['live'] ) ) {
							$stay_before = (int) $line['stay_id'];
						} else {
							/* translators: 1: line number, 2: the line's group, 3: the ticked group */
							$out['refused'][] = sprintf( __( 'Line %1$d was checked in from this order: its fish are group #%2$d. If #%2$d is a second copy of #%3$d, undo #%2$d\'s entries on the History tab first (its DOA, then its arrival); then this line can be tied to #%3$d.', 'fishotel-misc-plugin' ), $numbers[ $line_id ], (int) $line['stay_id'], $head );
							continue;
						}
					}

					$done = self::tie_one( $store, $order, $line, $numbers[ $line_id ], $costed[ $line_id ] ?? $line, $families[ $head ], $own, $stay_before, $base, $today, $settings );
					if ( '' === $done['error'] ) {
						$done['mismatch'] = self::mismatch_text( $line, $families[ $head ], $numbers[ $line_id ], self::line_product( $line, (array) $store->fish_product_names() ) );
					}
					if ( '' !== $done['error'] ) {
						$out['refused'][] = $done['error'];
						continue;
					}
					$out['tied'][] = $done;
					unset( $families[ $head ] );
					if ( $own ) {
						$lines[ $line_id ]['stay_id'] = (int) $head;
					}
				}
			}

			// Every line that received fish has its group now: the order is "received" only by hand.
			$all_here = (bool) $out['tied'] && ! in_array( (string) ( $order['status'] ?? '' ), array( 'received', 'closed' ), true );
			foreach ( $lines as $line ) {
				if ( (int) ( $line['qty_received'] ?? 0 ) > 0 && empty( $line['stay_id'] ) ) {
					$all_here = false;
				}
			}
			$out['all_here'] = $all_here;
			$out['message']  = self::tie_message( $out, $order );
			if ( $out['tied'] ) {
				Early_Qt::fresh();
				Early_Qt_Order::settle( $store, (int) $order_id, $today, $settings, true ); // Its QT ran before the count (0.46.42): with its last line tied nothing is left to count.
			}
		} finally {
			if ( true === $lock ) {
				$store->unlock( self::LOCK );
			}
		}

		return $out;
	}

	/**
	 * One family to one line: the History entry first (it holds what to
	 * put back), then every group (only while it is on no line: a group
	 * another page tied meanwhile is refused), then the line. A write that
	 * fails puts back what was written and marks the entry undone.
	 *
	 * @param object   $store       Store.
	 * @param array    $order       The order.
	 * @param array    $line        The line.
	 * @param int      $line_no     Its number on the order.
	 * @param array    $costed      The line resolved and costed (landed_per_fish).
	 * @param array    $family      families() entry.
	 * @param bool     $own         Whether the family becomes the line's own group.
	 * @param int|null $stay_before The line's empty checked-in group this tie takes over.
	 * @param array    $base        actor_id, source.
	 * @param string   $today       Site date.
	 * @param array    $settings    Settings.
	 * @return array error, head, members, line, line_no, label, event_id, own, own_day, count.
	 */
	private static function tie_one( $store, array $order, array $line, $line_no, array $costed, array $family, $own, $stay_before, array $base, $today, array $settings ) {
		$head    = (int) $family['head'];
		$members = array_map( 'intval', $family['members'] );
		/* translators: %d: group id */
		$failed = sprintf( __( 'Group #%d could not be tied. Nothing was changed. Try again.', 'fishotel-misc-plugin' ), $head );

		$before = array();
		foreach ( $members as $id ) {
			$stay = $store->stay( $id, $today, $settings );
			if ( ! $stay || ! empty( $stay['order_line_id'] ) ) {
				/* translators: %d: group id */
				return array( 'error' => sprintf( __( 'Group #%d was just tied elsewhere. Nothing was changed.', 'fishotel-misc-plugin' ), $id ) );
			}
			$before[ $id ] = array(
				'supplier'    => self::norm_text( $stay['supplier'] ?? null ),
				'order_ref'   => self::norm_text( $stay['order_ref'] ?? null ),
				'landed_cost' => self::norm_money( $stay['landed_cost'] ?? null ),
				'sale_ready'  => Replay::is_date( $stay['sale_ready_override'] ?? null ) ? (string) $stay['sale_ready_override'] : null,
				'species'     => (string) ( $stay['species'] ?? '' ),
			);
		}
		$wrote = array(
			'supplier'    => self::norm_text( $order['supplier'] ?? null ),
			'order_ref'   => self::norm_text( $order['ref'] ?? null ),
			'landed_cost' => self::norm_money( isset( $costed['landed_per_fish'] ) ? Costing::cents( $costed['landed_per_fish'] ) : null ),
		);
		$tank  = ! empty( $family['tank_id'] ) ? (int) $family['tank_id'] : null;
		$data  = array(
			'order'            => (int) $order['id'],
			'ref'              => (string) $order['ref'],
			'line'             => (int) $line['id'],
			'line_no'          => (int) $line_no,
			'label'            => self::line_label( $line ),
			'own'              => (bool) $own,
			'members'          => $members,
			'before'           => $before,
			'wrote'            => $wrote,
			'line_stay_before' => $own && $stay_before ? (int) $stay_before : null,
			'line_tank_before' => $own && ! empty( $line['tank_id'] ) ? (int) $line['tank_id'] : null,
			'line_tank'        => $own ? $tank : null,
		);

		$entry = $store->record_event( $head, array_merge( $base, array( 'type' => 'note', 'qty' => null, 'note' => self::encode( $data ), 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) ), $today, $settings );
		if ( ! $entry ) {
			return array( 'error' => $failed );
		}
		$entry_id = (int) $entry['event_id'];

		$claimed  = array();
		$rollback = static function ( $why ) use ( $store, &$claimed, $before, $line, $head, $entry_id, $base, $today, $settings ) {
			foreach ( $claimed as $id ) {
				$store->unclaim_stay( $id, (int) $line['id'], array_intersect_key( $before[ $id ], array_flip( self::FIELDS ) ) );
			}
			$store->record_event( $head, array_merge( $base, array( 'type' => 'note', 'qty' => null, 'note' => Replay::NOTE_UNDO . $entry_id, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) ), $today, $settings );
			return array( 'error' => $why );
		};

		foreach ( $members as $id ) {
			if ( ! $store->claim_stay( $id, (int) $line['id'], $wrote ) ) {
				$now = $store->stay( $id, $today, $settings );
				/* translators: %d: group id */
				return $rollback( $now && ! empty( $now['order_line_id'] ) ? sprintf( __( 'Group #%d was just tied elsewhere. Nothing was changed.', 'fishotel-misc-plugin' ), $id ) : $failed );
			}
			$claimed[] = $id;
		}
		if ( $own && ! $store->set_line_stay( (int) $line['id'], $head, null !== $tank ? $tank : 0 ) ) {
			return $rollback( $failed );
		}
		foreach ( $members as $id ) {
			if ( $id !== $head ) {
				// One entry per group: the split-off says where the tie and its Undo are.
				$store->record_event( $id, array_merge( $base, array( 'type' => 'note', 'qty' => null, 'note' => self::member_note( $entry_id, $head ), 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) ), $today, $settings );
			}
		}

		$own_days = array(); // Group id → its own Ready to ship day, for every group of the family that has one.
		foreach ( $before as $id => $was ) {
			if ( null !== $was['sale_ready'] ) {
				$own_days[ (int) $id ] = (string) $was['sale_ready'];
			}
		}

		return array(
			'error'    => '',
			'head'     => $head,
			'members'  => $members,
			'line'     => (int) $line['id'],
			'line_no'  => (int) $line_no,
			'label'    => self::line_label( $line ),
			'event_id' => $entry_id,
			'own'      => (bool) $own,
			'own_day'  => $before[ $head ]['sale_ready'],
			'own_days' => $own_days,
			'arrived'  => (int) $family['arrived'],
			'received' => (int) ( $line['qty_received'] ?? 0 ),
			'doa'      => (int) ( $line['qty_doa'] ?? 0 ),
		);
	}

	/**
	 * A tie's outcome in words (pure).
	 *
	 * @param array $out   tie()'s tied / refused.
	 * @param array $order The order.
	 * @return string
	 */
	public static function tie_message( array $out, array $order ) {
		$out   = array_merge( array( 'tied' => array(), 'refused' => array(), 'all_here' => false ), $out );
		$text  = array();
		$tied  = (array) $out['tied'];
		$batch = Replay::is_date( $order['sale_date'] ?? null ) ? (string) $order['sale_date'] : '';

		// What was refused first, each once, on a line of its own.
		foreach ( array_values( array_unique( array_map( 'strval', (array) $out['refused'] ) ) ) as $why ) {
			$text[] = $why;
		}

		if ( $tied ) {
			/* translators: 1: groups, 2: fish order ref */
			$text[] = sprintf( _n( '%1$d group tied to fish order %2$s:', '%1$d groups tied to fish order %2$s:', count( $tied ), 'fishotel-misc-plugin' ), count( $tied ), (string) $order['ref'] );
			$by_line = array();
			foreach ( $tied as $row ) {
				$by_line[ $row['line'] ][] = $row;
				$name   = '#' . $row['head'] . ( count( $row['members'] ) > 1 ? ' (+ ' . implode( ', ', array_map( static function ( $id ) {
					return '#' . $id;
				}, array_slice( $row['members'], 1 ) ) ) . ')' : '' );
				/* translators: 1: groups, 2: line number, 3: line label */
				$text[] = sprintf( __( '%1$s → line %2$d (%3$s)', 'fishotel-misc-plugin' ), $name, $row['line_no'], $row['label'] );
				if ( '' !== (string) ( $row['mismatch'] ?? '' ) ) {
					$text[] = '  ' . $row['mismatch'] . ' ' . __( 'If that is wrong, press its Undo on this page.', 'fishotel-misc-plugin' );
				}
			}
			foreach ( $by_line as $rows ) {
				$total = array_sum( array_column( $rows, 'arrived' ) );
				$kind  = self::count_kind( $rows[0]['received'], $rows[0]['doa'], $total );
				if ( 'fits' !== $kind && 'none' !== $kind && $rows[0]['own'] ) {
					/* translators: 1: line number, 2: the count sentence */
					$text[] = sprintf( __( 'Line %1$d: %2$s', 'fishotel-misc-plugin' ), $rows[0]['line_no'], self::count_text( $rows[0]['received'], $rows[0]['doa'], $total, count( $rows ) ) );
				}
			}
			$text[] = 1 === count( $tied )
				? __( 'Its fish stay where they are. It has its own Undo on this page and on the History tab.', 'fishotel-misc-plugin' )
				: __( 'Their fish stay where they are. Each has its own Undo on this page and on the History tab.', 'fishotel-misc-plugin' );

			// The own Ready to ship days, said once.
			$days = array();
			foreach ( $tied as $row ) {
				$own = isset( $row['own_days'] ) ? (array) $row['own_days'] : ( null !== ( $row['own_day'] ?? null ) ? array( $row['head'] => $row['own_day'] ) : array() );
				foreach ( $own as $id => $day ) {
					$days[] = '#' . (int) $id . ' ' . Dates::us( (string) $day );
				}
			}
			if ( $days ) {
				$text[] = '' !== $batch
					/* translators: 1: groups and their days, 2: the order's day */
					? sprintf( _n( 'This group keeps its own Ready to ship day: %1$s. To use this order\'s day (%2$s) instead, press "Use the fish order\'s date" on this page.', 'These groups keep their own Ready to ship day: %1$s. To use this order\'s day (%2$s) instead, press "Use the fish order\'s date" on this page.', count( $days ), 'fishotel-misc-plugin' ), implode( ', ', $days ), Dates::us( $batch ) )
					/* translators: %s: groups and their days */
					: sprintf( _n( 'This group keeps its own Ready to ship day: %s.', 'These groups keep their own Ready to ship day: %s.', count( $days ), 'fishotel-misc-plugin' ), implode( ', ', $days ) );
			}
			if ( ! empty( $out['all_here'] ) ) {
				$text[] = __( 'Every line of this order that received fish has its group now. The order stays "ordered" until you set its status to "received" (Status, then Save).', 'fishotel-misc-plugin' );
			}
		}
		return $text ? implode( "\n", $text ) : __( 'Nothing was tied.', 'fishotel-misc-plugin' );
	}

	/* ============================================================== */
	/*  The Undo (through the store)                                   */
	/* ============================================================== */

	/**
	 * Take one tie back: every group of the family still on the line —
	 * groups split off after the tie too — goes off it, and each field goes
	 * back to what it was where it still holds what the tie wrote (a field
	 * changed by hand since keeps the newer value, and the message says
	 * so); the line gets its old group and tank back. Refused while it is
	 * the line's own tie and another tie on the line stands. Safe to press
	 * twice: a group no longer on the line is left alone, and the entry is
	 * marked undone only when everything was put back.
	 *
	 * @param object $store    Store.
	 * @param array  $stay     The tie's group, with its events.
	 * @param array  $event    The tie entry.
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{ok: bool, message: string, error: string, flash: bool}
	 */
	public static function undo( $store, array $stay, array $event, array $base, $today, array $settings ) {
		$out  = array(
			'ok'      => false,
			'message' => '',
			'error'   => '',
			'flash'   => false,
		);
		$data = self::decode( $event['note'] ?? '' );
		if ( ! $data ) {
			$out['error'] = __( 'Nothing to undo there.', 'fishotel-misc-plugin' );
			return $out;
		}
		$events = (array) ( $stay['events'] ?? array() );
		$undone = Replay::is_undone( $events, (int) $event['id'] );
		$later  = self::later_tie( $events, (int) $event['id'] );
		if ( $undone && 0 === $later ) {
			// Marked undone, but a group of it still on its line (a stray marker): put it back all the same.
			$still = false;
			foreach ( $data['members'] as $id ) {
				$now   = $store->stay( (int) $id, $today, $settings );
				$still = $still || ( $now && (int) ( $now['order_line_id'] ?? 0 ) === (int) $data['line'] );
			}
			if ( ! $still ) {
				$out['error'] = __( 'Already undone.', 'fishotel-misc-plugin' );
				return $out;
			}
		} elseif ( $undone ) {
			$out['error'] = __( 'Already undone.', 'fishotel-misc-plugin' );
			return $out;
		}

		$lock = $store->lock( self::LOCK );
		if ( false === $lock ) {
			$out['error'] = self::busy_text();
			return $out;
		}

		try {
			if ( $later > 0 ) {
				// The group was tied again since (an Undo whose mark could not be written): this older entry
				// is only marked taken back; the later tie stands, with its own Undo.
				$marker        = $store->record_event( (int) $data['head'], array_merge( $base, array( 'type' => 'note', 'qty' => null, 'note' => Replay::NOTE_UNDO . (int) $event['id'], 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) ), $today, $settings );
				$out['ok']      = (bool) $marker;
				$out['error']   = $marker ? '' : __( 'That could not be saved. Try again.', 'fishotel-misc-plugin' );
				/* translators: %d: the later History entry */
				$out['message'] = $marker ? sprintf( __( 'This tie was already taken back, and the group was tied again later (History entry #%d): that later tie stands, with its own Undo. This entry is marked taken back now; nothing else changed.', 'fishotel-misc-plugin' ), $later ) : '';
				return $out;
			}

			$line_id = (int) $data['line'];
			$on_line = array();
			foreach ( (array) $store->stays_for_line( $line_id, $today, $settings ) as $row ) {
				$on_line[ (int) $row['id'] ] = $store->stay( (int) $row['id'], $today, $settings );
			}

			// The family on the line: the groups the tie wrote, and any group split off them since.
			$family = self::family_on_line( $on_line, $data['members'] );

			if ( $data['own'] ) {
				foreach ( $on_line as $id => $row ) {
					if ( in_array( $id, $family, true ) || ! $row ) {
						continue;
					}
					$other = self::active_tie( (array) $row['events'], $row['order_line_id'] );
					if ( $other && (int) $other['event']['id'] !== (int) $event['id'] ) {
						/* translators: %d: group id */
						$out['error'] = sprintf( __( 'Group #%d is tied to this line too. Undo that tie first (History tab), then this one.', 'fishotel-misc-plugin' ), $id );
						return $out;
					}
				}
			}

			$kept   = array();
			$failed = array();
			$back0  = $data['before'][ (string) $data['head'] ] ?? ( $data['before'][ $data['head'] ] ?? array() );
			foreach ( $family as $id ) {
				$row    = $on_line[ $id ];
				$back   = $data['before'][ (string) $id ] ?? ( $data['before'][ $id ] ?? $back0 );
				$fields = array();
				foreach ( self::FIELDS as $field ) {
					if ( self::same_value( $row[ $field ] ?? null, $data['wrote'][ $field ] ?? null, $field ) ) {
						$fields[ $field ] = $back[ $field ] ?? null;
					} else {
						$now = 'landed_cost' === $field ? number_format( (float) $row[ $field ], 2, '.', '' ) : (string) $row[ $field ];
						/* translators: 1: group id, 2: field, 3: value */
						$kept[] = sprintf( __( '#%1$d keeps the %2$s typed after the tie: %3$s.', 'fishotel-misc-plugin' ), $id, self::field_word( $field ), null === $row[ $field ] ? '—' : $now );
					}
				}
				if ( ! $store->unclaim_stay( $id, $line_id, $fields ) ) {
					$failed[] = $id;
				}
			}

			if ( $data['own'] ) {
				$order = $store->order( (int) $data['order'] );
				foreach ( $order ? (array) $order['lines'] : array() as $line ) {
					if ( (int) $line['id'] === $line_id && (int) ( $line['stay_id'] ?? 0 ) === (int) $data['head'] ) {
						if ( ! $store->set_line_stay( $line_id, (int) ( $data['line_stay_before'] ?? 0 ), (int) ( $data['line_tank_before'] ?? 0 ) ) ) {
							$failed[] = 'line';
						}
					}
				}
			}

			if ( $failed ) {
				$out['error'] = __( 'Part of the tie could not be put back. Press Undo again: what is back already stays back.', 'fishotel-misc-plugin' );
				return $out;
			}

			$days = array();
			foreach ( $data['members'] as $id ) {
				$was = $data['before'][ (string) $id ]['sale_ready'] ?? ( $data['before'][ $id ]['sale_ready'] ?? null );
				$now = $store->stay( $id, $today, $settings );
				$is  = $now && Replay::is_date( $now['sale_ready_override'] ?? null ) ? (string) $now['sale_ready_override'] : null;
				if ( null !== $was && null === $is ) {
					/* translators: 1: group id, 2: date */
					$days[] = sprintf( __( '#%1$d\'s own Ready to ship day %2$s was dropped after the tie ("Use the fish order\'s date"): without the order it now has no Ready to ship day. Undo that History entry too to get %2$s back.', 'fishotel-misc-plugin' ), $id, Dates::us( $was ) );
				}
				$fish = $data['before'][ (string) $id ]['species'] ?? ( $data['before'][ $id ]['species'] ?? null );
				if ( $now && null !== $fish && '' !== (string) $fish && Species::key( (string) $fish ) !== Species::key( (string) ( $now['species'] ?? '' ) ) ) {
					/* translators: 1: group id, 2: its fish now, 3: its fish before the tie */
					$days[] = sprintf( __( '#%1$d is %2$s now ("Correct the fish…" after the tie); it was %3$s. The Undo does not change its fish back: correct it on the Fish groups tab if it should be %3$s again.', 'fishotel-misc-plugin' ), $id, (string) $now['species'], (string) $fish );
				}
			}

			$marker = $store->record_event( (int) $data['head'], array_merge( $base, array( 'type' => 'note', 'qty' => null, 'note' => Replay::NOTE_UNDO . (int) $event['id'], 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) ), $today, $settings );
			foreach ( $data['members'] as $id ) {
				if ( $id === (int) $data['head'] ) {
					continue;
				}
				$member = $store->stay( $id, $today, $settings );
				foreach ( $member ? (array) $member['events'] : array() as $ev ) {
					if ( self::member_of( $ev['note'] ?? '' ) === (int) $event['id'] && ! Replay::is_undone( (array) $member['events'], (int) $ev['id'] ) ) {
						$store->record_event( $id, array_merge( $base, array( 'type' => 'note', 'qty' => null, 'note' => Replay::NOTE_UNDO . (int) $ev['id'], 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) ), $today, $settings );
					}
				}
			}

			$out['ok'] = true;
			/* translators: 1: fish order ref, 2: line number, 3: groups */
			$out['message'] = sprintf( __( 'Tie to fish order %1$s taken back (undo): line %2$d no longer counts %3$s. The fish stay where they are.', 'fishotel-misc-plugin' ), $data['ref'], $data['line_no'], implode( ', ', array_map( static function ( $id ) {
				return '#' . $id;
			}, $family ? $family : $data['members'] ) ) );
			if ( $kept ) {
				$out['message'] .= ' ' . implode( ' ', $kept );
			}
			if ( $days ) {
				$out['message'] .= ' ' . implode( ' ', $days );
			}
			if ( ! $marker ) {
				$out['message'] .= ' ' . __( 'The History could not mark the entry undone: press Undo once more to mark it (nothing else will change).', 'fishotel-misc-plugin' );
			}
			$out['flash'] = (bool) ( $kept || $days );
		} finally {
			if ( true === $lock ) {
				$store->unlock( self::LOCK );
			}
		}

		return $out;
	}

	/**
	 * A tie entry in the History's words (pure): "Tied to fish order
	 * 2026-3, line 4 (Test Tang · M): counted with that order now …". The
	 * JSON is never shown.
	 *
	 * @param array $event The entry.
	 * @return string
	 */
	public static function event_text( array $event ) {
		$note = (string) ( $event['note'] ?? '' );
		if ( self::member_of( $note ) > 0 ) {
			$head = self::member_head( $note );
			return $head > 0
				/* translators: %d: group id */
				? sprintf( __( 'Tied to the fish order with group #%d (its History entry has the Undo).', 'fishotel-misc-plugin' ), $head )
				: __( 'Tied to a fish order with the group it was split off (that group\'s History entry has the Undo).', 'fishotel-misc-plugin' );
		}
		$data = self::decode( $note );
		if ( ! $data ) {
			return '';
		}
		$cost = $data['wrote']['landed_cost'] ?? null;
		/* translators: 1: fish order ref, 2: line number, 3: line label */
		$text = sprintf( __( 'Tied to fish order %1$s, line %2$d (%3$s): counted with that order now.', 'fishotel-misc-plugin' ), $data['ref'], $data['line_no'], $data['label'] );
		$text .= ' ' . ( null !== $cost && is_numeric( $cost )
			/* translators: %s: landed cost per fish */
			? sprintf( __( 'Supplier, order ref and landed cost from the order ($%s a fish).', 'fishotel-misc-plugin' ), number_format( (float) $cost, 2, '.', ',' ) )
			: __( 'Supplier and order ref from the order.', 'fishotel-misc-plugin' ) );
		if ( count( $data['members'] ) > 1 ) {
			/* translators: %s: group ids */
			$text .= ' ' . sprintf( __( 'With %s, split off it.', 'fishotel-misc-plugin' ), implode( ', ', array_map( static function ( $id ) {
				return '#' . $id;
			}, array_slice( $data['members'], 1 ) ) ) );
		}
		return $text;
	}
}
