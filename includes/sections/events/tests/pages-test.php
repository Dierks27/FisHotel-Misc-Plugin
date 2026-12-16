<?php
/**
 * The two game pages, moved in from the old plugin: frenzy.html byte for
 * byte (but for the rounds limit's lines, 0.46.36.1); wheel.html with one addition — the history of every draw under
 * the current winner, written as text (never as HTML). Their placeholders
 * are filled as the old plugin filled them, each value escaped; the Spin
 * nonce only for the owner.
 *
 * Run from the plugin root:  php includes/sections/events/tests/pages-test.php
 */

require_once __DIR__ . '/wp-stubs.php';
require_once FISHOTEL_MISC_PATH . 'includes/sections/events/class-events.php';
\FisHotel\Misc\Sections\Events\Events::load();

use FisHotel\Misc\Sections\Events\Catalog;
use FisHotel\Misc\Sections\Events\Pages;

$fh_dir = FISHOTEL_MISC_PATH . 'includes/sections/events/games/';

echo "1. The files\n";
// 0.46.36.1 added the rounds limit's lines (fixtures/frenzy-before-rounds.php); without them it is the old file.
require_once __DIR__ . '/fixtures/frenzy-before-rounds.php';
check( 'frenzy.html is the old plugin\'s file, unchanged (sha256) but for the 0.46.36.1 rounds lines', '2d1d7cef9b24309a5262d3886e5de0609b6403ad49ff1b1ecbc9e1880303da21' === hash( 'sha256', (string) fh_frenzy_before_rounds( (string) file_get_contents( $fh_dir . 'frenzy.html' ) ) ) );
$fh_wheel = (string) file_get_contents( $fh_dir . 'wheel.html' );
check( 'wheel.html shows the history under the winner', false !== strpos( $fh_wheel, 'id="hist"' ) && false !== strpos( $fh_wheel, 'function renderHist()' ) );
check( '… each line written as text', false !== strpos( $fh_wheel, 'li.textContent = t' ) && 0 === preg_match( '/innerHTML\s*=(?!\s*\'\';)/', $fh_wheel ) );
check( '… and no longer sends the owner to the old Tools → FisHotel Events screen', false === strpos( $fh_wheel, 'Tools > FisHotel Events' ) && false !== strpos( $fh_wheel, 'Pick another winner' ) );
check( 'both still load their two fonts from Google\'s font service, as before (noted in the README)', 1 === substr_count( $fh_wheel, 'fonts.googleapis.com/css2' ) );

echo "2. The placeholders\n";
add_filter( 'fhe_series', function () { return 'Reef <Splash>'; } );
$GLOBALS['fh_caps'] = array();
$fh_page = Pages::fill( $fh_wheel, 'finale', Catalog::get( 'finale' ) );
check( 'every placeholder is filled', false === strpos( $fh_page, '__FHE_' ) );
check( 'the API address is the event\'s own', false !== strpos( $fh_page, "const API = 'https://shop.test/wp-json/fishotel-events/v1/finale'" ) );
check( 'a visitor gets no nonce and no Spin', false !== strpos( $fh_page, "NONCE = ''" ) && false !== strpos( $fh_page, "ADMIN = !!''" ) );
check( 'the series name is escaped', false !== strpos( $fh_page, 'Reef &lt;Splash&gt;' ) && false === strpos( $fh_page, 'Reef <Splash>' ) );
check( 'the Giveaways link is filled', false !== strpos( $fh_page, 'href="https://shop.test/?fhe_giveaways=list"' ) || false !== strpos( $fh_page, 'href="https://shop.test/giveaways/"' ) );
$GLOBALS['fh_caps'] = array( 'manage_options' );
$fh_page = Pages::fill( $fh_wheel, 'finale', Catalog::get( 'finale' ) );
check( 'the owner gets the REST nonce and the Spin button', false !== strpos( $fh_page, "NONCE = 'nonce-wp_rest'" ) && false !== strpos( $fh_page, "ADMIN = !!'1'" ) );
$fh_game = Pages::fill( (string) file_get_contents( $fh_dir . 'frenzy.html' ), 'frenzy', Catalog::get( 'frenzy' ) );
check( 'the game page gets its API address and title', false !== strpos( $fh_game, "const API = 'https://shop.test/wp-json/fishotel-events/v1/frenzy'" ) && false !== strpos( $fh_game, '<title>Holiday Feeding Frenzy</title>' ) );
check( 'a page file outside games/ is never read', '' === Catalog::file_path( array( 'file' => '../class-events.php' ) ) && '' === Catalog::file_path( array( 'file' => 'missing.html' ) ) );

fh_finish();
