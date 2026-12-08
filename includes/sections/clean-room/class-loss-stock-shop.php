<?php
/**
 * Loss and the shop's stock — the WooCommerce side (Loss_Stock reaches
 * the shop only through this object; the tests put a stand-in in its
 * place).
 *
 * The stock is changed with WooCommerce's own wc_update_product_stock()
 * — as the cancelled-invoice code does (Invoices\Shop::stock_change()) —
 * so the stock status, the lookup table, the caches and the hooks other
 * plugins listen to all follow. The note goes in the same product box.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Loss_Stock_Shop
 */
class Loss_Stock_Shop {

	/**
	 * The per-product lock (an option, not autoloaded): never the Reserve lock.
	 *
	 * @var string
	 */
	const LOCK_PREFIX = 'fishotel_cr_stock_lock_';

	/**
	 * A lock older than this is a crashed request's.
	 *
	 * @var int
	 */
	const LOCK_SECONDS = 30;

	/**
	 * How many notes a product keeps.
	 *
	 * @var int
	 */
	const NOTES_KEEP = 10;

	/**
	 * Whether "Reserve sold fish…" runs (so the holds can be known).
	 *
	 * @param array $settings Settings.
	 * @return bool
	 */
	public function reserving( array $settings ) {
		return Reserve_Shop::enabled( $settings );
	}

	/**
	 * Every fish held from some groups, and whether that read failed.
	 *
	 * @param object $store    Store.
	 * @param array  $settings Settings.
	 * @param int[]  $ids      Groups.
	 * @return array{counts: array, failed: bool}
	 */
	public function counts( $store, array $settings, array $ids ) {
		return Reserve_Shop::counts_read( $store, $settings, $ids );
	}

	/**
	 * A product: its name, its status and its stock rows (each with the id
	 * the stock is written on) — null when there is none.
	 *
	 * @param int $id Product id.
	 * @return array|null
	 */
	public function product( $id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$product = wc_get_product( (int) $id );
		if ( ! is_object( $product ) || ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) ) {
			return null;
		}
		return array(
			'name'   => (string) $product->get_name(),
			'status' => (string) $product->get_status(),
			'rows'   => Reserve_Shop::stock_rows( array( (int) $id ), true ),
		);
	}

	/**
	 * The stock of the product or size that counts it, read fresh (the
	 * caches skipped) — null when it does not count stock.
	 *
	 * @param int $target Product or variation id.
	 * @return int|null
	 */
	public function stock( $target ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( (int) $target, 'post_meta' );
		}
		$product = wc_get_product( (int) $target );
		if ( ! is_object( $product ) || ! $product->managing_stock() ) {
			return null;
		}
		$raw = get_post_meta( (int) $target, '_stock', true );
		return is_numeric( $raw ) ? (int) floor( (float) $raw ) : 0;
	}

	/**
	 * Change the stock by a number.
	 *
	 * @param int    $target    Product or variation id.
	 * @param int    $qty       How many (above 0).
	 * @param string $operation increase|decrease.
	 * @return array{ok: bool, before: int|null, after: int|null, error: string}
	 */
	public function change( $target, $qty, $operation ) {
		$before = $this->stock( $target );
		if ( null === $before || (int) $qty <= 0 || ! function_exists( 'wc_update_product_stock' ) ) {
			return array(
				'ok'     => false,
				'before' => $before,
				'after'  => null,
				'error'  => 'nothing',
			);
		}
		try {
			$after = wc_update_product_stock( (int) $target, (int) $qty, 'decrease' === $operation ? 'decrease' : 'increase' );
		} catch ( \Throwable $e ) {
			$after = false;
		}
		if ( false === $after || null === $after ) {
			return array(
				'ok'     => false,
				'before' => $before,
				'after'  => null,
				'error'  => 'woocommerce',
			);
		}
		return array(
			'ok'     => true,
			'before' => $before,
			'after'  => (int) $after,
			'error'  => '',
		);
	}

	/**
	 * A note in the product's "Stock changes" box (newest first).
	 *
	 * @param int    $product Product (a size's parent).
	 * @param string $text    The note.
	 */
	public function note( $product, $text ) {
		if ( (int) $product <= 0 || '' === trim( (string) $text ) ) {
			return;
		}
		$notes = get_post_meta( (int) $product, Loss_Stock::NOTES_META, true );
		$notes = is_array( $notes ) ? array_values( array_filter( $notes, 'is_array' ) ) : array();
		array_unshift(
			$notes,
			array(
				'at'   => time(),
				'text' => (string) $text,
				'from' => 'loss',
			)
		);
		update_post_meta( (int) $product, Loss_Stock::NOTES_META, array_slice( $notes, 0, self::NOTES_KEEP ) );
	}

	/**
	 * Take the product's short lock.
	 *
	 * @param int $target Product or variation id.
	 * @return bool
	 */
	public function lock( $target ) {
		$key = self::LOCK_PREFIX . (int) $target;
		$now = time();
		if ( add_option( $key, (string) $now, '', 'no' ) ) {
			return true;
		}
		$held = (int) get_option( $key, 0 );
		if ( $held > 0 && $now - $held < self::LOCK_SECONDS ) {
			return false;
		}
		delete_option( $key );
		return (bool) add_option( $key, (string) $now, '', 'no' );
	}

	/**
	 * Give it back.
	 *
	 * @param int $target Product or variation id.
	 */
	public function unlock( $target ) {
		delete_option( self::LOCK_PREFIX . (int) $target );
	}

	/**
	 * The product's cached pages go.
	 *
	 * @param int $product Product.
	 */
	public function purge( $product ) {
		if ( class_exists( '\\FisHotel\\Misc\\Page_Purge' ) ) {
			\FisHotel\Misc\Page_Purge::product( (int) $product );
		}
	}

	/**
	 * A person's name as the notes write it.
	 *
	 * @param int $user_id User.
	 * @return string
	 */
	public function who( $user_id ) {
		$user = (int) $user_id > 0 && function_exists( 'get_userdata' ) ? get_userdata( (int) $user_id ) : null;
		return $user && ! empty( $user->display_name ) ? (string) $user->display_name : '';
	}

	/**
	 * Today, as the notes write it (12-08-26).
	 *
	 * @return string
	 */
	public function stamp() {
		$ymd = (string) current_time( 'Y-m-d' );
		return class_exists( '\\FisHotel\\Misc\\Dates' ) ? (string) \FisHotel\Misc\Dates::us( $ymd ) : $ymd;
	}
}
