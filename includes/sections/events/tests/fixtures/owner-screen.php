<?php
/**
 * Not a test: prints, as JSON, the owner's real Events screens for
 * tests/owner-screen.test.js (it loads this markup into its fake page and
 * runs the real core/js/event-admin.js on it):
 *   new      the New event screen
 *   decided  a decided contest's screen (Copy for the forum)
 *   split    a contest of an event not public yet whose word is still "contest-2"
 *   typed    a contest of that event whose word the owner typed
 *
 * Run from the plugin root:  php includes/sections/events/tests/fixtures/owner-screen.php
 *
 * @package FisHotel\Misc\Sections\Events
 */

require_once dirname( __DIR__ ) . '/core-fixtures.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $foot = false ) {
	}
}
if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( $h, $code, $where = 'after' ) {
	}
}

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', new DateTimeZone( 'America/Chicago' ) ) );
$cid = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo', 'from' => '2031-01-05', 'to' => '2031-01-07', 'closes_at' => '2031-01-07 21:00' ) );
$eid = Contest_Store::contest( $cid )['event'];
Contest_Store::run_act( $cid, 'save_entries', array( 'entries' => "Ann\nBob" ), new Ctx( Clock::now(), 'Owner', 'random_int', 'core' ) );
Contest_Store::run_act( $cid, 'record', array(), new Ctx( Clock::now(), 'Owner', 'random_int', 'core' ) );

// An event not public yet, split into contests: its contests' words are still "contest-N".
$split_e = '';
$split_c = '';
$split_p = '';
Contest_Store::change_defs(
	function ( array $defs ) use ( &$split_e, &$split_c, &$split_p ) {
		$split_e                    = Contest_Store::take_id( $defs, 'e' );
		$defs['events'][ $split_e ] = array(
			'id'        => $split_e,
			'title'     => 'Spring Swap',
			'short'     => 'spring-swap',
			'theme'     => 'fixture',
			'tagline'   => '',
			'first_day' => '2031-03-01',
			'last_day'  => '2031-03-05',
			'closes'    => '21:00',
			'public'    => false,
			'contests'  => array(),
			'made_at'   => '2030-12-20T18:00:00Z',
			'ended'     => false,
		);
		foreach ( array( 'contest-2', 'reef-pics' ) as $i => $word ) {
			$id                      = Contest_Store::take_id( $defs, 'c' );
			$defs['contests'][ $id ] = array(
				'id'           => $id,
				'event'        => $split_e,
				'n'            => $i + 2,
				'title'        => 'Contest ' . ( $i + 2 ),
				'short'        => $word,
				'kind'         => 'fixture',
				'style'        => 'plain',
				'prize'        => '',
				'how_to_enter' => '',
				'from'         => '2031-03-01',
				'to'           => '2031-03-02',
				'closes_at'    => '2031-03-02 21:00',
				'announce_on'  => '',
				'replaces'     => '',
				'settings'     => array(),
			);
			$defs['events'][ $split_e ]['contests'][] = $id;
			if ( 0 === $i ) {
				$split_c = $id;
			} else {
				$split_p = $id;
			}
		}
		return $defs;
	}
);

/** One screen as the owner sees it. */
function fh_owner_screen( array $get ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array_merge( array( 'page' => 'fishotel-misc-events', 'tab' => 'events' ), $get );
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}
echo wp_json_encode(
	array(
		'new'     => fh_owner_screen( array( 'view' => 'new' ) ),
		'decided' => fh_owner_screen( array( 'event' => $eid, 'contest' => $cid ) ),
		'split'   => fh_owner_screen( array( 'event' => $split_e, 'contest' => $split_c ) ),
		'typed'   => fh_owner_screen( array( 'event' => $split_e, 'contest' => $split_p ) ),
	)
);
