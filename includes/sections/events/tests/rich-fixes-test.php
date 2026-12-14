<?php
/**
 * How to enter, after the three checks of 0.46.34 (security, review and a
 * walk through the screens): each fault found, held here so it stays fixed.
 *   1. link words that name another address than the link's
 *   2. invisible characters inside an address
 *   3. stored rich text a save could not have written (too long; nothing
 *      left once cleaned)
 *   4. a refused save keeps no text too long to read
 *   5. an old contest saved without touching How to enter stays as stored;
 *      numbered lines split by blank lines are one list
 *   6. the plain box saved unchanged keeps bold and headings; a note says
 *      what changing it there takes out
 *   7. an address or [words](address) typed in the editor is a link
 *   8. a bare address keeps its whole self as its words
 *   9. exact results for svg, math, comments, an address holding &amp;
 *  10. the card's short line keeps its links and skips a first heading
 *  11. links taken out are named after the save
 *  12. refused as changed in another tab: How to enter keeps what was typed
 *  13. a pasted page and blocks inside a list item keep their words apart
 *      (the editor's side of a paste: how-editor.test.js)
 *  14. small things: colours, the counter's words, labels, help lines
 *
 * Run from the plugin root:  php includes/sections/events/tests/rich-fixes-test.php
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
// WordPress's editor, as far as this screen uses it: what it was given is kept, and it prints its textarea.
$GLOBALS['fh_editors']  = array();
$GLOBALS['fh_richedit'] = true;
function wp_editor( $content, $id, $settings = array() ) {
	$GLOBALS['fh_editors'][] = array( $id, $content, $settings );
	echo '<div id="wp-' . $id . '-wrap" class="wp-core-ui wp-editor-wrap tmce-active"><textarea class="wp-editor-area fhe-how__editor" rows="10" name="' . esc_attr( $settings['textarea_name'] ) . '" id="' . esc_attr( $id ) . '">' . esc_textarea( $content ) . '</textarea></div>';
}
function user_can_richedit() {
	return $GLOBALS['fh_richedit'];
}

use FisHotel\Misc\Sections\Events\Admin;
use FisHotel\Misc\Sections\Events\Pages;
use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Event_Admin;
use FisHotel\Misc\Sections\Events\Core\Event_Pages;
use FisHotel\Misc\Sections\Events\Core\Links;
use FisHotel\Misc\Sections\Events\Core\Rich;
use FisHotel\Misc\Sections\Events\Core\View;

fh_core_fixtures();
fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );
global $wpdb;
$wpdb->create_scores_table();
Clock::freeze( new DateTimeImmutable( '2031-01-08 10:00', new DateTimeZone( 'America/Chicago' ) ) );

function fh_rt_slash( $v ) {
	return is_array( $v ) ? array_map( 'fh_rt_slash', $v ) : addslashes( (string) $v );
}
/** Post one form as the browser does (the owner, with the nonce). */
function fh_rt_post( array $fields ) {
	$_POST    = fh_rt_slash( array_merge( array( 'action' => 'fishotel_events_contest' ), $fields ) );
	$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
	unset( $GLOBALS['fh_transients']['fhe_msg_1'] );
	$GLOBALS['fh_caps'] = array( 'manage_options' );
	$stop               = 'no stop';
	try {
		Event_Admin::handle();
	} catch ( Fh_Stop $e ) {
		$stop = $e->getMessage();
	}
	$m = $GLOBALS['fh_transients']['fhe_msg_1'] ?? null;
	return array(
		'stop' => $stop,
		'text' => is_array( $m ) ? (string) $m['text'] : '',
		'ok'   => is_array( $m ) && 'success' === $m['type'],
	);
}
/** The owner's screen. */
function fh_rt_screen( array $get ) {
	$GLOBALS['fh_caps']    = array( 'manage_options' );
	$GLOBALS['fh_editors'] = array();
	$_GET                  = array_merge( array( 'page' => 'fishotel-misc-events', 'tab' => 'events' ), $get );
	ob_start();
	Admin::render_page();
	return (string) ob_get_clean();
}
/** A public page as a visitor (or the owner) sees it. */
function fh_rt_page( $event, $contest = '', $owner = false ) {
	$GLOBALS['fh_caps'] = $owner ? array( 'manage_options' ) : array();
	$p                  = Pages::page_for( $event, $contest );
	return is_array( $p ) ? (string) $p['html'] : '';
}
/** Every tag name and attribute name in a text. */
function fh_rt_tags( $html ) {
	preg_match_all( '#<(/?)([a-zA-Z0-9]+)([^>]*)>#', $html, $mm, PREG_SET_ORDER );
	$tags  = array();
	$attrs = array();
	foreach ( $mm as $m ) {
		$tags[ strtolower( $m[2] ) ] = true;
		preg_match_all( '#\s([a-zA-Z_:\-][^\s=]*)\s*=#', $m[3], $am );
		foreach ( $am[1] as $a ) {
			$attrs[ strtolower( $a ) ] = true;
		}
	}
	return array( array_keys( $tags ), array_keys( $attrs ) );
}
/** Whether a cleaned text holds only the allowed shapes. */
function fh_rt_only_allowed( $html ) {
	list( $tags, $attrs ) = fh_rt_tags( $html );
	return ! array_diff( $tags, array( 'p', 'br', 'strong', 'em', 'u', 'ul', 'ol', 'li', 'a', 'h3' ) ) && ! array_diff( $attrs, array( 'href' ) ) && false === strpos( $html, '<!--' ) && 0 === preg_match( '#href="(?!https?://)#i', $html );
}


echo "1. Link words that name another address\n";
$other = '<p><a href="https://forum.example/ok">https://evil.example/login</a></p>';
check( 'words holding an address of another site: no link to the hidden address (the words are a link to what they say, as any address)', false === strpos( Rich::clean( $other ), 'href="https://forum.example/ok"' ) && false === strpos( Rich::page( $other ), 'href="https://forum.example/ok"' ) && '<p><a href="https://evil.example/login">https://evil.example/login</a></p>' === Rich::clean( $other ), Rich::clean( $other ) );
check( '… split by bold, and with "http://"', false === strpos( Rich::clean( '<p><a href="https://forum.example/ok">see <strong>http://evil.example</strong>/x</a></p>' ), 'forum.example/ok' ) );
check( '… and the same when cleaned again', Rich::clean( Rich::clean( $other ) ) === Rich::clean( $other ) );
check( 'words that are the address itself stay a link (an address made a link by the editor), a trailing "/" aside', '<p><a href="https://forum.example/t/1/">https://forum.example/t/1</a></p>' === Rich::clean( '<p><a href="https://forum.example/t/1/">https://forum.example/t/1</a></p>' ) );
check( 'words that are another site\'s name with a path, or start with "www.": no link either', '<p>evil.example/login</p>' === Rich::clean( '<p><a href="https://forum.example/ok">evil.example/login</a></p>' ) && '<p>www.evil.example</p>' === Rich::clean( '<p><a href="https://forum.example/ok">www.evil.example</a></p>' ) );
check( '… the same site and path in other letters: still a link', '<p><a href="https://forum.example/t/5">Forum.example/t/5/</a></p>' === Rich::clean( '<p><a href="https://forum.example/t/5">Forum.example/t/5/</a></p>' ) && '<p><a href="https://forum.example/">www.forum.example</a></p>' === Rich::clean( '<p><a href="https://forum.example/">www.forum.example</a></p>' ) );
check( '… and a file name stays a link', '<p><a href="https://forum.example/rules.pdf">rules.pdf</a></p>' === Rich::clean( '<p><a href="https://forum.example/rules.pdf">rules.pdf</a></p>' ) );
check( 'a link and an address next to it going to the same place: the same when cleaned again', Rich::clean( Rich::clean( '[w](https://a.example/)https://a.example/' ) ) === Rich::clean( '[w](https://a.example/)https://a.example/' ) && '<p>w<a href="https://a.example/">https://a.example/</a></p>' === Rich::clean( '[w](https://a.example/)https://a.example/' ) );
check( 'words without "://" stay a link, as Links allows them', '<p><a href="https://forum.example/ok">the thread</a></p>' === Rich::clean( '<p><a href="https://forum.example/ok">the thread</a></p>' ) );
check( 'Links refuses the same words (unchanged)', false === strpos( Links::html( '[https://evil.example/login](https://forum.example/ok)' ), '>https://evil.example/login</a>' ) );

echo "2. Invisible characters inside an address\n";
foreach ( array(
	'right-to-left mark' => "\u{202E}",
	'no-break space'     => "\u{00A0}",
	'byte order mark'    => "\u{FEFF}",
	'line separator'     => "\u{2028}",
	'zero-width space'   => "\u{200B}",
	'next line (C1)'     => "\u{0085}",
	'wide space'         => "\u{3000}",
	'a broken byte'      => "\xC3(",
) as $what => $ch ) {
	$url  = 'https://a.example/x' . $ch . 'y';
	$outs = array( Rich::clean( '<p><a href="' . $url . '">x</a></p>' ), Rich::page( '<p><a href="' . $url . '">x</a></p>' ) );
	if ( 1 === preg_match( '//u', $ch ) ) {
		$outs[] = Rich::clean( '<p><a href="https://a.example/x&#x' . dechex( mb_ord( $ch, 'UTF-8' ) ) . ';y">x</a></p>' );
	}
	$clean_hrefs = true;
	foreach ( $outs as $o ) {
		preg_match_all( '#href="([^"]*)"#', $o, $hm );
		foreach ( $hm[1] as $h ) {
			$h           = html_entity_decode( $h, ENT_QUOTES, 'UTF-8' );
			$clean_hrefs = $clean_hrefs && 1 === preg_match( '/^[^\p{Z}\p{Cc}\p{Cf}]*$/u', $h ) && Links::url_ok( $h );
		}
		$clean_hrefs = $clean_hrefs && 1 === preg_match( '//u', $o );
	}
	check( $what . ': url_ok() refuses it; no address the cleaner keeps holds it (typed, or written as an entity)', false === Links::url_ok( $url ) && $clean_hrefs, implode( ' | ', $outs ) );
}
check( 'a plain address still passes', true === Links::url_ok( 'https://forum.example/t/winter-fun.123/?page=2#post-9' ) );

echo "3. Stored rich text the save could not have written\n";
$c_hand = fh_add_contest( array( 'title' => 'Hand', 'short' => 'hand', 'kind' => 'byhand', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'how_to_enter' => 'Plain words.', 'settings' => array() ) );
$eid    = Contest_Store::contest( $c_hand )['event'];
$set_rich = function ( $cid, $rich, $plain = null ) {
	Contest_Store::change_defs(
		function ( array $defs ) use ( $cid, $rich, $plain ) {
			$defs['contests'][ $cid ]['how_to_enter_rich'] = $rich;
			if ( null !== $plain ) {
				$defs['contests'][ $cid ]['how_to_enter'] = $plain;
			}
			return $defs;
		}
	);
};
$set_rich( $c_hand, str_repeat( '<li>a', 70000 ) );
check( 'longer than a save can store: treated as absent', '' === Rich::of( Contest_Store::contest( $c_hand ) ) );
$t0 = microtime( true );
$p  = fh_rt_page( 'winter-fun', 'hand' );
$ev = fh_rt_page( 'winter-fun' );
$t  = microtime( true ) - $t0;
check( '… the pages print the plain text, quickly (' . round( $t, 3 ) . ' s)', false !== strpos( $p, '<li>Plain words.</li>' ) && false === strpos( $p, 'fhe-rich' ) && false === strpos( $ev, '<div class="fhe-rich">' ) && $t < 0.5 );
$set_rich( $c_hand, '<script>alert(1)</script><p onclick="x"> </p>' );
$p  = fh_rt_page( 'winter-fun', 'hand' );
$ev = fh_rt_page( 'winter-fun' );
check( 'stored rich text that cleans to nothing: the contest page shows the plain text, no empty box', false !== strpos( $p, 'Plain words.' ) && false === strpos( $p, 'fhe-rich' ), substr( $p, (int) strpos( $p, 'fhe-ev-facts' ), 200 ) );
preg_match( '#<section class="fhe-ev-panel fhe-ev-onnow".*?</section>#s', $ev, $om );
check( '… and so does the "On now" box and the card', isset( $om[0] ) && false !== strpos( $om[0], '<p>Plain words.</p>' ) && false === strpos( $om[0], 'fhe-rich' ) && false !== strpos( $ev, '<p class="fhe-ev-cardc__how">Plain words.</p>' ), $om[0] ?? '' );

echo "4. A refused save keeps no text too long to read\n";
$big = str_repeat( '<p>a</p>', (int) ( Rich::POSTED_MAX / 8 ) + 10 );
$r   = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'how_to_enter_rich' => $big, 'prize' => 'P' ) );
$tr  = $GLOBALS['fh_transients']['fhe_msg_1'] ?? array();
check( 'refused; the kept form has the prize but not the long text', ! $r['ok'] && 'P' === ( $tr['form']['fields']['prize'] ?? '' ) && ! isset( $tr['form']['fields']['how_to_enter_rich'] ), $r['text'] );
$r  = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'how_to_enter_rich' => '<p>kept</p>', 'forum_link' => 'bad' ) );
$tr = $GLOBALS['fh_transients']['fhe_msg_1'] ?? array();
check( '… a text of normal size is still kept', ! $r['ok'] && '<p>kept</p>' === ( $tr['form']['fields']['how_to_enter_rich'] ?? '' ) );

echo "5. An old contest saved without touching How to enter\n";
$old_text = "Step one...\n\n1. first\n\n2. second\n* starred\n\nTabs\tand  double  blanks\n\n\n\n1) last";
$c_num    = fh_add_contest( array( 'title' => 'Numbers', 'short' => 'numbers', 'kind' => 'byhand', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'how_to_enter' => $old_text, 'settings' => array() ) );
fh_rt_screen( array( 'event' => $eid, 'contest' => $c_num ) );
$opened = $GLOBALS['fh_editors'][0][1];
check( 'numbered lines split by a blank line open as one numbered list', 1 === substr_count( $opened, '<ol>' ) - substr_count( $opened, '<ol><li>last' ) && false !== strpos( $opened, '<ol><li>first</li><li>second</li></ol>' ), $opened );
// The editor posts back what it opened with (as TinyMCE writes it: new lines between tags, &nbsp;).
$posted = str_replace( array( '<li>', '</ol>', '</ul>' ), array( "\n<li>", "\n</ol>", "\n</ul>" ), $opened );
$r      = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_num, 'how_to_enter_rich' => $posted, 'prize' => 'Only the prize changed' ) );
$c      = Contest_Store::contest( $c_num );
check( 'only the prize changed: How to enter stays exactly as stored, no rich text added', $r['ok'] && $old_text === $c['how_to_enter'] && ! isset( $c['how_to_enter_rich'] ) && 'Only the prize changed' === $c['prize'], json_encode( $c ) );
$fp = fh_rt_page( 'winter-fun', 'numbers', true );
check( '… the forum copy keeps "2. second"', false !== strpos( $fp, '2. second' ) );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_num, 'how_to_enter_rich' => str_replace( 'first', 'first one', $posted ) ) );
$c = Contest_Store::contest( $c_num );
check( 'a real change is saved, and the numbered list counts on (1., 2.)', $r['ok'] && false !== strpos( $c['how_to_enter'], "1. first one\n2. second" ) && isset( $c['how_to_enter_rich'] ), json_encode( $c['how_to_enter'] ) );
check( 'from_plain: "1. a", blank, "2. b" is one numbered list', '<ol><li>a</li><li>b</li></ol>' === Rich::from_plain( "1. a\n\n2. b" ) && '<ul><li>a</li><li>b</li></ul>' === Rich::from_plain( "- a\n\n- b" ) );
check( '… a paragraph between items still ends the list', '<ol><li>a</li></ol>' . "\n" . '<p>words</p>' . "\n" . '<ol><li>b</li></ol>' === Rich::from_plain( "1. a\n\nwords\n\n2. b" ) );
check( '… and an indented line after a blank line is a paragraph, as before', "<ul><li>a</li></ul>\n<p>more</p>" === Rich::from_plain( "- a\n\n  more" ) );

echo "6. The plain box (no JavaScript, or the visual editor off) saved unchanged keeps bold and headings\n";
$rich_fmt = '<h3>How it works</h3>' . "\n" . '<p><strong>Bold rule</strong> and <em>italic</em> and <u>under</u></p>' . "\n" . '<ul><li>one</li></ul>';
$set_rich( $c_hand, $rich_fmt, Rich::to_plain( $rich_fmt ) );
$GLOBALS['fh_richedit'] = false;
$s = fh_rt_screen( array( 'event' => $eid, 'contest' => $c_hand ) );
check( 'the plain box says that changing its words takes out bold, italic, underline and small headings', false !== strpos( $s, 'class="description fhe-how__plainnote"' ) && false !== strpos( $s, 'Saving with the box unchanged keeps them' ) );
check( '… and its help line explains lists and links in plain words (not the buttons)', false !== strpos( $s, 'fhe-how__help-plain' ) && false === strpos( $s, 'fhe-how__help-rich' ) && 0 === preg_match( '/\b(code|markdown|html|url|syntax)\b/i', strip_tags( substr( $s, (int) strpos( $s, 'fhe-how__help-plain' ), 600 ) ) ) );
$GLOBALS['fh_richedit'] = true;
preg_match( '#data-fhe-how-plain>([^<]*)</textarea>#', $s, $pm );
$as_shown = str_replace( "\n", "\r\n", html_entity_decode( $pm[1] ?? '', ENT_QUOTES, 'UTF-8' ) );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'how_to_enter' => $as_shown, 'prize' => 'Prize changed' ) );
$c = Contest_Store::contest( $c_hand );
check( 'the plain box posted as shown (with \r\n): the rich text keeps its bold, italic, underline and heading', $r['ok'] && $rich_fmt === $c['how_to_enter_rich'] && 'Prize changed' === $c['prize'], json_encode( $c['how_to_enter_rich'] ) );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'how_to_enter' => $as_shown . "\r\n\r\nOne more line." ) );
check( '… changed words are saved from the plain box (as the note says)', $r['ok'] && false !== strpos( Contest_Store::contest( $c_hand )['how_to_enter_rich'], '<p>One more line.</p>' ) );
$s = fh_rt_screen( array( 'event' => $eid, 'contest' => $c_hand ) );
check( 'no note when there is nothing the plain box would lose', false === strpos( $s, 'fhe-how__plainnote' ) );

echo "7. An address or [words](address) typed in the editor is a link\n";
$typed = '<p>Post one photo at https://forum.example/t/99 today. Or reply in [the thread](https://forum.example/t/5) or [the other one] (https://forum.example/t/6).</p>';
$want  = '<p>Post one photo at <a href="https://forum.example/t/99">https://forum.example/t/99</a> today. Or reply in <a href="https://forum.example/t/5">the thread</a> or <a href="https://forum.example/t/6">the other one</a>.</p>';
check( 'made links on save, the address keeping its whole self as its words', $want === Rich::clean( $typed ), Rich::clean( $typed ) );
check( '… the same when cleaned again, and through plain and back', Rich::clean( $want ) === $want && Rich::from_plain( Rich::to_plain( $want ) ) === $want );
check( '… the plain version', 'Post one photo at https://forum.example/t/99 today. Or reply in [the thread](https://forum.example/t/5) or [the other one](https://forum.example/t/6).' === Rich::to_plain( $typed ) );
check( '… inside bold too (the link keeps the bold)', '<p><a href="https://forum.example/t/1"><strong>https://forum.example/t/1</strong></a></p>' === Rich::clean( '<p><strong>https://forum.example/t/1</strong></p>' ) );
check( 'what Links refuses stays words: javascript:, words holding "://", a name before @', false === strpos( Rich::clean( '<p>[x](javascript:alert(1)) and https://me@evil.example/</p>' ), '<a' ) && false === strpos( Rich::clean( '<p>[https://evil.example/](https://forum.example/)</p>' ), '>https://evil.example/</a>' ) );
$fz = array( '[a](https://x.example/b) [', '](https://x.example/)', 'https://x.example/a.b,c)', '[[x](https://x.example/)](https://y.example/)', '[a] (https://x.example/)[b](https://y.example/)' );
$same = true;
foreach ( $fz as $f ) {
	$once = Rich::clean( '<p>' . $f . '</p><ul><li><em>' . $f . '</em></li></ul>' );
	$same = $same && Rich::clean( $once ) === $once && fh_rt_only_allowed( $once );
}
check( 'odd bracket mixes: allowed shapes only, same when cleaned again', $same );

echo "8. A bare address in an old contest keeps its words\n";
$addr = "Post one photo in https://forum.example/community/threads/an-invented-long-thread-title.12345/ before Friday.";
check( 'opened in the editor: the whole address is the link words', '<p>Post one photo in <a href="https://forum.example/community/threads/an-invented-long-thread-title.12345/">https://forum.example/community/threads/an-invented-long-thread-title.12345/</a> before Friday.</p>' === Rich::from_plain( $addr ) );
check( '… saved: the plain text is what the owner wrote', $addr === Rich::to_plain( Rich::from_plain( $addr ) ) );
check( 'words that are the address shown short: the address alone in the plain text', 'Go https://forum.example/community/threads/winter-fun.123/' === Rich::to_plain( '<p>Go <a href="https://forum.example/community/threads/winter-fun.123/">' . Links::shown( 'https://forum.example/community/threads/winter-fun.123/' ) . '</a></p>' ) );

echo "9. Exact results the cleaner must give\n";
check( 'svg: dropped with everything inside', '<p>after</p>' === Rich::clean( '<svg><a xlink:href="javascript:alert(1)"><text>x</text></a><script>alert(1)</script></svg>after' ), Rich::clean( '<svg><a xlink:href="javascript:alert(1)"><text>x</text></a><script>alert(1)</script></svg>after' ) );
check( 'math: dropped with everything inside', '<p>after</p>' === Rich::clean( '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mtext></math>after' ) && '<p>after</p>' === Rich::clean( '<math><mi>x</mi><mo>+</mo></math>after' ) );
check( 'a comment (and an unclosed one): dropped', '<p>after</p>' === Rich::clean( '<!-- <script>alert(1)</script> -->after<!-- unclosed' ) );
check( 'a bogus comment and <?…?>: dropped', '<p>aftermore</p>' === Rich::clean( '<!x>after<?php echo 1; ?>more' ) );
$amp = '<p><a href="https://forum.example/t?a=1&amp;b=2">x</a></p>';
check( 'a link whose address holds &amp;: stored once encoded, the plain text has a plain &', $amp === Rich::clean( $amp ) && '[x](https://forum.example/t?a=1&b=2)' === Rich::to_plain( $amp ) );
check( '… printed with the address as it is', '<p><a href="' . esc_url( 'https://forum.example/t?a=1&b=2' ) . '" rel="nofollow noopener">x</a></p>' === Rich::page( $amp ), Rich::page( $amp ) );

echo "10. The card's short line\n";
check( 'a small heading first: the paragraph after it', 'Post one' === Rich::short_line( '<h3>How it works</h3><p>Post one</p>' ) && 'Only' === Rich::short_line( '<h3>Only</h3>' ) );
check( 'its links kept on the card', 'Reply in <a href="https://forum.example/t/5" rel="nofollow noopener">the thread</a> !' === Rich::short_html( '<p>Reply in <a href="https://forum.example/t/5">the <strong>thread</strong></a> !</p><p>Second</p>' ), Rich::short_html( '<p>Reply in <a href="https://forum.example/t/5">the <strong>thread</strong></a> !</p>' ) );
$near = 'Join in on the fun over on [Forum Name!](https://forum.example/community/threads/some-thread.123/) !';
$set_rich( $c_hand, Rich::from_plain( $near ), $near );
$ev = fh_rt_page( 'winter-fun' );
check( 'a contest saved in the editor keeps the link on its card', false !== strpos( $ev, '<p class="fhe-ev-cardc__how">Join in on the fun over on <a href="https://forum.example/community/threads/some-thread.123/" rel="nofollow noopener">Forum Name!</a> !</p>' ) );
$cut = Rich::short_html( '<p>' . str_repeat( 'word ', 30 ) . '<a href="https://forum.example/t/1">' . str_repeat( 'linked ', 30 ) . '</a></p>' );
check( 'cut inside a link: the link closes before "…", at most 200 letters', 1 === preg_match( '#^(word ){30}<a href="https://forum.example/t/1" rel="nofollow noopener">(linked ?)+</a>…$#', $cut ) && mb_strlen( strip_tags( $cut ) ) <= 200, $cut );

echo "11. Links taken out are named after the save\n";
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'how_to_enter_rich' => '<p>Write to <a href="mailto:owner@example.com">the owner</a> or <a href="htp://x">here</a> or <a href="https://forum.example/a b c">there</a>.</p>' ) );
check( 'saved, and the notice says how many links were taken out and why', $r['ok'] && false !== strpos( $r['text'], 'The contest is saved.' ) && false !== strpos( $r['text'], '3 links in How to enter were taken out, and their words kept' ), $r['text'] );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'how_to_enter_rich' => '<p><a href="https://forum.example/ok">https://evil.example/</a> and <a href="javascript:x"></a></p>' ) );
check( 'one link: one sentence (an empty one is not counted)', $r['ok'] && false !== strpos( $r['text'], 'One link in How to enter was taken out' ), $r['text'] );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'how_to_enter_rich' => '<p><a href="https://forum.example/ok">fine</a></p>' ) );
check( 'none taken out: the usual words only', $r['ok'] && 'The contest is saved.' === $r['text'], $r['text'] );
$r = fh_rt_post( array( 'todo' => 'contest_new', 'event' => $eid, 'title' => 'Tank tour two', 'kind' => 'byhand', 'from' => '2031-01-10', 'to' => '2031-01-11', 'how_to_enter_rich' => '<p>Film your <strong>tank</strong>.</p>' ) );
check( 'Add a contest: the message no longer asks to fill in How to enter', $r['ok'] && false === stripos( $r['text'], 'how to enter' ) && false !== strpos( $r['text'], 'The contest is added.' ), $r['text'] );

echo "12. Refused as changed in another tab: How to enter keeps what was typed\n";
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_hand, 'seen' => 'not-what-is-stored', 'prize' => 'Tab A prize', 'how_to_enter_rich' => '<p>Typed in tab A, <strong>long</strong> instructions.</p>' ) );
check( 'refused, nothing saved, and the refusal says How to enter still holds what was typed', ! $r['ok'] && false !== strpos( $r['text'], 'nothing was saved' ) && false !== strpos( $r['text'], 'How to enter is the exception: it still shows what you typed' ) && 'Tab A prize' !== Contest_Store::contest( $c_hand )['prize'], $r['text'] );
$s = fh_rt_screen( array( 'event' => $eid, 'contest' => $c_hand, 'fhe_msg' => 'x' ) );
check( '… the editor gives the typed text back, formatting included; the other boxes show what is stored', '<p>Typed in tab A, <strong>long</strong> instructions.</p>' === $GLOBALS['fh_editors'][0][1] && false === strpos( $s, 'Tab A prize' ), $GLOBALS['fh_editors'][0][1] );

echo "13. A pasted page and blocks inside a list item\n";
check( 'a paragraph or small heading inside a list item ends a line', '<ul><li>x<br>y</li></ul>' === Rich::clean( '<ul><li><h3>x</h3>y</li></ul>' ) && '<ul><li>a<br>b</li></ul>' === Rich::clean( '<ul><li><p>a</p>b</li></ul>' ) && '<ul><li>a</li></ul>' === Rich::clean( '<ul><li><p>a</p></li></ul>' ) );
check( 'a pasted page: big headings, table cells and quotes end their words (server)', "<h3>Big Contest Rules</h3>\n<h3>Who can play</h3>\n<p>Prize</p>\n<p>Value</p>" === Rich::clean( '<h1>Big Contest Rules</h1><h2>Who can play</h2><table><tr><td>Prize</td><td>Value</td></tr></table>' ) );
fh_rt_screen( array( 'event' => $eid, 'contest' => $c_hand ) );
check( '… the editor still lets in only what the server keeps (the page renames a pasted page\'s blocks first: how-editor.test.js)', 'p,br,strong/b,em/i,u,ul,ol,li,a[href],h3' === $GLOBALS['fh_editors'][0][2]['tinymce']['valid_elements'] );

echo "14. Small things\n";
$css = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/core/css/event.css' );
check( 'a bold link keeps the link colour', false !== strpos( $css, '.fhe-rich a strong, .fhe-rich a em, .fhe-rich a u { color: inherit; }' ) );
check( 'the owner\'s list and the kind\'s facts are set apart', false !== strpos( $css, '.fhe-ev-howto + .fhe-ev-facts {' ) );
$s = fh_rt_screen( array( 'event' => $eid, 'contest' => $c_hand ) );
check( 'the counter\'s sentences come from the server (translatable)', 1 === preg_match( '#data-fhe-fits="%1\$s of %2\$s letters\." data-fhe-over="%1\$s of %2\$s letters: %3\$s too many\.#', $s ) );
check( 'the label can be moved to the editor by the page (data-fhe-how-label)', false !== strpos( $s, 'for="fhe-how-plain-fhe_how_' . $c_hand . '" data-fhe-how-label>How to enter</label>' ) );
check( 'with the editor: both help lines printed, the page shows one', false !== strpos( $s, 'fhe-how__help-rich' ) && false !== strpos( $s, 'fhe-how__help-plain' ) );
$acss = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/core/css/event-admin.css' );
check( '… the plain help and the plain-box note only where the plain box is', false !== strpos( $acss, '.fhe-how.is-rich .fhe-how__plainnote, .fhe-how.is-rich .fhe-how__help-plain, .fhe-how:not(.is-rich) .fhe-how__help-rich { display: none; }' ) );

fh_finish();
