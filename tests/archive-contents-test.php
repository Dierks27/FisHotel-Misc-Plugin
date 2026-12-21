<?php
/**
 * What a site receives: the update zip is GitHub's archive of the main
 * branch, which follows .gitattributes (export-ignore) exactly as
 * "git archive" does. This test builds that archive from HEAD (with the
 * work tree's .gitattributes) and fails when
 *   - a folder named tests (at any depth), .github, .gitattributes,
 *     .gitignore or a development tool would be in it;
 *   - any other tracked file would be missing from it (the plugin needs it);
 *   - a PHP file in it names a tests folder in code (not in a comment),
 *     other than the Events registry's rule that skips such a folder.
 *
 *   php tests/archive-contents-test.php
 *
 * Needs git and a git work tree whose top is the plugin folder (CI runs
 * from a checkout). Anywhere else — an unpacked zip, a site — it says
 * SKIPPED and passes. CLI only.
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
$root     = dirname( __DIR__ );
$failures = 0;
function check( $label, $ok, $detail = '' ) {
	global $failures;
	if ( $ok ) {
		echo "  ok   {$label}\n";
	} else {
		$failures++;
		echo "  FAIL {$label}" . ( '' !== $detail ? ' — ' . $detail : '' ) . "\n";
	}
}

/**
 * Run git in the plugin folder; null when it cannot run or fails.
 *
 * @param string $args Arguments (already shell-safe).
 * @return string|null Its output.
 */
function fh_git( $args ) {
	global $root;
	if ( ! function_exists( 'proc_open' ) ) {
		return null;
	}
	$proc = proc_open( 'git -C ' . escapeshellarg( $root ) . ' ' . $args, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	if ( ! is_resource( $proc ) ) {
		return null;
	}
	$out = stream_get_contents( $pipes[1] );
	stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	return 0 === proc_close( $proc ) ? (string) $out : null;
}

$top = fh_git( 'rev-parse --show-toplevel' );
if ( null === $top || realpath( trim( $top ) ) !== realpath( $root ) || null === fh_git( 'rev-parse --verify -q HEAD' ) ) {
	echo "SKIPPED: not run inside the plugin's own git work tree (nothing to archive here).\n";
	exit( 0 );
}

/**
 * The paths in a tar stream (ustar names with their prefix, pax "path"
 * records), folders left out.
 *
 * @param string $tar The archive.
 * @return string[]
 */
function fh_tar_paths( $tar ) {
	$out  = array();
	$next = null;
	$at   = 0;
	$len  = strlen( $tar );
	while ( $at + 512 <= $len ) {
		$head = substr( $tar, $at, 512 );
		if ( str_repeat( "\0", 512 ) === $head ) {
			break;
		}
		$name   = rtrim( substr( $head, 0, 100 ), "\0" );
		$size   = (int) octdec( trim( substr( $head, 124, 12 ), "\0 " ) );
		$type   = substr( $head, 156, 1 );
		$prefix = rtrim( substr( $head, 345, 155 ), "\0" );
		$data   = substr( $tar, $at + 512, $size );
		$at    += 512 + (int) ( ceil( $size / 512 ) * 512 );
		if ( 'x' === $type ) {
			foreach ( explode( "\n", $data ) as $record ) {
				$eq = strpos( $record, ' path=' );
				if ( false !== $eq ) {
					$next = substr( $record, $eq + 6 );
				}
			}
			continue;
		}
		if ( 'g' === $type ) {
			continue;
		}
		$path = null !== $next ? $next : ( '' !== $prefix ? $prefix . '/' . $name : $name );
		$next = null;
		if ( '5' !== $type && '/' !== substr( $path, -1 ) ) {
			$out[] = $path;
		}
	}
	return $out;
}

/**
 * Whether a tracked file only serves development (never shipped).
 *
 * @param string $path Path from the plugin folder.
 * @return bool
 */
function fh_dev_only( $path ) {
	return in_array( 'tests', explode( '/', $path ), true )
		|| 0 === strpos( $path, '.github/' )
		|| in_array( $path, array( '.gitattributes', '.gitignore' ), true )
		|| 0 === strpos( $path, 'includes/sections/shop-app/tools/' );
}

$tar     = fh_git( 'archive --worktree-attributes --format=tar HEAD' );
$tracked = fh_git( 'ls-tree -r --name-only HEAD' );
check( 'git archive of HEAD and its file list could be read', null !== $tar && null !== $tracked );
if ( null === $tar || null === $tracked ) {
	echo "\n{$failures} failed.\n";
	exit( 1 );
}
$shipped = fh_tar_paths( $tar );
$tracked = array_values( array_filter( explode( "\n", $tracked ), 'strlen' ) );

check( 'the archive holds the plugin (main file, README, a section)', in_array( 'fishotel-misc-plugin.php', $shipped, true ) && in_array( 'README.md', $shipped, true ) && in_array( 'includes/sections/clean-room/class-clean-room.php', $shipped, true ), count( $shipped ) . ' files' );

$tests = array_values( array_filter( $shipped, static function ( $p ) { return in_array( 'tests', explode( '/', $p ), true ); } ) );
check( 'no folder named tests at any depth is in it', array() === $tests, implode( ', ', array_slice( $tests, 0, 5 ) ) . ( count( $tests ) > 5 ? ' … (' . count( $tests ) . ')' : '' ) );

$dev = array_values( array_filter( $shipped, 'fh_dev_only' ) );
check( 'no .github, .gitattributes, .gitignore or development tool is in it', array() === $dev, implode( ', ', array_slice( $dev, 0, 5 ) ) );

$want    = array_values( array_filter( $tracked, static function ( $p ) { return ! fh_dev_only( $p ); } ) );
$missing = array_values( array_diff( $want, $shipped ) );
$extra   = array_values( array_diff( $shipped, $want ) );
check( 'every other tracked file is in it (nothing the plugin needs is left out)', array() === $missing, implode( ', ', array_slice( $missing, 0, 5 ) ) );
check( 'and nothing else', array() === $extra, implode( ', ', array_slice( $extra, 0, 5 ) ) );
check( 'tests and development files are tracked (the rule has something to leave out)', count( $tracked ) > count( $want ) && in_array( 'tests/hook-callbacks-test.php', $tracked, true ) );

// Nothing that ships reads from a tests folder: a PHP string naming one is either the Events registry's skip rule or a fault.
$named = array();
foreach ( $shipped as $path ) {
	if ( '.php' !== substr( $path, -4 ) || ! is_file( $root . '/' . $path ) ) {
		continue;
	}
	foreach ( token_get_all( (string) file_get_contents( $root . '/' . $path ) ) as $token ) {
		if ( is_array( $token ) && in_array( $token[0], array( T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE ), true ) ) {
			$text = trim( (string) $token[1], "'\"" );
			if ( 'tests' === $text || false !== strpos( $text, 'tests/' ) || false !== strpos( $text, '/tests' ) ) {
				$named[] = $path . ':' . $token[2] . ' ' . $token[1];
			}
		}
	}
}
check( 'no shipped PHP names a tests folder in code, but the Events registry skipping one', array( 'includes/sections/events/core/class-registry.php' ) === array_values( array_unique( array_map( static function ( $n ) { return substr( $n, 0, strpos( $n, ':' ) ); }, $named ) ) ), implode( ' | ', $named ) );

echo "  (" . count( $shipped ) . ' files shipped of ' . count( $tracked ) . " tracked)\n";
echo $failures ? "\n{$failures} failed.\n" : "\nAll passed.\n";
exit( $failures ? 1 : 0 );
