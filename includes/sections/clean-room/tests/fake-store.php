<?php
/**
 * An in-memory Store: the methods the Front Desk's perform() and the
 * Admin's stay edits call, with no $wpdb. Tanks come from the seed
 * layout — plus the Temporary building with its six slots, as the 1.6
 * install adds it —; stays, events, tank logs and setups are kept in
 * insertion order with integer ids and run through the SAME pure code as
 * the real Store (Replay::state for the replay, Store::hydrate_* for the
 * row shapes, Store::site_noon_utc for backdating, Store::event_setups /
 * spread_logs / merge_copper / assemble_room for the temporary tanks and
 * the to-do).
 *
 * Two seams a test may use that the real Store has no need for:
 * record_event() honours a 'created_at' in the event (to age an event
 * past the undo window) and append_only() inserts without replaying
 * (another phone's write landing between this phone's read and write).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room\Tests;

use FisHotel\Misc\Sections\Clean_Room\Costing;
use FisHotel\Misc\Sections\Clean_Room\Feeding;
use FisHotel\Misc\Sections\Clean_Room\Import;
use FisHotel\Misc\Sections\Clean_Room\Layout;
use FisHotel\Misc\Sections\Clean_Room\Order_Fish;
use FisHotel\Misc\Sections\Clean_Room\Orders;
use FisHotel\Misc\Sections\Clean_Room\Protocol;
use FisHotel\Misc\Sections\Clean_Room\Replay;
use FisHotel\Misc\Sections\Clean_Room\Settings;
use FisHotel\Misc\Sections\Clean_Room\Ship_Lines;
use FisHotel\Misc\Sections\Clean_Room\Species;
use FisHotel\Misc\Sections\Clean_Room\Stats;
use FisHotel\Misc\Sections\Clean_Room\Store;
use FisHotel\Misc\Sections\Clean_Room\Temp_Tanks;
use FisHotel\Misc\Sections\Clean_Room\Tie;

// Helper, not a test: the CI lint job runs every tests/*.php with php, so
// exit cleanly when executed directly instead of as a require. (The
// namespace statement has to come first, hence the order.)
if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && realpath( $_SERVER['SCRIPT_FILENAME'] ) === __FILE__ ) {
	exit( 0 );
}

class Fake_Store {

	/**
	 * Hydrated tanks (Store::hydrate_tank shape), id => tank.
	 *
	 * @var array[]
	 */
	public $tanks = array();

	/**
	 * Raw stay rows, id => row.
	 *
	 * @var array[]
	 */
	public $stays = array();

	/**
	 * The clock the rows are stamped with (created_at, updated_at, an
	 * event's created_at), UTC 'Y-m-d H:i:s'. Null = the real clock, as
	 * the real Store stamps them. A test that fixes its own "now" sets it,
	 * so nothing it builds depends on the day the test is run.
	 *
	 * @var string|null
	 */
	public $clock = null;

	/**
	 * Raw event rows, id => row.
	 *
	 * @var array[]
	 */
	public $events = array();

	/**
	 * Tank log rows, id => row.
	 *
	 * @var array[]
	 */
	public $logs = array();

	/**
	 * Learned aliases: alias => array( product_id, species ).
	 *
	 * @var array[]
	 */
	public $aliases = array();

	/**
	 * Products the species search knows: id => title.
	 *
	 * @var array<int, string>
	 */
	public $products = array();

	/**
	 * Species rows (Store::hydrate_species shape), id => row.
	 *
	 * @var array[]
	 */
	public $species = array();

	/**
	 * Order headers, id => row; order lines, id => row.
	 *
	 * @var array[]
	 */
	public $orders = array();
	public $lines  = array();

	/**
	 * Remembered box shares (Store::hydrate_box_share shape), id => row.
	 *
	 * @var array[]
	 */
	public $box_shares = array();

	/**
	 * What the real Store reads from WooCommerce, seeded by a test: the
	 * product attributes that match "size" (taxonomy, name, label,
	 * orderby), their terms by taxonomy (term_id, name, slug, menu_order)
	 * and the size values the variations carry (key, global, value, label,
	 * products).
	 *
	 * @var array[]
	 */
	public $size_attributes = array();
	public $size_terms      = array();
	public $variation_sizes = array();

	/**
	 * Setup rows (raw, as the table holds them), id => row.
	 *
	 * @var array[]
	 */
	public $setups = array();

	private $next_setup   = 1;
	private $next_share   = 1;
	private $next_stay    = 1;
	private $next_event   = 1;
	private $next_log     = 1;
	private $next_species = 1;
	private $next_order   = 1;
	private $next_line    = 1;

	/**
	 * Hydrated buildings (Store::hydrate_building shape), id => building.
	 *
	 * @var array[]
	 */
	public $buildings = array();

	/**
	 * @param array $products Products the species search knows: id => title.
	 * @param bool  $temp     Whether the layout has the Temporary building (the 1.6 install adds it;
	 *                        false = a layout as it was before).
	 */
	/**
	 * Now, as the rows are stamped: the test's clock, else the real one.
	 *
	 * @return string UTC Y-m-d H:i:s.
	 */
	public function stamp() {
		return null !== $this->clock ? (string) $this->clock : gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * When an event written "now" happens (0.46.37): the later of the
	 * test's clock and the real one. The real Store has one clock, so an
	 * Undo or an event written with no time always sorts after what the
	 * code wrote before it at gmdate(); here the code writes gmdate() too,
	 * beside events a test dates at its own clock. With the later of the
	 * two neither can go back before the other: an Undo here never sorts
	 * before the count or the bag it follows, as it never does on the
	 * site, so a fault in the order of a group's events is not hidden.
	 *
	 * @return string UTC Y-m-d H:i:s.
	 */
	public function event_now() {
		$real = gmdate( 'Y-m-d H:i:s' );
		return null !== $this->clock && strcmp( (string) $this->clock, $real ) > 0 ? (string) $this->clock : $real;
	}

	public function __construct( array $products = array(), $temp = true ) {
		$this->products = $products;
		// A new store is a new site: its orders start at id 1, so a day kept for an order of an
		// earlier store (Qt_Start::ORDER_DAYS_OPTION, by order id) is not this store's.
		delete_option( 'fishotel_cleanroom_order_qt_start' );
		delete_option( 'fishotel_cleanroom_order_qt_pending' ); // Start QT late kept by a Save (0.46.38), by order id too.

		$seed = Layout::seed();
		if ( $temp ) {
			$seed[] = Layout::temp_seed( Layout::temp_building_number( array_column( $seed, 'number' ) ), Layout::TEMP_SLOTS, count( $seed ) + 1 );
		}

		$tank_id = 0;
		foreach ( $seed as $index => $building ) {
			$this->buildings[ $index + 1 ] = Store::hydrate_building( array_merge( $building, array( 'id' => $index + 1 ) ) );
			foreach ( $building['tanks'] as $tank ) {
				$tank_id++;
				$this->tanks[ $tank_id ] = $this->tank_row( $tank, $tank_id, $this->buildings[ $index + 1 ] );
			}
		}
	}

	/**
	 * A tank in the shape the real Store's tanks() query hydrates.
	 */
	private function tank_row( array $tank, $tank_id, array $building ) {
		return Store::hydrate_tank(
			array_merge(
				$tank,
				array(
					'id'                 => (int) $tank_id,
					'building_id'        => (int) $building['id'],
					'building_area'      => $building['area'],
					'building_number'    => $building['number'],
					'building_name'      => $building['name'],
					'building_status'    => $building['status'],
					'building_own_water' => ! empty( $building['own_water'] ) ? 1 : 0,
				)
			)
		);
	}

	/* ---- buildings and tanks -------------------------------------- */

	public function buildings() {
		return array_values( $this->buildings );
	}

	public function building( $id ) {
		return isset( $this->buildings[ (int) $id ] ) ? $this->buildings[ (int) $id ] : null;
	}

	/**
	 * Every tank; a slot with what is set up in it and every tank with
	 * what it behaves as (Temp_Tanks::attach(), as the real tanks() does).
	 */
	public function tanks( $include_offline = true ) {
		$out = array();
		foreach ( $this->tanks as $tank ) {
			if ( ! $include_offline && 'offline' === $tank['status'] ) {
				continue;
			}
			$out[] = $tank;
		}
		return Temp_Tanks::attach( $out, $this->open_setups() );
	}

	public function tanks_in_building( $building_id ) {
		$out = array();
		foreach ( $this->tanks() as $tank ) {
			if ( (int) $tank['building_id'] === (int) $building_id ) {
				$out[] = $tank;
			}
		}
		return $out;
	}

	public function tank( $id ) {
		foreach ( $this->tanks() as $tank ) {
			if ( (int) $tank['id'] === (int) $id ) {
				return $tank;
			}
		}
		return null;
	}

	public function tank_by_number( $number ) {
		foreach ( $this->tanks() as $tank ) {
			if ( (int) $tank['number'] === (int) $number ) {
				return $tank;
			}
		}
		return null;
	}

	/**
	 * Update a tank that exists (the layout editor's save): its status,
	 * size, gallons and sort. Returns its id, like the real save_tank().
	 */
	public function save_tank( array $tank ) {
		$id = (int) ( $tank['id'] ?? 0 );
		if ( ! isset( $this->tanks[ $id ] ) ) {
			return false;
		}
		foreach ( array( 'status', 'size_label', 'gallons', 'sort' ) as $key ) {
			if ( array_key_exists( $key, $tank ) ) {
				$this->tanks[ $id ][ $key ] = $tank[ $key ];
			}
		}
		return $id;
	}

	/* ---- temporary tanks: the slots and their setups ---------------- */

	public function temp_building() {
		foreach ( $this->buildings as $building ) {
			if ( Layout::is_own_water( $building ) ) {
				return $building;
			}
		}
		return null;
	}

	public function add_slot() {
		$building = $this->temp_building();
		if ( ! $building ) {
			return false;
		}
		$numbers = array();
		foreach ( $this->tanks as $tank ) {
			if ( (int) $tank['building_id'] === (int) $building['id'] ) {
				$numbers[] = (int) $tank['number'];
			}
		}
		$slot = Layout::next_slot( (int) $building['number'], $numbers );
		if ( $slot <= 0 ) {
			return false;
		}
		$id                 = $this->tanks ? max( array_keys( $this->tanks ) ) + 1 : 1;
		$this->tanks[ $id ] = $this->tank_row( Layout::slot_row( (int) $building['number'], $slot ), $id, $building );
		return (int) $this->tanks[ $id ]['number'];
	}

	/**
	 * A setup row as the real Store's setup_select() joins it.
	 */
	private function setup_row( array $row ) {
		$tank = isset( $this->tanks[ (int) $row['tank_id'] ] ) ? $this->tanks[ (int) $row['tank_id'] ] : null;
		return Store::hydrate_setup( array_merge( $row, array( 'tank_number' => $tank ? $tank['number'] : null ) ) );
	}

	public function open_setups() {
		$out = array();
		foreach ( $this->setups as $row ) {
			if ( ! empty( $row['open_tank_id'] ) ) {
				$out[ (int) $row['tank_id'] ] = $this->setup_row( $row );
			}
		}
		return $out;
	}

	public function slot_setups() {
		$out = array();
		foreach ( $this->tanks as $id => $tank ) {
			if ( Layout::is_slot( $tank ) ) {
				$out[ (int) $id ] = 0;
			}
		}
		foreach ( $this->setups as $row ) {
			if ( ! empty( $row['open_tank_id'] ) && isset( $out[ (int) $row['tank_id'] ] ) ) {
				$out[ (int) $row['tank_id'] ] = (int) $row['id'];
			}
		}
		return $out;
	}

	public function setup( $id ) {
		return isset( $this->setups[ (int) $id ] ) ? $this->setup_row( $this->setups[ (int) $id ] ) : null;
	}

	public function closed_setups( $limit = 200 ) {
		$out = array();
		foreach ( array_reverse( $this->setups, true ) as $row ) {
			if ( empty( $row['open_tank_id'] ) ) {
				$out[] = $this->setup_row( $row );
			}
		}
		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	/**
	 * As the real Store: only into a slot, and only one open setup per
	 * slot (its unique open_tank_id key).
	 */
	public function insert_setup( array $setup ) {
		$tank_id = (int) ( $setup['tank_id'] ?? 0 );
		$slots   = $this->slot_setups();
		if ( $tank_id <= 0 || ! isset( $slots[ $tank_id ] ) || $slots[ $tank_id ] > 0 ) {
			return false;
		}
		$id  = $this->next_setup++;
		$now = $this->stamp();

		$this->setups[ $id ] = array(
			'id'           => $id,
			'tank_id'      => $tank_id,
			'open_tank_id' => $tank_id,
			'slot'         => (int) ( $setup['slot'] ?? 0 ),
			'name'         => substr( (string) ( $setup['name'] ?? '' ), 0, 60 ),
			'purpose'      => substr( (string) ( $setup['purpose'] ?? '' ), 0, 120 ),
			'kind'         => Temp_Tanks::kind( $setup['kind'] ?? '' ),
			'gallons'      => (int) ( $setup['gallons'] ?? 0 ),
			'template'     => substr( (string) ( $setup['template'] ?? '' ), 0, 40 ),
			'start_date'   => (string) $setup['start_date'],
			'steps'        => (string) json_encode( Protocol::normalize( $setup['steps'] ?? array() ) ),
			'note'         => (string) ( $setup['note'] ?? '' ),
			'created_by'   => (int) ( $setup['created_by'] ?? 0 ),
			'created_at'   => $now,
			'updated_at'   => $now,
			'closed_by'    => 0,
			'closed_at'    => null,
		);

		return $id;
	}

	public function update_setup( $id, array $fields ) {
		if ( ! isset( $this->setups[ (int) $id ] ) || empty( $this->setups[ (int) $id ]['open_tank_id'] ) ) {
			return false;
		}
		foreach ( array( 'name', 'purpose', 'gallons', 'start_date', 'note' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				$this->setups[ (int) $id ][ $key ] = 'gallons' === $key ? (int) $fields[ $key ] : (string) $fields[ $key ];
			}
		}
		if ( array_key_exists( 'steps', $fields ) && is_array( $fields['steps'] ) ) {
			$this->setups[ (int) $id ]['steps'] = (string) json_encode( Protocol::normalize( $fields['steps'] ) );
		}
		return true;
	}

	public function close_setup( $id, $actor_id = 0 ) {
		if ( ! isset( $this->setups[ (int) $id ] ) || empty( $this->setups[ (int) $id ]['open_tank_id'] ) ) {
			return false;
		}
		$this->setups[ (int) $id ]['open_tank_id'] = null;
		$this->setups[ (int) $id ]['closed_at']    = $this->stamp();
		$this->setups[ (int) $id ]['closed_by']    = (int) $actor_id;
		return true;
	}

	public function setup_logs( $setup_id, $limit = 3000 ) {
		$out = array();
		foreach ( $this->logs as $row ) {
			if ( (int) $setup_id > 0 && (int) ( $row['setup_id'] ?? 0 ) === (int) $setup_id ) {
				$tank  = $row['tank_id'] ? ( $this->tanks[ (int) $row['tank_id'] ] ?? null ) : null;
				$out[] = Store::hydrate_log( array_merge( $row, array( 'tank_number' => $tank ? $tank['number'] : null, 'building_number' => null, 'actor_name' => '' ) ) );
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $a['logged_at'], $b['logged_at'] ) ?: ( $a['id'] <=> $b['id'] );
			}
		);
		return $out;
	}

	public function setup_events( $setup_id, $limit = 3000 ) {
		$out = array();
		foreach ( $this->events as $row ) {
			if ( (int) $setup_id > 0 && ( (int) ( $row['to_setup_id'] ?? 0 ) === (int) $setup_id || (int) ( $row['from_setup_id'] ?? 0 ) === (int) $setup_id ) ) {
				$out[] = $this->event_row( $row );
			}
		}
		return Replay::sort_events( $out );
	}

	public function setup_doses( array $setup_ids ) {
		$rows = array();
		foreach ( array_reverse( $this->logs, true ) as $row ) {
			if ( 'dose' === $row['kind'] && in_array( (int) ( $row['setup_id'] ?? 0 ), array_map( 'intval', $setup_ids ), true ) ) {
				$rows[] = $row;
			}
		}
		return Store::last_doses( $rows, 'setup_id' );
	}

	/* ---- the room: every tank with its to-do, and the list by system - */

	public function latest_copper( $tanks = null ) {
		$rows = array();
		foreach ( array_reverse( $this->logs, true ) as $row ) {
			if ( 'copper' === $row['kind'] && null !== $row['value'] ) {
				$rows[] = $row;
			}
		}
		return Store::merge_copper( $rows, is_array( $tanks ) ? $tanks : $this->tanks() );
	}

	/**
	 * The fish going out the door today (Feeding::shipping()) for a test
	 * of the feeding rule; null = ask Ship_Lines, as the real Store does.
	 *
	 * @var array|null
	 */
	public $ship = null;

	public function room( $today, array $settings, array $protocol = array() ) {
		$tanks = $this->tanks();
		$stays = $this->open_stays( array(), $today, $settings );
		$fast  = array();
		if ( isset( $protocol['templates'] ) ) {
			$gone = function () use ( $today, $settings ) {
				return $this->closed_stays( $today, $settings );
			};
			$fast = null !== $this->ship ? Feeding::plan( $this->ship, $stays, $tanks, $gone() ) : Ship_Lines::fast( $today, $settings, $stays, $tanks, $gone );
		}
		$reserve = \FisHotel\Misc\Sections\Clean_Room\Reserve_Shop::room_data( $this, $today, $settings, $stays, $tanks, isset( $protocol['templates'] ) );
		// What was missed in quarantine (0.46.39): the same two reads as the real Store (no memo here).
		$history = isset( $protocol['templates'] ) && ! $this->missed_off ? Store::missed_history( $this, $today, $stays, $tanks ) : array();
		// What is on the shelf looks ahead from these reads (0.46.40), as the real Store keeps them.
		$this->room_seen = array(
			'today'     => (string) $today,
			'tanks'     => $tanks,
			'buildings' => $this->buildings(),
			'stays'     => $stays,
			'rows'      => $this->day_logs( $today ),
			'history'   => $history,
		);
		return Store::assemble_room( $tanks, $this->buildings(), $stays, $this->latest_copper( $tanks ), $this->day_logs( $today ), $today, $settings, $protocol, $fast, $reserve, $history );
	}

	/** Store::room_seen() (0.46.40). */
	private $room_seen = null;

	public function room_seen() {
		return $this->room_seen;
	}

	/** A test seam (0.46.44): what the next change_entry() fails at ('' | trace | update | also). */
	public $fail_change = '';

	/** A log row with the numbers of its water, as log_select() joins it. */
	private function joined_log( array $row ) {
		$building = $row['building_id'] ? $this->building( $row['building_id'] ) : null;
		$tank     = $row['tank_id'] ? $this->tank( $row['tank_id'] ) : null;
		$user     = (int) $row['actor_id'] > 0 && function_exists( 'get_userdata' ) ? get_userdata( (int) $row['actor_id'] ) : null;
		return Store::hydrate_log( array_merge( $row, array( 'tank_number' => $tank ? $tank['number'] : null, 'building_number' => $building ? $building['number'] : null, 'actor_name' => is_object( $user ) ? (string) ( $user->display_name ?? '' ) : '' ) ) );
	}

	/** Store::log_entry() (0.46.44). */
	public function log_entry( $id ) {
		$this->reads['log_entry'] = ( $this->reads['log_entry'] ?? 0 ) + 1;
		return isset( $this->logs[ (int) $id ] ) ? $this->joined_log( $this->logs[ (int) $id ] ) : null;
	}

	/** Store::change_entry() (0.46.44): the row and its second row, or neither. */
	public function change_entry( $id, $sig, array $set, array $trace, $also = null ) {
		$said = 'failed';
		$done = $this->all_or_none(
			function () use ( $id, $sig, $set, $trace, $also, &$said ) {
				$row = $this->logs[ (int) $id ] ?? null;
				if ( null === $row ) {
					$said = 'gone';
					return false;
				}
				if ( \FisHotel\Misc\Sections\Clean_Room\Log_Edit::sig( $row ) !== (string) $sig ) {
					$said = 'stale';
					return false;
				}
				if ( 'trace' === $this->fail_change ) {
					return false;
				}
				$new                = $this->next_log++;
				$this->logs[ $new ] = array( 'id' => $new ) + Store::trace_row( $row, $trace, $this->stamp() );
				if ( 'update' === $this->fail_change ) {
					return false;
				}
				$this->logs[ (int) $id ] = array_merge( $row, array_intersect_key( $set, array_flip( array( 'kind', 'value', 'note', 'logged_at' ) ) ) );
				return 'also' !== $this->fail_change && ( null === $also || true === call_user_func( $also ) );
			}
		);
		return $done ? 'ok' : $said;
	}

	/** Store::entry_changes() (0.46.44). */
	public function entry_changes( array $ids ) {
		$this->reads['entry_changes'] = ( $this->reads['entry_changes'] ?? 0 ) + 1;
		$out                          = array();
		foreach ( $this->logs as $row ) {
			$trace = 'note' === $row['kind'] ? \FisHotel\Misc\Sections\Clean_Room\Log_Edit::parse_trace( (string) $row['note'] ) : null;
			if ( null !== $trace && in_array( $trace['of'], array_map( 'intval', $ids ), true ) ) {
				$out[] = $this->joined_log( $row );
			}
		}
		return $out;
	}

	/** Store::log_page() (0.46.44). */
	public function log_page( array $filter ) {
		$this->reads['log_page'] = ( $this->reads['log_page'] ?? 0 ) + 1;
		$per                     = max( 1, min( 500, (int) ( $filter['per'] ?? 100 ) ) );
		$page                    = max( 1, (int) ( $filter['page'] ?? 1 ) );
		$water                   = (string) ( $filter['water'] ?? '' );
		$of                      = (int) substr( $water, 1 );
		$rows                    = array();
		foreach ( $this->logs as $row ) {
			if ( null !== \FisHotel\Misc\Sections\Clean_Room\Log_Edit::parse_trace( (string) $row['note'] ) ) {
				continue;
			}
			if ( 'treat' === (string) ( $filter['what'] ?? '' ) && ! in_array( $row['kind'], array( 'copper', 'dose', 'test', 'water_change' ), true ) && ! \FisHotel\Misc\Sections\Clean_Room\Log_Edit::is_removed( $row ) ) {
				continue;
			}
			$tank = $row['tank_id'] ? $this->tank( $row['tank_id'] ) : null;
			if ( $of > 0 && ( 's' === $water[0] ? (int) $row['setup_id'] !== $of : (int) $row['building_id'] !== $of && ! ( $tank && (int) $tank['building_id'] === $of ) ) ) {
				continue;
			}
			$rows[] = $this->joined_log( $row );
		}
		usort( $rows, static function ( $a, $b ) {
			return strcmp( $b['logged_at'], $a['logged_at'] ) ?: $b['id'] - $a['id'];
		} );
		return array(
			'rows' => array_slice( $rows, ( $page - 1 ) * $per, $per ),
			'more' => count( $rows ) > $page * $per,
		);
	}

	/** Store::shelf_rows() (0.46.40): the copper readings and doses (and the rows of these ids) from a moment on, the imported ones left out. */
	public function shelf_rows( $from, array $ids = array() ) {
		$this->reads['shelf_rows'] = ( $this->reads['shelf_rows'] ?? 0 ) + 1;
		$rows                      = array();
		foreach ( $this->logs as $row ) {
			if ( strcmp( $row['logged_at'], (string) $from ) >= 0 && ( in_array( $row['kind'], array( 'copper', 'dose' ), true ) || in_array( (int) $row['id'], array_map( 'intval', $ids ), true ) ) && 'import' !== $row['source'] ) {
				$rows[] = array_intersect_key( $row, array_flip( array( 'id', 'tank_id', 'building_id', 'setup_id', 'kind', 'value', 'note', 'logged_at' ) ) );
			}
		}
		return $rows;
	}

	/** Store::last_log_id() (0.46.40). */
	public function last_log_id() {
		return $this->logs ? (int) max( array_keys( $this->logs ) ) : 0;
	}

	/** Store::all_or_none() (0.46.40): what was written is taken out again when one failed. */
	public function all_or_none( $write ) {
		$was = $this->logs;
		$ok  = true === call_user_func( $write );
		if ( ! $ok ) {
			$this->logs = $was;
		}
		return $ok;
	}

	public function tanks_with_occupants( $today, array $settings, array $protocol = array() ) {
		$room = $this->room( $today, $settings, $protocol );
		return $room['tanks'];
	}

	public function tank_areas() {
		$out = array();
		foreach ( $this->tanks as $id => $tank ) {
			$out[ (int) $id ] = (string) $tank['building']['area'];
		}
		return $out;
	}

	/* ---- stays ---------------------------------------------------- */

	public function create_stay( array $fields ) {
		if ( $this->fail_create_stay ) {
			return false;
		}
		$id  = $this->next_stay++;
		$now = $this->stamp();

		$this->stays[ $id ] = array(
			'id'              => $id,
			'product_id'      => ! empty( $fields['product_id'] ) ? (int) $fields['product_id'] : null,
			'species'         => substr( (string) ( $fields['species'] ?? '' ), 0, 120 ),
			'size_slug'       => Store::size_or_null( $fields['size_slug'] ?? null ),
			'size_label'      => null !== Store::size_or_null( $fields['size_slug'] ?? null ) ? Store::size_or_null( $fields['size_label'] ?? null ) : null,
			'needs_id'        => ! empty( $fields['needs_id'] ) ? 1 : 0,
			'qty_arrived'     => 0,
			'qty_live'        => 0,
			'checkin_date'    => Store::checkin_or_null( $fields ),
			'cleared_date'    => null,
			'sale_ready_date' => null,
			'qt_start_date'   => null,
			'closed_date'     => null,
			'status'          => 'in_qt',
			'tank_id'         => ! empty( $fields['tank_id'] ) ? (int) $fields['tank_id'] : null,
			'source'          => in_array( (string) ( $fields['source'] ?? '' ), Store::STAY_SOURCES, true ) ? (string) $fields['source'] : 'manual',
			'order_line_id'   => ! empty( $fields['order_line_id'] ) ? (int) $fields['order_line_id'] : null,
			'supplier'        => '' !== trim( (string) ( $fields['supplier'] ?? '' ) ) ? trim( (string) $fields['supplier'] ) : null,
			'order_ref'       => '' !== trim( (string) ( $fields['order_ref'] ?? '' ) ) ? trim( (string) $fields['order_ref'] ) : null,
			'landed_cost'     => isset( $fields['landed_cost'] ) && is_numeric( $fields['landed_cost'] ) ? round( (float) $fields['landed_cost'], 2 ) : null,
			'notes'           => (string) ( $fields['notes'] ?? '' ),
			'created_at'      => $now,
			'updated_at'      => $now,
		);

		return $id;
	}

	/**
	 * A stay row with the columns the real Store's stay_select() joins:
	 * the tank and building, and the batch (the order line → its order,
	 * with the order's sale date).
	 */
	private function joined_row( array $row ) {
		$tank  = $row['tank_id'] ? $this->tank( $row['tank_id'] ) : null;
		$line  = ! empty( $row['order_line_id'] ) && isset( $this->lines[ (int) $row['order_line_id'] ] ) ? $this->lines[ (int) $row['order_line_id'] ] : null;
		$order = $line && isset( $this->orders[ (int) $line['order_id'] ] ) ? $this->orders[ (int) $line['order_id'] ] : null;
		return array_merge(
			$row,
			array(
				'tank_number'     => $tank ? $tank['number'] : null,
				'tank_size'       => $tank ? $tank['size_label'] : '',
				'building_id'     => $tank ? $tank['building']['id'] : null,
				'building_number' => $tank ? $tank['building']['number'] : null,
				'building_area'   => $tank ? $tank['building']['area'] : '',
				'building_name'   => $tank ? $tank['building']['name'] : '',
				'building_own_water' => $tank && ! empty( $tank['building']['own_water'] ) ? 1 : 0,
				'batch_order_id'  => $order ? (int) $order['id'] : null,
				'batch_order_ref' => $order ? (string) $order['ref'] : null,
				'batch_sale_date' => $order ? ( $order['sale_date'] ?? null ) : null,
				'line_species'      => $line ? (string) ( $line['species'] ?? '' ) : null,
				'line_needs_id'     => $line ? (int) ! empty( $line['needs_id'] ) : null,
				'line_sci_name'     => $line ? ( $line['sci_name'] ?? '' ) : null,
				'line_sci_sent_as'  => $line ? ( $line['sci_sent_as'] ?? null ) : null,
				'line_sci_sent_off' => $line ? (int) ( $line['sci_sent_off'] ?? 0 ) : null,
			)
		);
	}

	/**
	 * The fish order a stay row belongs to (its order line's order), or 0.
	 */
	private function batch_of( array $row ) {
		$line = ! empty( $row['order_line_id'] ) && isset( $this->lines[ (int) $row['order_line_id'] ] ) ? $this->lines[ (int) $row['order_line_id'] ] : null;
		return $line ? (int) $line['order_id'] : 0;
	}

	public function stay( $id, $today = '', array $settings = array() ) {
		if ( ! isset( $this->stays[ (int) $id ] ) ) {
			return null;
		}
		$stay           = Store::hydrate_stay( $this->joined_row( $this->stays[ (int) $id ] ), $today, $settings );
		$stay['events'] = $this->events( (int) $id );
		return $stay;
	}

	/**
	 * Closed stays, most recently closed first (Store::closed_stays()).
	 */
	public function closed_stays( $today, array $settings, $limit = 200 ) {
		$out = array();
		foreach ( $this->stays as $row ) {
			if ( 'closed' === $row['status'] && (int) $row['qty_arrived'] > 0 ) {
				$out[] = Store::hydrate_stay( $this->joined_row( $row ), $today, $settings );
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( (string) $b['closed_date'], (string) $a['closed_date'] ) ?: ( $b['id'] <=> $a['id'] );
			}
		);
		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	public function open_stays( array $filters, $today, array $settings ) {
		$out = array();
		foreach ( $this->stays as $row ) {
			if ( empty( $filters['include_closed'] ) && 'closed' === $row['status'] ) {
				continue;
			}
			if ( ! empty( $filters['tank_id'] ) && (int) $row['tank_id'] !== (int) $filters['tank_id'] ) {
				continue;
			}
			if ( ! empty( $filters['product_id'] ) && (int) $row['product_id'] !== (int) $filters['product_id'] ) {
				continue;
			}
			if ( ! empty( $filters['order_id'] ) && $this->batch_of( $row ) !== (int) $filters['order_id'] ) {
				continue;
			}
			if ( ! empty( $filters['needs_id'] ) && empty( $row['needs_id'] ) ) {
				continue;
			}
			if ( ! empty( $filters['species'] ) && false === stripos( (string) $row['species'], (string) $filters['species'] ) ) {
				continue;
			}
			$stay = Store::hydrate_stay( $this->joined_row( $row ), $today, $settings );
			if ( ! empty( $filters['ready'] ) && empty( $stay['sale_ready'] ) ) {
				continue;
			}
			$out[] = $stay;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcmp( $a['checkin_date'], $b['checkin_date'] ) ?: ( $a['id'] <=> $b['id'] );
			}
		);
		return $out;
	}

	/**
	 * Every stay of a product, open first, then closed (Store::stays_for_product()).
	 */
	public function stays_for_product( $product_id, $today, array $settings ) {
		$out = array();
		foreach ( $this->stays as $row ) {
			if ( (int) $product_id > 0 && (int) $row['product_id'] === (int) $product_id ) {
				$out[] = Store::hydrate_stay( $this->joined_row( $row ), $today, $settings );
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$closed = (int) ( 'closed' === $a['status'] ) <=> (int) ( 'closed' === $b['status'] );
				return $closed ?: ( strcmp( $a['checkin_date'], $b['checkin_date'] ) ?: ( $a['id'] <=> $b['id'] ) );
			}
		);
		return $out;
	}

	/**
	 * Every stay of an order line, open and closed, oldest first (Store::stays_for_line()).
	 */
	public function line_groups( array $line_ids ) {
		$ids = array_map( 'intval', $line_ids );
		$out = array();
		$all = $this->stays;
		ksort( $all );
		foreach ( $all as $row ) {
			if ( (int) $row['order_line_id'] > 0 && in_array( (int) $row['order_line_id'], $ids, true ) ) {
				$out[ (int) $row['order_line_id'] ][] = array(
					'id'       => (int) $row['id'],
					'species'  => (string) $row['species'],
					'needs_id' => ! empty( $row['needs_id'] ),
				);
			}
		}
		return $out;
	}

	public function stays_for_line( $line_id, $today, array $settings ) {
		$out = array();
		foreach ( $this->stays as $row ) {
			if ( (int) $line_id > 0 && (int) $row['order_line_id'] === (int) $line_id ) {
				$out[] = Store::hydrate_stay( $this->joined_row( $row ), $today, $settings );
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return $a['id'] <=> $b['id'];
			}
		);
		return $out;
	}

	/**
	 * Stays by id, open and closed (Store::stays_by_ids()): id => hydrated stay.
	 */
	public function stays_by_ids( array $ids, $today, array $settings ) {
		$out = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ) as $id ) {
			if ( isset( $this->stays[ $id ] ) ) {
				$out[ $id ] = Store::hydrate_stay( $this->joined_row( $this->stays[ $id ] ), $today, $settings );
			}
		}
		return $out;
	}

	/**
	 * The origin of each stay's fish order (Store::stay_origins()).
	 */
	public function stay_origins( array $ids ) {
		$out = array();
		foreach ( array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) ) as $id ) {
			$row   = $this->stays[ $id ] ?? null;
			$line  = $row && ! empty( $row['order_line_id'] ) ? ( $this->lines[ (int) $row['order_line_id'] ] ?? null ) : null;
			$order = $line ? ( $this->orders[ (int) $line['order_id'] ] ?? null ) : null;
			if ( $order && '' !== (string) ( $order['origin'] ?? '' ) ) {
				$out[ $id ] = (string) $order['origin'];
			}
		}
		return $out;
	}

	/**
	 * The stays of fish already here, added by hand, with their figures (Store::existing_stays()).
	 */
	public function existing_stays( $today, array $settings ) {
		$out = array();
		foreach ( array_reverse( $this->stays, true ) as $row ) {
			if ( Store::SOURCE_EXISTING !== (string) $row['source'] ) {
				continue;
			}
			$stay            = Store::hydrate_stay( $this->joined_row( $row ), $today, $settings );
			$events             = $this->events( (int) $row['id'] );
			$stay['figures']    = Orders::figures_from_events( $events );
			$stay['split_from'] = Replay::split_from( $events );
			$out[]              = $stay;
		}
		return $out;
	}

	/**
	 * The facts of a product (Store::product_facts() → the same pure facts_from_stays()).
	 */
	public function product_facts( $product_id, $today, array $settings ) {
		return Store::facts_from_stays( $this->stays_for_product( $product_id, $today, $settings ) );
	}

	/**
	 * Per order: its open stays and how many carry their own sale date (Store::batch_sale_counts()).
	 */
	public function batch_sale_counts() {
		$out = array();
		foreach ( $this->stays as $row ) {
			$order_id = $this->batch_of( $row );
			if ( $order_id <= 0 || 'closed' === $row['status'] ) {
				continue;
			}
			if ( ! isset( $out[ $order_id ] ) ) {
				$out[ $order_id ] = array( 'open' => 0, 'own' => 0 );
			}
			$out[ $order_id ]['open']++;
			if ( null !== $row['sale_ready_date'] ) {
				$out[ $order_id ]['own']++;
			}
		}
		return $out;
	}

	public function update_stay_fields( $stay_id, array $fields ) {
		if ( ! isset( $this->stays[ (int) $stay_id ] ) ) {
			return false;
		}
		$old_product = (int) $this->stays[ (int) $stay_id ]['product_id'];
		foreach ( array( 'product_id', 'species', 'supplier', 'order_ref', 'landed_cost', 'order_line_id', 'notes' ) as $key ) {
			if ( ! array_key_exists( $key, $fields ) ) {
				continue;
			}
			if ( 'species' === $key && '' === trim( (string) $fields[ $key ] ) ) {
				continue; // As the real Store: an empty name never replaces one.
			}
			if ( 'product_id' === $key ) {
				$fields[ $key ] = (int) $fields[ $key ] > 0 ? (int) $fields[ $key ] : null;
			}
			$this->stays[ (int) $stay_id ][ $key ] = $fields[ $key ];
		}
		if ( array_key_exists( 'needs_id', $fields ) ) {
			$this->stays[ (int) $stay_id ]['needs_id'] = ! empty( $fields['needs_id'] ) ? 1 : 0;
		}
		if ( array_key_exists( 'size_slug', $fields ) ) {
			$slug                                       = Store::size_or_null( $fields['size_slug'] );
			$this->stays[ (int) $stay_id ]['size_slug']  = $slug;
			$this->stays[ (int) $stay_id ]['size_label'] = null !== $slug ? Store::size_or_null( $fields['size_label'] ?? null ) : null;
		}
		// As the real Store: the product before and after, for the fish pages' facts.
		do_action( 'fishotel_cleanroom_stay_fields_updated', (int) $stay_id, $old_product, (int) $this->stays[ (int) $stay_id ]['product_id'] );
		return true;
	}

	/* ---- events --------------------------------------------------- */

	private function event_row( array $row ) {
		$stay = isset( $this->stays[ (int) $row['stay_id'] ] ) ? $this->stays[ (int) $row['stay_id'] ] : array();
		$from = ! empty( $row['from_tank_id'] ) ? $this->tank( $row['from_tank_id'] ) : null;
		$to   = ! empty( $row['to_tank_id'] ) ? $this->tank( $row['to_tank_id'] ) : null;
		return Store::hydrate_event(
			array_merge(
				$row,
				array(
					'stay_species'     => $stay['species'] ?? '',
					'stay_product_id'  => $stay['product_id'] ?? null,
					'from_tank_number' => $from ? $from['number'] : null,
					'to_tank_number'   => $to ? $to['number'] : null,
					'actor_name'       => '',
					// As the real event_select(): the kind of the setup the move touched.
					'from_setup_kind'  => ! empty( $row['from_setup_id'] ) && isset( $this->setups[ (int) $row['from_setup_id'] ] ) ? $this->setups[ (int) $row['from_setup_id'] ]['kind'] : null,
					'to_setup_kind'    => ! empty( $row['to_setup_id'] ) && isset( $this->setups[ (int) $row['to_setup_id'] ] ) ? $this->setups[ (int) $row['to_setup_id'] ]['kind'] : null,
				)
			)
		);
	}

	public function events( $stay_id ) {
		$out = array();
		foreach ( $this->events as $row ) {
			if ( (int) $row['stay_id'] === (int) $stay_id ) {
				$out[] = $this->event_row( $row );
			}
		}
		return Replay::sort_events( $out );
	}

	public function move_events( array $stay_ids ) {
		$out = array();
		foreach ( $this->events as $row ) {
			if ( 'move' === (string) $row['type'] && in_array( (int) $row['stay_id'], array_map( 'intval', $stay_ids ), true ) ) {
				$out[] = $this->event_row( $row );
			}
		}
		return Replay::sort_events( $out );
	}

	public function order_events( array $stay_ids ) {
		$out = array();
		foreach ( $this->events as $row ) {
			$note = (string) $row['note'];
			if ( 'sold' === (string) $row['type'] && in_array( (int) $row['stay_id'], array_map( 'intval', $stay_ids ), true ) && ( 0 === strpos( $note, 'order:' ) || 0 === strpos( $note, 'undo of #' ) ) ) {
				$out[] = $this->event_row( $row );
			}
		}
		return Replay::sort_events( $out );
	}

	public function sale_note_events( array $stay_ids ) {
		$out = array();
		foreach ( $this->events as $row ) {
			if ( 'note' === (string) $row['type'] && 0 === strpos( (string) $row['note'], 'sale_ready:' ) && in_array( (int) $row['stay_id'], array_map( 'intval', $stay_ids ), true ) ) {
				$out[] = $this->event_row( $row );
			}
		}
		return Replay::sort_events( $out );
	}

	public function order_ids_shipped_since( $since_utc ) {
		$out = array();
		foreach ( $this->events as $row ) {
			$order = \FisHotel\Misc\Sections\Clean_Room\Reserve::parse_note( $row['note'] );
			if ( 'sold' === (string) $row['type'] && $order && strcmp( (string) $row['created_at'], (string) $since_utc ) >= 0 ) {
				$out[ $order['order_id'] ] = $order['order_id'];
			}
		}
		return array_values( $out );
	}

	public function event( $id ) {
		return isset( $this->events[ (int) $id ] ) ? $this->event_row( $this->events[ (int) $id ] ) : null;
	}

	/**
	 * Insert an event WITHOUT replaying: the other phone's write landing
	 * between this phone's read and write. Returns the event id.
	 */
	public function append_only( $stay_id, array $event ) {
		$type = (string) ( $event['type'] ?? '' );
		if ( ! isset( $this->stays[ (int) $stay_id ] ) || ! in_array( $type, Replay::TYPES, true ) ) {
			return false;
		}
		// As the real record_event(): the setups the tanks are tied to — and nothing lands in a free slot.
		$from   = ! empty( $event['from_tank_id'] ) ? (int) $event['from_tank_id'] : 0;
		$to     = ! empty( $event['to_tank_id'] ) ? (int) $event['to_tank_id'] : 0;
		$setups = Store::event_setups( $type, $from, $to, $this->slot_setups() );
		if ( false === $setups ) {
			return false;
		}
		$id = $this->next_event++;

		$this->events[ $id ] = array(
			'id'            => $id,
			'stay_id'       => (int) $stay_id,
			'type'          => $type,
			'qty'           => isset( $event['qty'] ) && null !== $event['qty'] ? (int) $event['qty'] : null,
			'from_tank_id'  => $from > 0 ? $from : null,
			'to_tank_id'    => $to > 0 ? $to : null,
			'note'          => (string) ( $event['note'] ?? '' ),
			'event_at'      => '' !== (string) ( $event['event_at'] ?? '' ) ? Store::utc_datetime( $event['event_at'] ) : $this->event_now(),
			'actor_id'      => (int) ( $event['actor_id'] ?? 0 ),
			'source'        => in_array( (string) ( $event['source'] ?? '' ), Store::STAY_SOURCES, true ) ? (string) $event['source'] : 'manual',
			'created_at'    => ! empty( $event['created_at'] ) ? Store::utc_datetime( $event['created_at'] ) : $this->stamp(),
			'from_setup_id' => $setups['from'],
			'to_setup_id'   => $setups['to'],
		);

		return $id;
	}

	/**
	 * Seams for the tie's tests (Tie): a note that cannot be written, a line
	 * that cannot be linked, and a group another order's line takes between
	 * the tie's read and its write (stay id => that line id).
	 */
	public $fail_notes         = false;
	public $fail_create_stay   = false;
	public $fail_set_line_stay = false;
	public $fail_unclaim       = false;
	public $claim_race_ids     = array();

	public function record_event( $stay_id, array $event, $today, array $settings ) {
		if ( $this->fail_notes && 'note' === (string) ( $event['type'] ?? '' ) ) {
			return false;
		}
		// As the real record_event(): no group comes back to life in a slot whose setup is gone.
		$slots  = $this->slot_setups();
		$setups = Store::event_setups( (string) ( $event['type'] ?? '' ), (int) ( $event['from_tank_id'] ?? 0 ), (int) ( $event['to_tank_id'] ?? 0 ), $slots );
		if ( false !== $setups && $slots && in_array( (string) ( $event['type'] ?? '' ), Store::RAISING_TYPES, true ) ) {
			$stay = $this->stay( (int) $stay_id, $today, $settings );
			if ( $stay && isset( $slots[ (int) $stay['tank_id'] ] ) && Store::slot_revival( $stay, Store::event_with_setups( $event, $setups ), $slots, $today, $this->replay_opts( $settings ) ) ) {
				return false;
			}
		}
		$id = $this->append_only( $stay_id, $event );
		if ( ! $id ) {
			return false;
		}
		$state = $this->replay( (int) $stay_id, $today, $settings );

		do_action( 'fishotel_cleanroom_event_recorded', (int) $stay_id, $id, $this->events[ $id ], $state ); // As the real Store.

		return array(
			'event_id'  => $id,
			'state'     => $state,
			'overdrawn' => ! empty( $state['overdrawn'] ),
		);
	}

	public function replay_opts( array $settings ) {
		return array_merge( Settings::replay_opts( $settings ), array( 'tank_areas' => $this->tank_areas() ) );
	}

	public function replay( $stay_id, $today, array $settings ) {
		$stay = $this->stay( (int) $stay_id, $today, $settings );
		if ( ! $stay ) {
			return array();
		}
		$state = Replay::state( $stay, $stay['events'], $today, $this->replay_opts( $settings ) );

		$row                    = &$this->stays[ (int) $stay_id ];
		$row['qty_arrived']     = (int) $state['qty_arrived'];
		$row['qty_live']        = (int) $state['qty_live'];
		$row['checkin_date']    = Store::cached_checkin( $state );
		$row['cleared_date']    = $state['cleared_date'];
		$row['sale_ready_date'] = $state['sale_ready_override'];
		$row['qt_start_date']   = Replay::is_date( $state['qt_start_override'] ?? null ) ? (string) $state['qt_start_override'] : null;
		$row['closed_date']     = $state['closed_date'];
		$row['status']          = $state['stored_status'];
		$row['tank_id']         = $state['tank_id'];
		$row['updated_at']      = $this->stamp();
		unset( $row );

		return $state;
	}

	public function state_before( array $stay, $event_id, $today, array $settings ) {
		$before = array();
		foreach ( Replay::sort_events( (array) ( $stay['events'] ?? array() ) ) as $event ) {
			if ( (int) $event['id'] === (int) $event_id ) {
				break;
			}
			$before[] = $event;
		}
		return Replay::state( $stay, $before, $today, $this->replay_opts( $settings ) );
	}

	public function undo_event( array $stay, array $event, array $base, $today, array $settings ) {
		$events = isset( $stay['events'] ) && is_array( $stay['events'] ) ? $stay['events'] : $this->events( (int) $stay['id'] );
		if ( Replay::is_undone( $events, (int) $event['id'] ) ) {
			return null;
		}
		if ( ( ! empty( $event['from_setup_id'] ) || ! empty( $event['to_setup_id'] ) ) && Store::setup_gone( $event, $this->slot_setups() ) ) {
			return false;
		}
		$before = $this->state_before( array_merge( $stay, array( 'events' => $events ) ), (int) $event['id'], $today, $settings );
		$now    = in_array( (string) ( $event['type'] ?? '' ), array( 'count', 'arrival' ), true ) ? Replay::state( $stay, $events, $today, $this->replay_opts( $settings ) ) : array(); // A count is undone by its change; an arrival's Undo may put its group back in its tank (0.46.37).
		$comp   = Replay::compensating( $event, $before, $now );
		if ( ! $comp ) {
			return null;
		}
		if ( ! empty( $comp['to_tank_id'] ) && 'arrival' === (string) $comp['type'] && array_key_exists( (int) $comp['to_tank_id'], (array) $this->slot_setups() ) ) {
			$comp['to_tank_id'] = null; // A temporary tank: the group stays where it is (its count's Undo brings the fish back there).
		}
		if ( 'count' === (string) $comp['type'] ) {
			$back = Store::count_back_tank( $this, array_merge( $stay, array( 'events' => $events ) ), (int) $event['id'], $today );
			if ( $back > 0 ) {
				$comp['to_tank_id'] = $back; // As the real Store.
			}
		}
		// A count's Undo is a step back from the fish now, so it sorts after every event on the group,
		// also one stamped later than now (a server clock that went back): never before what it counted in.
		$at = 'count' === (string) $comp['type'] ? Replay::after_events( $events, $this->event_now(), $this->event_now() ) : $this->event_now();
		return $this->record_event( (int) $stay['id'], array_merge( $base, $comp, array( 'event_at' => $at ) ), $today, $settings );
	}

	public function split_stay( array $stay, $qty, array $to_tank, array $base, $today, array $settings, $reason = '', $at = '' ) {
		$qty = (int) $qty;
		if ( $qty < 1 || $qty >= (int) $stay['qty_live'] ) {
			return false;
		}
		// As the real Store: the same sister row and the same events, in the same order.
		$sister = $this->create_stay( Store::sister_fields( $stay, $base ) );
		$events = isset( $stay['events'] ) && is_array( $stay['events'] ) ? $stay['events'] : (array) $this->events( (int) $stay['id'] );
		$ids    = array();
		foreach ( Store::split_events( $stay, (int) $sister, $qty, (int) $to_tank['id'], $base, '' !== (string) $at ? (string) $at : Replay::after_events( $events, $this->event_now(), $this->event_now() ), $reason ) as $step ) {
			$written = $this->record_event( $step['stay_id'], $step['event'], $today, $settings );
			if ( $written && $step['undo'] ) {
				$ids[] = $written['event_id'];
			}
		}

		return array(
			'stay_id'   => (int) $sister,
			'event_ids' => $ids,
		);
	}

	/* ---- tank logs, species, aliases ------------------------------ */

	public function log_tank( $tank_id, array $log ) {
		if ( ! $this->tank( $tank_id ) ) {
			return false;
		}
		return $this->insert_log( (int) $tank_id, null, $log );
	}

	public function log_building( $building_id, array $log ) {
		if ( ! $this->building( $building_id ) ) {
			return false;
		}
		return $this->insert_log( 0, (int) $building_id, $log );
	}

	public function log_dose( $building_id, $tank_id, $medication, $amount, $unit, $note = '', $actor_id = 0, $source = 'manual', $logged_at = '' ) {
		$note = trim( (string) $note );
		$log  = array(
			'kind'     => 'dose',
			'value'    => (float) $amount,
			'note'     => Protocol::dose_text( $medication, $amount, $unit ) . ( '' !== $note ? ' · ' . $note : '' ),
			'actor_id' => (int) $actor_id,
			'source'   => (string) $source,
		);
		if ( '' !== (string) $logged_at ) {
			$log['logged_at'] = (string) $logged_at;
		}
		return (int) $tank_id > 0 ? $this->log_tank( (int) $tank_id, $log ) : $this->log_building( (int) $building_id, $log );
	}

	private function insert_log( $tank_id, $building_id, array $log ) {
		$id    = $this->next_log++;
		$slots = $this->slot_setups();

		$this->logs[ $id ] = array(
			'id'          => $id,
			'tank_id'     => (int) $tank_id,
			'building_id' => (int) $building_id > 0 ? (int) $building_id : null,
			// As the real Store: an entry on a slot belongs to the setup that stands there now.
			'setup_id'    => (int) $tank_id > 0 && ! empty( $slots[ (int) $tank_id ] ) ? (int) $slots[ (int) $tank_id ] : null,
			'kind'        => in_array( (string) ( $log['kind'] ?? '' ), Store::LOG_KINDS, true ) ? (string) $log['kind'] : 'note',
			'value'       => isset( $log['value'] ) && null !== $log['value'] && is_numeric( $log['value'] ) ? round( (float) $log['value'], 3 ) : null,
			'note'        => substr( (string) ( $log['note'] ?? '' ), 0, 2000 ),
			'logged_at'   => Store::utc_datetime( $log['logged_at'] ?? '' ),
			'actor_id'    => (int) ( $log['actor_id'] ?? 0 ),
			'source'      => in_array( (string) ( $log['source'] ?? '' ), Store::SOURCES, true ) ? (string) $log['source'] : 'manual',
			// As the real Store: the clock (a test seam: a 'created_at' in the log is kept, to write a late entry).
			'created_at'  => isset( $log['created_at'] ) && '' !== (string) $log['created_at'] ? (string) $log['created_at'] : $this->stamp(),
		);

		return $id;
	}

	/**
	 * Today's logs by tank, a building-level log under every tank of its
	 * building (Store::spread_logs) — the same rows the real Store hands
	 * Protocol::todo().
	 */
	public function logs_on_date( $date ) {
		return Store::spread_logs( $this->day_logs( $date ), $this->tanks() );
	}

	/**
	 * The day's log rows as written, oldest first (Store::day_logs()).
	 */
	public function day_logs( $date ) {
		list( $start, $end ) = Store::site_day_bounds( $date );
		$rows                = array();
		foreach ( $this->logs as $row ) {
			if ( strcmp( $row['logged_at'], $start ) >= 0 && strcmp( $row['logged_at'], $end ) <= 0 ) {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Every log row from a site day on, the feeding left out, oldest first
	 * (Store::logs_since()). Counts its calls (one query on the real Store).
	 */
	public function logs_since( $from ) {
		$this->reads['logs_since'] = ( $this->reads['logs_since'] ?? 0 ) + 1;
		if ( ! Replay::is_date( $from ) ) {
			return array();
		}
		list( $start ) = Store::site_day_bounds( (string) $from );
		$rows          = array();
		foreach ( $this->logs as $row ) {
			if ( strcmp( $row['logged_at'], $start ) >= 0 && 'feed' !== (string) $row['kind'] ) {
				$rows[] = array_intersect_key( $row, array_flip( array( 'id', 'tank_id', 'building_id', 'setup_id', 'kind', 'value', 'note', 'logged_at', 'created_at' ) ) );
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				$c = strcmp( $a['logged_at'], $b['logged_at'] );
				return 0 !== $c ? $c : $a['id'] - $b['id'];
			}
		);
		return $rows;
	}

	/**
	 * The events of a set of groups, oldest first (Store::clock_events()).
	 * Counts its calls.
	 */
	public function clock_events( array $stay_ids ) {
		$this->reads['clock_events'] = ( $this->reads['clock_events'] ?? 0 ) + 1;
		$ids                         = array_map( 'intval', $stay_ids );
		$out                         = array();
		foreach ( $this->events as $row ) {
			if ( in_array( (int) $row['stay_id'], $ids, true ) ) {
				$out[] = Store::clock_event( $row );
			}
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$c = strcmp( $a['event_at'], $b['event_at'] );
				return 0 !== $c ? $c : $a['id'] - $b['id'];
			}
		);
		return $out;
	}

	/**
	 * How many times each counted reader was called (logs_since, clock_events).
	 *
	 * @var int[]
	 */
	public $reads = array();

	/**
	 * A test seam: true = room() reads nothing for the missed steps (the
	 * list exactly as 0.46.38 built it), to compare a page with and without.
	 *
	 * @var bool
	 */
	public $missed_off = false;

	/**
	 * As the real Store (0.46.39): what the missed steps read, kept until
	 * something they read changes. The real Store clears it on its own
	 * writes; here a test may also change the arrays by hand, so the data
	 * itself is the key.
	 *
	 * @var array<string, array>
	 */
	private $missed_memo = array();

	/** Store::missed_generation(): here, a fingerprint of everything the missed steps read. */
	public function missed_generation() {
		return md5( serialize( array( $this->tanks, $this->stays, $this->events, $this->logs, $this->setups, $this->buildings ) ) );
	}

	/** Store::early_rows() (0.46.42): log rows by id. Counts its calls. */
	public function early_rows( array $ids ) {
		$this->reads['early_rows'] = ( $this->reads['early_rows'] ?? 0 ) + 1;
		$out                       = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( isset( $this->logs[ $id ] ) ) {
				$out[] = array_intersect_key( $this->logs[ $id ], array_flip( array( 'id', 'note', 'created_at' ) ) );
			}
		}
		return $out;
	}

	/** Store::early_notes(): the record notes of one order, found in the log. Counts its calls. */
	public function early_notes( $order_id ) {
		$this->reads['early_notes'] = ( $this->reads['early_notes'] ?? 0 ) + 1;
		$out                        = array();
		foreach ( $this->logs as $row ) {
			$mark = \FisHotel\Misc\Sections\Clean_Room\Early_Qt::parse( (string) $row['note'] );
			if ( 'note' === (string) $row['kind'] && null !== $mark && $mark['order'] === (int) $order_id ) {
				$out[] = array_intersect_key( $row, array_flip( array( 'id', 'note', 'created_at' ) ) );
			}
		}
		return $out;
	}

	/** Store::early_generation(): here, a fingerprint of what the stand-ins are read from. */
	public function early_generation() {
		return md5( serialize( array( $this->orders, $this->lines, $this->logs, $this->events, $this->tanks, $this->setups, $this->buildings, get_option( \FisHotel\Misc\Sections\Clean_Room\Splits::OPTION ) ) ) );
	}

	/** Store::missed_closed(): the groups closed on or after a day. */
	public function missed_closed( $from ) {
		$out = array();
		foreach ( $this->stays as $row ) {
			if ( 'closed' === (string) $row['status'] && strcmp( (string) ( $row['closed_date'] ?? '' ), (string) $from ) >= 0 ) {
				$out[] = array_intersect_key( $row, array_flip( array( 'id', 'checkin_date', 'qt_start_date', 'tank_id', 'status' ) ) );
			}
		}
		return $out;
	}

	/** Store::missed_rows(): the tank log from a day and the events of some groups, once until they change. */
	public function missed_rows( $from, array $ids ) {
		$key = (string) $from . '|' . implode( ',', array_map( 'intval', $ids ) ) . '|' . md5( serialize( array( $this->logs, $this->events ) ) );
		if ( ! isset( $this->missed_memo[ $key ] ) ) {
			$this->missed_memo = array(
				$key => array(
					'logs'   => $this->logs_since( (string) $from ),
					'events' => $this->clock_events( $ids ),
				),
			);
		}
		return $this->missed_memo[ $key ];
	}

	/**
	 * The latest log entries (every tank, or one), newest first, hydrated.
	 */
	public function tank_logs( $tank_id = 0, $limit = 50 ) {
		$out = array();
		foreach ( array_reverse( $this->logs, true ) as $row ) {
			if ( (int) $tank_id > 0 && (int) $row['tank_id'] !== (int) $tank_id ) {
				continue;
			}
			$building = $row['building_id'] ? $this->building( $row['building_id'] ) : null;
			$tank     = $row['tank_id'] ? $this->tank( $row['tank_id'] ) : null;
			$out[]    = Store::hydrate_log(
				array_merge(
					$row,
					array(
						'tank_number'     => $tank ? $tank['number'] : null,
						'building_number' => $building ? $building['number'] : null,
						'actor_name'      => '',
					)
				)
			);
			if ( count( $out ) >= max( 1, (int) $limit ) ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * The import markers already on a batch's logs (Store::imported_log_keys()).
	 */
	public function imported_log_keys( $ref ) {
		$rows = array();
		foreach ( $this->logs as $row ) {
			if ( 'import' === $row['source'] && false !== strpos( $row['note'], Import::MARKER . trim( (string) $ref ) . '#' ) ) {
				$rows[] = $row;
			}
		}
		return Store::log_keys( $rows );
	}

	/**
	 * The last dose per medication per building (Store::latest_doses()).
	 */
	public function latest_doses( $limit = 500 ) {
		$out = array();
		foreach ( array_reverse( $this->logs, true ) as $row ) {
			if ( 'dose' !== $row['kind'] || ! empty( $row['setup_id'] ) ) {
				continue; // A dose on a slot is that setup's own (setup_doses()).
			}
			$building = $row['building_id'] ? (int) $row['building_id'] : 0;
			if ( ! $building && $row['tank_id'] ) {
				$tank     = $this->tank( $row['tank_id'] );
				$building = $tank ? (int) $tank['building_id'] : 0;
			}
			$key = Protocol::medication_key( $row['note'] );
			if ( $building <= 0 || null === $key || isset( $out[ $building ][ $key ] ) ) {
				continue;
			}
			$out[ $building ][ $key ] = array(
				'label'     => Protocol::medication_label( $key ),
				'note'      => $row['note'],
				'logged_at' => $row['logged_at'],
			);
		}
		return $out;
	}

	/**
	 * Products of $products that are in NO fish category (ids): the shop
	 * has them, but the fish search, the name index and the candidate list
	 * do not read them.
	 *
	 * @var int[]
	 */
	public $not_fish = array();

	public function fish_product_names() {
		return array_map( 'strval', array_diff_key( $this->products, array_flip( $this->not_fish ) ) );
	}

	/** As the real store: the products called exactly like a name, any category, the trash left out, oldest first. */
	public function products_titled( array $titles ) {
		$keys = array_map( array( Species::class, 'key' ), $titles );
		$ids  = array_keys( $this->products );
		sort( $ids );
		$out = array();
		foreach ( $ids as $id ) {
			$status = isset( $this->product_statuses[ $id ] ) ? (string) $this->product_statuses[ $id ] : 'publish';
			$key    = Species::key( (string) $this->products[ $id ] );
			if ( 'trash' !== $status && in_array( $key, $keys, true ) ) {
				$out[ $key ][] = (int) $id;
			}
		}
		return $out;
	}

	/** As the real store: the products outside the fish categories whose title has every word. */
	public function products_elsewhere( $term, $limit = 3 ) {
		$words = array_values( array_filter( (array) preg_split( '/\s+/', trim( (string) $term ) ), 'strlen' ) );
		$out   = array();
		foreach ( $this->not_fish as $id ) {
			$title  = isset( $this->products[ $id ] ) ? (string) $this->products[ $id ] : '';
			$status = isset( $this->product_statuses[ $id ] ) ? (string) $this->product_statuses[ $id ] : 'publish';
			$every  = '' !== $title && 'trash' !== $status && (bool) $words;
			foreach ( $words as $word ) {
				$every = $every && false !== stripos( $title, $word );
			}
			if ( $every ) {
				$out[] = array(
					'product_id' => (int) $id,
					'name'       => $title,
					'status'     => $status,
				);
			}
		}
		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	public function search_hint( $term, array $items ) {
		if ( Order_Fish::lists_answered( $items ) ) {
			return '';
		}
		return Species::elsewhere_hint( $this->products_elsewhere( $term ), Store::FISH_CATEGORIES );
	}

	/**
	 * The named locks held (name => true) — a test sets one to stand for
	 * another request at work. $has_locks false: a database without them.
	 *
	 * @var array<string, bool>
	 */
	public $locks     = array();
	public $has_locks = true;

	public function lock( $name ) {
		if ( ! $this->has_locks ) {
			return null;
		}
		if ( isset( $this->locks[ (string) $name ] ) ) {
			return false;
		}
		$this->locks[ (string) $name ] = true;
		return true;
	}

	public function unlock( $name ) {
		unset( $this->locks[ (string) $name ] );
	}

	public function product_title( $product_id ) {
		return isset( $this->products[ (int) $product_id ] ) ? (string) $this->products[ (int) $product_id ] : '';
	}

	public function product_titles( array $ids ) {
		$out = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( isset( $this->products[ $id ] ) ) {
				$out[ $id ] = (string) $this->products[ $id ];
			}
		}
		return $out;
	}

	/**
	 * The post status of a product, seeded by a test (id => status): a
	 * product of $products without one is published; 'trash' is a product
	 * in the trash, and one that was deleted is simply not in $products.
	 *
	 * @var string[]
	 */
	public $product_statuses = array();

	/**
	 * The meta of products, seeded by a test or by a test's shop: id => array( key => value ).
	 *
	 * @var array[]
	 */
	public $product_meta = array();

	/** How often the statuses were read: the mark costs ONE read per page, never one per row. */
	public $status_reads = 0;

	public function product_statuses( array $ids ) {
		$this->status_reads++;
		$out = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( isset( $this->products[ $id ] ) ) {
				$out[ $id ] = isset( $this->product_statuses[ $id ] ) ? (string) $this->product_statuses[ $id ] : 'publish';
			}
		}
		return $out;
	}

	/** A product's own scientific name (Store::product_sci()): its "_fh_scientific_name" meta. */
	public function product_sci( $product_id ) {
		return isset( $this->product_meta[ (int) $product_id ]['_fh_scientific_name'] ) ? trim( (string) $this->product_meta[ (int) $product_id ]['_fh_scientific_name'] ) : '';
	}

	public function product_with_meta( $meta_key, $meta_value ) {
		$ids = array_keys( $this->products );
		sort( $ids );
		foreach ( $ids as $id ) {
			$status = isset( $this->product_statuses[ $id ] ) ? (string) $this->product_statuses[ $id ] : 'publish';
			if ( 'trash' !== $status && isset( $this->product_meta[ $id ][ $meta_key ] ) && (string) $this->product_meta[ $id ][ $meta_key ] === (string) $meta_value ) {
				return (int) $id;
			}
		}
		return 0;
	}

	public function add_alias( $alias, $product_id, $species ) {
		$alias = strtolower( trim( preg_replace( '/\s+/', ' ', (string) $alias ) ) );
		if ( '' === $alias ) {
			return false;
		}
		$this->aliases[ $alias ] = array(
			'product_id' => (int) $product_id > 0 ? (int) $product_id : null,
			'species'    => (string) $species,
		);
		return true;
	}

	/**
	 * The species of the latest stays, newest first (Store::recent_species()).
	 */
	public function recent_species( $limit = 10 ) {
		$out  = array();
		$seen = array();
		foreach ( array_reverse( $this->stays, true ) as $row ) {
			$key = strtolower( (string) $row['species'] );
			if ( '' === $key || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'species'    => (string) $row['species'],
				'product_id' => $row['product_id'],
			);
			if ( count( $out ) >= max( 1, (int) $limit ) ) {
				break;
			}
		}
		return $out;
	}

	public function last_event() {
		return $this->events ? $this->event_row( end( $this->events ) ) : null;
	}

	public function event_count() {
		return count( $this->events );
	}

	/**
	 * The product list in the shape Store::fish_products() returns.
	 */
	private function fish_products() {
		$out = array();
		foreach ( $this->searched_products() as $id => $title ) {
			$out[] = array(
				'product_id' => (int) $id,
				'name'       => (string) $title,
				'common'     => '',
				'sci'        => '',
			);
		}
		return $out;
	}

	/**
	 * Products, aliases and species rows matching a term, deduped the
	 * way the real Store does (Store::fold_species_rows).
	 */
	public function species_suggestions( $term, $limit = 10 ) {
		$term = trim( (string) $term );
		if ( '' === $term ) {
			return array();
		}
		$items = array();
		foreach ( $this->aliases as $alias => $row ) {
			if ( false !== stripos( $alias, $term ) ) {
				$items[] = array(
					'product_id' => $row['product_id'],
					'name'       => '' !== $row['species'] ? $row['species'] : $alias,
					'common'     => '',
					'sci'        => '',
					'match'      => 'alias',
					'alias'      => $alias,
				);
			}
		}
		foreach ( $this->searched_products() as $id => $title ) {
			if ( false !== stripos( $title, $term ) ) {
				$items[] = array(
					'product_id' => (int) $id,
					'name'       => (string) $title,
					'common'     => '',
					'sci'        => '',
					'match'      => 'title',
					'alias'      => '',
				);
			}
		}
		$product_ids = array();
		foreach ( $items as $item ) {
			if ( ! empty( $item['product_id'] ) ) {
				$product_ids[] = (int) $item['product_id'];
			}
		}
		$rows = array();
		foreach ( $this->species as $row ) {
			if ( false !== stripos( $row['name'], $term ) || false !== stripos( $row['sci_name'], $term ) || ( $row['product_id'] && in_array( (int) $row['product_id'], $product_ids, true ) ) ) {
				$rows[] = $row;
			}
		}
		$found = array_slice( Store::fold_species_rows( $items, $rows ), 0, max( 1, (int) $limit ) );
		if ( $found ) {
			return $found;
		}
		// Nothing letter for letter: the near matches, as the real store — a species row with its own fields.
		$near = Species::near( $term, $this->species_candidates(), $limit );
		$rows = array();
		foreach ( $near as $index => $item ) {
			$row = empty( $item['product_id'] ) ? $this->species_by_name( (string) $item['name'] ) : null;
			if ( $row ) {
				$near[ $index ] = array_merge( Species::suggestion( $row ), array( 'match' => 'near' ) );
			}
		}
		foreach ( $this->species as $row ) {
			if ( $row['product_id'] && in_array( (int) $row['product_id'], array_map( 'intval', array_column( $near, 'product_id' ) ), true ) ) {
				$rows[] = $row;
			}
		}
		return array_slice( Store::fold_species_rows( $near, $rows ), 0, max( 1, (int) $limit ) );
	}

	/**
	 * The section's own search boxes (Store::fish_search()): the lists,
	 * then the fish only a fish order line or a group in a tank names.
	 */
	public function fish_search( $term, $limit = 10 ) {
		$term = trim( (string) $term );
		if ( '' === $term ) {
			return array();
		}
		$limit = max( 1, min( 50, (int) $limit ) );
		return Order_Fish::place( $this->species_suggestions( $term, $limit ), $this->order_fish(), $term, $limit );
	}

	/**
	 * The fish only a fish order line or a group in a tank names
	 * (Store::order_fish(), without its transient): EVERY line and every
	 * stay is handed over, so the rule itself (Order_Fish::offered())
	 * leaves out the closed orders, the linked lines, the "??" fish and
	 * the groups that are gone.
	 */
	public function order_fish() {
		$lines = array();
		foreach ( $this->lines as $line ) {
			$order   = isset( $this->orders[ (int) $line['order_id'] ] ) ? $this->orders[ (int) $line['order_id'] ] : null;
			$stay_id = (int) ( $line['stay_id'] ?? 0 );
			$lines[] = array_merge(
				$line,
				array(
					'order_ref'       => $order ? (string) $order['ref'] : '',
					'order_status'    => $order ? (string) $order['status'] : 'closed',
					'stay_product_id' => isset( $this->stays[ $stay_id ] ) ? $this->existing_product( $this->stays[ $stay_id ]['product_id'] ) : null,
				)
			);
		}
		$stays = array();
		foreach ( $this->stays as $stay ) {
			$tank    = ! empty( $stay['tank_id'] ) ? $this->tank( (int) $stay['tank_id'] ) : null;
			$line_id = (int) ( $stay['order_line_id'] ?? 0 );
			$stays[] = array_merge(
				$stay,
				array(
					'product_id'      => $this->existing_product( $stay['product_id'] ?? null ),
					'tank_number'     => $tank ? (int) $tank['number'] : 0,
					'sci_name'        => isset( $this->lines[ $line_id ] ) ? (string) $this->lines[ $line_id ]['sci_name'] : '',
					'line_species_id' => isset( $this->lines[ $line_id ] ) ? $this->lines[ $line_id ]['species_id'] : null,
				)
			);
		}
		return Order_Fish::offered( $lines, $stays, Order_Fish::known( array_values( $this->searched_products() ), array_column( $this->species, 'name' ) ) );
	}

	/**
	 * A product id as Store::order_fish() reads it: the id while the
	 * product exists, null once it is in the trash or deleted
	 * (No_Product::GONE — spelled out here: the Requests section's tests
	 * load this stand-in without that class).
	 */
	private function existing_product( $product_id ) {
		$id = (int) $product_id;
		if ( $id <= 0 || ! isset( $this->products[ $id ] ) ) {
			return null;
		}
		return in_array( isset( $this->product_statuses[ $id ] ) ? (string) $this->product_statuses[ $id ] : 'publish', array( 'trash', 'auto-draft' ), true ) ? null : $id;
	}

	/**
	 * The products the fish search reads (Store::product_select()): in a
	 * fish category, and not in the trash.
	 *
	 * @return array<int, string> id => title.
	 */
	private function searched_products() {
		$out = array();
		foreach ( array_diff_key( $this->products, array_flip( $this->not_fish ) ) as $id => $title ) {
			if ( null !== $this->existing_product( $id ) ) {
				$out[ (int) $id ] = (string) $title;
			}
		}
		return $out;
	}

	/**
	 * The parser candidates: products merged with the species rows, then
	 * the same variant building as the real Store.
	 */
	public function species_candidates() {
		$merged = Species::merge_candidates( $this->fish_products(), array_values( $this->species ) );
		$out    = array();
		foreach ( $merged as $entry ) {
			$variants = array( array( 'text' => $entry['name'], 'kind' => 'title' ) );
			foreach ( Store::split_names( $entry['common'] ) as $name ) {
				$variants[] = array( 'text' => $name, 'kind' => 'common' );
			}
			if ( '' !== trim( (string) $entry['sci'] ) ) {
				$variants[] = array( 'text' => $entry['sci'], 'kind' => 'sci' );
			}
			$out[] = array(
				'product_id' => $entry['product_id'],
				'name'       => $entry['name'],
				'variants'   => $variants,
			);
		}
		// Aliases: onto their product or their species, else a candidate of their own — as the real Store.
		foreach ( $this->aliases as $alias => $row ) {
			$variant = array( 'text' => (string) $alias, 'kind' => 'alias' );
			foreach ( $out as $index => $entry ) {
				if ( ( $row['product_id'] && (int) $entry['product_id'] === (int) $row['product_id'] ) || ( ! $row['product_id'] && Species::key( $entry['name'] ) === Species::key( $row['species'] ) ) ) {
					$out[ $index ]['variants'][] = $variant;
					continue 2;
				}
			}
			$out[] = array(
				'product_id' => $row['product_id'],
				'name'       => '' !== $row['species'] ? $row['species'] : (string) $alias,
				'variants'   => array( $variant ),
			);
		}
		return $out;
	}

	/* ---- species master ------------------------------------------- */

	public function species_list( array $filters = array(), $limit = 50, $offset = 0 ) {
		$out = array();
		foreach ( $this->species as $row ) {
			if ( ! Species::matches( $row, (string) ( $filters['search'] ?? '' ) ) ) {
				continue;
			}
			if ( isset( $filters['group'] ) && '' !== trim( (string) $filters['group'] ) && $row['group_name'] !== trim( (string) $filters['group'] ) ) {
				continue;
			}
			$out[] = $row;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);
		return array_slice( $out, max( 0, (int) $offset ), max( 1, (int) $limit ) );
	}

	public function species_count( array $filters = array() ) {
		return count( $this->species_list( $filters, PHP_INT_MAX, 0 ) );
	}

	public function species( $id ) {
		return isset( $this->species[ (int) $id ] ) ? $this->species[ (int) $id ] : null;
	}

	public function species_by_name( $name ) {
		$key = Species::key( $name );
		if ( '' === $key ) {
			return null;
		}
		foreach ( $this->species as $row ) {
			if ( Species::key( $row['name'] ) === $key ) {
				return $row;
			}
		}
		return null;
	}

	public function species_by_product( $product_id ) {
		foreach ( $this->species as $row ) {
			if ( (int) $product_id > 0 && (int) $row['product_id'] === (int) $product_id ) {
				return $row;
			}
		}
		return null;
	}

	public function species_brief() {
		return $this->species_list( array(), PHP_INT_MAX, 0 );
	}

	public function species_groups() {
		$out = array();
		foreach ( $this->species as $row ) {
			if ( '' !== $row['group_name'] && ! in_array( $row['group_name'], $out, true ) ) {
				$out[] = $row['group_name'];
			}
		}
		sort( $out );
		return $out;
	}

	public function save_species( array $fields ) {
		if ( '' === trim( (string) ( $fields['name'] ?? '' ) ) ) {
			return false;
		}
		$id    = (int) ( $fields['id'] ?? 0 );
		$other = $this->species_by_name( $fields['name'] );
		if ( $other && (int) $other['id'] !== $id ) {
			return false; // The unique key.
		}
		$now = $this->stamp();
		if ( $id <= 0 || ! isset( $this->species[ $id ] ) ) {
			$id                  = $this->next_species++;
			$fields['created_at'] = $now;
		} else {
			$fields['created_at'] = $this->species[ $id ]['created_at'];
		}
		$fields['id']         = $id;
		$fields['updated_at'] = $now;
		$this->species[ $id ] = Store::hydrate_species( $fields );
		return $id;
	}

	public function delete_species( $id ) {
		if ( ! isset( $this->species[ (int) $id ] ) ) {
			return false;
		}
		foreach ( $this->lines as $line ) {
			if ( (int) $line['species_id'] === (int) $id ) {
				return 'referenced';
			}
		}
		unset( $this->species[ (int) $id ] );
		return true;
	}

	public function link_species_product( $id, $product_id ) {
		if ( ! isset( $this->species[ (int) $id ] ) ) {
			return false;
		}
		$this->species[ (int) $id ]['product_id'] = (int) $product_id > 0 ? (int) $product_id : null;
		return true;
	}

	public function open_stay_counts() {
		$out = array( 'product' => array(), 'name' => array() );
		foreach ( $this->stays as $row ) {
			if ( 'closed' === $row['status'] ) {
				continue;
			}
			if ( ! empty( $row['product_id'] ) ) {
				$out['product'][ (int) $row['product_id'] ] = ( $out['product'][ (int) $row['product_id'] ] ?? 0 ) + 1;
			}
			$key                 = Species::key( $row['species'] );
			$out['name'][ $key ] = ( $out['name'][ $key ] ?? 0 ) + 1;
		}
		return $out;
	}

	/* ---- fish orders ------------------------------------------ */

	private function order_row( array $row ) {
		$building = $row['building_id'] ? $this->building( $row['building_id'] ) : null;
		$count    = 0;
		foreach ( $this->lines as $line ) {
			if ( (int) $line['order_id'] === (int) $row['id'] ) {
				$count++;
			}
		}
		return Store::hydrate_order(
			array_merge(
				$row,
				array(
					'line_count'      => $count,
					'building_number' => $building ? $building['number'] : null,
					'building_name'   => $building ? $building['name'] : '',
				)
			)
		);
	}

	private function line_row( array $row ) {
		$species = $row['species_id'] && isset( $this->species[ (int) $row['species_id'] ] ) ? $this->species[ (int) $row['species_id'] ] : null;
		$stay    = $row['stay_id'] && isset( $this->stays[ (int) $row['stay_id'] ] ) ? $this->stays[ (int) $row['stay_id'] ] : null;
		$tank    = $row['tank_id'] ? $this->tank( $row['tank_id'] ) : null;
		return Store::hydrate_line(
			array_merge(
				$row,
				array(
					'species_per_box'    => $species ? $species['per_box'] : null,
					'species_group'      => $species ? $species['group_name'] : '',
					'species_product_id' => $species ? $species['product_id'] : null,
					'species_my_price'   => $species ? $species['my_price'] : null,
					'stay_live'          => $stay ? $stay['qty_live'] : null,
					'stay_status'        => $stay ? $stay['status'] : null,
					'stay_product_id'    => $stay ? ( $stay['product_id'] ?? null ) : null,
					'stay_species'       => $stay ? $stay['species'] : null,
					'tank_number'        => $tank ? $tank['number'] : null,
				)
			)
		);
	}

	private function order_sort_date( array $row ) {
		return (string) ( $row['received_date'] ?: ( $row['order_date'] ?: substr( (string) $row['created_at'], 0, 10 ) ) );
	}

	/** As the real store: a read returns the newest 500 headers at most. */
	const ORDERS_LIMIT = 500;

	public function orders( array $filters = array() ) {
		$out = array();
		foreach ( $this->orders as $row ) {
			$order = $this->order_row( $row );
			if ( ! empty( $filters['year'] ) && Stats::order_year( $order ) !== (int) $filters['year'] ) {
				continue;
			}
			if ( ! empty( $filters['status'] ) && $order['status'] !== (string) $filters['status'] ) {
				continue;
			}
			if ( ! empty( $filters['supplier'] ) && $order['supplier'] !== (string) $filters['supplier'] ) {
				continue;
			}
			if ( ! empty( $filters['open'] ) && 'closed' === $order['status'] ) {
				continue;
			}
			if ( isset( $filters['refs'] ) && ! in_array( strtolower( trim( (string) $order['ref'] ) ), array_map( 'strtolower', array_map( 'trim', array_map( 'strval', (array) $filters['refs'] ) ) ), true ) ) {
				continue;
			}
			if ( isset( $filters['ids'] ) && ! in_array( (int) $order['id'], array_map( 'intval', (array) $filters['ids'] ), true ) ) {
				continue;
			}
			$out[] = $order;
		}
		usort(
			$out,
			function ( $a, $b ) {
				return strcmp( $this->order_sort_date( $b ), $this->order_sort_date( $a ) ) ?: ( $b['id'] <=> $a['id'] );
			}
		);
		return array_slice( $out, 0, isset( $filters['limit'] ) ? max( 1, min( self::ORDERS_LIMIT, (int) $filters['limit'] ) ) : self::ORDERS_LIMIT );
	}

	public function order_years() {
		$years = array();
		foreach ( $this->orders as $row ) {
			$year = Stats::order_year( $this->order_row( $row ) );
			if ( $year ) {
				$years[ $year ] = true;
			}
		}
		$years = array_keys( $years );
		rsort( $years );
		return $years;
	}

	public function order_refs() {
		return array_values( array_map( static function ( $row ) { return $row['ref']; }, $this->orders ) );
	}

	public function order_pick_lists() {
		$out = array( 'suppliers' => array(), 'origins' => array() );
		foreach ( $this->orders as $row ) {
			if ( '' !== $row['supplier'] && ! in_array( $row['supplier'], $out['suppliers'], true ) ) {
				$out['suppliers'][] = $row['supplier'];
			}
			if ( '' !== $row['origin'] && ! in_array( $row['origin'], $out['origins'], true ) ) {
				$out['origins'][] = $row['origin'];
			}
		}
		sort( $out['suppliers'] );
		sort( $out['origins'] );
		return $out;
	}

	public function order( $id ) {
		if ( ! isset( $this->orders[ (int) $id ] ) ) {
			return null;
		}
		$order          = $this->order_row( $this->orders[ (int) $id ] );
		$order['lines'] = $this->order_lines( (int) $id );
		return $order;
	}

	public function order_by_ref( $ref ) {
		foreach ( $this->orders as $row ) {
			if ( $row['ref'] === trim( (string) $ref ) ) {
				return $this->order_row( $row );
			}
		}
		return null;
	}

	public function save_order( array $fields ) {
		if ( '' === trim( (string) ( $fields['ref'] ?? '' ) ) ) {
			return false;
		}
		$id    = (int) ( $fields['id'] ?? 0 );
		$other = $this->order_by_ref( $fields['ref'] );
		if ( $other && (int) $other['id'] !== $id ) {
			return false; // The unique key.
		}
		$now = $this->stamp();
		if ( $id <= 0 || ! isset( $this->orders[ $id ] ) ) {
			$id                   = $this->next_order++;
			$fields['created_at'] = $now;
		} else {
			$fields['created_at'] = $this->orders[ $id ]['created_at'];
			// The real save_order() never writes sale_date (the batch calendar does, through update_order_fields()).
			$fields['sale_date'] = $this->orders[ $id ]['sale_date'] ?? null;
			// …and writes the forum thread link only when the save carries it.
			if ( ! array_key_exists( 'forum_url', $fields ) ) {
				$fields['forum_url'] = $this->orders[ $id ]['forum_url'] ?? null;
			}
		}
		$fields['id']         = $id;
		$fields['updated_at'] = $now;
		$this->orders[ $id ]  = Store::hydrate_order( $fields );
		return $id;
	}

	public function update_order_fields( $id, array $fields ) {
		if ( ! isset( $this->orders[ (int) $id ] ) ) {
			return false;
		}
		foreach ( $fields as $key => $value ) {
			if ( in_array( $key, array( 'id', 'ref', 'created_at' ), true ) ) {
				continue;
			}
			$this->orders[ (int) $id ][ $key ] = $value;
		}
		$this->orders[ (int) $id ]['updated_at'] = $this->stamp();
		$this->orders[ (int) $id ]               = Store::hydrate_order( $this->orders[ (int) $id ] );
		return true;
	}

	public function delete_order( $id ) {
		if ( ! isset( $this->orders[ (int) $id ] ) ) {
			return false;
		}
		foreach ( $this->lines as $line ) {
			if ( (int) $line['order_id'] === (int) $id && ! empty( $line['stay_id'] ) ) {
				return 'referenced';
			}
		}
		foreach ( $this->lines as $line_id => $line ) {
			if ( (int) $line['order_id'] === (int) $id ) {
				unset( $this->lines[ $line_id ] );
			}
		}
		unset( $this->orders[ (int) $id ] );
		return true;
	}

	public function order_lines( $order_id ) {
		$by_order = $this->lines_for_orders( array( (int) $order_id ) );
		return isset( $by_order[ (int) $order_id ] ) ? $by_order[ (int) $order_id ] : array();
	}

	/** As the real store: the lines with a species-list id or one of the names (case-blind), with their order's fields. */
	public function lines_of_fish( $species_id, array $names, $limit = 5000 ) {
		$keys = array_map( array( Species::class, 'key' ), $names );
		$out  = array();
		foreach ( $this->lines as $row ) {
			if ( ! empty( $row['needs_id'] ) || ! isset( $this->orders[ (int) $row['order_id'] ] ) ) {
				continue;
			}
			if ( ! ( (int) $species_id > 0 && (int) $row['species_id'] === (int) $species_id ) && ! in_array( Species::key( (string) $row['species'] ), $keys, true ) ) {
				continue;
			}
			$order = $this->orders[ (int) $row['order_id'] ];
			$out[] = array_merge(
				$this->line_row( $row ),
				array(
					'order_ref'     => (string) $order['ref'],
					'order_status'  => (string) $order['status'],
					'order_date'    => $order['order_date'] ? (string) $order['order_date'] : null,
					'received_date' => $order['received_date'] ? (string) $order['received_date'] : null,
					'order_created' => (string) $order['created_at'],
				)
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return ( $a['order_id'] <=> $b['order_id'] ) ?: ( ( $a['sort'] <=> $b['sort'] ) ?: ( $a['id'] <=> $b['id'] ) );
			}
		);
		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	public function lines_for_orders( array $order_ids ) {
		$out = array();
		foreach ( $this->lines as $row ) {
			if ( in_array( (int) $row['order_id'], array_map( 'intval', $order_ids ), true ) ) {
				$out[ (int) $row['order_id'] ][] = $this->line_row( $row );
			}
		}
		foreach ( $out as &$lines ) {
			usort(
				$lines,
				static function ( $a, $b ) {
					return ( $a['sort'] <=> $b['sort'] ) ?: ( $a['id'] <=> $b['id'] );
				}
			);
		}
		unset( $lines );
		return $out;
	}

	public function save_order_lines( $order_id, array $lines ) {
		if ( ! isset( $this->orders[ (int) $order_id ] ) ) {
			return false;
		}
		$existing = array();
		foreach ( $this->lines as $id => $row ) {
			if ( (int) $row['order_id'] === (int) $order_id ) {
				$existing[ (int) $id ] = $row;
			}
		}
		$ids = array();
		foreach ( array_values( $lines ) as $sort => $line ) {
			$id      = (int) ( $line['id'] ?? 0 );
			$current = $id > 0 && isset( $existing[ $id ] ) ? $existing[ $id ] : null;
			$linked  = $current && ! empty( $current['stay_id'] );
			$row     = array(
				'order_id'     => (int) $order_id,
				'species_id'   => ! empty( $line['species_id'] ) ? (int) $line['species_id'] : null,
				'species'      => (string) ( $line['species'] ?? '' ),
				'sci_name'     => (string) ( $line['sci_name'] ?? '' ),
				'needs_id'     => ! empty( $line['needs_id'] ) ? 1 : 0,
				'label_name'   => $current ? ( $current['label_name'] ?? null ) : null, // Identify owns it (update_line_fields()).
				'sci_sent_as'  => $current ? ( $current['sci_sent_as'] ?? null ) : null, // Identify owns these two (0.46.38.1).
				'sci_sent_off' => $current ? (int) ( $current['sci_sent_off'] ?? 0 ) : 0,
				'size_slug'    => Store::size_or_null( $line['size_slug'] ?? null ),
				'size_label'   => null !== Store::size_or_null( $line['size_slug'] ?? null ) ? Store::size_or_null( $line['size_label'] ?? null ) : null,
				'qty_ordered'  => max( 0, (int) ( $line['qty_ordered'] ?? 0 ) ),
				'qty_received' => $linked ? $current['qty_received'] : ( isset( $line['qty_received'] ) && null !== $line['qty_received'] ? (int) $line['qty_received'] : null ),
				'per_box'      => isset( $line['per_box'] ) && null !== $line['per_box'] ? (int) $line['per_box'] : null,
				'box_no'       => Costing::box_no_in( $line['box_no'] ?? null ),
				'box_pct'      => Costing::box_pct_in( $line['box_pct'] ?? null ),
				'share_key'    => $current ? ( $current['share_key'] ?? null ) : null, // Box_Shares owns it (set_line_share_key()).
				'bags'         => isset( $line['bags'] ) && null !== $line['bags'] ? (int) $line['bags'] : null,
				'unit_price'   => isset( $line['unit_price'] ) && null !== $line['unit_price'] ? round( (float) $line['unit_price'], 4 ) : null,
				'worth'        => isset( $line['worth'] ) && null !== $line['worth'] ? round( (float) $line['worth'], 2 ) : null,
				'qty_doa'      => $linked ? (int) $current['qty_doa'] : max( 0, (int) ( $line['qty_doa'] ?? 0 ) ),
				'qty_survived' => $linked ? $current['qty_survived'] : ( isset( $line['qty_survived'] ) && null !== $line['qty_survived'] ? (int) $line['qty_survived'] : null ),
				'landed_total' => array_key_exists( 'landed_total', $line ) ? ( null !== $line['landed_total'] ? round( (float) $line['landed_total'], 2 ) : null ) : ( $current ? $current['landed_total'] : null ),
				'stay_id'      => $current ? $current['stay_id'] : null,
				'tank_id'      => $linked ? $current['tank_id'] : ( ! empty( $line['tank_id'] ) ? (int) $line['tank_id'] : null ),
				'sort'         => (int) $sort,
				'notes'        => (string) ( $line['notes'] ?? '' ),
			);
			if ( $current ) {
				$row['id']           = $id;
				$this->lines[ $id ]  = $row;
				$ids[]               = $id;
				unset( $existing[ $id ] );
				continue;
			}
			$id                 = $this->next_line++;
			$row['id']          = $id;
			$this->lines[ $id ] = $row;
			$ids[]              = $id;
		}
		$deleted = 0;
		foreach ( $existing as $id => $row ) {
			if ( ! empty( $row['stay_id'] ) ) {
				$ids[] = (int) $id;
				continue;
			}
			unset( $this->lines[ $id ] );
			$deleted++;
		}
		return array( 'ids' => $ids, 'deleted' => $deleted );
	}

	public function cache_line_total( $line_id, $landed ) {
		if ( ! isset( $this->lines[ (int) $line_id ] ) ) {
			return false;
		}
		$this->lines[ (int) $line_id ]['landed_total'] = null === $landed ? null : round( (float) $landed, 2 );
		return true;
	}

	public function set_line_stay( $line_id, $stay_id, $tank_id = null ) {
		if ( ! isset( $this->lines[ (int) $line_id ] ) || $this->fail_set_line_stay ) {
			return false;
		}
		$this->lines[ (int) $line_id ]['stay_id'] = (int) $stay_id > 0 ? (int) $stay_id : null;
		if ( null !== $tank_id ) {
			$this->lines[ (int) $line_id ]['tank_id'] = (int) $tank_id > 0 ? (int) $tank_id : null;
		}
		return true;
	}

	/** As Store::insert_order_line(): one new line at the end of the order, ordered 0, received open (Unpack). */
	public function insert_order_line( $order_id, array $fields ) {
		if ( ! isset( $this->orders[ (int) $order_id ] ) || '' === trim( (string) ( $fields['species'] ?? '' ) ) ) {
			return false;
		}
		$sort = null;
		foreach ( $this->lines as $row ) {
			if ( (int) $row['order_id'] === (int) $order_id ) {
				$sort = null === $sort ? (int) $row['sort'] : max( $sort, (int) $row['sort'] );
			}
		}
		$slug               = Store::size_or_null( $fields['size_slug'] ?? null );
		$id                 = $this->next_line++;
		$this->lines[ $id ] = array(
			'id'           => $id,
			'order_id'     => (int) $order_id,
			'species_id'   => ! empty( $fields['species_id'] ) ? (int) $fields['species_id'] : null,
			'species'      => Store::cut_text( (string) $fields['species'], 120 ),
			'sci_name'     => substr( trim( (string) ( $fields['sci_name'] ?? '' ) ), 0, 120 ),
			'needs_id'     => ! empty( $fields['needs_id'] ) ? 1 : 0,
			'label_name'   => null,
			'size_slug'    => $slug,
			'size_label'   => null !== $slug ? Store::size_or_null( $fields['size_label'] ?? null ) : null,
			'qty_ordered'  => 0,
			'qty_received' => null,
			'per_box'      => null,
			'box_no'       => null,
			'box_pct'      => null,
			'share_key'    => null,
			'bags'         => null,
			'unit_price'   => null,
			'worth'        => null,
			'qty_doa'      => 0,
			'qty_survived' => null,
			'landed_total' => null,
			'stay_id'      => null,
			'tank_id'      => null,
			'sort'         => null === $sort ? 0 : $sort + 1,
			'notes'        => (string) ( $fields['notes'] ?? '' ),
		);
		return $id;
	}

	/** As Store::delete_unpacked_line(): a line added for a refused bag (never ordered, no group). */
	public function delete_unpacked_line( $line_id ) {
		$row = $this->lines[ (int) $line_id ] ?? null;
		if ( ! $row || ! empty( $row['stay_id'] ) || 0 !== (int) $row['qty_ordered'] ) {
			return false;
		}
		unset( $this->lines[ (int) $line_id ] );
		return true;
	}

	/** As Store::set_line_counts(): received (null = still in its bags) and DOA (Unpack). */
	public function set_line_counts( $line_id, $received, $doa ) {
		if ( ! isset( $this->lines[ (int) $line_id ] ) ) {
			return false;
		}
		$this->lines[ (int) $line_id ]['qty_received'] = null === $received ? null : max( 0, (int) $received );
		$this->lines[ (int) $line_id ]['qty_doa']      = max( 0, (int) $doa );
		return true;
	}

	/** As Store::set_line_received(): 0 = did not come, null = it came after all (Unpack). */
	public function set_line_received( $line_id, $received ) {
		if ( ! isset( $this->lines[ (int) $line_id ] ) ) {
			return false;
		}
		$this->lines[ (int) $line_id ]['qty_received'] = null === $received ? null : max( 0, (int) $received );
		return true;
	}

	/** As Store::bagged_line_ids(): the order's lines whose own group has an arrival noted "bag:". */
	public function bagged_line_ids( $order_id ) {
		$out = array();
		foreach ( $this->lines as $line ) {
			if ( (int) $line['order_id'] !== (int) $order_id || empty( $line['stay_id'] ) ) {
				continue;
			}
			foreach ( $this->events as $row ) {
				if ( (int) $row['stay_id'] === (int) $line['stay_id'] && 'arrival' === (string) $row['type'] && 0 === strpos( (string) $row['note'], \FisHotel\Misc\Sections\Clean_Room\Unpack::BAG_NOTE ) ) {
					$out[] = (int) $line['id'];
					break;
				}
			}
		}
		return $out;
	}

	/** As Store::bag_key_seen(): an arrival noted "bag:<key>" on a group of one of the order's lines. */
	public function bag_key_seen( $order_id, $key ) {
		if ( ! \FisHotel\Misc\Sections\Clean_Room\Unpack::key_ok( (string) $key ) ) {
			return 0;
		}
		$note = \FisHotel\Misc\Sections\Clean_Room\Unpack::BAG_NOTE . $key;
		foreach ( $this->events as $row ) {
			if ( 'arrival' !== (string) $row['type'] || ( $note !== (string) $row['note'] && 0 !== strpos( (string) $row['note'], $note . ' ' ) ) ) {
				continue;
			}
			$stay = $this->stays[ (int) $row['stay_id'] ] ?? null;
			$line = $stay && ! empty( $stay['order_line_id'] ) ? ( $this->lines[ (int) $stay['order_line_id'] ] ?? null ) : null;
			if ( $line && (int) $line['order_id'] === (int) $order_id ) {
				return (int) $line['id'];
			}
		}
		return 0;
	}

	/**
	 * Who a line's fish is, as a correction writes it (Store::update_line_fields()).
	 */
	public function update_line_fields( $line_id, array $fields ) {
		if ( ! isset( $this->lines[ (int) $line_id ] ) ) {
			return false;
		}
		$row     = &$this->lines[ (int) $line_id ];
		$changed = false;
		if ( array_key_exists( 'species_id', $fields ) ) {
			$row['species_id'] = (int) $fields['species_id'] > 0 ? (int) $fields['species_id'] : null;
			$changed           = true;
		}
		if ( array_key_exists( 'species', $fields ) && '' !== trim( (string) $fields['species'] ) ) {
			$row['species'] = substr( trim( (string) $fields['species'] ), 0, 120 );
			$changed        = true;
		}
		if ( array_key_exists( 'sci_name', $fields ) ) {
			$row['sci_name'] = substr( trim( (string) $fields['sci_name'] ), 0, 120 );
			$changed         = true;
		}
		if ( array_key_exists( 'size_slug', $fields ) ) {
			$row['size_slug']  = Store::size_or_null( $fields['size_slug'] );
			$row['size_label'] = null !== $row['size_slug'] ? Store::size_or_null( $fields['size_label'] ?? null ) : null;
			$changed           = true;
		}
		if ( array_key_exists( 'needs_id', $fields ) ) {
			$row['needs_id'] = ! empty( $fields['needs_id'] ) ? 1 : 0;
			$changed         = true;
		}
		if ( array_key_exists( 'label_name', $fields ) ) {
			$label             = substr( trim( (string) $fields['label_name'] ), 0, 120 );
			$row['label_name'] = '' !== $label ? $label : null;
			$changed           = true;
		}
		if ( array_key_exists( 'sci_sent_as', $fields ) ) {
			$sent               = substr( trim( (string) $fields['sci_sent_as'] ), 0, 120 );
			$row['sci_sent_as'] = '' !== $sent ? $sent : null;
			$changed            = true;
		}
		if ( array_key_exists( 'sci_sent_off', $fields ) ) {
			$row['sci_sent_off'] = ! empty( $fields['sci_sent_off'] ) ? 1 : 0;
			$changed             = true;
		}
		if ( array_key_exists( 'notes', $fields ) ) {
			$row['notes'] = (string) $fields['notes'];
			$changed      = true;
		}
		if ( array_key_exists( 'worth', $fields ) ) {
			$row['worth'] = null !== $fields['worth'] && is_numeric( $fields['worth'] ) ? round( (float) $fields['worth'], 2 ) : null;
			$changed      = true;
		}
		unset( $row );
		return $changed;
	}

	/* ---- remembered box shares ------------------------------------ */

	public function set_line_share_key( $line_id, $key ) {
		if ( ! isset( $this->lines[ (int) $line_id ] ) ) {
			return false;
		}
		$this->lines[ (int) $line_id ]['share_key'] = is_string( $key ) && 1 === preg_match( '/^[a-f0-9]{32}$/', $key ) ? $key : null;
		return true;
	}

	public function clear_line_share_keys( $key ) {
		if ( '' === (string) $key ) {
			return false;
		}
		foreach ( $this->lines as $id => $line ) {
			if ( ( $line['share_key'] ?? null ) === (string) $key ) {
				$this->lines[ $id ]['share_key'] = null;
			}
		}
		return true;
	}

	public function box_shares( array $filters = array() ) {
		$out = array();
		foreach ( $this->box_shares as $row ) {
			if ( isset( $filters['location_key'] ) && $row['location_key'] !== (string) $filters['location_key'] ) {
				continue;
			}
			$out[] = $row;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return strcasecmp( $a['supplier'], $b['supplier'] ) ?: ( strcasecmp( $a['origin'], $b['origin'] ) ?: ( strcasecmp( $a['species'], $b['species'] ) ?: ( strcasecmp( $a['size_label'], $b['size_label'] ) ?: ( $a['id'] <=> $b['id'] ) ) ) );
			}
		);
		return $out;
	}

	public function box_share( $id ) {
		return isset( $this->box_shares[ (int) $id ] ) ? $this->box_shares[ (int) $id ] : null;
	}

	public function box_share_by_key( $key ) {
		foreach ( $this->box_shares as $row ) {
			if ( '' !== (string) $key && $row['share_key'] === (string) $key ) {
				return $row;
			}
		}
		return null;
	}

	public function insert_box_share( array $row ) {
		if ( '' === (string) ( $row['share_key'] ?? '' ) || $this->box_share_by_key( $row['share_key'] ) ) {
			return false; // The unique key.
		}
		$id                      = $this->next_share++;
		$row['id']               = $id;
		$row['pct_per_fish']     = round( (float) ( $row['pct_per_fish'] ?? 0 ), 4 );
		$row['updated_at']       = $this->stamp();
		$this->box_shares[ $id ] = Store::hydrate_box_share( $row );
		return $id;
	}

	public function update_box_share( $id, array $fields ) {
		if ( ! isset( $this->box_shares[ (int) $id ] ) ) {
			return false;
		}
		$row     = $this->box_shares[ (int) $id ];
		$changed = false;
		foreach ( array( 'pct_per_fish', 'order_count', 'last_line_id', 'last_date', 'species', 'size_label' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				$row[ $key ] = 'pct_per_fish' === $key ? round( (float) $fields[ $key ], 4 ) : $fields[ $key ];
				$changed     = true;
			}
		}
		if ( ! $changed ) {
			return false;
		}
		$row['updated_at']             = $this->stamp();
		$this->box_shares[ (int) $id ] = Store::hydrate_box_share( $row );
		return true;
	}

	public function delete_box_share( $id ) {
		if ( ! isset( $this->box_shares[ (int) $id ] ) ) {
			return false;
		}
		unset( $this->box_shares[ (int) $id ] );
		return true;
	}

	/* ---- standard sizes ------------------------------------------- */

	public function size_attributes() {
		return array_values( $this->size_attributes );
	}

	public function size_terms( $taxonomy ) {
		return isset( $this->size_terms[ (string) $taxonomy ] ) ? array_values( $this->size_terms[ (string) $taxonomy ] ) : array();
	}

	public function variation_size_values() {
		return array_values( $this->variation_sizes );
	}

	public function stay_figures( array $stay_ids ) {
		$out = array();
		foreach ( array_unique( array_map( 'intval', $stay_ids ) ) as $id ) {
			if ( $id > 0 ) {
				$out[ $id ] = Orders::figures_from_events( $this->events( $id ) );
			}
		}
		return $out;
	}

	/** As Store::line_figures(): each own stay with the sister stays of its order line counted in (Tie::line_figures()). */
	public function line_figures( array $stay_ids ) {
		$stay_ids = array_values( array_unique( array_filter( array_map( 'intval', $stay_ids ) ) ) );
		$events   = array();
		$line_of  = array();
		$sisters  = array();
		foreach ( $stay_ids as $id ) {
			$events[ $id ]  = $this->events( $id );
			$line           = isset( $this->stays[ $id ] ) ? (int) $this->stays[ $id ]['order_line_id'] : 0;
			$line_of[ $id ] = $line > 0 ? $line : null;
			foreach ( $this->stays as $row ) {
				if ( $line > 0 && (int) $row['order_line_id'] === $line && ! in_array( (int) $row['id'], $stay_ids, true ) ) {
					$sisters[ $id ][]                = (int) $row['id'];
					$events[ (int) $row['id'] ]      = $this->events( (int) $row['id'] );
					$line_of[ (int) $row['id'] ]     = $line;
				}
			}
		}
		return Tie::line_figures( $stay_ids, $events, $line_of, $sisters );
	}

	/**
	 * Every group with fish on no fish order line, newest first, with its figures and split_from (Store::hand_stays()).
	 */
	public function hand_stays( $today, array $settings, $limit = 2000 ) {
		$out = array();
		foreach ( array_reverse( $this->stays, true ) as $row ) {
			if ( ! empty( $row['order_line_id'] ) || (int) $row['qty_arrived'] <= 0 ) {
				continue;
			}
			$stay               = Store::hydrate_stay( $this->joined_row( $row ), $today, $settings );
			$events             = $this->events( (int) $row['id'] );
			$stay['figures']    = Orders::figures_from_events( $events );
			$stay['split_from'] = Replay::split_from( $events );
			$stay['untied']     = Tie::untied_orders( $events );
			$out[]              = $stay;
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/** As Store::claim_stay(): the line and the seam fields, only while the group is on no line. */
	public function claim_stay( $stay_id, $line_id, array $fields ) {
		if ( isset( $this->claim_race_ids[ (int) $stay_id ] ) ) {
			$this->stays[ (int) $stay_id ]['order_line_id'] = (int) $this->claim_race_ids[ (int) $stay_id ];
			unset( $this->claim_race_ids[ (int) $stay_id ] );
		}
		if ( ! isset( $this->stays[ (int) $stay_id ] ) || ! empty( $this->stays[ (int) $stay_id ]['order_line_id'] ) || (int) $line_id <= 0 ) {
			return false;
		}
		$this->stays[ (int) $stay_id ] = array_merge( $this->stays[ (int) $stay_id ], Store::seam_data( $fields ), array( 'order_line_id' => (int) $line_id, 'updated_at' => $this->stamp() ) );
		do_action( 'fishotel_cleanroom_stay_fields_updated', (int) $stay_id, (int) $this->stays[ (int) $stay_id ]['product_id'], (int) $this->stays[ (int) $stay_id ]['product_id'] );
		return true;
	}

	/** As Store::unclaim_stay(): off the line, the fields given back, only while the group is on that line. */
	public function unclaim_stay( $stay_id, $line_id, array $fields ) {
		if ( $this->fail_unclaim ) {
			return false;
		}
		if ( ! isset( $this->stays[ (int) $stay_id ] ) || (int) $this->stays[ (int) $stay_id ]['order_line_id'] !== (int) $line_id ) {
			return false;
		}
		$this->stays[ (int) $stay_id ] = array_merge( $this->stays[ (int) $stay_id ], Store::seam_data( $fields ), array( 'order_line_id' => null, 'updated_at' => $this->stamp() ) );
		do_action( 'fishotel_cleanroom_stay_fields_updated', (int) $stay_id, (int) $this->stays[ (int) $stay_id ]['product_id'], (int) $this->stays[ (int) $stay_id ]['product_id'] );
		return true;
	}

	/* ---- aliases as rows ------------------------------------------- */

	public function aliases() {
		$out = array();
		$id  = 0;
		foreach ( $this->aliases as $alias => $row ) {
			$out[] = array(
				'id'         => ++$id,
				'alias'      => (string) $alias,
				'product_id' => $row['product_id'],
				'species'    => (string) $row['species'],
				'created_at' => '2026-01-01 00:00:00',
			);
		}
		return $out;
	}

	/* ---- WooCommerce's order tables, faked -------------------------- */

	/**
	 * What the real Store reads from WooCommerce's order tables, seeded by
	 * a test through sale() / refund():
	 *
	 *   $wc_orders  wc_order_stats: order id → parent_id, status ("wc-…"),
	 *               date_created, net_total
	 *   $wc_lines   wc_order_product_lookup: rows of order_item_id,
	 *               order_id, product_id, variation_id, qty, revenue
	 *   $wc_items   the order items: item id → name, meta (key → value)
	 *
	 * sales_rows() joins them the way the real query does (a refund row
	 * carries its parent's status and date and the line it refunds) but
	 * hands over the rows of EVERY status, so a test proves that
	 * Stats_Sales::add_rows() is what keeps the unpaid ones out.
	 *
	 * @var array[]
	 */
	public $wc_orders = array();
	public $wc_lines  = array();
	public $wc_items  = array();

	/**
	 * Whether WooCommerce's order tables "exist", how often they were
	 * read, and the current prices by product id (Store::product_prices()
	 * shape).
	 */
	public $wc_tables      = true;
	public $sales_reads    = 0;
	/** Make one read fail as a database error does: 'rows:3' (the third sales_rows() call), 'details', 'refunds', 'years'. */
	public $sales_break    = '';
	public $product_prices = array();

	private $next_wc_order = 9000;
	private $next_wc_item  = 100;

	/**
	 * Seed an order: its status, its date, its lines — each array(
	 * product_id, variation_id, qty, revenue, name, meta ). Returns the
	 * order id and the item ids of the lines, in order.
	 */
	public function sale( $status, $date, array $lines ) {
		$order_id = $this->next_wc_order++;
		$net      = 0.0;
		$items    = array();
		foreach ( $lines as $line ) {
			$item_id                    = $this->next_wc_item++;
			$this->wc_items[ $item_id ] = array(
				'name' => (string) ( $line['name'] ?? '' ),
				'meta' => (array) ( $line['meta'] ?? array() ),
			);
			$this->wc_lines[] = array(
				'order_item_id' => $item_id,
				'order_id'      => $order_id,
				'product_id'    => (int) ( $line['product_id'] ?? 0 ),
				'variation_id'  => (int) ( $line['variation_id'] ?? 0 ),
				'qty'           => (int) ( $line['qty'] ?? 1 ),
				'revenue'       => (float) ( $line['revenue'] ?? 0 ),
			);
			$net    += (float) ( $line['revenue'] ?? 0 );
			$items[] = $item_id;
		}
		$this->wc_orders[ $order_id ] = array(
			'parent_id'    => 0,
			'status'       => 'wc-' . $status,
			'date_created' => $date,
			'net_total'    => $net,
		);
		return array( $order_id, $items );
	}

	/**
	 * Seed a refund of an order: its date, the lines it takes back — item
	 * id → array( qty, amount ), both given positive — and money refunded
	 * without a line. Returns the refund's id.
	 *
	 * Money taken off a line without a quantity: WooCommerce used to keep
	 * no lookup row for such a refund line (the default here); newer
	 * versions keep one with a quantity of 0 ($zero_rows).
	 */
	public function refund( $order_id, $date, array $lines = array(), $loose = 0.0, $zero_rows = false ) {
		$refund_id = $this->next_wc_order++;
		$net       = -1 * abs( (float) $loose );
		foreach ( $lines as $refunded_item => $what ) {
			$source = null;
			foreach ( $this->wc_lines as $line ) {
				if ( (int) $line['order_item_id'] === (int) $refunded_item ) {
					$source = $line;
				}
			}
			$item_id                    = $this->next_wc_item++;
			$this->wc_items[ $item_id ] = array(
				'name' => $this->wc_items[ (int) $refunded_item ]['name'],
				'meta' => array( '_refunded_item_id' => (int) $refunded_item ),
			);
			$net -= abs( (float) $what[1] );
			if ( 0 === (int) $what[0] && ! $zero_rows ) {
				continue;
			}
			$this->wc_lines[] = array(
				'order_item_id' => $item_id,
				'order_id'      => $refund_id,
				'product_id'    => $source ? $source['product_id'] : 0,
				'variation_id'  => $source ? $source['variation_id'] : 0,
				'qty'           => -1 * abs( (int) $what[0] ),
				'revenue'       => -1 * abs( (float) $what[1] ),
			);
		}
		$this->wc_orders[ $refund_id ] = array(
			'parent_id'    => (int) $order_id,
			'status'       => $this->wc_orders[ (int) $order_id ]['status'],
			'date_created' => $date,
			'net_total'    => $net,
		);
		return $refund_id;
	}

	/**
	 * Seed the refund WooCommerce books when a whole order is refunded
	 * without naming a line: it has no order items of its own — its lookup
	 * rows are stored under the ORDER's line ids, with the refund's order
	 * id. Returns the refund's id.
	 */
	public function full_refund( $order_id, $date ) {
		$refund_id = $this->next_wc_order++;
		$net       = 0.0;
		foreach ( $this->wc_lines as $line ) {
			if ( (int) $line['order_id'] !== (int) $order_id ) {
				continue;
			}
			$this->wc_lines[] = array_merge(
				$line,
				array(
					'order_id' => $refund_id,
					'qty'      => -1 * abs( (int) $line['qty'] ),
					'revenue'  => -1 * abs( (float) $line['revenue'] ),
				)
			);
			$net -= abs( (float) $line['revenue'] );
		}
		$this->wc_orders[ $refund_id ] = array(
			'parent_id'    => (int) $order_id,
			'status'       => $this->wc_orders[ (int) $order_id ]['status'],
			'date_created' => $date,
			'net_total'    => $net,
		);
		return $refund_id;
	}

	public function sales_tables_exist() {
		return (bool) $this->wc_tables;
	}

	/**
	 * The status and the date a row counts under: its parent's for a
	 * refund (as the real query's COALESCE reads them).
	 */
	private function wc_effective( array $order ) {
		$parent = (int) $order['parent_id'] > 0 && isset( $this->wc_orders[ (int) $order['parent_id'] ] ) ? $this->wc_orders[ (int) $order['parent_id'] ] : null;
		return array( $parent ? $parent['status'] : $order['status'], $parent ? $parent['date_created'] : $order['date_created'], $parent );
	}

	public function sales_years( array $statuses ) {
		if ( 'years' === $this->sales_break ) {
			return null;
		}
		$years = array();
		foreach ( $this->wc_orders as $order ) {
			if ( 0 === (int) $order['parent_id'] && in_array( substr( $order['status'], 3 ), $statuses, true ) ) {
				$years[ (int) substr( $order['date_created'], 0, 4 ) ] = true;
			}
		}
		$years = array_keys( $years );
		rsort( $years );
		return $years;
	}

	public function sales_rows( $year, array $statuses, $after_item = 0, $after_order = 0, $limit = 5000 ) {
		if ( ! $this->wc_tables ) {
			return array();
		}
		$this->sales_reads++;
		if ( 'rows:' . $this->sales_reads === $this->sales_break ) {
			return null;
		}
		$out = array();
		foreach ( $this->wc_lines as $line ) {
			$order = $this->wc_orders[ (int) $line['order_id'] ];
			list( , $date, $parent ) = $this->wc_effective( $order );
			$past                    = (int) $line['order_item_id'] > (int) $after_item || ( (int) $line['order_item_id'] === (int) $after_item && (int) $line['order_id'] > (int) $after_order );
			if ( ! $past || (int) substr( $date, 0, 4 ) !== (int) $year ) {
				continue;
			}
			$item  = $this->wc_items[ (int) $line['order_item_id'] ];
			$out[] = array(
				'row_id'           => (int) $line['order_item_id'],
				'order_id'         => (int) $line['order_id'],
				'product_id'       => (int) $line['product_id'],
				'variation_id'     => (int) $line['variation_id'],
				'qty'              => (int) $line['qty'],
				'revenue'          => (float) $line['revenue'],
				'parent_id'        => (int) $order['parent_id'],
				'status'           => (string) $order['status'],
				'date_created'     => (string) $order['date_created'],
				'parent_status'    => $parent ? (string) $parent['status'] : '',
				'parent_date'      => $parent ? (string) $parent['date_created'] : '',
				'refunded_item_id' => isset( $item['meta']['_refunded_item_id'] ) ? (int) $item['meta']['_refunded_item_id'] : 0,
			);
		}
		usort(
			$out,
			static function ( $a, $b ) {
				return ( $a['row_id'] <=> $b['row_id'] ) ?: ( $a['order_id'] <=> $b['order_id'] );
			}
		);
		return array_slice( $out, 0, max( 1, (int) $limit ) );
	}

	public function sales_item_details( array $item_ids ) {
		if ( 'details' === $this->sales_break ) {
			return null;
		}
		$out = array();
		foreach ( array_unique( array_map( 'intval', $item_ids ) ) as $id ) {
			if ( ! isset( $this->wc_items[ $id ] ) ) {
				continue;
			}
			$meta       = $this->wc_items[ $id ]['meta'];
			$out[ $id ] = array(
				'name'               => (string) $this->wc_items[ $id ]['name'],
				'fish'               => ! empty( $meta['_fh_invoice_fish'] ),
				'lines'              => isset( $meta['_fh_invoice_lines'] ) && '' !== trim( (string) $meta['_fh_invoice_lines'] ) ? (string) $meta['_fh_invoice_lines'] : null,
				'invoice_product_id' => isset( $meta['_fh_invoice_product_id'] ) ? max( 0, (int) $meta['_fh_invoice_product_id'] ) : 0,
			);
		}
		return $out;
	}

	public function sales_refund_rows( $year, array $statuses ) {
		if ( 'refunds' === $this->sales_break ) {
			return null;
		}
		$out = array();
		foreach ( $this->wc_orders as $id => $order ) {
			if ( 0 === (int) $order['parent_id'] ) {
				continue;
			}
			list( $status, $date ) = $this->wc_effective( $order );
			if ( (int) substr( $date, 0, 4 ) !== (int) $year || ! in_array( substr( $status, 3 ), $statuses, true ) ) {
				continue;
			}
			$on_lines = 0.0;
			foreach ( $this->wc_lines as $line ) {
				if ( (int) $line['order_id'] === (int) $id ) {
					$on_lines += (float) $line['revenue'];
				}
			}
			$out[] = array(
				'order_id'  => (int) $id,
				'net_total' => (float) $order['net_total'],
				'on_lines'  => $on_lines,
			);
		}
		return $out;
	}

	public function product_prices( array $ids ) {
		$out = array();
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( isset( $this->product_prices[ $id ] ) ) {
				$out[ $id ] = $this->product_prices[ $id ];
			}
		}
		return $out;
	}
}
