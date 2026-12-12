<?php
/**
 * Kind "I already know the winner" (kinds/byhand): the shop records a
 * winner decided on the forum, with a how line and an optional link, and
 * picks another by typing a name and a reason.
 *
 *   - the manifest (id, label, shows names, ranked grows, the public proof keys, the two fields)
 *   - clean(): the how line cut to one line, the link only http:// or https://
 *   - actions() in every phase (no button before the contest opens; Record in open and closed; Pick another once decided)
 *   - record once (a second is refused, by the kind and by core), an empty name refused, the name cleaned
 *   - pick another needs a reason and a name, keeps the earlier line, refused before a result
 *   - the public view: proof only method / how / link, nobody who pressed at any depth
 *   - facts, the record HTML (escaped once, the link only when it is a web address) and the forum text
 *
 * Run from the plugin root:  php includes/sections/events/kinds/byhand/tests/byhand-test.php
 */

require_once __DIR__ . '/../../../tests/core-fixtures.php';

use FisHotel\Misc\Sections\Events\Core\Clock;
use FisHotel\Misc\Sections\Events\Core\Contest_Store;
use FisHotel\Misc\Sections\Events\Core\Ctx;
use FisHotel\Misc\Sections\Events\Core\Registry;
use FisHotel\Misc\Sections\Events\Core\View;

fh_zone( 'America/Chicago' );
update_option( 'permalink_structure', '/%postname%/' );

/** Every key at any depth. */
function fh_bh_keys( $a ) {
	$out = array();
	if ( is_array( $a ) ) {
		foreach ( $a as $k => $v ) {
			$out[] = (string) $k;
			$out   = array_merge( $out, fh_bh_keys( $v ) );
		}
	}
	return $out;
}

/** A Ctx at a shop time. */
function fh_bh_ctx( $at, $source = 'screen' ) {
	return new Ctx( Clock::at( $at ), 'Shop Owner <owner@shop.test>', function ( $a, $b ) { return $a; }, $source );
}

/** The do names of a list of actions. */
function fh_bh_dos( array $acts ) {
	return array_map(
		function ( $a ) {
			return $a['do'];
		},
		$acts
	);
}

$fh_kinds = Registry::kinds();
check( 'the kind is found in kinds/byhand, nothing skipped', isset( $fh_kinds['byhand'] ) && array() === Registry::skipped(), json_encode( Registry::skipped() ) );
if ( ! isset( $fh_kinds['byhand'] ) ) {
	fh_finish();
}
$fh_k = $fh_kinds['byhand'];

$fh_open   = '2031-01-06 10:00';
$fh_closed = '2031-01-08 09:00';

echo "1. The manifest\n";
check( 'class Kinds\\Byhand\\Kind', 'FisHotel\\Misc\\Sections\\Events\\Kinds\\Byhand\\Kind' === get_class( $fh_k ) );
check( 'id byhand, the screen label, shows names, ranked grows', 'byhand' === $fh_k->id() && 'I already know the winner (picked on the forum)' === $fh_k->label() && 'names' === $fh_k->shows() && true === $fh_k->ranked_grows() );
check( 'the public proof keys are method, how, link', array( 'method', 'how', 'link' ) === constant( get_class( $fh_k ) . '::PUBLIC_PROOF_KEYS' ) );
$fh_f = $fh_k->fields();
check( 'two fields: how (text, with the example as help) and link (url)', array( 'how', 'link' ) === array_keys( $fh_f ) && 'text' === $fh_f['how']['type'] && 'For example: random drawing among everyone who posted, done on the forum' === $fh_f['how']['help'] && 'url' === $fh_f['link']['type'] && '' !== $fh_f['how']['label'] && '' !== $fh_f['link']['label'], json_encode( $fh_f ) );
check( 'no pasted list, no scripts', '' === $fh_k->entries_help() && array() === $fh_k->assets() );
check( 'label_for(): the honest line', 'Decided by the shop (picked on the forum)' === $fh_k->label_for( array() ) );

echo "2. clean()\n";
$fh_cl = $fh_k->clean( array( 'how' => "  Random drawing\n among   everyone <b>who</b> posted ", 'link' => ' https://forum.test/t/123#post-9 ' ), array(), false );
check( 'the how line: one line of plain text', array() === $fh_cl['errors'] && 'Random drawing among everyone who posted' === $fh_cl['settings']['how'], json_encode( $fh_cl ) );
check( 'the link kept, trimmed', 'https://forum.test/t/123#post-9' === $fh_cl['settings']['link'] );
$fh_cl = $fh_k->clean( array( 'how' => str_repeat( 'a', 400 ), 'link' => '' ), array(), false );
check( 'a long how line is cut to 200 characters; no link is fine', array() === $fh_cl['errors'] && 200 === strlen( $fh_cl['settings']['how'] ) && '' === $fh_cl['settings']['link'] );
foreach ( array( 'javascript:alert(1)', 'forum.test/t/1', 'ftp://forum.test/x', 'https://', 'http://exa mple.test/' ) as $fh_bad ) {
	$fh_cl = $fh_k->clean( array( 'how' => 'x', 'link' => $fh_bad ), array( 'link' => 'https://forum.test/old' ), false );
	check( "a link that is not a web address is refused, in words, the old one kept ($fh_bad)", 1 === count( $fh_cl['errors'] ) && false !== strpos( $fh_cl['errors'][0], 'http' ) && 'https://forum.test/old' === $fh_cl['settings']['link'], json_encode( $fh_cl ) );
}
$fh_cl = $fh_k->clean( array(), array( 'how' => 'Kept', 'link' => 'https://forum.test/kept' ), false );
check( 'fields not posted keep their stored value', array( 'how' => 'Kept', 'link' => 'https://forum.test/kept' ) === $fh_cl['settings'] );

echo "3. actions() in each phase\n";
$fh_cid = fh_add_contest(
	array(
		'kind'     => 'byhand',
		'title'    => 'Photo',
		'short'    => 'photo',
		'settings' => array(
			'how'  => 'Random drawing among everyone who posted, done on the forum',
			'link' => 'https://forum.test/t/123',
		),
	)
);
$fh_c = Contest_Store::contest( $fh_cid );
$fh_e = Contest_Store::event( $fh_c['event'] );
$fh_st = function ( $at ) use ( $fh_cid ) {
	return Contest_Store::state( $fh_cid, Clock::at( $at ) );
};
check( 'upcoming: no button', array() === $fh_k->actions( $fh_c, $fh_st( '2031-01-04 10:00' ), fh_bh_ctx( '2031-01-04 10:00' ) ) );
$fh_a = $fh_k->actions( $fh_c, $fh_st( $fh_open ), fh_bh_ctx( $fh_open ) );
check( 'open: Record the winner (not the main button), with the "not closed yet" question; fields winner, how, link', array( 'record' ) === fh_bh_dos( $fh_a ) && 0 === strpos( $fh_a[0]['confirm'], 'The contest has not closed yet.' ) && false !== strpos( $fh_a[0]['confirm'], 'A recorded result is kept for good.' ) && array( 'winner', 'how', 'link' ) === array_keys( $fh_a[0]['fields'] ) && 'text' === $fh_a[0]['fields']['winner']['type'] && empty( $fh_a[0]['primary'] ), json_encode( $fh_a ) );
check( '… the how line and the link asked there too, filled with the saved ones (the contest\'s own boxes lock once it is recorded)', 'Random drawing among everyone who posted, done on the forum' === $fh_a[0]['fields']['how']['default'] && 'text' === $fh_a[0]['fields']['how']['type'] && 'https://forum.test/t/123' === $fh_a[0]['fields']['link']['default'] && 'url' === $fh_a[0]['fields']['link']['type'] );
$fh_a = $fh_k->actions( $fh_c, $fh_st( $fh_closed ), fh_bh_ctx( $fh_closed ) );
check( 'closed: Record the winner (the main button), field winner (text), kept-for-good question', array( 'record' ) === fh_bh_dos( $fh_a ) && ! empty( $fh_a[0]['primary'] ) && 'text' === $fh_a[0]['fields']['winner']['type'] && false === strpos( $fh_a[0]['confirm'], 'not closed yet' ) && false !== strpos( $fh_a[0]['confirm'], 'A recorded result is kept for good.' ), json_encode( $fh_a ) );

echo "4. Record: refused when it must be, once when it may\n";
$fh_before = Contest_Store::raw( Contest_Store::RECORD . $fh_cid );
foreach ( array( '', '   ', '<b></b>', "\n\t" ) as $fh_empty ) {
	$fh_r = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => $fh_empty ), fh_bh_ctx( $fh_closed ) );
	check( 'an empty name is refused: ' . json_encode( $fh_empty ), 'Type the winner\'s name.' === $fh_r['error'] );
}
$fh_r = Contest_Store::run_act( $fh_cid, 'record', array(), fh_bh_ctx( $fh_closed ) );
check( 'no name posted at all is refused', 'Type the winner\'s name.' === $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => 'GobyGal' ), fh_bh_ctx( '2031-01-04 10:00' ) );
check( 'before the contest opens: refused in words', '' !== $fh_r['error'] && false !== strpos( $fh_r['error'], 'not started' ), $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => 'GobyGal' ), fh_bh_ctx( $fh_closed, 'core' ) );
check( 'not from the site by itself: a person types the winner', '' !== $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'nonsense', array( 'winner' => 'GobyGal' ), fh_bh_ctx( $fh_closed ) );
check( 'an action it does not know is refused', '' !== $fh_r['error'] );
check( 'nothing was written by any of those', $fh_before === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ) && null === $fh_before );

$fh_r = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => "  <b>Sump</b>   Thing\n the Very Long Forum Name " ), fh_bh_ctx( $fh_closed ) );
check( 'recorded, with a notice naming the winner', '' === $fh_r['error'] && false !== strpos( $fh_r['notice'], 'Sump Thing' ), json_encode( $fh_r ) );
$fh_rec = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'the name cleaned: tags gone, spaces collapsed, never cut', 'Sump Thing the Very Long Forum Name' === $fh_rec['ranked'][0]['name'], $fh_rec['ranked'][0]['name'] );
check( 'one ranked row { name, note: "" }, one line for it', array( array( 'name' => 'Sump Thing the Very Long Forum Name', 'note' => '' ) ) === $fh_rec['ranked'] && 1 === count( $fh_rec['lines'] ) && 0 === $fh_rec['lines'][0]['rank'] );
check( 'the proof: by-hand with the how line and the link as they were at the record', array( 'method' => 'by-hand', 'how' => 'Random drawing among everyone who posted, done on the forum', 'link' => 'https://forum.test/t/123' ) === $fh_rec['proof'], json_encode( $fh_rec['proof'] ) );
check( 'counts 0 and 0 (nobody entered through the site)', array( 'people' => 0, 'entries' => 0 ) === $fh_rec['counts'] );
check( 'kind byhand, this contest, the time in UTC, who pressed kept privately', 'byhand' === $fh_rec['kind'] && $fh_cid === $fh_rec['contest'] && '2031-01-08T15:00:00Z' === $fh_rec['decided_at'] && 'Shop Owner <owner@shop.test>' === $fh_rec['by'] );
check( 'the summary names the winner', array( 'Sump Thing the Very Long Forum Name' ) === Contest_Store::summary( $fh_cid )['winners'] );

$fh_raw = Contest_Store::raw( Contest_Store::RECORD . $fh_cid );
$fh_r   = Contest_Store::run_act( $fh_cid, 'record', array( 'winner' => 'TangTamer' ), fh_bh_ctx( $fh_closed ) );
check( 'a second Record is refused by the kind, pointing to Pick another winner', false !== strpos( $fh_r['error'], 'already has a result' ) && false !== strpos( $fh_r['error'], 'Pick another winner' ) && $fh_raw === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ), $fh_r['error'] );
// Core refuses it too: a stale "closed" state (as if two presses raced) still cannot write a second record.
$fh_stale = $fh_k->act( 'record', $fh_c, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'closed' ), array( 'winner' => 'TangTamer' ), fh_bh_ctx( $fh_closed ) );
check( '… the kind would answer a record for a stale closed state', is_array( $fh_stale['record'] ?? null ) && 'TangTamer' === $fh_stale['record']['ranked'][0]['name'] );
check( '… and core\'s one-time insert refuses it', false === Contest_Store::insert_once( Contest_Store::RECORD . $fh_cid, $fh_stale['record'] ) && $fh_raw === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ) );
$fh_st_dec = $fh_st( $fh_closed );
check( 'decided: only Pick another winner, with winner and reason', 'decided' === $fh_st_dec['phase'] && array( 'pick_another' ) === fh_bh_dos( $fh_k->actions( $fh_c, $fh_st_dec, fh_bh_ctx( $fh_closed ) ) ) && array( 'winner', 'reason' ) === array_keys( $fh_k->actions( $fh_c, $fh_st_dec, fh_bh_ctx( $fh_closed ) )[0]['fields'] ) );

echo "5. Pick another winner\n";
$fh_ctx2 = fh_bh_ctx( '2031-01-09 10:00' );
$fh_r    = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => 'TangTamer', 'reason' => '' ), $fh_ctx2 );
check( 'no reason: refused, in words', 'Say why another winner is picked.' === $fh_r['error'], $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => 'TangTamer', 'reason' => '   ' ), $fh_ctx2 );
check( 'a reason of spaces only: refused', 'Say why another winner is picked.' === $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => ' ', 'reason' => 'Did not answer' ), $fh_ctx2 );
check( 'no name: refused, in words', 'Type the name of the next winner.' === $fh_r['error'], $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => 'sump thing THE very long forum name', 'reason' => 'Did not answer' ), $fh_ctx2 );
check( 'the winner already standing: refused', '' !== $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => 'TangTamer', 'reason' => 'Did not answer' ), fh_bh_ctx( '2031-01-09 10:00', 'core' ) );
check( 'not from the site by itself', '' !== $fh_r['error'] );
check( 'the record unchanged by all of those', $fh_raw === Contest_Store::raw( Contest_Store::RECORD . $fh_cid ) );

$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => ' <i>Tang</i>Tamer ', 'reason' => "  Did not answer\n in a week " ), $fh_ctx2 );
check( 'with a reason and a name: done, the notice names the new winner', '' === $fh_r['error'] && false !== strpos( $fh_r['notice'], 'TangTamer' ), json_encode( $fh_r ) );
$fh_rec2 = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'the earlier line kept, with its reason filled', 'Sump Thing the Very Long Forum Name' === $fh_rec2['lines'][0]['name'] && 'Did not answer in a week' === $fh_rec2['lines'][0]['reason'] && '2031-01-09T16:00:00Z' === $fh_rec2['lines'][0]['set_aside_at'] );
check( 'a new line and a new ranked row for the typed name', 2 === count( $fh_rec2['lines'] ) && 'TangTamer' === $fh_rec2['lines'][1]['name'] && 1 === $fh_rec2['lines'][1]['rank'] && array( 'name' => 'TangTamer', 'note' => '' ) === $fh_rec2['ranked'][1] );
check( 'the first line, the proof and the time decided otherwise untouched', $fh_rec['proof'] === $fh_rec2['proof'] && $fh_rec['decided_at'] === $fh_rec2['decided_at'] && $fh_rec['ranked'][0] === $fh_rec2['ranked'][0] );
check( 'the summary names only the new winner', array( 'TangTamer' ) === Contest_Store::summary( $fh_cid )['winners'] );
$fh_r = Contest_Store::run_act( $fh_cid, 'pick_another', array( 'winner' => 'GobyGal', 'reason' => 'Asked to pass it on' ), $fh_ctx2 );
$fh_rec3 = Contest_Store::read( Contest_Store::RECORD . $fh_cid );
check( 'a third winner later: three lines, only the last standing', '' === $fh_r['error'] && 3 === count( $fh_rec3['lines'] ) && array( 'GobyGal' ) === Contest_Store::summary( $fh_cid )['winners'] );

$fh_c2 = Contest_Store::contest( fh_add_contest( array( 'kind' => 'byhand', 'short' => 'weigh-in', 'title' => 'Weigh-in', 'settings' => array() ) ) );
$fh_r  = Contest_Store::run_act( $fh_c2['id'], 'pick_another', array( 'winner' => 'GobyGal', 'reason' => 'x' ), fh_bh_ctx( $fh_closed ) );
check( 'Pick another before any result: refused in words', '' !== $fh_r['error'] && null === Contest_Store::raw( Contest_Store::RECORD . $fh_c2['id'] ), $fh_r['error'] );
$fh_r = Contest_Store::run_act( $fh_c2['id'], 'record', array( 'winner' => 'GobyGal' ), fh_bh_ctx( $fh_open ) );
check( 'Record while still open (the screen asked first): done', '' === $fh_r['error'] && 'decided' === Contest_Store::state( $fh_c2['id'], Clock::at( $fh_open ) )['phase'] );
$fh_rc2 = Contest_Store::read( Contest_Store::RECORD . $fh_c2['id'] );
check( '… a contest without a how line or a link: the proof holds them empty', array( 'method' => 'by-hand', 'how' => '', 'link' => '' ) === $fh_rc2['proof'], json_encode( $fh_rc2['proof'] ) );

echo "6. The public view\n";
// The owner edits the how line and the link after the result: the record keeps what was true at the time.
Contest_Store::change_defs(
	function ( array $defs ) use ( $fh_cid ) {
		$defs['contests'][ $fh_cid ]['settings'] = array( 'how' => 'Changed later', 'link' => 'https://forum.test/changed' );
		return $defs;
	}
);
$fh_c    = Contest_Store::contest( $fh_cid );
$fh_v    = View::build( $fh_c, $fh_e, $fh_st( '2031-01-09 11:00' ), Clock::at( '2031-01-09 11:00' ) );
$fh_json = json_encode( $fh_v );
check( 'winners: the one standing', array( 'GobyGal' ) === $fh_v['result']['winners'] );
check( 'the public proof: only method, how and link, as recorded', array( 'method' => 'by-hand', 'how' => 'Random drawing among everyone who posted, done on the forum', 'link' => 'https://forum.test/t/123' ) === $fh_v['result']['proof'], json_encode( $fh_v['result']['proof'] ) );
check( 'the label', 'Decided by the shop (picked on the forum)' === $fh_v['result']['label'] );
check( 'no by / who / set_aside_by / e-mail / IP key at any depth', array() === array_intersect( array( 'by', 'who', 'set_aside_by', 'ip', 'ip_hash', 'email' ), fh_bh_keys( $fh_v ) ) );
check( 'nobody who pressed, no e-mail anywhere in the view', false === strpos( $fh_json, 'Shop Owner' ) && false === strpos( $fh_json, 'owner@shop.test' ) );
check( 'the lines: names, times, reasons (three, in order)', array( 'Sump Thing the Very Long Forum Name', 'TangTamer', 'GobyGal' ) === array_column( $fh_v['result']['lines'], 'name' ) && 'Did not answer in a week' === $fh_v['result']['lines'][0]['reason'] );
check( 'kind label on the contest', 'I already know the winner (picked on the forum)' === $fh_v['contest']['kind_label'] );

echo "7. facts()\n";
$fh_f = $fh_k->facts( $fh_c, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), 'open' );
check( 'open: how to enter, then when it closes', array( 'Post one photo in the thread.', 'Closes 01-07-31 9:00 PM CST.' ) === $fh_f, json_encode( $fh_f ) );
$fh_f = $fh_k->facts( $fh_c, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'upcoming' ), 'upcoming' );
check( 'upcoming: when it opens and when it closes', in_array( 'Opens 01-05-31.', $fh_f, true ) && in_array( 'Closes 01-07-31 9:00 PM CST.', $fh_f, true ), json_encode( $fh_f ) );
$fh_f = $fh_k->facts( $fh_c, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'closed' ), 'closed' );
check( 'closed: when it closed and when the winner is announced', in_array( 'Closed 01-07-31 9:00 PM CST.', $fh_f, true ) && in_array( 'Winner announced Wednesday, January 8.', $fh_f, true ), json_encode( $fh_f ) );
$fh_cx                = $fh_c;
$fh_cx['announce_on'] = '';
$fh_cx['how_to_enter'] = '';
$fh_f                 = $fh_k->facts( $fh_cx, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'closed' ), 'closed' );
check( 'no announce day and no how to enter: those lines left out, never an empty one', array( 'Closed 01-07-31 9:00 PM CST.' ) === $fh_f, json_encode( $fh_f ) );
$fh_f = $fh_k->facts( $fh_c, $fh_st( '2031-01-09 11:00' ), 'decided' );
check( 'decided: no "winner announced" promise any more', ! in_array( 'Winner announced Wednesday, January 8.', $fh_f, true ) );

echo "8. The record under the reveal\n";
$fh_vx                       = $fh_v;
$fh_vx['result']['winners']  = array( '<b>BoldBo</b> & Co' );
$fh_vx['result']['lines'][2]['name'] = '<b>BoldBo</b> & Co';
$fh_vx['result']['proof']['how'] = 'Drawn <live> & checked';
$fh_html = $fh_k->record_html( $fh_c, $fh_vx );
check( 'names escaped once, never markup', false !== strpos( $fh_html, '&lt;b&gt;BoldBo&lt;/b&gt; &amp; Co' ) && false === strpos( $fh_html, '<b>BoldBo' ) && false === strpos( $fh_html, '&amp;lt;' ) );
check( 'the how line shown, escaped', false !== strpos( $fh_html, 'Drawn &lt;live&gt; &amp; checked' ) );
check( 'the forum link shown as a link that opens the forum', false !== strpos( $fh_html, 'href="https://forum.test/t/123"' ) && false !== strpos( $fh_html, 'rel="nofollow noopener"' ) );
check( 'the reasons shown', false !== strpos( $fh_html, 'Did not answer in a week' ) );
check( 'nobody who pressed', false === strpos( $fh_html, 'Shop Owner' ) );
$fh_vx['result']['proof']['link'] = 'javascript:alert(1)';
$fh_html = $fh_k->record_html( $fh_c, $fh_vx );
check( 'a link that is not a web address is never printed', false === strpos( $fh_html, 'javascript' ) && false === strpos( $fh_html, 'href=' ) );
$fh_vx['result']['proof'] = array( 'method' => 'by-hand', 'how' => '', 'link' => '' );
$fh_html = $fh_k->record_html( $fh_c, $fh_vx );
check( 'no how line and no link: no empty paragraph', false === strpos( $fh_html, 'fhe-record__proof' ) );
check( 'no result: nothing', '' === $fh_k->record_html( $fh_c, array( 'result' => null ) ) );

echo "9. Forum text\n";
$fh_urls = array( 'contest' => 'https://shop.test/giveaways/winter-fun/photo/', 'watch' => 'https://shop.test/giveaways/winter-fun/photo/#watch', 'event' => 'https://shop.test/giveaways/winter-fun/', 'check_page' => '' );
$fh_t    = $fh_k->forum_text( $fh_c, $fh_v, $fh_urls, 'result' );
check(
	'result: title and prize, the winner, each one set aside and why (owner walk), how, the page link (in that order)',
	"Photo — A test prize\nWinner: GobyGal\nSet aside: Sump Thing the Very Long Forum Name (Did not answer in a week)\nSet aside: TangTamer (Asked to pass it on)\nHow the winner was picked: Random drawing among everyone who posted, done on the forum\nhttps://shop.test/giveaways/winter-fun/photo/" === $fh_t,
	$fh_t
);
check( '… no e-mail, nobody who pressed', false === strpos( $fh_t, '@' ) && false === strpos( $fh_t, 'Shop Owner' ) );
$fh_vo = View::build( $fh_c2, $fh_e, array( 'input' => array(), 'commit' => null, 'record' => null, 'phase' => 'open' ), Clock::at( $fh_open ) );
$fh_t  = $fh_k->forum_text( $fh_c2, $fh_vo, $fh_urls, 'opening' );
check( 'opening: how to enter, when it closes, the page link', false !== strpos( $fh_t, 'Post one photo in the thread.' ) && false !== strpos( $fh_t, 'Closes 01-07-31 9:00 PM CST.' ) && false !== strpos( $fh_t, 'https://shop.test/giveaways/winter-fun/photo/' ), $fh_t );
$fh_vn = $fh_v;
$fh_vn['result']['proof']['how'] = '';
$fh_t  = $fh_k->forum_text( $fh_c, $fh_vn, $fh_urls, 'result' );
check( 'result without a how line: that line left out', false === strpos( $fh_t, 'How the winner was picked' ) && false !== strpos( $fh_t, 'Winner: GobyGal' ) );

fh_finish();
