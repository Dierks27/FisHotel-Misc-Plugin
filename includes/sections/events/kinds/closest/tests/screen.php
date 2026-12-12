<?php
/**
 * Not a test: the owner's real Events screen with the test stubs, for the
 * closest guess's tests (a posted form goes through core's handler; a contest's
 * screen is printed as core prints it). Run on its own with a scenario
 * name, it prints that screen's HTML (screen.test.js reads it):
 *
 *   php includes/sections/events/kinds/closest/tests/screen.php open-saved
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
 * A closest-guess contest of the invented event (closes 01-07-31 9:00 PM),
 * "What is guessed" filled in.
 *
 * @return string Contest id.
 */
function fh_ks_closest() {
	$k = Registry::kinds()['closest'];
	return fh_add_contest(
		array(
			'kind'     => 'closest',
			'style'    => 'plain',
			'title'    => 'Weigh-in',
			'short'    => 'weigh-' . ( ++$GLOBALS['fh_ks_n'] ),
			'settings' => $k->clean( array( 'what' => 'The mass of the rocks' ), array(), false )['settings'],
		)
	);
}

/** The guesses the walk pasted (invented names), forum style. */
const FH_KS_GUESSES = "ReefDad42: 1250\nGobyGal 1,250 mg\nKelpBo - 1.25 g\nTangTamer 1250mg\nClownCarl about 1.3g\nDamselDee ~1400mg\nUrchinUma 1200 milligrams\nReefDad42 1300\nPat 1e3\nno number here\nSkimmerSam 1 234";

if ( isset( $argv[1] ) && realpath( $argv[0] ) === realpath( __FILE__ ) ) {
	Clock::freeze( new DateTimeImmutable( '2031-01-06 12:00:00', new DateTimeZone( 'America/Chicago' ) ) );
	switch ( (string) $argv[1] ) {
		case 'open-saved':
			$cid = fh_ks_closest();
			fh_ks_post( array( 'todo' => 'act', 'contest' => $cid, 'event' => Contest_Store::contest( $cid )['event'], 'do' => 'save_entries', 'entries' => FH_KS_GUESSES ) );
			echo fh_ks_screen( $cid ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a test page.
			break;
		default:
			echo 'unknown scenario';
			exit( 1 );
	}
}
