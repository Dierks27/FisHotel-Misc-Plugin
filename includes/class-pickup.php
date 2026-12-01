<?php
/**
 * Local pickup, read — one answer for every section that asks whether an
 * order is a local pickup and on which day its customer comes.
 *
 * The Batch Manager (10.39) owns local pickup. It marks a pickup with two
 * order metas, the contract the theme and Misc read:
 *
 *   _fishotel_pickup       '1' — this order is collected at the shop;
 *   _fishotel_pickup_date  YYYY-MM-DD — the day the customer comes.
 *
 * A pickup never carries `_fishotel_shipping_date` (the delivery date), so
 * every list that means "a box lands at the customer's door on this day"
 * leaves it out without asking. Without the marker an order is still a
 * pickup when its shipping line is one of WooCommerce's two pickup
 * methods (`local_pickup`, and `pickup_location` of the block checkout).
 * ShipTracker's own "local" ship mode is not the marker: it says how an
 * order went out, written on the day it is collected.
 *
 * When the Batch Manager's own functions are there
 * (`fishotel_is_pickup_order()`, `fishotel_pickup_date()`) they answer;
 * the read rule below is the same, for when Batch is off or older.
 *
 * Read-only: nothing is ever written here.
 *
 * @package FisHotel\Misc
 */

namespace FisHotel\Misc;

defined( 'ABSPATH' ) || exit;

/**
 * Class Pickup
 */
class Pickup {

	/**
	 * The marker and the pickup day (written by the Batch Manager).
	 *
	 * @var string
	 */
	const META      = '_fishotel_pickup';
	const META_DATE = '_fishotel_pickup_date';

	/**
	 * WooCommerce's two pickup shipping methods.
	 *
	 * @var string[]
	 */
	const METHOD_IDS = array( 'local_pickup', 'pickup_location' );

	/**
	 * Whether an order is a local pickup.
	 *
	 * @param mixed $order Order (or a stand-in with get_meta()).
	 * @return bool
	 */
	public static function is_pickup( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return false;
		}
		try {
			if ( function_exists( 'fishotel_is_pickup_order' ) ) {
				return (bool) fishotel_is_pickup_order( $order );
			}
			$mark = $order->get_meta( self::META );
			if ( is_scalar( $mark ) && '1' === trim( (string) $mark ) ) {
				return true;
			}
			return self::line_is_pickup( $order );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Whether a shipping line of the order is one of WooCommerce's pickup
	 * methods.
	 *
	 * @param object $order Order.
	 * @return bool
	 */
	public static function line_is_pickup( $order ) {
		$lines = array();
		if ( method_exists( $order, 'get_shipping_methods' ) ) {
			$lines = $order->get_shipping_methods();
		} elseif ( method_exists( $order, 'get_items' ) ) {
			$lines = $order->get_items( 'shipping' );
		}
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			if ( is_object( $line ) && method_exists( $line, 'get_method_id' ) && in_array( (string) $line->get_method_id(), self::METHOD_IDS, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The day the customer comes, YYYY-MM-DD — '' when none is stored.
	 * Never the delivery date.
	 *
	 * @param mixed $order Order.
	 * @return string
	 */
	public static function date( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return '';
		}
		try {
			$day = function_exists( 'fishotel_pickup_date' ) ? fishotel_pickup_date( $order ) : $order->get_meta( self::META_DATE );
		} catch ( \Throwable $e ) {
			return '';
		}
		$day = is_string( $day ) ? trim( $day ) : '';
		return self::is_ymd( $day ) ? $day : '';
	}

	/**
	 * Whether the Batch Manager on this site writes pickup days (10.39 or
	 * later). Before it, no order has one, and nothing needs to look.
	 *
	 * @return bool
	 */
	public static function batch_writes_days() {
		return function_exists( 'fishotel_pickup_date' );
	}

	/**
	 * The pickups whose day is $date, in these statuses: one query, the
	 * day filtered in the database (order meta), every order checked
	 * again here.
	 *
	 * @param string   $date     YYYY-MM-DD.
	 * @param string[] $statuses Statuses without "wc-".
	 * @return object[] Orders.
	 */
	public static function orders_on( $date, array $statuses ) {
		$date     = is_string( $date ) ? trim( $date ) : '';
		$statuses = array_values( array_filter( array_map( 'strval', $statuses ), 'strlen' ) );
		if ( ! self::is_ymd( $date ) || ! $statuses || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$args = array(
			'type'    => 'shop_order',
			'status'  => $statuses,
			'limit'   => -1,
			'orderby' => 'ID',
			'order'   => 'ASC',
			'return'  => 'objects',
		);
		if ( self::hpos_enabled() ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed key, the orders tables honour it.
				array(
					'key'   => self::META_DATE,
					'value' => $date,
				),
			);
		} else {
			// The posts store passes these two to WP_Query as they are (a meta_query is not honoured there).
			$args['meta_key']   = self::META_DATE; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			$args['meta_value'] = $date; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		}

		$out = array();
		try {
			foreach ( (array) wc_get_orders( $args ) as $order ) {
				if ( is_object( $order ) && self::is_pickup( $order ) && self::date( $order ) === $date ) {
					$out[] = $order;
				}
			}
		} catch ( \Throwable $e ) {
			return array();
		}
		return $out;
	}

	/**
	 * A real date written YYYY-MM-DD.
	 *
	 * @param mixed $date Date.
	 * @return bool
	 */
	public static function is_ymd( $date ) {
		if ( ! is_string( $date ) || 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Whether WooCommerce keeps orders in its own tables.
	 *
	 * @return bool
	 */
	private static function hpos_enabled() {
		$util = '\Automattic\WooCommerce\Utilities\OrderUtil';
		return class_exists( $util )
			&& is_callable( array( $util, 'custom_orders_table_usage_is_enabled' ) )
			&& (bool) call_user_func( array( $util, 'custom_orders_table_usage_is_enabled' ) );
	}
}
