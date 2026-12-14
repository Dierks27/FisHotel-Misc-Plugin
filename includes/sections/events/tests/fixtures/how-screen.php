<?php
/**
 * Not a test: prints, as JSON, the owner's Contest details screen with
 * WordPress's editor in How to enter (a stand-in wp_editor() that prints its
 * textarea as WordPress does), for tests/how-editor.test.js:
 *   editor  the screen with the editor
 *   plain   the same screen for a user who switched the visual editor off
 *
 * Run from the plugin root:  php includes/sections/events/tests/fixtures/how-screen.php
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
$GLOBALS['fh_richedit'] = true;
function wp_editor( $content, $id, $settings = array() ) {
	echo '<div id="wp-' . $id . '-wrap" class="wp-core-ui wp-editor-wrap tmce-active"><textarea class="wp-editor-area" rows="10" name="' . esc_attr( $settings['textarea_name'] ) . '" id="' . esc_attr( $id ) . '">' . esc_textarea( $content ) . '</textarea></div>';
}
function user_can_richedit() {
	return $GLOBALS['fh_richedit'];
}

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', new DateTimeZone( 'America/Chicago' ) ) );
$cid = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo', 'kind' => 'byhand', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'how_to_enter' => 'Reply in [the thread](https://forum.example/t/5) with one photo.', 'settings' => array() ) );
$eid = Contest_Store::contest( $cid )['event'];

/** One screen as the owner sees it. */
function fh_how_screen( array $get ) {
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$_GET               = array_merge( array( 'page' => 'fishotel-misc-events', 'tab' => 'events' ), $get );
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}
$editor                 = fh_how_screen( array( 'event' => $eid, 'contest' => $cid ) );
$GLOBALS['fh_richedit'] = false;
$plain                  = fh_how_screen( array( 'event' => $eid, 'contest' => $cid ) );
echo wp_json_encode(
	array(
		'editor' => $editor,
		'plain'  => $plain,
		'id'     => 'fhe_how_' . $cid,
	)
);
