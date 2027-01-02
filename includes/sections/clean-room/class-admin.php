<?php
/**
 * Clean Room admin — the Room Board page under FisHotel Tools (Board /
 * Stays / Events / Settings; the Fish orders / Species / Stats tabs are
 * handed to Admin_Workbook, the To do tab, the Board's Temporary area and
 * the temporary tanks' history to Admin_Temp), the stays CSV, the
 * printable QR labels (a temporary slot prints "TEMP 1" and its number), the
 * stay edits from the Stays tab (counts, dates, a move, the seam fields),
 * the per-row Undo on the Events tab, the Coming Soon release button and
 * the product meta box — which also edits the sale date of each open
 * stay of the product, saved with the product's Update button
 * (save_meta_box(): its own nonce, edit_post AND manage_woocommerce;
 * nothing on autosave, quick / bulk edit or REST; never in the way of
 * the product save).
 *
 * A stay's size (one of the standard sizes — Sizes) shows beside its
 * species on the Board and the Stays tab and is set in the Stays tab's
 * Edit (edit_stay_fields(), the testable half of that save); the Settings
 * tab gets the Sizes panel (sizes_panel()) and the remembered box shares.
 *
 * A stay whose fish nobody knows yet (needs_id — its name starts with
 * "??") is counted on the Board ("need identifying", linked to the Stays
 * tab filtered to them) and marked on the Stays tab, where "Identify…" /
 * "Correct fish…" (identify_stay()) names the real fish and its size: the
 * stay, its fish order line and the remembered box share follow in
 * one go (Identify). Changing the species or the size in the Stays tab's
 * Edit is the same correction.
 *
 * Every write path checks manage_woocommerce (settings: manage_options)
 * and a nonce. The CSV guards every cell that starts with = + - @ or a
 * tab with a leading apostrophe so a species name can never become a
 * spreadsheet formula.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin
 */
class Admin {

	/**
	 * Nonce action for the AJAX calls from the Board / Stays tabs.
	 *
	 * @var string
	 */
	const NONCE_AJAX = 'fishotel_cleanroom_admin';

	/**
	 * The most groups one press of the Fish groups tab's bulk "Set" may set
	 * (stays_ready()): more is refused whole, never cut short.
	 */
	const BULK_MAX = 500;

	/**
	 * The most groups the bulk "Set"'s message names in each list ("Not
	 * changed", "Look again"); the rest are counted ("… and 12 more").
	 */
	const BULK_LIST = 20;

	/**
	 * A stand-in store for the bulk "Set" request (tests only); null = the
	 * site's own Store.
	 *
	 * @var object|null
	 */
	public static $bulk_store = null;

	/**
	 * The short notes printed so far in this request (short_html()): each one's own id.
	 *
	 * @var int
	 */
	private static $short_seq = 0;

	/**
	 * Nonce actions for the two admin-post downloads.
	 *
	 * @var string
	 */
	const NONCE_CSV    = 'fishotel_cleanroom_csv';
	const NONCE_LABELS = 'fishotel_cleanroom_labels';

	const EVENTS_LIMIT = 200;

	/**
	 * The Coming Soon section's meta: a UNIX timestamp release moment on
	 * the (parent) product, and its dispatched flag. Defined here so the
	 * release button works even when that section's class is not loaded.
	 */
	const RELEASE_META       = '_fh_release_datetime';
	const RELEASE_DISPATCHED = '_fh_release_dispatched';

	/**
	 * Time of day (site zone) a release defaults to on the sale date.
	 *
	 * @var string
	 */
	const RELEASE_TIME = '09:00:00';

	/**
	 * The product meta box's sale dates: the nonce action (+ the product
	 * id), its field name, the posted array (fh_cr_sale[<stay id>][date |
	 * shown | batch]) and the per-user notice carried across the redirect.
	 */
	const NONCE_PRODUCT       = 'fishotel_cleanroom_product_sale_dates_';
	const NONCE_PRODUCT_FIELD = 'fh_cr_sale_nonce';
	const SALE_FIELD          = 'fh_cr_sale';
	const SALE_NOTICE         = 'fishotel_cleanroom_sale_notice_';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		add_action( 'admin_post_fishotel_cleanroom_csv', array( $this, 'download_csv' ) );
		add_action( 'admin_post_fishotel_cleanroom_labels', array( $this, 'print_labels' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_stay', array( $this, 'ajax_stay' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_qt_today', array( $this, 'ajax_qt_today' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_stays_ready', array( $this, 'ajax_stays_ready' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_release', array( $this, 'ajax_release' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_existing', array( $this, 'ajax_existing' ) );
		add_action( 'add_meta_boxes_product', array( $this, 'add_meta_box' ) );
		add_action( 'add_meta_boxes_product', array( self::class, 'stock_notes_box' ), 31, 1 ); // The "Stock changes" notes while the Invoices section (whose box shows them) is off.
		add_action( 'save_post_product', array( $this, 'save_meta_box' ), 20, 3 );
		add_action( 'admin_notices', array( $this, 'sale_date_notices' ) );
		add_filter( 'wp_refresh_nonces', array( self::class, 'refresh_nonces' ), 10, 2 );
	}

	/**
	 * The heartbeat field that asks for this page's nonces again.
	 */
	const REFRESH_KEY = 'fishotel_cleanroom_nonces';

	/**
	 * The heartbeat field an order page sends its order's id in (its
	 * Ready to ship card's nonce is per order).
	 */
	const REFRESH_ORDER_KEY = 'fishotel_cleanroom_nonces_order';

	/**
	 * The page's nonces again, the way wp-admin refreshes the post
	 * screen's: WordPress runs wp_refresh_nonces on a heartbeat once the
	 * page's heartbeat nonce is half its life old or expired (a page left
	 * open for hours, or a log-in again in WordPress's "Your session has
	 * expired" box) — which is when the nonces this page was printed with
	 * are old too. Until 0.46.35 the page kept them, so after such a
	 * log-in every Read it, Add lines, Save and Check in failed until the
	 * page was reloaded — and a reload empties what was typed on a new
	 * fish order. Only for someone who may use the Systems page, and only
	 * when the page asked (clean-room-admin.js, takeNonces()).
	 *
	 * @param array $response The heartbeat response.
	 * @param array $data     What the page sent.
	 * @return array
	 */
	public static function refresh_nonces( $response, $data ) {
		$response = is_array( $response ) ? $response : array();
		if ( ! is_array( $data ) || empty( $data[ self::REFRESH_KEY ] ) || ! current_user_can( Clean_Room::CAPABILITY ) ) {
			return $response;
		}
		$response[ self::REFRESH_KEY ] = array(
			'nonce'         => wp_create_nonce( self::NONCE_AJAX ),
			'settingsNonce' => wp_create_nonce( Settings::NONCE_ACTION ),
		);
		// An order page sends its order's id: the Ready to ship card's own nonce (one per order) comes too,
		// so its Save — and the day sent with Add lines or Check in — works on a page open for hours.
		$order_id = isset( $data[ self::REFRESH_ORDER_KEY ] ) && is_scalar( $data[ self::REFRESH_ORDER_KEY ] ) ? absint( $data[ self::REFRESH_ORDER_KEY ] ) : 0;
		if ( $order_id > 0 ) {
			$response[ self::REFRESH_KEY ]['saleNonce'] = wp_create_nonce( Admin_Workbook::NONCE_SALE_DATE . $order_id );
		}
		return $response;
	}

	/**
	 * URL of a tab.
	 *
	 * @param string $tab   board|todo|stays|arrivals|species|stats|events|settings.
	 * @param array  $extra Extra query args.
	 * @return string
	 */
	public static function page_url( $tab = 'board', array $extra = array() ) {
		$args = array( 'page' => Clean_Room::MENU_SLUG );
		if ( 'board' !== $tab ) {
			$args['tab'] = $tab;
		}

		return add_query_arg( array_merge( $args, $extra ), admin_url( 'admin.php' ) );
	}

	/**
	 * The nonced URL of the printable labels page.
	 *
	 * @return string
	 */
	public static function labels_url() {
		return wp_nonce_url( add_query_arg( 'action', 'fishotel_cleanroom_labels', admin_url( 'admin-post.php' ) ), self::NONCE_LABELS );
	}

	/**
	 * The nonced URL of the CSV download.
	 *
	 * @param bool $closed Include closed stays.
	 * @return string
	 */
	public static function csv_url( $closed = false ) {
		$args = array( 'action' => 'fishotel_cleanroom_csv' );
		if ( $closed ) {
			$args['closed'] = '1';
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::NONCE_CSV );
	}

	/* ============================================================== */
	/*  Page                                                           */
	/* ============================================================== */

	/**
	 * Render the section page.
	 */
	public function render_page() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'fishotel-misc-plugin' ) );
		}

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'board'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		if ( ! in_array( $tab, array( 'board', Admin_Temp::TAB, 'stays', 'arrivals', 'species', 'stats', 'events', 'settings' ), true ) ) {
			$tab = 'board';
		}

		$can_settings = current_user_can( Clean_Room::SETTINGS_CAPABILITY );
		$store        = new Store();
		$settings     = Settings::get();
		$today        = Clean_Room::today();
		$tables_ok    = Store::tables_exist();
		$labels_url   = self::labels_url();

		if ( in_array( $tab, Admin_Workbook::TABS, true ) ) {
			Admin_Workbook::render(
				$tab,
				array(
					'store'        => $store,
					'settings'     => $settings,
					'today'        => $today,
					'tables_ok'    => $tables_ok,
					'can_settings' => $can_settings,
					'labels_url'   => $labels_url,
				)
			);
			return;
		}

		// The day's list by water system, and the temporary tanks' history.
		$temp_ctx = array(
			'store'        => $store,
			'settings'     => $settings,
			'today'        => $today,
			'tables_ok'    => $tables_ok,
			'can_settings' => $can_settings,
		);
		if ( Admin_Temp::TAB === $tab ) {
			Admin_Temp::render_todo( $temp_ctx );
			return;
		}
		if ( 'board' === $tab && ( isset( $_GET['setup'] ) || isset( $_GET['temp_history'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view switch.
			Admin_Temp::render_history( $temp_ctx, isset( $_GET['setup'] ) ? absint( wp_unslash( $_GET['setup'] ) ) : 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		if ( 'settings' === $tab && $can_settings ) {
			$protocols     = Settings::protocols();
			$template_name = isset( $_GET['template'] ) ? Protocol::template_name( sanitize_text_field( wp_unslash( $_GET['template'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only picker.
			if ( '' === $template_name || ! isset( $protocols['templates'][ $template_name ] ) ) {
				$template_name = $protocols['default'];
			}
			$protocol  = $protocols['templates'][ $template_name ];
			$used_for  = Temp_Tanks::tags( $protocols )[ $template_name ] ?? array();
			$buildings = $store->buildings();
			$tanks     = $store->tanks();
			$groups    = Layout::group( $buildings, $tanks );
			$aliases   = $store->aliases();
			$box_rates = Settings::box_rates();
			$import    = Admin_Import::panel_data( $store );
			$flash     = Admin_Workbook::take_flash();
			$sizes     = self::sizes_panel( $store, $settings );
			$shares    = $store->box_shares();

			$import_layouts = Import_Layouts::all();

			include Clean_Room::path() . 'views/settings.php';
			return;
		}

		if ( 'stays' === $tab ) {
			$show_closed  = isset( $_GET['closed'] ) && '1' === (string) wp_unslash( $_GET['closed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$filters      = self::filters_from_request( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$stays        = self::stays_tab_rows( $store, $filters, $today, $settings );
			$building_name = $filters['building_id'] > 0 ? self::building_name( $store, $filters['building_id'] ) : ''; // The words of its tick.
			$closed_stays = $show_closed ? $store->closed_stays( $today, $settings ) : array();
			$csv_url      = self::csv_url( $show_closed );
			$xlsx_url     = Admin_Workbook::export_url( 'stays', 'xlsx', $show_closed ? array( 'closed' => '1' ) : array() );
			$flash        = Admin_Workbook::take_flash();
			$sizes        = Sizes::standard( $store, $settings )['sizes'];
			$fish_tanks   = $tables_ok ? self::existing_tanks( $store->tanks( false ) ) : array();
			$picks        = $tables_ok ? Front_Desk::picks( $store ) : array( 'suppliers' => array(), 'origins' => array() );
			$product_states = Admin_No_Product::stay_states( $store, array_merge( $stays, $closed_stays ) ); // One read: which stays have no product yet.
			// The groups of their lines, in one read: "Correct fish…" on a split group hides its Sci name box for another fish (0.46.38.1).
			$line_groups    = $tables_ok ? $store->line_groups( array_column( array_merge( $stays, $closed_stays ), 'order_line_id' ) ) : array();
			// Where the shop's stock and the tanks differ. Always worked out from EVERY open group of the products
			// listed — a filter (one tank, "Ready now", past due…) hides groups, and the shop's stock stands for
			// all of them: counted from the filtered list alone it would say "the shop has more than the tanks can
			// cover" when it does not.
			$every_stay     = array_filter( $filters ) ? self::stays_tab_rows( $store, self::filters_from_request( array() ), $today, $settings ) : $stays;
			$stock_notes    = Reserve::stock_notes_for( Reserve_Shop::stock_warnings( $store, $settings, $every_stay ), $stays );

			include Clean_Room::path() . 'views/stays.php';
			return;
		}

		if ( 'events' === $tab ) {
			$flash  = Admin_Workbook::take_flash(); // What an Undo just gave back to the shop ('' = nothing).
			$events = $store->latest_events( self::EVENTS_LIMIT );
			$log    = Log_Edit::history( $store, wp_unslash( $_GET ), $today, $settings ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page of the log, or which entry open; nothing is written.
			if ( '' !== $flash && 'log' === Admin_Workbook::flash_at() ) {
				$log['said'] = array(
					'text' => $flash,
					'ok'   => Admin_Workbook::flash_ok(),
				);
			}
			$undone = Replay::undone_ids( $events );
			$later  = Qt_Start::superseded_ids( $events ); // A QT start entry a later one replaced: no Undo.

			include Clean_Room::path() . 'views/events.php';
			return;
		}

		$filters   = self::filters_from_request( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$protocols = Settings::protocols();
		$room      = $store->room( $today, $settings, $protocols );
		$tanks     = $room['tanks'];
		$todo      = is_array( $room['todo'] ) ? $room['todo'] : array( 'left' => 0, 'total' => 0 );
		$groups    = Layout::group( $store->buildings(), $tanks );
		$totals    = self::totals( $tanks );
		$doses     = Dose::board_doses( $store->latest_doses() ); // "last dose" with the amount and its working.
		$sizes     = Sizes::standard( $store, $settings )['sizes'];
		$temp      = Admin_Temp::board( $store, $tanks, $protocols, $today );
		$origins   = self::origins( $store, $tanks ); // The quarantine tank each cleared group came out of.
		$no_product = Admin_No_Product::board_count( $store, $tanks ); // Fish with no product yet: the chip.
		$flash      = class_exists( Admin_Workbook::class, false ) ? Admin_Workbook::take_flash() : ''; // What "Reserve…" / "Release" just did.

		include Clean_Room::path() . 'views/board.php';
	}

	/**
	 * area / species / ready (for sale today) / needs_id (the fish still to
	 * identify) / no_sale (the groups without a sale date) / tank (one
	 * tank's groups, by its number — what a Board card links with) /
	 * building_id (?building=, one building's groups, by its id: what a
	 * building's past-due line links with, 0.46.45) /
	 * past_due ('all' for ?past_due=1: every group ACTION NEEDED; 'record'
	 * for ?past_due=record: those whose Finished QT day is to be recorded;
	 * one case: past_due_filter(); '' = no filter) from a request array.
	 *
	 * @param array $request $_GET-like.
	 * @return array{area: string, species: string, ready: bool, needs_id: bool, no_sale: bool, tank: int, building_id: int, past_due: string}
	 */
	public static function filters_from_request( $request ) {
		$request = is_array( $request ) ? $request : array();

		$area = isset( $request['area'] ) ? sanitize_key( wp_unslash( $request['area'] ) ) : '';
		if ( ! isset( Layout::AREAS[ $area ] ) ) {
			$area = '';
		}
		$species = isset( $request['s'] ) ? sanitize_text_field( wp_unslash( $request['s'] ) ) : '';

		return array(
			'area'     => $area,
			'species'  => substr( $species, 0, 120 ),
			'ready'    => isset( $request['ready'] ) && is_scalar( $request['ready'] ) && '1' === (string) wp_unslash( $request['ready'] ),
			'needs_id' => isset( $request['needs_id'] ) && is_scalar( $request['needs_id'] ) && '1' === (string) wp_unslash( $request['needs_id'] ),
			'no_sale'  => isset( $request['no_sale'] ) && is_scalar( $request['no_sale'] ) && '1' === (string) wp_unslash( $request['no_sale'] ),
			'tank'     => isset( $request['tank'] ) && is_scalar( $request['tank'] ) ? min( 99999, absint( wp_unslash( $request['tank'] ) ) ) : 0,
			'building_id' => isset( $request['building'] ) && is_scalar( $request['building'] ) ? min( 999999999, absint( wp_unslash( $request['building'] ) ) ) : 0,
			'past_due' => self::past_due_filter( $request['past_due'] ?? '' ),
		);
	}

	/**
	 * The past_due filter's value from a request: 'all', 'record',
	 * 'suggested', one case as a building's or a temporary tank's line
	 * links it (Past_Due::FILTERS_LINE, 0.46.45), or ''.
	 *
	 * @param mixed $raw ?past_due=.
	 * @return string
	 */
	public static function past_due_filter( $raw ) {
		$raw = is_scalar( $raw ) ? (string) wp_unslash( $raw ) : '';
		if ( '1' === $raw || Past_Due::FILTER_ALL === $raw ) {
			return Past_Due::FILTER_ALL;
		}
		return in_array( $raw, array_merge( array( Past_Due::FILTER_RECORD, Past_Due::FILTER_SUGGESTED ), Past_Due::FILTERS_LINE ), true ) ? $raw : '';
	}

	/**
	 * What the Fish groups tab's building tick calls the building:
	 * "Building 600", or its own name ('' for an id no building has).
	 *
	 * @param object $store       Store (or stand-in) with building().
	 * @param int    $building_id Building id.
	 * @return string
	 */
	public static function building_name( $store, $building_id ) {
		$building = $store->building( (int) $building_id );
		return is_array( $building ) ? Layout::building_label( $building ) : '';
	}

	/**
	 * The Stays tab's open groups: read with its filters, each given what
	 * is held from it (Reserve::with_counts() — orders, by hand and unpaid
	 * invoices, while reserving is on: Reserve_Shop::counts_with_holds()),
	 * then narrowed (narrow_stays()) — so "For sale now" leaves out a group
	 * with nothing left to sell.
	 *
	 * @param object $store    Store (or stand-in) with open_stays().
	 * @param array  $filters  filters_from_request().
	 * @param string $today    Site date.
	 * @param array  $settings Settings::get().
	 * @return array[]
	 */
	public static function stays_tab_rows( $store, array $filters, $today, array $settings ) {
		$stays  = (array) $store->open_stays( $filters, $today, $settings );
		$counts = Reserve_Shop::counts_with_holds( $store, $settings, array_column( $stays, 'id' ) ); // Held for open orders, by hand, and for unpaid invoices.
		$stays  = Past_Due::annotate_from_store( $store, Reserve::with_counts( $stays, $counts ), $today ); // ACTION NEEDED: worked out now, never stored.
		return self::narrow_stays( $stays, $filters );
	}

	/**
	 * The Stays tab's filters over stays already read (pure): one tank's
	 * groups and the groups without a sale date (what a Board card links
	 * with — the same test the Board counts them with), and "Ready now"
	 * — a group that can be sold now (Reserve::sellable(): its Ready to
	 * ship day has come AND it stands in a Clean Room tank) with a fish
	 * left to sell (a group sold out is RESERVED, never for sale; the
	 * stays must carry their reserved fish and where they stand,
	 * stays_tab_rows()).
	 *
	 * "Past due": the groups ACTION NEEDED (Past_Due, worked out by
	 * stays_tab_rows()), or only those of one kind (Past_Due::passes()).
	 *
	 * @param array[] $stays   Hydrated stays (reserved: Reserve::with_counts(); past_due: Past_Due::annotate()).
	 * @param array   $filters tank (number), building_id, no_sale, ready, past_due.
	 * @return array[]
	 */
	public static function narrow_stays( array $stays, array $filters ) {
		$tank     = (int) ( $filters['tank'] ?? 0 );
		$no_sale  = ! empty( $filters['no_sale'] );
		$ready    = ! empty( $filters['ready'] );
		$past_due = (string) ( $filters['past_due'] ?? '' );
		$building = (int) ( $filters['building_id'] ?? 0 );
		if ( $tank <= 0 && $building <= 0 && ! $no_sale && ! $ready && '' === $past_due ) {
			return $stays;
		}
		$out = array();
		foreach ( $stays as $stay ) {
			if ( $tank > 0 && (int) ( $stay['tank_number'] ?? 0 ) !== $tank ) {
				continue;
			}
			if ( $building > 0 && (int) ( $stay['building_id'] ?? 0 ) !== $building ) {
				continue;
			}
			if ( $no_sale && ! empty( $stay['sale_ready_date'] ) ) {
				continue;
			}
			if ( $ready && ( ! Reserve::sellable( $stay ) || Reserve::state( $stay )['free'] <= 0 ) ) {
				// "Ready now": the one rule (its Ready to ship day has come AND it stands in a Clean Room tank) with a
				// fish left to sell — a group sold out (orders, by hand, unpaid invoices) is not; nor one still in the Spa.
				continue;
			}
			if ( ! Past_Due::passes( $stay, $past_due ) ) {
				continue;
			}
			$out[] = $stay;
		}
		return $out;
	}

	/**
	 * A tank's copper reading as a Board card prints it: "Cu 2.4" ('' without one).
	 *
	 * @param array|null $copper The tank's 'copper' (value, logged_at), or null.
	 * @return string
	 */
	public static function copper_word( $copper ) {
		if ( ! is_array( $copper ) || null === ( $copper['value'] ?? null ) ) {
			return '';
		}
		return 'Cu ' . rtrim( rtrim( number_format( (float) $copper['value'], 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * "last dose: Metronidazole 500 mg … 12-10-26 9:00" as a Board system or
	 * temporary tank prints it ('' with no dose).
	 *
	 * @param array $doses Dose::board_doses() of one building or setup.
	 * @return string
	 */
	public static function dose_line( array $doses ) {
		$parts = array();
		foreach ( $doses as $dose ) {
			if ( is_array( $dose ) ) {
				$parts[] = (string) ( $dose['label'] ?? '' ) . ' ' . self::site_time( (string) ( $dose['logged_at'] ?? '' ) );
			}
		}
		return $parts ? __( 'last dose:', 'fishotel-misc-plugin' ) . ' ' . implode( ' · ', $parts ) : '';
	}

	/**
	 * What is still due on a tank today, as a Board card names it: the open
	 * items' labels, each once ("Feed · Copper test"; '' when nothing is).
	 *
	 * @param array $todo The tank's to-do items (label, done).
	 * @return string
	 */
	public static function due_text( array $todo ) {
		$labels = array();
		foreach ( $todo as $item ) {
			if ( is_array( $item ) && empty( $item['done'] ) ) {
				$labels[] = (string) ( $item['label'] ?? '' );
			}
		}
		return implode( ' · ', array_values( array_unique( $labels ) ) );
	}

	/**
	 * "No Ready to ship day set yet: 2" under a Board card ('' for none).
	 *
	 * @param int $count Groups in the tank without a Ready to ship day.
	 * @return string
	 */
	public static function no_sale_text( $count ) {
		/* translators: %d: groups in this tank without a sale date */
		return (int) $count > 0 ? sprintf( __( 'No Ready to ship day set yet: %d', 'fishotel-misc-plugin' ), (int) $count ) : '';
	}

	/**
	 * The Stays tab filtered to one tank's groups — all of them, or those
	 * without a sale date —, and to one group's row when $stay_id is given.
	 *
	 * @param int  $tank_number Tank number.
	 * @param bool $no_sale     Only the groups without a sale date.
	 * @param int  $stay_id     A stay whose row the link lands on (0 = none).
	 * @return string
	 */
	public static function tank_stays_url( $tank_number, $no_sale = false, $stay_id = 0 ) {
		$args = array( 'tank' => (int) $tank_number );
		if ( $no_sale ) {
			$args['no_sale'] = '1';
		}
		return self::page_url( 'stays', $args ) . ( (int) $stay_id > 0 ? '#fh-cr-stay-' . (int) $stay_id : '' );
	}

	/**
	 * The quarantine tank each cleared group on the Board came out of:
	 * stay id → tank number (Board_Lines::origins() over their moves — one
	 * read for the whole room). Empty when the store cannot say.
	 *
	 * @param object  $store Store (or the tests' stand-in).
	 * @param array[] $tanks Tanks with occupants.
	 * @return array<int, int>
	 */
	public static function origins( $store, array $tanks ) {
		if ( ! is_object( $store ) || ! method_exists( $store, 'move_events' ) ) {
			return array();
		}
		$ids = array();
		foreach ( $tanks as $tank ) {
			foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
				if ( 'cleared' === (string) ( $stay['status'] ?? '' ) ) {
					$ids[] = (int) $stay['id'];
				}
			}
		}
		return $ids ? Board_Lines::origins( (array) $store->move_events( $ids ), (array) $store->tank_areas() ) : array();
	}

	/**
	 * The Board's counts row: which counts it shows, in its order and with
	 * its words — the ONE list the Board tab (views/board.php) and the Shop
	 * App's Board screen (App_Board) both draw. Reserved, on invoice, past
	 * due, without a Ready to ship day, needs identifying and "no product
	 * yet" only when they count something; past due takes the place of the
	 * old "still in the Spa" warning.
	 *
	 * @param array $totals     self::totals().
	 * @param array $todo       The day's list (left, total).
	 * @param int   $no_product Admin_No_Product::board_count().
	 * @return array[] key, n (null = the words carry the number), label, tone ('' or the chip's colour).
	 */
	public static function summary_counts( array $totals, array $todo, $no_product ) {
		$out   = array();
		$out[] = array(
			'key'   => 'todo',
			'n'     => null,
			'label' => ucfirst( (string) preg_replace( '/^[^:]+:\s*/', '', Todo::headline( $todo ) ) ),
			'tone'  => (int) ( $todo['left'] ?? 0 ) > 0 ? 'warn' : 'ready',
		);
		$add = static function ( $key, $n, $label, $tone = '' ) use ( &$out ) {
			$out[] = array(
				'key'   => $key,
				'n'     => (int) $n,
				'label' => (string) $label,
				'tone'  => $tone,
			);
		};
		$missed = (int) ( $todo['missed']['count'] ?? 0 );
		if ( $missed > 0 ) { // What was missed in quarantine (0.46.39): red, right after the To do chip; none on a day with nothing.
			$add( 'missed', $missed, _n( 'missed', 'missed', $missed, 'fishotel-misc-plugin' ), 'missed' );
		}
		$add( 'in_qt', $totals['in_qt'], _n( 'group in QT', 'groups in QT', (int) $totals['in_qt'], 'fishotel-misc-plugin' ) );
		$add( 'cleared', $totals['cleared'], _n( 'group finished QT', 'groups finished QT', (int) $totals['cleared'], 'fishotel-misc-plugin' ) );
		$add( 'ready', $totals['ready'], _n( 'group ready', 'groups ready', (int) $totals['ready'], 'fishotel-misc-plugin' ), 'ready' );
		if ( ! empty( $totals['reserved'] ) ) { // Groups sold out (orders, by hand): never counted as cleared or for sale.
			$add( 'reserved', $totals['reserved'], _n( 'group reserved', 'groups reserved', (int) $totals['reserved'], 'fishotel-misc-plugin' ), 'reserved' );
		}
		if ( ! empty( $totals['on_invoice'] ) ) { // Every fish waits on an invoice not paid yet: never counted as cleared or for sale.
			$add( 'on_invoice', $totals['on_invoice'], _n( 'group on invoice (unpaid)', 'groups on invoice (unpaid)', (int) $totals['on_invoice'], 'fishotel-misc-plugin' ), 'invoiced' );
		}
		if ( ! empty( $totals['past_due'] ) ) { // ACTION NEEDED (Past_Due): a planned day has passed.
			$add( 'past_due', $totals['past_due'], __( 'past due', 'fishotel-misc-plugin' ), 'pastdue' );
		} elseif ( (int) $totals['ready_in_spa'] > 0 ) { // Groups read without the past-due rule: the old warning.
			$add( 'ready_in_spa', $totals['ready_in_spa'], __( 'past their Ready to ship day, still in the Spa', 'fishotel-misc-plugin' ), 'warn' );
		}
		if ( (int) $totals['no_sale_date'] > 0 ) {
			$add( 'no_sale_date', $totals['no_sale_date'], __( 'without a Ready to ship day', 'fishotel-misc-plugin' ), 'muted' );
		}
		if ( (int) $totals['needs_id'] > 0 ) {
			$add( 'needs_id', $totals['needs_id'], _n( 'needs identifying', 'need identifying', (int) $totals['needs_id'], 'fishotel-misc-plugin' ), 'warn' );
		}
		if ( (int) $no_product > 0 ) {
			$add( 'no_product', $no_product, _n( 'fish with no product yet', 'fish with no product yet', (int) $no_product, 'fishotel-misc-plugin' ), 'warn' );
		}
		$add( 'live', $totals['live'], __( 'fish alive', 'fishotel-misc-plugin' ) );
		/* translators: %d: tanks in use */
		$add( 'empty', $totals['empty'], sprintf( __( '/ %d tanks empty', 'fishotel-misc-plugin' ), (int) $totals['tanks'] ) );
		return $out;
	}

	/**
	 * A system's line under its name on the Board: its water, its plan,
	 * then "coming soon" / "offline", or how many groups are in QT and (when
	 * any) ready — the ONE rule the Board tab and the Shop App's Board use.
	 *
	 * @param array   $building  The building row.
	 * @param array[] $tanks     Its tanks, with their occupants.
	 * @param array   $protocols Settings::protocols().
	 * @return string[] The parts, in order (shown joined with " · ").
	 */
	public static function system_meta( array $building, array $tanks, $protocols ) {
		$counts  = self::totals( $tanks ); // The summary's rule: a group for sale counts as for sale, not in QT.
		$gallons = Layout::system_gallons( $building, $tanks );
		$meta    = array(
			$gallons > 0 ? Layout::system_label( $gallons ) : __( 'shared water (sump + skimmer)', 'fishotel-misc-plugin' ),
			Protocol::template_for( $building, $protocols ),
		);
		$status = (string) ( $building['status'] ?? 'active' );
		if ( 'coming_soon' === $status ) {
			$meta[] = __( 'coming soon', 'fishotel-misc-plugin' );
		} elseif ( 'offline' === $status ) {
			$meta[] = __( 'offline', 'fishotel-misc-plugin' );
		} else {
			/* translators: %d: groups in quarantine */
			$meta[] = sprintf( _n( '%d group in QT', '%d groups in QT', (int) $counts['in_qt'], 'fishotel-misc-plugin' ), (int) $counts['in_qt'] );
			if ( (int) $counts['ready'] > 0 ) {
				/* translators: %d: groups for sale */
				$meta[] = sprintf( _n( '%d group ready', '%d groups ready', (int) $counts['ready'], 'fishotel-misc-plugin' ), (int) $counts['ready'] );
			}
			// Groups waiting for their QT start (0.46.36; still counted IN QT above): "6 waiting (QT starts 12-14-26)".
			$waiting = Todo::waiting_note( $tanks, Clean_Room::today() );
			if ( null !== $waiting && $waiting['stay_ids'] ) {
				/* translators: 1: groups, 2: date */
				$meta[] = sprintf( __( '%1$d waiting (QT starts %2$s)', 'fishotel-misc-plugin' ), count( $waiting['stay_ids'] ), Dates::us( $waiting['days'][0] ) );
			}
		}
		return array_values( array_filter( array_map( 'strval', $meta ), 'strlen' ) );
	}

	/**
	 * Counts across the room (pure): groups in QT / cleared / for sale
	 * (a group for sale counts as ready, wherever it is) / reserved (every
	 * fish alive reserved, out of quarantine: Reserve::state() — never
	 * counted as cleared or for sale; a group partly reserved stays where
	 * it is, it still has fish to sell) / on invoice (every fish alive held
	 * for invoices not paid yet, the same way), fish alive,
	 * tanks; and the warnings — groups for sale while still in the Spa,
	 * groups without a sale date, and groups whose fish still has to be
	 * identified. A temporary slot counts as a tank only while something
	 * is set up in it.
	 *
	 * @param array[] $tanks Tanks with occupants.
	 * past_due: the groups ACTION NEEDED (Past_Due, as the room worked them
	 * out; 0 for groups read without it).
	 *
	 * @return array{in_qt: int, cleared: int, ready: int, reserved: int, on_invoice: int, live: int, tanks: int, empty: int, ready_in_spa: int, no_sale_date: int, needs_id: int, past_due: int}
	 */
	public static function totals( array $tanks ) {
		$out = array(
			'in_qt'        => 0,
			'cleared'      => 0,
			'ready'        => 0,
			'reserved'     => 0,
			'on_invoice'   => 0,
			'live'         => 0,
			'tanks'        => 0,
			'empty'        => 0,
			'ready_in_spa' => 0,
			'no_sale_date' => 0,
			'needs_id'     => 0,
			'past_due'     => 0,
		);
		foreach ( $tanks as $tank ) {
			if ( 'offline' === (string) ( $tank['status'] ?? '' ) ) {
				// Not a tank in use — but fish past due in it are counted, as the lists the counter opens count them.
				foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
					$out['past_due'] += Past_Due::is( (array) $stay ) ? 1 : 0;
				}
				continue;
			}
			if ( Temp_Tanks::is_free( $tank ) ) {
				continue; // A slot with nothing set up is a place, not a tank.
			}
			$out['tanks']++;
			$occupants = (array) ( $tank['occupants'] ?? array() );
			if ( ! $occupants ) {
				$out['empty']++;
			}
			foreach ( $occupants as $stay ) {
				$out['live'] += (int) ( $stay['qty_live'] ?? 0 );
				$key          = Reserve::state( $stay )['shown']; // The badge each card shows: a group sold out is never "finished QT" or "ready"; never IN QT in a Clean Room tank.
				if ( 'reserved' === $key ) {
					$out['reserved']++;
				} elseif ( 'invoiced' === $key ) {
					$out['on_invoice']++;
				} elseif ( 'ready' === $key ) {
					$out['ready']++;
				} elseif ( 'cleared' === $key ) {
					$out['cleared']++;
				} else {
					$out['in_qt']++;
				}
				if ( Reserve::late_in_spa( $stay ) ) {
					$out['ready_in_spa']++;
				}
				if ( empty( $stay['sale_ready_date'] ) ) {
					$out['no_sale_date']++;
				}
				if ( ! empty( $stay['needs_id'] ) ) {
					$out['needs_id']++;
				}
				if ( Past_Due::is( (array) $stay ) ) {
					$out['past_due']++;
				}
			}
		}
		return $out;
	}

	/**
	 * What Settings → Sizes shows: the standard list and where it comes
	 * from, the plain list as the textarea holds it, the read-only "Sizes
	 * in use on products" report, and the links to Products → Attributes.
	 * Reads only; no product and no term is changed.
	 *
	 * @param object $store    Store (or the tests' stand-in).
	 * @param array  $settings Settings.
	 * @return array{standard: array, report: array[], list_text: string, attributes_url: string, terms_url: string}
	 */
	public static function sizes_panel( $store, array $settings ) {
		$standard = Sizes::standard( $store, $settings );
		$values   = is_object( $store ) && method_exists( $store, 'variation_size_values' ) ? (array) $store->variation_size_values() : array();

		return array(
			'standard'       => $standard,
			'report'         => Sizes::report( $values, $standard ),
			'list_text'      => implode( "\n", Sizes::labels( $settings['size_list'] ?? array() ) ),
			'attributes_url' => admin_url( 'edit.php?post_type=product&page=product_attributes' ),
			'terms_url'      => '' !== $standard['attribute'] ? admin_url( 'edit-tags.php?taxonomy=' . rawurlencode( $standard['attribute'] ) . '&post_type=product' ) : '',
		);
	}

	/**
	 * Whether a stay matches the species filter (pure).
	 *
	 * @param array  $stay    Stay.
	 * @param string $species Filter.
	 * @return bool
	 */
	public static function matches_species( array $stay, $species ) {
		$species = trim( (string) $species );
		return '' === $species || false !== stripos( (string) ( $stay['species'] ?? '' ), $species );
	}

	/* ============================================================== */
	/*  Product meta box                                               */
	/* ============================================================== */

	/**
	 * Register the meta box on the classic product edit screen.
	 */
	public function add_meta_box() {
		add_meta_box(
			'fishotel_cleanroom',
			__( 'Systems', 'fishotel-misc-plugin' ),
			array( $this, 'render_meta_box' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * The meta box: this product's stays with day counts, the facts line,
	 * a sale-date row per open stay (saved with the product's Update
	 * button) and a link to the board.
	 *
	 * @param \WP_Post $post The product.
	 */
	public function render_meta_box( $post ) {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			echo '<p>' . esc_html__( 'No access.', 'fishotel-misc-plugin' ) . '</p>';
			return;
		}

		$product_id = (int) ( is_object( $post ) && isset( $post->ID ) ? $post->ID : 0 );
		$settings   = Settings::get();
		$today      = Clean_Room::today();
		$store      = new Store();

		try {
			$stays = self::product_stays( $store, $product_id, $today, $settings );
			$facts = $store->product_facts( $product_id, $today, $settings );
		} catch ( \Throwable $e ) {
			echo '<p>' . esc_html( $e->getMessage() ) . '</p>';
			return;
		}

		$board_url    = self::page_url( 'stays' );
		$stock_notes  = Reserve_Shop::stock_warnings( $store, $settings, $stays ); // "The shop has 2 more for sale than the tanks can cover (…)" — a warning only, after reserved and invoiced fish.
		$release_ts   = (int) get_post_meta( $product_id, self::RELEASE_META, true );
		$release_url  = '';
		$nonce_action = self::NONCE_PRODUCT . $product_id;
		$fish_page    = self::fish_page_line( $store, $product_id, $settings, $release_ts );

		include Clean_Room::path() . 'views/meta-box.php';
	}

	/**
	 * The product screen's box: every stay of the product (open first),
	 * each given what is held from it while reserving is on
	 * (Reserve::with_counts()), so its badge reads the one rule
	 * (Reserve::state()) — RESERVED when every fish alive is reserved —
	 * as the Board, the Stays tab and the phone do. Should the counts fail
	 * to be read, the stays are shown as they are (nothing held).
	 *
	 * @param object $store      Store (or stand-in) with stays_for_product().
	 * @param int    $product_id Product id.
	 * @param string $today      Site date.
	 * @param array  $settings   Settings::get().
	 * @return array[]
	 */
	public static function product_stays( $store, $product_id, $today, array $settings ) {
		$stays = (array) $store->stays_for_product( (int) $product_id, $today, $settings );
		try {
			$counts = Reserve_Shop::counts_with_holds( $store, $settings, array_column( $stays, 'id' ) ); // Orders, by hand, unpaid invoices.
		} catch ( \Throwable $e ) {
			$counts = array();
		}
		return Past_Due::annotate_from_store( $store, Reserve::with_counts( $stays, (array) $counts ), $today ); // ACTION NEEDED beside a group: worked out now.
	}

	/**
	 * The box's own count of the product's open groups (pure): fish for
	 * sale — alive in a group whose Ready to ship day has come AND that
	 * stands in a Clean Room tank (Reserve::sellable()), not reserved and
	 * not on an unpaid invoice —, fish reserved (orders and by hand, each
	 * group capped at its fish alive; Reserve::state()) and fish held for
	 * invoices not paid yet. With nothing held, for_sale is the facts'
	 * ready_total.
	 *
	 * The groups are counted by the badge each shows (Reserve::state()
	 * 'shown'), as the Board's counters count them: a group in a Clean
	 * Room tank is never "in QT", and a READY group is not "finished QT".
	 *
	 * @param array[] $stays product_stays().
	 * @return array{for_sale: int, reserved: int, on_invoice: int, groups: array<string, int>}
	 */
	public static function product_box_counts( array $stays ) {
		$out = array(
			'for_sale'   => 0,
			'reserved'   => 0,
			'on_invoice' => 0,
			'groups'     => array(
				'in_qt'    => 0,
				'cleared'  => 0,
				'ready'    => 0,
				'reserved' => 0,
				'invoiced' => 0,
			),
		);
		foreach ( $stays as $stay ) {
			if ( 'closed' === (string) ( $stay['status'] ?? '' ) || (int) ( $stay['qty_live'] ?? 0 ) <= 0 ) {
				continue;
			}
			$state = Reserve::state( $stay );
			$shown = isset( $out['groups'][ $state['shown'] ] ) ? $state['shown'] : 'in_qt';
			$out['groups'][ $shown ]++;
			$out['reserved']   += $state['reserved'];
			$out['on_invoice'] += $state['invoiced'];
			if ( Reserve::sellable( $stay ) ) {
				$out['for_sale'] += $state['free']; // The one rule: day come AND in a Clean Room tank.
			}
		}
		return $out;
	}

	/**
	 * The sentence under the counts of the product's Systems box (pure):
	 * where a fish that is ready stands, or why none is — by the ONE rule
	 * (Reserve::sellable(): the Ready to ship day has come AND the group
	 * stands in a Clean Room tank), never by the earliest day alone. So it
	 * never names a Spa tank as "Ready now", and never says "every fish is
	 * on an invoice" while the rest simply stand in the Spa.
	 *
	 * @param array[] $stays The product's groups with what is held from them (Admin::product_stays()).
	 * @return string '' when no fish of it is alive.
	 */
	public static function product_box_sentence( array $stays ) {
		$open = array();
		foreach ( $stays as $stay ) {
			if ( is_array( $stay ) && 'closed' !== (string) ( $stay['status'] ?? '' ) && (int) ( $stay['qty_live'] ?? 0 ) > 0 ) {
				$open[] = $stay;
			}
		}
		if ( ! $open ) {
			return '';
		}
		usort( $open, array( Store::class, 'ships_first' ) ); // Day come first, then the earliest day, then the earliest Received day.

		$ready_free  = null;  // The first group that is ready and has a fish nobody holds.
		$ready_any   = false; // Some group is ready (all of its fish may be held).
		$on_invoice  = 0;     // Ready fish held for an unpaid invoice.
		$spa_free    = 0;     // Fish nobody holds that still stand in the Spa.
		$day_spa     = false; // A Ready to ship day has come for fish still in the Spa.
		$day_unknown = false; // … or for fish in a tank whose room is not known.
		foreach ( $open as $stay ) {
			$state = Reserve::state( $stay );
			$where = Reserve::where( $stay );
			if ( Reserve::sellable( $stay ) ) {
				$ready_any   = true;
				$on_invoice += (int) $state['invoiced'];
				if ( null === $ready_free && $state['free'] > 0 ) {
					$ready_free = $stay;
				}
				continue;
			}
			if ( 'spa' === $where ) {
				$spa_free += (int) $state['free'];
			}
			if ( ! empty( $stay['sale_ready'] ) ) {
				$day_spa     = $day_spa || 'spa' === $where;
				$day_unknown = $day_unknown || 'spa' !== $where;
			}
		}
		$more = $spa_free > 0
			/* translators: %d: fish */
			? ' ' . sprintf( _n( '%d more is still in the Spa: not for sale until it stands in a Clean Room tank.', '%d more are still in the Spa: not for sale until they stand in a Clean Room tank.', $spa_free, 'fishotel-misc-plugin' ), $spa_free )
			: '';

		if ( null !== $ready_free ) {
			/* translators: %s: tank path */
			return sprintf( __( 'Ready now (%s).', 'fishotel-misc-plugin' ), (string) ( $ready_free['tank_path'] ?? '' ) ) . $more;
		}
		if ( $ready_any ) {
			return ( $on_invoice > 0
				? __( 'None left to sell now: every fish that is ready is reserved for an order or held for an invoice that is not paid yet.', 'fishotel-misc-plugin' )
				: __( 'Every fish that is ready is reserved: they stay in their tank until their order ships.', 'fishotel-misc-plugin' ) ) . $more;
		}
		if ( $day_spa ) {
			// Its Ready to ship day has come, but none stands in a Clean Room tank: not ready (the one rule).
			return __( 'None ready yet: the Ready to ship day has come, but these fish are still in the Spa. They are ready once they stand in a Clean Room tank.', 'fishotel-misc-plugin' );
		}
		if ( $day_unknown ) {
			return __( 'None ready yet: the Ready to ship day has come, but Systems does not know which room their tank is in (a temporary tank with nothing set up in it). They are ready once they stand in a Clean Room tank.', 'fishotel-misc-plugin' );
		}
		$next = $open[0];
		if ( Replay::is_date( $next['sale_ready_date'] ?? null ) ) {
			/* translators: 1: date, 2: tank path */
			return sprintf( __( 'Next ready %1$s (%2$s).', 'fishotel-misc-plugin' ), Dates::us( (string) $next['sale_ready_date'] ), (string) ( $next['tank_path'] ?? '' ) );
		}
		return __( 'No Ready to ship day set yet, so none of these fish are for sale. Set it on their fish order (Systems → Fish orders → "Ready to ship"), or give one group its own day below.', 'fishotel-misc-plugin' );
	}

	/**
	 * The yellow box above the Fish groups list (escaped HTML, '' without
	 * notes): where the shop's stock and the tanks differ — a warning only,
	 * the shop's stock is never written. Every "could be sold twice" line
	 * (never cut), as a short list under a heading that counts them, in a
	 * box that scrolls once it is long — thirty such lines never push the
	 * groups off the screen. Then the "tanks have more" lines while there
	 * is room, and how many more there are, in words (Reserve::stock_lines()).
	 *
	 * @param array[] $stock_notes Reserve::stock_warnings().
	 * @param int     $limit       How many lines the screen has room for.
	 * @return string
	 */
	public static function stock_box_html( array $stock_notes, $limit = 12 ) {
		$lines = Reserve::stock_lines( $stock_notes, $limit );
		if ( ! $lines['shown'] && '' === $lines['more_text'] ) {
			return '';
		}
		$item = static function ( array $row ) {
			$url = function_exists( 'get_edit_post_link' ) ? (string) get_edit_post_link( (int) ( $row['product_id'] ?? 0 ) ) : '';
			return '<li><a href="' . esc_url( '' !== $url ? $url : '#' ) . '">' . esc_html( (string) ( $row['label'] ?? '' ) ) . '</a>: ' . esc_html( (string) ( $row['text'] ?? '' ) ) . '</li>';
		};
		$over  = array();
		$under = array();
		foreach ( $lines['shown'] as $row ) {
			if ( 'over' === (string) ( $row['kind'] ?? '' ) ) {
				$over[] = $item( $row );
			} else {
				$under[] = $item( $row );
			}
		}
		// The box's own look travels with it (this page's stylesheet may be cached from before).
		$list = '<ul class="fh-cr-stock-list" style="margin:4px 0 8px 18px;list-style:disc">';
		$html = '<div class="fishotel-misc-notice fishotel-misc-notice--warning fh-cr-stock-box" style="max-height:260px;overflow:auto;box-sizing:border-box">';
		if ( $over ) {
			/* translators: %d: fish kinds (products or sizes) */
			$html .= '<p class="fh-cr-stock-head"><strong>' . esc_html( sprintf( _n( '%d fish could be sold twice: the shop has more of it for sale than stand free in the tanks.', '%d fish could be sold twice: the shop has more of them for sale than stand free in the tanks.', count( $over ), 'fishotel-misc-plugin' ), count( $over ) ) ) . '</strong></p>';
			$html .= $list . implode( '', $over ) . '</ul>';
		}
		if ( $under ) {
			if ( $over ) {
				$html .= '<p class="fh-cr-stock-head">' . esc_html__( 'The tanks have more than the shop has for sale:', 'fishotel-misc-plugin' ) . '</p>';
			}
			$html .= $list . implode( '', $under ) . '</ul>';
		}
		if ( '' !== $lines['more_text'] ) {
			$html .= '<p class="fh-cr-stock-more">' . esc_html( $lines['more_text'] ) . '</p>';
		}
		return $html . '</div>';
	}

	/**
	 * The groups the CSV export writes: the open ones (and the closed too
	 * when asked), each placed — a temporary tank read as what it is set up
	 * as (Past_Due::placed_from_store()), so the export's Status reads what
	 * the Board's badge reads.
	 *
	 * @param object $store    Store or stand-in.
	 * @param bool   $closed   Closed groups too.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @return array[]
	 */
	public static function csv_stays( $store, $closed, $today, array $settings ) {
		$stays = (array) $store->open_stays( array(), $today, $settings );
		if ( $closed ) {
			$stays = array_merge( $stays, (array) $store->closed_stays( $today, $settings, 2000 ) );
		}
		return Past_Due::placed_from_store( $store, $stays );
	}

	/**
	 * The one line of the box that says what the fish page shows and why
	 * (Public_Facts::admin_line()), worked out live here. Admin only: it
	 * is never stored and never reaches a shop page. '' when it cannot be
	 * worked out.
	 *
	 * @param object $store      Store.
	 * @param int    $product_id Product id.
	 * @param array  $settings   Settings::get().
	 * @param int    $release_ts The Coming Soon moment (0 = none).
	 * @return string
	 */
	public static function fish_page_line( $store, $product_id, array $settings, $release_ts ) {
		try {
			$now   = time();
			$built = Public_Store::work( $store, (int) $product_id, $settings, Clean_Room::today(), $now );
			return Public_Facts::admin_line(
				$built,
				array_merge(
					array(
						'on'          => Public_Store::enabled( $settings ),
						'tz'          => Clean_Room::timezone(),
						'now'         => $now,
						'days'        => Public_Facts::days(),
						'past_moment' => (int) $release_ts > 0 && (int) $release_ts <= $now ? (int) $release_ts : 0,
					),
					self::shop_state( (int) $product_id )
				)
			);
		} catch ( \Throwable $e ) {
			return '';
		}
	}

	/**
	 * What the shop itself says of a fish, as the theme reads it before
	 * the records: sold out or not for sale (the page shows the usual box),
	 * backorders on for the fish or a size in stock (dates turn into the
	 * usual box).
	 *
	 * @param int $product_id Product id.
	 * @return array{sold_out: bool, backorders: bool}
	 */
	public static function shop_state( $product_id ) {
		$out = array(
			'sold_out'   => false,
			'backorders' => false,
		);
		if ( ! function_exists( 'wc_get_product' ) ) {
			return $out;
		}
		$product = wc_get_product( (int) $product_id );
		if ( ! is_object( $product ) ) {
			return $out;
		}
		$in_stock = array();
		if ( method_exists( $product, 'is_type' ) && $product->is_type( 'variable' ) ) {
			foreach ( (array) $product->get_children() as $child ) {
				$variation = wc_get_product( (int) $child );
				if ( is_object( $variation ) && $variation->is_in_stock() ) {
					$in_stock[] = $variation;
				}
			}
			$out['sold_out'] = ! $product->is_purchasable() || ! $in_stock;
		} else {
			$out['sold_out'] = ! $product->is_purchasable() || ! $product->is_in_stock();
		}
		$backorders = $product->backorders_allowed();
		foreach ( $in_stock as $variation ) {
			$backorders = $backorders || $variation->backorders_allowed();
		}
		$out['backorders'] = (bool) $backorders;
		return $out;
	}

	/**
	 * save_post_product: the sale dates typed in the meta box, saved with
	 * the product. Only the classic edit form carries the box's nonce
	 * field, so an autosave, a quick or bulk edit and a REST save do
	 * nothing here; the nonce (per product), edit_post on the product AND
	 * the section's capability are checked; it runs once per request (the
	 * product save can fire this hook twice). Anything that goes wrong is
	 * caught and logged — the product save itself is never stopped.
	 *
	 * @param int           $post_id Product id.
	 * @param \WP_Post|null $post    The product (unused).
	 * @param bool          $update  Whether an existing post was updated (unused).
	 * @param object|null   $store   A store to use instead of the real one (the tests' stand-in).
	 * @return array|false save_product_sale_dates() — false when nothing was looked at.
	 */
	public function save_meta_box( $post_id, $post = null, $update = false, $store = null ) {
		static $done = array();
		unset( $post, $update );

		$post_id = (int) $post_id;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce is verified below; its absence means "not our form".
		if ( $post_id <= 0 || empty( $_POST[ self::NONCE_PRODUCT_FIELD ] ) || isset( $done[ $post_id ] ) ) {
			return false;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		if ( ( function_exists( 'wp_is_post_revision' ) && wp_is_post_revision( $post_id ) ) || ( function_exists( 'wp_is_post_autosave' ) && wp_is_post_autosave( $post_id ) ) ) {
			return false;
		}
		$nonce = is_scalar( $_POST[ self::NONCE_PRODUCT_FIELD ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::NONCE_PRODUCT_FIELD ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_PRODUCT . $post_id ) ) {
			return false;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || ! current_user_can( Clean_Room::CAPABILITY ) ) {
			return false;
		}
		$done[ $post_id ] = true;

		$raw = isset( $_POST[ self::SALE_FIELD ] ) && is_array( $_POST[ self::SALE_FIELD ] ) ? wp_unslash( $_POST[ self::SALE_FIELD ] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- verified above; every value is checked in save_product_sale_dates().

		$today = Clean_Room::today();
		try {
			$result = self::save_product_sale_dates( $store ? $store : new Store(), $post_id, (array) $raw, $today, Settings::get(), (int) get_current_user_id() );
		} catch ( \Throwable $e ) {
			do_action(
				'fishotel_log',
				'error',
				'clean-room',
				sprintf( 'The Ready to ship days of product #%1$d could not be saved: %2$s', $post_id, $e->getMessage() ),
				array( 'product_id' => $post_id )
			);
			self::queue_sale_notice( array( __( 'The Systems Ready to ship days could not be saved (see FisHotel Health). The product itself was saved.', 'fishotel-misc-plugin' ) ), 'error' );
			return false;
		}

		$lines = array();
		if ( $result['events'] > 0 ) {
			/* translators: %d: groups */
			$lines[] = sprintf( _n( 'Systems: the Ready to ship day of %d group was saved.', 'Systems: the Ready to ship days of %d groups were saved.', $result['events'], 'fishotel-misc-plugin' ), $result['events'] );
		}
		foreach ( $result['invalid'] as $label ) {
			/* translators: 1: the group (species, tank) and what was typed, 2: latest date */
			$lines[] = sprintf( __( 'Systems: %1$s cannot be a Ready to ship day (the latest is %2$s), so it was not saved and that group keeps the day it had. Pick an earlier day.', 'fishotel-misc-plugin' ), $label, Dates::us( Replay::sale_date_max( $today ) ) );
		}
		foreach ( $result['follows_batch'] as $row ) {
			/* translators: 1: the group, 2: the batch's sale date, 3: fish order ref */
			$lines[] = sprintf( __( 'Systems: %1$s follows its fish order\'s Ready to ship day (%2$s) — change or clear it on fish order %3$s (Systems → Fish orders).', 'fishotel-misc-plugin' ), $row['label'], Dates::us( $row['date'] ), $row['ref'] );
		}
		foreach ( $result['failed'] as $label ) {
			/* translators: %s: the group */
			$lines[] = sprintf( __( 'Systems: the Ready to ship day of %s could not be saved. Press Update again.', 'fishotel-misc-plugin' ), $label );
		}
		if ( $result['changed'] ) {
			$reminder = self::sale_reminder( $store ? $store : new Store(), $post_id, $result['changed'], $today );
			if ( '' !== $reminder ) {
				$lines[] = $reminder;
			}
		}
		if ( $lines ) {
			self::queue_sale_notice( $lines, $result['invalid'] || $result['follows_batch'] || $result['failed'] ? 'warning' : 'success' );
		}

		return $result;
	}

	/**
	 * The sale dates from the meta box into the stays (the testable core
	 * of save_meta_box()). Per open stay of the product present in the
	 * post: "Use the batch date" ticked → no own date; else a date equal
	 * to what the box showed → untouched (so the batch's date shown in the
	 * picker is never copied into an own date); else empty → no own date
	 * (a group that has none and shows its batch's date is reported in
	 * follows_batch: that date lives on the fish order); else a real
	 * Y-m-d from Replay::SALE_DATE_MIN to two years after today → that own
	 * date; anything else is reported and ignored. Only a stay whose own
	 * date really changes gets an event — the same "sale_ready:" note
	 * event the Stays tab and the phone write, so the Replay and the
	 * stay's history stay complete.
	 *
	 * @param object $store      Store (or stand-in) with stays_for_product() and record_event().
	 * @param int    $product_id Product id.
	 * @param array  $raw        Unslashed fh_cr_sale: stay id => { date, shown, batch }.
	 * @param string $today      Site date.
	 * @param array  $settings   Settings.
	 * @param int    $actor_id   User.
	 * @return array{events: int, changed: int[], invalid: string[], follows_batch: array[], failed: string[]}
	 */
	public static function save_product_sale_dates( $store, $product_id, array $raw, $today, array $settings, $actor_id = 0 ) {
		$out = array(
			'events'        => 0,
			'changed'       => array(),
			'invalid'       => array(),
			'follows_batch' => array(),
			'failed'        => array(),
		);
		if ( ! $raw ) {
			return $out;
		}

		foreach ( $store->stays_for_product( (int) $product_id, $today, $settings ) as $stay ) {
			$id = (int) $stay['id'];
			if ( 'closed' === (string) $stay['status'] || ! isset( $raw[ $id ] ) || ! is_array( $raw[ $id ] ) ) {
				continue;
			}
			$row   = $raw[ $id ];
			$date  = isset( $row['date'] ) && is_scalar( $row['date'] ) ? Dates::field( sanitize_text_field( (string) $row['date'] ) ) : '';
			$shown = isset( $row['shown'] ) && is_scalar( $row['shown'] ) ? trim( sanitize_text_field( (string) $row['shown'] ) ) : '';
			$label = sprintf( '%s (%s)', (string) $stay['species'], ! empty( $stay['tank_number'] ) ? 'Tank ' . (int) $stay['tank_number'] : '#' . $id );

			if ( ! empty( $row['batch'] ) && '0' !== (string) $row['batch'] ) {
				$wanted = null;
			} elseif ( $date === $shown ) {
				continue; // Untouched.
			} elseif ( '' === $date ) {
				$wanted = null;
			} elseif ( Replay::is_sale_date_in_range( $date, $today ) ) {
				$wanted = $date;
			} else {
				$out['invalid'][] = $label . ': "' . Dates::us( substr( $date, 0, 20 ) ) . '"'; // For a notice: a date reads 11-27-26; anything else as it was typed.
				continue;
			}

			$current = Replay::is_date( $stay['sale_ready_override'] ?? null ) ? (string) $stay['sale_ready_override'] : null;
			if ( $wanted === $current ) {
				if ( null === $wanted && empty( $row['batch'] ) && Replay::is_date( $stay['batch_sale_date'] ?? null ) ) {
					$out['follows_batch'][] = array(
						'label' => $label,
						'date'  => (string) $stay['batch_sale_date'],
						'ref'   => (string) ( $stay['batch_order_ref'] ?? '' ),
					);
				}
				continue;
			}

			$written = $store->record_event(
				$id,
				array(
					'type'     => 'note',
					'note'     => Replay::NOTE_SALE_READY . ( null !== $wanted ? $wanted : '' ),
					'event_at' => gmdate( 'Y-m-d H:i:s' ),
					'actor_id' => (int) $actor_id,
					'source'   => 'manual',
				),
				$today,
				$settings
			);
			if ( $written ) {
				$out['events']++;
				$out['changed'][] = $id;
			} else {
				$out['failed'][] = $label;
			}
		}

		return $out;
	}

	/**
	 * The Coming Soon reminder after the product box's sale dates were
	 * saved: the product's moment is a copy, made once — when a changed
	 * group's sale date is on another day now, the save says so.
	 *
	 * @param object $store      Store or stand-in.
	 * @param int    $product_id Product id.
	 * @param int[]  $changed    The stays whose own date changed.
	 * @param string $today      Site date.
	 * @return string '' when nothing differs.
	 */
	public static function sale_reminder( $store, $product_id, array $changed, $today ) {
		foreach ( (array) $store->stays_for_product( (int) $product_id, $today, Settings::get() ) as $stay ) {
			if ( in_array( (int) $stay['id'], array_map( 'intval', $changed ), true ) && Replay::is_date( $stay['sale_ready_date'] ?? null ) ) {
				$note = Public_Facts::moment_mismatch_note( array( (int) $product_id ), (string) $stay['sale_ready_date'] );
				if ( '' !== $note ) {
					return $note;
				}
			}
		}
		return '';
	}

	/**
	 * Keep notice lines for this user's next admin page (the product edit
	 * screen after the redirect).
	 *
	 * @param string[] $lines Lines.
	 * @param string   $type  success|warning|error.
	 */
	private static function queue_sale_notice( array $lines, $type ) {
		set_transient(
			self::SALE_NOTICE . (int) get_current_user_id(),
			array(
				'type'  => in_array( $type, array( 'success', 'warning', 'error' ), true ) ? $type : 'warning',
				'lines' => array_values( array_map( 'strval', $lines ) ),
			),
			5 * MINUTE_IN_SECONDS
		);
	}

	/**
	 * admin_notices: the meta box's notice, once.
	 */
	public function sale_date_notices() {
		$key    = self::SALE_NOTICE . (int) get_current_user_id();
		$notice = get_transient( $key );
		if ( ! is_array( $notice ) || empty( $notice['lines'] ) ) {
			return;
		}
		delete_transient( $key );

		echo '<div class="notice notice-' . esc_attr( (string) $notice['type'] ) . ' is-dismissible">';
		foreach ( (array) $notice['lines'] as $line ) {
			echo '<p>' . esc_html( (string) $line ) . '</p>';
		}
		echo '</div>';
	}

	/* ============================================================== */
	/*  Assets                                                         */
	/* ============================================================== */

	/**
	 * Enqueue CSS / JS on the section page (and the small bits on the
	 * product edit screen).
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_page    = false !== strpos( (string) $hook_suffix, Clean_Room::MENU_SLUG );
		$on_product = $screen && 'product' === $screen->post_type && in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true );

		if ( ! $on_page && ! $on_product ) {
			return;
		}

		wp_enqueue_style(
			'fishotel-cleanroom-admin',
			Clean_Room::url() . 'css/clean-room-admin.css',
			array(),
			FISHOTEL_MISC_VERSION
		);

		// The plugin's dates: 11-27-26 for a person, and the pop-up calendar of the Stays tab.
		Dates::register_script();
		$today = Clean_Room::today();

		wp_enqueue_script(
			'fishotel-cleanroom-admin',
			Clean_Room::url() . 'js/clean-room-admin.js',
			array( 'jquery', Dates::SCRIPT ),
			FISHOTEL_MISC_VERSION,
			true
		);

		wp_localize_script(
			'fishotel-cleanroom-admin',
			'fhCleanRoomAdmin',
			array(
				'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( self::NONCE_AJAX ),
				'settingsNonce' => wp_create_nonce( Settings::NONCE_ACTION ),
				'boxRates'      => $on_page ? Settings::box_rates() : array(),
				'noProduct'     => $on_page ? Admin_No_Product::js_config() : array(),
				// For the Stays tab's pop-up calendar — stored form (YYYY-MM-DD), as a calendar needs.
				'today'         => $today,
				'saleMin'       => Replay::SALE_DATE_MIN,
				'saleMax'       => Replay::sale_date_max( $today ),
				'bulkMax'       => self::BULK_MAX, // The Fish groups tab's bulk Set: the most groups one press may set.
				'i18n'          => self::stay_date_words() + Tie::js_words() + array(
					'holdAccount'   => __( 'Tied to the customer account of %s — their own paid order takes these fish.', 'fishotel-misc-plugin' ),
					'holdTyped'     => __( 'A name typed, no account: no order takes these by itself — you will be asked when one comes in.', 'fishotel-misc-plugin' ),
					'saved'          => __( 'Saved.', 'fishotel-misc-plugin' ),
					'error'          => __( 'Something went wrong. Please try again.', 'fishotel-misc-plugin' ),
					'notSaved'       => __( 'Not saved.', 'fishotel-misc-plugin' ), // A fish order Save that did not go through: beside the Save button until the next Save or typing (0.46.38.1).
					'forumMoved'     => __( 'Moved. Press Save to keep it.', 'fishotel-misc-plugin' ),
					// A request refused because the page's security key is old, or the login ended (staleReply()).
					'staleNonce'     => __( 'Nothing was saved: this page has been open a long time and its security key ran out. What you typed is still here. The page is getting a new key now — press the button again in a moment. (If WordPress asks you to log in, log in in that box first.)', 'fishotel-misc-plugin' ),
					'staleLogin'     => __( 'Nothing was saved: you are logged out. What you typed is still here. Log in again in the box WordPress shows (or in another tab), then press the button again.', 'fishotel-misc-plugin' ),
					'forumNone'      => __( 'The Notes do not hold exactly one web address any more.', 'fishotel-misc-plugin' ),
					'forumFilled'    => __( 'The forum thread link is filled in already: empty it first.', 'fishotel-misc-plugin' ),
					'confirmAlias'   => __( 'Forget this alias?', 'fishotel-misc-plugin' ),
					'stepChoose'     => __( 'choose a step', 'fishotel-misc-plugin' ),
					'stepGone'       => __( 'gone — choose one', 'fishotel-misc-plugin' ),
					'daysInAll'      => __( 'days in all', 'fishotel-misc-plugin' ),
					'confirmReset'   => __( 'Replace this template\'s steps with its seed (the workbook\'s schedule, or the daily feeding for a template of your own)?', 'fishotel-misc-plugin' ),
					'confirmTemplate' => __( 'Delete this template? Buildings that run it go back to the default.', 'fishotel-misc-plugin' ),
					'confirmMissedReset' => __( 'Count missed steps from today? The red lines of the days before today leave the list. Nothing else changes: a medication run that is late or broken stays late or broken, its doses stay as they are logged, the bath and the move stay where the run put them, and fish whose QT has not started stay on the list until it starts.', 'fishotel-misc-plugin' ),
					'templateName'   => __( 'Name of the new template? (A seeded name — 14 Day CF, Xtra 14 Day CF, CQ, Trifecta — brings its schedule back.)', 'fishotel-misc-plugin' ),
					'templateRename' => __( 'New name for this template?', 'fishotel-misc-plugin' ),
					'confirmZero'    => __( 'Set the count to 0 and close this group?', 'fishotel-misc-plugin' ),
					'confirmUndo'    => __( 'Undo this? The history keeps both the entry and its undo — nothing is deleted.', 'fishotel-misc-plugin' ),
					'reloading'      => __( 'Saved. Reloading…', 'fishotel-misc-plugin' ),
					/* translators: %d: fish groups ticked on the Fish groups tab */
					'ticked'         => __( '%d ticked', 'fishotel-misc-plugin' ),
					/* translators: 1: fish groups ticked, 2: the most one press may set (500) */
					'tooMany'        => __( '%1$d ticked — at most %2$d at a time', 'fishotel-misc-plugin' ),
					'bulkSaving'     => __( 'Setting…', 'fishotel-misc-plugin' ),
					'howMany'        => __( 'How many?', 'fishotel-misc-plugin' ),
					/* translators: %s: the fish and its size */
					'moveTitle'      => __( 'Move %s', 'fishotel-misc-plugin' ),
					'moveFrom'       => __( 'In Tank %d now.', 'fishotel-misc-plugin' ),
					'moveOf'         => __( '(of %d)', 'fishotel-misc-plugin' ),
					'whichTank'      => __( 'Which tank? Type its number.', 'fishotel-misc-plugin' ),
					'sameTank'       => __( 'The group is already in that tank.', 'fishotel-misc-plugin' ),
					'howManyOf'      => __( 'How many? 1 to %d.', 'fishotel-misc-plugin' ),
					'moving'         => __( 'Moving…', 'fishotel-misc-plugin' ),
					'confirmCheckin' => __( 'Check the received fish in? Each line with fish becomes a group in a Spa (quarantine) tank, received today; lines of this order that were already checked in are skipped. The order becomes "received".', 'fishotel-misc-plugin' ),
					'confirmDelete'  => __( 'Delete this fish order and its lines?', 'fishotel-misc-plugin' ),
					'confirmSpecies' => __( 'Remove this species from the list?', 'fishotel-misc-plugin' ),
					'unsavedLines'   => __( 'Save the order first.', 'fishotel-misc-plugin' ),
					'noRate'         => __( 'No box rate for this supplier and origin (Settings → Box rates), or no box count.', 'fishotel-misc-plugin' ),
					'noMatch'        => __( 'No match — type the name to use it as an unlisted species.', 'fishotel-misc-plugin' ),
					'noProduct'      => __( 'No fish product matches. This box looks at the products in Quarantined Fish and Inverts (and every category under them), and every word typed has to be in the product\'s name — try fewer words.', 'fishotel-misc-plugin' ),
					'near'           => __( 'similar spelling', 'fishotel-misc-plugin' ),
					'linked'         => __( 'Linked', 'fishotel-misc-plugin' ),
					'yes'            => __( 'Yes', 'fishotel-misc-plugin' ),
					'no'             => __( 'No', 'fishotel-misc-plugin' ),
					'confirmShare'   => __( 'Forget this remembered share? It comes back the next time an order with that fish and size is saved with a percent.', 'fishotel-misc-plugin' ),
					'whichFish'      => __( 'Which fish? Type or pick one — or tick "Still unknown (??)".', 'fishotel-misc-plugin' ),
					'fishHint'       => __( 'the real fish: type for products, the species list and the fish of your fish orders, or a name of your own', 'fishotel-misc-plugin' ),
					'unknownHint'    => __( 'what it looks like (optional)', 'fishotel-misc-plugin' ),
					/* translators: %s: a scientific name */
					'sentAs'         => __( 'sent as: %s', 'fishotel-misc-plugin' ), // Under an empty Sci name (0.46.38.1).
					/* translators: %s: a line number */
					'autoTankOne'    => __( 'Line %s: no tank chosen — the site picks one.', 'fishotel-misc-plugin' ),
					/* translators: %s: line numbers, "4, 9" */
					'autoTankMany'   => __( 'Lines %s: no tank chosen — the site picks one.', 'fishotel-misc-plugin' ),
					'notStandard'    => __( 'not a standard size', 'fishotel-misc-plugin' ),
					'box'            => Admin_Workbook::box_strings(),
				),
			)
		);

		// The order page's "Import lines" and the Settings list of saved layouts.
		if ( $on_page ) {
			wp_enqueue_style(
				'fishotel-cleanroom-order-import',
				Clean_Room::url() . 'css/order-import.css',
				array( 'fishotel-cleanroom-admin' ),
				FISHOTEL_MISC_VERSION
			);
			wp_enqueue_script(
				'fishotel-cleanroom-order-import',
				Clean_Room::url() . 'js/order-import.js',
				array( 'jquery', 'fishotel-cleanroom-admin' ),
				FISHOTEL_MISC_VERSION,
				true
			);
			wp_localize_script( 'fishotel-cleanroom-order-import', 'fhCleanRoomImport', Admin_Order_Import::js_config() );

			// The order page's Entry / Numbers views, the keys that walk down a column, Split.
			wp_enqueue_script(
				'fishotel-cleanroom-order-entry',
				Clean_Room::url() . 'js/order-entry.js',
				array( 'jquery', 'fishotel-cleanroom-admin' ),
				FISHOTEL_MISC_VERSION,
				true
			);
			wp_localize_script( 'fishotel-cleanroom-order-entry', 'fhCleanRoomEntry', Admin_Workbook::entry_js_config() );
		}
	}

	/* ============================================================== */
	/*  Stay edits from the Stays tab                                  */
	/* ============================================================== */

	/**
	 * AJAX: To do's "Start QT today" (0.46.36) — the waiting groups listed
	 * on the line (stays: comma-separated ids) start QT today: one note
	 * each where it changes (Qt_Start::set()).
	 */
	public function ajax_qt_today() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'fishotel-misc-plugin' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_AJAX, 'nonce' );
		$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$early = isset( $raw['early_order'] ) && is_scalar( $raw['early_order'] ) ? absint( $raw['early_order'] ) : 0;
		// A fish order not checked in yet (0.46.42): its record says its QT start, no group does.
		$out = $early > 0 ? Early_Qt_Order::start_today( new Store(), $early, array( 'actor_id' => (int) get_current_user_id(), 'source' => 'manual' ), Clean_Room::today(), Settings::get() ) : self::qt_today( new Store(), isset( $raw['stays'] ) && is_scalar( $raw['stays'] ) ? (string) $raw['stays'] : '', (int) get_current_user_id(), Clean_Room::today(), Settings::get() );
		if ( '' !== $out['error'] ) {
			wp_send_json_error( array( 'message' => $out['error'] ), 400 );
		}
		wp_send_json_success( array( 'message' => $out['message'] ) );
	}

	/**
	 * The testable half of "Start QT today" on the desk.
	 *
	 * @param object $store    Store or stand-in.
	 * @param string $ids      Comma-separated stay ids.
	 * @param int    $actor_id Who.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{error: string, message: string, event_ids: int[]}
	 */
	public static function qt_today( $store, $ids, $actor_id, $today, array $settings ) {
		$list = array_slice( array_values( array_unique( array_filter( array_map( 'intval', explode( ',', (string) $ids ) ) ) ) ), 0, 200 );
		if ( $list ) {
			// The button is for the groups still waiting for their QT start: any other id is left alone.
			$waiting = array();
			foreach ( (array) $store->stays_by_ids( $list, $today, $settings ) as $stay ) {
				if ( ! empty( $stay['qt_waiting'] ) || ( ! empty( $stay['qt_start_late'] ) && (string) $today === (string) ( $stay['qt_start_date'] ?? '' ) ) ) { // Pressed twice: "Nothing changed".
					$waiting[] = (int) $stay['id'];
				}
			}
			$list = array_values( array_intersect( $list, $waiting ) );
		}
		if ( ! $list ) {
			return array(
				'error'     => __( 'No group is waiting for its QT start here. Reload the page.', 'fishotel-misc-plugin' ),
				'message'   => '',
				'event_ids' => array(),
			);
		}
		$done = Qt_Start::set(
			$store,
			$list,
			(string) $today,
			array(
				'actor_id' => (int) $actor_id,
				'source'   => 'manual',
			),
			$today,
			$settings
		);
		if ( '' !== $done['error'] ) {
			return array(
				'error'     => $done['error'],
				'message'   => '',
				'event_ids' => array(),
			);
		}
		return array(
			'error'     => '',
			'message'   => Qt_Start::today_message( $done ),
			'event_ids' => $done['event_ids'],
		);
	}

	/**
	 * AJAX: an edit on one stay — loss, sold, count, clear / unclear,
	 * ready (the stay's own sale date; empty = the batch's), note, move (the group or a part of it: stay_move()), undo
	 * (one event, by id: a compensating event with the same idempotence
	 * guard as the phone, without its actor / age guard — the admin may
	 * fix anyone's mistake), the seam fields (plus the check-in date), or
	 * identify (the real fish and its size — the stay and its order line
	 * together). Per-stay counts stay editable at any time: Jeff loses
	 * fish after an order exists.
	 */
	public function ajax_stay() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'fishotel-misc-plugin' ) ), 403 );
		}

		check_ajax_referer( self::NONCE_AJAX, 'nonce' );

		$raw      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$op       = isset( $raw['op'] ) ? sanitize_key( $raw['op'] ) : '';
		$stay_id  = isset( $raw['stay_id'] ) ? absint( $raw['stay_id'] ) : 0;
		$store    = new Store();
		$settings = Settings::get();
		$today    = Clean_Room::today();
		$stay     = $store->stay( $stay_id, $today, $settings );

		if ( ! $stay ) {
			wp_send_json_error( array( 'message' => __( 'That group is no longer there. Reload the page.', 'fishotel-misc-plugin' ) ), 404 );
		}

		$base = array(
			'actor_id' => (int) get_current_user_id(),
			'source'   => 'manual',
			'event_at' => gmdate( 'Y-m-d H:i:s' ),
		);
		$qty  = isset( $raw['qty'] ) && is_scalar( $raw['qty'] ) && is_numeric( $raw['qty'] ) ? (int) $raw['qty'] : 0;
		$date = isset( $raw['date'] ) ? Dates::field( sanitize_text_field( (string) $raw['date'] ) ) : ''; // A year typed as "26" (0026) is 2026.
		$ok   = false;
		$msg  = '';

		try {
			switch ( $op ) {
				case 'loss':
				case 'sold':
					if ( $qty < 1 || $qty > (int) $stay['qty_live'] ) {
						wp_send_json_error( array( 'message' => __( 'How many? More than 0 and no more than are alive.', 'fishotel-misc-plugin' ) ), 400 );
					}
					if ( 'loss' === $op ) {
						// The same rule as the phone: the shop's stock (switch on), who is now short — and the words are
						// shown after the page reloads (a notice), not only "Saved. Reloading…".
						$outcome = self::stay_loss( $store, $stay, $qty, sanitize_key( (string) ( $raw['reason'] ?? '' ) ), $base, $today, $settings );
						$ok      = $outcome['ok'];
						$msg     = $outcome['message'];
						if ( $ok && $outcome['flash'] ) {
							Admin_Workbook::flash( $msg, true, $outcome['link'] );
						}
						break;
					}
					$ok  = $store->record_event( $stay_id, array_merge( $base, array( 'type' => $op, 'qty' => $qty, 'note' => 'loss' === $op ? sanitize_key( (string) ( $raw['reason'] ?? '' ) ) : '' ) ), $today, $settings );
					$msg = 'loss' === $op ? __( 'Loss recorded.', 'fishotel-misc-plugin' ) : __( 'Shipped recorded.', 'fishotel-misc-plugin' );
					if ( $ok && ! empty( $ok['overdrawn'] ) ) {
						$msg .= ' ' . __( 'The group now shows fewer fish than were taken out — recount it.', 'fishotel-misc-plugin' );
					}
					break;
				case 'count':
					if ( $qty < 0 || $qty > 999 ) {
						wp_send_json_error( array( 'message' => __( 'How many? 0–999.', 'fishotel-misc-plugin' ) ), 400 );
					}
					// The same rule as the phone: a recount that finds fewer fish is a loss for the shop's stock (switch on).
					$outcome = self::stay_count( $store, $stay, $qty, $base, $today, $settings );
					$ok      = $outcome['ok'];
					$msg     = $outcome['message'];
					if ( $ok && $outcome['flash'] ) {
						Admin_Workbook::flash( $msg, true, $outcome['link'] );
					}
					break;
				case 'clear':
					if ( '' === $date ) {
						$ok = $store->record_event( $stay_id, array_merge( $base, array( 'type' => 'clear', 'qty' => -1 ) ), $today, $settings );
					} elseif ( Replay::is_date( $date ) ) {
						// A cleared date is a day up to today, in a year the shop can mean — never 0026, never next year.
						$why = Dates::why_not( $date, Replay::SALE_DATE_MIN, (string) $today );
						if ( '' !== $why ) {
							wp_send_json_error( array( 'message' => $why ), 400 );
						}
						// Recorded now, the date in the note: a correction to an earlier date wins too.
						$ok = $store->record_event( $stay_id, array_merge( $base, array( 'type' => 'clear', 'note' => Replay::NOTE_CLEARED . $date ) ), $today, $settings );
					} else {
						wp_send_json_error( array( 'message' => __( 'That is not a date.', 'fishotel-misc-plugin' ) ), 400 );
					}
					$msg = __( 'Finished-QT date saved.', 'fishotel-misc-plugin' );
					break;
				case 'move':
					$outcome = self::stay_move( $store, $stay, $raw, $base, $today, $settings );
					if ( '' !== $outcome['error'] ) {
						wp_send_json_error(
							array(
								'message' => $outcome['error'],
								'now'     => $outcome['now'], // The Move box goes on with the group as it is now.
								'field'   => $outcome['field'],
							),
							400
						);
					}
					$ok  = $outcome['ok'];
					$msg = $outcome['message'];
					if ( $ok ) {
						Admin_Workbook::flash( $msg, true ); // Read again on the reloaded tab.
					}
					break;
				case 'undo':
					$event = $store->event( isset( $raw['event_id'] ) ? absint( $raw['event_id'] ) : 0 );
					if ( ! $event || (int) $event['stay_id'] !== (int) $stay_id ) {
						wp_send_json_error( array( 'message' => __( 'That history entry is no longer there. Reload the page.', 'fishotel-misc-plugin' ) ), 404 );
					}
					$outcome = self::stay_undo( $store, $stay, $event, $base, $today, $settings );
					if ( '' !== $outcome['error'] ) {
						wp_send_json_error( array( 'message' => $outcome['error'] ), 400 );
					}
					$ok  = $outcome['ok'];
					$msg = $outcome['message'];
					if ( $ok && $outcome['flash'] ) {
						Admin_Workbook::flash( $msg, true ); // What the Undo gave back to the shop, after the reload.
						$flashed = true; // …and the page does not alert it too.
					}
					break;
				case 'ready':
					$outcome = self::stay_ready( $store, $stay, $date, $base, $today, $settings );
					if ( '' !== $outcome['error'] ) {
						wp_send_json_error( array( 'message' => $outcome['error'] ), 400 );
					}
					$ok  = $outcome['ok'];
					$msg = $outcome['message'] . ( '' !== $outcome['reminder'] ? ' ' . $outcome['reminder'] : '' );
					break;
				case 'note':
					$note = isset( $raw['note'] ) ? Tie::typed_note( substr( sanitize_textarea_field( (string) $raw['note'] ), 0, 2000 ) ) : ''; // Typed text never poses as a tie.
					if ( '' === $note ) {
						wp_send_json_error( array( 'message' => __( 'Nothing to save.', 'fishotel-misc-plugin' ) ), 400 );
					}
					$ok  = $store->record_event( $stay_id, array_merge( $base, array( 'type' => 'note', 'note' => $note ) ), $today, $settings );
					$msg = __( 'Note saved.', 'fishotel-misc-plugin' );
					break;
				case 'fields':
					$outcome = self::edit_stay_fields( $store, $stay, $raw, $base, $today, $settings );
					if ( ! $outcome['ok'] && $outcome['status'] < 500 ) {
						wp_send_json_error( array( 'message' => $outcome['message'] ), $outcome['status'] );
					}
					if ( ! empty( $outcome['kept'] ) ) {
						Admin_Workbook::flash( $outcome['message'] ); // The tab reloads on the stay as it is: say why there.
					}
					$ok  = $outcome['ok'];
					$msg = $outcome['message'];
					break;
				case 'identify':
					$outcome = self::identify_stay( $store, $stay, $raw, $base, $today, $settings );
					if ( ! $outcome['ok'] && $outcome['status'] < 500 ) {
						wp_send_json_error( array( 'message' => $outcome['message'] ), $outcome['status'] );
					}
					$ok  = $outcome['ok'];
					$msg = $outcome['message'];
					break;
				default:
					wp_send_json_error( array( 'message' => __( 'Unknown action.', 'fishotel-misc-plugin' ) ), 400 );
			}
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ), 500 );
		}

		if ( ! $ok ) {
			// A temporary tank that was taken down is history: say so instead of "could not be saved".
			$why = in_array( $op, array( 'undo', 'count', 'loss', 'sold' ), true ) ? Temp_Tanks::gone_error( $store, $stay, 'undo' === $op && isset( $event ) && is_array( $event ) ? $event : null ) : '';
			if ( '' !== $why ) {
				wp_send_json_error( array( 'message' => $why ), 409 );
			}
			wp_send_json_error( array( 'message' => __( 'That could not be saved. Try again.', 'fishotel-misc-plugin' ) ), 500 );
		}

		wp_send_json_success(
			array(
				'message' => $msg,
				'flashed' => ! empty( $flashed ),
			)
		);
	}

	/**
	 * One group's own Ready to ship day — the Fish groups tab's Ready to
	 * ship… (one group) and its bulk Set (stays_ready(), each ticked group)
	 * both go through here, so both check and write the same: the day is a
	 * date in the shop's range (or '' = no own day: the fish order's day
	 * applies), an unchanged day writes nothing ("same"), else ONE note
	 * event "sale_ready:<day>" in the group's History, with its own Undo.
	 * Nothing else: no stock, no order, no product is touched (the
	 * product's Coming Soon countdown is only mentioned, in reminder).
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The group (Store::stay()).
	 * @param string $date     Y-m-d or ''.
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @return array{ok: mixed, same: bool, message: string, error: string, reminder: string}
	 */
	public static function stay_ready( $store, array $stay, $date, array $base, $today, array $settings ) {
		$date  = (string) $date;
		$out   = array(
			'ok'       => false,
			'same'     => false,
			'message'  => '',
			'error'    => '',
			'reminder' => '',
		);
		$check = Replay::own_sale_date_check( $date, $stay['sale_ready_override'] ?? null, $today );
		if ( 'invalid' === $check ) {
			$out['error'] = __( 'That is not a date.', 'fishotel-misc-plugin' );
			return $out;
		}
		if ( 'range' === $check ) {
			$out['error'] = Dates::why_not( $date, Replay::SALE_DATE_MIN, Replay::sale_date_max( $today ) );
			return $out;
		}
		if ( 'same' === $check ) {
			$out['ok']      = true;
			$out['same']    = true;
			$out['message'] = __( 'Nothing changed.', 'fishotel-misc-plugin' );
			return $out;
		}
		$out['ok']      = $store->record_event( (int) $stay['id'], array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $date ) ), $today, $settings );
		$out['message'] = '' !== $date ? __( 'This group\'s own Ready to ship day is saved.', 'fishotel-misc-plugin' ) : __( 'Own day removed: the fish order\'s Ready to ship day applies.', 'fishotel-misc-plugin' );
		if ( $out['ok'] && ! empty( $stay['product_id'] ) ) {
			// The product's Coming Soon moment is a copy: say so when it is on another day now.
			$effective       = '' !== $date ? $date : ( Replay::is_date( $stay['batch_sale_date'] ?? null ) ? (string) $stay['batch_sale_date'] : '' );
			$out['reminder'] = Public_Facts::moment_mismatch_note( array( (int) $stay['product_id'] ), $effective );
		}
		return $out;
	}

	/**
	 * The Fish groups tab's bulk edit: one Ready to ship day for every
	 * ticked group. Each group goes through stay_ready() — the one-group
	 * edit's checks and its one History entry, each with its own Undo — and
	 * the answer is ONE message: how many were set, then each group not
	 * changed with why. A day that is no date or out of range, no day at
	 * all (removing a group's own day is the one-group edit's), no group or
	 * more than BULK_MAX groups is refused whole, before anything is
	 * written. A group no longer there, a closed group and a group whose
	 * Received day is after the day (a newer group among "Tick all shown")
	 * are named and skipped; a group whose write fails is named too and
	 * the others still go through (one whose write went in before the
	 * failure is read again and counted as set). A group set to a day
	 * after today that holds fish for customers' orders ($held) is set and
	 * named under "Look again", with its orders, so it can be undone. Each
	 * list names BULK_LIST groups at most, then "… and N more". Ready to
	 * ship days only: nothing else is bulk-edited, and no stock is touched.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $ids      The ticked group ids (any order; repeats and non-ids are dropped).
	 * @param string $date     Y-m-d.
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @param array  $held     Stay id => { orders: order numbers holding its fish } (Reserve_Shop::counts_with_holds()).
	 * @return array{ok: bool, set: int, skipped: array[], watch: array[], message: string}
	 */
	public static function stays_ready( $store, array $ids, $date, array $base, $today, array $settings, array $held = array() ) {
		$date   = (string) $date;
		$refuse = static function ( $message ) {
			return array(
				'ok'      => false,
				'set'     => 0,
				'skipped' => array(),
				'watch'   => array(),
				'message' => (string) $message,
			);
		};
		$clean  = array();
		foreach ( $ids as $id ) {
			$id = is_scalar( $id ) && ctype_digit( (string) $id ) ? (int) $id : 0;
			if ( $id > 0 ) {
				$clean[ $id ] = $id;
			}
		}
		$clean = array_values( $clean );
		if ( ! $clean ) {
			return $refuse( __( 'Tick at least one fish group.', 'fishotel-misc-plugin' ) );
		}
		if ( count( $clean ) > self::BULK_MAX ) {
			/* translators: %d: the most groups one press may set */
			return $refuse( sprintf( __( 'Tick at most %d fish groups at a time.', 'fishotel-misc-plugin' ), self::BULK_MAX ) );
		}
		if ( '' === $date ) {
			return $refuse( __( 'Pick a Ready to ship day.', 'fishotel-misc-plugin' ) );
		}
		// The day itself is checked once, with the one-group edit's words (the same check stay_ready() makes).
		$check = Replay::own_sale_date_check( $date, null, $today );
		if ( 'invalid' === $check ) {
			return $refuse( __( 'That is not a date.', 'fishotel-misc-plugin' ) );
		}
		if ( 'range' === $check ) {
			return $refuse( Dates::why_not( $date, Replay::SALE_DATE_MIN, Replay::sale_date_max( $today ) ) );
		}

		$set       = 0;
		$skipped   = array();
		$watch     = array();
		$reminders = array();
		foreach ( $clean as $id ) {
			$stay = null;
			try {
				$stay = $store->stay( $id, $today, $settings );
			} catch ( \Throwable $e ) {
				$stay = false;
			}
			if ( ! $stay ) {
				$skipped[] = array(
					'id'   => $id,
					/* translators: %d: group id */
					'name' => sprintf( __( 'group #%d', 'fishotel-misc-plugin' ), $id ),
					'why'  => null === $stay ? __( 'that group is no longer there', 'fishotel-misc-plugin' ) : __( 'it could not be read — try again', 'fishotel-misc-plugin' ),
				);
				continue;
			}
			$name = Past_Due::name( $stay );
			$name = (int) ( $stay['tank_number'] ?? 0 ) > 0
				/* translators: 1: fish and size, 2: tank number */
				? sprintf( __( '%1$s, tank %2$d', 'fishotel-misc-plugin' ), $name, (int) $stay['tank_number'] )
				: $name;
			if ( 'closed' === (string) ( $stay['status'] ?? '' ) ) {
				// Closed rows have no tick box: only an old page or a made-up request sends one.
				$skipped[] = array(
					'id'   => $id,
					'name' => $name,
					'why'  => __( 'that group is closed', 'fishotel-misc-plugin' ),
				);
				continue;
			}
			$checkin = empty( $stay['checkin_unknown'] ) && Replay::is_date( $stay['checkin_date'] ?? null ) ? (string) $stay['checkin_date'] : '';
			if ( '' !== $checkin && strcmp( $date, $checkin ) < 0 ) {
				// A newer group among the ticked ones: its fish would count as ready before they arrived.
				$skipped[] = array(
					'id'   => $id,
					'name' => $name,
					/* translators: %s: the group's Received day (12-07-26) */
					'why'  => sprintf( __( 'it was Received %s, after that day', 'fishotel-misc-plugin' ), Dates::us( $checkin ) ),
				);
				continue;
			}
			try {
				$outcome = self::stay_ready( $store, $stay, $date, $base, $today, $settings );
			} catch ( \Throwable $e ) {
				// The write may have gone in before the failure: read the group again.
				$outcome = array(
					'ok'       => false,
					'same'     => false,
					'error'    => '',
					'reminder' => '',
				);
				try {
					$again = $store->stay( $id, $today, $settings );
					if ( is_array( $again ) && $date === (string) ( $again['sale_ready_override'] ?? '' ) ) {
						$outcome['ok'] = true;
					}
				} catch ( \Throwable $e2 ) {
					$outcome['ok'] = false;
				}
			}
			if ( '' !== $outcome['error'] || ! $outcome['ok'] ) {
				$skipped[] = array(
					'id'   => $id,
					'name' => $name,
					'why'  => '' !== $outcome['error'] ? rtrim( $outcome['error'], '.' ) : __( 'it could not be saved — try again', 'fishotel-misc-plugin' ),
				);
				continue;
			}
			if ( $outcome['same'] ) {
				$skipped[] = array(
					'id'   => $id,
					'name' => $name,
					'why'  => __( 'it already has that day', 'fishotel-misc-plugin' ),
				);
				continue;
			}
			$set++;
			if ( '' !== (string) ( $outcome['reminder'] ?? '' ) ) {
				$reminders[ $outcome['reminder'] ] = true;
			}
			$orders = array_values( array_filter( array_map( 'strval', (array) ( $held[ $id ]['orders'] ?? array() ) ), 'strlen' ) );
			if ( $orders && strcmp( $date, (string) $today ) > 0 ) {
				$watch[] = array(
					'id'     => $id,
					'name'   => $name,
					'orders' => $orders,
				);
			}
		}

		$list = static function ( array $rows, $line ) {
			$parts = array();
			foreach ( array_slice( $rows, 0, self::BULK_LIST ) as $row ) {
				$parts[] = $line( $row );
			}
			$more = count( $rows ) - count( $parts );
			if ( $more > 0 ) {
				/* translators: %d: how many more groups */
				$parts[] = sprintf( __( '… and %d more', 'fishotel-misc-plugin' ), $more );
			}
			return implode( '; ', $parts ) . '.';
		};
		$why = static function ( array $skip ) {
			return $skip['name'] . ' — ' . $skip['why'];
		};
		if ( 0 === $set ) {
			$message = __( 'Nothing changed:', 'fishotel-misc-plugin' ) . ' ' . $list( $skipped, $why );
		} else {
			/* translators: 1: the Ready to ship day (12-08-26), 2: how many fish groups */
			$message = sprintf( _n( 'Ready to ship day %1$s set for %2$d fish group.', 'Ready to ship day %1$s set for %2$d fish groups.', $set, 'fishotel-misc-plugin' ), Dates::us( $date ), $set );
			if ( $skipped ) {
				$message .= ' ' . __( 'Not changed:', 'fishotel-misc-plugin' ) . ' ' . $list( $skipped, $why );
			}
		}
		if ( $watch ) {
			/* translators: %s: the Ready to ship day (12-16-26) */
			$message .= ' ' . sprintf( __( 'Look again — these hold fish for customers\' orders, which now wait for %s:', 'fishotel-misc-plugin' ), Dates::us( $date ) ) . ' ' . rtrim(
				$list(
					$watch,
					static function ( array $row ) {
						/* translators: 1: fish, size and tank, 2: order numbers (#4501, #4502) */
						return sprintf( __( '%1$s (order %2$s)', 'fishotel-misc-plugin' ), $row['name'], '#' . implode( ', #', $row['orders'] ) );
					}
				),
				'.'
			) . '. ' . __( 'Undo one from History if that was not meant.', 'fishotel-misc-plugin' );
		}
		foreach ( array_keys( $reminders ) as $reminder ) {
			$message .= ' ' . $reminder;
		}
		return array(
			'ok'      => true,
			'set'     => $set,
			'skipped' => $skipped,
			'watch'   => $watch,
			'message' => $message,
		);
	}

	/**
	 * AJAX: the Fish groups tab's bulk "Set" (stays_ready()) — the single
	 * edit's capability and nonce. The answer's message is also kept for the
	 * page reloaded after it (when a group was set).
	 */
	public function ajax_stays_ready() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'fishotel-misc-plugin' ) ), 403 );
		}

		check_ajax_referer( self::NONCE_AJAX, 'nonce' );

		$raw  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$ids  = isset( $raw['stay_ids'] ) ? ( is_array( $raw['stay_ids'] ) ? $raw['stay_ids'] : explode( ',', (string) $raw['stay_ids'] ) ) : array();
		$date = isset( $raw['date'] ) && is_scalar( $raw['date'] ) ? Dates::field( sanitize_text_field( (string) $raw['date'] ) ) : '';
		$base = array(
			'actor_id' => (int) get_current_user_id(),
			'source'   => 'manual',
			'event_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		$store    = self::$bulk_store ? self::$bulk_store : new Store();
		$today    = Clean_Room::today();
		$settings = Settings::get();
		$ids      = array_map( 'trim', array_map( 'strval', array_filter( $ids, 'is_scalar' ) ) );
		try {
			// Whose orders hold fish in these groups (only while reserving is on) — named under "Look again".
			$held = Reserve_Shop::counts_with_holds( $store, $settings, array_map( 'intval', $ids ) );
		} catch ( \Throwable $e ) {
			$held = array();
		}
		try {
			$out = self::stays_ready( $store, $ids, $date, $base, $today, $settings, (array) $held );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => __( 'Something went wrong — reload the page to see what was set, then try again.', 'fishotel-misc-plugin' ) ), 500 );
		}
		if ( ! $out['ok'] ) {
			wp_send_json_error( array( 'message' => $out['message'] ), 400 );
		}
		if ( $out['set'] > 0 ) {
			Admin_Workbook::flash( $out['message'], ! $out['skipped'] ); // Read again on the reloaded tab.
		}
		wp_send_json_success(
			array(
				'message' => $out['message'],
				'set'     => (int) $out['set'],
				'skipped' => count( $out['skipped'] ),
			)
		);
	}

	/**
	 * The Fish groups tab's "Lost": the loss written, then the shop's stock
	 * (Loss_Stock, switch on) and who is now short when a promised fish
	 * died (always). flash: whether the words are shown after the reload —
	 * never for a free fish while the switch is off (as in 0.46.30).
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The group.
	 * @param int    $qty      Fish lost.
	 * @param string $reason   The reason word.
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @return array{ok: mixed, message: string, flash: bool, link: array|null}
	 */
	public static function stay_loss( $store, array $stay, $qty, $reason, array $base, $today, array $settings ) {
		$snap = Loss_Stock::before( $store, $settings, $stay, $today );
		$ok   = $store->record_event( (int) $stay['id'], array_merge( $base, array( 'type' => 'loss', 'qty' => (int) $qty, 'note' => (string) $reason ) ), $today, $settings );
		$msg  = __( 'Loss recorded.', 'fishotel-misc-plugin' );
		$out  = array(
			'ok'      => $ok,
			'message' => $msg,
			'flash'   => false,
			'link'    => null,
		);
		if ( ! $ok ) {
			return $out;
		}
		if ( ! empty( $ok['overdrawn'] ) ) {
			$msg .= ' ' . __( 'The group now shows fewer fish than were taken out — recount it.', 'fishotel-misc-plugin' );
		}
		$stock = Loss_Stock::after_loss( $store, $settings, $snap, $ok, (int) $qty, (int) ( $base['actor_id'] ?? 0 ), $today );
		foreach ( $stock['parts'] as $part ) {
			$msg .= ' ' . Loss_Stock::sentence( $part );
		}
		$out['message'] = $msg;
		$out['flash']   = (bool) $stock['parts'];
		$out['link']    = $stock['short'] ? self::lost_fish_link() : null;
		return $out;
	}

	/**
	 * The Fish groups tab's Count: the recount, and — switch on, fewer fish
	 * than on record — the missing ones lower the shop's stock as a loss
	 * does (Loss_Stock::recount_before()); the words are shown after the
	 * reload.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The group.
	 * @param int    $qty      The new count.
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @return array{ok: mixed, message: string, flash: bool, link: array|null}
	 */
	public static function stay_count( $store, array $stay, $qty, array $base, $today, array $settings ) {
		$snap = Loss_Stock::recount_before( $store, $settings, $stay, (int) $qty, $today );
		$ok   = $store->record_event( (int) $stay['id'], array_merge( $base, array( 'type' => 'count', 'qty' => (int) $qty ) ), $today, $settings );
		$out  = array(
			'ok'      => $ok,
			'message' => __( 'Count set.', 'fishotel-misc-plugin' ),
			'flash'   => false,
			'link'    => null,
		);
		if ( ! $ok || ! $snap ) {
			return $out;
		}
		$stock = Loss_Stock::after_loss( $store, $settings, $snap, $ok, (int) $snap['fewer'], (int) ( $base['actor_id'] ?? 0 ), $today );
		foreach ( $stock['parts'] as $part ) {
			$out['message'] .= ' ' . Loss_Stock::sentence( $part );
		}
		$out['flash'] = (bool) $stock['parts'];
		$out['link']  = $stock['short'] ? self::lost_fish_link() : null;
		return $out;
	}

	/**
	 * Lost Fish's "Open a case" tab, for a person who may open it (null
	 * otherwise). The tests set self::$lost_fish_url.
	 *
	 * @return array{url: string, text: string}|null
	 */
	public static function lost_fish_link() {
		$url = self::$lost_fish_url;
		if ( null === $url ) {
			$class = '\\FisHotel\\Misc\\Sections\\Lost_Fish\\Admin';
			$main  = '\\FisHotel\\Misc\\Sections\\Lost_Fish\\Lost_Fish';
			$url   = class_exists( $class, false ) && class_exists( $main, false ) && current_user_can( $main::CAPABILITY ) ? (string) $class::page_url( 'new' ) : '';
		}
		return '' !== $url ? array(
			'url'  => $url,
			'text' => __( 'Open a Lost Fish case', 'fishotel-misc-plugin' ),
		) : null;
	}

	/**
	 * Lost Fish's address as the tests give it (null: read it).
	 *
	 * @var string|null
	 */
	public static $lost_fish_url = null;

	/**
	 * The product's "Stock changes" box (the notes of a fish recorded as
	 * lost) while the Invoices section — whose box shows the same notes —
	 * is not running.
	 *
	 * @param mixed $post The product.
	 */
	public static function stock_notes_box( $post = null ) {
		if ( class_exists( '\\FisHotel\\Misc\\Sections\\Invoices\\Relist_Site', false ) ) {
			return; // That box shows them.
		}
		$id = is_object( $post ) ? (int) $post->ID : 0;
		if ( $id <= 0 || ! current_user_can( Clean_Room::CAPABILITY ) ) {
			return;
		}
		$notes = get_post_meta( $id, Loss_Stock::NOTES_META, true );
		if ( ! is_array( $notes ) || ! $notes ) {
			return;
		}
		add_meta_box( 'fh-stock-notes', __( 'Stock changes', 'fishotel-misc-plugin' ), array( self::class, 'render_stock_notes_box' ), 'product', 'side', 'default' );
	}

	/**
	 * The box itself.
	 *
	 * @param mixed $post The product.
	 */
	public static function render_stock_notes_box( $post = null ) {
		$id    = is_object( $post ) ? (int) $post->ID : 0;
		$notes = $id > 0 ? get_post_meta( $id, Loss_Stock::NOTES_META, true ) : array();
		echo '<ul class="fh-stock-notes">';
		foreach ( is_array( $notes ) ? $notes : array() as $note ) {
			if ( is_array( $note ) && '' !== (string) ( $note['text'] ?? '' ) ) {
				echo '<li>' . esc_html( (string) $note['text'] ) . '</li>';
			}
		}
		echo '</ul><p class="description">' . esc_html( Loss_Stock::box_words() ) . '</p>';
	}

	/**
	 * Move… of a Fish groups row (the testable half of ajax_stay()'s
	 * "move"): the whole group, or a part of it (0.46.46). Fewer fish than
	 * are alive is a split, the tank screen's own (Front_Desk::move_part():
	 * the same rows, the same guard for held fish, one Undo in History).
	 *
	 * The box sends what its page showed (`seen_live`, `seen_tank`): when
	 * the group has changed since (another phone, a second press that came
	 * late), nothing is written, the answer says what is there now, and
	 * `now` carries it. A request without `qty` moves the whole group.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The group.
	 * @param array  $raw      to_tank, qty, reason, seen_live, seen_tank.
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @return array{ok: bool, message: string, error: string, now: array{live: int, tank: int}, field: string} field: 'qty' when the number is what is wrong.
	 */
	public static function stay_move( $store, array $stay, array $raw, array $base, $today, array $settings ) {
		$lock = 'move-' . (int) $stay['id'];
		$held = $store->lock( $lock ); // Null: this database has no locks.
		if ( false === $held ) {
			return array(
				'ok'      => false,
				'message' => '',
				'error'   => __( 'This group is being moved right now. Reload the page and look again.', 'fishotel-misc-plugin' ),
				'now'     => self::stay_now( $stay ),
				'field'   => '',
			);
		}
		try {
			$now = $store->stay( (int) $stay['id'], $today, $settings ); // Read again: nobody else moves it from here on.
			return self::stay_move_now( $store, $now ? $now : $stay, $raw, $base, $today, $settings );
		} finally {
			if ( $held ) {
				$store->unlock( $lock );
			}
		}
	}

	/**
	 * How many of a group are alive, and where (the Move box's `now`).
	 *
	 * @param array $stay The group.
	 * @return array{live: int, tank: int} tank 0: in no tank.
	 */
	private static function stay_now( array $stay ) {
		return array(
			'live' => (int) $stay['qty_live'],
			'tank' => (int) ( $stay['tank_number'] ?? 0 ),
		);
	}

	/**
	 * stay_move(), with the group as it is now.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The group.
	 * @param array  $raw      See stay_move().
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @return array See stay_move().
	 */
	private static function stay_move_now( $store, array $stay, array $raw, array $base, $today, array $settings ) {
		$now    = self::stay_now( $stay );
		$live   = $now['live'];
		$out    = array(
			'ok'      => false,
			'message' => '',
			'error'   => '',
			'now'     => $now,
			'field'   => '',
		);
		$number = static function ( $key ) use ( $raw ) {
			$text = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( (string) $raw[ $key ] ) : '';
			return preg_match( '/^\d{1,6}$/', $text ) ? (int) $text : null;
		};

		if ( 'closed' === (string) $stay['status'] || $live < 1 ) {
			$out['error'] = __( 'That group is closed.', 'fishotel-misc-plugin' );
			return $out;
		}
		$seen_live = $number( 'seen_live' );
		if ( null !== $seen_live && $seen_live !== $live ) {
			$out['field'] = 'qty';
			/* translators: 1: fish alive now, 2: fish alive when the page was loaded */
			$out['error'] = sprintf( __( 'Nothing was moved: there are %1$d now, not %2$d. Look again, then press Move.', 'fishotel-misc-plugin' ), $live, $seen_live );
			return $out;
		}
		$seen_tank = $number( 'seen_tank' );
		if ( null !== $seen_tank && $seen_tank !== $now['tank'] ) {
			$out['error'] = $now['tank'] > 0
				/* translators: %d: the tank the group stands in now */
				? sprintf( __( 'Nothing was moved: these fish are in Tank %d now. Look again, then press Move.', 'fishotel-misc-plugin' ), $now['tank'] )
				: __( 'Nothing was moved: these fish are in no tank now. Look again, then press Move.', 'fishotel-misc-plugin' );
			return $out;
		}

		$to = $store->tank_by_number( isset( $raw['to_tank'] ) ? absint( $raw['to_tank'] ) : 0 );
		if ( ! $to || 'offline' === $to['status'] || 'offline' === (string) $to['building']['status'] ) {
			$out['error'] = __( 'Which tank? That number is not in the layout.', 'fishotel-misc-plugin' );
			return $out;
		}
		if ( (int) $to['id'] === (int) $stay['tank_id'] ) {
			$out['error'] = __( 'The group is already in that tank.', 'fishotel-misc-plugin' );
			return $out;
		}
		$out['error'] = Temp_Tanks::destination_error( $to ); // A slot with nothing set up takes no fish.
		if ( '' !== $out['error'] ) {
			return $out;
		}

		$qty = isset( $raw['qty'] ) ? $number( 'qty' ) : $live;
		if ( null === $qty || $qty < 1 || $qty > $live ) {
			$out['field'] = 'qty';
			/* translators: %d: fish alive in the group */
			$out['error'] = sprintf( __( 'How many? 1 to %d.', 'fishotel-misc-plugin' ), $live );
			return $out;
		}
		$reason = isset( $raw['reason'] ) && is_scalar( $raw['reason'] ) ? sanitize_key( str_replace( ' ', '_', trim( (string) $raw['reason'] ) ) ) : '';
		$reason = in_array( $reason, Front_Desk::MOVE_REASONS, true ) ? $reason : '';

		if ( $qty < $live ) {
			$split = Front_Desk::move_part(
				array(
					'store'    => $store,
					'settings' => $settings,
					'today'    => (string) $today,
					'base'     => array(
						'actor_id' => (int) ( $base['actor_id'] ?? 0 ),
						'source'   => (string) ( $base['source'] ?? 'manual' ),
					),
				),
				$stay,
				$qty,
				$to,
				$reason
			);
			if ( '' !== $split['error'] ) {
				$out['error'] = $split['error'];
				$out['field'] = 'qty';
				return $out;
			}
			$out['ok']      = true;
			$left           = $live - $qty;
			$out['message'] = $now['tank'] > 0
				/* translators: 1: fish moved, 2: the fish, 3: the tank they went to, 4: fish that stayed, 5: the tank they stayed in */
				? sprintf( _n( '%1$d × %2$s moved to Tank %3$d. %4$d stays in Tank %5$d.', '%1$d × %2$s moved to Tank %3$d. %4$d stay in Tank %5$d.', $left, 'fishotel-misc-plugin' ), $qty, (string) $stay['species'], (int) $to['number'], $left, $now['tank'] )
				/* translators: 1: fish moved, 2: the fish, 3: the tank they went to, 4: fish that stayed */
				: sprintf( _n( '%1$d × %2$s moved to Tank %3$d. %4$d stays.', '%1$d × %2$s moved to Tank %3$d. %4$d stay.', $left, 'fishotel-misc-plugin' ), $qty, (string) $stay['species'], (int) $to['number'], $left );
			$moved          = $store->stay( $split['stay_id'], $today, $settings );
			if ( empty( $stay['cleared_date'] ) && ! empty( $moved['cleared_date'] ) ) {
				$out['message'] .= ' ' . _n( 'The fish that moved finished QT today: it is out of quarantine.', 'The fish that moved finished QT today: they are out of quarantine.', $qty, 'fishotel-misc-plugin' );
			}
			return $out;
		}

		$written = $store->record_event(
			(int) $stay['id'],
			array_merge(
				$base,
				array(
					'type'         => 'move',
					'from_tank_id' => $stay['tank_id'],
					'to_tank_id'   => (int) $to['id'],
					'note'         => $reason,
				)
			),
			$today,
			$settings
		);
		$out['ok']      = (bool) $written;
		$out['message'] = $live > 1
			/* translators: 1: fish moved, 2: the fish, 3: the tank they went to */
			? sprintf( __( 'All %1$d × %2$s moved to Tank %3$d.', 'fishotel-misc-plugin' ), $live, (string) $stay['species'], (int) $to['number'] )
			/* translators: 1: the fish, 2: the tank it went to */
			: sprintf( __( '%1$s moved to Tank %2$d.', 'fishotel-misc-plugin' ), (string) $stay['species'], (int) $to['number'] );
		if ( $written && empty( $stay['cleared_date'] ) && ! empty( $written['state']['cleared_date'] ) ) {
			// Into a clean tank — the Clean Room or a clean temporary tank: say what the move did.
			$out['message'] .= ' ' . __( 'The group finished QT today: it is out of quarantine.', 'fishotel-misc-plugin' );
		}
		return $out;
	}

	/**
	 * The History tab's Undo of one entry: refused when already undone or
	 * when undoing it alone would leave fish nowhere; else the compensating
	 * entry, and — for a loss that took stock from the shop — what it took,
	 * back (Loss_Stock::after_undo(): never more than the tanks can cover).
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The group (with its events).
	 * @param array  $event    The entry.
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site day.
	 * @param array  $settings Settings.
	 * @return array{ok: mixed, message: string, error: string, flash: bool}
	 */
	public static function stay_undo( $store, array $stay, array $event, array $base, $today, array $settings ) {
		$out = array(
			'ok'      => false,
			'message' => '',
			'error'   => '',
			'flash'   => false,
		);
		if ( Tie::is_note( $event['note'] ?? '' ) ) {
			$undone = Tie::undo( $store, $stay, $event, $base, $today, $settings ); // A tie to a fish order: its own Undo.
			if ( $undone['ok'] ) {
				$undone['flash'] = true; // What came back, said on the page after the reload.
			}
			return $undone;
		}
		if ( Tie::member_of( $event['note'] ?? '' ) > 0 ) {
			$head         = Tie::member_head( $event['note'] );
			$out['error'] = $head > 0
				/* translators: %d: group id */
				? sprintf( __( 'This group was tied to the fish order together with group #%1$d: undo the tie on the History entry of group #%1$d.', 'fishotel-misc-plugin' ), $head )
				: __( 'This group was tied to the fish order together with the group it was split off: undo the tie on that group\'s History entry.', 'fishotel-misc-plugin' );
			return $out;
		}
		if ( Replay::is_undone( (array) ( $stay['events'] ?? array() ), (int) $event['id'] ) ) {
			$out['error'] = __( 'Already undone.', 'fishotel-misc-plugin' );
			return $out;
		}
		if ( in_array( (int) $event['id'], Qt_Start::superseded_ids( array_map( static function ( $e ) use ( $stay ) { return array_merge( array( 'stay_id' => (int) $stay['id'] ), (array) $e ); }, (array) ( $stay['events'] ?? array() ) ) ), true ) ) {
			$out['error'] = __( 'A later QT start entry replaced this one (its Undo, or a new day). Undo the latest one, or set the QT start again.', 'fishotel-misc-plugin' );
			return $out;
		}
		// A row of a split: the whole split, the same way as the tank screen's Undo (0.46.37).
		$split = self::split_of( $store, $stay, $event, $today, $settings );
		if ( $split ) {
			return self::split_undo( $store, $split, $base, $today, $settings );
		}
		// A bag's arrival with the splits it made: the whole bag (a split it made is never taken back alone).
		if ( 'arrival' === (string) ( $event['type'] ?? '' ) ) {
			$bag = self::bag_undo( $store, $stay, $event, $base, $today, $settings );
			if ( null !== $bag ) {
				return $bag;
			}
		}
		$refused = self::undo_refusal( $stay, $event );
		if ( '' === $refused && 'count' === (string) ( $event['type'] ?? '' ) ) {
			$refused = Front_Desk::count_undo_refusal( $store, $stay, $event, $today ); // The tank screen's own rule.
		}
		if ( '' !== $refused ) {
			$out['error'] = $refused;
			return $out;
		}
		$ok = $store->undo_event( $stay, $event, $base, $today, $settings );
		if ( null === $ok ) {
			$out['error'] = __( 'Nothing to undo there.', 'fishotel-misc-plugin' );
			return $out;
		}
		$out['ok']      = $ok;
		$out['message'] = __( 'Undone. The history keeps both the entry and its undo.', 'fishotel-misc-plugin' );
		$out['flash']   = (bool) $ok; // Said on the reloaded page: the History tab has no line of its own for it.
		if ( $ok ) {
			$given = Loss_Stock::after_undo( $store, $settings, $event, $today, (int) ( $base['actor_id'] ?? 0 ) );
			if ( '' !== $given ) {
				$out['message'] .= ' ' . Loss_Stock::sentence( $given );
			}
		}
		return $out;
	}

	/**
	 * The split a History row belongs to (0.46.37), or null: the first
	 * group's "N split off A → B" (a move noted "split to #<sister>"), or
	 * the split-off group's arrival ("split from #<first>") or its move.
	 * Its three rows, oldest first, with both groups.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The group the row is on (with its events).
	 * @param array  $event    The row.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{first: array, sister: array, move: array, ids: int[]}|null
	 */
	public static function split_of( $store, array $stay, array $event, $today, array $settings ) {
		$type = (string) ( $event['type'] ?? '' );
		if ( ! in_array( $type, array( 'move', 'arrival' ), true ) || 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) ) {
			return null;
		}
		$sister_id = Unpack::split_sister( $event );
		if ( $sister_id > 0 ) {
			$first  = $stay;
			$move   = $event;
			$sister = $store->stay( $sister_id, $today, $settings );
			if ( ! $sister ) {
				return null;
			}
		} else {
			// A row of the split-off group: its arrival names the group it was split off.
			$first_id = Replay::split_from( (array) ( $stay['events'] ?? array() ) );
			$first    = $first_id > 0 ? $store->stay( $first_id, $today, $settings ) : null;
			if ( ! $first ) {
				return null;
			}
			$sister = $stay;
			$move   = null;
			foreach ( (array) ( $first['events'] ?? array() ) as $row ) {
				if ( (int) $sister['id'] === Unpack::split_sister( $row ) ) {
					$move = $row;
				}
			}
			if ( ! $move ) {
				return null;
			}
		}
		$rows = Unpack::split_off_rows( (array) ( $sister['events'] ?? array() ), (int) $first['id'] );
		if ( ! $rows ) {
			return null;
		}
		$ids = array( (int) $move['id'], (int) $rows['arrival']['id'], (int) $rows['move']['id'] );
		if ( $sister_id <= 0 && ! in_array( (int) ( $event['id'] ?? 0 ), array_slice( $ids, 1 ), true ) ) {
			return null; // Another arrival or move of the split-off group: an ordinary row.
		}
		return array(
			'first'  => $first,
			'sister' => $sister,
			'move'   => $move,
			'ids'    => $ids,
		);
	}

	/**
	 * History's Undo of a row of a split (0.46.37): the whole split — its
	 * three rows — through the tank screen's own Undo
	 * (Front_Desk::undo_ids()), which refuses, writing nothing, while the
	 * split-off group has changed since. A split a phone bag made is the
	 * bag's: refused, saying to undo the bag. A split that an Undo of
	 * one row left half done (History until 0.46.37) has the rest taken
	 * back.
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $split    split_of().
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{ok: mixed, message: string, error: string, flash: bool}
	 */
	public static function split_undo( $store, array $split, array $base, $today, array $settings ) {
		$out   = array(
			'ok'      => false,
			'message' => '',
			'error'   => '',
			'flash'   => false,
		);
		$from  = (int) ( $split['first']['tank_number'] ?? 0 );
		$to    = (int) ( $split['sister']['tank_number'] ?? 0 );
		$first = (array) ( $split['first']['events'] ?? array() );
		if ( Unpack::bag_of_split( $first, (int) $split['move']['id'] ) > 0 ) {
			$tank         = $store->tank( (int) ( $split['move']['to_tank_id'] ?? 0 ) );
			$bag_tank     = $store->tank( (int) ( $split['move']['from_tank_id'] ?? 0 ) );
			$out['error'] = Unpack::bag_split_text( (int) ( $bag_tank['number'] ?? $from ), (int) ( $tank['number'] ?? $to ) );
			return $out;
		}
		$standing = 0;
		foreach ( $split['ids'] as $id ) {
			$events = (int) $id === (int) $split['move']['id'] ? $first : (array) ( $split['sister']['events'] ?? array() );
			if ( ! Replay::is_undone( $events, (int) $id ) ) {
				$standing++;
			}
		}
		if ( 0 === $standing ) {
			$out['error'] = __( 'Already undone.', 'fishotel-misc-plugin' );
			return $out;
		}
		$qty  = abs( (int) ( $split['move']['qty'] ?? 0 ) );
		$done = Front_Desk::undo_ids(
			array(
				'store'    => $store,
				'settings' => $settings,
				'today'    => (string) $today,
				'base'     => $base,
			),
			array_reverse( $split['ids'] ), // Newest first, as the tank screen sends them.
			false
		);
		if ( ! empty( $done['error'] ) ) {
			$out['error'] = (string) $done['error'];
			return $out;
		}
		$out['ok']      = true;
		$out['flash']   = true; // Said on the reloaded page.
		$out['message'] = $from > 0
			/* translators: 1: fish, 2: species, 3: the split-off tank, 4: the first group's tank */
			? sprintf( __( 'Undone: the whole split. %1$d × %2$s back from Tank %3$d to the group in Tank %4$d. The history keeps every entry and its undo.', 'fishotel-misc-plugin' ), $qty, (string) ( $split['first']['species'] ?? '' ), $to, $from )
			/* translators: 1: fish, 2: species, 3: the split-off tank (the first group stands in no tank) */
			: sprintf( __( 'Undone: the whole split. %1$d × %2$s back from Tank %3$d to the group. The history keeps every entry and its undo.', 'fishotel-misc-plugin' ), $qty, (string) ( $split['first']['species'] ?? '' ), $to );
		return $out;
	}

	/**
	 * History's Undo of a bag's arrival that made splits (0.46.37): the
	 * whole bag — its standing splits, then the arrival — through the
	 * phone's own Undo (Front_Desk::undo_ids()), every refusal checked
	 * before anything is written. Null when the arrival made no split that
	 * still stands (the ordinary row Undo follows).
	 *
	 * @param object $store    Store or stand-in.
	 * @param array  $stay     The bag's group (with its events).
	 * @param array  $event    The arrival.
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array|null
	 */
	public static function bag_undo( $store, array $stay, array $event, array $base, $today, array $settings ) {
		$events = (array) ( $stay['events'] ?? array() );
		$ids    = array();
		$tanks  = array();
		foreach ( Unpack::bag_splits( $events, (int) ( $event['id'] ?? 0 ) ) as $move ) {
			if ( Replay::is_undone( $events, (int) $move['id'] ) ) {
				continue;
			}
			$split = self::split_of( $store, $stay, $move, $today, $settings );
			if ( ! $split ) {
				continue;
			}
			$ids     = array_merge( array_reverse( $split['ids'] ), $ids ); // Newest first.
			$tanks[] = (int) ( $split['sister']['tank_number'] ?? 0 );
		}
		if ( ! $ids ) {
			return null;
		}
		$ids[] = (int) $event['id'];
		$done  = Front_Desk::undo_ids(
			array(
				'store'    => $store,
				'settings' => $settings,
				'today'    => (string) $today,
				'base'     => $base,
			),
			$ids,
			false
		);
		$out   = array(
			'ok'      => false,
			'message' => '',
			'error'   => '',
			'flash'   => false,
		);
		if ( ! empty( $done['error'] ) ) {
			$out['error'] = (string) $done['error'];
			return $out;
		}
		$out['ok']      = true;
		$out['flash']   = true; // Said on the reloaded page.
		$out['message'] = sprintf(
			/* translators: 1: fish, 2: species, 3: tanks */
			__( 'Undone: the bag of %1$d × %2$s, with its split into %3$s. The history keeps every entry and its undo.', 'fishotel-misc-plugin' ),
			abs( (int) ( $event['qty'] ?? 0 ) ),
			(string) ( $stay['species'] ?? '' ),
			implode(
				', ',
				array_map(
					static function ( $n ) {
						return 'Tank ' . (int) $n;
					},
					array_unique( $tanks )
				)
			)
		);
		return $out;
	}

	/**
	 * Why the Stays tab's Undo refuses an event — '' when it does not.
	 * The phone's rule (Front_Desk::act_undo()), kept here too: an arrival
	 * whose group was split on into other tanks is not taken back on its
	 * own — the fish that moved on would be left standing as stays of a
	 * line that never arrived. The splits are undone first.
	 *
	 * @param array $stay  The stay, with its events.
	 * @param array $event The event to undo.
	 * @return string
	 */
	public static function undo_refusal( array $stay, array $event ) {
		if ( 'arrival' === (string) ( $event['type'] ?? '' ) && Unpack::arrival_undo_blocked( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ) ) ) {
			return Unpack::split_on_text();
		}
		if ( 'arrival' === (string) ( $event['type'] ?? '' ) && Unpack::arrival_undo_short( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ), (int) ( $stay['qty_live'] ?? 0 ) ) ) {
			// Fewer fish because a count lowered them: the count's words, and its Undo is the way out.
			return Unpack::counted_since( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ) ) ? Unpack::undo_counted_text() : Unpack::undo_short_text();
		}
		if ( 'arrival' === (string) ( $event['type'] ?? '' ) && Unpack::arrival_undo_counted( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ) ) ) {
			return Unpack::undo_counted_text();
		}
		if ( 'arrival' === (string) ( $event['type'] ?? '' ) && Unpack::arrival_undo_taken( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ) ) ) {
			return Unpack::undo_taken_text(); // A loss, dead row, sale or shipment after it still stands (fix round 7).
		}
		if ( in_array( (string) ( $event['type'] ?? '' ), array( 'loss', 'sold' ), true ) && 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && Unpack::counted_since( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ) ) ) {
			return Unpack::loss_counted_text();
		}
		$later = 'move' === (string) ( $event['type'] ?? '' ) && 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) ? Unpack::moved_on_since( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ) ) : null;
		if ( $later ) {
			return Unpack::moved_on_text( (int) ( $later['to_tank_number'] ?? 0 ) );
		}
		if ( 'count' === (string) ( $event['type'] ?? '' ) && 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && Replay::count_replaced( (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ) ) ) {
			return Unpack::count_replaced_text();
		}
		if ( 'count' === (string) ( $event['type'] ?? '' ) && 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) && Replay::count_undo_short( $stay, (array) ( $stay['events'] ?? array() ), (int) ( $event['id'] ?? 0 ), '' ) ) {
			return Unpack::count_short_text();
		}
		return '';
	}

	/**
	 * AJAX: the Stays tab's "Add fish already here" — the same act as the
	 * phone's sheet (Front_Desk::perform( 'existing' )), for the tank the
	 * form names. The Board's nonce and the Front Desk's capability.
	 */
	public function ajax_existing() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'fishotel-misc-plugin' ) ), 403 );
		}

		check_ajax_referer( self::NONCE_AJAX, 'nonce' );

		if ( ! Store::tables_exist() ) {
			wp_send_json_error( array( 'message' => __( 'The Systems tables are missing — deactivate and reactivate the plugin.', 'fishotel-misc-plugin' ) ), 500 );
		}
		if ( ! Store::schema_current() ) {
			wp_send_json_error( array( 'message' => __( 'The Systems tables are being upgraded — reload the page and try again.', 'fishotel-misc-plugin' ) ), 503 );
		}

		$raw    = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$result = self::add_existing( new Store(), is_array( $raw ) ? $raw : array(), (int) get_current_user_id(), Clean_Room::today(), Settings::get() );
		if ( ! empty( $result['error'] ) ) {
			wp_send_json_error( array( 'message' => (string) $result['error'] ), 400 );
		}

		wp_send_json_success( array( 'message' => (string) $result['message'] ) );
	}

	/**
	 * The testable half of ajax_existing(): the tank by its number (one
	 * that is in the layout and not offline), then the phone's own act.
	 *
	 * @param object $store    Store (or the tests' stand-in).
	 * @param array  $raw      Unslashed payload: tank, species, product_id, unknown, qty, size,
	 *                         arrived, cleared, supplier, origin.
	 * @param int    $actor_id Who.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array message, event_ids, stay_id — or error.
	 */
	public static function add_existing( $store, array $raw, $actor_id, $today, array $settings ) {
		$number = isset( $raw['tank'] ) && is_scalar( $raw['tank'] ) ? absint( $raw['tank'] ) : 0;
		$tank   = $number > 0 ? $store->tank_by_number( $number ) : null;
		if ( ! $tank || 'offline' === (string) $tank['status'] ) {
			return array( 'error' => __( 'Which tank? That number is not in the layout.', 'fishotel-misc-plugin' ) );
		}

		return Front_Desk::perform(
			'existing',
			array(
				'store'    => $store,
				'settings' => $settings,
				'today'    => (string) $today,
				'tank'     => $tank,
				'base'     => array(
					'actor_id' => (int) $actor_id,
					'source'   => 'manual',
				),
			),
			$raw
		);
	}

	/**
	 * The tanks the Stays tab's "Add fish already here" offers (pure):
	 * every tank that holds fish — active, in a building that is not
	 * offline, a Spa or Clean Room tank or a temporary tank that is set
	 * up — with the area it behaves as (the form asks "Cleared on" by it).
	 *
	 * @param array[] $tanks Hydrated tanks (Store::tanks(), setups attached).
	 * @return array[] number, label, area (clean|spa).
	 */
	public static function existing_tanks( array $tanks ) {
		$out = array();
		foreach ( $tanks as $tank ) {
			$area = Temp_Tanks::effective_area( $tank );
			if ( 'offline' === (string) ( $tank['status'] ?? '' ) || 'offline' === (string) ( $tank['building']['status'] ?? '' ) || ! in_array( $area, array( 'clean', 'spa' ), true ) ) {
				continue;
			}
			$out[] = array(
				'number' => (int) $tank['number'],
				'label'  => Layout::is_slot( $tank ) ? Layout::tank_label( $tank ) . ' · ' . Temp_Tanks::kind_label( (string) ( $tank['setup']['kind'] ?? '' ) ) : (int) $tank['number'] . ' · ' . Layout::area_label( $area ),
				'area'   => $area,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['number'] <=> $b['number'];
			}
		);
		return $out;
	}

	/**
	 * The Stays tab's Edit — the testable half of ajax_stay()'s "fields":
	 * the supplier, the order ref, the landed cost, the product link (which
	 * must exist), the species, the size (size_slug: one of the standard
	 * sizes, the stay's own stored size, or empty for none — anything else
	 * is refused) and the check-in date (a "checkin:" note event, never in
	 * the future). Nothing is written when anything is refused.
	 *
	 * A changed species or size is a correction of the fish and goes the
	 * way "Identify…" does (Identify::stay()): the stay's order line
	 * follows, keeps what the label said, and a renamed fish gets its note
	 * event; a name typed with a leading "??" marks the fish unknown. The
	 * product link is exactly the Product ID typed here.
	 *
	 * A Stays tab loaded before the fish was corrected elsewhere (the
	 * phone, the order page, another tab) still holds the old fish: the
	 * row posts the token it was rendered with (seen, Identify::seen()),
	 * and when the stay is no longer that, its species, size and product
	 * are not the form's to write back — they stay as corrected and the
	 * other fields are saved. When the fish was also changed on that stale
	 * row, nothing is saved and the reply asks for a reload.
	 *
	 * @param object $store    Store (or the tests' stand-in).
	 * @param array  $stay     The hydrated stay.
	 * @param array  $raw      Unslashed payload: supplier, order_ref, landed_cost, product_id, species,
	 *                         size_slug, checkin_date, seen.
	 * @param array  $base     actor_id, source, event_at.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{ok: bool, status: int, message: string, kept?: bool} kept: the fish was left as
	 *                         corrected elsewhere.
	 */
	public static function edit_stay_fields( $store, array $stay, array $raw, array $base, $today, array $settings ) {
		$stay_id = (int) ( $stay['id'] ?? 0 );
		$refuse  = static function ( $message, $status = 400 ) {
			return array(
				'ok'      => false,
				'status'  => (int) $status,
				'message' => (string) $message,
			);
		};

		$fields = array(
			'supplier'    => isset( $raw['supplier'] ) ? sanitize_text_field( (string) $raw['supplier'] ) : '',
			'order_ref'   => isset( $raw['order_ref'] ) ? sanitize_text_field( (string) $raw['order_ref'] ) : '',
			'landed_cost' => isset( $raw['landed_cost'] ) && '' !== trim( (string) $raw['landed_cost'] ) ? (float) $raw['landed_cost'] : null,
			'product_id'  => isset( $raw['product_id'] ) ? absint( $raw['product_id'] ) : 0,
		);

		// The fish was corrected elsewhere after this row was rendered: what the form holds of it is old.
		$stale = Identify::is_stale( $raw['seen'] ?? null, $stay );
		if ( $stale ) {
			$typed = isset( $raw['species'] ) && is_scalar( $raw['species'] ) && '' !== trim( (string) $raw['species'] ) ? sanitize_text_field( (string) $raw['species'] ) : (string) $stay['species'];
			$form  = array(
				'species'    => $typed,
				'needs_id'   => Identify::is_unknown_name( $typed ),
				'size_slug'  => isset( $raw['size_slug'] ) && is_scalar( $raw['size_slug'] ) ? trim( (string) $raw['size_slug'] ) : '',
				'product_id' => $fields['product_id'],
			);
			if ( Identify::seen( $form ) !== (string) $raw['seen'] ) {
				/* translators: %s: the fish the stay is now */
				return $refuse( sprintf( __( 'This fish was corrected after this page was loaded (it is now %s). Nothing was saved: reload the page, then make your change.', 'fishotel-misc-plugin' ), (string) $stay['species'] ), 409 );
			}
			unset( $raw['species'], $raw['size_slug'], $fields['product_id'] );
		}

		if ( ! $stale && $fields['product_id'] > 0 && '' === $store->product_title( $fields['product_id'] ) ) {
			return $refuse( __( 'No product has that ID.', 'fishotel-misc-plugin' ) );
		}
		if ( isset( $raw['species'] ) && '' !== trim( (string) $raw['species'] ) ) {
			$fields['species'] = sanitize_text_field( (string) $raw['species'] );
		}
		if ( array_key_exists( 'size_slug', $raw ) ) {
			$slug   = is_scalar( $raw['size_slug'] ) && ! is_bool( $raw['size_slug'] ) ? trim( (string) $raw['size_slug'] ) : '';
			$picked = Sizes::pick( $slug, '' !== $slug ? Sizes::standard( $store, $settings )['sizes'] : array(), $stay );
			if ( ! $picked['ok'] ) {
				return $refuse( __( 'That size is not in the list of sizes (Settings → Sizes).', 'fishotel-misc-plugin' ) );
			}
			$fields['size_slug']  = $picked['slug'];
			$fields['size_label'] = $picked['label'];
		}
		$checkin = isset( $raw['checkin_date'] ) ? Dates::field( sanitize_text_field( (string) $raw['checkin_date'] ) ) : ''; // A year typed as "26" (0026) is 2026.
		if ( '' !== $checkin && ! Replay::is_date( $checkin ) ) {
			return $refuse( __( 'The Received day is not a date.', 'fishotel-misc-plugin' ) );
		}
		if ( '' !== $checkin && $checkin !== (string) ( $stay['checkin_date'] ?? '' ) && ! Dates::in_years( $checkin ) ) {
			return $refuse( Dates::why_not( $checkin ) ); // A new check-in in the year 1126: refused by name.
		}
		if ( '' !== $checkin && strcmp( $checkin, (string) $today ) > 0 ) {
			return $refuse( __( 'The Received day cannot be in the future.', 'fishotel-misc-plugin' ) );
		}
		// The QT start (0.46.36; empty = the Received day): only when the form carries it, checked before anything is written.
		$qt_typed = null;
		if ( array_key_exists( 'qt_start_date', $raw ) && is_scalar( $raw['qt_start_date'] ) ) {
			$qt_typed   = Dates::field( sanitize_text_field( (string) $raw['qt_start_date'] ) );
			$qt_checkin = '' !== $checkin ? $checkin : (string) ( $stay['checkin_date'] ?? '' );
			$qt_check   = Replay::qt_start_check( $qt_typed, $stay['qt_start_override'] ?? null, $qt_checkin, $today, (string) ( $stay['status'] ?? 'in_qt' ) );
			if ( 'same' === $qt_check || ( 'finished' === $qt_check && Replay::qt_start_value( $qt_typed, $qt_checkin ) === (string) ( $stay['qt_start_override'] ?? '' ) ) ) {
				$qt_typed = null; // Nothing to write.
			} elseif ( 'ok' !== $qt_check ) {
				return $refuse( Qt_Start::refusal( $qt_check, $qt_checkin ) );
			} elseif ( ! Qt_Start::ready() ) {
				return $refuse( Qt_Start::updating_text(), 503 );
			}
		}

		// Who the fish is: a changed name or size is one correction — the order line follows.
		$extra   = '';
		$name    = isset( $fields['species'] ) ? (string) $fields['species'] : (string) $stay['species'];
		$resized = array_key_exists( 'size_slug', $fields ) && (string) $fields['size_slug'] !== (string) ( $stay['size_slug'] ?? '' );
		if ( $name !== (string) $stay['species'] || $resized ) {
			$fish = Identify::fish_from( $store, array( 'species' => $name ), $settings, $stay );
			if ( ! empty( $fish['error'] ) ) {
				return $refuse( (string) $fish['error'] );
			}
			if ( ! $fish['unknown'] ) {
				// Edit is exact: the name as typed, the product as typed.
				$fish['name']       = $name;
				$fish['product_id'] = $fields['product_id'] > 0 ? (int) $fields['product_id'] : null;
			}
			if ( array_key_exists( 'size_slug', $fields ) ) {
				$fish['size_slug']  = $fields['size_slug'];
				$fish['size_label'] = $fields['size_label'];
			}
			$done = Identify::stay(
				$store,
				$stay,
				$fish,
				array(
					'today'    => $today,
					'settings' => $settings,
					'actor_id' => (int) ( $base['actor_id'] ?? 0 ),
					'source'   => (string) ( $base['source'] ?? 'manual' ),
				)
			);
			if ( ! $done['ok'] ) {
				return $refuse( (string) $done['error'], 500 );
			}
			$extra = (string) $done['message'];
			unset( $fields['species'], $fields['size_slug'], $fields['size_label'], $fields['product_id'] );
		}

		$ok = $store->update_stay_fields( $stay_id, $fields );
		if ( '' !== $checkin && $checkin !== (string) $stay['checkin_date'] ) {
			// The check-in date is history, not identity: a note event the Replay honours.
			$ok = $store->record_event( $stay_id, array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . $checkin ) ), $today, $settings ) && $ok;
		}
		if ( null !== $qt_typed ) {
			$qt_checkin = '' !== $checkin ? $checkin : (string) ( $stay['checkin_date'] ?? '' );
			$ok         = $store->record_event( $stay_id, array_merge( $base, array( 'type' => 'note', 'note' => Replay::NOTE_QT_START . Replay::qt_start_value( $qt_typed, $qt_checkin ) ) ), $today, $settings ) && $ok;
		}
		if ( ! $ok ) {
			return $refuse( __( 'That could not be saved. Try again.', 'fishotel-misc-plugin' ), 500 );
		}

		if ( $stale ) {
			/* translators: %s: the fish the stay is now */
			$extra = sprintf( __( 'Its fish was corrected after this page was loaded and stays %s', 'fishotel-misc-plugin' ), (string) $stay['species'] );
		}

		return array(
			'ok'      => true,
			'status'  => 200,
			'message' => __( 'Saved.', 'fishotel-misc-plugin' ) . ( '' !== $extra ? ' ' . $extra . '.' : '' ),
			'kept'    => $stale,
		);
	}

	/**
	 * The Stays tab's "Identify…" / "Correct fish…" — the testable half of
	 * ajax_stay()'s "identify": the real fish (a product, a species-list
	 * fish, a typed name, or still unknown with a description) and its
	 * size, read by Identify::fish_from(); the stay and its fish order
	 * line are corrected together (Identify::stay()). Nothing is written
	 * when the fish or the size is refused.
	 *
	 * @param object $store    Store (or the tests' stand-in).
	 * @param array  $stay     The hydrated stay.
	 * @param array  $raw      Unslashed payload: species, product_id, unknown, size.
	 * @param array  $base     actor_id, source.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array{ok: bool, status: int, message: string, result: array}
	 */
	public static function identify_stay( $store, array $stay, array $raw, array $base, $today, array $settings ) {
		$fish = Identify::fish_from( $store, $raw, $settings, $stay );
		if ( ! empty( $fish['error'] ) ) {
			return array(
				'ok'      => false,
				'status'  => 400,
				'message' => (string) $fish['error'],
				'result'  => array(),
			);
		}

		$done = Identify::stay(
			$store,
			$stay,
			$fish,
			array(
				'today'    => $today,
				'settings' => $settings,
				'actor_id' => (int) ( $base['actor_id'] ?? 0 ),
				'source'   => (string) ( $base['source'] ?? 'manual' ),
			)
		);
		if ( ! $done['ok'] ) {
			return array(
				'ok'      => false,
				'status'  => 500,
				'message' => (string) $done['error'],
				'result'  => $done,
			);
		}

		return array(
			'ok'      => true,
			'status'  => 200,
			'message' => '' !== $done['message'] ? $done['message'] . '.' : ( $done['changed'] ? __( 'Saved.', 'fishotel-misc-plugin' ) : __( 'Nothing changed.', 'fishotel-misc-plugin' ) ),
			'result'  => $done,
		);
	}

	/**
	 * AJAX: set the product's Coming Soon release moment to a stay's
	 * effective sale date (RELEASE_TIME, site zone). The product must
	 * exist; a stay never assumes one does. Nothing here runs on its own:
	 * stock, visibility and purchasability stay manual.
	 */
	public function ajax_release() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'fishotel-misc-plugin' ) ), 403 );
		}

		check_ajax_referer( self::NONCE_AJAX, 'nonce' );

		$stay_id  = isset( $_POST['stay_id'] ) ? absint( wp_unslash( $_POST['stay_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
		$store    = new Store();
		$settings = Settings::get();
		$today    = Clean_Room::today();
		$stay     = $store->stay( $stay_id, $today, $settings );

		if ( ! $stay || empty( $stay['product_id'] ) ) {
			wp_send_json_error( array( 'message' => __( 'This group is not linked to a product yet. Link it first: Edit → Product ID.', 'fishotel-misc-plugin' ) ), 400 );
		}
		if ( ! Replay::is_date( $stay['sale_ready_date'] ?? null ) ) {
			wp_send_json_error( array( 'message' => __( 'This group has no Ready to ship day yet. Set one first: Ready to ship…, its fish order (Systems → Fish orders) or the product page.', 'fishotel-misc-plugin' ) ), 400 );
		}

		$product_id = (int) $stay['product_id'];
		if ( 'product' !== get_post_type( $product_id ) || ! current_user_can( 'edit_post', $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'No product has that ID (or you cannot edit it).', 'fishotel-misc-plugin' ) ), 400 );
		}

		$timestamp = self::release_timestamp( (string) $stay['sale_ready_date'] );
		if ( $timestamp <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'That date could not be read.', 'fishotel-misc-plugin' ) ), 400 );
		}

		update_post_meta( $product_id, self::RELEASE_META, $timestamp );
		if ( $timestamp > time() ) {
			delete_post_meta( $product_id, self::RELEASE_DISPATCHED );
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}

		wp_send_json_success(
			array(
				/* translators: %s: date/time */
				'message' => sprintf( __( 'Coming Soon countdown set to %s.', 'fishotel-misc-plugin' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp ) ),
			)
		);
	}

	/**
	 * The release moment of a sale date: RELEASE_TIME in the site
	 * zone, as a UNIX timestamp (pure apart from the zone).
	 *
	 * @param string $ymd Y-m-d.
	 * @return int
	 */
	public static function release_timestamp( $ymd ) {
		if ( ! Replay::is_date( $ymd ) ) {
			return 0;
		}
		try {
			$dt = new \DateTimeImmutable( $ymd . ' ' . self::RELEASE_TIME, Clean_Room::timezone() );
			return $dt->getTimestamp();
		} catch ( \Exception $e ) {
			return 0;
		}
	}

	/* ============================================================== */
	/*  CSV                                                            */
	/* ============================================================== */

	/**
	 * admin-post: the stays as CSV (open ones; closed too with ?closed=1).
	 */
	public function download_csv() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to download the fish groups.', 'fishotel-misc-plugin' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::NONCE_CSV );

		$closed   = isset( $_GET['closed'] ) && '1' === (string) wp_unslash( $_GET['closed'] );
		$store    = new Store();
		$settings = Settings::get();
		$today    = Clean_Room::today();

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="fishotel-clean-room-' . gmdate( 'Ymd-His' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		if ( false === $out ) {
			exit;
		}

		self::write_csv( $out, self::csv_stays( $store, $closed, $today, $settings ) );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * The CSV header. New columns go at the end (size, the stay's size
	 * label; needs_id, 1 while the fish still has to be identified), so a
	 * sheet built on the older columns keeps reading them. qt_start_date
	 * (0.46.36: the day QT started, when later than Received) is added last
	 * only to an export that holds such a group (has_qt_start()), so every
	 * export of a site that never started QT late is exactly as before.
	 *
	 * @param bool $qt With the qt_start_date column.
	 * @return string[]
	 */
	public static function csv_header( $qt = false ) {
		$header = array( 'id', 'species', 'product_id', 'qty_arrived', 'qty_live', 'checkin_date', 'day', 'state', 'cleared_date', 'sale_ready_date', 'closed_date', 'tank', 'building', 'area', 'source', 'supplier', 'order_ref', 'landed_cost', 'notes', 'size', 'needs_id' );
		if ( $qt ) {
			$header[] = 'qt_start_date';
		}
		return $header;
	}

	/**
	 * Whether any of these groups started QT later than it arrived (pure).
	 *
	 * @param array[] $stays Hydrated stays.
	 * @return bool
	 */
	public static function has_qt_start( array $stays ) {
		foreach ( $stays as $stay ) {
			if ( ! empty( $stay['qt_start_late'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A group's QT start for the exports (pure): the day, only when it is
	 * later than Received ('' otherwise).
	 *
	 * @param array $stay Hydrated stay.
	 * @return string
	 */
	public static function qt_start_cell( array $stay ) {
		return ! empty( $stay['qt_start_late'] ) && Replay::is_date( $stay['qt_start_date'] ?? null ) ? (string) $stay['qt_start_date'] : '';
	}

	/**
	 * A group's day for the exports (pure): its treatment day, null while it
	 * waits for its QT start.
	 *
	 * @param array $stay Hydrated stay.
	 * @return int|null
	 */
	public static function day_cell( array $stay ) {
		return ! empty( $stay['qt_waiting'] ) || null === ( $stay['day'] ?? null ) ? null : (int) $stay['day'];
	}

	/**
	 * Write the header and every stay to a stream (pure apart from the
	 * stream).
	 *
	 * @param resource $out   Writable stream.
	 * @param array[]  $stays Hydrated stays.
	 * @return int Rows written (excluding the header).
	 */
	public static function write_csv( $out, array $stays ) {
		$qt = self::has_qt_start( $stays );
		fputcsv( $out, self::csv_header( $qt ) );
		$n = 0;
		foreach ( $stays as $stay ) {
			fputcsv( $out, self::csv_row( (array) $stay, $qt ) );
			$n++;
		}
		return $n;
	}

	/**
	 * A stay as guarded CSV cells (pure); sale_ready_date is the effective
	 * sale date (the stay's own, else its batch's), empty when none is set.
	 *
	 * @param array $stay Hydrated stay.
	 * @param bool  $qt   With the qt_start_date cell (csv_header()).
	 * @return string[]
	 */
	public static function csv_row( array $stay, $qt = false ) {
		$tank     = isset( $stay['tank_number'] ) && null !== $stay['tank_number'] ? (string) (int) $stay['tank_number'] : '';
		$building = '' !== $tank ? (string) ( (int) floor( (int) $tank / 100 ) * 100 ) : '';

		$row = array(
			self::csv_cell( (string) ( $stay['id'] ?? '' ) ),
			self::csv_cell( (string) ( $stay['species'] ?? '' ) ),
			self::csv_cell( null !== ( $stay['product_id'] ?? null ) ? (string) $stay['product_id'] : '' ),
			self::csv_cell( (string) (int) ( $stay['qty_arrived'] ?? 0 ) ),
			self::csv_cell( (string) (int) ( $stay['qty_live'] ?? 0 ) ),
			self::csv_cell( (string) ( $stay['checkin_date'] ?? '' ) ),
			self::csv_cell( null !== self::day_cell( $stay ) ? (string) self::day_cell( $stay ) : '' ),
			self::csv_cell( self::state_cell( $stay ) ),
			self::csv_cell( (string) ( $stay['cleared_date'] ?? '' ) ),
			self::csv_cell( (string) ( $stay['sale_ready_date'] ?? '' ) ),
			self::csv_cell( (string) ( $stay['closed_date'] ?? '' ) ),
			self::csv_cell( $tank ),
			self::csv_cell( $building ),
			self::csv_cell( (string) ( $stay['area'] ?? '' ) ),
			self::csv_cell( (string) ( $stay['source'] ?? '' ) ),
			self::csv_cell( (string) ( $stay['supplier'] ?? '' ) ),
			self::csv_cell( (string) ( $stay['order_ref'] ?? '' ) ),
			self::csv_cell( null !== ( $stay['landed_cost'] ?? null ) ? number_format( (float) $stay['landed_cost'], 2, '.', '' ) : '' ),
			self::csv_cell( (string) ( $stay['notes'] ?? '' ) ),
			self::csv_cell( (string) ( $stay['size_label'] ?? '' ) ),
			self::csv_cell( ! empty( $stay['needs_id'] ) ? '1' : '0' ),
		);
		if ( $qt ) {
			$row[] = self::csv_cell( self::qt_start_cell( $stay ) );
		}
		return $row;
	}

	/**
	 * The state column of the stays exports (pure): the badge's own word
	 * (Reserve::state() 'shown', Reserve::state_words()), with "(day not
	 * recorded)" or "(ready day passed, still in QT)" when the badge says
	 * so too.
	 *
	 * @param array $stay Hydrated stay.
	 * @return string
	 */
	public static function state_cell( array $stay ) {
		$state = Reserve::state( $stay );
		$label = Reserve::state_words( $state['shown'] )['label'];
		if ( $state['unrecorded'] ) {
			$label .= ' (' . Reserve::unrecorded_words()['label'] . ')';
		}
		if ( Reserve::late_in_spa( $stay ) ) {
			$label .= ' (' . Reserve::late_words()['label'] . ')';
		}
		return $label;
	}

	/**
	 * Neutralise a cell that a spreadsheet would run as a formula: a
	 * leading = + - @ tab or CR gets a single quote in front (pure).
	 *
	 * @param mixed $value Cell.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = is_scalar( $value ) || null === $value ? (string) $value : (string) json_encode( $value );

		if ( '' === $value ) {
			return '';
		}

		$first = $value[0];

		if ( '=' === $first || '+' === $first || '-' === $first || '@' === $first || "\t" === $first || "\r" === $first ) {
			return "'" . $value;
		}

		return $value;
	}

	/* ============================================================== */
	/*  Labels                                                         */
	/* ============================================================== */

	/**
	 * admin-post: the printable labels page — one label per active tank
	 * (in a building that is not offline) with the number large, the
	 * area / building / size small and a QR of the Front Desk URL. A
	 * temporary slot gets one too ("TEMP 1 · 901"): laminated once and
	 * reused, it always opens whatever is set up in that slot.
	 */
	public function print_labels() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_die( esc_html__( 'You do not have permission to print the labels.', 'fishotel-misc-plugin' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::NONCE_LABELS );

		$store  = new Store();
		$labels = array();
		foreach ( $store->tanks( false ) as $tank ) {
			if ( 'offline' === (string) $tank['building']['status'] ) {
				continue;
			}
			$label        = Layout::label( $tank, $tank['building'] );
			$url          = Clean_Room::front_desk_url( (int) $tank['number'] );
			$label['url'] = $url;
			$label['svg'] = Qr::svg( $url, 4, 4 );
			$labels[]     = $label;
		}
		$site = (string) get_bloginfo( 'name' );

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );

		include Clean_Room::path() . 'views/labels.php';
		exit;
	}

	/* ============================================================== */
	/*  Rendering helpers                                              */
	/* ============================================================== */

	/**
	 * The words of the Stays tab's pop-up calendar (pure) — the "Cleared…"
	 * and "Sale date…" buttons. A date is picked on the calendar, never
	 * typed; the "no date" button of each means what an empty answer
	 * meant: "Not cleared" removes the cleared date, "Use the batch date"
	 * (or "No date" when the batch has none) removes the group's own
	 * sale date. js/clean-room-admin.js (stayDateAsk) puts the batch date
	 * into the %s, written 11-27-26.
	 *
	 * @return array<string,string>
	 */
	public static function stay_date_words() {
		return array(
			'clearedTitle'  => __( 'Finished QT on', 'fishotel-misc-plugin' ),
			'clearedHelp'   => __( 'The day this group finished QT (moved out of the Spa into a Clean Room tank). "Still in QT" removes the date.', 'fishotel-misc-plugin' ),
			'clearedNone'   => __( 'Still in QT', 'fishotel-misc-plugin' ),
			'saleTitle'     => __( 'Ready to ship on', 'fishotel-misc-plugin' ),
			/* translators: %s: the batch's sale date */
			'saleHelpBatch' => __( 'Pick this group\'s own Ready to ship day, or use its fish order\'s date (%s).', 'fishotel-misc-plugin' ),
			'saleHelpNone'  => __( 'Pick this group\'s own Ready to ship day, or "No date" for none — its fish order has no date yet.', 'fishotel-misc-plugin' ),
			/* translators: %s: the batch's sale date */
			'saleUseBatch'  => __( 'Use the fish order\'s date (%s)', 'fishotel-misc-plugin' ),
			'saleNone'      => __( 'No date', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * What the Stays tab's "Sale date…" calendar opens with (pure): the
	 * group's own date; else nothing when its batch has a date (so
	 * nothing is copied over the batch's date by a careless Save); else
	 * the suggestion (check-in + the setting).
	 *
	 * @param array $stay Hydrated stay.
	 * @return string Y-m-d or '' — the stored form, as a calendar needs.
	 */
	public static function sale_prompt_default( array $stay ) {
		if ( Replay::is_date( $stay['sale_ready_override'] ?? null ) ) {
			return (string) $stay['sale_ready_override'];
		}
		if ( Replay::is_date( $stay['batch_sale_date'] ?? null ) ) {
			return '';
		}
		return Replay::is_date( $stay['sale_ready_suggested'] ?? null ) ? (string) $stay['sale_ready_suggested'] : '';
	}

	/**
	 * The size of a stay or an order line beside its species: its label,
	 * and "not a standard size" when it is no longer in the list ('' for a
	 * row without a size).
	 *
	 * @param array        $row   size_slug, size_label.
	 * @param array[]|null $sizes The standard list (null = nothing is flagged).
	 * @return string Escaped HTML.
	 */
	public static function size_html( array $row, $sizes = null ) {
		$size = Sizes::of( $row, $sizes );
		if ( null === $size ) {
			return '';
		}
		$html = '<span class="fh-cr-size">' . esc_html( $size['label'] ) . '</span>';
		if ( ! $size['standard'] ) {
			$html .= ' <span class="fh-cr-warn" title="' . esc_attr__( 'This size is no longer in the list of sizes (Settings → Sizes). Pick a standard one in Edit.', 'fishotel-misc-plugin' ) . '">' . esc_html__( 'not a standard size', 'fishotel-misc-plugin' ) . '</span>';
		}
		return $html;
	}

	/**
	 * The "needs identifying" marker of a stay or an order line whose fish
	 * nobody knows yet ('' for any other row).
	 *
	 * @param array $row needs_id.
	 * @return string Escaped HTML.
	 */
	public static function unknown_html( array $row ) {
		if ( empty( $row['needs_id'] ) ) {
			return '';
		}
		return '<span class="fh-cr-warn fh-cr-unknown" title="' . esc_attr__( 'Nobody knows yet what this fish is. Name it with Identify… on the Fish groups tab or the phone — its fish order line and the remembered box share are corrected with it.', 'fishotel-misc-plugin' ) . '">' . esc_html__( 'needs identifying', 'fishotel-misc-plugin' ) . '</span>';
	}

	/**
	 * The state badge of a stay, with "day not recorded" beside FINISHED
	 * QT when its day is not on record, and the "ready day passed, still
	 * in QT" warning when its ready day has come in a Spa tank.
	 *
	 * @param array $stay    Hydrated stay.
	 * @param bool  $warning Add the warning (a Board line prints it under the badge's row instead).
	 * @param bool  $second  Add the second, smaller ON INVOICE (UNPAID) badge (a Board line prints it
	 *                       under the badge's row instead: second_badge_html(), so its columns keep their width).
	 * @return string Escaped HTML.
	 */
	public static function badge_html( array $stay, $warning = true, $second = true ) {
		$state = Reserve::state( $stay ); // The one rule (orders, by hand, unpaid invoices; for sale or not).
		$key   = $state['shown']; // True for where the fish stand: never IN QT in a Clean Room tank.
		$words = self::sale_words( $stay );
		// Ready → Reserved → Shipped: every fish alive reserved is RESERVED (never READY or CLEARED beside "all 4 reserved"),
		// every fish alive on an invoice not paid yet is ON INVOICE (UNPAID); the word and its plain meaning: Reserve::state_words().
		$words_of = Reserve::state_words( $key );
		$html     = '<span title="' . esc_attr( $words_of['help'] ) . '" class="fh-cr-badge fh-cr-badge--' . esc_attr( $key ) . '">' . esc_html( $words_of['label'] ) . '</span>';
		if ( $state['unrecorded'] ) {
			$html .= ' ' . self::unrecorded_html();
		}
		if ( $second && '' !== self::second_badge_html( $stay ) ) {
			$html .= ' ' . self::second_badge_html( $stay );
		}
		if ( $warning && '' !== $words['warning'] && ! Past_Due::has( $stay, Past_Due::READY_SPA ) ) {
			// Where the group was worked out as past due, the red line says it (past_due_html()); the amber words only elsewhere.
			$html .= ' <span class="fh-cr-warn" title="' . esc_attr( Reserve::late_words()['help'] ) . '">' . esc_html( $words['warning'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * The small ACTION NEEDED tag beside a badge (Past_Due), what it means
	 * in its tooltip; '' when nothing is past due.
	 *
	 * @param array[] $reasons Past_Due::of() / of_line().
	 * @return string Escaped HTML.
	 */
	public static function action_html( array $reasons ) {
		if ( ! $reasons ) {
			return '';
		}
		$words = Past_Due::words();
		return '<span class="fh-cr-action" title="' . esc_attr( $words['help'] ) . '">' . esc_html( $words['label'] ) . '</span>';
	}

	/**
	 * What is past due and what to do, one red line per reason
	 * ("Finished QT was due 11-28-26 — still in the Spa. Move the fish to
	 * a Clean Room tank, or record the real Finished QT day."); '' when
	 * nothing is. $short (the Board's tank cards, the Fish groups row):
	 * only the head ("Clean Room move was due 11-28-26 — still in the
	 * Spa"), still red; the whole sentence is its title (hover) and what
	 * to do opens under it on a tap or a key (short_html()). Today, To do
	 * and the product box keep the whole sentence.
	 *
	 * @param array[] $reasons Past_Due::of() / of_line().
	 * @param bool    $block   Each on its own row (the Fish groups tab, the product box).
	 * @param bool    $short   The short head, the rest behind it.
	 * @return string Escaped HTML.
	 */
	public static function past_due_html( array $reasons, $block = false, $short = false ) {
		$html  = '';
		$class = 'fh-cr-pastdue' . ( $block ? ' fh-cr-pastdue--block' : '' );
		foreach ( $reasons as $reason ) {
			$head = (string) ( $reason['head'] ?? '' );
			$todo = (string) ( $reason['todo'] ?? '' );
			if ( $short && '' !== $head && '' !== $todo ) {
				$html .= self::short_html( $head, $todo, (string) $reason['text'], $class );
				continue;
			}
			$html .= '<span class="' . $class . '">' . esc_html( (string) $reason['text'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * A group's notes (Past_Due::notes()): a Ready to ship day earlier than
	 * the customers' rule counts — the owner's choice, one quiet grey line
	 * each, nothing to do; '' when there is none. $short (the Fish groups
	 * row's narrow Ready to ship column): the note's short label ("early
	 * (your choice)"), the sentence as its title and under it on a tap.
	 *
	 * @param array[] $notes Past_Due::notes_of().
	 * @param bool    $short The short label, the sentence behind it.
	 * @return string Escaped HTML.
	 */
	public static function ready_note_html( array $notes, $short = false ) {
		$html  = '';
		$class = 'fh-cr-sub fh-cr-muted fh-cr-choice';
		foreach ( $notes as $note ) {
			if ( ! is_array( $note ) || '' === (string) ( $note['text'] ?? '' ) ) {
				continue;
			}
			$label = (string) ( $note['short'] ?? '' );
			if ( $short && '' !== $label ) {
				$html .= self::short_html( $label, (string) $note['text'], (string) $note['text'], $class );
				continue;
			}
			$html .= '<span class="' . $class . '">' . esc_html( (string) $note['text'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * A note made short for a narrow place: $head shows, $full is its
	 * title (a mouse's hover), and $more opens under it when the head is
	 * clicked, tapped or pressed with Enter / Space — the head is a
	 * button (js/clean-room-admin.js opens and closes it; aria-expanded
	 * says which). Without the script the title still holds every word.
	 *
	 * @param string $head  What shows.
	 * @param string $more  What a tap opens under it.
	 * @param string $full  The whole sentence (the title).
	 * @param string $class The wrapper's classes (red line, grey note …).
	 * @return string Escaped HTML.
	 */
	public static function short_html( $head, $more, $full, $class ) {
		self::$short_seq++;
		$id = 'fh-cr-short-' . self::$short_seq;
		return '<span class="fh-cr-short ' . esc_attr( $class ) . '">'
			. '<button type="button" class="fh-cr-short__head" title="' . esc_attr( $full ) . '" aria-expanded="false" aria-controls="' . esc_attr( $id ) . '">' . esc_html( $head ) . '</button>'
			. '<span class="fh-cr-short__more" id="' . esc_attr( $id ) . '" hidden>' . esc_html( $more ) . '</span>'
			. '</span>';
	}

	/**
	 * "day not recorded" beside a FINISHED QT badge whose day is not on
	 * record (Reserve::state() 'unrecorded'), what to do in its tooltip.
	 *
	 * @return string Escaped HTML.
	 */
	public static function unrecorded_html() {
		$words = Reserve::unrecorded_words();
		return '<span class="fh-cr-muted fh-cr-unrecorded" title="' . esc_attr( $words['help'] ) . '">' . esc_html( $words['label'] ) . '</span>';
	}

	/**
	 * Fish of a group wait on an unpaid invoice while its own badge says
	 * something else (READY or FINISHED QT with some of them, IN QT with
	 * some or all, RESERVED beside a sold one): a second, smaller ON
	 * INVOICE (UNPAID) badge beside it, its tooltip true for the group —
	 * "1 of these 2 fish is …" or "Every fish of this group is …". '' when
	 * none, when the badge shown is ON INVOICE (UNPAID) itself, and for a
	 * closed group.
	 *
	 * @param array $stay A group (or Board_Lines::badge_stay()).
	 * @return string Escaped HTML.
	 */
	public static function second_badge_html( array $stay ) {
		$state = Reserve::state( $stay );
		if ( 'invoiced' === $state['shown'] || 'closed' === $state['key'] || $state['invoiced'] <= 0 ) {
			return '';
		}
		$help = $state['invoiced'] >= $state['live']
			? __( 'Every fish of this group is on an invoice the customer has not paid yet. The tag beside it says whose.', 'fishotel-misc-plugin' )
			/* translators: 1: fish on an unpaid invoice, 2: fish alive in the group */
			: sprintf( _n( '%1$d of these %2$d fish is on an invoice the customer has not paid yet. The tag beside it says whose.', '%1$d of these %2$d fish are on an invoice the customer has not paid yet. The tag beside it says whose.', $state['invoiced'], 'fishotel-misc-plugin' ), $state['invoiced'], $state['live'] );
		return '<span title="' . esc_attr( $help ) . '" class="fh-cr-badge fh-cr-badge--invoiced fh-cr-badge--second">' . esc_html( self::invoice_label() ) . '</span>';
	}

	/**
	 * The warning for fish promised more than once (Reserve::over_text()):
	 * the whole sentence (the Fish groups tab, the product box, an opened
	 * Board line), or — $short, a Board line's notes — "1 more on invoices
	 * than here" with the sentence as its tooltip. '' when the invoices
	 * fit.
	 *
	 * @param array[] $stays A group, or a Board line's groups.
	 * @param bool    $short The short tag.
	 * @return string Escaped HTML.
	 */
	public static function over_html( array $stays, $short = false ) {
		$text = Reserve::over_text( $stays );
		if ( '' === $text ) {
			return '';
		}
		if ( $short ) {
			$over = 0;
			foreach ( $stays as $stay ) {
				$over += is_array( $stay ) ? Reserve::over_promised( $stay ) : 0;
			}
			return '<span class="fh-cr-warn fh-cr-overpromised" title="' . esc_attr( $text ) . '">' . esc_html( Reserve::over_label( $over ) ) . '</span>';
		}
		return '<span class="fh-cr-warn fh-cr-overpromised fh-cr-overpromised--long">' . esc_html( $text ) . '</span>';
	}

	/**
	 * The words of the ON INVOICE (UNPAID) badge.
	 *
	 * @return string
	 */
	public static function invoice_label() {
		return Reserve::invoice_label();
	}

	/**
	 * A group's (or a line's) fish held for invoices not paid yet, one
	 * linked tag per invoice: "1 held for Maria Testwell's invoice
	 * (12/1/26), not paid yet" → the invoice's page. '' when none.
	 *
	 * @param array $stay A group with on_invoices (Reserve::with_counts()), or Reserve::stage_sum().
	 * @param bool  $block Each tag on its own row (the Stays tab's State column).
	 * @return string Escaped HTML.
	 */
	public static function invoice_html( array $stay, $block = false ) {
		$html = '';
		foreach ( Reserve::invoice_texts( $stay ) as $tag ) {
			$class = 'fh-cr-oninvoice' . ( $block ? ' fh-cr-sub' : '' );
			$html .= '' !== $tag['url']
				? '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $tag['url'] ) . '">' . esc_html( $tag['text'] ) . '</a>'
				: '<span class="' . esc_attr( $class ) . '">' . esc_html( $tag['text'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * "treatment day unknown — set the arrival date" for a group still in
	 * quarantine (not cleared) whose check-in nobody knows: it has no day
	 * number, so its own steps cannot be counted (the building's schedule
	 * still runs for the groups that have one, and the feeding); '' for
	 * any other group (pure).
	 *
	 * @param array $stay Hydrated stay (status, checkin_unknown).
	 * @return string
	 */
	public static function treatment_unknown( array $stay ) {
		if ( 'in_qt' !== (string) ( $stay['status'] ?? '' ) || empty( $stay['checkin_unknown'] ) ) {
			return '';
		}
		return __( 'treatment day unknown — set the Received day', 'fishotel-misc-plugin' );
	}

	/**
	 * A stay's day beside its count (pure): "day 12" ("QT day 12" on a
	 * temporary tank's card), "day ?" when its check-in is not known — no
	 * number is ever guessed — or '' without either.
	 *
	 * @param array $stay Hydrated stay (day, checkin_unknown).
	 * @param bool  $qt   Say "QT day" (a fish's own day beside a temporary tank's).
	 * @return string
	 */
	public static function day_text( array $stay, $qt = false ) {
		if ( ! empty( $stay['qt_held'] ) ) {
			return __( 'QT not started', 'fishotel-misc-plugin' ); // No copper on its QT start day (0.46.39).
		}
		if ( ! empty( $stay['qt_waiting'] ) ) {
			// QT starts later than the fish arrived (0.46.36): no treatment day yet — never "day 0".
			return __( 'waiting', 'fishotel-misc-plugin' );
		}
		if ( $qt && ! empty( $stay['qt_start_late'] ) && isset( $stay['day'] ) && null !== $stay['day'] ) {
			/* translators: %d: day number */
			return sprintf( __( 'QT day %d', 'fishotel-misc-plugin' ), (int) $stay['day'] );
		}
		if ( isset( $stay['day'] ) && null !== $stay['day'] ) {
			/* translators: %d: day number */
			return sprintf( $qt ? __( 'day %d since arrival', 'fishotel-misc-plugin' ) : __( 'day %d', 'fishotel-misc-plugin' ), (int) $stay['day'] );
		}
		if ( ! empty( $stay['checkin_unknown'] ) ) {
			return $qt ? __( 'day ? since arrival', 'fishotel-misc-plugin' ) : __( 'day ?', 'fishotel-misc-plugin' );
		}
		return '';
	}

	/**
	 * A stay's check-in date as a person reads it (11-27-26), or
	 * "arrival unknown" (pure).
	 *
	 * @param array $stay Hydrated stay (checkin_date, checkin_unknown).
	 * @return string
	 */
	public static function checkin_text( array $stay ) {
		return Replay::is_date( $stay['checkin_date'] ?? null ) ? Dates::us( (string) $stay['checkin_date'] ) : __( 'Received day unknown', 'fishotel-misc-plugin' );
	}

	/**
	 * Where a stay came from, in words (pure): "from a fish order",
	 * "imported from the workbook", "added on the phone", "added by
	 * voice", "added by hand", "already here" (Add fish already here) —
	 * anything else as it is stored.
	 *
	 * @param string $source The stay's source.
	 * @return string
	 */
	public static function source_label( $source ) {
		switch ( (string) $source ) {
			case Store::SOURCE_EXISTING:
				return __( 'already here', 'fishotel-misc-plugin' );
			case 'order':
				return __( 'from a fish order', 'fishotel-misc-plugin' );
			case 'import':
				return __( 'imported from the workbook', 'fishotel-misc-plugin' );
			case 'qr':
				return __( 'added on the phone', 'fishotel-misc-plugin' );
			case 'voice':
				return __( 'added by voice', 'fishotel-misc-plugin' );
			case 'manual':
				return __( 'added by hand', 'fishotel-misc-plugin' );
		}
		return (string) $source;
	}

	/**
	 * A stay's sale state in words (pure): the effective sale date ("on
	 * sale 10-30-26") with where it comes from ("from the batch" / "own
	 * date"), or "Sale date not set" with the suggestion ("suggested …",
	 * check-in + the setting); the warning "still in the Spa" when it is
	 * for sale but not cleared. 'date' stays the stored YYYY-MM-DD (a
	 * calendar's value, a comparison); 'text' and 'hint' are for reading.
	 *
	 * @param array $stay Hydrated stay.
	 * @return array{date: string, text: string, source: string, source_short: string, hint: string, warning: string}
	 */
	public static function sale_words( array $stay ) {
		$date = isset( $stay['sale_ready_date'] ) && Replay::is_date( $stay['sale_ready_date'] ) ? (string) $stay['sale_ready_date'] : '';
		$out  = array(
			'date'         => $date,
			'text'         => '',
			'source'       => '',
			'source_short' => '',
			'hint'         => '',
			'warning'      => '',
		);

		if ( '' === $date ) {
			$out['text'] = __( 'No Ready to ship day set yet', 'fishotel-misc-plugin' );
			$suggested   = (string) ( $stay['sale_ready_suggested'] ?? '' );
			if ( Replay::is_date( $suggested ) ) {
				/* translators: %s: date */
				$out['hint'] = sprintf( __( 'suggested %s', 'fishotel-misc-plugin' ), Dates::us( $suggested ) );
			}
		} else {
			/* translators: %s: date */
			$out['text']   = sprintf( __( 'ready %s', 'fishotel-misc-plugin' ), Dates::us( $date ) );
			$own                 = Replay::SALE_OWN === (string) ( $stay['sale_date_source'] ?? '' );
			$out['source']       = $own ? __( 'this group\'s own date', 'fishotel-misc-plugin' ) : __( 'from its fish order', 'fishotel-misc-plugin' );
			$out['source_short'] = $own ? __( 'own date', 'fishotel-misc-plugin' ) : __( 'from its order', 'fishotel-misc-plugin' ); // The Fish groups row; the long form is its title.
		}
		if ( Reserve::late_in_spa( $stay ) ) {
			$out['warning'] = Reserve::late_words()['label'];
		}

		return $out;
	}

	/**
	 * A UTC datetime as a site-time label: 11-27-26 09:14.
	 *
	 * @param string $utc Y-m-d H:i:s (UTC).
	 * @return string
	 */
	public static function site_time( $utc ) {
		$ts = (int) strtotime( (string) $utc . ' UTC' );
		if ( $ts <= 0 ) {
			return (string) $utc;
		}

		return Dates::stamp( $ts );
	}

	/**
	 * Whether an event is a QT start note the replay reads (0.46.36): a
	 * note "qt_start:…" written after the 1.9 fence (one typed by hand
	 * before it stays a plain note).
	 *
	 * @param array $event Event (type, note, id).
	 * @return bool
	 */
	public static function is_qt_start_note( array $event ) {
		if ( 'note' !== (string) ( $event['type'] ?? '' ) || 0 !== strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_QT_START ) ) {
			return false;
		}
		$fence = function_exists( 'get_option' ) ? (int) get_option( Store::QT_START_FENCE_OPTION, 0 ) : 0;
		return 0 === $fence || (int) ( $event['id'] ?? 0 ) > $fence;
	}

	/**
	 * The word on a History entry's coloured tag (pure): Received, Moved,
	 * Lost, Shipped, Finished QT, Count, Note — never the stored type
	 * ("arrival", "clear"). A fish its order took out reads "Shipped" /
	 * "Back in the tank" (Reserve::type_label()); a note that sets a day
	 * is tagged with that day ("Ready to ship", "Received", "QT start"); the half a
	 * split put in another tank reads "Split". A type this screen does
	 * not know is shown as stored, never blank. Made when the page is
	 * drawn: entries recorded long ago read in the same words.
	 *
	 * @param array $event type, qty, note.
	 * @return string
	 */
	public static function event_tag( array $event ) {
		$type = (string) ( $event['type'] ?? '' );
		$note = (string) ( $event['note'] ?? '' );
		$own  = Reserve::type_label( $event );
		if ( '' !== $own ) {
			return $own;
		}
		switch ( $type ) {
			case 'arrival':
				return 0 !== Replay::split_from( array( $event ) ) ? __( 'Split', 'fishotel-misc-plugin' ) : __( 'Received', 'fishotel-misc-plugin' );
			case 'move':
				return __( 'Moved', 'fishotel-misc-plugin' );
			case 'loss':
				return __( 'Lost', 'fishotel-misc-plugin' );
			case 'sold':
				return __( 'Shipped', 'fishotel-misc-plugin' );
			case 'clear':
				return __( 'Finished QT', 'fishotel-misc-plugin' );
			case 'count':
				return __( 'Count', 'fishotel-misc-plugin' );
			case 'note':
				if ( 0 === strpos( $note, Replay::NOTE_UNDO ) ) {
					return __( 'Tie taken back', 'fishotel-misc-plugin' ); // The undo of a tie or its pointer (the only note-type undo).
				}
				if ( Tie::is_note( $note ) || Tie::member_of( $note ) > 0 ) {
					return __( 'Tied to order', 'fishotel-misc-plugin' ); // A tie, or its pointer.
				}
				if ( 0 === strpos( $note, Replay::NOTE_SALE_READY ) ) {
					return __( 'Ready to ship', 'fishotel-misc-plugin' );
				}
				if ( 0 === strpos( $note, Replay::NOTE_CHECKIN ) ) {
					return __( 'Received', 'fishotel-misc-plugin' );
				}
				if ( self::is_qt_start_note( $event ) || null !== Early_Qt::group_note( $note ) ) {
					return __( 'QT start', 'fishotel-misc-plugin' );
				}
				return __( 'Note', 'fishotel-misc-plugin' );
		}
		return $type;
	}

	/**
	 * Where a History or tank log entry came from, in words (pure) — the
	 * small line under the name: "by hand" (a Systems screen), "on the
	 * phone", "by voice", "from a fish order" (receiving it), "from the
	 * workbook" (an import), "added as already here". '' when nothing is
	 * stored; anything else as it is stored.
	 *
	 * @param string $source The entry's stored source.
	 * @return string
	 */
	public static function event_source_label( $source ) {
		switch ( (string) $source ) {
			case 'manual':
				return __( 'by hand', 'fishotel-misc-plugin' );
			case 'qr':
				return __( 'on the phone', 'fishotel-misc-plugin' );
			case 'voice':
				return __( 'by voice', 'fishotel-misc-plugin' );
			case 'order':
				return __( 'from a fish order', 'fishotel-misc-plugin' );
			case 'import':
				return __( 'from the workbook', 'fishotel-misc-plugin' );
			case Store::SOURCE_EXISTING:
				return __( 'added as already here', 'fishotel-misc-plugin' );
		}
		return (string) $source;
	}

	/**
	 * The line above the Fish groups table (pure): "1 group in the tanks ·
	 * earliest Received first" — one group, two groups — for the filter
	 * that is on.
	 *
	 * @param array $filters past_due ('record' | 'suggested' | one case (Past_Due::FILTERS_LINE) | any), needs_id, ready, no_sale.
	 * @param int   $count   Groups listed.
	 * @return string
	 */
	public static function groups_count_text( array $filters, $count ) {
		$count    = max( 0, (int) $count );
		$past_due = (string) ( $filters['past_due'] ?? '' );
		if ( Past_Due::FILTER_RECORD === $past_due ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group in a Clean Room tank with no Finished QT day recorded · earliest Received first', '%d groups in Clean Room tanks with no Finished QT day recorded · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( Past_Due::FILTER_SUGGESTED === $past_due ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group with no Ready to ship day, its suggested day passed · earliest Received first', '%d groups with no Ready to ship day, their suggested day passed · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( Past_Due::FINISH === $past_due ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group due to be moved to the Clean Room · earliest Received first', '%d groups due to be moved to the Clean Room · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( Past_Due::FINISH_AFTER_READY === $past_due ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group whose Clean Room move is after its Ready to ship day · earliest Received first', '%d groups whose Clean Room move is after their Ready to ship day · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( Past_Due::READY_SPA === $past_due ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group that has reached its Ready to ship day, still in the Spa · earliest Received first', '%d groups that have reached their Ready to ship day, still in the Spa · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( Past_Due::FILTER_PROMISED === $past_due ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group with no Ready to ship day, a customer waits · earliest Received first', '%d groups with no Ready to ship day, customers wait · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( ! empty( $filters['past_due'] ) ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group past due (action needed) · earliest Received first', '%d groups past due (action needed) · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( ! empty( $filters['needs_id'] ) ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group in the tanks that needs identifying · earliest Received first', '%d groups in the tanks that need identifying · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( ! empty( $filters['ready'] ) ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group in the tanks that is ready today · earliest Received first', '%d groups in the tanks that are ready today · earliest Received first', $count, 'fishotel-misc-plugin' );
		} elseif ( ! empty( $filters['no_sale'] ) ) {
			/* translators: %d: groups listed */
			$text = _n( '%d group in the tanks without a Ready to ship day · earliest Received first', '%d groups in the tanks without a Ready to ship day · earliest Received first', $count, 'fishotel-misc-plugin' );
		} else {
			/* translators: %d: groups listed */
			$text = _n( '%d group in the tanks · earliest Received first', '%d groups in the tanks · earliest Received first', $count, 'fishotel-misc-plugin' );
		}
		return sprintf( $text, $count );
	}

	/**
	 * An event in plain words (pure) — the group's days in the shop's own
	 * words (Received day, Finished QT day, Ready to ship day). Made from
	 * the stored note when the page is drawn, so nothing stored changes.
	 *
	 * @param array $event Hydrated event.
	 * @return string
	 */
	public static function event_text( array $event ) {
		$type = (string) ( $event['type'] ?? '' );
		$qty  = isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : null;
		$from = ! empty( $event['from_tank_number'] ) ? 'Tank ' . (int) $event['from_tank_number'] : '';
		$to   = ! empty( $event['to_tank_number'] ) ? 'Tank ' . (int) $event['to_tank_number'] : '';
		$undo = Replay::is_reversal( $event ) ? ' (undo)' : '';
		$note = (string) ( $event['note'] ?? '' );

		switch ( $type ) {
			case 'arrival':
				if ( Store::SOURCE_EXISTING === (string) ( $event['source'] ?? '' ) && (int) $qty > 0 && 0 === Replay::split_from( array( $event ) ) ) {
					// Added by hand: fish that were already here (a split half's arrival is not: it reads as any split's).
					return sprintf( '%d added as already here%s%s', (int) $qty, '' !== $to ? ' in ' . $to : '', Replay::is_arrived_unknown( $event ) ? ' (Received day unknown)' : '' );
				}
				// The same word as its tag ("Received"): never two words for one thing.
				if ( null !== $qty && $qty < 0 && '' !== $to ) {
					// The Undo of an arrival that took an emptied group into another tank (0.46.37).
					return sprintf( '%d received · the group back in %s%s', abs( (int) $qty ), $to, $undo );
				}
				$bag = Unpack::parse_bag_note( $note ); // A bag unpacked on the phone (0.46.36).
				$day = Replay::carried_day( $note ); // Put in on a later day than it was received (0.46.37).
				return sprintf( '%d received%s%s%s%s%s', abs( (int) $qty ), '' !== $to ? ' into ' . $to : '', Replay::is_arrived_unknown( $event ) && (int) $qty > 0 ? ' (Received day unknown)' : '', $bag ? ' · unpacked on the phone' . ( null !== $bag['inches'] ? ' · measured ' . Unpack::inches_text( $bag['inches'] ) . ' in' : '' ) : '', '' !== $day && (int) $qty > 0 ? ' · Received ' . Dates::us( $day ) : '', $undo );
			case 'loss':
				$reason = '' !== $note && 0 !== strpos( $note, 'undo' ) ? ' (' . $note . ')' : '';
				return sprintf( '%d lost%s%s', abs( null === $qty ? 1 : $qty ), $reason, $undo );
			case 'sold':
				if ( '' !== Reserve::event_text( $event ) ) {
					return Reserve::event_text( $event ); // Taken out by its order: "Shipped · order #1234 (2 fish)".
				}
				return sprintf( '%d shipped%s', abs( null === $qty ? 1 : $qty ), $undo );
			case 'move':
				$why = self::move_reason( $note );
				$why = '' !== $why ? ' (' . $why . ')' : '';
				if ( null !== $qty && 0 !== $qty ) {
					return sprintf( '%d split off %s → %s%s%s', abs( $qty ), $from, $to, $why, $undo );
				}
				return sprintf( 'moved %s → %s%s%s', $from, $to, $why, $undo );
			case 'clear':
				if ( null !== $qty && $qty < 0 ) {
					return 'Finished QT day removed' . $undo;
				}
				if ( Replay::is_cleared_unknown( $event ) ) {
					return 'Finished QT (day not recorded)' . $undo;
				}
				$date = Replay::note_date( $note, Replay::NOTE_CLEARED );
				return ( '' !== $date ? 'Finished QT day set to ' . Dates::us( $date ) : 'Finished QT' ) . $undo; // The note keeps its stored date; the sentence reads 11-27-26.
			case 'count':
				if ( '' !== $to && '' !== $undo ) {
					// The Undo of a count whose group stood, empty, in another tank (0.46.37).
					return sprintf( 'recount: %d · the fish back in %s%s', null === $qty ? 0 : $qty, $to, $undo );
				}
				return sprintf( 'recount: %d%s', null === $qty ? 0 : $qty, $undo );
			case 'note':
				if ( 0 === strpos( $note, Replay::NOTE_SALE_READY ) ) {
					$date = trim( substr( $note, strlen( Replay::NOTE_SALE_READY ) ) );
					return '' !== $date ? 'Ready to ship day set to ' . Dates::us( $date ) : 'own Ready to ship day removed (the fish order\'s day applies)';
				}
				if ( 0 === strpos( $note, Replay::NOTE_CHECKIN ) ) {
					$date = trim( substr( $note, strlen( Replay::NOTE_CHECKIN ) ) );
					return '' !== $date ? 'Received day set to ' . Dates::us( $date ) : 'Received day back to the day it arrived';
				}
				if ( self::is_qt_start_note( $event ) ) {
					$date = Replay::note_date( $note, Replay::NOTE_QT_START );
					return '' !== $date ? 'QT start set to ' . Dates::us( $date ) : 'QT start back to the Received day';
				}
				$early = Early_Qt::group_note( $note );
				if ( null !== $early ) {
					/* translators: %s: date */
					return sprintf( __( 'QT start %s, from the fish order', 'fishotel-misc-plugin' ), Dates::us( $early['qt'] ) ); // 0.46.42: never the stored fields.
				}
				if ( Tie::is_note( $note ) || Tie::member_of( $note ) > 0 ) {
					return Tie::event_text( $event ); // Tied to a fish order: in words, never the stored JSON.
				}
				if ( 0 === strpos( $note, Replay::NOTE_UNDO ) ) {
					return 'tie to a fish order taken back (undo)'; // Only a tie's Undo writes a note-type undo (Tie::undo()).
				}
				if ( Identify::is_note( $note ) ) {
					return $note; // "identified: ?? small wrasse → Lined Wrasse" reads as it is.
				}
				return 'note: ' . $note;
			default:
				return $type;
		}
	}

	/**
	 * The reason behind a move event, in words (pure): the note minus the
	 * split marker ('split to #5 · bullying' → 'bullying'), underscores as
	 * spaces; '' for an undo or a move without a reason.
	 *
	 * @param string $note The move event's note.
	 * @return string
	 */
	public static function move_reason( $note ) {
		$note = trim( (string) $note );
		if ( '' === $note || 0 === strpos( $note, 'undo' ) ) {
			return '';
		}
		$note = trim( (string) preg_replace( '/^split (?:to|from) #\d+\s*(?:·\s*)?/', '', $note ) );
		return str_replace( '_', ' ', $note );
	}

	/**
	 * A tank log entry in plain words (pure). A dose reads like the Front
	 * Desk's toast ("Metronidazole 5.1 g · Building 500, whole system"); a
	 * building-level entry of any kind says so; an import marker in the
	 * note is kept out of sight.
	 *
	 * @param array $log Hydrated log.
	 * @return string
	 */
	public static function log_text( array $log ) {
		$kind   = (string) ( $log['kind'] ?? 'note' );
		$raw    = (string) ( $log['note'] ?? '' );
		$answer = null !== Missed::parse( $raw ) || null !== Early_Qt::parse( $raw ); // An answer to a missed step (0.46.39), the QT of a fish order not checked in yet (0.46.42): its sentence, never its marker.
		$note   = Early_Qt::strip( Missed::strip( Import::strip_marker( Log_Edit::strip( $raw ) ) ) );
		$where  = '';
		if ( (int) ( $log['tank_id'] ?? 0 ) <= 0 && ! empty( $log['building_id'] ) ) {
			/* translators: %s: building label */
			$where = ' · ' . sprintf( __( '%s, whole system', 'fishotel-misc-plugin' ), Layout::building_label( array( 'number' => (int) ( $log['building_number'] ?? 0 ), 'name' => '' ) ) );
		}
		$where .= self::entered_text( $log );
		if ( 'copper' === $kind ) {
			return 'copper ' . ( null !== ( $log['value'] ?? null ) ? rtrim( rtrim( number_format( (float) $log['value'], 2, '.', '' ), '0' ), '.' ) : '?' ) . $where;
		}
		if ( 'dose' === $kind ) {
			return $note . $where;
		}
		if ( 'note' === $kind ) {
			return ( $answer ? '' : 'note: ' ) . $note . $where;
		}
		return str_replace( '_', ' ', $kind ) . ': ' . $note . $where;
	}

	/**
	 * " (entered 12-16-26)" for a tank-log row typed on another day than
	 * the day it is about (0.46.39: a step done and logged later is the real
	 * row on its day); '' when both are the same site day or either is not
	 * known. An imported row (its day is the workbook's) never says it.
	 *
	 * @param array $log logged_at, created_at (UTC), source.
	 * @return string
	 */
	public static function entered_text( array $log ) {
		$at    = (string) ( $log['logged_at'] ?? '' );
		$typed = (string) ( $log['created_at'] ?? '' );
		if ( '' === $at || '' === $typed || 'import' === (string) ( $log['source'] ?? '' ) ) {
			return '';
		}
		$tz  = Clean_Room::timezone();
		$day = Replay::event_date( $at, $tz );
		$on  = Replay::event_date( $typed, $tz );
		/* translators: %s: date */
		return '' !== $day && '' !== $on && $day !== $on ? ' ' . sprintf( __( '(entered %s)', 'fishotel-misc-plugin' ), \FisHotel\Misc\Dates::us( $on ) ) : '';
	}
}
