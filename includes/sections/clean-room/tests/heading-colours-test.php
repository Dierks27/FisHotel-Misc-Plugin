<?php
/**
 * Headings of the Systems screens read with the Dark admin tick off.
 *
 * Systems is dark whatever the owner's Dark admin tick says, but with the
 * tick off WordPress's own heading colour (#1d2327) is left on every h2–h6
 * that has no colour of its own: dark on the dark card (1.15 : 1, the
 * proof of 0.46.33 found the tie panel's line headings so). Every heading
 * with a class in the Systems views must get a colour from one of its
 * classes in the section's style sheets (or the shared Tools sheet), and
 * that colour (the fallback of a var()) must read at 4.5 : 1 on the card
 * (#2d2d2d).
 *
 * Run from the plugin root:  php includes/sections/clean-room/tests/heading-colours-test.php
 */

require_once __DIR__ . '/wp-stubs.php';

$fh_root = dirname( __DIR__, 4 ) . '/';

/** Relative luminance of #rrggbb. */
function fh_hc_lum( $hex ) {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$c = array();
	foreach ( array( 0, 2, 4 ) as $i ) {
		$v   = hexdec( substr( $hex, $i, 2 ) ) / 255;
		$c[] = $v <= 0.03928 ? $v / 12.92 : pow( ( $v + 0.055 ) / 1.055, 2.4 );
	}
	return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

/** Contrast of two #rrggbb. */
function fh_hc_ratio( $a, $b ) {
	$la = fh_hc_lum( $a );
	$lb = fh_hc_lum( $b );
	return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
}

// Class → the text colour its rules give (the last hex of the value: a var()'s fallback; a var()
// with none: the Tools variable's own value).
$fh_colours = array();
$fh_sheets  = array_merge( glob( $fh_root . 'includes/sections/clean-room/css/*.css' ), array( $fh_root . 'admin/css/admin-style.css' ) );
preg_match_all( '#(--fh-[a-z-]+)\s*:\s*(\#[0-9a-fA-F]{6})\b#', (string) file_get_contents( $fh_root . 'admin/css/admin-style.css' ), $fh_vm );
$fh_vars = array();
foreach ( $fh_vm[1] as $fh_i => $fh_v ) {
	if ( ! isset( $fh_vars[ $fh_v ] ) ) {
		$fh_vars[ $fh_v ] = $fh_vm[2][ $fh_i ];
	}
}
foreach ( $fh_sheets as $fh_sheet ) {
	$css = preg_replace( '#/\*.*?\*/#s', '', (string) file_get_contents( $fh_sheet ) );
	preg_match_all( '#([^{}]+)\{([^{}]*)\}#', $css, $mm, PREG_SET_ORDER );
	foreach ( $mm as $m ) {
		if ( ! preg_match( '#(?:^|[;\s])color\s*:\s*([^;]+)#', $m[2], $cm ) ) {
			continue;
		}
		if ( preg_match_all( '/#[0-9a-fA-F]{6}\b|#[0-9a-fA-F]{3}\b/', $cm[1], $hm ) ) {
			$hex = end( $hm[0] );
		} elseif ( preg_match( '#^var\(\s*(--fh-[a-z-]+)\s*\)#', trim( $cm[1] ), $vm ) && isset( $fh_vars[ $vm[1] ] ) ) {
			$hex = $fh_vars[ $vm[1] ];
		} else {
			continue;
		}
		foreach ( explode( ',', $m[1] ) as $sel ) {
			$parts = preg_split( '#\s+|>|\+|~#', trim( $sel ) );
			$last  = (string) end( $parts );
			if ( false !== strpos( $last, ':' ) ) {
				continue; // A :hover / :focus colour is not the heading's own.
			}
			if ( preg_match_all( '#\.([A-Za-z0-9_-]+)#', $last, $km ) ) {
				foreach ( $km[1] as $k ) {
					$fh_colours[ $k ] = $hex;
				}
			}
		}
	}
}

$fh_files = array_merge( glob( $fh_root . 'includes/sections/clean-room/views/*.php' ), glob( $fh_root . 'includes/sections/clean-room/*.php' ) );
$fh_seen  = 0;
$fh_bad   = array();
foreach ( $fh_files as $fh_file ) {
	preg_match_all( '#<h([2-6])\b[^>]*\bclass="([^"<]*)"#', (string) file_get_contents( $fh_file ), $hh, PREG_SET_ORDER );
	foreach ( $hh as $h ) {
		++$fh_seen;
		$hex = null;
		foreach ( preg_split( '#\s+#', trim( $h[2] ) ) as $k ) {
			if ( isset( $fh_colours[ $k ] ) ) {
				$hex = $fh_colours[ $k ];
			}
		}
		if ( null === $hex ) {
			$fh_bad[] = basename( $fh_file ) . ': <h' . $h[1] . ' class="' . $h[2] . '"> has no colour of its own (WordPress\'s #1d2327 on the dark card)';
		} elseif ( fh_hc_ratio( $hex, '#2d2d2d' ) < 4.5 ) {
			$fh_bad[] = basename( $fh_file ) . ': <h' . $h[1] . ' class="' . $h[2] . '"> ' . $hex . ' reads ' . round( fh_hc_ratio( $hex, '#2d2d2d' ), 2 ) . ' : 1';
		}
	}
}

echo "1. Headings of the Systems screens with the Dark admin tick off\n";
check( 'the scan found the headings (at least 60)', $fh_seen >= 60, (string) $fh_seen );
check( 'every heading with a class has its own light colour (4.5 : 1 on #2d2d2d)', array() === $fh_bad, implode( "\n       ", $fh_bad ) );
check( 'the tie panel\'s line heading is among them', false !== strpos( (string) file_get_contents( $fh_root . 'includes/sections/clean-room/views/order-tie.php' ), '<h3 class="fh-cr-tie__head">' ) );
check( 'WordPress\'s heading colour itself would fail the 4.5 : 1 (the sum is right)', fh_hc_ratio( '#1d2327', '#2d2d2d' ) < 1.3 && fh_hc_ratio( '#e0e0e0', '#2d2d2d' ) > 10 );

fh_finish();
