<?php
/**
 * The app's two overview screens: **Today** (what the Today page shows)
 * and **Board** (the Systems Board tab's whole tank overview). One tap
 * from the app's home each; view only.
 *
 * Each is ONE read-only POST to admin-ajax.php — the app's header, nothing
 * in the address — answered as JSON that js/app.js draws (as text, never
 * as markup). admin-ajax.php is wp-admin, so every section's Today line is
 * there for a WordPress login exactly as on the Today page. The data comes
 * from the sections' own builders: Today\App_Screen (the page's model) and
 * Clean_Room\App_Board (the Board's pieces); nothing here decides what a
 * line, a count or a badge says.
 *
 * What this class decides is WHO SEES WHAT (the owner's rule of
 * 12-10-26: "the full version seen by everyone, only edited by certain
 * folks"):
 *
 *   - EVERYBODY who may open the screens — anybody who unlocked the app
 *     with a PIN, or a WordPress login that may open the Today page — gets
 *     the full Today: Pull today, the ship-day line, Fish room, Customers,
 *     Shipping, Site, each delivery date with its orders, customers and
 *     towns, "Further out" — the same as the Today page shows the owner.
 *     With a PIN it is read with the capabilities the page's lines ask for
 *     (Gate::read_as_owner(), for that read only). The Board, with the
 *     notes under each card line, likewise.
 *   - The LINKS that open a page (an order, an invoice, a settings page —
 *     every wp-admin page) only for somebody allowed to change things: a
 *     PIN whose person the owner marked (Marks, "May change things from
 *     Today and Board"), or a WordPress login. Without the mark the lines
 *     are words. Decided here, on the server, from who unlocked — never
 *     from anything the phone sends. The app's own screens (the day's
 *     list, a tank's screen, every Board card) open for everybody: every
 *     PIN already opens them.
 *   - Never sent, mark or no mark: an e-mail address, a phone number, a
 *     street, a payment, a gift card or an order's money (the fields are
 *     named one by one; e-mail addresses and phone numbers inside a line's
 *     words are cut out for a PIN — scrub()). The only money is what a
 *     line's own words say, as the Today page prints them.
 *
 * Links are never an address outside this site.
 *
 * A screen whose section is switched off is not offered: no button, not on
 * the gate's list, and asked anyway it answers "not switched on".
 *
 * @package FisHotel\Misc\Sections\Shop_App
 */

namespace FisHotel\Misc\Sections\Shop_App;

defined( 'ABSPATH' ) || exit;

/**
 * Class Screens
 */
class Screens {

	/**
	 * The two requests (admin-ajax.php actions).
	 */
	const TODAY = 'fishotel_shopapp_today';
	const BOARD = 'fishotel_shopapp_board';

	/**
	 * The Systems section's Today lines that open an app screen
	 * (Todo::TODAY_LINE_KEY: the day's list; Past_Due::TODAY_KEY …: a tank,
	 * or — a whole building's line, "…-b6-finish" — the Board at that
	 * building, 0.46.45).
	 */
	const TODO_LINE       = 'clean-room-todo';
	const PAST_DUE_PREFIX = 'clean-room-pastdue-';

	/**
	 * Today lines whose second line tells the reader to open the page — for
	 * a person without the mark (no link) the words say who answers it
	 * instead. Key: the line's key (Invoices\Relist_Site::TODAY_KEY).
	 */
	const VIEW_ONLY_DETAIL = array( 'invoices-relist' );

	/**
	 * The sections' classes, reached only through class_exists.
	 */
	const TODAY_SCREEN = '\\FisHotel\\Misc\\Sections\\Today\\App_Screen';
	const TODAY_CACHE  = '\\FisHotel\\Misc\\Sections\\Today\\Collector';
	const BOARD_SCREEN = '\\FisHotel\\Misc\\Sections\\Clean_Room\\App_Board';

	/**
	 * Register the two handlers (for a logged-in user; a shop session gets
	 * there through the gate, which hands its account over at priority 0).
	 */
	public static function init() {
		add_action( 'wp_ajax_' . self::TODAY, array( self::class, 'ajax_today' ) );
		add_action( 'wp_ajax_' . self::BOARD, array( self::class, 'ajax_board' ) );
	}

	/* ============================================================== */
	/*  Offered                                                        */
	/* ============================================================== */

	/**
	 * Which screens are offered: Today while the Today section is on (and
	 * booted — it needs WooCommerce), Board while the Systems section's
	 * Front Desk is there.
	 *
	 * @return array{today: bool, board: bool}
	 */
	public static function offered() {
		$enabled = get_option( 'fishotel_misc_enabled_sections', array() );
		$enabled = is_array( $enabled ) ? $enabled : array();
		return array(
			'today' => in_array( 'today', $enabled, true ) && class_exists( self::TODAY_CACHE, false ),
			'board' => (bool) Shop_App::front_desk()['available'],
		);
	}

	/**
	 * The buttons the app's home shows: key and words, Today first.
	 *
	 * @return array[]
	 */
	public static function listed() {
		$offered = self::offered();
		$out     = array();
		if ( $offered['today'] ) {
			$out[] = array(
				'key'   => 'today',
				'label' => __( 'Today', 'fishotel-misc-plugin' ),
			);
		}
		if ( $offered['board'] ) {
			$out[] = array(
				'key'   => 'board',
				'label' => __( 'Board', 'fishotel-misc-plugin' ),
			);
		}
		return $out;
	}

	/**
	 * The gate's rules for the screens that are offered.
	 *
	 * @return array[]
	 */
	public static function rules() {
		$offered = self::offered();
		$rules   = array();
		if ( $offered['today'] ) {
			$rules[] = array(
				'type'   => 'ajax',
				'action' => self::TODAY,
			);
		}
		if ( $offered['board'] ) {
			$rules[] = array(
				'type'   => 'ajax',
				'action' => self::BOARD,
			);
		}
		return $rules;
	}

	/* ============================================================== */
	/*  The two requests                                               */
	/* ============================================================== */

	/**
	 * Today: the full Today for everybody who may open it — the same
	 * blocks, lines, orders, customers and towns as the Today page shows
	 * the owner. With a PIN it is read with the owner's read capabilities
	 * (Gate::read_as_owner()), so a line only the owner's rights work out
	 * is there too. The links come only for those allowed to change
	 * things (may_change()).
	 */
	public static function ajax_today() {
		self::guard( 'today', self::TODAY_SCREEN );

		$shop_floor = Gate::is_shop_session();
		$may_change = self::may_change();
		// Refresh: drop the window the Today page keeps (its own Refresh does the same), then read it afresh.
		if ( isset( $_POST['fresh'] ) && '1' === $_POST['fresh'] && class_exists( self::TODAY_CACHE, false ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guarded by the app's header; drops a cache only.
			call_user_func( array( self::TODAY_CACHE, 'clear_cache' ) );
		}

		try {
			$screen = Gate::read_as_owner(
				static function () {
					return call_user_func( array( self::TODAY_SCREEN, 'collect' ) );
				}
			);
		} catch ( \Throwable $e ) {
			wp_send_json_error(
				array(
					'code'    => 'error',
					'message' => __( 'Today could not be built. Try again.', 'fishotel-misc-plugin' ),
				),
				500
			);
		}

		$out              = self::today_for( (array) $screen, $may_change, self::links(), $shop_floor );
		$out['screen']    = 'today';
		$out['shopFloor'] = $shop_floor;
		$out['mayChange'] = $may_change;
		$out['note']      = self::note( $shop_floor, $may_change );
		wp_send_json_success( $out );
	}

	/**
	 * Board: the Board tab's overview for everybody who may open it; an
	 * invoice's page only for those allowed to change things.
	 */
	public static function ajax_board() {
		self::guard( 'board', self::BOARD_SCREEN );

		try {
			$board = call_user_func( array( self::BOARD_SCREEN, 'collect' ) );
		} catch ( \Throwable $e ) {
			wp_send_json_error(
				array(
					'code'    => 'error',
					'message' => __( 'The Board could not be built. Try again.', 'fishotel-misc-plugin' ),
				),
				500
			);
		}

		$shop_floor       = Gate::is_shop_session();
		$may_change       = self::may_change();
		$out              = self::board_for( (array) $board, $may_change, $shop_floor );
		$out['screen']    = 'board';
		$out['shopFloor'] = $shop_floor;
		$out['mayChange'] = $may_change;
		$out['note']      = self::note( $shop_floor, $may_change );
		$out['listUrl']   = self::links()['list'];
		wp_send_json_success( $out );
	}

	/**
	 * Whether the person asking may change things from Today and Board:
	 * with a PIN, the mark the owner ticked for that person (Marks) — never
	 * anything the phone sent; a WordPress login without a PIN is the
	 * desktop's own user, who gets what the Today page gives them.
	 *
	 * @return bool
	 */
	public static function may_change() {
		if ( ! Gate::is_shop_session() ) {
			return true;
		}
		$person = Gate::person();
		return is_array( $person ) && Marks::may_change( (int) ( $person['id'] ?? 0 ) );
	}

	/**
	 * The one plain line above the screen for a PIN: what the links are.
	 *
	 * @param bool $shop_floor A shop session.
	 * @param bool $may_change May change things.
	 * @return string
	 */
	public static function note( $shop_floor, $may_change ) {
		if ( ! $shop_floor ) {
			return '';
		}
		return $may_change
			? __( 'Order, invoice and settings pages open in WordPress: this phone must be logged in to WordPress as someone allowed to open them.', 'fishotel-misc-plugin' )
			: __( 'View only: the lines are not links. The app\'s own screens (the day\'s list, the Board, a tank) still open.', 'fishotel-misc-plugin' );
	}

	/**
	 * The app's header, the screen offered, the shop-floor capability — or
	 * a JSON refusal that ends the request.
	 *
	 * @param string $key   today|board.
	 * @param string $class The section's builder.
	 */
	private static function guard( $key, $class ) {
		if ( ! Http::has_app_header() ) {
			wp_send_json_error( array( 'code' => 'bad_request' ), 400 );
		}
		if ( empty( self::offered()[ $key ] ) || ! class_exists( $class, false ) ) {
			wp_send_json_error(
				array(
					'code'    => 'off',
					'message' => __( 'This screen is not switched on.', 'fishotel-misc-plugin' ),
				),
				404
			);
		}
		if ( ! current_user_can( Shop_App::front_desk()['capability'] ) ) {
			wp_send_json_error( array( 'code' => 'not_allowed' ), 403 );
		}
		Http::never_cache();
	}

	/**
	 * The app's own screens a line can open.
	 *
	 * @return array{list: string, tank: string, board: string}
	 */
	public static function links() {
		return array(
			'list' => Shop_App::label_url( 0 ) . '&list=1',
			'tank' => Shop_App::label_url( 0 ),
			'board' => self::offered()['board'] ? Shop_App::app_url() . '#board' : '',
		);
	}

	/* ============================================================== */
	/*  What is sent (pure)                                            */
	/* ============================================================== */

	/**
	 * Today's screen for the person asking (pure): the items rebuilt one
	 * field at a time — nothing the caller handed in reaches the phone
	 * unless it is named here (so an order's e-mail, phone, street, total,
	 * payment or gift card never does). Everybody gets every block, line,
	 * order, customer and town; the links that open a page (anything but
	 * the app's own day's list, Board and tank screens) only when $may_change.
	 *
	 * @param array $screen     Today\App_Screen::collect().
	 * @param bool  $may_change Allowed to change things: the pages' links.
	 * @param array $links      links().
	 * @param bool  $scrub      A shop session: e-mail addresses and phone
	 *                          numbers inside any text are cut out.
	 * @return array{fresh: string, items: array[]}
	 */
	public static function today_for( array $screen, $may_change, array $links, $scrub = false ) {
		$items = array();
		$t     = static function ( $text ) use ( $scrub ) {
			return $scrub ? self::scrub( (string) $text ) : (string) $text;
		};
		$list  = array(
			'url' => (string) $links['list'],
			'app' => true,
		);

		foreach ( (array) ( $screen['items'] ?? array() ) as $item ) {
			$kind = (string) ( $item['kind'] ?? '' );
			switch ( $kind ) {
				case 'pull':
					$items[] = array(
						'kind'    => 'pull',
						'title'   => $t( $item['title'] ),
						'text'    => $t( $item['text'] ),
						'left'    => $t( $item['left'] ),
						'unknown' => $t( $item['unknown'] ),
						'done'    => ! empty( $item['done'] ),
						'link'    => $list,
					);
					break;

				case 'header':
					$items[] = array(
						'kind'    => 'header',
						'text'    => $t( $item['text'] ),
						'shipDay' => ! empty( $item['shipDay'] ),
					);
					break;

				case 'group':
					$lines = array();
					foreach ( (array) $item['lines'] as $line ) {
						$detail = $t( $line['detail'] );
						if ( ! $may_change && in_array( (string) ( $line['key'] ?? '' ), self::VIEW_ONLY_DETAIL, true ) ) {
							$detail = __( 'somebody allowed to change things answers it on the Invoices page — the shop\'s stock stays as it is until then', 'fishotel-misc-plugin' );
						}
						$lines[] = array(
							'key'    => (string) ( $line['key'] ?? '' ),
							'text'   => $t( $line['text'] ),
							'detail' => $detail,
							'tone'   => (string) $line['tone'],
							'link'   => self::line_link( $line, $may_change, $links ),
							'links'  => $may_change ? self::own_links( (array) ( $line['links'] ?? array() ), $t ) : array(),
						);
					}
					if ( $lines ) {
						$items[] = array(
							'kind'  => 'group',
							'group' => (string) $item['group'],
							'title' => $t( $item['title'] ),
							'lines' => $lines,
						);
					}
					break;

				case 'date':
					$chips = array();
					foreach ( (array) $item['chips'] as $chip ) {
						$chips[] = array(
							'key'   => (string) $chip['key'],
							'label' => $t( $chip['label'] ),
							'n'     => (int) $chip['n'],
							'tone'  => (string) $chip['tone'],
						);
					}
					$attention = array();
					foreach ( (array) $item['attention'] as $a ) {
						$attention[] = array(
							'number'  => (string) $a['number'],
							'reasons' => array_values( array_map( $t, (array) $a['reasons'] ) ),
							'link'    => $may_change ? self::page_link( (string) ( $a['url'] ?? '' ) ) : null,
						);
					}
					$orders = array();
					foreach ( (array) $item['orders'] as $o ) {
						$orders[] = array(
							'number'   => (string) $o['number'],
							'sources'  => array_values( array_map( 'strval', (array) ( $o['sources'] ?? array() ) ) ),
							'combined' => ! empty( $o['combined'] ),
							'customer' => $t( $o['customer'] ?? '' ),
							'place'    => $t( $o['place'] ?? '' ),
							'status'   => $t( $o['status'] ?? '' ),
							'fish'     => (int) ( $o['fish'] ?? 0 ),
							'dry'      => (int) ( $o['dry'] ?? 0 ),
							'weather'  => isset( $o['weather'] ) && is_array( $o['weather'] ) ? array(
								'key'    => (string) $o['weather']['key'],
								'label'  => $t( $o['weather']['label'] ),
								'high'   => null !== ( $o['weather']['high'] ?? null ) ? (int) $o['weather']['high'] : null,
								'alerts' => array_values( array_map( $t, (array) ( $o['weather']['alerts'] ?? array() ) ) ),
							) : null,
							'invoice'  => isset( $o['invoice'] ) ? (bool) $o['invoice'] : null,
							'tracking' => isset( $o['tracking'] ) ? (bool) $o['tracking'] : null,
							'note'     => ! empty( $o['note'] ),
							'link'     => $may_change ? self::page_link( (string) ( $o['url'] ?? '' ) ) : null,
						);
					}
					$items[] = array(
						'kind'       => 'date',
						'date'       => (string) $item['date'],
						'title'      => $t( $item['title'] ),
						'sub'        => $t( $item['sub'] ),
						'shipsToday' => ! empty( $item['shipsToday'] ),
						'chips'      => $chips,
						'attention'  => $attention,
						'orders'     => $orders,
						// The date's links (Weather overview, Ship Day pick list): wp-admin pages.
						'links'      => $may_change ? self::own_links( (array) ( $item['links'] ?? array() ), $t ) : array(),
					);
					break;

				case 'empty':
				case 'more':
					$items[] = array(
						'kind' => $kind,
						'text' => $t( $item['text'] ),
					);
					break;
			}
		}

		return array(
			'fresh' => (string) ( $screen['fresh'] ?? '' ),
			'items' => $items,
		);
	}

	/**
	 * The Board for the person asking (pure): App_Board's screen as it is,
	 * the notes under a card line rebuilt one field at a time, an
	 * invoice's page kept only when $may_change (and only this site's).
	 * A card's own address is the app's tank screen: kept for everybody.
	 *
	 * @param array $board      Clean_Room\App_Board::collect().
	 * @param bool  $may_change Allowed to change things.
	 * @param bool  $scrub      A shop session: e-mail addresses and phone numbers cut out of the notes.
	 * @return array
	 */
	public static function board_for( array $board, $may_change, $scrub = false ) {
		$t = static function ( $text ) use ( $scrub ) {
			return $scrub ? self::scrub( (string) $text ) : (string) $text;
		};
		foreach ( (array) ( $board['areas'] ?? array() ) as $a => $area ) {
			foreach ( (array) ( $area['systems'] ?? array() ) as $s => $system ) {
				$here = &$board['areas'][ $a ]['systems'][ $s ];
				// Words typed by staff (a dose's note, a temporary tank's name, purpose and note, a fish's name).
				foreach ( array( 'label', 'meta', 'doses' ) as $field ) {
					if ( isset( $here[ $field ] ) && is_string( $here[ $field ] ) ) {
						$here[ $field ] = $t( $here[ $field ] );
					}
				}
				foreach ( (array) ( $system['tanks'] ?? array() ) as $k => $tank ) {
					$card = &$here['tanks'][ $k ];
					foreach ( array( 'name', 'purpose', 'note', 'clock', 'doses' ) as $field ) {
						if ( isset( $card[ $field ] ) && is_string( $card[ $field ] ) ) {
							$card[ $field ] = $t( $card[ $field ] );
						}
					}
					// "No Ready to ship day set yet" opens the Fish groups page (wp-admin): only with the mark.
					if ( array_key_exists( 'noSaleUrl', $card ) ) {
						$card['noSaleUrl'] = $may_change && self::own( (string) $card['noSaleUrl'] ) ? (string) $card['noSaleUrl'] : '';
					}
					foreach ( (array) ( $tank['lines'] ?? array() ) as $l => $line ) {
						if ( isset( $line['species'] ) && is_string( $line['species'] ) ) {
							$card['lines'][ $l ]['species'] = $t( $line['species'] );
						}
						$notes = array();
						foreach ( (array) ( $line['notes'] ?? array() ) as $note ) {
							$url     = (string) ( $note['url'] ?? '' );
							$notes[] = array(
								'kind' => (string) ( $note['kind'] ?? '' ),
								'text' => $t( (string) ( $note['text'] ?? '' ) ),
								'full' => $t( (string) ( $note['full'] ?? '' ) ), // The whole sentence behind a short past-due head ('' for the rest).
								'tone' => (string) ( $note['tone'] ?? '' ),
								'url'  => $may_change && self::own( $url ) ? $url : '',
							);
						}
						$card['lines'][ $l ]['notes'] = $notes;
					}
					unset( $card );
				}
				unset( $here );
			}
		}
		return $board;
	}

	/**
	 * Text with any e-mail address or phone number cut out (pure): a line
	 * another section wrote, or a hold typed by hand ("a customer (name or
	 * e-mail)"), never carries one to a PIN.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function scrub( $text ) {
		$text = (string) $text;
		if ( '' === $text ) {
			return '';
		}
		$text = (string) preg_replace( '/[^\s<>()"\',;:]+@[^\s<>()"\',;:]+\.[A-Za-z]{2,}/u', '…', $text );
		$text = (string) preg_replace( '/(?<![\w-])(?:\+?1[\s.-]?)?(?:\(\d{3}\)\s?|\d{3}[\s.-])\d{3}[\s.-]\d{4}(?![\w-])/', '…', $text );
		return $text;
	}

	/**
	 * Where a line leads: the app's day's list (the to-do line), a tank's
	 * screen ("Action needed … tank N"), the Board at a building whose fish
	 * are past due ("Building 600 is due to be moved…"; the day's list
	 * when the Board is not offered) — for everybody; else, only for
	 * those allowed to change things, the page the Today page links it
	 * to; null for none.
	 *
	 * @param array $line       A line of App_Screen.
	 * @param bool  $may_change Allowed to change things.
	 * @param array $links      links().
	 * @return array{url: string, app: bool}|null
	 */
	public static function line_link( array $line, $may_change, array $links ) {
		$key = (string) ( $line['key'] ?? '' );
		if ( self::TODO_LINE === $key ) {
			return array(
				'url' => (string) $links['list'],
				'app' => true,
			);
		}
		$tank = (int) ( $line['tank'] ?? 0 );
		if ( $tank > 0 && 0 === strpos( $key, self::PAST_DUE_PREFIX ) ) {
			return array(
				'url' => (string) $links['tank'] . '&tank=' . $tank,
				'app' => true,
			);
		}
		if ( preg_match( '/^' . preg_quote( self::PAST_DUE_PREFIX, '/' ) . '(b[1-9][0-9]*)-/', $key, $building ) ) {
			$board = (string) ( $links['board'] ?? '' );
			return array(
				'url' => '' !== $board ? $board . '-' . $building[1] : (string) $links['list'],
				'app' => true,
			);
		}
		return $may_change ? self::page_link( (string) ( $line['url'] ?? '' ) ) : null;
	}

	/**
	 * A page of this site to link to, or null (another site, a script
	 * address, nothing).
	 *
	 * @param string $url Address.
	 * @return array{url: string, app: bool}|null
	 */
	public static function page_link( $url ) {
		return self::own( $url ) ? array(
			'url' => (string) $url,
			'app' => false,
		) : null;
	}

	/**
	 * A line's small links that are this site's.
	 *
	 * @param array[]         $links Model::extra_links().
	 * @param callable|string $t     The text filter (scrub() for a PIN).
	 * @return array[] text, url.
	 */
	private static function own_links( array $links, $t = 'strval' ) {
		$out = array();
		foreach ( $links as $link ) {
			if ( is_array( $link ) && isset( $link['text'], $link['url'] ) && self::own( (string) $link['url'] ) ) {
				$out[] = array(
					'text' => (string) call_user_func( $t, $link['text'] ),
					'url'  => (string) $link['url'],
				);
			}
		}
		return $out;
	}

	/**
	 * Whether an address is this site's (its home or its WordPress address).
	 *
	 * @param string $url Address.
	 * @return bool
	 */
	public static function own( $url ) {
		$url = (string) $url;
		if ( '' === $url ) {
			return false;
		}
		foreach ( array( home_url( '/' ), site_url( '/' ) ) as $base ) {
			if ( '' !== $base && 0 === strpos( $url, $base ) ) {
				return true;
			}
		}
		return false;
	}
}
