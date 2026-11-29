<?php
/**
 * Public store — the edge of Public_Facts: works a product's public facts
 * out in wp-admin and cron (never on a shop page), keeps them in ONE
 * option, and — only when an answer changed — fires
 * do_action( 'fishotel_cleanroom_public_facts_changed', $product_id ) and
 * purges that product's page (Page_Purge). The shop page reads the stored
 * answer (read()) and runs no Clean Room query.
 *
 * Stored (not autoloaded):
 *   fishotel_cleanroom_public_facts       { day: Y-m-d of the last full pass,
 *                                          facts: { product id: Public_Facts::facts() } }
 *   fishotel_cleanroom_public_facts_wait  product ids waiting for the next pass
 *   fishotel_cleanroom_public_facts_later groups / fish orders a shopper's request
 *                                          touched, looked up by the next pass
 *
 * Nothing is written on a product (a duplicated product must not inherit
 * dates) and nothing already stored elsewhere is changed. The answers are
 * read as nothing once the last full pass is more than two days old.
 *
 * When a product is worked out again:
 *   - a Clean Room event (a move, cleared by hand, a group's own sale
 *     date, a check-in correction), a group's product / size edited, a hold
 *     by hand made or released, the fish order's "Goes on sale" saved, the
 *     Coming Soon moment changed, the stock changed in wp-admin: collected,
 *     worked out at `shutdown` — at most 20 products per request, the rest
 *     wait for the next pass;
 *   - the same in a shopper's request (stock, an order): only the waiting
 *     list;
 *   - the layout (a building's area, a tank's building or status, a
 *     temporary tank): every product with an open group waits, and a pass
 *     runs a minute later;
 *   - the Coming Soon moment (fishotel_cs_moment_reached): at once, with
 *     no purge of its own (the Coming Soon section purges right after);
 *   - hourly: the waiting list; daily at 00:10 site time: every product
 *     with an open group or a stored answer (sale dates flip at site
 *     midnight), and the day is written.
 *
 * All of it is hooked only while "Show real quarantine dates on fish
 * pages" is ticked; switching it on runs a full pass at once (cron).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Page_Purge;

defined( 'ABSPATH' ) || exit;

/**
 * Class Public_Store
 */
class Public_Store {

	/**
	 * The settings key of the switch (off after the update).
	 *
	 * @var string
	 */
	const SETTING = 'public_dates';

	const OPTION         = 'fishotel_cleanroom_public_facts';
	const WAIT_OPTION    = 'fishotel_cleanroom_public_facts_wait';
	const LATER_OPTION   = 'fishotel_cleanroom_public_facts_later';
	const HOURLY_HOOK    = 'fishotel_cleanroom_public_facts_hourly';
	const DAILY_HOOK     = 'fishotel_cleanroom_public_facts_daily';
	const SOON_HOOK      = 'fishotel_cleanroom_public_facts_soon';
	const CHANGED_ACTION = 'fishotel_cleanroom_public_facts_changed';

	/**
	 * The actions the Store and the fish order page fire.
	 */
	const STAY_FIELDS_ACTION = 'fishotel_cleanroom_stay_fields_updated';
	const SALE_DATE_ACTION   = 'fishotel_cleanroom_order_sale_date_saved';
	const LAYOUT_ACTION      = 'fishotel_cleanroom_layout_changed';

	/**
	 * Answers older than this many days (the last full pass) read as nothing.
	 *
	 * @var int
	 */
	const STALE_DAYS = 2;

	/**
	 * At most this many products are worked out in one wp-admin request.
	 *
	 * @var int
	 */
	const ADMIN_LIMIT = 20;

	/**
	 * At most this many products in one hourly pass; the waiting list holds
	 * at most WAIT_MAX.
	 */
	const HOURLY_LIMIT = 300;
	const WAIT_MAX     = 5000;

	/**
	 * What this request collected: product ids, stay ids, fish order ids.
	 *
	 * @var array
	 */
	private static $pending = array(
		'products' => array(),
		'stays'    => array(),
		'orders'   => array(),
	);

	/**
	 * Whether the shutdown pass is hooked.
	 *
	 * @var bool
	 */
	private static $shutdown = false;

	/**
	 * A store to use instead of the real one (the tests' stand-in).
	 *
	 * @var object|null
	 */
	public static $store = null;

	/* ============================================================== */
	/*  On, off                                                        */
	/* ============================================================== */

	/**
	 * Whether the switch is on.
	 *
	 * @param array $settings Settings::get().
	 * @return bool
	 */
	public static function enabled( array $settings ) {
		return ! empty( $settings[ self::SETTING ] );
	}

	/**
	 * Hooks — from the section's boot only. Nothing is read here.
	 *
	 * @param array $settings Settings::get().
	 */
	public static function register( array $settings ) {
		add_action( 'update_option_' . Clean_Room::OPTION_KEY, array( self::class, 'settings_saved' ), 10, 2 );
		add_action( self::SOON_HOOK, array( self::class, 'hourly' ), 10, 0 );
		add_action( self::HOURLY_HOOK, array( self::class, 'hourly' ), 10, 0 );
		add_action( self::DAILY_HOOK, array( self::class, 'daily' ), 10, 0 );
		if ( ! self::enabled( $settings ) ) {
			self::unschedule();
			return;
		}
		Page_Purge::register();

		add_action( 'fishotel_cleanroom_event_recorded', array( self::class, 'on_event' ), 10, 1 );
		add_action( self::STAY_FIELDS_ACTION, array( self::class, 'on_stay_fields' ), 10, 3 );
		add_action( self::SALE_DATE_ACTION, array( self::class, 'on_order_sale_date' ), 10, 1 );
		add_action( self::LAYOUT_ACTION, array( self::class, 'on_layout' ), 10, 0 );
		add_action( 'fishotel_cs_moment_reached', array( self::class, 'on_moment' ), 10, 1 );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( self::class, 'on_meta' ), 10, 3 );
		}
		add_action( 'woocommerce_product_set_stock', array( self::class, 'on_stock' ), 10, 1 );
		add_action( 'woocommerce_variation_set_stock', array( self::class, 'on_stock' ), 10, 1 );
		add_action( 'woocommerce_update_product', array( self::class, 'on_product' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( self::class, 'on_order' ), 30, 1 );
		add_action( 'update_option_' . Holds::OPTION, array( self::class, 'on_holds' ), 10, 2 );
		self::schedule();
	}

	/**
	 * Arm the hourly pass and the daily pass at 00:10 site time (at
	 * `init`, as Reserve_Shop::schedule()).
	 */
	public static function schedule() {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_schedule_event' ) ) {
			return;
		}
		if ( function_exists( 'did_action' ) && ! did_action( 'init' ) ) {
			add_action( 'init', array( self::class, 'schedule' ), 20, 0 );
			return;
		}
		if ( ! wp_next_scheduled( self::HOURLY_HOOK ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::HOURLY_HOOK );
		}
		if ( ! wp_next_scheduled( self::DAILY_HOOK ) ) {
			wp_schedule_event( self::next_ten_past_midnight( time() ), 'daily', self::DAILY_HOOK );
		}
	}

	/**
	 * Drop the passes (the switch off, the section off).
	 */
	public static function unschedule() {
		if ( ! function_exists( 'wp_next_scheduled' ) || ! function_exists( 'wp_clear_scheduled_hook' ) ) {
			return;
		}
		foreach ( array( self::HOURLY_HOOK, self::DAILY_HOOK, self::SOON_HOOK ) as $hook ) {
			if ( wp_next_scheduled( $hook ) ) {
				wp_clear_scheduled_hook( $hook );
			}
		}
	}

	/**
	 * The next 00:10 in the site zone.
	 *
	 * @param int $now UNIX time.
	 * @return int
	 */
	public static function next_ten_past_midnight( $now ) {
		$at   = ( new \DateTimeImmutable( '@' . (int) $now ) )->setTimezone( Clean_Room::timezone() );
		$next = $at->setTime( 0, 10, 0 );
		if ( $next->getTimestamp() <= (int) $now ) {
			$next = $next->modify( '+1 day' )->setTime( 0, 10, 0 );
		}
		return $next->getTimestamp();
	}

	/**
	 * update_option of the settings: switched on — a full pass at once
	 * (in cron, not in this request).
	 *
	 * @param mixed $old Old settings.
	 * @param mixed $new New settings.
	 */
	public static function settings_saved( $old = array(), $new = array() ) {
		$was = is_array( $old ) && ! empty( $old[ self::SETTING ] );
		$now = is_array( $new ) && ! empty( $new[ self::SETTING ] );
		if ( $now && ! $was && function_exists( 'wp_schedule_single_event' ) ) {
			wp_schedule_single_event( time(), self::DAILY_HOOK );
		}
	}

	/* ============================================================== */
	/*  The shop's read                                                */
	/* ============================================================== */

	/**
	 * The stored answer of a product: one option read, no Clean Room
	 * query. Null when nothing is stored, the last full pass is more than
	 * two days old, or what is stored does not have the exact shape.
	 *
	 * @param int    $product_id Product id.
	 * @param string $today      Site date.
	 * @return array|null Public_Facts::facts().
	 */
	public static function read( $product_id, $today ) {
		$stored = function_exists( 'get_option' ) ? get_option( self::OPTION, null ) : null;
		if ( ! is_array( $stored ) || ! Public_Facts::is_day( $stored['day'] ?? null ) || ! Public_Facts::is_day( $today ) ) {
			return null;
		}
		if ( strcmp( (string) $stored['day'], Public_Facts::add_days( (string) $today, -self::STALE_DAYS ) ) < 0 ) {
			return null; // Stale: the passes stopped.
		}
		$facts = isset( $stored['facts'] ) && is_array( $stored['facts'] ) ? ( $stored['facts'][ (int) $product_id ] ?? null ) : null;
		return Public_Facts::from_stored( $facts );
	}

	/* ============================================================== */
	/*  Working it out (wp-admin and cron)                             */
	/* ============================================================== */

	/**
	 * The store to read from.
	 *
	 * @return object
	 */
	private static function store() {
		return null !== self::$store ? self::$store : new Store();
	}

	/**
	 * What WooCommerce says of a product: its stock (the whole, and by
	 * size) and the size keys of its variations. Null when it is no
	 * product, or a variation.
	 *
	 * @param int $product_id Product id.
	 * @return array{all: int|null, sizes: array<string, int|null>, keys: string[]}|null
	 */
	public static function shop( $product_id ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$product = wc_get_product( (int) $product_id );
		if ( ! is_object( $product ) || ( method_exists( $product, 'is_type' ) && $product->is_type( 'variation' ) ) ) {
			return null;
		}
		$parent = method_exists( $product, 'managing_stock' ) && $product->managing_stock() ? (int) $product->get_stock_quantity() : null;
		if ( ! method_exists( $product, 'is_type' ) || ! $product->is_type( 'variable' ) ) {
			return array(
				'all'   => $parent,
				'sizes' => array(),
				'keys'  => array(),
			);
		}
		$all     = $parent;
		$unknown = false;
		$by_size = array();
		foreach ( (array) $product->get_children() as $child ) {
			$variation = wc_get_product( (int) $child );
			if ( ! is_object( $variation ) ) {
				continue;
			}
			$key = '';
			foreach ( (array) $variation->get_attributes() as $attribute => $value ) {
				if ( Sizes::matches( (string) $attribute ) && is_scalar( $value ) && '' !== (string) $value ) {
					$key = Sizes::slug( (string) $value );
					break;
				}
			}
			$own = $variation->managing_stock() && (int) $variation->get_stock_managed_by_id() === (int) $child;
			if ( $own ) {
				$qty = (int) $variation->get_stock_quantity();
				$all = null === $all ? $qty : $all + $qty;
				$src = array( 'own', $qty );
			} elseif ( null !== $parent ) {
				$src = array( 'parent', $parent );
			} else {
				$unknown = true;
				$src     = array( 'none', null );
			}
			if ( '' !== $key ) {
				$by_size[ $key ][] = $src;
			}
		}
		$sizes = array();
		foreach ( $by_size as $key => $sources ) {
			$kinds = array_values( array_unique( array_column( $sources, 0 ) ) );
			if ( array( 'own' ) === $kinds ) {
				$sizes[ $key ] = array_sum( array_column( $sources, 1 ) );
			} elseif ( array( 'parent' ) === $kinds ) {
				$sizes[ $key ] = $parent;
			} else {
				$sizes[ $key ] = null; // Not counted, or counted in two places: not known.
			}
		}
		return array(
			'all'   => $unknown ? null : $all,
			'sizes' => $sizes,
			'keys'  => array_keys( $by_size ),
		);
	}

	/**
	 * Everything Public_Facts::build() needs for a product, read from the
	 * store, the Reserve counts and the shop. Null when it is no product.
	 *
	 * @param object $store      Store or stand-in.
	 * @param int    $product_id Product id.
	 * @param array  $settings   Settings::get().
	 * @param string $today      Site date.
	 * @param int    $now        UNIX time.
	 * @param array  $shop       shop() (tests hand it in; null = read it).
	 * @return array|null
	 */
	public static function inputs( $store, $product_id, array $settings, $today, $now, $shop = null ) {
		$product_id = (int) $product_id;
		$shop       = is_array( $shop ) ? $shop : self::shop( $product_id );
		if ( $product_id <= 0 || ! is_array( $shop ) ) {
			return null;
		}
		$stays = array();
		foreach ( (array) $store->stays_for_product( $product_id, $today, $settings ) as $stay ) {
			if ( 'closed' !== (string) ( $stay['status'] ?? '' ) ) {
				$stays[] = $stay;
			}
		}
		$named = array();
		$title = function_exists( 'get_the_title' ) ? html_entity_decode( (string) get_the_title( $product_id ), ENT_QUOTES, 'UTF-8' ) : '';
		if ( '' !== Sold_Line::norm( $title ) ) {
			foreach ( (array) $store->open_stays( array( 'species' => $title ), $today, $settings ) as $stay ) {
				if ( empty( $stay['product_id'] ) && Sold_Line::norm( $stay['species'] ?? '' ) === Sold_Line::norm( $title ) ) {
					$named[] = $stay;
				}
			}
		}
		$groups = array_merge( $stays, $named );
		$ids    = array_map( 'intval', array_column( $groups, 'id' ) );
		$moves  = array();
		foreach ( $ids ? (array) $store->move_events( $ids ) : array() as $event ) {
			$moves[ (int) $event['stay_id'] ][] = $event;
		}
		$reserve = Reserve_Shop::enabled( $settings );
		$counts  = $reserve && $groups ? (array) ( Reserve_Shop::ensure( $store, $settings )['counts'] ?? array() ) : array();

		return array(
			'today'     => (string) $today,
			'now'       => (int) $now,
			'tz'        => Clean_Room::timezone(),
			'moment'    => function_exists( 'get_post_meta' ) ? (int) get_post_meta( $product_id, Public_Facts::RELEASE_META, true ) : 0,
			'stays'     => $stays,
			'named'     => $named,
			'clean_ids' => $groups ? array_map( 'intval', array_column( Feeding::clean_stays( $groups, (array) $store->tanks() ), 'id' ) ) : array(),
			'moves'     => $moves,
			'areas'     => $groups ? (array) $store->tank_areas() : array(),
			'counts'    => $counts,
			'reserve'   => $reserve,
			'stock'     => array(
				'all'   => $shop['all'],
				'sizes' => $shop['sizes'],
			),
			'size_keys' => $shop['keys'],
			'days'      => Public_Facts::days(),
		);
	}

	/**
	 * A product worked out: Public_Facts::build() of its inputs.
	 *
	 * @param object $store      Store or stand-in.
	 * @param int    $product_id Product id.
	 * @param array  $settings   Settings::get().
	 * @param string $today      Site date ('' = today).
	 * @param int    $now        UNIX time (0 = now).
	 * @param array  $shop       shop() (null = read it).
	 * @return array{facts: array|null, why: array}
	 */
	public static function work( $store, $product_id, array $settings, $today = '', $now = 0, $shop = null ) {
		$today = Public_Facts::is_day( $today ) ? (string) $today : Clean_Room::today();
		$now   = $now > 0 ? (int) $now : time();
		try {
			$in = self::inputs( $store, $product_id, $settings, $today, $now, $shop );
			return null === $in ? array(
				'facts' => null,
				'why'   => array( 'none' => true ),
			) : Public_Facts::build( $in );
		} catch ( \Throwable $e ) {
			return array(
				'facts' => null,
				'why'   => array( 'none' => true ),
			);
		}
	}

	/**
	 * The stored option, in its shape.
	 *
	 * @return array{day: string, facts: array}
	 */
	public static function stored() {
		$stored = function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
		return array(
			'day'   => is_array( $stored ) && Public_Facts::is_day( $stored['day'] ?? null ) ? (string) $stored['day'] : '',
			'facts' => is_array( $stored ) && isset( $stored['facts'] ) && is_array( $stored['facts'] ) ? $stored['facts'] : array(),
		);
	}

	/**
	 * Work some products out again; save, fire and purge the ones whose
	 * answer changed (and only those).
	 *
	 * @param int[] $ids  Product ids.
	 * @param array $opts purge (bool, default true), day (write this Y-m-d as the last full pass),
	 *                    today, now, shop (product id => shop(), tests), store.
	 * @return int[] The products whose answer changed.
	 */
	public static function rework( array $ids, array $opts = array() ) {
		$store    = isset( $opts['store'] ) ? $opts['store'] : self::store();
		$settings = Settings::get();
		$today    = Public_Facts::is_day( $opts['today'] ?? null ) ? (string) $opts['today'] : Clean_Room::today();
		$now      = (int) ( $opts['now'] ?? 0 ) > 0 ? (int) $opts['now'] : time();
		$stored   = self::stored();
		$changed  = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ) as $id ) {
			$shop  = isset( $opts['shop'] ) && is_array( $opts['shop'] ) ? ( $opts['shop'][ $id ] ?? null ) : null;
			$built = self::work( $store, $id, $settings, $today, $now, $shop );
			$new   = $built['facts'];
			$old   = Public_Facts::from_stored( $stored['facts'][ $id ] ?? null );
			if ( $new === $old ) {
				continue;
			}
			if ( null === $new ) {
				unset( $stored['facts'][ $id ] );
			} else {
				$stored['facts'][ $id ] = $new;
			}
			$changed[] = $id;
		}
		$day = Public_Facts::is_day( $opts['day'] ?? null ) ? (string) $opts['day'] : '';
		if ( ( $changed || '' !== $day ) && function_exists( 'update_option' ) ) {
			if ( '' !== $day ) {
				$stored['day'] = $day;
			}
			update_option( self::OPTION, $stored, false );
		}
		foreach ( $changed as $id ) {
			do_action( self::CHANGED_ACTION, $id );
			if ( ! array_key_exists( 'purge', $opts ) || ! empty( $opts['purge'] ) ) {
				Page_Purge::product( $id, false, $now );
			}
		}
		return $changed;
	}

	/* ============================================================== */
	/*  Collecting                                                     */
	/* ============================================================== */

	/**
	 * Whether this request is the back office: a wp-admin screen, an AJAX
	 * call of somebody logged in (the phone's acts too — each one checks
	 * its own capability), cron, WP-CLI. Asks no capability of its own.
	 *
	 * @return bool
	 */
	public static function back_office() {
		if ( ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return true;
		}
		if ( ! function_exists( 'is_admin' ) || ! is_admin() ) {
			return false; // A shop page, the REST API, a checkout.
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return function_exists( 'is_user_logged_in' ) && is_user_logged_in();
		}
		return true;
	}

	/**
	 * What this request collected (the tests read it).
	 *
	 * @return array
	 */
	public static function pending() {
		return self::$pending;
	}

	/**
	 * Forget what this request collected.
	 */
	public static function reset() {
		self::$pending  = array(
			'products' => array(),
			'stays'    => array(),
			'orders'   => array(),
		);
		self::$shutdown = false;
	}

	/**
	 * Collect a product, a stay or a fish order: worked out at shutdown in
	 * the back office, only put on the waiting list in a shopper's request.
	 *
	 * @param string $kind products|stays|orders.
	 * @param int    $id   Id.
	 */
	public static function collect( $kind, $id ) {
		$id = (int) $id;
		if ( $id <= 0 || ! isset( self::$pending[ $kind ] ) ) {
			return;
		}
		if ( ! self::back_office() ) {
			// A shopper's request reads no Clean Room table: a product waits as it is, a group or a fish
			// order waits to be looked up by the next pass.
			if ( 'products' === $kind ) {
				self::wait( array( $id ) );
			} else {
				self::wait_later( $kind, $id );
			}
			return;
		}
		self::$pending[ $kind ][ $id ] = true;
		if ( ! self::$shutdown && function_exists( 'add_action' ) ) {
			self::$shutdown = true;
			add_action( 'shutdown', array( self::class, 'shutdown' ), 20, 0 );
		}
	}

	/**
	 * Put products on the waiting list.
	 *
	 * @param int[] $ids Product ids.
	 */
	public static function wait( array $ids ) {
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}
		$list = get_option( self::WAIT_OPTION, array() );
		$list = is_array( $list ) ? array_map( 'intval', $list ) : array();
		$all  = array_values( array_unique( array_filter( array_merge( $list, array_map( 'intval', $ids ) ) ) ) );
		if ( $all !== $list ) {
			update_option( self::WAIT_OPTION, array_slice( $all, 0, self::WAIT_MAX ), false );
		}
	}

	/**
	 * A group or a fish order collected in a shopper's request: kept for
	 * the next pass to look up.
	 *
	 * @param string $kind stays|orders.
	 * @param int    $id   Id.
	 */
	private static function wait_later( $kind, $id ) {
		if ( ! function_exists( 'get_option' ) ) {
			return;
		}
		$later = get_option( self::LATER_OPTION, array() );
		$later = is_array( $later ) ? $later : array();
		$list  = isset( $later[ $kind ] ) && is_array( $later[ $kind ] ) ? array_map( 'intval', $later[ $kind ] ) : array();
		if ( in_array( (int) $id, $list, true ) || count( $list ) >= self::WAIT_MAX ) {
			return;
		}
		$list[]         = (int) $id;
		$later[ $kind ] = $list;
		update_option( self::LATER_OPTION, $later, false );
	}

	/**
	 * What waits to be looked up, as pending() has it — and forgotten.
	 *
	 * @return array
	 */
	private static function take_later() {
		$later = function_exists( 'get_option' ) ? get_option( self::LATER_OPTION, array() ) : array();
		if ( ! is_array( $later ) || ! $later ) {
			return array();
		}
		update_option( self::LATER_OPTION, array(), false );
		$out = array();
		foreach ( array( 'stays', 'orders' ) as $kind ) {
			$out[ $kind ] = array_fill_keys( array_map( 'intval', (array) ( $later[ $kind ] ?? array() ) ), true );
		}
		return $out;
	}

	/**
	 * The products of what was collected (stays → their product, or the
	 * product named like an unlinked group; fish orders → the products of
	 * their open groups).
	 *
	 * @param object $store   Store or stand-in.
	 * @param array  $pending pending().
	 * @return int[]
	 */
	public static function products_of( $store, array $pending ) {
		$settings = Settings::get();
		$today    = Clean_Room::today();
		$ids      = array_keys( (array) ( $pending['products'] ?? array() ) );
		$names    = array();
		foreach ( array_keys( (array) ( $pending['stays'] ?? array() ) ) as $stay_id ) {
			$stay = $store->stay( (int) $stay_id, $today, $settings );
			if ( ! is_array( $stay ) ) {
				continue;
			}
			if ( ! empty( $stay['product_id'] ) ) {
				$ids[] = (int) $stay['product_id'];
			} elseif ( '' !== trim( (string) ( $stay['species'] ?? '' ) ) ) {
				$names[] = (string) $stay['species'];
			}
		}
		foreach ( array_keys( (array) ( $pending['orders'] ?? array() ) ) as $order_id ) {
			foreach ( (array) $store->open_stays( array( 'order_id' => (int) $order_id ), $today, $settings ) as $stay ) {
				if ( ! empty( $stay['product_id'] ) ) {
					$ids[] = (int) $stay['product_id'];
				} elseif ( '' !== trim( (string) ( $stay['species'] ?? '' ) ) ) {
					$names[] = (string) $stay['species'];
				}
			}
		}
		if ( $names && method_exists( $store, 'products_titled' ) ) {
			foreach ( (array) $store->products_titled( $names ) as $found ) {
				$ids = array_merge( $ids, array_map( 'intval', (array) $found ) );
			}
		}
		return array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
	}

	/**
	 * shutdown: work out what this request collected — at most 20
	 * products, the rest wait.
	 *
	 * @return int[] Changed products.
	 */
	public static function shutdown() {
		$pending = self::$pending;
		self::reset();
		try {
			$store = self::store();
			$ids   = self::products_of( $store, $pending );
			if ( count( $ids ) > self::ADMIN_LIMIT ) {
				self::wait( array_slice( $ids, self::ADMIN_LIMIT ) );
				$ids = array_slice( $ids, 0, self::ADMIN_LIMIT );
			}
			return $ids ? self::rework( $ids, array( 'store' => $store ) ) : array();
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Every product with an open group (linked, or named like an unlinked one).
	 *
	 * @param object $store Store or stand-in.
	 * @return int[]
	 */
	public static function open_products( $store ) {
		$ids   = array();
		$names = array();
		foreach ( (array) $store->open_stays( array( 'limit' => 2000 ), Clean_Room::today(), Settings::get() ) as $stay ) {
			if ( ! empty( $stay['product_id'] ) ) {
				$ids[] = (int) $stay['product_id'];
			} elseif ( '' !== trim( (string) ( $stay['species'] ?? '' ) ) ) {
				$names[] = (string) $stay['species'];
			}
		}
		if ( $names && method_exists( $store, 'products_titled' ) ) {
			foreach ( (array) $store->products_titled( $names ) as $found ) {
				$ids = array_merge( $ids, array_map( 'intval', (array) $found ) );
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/* ============================================================== */
	/*  The passes                                                     */
	/* ============================================================== */

	/**
	 * Hourly (and a minute after a layout change): the waiting list.
	 *
	 * @return int[] Changed products.
	 */
	public static function hourly() {
		if ( ! self::enabled( Settings::get() ) ) {
			return array();
		}
		$later = self::take_later();
		if ( $later ) {
			try {
				self::wait( self::products_of( self::store(), $later ) );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		$list = get_option( self::WAIT_OPTION, array() );
		$list = is_array( $list ) ? array_values( array_unique( array_filter( array_map( 'intval', $list ) ) ) ) : array();
		if ( ! $list ) {
			return array();
		}
		update_option( self::WAIT_OPTION, array_slice( $list, self::HOURLY_LIMIT ), false );
		try {
			return self::rework( array_slice( $list, 0, self::HOURLY_LIMIT ) );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Daily at 00:10 site time: every product with an open group or a
	 * stored answer, the waiting list, the missing moment events; the day
	 * is written.
	 *
	 * @param array $opts today, now, shop, store (tests).
	 * @return int[] Changed products.
	 */
	public static function daily( array $opts = array() ) {
		if ( ! self::enabled( Settings::get() ) ) {
			return array();
		}
		try {
			$store = isset( $opts['store'] ) ? $opts['store'] : self::store();
			$later = self::take_later();
			$wait  = get_option( self::WAIT_OPTION, array() );
			$ids   = array_merge( $later ? self::products_of( $store, $later ) : array(), self::open_products( $store ), array_map( 'intval', array_keys( self::stored()['facts'] ) ), is_array( $wait ) ? array_map( 'intval', $wait ) : array() );
			update_option( self::WAIT_OPTION, array(), false );
			$today = Public_Facts::is_day( $opts['today'] ?? null ) ? (string) $opts['today'] : Clean_Room::today();
			$out   = self::rework( $ids, array_merge( $opts, array( 'store' => $store, 'day' => $today ) ) );
		} catch ( \Throwable $e ) {
			$out = array();
		}
		if ( class_exists( '\FisHotel\Misc\Sections\Coming_Soon\Moment' ) ) {
			\FisHotel\Misc\Sections\Coming_Soon\Moment::ensure_all();
		}
		return $out;
	}

	/* ============================================================== */
	/*  The hooks                                                      */
	/* ============================================================== */

	/**
	 * fishotel_cleanroom_event_recorded.
	 *
	 * @param int $stay_id Stay id.
	 */
	public static function on_event( $stay_id = 0 ) {
		self::collect( 'stays', (int) $stay_id );
	}

	/**
	 * fishotel_cleanroom_stay_fields_updated: the product before and after.
	 *
	 * @param int $stay_id Stay id.
	 * @param int $old_id  Product before.
	 * @param int $new_id  Product after.
	 */
	public static function on_stay_fields( $stay_id = 0, $old_id = 0, $new_id = 0 ) {
		self::collect( 'stays', (int) $stay_id );
		self::collect( 'products', (int) $old_id );
		self::collect( 'products', (int) $new_id );
	}

	/**
	 * fishotel_cleanroom_order_sale_date_saved.
	 *
	 * @param int $order_id Fish order id.
	 */
	public static function on_order_sale_date( $order_id = 0 ) {
		self::collect( 'orders', (int) $order_id );
	}

	/**
	 * fishotel_cleanroom_layout_changed: every product with an open group
	 * waits; a pass runs a minute later.
	 */
	public static function on_layout() {
		try {
			self::wait( self::open_products( self::store() ) );
		} catch ( \Throwable $e ) {
			return;
		}
		if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( self::SOON_HOOK ) ) {
			wp_schedule_single_event( time() + 60, self::SOON_HOOK );
		}
	}

	/**
	 * fishotel_cs_moment_reached: at once, no purge (the Coming Soon
	 * section purges right after).
	 *
	 * @param int $product_id Product id.
	 */
	public static function on_moment( $product_id = 0 ) {
		if ( (int) $product_id > 0 ) {
			self::rework( array( (int) $product_id ), array( 'purge' => false ) );
		}
	}

	/**
	 * added / updated / deleted_post_meta of the Coming Soon moment.
	 *
	 * @param int|int[] $meta_id   Meta id(s) (unused).
	 * @param int       $object_id Post id.
	 * @param string    $meta_key  Key.
	 */
	public static function on_meta( $meta_id = 0, $object_id = 0, $meta_key = '' ) {
		unset( $meta_id );
		if ( Public_Facts::RELEASE_META === (string) $meta_key ) {
			self::collect( 'products', (int) $object_id );
		}
	}

	/**
	 * The parent product of a product or variation (object or id).
	 *
	 * @param mixed $product Product.
	 * @return int
	 */
	private static function parent_of( $product ) {
		if ( is_numeric( $product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $product );
		}
		if ( ! is_object( $product ) || ! method_exists( $product, 'get_id' ) ) {
			return 0;
		}
		if ( method_exists( $product, 'get_parent_id' ) && (int) $product->get_parent_id() > 0 ) {
			return (int) $product->get_parent_id();
		}
		return (int) $product->get_id();
	}

	/**
	 * woocommerce_product_set_stock / woocommerce_variation_set_stock.
	 *
	 * @param mixed $product The product or variation.
	 */
	public static function on_stock( $product = null ) {
		self::collect( 'products', self::parent_of( $product ) );
	}

	/**
	 * woocommerce_update_product.
	 *
	 * @param int $product_id Product id.
	 */
	public static function on_product( $product_id = 0 ) {
		self::collect( 'products', (int) $product_id );
	}

	/**
	 * woocommerce_order_status_changed: the fish an order holds changed.
	 *
	 * @param int $order_id Order id.
	 */
	public static function on_order( $order_id = 0 ) {
		if ( ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		try {
			$order = wc_get_order( (int) $order_id );
			if ( ! is_object( $order ) ) {
				return;
			}
			foreach ( (array) $order->get_items() as $item ) {
				if ( is_object( $item ) && method_exists( $item, 'get_product_id' ) ) {
					self::collect( 'products', (int) $item->get_product_id() );
				}
			}
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * update_option of the holds by hand: the groups whose holds changed.
	 *
	 * @param mixed $old Old book.
	 * @param mixed $new New book.
	 */
	public static function on_holds( $old = array(), $new = array() ) {
		$seen = static function ( $book ) {
			$out = array();
			foreach ( Holds::open( Holds::book( is_array( $book ) ? $book : array() ) ) as $hold ) {
				$out[ (int) $hold['id'] ] = (int) $hold['stay_id'] . ':' . (int) $hold['qty'];
			}
			return $out;
		};
		$a = $seen( $old );
		$b = $seen( $new );
		foreach ( array_merge( array_diff_assoc( $a, $b ), array_diff_assoc( $b, $a ) ) as $pair ) {
			self::collect( 'stays', (int) strtok( (string) $pair, ':' ) );
		}
	}
}
