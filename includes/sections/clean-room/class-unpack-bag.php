<?php
/**
 * Unpack on the phone (0.46.36) — a bag written, on a store (the real
 * Store or the tests' stand-in). Everything is read again under the one
 * lock every check-in and tie takes (Tie::LOCK); the phone is never
 * trusted. Nothing is written before the owner's Yes: this class is only
 * reached by the Front Desk's acts bag / not_came / came_after_all /
 * rest_not_came.
 *
 * A bag, step by step (put()):
 *  0. its key already on an arrival of the order → "Already saved — this
 *     bag is in.", nothing written (a retry after a lost answer);
 *  1. the checks (the order closed, the day — Unpack::LATE_BAG_DAYS, 14 —,
 *     the line, the numbers, the tanks, a line tied to a group added by
 *     hand, a group that finished QT, the line changed since the screen
 *     was drawn, a group added by hand that may be these fish);
 *  2. a fish not on the order → one new line (Store::insert_order_line());
 *  3. the FIRST bag of a line: its counts and its measured size on the
 *     line (what the owner does at the desk), then Orders::check_in() for
 *     that line alone — the desk's own code, with the bag's tanks, its
 *     note, the order's status left alone, the lines still waiting costed
 *     as expected (and the QT start of the order: Start QT late);
 *  4. a LATER bag (more()): one more arrival on the line's own group, in
 *     the tank the group stands in, its DOA a loss noted "doa" (with
 *     Loss_Stock as at the desk), a split per further tank;
 *  5. the line's counts worked out from the events (sync_line());
 *  6. no line waiting → the order is received, and the landed cost per
 *     fish worked out again on the bags' groups (refresh_landed()).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Unpack_Bag
 */
class Unpack_Bag {

	/* ============================================================== */
	/*  Reading: the orders waiting, one order's screen                */
	/* ============================================================== */

	/**
	 * The fish orders waiting to be unpacked, newest first: draft /
	 * ordered / received, a line still in its bags, and a Received day
	 * empty or within Unpack::LATE_BAG_DAYS of today.
	 *
	 * @param object $store    Store or stand-in.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array[] id, ref, supplier, origin, lines, waiting, orderDate, received; desk (true, 0.46.42): its QT runs already,
	 *                 so the desk checks it in — listed last, the phone only says so.
	 */
	public static function waiting_orders( $store, $today, array $settings ) {
		$heads = array();
		foreach ( (array) $store->orders( array( 'open' => true ) ) as $order ) {
			if ( Unpack::open_status( $order ) && Unpack::day_ok( $order['received_date'] ?? null, $today ) ) {
				$heads[ (int) $order['id'] ] = $order;
			}
		}
		if ( ! $heads ) {
			return array();
		}
		$lines   = (array) $store->lines_for_orders( array_keys( $heads ) );
		$own_ids = array();
		foreach ( $lines as $list ) {
			foreach ( $list as $line ) {
				if ( ! empty( $line['stay_id'] ) ) {
					$own_ids[] = (int) $line['stay_id'];
				}
			}
		}
		$figures = Orders::figures_for( $store, $own_ids );
		$names   = self::building_names( $store );
		$out     = array();
		$desk    = array();
		foreach ( $heads as $id => $order ) {
			$states = array();
			foreach ( $lines[ $id ] ?? array() as $line ) {
				$states[ (int) $line['id'] ] = Unpack::line_state( $line, self::arrived_of( $line, $figures ) );
			}
			$counts = Unpack::counts( $states );
			if ( $counts['waiting'] < 1 ) {
				continue;
			}
			$row = array(
				'id'        => (int) $id,
				'ref'       => (string) $order['ref'],
				'supplier'  => (string) $order['supplier'],
				'origin'    => (string) $order['origin'],
				'lines'     => $counts['total'],
				'waiting'   => $counts['waiting'],
				'orderDate' => Replay::is_date( $order['order_date'] ?? null ) ? (string) $order['order_date'] : '',
				'received'  => Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : '',
				// Its Spa building (0.46.38.1 review): a tank screen lists its own building's orders first.
				'buildingId' => (int) ( $order['building_id'] ?? 0 ),
				'building'   => $names[ (int) ( $order['building_id'] ?? 0 ) ] ?? '',
			);
			if ( Early_Qt::running( $store, (int) $id ) ) {
				$desk[] = $row + array( 'desk' => true );
			} else {
				$out[] = $row;
			}
		}
		return array_merge( $out, $desk );
	}

	/**
	 * Building id → its name as the screens show it ("Building 500").
	 *
	 * @param object $store Store.
	 * @return array
	 */
	private static function building_names( $store ) {
		$out = array();
		if ( ! method_exists( $store, 'buildings' ) ) {
			return $out;
		}
		foreach ( (array) $store->buildings() as $building ) {
			$out[ (int) ( $building['id'] ?? 0 ) ] = Layout::building_label( (array) $building );
		}
		return $out;
	}

	/**
	 * What a line's own group arrived, from figures.
	 *
	 * @param array $line    The line.
	 * @param array $figures stay id → figures.
	 * @return int
	 */
	private static function arrived_of( array $line, array $figures ) {
		$own = (int) ( $line['stay_id'] ?? 0 );
		return $own > 0 && isset( $figures[ $own ] ) ? (int) $figures[ $own ]['arrived'] : 0;
	}

	/**
	 * Whether no fish of the order came in yet: no line's own group
	 * arrived a fish (net). True before the first bag, and again after
	 * every bag was taken back with Undo — the phone then asks "When did
	 * these fish come in?" (with Start QT late) again, or sends the answer
	 * it still holds, so the order's QT start is never lost with a bag.
	 *
	 * @param array[] $lines   The order's lines.
	 * @param array   $figures stay id → figures (Orders::figures_for()).
	 * @return bool
	 */
	private static function nothing_in( array $lines, array $figures ) {
		foreach ( $lines as $line ) {
			if ( self::arrived_of( $line, $figures ) > 0 ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * One order as the Unpack screen draws it.
	 *
	 * @param object $store    Store or stand-in.
	 * @param int    $order_id The order.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array|null null when there is no such order.
	 */
	public static function screen( $store, $order_id, $today, array $settings ) {
		$order = $store->order( (int) $order_id );
		if ( ! $order ) {
			return null;
		}
		$lines   = (array) ( $order['lines'] ?? array() );
		$own_ids = array();
		foreach ( $lines as $line ) {
			if ( ! empty( $line['stay_id'] ) ) {
				$own_ids[] = (int) $line['stay_id'];
			}
		}
		$figures = Orders::figures_for( $store, $own_ids );
		$groups  = $own_ids ? (array) $store->stays_by_ids( $own_ids, $today, $settings ) : array();
		$bagged  = method_exists( $store, 'bagged_line_ids' ) ? array_flip( (array) $store->bagged_line_ids( (int) $order['id'] ) ) : array();
		$suggest = self::suggested_tanks( $store, $order, $groups, $today, $settings );
		$emptied = $own_ids ? Orders::emptied_lines( $store, $lines, $today, $settings ) : array();

		$rows   = array();
		$states = array();
		foreach ( $lines as $index => $line ) {
			$id      = (int) $line['id'];
			$arrived = self::arrived_of( $line, $figures );
			$state   = Unpack::line_state( $line, $arrived );
			$group   = ! empty( $line['stay_id'] ) && isset( $groups[ (int) $line['stay_id'] ] ) ? $groups[ (int) $line['stay_id'] ] : null;
			$live    = $group ? (int) $group['qty_live'] : 0;

			$states[ $id ] = $state;
			$rows[]        = array(
				'id'         => $id,
				'no'         => $index + 1,
				'name'       => (string) $line['species'],
				'sci'        => (string) ( $line['sci_name'] ?? '' ),
				'written'    => trim( (string) ( $line['label_name'] ?? '' ) . ( '' !== Unpack::written_of( (string) $line['notes'] ) ? ( '' !== trim( (string) ( $line['label_name'] ?? '' ) ) ? ' · ' : '' ) . Unpack::written_of( (string) $line['notes'] ) : '' ) ),
				'code'       => Unpack::code_of( (string) $line['notes'] ),
				'size'       => (string) ( $line['size_label'] ?? '' ),
				'sizeSlug'   => (string) ( $line['size_slug'] ?? '' ),
				'ordered'    => (int) $line['qty_ordered'],
				'expected'   => Unpack::expected( $line ),
				'typed'      => empty( $line['stay_id'] ) && null !== $line['qty_received'] && (int) $line['qty_received'] > 0,
				'in'         => 'in' === $state ? $arrived : 0,
				'doa'        => 'in' === $state ? (int) ( $figures[ (int) $line['stay_id'] ]['doa'] ?? 0 ) : 0,
				'state'      => $state,
				'notOrdered' => 0 === (int) $line['qty_ordered'],
				'tank'       => $group && $live > 0 ? (int) ( $group['tank_number'] ?? 0 ) : 0,
				'suggest'    => (int) ( $suggest[ $id ] ?? 0 ),
				'groupId'    => (int) ( $line['stay_id'] ?? 0 ),
				// Whether its next bag is a FIRST bag — put()'s own rule ($later), so the phone's read-back
				// never takes a bag another way than the server: no group, or its group emptied by an Undo.
				'firstBag'   => null === $group || isset( $emptied[ $id ] ),
				// What a later bag joins (0.46.37): the group's own size and QT start ('' = its Received day).
				'groupSize'  => $group ? (string) ( $group['size_slug'] ?? '' ) : '',
				'groupSizeLabel' => $group ? (string) ( $group['size_label'] ?? '' ) : '',
				'groupQt'    => $group && ! empty( $group['qt_start_late'] ) && Replay::is_date( $group['qt_start_date'] ?? null ) ? (string) $group['qt_start_date'] : '',
				'groupOwnQt' => $group && Replay::is_date( $group['qt_start_override'] ?? null ),
				'groupReceived' => $group && Replay::is_date( $group['checkin_date'] ?? null ) ? (string) $group['checkin_date'] : '',
				'live'       => $live,
				'finished'   => $group && $live > 0 && ( 'in_qt' !== (string) $group['status'] || ! Temp_Tanks::takes_arrivals( array( 'status' => 'active', 'building' => array( 'area' => (string) ( $group['building_area'] ?? '' ) ) ) ) ),
				'desk'       => ! empty( $line['stay_id'] ) && ! isset( $bagged[ $id ] ),
				'seen'       => Unpack::seen_token( $line, $arrived ),
			);
		}
		$counts  = Unpack::counts( $states );
		$nothing = self::nothing_in( $lines, $figures );

		// Decision 3, warn only: the Spa tanks whose water is already being dosed for other groups —
		// the read-back says so when these fish start QT late (Qt_Start::building_dosing()).
		$dosing    = array();
		$sentences = array();
		$protocols = Settings::protocols();
		// The order's own groups are no "other group" — split-off ones included (0.46.38.1: a bag split
		// into a second tank counted its own sister group as another group being dosed).
		$not_other = array_merge( $own_ids, array_keys( Qt_Start::order_groups( $store, $order, $today, $settings ) ) );
		foreach ( (array) $store->tanks() as $tank ) {
			$bid = (int) ( $tank['building_id'] ?? 0 );
			if ( $bid <= 0 ) {
				continue;
			}
			if ( ! array_key_exists( $bid, $sentences ) ) {
				$sentences[ $bid ] = Qt_Start::building_dosing( $store, $bid, $not_other, $today, $settings, $protocols, (string) ( $order['received_date'] ?? '' ) );
			}
			if ( '' !== $sentences[ $bid ] ) {
				$dosing[ (string) (int) $tank['number'] ] = $sentences[ $bid ];
			}
		}
		$day_ok  = Unpack::day_ok( $order['received_date'] ?? null, $today );
		$early   = Early_Qt::phone_text( $store, $order, $today ); // Its QT runs before the count (0.46.42): the phone says where to check it in.
		$qt      = self::order_qt( $store, $order, $today, $settings ); // The read-back says what the bag will write.

		return array(
			'order'  => array(
				'id'           => (int) $order['id'],
				'ref'          => (string) $order['ref'],
				'supplier'     => (string) $order['supplier'],
				'origin'       => (string) $order['origin'],
				'status'       => (string) $order['status'],
				'closed'       => 'closed' === (string) $order['status'],
				'received'     => Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : '',
				'saleDate'     => Replay::is_date( $order['sale_date'] ?? null ) ? (string) $order['sale_date'] : '',
				'nothingIn'    => $nothing,
				'dayOk'        => $day_ok,
				'refusal'      => 'closed' === (string) $order['status'] ? self::closed_text( $order ) : ( '' !== $early ? $early : ( $day_ok ? '' : Unpack::late_text( (string) $order['ref'], (string) $order['received_date'] ) ) ),
				'qtStart'      => $qt,
			) + ( '' !== $early ? array( 'desk' => $early ) : array() ) + array(
				// The earliest Received day a bag may still take (decision 5). 'yesterday' is its name from
				// 0.46.36, kept for a page drawn before 0.46.38.1; 'earliest' says what it is.
				'yesterday'    => Replay::add_days( $today, -Unpack::LATE_BAG_DAYS ),
				'earliest'     => Replay::add_days( $today, -Unpack::LATE_BAG_DAYS ),
				'lateNote'     => Unpack::late_note( $order['received_date'] ?? null, $today ), // "Received 12-14-26, 4 days ago" (0.46.38.1).
				'qtPending'    => self::pending_qt( $order, $today ), // Start QT late as the desk's Save kept it (0.46.38.1).
				'qtMax'        => Replay::QT_START_MAX_LATE,
				'maxTanks'     => Unpack::MAX_TANKS,
				'dosing'       => (object) $dosing,
				'buildingId'   => (int) ( $order['building_id'] ?? 0 ), // 0.46.38.1 review: the read-back says a tank of another building.
				'building'     => self::building_names( $store )[ (int) ( $order['building_id'] ?? 0 ) ] ?? '',
			),
			'lines'  => $rows,
			'counts' => $counts,
		);
	}

	/**
	 * The words for a closed order.
	 *
	 * @param array $order The order.
	 * @return string
	 */
	private static function closed_text( array $order ) {
		/* translators: %s: order ref */
		return sprintf( __( 'Fish order %s is closed. Reopen it on the order page to check more in.', 'fishotel-misc-plugin' ), (string) $order['ref'] );
	}

	/**
	 * The tank each waiting line is offered first: its group's tank (fish
	 * still in it), the first tank of its Split plan, the tank typed on
	 * it, else an empty Spa tank of the order's building — each empty
	 * tank offered to one line only, as "Check in received fish" picks
	 * them (Orders::pick_tank()).
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order with its lines.
	 * @param array  $groups   Own groups by id.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array<int, int> line id → tank number.
	 */
	public static function suggested_tanks( $store, array $order, array $groups, $today, array $settings ) {
		$spa      = Orders::spa_tanks( $store );
		$by_id    = array();
		foreach ( $spa as $tank ) {
			$by_id[ (int) $tank['id'] ] = $tank;
		}
		$occupied = array();
		foreach ( (array) $store->open_stays( array(), $today, $settings ) as $stay ) {
			if ( ! empty( $stay['tank_id'] ) ) {
				$occupied[] = (int) $stay['tank_id'];
			}
		}
		$plans = Splits::plans( array_column( (array) $order['lines'], 'id' ) );
		$out   = array();
		$later = array();
		foreach ( (array) $order['lines'] as $line ) {
			$id    = (int) $line['id'];
			$group = ! empty( $line['stay_id'] ) && isset( $groups[ (int) $line['stay_id'] ] ) ? $groups[ (int) $line['stay_id'] ] : null;
			if ( $group && (int) $group['qty_live'] > 0 && ! empty( $group['tank_number'] ) ) {
				$out[ $id ] = (int) $group['tank_number'];
				continue;
			}
			$plan = isset( $plans[ $id ] ) && is_array( $plans[ $id ] ) && $plans[ $id ] ? $plans[ $id ] : array();
			$want = $plan ? (int) $plan[0]['tank_id'] : (int) ( $line['tank_id'] ?? 0 );
			if ( $want > 0 && isset( $by_id[ $want ] ) ) {
				$out[ $id ]  = (int) $by_id[ $want ]['number'];
				$occupied[] = $want;
				continue;
			}
			$later[] = $id;
		}
		foreach ( $later as $id ) {
			$tank = Orders::pick_tank( $spa, $occupied, $order['building_id'] ?? null, null );
			if ( $tank ) {
				$out[ $id ]  = (int) $tank['number'];
				$occupied[] = (int) $tank['id'];
			}
		}
		return $out;
	}

	/**
	 * The QT start of an order's groups (Start QT late, 0.46.36): the one
	 * late QT start its groups share, else '' (QT starts on Received).
	 *
	 * @param object $store  Store.
	 * @param array  $order  The order.
	 * @param array  $groups Own groups by id (hydrated: qt_start_override).
	 * @return string Y-m-d or ''.
	 */
	public static function order_qt_start( $store, array $order, array $groups ) {
		unset( $store, $order );
		$days = array();
		foreach ( $groups as $group ) {
			if ( Replay::is_date( $group['qt_start_override'] ?? null ) ) {
				$days[ (string) $group['qt_start_override'] ] = true;
			}
		}
		return 1 === count( $days ) ? (string) key( $days ) : '';
	}

	/* ============================================================== */
	/*  Writing: a bag                                                 */
	/* ============================================================== */

	/**
	 * Put one bag in (see the class doc). Never trusts the phone: the
	 * order, the line and the tanks are read again under the lock.
	 *
	 * @param object $store    Store or stand-in.
	 * @param int    $order_id The order.
	 * @param array  $raw      The posted bag (Unpack::bag_in()).
	 * @param array  $base     actor_id.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array message, event_ids, already, received, left — or error (+ ask: changed | looks).
	 */
	public static function put( $store, $order_id, array $raw, array $base, $today, array $settings ) {
		$bag = Unpack::bag_in( $raw );
		if ( '' === $bag['key'] ) {
			return array( 'error' => __( 'This bag has no key. Reload the page and try again.', 'fishotel-misc-plugin' ) );
		}
		$base = array(
			'actor_id' => (int) ( $base['actor_id'] ?? 0 ),
			'source'   => 'order',
		);
		$lock = $store->lock( Tie::LOCK );
		if ( false === $lock ) {
			return array( 'error' => Tie::busy_text() );
		}
		try {
			Early_Qt::fresh(); // A QT started at the desk since this request began (0.46.42).
			return self::put_locked( $store, (int) $order_id, $bag, $base, $today, $settings );
		} finally {
			if ( true === $lock ) {
				$store->unlock( Tie::LOCK );
			}
		}
	}

	/**
	 * put() under the lock.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id Order.
	 * @param array  $bag      Unpack::bag_in().
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array
	 */
	private static function put_locked( $store, $order_id, array $bag, array $base, $today, array $settings ) {
		$order = $store->order( $order_id );
		if ( ! $order ) {
			return array( 'error' => __( 'That fish order no longer exists.', 'fishotel-misc-plugin' ) );
		}
		// 0. A retry of a bag that is in already.
		$seen_line = (int) $store->bag_key_seen( $order_id, $bag['key'] );
		if ( $seen_line > 0 && (int) $bag['line_id'] > 0 && $seen_line !== (int) $bag['line_id'] ) {
			return array( 'error' => __( 'This bag\'s key belongs to another line\'s bag. Close the bag and open it again.', 'fishotel-misc-plugin' ) );
		}
		if ( $seen_line > 0 ) {
			return array(
				'message'   => __( 'Already saved — this bag is in.', 'fishotel-misc-plugin' ),
				'event_ids' => array(),
				'already'   => true,
			);
		}

		// 1. The checks, before anything is written.
		if ( 'closed' === (string) $order['status'] ) {
			return array( 'error' => self::closed_text( $order ) );
		}
		$desk = Early_Qt::phone_text( $store, $order, $today, (int) $bag['line_id'] );
		if ( '' !== $desk ) {
			return array( 'error' => $desk ); // Its QT runs already: counted at the desk (0.46.42).
		}
		$own_ids = array();
		foreach ( (array) $order['lines'] as $line ) {
			if ( ! empty( $line['stay_id'] ) ) {
				$own_ids[] = (int) $line['stay_id'];
			}
		}
		$nothing_in = self::nothing_in( (array) $order['lines'], Orders::figures_for( $store, $own_ids ) );
		$received = Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : '';
		$set_day  = '';
		if ( $nothing_in && '' !== $bag['received'] && $bag['received'] !== $received ) {
			// The once-per-order answer "When did these fish come in?": never a day still to come.
			if ( strcmp( $bag['received'], (string) $today ) > 0 ) {
				return array( 'error' => __( 'The fish cannot come in on a day still to come.', 'fishotel-misc-plugin' ) );
			}
			$set_day  = $bag['received'];
			$received = $set_day;
		}
		if ( ! Unpack::day_ok( $received, $today ) ) {
			return array( 'error' => Unpack::late_text( (string) $order['ref'], $received ) );
		}
		$day = Tie::checkin_day( '' !== $received ? $received : null, $today )['ymd'];

		$numbers = Unpack::check_numbers( $bag );
		if ( '' !== $numbers['error'] ) {
			return array( 'error' => $numbers['error'] );
		}
		$parts = array();
		foreach ( $numbers['parts'] as $part ) {
			$tank    = $store->tank_by_number( (int) $part['tank'] );
			$refusal = Unpack::tank_refusal( $tank, (int) $part['tank'] );
			if ( '' !== $refusal ) {
				return array( 'error' => $refusal );
			}
			$parts[] = array(
				'qty'     => (int) $part['qty'],
				'tank_id' => (int) $tank['id'],
				'tank'    => (int) $tank['number'],
			);
		}

		$size = null;
		if ( '' !== $bag['size'] ) {
			foreach ( (array) Sizes::standard( $store, $settings )['sizes'] as $standard ) {
				if ( (string) $standard['slug'] === $bag['size'] ) {
					$size = array(
						'slug'  => (string) $standard['slug'],
						'label' => (string) $standard['label'],
					);
				}
			}
			if ( null === $size ) {
				return array( 'error' => __( 'That size is not in the size list any more. Pick another.', 'fishotel-misc-plugin' ) );
			}
		}

		$line = null;
		$no   = 0;
		foreach ( (array) $order['lines'] as $index => $candidate ) {
			if ( (int) $candidate['id'] === (int) $bag['line_id'] ) {
				$line = $candidate;
				$no   = $index + 1;
			}
		}
		if ( $bag['line_id'] > 0 && ! $line ) {
			return array( 'error' => __( 'That line is no longer on this fish order. Reload the page.', 'fishotel-misc-plugin' ) );
		}
		if ( ! $line ) {
			if ( '' === trim( $bag['species'] ) ) {
				return array( 'error' => __( 'Which fish? Pick one.', 'fishotel-misc-plugin' ) );
			}
			if ( count( (array) $order['lines'] ) >= Unpack::MAX_LINES ) {
				/* translators: %d: lines */
				return array( 'error' => sprintf( __( 'This order has %d lines, the most it can hold.', 'fishotel-misc-plugin' ), Unpack::MAX_LINES ) );
			}
		}

		$group  = null;
		$events = array();
		if ( $line && ! empty( $line['stay_id'] ) ) {
			$group  = $store->stay( (int) $line['stay_id'], $today, $settings );
			$events = $group ? (array) ( $group['events'] ?? array() ) : array();
			if ( $group && in_array( (string) $group['source'], Tie::HAND_SOURCES, true ) ) {
				/* translators: 1: line number, 2: group id */
				return array( 'error' => sprintf( __( 'Line %1$d is tied to group #%2$d, added by hand. Put more of these fish in at the desk.', 'fishotel-misc-plugin' ), $no, (int) $group['id'] ) );
			}
			if ( $group && (int) $group['qty_live'] > 0 && ( 'in_qt' !== (string) $group['status'] || ! Temp_Tanks::takes_arrivals( $store->tank( (int) $group['tank_id'] ) ) ) ) {
				/* translators: 1: line number, 2: tank number */
				return array( 'error' => sprintf( __( 'Line %1$d\'s fish finished QT already (Tank %2$d). A bag that came later goes on a fish order of its own.', 'fishotel-misc-plugin' ), $no, (int) ( $group['tank_number'] ?? 0 ) ) );
			}
			// A group below 0 inside (its arrival taken back in History while its dead or lost fish
			// stood — allowed until 0.46.37) would swallow this bag's fish: the phone would say 3 went
			// in and the tank would hold fewer. Refused, nothing written.
			if ( $group && ! empty( Replay::state( $group, $events, $today )['overdrawn'] ) ) {
				/* translators: 1: line number, 2: group id */
				return array( 'error' => sprintf( __( 'Line %1$d\'s group #%2$d still has dead or lost fish whose arrival was taken back. Undo those on the group\'s History first, then put this bag in.', 'fishotel-misc-plugin' ), $no, (int) $group['id'] ) );
			}
		}
		// A line whose group an Undo emptied is waiting again: its next bag is a FIRST bag (0.46.37) —
		// the bag's own size is stored, as the phone reads back (Orders::emptied_lines()).
		$later = $group && ! isset( Orders::emptied_lines( $store, array( $line ), $today, $settings )[ (int) $line['id'] ] );
		if ( $line && ! $bag['another'] ) {
			$arrived = $group ? Unpack::net_arrived( $events ) : 0;
			if ( '' !== $bag['seen'] && Unpack::seen_token( $line, $arrived ) !== $bag['seen'] ) {
				return array(
					'error' => self::changed_text( $no, $line, $group, $arrived ),
					'ask'   => 'changed',
				);
			}
		}
		if ( $line && $later && null !== $size && ! Unpack::LATER_BAG_TAKES_LINE_SIZE && (string) ( $group['size_slug'] ?? '' ) !== $size['slug'] ) {
			/* translators: %d: line number */
			return array( 'error' => sprintf( __( 'Line %d went in at another size. Add this bag as a fish not on this order, so it has a line of its own.', 'fishotel-misc-plugin' ), $no ) );
		}
		if ( ( ! $line || ! $group ) && ! $bag['different'] ) {
			$looks = self::looks_text( $store, $order, $line, $bag, $today, $settings );
			if ( '' !== $looks ) {
				return array(
					'error' => $looks,
					'ask'   => 'looks',
				);
			}
		}

		// Start QT late and Systems' update: refused here, before the Received day or a new line is written.
		if ( $nothing_in && '' !== (string) $bag['qt_start'] ) {
			$check_day = '' !== $received ? $received : (string) $today;
			if ( strcmp( $check_day, (string) $today ) > 0 ) {
				$check_day = (string) $today; // As Orders::check_in(): never a day still to come.
			}
			$qt_check = Qt_Start::checkin_day( $bag['qt_start'], $check_day, $today );
			if ( '' !== $qt_check['error'] ) {
				return array( 'error' => $qt_check['error'] );
			}
			if ( '' !== $qt_check['day'] && ! Qt_Start::ready() ) {
				return array( 'error' => Qt_Start::updating_text() );
			}
		}

		// What this bag will store, worked out before anything is written. The phone sends what it read
		// back (0.46.37): when the two differ, nothing is written and the person is asked to look again.
		$qt_first = self::first_qt( $store, $order, $bag, $nothing_in, $today, $settings );
		$would    = self::would_store( $line, $later ? $group : null, $bag, $numbers['parts'], $size, $qt_first, $day );
		if ( null !== $bag['readback'] && Unpack::readback_differs( $bag['readback'], $would ) ) {
			return array(
				'error' => Unpack::readback_text( $would, (string) $today ),
				'ask'   => 'readback',
			);
		}

		// 2. A fish not on the order: one new line.
		$new_line = false;
		$old_day  = $order['received_date'] ?? null;
		if ( ! $line ) {
			$line_id = $store->insert_order_line(
				$order_id,
				array(
					'species'    => $bag['species'],
					'needs_id'   => Identify::is_unknown_name( $bag['species'] ),
					'size_slug'  => $size ? $size['slug'] : null,
					'size_label' => $size ? $size['label'] : null,
				)
			);
			if ( ! $line_id ) {
				return array( 'error' => __( 'The fish could not be added to the order. Try again.', 'fishotel-misc-plugin' ) );
			}
			$new_line = true;
			$order    = $store->order( $order_id );
			foreach ( (array) $order['lines'] as $index => $candidate ) {
				if ( (int) $candidate['id'] === (int) $line_id ) {
					$line = $candidate;
					$no   = $index + 1;
				}
			}
		}
		if ( '' !== $set_day ) {
			$store->update_order_fields( $order_id, array( 'received_date' => $set_day ) );
		}

		$qty    = (int) $bag['qty'];
		$dead   = (int) $bag['dead'];
		$before = Unpack::expected( $line ); // What the line expects as the phone read it back (a count typed at the desk, else ordered).
		if ( ! $later ) {
			$written = self::first( $store, $order_id, $line, $bag, $parts, $qt_first, $base, $today, $settings, $size );
		} else {
			$written = self::more( $store, $group, $bag, $parts, $day, $base, $today, $settings, self::refill_qt_start( $group, $qt_first ) );
		}
		if ( '' !== $written['error'] ) {
			// Nothing of the bag went in: the order as it was (its Received day, no new line).
			if ( '' !== $set_day ) {
				$store->update_order_fields( $order_id, array( 'received_date' => $old_day ) );
			}
			if ( $new_line ) {
				$store->delete_unpacked_line( (int) $line['id'] );
			}
			return array( 'error' => $written['error'] );
		}

		// 5. The line's counts from the events; 6. the order.
		self::sync_line( $store, (int) $line['id'], $today, $settings );
		$after = self::finish_order( $store, $order_id, $today, $settings );
		$line  = $after['lines'][ (int) $line['id'] ] ?? $line;

		$in   = (int) ( $after['in'][ (int) $line['id'] ] ?? 0 );
		$text = Unpack::bag_message( $no, (string) $line['species'], $written['parts'], min( $dead, $qty ), $in, max( $in, $later ? Unpack::expected( array_merge( $line, array( 'stay_id' => null, 'qty_received' => null ) ) ) : $before ), $after['counts']['waiting'], $after['short'] ) . '.';
		if ( $new_line ) {
			/* translators: 1: fish, 2: order ref, 3: line number */
			$text = sprintf( __( '%1$s added to %2$s as line %3$d (not ordered — type its cost on the order page if the supplier charged for it).', 'fishotel-misc-plugin' ), (string) $line['species'], (string) $order['ref'], $no ) . ' ' . $text;
		}
		if ( '' !== $written['stock'] ) {
			$text .= ' ' . Loss_Stock::sentence( (string) $line['species'] . ': ' . $written['stock'] );
		}
		if ( '' !== $written['qt'] ) {
			$text .= ' ' . Qt_Start::checkin_sentence( $written['qt'], max( 1, count( $written['parts'] ) ), (string) $today );
		}
		if ( $written['errors'] ) {
			$text .= ' ' . implode( ' ', $written['errors'] );
		}
		if ( $after['done'] ) {
			$text .= ' ' . $after['done'];
		}
		if ( $nothing_in && '' !== (string) $bag['received'] ) {
			// The once-per-order answer: its QT start is the order's for the bags put in later.
			$answered = Qt_Start::checkin_day( $bag['qt_start'], $day, $today )['day'];
			Qt_Start::keep_order_day( $order_id, $answered, $today );
			if ( $after['counts']['waiting'] > 0 && '' !== $answered && strcmp( $answered, (string) $today ) < 0 ) {
				// A day already over (0.46.38.1: fish confirmed days after they came in) is never kept by
				// keep_order_day(); it is kept as the order page's Start QT late instead, so the next lines'
				// first bags — here, or the desk's "Check in received fish" — start QT on it too, even when
				// this bag was all dead. Forgotten once no line waits (finish_order()).
				Qt_Start::keep_pending( $order_id, $answered );
			} elseif ( $after['counts']['waiting'] > 0 ) {
				Qt_Start::forget_pending( $order_id ); // The answer replaces what the desk's Save kept, as its check-in does.
			}
		}

		return array(
			'message'   => $text,
			'event_ids' => $written['event_ids'],
			'received'  => '' !== $after['done'],
			'left'      => $after['counts']['waiting'],
			'line_id'   => (int) $line['id'],
		);
	}

	/**
	 * The first bag of a line: Orders::check_in() for that line alone.
	 *
	 * @return array{error: string, event_ids: int[], parts: array[], stock: string, qt: string, errors: string[]}
	 */
	private static function first( $store, $order_id, array $line, array $bag, array $parts, $qt, array $base, $today, array $settings, $size ) {
		$qty  = (int) $bag['qty'];
		$dead = min( (int) $bag['dead'], $qty );
		$store->set_line_counts( (int) $line['id'], $qty, $dead );
		if ( null !== $size && (string) ( $line['size_slug'] ?? '' ) !== $size['slug'] ) {
			$store->update_line_fields(
				(int) $line['id'],
				array(
					'size_slug'  => $size['slug'],
					'size_label' => $size['label'],
				)
			); // A measured fish: the line takes its size, as at the desk.
		}
		$order = $store->order( $order_id );
		$qt    = (string) $qt; // Start QT late: first_qt() — the once-per-order answer, or the order's QT start.

		$cost = self::expected_cost( $store, $order, (int) $line['id'], $today, $settings );
		$opts = array(
			'only_line_ids' => array( (int) $line['id'] ),
			'parts'         => $parts ? array( (int) $line['id'] => array_map( static function ( $p ) { return array( 'qty' => (int) $p['qty'], 'tank_id' => (int) $p['tank_id'] ); }, $parts ) ) : array(),
			'status'        => false,
			// A line marked "did not come" says so in its first bag: its Undo marks it so again (0.46.37).
			// A Received number typed at the desk is kept in it too: its Undo gives the number back (0.46.38.1 review).
			'arrival_note'  => Unpack::bag_note( $bag['key'], $bag['inches'], $cost ) . ( isset( $line['qty_received'] ) && null !== $line['qty_received'] && 0 === (int) $line['qty_received'] ? ' · ' . Unpack::NOT_CAME_BEFORE : ( isset( $line['qty_received'] ) && (int) $line['qty_received'] > 0 ? ' · ' . Unpack::TYPED_BEFORE . (int) $line['qty_received'] : '' ) ),
			'expected'      => true,
		);
		if ( '' !== $qt ) {
			$opts['qt_start'] = $qt;
		}
		if ( ! $parts ) {
			// All dead: no tank was named — the line's group stands where the desk would have put it.
			$opts['parts'] = array();
		}
		$result = Orders::check_in( $store, $order, $today, $settings, $base, Costing::DEFAULT_PER_BOX, $opts );
		if ( ! $result['created'] ) {
			$store->set_line_counts( (int) $line['id'], $line['qty_received'], (int) $line['qty_doa'] ); // Nothing written: the line as it was.
			if ( null !== $size && (string) ( $line['size_slug'] ?? '' ) !== $size['slug'] ) {
				$store->update_line_fields(
					(int) $line['id'],
					array(
						'size_slug'  => $line['size_slug'] ?? null,
						'size_label' => $line['size_label'] ?? null,
					)
				);
			}
			return array(
				'error'     => $result['errors'] ? implode( ' ', $result['errors'] ) : __( 'The bag could not be checked in. Try again.', 'fishotel-misc-plugin' ),
				'event_ids' => array(),
				'parts'     => array(),
				'stock'     => '',
				'qt'        => '',
				'errors'    => array(),
			);
		}
		$row = $result['created'][0];
		$ids = array();
		foreach ( array_reverse( (array) $row['splits'] ) as $made ) {
			$ids = array_merge( $ids, array_map( 'intval', (array) $made['event_ids'] ) ); // Newest split first.
		}
		foreach ( array( 'qt_event_id', 'doa_event_id', 'event_id', 'checkin_event_id' ) as $key ) {
			if ( ! empty( $row[ $key ] ) ) {
				$ids[] = (int) $row[ $key ];
			}
		}
		$went = array();
		if ( $qty > $dead ) {
			$first = $qty - $dead;
			foreach ( (array) $row['splits'] as $made ) {
				$first -= (int) $made['qty'];
			}
			$went[] = array(
				'tank' => (int) $row['tank'],
				'qty'  => $first,
			);
			foreach ( (array) $row['splits'] as $made ) {
				$went[] = array(
					'tank' => (int) $made['tank'],
					'qty'  => (int) $made['qty'],
				);
			}
		}
		$errors = array_values( array_diff( (array) $result['errors'], array() ) );
		return array(
			'error'     => '',
			'event_ids' => $ids,
			'parts'     => $went,
			'stock'     => (string) ( $row['stock'] ?? '' ),
			'qt'        => ! empty( $row['qt_event_id'] ) ? (string) $result['qt_start'] : '',
			'errors'    => $errors,
		);
	}

	/**
	 * The landed cost per fish a first bag's check-in will write (the
	 * order costed with the lines still waiting as expected), to the cent.
	 *
	 * A line whose group an Undo emptied is costed as a line with no group,
	 * as Orders::check_in() costs it (Orders::emptied_lines()).
	 *
	 * @param object      $store    Store.
	 * @param array       $order    The order (the line's counts already set).
	 * @param int         $line_id  The line.
	 * @param string|null $today    Site date (null: no line is taken as emptied).
	 * @param array       $settings Settings.
	 * @return float|null
	 */
	public static function expected_cost( $store, array $order, $line_id, $today = null, array $settings = array() ) {
		$emptied  = null !== $today ? Orders::emptied_lines( $store, (array) $order['lines'], $today, $settings ) : array();
		$stay_ids = array();
		foreach ( (array) $order['lines'] as $index => $line ) {
			if ( isset( $emptied[ (int) $line['id'] ] ) ) {
				$order['lines'][ $index ]['stay_id'] = null;
				$line['stay_id']                     = null;
			}
			if ( ! empty( $line['stay_id'] ) ) {
				$stay_ids[] = (int) $line['stay_id'];
			} elseif ( (int) $line['id'] !== (int) $line_id && ( ! isset( $line['qty_received'] ) || null === $line['qty_received'] ) ) {
				$order['lines'][ $index ]['qty_received'] = (int) ( $line['qty_ordered'] ?? 0 );
			}
		}
		$resolved = Orders::resolve( $order, Orders::figures_for( $store, $stay_ids ), Costing::DEFAULT_PER_BOX );
		foreach ( $resolved['lines'] as $line ) {
			if ( (int) $line['id'] === (int) $line_id ) {
				return isset( $line['landed_per_fish'] ) && null !== $line['landed_per_fish'] ? Costing::cents( $line['landed_per_fish'] ) : null;
			}
		}
		return null;
	}

	/**
	 * The QT start a later bag gives a group that holds no fish (its
	 * first bag was all dead, its fish were lost, or its bag was taken
	 * back): the order's — the once-per-order answer while nothing of the
	 * order is in, else the one late QT start the order's groups share —
	 * so one order never ends with two QT starts. A group that holds fish,
	 * or has a QT start of its own, keeps what it has ('' = write nothing).
	 *
	 * @param array  $group    The line's own group (hydrated).
	 * @param string $qt_first first_qt(): the QT start a new group of this bag would get.
	 * @return string Y-m-d or ''.
	 */
	private static function refill_qt_start( array $group, $qt_first ) {
		if ( (int) $group['qty_live'] > 0 || Replay::is_date( $group['qt_start_override'] ?? null ) ) {
			return '';
		}
		return Replay::is_date( $qt_first ) ? (string) $qt_first : '';
	}

	/**
	 * The QT start of a bag's fish that go into a group of their own — a
	 * line's first bag, also again after an Undo emptied it: the
	 * once-per-order answer ("When did these fish come in?" and Start QT
	 * late) while nothing of the order is in and the bag carries it, else
	 * the order's (order_qt()). '' = QT starts on the Received day.
	 *
	 * @param object $store      Store.
	 * @param array  $order      The order with its lines.
	 * @param array  $bag        Unpack::bag_in().
	 * @param bool   $nothing_in Whether no fish of the order came in yet.
	 * @param string $today      Site date.
	 * @param array  $settings   Settings.
	 * @return string Y-m-d or ''.
	 */
	private static function first_qt( $store, array $order, array $bag, $nothing_in, $today, array $settings ) {
		if ( $nothing_in && '' !== (string) $bag['received'] ) {
			return (string) $bag['qt_start'];
		}
		return self::order_qt( $store, $order, $today, $settings );
	}

	/**
	 * The QT start a new group of the order gets when no answer goes with
	 * the bag: the day chosen for the whole order while it is today or
	 * still to come (Qt_Start::order_day(), 0.46.37 — one group's "Start QT today" never
	 * drops it), else the one late QT start the order's groups share
	 * (shared_qt_start()), else '' (the Received day). The phone's
	 * read-back shows it (screen()'s order.qtStart).
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order with its lines.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return string Y-m-d or ''.
	 */
	public static function order_qt( $store, array $order, $today, array $settings ) {
		$kept     = Qt_Start::order_day( (int) ( $order['id'] ?? 0 ), $today );
		$received = Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : '';
		if ( '' !== $kept && ( '' === $received || strcmp( $kept, $received ) > 0 ) ) {
			return $kept;
		}
		$shared = self::shared_qt_start( $store, $order, $today, $settings );
		if ( '' !== $shared || Qt_Start::order_groups( $store, $order, $today, $settings ) ) {
			return $shared; // Groups of the order hold fish: they say (a QT start changed on them since included).
		}
		return self::pending_qt( $order, $today );
	}

	/**
	 * "Start QT late" as the fish order page's Save kept it
	 * (Qt_Start::pending_day()), when the order's Received day takes it
	 * (Qt_Start::checkin_day(): from Received up to QT_START_MAX_LATE days
	 * after it), else '' (0.46.38.1). The phone's "When did these fish come
	 * in?" comes ticked with it, and it is the order's QT start for a line's
	 * first bag while no group of the order holds fish (order_qt()) — a day
	 * already over included (fish confirmed days after they came in, QT
	 * started meanwhile), which Qt_Start::order_day() never keeps. The
	 * desk's "Check in received fish" uses the same day.
	 *
	 * @param array  $order The order.
	 * @param string $today Site date.
	 * @return string Y-m-d or ''.
	 */
	public static function pending_qt( array $order, $today ) {
		$day      = Qt_Start::pending_day( (int) ( $order['id'] ?? 0 ) );
		$received = Replay::is_date( $order['received_date'] ?? null ) ? (string) $order['received_date'] : '';
		if ( '' === $day || '' === $received ) {
			return '';
		}
		$check = Qt_Start::checkin_day( $day, $received, $today );
		return '' === $check['error'] ? (string) $check['day'] : '';
	}

	/**
	 * What a bag will store, worked out before anything is written (pure
	 * but for the rows handed in): the size its group holds, how many, the
	 * dead, the tanks with their counts, and the day its fish start QT
	 * ('' = the Received day; '' too when no fish lives). The phone works
	 * out the same from its screen (bagReadback()'s stored); put() refuses
	 * a bag whose read-back differs (Unpack::readback_differs()).
	 *
	 * @param array|null $line     The line (null = a fish not on the order).
	 * @param array|null $group    The line's group when this is a LATER bag (null = a first bag).
	 * @param array      $bag      Unpack::bag_in().
	 * @param array[]    $parts    Unpack::check_numbers()['parts']: tank (number), qty.
	 * @param array|null $size     The measured size (slug, label) or null.
	 * @param string     $qt_first first_qt().
	 * @param string     $day      The Received day the bag is dated.
	 * @return array{size: string, size_label: string, qty: int, dead: int, tanks: array[], qt: string}
	 */
	public static function would_store( $line, $group, array $bag, array $parts, $size, $qt_first, $day ) {
		$qty  = (int) $bag['qty'];
		$dead = min( (int) $bag['dead'], $qty );
		if ( $group ) {
			$slug  = (string) ( $group['size_slug'] ?? '' );
			$label = (string) ( $group['size_label'] ?? '' );
		} elseif ( null !== $size ) {
			$slug  = (string) $size['slug'];
			$label = (string) $size['label'];
		} else {
			$slug  = (string) ( $line['size_slug'] ?? '' );
			$label = (string) ( $line['size_label'] ?? '' );
		}
		$qt = '';
		if ( $qty > $dead ) {
			if ( ! $group ) {
				$qt = Replay::is_date( $qt_first ) && (string) $qt_first !== (string) $day ? (string) $qt_first : '';
			} elseif ( (int) $group['qty_live'] > 0 || Replay::is_date( $group['qt_start_override'] ?? null ) ) {
				$qt = ! empty( $group['qt_start_late'] ) && Replay::is_date( $group['qt_start_date'] ?? null ) ? (string) $group['qt_start_date'] : '';
			} else {
				$qt = Replay::is_date( $qt_first ) && (string) $qt_first !== (string) ( $group['checkin_date'] ?? '' ) ? (string) $qt_first : '';
			}
		}
		$tanks = array();
		foreach ( $parts as $part ) {
			$tanks[] = array(
				'tank' => (int) $part['tank'],
				'qty'  => (int) $part['qty'],
			);
		}
		return array(
			'size'       => '' !== $slug ? $slug : '',
			'size_label' => '' !== $slug ? ( '' !== $label ? $label : $slug ) : '',
			'qty'        => $qty,
			'dead'       => $dead,
			'tanks'      => $tanks,
			'qt'         => $qt,
		);
	}

	/**
	 * The one late QT start the order's groups share — its lines' own
	 * groups (an emptied one included) and every group of the order that
	 * holds fish (split-off sisters included, as the QT start card counts
	 * them) — else '' (QT starts on Received).
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order with its lines.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return string Y-m-d or ''.
	 */
	private static function shared_qt_start( $store, array $order, $today, array $settings ) {
		$own = array();
		foreach ( (array) $order['lines'] as $line ) {
			if ( ! empty( $line['stay_id'] ) ) {
				$own[] = (int) $line['stay_id'];
			}
		}
		$groups = $own ? (array) $store->stays_by_ids( $own, $today, $settings ) : array();
		foreach ( Qt_Start::order_groups( $store, $order, $today, $settings ) as $id => $stay ) {
			$groups[ $id ] = $stay;
		}
		return self::order_qt_start( $store, $order, $groups );
	}

	/**
	 * A later bag of a line: one more arrival on its own group, in the
	 * tank the group stands in (an arrival's tank moves the group), its DOA
	 * a loss noted "doa", a split per further tank. The group's size is the
	 * line's (decision 6): the measured inches go in the note.
	 *
	 * @param object $store    Store.
	 * @param array  $group    The line's own group (with events).
	 * @param array  $bag      Unpack::bag_in().
	 * @param array  $parts    qty, tank_id, tank.
	 * @param string $day      The Received day the bag is dated.
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @param string $qt       A QT start for a group that holds no fish (refill_qt_start(); '' = none):
	 *                         written as check_in() writes it — after the arrival and its DOA loss, before
	 *                         the splits (the sisters carry it) — and taken back with the bag's Undo.
	 * @return array{error: string, event_ids: int[], parts: array[], stock: string, qt: string, errors: string[]}
	 */
	public static function more( $store, array $group, array $bag, array $parts, $day, array $base, $today, array $settings, $qt = '' ) {
		$out = array(
			'error'     => '',
			'event_ids' => array(),
			'parts'     => array(),
			'stock'     => '',
			'qt'        => '',
			'errors'    => array(),
		);
		$qty  = (int) $bag['qty'];
		$dead = min( (int) $bag['dead'], $qty );
		$live = (int) $group['qty_live'] > 0 && ! empty( $group['tank_id'] );
		$into = $live ? (int) $group['tank_id'] : ( $parts ? (int) $parts[0]['tank_id'] : (int) $group['tank_id'] );
		if ( $into <= 0 ) {
			$out['error'] = __( 'Which tank? Pick one.', 'fishotel-misc-plugin' );
			return $out;
		}
		// Noon of the Received day (now when that is today) — but never before an event already on the
		// group (a count, a loss, an Undo made today): its fish are worked out in that order. A bag
		// written later than its Received day carries the day in its note (0.46.37).
		$planned  = (string) $day === (string) $today ? gmdate( 'Y-m-d H:i:s' ) : Store::site_noon_utc( $day );
		$events   = isset( $group['events'] ) && is_array( $group['events'] ) ? $group['events'] : (array) $store->events( (int) $group['id'] );
		$event_at = Replay::after_events( $events, $planned, gmdate( 'Y-m-d H:i:s' ) );
		$note     = Unpack::bag_note( $bag['key'], $bag['inches'] );
		if ( Replay::is_date( $day ) && Replay::event_date( $event_at, Clean_Room::timezone() ) !== (string) $day ) {
			$note = Replay::with_received( $note, (string) $day );
		}
		$keep_day = $event_at !== $planned ? self::received_kept( $store, $group, $events, $qty, $into, $planned, $event_at, $note, $today, $settings ) : '';

		$arrival = $store->record_event(
			(int) $group['id'],
			array_merge(
				$base,
				array(
					'type'       => 'arrival',
					'qty'        => $qty,
					'to_tank_id' => $into,
					'event_at'   => $event_at,
					'note'       => $note,
				)
			),
			$today,
			$settings
		);
		if ( ! $arrival ) {
			$out['error'] = __( 'The arrival could not be recorded. Try again.', 'fishotel-misc-plugin' );
			return $out;
		}
		$ids = array( (int) $arrival['event_id'] );
		if ( '' !== $keep_day ) {
			// The group's Received day as the bag dated at noon of its day would have left it.
			$kept = $store->record_event( (int) $group['id'], array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . $keep_day ) ), $today, $settings );
			if ( is_array( $kept ) ) {
				array_unshift( $ids, (int) $kept['event_id'] );
			}
		}

		if ( $dead > 0 ) {
			// As the desk's check-in: with "a loss lowers the shop's stock" on, the same rule as any loss.
			$snap = Loss_Stock::on( $settings ) ? Loss_Stock::before( $store, $settings, (array) $store->stay( (int) $group['id'], $today, $settings ), $today ) : null;
			$lost = $store->record_event(
				(int) $group['id'],
				array_merge(
					$base,
					array(
						'type'     => 'loss',
						'qty'      => $dead,
						'note'     => Orders::DOA_NOTE,
						'event_at' => $event_at,
					)
				),
				$today,
				$settings
			);
			if ( is_array( $lost ) ) {
				array_unshift( $ids, (int) $lost['event_id'] );
				if ( $snap ) {
					$out['stock'] = implode( ' · ', Loss_Stock::after_loss( $store, $settings, $snap, $lost, $dead, (int) ( $base['actor_id'] ?? 0 ), $today )['parts'] );
				}
			}
		}

		// A group filled again takes the order's QT start (refill_qt_start()).
		$qt_errors = array();
		if ( '' !== (string) $qt && $qty > $dead ) {
			$noted = Qt_Start::set( $store, array( (int) $group['id'] ), (string) $qt, $base, $today, $settings );
			if ( $noted['event_ids'] ) {
				array_unshift( $ids, (int) $noted['event_ids'][0] );
				$out['qt'] = (string) $qt;
			} elseif ( '' !== $noted['error'] ) {
				$qt_errors[] = $noted['error'];
			} elseif ( $noted['refused'] ) {
				$qt_errors[] = Qt_Start::refusal( (string) reset( $noted['refused'] ), (string) ( $group['checkin_date'] ?? '' ) );
			}
		}

		// The bag's fish that go into another tank than the group's: a split each.
		$here  = $qty - $dead;
		$moves = array( array( 'qty' => 0, 'tank_id' => $into ) );
		foreach ( $parts as $part ) {
			if ( (int) $part['tank_id'] !== $into ) {
				$moves[] = array(
					'qty'     => (int) $part['qty'],
					'tank_id' => (int) $part['tank_id'],
				);
				$here   -= (int) $part['qty'];
			}
		}
		$split = count( $moves ) > 1 ? Splits::apply( $store, (int) $group['id'], $moves, $base, $today, $settings ) : array(
			'made'   => array(),
			'errors' => array(),
		);
		foreach ( (array) $split['made'] as $made ) {
			$ids = array_merge( array_map( 'intval', (array) $made['event_ids'] ), $ids ); // Newest first.
		}
		$out['errors'] = array_merge( $qt_errors, (array) $split['errors'] );
		$tank          = $store->tank( $into );
		if ( $here > 0 ) {
			$out['parts'][] = array(
				'tank' => (int) ( $tank['number'] ?? 0 ),
				'qty'  => $here,
			);
		}
		foreach ( (array) $split['made'] as $made ) {
			$out['parts'][] = array(
				'tank' => (int) $made['tank'],
				'qty'  => (int) $made['qty'],
			);
		}
		$out['event_ids'] = $ids;
		return $out;
	}

	/**
	 * The Received day a later bag must keep on its group when it is
	 * written after the group's last event instead of at noon of its day
	 * (pure but for the store's replay options): the group's Received day
	 * as the bag at noon would have left it, when the bag written later
	 * leaves another — the bag would have been the group's first arrival
	 * (its order's Received day was moved earlier at the desk). '' in every
	 * other case: nothing extra is written.
	 *
	 * @param object  $store    Store.
	 * @param array   $group    The group.
	 * @param array[] $events   Its events.
	 * @param int     $qty      Fish in the bag.
	 * @param int     $into     Tank id.
	 * @param string  $planned  Noon of the Received day (UTC).
	 * @param string  $event_at When the bag is written (UTC).
	 * @param string  $note     The bag's note.
	 * @param string  $today    Site date.
	 * @param array   $settings Settings.
	 * @return string Y-m-d or ''.
	 */
	public static function received_kept( $store, array $group, array $events, $qty, $into, $planned, $event_at, $note, $today, array $settings ) {
		if ( (int) $qty < 1 ) {
			return '';
		}
		$opts  = method_exists( $store, 'replay_opts' ) ? $store->replay_opts( $settings ) : Settings::replay_opts( $settings );
		$probe = array(
			'id'         => PHP_INT_MAX,
			'type'       => 'arrival',
			'qty'        => (int) $qty,
			'to_tank_id' => (int) $into,
		);
		$was   = Replay::state( $group, array_merge( $events, array( array_merge( $probe, array( 'event_at' => (string) $planned, 'note' => '' ) ) ) ), $today, $opts )['checkin_date'];
		$is    = Replay::state( $group, array_merge( $events, array( array_merge( $probe, array( 'event_at' => (string) $event_at, 'note' => (string) $note ) ) ) ), $today, $opts )['checkin_date'];
		return Replay::is_date( $was ) && (string) $was !== (string) $is ? (string) $was : '';
	}

	/**
	 * "Line 7 changed since this screen was drawn: checked in at the
	 * desk, 3 in Tank 512. Is this another bag of it?"
	 *
	 * @return string
	 */
	private static function changed_text( $no, array $line, $group, $arrived ) {
		if ( $group && $arrived > 0 ) {
			/* translators: 1: line number, 2: fish in, 3: tank number */
			return sprintf( __( 'Line %1$d changed since this screen was drawn: %2$d in now (Tank %3$d). Is this another bag of it?', 'fishotel-misc-plugin' ), (int) $no, (int) $arrived, (int) ( $group['tank_number'] ?? 0 ) );
		}
		if ( isset( $line['qty_received'] ) && 0 === (int) $line['qty_received'] && null !== $line['qty_received'] ) {
			/* translators: %d: line number */
			return sprintf( __( 'Line %d changed since this screen was drawn: it was marked "did not come". Is this a bag of it after all?', 'fishotel-misc-plugin' ), (int) $no );
		}
		/* translators: %d: line number */
		return sprintf( __( 'Line %d changed since this screen was drawn. Is this a bag of it?', 'fishotel-misc-plugin' ), (int) $no );
	}

	/**
	 * "Wait — group #45 (…, added by hand) may be these fish. If they are,
	 * tie them on the order page." (Tie::looks_here(), a line's first bag only.)
	 *
	 * @return string '' when no group added by hand looks like them.
	 */
	private static function looks_text( $store, array $order, $line, array $bag, $today, array $settings ) {
		if ( ! $line || ! method_exists( $store, 'hand_stays' ) || (int) $bag['qty'] <= (int) $bag['dead'] ) {
			return ''; // An all-dead bag puts nothing in a tank: nothing to mistake for fish already here.
		}
		$probe          = $order;
		$probe['lines'] = array( array_merge( $line, array( 'qty_received' => max( 1, (int) $bag['qty'] ) ) ) );
		$families       = Tie::families( (array) $store->hand_stays( $today, $settings ), Clean_Room::timezone() );
		$looks          = Tie::looks_here( $probe, $families, (array) $store->fish_product_names(), $today );
		$heads          = $looks[ (int) $line['id'] ] ?? array();
		if ( ! $heads ) {
			return '';
		}
		$head = (int) $heads[0];
		/* translators: 1: group id, 2: the group in words */
		return sprintf( __( 'Wait — group #%1$d (%2$s) may be these fish. If they are, tie them on the order page.', 'fishotel-misc-plugin' ), $head, Tie::family_text( $families[ $head ], true ) );
	}

	/* ============================================================== */
	/*  Did not come                                                   */
	/* ============================================================== */

	/**
	 * "Did not come" for a line (received 0, no event), or "It came after
	 * all" (received back to open). Only while nothing of the line is in
	 * (checked under the lock).
	 *
	 * @param object $store    Store.
	 * @param int    $order_id The order.
	 * @param int    $line_id  The line.
	 * @param bool   $came     True = "It came after all".
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array message — or error.
	 */
	public static function not_came( $store, $order_id, $line_id, $came, $today, array $settings ) {
		$lock = $store->lock( Tie::LOCK );
		if ( false === $lock ) {
			return array( 'error' => Tie::busy_text() );
		}
		try {
			Early_Qt::fresh();
			$order = $store->order( (int) $order_id );
			if ( ! $order ) {
				return array( 'error' => __( 'That fish order no longer exists.', 'fishotel-misc-plugin' ) );
			}
			if ( 'closed' === (string) $order['status'] ) {
				return array( 'error' => self::closed_text( $order ) );
			}
			$desk = Early_Qt::phone_text( $store, $order, $today, (int) $line_id );
			if ( '' !== $desk ) {
				return array( 'error' => $desk ); // Its QT runs already: counted at the desk (0.46.42).
			}
			$line = null;
			$no   = 0;
			foreach ( (array) $order['lines'] as $index => $candidate ) {
				if ( (int) $candidate['id'] === (int) $line_id ) {
					$line = $candidate;
					$no   = $index + 1;
				}
			}
			if ( ! $line ) {
				return array( 'error' => __( 'That line is no longer on this fish order. Reload the page.', 'fishotel-misc-plugin' ) );
			}
			if ( ! empty( $line['stay_id'] ) ) {
				$group = $store->stay( (int) $line['stay_id'], $today, $settings );
				if ( $group && Unpack::net_arrived( (array) ( $group['events'] ?? array() ) ) > 0 ) {
					/* translators: %d: line number */
					return array( 'error' => sprintf( __( 'Line %d has fish in a tank. Take its bag back with Undo first.', 'fishotel-misc-plugin' ), $no ) );
				}
				if ( $group && ! Unpack::has_bag_arrival( (array) ( $group['events'] ?? array() ) ) ) {
					// Checked in at the desk, never bagged: its typed counts are the desk's (sync_line()).
					/* translators: %d: line number */
					return array( 'error' => sprintf( __( 'Line %d was checked in at the desk. Change its counts on the fish order.', 'fishotel-misc-plugin' ), $no ) );
				}
			}
			$store->set_line_received( (int) $line['id'], $came ? null : 0 );
			$after = self::finish_order( $store, (int) $order_id, $today, $settings );
			/* translators: 1: line number, 2: fish */
			$text  = $came ? sprintf( __( 'Line %1$d %2$s: still to unpack', 'fishotel-misc-plugin' ), $no, (string) $line['species'] ) : sprintf( __( 'Line %1$d %2$s: did not come', 'fishotel-misc-plugin' ), $no, (string) $line['species'] );
			$text .= ' · ' . Unpack::left_text( $after['counts']['waiting'], $after['short'] );
			if ( $after['done'] ) {
				$text .= ' ' . $after['done'];
			}
			return array(
				'message'   => $text,
				'event_ids' => array(),
				'received'  => '' !== $after['done'],
				'left'      => $after['counts']['waiting'],
			);
		} finally {
			if ( true === $lock ) {
				$store->unlock( Tie::LOCK );
			}
		}
	}

	/**
	 * "Done — the rest did not come": every line still waiting (with
	 * nothing in) gets received 0, after one confirm on the phone.
	 *
	 * @param object $store    Store.
	 * @param int    $order_id The order.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array message — or error.
	 */
	public static function rest_not_came( $store, $order_id, $today, array $settings ) {
		$lock = $store->lock( Tie::LOCK );
		if ( false === $lock ) {
			return array( 'error' => Tie::busy_text() );
		}
		try {
			Early_Qt::fresh();
			$order = $store->order( (int) $order_id );
			if ( ! $order ) {
				return array( 'error' => __( 'That fish order no longer exists.', 'fishotel-misc-plugin' ) );
			}
			if ( 'closed' === (string) $order['status'] ) {
				return array( 'error' => self::closed_text( $order ) );
			}
			$desk = Early_Qt::phone_text( $store, $order, $today );
			if ( '' !== $desk ) {
				return array( 'error' => $desk ); // Its QT runs already: counted at the desk (0.46.42).
			}
			$own = array();
			foreach ( (array) $order['lines'] as $line ) {
				if ( ! empty( $line['stay_id'] ) ) {
					$own[] = (int) $line['stay_id'];
				}
			}
			$figures = Orders::figures_for( $store, $own );
			$marked  = 0;
			foreach ( (array) $order['lines'] as $line ) {
				if ( ! empty( $line['stay_id'] ) && ! Unpack::has_bag_arrival( (array) $store->events( (int) $line['stay_id'] ) ) ) {
					continue; // Checked in at the desk, never bagged: its typed counts stay.
				}
				if ( 'waiting' === Unpack::line_state( $line, self::arrived_of( $line, $figures ) ) && self::arrived_of( $line, $figures ) < 1 ) {
					$store->set_line_received( (int) $line['id'], 0 );
					$marked++;
				}
			}
			$after = self::finish_order( $store, (int) $order_id, $today, $settings );
			/* translators: %d: lines */
			$text = sprintf( _n( '%d line did not come.', '%d lines did not come.', $marked, 'fishotel-misc-plugin' ), $marked );
			if ( $after['done'] ) {
				$text .= ' ' . $after['done'];
			}
			return array(
				'message'   => $text,
				'event_ids' => array(),
				'received'  => '' !== $after['done'],
				'left'      => $after['counts']['waiting'],
			);
		} finally {
			if ( true === $lock ) {
				$store->unlock( Tie::LOCK );
			}
		}
	}

	/* ============================================================== */
	/*  The line's counts and the order                                */
	/* ============================================================== */

	/**
	 * A line's received / DOA counts worked out from its groups' events —
	 * ONLY for a line whose own group has an arrival noted "bag:" (undone
	 * or not). Received = what its own group arrived, net (null when 0: a
	 * bag taken back reads "still to unpack", never "did not come"); DOA =
	 * the line's DOA over its groups (Orders::figures_for()). A line
	 * checked in at the desk and never bagged keeps its typed counts.
	 *
	 * @param object $store    Store.
	 * @param int    $line_id  The line.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return bool Whether the counts were written.
	 */
	public static function sync_line( $store, $line_id, $today, array $settings ) {
		$line = self::line_by_id( $store, (int) $line_id, $today, $settings );
		if ( ! $line || empty( $line['stay_id'] ) ) {
			return false;
		}
		$own    = (int) $line['stay_id'];
		$events = (array) $store->events( $own );
		if ( ! Unpack::has_bag_arrival( $events ) ) {
			return false;
		}
		$figures  = Orders::figures_for( $store, array( $own ) );
		$f        = $figures[ $own ] ?? Orders::figures_from_events( $events );
		$arrived  = (int) $f['arrived'];
		$received = $arrived > 0 ? $arrived : ( Unpack::not_came_before( $events ) ? 0 : Unpack::typed_before( $events ) ); // Every bag taken back: as the line was before them (the number typed at the desk, 0.46.38.1 review).
		$doa      = (int) $f['doa'];
		if ( $received === $line['qty_received'] && $doa === (int) $line['qty_doa'] ) {
			return false;
		}
		return (bool) $store->set_line_counts( (int) $line['id'], $received, $doa );
	}

	/**
	 * A line by its id (through one of its groups and its order).
	 *
	 * @return array|null
	 */
	private static function line_by_id( $store, $line_id, $today, array $settings ) {
		foreach ( (array) $store->stays_for_line( (int) $line_id, $today, $settings ) as $stay ) {
			$order_id = (int) ( $stay['batch_order_id'] ?? 0 );
			$order    = $order_id > 0 ? $store->order( $order_id ) : null;
			foreach ( $order ? (array) $order['lines'] : array() as $line ) {
				if ( (int) $line['id'] === (int) $line_id ) {
					return $line;
				}
			}
			break;
		}
		return null;
	}

	/**
	 * After a bag or a "did not come": the order's lines by state; with
	 * none waiting, an order still draft / ordered turns received (never
	 * back) and the bags' groups take the landed cost of the order as it
	 * now stands.
	 *
	 * @return array{counts: array, lines: array, in: array, done: string, short: int}
	 */
	private static function finish_order( $store, $order_id, $today, array $settings ) {
		$order   = $store->order( (int) $order_id );
		$own     = array();
		$by_id   = array();
		foreach ( (array) $order['lines'] as $line ) {
			$by_id[ (int) $line['id'] ] = $line;
			if ( ! empty( $line['stay_id'] ) ) {
				$own[] = (int) $line['stay_id'];
			}
		}
		$figures = Orders::figures_for( $store, $own );
		$states  = array();
		$in      = array();
		$doa     = 0;
		$short   = 0;
		foreach ( (array) $order['lines'] as $line ) {
			$arrived                       = self::arrived_of( $line, $figures );
			$states[ (int) $line['id'] ]   = Unpack::line_state( $line, $arrived );
			$in[ (int) $line['id'] ]       = $arrived;
			$doa                          += ! empty( $line['stay_id'] ) ? (int) ( $figures[ (int) $line['stay_id'] ]['doa'] ?? 0 ) : 0;
			$short                        += 'in' === $states[ (int) $line['id'] ] && $arrived < Unpack::expected( $line ) ? 1 : 0; // In but short: still to unpack on the phone.
		}
		$counts = Unpack::counts( $states );
		$done   = '';
		if ( 0 === $counts['waiting'] ) {
			// Every line is in or did not come: the order page's "Start QT late" did its work, as the
			// desk's check-in forgets it once it made the groups (0.46.38.1).
			Qt_Start::forget_pending( (int) $order_id );
			Early_Qt_Order::settle( $store, (int) $order_id, $today, $settings, true ); // A QT that was stopped before the count: no page reads its record any more (0.46.42).
		}
		if ( 0 === $counts['waiting'] && in_array( (string) $order['status'], array( 'draft', 'ordered' ), true ) ) {
			$fields = array( 'status' => 'received' );
			if ( ! Replay::is_date( $order['received_date'] ?? null ) ) {
				$fields['received_date'] = Tie::checkin_day( null, $today )['ymd'];
			}
			$store->update_order_fields( (int) $order_id, $fields );
			$order  = array_merge( $order, $fields );
			$landed = self::refresh_landed( $store, (int) $order_id, $today, $settings );
			$done   = Unpack::done_text( $order, $counts, $doa, $short );
			if ( $landed > 0 ) {
				/* translators: %d: lines */
				$done .= ' ' . sprintf( _n( 'Landed cost per fish worked out again for %d line.', 'Landed cost per fish worked out again for %d lines.', $landed, 'fishotel-misc-plugin' ), $landed );
			}
		}
		return array(
			'counts' => $counts,
			'lines'  => $by_id,
			'in'     => $in,
			'done'   => $done,
			'short'  => $short,
		);
	}

	/**
	 * Once the order is received: every group of every line that has a
	 * bag takes the landed cost per fish of the order as it now stands
	 * (Orders::resolve(), as the desk's check-in costs it) — only where its
	 * cost still equals what the line's first bag wrote (a cost typed on
	 * the Fish groups tab meanwhile is kept).
	 *
	 * @param object $store    Store.
	 * @param int    $order_id The order.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return int The lines whose groups changed.
	 */
	public static function refresh_landed( $store, $order_id, $today, array $settings ) {
		$order = $store->order( (int) $order_id );
		if ( ! $order ) {
			return 0;
		}
		$own = array();
		foreach ( (array) $order['lines'] as $line ) {
			if ( ! empty( $line['stay_id'] ) ) {
				$own[] = (int) $line['stay_id'];
			}
		}
		$resolved = Orders::resolve( $order, Orders::figures_for( $store, $own ), Costing::DEFAULT_PER_BOX );
		$changed  = 0;
		foreach ( $resolved['lines'] as $line ) {
			if ( empty( $line['stay_id'] ) ) {
				continue;
			}
			$events = (array) $store->events( (int) $line['stay_id'] );
			if ( ! Unpack::has_bag_arrival( $events ) ) {
				continue; // Checked in at the desk: its cost is the desk's.
			}
			$wrote = Unpack::bag_cost( $events );
			$now   = isset( $line['landed_per_fish'] ) && null !== $line['landed_per_fish'] ? Costing::cents( $line['landed_per_fish'] ) : null;
			$any   = false;
			foreach ( (array) $store->stays_for_line( (int) $line['id'], $today, $settings ) as $stay ) {
				$has  = isset( $stay['landed_cost'] ) && null !== $stay['landed_cost'] ? round( (float) $stay['landed_cost'], 2 ) : null;
				$same = ( null === $has && null === $wrote ) || ( null !== $has && null !== $wrote && abs( $has - $wrote ) < 0.005 );
				if ( ! $same || $has === $now || ( null !== $has && null !== $now && abs( $has - $now ) < 0.005 ) ) {
					continue;
				}
				$store->update_stay_fields( (int) $stay['id'], array( 'landed_cost' => $now ) );
				$any = true;
			}
			$changed += $any ? 1 : 0;
		}
		return $changed;
	}

	/* ============================================================== */
	/*  Any screen's Undo puts the counts right                        */
	/* ============================================================== */

	/**
	 * fishotel_cleanroom_event_recorded: an arrival noted "bag:" or "undo
	 * of #", or a loss noted "doa" or "undo of #", on a line's own group
	 * that has a bag → the line's counts again (sync_line()). Any other
	 * event returns at once, without a query. So the phone's Undo, the
	 * History tab's Undo and any later Undo put the order's received and
	 * DOA right with no code of their own.
	 *
	 * @param int   $stay_id  The group.
	 * @param int   $event_id The event (unused).
	 * @param array $data     The event as written (type, note).
	 * @param array $state    The replayed state (unused).
	 */
	public static function on_event_recorded( $stay_id = 0, $event_id = 0, $data = array(), $state = array() ) {
		unset( $event_id, $state );
		if ( ! self::wants( is_array( $data ) ? $data : array() ) || ! Store::tables_exist() ) {
			return;
		}
		try {
			self::after_event( new Store(), (int) $stay_id, Clean_Room::today(), Settings::get() );
		} catch ( \Throwable $e ) {
			unset( $e ); // Never a broken write for the screen that made it.
		}
	}

	/**
	 * Whether an event can change a bagged line's counts (pure: no query).
	 *
	 * @param array $data type, note.
	 * @return bool
	 */
	public static function wants( array $data ) {
		$type = (string) ( $data['type'] ?? '' );
		$note = (string) ( $data['note'] ?? '' );
		if ( 'arrival' === $type ) {
			return 0 === strpos( $note, Unpack::BAG_NOTE ) || 0 === strpos( $note, Replay::NOTE_UNDO );
		}
		if ( 'loss' === $type ) {
			return Orders::DOA_NOTE === $note || 0 === strpos( $note, Replay::NOTE_UNDO );
		}
		return false;
	}

	/**
	 * The listener's work on a store: the group's line, when this is its
	 * own group, worked out again (sync_line() checks for a bag).
	 *
	 * @param object $store    Store.
	 * @param int    $stay_id  The group.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return bool
	 */
	public static function after_event( $store, $stay_id, $today, array $settings ) {
		$stay = $store->stay( (int) $stay_id, $today, $settings );
		$line = $stay ? (int) ( $stay['order_line_id'] ?? 0 ) : 0;
		if ( $line <= 0 ) {
			return false;
		}
		$row = self::line_by_id( $store, $line, $today, $settings );
		if ( ! $row || (int) ( $row['stay_id'] ?? 0 ) !== (int) $stay_id ) {
			return false; // A split-off sister: its line's own group says the line's counts.
		}
		return self::sync_line( $store, $line, $today, $settings );
	}

	/* ============================================================== */
	/*  The desk's card                                                */
	/* ============================================================== */

	/**
	 * The order page's "Unpack on the phone" card: the phone's address
	 * and, once a bag is in, the progress line.
	 *
	 * @param object $store    Store.
	 * @param array  $order    The order with its lines.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{show: bool, url: string, progress: string, counts: array}
	 */
	public static function card( $store, array $order, $today, array $settings ) {
		unset( $settings );
		$own = array();
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			if ( ! empty( $line['stay_id'] ) ) {
				$own[] = (int) $line['stay_id'];
			}
		}
		$figures = Orders::figures_for( $store, $own );
		$states  = array();
		foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
			$states[ (int) $line['id'] ] = Unpack::line_state( $line, self::arrived_of( $line, $figures ) );
		}
		$counts = Unpack::counts( $states );
		$bagged = $own && method_exists( $store, 'bagged_line_ids' ) ? (array) $store->bagged_line_ids( (int) $order['id'] ) : array();
		$show   = (int) ( $order['id'] ?? 0 ) > 0 && Unpack::open_status( $order ) && $counts['waiting'] > 0 && Unpack::day_ok( $order['received_date'] ?? null, $today )
			&& ! Early_Qt::running( $store, (int) ( $order['id'] ?? 0 ) ); // Its QT runs already (0.46.42): counted here, at the desk.
		return array(
			'show'     => $show,
			'url'      => Clean_Room::unpack_url( (int) ( $order['id'] ?? 0 ) ),
			'progress' => $bagged ? Unpack::progress_text( $counts ) : '',
			'counts'   => $counts,
		);
	}
}
