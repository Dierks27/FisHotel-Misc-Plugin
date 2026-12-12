<?php
/**
 * While the old "FisHotel Events" plugin is loaded, the Events section
 * stands down completely: no REST route, no rewrite rule, no query var,
 * no page of its own on the site, no shortcode — only one plain notice on
 * its own screen and on the Plugins screen. The stored marker is set so
 * the rules are flushed once the old plugin is switched off.
 *
 * Run from the plugin root:  php includes/sections/events/tests/standdown-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

/** The old plugin's own function: its presence means it is loaded. */
function fhe_events() {
	return array();
}

require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';

use FisHotel\Misc\Sections\Events\Events;

update_option( Events::RULES_OPTION, Events::RULES_VERSION );

echo "1. Nothing of its own while the old plugin runs\n";
check( 'the old plugin is recognised by its function', true === Events::old_plugin_active() );
$GLOBALS['fh_is_admin'] = true;
$GLOBALS['fh_caps']     = array( 'manage_options' );
Events::boot();
do_action( 'init' );
do_action( 'rest_api_init' );
$GLOBALS['fh_is_admin'] = true;
do_action( 'admin_init' );
check( 'no REST route', array() === $GLOBALS['fh_routes'] );
check( 'no rewrite rule', array() === $GLOBALS['fh_rules'] );
check( 'no query var', array() === apply_filters( 'query_vars', array() ) );
check( 'nothing on template_redirect', ! has_hook_named( 'template_redirect' ) );
check( 'no shortcode', empty( $GLOBALS['fh_shortcodes'] ) );
check( 'no admin-post action', ! has_hook_named( 'admin_post_fishotel_events_action' ) );
check( 'the rules are flushed once, without the section\'s (the old plugin\'s own are saved)', 1 === $GLOBALS['fh_flushes'] );
do_action( 'admin_init' );
check( '… not again on the next admin load', 1 === $GLOBALS['fh_flushes'] );
check( 'the marker is cleared, so the next admin load after the switch flushes once', Events::RULES_VERSION !== get_option( Events::RULES_OPTION ) );

echo "2. One plain notice\n";
Events::register_menu();
check( 'its own screen exists, for the notice only', 1 === count( $GLOBALS['fh_menus'] ) && Events::MENU_SLUG === $GLOBALS['fh_menus'][0][1] );
ob_start();
call_user_func( $GLOBALS['fh_menus'][0][3] );
$fh_screen = ob_get_clean();
check( 'the screen says: press Deactivate on "FisHotel Events"', false !== strpos( $fh_screen, 'Deactivate' ) && false !== strpos( $fh_screen, 'FisHotel Events' ) );
check( '… every score and entrant kept', false !== stripos( $fh_screen, 'every score' ) && false !== stripos( $fh_screen, 'entrant' ) );
check( '… deleting the old plugin afterwards keeps the data', false !== stripos( $fh_screen, 'delete' ) && false !== stripos( $fh_screen, 'kept' ) );
check( '… and nothing else: no standings, no forms', false === strpos( $fh_screen, '<form' ) );
$GLOBALS['fh_screen'] = 'plugins';
ob_start();
do_action( 'admin_notices' );
$fh_plugins = ob_get_clean();
check( 'the same notice on the Plugins screen', false !== strpos( $fh_plugins, 'Deactivate' ) && 1 === substr_count( $fh_plugins, '<div class="notice' ) );
$GLOBALS['fh_screen'] = 'edit-post';
ob_start();
do_action( 'admin_notices' );
check( 'not on other screens', '' === ob_get_clean() );

fh_finish();
