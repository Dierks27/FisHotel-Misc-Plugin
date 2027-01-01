/**
 * The app's two overview screens in js/app.js — Today and Board.
 *
 * The script is loaded into a small stand-in page (a document that can
 * make elements, a fetch that answers as the test says, an address whose
 * #hash the test moves) and driven:
 *
 *   - the home screen has two big buttons, Today and Board, near the top,
 *     when the state offers them (and none when it does not);
 *   - one tap opens the screen: ONE POST to admin-ajax.php with the app's
 *     header and the screen's action, nothing in the address;
 *   - Today draws the blocks in the order the server sent them (Pull
 *     today, the ship-day line, the headings and their lines, the dates,
 *     "Further out"); a line opens its link only when it is an address of
 *     this site;
 *   - Board draws the counts row, an Area filter, the systems and their
 *     tank cards — each card one tap to the app's own tank screen — with
 *     the badges as the server named them; the filter hides the other areas
 *     without asking the server again;
 *   - every value is drawn as text: markup in a fish's or a person's name
 *     is shown, never run;
 *   - Refresh asks again (fresh=1); Back goes home; with no connection the
 *     screen says so and offers Retry; a screen the state does not offer is
 *     never opened.
 *
 * Run from the plugin root:
 *   node includes/sections/shop-app/tests/screens.test.js
 *
 * @package FisHotel\Misc\Sections\Shop_App
 */

'use strict';

const path = require('path');
const nodeCrypto = require('crypto');

const FILE = path.join(__dirname, '..', 'js', 'app.js');
const SCANNER = path.join(__dirname, '..', 'js', 'scanner.js');
const SITE = 'https://shop.example.test';
const AJAX = SITE + '/wp-admin/admin-ajax.php';

let failures = 0;
let checks = 0;
function check(label, condition, detail) {
	checks++;
	if (condition) {
		console.log('  ok   ' + label);
		return;
	}
	failures++;
	console.log('  FAIL ' + label + (detail !== undefined ? '\n       ' + (typeof detail === 'string' ? detail : JSON.stringify(detail)) : ''));
}

/* A stand-in page. */
function makeDocument() {
	const doc = {
		hidden: false,
		listeners: {},
		byId: {},
		createElement(tag) {
			const node = {
				tag: tag,
				children: [],
				parentNode: null,
				attrs: {},
				listeners: {},
				style: {},
				className: '',
				textContent: '',
				hidden: false,
				disabled: false,
				value: '',
				classes: new Set(),
				setAttribute(k, v) { this.attrs[k] = String(v); if (k === 'id') { doc.byId[v] = this; } },
				getAttribute(k) { return Object.prototype.hasOwnProperty.call(this.attrs, k) ? this.attrs[k] : null; },
				removeAttribute(k) { delete this.attrs[k]; },
				addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); },
				removeEventListener() {},
				appendChild(child) { if (child.parentNode) { child.parentNode.removeChild(child); } child.parentNode = this; this.children.push(child); return child; },
				scrollIntoView() { doc.scrolled.push(this.attrs.id || ''); },
				insertBefore(child, ref) { child.parentNode = this; if (!ref) { this.children.push(child); return child; } const i = this.children.indexOf(ref); this.children.splice(i < 0 ? 0 : i, 0, child); return child; },
				removeChild(child) { this.children = this.children.filter((c) => c !== child); child.parentNode = null; return child; },
				get firstChild() { return this.children[0] || null; },
				get nextSibling() { const p = this.parentNode; return p ? (p.children[p.children.indexOf(this) + 1] || null) : null; },
				get isConnected() { let n = this; while (n) { if (n === doc.body) { return true; } n = n.parentNode; } return false; }
			};
			node.classList = {
				add(c) { node.classes.add(c); },
				remove(c) { node.classes.delete(c); },
				toggle(c, on) { if (on === undefined ? !node.classes.has(c) : on) { node.classes.add(c); } else { node.classes.delete(c); } },
				contains(c) { return node.classes.has(c) || node.className.split(' ').indexOf(c) !== -1; }
			};
			// innerHTML is never to be used: a stand-in that remembers it was.
			Object.defineProperty(node, 'innerHTML', { set(v) { doc.html.push(String(v)); }, get() { return ''; } });
			return node;
		},
		createTextNode(text) { return { tag: '#text', textContent: String(text), children: [], parentNode: null, classes: new Set(), className: '' }; },
		addEventListener(type, fn) { (this.listeners[type] = this.listeners[type] || []).push(fn); },
		removeEventListener() {},
		getElementById(id) { return this.byId[id] || null; },
		dispatchEvent() { return true; },
		html: [],
		scrolled: []
	};
	doc.body = doc.createElement('body');
	doc.head = doc.createElement('head');
	return doc;
}

function has(node, cls) {
	return (node.className || '').split(' ').indexOf(cls) !== -1 || (node.classes && node.classes.has(cls));
}
function findAll(node, cls, out) {
	out = out || [];
	(node.children || []).forEach((child) => {
		if (child.tag !== '#text' && has(child, cls)) {
			out.push(child);
		}
		findAll(child, cls, out);
	});
	return out;
}
function find(node, cls) {
	return findAll(node, cls)[0] || null;
}
function text(node) {
	return (node.textContent || '') + (node.children || []).map(text).join('');
}
function visible(node) {
	let n = node;
	while (n) {
		if (n.hidden) {
			return false;
		}
		n = n.parentNode;
	}
	return true;
}
function click(node) {
	(node.listeners.click || []).forEach((fn) => fn({ preventDefault() {}, stopPropagation() {} }));
}
function tags(node, tag, out) {
	out = out || [];
	(node.children || []).forEach((child) => {
		if (child.tag === tag) {
			out.push(child);
		}
		tags(child, tag, out);
	});
	return out;
}
function reply(status, body) {
	const res = {
		status: status,
		body: typeof body === 'string' ? body : JSON.stringify(body),
		clone() { return res; },
		text() { return Promise.resolve(res.body); },
		json() { return new Promise((resolve) => resolve(JSON.parse(res.body))); }
	};
	return res;
}
async function settle() {
	for (let i = 0; i < 12; i++) {
		await new Promise((resolve) => setImmediate(resolve));
	}
}

const URLS = {
	app: SITE + '/?fh_shop_app=1', state: SITE + '/?fh_shop_app=state', unlock: SITE + '/?fh_shop_app=unlock', lock: SITE + '/?fh_shop_app=lock',
	sw: SITE + '/?fh_shop_app=sw', swScope: SITE + '/?fh_shop_app=', label: SITE + '/?fh_front_desk=1', ajax: AJAX, admin: SITE + '/wp-admin/'
};
const I18N = {
	noFrontDesk: 'There are no tank screens to open.',
	title: 'FisHotel Shop', lock: 'Lock', back: 'Back', pickBuilding: 'Pick a building', scan: 'Scan a tank', empty: 'empty', tankCount: '%d tanks',
	today: 'Today', board: 'Board', refresh: 'Refresh', home: 'Home', allAreas: 'All', loading: 'Loading…', screenOff: 'This screen is not switched on.',
	pullToday: 'Pull today', openList: 'Open the list', offline: 'No connection.', retry: 'Retry', error: 'Something went wrong. Try again.'
};
const APP = { mode: 'app', urls: URLS, header: 'X-FH-Shop-App', labelVar: 'fh_front_desk', i18n: I18N, screens: { today: 'fishotel_shopapp_today', board: 'fishotel_shopapp_board' } };
const SESSION = { person: 'Sam', account: 'aaaa', started: 1800000000, expires: 1800007200, now: 1800000000, mode: 'last_use', length: 7200 };
const HOME = [{ label: 'Clean Room', buildings: [{ label: 'Clean Room 1', status: 'active', inQt: 0, tanks: [{ number: 121, size: '20G', empty: false, count: 2 }] }] }];
const LIVE = { ok: true, https: true, enrolled: true, hasPeople: true, pinLength: 4, lockout: { locked: false, seconds: 0 }, device: { name: 'Shop tablet' }, session: SESSION, frontDesk: { available: true }, wpLogin: null, home: HOME, links: [], screens: [{ key: 'today', label: 'Today' }, { key: 'board', label: 'Board' }] };

const EVIL = '<img src=x onerror=alert(1)>';
const TODAY = {
	ok: true, screen: 'today', shopFloor: true, fresh: 'Cached 2 min ago',
	items: [
		{ kind: 'pull', title: 'Pull today', text: '8 fish from 3 tanks for 3 boxes', left: '6 not shipped yet', unknown: '1 fish has no known tank', done: false, link: { url: SITE + '/?fh_front_desk=1&list=1', app: true } },
		{ kind: 'header', text: 'Today, Wed Dec 9 — ship day for Thu Dec 10 delivery · 2 orders · 7 fish', shipDay: true },
		{ kind: 'group', group: 'fish-room', title: 'Fish room', lines: [
			{ key: 'clean-room-todo', text: 'Tanks: 3 things to do', detail: '1 copper warning', tone: 'todo', link: { url: SITE + '/?fh_front_desk=1&list=1', app: true }, links: [] },
			{ key: 'clean-room-pastdue-41', text: 'Action needed: ' + EVIL + ', tank 521', detail: 'Move the fish.', tone: 'bad', link: { url: SITE + '/?fh_front_desk=1&tank=521', app: true }, links: [] },
			{ key: 'clean-room-pastdue-record', text: 'Action needed: 2 groups have no Finished QT day', detail: '', tone: 'bad', link: null, links: [] },
			{ key: 'bad-link', text: 'A line pointing away', detail: '', tone: '', link: { url: 'https://elsewhere.example/x', app: false }, links: [] },
			{ key: 'script-link', text: 'A line with a script address', detail: '', tone: '', link: { url: 'javascript:alert(1)', app: false }, links: [] }
		] },
		{ kind: 'date', date: '2026-12-10', title: 'Deliver Thursday, Dec 10', sub: 'Ship Wednesday, Dec 9', shipsToday: true, chips: [{ key: 'orders', label: 'Orders', n: 2, tone: '' }, { key: 'fish', label: 'Fish', n: 7, tone: '' }, { key: 'holds', label: 'Holds', n: 0, tone: 'hold' }], attention: [], orders: [] },
		{ kind: 'more', text: 'Further out: Mon Dec 14 · 4 orders' }
	]
};
const BOARD = {
	ok: true, screen: 'board', date: '12-09-26', listUrl: SITE + '/?fh_front_desk=1&list=1',
	counts: [
		{ key: 'todo', n: null, label: '3 things to do', tone: 'warn', open: 'list' },
		{ key: 'in_qt', n: 2, label: 'groups in QT', tone: '' },
		{ key: 'ready', n: 1, label: 'group ready', tone: 'ready' },
		{ key: 'live', n: 9, label: 'fish alive', tone: '' }
	],
	filters: [{ key: 'clean', label: 'Clean Room' }, { key: 'spa', label: 'Spa' }, { key: 'temp', label: 'Temporary' }],
	legend: [{ key: 'in_qt', label: 'in QT', help: 'In QT (quarantine)…' }],
	areas: [
		{ key: 'clean', label: 'Clean Room', systems: [{ label: 'Clean Room 1', meta: '120 gal system', fast: '', tanks: [
			{ number: 121, name: '', size: '20G', empty: false, offline: false, pastDue: false, temp: false, todo: 'to do: 1 of 2 left', url: SITE + '/?fh_front_desk=1&tank=121', lines: [
				{ species: 'Invented Ready Angel', size: '2-3"', qty: 4, day: 'day 40', badge: 'ready', badgeLabel: 'ready', second: 'on invoice (unpaid)', action: '', unrecorded: '' }
			] },
			{ number: 122, name: '', size: '20G', empty: true, offline: false, pastDue: false, temp: false, todo: '', url: SITE + '/?fh_front_desk=1&tank=122', lines: [] }
		] }] },
		{ key: 'spa', label: 'Spa', systems: [{ label: 'Spa 5', meta: '200 gal system', fast: '', tanks: [
			{ number: 521, name: '', size: '40G', empty: false, offline: false, pastDue: true, temp: false, todo: '', url: SITE + '/?fh_front_desk=1&tank=521', lines: [
				{ species: EVIL, size: '', qty: 2, day: 'day 21', badge: 'in_qt', badgeLabel: 'in QT', second: '', action: 'action needed', unrecorded: '' }
			] }
		] }] }
	]
};

function boot(opts) {
	opts = opts || {};
	const doc = makeDocument();
	const app = doc.createElement('div');
	app.setAttribute('id', 'fh-sa-app');
	doc.body.appendChild(app);
	const page = { doc: doc, app: app, calls: [], listeners: {}, went: [], answer: opts.answer };
	let hash = opts.hash || '';
	const location = {
		protocol: 'https:',
		host: 'shop.example.test',
		origin: SITE,
		search: '',
		reload() {},
		replace(url) { page.went.push(url); },
		get href() { return page.went[page.went.length - 1] || SITE + '/?fh_shop_app=1' + hash; },
		set href(url) { page.went.push(url); },
		get hash() { return hash; },
		set hash(v) {
			v = String(v);
			hash = v === '' ? '' : (v.charAt(0) === '#' ? v : '#' + v);
			(page.listeners.hashchange || []).forEach((fn) => fn({}));
		}
	};
	const win = {
		fhShopApp: APP,
		document: doc,
		location: location,
		isSecureContext: true,
		navigator: {},
		crypto: nodeCrypto.webcrypto,
		AbortController: AbortController,
		CustomEvent: class { constructor(type, init) { this.type = type; this.detail = init && init.detail; } },
		fetch(url, init) {
			page.calls.push({ url: url, init: init || {} });
			return page.answer(url, init || {});
		},
		setTimeout(fn) { fn(); return 1; },
		clearTimeout() {},
		setInterval() { return 0; },
		clearInterval() {},
		addEventListener(type, fn) { (page.listeners[type] = page.listeners[type] || []).push(fn); },
		removeEventListener() {},
		scrollTo() {}
	};
	global.window = win;
	global.document = doc;
	delete require.cache[require.resolve(SCANNER)];
	win.fhShopScanner = require(SCANNER);
	delete require.cache[require.resolve(FILE)];
	require(FILE);
	page.win = win;
	page.location = location;
	return page;
}

function server(state, screens) {
	return (url, init) => {
		if (url === URLS.state) {
			return Promise.resolve(reply(200, state));
		}
		if (url === AJAX) {
			const body = String(init.body || '');
			if (body.indexOf('action=fishotel_shopapp_today') !== -1 && screens.today) {
				return screens.today === 'offline' ? Promise.reject(new TypeError('Failed to fetch')) : Promise.resolve(reply(200, { success: true, data: screens.today }));
			}
			if (body.indexOf('action=fishotel_shopapp_board') !== -1 && screens.board) {
				return Promise.resolve(reply(200, { success: true, data: screens.board }));
			}
			return Promise.resolve(reply(400, '0'));
		}
		return Promise.resolve(reply(400, '0'));
	};
}

(async () => {
	console.log('1. Home: two big buttons, near the top');
	let page = boot({ answer: server(LIVE, { today: TODAY, board: BOARD }) });
	await settle();
	const buttons = () => findAll(page.app, 'fh-sa-screens__btn');
	check('Today and Board, in that order', buttons().map(text).join() === 'Today,Board', buttons().map(text));
	const kids = page.app.children;
	const at = kids.indexOf(find(page.app, 'fh-sa-screens'));
	check('… right under Scan a tank, above "Pick a building"', at > kids.indexOf(find(page.app, 'fh-sa-btn--scan')) && at < kids.indexOf(findAll(page.app, 'fh-sa-h')[0]));
	check('… nothing asked of the server for them yet', page.calls.filter((c) => c.url === AJAX).length === 0);

	let off = boot({ answer: server(Object.assign({}, LIVE, { screens: [{ key: 'board', label: 'Board' }] }), { board: BOARD }) });
	await settle();
	check('a screen the state does not offer has no button (Today\'s section switched off)', findAll(off.app, 'fh-sa-screens__btn').map(text).join() === 'Board');
	off = boot({ answer: server(Object.assign({}, LIVE, { screens: [] }), {}) });
	await settle();
	check('none offered: no row at all', find(off.app, 'fh-sa-screens') === null);
	off = boot({ answer: server(Object.assign({}, LIVE, { screens: [{ key: 'board', label: 'Board' }] }), { today: TODAY }), hash: '#today' });
	await settle();
	check('an address that asks for a screen that is not offered: home, and the server is not asked', find(off.app, 'fh-sa-who__name') !== null && off.calls.filter((c) => c.url === AJAX).length === 0);

	off = boot({ answer: server(Object.assign({}, LIVE, { frontDesk: { available: false, reason: 'The Systems section is switched off.' }, home: null, screens: [{ key: 'today', label: 'Today' }] }), { today: TODAY }) });
	await settle();
	check('the Systems section switched off: no tanks to pick, but Today is still one tap away', /no tank screens/.test(text(off.app)) && findAll(off.app, 'fh-sa-screens__btn').map(text).join() === 'Today');

	console.log('\n2. Today');
	click(buttons()[0]);
	await settle();
	const asked = page.calls.filter((c) => c.url === AJAX);
	check('one tap: ONE POST to admin-ajax.php with the app\'s header, the action, nothing in the address', asked.length === 1 && asked[0].init.method === 'POST' && asked[0].init.headers['X-FH-Shop-App'] === '1' && asked[0].init.body === 'action=fishotel_shopapp_today' && asked[0].url === AJAX);
	check('the address says #today (Back on the phone goes home)', page.location.hash === '#today');
	const scr = find(page.app, 'fh-sa-screen');
	check('the screen is drawn, with its title', scr !== null && text(find(scr, 'fh-sa-screen__title')) === 'Today');
	const order = findAll(scr, 'fh-sa-block').map((b) => b.attrs['data-kind']);
	check('the blocks in the order sent: Pull today, the ship-day line, Fish room, the date, Further out', order.join() === 'pull,header,group,date,more', order);
	const pull = find(scr, 'fh-sa-pull');
	check('Pull today: its title, count, still to pull, no known tank', /Pull today/.test(text(pull)) && /8 fish from 3 tanks for 3 boxes/.test(text(pull)) && /6 not shipped yet/.test(text(pull)) && /1 fish has no known tank/.test(text(pull)));
	check('… one button, to the app\'s day\'s list', tags(pull, 'a').length === 1 && tags(pull, 'a')[0].attrs.href === SITE + '/?fh_front_desk=1&list=1' && /Open the list/.test(text(tags(pull, 'a')[0])));
	check('the ship-day line, marked as a ship day', has(find(scr, 'fh-sa-headline'), 'is-ship-day') && /ship day for Thu Dec 10/.test(text(find(scr, 'fh-sa-headline'))));
	check('how fresh it is, and a Refresh button', /Cached 2 min ago/.test(text(scr)) && find(scr, 'fh-sa-refresh') !== null);
	const lines = findAll(scr, 'fh-sa-line');
	check('the Fish room heading and its five lines', /Fish room/.test(text(find(scr, 'fh-sa-linehead'))) && lines.length === 5);
	check('"Tanks: 3 things to do" opens the day\'s list; its detail under it', tags(lines[0], 'a')[0].attrs.href === SITE + '/?fh_front_desk=1&list=1' && /1 copper warning/.test(text(lines[0])) && has(lines[0], 'is-todo'));
	check('"Action needed" opens tank 521, in red', tags(lines[1], 'a')[0].attrs.href === SITE + '/?fh_front_desk=1&tank=521' && has(lines[1], 'is-bad'));
	check('a line with no link is plain words', tags(lines[2], 'a').length === 0 && /no Finished QT day/.test(text(lines[2])));
	check('a link to another site, or a script address, is never drawn as a link', tags(lines[3], 'a').length === 0 && tags(lines[4], 'a').length === 0 && /pointing away/.test(text(lines[3])));
	const date = find(scr, 'fh-sa-date');
	check('the date: its title, "ships today", the ship day and the counts', /Deliver Thursday, Dec 10/.test(text(date)) && /ships today/.test(text(date)) && /Ship Wednesday, Dec 9/.test(text(date)) && findAll(date, 'fh-sa-chip').map(text).join('|') === '2 Orders|7 Fish|0 Holds');
	check('… a warning chip at 0 is greyed, as on the page', has(findAll(date, 'fh-sa-chip')[2], 'is-zero'));
	check('"Further out"', /Further out: Mon Dec 14 · 4 orders/.test(text(find(scr, 'fh-sa-more'))));
	check('markup in a value is shown as text, never run: no element made from it, no innerHTML', text(scr).indexOf(EVIL) !== -1 && tags(scr, 'img').length === 0 && page.doc.html.length === 0);

	click(find(scr, 'fh-sa-refresh'));
	await settle();
	const again = page.calls.filter((c) => c.url === AJAX);
	check('Refresh asks again, saying so (fresh=1)', again.length === 2 && again[1].init.body === 'action=fishotel_shopapp_today&fresh=1');
	click(find(page.app, 'fh-sa-screen__back'));
	await settle();
	check('Back: home again (the address without #today)', page.location.hash === '' && find(page.app, 'fh-sa-screens') !== null && find(page.app, 'fh-sa-screen') === null);

	console.log('\n3. Board');
	click(buttons()[1]);
	await settle();
	const bd = find(page.app, 'fh-sa-screen');
	check('one POST for the Board, with the header', page.calls.filter((c) => c.url === AJAX).pop().init.body === 'action=fishotel_shopapp_board' && page.location.hash === '#board');
	check('its title and the day', text(find(bd, 'fh-sa-screen__title')) === 'Board' && /12-09-26/.test(text(bd)));
	const counts = findAll(bd, 'fh-sa-count');
	check('the counts row, in the order sent', counts.map(text).join('|') === '3 things to do|2 groups in QT|1 group ready|9 fish alive', counts.map(text));
	check('… "things to do" opens the day\'s list', tags(counts[0], 'a').length === 1 || counts[0].tag === 'a');
	const cards = findAll(bd, 'fh-sa-tankcard');
	check('every tank card, in the order sent (121, 122, 521)', cards.map((c) => text(find(c, 'fh-sa-tankcard__number'))).join() === '121,122,521');
	check('each card is one tap to the app\'s tank screen', cards.every((c) => c.tag === 'a') && cards.map((c) => c.attrs.href).join() === [121, 122, 521].map((n) => SITE + '/?fh_front_desk=1&tank=' + n).join());
	const line = find(cards[0], 'fh-sa-fish');
	check('a line: fish, size, count, day, the badge as the server named it, and the second tag', /Invented Ready Angel/.test(text(line)) && /2-3"/.test(text(line)) && /× 4/.test(text(line)) && /day 40/.test(text(line)) && has(find(line, 'fh-sa-badge'), 'fh-sa-badge--ready') && text(find(line, 'fh-sa-badge')) === 'ready' && /on invoice \(unpaid\)/.test(text(line)));
	check('an empty tank says "empty"', /empty/.test(text(cards[1])));
	check('a tank past due: marked, with ACTION NEEDED', has(cards[2], 'is-pastdue') && /action needed/.test(text(cards[2])));
	check('markup in a fish\'s name is shown as text, never run', text(cards[2]).indexOf(EVIL) !== -1 && tags(bd, 'img').length === 0 && page.doc.html.length === 0);
	const pills = findAll(bd, 'fh-sa-area-pill');
	check('the Area filter: All, then the Board\'s areas', pills.map(text).join() === 'All,Clean Room,Spa,Temporary');
	const asks = page.calls.length;
	click(pills[2]);
	check('Spa: only the Spa\'s systems are shown — without asking the server again', findAll(bd, 'fh-sa-boardarea').filter(visible).map((a) => a.attrs['data-area']).join() === 'spa' && page.calls.length === asks);
	click(pills[0]);
	check('All: every area again', findAll(bd, 'fh-sa-boardarea').filter(visible).length === 2);

	console.log('\n3b. The Board at one building (0.46.45: a building\'s line on Today)');
	const H = global.window.fhShopAppHelpers;
	check('the address: #board-b6 is the Board, at b6; the plain ones as before', H.screenFromHash('#board-b6') === 'board' && H.systemFromHash('#board-b6') === 'b6' && H.screenFromHash('#board') === 'board' && H.systemFromHash('#board') === '' && H.screenFromHash('#today') === 'today');
	check('… anything else is no screen', ['#today-b6', '#board-', '#board-b0', '#board-x1', '#board-b6x', '#board-b6/../', '#boards'].every((h) => H.screenFromHash(h) === '' && H.systemFromHash(h) === ''));
	const KEYED = JSON.parse(JSON.stringify(BOARD));
	KEYED.areas[0].systems[0].key = 'b1';
	KEYED.areas[1].systems[0].key = 'b6';
	const LATE = Object.assign({}, TODAY, { items: [{ kind: 'group', group: 'fish-room', title: 'Fish room', lines: [
		{ key: 'clean-room-pastdue-b6-finish', text: 'Building 600 is due to be moved to the Clean Room (since 12-08-26)', detail: '', tone: 'bad', link: { url: URLS.app + '#board-b6', app: true }, links: [] }
	] }] });
	page = boot({ answer: server(LIVE, { today: LATE, board: KEYED }), hash: '#today' });
	await settle();
	const lateLine = tags(find(page.app, 'fh-sa-line'), 'a')[0];
	check('the building\'s line is a link to the Board at that building', !!lateLine && lateLine.attrs.href === URLS.app + '#board-b6');
	page.location.hash = '#board-b6';
	await settle();
	check('… it opens the Board and goes to that building', text(find(page.app, 'fh-sa-screen__title')) === 'Board' && page.doc.scrolled.join() === 'fh-sa-system-b6', page.doc.scrolled);
	page = boot({ answer: server(LIVE, { board: KEYED }), hash: '#board' });
	await settle();
	check('the plain Board starts at its top', findAll(page.app, 'fh-sa-system').length === 2 && page.doc.scrolled.length === 0);
	page = boot({ answer: server(LIVE, { board: KEYED }), hash: '#board-b99' });
	await settle();
	check('a building that is not there: the Board, from its top', find(page.app, 'fh-sa-board') !== null && page.doc.scrolled.length === 0);

	console.log('\n4. No connection');
	page = boot({ answer: server(LIVE, { today: 'offline', board: BOARD }), hash: '#today' });
	await settle();
	check('opened at #today with no connection: it says so and offers Retry', /No connection\./.test(text(page.app)) && findAll(page.app, 'fh-sa-btn').some((b) => text(b) === 'Retry'));
	check('… and the way home is still there', find(page.app, 'fh-sa-screen__back') !== null);

	console.log('\n5. The session ends');
	page = boot({ answer: server(Object.assign({}, LIVE, { session: null }), { today: TODAY }), hash: '#today' });
	await settle();
	check('nobody unlocked: the keypad, never the screen, and the server is not asked for it', find(page.app, 'fh-sa-screen') === null && page.calls.filter((c) => c.url === AJAX).length === 0);

	console.log('\n6. A WordPress login on a device that is not set up');
	page = boot({ answer: server({ ok: true, https: true, enrolled: false, session: null, frontDesk: { available: true }, wpLogin: { name: 'Olive Owner', logoutUrl: SITE + '/wp-login.php?action=logout', canManage: true }, screens: [{ key: 'today', label: 'Today' }, { key: 'board', label: 'Board' }] }, { today: Object.assign({}, TODAY, { shopFloor: false }) }) });
	await settle();
	check('the "not set up" screen offers Today and Board to that login', findAll(page.app, 'fh-sa-screens__btn').map(text).join() === 'Today,Board');
	click(findAll(page.app, 'fh-sa-screens__btn')[0]);
	await settle();
	check('… and Today opens', find(page.app, 'fh-sa-screen') !== null && /Pull today/.test(text(page.app)));

	console.log('\n7. Today for a WordPress login: the orders as the page lists them, and each date\'s links');
	const OWNER_TODAY = Object.assign({}, TODAY, { shopFloor: false, items: [
		{ kind: 'date', date: '2026-12-10', title: 'Deliver Thursday, Dec 10', sub: 'Ship Wednesday, Dec 9', shipsToday: true, chips: [], attention: [],
			orders: [
				{ number: '1301', sources: ['1201', '1202'], combined: true, customer: 'Invented Box Person', place: 'Inventedville, ZZ', status: 'Fulfillment', fish: 1, dry: 0, weather: null, invoice: null, tracking: null, note: false, link: null },
				{ number: '1302', sources: [], combined: true, customer: 'Invented Other Person', place: '', status: 'Fulfillment', fish: 3, dry: 0, weather: null, invoice: null, tracking: null, note: false, link: null }
			],
			links: [{ text: 'Weather overview for this date', url: SITE + '/wp-admin/admin.php?page=fishotel-misc-weather&date=2026-12-10' }, { text: 'Away', url: 'https://elsewhere.example/x' }] }
	] });
	page = boot({ answer: server({ ok: true, https: true, enrolled: false, session: null, frontDesk: { available: true }, wpLogin: { name: 'Olive Owner', logoutUrl: SITE + '/wp-login.php?action=logout', canManage: true }, screens: [{ key: 'today', label: 'Today' }] }, { today: OWNER_TODAY }), hash: '#today' });
	await settle();
	const owned = findAll(page.app, 'fh-sa-order');
	check('a combined box names its source orders, as the page does ("combined: #1201, #1202")', owned.length === 2 && /combined: #1201, #1202/.test(text(owned[0])), owned.map(text));
	check('… and says so when it has none left ("combined box — no live source orders")', /combined box — no live source orders/.test(text(owned[1])));
	check('"1 fish" and "3 fish" through the app\'s words', /^1 fish/.test(text(find(owned[0], 'fh-sa-order__facts'))) && /^3 fish/.test(text(find(owned[1], 'fh-sa-order__facts'))));
	const dlinks = tags(find(page.app, 'fh-sa-date'), 'a').filter((a) => /Weather overview|Away/.test(text(a)));
	check('the date\'s links: Weather overview for this date (this site), never one that points away', dlinks.length === 1 && dlinks[0].attrs.href === SITE + '/wp-admin/admin.php?page=fishotel-misc-weather&date=2026-12-10', dlinks.map((a) => a.attrs.href));
	const src = require('fs').readFileSync(FILE, 'utf8');
	check('no word of the screen outside the app\'s word list ("fish" goes through t())', src.indexOf("'fish' : 'fish'") === -1);

	console.log('\n8. With a PIN: the full Today for everybody; links only as the server sends them');
	const FULL_ITEMS = [
		{ kind: 'header', text: 'Today, Wed Dec 9 — ship day', shipDay: true },
		{ kind: 'group', group: 'customers', title: 'Customers', lines: [
			{ key: 'invoices-relist', text: 'Invoices: 1 cancelled — say whether its fish go back on sale', detail: 'open it to answer', tone: 'todo', link: null, links: [] }
		] },
		{ kind: 'date', date: '2026-12-10', title: 'Deliver Thursday, Dec 10', sub: 'Ship Wednesday, Dec 9', shipsToday: true, chips: [{ key: 'orders', label: 'Orders', n: 1, tone: '' }],
			attention: [{ number: '1201', reasons: ['no invoice PDF yet'], link: null }],
			orders: [{ number: '1201', sources: [], combined: false, customer: 'Invented ' + EVIL + ' Person', place: 'Inventedville, ZZ', status: 'Processing', fish: 4, dry: 0, weather: null, invoice: false, tracking: false, note: false, link: null }],
			links: [] }
	];
	const HELPER_TODAY = { ok: true, screen: 'today', shopFloor: true, mayChange: false, note: 'View only: the lines are not links.', fresh: '', items: FULL_ITEMS };
	page = boot({ answer: server(LIVE, { today: HELPER_TODAY }), hash: '#today' });
	await settle();
	const hscr = find(page.app, 'fh-sa-screen');
	const horders = findAll(hscr, 'fh-sa-order');
	check('a helper with a PIN sees the orders, each with the customer and the town', horders.length === 1 && /Inventedville, ZZ/.test(text(horders[0])) && /#1201/.test(text(horders[0])));
	check('… and "Needs attention"', /Needs attention/.test(text(hscr)) && /no invoice PDF yet/.test(text(hscr)));
	check('… the Customers heading and its line, as words', /Customers/.test(text(hscr)) && /cancelled/.test(text(hscr)));
	check('… no link at all on the screen but the app\'s own (none sent here)', tags(hscr, 'a').length === 0, tags(hscr, 'a').map((a) => a.attrs.href));
	check('… the server\'s one line about it is shown', find(hscr, 'fh-sa-screen__note') !== null && /View only/.test(text(find(hscr, 'fh-sa-screen__note'))));
	check('… a customer\'s name with markup is shown as text, never run', text(hscr).indexOf(EVIL) !== -1 && tags(hscr, 'img').length === 0 && page.doc.html.length === 0);

	const MARKED = JSON.parse(JSON.stringify(HELPER_TODAY));
	MARKED.mayChange = true;
	MARKED.note = 'Order, invoice and settings pages open in WordPress: this phone must be logged in to WordPress as someone allowed to open them.';
	MARKED.items[1].lines[0].link = { url: SITE + '/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=77', app: false };
	MARKED.items[2].orders[0].link = { url: SITE + '/wp-admin/post.php?post=501&action=edit', app: false };
	page = boot({ answer: server(LIVE, { today: MARKED }), hash: '#today' });
	await settle();
	const mscr = find(page.app, 'fh-sa-screen');
	check('a person with the mark: the order and the cancelled invoice open their pages', tags(mscr, 'a').map((a) => a.attrs.href).sort().join() === [SITE + '/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=77', SITE + '/wp-admin/post.php?post=501&action=edit'].sort().join(), tags(mscr, 'a').map((a) => a.attrs.href));
	check('… and the line about being logged in to WordPress', /logged in to WordPress/.test(text(find(mscr, 'fh-sa-screen__note'))));

	const css = require('fs').readFileSync(path.join(__dirname, '..', 'css', 'app.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
	const accentRule = /([^{}]*)\{[^{}]*color:\s*var\(--sa-accent\)[^{}]*\}/g;
	let plainBlue = [];
	for (const m of css.matchAll(accentRule)) {
		plainBlue = plainBlue.concat(m[1].split(',').map((x) => x.trim()).filter((sel) => /fh-sa-(attention__order|order__number)/.test(sel) && !/^a\./.test(sel)));
	}
	check('an order number that is not a link is not drawn in the link colour (only a.… is blue)', plainBlue.length === 0, plainBlue);

	console.log('\n9. Board: the notes under a line; an invoice linked only when the server sends its page');
	const NOTED = JSON.parse(JSON.stringify(BOARD));
	NOTED.mayChange = false;
	NOTED.areas[0].systems[0].tanks[0].lines[0].notes = [
		{ kind: 'reserved', text: '1 of 3 reserved (#1234)', tone: 'reserved', url: '' },
		{ kind: 'invoice', text: '1 held for Invented ' + EVIL + '\'s invoice (12/1/26), not paid yet', tone: 'invoice', url: '' }
	];
	page = boot({ answer: server(LIVE, { board: NOTED }), hash: '#board' });
	await settle();
	let bcard = findAll(page.app, 'fh-sa-tankcard')[0];
	check('the notes are drawn under the line, as words', /1 of 3 reserved \(#1234\)/.test(text(bcard)) && /held for Invented/.test(text(bcard)) && findAll(bcard, 'fh-sa-fish__note').length === 2);
	check('… markup in a customer\'s name shown as text, never run', text(bcard).indexOf(EVIL) !== -1 && tags(page.app, 'img').length === 0 && page.doc.html.length === 0);
	check('… no link inside the card (the card itself opens the tank)', tags(bcard, 'a').length === 0);
	const SHORTED = JSON.parse(JSON.stringify(NOTED));
	SHORTED.areas[0].systems[0].tanks[0].lines[0].notes = [
		{ kind: 'pastdue', text: 'Clean Room move was due 11-28-26 — still in the Spa', full: 'Clean Room move was due 11-28-26 — still in the Spa. Move the fish to a Clean Room tank when they are ready; that records Finished QT.', tone: 'bad', url: '' }
	];
	page = boot({ answer: server(LIVE, { board: SHORTED }), hash: '#board' });
	await settle();
	const sn = findAll(findAll(page.app, 'fh-sa-tankcard')[0], 'fh-sa-fish__note')[0];
	check('a past-due note: the short head shows, red, the whole sentence as its title', !!sn && text(sn) === 'Clean Room move was due 11-28-26 — still in the Spa' && /fh-sa-fish__note--bad/.test(sn.className) && /Move the fish to a Clean Room tank/.test(sn.attrs.title || ''));
	page = boot({ answer: server(LIVE, { board: NOTED }), hash: '#board' });
	await settle();
	bcard = findAll(page.app, 'fh-sa-tankcard')[0];
	check('… a note with no whole sentence has no title', findAll(bcard, 'fh-sa-fish__note').every((n) => !n.attrs.title));
	NOTED.mayChange = true;
	NOTED.areas[0].systems[0].tanks[0].lines[0].notes[1].url = SITE + '/wp-admin/admin.php?page=fishotel-misc-invoices&view=invoice&id=77';
	page = boot({ answer: server(LIVE, { board: NOTED }), hash: '#board' });
	await settle();
	bcard = findAll(page.app, 'fh-sa-tankcard')[0];
	const invLink = tags(page.app, 'a').filter((a) => /id=77/.test(a.attrs.href || ''));
	check('with the mark: the invoice note opens the invoice', invLink.length === 1);
	NOTED.areas[0].systems[0].tanks[0].lines[0].notes[1].url = 'https://elsewhere.example/x';
	page = boot({ answer: server(LIVE, { board: NOTED }), hash: '#board' });
	await settle();
	check('… never an address of another site', tags(page.app, 'a').filter((a) => /elsewhere/.test(a.attrs.href || '')).length === 0);

	console.log('\n10. Board: the rest of each card, as the Board tab prints it');
	const FULL = JSON.parse(JSON.stringify(BOARD));
	FULL.mayChange = false;
	FULL.fast = 'Invented: no clean system is fed today. Invented hint.';
	FULL.areas[1].systems[0].doses = 'last dose: Invented Med 500 mg 12-10-26 9:00';
	Object.assign(FULL.areas[1].systems[0].tanks[0], { copper: 'Cu 2.4', copperState: 'ok', due: 'Feed · Copper test', noSale: 'No Ready to ship day set yet: 1', noSaleUrl: '' });
	FULL.areas[0].systems.push({ label: 'Invented Building 400', meta: '', fast: '', doses: '', empty: 'No tanks yet.', tanks: [] });
	FULL.areas.push({ key: 'temp', label: 'Temporary', sub: '1 of 3 slots in use', systems: [{ label: 'Temporary', meta: 'each its own water', fast: '', doses: '', tanks: [
		{ number: 901, name: 'TEMP 1 · Invented Hospital · Quarantine', day: 'day 12', size: '901 · 20 gal', kind: 'Quarantine', purpose: 'Invented purpose', clock: 'no treatment · day 12 · since 11-29-26', note: 'Invented tank note', doses: 'last dose: Invented Med 200 mg 12-10-26 9:00', fast: '', empty: true, offline: false, pastDue: false, temp: true, todo: 'to-do 1/2', due: 'Feed', copper: '', noSale: '', noSaleUrl: '', url: SITE + '/?fh_front_desk=1&tank=901', lines: [] }
	] }] });
	page = boot({ answer: server(LIVE, { board: FULL }), hash: '#board' });
	await settle();
	const all = text(page.app);
	check('the Board\'s top line when no clean system is fed today', all.indexOf('no clean system is fed today') !== -1);
	const c521 = findAll(page.app, 'fh-sa-tankcard').filter((c) => /521/.test(text(find(c, 'fh-sa-tankcard__number'))))[0];
	check('a card shows its copper reading, in the Board\'s colour', !!c521 && text(c521).indexOf('Cu 2.4') !== -1 && findAll(c521, 'fh-sa-cu--ok').length === 1);
	check('… what is due on it', !!c521 && text(c521).indexOf('Feed · Copper test') !== -1);
	check('… "No Ready to ship day set yet: 1", as words without the mark', !!c521 && text(c521).indexOf('No Ready to ship day set yet: 1') !== -1 && tags(c521, 'a').length === 0);
	check('a system\'s "last dose:" line', all.indexOf('last dose: Invented Med 500 mg') !== -1);
	check('a system with no tanks: "No tanks yet."', all.indexOf('No tanks yet.') !== -1);
	check('the Temporary area: how many slots are in use', all.indexOf('1 of 3 slots in use') !== -1);
	const c901 = findAll(page.app, 'fh-sa-tankcard').filter((c) => /901/.test(text(find(c, 'fh-sa-tankcard__number'))))[0];
	check('a temporary tank: its gallons, kind, purpose, schedule and day, note and last dose', !!c901 && ['901 · 20 gal', 'Quarantine', 'Invented purpose', 'no treatment · day 12 · since 11-29-26', 'Invented tank note', 'last dose: Invented Med 200 mg'].every((w) => text(c901).indexOf(w) !== -1), c901 && text(c901));
	FULL.mayChange = true;
	FULL.areas[1].systems[0].tanks[0].noSaleUrl = SITE + '/wp-admin/admin.php?page=fishotel-clean-room&tab=stays&tank=521&no_sale=1';
	page = boot({ answer: server(LIVE, { board: FULL }), hash: '#board' });
	await settle();
	check('with the mark: "No Ready to ship day set yet" opens the Fish groups page', tags(page.app, 'a').filter((a) => /no_sale=1/.test(a.attrs.href || '')).length === 1);
	FULL.areas[1].systems[0].tanks[0].noSaleUrl = 'https://elsewhere.example/x';
	page = boot({ answer: server(LIVE, { board: FULL }), hash: '#board' });
	await settle();
	check('… never an address of another site', tags(page.app, 'a').filter((a) => /elsewhere/.test(a.attrs.href || '')).length === 0);

	// A Today line that opens a page is told apart from words by more than its colour: underlined, with "›".
	const css2 = require('fs').readFileSync(path.join(__dirname, '..', 'css', 'app.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
	const lineLink = /\.fh-sa-line a\.fh-sa-line__text\s*\{([^}]*)\}/.exec(css2);
	check('a line that is a link is underlined (a line that is words is not)', !!lineLink && /text-decoration:\s*underline/.test(lineLink[1]) && !/\.fh-sa-line__text\s*\{[^}]*underline/.test(css2.replace(/\.fh-sa-line a\.fh-sa-line__text\s*\{[^}]*\}/g, '')));

	console.log('\n' + (failures ? failures + ' of ' + checks + ' checks FAILED' : 'All ' + checks + ' checks passed'));
	process.exit(failures ? 1 : 0);
})().catch((e) => {
	console.log('  FAIL the test itself broke: ' + (e && e.stack ? e.stack : e));
	process.exit(1);
});
