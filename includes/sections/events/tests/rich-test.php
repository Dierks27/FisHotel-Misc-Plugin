<?php
/**
 * How to enter written in an editor (0.46.34; the owner: "make an editor in
 * that big box so I don't have to code", "bolding words, and all those
 * goodies"):
 *   1. Rich::clean() against hostile text (every case the brief names), and
 *      the same result when cleaned again
 *   2. rich -> plain (paragraphs, nested lists, links, entities, emoji,
 *      accented letters)
 *   3. plain -> rich (a contest saved before 0.46.34; the box without
 *      JavaScript)
 *   4. Links' forgiving form: [words] (address), timed on 100 kB
 *   5. the owner's screens: the editor (short toolbar, nothing more) and a
 *      plain box of the same field for no JavaScript; an old contest opens
 *      with its text made rich and nothing stored changes; the letter limit
 *      (refused with the count, nothing cut, the text kept); a refused save
 *      gives back what was typed, formatting included; Add a contest
 *   6. hostile bodies posted straight to the form: what is stored and what
 *      the pages print
 *   7. the pages: rich over plain (contest page, the "on now" box, the card's
 *      short line); a contest not saved again prints as before; a closed
 *      contest as before; the view, REST and forum texts from the plain text
 *
 * Run from the plugin root:  php includes/sections/events/tests/rich-test.php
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

echo "1. The cleaner against hostile text\n";
$hostile = array(
	'a script'                         => '<p>hi</p><script>alert(1)</script><p>there</p>',
	'a script in capitals'             => '<SCRIPT SRC=//evil.example/x.js></SCRIPT>words',
	'a split script'                   => '<scr<script>ipt>alert(1)</scr</script>ipt>',
	'broken nesting'                   => '<b><i>one</b>two</i><ul><li>a<li>b</ul></li></p></ul><p><a href="https://forum.example/"><a href="https://forum.example/2">x</a>',
	'an unclosed script'               => 'before<script>alert(1)',
	'on* attribute'                    => '<p onclick="alert(1)" onmouseover=alert(1)>text</p><img src=x onerror=alert(1)>',
	'style, class, id, data-*'         => '<p style="color:red" class="x" id="y" data-x="1"><span style="color:#f00;font-size:40px">red</span></p>',
	'entities in href'                 => '<a href="jav&#x61;script:alert(1)">a</a><a href="&#106;avascript:alert(1)">b</a><a href="javascript&colon;alert(1)">c</a>',
	'tabs and new lines in href'       => "<a href=\"java\tscript:alert(1)\">a</a><a href=\"java\nscript:alert(1)\">b</a><a href=\"https://forum.example/a\tb\">c</a>",
	'other schemes'                    => '<a href="data:text/html,x">a</a><a href="vbscript:x">b</a><a href="//evil.example/">c</a><a href="/local">d</a><a href="mailto:a@b.example">e</a>',
	'a name before @'                  => '<a href="https://forum.example@evil.example/">a</a>',
	'target and rel'                   => '<a href="https://forum.example/t" target="_blank" rel="opener">a</a>',
	'svg'                              => '<svg><a xlink:href="javascript:alert(1)"><text>x</text></a><script>alert(1)</script></svg>after',
	'math'                             => '<math><mtext><table><mglyph><style><img src=x onerror=alert(1)></style></mtext></math>after',
	'style element'                    => '<style>body{display:none}</style>after',
	'iframe'                           => '<iframe src="https://evil.example/"></iframe>after',
	'object and embed'                 => '<object data="x"><embed src="y"></object>after',
	'a comment'                        => '<!-- <script>alert(1)</script> -->after<!-- unclosed',
	'a bogus comment'                  => '<!x>after<?php echo 1; ?>more',
	'a textarea'                       => '<textarea><script>alert(1)</script></textarea>after',
	'null bytes'                       => "<scr\0ipt>alert(1)</script>a\0b<p\0 onclick=x>c</p>",
	'invalid UTF-8'                    => "<p>caf\xC3 \xFF\xFE ok \xE2\x82</p>",
	'a quote breaking out of href'     => '<a href=\'https://forum.example/"onmouseover="alert(1)\'>a</a><a href=https://forum.example/x"onclick=alert(1)>b</a>',
	'a greater-than inside a value'    => '<a href="https://forum.example/" title="a>b">c</a>',
	'encoded tags in words'            => '&lt;script&gt;alert(1)&lt;/script&gt; &amp;lt;b&amp;gt;',
	'right-to-left override'           => "<p>abc\u{202E}def</p>",
	'a base and a form'                => '<base href="https://evil.example/"><form action="https://evil.example/"><input name=x><button>go</button></form>',
	'meta and link'                    => '<meta http-equiv="refresh" content="0;url=https://evil.example/"><link rel=stylesheet href=//evil.example/x.css>after',
	'a template'                       => '<template><img src=x onerror=alert(1)></template>after',
	'noscript'                         => '<noscript><p title="</noscript><img src=x onerror=alert(1)>"></noscript>after',
);
foreach ( $hostile as $what => $in ) {
	$out = Rich::clean( $in );
	check( $what . ': only the allowed shapes', fh_rt_only_allowed( $out ) && 1 === preg_match( '//u', $out ), $out );
	check( $what . ': cleaning again changes nothing', Rich::clean( $out ) === $out, $out . ' / ' . Rich::clean( $out ) );
	$page = Rich::page( $in );
	check( $what . ': the page form too (no script, no on*, no style)', 0 === preg_match( '#<script|\son[a-z]+\s*=|style=|javascript:|<img|<svg|<iframe|target=#i', $page ), $page );
}
check( 'the split script is written as words', '<p>&lt;script&gt;</p>' === Rich::clean( $hostile['a split script'] ), Rich::clean( $hostile['a split script'] ) );
check( 'a script\'s words are gone with it', false === strpos( Rich::clean( $hostile['a script'] ), 'alert' ) && '<p>hi</p>' . "\n" . '<p>there</p>' === Rich::clean( $hostile['a script'] ), Rich::clean( $hostile['a script'] ) );
check( 'an unclosed script takes everything after it', '<p>before</p>' === Rich::clean( $hostile['an unclosed script'] ) );
check( 'an href with an entity, a tab or another scheme: the link dropped, the words kept', '<p>abc</p>' === Rich::clean( $hostile['entities in href'] ) && '<p>abc</p>' === Rich::clean( $hostile['tabs and new lines in href'] ) && '<p>abcde</p>' === Rich::clean( $hostile['other schemes'] ), Rich::clean( $hostile['entities in href'] ) . Rich::clean( $hostile['tabs and new lines in href'] ) . Rich::clean( $hostile['other schemes'] ) );
check( 'a name before @: no link', '<p>a</p>' === Rich::clean( $hostile['a name before @'] ) );
check( 'target and rel the owner typed are dropped; the page adds its own rel', '<p><a href="https://forum.example/t">a</a></p>' === Rich::clean( $hostile['target and rel'] ) && '<p><a href="https://forum.example/t" rel="nofollow noopener">a</a></p>' === Rich::page( $hostile['target and rel'] ), Rich::page( $hostile['target and rel'] ) );
check( 'a link to the shop itself: no nofollow on the page', '<p><a href="https://shop.test/rules/">rules</a></p>' === Rich::page( '<a href="https://shop.test/rules/">rules</a>' ) );
check( 'a quote cannot leave the href: that tag is words, and only the whole address in it is a link (to itself)', '<p>a&lt;a href=<a href="https://forum.example/x">https://forum.example/x</a>&quot;onclick=alert(1)&gt;b</p>' === Rich::clean( $hostile['a quote breaking out of href'] ) && 1 === substr_count( Rich::clean( $hostile['a quote breaking out of href'] ), '<a ' ), Rich::clean( $hostile['a quote breaking out of href'] ) );
check( 'a ">" inside a value: the tag is read whole', '<p><a href="https://forum.example/">c</a></p>' === Rich::clean( $hostile['a greater-than inside a value'] ) );
check( 'encoded tags stay words (escaped once)', '<p>&lt;script&gt;alert(1)&lt;/script&gt; &amp;lt;b&amp;gt;</p>' === Rich::clean( $hostile['encoded tags in words'] ), Rich::clean( $hostile['encoded tags in words'] ) );
check( 'null bytes are left out (the joined script is dropped whole)', '<p>ab</p>' . "\n" . '<p>c</p>' === Rich::clean( $hostile['null bytes'] ), Rich::clean( $hostile['null bytes'] ) );
check( 'invalid UTF-8: the broken bytes are left out', '<p>caf ok</p>' === Rich::clean( $hostile['invalid UTF-8'] ), bin2hex( Rich::clean( $hostile['invalid UTF-8'] ) ) );
check( 'a right-to-left override is left out', '<p>abcdef</p>' === Rich::clean( $hostile['right-to-left override'] ) );
check( 'a red span keeps its words, not its colour', '<p>red</p>' === Rich::clean( $hostile['style, class, id, data-*'] ) );
check( 'broken nesting comes out well formed', Rich::clean( $hostile['broken nesting'] ) === Rich::clean( Rich::clean( $hostile['broken nesting'] ) ) && substr_count( Rich::clean( $hostile['broken nesting'] ), '<ul>' ) === substr_count( Rich::clean( $hostile['broken nesting'] ), '</ul>' ), Rich::clean( $hostile['broken nesting'] ) );
check( 'the editor\'s shapes are kept', '<h3>Rules</h3>' . "\n" . '<p><strong>Bold</strong>, <em>italic</em>, <u>under</u> and <a href="https://forum.example/t/1">a link</a>.<br>Next line.</p>' . "\n" . '<ul><li>one</li><li>two<ul><li>two a</li></ul></li></ul>' . "\n" . '<ol><li>first</li></ol>' === Rich::clean( '<h3>Rules</h3><p><strong>Bold</strong>, <em>italic</em>, <u>under</u> and <a href="https://forum.example/t/1">a link</a>.<br>Next line.</p><ul><li>one</li><li>two<ul><li>two a</li></ul></li></ul><ol><li>first</li></ol>' ) );
check( 'b and i become strong and em; h1 and h4 the small heading', '<h3>Big</h3>' . "\n" . '<p><strong>b</strong> <em>i</em></p>' . "\n" . '<h3>Small</h3>' === Rich::clean( '<h1>Big</h1><p><b>b</b> <i>i</i></p><h4>Small</h4>' ) );
check( 'a word processor\'s styled spans: underline, bold, italic', '<p><u>u</u> <strong>b</strong> <em>i</em></p>' === Rich::clean( '<p><span style="text-decoration: underline;">u</span> <span style="font-weight:700">b</span> <span style="font-style:italic">i</span></p>' ) );
check( '"<b style=font-weight:normal>" (a document app\'s wrapper) is not bold', '<p>plain</p>' === Rich::clean( '<b style="font-weight:normal;" id="docs-internal-guid-1"><p>plain</p></b>' ) );
check( 'a pasted web page: table cells become paragraphs, the picture and the colours go', '<p>Cell one</p>' . "\n" . '<p>Cell two</p>' . "\n" . '<p>After</p>' === Rich::clean( '<table style="background:#ff0"><tr><td><img src="https://evil.example/a.png">Cell one</td><td><font color="red">Cell two</font></td></tr></table><div style="color:blue">After</div>' ), Rich::clean( '<table style="background:#ff0"><tr><td><img src="https://evil.example/a.png">Cell one</td><td><font color="red">Cell two</font></td></tr></table><div style="color:blue">After</div>' ) );
check( 'empty paragraphs (the editor\'s no-break space) go; blanks run together', '<p>a b</p>' . "\n" . '<p>c</p>' === Rich::clean( "<p>&nbsp;</p><p>  a \n\t b  </p><p> </p><p><strong> </strong></p><p>c<br><br></p>" ) );
check( 'the no-break space the editor types before a bold word is a plain blank', '<p>thread. <strong>One</strong> and <em>two</em></p>' === Rich::clean( '<p>thread.&nbsp;<strong>One</strong> and&nbsp;&nbsp;<em>two</em>&nbsp;</p>' ) );
check( 'at most two line breaks in a row, none at the start or end', '<p>a<br><br>b</p>' === Rich::clean( '<p><br>a<br><br><br><br>b<br></p>' ) );
check( 'lists deeper than three levels join the third', 3 === substr_count( Rich::clean( '<ul><li>1<ul><li>2<ul><li>3<ul><li>4<ul><li>5</li></ul></li></ul></li></ul></li></ul></li></ul>' ), '<ul>' ) );
$deep = str_repeat( '<ul><li>x', 500 ) . str_repeat( '</li></ul>', 500 );
check( '500 nested lists: three levels, cleaned again unchanged', 3 === substr_count( Rich::clean( $deep ), '<ul>' ) && Rich::clean( Rich::clean( $deep ) ) === Rich::clean( $deep ) );
check( 'not text (an array): nothing', '' === Rich::clean( array( '<p>x</p>' ) ) && '' === Rich::clean( null ) );
// Every case again, in random pieces glued together: still only the allowed shapes, still the same when cleaned again.
mt_srand( 4711 );
$pieces = array_merge( array_values( $hostile ), array( '<', '>', '"', "'", '<a ', ' href="https://forum.example/', '</', '<p', '<ul>', '<li>', '&', '&#', 'x', ' ', "\n", '<b>', '</b>', '<scr', 'ipt>', '<!--', '-->', '=' ) );
$ok_all = true;
$idem   = true;
for ( $n = 0; $n < 400; $n++ ) {
	$in = '';
	for ( $k = 0, $m = mt_rand( 1, 12 ); $k < $m; $k++ ) {
		$in .= $pieces[ mt_rand( 0, count( $pieces ) - 1 ) ];
	}
	$out    = Rich::clean( $in );
	$ok_all = $ok_all && fh_rt_only_allowed( $out );
	$idem   = $idem && Rich::clean( $out ) === $out;
	if ( ! $ok_all || ! $idem ) {
		echo '       first bad input: ' . json_encode( $in ) . "\n";
		break;
	}
}
check( '400 random mixes of the cases: only the allowed shapes', $ok_all );
check( '… and cleaning again changes nothing', $idem );
// Size and speed: a 2 MB body, and texts made to be slow.
foreach ( array(
	'2 MB of words'                   => str_repeat( 'Post a photo of your tank. ', 80000 ),
	'2 MB of "<a"'                    => str_repeat( '<a', 1000000 ),
	'2 MB of "<a \"" (open quotes)'   => str_repeat( '<a "', 500000 ),
	'2 MB of "<b>"'                   => str_repeat( '<b>', 700000 ),
	'2 MB of "&#"'                    => str_repeat( '&#', 1000000 ),
	'2 MB of "<ul><li>"'              => str_repeat( '<ul><li>', 260000 ),
	'2 MB of "<scr<script>"'          => str_repeat( '<scr<script>', 170000 ),
) as $what => $big ) {
	$t0  = microtime( true );
	$out = Rich::clean( $big );
	$t   = microtime( true ) - $t0;
	check( $what . ': cleaned in ' . round( $t, 2 ) . ' s (under 5 s), only the allowed shapes', $t < 5 && fh_rt_only_allowed( $out ) );
}

echo "2. Rich -> plain\n";
$rich = Rich::clean( '<h3>The rules</h3><p>Post <strong>one</strong> photo in <a href="https://forum.example/t/winter-fun.123/">the Winter Fun thread</a>.<br>Closes Friday.</p><ul><li>Your own tank</li><li>One a day<ul><li>no edits</li></ul></li></ul><ol><li>Post</li><li>Wait</li></ol><p>Café &amp; reef 🐠 — «ok» &lt;3</p>' );
$plain = Rich::to_plain( $rich );
$want  = "The rules\n\nPost one photo in [the Winter Fun thread](https://forum.example/t/winter-fun.123/).\nCloses Friday.\n\n- Your own tank\n- One a day\n  - no edits\n\n1. Post\n2. Wait\n\nCafé & reef 🐠 — «ok» <3";
check( 'paragraphs, a heading, line breaks, nested lists, links, entities, emoji and accented letters', $want === $plain, json_encode( $plain ) );
check( 'Links reads the plain links back (the page of a short line, the forum)', false !== strpos( Links::plain( $plain ), 'the Winter Fun thread (https://forum.example/t/winter-fun.123/).' ) );
check( 'words that are an address: the address alone', 'See https://forum.example/t/1' === Rich::to_plain( '<p>See <a href="https://forum.example/t/1">https://forum.example/t/1</a></p>' ) );
check( 'words with a bracket: "words (address)"', 'See a [b] c (https://forum.example/t/1)' === Rich::to_plain( '<p>See <a href="https://forum.example/t/1">a [b] c</a></p>' ) );
check( 'an address with brackets in it: "words (address)"', 'Wiki (https://forum.example/wiki/Fish_(tank))' === Rich::to_plain( '<p><a href="https://forum.example/wiki/Fish_(tank)">Wiki</a></p>' ) );
check( 'a bold word inside a link: one link', 'Read [the full rules](https://forum.example/r)' === Rich::to_plain( '<p>Read <a href="https://forum.example/r">the <strong>full</strong> rules</a></p>' ) );
check( 'empty: empty', '' === Rich::to_plain( '' ) && '' === Rich::to_plain( '<p> </p>' ) );

echo "3. Plain -> rich\n";
check( 'the owner\'s near-miss text: the words underlined as a link, nothing retyped', '<p>Join in on the fun over on <a href="https://forum.example/community/threads/some-thread.123/">Forum Name!</a> !</p>' === Rich::from_plain( 'Join in on the fun over on [Forum Name!] (https://forum.example/community/threads/some-thread.123/) !' ), Rich::from_plain( 'Join in on the fun over on [Forum Name!] (https://forum.example/community/threads/some-thread.123/) !' ) );
check( 'line breaks kept, a blank line a new paragraph', '<p>One<br>Two</p>' . "\n" . '<p>Three</p>' === Rich::from_plain( "One\r\nTwo\n\n\nThree" ) );
check( 'a bare address: a link on the whole address (the owner\'s words unchanged)', '<p>Go to <a href="https://forum.example/community/threads/winter-fun.123/">https://forum.example/community/threads/winter-fun.123/</a>.</p>' === Rich::from_plain( 'Go to https://forum.example/community/threads/winter-fun.123/.' ), Rich::from_plain( 'Go to https://forum.example/community/threads/winter-fun.123/.' ) );
check( 'typed markup stays words', '<p>Play &lt;b&gt;any&lt;/b&gt; round &amp; win</p>' === Rich::from_plain( 'Play <b>any</b> round & win' ) );
check( '"- " / "* " / "1. " lines: lists, nested by two spaces', '<ul><li>a<ul><li>a1</li></ul></li><li>b</li></ul>' . "\n" . '<ol><li>x</li><li>y</li></ol>' === Rich::from_plain( "- a\n  * a1\n- b\n\n1. x\n2) y" ), Rich::from_plain( "- a\n  * a1\n- b\n\n1. x\n2) y" ) );
check( 'a minus sign without a blank is not a list', '<p>-5 degrees</p>' === Rich::from_plain( '-5 degrees' ) );
check( 'javascript: in brackets stays words', false === strpos( Rich::from_plain( '[click](javascript:alert(1))' ), '<a' ) );
check( 'rich -> plain -> rich gives the rich text back (but bold and the heading)', Rich::clean( preg_replace( array( '#</?(strong|em|u)>#', '#<(/?)h3>#' ), array( '', '<$1p>' ), $rich ) ) === Rich::from_plain( $plain ), Rich::from_plain( $plain ) );
check( 'plain -> rich -> plain gives the plain text back', "Hello\n\n- a\n- b\n\n1. c\n\nSee [the thread](https://forum.example/t/9)" === Rich::to_plain( Rich::from_plain( "Hello\n\n- a\n- b\n\n1. c\n\nSee [the thread](https://forum.example/t/9)" ) ) );

echo "4. Links' forgiving form\n";
$near = 'Join in on the fun over on [Forum Name!] (https://forum.example/community/threads/some-thread.123/) !';
check( '[words] (address): a link on the words', 'Join in on the fun over on <a href="https://forum.example/community/threads/some-thread.123/" rel="nofollow noopener">Forum Name!</a> !' === Links::html( $near ), Links::html( $near ) );
check( '… with a tab and several blanks too', false !== strpos( Links::html( "[the thread] \t  (https://forum.example/t/1)" ), '>the thread</a>' ) );
check( '… and plain() writes "words (address)"', 'Join in on the fun over on Forum Name! (https://forum.example/community/threads/some-thread.123/) !' === Links::plain( $near ) );
check( 'a line break between "]" and "(" is not a link', false === strpos( Links::html( "[the thread]\n(https://forum.example/t/1)" ), '>the thread</a>' ) );
check( 'words holding "://" are still refused', false === strpos( Links::html( '[https://evil.example/] (https://forum.example/)' ), '>https://evil.example/</a>' ) );
check( 'refused words: the text before the address stays as typed', '[ ] (<a class="fhe-short" href="https://f.example/" rel="nofollow noopener" title="https://f.example/">f.example</a>)' === Links::html( '[ ] (https://f.example/)' ), Links::html( '[ ] (https://f.example/)' ) );
check( 'without blanks: exactly as 0.46.33', 'See <a href="https://shop.test/rules/">the rules</a>.' === Links::html( 'See [the rules](https://shop.test/rules/).' ) );
foreach ( array(
	'brackets and blanks' => str_repeat( '[a] ', 25000 ),
	'open brackets'       => str_repeat( '[ ', 50000 ),
	'"] (" pairs'         => str_repeat( '] (', 34000 ),
	'"[x] (http" pairs'   => str_repeat( '[x] (http', 11000 ),
) as $what => $slow ) {
	$t0 = microtime( true );
	Links::html( $slow );
	Links::plain( $slow );
	Links::parts( $slow );
	$t = microtime( true ) - $t0;
	check( '100 kB of ' . $what . ': ' . round( $t, 3 ) . ' s (under 1 s)', $t < 1 && strlen( $slow ) >= 99000 );
}

echo "5. The owner's screens\n";
$c_old = fh_add_contest( array( 'title' => 'Photo', 'short' => 'photo', 'kind' => 'byhand', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'how_to_enter' => $near, 'settings' => array() ) );
$eid   = Contest_Store::contest( $c_old )['event'];
$g     = array( 'event' => $eid, 'contest' => $c_old );
$defs0 = Contest_Store::raw( 'fishotel_events_defs' );
$s     = fh_rt_screen( $g );
check( 'Contest details: a plain box of the same field for no JavaScript, holding the plain text', 1 === preg_match( '#<textarea id="fhe-how-plain-fhe_how_' . $c_old . '" name="how_to_enter" rows="8" class="large-text fhe-how__plain" data-fhe-how-plain>([^<]*)</textarea>#', $s, $pm ) && $near === html_entity_decode( $pm[1], ENT_QUOTES, 'UTF-8' ), substr( $s, (int) strpos( $s, 'fhe-how' ), 400 ) );
check( '… no length limit on the box (the server says when it is too long; nothing is cut)', 1 === preg_match( '#<textarea[^>]*name="how_to_enter"[^>]*>#', $s, $tm ) && false === strpos( $tm[0], 'maxlength' ) );
check( '… and WordPress\'s editor, once, for the field how_to_enter_rich', 1 === count( $GLOBALS['fh_editors'] ) && 'fhe_how_' . $c_old === $GLOBALS['fh_editors'][0][0] && 'how_to_enter_rich' === $GLOBALS['fh_editors'][0][2]['textarea_name'] );
$set = $GLOBALS['fh_editors'][0][2];
check( 'the short toolbar: small heading, bold, italic, underline, two lists, link, remove link, undo, redo', 'formatselect,bold,italic,underline,bullist,numlist,link,unlink,undo,redo' === $set['tinymce']['toolbar1'] && '' === $set['tinymce']['toolbar2'] && 'Paragraph=p;Small heading=h3' === $set['tinymce']['block_formats'] );
check( 'no media button, no text tab, no paragraph guessing; the editor lets in only what the server keeps', false === $set['media_buttons'] && false === $set['quicktags'] && false === $set['wpautop'] && 'p,br,strong/b,em/i,u,ul,ol,li,a[href],h3' === $set['tinymce']['valid_elements'] && false !== strpos( $set['tinymce']['formats'], 'underline:{inline:"u"' ) && false === $set['tinymce']['paste_data_images'] );
check( 'an old contest opens in the editor with its plain text made rich: the words a link, nothing retyped', '<p>Join in on the fun over on <a href="https://forum.example/community/threads/some-thread.123/">Forum Name!</a> !</p>' === $GLOBALS['fh_editors'][0][1], $GLOBALS['fh_editors'][0][1] );
check( '… and nothing stored changed by opening it', $defs0 === Contest_Store::raw( 'fishotel_events_defs' ) && ! isset( Contest_Store::contest( $c_old )['how_to_enter_rich'] ) );
check( 'the counter line and the help line in plain words', false !== strpos( $s, 'data-fhe-how-count data-fhe-max="5000"' ) && false !== strpos( $s, 'The full instructions for entering, shown on the contest&#039;s page.' ) );
$help = substr( $s, (int) strpos( $s, 'fhe-field fhe-how' ) );
$help = substr( $help, 0, (int) strpos( $help, 'name="forum_link"' ) );
check( 'no "code", "markdown", "HTML", "URL" or "syntax" in the words under the box', 0 === preg_match( '/\b(code|markdown|html|url|syntax)\b/i', strip_tags( $help ) ), strip_tags( $help ) );
check( 'the editor script runs only where wp_editor() is called: not on the list of events', ( fh_rt_screen( array() ) || true ) && array() === $GLOBALS['fh_editors'] );
$GLOBALS['fh_richedit'] = false;
$s                      = fh_rt_screen( $g );
check( 'a user who switched the visual editor off: the plain box only', array() === $GLOBALS['fh_editors'] && false !== strpos( $s, 'name="how_to_enter" rows="8"' ) && false === strpos( $s, 'data-fhe-how-rich' ) );
$GLOBALS['fh_richedit'] = true;

// Saving the editor's text.
$typed = '<h3>How it works</h3><p>Post <strong>one</strong> photo in <a href="https://forum.example/t/winter-fun.123/" target="_blank">the thread</a>.</p><ul><li>Your own tank</li><li>By Friday</li></ul>';
$r     = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $typed ) );
$c     = Contest_Store::contest( $c_old );
check( 'the editor\'s text saved: the cleaned rich text in how_to_enter_rich', $r['ok'] && Rich::clean( $typed ) === $c['how_to_enter_rich'] && false === strpos( $c['how_to_enter_rich'], 'target' ), $r['text'] );
check( '… and how_to_enter holds the plain version', "How it works\n\nPost one photo in [the thread](https://forum.example/t/winter-fun.123/).\n\n- Your own tank\n- By Friday" === $c['how_to_enter'], json_encode( $c['how_to_enter'] ) );
// Without JavaScript: the plain box is posted (and the editor's hidden textarea too): the plain box counts.
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter' => "Typed with no script: <b>stays words</b>\n- one\n- two", 'how_to_enter_rich' => '<p>ignored</p>' ) );
$c = Contest_Store::contest( $c_old );
check( 'no JavaScript: the plain box is read as text and made rich the same way', $r['ok'] && '<p>Typed with no script: &lt;b&gt;stays words&lt;/b&gt;</p>' . "\n" . '<ul><li>one</li><li>two</li></ul>' === $c['how_to_enter_rich'] && "Typed with no script: <b>stays words</b>\n\n- one\n- two" === $c['how_to_enter'], json_encode( $c ) );
// The letter limit.
$at   = '<p>' . str_repeat( 'abcd ', 999 ) . 'abcde</p>';
$r    = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $at ) );
check( '5,000 letters: saved', $r['ok'] && 5000 === Rich::letters( Contest_Store::contest( $c_old )['how_to_enter_rich'] ), $r['text'] . ' ' . Rich::letters( $at ) );
$before = Contest_Store::raw( 'fishotel_events_defs' );
$over   = '<p><strong>Rules</strong></p><ul><li>' . str_repeat( 'Reef ', 1100 ) . '</li></ul>';
$r      = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $over, 'prize' => 'Changed prize' ) );
check( 'over the limit: refused with the count and how many too many, nothing saved', ! $r['ok'] && false !== strpos( $r['text'], 'How to enter has 5,504 letters; it can hold 5,000. Make it 504 letters shorter and press Save again.' ) && false !== strpos( $r['text'], 'Nothing was saved.' ) && $before === Contest_Store::raw( 'fishotel_events_defs' ), $r['text'] );
$s = fh_rt_screen( array_merge( $g, array( 'fhe_msg' => 'x' ) ) );
check( '… the editor shows the typed text again, formatting included, nothing cut', Rich::clean( $over ) === $GLOBALS['fh_editors'][0][1] && false !== strpos( $s, 'How to enter has 5,504 letters' ) );
check( 'link addresses are not counted', 4 === Rich::letters( '<p><a href="https://forum.example/' . str_repeat( 'x', 900 ) . '">four</a></p>' ) );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => str_repeat( 'x', Rich::POSTED_MAX + 1 ) ) );
check( 'a body far too long is refused before it is read', ! $r['ok'] && false !== strpos( $r['text'], 'too long to read in one piece' ) && $before === Contest_Store::raw( 'fishotel_events_defs' ), $r['text'] );
$many = str_repeat( '<p><a href="https://forum.example/' . str_repeat( 'y', 1900 ) . '">a</a></p>', 40 );
$r    = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $many ) );
check( 'very many long links: refused in plain words, nothing saved', ! $r['ok'] && false !== strpos( $r['text'], 'too many links and lists' ) && $before === Contest_Store::raw( 'fishotel_events_defs' ), $r['text'] );
// A refused save for another reason (a bad forum link): the typed text comes back, formatting included.
$typed2 = '<p>New <em>words</em> with <u>underline</u></p><ol><li>first</li></ol>';
$r      = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $typed2, 'forum_link' => 'forum.example/no-https' ) );
$s      = fh_rt_screen( array_merge( $g, array( 'fhe_msg' => 'x' ) ) );
check( 'a bad forum link refuses the save: nothing saved', ! $r['ok'] && $before === Contest_Store::raw( 'fishotel_events_defs' ), $r['text'] );
check( '… the editor shows what was typed, formatting included', Rich::clean( $typed2 ) === $GLOBALS['fh_editors'][0][1] && '<p>New <em>words</em> with <u>underline</u></p>' === strtok( $GLOBALS['fh_editors'][0][1], "\n" ), $GLOBALS['fh_editors'][0][1] );
check( '… and the plain box its plain version', false !== strpos( $s, "data-fhe-how-plain>New words with underline\n\n1. first</textarea>" ) );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => '<p>x<script>alert(1)</script></p><img src=x onerror=alert(1)>', 'forum_link' => 'bad' ) );
fh_rt_screen( array_merge( $g, array( 'fhe_msg' => 'x' ) ) );
check( 'a hostile text typed into a refused save comes back cleaned', '<p>x</p>' === $GLOBALS['fh_editors'][0][1], $GLOBALS['fh_editors'][0][1] );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter' => "No script: [the thread] (https://forum.example/t/2)\n- a", 'forum_link' => 'bad' ) );
$s = fh_rt_screen( array_merge( $g, array( 'fhe_msg' => 'x' ) ) );
check( 'no JavaScript and refused: the plain box gives back what was typed', false !== strpos( $s, "data-fhe-how-plain>No script: [the thread] (https://forum.example/t/2)\n- a</textarea>" ) );
fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $typed ) );
$saved = Contest_Store::contest( $c_old )['how_to_enter_rich'];
fh_rt_screen( $g );
check( 'after a save the editor opens with the stored rich text', $saved === $GLOBALS['fh_editors'][0][1] );
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'prize' => 'A test prize' ) );
check( 'a save without either field (an older page) keeps How to enter', $r['ok'] && $saved === Contest_Store::contest( $c_old )['how_to_enter_rich'] );
// Add a contest.
$es = fh_rt_screen( array( 'event' => $eid ) );
check( 'Add a contest has the same box (editor + plain box)', 1 === count( $GLOBALS['fh_editors'] ) && 'fhe_how_new_' . $eid === $GLOBALS['fh_editors'][0][0] && '' === $GLOBALS['fh_editors'][0][1] && false !== strpos( $es, 'id="fhe-how-plain-fhe_how_new_' . $eid . '" name="how_to_enter"' ) );
$r = fh_rt_post( array( 'todo' => 'contest_new', 'event' => $eid, 'title' => 'Tank tour', 'kind' => 'byhand', 'from' => '2031-01-10', 'to' => '2031-01-11', 'how_to_enter_rich' => '<p>Film your <strong>tank</strong>.</p><p onclick=x>Post it.</p>' ) );
$new = null;
foreach ( Contest_Store::defs()['contests'] as $x ) {
	if ( 'Tank tour' === $x['title'] ) {
		$new = $x;
	}
}
check( 'a new contest is made with its How to enter (rich and plain)', $r['ok'] && is_array( $new ) && '<p>Film your <strong>tank</strong>.</p>' . "\n" . '<p>Post it.</p>' === $new['how_to_enter_rich'] && "Film your tank.\n\nPost it." === $new['how_to_enter'], $r['text'] );
$r = fh_rt_post( array( 'todo' => 'contest_new', 'event' => $eid, 'title' => 'Too long', 'kind' => 'byhand', 'from' => '2031-01-10', 'to' => '2031-01-11', 'how_to_enter_rich' => $over ) );
check( '… over the limit it is refused, nothing made, the text kept', ! $r['ok'] && false !== strpos( $r['text'], '5,504 letters' ) && false === strpos( wp_json_encode( Contest_Store::defs() ), 'Too long' ) );
fh_rt_screen( array( 'event' => $eid, 'fhe_msg' => 'x' ) );
check( '… and shown again in the new contest\'s editor', Rich::clean( $over ) === $GLOBALS['fh_editors'][0][1] );
$r = fh_rt_post( array( 'todo' => 'contest_new', 'event' => $eid, 'title' => 'No words', 'kind' => 'byhand', 'from' => '2031-01-10', 'to' => '2031-01-11' ) );
$nw = null;
foreach ( Contest_Store::defs()['contests'] as $x ) {
	if ( 'No words' === $x['title'] ) {
		$nw = $x;
	}
}
check( 'Add a contest without the box (an older page): empty How to enter, as before', $r['ok'] && '' === $nw['how_to_enter'] && '' === $nw['how_to_enter_rich'] );
// Capability and nonce as before.
$_POST    = fh_rt_slash( array( 'action' => 'fishotel_events_contest', 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => '<p>x</p>' ) );
$_REQUEST = $_POST + array( '_wpnonce' => 'nonce-fishotel_events_contest' );
$GLOBALS['fh_caps'] = array();
$stop = '';
try {
	Event_Admin::handle();
} catch ( Fh_Stop $e ) {
	$stop = $e->getMessage();
}
check( 'a customer cannot save it (403)', 0 === strpos( $stop, 'die:' ) && $saved === Contest_Store::contest( $c_old )['how_to_enter_rich'] );
$_REQUEST = $_POST;
$GLOBALS['fh_caps'] = array( 'manage_options' );
$stop = '';
try {
	Event_Admin::handle();
} catch ( Fh_Stop $e ) {
	$stop = $e->getMessage();
}
check( 'nor the owner without the nonce', 'die: bad nonce' === $stop && $saved === Contest_Store::contest( $c_old )['how_to_enter_rich'] );

echo "6. Hostile bodies posted straight to the form\n";
foreach ( $hostile as $what => $in ) {
	$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $in ) );
	$c = Contest_Store::contest( $c_old );
	$p = fh_rt_page( 'winter-fun', 'photo' );
	preg_match( '#<div class="fhe-rich fhe-ev-howto">(.*?)</div>#s', $p, $hm );
	$printed = $hm[1] ?? '';
	check( $what . ': stored clean, printed clean', $r['ok'] && Rich::clean( $in ) === $c['how_to_enter_rich'] && fh_rt_only_allowed( $c['how_to_enter_rich'] ) && 0 === preg_match( '#<script|\son[a-z]+\s*=|style=|javascript:|<img|<svg|<iframe#i', $printed ) && Rich::page( $c['how_to_enter_rich'] ) === $printed, $r['text'] . ' ' . $printed );
}
$r = fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => array( '<p>x</p>' ) ) );
check( 'the field posted as a list: treated as empty, nothing breaks', $r['ok'] && '' === Contest_Store::contest( $c_old )['how_to_enter_rich'], $r['text'] );
// A row written by hand into the database (not through the screen) is still cleaned when printed.
Contest_Store::change_defs(
	function ( array $defs ) use ( $c_old ) {
		$defs['contests'][ $c_old ]['how_to_enter_rich'] = '<p onclick="alert(1)">hand</p><script>alert(2)</script><a href="javascript:alert(3)">x</a>';
		$defs['contests'][ $c_old ]['how_to_enter']      = 'hand';
		return $defs;
	}
);
$p = fh_rt_page( 'winter-fun', 'photo' );
check( 'a stored text written by hand is cleaned again when printed', false !== strpos( $p, '<div class="fhe-rich fhe-ev-howto"><p>hand</p>' . "\n" . '<p>x</p></div>' ) && false === strpos( $p, 'alert(' ), substr( $p, (int) strpos( $p, 'fhe-rich' ), 200 ) );

echo "7. The pages\n";
fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $typed ) );
$c = Contest_Store::contest( $c_old );
$p = fh_rt_page( 'winter-fun', 'photo' );
check( 'the contest page: the rich text, styled by the event\'s look (div.fhe-rich), links with nofollow', false !== strpos( $p, '<div class="fhe-rich fhe-ev-howto">' . Rich::page( $c['how_to_enter_rich'] ) . '</div>' ) && false !== strpos( $p, '<a href="https://forum.example/t/winter-fun.123/" rel="nofollow noopener">the thread</a>' ) );
preg_match( '#<ul class="fhe-ev-facts">(.*?)</ul>#s', $p, $fm );
check( '… the plain line is not printed a second time among the facts', isset( $fm[1] ) && false === strpos( $fm[1], 'How it works' ) && false !== strpos( $fm[1], 'Closes' ), $fm[1] ?? '' );
check( '… and the rich text sits above the facts, where the line was', strpos( $p, 'fhe-ev-howto' ) < strpos( $p, 'fhe-ev-facts' ) );
preg_match( '#data-fhe-view="([^"]*)"#', $p, $vm );
$vj = json_decode( html_entity_decode( $vm[1] ?? '', ENT_QUOTES, 'UTF-8' ), true );
check( 'the view in the page: the plain text, no markup, the same keys', is_array( $vj ) && $c['how_to_enter'] === $vj['contest']['how_to_enter'] && array( 'id', 'n', 'title', 'prize', 'url', 'closes', 'announce', 'how_to_enter', 'kind_label' ) === array_keys( $vj['contest'] ) && false === strpos( wp_json_encode( $vj ), '<' ) && $c['how_to_enter'] === $vj['facts'][0] );
$rest = Event_Pages::rest_view( $c_old );
$rd   = $rest instanceof WP_REST_Response ? $rest->get_data() : $rest;
check( 'the REST answer: the plain text', is_array( $rd ) && $c['how_to_enter'] === $rd['contest']['how_to_enter'] && false === strpos( wp_json_encode( $rd ), 'how_to_enter_rich' ) );
$ev = fh_rt_page( 'winter-fun' );
preg_match( '#<section class="fhe-ev-panel fhe-ev-onnow".*?</section>#s', $ev, $om );
check( 'the event page\'s "on now" box: the rich text', isset( $om[0] ) && false !== strpos( $om[0], '<div class="fhe-rich">' . Rich::page( $c['how_to_enter_rich'] ) . '</div>' ), $om[0] ?? '' );
check( 'the contest card: a short line (the first paragraph after the small heading, its link kept)', 1 === preg_match( '#<p class="fhe-ev-cardc__how">Post one photo in <a href="https://forum.example/t/winter-fun.123/" rel="nofollow noopener">the thread</a>.</p>#', $ev ), substr( $ev, (int) strpos( $ev, 'fhe-ev-cardc__how' ), 200 ) );
$long_first = '<p>' . str_repeat( 'Post a photo of your tank with the shop sticker. ', 8 ) . '<a href="https://forum.example/t/1">here</a></p><ul><li>more</li></ul>';
fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $long_first ) );
$ev = fh_rt_page( 'winter-fun' );
check( '… a long first paragraph is cut at a blank with "…" (at most 200 letters; its link past the cut is gone)', 1 === preg_match( '#<p class="fhe-ev-cardc__how">([^<]*)</p>#', $ev, $sm ) && mb_strlen( html_entity_decode( $sm[1], ENT_QUOTES, 'UTF-8' ) ) <= 200 && '…' === mb_substr( html_entity_decode( $sm[1], ENT_QUOTES, 'UTF-8' ), -1 ), $sm[1] ?? '' );
check( 'Rich::short_line(): the first list item when the text starts with a list', 'first item' === Rich::short_line( '<ul><li>first item</li><li>second</li></ul>' ) );
// The forum texts come from the plain text.
fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_old, 'how_to_enter_rich' => $typed ) );
$owner = fh_rt_page( 'winter-fun', 'photo', true );
preg_match( '#<textarea readonly id="fhe-forum-' . $c_old . '-opening"[^>]*>(.*?)</textarea>#s', $owner, $tm );
$open = html_entity_decode( $tm[1] ?? '', ENT_QUOTES, 'UTF-8' );
check( 'Copy for the forum: lists as lines, the link "words (address)", no markup', false !== strpos( $open, "How it works\n\nPost one photo in the thread (https://forum.example/t/winter-fun.123/).\n\n- Your own tank\n- By Friday" ) && false === strpos( $open, '<' ) && false === strpos( $open, '](' ), $open );
$os = fh_rt_screen( $g );
check( '… the owner\'s screen gives the same opening post', false !== strpos( html_entity_decode( $os, ENT_QUOTES, 'UTF-8' ), "Post one photo in the thread (https://forum.example/t/winter-fun.123/).\n\n- Your own tank" ) );
// A drawing lists no How to enter among its facts: the rich text still shows while it takes entries.
$c_draw = fh_add_contest( array( 'title' => 'Draw', 'short' => 'draw', 'kind' => 'drawing', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'how_to_enter' => '', 'settings' => array() ) );
fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_draw, 'how_to_enter_rich' => '<p>Reply <strong>once</strong>.</p>' ) );
$p = fh_rt_page( 'winter-fun', 'draw' );
check( 'a drawing (no How to enter among its facts): the rich text shows while it is open', false !== strpos( $p, '<div class="fhe-rich fhe-ev-howto"><p>Reply <strong>once</strong>.</p></div>' ) );
// A closed contest: as before (byhand lists How to enter only while upcoming or open).
$c_closed = fh_add_contest( array( 'title' => 'Closed one', 'short' => 'closed-one', 'kind' => 'byhand', 'from' => '2031-01-02', 'to' => '2031-01-04', 'closes_at' => '2031-01-04 21:00', 'how_to_enter' => 'Old words', 'settings' => array() ) );
$p_plain = fh_rt_page( 'winter-fun', 'closed-one' );
fh_rt_post( array( 'todo' => 'contest_save', 'event' => $eid, 'contest' => $c_closed, 'how_to_enter_rich' => '<p>New <strong>words</strong></p>' ) );
$p_rich = fh_rt_page( 'winter-fun', 'closed-one' );
$head = function ( $h ) {
	return substr( $h, (int) strpos( $h, '<header class="fhe-ev-panel fhe-ev-now">' ), (int) strpos( $h, '</header>' ) - (int) strpos( $h, '<header class="fhe-ev-panel fhe-ev-now">' ) );
};
check( 'a closed contest saved in the editor: its page shows no How to enter, as before', false === strpos( $head( $p_plain ), 'Old words' ) && false === strpos( $p_rich, 'fhe-rich' ) && false === strpos( $head( $p_rich ), 'New' ) && '' !== $head( $p_rich ) );
check( 'a closed contest\'s box can still be saved (How to enter is not part of a result)', 'New words' === Contest_Store::contest( $c_closed )['how_to_enter'] );
// A contest not saved again prints byte for byte as 0.46.33 printed it: Links on the plain text.
$c_plain = fh_add_contest( array( 'title' => 'Plain one', 'short' => 'plain-one', 'kind' => 'byhand', 'from' => '2031-01-07', 'to' => '2031-01-09', 'closes_at' => '2031-01-09 21:00', 'how_to_enter' => 'Reply in [the thread](https://forum.example/t/5).', 'settings' => array() ) );
$p = fh_rt_page( 'winter-fun', 'plain-one' );
check( 'a contest not saved again: the plain line among the facts, through Links, no fhe-rich', false !== strpos( $p, '<ul class="fhe-ev-facts"><li>Reply in <a href="https://forum.example/t/5" rel="nofollow noopener">the thread</a>.</li>' ) && false === strpos( $p, 'fhe-rich' ) );
$ev = fh_rt_page( 'winter-fun' );
check( '… its card as before', false !== strpos( $ev, '<p class="fhe-ev-cardc__how">Reply in <a href="https://forum.example/t/5" rel="nofollow noopener">the thread</a>.</p>' ) );
// Styles: the rich text reads in both looks.
$css = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/core/css/event.css' );
check( 'event.css styles .fhe-rich: lists, a heading, long words wrap, the theme\'s colours only', false !== strpos( $css, '.fhe-rich { overflow-wrap: anywhere;' ) && false !== strpos( $css, '.fhe-rich ul { list-style: disc; }' ) && false !== strpos( $css, '.fhe-rich ol { list-style: decimal; }' ) && 1 === preg_match( '#\.fhe-rich h3 \{[^}]*color: var\(--fhe-text\)#', $css ) && 0 === preg_match( '/\.fhe-rich[^{]*\{[^}]*#[0-9a-f]{3}/i', $css ) );
$acss = (string) file_get_contents( FISHOTEL_MISC_PATH . 'includes/sections/events/core/css/event-admin.css' );
check( 'without JavaScript the editor\'s part is hidden; with it the plain box', false !== strpos( $acss, '.no-js .fhe-how__rich { display: none; }' ) && false !== strpos( $acss, '.fhe-how.is-rich .fhe-how__plain { display: none; }' ) );

fh_finish();
