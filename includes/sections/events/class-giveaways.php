<?php
/**
 * The Giveaways list: one card per event and per archived record, in
 * three groups — Open now, Drawn, Past — newest first inside Drawn and
 * Past (open ones keep the events' order).
 *
 *   Open now  a game taking scores; a drawing with no winner standing
 *   Drawn     a drawing with its winner; a closed game with winner(s) marked
 *   Past      every archived record; a closed game with no winner marked
 *
 * A card carries screen names only. A built-in card that a public event's
 * contest `replaces` is left out (its own pages still answer); the event
 * cards themselves are drawn by Core\Event_Pages::list_cards().
 *
 * @package FisHotel\Misc\Sections\Events
 */

namespace FisHotel\Misc\Sections\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Class Giveaways
 */
class Giveaways {

	/**
	 * Every card, from the events, the records and the archive.
	 *
	 * @return array[] key, kind, title, prize, group, time, winners, url, record, people.
	 */
	public static function cards() {
		$out      = array();
		$replaced = Core\Event_Pages::replaced_slugs();
		foreach ( Catalog::all() as $slug => $ev ) {
			$slug = (string) $slug;
			if ( in_array( $slug, $replaced, true ) ) {
				continue; // A contest of a public event takes its place.
			}
			$base = array(
				'key'     => $slug,
				'kind'    => 'wheel' === Catalog::type( $ev ) ? 'drawing' : 'game',
				'title'   => (string) ( $ev['title'] ?? $slug ),
				'prize'   => (string) ( $ev['prize'] ?? '' ),
				'url'     => Pages::play_url( $slug ),
				'record'  => '',
				'winners' => array(),
				'people'  => 0,
				'time'    => '',
				'tries'   => 0,
			);
			if ( 'drawing' === $base['kind'] ) {
				$w = Store::wheel( $slug );
				if ( ! $w['entries'] && ! $w['history'] ) {
					continue; // An empty wheel: nothing to show yet.
				}
				$base['people'] = count( $w['entries'] );
				$base['tries']  = count( $w['history'] );
				if ( $w['history'] ) {
					$base['record'] = Pages::record_url( $slug );
				}
				if ( $w['result'] ) {
					$base['group']   = 'drawn';
					$base['time']    = (string) $w['result']['time'];
					$base['winners'] = array( (string) $w['result']['winner'] );
				} else {
					$base['group'] = 'open';
				}
			} else {
				$rec = Store::record( $slug );
				if ( Store::is_open( $slug ) ) {
					$base['group'] = 'open';
				} else {
					$base['record']  = Pages::record_url( $slug );
					$base['time']    = $rec ? (string) $rec['closed_at'] : '';
					$base['winners'] = $rec ? array_values( (array) $rec['winners'] ) : array();
					$base['people']  = $rec ? (int) ( $rec['players'] ?? 0 ) : 0;
					$base['group']   = $base['winners'] ? 'drawn' : 'past';
				}
			}
			$out[] = $base;
		}
		foreach ( Store::archive_items() as $item ) {
			if ( ! empty( $item['practice'] ) ) {
				continue; // Practice rounds a contest's "Start fresh" cleared: their page stays, the list leaves them out.
			}
			$winners = array();
			if ( 'drawing' === ( $item['kind'] ?? '' ) ) {
				if ( '' !== (string) ( $item['winner'] ?? '' ) ) {
					$winners[] = (string) $item['winner'];
				}
			} else {
				$winners = array_values( (array) ( $item['winners'] ?? array() ) );
			}
			$out[] = array(
				'key'     => (string) $item['id'],
				'kind'    => 'drawing' === ( $item['kind'] ?? '' ) ? 'drawing' : 'game',
				'title'   => (string) ( $item['title'] ?? '' ),
				'prize'   => (string) ( $item['prize'] ?? '' ),
				'url'     => Pages::record_url( (string) $item['id'] ),
				'record'  => Pages::record_url( (string) $item['id'] ),
				'winners' => $winners,
				'people'  => (int) ( $item['people'] ?? 0 ),
				'time'    => (string) ( $item['archived_at'] ?? '' ),
				'group'   => 'past',
				'tries'   => count( (array) ( $item['history'] ?? array() ) ),
			);
		}
		return $out;
	}

	/**
	 * Cards into the three groups (pure).
	 *
	 * @param array[] $cards Cards (group, time).
	 * @return array{open: array, drawn: array, past: array}
	 */
	public static function groups( array $cards ) {
		$out = array(
			'open'  => array(),
			'drawn' => array(),
			'past'  => array(),
		);
		foreach ( $cards as $i => $c ) {
			$g           = isset( $out[ $c['group'] ?? '' ] ) ? $c['group'] : 'past';
			$c['_order'] = $i;
			$out[ $g ][] = $c;
		}
		foreach ( array( 'drawn', 'past' ) as $g ) {
			usort(
				$out[ $g ],
				function ( $a, $b ) {
					$t = strcmp( (string) $b['time'], (string) $a['time'] );
					return 0 !== $t ? $t : $a['_order'] - $b['_order'];
				}
			);
		}
		foreach ( $out as $g => $list ) {
			foreach ( $list as $k => $c ) {
				unset( $out[ $g ][ $k ]['_order'] );
			}
			$out[ $g ] = array_values( $out[ $g ] );
		}
		return $out;
	}
}
