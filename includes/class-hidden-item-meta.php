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
