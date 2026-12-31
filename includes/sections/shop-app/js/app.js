/**
 * FisHotel Shop — the app's script. One file, two places:
 *
 *   mode "app"        inlined into the static shell at /?fh_shop_app=1. It
 *                     asks /?fh_shop_app=state what this device is and
 *                     draws: "needs HTTPS", "not set up", the keypad, or —
 *                     with a live shop session — the home screen (who is
 *                     unlocked + Lock, Scan a tank, buildings then
 *                     tanks). Opening a tank goes to the tank's label
 *                     address, which is the Clean Room's own Front Desk.
 *
 *   mode "frontdesk"  pasted into a Front Desk page that was opened with a
 *                     shop session. It adds a bar (back to the tanks, who is
 *                     unlocked, Scan a tank, Lock), shows the keypad again
 *                     when the session ran out, and stands between the page
 *                     and the network: a save that gets no answer opens a
 *                     sheet — MAY NOT BE SAVED, what was entered is still
 *                     there, Retry — instead of vanishing. Every save
 *                     carries a save id, the same on every retry AND when
 *                     the same entry is saved again after "Back to the
 *                     entry", so the server writes it once however often it
 *                     is sent. An entry that can no longer be saved
 *                     (somebody with another account unlocked) is said to be
 *                     lost before the tank is loaded afresh. On a tank
 *                     screen it also shows, under the bar, what that tank's
 *                     water needs today (the day's list cut to its building,
 *                     or to the tank for a temporary tank) and a button to
 *                     the full list; it follows every answer the page gets.
 *
 * "Scan a tank" (on the home screen, a building's tanks and in the bar of
 * every screen inside the app) opens js/scanner.js — inlined in front of
 * this file — which reads a tank label with the camera and opens that
 * tank here, at the address built from this site's own label address.
 *
 * The keypad is made for wet fingers: twelve very large buttons, no
 * on-screen keyboard, every press lights the key, the PIN is sent the
 * moment its last digit is in, a wrong PIN shakes and clears.
 *
 * Every screen is built with the DOM API from data (never innerHTML).
 * Nothing here is stored on the device: no localStorage, no tank data,
 * no names.
 *
 * THE SEAM FOR AN OFFLINE QUEUE (a later step — nothing is queued today):
 * when a save fails, document gets a "fhshopapp:savefailed" event whose
 * detail is { id, body, reason }, and if window.fhShopApp.onSaveFailed is
 * a function it is asked first: when it returns a Promise of a Response,
 * that Response is handed to the page instead of the sheet being shown.
 * The server half is already there — a repeated save id is answered, not
 * written again.
 *
 * The pure helpers (clock, fmt, newSaveId, withSaveId,
 * reuseSaveId, bodyAction, classifyReply, padPress, deadlineFrom,
 * findBuilding, waterToday) are exported for
 * tests/app.test.js and the file skips the DOM wiring when there is no
 * document / config.
 *
 * @package FisHotel\Misc\Sections\Shop_App
 */

/* global module */
(function (root) {
	'use strict';

	/* ---------------------------------------------------------------- */
	/*  Pure helpers                                                     */
	/* ---------------------------------------------------------------- */

	/**
	 * printf-lite: the first %d / %s is replaced.
	 *
	 * @param {string} template Template.
	 * @param {*}      value    Value.
	 * @return {string}
	 */
	function fmt(template, value) {
		return String(template || '').replace(/%[ds]/, function () { return String(value); });
	}

	/**
	 * Seconds as a countdown: 4:59, 1:02:03.
	 *
	 * @param {number} seconds Seconds.
	 * @return {string}
	 */
	function clock(seconds) {
		var s = Math.max(0, Math.ceil(Number(seconds) || 0));
		var h = Math.floor(s / 3600);
		var m = Math.floor((s % 3600) / 60);
		var r = s % 60;
		var two = function (n) { return (n < 10 ? '0' : '') + n; };
		return h > 0 ? h + ':' + two(m) + ':' + two(r) : m + ':' + two(r);
	}

	/**
	 * A fresh save id: 32 hex characters.
	 *
	 * @param {Function=} random A source of bytes (tests); default: the browser's.
	 * @return {string}
	 */
	function newSaveId(random) {
		var bytes = [];
		var i;
		if (typeof random === 'function') {
			bytes = random(16);
		} else if (root.crypto && root.crypto.getRandomValues) {
			var arr = new Uint8Array(16);
			root.crypto.getRandomValues(arr);
			for (i = 0; i < arr.length; i++) {
				bytes.push(arr[i]);
			}
		} else {
			for (i = 0; i < 16; i++) {
				bytes.push(Math.floor(Math.random() * 256));
			}
		}
		var out = '';
		for (i = 0; i < 16; i++) {
			var b = (bytes[i] || 0) & 255;
			out += (b < 16 ? '0' : '') + b.toString(16);
		}
		return out;
	}

	/**
	 * A form-encoded body with the save id added (once).
	 *
	 * @param {string} body  The body.
	 * @param {string} field The field's name.
	 * @param {string} id    The save id.
	 * @return {string}
	 */
	function withSaveId(body, field, id) {
		var text = String(body || '');
		var has = text.split('&').some(function (pair) { return pair.split('=')[0] === field; });
		if (has || !id) {
			return text;
		}
		return text + (text ? '&' : '') + field + '=' + id;
	}

	/**
	 * How long a save that got no answer keeps its id for the same entry
	 * saved again (ms).
	 */
	var REUSE_MS = 3600000;

	/**
	 * The save id to send with a body: the id of the last save that got
	 * no answer when this is the very same entry again (the server may
	 * have written it, and answers a known id from memory instead of
	 * writing twice), otherwise ''.
	 *
	 * @param {{body: string, id: string, at: number}|null} last The last save that got no answer.
	 * @param {string} body The body about to be sent (without a save id).
	 * @param {number} now  Date.now().
	 * @return {string}
	 */
	function reuseSaveId(last, body, now) {
		if (!last || !last.id || typeof last.body !== 'string' || last.body !== String(body)) {
			return '';
		}
		var age = Number(now) - Number(last.at);
		return age >= 0 && age < REUSE_MS ? last.id : '';
	}

	/**
	 * The building of that name in a (fresh) picker, or null: the picker
	 * is redrawn from every new state, never from the one a tile was
	 * tapped in.
	 *
	 * @param {Array}  home  state.home.
	 * @param {{area: string, label: string}|null} open The building that is open.
	 * @return {Object|null}
	 */
	function findBuilding(home, open) {
		var found = null;
		if (!open) {
			return null;
		}
		(home || []).forEach(function (area) {
			if (found || !area || String(area.label) !== String(open.area)) {
				return;
			}
			(area.buildings || []).forEach(function (b) {
				if (!found && b && String(b.label) === String(open.label)) {
					found = b;
				}
			});
		});
		return found;
	}

	/**
	 * The "action" of a form-encoded body.
	 *
	 * @param {string} body The body.
	 * @return {string}
	 */
	function bodyAction(body) {
		var found = '';
		String(body || '').split('&').some(function (pair) {
			var cut = pair.indexOf('=');
			if ((cut < 0 ? pair : pair.slice(0, cut)) === 'action') {
				try {
					found = decodeURIComponent((cut < 0 ? '' : pair.slice(cut + 1)).replace(/\+/g, ' '));
				} catch (e) {
					found = '';
				}
				return true;
			}
			return false;
		});
		return found;
	}

	/**
	 * What an answer to a Front Desk request means for the app:
	 *   ok         hand it to the page (also its own "no": a 400 with a
	 *              message, a 403 for a stale page);
	 *   pending    the same save is still running on the server (409);
	 *   signedout  WordPress did not know the device (admin-ajax's bare 0);
	 *   server     the site failed (5xx);
	 *   garbled    a 200 that is not JSON (a Wi-Fi login page, a proxy).
	 *
	 * @param {number} status HTTP status.
	 * @param {string} text   The body.
	 * @return {string}
	 */
	function classifyReply(status, text) {
		var body = String(text === null || typeof text === 'undefined' ? '' : text).trim();
		if (status === 409) {
			return 'pending';
		}
		if (status >= 500) {
			return 'server';
		}
		if (status === 400 && (body === '0' || body === '')) {
			return 'signedout';
		}
		if (status === 200) {
			try {
				var json = JSON.parse(body);
				return json !== null && typeof json === 'object' ? 'ok' : 'garbled';
			} catch (e) {
				return 'garbled';
			}
		}
		return 'ok';
	}

	/**
	 * One press on the keypad.
	 *
	 * @param {string} digits What is entered so far.
	 * @param {string} key    0-9, "back" or "clear".
	 * @param {number} length The PIN length.
	 * @return {{digits: string, submit: boolean}}
	 */
	function padPress(digits, key, length) {
		var now = String(digits || '');
		if (key === 'back') {
			now = now.slice(0, -1);
		} else if (key === 'clear') {
			now = '';
		} else if (/^\d$/.test(String(key)) && now.length < length) {
			now += String(key);
		}
		return { digits: now, submit: now.length === length };
	}

	/**
	 * When (in this device's clock, ms) a session ends, from what the
	 * server said: the two clocks need not agree, only the time left.
	 *
	 * @param {{expires: number, now: number}} session The session as sent.
	 * @param {number} receivedAt Date.now() when it arrived.
	 * @return {number}
	 */
	function deadlineFrom(session, receivedAt) {
		if (!session) {
			return 0;
		}
		return receivedAt + Math.max(0, (Number(session.expires) || 0) - (Number(session.now) || 0)) * 1000;
	}

	/**
	 * What a tank's water needs today, from the Front Desk's screen data:
	 * the day's list (screen.todoList) cut down to the tank's building —
	 * one shared water system — or, for a temporary tank (its own water),
	 * to that tank alone. Null when the screen holds no tank or no list.
	 *
	 * @param {Object} screen The Front Desk's screen (tank, todoList).
	 * @return {null|{title: string, dayText: string, temp: boolean, items: Object[], left: number, total: number}}
	 */
	function waterToday(screen) {
		if (!screen || !screen.tank || !screen.todoList || !screen.todoList.blocks) {
			return null;
		}
		var tank = screen.tank;
		var temp = !!tank.ownWater;
		var found = null;
		screen.todoList.blocks.forEach(function (block) {
			if (found || !block) {
				return;
			}
			if (temp ? (block.type === 'temp' && Number(block.tank_id) === Number(tank.id)) : (block.type === 'system' && Number(block.building_id) === Number(tank.buildingId))) {
				found = block;
			}
		});
		var items = (found && found.items ? found.items : []).map(function (item) {
			return {
				label: String(item.label || ''),
				dose: String(item.dose || ''),
				forText: String(item['for'] || ''),
				done: !!item.done
			};
		});
		var left = items.filter(function (item) { return !item.done; }).length;
		return {
			title: found ? String(found.title || '') : String(tank.building || ''),
			dayText: found ? String(found.day_text || '') : '',
			temp: temp,
			items: items,
			left: left,
			total: items.length
		};
	}

	/**
	 * Which overview screen an address asks for: "#today" → 'today',
	 * "#board" (or "#board-b6", the Board at one building) → 'board',
	 * anything else → ''.
	 *
	 * @param {string} hash location.hash.
	 * @return {string}
	 */
	function screenFromHash(hash) {
		var m = /^#(?:(today)|(board)(?:-b[1-9]\d*)?)$/.exec(String(hash || ''));
		return m ? m[1] || m[2] : '';
	}

	/**
	 * The building "#board-b6" opens the Board at: 'b6' (the key the server
	 * gives a building on the Board), '' for the whole Board.
	 *
	 * @param {string} hash location.hash.
	 * @return {string}
	 */
	function systemFromHash(hash) {
		var m = /^#board-(b[1-9]\d*)$/.exec(String(hash || ''));
		return m ? m[1] : '';
	}

	/**
	 * An address of THIS site (the same scheme, host and port as the app's
	 * own address), or '' — never another site, never a script address.
	 *
	 * @param {string} url  Address.
	 * @param {string} base The app's own address.
	 * @return {string}
	 */
	function ownUrl(url, base) {
		var site = /^(https?:\/\/[^/?#]+)(?:[/?#]|$)/i.exec(String(base || ''));
		url = String(url || '');
		if (!site || url.indexOf(site[1] + '/') !== 0) {
			return '';
		}
		return url;
	}

	var api = {
		fmt: fmt,
		clock: clock,
		newSaveId: newSaveId,
		withSaveId: withSaveId,
		reuseSaveId: reuseSaveId,
		findBuilding: findBuilding,
		bodyAction: bodyAction,
		classifyReply: classifyReply,
		padPress: padPress,
		deadlineFrom: deadlineFrom,
		waterToday: waterToday,
		screenFromHash: screenFromHash,
		systemFromHash: systemFromHash,
		ownUrl: ownUrl
	};

	root.fhShopAppHelpers = api;

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}

	if (typeof document === 'undefined' || !root.fhShopApp) {
		return;
	}

	/* ---------------------------------------------------------------- */
	/*  Shared                                                           */
	/* ---------------------------------------------------------------- */

	var cfg = root.fhShopApp;
	var i18n = cfg.i18n || {};
	var urls = cfg.urls || {};
	var nativeFetch = root.fetch ? root.fetch.bind(root) : null;
	var TIMEOUT_MS = 25000;

	function t(key, fallback) {
		return i18n && i18n[key] ? i18n[key] : fallback;
	}

	/* DOM builder: el(tag, { attrs }, children) — text children are text nodes. */
	function el(tag, attrs, children) {
		var node = document.createElement(tag);
		attrs = attrs || {};
		Object.keys(attrs).forEach(function (key) {
			var value = attrs[key];
			if (value === null || typeof value === 'undefined' || value === false) {
				return;
			}
			if (key === 'class') {
				node.className = value;
			} else if (key === 'text') {
				node.textContent = String(value);
			} else if (key === 'on') {
				Object.keys(value).forEach(function (evt) { node.addEventListener(evt, value[evt]); });
			} else if (key === 'disabled' || key === 'hidden') {
				node[key] = !!value;
			} else {
				node.setAttribute(key, String(value));
			}
		});
		(children || []).forEach(function (child) {
			if (child === null || typeof child === 'undefined' || child === false) {
				return;
			}
			node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
		});
		return node;
	}

	function empty(node) {
		while (node.firstChild) {
			node.removeChild(node.firstChild);
		}
	}

	function secure() {
		if (typeof root.isSecureContext === 'boolean') {
			return root.isSecureContext;
		}
		return root.location.protocol === 'https:';
	}

	/* The app's own endpoints. Every call carries the app header; nothing is cached. */
	function call(url, method, fields) {
		var init = { method: method, credentials: 'same-origin', cache: 'no-store', headers: {} };
		init.headers[cfg.header || 'X-FH-Shop-App'] = '1';
		if (method === 'POST') {
			var body = new URLSearchParams();
			Object.keys(fields || {}).forEach(function (key) { body.append(key, fields[key]); });
			init.headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8';
			init.body = body.toString();
		}
		if (!nativeFetch) {
			return Promise.reject(new Error('no fetch'));
		}
		return nativeFetch(url, init).then(function (res) { return res.json(); });
	}

	var server = {
		state: function () { return call(urls.state, 'GET'); },
		unlock: function (pin) { return call(urls.unlock, 'POST', { pin: pin }); },
		lock: function () { return call(urls.lock, 'POST', {}); }
	};

	function tankUrl(number) {
		var base = String(urls.label || '');
		return base + (base.indexOf('?') === -1 ? '?' : '&') + 'tank=' + encodeURIComponent(String(number));
	}

	/* ---------------------------------------------------------------- */
	/*  Scan a tank (js/scanner.js)                                      */
	/* ---------------------------------------------------------------- */

	var scanner = null;

	/* The scanner opens the tank it read at THIS site's label address — never at what the camera read. */
	function openScanner() {
		var lib = root.fhShopScanner;
		if (!lib || typeof lib.create !== 'function') {
			return;
		}
		if (!scanner) {
			scanner = lib.create({
				win: root,
				doc: document,
				t: t,
				el: el,
				label: urls.label,
				labelVar: cfg.labelVar,
				reader: urls.qrLib,
				open: function (number) { root.location.href = tankUrl(number); }
			});
		}
		scanner.open();
	}

	function closeScanner() {
		if (scanner) {
			scanner.cancel();
		}
	}

	function scanButton(cls) {
		return el('button', { type: 'button', class: cls, text: t('scan', 'Scan a tank'), on: { click: openScanner } });
	}

	/* ---------------------------------------------------------------- */
	/*  The keypad                                                       */
	/* ---------------------------------------------------------------- */

	/*
	 * keypad({ length, title, note, lockSeconds, onPin }) → { node, lock(seconds), stop() }
	 * onPin(pin) returns a Promise of the server's reply ({ ok, code, seconds, left }).
	 */
	function keypad(opts) {
		var length = Math.min(6, Math.max(4, parseInt(opts.length, 10) || 4));
		var digits = '';
		var busy = false;
		var lockedUntil = 0;
		var timer = null;

		var dots = el('div', { class: 'fh-sa-dots', role: 'status', 'aria-live': 'polite' });
		var message = el('p', { class: 'fh-sa-pad__msg', role: 'alert' });
		var grid = el('div', { class: 'fh-sa-keys' });
		var node = el('div', { class: 'fh-sa-pad' }, [
			el('h1', { class: 'fh-sa-pad__title', text: opts.title || t('enterPin', 'Enter your PIN') }),
			opts.note ? el('p', { class: 'fh-sa-pad__note', text: opts.note }) : null,
			dots,
			message,
			grid
		]);

		function drawDots() {
			empty(dots);
			for (var i = 0; i < length; i++) {
				dots.appendChild(el('span', { class: 'fh-sa-dot' + (i < digits.length ? ' is-on' : '') }));
			}
			dots.setAttribute('aria-label', digits.length + ' / ' + length);
		}

		function say(text, bad) {
			message.textContent = text || '';
			message.className = 'fh-sa-pad__msg' + (bad ? ' is-bad' : '');
		}

		function isLocked() {
			return lockedUntil > Date.now();
		}

		function tick() {
			if (!isLocked()) {
				root.clearInterval(timer);
				timer = null;
				lockedUntil = 0;
				node.classList.remove('is-locked');
				say('');
				return;
			}
			say(fmt(t('lockedFor', 'This device is locked. Try again in %s.'), clock((lockedUntil - Date.now()) / 1000)), true);
		}

		function lock(seconds) {
			lockedUntil = Date.now() + Math.max(1, Number(seconds) || 0) * 1000;
			digits = '';
			drawDots();
			node.classList.add('is-locked');
			root.clearInterval(timer);
			timer = root.setInterval(tick, 500);
			tick();
		}

		function shake() {
			node.classList.remove('is-wrong');
			// Reading a layout property restarts the animation.
			void node.offsetWidth;
			node.classList.add('is-wrong');
			if (root.navigator && root.navigator.vibrate) {
				try { root.navigator.vibrate([60, 40, 60]); } catch (e) { /* no vibration */ }
			}
		}

		function send() {
			var pin = digits;
			busy = true;
			node.classList.add('is-busy');
			say(t('checking', 'Checking…'));
			opts.onPin(pin).then(function (reply) {
				busy = false;
				node.classList.remove('is-busy');
				digits = '';
				drawDots();
				if (reply && reply.ok) {
					say('');
					return;
				}
				if (reply && reply.code === 'locked') {
					shake();
					lock(reply.seconds || 5);
					return;
				}
				if (reply && reply.code === 'wrong_pin') {
					shake();
					var left = typeof reply.left === 'number' ? reply.left : -1;
					var more = left === 1 ? t('oneTryLeft', '1 try left') : (left > 1 ? fmt(t('triesLeft', '%d tries left'), left) : '');
					say(t('wrongPin', 'Wrong PIN') + (more ? ' · ' + more : ''), true);
					return;
				}
				say(t('error', 'Something went wrong. Try again.'), true);
			}).catch(function () {
				busy = false;
				node.classList.remove('is-busy');
				digits = '';
				drawDots();
				say(t('offline', 'No connection.'), true);
			});
		}

		function press(key) {
			if (busy || isLocked()) {
				return;
			}
			var next = padPress(digits, key, length);
			digits = next.digits;
			drawDots();
			if (message.className.indexOf('is-bad') !== -1 && digits.length) {
				say('');
			}
			if (next.submit) {
				send();
			}
		}

		function key(label, value, extra) {
			var button = el('button', {
				type: 'button',
				class: 'fh-sa-key' + (extra ? ' ' + extra : ''),
				'aria-label': value === 'back' ? t('delete', 'Delete') : (value === 'clear' ? t('clear', 'Clear') : label),
				text: label
			});
			// Every press shows at once, and long enough to be seen through a wet screen.
			button.addEventListener('pointerdown', function () {
				button.classList.add('is-pressed');
				root.setTimeout(function () { button.classList.remove('is-pressed'); }, 180);
				if (root.navigator && root.navigator.vibrate && !isLocked() && !busy) {
					try { root.navigator.vibrate(8); } catch (e) { /* no vibration */ }
				}
			});
			button.addEventListener('click', function () { press(value); });
			return button;
		}

		['1', '2', '3', '4', '5', '6', '7', '8', '9'].forEach(function (d) { grid.appendChild(key(d, d)); });
		grid.appendChild(key(t('clear', 'Clear'), 'clear', 'fh-sa-key--word'));
		grid.appendChild(key('0', '0'));
		grid.appendChild(key('⌫', 'back', 'fh-sa-key--word'));

		// A real keyboard works too (a desk, a test) — the on-screen one never opens: there is no input.
		function onKey(e) {
			if (e.ctrlKey || e.metaKey || e.altKey || !node.isConnected) {
				return;
			}
			if (/^\d$/.test(e.key)) {
				press(e.key);
				e.preventDefault();
			} else if (e.key === 'Backspace') {
				press('back');
				e.preventDefault();
			} else if (e.key === 'Escape') {
				press('clear');
			}
		}
		document.addEventListener('keydown', onKey);

		drawDots();
		if (opts.lockSeconds > 0) {
			lock(opts.lockSeconds);
		}

		return {
			node: node,
			lock: lock,
			stop: function () {
				root.clearInterval(timer);
				document.removeEventListener('keydown', onKey);
			}
		};
	}

	/* ---------------------------------------------------------------- */
	/*  Mode "app": the shell                                            */
	/* ---------------------------------------------------------------- */

	function startApp() {
		var app = document.getElementById('fh-sa-app');
		if (!app) {
			return;
		}

		var state = null;
		var pad = null;
		var deadline = 0;
		var building = null; // The open building as the CURRENT state has it.
		var open = null;     // Which one that is: { area, label }.
		var installEvent = null;
		var wantTank = (function () {
			var m = /[?&]tank=(\d{1,9})(?:&|$)/.exec(root.location.search || '');
			return m ? parseInt(m[1], 10) : 0;
		})();

		function clear() {
			if (pad) {
				pad.stop();
				pad = null;
			}
			empty(app);
		}

		function notice(lines, actions) {
			clear();
			app.appendChild(el('div', { class: 'fh-sa-notice' }, [
				el('div', { class: 'fh-sa-brand', text: t('title', 'FisHotel Shop') })
			].concat(lines.map(function (line, i) {
				return el('p', { class: i === 0 ? 'fh-sa-notice__lead' : 'fh-sa-notice__more', text: line });
			})).concat(actions || [])));
		}

		function bigLink(label, href, cls) {
			return el('a', { class: 'fh-sa-btn ' + (cls || ''), href: href, text: label });
		}

		function bigButton(label, cls, onClick) {
			return el('button', { type: 'button', class: 'fh-sa-btn ' + (cls || ''), text: label, on: { click: onClick } });
		}

		function installButton() {
			if (!installEvent) {
				return null;
			}
			return bigButton(t('install', 'Install app'), 'fh-sa-btn--quiet', function () {
				var evt = installEvent;
				installEvent = null;
				try {
					evt.prompt();
				} catch (e) { /* the browser changed its mind */ }
				render(state);
			});
		}

		function wpLoginNote() {
			if (!state || !state.wpLogin) {
				return null;
			}
			return el('div', { class: 'fh-sa-warn' }, [
				el('span', { text: fmt(t('wpLogin', 'This device is also logged in to WordPress as %s, so the tank labels open without a PIN.'), state.wpLogin.name) }),
				' ',
				el('a', { href: state.wpLogin.logoutUrl, text: t('wpLogout', 'Log out of WordPress here') })
			]);
		}

		function showOffline() {
			notice([t('offline', 'No connection.')], [bigButton(t('retry', 'Retry'), 'fh-sa-btn--primary', refresh)]);
		}

		function showNotEnrolled() {
			var actions = [];
			if (state.adminUrl) {
				actions.push(bigLink(t('setUpHere', 'Set up with a manager login'), state.adminUrl, 'fh-sa-btn--primary'));
			}
			if (state.frontDesk && state.frontDesk.available && urls.label) {
				actions.push(bigLink(t('openFrontDesk', 'Open the Front Desk with a WordPress login'), urls.label, 'fh-sa-btn--quiet'));
			}
			var row = screensRow(); // A WordPress login that may open the Front Desk: Today and Board too.
			if (row) {
				actions.push(row);
			}
			var install = installButton();
			if (install) {
				actions.push(install);
			}
			notice([t('notEnrolled', 'This device is not set up for the Shop App.'), t('notEnrolledHow', '')], actions);
		}

		function showPad() {
			clear();
			if (!state.hasPeople) {
				notice([t('noPeople', 'Nobody has a PIN yet.')], [bigButton(t('retry', 'Retry'), 'fh-sa-btn--quiet', refresh)]);
				return;
			}
			pad = keypad({
				length: state.pinLength,
				title: t('enterPin', 'Enter your PIN'),
				note: state.device ? state.device.name : '',
				lockSeconds: state.lockout && state.lockout.locked ? state.lockout.seconds : 0,
				onPin: function (pin) {
					return server.unlock(pin).then(function (reply) {
						if (reply && reply.ok && reply.state) {
							root.setTimeout(function () { accept(reply.state); }, 0);
						} else if (reply && reply.code === 'not_enrolled' && reply.state) {
							root.setTimeout(function () { accept(reply.state); }, 0);
						}
						return reply;
					});
				}
			});
			app.appendChild(el('div', { class: 'fh-sa-brand fh-sa-brand--pad', text: t('title', 'FisHotel Shop') }));
			app.appendChild(pad.node);
			var foot = el('div', { class: 'fh-sa-foot' }, [wpLoginNote(), installButton()]);
			app.appendChild(foot);
		}

		function openTank(number) {
			root.location.href = tankUrl(number);
		}

		function lockNow() {
			server.lock().then(function (reply) {
				open = null;
				accept(reply && reply.state ? reply.state : null);
			}).catch(function () {
				// The lock could not reach the server: say so rather than pretend.
				showOffline();
			});
		}

		function showHome() {
			clear();
			var head = el('div', { class: 'fh-sa-top' }, [
				el('div', { class: 'fh-sa-who' }, [
					el('span', { class: 'fh-sa-who__name', text: state.session.person }),
					el('span', { class: 'fh-sa-who__device', text: state.device ? state.device.name : '' })
				]),
				bigButton(t('lock', 'Lock'), 'fh-sa-btn--lock', lockNow)
			]);
			app.appendChild(head);

			if (!state.frontDesk || !state.frontDesk.available) {
				var only = screensRow(); // No tanks to pick (Systems switched off): Today is still one tap away.
				if (only) {
					app.appendChild(only);
				}
				app.appendChild(el('div', { class: 'fh-sa-notice' }, [
					el('p', { class: 'fh-sa-notice__lead', text: t('noFrontDesk', 'There are no tank screens to open.') }),
					el('p', { class: 'fh-sa-notice__more', text: (state.frontDesk && state.frontDesk.reason) || '' })
				]));
			} else if (building) {
				showTanks();
			} else {
				showBuildings();
			}

			var links = (state.links || []).map(function (link) {
				return bigLink(link.label, link.url, 'fh-sa-btn--quiet');
			});
			app.appendChild(el('div', { class: 'fh-sa-foot' }, links.concat([installButton()])));
		}

		function showBuildings() {
			app.appendChild(scanButton('fh-sa-btn fh-sa-btn--primary fh-sa-btn--scan'));
			var row = screensRow(); // Today and Board, one tap each.
			if (row) {
				app.appendChild(row);
			}
			app.appendChild(el('h2', { class: 'fh-sa-h', text: t('pickBuilding', 'Pick a building') }));
			var any = false;
			(state.home || []).forEach(function (area) {
				if (!(area.buildings || []).length) {
					return;
				}
				app.appendChild(el('h3', { class: 'fh-sa-area', text: area.label }));
				var grid = el('div', { class: 'fh-sa-grid' });
				(area.buildings || []).forEach(function (b) {
					any = true;
					var coming = b.status === 'coming_soon';
					grid.appendChild(el('button', {
						type: 'button',
						class: 'fh-sa-tile' + (b.inQt > 0 ? ' is-qt' : ''),
						disabled: coming || !(b.tanks || []).length,
						on: { click: function () { open = { area: area.label, label: b.label }; building = b; showHome(); root.scrollTo(0, 0); } }
					}, [
						el('span', { class: 'fh-sa-tile__name', text: b.label }),
						el('span', { class: 'fh-sa-tile__sub', text: coming ? t('comingSoon', 'coming soon') : fmt(t('tankCount', '%d tanks'), (b.tanks || []).length) + (b.inQt > 0 ? ' · ' + fmt(t('inQt', 'QT %d'), b.inQt) : '') })
					]));
				});
				app.appendChild(grid);
			});
			if (!any) {
				app.appendChild(el('p', { class: 'fh-sa-notice__more', text: t('noTanks', 'No buildings or tanks yet.') }));
			}
		}

		function showTanks() {
			app.appendChild(el('div', { class: 'fh-sa-crumb' }, [
				bigButton('‹ ' + t('back', 'Back'), 'fh-sa-btn--quiet fh-sa-btn--back', function () { open = null; building = null; showHome(); root.scrollTo(0, 0); }),
				el('h2', { class: 'fh-sa-h', text: building.label })
			]));
			app.appendChild(scanButton('fh-sa-btn fh-sa-btn--primary fh-sa-btn--scan'));
			app.appendChild(el('p', { class: 'fh-sa-sub', text: t('pickTank', 'Pick a tank') }));
			var grid = el('div', { class: 'fh-sa-grid fh-sa-grid--tanks' });
			(building.tanks || []).forEach(function (tk) {
				grid.appendChild(el('button', {
					type: 'button',
					class: 'fh-sa-tile fh-sa-tile--tank' + (tk.empty ? ' is-empty' : ''),
					on: { click: function () { openTank(tk.number); } }
				}, [
					el('span', { class: 'fh-sa-tile__name', text: String(tk.number) }),
					el('span', { class: 'fh-sa-tile__sub', text: tk.empty ? t('empty', 'empty') : tk.count + (tk.size ? ' · ' + tk.size : '') })
				]));
			});
			app.appendChild(grid);
		}

		/* ------------------------------------------------------------ */
		/*  The two overview screens: Today and Board (view only)        */
		/* ------------------------------------------------------------ */

		var drawn = '';      // Which screen is drawn, for which state: not asked again for nothing.
		var asking = 0;      // The newest request: an older answer is never drawn over a newer screen.

		function offered(key) {
			// Only for somebody unlocked, or a WordPress login that may open the Front Desk — whatever a stale state lists.
			if (!key || !state || !(state.session || state.wpLogin) || !(cfg.screens && cfg.screens[key])) {
				return false;
			}
			return (state.screens || []).some(function (s) { return s && s.key === key; });
		}

		function own(url) {
			return ownUrl(url, urls.app);
		}

		/* The row of big buttons on the home screen: one tap to each screen. */
		function screensRow() {
			var list = (state && state.screens || []).filter(function (s) { return s && offered(s.key); });
			if (!list.length) {
				return null;
			}
			return el('div', { class: 'fh-sa-screens' }, list.map(function (s) {
				return bigButton(s.label, 'fh-sa-screens__btn fh-sa-screens__btn--' + s.key, function () { root.location.hash = s.key; });
			}));
		}

		function goHome() {
			root.location.hash = '';
		}

		function showScreen(key) {
			var mark = key + '~' + signature(state);
			if (drawn === mark && document.getElementById('fh-sa-screen')) {
				return; // Already on screen for this state.
			}
			drawn = mark;
			clear();
			var body = el('div', { class: 'fh-sa-screen__body' }, [el('p', { class: 'fh-sa-loading', text: t('loading', 'Loading…') })]);
			var screen = el('div', { class: 'fh-sa-screen fh-sa-screen--' + key, id: 'fh-sa-screen' }, [
				el('div', { class: 'fh-sa-screen__bar' }, [
					bigButton('‹ ' + t('home', 'Home'), 'fh-sa-btn--quiet fh-sa-btn--back fh-sa-screen__back', goHome),
					el('h1', { class: 'fh-sa-screen__title', text: key === 'today' ? t('today', 'Today') : t('board', 'Board') }),
					bigButton(t('refresh', 'Refresh'), 'fh-sa-btn--quiet fh-sa-refresh', function () { load(key, body, true); })
				]),
				body
			]);
			app.appendChild(screen);
			load(key, body, false);
		}

		function load(key, body, fresh) {
			var mine = ++asking;
			var fields = { action: cfg.screens[key] };
			if (fresh) {
				fields.fresh = '1';
			}
			empty(body);
			body.appendChild(el('p', { class: 'fh-sa-loading', text: t('loading', 'Loading…') }));
			call(urls.ajax, 'POST', fields).then(function (reply) {
				if (mine !== asking) {
					return;
				}
				empty(body);
				if (reply && reply.success && reply.data) {
					// The server's one line for a PIN: view only, or what a WordPress page still needs.
					if (reply.data.note) {
						body.appendChild(el('p', { class: 'fh-sa-screen__note' + (reply.data.mayChange ? '' : ' is-view-only'), text: reply.data.note }));
					}
					body.appendChild(key === 'today' ? drawToday(reply.data) : drawBoard(reply.data));
					// Came from a building's line on Today ("#board-b6"): straight to that building.
					var at = key === 'board' ? systemFromHash(root.location.hash) : '';
					var there = at ? document.getElementById('fh-sa-system-' + at) : null;
					if (there) {
						there.scrollIntoView();
					}
					return;
				}
				if (reply === 0) {
					// WordPress no longer knows the device (the session ran out): the state says what to show.
					drawn = '';
					refresh();
					return;
				}
				var words = reply && reply.data && reply.data.code === 'off' ? t('screenOff', 'This screen is not switched on.') : (reply && reply.data && reply.data.message) || t('error', 'Something went wrong. Try again.');
				body.appendChild(el('div', { class: 'fh-sa-notice' }, [
					el('p', { class: 'fh-sa-notice__lead', text: words }),
					bigButton(t('retry', 'Retry'), 'fh-sa-btn--primary', function () { load(key, body, false); })
				]));
			}).catch(function () {
				if (mine !== asking) {
					return;
				}
				empty(body);
				body.appendChild(el('div', { class: 'fh-sa-notice' }, [
					el('p', { class: 'fh-sa-notice__lead', text: t('offline', 'No connection.') }),
					bigButton(t('retry', 'Retry'), 'fh-sa-btn--primary', function () { load(key, body, false); })
				]));
			});
		}

		/* A link of this site, or the words alone. */
		function linkOrText(link, text, cls) {
			var href = link && link.url ? own(link.url) : '';
			return href ? el('a', { class: cls, href: href, text: text }) : el('span', { class: cls, text: text });
		}

		function drawToday(data) {
			var out = el('div', { class: 'fh-sa-today' });
			(data.items || []).forEach(function (item) {
				var block = null;
				switch (item.kind) {
					case 'pull': {
						var go = item.link && own(item.link.url);
						block = el('section', { class: 'fh-sa-block fh-sa-pull' + (item.done ? ' is-done' : ''), 'data-kind': 'pull' }, [
							el('h2', { class: 'fh-sa-pull__title', text: item.title || t('pullToday', 'Pull today') }),
							el('p', { class: 'fh-sa-pull__count', text: item.text }),
							item.left ? el('p', { class: 'fh-sa-pull__left', text: item.left }) : null,
							item.unknown ? el('p', { class: 'fh-sa-pull__unknown', text: item.unknown }) : null,
							go ? el('a', { class: 'fh-sa-btn fh-sa-btn--primary fh-sa-pull__open', href: go, text: t('openList', 'Open the list') + ' ›' }) : null
						]);
						break;
					}
					case 'header':
						block = el('section', { class: 'fh-sa-block fh-sa-hero', 'data-kind': 'header' }, [
							el('p', { class: 'fh-sa-headline' + (item.shipDay ? ' is-ship-day' : ''), text: item.text }),
							data.fresh ? el('p', { class: 'fh-sa-fresh', text: data.fresh }) : null
						]);
						break;
					case 'group':
						block = el('section', { class: 'fh-sa-block fh-sa-group', 'data-kind': 'group', 'data-group': item.group }, [
							el('h2', { class: 'fh-sa-linehead', text: item.title })
						].concat((item.lines || []).map(function (line) {
							return el('div', { class: 'fh-sa-line' + (line.tone ? ' is-' + line.tone : '') }, [
								linkOrText(line.link, line.text, 'fh-sa-line__text'),
								line.detail ? el('span', { class: 'fh-sa-line__detail', text: line.detail }) : null,
								(line.links || []).length ? el('span', { class: 'fh-sa-line__links' }, line.links.map(function (l) {
									return own(l.url) ? el('a', { class: 'fh-sa-line__link', href: own(l.url), text: l.text }) : null;
								})) : null
							]);
						})));
						break;
					case 'date':
						block = drawDate(item);
						break;
					case 'more':
						block = el('section', { class: 'fh-sa-block', 'data-kind': 'more' }, [el('p', { class: 'fh-sa-more', text: item.text })]);
						break;
					case 'empty':
						block = el('section', { class: 'fh-sa-block', 'data-kind': 'empty' }, [el('p', { class: 'fh-sa-empty', text: item.text })]);
						break;
				}
				if (block) {
					out.appendChild(block);
				}
			});
			return out;
		}

		// Every date in full — the orders, customers and towns — for everybody the server answers;
		// a number or a line is a link only when the server sent its page (only to those allowed to change things).
		function drawDate(item) {
			var kids = [
				el('h2', { class: 'fh-sa-date__title' }, [item.title, item.shipsToday ? el('span', { class: 'fh-sa-pill', text: t('shipsToday', 'ships today') }) : null]),
				el('p', { class: 'fh-sa-date__sub', text: item.sub }),
				el('div', { class: 'fh-sa-chips' }, (item.chips || []).map(function (chip) {
					var n = parseInt(chip.n, 10) || 0;
					return el('span', { class: 'fh-sa-chip' + (chip.tone ? ' fh-sa-chip--' + chip.tone : '') + (chip.tone && n === 0 ? ' is-zero' : '') }, [
						el('strong', { text: String(n) }),
						' ' + chip.label
					]);
				}))
			];
			if ((item.attention || []).length) {
				kids.push(el('div', { class: 'fh-sa-attention' }, [
					el('h3', { class: 'fh-sa-attention__label', text: t('needsAttention', 'Needs attention') }),
					el('ul', { class: 'fh-sa-attention__list' }, item.attention.map(function (a) {
						return el('li', {}, [linkOrText(a.link, '#' + a.number, 'fh-sa-attention__order'), ' ', el('span', { text: (a.reasons || []).join(' · ') })]);
					}))
				]));
			} else {
				kids.push(el('p', { class: 'fh-sa-allclear', text: t('allClear', 'Nothing needs attention for this date.') }));
			}
			kids.push(el('ul', { class: 'fh-sa-orders' }, (item.orders || []).map(function (o) {
				var bits = [];
				bits.push(linkOrText(o.link, '#' + o.number, 'fh-sa-order__number'));
				if (o.combined) {
					// A combined box: its source orders, as the Today page lists them.
					bits.push(el('span', { class: 'fh-sa-order__sources', text: (o.sources || []).length ? fmt(t('combinedFrom', 'combined: #%s'), o.sources.join(', #')) : t('combinedNone', 'combined box — no live source orders') }));
				}
				bits.push(el('span', { class: 'fh-sa-order__who', text: [o.customer, o.place].filter(function (x) { return !!x; }).join(' · ') }));
				var facts = [fmt(t('fishN', '%d fish'), parseInt(o.fish, 10) || 0)];
				if (o.dry > 0) {
					facts.push(fmt(t('dryGoods', '+%d dry'), o.dry));
				}
				if (o.status) {
					facts.push(o.status);
				}
				if (o.invoice === false) {
					facts.push(t('invoiceOpen', 'no invoice'));
				}
				if (o.tracking === false) {
					facts.push(t('trackingOpen', 'no tracking'));
				}
				if (o.note) {
					facts.push(t('customerNote', 'note'));
				}
				bits.push(el('span', { class: 'fh-sa-order__facts', text: facts.join(' · ') }));
				if (o.weather) {
					bits.push(el('span', { class: 'fh-sa-wx fh-sa-wx--' + o.weather.key, text: o.weather.label + (o.weather.high !== null && o.weather.high !== undefined ? ' · ' + o.weather.high + '°F' : '') + ((o.weather.alerts || []).length ? ' · ' + o.weather.alerts.join(', ') : '') }));
				}
				return el('li', { class: 'fh-sa-order' }, bits);
			})));
			// The date's links (Weather overview for this date, Ship Day pick list) — this site's only.
			var dateLinks = (item.links || []).filter(function (l) { return l && own(l.url); });
			if (dateLinks.length) {
				kids.push(el('p', { class: 'fh-sa-date__links' }, dateLinks.map(function (l) {
					return el('a', { class: 'fh-sa-date__link', href: own(l.url), text: l.text + ' ›' });
				})));
			}
			return el('section', { class: 'fh-sa-block fh-sa-date' + (item.shipsToday ? ' is-ship-day' : ''), 'data-kind': 'date' }, kids);
		}

		function drawBoard(data) {
			var out = el('div', { class: 'fh-sa-board' });
			if (data.tablesOk === false) {
				out.appendChild(el('p', { class: 'fh-sa-notice__lead', text: data.message || t('error', 'Something went wrong. Try again.') }));
				return out;
			}
			out.appendChild(el('p', { class: 'fh-sa-board__date', text: data.date || '' }));
			out.appendChild(el('div', { class: 'fh-sa-counts' }, (data.counts || []).map(function (c) {
				var kids = c.n === null || c.n === undefined ? [c.label] : [el('strong', { text: String(c.n) }), ' ' + c.label];
				var cls = 'fh-sa-count' + (c.tone ? ' fh-sa-count--' + c.tone : '');
				var href = c.open === 'list' ? own(data.listUrl) : '';
				return href ? el('a', { class: cls, href: href }, kids) : el('span', { class: cls }, kids);
			})));
			if (data.fast) {
				out.appendChild(el('p', { class: 'fh-sa-board__fast', text: data.fast }));
			}

			var areas = [];
			var pills = [];
			function pick(key) {
				pills.forEach(function (p) { p.node.classList[p.key === key ? 'add' : 'remove']('is-on'); });
				areas.forEach(function (a) { a.node.hidden = !!key && a.key !== key; });
			}
			var all = { key: '', node: el('button', { type: 'button', class: 'fh-sa-area-pill is-on', text: t('allAreas', 'All'), on: { click: function () { pick(''); } } }) };
			pills.push(all);
			(data.filters || []).forEach(function (f) {
				pills.push({ key: f.key, node: el('button', { type: 'button', class: 'fh-sa-area-pill', text: f.label, on: { click: function () { pick(f.key); } } }) });
			});
			out.appendChild(el('div', { class: 'fh-sa-areafilter' }, pills.map(function (p) { return p.node; })));

			(data.areas || []).forEach(function (area) {
				var node = el('section', { class: 'fh-sa-boardarea', 'data-area': area.key }, [
					el('h2', { class: 'fh-sa-boardarea__title', text: area.label }),
					area.sub ? el('p', { class: 'fh-sa-system__meta', text: area.sub }) : null
				]);
				if (!(area.systems || []).length) {
					node.appendChild(el('p', { class: 'fh-sa-sub', text: t('noTanksArea', 'Nothing set up here.') }));
				}
				(area.systems || []).forEach(function (system) {
					node.appendChild(el('div', { class: 'fh-sa-system', id: system.key ? 'fh-sa-system-' + system.key : null }, [
						el('h3', { class: 'fh-sa-system__title', text: system.label }),
						system.meta ? el('p', { class: 'fh-sa-system__meta', text: system.meta }) : null,
						system.doses ? el('p', { class: 'fh-sa-system__meta', text: system.doses }) : null,
						system.fast ? el('p', { class: 'fh-sa-system__fast', text: system.fast }) : null,
						system.early ? el('p', { class: 'fh-sa-system__fast', text: system.early }) : null,
						system.empty ? el('p', { class: 'fh-sa-sub', text: system.empty }) : null,
						el('div', { class: 'fh-sa-tankgrid' }, (system.tanks || []).map(drawCard))
					]));
				});
				areas.push({ key: area.key, node: node });
				out.appendChild(node);
			});

			if ((data.legend || []).length) {
				out.appendChild(el('details', { class: 'fh-sa-legend' }, [
					el('summary', { text: t('tagsMean', 'What the tags mean') }),
					el('ul', {}, data.legend.map(function (l) {
						return el('li', {}, [el('span', { class: 'fh-sa-badge fh-sa-badge--' + l.key, text: l.label }), ' ' + l.help]);
					}))
				]));
			}
			return out;
		}

		function drawCard(tank) {
			var cls = 'fh-sa-tankcard' + (tank.pastDue ? ' is-pastdue' : '') + (tank.empty ? ' is-empty' : '') + (tank.offline ? ' is-offline' : '');
			var href = own(tank.url);
			// A note that opens a page (an invoice, sent only to those allowed to change things) cannot sit inside a
			// card that is itself a link: such a card stays a box and its number opens the tank instead.
			var noSaleUrl = tank.noSaleUrl ? own(tank.noSaleUrl) : '';
			var linked = !!href && (!!noSaleUrl || (tank.lines || []).some(function (line) {
				return (line.notes || []).some(function (n) { return n && n.url && own(n.url); });
			}));
			var kids = [
				el('div', { class: 'fh-sa-tankcard__head' }, [
					linked ? el('a', { class: 'fh-sa-tankcard__number fh-sa-tankcard__open', href: href, text: String(tank.number) + ' ›' }) : el('span', { class: 'fh-sa-tankcard__number', text: String(tank.number) }),
					el('span', { class: 'fh-sa-tankcard__size', text: tank.size + (tank.offline ? ' · ' + t('offlineTank', 'offline') : '') })
				]),
				tank.name ? el('p', { class: 'fh-sa-tankcard__name', text: tank.name + (tank.day ? ' · ' + tank.day : '') }) : null
			];
			// A temporary tank's details, as the Board's Temporary block prints them.
			if (tank.temp) {
				[tank.purpose, tank.clock, tank.note].forEach(function (words) {
					if (words) {
						kids.push(el('p', { class: 'fh-sa-tankcard__detail', text: words }));
					}
				});
			}
			if (!(tank.lines || []).length) {
				kids.push(el('p', { class: 'fh-sa-tankcard__empty', text: t('empty', 'empty') }));
			} else {
				kids.push(el('ul', { class: 'fh-sa-fishlist' }, tank.lines.map(function (line) {
					return el('li', { class: 'fh-sa-fish' }, [
						el('span', { class: 'fh-sa-fish__name', text: line.species }),
						el('span', { class: 'fh-sa-fish__facts' }, [
							line.size ? el('span', { class: 'fh-sa-fish__size', text: line.size }) : null,
							el('span', { class: 'fh-sa-fish__qty', text: '× ' + line.qty }),
							line.day ? el('span', { class: 'fh-sa-fish__day', text: line.day }) : null
						]),
						el('span', { class: 'fh-sa-fish__tags' }, [
							el('span', { class: 'fh-sa-badge fh-sa-badge--' + line.badge, text: line.badgeLabel }),
							line.second ? el('span', { class: 'fh-sa-tag fh-sa-tag--invoiced', text: line.second }) : null,
							line.unrecorded ? el('span', { class: 'fh-sa-tag fh-sa-tag--muted', text: line.unrecorded }) : null,
							line.action ? el('span', { class: 'fh-sa-tag fh-sa-tag--action', text: line.action }) : null,
							line.unknown ? el('span', { class: 'fh-sa-tag fh-sa-tag--warn', text: t('needsId', 'needs identifying') }) : null
						]),
						notesOf(line)
					]);
				})));
			}
			// The card's foot, as the Board prints it.
			var foot = [
				tank.copper ? el('span', { class: 'fh-sa-cu fh-sa-cu--' + (tank.copperState || 'none'), text: tank.copper }) : null,
				tank.todo ? el('span', { class: 'fh-sa-tankcard__todo', text: tank.todo }) : null,
				tank.due ? el('span', { class: 'fh-sa-tankcard__due', text: tank.due }) : null,
				tank.fast ? el('span', { class: 'fh-sa-tankcard__due', text: tank.fast }) : null,
				tank.early ? el('span', { class: 'fh-sa-tankcard__due', text: tank.early }) : null,
				tank.doses ? el('span', { class: 'fh-sa-tankcard__due', text: tank.doses }) : null,
				tank.noSale ? (noSaleUrl ? el('a', { class: 'fh-sa-tankcard__nosale', href: noSaleUrl, text: tank.noSale + ' ›' }) : el('span', { class: 'fh-sa-tankcard__nosale', text: tank.noSale })) : null
			].filter(function (x) { return !!x; });
			if (foot.length) {
				kids.push(el('p', { class: 'fh-sa-tankcard__foot' }, foot));
			}
			if (linked) {
				return el('div', { class: cls + ' has-links' }, kids);
			}
			return href ? el('a', { class: cls, href: href }, kids) : el('div', { class: cls }, kids);
		}

		/* The notes under a Board line, as the Board tab prints them; "needs identifying" is already a tag. */
		function notesOf(line) {
			var notes = (line.notes || []).filter(function (n) { return n && n.text && n.kind !== 'unknown'; });
			if (!notes.length) {
				return null;
			}
			return el('span', { class: 'fh-sa-fish__notes' }, notes.map(function (n) {
				var cls = 'fh-sa-fish__note' + (n.tone ? ' fh-sa-fish__note--' + n.tone : '');
				var go = n.url ? own(n.url) : '';
				// A past-due note is its short head; the whole sentence is its title (the card opens the tank, where it is said in full).
				return go ? el('a', { class: cls, href: go, text: n.text, title: n.full || null }) : el('span', { class: cls, text: n.text, title: n.full || null });
			}));
		}

		function render(next) {
			state = next;
			// The open building is looked up again in what just arrived: a
			// tile must never show what an older state said about a tank.
			building = state && state.session ? findBuilding(state.home, open) : null;
			if (!building) {
				open = null;
			}
			if (!state || !state.session) {
				// Nobody unlocked any more: no camera over the keypad.
				closeScanner();
			}
			if (!state) {
				showOffline();
				return;
			}
			if (!state.https) {
				notice([t('needsHttps', 'The Shop App needs HTTPS.')]);
				return;
			}
			var want = screenFromHash(root.location.hash);
			if (want && !wantTank && offered(want)) {
				showScreen(want);
				return;
			}
			drawn = '';
			if (!state.enrolled) {
				showNotEnrolled();
				return;
			}
			if (!state.session) {
				showPad();
				return;
			}
			if (wantTank) {
				// Came from a tank label: straight on to that tank.
				var number = wantTank;
				wantTank = 0;
				root.location.replace(tankUrl(number));
				return;
			}
			showHome();
		}

		/* What decides which screen is shown. */
		function signature(st) {
			if (!st) {
				return 'none';
			}
			return [
				st.https ? 1 : 0,
				st.enrolled ? 1 : 0,
				st.hasPeople ? 1 : 0,
				st.pinLength || 0,
				st.session ? st.session.person + '|' + st.session.account : '',
				st.lockout && st.lockout.locked ? 1 : 0,
				st.frontDesk && st.frontDesk.available ? 1 : 0,
				st.wpLogin ? st.wpLogin.name : ''
			].join('~');
		}

		function accept(next) {
			deadline = next && next.session ? deadlineFrom(next.session, Date.now()) : 0;
			if (pad && state && !wantTank && signature(next) === signature(state)) {
				// The keypad is up and nothing changed: what is typed stays typed.
				state = next;
				return;
			}
			render(next);
		}

		function refresh() {
			server.state().then(accept).catch(function () {
				if (!state) {
					showOffline();
				}
			});
		}

		if (!secure()) {
			notice([t('needsHttps', 'The Shop App needs HTTPS.')]);
			return;
		}

		// When the session runs out the screen must stop saying somebody is unlocked.
		root.setInterval(function () {
			if (state && state.session && deadline && Date.now() > deadline) {
				refresh();
			}
		}, 15000);
		document.addEventListener('visibilitychange', function () {
			if (!document.hidden) {
				refresh();
			}
		});
		root.addEventListener('pageshow', function (e) {
			if (e.persisted) {
				refresh();
			}
		});

		// #today / #board: one of the two overview screens; Back on the phone (or Home) returns.
		root.addEventListener('hashchange', function () {
			if (state) {
				render(state);
				root.scrollTo(0, 0);
			}
		});

		root.addEventListener('beforeinstallprompt', function (e) {
			e.preventDefault();
			installEvent = e;
			if (state) {
				render(state);
			}
		});
		root.addEventListener('appinstalled', function () {
			installEvent = null;
			if (state) {
				render(state);
			}
		});

		if ('serviceWorker' in root.navigator && urls.sw) {
			root.navigator.serviceWorker.register(urls.sw, { scope: urls.swScope }).catch(function () { /* the app works without it */ });
		}

		refresh();
	}

	/* ---------------------------------------------------------------- */
	/*  Mode "frontdesk": a tank screen inside the app                   */
	/* ---------------------------------------------------------------- */

	function startFrontDesk() {
		var session = cfg.session || null;
		var deadline = deadlineFrom(session, Date.now());
		var nameNode = el('span', { class: 'fh-sa-bar__name', text: session ? session.person : '' });
		var layer = null;
		var layerPad = null;
		var sheet = null;
		var retryNow = null;
		var waiting = [];     // What waits for a PIN: { then, write }.
		var unsure = null;    // The last save that got no answer: { body, id, at }.

		/* The bar. */
		var bar = el('div', { class: 'fh-sa-bar' }, [
			el('a', { class: 'fh-sa-bar__home', href: urls.app, text: '‹ ' + t('tanks', 'Tanks') }),
			nameNode,
			scanButton('fh-sa-bar__scan'),
			el('button', {
				type: 'button',
				class: 'fh-sa-bar__lock',
				text: t('lock', 'Lock'),
				on: {
					click: function () {
						server.lock().then(function () {
							root.location.href = urls.app;
						}).catch(function () {
							root.location.href = urls.app;
						});
					}
				}
			})
		]);
		document.body.insertBefore(bar, document.body.firstChild);
		document.body.classList.add('fh-sa-inside');

		/* What this tank's water needs today, under the bar. */
		var water = null;
		function drawWater(screen) {
			var wcfg = cfg.water || {};
			if (!wcfg.show) {
				return;
			}
			var today = waterToday(screen);
			if (!today) {
				return;
			}
			var count;
			var tone;
			if (today.total === 0) {
				count = t('waterNothing', 'Nothing due today');
				tone = '';
			} else if (today.left === 0) {
				count = t('waterDone', 'All done for today');
				tone = 'is-done';
			} else {
				count = String(t('waterLeft', '%1$d of %2$d still to do')).replace('%1$d', String(today.left)).replace('%2$d', String(today.total));
				tone = 'is-todo';
			}
			var heading = today.temp ? t('waterTempTitle', 'Today for this tank') : t('waterTitle', 'Today for this water');
			var next = el('section', { class: 'fh-sa-water', 'aria-label': heading }, [
				el('div', { class: 'fh-sa-water__head' }, [
					el('span', { class: 'fh-sa-water__title', text: heading }),
					el('span', { class: 'fh-sa-water__where', text: today.title + (today.dayText ? ' · ' + today.dayText : '') }),
					el('span', { class: 'fh-sa-water__count ' + tone, text: count })
				]),
				el('ul', { class: 'fh-sa-water__list' }, today.items.map(function (item) {
					var line = (item.done ? '✓ ' : '') + item.label + (item.dose && item.label.indexOf(item.dose) === -1 ? ' — ' + item.dose : '') + (item.forText ? ' (' + item.forText + ')' : '');
					return el('li', { class: 'fh-sa-water__item' + (item.done ? ' is-done' : ''), text: line });
				})),
				el('a', { class: 'fh-sa-water__all', href: String(wcfg.listUrl || ''), text: t('waterAll', 'Full list for today ›') })
			]);
			if (water && water.parentNode) {
				water.parentNode.insertBefore(next, water);
				water.parentNode.removeChild(water);
			} else {
				document.body.insertBefore(next, bar.nextSibling);
			}
			water = next;
		}
		function waterFromReply(text) {
			if (!(cfg.water || {}).show) {
				return;
			}
			try {
				var reply = JSON.parse(String(text || ''));
				var data = reply && reply.data ? reply.data : reply;
				if (data && data.screen && data.screen.tank) {
					drawWater(data.screen);
				} else if (data && data.screen && water && water.parentNode) {
					// Back on the picker: no tank, no panel.
					water.parentNode.removeChild(water);
					water = null;
				}
			} catch (e) { /* not JSON: nothing to show */ }
		}
		drawWater(root.fhFrontDesk && root.fhFrontDesk.screen);

		// wp-admin is not part of a shop session: its links would only lead to a login page.
		if (urls.admin) {
			var hide = document.createElement('style');
			hide.textContent = 'a[href^="' + String(urls.admin).replace(/["\\]/g, '') + '"]{display:none !important}';
			document.head.appendChild(hide);
		}

		function contact() {
			if (session && session.mode === 'last_use') {
				deadline = Date.now() + (Number(session.length) || 0) * 1000;
			}
		}

		function adopt(next) {
			session = next;
			deadline = deadlineFrom(next, Date.now());
			nameNode.textContent = next ? next.person : '';
		}

		/* The keypad again, over the page, when the session is gone. */
		function showPin(note, st) {
			if (layer) {
				return;
			}
			closeScanner();
			if (!st || !st.enrolled || !st.hasPeople) {
				// Not a device any more (revoked), or nobody can unlock: the app says which.
				root.location.href = urls.app;
				return;
			}
			layerPad = keypad({
				length: st.pinLength || cfg.pinLength,
				title: t('enterPin', 'Enter your PIN'),
				note: note,
				lockSeconds: st.lockout && st.lockout.locked ? st.lockout.seconds : 0,
				onPin: function (pin) {
					return server.unlock(pin).then(function (reply) {
						if (reply && reply.ok && reply.state && reply.state.session) {
							root.setTimeout(function () { unlocked(reply.state.session); }, 0);
						} else if (reply && reply.code === 'not_enrolled') {
							root.location.href = urls.app;
						}
						return reply;
					});
				}
			});
			layer = el('div', { class: 'fh-sa-layer' }, [
				el('div', { class: 'fh-sa-brand fh-sa-brand--pad', text: t('title', 'FisHotel Shop') }),
				layerPad.node
			]);
			document.body.appendChild(layer);
		}

		/* Ask for the PIN; then() once somebody unlocked on the same account. */
		function askPin(note, then, st, isWrite) {
			if (then) {
				waiting.push({ then: then, write: !!isWrite });
			}
			showPin(note, st);
		}

		function closePin() {
			if (layerPad) {
				layerPad.stop();
				layerPad = null;
			}
			if (layer && layer.parentNode) {
				layer.parentNode.removeChild(layer);
			}
			layer = null;
		}

		/*
		 * An entry was waiting for a PIN and somebody with another account
		 * unlocked: it cannot be saved as theirs, and it is not saved. Say
		 * so — the tank is loaded afresh only when that was read.
		 */
		function lostEntry(next) {
			closePin();
			closeSheet();
			var ok = el('button', { type: 'button', class: 'fh-sa-btn fh-sa-btn--primary', text: t('lostOk', 'OK — enter it again') });
			ok.addEventListener('click', function () { root.location.reload(); });
			sheet = el('div', { class: 'fh-sa-sheet fh-sa-sheet--lost', role: 'alertdialog', 'aria-modal': 'true' }, [
				el('div', { class: 'fh-sa-sheet__box' }, [
					el('h2', { class: 'fh-sa-sheet__title', text: t('lostTitle', 'NOT SAVED') }),
					el('p', { class: 'fh-sa-sheet__why', text: fmt(t('lostWhy', 'The entry that was waiting was made before %s unlocked. It was not saved — enter it again.'), next && next.person ? next.person : '') }),
					ok
				])
			]);
			document.body.appendChild(sheet);
		}

		function unlocked(next) {
			var same = session && next && next.account === session.account;
			if (!same) {
				// Another account: this page's nonce is not theirs, so nothing
				// that waits here can be sent as them. Start the tank afresh —
				// but never drop an entry without a word.
				var lost = waiting.some(function (w) { return w.write; });
				waiting = [];
				if (lost) {
					lostEntry(next);
					return;
				}
				root.location.reload();
				return;
			}
			adopt(next);
			closePin();
			var list = waiting;
			waiting = [];
			list.forEach(function (w) { w.then(true); });
		}

		function checkSession() {
			if (layer) {
				return;
			}
			server.state().then(function (st) {
				if (st && st.session) {
					if (session && st.session.account !== session.account) {
						root.location.reload();
						return;
					}
					adopt(st.session);
				} else if (st) {
					askPin(t('sessionEnded', 'Locked. Enter your PIN to go on.'), null, st);
				}
			}).catch(function () { /* offline: the next action will tell */ });
		}

		root.setInterval(function () {
			if (!layer && deadline && Date.now() > deadline) {
				checkSession();
			}
		}, 15000);
		document.addEventListener('visibilitychange', function () {
			if (!document.hidden && deadline && Date.now() > deadline) {
				checkSession();
			}
		});
		root.addEventListener('pageshow', function (e) {
			if (e.persisted) {
				checkSession();
			}
		});

		/* The sheet: MAY NOT BE SAVED · Retry. */
		function closeSheet() {
			if (sheet && sheet.parentNode) {
				sheet.parentNode.removeChild(sheet);
			}
			sheet = null;
			retryNow = null;
		}

		function openSheet(reason, onRetry, onClose) {
			closeSheet();
			var status = el('p', { class: 'fh-sa-sheet__status', role: 'status' });
			var retry = el('button', { type: 'button', class: 'fh-sa-btn fh-sa-btn--primary fh-sa-sheet__retry', text: t('retry', 'Retry') });
			var back = el('button', { type: 'button', class: 'fh-sa-btn fh-sa-btn--quiet', text: t('keepEditing', 'Back to the entry') });
			retryNow = function () {
				if (retry.disabled) {
					return;
				}
				retry.disabled = true;
				back.disabled = true;
				status.textContent = t('saving', 'Saving…');
				onRetry();
			};
			retry.addEventListener('click', retryNow);
			back.addEventListener('click', function () {
				closeSheet();
				onClose();
			});
			sheet = el('div', { class: 'fh-sa-sheet', role: 'alertdialog', 'aria-modal': 'true' }, [
				el('div', { class: 'fh-sa-sheet__box' }, [
					el('h2', { class: 'fh-sa-sheet__title', text: t('notSaved', 'MAY NOT BE SAVED') }),
					el('p', { class: 'fh-sa-sheet__why', text: reason === 'server' ? t('notSavedServer', 'The site had a problem and may not have saved it.') : t('notSavedWhy', 'No answer came back, so it may not have been saved.') }),
					status,
					retry,
					back
				])
			]);
			document.body.appendChild(sheet);
		}

		// The connection is back while the sheet is open: try at once.
		root.addEventListener('online', function () {
			if (retryNow) {
				retryNow();
			}
		});

		function announce(detail) {
			try {
				document.dispatchEvent(new root.CustomEvent('fhshopapp:savefailed', { detail: detail }));
			} catch (e) { /* an old browser without CustomEvent */ }
		}

		/* Between the page and the network. */
		function guarded(input, init, isWrite) {
			// The very entry that got no answer a moment ago keeps its id: the
			// server may have written it, and then answers instead of writing
			// it a second time. Anything else is a new save with a new id.
			var id = isWrite ? (reuseSaveId(unsure, init.body, Date.now()) || newSaveId()) : '';
			var body = isWrite ? withSaveId(init.body, cfg.saveField || 'fh_save_id', id) : init.body;
			var waits = 0;

			return new Promise(function (resolve, reject) {
				function failed(reason) {
					var detail = { id: id, body: body, reason: reason };
					unsure = { body: init.body, id: id, at: Date.now() };
					announce(detail);
					if (typeof cfg.onSaveFailed === 'function') {
						var taken = null;
						try {
							taken = cfg.onSaveFailed(detail);
						} catch (e) {
							taken = null;
						}
						if (taken && typeof taken.then === 'function') {
							taken.then(resolve, function () { show(reason); });
							return;
						}
					}
					show(reason);
				}

				function show(reason) {
					openSheet(reason, attempt, function () {
						reject(new Error(t('notSavedClosed', 'Not confirmed as saved. Check the connection, then save again — the same entry is written once.')));
					});
				}

				function attempt() {
					var ctl = typeof root.AbortController !== 'undefined' ? new root.AbortController() : null;
					var timer = root.setTimeout(function () {
						if (ctl) {
							ctl.abort();
						}
					}, TIMEOUT_MS);
					var opts = {};
					Object.keys(init).forEach(function (key) { opts[key] = init[key]; });
					opts.body = body;
					if (ctl) {
						opts.signal = ctl.signal;
					}

					nativeFetch(input, opts).then(function (res) {
						root.clearTimeout(timer);
						return res.clone().text().then(function (text) {
							return { res: res, text: text, kind: classifyReply(res.status, text) };
						});
					}).then(function (out) {
						if (out.kind === 'ok') {
							if (isWrite && unsure && unsure.id === id) {
								// Answered: saved (or refused by the page's own
								// rules) — either way no longer in doubt.
								unsure = null;
							}
							closeSheet();
							contact();
							waterFromReply(out.text);
							resolve(out.res);
							return;
						}
						if (out.kind === 'pending' && waits < 15) {
							waits++;
							root.setTimeout(attempt, 2000);
							return;
						}
						if (out.kind === 'signedout') {
							// WordPress did not know this device. Ask the app's own
							// endpoint whether the session is really gone.
							closeSheet();
							server.state().then(function (st) {
								if (st && st.session) {
									// It is live: this answer is the page's own business.
									adopt(st.session);
									resolve(out.res);
									return;
								}
								askPin(isWrite ? fmt(t('sessionEndedSave', 'Locked before it was saved. %s: enter your PIN and it is saved.'), session ? session.person : '') : t('sessionEnded', 'Locked. Enter your PIN to go on.'), function () {
									attempt();
								}, st, isWrite);
							}).catch(function () {
								if (isWrite) {
									failed('offline');
								} else {
									resolve(out.res);
								}
							});
							return;
						}
						if (!isWrite) {
							// A read: the page shows its own message.
							resolve(out.res);
							return;
						}
						failed(out.kind === 'garbled' ? 'offline' : 'server');
					}).catch(function (err) {
						root.clearTimeout(timer);
						if (!isWrite) {
							reject(err);
							return;
						}
						failed('offline');
					});
				}

				attempt();
			});
		}

		if (nativeFetch) {
			root.fetch = function (input, init) {
				var url = typeof input === 'string' ? input : '';
				if (url !== urls.ajax || !init || String(init.method || 'GET').toUpperCase() !== 'POST' || typeof init.body !== 'string') {
					return nativeFetch(input, init);
				}
				var action = bodyAction(init.body);
				if ((cfg.actions || []).indexOf(action) === -1) {
					return nativeFetch(input, init);
				}
				return guarded(input, init, action === cfg.write);
			};
		}
	}

	if (cfg.mode === 'frontdesk') {
		startFrontDesk();
	} else {
		startApp();
	}
})(typeof window !== 'undefined' ? window : globalThis);
