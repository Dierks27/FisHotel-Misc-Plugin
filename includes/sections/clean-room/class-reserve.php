<?php
/**
 * Clean Room reserved fish — PURE: a fish a customer bought is RESERVED
 * in its tank when the order comes in, listed to PULL on its ship day,
 * and taken out of the tank by itself once the order has SHIPPED ("so
 * when we sell a fish we know what tank it's coming out of, and it will
 * automatically get pulled from the clean tanks").
 *
 *   reserved  each fish line of an open order (processing, on hold, a
 *             combined box) is given its tank group(s) ONCE and the
 *             choice is kept on the order item (_fh_stay = {stay: fish});
 *             a line of 3 may be spread over two tanks. Which group: the
 *             Invoices section's link, then the group the same customer
 *             was offered by a request, then the same product AND size,
 *             then the same name AND size — in clean water, with fish no
 *             other order holds ("free"), the group that ships first
 *             (for sale longest) first. A fish matched only by product or
 *             by name, with a size either side leaves open, is never
 *             reserved by itself: "tank not known", and asked again on the
 *             next read until the order leaves (logging the fish later
 *             fixes it). A reservation once made never moves by itself.
 *             Reserved is NOT an event: the tank's count is unchanged, the
 *             number reserved is worked out from the open orders.
 *   pull      the lines going out today (the feeding rule's orders),
 *             building → tank → fish → order, a line already shipped
 *             ticked, a line with no tank "Tank not known".
 *   shipped   once a line has left (its shipment, the order shipped or
 *             completed, a local pickup or "in another order's box") ONE
 *             `sold` event per tank group, noted "order:N item:M", takes
 *             its fish out — written as the DIFFERENCE between what is
 *             wanted and what that note already took out, so it can run
 *             any number of times (a negative difference puts them back:
 *             tracking removed, the order moved back). Never more than
 *             the group has alive: that line is "not found" instead.
 *
 * Only an order seen OPEN after the switch-on can ever be taken out by
 * itself (a line carries _fh_stay_seen): switching this on never takes a
 * fish out for an order that had already left.
 *
 * No WordPress beyond the translation helpers: orders, lines, stays and
 * events are plain arrays (Reserve_Shop is the edge).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Reserve
 */
class Reserve {

	/**
	 * The settings key of the one tick (Settings → Numbers), on by default.
	 *
	 * @var string
	 */
	const SETTING = 'reserve_sold_fish';

	/**
	 * The option holding the moment the feature first ran (UNIX time) —
	 * kept when it is switched off and on again.
	 *
	 * @var string
	 */
	const SINCE_OPTION = 'fishotel_cleanroom_reserve_since';

	/**
	 * Order item meta. A fish of an invoice kept as one line ("i:<item>:<n>")
	 * has its own keys with "_<n>" added.
	 */
	const META        = '_fh_stay';        // The reservation: {stay id: fish}.
	const META_SEEN   = '_fh_stay_seen';   // When the line was first seen open (UNIX time) — the gate.
	const META_WAS    = '_fh_stay_was';    // Groups it was reserved in before a correction (their events are put back).
	const META_IGNORE = '_fh_stay_ignore'; // "Ignore" on the not-found list.

	/**
	 * The note of a shipped event: "order:<order id> item:<item id>[:<n>]".
	 *
	 * @var string
	 */
	const NOTE_ORDER = 'order:';

	/**
	 * The source of the events written here.
	 *
	 * @var string
	 */
	const SOURCE = 'order';

	/**
	 * Order statuses (without "wc-"): open (reserved, not gone), and gone.
	 */
	const OPEN_STATUSES = array( 'processing', 'on-hold', 'fulfillment' );
	const LEFT_STATUSES = array( 'shipped', 'completed' );

	/**
	 * ShipTracker's "how it went out without a label of its own"
	 * (_fst_ship_mode): a local pickup, or in another order's box.
	 *
	 * @var string[]
	 */
	const LEFT_MODES = array( 'local', 'with_order' );

	/* ============================================================== */
	/*  Keys, notes and the stored reservation                         */
	/* ============================================================== */

	/**
	 * The meta key of a line: the base for "i:<item>", base + "_<n>" for
	 * "i:<item>:<n>" — null for a line that is no order item of its own.
	 *
	 * @param string $base A META_ constant.
	 * @param string $ref  The line's ref (Lost Fish Orders::lines()).
	 * @return string|null
	 */
	public static function key( $base, $ref ) {
		if ( ! preg_match( '/^i:(\d+)(?::(\d+))?$/', (string) $ref, $m ) || (int) $m[1] <= 0 ) {
			return null;
		}
		return (string) $base . ( isset( $m[2] ) && '' !== $m[2] ? '_' . (int) $m[2] : '' );
	}

	/**
	 * The order item a ref names (0 = none).
	 *
	 * @param string $ref Ref.
	 * @return int
	 */
	public static function item_of( $ref ) {
		return preg_match( '/^i:(\d+)(?::\d+)?$/', (string) $ref, $m ) ? (int) $m[1] : 0;
	}

	/**
	 * Whether a meta key is one of this feature's (what drops the caches).
	 *
	 * @param mixed $key Meta key.
	 * @return bool
	 */
	public static function is_meta_key( $key ) {
		return is_string( $key ) && 0 === strpos( $key, self::META );
	}

	/**
	 * The note of a line's shipped events.
	 *
	 * @param int    $order_id Order id.
	 * @param string $ref      The line's ref.
	 * @return string '' for a line that is no order item.
	 */
	public static function note( $order_id, $ref ) {
		if ( (int) $order_id <= 0 || ! preg_match( '/^i:(\d+)(?::(\d+))?$/', (string) $ref, $m ) ) {
			return '';
		}
		return self::NOTE_ORDER . (int) $order_id . ' item:' . (int) $m[1] . ( isset( $m[2] ) && '' !== $m[2] ? ':' . (int) $m[2] : '' );
	}

	/**
	 * What a shipped event's note names.
	 *
	 * @param mixed $note Note.
	 * @return array{order_id: int, ref: string}|null
	 */
	public static function parse_note( $note ) {
		if ( ! is_string( $note ) || ! preg_match( '/^order:(\d+) item:(\d+)(?::(\d+))?$/', $note, $m ) ) {
			return null;
		}
		return array(
			'order_id' => (int) $m[1],
			'ref'      => 'i:' . (int) $m[2] . ( isset( $m[3] ) && '' !== $m[3] ? ':' . (int) $m[3] : '' ),
		);
	}

	/**
	 * A stored reservation: stay id => fish, every one above zero, in the
	 * order it was made.
	 *
	 * @param mixed $raw Array or JSON.
	 * @return array<int, int>
	 */
	public static function held( $raw ) {
		if ( is_string( $raw ) && '' !== trim( $raw ) ) {
			$raw = json_decode( $raw, true );
		}
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $stay => $qty ) {
			if ( is_numeric( $stay ) && (int) $stay > 0 && is_numeric( $qty ) && (int) $qty > 0 ) {
				$out[ (int) $stay ] = ( $out[ (int) $stay ] ?? 0 ) + (int) $qty;
			}
		}
		return $out;
	}

	/**
	 * A reservation as it is stored.
	 *
	 * @param array<int, int> $held Held.
	 * @return string JSON object.
	 */
	public static function encode( array $held ) {
		$out = array();
		foreach ( self::held( $held ) as $stay => $qty ) {
			$out[ (string) $stay ] = $qty;
		}
		return (string) json_encode( (object) $out );
	}

	/**
	 * How many fish a reservation holds.
	 *
	 * @param array<int, int> $held Held.
	 * @return int
	 */
	public static function total( array $held ) {
		return (int) array_sum( self::held( $held ) );
	}

	/**
	 * A reservation cut to what the line still asks (a refund takes fish
	 * off the end).
	 *
	 * @param array<int, int> $held Held.
	 * @param int             $qty  The line's fish now.
	 * @return array<int, int>
	 */
	public static function trim( array $held, $qty ) {
		$left = max( 0, (int) $qty );
		$out  = array();
		foreach ( self::held( $held ) as $stay => $n ) {
			if ( $left <= 0 ) {
				break;
			}
			$out[ $stay ] = min( $n, $left );
			$left        -= $out[ $stay ];
		}
		return $out;
	}

	/* ============================================================== */
	/*  Which group, how many                                          */
	/* ============================================================== */

	/**
	 * The group that ships first comes first: for sale before not, the
	 * earliest sale date (none last), the earliest check-in (unknown
	 * last) — the order the product page's "next" uses — then the oldest
	 * group.
	 *
	 * @param array $a Hydrated stay.
	 * @param array $b Hydrated stay.
	 * @return int
	 */
	public static function ships_first( array $a, array $b ) {
		$by = Store::ships_first( $a, $b );
		return 0 !== $by ? $by : ( (int) ( $a['id'] ?? 0 ) <=> (int) ( $b['id'] ?? 0 ) );
	}

	/**
	 * The fish of a group no other order holds.
	 *
	 * @param array $stay   Stay (id, qty_live).
	 * @param array $counts counts(): stay id => { qty }.
	 * @return int
	 */
	public static function free( array $stay, array $counts ) {
		return max( 0, (int) ( $stay['qty_live'] ?? 0 ) - (int) ( $counts[ (int) ( $stay['id'] ?? 0 ) ]['qty'] ?? 0 ) );
	}

	/**
	 * The groups a line may be reserved in, strongest rung first:
	 *
	 *   invoice  the Invoices section's link — the group it names, in any
	 *            water (a fish bought on an invoice while in quarantine
	 *            moves with its group);
	 *   request  a group the same customer was offered by a request
	 *            (line.offered: stay ids), in clean water, of the line's
	 *            own fish and size (Sold_Line::exact());
	 *   product  / name — the ladder (Sold_Line::stays()) over the clean
	 *            groups, kept only where it is sure of the size
	 *            (Sold_Line::exact()); otherwise 'coarse' with no group:
	 *            a guess never takes a fish by itself.
	 *
	 * @param array   $line  A fish line (Feeding::fish_lines(), plus offered).
	 * @param array[] $clean The open groups in clean water.
	 * @param array[] $all   Every open group (the invoice rung's).
	 * @return array{rung: string, stays: array[]} rung '' (nothing fits) or 'coarse' (only a guess) have no stays.
	 */
	public static function candidates( array $line, array $clean, array $all = array() ) {
		$alive = static function ( array $stays ) {
			return array_values(
				array_filter(
					$stays,
					static function ( $stay ) {
						return is_array( $stay ) && (int) ( $stay['qty_live'] ?? 0 ) > 0;
					}
				)
			);
		};
		$clean = $alive( $clean );
		$all   = $alive( $all ? $all : $clean );

		$link = isset( $line['link'] ) && is_array( $line['link'] ) ? (int) ( $line['link']['stay_id'] ?? 0 ) : 0;
		if ( $link > 0 ) {
			foreach ( $all as $stay ) {
				if ( (int) $stay['id'] === $link ) {
					return array(
						'rung'  => Sold_Line::RUNG_INVOICE,
						'stays' => array( $stay ),
					);
				}
			}
		}

		$offered = array_map( 'intval', isset( $line['offered'] ) && is_array( $line['offered'] ) ? $line['offered'] : array() );
		if ( $offered ) {
			$mine = array();
			$ask  = array_merge( $line, array( 'held' => array(), 'link' => array() ) );
			foreach ( $clean as $stay ) {
				// The group offered, and only when it is that fish in that size: a Medium once offered never
				// answers for a Large bought now (a request is matched on its product, not its size).
				if ( in_array( (int) $stay['id'], $offered, true ) && Sold_Line::exact( $ask, $stay ) ) {
					$mine[] = $stay;
				}
			}
			if ( $mine ) {
				return array(
					'rung'  => 'request',
					'stays' => $mine,
				);
			}
		}

		// The ladder without the two rungs answered above (the held one is the reservation itself).
		$ask = array_merge( $line, array( 'held' => array() ) );
		if ( isset( $ask['link'] ) && is_array( $ask['link'] ) ) {
			$ask['link']['stay_id'] = 0;
		}
		$found = Sold_Line::stays( $ask, $clean );
		if ( '' === $found['rung'] ) {
			return array(
				'rung'  => '',
				'stays' => array(),
			);
		}
		$sure = array();
		foreach ( $found['stays'] as $stay ) {
			if ( Sold_Line::exact( $ask, $stay ) ) {
				$sure[] = $stay;
			}
		}
		return array(
			'rung'  => $sure ? $found['rung'] : 'coarse',
			'stays' => $sure,
		);
	}

	/**
	 * How many fish of a line go to which group: the group that ships
	 * first first, never more than a group has free — and never a fish
	 * promised on an unpaid invoice ($promised: what promised_left() says
	 * is still promised and not held by that invoice's own order).
	 *
	 * @param int     $missing    Fish still to place.
	 * @param array[] $candidates candidates()['stays'].
	 * @param array   $counts     counts() so far.
	 * @param array   $promised   Stay id => fish promised on unpaid invoices (not free here).
	 * @return array<int, int> Stay id => fish.
	 */
	public static function assign( $missing, array $candidates, array $counts, array $promised = array() ) {
		usort( $candidates, array( self::class, 'ships_first' ) );
		$left = max( 0, (int) $missing );
		$out  = array();
		foreach ( $candidates as $stay ) {
			if ( $left <= 0 ) {
				break;
			}
			$take = min( $left, self::free( $stay, $counts ) - max( 0, (int) ( $promised[ (int) ( $stay['id'] ?? 0 ) ] ?? 0 ) ) );
			if ( $take > 0 ) {
				$out[ (int) $stay['id'] ] = $take;
				$left                    -= $take;
			}
		}
		return $out;
	}

	/**
	 * The fish of each group promised on a customer's unpaid invoice — the
	 * Invoices section's published, unpaid invoices
	 * (Reserve_Shop::invoice_holds() rows: stay_id, qty, …), added up per
	 * group. A paid shop order never takes them (plan()): the invoice was
	 * made for that customer first. Only the invoice's own order takes
	 * them (the Invoices link).
	 *
	 * @param array $rows Reserve_Shop::invoice_holds().
	 * @return array<int, int> Stay id => fish.
	 */
	public static function promised( array $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (int) ( $row['stay_id'] ?? 0 ) <= 0 || (int) ( $row['qty'] ?? 0 ) <= 0 ) {
				continue;
			}
			$out[ (int) $row['stay_id'] ] = ( $out[ (int) $row['stay_id'] ] ?? 0 ) + (int) $row['qty'];
		}
		return $out;
	}

	/**
	 * What is still promised on unpaid invoices once the fish their own
	 * orders hold already are taken off (an invoice's order not paid yet —
	 * On hold — holds them by the Invoices link: counted once, as
	 * with_invoice_holds() counts them).
	 *
	 * @param array $promised promised().
	 * @param array $covered  Stay id => fish held by the lines of unpaid orders linked to that group.
	 * @return array<int, int>
	 */
	public static function promised_left( array $promised, array $covered ) {
		$out = array();
		foreach ( $promised as $stay => $qty ) {
			$left = (int) $qty - max( 0, (int) ( $covered[ $stay ] ?? 0 ) );
			if ( $left > 0 ) {
				$out[ (int) $stay ] = $left;
			}
		}
		return $out;
	}

	/**
	 * The group a line's Invoices link names (0 = none).
	 *
	 * @param array $line A fish line.
	 * @return int
	 */
	private static function link_of( array $line ) {
		return isset( $line['link'] ) && is_array( $line['link'] ) ? (int) ( $line['link']['stay_id'] ?? 0 ) : 0;
	}

	/**
	 * Add a line's held fish to the counts.
	 *
	 * @param array           $counts Counts (by reference).
	 * @param array<int, int> $held   Held (trimmed).
	 * @param string          $number The order's number.
	 */
	private static function count_in( array &$counts, array $held, $number ) {
		foreach ( $held as $stay => $qty ) {
			if ( ! isset( $counts[ $stay ] ) ) {
				$counts[ $stay ] = array(
					'qty'    => 0,
					'orders' => array(),
				);
			}
			$counts[ $stay ]['qty'] += (int) $qty;
			if ( '' !== (string) $number && ! in_array( (string) $number, $counts[ $stay ]['orders'], true ) ) {
				$counts[ $stay ]['orders'][] = (string) $number;
			}
		}
	}

	/**
	 * Every open order's reservation, and the lines still to place.
	 *
	 * Each line already reserved counts as it is (cut to its fish now);
	 * then each line short of fish — the oldest order first — is given
	 * groups out of what is still free. Nothing already held moves.
	 *
	 * The top rung (before the Invoices link): fish held BY HAND for this
	 * order's own customer (their account), of the line's fish in its size
	 * (Holds::for_line()). Every PAID order takes them first — the hold
	 * gives them to the order (takes), and a hold taken whole leaves the
	 * holds returned (it closes) — and only then does an order not paid yet
	 * wait for what is still held: it is given no other fish for them and
	 * they stay held (so an older unpaid order never keeps a newer paid one
	 * of the same customer from its fish). Never another customer's: a hold
	 * with a typed name is never taken here.
	 *
	 * Fish promised on another customer's unpaid invoice ($promised) are not
	 * free for any rung but the invoice's own (its order's Invoices link): a
	 * paid shop order never takes them, whatever size the fish comes in.
	 * Once the invoice's own order holds them they are no longer counted as
	 * promised (promised_left()).
	 *
	 * @param array[] $orders Open orders, oldest first: id, number, paid, customer (user_id, email), lines
	 *                        (Feeding::fish_lines() rows with item_id, ref, held, offered; a line already gone
	 *                        is not passed).
	 * @param array[] $clean  The open groups in clean water.
	 * @param array[] $all    Every open group.
	 * @param array   $counts What other orders (not passed) and the holds by hand already hold: stay id => { qty,
	 *                        orders, hand, holds }.
	 * @param array   $holds  Holds::effective() — what each hold by hand holds now (counted in $counts).
	 * @param array   $promised Stay id => fish on unpaid invoices (promised()), less what orders NOT passed here
	 *                          already hold for their invoice (Reserve_Shop takes those off).
	 * @return array{counts: array, adds: array<int, array<string, array<int, int>>>, unknown: array<int, array<string, int>>,
	 *               takes: array<int, array[]>, holds: array}
	 *         adds: order id => ref => the groups to add; unknown: order id => ref => fish no group was found for;
	 *         takes: hold id => [ { order_id, number, ref, qty } ] given to orders; holds: $holds after them.
	 */
	public static function plan( array $orders, array $clean, array $all = array(), array $counts = array(), array $holds = array(), array $promised = array() ) {
		$counts = self::counted( $orders, $counts );

		// What the unpaid orders passed here already hold for their own invoice (the Invoices link).
		$covered = array();
		foreach ( $orders as $order ) {
			if ( ! empty( $order['paid'] ) ) {
				continue;
			}
			foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
				$link = self::link_of( (array) $line );
				$held = self::trim( (array) ( $line['held'] ?? array() ), (int) ( $line['qty'] ?? 0 ) );
				if ( $link > 0 && isset( $held[ $link ] ) ) {
					$covered[ $link ] = ( $covered[ $link ] ?? 0 ) + (int) $held[ $link ];
				}
			}
		}

		// The groups by id, for the holds by hand (an account's hold is taken by its own order first).
		$by_id = array();
		foreach ( $all ? $all : $clean as $stay ) {
			if ( is_array( $stay ) ) {
				$by_id[ (int) ( $stay['id'] ?? 0 ) ] = $stay;
			}
		}
		$waiting = array(); // Hold id => fish an unpaid order of its customer waits for (this pass only).

		$adds    = array();
		$unknown = array();
		$takes   = array();
		$early   = array(); // Order id => ref => the fish of a hold its paid order took (rung 0, first pass).

		// 0. Held by hand for this very customer (their account), of this fish in this size. FIRST every PAID
		// order takes its customer's held fish (the oldest order first) — so a paid order is never left without
		// them while an older unpaid order of the same customer waits — THEN an order not paid yet waits for
		// what is still held (it is given no other fish for them, and they stay held).
		if ( $holds ) {
			foreach ( $orders as $order ) {
				if ( empty( $order['paid'] ) || empty( $order['customer'] ) || ! is_array( $order['customer'] ) ) {
					continue;
				}
				$id     = (int) ( $order['id'] ?? 0 );
				$number = (string) ( $order['number'] ?? '' );
				foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
					$ref     = (string) ( $line['ref'] ?? '' );
					$missing = (int) ( $line['qty'] ?? 0 ) - self::total( self::trim( (array) ( $line['held'] ?? array() ), (int) ( $line['qty'] ?? 0 ) ) );
					if ( $missing <= 0 || null === self::key( self::META, $ref ) ) {
						continue;
					}
					foreach ( Holds::for_line( $line, $order['customer'], $holds, $by_id ) as $hold ) {
						$hid = (int) $hold['id'];
						$n   = min( $missing, max( 0, (int) $holds[ $hid ]['qty'] ) );
						if ( $n <= 0 ) {
							continue;
						}
						$missing                  -= $n;
						$stay                      = (int) $hold['stay_id'];
						$early[ $id ][ $ref ][ $stay ] = ( $early[ $id ][ $ref ][ $stay ] ?? 0 ) + $n;
						$holds[ $hid ]['qty']     -= $n;
						$holds[ $hid ]['asked']    = max( 0, (int) ( $holds[ $hid ]['asked'] ?? $holds[ $hid ]['qty'] + $n ) - $n ); // What is still set aside.
						$takes[ $hid ][]           = array(
							'order_id' => $id,
							'number'   => $number,
							'ref'      => $ref,
							'qty'      => $n,
						);
						$counts = Holds::move_in_counts( $counts, $stay, $hid, $n, $number );
						if ( (int) $holds[ $hid ]['qty'] <= 0 ) {
							unset( $holds[ $hid ] ); // Taken whole: it is closed ("taken by order #1240"), no longer held.
						}
					}
				}
			}
		}

		foreach ( $orders as $order ) {
			$id     = (int) ( $order['id'] ?? 0 );
			$number = (string) ( $order['number'] ?? '' );
			foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
				$ref     = (string) ( $line['ref'] ?? '' );
				$missing = (int) ( $line['qty'] ?? 0 ) - self::total( self::trim( (array) ( $line['held'] ?? array() ), (int) ( $line['qty'] ?? 0 ) ) );
				if ( $missing <= 0 || null === self::key( self::META, $ref ) ) {
					continue;
				}

				$add      = (array) ( $early[ $id ][ $ref ] ?? array() );
				$missing -= self::total( $add );
				if ( $missing > 0 && empty( $order['paid'] ) && $holds && ! empty( $order['customer'] ) && is_array( $order['customer'] ) ) {
					// Not paid yet: it waits for what is still held for its customer (no other fish for them).
					foreach ( Holds::for_line( $line, $order['customer'], $holds, $by_id ) as $hold ) {
						$hid  = (int) $hold['id'];
						$left = (int) $holds[ $hid ]['qty'] - (int) ( $waiting[ $hid ] ?? 0 );
						$n    = min( $missing, max( 0, $left ) );
						if ( $n > 0 ) {
							$missing        -= $n;
							$waiting[ $hid ] = (int) ( $waiting[ $hid ] ?? 0 ) + $n;
						}
					}
				}

				$found = $missing > 0 ? self::candidates( $line, $clean, $all ) : array( 'stays' => array() );
				// Only the invoice's own line (its link) may take the fish its invoice promised.
				$mine  = Sold_Line::RUNG_INVOICE === ( $found['rung'] ?? '' );
				$more  = self::assign( $missing, $found['stays'], $counts, $mine ? array() : self::promised_left( $promised, $covered ) );
				if ( $more ) {
					self::count_in( $counts, $more, $number );
				}
				$link = self::link_of( (array) $line );
				if ( $link > 0 && empty( $order['paid'] ) && isset( $more[ $link ] ) ) {
					$covered[ $link ] = ( $covered[ $link ] ?? 0 ) + (int) $more[ $link ];
				}
				$add = self::merge( $add, $more );
				if ( $add ) {
					$adds[ $id ][ $ref ] = $add;
				}
				if ( $missing - self::total( $more ) > 0 && empty( $line['loose'] ) ) {
					$unknown[ $id ][ $ref ] = $missing - self::total( $more );
				}
			}
		}

		return array(
			'counts'  => $counts,
			'adds'    => $adds,
			'unknown' => $unknown,
			'takes'   => $takes,
			'holds'   => $holds,
		);
	}

	/**
	 * The counts with every line's reservation added (cut to its fish now).
	 *
	 * @param array[] $orders Orders: number, lines (held, qty).
	 * @param array   $counts What is held already.
	 * @return array
	 */
	public static function counted( array $orders, array $counts = array() ) {
		foreach ( $orders as $order ) {
			foreach ( (array) ( $order['lines'] ?? array() ) as $line ) {
				self::count_in( $counts, self::trim( (array) ( $line['held'] ?? array() ), (int) ( $line['qty'] ?? 0 ) ), (string) ( $order['number'] ?? '' ) );
			}
		}
		return $counts;
	}

	/**
	 * A reservation with fish added (the groups already there keep their
	 * place).
	 *
	 * @param array<int, int> $held Held.
	 * @param array<int, int> $add  Added.
	 * @return array<int, int>
	 */
	public static function merge( array $held, array $add ) {
		$out = self::held( $held );
		foreach ( self::held( $add ) as $stay => $qty ) {
			$out[ $stay ] = ( $out[ $stay ] ?? 0 ) + $qty;
		}
		return $out;
	}

	/**
	 * The other clean groups a line's fish may have come out of — what
	 * "Pulled from a different tank" and "It was tank…" offer: every group
	 * of that fish the ladder knows in clean water (a size nobody wrote
	 * down too: the owner decides), with fish alive or its last fish gone
	 * today, minus the ones it is held in now.
	 *
	 * @param array   $line    A line (name, names, product_id, variation_id, size_slug, size_label).
	 * @param array[] $clean   The clean groups (a closed one may carry left_today).
	 * @param int[]   $exclude Stay ids not to offer.
	 * @return array[] The groups, the one that ships first first.
	 */
	public static function alternatives( array $line, array $clean, array $exclude = array() ) {
		$ask = array_merge( $line, array( 'held' => array(), 'link' => array() ) );
		$out = array();
		foreach ( Sold_Line::stays( $ask, $clean )['stays'] as $stay ) {
			if ( ! in_array( (int) $stay['id'], array_map( 'intval', $exclude ), true ) ) {
				$out[] = $stay;
			}
		}
		usort( $out, array( self::class, 'ships_first' ) );
		return $out;
	}

	/* ============================================================== */
	/*  Shipped                                                        */
	/* ============================================================== */

	/**
	 * Whether a line has left the building.
	 *
	 * @param array $signals status (without "wc-"), mode (_fst_ship_mode), whole (a ShipTracker shipment
	 *                       with no item list), items (item id => true: the items a shipment names), box (the
	 *                       same for the combined box the order is in, or null).
	 * @param int   $item_id The line's order item.
	 * @return bool
	 */
	public static function left( array $signals, $item_id ) {
		if ( in_array( Feeding::status( $signals['status'] ?? '' ), self::LEFT_STATUSES, true ) ) {
			return true;
		}
		if ( in_array( (string) ( $signals['mode'] ?? '' ), self::LEFT_MODES, true ) || ! empty( $signals['whole'] ) ) {
			return true;
		}
		if ( (int) $item_id > 0 && ! empty( $signals['items'][ (int) $item_id ] ) ) {
			return true;
		}
		$box = isset( $signals['box'] ) && is_array( $signals['box'] ) ? $signals['box'] : null;
		return null !== $box && self::left( array_merge( $box, array( 'items' => array(), 'box' => null ) ), 0 );
	}

	/**
	 * What one line's events have taken out of each group so far.
	 *
	 * @param array[] $events The sold events of the groups concerned (id, stay_id, type, qty, note).
	 * @param string  $note   The line's note (note()).
	 * @return array{net: array<int, int>, undone: array<int, bool>}
	 *         net: stay id => fish taken out (a hand undo of one of them counted too); undone: the groups
	 *         where somebody undid one of them by hand — left alone from then on.
	 */
	public static function written( array $events, $note ) {
		$net    = array();
		$undone = array();
		$mine   = array();
		foreach ( $events as $event ) {
			if ( 'sold' === (string) ( $event['type'] ?? '' ) && (string) $note === (string) ( $event['note'] ?? '' ) && '' !== (string) $note ) {
				$stay          = (int) $event['stay_id'];
				$mine[ (int) $event['id'] ] = $stay;
				$net[ $stay ]  = ( $net[ $stay ] ?? 0 ) + (int) ( $event['qty'] ?? 0 );
			}
		}
		foreach ( $events as $event ) {
			$text = (string) ( $event['note'] ?? '' );
			if ( 0 !== strpos( $text, Replay::NOTE_UNDO ) ) {
				continue;
			}
			$id = (int) substr( $text, strlen( Replay::NOTE_UNDO ) );
			if ( isset( $mine[ $id ] ) ) {
				$stay            = $mine[ $id ];
				$net[ $stay ]    = ( $net[ $stay ] ?? 0 ) + (int) ( $event['qty'] ?? 0 );
				$undone[ $stay ] = true;
			}
		}
		return array(
			'net'    => $net,
			'undone' => $undone,
		);
	}

	/**
	 * How many fish each group should have given to a line by now.
	 *
	 *   gone       what it holds (cut to its fish now) — but never less
	 *              than was already taken out: a refund after the box left
	 *              (a fish dead on arrival) changes nothing in the tanks;
	 *              a group no longer held (the owner picked another tank)
	 *              gives its fish back;
	 *   open       nothing: it has not left (any more) — tracking removed,
	 *              the order moved back;
	 *   otherwise  as it is (cancelled, refunded, failed after it left).
	 *
	 * @param bool            $gone    left().
	 * @param string          $status  The order's status.
	 * @param array<int, int> $held    The reservation as stored.
	 * @param int             $qty     The line's fish now (after refunds).
	 * @param array<int, int> $net     written()['net'].
	 * @return array<int, int> Stay id => fish.
	 */
	public static function wanted( $gone, $status, array $held, $qty, array $net ) {
		$out = array();
		if ( $gone ) {
			$cut = self::trim( $held, $qty );
			foreach ( self::held( $held ) as $stay => $n ) {
				$out[ (int) $stay ] = max( (int) ( $cut[ $stay ] ?? 0 ), (int) ( $net[ $stay ] ?? 0 ) );
			}
			foreach ( $net as $stay => $qty ) {
				if ( ! isset( $out[ (int) $stay ] ) ) {
					$out[ (int) $stay ] = 0;
				}
			}
			return $out;
		}
		if ( in_array( Feeding::status( $status ), self::OPEN_STATUSES, true ) ) {
			foreach ( $net as $stay => $qty ) {
				$out[ (int) $stay ] = 0;
			}
			return $out;
		}
		foreach ( $net as $stay => $qty ) {
			$out[ (int) $stay ] = (int) $qty;
		}
		return $out;
	}

	/**
	 * The events to write: wanted − already taken out, per group. A group
	 * somebody undid by hand is left alone; a group with fewer fish alive
	 * than it should give is not written at all — those fish are "short"
	 * and the line goes to the not-found list.
	 *
	 * @param array<int, int>  $wanted wanted().
	 * @param array<int, int>  $net    written()['net'].
	 * @param array<int, int>  $alive  Stay id => fish alive now (a group not known = 0).
	 * @param array<int, bool> $undone written()['undone'].
	 * @return array{writes: array<int, int>, short: int}
	 */
	public static function diff( array $wanted, array $net, array $alive, array $undone = array() ) {
		$writes = array();
		$short  = 0;
		foreach ( $wanted as $stay => $qty ) {
			$delta = (int) $qty - (int) ( $net[ $stay ] ?? 0 );
			if ( 0 === $delta || ! empty( $undone[ $stay ] ) ) {
				continue;
			}
			if ( $delta > 0 && $delta > (int) ( $alive[ $stay ] ?? 0 ) ) {
				$short += $delta;
				continue;
			}
			$writes[ (int) $stay ] = $delta;
		}
		return array(
			'writes' => $writes,
			'short'  => $short,
		);
	}

	/**
	 * Whether a line may ever be taken out of a tank by itself: it was
	 * seen open after the switch-on (or reserved then).
	 *
	 * @param array $line seen (UNIX time), held.
	 * @return bool
	 */
	public static function gated( array $line ) {
		return (int) ( $line['seen'] ?? 0 ) > 0 || ! empty( $line['held'] );
	}

	/**
	 * The fish a line that has gone still keeps out of the free count:
	 * what it holds less what its events already took out of each group
	 * (until they are written, those fish are spoken for — never given to
	 * another order).
	 *
	 * @param array<int, int> $held Held.
	 * @param int             $qty  The line's fish now.
	 * @param array<int, int> $net  written()['net'].
	 * @return array<int, int>
	 */
	public static function holding( array $held, $qty, array $net ) {
		$out = array();
		foreach ( self::trim( $held, $qty ) as $stay => $n ) {
			$left = $n - max( 0, (int) ( $net[ $stay ] ?? 0 ) );
			if ( $left > 0 ) {
				$out[ $stay ] = $left;
			}
		}
		return $out;
	}

	/**
	 * Whether a line that has ALREADY gone may still be given a tank by
	 * itself (and so be taken out of it) — install safety:
	 *
	 *   - a line looked at while its order was open (seen, or held) keeps
	 *     what it holds: a fish whose tank was not known then is "not
	 *     found" — never taken out of a group logged after it left;
	 *   - otherwise only when it is sure the line left AFTER the switch-on:
	 *     its order came in after it, or the order was open until the very
	 *     change being worked and nothing but that change says it left (no
	 *     shipment, no pickup, no box gone before).
	 *
	 * A line of an order that had left before the switch-on is so never
	 * given a tank, whatever hook or sweep looks at it later.
	 *
	 * @param array $line     A fish line (seen, held, item_id).
	 * @param array $order    created (UNIX time), signals.
	 * @param int   $since    The switch-on time.
	 * @param bool  $was_open The order was open until the change being worked.
	 * @return bool
	 */
	public static function late_ok( array $line, array $order, $since, $was_open ) {
		if ( self::gated( $line ) || (int) $since <= 0 ) {
			return false;
		}
		if ( (int) ( $order['created'] ?? 0 ) >= (int) $since ) {
			return true;
		}
		$signals = (array) ( $order['signals'] ?? array() );
		return $was_open && ! self::left( array_merge( $signals, array( 'status' => 'processing' ) ), (int) ( $line['item_id'] ?? 0 ) );
	}

	/**
	 * Whether an open order's line that was never looked at is left alone
	 * — install safety for the orders open at the switch-on that had in
	 * fact already gone and were never marked: one that came in before the
	 * switch-on and was to be delivered today or earlier (it shipped the
	 * day before its delivery date). It is never reserved, never marked
	 * seen, and so never taken out.
	 *
	 * @param array  $line  seen, held.
	 * @param array  $order created (UNIX time), delivery (site date).
	 * @param int    $since The switch-on time.
	 * @param string $today Site date.
	 * @return bool
	 */
	public static function stale( array $line, array $order, $since, $today ) {
		if ( self::gated( $line ) || (int) ( $order['created'] ?? 0 ) >= (int) $since ) {
			return false;
		}
		$delivery = (string) ( $order['delivery'] ?? '' );
		return Replay::is_date( $delivery ) && Replay::is_date( (string) $today ) && strcmp( $delivery, (string) $today ) <= 0;
	}

	/**
	 * When a shipped event happened: the start of the line's ship day (the
	 * day before its delivery date) when that is today or the two days
	 * before — the fish were pulled that day, so a recount logged after
	 * the pull already counted them gone and is not taken off twice — else
	 * now ('').
	 *
	 * @param string $delivery    The order's delivery date (site date, '' = none).
	 * @param string $today       Site date.
	 * @param string $ship_start  The ship day's start as "Y-m-d H:i:s" UTC (worked out by the caller).
	 * @param string $checkin     The group's check-in date (site date, '' = not known).
	 * @return string "Y-m-d H:i:s" UTC, or '' for now.
	 */
	public static function shipped_at( $delivery, $today, $ship_start, $checkin = '' ) {
		if ( ! Replay::is_date( (string) $delivery ) || ! Replay::is_date( (string) $today ) || '' === (string) $ship_start ) {
			return '';
		}
		$ship_day = Replay::add_days( (string) $delivery, -1 );
		if ( strcmp( $ship_day, (string) $today ) > 0 || strcmp( $ship_day, Replay::add_days( (string) $today, -2 ) ) < 0 ) {
			return '';
		}
		if ( ! Replay::is_date( (string) $checkin ) || strcmp( (string) $checkin, $ship_day ) >= 0 ) {
			return ''; // A group checked in on the ship day or later (or not known when): the event is now.
		}
		return (string) $ship_start;
	}

	/* ============================================================== */
	/*  Pull today                                                     */
	/* ============================================================== */

	/**
	 * The ship day's pull list: building → tank → fish → order. A line
	 * spread over two tanks is under each with its own fish; a line
	 * already gone ticked ("Shipped": its order left, or its fish were
	 * already taken out of that tank); a line no group holds is "Tank not
	 * known" (an invert in no tank is only named, quietly: inverts are
	 * often in no tank on the site) — ticked too once its order left.
	 *
	 * @param array[] $lines   Today's fish lines (Ship_Lines::today()['lines']), each may carry left (its
	 *                         order or its own shipment has gone out).
	 * @param array[] $stays   The groups the reservations name, by id (hydrated; a closed one too).
	 * @param array   $shipped Note => stay id => fish taken out (written()['net'] per line).
	 * @return array{buildings: array[], unknown: array[], loose: array[], fish: int, shipped: int, left: int}
	 *         buildings: [ { id, label, tanks: [ { number, rows: [ { name, size, qty, number, order_id, ref,
	 *         stay_id, shipped } ] } ] } ]; unknown / loose: [ { qty, name, number, order_id, ref, shipped } ];
	 *         fish: every fish on the list; shipped: the ones gone; left: the ones still here;
	 *         boxes: the boxes they go in (a combined box once: a line's box, else its order).
	 */
	public static function pull( array $lines, array $stays, array $shipped ) {
		$buildings = array();
		$unknown   = array();
		$loose     = array();
		$fish      = 0;
		$gone_fish = 0;
		$boxes     = array();
		foreach ( $lines as $line ) {
			$qty = (int) ( $line['qty'] ?? 0 );
			if ( $qty <= 0 ) {
				continue;
			}
			$fish += $qty;
			// The box it goes in: a combined box's own order, else its order.
			$boxes[ ! empty( $line['box'] ) ? 'b' . (int) $line['box'] : 'o' . (int) ( $line['order_id'] ?? 0 ) ] = true;
			$gone  = ! empty( $line['left'] );
			$base  = array(
				'name'     => (string) ( $line['name'] ?? '' ),
				'number'   => (string) ( $line['number'] ?? '' ),
				'order_id' => (int) ( $line['order_id'] ?? 0 ),
				'ref'      => (string) ( $line['ref'] ?? '' ),
			);
			$held  = self::trim( (array) ( $line['held'] ?? array() ), $qty );
			$note  = self::note( $base['order_id'], $base['ref'] );
			$rest  = $qty;
			foreach ( $held as $stay_id => $n ) {
				$stay = $stays[ $stay_id ] ?? null;
				if ( ! is_array( $stay ) ) {
					continue;
				}
				$rest -= $n;
				$out   = (int) ( $shipped[ $note ][ $stay_id ] ?? 0 );
				$done  = $gone || $out >= $n;
				$gone_fish += $done ? $n : max( 0, min( $n, $out ) );
				$bid   = (int) ( $stay['building_id'] ?? 0 );
				$tank  = (int) ( $stay['tank_number'] ?? 0 );
				if ( ! isset( $buildings[ $bid ] ) ) {
					$buildings[ $bid ] = array(
						'id'    => $bid,
						'label' => (string) ( $stay['building_label'] ?? '' ),
						'tanks' => array(),
					);
				}
				$buildings[ $bid ]['tanks'][ $tank ]['number'] = $tank;
				$buildings[ $bid ]['tanks'][ $tank ]['rows'][] = array_merge(
					$base,
					array(
						'name'    => '' !== trim( (string) ( $stay['species'] ?? '' ) ) ? (string) $stay['species'] : $base['name'],
						'size'    => (string) ( $stay['size_label'] ?? '' ),
						'qty'     => (int) $n,
						'stay_id' => (int) $stay_id,
						'shipped' => $done,
					)
				);
			}
			if ( $rest > 0 ) {
				$gone_fish += $gone ? $rest : 0;
				$row        = array_merge(
					$base,
					array(
						'qty'     => $rest,
						'shipped' => $gone,
					)
				);
				if ( ! empty( $line['loose'] ) ) {
					$loose[] = $row;
				} else {
					$unknown[] = $row;
				}
			}
		}
		ksort( $buildings );
		foreach ( $buildings as $bid => $building ) {
			ksort( $building['tanks'] );
			foreach ( $building['tanks'] as $number => $tank ) {
				usort(
					$tank['rows'],
					static function ( $a, $b ) {
						return strnatcasecmp( $a['name'], $b['name'] ) ?: strnatcmp( $a['number'], $b['number'] );
					}
				);
				$building['tanks'][ $number ] = $tank;
			}
			$building['tanks']   = array_values( $building['tanks'] );
			$buildings[ $bid ]   = $building;
		}
		return array(
			'buildings' => array_values( $buildings ),
			'unknown'   => $unknown,
			'loose'     => $loose,
			'fish'      => $fish,
			'shipped'   => $gone_fish,
			'left'      => max( 0, $fish - $gone_fish ),
			'boxes'     => count( $boxes ),
		);
	}

	/**
	 * Where one order line's fish are: its reservation read against the
	 * groups' tanks — one entry per tank (two groups in the same tank are
	 * one tank to pull from), building by building, then tank by tank. A
	 * group that is gone, or whose tank was removed, is not listed: its
	 * fish are "tank not known" to whoever prints the list.
	 *
	 * @param array $held     held(): stay id => fish.
	 * @param array $tanks_of Stay id => { tank, building_id, building_number, building } (Store::stay_tanks()).
	 * @return array[] [ { building: string, building_id: int, tank: int, qty: int } ].
	 */
	public static function line_tanks( array $held, array $tanks_of ) {
		$by   = array();
		$sort = array();
		foreach ( self::held( $held ) as $stay_id => $n ) {
			$where = $tanks_of[ $stay_id ] ?? null;
			$tank  = is_array( $where ) ? (int) ( $where['tank'] ?? 0 ) : 0;
			if ( $tank <= 0 ) {
				continue;
			}
			if ( ! isset( $by[ $tank ] ) ) {
				$by[ $tank ]   = array(
					'building'    => (string) ( $where['building'] ?? '' ),
					'building_id' => (int) ( $where['building_id'] ?? 0 ),
					'tank'        => $tank,
					'qty'         => 0,
				);
				$sort[ $tank ] = array( (int) ( $where['building_number'] ?? 0 ), $tank );
			}
			$by[ $tank ]['qty'] += (int) $n;
		}
		uksort(
			$by,
			static function ( $a, $b ) use ( $sort ) {
				return $sort[ $a ] <=> $sort[ $b ];
			}
		);
		return array_values( $by );
	}

	/**
	 * One order line's reservation group by group, in the order it was made
	 * — the order Pull today places the fish still shipping in (trim()): when
	 * fewer ship than were reserved (a refund), the first ones listed here are
	 * the ones to pull. A group that is gone, or whose tank was removed, is
	 * tank 0: its fish are "tank not known".
	 *
	 * @param array $held     held(): stay id → fish.
	 * @param array $tanks_of Stay id → { tank, building_id, building } (Store::stay_tanks()).
	 * @return array[] [ { building: string, building_id: int, tank: int, qty: int } ].
	 */
	public static function line_held( array $held, array $tanks_of ) {
		$out = array();
		foreach ( self::held( $held ) as $stay_id => $n ) {
			$where = $tanks_of[ $stay_id ] ?? null;
			$tank  = is_array( $where ) ? max( 0, (int) ( $where['tank'] ?? 0 ) ) : 0;
			$out[] = array(
				'building'    => $tank > 0 ? (string) ( $where['building'] ?? '' ) : '',
				'building_id' => $tank > 0 ? (int) ( $where['building_id'] ?? 0 ) : 0,
				'tank'        => $tank,
				'qty'         => (int) $n,
			);
		}
		return $out;
	}

	/**
	 * The day's pull list counted for a screen that only points to it (the
	 * Today page): every fish, the tanks they come out of, the boxes they
	 * go in, the fish still to pull and those whose tank is not known.
	 * Null when there is no list or no fish on it.
	 *
	 * @param array $pull pull().
	 * @return array{fish: int, tanks: int, boxes: int, left: int, unknown: int}|null
	 */
	public static function pull_count( array $pull ) {
		$fish = (int) ( $pull['fish'] ?? 0 );
		if ( $fish <= 0 ) {
			return null;
		}
		$tanks  = 0;
		$orders = array();
		foreach ( (array) ( $pull['buildings'] ?? array() ) as $building ) {
			foreach ( (array) ( $building['tanks'] ?? array() ) as $tank ) {
				$tanks++;
				foreach ( (array) ( $tank['rows'] ?? array() ) as $row ) {
					$orders[ (int) ( $row['order_id'] ?? 0 ) ] = true;
				}
			}
		}
		$unknown = 0;
		foreach ( array( 'unknown', 'loose' ) as $key ) {
			foreach ( (array) ( $pull[ $key ] ?? array() ) as $row ) {
				$orders[ (int) ( $row['order_id'] ?? 0 ) ] = true;
				if ( 'unknown' === $key && empty( $row['shipped'] ) ) {
					$unknown += (int) ( $row['qty'] ?? 0 );
				}
			}
		}
		unset( $orders[0] );
		return array(
			'fish'    => $fish,
			'tanks'   => $tanks,
			'boxes'   => isset( $pull['boxes'] ) ? max( 0, (int) $pull['boxes'] ) : count( $orders ), // A list kept from before 0.46.28.1: its orders.
			'left'    => max( 0, (int) ( $pull['left'] ?? 0 ) ),
			'unknown' => $unknown,
		);
	}

	/**
	 * "8 fish from 3 tanks for 3 boxes" — "2 fish for 1 box" when no tank
	 * is known.
	 *
	 * @param array $count pull_count().
	 * @return string
	 */
	public static function pull_count_text( array $count ) {
		$fish  = (int) ( $count['fish'] ?? 0 );
		$tanks = (int) ( $count['tanks'] ?? 0 );
		$boxes = (int) ( $count['boxes'] ?? 0 );
		/* translators: %d: fish */
		$text = sprintf( _n( '%d fish', '%d fish', $fish, 'fishotel-misc-plugin' ), $fish );
		if ( $tanks > 0 ) {
			/* translators: %d: tanks */
			$text .= ' ' . sprintf( _n( 'from %d tank', 'from %d tanks', $tanks, 'fishotel-misc-plugin' ), $tanks );
		}
		if ( $boxes > 0 ) {
			/* translators: %d: boxes */
			$text .= ' ' . sprintf( _n( 'for %d box', 'for %d boxes', $boxes, 'fishotel-misc-plugin' ), $boxes );
		}
		return $text;
	}

	/**
	 * "6 not shipped yet" / "All shipped". Nothing on the pull list is
	 * ticked by hand: a fish leaves the count when its order ships, so the
	 * words say that, not "pulled".
	 *
	 * @param array $count pull_count().
	 * @return string
	 */
	public static function pull_left_text( array $count ) {
		$left = (int) ( $count['left'] ?? 0 );
		/* translators: %d: fish */
		return $left > 0 ? sprintf( _n( '%d not shipped yet', '%d not shipped yet', $left, 'fishotel-misc-plugin' ), $left ) : __( 'All shipped', 'fishotel-misc-plugin' );
	}

	/**
	 * "1 fish has no known tank. Open the list and, under "It is in a
	 * tank already", pick its tank." — what to do with it; '' for none.
	 *
	 * @param array $count pull_count().
	 * @return string
	 */
	public static function pull_unknown_text( array $count ) {
		$n = (int) ( $count['unknown'] ?? 0 );
		/* translators: %d: fish */
		/* translators: %d: fish. "It is in a tank already" is the button on the To do tab's list of fish that ship today. */
		return $n > 0 ? sprintf( _n( '%d fish has no known tank. Open the list and, under "It is in a tank already", pick its tank.', '%d fish have no known tank. Open the list and, under "It is in a tank already", pick their tanks.', $n, 'fishotel-misc-plugin' ), $n ) : '';
	}

	/**
	 * One tank's line of the pull list: "Tank 121 — 2 × Yellow Tang M
	 * (#1234), 1 × Flame Angel S (#1240)".
	 *
	 * @param array $tank { number, rows }.
	 * @return string
	 */
	public static function tank_text( array $tank ) {
		$parts = array();
		foreach ( (array) ( $tank['rows'] ?? array() ) as $row ) {
			$parts[] = self::row_text( $row );
		}
		/* translators: 1: tank number, 2: the fish to pull from it */
		return sprintf( __( 'Tank %1$d — %2$s', 'fishotel-misc-plugin' ), (int) ( $tank['number'] ?? 0 ), implode( ', ', $parts ) );
	}

	/**
	 * "2 × Yellow Tang M (#1234)".
	 *
	 * @param array $row qty, name, size, number.
	 * @return string
	 */
	public static function row_text( array $row ) {
		$name = trim( (string) ( $row['name'] ?? '' ) . ( '' !== trim( (string) ( $row['size'] ?? '' ) ) ? ' ' . trim( (string) $row['size'] ) : '' ) );
		$name = '' !== $name ? $name : __( 'a fish without a name', 'fishotel-misc-plugin' );
		return (int) ( $row['qty'] ?? 0 ) . ' × ' . $name . ( '' !== (string) ( $row['number'] ?? '' ) ? ' (#' . $row['number'] . ')' : '' );
	}

	/**
	 * A not-found entry's row: "1 × Firefish 2-3.5" (#1234)" — the shop
	 * title and the size, as Pull today's rows read; without a title, the
	 * line's own name (which already carries its size: never twice).
	 *
	 * @param array $entry A not-found entry: qty, name, names, size_label, number.
	 * @return string
	 */
	public static function lost_row_text( array $entry ) {
		$names = isset( $entry['names'] ) && is_array( $entry['names'] ) ? array_values( $entry['names'] ) : array();
		$title = trim( (string) ( $names[0] ?? '' ) );
		$size  = trim( (string) ( $entry['size_label'] ?? '' ) );
		if ( '' === $title ) {
			$title = (string) ( $entry['name'] ?? '' );
			$size  = '';
		}
		return self::row_text( array_merge( $entry, array( 'name' => $title, 'size' => $size ) ) );
	}

	/**
	 * "Tank not known — 1 × Blue Hippo Tang (#1251)" — the fish still
	 * here only (one whose order left is ticked on its own row instead).
	 *
	 * @param array[] $rows unknown rows.
	 * @return string
	 */
	public static function unknown_text( array $rows ) {
		$parts = array();
		foreach ( $rows as $row ) {
			if ( empty( $row['shipped'] ) ) {
				$parts[] = self::row_text( $row );
			}
		}
		/* translators: %s: the fish */
		return $parts ? sprintf( __( 'Tank not known — %s', 'fishotel-misc-plugin' ), implode( ', ', $parts ) ) : '';
	}

	/**
	 * The pull list with its words: each row's ("2 × Yellow Tang M
	 * (#1234)"), the count ("8 fish today · 2 shipped"), the fish whose
	 * tank is not known — one row each — and the hint, the inverts in no
	 * tank.
	 *
	 * @param array $pull  pull().
	 * @param bool  $quiet The feeding block right above already says what to do about a fish with no tank:
	 *                     no hint here.
	 * @return array
	 */
	public static function pull_words( array $pull, $quiet = false ) {
		foreach ( (array) ( $pull['buildings'] ?? array() ) as $b => $building ) {
			foreach ( (array) ( $building['tanks'] ?? array() ) as $t => $tank ) {
				foreach ( (array) ( $tank['rows'] ?? array() ) as $r => $row ) {
					$pull['buildings'][ $b ]['tanks'][ $t ]['rows'][ $r ]['text'] = self::row_text( $row );
				}
			}
		}
		$pull['count_text'] = self::count_text( (int) ( $pull['fish'] ?? 0 ), (int) ( $pull['shipped'] ?? 0 ) );
		$waiting            = false;
		foreach ( (array) ( $pull['unknown'] ?? array() ) as $u => $row ) {
			$pull['unknown'][ $u ]['text'] = self::row_text( $row );
			$waiting                       = $waiting || empty( $row['shipped'] );
		}
		$pull['unknown_text'] = self::unknown_text( (array) ( $pull['unknown'] ?? array() ) );
		$pull['unknown_head'] = (array) ( $pull['unknown'] ?? array() ) ? __( 'Tank not known', 'fishotel-misc-plugin' ) : '';
		$pull['hint']         = $waiting && ! $quiet ? self::unknown_hint() : '';
		$loose                = array();
		foreach ( (array) ( $pull['loose'] ?? array() ) as $row ) {
			$loose[] = self::row_text( $row );
		}
		/* translators: %s: inverts, e.g. "2 × Test Snail (#1251)" */
		$pull['loose_text'] = $loose ? sprintf( __( 'Not in a tank on the site: %s', 'fishotel-misc-plugin' ), implode( ', ', $loose ) ) : '';
		return $pull;
	}

	/**
	 * "8 fish today · 2 shipped" / "8 fish today · all shipped" — '' on a
	 * day with none. Counted the same way however long the fish wait in
	 * their bags for a label.
	 *
	 * @param int $fish    Every fish on the list.
	 * @param int $shipped The ones gone.
	 * @return string
	 */
	public static function count_text( $fish, $shipped ) {
		$fish    = max( 0, (int) $fish );
		$shipped = min( $fish, max( 0, (int) $shipped ) );
		if ( $fish <= 0 ) {
			return '';
		}
		if ( $shipped >= $fish ) {
			/* translators: %d: fish */
			return sprintf( _n( '%d fish today · all shipped', '%d fish today · all shipped', $fish, 'fishotel-misc-plugin' ), $fish );
		}
		/* translators: 1: fish, 2: fish shipped */
		return sprintf( _n( '%1$d fish today · %2$d shipped', '%1$d fish today · %2$d shipped', $fish, 'fishotel-misc-plugin' ), $fish, $shipped );
	}

	/**
	 * What to do about a fish whose tank is not known — Pull today's own,
	 * short: log its group, or correct the one already there under
	 * another name (the feeding rule's advice, without the feeding).
	 *
	 * @return string
	 */
	public static function unknown_hint() {
		return __( 'Log its group on the Board — or, if it is already there under another name, correct that group first — and it is reserved by itself.', 'fishotel-misc-plugin' );
	}

	/* ============================================================== */
	/*  Words                                                          */
	/* ============================================================== */

	/**
	 * The owner's three stages, worked out for one group: READY (alive, for
	 * sale and not reserved), RESERVED (held for an order or by hand — still
	 * in the tank), SHIPPED (gone: an event, not a count here). A group not
	 * for sale yet has no fish ready (its "Sale …" words say when). A fish
	 * held for an invoice that is not paid yet (on_invoice) is not ready
	 * either: it belongs to that customer (state()).
	 *
	 * A group whose Ready to ship day has come but which does not stand in
	 * a Clean Room tank has no fish ready either (sellable()).
	 *
	 * @param array $stay qty_live, sale_ready, reserved (every fish held: orders and by hand), on_invoice, stand_area / area.
	 * @return int
	 */
	public static function ready( array $stay ) {
		if ( ! self::sellable( $stay ) ) {
			return 0;
		}
		return max( 0, (int) ( $stay['qty_live'] ?? 0 ) - max( 0, (int) ( $stay['reserved'] ?? 0 ) ) - max( 0, (int) ( $stay['on_invoice'] ?? 0 ) ) );
	}

	/**
	 * THE rule for "ready", read by everything that counts, lists, holds
	 * or offers ready fish — the product's Systems box ("N fish ready"),
	 * the "Ready now" filter, a hold by hand (Holds::refuse()), the words
	 * under a badge (stage_text()), the stock notes and what the Requests
	 * section may offer (Reserve_Shop::offer()):
	 *
	 *   a group's fish are ready only when its Ready to ship day has come
	 *   AND the group stands in a Clean Room tank.
	 *
	 * The owner: fish are never for sale while in quarantine — only once
	 * they land in the Clean Room. So a group still in a Spa tank is not
	 * ready whatever its day or its status says (its badge reads IN QT),
	 * and neither is a group in a tank whose room is not known (where()
	 * ''): a temporary tank counts as what is set up in it — the screens
	 * that read their groups without the room fill that in first
	 * (Past_Due::placed()).
	 *
	 * @param array $stay status, sale_ready, stand_area / area.
	 * @return bool
	 */
	public static function sellable( array $stay ) {
		return 'closed' !== (string) ( $stay['status'] ?? '' ) && ! empty( $stay['sale_ready'] ) && 'clean' === self::where( $stay );
	}

	/**
	 * How long ago something was set aside, in days: "today", "1 day ago",
	 * "3 days ago".
	 *
	 * @param int $at  UNIX time it was made.
	 * @param int $now UNIX time now.
	 * @return string
	 */
	public static function age_text( $at, $now ) {
		$days = (int) floor( max( 0, (int) $now - (int) $at ) / DAY_IN_SECONDS );
		if ( $days <= 0 ) {
			return __( 'today', 'fishotel-misc-plugin' );
		}
		/* translators: %d: days */
		return sprintf( _n( '%d day ago', '%d days ago', $days, 'fishotel-misc-plugin' ), $days );
	}

	/**
	 * One hold by hand in words: "Mike S. — by hand, 3 days ago".
	 *
	 * @param array $hold who, at.
	 * @param int   $now  UNIX time now.
	 * @return string
	 */
	public static function hold_label( array $hold, $now ) {
		$who = trim( (string) ( $hold['who'] ?? '' ) );
		/* translators: 1: who the fish are held for, 2: how long ago ("3 days ago") */
		return sprintf( __( '%1$s — by hand, %2$s', 'fishotel-misc-plugin' ), '' !== $who ? $who : __( 'somebody', 'fishotel-misc-plugin' ), self::age_text( (int) ( $hold['at'] ?? 0 ), (int) $now ) );
	}

	/**
	 * "2 reserved (#1234)" / "3 reserved (#1234, #1240)" / "2 reserved (Mike
	 * S. — by hand, 3 days ago)" / "3 reserved (#1234; 1 for Mike S. — by
	 * hand, 3 days ago)" — a hold's count is said when it is not the only
	 * thing the fish are held for.
	 *
	 * @param int      $qty     Fish reserved (orders and by hand).
	 * @param string[] $numbers Order numbers.
	 * @param array[]  $holds   Holds by hand: who, qty, at.
	 * @param int      $now     UNIX time now (0 = now).
	 * @return string
	 */
	public static function reserved_text( $qty, array $numbers, array $holds = array(), $now = 0 ) {
		if ( (int) $qty <= 0 ) {
			return '';
		}
		$who = self::reserved_who( $numbers, $holds, $now );
		/* translators: %d: fish reserved */
		$text = sprintf( __( '%d reserved', 'fishotel-misc-plugin' ), (int) $qty );
		return '' !== $who ? $text . ' (' . $who . ')' : $text;
	}

	/**
	 * Who reserved fish are held for: "#1234, #1240", "Mike S. — by hand,
	 * 3 days ago", "#1234; 1 for Mike S. — by hand, 3 days ago".
	 *
	 * @param string[] $numbers Order numbers.
	 * @param array[]  $holds   Holds by hand: who, qty, at.
	 * @param int      $now     UNIX time now (0 = now).
	 * @return string
	 */
	public static function reserved_who( array $numbers, array $holds = array(), $now = 0 ) {
		$now     = (int) $now > 0 ? (int) $now : time();
		$numbers = array_values( array_unique( array_filter( array_map( 'strval', $numbers ), 'strlen' ) ) );
		$holds   = array_values( array_filter( $holds, 'is_array' ) );
		$parts   = $numbers ? array( '#' . implode( ', #', $numbers ) ) : array();
		$many    = count( $numbers ) + count( $holds ) > 1;
		foreach ( $holds as $hold ) {
			$label = self::hold_label( $hold, $now );
			/* translators: 1: fish, 2: "Mike S. — by hand, 3 days ago" */
			$parts[] = $many ? sprintf( __( '%1$d for %2$s', 'fishotel-misc-plugin' ), (int) ( $hold['qty'] ?? 0 ), $label ) : $label;
		}
		return implode( '; ', $parts );
	}

	/**
	 * A group's stages in words, where something is reserved (state()) —
	 * fish held for an unpaid invoice have their own tag (invoice_texts());
	 * a group with some on an invoice and the rest for sale says "1 ready":
	 * every fish alive reserved "all 2 reserved (#1234)"; partly, for sale
	 * "5 ready · 2 reserved (#1234)"; partly, not for sale yet "1 of 2
	 * reserved (#1234)" (its sale words say when) — '' when nothing is
	 * reserved (every fish alive is then ready, or waits for its sale
	 * date, and the badge says which).
	 *
	 * @param array $stay qty_live, sale_ready, reserved, reserved_orders, reserved_holds.
	 * @param int   $now  UNIX time now (0 = now).
	 * @return string
	 */
	public static function stage_text( array $stay, $now = 0 ) {
		$text = self::reserved_text( (int) ( $stay['reserved'] ?? 0 ), (array) ( $stay['reserved_orders'] ?? array() ), (array) ( $stay['reserved_holds'] ?? array() ), $now );
		if ( '' === $text ) {
			$state = self::state( $stay );
			if ( $state['invoiced'] > 0 && $state['free'] > 0 && self::sellable( $stay ) ) {
				// Some held for an invoice (its own tag says whose), the rest for sale: "1 ready".
				/* translators: %d: fish ready (for sale, not reserved, not on an invoice) */
				return sprintf( __( '%d ready', 'fishotel-misc-plugin' ), $state['free'] );
			}
			return '';
		}
		$state = self::state( $stay );
		$who   = self::reserved_who( (array) ( $stay['reserved_orders'] ?? array() ), (array) ( $stay['reserved_holds'] ?? array() ), $now );
		if ( $state['all'] ) {
			// Nothing free: never "0 ready · 4 reserved" beside the badge — "all 4 reserved (…)", for sale or not.
			/* translators: %d: fish reserved */
			$all = sprintf( __( 'all %d reserved', 'fishotel-misc-plugin' ), $state['reserved'] );
			return '' !== $who ? $all . ' (' . $who . ')' : $all;
		}
		if ( ! self::sellable( $stay ) ) {
			// Not ready (its day has not come, or it does not stand in a Clean Room tank), partly sold: the split
			// said — "1 of 2 reserved (#1234)", never "1 ready".
			/* translators: 1: fish reserved, 2: fish alive in the group */
			$part = sprintf( __( '%1$d of %2$d reserved', 'fishotel-misc-plugin' ), $state['reserved'], $state['live'] );
			return '' !== $who ? $part . ' (' . $who . ')' : $part;
		}
		/* translators: %d: fish ready (for sale, not reserved) */
		return sprintf( __( '%d ready', 'fishotel-misc-plugin' ), self::ready( $stay ) ) . ' · ' . $text;
	}

	/**
	 * THE rule for a group's state, read by every screen that shows it —
	 * the Board's tank cards and their lines (Board_Lines::state_key()),
	 * its counters (Admin::totals()), the Stays tab's State column
	 * (Admin::badge_html()), the Front Desk / Shop App phone
	 * (Front_Desk::occupant()) and the words under them (stage_text()):
	 *
	 *   reserved  every fish alive is reserved — by an open order (paid and
	 *             Processing, On hold, a fulfillment box: Reserve_Shop), by
	 *             hand, or both — once the group is out of quarantine,
	 *             whether its sale date has come or not: none of it is
	 *             available (a fish held for an unpaid invoice beside them
	 *             changes nothing: none is left to sell);
	 *   invoiced  every fish alive is held, and nothing reserved: they are
	 *             on invoices a customer can pay but has not paid yet
	 *             (on_invoice — the Invoices section's open, published
	 *             invoices; Reserve_Shop::invoice_holds()). Once paid, the
	 *             invoice's order reserves them: RESERVED;
	 *   ready     its sale date has come (some fish may be reserved: part);
	 *   cleared   out of quarantine, sale date not come (part as above);
	 *   in_qt     still in quarantine — even sold out (all), the treatment
	 *             is what the room works on; its words say it is sold;
	 *   closed    nothing alive.
	 *
	 * 'reserved' counts no more than the fish alive (a loss after the sale),
	 * and 'invoiced' no more than the fish alive that are not reserved: an
	 * order comes first. 'free' is what is left to sell (or will be, once
	 * its sale date comes); 'all' / 'part' speak of the reserved fish only
	 * (their words: "all 1 reserved", "1 of 2 reserved").
	 *
	 * 'shown' is the badge a person sees (state_words()) and what the
	 * counters count (Admin::totals(), Admin::product_box_counts()): the
	 * key, except that a group standing in a Clean Room tank is never IN
	 * QT, and one that has not finished QT and still stands in a Spa tank
	 * reads IN QT even once its ready day has come — free, reserved or on
	 * an invoice alike (where(), late_in_spa()); 'unrecorded' says its
	 * finished-QT day is not on record (FINISHED QT only: once a group is
	 * READY its finished-QT day changes nothing anybody does). The badge is
	 * READY only for a group that can be sold now (sellable(): its day has
	 * come AND it stands in a Clean Room tank). The key keeps the day and
	 * the holds alone (the card's colour class); "Ready now" asks
	 * sellable() and 'free', never the key.
	 *
	 * @param array $stay status, sale_ready, qty_live, reserved (every fish held: orders and by hand), on_invoice,
	 *                    ready_in_spa, cleared_unknown, stand_area / area.
	 * @return array{key: string, shown: string, unrecorded: bool, base: string, all: bool, part: bool, live: int, reserved: int, invoiced: int, free: int}
	 */
	public static function state( array $stay ) {
		$base     = ! empty( $stay['sale_ready'] ) ? 'ready' : (string) ( $stay['status'] ?? 'in_qt' );
		$base     = in_array( $base, array( 'in_qt', 'cleared', 'ready', 'closed' ), true ) ? $base : 'in_qt';
		$live     = 'closed' === (string) ( $stay['status'] ?? '' ) ? 0 : max( 0, (int) ( $stay['qty_live'] ?? 0 ) );
		$held     = min( $live, max( 0, (int) ( $stay['reserved'] ?? 0 ) ) );
		$invoiced = min( $live - $held, max( 0, (int) ( $stay['on_invoice'] ?? 0 ) ) );
		$all      = $live > 0 && $held >= $live;
		$none     = $live > 0 && $held + $invoiced >= $live; // Nothing left to sell.
		$key      = $base;
		if ( $none && in_array( $base, array( 'cleared', 'ready' ), true ) ) {
			$key = $held > 0 ? 'reserved' : 'invoiced';
		}
		// The badge a person sees, true for where the fish stand (the key stays as it is for the filters; the counters count
		// the badge shown — Admin::totals(), Admin::product_box_counts()):
		// IN QT is a Spa-tank word only. A group in a Clean Room tank with no finished-QT day on record (added by hand,
		// or its day taken away) reads FINISHED QT, "day not recorded"; a group still in a Spa tank whose ready day
		// has come reads IN QT, with the "ready day has passed" warning (late_in_spa()).
		$where      = self::where( $stay );
		$status     = (string) ( $stay['status'] ?? 'in_qt' );
		$shown      = $key;
		$unrecorded = false;
		if ( 'clean' === $where && 'in_qt' === $status && 'in_qt' === $key ) {
			// Every fish sold (or on an unpaid invoice) reads so, as for any group in the Clean Room; the missing day
			// is still said beside it.
			$shown      = $none ? ( $held > 0 ? 'reserved' : 'invoiced' ) : 'cleared';
			$unrecorded = true;
		} elseif ( 'cleared' === $key && ! empty( $stay['cleared_unknown'] ) ) {
			$unrecorded = true;
		} elseif ( in_array( $key, array( 'ready', 'reserved', 'invoiced' ), true ) && self::late_in_spa( $stay ) ) {
			$shown = 'in_qt'; // Still in a Spa tank: IN QT, whether its fish are free, sold or on an invoice (its tags say which).
		} elseif ( 'spa' === $where && in_array( $key, array( 'cleared', 'ready', 'reserved', 'invoiced' ), true ) ) {
			// Standing in a Spa tank, whatever its status (moved back for treatment, or a Finished QT day typed while
			// it stayed): IN QT — fish in the Spa are never for sale (the owner: only once they land in the Clean Room).
			$shown = 'in_qt';
		} elseif ( 'ready' === $key && ! self::sellable( $stay ) ) {
			// Its day has come, but the screen does not know which room its tank is in (a temporary tank with nothing
			// set up): never READY — the badge follows what is on record, FINISHED QT or IN QT.
			$shown = 'cleared' === $status ? 'cleared' : 'in_qt';
		}
		return array(
			'key'        => $key,
			'shown'      => $shown,
			'unrecorded' => $unrecorded,
			'base'       => $base,
			'all'      => $all,
			'part'     => $held > 0 && ! $all,
			'live'     => $live,
			'reserved' => $held,
			'invoiced' => $invoiced,
			'free'     => $live - $held - $invoiced,
		);
	}

	/**
	 * Where a group's fish stand: 'clean' (a Clean Room tank, or a
	 * temporary tank set up as clean), 'spa' (a Spa tank, or a temporary
	 * tank set up as quarantine), '' when the screen does not know (a
	 * temporary tank read without its setup) — then the badge follows the
	 * group's status alone, as before. stand_area (set where the tank is
	 * known: the Board, the phone) wins over the building's own area.
	 *
	 * @param array $stay stand_area, area.
	 * @return string clean|spa|''.
	 */
	public static function where( array $stay ) {
		foreach ( array( 'stand_area', 'area' ) as $field ) {
			$area = (string) ( $stay[ $field ] ?? '' );
			if ( 'clean' === $area || 'spa' === $area ) {
				return $area;
			}
		}
		return '';
	}

	/**
	 * Whether a group's ready day has come while it still stands in QT: it
	 * has not finished QT (status in_qt, ready_in_spa) and it is not in a
	 * Clean Room tank. A group in a Clean Room tank whose finished-QT day
	 * is simply not on record is never "still in QT".
	 *
	 * @param array $stay ready_in_spa, stand_area, area.
	 * @return bool
	 */
	public static function late_in_spa( array $stay ) {
		return ! empty( $stay['ready_in_spa'] ) && 'clean' !== self::where( $stay );
	}

	/**
	 * Whether every fish alive of a group is reserved (for orders or by
	 * hand), for sale yet or not: none of it is available (state()).
	 *
	 * @param array $stay qty_live, reserved, status.
	 * @return bool
	 */
	public static function all_reserved( array $stay ) {
		return self::state( $stay )['all'];
	}

	/**
	 * Several groups shown as one (a line of a tank card): their fish alive,
	 * reserved, orders and holds summed — for sale when every one is, and
	 * standing where they all stand (a line is one tank's). Each
	 * group adds no more reserved fish than it has alive (state(): a fish
	 * lost after it was sold), so a line never says "all 2 reserved" while
	 * one of its groups still has a fish free.
	 *
	 * @param array[] $stays Groups (qty_live, sale_ready, reserved, reserved_orders, reserved_holds).
	 * @return array A group-like array for stage_text().
	 */
	public static function stage_sum( array $stays ) {
		$out      = array(
			'qty_live'        => 0,
			'sale_ready'      => (bool) $stays,
			'reserved'        => 0,
			'reserved_orders' => array(),
			'reserved_holds'  => array(),
			'on_invoice'      => 0,
			'on_invoices'     => array(),
			'stand_area'      => '', // Where the line stands: 'clean' when every group does, 'spa' when one is in the Spa.
		);
		$invoices = array();
		$places   = array();
		foreach ( $stays as $stay ) {
			if ( ! is_array( $stay ) ) {
				continue;
			}
			$state                  = self::state( $stay );
			$places[]               = self::where( $stay );
			$out['qty_live']       += (int) ( $stay['qty_live'] ?? 0 );
			$out['sale_ready']      = $out['sale_ready'] && ! empty( $stay['sale_ready'] );
			$out['reserved']       += $state['reserved']; // Capped at the group's own fish alive.
			$out['on_invoice']     += $state['invoiced']; // The same: never more than it has alive and not reserved.
			foreach ( self::invoices_of( $stay ) as $inv ) {
				$id = (int) $inv['invoice_id'];
				if ( isset( $invoices[ $id ] ) ) {
					$invoices[ $id ]['qty'] += (int) $inv['qty'];
				} else {
					$invoices[ $id ] = $inv;
				}
			}
			$out['reserved_orders'] = array_values( array_unique( array_merge( $out['reserved_orders'], array_map( 'strval', (array) ( $stay['reserved_orders'] ?? array() ) ) ) ) );
			$out['reserved_holds']  = array_merge( $out['reserved_holds'], (array) ( $stay['reserved_holds'] ?? array() ) );
		}
		ksort( $invoices );
		$out['on_invoices'] = array_values( $invoices );
		// "N ready" under a line only when all of it can be sold now (sellable()): every group in a Clean Room tank.
		$out['stand_area'] = in_array( 'spa', $places, true ) ? 'spa' : ( $places && array( 'clean' ) === array_values( array_unique( $places ) ) ? 'clean' : '' );
		return $out;
	}

	/**
	 * Each group given what is held from it (pure): reserved (fish),
	 * reserved_orders and reserved_holds from Reserve_Shop's counts — what
	 * the Board's room, the Stays tab and the product screen's box hand to
	 * state() and stage_text(). A group nothing holds gets 0 and empty
	 * lists (also every group while reserving is off: no counts).
	 *
	 * @param array[] $stays  Hydrated groups (id).
	 * @param array   $counts Reserve_Shop::ensure()['counts']: stay id => { qty, orders, holds }.
	 * @return array[] The same groups, in the same order and with the same keys.
	 */
	public static function with_counts( array $stays, array $counts ) {
		foreach ( $stays as $i => $stay ) {
			$count                       = (array) ( $counts[ (int) ( $stay['id'] ?? 0 ) ] ?? array() );
			$stays[ $i ]['reserved']        = (int) ( $count['qty'] ?? 0 );
			$stays[ $i ]['reserved_orders'] = (array) ( $count['orders'] ?? array() );
			$stays[ $i ]['reserved_holds']  = (array) ( $count['holds'] ?? array() );
			$stays[ $i ]['on_invoice']      = (int) ( $count['on_invoice'] ?? 0 ); // Held for an invoice not paid yet.
			$stays[ $i ]['on_invoices']     = (array) ( $count['on_invoices'] ?? array() );
		}
		return $stays;
	}

	/**
	 * The counts with each group's fish held for invoices that are not paid
	 * yet laid over them (pure): on_invoice (fish) and on_invoices (one
	 * entry per invoice: invoice_id, qty, who, date, url — oldest first).
	 * Fish an order of an invoice already reserves (On hold: the order
	 * holds them, the invoice is still unpaid — the count's 'invoice') are
	 * taken off first, so no fish is counted twice. Nothing here is
	 * stored: the holds are read again each time, so an invoice paid,
	 * trashed or withdrawn needs no cleaning up.
	 *
	 * @param array   $counts Reserve_Shop::ensure()['counts']: stay id => { qty, orders, holds, invoice, invoice_of }.
	 * @param array[] $rows   Reserve_Shop::invoice_holds(): stay_id, invoice_id, qty, who, date, url.
	 * @return array The same counts, each with on_invoice and on_invoices (a group only invoiced gets a count of its own).
	 */
	public static function with_invoice_holds( array $counts, array $rows ) {
		$by = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || (int) ( $row['stay_id'] ?? 0 ) <= 0 || (int) ( $row['qty'] ?? 0 ) <= 0 ) {
				continue;
			}
			$by[ (int) $row['stay_id'] ][] = array(
				'invoice_id' => (int) ( $row['invoice_id'] ?? 0 ),
				'qty'        => (int) $row['qty'],
				'who'        => (string) ( $row['who'] ?? '' ),
				'date'       => (string) ( $row['date'] ?? '' ),
				'url'        => (string) ( $row['url'] ?? '' ),
			);
		}
		foreach ( $counts as $stay => $count ) {
			$counts[ $stay ]['on_invoice']  = 0;
			$counts[ $stay ]['on_invoices'] = array();
		}
		foreach ( $by as $stay => $list ) {
			usort(
				$list,
				static function ( $a, $b ) {
					return $a['invoice_id'] <=> $b['invoice_id'];
				}
			);
			$covered = max( 0, (int) ( $counts[ $stay ]['invoice'] ?? 0 ) ); // Already held by an order of an invoice (On hold).
			// First each On-hold order's fish come off the invoice THAT order pays (the count's invoice_of,
			// Reserve_Shop::with_invoices()), so the tag that stays names the customer who is still only on an
			// invoice — not the other one. What is left (an order whose invoice is not known) comes off the oldest
			// invoice first, as before.
			$of = isset( $counts[ $stay ]['invoice_of'] ) && is_array( $counts[ $stay ]['invoice_of'] ) ? $counts[ $stay ]['invoice_of'] : array();
			foreach ( $list as $i => $inv ) {
				$off              = min( $covered, $inv['qty'], max( 0, (int) ( $of[ $inv['invoice_id'] ] ?? 0 ) ) );
				$covered         -= $off;
				$list[ $i ]['qty'] -= $off;
			}
			$kept = array();
			foreach ( $list as $inv ) {
				$off         = min( $covered, $inv['qty'] );
				$covered    -= $off;
				$inv['qty'] -= $off;
				if ( $inv['qty'] > 0 ) {
					$kept[] = $inv;
				}
			}
			if ( ! isset( $counts[ $stay ] ) ) {
				$counts[ $stay ] = array(
					'qty'    => 0,
					'orders' => array(),
					'holds'  => array(),
				);
			}
			$counts[ $stay ]['on_invoice']  = (int) array_sum( array_column( $kept, 'qty' ) );
			$counts[ $stay ]['on_invoices'] = $kept;
		}
		return $counts;
	}

	/**
	 * A group's invoices not paid yet, every one with its own count, oldest
	 * invoice first — never cut down to the fish alive: a fish promised on
	 * two invoices, or an invoice for more fish than its group has left (a
	 * split, a loss), keeps every customer's tag, and over_text() says what
	 * is wrong. The badge and the counts still count each fish alive once
	 * (state()'s 'invoiced').
	 *
	 * @param array $stay on_invoices.
	 * @return array[] invoice_id, qty, who, date, url.
	 */
	public static function invoices_of( array $stay ) {
		$out = array();
		foreach ( (array) ( $stay['on_invoices'] ?? array() ) as $inv ) {
			$qty = is_array( $inv ) ? (int) ( $inv['qty'] ?? 0 ) : 0;
			if ( $qty <= 0 ) {
				continue;
			}
			$inv['qty'] = $qty;
			$out[]      = $inv;
		}
		return $out;
	}

	/**
	 * The fish of a group promised more than once: those its unpaid
	 * invoices hold beyond the fish alive that no order (or hold by hand)
	 * has — one fish on two customers' invoices, an invoice for 2 when 1 is
	 * left after a split or a loss, an invoiced fish a paid order took too.
	 * 0 when the invoices fit. A closed group has no fish alive, so every
	 * fish its invoices still hold is one too many.
	 *
	 * @param array $stay qty_live, status, reserved, on_invoices (or on_invoice).
	 * @return int
	 */
	public static function over_promised( array $stay ) {
		$live = 'closed' === (string) ( $stay['status'] ?? '' ) ? 0 : max( 0, (int) ( $stay['qty_live'] ?? 0 ) );
		$held = min( $live, max( 0, (int) ( $stay['reserved'] ?? 0 ) ) );
		$inv  = isset( $stay['on_invoices'] ) ? (int) array_sum( array_column( self::invoices_of( $stay ), 'qty' ) ) : max( 0, (int) ( $stay['on_invoice'] ?? 0 ) );
		return max( 0, $inv - ( $live - $held ) );
	}

	/**
	 * What a person reads when fish are promised more than once
	 * (over_promised()), over one group or a Board line's groups — '' when
	 * the invoices fit:
	 *
	 *   "More fish on invoices than are here: unpaid invoices hold 2 of
	 *    these fish, and only 1 here is not sold. If a fish moved to
	 *    another tank, change its invoice line to that tank's group. If it
	 *    died or was sold, take it off one invoice and tell that customer."
	 *
	 * @param array[] $stays Groups (qty_live, status, reserved, on_invoices).
	 * @return string
	 */
	public static function over_text( array $stays ) {
		$over = 0;
		$inv  = 0;
		$free = 0;
		foreach ( $stays as $stay ) {
			if ( ! is_array( $stay ) ) {
				continue;
			}
			$n = self::over_promised( $stay );
			if ( $n <= 0 ) {
				continue;
			}
			$live  = 'closed' === (string) ( $stay['status'] ?? '' ) ? 0 : max( 0, (int) ( $stay['qty_live'] ?? 0 ) );
			$over += $n;
			$inv  += (int) array_sum( array_column( self::invoices_of( $stay ), 'qty' ) );
			$free += $live - min( $live, max( 0, (int) ( $stay['reserved'] ?? 0 ) ) );
		}
		if ( $over <= 0 ) {
			return '';
		}
		$head = $free > 0
			/* translators: 1: fish on unpaid invoices, 2: fish here that no order holds */
			? sprintf( _n( 'More fish on invoices than are here: unpaid invoices hold %1$d of these fish, and only %2$d here is not sold.', 'More fish on invoices than are here: unpaid invoices hold %1$d of these fish, and only %2$d here are not sold.', $free, 'fishotel-misc-plugin' ), $inv, $free )
			/* translators: %d: fish on unpaid invoices */
			: sprintf( __( 'More fish on invoices than are here: unpaid invoices hold %d of these fish, and none is left here to fill them.', 'fishotel-misc-plugin' ), $inv );
		return $head . ' ' . __( 'If a fish moved to another tank, change its invoice line to that tank\'s group. If it died or was sold, take it off one invoice and tell that customer.', 'fishotel-misc-plugin' );
	}

	/**
	 * The short warning tag of a Board line whose fish are promised more
	 * than once: "1 more on invoices than here" (over_text() is its
	 * tooltip).
	 *
	 * @param int $over Fish promised too many.
	 * @return string
	 */
	public static function over_label( $over ) {
		/* translators: %d: fish promised on invoices beyond those here */
		return sprintf( __( '%d more on invoices than here', 'fishotel-misc-plugin' ), (int) $over );
	}

	/**
	 * A state badge's word and what it means in plain words, for the
	 * Board, the Fish groups tab, the product box and the phone — here,
	 * not in Admin, so the phone (loaded outside wp-admin) says them too.
	 * The key is state()'s: in_qt, cleared, ready, reserved, invoiced,
	 * closed (anything else reads as in_qt, as state() does).
	 *
	 * @param string $key state()['key'].
	 * @return array{label: string, help: string}
	 */
	public static function state_words( $key ) {
		switch ( (string) $key ) {
			case 'cleared':
				return array(
					'label' => __( 'finished QT', 'fishotel-misc-plugin' ),
					'help'  => __( 'Finished QT (quarantine): it is in a Clean Room tank, watched until its Ready to ship day. Not for sale before that day.', 'fishotel-misc-plugin' ),
				);
			case 'ready':
				return array(
					'label' => __( 'ready', 'fishotel-misc-plugin' ),
					'help'  => __( 'Ready: its Ready to ship day has come and it stands in a Clean Room tank. Its fish that nobody has bought or put on an invoice can be sold and shipped.', 'fishotel-misc-plugin' ),
				);
			case 'reserved':
				return array(
					'label' => __( 'reserved', 'fishotel-misc-plugin' ),
					'help'  => __( 'Every fish is reserved for a customer\'s order or held by hand. They stay in the tank until the order ships.', 'fishotel-misc-plugin' ),
				);
			case 'invoiced':
				return array(
					'label' => self::invoice_label(),
					'help'  => __( 'Every fish is on an invoice the customer has not paid yet. Once it is paid they show as RESERVED. If the invoice is cancelled (moved to the Trash) you are asked whether its fish go back for sale: the shop\'s stock changes only when you say yes.', 'fishotel-misc-plugin' ),
				);
			case 'closed':
				return array(
					'label' => __( 'closed', 'fishotel-misc-plugin' ),
					'help'  => __( 'No fish left in this group: all shipped, lost or moved on.', 'fishotel-misc-plugin' ),
				);
		}
		return array(
			'label' => __( 'in QT', 'fishotel-misc-plugin' ),
			'help'  => __( 'In QT (quarantine): in a Spa tank, being treated. It moves to a Clean Room tank when its quarantine is done.', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * What a FINISHED QT badge adds when the day is not on record (state()
	 * 'unrecorded'): "day not recorded", with what to do in its tooltip.
	 *
	 * @return array{label: string, help: string}
	 */
	public static function unrecorded_words() {
		return array(
			'label' => __( 'day not recorded', 'fishotel-misc-plugin' ),
			'help'  => __( 'This group is in a Clean Room tank, so it has finished QT, but the day it did is not on record. If you know it, set it with Finished QT… on the Fish groups tab (or Dates on the phone).', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * What a group still in QT whose ready day has come says beside its
	 * IN QT badge (late_in_spa()), and what to do.
	 *
	 * @return array{label: string, help: string}
	 */
	public static function late_words() {
		return array(
			'label' => __( 'Ready to ship day passed, still in the Spa', 'fishotel-misc-plugin' ),
			'help'  => __( 'Its Ready to ship day has come but it is still in the Spa (IN QT). Move it to a Clean Room tank once its quarantine is done, or change its Ready to ship day.', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The words of the ON INVOICE (UNPAID) badge — here, not in Admin, so
	 * the phone (Front_Desk, loaded outside wp-admin) can say them too.
	 *
	 * @return string
	 */
	public static function invoice_label() {
		return __( 'on invoice (unpaid)', 'fishotel-misc-plugin' );
	}

	/**
	 * What a group's tags say about its invoices not paid yet, one per
	 * invoice: "1 held for Maria Testwell's invoice (12/1/26), not paid
	 * yet", with the invoice's page to link (Admin::invoice_html(); the
	 * phone shows the words only). The date is the invoice's own (n/j/y,
	 * as its title says it).
	 *
	 * @param array $stay A group (or a line's stage_sum()) with on_invoices.
	 * @return array[] text, url.
	 */
	public static function invoice_texts( array $stay ) {
		$out = array();
		foreach ( self::invoices_of( $stay ) as $inv ) {
			$who   = '' !== trim( (string) ( $inv['who'] ?? '' ) ) ? trim( (string) $inv['who'] ) : __( 'a customer', 'fishotel-misc-plugin' );
			$date  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $inv['date'] ?? '' ) ) ? gmdate( 'n/j/y', (int) strtotime( $inv['date'] . ' 12:00:00 UTC' ) ) : '';
			$out[] = array(
				'text' => '' !== $date
					/* translators: 1: fish, 2: customer, 3: the invoice's date (12/1/26) */
					? sprintf( __( '%1$d held for %2$s\'s invoice (%3$s), not paid yet', 'fishotel-misc-plugin' ), (int) $inv['qty'], $who, $date )
					/* translators: 1: fish, 2: customer */
					: sprintf( __( '%1$d held for %2$s\'s invoice, not paid yet', 'fishotel-misc-plugin' ), (int) $inv['qty'], $who ),
				'url'  => (string) ( $inv['url'] ?? '' ),
			);
		}
		return $out;
	}

	/**
	 * What the phone's hand "Shipped" says when the group holds fish for
	 * an order: "2 of these are reserved for #1234 and will come off by
	 * themselves when it ships".
	 *
	 * @param int      $qty     Fish reserved.
	 * @param string[] $numbers Order numbers.
	 * @return string
	 */
	public static function sold_note( $qty, array $numbers ) {
		if ( (int) $qty <= 0 ) {
			return '';
		}
		$numbers = array_values( array_filter( array_map( 'strval', $numbers ), 'strlen' ) );
		$list    = Feeding::sentence_list(
			array_map(
				static function ( $n ) {
					return '#' . $n;
				},
				$numbers
			)
		);
		if ( '' === $list ) {
			/* translators: %d: fish reserved */
			return sprintf( _n( '%d of these is reserved for an order and will come off by itself when it ships.', '%d of these are reserved for an order and will come off by themselves when it ships.', (int) $qty, 'fishotel-misc-plugin' ), (int) $qty );
		}
		/* translators: 1: fish reserved, 2: order numbers */
		if ( count( $numbers ) > 1 ) {
			/* translators: 1: fish reserved, 2: order numbers */
			return sprintf( _n( '%1$d of these is reserved for %2$s and will come off by itself when they ship.', '%1$d of these are reserved for %2$s and will come off by themselves when they ship.', (int) $qty, 'fishotel-misc-plugin' ), (int) $qty, $list );
		}
		/* translators: 1: fish reserved, 2: order number */
		return sprintf( _n( '%1$d of these is reserved for %2$s and will come off by itself when it ships.', '%1$d of these are reserved for %2$s and will come off by themselves when it ships.', (int) $qty, 'fishotel-misc-plugin' ), (int) $qty, $list );
	}

	/**
	 * The fish of a group held by hand.
	 *
	 * @param array[] $holds Holds (qty).
	 * @return int
	 */
	public static function hand_total( array $holds ) {
		$n = 0;
		foreach ( $holds as $hold ) {
			$n += is_array( $hold ) ? max( 0, (int) ( $hold['qty'] ?? 0 ) ) : 0;
		}
		return $n;
	}

	/**
	 * What the phone's hand "Shipped" says when fish of the group are held
	 * by hand — they never come off by themselves: "2 of these are held by
	 * hand for Mike S. — tick below if these are theirs, and the hold goes
	 * down by them." ('' for none; the tick is the same step).
	 *
	 * @param array[] $holds Holds (who, qty).
	 * @return string
	 */
	public static function hand_note( array $holds ) {
		$qty = self::hand_total( $holds );
		if ( $qty <= 0 ) {
			return '';
		}
		$who = Feeding::sentence_list( array_values( array_unique( array_filter( array_map( static function ( $h ) { return is_array( $h ) ? trim( (string) ( $h['who'] ?? '' ) ) : ''; }, $holds ), 'strlen' ) ) ) );
		/* translators: 1: fish held, 2: who for */
		return Holds::sentence( sprintf( _n( '%1$d of these is held by hand for %2$s — tick below if it is theirs, and the hold goes down by it', '%1$d of these are held by hand for %2$s — tick below if these are theirs, and the hold goes down by them', $qty, 'fishotel-misc-plugin' ), $qty, $who ) );
	}

	/**
	 * A shipped event in the owner's word: "Shipped · order #1234 (2
	 * fish)" — '' for an event that is no order's.
	 *
	 * @param array $event type, qty, note.
	 * @return string
	 */
	public static function event_text( array $event ) {
		$order = 'sold' === (string) ( $event['type'] ?? '' ) ? self::parse_note( $event['note'] ?? '' ) : null;
		if ( null === $order ) {
			return '';
		}
		$qty = (int) ( $event['qty'] ?? 0 );
		if ( $qty < 0 ) {
			/* translators: 1: order number, 2: fish */
			return sprintf( _n( 'Back in the tank · order #%1$d (%2$d fish)', 'Back in the tank · order #%1$d (%2$d fish)', abs( $qty ), 'fishotel-misc-plugin' ), $order['order_id'], abs( $qty ) );
		}
		/* translators: 1: order number, 2: fish */
		return sprintf( _n( 'Shipped · order #%1$d (%2$d fish)', 'Shipped · order #%1$d (%2$d fish)', $qty, 'fishotel-misc-plugin' ), $order['order_id'], $qty );
	}

	/**
	 * The rest of a shipped event's line once its chip says "Shipped" /
	 * "Back in the tank": "order #1234 (2 fish)".
	 *
	 * @param array $event type, qty, note.
	 * @return string
	 */
	public static function event_detail( array $event ) {
		$order = 'sold' === (string) ( $event['type'] ?? '' ) ? self::parse_note( $event['note'] ?? '' ) : null;
		if ( null === $order ) {
			return '';
		}
		$qty = abs( (int) ( $event['qty'] ?? 0 ) );
		/* translators: 1: order number, 2: fish */
		return sprintf( _n( 'order #%1$d (%2$d fish)', 'order #%1$d (%2$d fish)', $qty, 'fishotel-misc-plugin' ), $order['order_id'], $qty );
	}

	/**
	 * The word on an event's type chip: "Shipped" for a fish taken out by
	 * its order, "Back in the tank" for one put back — '' for any other
	 * event (its own type is shown).
	 *
	 * @param array $event type, qty, note.
	 * @return string
	 */
	public static function type_label( array $event ) {
		if ( 'sold' !== (string) ( $event['type'] ?? '' ) || null === self::parse_note( $event['note'] ?? '' ) ) {
			return '';
		}
		return (int) ( $event['qty'] ?? 0 ) < 0 ? __( 'Back in the tank', 'fishotel-misc-plugin' ) : __( 'Shipped', 'fishotel-misc-plugin' );
	}

	/**
	 * The stock warning in plain words — '' when the shop and the tanks
	 * agree (or the shop does not count it). The tanks' side is every fish
	 * alive that nothing holds: not reserved for an order or by hand, not
	 * on an invoice waiting to be paid (those are at 0 on the shop on
	 * purpose). Fish not for sale yet count too (the shop may sell them
	 * ahead), and are said apart. When the tanks have more, a fish logged
	 * as this one until it is identified is named as a likely reason.
	 *
	 *   "The shop has 1 more for sale than the tanks can cover (shop stock
	 *    2, fish in the tanks not sold or on an invoice 1). Check the stock
	 *    on the product."
	 *   "The tanks have 1 more than the shop has for sale (shop stock 3,
	 *    fish in the tanks not sold or on an invoice 4). 1 of them still
	 *    needs identifying and may be a different fish — identify it, or
	 *    check the stock on the product."
	 *
	 * Only fish standing in a Clean Room tank are counted: fish still in
	 * quarantine are not for sale, so the line never asks to raise the
	 * stock for them. When the shop sells more than the Clean Room tanks
	 * can cover, the fish in quarantine are named as not counted.
	 *
	 * @param int|null $stock      The shop's stock (null = not tracked).
	 * @param int      $ready      Fish in Clean Room tanks, ready, that nothing holds.
	 * @param int      $later      Fish in Clean Room tanks that nothing holds, their Ready to ship day not come.
	 * @param int      $unknown    Of those, fish that still need identifying.
	 * @param int      $quarantine Fish that nothing holds still in quarantine (or in a tank of no known room): not counted.
	 * @return string
	 */
	public static function stock_text( $stock, $ready, $later = 0, $unknown = 0, $quarantine = 0 ) {
		$ready      = max( 0, (int) $ready );
		$later      = max( 0, (int) $later );
		$unknown    = max( 0, (int) $unknown );
		$quarantine = max( 0, (int) $quarantine );
		$tanks      = $ready + $later;
		if ( null === $stock || (int) $stock === $tanks ) {
			return '';
		}
		$stock = (int) $stock;
		if ( $stock > $tanks ) {
			/* translators: 1: how many more the shop sells, 2: shop stock, 3: fish in the tanks nothing holds */
			$text = sprintf( __( 'The shop has %1$d more for sale than the tanks can cover (shop stock %2$d; fish in the tanks that are neither reserved nor on an invoice: %3$d', 'fishotel-misc-plugin' ), $stock - $tanks, $stock, $tanks );
		} else {
			/* translators: 1: how many more the tanks have, 2: shop stock, 3: fish in the tanks nothing holds */
			$text = sprintf( __( 'The tanks have %1$d more than the shop has for sale (shop stock %2$d; fish in the tanks that are neither reserved nor on an invoice: %3$d', 'fishotel-misc-plugin' ), $tanks - $stock, $stock, $tanks );
		}
		if ( $later > 0 && 0 === $ready ) {
			$text .= __( ', none of them ready yet', 'fishotel-misc-plugin' );
		} elseif ( $later > 0 ) {
			/* translators: %d: fish not for sale yet */
			$text .= sprintf( __( ', %d of them not ready yet', 'fishotel-misc-plugin' ), $later );
		}
		if ( $stock > $tanks && $quarantine > 0 ) {
			/* translators: %d: fish still in quarantine */
			$text .= sprintf( _n( '; %d more is still in quarantine and is not counted — fish in quarantine are not for sale', '; %d more are still in quarantine and are not counted — fish in quarantine are not for sale', $quarantine, 'fishotel-misc-plugin' ), $quarantine );
		}
		$text .= ').';
		if ( $stock < $tanks && $unknown > 0 ) {
			/* translators: %d: fish that still need identifying */
			return $text . ' ' . sprintf( _n( '%d of them still needs identifying and may be a different fish — identify it (Fish groups tab or the phone), or set the stock on the product to match.', '%d of them still need identifying and may be different fish — identify them (Fish groups tab or the phone), or set the stock on the product to match.', $unknown, 'fishotel-misc-plugin' ), $unknown );
		}
		if ( $stock > $tanks && $quarantine >= $stock - $tanks ) {
			// The fish in quarantine would cover it: sold ahead (on purpose, or by mistake) — never an order to undo it.
			return $text . ' ' . __( 'If you put this fish on sale ahead on purpose, leave it: nothing needs doing. If not, lower the stock on the product to match.', 'fishotel-misc-plugin' );
		}
		if ( $stock > $tanks ) {
			return $text . ' ' . __( 'Lower the stock on the product to match, or check that every fish of this kind is logged in its tank under this product.', 'fishotel-misc-plugin' );
		}
		return $text . ' ' . __( 'If these fish are for sale, raise the stock on the product to match; if some died or left, log that on the Board or the phone.', 'fishotel-misc-plugin' );
	}

	/**
	 * Where the shop's stock and the tanks disagree — a warning only, the
	 * shop's stock is never written: each stock row (a product counted as a
	 * whole, or one size of it) against the fish alive in its open groups
	 * STANDING IN A CLEAN ROOM TANK that nothing holds (no open order, no
	 * hold by hand, no invoice waiting to be paid: the counts' on_invoice,
	 * with_invoice_holds()): ready, and not ready yet.
	 *
	 * Fish still in quarantine (a Spa tank, a temporary quarantine tank,
	 * or a tank of no known room) are left out of the comparison: they are
	 * not for sale, so no line ever asks to raise the shop's stock for
	 * them — a product whose only fish are in quarantine gets no line at
	 * all while the shop sells none.
	 *
	 * Each row says its 'kind': 'over' — the shop has more for sale than
	 * the tanks can cover, a fish that could be sold twice (or sold while
	 * it is still in quarantine) — or 'under'. stock_lines() puts the
	 * 'over' rows first and never cuts one off.
	 *
	 * @param array[] $stock  Rows: product_id, size_slug ('' = the product as a whole), label, stock (null = not tracked).
	 * @param array[] $stays  Groups (id, product_id, size_slug, qty_live, status, sale_ready, needs_id, stand_area / area).
	 * With $whole_row (the switch "a loss lowers the shop's stock" is on,
	 * Loss_Stock::cover()): a promise a group holds beyond its own fish —
	 * an order or a hold by hand whose fish died, as well as an invoice —
	 * comes off the free fish elsewhere, and the product's own row leaves
	 * out the groups of a size that counts its own stock.
	 *
	 * @param array   $counts Held: stay id => { qty, on_invoice }.
	 * @param bool    $whole_row Count as Loss_Stock does (see above).
	 * @return array[] The rows that differ, each with kind, free (ready + later), ready, later, quarantine and text.
	 */
	public static function stock_warnings( array $stock, array $stays, array $counts, $whole_row = false ) {
		$out  = array();
		$own  = array(); // product id => size slug => true: the sizes that count their own stock.
		foreach ( $stock as $row ) {
			if ( is_array( $row ) && '' !== (string) ( $row['size_slug'] ?? '' ) ) {
				$own[ (int) ( $row['product_id'] ?? 0 ) ][ Sizes::slug( (string) $row['size_slug'] ) ] = true;
			}
		}
		foreach ( $stock as $row ) {
			if ( ! is_array( $row ) || null === ( $row['stock'] ?? null ) ) {
				continue;
			}
			$ready      = 0;
			$later      = 0;
			$unknown    = 0;
			$quarantine = 0;
			$extra      = 0; // Fish invoices hold beyond their own group (a split, a loss, one fish on two invoices).
			foreach ( $stays as $stay ) {
				if ( ! is_array( $stay ) || (int) ( $stay['product_id'] ?? 0 ) !== (int) $row['product_id'] ) {
					continue;
				}
				if ( '' !== (string) ( $row['size_slug'] ?? '' ) && Sizes::slug( (string) ( $stay['size_slug'] ?? '' ) ) !== Sizes::slug( (string) $row['size_slug'] ) ) {
					continue;
				}
				$slug = Sizes::slug( (string) ( $stay['size_slug'] ?? '' ) );
				if ( $whole_row && '' === (string) ( $row['size_slug'] ?? '' ) && '' !== $slug && isset( $own[ (int) $row['product_id'] ][ $slug ] ) ) {
					continue; // Counted on its size's own row.
				}
				$closed  = 'closed' === (string) ( $stay['status'] ?? '' );
				$avail   = $closed ? 0 : self::free( $stay, $counts );
				$on_inv  = max( 0, (int) ( $counts[ (int) ( $stay['id'] ?? 0 ) ]['on_invoice'] ?? 0 ) );
				$extra  += max( 0, $on_inv - $avail );
				if ( $whole_row ) {
					// An order or a hold by hand asking for more than the group has left: from the fish free elsewhere.
					$extra += max( 0, (int) ( $counts[ (int) ( $stay['id'] ?? 0 ) ]['qty'] ?? 0 ) - ( $closed ? 0 : max( 0, (int) ( $stay['qty_live'] ?? 0 ) ) ) );
				}
				if ( $closed ) {
					continue;
				}
				$free = max( 0, $avail - $on_inv );
				if ( 'clean' !== self::where( $stay ) ) {
					$quarantine += $free; // Not for sale: never part of "the tanks have more — raise the stock".
					continue;
				}
				if ( ! empty( $stay['sale_ready'] ) ) {
					$ready += $free;
				} else {
					$later += $free;
				}
				if ( ! empty( $stay['needs_id'] ) ) {
					$unknown += $free;
				}
			}
			// What an invoice holds beyond its own group is a promise on this fish all the same: it comes off the
			// fish free elsewhere (ready first), so the box never says "raise the stock" over another customer's fish.
			$off    = min( $ready, $extra );
			$ready -= $off;
			$later -= min( $later, $extra - $off );
			$text   = self::stock_text( (int) $row['stock'], $ready, $later, $unknown, $quarantine );
			if ( '' !== $text ) {
				$out[] = array_merge(
					$row,
					array(
						'kind'       => (int) $row['stock'] > $ready + $later ? 'over' : 'under',
						'free'       => $ready + $later,
						'ready'      => $ready,
						'later'      => $later,
						'quarantine' => $quarantine,
						'text'       => $text,
					)
				);
			}
		}
		return $out;
	}

	/**
	 * The stock notes of the products some groups belong to (pure): what a
	 * filtered list shows of the notes worked out from every open group.
	 *
	 * @param array[] $warnings stock_warnings() of every open group.
	 * @param array[] $shown    The groups listed (product_id).
	 * @return array[]
	 */
	public static function stock_notes_for( array $warnings, array $shown ) {
		$products = array();
		foreach ( $shown as $stay ) {
			if ( is_array( $stay ) && (int) ( $stay['product_id'] ?? 0 ) > 0 ) {
				$products[ (int) $stay['product_id'] ] = true;
			}
		}
		$out = array();
		foreach ( $warnings as $row ) {
			if ( is_array( $row ) && isset( $products[ (int) ( $row['product_id'] ?? 0 ) ] ) ) {
				$out[] = $row;
			}
		}
		return $out;
	}

	/**
	 * The stock notes as a screen lists them (pure): the "could be sold
	 * twice" rows first (kind 'over': the shop has more for sale than the
	 * tanks can cover) — every one of them, whatever the limit — then the
	 * others while there is room, and how many are not shown, in words.
	 *
	 * @param array[] $warnings stock_warnings().
	 * @param int     $limit    How many lines the screen has room for.
	 * @return array{shown: array[], more: int, more_text: string}
	 */
	public static function stock_lines( array $warnings, $limit = 12 ) {
		$over  = array();
		$under = array();
		foreach ( $warnings as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			if ( 'over' === (string) ( $row['kind'] ?? '' ) ) {
				$over[] = $row;
			} else {
				$under[] = $row;
			}
		}
		$room  = max( 0, (int) $limit - count( $over ) );
		$shown = array_merge( $over, array_slice( $under, 0, $room ) );
		$more  = count( $under ) - min( count( $under ), $room );
		return array(
			'shown'     => $shown,
			'more'      => $more,
			'more_text' => $more > 0
				/* translators: %d: lines not shown */
				? sprintf( _n( 'And %d more line like these is not shown: the tanks have more of a fish than the shop has for sale. Open that fish\'s product to read it (its Systems box).', 'And %d more lines like these are not shown: the tanks have more of a fish than the shop has for sale. Open a fish\'s product to read its line (its Systems box).', $more, 'fishotel-misc-plugin' ), $more )
				: '',
		);
	}

	/**
	 * The head of the not-found list: "Could not find a tank for 4 fish
	 * that shipped".
	 *
	 * @param int $fish Fish.
	 * @return string
	 */
	public static function lost_text( $fish ) {
		/* translators: %d: fish */
		return sprintf( _n( 'Could not find a tank for %d fish that shipped', 'Could not find a tank for %d fish that shipped', (int) $fish, 'fishotel-misc-plugin' ), (int) $fish );
	}

	/**
	 * The tick in Settings.
	 *
	 * @return array{label: string, text: string}
	 */
	public static function setting_text() {
		return array(
			'label' => __( 'Reserve sold fish in their tank and take them out when the order ships', 'fishotel-misc-plugin' ),
			'text'  => __( 'When a customer\'s order comes in, each fish is reserved in the tank it will come out of, and on its ship day the To do tab lists which tank to pull it from. When the order ships, the fish comes off that tank\'s count by itself — nothing to log by hand.', 'fishotel-misc-plugin' ),
		);
	}
}
