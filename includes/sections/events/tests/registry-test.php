<?php
/**
 * Core\Registry — kinds, styles and themes are found by their folders:
 *   - the fixture kind, style and theme (tests/fixtures/) are found
 *   - every bad folder is skipped and named (bad id, no manifest, a file
 *     that is not a kind, the wrong id or namespace, a parse error, a
 *     throw, unknown shows / fits / places, a missing file, a second
 *     folder with an id already taken, "plain" which is built in)
 *   - style_for(): a missing or unfitting style falls back to plain
 *   - theme_for(): a missing theme falls back to fishotel
 *   - boot(): one init action, which runs every kind's boot() once
 *
 * Run from the plugin root:  php includes/sections/events/tests/registry-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Kind;
use FisHotel\Misc\Sections\Events\Core\Registry;

fh_core_fixtures();

echo "1. The fixture folders are found\n";
$fh_k = Registry::kinds();
check( 'the fixture kind, keyed by its id', isset( $fh_k['fixture'] ) && $fh_k['fixture'] instanceof Kind && 'fixture' === $fh_k['fixture']->id(), json_encode( array_keys( $fh_k ) ) . ' ' . json_encode( Registry::skipped() ) );
check( 'loaded once per request (the same object)', Registry::kinds()['fixture'] === $fh_k['fixture'] );
$fh_s = Registry::styles();
check( 'the fixture style', isset( $fh_s['fixture'] ) && array( 'id', 'label', 'fits', 'js', 'css', 'dir', 'url' ) === array_keys( $fh_s['fixture'] ), json_encode( $fh_s ) );
check( '… its fits, files, folder and address', array( 'names', 'guesses' ) === $fh_s['fixture']['fits'] && 'style.js' === $fh_s['fixture']['js'] && 'style.css' === $fh_s['fixture']['css'] && __DIR__ . '/fixtures/styles/fixture/' === $fh_s['fixture']['dir'] && FISHOTEL_MISC_URL . 'includes/sections/events/tests/fixtures/styles/fixture/' === $fh_s['fixture']['url'] );
check( 'plain is built in, not a folder', ! isset( $fh_s['plain'] ) );
$fh_t = Registry::themes();
check( 'the fixture theme', isset( $fh_t['fixture'] ) && array( 'id', 'label', 'places', 'pairs', 'dir', 'url' ) === array_keys( $fh_t['fixture'] ), json_encode( $fh_t ) );
check( '… its places and pairs', array( 'head' => 'fixture-head' ) === $fh_t['fixture']['places'] && array( array( '--fhe-text', '--fhe-bg' ), array( '--fhe-accent-text', '--fhe-accent' ) ) === $fh_t['fixture']['pairs'] );
check( 'nothing skipped among the real and fixture folders', array() === Registry::skipped(), json_encode( Registry::skipped() ) );
check( 'the seven places core prints', array( 'head', 'foot', 'stage-frame', 'card-corner', 'contests', 'days', 'aside' ) === Registry::PLACES );

echo "2. boot()\n";
$GLOBALS['fhe_fixture_boots'] = 0;
Registry::boot();
Registry::boot();
check( 'one init action however often boot() is called', 1 === count( $GLOBALS['fh_hooks']['init'][10] ?? array() ) );
check( 'no kind booted before init', 0 === $GLOBALS['fhe_fixture_boots'] );
do_action( 'init' );
check( 'on init every kind\'s boot() runs once', 1 === $GLOBALS['fhe_fixture_boots'] );

echo "3. style_for() and theme_for()\n";
check( 'a stored style that exists and fits', 'fixture' === Registry::style_for( array( 'style' => 'fixture' ), 'names' ) );
check( 'one that does not fit what the kind shows: plain', 'plain' === Registry::style_for( array( 'style' => 'fixture' ), 'scores' ) );
check( 'a missing style: plain', 'plain' === Registry::style_for( array( 'style' => 'gone' ), 'names' ) && 'plain' === Registry::style_for( array(), 'names' ) && 'plain' === Registry::style_for( array( 'style' => 'plain' ), 'guesses' ) );
check( 'a stored theme that exists', 'fixture' === Registry::theme_for( array( 'theme' => 'fixture' ) ) );
check( 'a missing theme, or no event: fishotel', 'fishotel' === Registry::theme_for( array( 'theme' => 'gone' ) ) && 'fishotel' === Registry::theme_for( null ) && 'fishotel' === Registry::theme_for( array() ) );

echo "4. Bad folders are skipped and named\n";
$fh_tmp = sys_get_temp_dir() . '/fhe-registry-' . getmypid() . '/';
$fh_put = function ( $rel, $text ) use ( $fh_tmp ) {
	if ( ! is_dir( dirname( $fh_tmp . $rel ) ) ) {
		mkdir( dirname( $fh_tmp . $rel ), 0777, true );
	}
	file_put_contents( $fh_tmp . $rel, $text );
};
$fh_kind = function ( $ns, $id, $extra = '' ) {
	return "<?php\nnamespace FisHotel\\Misc\\Sections\\Events\\Kinds\\$ns;\ndefined( 'ABSPATH' ) || exit;\nclass Kind extends \\FisHotel\\Misc\\Sections\\Events\\Kinds\\Fixture\\Kind {\n\tpublic function id() { return '$id'; }\n$extra}\nreturn new Kind();\n";
};
$fh_put( 'kinds/good-two/kind.php', $fh_kind( 'Good_Two', 'good-two' ) );
$fh_put( 'kinds/Bad_Name/kind.php', $fh_kind( 'Bad_Name', 'Bad_Name' ) );
$fh_put( 'kinds/no-file/README.md', 'nothing' );
$fh_put( 'kinds/not-kind/kind.php', "<?php\nreturn new \\stdClass();\n" );
$fh_put( 'kinds/nothing-back/kind.php', "<?php\n" );
$fh_put( 'kinds/wrong-id/kind.php', $fh_kind( 'Wrong_Id', 'other' ) );
$fh_put( 'kinds/wrong-ns/kind.php', $fh_kind( 'Elsewhere', 'wrong-ns' ) );
$fh_put( 'kinds/broken/kind.php', "<?php\nthis is not php (\n" );
$fh_put( 'kinds/throws/kind.php', "<?php\nthrow new \\RuntimeException( 'no' );\n" );
$fh_put( 'kinds/bad-shows/kind.php', $fh_kind( 'Bad_Shows', 'bad-shows', "\tpublic function shows() { return 'pictures'; }\n" ) );
$fh_put( 'kinds/no-label/kind.php', $fh_kind( 'No_Label', 'no-label', "\tpublic function label() { return ''; }\n" ) );
$fh_put( 'kinds/fixture/kind.php', "<?php\nnamespace FisHotel\\Misc\\Sections\\Events\\Kinds\\Fixture;\nclass Kind {}\nreturn new Kind();\n" );
$fh_style = function ( $id, $over = array() ) {
	return json_encode( array_merge( array( 'id' => $id, 'label' => 'A style', 'fits' => array( 'names' ), 'js' => 'style.js', 'css' => '' ), $over ) );
};
foreach ( array( 'bad-json', 'id-mismatch', 'fits-unknown', 'no-js', 'js-outside', 'no-label', 'no-fits', 'plain', 'css-missing', 'Bad_Name', 'fixture' ) as $fh_id ) {
	$fh_put( 'styles/' . $fh_id . '/style.js', '// x' );
}
$fh_put( 'styles/bad-json/style.json', '{ "id": ' );
$fh_put( 'styles/id-mismatch/style.json', $fh_style( 'other' ) );
$fh_put( 'styles/fits-unknown/style.json', $fh_style( 'fits-unknown', array( 'fits' => array( 'pictures' ) ) ) );
$fh_put( 'styles/no-js/style.json', $fh_style( 'no-js', array( 'js' => 'missing.js' ) ) );
$fh_put( 'styles/js-outside/style.json', $fh_style( 'js-outside', array( 'js' => '../no-js/style.js' ) ) );
$fh_put( 'styles/no-label/style.json', $fh_style( 'no-label', array( 'label' => '' ) ) );
$fh_put( 'styles/no-fits/style.json', $fh_style( 'no-fits', array( 'fits' => array() ) ) );
$fh_put( 'styles/plain/style.json', $fh_style( 'plain' ) );
$fh_put( 'styles/css-missing/style.json', $fh_style( 'css-missing', array( 'css' => 'style.css' ) ) );
$fh_put( 'styles/Bad_Name/style.json', $fh_style( 'Bad_Name' ) );
$fh_put( 'styles/fixture/style.json', $fh_style( 'fixture' ) );
$fh_put( 'styles/no-manifest/style.js', '// x' );
$fh_put( 'styles/good-style/style.json', $fh_style( 'good-style' ) );
$fh_put( 'styles/good-style/style.js', '// x' );
$fh_theme = function ( $id, $over = array() ) {
	return json_encode( array_merge( array( 'id' => $id, 'label' => 'A theme', 'places' => new stdClass(), 'pairs' => array( array( '--fhe-text', '--fhe-bg' ) ) ), $over ) );
};
foreach ( array( 'bad-place', 'bad-pairs', 'bad-json', 'id-mismatch', 'pairs-not-vars', 'good-theme' ) as $fh_id ) {
	$fh_put( 'themes/' . $fh_id . '/theme.css', '.fhe-theme-' . $fh_id . ' { --fhe-text: #000; --fhe-bg: #fff; }' );
}
$fh_put( 'themes/no-css/theme.json', $fh_theme( 'no-css' ) );
$fh_put( 'themes/bad-place/theme.json', $fh_theme( 'bad-place', array( 'places' => array( 'roof' => 'snow' ) ) ) );
$fh_put( 'themes/bad-pairs/theme.json', $fh_theme( 'bad-pairs', array( 'pairs' => array( array( '--fhe-text' ) ) ) ) );
$fh_put( 'themes/pairs-not-vars/theme.json', $fh_theme( 'pairs-not-vars', array( 'pairs' => array( array( 'red', 'blue' ) ) ) ) );
$fh_put( 'themes/bad-json/theme.json', 'nope' );
$fh_put( 'themes/id-mismatch/theme.json', $fh_theme( 'other' ) );
$fh_put( 'themes/good-theme/theme.json', $fh_theme( 'good-theme', array( 'places' => array( 'head' => 'x', 'aside' => '' ) ) ) );

add_filter(
	'fishotel_events_module_dirs',
	function ( $dirs ) use ( $fh_tmp ) {
		$dirs[] = $fh_tmp;
		return $dirs;
	}
);
Registry::reset();
$fh_k = Registry::kinds();
$fh_s = Registry::styles();
$fh_t = Registry::themes();
$fh_x = Registry::skipped();
check( 'a good kind in another folder: found, its namespace from its dashed id (Good_Two)', isset( $fh_k['good-two'] ) && 'good-two' === $fh_k['good-two']->id() );
check( 'the fixture kind still found (the later folder with its id is the one skipped)', isset( $fh_k['fixture'] ) && $fh_k['fixture'] instanceof Kind );
foreach ( array( 'Bad_Name', 'no-file', 'not-kind', 'nothing-back', 'wrong-id', 'wrong-ns', 'broken', 'throws', 'bad-shows', 'no-label', 'fixture' ) as $fh_id ) {
	check( 'kinds/' . $fh_id . ': skipped, with a reason', ( 'fixture' === $fh_id || ! isset( $fh_k[ $fh_id ] ) ) && ! empty( $fh_x[ 'kinds/' . $fh_id ] ), json_encode( $fh_x ) );
}
check( 'good styles found', isset( $fh_s['good-style'] ) && isset( $fh_s['fixture'] ) && __DIR__ . '/fixtures/styles/fixture/' === $fh_s['fixture']['dir'] );
check( 'a folder outside the plugin has no address', '' === $fh_s['good-style']['url'] );
foreach ( array( 'bad-json', 'id-mismatch', 'fits-unknown', 'no-js', 'js-outside', 'no-label', 'no-fits', 'plain', 'css-missing', 'Bad_Name', 'no-manifest', 'fixture' ) as $fh_id ) {
	check( 'styles/' . $fh_id . ': skipped, with a reason', ( 'fixture' === $fh_id || ! isset( $fh_s[ $fh_id ] ) ) && ! empty( $fh_x[ 'styles/' . $fh_id ] ) );
}
check( 'a good theme found, an empty place kept as empty', isset( $fh_t['good-theme'] ) && array( 'head' => 'x', 'aside' => '' ) === $fh_t['good-theme']['places'] );
foreach ( array( 'no-css', 'bad-place', 'bad-pairs', 'pairs-not-vars', 'bad-json', 'id-mismatch' ) as $fh_id ) {
	check( 'themes/' . $fh_id . ': skipped, with a reason', ! isset( $fh_t[ $fh_id ] ) && ! empty( $fh_x[ 'themes/' . $fh_id ] ) );
}
check( 'the reasons are plain sentences', false === strpos( implode( ' ', $fh_x ), 'Exception' ) && false === strpos( implode( ' ', $fh_x ), 'Stack' ) );

echo "5. What the review found\n";
check( 'kind_dir() / kind_url(): the folder and address a kind was found in (its assets() are relative to it)', __DIR__ . '/fixtures/kinds/fixture/' === Registry::kind_dir( 'fixture' ) && FISHOTEL_MISC_URL . 'includes/sections/events/tests/fixtures/kinds/fixture/' === Registry::kind_url( 'fixture' ) );
check( '… a kind outside the plugin: its folder, no address; an unknown kind: empty', $fh_tmp . 'kinds/good-two/' === Registry::kind_dir( 'good-two' ) && '' === Registry::kind_url( 'good-two' ) && '' === Registry::kind_dir( 'nope' ) && '' === Registry::kind_url( 'nope' ) );
foreach ( array( 'label' => 'label', 'shows' => 'shows', 'ranked' => 'ranked_grows' ) as $fh_n => $fh_m ) {
	$fh_put( 'kinds/throws-' . $fh_n . '/kind.php', $fh_kind( 'Throws_' . ucfirst( $fh_n ), 'throws-' . $fh_n, "\tpublic function $fh_m() { throw new \\RuntimeException( 'no' ); }\n" ) );
}
$fh_put( 'kinds/throws-id/kind.php', str_replace( "return 'throws-id';", "throw new \\RuntimeException( 'no' );", $fh_kind( 'Throws_Id', 'throws-id' ) ) );
$fh_put( 'kinds/boot-throws/kind.php', $fh_kind( 'Boot_Throws', 'boot-throws', "\tpublic function boot() { throw new \\RuntimeException( 'no' ); }\n" ) );
$fh_put( 'kinds/trail-/kind.php', $fh_kind( 'Trail_', 'trail-' ) );
$fh_put( 'kinds/two--dashes/kind.php', $fh_kind( 'Two__Dashes', 'two--dashes' ) );
$fh_put( 'kinds/evald/kind.php', $fh_kind( 'Evald', 'evald' ) );
eval( 'namespace FisHotel\\Misc\\Sections\\Events\\Kinds\\Evald; class Kind extends \\FisHotel\\Misc\\Sections\\Events\\Kinds\\Fixture\\Kind { public function id() { return "evald"; } }' );
$fh_put( 'kinds/pre-loaded/kind.php', $fh_kind( 'Pre_Loaded', 'pre-loaded' ) );
$fh_pre = require $fh_tmp . 'kinds/pre-loaded/kind.php'; // what a kind's own test may do first
$fh_put( 'themes/fixture/theme.json', $fh_theme( 'fixture' ) );
$fh_put( 'themes/fixture/theme.css', '.fhe-theme-fixture { --fhe-text: #000; --fhe-bg: #fff; }' );
$fh_put( 'themes/end-/theme.json', $fh_theme( 'end-' ) );
$fh_put( 'themes/end-/theme.css', '.fhe-theme-end- { --fhe-text: #000; --fhe-bg: #fff; }' );
$fh_put( 'styles/b--c/style.json', $fh_style( 'b--c' ) );
$fh_put( 'styles/b--c/style.js', '// x' );
Registry::reset();
$fh_k = null;
$fh_e = '';
try {
	$fh_k = Registry::kinds();
	$fh_x = Registry::skipped();
} catch ( \Throwable $e ) {
	$fh_e = $e->getMessage();
}
check( 'a kind whose id(), label(), shows() or ranked_grows() throws does not take the registry (and so every page) down', '' === $fh_e && is_array( $fh_k ), $fh_e );
foreach ( array( 'label', 'id', 'shows', 'ranked' ) as $fh_n ) {
	check( '… kinds/throws-' . $fh_n . ': skipped, with a reason', is_array( $fh_k ) && ! isset( $fh_k[ 'throws-' . $fh_n ] ) && ! empty( $fh_x[ 'kinds/throws-' . $fh_n ] ) );
}
check( '… the others still found', is_array( $fh_k ) && isset( $fh_k['fixture'], $fh_k['good-two'] ) );
check( 'a kind.php its own test required first: the registry uses it (not "another folder has this name")', is_array( $fh_k ) && isset( $fh_k['pre-loaded'] ) && $fh_pre instanceof Kind && empty( $fh_x['kinds/pre-loaded'] ), json_encode( $fh_x['kinds/pre-loaded'] ?? '' ) );
check( '… a class of that name declared elsewhere is still refused', is_array( $fh_k ) && ! isset( $fh_k['evald'] ) && ! empty( $fh_x['kinds/evald'] ) );
check( 'an id ending in a dash or with two dashes together: skipped', is_array( $fh_k ) && ! isset( $fh_k['trail-'] ) && ! isset( $fh_k['two--dashes'] ) && ! empty( $fh_x['kinds/trail-'] ) && ! empty( $fh_x['kinds/two--dashes'] ) && ! empty( $fh_x['styles/b--c'] ) && ! empty( $fh_x['themes/end-'] ) );
$fh_t = Registry::themes();
check( 'themes: the earlier folder with an id wins, the later one is skipped and named', __DIR__ . '/fixtures/themes/fixture/' === $fh_t['fixture']['dir'] && ! empty( Registry::skipped()['themes/fixture'] ) );
check( 'styles: the same', __DIR__ . '/fixtures/styles/fixture/' === Registry::styles()['fixture']['dir'] && ! empty( Registry::skipped()['styles/fixture'] ) );
$fh_e = '';
try {
	Registry::boot_kinds();
} catch ( \Throwable $e ) {
	$fh_e = $e->getMessage();
}
check( 'a kind whose boot() throws: the others boot, it is named in skipped()', '' === $fh_e && ! empty( Registry::skipped()['kinds/boot-throws'] ) );
check( '… and it is no longer offered in kinds() (its hooks may be half added)', ! isset( Registry::kinds()['boot-throws'] ) && isset( Registry::kinds()['fixture'] ) );
Registry::reset();
check( '… not even after reset()', ! isset( Registry::kinds()['boot-throws'] ) && ! empty( Registry::skipped()['kinds/boot-throws'] ) );
$GLOBALS['fhe_fixture_boots'] = 0;
Registry::boot_kinds();
check( 'boot_kinds() again boots no kind twice', 0 === $GLOBALS['fhe_fixture_boots'] );

// Tidy up the temporary folders.
$fh_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fh_tmp, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
foreach ( $fh_it as $fh_f ) {
	$fh_f->isDir() ? rmdir( $fh_f->getPathname() ) : unlink( $fh_f->getPathname() );
}
rmdir( $fh_tmp );

fh_finish();
