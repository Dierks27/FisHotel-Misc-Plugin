<?php
/**
 * Shared by the core tests (not a test itself; run alone it loads the
 * section and stops): the section's classes loaded, the fixture folders
 * (tests/fixtures/{kinds,styles,themes}/fixture) added to the module
 * search, the shop's time zone set, and an invented 2031 event with one
 * contest of the fixture kind written through Contest_Store.
 *
 * @package FisHotel\Misc\Sections\Events
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
\FisHotel\Misc\Sections\Events\Events::load();

use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Registry;

/**
 * Add the fixture folders to the module search (once).
 */
function fh_core_fixtures() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	add_filter(
		'fishotel_events_module_dirs',
		function ( $dirs ) {
			$dirs[] = __DIR__ . '/fixtures/';
			return $dirs;
		}
	);
	Registry::reset();
}

/**
 * The shop's time zone: a named zone ('America/Chicago') or an offset in hours (-6).
 *
 * @param string|int|float $zone Zone.
 */
function fh_zone( $zone ) {
	if ( is_string( $zone ) ) {
		update_option( 'timezone_string', $zone );
		update_option( 'gmt_offset', 0 );
		return;
	}
	update_option( 'timezone_string', '' );
	update_option( 'gmt_offset', $zone );
}

/**
 * The invented event "Winter Fun" (2031) with one contest; returns the contest id.
 *
 * @param array $over Contest fields to change.
 * @param array $ev   Event fields to change (used when the event is made).
 * @return string
 */
function fh_add_contest( array $over = array(), array $ev = array() ) {
	$cid = '';
	$r   = Contest_Store::change_defs(
		function ( array $defs ) use ( $over, $ev, &$cid ) {
			$eid = '';
			foreach ( $defs['events'] as $id => $e ) {
				if ( 'winter-fun' === $e['short'] ) {
					$eid = $id;
				}
			}
			if ( '' === $eid ) {
				$eid                    = Contest_Store::take_id( $defs, 'e' );
				$defs['events'][ $eid ] = array_merge(
					array(
						'id'        => $eid,
						'title'     => 'Winter Fun',
						'short'     => 'winter-fun',
						'theme'     => 'fixture',
						'tagline'   => 'Four small contests',
						'first_day' => '2031-01-01',
						'last_day'  => '2031-01-12',
						'closes'    => '21:00',
						'public'    => true,
						'contests'  => array(),
						'made_at'   => '2030-12-20T18:00:00Z',
						'ended'     => false,
					),
					$ev
				);
			}
			$cid                      = Contest_Store::take_id( $defs, 'c' );
			$defs['contests'][ $cid ] = array_merge(
				array(
					'id'           => $cid,
					'event'        => $eid,
					'n'            => count( $defs['events'][ $eid ]['contests'] ) + 1,
					'title'        => 'Photo',
					'short'        => 'photo-' . $cid,
					'kind'         => 'fixture',
					'style'        => 'plain',
					'prize'        => 'A test prize',
					'how_to_enter' => 'Post one photo in the thread.',
					'from'         => '2031-01-05',
					'to'           => '2031-01-07',
					'closes_at'    => '2031-01-07 21:00',
					'announce_on'  => '2031-01-08',
					'replaces'     => '',
					'settings'     => array( 'how' => 'Picked by the fixture' ),
				),
				$over
			);
			$defs['events'][ $eid ]['contests'][] = $cid;
			return $defs;
		}
	);
	if ( '' !== $r['error'] ) {
		echo "fh_add_contest: {$r['error']}\n";
		exit( 1 );
	}
	return $cid;
}
