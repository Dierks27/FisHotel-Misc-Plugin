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
 * What this class decides is WHO SEES WHAT, by the app's own rule: a PIN
 * opens the shop floor and nothing else (class-gate.php) — whoever's PIN
 * it is. So with a live shop session (Gate::is_shop_session()) Today
 * holds Pull today, the ship-day line, the Systems section's own lines (the
 * day's to-do, "Action needed") and each delivery date's counts; never a
 * customer, a place, an order's page, money or another section's line —
 * those are wp-admin's. A WordPress login without a PIN (the owner on a
 * phone that is logged in, as the tank labels already allow) gets what the
 * Today page shows that person. Board shows the shop floor's facts only,
 * to both.
 *
 * Links: the app's own screen where there is one (the day's list for Pull
 * today and the to-do line, a tank's screen for "Action needed … tank N"
 * and for every Board card); otherwise, for a WordPress login only, the
 * page the line already links to on the Today page; never an address
 * outside this site.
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
	 * The Systems section's Today lines (Todo::TODAY_LINE_KEY,
	 * Past_Due::TODAY_KEY): the only lines the shop floor sees.
	 */
	const SYSTEMS_PREFIX  = 'clean-room-';
	const TODO_LINE       = 'clean-room-todo';
	const PAST_DUE_PREFIX = 'clean-room-pastdue-';

	/**
	 * The sections' classes, reached only through class_exists.
	 */
	const TODAY_SCREEN = '\\FisHotel\\Misc\\Sections\\Today\\App_Screen';
	const TODAY_CACHE  = '\\FisHotel\\Misc\\Sections\\Today\\Collector';
	const BOARD_SCREEN = '\\FisHotel\\Misc\\Sections\\Clean_Room\\App_Board';
	const CLEAN_ROOM   = '\\FisHotel\\Misc\\Sections\\Clean_Room\\Clean_Room';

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
	 * Today.
	 */
	public static function ajax_today() {
		self::guard( 'today', self::TODAY_SCREEN );

		$shop_floor = Gate::is_shop_session();
		// Refresh: drop the window the Today page keeps (its own Refresh does the same), then read it afresh.
		if ( isset( $_POST['fresh'] ) && '1' === $_POST['fresh'] && class_exists( self::TODAY_CACHE, false ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guarded by the app's header; drops a cache only.
			call_user_func( array( self::TODAY_CACHE, 'clear_cache' ) );
		}

		try {
			$screen = call_user_func( array( self::TODAY_SCREEN, 'collect' ), $shop_floor ? self::systems_lines() : null );
		} catch ( \Throwable $e ) {
			wp_send_json_error(
				array(
					'code'    => 'error',
					'message' => __( 'Today could not be built. Try again.', 'fishotel-misc-plugin' ),
				),
				500
			);
		}

		$out              = self::today_for( (array) $screen, $shop_floor, self::links() );
		$out['screen']    = 'today';
		$out['shopFloor'] = $shop_floor;
		wp_send_json_success( $out );
	}

	/**
	 * Board.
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

		$out              = (array) $board;
		$out['screen']    = 'board';
		$out['shopFloor'] = Gate::is_shop_session();
		$out['listUrl']   = self::links()['list'];
		wp_send_json_success( $out );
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
	 * The Systems section's own Today lines (the day's to-do and "Action
	 * needed"), asked of it directly: on the shop floor no other section's
	 * line is even worked out.
	 *
	 * @return array[]
	 */
	public static function systems_lines() {
		$room = self::CLEAN_ROOM;
		if ( ! class_exists( $room, false ) || ! method_exists( $room, 'filter_today_lines' ) ) {
			return array();
		}
		try {
			return (array) call_user_func( array( $room, 'filter_today_lines' ), array() );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * The app's own screens a line can open.
	 *
	 * @return array{list: string, tank: string}
	 */
	public static function links() {
		return array(
			'list' => Shop_App::label_url( 0 ) . '&list=1',
			'tank' => Shop_App::label_url( 0 ),
		);
	}

	/* ============================================================== */
	/*  Who sees what (pure)                                           */
	/* ============================================================== */

	/**
	 * Today's screen for the person asking (pure): the items rebuilt one
	 * field at a time — nothing the caller handed in reaches the phone
	 * unless it is named here.
	 *
	 * @param array $screen     Today\App_Screen::collect().
	 * @param bool  $shop_floor A shop session (a PIN): the shop floor's view.
	 * @param array $links      links().
	 * @return array{fresh: string, items: array[]}
	 */
	public static function today_for( array $screen, $shop_floor, array $links ) {
		$items = array();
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
						'title'   => (string) $item['title'],
						'text'    => (string) $item['text'],
						'left'    => (string) $item['left'],
						'unknown' => (string) $item['unknown'],
						'done'    => ! empty( $item['done'] ),
						'link'    => $list,
					);
					break;

				case 'header':
					$items[] = array(
						'kind'    => 'header',
						'text'    => (string) $item['text'],
						'shipDay' => ! empty( $item['shipDay'] ),
					);
					break;

				case 'group':
					$lines = array();
					foreach ( (array) $item['lines'] as $line ) {
						$key = (string) ( $line['key'] ?? '' );
						if ( $shop_floor && 0 !== strpos( $key, self::SYSTEMS_PREFIX ) ) {
							continue; // Another section's line: wp-admin's business.
						}
						$lines[] = array(
							'key'    => $key,
							'text'   => (string) $line['text'],
							'detail' => (string) $line['detail'],
							'tone'   => (string) $line['tone'],
							'link'   => self::line_link( $line, $shop_floor, $links ),
							'links'  => $shop_floor ? array() : self::own_links( (array) ( $line['links'] ?? array() ) ),
						);
					}
					if ( $lines ) {
						$items[] = array(
							'kind'  => 'group',
							'group' => (string) $item['group'],
							'title' => (string) $item['title'],
							'lines' => $lines,
						);
					}
					break;

				case 'date':
					$chips = array();
					foreach ( (array) $item['chips'] as $chip ) {
						$chips[] = array(
							'key'   => (string) $chip['key'],
							'label' => (string) $chip['label'],
							'n'     => (int) $chip['n'],
							'tone'  => (string) $chip['tone'],
						);
					}
					$attention = array();
					$orders    = array();
					if ( ! $shop_floor ) {
						foreach ( (array) $item['attention'] as $a ) {
							$attention[] = array(
								'number'  => (string) $a['number'],
								'reasons' => array_values( array_map( 'strval', (array) $a['reasons'] ) ),
								'link'    => self::page_link( (string) ( $a['url'] ?? '' ) ),
							);
						}
						foreach ( (array) $item['orders'] as $o ) {
							$orders[] = array(
								'number'   => (string) $o['number'],
								'sources'  => array_values( array_map( 'strval', (array) ( $o['sources'] ?? array() ) ) ),
								'combined' => ! empty( $o['combined'] ),
								'customer' => (string) ( $o['customer'] ?? '' ),
								'place'    => (string) ( $o['place'] ?? '' ),
								'status'   => (string) ( $o['status'] ?? '' ),
								'fish'     => (int) ( $o['fish'] ?? 0 ),
								'dry'      => (int) ( $o['dry'] ?? 0 ),
								'weather'  => isset( $o['weather'] ) && is_array( $o['weather'] ) ? array(
									'key'    => (string) $o['weather']['key'],
									'label'  => (string) $o['weather']['label'],
									'high'   => null !== ( $o['weather']['high'] ?? null ) ? (int) $o['weather']['high'] : null,
									'alerts' => array_values( array_map( 'strval', (array) ( $o['weather']['alerts'] ?? array() ) ) ),
								) : null,
								'invoice'  => isset( $o['invoice'] ) ? (bool) $o['invoice'] : null,
								'tracking' => isset( $o['tracking'] ) ? (bool) $o['tracking'] : null,
								'note'     => ! empty( $o['note'] ),
								'link'     => self::page_link( (string) ( $o['url'] ?? '' ) ),
							);
						}
					}
					$items[] = array(
						'kind'       => 'date',
						'date'       => (string) $item['date'],
						'title'      => (string) $item['title'],
						'sub'        => (string) $item['sub'],
						'shipsToday' => ! empty( $item['shipsToday'] ),
						'chips'      => $chips,
						'attention'  => $attention,
						'orders'     => $orders,
						// The date's links (Weather overview, Ship Day pick list): wp-admin pages, so a WordPress login's only.
						'links'      => $shop_floor ? array() : self::own_links( (array) ( $item['links'] ?? array() ) ),
					);
					break;

				case 'empty':
				case 'more':
					$items[] = array(
						'kind' => $kind,
						'text' => (string) $item['text'],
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
	 * Where a line leads: the app's day's list (the to-do line), a tank's
	 * screen ("Action needed … tank N"), else — for a WordPress login only
	 * — the page the Today page links it to; null for none.
	 *
	 * @param array $line       A line of App_Screen.
	 * @param bool  $shop_floor A shop session.
	 * @param array $links      links().
	 * @return array{url: string, app: bool}|null
	 */
	public static function line_link( array $line, $shop_floor, array $links ) {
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
		return $shop_floor ? null : self::page_link( (string) ( $line['url'] ?? '' ) );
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
	 * @param array[] $links Model::extra_links().
	 * @return array[] text, url.
	 */
	private static function own_links( array $links ) {
		$out = array();
		foreach ( $links as $link ) {
			if ( is_array( $link ) && isset( $link['text'], $link['url'] ) && self::own( (string) $link['url'] ) ) {
				$out[] = array(
					'text' => (string) $link['text'],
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
