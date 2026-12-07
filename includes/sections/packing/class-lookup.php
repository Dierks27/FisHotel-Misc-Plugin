<?php
/**
 * Where the bag of a fish with no shop product comes from.
 *
 * A paid invoice is split at checkout into one order line per fish, and
 * that line keeps only a name, a quantity and a price — no shop product,
 * no size. A group-order fish (Batch) is a line with only the fish's id.
 * For such a line (no product on the line, no size among its details)
 * the bag is looked up, in this order, and the first that gives a bag
 * wins:
 *
 *   1. invoice  the Invoices section's own record of that invoice line
 *               (product, variation, size) — fishotel_invoices_for_order(),
 *               read ONCE per order; the line is matched by its invoice,
 *               its name and, for two fish of the same name, its place;
 *   2. tank     the Systems tank group the fish is reserved from
 *               (`_fh_stay`, or `_fh_stay_<n>` for one fish of an invoice
 *               kept as one line) — its product and size,
 *               fishotel_cleanroom_stay_sizes(), read ONCE per order for
 *               every group of the order;
 *   3. batch    a group-order fish (`_fishotel_fish_id`): the shop product
 *               its master fish is linked to (`_master_id` →
 *               `_wc_product_id`), when that product gives exactly one bag;
 *   4. name     a size written in brackets at the very end of the line's
 *               name — "Sample Goby (2-3")" — only when it is one of the
 *               standard sizes.
 *
 * When a product is known (1 to 3), its own Bag size wins over a size: the
 * variation's, else the product's; else the size goes through the size →
 * bag map. A record without a product, or one whose product gives no bag,
 * lets the next one answer.
 *
 * Read only: nothing is written to an order, a line or a product, and no
 * product is put on a line (so no stock moves and the customer sees
 * nothing new). Each answer is kept for the request (forget() drops it).
 *
 * @package FisHotel\Misc\Sections\Packing
 */

namespace FisHotel\Misc\Sections\Packing;

defined( 'ABSPATH' ) || exit;

/**
 * Class Lookup
 */
class Lookup {

	const FROM_INVOICE = 'invoice';
	const FROM_TANK    = 'tank';
	const FROM_BATCH   = 'batch';
	const FROM_NAME    = 'name';

	/**
	 * Line meta read here (written by the theme, Systems and Batch).
	 */
	const META_INVOICE = '_fh_invoice_product_id';
	const META_STAY    = '_fh_stay';
	const META_MASTER  = '_master_id';
	const META_PRODUCT = '_wc_product_id';

	/**
	 * The answers of this request, by line ("order-item", "order-item-row").
	 *
	 * @var array<string, array>
	 */
	private static $found = array();

	/**
	 * What was read once per order: `invoices` (invoice product id → its
	 * fish lines) and `stays` (stay id → product_id, size_slug).
	 *
	 * @var array<int, array>
	 */
	private static $orders = array();

	/**
	 * Drop what this request read.
	 */
	public static function forget() {
		self::$found  = array();
		self::$orders = array();
	}

	/**
	 * Nothing found.
	 *
	 * @return array{bag: null, size: string, from: string}
	 */
	public static function none() {
		return array(
			'bag'  => null,
			'size' => '',
			'from' => '',
		);
	}

	/* ============================================================== */
	/*  Pure                                                           */
	/* ============================================================== */

	/**
	 * A name as it is compared: no tags, no entities, one space, lower case.
	 *
	 * @param mixed $name Name.
	 * @return string
	 */
	public static function norm( $name ) {
		if ( ! is_scalar( $name ) || is_bool( $name ) ) {
			return '';
		}
		$text = html_entity_decode( strip_tags( (string) $name ), ENT_QUOTES, 'UTF-8' );
		return strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ) );
	}

	/**
	 * The standard size written in brackets at the very end of a name (pure):
	 * "Sample Goby (2-3")" → the slug of 2-3"; '' when the name does not end
	 * in brackets or what is in them is not one of the sizes.
	 *
	 * @param mixed   $name  The line's name.
	 * @param array[] $sizes Size_List::standard()['sizes'].
	 * @return string
	 */
	public static function name_size( $name, array $sizes ) {
		if ( ! is_scalar( $name ) || is_bool( $name ) ) {
			return '';
		}
		$text = trim( html_entity_decode( strip_tags( (string) $name ), ENT_QUOTES, 'UTF-8' ) );
		$len  = strlen( $text );
		if ( $len < 3 || ')' !== $text[ $len - 1 ] ) {
			return '';
		}

		// The bracket that opens the last one (brackets inside it are part of it).
		$depth = 0;
		$start = -1;
		for ( $i = $len - 1; $i >= 0; $i-- ) {
			if ( ')' === $text[ $i ] ) {
				$depth++;
			} elseif ( '(' === $text[ $i ] ) {
				$depth--;
				if ( 0 === $depth ) {
					$start = $i;
					break;
				}
			}
		}
		if ( $start < 1 ) {
			return ''; // Unbalanced, or the whole name is in brackets.
		}

		$inside = trim( substr( $text, $start + 1, $len - $start - 2 ) );

		return '' === $inside ? '' : Size_List::match_value( $inside, $sizes );
	}

	/**
	 * The tank groups of a reservation (pure): `_fh_stay` = {stay id: fish},
	 * as JSON or as an array — the ids, in their order.
	 *
	 * @param mixed $value The meta value.
	 * @return int[]
	 */
	public static function stay_ids( $value ) {
		if ( is_string( $value ) ) {
			$value = '' !== trim( $value ) ? json_decode( $value, true ) : null;
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( array_keys( $value ) as $id ) {
			$id = is_numeric( $id ) ? (int) $id : 0;
			if ( $id > 0 && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * The record of one fish among an invoice's lines (pure): the fish
	 * lines with the same name, the nth of them (the place of this fish
	 * among the fish of that name); the only one when there is one.
	 *
	 * @param array[] $lines The invoice's lines (kind, name, …).
	 * @param string  $name  The fish's name.
	 * @param int     $nth   Its place among the fish of that name on the order (0 = first).
	 * @return array|null
	 */
	public static function pick_record( array $lines, $name, $nth = 0 ) {
		$want = self::norm( $name );
		if ( '' === $want ) {
			return null;
		}
		$same = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && 'fish' === (string) ( $line['kind'] ?? 'fish' ) && self::norm( $line['name'] ?? '' ) === $want ) {
				$same[] = $line;
			}
		}
		if ( 1 === count( $same ) ) {
			return $same[0];
		}
		return $same[ max( 0, (int) $nth ) ] ?? null;
	}

	/* ============================================================== */
	/*  An order line                                                  */
	/* ============================================================== */

	/**
	 * The bag of a fish line that has no product and no size of its own.
	 *
	 * @param object $item     WC_Order_Item_Product.
	 * @param array  $settings Settings.
	 * @param array  $standard Size_List::standard().
	 * @return array{bag: array|null, size: string, from: string} `bag` is Bags::describe() plus `found` (FROM_*).
	 */
	public static function for_item( $item, array $settings, array $standard ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) || empty( $settings['bags'] ) ) {
			return self::none();
		}

		$order_id = method_exists( $item, 'get_order_id' ) ? (int) $item->get_order_id() : 0;
		$item_id  = method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0;
		$key      = $order_id . '-' . $item_id;
		if ( $item_id > 0 && isset( self::$found[ $key ] ) ) {
			return self::$found[ $key ];
		}

		try {
			$name    = method_exists( $item, 'get_name' ) ? (string) $item->get_name() : '';
			$invoice = (int) Lines::scalar( $item->get_meta( self::META_INVOICE ) );
			$fish_id = (int) Lines::scalar( $item->get_meta( Lines::META_FISH_ID ) );
			$answer  = self::resolve(
				$order_id,
				$invoice,
				$name,
				$invoice > 0 ? self::place( $item, $order_id, $invoice, $name ) : 0,
				self::stay_ids( $item->get_meta( self::META_STAY ) ),
				$fish_id,
				$settings,
				$standard
			);
		} catch ( \Throwable $e ) {
			$answer = self::none();
		}

		if ( $item_id > 0 ) {
			self::$found[ $key ] = $answer;
		}
		return $answer;
	}

	/**
	 * The bag of one fish of an Invoice kept as one line (a row of its
	 * snapshot) that names no product and no size.
	 *
	 * @param object $item     The Invoice line.
	 * @param array  $row      Lines::invoice_fish() row (name, index).
	 * @param int    $nth      Its place among the snapshot's fish of the same name.
	 * @param array  $settings Settings.
	 * @param array  $standard Size_List::standard().
	 * @return array{bag: array|null, size: string, from: string}
	 */
	public static function for_row( $item, array $row, $nth, array $settings, array $standard ) {
		if ( ! is_object( $item ) || ! method_exists( $item, 'get_meta' ) || empty( $settings['bags'] ) ) {
			return self::none();
		}

		$order_id = method_exists( $item, 'get_order_id' ) ? (int) $item->get_order_id() : 0;
		$item_id  = method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0;
		$index    = isset( $row['index'] ) ? (int) $row['index'] : -1;
		$key      = $order_id . '-' . $item_id . '-' . $index . '-' . (int) $nth;
		if ( $item_id > 0 && $index >= 0 && isset( self::$found[ $key ] ) ) {
			return self::$found[ $key ];
		}

		try {
			$invoice = (int) Lines::scalar( $item->get_meta( self::META_INVOICE ) );
			if ( $invoice <= 0 && method_exists( $item, 'get_product_id' ) ) {
				$invoice = (int) $item->get_product_id();
			}
			$stays  = $index >= 0 ? self::stay_ids( $item->get_meta( self::META_STAY . '_' . $index ) ) : array();
			$answer = self::resolve( $order_id, $invoice, (string) ( $row['name'] ?? '' ), (int) $nth, $stays, 0, $settings, $standard );
		} catch ( \Throwable $e ) {
			$answer = self::none();
		}

		if ( $item_id > 0 && $index >= 0 ) {
			self::$found[ $key ] = $answer;
		}
		return $answer;
	}

	/**
	 * The four places, in order.
	 *
	 * @param int    $order_id The order.
	 * @param int    $invoice  The invoice product (0 = none).
	 * @param string $name     The fish's name.
	 * @param int    $nth      Its place among the invoice's fish of that name.
	 * @param int[]  $stays    The tank groups it is reserved from.
	 * @param int    $fish_id  A group-order fish (0 = none).
	 * @param array  $settings Settings.
	 * @param array  $standard Size_List::standard().
	 * @return array{bag: array|null, size: string, from: string}
	 */
	private static function resolve( $order_id, $invoice, $name, $nth, array $stays, $fish_id, array $settings, array $standard ) {
		$size = ''; // The first size met, said when no bag is found.

		if ( $invoice > 0 ) {
			$record = self::pick_record( self::invoice_lines( $order_id, $invoice ), $name, $nth );
			if ( null !== $record ) {
				$got  = self::of_product( (int) ( $record['product_id'] ?? 0 ), (int) ( $record['variation_id'] ?? 0 ), $record['size_slug'] ?? '', $settings, $standard );
				$size = $got['size'];
				if ( $got['bag'] ) {
					return self::answer( $got, self::FROM_INVOICE );
				}
			}
		}

		if ( $stays ) {
			$known = self::stays( $order_id, $stays );
			foreach ( $stays as $stay_id ) {
				if ( ! isset( $known[ $stay_id ] ) ) {
					continue;
				}
				$got  = self::of_product( (int) $known[ $stay_id ]['product_id'], 0, $known[ $stay_id ]['size_slug'], $settings, $standard );
				$size = '' !== $size ? $size : $got['size'];
				if ( $got['bag'] ) {
					return self::answer( $got, self::FROM_TANK );
				}
			}
		}

		if ( $fish_id > 0 ) {
			self::prime_batch( $order_id );
			$got = self::of_batch_fish( $fish_id, $settings, $standard );
			if ( $got['bag'] ) {
				return self::answer( $got, self::FROM_BATCH );
			}
		}

		$from_name = self::name_size( $name, $standard['sizes'] );
		if ( '' !== $from_name ) {
			$resolved = Bags::resolve( '', $from_name, $settings, $standard['sizes'] );
			if ( $resolved['bag'] ) {
				return self::answer(
					array(
						'bag'  => $resolved['bag'],
						'size' => $from_name,
					),
					self::FROM_NAME
				);
			}
			$size = '' !== $size ? $size : $from_name;
		}

		$out         = self::none();
		$out['size'] = $size;
		return $out;
	}

	/**
	 * A found bag, marked with where it was found.
	 *
	 * @param array  $got  bag, size.
	 * @param string $from FROM_*.
	 * @return array{bag: array, size: string, from: string}
	 */
	private static function answer( array $got, $from ) {
		$bag          = $got['bag'];
		$bag['found'] = $from;
		return array(
			'bag'  => $bag,
			'size' => (string) $got['size'],
			'from' => $from,
		);
	}

	/**
	 * The bag of a product, a variation and a size: the variation's own Bag
	 * size, else the product's, else the size (else the variation's or the
	 * product's size) through the map. A variable product with a size and
	 * no variation named: its variation of that size.
	 *
	 * @param int    $product_id   Product (0 = none).
	 * @param int    $variation_id Variation (0 = none).
	 * @param mixed  $size         A size slug or label ('' = none).
	 * @param array  $settings     Settings.
	 * @param array  $standard     Size_List::standard().
	 * @return array{bag: array|null, size: string}
	 */
	public static function of_product( $product_id, $variation_id, $size, array $settings, array $standard ) {
		$size = is_scalar( $size ) && ! is_bool( $size ) ? trim( (string) $size ) : '';
		if ( '' !== $size && ! isset( $settings['size_map'][ $size ] ) && ! Size_List::find( $standard['sizes'], $size ) ) {
			$size = Size_List::match_value( $size, $standard['sizes'] );
		}

		$variation = $variation_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( (int) $variation_id ) : null;
		$variation = is_object( $variation ) ? $variation : null;
		$product   = $product_id > 0 && function_exists( 'wc_get_product' ) ? wc_get_product( (int) $product_id ) : null;
		$product   = is_object( $product ) ? $product : null;

		if ( null === $variation && null !== $product && '' !== $size && method_exists( $product, 'get_children' ) ) {
			foreach ( (array) $product->get_children() as $child_id ) {
				$child = wc_get_product( (int) $child_id );
				if ( is_object( $child ) && Bags::product_size( $child, $standard ) === $size ) {
					$variation = $child;
					break;
				}
			}
		}

		$own = '';
		foreach ( array( $variation, $product ) as $one ) {
			if ( null !== $one && '' === $own ) {
				$value = Bags::own_value( $one );
				$own   = '' !== $value && Bags::find( $settings['bags'], $value ) ? $value : '';
			}
		}

		if ( '' === $size ) {
			$size = null !== $variation ? Bags::product_size( $variation, $standard ) : ( null !== $product ? Bags::product_size( $product, $standard ) : '' );
		}

		$resolved = Bags::resolve( $own, $size, $settings, $standard['sizes'] );

		return array(
			'bag'  => $resolved['bag'],
			'size' => $size,
		);
	}

	/**
	 * The bag of a group-order fish: the shop product its master fish is
	 * linked to, when that product gives exactly one bag (its own Bag size;
	 * a simple product's size; a variable product whose every variation
	 * gives the same bag).
	 *
	 * @param int   $fish_id  The fish (a Batch fish_batch post).
	 * @param array $settings Settings.
	 * @param array $standard Size_List::standard().
	 * @return array{bag: array|null, size: string}
	 */
	public static function of_batch_fish( $fish_id, array $settings, array $standard ) {
		$none = array(
			'bag'  => null,
			'size' => '',
		);
		if ( ! function_exists( 'get_post_meta' ) || ! function_exists( 'wc_get_product' ) ) {
			return $none;
		}
		$master     = (int) Lines::scalar( get_post_meta( (int) $fish_id, self::META_MASTER, true ) ); // From the cache primed for the order (prime_batch()).
		if ( $master > 0 && function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'post', array( $master ) ); // WordPress reads nothing when it is cached already.
		}
		$product_id = $master > 0 ? (int) Lines::scalar( get_post_meta( $master, self::META_PRODUCT, true ) ) : 0;
		$product    = $product_id > 0 ? wc_get_product( $product_id ) : null;
		if ( ! is_object( $product ) ) {
			return $none;
		}

		$own = Bags::own_value( $product );
		if ( '' !== $own && Bags::find( $settings['bags'], $own ) ) {
			return array(
				'bag'  => Bags::resolve( $own, '', $settings, $standard['sizes'] )['bag'],
				'size' => '',
			);
		}

		$children = method_exists( $product, 'get_children' ) ? (array) $product->get_children() : array();
		if ( ! $children ) {
			$bag = Bags::product_bag( $product, $settings, $standard );
			return array(
				'bag'  => $bag,
				'size' => $bag ? (string) $bag['size'] : '',
			);
		}

		$bag   = null;
		$sizes = array();
		foreach ( $children as $child_id ) {
			$child = wc_get_product( (int) $child_id );
			$one   = is_object( $child ) ? Bags::product_bag( $child, $settings, $standard ) : null;
			if ( null === $one || ( null !== $bag && (int) $bag['id'] !== (int) $one['id'] ) ) {
				return $none; // A size with no bag, or two bags: the fish's size decides, and it is not known.
			}
			$bag                      = null === $bag ? $one : $bag;
			$sizes[ $one['size'] ] = true;
		}
		if ( null === $bag ) {
			return $none;
		}
		if ( 1 !== count( $sizes ) ) {
			$bag['size']       = '';
			$bag['size_label'] = '';
		}
		return array(
			'bag'  => $bag,
			'size' => (string) $bag['size'],
		);
	}

	/* ============================================================== */
	/*  What is read once per order                                    */
	/* ============================================================== */

	/**
	 * The order of a line, when it loads.
	 *
	 * @param int $order_id Order id.
	 * @return object|null
	 */
	private static function order( $order_id ) {
		$order = $order_id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : null;
		return is_object( $order ) && method_exists( $order, 'get_items' ) ? $order : null;
	}

	/**
	 * The place of a fish among the order's fish of the same invoice and
	 * the same name (0 = the first).
	 *
	 * @param object $item     The line.
	 * @param int    $order_id Its order.
	 * @param int    $invoice  Its invoice product.
	 * @param string $name     Its name.
	 * @return int
	 */
	private static function place( $item, $order_id, $invoice, $name ) {
		$order = self::order( $order_id );
		$id    = method_exists( $item, 'get_id' ) ? (int) $item->get_id() : 0;
		if ( null === $order || $id <= 0 ) {
			return 0;
		}
		$want = self::norm( $name );
		$nth  = 0;
		foreach ( (array) $order->get_items( 'line_item' ) as $key => $other ) {
			if ( ! is_object( $other ) || ! method_exists( $other, 'get_meta' ) ) {
				continue;
			}
			$other_id = method_exists( $other, 'get_id' ) ? (int) $other->get_id() : (int) $key;
			if ( $other_id === $id ) {
				return $nth;
			}
			if ( (int) Lines::scalar( $other->get_meta( self::META_INVOICE ) ) === (int) $invoice && self::norm( method_exists( $other, 'get_name' ) ? $other->get_name() : '' ) === $want ) {
				$nth++;
			}
		}
		return 0;
	}

	/**
	 * Read the details of every group-order fish of an order in one go, so
	 * each fish then reads from WordPress's cache — once per order.
	 *
	 * @param int $order_id Order id.
	 */
	private static function prime_batch( $order_id ) {
		$order_id = (int) $order_id;
		if ( $order_id <= 0 || isset( self::$orders[ $order_id ]['batch'] ) || ! function_exists( 'update_meta_cache' ) ) {
			return;
		}
		self::$orders[ $order_id ]['batch'] = true;
		$order                              = self::order( $order_id );
		$ids                                = array();
		foreach ( null !== $order ? (array) $order->get_items( 'line_item' ) : array() as $line ) {
			$id = is_object( $line ) && method_exists( $line, 'get_meta' ) ? (int) Lines::scalar( $line->get_meta( Lines::META_FISH_ID ) ) : 0;
			if ( $id > 0 ) {
				$ids[] = $id;
			}
		}
		if ( $ids ) {
			update_meta_cache( 'post', array_values( array_unique( $ids ) ) );
		}
	}

	/**
	 * The fish lines the Invoices section keeps for an invoice of an order —
	 * every invoice of the order read in one go, once per request.
	 *
	 * @param int $order_id Order id.
	 * @param int $invoice  The invoice's product.
	 * @return array[]
	 */
	private static function invoice_lines( $order_id, $invoice ) {
		$order_id = (int) $order_id;
		if ( $order_id <= 0 || ! function_exists( 'fishotel_invoices_for_order' ) ) {
			return array();
		}
		if ( ! isset( self::$orders[ $order_id ]['invoices'] ) ) {
			$map = array();
			try {
				$invoices = fishotel_invoices_for_order( $order_id );
			} catch ( \Throwable $e ) {
				$invoices = array();
			}
			foreach ( is_array( $invoices ) ? $invoices : array() as $one ) {
				$product = is_array( $one ) ? (int) ( $one['product_id'] ?? 0 ) : 0;
				if ( $product > 0 && isset( $one['lines'] ) && is_array( $one['lines'] ) ) {
					$map[ $product ] = array_values( $one['lines'] );
				}
			}
			self::$orders[ $order_id ]['invoices'] = $map;
		}
		return self::$orders[ $order_id ]['invoices'][ (int) $invoice ] ?? array();
	}

	/**
	 * The tank groups of an order — every group any of its lines is
	 * reserved from, read in one go, once per request.
	 *
	 * @param int   $order_id Order id.
	 * @param int[] $wanted   The groups needed now.
	 * @return array<int, array{product_id: int, size_slug: string}>
	 */
	private static function stays( $order_id, array $wanted ) {
		if ( ! function_exists( 'fishotel_cleanroom_stay_sizes' ) ) {
			return array();
		}
		$order_id = (int) $order_id;

		if ( ! isset( self::$orders[ $order_id ]['stays'] ) ) {
			// Every group of the order, so the next fish asks nothing.
			$ids   = array();
			$order = self::order( $order_id );
			foreach ( null !== $order ? (array) $order->get_items( 'line_item' ) : array() as $line ) {
				if ( ! is_object( $line ) || ! method_exists( $line, 'get_meta_data' ) ) {
					continue;
				}
				foreach ( (array) $line->get_meta_data() as $meta ) {
					$key = is_object( $meta ) && isset( $meta->key ) ? (string) $meta->key : '';
					if ( 1 === preg_match( '/^' . preg_quote( self::META_STAY, '/' ) . '(?:_\d+)?$/', $key ) ) {
						$ids = array_merge( $ids, self::stay_ids( $meta->value ) );
					}
				}
			}
			$ids = array_values( array_unique( array_merge( $ids, $wanted ) ) );

			self::$orders[ $order_id ]['stays'] = $ids ? self::read_stays( $ids ) : array();
			self::$orders[ $order_id ]['asked'] = $ids;
		}

		// A group not read yet (a line the order did not list): read it too.
		$missing = array_values( array_diff( $wanted, self::$orders[ $order_id ]['asked'] ) );
		if ( $missing ) {
			self::$orders[ $order_id ]['stays'] += self::read_stays( $missing );
			self::$orders[ $order_id ]['asked']  = array_merge( self::$orders[ $order_id ]['asked'], $missing );
		}

		$known = self::$orders[ $order_id ]['stays'];
		if ( $order_id <= 0 ) {
			unset( self::$orders[ $order_id ] ); // A line with no order is not remembered.
		}
		return $known;
	}

	/**
	 * The groups, from the Systems section.
	 *
	 * @param int[] $ids Stay ids.
	 * @return array<int, array{product_id: int, size_slug: string}>
	 */
	private static function read_stays( array $ids ) {
		try {
			$rows = fishotel_cleanroom_stay_sizes( $ids );
		} catch ( \Throwable $e ) {
			$rows = array();
		}
		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $id => $row ) {
			if ( (int) $id > 0 && is_array( $row ) ) {
				$out[ (int) $id ] = array(
					'product_id' => max( 0, (int) ( $row['product_id'] ?? 0 ) ),
					'size_slug'  => is_scalar( $row['size_slug'] ?? null ) ? trim( (string) $row['size_slug'] ) : '',
				);
			}
		}
		return $out;
	}
}
