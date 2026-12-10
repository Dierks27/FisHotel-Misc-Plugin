<?php
/**
 * Today for the Shop App — the Today page's content, in its order, as
 * plain data a phone screen draws: Pull today, the ship-day line, the
 * lines under their headings (Fish room, Customers, Shipping, Site,
 * Other), "No open orders …" or one block per delivery date (chips,
 * Needs attention, the orders), then "Further out".
 *
 * Built from the very code the page uses — Admin::pull_block(),
 * Collector::get(), Model::header_line(), Admin::extra_groups(),
 * Admin::chip_defs(), Admin::block_title() / block_sub(),
 * Admin::ships_today(), Admin::no_orders_text(), Admin::date_links(),
 * Admin::further_out(), Model::badge() — so the two can never disagree.
 * Who may see what is the caller's business (the Shop App's Screens
 * class): this answers what the page would show.
 *
 * Reads what the page reads (the cached window, the Pull today answer,
 * the lines); writes nothing but the window cache the page itself keeps.
 * Loaded on the admin side only (admin-ajax.php is wp-admin), beside
 * Admin.
 *
 * @package FisHotel\Misc\Sections\Today
 */

namespace FisHotel\Misc\Sections\Today;

defined( 'ABSPATH' ) || exit;

/**
 * Class App_Screen
 */
class App_Screen {

	/**
	 * The screen for this moment.
	 *
	 * @param array[]|null $lines The lines to show instead of every section's
	 *                            (apply_filters( 'fishotel_today_lines' )): the
	 *                            Shop App hands in the Systems section's own on
	 *                            the shop floor. Null = the page's.
	 * @return array{fresh: string, generatedAt: int, cached: bool, items: array[]}
	 */
	public static function collect( $lines = null ) {
		$settings = Settings::get();
		$tz       = Collector::timezone();
		$data     = Collector::get( $settings );
		$header   = Model::header_line( $data['today'], $data['plan'], $data['chips'], $data['lookahead'], $tz );
		$groups   = is_array( $lines ) ? Model::grouped_lines( Model::extra_lines( $lines ) ) : Admin::extra_groups();
		$links    = array(
			'weather_on'   => Admin::weather_enabled(),
			'ship_day_url' => Admin::ship_day_url(),
		);

		return self::build( Admin::pull_block(), $data, $header, $groups, $tz, $links );
	}

	/**
	 * The screen from what the page is drawn from (pure but for the
	 * translation calls of Admin's small helpers).
	 *
	 * @param array|null    $pull   Admin::pull_block().
	 * @param array         $data   Collector::get().
	 * @param string        $header Model::header_line().
	 * @param array[]       $groups Admin::extra_groups().
	 * @param \DateTimeZone $tz     Site zone.
	 * @param array         $links  What a date's links need, as the page has it:
	 *                              weather_on (bool), ship_day_url (string).
	 * @return array{fresh: string, generatedAt: int, cached: bool, items: array[]}
	 */
	public static function build( $pull, array $data, $header, array $groups, $tz, array $links = array() ) {
		$items = array();

		if ( is_array( $pull ) ) {
			$items[] = array(
				'kind'    => 'pull',
				'title'   => __( 'Pull today', 'fishotel-misc-plugin' ),
				'text'    => (string) $pull['text'],
				'left'    => (string) $pull['left_text'],
				'unknown' => (string) $pull['unknown_text'],
				'done'    => ! empty( $pull['done'] ),
				'url'     => (string) $pull['url'],
			);
		}

		$items[] = array(
			'kind'    => 'header',
			'text'    => (string) $header,
			'shipDay' => ! empty( $data['plan']['ships_today'] ),
		);

		foreach ( $groups as $group ) {
			$lines = array();
			foreach ( (array) $group['lines'] as $line ) {
				$lines[] = array(
					'key'    => (string) ( $line['key'] ?? '' ),
					'text'   => (string) ( $line['text'] ?? '' ),
					'detail' => (string) ( $line['detail'] ?? '' ),
					'tone'   => (string) ( $line['tone'] ?? '' ),
					'url'    => (string) ( $line['url'] ?? '' ),
					'tank'   => (int) ( $line['tank'] ?? 0 ),
					'links'  => array_values( (array) ( $line['links'] ?? array() ) ),
				);
			}
			$items[] = array(
				'kind'  => 'group',
				'group' => (string) $group['group'],
				'title' => (string) $group['title'],
				'lines' => $lines,
			);
		}

		$blocks  = (array) ( $data['blocks'] ?? array() );
		$columns = (array) ( $data['columns'] ?? array() );
		if ( ! $blocks ) {
			$items[] = array(
				'kind' => 'empty',
				'text' => Admin::no_orders_text( $data ),
			);
		}

		$defs = Admin::chip_defs( $columns );
		foreach ( $blocks as $ymd => $block ) {
			$chips = array();
			foreach ( $defs as $key => $def ) {
				$chips[] = array(
					'key'   => (string) $key,
					'label' => (string) $def[0],
					'n'     => (int) ( $block['chips'][ $key ] ?? 0 ),
					'tone'  => (string) $def[1],
				);
			}

			$attention = array();
			foreach ( (array) ( $block['attention'] ?? array() ) as $item ) {
				$attention[] = array(
					'number'  => (string) $item['number'],
					'kind'    => (string) ( $item['kind'] ?? '' ),
					'reasons' => array_values( array_map( 'strval', (array) $item['reasons'] ) ),
					'url'     => (string) ( $item['edit_url'] ?? '' ),
				);
			}

			$orders = array();
			foreach ( (array) ( $block['destinations'] ?? array() ) as $d ) {
				$weather  = (array) ( $d['weather'] ?? array() );
				$badge    = Model::badge( $weather );
				$orders[] = array(
					'id'       => (int) ( $d['order_id'] ?? 0 ),
					'number'   => (string) ( $d['number'] ?? '' ),
					'sources'  => array_values( array_map( 'strval', (array) ( $d['sources'] ?? array() ) ) ),
					'combined' => ! empty( $d['is_fulfillment'] ),
					'customer' => (string) ( $d['customer'] ?? '' ),
					'place'    => (string) ( $d['place'] ?? '' ),
					'status'   => (string) ( $d['status_label'] ?? '' ),
					'fish'     => (int) ( $d['fish'] ?? 0 ),
					'dry'      => (int) ( $d['dry'] ?? 0 ),
					'weather'  => ! empty( $columns['weather'] ) ? array(
						'key'    => (string) $badge['key'],
						'label'  => (string) $badge['label'],
						'high'   => isset( $weather['high'] ) && null !== $weather['high'] ? (int) $weather['high'] : null,
						'alerts' => array_values( array_map( 'strval', (array) ( $weather['alerts'] ?? array() ) ) ),
					) : null,
					'invoice'  => ! empty( $columns['invoice'] ) ? ! empty( $d['invoice']['done'] ) : null,
					'tracking' => ! empty( $columns['tracking'] ) ? ! empty( $d['tracking']['done'] ) : null,
					'note'     => ! empty( $d['has_note'] ),
					'url'      => (string) ( $d['edit_url'] ?? '' ),
				);
			}

			$items[] = array(
				'kind'       => 'date',
				'date'       => (string) $ymd,
				'title'      => Admin::block_title( (string) $ymd, $tz ),
				'sub'        => Admin::block_sub( (string) ( $block['ship'] ?? '' ), $tz ),
				'shipsToday' => Admin::ships_today( $data, (string) $ymd ),
				'chips'      => $chips,
				'attention'  => $attention,
				'orders'     => $orders,
				'links'      => Admin::date_links( (string) $ymd, ! empty( $links['weather_on'] ), (string) ( $links['ship_day_url'] ?? '' ) ),
			);
		}

		$more = Admin::further_out( $data, $tz );
		if ( '' !== $more ) {
			$items[] = array(
				'kind' => 'more',
				'text' => $more,
			);
		}

		return array(
			'fresh'       => Admin::freshness_label( $data ),
			'generatedAt' => (int) ( $data['generated_at'] ?? 0 ),
			'cached'      => ! empty( $data['cached'] ),
			'items'       => $items,
		);
	}
}
