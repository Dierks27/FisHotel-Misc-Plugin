<?php
/**
 * The owner's Events screens in the FisHotel Tools look (0.46.33).
 *
 * In 0.46.32 the screens were drawn with WordPress's own light elements
 * (a bare <h1>, the light tabs, white cards, pale help text) on the
 * Tools pages' dark page: the title and headings were dark on dark and
 * a card's help text pale on white. This test renders every owner screen
 * the other Events tests render (whole-event-test, event-admin-test,
 * core-fixes-test and walk-fixes-test run again as child processes with
 * FHE_SCREENS_OUT set, so every way of picking a winner in every state,
 * refusals, confirm sentences, Copy for the forum, the Games and drawings
 * tab …) plus the empty list, New event and the screen shown while the old
 * stand-alone plugin is active, and checks:
 *
 *   A. each screen is a Tools page: wrap + fishotel-misc-wrap +
 *      fishotel-misc-native, the header card (title, version badge) and
 *      the header end WordPress moves its notices below;
 *   B. no element carries a colour or background set by the Events admin
 *      stylesheets (css/events-admin.css, core/css/event-admin.css) outside
 *      the agreed short list below — and every agreed one is a FisHotel
 *      Tools variable that reads at 4.5 : 1 or more;
 *   C. every WordPress element on the screens that WordPress paints light
 *      (cards, notices, buttons, fields, tabs, tables, headings, help
 *      text …) has a dark rule in the shared admin stylesheet
 *      (admin/css/admin-style.css, opt-in class fishotel-misc-native);
 *   D. every text colour of those shared rules reads at 4.5 : 1 or more on
 *      the background it is put on (and on the page and card colours);
 *   and, first, that the checks fail on a planted white card.
 *
 * With FHE_LOOK_DUMP=<file> it also writes the screens it checked to that
 * file as JSON (owner-look.test.js measures them in Chromium).
 *
 * Run from the plugin root:  php includes/sections/events/tests/owner-look-test.php
 *
 * @package FisHotel\Misc\Sections\Events
 */

require_once __DIR__ . '/core-fixtures.php';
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
use FisHotel\Misc\Sections\Events\Events;
use FisHotel\Misc\Sections\Events\Core\Clock;

$fh_root = FISHOTEL_MISC_PATH;

/* ------------------------------------------------------------------ */
/*  CSS: rules, variables, contrast                                    */
/* ------------------------------------------------------------------ */

/**
 * The rules of a stylesheet, @media blocks flattened, @keyframes left out.
 *
 * @param string $css CSS.
 * @return array<int, array{sel: string[], decl: array<string,string>, raw: string}>
 */
function fh_css_rules( $css ) {
	$css   = (string) preg_replace( '#/\*.*?\*/#s', '', (string) $css );
	$rules = array();
	$len   = strlen( $css );
	$i     = 0;
	while ( $i < $len ) {
		$open = strpos( $css, '{', $i );
		if ( false === $open ) {
			break;
		}
		$head = trim( substr( $css, $i, $open - $i ) );
		if ( 0 === strpos( $head, '@' ) ) {
			// Find the matching close brace of the at-rule.
			$depth = 1;
			$j     = $open + 1;
			while ( $j < $len && $depth > 0 ) {
				if ( '{' === $css[ $j ] ) {
					$depth++;
				} elseif ( '}' === $css[ $j ] ) {
					$depth--;
				}
				$j++;
			}
			$inner = substr( $css, $open + 1, $j - $open - 2 );
			if ( 0 === stripos( $head, '@media' ) || 0 === stripos( $head, '@supports' ) ) {
				$rules = array_merge( $rules, fh_css_rules( $inner ) );
			}
			$i = $j;
			continue;
		}
		$close = strpos( $css, '}', $open );
		if ( false === $close ) {
			break;
		}
		$body = substr( $css, $open + 1, $close - $open - 1 );
		$decl = array();
		foreach ( explode( ';', $body ) as $d ) {
			$p = strpos( $d, ':' );
			if ( false === $p ) {
				continue;
			}
			$decl[ strtolower( trim( substr( $d, 0, $p ) ) ) ] = trim( substr( $d, $p + 1 ) );
		}
		$sels = array();
		foreach ( explode( ',', $head ) as $s ) {
			$s = trim( (string) preg_replace( '/\s+/', ' ', $s ) );
			if ( '' !== $s ) {
				$sels[] = $s;
			}
		}
		$rules[] = array(
			'sel'  => $sels,
			'decl' => $decl,
			'raw'  => $head,
		);
		$i = $close + 1;
	}
	return $rules;
}

/** The colour and background properties this test looks at. */
const FH_PAINT = array( 'color', 'background', 'background-color' );

/**
 * The --fh-* variables of admin-style.css's :root.
 *
 * @param array $rules Rules.
 * @return array<string,string>
 */
function fh_vars( array $rules ) {
	$vars = array();
	foreach ( $rules as $r ) {
		if ( in_array( ':root', $r['sel'], true ) ) {
			foreach ( $r['decl'] as $k => $v ) {
				if ( 0 === strpos( $k, '--' ) ) {
					$vars[ $k ] = $v;
				}
			}
		}
	}
	return $vars;
}

/**
 * A value as #rrggbb: a hex colour, or var(--x[, fallback]) read from $vars. Null when it is not one.
 *
 * @param string $v    Value.
 * @param array  $vars Variables.
 * @return string|null
 */
function fh_hex( $v, array $vars ) {
	$v = trim( str_replace( '!important', '', (string) $v ) );
	if ( preg_match( '/^var\(\s*(--[a-z0-9-]+)\s*(?:,\s*([^)]+))?\)$/i', $v, $m ) ) {
		if ( isset( $vars[ $m[1] ] ) ) {
			return fh_hex( $vars[ $m[1] ], $vars );
		}
		return isset( $m[2] ) ? fh_hex( $m[2], $vars ) : null;
	}
	if ( preg_match( '/^#([0-9a-f]{3})$/i', $v, $m ) ) {
		$h = strtolower( $m[1] );
		return '#' . $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
	}
	if ( preg_match( '/^#[0-9a-f]{6}$/i', $v ) ) {
		return strtolower( $v );
	}
	if ( 'white' === strtolower( $v ) ) {
		return '#ffffff';
	}
	return null;
}

/** WCAG contrast of two #rrggbb colours. */
function fh_contrast( $a, $b ) {
	$lum = function ( $hex ) {
		$c = array();
		foreach ( array( 1, 3, 5 ) as $i ) {
			$x   = hexdec( substr( $hex, $i, 2 ) ) / 255;
			$c[] = $x <= 0.03928 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	};
	$l1 = $lum( $a );
	$l2 = $lum( $b );
	return ( max( $l1, $l2 ) + 0.05 ) / ( min( $l1, $l2 ) + 0.05 );
}

/* ------------------------------------------------------------------ */
/*  Selectors on the rendered markup                                   */
/* ------------------------------------------------------------------ */

/**
 * A simple selector (tags, classes, ids, attributes, descendant and child
 * combinators; pseudo-classes and pseudo-elements read as the element
 * itself) as XPath. Null for anything else (the test then fails: keep the
 * Events stylesheets' colour selectors simple).
 *
 * @param string $sel Selector.
 * @return string|null
 */
function fh_xpath( $sel ) {
	if ( false !== strpos( $sel, ':not(' ) || false !== strpos( $sel, '+' ) || false !== strpos( $sel, '~' ) ) {
		return null;
	}
	$sel   = (string) preg_replace( '/::?[a-z-]+(\([^)]*\))?/i', '', $sel );
	$sel   = trim( (string) preg_replace( '/\s*>\s*/', ' > ', $sel ) );
	$parts = preg_split( '/\s+/', $sel );
	$xp    = '';
	$axis  = '//';
	foreach ( $parts as $p ) {
		if ( '>' === $p ) {
			$axis = '/';
			continue;
		}
		if ( ! preg_match( '/^([a-z0-9*]*)((?:[.#][a-z0-9_-]+|\[[^\]]+\])*)$/i', $p, $m ) ) {
			return null;
		}
		$tag  = '' === $m[1] ? '*' : strtolower( $m[1] );
		$pred = '';
		preg_match_all( '/([.#])([a-z0-9_-]+)|\[([a-z_-]+)(?:([*^$]?=)"?([^"\]]*)"?)?\]/i', $m[2], $mm, PREG_SET_ORDER );
		foreach ( $mm as $x ) {
			if ( '.' === $x[1] ) {
				$pred .= '[contains(concat(" ", normalize-space(@class), " "), " ' . $x[2] . ' ")]';
			} elseif ( '#' === $x[1] ) {
				$pred .= '[@id="' . $x[2] . '"]';
			} elseif ( empty( $x[4] ) ) {
				$pred .= '[@' . $x[3] . ']';
			} elseif ( '=' === $x[4] ) {
				$pred .= '[@' . $x[3] . '="' . $x[5] . '"]';
			} else {
				$pred .= '[contains(@' . $x[3] . ', "' . $x[5] . '")]';
			}
		}
		$xp  .= $axis . $tag . $pred;
		$axis = '//';
	}
	return $xp;
}

/** A screen's markup as a DOMXPath. */
function fh_dom( $html ) {
	$doc = new DOMDocument();
	libxml_use_internal_errors( true );
	$doc->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
	libxml_clear_errors();
	return new DOMXPath( $doc );
}

/* ------------------------------------------------------------------ */
/*  The checks, as functions (so the planted fault proves them first)  */
/* ------------------------------------------------------------------ */

/**
 * The agreed colours of the Events admin stylesheets: selector => the
 * colour properties it may set, each a FisHotel Tools variable. Only state
 * words and tinted bars; everything else takes the shared look.
 */
const FH_AGREED = array(
	'.fishotel-events .fhe-on'                                 => array( 'color' => 'var(--fh-text-success)' ),
	'.fishotel-events .fhe-off'                                => array( 'color' => 'var(--fh-text-danger)' ),
	'.fhe-next'                                                => array( 'background' => 'var(--fh-tint-info)' ),
	'.fhe-ev-contest.is-closed .fhe-ev-contest__state'         => array( 'color' => 'var(--fh-text-warning)' ),
	'.fhe-ev-contest.is-started .fhe-ev-contest__state'        => array( 'color' => 'var(--fh-text-warning)' ),
	'.fhe-ev-contest.is-decided .fhe-ev-contest__state'        => array( 'color' => 'var(--fh-text-success)' ),
	'.fhe-problems'                                            => array( 'color' => 'var(--fh-text-danger)' ),
	'.fhe-how__count.is-over'                                  => array( 'color' => 'var(--fh-text-danger)' ),
	'.fhe-ev .is-warn td'                                      => array( 'background' => 'var(--fh-tint-warning)' ),
);

/**
 * Problems with the Events admin stylesheets' colours on the screens (B).
 *
 * @param string $events_css The two Events admin stylesheets.
 * @param array  $vars       Tools variables.
 * @param array  $screens    Screens.
 * @return string[]
 */
function fh_events_colour_problems( $events_css, array $vars, array $screens ) {
	$out   = array();
	$doms  = array();
	foreach ( $screens as $i => $s ) {
		$doms[ $i ] = fh_dom( $s['html'] );
	}
	foreach ( fh_css_rules( $events_css ) as $r ) {
		$paint = array_intersect_key( $r['decl'], array_flip( FH_PAINT ) );
		if ( ! $paint ) {
			continue;
		}
		foreach ( $r['sel'] as $sel ) {
			$agreed = isset( FH_AGREED[ $sel ] ) ? FH_AGREED[ $sel ] : null;
			foreach ( $paint as $prop => $val ) {
				if ( $agreed && isset( $agreed[ $prop ] ) && $agreed[ $prop ] === $val ) {
					continue;
				}
				// Not agreed: name the elements that carry it, or the rule itself when none does.
				$xp = fh_xpath( $sel );
				if ( null === $xp ) {
					$out[] = "{$sel} { {$prop}: {$val} } — not on the agreed list, and too complex a selector to check";
					continue;
				}
				$hits = array();
				foreach ( $doms as $i => $d ) {
					$n = $d->query( $xp );
					if ( $n && $n->length ) {
						$el     = $n->item( 0 );
						$hits[] = $screens[ $i ]['test'] . ' ' . http_build_query( $screens[ $i ]['get'] ) . ' <' . $el->nodeName . ' class="' . $el->getAttribute( 'class' ) . '">';
					}
				}
				$out[] = "{$sel} { {$prop}: {$val} } — not on the agreed list" . ( $hits ? '; carried by ' . count( $hits ) . ' screen(s), e.g. ' . $hits[0] : '' );
			}
		}
	}
	return $out;
}

/** WordPress elements that WordPress paints light, and what the shared rule must set for each. */
const FH_WP_PAINTED = array(
	// label => [ XPath on the screen, regex a shared native selector must match, properties it must set ].
	'heading h1'        => array( '//h1', '/\bh1\b/', array( 'color' ) ),
	'heading h2'        => array( '//h2', '/\bh2\b/', array( 'color' ) ),
	'heading h3'        => array( '//h3', '/\bh3\b/', array( 'color' ) ),
	'card'              => array( '//*[contains(concat(" ", normalize-space(@class), " "), " card ")]', '/\.card\b/', array( 'color', 'background' ) ),
	'notice'            => array( '//*[contains(concat(" ", normalize-space(@class), " "), " notice ")]', '/\.notice\b(?!-)/', array( 'color', 'background' ) ),
	'help text'         => array( '//*[contains(concat(" ", normalize-space(@class), " "), " description ")]', '/\.description\b/', array( 'color' ) ),
	'button'            => array( '//*[contains(concat(" ", normalize-space(@class), " "), " button ")]', '/\.button\b(?!-)/', array( 'color', 'background' ) ),
	'primary button'    => array( '//*[contains(concat(" ", normalize-space(@class), " "), " button-primary ")]', '/\.button-primary\b/', array( 'color', 'background' ) ),
	'link button'       => array( '//*[contains(concat(" ", normalize-space(@class), " "), " button-link ")]', '/\.button-link\b(?!-)/', array( 'color' ) ),
	'delete link'       => array( '//*[contains(concat(" ", normalize-space(@class), " "), " button-link-delete ")]', '/\.button-link-delete\b/', array( 'color' ) ),
	'tab'               => array( '//*[contains(concat(" ", normalize-space(@class), " "), " nav-tab ")]', '/\.nav-tab\b(?!-)/', array( 'color', 'background' ) ),
	'current tab'       => array( '//*[contains(concat(" ", normalize-space(@class), " "), " nav-tab-active ")]', '/\.nav-tab-active\b/', array( 'color', 'background' ) ),
	'table'             => array( '//table[contains(concat(" ", normalize-space(@class), " "), " widefat ")]', '/\.widefat\b/', array( 'color', 'background' ) ),
	'table head'        => array( '//th', '/\bth\b/', array( 'color' ) ),
	'text field'        => array( '//input[@type="text" or @type="url" or @type="number" or @type="date" or @type="time" or @type="datetime-local"]', '/input\[type="text"\]/', array( 'color', 'background' ) ),
	'box'               => array( '//textarea', '/\btextarea\b/', array( 'color', 'background' ) ),
	'tick'              => array( '//input[@type="checkbox" or @type="radio"]', '/input\[type="checkbox"\]/', array( 'background' ) ),
	'group legend'      => array( '//legend', '/\blegend\b/', array( 'color' ) ),
	'fold-out heading'  => array( '//summary', '/\bsummary\b/', array( 'color' ) ),
	'label'             => array( '//label', '/\blabel\b/', array( 'color' ) ),
	'link'              => array( '//a[not(contains(@class, "button")) and not(contains(@class, "nav-tab"))]', '/(^|\s)a(:|$)/', array( 'color' ) ),
	'code'              => array( '//code', '/\bcode\b/', array( 'color', 'background' ) ),
);

/**
 * Problems with the shared rules (C): a WordPress element on a screen
 * with no shared dark rule.
 *
 * @param array $shared  admin-style.css rules.
 * @param array $screens Screens.
 * @return string[]
 */
function fh_shared_coverage_problems( array $shared, array $screens ) {
	$out = array();
	foreach ( FH_WP_PAINTED as $label => $what ) {
		$seen = '';
		foreach ( $screens as $s ) {
			$n = fh_dom( $s['html'] )->query( $what[0] );
			if ( $n && $n->length ) {
				$seen = $s['test'] . ' ' . http_build_query( $s['get'] );
				break;
			}
		}
		if ( '' === $seen ) {
			continue;
		}
		foreach ( $what[2] as $prop ) {
			$found = false;
			foreach ( $shared as $r ) {
				$has = 'background' === $prop ? ( isset( $r['decl']['background'] ) || isset( $r['decl']['background-color'] ) ) : isset( $r['decl'][ $prop ] );
				if ( ! $has ) {
					continue;
				}
				foreach ( $r['sel'] as $sel ) {
					if ( false !== strpos( $sel, '.fishotel-misc-native' ) && preg_match( $what[1], substr( $sel, strpos( $sel, '.fishotel-misc-native' ) + 21 ) ) ) {
						$found = true;
						break 2;
					}
				}
			}
			if ( ! $found ) {
				$out[] = "{$label} ({$what[0]}, on {$seen}): no shared .fishotel-misc-native rule sets its {$prop}";
			}
		}
	}
	return $out;
}

/** The backgrounds a shared text colour may sit on: the page, a card, a field, a striped row, a hover. */
const FH_GROUNDS = array( '--fh-bg-primary', '--fh-bg-secondary', '--fh-input', '--fh-row-alt', '--fh-bg-hover' );

/**
 * Problems with the shared rules' contrast (D), and with the agreed
 * Events colours (B): every text colour at 4.5 : 1 on its own background
 * (when the rule sets one) and on the grounds above (when it does not).
 *
 * @param array $rules Rules (a native-scoped subset or the Events agreed ones).
 * @param array $vars  Tools variables.
 * @param bool  $all   Check every rule (not only .fishotel-misc-native ones).
 * @return string[]
 */
function fh_contrast_problems( array $rules, array $vars, $all = false ) {
	$out = array();
	foreach ( $rules as $r ) {
		$native = false;
		foreach ( $r['sel'] as $s ) {
			$native = $native || false !== strpos( $s, '.fishotel-misc-native' );
		}
		if ( ! $all && ! $native ) {
			continue;
		}
		$bgv = isset( $r['decl']['background-color'] ) ? $r['decl']['background-color'] : ( isset( $r['decl']['background'] ) ? $r['decl']['background'] : null );
		$bg  = null !== $bgv ? fh_hex( $bgv, $vars ) : null;
		if ( isset( $r['decl']['color'] ) ) {
			$fg = fh_hex( $r['decl']['color'], $vars );
			if ( null === $fg ) {
				if ( ! in_array( strtolower( $r['decl']['color'] ), array( 'inherit', 'currentcolor', 'transparent' ), true ) ) {
					$out[] = $r['raw'] . ' { color: ' . $r['decl']['color'] . ' } — not a FisHotel Tools colour';
				}
				continue;
			}
			$grounds = null !== $bg ? array( $bgv => $bg ) : array();
			if ( null === $bg ) {
				foreach ( FH_GROUNDS as $g ) {
					$grounds[ $g ] = fh_hex( $vars[ $g ] ?? '', $vars );
				}
			}
			foreach ( $grounds as $name => $hex ) {
				if ( null === $hex ) {
					$out[] = $r['raw'] . ": the ground {$name} is not a variable of admin-style.css";
					continue;
				}
				$ratio = fh_contrast( $fg, $hex );
				if ( $ratio < 4.5 ) {
					$out[] = $r['raw'] . ' { color: ' . $r['decl']['color'] . " } on {$name} ({$hex}): " . round( $ratio, 2 ) . ' : 1';
				}
			}
		} elseif ( null !== $bg && ! $all && ! preg_match( '/::(before|after)$/', implode( ',', $r['sel'] ) ) ) {
			// (A dot or tick drawn by ::before / ::after carries no text.)
			// A background with no colour of its own: the inherited text (primary) must read on it.
			$ratio = fh_contrast( fh_hex( $vars['--fh-text-primary'], $vars ), $bg );
			if ( $ratio < 4.5 ) {
				$out[] = $r['raw'] . " { background: {$bgv} }: the page's text reads " . round( $ratio, 2 ) . ' : 1 on it';
			}
		}
	}
	return $out;
}

/**
 * The declarations of every shared .fishotel-misc-native rule with a
 * selector matching $re, merged in source order. Null when there is none.
 *
 * @param array  $rules Rules.
 * @param string $re    Regex on the selector.
 * @return array|null
 */
function fh_rule_for( array $rules, $re ) {
	$out = null;
	foreach ( $rules as $r ) {
		foreach ( $r['sel'] as $s ) {
			if ( false !== strpos( $s, '.fishotel-misc-native' ) && preg_match( $re, $s ) ) {
				$out = array_merge( (array) $out, $r['decl'] );
				break;
			}
		}
	}
	return $out;
}

/**
 * Problems with the fields (E): every <input> a person types into on a
 * screen is reached, by its type (or by having none), by shared rules
 * that set its colour, background and edge; one with no type also gets
 * the padding and rounded corners WordPress gives only typed fields.
 *
 * @param array $shared  Rules.
 * @param array $screens Screens.
 * @return string[]
 */
function fh_field_reach_problems( array $shared, array $screens ) {
	$skip = array( 'hidden', 'submit', 'button', 'reset', 'image', 'file', 'checkbox', 'radio', 'range', 'color' );
	$seen = array();
	foreach ( $screens as $s ) {
		$n = fh_dom( $s['html'] )->query( '//input' );
		foreach ( $n ? $n : array() as $el ) {
			$t = strtolower( (string) $el->getAttribute( 'type' ) );
			if ( in_array( $t, $skip, true ) || isset( $seen[ $t ] ) ) {
				continue;
			}
			$seen[ $t ] = $s['test'] . ' ' . http_build_query( $s['get'] ) . ' <input name="' . $el->getAttribute( 'name' ) . '">';
		}
	}
	$out = array();
	foreach ( $seen as $t => $where ) {
		$re   = '' === $t ? '/input:not\(\[type\]\)$/' : '/input\[type="' . preg_quote( $t, '/' ) . '"\]$/';
		$need = array( 'color', 'background', 'border-color' );
		if ( '' === $t ) {
			$need = array_merge( $need, array( 'padding', 'border-radius' ) );
		}
		$d = (array) fh_rule_for( $shared, $re );
		foreach ( $need as $prop ) {
			if ( ! isset( $d[ $prop ] ) && ! ( 'background' === $prop && isset( $d['background-color'] ) ) ) {
				$out[] = ( '' === $t ? 'a field with no type' : "a {$t} field" ) . " ({$where}): no shared rule sets its {$prop}";
			}
		}
	}
	return $out;
}

/**
 * Problems with a focused link's ring (E): a shared a:focus rule draws a
 * ring (box-shadow or outline) in a colour at 3 : 1 on the page and a card.
 *
 * @param array $shared Rules.
 * @param array $vars   Variables.
 * @return string[]
 */
function fh_focus_ring_problems( array $shared, array $vars ) {
	$d = fh_rule_for( $shared, '/(^|\s)a:focus$/' );
	if ( null === $d ) {
		return array( 'no shared a:focus rule' );
	}
	$ring = null;
	foreach ( array( 'box-shadow', 'outline' ) as $p ) {
		if ( isset( $d[ $p ] ) && preg_match( '/var\(--fh-[a-z-]+\)|#[0-9a-f]{3,6}\b/i', $d[ $p ], $m ) && 'transparent' !== $m[0] ) {
			$ring = fh_hex( $m[0], $vars );
			if ( null !== $ring ) {
				break;
			}
		}
	}
	if ( null === $ring ) {
		return array( 'the shared a:focus rule draws no ring in a Tools colour' );
	}
	$out = array();
	foreach ( array( '--fh-bg-primary', '--fh-bg-secondary' ) as $g ) {
		$r = fh_contrast( $ring, (string) fh_hex( $vars[ $g ], $vars ) );
		if ( $r < 3 ) {
			$out[] = "the link focus ring {$ring} on {$g}: " . round( $r, 2 ) . ' : 1';
		}
	}
	return $out;
}

/**
 * Problems with the page frame (A).
 *
 * @param array $screens Screens.
 * @return string[]
 */
function fh_frame_problems( array $screens ) {
	$out = array();
	foreach ( $screens as $s ) {
		$where = $s['test'] . ' ' . http_build_query( $s['get'] );
		$x     = fh_dom( $s['html'] );
		$root  = $x->query( '/html/body/*[1]' )->item( 0 );
		if ( ! $root ) {
			$out[] = "{$where}: nothing drawn";
			continue;
		}
		$cls = ' ' . preg_replace( '/\s+/', ' ', (string) $root->getAttribute( 'class' ) ) . ' ';
		foreach ( array( 'wrap', 'fishotel-misc-wrap', 'fishotel-misc-native', 'fishotel-events' ) as $need ) {
			if ( false === strpos( $cls, " {$need} " ) ) {
				$out[] = "{$where}: the page is not a Tools page (class {$need} missing on <{$root->nodeName} class=\"" . trim( $cls ) . '">)';
			}
		}
		$head = $x->query( '/html/body/*[1]/*[1]' )->item( 0 );
		if ( ! $head || false === strpos( ' ' . $head->getAttribute( 'class' ) . ' ', ' fishotel-misc-header ' ) ) {
			$out[] = "{$where}: the first thing is not the Tools header card";
			continue;
		}
		$h1    = $x->query( './/h1', $head );
		$badge = $x->query( './/span[contains(concat(" ", normalize-space(@class), " "), " version-badge ")]', $head );
		if ( ! $h1->length || 'Events' !== trim( $h1->item( 0 )->textContent ) ) {
			$out[] = "{$where}: the header card has no title \"Events\"";
		}
		if ( ! $badge->length || 'v' . FISHOTEL_MISC_VERSION !== trim( $badge->item( 0 )->textContent ) ) {
			$out[] = "{$where}: the header card has no version badge";
		}
		$end = $x->query( '/html/body/*[1]/*[2]' )->item( 0 );
		if ( ! $end || 'hr' !== $end->nodeName || false === strpos( ' ' . $end->getAttribute( 'class' ) . ' ', ' wp-header-end ' ) ) {
			$out[] = "{$where}: no <hr class=\"wp-header-end\"> after the header (WordPress would move notices into the header card)";
		}
		if ( 1 !== $x->query( '//h1' )->length ) {
			$out[] = "{$where}: more than one <h1>";
		}
	}
	return $out;
}

/* ------------------------------------------------------------------ */
/*  The screens                                                        */
/* ------------------------------------------------------------------ */

// The other tests' screens: every kind, every state, refusals, messages, the Games tab.
$fh_screens = array();
$fh_tmp     = tempnam( sys_get_temp_dir(), 'fhe-look' );
foreach ( array( 'whole-event-test.php', 'event-admin-test.php', 'core-fixes-test.php', 'walk-fixes-test.php' ) as $fh_t ) {
	file_put_contents( $fh_tmp, '' );
	$fh_cmd = 'FHE_SCREENS_OUT=' . escapeshellarg( $fh_tmp ) . ' ' . escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/' . $fh_t ) . ' 2>&1';
	exec( $fh_cmd, $fh_o, $fh_rc );
	$fh_n = 0;
	foreach ( file( $fh_tmp, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $fh_line ) {
		$fh_s = json_decode( $fh_line, true );
		if ( is_array( $fh_s ) && '' !== trim( (string) $fh_s['html'] ) ) {
			$fh_screens[] = $fh_s;
			$fh_n++;
		}
	}
	check( "{$fh_t} ran and gave its screens ({$fh_n})", 0 === $fh_rc && $fh_n > 0, implode( "\n", array_slice( $fh_o, -5 ) ) );
}
@unlink( $fh_tmp );

// This test's own: the empty list, New event, the Games and drawings tab, a refusal on the Games tab.
global $wpdb;
$wpdb->create_scores_table();
fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', new DateTimeZone( 'America/Chicago' ) ) );
$GLOBALS['fh_caps'] = array( 'manage_options' );
foreach ( array(
	array( 'tab' => 'events' ),
	array( 'tab' => 'events', 'view' => 'new' ),
	array( 'tab' => 'games' ),
	array( 'tab' => 'games', 'fhe_msg' => 'reset_confirm' ),
	array( 'tab' => 'games', 'fhe_msg' => 'fhe_reason' ),
) as $fh_get ) {
	$_GET = $fh_get;
	ob_start();
	Admin::render_page();
	$fh_screens[] = array( 'test' => 'owner-look-test.php', 'get' => $fh_get, 'html' => (string) ob_get_clean() );
}
// The screen shown while the old stand-alone plugin is active.
ob_start();
Events::render_standdown();
$fh_screens[] = array( 'test' => 'owner-look-test.php', 'get' => array( 'standdown' => 1 ), 'html' => (string) ob_get_clean() );
check( 'the empty list says "No events yet."', false !== strpos( $fh_screens[ count( $fh_screens ) - 6 ]['html'], 'No events yet.' ) );

$fh_kinds = array();
foreach ( $fh_screens as $fh_s ) {
	if ( preg_match_all( '/data-fhe-kind="([a-z0-9-]+)"/', $fh_s['html'], $fh_m ) ) {
		foreach ( $fh_m[1] as $fh_k ) {
			$fh_kinds[ $fh_k ] = true;
		}
	}
}
$fh_phases = array();
foreach ( $fh_screens as $fh_s ) {
	if ( preg_match_all( '/fhe-state--([a-z]+)/', $fh_s['html'], $fh_m ) ) {
		foreach ( $fh_m[1] as $fh_k ) {
			$fh_phases[ $fh_k ] = true;
		}
	}
}
ksort( $fh_kinds );
ksort( $fh_phases );
check( 'the screens checked: ' . count( $fh_screens ) . ', with every way of picking a winner', array( 'byhand', 'closest', 'drawing', 'game' ) === array_values( array_intersect( array( 'byhand', 'closest', 'drawing', 'game' ), array_keys( $fh_kinds ) ) ), implode( ', ', array_keys( $fh_kinds ) ) );
check( '… and every state (upcoming, open, closed, started, decided)', array() === array_diff( array( 'upcoming', 'open', 'closed', 'started', 'decided' ), array_keys( $fh_phases ) ), implode( ', ', array_keys( $fh_phases ) ) );

if ( getenv( 'FHE_LOOK_DUMP' ) ) {
	file_put_contents( (string) getenv( 'FHE_LOOK_DUMP' ), json_encode( $fh_screens ) );
}

/* ------------------------------------------------------------------ */
/*  The checks                                                         */
/* ------------------------------------------------------------------ */

$fh_shared_css = (string) file_get_contents( $fh_root . 'admin/css/admin-style.css' );
$fh_shared     = fh_css_rules( $fh_shared_css );
$fh_vars       = fh_vars( $fh_shared );
$fh_events_css = (string) file_get_contents( $fh_root . 'includes/sections/events/css/events-admin.css' ) . "\n" . (string) file_get_contents( $fh_root . 'includes/sections/events/core/css/event-admin.css' );

echo "\nThe checks prove themselves first\n";
$fh_planted = fh_events_colour_problems( $fh_events_css . "\n.fhe-ev .card { background: #fff; }\n", $fh_vars, $fh_screens );
check( 'a planted white card (.fhe-ev .card { background: #fff }) is caught, with the screens that carry it', (bool) preg_grep( '/^\.fhe-ev \.card \{ background: #fff \} — not on the agreed list; carried by \d+ screen/', $fh_planted ), implode( "\n", $fh_planted ) );
$fh_bare = array( array( 'test' => 'planted', 'get' => array(), 'html' => '<div class="wrap fishotel-events"><h1>Events</h1><div class="card"><p class="description">x</p></div></div>' ) );
check( 'a bare WordPress page (the 0.46.32 frame) is caught', count( fh_frame_problems( $fh_bare ) ) >= 3, implode( "\n", fh_frame_problems( $fh_bare ) ) );
check( '… and a card with no shared dark rule is caught', (bool) preg_grep( '/^card /', fh_shared_coverage_problems( array(), $fh_bare ) ) );
check( 'a pale grey on a card (#a0a0a0 on white) is caught', (bool) fh_contrast_problems( fh_css_rules( '.fishotel-misc-native .x { color: #a0a0a0; background: #ffffff; }' ), $fh_vars ) );

echo "\nA. Every screen is a FisHotel Tools page\n";
$fh_p = fh_frame_problems( $fh_screens );
check( 'header card with the title and version badge, the shared page classes, the header end (' . count( $fh_screens ) . ' screens)', ! $fh_p, implode( "\n       ", array_slice( array_unique( $fh_p ), 0, 12 ) ) );

echo "\nB. The Events admin stylesheets set no colour outside the agreed list\n";
$fh_p = fh_events_colour_problems( $fh_events_css, $fh_vars, $fh_screens );
check( 'no element carries a colour or background of the Events stylesheets outside the list', ! $fh_p, implode( "\n       ", $fh_p ) );
$fh_agreed_rules = array();
foreach ( FH_AGREED as $fh_sel => $fh_d ) {
	$fh_agreed_rules[] = array( 'sel' => array( $fh_sel ), 'decl' => $fh_d, 'raw' => $fh_sel );
	foreach ( $fh_d as $fh_v ) {
		check( "agreed: {$fh_sel} uses a Tools variable ({$fh_v})", 1 === preg_match( '/^var\(--fh-[a-z-]+\)$/', $fh_v ) && null !== fh_hex( $fh_v, $fh_vars ) );
	}
}
$fh_p = fh_contrast_problems( $fh_agreed_rules, $fh_vars, true );
foreach ( FH_AGREED as $fh_sel => $fh_d ) {
	if ( isset( $fh_d['background'] ) ) {
		$fh_r = fh_contrast( fh_hex( $fh_vars['--fh-text-primary'], $fh_vars ), fh_hex( $fh_d['background'], $fh_vars ) );
		if ( $fh_r < 4.5 ) {
			$fh_p[] = "{$fh_sel}: the page's text on {$fh_d['background']} reads " . round( $fh_r, 2 ) . ' : 1';
		}
	}
}
check( 'every agreed colour reads at 4.5 : 1 or more', ! $fh_p, implode( "\n       ", $fh_p ) );
check( 'no !important colour in the Events stylesheets', ! preg_match( '/(color|background)[^;{}]*!important/i', $fh_events_css ) );

echo "\nC. Every WordPress element on the screens has a shared dark rule\n";
$fh_p = fh_shared_coverage_problems( $fh_shared, $fh_screens );
check( 'cards, notices, buttons, fields, tabs, tables, headings, help text, links, labels', ! $fh_p, implode( "\n       ", $fh_p ) );
check( 'the shared rules hang on the Tools pages and the opt-in class only', (bool) preg_match( '/body\[class\*="page_fishotel-misc"\] \.fishotel-misc-native/', $fh_shared_css ) && ! preg_match( '/^\s*\.fishotel-misc-native/m', $fh_shared_css ) );

echo "\nD. The shared rules read at 4.5 : 1\n";
$fh_p = fh_contrast_problems( $fh_shared, $fh_vars );
check( 'every text colour on its background, or on the page, card, field, row and hover colours', ! $fh_p, implode( "\n       ", $fh_p ) );
check( 'white on the primary button', isset( $fh_vars['--fh-button'] ) && fh_contrast( '#ffffff', (string) fh_hex( $fh_vars['--fh-button'], $fh_vars ) ) >= 4.5 );

echo "\nE. Every field, edge and focus ring (the check of 0.46.33)\n";
$fh_p = fh_field_reach_problems( array(), array( array( 'test' => 'planted', 'get' => array(), 'html' => '<div class="fishotel-misc-native"><input name="x" placeholder="Y"></div>' ) ) );
check( 'a planted field with no type and no shared rule is caught', (bool) $fh_p, implode( "\n", $fh_p ) );
$fh_p = fh_field_reach_problems( $fh_shared, $fh_screens );
check( 'every typed-in field on the screens (the RESET box on the Games tab, with no type, included) is reached by the shared field rules: colour, background, edge, padding, rounded corners', ! $fh_p, implode( "\n       ", $fh_p ) );
$fh_reset_seen = 0;
foreach ( $fh_screens as $fh_s ) {
	$fh_reset_seen += false !== strpos( $fh_s['html'], 'class="fhe-reset"' ) ? 1 : 0;
}
check( '… the RESET box is on the screens checked (' . $fh_reset_seen . ')', $fh_reset_seen > 0 );
$fh_edge = isset( $fh_vars['--fh-border-field'] ) ? fh_hex( $fh_vars['--fh-border-field'], $fh_vars ) : null;
$fh_p    = array();
foreach ( array( '--fh-bg-primary', '--fh-bg-secondary', '--fh-input', '--fh-row-alt' ) as $fh_g ) {
	$fh_r = null === $fh_edge ? 0 : fh_contrast( $fh_edge, (string) fh_hex( $fh_vars[ $fh_g ], $fh_vars ) );
	if ( $fh_r < 3 ) {
		$fh_p[] = "--fh-border-field ({$fh_edge}) on {$fh_g}: " . round( $fh_r, 2 ) . ' : 1';
	}
}
check( 'field and tick edges at 3 : 1 or more on the page, card, field and row colours', ! $fh_p, implode( "\n       ", $fh_p ) );
$fh_p = fh_focus_ring_problems( $fh_shared, $fh_vars );
check( 'a focused link has a ring of its own at 3 : 1 or more on the page and on a card', ! $fh_p, implode( "\n       ", $fh_p ) );
$fh_ro = fh_rule_for( $fh_shared, '/textarea\[readonly\]$/' );
check( 'a read-only box (Copy for the forum, entries) sets its own edge, so Dark admin\'s #444 edge does not win', null !== $fh_ro && isset( $fh_ro['border-color'] ) && 'var(--fh-border-field)' === $fh_ro['border-color'] );
$fh_ph = fh_rule_for( $fh_shared, '/input::placeholder$/' );
$fh_lk = fh_rule_for( $fh_shared, '/input:disabled$/' );
check( 'a placeholder looks unlike a locked value (it is in italics)', null !== $fh_ph && isset( $fh_ph['font-style'] ) && 'italic' === $fh_ph['font-style'] && ( null === $fh_lk || ! isset( $fh_lk['font-style'] ) ) );
$fh_btn = null;
preg_match_all( '/@media \(max-width: 600px\) \{(.*?)\n\}/s', $fh_shared_css, $fh_mm );
foreach ( $fh_mm[1] as $fh_block ) {
	$fh_btn = $fh_btn ? $fh_btn : fh_rule_for( fh_css_rules( $fh_block ), '/\.fishotel-misc-native \.button$/' );
}
check( 'on a phone a long button\'s wrapped words sit close together (line height set)', null !== $fh_btn && isset( $fh_btn['line-height'] ) && (float) $fh_btn['line-height'] <= 1.6 && (float) $fh_btn['line-height'] > 0 );

fh_finish();
