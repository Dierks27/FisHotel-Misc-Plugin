<?php
/**
 * Page purge — one small helper both the Clean Room and the Coming Soon
 * sections use to clear a product's cached page after what it shows has
 * changed. Purge only: no page is ever fetched to warm the cache.
 *
 * It follows the pattern the medication pages already use
 * (sections/med-listings/class-verify.php): WooCommerce's own product
 * caches, then Breeze ("breeze_clear_all_cache") and Varnish through
 * Breeze ("breeze_clear_varnish"), each only when something is hooked.
 * Breeze has no safe one-page purge that covers every query string, so
 * the page cache is cleared whole — at most once every ten minutes. A
 * clear asked for inside those ten minutes is PUT OFF (one single event
 * at the end of them), never dropped. An urgent clear (the Coming Soon
 * moment) is never put off.
 *
 * Another plugin may do a better one-page purge by listening to
 * do_action( 'fishotel_page_purge_product', $product_id, $url ).
 *
 * @package FisHotel\Misc
 */

namespace FisHotel\Misc;

defined( 'ABSPATH' ) || exit;

/**
 * Class Page_Purge
 */
class Page_Purge {

	/**
	 * The last whole clear (UNIX time), not autoloaded.
	 *
	 * @var string
	 */
	const LAST_OPTION = 'fishotel_page_purge_last';

	/**
	 * The single event a put-off clear runs on.
	 *
	 * @var string
	 */
	const DEFERRED_HOOK = 'fishotel_page_purge_deferred';

	/**
	 * At most one whole clear in this many seconds.
	 *
	 * @var int
	 */
	const LIMIT_SECONDS = 600;

	/**
	 * Hook the put-off clear (once per request; cron runs it).
	 */
	public static function register() {
		static $done = false;
		if ( $done || ! function_exists( 'add_action' ) ) {
			return;
		}
		$done = true;
		add_action( self::DEFERRED_HOOK, array( self::class, 'run_deferred' ), 10, 0 );
	}

	/**
	 * Whether a page cache is there to clear (Breeze, or Varnish through it).
	 *
	 * @return bool
	 */
	public static function has_cache() {
		return ( function_exists( 'has_action' ) && ( has_action( 'breeze_clear_all_cache' ) || has_action( 'breeze_clear_varnish' ) ) )
			|| ( class_exists( '\Breeze_PurgeCache' ) && method_exists( '\Breeze_PurgeCache', 'breeze_cache_flush' ) );
	}

	/**
	 * A product's page changed: its WooCommerce caches go, then the page
	 * cache under every query string.
	 *
	 * @param int  $product_id Product id (the parent).
	 * @param bool $urgent     Never put off (the Coming Soon moment).
	 * @param int  $now        UNIX time (0 = now; tests pass a fixed clock).
	 * @return string 'cleared', 'deferred' or 'none' (no page cache here).
	 */
	public static function product( $product_id, $urgent = false, $now = 0 ) {
		$product_id = (int) $product_id;
		if ( $product_id > 0 ) {
			if ( function_exists( 'wc_delete_product_transients' ) ) {
				wc_delete_product_transients( $product_id );
			}
			if ( function_exists( 'clean_post_cache' ) ) {
				clean_post_cache( $product_id );
			}
			if ( function_exists( 'do_action' ) ) {
				do_action( 'fishotel_page_purge_product', $product_id, function_exists( 'get_permalink' ) ? (string) get_permalink( $product_id ) : '' );
			}
		}
		return self::clear_all( $urgent, $now );
	}

	/**
	 * Clear the whole page cache, at most once every ten minutes; a clear
	 * inside them is put off to their end (one event), unless urgent.
	 *
	 * @param bool $urgent Never put off.
	 * @param int  $now    UNIX time (0 = now).
	 * @return string 'cleared', 'deferred' or 'none'.
	 */
	public static function clear_all( $urgent = false, $now = 0 ) {
		if ( ! self::has_cache() ) {
			return 'none';
		}
		$now  = $now > 0 ? (int) $now : time();
		$last = function_exists( 'get_option' ) ? (int) get_option( self::LAST_OPTION, 0 ) : 0;
		if ( ! $urgent && $last > 0 && $now - $last < self::LIMIT_SECONDS ) {
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::DEFERRED_HOOK ) ) {
				wp_schedule_single_event( $last + self::LIMIT_SECONDS + 1, self::DEFERRED_HOOK );
			}
			return 'deferred';
		}
		self::flush();
		if ( function_exists( 'update_option' ) ) {
			update_option( self::LAST_OPTION, $now, false );
		}
		return 'cleared';
	}

	/**
	 * The put-off clear.
	 */
	public static function run_deferred() {
		self::clear_all( true );
	}

	/**
	 * Clear Breeze and Varnish now.
	 */
	private static function flush() {
		if ( function_exists( 'has_action' ) && has_action( 'breeze_clear_all_cache' ) ) {
			do_action( 'breeze_clear_all_cache' );
		} elseif ( class_exists( '\Breeze_PurgeCache' ) && method_exists( '\Breeze_PurgeCache', 'breeze_cache_flush' ) ) {
			\Breeze_PurgeCache::breeze_cache_flush();
		}
		if ( function_exists( 'has_action' ) && has_action( 'breeze_clear_varnish' ) ) {
			do_action( 'breeze_clear_varnish' );
		}
	}
}
