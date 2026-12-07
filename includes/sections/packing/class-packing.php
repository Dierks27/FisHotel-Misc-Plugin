<?php
/**
 * Packing section — which bag every fish goes in, and which box an order
 * fits in.
 *
 * WHY this exists: the owner packs every fish in one of a handful of
 * standard bags and knows from experience which box an order needs. That
 * knowledge has to be written down before anybody else can pack: a bag
 * size on every fish variation (a record only — never on the storefront;
 * asked for livestock only, not for medication or dry goods),
 * how many bags of each size fit each standard box, and from those two a
 * suggested box on every order, flagged "on the line" when it is nearly
 * full so the owner confirms it.
 *
 * Architecture:
 *   - class-settings.php       the ONE option (bags, own boxes, how many
 *                              fit, the size → bag map, the threshold):
 *                              pure sanitisers, and the four saves — each
 *                              checks the capability and the nonce itself
 *                              and answers with a status, so it runs
 *                              headless; the AJAX handlers only reply.
 *   - class-size-list.php      the fish sizes: the Clean Room's list when
 *                              that section is there, else the product
 *                              attribute whose name or slug contains
 *                              "size".
 *   - class-boxes.php          the standard boxes: ShipTracker's when its
 *                              build provides them, else this section's
 *                              own list; "how many fit" looked up per box.
 *   - class-suggest.php        PURE: bags needed → the smallest box that
 *                              holds them, the split when none does, the
 *                              fill, "on the line".
 *   - class-bags.php           a product's / an order line's bag: its own
 *                              value, else the size → bag map.
 *   - class-layers.php         PURE: in how many layers a bag is used — 2,
 *                              or 3 for a fish with spines (the product's
 *                              "Needs a 3rd bag" tick, else the "Triple-bag
 *                              these" words where the setting lets them
 *                              reach).
 *   - class-shipment-plan.php  the plan in the words a shipment is recorded
 *                              in — fishotel_packing_shipment_plan() — and
 *                              the bag count ShipTracker asks for.
 *   - class-livestock.php      "Livestock — packed in a bag": the ONE rule
 *                              that says whether a product is bagged at all
 *                              (the checkbox on the product, else the fish
 *                              categories).
 *   - class-lines.php          an order's fish lines (the pick list's
 *                              rules), what is ignored, what is skipped.
 *   - class-order-packing.php  the suggestion of an order, the confirmed
 *                              box (order meta through the order API).
 *   - class-store.php          the ONLY file that touches $wpdb — reads
 *                              only: the size attribute and its terms, the
 *                              variations without a bag size, bag usage.
 *   - class-fill.php           "Fill empty ones from the map": preview,
 *                              then set only what has no value.
 *   - class-product.php        the "Livestock — packed in a bag" checkbox, the
 *                              "Needs a 3rd bag" tick and the Bag size
 *                              dropdown in the product editor; the tick on
 *                              quick edit and bulk edit.
 *   - class-third-bag.php      the products list's "3rd bag ticked" view and
 *                              the one-time "Tick every product the old
 *                              list matches" helper.
 *   - class-order-box.php      the Packing box on the order screen (legacy
 *                              and HPOS) and its Confirm / change AJAX.
 *   - class-admin.php          the page under FisHotel Tools.
 *
 * Nothing is stored in a table of its own: the lists are one option that
 * is not autoloaded and is read only by this section's admin screens and
 * its contract functions. The section registers no hook at all outside
 * wp-admin, so an ordinary front-end request costs no query and no option
 * read here — with ONE exception: ShipTracker's own filter
 * `fst_box_fish_count`, which fires only where ShipTracker counts the fish
 * of a box (the order screen, its staff-only REST routes), never on a page
 * a customer opens. Its callback loads the classes when it is called.
 *
 * The file uses bracketed namespaces because the contract functions live
 * in the global namespace.
 *
 * @package FisHotel\Misc\Sections\Packing
 */

namespace FisHotel\Misc\Sections\Packing {

	defined( 'ABSPATH' ) || exit;

	/**
	 * Class Packing
	 */
	class Packing {

		/**
		 * The option holding every list of this section (not autoloaded).
		 *
		 * @var string
		 */
		const OPTION_KEY = 'fishotel_packing_settings';

		/**
		 * Admin submenu slug.
		 *
		 * @var string
		 */
		const MENU_SLUG = 'fishotel-misc-packing';

		/**
		 * Capability for the page, every save, the product field and the
		 * order box.
		 *
		 * @var string
		 */
		const CAPABILITY = 'manage_woocommerce';

		/**
		 * Product / variation meta: the bag size (a bag id). Hidden — the
		 * leading underscore keeps it out of everything WooCommerce shows
		 * a customer.
		 *
		 * @var string
		 */
		const META_BAG = '_fh_bag_size';

		/**
		 * Product meta (on the parent product, never on a variation):
		 * "Livestock — packed in a bag" — 'yes' or 'no'; absent = follow
		 * the default (the fish categories). Hidden, like the bag size.
		 *
		 * @var string
		 */
		const META_PACKS = '_fh_packs_in_bag';

		/**
		 * Product meta (on the parent product, never on a variation):
		 * "Bagging" — '2' (double) or '3' (triple); absent = Auto (the
		 * "Triple-bag these" words decide). Hidden, like the bag size.
		 *
		 * @var string
		 */
		const META_LAYERS = '_fh_bag_layers';

		/**
		 * Order meta: the confirmed box (a JSON record) and its name as
		 * plain text.
		 *
		 * @var string
		 */
		const META_BOX      = '_fh_packing_box';
		const META_BOX_NAME = '_fh_packing_box_name';

		/**
		 * Order meta: the bags chosen by hand on the order's Packing box —
		 * line key ("order id-item id-n") → bag id. Absent = every line on
		 * Auto.
		 *
		 * @var string
		 */
		const META_BAGS = '_fh_packing_bags';

		/**
		 * Order meta other plugins write that the Today page's line reads:
		 * the delivery date (the Batch plugin, Y-m-d — an order ships the
		 * day before) and the combined box an order was folded into (the
		 * theme).
		 *
		 * @var string
		 */
		const META_DELIVERY_DATE = '_fishotel_shipping_date';
		const META_FULFILLED_BY  = '_fishotel_fulfilled_by_order';

		/**
		 * Whether the section booted in this request (it is enabled).
		 *
		 * @var bool
		 */
		private static $booted = false;

		/**
		 * Section base path.
		 *
		 * @return string
		 */
		public static function path() {
			return __DIR__ . '/';
		}

		/**
		 * Section base URL.
		 *
		 * @return string
		 */
		public static function url() {
			return FISHOTEL_MISC_URL . 'includes/sections/packing/';
		}

		/**
		 * Section metadata for the Section Manager.
		 *
		 * @return array{name: string, description: string, icon: string}
		 */
		public static function get_section_info() {
			return array(
				'name'        => __( 'Packing', 'fishotel-misc-plugin' ),
				'description' => __( 'Which bag every fish goes in and which box an order fits in: the standard bags, a Bag size on every fish variation (a record only — never on the storefront), a size → bag map with a fill tool, how many bags fit each standard box, and a Packing box on every order that suggests the smallest box that holds it, flagged when it is on the line, for the owner to confirm.', 'fishotel-misc-plugin' ),
				'icon'        => 'dashicons-archive',
			);
		}

		/**
		 * Load the classes the contracts and the admin side share (no side
		 * effects, no query).
		 */
		public static function load() {
			require_once __DIR__ . '/class-size-list.php';
			require_once __DIR__ . '/class-layers.php';
			require_once __DIR__ . '/class-settings.php';
			require_once __DIR__ . '/class-fit.php';
			require_once __DIR__ . '/class-boxes.php';
			require_once __DIR__ . '/class-suggest.php';
			require_once __DIR__ . '/class-upsize.php';
			require_once __DIR__ . '/class-plan.php';
			require_once __DIR__ . '/class-bags.php';
			require_once __DIR__ . '/class-lookup.php';
			require_once __DIR__ . '/class-livestock.php';
			require_once __DIR__ . '/class-lines.php';
			require_once __DIR__ . '/class-order-packing.php';
			require_once __DIR__ . '/class-shipment-plan.php';
			require_once __DIR__ . '/class-store.php';
			require_once __DIR__ . '/class-fill.php';
			require_once __DIR__ . '/class-today-line.php';
		}

		/**
		 * Load the admin classes.
		 */
		public static function load_admin() {
			self::load();
			require_once __DIR__ . '/class-product.php';
			require_once __DIR__ . '/class-third-bag.php';
			require_once __DIR__ . '/class-order-box.php';
			require_once __DIR__ . '/class-admin.php';
		}

		/**
		 * Boot the section when it is enabled. Outside wp-admin nothing is
		 * loaded and nothing is hooked: the bag size is a record, so the
		 * storefront, the cart, the checkout, the e-mails and the REST API
		 * never hear of this section. (admin-ajax.php counts as wp-admin,
		 * which is where the product editor and the order screen save.)
		 *
		 * The one hook of every request is ShipTracker's own filter
		 * `fst_box_fish_count` — it counts the fish of a box in wp-admin AND
		 * in its REST routes (staff only), and both must get the same bags.
		 * No page a customer opens fires it; the callback loads nothing and
		 * reads nothing until it is called.
		 */
		public static function boot() {
			self::$booted = true;

			add_filter( 'fst_box_fish_count', array( self::class, 'box_fish_count' ), 10, 3 );

			if ( ! is_admin() ) {
				return;
			}

			self::load_admin();

			$settings = new Settings();
			$settings->init();

			$fill = new Fill();
			$fill->init();

			$product = new Product();
			$product->init();

			$third = new Third_Bag();
			$third->init();

			$box = new Order_Box();
			$box->init();

			$admin = new Admin();
			$admin->init();

			// Its line on the Today page: orders shipping today or tomorrow with no box confirmed.
			Today_Line::register();
		}

		/**
		 * Register the admin submenu.
		 */
		public static function register_menu() {
			self::load_admin();

			add_submenu_page(
				'fishotel-misc',
				__( 'Packing', 'fishotel-misc-plugin' ),
				__( 'Packing', 'fishotel-misc-plugin' ),
				self::CAPABILITY,
				self::MENU_SLUG,
				array( new Admin(), 'render_page' )
			);
		}

		/**
		 * Plugin-activation callback. There is no table and no cron event:
		 * nothing to install.
		 */
		public static function activate() {
			// Nothing to do — the lists are one option, created by the first save.
		}

		/**
		 * Plugin-deactivation callback. The settings, the bag sizes on the
		 * products and the confirmed boxes on the orders are deliberately
		 * kept.
		 */
		public static function deactivate() {
			// Nothing to tear down.
		}

		/**
		 * Whether the section is enabled (it booted in this request).
		 *
		 * @return bool
		 */
		public static function enabled() {
			return self::$booted;
		}

		/**
		 * Mark the section as booted without registering a hook — the
		 * contracts then answer. For the tests and for code that loads the
		 * section by hand.
		 *
		 * @param bool $booted Whether it counts as enabled.
		 */
		public static function set_enabled( $booted = true ) {
			self::$booted = (bool) $booted;
		}

		/**
		 * The answer of fishotel_packing_suggest() when there is nothing to
		 * say: every key of a real answer, empty, with `available` false
		 * and the reason.
		 *
		 * @param int    $order_id Order ID.
		 * @param string $reason   disabled|no_woocommerce|order_not_found|error.
		 * @return array
		 */
		public static function unavailable( $order_id, $reason ) {
			return array(
				'available'      => false,
				'reason'         => (string) $reason,
				'order_id'       => (int) $order_id,
				'status'         => 'unavailable',
				'boxes'          => array(),
				'split'          => false,
				'on_the_line'    => false,
				'threshold'      => 90,
				'bags'           => array(),
				'bag_total'      => 0,
				'bags_used'      => array(),
				'bags_pull'      => array(),
				'pull_total'     => 0,
				'packed'         => array(
					'from'   => '',
					'boxes'  => array(),
					'moved'  => 0,
					'over'   => false,
					'chosen' => 0,
				),
				'overrides'      => array(),
				'unplaced'       => array(),
				'lines'          => array(),
				'incomplete'     => array(),
				'complete'       => false,
				'ignored'        => array(),
				'skipped'        => array(),
				'box_source'     => '',
				'is_fulfillment' => false,
				'sources'        => array(),
				'packed_with'    => 0,
				'confirmed'      => null,
				'messages'       => array(),
			);
		}

		/**
		 * fishotel_packing_suggest(): the suggestion of an order, or the
		 * "unavailable" answer — never an exception.
		 *
		 * @param int $order_id Order ID.
		 * @return array
		 */
		public static function suggest( $order_id ) {
			$order_id = is_scalar( $order_id ) ? (int) $order_id : 0;

			if ( ! self::$booted ) {
				$result = self::unavailable( $order_id, 'disabled' );
			} else {
				try {
					self::load();
					$result = Order_Packing::suggest( $order_id );
				} catch ( \Throwable $e ) {
					$result = self::unavailable( $order_id, 'error' );
				}
			}

			$filtered = apply_filters( 'fishotel_packing_suggest', $result, $order_id );

			return is_array( $filtered ) ? $filtered : $result;
		}

		/**
		 * fishotel_packing_product_fields(): the "Livestock — packed in a
		 * bag" checkbox and the "Needs a 3rd bag" tick, drawn for another
		 * box of the product screen (the Edit screens section's Fish
		 * essentials) — the Shipping tab then leaves them out. Nothing while
		 * the section is off, outside wp-admin, or for a user who may not
		 * manage the shop.
		 *
		 * @param mixed $product WC_Product (null for a new product).
		 * @return bool Whether they were drawn.
		 */
		public static function product_fields( $product ) {
			if ( ! self::$booted || ! is_admin() || ! class_exists( Product::class ) ) {
				return false;
			}
			try {
				return ( new Product() )->render_essentials_fields( is_object( $product ) ? $product : null );
			} catch ( \Throwable $e ) {
				return false;
			}
		}

		/**
		 * fishotel_packing_bag_for_item(): the bag of one order line — the
		 * bag to USE when its order has a plan (chosen by hand, else
		 * upsized, else the minimum), with the minimum under `min`; the
		 * minimum alone when it has none. Either way with `layers` (2, or 3
		 * for a fish with spines) and `layers_label` ("Medium ×2"); `name`
		 * and `label` are the bag's alone, as they always were.
		 *
		 * @param mixed $order_item A WC_Order_Item_Product (anything else gives null).
		 * @return array|null
		 */
		public static function bag_for_item( $order_item ) {
			$bag = null;

			if ( self::$booted && is_object( $order_item ) ) {
				try {
					self::load();
					$bag = Bags::for_item( $order_item );
					if ( ! is_array( $bag ) && Lines::is_fish_item( $order_item, Settings::get() ) ) {
						// A fish with no bag of its own: the bag the owner chose by hand on the order, if any.
						$bag = Order_Packing::hand_bag( $order_item );
					}
					if ( is_array( $bag ) ) {
						$use = Order_Packing::bag_to_use( $order_item, $bag );
						$bag = is_array( $use ) ? $use : $bag;
					}
					if ( is_array( $bag ) && ! isset( $bag['layers'] ) ) {
						// No plan for the line: its layers by the rule alone.
						$layers = Layers::for_line(
							method_exists( $order_item, 'get_product' ) ? $order_item->get_product() : null,
							method_exists( $order_item, 'get_name' ) ? (string) $order_item->get_name() : '',
							Settings::get(),
							$order_item
						);

						$bag['layers']       = $layers['layers'];
						$bag['layers_label'] = Layers::label( $bag['name'], $layers['layers'] );
					}
				} catch ( \Throwable $e ) {
					$bag = null;
				}
			}

			$filtered = apply_filters( 'fishotel_packing_bag_for_item', $bag, $order_item );

			return is_array( $filtered ) ? $filtered : null;
		}

		/**
		 * fishotel_packing_prime_orders(): gather what the bags of these
		 * orders' fish need (their invoices, tank groups, group-order fish)
		 * in one grouped read each, before a screen asks line by line.
		 * Nothing while the section is off. Reads only; never throws.
		 *
		 * @param mixed $order_ids Order ids (or orders).
		 */
		public static function prime_orders( $order_ids ) {
			if ( ! self::$booted || ! is_array( $order_ids ) || ! $order_ids ) {
				return;
			}
			try {
				self::load();
				Lookup::prime( array_values( $order_ids ) );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		/**
		 * fishotel_packing_is_fish_line(): whether an order line is a fish
		 * by the Packing box's rule (Lines::is_fish_item()). Answers whether
		 * the section is switched on or not — it reads, it never writes —
		 * and null when the answer cannot be worked out.
		 *
		 * @param mixed $order_item A WC_Order_Item_Product.
		 * @return bool|null
		 */
		public static function is_fish_line( $order_item ) {
			if ( ! is_object( $order_item ) ) {
				return false;
			}
			try {
				self::load();
				return Lines::is_fish_item( $order_item, Settings::get() );
			} catch ( \Throwable $e ) {
				return null;
			}
		}

		/**
		 * fishotel_packing_bag_for_product(): the bag of a product or a
		 * variation.
		 *
		 * @param mixed $product A product id or a WC_Product.
		 * @return array|null
		 */
		public static function bag_for_product( $product ) {
			$bag = null;

			if ( self::$booted ) {
				try {
					self::load();
					$bag = Bags::for_product( $product );
				} catch ( \Throwable $e ) {
					$bag = null;
				}
			}

			$filtered = apply_filters( 'fishotel_packing_bag_for_product', $bag, $product );

			return is_array( $filtered ) ? $filtered : null;
		}

		/**
		 * fishotel_packing_bag_for_size(): the bag the size → bag map gives
		 * a standard size.
		 *
		 * @param mixed $size A size slug, or its label.
		 * @return array|null
		 */
		public static function bag_for_size( $size ) {
			$bag = null;

			if ( self::$booted && is_scalar( $size ) && ! is_bool( $size ) ) {
				try {
					self::load();
					$bag = Bags::for_size( (string) $size );
				} catch ( \Throwable $e ) {
					$bag = null;
				}
			}

			$filtered = apply_filters( 'fishotel_packing_bag_for_size', $bag, $size );

			return is_array( $filtered ) ? $filtered : null;
		}

		/**
		 * fishotel_packing_confirmed_box(): the box confirmed on an order.
		 *
		 * @param int $order_id Order ID.
		 * @return array|null
		 */
		public static function confirmed_box( $order_id ) {
			$order_id = is_scalar( $order_id ) ? (int) $order_id : 0;
			$box      = null;

			if ( self::$booted && $order_id > 0 ) {
				try {
					self::load();
					$box = Order_Packing::confirmed_for( $order_id );
				} catch ( \Throwable $e ) {
					$box = null;
				}
			}

			$filtered = apply_filters( 'fishotel_packing_confirmed_box', $box, $order_id );

			return is_array( $filtered ) ? $filtered : null;
		}

		/**
		 * The answer of fishotel_packing_shipment_plan() when there is
		 * nothing to say — written out here, so it is there while the
		 * section's classes are not loaded.
		 *
		 * @param int    $order_id Order ID.
		 * @param string $reason   disabled|no_woocommerce|order_not_found|no_plan|error.
		 * @return array
		 */
		public static function no_shipment_plan( $order_id, $reason ) {
			return array(
				'available'   => false,
				'reason'      => (string) $reason,
				'order_id'    => (int) $order_id,
				'owner_id'    => (int) $order_id,
				'packed_with' => 0,
				'from'        => '',
				'split'       => false,
				'boxes'       => array(),
				'lines'       => array(),
				'totals'      => array(
					'fish'   => 0,
					'bags'   => 0,
					'layers' => 0,
				),
				'complete'    => false,
				'missing'     => array(),
			);
		}

		/**
		 * fishotel_packing_shipment_plan(): the order's plan in the words a
		 * shipment is recorded in, or the "nothing" answer — never an
		 * exception.
		 *
		 * @param mixed $order_id Order ID.
		 * @return array
		 */
		public static function shipment_plan( $order_id ) {
			$order_id = is_scalar( $order_id ) ? (int) $order_id : 0;

			if ( ! self::$booted ) {
				$plan = self::no_shipment_plan( $order_id, 'disabled' );
			} else {
				try {
					self::load();
					$plan = Shipment_Plan::for_order_id( $order_id );
				} catch ( \Throwable $e ) {
					$plan = self::no_shipment_plan( $order_id, 'error' );
				}
			}

			try {
				$filtered = apply_filters( 'fishotel_packing_shipment_plan', $plan, $order_id );
			} catch ( \Throwable $e ) {
				$filtered = $plan;
			}

			return is_array( $filtered ) ? $filtered : $plan;
		}

		/**
		 * The callback of ShipTracker's filter `fst_box_fish_count`
		 * ( $count, $order, $item_ids ): the single bags to pull for those
		 * fish — every bag doubled, tripled for spines — in place of the
		 * fish. ShipTracker uses the number only as the fish-bag quantity
		 * of a box's usual materials. Unchanged while the section is off,
		 * for an order Packing has no plan for, and whenever anything
		 * fails: this never throws into ShipTracker.
		 *
		 * @param mixed $count    ShipTracker's count.
		 * @param mixed $order    WC_Order.
		 * @param mixed $item_ids The order's items in the box; null = all of them.
		 * @return mixed
		 */
		public static function box_fish_count( $count, $order = null, $item_ids = null ) {
			if ( ! self::$booted || ! is_object( $order ) ) {
				return $count; // Nothing to count for: nothing is loaded and nothing is read.
			}
			try {
				self::load();
				return Shipment_Plan::fish_count( $count, $order, $item_ids );
			} catch ( \Throwable $e ) {
				return $count;
			}
		}
	}
}

namespace {

	if ( ! function_exists( 'fishotel_packing_suggest' ) ) {
		/**
		 * The packing suggestion of an order: its fish lines with their
		 * bags, the bags needed by size, and the box (or boxes) that hold
		 * them.
		 *
		 * Always an array with the same keys. `available` is false — and
		 * everything else empty — while the Packing section is switched
		 * off, WooCommerce is not loaded or the order does not exist
		 * (`reason` says which). Guard the call with function_exists(): the
		 * function is declared by the Misc plugin.
		 *
		 *   available      bool
		 *   order_id       int
		 *   status         fits (one box holds every bag) | split (several
		 *                  do) | partial (boxes for what can be boxed — some
		 *                  bags go in no box, see unplaced) | no_fit (no bag
		 *                  goes in any box) | no_boxes | empty (no bags
		 *                  needed) | unavailable
		 *   boxes          the suggested box(es): key, name, length, width,
		 *                  height (inches), dims ("LxWxH"), volume, source,
		 *                  bags (bag id → how many go in it), fill (1.0 =
		 *                  full), fill_pct, on_the_line
		 *   split          bool — more than one box is suggested
		 *   on_the_line    bool — a suggested box is at or over the threshold
		 *   threshold      the "on the line" percent
		 *   bags           bags needed by size: id, name, width, length, count
		 *   bag_total      int
		 *   unplaced       bags no box takes: id, name, count
		 *   lines          every fish line: item_id, order_id, name, qty,
		 *                  fish_per_bag, bags, bag (null without one), size,
		 *                  size_label, flag
		 *   incomplete     the fish lines with no bag size: item_id,
		 *                  order_id, name, qty, reason
		 *   complete       bool — every fish line has a bag size
		 *   ignored        lines that are not fish, or whose product is not
		 *                  packed in a bag: item_id, order_id, name, qty,
		 *                  reason
		 *   skipped        lines left out: already shipped, never shipping,
		 *                  refunded
		 *   box_source     shiptracker | own
		 *   is_fulfillment bool — a combined box (its lines are its live
		 *                  source orders')
		 *   sources        the source order ids of a combined box
		 *   packed_with    the combined box an order went into (0 = none):
		 *                  the box is suggested and confirmed there
		 *   confirmed      fishotel_packing_confirmed_box() of the order
		 *   messages       what a person should read, as sentences
		 *
		 * @param int $order_id Order ID.
		 * @return array
		 */
		function fishotel_packing_suggest( $order_id ): array {
			return \FisHotel\Misc\Sections\Packing\Packing::suggest( $order_id );
		}
	}

	if ( ! function_exists( 'fishotel_packing_bag_for_item' ) ) {
		/**
		 * The bag one order line is packed in — for the pick list. Null
		 * when the line has no bag size, when its product is not packed in
		 * a bag ("Livestock — packed in a bag" unticked; with no stored
		 * choice, not in a fish category), or the section is off: id, name,
		 * width, length (inches, '' when not given), label ("Medium
		 * (6 × 12 in)"), sort, source (own = set on the variation or the
		 * product, map = from the size → bag map, hand = chosen by hand on
		 * the order for a fish that had none), size, size_label. A fish
		 * with no shop product on its line (a fish of a paid invoice, a
		 * group-order fish) is looked up — `found` says where: invoice (the
		 * Invoices section's record), tank (its Systems tank group), batch
		 * (its group-order fish's shop product), name (a size in brackets
		 * at the end of its name).
		 *
		 * @param mixed $order_item A WC_Order_Item_Product.
		 * @return array|null
		 */
		function fishotel_packing_bag_for_item( $order_item ): ?array {
			return \FisHotel\Misc\Sections\Packing\Packing::bag_for_item( $order_item );
		}
	}

	if ( ! function_exists( 'fishotel_packing_prime_orders' ) ) {
		/**
		 * Before a screen that lists many orders asks for the bag of each of
		 * their lines (fishotel_packing_bag_for_item(), the box of each):
		 * read what the fish with no shop product on their line need — the
		 * invoices, the Systems tank groups, the group-order fish of ALL the
		 * orders — in one grouped read each, instead of one per order.
		 * Optional: without it every order reads its own. Reads only; does
		 * nothing while the Packing section is off. Guard it with
		 * function_exists().
		 *
		 * @param int[] $order_ids Order ids.
		 */
		function fishotel_packing_prime_orders( $order_ids ) {
			\FisHotel\Misc\Sections\Packing\Packing::prime_orders( $order_ids );
		}
	}

	if ( ! function_exists( 'fishotel_packing_is_fish_line' ) ) {
		/**
		 * Whether an order line is a fish, by the same rule the order's
		 * Packing box uses: a fish product (its "Livestock — packed in a
		 * bag" tick, else a fish category), a fish of an invoice, an Invoice
		 * kept as one line, a group-order fish. A free sticker, a credit, an
		 * invoice's Adjustment and other goods are not. It answers while
		 * the Packing section is switched off too (it only reads); null when
		 * it cannot tell. Guard it with function_exists().
		 *
		 * @param mixed $order_item A WC_Order_Item_Product.
		 * @return bool|null
		 */
		function fishotel_packing_is_fish_line( $order_item ): ?bool {
			return \FisHotel\Misc\Sections\Packing\Packing::is_fish_line( $order_item );
		}
	}

	if ( ! function_exists( 'fishotel_packing_product_fields' ) ) {
		/**
		 * Draw the "Livestock — packed in a bag" checkbox and the "Needs a
		 * 3rd bag (sharp spines or a scalpel)" tick inside another box of
		 * the product edit screen — the same fields and the same save as in
		 * the Shipping tab, which then leaves them out. Prints nothing and
		 * answers false while the Packing section is off.
		 *
		 * @param mixed $product WC_Product, or null for a new product.
		 * @return bool Whether they were drawn.
		 */
		function fishotel_packing_product_fields( $product ): bool {
			return \FisHotel\Misc\Sections\Packing\Packing::product_fields( $product );
		}
	}

	if ( ! function_exists( 'fishotel_packing_bag_for_product' ) ) {
		/**
		 * The bag of a product or a variation (its own value, else the size
		 * → bag map) — the same shape as fishotel_packing_bag_for_item().
		 * Null for a product that is not packed in a bag: "Livestock —
		 * packed in a bag" unticked on it (on the parent, for a variation),
		 * or, with no stored choice, not in a fish category.
		 *
		 * @param mixed $product A product id or a WC_Product.
		 * @return array|null
		 */
		function fishotel_packing_bag_for_product( $product ): ?array {
			return \FisHotel\Misc\Sections\Packing\Packing::bag_for_product( $product );
		}
	}

	if ( ! function_exists( 'fishotel_packing_bag_for_size' ) ) {
		/**
		 * The bag the size → bag map gives a standard fish size — for a
		 * fish that is not a shop product (an invoice line, an unlisted
		 * fish). Same shape, source "map".
		 *
		 * @param mixed $size The size's slug, or its label.
		 * @return array|null
		 */
		function fishotel_packing_bag_for_size( $size ): ?array {
			return \FisHotel\Misc\Sections\Packing\Packing::bag_for_size( $size );
		}
	}

	if ( ! function_exists( 'fishotel_packing_shipment_plan' ) ) {
		/**
		 * What Packing knows about an order, in the words a shipment is
		 * recorded in — so the box and the bags are not typed twice. Never
		 * throws; every key is always there. Guard the call with
		 * function_exists(): the function is declared by the Misc plugin.
		 *
		 *   available    bool — false while the section is off, WooCommerce
		 *                is not loaded, the order does not exist or it has
		 *                no fish line (`reason`: disabled | no_woocommerce |
		 *                order_not_found | no_plan | error)
		 *   order_id     int — the order asked
		 *   owner_id     int — the order whose Packing box holds the plan:
		 *                the combined box's for an order folded into one
		 *   packed_with  int — the combined box this order went into (0 =
		 *                none); then `boxes` is empty — ask the combined box
		 *   from         confirmed | suggestion | '' (no box)
		 *   split        bool — more than one box
		 *   boxes        each: index (from 0), name, dims ("LxWxH"),
		 *                standard (ShipTracker's own row for the box — name,
		 *                dims, its strings verbatim — or null), match (name |
		 *                dims | none), fish, bags, layers (single bags to
		 *                pull: Σ bags × layers), by_bag (each: id, name,
		 *                count, layers — the largest bag first), items
		 *                ("<order id>-<item id>" → bags of that line in this
		 *                box)
		 *   lines        the fish lines still to pack, each: order_id,
		 *                item_id, name, qty, bags, layers_each (2 | 3), why
		 *                (product | word:<word> | default | filter), boxes
		 *                (the index of every box holding some of it)
		 *   totals       fish, bags, layers
		 *   complete     false while a fish of the order has no bag: then a
		 *                SUGGESTED box would be one worked out without it, so
		 *                `boxes` is empty (a box the owner confirmed stays)
		 *   missing      the fish with no bag, as "2 × Name"
		 *
		 * @param int $order_id Order ID.
		 * @return array
		 */
		function fishotel_packing_shipment_plan( $order_id ): array {
			return \FisHotel\Misc\Sections\Packing\Packing::shipment_plan( $order_id );
		}
	}

	if ( ! function_exists( 'fishotel_packing_confirmed_box' ) ) {
		/**
		 * The box confirmed on an order, or null: boxes (each name,
		 * length, width, height, dims, volume), count, name ("Medium box",
		 * "Large box + Small box"), the first box's length / width /
		 * height / dims, fill (as it stood when confirmed), suggested (the
		 * choice was the suggestion), complete, by (user id), by_name, at
		 * (UTC, Y-m-d H:i:s). An order that went into a combined box has
		 * none of its own — ask the combined box (fishotel_packing_suggest()
		 * names it in `packed_with`).
		 *
		 * @param int $order_id Order ID.
		 * @return array|null
		 */
		function fishotel_packing_confirmed_box( $order_id ): ?array {
			return \FisHotel\Misc\Sections\Packing\Packing::confirmed_box( $order_id );
		}
	}
}
