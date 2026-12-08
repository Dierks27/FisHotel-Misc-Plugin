<?php
/**
 * Relist on the site — where the question "put this invoice's fish back
 * for sale?" is asked and answered (the decisions are Relist's):
 *
 *   - the dialog (js/invoices-relist.js) at the moment of cancelling: the
 *     Withdraw and Trash buttons of the Invoices section, the "Move to
 *     Trash" link on the product screen and the row "Trash" link in
 *     Products. Its answer travels with the cancel itself (the AJAX post,
 *     or three arguments added to WordPress's Trash link), and is applied
 *     by the WordPress hook of that very cancel — only with the invoice's
 *     nonce, for someone who may manage the shop;
 *   - every other cancel (bulk Trash, Delete permanently of a live
 *     invoice, no JavaScript, another plugin, WP-CLI): the trash / delete
 *     hooks only leave the question waiting, until it is answered. The
 *     question WITH ITS BUTTONS ("Invoice … was cancelled. Put its N fish
 *     back for sale? [Yes, list them] [No]") is shown on the Invoices
 *     pages and on Today only (full_page()); every other admin page shows
 *     at most ONE quiet line that links there, with no button — so no tap
 *     on a phone, on the way to something else, changes the shop's stock.
 *     An invoice that was already in the Trash when this question came to
 *     be never asks (Relist::cancelled()): WordPress empties its Trash by
 *     itself;
 *   - after "Yes, list them" an "Undo" (the green line on the next page,
 *     and the invoice's own page) takes off exactly what the click added
 *     — refused in plain words when a fish was sold meanwhile;
 *   - a restore from the Trash of an invoice whose fish were put back: the
 *     same notice asks "Take these N fish off sale again for this
 *     invoice?";
 *   - a "Stock changes from invoices" box on each fish product that was
 *     changed this way.
 *
 * Nothing here changes stock by itself: every change is an explicit click.
 *
 * @package FisHotel\Misc\Sections\Invoices
 */

namespace FisHotel\Misc\Sections\Invoices;

defined( 'ABSPATH' ) || exit;

/**
 * Class Relist_Site
 */
class Relist_Site {

	/**
	 * The user transient holding what the last answer did, shown once on
	 * the next admin page (a Trash link redirects).
	 *
	 * @var string
	 */
	const DONE_TRANSIENT = 'fishotel_invoices_relist_done_';

	/**
	 * The admin-post action of the notice's buttons.
	 *
	 * @var string
	 */
	const ACTION = 'fishotel_invoices_relist';

	/**
	 * The Today line's key (Today_Line's filter).
	 *
	 * @var string
	 */
	const TODAY_KEY = 'invoices-relist';

	/**
	 * How many waiting invoices the notice shows one by one.
	 *
	 * @var int
	 */
	const NOTICE_MAX = 3;

	/**
	 * The Today page (the Today section's Today::MENU_SLUG — named here
	 * as text, because that section may be switched off or not loaded).
	 *
	 * @var string
	 */
	const TODAY_PAGE = 'fishotel-misc-today';

	/**
	 * Store, shop and tanks to use instead of the real ones (tests).
	 *
	 * @var array|null
	 */
	private static $services = null;

	/**
	 * The invoices this request already handled: id → answer.
	 *
	 * @var array<int, array>
	 */
	private static $handled = array();

	/**
	 * Register the hooks (boot(), every request: a cancel can come from
	 * WP-CLI or another plugin too).
	 */
	public static function register() {
		add_action( 'trashed_post', array( self::class, 'on_trashed' ), 20, 1 );
		add_action( 'before_delete_post', array( self::class, 'on_before_delete' ), 20, 1 );
		add_action( 'untrashed_post', array( self::class, 'on_untrashed' ), 20, 1 );
		if ( function_exists( 'is_admin' ) && is_admin() ) {
			add_action( 'admin_notices', array( self::class, 'notices' ), 5 );
			add_action( 'admin_post_' . self::ACTION, array( self::class, 'handle_post' ) );
			add_filter( Today_Line::FILTER, array( self::class, 'today_filter' ), 21, 1 );
			add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 30, 2 );
			add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
			add_action( 'add_meta_boxes_product', array( self::class, 'meta_box' ), 30, 1 );
		}
	}

	/**
	 * Use these instead of the real store, shop and tanks (null: the real ones).
	 *
	 * @param object|null $store Store.
	 * @param object|null $shop  Shop.
	 * @param object|null $tanks Tanks.
	 */
	public static function use_services( $store = null, $shop = null, $tanks = null ) {
		self::$services = $store && $shop && $tanks ? array( $store, $shop, $tanks ) : null;
		self::$handled  = array();
	}

	/**
	 * Forget what this request handled (the tests start over).
	 */
	public static function forget() {
		self::$handled = array();
	}

	/**
	 * The store, the shop and the tanks.
	 *
	 * @return array{0: object, 1: object, 2: object}
	 */
	private static function services() {
		if ( self::$services ) {
			return self::$services;
		}
		return array( new Store(), new Shop(), new Tanks() );
	}

	/**
	 * Whether the current user may answer (manage the shop).
	 *
	 * @return bool
	 */
	private static function may() {
		return function_exists( 'current_user_can' ) && current_user_can( Invoices::CAPABILITY );
	}

	/**
	 * The invoice (built here) a product is, or null.
	 *
	 * @param int $post_id Post id.
	 * @return array|null
	 */
	private static function invoice_of_product( $post_id ) {
		$post_id = (int) $post_id;
		if ( $post_id <= 0 || 'product' !== get_post_type( $post_id ) ) {
			return null;
		}
		$marker = (int) get_post_meta( $post_id, Invoices::PRODUCT_MARKER_META, true );
		if ( $marker <= 0 ) {
			return null;
		}
		try {
			list( $store ) = self::services();
			if ( ! self::$services && ! Store::ready() ) {
				return null;
			}
			$invoice = $store->invoice( $marker );
		} catch ( \Throwable $e ) {
			return null;
		}
		return $invoice && (int) $invoice['product_id'] === $post_id ? $invoice : null;
	}

	/* ============================================================== */
	/*  The cancel hooks                                               */
	/* ============================================================== */

	/**
	 * A product went to the Trash (any way): if it is an invoice built
	 * here, apply the dialog's answer, or leave the question waiting.
	 *
	 * @param int $post_id Post id.
	 */
	public static function on_trashed( $post_id ) {
		$invoice = self::invoice_of_product( $post_id );
		if ( $invoice ) {
			self::cancelled( (int) $invoice['id'], 'trash' );
		}
	}

	/**
	 * A product is about to be deleted for good.
	 *
	 * @param int $post_id Post id.
	 */
	public static function on_before_delete( $post_id ) {
		$invoice = self::invoice_of_product( $post_id );
		if ( $invoice ) {
			self::cancelled( (int) $invoice['id'], 'delete' );
		}
	}

	/**
	 * A product came back from the Trash.
	 *
	 * @param int $post_id Post id.
	 */
	public static function on_untrashed( $post_id ) {
		$invoice = self::invoice_of_product( $post_id );
		if ( ! $invoice ) {
			return;
		}
		try {
			list( $store, $shop, $tanks ) = self::services();
			// The stored state catches up at once (it said "trashed" until a screen opened it): Systems holds the
			// fish of a restored invoice again, and the restore notice tells the truth.
			$check = new Precheck( $store, $shop, $tanks, Settings::get() );
			Sync::reconcile( $store, $shop, $invoice, $check->facts( $invoice )['effective'] );
			Relist::restored( $store, (int) $invoice['id'] );
		} catch ( \Throwable $e ) {
			Invoices::log( 'error', 'Relist: the restore of an invoice could not be noted: ' . $e->getMessage(), array( 'invoice_id' => (int) $invoice['id'] ) );
		}
	}

	/**
	 * One invoice was cancelled in this request: the dialog's answer, when
	 * it came with the request (with the invoice's nonce, from someone who
	 * may manage the shop), is applied; otherwise the question waits. Once
	 * per invoice and request (the Trash in the Invoices section runs the
	 * WordPress hook AND asks again afterwards).
	 *
	 * @param int        $invoice_id Invoice id.
	 * @param string     $how        trash | delete | withdraw.
	 * @param array|null $services   The store, shop and tanks the caller works with (null: the real ones).
	 * @return array{ok: bool, message: string, asked: bool}
	 */
	public static function cancelled( $invoice_id, $how, $services = null ) {
		$invoice_id = (int) $invoice_id;
		if ( isset( self::$handled[ $invoice_id ] ) ) {
			return self::$handled[ $invoice_id ];
		}
		$out = array(
			'ok'      => true,
			'message' => '',
			'asked'   => false,
		);
		try {
			list( $store, $shop, $tanks ) = is_array( $services ) && 3 === count( $services ) ? array_values( $services ) : self::services();
			$out['asked']                 = Relist::cancelled( $store, $invoice_id, $how, $shop );
			$answer                       = $out['asked'] ? self::request_answer( $invoice_id ) : null;
			if ( null !== $answer ) {
				// This request IS the cancel (a delete is asked before its product goes): applied now.
				$done           = 'put' === $answer['choice']
					? Relist::put_back( $store, $shop, $tanks, $invoice_id, $answer['lines'], get_current_user_id(), true )
					: Relist::leave( $store, $invoice_id, get_current_user_id(), $shop, true );
				$out['ok']      = ! empty( $done['ok'] );
				$out['message'] = (string) $done['message'];
				$out['asked']   = isset( Relist::pending()[ $invoice_id ] );
				self::remember_done( $out['message'], ! empty( $done['undo'] ) ? $invoice_id : 0, $out['ok'] );
			}
		} catch ( \Throwable $e ) {
			Invoices::log( 'error', 'Relist: a cancelled invoice could not be noted: ' . $e->getMessage(), array( 'invoice_id' => $invoice_id ) );
		}
		self::$handled[ $invoice_id ] = $out;
		return $out;
	}

	/**
	 * The dialog's answer carried by this request — fh_relist (put |
	 * leave), fh_relist_lines (the ticked line ids), fh_relist_nonce —
	 * or null when there is none, the nonce is not this invoice's, or the
	 * user may not manage the shop.
	 *
	 * @param int $invoice_id Invoice id.
	 * @return array{choice: string, lines: int[]}|null
	 */
	private static function request_answer( $invoice_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the invoice's own nonce is verified right here.
		$choice = isset( $_REQUEST['fh_relist'] ) && is_string( $_REQUEST['fh_relist'] ) ? sanitize_key( wp_unslash( $_REQUEST['fh_relist'] ) ) : '';
		$nonce  = isset( $_REQUEST['fh_relist_nonce'] ) && is_string( $_REQUEST['fh_relist_nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['fh_relist_nonce'] ) ) : '';
		$lines  = isset( $_REQUEST['fh_relist_lines'] ) && is_string( $_REQUEST['fh_relist_lines'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['fh_relist_lines'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $choice, array( 'put', 'leave' ), true ) || ! self::may() || ! wp_verify_nonce( $nonce, Relist::nonce_action( $invoice_id ) ) ) {
			return null;
		}
		return array(
			'choice' => $choice,
			'lines'  => self::ids( $lines ),
		);
	}

	/**
	 * Line ids out of "12,13".
	 *
	 * @param mixed $text Text.
	 * @return int[]
	 */
	public static function ids( $text ) {
		$out = array();
		foreach ( explode( ',', is_scalar( $text ) ? (string) $text : '' ) as $part ) {
			$id = (int) trim( $part );
			if ( $id > 0 ) {
				$out[] = $id;
			}
		}
		return array_values( array_unique( array_slice( $out, 0, 500 ) ) );
	}

	/**
	 * Keep what was done for the next admin page (a Trash link redirects),
	 * with the invoice whose listing can be undone there (0 = none).
	 *
	 * @param string $message What was done.
	 * @param int    $undo    The invoice an "Undo" can be offered for.
	 * @param bool   $ok      Whether it was done (false = refused: shown in red, never as a green "done").
	 */
	private static function remember_done( $message, $undo = 0, $ok = true ) {
		$user = (int) get_current_user_id();
		if ( $user <= 0 || '' === (string) $message ) {
			return;
		}
		$was    = get_transient( self::DONE_TRANSIENT . $user );
		$list   = is_array( $was ) ? $was : array();
		$list[] = array(
			'text' => (string) $message,
			'undo' => (int) $undo,
			'ok'   => (bool) $ok,
		);
		set_transient( self::DONE_TRANSIENT . $user, array_slice( $list, -5 ), 600 );
	}

	/**
	 * Keep an answer's result for the next admin page: its words and, when
	 * it put fish back for sale, the "Undo".
	 *
	 * @param array $result Relist::put_back() / leave() / take_off() / keep() / undo().
	 */
	public static function handle_done( array $result ) {
		self::remember_done( (string) ( $result['message'] ?? '' ), (int) ( $result['undo'] ?? 0 ), ! empty( $result['ok'] ) );
	}

	/**
	 * Whether this admin page shows the question with its buttons: the
	 * Invoices pages and Today. Every other admin page gets one quiet line
	 * without a button (a phone's first tap on a page must never change
	 * the shop's stock).
	 *
	 * @return bool
	 */
	public static function full_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which admin page this is.
		$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return in_array( $page, array( Invoices::MENU_SLUG, self::TODAY_PAGE ), true );
	}

	/**
	 * The "Undo" form of an invoice whose fish were put back for sale —
	 * one button, with the invoice's own nonce ('' when nothing can be
	 * undone). Printed on the Invoices pages and Today only.
	 *
	 * @param int $invoice_id Invoice id.
	 * @return string Escaped HTML.
	 */
	public static function undo_form( $invoice_id ) {
		$entry = Relist::entry( (int) $invoice_id );
		$fish  = Relist::net( $entry );
		if ( ! Relist::can_undo( $entry ) || $fish <= 0 ) {
			return '';
		}
		return self::form(
			(int) $invoice_id,
			array(
				array(
					'do'    => 'undo',
					/* translators: %d: fish */
					'label' => sprintf( _n( 'Undo: take this %d fish off sale again', 'Undo: take these %d fish off sale again', $fish, 'fishotel-misc-plugin' ), $fish ),
				),
			)
		);
	}

	/* ============================================================== */
	/*  The notice                                                     */
	/* ============================================================== */

	/**
	 * What the last answer did (once), and — while an invoice waits for an
	 * answer — the question: with its buttons on the Invoices pages and on
	 * Today, as ONE quiet line without a button on every other admin page.
	 */
	public static function notices() {
		if ( ! self::may() ) {
			return;
		}
		$full = self::full_page();
		$user = (int) get_current_user_id();
		$done = get_transient( self::DONE_TRANSIENT . $user );
		if ( is_array( $done ) && $done ) {
			delete_transient( self::DONE_TRANSIENT . $user );
			foreach ( $done as $item ) {
				$text = is_array( $item ) ? (string) ( $item['text'] ?? '' ) : (string) $item;
				$undo = is_array( $item ) ? (int) ( $item['undo'] ?? 0 ) : 0;
				$ok   = ! is_array( $item ) || ! array_key_exists( 'ok', $item ) || ! empty( $item['ok'] );
				$more = '';
				if ( $undo > 0 ) {
					try {
						if ( $full ) {
							$more = self::undo_form( $undo ); // An explicit click, only here.
						} elseif ( Relist::can_undo( Relist::entry( $undo ) ) ) {
							$more = ' <a href="' . esc_url(
								Admin::page_url(
									'invoice',
									array( 'id' => $undo )
								)
							) . '">' . esc_html__( 'To undo this, open the invoice', 'fishotel-misc-plugin' ) . '</a>';
						}
					} catch ( \Throwable $e ) {
						$more = '';
					}
				}
				$form = 0 === strpos( $more, '<form' );
				// Room for the dismiss button on every admin page (this file's styles are not loaded on all of them).
				// A refusal ("Not undone…", "This invoice was restored…") is red: it must never look like something done.
				echo '<div class="notice ' . ( $ok ? 'notice-success' : 'notice-error' ) . ' is-dismissible fh-relist-done" style="position:relative;padding-right:38px"><p>' . esc_html( $text ) . ( $form ? '' : $more ) . '</p>' . ( $form ? $more : '' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $more is built from escaped parts.
			}
		}

		$pending = Relist::pending();
		if ( ! $pending ) {
			return;
		}
		list( $store, $shop, $tanks ) = self::services();
		try {
			$pending = Relist::prune( $store, $shop ); // Never a notice nobody can answer (paid since, gone, live again).
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		if ( ! $pending ) {
			return;
		}
		if ( ! $full ) {
			echo self::quiet_line( $pending ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts.
			return;
		}
		$shown = 0;
		foreach ( $pending as $invoice_id => $state ) {
			if ( $shown >= self::NOTICE_MAX ) {
				break;
			}
			try {
				$html = 'restore' === $state ? self::restore_notice( $store, $invoice_id ) : self::ask_notice( $store, $shop, $tanks, $invoice_id );
			} catch ( \Throwable $e ) {
				$html = '';
			}
			if ( '' !== $html ) {
				echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
				++$shown;
			}
		}
		$more = count( $pending ) - $shown;
		if ( $more > 0 ) {
			echo '<div class="notice notice-warning fh-relist-notice"><p>' . esc_html(
				sprintf(
					/* translators: %d: invoices */
					_n( '%d more cancelled invoice waits for the same answer.', '%d more cancelled invoices wait for the same answer.', $more, 'fishotel-misc-plugin' ),
					$more
				)
			) . ' <a href="' . esc_url( Admin::page_url( 'list' ) ) . '">' . esc_html__( 'Open the invoices', 'fishotel-misc-plugin' ) . '</a></p></div>';
		}
	}

	/**
	 * The one quiet line of every admin page that is not an Invoices page
	 * or Today: how many invoices wait, and a link to the Invoices page —
	 * no form, no button, nothing that changes the shop's stock.
	 *
	 * @param array<int, string> $pending Relist::pending().
	 * @return string Escaped HTML.
	 */
	private static function quiet_line( array $pending ) {
		$ask     = count( array_keys( $pending, 'ask', true ) );
		$restore = count( array_keys( $pending, 'restore', true ) );
		$text    = array();
		if ( $ask > 0 ) {
			/* translators: %d: invoices */
			$text[] = sprintf( _n( '%d cancelled invoice is waiting for your answer: do its fish go back on sale?', '%d cancelled invoices are waiting for your answer: do their fish go back on sale?', $ask, 'fishotel-misc-plugin' ), $ask );
		}
		if ( $restore > 0 ) {
			/* translators: %d: invoices */
			$text[] = sprintf( _n( '%d invoice back from the Trash is waiting for your answer: do its fish come off sale again?', '%d invoices back from the Trash are waiting for your answer: do their fish come off sale again?', $restore, 'fishotel-misc-plugin' ), $restore );
		}
		if ( ! $text ) {
			return '';
		}
		return '<div class="notice notice-info fh-relist-quiet"><p>' . esc_html( implode( ' ', $text ) ) . ' ' . esc_html__( 'The shop\'s stock stays as it is until you answer.', 'fishotel-misc-plugin' )
			. ' <a href="' . esc_url( Admin::page_url( 'list' ) ) . '">' . esc_html__( 'Answer on the Invoices page', 'fishotel-misc-plugin' ) . '</a></p></div>';
	}

	/**
	 * The form of one notice's buttons.
	 *
	 * @param int     $invoice_id Invoice id.
	 * @param array[] $buttons    do, label, primary.
	 * @param string  $link       An extra link ('' = none).
	 * @param string  $link_text  Its words.
	 * @return string
	 */
	private static function form( $invoice_id, array $buttons, $link = '', $link_text = '' ) {
		$html  = '<form method="post" class="fh-relist-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		$html .= '<input type="hidden" name="invoice" value="' . esc_attr( (string) (int) $invoice_id ) . '">';
		$html .= '<input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( Relist::nonce_action( $invoice_id ) ) ) . '">';
		foreach ( $buttons as $button ) {
			$html .= '<button type="submit" name="do" value="' . esc_attr( $button['do'] ) . '" class="button' . ( ! empty( $button['primary'] ) ? ' button-primary' : '' ) . '">' . esc_html( $button['label'] ) . '</button> ';
		}
		if ( '' !== $link ) {
			// Kept whole beside its buttons on a phone (this file's styles are not loaded on every admin page).
			$html .= '<a class="fh-relist-choose" style="display:inline-block;white-space:nowrap" href="' . esc_url( $link ) . '">' . esc_html( $link_text ) . '</a>';
		}
		return $html . '</form>';
	}

	/**
	 * "Invoice … was cancelled. Put its N fish back for sale?"
	 *
	 * @param object $store      Store.
	 * @param object $shop       Shop.
	 * @param object $tanks      Tanks.
	 * @param int    $invoice_id Invoice id.
	 * @return string
	 */
	private static function ask_notice( $store, $shop, $tanks, $invoice_id ) {
		$ask = Relist::ask( $store, $shop, $tanks, $invoice_id );
		if ( empty( $ask['ask'] ) ) {
			return '';
		}
		$title  = '' !== $ask['title'] ? $ask['title'] : '#' . (int) $invoice_id;
		$choose = Admin::page_url(
			'invoice',
			array(
				'id'     => (int) $invoice_id,
				'relist' => '1',
			)
		);
		$fish   = (int) $ask['default_fish'];
		$names  = array();
		foreach ( $ask['rows'] as $row ) {
			if ( $row['ticked'] ) {
				$names[] = Relist::row_name( $row ) . ( $row['back'] > 1 ? ' ×' . (int) $row['back'] : '' );
			}
		}

		$html = '<div class="notice notice-warning fh-relist-notice"><p><strong>';
		if ( $fish > 0 ) {
			/* translators: 1: invoice title, 2: fish */
			$html .= esc_html( sprintf( _n( 'Invoice "%1$s" was cancelled. Put its fish back for sale?', 'Invoice "%1$s" was cancelled. Put its %2$d fish back for sale?', $fish, 'fishotel-misc-plugin' ), $title, $fish ) );
			$html .= '</strong> ' . esc_html( implode( ', ', $names ) ) . '.';
			if ( count( $names ) < count( $ask['rows'] ) ) {
				$html .= ' ' . esc_html__( 'Its other fish are left alone (see why line by line).', 'fishotel-misc-plugin' );
			}
			$html .= '</p>' . self::form(
				$invoice_id,
				array(
					array(
						'do'      => 'put',
						'label'   => __( 'Yes, list them', 'fishotel-misc-plugin' ),
						'primary' => true,
					),
					array(
						'do'    => 'leave',
						'label' => __( 'No', 'fishotel-misc-plugin' ),
					),
				),
				$choose,
				__( 'Choose line by line', 'fishotel-misc-plugin' )
			);
		} else {
			/* translators: %s: invoice title */
			$html .= esc_html( sprintf( __( 'Invoice "%s" was cancelled. None of its fish can go back on sale by themselves.', 'fishotel-misc-plugin' ), $title ) );
			// "tick any that should" only when a tick can be set at all (every one may be greyed out: the line says why).
			$html .= '</strong> ' . ( ! empty( $ask['can_tick'] )
				? esc_html__( 'Open it to see why line by line and tick any that should, or leave the shop\'s stock as it is.', 'fishotel-misc-plugin' )
				: esc_html__( 'Open it to see why line by line, or leave the shop\'s stock as it is.', 'fishotel-misc-plugin' ) );
			foreach ( (array) $ask['notes'] as $note ) {
				$html .= ' ' . esc_html( (string) $note ); // Why nothing is ticked ("Reserve sold fish…" off, a draft).
			}
			$html .= '</p>' . self::form(
				$invoice_id,
				array(
					array(
						'do'    => 'leave',
						'label' => __( 'Leave the shop stock as it is', 'fishotel-misc-plugin' ),
					),
				),
				$choose,
				__( 'Choose line by line', 'fishotel-misc-plugin' )
			);
		}
		return $html . '</div>';
	}

	/**
	 * "Invoice … is back from the Trash. Take these N fish off sale again?"
	 *
	 * @param object $store      Store.
	 * @param int    $invoice_id Invoice id.
	 * @return string
	 */
	private static function restore_notice( $store, $invoice_id ) {
		$entry = Relist::entry( $invoice_id );
		$fish  = Relist::net( $entry );
		if ( $fish <= 0 ) {
			return '';
		}
		$title = '' !== $entry['title'] ? $entry['title'] : '#' . (int) $invoice_id;
		$html  = '<div class="notice notice-warning fh-relist-notice"><p><strong>';
		/* translators: 1: invoice title, 2: fish */
		$html .= esc_html( sprintf( _n( 'Invoice "%1$s" is back from the Trash. Take its fish off sale again for this invoice?', 'Invoice "%1$s" is back from the Trash. Take these %2$d fish off sale again for this invoice?', $fish, 'fishotel-misc-plugin' ), $title, $fish ) );
		$invoice = $store->invoice( (int) $invoice_id );
		$status  = $invoice && ! empty( $invoice['product_id'] ) ? (string) get_post_status( (int) $invoice['product_id'] ) : '';
		$html   .= '</strong> ' . esc_html__( 'They were put back for sale when it was cancelled.', 'fishotel-misc-plugin' ) . ' ';
		$html   .= 'publish' === $status
			? esc_html__( 'The invoice is published again: its link works and Systems holds its fish for it again.', 'fishotel-misc-plugin' )
			: esc_html__( 'The invoice came back unpublished: publish it again (Products) before you send its link.', 'fishotel-misc-plugin' );
		$html   .= '</p>';
		$html .= self::form(
			$invoice_id,
			array(
				array(
					'do'      => 'take',
					'label'   => __( 'Yes, take them off sale', 'fishotel-misc-plugin' ),
					'primary' => true,
				),
				array(
					'do'    => 'keep',
					'label' => __( 'No, leave the stock', 'fishotel-misc-plugin' ),
				),
			)
		);
		return $html . '</div>';
	}

	/**
	 * Answer one waiting invoice (the notice's buttons): put (the lines
	 * ticked by default), leave, take, keep, undo (take off again what a
	 * "Yes" put back) — with the invoice's nonce, for someone who may
	 * manage the shop.
	 *
	 * @param array $request invoice, do, _wpnonce.
	 * @param int   $user_id Who.
	 * @return array{ok: bool, message: string}
	 */
	public static function answer( array $request, $user_id ) {
		$invoice_id = isset( $request['invoice'] ) ? absint( $request['invoice'] ) : 0;
		$do         = isset( $request['do'] ) && is_string( $request['do'] ) ? sanitize_key( $request['do'] ) : '';
		$nonce      = isset( $request['_wpnonce'] ) && is_string( $request['_wpnonce'] ) ? (string) $request['_wpnonce'] : '';
		if ( ! self::may() ) {
			return array(
				'ok'      => false,
				'message' => __( 'Only someone who may manage the shop can answer this. Nothing was changed.', 'fishotel-misc-plugin' ),
			);
		}
		if ( $invoice_id <= 0 || ! wp_verify_nonce( $nonce, Relist::nonce_action( $invoice_id ) ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'This page was open too long, or the link is not valid. Nothing was changed: reload the page and answer again.', 'fishotel-misc-plugin' ),
			);
		}
		list( $store, $shop, $tanks ) = self::services();
		switch ( $do ) {
			case 'put':
				$ask = Relist::ask( $store, $shop, $tanks, $invoice_id );
				$ids = Relist::default_ids( $ask );
				if ( ! empty( $ask['ask'] ) && ! $ids ) {
					// "Yes, list them" from a page left open: nothing can go back by itself any more (the shop already
					// counts the fish, or somebody holds them now). A refusal, in red, with why — never "Nothing was
					// ticked" for a tick nobody saw. Nothing is answered: the question still waits.
					return array(
						'ok'      => false,
						'message' => self::nothing_words( $ask ),
						'added'   => 0,
					);
				}
				return Relist::put_back( $store, $shop, $tanks, $invoice_id, $ids, $user_id );
			case 'leave':
				return Relist::leave( $store, $invoice_id, $user_id, $shop );
			case 'take':
				return Relist::take_off( $store, $shop, $invoice_id, $user_id );
			case 'keep':
				return Relist::keep( $store, $invoice_id, $user_id, $shop );
			case 'undo':
				return Relist::undo( $store, $shop, $invoice_id, $user_id );
		}
		return array(
			'ok'      => false,
			'message' => __( 'Nothing was changed.', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * What "Yes, list them" answers when not one fish of the invoice can go
	 * back by itself: why, line by line, and what to do.
	 *
	 * @param array $ask Relist::ask().
	 * @return string
	 */
	public static function nothing_words( array $ask ) {
		$why = array();
		foreach ( (array) ( $ask['rows'] ?? array() ) as $row ) {
			if ( empty( $row['done'] ) && '' !== (string) ( $row['why'] ?? '' ) ) {
				$why[] = Relist::row_name( $row ) . ' — ' . $row['why'];
			}
		}
		return trim(
			__( 'Nothing was put back for sale: something changed since this page opened, and none of this invoice\'s fish can go back by themselves any more.', 'fishotel-misc-plugin' )
			. ' ' . implode( ' ', array_slice( $why, 0, 6 ) )
			. ' ' . __( 'The shop\'s stock was not changed. The question still waits: open the invoice to choose line by line, or leave the stock as it is.', 'fishotel-misc-plugin' )
		);
	}

	/**
	 * admin-post: the notice's buttons, then back to the page they were on.
	 */
	public static function handle_post() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- answer() checks the capability and the invoice's nonce first.
		$request = is_array( $_POST ) ? wp_unslash( $_POST ) : array();
		$result  = self::answer( (array) $request, get_current_user_id() );
		self::handle_done( $result );
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/* ============================================================== */
	/*  Today                                                          */
	/* ============================================================== */

	/**
	 * The Today line while invoices wait for an answer: "Invoices: 1
	 * cancelled — say whether its fish go back on sale".
	 *
	 * @param mixed $lines The lines so far.
	 * @return array[]
	 */
	public static function today_filter( $lines = array() ) {
		$out = array();
		foreach ( is_array( $lines ) ? $lines : array() as $line ) {
			if ( ! ( is_array( $line ) && self::TODAY_KEY === (string) ( $line['key'] ?? '' ) ) ) {
				$out[] = $line;
			}
		}
		if ( ! self::may() ) {
			return $out;
		}
		$pending = Relist::pending();
		if ( $pending ) {
			try {
				list( $store, $shop ) = self::services();
				$pending              = Relist::prune( $store, $shop ); // Count only what can still be answered.
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		$ask     = count( array_keys( $pending, 'ask', true ) );
		$restore = count( array_keys( $pending, 'restore', true ) );
		$text    = array();
		if ( $ask > 0 ) {
			$text[] = 1 === $ask
				? __( 'Invoices: 1 cancelled — say whether its fish go back on sale', 'fishotel-misc-plugin' )
				/* translators: %d: invoices */
				: sprintf( __( 'Invoices: %d cancelled — say whether their fish go back on sale', 'fishotel-misc-plugin' ), $ask );
		}
		if ( $restore > 0 ) {
			$text[] = 1 === $restore
				? __( 'Invoices: 1 back from the Trash — say whether its fish come off sale again', 'fishotel-misc-plugin' )
				/* translators: %d: invoices */
				: sprintf( __( 'Invoices: %d back from the Trash — say whether their fish come off sale again', 'fishotel-misc-plugin' ), $restore );
		}
		if ( ! $text ) {
			return $out;
		}
		$first = (int) array_key_first( $pending );
		$out[] = array(
			'key'    => self::TODAY_KEY,
			'group'  => Today_Line::GROUP,
			'text'   => implode( '; ', $text ),
			'detail' => __( 'answer at the top of this page, or on the Invoices page — the shop\'s stock stays as it is until you do', 'fishotel-misc-plugin' ),
			'url'    => Admin::page_url(
				'invoice',
				array(
					'id'     => $first,
					'relist' => '1',
				)
			),
			'count'  => $ask + $restore,
			'tone'   => 'todo',
		);
		return $out;
	}

	/* ============================================================== */
	/*  The products list, the product screen                          */
	/* ============================================================== */

	/**
	 * The row "Trash" link of an invoice product built here carries the
	 * product id, so the dialog opens on it (js/invoices-relist.js).
	 *
	 * @param mixed $actions Row actions.
	 * @param mixed $post    The post.
	 * @return mixed
	 */
	public static function row_actions( $actions, $post = null ) {
		if ( ! is_array( $actions ) || ! isset( $actions['trash'] ) || ! is_object( $post ) || 'product' !== ( $post->post_type ?? '' ) ) {
			return $actions;
		}
		if ( (int) get_post_meta( (int) $post->ID, Invoices::PRODUCT_MARKER_META, true ) <= 0 ) {
			return $actions;
		}
		$actions['trash'] = preg_replace( '/<a /', '<a data-fh-relist-product="' . (int) $post->ID . '" ', (string) $actions['trash'], 1 );
		return $actions;
	}

	/**
	 * The dialog's script and styles where an invoice can be cancelled:
	 * the Invoices section, the products list, a product's screen.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public static function enqueue( $hook_suffix ) {
		if ( ! self::may() ) {
			return;
		}
		$hook       = (string) $hook_suffix;
		$screen     = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$is_product = $screen && 'product' === ( $screen->post_type ?? '' ) && in_array( $hook, array( 'edit.php', 'post.php' ), true );
		$is_section = false !== strpos( $hook, Invoices::MENU_SLUG );
		if ( ! $is_product && ! $is_section ) {
			return;
		}
		$product = 0;
		if ( 'post.php' === $hook ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: which product screen this is.
			$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
			$product = $post_id > 0 && (int) get_post_meta( $post_id, Invoices::PRODUCT_MARKER_META, true ) > 0 ? $post_id : 0;
		}
		wp_enqueue_style( 'fishotel-invoices-relist', Invoices::url() . 'css/invoices-relist.css', array(), FISHOTEL_MISC_VERSION );
		wp_enqueue_script( 'fishotel-invoices-relist', Invoices::url() . 'js/invoices-relist.js', array( 'jquery' ), FISHOTEL_MISC_VERSION, true );
		wp_localize_script(
			'fishotel-invoices-relist',
			'fhRelist',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Admin::NONCE ),
				'product' => $product,
				'i18n'    => self::strings(),
			)
		);
	}

	/**
	 * The dialog's words.
	 *
	 * @return array<string, string>
	 */
	public static function strings() {
		return array(
			'headTrash'    => __( 'Move this invoice to the Trash?', 'fishotel-misc-plugin' ),
			'headWithdraw' => __( 'Withdraw this draft?', 'fishotel-misc-plugin' ),
			'headAfter'    => __( 'Put this invoice\'s fish back for sale?', 'fishotel-misc-plugin' ),
			'introTrash'   => __( 'The customer\'s link stops working (it can be restored from Products → Trash). Its fish are free again in Systems at once. The shop\'s stock only changes if you say so here.', 'fishotel-misc-plugin' ),
			'introWithdraw' => __( 'The draft is kept in the list under "Withdrawn". The shop\'s stock only changes if you say so here.', 'fishotel-misc-plugin' ),
			'introAfter'   => __( 'This invoice is cancelled. The shop\'s stock only changes if you say so here.', 'fishotel-misc-plugin' ),
			'colFish'      => __( 'Fish', 'fishotel-misc-plugin' ),
			'colSize'      => __( 'Size', 'fishotel-misc-plugin' ),
			'colQty'       => __( 'How many', 'fishotel-misc-plugin' ),
			'colTank'      => __( 'Tank', 'fishotel-misc-plugin' ),
			'tank'         => __( 'tank %s', 'fishotel-misc-plugin' ),
			'noTank'       => __( 'not from a tank', 'fishotel-misc-plugin' ),
			'putsBack'     => __( '+%s to the shop', 'fishotel-misc-plugin' ),
			'setByHand'    => __( 'Open the product', 'fishotel-misc-plugin' ),
			'put'          => __( 'Put the ticked fish back for sale', 'fishotel-misc-plugin' ),
			'putN'         => __( 'Put the %s ticked fish back for sale', 'fishotel-misc-plugin' ),
			'leave'        => __( 'Leave the shop stock as it is', 'fishotel-misc-plugin' ),
			'cancel'       => __( 'Cancel', 'fishotel-misc-plugin' ),
			'cancelNote'   => __( 'Cancel closes this and cancels nothing.', 'fishotel-misc-plugin' ),
			'working'      => __( 'Working…', 'fishotel-misc-plugin' ),
			'error'        => __( 'Something went wrong. Nothing was changed. Please try again.', 'fishotel-misc-plugin' ),
			'fallbackTrash' => __( 'Move this invoice to the Trash? The customer\'s link stops working. The shop\'s stock is not changed now: you are asked about it on the Invoices page (a line on the next page links there).', 'fishotel-misc-plugin' ),
		);
	}

	/**
	 * The "Stock changes from invoices" box on a fish product that has
	 * notes.
	 *
	 * @param mixed $post The product.
	 */
	public static function meta_box( $post = null ) {
		$id = is_object( $post ) ? (int) $post->ID : 0;
		if ( $id <= 0 || ! self::may() ) {
			return;
		}
		$notes = get_post_meta( $id, Relist::PRODUCT_NOTES_META, true );
		if ( ! is_array( $notes ) || ! $notes ) {
			return;
		}
		// Systems notes its own changes here too (a fish recorded as lost): then the box is "Stock changes".
		$title = self::has_loss_note( $notes ) ? __( 'Stock changes', 'fishotel-misc-plugin' ) : __( 'Stock changes from invoices', 'fishotel-misc-plugin' );
		add_meta_box( 'fh-stock-notes', $title, array( self::class, 'render_meta_box' ), 'product', 'side', 'default' );
	}

	/**
	 * The box itself.
	 *
	 * @param mixed $post The product.
	 */
	public static function render_meta_box( $post = null ) {
		$id    = is_object( $post ) ? (int) $post->ID : 0;
		$notes = $id > 0 ? get_post_meta( $id, Relist::PRODUCT_NOTES_META, true ) : array();
		echo '<ul class="fh-stock-notes">';
		foreach ( is_array( $notes ) ? $notes : array() as $note ) {
			if ( is_array( $note ) && '' !== (string) ( $note['text'] ?? '' ) ) {
				echo '<li>' . esc_html( (string) $note['text'] ) . '</li>';
			}
		}
		$words = self::has_loss_note( is_array( $notes ) ? $notes : array() ) && class_exists( '\\FisHotel\\Misc\\Sections\\Clean_Room\\Loss_Stock', false )
			? \FisHotel\Misc\Sections\Clean_Room\Loss_Stock::box_words()
			: __( 'Changed only by a click when an invoice was cancelled or restored. The stock itself is in Inventory.', 'fishotel-misc-plugin' );
		echo '</ul><p class="description">' . esc_html( $words ) . '</p>';
	}

	/**
	 * Whether some notes include one Systems wrote for a fish recorded as lost.
	 *
	 * @param array $notes The notes.
	 * @return bool
	 */
	public static function has_loss_note( array $notes ) {
		foreach ( $notes as $note ) {
			if ( is_array( $note ) && 'loss' === (string) ( $note['from'] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}
}
