<?php
/**
 * Line dates — the edge of Line_Dates: reads the records an invoice
 * line's quarantine days come from, for ONE order or ONE invoice product
 * at a time, and hands back each line's answer. Only
 * Clean_Room::order_dates() / invoice_dates() call it, and only while
 * "Show real quarantine dates on fish pages" is ticked.
 *
 *   an order   its lines as the reservation reads them
 *              (Reserve_Shop::facts(): the shop's lines, the Invoices
 *              link, ShipTracker's shipments), the invoice's own fish
 *              lines only; then the groups they are in, in ONE read
 *              (Store::stays_by_ids()), the tanks, the groups' moves, the
 *              buildings (which plan each group follows, for its planned
 *              Finished QT day), the origins of their fish orders (only
 *              that one column, and only while the owner's setting shows
 *              it) and — only when a line has left — the events that took
 *              its fish out. About eight to ten queries, whatever the
 *              number of lines.
 *   an invoice not bought yet: the Invoices section's lines
 *              (fishotel_invoices_lines_for_product()) paired with the
 *              product's `_fh_invoice_lines` JSON rows, then the same
 *              reads of the groups (no events). Bought (the theme's
 *              `_fh_invoice_order_id` / `_fh_invoice_pending_order_id`
 *              names a live order): the answers of THAT order's own
 *              lines, row by row — the owner's picks, splits and
 *              shipments are on the order, never on the invoice.
 *
 * Worked out each time it is asked (once per order / invoice and
 * request): a changed date, a swap, a death or a refund shows on the
 * next page view, with nothing stored that could go stale. It never
 * writes and never reserves anything (no Reserve_Shop::ensure() /
 * process() from a customer's page).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Line_Dates_Shop
 */
class Line_Dates_Shop {

	/**
	 * Order statuses (without "wc-") whose lines get no dates.
	 *
	 * @var string[]
	 */
	const NO_DATES = array( 'cancelled', 'refunded', 'failed', 'checkout-draft', 'draft', 'auto-draft', 'trash' );

	/**
	 * The order line kinds that are an invoice's own fish (Lost Fish
	 * Orders::lines()): a fish line of its own, a fish of an invoice kept
	 * as one line.
	 *
	 * @var string[]
	 */
	const TYPES = array( 'invoice_fish', 'invoice_line' );

	/**
	 * The invoice product's meta the theme reads its lines from.
	 *
	 * @var string
	 */
	const JSON_META = '_fh_invoice_lines';

	/**
	 * The theme's marks (FisHotel_Invoice_Lines): on the invoice product,
	 * the order that bought it and the unpaid order paying for it; on an
	 * order line, the invoice it came from and "a fish line of its own".
	 */
	const ORDER_META   = '_fh_invoice_order_id';
	const PENDING_META = '_fh_invoice_pending_order_id';
	const PRODUCT_META = '_fh_invoice_product_id';
	const FISH_META    = '_fh_invoice_fish';

	/**
	 * Order statuses (without "wc-") after which an invoice is for sale
	 * again: its page goes back to the groups it was built from.
	 *
	 * @var string[]
	 */
	const FOR_SALE_AGAIN = array( 'cancelled', 'failed', 'trash', 'checkout-draft', 'draft', 'auto-draft' );

	/**
	 * A store to use instead of the real one (the tests' stand-in).
	 *
	 * @var object|null
	 */
	public static $store = null;

	/**
	 * What this request already worked out: order id / invoice product
	 * id => answers.
	 *
	 * @var array{order: array, invoice: array}
	 */
	private static $memo = array(
		'order'   => array(),
		'invoice' => array(),
	);

	/**
	 * Forget what this request worked out (the tests, between steps).
	 */
	public static function reset() {
		self::$memo = array(
			'order'   => array(),
			'invoice' => array(),
		);
	}

	/**
	 * The store to read from.
	 *
	 * @return object
	 */
	private static function store() {
		return null !== self::$store ? self::$store : new Store();
	}

	/**
	 * The answers for an order's invoice fish lines.
	 *
	 * @param int   $order_id Order id.
	 * @param array $settings Settings::get().
	 * @return array|null Key ("<item>" / "<item>:<n>") => Line_Dates::answer(); null on an error.
	 */
	public static function order_dates( $order_id, array $settings ) {
		$order_id = (int) $order_id;
		if ( array_key_exists( $order_id, self::$memo['order'] ) ) {
			return self::$memo['order'][ $order_id ];
		}
		try {
			$out = self::read_order( $order_id, $settings );
		} catch ( \Throwable $e ) {
			$out = null;
		}
		self::$memo['order'][ $order_id ] = $out;
		return $out;
	}

	/**
	 * The answers for an invoice product's fish lines.
	 *
	 * @param int   $product_id The invoice's product.
	 * @param array $settings   Settings::get().
	 * @return array|null Raw JSON index => Line_Dates::answer(); null on an error.
	 */
	public static function invoice_dates( $product_id, array $settings ) {
		$product_id = (int) $product_id;
		if ( array_key_exists( $product_id, self::$memo['invoice'] ) ) {
			return self::$memo['invoice'][ $product_id ];
		}
		try {
			$out = self::read_invoice( $product_id, $settings );
		} catch ( \Throwable $e ) {
			$out = null;
		}
		self::$memo['invoice'][ $product_id ] = $out;
		return $out;
	}

	/**
	 * An order's lines → their answers.
	 *
	 * @param int   $order_id Order id.
	 * @param array $settings Settings.
	 * @return array
	 */
	private static function read_order( $order_id, array $settings ) {
		if ( $order_id <= 0 || ! function_exists( 'wc_get_order' ) ) {
			return array();
		}
		$order = wc_get_order( $order_id );
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_status' ) || ! method_exists( $order, 'get_meta' ) ) {
			return array();
		}
		if ( in_array( Feeding::status( $order->get_status() ), self::NO_DATES, true ) ) {
			return array();
		}
		$wrapper = $order->get_meta( Ship_Lines::META_WRAPPER );
		if ( is_scalar( $wrapper ) && '1' === trim( (string) $wrapper ) ) {
			return array(); // A combined box: its lines are copies of the orders in it, which answer for them.
		}
		if ( ! Ship_Lines::load_readers() ) {
			return array();
		}
		$facts = self::facts( $order, $order_id );
		if ( ! is_array( $facts ) ) {
			return array();
		}

		$delivery = (string) ( $facts['delivery'] ?? '' );
		$lines    = array();
		foreach ( (array) ( $facts['lines'] ?? array() ) as $line ) {
			if ( ! is_array( $line ) || ! in_array( (string) ( $line['type'] ?? '' ), self::TYPES, true ) ) {
				continue;
			}
			$key    = Line_Dates::key( (string) ( $line['ref'] ?? '' ) );
			$groups = '' !== $key ? Line_Dates::groups( $line ) : array();
			if ( ! $groups ) {
				continue;
			}
			$lines[ $key ] = array(
				'name'     => (string) ( $line['name'] ?? '' ),
				'groups'   => $groups,
				'linked'   => ! Line_Dates::held_whole( $line ),
				'fish'     => isset( $line['link'] ) && is_array( $line['link'] ) ? $line['link'] : array(),
				'left'     => Reserve::left( (array) ( $facts['signals'] ?? array() ), (int) ( $line['item_id'] ?? 0 ) ),
				'note'     => Reserve::note( $order_id, (string) $line['ref'] ),
				'delivery' => $delivery,
			);
		}
		return self::answers( $lines, $settings );
	}

	/**
	 * Reserve_Shop::facts() of one order with its ShipTracker shipments
	 * read ONCE (facts() asks for them twice: the shop's rows and the
	 * signals), then let go.
	 *
	 * @param object $order    Order.
	 * @param int    $order_id Its id.
	 * @return array|null
	 */
	private static function facts( $order, $order_id ) {
		$reader = '\\FisHotel\\Misc\\Sections\\Lost_Fish\\Orders';
		$primed = array();
		if ( class_exists( $reader, false ) && method_exists( $reader, 'prime_shipments' ) && method_exists( $reader, 'unprime' )
			&& $reader::shipments_available() ) {
			$rows   = \FST_Shipment::get_by_order( $order_id );
			$primed = (array) $reader::prime_shipments( array( $order_id => is_array( $rows ) ? $rows : array() ) );
		}
		try {
			return Reserve_Shop::facts( $order );
		} finally {
			if ( $primed ) {
				$reader::unprime( $primed );
			}
		}
	}

	/**
	 * The live order an invoice product was bought by (or is being paid
	 * by): the theme's `_fh_invoice_order_id`, else its
	 * `_fh_invoice_pending_order_id` — when that order is still there and
	 * not cancelled or failed (the invoice is then for sale again).
	 *
	 * @param int $product_id The invoice's product.
	 * @return int Order id; 0 = not bought.
	 */
	private static function bought_by( $product_id ) {
		if ( ! function_exists( 'get_post_meta' ) || ! function_exists( 'wc_get_order' ) ) {
			return 0;
		}
		foreach ( array( self::ORDER_META, self::PENDING_META ) as $meta ) {
			$id = (int) get_post_meta( $product_id, $meta, true );
			if ( $id <= 0 ) {
				continue;
			}
			$order = wc_get_order( $id );
			if ( is_object( $order ) && method_exists( $order, 'get_status' ) && ! in_array( Feeding::status( $order->get_status() ), self::FOR_SALE_AGAIN, true ) ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * A bought invoice's rows → the answers of its order's own lines: the
	 * k-th fish row of the invoice is the k-th fish line the theme wrote
	 * onto the order for it (Line_Dates::match_order(), names checked).
	 *
	 * @param int   $product_id The invoice's product.
	 * @param int   $order_id   The order that bought it.
	 * @param array $settings   Settings.
	 * @return array Raw JSON index => Line_Dates::answer().
	 */
	private static function from_order( $product_id, $order_id, array $settings ) {
		$rows = Line_Dates::raw_fish( get_post_meta( $product_id, self::JSON_META, true ) );
		if ( ! $rows ) {
			return array();
		}
		$answers = self::order_dates( $order_id, $settings );
		if ( ! $answers ) {
			return array();
		}
		$order = wc_get_order( $order_id );
		$lines = array();
		foreach ( is_object( $order ) && method_exists( $order, 'get_items' ) ? $order->get_items( 'line_item' ) : array() as $item ) {
			if ( ! is_object( $item ) || (int) $item->get_meta( self::PRODUCT_META ) !== (int) $product_id ) {
				continue;
			}
			$id = (int) $item->get_id();
			if ( '' !== (string) $item->get_meta( self::FISH_META ) ) {
				$lines[] = array(
					'key'  => (string) $id,
					'name' => (string) $item->get_name(),
				);
				continue;
			}
			foreach ( Line_Dates::raw_fish( $item->get_meta( self::JSON_META ) ) as $n => $name ) {
				$lines[] = array(
					'key'  => $id . ':' . $n,
					'name' => $name,
				);
			}
		}
		$out = array();
		foreach ( Line_Dates::match_order( $rows, $lines ) as $n => $key ) {
			if ( isset( $answers[ $key ] ) ) {
				$out[ $n ] = $answers[ $key ];
			}
		}
		return $out;
	}

	/**
	 * An invoice product's lines → their answers.
	 *
	 * @param int   $product_id The invoice's product.
	 * @param array $settings   Settings.
	 * @return array
	 */
	private static function read_invoice( $product_id, array $settings ) {
		if ( $product_id <= 0 ) {
			return array();
		}
		$bought = self::bought_by( $product_id );
		if ( $bought > 0 ) {
			// Bought: the owner's picks, splits and shipments live on the order, never on the invoice.
			return self::from_order( $product_id, $bought, $settings );
		}
		if ( ! function_exists( 'fishotel_invoices_lines_for_product' ) ) {
			return array();
		}
		$contract = fishotel_invoices_lines_for_product( $product_id );
		if ( ! is_array( $contract ) || ! $contract ) {
			return array(); // Not an invoice, or the Invoices section is switched off.
		}
		$json  = function_exists( 'get_post_meta' ) ? get_post_meta( $product_id, self::JSON_META, true ) : '';
		$lines = array();
		foreach ( Line_Dates::pair( $json, $contract ) as $index => $pair ) {
			$line   = $pair['line'];
			$groups = Line_Dates::groups(
				array(
					'qty'  => max( 1, (int) ( $line['qty'] ?? 1 ) ),
					'held' => array(),
					'link' => array( 'stay_id' => (int) ( $line['stay_id'] ?? 0 ) ),
				)
			);
			if ( $groups ) {
				$lines[ (int) $index ] = array(
					'name'     => $pair['name'], // As the JSON has it: Line_Dates::name() reads it as the theme does.
					'groups'   => $groups,
					'linked'   => true,
					'fish'     => array( 'product_id' => (int) ( $line['product_id'] ?? 0 ) ),
					'left'     => false,
					'note'     => '',
					'delivery' => '',
				);
			}
		}
		return self::answers( $lines, $settings );
	}

	/**
	 * Lines with their groups → their answers: the groups read once for
	 * all of them.
	 *
	 * @param array $lines    Key => { name, groups (stay id => fish), linked, fish (the line's link: the
	 *                        fish it was built for), left, note, delivery }.
	 * @param array $settings Settings.
	 * @return array Key => Line_Dates::answer() (a line with nothing to say is left out).
	 */
	private static function answers( array $lines, array $settings ) {
		if ( ! $lines ) {
			return array();
		}
		$ids = array();
		foreach ( $lines as $line ) {
			foreach ( array_keys( $line['groups'] ) as $id ) {
				$ids[ (int) $id ] = (int) $id;
			}
		}
		$ids   = array_values( $ids );
		$store = self::store();
		$today = Clean_Room::today();
		$tz    = Clean_Room::timezone();
		$stays = (array) $store->stays_by_ids( $ids, $today, $settings );
		if ( ! $stays ) {
			return array();
		}
		$tanks = (array) $store->tanks();
		$areas = array();
		foreach ( $tanks as $tank ) {
			if ( is_array( $tank ) && isset( $tank['id'] ) ) {
				$areas[ (int) $tank['id'] ] = (string) ( $tank['building']['area'] ?? '' );
			}
		}
		$clean = array();
		foreach ( Feeding::clean_stays( array_values( $stays ), $tanks ) as $stay ) {
			$clean[ (int) $stay['id'] ] = true;
		}
		$moves = array();
		foreach ( (array) $store->move_events( array_keys( $stays ) ) as $event ) {
			$moves[ (int) ( $event['stay_id'] ?? 0 ) ][] = $event;
		}
		$relaid = Public_Store::relaid( $tanks );
		$plan   = self::plan_context( $store, $tanks );
		// Where the fish came from: the fish orders' "Origin", one column read once — only while the
		// owner shows it (Clean Room settings), else never read at all.
		$origins = array();
		if ( ! array_key_exists( Line_Dates::ORIGIN_SETTING, $settings ) || ! empty( $settings[ Line_Dates::ORIGIN_SETTING ] ) ) {
			$origins = (array) $store->stay_origins( array_keys( $stays ) );
		}
		$left   = false;
		foreach ( $lines as $line ) {
			$left = $left || ! empty( $line['left'] );
		}
		$sold  = $left ? self::sold_days( (array) $store->order_events( array_keys( $stays ) ), $tz ) : array();
		$notes = $left ? self::sale_notes( (array) $store->sale_note_events( array_keys( $stays ) ), $tz ) : array();

		$days     = Public_Facts::days();
		$now      = time();
		$moments  = array();
		$products = array();
		foreach ( $stays as $stay ) {
			if ( (int) ( $stay['product_id'] ?? 0 ) > 0 ) {
				$products[ (int) $stay['product_id'] ] = (int) $stay['product_id'];
			}
		}
		if ( $products && function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', array_values( $products ) ); // One read for every fish's Coming Soon moment.
		}
		$out = array();
		foreach ( $lines as $key => $line ) {
			$answers = array();
			$places  = array();
			foreach ( $line['groups'] as $id => $fish ) {
				$stay = $stays[ (int) $id ] ?? null;
				if ( ! is_array( $stay ) ) {
					$answers[] = null;
					continue;
				}
				if ( ! empty( $line['linked'] ) && empty( $line['left'] ) && (int) ( $stay['qty_live'] ?? 0 ) < (int) $fish ) {
					$answers[] = null; // Only linked, and the group has fewer fish than the line: not all of them are there.
					continue;
				}
				if ( ! Line_Dates::same_fish( (array) ( $line['fish'] ?? array() ), $stay ) ) {
					$answers[] = null; // Re-identified as another fish since the line was linked to it.
					continue;
				}
				$product = (int) ( $stay['product_id'] ?? 0 );
				if ( $product > 0 && ! isset( $moments[ $product ] ) ) {
					$moments[ $product ] = function_exists( 'get_post_meta' ) ? (int) get_post_meta( $product, Public_Facts::RELEASE_META, true ) : 0;
				}
				$moment  = $product > 0 ? $moments[ $product ] : 0;
				$cleared = Public_Facts::is_day( $stay['cleared_date'] ?? null ) ? (string) $stay['cleared_date'] : '';
				$own     = (array) ( $moves[ (int) $id ] ?? array() );
				$tidy    = isset( $clean[ (int) $id ] );
				$places[] = array( (string) ( $stay['checkin_date'] ?? '' ), count( $places ), $origins[ (int) $id ] ?? '' );
				$sold_on = (string) ( $sold[ (string) $line['note'] ][ (int) $id ] ?? '' );
				// A line that has left: the plan its group followed and its sale day as they stood the day
				// its fish went (the tank it was in then, the sale-day notes written by then).
				$then    = ! empty( $line['left'] ) && Public_Facts::is_day( $sold_on );
				$tank_id = $then ? self::tank_on( $own, $sold_on, $tz, (int) ( $stay['tank_id'] ?? 0 ) ) : (int) ( $stay['tank_id'] ?? 0 );
				$more    = $then ? array( 'sale_then' => self::sale_on( (array) ( $notes[ (int) $id ] ?? array() ), $sold_on, $stay ) ) : array();
				$answers[] = Line_Dates::group(
					$stay,
					$more + array(
						'today'      => $today,
						'days'       => $days,
						'clean'      => $tidy,
						'stayed'     => $tidy && '' !== $cleared && Public_Facts::stayed_clean( $cleared, $own, $areas, $tz ),
						'relaid'     => '' !== $cleared && Public_Facts::relaid_since( $cleared, $own, $relaid, $tz ),
						'cs'         => $moment > $now,
						'moment_day' => $moment > $now ? Public_Facts::site_day( $moment, $tz ) : '',
						'window_end' => Public_Facts::add_days( $today, Public_Facts::WINDOW_DAYS ),
						'left'       => ! empty( $line['left'] ),
						'sold_day'   => $sold_on,
						'delivery'   => (string) ( $line['delivery'] ?? '' ),
						'finished_plan' => self::plan_for( $plan, $stay, $tank_id ),
					)
				);
			}
			// The places in check-in order (the reservation's order is the Board's, not the fish's).
			usort(
				$places,
				static function ( $x, $y ) {
					return '' === $x[0] || '' === $y[0] || $x[0] === $y[0] ? $x[1] - $y[1] : strcmp( $x[0], $y[0] );
				}
			);
			$answer = Line_Dates::answer( $line['name'], Line_Dates::combine( $answers ), array_column( $places, 2 ) );
			if ( null !== $answer ) {
				$out[ $key ] = $answer;
			}
		}
		return $out;
	}

	/**
	 * What working out a group's plan needs, read once: the plans
	 * (Settings → Protocols), the tanks by id, the buildings by id.
	 *
	 * @param object  $store Store.
	 * @param array[] $tanks Store::tanks() (slots with their setup).
	 * @return array{protocols: array, tanks: array, buildings: array}
	 */
	private static function plan_context( $store, array $tanks ) {
		return self::plan_ctx( Settings::protocols(), $tanks, (array) $store->buildings() );
	}

	/**
	 * plan_context() from what is already read (pure): the staff screens'
	 * past-due rule works out the same planned day with it.
	 *
	 * @param array   $protocols Settings::protocols().
	 * @param array[] $tanks     Store::tanks() (slots with their setup).
	 * @param array[] $buildings Store::buildings().
	 * @return array{protocols: array, tanks: array, buildings: array}
	 */
	public static function plan_ctx( array $protocols, array $tanks, array $buildings ) {
		$by_tank = array();
		foreach ( $tanks as $tank ) {
			if ( is_array( $tank ) && isset( $tank['id'] ) ) {
				$by_tank[ (int) $tank['id'] ] = $tank;
			}
		}
		$by_id = array();
		foreach ( $buildings as $building ) {
			if ( is_array( $building ) && isset( $building['id'] ) ) {
				$by_id[ (int) $building['id'] ] = $building;
			}
		}
		return array(
			'protocols' => $protocols,
			'tanks'     => $by_tank,
			'buildings' => $by_id,
		);
	}

	/**
	 * The planned Finished QT day of a group in a tank (Line_Dates::
	 * finished_plan()): check-in + the move step (else the end) of the
	 * plan it follows —
	 *
	 *   in a temporary tank with a setup: that setup's own steps, counted
	 *   from the setup's start day;
	 *   else the plan its tank's building runs (Settings → Layout: the
	 *   building's schedule, else the default plan);
	 *   no tank known (the records cannot say): the default plan, the one
	 *   a building without its own runs.
	 *
	 * Worked out for every group, cleared or not: a line that left before
	 * its group was cleared still shows the day planned then. Public: the
	 * staff screens' past-due rule reads the very same day.
	 *
	 * @param array $ctx     plan_context().
	 * @param array $stay    Hydrated stay.
	 * @param int   $tank_id The tank it was in (now, or on the day its fish went).
	 * @return string Y-m-d ('' = no plan gives a day).
	 */
	public static function plan_for( array $ctx, array $stay, $tank_id ) {
		if ( ! Public_Facts::is_day( $stay['checkin_date'] ?? null ) ) {
			return '';
		}
		$protocols = (array) $ctx['protocols'];
		$tank      = $ctx['tanks'][ (int) $tank_id ] ?? null;
		$plan      = array(
			'steps' => (array) ( $protocols['templates'][ $protocols['default'] ?? '' ] ?? array() ),
			'start' => '',
		);
		if ( is_array( $tank ) && Layout::is_slot( $tank ) && ! empty( $tank['setup'] ) && is_array( $tank['setup'] ) ) {
			$plan = array(
				'steps' => (array) ( $tank['setup']['steps'] ?? array() ),
				'start' => (string) ( $tank['setup']['start_date'] ?? '' ),
			);
		} elseif ( is_array( $tank ) ) {
			$building = $ctx['buildings'][ (int) ( $tank['building_id'] ?? 0 ) ] ?? array();
			$plan     = array(
				'steps' => Protocol::steps_for( is_array( $building ) ? $building : array(), $protocols ),
				'start' => '',
			);
		}
		return (string) Line_Dates::finished_plan( (string) $stay['checkin_date'], $plan );
	}

	/**
	 * The tank a group was in on a site day, from its moves: the tank the
	 * last move on or before that day went to; else the tank the first
	 * later move came from; else the tank it is in now.
	 *
	 * @param array[]       $moves Its move events (Store::move_events()), oldest first.
	 * @param string        $day   Y-m-d.
	 * @param \DateTimeZone $tz    Site zone.
	 * @param int           $now   The tank it is in now.
	 * @return int
	 */
	public static function tank_on( array $moves, $day, \DateTimeZone $tz, $now ) {
		$before = 0;
		$after  = 0;
		foreach ( Replay::sort_events( $moves ) as $move ) {
			$on = Public_Facts::utc_day( (string) ( $move['event_at'] ?? '' ), $tz );
			if ( '' === $on ) {
				continue;
			}
			if ( strcmp( $on, (string) $day ) <= 0 ) {
				$before = (int) ( $move['to_tank_id'] ?? 0 ) > 0 ? (int) $move['to_tank_id'] : $before;
			} elseif ( 0 === $after ) {
				$after = (int) ( $move['from_tank_id'] ?? 0 ) > 0 ? (int) $move['from_tank_id'] : -1;
			}
		}
		if ( $before > 0 ) {
			return $before;
		}
		return $after > 0 ? $after : (int) $now;
	}

	/**
	 * The sale-day notes of each group in the order they were written:
	 * stay id => [ [ site day written, the day it set ('' = cleared) ] … ].
	 * A note with a date that is no day is left out, as the replay does.
	 *
	 * @param array[]       $events Store::sale_note_events().
	 * @param \DateTimeZone $tz     Site zone.
	 * @return array<int, array>
	 */
	public static function sale_notes( array $events, \DateTimeZone $tz ) {
		$out = array();
		foreach ( Replay::sort_events( $events ) as $event ) {
			$note = (string) ( $event['note'] ?? '' );
			if ( 'note' !== (string) ( $event['type'] ?? '' ) || 0 !== strpos( $note, Replay::NOTE_SALE_READY ) ) {
				continue;
			}
			$value = trim( substr( $note, strlen( Replay::NOTE_SALE_READY ) ) );
			$on    = Public_Facts::utc_day( (string) ( $event['event_at'] ?? '' ), $tz );
			if ( '' === $on || ( '' !== $value && ! Public_Facts::is_day( $value ) ) ) {
				continue;
			}
			$out[ (int) ( $event['stay_id'] ?? 0 ) ][] = array( $on, $value );
		}
		return $out;
	}

	/**
	 * A group's sale day as it stood on a site day: its own day from the
	 * last note written on or before it (none, or one that cleared it:
	 * its fish order's day, which keeps no history), '' when neither.
	 *
	 * @param array  $notes sale_notes() of the group.
	 * @param string $day   Y-m-d.
	 * @param array  $stay  Hydrated stay (batch_sale_date).
	 * @return string Y-m-d or ''.
	 */
	public static function sale_on( array $notes, $day, array $stay ) {
		$own = '';
		foreach ( $notes as $note ) {
			if ( strcmp( (string) $note[0], (string) $day ) <= 0 ) {
				$own = (string) $note[1];
			}
		}
		if ( '' !== $own ) {
			return $own;
		}
		return Public_Facts::is_day( $stay['batch_sale_date'] ?? null ) ? (string) $stay['batch_sale_date'] : '';
	}

	/**
	 * The origins customers would read (the Settings tab lists them under
	 * the switch, so the owner can check them at a glance): every fish
	 * order's "Origin", as Line_Dates::origin() cleans it, each once.
	 *
	 * @param object|null $store Store (null = the real one).
	 * @return string[]
	 */
	public static function origin_list( $store = null ) {
		$store = null !== $store ? $store : self::store();
		try {
			$lists = (array) $store->order_pick_lists();
		} catch ( \Throwable $e ) {
			return array();
		}
		$out = Line_Dates::origins( (array) ( $lists['origins'] ?? array() ) );
		natcasesort( $out );
		return array_values( $out );
	}

	/**
	 * The origins customers never read because they are a box or a
	 * section, not a place (Line_Dates::ORIGIN_LABEL) — the Settings tab
	 * lists them under the others so the owner can put a place there.
	 *
	 * @param object|null $store Store (null = the real one).
	 * @return string[]
	 */
	public static function origin_hidden( $store = null ) {
		$store = null !== $store ? $store : self::store();
		try {
			$lists = (array) $store->order_pick_lists();
		} catch ( \Throwable $e ) {
			return array();
		}
		$out = array();
		foreach ( (array) ( $lists['origins'] ?? array() ) as $raw ) {
			$text = Line_Dates::origin_text( $raw );
			$key  = function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
			if ( '' !== $text && Line_Dates::is_label( $text ) && ! isset( $out[ $key ] ) ) {
				$out[ $key ] = Line_Dates::short( $text, Line_Dates::ORIGIN_MAX );
			}
		}
		$out = array_values( $out );
		natcasesort( $out );
		return array_values( $out );
	}

	/**
	 * The site day each line's fish last came out of each group: the
	 * latest `sold` event of that line's note with fish in it.
	 *
	 * @param array[]       $events Store::order_events().
	 * @param \DateTimeZone $tz     Site zone.
	 * @return array<string, array<int, string>> Note => stay id => Y-m-d.
	 */
	public static function sold_days( array $events, \DateTimeZone $tz ) {
		$out = array();
		foreach ( Replay::sort_events( $events ) as $event ) {
			$note = (string) ( $event['note'] ?? '' );
			if ( 'sold' !== (string) ( $event['type'] ?? '' ) || null === Reserve::parse_note( $note ) || (int) ( $event['qty'] ?? 0 ) <= 0 ) {
				continue;
			}
			$day = Public_Facts::utc_day( (string) ( $event['event_at'] ?? '' ), $tz );
			if ( '' !== $day ) {
				$out[ $note ][ (int) $event['stay_id'] ] = $day;
			}
		}
		return $out;
	}
}
