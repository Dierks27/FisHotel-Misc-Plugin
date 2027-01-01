<?php
/**
 * Clean Room section — where every fish physically is, from the day it
 * lands to the day it ships: a seeded, editable layout of buildings and
 * tanks (hundreds = building, tens = level, ones = position), stays with
 * an event history that is replayed (never edited), a phone screen driven
 * by QR labels and voice (the Front Desk), a dark Room Board under
 * FisHotel Tools, printable QR labels, and the facts the fish page will
 * read later.
 *
 * WHY this exists: a fish arrives, moves, dies, clears quarantine and
 * ships, and until now none of that was written down anywhere a phone
 * with wet hands could reach. One QR on every tank opens that tank's
 * screen; one sentence ("four pajama cardinalfish in tank 121") becomes an
 * event; the product page can then say "3 in QT · day 12 · next cleared …".
 *
 * Architecture:
 *   - class-store.php       the ONLY file that touches $wpdb: ten tables
 *                           (buildings, tanks, stays, stay_events, tank_logs,
 *                           aliases, species, orders, order_lines,
 *                           box_shares) via dbDelta gated by
 *                           fishotel_cleanroom_db_version, the seed,
 *                           record_event() = append + replay, species
 *                           suggestions, product facts.
 *   - class-layout.php      PURE: the numbering rule, the seed, shares-water
 *                           lists, titles / labels, grouping.
 *   - class-replay.php      PURE: events → stay state (alive = received −
 *                           losses − shipped, recount overrides; cleared by
 *                           the first move from the Spa into the Clean Room;
 *                           for sale from a CHOSEN date — the stay's own,
 *                           else its batch's on the fish order; splits),
 *                           the day math, the compensating (undo) event.
 *   - class-protocol.php    PURE: the editable treatment template → each
 *                           tank's daily to-do (feeding + due steps). It
 *                           loads the next two itself:
 *   - class-medications.php PURE: the editable medication list (seeded from
 *                           the fixed one; kept in the settings option).
 *   - class-dose.php        the dose sum (per gallon, to a level, the
 *                           top-up), what the room fills in, the working
 *                           as the dose log's note.
 *   - class-sold-line.php   PURE: which tank group a line of a customer's
 *                           order comes out of (the Invoices link, the
 *                           product and size, the exact name and size).
 *   - class-feeding.php     PURE: a clean system is not fed on the day its
 *                           fish ship — the orders going out today, their
 *                           fish, the waters that go without, the words.
 *   - class-ship-lines.php  that rule's edge: today's shipping fish, read
 *                           from the shop through the readers the other
 *                           sections already have, cached, dropped when an
 *                           order changes.
 *   - class-reserve.php     PURE: a sold fish reserved in its tank, the pull
 *                           list of its ship day, taken out once it shipped
 *                           (the difference only), the words.
 *   - class-holds.php       PURE: fish reserved BY HAND for somebody (a
 *                           customer's account or a typed name), counted
 *                           with the orders, taken by that customer's own
 *                           order, suggested to an order for a typed name.
 *   - class-reserve-shop.php  its edge: the reservation on the order item,
 *                           the order hooks, the hourly sweep, the events,
 *                           the not-found list.
 *   - class-line-dates.php  PURE: an invoice line's own quarantine days (the
 *                           group it is reserved in, else the group the
 *                           invoice was built from): Received and the
 *                           Ready to ship day — dates only, never the
 *                           Clean Room day.
 *   - class-line-dates-shop.php  its edge: one order or invoice read at a
 *                           time, behind "Show real quarantine dates on fish
 *                           pages" (fishotel_cleanroom_order_dates() /
 *                           _invoice_dates()).
 *   - class-parser.php      PURE: a spoken / typed phrase → structured
 *                           preview (verbs incl. loss / shipped / copper,
 *                           number words, tank references, fuzzy species
 *                           with confidence, Spa-only arrivals).
 *   - class-qr.php          PURE: byte-mode QR encoder (EC M, v1–6) → SVG.
 *   - class-settings.php    option storage, sanitised AJAX save, the layout
 *                           editor and alias actions (manage_options).
 *   - class-front-desk.php  the phone page (query var fh_front_desk) and the
 *                           act / parse / suggest AJAX (manage_woocommerce).
 *   - class-admin.php       the Room Board page (Board / Stays / Events /
 *                           Settings), CSV, the label print page, the
 *                           product meta box.
 *   - class-costing.php     PURE: the fish order's landed-cost maths,
 *                           replicating the workbook's order sheet; a line's
 *                           percent of a box, and the per-box summary.
 *   - class-sizes.php       PURE: the standard fish sizes (the product
 *                           variations' "size" attribute, else a typed list).
 *   - class-box-shares.php  the remembered shares: the percent of a box one
 *                           fish takes per supplier + origin + fish + size.
 *   - class-stats.php       PURE: the yearly figures, weighted and as the
 *                           spreadsheet averaged them; years side by side;
 *                           one row per fish and year.
 *   - class-shop-price.php  what an order line's fish sells for, READ from the
 *                           shop (the linked product, else the species list)
 *                           instead of typed.
 *   - class-splits.php      a line laid out over tanks at its check-in: the
 *                           plan, "1 per tank", the fish split last time.
 *   - class-stats-prices.php  PURE: the fish priced under what their latest
 *                           fish order suggests (read-only).
 *   - class-stats-sales.php   what customers actually paid per fish and year,
 *                           from WooCommerce's paid orders (pure maths; the
 *                           statuses that count and the cache flush).
 *   - class-species.php     PURE: the species master row and its merge into
 *                           the candidate list.
 *   - class-order-fish.php  PURE: the fish only a fish order line or a group
 *                           in a tank names, offered by every fish search.
 *   - class-identify.php    unknown ("??") and mislabeled fish: the one
 *                           correction of a stay and its order line together,
 *                           what the label said, the split rule.
 *   - class-board-lines.php PURE: a tank's stays → the lines of its card (the
 *                           order, the same fish gathered) — the Board's
 *                           cards and, the order only, the phone's tank screen.
 *   - class-orders.php      the order from a form, the live figures of a
 *                           checked-in line, the check-in that creates stays.
 *   - class-tie.php         fish already in tanks tied to their fish order line
 *                           after the fact (one History entry, its own Undo),
 *                           and the "could these be the same fish?" test the
 *                           guard on Check in uses.
 *   - class-xlsx.php        a dependency-free .xlsx writer.
 *   - class-workbook.php    PURE: a dependency-free .xlsx / .xlsm reader
 *                           (cached values only; the PW sheet is never opened).
 *   - class-import-map.php  PURE: the FisHotel-YEAR workbook layout → species,
 *                           orders, box rates, stock (columns found by header text).
 *   - class-import.php      the mapped workbook into the Store (species upsert,
 *                           box rates, orders + lines, recent batches as stays,
 *                           treatment logs), idempotent; preview() pure.
 *   - class-admin-workbook.php  the Fish orders / Species / Stats tabs, their
 *                           AJAX and the XLSX / CSV exports.
 *   - class-admin-stats.php  the Stats tab's further views — Compare years,
 *                           Species, Prices to raise, Real sales — and their
 *                           exports.
 *   - class-admin-import.php  Settings → Import workbook: upload to a private
 *                           folder, preview, Import now (manage_options).
 *   - class-medications-admin.php  Settings → Medications' save and the
 *                           Board's Calculator (hooked from Settings::init()).
 *
 * The file uses bracketed namespaces because the facts helper must live in
 * the global namespace.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room {

	defined( 'ABSPATH' ) || exit;

	/**
	 * Class Clean_Room
	 */
	class Clean_Room {

		/**
		 * Settings option key.
		 *
		 * @var string
		 */
		const OPTION_KEY = 'fishotel_cleanroom_settings';

		/**
		 * Admin submenu slug.
		 *
		 * @var string
		 */
		const MENU_SLUG = 'fishotel-misc-clean-room';

		/**
		 * Capability for the board, the phone screen and every stay write.
		 *
		 * @var string
		 */
		const CAPABILITY = 'manage_woocommerce';

		/**
		 * Capability for the settings, the layout editor and the aliases.
		 *
		 * @var string
		 */
		const SETTINGS_CAPABILITY = 'manage_options';

		/**
		 * The front-end query var that opens the phone screen.
		 *
		 * @var string
		 */
		const QUERY_VAR = 'fh_front_desk';

		/**
		 * The filter other code can read the per-product facts through.
		 *
		 * @var string
		 */
		const FACTS_FILTER = 'fishotel_product_qt_facts';

		/**
		 * The filter the theme can read a product's PUBLIC facts through
		 * (the stored answer of Public_Store; see
		 * fishotel_cleanroom_public_facts()).
		 *
		 * @var string
		 */
		const PUBLIC_FILTER = 'fishotel_cleanroom_public_facts';

		/**
		 * The filter another plugin reads "where is this order line's fish?"
		 * through (see fishotel_cleanroom_line_tanks()).
		 *
		 * @var string
		 */
		const LINE_TANKS_FILTER = 'fishotel_cleanroom_line_tanks';

		/**
		 * The filter the Today page reads the day's pull count through: null
		 * on a day with nothing to pull, or for a user who may not open the
		 * Clean Room's To do tab.
		 *
		 * @var string
		 */
		const TODAY_PULL_FILTER = 'fishotel_today_pull';

		/**
		 * The one-off cron event that deletes an uploaded workbook whose
		 * import preview expired (Admin_Import).
		 *
		 * @var string
		 */
		const IMPORT_CLEANUP_HOOK = 'fishotel_cleanroom_import_cleanup';

		/**
		 * Section base path.
		 *
		 * @return string
		 */
		public static function path() {
			return FISHOTEL_MISC_PATH . 'includes/sections/clean-room/';
		}

		/**
		 * Section base URL.
		 *
		 * @return string
		 */
		public static function url() {
			return FISHOTEL_MISC_URL . 'includes/sections/clean-room/';
		}

		/**
		 * Section metadata for the Section Manager.
		 *
		 * @return array{name: string, description: string, icon: string}
		 */
		public static function get_section_info() {
			return array(
				'name'        => __( 'Systems', 'fishotel-misc-plugin' ),
				'description' => __( 'Where every fish is, from landing to shipping: buildings and tanks with QR labels, a one-thumb phone screen with voice, a board of every tank, fish groups with their Received, Finished QT and Ready to ship days, fish orders from suppliers with the workbook\'s landed-cost maths and a check-in that puts each line\'s fish in a tank, a species master, yearly stats, Excel exports, and the facts the fish page reads.', 'fishotel-misc-plugin' ),
				'icon'        => 'dashicons-location-alt',
			);
		}

		/**
		 * Load every class file explicitly — nothing here depends on the
		 * autoloader's directory mapping.
		 */
		public static function load() {
			require_once self::path() . 'class-layout.php';
			require_once self::path() . 'class-replay.php';
			require_once self::path() . 'class-protocol.php';
			require_once self::path() . 'class-temp-tanks.php';
			require_once self::path() . 'class-todo.php';
			require_once self::path() . 'class-sold-line.php';
			require_once self::path() . 'class-reserve.php';
			require_once self::path() . 'class-holds.php';
			require_once self::path() . 'class-feeding.php';
			require_once self::path() . 'class-ship-lines.php';
			require_once self::path() . 'class-reserve-shop.php';
			require_once self::path() . 'class-loss-stock.php';
			require_once self::path() . 'class-loss-stock-shop.php';
			require_once self::path() . 'class-public-facts.php';
			require_once self::path() . 'class-public-store.php';
			require_once self::path() . 'class-line-dates.php';
			require_once self::path() . 'class-line-dates-shop.php';
			require_once self::path() . 'class-past-due.php';
			require_once self::path() . 'class-parser.php';
			require_once self::path() . 'class-qr.php';
			require_once self::path() . 'class-costing.php';
			require_once self::path() . 'class-sizes.php';
			require_once self::path() . 'class-sizes-tidy.php';
			require_once self::path() . 'class-sizes-tidy-run.php';
			require_once self::path() . 'class-box-shares.php';
			require_once self::path() . 'class-stats.php';
			require_once self::path() . 'class-stats-prices.php';
			require_once self::path() . 'class-stats-sales.php';
			require_once self::path() . 'class-species.php';
			require_once self::path() . 'class-order-fish.php';
			require_once self::path() . 'class-identify.php';
			require_once self::path() . 'class-board-lines.php';
			require_once self::path() . 'class-orders.php';
			require_once self::path() . 'class-tie.php';
			require_once self::path() . 'class-qt-start.php';
			require_once self::path() . 'class-courses.php';
			require_once self::path() . 'class-early-qt.php';
			require_once self::path() . 'class-early-qt-order.php';
			require_once self::path() . 'class-missed.php';
			require_once self::path() . 'class-log-edit.php';
			require_once self::path() . 'class-log-edit-view.php';
			require_once self::path() . 'class-shelf.php';
			require_once self::path() . 'class-shelf-need.php';
			require_once self::path() . 'class-shelf-book.php';
			require_once self::path() . 'class-unpack.php';
			require_once self::path() . 'class-unpack-parser.php';
			require_once self::path() . 'class-unpack-bag.php';
			require_once self::path() . 'class-shop-price.php';
			require_once self::path() . 'class-no-product.php';
			require_once self::path() . 'class-splits.php';
			require_once self::path() . 'class-xlsx.php';
			require_once self::path() . 'class-workbook.php';
			require_once self::path() . 'class-import-map.php';
			require_once self::path() . 'class-import.php';
			require_once self::path() . 'class-store.php';
			require_once self::path() . 'class-settings.php';
			require_once self::path() . 'class-front-desk.php';
		}

		/**
		 * Whether boot() ran in this request: the section is enabled. The
		 * file itself is loaded for every section, switched on or not, and
		 * with it the global functions at its foot.
		 *
		 * @var bool
		 */
		private static $booted = false;

		/**
		 * The room today as today_room() read it for this request (null = not
		 * read yet, false = could not be read).
		 *
		 * @var array|false|null
		 */
		private static $today_room = null;

		/**
		 * The store it was read with (0.46.40: the shelf looks ahead from the
		 * same reads).
		 *
		 * @var object|null
		 */
		private static $today_store = null;

		/**
		 * Whether the section is switched on (it booted in this request).
		 *
		 * @return bool
		 */
		public static function is_booted() {
			return self::$booted;
		}

		/**
		 * Boot the section when it is enabled. The tables install (and the
		 * layout is seeded) on the first boot only — the version gate is an
		 * autoloaded option, so every later request pays no query here —
		 * wrapped so a database hiccup never takes the site down.
		 * WooCommerce is not required: the species search reads products
		 * straight from the tables when they exist and the stays work
		 * without any.
		 */
		public static function boot() {
			self::load();
			self::$booted = true;

			try {
				Store::install();
			} catch ( \Throwable $e ) {
				unset( $e );
			}

			add_filter( self::FACTS_FILTER, array( self::class, 'filter_facts' ), 10, 2 );
			// The fish page's public answer: one option read when asked, nothing here.
			add_filter( self::PUBLIC_FILTER, array( self::class, 'filter_public_facts' ), 10, 2 );
			// The day's to-do count for other screens: two hooks, no query until one is asked.
			add_filter( Todo::SUMMARY_FILTER, array( self::class, 'filter_todo' ), 10, 1 );
			add_filter( Todo::TODAY_FILTER, array( self::class, 'filter_today_lines' ), 10, 1 );
			// Where an order line's fish is (the Batch Ship Day pick list asks) and the day's pull count (the
			// Today page): nothing is read until one is asked.
			add_filter( self::LINE_TANKS_FILTER, array( self::class, 'filter_line_tanks' ), 10, 2 );
			add_filter( self::TODAY_PULL_FILTER, array( self::class, 'filter_today_pull' ), 10, 1 );
			add_action( 'save_post_product', array( Store::class, 'clear_species_cache' ), 10, 0 );
			// A product deleted for good, without the trash, is saved by nothing: its fish is an unlisted fish at once.
			add_action( 'deleted_post', array( self::class, 'product_deleted' ), 10, 2 );
			// Cron runs outside wp-admin: the uploaded workbook's cleanup is hooked on every request.
			add_action( self::IMPORT_CLEANUP_HOOK, array( self::class, 'import_cleanup' ), 10, 0 );
			// The Stats tab's Real sales keeps what it read from WooCommerce in a transient: drop it when an
			// order changes status and when WooCommerce updates its order tables (a moment after the order is
			// saved). Registering costs nothing; the callback runs only then.
			foreach ( array( 'woocommerce_order_status_changed', 'woocommerce_analytics_update_order_stats', 'woocommerce_analytics_delete_order_stats' ) as $hook ) {
				add_action( $hook, array( Stats_Sales::class, 'flush' ), 10, 0 );
			}
			// The theme's Tools button "Add fish lines to past invoice orders" rewrites order lines without
			// a status change, and ends its request: drop the cache just before it runs.
			add_action( 'admin_post_fishotel_invoice_backfill', array( Stats_Sales::class, 'flush' ), 1, 0 );
			// A past order line keeps the size text it was bought with, also after "Tidy up the sizes"
			// removed that size from the list. The callback reads nothing unless an order line is shown.
			add_filter( 'woocommerce_order_item_display_meta_value', array( Sizes::class, 'order_size_name' ), 10, 2 );
			// A clean system is not fed on the day its fish ship: what was read of today's orders is dropped
			// when an order changes. Nothing is read here — only where the day's to-do is shown.
			Ship_Lines::register();
			// Reserved → Pull today → Shipped: a sold fish is reserved in its tank and taken out when its order
			// ships. The order hooks and the hourly sweep — nothing is read here (Settings::get() is one
			// autoloaded option).
			Reserve_Shop::register( Settings::get() );
			// "Show real quarantine dates on fish pages": the answers are worked out in wp-admin and cron and
			// stored; while the switch is off nothing is hooked but the switch itself.
			Public_Store::register( Settings::get() );

			// Unpack on the phone (0.46.36): any Undo of a bag (the phone's, the History tab's) puts its
			// line's received / DOA counts right. Any other event returns at once, without a query.
			add_action( 'fishotel_cleanroom_event_recorded', array( Unpack_Bag::class, 'on_event_recorded' ), 10, 4 );
			// The QT runs before the count (0.46.42): the Undo of such a check-in gives its line back to the record.
			add_action( 'fishotel_cleanroom_event_recorded', array( Early_Qt::class, 'on_event_recorded' ), 10, 4 );

			$front = new Front_Desk();
			$front->init();

			if ( is_admin() ) {
				require_once self::path() . 'class-admin.php';
				require_once self::path() . 'class-admin-workbook.php';
				require_once self::path() . 'class-admin-stats.php';
				require_once self::path() . 'class-admin-import.php';
				// The order page's line importer: admin only, so nothing of it is read on a shop request.
				require_once self::path() . 'class-order-import.php';
				require_once self::path() . 'class-import-layouts.php';
				require_once self::path() . 'class-admin-order-import.php';
				require_once self::path() . 'class-admin-temp.php';
				// "Fish with no product yet": the Species tab's view, the marks, the two acts.
				require_once self::path() . 'class-admin-no-product.php';
				// The Shop App's Board screen (its request is admin-ajax.php): the Board tab's overview as data.
				require_once self::path() . 'class-app-board.php';

				$settings = new Settings();
				$settings->init();

				// The To do tab's corrections: It was tank… / Pulled from a different tank / Ignore.
				require_once self::path() . 'class-admin-reserve.php';
				Admin_Reserve::init();

				$admin = new Admin();
				$admin->init();

				$temp = new Admin_Temp();
				$temp->init();

				$workbook = new Admin_Workbook();
				$workbook->init();

				$import = new Admin_Import();
				$import->init();

				$order_import = new Admin_Order_Import();
				$order_import->init();

				$no_product = new Admin_No_Product();
				$no_product->init();

				// Settings → Sizes → "Tidy up the sizes": its AJAX and assets. It does nothing until a button is pressed.
				require_once self::path() . 'class-admin-sizes-tidy.php';
				$tidy = new Admin_Sizes_Tidy();
				$tidy->init();
			}
		}

		/**
		 * The one-off cron event Admin_Import schedules for every upload:
		 * delete the workbooks whose preview has expired.
		 */
		public static function import_cleanup() {
			require_once self::path() . 'class-admin-import.php';
			Admin_Import::cleanup();
		}

		/**
		 * Register the admin submenu.
		 */
		public static function register_menu() {
			self::load();
			require_once self::path() . 'class-admin.php';
			require_once self::path() . 'class-admin-workbook.php';
			require_once self::path() . 'class-admin-stats.php';
			require_once self::path() . 'class-admin-import.php';
			require_once self::path() . 'class-order-import.php';
			require_once self::path() . 'class-import-layouts.php';
			require_once self::path() . 'class-admin-order-import.php';
			require_once self::path() . 'class-admin-temp.php';
			require_once self::path() . 'class-admin-sizes-tidy.php';

			add_submenu_page(
				'fishotel-misc',
				__( 'Systems', 'fishotel-misc-plugin' ),
				__( 'Systems', 'fishotel-misc-plugin' ),
				self::CAPABILITY,
				self::MENU_SLUG,
				array( new Admin(), 'render_page' )
			);
		}

		/**
		 * Plugin-activation callback: install the tables (forced past the
		 * version gate so a deactivate / reactivate recreates a dropped one),
		 * which seeds the layout when the buildings table is empty.
		 */
		public static function activate() {
			self::load();

			try {
				Store::install( true );
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}

		/**
		 * Plugin-deactivation callback: drop the species cache. Every table
		 * is deliberately kept.
		 */
		public static function deactivate() {
			self::load();
			Store::clear_species_cache();
			Reserve_Shop::unschedule();
			Public_Store::mark_gap(); // Nothing watches the records now: the fish pages' answers are set aside on return.
		}

		/**
		 * The section is switched off: no hourly sweep is left behind
		 * (wp_next_scheduled() reads the autoloaded cron option — no query,
		 * no class file loaded).
		 */
		public static function boot_disabled() {
			foreach ( array( 'fishotel_cleanroom_reserve_sweep', 'fishotel_cleanroom_public_facts_hourly', 'fishotel_cleanroom_public_facts_daily', 'fishotel_cleanroom_public_facts_soon' ) as $hook ) {
				if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_clear_scheduled_hook' ) && wp_next_scheduled( $hook ) ) {
					wp_clear_scheduled_hook( $hook );
				}
			}
			// Nothing watches the records while the section is off: the fish pages' stored answers are set
			// aside when it comes back (one autoloaded read; written once).
			$watch = function_exists( 'get_option' ) ? get_option( 'fishotel_cleanroom_public_facts_watch', null ) : null;
			if ( is_array( $watch ) && empty( $watch['gap'] ) && function_exists( 'update_option' ) ) {
				$watch['gap'] = true;
				update_option( 'fishotel_cleanroom_public_facts_watch', $watch, true );
			}
		}

		/**
		 * Today's calendar date in the site zone (the Batch plugin's delivery
		 * rules when present, else current_time()).
		 *
		 * @return string Y-m-d
		 */
		public static function today() {
			if ( function_exists( 'fishotel_delivery_rules' ) ) {
				try {
					$rules = fishotel_delivery_rules();
					if ( is_object( $rules ) && method_exists( $rules, 'today' ) ) {
						$today = $rules->today();
						if ( $today instanceof \DateTimeInterface ) {
							return $today->format( 'Y-m-d' );
						}
						if ( is_string( $today ) && Replay::is_date( $today ) ) {
							return $today;
						}
					}
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}

			return (string) current_time( 'Y-m-d' );
		}

		/**
		 * The site zone.
		 *
		 * @return \DateTimeZone
		 */
		public static function timezone() {
			if ( function_exists( 'wp_timezone' ) ) {
				return wp_timezone();
			}
			return new \DateTimeZone( 'UTC' );
		}

		/**
		 * The Front Desk URL of a tank — what the QR labels encode.
		 *
		 * @param int $tank_number Tank number (0 = the tank picker).
		 * @return string
		 */
		public static function front_desk_url( $tank_number = 0 ) {
			$query = self::QUERY_VAR . '=1';
			if ( (int) $tank_number > 0 ) {
				$query .= '&tank=' . (int) $tank_number;
			}
			return home_url( '/?' . $query );
		}

		/**
		 * The Front Desk's Unpack screen for a fish order (0.46.36): what
		 * the order page's QR code and link open on the phone.
		 *
		 * @param int $order_id The order (0 = the waiting order: &unpack=waiting).
		 * @return string
		 */
		public static function unpack_url( $order_id = 0 ) {
			return home_url( '/?' . self::QUERY_VAR . '=1&unpack=' . ( (int) $order_id > 0 ? (int) $order_id : 'waiting' ) );
		}

		/**
		 * The Board's To do tab (built without the admin classes, so it is
		 * there on any request).
		 *
		 * @return string
		 */
		public static function todo_url() {
			return admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=todo' );
		}

		/**
		 * How much is left to do in the tanks today (see
		 * fishotel_cleanroom_todo()): Todo::summary() of the day's list by
		 * water system, or null when the section is switched off, the tables
		 * are not there or anything goes wrong — never an exception for the
		 * screen that asked, and not one query while the section is off.
		 *
		 * @return array{left: int, total: int, all_done: bool, flags: int, text: string, url: string}|null
		 */
		public static function todo_summary() {
			if ( ! self::$booted ) {
				return null; // Switched off: the room is nobody's business (and nothing is kept).
			}
			if ( array_key_exists( 'summary', self::$memo ) ) {
				return self::$memo['summary']; // The Today page asks twice (its line and its Pull today block): one read.
			}
			$room                  = self::today_room();
			self::$memo['summary'] = is_array( $room ) && is_array( $room['todo'] ?? null ) ? Todo::summary( $room['todo'], self::todo_url() ) : null;
			return self::$memo['summary'];
		}

		/**
		 * The room today, read once per request for the screens outside this
		 * section that ask about it (the To do count, the Today page's lines):
		 * null when the section is switched off, the tables are not there or
		 * anything goes wrong — never an exception for the screen that asked,
		 * and not one query while the section is off.
		 *
		 * @return array|null Store::room().
		 */
		private static function today_room() {
			if ( ! self::$booted ) {
				return null; // Switched off: the room is nobody's business.
			}
			if ( null !== self::$today_room ) {
				return self::$today_room ?: null;
			}
			self::$today_room = false;
			try {
				self::load();
				if ( ! Store::tables_exist() ) {
					return null;
				}
				$store             = new Store();
				self::$today_room  = $store->room( self::today(), Settings::get(), Settings::protocols() );
				self::$today_store = $store;
			} catch ( \Throwable $e ) {
				self::$today_room = false;
			}
			return self::$today_room ?: null;
		}

		/**
		 * What this request already read: the To do count, and the order
		 * lines' tanks (fishotel_cleanroom_line_tanks()).
		 *
		 * @var array
		 */
		private static $memo = array();

		/**
		 * Forget what this request read (a test, or a long-running script).
		 */
		public static function line_tanks_reset() {
			self::$memo        = array();
			self::$today_room  = null;
			self::$today_store = null;
		}

		/**
		 * Filter callback: apply_filters( 'fishotel_today_pull', null ) — the
		 * day's pull count for the Today page (Todo::summary()['pull']), for
		 * a user who may open the To do tab; null on a day with nothing to
		 * pull.
		 *
		 * @param mixed $value Incoming value (null unless something answered first).
		 * @return array|null|mixed
		 */
		public static function filter_today_pull( $value = null ) {
			if ( null !== $value ) {
				return $value;
			}
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( self::CAPABILITY ) ) {
				return null;
			}
			$summary = self::todo_summary();
			return is_array( $summary ) && is_array( $summary['pull'] ?? null ) ? $summary['pull'] : null;
		}

		/**
		 * fishotel_cleanroom_line_tanks(): where many order lines' fish are.
		 * Null while the section is switched off, while reserving is off, when
		 * the tables are not there, for anything that is not a list, and on
		 * any error. Kept for the request: a line or a group read once is
		 * never read again. Never writes.
		 *
		 * @param mixed $items Order lines: WC_Order_Item objects (their details are already loaded) or item ids.
		 * @return array{buildings: int, lines: array<int, array{tanks: array[], fish: int}>}|null
		 */
		public static function line_tanks( $items ) {
			if ( ! self::$booted || ! is_array( $items ) ) {
				return null;
			}
			try {
				self::load();
				if ( ! Store::tables_exist() || ! Reserve_Shop::enabled( Settings::get() ) ) {
					return null;
				}
				$store = new Store();
				$memo  = self::$memo['lines'] ?? array();
				$held  = array();
				$ask   = array();
				foreach ( $items as $item ) {
					if ( is_object( $item ) && method_exists( $item, 'get_id' ) && method_exists( $item, 'get_meta' ) ) {
						$id = (int) $item->get_id();
						if ( $id > 0 && ! isset( $memo[ $id ] ) ) {
							$held[ $id ] = Reserve::held( $item->get_meta( Reserve::META ) );
						}
					} elseif ( is_scalar( $item ) && is_numeric( $item ) && (int) $item > 0 && ! isset( $memo[ (int) $item ] ) ) {
						$ask[ (int) $item ] = (int) $item;
					}
				}
				$ask = array_diff_key( $ask, $held );
				if ( $ask ) {
					$read = $store->item_reservations( array_values( $ask ) );
					foreach ( $ask as $id ) {
						$held[ $id ] = $read[ $id ] ?? array();
					}
				}
				$stays  = self::$memo['stays'] ?? array();
				$wanted = array();
				foreach ( $held as $one ) {
					foreach ( array_keys( $one ) as $stay_id ) {
						if ( ! array_key_exists( $stay_id, $stays ) ) {
							$wanted[ $stay_id ] = $stay_id;
						}
					}
				}
				if ( $wanted ) {
					$read = $store->stay_tanks( array_values( $wanted ) );
					foreach ( $wanted as $stay_id ) {
						$stays[ $stay_id ] = $read[ $stay_id ] ?? null; // null: the group is gone.
					}
				}
				foreach ( $held as $id => $one ) {
					$tanks       = Reserve::line_tanks( $one, array_filter( $stays ) );
					$memo[ $id ] = array(
						'tanks' => $tanks,
						'fish'  => (int) array_sum( array_column( $tanks, 'qty' ) ),
						'held'  => Reserve::line_held( $one, array_filter( $stays ) ), // The order Pull today trims a refund in.
					);
				}
				if ( ! isset( self::$memo['buildings'] ) ) {
					self::$memo['buildings'] = $store->building_count();
				}
				self::$memo['lines'] = $memo;
				self::$memo['stays'] = $stays;
			} catch ( \Throwable $e ) {
				return null;
			}

			$lines = array();
			foreach ( $items as $item ) {
				$id = is_object( $item ) && method_exists( $item, 'get_id' ) ? (int) $item->get_id() : ( is_scalar( $item ) && is_numeric( $item ) ? (int) $item : 0 );
				if ( $id > 0 && isset( $memo[ $id ] ) ) {
					$lines[ $id ] = $memo[ $id ];
				}
			}
			ksort( $lines );
			return array(
				'buildings' => (int) self::$memo['buildings'],
				'lines'     => $lines,
			);
		}

		/**
		 * Filter callback: apply_filters( 'fishotel_cleanroom_line_tanks', null, $items ).
		 *
		 * @param mixed $value Incoming value (null unless something answered first).
		 * @param mixed $items Order lines.
		 * @return array|null|mixed
		 */
		public static function filter_line_tanks( $value, $items = array() ) {
			if ( null !== $value ) {
				return $value;
			}
			return self::line_tanks( $items );
		}

		/**
		 * Filter callback: apply_filters( 'fishotel_cleanroom_todo', null ).
		 *
		 * @param mixed $value Incoming value (null unless something answered first).
		 * @return array|null|mixed
		 */
		public static function filter_todo( $value = null ) {
			if ( null !== $value ) {
				return $value;
			}
			return self::todo_summary();
		}

		/**
		 * Filter callback: the Today section's lines
		 * (apply_filters( 'fishotel_today_lines', array() )) gain "Tanks: N
		 * things to do" with a link to the To do tab — for a user who may
		 * open it, on a day with something due — and, under Fish room, a red
		 * line for what is past due (Past_Due): one per building or
		 * temporary tank, or the one group that is late there.
		 *
		 * @param mixed $lines The lines so far.
		 * @return array[]
		 */
		public static function filter_today_lines( $lines = array() ) {
			$lines = is_array( $lines ) ? $lines : array();
			if ( ! function_exists( 'current_user_can' ) || ! current_user_can( self::CAPABILITY ) ) {
				return $lines;
			}
			$summary = self::todo_summary();
			$lines   = is_array( $summary ) ? Todo::with_today_line( $lines, Todo::today_line( $summary ) ) : $lines;
			// ACTION NEEDED: one red line per building or temporary tank (linked to its groups; one group alone, to it), the unrecorded Finished QT days as one.
			$room = self::today_room();
			if ( is_array( $room ) ) {
				try {
					// What was missed in quarantine (0.46.39): one red line, linked to the red box on To do.
					$lines = Missed::with_today_line( $lines, isset( $room['todo']['missed'] ) && is_array( $room['todo']['missed'] ) ? Missed::today_line( $room['todo']['missed'], self::todo_url() ) : null );
				} catch ( \Throwable $e ) {
					unset( $e ); // The other lines still go out.
				}
				try {
					$lines = self::with_shelf_line( $lines ); // What to order for the fish room (0.46.40): one line, only while something is low.
				} catch ( \Throwable $e ) {
					unset( $e );
				}
			}
			try {
				return is_array( $room ) ? Past_Due::with_today_lines( $lines, Past_Due::today_lines( (array) ( $room['tanks'] ?? array() ) ) ) : $lines;
			} catch ( \Throwable $e ) {
				return $lines;
			}
		}

		/**
		 * The Today lines with the shelf's one (0.46.40, Shelf_Book), read
		 * once per request: there while something counted is low, replacing
		 * one already there under its key.
		 *
		 * @param array[] $lines The lines so far.
		 * @return array[]
		 */
		private static function with_shelf_line( array $lines ) {
			if ( ! array_key_exists( 'shelf', self::$memo ) ) {
				$status              = null !== self::$today_store ? Shelf_Book::status( self::$today_store, self::today(), Settings::get() ) : null;
				self::$memo['shelf'] = null !== $status ? Shelf_Book::today_line( $status, self::todo_url() ) : null;
			}
			$out = array();
			foreach ( $lines as $line ) {
				if ( ! is_array( $line ) || Shelf_Book::TODAY_KEY !== (string) ( $line['key'] ?? '' ) ) {
					$out[] = $line;
				}
			}
			if ( null !== self::$memo['shelf'] ) {
				$out[] = self::$memo['shelf'];
			}
			return $out;
		}

		/**
		 * The per-product facts (see fishotel_cleanroom_product_facts()):
		 * null when the product has no open stay here — the theme then falls
		 * back to the product's own meta, exactly as when nobody answers —
		 * and null while the section is switched off.
		 *
		 * @param int $product_id Product ID.
		 * @return array{live_total: int, ready_total: int, in_qt: array[], cleared: array[], next: array|null}|null
		 */
		public static function product_facts( $product_id ) {
			if ( ! self::$booted ) {
				// Switched off: nothing is answered and nothing is loaded — the other sections tell "the Clean
				// Room is on" by its classes being there, so loading them here would have the Invoices picker,
				// Lost Fish, Requests and Packing read a room that is switched off.
				return null;
			}
			try {
				self::load();
				$store = new Store();
				$facts = $store->product_facts( (int) $product_id, self::today(), Settings::get() );
			} catch ( \Throwable $e ) {
				return null;
			}

			return is_array( $facts ) ? self::facts_or_null( $facts ) : null;
		}

		/**
		 * fishotel_cleanroom_stay_sizes(): the product and size of tank
		 * groups by id — nothing while the section is switched off.
		 *
		 * @param mixed $stay_ids Stay ids.
		 * @return array<int, array{product_id: int, size_slug: string}>
		 */
		public static function stay_sizes( $stay_ids ) {
			if ( ! self::$booted || ! is_array( $stay_ids ) ) {
				return array();
			}
			try {
				self::load();
				$store = new Store();
				return $store->stay_sizes( $stay_ids );
			} catch ( \Throwable $e ) {
				return array();
			}
		}

		/**
		 * A facts array, or null when it describes no stay at all (in_qt and
		 * cleared both empty) — pure, so the rule is testable.
		 *
		 * @param array $facts Store::product_facts().
		 * @return array|null
		 */
		public static function facts_or_null( array $facts ) {
			if ( empty( $facts['in_qt'] ) && empty( $facts['cleared'] ) ) {
				return null;
			}
			return $facts;
		}

		/**
		 * deleted_post: a product was deleted for good (the trash emptied, or
		 * a delete that went around the trash). Nothing saves it, so
		 * save_post_product never hears of it: drop the kept fish lists here.
		 * Its groups in the tanks are unlisted fish from now on — the list
		 * "Fish with no product yet" says so at once, and so must the search.
		 * Any other post that is deleted (an order, a revision) is none of
		 * this section's business.
		 *
		 * @param int   $post_id The post that was deleted.
		 * @param mixed $post    Its row as it was (WP_Post), when WordPress hands it over.
		 */
		public static function product_deleted( $post_id = 0, $post = null ) {
			unset( $post_id );
			if ( is_object( $post ) && isset( $post->post_type ) && 'product' !== (string) $post->post_type ) {
				return;
			}
			Store::clear_species_cache();
		}

		/**
		 * A product's PUBLIC facts (see fishotel_cleanroom_public_facts()):
		 * the stored answer, read with one option and no Clean Room query.
		 * Null while the section is switched off, while "Show real
		 * quarantine dates on fish pages" is off, for anything that is not
		 * a parent product (a variation too), when nothing is stored, when
		 * the last full pass is more than two days old, and on any error.
		 *
		 * @param int $product_id Product ID (the parent).
		 * @return array|null
		 */
		public static function public_facts( $product_id ) {
			if ( ! self::$booted ) {
				return null;
			}
			try {
				$product_id = (int) $product_id;
				if ( $product_id <= 0 || ! Public_Store::enabled( Settings::get() ) ) {
					return null;
				}
				if ( function_exists( 'get_post_type' ) && 'product' !== get_post_type( $product_id ) ) {
					return null; // A variation, or no product at all.
				}
				return Public_Store::read( $product_id, self::today() );
			} catch ( \Throwable $e ) {
				return null;
			}
		}

		/**
		 * The quarantine days of an order's invoice fish lines (see
		 * fishotel_cleanroom_order_dates()). Null — decided from the
		 * autoloaded settings, before any query — while the section is
		 * switched off, while "Show real quarantine dates on fish pages"
		 * is off, and on any error.
		 *
		 * @param int $order_id Order id.
		 * @return array|null
		 */
		public static function order_dates( $order_id ) {
			if ( ! self::$booted ) {
				return null;
			}
			try {
				$settings = Settings::get();
				if ( ! Public_Store::enabled( $settings ) ) {
					return null;
				}
				return Line_Dates_Shop::order_dates( (int) $order_id, $settings );
			} catch ( \Throwable $e ) {
				return null;
			}
		}

		/**
		 * Whether the quarantine dates are shown (see
		 * fishotel_cleanroom_dates_shown()).
		 *
		 * @return bool
		 */
		public static function dates_shown() {
			if ( ! self::$booted ) {
				return false;
			}
			try {
				return (bool) Public_Store::enabled( Settings::get() );
			} catch ( \Throwable $e ) {
				return false;
			}
		}

		/**
		 * The quarantine days of an invoice product's fish lines (see
		 * fishotel_cleanroom_invoice_dates()) — null as order_dates().
		 *
		 * @param int $product_id The invoice's product.
		 * @return array|null
		 */
		public static function invoice_dates( $product_id ) {
			if ( ! self::$booted ) {
				return null;
			}
			try {
				$settings = Settings::get();
				if ( ! Public_Store::enabled( $settings ) ) {
					return null;
				}
				return Line_Dates_Shop::invoice_dates( (int) $product_id, $settings );
			} catch ( \Throwable $e ) {
				return null;
			}
		}

		/**
		 * Filter callback: apply_filters( 'fishotel_cleanroom_public_facts', null, $product_id ).
		 *
		 * @param mixed $value      Incoming value (null unless something answered first).
		 * @param int   $product_id Product ID.
		 * @return array|null|mixed
		 */
		public static function filter_public_facts( $value, $product_id = 0 ) {
			if ( null !== $value ) {
				return $value;
			}
			return self::public_facts( (int) $product_id );
		}

		/**
		 * Filter callback: apply_filters( 'fishotel_product_qt_facts', null, $product_id ).
		 *
		 * @param mixed $value      Incoming value (null unless something answered first).
		 * @param int   $product_id Product ID.
		 * @return array|null|mixed Null when the product has no stay here.
		 */
		public static function filter_facts( $value, $product_id = 0 ) {
			if ( null !== $value ) {
				return $value;
			}
			return self::product_facts( (int) $product_id );
		}
	}
}

namespace {

	if ( ! function_exists( 'fishotel_cleanroom_product_facts' ) ) {
		/**
		 * The Clean Room facts for a product: how many are alive here, the
		 * stays in quarantine (with their day numbers), the cleared stays and
		 * the next one that can ship. The theme's fish page will read this.
		 *
		 * This function exists only while the Misc plugin is active, so
		 * guard it with function_exists(), or read
		 * apply_filters( 'fishotel_product_qt_facts', null, $id ), which is
		 * always safe and simply stays null when nobody answers. While the
		 * Clean Room section is switched off it answers null and runs no
		 * query (the plugin loads every section's file, switched on or not).
		 *
		 * A stay may or may not be linked to a product; a product with no
		 * open stay here gets NULL (the theme falls back to the product's own
		 * meta), never zeros.
		 *
		 * Each stay's sale_ready_date is its effective sale date — its own
		 * date, else its batch's (the fish order's "Goes on sale"),
		 * else NULL: a stay without a chosen date is not for sale, so a
		 * theme must handle null (it used to be a computed string).
		 * sale_date_source says where the date comes from ('own' /
		 * 'batch', null without a date); sale_ready is true from that date
		 * on (the date itself counts, site time) for every open stay,
		 * cleared or still in QT; ready_total counts their fish. next is
		 * the stay for sale with fish left, else the earliest sale date (a
		 * stay without one sorts last). checkin_date, cleared_date and day
		 * are null when nobody knows them (fish that were already here,
		 * added by hand): a page shows nothing there, never "unknown".
		 *
		 * @param int $product_id Product ID.
		 * @return array{
		 *   live_total: int,
		 *   ready_total: int,
		 *   in_qt: array<int, array{stay_id: int, qty_live: int, checkin_date: string|null, cleared_date: string|null, sale_ready_date: string|null, sale_date_source: string|null, sale_ready: bool, day: int|null, tank: string}>,
		 *   cleared: array<int, array{stay_id: int, qty_live: int, checkin_date: string|null, cleared_date: string|null, sale_ready_date: string|null, sale_date_source: string|null, sale_ready: bool, day: int|null, tank: string}>,
		 *   next: array{checkin_date: string|null, cleared_date: string|null, sale_ready_date: string|null, sale_date_source: string|null, sale_ready: bool, day: int|null, tank: string, qty_live: int}|null
		 * }|null
		 */
		function fishotel_cleanroom_product_facts( $product_id ) {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::product_facts( (int) $product_id );
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_public_facts' ) ) {
		/**
		 * What a fish page may say about a product's quarantine — the
		 * PUBLIC answer, safe to print. The theme reads this, never
		 * fishotel_cleanroom_product_facts() (which carries tanks, counts
		 * and group ids for wp-admin).
		 *
		 * It reads one stored option (worked out in wp-admin and cron) and
		 * never queries a Clean Room table. Guard it with function_exists(),
		 * or read apply_filters( 'fishotel_cleanroom_public_facts', null, $id ),
		 * which gives the same answer and stays null when nobody answers.
		 *
		 * Null when nothing is known: the switch "Show real quarantine dates
		 * on fish pages" is off (it is after the update), the Clean Room
		 * section is off, the id is not a parent product (a variation is
		 * null), nothing is stored for it, the last full pass is more than
		 * two days old, or anything goes wrong. Otherwise exactly:
		 *
		 *   [ 'all'     => <answer>,                    over every counted group
		 *     'sizes'   => [ '<size key>' => <answer> ], keys that match a variation
		 *     'unsized' => bool ]                       a counted group has no size
		 *                                               (or one the product lacks)
		 *   <answer> = [ 'state' => 'released'|'observation'|'in_quarantine'|'waiting'|'mixed',
		 *                'checkin_from' => 'Y-m-d'|null, 'checkin_to' => 'Y-m-d'|null,
		 *                'release_from' => 'Y-m-d'|null, 'release_to' => 'Y-m-d'|null ]
		 *
		 * The four dates are set on released and observation only (all four),
		 * null on the other three states. release_* is the groups' SALE date
		 * (the end of the 28 days), never the cleared date (the move into
		 * observation). observation is stored only for a product whose
		 * Coming Soon moment is ahead, and then release_from = release_to =
		 * the moment's site day.
		 *
		 * @param int $product_id Product ID (the parent).
		 * @return array|null
		 */
		function fishotel_cleanroom_public_facts( $product_id ) {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::public_facts( (int) $product_id );
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_order_dates' ) ) {
		/**
		 * The quarantine days of the customer's OWN fish on an order's
		 * invoice lines — what the theme prints beside each line of an
		 * invoice on the WEBSITE (order pages, invoice page, cart, checkout;
		 * never in an e-mail or the PDF). Each
		 * line speaks of the tank group(s) that line itself is in (its
		 * reservation, else the group the invoice was built from in the
		 * Invoices section), never of other fish of that kind.
		 *
		 * Guard it with function_exists() (Misc 0.46.28 and later). Ask
		 * it once per order and request.
		 *
		 * NULL = say nothing anywhere: "Show real quarantine dates on fish
		 * pages" is off, the Clean Room section is off, or anything went
		 * wrong. Decided before any query: with the switch off it runs
		 * none.
		 *
		 * Otherwise an array (often empty) of key => line answer, for the
		 * lines that have one; a line with no entry gets nothing. Keys:
		 * "<item id>" for an invoice fish line of its own (order item meta
		 * _fh_invoice_fish), "<item id>:<n>" for a fish row of an invoice
		 * kept as ONE line (n = the row's index in that item's
		 * _fh_invoice_lines JSON). PHP keeps a key made of digits only as
		 * an integer: read it as $dates[ (string) $item_id ]. Ordinary
		 * shop lines, the "Adjustment", credits and notes are never keyed;
		 * a cancelled, refunded, failed or draft order, and a combined box
		 * (_fishotel_is_fulfillment), get [].
		 *
		 * A line answer, exactly these keys in this order:
		 *
		 *   [ 'name'          => string,   the line's own name (the theme checks it)
		 *     'state'         => 'ready' | 'in_quarantine' | 'checked_in',
		 *     'checked_in'    => [ 'Y-m-d', ... ],  Received: every check-in day, oldest first (at least one)
		 *     'ready'         => 'Y-m-d' | null,    Ready to ship: the sale day (state 'ready') — or
		 *     'ready_planned' => 'Y-m-d' | null,    the planned day (never both; customers read it as "Finished QT")
		 *     'origin'        => [ string, ... ] ]  where the fish came from ([] = nothing to say)
		 *
		 * Nothing else: no group, tank, batch, supplier, cost, count, order
		 * or customer (the origin is the fish order's "Origin" alone, and
		 * only while the setting shows it) — and never the Clean Room day,
		 * the day the group moved from the Spa into a Clean Room tank, nor
		 * its planned day: the owner keeps that day to the staff screens
		 * (0.46.30; an older answer carried it as finished_qt /
		 * finished_qt_planned). Worked out at every call (once per request), so a
		 * changed date, a swap, a death or a refund shows at once.
		 *
		 * @param int $order_id Order id.
		 * @return array<int|string, array>|null
		 */
		function fishotel_cleanroom_order_dates( $order_id ) {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::order_dates( (int) $order_id );
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_invoice_dates' ) ) {
		/**
		 * The quarantine days of the fish lines of an invoice product (the
		 * invoice's own page, the cart, the checkout) — the shape of
		 * fishotel_cleanroom_order_dates(), keyed "<n>": the row's index
		 * in the product's _fh_invoice_lines JSON.
		 *
		 * Only an invoice built in the Invoices section says which group
		 * each fish is in: a row is answered when it is paired with the
		 * line it was written from (same place, same name). An invoice
		 * made by hand, or with the Invoices section off, gets [] — its
		 * fish get their days once paid and placed in their tanks (on the
		 * order). Null exactly as fishotel_cleanroom_order_dates().
		 *
		 * @param int $invoice_product_id The invoice's product (the parent).
		 * @return array<int, array>|null
		 */
		function fishotel_cleanroom_invoice_dates( $invoice_product_id ) {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::invoice_dates( (int) $invoice_product_id );
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_dates_shown' ) ) {
		/**
		 * Whether the quarantine dates are shown to customers: the Clean
		 * Room section on and "Show real quarantine dates on fish pages"
		 * ticked. Reads the autoloaded settings only (no query). The theme
		 * asks it to word the cart's pill as the rest of the site ("Finished
		 * QT" while the dates are shown, its old words while they are not).
		 * Guard it with function_exists() (Misc 0.46.28 and later).
		 *
		 * @return bool
		 */
		function fishotel_cleanroom_dates_shown() {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::dates_shown();
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_stay_sizes' ) ) {
		/**
		 * The product and the size of tank groups (Clean Room stays) by id:
		 * stay id → { product_id: int (0 without one), size_slug: string
		 * ('' without one) }; a group that is not there is left out. The
		 * Packing section asks it for a fish reserved from a group
		 * (`_fh_stay`) that has no shop product on its order line — one
		 * query for every id asked, read only.
		 *
		 * An empty array while the section is switched off, when its tables
		 * are not there, or when anything goes wrong. Guard it with
		 * function_exists().
		 *
		 * @param int[] $stay_ids Stay ids.
		 * @return array<int, array{product_id: int, size_slug: string}>
		 */
		function fishotel_cleanroom_stay_sizes( $stay_ids ) {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::stay_sizes( $stay_ids );
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_line_tanks' ) ) {
		/**
		 * Where is this order line's fish? For many order lines at once, from
		 * each line's reservation (`_fh_stay`, written when "Reserve sold
		 * fish in their tank" is on) and the Systems groups. The Batch
		 * Manager's Ship Day pick list asks it for every fish line of the
		 * day it prints — today's or a later one.
		 *
		 * Pass the order lines (WC_Order_Item objects — their details are
		 * already loaded, nothing is read for them — or item ids, read in
		 * ONE query). Answer:
		 *
		 *   [ 'buildings' => int,   how many buildings the shop has (name one only when > 1)
		 *     'lines'     => [ item id => [ 'tanks' => [ [ 'building' => 'Building 1', 'building_id' => int,
		 *                                                  'tank' => 121, 'qty' => 2 ], ... ],
		 *                                   'fish'  => int,   the fish of the line with a known tank
		 *                                   'held'  => [ same shape, one per group, tank 0 = not known ] ] ] ]
		 *
		 * 'held' (0.46.28.1) is the reservation in the order it was made: when
		 * fewer fish still ship than were reserved (a refund), the caller takes
		 * them from the top of 'held' — the same fish the Clean Room's own Pull
		 * today list names — and prints them in the order of 'tanks'.
		 *
		 * Every line asked is in 'lines'. A line with no reservation, or whose
		 * group is gone, has no tanks: its fish are "tank not known" — the
		 * caller knows which lines are fish and how many still ship. Tanks are
		 * building by building, then tank by tank; two groups in one tank are
		 * one entry. One query for the groups and one for the buildings,
		 * whatever the number of orders; kept for the request; never a write.
		 *
		 * Null while the Systems section is switched off, while reserving is
		 * off, when its tables are not there, for anything that is not a list,
		 * and on any error: the caller then prints nothing. Guard it with
		 * function_exists(), or read
		 * apply_filters( 'fishotel_cleanroom_line_tanks', null, $items ).
		 *
		 * @param mixed $items Order lines (objects or ids).
		 * @return array|null
		 */
		function fishotel_cleanroom_line_tanks( $items ) {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::line_tanks( $items );
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_size_key' ) ) {
		/**
		 * The key a size goes by in fishotel_cleanroom_public_facts()'s
		 * 'sizes': the Clean Room's size slug of a variation's size value
		 * ('2 - 3.5"' → "2-3-5", 'medium' → "medium"), so the theme never
		 * copies the rule. Pure; works whatever is switched on.
		 *
		 * @param string $size_value The size attribute's value on a variation.
		 * @return string '' when nothing is left.
		 */
		function fishotel_cleanroom_size_key( $size_value ) {
			require_once FISHOTEL_MISC_PATH . 'includes/sections/clean-room/class-sizes.php';
			return \FisHotel\Misc\Sections\Clean_Room\Sizes::slug( is_scalar( $size_value ) ? (string) $size_value : '' );
		}
	}

	if ( ! function_exists( 'fishotel_cleanroom_todo' ) ) {
		/**
		 * How much is left to do in the tanks today — the count at the top
		 * of the Clean Room's "To do" list (everything due today, by water
		 * system: each building once, each temporary tank on its own).
		 *
		 * This function exists only while the Misc plugin is active: guard
		 * it with function_exists(), or read
		 * apply_filters( 'fishotel_cleanroom_todo', null ), which is always
		 * safe and stays null when nobody answers. While the Clean Room
		 * section is switched off it answers null and runs no query. It
		 * reads the room (a handful of queries), so call it where the
		 * answer is shown, not on every request.
		 *
		 * @return array{left: int, total: int, all_done: bool, flags: int, text: string, url: string}|null
		 *         left / total: lines still open / in all; all_done: something was due and nothing is left;
		 *         flags: copper warnings (a reading below the floor, or a test day that went by without one);
		 *         text: "Tanks: 3 things to do" / "Tanks: all done" / "Tanks: nothing due today";
		 *         url: the To do tab. Null when the section is switched off or its tables do not exist.
		 */
		function fishotel_cleanroom_todo() {
			return \FisHotel\Misc\Sections\Clean_Room\Clean_Room::todo_summary();
		}
	}
}
