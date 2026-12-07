<?php
/**
 * Line details this plugin keeps for itself, kept off the order screen.
 *
 * WooCommerce shows every detail of an order line in wp-admin, the ones
 * whose key starts with "_" too, unless the filter
 * woocommerce_hidden_order_itemmeta names them. These are records for the
 * plugin, not for a person:
 *
 *   _fh_stay          the Systems tank group(s) a fish is reserved from
 *   _fh_stay_seen     when the line was first seen open
 *   _fh_stay_was      the groups it was reserved in before a correction
 *   _fh_stay_ignore   "Ignore" on the not-found list
 *                     (each also with "_<n>" for one fish of an invoice
 *                     kept as one line)
 *   _fh_sticker       the free-sticker mark (the line already says
 *                     "Sticker: Free with fish order")
 *
 * The fixed list (keys()) covers "_0" to "_59"; drop_formatted() takes
 * out every "_<n>" whatever its number, from the details the order
 * screen lists.
 *
 * Hooked by the plugin itself in wp-admin, whatever section is switched
 * on — the details stay on old orders when a section is switched off.
 * Customers never saw them: WooCommerce hides "_" keys there. Nothing is
 * written.
 *
 * @package FisHotel\Misc
 */

namespace FisHotel\Misc;

defined( 'ABSPATH' ) || exit;

/**
 * Class Hidden_Item_Meta
 */
class Hidden_Item_Meta {

	/**
	 * The keys, without their "_<n>" forms.
	 *
	 * @var string[]
	 */
	const KEYS = array( '_fh_stay', '_fh_stay_seen', '_fh_stay_was', '_fh_stay_ignore', '_fh_sticker' );

	/**
	 * The reservation keys that also come as "_<n>" (one fish of an
	 * invoice kept as one line).
	 *
	 * @var string[]
	 */
	const NUMBERED = array( '_fh_stay', '_fh_stay_seen', '_fh_stay_was', '_fh_stay_ignore' );

	/**
	 * How many fish of one invoice kept as one line are covered ("_0" …).
	 *
	 * @var int
	 */
	const MAX_FISH = 60;

	/**
	 * Every key to hide.
	 *
	 * @return string[]
	 */
	public static function keys() {
		$keys = self::KEYS;
		foreach ( self::NUMBERED as $base ) {
			for ( $n = 0; $n < self::MAX_FISH; $n++ ) {
				$keys[] = $base . '_' . $n;
			}
		}
		return $keys;
	}

	/**
	 * Whether a line detail's key is one of this plugin's own: a key of
	 * KEYS, or a reservation key with "_<n>" — for any n, so an invoice
	 * kept as one line with any number of fish is covered.
	 *
	 * @param mixed $key Meta key.
	 * @return bool
	 */
	public static function is_ours( $key ) {
		if ( ! is_string( $key ) ) {
			return false;
		}
		if ( in_array( $key, self::KEYS, true ) ) {
			return true;
		}
		return 1 === preg_match( '/^_fh_stay(?:_seen|_was|_ignore)?_\d+$/', $key );
	}

	/**
	 * woocommerce_order_item_get_formatted_meta_data: the details the
	 * order screen lists, without this plugin's own — past the fixed list
	 * keys() gives woocommerce_hidden_order_itemmeta. Customers never got
	 * them (WooCommerce leaves "_" keys out there); nothing else changes.
	 *
	 * @param mixed $formatted Meta id → { key, value, display_key, display_value }.
	 * @param mixed $item      The order line (unused).
	 * @return mixed
	 */
	public static function drop_formatted( $formatted, $item = null ) {
		unset( $item );
		if ( ! is_array( $formatted ) ) {
			return $formatted;
		}
		foreach ( $formatted as $id => $meta ) {
			if ( is_object( $meta ) && isset( $meta->key ) && self::is_ours( $meta->key ) ) {
				unset( $formatted[ $id ] );
			}
		}
		return $formatted;
	}

	/**
	 * woocommerce_hidden_order_itemmeta: add this plugin's keys to what is
	 * hidden already.
	 *
	 * @param mixed $hidden The keys hidden so far.
	 * @return string[]
	 */
	public static function hide( $hidden ) {
		$hidden = is_array( $hidden ) ? array_values( $hidden ) : array();
		foreach ( self::keys() as $key ) {
			if ( ! in_array( $key, $hidden, true ) ) {
				$hidden[] = $key;
			}
		}
		return $hidden;
	}
}
