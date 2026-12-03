<?php
/**
 * The tanks — this section's only way into the Clean Room section of the
 * same plugin: the groups of fish in the tanks now (species, size, how
 * many alive, tank, which fish order) and the species list with its
 * prices.
 *
 * The Clean Room may be switched off, absent or older, so nothing here
 * names its classes at load time: each is looked up with class_exists()
 * (without autoloading — its files are only loaded when that section
 * booted) and each method with method_exists(), every call is wrapped,
 * and available() says plainly why there is nothing to pick from. This
 * section keeps working without it: fish can still be picked from the
 * shop or typed.
 *
 * Read-only: nothing in the Clean Room is ever written from here.
 *
 * @package FisHotel\Misc\Sections\Invoices
 */

namespace FisHotel\Misc\Sections\Invoices;

defined( 'ABSPATH' ) || exit;

/**
 * Class Tanks
 */
class Tanks {

	/**
	 * The Clean Room's namespace.
	 *
	 * @var string
	 */
	const CLEAN_ROOM = '\\FisHotel\\Misc\\Sections\\Clean_Room\\';

	/**
	 * Memoised: array( store, today, settings ), or false when unavailable.
	 *
	 * @var array|false|null
	 */
	private $context = null;

	/**
	 * The Systems tanks by id (where_of(); null = not read yet).
	 *
	 * @var array|null
	 */
	private $tanks_by_id = null;

	/**
	 * Why the tanks cannot be read ('' when they can).
	 *
	 * @var string
	 */
	private $reason = '';

	/**
	 * The Clean Room's store, today's date and its settings — or false.
	 *
	 * @return array|false
	 */
	private function context() {
		if ( null !== $this->context ) {
			return $this->context;
		}

		$this->context = false;
		$store_class   = self::CLEAN_ROOM . 'Store';
		$main_class    = self::CLEAN_ROOM . 'Clean_Room';
		$set_class     = self::CLEAN_ROOM . 'Settings';

		if ( ! class_exists( $store_class, false ) || ! class_exists( $main_class, false ) || ! class_exists( $set_class, false ) ) {
			$this->reason = __( 'The Systems section is switched off, so there are no tank groups and no species list to pick from. Fish can still be picked from the shop or typed.', 'fishotel-misc-plugin' );
			return false;
		}
		if ( ! method_exists( $store_class, 'open_stays' ) || ! method_exists( $store_class, 'tables_exist' ) || ! method_exists( $main_class, 'today' ) || ! method_exists( $set_class, 'get' ) ) {
			$this->reason = __( 'This version of the Systems section cannot be read from here.', 'fishotel-misc-plugin' );
			return false;
		}

		try {
			if ( ! $store_class::tables_exist() ) {
				$this->reason = __( 'The Systems tables do not exist yet.', 'fishotel-misc-plugin' );
				return false;
			}
			$this->context = array( new $store_class(), (string) $main_class::today(), (array) $set_class::get() );
		} catch ( \Throwable $e ) {
			$this->reason = __( 'The Systems section could not be read.', 'fishotel-misc-plugin' );
		}

		return $this->context;
	}

	/**
	 * Whether the Clean Room can be read.
	 *
	 * @return bool
	 */
	public function available() {
		return false !== $this->context();
	}

	/**
	 * Why not, in plain words.
	 *
	 * @return string
	 */
	public function reason() {
		$this->context();
		return $this->reason;
	}

	/**
	 * One tank group as a small array.
	 *
	 * @param array $stay A Clean Room stay.
	 * @return array{stay_id: int, species: string, size_slug: string|null, size_label: string|null, alive: int, tank: int|null, order_ref: string, product_id: int|null, needs_id: bool, open: bool}
	 */
	private static function group( array $stay ) {
		$ref = isset( $stay['batch_order_ref'] ) && '' !== (string) $stay['batch_order_ref'] ? (string) $stay['batch_order_ref'] : (string) ( isset( $stay['order_ref'] ) ? $stay['order_ref'] : '' );

		return array(
			'stay_id'    => (int) ( isset( $stay['id'] ) ? $stay['id'] : 0 ),
			'species'    => (string) ( isset( $stay['species'] ) ? $stay['species'] : '' ),
			'size_slug'  => isset( $stay['size_slug'] ) && '' !== (string) $stay['size_slug'] ? (string) $stay['size_slug'] : null,
			'size_label' => isset( $stay['size_label'] ) && '' !== (string) $stay['size_label'] ? (string) $stay['size_label'] : null,
			'alive'      => (int) ( isset( $stay['qty_live'] ) ? $stay['qty_live'] : 0 ),
			'tank'       => ! empty( $stay['tank_number'] ) ? (int) $stay['tank_number'] : null,
			'order_ref'  => $ref,
			'product_id' => ! empty( $stay['product_id'] ) ? (int) $stay['product_id'] : null,
			'needs_id'   => ! empty( $stay['needs_id'] ),
			'for_sale'   => ! empty( $stay['sale_ready'] ), // Its sale date has come: its fish not reserved are "ready".
			// Where its fish stand: 'spa' (still in quarantine: never for sale), 'clean', or '' (a temporary tank —
			// resolved by where_of() — or not known).
			'where'      => self::area_word( isset( $stay['area'] ) ? $stay['area'] : '' ),
			'open'       => 'closed' !== (string) ( isset( $stay['stored_status'] ) ? $stay['stored_status'] : ( isset( $stay['status'] ) ? $stay['status'] : '' ) ),
		);
	}

	/**
	 * clean | spa | '' from a building's area.
	 *
	 * @param mixed $area Area.
	 * @return string
	 */
	private static function area_word( $area ) {
		return in_array( (string) $area, array( 'clean', 'spa' ), true ) ? (string) $area : '';
	}

	/**
	 * A group of a temporary tank: where its fish stand is what the tank is
	 * set up as (quarantine → spa, clean → clean), read from the Systems
	 * tanks once per request.
	 *
	 * @param array $group group().
	 * @param array $stay  The stay (tank_id).
	 * @return array The group.
	 */
	private function where_of( array $group, array $stay ) {
		if ( '' !== $group['where'] || empty( $stay['tank_id'] ) ) {
			return $group;
		}
		$context = $this->context();
		$temp    = self::CLEAN_ROOM . 'Temp_Tanks';
		if ( ! $context || ! class_exists( $temp, false ) || ! method_exists( $context[0], 'tanks' ) ) {
			return $group;
		}
		try {
			if ( null === $this->tanks_by_id ) {
				$this->tanks_by_id = array();
				foreach ( (array) $context[0]->tanks() as $tank ) {
					if ( is_array( $tank ) && isset( $tank['id'] ) ) {
						$this->tanks_by_id[ (int) $tank['id'] ] = $tank;
					}
				}
			}
			$tank = $this->tanks_by_id[ (int) $stay['tank_id'] ] ?? null;
			if ( is_array( $tank ) ) {
				$group['where'] = self::area_word( isset( $tank['effective_area'] ) ? $tank['effective_area'] : $temp::effective_area( $tank ) );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return $group;
	}

	/**
	 * The groups in the tanks now whose species holds every word of a
	 * search, oldest arrival first.
	 *
	 * @param string $term  Search text.
	 * @param int    $limit Row cap.
	 * @return array[] Rows of group().
	 */
	public function search( $term, $limit = 12 ) {
		$context = $this->context();
		$term    = trim( (string) $term );
		if ( ! $context || '' === $term ) {
			return array();
		}

		$lower = static function ( $text ) {
			return function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		};
		$words = array_values( array_filter( (array) preg_split( '/\s+/u', $lower( $term ) ), 'strlen' ) );
		if ( ! $words ) {
			return array();
		}

		// The store filters on one text: ask with the longest word, match the rest here.
		$longest = '';
		foreach ( $words as $word ) {
			if ( strlen( $word ) > strlen( $longest ) ) {
				$longest = $word;
			}
		}

		try {
			$stays = $context[0]->open_stays(
				array(
					'species' => $longest,
					'limit'   => 200,
				),
				$context[1],
				$context[2]
			);
		} catch ( \Throwable $e ) {
			return array();
		}

		$out = array();
		foreach ( is_array( $stays ) ? $stays : array() as $stay ) {
			if ( ! is_array( $stay ) ) {
				continue;
			}
			$name = $lower( isset( $stay['species'] ) ? $stay['species'] : '' );
			foreach ( $words as $word ) {
				if ( false === strpos( $name, $word ) ) {
					continue 2;
				}
			}
			$group = self::group( $stay );
			if ( $group['stay_id'] > 0 && $group['alive'] > 0 ) {
				$out[] = $group;
			}
			if ( count( $out ) >= (int) $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * One tank group by its id (open or closed), or null.
	 *
	 * @param int $stay_id Stay id.
	 * @return array|null group().
	 */
	public function group_by_id( $stay_id ) {
		$context = $this->context();
		if ( ! $context || (int) $stay_id <= 0 || ! method_exists( $context[0], 'stay' ) ) {
			return null;
		}
		try {
			$stay = $context[0]->stay( (int) $stay_id, $context[1], $context[2] );
		} catch ( \Throwable $e ) {
			return null;
		}
		return is_array( $stay ) ? $this->where_of( self::group( $stay ), $stay ) : null;
	}

	/**
	 * The fish of each tank group already reserved for a customer's open
	 * order (the Clean Room's Reserved → Pull today → Shipped) — a paid
	 * invoice is such an order, so it counts here and no longer as an
	 * open invoice. Empty while that is switched off.
	 *
	 * @param int[] $stay_ids Tank group ids.
	 * @return array<int, array{qty: int, orders: string[]}>
	 */
	public function reserved( array $stay_ids ) {
		$class = self::CLEAN_ROOM . 'Reserve_Shop';
		if ( ! $stay_ids || ! $this->context() || ! class_exists( $class, false ) || ! method_exists( $class, 'counts_for' ) ) {
			return array();
		}
		try {
			return (array) $class::counts_for( array_map( 'intval', $stay_ids ) );
		} catch ( \Throwable $e ) {
			return array();
		}
	}

	/**
	 * The fish of one reserved count (reserved()) that are not on an open
	 * invoice already: a customer's order for an invoice that is not paid
	 * yet (on hold, a cheque) holds its fish in the tank AND the invoice
	 * still counts as open here — those are counted once, as the invoice.
	 *
	 * @param mixed $count A reserved() entry: qty, invoice (fish held for orders of unpaid invoices).
	 * @return int
	 */
	public static function for_orders( $count ) {
		if ( ! is_array( $count ) ) {
			return 0;
		}
		return max( 0, (int) ( $count['qty'] ?? 0 ) - max( 0, (int) ( $count['invoice'] ?? 0 ) ) );
	}

	/**
	 * Who one reserved count (reserved()) holds its fish for, in the Clean
	 * Room's words: "#1234, #1240" — with the holds made by hand when there
	 * are some ("#1234; 1 for Mike S. — by hand, 3 days ago").
	 *
	 * @param mixed $count A reserved() entry: orders, who (the Clean Room's words, when it gives them).
	 * @return string
	 */
	public static function reserved_for( $count ) {
		if ( ! is_array( $count ) ) {
			return '';
		}
		if ( ! empty( $count['who'] ) && is_string( $count['who'] ) ) {
			return $count['who'];
		}
		$orders = array_values( array_filter( array_map( 'strval', (array) ( $count['orders'] ?? array() ) ), 'strlen' ) );
		return $orders ? '#' . implode( ', #', $orders ) : '';
	}

	/**
	 * Species-list rows whose name (or scientific name) starts a word
	 * with the search text.
	 *
	 * @param string $term  Search text.
	 * @param int    $limit Row cap.
	 * @return array[] species_id, name, sci_name, price, product_id.
	 */
	public function species_search( $term, $limit = 12 ) {
		$context = $this->context();
		$term    = trim( (string) $term );
		if ( ! $context || '' === $term || ! method_exists( $context[0], 'species_list' ) ) {
			return array();
		}

		try {
			$rows = $context[0]->species_list( array( 'search' => $term ), (int) $limit );
		} catch ( \Throwable $e ) {
			return array();
		}

		$out = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			$out[] = array(
				'species_id' => (int) $row['id'],
				'name'       => (string) ( isset( $row['name'] ) ? $row['name'] : '' ),
				'sci_name'   => (string) ( isset( $row['sci_name'] ) ? $row['sci_name'] : '' ),
				'price'      => isset( $row['my_price'] ) && null !== $row['my_price'] ? Lines::money( (float) $row['my_price'] ) : null,
				'product_id' => ! empty( $row['product_id'] ) ? (int) $row['product_id'] : null,
			);
		}
		return $out;
	}

	/**
	 * The species list's price of a fish: the row linked to its product,
	 * else the row with its name. Null when the list has no price for it.
	 *
	 * @param int|null $product_id Product id.
	 * @param string   $name       Species name.
	 * @return array{price: float|null, species_id: int}
	 */
	public function species_price( $product_id, $name ) {
		$none    = array(
			'price'      => null,
			'species_id' => 0,
		);
		$context = $this->context();
		if ( ! $context ) {
			return $none;
		}

		try {
			$row = null;
			if ( (int) $product_id > 0 && method_exists( $context[0], 'species_by_product' ) ) {
				$row = $context[0]->species_by_product( (int) $product_id );
			}
			if ( ! $row && '' !== trim( (string) $name ) && method_exists( $context[0], 'species_by_name' ) ) {
				$row = $context[0]->species_by_name( (string) $name );
			}
		} catch ( \Throwable $e ) {
			return $none;
		}

		if ( ! is_array( $row ) || empty( $row['id'] ) ) {
			return $none;
		}

		return array(
			'price'      => isset( $row['my_price'] ) && null !== $row['my_price'] ? Lines::money( (float) $row['my_price'] ) : null,
			'species_id' => (int) $row['id'],
		);
	}

	/**
	 * Whether Systems reserves sold fish in their tank (its Settings tick
	 * "Reserve sold fish…"). Off, reserved() is always empty: the fish
	 * held for orders and by hand are not known here.
	 *
	 * @return bool
	 */
	public function reserving() {
		$context = $this->context();
		$class   = self::CLEAN_ROOM . 'Reserve_Shop';
		if ( ! $context || ! class_exists( $class, false ) || ! method_exists( $class, 'enabled' ) ) {
			return false;
		}
		try {
			return (bool) $class::enabled( (array) $context[2] );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Every open tank group of one shop product (group() rows) — the fish
	 * the shop's stock of that product stands for.
	 *
	 * @param int $product_id Product id.
	 * @return array[]
	 */
	public function groups_of_product( $product_id ) {
		$context = $this->context();
		if ( ! $context || (int) $product_id <= 0 || ! method_exists( $context[0], 'open_stays' ) ) {
			return array();
		}
		try {
			$stays = (array) $context[0]->open_stays( array( 'product_id' => (int) $product_id ), $context[1], $context[2] );
		} catch ( \Throwable $e ) {
			return array();
		}
		$out = array();
		foreach ( $stays as $stay ) {
			if ( is_array( $stay ) ) {
				$group = self::group( $stay );
				if ( $group['open'] ) {
					$out[] = $this->where_of( $group, $stay );
				}
			}
		}
		return $out;
	}
}
