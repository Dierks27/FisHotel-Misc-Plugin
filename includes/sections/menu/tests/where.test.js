/**
 * One FisHotel menu — the "Where is it?" ranking in the browser
 * (assets/menu.js) ranks the same word list the same way as PHP
 * (class-where.php). No browser, no WordPress:
 *
 *   node includes/sections/menu/tests/where.test.js
 *
 * The word list is tests/fixtures/where-rows.json, written by
 * `php includes/sections/menu/tests/where-test.php --write-fixture`
 * (the PHP test fails while the fixture is out of date).
 */
'use strict';

const fs = require('fs');
const path = require('path');

let checks = 0;
let failures = 0;
function check(label, cond, detail) {
	checks++;
	if (cond) {
		console.log('  ok   ' + label);
		return;
	}
	failures++;
	console.log('  FAIL ' + label + (detail ? '\n       ' + detail : ''));
}
function done() {
	console.log('\n' + (failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed'));
	process.exit(failures ? 1 : 0);
}

const file = path.join(__dirname, '..', 'assets', 'menu.js');
if (!fs.existsSync(file)) {
	check('assets/menu.js exists', false, 'not written yet');
	done();
}
const W = require(file);
const rows = JSON.parse(fs.readFileSync(path.join(__dirname, 'fixtures', 'where-rows.json'), 'utf8'));
const cases = JSON.parse(fs.readFileSync(path.join(__dirname, 'fixtures', 'rank-cases.json'), 'utf8'));
const find = (q, list) => W.find(list || rows, q, 6).map((r) => r.l);

console.log('The ranking');
const toy = [
	{ l: 'Word contains', w: ['xxholidayxx'] },
	{ l: 'Word start', w: ['holidays'] },
	{ l: 'Label has holiday inside', w: ['nothing'] },
	{ l: 'Exact word', w: ['holiday'] },
	{ l: 'Holiday at the start', w: ['nothing'] },
	{ l: 'Exact word too', w: ['holiday'] },
];
check('same order as PHP: name start, exact word, name contains, word start, word contains; ties in list order',
	JSON.stringify(find('holiday', toy)) === JSON.stringify(['Holiday at the start', 'Exact word', 'Exact word too', 'Label has holiday inside', 'Word start', 'Word contains']),
	find('holiday', toy).join(' | '));
check('fewer than 2 letters: nothing', find('h').length === 0 && find(' ').length === 0 && find('').length === 0);
check('at most 6 results', find('ship').length === 6);
check('capitals, spaces and arrows do not matter',
	JSON.stringify(find('shiptracker settings letters')) === JSON.stringify(find('  ShipTracker > Settings → Letters ')) && find('ShipTracker › Settings › Letters')[0] === 'ShipTracker settings > Letters');
check('a word nobody uses: nothing', find('zzqq').length === 0);
for (const c of cases) {
	const got = find(c.q).slice(0, c.top.length);
	check('"' + c.q + '" → ' + c.top.join(' · '), JSON.stringify(got) === JSON.stringify(c.top), got.join(' · '));
}

console.log('\nThe list is shown safely');
check('a name is written as text, never as HTML', W.escape('<img src=x onerror=1> & "q"') === '&lt;img src=x onerror=1&gt; &amp; &quot;q&quot;');
const html = typeof W.resultHtml === 'function' ? W.resultHtml({ u: 'https://x.test/wp-admin/admin.php?page=a" onmouseover="alert(1)', l: '<img src=x onerror=1>', p: '<b>p</b>' }, true) : '';
check('a result link: its address, name and place are all written as text (a " in an address cannot add an attribute)',
	html === '<a class="fh-r is-picked" href="https://x.test/wp-admin/admin.php?page=a&quot; onmouseover=&quot;alert(1)"><b>&lt;img src=x onerror=1&gt;</b><small>&lt;b&gt;p&lt;/b&gt;</small></a>', html);

done();
