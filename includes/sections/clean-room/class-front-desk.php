<?php
/**
 * Clean Room front desk — the phone screen (one tank, big buttons, voice)
 * and its AJAX. A self-contained HTML page on the front end at
 * home_url( '/?fh_front_desk=1&tank=521' ) — the URL every QR label
 * encodes — with no theme header or footer, its own small CSS and JS
 * inlined, no external requests.
 *
 * Access: a visitor who is not logged in is sent to wp-login.php and back;
 * a logged-in user without manage_woocommerce sees "Not allowed". Every
 * AJAX action checks the nonce rendered into the page and the capability.
 *
 * Writes go through ONE action, fishotel_cleanroom_act:
 *   loss (the fastest path — Jeff counts bodies), sold / shipped, move
 *   (with a quantity = a split, an optional reason), arrival (always into
 *   a Spa tank, with an optional size from the standard list — or as an
 *   unknown fish, "??" and what it looks like), identify (the real fish and
 *   its size on a group: the stay and its fish order line together —
 *   Identify), clear (the cleared date by hand), checkin (the check-in
 *   date by hand), ready (the stay's own sale date; empty = back to the
 *   batch's), count (a full
 *   recount), existing ("Add fish already here": fish that were in the
 *   room before it was on the site go straight into THIS tank — any tank
 *   that holds fish — with what is known of their arrival, their clearing
 *   and where they came from, each of them Unknown when it is not known;
 *   source 'existing'), note (on a stay, or on the tank), copper (a reading on the
 *   tank), dose (a medication on the whole system or on the tank — the
 *   one write without an undo; with the sheet's sum it carries the working
 *   as its note and, for the copper product, logs the "Now" reading too —
 *   Dose), tick (a to-do item done), undo, alias.
 * Temporary tanks (Temp_Tanks) ride on the same action: setup (a slot is
 * set up — from the picker, or from a free slot's own label),
 * setup_edit, setup_steps (its own schedule, for this tank alone),
 * takedown, and todo_tick (one line of the day's list by water system —
 * Todo — ticked for a whole building or for one tank); those need no tank
 * on the page. An arrival goes into a Spa tank or a QUARANTINE temporary
 * tank; a move never lands in a slot with nothing set up; a dose on a
 * temporary tank is that tank's own water whatever the sheet posted.
 *
 * The reply carries the refreshed tank screen so the page re-renders
 * without a reload, and the ids of the stay events just written so the
 * status line's Undo (filled for Settings::UNDO_SECONDS, then quiet until
 * the next write, never past UNDO_WINDOW) can undo them — an undo is a
 * compensating event (Replay::compensating),
 * never a delete, and posting the same ids twice writes nothing twice.
 *
 * The page also carries the medication list and, per tank, what the Dose
 * sheet starts with (the two waters' gallons, today's copper reading, the
 * schedule steps due today); the sum itself runs in the page
 * (js/dose-math.js, inlined before front-desk.js) and again on the server
 * for a spoken dose (dose_preview()). The Calculator is the same sum for
 * any number of gallons and saves nothing; ?fh_front_desk=1&calc=1 opens
 * it directly. ?fh_front_desk=1&voice=1 opens the Voice check (0.46.38.1,
 * js/front-desk-voice.js): practice for a hands-free wake phrase, which
 * makes no request and saves nothing.
 *
 * The switch behind the action is perform(), which takes the store in its
 * context so tests/front-desk-test.php can drive the guards (Spa-only
 * arrivals, the same-tank move, undo ownership / age / idempotence, the
 * overdrawn flag) against an in-memory store.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

use FisHotel\Misc\Dates;

defined( 'ABSPATH' ) || exit;

/**
 * Class Front_Desk
 */
class Front_Desk {

	/**
	 * Nonce action rendered into the page and checked by every AJAX call.
	 *
	 * @var string
	 */
	const NONCE = 'fishotel_cleanroom_front';

	/**
	 * How long after an event its undo is still honoured (seconds). The
	 * Undo in the page's status line is filled for Settings::UNDO_SECONDS,
	 * then quiet, and stays until the next write; the page is told this
	 * window (settings.undoWindow) so the Undo leaves before it ends. This
	 * is the server-side guard: act_undo() refuses an older event whatever
	 * the page shows.
	 *
	 * @var int
	 */
	const UNDO_WINDOW = 900;

	/**
	 * How long the auth cookie lives for a login that came from a scanned
	 * label (seconds, about a year) — see extend_cookie_life().
	 *
	 * @var int
	 */
	const COOKIE_LIFE = 365 * 86400;

	const MAX_QTY  = 999;
	const MAX_DOSE = 9999;

	const REASONS = array( 'doa', 'disease', 'jumped', 'unknown' );

	/**
	 * The move reasons the Move sheet offers (stored in the move event's note).
	 *
	 * @var string[]
	 */
	const MOVE_REASONS = array( 'clear_building', 'bullying', 'pairing', 'hospital', 'other' );

	/**
	 * Unpack on the phone (0.46.36): the acts that write a bag or a line's
	 * "did not come" — no page tank needed.
	 *
	 * @var string[]
	 */
	const UNPACK_ACTS = array( 'bag', 'not_came', 'came_after_all', 'rest_not_came' );

	/**
	 * The act that answers a missed line on the phone (0.46.39,
	 * Missed::answer()): it names no tank — the line names its water.
	 *
	 * @var string
	 */
	const MISSED_ACT = 'missed';

	/**
	 * Register hooks. The AJAX hooks are registered on every request
	 * (admin-ajax.php is is_admin()); the page hooks only matter on the
	 * front end; the cookie filter only on a login bound for this page.
	 */
	public function init() {
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'template_redirect', array( $this, 'maybe_render' ), 1 );
		add_filter( 'auth_cookie_expiration', array( $this, 'extend_cookie_life' ), 10, 3 );
		add_action( 'login_form', array( $this, 'remember_label_login' ) );

		add_action( 'wp_ajax_fishotel_cleanroom_act', array( $this, 'ajax_act' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_parse', array( $this, 'ajax_parse' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_suggest', array( $this, 'ajax_suggest' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_screen', array( $this, 'ajax_screen' ) );
		add_action( 'wp_ajax_fishotel_cleanroom_unpack', array( $this, 'ajax_unpack' ) ); // Unpack on the phone (0.46.36): reads only.
	}

	/**
	 * A phone that scanned a label logs in once: when the login's
	 * redirect_to points at the Front Desk and the user may use it, the
	 * auth cookie lasts about a year instead of WordPress's two days (the
	 * default without "remember me"), so a scan does not mean another
	 * login every other day. Everyone else keeps the normal cookie life.
	 * remember_label_login() makes that login a remembered one, so the
	 * browser keeps the cookie that long too.
	 *
	 * @param int  $length   Seconds.
	 * @param int  $user_id  The user logging in.
	 * @param bool $remember Whether "remember me" was ticked (unused).
	 * @return int
	 */
	public function extend_cookie_life( $length, $user_id = 0, $remember = false ) {
		unset( $remember );

		if ( ! self::login_bound_for_front_desk() ) {
			return $length;
		}
		if ( (int) $user_id <= 0 || ! user_can( (int) $user_id, Clean_Room::CAPABILITY ) ) {
			return $length;
		}

		return max( (int) $length, self::COOKIE_LIFE );
	}

	/**
	 * Is this request's redirect_to the Front Desk?
	 *
	 * @return bool
	 */
	private static function login_bound_for_front_desk() {
		$redirect = isset( $_REQUEST['redirect_to'] ) && is_scalar( $_REQUEST['redirect_to'] ) ? (string) wp_unslash( $_REQUEST['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- wp-login.php's own field, read only.
		return '' !== $redirect && false !== strpos( $redirect, Clean_Room::QUERY_VAR );
	}

	/**
	 * wp-login.php's form, for a login bound for the Front Desk: send
	 * "remember me" whether the box is ticked or not. Without it WordPress
	 * hands out a cookie that ends with the browser session, however long
	 * extend_cookie_life() says it lives — the phone would ask again the
	 * next morning.
	 */
	public function remember_label_login() {
		if ( self::login_bound_for_front_desk() ) {
			echo '<input type="hidden" name="rememberme" value="forever" />';
		}
	}

	/**
	 * Expose the query var.
	 *
	 * @param array $vars Registered query vars.
	 * @return array
	 */
	public function register_query_var( $vars ) {
		$vars[] = Clean_Room::QUERY_VAR;
		return $vars;
	}

	/* ============================================================== */
	/*  The page                                                       */
	/* ============================================================== */

	/**
	 * Serve the phone page when the query var is set.
	 */
	public function maybe_render() {
		$flag = get_query_var( Clean_Room::QUERY_VAR, '' );
		if ( '' === (string) $flag && isset( $_GET[ Clean_Room::QUERY_VAR ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only page switch.
			$flag = sanitize_text_field( wp_unslash( $_GET[ Clean_Room::QUERY_VAR ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		if ( '' === (string) $flag || '0' === (string) $flag ) {
			return;
		}

		$tank_number = isset( $_GET['tank'] ) ? absint( wp_unslash( $_GET['tank'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// Unpack a fish order (0.46.36): &unpack=<order id>, or &unpack=waiting for the order waiting to be unpacked.
		$unpack = isset( $_GET['unpack'] ) && is_scalar( $_GET['unpack'] ) ? self::unpack_param( sanitize_key( wp_unslash( $_GET['unpack'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		nocache_headers();

		if ( ! is_user_logged_in() ) {
			// After the login: the same screen — the day's list when that was asked for.
			$back = Clean_Room::front_desk_url( $tank_number ) . ( isset( $_GET['list'] ) && '1' === $_GET['list'] ? '&list=1' : '' ) . ( '' !== $unpack ? '&unpack=' . $unpack : '' ) . ( 'voice' === self::view_param( $_GET ) ? '&voice=1' : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- compared, never used.
			wp_safe_redirect( wp_login_url( $back ) );
			exit;
		}

		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			status_header( 403 );
			header( 'Content-Type: text/html; charset=utf-8' );
			echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html__( 'Not allowed', 'fishotel-misc-plugin' ) . '</title></head>'
				. '<body style="font-family:-apple-system,BlinkMacSystemFont,sans-serif;background:#111;color:#eee;padding:40px 20px;text-align:center"><h1 style="font-size:28px">' . esc_html__( 'Not allowed', 'fishotel-misc-plugin' ) . '</h1>'
				. '<p>' . esc_html__( 'This screen is for the shop crew. Ask the owner for access.', 'fishotel-misc-plugin' ) . '</p>'
				. '<p><a style="color:#7cc7ff" href="' . esc_url( wp_logout_url( Clean_Room::front_desk_url( $tank_number ) ) ) . '">' . esc_html__( 'Log in as someone else', 'fishotel-misc-plugin' ) . '</a></p></body></html>';
			exit;
		}

		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );

		$screen = self::screen_data( $tank_number );
		$view   = self::view_param( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a read-only page switch, compared with literals.
		$config = array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( self::NONCE ),
			'screen'   => $screen,
			'baseUrl'  => Clean_Room::front_desk_url( 0 ),
			'boardUrl' => admin_url( 'admin.php?page=' . Clean_Room::MENU_SLUG ),
			'view'     => $view,
			'i18n'     => 'voice' === $view ? array_merge( self::i18n(), self::temp_i18n(), self::unpack_i18n(), self::voice_i18n() ) : array_merge( self::i18n(), self::temp_i18n(), self::unpack_i18n() ),
			// Unpack on the phone (0.46.36): the order asked for, and the orders waiting (the picker's rows, the Arrival band).
			'unpack'   => $unpack,
			'waiting'  => Store::tables_exist() ? self::waiting_rows() : array(),
		);

		$css  = (string) file_get_contents( Clean_Room::path() . 'css/front-desk.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own file, inlined so the page makes no further requests.
		$css .= "\n" . (string) file_get_contents( Clean_Room::path() . 'css/front-desk-temp.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the temporary tanks and the day's list, inlined the same way.
		if ( 'voice' === $view ) {
			$css .= "\n" . (string) file_get_contents( Clean_Room::path() . 'css/front-desk-voice.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the Voice check's own look (0.46.38.1), on its address only.
		}
		// The plugin's dates (11-27-26 for a person), the dose maths and the Unpack screens (0.46.36) first: front-desk.js reads them from the global.
		$js  = implode(
			"\n",
			array_map(
				function ( $file ) {
					return (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own scripts, inlined.
				},
				self::script_files( $view )
			)
		);

		include Clean_Room::path() . 'views/front-desk.php';
		exit;
	}

	/**
	 * Which screen the address opens straight away (a read-only switch,
	 * compared with literals): 'calc' for &calc=1 (the Calculator), 'voice'
	 * for &voice=1 (the Voice check, 0.46.38.1), '' otherwise. The Calculator
	 * wins when both are asked for, as before the Voice check.
	 *
	 * @param array $get The query ($_GET).
	 * @return string
	 */
	public static function view_param( $get ) {
		$get = is_array( $get ) ? $get : array();
		if ( isset( $get['calc'] ) && '1' === $get['calc'] ) {
			return 'calc';
		}
		if ( isset( $get['voice'] ) && '1' === $get['voice'] ) {
			return 'voice';
		}
		return '';
	}

	/**
	 * The scripts inlined into the page, in order: the plugin's dates, the
	 * dose maths and the Unpack screens (0.46.36) first — front-desk.js
	 * reads them from the global — and, on the Voice check's own address
	 * only (0.46.38.1), its script just before front-desk.js, which mounts it.
	 *
	 * @param string $view view_param()'s answer.
	 * @return string[] Full paths.
	 */
	public static function script_files( $view ) {
		$files = array(
			FISHOTEL_MISC_PATH . 'admin/js/fishotel-dates.js',
			Clean_Room::path() . 'js/dose-math.js',
			Clean_Room::path() . 'js/front-desk-unpack.js',
		);
		if ( 'voice' === $view ) {
			$files[] = Clean_Room::path() . 'js/front-desk-voice.js';
		}
		$files[] = Clean_Room::path() . 'js/front-desk.js';
		return $files;
	}

	/**
	 * The strings the page shows (so they can be translated like the rest).
	 *
	 * @return array<string, string|array> Flat strings, plus doseStrings — the words of the sum (Dose::strings()).
	 */
	public static function i18n() {
		return array(
			'arrival'     => __( 'Arrival', 'fishotel-misc-plugin' ),
			'move'        => __( 'Move', 'fishotel-misc-plugin' ),
			'lost'        => __( 'Lost', 'fishotel-misc-plugin' ),
			'lostOne'     => __( '−1 lost', 'fishotel-misc-plugin' ),
			'shipped'     => __( 'Shipped', 'fishotel-misc-plugin' ),
			// Reserved → Pull today → Shipped (the day's list).
			'pullToday'   => __( 'Pull today', 'fishotel-misc-plugin' ),
			'tankCap'     => __( 'Tank %d', 'fishotel-misc-plugin' ),
			'shippedWord' => __( 'Shipped', 'fishotel-misc-plugin' ),
			'pullNothing' => __( 'No fish ship today.', 'fishotel-misc-plugin' ),
			'tankNotKnown' => __( 'Tank not known', 'fishotel-misc-plugin' ),
			'fixOnTodo'   => __( 'on the To do tab', 'fishotel-misc-plugin' ),
			'reserveDots'  => __( 'Reserve…', 'fishotel-misc-plugin' ),
			'reserveTitle' => __( 'Reserve by hand', 'fishotel-misc-plugin' ),
			'reserveWho'   => __( 'For whom? A customer of the shop (name or e-mail) — or type any name', 'fishotel-misc-plugin' ),
			'reserveNote'  => __( 'Note (optional), e.g. paying Friday', 'fishotel-misc-plugin' ),
			'reserveHint'  => __( 'Held fish stay in the tank and are not for sale to anybody else until you press End hold. The customer\'s own paid order takes them by itself.', 'fishotel-misc-plugin' ),
			'readyOf'      => __( 'of %d ready', 'fishotel-misc-plugin' ),
			'holdHowMany'  => __( 'How many (%d ready)', 'fishotel-misc-plugin' ),
			'holdAccount'  => __( 'Tied to the customer account of %s — their own paid order takes these fish.', 'fishotel-misc-plugin' ),
			'holdTyped'    => __( 'A name typed, no account: no order takes these by itself — you will be asked when one comes in.', 'fishotel-misc-plugin' ),
			'holdShipped'  => __( 'These were held for %s (the hold goes down by them)', 'fishotel-misc-plugin' ),
			'reservedBadge' => __( 'reserved', 'fishotel-misc-plugin' ),
			'heldByHand'   => __( 'Held by hand', 'fishotel-misc-plugin' ),
			'release'      => __( 'End hold', 'fishotel-misc-plugin' ),
			'customerAcct' => __( 'customer', 'fishotel-misc-plugin' ),
			'moveReserved' => __( '%d not reserved: they move without touching an order or a hold; the reserved fish stay with this group if only part of it moves (fish held by hand cannot be moved off in part — move the whole group, its hold goes along).', 'fishotel-misc-plugin' ),
			'cleared'     => __( 'Finished QT', 'fishotel-misc-plugin' ),
			'note'        => __( 'Note', 'fishotel-misc-plugin' ),
			'mic'         => __( 'Mic', 'fishotel-misc-plugin' ),
			'copper'      => __( 'Copper', 'fishotel-misc-plugin' ),
			'more'        => __( 'More', 'fishotel-misc-plugin' ),
			'save'        => __( 'Save', 'fishotel-misc-plugin' ),
			'cancel'      => __( 'Cancel', 'fishotel-misc-plugin' ),
			'back'        => __( 'Back', 'fishotel-misc-plugin' ),
			'undo'        => __( 'Undo', 'fishotel-misc-plugin' ),
			/* translators: %s: what the Undo takes back, e.g. "1 × Pajama Cardinal lost" */
			'undoWhat'    => __( 'Undo: %s', 'fishotel-misc-plugin' ),
			'undoLate'    => __( 'That can no longer be undone.', 'fishotel-misc-plugin' ), // The page's own answer once UNDO_WINDOW is over; act_undo() says the same.
			/* translators: %s: the last thing done on the page, e.g. "1 × Pajama Cardinal lost" */
			'lastDone'    => __( 'Last: %s', 'fishotel-misc-plugin' ),
			'justNow'     => __( 'just now', 'fishotel-misc-plugin' ),
			/* translators: %d: minutes */
			'minAgo'      => __( '%d min ago', 'fishotel-misc-plugin' ),
			/* translators: %d: hours */
			'hoursAgo'    => __( '%d h ago', 'fishotel-misc-plugin' ),
			'message'     => __( 'Message', 'fishotel-misc-plugin' ), // The heading of the whole message, opened from the status line.
			'saved'       => __( 'Saved', 'fishotel-misc-plugin' ),
			'undone'      => __( 'Undone', 'fishotel-misc-plugin' ),
			'empty'       => __( 'No fish in this tank', 'fishotel-misc-plugin' ),
			'whichFish'   => __( 'Which fish?', 'fishotel-misc-plugin' ),
			'allFish'     => __( 'All fish in this tank', 'fishotel-misc-plugin' ),
			'whereTo'     => __( 'Where to?', 'fishotel-misc-plugin' ),
			'howMany'     => __( 'How many?', 'fishotel-misc-plugin' ),
			'ofThem'      => __( 'of %d', 'fishotel-misc-plugin' ),
			'reason'      => __( 'Reason (optional)', 'fishotel-misc-plugin' ),
			'date'        => __( 'Date', 'fishotel-misc-plugin' ),
			'species'     => __( 'Species', 'fishotel-misc-plugin' ),
			'searchHint'  => __( 'Type a fish name…', 'fishotel-misc-plugin' ),
			'unlisted'    => __( 'Use as an unlisted fish', 'fishotel-misc-plugin' ),
			'near'        => __( 'similar spelling', 'fishotel-misc-plugin' ),
			'recent'      => __( 'Recent', 'fishotel-misc-plugin' ),
			'headCount'   => __( 'Full recount', 'fishotel-misc-plugin' ),
			'noteHint'    => __( 'What happened?', 'fishotel-misc-plugin' ),
			'listening'   => __( 'Listening…', 'fishotel-misc-plugin' ),
			'heard'       => __( 'Heard', 'fishotel-misc-plugin' ),
			'notThatFish' => __( 'Not that fish', 'fishotel-misc-plugin' ),
			'confirmNow'  => __( 'Confirm now', 'fishotel-misc-plugin' ),
			'confirmIn'   => __( 'Confirming in %d…', 'fishotel-misc-plugin' ),
			'typeInstead' => __( 'Or type it (the keyboard mic key dictates)', 'fishotel-misc-plugin' ),
			'noVoice'     => __( 'This browser has no speech recognition. Type the phrase instead — the keyboard\'s mic key dictates.', 'fishotel-misc-plugin' ),
			'go'          => __( 'Go', 'fishotel-misc-plugin' ),
			'error'       => __( 'Something went wrong. Try again.', 'fishotel-misc-plugin' ),
			'expired'     => __( 'Session expired — tap to reload.', 'fishotel-misc-plugin' ),
			'loggedOut'   => __( 'You are logged out — tap to log in again, then try again. Nothing was saved.', 'fishotel-misc-plugin' ),
			'offline'     => __( 'No connection — not saved. Try again.', 'fishotel-misc-plugin' ),
			'offlineRead' => __( 'No connection. Try again.', 'fishotel-misc-plugin' ),
			'sharesWater' => __( 'shares water with', 'fishotel-misc-plugin' ),
			'ownWater'    => __( 'its own water', 'fishotel-misc-plugin' ),
			'day'         => __( 'day %d', 'fishotel-misc-plugin' ),
			'inSince'     => __( 'Received %s', 'fishotel-misc-plugin' ),
			// Start QT late (0.46.36).
			'qtWaiting'      => __( 'waiting', 'fishotel-misc-plugin' ),
			'qtStarts'       => __( 'QT starts %s', 'fishotel-misc-plugin' ),
			'qtStarted'      => __( 'QT started %s', 'fishotel-misc-plugin' ),
			'receivedOn'     => __( 'received %s', 'fishotel-misc-plugin' ),
			'qtStartLabel'   => __( 'QT start', 'fishotel-misc-plugin' ),
			'qtSame'         => __( 'Same as Received', 'fishotel-misc-plugin' ),
			'qtToday'        => __( 'Today', 'fishotel-misc-plugin' ),
			'qtTomorrow'     => __( 'Tomorrow', 'fishotel-misc-plugin' ),
			'qtStartLate'    => __( 'Start QT late', 'fishotel-misc-plugin' ),
			'qtStartsOn'     => __( 'QT starts on', 'fishotel-misc-plugin' ),
			'qtStartToday'   => __( 'Start QT today', 'fishotel-misc-plugin' ),
			'qtWaitingStrip' => __( 'waiting for QT', 'fishotel-misc-plugin' ),
			'qtWaitLine'     => __( 'Waiting to start QT: %s.', 'fishotel-misc-plugin' ),
			'qtFedNothing'   => __( 'Fed; nothing is dosed for them yet.', 'fishotel-misc-plugin' ),
			'qtReadTitle'    => __( 'QT start → %s', 'fishotel-misc-plugin' ),
			'qtNowDay'       => __( 'now %1$s → %2$s', 'fishotel-misc-plugin' ),
			'qtNotChanged'   => __( 'Not changed: %s', 'fishotel-misc-plugin' ),
			'qtReceivedStays' => __( 'Received stays as it is. Nothing is dosed by itself.', 'fishotel-misc-plugin' ),
			'qtConfirm'      => __( 'Confirm', 'fishotel-misc-plugin' ),
			'qtTickOne'      => __( 'Tick a group first.', 'fishotel-misc-plugin' ),
			'qtTooMany'      => __( 'That is %d groups — set it on the fish order\'s QT start card.', 'fishotel-misc-plugin' ),
			'qtSayDay'       => __( 'Say the day, for example "start QT Monday".', 'fishotel-misc-plugin' ),
			'qtFinished'     => __( 'finished QT', 'fishotel-misc-plugin' ),
			'qtTooLong'      => __( 'received %s, more than 14 days ago', 'fishotel-misc-plugin' ),
			'noSize'         => __( 'No size', 'fishotel-misc-plugin' ),
			'readyOn'     => __( 'ready %s', 'fishotel-misc-plugin' ),
			'noSaleDate'  => __( 'No Ready to ship day set yet', 'fishotel-misc-plugin' ),
			'suggestedOn' => __( 'suggested %s', 'fishotel-misc-plugin' ),
			'stillInSpa'  => __( 'Ready to ship day passed, still in the Spa', 'fishotel-misc-plugin' ),
			'saleOwn'     => __( 'this group\'s own date', 'fishotel-misc-plugin' ),
			'saleBatch'   => __( 'from its fish order', 'fishotel-misc-plugin' ),
			'clearedOn'   => __( 'Finished QT %s', 'fishotel-misc-plugin' ),
			'live'        => __( 'live', 'fishotel-misc-plugin' ),
			'pickTank'    => __( 'Pick a tank', 'fishotel-misc-plugin' ),
			'spaTank'     => __( 'Check in to which Spa tank?', 'fishotel-misc-plugin' ),
			'allTanks'    => __( 'All tanks', 'fishotel-misc-plugin' ),
			'board'       => __( 'Systems board', 'fishotel-misc-plugin' ),
			'qtHere'      => __( 'in QT', 'fishotel-misc-plugin' ),
			'comingSoon'  => __( 'coming soon', 'fishotel-misc-plugin' ),
			'here'        => __( 'here', 'fishotel-misc-plugin' ),
			'emptyTank'   => __( 'empty', 'fishotel-misc-plugin' ),
			'noTables'    => __( 'The Systems tables are missing — deactivate and reactivate the plugin.', 'fishotel-misc-plugin' ),
			'today'       => __( 'Today', 'fishotel-misc-plugin' ),
			'todayDone'   => __( 'All done for today', 'fishotel-misc-plugin' ),
			'doa'         => __( 'Dead on arrival', 'fishotel-misc-plugin' ),
			'disease'     => __( 'Disease', 'fishotel-misc-plugin' ),
			'jumped'      => __( 'Jumped', 'fishotel-misc-plugin' ),
			'unknown'     => __( 'Unknown', 'fishotel-misc-plugin' ),
			'count'       => __( 'Count', 'fishotel-misc-plugin' ),
			'refresh'     => __( 'Refresh', 'fishotel-misc-plugin' ),
			'copperLast'  => __( 'Cu %s', 'fishotel-misc-plugin' ),
			'copperNone'  => __( 'no copper reading yet', 'fishotel-misc-plugin' ),
			'copperLow'   => __( 'too low', 'fishotel-misc-plugin' ),
			'copperHint'  => __( 'Reading (target %s, hold at %s or higher)', 'fishotel-misc-plugin' ),
			'ago'         => __( '%s ago', 'fishotel-misc-plugin' ),
			'clearedDate' => __( 'Finished QT on', 'fishotel-misc-plugin' ),
			'checkinDate' => __( 'Received on', 'fishotel-misc-plugin' ),
			'readyDate'   => __( 'Ready to ship on (this group)', 'fishotel-misc-plugin' ),
			'readyBatch'  => __( 'Empty = its fish order\'s Ready to ship day (%s).', 'fishotel-misc-plugin' ),
			/* translators: %s: the batch's sale date */
			'useBatchDate' => __( 'Use the fish order\'s date (%s)', 'fishotel-misc-plugin' ),
			'noOwnDate'   => __( 'No date', 'fishotel-misc-plugin' ),
			'readyNone'   => __( 'Empty = no Ready to ship day: its fish order has none yet (set it on the fish order: Systems → Fish orders → "Ready to ship").', 'fishotel-misc-plugin' ),
			'unsetDate'   => __( 'Still in QT', 'fishotel-misc-plugin' ),
			'dates'       => __( 'Dates', 'fishotel-misc-plugin' ),
			'tankNote'    => __( 'Tank note', 'fishotel-misc-plugin' ),
			'forFish'     => __( 'For one fish group', 'fishotel-misc-plugin' ),
			'notSpa'      => __( 'Arrivals go into a Spa tank', 'fishotel-misc-plugin' ),
			'todayToDo'   => __( 'Today · %d to do', 'fishotel-misc-plugin' ),
			'todayNone'   => __( 'Today · all done', 'fishotel-misc-plugin' ),
			'noFeeding'   => __( 'no feeding', 'fishotel-misc-plugin' ),
			'cuLow'       => __( 'copper low', 'fishotel-misc-plugin' ),
			'copperDosed' => __( 'dosed since — test again tomorrow', 'fishotel-misc-plugin' ),
			'whyMove'     => __( 'Why? (optional)', 'fishotel-misc-plugin' ),
			'clearBuilding' => __( 'Clear building', 'fishotel-misc-plugin' ),
			'bullying'    => __( 'Bullying', 'fishotel-misc-plugin' ),
			'pairing'     => __( 'Pairing', 'fishotel-misc-plugin' ),
			'other'       => __( 'Other', 'fishotel-misc-plugin' ),
			'dose'        => __( 'Dose', 'fishotel-misc-plugin' ),
			'medication'  => __( 'Medication', 'fishotel-misc-plugin' ),
			'amount'      => __( 'Amount', 'fishotel-misc-plugin' ),
			'wholeSystem' => __( 'Whole system — %s', 'fishotel-misc-plugin' ),
			'thisTank'    => __( 'This tank only', 'fishotel-misc-plugin' ),
			'noUndoDose'  => __( 'Logged wrong? Correct it on the day\'s list, under “Logged in this water today”.', 'fishotel-misc-plugin' ),
			'water'       => __( 'The water', 'fishotel-misc-plugin' ),
			'thisTankGal' => __( 'This tank only · %s', 'fishotel-misc-plugin' ),
			'howMuch'     => __( 'How much', 'fishotel-misc-plugin' ),
			'ownRate'     => __( 'usual', 'fishotel-misc-plugin' ),
			'dueToday'    => __( 'due today', 'fishotel-misc-plugin' ),
			'nowLabel'    => __( 'Now', 'fishotel-misc-plugin' ),
			'targetLabel' => __( 'Bring it to', 'fishotel-misc-plugin' ),
			'nowFrom'     => __( 'today\'s reading, %s', 'fishotel-misc-plugin' ),
			'nowNone'     => __( 'no reading today — type it', 'fishotel-misc-plugin' ),
			'nowAgain'    => __( 'dosed since the last reading — type a new one', 'fishotel-misc-plugin' ),
			'nowType'     => __( 'type the reading', 'fishotel-misc-plugin' ),
			'copperTargetChip' => __( 'target %s', 'fishotel-misc-plugin' ),
			'topupLabel'  => __( 'Top-up after a water change', 'fishotel-misc-plugin' ),
			'changedLabel' => __( 'I changed', 'fishotel-misc-plugin' ),
			'ofTheWater'  => __( 'of the water', 'fishotel-misc-plugin' ),
			'useResult'   => __( 'Use the result: %s', 'fishotel-misc-plugin' ),
			'alsoReading' => __( 'Saving also logs the copper reading %s (once).', 'fishotel-misc-plugin' ),
			/* translators: %s: the reading */
			'onlyReading' => __( 'Save logs the copper reading %s (once) — there is nothing to add.', 'fishotel-misc-plugin' ),
			'dosedToday'  => __( 'Already logged today: %1$s, at %2$s.', 'fishotel-misc-plugin' ),
			'dosedAfter'  => __( 'That went in after the reading — read the level again before adding more.', 'fishotel-misc-plugin' ),
			'noMeds'      => __( 'No medication is offered — add or bring one back in Systems → Settings → Medications.', 'fishotel-misc-plugin' ),
			'calculator'  => __( 'Calculator', 'fishotel-misc-plugin' ),
			'voiceCheckLink' => __( 'Voice check (practice)', 'fishotel-misc-plugin' ), // The tank picker's link to the Voice check (0.46.38.1).
			'calcHint'    => __( 'Any water — a bucket, a tub, a tank that is not set up. Nothing is saved.', 'fishotel-misc-plugin' ),
			'gallons'     => __( 'Gallons', 'fishotel-misc-plugin' ),
			'gallonsAsk'  => __( 'Type the gallons.', 'fishotel-misc-plugin' ),
			'systemChip'  => __( 'System · %s gal', 'fishotel-misc-plugin' ),
			'tankChip'    => __( 'Tank %1$d · %2$s gal', 'fishotel-misc-plugin' ),
			'openDose'    => __( 'Open the Dose sheet', 'fishotel-misc-plugin' ),
			'doseStrings' => Dose::strings(),
			'schedule'    => __( 'schedule', 'fishotel-misc-plugin' ),
			'size'        => __( 'Size', 'fishotel-misc-plugin' ),
			'sizeHint'    => __( 'optional', 'fishotel-misc-plugin' ),
			'notStandard' => __( 'not a standard size', 'fishotel-misc-plugin' ),
			'unknownFish' => __( 'Unknown fish (??)', 'fishotel-misc-plugin' ),
			'needsId'     => __( 'needs identifying', 'fishotel-misc-plugin' ),
			'identify'    => __( 'Identify', 'fishotel-misc-plugin' ),
			'correctFish' => __( 'Correct the fish', 'fishotel-misc-plugin' ),
			'identifyHint' => __( 'Pick the real fish and its size: the tank row, its fish order line and the remembered box share follow.', 'fishotel-misc-plugin' ),
			'existingAdd'    => __( 'Add fish already here', 'fishotel-misc-plugin' ),
			'existingShort'  => __( 'Already here', 'fishotel-misc-plugin' ),
			/* translators: %d: tank number */
			'existingSub'    => __( 'Fish that are already in Tank %d — straight in, without the quarantine step in the Spa. Anything not known stays Unknown.', 'fishotel-misc-plugin' ),
			'arrivedOn'      => __( 'Received on', 'fishotel-misc-plugin' ),
			'clearedOnQ'     => __( 'Finished QT on', 'fishotel-misc-plugin' ),
			'cameFrom'       => __( 'Where it came from', 'fishotel-misc-plugin' ),
			'supplier'       => __( 'Supplier', 'fishotel-misc-plugin' ),
			'origin'         => __( 'Origin', 'fishotel-misc-plugin' ),
			'unknownChoice'  => __( 'Unknown', 'fishotel-misc-plugin' ),
			'aDate'          => __( 'A date', 'fishotel-misc-plugin' ),
			'notClearedYet'  => __( 'Still in QT', 'fishotel-misc-plugin' ),
			'cleanCounts'    => __( 'A fish in a Clean Room tank counts as finished QT.', 'fishotel-misc-plugin' ),
			'arrivedUnknown' => __( 'Received: unknown', 'fishotel-misc-plugin' ),
			'clearedUnknown' => __( 'Finished QT: day not recorded', 'fishotel-misc-plugin' ),
			'dayUnknown'     => __( 'day ?', 'fishotel-misc-plugin' ),
			'treatUnknown'   => __( 'treatment day unknown — set the Received day', 'fishotel-misc-plugin' ),
			'alreadyHere'    => __( 'added as already here', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The strings of the temporary tanks' screens and of the day's list
	 * (merged into i18n() for the page).
	 *
	 * @return array<string, string>
	 */
	public static function temp_i18n() {
		return array(
			'tempNothing'        => __( 'Nothing is set up here.', 'fishotel-misc-plugin' ),
			'setUp'              => __( 'Set up', 'fishotel-misc-plugin' ),
			'setUpTitle'         => __( 'Set up a temporary tank', 'fishotel-misc-plugin' ),
			'setItUp'            => __( 'Set it up', 'fishotel-misc-plugin' ),
			'slotsFull'          => __( 'Every temporary slot is in use. Take one down, or add a slot in Settings → Layout.', 'fishotel-misc-plugin' ),
			'tempSlot'           => __( 'Slot', 'fishotel-misc-plugin' ),
			'tempName'           => __( 'Name', 'fishotel-misc-plugin' ),
			'tempNameHint'       => __( 'Hospital 1', 'fishotel-misc-plugin' ),
			'whatFor'            => __( 'What is it for?', 'fishotel-misc-plugin' ),
			'somethingElse'      => __( 'Something else', 'fishotel-misc-plugin' ),
			'whatForHint'        => __( 'in a few words', 'fishotel-misc-plugin' ),
			'tempKind'           => __( 'What kind of tank?', 'fishotel-misc-plugin' ),
			'kindQuarantine'     => __( 'Quarantine', 'fishotel-misc-plugin' ),
			'kindQuarantineHint' => __( 'for fish still in QT or under treatment', 'fishotel-misc-plugin' ),
			'kindClean'          => __( 'Clean', 'fishotel-misc-plugin' ),
			'kindCleanHint'      => __( 'for fish that finished QT', 'fishotel-misc-plugin' ),
			'gallons'            => __( 'Gallons', 'fishotel-misc-plugin' ),
			'treatment'          => __( 'Treatment', 'fishotel-misc-plugin' ),
			'noTreatment'        => __( 'No treatment, just watching', 'fishotel-misc-plugin' ),
			/* translators: %s: what the tank is for */
			'usedForThis'        => __( 'Used for %s:', 'fishotel-misc-plugin' ),
			/* translators: %s: what the tank is for */
			'noneForTag'         => __( 'No schedule is marked "%s" yet — pick any one, or no treatment.', 'fishotel-misc-plugin' ),
			'whatItDoes'         => __( 'What it does — nothing is saved yet:', 'fishotel-misc-plugin' ),
			'justFeeding'        => __( 'Only the daily feeding, while fish are in it.', 'fishotel-misc-plugin' ),
			'feedingToo'         => __( 'plus the daily feeding', 'fishotel-misc-plugin' ),
			'startDate'          => __( 'Treatment starts (day 1)', 'fishotel-misc-plugin' ),
			'takeDown'           => __( 'Take down', 'fishotel-misc-plugin' ),
			/* translators: %s: what is set up (its name, or the slot) */
			'takeDownAsk'        => __( 'Take %s down? The slot is free again; its history is kept.', 'fishotel-misc-plugin' ),
			'takeDownFish'       => __( 'Move the fish out first — then it can be taken down.', 'fishotel-misc-plugin' ),
			'scheduleEdit'       => __( 'Schedule', 'fishotel-misc-plugin' ),
			'thisTankOnly'       => __( 'This tank\'s own schedule: changes here are for this tank only — the saved schedule it was copied from does not change. Day 1 is the day treatment starts.', 'fishotel-misc-plugin' ),
			'addStep'            => __( 'Add a step', 'fishotel-misc-plugin' ),
			'stepName'           => __( 'Step', 'fishotel-misc-plugin' ),
			'stepDay'            => __( 'Day', 'fishotel-misc-plugin' ),
			'removeStep'         => __( 'Remove', 'fishotel-misc-plugin' ),
			'earlier'            => __( '−1 day', 'fishotel-misc-plugin' ),
			'later'              => __( '+1 day', 'fishotel-misc-plugin' ),
			'kindDose'           => __( 'dose', 'fishotel-misc-plugin' ),
			'kindTest'           => __( 'test', 'fishotel-misc-plugin' ),
			'kindWater'          => __( 'water change', 'fishotel-misc-plugin' ),
			'kindOther'          => __( 'other', 'fishotel-misc-plugin' ),
			'hospital'           => __( 'Hospital', 'fishotel-misc-plugin' ),
			'moveClearsHint'     => __( 'Still in QT: a move into the Clean Room — or into a clean temporary tank — marks the group Finished QT today.', 'fishotel-misc-plugin' ),
			/* translators: 1: the temporary tank, 2: the group(s) */
			'moveClearAsk'       => __( '%1$s is a CLEAN temporary tank. Moving %2$s into it marks it Finished QT today.', 'fishotel-misc-plugin' ),
			'moveAndClear'       => __( 'Move and finish QT', 'fishotel-misc-plugin' ),
			'todayList'          => __( 'Today\'s list', 'fishotel-misc-plugin' ),
			/* translators: %d: things left */
			'todoLeft'           => __( '%d things left to do', 'fishotel-misc-plugin' ),
			/* translators: %d: things left (one) */
			'todoLeftOne'        => __( '%d thing left to do', 'fishotel-misc-plugin' ),
			'todoAllDone'        => __( 'All done', 'fishotel-misc-plugin' ),
			'todoNothing'        => __( 'Nothing is due today', 'fishotel-misc-plugin' ),
			// What was missed in quarantine (0.46.39): the red box's own words (the lines and answers come with the list).
			'missedAnswered'     => __( 'Answered lately', 'fishotel-misc-plugin' ),
			'missedTakeBack'     => __( 'Take back', 'fishotel-misc-plugin' ),
			/* translators: 1: date, 2: date */
			'missedDay'          => __( 'Pick a day between %1$s and %2$s.', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'missedDayOne'       => __( 'Pick %s.', 'fishotel-misc-plugin' ),
			'missedAmount'       => __( 'How much went in? Type the amount.', 'fishotel-misc-plugin' ),
			'missedValue'        => __( 'Type the reading (0 to 10).', 'fishotel-misc-plugin' ),
			'missedReason'       => __( 'Why was it not done? A few words.', 'fishotel-misc-plugin' ),
			'missedDayLabel'     => __( 'Day', 'fishotel-misc-plugin' ),
			'missedAmountLabel'  => __( 'Amount', 'fishotel-misc-plugin' ),
			'missedAmountIfNone' => __( 'Amount, if none is logged that day', 'fishotel-misc-plugin' ),
			'missedUnit'         => __( 'Unit', 'fishotel-misc-plugin' ),
			'missedValueLabel'   => __( 'Copper reading', 'fishotel-misc-plugin' ),
			'missedReasonLabel'  => __( 'Why it was not done', 'fishotel-misc-plugin' ),
			'missedReasonHint'   => __( 'why? a few words', 'fishotel-misc-plugin' ),
			// A dose or reading on the day it was done, today's entries corrected (0.46.44).
			'lateDone'           => __( 'Done on another day?', 'fishotel-misc-plugin' ),
			'lateTested'         => __( 'Tested on another day?', 'fishotel-misc-plugin' ),
			'lateFoot'           => __( 'Log a dose or reading from an earlier day', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'lateSayDose'        => __( 'Log dose for %s', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'lateSayDone'        => __( 'Done on %s', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'lateSayReading'     => __( 'Log reading for %s', 'fishotel-misc-plugin' ),
			/* translators: %s: date */
			'lateSayIt'          => __( 'Log it for %s', 'fishotel-misc-plugin' ),
			'lateWhat'           => __( 'What', 'fishotel-misc-plugin' ),
			'lateHowMuch'        => __( 'How much', 'fishotel-misc-plugin' ),
			'lateReading'        => __( 'Reading', 'fishotel-misc-plugin' ),
			'lateNote'           => __( 'Note', 'fishotel-misc-plugin' ),
			'lateToday'          => __( 'Logged in this water today:', 'fishotel-misc-plugin' ),
			'lateEdit'           => __( 'Edit', 'fishotel-misc-plugin' ),
			/* translators: %s: the entry */
			'lateEditWhat'       => __( 'Edit: %s', 'fishotel-misc-plugin' ),
			'lateEditTitle'      => __( 'Edit this entry', 'fishotel-misc-plugin' ),
			'lateRemove'         => __( 'It never happened — remove', 'fishotel-misc-plugin' ),
			'lateRemoveTitle'    => __( 'Remove this entry', 'fishotel-misc-plugin' ),
			'lateRemoveYes'      => __( 'Yes, remove it', 'fishotel-misc-plugin' ),
			'lateKeep'           => __( 'No, keep it', 'fishotel-misc-plugin' ),
			'latePutBack'        => __( 'Put back', 'fishotel-misc-plugin' ),
			'lateWrong'          => __( 'Wrong medication or wrong building? Remove it and log the right one.', 'fishotel-misc-plugin' ),
			/* translators: 1: the feeding step, 2: number of tanks (one) */
			'feedOne'            => __( '%1$s — %2$d tank with fish', 'fishotel-misc-plugin' ),
			/* translators: 1: the feeding step, 2: number of tanks */
			'feedMany'           => __( '%1$s — %2$d tanks with fish', 'fishotel-misc-plugin' ),
			/* translators: %d: tanks still to feed */
			'leftN'              => __( '%d left', 'fishotel-misc-plugin' ),
			'theTanks'           => __( 'the tanks', 'fishotel-misc-plugin' ),
			/* translators: %s: "day 2 group" */
			'forThe'             => __( 'for the %s', 'fishotel-misc-plugin' ),
			/* translators: %s: reading */
			'flagLow'            => __( 'Copper %s — too low: dose to bring it up', 'fishotel-misc-plugin' ),
			'flagDue'            => __( 'copper reading due today', 'fishotel-misc-plugin' ),
			'flagOverdue'        => __( 'copper reading overdue', 'fishotel-misc-plugin' ),
			'flagNone'           => __( 'no reading yet', 'fishotel-misc-plugin' ),
			/* translators: 1: reading, 2: age */
			'flagLast'           => __( 'last one %1$s, %2$s ago', 'fishotel-misc-plugin' ),
			/* translators: %d: copper flags */
			'flagsN'             => __( '%d copper warnings', 'fishotel-misc-plugin' ),
			/* translators: %d: copper flags (one) */
			'flagsOne'           => __( '%d copper warning', 'fishotel-misc-plugin' ),
			'copperDosedShort'   => __( 'dosed since, test again tomorrow', 'fishotel-misc-plugin' ),
			'temporary'          => __( 'Temporary', 'fishotel-misc-plugin' ),
			/* translators: %d: fish */
			'fishN'              => __( '%d fish', 'fishotel-misc-plugin' ),
			'noFish'             => __( 'no fish in it', 'fishotel-misc-plugin' ),
			/* translators: %d: tanks (one) */
			'tanksOne'           => __( '%d tank with fish', 'fishotel-misc-plugin' ),
			/* translators: %d: tanks */
			'tanksMany'          => __( '%d tanks with fish', 'fishotel-misc-plugin' ),
			/* translators: %d: tank number */
			'tankN'              => __( 'tank %d', 'fishotel-misc-plugin' ),
			'nothingDueHere'     => __( 'Nothing is due on this tank today.', 'fishotel-misc-plugin' ),
			'noFishSystem'       => __( 'No fish in this system — nothing is due.', 'fishotel-misc-plugin' ),
			'nothingDueSystem'   => __( 'Nothing is due in this system today.', 'fishotel-misc-plugin' ),
			'notCounted'         => __( 'fish not counted yet', 'fishotel-misc-plugin' ),
			'andWord'            => __( 'and', 'fishotel-misc-plugin' ),
		);
	}

	/* ============================================================== */
	/*  Screen data                                                    */
	/* ============================================================== */

	/**
	 * Everything the page needs for one tank (or, without a tank, for the
	 * tank picker): the tank with its occupants (in the Board's order:
	 * by name, then size, then check-in), its to-do and its last
	 * copper reading, the destination grid, the tanks a check-in may go
	 * into, the recent species, the standard sizes (the Arrival sheet's
	 * dropdown), the medications offered (the Dose sheet's and the
	 * Calculator's — they need no tank), the day's list by water system
	 * (todoList), what the "Set up a temporary tank" sheet offers (temp),
	 * the settings the JS honours. The tank carries `dose`: what the Dose
	 * sheet starts with for the whole system and for this tank alone
	 * (Dose::sheet_data()) — a temporary tank has its own water only.
	 *
	 * @param int $tank_number Tank number (0 = picker).
	 * @return array
	 */
	public static function screen_data( $tank_number ) {
		return self::screen_from( new Store(), (int) $tank_number, Settings::get(), Clean_Room::today(), Store::tables_exist() );
	}

	/**
	 * screen_data() against a given store (the tests' stand-in runs it too).
	 *
	 * @param object $store       Store or stand-in.
	 * @param int    $tank_number Tank number (0 = picker).
	 * @param array  $settings    Settings.
	 * @param string $today       Site date.
	 * @param bool   $tables_ok   Whether the tables exist.
	 * @return array
	 */
	public static function screen_from( $store, $tank_number, array $settings, $today, $tables_ok = true ) {
		$medications = Medications::from_settings( $settings );

		$data = array(
			'today'       => $today,
			'saleDateMin' => Replay::SALE_DATE_MIN,
			'saleDateMax' => Replay::sale_date_max( $today ),
			'tablesOk'    => (bool) $tables_ok,
			'tank'        => null,
			'grid'        => array(),
			'spaTanks'    => array(),
			'recent'      => array(),
			'sizes'       => array(),
			'picks'       => array(
				'suppliers' => array(),
				'origins'   => array(),
			),
			'medications' => self::medications( $medications ),
			'todoList'    => null,
			'temp'        => null,
			'settings'    => array(
				'autoConfirmSeconds' => (int) $settings['auto_confirm_seconds'],
				'voiceEnabled'       => ! empty( $settings['voice_enabled'] ),
				'undoSeconds'        => Settings::UNDO_SECONDS,
				'undoWindow'         => self::UNDO_WINDOW, // The status line's Undo leaves before this ends.
				'reserveOn'          => Reserve_Shop::enabled( $settings ), // "Reserve…" by hand is offered (holds are hidden while it is off).
				'saleReadyDays'      => (int) $settings['sale_ready_days'], // The suggestion only (occupants carry saleSuggested).
				'copperFloor'        => (float) $settings['copper_floor'],
				'copperTarget'       => (float) $settings['copper_target'],
			),
		);

		if ( ! $data['tablesOk'] ) {
			return $data;
		}

		$protocols = Settings::protocols();
		$room      = $store->room( $today, $settings, $protocols );
		$tanks     = $room['tanks'];
		$buildings = $store->buildings();
		$current   = null;
		foreach ( $tanks as $tank ) {
			if ( (int) $tank['number'] === (int) $tank_number && 'offline' !== $tank['status'] ) {
				$current = $tank;
				break;
			}
		}

		$data['grid']     = self::grid( $buildings, $tanks, $current ? (int) $current['number'] : 0 );
		$data['spaTanks'] = self::spa_tanks( $tanks );
		$data['recent']   = $store->recent_species( 10 );
		$data['sizes']    = Sizes::standard( $store, $settings )['sizes'];
		$data['picks']    = self::picks( $store );
		$data['todoList'] = is_array( $room['todo'] ) ? self::todo_screen( $room['todo'], $settings ) : null;
		$data['temp']     = self::temp_sheet( $tanks, $protocols, $today );
		$missed           = isset( $room['todo']['missed'] ) && is_array( $room['todo']['missed'] ) ? $room['todo']['missed'] : array();
		if ( is_array( $data['todoList'] ) ) {
			// A dose or reading of an earlier day, today's entries (0.46.44): from the rows the room was read from.
			$data['todoList'] = Log_Edit::dress( $store, $data['todoList'], $missed, $today, $settings, true );
		}
		// What is on the shelf (0.46.40): no key at all while nothing is counted.
		$shelf = Shelf_Book::status( $store, $today, $settings, $protocols );
		if ( null !== $shelf ) {
			$data['shelf'] = Shelf_Book::screen( $shelf );
		}

		if ( ! $current ) {
			return $data;
		}

		// The Board's order — by name, then size, then check-in — with every group still its own row.
		$occupants = array();
		foreach ( Board_Lines::sort( (array) $current['occupants'], $data['sizes'] ) as $stay ) {
			$occupants[] = self::occupant( $stay, $data['sizes'] );
		}

		$copper = null;
		if ( ! empty( $current['copper'] ) ) {
			$ts     = (int) strtotime( $current['copper']['logged_at'] . ' UTC' );
			$copper = array(
				'value'    => (float) $current['copper']['value'],
				'loggedAt' => (string) $current['copper']['logged_at'],
				'ago'      => self::relative_age( max( 0, time() - $ts ) ),
				'state'    => self::tank_copper_state( $current, is_array( $room['todo'] ) ? $room['todo'] : array(), (float) $settings['copper_floor'] ),
			);
		}

		$building_row = array();
		foreach ( $buildings as $row ) {
			if ( (int) $row['id'] === (int) $current['building_id'] ) {
				$building_row = $row;
				break;
			}
		}
		$gallons = Layout::system_gallons( $building_row ? $building_row : $current['building'], $tanks );

		// A temporary tank is its own water: no system, the setup's own
		// gallons and schedule — and it behaves as what it was set up as.
		$slot         = Layout::is_slot( $current );
		$setup        = $slot && ! empty( $current['setup'] ) ? (array) $current['setup'] : null;
		$tank_gallons = $slot ? (int) ( $setup['gallons'] ?? 0 ) : (int) $current['gallons'];

		$data['tank'] = array(
			'id'          => (int) $current['id'],
			'number'      => (int) $current['number'],
			'title'       => $slot ? Temp_Tanks::title( $current, $today ) : Layout::tank_title( $current, $current['building'], $current['shares_with'] ),
			'path'        => $current['path'],
			'sizeLabel'   => (string) $current['size_label'],
			'gallons'     => $tank_gallons,
			'area'        => Temp_Tanks::effective_area( $current ),
			'areaLabel'   => Layout::area_label( $current['building']['area'] ),
			'building'    => Layout::building_label( $current['building'] ),
			'buildingId'  => (int) $current['building_id'],
			'isSpa'       => 'spa' === Temp_Tanks::effective_area( $current ),
			'ownWater'    => $slot,
			'sharesWith'  => $current['shares_with'],
			'system'      => array(
				'gallons'  => $gallons,
				'label'    => Layout::system_label( $gallons ),
				'schedule' => $slot ? ( $setup ? Temp_Tanks::schedule_label( $setup ) : '' ) : Protocol::template_for( $building_row ? $building_row : array(), $protocols ),
			),
			'dose'        => Dose::sheet_data( Medications::active( $medications ), Dose::waters( $store, $current, $today, $settings, $protocols ), $settings, $medications ),
			'occupants'   => $occupants,
			'todo'        => array_values( (array) $current['todo'] ),
			// No Feed today because fish ship from this water: what the Today strip says (strip, fed), or null.
			'fast'        => isset( $current['fast'] ) && is_array( $current['fast'] ) ? $current['fast'] : null,
			'copper'      => $copper,
			'url'         => Clean_Room::front_desk_url( (int) $current['number'] ),
			'temp'        => $slot ? self::slot_screen( $current, $today ) : null,
		);
		$late = Log_Edit::tank_place( $store, $current, $missed, $today );
		if ( null !== $late ) {
			$data['tank']['late'] = $late; // "Tested on another day?" on the Copper screen (0.46.44).
		}
		// Something missed in this tank's water (0.46.39): the red strip under its title, linked to the day's list.
		$strip = isset( $room['todo']['missed'] ) && is_array( $room['todo']['missed'] ) ? Missed::strip_text( $room['todo']['missed'], Missed::tank_water( $current ) ) : '';
		if ( '' !== $strip ) {
			$data['tank']['missed'] = $strip;
		}

		return $data;
	}

	/**
	 * The choices the "Add fish already here" sheet offers for where the
	 * fish came from: the suppliers and the origins the fish orders
	 * already name (at most 12 of each; anything else is typed).
	 *
	 * @param object $store Store or stand-in.
	 * @return array{suppliers: string[], origins: string[]}
	 */
	public static function picks( $store ) {
		$lists = method_exists( $store, 'order_pick_lists' ) ? (array) $store->order_pick_lists() : array();
		$clip  = static function ( $list ) {
			return array_slice( array_values( array_filter( array_map( 'strval', (array) $list ), 'strlen' ) ), 0, 12 );
		};
		return array(
			'suppliers' => $clip( $lists['suppliers'] ?? array() ),
			'origins'   => $clip( $lists['origins'] ?? array() ),
		);
	}

	/**
	 * What the page knows about a slot: its name ("TEMP 1"), whether it is
	 * free, and — when something is set up in it — the setup with its own
	 * steps, each with the days it falls on.
	 *
	 * @param array  $tank  Hydrated slot with its occupants.
	 * @param string $today Site date.
	 * @return array
	 */
	public static function slot_screen( array $tank, $today ) {
		$setup = ! empty( $tank['setup'] ) ? (array) $tank['setup'] : null;
		$out   = array(
			'slot'  => Layout::slot_of( $tank ),
			'label' => Layout::slot_name( Layout::slot_of( $tank ) ),
			'free'  => null === $setup,
			'setup' => null,
		);
		if ( ! $setup ) {
			return $out;
		}

		$steps = array();
		$kept  = (array) $setup['steps'];
		foreach ( Temp_Tanks::steps_on( $kept, (string) ( $setup['start_date'] ?? '' ) ) as $index => $step ) { // On this tank's own days.
			$steps[] = array(
				'index' => (int) $index,
				'label' => (string) $step['label'],
				'kind'  => (string) $step['kind'],
				'day'   => (int) $step['day'],
				'when'  => 'feed' === (string) $step['kind'] ? __( 'daily', 'fishotel-misc-plugin' ) : Temp_Tanks::when_on( $kept[ $index ], $step ),
				'note'  => (string) $step['note'],
			);
		}

		$out['setup'] = array(
			'id'        => (int) $setup['id'],
			'name'      => (string) $setup['name'],
			'purpose'   => (string) $setup['purpose'],
			'kind'      => (string) $setup['kind'],
			'kindLabel' => Temp_Tanks::kind_label( $setup['kind'] ),
			'gallons'   => (int) $setup['gallons'],
			'schedule'  => Temp_Tanks::schedule_label( $setup ),
			'startDate' => (string) $setup['start_date'],
			'day'       => Temp_Tanks::day( $setup, $today ),
			'dayText'   => Temp_Tanks::day_text( $setup, $today ),
			'note'      => (string) $setup['note'],
			'steps'     => $steps,
			'seen'      => Temp_Tanks::seen( $setup ),
			'empty'     => empty( $tank['occupants'] ),
		);

		return $out;
	}

	/**
	 * What the "Set up a temporary tank" sheet offers: the free slots, the
	 * "what is it for" tags that exist, and every treatment template with
	 * the tags it carries and what it does (which medications, on which
	 * days) — shown before anything is saved.
	 *
	 * @param array[] $tanks     Hydrated tanks.
	 * @param array   $protocols Settings::protocols().
	 * @param string  $today     Site date.
	 * @return array
	 */
	public static function temp_sheet( array $tanks, array $protocols, $today ) {
		$map  = Temp_Tanks::tags( $protocols );
		$free = array();
		foreach ( Temp_Tanks::free_slots( $tanks ) as $tank ) {
			$free[] = array(
				'number' => (int) $tank['number'],
				'label'  => Layout::tank_label( $tank ),
				'url'    => Clean_Room::front_desk_url( (int) $tank['number'] ),
			);
		}
		$templates = array();
		foreach ( (array) $protocols['templates'] as $name => $steps ) {
			$templates[] = array(
				'name'    => (string) $name,
				'tags'    => isset( $map[ (string) $name ] ) ? $map[ (string) $name ] : array(),
				'preview' => Temp_Tanks::preview( (array) $steps ),
			);
		}

		return array(
			'slots'     => count( Temp_Tanks::slots( $tanks ) ),
			'free'      => $free,
			'tags'      => Temp_Tanks::all_tags( $map ),
			'templates' => $templates,
			'startMin'  => Replay::add_days( $today, -Temp_Tanks::START_BACK ),
			'startMax'  => Replay::add_days( $today, Temp_Tanks::START_AHEAD ),
		);
	}

	/**
	 * A tank's copper as its screen shows it: ok / low against the floor,
	 * or 'dosed' when the reading is low but its water (the building's
	 * system, or a temporary tank's own) was dosed with copper after that
	 * reading — the day's list knows (Todo::after_dose()).
	 *
	 * @param array $tank  Hydrated tank (id, building_id, copper).
	 * @param array $list  Today's list (blocks with copper).
	 * @param float $floor The copper floor.
	 * @return string ok|low|dosed|none
	 */
	public static function tank_copper_state( array $tank, array $list, $floor ) {
		$value = isset( $tank['copper']['value'] ) ? (float) $tank['copper']['value'] : null;
		$state = Protocol::copper_state( $value, (float) $floor );
		if ( 'low' !== $state ) {
			return $state;
		}
		foreach ( (array) ( $list['blocks'] ?? array() ) as $block ) {
			$mine = 'temp' === ( $block['type'] ?? '' )
				? (int) ( $block['tank_id'] ?? 0 ) === (int) ( $tank['id'] ?? 0 )
				: (int) ( $block['building_id'] ?? 0 ) === (int) ( $tank['building_id'] ?? 0 );
			if ( $mine && 'dosed' === ( $block['copper']['state'] ?? '' ) && strcmp( (string) ( $tank['copper']['logged_at'] ?? '' ), (string) ( $block['copper']['logged_at'] ?? '' ) ) <= 0 ) {
				return 'dosed';
			}
		}
		return $state;
	}

	/**
	 * The day's list as the page shows it: Todo::build() with the age of
	 * every copper reading in words — and, when something was missed in
	 * quarantine (0.46.39), the red box as the phone draws it
	 * (Missed::screen(): the lines, their answers, the answers of the last
	 * days); nothing of it on a day with nothing to say.
	 *
	 * @param array $list     Todo::build().
	 * @param array $settings Settings (the units an answer's amount is in).
	 * @return array
	 */
	public static function todo_screen( array $list, array $settings = array() ) {
		$ago = static function ( $logged_at ) {
			return '' !== (string) $logged_at ? self::relative_age( max( 0, time() - (int) strtotime( $logged_at . ' UTC' ) ) ) : '';
		};
		foreach ( $list['blocks'] as $b => $block ) {
			$list['blocks'][ $b ]['copper']['ago'] = $ago( $block['copper']['logged_at'] );
			$list['blocks'][ $b ]['url']           = 'temp' === $block['type'] ? Clean_Room::front_desk_url( (int) $block['number'] ) : '';
		}
		foreach ( $list['flags'] as $f => $flag ) {
			$list['flags'][ $f ]['ago'] = $ago( $flag['logged_at'] );
		}
		$list['text'] = Todo::headline( $list );
		if ( ! empty( $list['pull'] ) && is_array( $list['pull'] ) ) {
			// The phone's words, worked out once here — no hint of its own when the feeding line above already
			// says what to do about a fish whose tank is not known.
			$list['pull'] = Reserve::pull_words( $list['pull'], ! empty( $list['fast']['hint'] ) );
		}
		$list['lost_text'] = ! empty( $list['lost'] ) ? Reserve::lost_text( Reserve_Shop::lost_fish( (array) $list['lost'] ) ) : '';
		if ( isset( $list['missed'] ) ) {
			$unchecked = is_array( $list['missed'] ) ? Missed::not_checked_text( $list['missed'] ) : '';
			if ( '' !== $unchecked ) {
				$list['not_checked_text'] = $unchecked; // Fish in or back from a temporary tank: not checked (0.46.39) — its own key, quiet.
				// 0.46.39.1: the same block as lines — one per fish order and reason, the fish behind a line a tap away.
				$list['not_checked'] = array(
					'head'  => Missed::not_checked_head(),
					'lines' => array_map(
						static function ( array $line ) {
							return array(
								'text' => (string) $line['text'],
								'more' => (string) $line['more'],
								'fish' => array_values( array_column( (array) $line['fish'], 'text' ) ),
							);
						},
						Missed::not_checked_lines( $list['missed'] )
					),
					'foot'  => Missed::not_checked_foot(),
				);
			}
			$missed = is_array( $list['missed'] ) ? Missed::screen( $list['missed'], (string) ( $list['date'] ?? '' ), $settings ) : array();
			unset( $list['missed'] );
			if ( $missed ) {
				$list['missed'] = $missed; // What was missed in quarantine (0.46.39): the red box first on the list.
			}
		}
		return $list;
	}

	/**
	 * The medications the Dose sheet and the Calculator offer (the ones not
	 * retired), as the page reads them: how each is dosed, its rate, its
	 * named doses and its measure. The sums are the page's (js/dose-math.js).
	 *
	 * @param array|null $list key => medication (null = the list in use).
	 * @return array[] key, label, short, unit, mode, rate, per, levelUnit, copper, doses, measure.
	 */
	public static function medications( $list = null ) {
		$out = array();
		foreach ( Medications::active( is_array( $list ) ? $list : Medications::current() ) as $medication ) {
			$out[] = array(
				'key'       => (string) $medication['key'],
				'label'     => (string) $medication['label'],
				'short'     => (string) $medication['short'],
				'unit'      => (string) $medication['unit'],
				'mode'      => (string) $medication['mode'],
				'rate'      => (float) $medication['rate'],
				'per'       => (float) $medication['per'],
				'levelUnit' => (string) $medication['level_unit'],
				'copper'    => Medications::is_copper( $medication ),
				'doses'     => array_values( (array) $medication['doses'] ),
				'measure'   => $medication['measure'],
			);
		}
		return $out;
	}

	/**
	 * One occupant for the page.
	 *
	 * @param array        $stay  Hydrated stay.
	 * @param array[]|null $sizes The standard sizes (null = a stored size is not checked against them).
	 * @return array
	 */
	public static function occupant( array $stay, $sizes = null ) {
		$size  = Sizes::of( $stay, $sizes );
		$state = Reserve::state( $stay ); // The one rule the Board and the Stays tab read too.
		return array(
			'stayId'          => (int) $stay['id'],
			'species'         => (string) $stay['species'],
			'size'            => $size ? $size['label'] : '',
			'sizeSlug'        => $size ? $size['slug'] : '',
			'sizeStandard'    => $size ? $size['standard'] : true,
			'productId'       => $stay['product_id'],
			'qtyLive'         => (int) $stay['qty_live'],
			'qtyArrived'      => (int) $stay['qty_arrived'],
			'day'             => $stay['day'],
			'status'          => (string) $stay['status'],
			'stateLabel'      => Reserve::state_words( $state['shown'] )['label'], // The Board's word for the same state, true for where the fish stand.
			'badge'           => $state['shown'], // Every fish alive reserved (orders, by hand) or on an unpaid invoice, for sale or not: never READY or FINISHED QT; never IN QT in a Clean Room tank.
			'unrecorded'      => $state['unrecorded'] ? Reserve::unrecorded_words()['label'] : '', // FINISHED QT with no day on record: "day not recorded".
			'checkinDate'     => (string) $stay['checkin_date'],
			'checkinUnknown'  => ! empty( $stay['checkin_unknown'] ),
			// Start QT late (0.46.36): the QT start only when later than Received ('' otherwise), its own day, and whether it waits.
			'qtStart'         => ! empty( $stay['qt_start_late'] ) ? (string) $stay['qt_start_date'] : '',
			'qtOwn'           => Replay::is_date( $stay['qt_start_override'] ?? null ) ? (string) $stay['qt_start_override'] : '',
			'qtWaiting'       => ! empty( $stay['qt_waiting'] ),
			'clearedDate'     => $stay['cleared_date'],
			'clearedUnknown'  => ! empty( $stay['cleared_unknown'] ),
			'existing'        => Store::SOURCE_EXISTING === (string) ( $stay['source'] ?? '' ),
			'saleReadyDate'   => Replay::is_date( $stay['sale_ready_date'] ?? null ) ? (string) $stay['sale_ready_date'] : '',
			'saleReadyManual' => $stay['sale_ready_override'] ?? null,
			'saleSource'      => (string) ( $stay['sale_date_source'] ?? '' ),
			'batchSaleDate'   => $stay['batch_sale_date'] ?? null,
			'saleSuggested'   => (string) ( $stay['sale_ready_suggested'] ?? '' ),
			'saleReady'       => ! empty( $stay['sale_ready'] ),
			'readyInSpa'      => Reserve::late_in_spa( $stay ), // Never "still in QT" for a group standing in a Clean Room tank.
			// ACTION NEEDED (Past_Due, worked out by the room): the tag, and one red line per day that is past due.
			'actionLabel'     => Past_Due::is( $stay ) ? Past_Due::words()['label'] : '',
			'pastDue'         => array_column( Past_Due::of( $stay ), 'text' ),
			'pastDueCases'    => Past_Due::cases( $stay ),
			'needsId'         => ! empty( $stay['needs_id'] ),
			// Ready → Reserved → Shipped: "5 ready · 2 reserved (#1234)", and what the hand "Shipped" says.
			'reserved'        => (int) ( $stay['reserved'] ?? 0 ),
			'ready'           => Reserve::ready( $stay ),
			'reservedFor'     => ! empty( $stay['reserved_orders'] ) ? '#' . implode( ', #', array_map( 'strval', (array) $stay['reserved_orders'] ) ) : '',
			'reservedText'    => Reserve::stage_text( $stay ),
			// Held for invoices not paid yet: "1 held for Maria Testwell's invoice (12/1/26), not paid yet" ('' when none).
			'onInvoice'       => (int) $state['invoiced'],
			'invoiceText'     => implode( ' · ', array_column( Reserve::invoice_texts( $stay ), 'text' ) ),
			'invoiceTexts'    => array_column( Reserve::invoice_texts( $stay ), 'text' ), // One tag per invoice (never joined into one pill).
			// More fish on invoices than are here (one fish on two invoices, a split, a loss): what is wrong and what to do.
			'overText'        => Reserve::over_text( array( $stay ) ),
			// Held by hand: who for, how long (an old one stands out), the note — each with Release.
			'holds'           => self::holds_shown( (array) ( $stay['reserved_holds'] ?? array() ) ),
			'soldNote'        => trim( Reserve::sold_note( max( 0, (int) ( $stay['reserved'] ?? 0 ) - Reserve::hand_total( (array) ( $stay['reserved_holds'] ?? array() ) ) ), (array) ( $stay['reserved_orders'] ?? array() ) ) . ' ' . Reserve::hand_note( (array) ( $stay['reserved_holds'] ?? array() ) ) ),
		);
	}

	/**
	 * A group's holds by hand as the phone shows them: "2 for Mike S. —
	 * by hand, 3 days ago", the note, whether it is old.
	 *
	 * @param array[] $holds Holds::shown() rows.
	 * @return array[] id, who, qty, text, note, old.
	 */
	public static function holds_shown( array $holds ) {
		$now = time();
		$out = array();
		foreach ( $holds as $hold ) {
			if ( ! is_array( $hold ) ) {
				continue;
			}
			$out[] = array(
				'id'   => (int) ( $hold['id'] ?? 0 ),
				'who'  => (string) ( $hold['who'] ?? '' ),
				'qty'  => (int) ( $hold['qty'] ?? 0 ),
				'text' => (int) ( $hold['qty'] ?? 0 ) . ' × ' . Reserve::hold_label( $hold, $now ),
				'note' => (string) ( $hold['note'] ?? '' ),
				'old'  => Holds::is_old( $hold, $now ),
			);
		}
		return $out;
	}

	/**
	 * "2 h" / "35 min" / "3 d".
	 *
	 * @param int $seconds Age.
	 * @return string
	 */
	public static function relative_age( $seconds ) {
		$seconds = (int) $seconds;
		if ( $seconds < 60 ) {
			return __( 'moments', 'fishotel-misc-plugin' );
		}
		if ( $seconds < 3600 ) {
			/* translators: %d: minutes */
			return sprintf( __( '%d min', 'fishotel-misc-plugin' ), (int) floor( $seconds / 60 ) );
		}
		if ( $seconds < 86400 ) {
			/* translators: %d: hours */
			return sprintf( __( '%d h', 'fishotel-misc-plugin' ), (int) floor( $seconds / 3600 ) );
		}
		/* translators: %d: days */
		return sprintf( __( '%d d', 'fishotel-misc-plugin' ), (int) floor( $seconds / 86400 ) );
	}

	/**
	 * The destination grid: area → buildings → tanks, empty tanks first,
	 * the current tank flagged, buildings with a group whose badge reads
	 * IN QT flagged (a Spa word: never a building of the Clean Room). The
	 * temporary tanks are a group of their own: each slot says what it is
	 * called ('title'), what is set up in it ('sub'), whether it is free
	 * and whether it is a clean tank — a move of a quarantine group into
	 * a clean one clears it.
	 *
	 * @param array[] $buildings Buildings.
	 * @param array[] $tanks     Tanks with occupants.
	 * @param int     $current   Current tank number.
	 * @return array[]
	 */
	public static function grid( array $buildings, array $tanks, $current ) {
		$groups = Layout::group( $buildings, $tanks );
		$out    = array();

		foreach ( $groups as $area => $group ) {
			$area_entry = array(
				'area'      => $area,
				'label'     => $group['label'],
				'buildings' => array(),
			);
			foreach ( $group['buildings'] as $entry ) {
				$building = $entry['building'];
				$in_qt    = 0;
				$list     = array();
				foreach ( $entry['tanks'] as $tank ) {
					if ( 'offline' === $tank['status'] ) {
						continue;
					}
					// IN QT is a Spa word: count the groups whose badge reads IN QT where they stand (Reserve::state()), not
					// the stored status — a group in a Clean Room tank with no Finished QT day on record reads FINISHED QT,
					// "day not recorded", and its building is never flagged "in QT".
					foreach ( (array) ( $tank['occupants'] ?? array() ) as $stay ) {
						if ( ! is_array( $stay ) ) {
							continue;
						}
						if ( '' === (string) ( $stay['stand_area'] ?? '' ) ) {
							$stay['stand_area'] = (string) Temp_Tanks::effective_area( $tank );
						}
						if ( 'in_qt' === Reserve::state( $stay )['shown'] ) {
							$in_qt++;
						}
					}
					$slot   = Layout::is_slot( $tank );
					$setup  = $slot && ! empty( $tank['setup'] ) ? (array) $tank['setup'] : null;
					$list[] = array(
						'id'        => (int) $tank['id'],
						'number'    => (int) $tank['number'],
						'level'     => (int) $tank['level'],
						'sizeLabel' => (string) $tank['size_label'],
						'empty'     => empty( $tank['occupants'] ),
						'count'     => count( (array) ( $tank['occupants'] ?? array() ) ),
						'fish'      => array_sum( array_map( 'intval', array_column( (array) ( $tank['occupants'] ?? array() ), 'qty_live' ) ) ),
						'current'   => (int) $tank['number'] === (int) $current,
						'url'       => Clean_Room::front_desk_url( (int) $tank['number'] ),
						'temp'      => $slot,
						'free'      => $slot && null === $setup,
						'clean'     => 'clean' === Temp_Tanks::effective_area( $tank ),
						'title'     => $slot ? Layout::slot_name( Layout::slot_of( $tank ) ) : '',
						'sub'       => $setup ? trim( ( '' !== trim( (string) $setup['name'] ) ? trim( (string) $setup['name'] ) . ' · ' : '' ) . strtolower( Temp_Tanks::kind_label( $setup['kind'] ) ) ) : '',
					);
				}
				usort(
					$list,
					static function ( $a, $b ) {
						if ( $a['empty'] !== $b['empty'] ) {
							return $a['empty'] ? -1 : 1;
						}
						return $a['number'] <=> $b['number'];
					}
				);
				$area_entry['buildings'][] = array(
					'id'     => (int) $building['id'],
					'number' => (int) $building['number'],
					'label'  => $entry['label'],
					'status' => (string) $building['status'],
					'inQt'   => $in_qt,
					'temp'   => Layout::is_own_water( $building ),
					'tanks'  => $list,
				);
			}
			$out[] = $area_entry;
		}

		return $out;
	}

	/**
	 * The tanks a check-in may go into — the Spa tanks and any QUARANTINE
	 * temporary tank ('title' names it: "TEMP 1") —, empty ones first.
	 *
	 * @param array[] $tanks Tanks with occupants.
	 * @return array[]
	 */
	public static function spa_tanks( array $tanks ) {
		$out = array();
		foreach ( $tanks as $tank ) {
			if ( ! Temp_Tanks::takes_arrivals( $tank ) ) {
				continue;
			}
			$entry = array(
				'number'    => (int) $tank['number'],
				'label'     => Layout::building_label( $tank['building'] ),
				'buildingId' => (int) ( $tank['building_id'] ?? 0 ), // 0.46.38.1 review: which building's orders this tank takes.
				'sizeLabel' => (string) $tank['size_label'],
				'empty'     => empty( $tank['occupants'] ),
				'count'     => count( (array) $tank['occupants'] ),
			);
			if ( Layout::is_slot( $tank ) ) {
				$entry['title'] = Layout::slot_name( Layout::slot_of( $tank ) );
			}
			$out[] = $entry;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				if ( $a['empty'] !== $b['empty'] ) {
					return $a['empty'] ? -1 : 1;
				}
				return $a['number'] <=> $b['number'];
			}
		);
		return $out;
	}

	/* ============================================================== */
	/*  AJAX guards                                                    */
	/* ============================================================== */

	/**
	 * Capability + nonce, or die with JSON.
	 */
	private static function guard() {
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'fishotel-misc-plugin' ) ), 403 );
		}
		check_ajax_referer( self::NONCE, 'nonce' );
	}

	/**
	 * A sanitised string from the (unslashed) payload.
	 *
	 * @param array  $raw Payload.
	 * @param string $key Key.
	 * @param int    $max Max length.
	 * @return string
	 */
	private static function text( array $raw, $key, $max = 200 ) {
		$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? sanitize_text_field( (string) $raw[ $key ] ) : '';
		return (string) substr( $value, 0, $max );
	}

	private static function int( array $raw, $key, $default = 0 ) {
		return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ? (int) $raw[ $key ] : (int) $default;
	}

	/**
	 * The event_at (UTC) for a chosen site date: now when it is today,
	 * noon site time otherwise.
	 *
	 * @param string $date  Y-m-d.
	 * @param string $today Y-m-d.
	 * @return string
	 */
	public static function event_at_for_date( $date, $today ) {
		if ( ! Replay::is_date( $date ) || $date === $today ) {
			return gmdate( 'Y-m-d H:i:s' );
		}
		return Store::site_noon_utc( $date );
	}

	/* ============================================================== */
	/*  AJAX: act                                                      */
	/* ============================================================== */

	/**
	 * The one write action.
	 */
	public function ajax_act() {
		self::guard();

		$raw   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$act   = isset( $raw['act'] ) ? sanitize_key( $raw['act'] ) : '';
		$via   = isset( $raw['via'] ) ? sanitize_key( $raw['via'] ) : 'qr';
		$via   = in_array( $via, array( 'voice', 'qr', 'manual' ), true ) ? $via : 'qr';
		$tankn = self::int( $raw, 'tank' );

		if ( ! Store::tables_exist() ) {
			wp_send_json_error( array( 'message' => __( 'The Systems tables are missing — deactivate and reactivate the plugin.', 'fishotel-misc-plugin' ) ), 500 );
		}

		if ( 'existing' === $act && ! Store::schema_current() ) {
			// An unknown check-in needs the 1.7 tables; the upgrade runs on the next page load.
			wp_send_json_error( array( 'message' => __( 'The Systems tables are being upgraded — reload the page and try again.', 'fishotel-misc-plugin' ) ), 503 );
		}

		$store    = new Store();
		$settings = Settings::get();
		$today    = Clean_Room::today();
		$tank     = $tankn > 0 ? $store->tank_by_number( $tankn ) : null;

		if ( ! in_array( $act, array_merge( array( 'undo', 'alias', self::MISSED_ACT ), Log_Edit::ACTS, self::UNPACK_ACTS ), true ) && ! in_array( $act, Temp_Tanks::ACTS, true ) && ! ( 'qtstart' === $act && self::int( $raw, 'early_order' ) > 0 ) && ( ! $tank || 'offline' === $tank['status'] ) ) {
			wp_send_json_error( array( 'message' => __( 'That tank is not in the layout.', 'fishotel-misc-plugin' ) ), 400 );
		}

		$ctx = array(
			'store'    => $store,
			'settings' => $settings,
			'today'    => $today,
			'tank'     => $tank,
			'base'     => array(
				'actor_id' => (int) get_current_user_id(),
				'source'   => $via,
			),
		);

		$result = self::perform( $act, $ctx, $raw );

		if ( ! empty( $result['error'] ) ) {
			$error = array( 'message' => (string) $result['error'] );
			if ( ! empty( $result['stale'] ) ) {
				// The page is behind the room: hand it the screen as it is now.
				$error['screen'] = self::screen_data( $tankn );
				$error['dosed']  = $result['stale'];
			}
			if ( isset( $result['confirm'] ) ) {
				$error['confirm'] = (float) $result['confirm'];
			}
			if ( ! empty( $result['keep_undo'] ) ) {
				$error['keepUndo'] = true; // An Undo refused for what stands since: the phone keeps its button (fix round 7).
			}
			if ( self::MISSED_ACT === $act || in_array( $act, Log_Edit::ACTS, true ) ) {
				$error['screen'] = self::screen_data( $tankn ); // The day's list as it is now: a line answered elsewhere is gone, what was typed stays on the page.
				if ( ! empty( $result['reload'] ) ) {
					$error['reload'] = true; // Out of date (0.46.44): the boxes are filled from the screen as it is now.
				}
			}
			if ( ! empty( $result['ask'] ) ) {
				$error['ask'] = (string) $result['ask']; // Unpack: "changed since this screen was drawn" / "may be these fish" / "look again".
				if ( in_array( $act, self::UNPACK_ACTS, true ) ) {
					// The order as it is now: the phone reads the bag back again from it (0.46.37).
					$error['unpack'] = Unpack_Bag::screen( $store, self::int( $raw, 'order_id' ), $today, $settings );
				}
			}
			wp_send_json_error( $error, ! empty( $result['ask'] ) ? 200 : 400 ); // A question is no failed request (no error in the browser's console).
		}
		if ( in_array( $act, self::UNPACK_ACTS, true ) ) {
			// Unpack: the order as it is now, for the list (no tank screen).
			wp_send_json_success(
				array(
					'message' => (string) ( $result['message'] ?? __( 'Saved', 'fishotel-misc-plugin' ) ),
					'already' => ! empty( $result['already'] ),
					'undo'    => array(
						'eventIds' => array_values( array_map( 'intval', (array) ( $result['event_ids'] ?? array() ) ) ),
						'label'    => (string) ( $result['message'] ?? '' ),
					),
					'unpack'  => Unpack_Bag::screen( $store, self::int( $raw, 'order_id' ), $today, $settings ),
				)
			);
		}

		wp_send_json_success(
			array(
				'message' => (string) ( $result['message'] ?? __( 'Saved', 'fishotel-misc-plugin' ) ),
				'undo'    => array(
					'eventIds' => array_values( array_map( 'intval', (array) ( $result['event_ids'] ?? array() ) ) ),
					'label'    => (string) ( $result['message'] ?? '' ),
				),
				'screen'  => self::screen_data( (int) ( $result['tank'] ?? $tankn ) ),
			)
		);
	}

	/**
	 * Run one action against a context: the switch behind ajax_act(), on
	 * its own so the guards can be tested against an in-memory store.
	 *
	 * @param string $act The action.
	 * @param array  $ctx store (Store or a stand-in), settings, today, tank (row or null),
	 *                    base (actor_id, source).
	 * @param array  $raw The unslashed payload.
	 * @return array message, event_ids, tank (optional) — or error.
	 */
	public static function perform( $act, array $ctx, array $raw ) {
		// A slot with nothing set up is a place, not a tank: nothing is logged on it.
		$refused = Temp_Tanks::free_slot_error( (string) $act, $ctx['tank'] ?? null );
		if ( '' !== $refused ) {
			return array( 'error' => $refused );
		}

		try {
			switch ( (string) $act ) {
				case 'arrival':
					$result = self::act_arrival( $ctx, $raw );
					break;
				case 'existing':
					$result = self::act_existing( $ctx, $raw );
					break;
				case 'identify':
					$result = self::act_identify( $ctx, $raw );
					break;
				case 'loss':
				case 'sold':
					$result = self::act_loss_or_sold( $ctx, $raw, (string) $act );
					break;
				case 'move':
					$result = self::act_move( $ctx, $raw );
					break;
				case 'clear':
					$result = self::act_clear( $ctx, $raw );
					break;
				case 'checkin':
					$result = self::act_checkin( $ctx, $raw );
					break;
				case 'qtstart':
					$result = self::act_qtstart( $ctx, $raw );
					break;
				case 'ready':
					$result = self::act_ready( $ctx, $raw );
					break;
				case 'count':
					$result = self::act_count( $ctx, $raw );
					break;
				case 'note':
					$result = self::act_note( $ctx, $raw );
					break;
				case 'copper':
					$result = self::act_copper( $ctx, $raw );
					break;
				case 'dose':
					// A temporary tank is its own water: never "the whole system".
					$result = self::act_dose( $ctx, Temp_Tanks::own_water_dose( $ctx['tank'] ?? null, $raw ) );
					break;
				case 'tick':
					$result = self::act_tick( $ctx, $raw );
					break;
				case 'undo':
					$result = self::act_undo( $ctx, $raw );
					break;
				case 'alias':
					$result = self::act_alias( $ctx, $raw );
					break;
				case 'hold':
					$result = self::act_hold( $ctx, $raw );
					break;
				case 'release':
					$result = self::act_release( $raw );
					break;
				case 'bag':
					// Unpack on the phone (0.46.36): one bag, written only now — after the owner's Yes.
					$result = Unpack_Bag::put( $ctx['store'], self::int( $raw, 'order_id' ), $raw, $ctx['base'], $ctx['today'], $ctx['settings'] );
					break;
				case 'not_came':
				case 'came_after_all':
					$result = Unpack_Bag::not_came( $ctx['store'], self::int( $raw, 'order_id' ), self::int( $raw, 'line_id' ), 'came_after_all' === (string) $act, $ctx['today'], $ctx['settings'] );
					break;
				case self::MISSED_ACT:
					// What was missed in quarantine (0.46.39): an answer, "No extra dose" or "Take back" — the desk's
					// writer, which works the line out again and writes only while it is open.
					$result = Missed::answer( $ctx['store'], $raw, (array) $ctx['base'], (string) $ctx['today'], (array) $ctx['settings'] );
					break;
				case 'log_late':
				case 'log_edit':
				case 'log_remove':
				case 'log_back':
					// A dose or reading of an earlier day; an entry of the log corrected (0.46.44) — the desk's writer.
					$result = Log_Edit::press( (string) $act, $ctx, $raw );
					break;
				case 'rest_not_came':
					$result = Unpack_Bag::rest_not_came( $ctx['store'], self::int( $raw, 'order_id' ), $ctx['today'], $ctx['settings'] );
					break;
				default:
					// Temporary tanks and the day's list (Temp_Tanks::ACTS).
					$result = Temp_Tanks::perform( (string) $act, $ctx, $raw );
					if ( null === $result ) {
						$result = array( 'error' => __( 'Unknown action.', 'fishotel-misc-plugin' ) );
					}
			}
		} catch ( \Throwable $e ) {
			$result = array( 'error' => $e->getMessage() );
		}

		return is_array( $result ) ? $result : array( 'error' => __( 'Something went wrong. Try again.', 'fishotel-misc-plugin' ) );
	}

	/**
	 * The occupant stays named by the payload: one stay_id, or every
	 * occupant when `all` is set. Each must be in this tank and open.
	 *
	 * @param array $ctx       Context.
	 * @param array $raw       Payload.
	 * @param bool  $allow_all Whether `all` is honoured.
	 * @return array[]|string Stays, or an error message.
	 */
	private static function targets( array $ctx, array $raw, $allow_all ) {
		$open = $ctx['store']->open_stays( array( 'tank_id' => (int) $ctx['tank']['id'] ), $ctx['today'], $ctx['settings'] );

		if ( $allow_all && ! empty( $raw['all'] ) && '0' !== (string) $raw['all'] ) {
			return $open ? $open : __( 'No fish in this tank.', 'fishotel-misc-plugin' );
		}

		$stay_id = self::int( $raw, 'stay_id' );
		foreach ( $open as $stay ) {
			if ( (int) $stay['id'] === $stay_id ) {
				return array( $stay );
			}
		}

		return __( 'Which fish? Pick one in this tank.', 'fishotel-misc-plugin' );
	}

	private static function write( array $ctx, $stay_id, array $event ) {
		return $ctx['store']->record_event( (int) $stay_id, array_merge( $ctx['base'], $event ), $ctx['today'], $ctx['settings'] );
	}

	/**
	 * Arrival — always into a Spa tank, or a QUARANTINE temporary tank
	 * (never a clean one, never a slot with nothing set up). The payload
	 * may name such a tank
	 * (`to_tank`) when the page's tank is not one, a `size` (the slug of a
	 * standard size; one that is not in the list is refused), and
	 * `unknown` — the "Unknown fish (??)" choice: the group is checked in
	 * as "??" + what was typed, flagged "needs identifying" and linked to
	 * no product (a name typed with a leading "??" is one too).
	 */
	private static function act_arrival( array $ctx, array $raw ) {
		$store      = $ctx['store'];
		$tank       = $ctx['tank'];
		$into       = self::int( $raw, 'to_tank' );
		if ( $into > 0 && $into !== (int) $tank['number'] ) {
			$tank = $store->tank_by_number( $into );
		}
		if ( ! Temp_Tanks::takes_arrivals( $tank ) ) {
			return array( 'error' => __( 'Arrivals go into a Spa tank. Pick one.', 'fishotel-misc-plugin' ) );
		}

		$fish = self::posted_fish( $ctx, $raw );
		if ( ! empty( $fish['error'] ) ) {
			return array( 'error' => (string) $fish['error'] );
		}
		$species    = $fish['species'];
		$product_id = $fish['product_id'];
		$unknown    = $fish['unknown'];
		$qty        = $fish['qty'];
		$size       = $fish['size'];
		$date       = Dates::field( self::text( $raw, 'date', 10 ) ); // A year typed as "26" (0026) is 2026.
		if ( ! Replay::is_date( $date ) ) {
			$date = $ctx['today'];
		}
		$why = Dates::why_not( $date, Replay::SALE_DATE_MIN, (string) $ctx['today'] );
		if ( '' !== $why ) {
			return array( 'error' => $why ); // An arrival is a day up to today, never the year 1126.
		}
		// Start QT late (0.46.36): checked against the arrival's day before anything is written.
		$qt = array(
			'day'   => '',
			'error' => '',
		);
		if ( isset( $raw['qt_start'] ) && is_scalar( $raw['qt_start'] ) && '' !== trim( (string) $raw['qt_start'] ) ) {
			$qt = Qt_Start::checkin_day( Dates::field( self::text( $raw, 'qt_start', 10 ) ), $date, (string) $ctx['today'] );
			if ( '' !== $qt['error'] ) {
				return array( 'error' => $qt['error'] );
			}
			if ( '' !== $qt['day'] && ! Qt_Start::ready() ) {
				return array( 'error' => Qt_Start::updating_text() );
			}
		}

		$stay_id = $store->create_stay(
			array(
				'product_id'   => $product_id > 0 ? $product_id : null,
				'species'      => $species,
				'size_slug'    => $size['slug'],
				'size_label'   => $size['label'],
				'needs_id'     => $unknown,
				'checkin_date' => $date,
				'tank_id'      => (int) $tank['id'],
				'source'       => $ctx['base']['source'],
				'supplier'     => self::text( $raw, 'supplier', 80 ),
				'order_ref'    => self::text( $raw, 'order_ref', 80 ),
			)
		);
		if ( ! $stay_id ) {
			return array( 'error' => __( 'The fish could not be added. Try again.', 'fishotel-misc-plugin' ) );
		}

		$written = self::write(
			$ctx,
			$stay_id,
			array(
				'type'       => 'arrival',
				'qty'        => $qty,
				'to_tank_id' => (int) $tank['id'],
				'event_at'   => self::event_at_for_date( $date, $ctx['today'] ),
			)
		);
		if ( ! $written ) {
			return array( 'error' => __( 'The arrival could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}
		$ids = array( $written['event_id'] );
		$qtw = '';
		if ( '' !== $qt['day'] ) {
			$noted = self::write(
				$ctx,
				$stay_id,
				array(
					'type' => 'note',
					'note' => Replay::NOTE_QT_START . $qt['day'],
				)
			);
			if ( $noted ) {
				array_unshift( $ids, $noted['event_id'] ); // One Undo for both: the note first, then the arrival.
				$qtw = ' · ' . Qt_Start::phrase( $qt['day'], (string) $ctx['today'] );
				// The water may already be dosed for other groups (decision 3: said once, nothing refused).
				$dosing = Qt_Start::dosing_for_tank( $store, $tank, array( (int) $stay_id ), (string) $ctx['today'], (array) $ctx['settings'], $date );
				$qtw   .= '' !== $dosing ? '. ' . $dosing : '';
			}
		}

		return array(
			/* translators: 1: quantity, 2: species (with its size), 3: tank number */
			'message'   => sprintf( __( '%1$d × %2$s in Tank %3$d', 'fishotel-misc-plugin' ), $qty, $species . ( null !== $size['label'] ? ' · ' . $size['label'] : '' ), (int) $tank['number'] ) . $qtw,
			'event_ids' => $ids,
			'tank'      => (int) $tank['number'],
		);
	}

	/**
	 * The fish, the count and the size an Arrival or an "Add fish already
	 * here" sheet posted — the same search: a product (which must exist),
	 * a species-list fish or a typed name, or "Unknown fish (??)" with
	 * what it looks like (linked to no product), how many (1–999) and an
	 * optional size from the standard list.
	 *
	 * @param array $ctx Context.
	 * @param array $raw Payload: species, product_id, unknown, qty, size.
	 * @return array{species: string, product_id: int, unknown: bool, qty: int, size: array}|array{error: string}
	 */
	private static function posted_fish( array $ctx, array $raw ) {
		$store      = $ctx['store'];
		$species    = wp_specialchars_decode( self::text( $raw, 'species', 120 ) ); // "Goby <1in" keeps its "<", as an order line does.
		$product_id = max( 0, self::int( $raw, 'product_id' ) );
		$qty        = self::int( $raw, 'qty', 1 );
		$unknown    = ( ! empty( $raw['unknown'] ) && '0' !== (string) $raw['unknown'] ) || Identify::is_unknown_name( $species );
		if ( $unknown ) {
			$species    = Identify::unknown_name( $species );
			$product_id = 0; // Nobody knows what it is: it is no product yet.
		}

		if ( $product_id > 0 ) {
			$title = $store->product_title( $product_id );
			if ( '' === $title ) {
				$product_id = 0; // Never assume a product exists.
			} elseif ( '' === $species ) {
				$species = $title;
			}
		}
		if ( '' === $species ) {
			return array( 'error' => __( 'Which fish? Type or pick a species.', 'fishotel-misc-plugin' ) );
		}
		if ( $qty < 1 || $qty > self::MAX_QTY ) {
			return array( 'error' => __( 'How many? 1–999.', 'fishotel-misc-plugin' ) );
		}
		// The slug as posted (a term slug may hold percent-encoded characters, which
		// sanitize_text_field() would strip): it is only ever compared with the list's own slugs.
		$size = isset( $raw['size'] ) && is_scalar( $raw['size'] ) && ! is_bool( $raw['size'] ) ? trim( (string) $raw['size'] ) : '';
		$size = Sizes::pick( $size, '' !== $size ? Sizes::standard( $store, (array) $ctx['settings'] )['sizes'] : array() );
		if ( ! $size['ok'] ) {
			return array( 'error' => __( 'That size is not in the list. Pick one, or none.', 'fishotel-misc-plugin' ) );
		}

		return array(
			'species'    => $species,
			'product_id' => $product_id,
			'unknown'    => $unknown,
			'qty'        => $qty,
			'size'       => $size,
		);
	}

	/**
	 * What an "Add fish already here" sheet's three questions mean for a
	 * tank (pure): when they arrived, whether and when they were cleared,
	 * where they came from — each one may be Unknown, which is a state and
	 * never a guessed date.
	 *
	 *   arrived  '' / 'unknown' = not known; else a date from
	 *            Replay::SALE_DATE_MIN up to today.
	 *   cleared  in a CLEAN tank (the Clean Room, or a clean temporary
	 *            tank) a fish counts as cleared: '' / 'unknown' = its date
	 *            is not known, else a date; "not cleared yet" is refused.
	 *            In the Spa (or a quarantine temporary tank) '' / 'no' =
	 *            not cleared yet (the default), else a date; "unknown" is
	 *            refused there. A date is up to today and not before the
	 *            arrival when that is known.
	 *   supplier / origin  free text; '' or "unknown" = not known.
	 *
	 * @param string $area  The tank's area as it behaves: clean|spa.
	 * @param array  $raw   Payload: arrived, cleared, supplier, origin.
	 * @param string $today Site date.
	 * @return array{arrived: string, cleared: string, cleared_unknown: bool, supplier: string, origin: string}|array{error: string}
	 *         arrived / cleared: a date, or '' (unknown / not cleared).
	 */
	public static function existing_answers( $area, array $raw, $today ) {
		$word = static function ( $key ) use ( $raw ) {
			$value = isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? trim( sanitize_text_field( (string) $raw[ $key ] ) ) : '';
			return substr( $value, 0, 80 );
		};
		$in_range = static function ( $ymd ) use ( $today ) {
			return Replay::is_date( $ymd ) && strcmp( $ymd, Replay::SALE_DATE_MIN ) >= 0 && strcmp( $ymd, (string) $today ) <= 0;
		};
		$clean   = Replay::CLEAN_AREA === (string) $area;
		$arrived = Dates::field( strtolower( $word( 'arrived' ) ) ); // A year typed as "26" (0026) is 2026.
		$cleared = Dates::field( strtolower( $word( 'cleared' ) ) );

		if ( 'unknown' === $arrived ) {
			$arrived = '';
		}
		if ( '' !== $arrived && ! $in_range( $arrived ) ) {
			return array( 'error' => __( 'Received on: a date up to today — or Unknown.', 'fishotel-misc-plugin' ) . ( Replay::is_date( $arrived ) && ! Dates::in_years( $arrived ) ? ' ' . Dates::why_not( $arrived ) : '' ) );
		}

		$cleared_unknown = false;
		if ( $clean ) {
			if ( 'no' === $cleared ) {
				return array( 'error' => __( 'A fish in a Clean Room tank counts as finished QT. Give the day it finished QT, or Unknown.', 'fishotel-misc-plugin' ) );
			}
			if ( '' === $cleared || 'unknown' === $cleared ) {
				$cleared         = '';
				$cleared_unknown = true;
			}
		} else {
			if ( 'unknown' === $cleared ) {
				return array( 'error' => __( 'In QT: Still in QT — or the day it finished QT.', 'fishotel-misc-plugin' ) );
			}
			if ( 'no' === $cleared ) {
				$cleared = '';
			}
		}
		if ( '' !== $cleared && ! $in_range( $cleared ) ) {
			return array( 'error' => __( 'Finished QT on: a date up to today — or Unknown.', 'fishotel-misc-plugin' ) . ( Replay::is_date( $cleared ) && ! Dates::in_years( $cleared ) ? ' ' . Dates::why_not( $cleared ) : '' ) );
		}
		if ( '' !== $cleared && '' !== $arrived && strcmp( $cleared, $arrived ) < 0 ) {
			return array( 'error' => __( 'Finished QT before it was received? Check the two dates.', 'fishotel-misc-plugin' ) );
		}

		$supplier = $word( 'supplier' );
		$origin   = $word( 'origin' );

		return array(
			'arrived'         => $arrived,
			'cleared'         => $cleared,
			'cleared_unknown' => $cleared_unknown,
			'supplier'        => 'unknown' === strtolower( $supplier ) ? '' : $supplier,
			'origin'          => 'unknown' === strtolower( $origin ) ? '' : $origin,
		);
	}

	/**
	 * "Add fish already here" — fish that were in the room before it was
	 * on the site (or slipped past the Arrival screen) go straight into
	 * THIS tank, whatever its area: a Spa tank, a Clean Room tank, a
	 * temporary tank that is set up. No Spa step. The stay's source is
	 * 'existing' (Store::SOURCE_EXISTING), so every report can tell it
	 * apart; it belongs to no fish order.
	 *
	 * Written: the stay (check-in = the arrival date, or empty when
	 * Unknown; the supplier; the origin as its note), an arrival of the
	 * count (source 'existing'; dated on the arrival date — or now with
	 * the note "arrived:unknown", which the Replay reads as "no check-in
	 * date"), and, when the group is cleared, a clear carrying the date —
	 * or "cleared:unknown". Undo takes all of it back, like an Arrival.
	 */
	private static function act_existing( array $ctx, array $raw ) {
		$store = $ctx['store'];
		$tank  = $ctx['tank'];
		$area  = is_array( $tank ) ? Temp_Tanks::effective_area( $tank ) : '';
		if ( ! is_array( $tank ) || ! in_array( $area, array( 'clean', 'spa' ), true ) || 'offline' === (string) ( $tank['building']['status'] ?? 'active' ) ) {
			return array( 'error' => __( 'Fish can only be added to a tank that holds fish.', 'fishotel-misc-plugin' ) );
		}

		$fish = self::posted_fish( $ctx, $raw );
		if ( ! empty( $fish['error'] ) ) {
			return array( 'error' => (string) $fish['error'] );
		}
		$answers = self::existing_answers( $area, $raw, (string) $ctx['today'] );
		if ( ! empty( $answers['error'] ) ) {
			return array( 'error' => (string) $answers['error'] );
		}

		$stay_id = $store->create_stay(
			array(
				'product_id'   => $fish['product_id'] > 0 ? $fish['product_id'] : null,
				'species'      => $fish['species'],
				'size_slug'    => $fish['size']['slug'],
				'size_label'   => $fish['size']['label'],
				'needs_id'     => $fish['unknown'],
				'checkin_date' => '' !== $answers['arrived'] ? $answers['arrived'] : null,
				'tank_id'      => (int) $tank['id'],
				'source'       => Store::SOURCE_EXISTING,
				'supplier'     => $answers['supplier'],
				/* translators: %s: where the fish came from (a country, a region) */
				'notes'        => '' !== $answers['origin'] ? sprintf( __( 'Origin: %s', 'fishotel-misc-plugin' ), $answers['origin'] ) : '',
			)
		);
		if ( ! $stay_id ) {
			return array( 'error' => __( 'The fish could not be added. Try again.', 'fishotel-misc-plugin' ) );
		}

		$base    = array_merge( $ctx['base'], array( 'source' => Store::SOURCE_EXISTING ) );
		$ids     = array();
		$written = $store->record_event(
			(int) $stay_id,
			array_merge(
				$base,
				array(
					'type'       => 'arrival',
					'qty'        => $fish['qty'],
					'to_tank_id' => (int) $tank['id'],
					'note'       => '' !== $answers['arrived'] ? 'already here' : Replay::NOTE_ARRIVED_UNKNOWN . ' · already here',
					'event_at'   => '' !== $answers['arrived'] ? self::event_at_for_date( $answers['arrived'], $ctx['today'] ) : gmdate( 'Y-m-d H:i:s' ),
				)
			),
			$ctx['today'],
			$ctx['settings']
		);
		if ( ! $written ) {
			return array( 'error' => __( 'The fish could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}
		$ids[] = $written['event_id'];

		if ( '' !== $answers['cleared'] || $answers['cleared_unknown'] ) {
			$written = $store->record_event(
				(int) $stay_id,
				array_merge(
					$base,
					array(
						'type'     => 'clear',
						'note'     => '' !== $answers['cleared'] ? Replay::NOTE_CLEARED . $answers['cleared'] : Replay::NOTE_CLEARED_UNKNOWN,
						'event_at' => gmdate( 'Y-m-d H:i:s' ),
					)
				),
				$ctx['today'],
				$ctx['settings']
			);
			if ( $written ) {
				$ids[] = $written['event_id'];
			}
		}

		$what = $fish['species'] . ( null !== $fish['size']['label'] ? ' · ' . $fish['size']['label'] : '' );
		$bits = array(
			/* translators: %s: date */
			'' !== $answers['arrived'] ? sprintf( __( 'Received %s', 'fishotel-misc-plugin' ), Dates::us( $answers['arrived'] ) ) : __( 'Received: unknown', 'fishotel-misc-plugin' ),
		);
		if ( '' !== $answers['cleared'] ) {
			/* translators: %s: date */
			$bits[] = sprintf( __( 'Finished QT %s', 'fishotel-misc-plugin' ), Dates::us( $answers['cleared'] ) );
		} elseif ( $answers['cleared_unknown'] ) {
			$bits[] = __( 'Finished QT: day not recorded', 'fishotel-misc-plugin' );
		} else {
			$bits[] = __( 'still in QT', 'fishotel-misc-plugin' );
		}

		return array(
			/* translators: 1: quantity, 2: species (with its size), 3: tank number, 4: what is known */
			'message'   => sprintf( __( '%1$d × %2$s added to Tank %3$d (already here) · %4$s', 'fishotel-misc-plugin' ), $fish['qty'], $what, (int) $tank['number'], implode( ' · ', $bits ) ),
			'event_ids' => $ids,
			'stay_id'   => (int) $stay_id,
		);
	}

	/**
	 * Identify / Correct the fish: one group of this tank gets its real
	 * fish (a product, a species-list fish, a typed name — or "Unknown
	 * fish (??)" with what it looks like) and its size. The stay and its
	 * fish order line are corrected together and the remembered box
	 * share follows (Identify::stay()). No undo: who a fish is is not an
	 * event to reverse — correct it again.
	 */
	private static function act_identify( array $ctx, array $raw ) {
		$stays = self::targets( $ctx, $raw, false );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}
		$stay = $stays[0];
		$fish = Identify::fish_from( $ctx['store'], $raw, (array) $ctx['settings'], $stay );
		if ( ! empty( $fish['error'] ) ) {
			return array( 'error' => (string) $fish['error'] );
		}

		$done = Identify::stay(
			$ctx['store'],
			$stay,
			$fish,
			array(
				'today'    => $ctx['today'],
				'settings' => (array) $ctx['settings'],
				'actor_id' => (int) $ctx['base']['actor_id'],
				'source'   => (string) $ctx['base']['source'],
			)
		);
		if ( ! $done['ok'] ) {
			return array( 'error' => (string) $done['error'] );
		}

		if ( '' !== $done['message'] ) {
			$message = $done['message'];
		} elseif ( $done['changed'] ) {
			/* translators: %s: species */
			$message = sprintf( __( '%s saved', 'fishotel-misc-plugin' ), (string) $fish['name'] );
		} else {
			/* translators: %s: species */
			$message = sprintf( __( '%s: nothing changed', 'fishotel-misc-plugin' ), (string) $stay['species'] );
		}

		return array(
			'message'   => $message,
			'event_ids' => array(),
		);
	}

	/**
	 * Loss (the fastest path) and sold / shipped: one stay, a quantity
	 * (default 1), an optional reason for a loss.
	 */
	private static function act_loss_or_sold( array $ctx, array $raw, $type ) {
		$stays = self::targets( $ctx, $raw, false );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}
		$stay   = $stays[0];
		$qty    = self::int( $raw, 'qty', 1 );
		$reason = isset( $raw['reason'] ) ? sanitize_key( $raw['reason'] ) : '';
		$reason = 'loss' === $type && in_array( $reason, self::REASONS, true ) ? $reason : '';

		if ( $qty < 1 || $qty > (int) $stay['qty_live'] ) {
			/* translators: %d: fish alive */
			return array( 'error' => sprintf( __( 'How many? 1–%d.', 'fishotel-misc-plugin' ), (int) $stay['qty_live'] ) );
		}

		// A loss: whose its fish were, and the shop's stock row, read before it is written (Loss_Stock).
		$snap    = 'loss' === $type ? Loss_Stock::before( $ctx['store'], $ctx['settings'], $stay, $ctx['today'] ) : null;
		$written = self::write(
			$ctx,
			$stay['id'],
			array(
				'type'     => $type,
				'qty'      => $qty,
				'note'     => $reason,
				'event_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		if ( ! $written ) {
			return array( 'error' => __( 'That could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}
		// Shipped by hand, and they were somebody's held fish (ticked): that hold goes down by them — one step.
		$off = 'sold' === $type && isset( $raw['hold_ids'] ) ? Reserve_Shop::hold_shipped( (int) $stay['id'], array_map( 'intval', (array) $raw['hold_ids'] ), $qty ) : 0;

		if ( 'loss' === $type ) {
			/* translators: 1: quantity, 2: species */
			$message = sprintf( __( '%1$d × %2$s lost', 'fishotel-misc-plugin' ), $qty, $stay['species'] ) . ( '' !== $reason ? ' (' . ( 'doa' === $reason ? __( 'dead on arrival', 'fishotel-misc-plugin' ) : $reason ) . ')' : '' );
		} else {
			/* translators: 1: quantity, 2: species */
			$message = sprintf( __( '%1$d × %2$s shipped', 'fishotel-misc-plugin' ), $qty, $stay['species'] );
		}
		if ( $off > 0 ) {
			/* translators: %d: fish taken off a hold by hand */
			$message .= ' · ' . sprintf( _n( 'the hold by hand went down by %d', 'the hold by hand went down by %d', $off, 'fishotel-misc-plugin' ), $off );
		}
		if ( (int) $written['state']['qty_live'] <= 0 ) {
			$message .= ' · ' . __( 'group closed', 'fishotel-misc-plugin' );
		}
		if ( ! empty( $written['overdrawn'] ) ) {
			// Two phones recorded against the same count: the entry stands,
			// but the tank now shows fewer fish than were lost / shipped.
			/* translators: %d: tank number */
			$message .= ' · ' . sprintf( __( 'Tank %d now shows fewer fish than were taken out — recount it', 'fishotel-misc-plugin' ), (int) $ctx['tank']['number'] );
		}
		if ( $snap ) {
			// The shop's stock (switch on), and who is now short when a promised fish died (always).
			$stock = Loss_Stock::after_loss( $ctx['store'], $ctx['settings'], $snap, $written, $qty, (int) ( $ctx['base']['actor_id'] ?? 0 ), $ctx['today'], true );
			foreach ( $stock['parts'] as $part ) {
				$message .= ' · ' . $part;
			}
		}

		return array(
			'message'   => $message,
			'event_ids' => array( $written['event_id'] ),
			'overdrawn' => ! empty( $written['overdrawn'] ),
		);
	}

	/**
	 * "Reserve…": some ready fish of one group set aside by hand for
	 * somebody (a customer of the shop, or a name typed) — not an event:
	 * the fish alive are unchanged (Reserve_Shop::hold_create()).
	 */
	private static function act_hold( array $ctx, array $raw ) {
		$stays = self::targets( $ctx, $raw, false );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}
		$result = Reserve_Shop::hold_create(
			$ctx['store'],
			$ctx['settings'],
			array(
				'stay_id' => (int) $stays[0]['id'],
				'qty'     => self::int( $raw, 'qty' ),
				'who'     => self::text( $raw, 'who', Holds::WHO_MAX ),
				'user_id' => max( 0, self::int( $raw, 'user_id' ) ),
				'note'    => self::text( $raw, 'note', Holds::NOTE_MAX ),
				'by'      => (int) ( $ctx['base']['actor_id'] ?? 0 ),
			)
		);
		return $result['ok'] ? array( 'message' => $result['message'] ) : array( 'error' => $result['message'] );
	}

	/**
	 * "Release" a hold by hand: its fish are ready again.
	 */
	private static function act_release( array $raw ) {
		$result = Reserve_Shop::hold_release( max( 0, self::int( $raw, 'hold_id' ) ) );
		return $result['ok'] ? array( 'message' => $result['message'] ) : array( 'error' => $result['message'] );
	}

	/**
	 * Move: one stay or all, to a tank, with an optional reason (clear
	 * building / bullying / pairing / other, kept in the event's note); a
	 * quantity smaller than the group splits it. A move from the Spa into
	 * a Clean Room tank clears the stay (Replay) — and so does a move from
	 * the Spa or a quarantine temporary tank into a CLEAN temporary tank,
	 * or out of a quarantine temporary tank into the Clean Room. A slot
	 * with nothing set up takes no fish.
	 */
	private static function act_move( array $ctx, array $raw ) {
		$store = $ctx['store'];
		$tank  = $ctx['tank'];
		$to    = $store->tank_by_number( self::int( $raw, 'to_tank' ) );
		if ( ! $to || 'offline' === $to['status'] || 'offline' === (string) $to['building']['status'] ) {
			return array( 'error' => __( 'Where to? Pick a tank.', 'fishotel-misc-plugin' ) );
		}
		if ( (int) $to['id'] === (int) $tank['id'] ) {
			return array( 'error' => __( 'That is this tank.', 'fishotel-misc-plugin' ) );
		}
		$refused = Temp_Tanks::destination_error( $to );
		if ( '' !== $refused ) {
			return array( 'error' => $refused );
		}

		$stays = self::targets( $ctx, $raw, true );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}

		$qty    = isset( $raw['qty'] ) && '' !== (string) $raw['qty'] ? self::int( $raw, 'qty' ) : 0;
		$reason = isset( $raw['reason'] ) ? sanitize_key( $raw['reason'] ) : '';
		$reason = in_array( $reason, self::MOVE_REASONS, true ) ? $reason : '';
		$why    = '' !== $reason ? ' · ' . str_replace( '_', ' ', $reason ) : '';
		$ids    = array();

		if ( 1 === count( $stays ) && $qty > 0 && $qty < (int) $stays[0]['qty_live'] ) {
			$split = self::move_part( $ctx, $stays[0], $qty, $to, $reason );
			if ( '' !== $split['error'] ) {
				return array( 'error' => $split['error'] );
			}
			return array(
				/* translators: 1: quantity, 2: species, 3: destination tank number */
				'message'   => sprintf( __( '%1$d × %2$s moved to Tank %3$d (the rest stay here)', 'fishotel-misc-plugin' ), $qty, $stays[0]['species'], (int) $to['number'] ) . $why,
				'event_ids' => $split['event_ids'],
			);
		}
		if ( 1 === count( $stays ) && $qty > (int) $stays[0]['qty_live'] ) {
			/* translators: %d: fish alive */
			return array( 'error' => sprintf( __( 'Only %d here.', 'fishotel-misc-plugin' ), (int) $stays[0]['qty_live'] ) );
		}

		$cleared = false;
		foreach ( $stays as $stay ) {
			$written = self::write(
				$ctx,
				$stay['id'],
				array(
					'type'         => 'move',
					'from_tank_id' => (int) $tank['id'],
					'to_tank_id'   => (int) $to['id'],
					'note'         => $reason,
					'event_at'     => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			if ( $written ) {
				$ids[] = $written['event_id'];
				// "cleared today" only when this move really set the date
				// (Spa → Clean Room on a stay that was not cleared yet).
				if ( empty( $stay['cleared_date'] ) && (string) $ctx['today'] === (string) ( $written['state']['cleared_date'] ?? '' ) ) {
					$cleared = true;
				}
			}
		}
		if ( ! $ids ) {
			return array( 'error' => __( 'The move could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}

		/* translators: %d: number of groups */
		$what = 1 === count( $stays ) ? $stays[0]['species'] : sprintf( __( '%d groups', 'fishotel-misc-plugin' ), count( $stays ) );

		return array(
			/* translators: 1: species or count, 2: destination tank number */
			'message'   => sprintf( __( '%1$s moved to Tank %2$d', 'fishotel-misc-plugin' ), $what, (int) $to['number'] ) . ( $cleared ? ' · ' . __( 'finished QT today', 'fishotel-misc-plugin' ) : '' ) . $why,
			'event_ids' => $ids,
		);
	}

	/**
	 * Part of a group to another tank: the one split behind the tank
	 * screen's Move and the Move… of a Fish groups row (0.46.46). Never the fish held by hand (the hold stays with the group:
	 * it would shrink, and its fish be ready for anybody in the other tank).
	 *
	 * @param array  $ctx    store, settings, today, base.
	 * @param array  $stay   The group, as it is now.
	 * @param int    $qty    Fish moving: fewer than are alive.
	 * @param array  $to     Destination tank row.
	 * @param string $reason One of MOVE_REASONS, or ''.
	 * @return array{error: string, stay_id: int, event_ids: int[]} stay_id: the split-off group.
	 */
	public static function move_part( array $ctx, array $stay, $qty, array $to, $reason = '' ) {
		$out = array(
			'error'     => '',
			'stay_id'   => 0,
			'event_ids' => array(),
		);
		$out['error'] = Reserve_Shop::move_refuse( $ctx['store'], $ctx['settings'], $stay, $qty );
		if ( '' !== $out['error'] ) {
			return $out;
		}
		$split = $ctx['store']->split_stay( $stay, $qty, $to, $ctx['base'], $ctx['today'], $ctx['settings'], $reason );
		if ( ! $split ) {
			$out['error'] = __( 'The split could not be recorded. Try again.', 'fishotel-misc-plugin' );
			return $out;
		}
		return array_merge( $out, $split );
	}

	/**
	 * The cleared date by hand (editable), or unset. The event is recorded
	 * now with the date in its note (Replay::NOTE_CLEARED), so a correction
	 * to an EARLIER date, or a date set after an unset, is honoured.
	 */
	private static function act_clear( array $ctx, array $raw ) {
		$stays = self::targets( $ctx, $raw, true );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}
		$unset = ! empty( $raw['unset'] ) && '0' !== (string) $raw['unset'];
		$date  = Dates::field( self::text( $raw, 'date', 10 ) ); // A year typed as "26" (0026) is 2026.
		if ( ! $unset && ! Replay::is_date( $date ) ) {
			$date = $ctx['today'];
		}
		if ( ! $unset ) {
			// A cleared date is a day up to today, in a year the shop can mean — never 0026, never next year.
			$why = Dates::why_not( $date, Replay::SALE_DATE_MIN, (string) $ctx['today'] );
			if ( '' !== $why ) {
				return array( 'error' => $why );
			}
		}

		$ids = array();
		foreach ( $stays as $stay ) {
			$written = self::write(
				$ctx,
				$stay['id'],
				array(
					'type'     => 'clear',
					'qty'      => $unset ? -1 : null,
					'note'     => $unset ? '' : Replay::NOTE_CLEARED . $date,
					'event_at' => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			if ( $written ) {
				$ids[] = $written['event_id'];
			}
		}
		if ( ! $ids ) {
			return array( 'error' => __( 'The Finished QT day could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}

		$what = 1 === count( $stays ) ? $stays[0]['species'] : __( 'Everything here', 'fishotel-misc-plugin' );
		if ( $unset ) {
			/* translators: %s: species */
			return array( 'message' => sprintf( __( '%s: Finished QT day removed (back to in QT)', 'fishotel-misc-plugin' ), $what ), 'event_ids' => $ids );
		}

		return array(
			/* translators: 1: species, 2: date */
			'message'   => sprintf( __( '%1$s finished QT %2$s', 'fishotel-misc-plugin' ), $what, $date === $ctx['today'] ? __( 'today', 'fishotel-misc-plugin' ) : Dates::us( $date ) ),
			'event_ids' => $ids,
		);
	}

	/**
	 * The check-in date by hand: a "checkin:" note (Replay::NOTE_CHECKIN);
	 * the day number and the suggested sale date follow from it.
	 */
	private static function act_checkin( array $ctx, array $raw ) {
		$stays = self::targets( $ctx, $raw, false );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}
		$stay = $stays[0];
		$date = Dates::field( self::text( $raw, 'date', 10 ) ); // A year typed as "26" (0026) is 2026.
		if ( ! Replay::is_date( $date ) ) {
			return array( 'error' => __( 'That is not a date.', 'fishotel-misc-plugin' ) );
		}
		if ( ! Dates::in_years( $date ) ) {
			return array( 'error' => Dates::why_not( $date ) );
		}
		if ( strcmp( $date, (string) $ctx['today'] ) > 0 ) {
			return array( 'error' => __( 'The Received day cannot be in the future.', 'fishotel-misc-plugin' ) );
		}

		$written = self::write( $ctx, $stay['id'], array( 'type' => 'note', 'note' => Replay::NOTE_CHECKIN . $date, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		if ( ! $written ) {
			return array( 'error' => __( 'That could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}

		return array(
			/* translators: 1: species, 2: date */
			'message'   => sprintf( __( '%1$s received %2$s', 'fishotel-misc-plugin' ), $stay['species'], Dates::us( $date ) ),
			'event_ids' => array( $written['event_id'] ),
		);
	}

	/**
	 * Start QT late (0.46.36): the QT start of the groups the phone ticked
	 * (stay_ids, at most Qt_Start::MAX_PER_PRESS) — "Start QT today", the
	 * Dates sheet, a spoken "start QT Monday". date: the day ('' = back
	 * to the Received day). One note per group whose value changes; one
	 * Undo for all of them.
	 *
	 * @param array $ctx Context.
	 * @param array $raw stay_ids (comma-separated or a list), date.
	 * @return array
	 */
	private static function act_qtstart( array $ctx, array $raw ) {
		if ( self::int( $raw, 'early_order' ) > 0 ) {
			// "Start QT today" for a fish order not checked in yet (0.46.42): its record, no group.
			$out = Early_Qt_Order::start_today( $ctx['store'], self::int( $raw, 'early_order' ), (array) $ctx['base'], (string) $ctx['today'], (array) $ctx['settings'] );
			return '' !== $out['error'] ? array( 'error' => $out['error'] ) : array(
				'message'   => $out['message'],
				'event_ids' => array(),
			);
		}
		$ids = isset( $raw['stay_ids'] ) ? $raw['stay_ids'] : array();
		$ids = is_array( $ids ) ? $ids : explode( ',', (string) $ids );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return array( 'error' => __( 'Tick a group first.', 'fishotel-misc-plugin' ) );
		}
		if ( count( $ids ) > Qt_Start::MAX_PER_PRESS ) {
			/* translators: %d: groups */
			return array( 'error' => sprintf( __( 'That is %d groups — set it on the fish order\'s QT start card.', 'fishotel-misc-plugin' ), count( $ids ) ) );
		}
		$date = Dates::field( self::text( $raw, 'date', 10 ) );
		if ( '' !== $date && ! Replay::is_date( $date ) ) {
			return array( 'error' => Qt_Start::refusal( 'invalid' ) );
		}
		$done = Qt_Start::set( $ctx['store'], $ids, $date, $ctx['base'], (string) $ctx['today'], (array) $ctx['settings'] );
		if ( '' !== $done['error'] ) {
			return array( 'error' => $done['error'] );
		}
		if ( ! $done['event_ids'] && $done['refused'] ) {
			$id = (int) array_keys( $done['refused'] )[0];
			return array( 'error' => Qt_Start::group_name( $done['stays'][ $id ] ) . ': ' . Qt_Start::refusal( $done['refused'][ $id ], (string) ( $done['stays'][ $id ]['checkin_date'] ?? '' ) ) );
		}
		return array(
			'message'   => Qt_Start::phone_message( $done, $date, (string) $ctx['today'] ),
			'event_ids' => array_reverse( $done['event_ids'] ),
		);
	}

	/**
	 * The stay's own sale date ('' = none: back to the batch's date, or no
	 * date at all when the batch has none). A date outside
	 * Replay::SALE_DATE_MIN – two years after today is refused; the date
	 * the group already has writes nothing.
	 */
	private static function act_ready( array $ctx, array $raw ) {
		$stays = self::targets( $ctx, $raw, false );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}
		$stay  = $stays[0];
		$date  = Dates::field( self::text( $raw, 'date', 10 ) ); // A year typed as "26" (0026) is 2026.
		$check = Replay::own_sale_date_check( $date, $stay['sale_ready_override'] ?? null, (string) $ctx['today'] );
		if ( 'invalid' === $check ) {
			return array( 'error' => __( 'That is not a date.', 'fishotel-misc-plugin' ) );
		}
		if ( 'range' === $check ) {
			return array( 'error' => Dates::why_not( $date, Replay::SALE_DATE_MIN, Replay::sale_date_max( (string) $ctx['today'] ) ) );
		}
		if ( 'same' === $check ) {
			return array(
				/* translators: %s: species */
				'message'   => sprintf( __( '%s: nothing changed', 'fishotel-misc-plugin' ), (string) $stay['species'] ),
				'event_ids' => array(),
			);
		}

		$written = self::write( $ctx, $stay['id'], array( 'type' => 'note', 'note' => Replay::NOTE_SALE_READY . $date, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		if ( ! $written ) {
			return array( 'error' => __( 'That could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}

		$state     = (array) ( $written['state'] ?? array() );
		$effective = '' !== $date ? $date : ( Replay::is_date( $state['batch_sale_date'] ?? null ) ? (string) $state['batch_sale_date'] : '' );
		$reminder  = ! empty( $stay['product_id'] ) ? Public_Facts::moment_mismatch_note( array( (int) $stay['product_id'] ), $effective ) : '';
		return array(
			'message'   => self::ready_message( (string) $stay['species'], $date, $state ) . ( '' !== $reminder ? ' · ' . $reminder : '' ),
			'event_ids' => array( $written['event_id'] ),
		);
	}

	/**
	 * The toast after a sale date was set or removed (pure): "Pajama
	 * Cardinalfish on sale 10-30-26", "… back to the batch date
	 * (11-02-26)", "… no sale date now — set one on its fish order",
	 * with ", still in the Spa" when the date has come before the group
	 * was cleared.
	 *
	 * @param string $species The group.
	 * @param string $date    The date typed ('' = removed).
	 * @param array  $state   The stay's state after the write (Replay::state()).
	 * @return string
	 */
	public static function ready_message( $species, $date, array $state ) {
		$batch = isset( $state['batch_sale_date'] ) && Replay::is_date( $state['batch_sale_date'] ) ? (string) $state['batch_sale_date'] : '';
		if ( '' !== $date ) {
			/* translators: 1: species, 2: date */
			$text = sprintf( __( '%1$s ready %2$s', 'fishotel-misc-plugin' ), $species, Dates::us( $date ) );
		} elseif ( '' !== $batch ) {
			/* translators: 1: species, 2: the batch's sale date */
			$text = sprintf( __( '%1$s back to its fish order\'s Ready to ship day (%2$s)', 'fishotel-misc-plugin' ), $species, Dates::us( $batch ) );
		} else {
			/* translators: %s: species */
			$text = sprintf( __( '%s: no Ready to ship day now, so not for sale — set one on its fish order', 'fishotel-misc-plugin' ), $species );
		}
		if ( ! empty( $state['ready_in_spa'] ) ) {
			$text .= ' · ' . Reserve::late_words()['label'];
		}
		return $text;
	}

	/**
	 * A full recount.
	 */
	private static function act_count( array $ctx, array $raw ) {
		$stays = self::targets( $ctx, $raw, false );
		if ( ! is_array( $stays ) ) {
			return array( 'error' => $stays );
		}
		$stay  = $stays[0];
		$count = isset( $raw['count'] ) && is_scalar( $raw['count'] ) && '' !== trim( (string) $raw['count'] ) ? (int) $raw['count'] : -1;
		if ( $count < 0 || $count > self::MAX_QTY ) {
			return array( 'error' => __( 'How many? 0–999.', 'fishotel-misc-plugin' ) );
		}

		// Fewer fish than on record, switch on: the missing ones are a loss for the shop's stock too.
		$snap    = Loss_Stock::recount_before( $ctx['store'], $ctx['settings'], $stay, $count, $ctx['today'] );
		$written = self::write( $ctx, $stay['id'], array( 'type' => 'count', 'qty' => $count, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		if ( ! $written ) {
			return array( 'error' => __( 'That could not be recorded. Try again.', 'fishotel-misc-plugin' ) );
		}

		/* translators: 1: count, 2: species */
		$message = sprintf( __( 'Count: %1$d × %2$s', 'fishotel-misc-plugin' ), $count, $stay['species'] ) . ( 0 === $count ? ' · ' . __( 'group closed', 'fishotel-misc-plugin' ) : '' );
		if ( $snap ) {
			$stock = Loss_Stock::after_loss( $ctx['store'], $ctx['settings'], $snap, $written, (int) $snap['fewer'], (int) ( $ctx['base']['actor_id'] ?? 0 ), $ctx['today'], true );
			foreach ( $stock['parts'] as $part ) {
				$message .= ' · ' . $part;
			}
		}
		return array(
			'message'   => $message,
			'event_ids' => array( $written['event_id'] ),
		);
	}

	/**
	 * A note: on one stay when stay_id is given, else on the tank's log.
	 */
	private static function act_note( array $ctx, array $raw ) {
		$note = isset( $raw['note'] ) && is_scalar( $raw['note'] ) ? Tie::typed_note( substr( sanitize_textarea_field( (string) $raw['note'] ), 0, 2000 ) ) : ''; // Typed text never poses as a tie.
		if ( '' === $note ) {
			return array( 'error' => __( 'Nothing to save.', 'fishotel-misc-plugin' ) );
		}

		if ( self::int( $raw, 'stay_id' ) > 0 ) {
			$stays = self::targets( $ctx, $raw, false );
			if ( ! is_array( $stays ) ) {
				return array( 'error' => $stays );
			}
			$written = self::write( $ctx, $stays[0]['id'], array( 'type' => 'note', 'note' => $note, 'event_at' => gmdate( 'Y-m-d H:i:s' ) ) );
			if ( ! $written ) {
				return array( 'error' => __( 'The note could not be saved. Try again.', 'fishotel-misc-plugin' ) );
			}
			return array(
				/* translators: %s: species */
				'message'   => sprintf( __( 'Note on %s saved', 'fishotel-misc-plugin' ), $stays[0]['species'] ),
				'event_ids' => array(),
			);
		}

		$id = $ctx['store']->log_tank( (int) $ctx['tank']['id'], array_merge( $ctx['base'], array( 'kind' => 'note', 'note' => $note ) ) );
		if ( ! $id ) {
			return array( 'error' => __( 'The note could not be saved. Try again.', 'fishotel-misc-plugin' ) );
		}

		return array(
			/* translators: %d: tank number */
			'message'   => sprintf( __( 'Note on Tank %d saved', 'fishotel-misc-plugin' ), (int) $ctx['tank']['number'] ),
			'event_ids' => array(),
		);
	}

	/**
	 * A copper reading on the tank.
	 */
	private static function act_copper( array $ctx, array $raw ) {
		return self::log_copper( $ctx['store'], array( 'tank' => $ctx['tank'] ), $raw, $ctx['base'], (array) $ctx['settings'] );
	}

	/**
	 * A copper reading — the one write behind the phone's Copper screen
	 * (on the page's tank) and the desk's reading box on To do (0.46.38: on
	 * a building — the whole system, every tank of it reads it — or on a
	 * temporary tank, its own water). The same rule and the same words for
	 * both: a number from 0 to 99, else "How much? A reading like 2.4.".
	 * The caller has checked the capability and the nonce, and that the
	 * place is one a reading may go on.
	 *
	 * @param object $store Store (or stand-in): log_tank(), log_building().
	 * @param array  $where tank (the tank row) or building (the building row).
	 * @param array  $raw   value.
	 * @param array  $base  actor_id, source.
	 * @param array  $settings Settings (copper_floor).
	 * @return array message, event_ids — or error.
	 */
	public static function log_copper( $store, array $where, array $raw, array $base, array $settings ) {
		$value = isset( $raw['value'] ) && is_scalar( $raw['value'] ) && is_numeric( $raw['value'] ) ? round( (float) $raw['value'], 3 ) : null;
		if ( null === $value || $value < 0 || $value > 99 ) {
			return array( 'error' => __( 'How much? A reading like 2.4.', 'fishotel-misc-plugin' ) );
		}

		$log      = array_merge( $base, array( 'kind' => 'copper', 'value' => $value ) );
		$building = isset( $where['building'] ) && is_array( $where['building'] ) ? $where['building'] : null;
		$id       = $building ? $store->log_building( (int) $building['id'], $log ) : $store->log_tank( (int) $where['tank']['id'], $log );
		if ( ! $id ) {
			return array( 'error' => __( 'The reading could not be saved. Try again.', 'fishotel-misc-plugin' ) );
		}

		$state = Protocol::copper_state( $value, (float) ( $settings['copper_floor'] ?? 0 ) );
		$text  = rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );
		$low   = 'low' === $state ? ' · ' . __( 'too low', 'fishotel-misc-plugin' ) : '';

		if ( $building ) {
			return array(
				/* translators: 1: reading, 2: building label */
				'message'   => sprintf( __( 'Copper %1$s logged · %2$s, whole system', 'fishotel-misc-plugin' ), $text, Layout::building_label( $building ) ) . $low,
				'event_ids' => array(),
			);
		}
		return array(
			/* translators: 1: reading, 2: tank number */
			'message'   => sprintf( __( 'Copper %1$s in Tank %2$d', 'fishotel-misc-plugin' ), $text, (int) $where['tank']['number'] ) . $low,
			'event_ids' => array(),
		);
	}

	/**
	 * A dose: a medication of the list (Medications — not a retired one),
	 * an amount with its unit, on the whole system (the tank's building —
	 * the Spa is one water) or on this tank alone. The amount posted is
	 * what was really added and what is logged; when the sheet's sum stood
	 * behind it (`calc`, with `rate` / `dose_label` or `now` / `target`, and
	 * `topup` / `changed` / `changed_unit` after a water change) the dose
	 * log's note carries the working — "2.16 → 2.40 ppm, 100 gal", "25 mg
	 * per gallon, 100 gal", "… · top-up after a 25 % water change" — built
	 * here from the store's gallons, never from the post. For the copper
	 * product the "Now" value is a copper reading: logged with the dose, on
	 * the same water, unless it is today's latest reading there already.
	 * A dose log of the day ticks the dose step that names the medication,
	 * the reading the copper test. No undo: a dose cannot be taken back out
	 * of the water, so the log stands (one logged wrong is corrected or
	 * removed on the day's list and on History, 0.46.44, Log_Edit).
	 *
	 * Because there is no undo, three things are refused before anything is
	 * written: a Save from a sheet that is behind the room (`seen`, the
	 * time of the medication's latest dose in that water as the sheet knew
	 * it — a newer one means a second phone, a second tap or a Save sent
	 * again; the reply carries the screen as it is now, and saving again
	 * from it goes through); for the copper product a level above 99 (the
	 * limit a plain copper reading has); and a "Bring it to" far above the
	 * copper target (24 for 2.4) until it is saved again (`sure`).
	 *
	 * With no amount, the copper product at or above its target ("Nothing
	 * to add") logs the reading alone — once, by the same rule.
	 */
	private static function act_dose( array $ctx, array $raw ) {
		return self::save_dose( $ctx, $raw );
	}

	/**
	 * The body of act_dose(), shared with the desk's "Log this dose" on To
	 * do (0.46.38, Admin_Temp::desk_dose()): the same checks, the same
	 * rows, the same answers. The caller has checked the capability and
	 * the nonce.
	 *
	 * @param array $ctx store, settings, today, tank (the tank row), base (actor_id, source); check (0.46.40) =
	 *                   true: only the checks, for a payload with `seen` (a line of several medications is
	 *                   checked whole before the first is written).
	 * @param array $raw The dose payload (see act_dose()).
	 * @return array message, event_ids, reading — or error (with stale / confirm).
	 */
	public static function save_dose( array $ctx, array $raw ) {
		$tank       = $ctx['tank'];
		$store      = $ctx['store'];
		$medication = Medications::get( Medications::clean_key( $raw['medication'] ?? '' ), Medications::from_settings( (array) $ctx['settings'] ) );
		if ( ! $medication || ! empty( $medication['retired'] ) ) {
			return array( 'error' => __( 'Which medication? Pick one.', 'fishotel-misc-plugin' ) );
		}
		$whole       = ! empty( $raw['whole'] ) && '0' !== (string) $raw['whole'];
		$building_id = (int) ( $tank['building']['id'] ?? $tank['building_id'] ?? 0 );
		$copper      = Medications::is_copper( $medication );
		$blank       = ! isset( $raw['amount'] ) || ( is_scalar( $raw['amount'] ) && '' === trim( (string) $raw['amount'] ) );
		$amount      = isset( $raw['amount'] ) && is_scalar( $raw['amount'] ) && is_numeric( $raw['amount'] ) ? round( (float) $raw['amount'], 2 ) : null;
		$args        = Dose::args_from_request( $medication, $raw, 0 );
		$only        = $blank && $copper && $args['calc'] && ( ! $whole || $building_id > 0 ); // Perhaps the reading alone.
		if ( ! $only && ( null === $amount || $amount <= 0 || $amount > self::MAX_DOSE ) ) {
			return array( 'error' => __( 'How much? An amount above 0 and at most 9999.', 'fishotel-misc-plugin' ) );
		}
		$unit = isset( $raw['unit'] ) && is_scalar( $raw['unit'] ) ? sanitize_key( $raw['unit'] ) : '';
		if ( ! $only && ! in_array( $unit, Medications::UNITS, true ) ) {
			return array( 'error' => __( 'Which unit? mg, g, ml, tsp, drops or each.', 'fishotel-misc-plugin' ) );
		}
		if ( $whole && $building_id <= 0 ) {
			return array( 'error' => __( 'This tank has no building to dose as a system.', 'fishotel-misc-plugin' ) );
		}

		// The working, and the copper product's reading — only when the sheet's sum
		// or a water change came along; a plain typed dose reads nothing more.
		$note    = '';
		$reading = '';
		$now     = null;
		$sheet   = array_key_exists( 'seen', $raw ); // A sheet or a preview says what it knew.
		if ( $args['calc'] || $args['topup'] || $sheet ) {
			$waters = Dose::waters( $store, $tank, $ctx['today'], (array) $ctx['settings'] );
			$water  = $waters[ $whole ? 'system' : 'tank' ];
			$args   = Dose::args_from_request( $medication, $raw, $water['gallons'] );
			$levels = $args['calc'] && $copper;

			foreach ( $levels ? array( 'now', 'target' ) : array() as $which ) {
				if ( isset( $args[ $which ] ) && $args[ $which ] > Dose::MAX_COPPER ) {
					return array( 'error' => __( 'A copper level is a number like 2.4 — at most 99. Check "Now" and "Bring it to".', 'fishotel-misc-plugin' ) );
				}
			}
			$now = $levels && isset( $args['now'] ) && null !== $args['now'] ? (float) $args['now'] : null;

			if ( $only ) {
				if ( null === $now || 'nothing' !== Dose::plan( $medication, $args )['state'] ) {
					return array( 'error' => __( 'How much? An amount above 0 and at most 9999.', 'fishotel-misc-plugin' ) );
				}
				$reading = Dose::save_reading( $store, $tank, $whole, $now, Dose::logged_reading( $waters, $whole, $now ), $ctx['base'] );
				if ( 'failed' === $reading ) {
					return array( 'error' => __( 'The reading could not be saved. Try again.', 'fishotel-misc-plugin' ) );
				}
				return array(
					'message'   => sprintf(
						'already' === $reading
							/* translators: 1: the reading, 2: the water */
							? __( 'Copper %1$s was logged already · %2$s · nothing to add', 'fishotel-misc-plugin' )
							/* translators: 1: the reading, 2: the water */
							: __( 'Copper %1$s logged · %2$s · nothing to add', 'fishotel-misc-plugin' ),
						Dose::level_text( $now ),
						Dose::place( $tank, $whole )
					),
					'event_ids' => array(),
					'reading'   => $reading,
				);
			}

			$newer = $sheet ? Dose::newer_dose( $water, $medication['key'], $raw['seen'] ) : null;
			if ( $newer ) {
				return array(
					/* translators: 1: the dose as it was logged, 2: clock time */
					'error' => sprintf( __( '%1$s was logged in this water at %2$s, after this sheet was opened. Check it — saving again logs another dose.', 'fishotel-misc-plugin' ), $newer['text'], $newer['at'] ),
					'stale' => Dose::defaults( $medication, $water, (array) $ctx['settings'], Medications::from_settings( (array) $ctx['settings'] ) )['dosed'],
				);
			}
			if ( $levels && Dose::far_above( $args['target'] ?? null, (array) $ctx['settings'] ) && empty( $raw['sure'] ) ) {
				return array(
					/* translators: 1: the level typed, 2: the copper target */
					'error'   => sprintf( __( '"Bring it to" %1$s is far above the copper target (%2$s). If that is right, save again.', 'fishotel-misc-plugin' ), Dose::level_text( $args['target'] ), Dose::level_text( (float) $ctx['settings']['copper_target'] ) ),
					'confirm' => (float) $args['target'],
				);
			}

			if ( ! empty( $ctx['check'] ) ) {
				return array( 'message' => '', 'event_ids' => array() ); // Everything a Save checks is right; nothing is written.
			}
			$note = Dose::working_note( $medication, $args );
			if ( null !== $now ) {
				$reading = Dose::save_reading( $store, $tank, $whole, $now, Dose::logged_reading( $waters, $whole, $now ), $ctx['base'] );
			}
		}

		$id = $store->log_dose( $building_id, $whole ? 0 : (int) $tank['id'], $medication['key'], $amount, $unit, $note, (int) $ctx['base']['actor_id'], (string) $ctx['base']['source'] );
		if ( ! $id ) {
			return array(
				'error' => 'logged' === $reading
					/* translators: %s: the reading */
					? sprintf( __( 'The dose could not be saved (the copper reading %s was logged).', 'fishotel-misc-plugin' ), Dose::level_text( $now ) )
					: __( 'The dose could not be saved.', 'fishotel-misc-plugin' ),
			);
		}

		$message = Protocol::dose_text( $medication['key'], $amount, $unit ) . ' · ' . Dose::place( $tank, $whole );
		if ( '' !== $note ) {
			$message .= ' · ' . $note;
		}
		if ( 'logged' === $reading ) {
			/* translators: %s: the reading */
			$message .= ' · ' . sprintf( __( 'copper reading %s logged', 'fishotel-misc-plugin' ), Dose::level_text( $now ) );
		} elseif ( 'already' === $reading ) {
			/* translators: %s: the reading */
			$message .= ' · ' . sprintf( __( 'copper reading %s was logged already', 'fishotel-misc-plugin' ), Dose::level_text( $now ) );
		} elseif ( 'failed' === $reading ) {
			$message .= ' · ' . __( 'the copper reading could not be logged — log it by hand', 'fishotel-misc-plugin' );
		}

		return array(
			'message'   => $message,
			'event_ids' => array(),
			'reading'   => $reading,
		);
	}

	/**
	 * A to-do item ticked off: a tank log of the step's kind whose note is
	 * the item key (Protocol::todo() reads it back the same day).
	 */
	private static function act_tick( array $ctx, array $raw ) {
		$key  = Todo::posted_key( $raw['key'] ?? '' ); // A "<" in a step's name comes back as typed.
		$kind = isset( $raw['kind'] ) ? sanitize_key( $raw['kind'] ) : 'other';
		$kind = in_array( $kind, Store::LOG_KINDS, true ) ? $kind : 'other';
		if ( '' === $key ) {
			return array( 'error' => __( 'Nothing to tick.', 'fishotel-misc-plugin' ) );
		}

		$id = $ctx['store']->log_tank( (int) $ctx['tank']['id'], array_merge( $ctx['base'], array( 'kind' => $kind, 'note' => $key ) ) );
		if ( ! $id ) {
			return array( 'error' => __( 'That could not be saved. Try again.', 'fishotel-misc-plugin' ) );
		}
		Shelf_Book::ticked( $ctx['store'], (int) $id, $kind, $key, 0, (int) $ctx['tank']['id'] ); // What the line suggested, for what is on the shelf (0.46.40).

		return array(
			/* translators: %s: to-do item */
			'message'   => sprintf( __( 'Done: %s', 'fishotel-misc-plugin' ), self::text( $raw, 'label', 80 ) ?: $key ),
			'event_ids' => array(),
		);
	}

	/**
	 * Undo = one compensating event per event id, only for events this
	 * user wrote within the undo window, and never twice for the same
	 * event (Store::undo_event() skips an id that was already undone).
	 */
	private static function act_undo( array $ctx, array $raw ) {
		$ids = isset( $raw['event_ids'] ) ? (array) $raw['event_ids'] : array();
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids || count( $ids ) > 20 ) {
			return array( 'error' => __( 'Nothing to undo.', 'fishotel-misc-plugin' ) );
		}
		return self::undo_ids( $ctx, $ids, true );
	}

	/**
	 * The Undo itself: one compensating event per id, every refusal
	 * checked before anything is written. The phone's Undo (the tank
	 * screen's and a bag's) takes only this user's events within the undo
	 * window ($own); History's Undo of a row of a split (0.46.37) sends the
	 * split's three rows through here too, from anyone, at any time.
	 *
	 * A split is taken back only whole: not while its split-off group has
	 * changed since — a count, a loss, a move, a further split, more fish
	 * (Unpack::split_off_change()): its fish would be left in two tanks, or
	 * lost. A bag's Undo whose split-off part was counted since names the
	 * tank that was counted.
	 *
	 * @param array $ctx store, settings, today, base (actor_id, source).
	 * @param int[] $ids Event ids, newest first.
	 * @param bool  $own Only this user's events within the undo window.
	 * @return array message, event_ids (and tank) — or error.
	 */
	public static function undo_ids( array $ctx, array $ids, $own = true ) {
		$store = $ctx['store'];
		$ids   = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		if ( ! $ids ) {
			return array( 'error' => __( 'Nothing to undo.', 'fishotel-misc-plugin' ) );
		}

		// A split goes back whole or not at all: its split-off group must not have changed since.
		$refused = self::split_undo_refusal( $ctx, $ids, $own );
		if ( '' !== $refused ) {
			return array(
				'error'     => $refused,
				'keep_undo' => true, // Its words name what to undo first; then this Undo can go through.
			);
		}

		// Whole or not at all: which rows would be written, and whether each of them can be, is worked out
		// before anything is written (undo_plan()). A refusal writes nothing.
		$plan = self::undo_plan( $ctx, $ids, $own );
		if ( '' !== $plan['error'] ) {
			return array(
				'error'     => $plan['error'],
				'keep_undo' => empty( $plan['gone'] ), // Refused for what stands since: the phone keeps its Undo for after.
			);
		}

		$written_ids = array();
		$stock_words = array();
		$tank_number = 0;
		foreach ( $plan['write'] as $id ) {
			$event = $store->event( $id );
			$stay  = $event ? $store->stay( (int) $event['stay_id'], $ctx['today'], $ctx['settings'] ) : null;
			if ( ! $stay ) {
				continue;
			}
			$written = $store->undo_event( $stay, $event, $ctx['base'], $ctx['today'], $ctx['settings'] );
			if ( $written ) {
				$written_ids[] = $written['event_id'];
				$given         = Loss_Stock::after_undo( $store, $ctx['settings'], $event, $ctx['today'], (int) ( $ctx['base']['actor_id'] ?? 0 ), true ); // What that loss took from the shop, back.
				if ( '' !== $given ) {
					$stock_words[] = $given;
				}
				if ( 'move' === $event['type'] && ! empty( $event['from_tank_number'] ) && Replay::is_whole_move( $event ) ) {
					$tank_number = (int) $event['from_tank_number'];
				}
			}
		}

		if ( ! $written_ids && $plan['already'] > 0 ) {
			return array(
				'message'   => __( 'Already undone', 'fishotel-misc-plugin' ),
				'event_ids' => array(),
			);
		}
		if ( ! $written_ids ) {
			return array( 'error' => __( 'That can no longer be undone.', 'fishotel-misc-plugin' ) );
		}

		$out = array(
			'message'   => __( 'Undone', 'fishotel-misc-plugin' ) . ( $stock_words ? ' · ' . implode( ' · ', $stock_words ) : '' ),
			'event_ids' => array(),
		);
		if ( $tank_number > 0 ) {
			$out['tank'] = $tank_number;
		}
		return $out;
	}

	/**
	 * Which rows an Undo writes, worked out before anything is written
	 * (store-bound, nothing written; 0.46.37). An Undo of several rows is
	 * whole or not at all: every row that would be written is checked
	 * here, and the first one that cannot be refuses the whole Undo with
	 * words that say what to undo first. Left out without a refusal (as
	 * before): a row already undone, a row that reverses nothing, and on
	 * the phone a row of another person or past the undo window; and the
	 * bag's QT start note while the group keeps fish of another bag.
	 *
	 * An arrival is held back only by what is NOT among these rows: a
	 * split that stands after this Undo, fewer fish than it brought once
	 * the rows before it gave theirs back (a split, a dead-on-arrival
	 * row), or a count. Before, its own splits in the same Undo hid the
	 * "fewer fish" check, and the write loop could leave an arrival
	 * standing after its splits were written. Nor while a loss, a dead
	 * row, a sale or a shipment after it stands outside this Undo, even
	 * when another bag's fish fill the gap (Unpack::arrival_undo_taken(),
	 * fix round 7). A loss or a sale is not
	 * taken back from under a later count, nor a move while the group was
	 * moved on since.
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param int[] $ids Event ids, newest first.
	 * @param bool  $own Only this user's events within the undo window.
	 * @return array{error: string, write: int[], already: int}
	 */
	private static function undo_plan( array $ctx, array $ids, $own ) {
		$store = $ctx['store'];
		$out   = array(
			'error'   => '',
			'write'   => array(),
			'already' => 0,
		);
		$rows  = array(); // id => event, in the order given.
		$stays = array(); // stay id => the group as it stands now.
		$gone  = 0;
		foreach ( $ids as $id ) {
			$event = $store->event( (int) $id );
			if ( ! $event || ( $own && (int) $event['actor_id'] !== (int) $ctx['base']['actor_id'] ) ) {
				continue;
			}
			if ( $own && time() - (int) strtotime( $event['created_at'] . ' UTC' ) > self::UNDO_WINDOW ) {
				continue;
			}
			$sid = (int) $event['stay_id'];
			if ( ! array_key_exists( $sid, $stays ) ) {
				$stays[ $sid ] = $store->stay( $sid, $ctx['today'], $ctx['settings'] );
			}
			if ( ! $stays[ $sid ] ) {
				continue;
			}
			if ( Replay::is_undone( (array) ( $stays[ $sid ]['events'] ?? array() ), (int) $id ) ) {
				$out['already']++;
				continue;
			}
			if ( ( ! empty( $event['from_setup_id'] ) || ! empty( $event['to_setup_id'] ) ) && Store::setup_gone( $event, (array) $store->slot_setups() ) ) {
				$gone++;
				continue; // Of a temporary tank's setup that was taken down: never undone (Store::undo_event()).
			}
			$rows[ (int) $id ] = $event;
		}
		if ( $gone > 0 && $rows ) {
			$out['error'] = __( 'Part of this cannot be undone any more: a temporary tank it used was set up again or taken down since. Nothing was changed.', 'fishotel-misc-plugin' );
			$out['gone']  = true; // Never undone: the phone drops its Undo.
			return $out;
		}

		$back    = array(); // stay id => fish the rows before give back (what is taken back counts as taken).
		$bagged  = array(); // stay id => fish its bag arrivals in these rows brought.
		$undoing = array_keys( $rows );
		foreach ( $rows as $id => $event ) {
			$sid    = (int) $event['stay_id'];
			$stay   = $stays[ $sid ];
			$events = (array) ( $stay['events'] ?? array() );
			$type   = (string) $event['type'];
			$redo   = 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO );
			if ( 'arrival' === $type && ! $redo && (int) $event['qty'] > 0 ) {
				$after = self::with_undone( $events, $undoing, (int) $id ); // The group once the other rows of this Undo are undone.
				if ( Unpack::arrival_undo_blocked( $after, (int) $id ) ) {
					$out['error'] = Unpack::split_on_text();
					return $out;
				}
				if ( Unpack::arrival_undo_short( $events, (int) $id, (int) $stay['qty_live'] + (int) ( $back[ $sid ] ?? 0 ) ) ) {
					// Fewer fish because a count lowered them: the count's words, and its Undo is the way out.
					$out['error'] = Unpack::counted_since( $after, (int) $id ) ? Unpack::undo_counted_text() : Unpack::undo_short_text();
					return $out;
				}
				// A count made after the bag sets the group's fish: the bag is not taken back from under it —
				// also when the bag's own splits are in this Undo (until 0.46.37 they let it through).
				if ( Unpack::arrival_undo_counted( $after, (int) $id ) ) {
					$out['error'] = Unpack::undo_counted_text();
					return $out;
				}
				// A loss, dead row, sale or shipment after it that is not in this Undo: refused, also when
				// another bag's fish fill the gap — nobody can tell whose fish died (fix round 7).
				if ( Unpack::arrival_undo_taken( $events, (int) $id, $undoing ) ) {
					$out['error'] = Unpack::undo_taken_text();
					return $out;
				}
				$back[ $sid ] = (int) ( $back[ $sid ] ?? 0 ) - (int) $event['qty'];
				if ( Unpack::is_bag_note( (string) ( $event['note'] ?? '' ) ) ) {
					$bagged[ $sid ] = (int) ( $bagged[ $sid ] ?? 0 ) + (int) $event['qty'];
				}
			}
			if ( 'count' === $type && ! $redo ) {
				$lasting = false;
				$refused = self::count_undo_refusal( $store, $stay, $event, $ctx['today'], $lasting );
				if ( '' !== $refused ) {
					$out['error'] = $refused;
					$out['gone']  = $lasting; // The counted tank is gone or cannot take fish: no other Undo clears it.
					return $out;
				}
			}
			if ( ! $redo && ( 'loss' === $type || 'sold' === $type || 0 < Unpack::split_sister( $event ) ) ) {
				$back[ $sid ] = (int) ( $back[ $sid ] ?? 0 ) + max( 0, (int) $event['qty'] );
			}
		}

		// A loss or sale is not taken back from under a count made after it, and a move not while the
		// group was moved on since (once the arrivals above had their say: a bag's own words come first).
		foreach ( $rows as $id => $event ) {
			if ( 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) ) {
				continue;
			}
			$events = self::with_undone( (array) ( $stays[ (int) $event['stay_id'] ]['events'] ?? array() ), $undoing, (int) $id );
			if ( in_array( (string) $event['type'], array( 'loss', 'sold' ), true ) && Unpack::counted_since( $events, (int) $id ) ) {
				$out['error'] = Unpack::loss_counted_text();
				return $out;
			}
			$later = 'move' === (string) $event['type'] ? Unpack::moved_on_since( $events, (int) $id ) : null;
			if ( $later ) {
				$tank         = $store->tank( (int) ( $later['to_tank_id'] ?? 0 ) );
				$out['error'] = Unpack::moved_on_text( (int) ( $tank['number'] ?? 0 ) );
				return $out;
			}
		}

		// A bag taken back from a group that still holds another bag's fish leaves the group's QT start
		// as it is: those fish started QT on it too (the order's Start QT late is never lost with a bag).
		foreach ( $rows as $id => $event ) {
			$sid = (int) $event['stay_id'];
			if ( 'note' === (string) $event['type'] && isset( $bagged[ $sid ] ) && (int) $stays[ $sid ]['qty_live'] + (int) ( $back[ $sid ] ?? 0 ) > 0 && 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_QT_START ) ) {
				continue;
			}
			$out['write'][] = (int) $id;
		}
		return $out;
	}

	/**
	 * Why the Undo of a full recount is refused, '' when it is not
	 * (store-bound, nothing written; 0.46.37). The same rule for the tank
	 * screen's own Undo and History's: a count a later count replaced, or
	 * whose added fish are gone, is not undone; nor one that would put
	 * fish in a tank they were not counted in (Replay::count_undo_elsewhere()):
	 * the group holds fish in another tank now, or the counted tank cannot
	 * take them any more. Every sentence names what to do instead.
	 *
	 * @param object $store   Store or stand-in.
	 * @param array  $stay    The group (with its events).
	 * @param array  $event   The count.
	 * @param string $today   Site date.
	 * @param bool   $lasting Set to true when the refusal is for the counted tank (gone, or it cannot take
	 *                        fish now): no other Undo can clear it (fix round 8).
	 * @return string
	 */
	public static function count_undo_refusal( $store, array $stay, array $event, $today, &$lasting = false ) {
		$events = (array) ( $stay['events'] ?? array() );
		if ( 'count' !== (string) ( $event['type'] ?? '' ) || 0 === strpos( (string) ( $event['note'] ?? '' ), Replay::NOTE_UNDO ) ) {
			return '';
		}
		if ( Replay::count_replaced( $events, (int) $event['id'] ) ) {
			return Unpack::count_replaced_text();
		}
		if ( Replay::count_undo_short( $stay, $events, (int) $event['id'], (string) $today ) ) {
			return Unpack::count_short_text();
		}
		// Never fish in a tank they were not counted in: a group that holds fish elsewhere now is refused,
		// naming both tanks and the two ways out; an empty one has the fish back in the counted tank
		// (Store::count_back_tank()) unless that tank cannot take them.
		$where = Replay::count_undo_elsewhere( $stay, $events, (int) $event['id'], (string) $today );
		if ( ! $where ) {
			return '';
		}
		$was = $store->tank( (int) $where['tank'] );
		$now = $store->tank( (int) $where['now'] );
		if ( $where['live'] > 0 ) {
			return Unpack::count_elsewhere_text( (int) ( $was['number'] ?? 0 ), (int) ( $now['number'] ?? 0 ), (int) $where['live'], (int) $where['change'] );
		}
		$open = Store::count_tank_open( $store, $events, (int) $where['tank'], (int) $where['at'] );
		if ( 'gone' === $open ) {
			$lasting = true;
			return Unpack::count_tank_gone_text( (int) ( $now['number'] ?? 0 ) );
		}
		if ( 'closed' === $open ) {
			$lasting = true;
			return Unpack::count_tank_closed_text( (int) ( $was['number'] ?? 0 ), (int) ( $now['number'] ?? 0 ) );
		}
		return '';
	}

	/**
	 * A group's events as they would read once the given rows are undone
	 * (pure): an "undo of #id" note added for each of them on this group,
	 * except one. Only for the checks that ask what still stands.
	 *
	 * @param array[] $events The group's events.
	 * @param int[]   $ids    Rows being undone (any group).
	 * @param int     $except A row left as it is.
	 * @return array[]
	 */
	public static function with_undone( array $events, array $ids, $except = 0 ) {
		$mine = array();
		foreach ( $events as $event ) {
			$mine[ (int) ( $event['id'] ?? 0 ) ] = true;
		}
		foreach ( $ids as $id ) {
			if ( (int) $id !== (int) $except && isset( $mine[ (int) $id ] ) ) {
				$events[] = array(
					'id'       => 0,
					'type'     => 'note',
					'qty'      => null,
					'note'     => Replay::NOTE_UNDO . (int) $id,
					'event_at' => '',
				);
			}
		}
		return $events;
	}

	/**
	 * Why an Undo that holds a split's rows is refused, '' when it is not
	 * (store-bound; nothing written): the split-off group changed since the
	 * split (Unpack::split_off_change()). Within a bag's Undo (a bag arrival
	 * on the first group in the same ids), a count of the split-off part
	 * gets the bag's own words, naming the tank that was counted. A split
	 * an older one-row Undo left half done (its first row already undone)
	 * is checked the same way for the rest.
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param int[] $ids The ids.
	 * @param bool  $own Only this user's events.
	 * @return string
	 */
	private static function split_undo_refusal( array $ctx, array $ids, $own ) {
		$store = $ctx['store'];
		$seen  = array();
		foreach ( $ids as $id ) {
			$event = $store->event( (int) $id );
			if ( ! $event || ( $own && (int) $event['actor_id'] !== (int) $ctx['base']['actor_id'] ) ) {
				continue;
			}
			// The split this row belongs to: the first group's move names the split-off group; a row of
			// the split-off group (its arrival or its move) names the group it was split off. So a split
			// an older one-row Undo left half done (its first row undone) is checked too.
			$sister_id = Unpack::split_sister( $event );
			if ( $sister_id > 0 ) {
				$first_id = (int) $event['stay_id'];
				$sister   = $store->stay( $sister_id, $ctx['today'], $ctx['settings'] );
			} else {
				if ( ! in_array( (string) $event['type'], array( 'arrival', 'move' ), true ) ) {
					continue;
				}
				$sister   = $store->stay( (int) $event['stay_id'], $ctx['today'], $ctx['settings'] );
				$first_id = $sister ? Replay::split_from( (array) ( $sister['events'] ?? array() ) ) : 0;
			}
			if ( ! $sister || $first_id <= 0 || isset( $seen[ (int) $sister['id'] ] ) ) {
				continue;
			}
			$events = (array) ( $sister['events'] ?? array() );
			$rows   = Unpack::split_off_rows( $events, $first_id );
			if ( ! $rows || ( $sister_id <= 0 && ! in_array( (int) $id, array( (int) $rows['arrival']['id'], (int) $rows['move']['id'] ), true ) ) ) {
				continue;
			}
			$seen[ (int) $sister['id'] ] = true;
			$first                       = $store->stay( $first_id, $ctx['today'], $ctx['settings'] );
			$standing                    = false;
			foreach ( $ids as $other ) {
				$row = $store->event( (int) $other );
				if ( ! $row ) {
					continue;
				}
				$mine = (int) $row['stay_id'] === (int) $sister['id'] ? $events : (array) ( $first['events'] ?? array() );
				if ( ( ( (int) $row['stay_id'] === (int) $sister['id'] && in_array( (int) $other, array( (int) $rows['arrival']['id'], (int) $rows['move']['id'] ), true ) ) || ( (int) $row['stay_id'] === $first_id && (int) $sister['id'] === Unpack::split_sister( $row ) ) ) && ! Replay::is_undone( $mine, (int) $other ) ) {
					$standing = true;
				}
			}
			if ( ! $standing ) {
				continue; // Every row of it in this Undo was undone already.
			}
			$change = Unpack::split_off_change( $events, (int) $rows['move']['id'], $ids );
			if ( ! $change ) {
				continue;
			}
			$bag = false;
			foreach ( $ids as $other ) {
				$row = $store->event( (int) $other );
				if ( $row && 'arrival' === (string) $row['type'] && (int) $row['stay_id'] === $first_id && Unpack::is_bag_note( (string) ( $row['note'] ?? '' ) ) ) {
					$bag = true;
				}
			}
			if ( $bag && 'count' === (string) $change['type'] ) {
				return Unpack::undo_counted_split_text( (int) ( $sister['tank_number'] ?? 0 ) );
			}
			$to = $store->tank( (int) ( $rows['move']['to_tank_id'] ?? 0 ) );
			return Unpack::split_changed_text( $change, (int) ( $to['number'] ?? ( $sister['tank_number'] ?? 0 ) ) );
		}
		return '';
	}

	/**
	 * Whether a stay's group was split on into another tank and that split
	 * still stands: a move noted "split to #…" that was not undone.
	 *
	 * @param array[] $events The stay's events.
	 * @return bool
	 */
	public static function split_on( array $events ) {
		foreach ( $events as $event ) {
			if ( 'move' === (string) ( $event['type'] ?? '' ) && 0 === strpos( (string) ( $event['note'] ?? '' ), 'split to #' ) && ! Replay::is_undone( $events, (int) ( $event['id'] ?? 0 ) ) ) {
				return true;
			}
		}
		return false;
	}

	private static function act_alias( array $ctx, array $raw ) {
		$store      = $ctx['store'];
		$alias      = self::text( $raw, 'alias', 120 );
		$product_id = max( 0, self::int( $raw, 'product_id' ) );
		$species    = self::text( $raw, 'species', 120 );

		if ( $product_id > 0 && '' === $store->product_title( $product_id ) ) {
			$product_id = 0;
		}
		if ( '' === $alias || ( '' === $species && 0 === $product_id ) ) {
			return array( 'error' => __( 'Nothing to learn.', 'fishotel-misc-plugin' ) );
		}
		if ( '' === $species ) {
			$species = $store->product_title( $product_id );
		}
		if ( ! $store->add_alias( $alias, $product_id, $species ) ) {
			return array( 'error' => __( 'The alias could not be saved. Try again.', 'fishotel-misc-plugin' ) );
		}

		return array(
			/* translators: 1: spoken words, 2: species */
			'message'   => sprintf( __( 'Learned: "%1$s" = %2$s', 'fishotel-misc-plugin' ), $alias, $species ),
			'event_ids' => array(),
		);
	}

	/* ============================================================== */
	/*  AJAX: parse, suggest, screen                                   */
	/* ============================================================== */

	/**
	 * The tank list for the parser.
	 *
	 * @param Store $store Store.
	 * @return array[]
	 */
	private static function parser_tanks( Store $store ) {
		$tanks = array();
		foreach ( $store->tanks( false ) as $tank ) {
			if ( 'offline' === (string) $tank['building']['status'] || Temp_Tanks::is_free( $tank ) ) {
				continue; // A slot with nothing set up is no tank to speak of.
			}
			$tanks[] = array(
				'id'       => (int) $tank['id'],
				'number'   => (int) $tank['number'],
				'building' => (int) $tank['building']['number'],
				// What it behaves as: a quarantine temporary tank takes arrivals like the Spa.
				'area'     => Temp_Tanks::effective_area( $tank ),
				'level'    => (int) $tank['level'],
				'position' => (int) $tank['position'],
				'status'   => (string) $tank['status'],
			);
		}
		return $tanks;
	}

	/**
	 * Each building's water for the parser ("the 100 gallon system"): the
	 * building's number, its system gallons and one of its tanks — the
	 * lowest number — to stand for it. Buildings without tanks or without
	 * a known volume are left out.
	 *
	 * @param object $store Store (or the tests' stand-in): buildings(), tanks().
	 * @return array[] building, gallons, tank.
	 */
	public static function parser_systems( $store ) {
		$tanks = (array) $store->tanks( false );
		$out   = array();
		foreach ( (array) $store->buildings() as $building ) {
			if ( 'offline' === (string) ( $building['status'] ?? '' ) ) {
				continue;
			}
			$first = 0;
			foreach ( $tanks as $tank ) {
				if ( (int) $tank['building_id'] === (int) $building['id'] && ( 0 === $first || (int) $tank['number'] < $first ) ) {
					$first = (int) $tank['number'];
				}
			}
			$gallons = Layout::system_gallons( $building, $tanks );
			if ( $first > 0 && $gallons > 0 ) {
				$out[] = array(
					'building' => (int) $building['number'],
					'gallons'  => $gallons,
					'tank'     => $first,
				);
			}
		}
		return $out;
	}

	/**
	 * The occupants of a tank for the parser.
	 *
	 * @param Store      $store    Store.
	 * @param array|null $tank     Tank row.
	 * @param string     $today    Site date.
	 * @param array      $settings Settings.
	 * @return array[]
	 */
	private static function parser_occupants( Store $store, $tank, $today, array $settings ) {
		$occupants = array();
		if ( ! $tank ) {
			return $occupants;
		}
		foreach ( $store->open_stays( array( 'tank_id' => (int) $tank['id'] ), $today, $settings ) as $stay ) {
			$occupants[] = array(
				'stay_id'    => (int) $stay['id'],
				'species'    => (string) $stay['species'],
				'product_id' => $stay['product_id'],
				'qty_live'   => (int) $stay['qty_live'],
			);
		}
		return $occupants;
	}

	/**
	 * The open groups a spoken QT start offers (0.46.36): those of one tank,
	 * or of every tank of its building ("for the whole system"), as the page
	 * reads occupants, each with its tank number.
	 *
	 * @param Store  $store    Store.
	 * @param int    $number   The tank.
	 * @param string $scope    tank | system.
	 * @param string $today    Site date.
	 * @param array  $settings Settings.
	 * @return array[]
	 */
	private static function qt_groups( Store $store, $number, $scope, $today, array $settings ) {
		$tank = $number > 0 ? $store->tank_by_number( $number ) : null;
		if ( ! $tank ) {
			return array();
		}
		$filter = 'system' === $scope ? array( 'building_id' => (int) $tank['building_id'] ) : array( 'tank_id' => (int) $tank['id'] );
		$out    = array();
		foreach ( $store->open_stays( $filter, $today, $settings ) as $stay ) {
			$out[] = array_merge( self::occupant( $stay ), array( 'tank' => (int) ( $stay['tank_number'] ?? 0 ) ) );
		}
		return $out;
	}

	/**
	 * A transcript → structured preview. When the phrase names another
	 * tank ("2 dead in 513" from 521's page) the parse is run again with
	 * THAT tank's occupants. A dose phrase comes back ready to confirm
	 * (dose_preview()); `dose_tank` is the tank picked on the page when the
	 * spoken one was not known.
	 */
	public function ajax_parse() {
		self::guard();

		$raw   = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$text  = self::text( $raw, 'text', 300 );
		$tankn = self::int( $raw, 'tank' );

		$store    = new Store();
		$settings = Settings::get();
		$today    = Clean_Room::today();
		$tanks    = self::parser_tanks( $store );
		$species  = $store->species_candidates();
		$tank     = $tankn > 0 ? $store->tank_by_number( $tankn ) : null;

		$context = array(
			'tank'        => $tank ? (int) $tank['number'] : null,
			'tanks'       => $tanks,
			'species'     => $species,
			'occupants'   => self::parser_occupants( $store, $tank, $today, $settings ),
			'medications' => array_values( Medications::active( Medications::from_settings( $settings ) ) ),
			'systems'     => self::parser_systems( $store ),
			// 0.46.36: the site date (day words: "start QT Monday", "arrived Friday") and the standard sizes (a size in inches).
			'today'       => $today,
			'sizes'       => Sizes::standard( $store, $settings )['sizes'],
		);
		$preview = Parser::parse( $text, $context );

		if ( 'qt_start' === $preview['intent'] ) {
			// The groups the read-back offers (the owner ticks, then confirms): the spoken tank's, or its whole system's.
			$preview['groups'] = self::qt_groups( $store, (int) $preview['tank'], (string) ( $preview['qt_start']['scope'] ?? 'tank' ), $today, $settings );
			wp_send_json_success( array( 'preview' => $preview ) );
		}

		if ( 'dose' === $preview['intent'] ) {
			wp_send_json_success( array( 'preview' => self::dose_preview( $preview, $store, self::int( $raw, 'dose_tank' ), $today, $settings ) ) );
		}

		if ( ! empty( $preview['tank_spoken'] ) && $preview['tank_known'] && (int) $preview['tank'] !== (int) $context['tank'] ) {
			$other = $store->tank_by_number( (int) $preview['tank'] );
			if ( $other ) {
				$context['occupants'] = self::parser_occupants( $store, $other, $today, $settings );
				$preview              = Parser::parse( $text, $context );
			}
		}

		wp_send_json_success( array( 'preview' => $preview ) );
	}

	/**
	 * A parsed dose phrase made ready to confirm (Dose::enrich()): the
	 * water, today's reading as "Now", the due step's level or rate, and
	 * the sum with its working — for the tank the phrase names, else the
	 * page's; `$forced_tank` (picked on the page) stands in for a spoken
	 * tank that is not in the layout. Reads only.
	 *
	 * @param array  $preview     Parser::parse() with intent 'dose'.
	 * @param object $store       Store (or the tests' stand-in).
	 * @param int    $forced_tank A tank number picked on the page (0 = none).
	 * @param string $today       Site date.
	 * @param array  $settings    Settings.
	 * @return array The preview.
	 */
	public static function dose_preview( array $preview, $store, $forced_tank, $today, array $settings ) {
		$number = (int) $forced_tank;
		if ( $number <= 0 && ! empty( $preview['tank_known'] ) ) {
			$number = (int) ( $preview['tank'] ?? 0 );
		}
		$tank = $number > 0 ? $store->tank_by_number( $number ) : null;
		if ( ! $tank || 'offline' === (string) $tank['status'] || Temp_Tanks::is_free( $tank ) ) {
			return $preview; // No such tank, a dry one, or a slot with nothing set up: no water to dose.
		}
		if ( (int) $forced_tank > 0 ) {
			$preview['tank']       = $number;
			$preview['tank_known'] = true;
			$preview['needs']      = array_values( array_diff( (array) ( $preview['needs'] ?? array() ), array( 'tank' ) ) );
		}
		return Dose::enrich( $preview, $store, $tank, $today, $settings );
	}

	/**
	 * Species suggestions for the search box — or, with kind=customers, the
	 * shop's customers for "Reserve…" (who the fish are held for).
	 */
	public function ajax_suggest() {
		self::guard();

		$raw  = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$term = self::text( $raw, 'term', 80 );

		if ( 'customers' === self::text( $raw, 'kind', 20 ) ) {
			// "Reserve…" → For whom?: the shop's customers whose name or e-mail holds what was typed.
			wp_send_json_success( array( 'items' => Reserve_Shop::customers( $term ) ) );
		}

		$store = new Store();

		$items = $store->fish_search( $term, 8 );

		wp_send_json_success(
			array(
				'items' => $items,
				'hint'  => $store->search_hint( $term, $items ),
			)
		);
	}

	/**
	 * The ?unpack= value (pure): an order id, or 'waiting' (the order
	 * waiting to be unpacked); '' for anything else.
	 *
	 * @param string $value The query value.
	 * @return string
	 */
	public static function unpack_param( $value ) {
		$value = (string) $value;
		if ( 'waiting' === $value ) {
			return 'waiting';
		}
		return 1 === preg_match( '/^[1-9]\d{0,9}$/', $value ) ? $value : '';
	}

	/**
	 * The fish orders waiting to be unpacked, for the page's config.
	 *
	 * @return array[]
	 */
	private static function waiting_rows() {
		try {
			return Unpack_Bag::waiting_orders( new Store(), Clean_Room::today(), Settings::get() );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * Unpack on the phone (0.46.36) — reads only, nothing is written here:
	 * op=orders (the orders waiting), op=screen (one order: order_id), and
	 * op=parse (a spoken or typed bag: texts[] — up to three alternatives —
	 * matched against that order's lines).
	 */
	public function ajax_unpack() {
		self::guard();

		$raw      = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().
		$op       = isset( $raw['op'] ) ? sanitize_key( $raw['op'] ) : '';
		$store    = new Store();
		$settings = Settings::get();
		$today    = Clean_Room::today();

		if ( ! Store::tables_exist() ) {
			wp_send_json_error( array( 'message' => __( 'The Systems tables are missing — deactivate and reactivate the plugin.', 'fishotel-misc-plugin' ) ), 500 );
		}
		if ( 'orders' === $op ) {
			wp_send_json_success( array( 'orders' => Unpack_Bag::waiting_orders( $store, $today, $settings ) ) );
		}
		$order_id = self::int( $raw, 'order_id' );
		$screen   = $order_id > 0 ? Unpack_Bag::screen( $store, $order_id, $today, $settings ) : null;
		if ( ! $screen ) {
			wp_send_json_error( array( 'message' => __( 'That fish order no longer exists.', 'fishotel-misc-plugin' ) ), 404 );
		}
		if ( 'parse' === $op ) {
			$texts = array();
			foreach ( isset( $raw['texts'] ) && is_array( $raw['texts'] ) ? array_slice( $raw['texts'], 0, 3 ) : array() as $text ) {
				if ( is_scalar( $text ) ) {
					$texts[] = substr( sanitize_text_field( (string) $text ), 0, 300 );
				}
			}
			$order = $store->order( $order_id );
			$lines = array();
			foreach ( (array) ( $order['lines'] ?? array() ) as $index => $line ) {
				$lines[] = $line + array( 'state' => (string) ( $screen['lines'][ $index ]['state'] ?? '' ) );
			}
			$read = Unpack_Parser::bag( $texts, $lines, self::parser_tanks( $store ), Sizes::standard( $store, $settings )['sizes'], (array) $store->aliases() );
			wp_send_json_success(
				array(
					'read'   => $read,
					'unpack' => $screen,
				)
			);
		}
		wp_send_json_success( array( 'unpack' => $screen ) );
	}


	/**
	 * The Voice check's words (0.46.38.1), handed to the page only on its
	 * own address (&voice=1); js/front-desk-voice.js asks for each with t().
	 *
	 * @return array<string, string>
	 */
	public static function voice_i18n() {
		return array(
			'vcNoSize'             => __( 'no size said', 'fishotel-misc-plugin' ),
			'vcInches'             => __( '%s in', 'fishotel-misc-plugin' ),
			'vcNotCame'            => __( 'Did not come: %s', 'fishotel-misc-plugin' ),
			'vcWhichFish'          => __( 'which fish?', 'fishotel-misc-plugin' ),
			'vcFish'               => __( '%s fish', 'fishotel-misc-plugin' ),
			'vcCountNotSaid'       => __( '(count not said)', 'fishotel-misc-plugin' ),
			'vcTank'               => __( 'Tank %s', 'fishotel-misc-plugin' ),
			'vcNoTank'             => __( 'no tank said', 'fishotel-misc-plugin' ),
			'vcNotListening'       => __( 'Not listening', 'fishotel-misc-plugin' ),
			'vcTapStart'           => __( 'Tap Start listening. The phone asks to use the microphone the first time.', 'fishotel-misc-plugin' ),
			'vcNothingYet'         => __( 'Nothing yet. Say the wake phrase, then for example: "confirmed received 2 four inch purple firefish in tank 521".', 'fishotel-misc-plugin' ),
			'vcLockNotYet'         => __( 'Kept the screen on: not yet', 'fishotel-misc-plugin' ),
			'vcSelfNotYet'         => __( 'Heard itself talking: not tested yet (tick "Read it back aloud").', 'fishotel-misc-plugin' ),
			'vcSayWake'            => __( 'Say "%s", then the command.', 'fishotel-misc-plugin' ),
			'vcLockOff'            => __( 'Kept the screen on: no (the tick is off)', 'fishotel-misc-plugin' ),
			'vcLockCannot'         => __( 'Kept the screen on: no — this browser cannot', 'fishotel-misc-plugin' ),
			'vcLockRefused'        => __( 'Kept the screen on: no — refused (battery saver?)', 'fishotel-misc-plugin' ),
			'vcLockYes'            => __( 'Kept the screen on: yes', 'fishotel-misc-plugin' ),
			'vcLockStopped'        => __( 'Kept the screen on: stopped at %s', 'fishotel-misc-plugin' ),
			'vcPageHiddenShort'    => __( '(page hidden)', 'fishotel-misc-plugin' ),
			'vcLockNo'             => __( 'Kept the screen on: no — %s (battery saver?)', 'fishotel-misc-plugin' ),
			'vcRefused'            => __( 'refused', 'fishotel-misc-plugin' ),
			'vcErrNoSpeech'        => __( '(nothing said for a while)', 'fishotel-misc-plugin' ),
			'vcErrNetwork'         => __( '(no internet: this browser sends the sound to a server)', 'fishotel-misc-plugin' ),
			'vcErrNotAllowed'      => __( '(microphone refused — allow it in the browser settings)', 'fishotel-misc-plugin' ),
			'vcErrService'         => __( '(speech service off — on an iPhone, Siri or Dictation must be on)', 'fishotel-misc-plugin' ),
			'vcErrNoMic'           => __( '(no microphone)', 'fishotel-misc-plugin' ),
			'vcErrAborted'         => __( '(stopped)', 'fishotel-misc-plugin' ),
			'vcListening'          => __( 'Listening', 'fishotel-misc-plugin' ),
			'vcError'              => __( 'Error:', 'fishotel-misc-plugin' ),
			'vcMicNotAllowed'      => __( 'The microphone is not allowed', 'fishotel-misc-plugin' ),
			'vcCouldNotStart'      => __( 'Could not start listening: %s', 'fishotel-misc-plugin' ),
			'vcLogHiddenEnd'       => __( 'The browser stopped listening (page hidden). Not restarted.', 'fishotel-misc-plugin' ),
			'vcStoppedHidden'      => __( 'Stopped: the page was hidden. Tap Start listening again.', 'fishotel-misc-plugin' ),
			'vcLogGaveUp'          => __( 'The browser stopped listening 5 times in a row at once. Not restarted.', 'fishotel-misc-plugin' ),
			'vcKeepsStopping'      => __( 'It keeps stopping. Tap Start listening again.', 'fishotel-misc-plugin' ),
			'vcRestarting'         => __( 'Restarting…', 'fishotel-misc-plugin' ),
			'vcRestartingNote'     => __( 'The browser stopped listening. Starting again.', 'fishotel-misc-plugin' ),
			'vcLogRestarted'       => __( 'The browser stopped listening. Restarted.', 'fishotel-misc-plugin' ),
			'vcLogRestartFailed'   => __( 'The browser stopped listening. Restart failed — tap Start listening.', 'fishotel-misc-plugin' ),
			'vcTapAgain'           => __( 'Tap Start listening again.', 'fishotel-misc-plugin' ),
			'vcLogHeardSelf'       => __( 'Heard while the phone was talking: "%s" — it heard itself.', 'fishotel-misc-plugin' ),
			'vcLogHeardTalking'    => __( 'Heard while the phone was talking: "%s"', 'fishotel-misc-plugin' ),
			'vcLogWake'            => __( 'Wake phrase caught in "%s"', 'fishotel-misc-plugin' ),
			'vcAwake'              => __( 'Awake: say the command now (8 seconds).', 'fishotel-misc-plugin' ),
			'vcLogAlmost'          => __( 'Almost the wake phrase, not taken: "%s"', 'fishotel-misc-plugin' ),
			'vcYesHeard'           => __( 'YES heard for: %s (practice — nothing saved)', 'fishotel-misc-plugin' ),
			'vcLogYes'             => __( 'Yes heard in time.', 'fishotel-misc-plugin' ),
			'vcSpokenSaved'        => __( 'Saved. Practice only.', 'fishotel-misc-plugin' ),
			'vcYesNothing'         => __( 'Yes heard, but nothing was waiting for a yes. Ignored.', 'fishotel-misc-plugin' ),
			'vcLogYesNothing'      => __( 'Yes with nothing waiting. Ignored.', 'fishotel-misc-plugin' ),
			'vcCancelled'          => __( 'Cancelled.', 'fishotel-misc-plugin' ),
			'vcLogCancelled'       => __( 'Cancelled by voice.', 'fishotel-misc-plugin' ),
			'vcUndo'               => __( 'Undo heard (practice — nothing to undo).', 'fishotel-misc-plugin' ),
			'vcLogUndo'            => __( 'Undo heard.', 'fishotel-misc-plugin' ),
			'vcSplitChoice'        => __( '%1$s fish · %2$s in?', 'fishotel-misc-plugin' ),
			'vcSplitNote'          => __( 'Heard "%1$s inch": no fish order uses that size. Did you say %2$s %3$s inch?', 'fishotel-misc-plugin' ),
			'vcYesHint'            => __( 'To practice: say "%s, yes" within 10 seconds. Anything else cancels.', 'fishotel-misc-plugin' ),
			'vcLogCommand'         => __( 'Command: %s', 'fishotel-misc-plugin' ),
			'vcSpokenSplit'        => __( 'Did you mean %1$s fish, %2$s inch?', 'fishotel-misc-plugin' ),
			'vcCouldNotTalk'       => __( 'Could not talk: %s', 'fishotel-misc-plugin' ),
			'vcSelfCount'          => __( 'Heard itself talking: %1$d of %2$d times something was heard while it talked.', 'fishotel-misc-plugin' ),
			'vcSelfNone'           => __( 'Heard itself talking: nothing heard while it talked (yet).', 'fishotel-misc-plugin' ),
			'vcStarting'           => __( 'Starting…', 'fishotel-misc-plugin' ),
			'vcAllowMic'           => __( 'Allow the microphone if the phone asks.', 'fishotel-misc-plugin' ),
			'vcLogStart'           => __( 'Start tapped.', 'fishotel-misc-plugin' ),
			'vcCouldNotStartShort' => __( 'Could not start listening.', 'fishotel-misc-plugin' ),
			'vcStopped'            => __( 'Stopped.', 'fishotel-misc-plugin' ),
			'vcLogStop'            => __( 'Stop tapped.', 'fishotel-misc-plugin' ),
			'vcLogHidden'          => __( 'Page hidden: stopped listening.', 'fishotel-misc-plugin' ),
			'vcLogWakeNow'         => __( 'Wake phrase now: %s', 'fishotel-misc-plugin' ),
			'vcSelfWatch'          => __( 'Heard itself talking: say a command and watch this line.', 'fishotel-misc-plugin' ),
			'vcMissListen'         => __( 'listening (speech recognition)', 'fishotel-misc-plugin' ),
			'vcMissLock'           => __( 'keeping the screen on (wake lock)', 'fishotel-misc-plugin' ),
			'vcMissTalk'           => __( 'talking (speech synthesis)', 'fishotel-misc-plugin' ),
			'vcMissHttps'          => __( 'a secure https address', 'fishotel-misc-plugin' ),
			'vcStopsOne'           => __( 'The browser stopped listening %d time.', 'fishotel-misc-plugin' ),
			'vcStops'              => __( 'The browser stopped listening %d times.', 'fishotel-misc-plugin' ),
			'vcRestartsOne'        => __( 'Restarted %d time.', 'fishotel-misc-plugin' ),
			'vcRestarts'           => __( 'Restarted %d times.', 'fishotel-misc-plugin' ),
			'vcFailsOne'           => __( 'Could not restart %d time.', 'fishotel-misc-plugin' ),
			'vcFails'              => __( 'Could not restart %d times.', 'fishotel-misc-plugin' ),
			'vcTime'               => __( 'Listening time: %s', 'fishotel-misc-plugin' ),
			'vcMissing'            => __( 'Missing on this browser: %s.', 'fishotel-misc-plugin' ),
			'vcNothingMissing'     => __( 'Nothing missing: this browser can listen, keep the screen on and talk.', 'fishotel-misc-plugin' ),
			'vcReportTitle'        => __( 'Voice check report', 'fishotel-misc-plugin' ),
			'vcReportBrowser'      => __( 'Browser: %s', 'fishotel-misc-plugin' ),
			'vcReportHome'         => __( 'Opened from the Home Screen: %s', 'fishotel-misc-plugin' ),
			'vcYes'                => __( 'yes', 'fishotel-misc-plugin' ),
			'vcNo'                 => __( 'no', 'fishotel-misc-plugin' ),
			'vcReportWake'         => __( 'Wake phrase: %s', 'fishotel-misc-plugin' ),
			'vcReportCaught'       => __( 'Caught: %1$d · Almost: %2$d', 'fishotel-misc-plugin' ),
			'vcStop'               => __( 'Stop listening', 'fishotel-misc-plugin' ),
			'vcStart'              => __( 'Start listening', 'fishotel-misc-plugin' ),
			'vcCopied'             => __( 'Copied. Paste it in a message.', 'fishotel-misc-plugin' ),
			'vcNotCopied'          => __( 'Could not copy: take a screenshot instead.', 'fishotel-misc-plugin' ),
			'vcTitle'              => __( 'Voice check', 'fishotel-misc-plugin' ),
			'vcIntro'              => __( 'Practice only: nothing is saved and nothing goes to the shop. It shows whether this phone can keep listening for a wake phrase in the fish room.', 'fishotel-misc-plugin' ),
			'vcPrivacy'            => __( 'While it listens, the phone\'s browser sends the sound to its maker\'s speech service — the same as "Say a bag".', 'fishotel-misc-plugin' ),
			'vcCannot'             => __( 'This browser cannot listen. Try Chrome on Android or Safari on iPhone.', 'fishotel-misc-plugin' ),
			'vcCannotHttps'        => __( 'This page also needs an https address.', 'fishotel-misc-plugin' ),
			'vcCannotHome'         => __( 'On an iPhone, a page added to the Home Screen cannot listen: open it in Safari itself.', 'fishotel-misc-plugin' ),
			'vcWakeLabel'          => __( 'Wake phrase', 'fishotel-misc-plugin' ),
			'vcReadAloud'          => __( 'Read it back aloud', 'fishotel-misc-plugin' ),
			'vcKeepOn'             => __( 'Keep the screen on', 'fishotel-misc-plugin' ),
			'vcNow'                => __( 'Now', 'fishotel-misc-plugin' ),
			'vcIHeard'             => __( 'I heard', 'fishotel-misc-plugin' ),
			'vcCaught'             => __( 'Wake phrase caught', 'fishotel-misc-plugin' ),
			'vcAlmost'             => __( 'Almost (not taken)', 'fishotel-misc-plugin' ),
			'vcUnderstood'         => __( 'Command understood', 'fishotel-misc-plugin' ),
			'vcChecks'             => __( 'Checks', 'fishotel-misc-plugin' ),
			'vcHappened'           => __( 'What happened (newest first)', 'fishotel-misc-plugin' ),
			'vcCopy'               => __( 'Copy this report', 'fishotel-misc-plugin' ),
			'vcBack'               => __( 'Back to the Front Desk', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The words of the Unpack screens (0.46.36).
	 *
	 * @return array<string, string>
	 */
	public static function unpack_i18n() {
		return array(
			'unpackTitle'    => __( 'Unpacking %s', 'fishotel-misc-plugin' ),
			'unpackRow'      => __( 'Unpack %1$s · %2$d lines, %3$d to go', 'fishotel-misc-plugin' ),
			/* translators: %s: fish order ref */
			'unpackDesk'     => __( 'Fish order %s: check it in at the desk', 'fishotel-misc-plugin' ),
			'unpackRowOne'   => __( 'Unpack %1$s · %2$d line, %3$d to go', 'fishotel-misc-plugin' ),
			'unpackAnother'  => __( 'Unpack another order…', 'fishotel-misc-plugin' ),
			'unpackBand'     => __( 'Fish from fish order %s? Unpack it — so they count with the order.', 'fishotel-misc-plugin' ),
			'unpackIt'       => __( 'Unpack it', 'fishotel-misc-plugin' ),
			'unpackWhich'    => __( 'Which fish order?', 'fishotel-misc-plugin' ),
			'unpackNone'     => __( 'No fish order is waiting to unpack. Enter it at the desk first (Systems → Fish orders), or use Arrival for fish that are on no order.', 'fishotel-misc-plugin' ),
			'unpackWhen'     => __( 'When did these fish come in?', 'fishotel-misc-plugin' ),
			'unpackToday'    => __( 'Today, %s', 'fishotel-misc-plugin' ),
			'unpackOrderDay' => __( '%s (the order\'s Received date)', 'fishotel-misc-plugin' ),
			'unpackOtherDay' => __( 'Another day…', 'fishotel-misc-plugin' ),
			'unpackQtLate'   => __( 'Start QT late', 'fishotel-misc-plugin' ),
			'unpackQtOn'     => __( 'QT starts on', 'fishotel-misc-plugin' ),
			'unpackQtHint'   => __( 'Until then the fish are fed and nothing is dosed for them. Received stays the day they came in.', 'fishotel-misc-plugin' ),
			'unpackGoOn'     => __( 'Go on', 'fishotel-misc-plugin' ),
			'sayBag'         => __( 'Say a bag', 'fishotel-misc-plugin' ),
			'typeBag'        => __( 'Type a bag', 'fishotel-misc-plugin' ),
			'sayLike'        => __( 'Say it like: "Check in a 6 inch Blonde naso into Tank 511"', 'fishotel-misc-plugin' ),
			'findFish'       => __( 'Find a fish…', 'fishotel-misc-plugin' ),
			'stillToUnpack'  => __( 'Still to unpack', 'fishotel-misc-plugin' ),
			'inWord'         => __( 'In', 'fishotel-misc-plugin' ),
			'didNotCome'     => __( 'Did not come', 'fishotel-misc-plugin' ),
			'cameAfterAll'   => __( 'It came after all', 'fishotel-misc-plugin' ),
			'notOnOrder'     => __( 'Not on this order…', 'fishotel-misc-plugin' ),
			'restNotCame'    => __( 'Done — the rest did not come', 'fishotel-misc-plugin' ),
			'yesPutIn'       => __( 'Yes, put it in', 'fishotel-misc-plugin' ),
			'change'         => __( 'Change', 'fishotel-misc-plugin' ),
			'notThisFish'    => __( 'Not this fish', 'fishotel-misc-plugin' ),
			'sayAgain'       => __( 'Say it again', 'fishotel-misc-plugin' ),
			'howManyBag'     => __( 'How many in the bag', 'fishotel-misc-plugin' ),
			'sizeInches'     => __( 'Size (inches)', 'fishotel-misc-plugin' ),
			'notMeasured'    => __( 'Not measured', 'fishotel-misc-plugin' ),
			'deadOnArrival'  => __( 'Dead on arrival', 'fishotel-misc-plugin' ),
			'tankWord'       => __( 'Tank', 'fishotel-misc-plugin' ),
			'anotherTank'    => __( '+ Another tank', 'fishotel-misc-plugin' ),
			'noSpeechHeard'  => __( 'Nothing heard. Tap Say a bag and speak.', 'fishotel-misc-plugin' ),
			'speechNetwork'  => __( 'Voice needs a connection here. Tap the fish in the list, or use the keyboard\'s mic.', 'fishotel-misc-plugin' ),
			'speechDenied'   => __( 'The phone did not allow the microphone. Allow it in the browser\'s settings, or tap the fish in the list.', 'fishotel-misc-plugin' ),
			'oneBagAtATime'  => __( 'One bag at a time: say one fish, then the next.', 'fishotel-misc-plugin' ),
			'addToOrder'     => __( 'Add it to this order', 'fishotel-misc-plugin' ),
			'oneOfLines'     => __( 'It is one of the lines…', 'fishotel-misc-plugin' ),
			'anotherBag'     => __( 'Yes, another bag', 'fishotel-misc-plugin' ),
			'differentFish'  => __( 'These are different fish — put them in', 'fishotel-misc-plugin' ),
			'no'             => __( 'No', 'fishotel-misc-plugin' ),
			'unpackOrder'    => __( 'Unpack order %s instead', 'fishotel-misc-plugin' ),
			'rememberFor'    => __( 'Remember "%1$s" for %2$s', 'fishotel-misc-plugin' ),
			'remembered'     => __( 'Remembered: "%1$s" is %2$s.', 'fishotel-misc-plugin' ),
			'typeAgain'      => __( 'Type it again', 'fishotel-misc-plugin' ),
			'typeLike'       => __( 'Type it like: "Check in a 6 inch Blonde naso into Tank 511"', 'fishotel-misc-plugin' ),
			// 0.46.38.1: "What you can say", folded under Say a bag.
			'whatYouCanSay'  => __( 'What you can say', 'fishotel-misc-plugin' ),
			'sayLead'        => __( 'Start with Confirmed received, Received, Confirm or Check in. Then how many, the size, the fish and the tank. Then tap Yes.', 'fishotel-misc-plugin' ),
			'sayTankHere'    => __( 'Opened from a tank\'s QR code? Leave the tank out: the bag goes into that tank.', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The refreshed screen for a tank.
	 */
	public function ajax_screen() {
		self::guard();

		$raw = wp_unslash( $_POST ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in guard().

		wp_send_json_success( array( 'screen' => self::screen_data( self::int( $raw, 'tank' ) ) ) );
	}
}
