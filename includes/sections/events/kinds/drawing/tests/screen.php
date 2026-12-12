<?php
/**
 * Not a test: the owner's real Events screen with the test stubs, for the
 * drawing's tests (a posted form goes through core's handler; a contest's
 * screen is printed as core prints it). Run on its own with a scenario
 * name, it prints that screen's HTML (screen.test.js reads it):
 *
 *   php includes/sections/events/kinds/drawing/tests/screen.php seed-site
 *
 * @package FisHotel\Misc\Sections\Events
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-admin.php';

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Registry;

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $h, $src = '', $deps = array(), $ver = false, $foot = false ) {
		$GLOBALS['fh_scripts'][ $h ] = array( $src, $deps );
	}
}
if ( ! function_exists( 'wp_add_inline_script' ) ) {
	function wp_add_inline_script( $h, $js, $pos = 'after' ) {
		return true;
	}
}

fh_zone( 'America/Chicago' );
fh_core_fixtures();
$GLOBALS['fh_ks_n'] = 0;

/** WordPress adds slashes to what is posted; do the same. */
function fh_ks_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_ks_slash', $v ) : addslashes( (string) $v );
}

/**
 * Post one form of the Events screen as the owner: [ ok, text ].
 *
 * @param array $fields Fields.
 * @return array
 */
function fh_ks_post( array $fields ) {
	if ( 'act' === ( $fields['todo'] ?? '' ) && ! array_key_exists( 'seen', $fields ) ) {
		$fields['seen'] = Contest_Store::seen( (string) ( $fields['contest'] ?? '' ) );
	}
	$_POST              = fh_ks_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST           = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		unset( $e );
	}
	$msg = $GLOBALS['fh_transients']['fhe_msg_1'] ?? null;
	return array(
		'ok'   => is_array( $msg ) && 'success' === $msg['type'],
		'text' => is_array( $msg ) ? (string) $msg['text'] : '',
	);
}

/**
 * A contest's screen as the owner sees it.
 *
 * @param string $cid Contest id.
 * @return string HTML.
 */
function fh_ks_screen( $cid ) {
	$c                  = Contest_Store::contest( $cid );
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array(
		'tab'     => 'events',
		'event'   => (string) $c['event'],
		'contest' => (string) $cid,
	);
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}

/**
 * The contest Save form's fields as the screen posts them (every kind
 * setting under k[...]), with some changed.
 *
 * @param string $cid Contest id.
 * @param array  $k   Kind settings to post (merged over the stored ones).
 * @return array
 */
function fh_ks_save_fields( $cid, array $k ) {
	$c = Contest_Store::contest( $cid );
	$s = is_array( $c['settings'] ?? null ) ? $c['settings'] : array();
	return array(
		'todo'         => 'contest_save',
		'event'        => (string) $c['event'],
		'contest'      => (string) $cid,
		'n'            => (string) $c['n'],
		'title'        => (string) $c['title'],
		'short'        => (string) $c['short'],
		'kind'         => (string) $c['kind'],
		'style'        => (string) $c['style'],
		'prize'        => (string) $c['prize'],
		'how_to_enter' => (string) $c['how_to_enter'],
		'from'         => (string) $c['from'],
		'to'           => (string) $c['to'],
		'closes_at'    => str_replace( ' ', 'T', (string) $c['closes_at'] ),
		'announce_on'  => (string) $c['announce_on'],
		'replaces'     => (string) ( $c['replaces'] ?? '' ),
		'k'            => array_merge(
			array(
				'max_tickets' => (string) ( $s['max_tickets'] ?? '' ),
				'seed_from'   => (string) ( $s['seed_from'] ?? 'site' ),
				'pieces'      => (string) ( $s['pieces'] ?? '' ),
				'typed_seed'  => (string) ( $s['typed_seed'] ?? '' ),
				'seed_how'    => (string) ( $s['seed_how'] ?? '' ),
				'seed_link'   => (string) ( $s['seed_link'] ?? '' ),
			),
			$k
		),
	);
}

/**
 * A drawing contest of the invented event, closed at 01-07-31 9:00 PM,
 * with a list saved; the clock at 01-08-31 10:00 AM.
 *
 * @param array $settings Kind settings.
 * @return string Contest id.
 */
function fh_ks_drawing( array $settings = array() ) {
	$k   = Registry::kinds()['drawing'];
	$cid = fh_add_contest(
		array(
			'kind'     => 'drawing',
			'style'    => 'plain',
			'short'    => 'draw-' . ( ++$GLOBALS['fh_ks_n'] ),
			'settings' => array_merge( $k->clean( array(), array(), false )['settings'], $settings ),
		)
	);
	Contest_Store::insert_once(
		Contest_Store::IN . $cid,
		array(
			'entries_text'     => "Ann\nBob x2\nCy",
			'entries_saved_at' => '2031-01-07T16:00:00Z',
		)
	);
	return $cid;
}

if ( isset( $argv[1] ) && realpath( $argv[0] ) === realpath( __FILE__ ) ) {
	Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00:00', new DateTimeZone( 'America/Chicago' ) ) );
	switch ( (string) $argv[1] ) {
		case 'seed-site':
			echo fh_ks_screen( fh_ks_drawing() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a test page.
			break;
		case 'max-two':
			echo fh_ks_screen( fh_ks_drawing( array( 'max_tickets' => 2 ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a test page.
			break;
		default:
			echo 'unknown scenario';
			exit( 1 );
	}
}
