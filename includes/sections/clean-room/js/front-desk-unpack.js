/**
 * Unpack a fish order on the phone (0.46.36) — the Front Desk's Unpack
 * screens. Inlined into the page before js/front-desk.js, which mounts it
 * with its own tools (the status line, the bar, the requests) when the
 * page is opened with &unpack=<order id> or &unpack=waiting, or from the
 * tank picker's "Unpack 2026-14" rows and the Arrival sheet's band.
 *
 * One bag at a time: tap the fish in the list, or press Say a bag (Type a
 * bag where the browser has no speech recognition) and say it. The bag
 * sheet reads back in big letters what will be written — the line, how
 * many, the size the inches land on, the dead, the tank(s) — and waits
 * for the one big Yes. Nothing is written before Yes; a spoken "yes" is
 * never taken; there is no countdown. Each bag carries a key made when
 * its sheet opens and kept across a retry, so a lost answer sent again is
 * written once. The server checks everything again (Unpack_Bag).
 *
 * The pure helpers (sizeRange, sizeFor, bagDraft, bagReadback,
 * listGroups, lineText, speechText, bagKey, bagFields) are exported for
 * tests/front-desk-unpack.test.js; sizeRange / sizeFor are the twins of
 * the server's Parser::size_range() / size_for_inches()
 * (tests/fixtures/unpack-sizes.json holds both answers).
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

/* global module */
(function (root) {
	'use strict';

	/* ---------------------------------------------------------------- */
	/*  Pure helpers                                                     */
	/* ---------------------------------------------------------------- */

	/**
	 * The owner's decision 4 (0.46.36), as on the server
	 * (Parser::BOUNDARY_PICKS_SMALLER): exactly on the line between two
	 * sizes, the smaller one — the other a tap away.
	 */
	var BOUNDARY_PICKS_SMALLER = true;

	/**
	 * The bag sheet's inch choices (0.46.38.1: one list). Its largest is the
	 * server's Unpack_Parser::MAX_INCH_CHOICE: a size said in two digits above
	 * it ("24 inch") is asked about as "2 fish · 4 in?" (splitChoices()).
	 */
	var INCH_CHOICES = [1, 2, 3, 4, 5, 6, 7, 8];

	/**
	 * A Y-m-d day moved by whole days (pure; dates as text, no clock).
	 *
	 * @param {string} ymd
	 * @param {number} n
	 * @return {string} '' for no day.
	 */
	function addDays(ymd, n) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
		if (!m) {
			return '';
		}
		var d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3] + (n || 0)));
		return d.toISOString().slice(0, 10);
	}

	/**
	 * Whole days from a Received day to today (pure): 0 for today, a day
	 * still to come or no day — Unpack::days_ago()'s twin.
	 *
	 * @param {string} received
	 * @param {string} today
	 * @return {number}
	 */
	function daysAgo(received, today) {
		if (!addDays(received, 0) || !addDays(today, 0) || received >= today) {
			return 0;
		}
		var a = /^(\d{4})-(\d{2})-(\d{2})$/.exec(received);
		var b = /^(\d{4})-(\d{2})-(\d{2})$/.exec(today);
		return Math.round((Date.UTC(+b[1], +b[2] - 1, +b[3]) - Date.UTC(+a[1], +a[2] - 1, +a[3])) / 86400000);
	}

	/**
	 * "Received 12-14-26, 4 days ago" when the Received day is more than one
	 * day back, else '' (pure) — Unpack::late_note()'s twin (0.46.38.1).
	 *
	 * @param {string} received
	 * @param {string} today
	 * @param {function(string):string} [us] The date as a person reads it.
	 * @return {string}
	 */
	function lateNote(received, today, us) {
		var n = daysAgo(received, today);
		if (n <= 1) {
			return '';
		}
		return 'Received ' + (us || function (v) { return v; })(received) + ', ' + n + ' days ago';
	}

	/**
	 * The inches a size label holds: [low, high] (high Infinity for "and
	 * up"), or null for a size in words. Parser::size_range()'s twin.
	 *
	 * @param {string} label
	 * @return {number[]|null}
	 */
	function sizeRange(label) {
		var l = String(label || '').toLowerCase().replace(/[”″“]|''/g, '"');
		var num = '(\\d+(?:\\.\\d+)?)';
		var inch = '\\s*(?:"|in\\b|inch(?:es)?\\b)?\\s*';
		var m = new RegExp(num + inch + '(?:-|–|—|to)\\s*' + num + inch).exec(l);
		if (m) {
			return [parseFloat(m[1]), parseFloat(m[2])];
		}
		m = new RegExp(num + inch + '\\+').exec(l) || new RegExp('(?:over|above|plus)\\s*' + num).exec(l);
		if (m) {
			return [parseFloat(m[1]), Infinity];
		}
		m = new RegExp('(?:under|<|up to|below)\\s*' + num).exec(l);
		if (m) {
			return [0, parseFloat(m[1])];
		}
		m = new RegExp('^\\s*' + num + '\\s*(?:"|in\\b|inch(?:es)?\\b)').exec(l);
		if (m) {
			return [parseFloat(m[1]), parseFloat(m[1])];
		}
		return null;
	}

	/**
	 * The standard size a fish measured in inches belongs to (the server's
	 * Parser::size_for_inches()): the one size that holds it; on the line
	 * between two, the smaller; none or more: ask.
	 *
	 * @param {number} inches
	 * @param {Object[]} sizes slug, label.
	 * @return {{inches: number, slug: string, label: string, options: Object[], ask: boolean}}
	 */
	function sizeFor(inches, sizes) {
		inches = Number(inches);
		var hold = [];
		(sizes || []).forEach(function (s) {
			var r = sizeRange(s.label);
			if (r && inches >= r[0] && inches <= r[1]) {
				hold.push({ slug: String(s.slug), label: String(s.label), low: r[0], high: r[1] });
			}
		});
		var out = { inches: inches, slug: '', label: '', options: hold.map(function (h) { return { slug: h.slug, label: h.label }; }), ask: true };
		if (hold.length === 1) {
			out.slug = hold[0].slug;
			out.label = hold[0].label;
			out.ask = false;
		} else if (hold.length === 2 && BOUNDARY_PICKS_SMALLER) {
			var sorted = hold.slice().sort(function (a, b) { return a.low - b.low; });
			if (inches === sorted[0].high && inches === sorted[1].low) {
				out.slug = sorted[0].slug;
				out.label = sorted[0].label;
				out.ask = false;
			}
		}
		return out;
	}

	/** Inches as a person reads them: 6, 2.5. */
	function inchText(n) {
		return String(parseFloat(Number(n).toFixed(2)));
	}

	/**
	 * A new key for a bag: letters and digits (the server takes 6–32).
	 *
	 * @param {function():number} [rand] Math.random by default.
	 * @return {string}
	 */
	function bagKey(rand) {
		var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
		var r = rand || Math.random;
		var out = '';
		for (var i = 0; i < 12; i++) {
			out += chars.charAt(Math.floor(r() * chars.length) % chars.length);
		}
		return out;
	}

	/**
	 * A line's row on the list: "Yellow tang · 2-3\" · 6 ordered",
	 * "2 of 3 in (Tank 513)", "6 expected".
	 *
	 * @param {Object} line A line of the screen.
	 * @return {string}
	 */
	function lineText(line) {
		var bits = [String(line.name)];
		if (line.size) {
			bits.push(String(line.size));
		}
		if (line.state === 'in') {
			bits.push(line.in + ' of ' + Math.max(line.in, line.expected) + ' in' + (line.tank ? ' (Tank ' + line.tank + ')' : ''));
		} else if (line.state === 'none') {
			bits.push(line.notOrdered ? 'not ordered' : line.ordered + ' ordered');
		} else if (line.typed) {
			bits.push(line.expected + ' expected');
		} else {
			bits.push(line.notOrdered ? 'not ordered' : line.ordered + ' ordered');
		}
		return bits.join(' · ');
	}

	/**
	 * The list's three folds: still to unpack (waiting, and lines in but
	 * short of what they expect — those stay there, grey), in, did not
	 * come; filtered by the words typed (name, scientific name, the
	 * supplier's wording, the code).
	 *
	 * @param {Object[]} lines The screen's lines.
	 * @param {string} filter
	 * @return {{waiting: Object[], in: Object[], none: Object[]}}
	 */
	function listGroups(lines, filter) {
		var words = String(filter || '').toLowerCase().split(/\s+/).filter(Boolean);
		var out = { waiting: [], in: [], none: [] };
		(lines || []).forEach(function (line) {
			var hay = [line.name, line.sci, line.written, line.code, line.size].join(' ').toLowerCase();
			for (var i = 0; i < words.length; i++) {
				if (hay.indexOf(words[i]) === -1) {
					return;
				}
			}
			if (line.state === 'waiting') {
				out.waiting.push(line);
			} else if (line.state === 'in') {
				out.in.push(line);
				if (line.in < line.expected) {
					out.waiting.push(Object.assign({}, line, { short: true }));
				}
			} else {
				out.none.push(line);
			}
		});
		return out;
	}

	/**
	 * A speech error in plain words.
	 *
	 * @param {string} code The recogniser's error.
	 * @param {Object} strings i18n.
	 * @return {string}
	 */
	function speechText(code, strings) {
		var s = strings || {};
		if (code === 'network') {
			return s.speechNetwork || 'Voice needs a connection here. Tap the fish in the list, or use the keyboard\'s mic.';
		}
		if (code === 'not-allowed' || code === 'service-not-allowed') {
			return s.speechDenied || 'The phone did not allow the microphone. Allow it in the browser\'s settings, or tap the fish in the list.';
		}
		return s.noSpeechHeard || 'Nothing heard. Tap Say a bag and speak.';
	}

	/**
	 * Decision 4 beside the order: inches exactly on the line between two
	 * sizes take the size typed on the order's line when it is one of the
	 * two (a first bag — also the first bag again after an Undo emptied the
	 * line; a later bag goes in at its group's size anyway), else the
	 * smaller one (sizeFor()). The other is still a tap away.
	 *
	 * @param {Object|null} size sizeFor() / the server's size.
	 * @param {Object|null} line The screen's line (sizeSlug).
	 * @return {Object|null}
	 */
	function keepLineSize(size, line) {
		if (!size || size.ask || !line || !isFirstBag(line) || !line.sizeSlug || (size.options || []).length < 2 || size.slug === line.sizeSlug) {
			return size;
		}
		var mine = (size.options || []).filter(function (o) { return o.slug === line.sizeSlug; })[0];
		return mine ? { inches: size.inches, slug: mine.slug, label: mine.label, options: size.options, ask: false, byLine: true } : size;
	}

	/**
	 * Whether a bag of this line is its FIRST bag (0.46.37): the server
	 * says so on every line (firstBag: no group, or its group was emptied —
	 * Orders::emptied_lines()), so the phone and the server never take one
	 * bag two ways. A first bag stores its own size; a later bag joins the
	 * line's group. A screen without the field (a page drawn before): the
	 * line has no fish in (waiting, or did not come).
	 *
	 * @param {Object|null} line
	 * @return {boolean}
	 */
	function isFirstBag(line) {
		if (!line) {
			return true;
		}
		if (typeof line.firstBag === 'boolean') {
			return line.firstBag;
		}
		return line.state !== 'in';
	}

	/**
	 * The once-per-order question's first answers: the order's Received day
	 * whenever a bag may still take it (0.46.38.1: up to 14 days back —
	 * o.earliest; a screen from before says o.yesterday), else today.
	 * Start QT late ticked with the order's QT start (a day kept for the
	 * order) while that day is today or still to come and later than the
	 * Received day (the server reads the kept day on the day itself too:
	 * Qt_Start::order_day()); else with the desk's saved Start QT late
	 * (o.qtPending, 0.46.38.1) when it falls from that Received day up to
	 * QT_START_MAX_LATE days after it — a day already over included.
	 *
	 * @param {Object} o     The screen's order (received, earliest, yesterday, qtStart, qtPending, qtMax).
	 * @param {string} today Y-m-d.
	 * @return {{received: string, qtLate: boolean, qtStart: string}}
	 */
	function whenDefaults(o, today) {
		o = o || {};
		var earliest = String(o.earliest || o.yesterday || '');
		var received = o.received && o.received >= earliest && o.received <= today ? String(o.received) : String(today);
		var late = !!(o.qtStart && String(o.qtStart) >= today && String(o.qtStart) > received);
		var day = late ? String(o.qtStart) : '';
		if (!late && o.qtPending && String(o.qtPending) > received && (!o.qtMax || String(o.qtPending) <= addDays(received, o.qtMax))) {
			late = true;
			day = String(o.qtPending);
		}
		return { received: received, qtLate: late, qtStart: day };
	}

	/**
	 * "QT started " for a day today or over, else "QT starts " (pure,
	 * 0.46.38.1; the server's Qt_Start::phrase()).
	 *
	 * @param {string} day
	 * @param {string} today
	 * @return {string}
	 */
	function qtWord(day, today) {
		return day && today && String(day) <= String(today) ? 'QT started ' : 'QT starts ';
	}

	/**
	 * The question's day buttons (pure, 0.46.38.1): the order's own Received
	 * day first — one tap — whenever a bag may still take it and it is not
	 * today, then today. A day still to come is never offered.
	 *
	 * @param {Object} o     The screen's order (received, earliest, yesterday).
	 * @param {string} today Y-m-d.
	 * @return {Array<{value: string, own: boolean}>}
	 */
	function whenChoices(o, today) {
		o = o || {};
		var earliest = String(o.earliest || o.yesterday || '');
		var out = [];
		if (o.received && o.received !== today && o.received >= earliest && o.received < today) {
			out.push({ value: String(o.received), own: true });
		}
		out.push({ value: String(today), own: false });
		return out;
	}

	/**
	 * What the question says under the day picked (pure, 0.46.38.1): how long
	 * ago it was, and — when the order already has another Received day — that
	 * the answer moves it. Lines: { text, warn }.
	 *
	 * @param {Object} o       The screen's order (received).
	 * @param {string} picked  The day picked.
	 * @param {string} today   Y-m-d.
	 * @param {function(string):string} [us]
	 * @return {Array<{text: string, warn: boolean}>}
	 */
	function whenNotes(o, picked, today, us) {
		us = us || function (v) { return v; };
		var out = [];
		var late = lateNote(picked, today, us);
		if (late) {
			out.push({ text: late + '. The fish are put in dated that day.', warn: true });
		}
		if (o && o.received && picked && o.received !== picked && o.earliest && o.received < o.earliest) {
			// Past 14 days (0.46.38.1 review): going on is not "late" — said plainly, the fish become new fish.
			out.push({ text: 'Going on makes them new fish: the order\'s Received date moves from ' + us(o.received) + ' to ' + us(picked) + ', and their QT days count from ' + us(picked) + '.', warn: true });
		} else if (o && o.received && picked && o.received !== picked) {
			out.push({ text: 'This changes the order\'s Received date from ' + us(o.received) + ' to ' + us(picked) + '.', warn: true });
		}
		return out;
	}

	/**
	 * Why the Start QT late day cannot be taken, in full (pure, 0.46.38.1
	 * review): shown under the dates as soon as it is so, not only in the
	 * bar after Go on. '' when the day is fine or Start QT late is off.
	 *
	 * @param {Object} w The form: received, qtLate, qtStart.
	 * @param {number} qtMax Days QT may start after Received.
	 * @param {Function} [us] YYYY-MM-DD → MM-DD-YY.
	 * @return {string}
	 */
	function qtNote(w, qtMax, us) {
		us = us || function (v) { return v; };
		if (!w || !w.qtLate || !w.qtStart || !w.received) {
			return '';
		}
		if (w.qtStart < w.received) {
			return 'QT cannot start before the fish were received (' + us(w.received) + '). Change the QT day or the day they came in.';
		}
		if (w.qtStart > addDays(w.received, qtMax)) {
			return 'QT can start at most ' + qtMax + ' days after the fish were received (' + us(w.received) + ').';
		}
		return '';
	}

	/**
	 * The size a LATER bag goes in at: its group's (the line's when the
	 * screen did not say).
	 *
	 * @param {Object} line
	 * @return {{slug: string, label: string}}
	 */
	function groupSize(line) {
		if (line && typeof line.groupSize === 'string') {
			return { slug: line.groupSize, label: line.groupSize ? String(line.groupSizeLabel || line.groupSize) : '' };
		}
		return { slug: String((line && line.sizeSlug) || ''), label: line && line.sizeSlug ? String(line.size || line.sizeSlug) : '' };
	}

	/**
	 * The day a bag's fish start QT, as the server will store it ('' = the
	 * Received day; '' too when no fish lives) — Unpack_Bag::would_store()'s
	 * twin. A first bag: the once-per-order answer while nothing of the
	 * order is in, else the order's QT start; a later bag: its group's; a
	 * later bag into a group with no fish and no QT start of its own: the
	 * order's.
	 *
	 * @param {Object} d The draft.
	 * @param {Object|null} line
	 * @param {Object} ctx order, when, today.
	 * @return {string}
	 */
	function bagQt(d, line, ctx) {
		ctx = ctx || {};
		var o = ctx.order || {};
		var qty = parseInt(d.qty, 10) || 0;
		var dead = Math.min(parseInt(d.dead, 10) || 0, qty);
		if (qty - dead <= 0) {
			return '';
		}
		var w = ctx.when || null;
		var answered = !!(o.nothingIn && w && w.received);
		var day = (answered ? w.received : '') || o.received || ctx.today || '';
		var orderQt = answered ? (w.qtLate && w.qtStart ? String(w.qtStart) : '') : String(o.qtStart || '');
		if (isFirstBag(line)) {
			return orderQt && orderQt !== day ? orderQt : '';
		}
		if ((parseInt(line.live, 10) || 0) > 0 || line.groupOwnQt) {
			return String(line.groupQt || '');
		}
		return orderQt && orderQt !== String(line.groupReceived || day) ? orderQt : '';
	}

	/**
	 * The tap that teaches the words heard to one line (only on that tap):
	 * 'Remember "blond nose" for Blonde Naso Tang'.
	 *
	 * @param {string} alias The words heard.
	 * @param {string} name  The line's fish.
	 * @param {Object} strings i18n.
	 * @return {string}
	 */
	function rememberText(alias, name, strings) {
		var s = strings || {};
		return String(s.rememberFor || 'Remember "%1$s" for %2$s').replace('%1$s', String(alias)).replace('%2$s', String(name));
	}

	/**
	 * A bag to read back, from what the server read in a sentence
	 * (Unpack_Parser) and the line it found. Nothing said = 1 fish; "both /
	 * all dead" = every fish; a tank said without its count takes the live
	 * fish the others do not; no tank said = the line's tank (its group's,
	 * else the one offered), marked "chosen by itself".
	 *
	 * A tank page's own tank (0.46.38.1: the Unpack screen opened from a tank's
	 * QR code) is the tank when none is said, before the line's: "the tank you
	 * scanned". A size heard in two digits above the inch choices comes with
	 * read.split (the server's Unpack_Parser::split_reading()): the draft keeps
	 * it until one reading is tapped (applySplit()).
	 *
	 * @param {Object} read The server's read.
	 * @param {Object|null} line The screen's line (null = a fish not on the order).
	 * @param {number} [pageTank] The tank page the screen was opened from (0 = none).
	 * @return {Object} The draft.
	 */
	function bagDraft(read, line, pageTank) {
		read = read || {};
		var parts = (read.parts || []).map(function (p) { return { tank: parseInt(p.tank, 10), qty: p.qty === null || typeof p.qty === 'undefined' ? null : parseInt(p.qty, 10) }; });
		var known = 0;
		var open = 0;
		parts.forEach(function (p) {
			if (p.qty === null) {
				open++;
			} else {
				known += p.qty;
			}
		});
		var dead = read.dead === null || typeof read.dead === 'undefined' ? 0 : parseInt(read.dead, 10);
		var qty = read.qty === null || typeof read.qty === 'undefined' ? null : parseInt(read.qty, 10);
		if (qty === null) {
			qty = open === 0 && known > 0 ? known + dead : Math.max(1, known + dead);
		}
		if (read.dead_all) {
			dead = qty;
		}
		var alive = Math.max(0, qty - dead);
		if (open === 1) {
			parts.forEach(function (p) {
				if (p.qty === null) {
					p.qty = Math.max(0, alive - known);
				}
			});
		}
		var auto = false;
		var here = false;
		if (!parts.length && alive > 0 && (line || pageTank) && !(read.unknown_tanks || []).length && !(read.not_spa || []).length) { // A tank said that cannot take them: asked, never replaced.
			var tank = pageTank || (line && (line.tank || line.suggest));
			if (tank) {
				parts.push({ tank: tank, qty: alive });
				here = !!pageTank;
				auto = !pageTank && !(line && line.tank);
			}
		}
		var size = keepLineSize(read.size || null, line);
		return {
			split: read.split ? read.split : null,
			tankHere: here,
			lineId: line ? line.id : 0,
			species: line ? '' : String(read.not_on_order || ''),
			qty: qty,
			dead: Math.min(dead, qty),
			inches: read.inches === null || typeof read.inches === 'undefined' ? null : Number(read.inches),
			size: size ? { slug: String(size.slug || ''), label: String(size.label || ''), options: size.options || [], ask: !!size.ask, byLine: !!size.byLine } : null,
			parts: parts,
			tankAuto: auto,
			unknownTanks: read.unknown_tanks || [],
			notSpa: read.not_spa || [],
			heard: String(read.heard || '')
		};
	}

	/**
	 * What the bag sheet reads back, before anything is written (pure).
	 *
	 * @param {Object} d The draft.
	 * @param {Object|null} line The line (null = a fish not on the order).
	 * @param {Object} ctx order (ref, received, nothingIn, maxTanks, qtStart, dosing), today, tanks (number, count,
	 *                     empty), usDate, when (the once-per-order answer).
	 * @return {{head: string, lines: Object[], error: string, fix: Object|null, stored: Object}}
	 *         lines: { text, warn }; error: what stops Yes; fix: { qty } — "the bag held N";
	 *         stored: what Yes stores (size, qty, dead, tanks, qt) — posted as the bag's readback.
	 */
	function bagReadback(d, line, ctx) {
		ctx = ctx || {};
		var order = ctx.order || {};
		var us = ctx.usDate || function (v) { return v; };
		var out = { head: '', lines: [], error: '', fix: null };
		var add = function (text, warn) { out.lines.push({ text: text, warn: !!warn }); };
		out.head = line ? 'Line ' + line.no + ' · ' + line.name + (line.size ? ' (' + line.size + ')' : '') : String(d.species || 'A fish') + ' (not on the order)';

		var qty = parseInt(d.qty, 10) || 0;
		var dead = Math.min(parseInt(d.dead, 10) || 0, qty);
		var alive = qty - dead;
		var what = qty + (qty === 1 ? ' fish' : ' fish');
		var first = isFirstBag(line);
		var measured = d.inches !== null && typeof d.inches !== 'undefined';
		if (line && !first) {
			// A later bag goes in at its group's size (decision 6): the measurement, never "→ size" — that
			// reads as a promise. Its size is named only when it is the group's.
			var own = groupSize(line);
			if (measured) {
				what += ' · ' + inchText(d.inches) + ' in';
			}
			if (d.size && d.size.label && !d.size.ask && own.slug && d.size.slug === own.slug) {
				what += ' · size ' + d.size.label;
			}
		} else if (measured && d.size && d.size.label) {
			what += ' · ' + inchText(d.inches) + ' in → size ' + d.size.label;
		} else if (d.size && d.size.label) {
			what += ' · size ' + d.size.label;
		} else if (measured) {
			what += ' · ' + inchText(d.inches) + ' in';
		}
		if (line && line.size && d.size && d.size.label && first && line.sizeSlug !== d.size.slug) {
			what += '  (the order said ' + line.size + ')';
		}
		if (d.split) {
			what = 'Heard "' + inchText(d.inches) + ' inch"'; // Nothing is read back as stored until one reading is tapped.
		}
		add(what, false);

		if (d.split) {
			// "24 inch" (0.46.38.1): one question only — which reading — never a size question for 24 in as well.
			add('Did you say ' + splitChoices(d.split).map(function (c) { return c.label; }).join(', or ') + '?', true);
		} else if (d.size && d.size.ask && d.inches !== null && typeof d.inches !== 'undefined') {
			add((d.size.options || []).length ? inchText(d.inches) + ' in fits ' + d.size.options.map(function (o) { return o.label; }).join(' and ') + '. Pick a size:' : inchText(d.inches) + ' in: no single size on the list holds it. Pick a size:', true);
		} else if (d.size && (d.size.options || []).length > 1 && d.size.label) {
			var both = d.size.options.slice().sort(function (a, b) { return ((sizeRange(a.label) || [0])[0]) - ((sizeRange(b.label) || [0])[0]); });
			var smaller = both[0].slug === d.size.slug;
			add(inchText(d.inches) + ' inches is on the line between ' + both.map(function (o) { return o.label; }).join(' and ') + ': ' + (d.size.byLine ? 'the size the order says. The other is a tap away.' : (smaller ? 'the smaller. The other is a tap away.' : 'you picked ' + d.size.label + '.')), true);
		}
		var gs = line && !first ? groupSize(line) : null;
		if (gs && d.size && d.size.slug && !d.size.ask && d.size.slug !== gs.slug) {
			// Decision 6: a later bag goes in at its group's size; its inches go in its history.
			add('Line ' + line.no + (gs.slug ? ' went in as ' + gs.label : ' went in with no size') + ' (its first bag). This bag measured ' + (d.inches !== null && typeof d.inches !== 'undefined' ? inchText(d.inches) + ' in (' + d.size.label + ')' : d.size.label) + '. It goes in ' + (gs.slug ? 'as ' + gs.label : 'with no size') + '.', true);
		} else if (gs && !(d.size && d.size.slug) && gs.slug !== String(line.sizeSlug || '')) {
			add('It goes in ' + (gs.slug ? 'as ' + gs.label : 'with no size') + ' (the size of its group).', true);
		}

		if (qty > 0 && dead === qty) {
			add(dead + ' dead on arrival. All dead — nothing goes in a tank.', true);
		} else if (dead > 0) {
			add(dead + ' dead on arrival', false);
		}

		var qt = bagQt(d, line, ctx);
		if (qt) {
			// The day these fish start QT whenever it is not the Received day — what Yes stores.
			var dayIn = (order.nothingIn && ctx.when && ctx.when.received) || order.received || ctx.today;
			add((ctx.today && qt <= ctx.today ? 'QT started ' : 'QT starts ') + us(qt) + (dayIn ? ' (Received ' + us(dayIn) + ')' : '') + '.', true);
		}

		var placed = 0;
		var tanks = {};
		(ctx.tanks || []).forEach(function (t) { tanks[t.number] = t; });
		var parts = (d.parts || []).filter(function (p) { return p && p.tank; });
		parts.forEach(function (p) { placed += parseInt(p.qty, 10) || 0; });
		if (alive > 0 && parts.length) {
			add((parseInt(parts[0].qty, 10) || 0) + ' into Tank ' + parts[0].tank, false);
			if (parts.length > 1) {
				add('Then ' + parts.slice(1).map(function (p) { return (parseInt(p.qty, 10) || 0) + ' into Tank ' + p.tank; }).join(' and ') + '.', false);
			}
			if (d.tankAuto) {
				add('Tank ' + parts[0].tank + ' — chosen by itself: ' + (tanks[parts[0].tank] && tanks[parts[0].tank].empty ? 'an empty Spa tank' : 'the tank offered for this line') + '. Tap another if not.', true);
			} else if (d.tankHere && parts.length === 1 && line && line.tank && line.tank !== parts[0].tank) {
				// A later bag of a line whose fish are in another tank (0.46.38.1 review): said, never quietly split.
				add('Tank ' + parts[0].tank + ' — the tank you scanned. This line\'s fish are in Tank ' + line.tank + ': this bag starts a group of its own in ' + parts[0].tank + '. Tap ' + line.tank + ' if not.', true);
			} else if (d.tankHere && parts.length === 1) {
				add('Tank ' + parts[0].tank + ' — the tank you scanned. Tap another if not.', false);
			}
			parts.forEach(function (p) {
				var t = tanks[p.tank];
				if (t && order.buildingId && !sameBuilding(t.buildingId, order.buildingId)) {
					add('Tank ' + p.tank + ' is in ' + (t.label || 'another building') + '. Fish order ' + order.ref + ' is for ' + (order.building || 'another building') + '.', true);
				}
			});
			parts.forEach(function (p) {
				var t = tanks[p.tank];
				if (t && !t.empty && !(line && line.tank === p.tank)) {
					add('Tank ' + p.tank + ' already holds ' + t.count + (t.count === 1 ? ' group.' : ' groups.'), false);
				}
			});
			if ((qt || ctx.qtLate) && order.dosing) {
				// Decision 3, warn only: QT starts late, yet the water of that building is being dosed already.
				var said = {};
				parts.forEach(function (p) {
					var sentence = order.dosing[String(p.tank)];
					if (sentence && !said[sentence]) {
						said[sentence] = true;
						add(sentence, true);
					}
				});
			}
		}

		(d.unknownTanks || []).forEach(function (n) {
			out.error = out.error || 'Tank ' + n + ' is not in the layout. Pick a tank.';
		});
		(d.notSpa || []).forEach(function (n) {
			out.error = out.error || 'Tank ' + n + ' is a Clean Room tank. Bags go into a Spa tank.';
		});
		if (!out.error && qty < 1) {
			out.error = 'How many were in the bag?';
		}
		if (!out.error && alive > 0 && !parts.length) {
			out.error = 'Which tank? Pick one.';
		}
		if (!out.error && parts.length > (order.maxTanks || 6)) {
			out.error = 'A bag goes into at most ' + (order.maxTanks || 6) + ' tanks. Use Split on the order page for more.';
		}
		var blank = (d.parts || []).filter(function (p) { return p && !p.tank; }).length;
		if (!out.error && alive > 0 && parts.length && blank) {
			out.error = 'Pick the tank for the other ' + (alive - placed === 1 ? 'fish' : (alive - placed) + ' fish') + '.'; // "+ Another tank" just pressed: no count to fix yet.
		}
		var empty = (d.parts || []).filter(function (p) { return p && p.tank && (parseInt(p.qty, 10) || 0) < 1; })[0];
		if (!out.error && alive > 0 && empty) {
			// The server refuses a tank with no fish (Unpack::check_numbers()): Yes is not offered for it.
			out.error = 'Tank ' + empty.tank + ' gets no fish. Each tank needs at least 1 — use − on another tank.';
		}
		if (!out.error && alive > 0 && parts.length && placed !== alive) {
			out.error = dead + ' dead and ' + placed + ' in tanks makes ' + (dead + placed) + ' — the bag held ' + qty + '. Fix the numbers.';
			if (placed > 0) {
				out.fix = { qty: dead + placed };
			}
		}
		if (!out.error && d.size && d.size.ask) {
			out.error = 'Pick a size, or Not measured.';
		}
		if (d.split) {
			// "24 inch" may be "two four inch" (0.46.38.1): never taken — one reading is tapped first.
			out.error = 'Tap what you said.';
		}

		if (line) {
			var before = line.state === 'in' ? line.in : 0;
			var after = before + qty;
			var expected = Math.max(line.expected, 0);
			if (line.state === 'in' && line.desk) {
				add('Line ' + line.no + ' was checked in at the desk already (' + line.in + ' in' + (line.tank ? ' Tank ' + line.tank : '') + '). This bag adds to it.', true);
			} else if (!first) {
				add('Another bag of this line: ' + after + ' of ' + Math.max(after, expected) + ' in after this.', false);
				if (line.state !== 'in' && (parseInt(line.live, 10) || 0) > 0) {
					// Its bag was taken back after a count: the fish the count found are still in its group.
					var held = parseInt(line.live, 10);
					add('Its group already holds ' + held + ' fish that no bag brought (a count). This bag adds to ' + (held === 1 ? 'it' : 'them') + '.', true);
				}
			} else {
				add('First bag of this line · ' + after + ' of ' + Math.max(after, expected) + ' in after this', false);
			}
			if (expected > 0 && after > expected) {
				add('That makes ' + after + ' — the order said ' + expected + '.', true);
			}
		} else {
			add('Added as a fish that was not ordered (no cost yet — type it on the order page if the supplier charged for it).', true);
		}
		if (d.split) {
			// "24 inch": no count, tank or "of N" until one reading is tapped — they would contradict the question.
			out.lines = out.lines.slice(0, 2);
		}
		if (order.nothingIn && !order.received && !ctx.received) {
			add('This order has no Received date yet — it becomes today, ' + us(ctx.today) + '.', true);
		}
		var dayOf = (order.nothingIn && ctx.when && ctx.when.received) || order.received || '';
		var late = lateNote(dayOf, ctx.today, us);
		if (late) {
			// Fish confirmed days after they came in (0.46.38.1): said every time, never silently.
			add(late + ' — these fish go in dated ' + us(dayOf) + '.', true);
		}
		if (order.ref) {
			// Which order the bag goes on, every time (0.46.38.1 review): a tank screen lists more than one.
			add('Fish order ' + order.ref + ' · Received ' + us(dayOf || ctx.today), false);
		}
		if (d.heard) {
			add('You said: "' + d.heard + '"', false);
		}
		// What Yes stores, as read back above: posted with the bag, so the server writes nothing that differs.
		var size = first ? (d.size && d.size.slug && !d.size.ask ? { slug: String(d.size.slug) } : { slug: String((line && line.sizeSlug) || '') }) : gs;
		out.stored = {
			size: size.slug,
			qty: qty,
			dead: dead,
			tanks: alive > 0 ? parts.map(function (p) { return { tank: parseInt(p.tank, 10), qty: parseInt(p.qty, 10) || 0 }; }) : [],
			qt: qt
		};
		return out;
	}

	/**
	 * The fish orders waiting, as a tank screen lists them (pure, 0.46.38.1
	 * review): with a Spa tank scanned (its building > 0), the orders of that
	 * building or of none come first and carry the tank; an order of another
	 * building comes last, marked with its building, and opens without the
	 * tank — one tap never puts fish on another building's order. With no
	 * tank: the list as it is, newest Received first.
	 *
	 * A scanned tank with no building carries itself to every order, as
	 * sameBuilding() says.
	 *
	 * @param {Array} list The orders waiting (Unpack_Bag::waiting_orders(): buildingId, building).
	 * @param {number} tankBuilding The scanned tank's building id (0 = none).
	 * @param {boolean} [scanned] Whether a tank was scanned (default: tankBuilding > 0).
	 * @return {Array<{order: Object, withTank: boolean, note: string}>}
	 */
	function unpackChoices(list, tankBuilding, scanned) {
		var b = parseInt(tankBuilding, 10) || 0;
		var hasTank = typeof scanned === 'undefined' ? b > 0 : !!scanned;
		var mine = [];
		var others = [];
		(list || []).forEach(function (o) {
			var ob = parseInt(o.buildingId, 10) || 0;
			if (!b) {
				mine.push({ order: o, withTank: hasTank, note: '' });
			} else if (!ob || ob === b) {
				mine.push({ order: o, withTank: true, note: '' });
			} else {
				others.push({ order: o, withTank: false, note: (o.building || 'Another building') + ' — not this tank\'s building' });
			}
		});
		return mine.concat(others);
	}

	/**
	 * Whether a tank may be "the tank you scanned" for an order (pure): the
	 * same building, or either has none.
	 *
	 * @param {number} tankBuilding The tank's building id.
	 * @param {number} orderBuilding The order's building id.
	 * @return {boolean}
	 */
	function sameBuilding(tankBuilding, orderBuilding) {
		var a = parseInt(tankBuilding, 10) || 0;
		var b = parseInt(orderBuilding, 10) || 0;
		return !a || !b || a === b;
	}

	/**
	 * The taps a split reading offers (pure, 0.46.38.1): "2 fish · 4 in"
	 * first (split.qty; none for "20 inch" or "245 inch"), then "1 fish ·
	 * 24 in (7\"+)" only when a size on the list holds it (split.whole, with
	 * the count said just before the size).
	 *
	 * @param {Object} split The read's split: qty, inches, size, whole.
	 * @return {Array<{label: string, qty: number, inches: number, size: Object}>}
	 */
	function splitChoices(split) {
		if (!split) {
			return [];
		}
		var out = [];
		if (split.qty) {
			out.push({ label: split.qty + ' fish · ' + inchText(split.inches) + ' in', qty: parseInt(split.qty, 10), inches: Number(split.inches), size: split.size || null });
		}
		if (split.whole) {
			var many = parseInt(split.whole.qty, 10) || 1; // The count said just before the size ("a", "1", "3"), else 1.
			out.push({ label: many + ' fish · ' + inchText(split.whole.inches) + ' in (' + split.whole.label + ')', qty: many, inches: Number(split.whole.inches), size: { inches: Number(split.whole.inches), slug: String(split.whole.slug), label: String(split.whole.label), options: [], ask: false } });
		}
		return out;
	}

	/**
	 * The draft once one reading of a split was tapped (pure): its count, its
	 * inches and their size; the first tank takes the live fish the others
	 * do not.
	 *
	 * @param {Object} d The draft.
	 * @param {Object} choice splitChoices() entry.
	 * @param {Object|null} line The line.
	 * @return {Object} The draft (changed in place).
	 */
	function applySplit(d, choice, line) {
		d.qty = choice.qty;
		d.dead = Math.min(parseInt(d.dead, 10) || 0, d.qty);
		d.inches = choice.inches;
		d.size = choice.size ? keepLineSize(choice.size, line) : null;
		if (d.size) {
			d.size = { slug: String(d.size.slug || ''), label: String(d.size.label || ''), options: d.size.options || [], ask: !!d.size.ask, byLine: !!d.size.byLine };
		}
		d.split = null;
		var parts = (d.parts || []).filter(function (p) { return p && p.tank; });
		var rest = 0;
		for (var i = 1; i < parts.length; i++) {
			rest += parseInt(parts[i].qty, 10) || 0;
		}
		if (parts.length) {
			parts[0].qty = Math.max(0, d.qty - d.dead - rest);
		}
		return d;
	}

	/**
	 * What the phone does next with what was heard (pure, 0.46.38.1): the
	 * one place that turns the server's reading into the next screen — so a
	 * listener that hears sentences by itself later hands them to the same
	 * function and gets the same read-back or question. Nothing is saved
	 * here: a bag sheet still waits for the tap on Yes.
	 *
	 * @param {Object} read  The server's reading (Unpack_Parser).
	 * @param {Array}  lines The screen's lines.
	 * @param {number} [pageTank] The tank page the screen was opened from.
	 * @return {{step: string, line: Object|null, draft: Object|null, say: string}}
	 *         step: multi (say one fish at a time) | empty (nothing heard) | notCame (its own read-back) |
	 *         which (which fish?) | bag (the read-back, with its questions: size, split, tank).
	 */
	function nextStep(read, lines, pageTank) {
		read = read || {};
		var line = null;
		(lines || []).forEach(function (l) {
			if (read.line_id && l.id === read.line_id) {
				line = l;
			}
		});
		if (read.intent === 'multi') {
			return { step: 'multi', line: null, draft: null, say: 'One bag at a time: say one fish, then the next.' };
		}
		if (read.intent === 'empty') {
			return { step: 'empty', line: null, draft: null, say: 'Nothing heard. Tap Say a bag and speak.' };
		}
		if (read.intent === 'not_came' && line) {
			return { step: 'notCame', line: line, draft: null, say: '' };
		}
		if (!line) {
			return { step: 'which', line: null, draft: null, say: '' };
		}
		return { step: 'bag', line: line, draft: bagDraft(read, line, pageTank), say: '' };
	}

	/**
	 * What Yes posts (pure): the bag's fields for the act "bag".
	 *
	 * @param {Object} d The draft (with key).
	 * @param {Object|null} line The line.
	 * @param {Object} ctx orderId, when ({received, qtStart} for the order's first bag), another, different,
	 *                     readback (bagReadback()'s stored).
	 * @return {Object}
	 */
	function bagFields(d, line, ctx) {
		ctx = ctx || {};
		var f = {
			act: 'bag',
			via: d.heard ? 'voice' : 'qr',
			order_id: ctx.orderId,
			key: d.key,
			line_id: line ? line.id : 0,
			species: line ? '' : String(d.species || ''),
			qty: parseInt(d.qty, 10) || 0,
			dead: parseInt(d.dead, 10) || 0,
			inches: d.inches === null || typeof d.inches === 'undefined' ? '' : String(d.inches),
			size: d.size && d.size.slug && !d.size.ask ? d.size.slug : '',
			parts: JSON.stringify((d.parts || []).filter(function (p) { return p && p.tank; }).map(function (p) { return { tank: parseInt(p.tank, 10), qty: parseInt(p.qty, 10) || 0 }; })),
			seen: line ? String(line.seen || '') : '',
			another: ctx.another ? 1 : 0,
			different: ctx.different ? 1 : 0
		};
		if (ctx.readback) {
			f.readback = JSON.stringify(ctx.readback); // What the phone read back: the server stores it or nothing.
		}
		if (ctx.when && ctx.when.received) {
			f.received = ctx.when.received;
			f.qt_start = ctx.when.qtLate && ctx.when.qtStart ? ctx.when.qtStart : '';
		}
		return f;
	}

	/**
	 * How many lines in but short sit under "Still to unpack" (pure).
	 *
	 * @param {Array} lines The screen's lines.
	 * @return {number}
	 */
	function shortCount(lines) {
		return listGroups(lines, '').waiting.filter(function (l) { return l.short; }).length;
	}

	/**
	 * Whether the list offers "Say a bag" / "Type a bag" (pure): only while
	 * bags can go in and the list still has a line under "Still to unpack"
	 * — a line still waiting, or a line in but short (the server counts a
	 * short line as in, so counts.waiting alone misses it).
	 *
	 * @param {boolean} canBag Bags can go in (the order open, the day right).
	 * @param {Object}  counts The list's counts (waiting = lines still to unpack).
	 * @param {Array}   lines  The screen's lines.
	 * @return {boolean}
	 */
	function offerSayBag(canBag, counts, lines) {
		return !!canBag && (!!(counts && counts.waiting > 0) || shortCount(lines) > 0);
	}

	/**
	 * What the header says is left (pure): "2 lines to go" (lines, never
	 * fish), else "1 short" while a line is in but short, else "nothing
	 * left to unpack".
	 *
	 * @param {Object} counts The list's counts.
	 * @param {Array}  lines  The screen's lines.
	 * @return {string}
	 */
	function leftText(counts, lines) {
		if (counts && counts.waiting > 0) {
			return counts.waiting + (counts.waiting === 1 ? ' line to go' : ' lines to go');
		}
		var n = shortCount(lines);
		return n ? n + ' short' : 'nothing left to unpack';
	}

	/**
	 * "What you can say" (0.46.38.1): the lead words and a few sentences in
	 * the owner's words, under "Say a bag".
	 */
	var SAY_EXAMPLES = [
		'Confirmed received 2 4 inch Purple Firefish in tank 521',
		'Received 3 four inch Yellow Tang, one dead, tank 522',
		'Confirm 4 Yellow Tang, 2 in 512 and 2 in 513',
		'The Sample Chromis did not come'
	];

	var api = {
		unpackChoices: unpackChoices,
		sameBuilding: sameBuilding,
		INCH_CHOICES: INCH_CHOICES,
		SAY_EXAMPLES: SAY_EXAMPLES,
		addDays: addDays,
		daysAgo: daysAgo,
		lateNote: lateNote,
		whenChoices: whenChoices,
		whenNotes: whenNotes,
		qtNote: qtNote,
		qtWord: qtWord,
		splitChoices: splitChoices,
		applySplit: applySplit,
		nextStep: nextStep,
		offerSayBag: offerSayBag,
		leftText: leftText,
		sizeRange: sizeRange,
		sizeFor: sizeFor,
		bagKey: bagKey,
		lineText: lineText,
		listGroups: listGroups,
		speechText: speechText,
		rememberText: rememberText,
		keepLineSize: keepLineSize,
		isFirstBag: isFirstBag,
		whenDefaults: whenDefaults,
		bagQt: bagQt,
		bagDraft: bagDraft,
		bagReadback: bagReadback,
		bagFields: bagFields
	};

	/* ---------------------------------------------------------------- */
	/*  The screens (mounted by front-desk.js with its kit)              */
	/* ---------------------------------------------------------------- */

	api.mount = function (kit) {
		var el = kit.el;
		var t = kit.t;
		/* Every button of the Unpack screens is a wet-hand target (64 px; Yes is 88). */
		var wetButton = function (label, cls, onClick, disabled) {
			return kit.button(label, 'fh-fd-btn--wet ' + (cls || ''), onClick, disabled);
		};
		var cfg = kit.cfg;
		var state = kit.state;
		var u = {
			orderId: 0,
			screen: null,
			when: null,
			filter: '',
			openIn: false,
			openNone: false,
			draft: null,
			line: null,
			ask: null,
			voice: null,
			lastLine: 0
		};
		state.unpack = u;

		var VIEWS = ['unpackOrders', 'unpackWhen', 'unpack', 'bag', 'bagVoice', 'bagWhich', 'bagNotCame'];

		function isView(view) {
			return VIEWS.indexOf(view) !== -1;
		}

		function whenKey() {
			return 'fhUnpackWhen:' + u.orderId;
		}

		function loadWhen() {
			try {
				var raw = root.sessionStorage.getItem(whenKey());
				return raw ? JSON.parse(raw) : null;
			} catch (e) {
				return null;
			}
		}

		function saveWhen() {
			try {
				root.sessionStorage.setItem(whenKey(), JSON.stringify(u.when));
			} catch (e) { /* private mode: asked again after a reload */ }
		}

		function lineById(id) {
			var lines = u.screen ? u.screen.lines : [];
			for (var i = 0; i < lines.length; i++) {
				if (lines[i].id === id) {
					return lines[i];
				}
			}
			return null;
		}

		/* Whether a tank number is a Spa tank that takes bags. */
		function pageTankSpa(number) {
			return ((state.screen && state.screen.spaTanks) || []).some(function (x) { return parseInt(x.number, 10) === parseInt(number, 10); });
		}

		/* The tank page this screen was opened from (a tank's QR code, 0.46.38.1), when it takes bags: 0 = none. */
		function pageTank() {
			var tk = state.screen && state.screen.tank ? parseInt(state.screen.tank.number, 10) || 0 : 0;
			var spa = (state.screen && state.screen.spaTanks) || [];
			if (tk && u.screen && u.screen.order && !sameBuilding(state.screen.tank.buildingId, u.screen.order.buildingId)) {
				return 0; // A tank of another building is never taken for this order by itself (0.46.38.1 review).
			}
			for (var i = 0; tk && i < spa.length; i++) {
				if (parseInt(spa[i].number, 10) === tk) {
					return tk;
				}
			}
			return 0;
		}

		function ctx() {
			return {
				pageTank: pageTank(),
				order: u.screen ? u.screen.order : {},
				today: state.screen.today,
				tanks: u.screen && u.screen.tanks ? u.screen.tanks : (state.screen.spaTanks || []),
				received: u.when && u.when.received,
				when: u.when,
				usDate: kit.usDate
			};
		}

		/* Open an order: its screen from the server, then the once-per-order question or the list. */
		function open(orderId, then) {
			u.orderId = parseInt(orderId, 10) || 0;
			u.when = loadWhen();
			u.lastSaid = '';
			kit.busy(true);
			kit.post('fishotel_cleanroom_unpack', { op: 'screen', order_id: u.orderId }).then(function (data) {
				take(data.unpack);
				var asking = needsWhen();
				kit.go(asking ? 'unpackWhen' : 'unpack');
				if (then && asking) {
					u.afterWhen = then; // The day first; then the sentence handed over is read.
				} else if (then) {
					then();
				}
			}).catch(kit.sayFailed).then(function () { kit.busy(false); });
		}

		function forgetWhen() {
			u.when = null;
			try {
				root.sessionStorage.removeItem(whenKey());
			} catch (e) { /* nothing was kept */ }
		}

		function take(screen) {
			if (!screen) {
				return;
			}
			u.screen = screen;
			u.screen.tanks = state.screen.spaTanks || [];
			if (u.when && screen.order && !screen.order.nothingIn) {
				// The once-per-order answer did its work with the first bag (the order's Received day and
				// QT start come from the server now): kept, it would go out again once every bag is undone,
				// however old it is. The question is asked again then (0.46.37).
				forgetWhen();
			}
		}

		function needsWhen() {
			var o = u.screen ? u.screen.order : null;
			return !!(o && o.nothingIn && !o.closed && !o.desk && !(u.when && u.when.received));
		}

		/* The orders waiting: one opens by itself, several ask, none says so. */
		function start(param, then) {
			if (param && param !== 'waiting') {
				open(param, then);
				return;
			}
			var list = cfg.waiting || [];
			if (list.length === 1) {
				open(list[0].id, then);
				return;
			}
			u.thenOpen = then || null; // A sentence handed over from a tank screen: read once the order is picked.
			kit.go('unpackOrders');
		}

		function renderOrders(app) {
			var list = cfg.waiting || [];
			app.appendChild(kit.header(t('unpackWhich', 'Which fish order?'), null));
			if (!list.length) {
				app.appendChild(el('div', { class: 'fh-fd-empty', text: t('unpackNone', 'No fish order is waiting to unpack. Enter it at the desk first (Systems → Fish orders), or use Arrival for fish that are on no order.') }));
			}
			var tk = state.screen && state.screen.tank ? state.screen.tank : null;
			app.appendChild(el('div', { class: 'fh-fd-list' }, unpackChoices(list, tk && pageTankSpa(tk.number) ? tk.buildingId : 0).map(function (row) {
				var o = row.order;
				return el('button', { type: 'button', class: 'fh-fd-unpack-order', on: { click: function () { open(o.id, u.thenOpen); } } }, [
					el('strong', { text: o.ref }),
					' · ' + [o.supplier, o.origin, o.lines + (1 === o.lines ? ' line' : ' lines'), o.received ? 'received ' + kit.usDate(o.received) : (o.orderDate ? 'ordered ' + kit.usDate(o.orderDate) : ''), row.note, o.desk ? 'check in at the desk' : ''].filter(Boolean).join(' · ')
				]);
			})));
			kit.bar([wetButton(t('allTanks', 'All tanks'), 'fh-fd-btn--quiet', function () { root.location.href = cfg.baseUrl; })]);
		}

		/* Once per order: when did the fish come in? (and Start QT late). */
		function renderWhen(app) {
			var o = u.screen.order;
			var today = state.screen.today;
			// The order's QT start, when it has one (0.46.37: a day kept for the order), comes ticked.
			var w = u.form || (u.form = whenDefaults(o, today));
			app.appendChild(kit.header(kit.fmt(t('unpackTitle', 'Unpacking %s'), o.ref), [o.supplier]));
			var box = el('div', { class: 'fh-fd-screen' });
			box.appendChild(el('h2', { class: 'fh-fd-unpack-q', text: t('unpackWhen', 'When did these fish come in?') }));
			// The order's own Received day first, one tap (0.46.38.1); then today.
			var choices = whenChoices(o, today).map(function (c) {
				return { value: c.value, label: c.own ? kit.fmt(t('unpackOrderDay', '%s (the order\'s Received date)'), kit.usDate(c.value)) : kit.fmt(t('unpackToday', 'Today, %s'), kit.usDate(c.value)) };
			});
			box.appendChild(el('div', { class: 'fh-fd-chips fh-fd-chips--big fh-fd-chips--wet' }, choices.map(function (c) {
				return el('button', { type: 'button', class: 'fh-fd-chip' + (w.received === c.value ? ' is-on' : ''), text: c.label, on: { click: function () { w.received = c.value; kit.render(); } } });
			})));
			box.appendChild(el('div', { class: 'fh-fd-field' }, [
				el('label', { class: 'fh-fd-label', for: 'fh-fd-unpack-day', text: t('unpackOtherDay', 'Another day…') }),
				el('input', { id: 'fh-fd-unpack-day', class: 'fh-fd-input fh-fd-input--wet', type: 'date', value: w.received, min: o.earliest || o.yesterday, max: today, on: { change: function (e) { if (e.target.value) { w.received = e.target.value; kit.render(); } } } })
			]));
			whenNotes(o, w.received, today, kit.usDate).forEach(function (n) {
				box.appendChild(el('p', { class: n.warn ? 'fh-fd-warn fh-fd-unpack-late' : 'fh-fd-muted', text: n.text }));
			});
			if (!o.dayOk && o.refusal) {
				box.appendChild(el('p', { class: 'fh-fd-warn', text: o.refusal }));
			}
			// Start QT late (0.46.36): the same rules and words as the desk's tick beside Check in.
			var max = kit.plusDays(w.received, o.qtMax || kit.qtMaxLate);
			var qn = qtNote(w, o.qtMax || kit.qtMaxLate, kit.usDate); // Said under the dates, whole (0.46.38.1 review).
			box.appendChild(el('div', { class: 'fh-fd-field' }, [
				el('label', { class: 'fh-fd-check fh-fd-check--wet' }, [
					el('input', { type: 'checkbox', checked: !!w.qtLate, on: { change: function (e) {
						w.qtLate = e.target.checked;
						if (w.qtLate && !w.qtStart) {
							w.qtStart = kit.plusDays(w.received, 1);
						}
						kit.render();
					} } }),
					' ' + t('unpackQtLate', 'Start QT late')
				]),
				w.qtLate ? el('label', { class: 'fh-fd-label', for: 'fh-fd-unpack-qt', text: t('unpackQtOn', 'QT starts on') }) : null,
				w.qtLate ? el('input', { id: 'fh-fd-unpack-qt', class: 'fh-fd-input fh-fd-input--wet', type: 'date', value: w.qtStart, min: w.received, max: max, on: { change: function (e) { w.qtStart = e.target.value; kit.render(); } } }) : null,
				qn ? el('p', { class: 'fh-fd-warn fh-fd-unpack-late', text: qn }) : null,
				w.qtLate ? el('p', { class: 'fh-fd-muted', text: t('unpackQtHint', 'Until then the fish are fed and nothing is dosed for them. Received stays the day they came in.') }) : null
			]));
			app.appendChild(box);
			kit.bar([
				wetButton(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { root.location.href = cfg.baseUrl; }),
				wetButton(t('unpackGoOn', 'Go on'), 'fh-fd-btn--primary', function () {
					if (w.qtLate && (!w.qtStart || w.qtStart < w.received || w.qtStart > max)) {
						kit.say(w.qtStart && w.qtStart > max ? 'QT can start at most ' + (o.qtMax || kit.qtMaxLate) + ' days after the fish were received.' : 'QT cannot start before the fish were received.', null, true);
						return;
					}
					u.when = { received: w.received, qtLate: !!w.qtLate, qtStart: w.qtLate ? w.qtStart : '' };
					u.form = null;
					saveWhen();
					kit.go('unpack');
					if (u.afterWhen) {
						var after = u.afterWhen;
						u.afterWhen = null;
						after();
					}
				})
			]);
		}

		function voiceApi() {
			return root.SpeechRecognition || root.webkitSpeechRecognition || null;
		}

		/* "What you can say" (0.46.38.1): folded under Say a bag. */
		function sayHelp() {
			return el('details', { class: 'fh-fd-say-help' }, [
				el('summary', { text: t('whatYouCanSay', 'What you can say') }),
				el('p', { class: 'fh-fd-muted', text: t('sayLead', 'Start with Confirmed received, Received, Confirm or Check in. Then how many, the size, the fish and the tank. Then tap Yes.') }),
				el('ul', { class: 'fh-fd-say-help__list' }, SAY_EXAMPLES.map(function (x) { return el('li', { text: '"' + x + '"' }); })),
				el('p', { class: 'fh-fd-muted', text: t('sayTankHere', 'Opened from a tank\'s QR code? Leave the tank out: the bag goes into that tank.') })
			]);
		}

		/* The list: what is still in the bags, what is in, what did not come. */
		function renderList(app) {
			var o = u.screen.order;
			var c = u.screen.counts;
			var received = (u.when && u.when.received) || o.received;
			app.appendChild(kit.header(kit.fmt(t('unpackTitle', 'Unpacking %s'), o.ref) + (o.supplier ? ' · ' + o.supplier : ''), [
				(received ? 'Received ' + kit.usDate(received) + ' · ' : '') + c.in + ' of ' + c.total + ' lines in · ' + leftText(c, u.screen.lines) + (u.when && o.nothingIn ? (u.when.qtLate ? ' · ' + qtWord(u.when.qtStart, state.screen.today) + kit.usDate(u.when.qtStart) : '') : (o.qtStart ? ' · ' + qtWord(o.qtStart, state.screen.today) + kit.usDate(o.qtStart) : ''))
			]));
			var late = lateNote(received, state.screen.today, kit.usDate);
			if (late && !o.closed && !o.desk) {
				// Fish confirmed days after they came in (0.46.38.1): said where it cannot be missed.
				app.appendChild(el('p', { class: 'fh-fd-warn fh-fd-unpack-late', text: late + ' — every bag goes in dated ' + kit.usDate(received) + '.' }));
			}
			if (u.lastSaid) {
				// What the last bag did, whole: the status line at the foot holds one line only.
				app.appendChild(el('p', { class: 'fh-fd-unpack-last', text: u.lastSaid }));
			}
			if (o.refusal && (o.desk || !(o.nothingIn && !o.closed && u.when && u.when.received))) { // Nothing in yet: the day just answered is the order's Received day.
				app.appendChild(el('p', { class: 'fh-fd-warn fh-fd-unpack-refusal', text: o.refusal }));
			}
			var canBag = !o.closed && !o.desk && (o.dayOk || o.nothingIn); // desk (0.46.42): its QT runs already — the refusal says where to check it in.
			if (offerSayBag(canBag, c, u.screen.lines)) {
				app.appendChild(el('button', { type: 'button', class: 'fh-fd-say-bag', on: { click: startVoice } }, [voiceApi() ? '🎤  ' + t('sayBag', 'Say a bag') : '⌨  ' + t('typeBag', 'Type a bag')]));
				app.appendChild(el('p', { class: 'fh-fd-muted fh-fd-say-like', text: t('sayLike', 'Say it like: "Check in a 6 inch Blonde naso into Tank 511"') }));
				app.appendChild(sayHelp());
			}
			var find = el('input', { class: 'fh-fd-input', type: 'search', placeholder: t('findFish', 'Find a fish…'), value: u.filter, autocomplete: 'off' });
			find.addEventListener('input', function () { u.filter = find.value; drawRows(); });
			app.appendChild(find);
			var host = el('div', { class: 'fh-fd-unpack-rows' });
			app.appendChild(host);

			function row(line, onClick, extra) {
				// A row with nothing to open is no button: "It came after all" sits in it as a button of its own.
				return el(onClick ? 'button' : 'div', { type: onClick ? 'button' : null, class: 'fh-fd-unpack-line' + (line.short ? ' is-short' : '') + ' is-' + line.state, on: onClick ? { click: onClick } : null }, [
					el('span', { class: 'fh-fd-unpack-line__no', text: String(line.no) }),
					el('span', { class: 'fh-fd-unpack-line__text', text: lineText(line) }),
					extra || el('span', { class: 'fh-fd-unpack-line__go', text: '›' })
				]);
			}
			function drawRows() {
				while (host.firstChild) {
					host.removeChild(host.firstChild);
				}
				var g = listGroups(u.screen.lines, u.filter);
				host.appendChild(el('h3', { class: 'fh-fd-unpack-fold', text: t('stillToUnpack', 'Still to unpack') + ' · ' + g.waiting.length })); // A short line is still to unpack: counted (0.46.37).
				host.appendChild(el('div', { class: 'fh-fd-list' }, g.waiting.map(function (line) { return row(line, canBag ? function () { openBag(line, null) ; } : null); })));
				host.appendChild(el('button', { type: 'button', class: 'fh-fd-unpack-fold is-button', on: { click: function () { u.openIn = !u.openIn; drawRows(); } } }, [t('inWord', 'In') + ' · ' + g.in.length + ' ' + (u.openIn ? '▾' : '▸')]));
				if (u.openIn) {
					host.appendChild(el('div', { class: 'fh-fd-list' }, g.in.map(function (line) { return row(line, canBag ? function () { openBag(line, null); } : null); })));
				}
				host.appendChild(el('button', { type: 'button', class: 'fh-fd-unpack-fold is-button', on: { click: function () { u.openNone = !u.openNone; drawRows(); } } }, [t('didNotCome', 'Did not come') + ' · ' + g.none.length + ' ' + (u.openNone ? '▾' : '▸')]));
				if (u.openNone) {
					host.appendChild(el('div', { class: 'fh-fd-list' }, g.none.map(function (line) {
						return row(line, null, line.notOrdered ? null : el('span', { class: 'fh-fd-unpack-line__act' }, [wetButton(t('cameAfterAll', 'It came after all'), 'fh-fd-btn--quiet', function (e) { e.stopPropagation(); write({ act: 'came_after_all', order_id: u.orderId, line_id: line.id }); })]));
					})));
				}
			}
			drawRows();
			kit.bar(canBag ? [
				wetButton(t('notOnOrder', 'Not on this order…'), '', function () { openNew(''); }),
				wetButton(t('restNotCame', 'Done — the rest did not come'), 'fh-fd-btn--quiet', confirmRest, !c.waiting)
			] : [wetButton(t('allTanks', 'All tanks'), 'fh-fd-btn--quiet', function () { root.location.href = cfg.baseUrl; })]);
		}

		function confirmRest() {
			var g = listGroups(u.screen.lines, '').waiting.filter(function (l) { return !l.short && l.state === 'waiting'; });
			if (!g.length) {
				return;
			}
			var names = g.map(function (l) { return 'Line ' + l.no + ' ' + l.name; }).join(', ');
			if (root.confirm('These did not come: ' + names + '. Mark them so?')) {
				write({ act: 'rest_not_came', order_id: u.orderId });
			}
		}

		/* One write for the Unpack screens: the list again from the answer, the status line says what went in. */
		function write(fields, onError) {
			if (state.sending) {
				return;
			}
			state.sending = true;
			kit.busy(true);
			kit.post('fishotel_cleanroom_act', fields).then(function (data) {
				take(data.unpack);
				if (fields.line_id) {
					u.lastLine = parseInt(fields.line_id, 10) || 0;
				}
				u.draft = null;
				u.ask = null;
				u.lastSaid = data.message || '';
				kit.go('unpack');
				kit.say(data.message || t('saved', 'Saved'), data.undo && data.undo.eventIds && data.undo.eventIds.length ? data.undo.eventIds : null, false, null, data.undo && data.undo.label);
			}).catch(function (err) {
				// Nothing is on its way any more: a screen drawn for the answer (the read-back drawn
				// again after a question) offers Yes at once.
				state.sending = false;
				if (onError && err && err.data) {
					onError(err);
				}
				kit.sayFailed(err); // No connection: the bag stays on the screen, its key with it.
			}).then(function () {
				state.sending = false;
				kit.busy(false);
			});
		}

		/* After an Undo: the list again, and what the line has now. */
		function afterUndo(message) {
			kit.post('fishotel_cleanroom_unpack', { op: 'screen', order_id: u.orderId }).then(function (data) {
				take(data.unpack);
				var line = lineById(u.lastLine);
				u.lastSaid = (message || t('undone', 'Undone')) + (line ? '. Line ' + line.no + ' ' + line.name + ': ' + line.in + ' of ' + Math.max(line.in, line.expected) + ' in.' : '');
				kit.go(needsWhen() ? 'unpackWhen' : 'unpack'); // Every bag taken back and no answer held here: the once-per-order question again.

				kit.say(u.lastSaid, null);
			}).catch(kit.sayFailed);
		}

		/* The bag sheet for a line (touch), or with a draft (voice). */
		function openBag(line, draft, remember) {
			u.line = line;
			u.ask = null;
			u.remember = remember || null;
			u.draft = draft || {
				lineId: line ? line.id : 0,
				species: '',
				qty: 1,
				dead: 0,
				inches: null,
				size: null,
				parts: line && (pageTank() || line.tank || line.suggest) ? [{ tank: pageTank() || line.tank || line.suggest, qty: 1 }] : (pageTank() ? [{ tank: pageTank(), qty: 1 }] : []),
				tankAuto: false,
				tankHere: !!pageTank(),
				unknownTanks: [],
				notSpa: [],
				heard: ''
			};
			u.draft.key = u.draft.key || bagKey(); // Kept across a retry: a bag sent twice is written once.
			u.showEdit = !draft;
			u.flags = null;
			kit.go('bag');
		}

		function openNew(name) {
			openBag(null, { lineId: 0, species: name, qty: 1, dead: 0, inches: null, size: null, parts: [], tankAuto: false, unknownTanks: [], notSpa: [], heard: '' });
			u.showEdit = true;
			kit.render();
		}

		/* Keep the parts' live fish adding up: the first tank takes what the others do not. */
		function balance(d) {
			var alive = Math.max(0, (parseInt(d.qty, 10) || 0) - (parseInt(d.dead, 10) || 0));
			var rest = 0;
			for (var i = 1; i < d.parts.length; i++) {
				rest += parseInt(d.parts[i].qty, 10) || 0;
			}
			if (d.parts.length) {
				d.parts[0].qty = Math.max(0, alive - rest);
			}
		}

		function stepper(label, value, min, max, onChange) {
			var input = el('input', { class: 'fh-fd-input', type: 'number', inputmode: 'numeric', min: min, max: max, value: value });
			input.addEventListener('change', function () { onChange(Math.max(min, Math.min(max, parseInt(input.value, 10) || min))); });
			return el('div', { class: 'fh-fd-field' }, [
				el('label', { class: 'fh-fd-label', text: label }),
				el('div', { class: 'fh-fd-stepper' }, [
					wetButton('−', '', function () { onChange(Math.max(min, value - 1)); }),
					input,
					wetButton('+', '', function () { onChange(Math.min(max, value + 1)); })
				])
			]);
		}

		function renderBag(app) {
			var d = u.draft;
			var line = u.line;
			if (!d.parts.length && d.qty > d.dead) {
				d.parts.push({ tank: 0, qty: d.qty - d.dead }); // Live fish need a tank: one row to pick it in.
			}
			var sizes = state.screen.sizes || [];
			var rb = bagReadback(d, line, ctx());
			app.appendChild(kit.header(rb.head, line ? ['the order says: ' + [line.sci, line.written, line.code ? 'code ' + line.code : '', line.notOrdered ? 'not ordered' : line.ordered + ' ordered'].filter(Boolean).join(' · ')] : null));

			// The read-back: big letters, what Yes will write.
			var nodes = rb.lines.map(function (l, i) {
				return el('p', { class: 'fh-fd-readback__line' + (i === 0 ? ' is-main' : '') + (l.warn ? ' is-warn' : ''), text: l.text });
			});
			if (d.split) {
				// "24 inch": the readings right under the question, the first one first (0.46.38.1).
				nodes.splice(2, 0, el('div', { class: 'fh-fd-row fh-fd-unpack-split' }, splitChoices(d.split).map(function (c, i) {
					return wetButton(c.label, i === 0 ? 'fh-fd-btn--primary' : 'fh-fd-btn--quiet', function () { applySplit(d, c, line); kit.render(); });
				})));
			}
			var card = el('div', { class: 'fh-fd-readback' + (rb.error ? ' has-error' : '') }, nodes);
			if (rb.error) {
				card.appendChild(el('p', { class: 'fh-fd-readback__error', text: rb.error }));
			}
			if (rb.fix) {
				card.appendChild(wetButton('The bag held ' + rb.fix.qty + ' (' + d.dead + ' dead, ' + (rb.fix.qty - d.dead) + ' alive)', 'fh-fd-btn--quiet', function () { d.qty = rb.fix.qty; kit.render(); }));
			}

			if (!d.split && (d.size && (d.size.options || []).length > 1 || (d.size && d.size.ask))) {
				var opts = d.size.options && d.size.options.length ? d.size.options : sizes;
				card.appendChild(el('div', { class: 'fh-fd-chips fh-fd-chips--wet' }, opts.map(function (o) {
					return el('button', { type: 'button', class: 'fh-fd-chip' + (o.slug === d.size.slug ? ' is-on' : ''), text: o.label + (o.slug === d.size.slug ? '' : ' instead'), on: { click: function () { d.size = { slug: o.slug, label: o.label, options: d.size.options, ask: false }; kit.render(); } } });
				}).concat([el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('notMeasured', 'Not measured'), on: { click: function () { d.size = null; d.inches = null; kit.render(); } } })])));
			}
			app.appendChild(card);

			if (u.remember && line && u.remember.lineId === line.id) {
				var learn = u.remember;
				app.appendChild(el('div', { class: 'fh-fd-unpack-remember' }, [wetButton(rememberText(learn.alias, learn.name, kit.i18n), 'fh-fd-btn--quiet', function () {
					u.remember = null;
					kit.post('fishotel_cleanroom_act', { act: 'alias', alias: learn.alias, species: learn.name, product_id: 0, via: 'voice' }).then(function () {
						kit.say(kit.fmt(t('remembered', 'Remembered: "%1$s" is %2$s.'), learn.alias, learn.name));
					}).catch(function (err) { kit.sayFailed(err); });
					kit.render();
				})]));
			}

			if (u.ask && u.ask.kind === 'readback') {
				// Nothing was saved: the server would have stored something else. The read-back above is new.
				app.appendChild(el('div', { class: 'fh-fd-unpack-ask' }, [el('p', { class: 'fh-fd-warn', text: u.ask.text })]));
			} else if (u.ask) {
				app.appendChild(el('div', { class: 'fh-fd-unpack-ask' }, [
					el('p', { class: 'fh-fd-warn', text: u.ask.text }),
					el('div', { class: 'fh-fd-row' }, [
						wetButton(u.ask.kind === 'changed' ? t('anotherBag', 'Yes, another bag') : t('differentFish', 'These are different fish — put them in'), 'fh-fd-btn--primary', function () { yes(u.ask.kind === 'changed' ? { another: true } : { different: true }); }),
						wetButton(t('no', 'No'), 'fh-fd-btn--quiet', function () { u.ask = null; kit.go('unpack'); })
					])
				]));
			}

			// Change: the bag by touch.
			var edit = el('div', { class: 'fh-fd-screen fh-fd-bag-edit' + (u.showEdit ? '' : ' is-folded') });
			if (!u.showEdit) {
				edit.appendChild(wetButton(t('change', 'Change'), 'fh-fd-btn--quiet', function () { u.showEdit = true; kit.render(); }));
			} else {
				if (!line) {
					edit.appendChild(el('div', { class: 'fh-fd-field' }, [
						el('label', { class: 'fh-fd-label', text: 'Which fish?' }),
						el('input', { class: 'fh-fd-input', type: 'text', value: d.species, on: { change: function (e) { d.species = e.target.value; kit.render(); } } })
					]));
				}
				edit.appendChild(stepper(t('howManyBag', 'How many in the bag'), d.qty, 1, 999, function (v) { d.qty = v; d.dead = Math.min(d.dead, v); balance(d); kit.render(); }));
				var inchChips = INCH_CHOICES.map(function (n) {
					var on = d.inches !== null && Math.floor(d.inches) === n;
					return el('button', { type: 'button', class: 'fh-fd-chip' + (on ? ' is-on' : ''), text: String(n), on: { click: function () { d.inches = n; d.size = keepLineSize(sizeFor(n, sizes), line); kit.render(); } } });
				});
				inchChips.push(el('button', { type: 'button', class: 'fh-fd-chip', text: '+½', disabled: d.inches === null, on: { click: function () { d.inches = Math.floor(d.inches) + 0.5; d.size = keepLineSize(sizeFor(d.inches, sizes), line); kit.render(); } } }));
				inchChips.push(el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost' + (d.inches === null ? ' is-on' : ''), text: t('notMeasured', 'Not measured'), on: { click: function () { d.inches = null; d.size = null; kit.render(); } } }));
				edit.appendChild(el('div', { class: 'fh-fd-field' }, [
					el('label', { class: 'fh-fd-label', text: t('sizeInches', 'Size (inches)') + (d.size && d.size.label ? ' → ' + d.size.label : '') }),
					el('div', { class: 'fh-fd-chips fh-fd-chips--wet' }, inchChips),
					el('div', { class: 'fh-fd-chips fh-fd-chips--small fh-fd-chips--wet' }, sizes.map(function (s) {
						return el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost' + (d.size && d.size.slug === s.slug && d.inches === null ? ' is-on' : ''), text: s.label, on: { click: function () { d.inches = null; d.size = { slug: s.slug, label: s.label, options: [], ask: false }; kit.render(); } } });
					}))
				]));
				edit.appendChild(stepper(t('deadOnArrival', 'Dead on arrival'), d.dead, 0, d.qty, function (v) { d.dead = v; balance(d); kit.render(); }));
				var tanks = ctx().tanks;
				d.parts.forEach(function (p, i) {
					edit.appendChild(el('div', { class: 'fh-fd-field' }, [
						el('label', { class: 'fh-fd-label', text: i === 0 ? t('tankWord', 'Tank') : (p.qty + ' → ' + t('tankWord', 'Tank')) }),
						i > 0 ? el('div', { class: 'fh-fd-stepper fh-fd-stepper--x' }, [
							wetButton('−', '', function () { p.qty = Math.max(1, p.qty - 1); balance(d); kit.render(); }),
							el('span', { class: 'fh-fd-stepper__n', text: String(p.qty) }),
							wetButton('+', '', function () { p.qty = p.qty + 1; balance(d); kit.render(); }),
							wetButton('✕', 'fh-fd-btn--quiet', function () { d.parts.splice(i, 1); balance(d); kit.render(); })
						]) : null,
						el('div', { class: 'fh-fd-chips fh-fd-chips--wet' }, tanks.map(function (tk) {
							return el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--tank' + (p.tank === tk.number ? ' is-on' : ''), text: tk.number + (tk.empty ? ' · empty' : ' · ' + tk.count), on: { click: function () { p.tank = tk.number; d.tankAuto = false; d.unknownTanks = []; d.notSpa = []; kit.render(); } } });
						}))
					]));
				});
				if (d.parts.length < (ctx().order.maxTanks || 6) && d.qty - d.dead > d.parts.length) {
					edit.appendChild(wetButton(t('anotherTank', '+ Another tank'), 'fh-fd-btn--quiet', function () { d.parts.push({ tank: 0, qty: 1 }); balance(d); kit.render(); }));
				}
				if (line && line.state === 'waiting' && !line.desk) { // An emptied line too: its bag was taken back.
					edit.appendChild(wetButton(t('didNotCome', 'Did not come'), 'fh-fd-btn--quiet fh-fd-unpack-notcame', function () { u.notCame = line; kit.go('bagNotCame'); }));
				}
			}
			app.appendChild(edit);

			kit.bar([
				el('button', { type: 'button', class: 'fh-fd-btn fh-fd-btn--yes', text: t('yesPutIn', 'Yes, put it in'), disabled: !!rb.error || state.sending, on: { click: function () { yes({}); } } }),
				wetButton(t('notThisFish', 'Not this fish'), 'fh-fd-btn--quiet', function () { u.draft = null; kit.go('unpack'); }),
				d.heard ? wetButton(againText(), 'fh-fd-btn--quiet', startVoice) : null
			]);
		}

		function yes(extra) {
			var d = u.draft;
			var line = u.line;
			var o = u.screen.order;
			var rb = bagReadback(d, line, ctx());
			var fields = bagFields(d, line, { orderId: u.orderId, when: o.nothingIn ? u.when : null, another: extra.another || (u.flags && u.flags.another), different: extra.different || (u.flags && u.flags.different), readback: rb.stored });
			u.flags = { another: !!fields.another, different: !!fields.different };
			write(fields, function (err) {
				if (err.data && err.data.ask) {
					if (err.data.unpack) {
						// The order as it is now: the read-back is drawn again from it before the next Yes.
						take(err.data.unpack);
						u.line = line ? (lineById(line.id) || line) : null;
					}
					u.ask = { kind: err.data.ask, text: err.message };
					kit.render();
				}
			});
		}

		/* Did not come: its own read-back and Yes. */
		function renderNotCame(app) {
			var line = u.notCame;
			app.appendChild(kit.header('Line ' + line.no + ' · ' + line.name, null));
			app.appendChild(el('div', { class: 'fh-fd-readback' }, [el('p', { class: 'fh-fd-readback__line is-main', text: 'Did not come — ' + (line.ordered ? line.ordered + ' ordered, none in.' : 'none in.') })]));
			kit.bar([
				el('button', { type: 'button', class: 'fh-fd-btn fh-fd-btn--yes', text: 'Yes, it did not come', on: { click: function () { write({ act: 'not_came', order_id: u.orderId, line_id: line.id }); } } }),
				wetButton(t('back', 'Back'), 'fh-fd-btn--quiet', function () { kit.go('unpack'); })
			]);
		}

		/* "Say it again", or "Type it again" on a phone with no recogniser. */
		function againText() {
			return voiceApi() ? t('sayAgain', 'Say it again') : t('typeAgain', 'Type it again');
		}

		/* Say a bag: the browser's recogniser, three alternatives, never a countdown, never a spoken "yes". */
		function startVoice() {
			var SR = voiceApi();
			u.voice = { listening: false, typed: !SR };
			if (!SR) {
				kit.go('bagVoice');
				return;
			}
			var rec;
			try {
				rec = new SR();
			} catch (e) {
				u.voice = { typed: true };
				kit.go('bagVoice');
				return;
			}
			rec.lang = 'en-US';
			rec.interimResults = false;
			rec.maxAlternatives = 3;
			rec.continuous = false;
			u.voice = { listening: true, rec: rec };
			kit.go('bagVoice');
			rec.onresult = function (e) {
				var texts = [];
				var r = e.results && e.results[0] ? e.results[0] : null;
				for (var i = 0; r && i < r.length && i < 3; i++) {
					if (r[i] && r[i].transcript) {
						texts.push(r[i].transcript);
					}
				}
				u.voice = { heard: texts[0] || '' };
				read(texts);
			};
			rec.onerror = function (e) {
				u.voice = { error: e && e.error ? e.error : 'no-speech' };
				kit.render();
				kit.say(speechText(u.voice.error, kit.i18n), null, true);
			};
			rec.onend = function () {
				if (u.voice && u.voice.listening) {
					u.voice = { error: 'no-speech' };
					kit.render();
				}
			};
			try {
				rec.start();
			} catch (e) {
				u.voice = { typed: true };
				kit.render();
			}
		}

		/* What was heard (or typed) → the server reads it against this order's lines → the read-back. */
		function read(texts) {
			texts = (texts || []).filter(function (x) { return String(x).trim(); });
			if (!texts.length) {
				return;
			}
			u.voice = { heard: texts[0], parsing: true };
			kit.render();
			kit.post('fishotel_cleanroom_unpack', { op: 'parse', order_id: u.orderId, texts: texts }).then(function (data) {
				take(data.unpack);
				var r = data.read || {};
				var next = nextStep(r, u.screen ? u.screen.lines : [], pageTank()); // The one place heard words become a screen (0.46.38.1).
				u.voice = null;
				if (next.step === 'multi') {
					u.voice = { heard: r.heard };
					kit.go('bagVoice');
					kit.say(t('oneBagAtATime', next.say), null, true);
					return;
				}
				if (next.step === 'empty') {
					u.voice = { error: 'no-speech' };
					kit.go('bagVoice');
					return;
				}
				if (next.step === 'notCame') {
					u.notCame = next.line;
					kit.go('bagNotCame');
					return;
				}
				if (next.step === 'which') {
					u.which = r;
					kit.go('bagWhich');
					return;
				}
				openBag(next.line, next.draft);
			}).catch(function (err) {
				u.voice = { heard: texts[0] };
				kit.go('bagVoice');
				kit.sayFailed(err);
			});
		}

		function renderVoice(app) {
			var v = u.voice || {};
			app.appendChild(kit.header(voiceApi() ? t('sayBag', 'Say a bag') : t('typeBag', 'Type a bag'), [u.screen.order.ref]));
			var box = el('div', { class: 'fh-fd-voice' });
			if (v.listening) {
				box.appendChild(el('div', { class: 'fh-fd-pulse' }));
				box.appendChild(el('p', { class: 'fh-fd-voice__state', text: t('listening', 'Listening…') }));
			} else if (v.parsing) {
				box.appendChild(el('p', { class: 'fh-fd-voice__state', text: '…' }));
				box.appendChild(el('p', { class: 'fh-fd-voice__heard', text: t('heard', 'Heard') + ': ' + v.heard }));
			} else {
				if (v.error) {
					box.appendChild(el('p', { class: 'fh-fd-warn', text: speechText(v.error, kit.i18n) }));
				}
				box.appendChild(el('p', { class: 'fh-fd-muted', text: voiceApi() ? t('sayLike', 'Say it like: "Check in a 6 inch Blonde naso into Tank 511"') : t('typeLike', 'Type it like: "Check in a 6 inch Blonde naso into Tank 511"') }));
				var input = el('input', { class: 'fh-fd-input fh-fd-input--bag', type: 'text', id: 'fh-fd-bag-text', placeholder: t('typeBag', 'Type a bag'), autocomplete: 'off', value: v.heard || '' });
				input.addEventListener('keydown', function (e) {
					if (e.key === 'Enter' && input.value.trim()) {
						e.preventDefault();
						read([input.value.trim()]);
					}
				});
				box.appendChild(el('div', { class: 'fh-fd-row fh-fd-row--bag' }, [input, wetButton(t('go', 'Go'), 'fh-fd-btn--primary', function () { if (input.value.trim()) { read([input.value.trim()]); } })]));
				if (v.typed) {
					root.setTimeout(function () { input.focus(); }, 50);
				}
			}
			app.appendChild(box);
			kit.bar([
				wetButton(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { stopVoice(); kit.go('unpack'); }),
				!v.listening && voiceApi() ? wetButton(t('sayAgain', 'Say it again'), 'fh-fd-btn--mic', startVoice) : null
			]);
		}

		function stopVoice() {
			if (u.voice && u.voice.rec) {
				try {
					u.voice.rec.abort();
				} catch (e) { /* stopped already */ }
			}
			u.voice = null;
		}

		/* Which fish? — a weak or close match, or a fish not on the order. */
		function renderWhich(app) {
			var r = u.which || {};
			var spoken = String(r.words || '');
			app.appendChild(kit.header(t('whichFish', 'Which fish?'), [r.heard ? 'You said: "' + r.heard + '"' : '']));
			if (r.not_on_order) {
				app.appendChild(el('p', { class: 'fh-fd-warn fh-fd-readback__line is-main', text: r.not_on_order + ' is not on fish order ' + u.screen.order.ref + '.' }));
			}
			var rows = (r.candidates || []).map(function (c) { return lineById(c.line_id); }).filter(Boolean);
			app.appendChild(el('div', { class: 'fh-fd-list' }, rows.map(function (line) {
				return el('button', { type: 'button', class: 'fh-fd-unpack-line', on: { click: function () { pick(line); } } }, [
					el('span', { class: 'fh-fd-unpack-line__no', text: String(line.no) }),
					el('span', { class: 'fh-fd-unpack-line__text', text: lineText(line) }),
					el('span', { class: 'fh-fd-unpack-line__go', text: '›' })
				]);
			})));
			var all = el('details', { class: 'fh-fd-unpack-all' }, [el('summary', { text: r.not_on_order ? t('oneOfLines', 'It is one of the lines…') : 'Another line…' })].concat(u.screen.lines.map(function (line) {
				return el('button', { type: 'button', class: 'fh-fd-unpack-line', on: { click: function () { pick(line); } } }, [el('span', { class: 'fh-fd-unpack-line__no', text: String(line.no) }), el('span', { class: 'fh-fd-unpack-line__text', text: lineText(line) })]);
			})));
			app.appendChild(all);
			function pick(line) {
				if (r.intent === 'not_came' && line) {
					// "The … did not come" with two or more lines of that fish: the line picked gets
					// "Did not come", as with one line — never a bag sheet.
					u.notCame = line;
					kit.go('bagNotCame');
					return;
				}
				// A line picked by hand after a miss: the bag sheet offers "Remember …" as its own tap (nothing learned without it).
				openBag(line, bagDraft(r, line, pageTank()), spoken && line ? { alias: spoken, lineId: line.id, name: line.name } : null);
			}
			kit.bar([
				// Only a fish name heard that matches no line can be added (never a mumble, never a fish on the order).
				r.not_on_order ? wetButton(t('addToOrder', 'Add it to this order'), 'fh-fd-btn--primary', function () { var dr = bagDraft(r, null, pageTank()); dr.species = r.not_on_order; openBag(null, dr); u.showEdit = true; kit.render(); }) : null,
				wetButton(againText(), 'fh-fd-btn--quiet', startVoice),
				wetButton(t('back', 'Back'), 'fh-fd-btn--quiet', function () { kit.go('unpack'); })
			]);
		}

		return {
			isView: isView,
			start: start,
			open: open,
			afterUndo: afterUndo,
			/* A sentence read on the tank screen, handed over: "Unpack order 2026-14 instead". */
			readText: function (param, text) {
				start(param, function () { read([text]); });
			},
			render: function (app) {
				switch (state.view) {
					case 'unpackOrders': renderOrders(app); break;
					case 'unpackWhen': renderWhen(app); break;
					case 'bag': renderBag(app); break;
					case 'bagVoice': renderVoice(app); break;
					case 'bagWhich': renderWhich(app); break;
					case 'bagNotCame': renderNotCame(app); break;
					default: renderList(app);
				}
			}
		};
	};

	root.fhUnpack = api;

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}
}(typeof window !== 'undefined' ? window : this));
