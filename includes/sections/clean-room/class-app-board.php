<?php
/**
 * The Board for the Shop App — the Systems Board tab's whole tank overview
 * as plain data a phone screen draws: the counts row along the top, then
 * every area (Clean Room, Spa, Temporary), every system and every tank as
 * a compact card — tank number, fish, size, count, day, the badge (IN QT /
 * FINISHED QT / READY / RESERVED / ON INVOICE (UNPAID)), ACTION NEEDED —
 * in the Board's own order.
 *
 * Built from the Board's own pieces — Store::room(), Layout::group(),
 * Admin::totals(), Admin::summary_counts(), Admin::system_meta(),
 * Todo::headline(), Board_Lines::card() / day_text() /
 * badge_stay(), Reserve::state() / state_words(),
 * Admin::second_badge_html(), Past_Due::of_line(), Temp_Tanks::slots() —
 * never a second copy of their rules, so the two can never disagree.
 *
 * With the notes the Board tab prints under each line (line_notes()):
 * who the fish are reserved for, whose unpaid invoice holds them (with the
 * invoice's page — the Shop App keeps it only for somebody allowed to
 * change things), the past-due sentences. Never a hold's note or the
 * opened line's forms. A card links to the tank's own screen (its label
 * address). Reads what the Board
 * reads for these (the room, the buildings, the sizes, the fish orders for
 * the "no product yet" count); writes nothing. Loaded on the admin side
 * (admin-ajax.php), beside Admin.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

namespace FisHotel\Misc\Sections\Clean_Room;

defined( 'ABSPATH' ) || exit;

use FisHotel\Misc\Dates;

/**
 * Class App_Board
 */
class App_Board {

	/**
	 * Read what the Board reads and build the screen.
	 *
	 * @param object|null $store Store (null = the real one) or a stand-in.
	 * @param string|null $today Site date (null = today).
	 * @return array See build(); tablesOk false (and nothing else) when the tables are missing.
	 */
	public static function collect( $store = null, $today = null ) {
		$store    = $store ? $store : new Store();
		$today    = null !== $today ? (string) $today : Clean_Room::today();
		$settings = Settings::get();

		if ( $store instanceof Store && ! Store::tables_exist() ) {
			return array(
				'tablesOk' => false,
				'message'  => __( 'The Systems tables are missing — deactivate and reactivate the plugin.', 'fishotel-misc-plugin' ),
				'counts'   => array(),
				'filters'  => array(),
				'legend'   => array(),
				'areas'    => array(),
				'date'     => Dates::us( $today ),
			);
		}

		$protocols = Settings::protocols();
		$room      = $store->room( $today, $settings, $protocols );
		$tanks     = (array) $room['tanks'];

		return self::build(
			array(
				'tanks'      => $tanks,
				'buildings'  => $store->buildings(),
				'todo'       => is_array( $room['todo'] ) ? $room['todo'] : array( 'left' => 0, 'total' => 0 ),
				'sizes'      => Sizes::standard( $store, $settings )['sizes'],
				'settings'   => $settings,
				'protocols'  => $protocols,
				'today'      => $today,
				'no_product' => class_exists( Admin_No_Product::class ) ? Admin_No_Product::board_count( $store, $tanks ) : 0,
			)
		);
	}

	/**
	 * The screen from what the Board is drawn from.
	 *
	 * @param array $in tanks, buildings, todo, sizes, settings, protocols, today, no_product.
	 * @return array{tablesOk: bool, date: string, counts: array[], filters: array[], legend: array[], areas: array[]}
	 */
	public static function build( array $in ) {
		$tanks     = (array) ( $in['tanks'] ?? array() );
		$todo      = (array) ( $in['todo'] ?? array() );
		$sizes     = (array) ( $in['sizes'] ?? array() );
		$protocols = (array) ( $in['protocols'] ?? array() );
		$today     = (string) ( $in['today'] ?? '' );

		$areas = array();
		foreach ( Layout::group( (array) ( $in['buildings'] ?? array() ), $tanks ) as $area => $group ) {
			if ( Layout::TEMP_AREA === $area ) {
				$areas[] = self::temp_area( $tanks, $sizes, $today );
				continue;
			}
			$systems = array();
			foreach ( (array) $group['buildings'] as $entry ) {
				$systems[] = self::system( $entry, $todo, $sizes, $protocols );
			}
			$areas[] = array(
				'key'     => (string) $area,
				'label'   => (string) $group['label'],
				'systems' => $systems,
			);
		}

		$filters = array();
		foreach ( Layout::AREAS as $key => $label ) {
			$filters[] = array(
				'key'   => (string) $key,
				'label' => (string) $label,
			);
		}
		$filters[] = array(
			'key'   => Layout::TEMP_AREA,
			'label' => Layout::TEMP_LABEL,
		);

		$legend = array();
		foreach ( array( 'in_qt', 'cleared', 'ready', 'reserved', 'invoiced' ) as $key ) {
			$words    = Reserve::state_words( $key );
			$legend[] = array(
				'key'   => $key,
				'label' => (string) $words['label'],
				'help'  => (string) $words['help'],
			);
		}
		$legend[] = array(
			'key'   => 'action',
			'label' => (string) Past_Due::words()['label'],
			'help'  => (string) Past_Due::words()['help'],
		);

		return array(
			'tablesOk' => true,
			'date'     => Dates::us( $today ),
			'counts'   => self::counts( Admin::totals( $tanks ), $todo, (int) ( $in['no_product'] ?? 0 ) ),
			'filters'  => $filters,
			'legend'   => $legend,
			'areas'    => $areas,
		);
	}

	/**
	 * The counts row: the Board's own list (Admin::summary_counts()), the
	 * to-do count opening the app's day's list.
	 *
	 * @param array $totals     Admin::totals().
	 * @param array $todo       The day's list (left, total).
	 * @param int   $no_product Admin_No_Product::board_count().
	 * @return array[] key, n (null = the words carry the number), label, tone, open ('list' = the day's list).
	 */
	public static function counts( array $totals, array $todo, $no_product ) {
		$out = array();
		foreach ( Admin::summary_counts( $totals, $todo, $no_product ) as $row ) {
			$row['open'] = 'todo' === $row['key'] ? 'list' : '';
			$out[]       = $row;
		}
		return $out;
	}

	/**
	 * One system (a building) as the Board heads it, with its tanks: the
	 * top level first, then the bottom one.
	 *
	 * @param array   $entry     A building of Layout::group().
	 * @param array   $todo      The day's list.
	 * @param array[] $sizes     The standard sizes.
	 * @param array   $protocols Settings::protocols().
	 * @return array
	 */
	private static function system( array $entry, array $todo, array $sizes, array $protocols ) {
		$building = (array) $entry['building'];
		$status   = (string) ( $building['status'] ?? 'active' );

		$tanks = array();
		foreach ( array( 2, 1 ) as $level ) {
			foreach ( (array) ( $entry['levels'][ $level ] ?? array() ) as $tank ) {
				$tanks[] = self::card( (array) $tank, $sizes, false );
			}
		}

		return array(
			'label'  => (string) $entry['label'],
			'meta'   => implode( ' · ', Admin::system_meta( $building, (array) $entry['tanks'], $protocols ) ),
			'status' => $status,
			'fast'   => Todo::fast_text( $todo, (int) ( $building['id'] ?? 0 ) ),
			'tanks'  => $tanks,
		);
	}

	/**
	 * The Temporary area as the Board shows it: one card per slot that has
	 * something set up (a free slot is a place, not a tank).
	 *
	 * @param array[] $tanks Every tank of the room.
	 * @param array[] $sizes The standard sizes.
	 * @param string  $today Site date.
	 * @return array
	 */
	private static function temp_area( array $tanks, array $sizes, $today ) {
		$cards = array();
		foreach ( Temp_Tanks::slots( $tanks ) as $tank ) {
			if ( empty( $tank['setup'] ) ) {
				continue;
			}
			$setup   = (array) $tank['setup'];
			$card    = self::card( (array) $tank, $sizes, true );
			$name    = trim( (string) ( $setup['name'] ?? '' ) );
			$card['name'] = Layout::slot_name( (int) ( $tank['slot'] ?? Layout::slot_of( $tank ) ) ) . ( '' !== $name ? ' · ' . $name : '' ) . ' · ' . Temp_Tanks::kind_label( $setup['kind'] ?? '' );
			$card['day']  = Temp_Tanks::day_text( $setup, $today );
			$cards[]      = $card;
		}
		return array(
			'key'     => Layout::TEMP_AREA,
			'label'   => Layout::TEMP_LABEL,
			'systems' => $cards ? array(
				array(
					'label'  => Layout::TEMP_LABEL,
					'meta'   => __( 'each its own water', 'fishotel-misc-plugin' ),
					'status' => 'active',
					'fast'   => '',
					'tanks'  => $cards,
				),
			) : array(),
		);
	}

	/**
	 * One tank card: its lines as the Board gathers them (Board_Lines::card()).
	 *
	 * @param array   $tank  A tank with its occupants and its to-do.
	 * @param array[] $sizes The standard sizes.
	 * @param bool    $qt    A temporary tank: "day N since arrival".
	 * @return array
	 */
	private static function card( array $tank, array $sizes, $qt ) {
		$occupants = (array) ( $tank['occupants'] ?? array() );
		$lines     = array();
		foreach ( Board_Lines::card( $occupants, $sizes )['lines'] as $line ) {
			$stay    = Board_Lines::badge_stay( $line );
			$state   = Reserve::state( $stay );
			$late    = Past_Due::of_line( (array) $line['stays'] );
			$lines[] = array(
				'species'    => (string) $line['species'],
				'size'       => $line['size'] ? (string) $line['size']['label'] : '',
				'qty'        => (int) $line['qty'],
				'day'        => Board_Lines::day_text( $line, $qt ),
				'badge'      => (string) $state['shown'],
				'badgeLabel' => (string) Reserve::state_words( $state['shown'] )['label'],
				'second'     => '' !== Admin::second_badge_html( $stay ) ? (string) Admin::invoice_label() : '',
				'action'     => $late ? (string) Past_Due::words()['label'] : '',
				'unrecorded' => ! empty( $state['unrecorded'] ) ? (string) Reserve::unrecorded_words()['label'] : '',
				'unknown'    => ! empty( $line['unknown'] ),
				'notes'      => self::line_notes( $line, $qt ),
			);
		}

		$todo = array_values( (array) ( $tank['todo'] ?? array() ) );
		$open = count(
			array_filter(
				$todo,
				static function ( $item ) {
					return empty( $item['done'] );
				}
			)
		);

		return array(
			'number'  => (int) $tank['number'],
			'name'    => '',
			'day'     => '',
			'size'    => (string) ( $tank['size_label'] ?? '' ),
			'offline' => 'offline' === (string) ( $tank['status'] ?? '' ),
			'empty'   => ! $occupants,
			'pastDue' => (bool) Past_Due::of_line( $occupants ),
			'temp'    => (bool) $qt,
			/* translators: 1: open items, 2: all items */
			'todo'    => $todo ? sprintf( __( 'to do: %1$d of %2$d left', 'fishotel-misc-plugin' ), $open, count( $todo ) ) : '',
			'url'     => Clean_Room::front_desk_url( (int) $tank['number'] ),
			'lines'   => $lines,
		);
	}

	/**
	 * The notes under a card line, as the Board tab prints them beside the
	 * line (views/board-lines.php), in its order and from the same helpers:
	 * "N groups", "needs identifying", "not a standard size", the red
	 * past-due sentences, the Spa warning, the sale words, who the fish are
	 * reserved for ("2 reserved (#1234)"), whose unpaid invoice holds them
	 * ("1 held for <customer>'s invoice (12/1/26), not paid yet" — with the
	 * invoice's page, which the Shop App sends only to somebody allowed to
	 * change things) and "1 more on invoices than here". The opened line's
	 * per-group details and its hold forms are not here (they change
	 * things).
	 *
	 * @param array $line A line of Board_Lines::card().
	 * @param bool  $qt   A temporary tank's card.
	 * @return array[] kind, text, tone, url.
	 */
	public static function line_notes( array $line, $qt = false ) {
		$stays = array_values( array_filter( (array) ( $line['stays'] ?? array() ), 'is_array' ) );
		$notes = array();
		$add   = static function ( $kind, $text, $tone = '', $url = '' ) use ( &$notes ) {
			if ( '' !== (string) $text ) {
				$notes[] = array(
					'kind' => (string) $kind,
					'text' => (string) $text,
					'tone' => (string) $tone,
					'url'  => (string) $url,
				);
			}
		};

		if ( count( $stays ) > 1 ) {
			/* translators: %d: groups gathered in this line */
			$add( 'groups', sprintf( __( '%d groups', 'fishotel-misc-plugin' ), count( $stays ) ) );
		}
		if ( ! empty( $line['unknown'] ) ) {
			$add( 'unknown', __( 'needs identifying', 'fishotel-misc-plugin' ), 'warn' );
		}
		$size = $line['size'] ?? null;
		if ( is_array( $size ) && empty( $size['standard'] ) ) {
			$add( 'size', __( 'not a standard size', 'fishotel-misc-plugin' ), 'warn' );
		}
		$late = Past_Due::of_line( $stays );
		foreach ( $late as $reason ) {
			$add( 'pastdue', (string) ( $reason['text'] ?? '' ), 'bad' );
		}
		if ( ! empty( $line['in_spa'] ) && $stays && ! in_array( Past_Due::READY_SPA, array_column( $late, 'case' ), true ) ) {
			$add( 'spa', (string) Admin::sale_words( $stays[0] )['warning'], 'warn' );
		}
		$add( 'sale', Board_Lines::sale_text( $line ) );
		$sum = Reserve::stage_sum( $stays );
		$add( 'reserved', Reserve::stage_text( $sum ), $sum['reserved'] > 0 ? 'reserved' : '' );
		foreach ( Reserve::invoice_texts( $sum ) as $tag ) {
			$add( 'invoice', (string) $tag['text'], 'invoice', (string) $tag['url'] );
		}
		if ( '' !== Reserve::over_text( $stays ) ) {
			$over = 0;
			foreach ( $stays as $stay ) {
				$over += Reserve::over_promised( $stay );
			}
			$add( 'over', Reserve::over_label( $over ), 'warn' );
		}
		unset( $qt );
		return $notes;
	}
}
