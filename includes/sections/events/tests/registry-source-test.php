<?php
/**
 * Core\Registry reads a kind folder's PHP BEFORE it requires it, so a
 * folder that would end the request with an error PHP cannot catch (a
 * class declared twice, a method left out or written the wrong way) is
 * skipped and named, and the rest of the site keeps working:
 *   - a copied folder still using its original's namespace (sorting after
 *     it, and sorting BEFORE it: the original is still the one used)
 *   - a copy whose kind.php was renamed but whose helper file was not
 *   - no act(); act() static, private, with a parameter too few or a
 *     type that does not match; a method written twice; no class Kind
 *   - a good kind (helper class in its own namespace, a parent class in
 *     the folder, `Core\Ctx` written through a `use`) still loads
 *   - a second folder with a name already taken names both folders
 * Run alone, a failure here is the request dying (exit 255), which is what
 * the check prevents.
 *
 * Run from the plugin root:  php includes/sections/events/tests/registry-source-test.php
 */

require_once __DIR__ . '/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Kind;
use FisHotel\Misc\Sections\Events\Core\Registry;

fh_core_fixtures();

$fh_first = sys_get_temp_dir() . '/fhe-src-first-' . getmypid() . '/';
$fh_last  = sys_get_temp_dir() . '/fhe-src-last-' . getmypid() . '/';
$fh_real  = FISHOTEL_MISC_PATH . 'includes/sections/events/kinds/';
$fh_put   = function ( $base, $rel, $text ) {
	if ( ! is_dir( dirname( $base . $rel ) ) ) {
		mkdir( dirname( $base . $rel ), 0777, true );
	}
	file_put_contents( $base . $rel, $text );
};
$fh_copy = function ( $from, $base, $to ) use ( $fh_put ) {
	foreach ( glob( $from . '*.php' ) as $f ) {
		$fh_put( $base, 'kinds/' . $to . '/' . basename( $f ), file_get_contents( $f ) );
	}
};
// A whole kind in one file, in namespace $ns, with $methods as its body.
$fh_kind = function ( $ns, $methods, $head = '' ) {
	return "<?php\nnamespace FisHotel\\Misc\\Sections\\Events\\Kinds\\$ns;\nuse FisHotel\\Misc\\Sections\\Events\\Core;\ndefined( 'ABSPATH' ) || exit;\n$head" .
		"class Kind extends Core\\Kind_Base {\n$methods}\nreturn new Kind();\n";
};
$fh_all = function ( $id, $skip = '', $act = "\tpublic function act( \$do, array \$c, array \$state, array \$input, Core\\Ctx \$ctx ) { return array(); }\n" ) {
	$m = array(
		'id'        => "\tpublic function id() { return '$id'; }\n",
		'label'     => "\tpublic function label() { return 'A test kind'; }\n",
		'shows'     => "\tpublic function shows() { return 'names'; }\n",
		'fields'    => "\tpublic function fields() { return array(); }\n",
		'clean'     => "\tpublic function clean( array \$posted, array \$old, \$locked ) { return array( 'settings' => array(), 'errors' => array() ); }\n",
		'actions'   => "\tpublic function actions( array \$c, array \$state, Core\\Ctx \$ctx ) { return array(); }\n",
		'act'       => $act,
		'label_for' => "\tpublic function label_for( array \$record ) { return ''; }\n",
	);
	unset( $m[ $skip ] );
	return implode( '', $m );
};

// Sorts BEFORE the real kinds (its base folder is given first): a copy of byhand with byhand's namespace.
$fh_copy( $fh_real . 'byhand/', $fh_first, 'aa-byhand' );
// After them: a copy of byhand, a copy of closest whose kind.php alone was renamed.
$fh_copy( $fh_real . 'byhand/', $fh_last, 'byhand-copy' );
$fh_copy( $fh_real . 'closest/', $fh_last, 'closest-two' );
$fh_put( $fh_last, 'kinds/closest-two/kind.php', str_replace( 'Kinds\\Closest;', 'Kinds\\Closest_Two;', file_get_contents( $fh_real . 'closest/kind.php' ) ) );
$fh_put( $fh_last, 'kinds/no-act/kind.php', $fh_kind( 'No_Act', $fh_all( 'no-act', 'act' ) ) );
$fh_put( $fh_last, 'kinds/static-act/kind.php', $fh_kind( 'Static_Act', $fh_all( 'static-act', '', "\tpublic static function act( \$do, array \$c, array \$state, array \$input, Core\\Ctx \$ctx ) { return array(); }\n" ) ) );
$fh_put( $fh_last, 'kinds/private-act/kind.php', $fh_kind( 'Private_Act', $fh_all( 'private-act', '', "\tprivate function act( \$do, array \$c, array \$state, array \$input, Core\\Ctx \$ctx ) { return array(); }\n" ) ) );
$fh_put( $fh_last, 'kinds/short-act/kind.php', $fh_kind( 'Short_Act', $fh_all( 'short-act', '', "\tpublic function act( \$do, array \$c, array \$state, array \$input ) { return array(); }\n" ) ) );
$fh_put( $fh_last, 'kinds/typed-act/kind.php', $fh_kind( 'Typed_Act', $fh_all( 'typed-act', '', "\tpublic function act( string \$do, array \$c, array \$state, array \$input, Core\\Ctx \$ctx ) { return array(); }\n" ) ) );
$fh_put( $fh_last, 'kinds/extra-act/kind.php', $fh_kind( 'Extra_Act', $fh_all( 'extra-act', '', "\tpublic function act( \$do, array \$c, array \$state, array \$input, Core\\Ctx \$ctx, \$more ) { return array(); }\n" ) ) );
$fh_put( $fh_last, 'kinds/twice/kind.php', $fh_kind( 'Twice', $fh_all( 'twice' ) . "\tpublic function label() { return 'again'; }\n" ) );
$fh_put( $fh_last, 'kinds/static-keep/kind.php', $fh_kind( 'Static_Keep', $fh_all( 'static-keep' ) . "\tpublic function keep( array \$a, array \$keys ) { return \$a; }\n" ) );
$fh_put( $fh_last, 'kinds/no-class/kind.php', "<?php\nnamespace FisHotel\\Misc\\Sections\\Events\\Kinds\\No_Class;\nreturn null;\n" );
// Good: a parent class in a helper file of the folder, an optional extra parameter, a widened type.
$fh_put( $fh_last, 'kinds/good-src/class-base.php', "<?php\nnamespace FisHotel\\Misc\\Sections\\Events\\Kinds\\Good_Src;\nuse FisHotel\\Misc\\Sections\\Events\\Core\\Kind_Base as Base_Of_All;\nabstract class Base extends Base_Of_All {\n\tpublic function label_for( array \$record ) { return ''; }\n}\nfunction helper() { return 1; }\n" );
$fh_put(
	$fh_last,
	'kinds/good-src/kind.php',
	str_replace(
		array( 'extends Core\\Kind_Base', "\tpublic function label_for( array \$record ) { return ''; }\n" ),
		array( 'extends Base', '' ),
		$fh_kind( 'Good_Src', $fh_all( 'good-src', '', "\tpublic function act( \$do, array \$c, array \$state, array \$input, Core\\Ctx \$ctx, \$more = null ) { return array(); }\n" ) . "\tpublic function is_locked( ?array \$state ) { return ''; }\n", "require_once __DIR__ . '/class-base.php';\n" )
	)
);
$fh_put( $fh_last, 'kinds/good-src/tests/x-test.php', "<?php\nnamespace Anything\\Else;\nclass Kind {}\n" );

add_filter(
	'fishotel_events_module_dirs',
	function ( $dirs ) use ( $fh_first, $fh_last ) {
		array_unshift( $dirs, $fh_first );
		$dirs[] = $fh_last;
		return $dirs;
	},
	20
);
Registry::reset();

echo "1. Copied folders are skipped before they are loaded\n";
$fh_k = Registry::kinds();
$fh_x = Registry::skipped();
check( 'the request goes on (no fatal error), the real kinds all found', isset( $fh_k['byhand'], $fh_k['closest'], $fh_k['drawing'], $fh_k['game'] ), json_encode( array_keys( $fh_k ) ) );
check( 'a copy that sorts first does not push the original out: byhand is the real folder', $fh_real . 'byhand/' === Registry::kind_dir( 'byhand' ) && $fh_k['byhand'] instanceof Kind );
foreach ( array( 'aa-byhand', 'byhand-copy' ) as $fh_id ) {
	check( "kinds/$fh_id (byhand's namespace): skipped and named", ! isset( $fh_k[ $fh_id ] ) && false !== strpos( $fh_x[ 'kinds/' . $fh_id ] ?? '', 'namespace' ), $fh_x[ 'kinds/' . $fh_id ] ?? '' );
}
check( 'a copy whose helper file kept the old namespace: skipped, naming that file', ! isset( $fh_k['closest-two'] ) && false !== strpos( $fh_x['kinds/closest-two'] ?? '', 'class-reader.php' ), $fh_x['kinds/closest-two'] ?? '' );

echo "2. Methods PHP would refuse are caught first\n";
$fh_want = array(
	'no-act'      => 'has no act()',
	'static-act'  => 'act() must not be static',
	'private-act' => 'act() must be public',
	'short-act'   => 'act() must take the same parameters',
	'typed-act'   => 'act() must take the same parameters',
	'extra-act'   => 'act() must take the same parameters',
	'twice'       => 'label() twice',
	'static-keep' => 'keep() must be static',
	'no-class'    => 'must declare the class',
);
foreach ( $fh_want as $fh_id => $fh_says ) {
	check( "kinds/$fh_id: skipped, the reason says \"$fh_says\"", ! isset( $fh_k[ $fh_id ] ) && false !== strpos( $fh_x[ 'kinds/' . $fh_id ] ?? '', $fh_says ), $fh_x[ 'kinds/' . $fh_id ] ?? '' );
}
check( 'a good kind (parent class and a function in its own helper file, an optional extra parameter, a widened type, a test file in any namespace): loaded', isset( $fh_k['good-src'] ) && empty( $fh_x['kinds/good-src'] ), $fh_x['kinds/good-src'] ?? '' );
check( '… and the fixture kind too', isset( $fh_k['fixture'] ) );

echo "3. A second folder with a name already taken names both folders\n";
$fh_put( $fh_last, 'kinds/fixture/kind.php', file_get_contents( __DIR__ . '/fixtures/kinds/fixture/kind.php' ) );
$fh_put( $fh_last, 'styles/fixture/style.json', '{}' );
$fh_put( $fh_last, 'themes/fixture/theme.json', '{}' );
Registry::reset();
Registry::kinds();
$fh_x = Registry::skipped();
foreach ( array( 'kinds', 'styles', 'themes' ) as $fh_sort ) {
	$fh_line = $fh_x[ $fh_sort . '/fixture' ] ?? '';
	check( "$fh_sort/fixture: the skipped folder and the folder kept are both named", false !== strpos( $fh_line, $fh_last . $fh_sort . '/fixture/' ) && false !== strpos( $fh_line, 'includes/sections/events/tests/fixtures/' . $fh_sort . '/fixture/' ), $fh_line );
}

echo "4. declared() reads PHP 7.4 and PHP 8 tokens alike\n";
$fh_d = Registry::declared( "<?php\nnamespace A\\B;\nuse X\\Y as Z;\nuse function F\\g;\nabstract class C extends Z\\Base { public function f( array \$a, &\$b, ...\$c ) { \$x = function () {}; return new class {}; } }\nfunction h() {}\n" );
check( 'namespace, the class with its parent through the use line, its method and parameters, the function', array( 'A\\B' ) === $fh_d['namespaces'] && array( 'A\\B\\C' ) === array_keys( $fh_d['classes'] ) && 'X\\Y\\Base' === $fh_d['classes']['A\\B\\C']['extends'] && $fh_d['classes']['A\\B\\C']['abstract'] && array( 'f' ) === array_keys( $fh_d['classes']['A\\B\\C']['methods'] ) && array( array( 'array', false, false, false, true ), array( '', false, false, true, true ), array( '', false, true, false, true ) ) === $fh_d['classes']['A\\B\\C']['methods']['f']['params'] && array( 'A\\B\\h' ) === $fh_d['functions'], json_encode( $fh_d ) );

foreach ( array( $fh_first, $fh_last ) as $fh_base ) {
	$fh_it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $fh_base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $fh_it as $fh_f ) {
		$fh_f->isDir() ? rmdir( $fh_f->getPathname() ) : unlink( $fh_f->getPathname() );
	}
	rmdir( $fh_base );
}
fh_finish();
