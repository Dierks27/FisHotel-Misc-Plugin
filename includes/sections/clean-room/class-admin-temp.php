<?php
/**
 * Clean Room admin — the temporary tanks and the day's list on the Room
 * Board: the "To do" tab (everything due today, by water system — Todo),
 * the Temporary area of the Board (the slots, "Set up a temporary tank",
 * each setup's card with its own schedule editor, Edit and Take down),
 * the history of the setups that were taken down, and the one AJAX
 * action behind all of their writes.
 *
 * Every write is the same action the phone posts (Temp_Tanks::perform():
 * setup, setup_edit, setup_steps, takedown, todo_tick), behind
 * manage_woocommerce and the Board's nonce — request() checks both itself
 * and answers with a status, so it runs headless; ajax() only sends the
 * answer.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

/**
 * Class Admin_Temp
 */
class Admin_Temp {

	/**
	 * The AJAX action of the Board's temporary-tank and to-do writes.
	 *
	 * @var string
	 */
	const ACTION = 'fishotel_cleanroom_temp';

	/**
	 * The tab this class renders.
	 *
	 * @var string
	 */
	const TAB = 'todo';

	/**
	 * The desk's own writes on To do (0.46.38), beside the acts the phone
	 * shares (Temp_Tanks::ACTS): a copper reading in a block's water any
	 * day, and a due dose of a medication dosed to a level logged from its
	 * line. Not phone acts: the phone has its Copper screen and Dose sheet.
	 * 0.46.40: todo_amount (the amount typed on a per-gallon dose line,
	 * logged as the Dose sheet logs it) and todo_shelf (On the shelf).
	 * 0.46.44: log_late, log_edit, log_remove and log_back (Log_Edit), the
	 * phone's acts too.
	 *
	 * @var string[]
	 */
	const DESK_ACTS = array( 'todo_reading', 'todo_dose', 'todo_missed', 'todo_amount', 'todo_shelf', 'log_late', 'log_edit', 'log_remove', 'log_back' );

	/**
	 * On a dose line's amount box (0.46.40): MORE than so many times the
	 * suggested amount is asked about once — the owner's own number: "if its
	 * 1.5x more than what I should be dosing its slip". Exactly 1.5 times goes
	 * straight through: some medications are dosed stronger on purpose.
	 *
	 * @var float
	 */
	const SLIP_OVER = 1.5;

	/**
	 * … and so is this part of the suggestion, or less.
	 *
	 * @var float
	 */
	const SLIP_UNDER = 1 / 3;

	/**
	 * The lock "Log dose" holds while it checks and writes: two presses that
	 * arrive in the same instant cannot both find the line open.
	 */
	const DOSE_LOCK = 'desk-dose';

	/**
	 * How many days a reading keeps a block's reading box when the
	 * building's schedule names no medication dosed to a level.
	 *
	 * @var int
	 */
	const READING_DAYS = 14;

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 21 );
	}

	/**
	 * The To do tab.
	 *
	 * @return string
	 */
	public static function todo_url() {
		return Admin::page_url( self::TAB );
	}

	/**
	 * The history of the temporary tanks: the list, or one setup.
	 *
	 * @param int $setup_id Setup id (0 = the list).
	 * @return string
	 */
	public static function history_url( $setup_id = 0 ) {
		return Admin::page_url( 'board', (int) $setup_id > 0 ? array( 'setup' => (int) $setup_id ) : array( 'temp_history' => '1' ) );
	}

	/**
	 * Enqueue the small script and stylesheet of these screens on the
	 * section page (after the section's own, which they build on).
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, Clean_Room::MENU_SLUG ) ) {
			return;
		}

		wp_enqueue_style( 'fishotel-cleanroom-temp', Clean_Room::url() . 'css/temp-tanks-admin.css', array( 'fishotel-cleanroom-admin' ), FISHOTEL_MISC_VERSION );
		wp_enqueue_script( 'fishotel-cleanroom-temp', Clean_Room::url() . 'js/temp-tanks-admin.js', array( 'jquery' ), FISHOTEL_MISC_VERSION, true );
		wp_localize_script(
			'fishotel-cleanroom-temp',
			'fhCleanRoomTemp',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( Admin::NONCE_AJAX ),
				'i18n'    => array(
					'error'        => __( 'Something went wrong. Please try again.', 'fishotel-misc-plugin' ),
					'reloading'    => __( 'Saved. Reloading…', 'fishotel-misc-plugin' ),
					/* translators: %s: what is set up (name or slot) */
					'confirmDown'  => __( 'Take %s down? The slot is free again; its history is kept.', 'fishotel-misc-plugin' ),
					'confirmStep'  => __( 'Remove this step from this tank\'s schedule? The template stays as it is.', 'fishotel-misc-plugin' ),
					'usedFor'      => __( 'Used for this', 'fishotel-misc-plugin' ),
					'others'       => __( 'Other schedules', 'fishotel-misc-plugin' ),
					'noTreatment'  => __( 'No treatment, just watching', 'fishotel-misc-plugin' ),
					/* translators: %s: what it is for */
					'noneForTag'   => __( 'No schedule is marked "%s" yet (Settings → Treatment schedules → Used for). Pick any schedule, or no treatment.', 'fishotel-misc-plugin' ),
					'justFeeding'  => __( 'Only the daily feeding, while fish are in it.', 'fishotel-misc-plugin' ),
					'whatItDoes'   => __( 'What it does — nothing is saved yet:', 'fishotel-misc-plugin' ),
					'feedingToo'   => __( 'plus the daily feeding', 'fishotel-misc-plugin' ),
					'every'        => __( 'Every', 'fishotel-misc-plugin' ),
					'until'        => __( 'Until', 'fishotel-misc-plugin' ),
					'hint'         => __( 'Hint', 'fishotel-misc-plugin' ),
					'daysInAll'    => __( 'days in all', 'fishotel-misc-plugin' ),
					'inThisTank'   => __( 'In this tank:', 'fishotel-misc-plugin' ),
				),
			)
		);
	}

	/* ============================================================== */
	/*  The write                                                      */
	/* ============================================================== */

	/**
	 * One temporary-tank or to-do write from the Board — the testable half
	 * of ajax(): the capability and the nonce first, then the same switch
	 * the phone's action runs (Temp_Tanks::perform()).
	 *
	 * @param object $store    Store (or the tests' stand-in).
	 * @param array  $raw      Unslashed POST: nonce, act, tank (the slot's number, when the act is about one),
	 *                         tick_tank (the tank a tick is on), …
	 * @param string $today    Site date ('' = Clean_Room::today()).
	 * @param array  $settings Settings (null = Settings::get()).
	 * @return array{status: int, ok: bool, message: string, tank: int}
	 */
	public static function request( $store, array $raw, $today = '', $settings = null ) {
		$out = array(
			'status'  => 403,
			'ok'      => false,
			'message' => '',
			'tank'    => 0,
		);
		if ( ! current_user_can( Clean_Room::CAPABILITY ) ) {
			$out['message'] = __( 'Unauthorized.', 'fishotel-misc-plugin' );
			return $out;
		}
		$nonce = isset( $raw['nonce'] ) && is_scalar( $raw['nonce'] ) ? (string) $raw['nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, Admin::NONCE_AJAX ) ) {
			$out['message'] = __( 'This page has expired. Reload it and try again.', 'fishotel-misc-plugin' );
			return $out;
		}

		$act = isset( $raw['act'] ) && is_scalar( $raw['act'] ) ? sanitize_key( (string) $raw['act'] ) : '';
		if ( ! in_array( $act, Temp_Tanks::ACTS, true ) && ! in_array( $act, self::DESK_ACTS, true ) ) {
			$out['status']  = 400;
			$out['message'] = __( 'Unknown action.', 'fishotel-misc-plugin' );
			return $out;
		}

		$number = isset( $raw['tank'] ) && is_scalar( $raw['tank'] ) && is_numeric( $raw['tank'] ) ? (int) $raw['tank'] : 0;
		try {
			$ctx = array(
				'store'    => $store,
				'settings' => is_array( $settings ) ? $settings : Settings::get(),
				'today'    => Replay::is_date( $today ) ? (string) $today : Clean_Room::today(),
				// The slot the act is about (a tick names its own tank, as tick_tank).
				'tank'     => $number > 0 ? $store->tank_by_number( $number ) : null,
				'base'     => array(
					'actor_id' => (int) get_current_user_id(),
					'source'   => 'manual',
				),
			);
			if ( 'todo_reading' === $act ) {
				$result = self::desk_reading( $ctx, $raw );
			} elseif ( 'todo_dose' === $act ) {
				$result = self::desk_dose( $ctx, $raw );
			} elseif ( 'todo_missed' === $act ) {
				// An answer to a missed line, "No extra dose" or "Take back" (0.46.39): worked out again fresh there.
				$result = Missed::answer( $ctx['store'], $raw, (array) $ctx['base'], (string) $ctx['today'], (array) $ctx['settings'] );
			} elseif ( 'todo_amount' === $act ) {
				$result = self::desk_amount( $ctx, $raw );
			} elseif ( 'todo_shelf' === $act ) {
				$result = Shelf_Book::press( $ctx, $raw );
			} elseif ( in_array( $act, Log_Edit::ACTS, true ) ) {
				$result = Log_Edit::press( $act, $ctx, $raw ); // A dose or reading of an earlier day; an entry corrected (0.46.44).
			} else {
				$result = Temp_Tanks::perform( $act, $ctx, $raw );
			}
		} catch ( \Throwable $e ) {
			$result = array( 'error' => $e->getMessage() );
		}

		// The desk's own writes on To do (0.46.38): the page reloads after the answer, so the answer is kept for
		// the next page — at the top of the tab and beside the reading row of that water (Admin_Workbook::flash()).
		$desk  = in_array( $act, self::DESK_ACTS, true );
		$place = 'todo_shelf' === $act ? 'shelf' : self::place_key( $raw ) . ( 'todo_amount' === $act || ( 'log_late' === $act && ! empty( $raw['key'] ) ) ? '|' . Todo::posted_key( $raw['key'] ?? '' ) : '' );
		$place = 'log_late' !== $act && in_array( $act, Log_Edit::ACTS, true ) ? 'log' : $place; // History: at the top.

		if ( ! is_array( $result ) || ! empty( $result['error'] ) ) {
			$out['status']  = 400;
			$out['message'] = is_array( $result ) ? (string) $result['error'] : __( 'Something went wrong. Please try again.', 'fishotel-misc-plugin' );
			if ( $desk && is_array( $result ) && ! empty( $result['reload'] ) ) {
				$out['reload'] = true; // What the line showed is out of date: the page shows the line as it is now.
				Admin_Workbook::flash( $out['message'], false, null, $place );
			}
			if ( $desk && is_array( $result ) && isset( $result['ask'] ) ) {
				$out['ask'] = (string) $result['ask']; // A question: the same press again goes through (0.46.40).
			}
			return $out;
		}

		$out['status']  = 200;
		$out['ok']      = true;
		$out['message'] = (string) ( $result['message'] ?? __( 'Saved.', 'fishotel-misc-plugin' ) );
		$out['tank']    = (int) ( $result['tank'] ?? 0 );
		if ( isset( $result['line'] ) ) {
			$out['line'] = (string) $result['line']; // The rows of a tank's schedule read, not saved (0.46.41): Temp_Tanks::days_preview().
			$out['fine'] = ! empty( $result['fine'] );
		}
		if ( $desk ) {
			$out['reload'] = true;
			if ( ! empty( $result['url'] ) ) {
				$out['url'] = (string) $result['url']; // Where the desk goes next (0.46.44: back to To do, or the page of the log).
			}
			Admin_Workbook::flash( $out['message'], true, null, $place );
		}

		return $out;
	}

	/**
	 * The To do tab's reading row a desk write is about (pure): "b<building
	 * id>" for a whole system, "t<tank number>" for a temporary tank — the
	 * key the view puts beside the answer kept across the reload.
	 *
	 * @param array $raw scope, building, tank.
	 * @return string
	 */
	public static function place_key( array $raw ) {
		$scope = isset( $raw['scope'] ) && is_scalar( $raw['scope'] ) ? (string) $raw['scope'] : '';
		$field = 'tank' === $scope ? 'tank' : 'building';
		$value = isset( $raw[ $field ] ) && is_scalar( $raw[ $field ] ) && is_numeric( $raw[ $field ] ) ? (int) $raw[ $field ] : 0;
		return ( 'tank' === $scope ? 't' : 'b' ) . $value;
	}

	/**
	 * Whether a copper reading is owed today in a To do block's water (pure;
	 * 0.46.39.1): its list holds a copper test today, ticked or not; its
	 * copper chip is raised (Todo::copper_flag()); its fish are held for
	 * "QT has not started"; or an open red line of that water is about
	 * copper (a missed copper test or copper dose, or the hold); or an open
	 * dose to a level says "test first" / "test again" (its 'level' from
	 * desk_doses(): the dose needs today's reading). On such a
	 * day the reading box is open; on every other day it is folded behind
	 * "Log a copper reading" — the owner: an open box on a day with no test
	 * reads as "it needs a reading".
	 *
	 * @param array $block  A To do block (type, building_id / setup_id, items with their level, flag, held).
	 * @param array $missed Missed::room() (its open items: water, kind).
	 * @return bool
	 */
	public static function reading_owed( array $block, array $missed = array() ) {
		if ( ! empty( $block['flag'] ) || ! empty( $block['held'] ) ) {
			return true;
		}
		foreach ( (array) ( $block['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) && Protocol::is_copper_test( $item ) ) {
				return true;
			}
			// An open dose to a level whose line asks for a test (desk_doses()): "test first" (no reading yet
			// today; "Log this dose" needs one — day 1's copper starts the QT) or "test again" (dosed since it).
			if ( is_array( $item ) && empty( $item['done'] ) && in_array( (string) ( $item['level']['state'] ?? '' ), array( 'test_first', 'dosed' ), true ) ) {
				return true;
			}
		}
		$water = 'temp' === (string) ( $block['type'] ?? '' ) ? 's' . (int) ( $block['setup_id'] ?? 0 ) : 'b' . (int) ( $block['building_id'] ?? 0 );
		foreach ( (array) ( $missed['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) && $water === (string) ( $item['water'] ?? '' ) && in_array( (string) ( $item['kind'] ?? '' ), array( 'copper_test', 'copper_step', 'copper_start' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * AJAX: one temporary-tank or to-do write (request()).
	 */
	public function ajax() {
		$outcome = self::request( new Store(), wp_unslash( $_POST ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in request().
		if ( ! $outcome['ok'] ) {
			wp_send_json_error(
				array(
					'message' => $outcome['message'],
					'reload'  => ! empty( $outcome['reload'] ), // A desk refusal whose line is out of date (0.46.38).
				) + ( isset( $outcome['ask'] ) ? array( 'ask' => $outcome['ask'] ) : array() ),
				$outcome['status']
			);
		}
		wp_send_json_success(
			array(
				'message' => $outcome['message'],
				'tank'    => $outcome['tank'],
			) + ( isset( $outcome['url'] ) ? array( 'url' => $outcome['url'] ) : array() ) + ( isset( $outcome['line'] ) ? array( 'line' => $outcome['line'], 'fine' => $outcome['fine'] ) : array() )
		);
	}

	/* ============================================================== */
	/*  To do at the desk: readings and doses to a level (0.46.38)      */
	/* ============================================================== */

	/**
	 * The desk's own additions to the day's list (the phone's To do is not
	 * touched): per block its reading box — shown when the water takes a
	 * reading: the building's schedule (or a temporary tank's own) names a
	 * medication dosed to a level on any of its days, or a reading was
	 * logged in that water in the last READING_DAYS days — with the last
	 * reading beside it; and per OPEN dose line of a medication dosed to a
	 * level, Dose::level_line() for that water as 'level' (what
	 * line_detail() prints, and what "Log this dose" needs). A DONE line
	 * says what happened and no more (done_words(), round 2 of 0.46.38):
	 * "dosed 34 ml at 16:54" or "ticked done at 16:54, no dose logged".
	 *
	 * @param object     $store     Store (or stand-in): tanks(), building(), and what Dose::waters() reads.
	 * @param array      $list      Front_Desk::todo_screen( Todo::build() ).
	 * @param string     $today     Site date.
	 * @param array      $settings  Settings.
	 * @param array|null $protocols Settings::protocols() (null = read them).
	 * @return array The list; each block with 'reading' (show, scope, building, tank, last), some items with 'level'.
	 */
	public static function desk_doses( $store, array $list, $today, array $settings, $protocols = null ) {
		$protocols = is_array( $protocols ) ? $protocols : Settings::protocols();
		$meds      = Medications::from_settings( $settings );
		$tanks     = (array) $store->tanks();
		$seen      = method_exists( $store, 'room_seen' ) ? $store->room_seen() : null;
		$day       = is_array( $seen ) && (string) $seen['today'] === (string) $today ? (array) $seen['rows'] : null; // The day's log rows: the ones the room was just read from, else read once for every block.
		foreach ( (array) ( $list['blocks'] ?? array() ) as $b => $block ) {
			$temp    = 'temp' === (string) ( $block['type'] ?? '' );
			$tank    = $temp ? self::tank_of( $tanks, (int) ( $block['tank_id'] ?? 0 ) ) : self::water_tank( $tanks, (int) ( $block['building_id'] ?? 0 ) );
			$copper  = isset( $block['copper'] ) && is_array( $block['copper'] ) ? $block['copper'] : array();
			$reading = array(
				'show'     => false,
				'scope'    => $temp ? 'tank' : 'system',
				'building' => (int) ( $block['building_id'] ?? 0 ),
				'tank'     => $temp ? (int) ( $block['number'] ?? 0 ) : 0,
				'last'     => self::last_reading_text( $copper ),
			);
			if ( ! $tank ) {
				$list['blocks'][ $b ]['reading'] = $reading;
				continue;
			}
			$steps           = $temp ? ( isset( $tank['setup']['steps'] ) && is_array( $tank['setup']['steps'] ) ? $tank['setup']['steps'] : array() ) : Protocol::steps_for( (array) $store->building( (int) $block['building_id'] ), $protocols );
			$reading['show'] = self::names_level( $steps, $meds, $temp ? '' : (string) ( $block['area'] ?? '' ) ) || self::read_lately( $copper, $today );
			$list['blocks'][ $b ]['reading'] = $reading;

			$water = null;
			$rows  = null;
			foreach ( (array) ( $block['items'] ?? array() ) as $i => $item ) {
				$label = (string) ( $item['label'] ?? '' );
				if ( 'dose' !== (string) ( $item['kind'] ?? '' ) ) {
					continue;
				}
				if ( self::per_gallon( $label, $meds ) ) {
					// Dosed per gallon (0.46.40): an open line gets its amount box, a dosed one says what went in.
					if ( null === $rows ) {
						$rows = self::water_rows( $store, $tanks, $tank, $temp, $today, $day );
					}
					$list['blocks'][ $b ]['items'][ $i ] = self::amount_line( $item, (float) ( $block['gallons'] ?? 0 ), $rows, $today, $meds );
					continue;
				}
				if ( Todo::combo( $label ) ) {
					continue;
				}
				$medication = Medications::get( (string) Medications::key_for( $label, $meds ), $meds );
				if ( ! $medication || 'to_level' !== (string) $medication['mode'] ) {
					continue;
				}
				if ( ! empty( $item['done'] ) ) {
					// A done line says what happened and no more (0.46.38): a newer reading is in the reading row.
					if ( null === $rows ) {
						$rows = self::water_rows( $store, $tanks, $tank, $temp, $today, $day );
					}
					$words = self::done_words( $rows, $medication, (string) ( $item['key'] ?? '' ), $meds );
					if ( '' !== $words ) {
						$list['blocks'][ $b ]['items'][ $i ]['level'] = array(
							'state'      => 'done',
							'words'      => $words,
							'medication' => (string) $medication['key'],
						);
					}
					continue;
				}
				if ( null === $water ) {
					$waters = Dose::waters( $store, $tank, $today, $settings, $protocols );
					$water  = $waters[ $temp ? 'tank' : 'system' ];
				}
				$line = Dose::level_line( $medication, $water, Dose::step_level( $label ), $settings, $meds );
				if ( '' !== $line['words'] ) {
					$line['medication']                      = (string) $medication['key'];
					$list['blocks'][ $b ]['items'][ $i ]['level'] = $line;
				}
			}
		}
		return $list;
	}

	/**
	 * The day's log rows of a block's water: every row of the building and
	 * its tanks (Todo::pool()), or a temporary tank's rows of its setup.
	 *
	 * @param object  $store Store (or stand-in): day_logs().
	 * @param array[] $tanks Every tank.
	 * @param array   $tank  The tank the water is read through.
	 * @param bool    $temp  Whether it is a temporary tank's own water.
	 * @param string  $today Site date.
	 * @param array[]|null $day The day's rows as read before (null = read them, and hand them back).
	 * @return array[]
	 */
	private static function water_rows( $store, array $tanks, array $tank, $temp, $today, &$day = null ) {
		if ( null === $day ) {
			$day = (array) $store->day_logs( $today );
		}
		$rows = $day;
		if ( $temp ) {
			return Todo::setup_rows( $rows, (int) $tank['id'], (int) ( $tank['setup']['id'] ?? 0 ) );
		}
		$building = (int) ( $tank['building_id'] ?? 0 );
		$ids      = array();
		foreach ( $tanks as $one ) {
			if ( (int) ( $one['building_id'] ?? 0 ) === $building ) {
				$ids[] = (int) $one['id'];
			}
		}
		return Todo::pool( $rows, $building, $ids );
	}

	/**
	 * The tank a building's water is read and dosed through (pure): its
	 * first tank in rack order that is not offline. Any tank of a building
	 * reads the whole system (Dose::waters()).
	 *
	 * @param array[] $tanks       Every tank.
	 * @param int     $building_id Building id.
	 * @return array|null
	 */
	public static function water_tank( array $tanks, $building_id ) {
		foreach ( $tanks as $tank ) {
			if ( (int) ( $tank['building_id'] ?? 0 ) === (int) $building_id && (int) $building_id > 0 && 'offline' !== (string) ( $tank['status'] ?? 'active' ) && ! Layout::is_slot( $tank ) ) {
				return $tank;
			}
		}
		return null;
	}

	/**
	 * One tank by id among tanks (pure), or null.
	 *
	 * @param array[] $tanks Tanks.
	 * @param int     $id    Tank id.
	 * @return array|null
	 */
	private static function tank_of( array $tanks, $id ) {
		foreach ( $tanks as $tank ) {
			if ( (int) ( $tank['id'] ?? 0 ) === (int) $id ) {
				return $tank;
			}
		}
		return null;
	}

	/**
	 * Whether a schedule names a medication dosed to a level on any of its
	 * days, in the building's area (pure): the copper steps of a schedule
	 * are for the Spa ("where"), so a Clean Room building on the same
	 * schedule takes no reading by them.
	 *
	 * @param array[] $steps The schedule's steps.
	 * @param array   $meds  key => medication.
	 * @param string  $area  The building's area ('' = a temporary tank: every step applies).
	 * @return bool
	 */
	public static function names_level( array $steps, array $meds, $area = '' ) {
		foreach ( $steps as $step ) {
			if ( 'dose' !== (string) ( $step['kind'] ?? '' ) || ! Protocol::applies( $step, $area ) ) {
				continue;
			}
			$parts = Todo::combo( (string) ( $step['label'] ?? '' ) );
			foreach ( $parts ? $parts : array( (string) ( $step['label'] ?? '' ) ) as $part ) {
				$medication = Medications::get( (string) Medications::key_for( $part, $meds ), $meds );
				if ( $medication && 'to_level' === (string) $medication['mode'] && empty( $medication['retired'] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Whether a water's last reading is from the last READING_DAYS days (pure).
	 *
	 * @param array  $copper Todo::system_copper(): value, logged_at.
	 * @param string $today  Site date.
	 * @return bool
	 */
	public static function read_lately( array $copper, $today ) {
		if ( null === ( $copper['value'] ?? null ) || '' === (string) ( $copper['logged_at'] ?? '' ) ) {
			return false;
		}
		$day = Replay::day_number( Replay::event_date( (string) $copper['logged_at'], Clean_Room::timezone() ), (string) $today );
		return null !== $day && $day - 1 <= self::READING_DAYS;
	}

	/**
	 * "last 1.76 on 12-15-26 at 08:02" / "no reading yet" (the site's clock).
	 *
	 * @param array $copper Todo::system_copper(): value, logged_at.
	 * @return string
	 */
	public static function last_reading_text( array $copper ) {
		if ( null === ( $copper['value'] ?? null ) || '' === (string) ( $copper['logged_at'] ?? '' ) ) {
			return __( 'no reading yet', 'fishotel-misc-plugin' );
		}
		$value = rtrim( rtrim( number_format( (float) $copper['value'], 2, '.', '' ), '0' ), '.' );
		/* translators: 1: reading, 2: date, 3: clock time */
		return sprintf( __( 'last %1$s on %2$s at %3$s', 'fishotel-misc-plugin' ), $value, \FisHotel\Misc\Dates::us( Replay::event_date( (string) $copper['logged_at'], Clean_Room::timezone() ) ), Dose::site_clock( (string) $copper['logged_at'] ) );
	}

	/**
	 * Where a desk write on To do goes: a building (the whole system: it
	 * must be in the layout, active, and share its water) or a temporary
	 * tank that is set up (its own water).
	 *
	 * @param object $store Store (or stand-in).
	 * @param array  $raw   scope (system|tank), building (id), tank (number).
	 * @return array{building: array|null, tank: array|null}|array{error: string}
	 */
	public static function desk_place( $store, array $raw ) {
		$scope = isset( $raw['scope'] ) && is_scalar( $raw['scope'] ) ? sanitize_key( (string) $raw['scope'] ) : '';
		if ( 'tank' === $scope ) {
			$tank = $store->tank_by_number( isset( $raw['tank'] ) && is_scalar( $raw['tank'] ) && is_numeric( $raw['tank'] ) ? (int) $raw['tank'] : 0 );
			if ( ! $tank || 'offline' === (string) ( $tank['status'] ?? '' ) ) {
				return array( 'error' => __( 'That tank is not in the layout.', 'fishotel-misc-plugin' ) );
			}
			if ( ! Layout::is_slot( $tank ) || empty( $tank['setup'] ) ) {
				return array( 'error' => __( 'Only a temporary tank that is set up is its own water. A rack tank shares its building\'s water.', 'fishotel-misc-plugin' ) );
			}
			return array(
				'building' => null,
				'tank'     => $tank,
			);
		}
		$building = $store->building( isset( $raw['building'] ) && is_scalar( $raw['building'] ) && is_numeric( $raw['building'] ) ? (int) $raw['building'] : 0 );
		if ( ! $building || 'active' !== (string) $building['status'] ) {
			return array( 'error' => __( 'That building is not in the layout.', 'fishotel-misc-plugin' ) );
		}
		if ( Layout::is_own_water( $building ) ) {
			return array( 'error' => __( 'A temporary tank is its own water — use that tank\'s own line.', 'fishotel-misc-plugin' ) );
		}
		return array(
			'building' => $building,
			'tank'     => self::water_tank( (array) $store->tanks(), (int) $building['id'] ),
		);
	}

	/**
	 * The desk's reading box (act todo_reading): a copper reading in a
	 * block's water, any day — the phone's own write
	 * (Front_Desk::log_copper()), on the building (every tank of it reads
	 * it) or on the temporary tank. The capability and the nonce were
	 * checked by request().
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw scope, building, tank, value.
	 * @return array message, event_ids — or error.
	 */
	public static function desk_reading( array $ctx, array $raw ) {
		$place = self::desk_place( $ctx['store'], $raw );
		if ( ! empty( $place['error'] ) ) {
			return array( 'error' => $place['error'] );
		}
		$where = $place['building'] ? array( 'building' => $place['building'] ) : array( 'tank' => $place['tank'] );
		return Front_Desk::log_copper( $ctx['store'], $where, $raw, (array) $ctx['base'], (array) $ctx['settings'] );
	}

	/**
	 * "Log this dose" on a due line of a medication dosed to a level (act
	 * todo_dose): exactly what the phone's Dose sheet Save writes for that
	 * water, medication, step and today's reading (Front_Desk::save_dose():
	 * the dose with its working as the note, the step ticked by it, the
	 * same refusal when a dose of it was logged in that water after the
	 * page was drawn — `seen`). The amount is worked out here again from
	 * the stored reading (Dose::level_line()); nothing the page posts but
	 * the place, the step and `seen` is read as a value. What the line
	 * showed (shown_*) is only compared: when the answer here differs — a
	 * reading, the gallons, the rate or the schedule changed since the
	 * page was drawn — or the post does not say (a page drawn before),
	 * nothing is written and the page is told to reload (`reload`).
	 * Refused when there is nothing to add, no reading today, or the step
	 * is not due there.
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw scope, building, tank, label, seen.
	 * @return array message, event_ids — or error.
	 */
	public static function desk_dose( array $ctx, array $raw ) {
		$store    = $ctx['store'];
		$settings = (array) $ctx['settings'];
		$place    = self::desk_place( $store, $raw );
		if ( ! empty( $place['error'] ) ) {
			return array( 'error' => $place['error'] );
		}
		$tank = $place['tank'];
		if ( ! $tank ) {
			return array( 'error' => __( 'That building has no tanks.', 'fishotel-misc-plugin' ) );
		}
		$whole      = null !== $place['building'];
		$label      = isset( $raw['label'] ) && is_scalar( $raw['label'] ) ? substr( str_replace( '&lt;', '<', sanitize_text_field( (string) $raw['label'] ) ), 0, 80 ) : '';
		$meds       = Medications::from_settings( $settings );
		$medication = '' !== $label && ! Todo::combo( $label ) ? Medications::get( (string) Medications::key_for( $label, $meds ), $meds ) : null;
		$not_due    = array( 'error' => __( 'That dose is not due in this water today.', 'fishotel-misc-plugin' ) );
		if ( ! $medication || 'to_level' !== (string) $medication['mode'] || ! empty( $medication['retired'] ) ) {
			return $not_due;
		}

		$waters = Dose::waters( $store, $tank, (string) $ctx['today'], $settings );
		$water  = $waters[ $whole ? 'system' : 'tank' ];
		$due    = false;
		foreach ( (array) $water['items'] as $item ) {
			if ( Protocol::tick_key( (string) $item['label'] ) === Protocol::tick_key( $label ) ) {
				$due = true;
				break;
			}
		}
		$shown = self::posted_shown( $raw );
		if ( ! $due ) {
			// The schedule was edited since the page was drawn: another level of it is due now (0.46.38).
			foreach ( null !== $shown ? (array) $water['items'] : array() as $item ) {
				$other = (string) $item['label'];
				if ( Todo::combo( $other ) || null === Dose::step_level( $other ) || (string) Medications::key_for( $other, $meds ) !== (string) $medication['key'] ) {
					continue;
				}
				$now_line = Dose::level_line( $medication, $water, Dose::step_level( $other ), $settings, $meds );
				return array(
					'error'  => self::changed_sentence( $now_line, $shown, $water, $medication, $other, $label ),
					'reload' => true,
				);
			}
			return $not_due;
		}

		$line = Dose::level_line( $medication, $water, Dose::step_level( $label ), $settings, $meds );
		$seen = isset( $raw['seen'] ) && is_scalar( $raw['seen'] ) ? (string) $raw['seen'] : '';
		if ( 'add' !== $line['state'] ) {
			$newer = Dose::newer_dose( $water, (string) $medication['key'], $seen );
			if ( $newer ) {
				/* translators: 1: the dose as it was logged, 2: clock time */
				return array( 'error' => sprintf( __( '%1$s was logged in this water at %2$s, after this sheet was opened. Check it — saving again logs another dose.', 'fishotel-misc-plugin' ), $newer['text'], $newer['at'] ) );
			}
			if ( 'at_target' === $line['state'] ) {
				/* translators: 1: the reading, 2: the level */
				return array( 'error' => sprintf( __( 'Nothing to add: the reading %1$s is at or above %2$s.', 'fishotel-misc-plugin' ), Dose::level_text( (float) $line['now'] ), Dose::level_text( (float) $line['target'] ) ) );
			}
			if ( 'dosed' === $line['state'] ) {
				return array( 'error' => __( 'Dosed since the reading — test again before adding more.', 'fishotel-misc-plugin' ) );
			}
			if ( 'test_first' === $line['state'] ) {
				return array( 'error' => __( 'No reading today in this water — log a reading first.', 'fishotel-misc-plugin' ) );
			}
			return array( 'error' => __( 'The amount cannot be worked out for this water: its gallons or the medication\'s rate are not known.', 'fishotel-misc-plugin' ) );
		}

		// Only what the line showed is logged (0.46.38): the page posts what it showed, and the server — which
		// works every number out itself and never logs a posted one — compares. A reading, the gallons, the
		// rate or the schedule changed since the page was drawn: nothing is written, the page is reloaded.
		if ( null === $shown ) {
			return array(
				'error'  => __( 'This page is out of date. It was reloaded: check the amount and press again.', 'fishotel-misc-plugin' ),
				'reload' => true,
			);
		}
		if ( self::shown_fields( $line ) !== $shown ) {
			return array(
				'error'  => self::changed_sentence( $line, $shown, $water, $medication ),
				'reload' => true,
			);
		}

		// What the Dose sheet's Save posts for this sum. The level is the schedule's, never typed: no
		// "far above the target" question (`sure`).
		return Front_Desk::save_dose(
			array_merge( $ctx, array( 'tank' => $tank ) ),
			array(
				'medication' => (string) $medication['key'],
				'whole'      => $whole ? '1' : '0',
				'amount'     => (string) $line['amount'],
				'unit'       => (string) $line['unit'],
				'calc'       => '1',
				'now'        => (string) $line['now'],
				'target'     => (string) $line['target'],
				'seen'       => $seen,
				'sure'       => '1',
			)
		);
	}

	/**
	 * What a "Log this dose" line shows, as text (pure; 0.46.38): the
	 * amount with its unit, the reading, the level and the gallons — what
	 * the button carries (data-shown-*) and posts back, and what desk_dose()
	 * compares with its own answer. '' for a part the line does not show.
	 *
	 * @param array $level Dose::level_line().
	 * @return array{shown_dose: string, shown_now: string, shown_target: string, shown_gallons: string}
	 */
	public static function shown_fields( array $level ) {
		return array(
			'shown_dose'    => null !== ( $level['amount'] ?? null ) ? Dose::amount_text( (float) $level['amount'], (string) ( $level['unit'] ?? '' ) ) : '',
			'shown_now'     => null !== ( $level['now'] ?? null ) ? Dose::level_text( (float) $level['now'] ) : '',
			'shown_target'  => null !== ( $level['target'] ?? null ) ? Dose::level_text( (float) $level['target'] ) : '',
			'shown_gallons' => Dose::num( (float) ( $level['gallons'] ?? 0 ), 2 ),
		);
	}

	/**
	 * What a "Log this dose" post says its line showed (shown_fields()'s
	 * four), or null when one is missing (a page drawn before 0.46.38).
	 * Text to compare, never a value to log.
	 *
	 * @param array $raw The post.
	 * @return array|null
	 */
	private static function posted_shown( array $raw ) {
		$out = array();
		foreach ( array( 'shown_dose', 'shown_now', 'shown_target', 'shown_gallons' ) as $field ) {
			if ( ! isset( $raw[ $field ] ) || ! is_scalar( $raw[ $field ] ) ) {
				return null;
			}
			$out[ $field ] = trim( sanitize_text_field( (string) $raw[ $field ] ) );
		}
		return $out;
	}

	/**
	 * The one sentence a "Log this dose" refusal says when the line is out
	 * of date (0.46.38): what changed — the schedule's step, the reading
	 * (with its time), the level, the gallons, else the rate — and what the
	 * amount is now beside what the page showed.
	 *
	 * @param array  $line       Dose::level_line() now.
	 * @param array  $shown      posted_shown().
	 * @param array  $water      The water (reading: at).
	 * @param array  $medication The medication.
	 * @param string $label_now  The step due now when the schedule changed ('' = the same step).
	 * @param string $label_was  The step the page showed.
	 * @return string
	 */
	private static function changed_sentence( array $line, array $shown, array $water, array $medication, $label_now = '', $label_was = '' ) {
		$own = self::shown_fields( $line );
		if ( '' !== (string) $label_now ) {
			/* translators: %s: the step as the schedule says it now */
			$first = sprintf( __( 'The schedule now says %s', 'fishotel-misc-plugin' ), $label_now );
		} elseif ( $own['shown_now'] !== $shown['shown_now'] && '' !== $own['shown_now'] ) {
			/* translators: 1: the reading, 2: clock time */
			$first = sprintf( __( 'The reading is now %1$s (logged at %2$s)', 'fishotel-misc-plugin' ), $own['shown_now'], (string) ( $water['reading']['at'] ?? '' ) );
		} elseif ( $own['shown_target'] !== $shown['shown_target'] && '' !== $own['shown_target'] ) {
			/* translators: %s: the level */
			$first = sprintf( __( 'The level to bring it to is now %s', 'fishotel-misc-plugin' ), $own['shown_target'] );
		} elseif ( $own['shown_gallons'] !== $shown['shown_gallons'] ) {
			/* translators: %s: "180 gal" */
			$first = sprintf( __( 'The water is now %s', 'fishotel-misc-plugin' ), Dose::gallons_text( (float) ( $line['gallons'] ?? 0 ) ) );
		} else {
			/* translators: %s: medication */
			$first = sprintf( __( 'The rate of %s was changed', 'fishotel-misc-plugin' ), (string) ( $medication['label'] ?? '' ) );
		}
		if ( 'add' !== (string) ( $line['state'] ?? '' ) || '' === $own['shown_dose'] ) {
			/* translators: 1: what changed, 2: the step the page showed */
			return sprintf( __( '%1$s, not %2$s. Check the line and press again.', 'fishotel-misc-plugin' ), $first, '' !== (string) $label_was ? $label_was : $shown['shown_dose'] );
		}
		if ( $own['shown_dose'] === $shown['shown_dose'] ) {
			/* translators: 1: what changed, 2: amount with unit */
			return sprintf( __( '%1$s: the amount is still %2$s. Check it and press again.', 'fishotel-misc-plugin' ), $first, $own['shown_dose'] );
		}
		/* translators: 1: what changed, 2: the amount now, 3: the amount the page showed */
		return sprintf( __( '%1$s, so the amount is %2$s, not the %3$s this page showed. Check it and press again.', 'fishotel-misc-plugin' ), $first, $own['shown_dose'], $shown['shown_dose'] );
	}

	/**
	 * What a DONE dose line of a medication dosed to a level says on the
	 * desk (pure; 0.46.38): what happened and no more. The latest dose of
	 * it logged in that water today: "dosed 34 ml at 16:54"; else a tick of
	 * the line (a row with no amount): "ticked done at 16:54, no dose
	 * logged"; else ''. A tick is not a dose.
	 *
	 * @param array[] $rows       The water's log rows of the day.
	 * @param array   $medication The medication.
	 * @param string  $key        The line's tick key.
	 * @param array   $meds       key => medication.
	 * @return string
	 */
	public static function done_words( array $rows, array $medication, $key, array $meds ) {
		$dosed = self::dosed_words( $rows, $medication, $meds );
		$tick  = null;
		foreach ( $rows as $row ) {
			if ( 'dose' !== (string) ( $row['kind'] ?? '' ) ) {
				continue;
			}
			$at = (string) ( $row['logged_at'] ?? '' );
			if ( ! isset( $row['value'] ) && Todo::ticked( (string) $key, array( $row ) ) && ( null === $tick || strcmp( $at, $tick ) >= 0 ) ) {
				$tick = $at;
			}
		}
		if ( '' !== $dosed ) {
			return $dosed;
		}
		if ( null !== $tick ) {
			/* translators: %s: clock time */
			return sprintf( __( 'ticked done at %s, no dose logged', 'fishotel-misc-plugin' ), Dose::site_clock( $tick ) );
		}
		return '';
	}

	/**
	 * "dosed 34 ml at 16:54": the latest dose of a medication logged with an
	 * amount in a water's rows of the day (pure) — '' when there is none (a
	 * tick is not a dose).
	 *
	 * @param array[] $rows       The water's log rows of the day.
	 * @param array   $medication The medication.
	 * @param array   $meds       key => medication.
	 * @return string
	 */
	public static function dosed_words( array $rows, array $medication, array $meds ) {
		$dose = null;
		foreach ( $rows as $row ) {
			if ( 'dose' !== (string) ( $row['kind'] ?? '' ) || ! isset( $row['value'] ) || ! is_numeric( $row['value'] ) ) {
				continue;
			}
			$at   = (string) ( $row['logged_at'] ?? '' );
			$note = trim( Import::strip_marker( (string) ( $row['note'] ?? '' ) ) );
			if ( (string) Medications::key_for( $note, $meds ) === (string) $medication['key'] && ( null === $dose || strcmp( $at, $dose['at'] ) >= 0 ) ) {
				$dose = array(
					'at'   => $at,
					'note' => $note,
				);
			}
		}
		if ( null === $dose ) {
			return '';
		}
		$text  = explode( ' · ', $dose['note'], 2 )[0];
		$label = (string) ( $medication['label'] ?? '' );
		if ( '' !== $label && 0 === strpos( $text, $label . ' ' ) ) {
			$text = substr( $text, strlen( $label ) + 1 ); // The line names the medication already.
		}
		/* translators: 1: the dose as it was logged ("34 ml"), 2: clock time */
		return sprintf( __( 'dosed %1$s at %2$s', 'fishotel-misc-plugin' ), $text, Dose::site_clock( $dose['at'] ) );
	}

	/* ============================================================== */
	/*  The amount on a dose line (0.46.40)                            */
	/* ============================================================== */

	/**
	 * The medications of a dose step that are dosed per gallon (pure): key =>
	 * the part of the label that names it. Not a retired one, not one dosed to
	 * a level or typed.
	 *
	 * @param string $label Step label.
	 * @param array  $meds  key => medication.
	 * @return array<string, string>
	 */
	public static function per_gallon( $label, array $meds ) {
		$out = array();
		foreach ( Shelf::step_meds( $label, $meds ) as $med => $part ) {
			if ( 'per_gallon' === (string) $meds[ $med ]['mode'] && empty( $meds[ $med ]['retired'] ) ) {
				$out[ (string) $med ] = $part;
			}
		}
		return $out;
	}

	/**
	 * What a per-gallon dose line suggests for one medication in a water
	 * (pure): the line's own sum (Dose::step_dose()) as the text of the box.
	 * With the gallons not known the box is empty, in the unit an amount is
	 * typed in; null when the step's rate is in a unit the medication does not
	 * convert to (the line shows its own words, and no box).
	 *
	 * @param string $part       The part of the step that names it.
	 * @param array  $medication The medication.
	 * @param float  $gallons    The water.
	 * @param array  $meds       key => medication.
	 * @return array{amount: string, unit: string, rate: float, exact: float}|null exact = the sum before it is rounded for
	 *         the box, in the box's unit (0 = the gallons are not known).
	 */
	public static function suggestion( $part, array $medication, $gallons, array $meds ) {
		$step = Dose::step_dose( $part, $gallons, $meds );
		if ( null === $step['rate'] || (string) $step['unit'] !== (string) $medication['unit'] || ! is_array( $step['plan'] ) ) {
			return null;
		}
		$ok   = 'ok' === (string) $step['plan']['state'];
		$unit = $ok ? (string) $step['plan']['unit'] : Shelf::typed_unit( (string) $medication['unit'] );
		return array(
			'amount' => $ok ? Dose::num( (float) $step['plan']['amount'], 4 ) : '',
			'unit'   => $unit,
			'rate'   => (float) $step['rate'],
			'exact'  => $ok ? (float) Dose::convert( (float) $gallons * (float) $step['rate'] / (float) $step['per'], (string) $step['unit'], $unit ) : 0.0,
		);
	}

	/**
	 * A per-gallon dose line as the desk shows it (pure). Open: 'amounts' —
	 * one box per medication whose amount the line tells and that was not
	 * dosed today yet (med, name, amount, unit, seen = its latest dose in
	 * that water the page knows of). Done by a logged dose: 'level' with what
	 * went in ("dosed 7 g at 16:54"), as a line dosed to a level says it. A
	 * line ticked done, and any line with nothing to fill in, is as it was.
	 *
	 * @param array   $item    A Todo item.
	 * @param float   $gallons The water.
	 * @param array[] $rows    The water's rows of today.
	 * @param string  $today   Site date.
	 * @param array   $meds    key => medication.
	 * @return array The item.
	 */
	public static function amount_line( array $item, $gallons, array $rows, $today, array $meds ) {
		$label = (string) $item['label'];
		$combo = (bool) Todo::combo( $label );
		$parts = self::per_gallon( $label, $meds );
		$said  = array();
		foreach ( $parts as $med => $part ) {
			$words = self::dosed_words( $rows, $meds[ $med ], $meds );
			if ( '' !== $words ) {
				$said[ $med ] = $combo ? $meds[ $med ]['label'] . ': ' . $words : $words;
			}
		}
		if ( ! empty( $item['done'] ) ) {
			if ( $said ) {
				$item['level'] = array(
					'state' => 'done',
					'words' => implode( '; ', $said ),
				);
			}
			return $item;
		}
		$doses = Dose::doses_today( $rows, $today, $meds );
		$boxes = array();
		foreach ( $parts as $med => $part ) {
			$box = isset( $said[ $med ] ) ? null : self::suggestion( $part, $meds[ $med ], $gallons, $meds );
			if ( null !== $box ) {
				$boxes[] = array(
					'med'    => (string) $med,
					'name'   => $combo ? (string) $meds[ $med ]['label'] : '',
					'amount' => $box['amount'],
					'unit'   => $box['unit'],
					'seen'   => (string) ( $doses[ $med ]['logged_at'] ?? '' ),
				);
			}
		}
		if ( $boxes ) {
			$item['amounts'] = $boxes;
			$item['given']   = implode( '; ', $said ); // A line of several: what went in already.
		}
		return $item;
	}

	/**
	 * "Log dose" on a per-gallon dose line, or Done with another amount in
	 * the box (act todo_amount; 0.46.40): each medication's typed amount
	 * logged exactly as the phone's Dose sheet Save logs it for that water
	 * and rate (Front_Desk::save_dose(): the same checks, the same row with
	 * its working, the same refusal when a dose of it was logged after the
	 * page was drawn). A line of several medications is written whole or not
	 * at all; one of them that has no box (its amount is not known here) is
	 * then ticked with the line, so the line is done.
	 *
	 * Worked out again before anything is written: the line must be due and
	 * open, and what it suggested must be what the page showed — else nothing
	 * is written and the page is reloaded. An amount far from the suggestion
	 * (far_off()) is asked about once (`ask`; the same amounts posted again as
	 * `sure` go through).
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw scope, building, tank, key, label, amounts[med], shown[med] ("5.1 g"), seen[med], sure.
	 * @return array message — or error (reload, ask).
	 */
	public static function desk_amount( array $ctx, array $raw ) {
		$store = $ctx['store'];
		$lock  = method_exists( $store, 'lock' ) ? $store->lock( self::DOSE_LOCK ) : null;
		if ( false === $lock ) {
			return array(
				'error'  => __( 'Another press on a dose is being saved. Look at the line, then press again if it is still open.', 'fishotel-misc-plugin' ),
				'reload' => true,
			);
		}
		try {
			return self::desk_amount_now( $ctx, $raw );
		} finally {
			if ( true === $lock ) {
				$store->unlock( self::DOSE_LOCK );
			}
		}
	}

	/**
	 * desk_amount() with the lock held.
	 *
	 * @param array $ctx store, settings, today, base.
	 * @param array $raw The post.
	 * @return array
	 */
	private static function desk_amount_now( array $ctx, array $raw ) {
		$store    = $ctx['store'];
		$settings = (array) $ctx['settings'];
		$place    = self::desk_place( $store, $raw );
		if ( ! empty( $place['error'] ) ) {
			return array( 'error' => $place['error'] );
		}
		$tank = $place['tank'];
		if ( ! $tank ) {
			return array( 'error' => __( 'That building has no tanks.', 'fishotel-misc-plugin' ) );
		}
		$whole = null !== $place['building'];
		$meds  = Medications::from_settings( $settings );
		$key   = Todo::posted_key( $raw['key'] ?? '' );
		$water = Dose::waters( $store, $tank, (string) $ctx['today'], $settings )[ $whole ? 'system' : 'tank' ];
		$label = '';
		foreach ( (array) $water['items'] as $due ) {
			if ( Protocol::tick_key( (string) $due['label'] ) === Todo::key_label( $key ) ) {
				$label = (string) $due['label'];
				break;
			}
		}
		if ( '' === $label ) {
			return array(
				'error'  => __( 'That dose is not due in this water today.', 'fishotel-misc-plugin' ),
				'reload' => true,
			);
		}
		$rows = self::water_rows( $store, (array) $store->tanks(), $tank, ! $whole, (string) $ctx['today'] );
		foreach ( $rows as $row ) {
			if ( Todo::ticked( Protocol::tick_key( $label ), array( $row ) ) ) {
				return array(
					/* translators: 1: the step, 2: clock time */
					'error'  => sprintf( __( '%1$s was ticked done at %2$s, after this page was opened. Nothing was logged.', 'fishotel-misc-plugin' ), $label, Dose::site_clock( (string) $row['logged_at'] ) ),
					'reload' => true,
				);
			}
		}

		$get   = static function ( $field, $med ) use ( $raw ) {
			return isset( $raw[ $field ] ) && is_array( $raw[ $field ] ) && isset( $raw[ $field ][ $med ] ) && is_scalar( $raw[ $field ][ $med ] ) ? trim( sanitize_text_field( (string) $raw[ $field ][ $med ] ) ) : null;
		};
		$combo = Todo::combo( $label );
		$saves = array();
		$asks  = array();
		$sure  = array();
		foreach ( self::per_gallon( $label, $meds ) as $med => $part ) {
			$typed = $get( 'amounts', $med );
			$box   = self::suggestion( $part, $meds[ $med ], (float) $water['gallons'], $meds );
			if ( null === $typed || null === $box ) {
				continue; // It had no box on the page (dosed already, or an amount nobody can tell).
			}
			$name  = (string) $meds[ $med ]['label'];
			$shown = $get( 'shown', $med );
			$now   = trim( $box['amount'] . ' ' . $box['unit'] );
			if ( null === $shown || $shown !== $now ) {
				return array(
					'error'  => '' === $box['amount'] || null === $shown
						? __( 'This page is out of date. It was reloaded: check the amount and press again.', 'fishotel-misc-plugin' )
						/* translators: 1: medication, 2: amount now, 3: amount the page showed, 4: what was typed */
						: sprintf( __( 'The suggested amount of %1$s is %2$s now, not the %3$s this page showed. You had %4$s in the box; nothing was logged. Check it and press again.', 'fishotel-misc-plugin' ), $name, $now, $shown, '' !== $typed ? $typed . ' ' . $box['unit'] : '—' ),
					'reload' => true,
				);
			}
			$named = ''; // The named dose that stands at this rate ("Loading"), as the sheet picks it: its name is in the row's working.
			foreach ( (array) $meds[ $med ]['doses'] as $dose ) {
				if ( '' === $named && abs( (float) $dose['rate'] - $box['rate'] ) < 1e-6 ) {
					$named = (string) $dose['label'];
				}
			}
			$save = array(
				'medication' => (string) $med,
				'whole'      => $whole ? '1' : '0',
				'amount'     => $typed,
				'unit'       => $box['unit'],
				'seen'       => (string) $get( 'seen', $med ),
			) + ( '' !== $box['amount'] ? array(
				'calc'       => '1',
				'rate'       => (string) $box['rate'],
				'dose_label' => $named,
			) : array() );
			$newer = Dose::newer_dose( $water, (string) $med, $save['seen'] );
			if ( $newer ) {
				return array(
					/* translators: 1: the dose as it was logged, 2: clock time */
					'error'  => sprintf( __( '%1$s was logged in this water at %2$s, after this page was opened. Nothing was logged now.', 'fishotel-misc-plugin' ), $newer['text'], $newer['at'] ),
					'reload' => true,
				);
			}
			// Everything a Save checks, before the first row is written.
			$checked = Front_Desk::save_dose( array_merge( $ctx, array( 'tank' => $tank, 'check' => true ) ), $save );
			if ( ! empty( $checked['error'] ) ) {
				return array( 'error' => ( $combo ? $name . ': ' : '' ) . $checked['error'] );
			}
			$sure[] = (string) $med . '=' . round( (float) $typed, 2 );
			$far    = '' !== $box['amount'] && abs( (float) $typed - (float) $box['amount'] ) > 1e-9 ? self::far_off( (float) $typed, $box['exact'], $now ) : ''; // The box as it was filled is never a slip.
			if ( '' !== $far ) {
				$asks[] = $combo ? $name . ': ' . $far : $far;
			}
			$saves[] = $save;
		}
		if ( ! $saves ) {
			return array(
				'error'  => __( 'This page is out of date. It was reloaded: check the amount and press again.', 'fishotel-misc-plugin' ),
				'reload' => true,
			);
		}
		$sure = implode( ',', $sure );
		if ( $asks && ( ! isset( $raw['sure'] ) || ! is_scalar( $raw['sure'] ) || (string) $raw['sure'] !== $sure ) ) {
			return array(
				'error' => implode( ' ', $asks ) . ' ' . __( 'Press Log dose again if it is right.', 'fishotel-misc-plugin' ),
				'ask'   => $sure,
			);
		}

		$said  = array();
		$wrong = '';
		$tick  = 0;
		$write = static function () use ( $ctx, $tank, $store, $whole, $saves, $combo, $label, $rows, &$said, &$wrong, &$tick ) {
			foreach ( $saves as $save ) {
				$done = Front_Desk::save_dose( array_merge( $ctx, array( 'tank' => $tank ) ), $save );
				if ( ! empty( $done['error'] ) ) {
					$wrong = (string) $done['error'];
					return false;
				}
				$said[] = (string) $done['message'];
			}
			if ( $combo && count( $saves ) < count( $combo ) ) {
				$rows = array_merge( $rows, array_map( static function ( $save ) {
					return array(
						'kind' => 'dose',
						'note' => Medications::label( $save['medication'], Medications::current() ),
					);
				}, $saves ) );
				foreach ( $combo as $part ) {
					if ( ! Todo::part_dosed( $part, $rows ) ) {
						// A medication of the line whose amount nobody can tell here: ticked with the line.
						$log  = array_merge( (array) $ctx['base'], array( 'kind' => 'dose', 'note' => Protocol::tick_key( $label ) ) );
						$tick = (int) ( $whole ? $store->log_building( (int) $tank['building_id'], $log ) : $store->log_tank( (int) $tank['id'], $log ) );
						return $tick > 0;
					}
				}
			}
			return true;
		};
		if ( ! ( 1 === count( $saves ) && ! $combo ? $write() : $store->all_or_none( $write ) ) ) {
			return array( 'error' => '' !== $wrong ? $wrong : __( 'The dose could not be saved.', 'fishotel-misc-plugin' ) );
		}
		if ( $tick > 0 ) {
			Shelf_Book::ticked( $store, $tick, 'dose', Protocol::tick_key( $label ), $whole ? (int) $tank['building_id'] : 0, $whole ? 0 : (int) $tank['id'] );
		}
		return array(
			'message'   => implode( '; ', $said ),
			'event_ids' => array(),
		);
	}

	/**
	 * What is asked about an amount far from the suggestion (pure): more than
	 * SLIP_OVER times it, or SLIP_UNDER of it or less — '' for anything
	 * between, exactly 1.5 times included. Compared with the sum before it was
	 * rounded for the box.
	 *
	 * @param float  $typed The amount typed.
	 * @param float  $exact The suggested amount, not rounded, in the same unit.
	 * @param string $shown The suggestion as the line shows it ("5.1 g").
	 * @return string
	 */
	public static function far_off( $typed, $exact, $shown ) {
		if ( $exact <= 0 || $typed <= 0 ) {
			return '';
		}
		$times = (float) $typed / (float) $exact;
		if ( $times > self::SLIP_OVER + 1e-9 ) {
			$text = Dose::num( $times, 1 );
			if ( (float) $text <= self::SLIP_OVER ) {
				/* translators: %s: how many times ("1.5") */
				$text = sprintf( __( 'a little more than %s', 'fishotel-misc-plugin' ), Dose::num( self::SLIP_OVER, 2 ) );
			}
			/* translators: 1: how many times ("1.8"), 2: the suggested amount ("5.1 g") */
			return sprintf( __( 'That is %1$s times the suggested %2$s.', 'fishotel-misc-plugin' ), $text, (string) $shown );
		}
		if ( $times <= self::SLIP_UNDER + 1e-9 ) {
			/* translators: %s: the suggested amount ("5.1 g") */
			return sprintf( __( 'That is a third of the suggested %s, or less.', 'fishotel-misc-plugin' ), (string) $shown );
		}
		return '';
	}

	/* ============================================================== */
	/*  The Board's Temporary area                                     */
	/* ============================================================== */

	/**
	 * What the Board's Temporary area shows: the slots (each with its
	 * setup, its occupants, its to-do and its last reading), the last
	 * dose per medication of every setup — worded as a building's is, the
	 * amount with its working (Dose::board_doses()) —, what the set-up
	 * form offers and how many setups are in the history. 'building' is null when the
	 * layout has no own-water building — the screen then says so.
	 *
	 * @param object  $store     Store (or stand-in).
	 * @param array[] $tanks     Tanks with occupants (room()['tanks']).
	 * @param array   $protocols Settings::protocols().
	 * @param string  $today     Site date.
	 * @return array{building: array|null, slots: array[], doses: array, sheet: array, closed: int}
	 */
	public static function board( $store, array $tanks, array $protocols, $today ) {
		$slots = Temp_Tanks::slots( $tanks );
		$ids   = array();
		foreach ( $slots as $tank ) {
			if ( ! empty( $tank['setup'] ) ) {
				$ids[] = (int) $tank['setup']['id'];
			}
		}

		return array(
			'building' => $store->temp_building(),
			'slots'    => $slots,
			'doses'    => $ids ? Dose::board_doses( $store->setup_doses( $ids ) ) : array(),
			'sheet'    => Front_Desk::temp_sheet( $tanks, $protocols, $today ),
			'closed'   => count( $store->closed_setups() ),
		);
	}

	/**
	 * "1 of 3 slots in use" for the Temporary area (pure).
	 *
	 * @param array[] $slots Temp_Tanks::slots() (with 'setup').
	 * @return string
	 */
	public static function in_use_text( array $slots ) {
		$in_use = 0;
		foreach ( $slots as $slot ) {
			if ( ! empty( $slot['setup'] ) ) {
				$in_use++;
			}
		}
		/* translators: 1: slots in use, 2: slots */
		return sprintf( __( '%1$d of %2$d slots in use', 'fishotel-misc-plugin' ), $in_use, count( $slots ) );
	}

	/* ============================================================== */
	/*  Pages                                                          */
	/* ============================================================== */

	/**
	 * The To do tab: everything due today, by water system.
	 *
	 * @param array $ctx store, settings, today, tables_ok, can_settings.
	 */
	public static function render_todo( array $ctx ) {
		$store        = $ctx['store'];
		$settings     = (array) $ctx['settings'];
		$today        = (string) $ctx['today'];
		$tables_ok    = ! empty( $ctx['tables_ok'] );
		$can_settings = ! empty( $ctx['can_settings'] );
		$tab          = self::TAB;

		$room = $tables_ok ? $store->room( $today, $settings, Settings::protocols() ) : array( 'todo' => null );
		// What was missed in quarantine (0.46.39): the red box first on the page, drawn only when something is.
		$missed = isset( $room['todo']['missed'] ) && is_array( $room['todo']['missed'] ) ? $room['todo']['missed'] : array();
		$list   = Front_Desk::todo_screen( is_array( $room['todo'] ) ? $room['todo'] : Todo::build( array(), array(), array(), array(), $today, $settings ), $settings );
		// The desk's own: the reading box of each water, and what a dose to a level comes to (0.46.38).
		$list = $tables_ok ? self::desk_doses( $store, $list, $today, $settings ) : $list;
		// "Done on another day?", the earlier-day line and today's entries (0.46.44): from the rows the room was read from.
		$list = $tables_ok ? Log_Edit::dress( $store, $list, $missed, $today, $settings ) : $list;
		// On the shelf (0.46.40): the reminder line, "N tests left" beside a reading box, and the panel at the foot.
		$shelf       = $tables_ok ? Shelf_Book::status( $store, $today, $settings ) : null;
		$shelf_panel = $tables_ok ? Shelf_Book::panel( $shelf, $settings, $store ) : null;
		// ACTION NEEDED: every group past due on a planned day, and the unrecorded Finished QT days as one line.
		$past_due = Past_Due::todo_list( (array) ( $room['tanks'] ?? array() ) );
		$flash = class_exists( Admin_Workbook::class, false ) ? Admin_Workbook::take_flash() : ''; // What a Pull today correction just did.
		// The answer of Log reading / Log this dose (0.46.38): at the top as every notice, and beside its water's reading row.
		$said = '' !== $flash && '' !== Admin_Workbook::flash_at() ? array(
			'text' => $flash,
			'ok'   => Admin_Workbook::flash_ok(),
			'at'   => Admin_Workbook::flash_at(),
		) : array();

		include Clean_Room::path() . 'views/todo.php';
	}

	/**
	 * The history of the temporary tanks: every setup that was taken
	 * down, or one setup in full.
	 *
	 * @param array $ctx      store, today, tables_ok, can_settings.
	 * @param int   $setup_id Setup id (0 = the list).
	 */
	public static function render_history( array $ctx, $setup_id = 0 ) {
		$store        = $ctx['store'];
		$today        = (string) $ctx['today'];
		$tables_ok    = ! empty( $ctx['tables_ok'] );
		$can_settings = ! empty( $ctx['can_settings'] );
		$tab          = 'board';

		$setup   = (int) $setup_id > 0 ? $store->setup( (int) $setup_id ) : null;
		$history = $setup ? Temp_Tanks::history( $store, $setup ) : null;
		$closed  = $setup ? array() : $store->closed_setups();
		$missing = (int) $setup_id > 0 && ! $setup;

		include Clean_Room::path() . 'views/temp-history.php';
	}

	/* ============================================================== */
	/*  Rendering helpers                                              */
	/* ============================================================== */

	/**
	 * "Metronidazole · suggested 5.1 g for 205 gal" — what a line of the
	 * list says beside its step ('' when the step names neither).
	 *
	 * @param array $item A Todo item.
	 * @return string
	 */
	public static function line_detail( array $item ) {
		$bits = array();
		if ( '' !== (string) ( $item['medication'] ?? '' ) ) {
			$bits[] = (string) $item['medication'];
		}
		if ( '' !== (string) ( $item['level']['words'] ?? '' ) ) {
			$bits[] = (string) $item['level']['words']; // A dose to a level on the desk (desk_doses()).
		} elseif ( '' !== (string) ( $item['dose'] ?? '' ) ) {
			$bits[] = (string) $item['dose'];
		}
		return implode( ' · ', $bits );
	}

	/**
	 * "Feed — 7 tanks with fish" (and "· 3 left" while some are not fed).
	 *
	 * @param array $item A Todo feed line.
	 * @return string
	 */
	public static function feed_text( array $item ) {
		$count = (int) ( $item['count'] ?? 0 );
		$early = implode( '; ', (array) ( $item['early'] ?? array() ) ); // Fish not checked in yet (0.46.42): their tanks are never "with fish".
		$with  = $count - (int) ( $item['uncounted'] ?? 0 );
		/* translators: 1: the feeding step, 2: number of tanks */
		$text = sprintf( _n( '%1$s — %2$d tank with fish', '%1$s — %2$d tanks with fish', $with, 'fishotel-misc-plugin' ), (string) $item['label'], $with );
		if ( '' !== $early ) {
			/* translators: 1: "Feed — 2 tanks with fish", 2: "fish order 2027-A1, not checked in yet" */
			$text = 0 === $with ? (string) $item['label'] . ' — ' . $early : sprintf( __( '%1$s and %2$s', 'fishotel-misc-plugin' ), $text, $early );
		}
		$left = (int) ( $item['left'] ?? 0 );
		if ( $left > 0 && $left < $count ) {
			/* translators: %d: tanks still to feed */
			$text .= ' · ' . sprintf( __( '%d left', 'fishotel-misc-plugin' ), $left );
		}
		return $text;
	}

	/**
	 * "Cu 2.4 · tank 513 · 3 h ago" for a block ('' without a reading).
	 *
	 * @param array $copper A block's copper (value, tank, ago, state).
	 * @return string
	 */
	public static function copper_text( array $copper ) {
		if ( null === ( $copper['value'] ?? null ) ) {
			return '';
		}
		$text = 'Cu ' . rtrim( rtrim( number_format( (float) $copper['value'], 2, '.', '' ), '0' ), '.' );
		if ( (int) ( $copper['tank'] ?? 0 ) > 0 ) {
			/* translators: %d: tank number */
			$text .= ' · ' . sprintf( __( 'tank %d', 'fishotel-misc-plugin' ), (int) $copper['tank'] );
		}
		if ( '' !== (string) ( $copper['ago'] ?? '' ) ) {
			/* translators: %s: age, e.g. "3 h" */
			$text .= ' · ' . sprintf( __( '%s ago', 'fishotel-misc-plugin' ), (string) $copper['ago'] );
		}
		if ( 'dosed' === (string) ( $copper['state'] ?? '' ) ) {
			$text .= ' → ' . __( 'dosed since, test again tomorrow', 'fishotel-misc-plugin' );
		}
		return $text;
	}

	/**
	 * A copper flag at the top of the list, in words: "Building 500 · Cu
	 * 2.1 — below the floor", "… · copper reading due today — last one 2.4,
	 * 26 h ago", "… · copper reading overdue — no reading yet".
	 *
	 * @param array $flag Todo::copper_flag() (+ ago).
	 * @return string
	 */
	public static function flag_text( array $flag ) {
		$value = null !== ( $flag['value'] ?? null ) ? rtrim( rtrim( number_format( (float) $flag['value'], 2, '.', '' ), '0' ), '.' ) : '';
		$bits  = array( (string) $flag['where'] );
		if ( ! empty( $flag['low'] ) ) {
			/* translators: %s: reading */
			$bits[] = sprintf( __( 'Copper %s — too low: dose to bring it up', 'fishotel-misc-plugin' ), $value );
		}
		if ( ! empty( $flag['due'] ) ) {
			$what = ! empty( $flag['overdue'] ) ? __( 'copper reading overdue', 'fishotel-misc-plugin' ) : __( 'copper reading due today', 'fishotel-misc-plugin' );
			if ( '' === $value ) {
				$what .= ' — ' . __( 'no reading yet', 'fishotel-misc-plugin' );
			} else {
				/* translators: 1: reading, 2: age */
				$what .= ' — ' . sprintf( __( 'last one %1$s, %2$s ago', 'fishotel-misc-plugin' ), $value, (string) ( $flag['ago'] ?? '' ) );
			}
			$bits[] = $what;
		}
		return implode( ' · ', $bits );
	}
}
