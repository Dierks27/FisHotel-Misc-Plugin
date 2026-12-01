<?php
/**
 * The 4x6 invoice's buttons and its download (wp-admin only).
 *
 *   - On the order screen of an order with a sticker letter (the flag
 *     `_fishotel_sticker_mail_letter`): a "Sticker letter" box on the side
 *     with one button, "Print 4x6 invoice". Legacy and HPOS screens. With
 *     the Edit screens section's layout it sits right under ShipTracker's
 *     USPS Letter Tracking box (Order_Screen places it).
 *   - Any order: "Print 4x6 invoice" in its Order actions drop-down (its
 *     Apply button prints without saving the order — js/invoice-4x6.js; when
 *     the order is saved with it chosen, the next screen starts the file)
 *     and in the orders list's bulk actions (every order picked, one file,
 *     oldest first).
 *   - The Today page: a "4x6 invoice #1234" link beside each order of
 *     "Stickers to mail by letter" (Letter::today_line()).
 *
 * Every one of them is a link to admin-post.php?action=fishotel_sticker_invoice
 * with the orders and a nonce made for exactly those orders; answer() checks
 * who asks (edit_shop_orders) and the nonce, then hands back the PDF named
 * RX106HD_sticker_<number>.pdf. Nothing is written: no order, note or meta.
 *
 * WHERE THE FILE GOES. The owner's Print Watcher prints what lands in ONE
 * folder (Documents → FisHotel-PrintQueue), not the Downloads folder. Batch
 * Manager 10.36+ already writes Ship Day's files there from the browser
 * (assists/ship-day/print-watcher.js; the folder is chosen once on Ship Day,
 * "Send to the printers", and kept in that browser). On these pages that
 * same script is loaded (enqueue()), and js/invoice-4x6.js uses it: a click
 * fetches the file and writes it into that folder, so it prints by itself.
 * Without Batch's script, the folder, or a browser that can (a phone), the
 * click downloads the file as before, and the words say so.
 *
 * @package FisHotel\Misc\Sections\Sticker_Giveaway
 */

namespace FisHotel\Misc\Sections\Sticker_Giveaway;

defined( 'ABSPATH' ) || exit;

/**
 * Class Invoice_Screens
 */
class Invoice_Screens {

	/**
	 * The order screen's box.
	 *
	 * @var string
	 */
	const BOX = 'fishotel-sticker-4x6';

	/**
	 * The query arg that says too many orders were picked for one file.
	 *
	 * @var string
	 */
	const MANY_ARG = 'fh_sticker_4x6_many';

	/**
	 * The order the order action asked for, kept for the person who asked
	 * until the next screen (never in the address: a link someone made up
	 * must not start a print).
	 *
	 * @var string
	 */
	const PENDING_KEY = 'fh_sticker_4x6_';

	/**
	 * This section's script, and Batch Manager's Print Watcher script (its
	 * own handle, so a page never loads it twice) and its place in Batch.
	 *
	 * @var string
	 */
	const SCRIPT         = 'fishotel-sticker-4x6';
	const WATCHER_HANDLE = 'fishotel-ship-day-print-watcher';
	const WATCHER_FILE   = 'assists/ship-day/print-watcher.js';

	/**
	 * The orders list screens (legacy, HPOS) for the bulk action.
	 *
	 * @var string[]
	 */
	const LIST_SCREENS = array( 'edit-shop_order', 'woocommerce_page_wc-orders' );

	/**
	 * Makes the PDF from the HTML (null = Invoice_4x6::render_pdf()); a test
	 * hands in its own.
	 *
	 * @var callable|null
	 */
	public static $maker = null;

	/**
	 * Hook everything (boot(), wp-admin only, while the section is on).
	 */
	public static function register() {
		add_action( 'admin_post_' . Invoice_4x6::ACTION, array( self::class, 'download' ) );

		// After WooCommerce's boxes and the Edit screens section's tidy (priority 50), before drawing.
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 60, 2 );

		add_filter( 'woocommerce_order_actions', array( self::class, 'order_actions' ), 20, 2 );
		add_action( 'woocommerce_order_action_' . Invoice_4x6::ACTION, array( self::class, 'order_action' ), 10, 1 );

		foreach ( self::LIST_SCREENS as $screen ) {
			add_filter( 'bulk_actions-' . $screen, array( self::class, 'bulk_actions' ), 30 );
			add_filter( 'handle_bulk_actions-' . $screen, array( self::class, 'bulk_handle' ), 10, 3 );
		}

		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/* ============================================================== */
	/*  The script (straight to the Print Watcher)                     */
	/* ============================================================== */

	/**
	 * Whether a screen has a print link: the order screens and the orders
	 * lists (legacy and HPOS), the Today page and the dashboard (its Today
	 * box).
	 *
	 * @param string $hook_suffix The admin page's hook.
	 * @param string $screen_id   Its screen.
	 * @return bool
	 */
	public static function print_screen( $hook_suffix, $screen_id ) {
		return in_array( (string) $screen_id, array( 'shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders', 'dashboard' ), true )
			|| false !== strpos( (string) $hook_suffix, 'fishotel-misc-today' );
	}

	/**
	 * The order of an order screen (legacy ?post=, HPOS ?action=edit&id=), else 0.
	 *
	 * @param string $screen_id Screen.
	 * @param array  $get       The address's query.
	 * @return int
	 */
	public static function order_on_screen( $screen_id, array $get ) {
		if ( 'shop_order' === $screen_id && isset( $get['post'] ) && is_scalar( $get['post'] ) ) {
			return max( 0, (int) $get['post'] );
		}
		if ( 'woocommerce_page_wc-orders' === $screen_id && 'edit' === ( $get['action'] ?? '' ) && isset( $get['id'] ) && is_scalar( $get['id'] ) ) {
			return max( 0, (int) $get['id'] );
		}
		return 0;
	}

	/**
	 * Batch Manager's Print Watcher script (10.36 and later), or '' when
	 * Batch is not there or older.
	 *
	 * @return string
	 */
	public static function watcher_url() {
		if ( ! defined( 'FISHOTEL_PLUGIN_FILE' ) || ! function_exists( 'plugins_url' ) || ! is_readable( dirname( (string) FISHOTEL_PLUGIN_FILE ) . '/' . self::WATCHER_FILE ) ) {
			return '';
		}
		return (string) plugins_url( self::WATCHER_FILE, (string) FISHOTEL_PLUGIN_FILE );
	}

	/**
	 * admin_enqueue_scripts: on a page with a print link, js/invoice-4x6.js
	 * (after Batch's Print Watcher script when the site has it); on an order
	 * screen, that order's print link too (for Order actions).
	 *
	 * @param string $hook_suffix The admin page's hook.
	 */
	public static function enqueue( $hook_suffix = '' ) {
		if ( ! current_user_can( Invoice_4x6::CAP ) || ! function_exists( 'wp_enqueue_script' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = is_object( $screen ) && isset( $screen->id ) ? (string) $screen->id : '';
		if ( ! self::print_screen( $hook_suffix, $screen_id ) ) {
			return;
		}

		$deps    = array();
		$watcher = self::watcher_url();
		if ( '' !== $watcher ) {
			wp_register_script( self::WATCHER_HANDLE, $watcher, array(), defined( 'FISHOTEL_VERSION' ) ? (string) FISHOTEL_VERSION : false, true );
			$deps[] = self::WATCHER_HANDLE;
		}
		wp_enqueue_script( self::SCRIPT, Sticker_Giveaway::url() . 'js/invoice-4x6.js', $deps, defined( 'FISHOTEL_MISC_VERSION' ) ? FISHOTEL_MISC_VERSION : false, true );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which order is on the screen; nothing is changed.
		$order_id = self::order_on_screen( $screen_id, wp_unslash( $_GET ) );
		if ( $order_id > 0 ) {
			wp_add_inline_script( self::SCRIPT, 'window.FisHotelSticker4x6Order = ' . wp_json_encode( array( 'url' => Invoice_4x6::download_url( array( $order_id ) ) ) ) . ';', 'before' );
		}
	}

	/* ============================================================== */
	/*  The download                                                   */
	/* ============================================================== */

	/**
	 * What a download link gets (pure but for the orders and the PDF maker):
	 * 200 with the file and its name, or a status and a plain message.
	 *
	 * @param array $query The link's query ($_GET).
	 * @return array{status: int, message?: string, file?: string, body?: string}
	 */
	public static function answer( array $query ) {
		if ( ! current_user_can( Invoice_4x6::CAP ) ) {
			return array(
				'status'  => 403,
				'message' => __( 'You are not allowed to print invoices.', 'fishotel-misc-plugin' ),
			);
		}

		$ids   = Invoice_4x6::parse_ids( $query['orders'] ?? '' );
		$nonce = isset( $query['_wpnonce'] ) && is_string( $query['_wpnonce'] ) ? $query['_wpnonce'] : '';

		if ( ! $ids || ! wp_verify_nonce( $nonce, Invoice_4x6::nonce_action( $ids ) ) ) {
			return array(
				'status'  => 403,
				'message' => __( 'This print link is out of date. Go back, reload the page and press "Print 4x6 invoice" again.', 'fishotel-misc-plugin' ),
			);
		}

		if ( count( $ids ) > Invoice_4x6::MAX_ORDERS ) {
			return array(
				'status'  => 400,
				'message' => self::too_many_text( count( $ids ) ),
			);
		}

		$docs    = array();
		$numbers = array();
		foreach ( $ids as $id ) {
			$order = function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
			if ( ! $order instanceof \WC_Order || ( method_exists( $order, 'get_type' ) && 'shop_order' !== $order->get_type() ) ) {
				continue;
			}
			$snap      = Invoice_4x6::snapshot( $order );
			$docs[]    = Invoice_4x6::document( $snap );
			$numbers[] = $snap['number'];
		}

		if ( ! $docs ) {
			return array(
				'status'  => 404,
				'message' => __( 'That order is not there any more, so there is nothing to print.', 'fishotel-misc-plugin' ),
			);
		}

		$html = Invoice_4x6::html( $docs );
		$pdf  = null !== self::$maker ? call_user_func( self::$maker, $html ) : Invoice_4x6::render_pdf( $html );

		if ( ! is_string( $pdf ) || 0 !== strpos( $pdf, '%PDF' ) ) {
			return array(
				'status'  => 500,
				'message' => __( 'The 4x6 invoice could not be made: this site has no PDF maker switched on. It uses the one the FisHotel theme brings, or the one of "PDF Invoices & Packing Slips for WooCommerce".', 'fishotel-misc-plugin' ),
			);
		}

		return array(
			'status' => 200,
			'file'   => Invoice_4x6::file_name( $numbers ),
			'body'   => $pdf,
		);
	}

	/**
	 * admin_post_fishotel_sticker_invoice: the file as a download, or the
	 * reason in plain words.
	 */
	public static function download() {
		$answer = self::answer( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- answer() checks the nonce.

		if ( 200 !== $answer['status'] ) {
			wp_die(
				esc_html( $answer['message'] ),
				esc_html__( '4x6 invoice', 'fishotel-misc-plugin' ),
				array(
					'response'  => (int) $answer['status'],
					'back_link' => true,
				)
			);
		}

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . $answer['file'] . '"' );
		header( 'Content-Length: ' . strlen( $answer['body'] ) );
		header( 'X-Content-Type-Options: nosniff' );
		echo $answer['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a PDF file.
		exit;
	}

	/**
	 * "Pick 50 orders or fewer …".
	 *
	 * @param int $picked How many were picked.
	 * @return string
	 */
	public static function too_many_text( $picked ) {
		/* translators: 1: most orders at once, 2: orders picked */
		return sprintf( __( 'Pick %1$d orders or fewer to print 4x6 invoices at once (%2$d were picked).', 'fishotel-misc-plugin' ), Invoice_4x6::MAX_ORDERS, (int) $picked );
	}

	/* ============================================================== */
	/*  The order screen's box                                         */
	/* ============================================================== */

	/**
	 * The order of a screen's box callback: the order itself (HPOS) or its post (legacy).
	 *
	 * @param mixed $post_or_order Order or post.
	 * @return \WC_Order|null
	 */
	private static function order_of( $post_or_order ) {
		if ( $post_or_order instanceof \WC_Order ) {
			return $post_or_order;
		}
		if ( is_object( $post_or_order ) && isset( $post_or_order->ID ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $post_or_order->ID );
			return $order instanceof \WC_Order ? $order : null;
		}
		return null;
	}

	/**
	 * add_meta_boxes: the "Sticker letter" box on the order screen of an
	 * order with a sticker letter (legacy and HPOS), high on the side.
	 *
	 * @param string $screen_id     Screen.
	 * @param mixed  $post_or_order Its order or post.
	 */
	public static function add_box( $screen_id, $post_or_order = null ) {
		$screens = array( 'shop_order', function_exists( 'wc_get_page_screen_id' ) ? wc_get_page_screen_id( 'shop-order' ) : 'woocommerce_page_wc-orders' );
		if ( ! in_array( $screen_id, $screens, true ) || ! current_user_can( Invoice_4x6::CAP ) ) {
			return;
		}

		$order = self::order_of( $post_or_order );
		if ( ! $order || Letter::flagged( $order ) < 1 ) {
			return;
		}

		add_meta_box( self::BOX, __( 'Sticker letter', 'fishotel-misc-plugin' ), array( self::class, 'render_box' ), $screen_id, 'side', 'high' );
	}

	/**
	 * The box: how many stickers to mail, and the button.
	 *
	 * @param mixed $post_or_order Order or post.
	 */
	public static function render_box( $post_or_order ) {
		$order = self::order_of( $post_or_order );
		if ( ! $order ) {
			return;
		}

		$count  = Letter::flagged( $order );
		$file   = Invoice_4x6::file_name( array( (string) $order->get_order_number() ) );
		$mailed = class_exists( '\FisHotel\Misc\ShipTracker_Letters' ) && \FisHotel\Misc\ShipTracker_Letters::is_mailed( (int) $order->get_id() );

		/* translators: %d: stickers */
		$says = $mailed ? _n( '%d sticker, mailed by letter.', '%d stickers, mailed by letter.', $count, 'fishotel-misc-plugin' ) : _n( '%d sticker to mail by letter.', '%d stickers to mail by letter.', $count, 'fishotel-misc-plugin' );
		echo '<p><strong>' . esc_html( sprintf( $says, $count ) ) . '</strong></p>';
		echo '<p><a class="button button-primary" href="' . esc_url( Invoice_4x6::download_url( array( (int) $order->get_id() ) ) ) . '">' . esc_html__( 'Print 4x6 invoice', 'fishotel-misc-plugin' ) . '</a></p>';
		/* translators: %s: file name */
		echo '<p class="description">' . esc_html( sprintf( __( 'Puts %s in the Print Watcher\'s folder, and it prints on the label printer. That needs the folder chosen once on Ship Day ("Send to the printers") in this browser; without it, the file goes to your Downloads folder.', 'fishotel-misc-plugin' ), $file ) ) . '</p>';
	}

	/* ============================================================== */
	/*  The order action                                               */
	/* ============================================================== */

	/**
	 * woocommerce_order_actions: "Print 4x6 invoice" for any order.
	 *
	 * @param mixed $actions Actions.
	 * @param mixed $order   The order (WooCommerce 5.8+).
	 * @return mixed
	 */
	public static function order_actions( $actions, $order = null ) {
		unset( $order );
		if ( ! is_array( $actions ) || ! current_user_can( Invoice_4x6::CAP ) ) {
			return $actions;
		}
		$actions[ Invoice_4x6::ACTION ] = __( 'Print 4x6 invoice', 'fishotel-misc-plugin' );
		return $actions;
	}

	/**
	 * woocommerce_order_action_fishotel_sticker_invoice — runs when the
	 * order is SAVED with "Print 4x6 invoice" chosen (its Apply button
	 * prints without a save: js/invoice-4x6.js). A save cannot hand a file
	 * back, so the order is kept for this person for two minutes and the
	 * screen the save lands on starts the file (notice()).
	 *
	 * @param mixed $order The order.
	 */
	public static function order_action( $order ) {
		if ( ! $order instanceof \WC_Order || ! current_user_can( Invoice_4x6::CAP ) ) {
			return;
		}
		set_transient( self::PENDING_KEY . get_current_user_id(), (int) $order->get_id(), 2 * 60 );
	}

	/**
	 * admin_notices: after the order was saved with "Print 4x6 invoice",
	 * the file starts on its own once (to the Print Watcher's folder when
	 * the browser already may write there, else a download), with the link
	 * again in case it did not; after a bulk pick of too many orders, why
	 * nothing was printed.
	 */
	public static function notice() {
		if ( ! current_user_can( Invoice_4x6::CAP ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only show a message; the download checks its own nonce.
		$many = isset( $_GET[ self::MANY_ARG ] ) && is_scalar( $_GET[ self::MANY_ARG ] ) ? (int) $_GET[ self::MANY_ARG ] : 0;
		// phpcs:enable
		$key = self::PENDING_KEY . get_current_user_id();
		$id  = (int) get_transient( $key );
		if ( $id > 0 ) {
			delete_transient( $key );
		}

		if ( $many > 0 ) {
			echo '<div class="notice notice-warning"><p>' . esc_html( self::too_many_text( $many ) ) . '</p></div>';
		}

		$order = $id > 0 && function_exists( 'wc_get_order' ) ? wc_get_order( $id ) : null;
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		$number = (string) $order->get_order_number();
		$file   = Invoice_4x6::file_name( array( $number ) );

		echo '<div class="notice notice-success"><p>';
		/* translators: 1: order number, 2: file name */
		echo esc_html( sprintf( __( 'The 4x6 invoice of order #%1$s (%2$s) is on its way.', 'fishotel-misc-plugin' ), $number, $file ) ) . ' ';
		echo esc_html__( 'Nothing came?', 'fishotel-misc-plugin' ) . ' <a id="fh-sticker-4x6-get" href="' . esc_url( Invoice_4x6::download_url( array( $id ) ) ) . '">' . esc_html__( 'Print 4x6 invoice', 'fishotel-misc-plugin' ) . '</a></p></div>';
		// Once the screen has loaded (a download started while it loads would stop it loading): to the
		// Print Watcher's folder when this browser already may write there (js/invoice-4x6.js), else in a
		// hidden frame so the screen itself stays as it is. Shown once: a reload does not print again.
		echo '<script>window.addEventListener("load",function(){var a=document.getElementById("fh-sticker-4x6-get");if(!a){return;}'
			. 'var f=function(){var i=document.createElement("iframe");i.style.display="none";i.src=a.href;document.body.appendChild(i);};'
			. 'if(window.FisHotelSticker4x6&&window.FisHotelSticker4x6.auto){window.FisHotelSticker4x6.auto(a,f);}else{f();}});</script>';
	}

	/* ============================================================== */
	/*  The orders list's bulk action                                  */
	/* ============================================================== */

	/**
	 * bulk_actions-<orders list>: "Print 4x6 invoice".
	 *
	 * @param mixed $actions Bulk actions.
	 * @return mixed
	 */
	public static function bulk_actions( $actions ) {
		if ( ! is_array( $actions ) || ! current_user_can( Invoice_4x6::CAP ) ) {
			return $actions;
		}
		$actions[ Invoice_4x6::ACTION ] = __( 'Print 4x6 invoice', 'fishotel-misc-plugin' );
		return $actions;
	}

	/**
	 * handle_bulk_actions-<orders list>: the orders picked go to ONE
	 * download (the browser stays on the list while the file comes);
	 * more than MAX_ORDERS go back to the list with a message.
	 *
	 * The download is sent from here (redirect, then exit): WordPress's
	 * legacy list strips `action` from whatever address the filter gives
	 * back before it redirects, and admin-post.php needs it.
	 *
	 * @param mixed  $redirect Where the list goes next.
	 * @param string $action   The bulk action.
	 * @param mixed  $ids      The orders picked.
	 * @return mixed
	 */
	public static function bulk_handle( $redirect, $action = '', $ids = array() ) {
		$to = self::bulk_target( $redirect, $action, $ids );
		if ( is_string( $to ) && 0 === strpos( $to, admin_url( 'admin-post.php' ) ) && $to !== $redirect ) {
			wp_safe_redirect( $to );
			exit;
		}
		return $to;
	}

	/**
	 * Where the bulk action goes (pure but for the capability): the
	 * download of the orders picked, the list with a message when there are
	 * too many, or the list as it was for any other action.
	 *
	 * @param mixed  $redirect Where the list goes next.
	 * @param string $action   The bulk action.
	 * @param mixed  $ids      The orders picked.
	 * @return mixed
	 */
	public static function bulk_target( $redirect, $action = '', $ids = array() ) {
		if ( Invoice_4x6::ACTION !== $action || ! current_user_can( Invoice_4x6::CAP ) || ! is_string( $redirect ) ) {
			return $redirect;
		}

		$ids = Invoice_4x6::parse_ids( (array) $ids );
		if ( ! $ids ) {
			return $redirect;
		}
		if ( count( $ids ) > Invoice_4x6::MAX_ORDERS ) {
			return add_query_arg( array( self::MANY_ARG => count( $ids ) ), $redirect );
		}

		return Invoice_4x6::download_url( $ids );
	}
}
