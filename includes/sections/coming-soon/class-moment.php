<?php
/**
 * Coming Soon — the release moment as an event. Until now nothing ran when
 * a product's `_fh_release_datetime` passed: the next page PHP built was
 * simply the buyable page, and a cached panel at 0 / 0 / 0 kept being
 * served (and its countdown reloaded it, again and again).
 *
 * This class:
 *   - listens to the meta being added, changed or deleted (both writers:
 *     the product's Coming Soon box and the Clean Room's Coming Soon button
 *     on Stays) and keeps exactly ONE single event per product at the
 *     moment + 1 second — none for a moment that passed or was deleted;
 *   - at that event fires do_action( 'fishotel_cs_moment_reached', $id )
 *     (the Clean Room re-works the product's public facts) and then ALWAYS
 *     purges the product's page under every query string, urgently (never
 *     put off by the ten-minute limit of Page_Purge);
 *   - sends `Cache-Control: public, s-maxage=<seconds to the moment, at
 *     least 60>` on a Coming Soon product's page for a visitor who is not
 *     logged in, so a cache that honours it does not keep the panel past
 *     its moment (it adds nothing to the HTML);
 *   - once a day (00:10 site time) schedules any moment event that is
 *     missing (a moment typed before this version, an event lost).
 *
 * It runs whatever the Clean Room section and the "Show real quarantine
 * dates on fish pages" switch say: it fixes a fault of the page as it was.
 *
 * @package FisHotel\Misc\Sections\Coming_Soon
 */

namespace FisHotel\Misc\Sections\Coming_Soon;

use FisHotel\Misc\Page_Purge;

defined( 'ABSPATH' ) || exit;

/**
 * Class Moment
 */
class Moment {

	/**
	 * The product meta of the moment (UNIX time).
	 *
	 * @var string
	 */
	const META_KEY = '_fh_release_datetime';

	/**
	 * The single event at the moment + 1 s (args: [ product id ]).
	 *
	 * @var string
	 */
	const HOOK = 'fishotel_cs_moment';

	/**
	 * What other code listens to at the moment.
	 *
	 * @var string
	 */
	const REACHED = 'fishotel_cs_moment_reached';

	/**
	 * The daily check for missing events.
	 *
	 * @var string
	 */
	const DAILY_HOOK = 'fishotel_cs_moment_daily';

	/**
	 * The shortest cache lifetime sent.
	 *
	 * @var int
	 */
	const MIN_MAXAGE = 60;

	/**
	 * At most this many products are looked at by the daily check.
	 *
	 * @var int
	 */
	const DAILY_LIMIT = 500;

	/**
	 * Hooks (once per request).
	 */
	public static function register() {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;
		Page_Purge::register();
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'meta_changed' ), 10, 3 );
		}
		add_action( self::HOOK, array( self::class, 'fire' ), 10, 1 );
		add_action( self::DAILY_HOOK, array( self::class, 'ensure_all' ), 10, 0 );
		add_action( 'template_redirect', array( self::class, 'send_header' ), 1, 0 );
		self::schedule_daily();
	}

	/**
	 * added / updated / deleted_post_meta: the moment of a product moved.
	 *
	 * @param int|int[] $meta_id   Meta id(s) (unused).
	 * @param int       $object_id Post id.
	 * @param string    $meta_key  Meta key.
	 */
	public static function meta_changed( $meta_id = 0, $object_id = 0, $meta_key = '' ) {
		unset( $meta_id );
		if ( self::META_KEY !== (string) $meta_key || (int) $object_id <= 0 ) {
			return;
		}
		self::reschedule( (int) $object_id );
	}

	/**
	 * Exactly one event for a moment ahead, none otherwise.
	 *
	 * @param int $product_id Product id.
	 * @param int $now        UNIX time (0 = now).
	 * @return int The event's time (0 = none).
	 */
	public static function reschedule( $product_id, $now = 0 ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 || ! function_exists( 'wp_schedule_single_event' ) ) {
			return 0;
		}
		$now = $now > 0 ? (int) $now : time();
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::HOOK, array( $product_id ) );
		}
		$ts = (int) get_post_meta( $product_id, self::META_KEY, true );
		if ( $ts <= $now ) {
			return 0;
		}
		wp_schedule_single_event( $ts + 1, self::HOOK, array( $product_id ) );
		return $ts + 1;
	}

	/**
	 * The moment + 1 s: tell the Clean Room, then purge the page now.
	 *
	 * @param int $product_id Product id.
	 * @return string What the purge did.
	 */
	public static function fire( $product_id = 0 ) {
		$product_id = (int) $product_id;
		if ( $product_id <= 0 ) {
			return 'none';
		}
		try {
			do_action( self::REACHED, $product_id );
		} catch ( \Throwable $e ) {
			unset( $e ); // The purge below must run whatever a listener did.
		}
		return Page_Purge::product( $product_id, true );
	}

	/**
	 * The daily check: every product whose moment is ahead has its event.
	 *
	 * @param int $now UNIX time (0 = now).
	 * @return int How many were scheduled.
	 */
	public static function ensure_all( $now = 0 ) {
		if ( ! function_exists( 'get_posts' ) || ! function_exists( 'wp_next_scheduled' ) ) {
			return 0;
		}
		$now = $now > 0 ? (int) $now : time();
		try {
			$ids = get_posts(
				array(
					'post_type'        => 'product',
					'post_status'      => 'any',
					'fields'           => 'ids',
					'posts_per_page'   => self::DAILY_LIMIT,
					'no_found_rows'    => true,
					'suppress_filters' => true,
					'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- once a day, in cron.
						array(
							'key'     => self::META_KEY,
							'value'   => $now,
							'compare' => '>',
							'type'    => 'NUMERIC',
						),
					),
				)
			);
		} catch ( \Throwable $e ) {
			return 0;
		}
		$made = 0;
		foreach ( (array) $ids as $id ) {
			$ts = (int) get_post_meta( (int) $id, self::META_KEY, true );
			if ( $ts > $now && ! wp_next_scheduled( self::HOOK, array( (int) $id ) ) ) {
				wp_schedule_single_event( $ts + 1, self::HOOK, array( (int) $id ) );
				$made++;
			}
		}
		return $made;
	}

	/**
	 * The next 00:10 in the site zone.
	 *
	 * @param int $now UNIX time.
	 * @return int
	 */
	public static function next_ten_past_midnight( $now ) {
		$tz   = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$at   = ( new \DateTimeImmutable( '@' . (int) $now ) )->setTimezone( $tz );
		$next = $at->setTime( 0, 10, 0 );
		if ( $next->getTimestamp() <= (int) $now ) {
			$next = $next->modify( '+1 day' )->setTime( 0, 10, 0 );
		}
		return $next->getTimestamp();
	}

	/**
	 * Arm the daily check (at `init`: wp_schedule_event() reads the
	 * schedules, which WooCommerce names in its language).
	 */
	public static function schedule_daily() {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) || wp_next_scheduled( self::DAILY_HOOK ) ) {
			return;
		}
		if ( function_exists( 'did_action' ) && ! did_action( 'init' ) ) {
			add_action( 'init', array( self::class, 'schedule_daily' ), 20, 0 );
			return;
		}
		wp_schedule_event( self::next_ten_past_midnight( time() ), 'daily', self::DAILY_HOOK );
		// The first time (just updated, or the section switched back on): moments already typed get their
		// event now, not only after the next 00:10.
		if ( function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time(), self::DAILY_HOOK );
		}
	}

	/**
	 * The cache lifetime of a Coming Soon page: the seconds to the
	 * moment, at least 60; 0 = no header (no moment ahead).
	 *
	 * @param int $moment UNIX time of the moment (0 = none).
	 * @param int $now    UNIX time.
	 * @return int
	 */
	public static function max_age( $moment, $now ) {
		$moment = (int) $moment;
		if ( $moment <= (int) $now ) {
			return 0;
		}
		return max( self::MIN_MAXAGE, $moment - (int) $now );
	}

	/**
	 * Whether this visitor's page holds something of their own: a cart
	 * or a shop session (WooCommerce's cookies), or a notice waiting to be
	 * shown ("… has been added to your cart"). Such a page must never be
	 * marked shareable.
	 *
	 * @param array|null $cookies The request's cookies (null = $_COOKIE).
	 * @return bool
	 */
	public static function personal( $cookies = null ) {
		$cookies = is_array( $cookies ) ? $cookies : ( isset( $_COOKIE ) && is_array( $_COOKIE ) ? $_COOKIE : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- names only.
		foreach ( array_keys( $cookies ) as $name ) {
			$name = (string) $name;
			if ( 'woocommerce_items_in_cart' === $name || 'woocommerce_cart_hash' === $name || 0 === strpos( $name, 'wp_woocommerce_session_' ) ) {
				return true;
			}
		}
		if ( function_exists( 'wc_notice_count' ) ) {
			try {
				if ( (int) wc_notice_count() > 0 ) {
					return true;
				}
			} catch ( \Throwable $e ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * template_redirect: a Coming Soon product's page, for a visitor who
	 * is not logged in and has no cart, shop session or notice, says how
	 * long a shared cache may keep it.
	 *
	 * @return string The header sent ('' = none).
	 */
	public static function send_header() {
		if ( ! function_exists( 'is_singular' ) || ! is_singular( 'product' ) || ( function_exists( 'is_user_logged_in' ) && is_user_logged_in() ) || self::personal() ) {
			return '';
		}
		$id  = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		$age = self::max_age( $id > 0 ? (int) get_post_meta( $id, self::META_KEY, true ) : 0, time() );
		if ( $age <= 0 ) {
			return '';
		}
		$header = 'Cache-Control: public, s-maxage=' . $age;
		if ( ! headers_sent() ) {
			header( $header );
		}
		return $header;
	}
}
