/**
 * Clean Room front desk — the phone screen. Inlined into the page by
 * Front_Desk::maybe_render() together with window.fhFrontDesk (config).
 *
 * Every screen is built with the DOM API from the data the server sends
 * (never innerHTML from data); every write goes through the one AJAX
 * action fishotel_cleanroom_act and re-renders from the reply. What the
 * page has to say it says in the status line — the first row of the
 * button bar, always there, always the same height — and a stay change
 * puts an Undo there that posts a compensating event: filled for
 * settings.undoSeconds, then quiet until the next write, and never past
 * settings.undoWindow.
 *
 * The fastest path is a loss (Jeff counts bodies): one tap on "−1 lost"
 * on the fish's row, or Lost → the row — so the fish rows come first and
 * the Today strip (the to-do) sits under them, folded to one line until
 * tapped. Arrivals only ever go into a Spa tank. A move with a smaller
 * quantity splits the group; a tank with one group skips "Which fish?".
 *
 * A group's sale state (saleSummary) reads its chosen sale date — its
 * own, else its batch's — or "Sale date not set" with the suggestion, and
 * warns "still in the Spa" when the date has come before it was cleared.
 *
 * A group's size (one of the standard sizes the server sends in
 * screen.sizes) shows beside its name (sizeText); the Arrival sheet
 * has a Size dropdown of them — optional.
 *
 * A fish nobody knows yet is checked in with "Unknown fish (??)" beside
 * "use as an unlisted fish": it reads "??" and what was typed
 * (unknownName) and its row says "needs identifying". A group's sheet has
 * Identify / Correct the fish: the same species search and the Size
 * dropdown, one post — the server corrects the stay and its fish
 * order line together.
 *
 * The Dose sheet does the sum for any medication of the list the server
 * sends (screen.medications): the water — the whole system or this tank —,
 * then per gallon a rate (the medication's own, a named dose, or the rate
 * of a schedule step due today) or to a level "Now" and "Bring it to"
 * (for the copper product: today's reading and the due step's level, else
 * the copper target), a Top-up switch for after a water change, and the
 * result line with its working. The amount field is filled with the
 * result and stays editable — what was really added is what is logged.
 * The Calculator is the same sum for any number of gallons and saves
 * nothing. The sum itself is js/dose-math.js (the server's Dose::plan()),
 * inlined before this file; a spoken dose comes back from the server with
 * its sum and is never auto-confirmed — a dose has no Undo button (a
 * wrong one is corrected on the day's list, 0.46.44).
 *
 * A temporary tank (a slot of the own-water building: "TEMP 1 · 901") has
 * its own screens: a free slot says "Nothing is set up here" and offers
 * Set up — what it is for leads to the treatment, shown before anything
 * is saved —; one that is set up shows its kind, purpose, schedule and
 * its own day, with Schedule (its own steps, for this tank alone) and
 * Take down. The tank picker has a "Today" entry: everything due today
 * as one list by water system, ticked once per system (the server's
 * Todo). A move of a group still in quarantine into a CLEAN temporary
 * tank asks first: it clears the group.
 *
 * The pure helpers (normalizeNumberWords, previewSentence, tankValue,
 * englishValue, fmt, escapeHtml, saleSummary, sizeText, unknownName,
 * doseStart, rateChoices, pickChoice, doseFields, and the temporary tanks'
 * and the list's: tankHeading, offerTemplates, previewLines, lineDetail,
 * feedText, flagText, todoHeadline, stripLine, moveClears, gridTanks) are exported
 * for tests/front-desk.test.js, tests/front-desk-dose.test.js and
 * tests/temp-tanks.test.js, and the file skips the DOM wiring when there
 * is no document / config.
 *
 * @package FisHotel\Misc\Sections\Clean_Room
 */

/* global module, require */
(function (root) {
	'use strict';

	/* The dose maths: inlined before this file on the page, required in node. */
	var doseMath = root.fhDoseMath || (typeof require === 'function' ? require('./dose-math.js') : null);

	/* The plugin's dates (admin/js/fishotel-dates.js): inlined before this file on the page, required in node. */
	var fhDates = root.fhDates || (typeof require === 'function' ? require('../../../../admin/js/fishotel-dates.js') : null);

	/**
	 * A stored date (YYYY-MM-DD) as a person reads it: 11-27-26. Only for
	 * words on the screen — every value, min, max and posted date stays
	 * as the server sent it.
	 *
	 * @param {string} ymd A stored date.
	 * @return {string}
	 */
	function usDate(ymd) {
		return fhDates ? fhDates.us(ymd) : String(ymd === null || typeof ymd === 'undefined' ? '' : ymd);
	}

	/* ---------------------------------------------------------------- */
	/*  Pure helpers                                                     */
	/* ---------------------------------------------------------------- */

	var WORDS = {
		zero: 0, one: 1, two: 2, three: 3, four: 4, five: 5, six: 6, seven: 7, eight: 8, nine: 9,
		ten: 10, eleven: 11, twelve: 12, thirteen: 13, fourteen: 14, fifteen: 15, sixteen: 16,
		seventeen: 17, eighteen: 18, nineteen: 19, twenty: 20, thirty: 30, forty: 40, fifty: 50,
		sixty: 60, seventy: 70, eighty: 80, ninety: 90, hundred: 100
	};

	/**
	 * printf-lite: %s / %d, positional (%1$s) or sequential.
	 *
	 * @param {string} template Template.
	 * @return {string}
	 */
	function fmt(template) {
		var args = Array.prototype.slice.call(arguments, 1);
		var i = 0;
		return String(template || '').replace(/%(\d+\$)?[ds]/g, function (match, pos) {
			var index = pos ? parseInt(pos, 10) - 1 : i++;
			return typeof args[index] === 'undefined' ? '' : args[index];
		});
	}

	/**
	 * Escape text for insertion into HTML.
	 *
	 * @param {*} text Text.
	 * @return {string}
	 */
	function escapeHtml(text) {
		return String(text === null || typeof text === 'undefined' ? '' : text)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;');
	}

	function tokenValue(token) {
		if (/^\d+$/.test(token)) {
			return parseInt(token, 10);
		}
		return Object.prototype.hasOwnProperty.call(WORDS, token) ? WORDS[token] : null;
	}

	/**
	 * Plain English value of a run of values: [20, 2] → 22, [1, 100, 20, 1]
	 * → 121, [4] → 4; null when the run is not a number ([4, 6]).
	 *
	 * @param {number[]} values Values.
	 * @return {number|null}
	 */
	function englishValue(values) {
		if (!values || !values.length) {
			return null;
		}
		var current = 0;
		var prev = null;
		for (var i = 0; i < values.length; i++) {
			var v = values[i];
			if (v === 100) {
				current = Math.max(1, current) * 100;
			} else if (v >= 20 && v % 10 === 0) {
				if (prev !== null && prev < 100) {
					return null;
				}
				current += v;
			} else {
				if (prev !== null && prev < 20) {
					return null;
				}
				current += v;
			}
			prev = v;
		}
		return current;
	}

	/**
	 * A tank number from a run of number words: "one twenty one" → 121,
	 * "five twenty one" → 521, "five two one" → 521, "one hundred and
	 * twenty one" → 121, "1 21" → 121; null when the run is not one.
	 *
	 * @param {string[]} words Tokens of the run.
	 * @return {number|null}
	 */
	function tankValue(words) {
		if (!words || !words.length) {
			return null;
		}
		var allDigits = words.every(function (w) { return /^\d+$/.test(w); });
		if (allDigits) {
			var joined = words.join('');
			var value = parseInt(joined, 10);
			return (joined.length === 3 && value >= 100) ? value : null;
		}
		var values = [];
		for (var i = 0; i < words.length; i++) {
			var v = tokenValue(words[i]);
			if (v === null) {
				return null;
			}
			values.push(v);
		}
		if (values.indexOf(100) !== -1) {
			var total = englishValue(values);
			return (total !== null && total >= 100 && total <= 999) ? total : null;
		}
		if (values.length === 1) {
			return (values[0] >= 100 && values[0] <= 999) ? values[0] : null;
		}
		var single = values.every(function (n) { return n <= 9; });
		if (single && values.length === 3) {
			return values[0] * 100 + values[1] * 10 + values[2];
		}
		if (values[0] >= 1 && values[0] <= 9) {
			var rest = englishValue(values.slice(1));
			if (rest !== null && rest >= 0 && rest <= 99) {
				return values[0] * 100 + rest;
			}
		}
		return null;
	}

	function obeysRule(number) {
		if (number < 111 || number > 999) {
			return false;
		}
		var level = Math.floor((number % 100) / 10);
		return (level === 1 || level === 2) && number % 10 >= 1;
	}

	/**
	 * Number words → digits, the way the server's parser reads them:
	 * "four pajama cardinals in one twenty one" → "4 pajama cardinals in
	 * 121", "twenty one clowns" → "21 clowns", "four six line wrasse" →
	 * "4 6 line wrasse" (not 46 — "six" is part of the fish). A run that
	 * forms a known tank number becomes that number; "a couple" / "a
	 * dozen" / "two point four" are left for the server.
	 *
	 * @param {string}   text       Text.
	 * @param {number[]} knownTanks Tank numbers (empty = any number obeying the rule).
	 * @return {string}
	 */
	function normalizeNumberWords(text, knownTanks) {
		var known = Array.isArray(knownTanks) ? knownTanks.map(function (n) { return parseInt(n, 10); }) : [];
		var tokens = String(text || '').toLowerCase().replace(/[-–—]/g, ' ').split(/\s+/).filter(Boolean);
		var out = [];
		var i = 0;

		function isKnown(n) {
			return known.length ? known.indexOf(n) !== -1 : obeysRule(n);
		}

		while (i < tokens.length) {
			if (tokenValue(tokens[i]) === null) {
				out.push(tokens[i]);
				i++;
				continue;
			}
			var run = [];
			var j = i;
			while (j < tokens.length) {
				if (tokenValue(tokens[j]) !== null) {
					run.push(tokens[j]);
					j++;
					continue;
				}
				if (tokens[j] === 'and' && run.length && tokens[j - 1] === 'hundred' && j + 1 < tokens.length && tokenValue(tokens[j + 1]) !== null) {
					j++;
					continue;
				}
				break;
			}
			var allDigits = run.every(function (w) { return /^\d+$/.test(w); });
			var tank = tankValue(run);
			if (tank !== null && isKnown(tank) && (run.length >= 2 || String(run[0]).length >= 3)) {
				out.push(String(tank));
				i = j;
				continue;
			}
			if (!allDigits) {
				var english = englishValue(run.map(tokenValue));
				if (english !== null) {
					out.push(String(english));
					i = j;
					continue;
				}
			}
			for (var k = 0; k < run.length; k++) {
				out.push(/^\d+$/.test(run[k]) ? run[k] : String(tokenValue(run[k])));
			}
			i = j;
		}

		return out.join(' ');
	}

	/**
	 * The preview in plain words — the same sentence the server's
	 * Parser::summary() builds: "1 × Pajama Cardinalfish lost in Tank 521",
	 * "Which fish? 2 lost in Tank 513", "Move 2 × Ocellaris Clownfish from
	 * Tank 521 to Tank 221", "Copper 2.4 in Tank 521", "Dose: Copper Power,
	 * 2.16 → 2.40 ppm · Tank 521" (a dose's preview then shows the sum the
	 * server sent with it).
	 *
	 * @param {Object} p A parse result.
	 * @return {string}
	 */
	function previewSentence(p) {
		p = p || {};
		var needs = Array.isArray(p.needs) ? p.needs : [];
		var species = p.species || {};
		var name = species.name ? String(species.name) : 'fish';
		var qty = (p.qty === null || typeof p.qty === 'undefined' || p.qty === '') ? null : parseInt(p.qty, 10);
		var tank = p.tank > 0 ? 'Tank ' + parseInt(p.tank, 10) : 'which tank?';
		var to = p.to_tank > 0 ? 'Tank ' + parseInt(p.to_tank, 10) : 'which tank?';
		var ask = needs.indexOf('species') !== -1;
		var subject = ask ? '' : name;
		var what = ((qty !== null ? qty + ' × ' : '') + subject).replace(/^[\s×]+|[\s×]+$/g, '');
		if (what === '') {
			what = p.all ? 'all fish' : 'fish';
		}
		var prefix = ask ? 'Which fish? ' : '';

		switch (String(p.intent || '')) {
			case 'move':
				return prefix + 'Move ' + ((p.all && qty === null) ? 'all fish' : what) + ' from ' + tank + ' to ' + to;
			case 'loss':
				var reason = p.reason ? ' (' + (p.reason === 'doa' ? 'DOA' : String(p.reason).toUpperCase()) + ')' : '';
				return prefix + ((qty === null && !ask) ? '1 × ' : '') + what + ' lost in ' + tank + reason;
			case 'sold':
				return prefix + ((qty === null && !ask) ? '1 × ' : '') + what + ' shipped from ' + tank;
			case 'copper':
				var value = (p.value === null || typeof p.value === 'undefined') ? 'how much?' : String(parseFloat(Number(p.value).toFixed(2)));
				return 'Copper ' + value + ' in ' + tank;
			case 'clear':
				return prefix + (ask ? 'finished QT' : name + ' in ' + tank + ' finished QT today');
			case 'count':
				return prefix + 'Count: ' + (qty === null ? 'how many? ' : qty + ' × ') + (ask ? '' : name) + ' in ' + tank;
			case 'note':
				return 'Note on ' + tank + ': ' + String(p.note || '');
			case 'dose':
				var d = p.dose || {};
				var text = 'Dose: ' + String(d.label || '');
				var lu = d.level_unit ? ' ' + String(d.level_unit) : '';
				if (present(d.amount)) {
					text += ' ' + doseMath.num(Number(d.amount), 2) + ' ' + String(d.unit || '');
				} else if (present(d.now) && present(d.target)) {
					text += ', ' + doseMath.levelText(Number(d.now)) + ' → ' + doseMath.levelText(Number(d.target)) + lu;
				} else if (present(d.target)) {
					text += ', to ' + doseMath.levelText(Number(d.target)) + lu;
				} else if (present(d.now)) {
					text += ', from ' + doseMath.levelText(Number(d.now)) + lu;
				} else if (d.dose_label) {
					text += ' (' + String(d.dose_label) + ')';
				}
				if (d.scope === 'system') {
					text += ' · whole system';
				} else if (d.scope === 'tank') {
					text += ' · this tank only';
				}
				return text + ' · ' + tank;
			case 'arrival':
				var where = needs.indexOf('tank') !== -1 ? 'which Spa tank?' : tank;
				// 0.46.36: what else was heard is read back before anything is written — the size (inches),
				// the day they arrived, the QT start — as the server's Parser::summary() says it.
				var size = p.size && typeof p.size === 'object' ? p.size : null;
				var sized = size && size.label && subject ? ' · ' + String(size.label) : '';
				var when = /^\d{4}-\d{2}-\d{2}$/.test(String(p.arrived || '')) ? ' on ' + weekdayDate(p.arrived) : ' today';
				var line = prefix + ((qty === null && !ask) ? '1 × ' : '') + what + sized + ' arriving in ' + where + when;
				if (p.qt_start && typeof p.qt_start === 'object') {
					line += /^\d{4}-\d{2}-\d{2}$/.test(String(p.qt_start.day || '')) ? ' · QT starts ' + weekdayDate(p.qt_start.day) : ' · Say the day, for example "start QT Monday".';
				}
				if (size && size.ask) {
					var inch = String(parseFloat(Number(size.inches).toFixed(2))) + '"';
					var fits = (size.options || []).map(function (o) { return String(o.label); });
					line += ' · Size: ' + (fits.length ? inch + ' fits ' + fits.join(' and ') : 'no size holds ' + inch) + ' — pick it on the fish.';
				} else if (size && size.label && (size.options || []).length > 1) {
					// The size another chip picked is said as picked, never as "the smaller" (0.46.37).
					line += ' (measured ' + String(parseFloat(Number(size.inches).toFixed(2))) + '": ' + (size.picked ? 'you picked ' + String(size.label) + ')' : 'on the line between two sizes, the smaller; the other is a tap away)');
				}
				return line;
			case 'qt_start':
				var qt = p.qt_start && typeof p.qt_start === 'object' ? p.qt_start : {};
				if (!/^\d{4}-\d{2}-\d{2}$/.test(String(qt.day || ''))) {
					return 'Say the day, for example "start QT Monday".';
				}
				return 'QT start → ' + weekdayDate(qt.day) + ' for ' + (qt.scope === 'system' ? 'the whole system of ' + tank : tank);
			default:
				return 'Say what happened, for example "lost one cardinal in 521".';
		}
	}

	/**
	 * The words of the Dates screen's "Sale date (this group)" field
	 * (pure): the suggestion chip, the "no own date" chip — shown only on
	 * a group that has its own date; it posts an empty date, what saving
	 * an empty field does — and the hint under the field. Dates read
	 * 11-27-26; the group's own values stay as the server sent them.
	 *
	 * @param {Object} o       Occupant (saleSuggested, saleReadyManual, batchSaleDate).
	 * @param {string} picked  What the calendar holds now (YYYY-MM-DD or '').
	 * @param {Object} strings suggestedOn, useBatchDate, noOwnDate, readyBatch, readyNone.
	 * @return {{suggest: string, remove: string, hint: string}}
	 */
	function saleDateWords(o, picked, strings) {
		var s = strings || {};
		var get = function (key, fallback) { return s[key] ? s[key] : fallback; };
		o = o || {};
		return {
			suggest: o.saleSuggested && o.saleSuggested !== picked ? fmt(get('suggestedOn', 'suggested %s'), usDate(o.saleSuggested)) : '',
			remove: o.saleReadyManual ? (o.batchSaleDate ? fmt(get('useBatchDate', 'Use the fish order\'s date (%s)'), usDate(o.batchSaleDate)) : get('noOwnDate', 'No date')) : '',
			hint: o.batchSaleDate ? fmt(get('readyBatch', 'Empty = its fish order\'s Ready to ship day (%s).'), usDate(o.batchSaleDate)) : get('readyNone', 'Empty = no Ready to ship day: its fish order has none yet (set it on the fish order: Systems → Fish orders → "Ready to ship").')
		};
	}

	/**
	 * A group's sale state in words: "on sale 10-30-26 · from the batch",
	 * "on sale … · own date", or "Sale date not set · suggested …"; and the
	 * "still in the Spa" warning when it is for sale but not cleared.
	 *
	 * @param {Object} o       Occupant (saleReadyDate, saleSource, saleSuggested, readyInSpa).
	 * @param {Object} strings readyOn, saleOwn, saleBatch, noSaleDate, suggestedOn, stillInSpa (English fallbacks).
	 * @return {{text: string, short: string, warning: string}}
	 */
	function saleSummary(o, strings) {
		var s = strings || {};
		var get = function (key, fallback) { return s[key] ? s[key] : fallback; };
		o = o || {};
		var out = { text: '', short: '', warning: '' };
		if (o.saleReadyDate) {
			out.short = fmt(get('readyOn', 'ready %s'), usDate(o.saleReadyDate));
			out.text = out.short + ' · ' + (o.saleSource === 'own' ? get('saleOwn', 'this group\'s own date') : get('saleBatch', 'from its fish order'));
		} else {
			out.short = get('noSaleDate', 'No Ready to ship day set yet');
			out.text = out.short + (o.saleSuggested ? ' · ' + fmt(get('suggestedOn', 'suggested %s'), usDate(o.saleSuggested)) : '');
		}
		if (o.readyInSpa) {
			out.warning = get('stillInSpa', 'Ready to ship day passed, still in the Spa');
		}
		return out;
	}

	/**
	 * A group's size beside its name: '' without one, its label, and
	 * " (not a standard size)" when it is no longer in the list.
	 *
	 * @param {Object} o       Occupant (size, sizeStandard).
	 * @param {Object} strings notStandard (English fallback).
	 * @return {string}
	 */
	function sizeText(o, strings) {
		if (!o || !o.size) {
			return '';
		}
		if (o.sizeStandard === false) {
			return String(o.size) + ' (' + ((strings && strings.notStandard) || 'not a standard size') + ')';
		}
		return String(o.size);
	}

	/**
	 * The name of an unknown fish: "??", or "?? " + what it looks like; a
	 * mark that is already there is not doubled (the server's
	 * Identify::unknown_name()).
	 *
	 * @param {*} description What was typed.
	 * @return {string}
	 */
	function unknownName(description) {
		var text = description === null || typeof description === 'undefined' || typeof description === 'boolean' || typeof description === 'object' ? '' : String(description);
		text = text.replace(/\s+/g, ' ').replace(/^ +| +$/g, '').replace(/^[? ]+/, '').replace(/^ +| +$/g, '');
		return (text === '' ? '??' : '?? ' + text).substring(0, 120);
	}

	/**
	 * A group's dates in words, with Unknown as a state of its own: the day
	 * ("day 12", "day ?" when the check-in is not known, '' without one),
	 * the arrival ("in since 2026-10-02" while in quarantine, "arrived:
	 * unknown"), the clearing ("cleared 2026-10-20", "cleared: unknown")
	 * and, for a group still in quarantine (not cleared) whose check-in is
	 * not known, that its treatment day is unknown too.
	 *
	 * @param {Object} o       Occupant (day, status, checkinDate, checkinUnknown, clearedDate, clearedUnknown).
	 * @param {Object} strings day, dayUnknown, inSince, arrivedUnknown, clearedOn, clearedUnknown, treatUnknown.
	 * @return {{day: string, arrived: string, cleared: string, treatment: string}}
	 */
	function datesText(o, strings) {
		var s = strings || {};
		var get = function (key, fallback) { return s[key] ? s[key] : fallback; };
		o = o || {};
		var out = { day: '', arrived: '', cleared: '', treatment: '', qt: '' };
		if (o.qtWaiting) {
			// QT starts later than the fish arrived (0.46.36): no treatment day yet — "waiting", never "day 0".
			out.day = get('qtWaiting', 'waiting');
			out.qt = fmt(get('qtStarts', 'QT starts %s'), usDate(o.qtStart || o.qtOwn));
			out.arrived = o.checkinDate ? fmt(get('inSince', 'Received %s'), usDate(o.checkinDate)) : get('arrivedUnknown', 'Received: unknown'); // "Received", as everywhere (0.46.37).
		} else if (o.checkinUnknown) {
			out.day = get('dayUnknown', 'day ?');
			out.arrived = get('arrivedUnknown', 'Received: unknown');
			if (o.status === 'in_qt' && !o.unrecorded) {
				out.treatment = get('treatUnknown', 'treatment day unknown — set the Received day');
			}
		} else {
			out.day = (o.day === null || typeof o.day === 'undefined') ? '' : fmt(get('day', 'day %d'), o.day);
			out.arrived = o.checkinDate ? fmt(get('inSince', 'Received %s'), usDate(o.checkinDate)) : '';
		}
		if (!o.qtWaiting && o.qtStart) {
			out.qt = fmt(get('qtStarted', 'QT started %s'), usDate(o.qtStart));
		}
		if (o.clearedDate) {
			out.cleared = fmt(get('clearedOn', 'Finished QT %s'), usDate(o.clearedDate));
		} else if (o.clearedUnknown) {
			out.cleared = get('clearedUnknown', 'Finished QT: day not recorded');
		}
		return out;
	}

	/**
	 * What the Dates sheet's cleared Save posts (pure): the date typed; an
	 * empty box unsets the date — except on a group cleared on an unknown
	 * date, where an empty box is no answer (null: ask for the date). The
	 * "Not cleared" chip stays the one deliberate way to unset that.
	 *
	 * @param {Object} o    Occupant (stayId, clearedUnknown).
	 * @param {string} date The box ('' when empty).
	 * @param {number} tank The page's tank number.
	 * @return {Object|null}
	 */
	function clearedSaveFields(o, date, tank) {
		o = o || {};
		if (!date) {
			return o.clearedUnknown ? null : { act: 'clear', tank: tank, stay_id: o.stayId, unset: 1, via: 'qr' };
		}
		return { act: 'clear', tank: tank, stay_id: o.stayId, date: date, via: 'qr' };
	}

	/**
	 * What the "Add fish already here" sheet's Save posts (pure). Each of
	 * the three questions is Unknown unless it was answered: arrived and
	 * cleared are a date or 'unknown' — in quarantine "not cleared yet"
	 * ('no') is the default and Unknown is not offered; in a clean tank a
	 * fish counts as cleared, its date Unknown unless one is given.
	 *
	 * @param {Object}  f     The sheet: species, productId, unknown, qty, size, arrived, cleared, supplier, origin.
	 * @param {number}  tank  The page's tank number.
	 * @param {boolean} clean Whether the tank behaves as a clean tank.
	 * @return {Object}
	 */
	function existingFields(f, tank, clean) {
		f = f || {};
		var date = function (value) { return /^\d{4}-\d{2}-\d{2}$/.test(String(value || '')) ? String(value) : ''; };
		var text = function (value) { return String(value === null || typeof value === 'undefined' ? '' : value).replace(/^\s+|\s+$/g, ''); };
		return {
			act: 'existing',
			tank: tank,
			species: f.species || '',
			product_id: f.productId || 0,
			unknown: f.unknown ? 1 : 0,
			qty: f.qty || 1,
			size: f.size || '',
			arrived: date(f.arrived) || 'unknown',
			cleared: date(f.cleared) || (clean ? 'unknown' : 'no'),
			supplier: text(f.supplier) || 'unknown',
			origin: text(f.origin) || 'unknown',
			via: 'qr'
		};
	}

	/* Whether a value was given at all (0 counts; '', null and undefined do not). */
	function present(value) {
		return value !== null && typeof value !== 'undefined' && value !== '';
	}

	/**
	 * What the Dose sheet starts with for a medication in a water: the rate
	 * (a due schedule step's, else the medication's own), "Now" (today's
	 * reading — the copper product only) and "Bring it to" (a due step's
	 * level, else the copper target), as the server worked them out
	 * (Dose::defaults()); the levels as text for the fields.
	 *
	 * @param {Object} med   A medication of screen.medications.
	 * @param {Object} water tank.dose.system or tank.dose.tank: gallons, reading, meds.
	 * @return {{rate: number|null, rateFrom: string, now: string, nowAt: string, target: string, targetFrom: string, options: Object[], dosed: Object|null}}
	 *         dosed = the medication's latest dose in that water today ({text, at, after}), or null.
	 */
	function doseStart(med, water) {
		var start = (med && water && water.meds && water.meds[med.key]) || {};
		return {
			rate: present(start.rate) ? Number(start.rate) : (med && present(med.rate) ? Number(med.rate) : null),
			rateFrom: start.rateFrom || '',
			now: present(start.now) ? String(start.now) : '',
			nowAt: start.nowAt || '',
			target: present(start.target) ? String(start.target) : '',
			targetFrom: start.targetFrom || '',
			options: Array.isArray(start.options) ? start.options : [],
			dosed: start.dosed && typeof start.dosed === 'object' ? start.dosed : null
		};
	}

	/**
	 * The rates a per-gallon medication can be dosed at, as chips: its own,
	 * its named doses, and the rates of the schedule steps due today — a
	 * step's rate that is one of the others marks that one "due" instead of
	 * adding a chip.
	 *
	 * @param {Object}   med     Medication (unit, per, rate, doses).
	 * @param {Object[]} options Due steps: {value, label, day}.
	 * @param {Object}   strings The words of the sum (optional).
	 * @return {Object[]} {rate, name, text, due, step}.
	 */
	function rateChoices(med, options, strings) {
		var out = [];
		if (!med || med.mode !== 'per_gallon') {
			return out;
		}
		function words(rate) {
			return doseMath.rateText(rate, med.unit, med.per, strings);
		}
		out.push({ rate: Number(med.rate), name: '', text: words(med.rate), due: false, step: '' });
		(med.doses || []).forEach(function (dose) {
			out.push({ rate: Number(dose.rate), name: String(dose.label), text: String(dose.label) + ' · ' + words(dose.rate), due: false, step: '' });
		});
		(options || []).forEach(function (option) {
			var hit = false;
			out.forEach(function (choice) {
				if (Math.abs(choice.rate - Number(option.value)) < 1e-6) {
					choice.due = true;
					choice.step = choice.step || String(option.label || '');
					hit = true;
				}
			});
			if (!hit) {
				out.push({ rate: Number(option.value), name: '', text: words(option.value), due: true, step: String(option.label || '') });
			}
		});
		return out;
	}

	/**
	 * The chip that stands for a rate: the one with that rate and that
	 * name, else a named dose at that rate, else any at that rate, else the
	 * first (the medication's own).
	 *
	 * @param {Object[]} choices rateChoices().
	 * @param {number}   rate    The rate chosen.
	 * @param {string}   name    The named dose chosen ('' = none).
	 * @return {Object|null}
	 */
	function pickChoice(choices, rate, name) {
		var at = (choices || []).filter(function (choice) { return present(rate) && Math.abs(choice.rate - Number(rate)) < 1e-6; });
		var exact = at.filter(function (choice) { return choice.name === String(name || ''); });
		var named = at.filter(function (choice) { return choice.name !== ''; });
		if (name && exact.length) {
			return exact[0];
		}
		return named[0] || at[0] || (choices && choices[0]) || null;
	}

	/**
	 * What Save posts for a dose: the medication, the amount as it stands
	 * in the field with its unit, the water — and, when the sum stood
	 * behind it, `calc` with the sum's inputs (the rate and a named dose,
	 * or now and target), so the server writes the working into the log.
	 * The readings of a medication dosed to a level go along even when the
	 * gallons are not known. The top-up goes along whenever it is on.
	 *
	 * @param {Object} med  Medication.
	 * @param {Object} f    The sheet's form: amount, unit, whole, rate, rateLabel, now, target, topup, changed, changedUnit.
	 * @param {Object} plan The sum (doseMath.plan()), or null.
	 * @return {Object}
	 */
	function doseFields(med, f, plan) {
		var fields = { medication: med.key, amount: f.amount, unit: f.unit, whole: f.whole ? 1 : 0 };
		var state = plan ? plan.state : '';
		if (med.mode === 'to_level' && ['ok', 'nothing', 'no_gallons'].indexOf(state) !== -1) {
			fields.calc = 1;
			fields.now = f.now;
			fields.target = f.target;
		} else if (med.mode === 'per_gallon' && state === 'ok') {
			fields.calc = 1;
			fields.rate = f.rate;
			if (f.rateLabel) {
				fields.dose_label = f.rateLabel;
			}
		}
		if (f.topup) {
			fields.topup = 1;
			if (present(f.changed)) {
				fields.changed = f.changed;
				fields.changed_unit = f.changedUnit === 'gal' ? 'gal' : 'pct';
			}
		}
		return fields;
	}

	/* ---------------------------------------------------------------- */
	/*  Pure helpers: temporary tanks and the day's list                 */
	/* ---------------------------------------------------------------- */

	/**
	 * What a tank is called at the top of its screen: "TEMP 1 · 901" for a
	 * temporary slot, "Tank 521" for any other.
	 *
	 * @param {Object} tk The screen's tank (number, temp).
	 * @return {string}
	 */
	function tankHeading(tk) {
		if (tk && tk.temp && tk.temp.label) {
			return tk.temp.label + ' · ' + tk.number;
		}
		return 'Tank ' + (tk ? tk.number : '');
	}

	/**
	 * The schedules a "what is it for" offers: the ones carrying that tag
	 * (whatever its case) first, the rest after. A tag no template carries
	 * offers none first.
	 *
	 * @param {Object[]} templates name, tags[].
	 * @param {string}   tag       What it is for.
	 * @return {{matching: string[], others: string[]}}
	 */
	function offerTemplates(templates, tag) {
		var wanted = String(tag === null || typeof tag === 'undefined' ? '' : tag).replace(/\s+/g, ' ').replace(/^ +| +$/g, '').toLowerCase();
		var out = { matching: [], others: [] };
		(templates || []).forEach(function (template) {
			var carries = wanted !== '' && (template.tags || []).some(function (candidate) {
				return String(candidate).toLowerCase() === wanted;
			});
			(carries ? out.matching : out.others).push(String(template.name));
		});
		return out;
	}

	/**
	 * What a schedule does, one line per step that is not the feeding:
	 * "Furan-2 — days 2, 4, 6" and, when the step names a medication its
	 * label does not already spell out, " · Metronidazole".
	 *
	 * @param {Object|null} template name, preview[] (label, when, medication).
	 * @return {string[]}
	 */
	function previewLines(template) {
		if (!template || !template.preview) {
			return [];
		}
		return template.preview.map(function (step) {
			var line = String(step.label) + ' — ' + String(step.when);
			var medication = String(step.medication || '');
			if (medication && String(step.label).toLowerCase().indexOf(medication.toLowerCase()) === -1) {
				line += ' · ' + medication;
			}
			return line;
		});
	}

	/**
	 * What a line of the list says beside its step: the medication and the
	 * dose it names ("Praziquantel · suggested 1.9 g for 205 gal"), '' when
	 * it names neither.
	 *
	 * @param {Object} item A to-do item (medication, dose).
	 * @return {string}
	 */
	function lineDetail(item) {
		var bits = [];
		if (item && item.medication) {
			bits.push(String(item.medication));
		}
		if (item && item.dose) {
			bits.push(String(item.dose));
		}
		return bits.join(' · ');
	}

	/**
	 * The feeding of a building as one line: "Feed — 7 tanks with fish",
	 * and "· 3 left" while some are fed and some are not.
	 *
	 * @param {Object} item    A feed line (label, count, left).
	 * @param {Object} strings feedOne, feedMany, leftN (English fallbacks).
	 * @return {string}
	 */
	function feedText(item, strings) {
		var s = strings || {};
		var count = parseInt(item && item.count, 10) || 0;
		var left = parseInt(item && item.left, 10) || 0;
		var early = ((item && item.early) || []).join('; '); // Fish not checked in yet (0.46.42): their tanks are never "with fish".
		var withFish = count - (parseInt(item && item.uncounted, 10) || 0);
		var text = fmt(withFish === 1 ? (s.feedOne || '%1$s — %2$d tank with fish') : (s.feedMany || '%1$s — %2$d tanks with fish'), item ? item.label : '', withFish);
		if (early) {
			text = withFish ? text + ' ' + (s.andWord || 'and') + ' ' + early : item.label + ' — ' + early;
		}
		if (left > 0 && left < count) {
			text += ' · ' + fmt(s.leftN || '%d left', left);
		}
		return text;
	}

	function plainNumber(value) {
		return String(parseFloat(Number(value).toFixed(2)));
	}

	/**
	 * A copper flag at the top of the list, in words — the server's
	 * Admin_Temp::flag_text(): "Building 500 · Cu 2.1 — below the floor",
	 * "… · copper reading due today — last one 2.4, 26 h ago", "… · copper
	 * reading overdue — no reading yet".
	 *
	 * @param {Object} flag    where, low, due, overdue, value, ago.
	 * @param {Object} strings flagLow, flagDue, flagOverdue, flagNone, flagLast.
	 * @return {string}
	 */
	function flagText(flag, strings) {
		var s = strings || {};
		var value = (!flag || flag.value === null || typeof flag.value === 'undefined') ? '' : plainNumber(flag.value);
		var bits = [String(flag ? flag.where : '')];
		if (flag && flag.low) {
			bits.push(fmt(s.flagLow || 'Copper %s — too low: dose to bring it up', value));
		}
		if (flag && flag.due) {
			var what = flag.overdue ? (s.flagOverdue || 'copper reading overdue') : (s.flagDue || 'copper reading due today');
			what += ' — ' + (value === '' ? (s.flagNone || 'no reading yet') : fmt(s.flagLast || 'last one %1$s, %2$s ago', value, flag.ago || ''));
			bits.push(what);
		}
		return bits.join(' · ');
	}

	/**
	 * The count at the top of the list: "7 things left to do", "All done",
	 * or "Nothing is due today".
	 *
	 * @param {Object|null} list    The day's list (left, total).
	 * @param {Object}      strings todoLeft, todoLeftOne, todoAllDone, todoNothing.
	 * @return {string}
	 */
	function todoHeadline(list, strings) {
		var s = strings || {};
		var left = list ? parseInt(list.left, 10) || 0 : 0;
		var total = list ? parseInt(list.total, 10) || 0 : 0;
		if (!total) {
			return s.todoNothing || 'Nothing is due today';
		}
		if (!left) {
			return s.todoAllDone || 'All done';
		}
		return fmt(left === 1 ? (s.todoLeftOne || '%d thing left to do') : (s.todoLeft || '%d things left to do'), left);
	}

	/**
	 * What follows the day's count when something was missed in quarantine
	 * (0.46.39): " · 2 missed"; '' on a day with nothing missed.
	 *
	 * @param {Object|null} list The day's list (missed: count, countText).
	 * @return {string}
	 */
	function missedHeadline(list) {
		var missed = list && list.missed ? list.missed : null;
		var count = missed ? parseInt(missed.count, 10) || 0 : 0;
		return count > 0 ? ' · ' + (missed.countText || String(count)) : '';
	}

	/**
	 * What an answer to a missed line posts (pure; 0.46.39): the act, the
	 * answer (verb), the line (id) and how the page showed it (sig), and
	 * only what the answer asks for — or, when something it asks for is
	 * missing or out of its range, the sentence that says so (nothing is
	 * sent). The server checks it all again.
	 *
	 * @param {Object} item    The line: id, sig.
	 * @param {Object} offer   The answer: verb, date {min, max}, amount {unit, optional}, value, reason.
	 * @param {Object} draft   What was typed: date, amount, unit, value, reason.
	 * @param {Object} strings missedDay, missedAmount, missedValue, missedReason.
	 * @return {{fields: Object}|{error: string}}
	 */
	function missedPost(item, offer, draft, strings) {
		var s = strings || {};
		var d = draft || {};
		var fields = { act: 'missed', verb: String(offer.verb || ''), id: String(item.id || ''), sig: String(item.sig || ''), via: 'qr' };
		if (offer.date) {
			var day = String(d.date || offer.date.value || '');
			if (!/^\d{4}-\d{2}-\d{2}$/.test(day) || day < offer.date.min || day > offer.date.max) {
				// The desk's words (Missed::pick_words()): one day is named alone.
				return { error: offer.date.min === offer.date.max
					? fmt(s.missedDayOne || 'Pick %s.', usDate(offer.date.min))
					: fmt(s.missedDay || 'Pick a day between %1$s and %2$s.', usDate(offer.date.min), usDate(offer.date.max)) };
			}
			fields.date = day;
		}
		if (offer.amount) {
			var amount = String(d.amount === null || typeof d.amount === 'undefined' ? '' : d.amount).trim();
			if (amount !== '' || !offer.amount.optional) {
				var n = parseFloat(amount);
				if (!(n > 0) || n >= 100000 || !/^\d*\.?\d+$/.test(amount)) {
					return { error: s.missedAmount || 'How much went in? Type the amount.' };
				}
				fields.amount = amount;
				fields.unit = String(d.unit || offer.amount.unit || '');
			}
		}
		if (offer.value) {
			var value = String(d.value === null || typeof d.value === 'undefined' ? '' : d.value).trim();
			var v = parseFloat(value);
			if (value === '' || !/^\d*\.?\d+$/.test(value) || v < 0 || v > 10) {
				return { error: s.missedValue || 'Type the reading (0 to 10).' };
			}
			fields.value = value;
		}
		if (offer.reason) {
			var reason = String(d.reason || '').trim();
			if (reason.length < 3 || reason.length > 200) {
				return { error: s.missedReason || 'Why was it not done? A few words.' };
			}
			fields.reason = reason;
		}
		return { fields: fields };
	}

	/**
	 * What a dose or reading of an earlier day posts from the phone (pure;
	 * 0.46.44): the desk's own act, the water the list showed (a temporary
	 * tank by late_tank: `tank` is the page's own), the day, and what (a line
	 * of the schedule: its key alone, ticked for that day). The
	 * server checks everything and works nothing out from what is posted.
	 *
	 * @param {Object} late  The water: scope, building, tank, water.
	 * @param {string} what  line | reading | med:<key> | step:<key>.
	 * @param {Object} draft day, value, key, boxes: [{med, value, unit}].
	 * @param {string} sure  What the server asked about last ('' = nothing).
	 * @return {Object}
	 */
	function latePost(late, what, draft, sure) {
		var boxes = draft.boxes || [];
		var first = boxes[0] || {};
		var trim = function (value) { return String(value === null || typeof value === 'undefined' ? '' : value).trim(); };
		var out = { act: 'log_late', what: what, scope: late.scope, building: late.building, late_tank: late.tank, water: late.water, day: String(draft.day || ''), via: 'qr' };
		if (what === 'line') {
			out.key = draft.key;
			boxes.forEach(function (box) {
				out['amounts[' + box.med + ']'] = trim(box.value);
				out['units[' + box.med + ']'] = String(box.unit || '');
			});
		} else if (what.indexOf('step:') === 0) {
			out.what = 'step';
			out.key = what.slice(5);
		} else if (what === 'reading') {
			out.value = trim(first.value);
		} else {
			out.amount = trim(first.value);
			out.unit = String(first.unit || '');
		}
		if (sure) {
			out.sure = String(sure);
		}
		return out;
	}

	/**
	 * What a change of one of today's entries posts (pure; 0.46.44).
	 *
	 * @param {Object} entry The entry: id, sig, kind.
	 * @param {Object} draft day, amount, unit, value, note.
	 * @param {string} act   log_edit | log_remove | log_back.
	 * @param {string} sure  What the server asked about last ('' = nothing).
	 * @return {Object}
	 */
	function entryPost(entry, draft, act, sure) {
		var out = { act: act, id: String(entry.id), sig: String(entry.sig), via: 'qr' };
		if (act === 'log_edit') {
			out.day = String(draft.day || '');
			if (entry.kind === 'dose') {
				out.amount = String(draft.amount).trim();
				out.unit = String(draft.unit || '');
			} else if (entry.kind === 'copper') {
				out.value = String(draft.value).trim();
			} else if (entry.kind === 'note') {
				out.note = String(draft.note);
			}
		}
		if (sure) {
			out.sure = String(sure);
		}
		return out;
	}

	/** "Log dose for 12-29-26" (pure); a line where no day is chosen. */
	function lateSay(say, ymd) {
		return fmt(say, /^\d{4}-\d{2}-\d{2}$/.test(String(ymd)) ? usDate(ymd) : '…');
	}

	/**
	 * The one line of a tank's "Today" strip: "Today · 2 to do", "Today ·
	 * all done", and — on a day the tank goes without food because fish
	 * ship from its water — "· no feeding" ("Today · no feeding" when
	 * nothing else is due), then "· Cu low".
	 *
	 * @param {Object} tk      The tank (todo, occupants, fast, copper).
	 * @param {Object} strings todayToDo, todayNone, today, noFeeding, cuLow.
	 * @return {string}
	 */
	function stripLine(tk, strings) {
		var s = strings || {};
		var todo = (tk && tk.todo) || [];
		var open = todo.filter(function (i) { return !i.done; }).length;
		var hasFish = !!(tk && tk.occupants && tk.occupants.length);
		var fast = !!(tk && tk.fast);
		var line = open > 0 ? fmt(s.todayToDo || 'Today · %d to do', open) : (hasFish && !(fast && !todo.length) ? (s.todayNone || 'Today · all done') : (s.today || 'Today'));
		if (fast) {
			line += ' · ' + (s.noFeeding || 'no feeding');
		}
		if (tk && (tk.occupants || []).some(function (o) { return o && o.qtWaiting; })) {
			line += ' · ' + (s.qtWaitingStrip || 'waiting for QT'); // Fish waiting for their QT start (0.46.36).
		}
		if (tk && tk.copper && tk.copper.state === 'low') {
			line += ' · ' + (s.cuLow || 'copper low');
		}
		return line;
	}

	/**
	 * Whether moving these groups into a destination clears any of them:
	 * the destination is a clean tank and a group is still in quarantine.
	 *
	 * @param {Object}   dest      A grid tank (clean).
	 * @param {Object[]} occupants The groups that move (status).
	 * @return {boolean}
	 */
	function moveClears(dest, occupants) {
		if (!dest || !dest.clean) {
			return false;
		}
		return (occupants || []).some(function (o) { return !!o && o.status === 'in_qt'; });
	}

	/**
	 * The small line under a tank on the grid: "here", "empty", "3 fish ·
	 * 20G long", or for a temporary tank what is set up in it and its fish.
	 *
	 * @param {Object}  tk        A grid tank (fish, count, empty, temp, sub, sizeLabel).
	 * @param {boolean} isCurrent The tank whose screen this is.
	 * @param {Object}  strings   here, emptyTank, fishN.
	 * @return {string}
	 */
	function tileText(tk, isCurrent, strings) {
		var s = strings || {};
		if (isCurrent) {
			return s.here || 'here';
		}
		// Fish, as the tank's own screen counts them ("3 live"), not groups.
		var fish = typeof tk.fish === 'number' ? fmt(s.fishN || '%d fish', tk.fish) : String(tk.count);
		if (tk.temp) {
			return (tk.sub || '') + (tk.empty ? '' : ' · ' + fish);
		}
		return tk.empty ? (s.emptyTank || 'empty') : fish + ' · ' + (tk.sizeLabel || '');
	}

	/**
	 * How many of the list's copper flags are warnings — the server's
	 * Todo::copper_warnings(): too low, or a test day that went by without
	 * a reading; never a test that is simply due today.
	 *
	 * @param {Object|null} list The day's list (flags).
	 * @return {number}
	 */
	function copperWarnings(list) {
		return ((list && list.flags) || []).filter(function (flag) {
			return !!(flag && (flag.low || flag.overdue));
		}).length;
	}

	/**
	 * The count of copper warnings beside the day's headline: '' for none,
	 * "1 copper warning", "2 copper warnings".
	 *
	 * @param {number} n       Warnings (copperWarnings()).
	 * @param {Object} strings flagsOne, flagsN.
	 * @return {string}
	 */
	function flagsText(n, strings) {
		var s = strings || {};
		if (!n) {
			return '';
		}
		return fmt(n === 1 ? (s.flagsOne || '%d copper warning') : (s.flagsN || '%d copper warnings'), n);
	}

	/**
	 * How long ago, in the status line's words: "just now", "2 min ago",
	 * "3 h ago".
	 *
	 * @param {number} ms      Milliseconds since.
	 * @param {Object} strings justNow, minAgo, hoursAgo.
	 * @return {string}
	 */
	function agoText(ms, strings) {
		var s = strings || {};
		var min = Math.floor(Math.max(0, Number(ms) || 0) / 60000);
		if (min < 1) {
			return s.justNow || 'just now';
		}
		if (min < 60) {
			return fmt(s.minAgo || '%d min ago', min);
		}
		return fmt(s.hoursAgo || '%d h ago', Math.floor(min / 60));
	}

	/**
	 * The tanks of a grid building a screen offers: every rack tank; of the
	 * temporary slots only the ones that are set up — a slot with nothing
	 * in it is no tank to pick.
	 *
	 * @param {Object} building A grid building (tanks[]).
	 * @return {Object[]}
	 */
	function gridTanks(building) {
		return ((building && building.tanks) || []).filter(function (tk) { return !tk.free; });
	}

	/**
	 * The small line under a fish the search suggests: the learned name
	 * that found it, else its common names, else its scientific name — and,
	 * for a fish that only a fish order line or a group in a tank names,
	 * where it comes from ("on fish order 2026-9", "in tank 512"). A fish
	 * found by a near match only (a letter off) says so, so the pick is a
	 * knowing one.
	 *
	 * @param {Object} item A suggestion (Store::fish_search()).
	 * @param {string} near The words for a near match (English fallback).
	 * @return {string}
	 */
	function suggestSub(item, near) {
		item = item || {};
		var sub = item.match === 'alias' ? ('"' + item.alias + '"') : (item.common || item.sci || '');
		if (item.where) {
			sub = sub ? sub + ' · ' + item.where : String(item.where);
		}
		if (item.match === 'near') {
			sub = (sub ? sub + ' · ' : '') + (near || 'similar spelling');
		}
		return sub;
	}

	/**
	 * What picking a fish sets on a form: its name as it is spelled, its
	 * product (0 = none: an unlisted fish, as "Use as an unlisted fish"
	 * gives one) and whether it is an unknown fish. A fish of a fish order
	 * line has no product, so it is an unlisted fish with the line's own
	 * spelling — and its fish order's ref, which an Arrival writes on the
	 * group it makes ('' for every other fish).
	 *
	 * @param {Object} item A suggestion, a recent chip or what was typed.
	 * @return {{species: string, productId: number, unknown: boolean, orderRef: string}}
	 */
	function pickedFish(item) {
		item = item || {};
		return { species: String(item.name || ''), productId: parseInt(item.product_id, 10) || 0, unknown: !!item.unknown, orderRef: item.ref ? String(item.ref) : '' };
	}

	/*
	 * An occupant row's class: every fish of it reserved (orders, by hand —
	 * the server's one rule, Reserve::state(), sent as its badge) gives it
	 * a purple bar, as the Board's washed row; anything else the plain row.
	 */
	function occupantClass(o) {
		return 'fh-fd-occ' + (o && o.badge === 'reserved' ? ' is-reserved' : '') + (o && o.badge === 'invoiced' ? ' is-invoiced' : '') +
			(o && o.pastDue && o.pastDue.length ? ' is-pastdue' : '');
	}

	/*
	 * Whether the amber "Ready to ship day passed, still in the Spa" is shown: not
	 * where the server's past-due rule (Past_Due) already says it in red
	 * ("Ready to ship was due … — still in the Spa. …").
	 */
	function lateShown(o) {
		return !!(o && o.readyInSpa) && (o.pastDueCases || []).indexOf('ready_spa') === -1;
	}

	/* ACTION NEEDED: the tag beside the badge, then one red line per day that is past due (what to do). */
	function actionNodes(o) {
		if (!o || !o.pastDue || !o.pastDue.length) {
			return [];
		}
		return [el('span', { class: 'fh-fd-action', text: o.actionLabel || 'action needed' })].concat(o.pastDue.map(function (text) {
			return el('span', { class: 'fh-fd-pastdue', text: text });
		}));
	}


	/**
	 * A day number as the Replay counts it (pure): day 1 is the start day.
	 *
	 * @param {string} from  YYYY-MM-DD.
	 * @param {string} today YYYY-MM-DD.
	 * @return {number|null}
	 */
	function dayNumber(from, today) {
		var a = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(from || ''));
		var b = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(today || ''));
		if (!a || !b) {
			return null;
		}
		return Math.round((Date.UTC(+b[1], +b[2] - 1, +b[3]) - Date.UTC(+a[1], +a[2] - 1, +a[3])) / 86400000) + 1;
	}

	/** A date plus N days (pure, UTC calendar math). */
	function plusDays(ymd, n) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
		if (!m) {
			return '';
		}
		var d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3] + (parseInt(n, 10) || 0)));
		return d.getUTCFullYear() + '-' + String(d.getUTCMonth() + 1).padStart(2, '0') + '-' + String(d.getUTCDate()).padStart(2, '0');
	}

	/** "Mon 12-14-26" (pure). */
	function weekdayDate(ymd) {
		var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || ''));
		if (!m) {
			return '';
		}
		return ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][new Date(Date.UTC(+m[1], +m[2] - 1, +m[3])).getUTCDay()] + ' ' + usDate(ymd);
	}

	/**
	 * Which groups a QT start may move (pure; 0.46.36): open groups still
	 * in QT whose Received day is unknown or within the 14 days before the
	 * day; the others are listed with why. Each moving group says what its
	 * day is now and what it becomes ("now day 2 → day 1", "now waiting →
	 * waiting"). More than 20 groups are refused by the server.
	 *
	 * @param {Object[]} occupants The groups (stayId, species, qtyLive, status, checkinDate, day, qtWaiting, tank).
	 * @param {string}   day       The QT start (YYYY-MM-DD).
	 * @param {string}   today     Site date.
	 * @param {Object}   strings   qtWaiting, day, qtNowDay, qtFinished, qtTooLong.
	 * @return {{ok: Object[], not: Object[]}} ok: {id, name, now, tick}; not: {id, name, why}. tick: ticked
	 *         at first — a group waiting, or on day 1 or 2 (the tick forgotten at check-in); a group further
	 *         into its schedule is listed unticked, so a tap is needed to move it.
	 */
	function qtCandidates(occupants, day, today, strings) {
		var s = strings || {};
		var dayWord = function (n, waiting) {
			return waiting || n === null || n < 1 ? (s.qtWaiting || 'waiting') : fmt(s.day || 'day %d', n);
		};
		var out = { ok: [], not: [] };
		(occupants || []).forEach(function (o) {
			if (!o || !(o.qtyLive > 0)) {
				return;
			}
			var name = o.qtyLive + ' × ' + o.species + (o.tank ? ', Tank ' + o.tank : '');
			if (o.status !== 'in_qt') {
				out.not.push({ id: o.stayId, name: name, why: s.qtFinished || 'finished QT' });
				return;
			}
			if (o.checkinDate && (day < o.checkinDate || dayNumber(o.checkinDate, day) > 15)) {
				out.not.push({ id: o.stayId, name: name, why: day < o.checkinDate ? fmt(s.receivedOn || 'received %s', usDate(o.checkinDate)) : fmt(s.qtTooLong || 'received %s, more than 14 days ago', usDate(o.checkinDate)) });
				return;
			}
			var next = dayNumber(day, today);
			out.ok.push({ id: o.stayId, name: name, now: fmt(s.qtNowDay || 'now %1$s → %2$s', dayWord(o.day, o.qtWaiting), dayWord(next, false)), tick: !!o.qtWaiting || o.day === null || typeof o.day === 'undefined' || o.day <= 2 });
		});
		return out;
	}

	/**
	 * The waiting line of a tank (pure): its groups waiting for their QT
	 * start, in words, or '' when there are none.
	 *
	 * @param {Object} tk      The tank (occupants).
	 * @param {Object} strings qtWaitLine, qtStarts, qtFedNothing.
	 * @return {string}
	 */
	function waitingLine(tk, strings) {
		var s = strings || {};
		var waiting = ((tk && tk.occupants) || []).filter(function (o) { return o && o.qtWaiting && o.qtyLive > 0; });
		if (!waiting.length) {
			return '';
		}
		var days = {};
		var names = waiting.map(function (o) {
			days[o.qtStart || o.qtOwn] = true;
			return o.qtyLive + ' × ' + o.species;
		});
		var keys = Object.keys(days).sort();
		return fmt(s.qtWaitLine || 'Waiting to start QT: %s.', names.join(', ') + ' — ' + fmt(s.qtStarts || 'QT starts %s', weekdayDate(keys[0]))) + ' ' + (s.qtFedNothing || 'Fed; nothing is dosed for them yet.');
	}

	var api = {
		dayNumber: dayNumber,
		plusDays: plusDays,
		weekdayDate: weekdayDate,
		qtCandidates: qtCandidates,
		waitingLine: waitingLine,
		occupantClass: occupantClass,
		lateShown: lateShown,
		suggestSub: suggestSub,
		pickedFish: pickedFish,
		normalizeNumberWords: normalizeNumberWords,
		previewSentence: previewSentence,
		tankValue: tankValue,
		englishValue: englishValue,
		fmt: fmt,
		escapeHtml: escapeHtml,
		saleSummary: saleSummary,
		saleDateWords: saleDateWords,
		datesText: datesText,
		existingFields: existingFields,
		clearedSaveFields: clearedSaveFields,
		sizeText: sizeText,
		unknownName: unknownName,
		doseStart: doseStart,
		rateChoices: rateChoices,
		pickChoice: pickChoice,
		doseFields: doseFields
	};

	// Temporary tanks and the day's list.
	api.tankHeading = tankHeading;
	api.offerTemplates = offerTemplates;
	api.previewLines = previewLines;
	api.lineDetail = lineDetail;
	api.feedText = feedText;
	api.flagText = flagText;
	api.todoHeadline = todoHeadline;
	api.missedHeadline = missedHeadline;
	api.missedPost = missedPost;
	api.latePost = latePost;
	api.entryPost = entryPost;
	api.lateSay = lateSay;
	api.stripLine = stripLine;
	api.moveClears = moveClears;
	api.gridTanks = gridTanks;
	api.tileText = tileText;
	api.flagsText = flagsText;
	api.copperWarnings = copperWarnings;
	api.agoText = agoText;

	root.fhFrontDeskHelpers = api;

	if (typeof module !== 'undefined' && module.exports) {
		module.exports = api;
	}

	if (typeof document === 'undefined' || !root.fhFrontDesk) {
		return;
	}

	/* ---------------------------------------------------------------- */
	/*  App                                                              */
	/* ---------------------------------------------------------------- */

	var cfg = root.fhFrontDesk;
	var i18n = cfg.i18n || {};
	var app = document.getElementById('fh-fd-app');

	var state = {
		screen: cfg.screen || {},
		view: cfg.view === 'calc' ? 'calc' : (cfg.view === 'voice' && root.fhVoiceCheck ? 'voicecheck' : 'tank'), // "&voice=1": the Voice check (0.46.38.1) — not the Mic screen, whose view is 'voice'.
		pending: null,
		voice: null,
		form: {},
		sending: false,
		sure: null,
		timers: {},
		undo: null, // What can be undone now: { ids, label, text, at }.
		note: null, // An error, or a "Saved" with nothing to undo, in its seconds: { text, error, at, until, tap }.
		last: null, // The last thing done on this page: { text, at }.
		msg: null,  // The whole message, while its sheet is open.
		openFeeds: {},
		missedOpen: '', // The answer to a missed line whose boxes are open: "<line id>|<verb>" (0.46.39).
		missedDraft: {}, // What was typed into those boxes, kept through a redraw.
		lateOpen: '',  // The "another day" boxes that are open (0.46.44): a line, a Copper screen, or a block's foot.
		lateDraft: {}  // What was typed into them, and into an entry's sheet: by its key; `sure` = what the server asked about.
	};

	var TODAY_KEY = 'fhFrontDeskTodayOpen';

	/*
	 * Unpack a fish order (0.46.36): js/front-desk-unpack.js, inlined before
	 * this file, draws its screens with this page's own tools — the status
	 * line, the bar, the requests.
	 */
	var unpackUi = root.fhUnpack && typeof root.fhUnpack.mount === 'function' ? root.fhUnpack.mount({
		el: function () { return el.apply(null, arguments); },
		t: function (key, fallback) { return t(key, fallback); },
		cfg: cfg,
		state: state,
		i18n: i18n,
		busy: function (on) { busy(on); },
		post: function (action, fields) { return post(action, fields); },
		go: function (view, pending) { go(view, pending); },
		render: function () { render(); },
		header: function (title, sub) { return header(title, sub); },
		bar: function (buttons) { bar(buttons); },
		button: function (label, cls, onClick, disabled) { return button(label, cls, onClick, disabled); },
		say: function (message, undoIds, isError, onTap, undoLabel) { say(message, undoIds, isError, onTap, undoLabel); },
		sayFailed: function (err) { sayFailed(err); },
		fmt: fmt,
		usDate: usDate,
		plusDays: plusDays,
		qtMaxLate: QT_START_MAX_LATE
	}) : null;

	/*
	 * Voice check (0.46.38.1): js/front-desk-voice.js is inlined only for
	 * "&voice=1"; the practice screen draws itself with this page's tools
	 * and makes no request.
	 */
	var voiceUi = root.fhVoiceCheck && typeof root.fhVoiceCheck.mount === 'function' ? root.fhVoiceCheck.mount({
		el: function () { return el.apply(null, arguments); },
		i18n: i18n,
		cfg: cfg,
		header: function (title, sub) { return header(title, sub); },
		bar: function (buttons) { bar(buttons); },
		button: function (label, cls, onClick, disabled) { return button(label, cls, onClick, disabled); }
	}) : null;

	/* The Today strip's open / closed state, kept for the session (a reload or the next tank keeps it). */
	function todayOpen() {
		try {
			return root.sessionStorage.getItem(TODAY_KEY) === '1';
		} catch (e) {
			return false;
		}
	}

	function setTodayOpen(open) {
		try {
			root.sessionStorage.setItem(TODAY_KEY, open ? '1' : '0');
		} catch (e) { /* private mode: the strip just stays as rendered */ }
	}

	function t(key, fallback) {
		return (i18n && i18n[key]) ? i18n[key] : fallback;
	}

	function tank() {
		return state.screen && state.screen.tank ? state.screen.tank : null;
	}

	function settings() {
		return (state.screen && state.screen.settings) || {};
	}

	function knownTankNumbers() {
		var out = [];
		(state.screen.grid || []).forEach(function (area) {
			(area.buildings || []).forEach(function (b) {
				(b.tanks || []).forEach(function (tk) { out.push(tk.number); });
			});
		});
		return out;
	}

	function occupantById(id) {
		var list = tank() ? (tank().occupants || []) : [];
		for (var i = 0; i < list.length; i++) {
			if (list[i].stayId === id) {
				return list[i];
			}
		}
		return null;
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
			} else if (key === 'disabled' || key === 'hidden' || key === 'checked') {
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

	function clearTimers() {
		Object.keys(state.timers).forEach(function (k) {
			if (k === 'line' || k === 'lineBar') {
				return;
			}
			root.clearInterval(state.timers[k]);
			root.clearTimeout(state.timers[k]);
			delete state.timers[k];
		});
	}

	/* ---------------------------------------------------------------- */
	/*  AJAX                                                             */
	/* ---------------------------------------------------------------- */

	/*
	 * A request can fail three ways, and each says its own thing:
	 *  - no answer at all (no signal; fetch itself rejects): the browser's
	 *    own words for it — "Failed to fetch", "Load failed" — are for a
	 *    console, not a person, so the error carries a marker of ours,
	 *    'offline' for a write and 'offlineRead' for a read, and
	 *    sayFailed() says it in plain words. It has no `data`: act() knows
	 *    by that an undo never got there. A sentence written for a person
	 *    by whatever stands in front of fetch (the Shop App's guard, after
	 *    its own sheet) is a plain Error with words: it is kept as it is;
	 *  - an answer that is not one ('expired', 'bad');
	 *  - the server's own no: its message, with `data`.
	 */
	function post(action, fields) {
		var body = new URLSearchParams();
		body.append('action', action);
		body.append('nonce', cfg.nonce);
		Object.keys(fields || {}).forEach(function (key) {
			var value = fields[key];
			if (Array.isArray(value)) {
				value.forEach(function (v) { body.append(key + '[]', v); });
			} else if (value !== null && typeof value !== 'undefined') {
				body.append(key, value);
			}
		});
		return fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).catch(function (err) {
			if (err && err.name === 'Error' && err.message) {
				throw err;
			}
			throw new Error(action === 'fishotel_cleanroom_act' ? 'offline' : 'offlineRead');
		}).then(function (res) {
			if (res.status === 403 || res.status === 401) {
				throw new Error('expired');
			}
			return res.json().catch(function () { throw new Error('bad'); });
		}).then(function (json) {
			if (json === 0) {
				throw new Error('loggedOut'); // admin-ajax's bare "0": the login ended.
			}
			if (!json || !json.success) {
				var msg = json && json.data && json.data.message ? json.data.message : t('error', 'Something went wrong.');
				var refusal = new Error(msg);
				refusal.data = json && json.data && typeof json.data === 'object' ? json.data : null;
				throw refusal;
			}
			return json.data;
		});
	}

	/*
	 * One write at a time: while a request is under way a second tap does
	 * nothing (the Save button sits in the bar outside the app, which
	 * busy() does not cover — and a dose has no Undo button).
	 *
	 * A refusal may carry more than its message: the screen as it is now
	 * (a dose sheet or preview that was behind the room — it is redrawn
	 * with what went in, and saving again goes through), or a level to
	 * confirm ("Bring it to" far above the copper target — saving the same
	 * level again says it was meant).
	 *
	 * A write made on the tank screen itself ("−1 lost" on a row, a to-do
	 * chip, the Undo) leaves the page where it was scrolled to: counting
	 * bodies, the second tap must land on the row the first one did.
	 */
	function act(fields) {
		if (state.sending) {
			return Promise.resolve(null);
		}
		state.sending = true;
		busy(true);
		var before = tank() ? tank().number : 0;
		var stayAt = state.view === 'tank' && !state.msg ? (root.pageYOffset || 0) : 0;
		var unpacking = !!(unpackUi && unpackUi.isView(state.view));
		return post('fishotel_cleanroom_act', fields).then(function (data) {
			state.sure = null;
			if (unpacking && fields.act === 'undo') {
				unpackUi.afterUndo(data.message); // The Unpack list again, and what the line has now.
				return data;
			}
			if (data.screen) {
				state.screen = data.screen;
			}
			if (data.screen && data.screen.tank && before && data.screen.tank.number !== before) {
				// The fish went to another tank (an arrival into a Spa tank, an
				// undone move): follow them so the URL matches the screen.
				root.location.href = data.screen.tank.url;
				return data;
			}
			state.view = 'tank';
			state.pending = null;
			state.voice = null;
			state.form = {};
			render();
			if (stayAt) {
				root.scrollTo(0, stayAt);
			}
			if (fields.act === 'undo') {
				say(data.message || t('undone', 'Undone'), null);
			} else {
				say(data.message || t('saved', 'Saved'), data.undo && data.undo.eventIds && data.undo.eventIds.length ? data.undo.eventIds : null, false, null, data.undo && data.undo.label);
			}
			return data;
		}).catch(function (err) {
			var more = err && err.data ? err.data : null;
			if (fields.act === 'undo' && err && typeof err.data !== 'undefined' && !(more && more.keepUndo)) {
				state.undo = null; // The server's own no: that Undo is over. A request that never got there leaves it for another try.
			} // keepUndo: refused for what stands since ("Undo that first, then …"): kept, inside its time, for after.
			if (more && typeof more.confirm === 'number') {
				state.sure = more.confirm;
			}
			if (more && more.screen) {
				state.screen = more.screen;
				if (state.voice && state.voice.preview && state.voice.preview.dose) {
					state.voice.preview.dose.dosed = more.dosed || null;
				}
				render();
			}
			sayFailed(err);
		}).then(function () {
			state.sending = false;
			busy(false);
		});
	}

	/* Whether this "Bring it to" is the one the server asked about and Save was tapped again for. */
	function sureOf(target) {
		return typeof state.sure === 'number' && present(target) && Math.abs(Number(target) - state.sure) < 1e-9;
	}

	/*
	 * 'expired', 'bad', 'offline' and 'offlineRead' are post()'s own
	 * markers, on an error without `data`. A refusal — the server's words,
	 * with `data` — is said as it came, whatever it says (whole: as say()).
	 */
	function sayFailed(err, whole) {
		var msg = err && err.message ? err.message : t('error', 'Something went wrong.');
		var mark = err && typeof err.data === 'undefined' ? msg : '';
		if (mark === 'expired') {
			say(t('expired', 'Session expired — tap to reload.'), null, true, function () { root.location.reload(); });
			return;
		}
		if (mark === 'loggedOut') {
			say(t('loggedOut', 'You are logged out — tap to log in again, then try again. Nothing was saved.'), null, true, function () { root.location.reload(); });
			return;
		}
		if (mark === 'bad') {
			msg = t('error', 'Something went wrong.');
		}
		if (mark === 'offline') {
			msg = t('offline', 'No connection — not saved. Try again.');
		}
		if (mark === 'offlineRead') {
			msg = t('offlineRead', 'No connection. Try again.');
		}
		say(msg, null, true, null, null, whole && !!err && typeof err.data !== 'undefined');
	}

	function busy(on) {
		app.style.opacity = on ? '0.6' : '';
		app.style.pointerEvents = on ? 'none' : '';
	}

	/* ---------------------------------------------------------------- */
	/*  The status line                                                  */
	/* ---------------------------------------------------------------- */

	/*
	 * What the page has to say it says in one place that is always there:
	 * the status line, the first row of the button bar (bar()) — on a
	 * screen with no buttons of its own the bar is that line alone. Its
	 * height never changes with what it says, so a message covers
	 * nothing, moves nothing, and a second tap lands where the first did.
	 *
	 * In it, from the left: the Undo — only while there is something to
	 * undo —, then the words on one line, cut with "…" (a tap on them
	 * opens the whole message: openMessage(); the long answers of 0.46.44
	 * on up to three smaller lines), and along its lower edge a
	 * thin bar that runs out with a message's seconds.
	 *
	 *   - A write that can be undone: its words and a filled "↶ Undo" for
	 *     settings.undoSeconds. Then nothing moves: the Undo turns quiet
	 *     and the words read "Last: … · 2 min ago". The Undo stays, on
	 *     every screen, until the next write, and goes by itself
	 *     undoSeconds before the server's window (settings.undoWindow)
	 *     ends; with no window told it lasts its undoSeconds only.
	 *   - A "Saved" with nothing to undo: its words for undoSeconds, then
	 *     "Last: …". It is the next write: the Undo before it has gone.
	 *   - An error: its words in the error colour for ERROR_SECONDS (the
	 *     expired session until it is tapped). It never throws away an
	 *     Undo that is still good: the Undo is back when the error has
	 *     gone — after its seconds, or when another screen is opened.
	 *     Meanwhile its place is kept, empty: the error's words do not
	 *     start where a thumb was on its way to the Undo.
	 *
	 * UNDO_GUARD: an Undo that has only just come up takes no tap, so the
	 * second of two quick taps cannot undo the first. The Undo is always
	 * at the left end, and a tap anywhere else on the line never undoes.
	 *
	 * On a sheet the Undo sits a finger's width above Cancel / Save, and
	 * an undo goes back to the tank screen — what was typed would be
	 * gone. So there a tap on it opens the whole message first, with its
	 * Undo; Back shows the sheet as it was.
	 *
	 * For a screen reader the words of each message are put, alone, into
	 * one span that is always in the line (role="status", tell()). The
	 * line itself is no live region: "Undo: …" beside the words would be
	 * read as well, and "… 3 min ago" every minute.
	 */
	/* Decision 2: QT may start at most this many days after Received (Replay::QT_START_MAX_LATE; qt-start-limits-test.php compares them). */
	var QT_START_MAX_LATE = 14;
	var UNDO_GUARD = 700;
	var ERROR_SECONDS = 4;
	var LONG_SECONDS = 12; // A long refusal or question of 0.46.44, up to three lines.

	// The line itself comes with the page (views/front-desk.php), so it is there from the first paint.
	var statusEl = document.getElementById('fh-fd-status') || el('div', { id: 'fh-fd-status', class: 'fh-fd-status' });
	var undoEl = el('button', { type: 'button', class: 'fh-fd-status__undo', text: '↶ ' + t('undo', 'Undo'), hidden: true, on: { click: tapUndo } });
	var wordsEl = el('span', { class: 'fh-fd-status__words' });
	var agoEl = el('span', { class: 'fh-fd-status__ago', hidden: true });
	var textEl = el('button', { type: 'button', class: 'fh-fd-status__text', hidden: true, on: { click: tapWords } }, [wordsEl, agoEl]);
	var runEl = el('span', { class: 'fh-fd-status__bar' });
	// What a screen reader is told. It comes with the page too, and is never taken out of the line.
	var saidEl = document.getElementById('fh-fd-said') || el('span', { id: 'fh-fd-said', class: 'fh-fd-status__said', role: 'status' });
	if (saidEl.parentNode !== statusEl) {
		statusEl.appendChild(saidEl);
	}
	[undoEl, textEl, runEl].forEach(function (node) { statusEl.insertBefore(node, saidEl); });

	var shownUndo = null; // The Undo the button stands for now …
	var undoBorn = 0;     // … and when it came up.
	var barNode = null;   // The button bar on the page now …
	var barInner = null;  // … and its buttons, where the screen has any.

	function undoSeconds() {
		return Math.max(10, parseInt(settings().undoSeconds, 10) || 10);
	}

	/* The server's window for an undo (ms); 0 when the page was told none. */
	function undoWindow() {
		return (parseInt(settings().undoWindow, 10) || 0) * 1000;
	}

	/*
	 * When an Undo stops being offered: undoSeconds before the window's
	 * end — the round trip of the undo —, so it is not there to offer an
	 * undo the server would refuse; and never before its own seconds.
	 */
	function undoEnds(undo) {
		var shown = undoSeconds() * 1000;
		return undo.at + Math.max(shown, undoWindow() - shown);
	}

	/* When "… 2 min ago" next reads differently. */
	function agoTurns(at, now) {
		var min = Math.floor((now - at) / 60000);
		return min < 60 ? at + (min + 1) * 60000 : at + (Math.floor(min / 60) + 1) * 3600000;
	}

	/*
	 * What the line holds now, by the clock: an error or a "Saved" past
	 * its seconds and an Undo past its time are dropped here, so nothing
	 * depends on a timer having run (a phone that slept held them).
	 */
	function lineNow(now) {
		if (state.note && state.note.until && now >= state.note.until) {
			state.note = null;
		}
		if (state.undo && now >= undoEnds(state.undo)) {
			state.undo = null;
		}
		var note = state.note;
		var undo = state.undo;
		if (note) {
			// held: an Undo that is still good waits behind these words; its place is kept for it.
			return { kind: note.error ? 'error' : 'ok', text: note.text, ago: '', undo: null, held: !!undo, fresh: false, from: note.at, to: note.until, whole: !!note.whole };
		}
		var fresh = undo ? undo.at + undoSeconds() * 1000 : 0;
		if (undo && now < fresh) {
			return { kind: 'ok', text: undo.text, ago: '', undo: undo, held: false, fresh: true, from: undo.at, to: fresh };
		}
		if (state.last) {
			return { kind: 'last', text: fmt(t('lastDone', 'Last: %s'), state.last.text), ago: agoText(now - state.last.at, i18n), undo: undo, held: false, fresh: false, from: 0, to: 0 };
		}
		return { kind: '', text: '', ago: '', undo: null, held: false, fresh: false, from: 0, to: 0 };
	}

	/* The line as it is now, and a timer for the next thing the clock changes. Nothing here changes its size. */
	function paintLine() {
		var now = Date.now();
		var m = lineNow(now);
		root.clearTimeout(state.timers.line);
		root.clearInterval(state.timers.lineBar);

		statusEl.className = 'fh-fd-status' + (m.kind ? ' is-' + m.kind : '') + (m.whole ? ' is-long' : '');
		if (wordsEl.textContent !== m.text) {
			wordsEl.textContent = m.text;
		}
		agoEl.textContent = m.ago ? ' · ' + m.ago : '';
		agoEl.hidden = !m.ago;
		textEl.hidden = !m.text;

		if (m.undo !== shownUndo) {
			shownUndo = m.undo;
			undoBorn = now; // Just come up (or back, after an error): no tap yet.
		}
		undoEl.hidden = !m.undo && !m.held;
		undoEl.disabled = m.held; // Held behind an error: in its place, not seen, and it takes no tap.
		undoEl.className = 'fh-fd-status__undo' + (m.held ? ' is-held' : (m.fresh ? '' : ' is-quiet'));
		if (m.undo) {
			undoEl.setAttribute('aria-label', fmt(t('undoWhat', 'Undo: %s'), m.undo.label));
		}

		if (m.to) {
			var step = function () {
				runEl.style.width = (Math.max(0, (m.to - Date.now()) / (m.to - m.from)) * 100) + '%';
			};
			step();
			state.timers.lineBar = root.setInterval(step, 200);
		} else {
			runEl.style.width = '0%';
		}

		var next = [
			m.to,
			state.undo ? state.undo.at + undoSeconds() * 1000 : 0,
			state.undo ? undoEnds(state.undo) : 0,
			m.kind === 'last' ? agoTurns(state.last.at, now) : 0
		].filter(function (at) { return at > now; });
		if (next.length) {
			state.timers.line = root.setTimeout(paintLine, Math.min.apply(null, next) - now);
		}
		if (state.msg) {
			drawMessage();
		}
	}

	/*
	 * Say it in the status line. undoIds: the write can be undone. isError:
	 * the error colour, and whatever can still be undone is kept for
	 * after. onTap: what a tap on the words does instead of opening them
	 * (the reload of an expired session). whole (0.46.44): a long answer
	 * whose end counts — on up to three smaller lines inside the line's one
	 * height, a refusal kept LONG_SECONDS.
	 */
	function say(message, undoIds, isError, onTap, undoLabel, whole) {
		var now = Date.now();
		closeMessage();
		if (isError) {
			state.note = { text: message, error: true, at: now, until: onTap ? 0 : now + (whole ? LONG_SECONDS : ERROR_SECONDS) * 1000, tap: onTap || null, whole: !!whole };
		} else {
			var ids = undoIds && undoIds.length ? undoIds : null;
			state.undo = ids ? { ids: ids, label: undoLabel || message, text: message, at: now } : null;
			state.note = ids ? null : { text: message, error: false, at: now, until: now + undoSeconds() * 1000, tap: null, whole: !!whole };
			state.last = { text: message, at: now };
		}
		tell(message);
		paintLine();
	}

	/* For a screen reader: the words alone, once. The same words said again are a new message — the space makes them new. */
	function tell(message) {
		saidEl.textContent = saidEl.textContent === message ? message + '\u00a0' : message;
	}

	/* Another screen is opened: an error said on the one before has had its say. */
	function clearError() {
		if (state.note && state.note.error) {
			state.note = null;
			paintLine();
		}
	}

	/*
	 * A tap on the Undo, in the line or in the message's sheet. The clock
	 * is looked at here as well: past the server's window it answers
	 * plainly and asks nothing of the server. While the request is under
	 * way the Undo is kept — act() takes it away when the server has
	 * answered.
	 */
	function takeUndo() {
		var undo = state.undo;
		var now = Date.now();
		if (!undo || state.sending || now - undoBorn < UNDO_GUARD) {
			return; // Nothing to undo, a write under way, or the Undo has only just come up under the thumb.
		}
		if (undoWindow() && now - undo.at >= undoWindow()) {
			state.undo = null;
			say(t('undoLate', 'That can no longer be undone.'), null, true);
			return;
		}
		act({ act: 'undo', event_ids: undo.ids, tank: tank() ? tank().number : 0 });
	}

	/*
	 * A tap on the line's own Undo. On the tank screen it undoes. On a
	 * sheet it opens the whole message, whose Undo then does: one stray
	 * tap beside Save cannot take back a write and drop what was typed.
	 */
	function tapUndo() {
		if (undoEl.disabled) {
			return;
		}
		if (state.undo && state.view !== 'tank' && state.view !== 'unpack' && !state.msg) { // The Unpack list (0.46.36) is a list, not a sheet: its Undo undoes.
			openMessage();
			return;
		}
		takeUndo();
	}

	/* A tap on the words: what the message asked for (the reload), else the whole message. */
	function tapWords() {
		var note = state.note;
		if (note && note.tap) {
			var tap = note.tap;
			note.tap = null;
			tap();
			return;
		}
		openMessage();
	}

	/*
	 * The whole message. The line cuts long words, so a tap on them opens
	 * them as a sheet of their own — with the Undo, while it is good. The
	 * screen under it is only put aside, not drawn again: its fields keep
	 * what was typed, and Back shows it as it was.
	 */
	function openMessage() {
		var now = Date.now();
		var m = lineNow(now);
		if (state.msg || !m.text || !barNode) {
			return;
		}
		state.msg = {
			text: m.kind === 'last' ? state.last.text : m.text,
			error: m.kind === 'error',
			at: m.kind === 'error' ? 0 : state.last.at,
			y: root.pageYOffset || 0,
			node: el('div', { class: 'fh-fd-app fh-fd-msg' }),
			back: el('div', { class: 'fh-fd-bar__inner' }, [button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { closeMessage(); })]),
			inner: barInner
		};
		undoBorn = now; // The sheet's Undo has only just come up, too.
		if (barInner) {
			barInner.hidden = true;
		}
		barNode.appendChild(state.msg.back);
		app.hidden = true;
		app.parentNode.insertBefore(state.msg.node, app.nextSibling);
		drawMessage();
		root.scrollTo(0, 0);
		place();
	}

	function drawMessage() {
		var msg = state.msg;
		var now = Date.now();
		var undo = state.undo;
		while (msg.node.firstChild) {
			msg.node.removeChild(msg.node.firstChild);
		}
		msg.node.appendChild(header(t('message', 'Message'), msg.error ? null : [agoText(now - msg.at, i18n)]));
		var screen = el('div', { class: 'fh-fd-screen' }, [
			el('p', { class: 'fh-fd-msg__text' + (msg.error ? ' is-error' : ''), text: msg.text })
		]);
		if (undo) {
			if (undo.text !== msg.text) {
				screen.appendChild(el('p', { class: 'fh-fd-muted', text: fmt(t('lastDone', 'Last: %s'), undo.text) + ' · ' + agoText(now - undo.at, i18n) }));
			}
			var big = button('↶ ' + t('undo', 'Undo'), 'fh-fd-btn--big', takeUndo);
			big.setAttribute('aria-label', fmt(t('undoWhat', 'Undo: %s'), undo.label));
			screen.appendChild(big);
		}
		msg.node.appendChild(screen);
	}

	/* Back from the whole message (stay: another screen is about to be drawn — it places itself). */
	function closeMessage(stay) {
		var msg = state.msg;
		if (!msg) {
			return;
		}
		state.msg = null;
		if (msg.node.parentNode) {
			msg.node.parentNode.removeChild(msg.node);
		}
		if (msg.back.parentNode) {
			msg.back.parentNode.removeChild(msg.back);
		}
		if (msg.inner) {
			msg.inner.hidden = false;
		}
		app.hidden = false;
		if (!stay) {
			place(); // First the room at the page's foot for the screen's own bar: a page that was at its foot can only then be put back there.
			root.scrollTo(0, msg.y);
		}
	}

	/*
	 * A phone that slept held its timers while the clock went on. When the
	 * page is looked at again the line is painted by the clock: a message
	 * past its seconds has gone, an Undo past its time is not left there
	 * offering what the server would refuse.
	 */
	if (typeof document.addEventListener === 'function') {
		document.addEventListener('visibilitychange', function () { paintLine(); });
	}
	if (typeof root.addEventListener === 'function') {
		root.addEventListener('pageshow', function () { paintLine(); });
	}

	/* The height a thing takes on the screen now; nothing for one that is not there. */
	function tall(node) {
		return node && !node.hidden ? Math.ceil(node.getBoundingClientRect().height) || 0 : 0;
	}

	/*
	 * The bar is measured as it stands — the status line and however many
	 * rows of buttons the screen has — and its height handed to the
	 * stylesheet (--fd-bar-h), which keeps that much room at the foot of
	 * the page: the last row scrolls clear of it.
	 */
	function place() {
		document.body.style.setProperty('--fd-bar-h', tall(barNode) + 'px');
	}

	/*
	 * Measured again whenever the bar changes its size by itself: larger
	 * text, a turned phone, a label that wraps. An old browser without
	 * ResizeObserver measures at every render and when the window changes.
	 */
	var sizes = typeof root.ResizeObserver === 'function' ? new root.ResizeObserver(place) : null;
	if (!sizes && typeof root.addEventListener === 'function') {
		root.addEventListener('resize', place);
	}

	/* ---------------------------------------------------------------- */
	/*  Render                                                           */
	/* ---------------------------------------------------------------- */

	function render() {
		draw();
		if (!barNode) {
			bar([]); // A screen with no buttons of its own (the picker, the day's list): the status line alone, at the foot.
		}
		// Each render makes its bar anew: watch that one, and measure now.
		if (sizes) {
			sizes.disconnect();
			sizes.observe(barNode);
		}
		place();
	}

	function draw() {
		closeMessage(true);
		clearTimers();
		while (app.firstChild) {
			app.removeChild(app.firstChild);
		}
		// The bar of the screen before (at the first render, the one the page came with): the status line moves on to the new one.
		var old = document.querySelector('.fh-fd-bar');
		if (old) {
			old.parentNode.removeChild(old);
		}
		barNode = null;
		barInner = null;

		if (voiceUi && voiceUi.isView(state.view)) {
			voiceUi.render(app); // Voice check (0.46.38.1): practice, needs no table.
			root.scrollTo(0, 0);
			return;
		}
		if (!state.screen.tablesOk) {
			app.appendChild(el('div', { class: 'fh-fd-empty', text: t('noTables', 'The Systems tables are missing.') }));
			return;
		}
		if (unpackUi && unpackUi.isView(state.view)) {
			unpackUi.render(app); // Unpack a fish order (0.46.36).
			root.scrollTo(0, 0);
			return;
		}
		if (!tank()) {
			// No tank on the page: the picker, the Calculator (it needs none), the day's list,
			// or a setup started from the picker.
			if (state.view === 'calc') {
				renderCalc();
			} else if (state.view === 'today') {
				renderTodayList();
			} else if (state.view === 'setup') {
				renderSetup();
			} else if (state.view === 'qtstart') {
				renderQtStart();
			} else if (state.view === 'entry') {
				renderEntry();
			} else {
				renderPicker();
			}
			return;
		}
		if (tank().temp && tank().temp.free && state.view !== 'setup' && state.view !== 'calc') {
			renderFreeSlot(); // A slot's label was scanned and nothing is set up in it.
			return;
		}
		switch (state.view) {
			case 'arrival': renderArrival(); break;
			case 'existing': renderExisting(); break;
			case 'pick': renderPick(); break;
			case 'occupant': renderOccupant(); break;
			case 'hold': renderHold(); break;
			case 'identify': renderIdentify(); break;
			case 'qty': renderQty(); break;
			case 'move': renderMove(); break;
			case 'dates': renderDates(); break;
			case 'note': renderNote(); break;
			case 'copper': renderCopper(); break;
			case 'dose': renderDose(); ownWaterDose(); break;
			case 'calc': renderCalc(); break;
			case 'today': renderTodayList(); break;
			case 'setup': renderSetup(); break;
			case 'schedule': renderSchedule(); break;
			case 'confirm': renderConfirm(); break;
			case 'qtstart': renderQtStart(); break;
			case 'entry': renderEntry(); break;
			case 'voice': renderVoice(); break;
			case 'species': renderSpecies(); break;
			default: renderTank();
		}
		root.scrollTo(0, 0);
	}

	function header(title, sub) {
		return el('div', { class: 'fh-fd-head' }, [
			el('h1', { text: title }),
			sub ? el('p', { class: 'fh-fd-sub' }, sub) : null
		]);
	}

	function tankSub() {
		var tk = tank();
		if (tk.temp && tk.temp.setup) {
			return tempSub(tk);
		}
		var bits = [el('strong', { text: tk.areaLabel + ' · ' + tk.building })];
		if (tk.sizeLabel) {
			bits.push(' · ' + tk.sizeLabel);
		}
		bits.push(' · ' + (tk.sharesWith && tk.sharesWith.length ? t('sharesWater', 'shares water with') + ' ' + tk.sharesWith.join(', ') : t('ownWater', 'its own water')));
		if (tk.system && tk.system.label) {
			bits.push(' · ' + tk.system.label);
		}
		if (tk.system && tk.system.schedule) {
			bits.push(' · ' + t('schedule', 'schedule') + ' ' + tk.system.schedule);
		}
		return bits;
	}

	/* An occupant row; onClick opens it, quick adds a "−1 lost" button. */
	function occupantNode(o, onClick, quick) {
		var tag = onClick ? 'button' : 'div';
		var attrs = { class: occupantClass(o) };
		if (onClick) {
			attrs.type = 'button';
			attrs.on = { click: onClick };
		}
		var sale = saleSummary(o, i18n);
		var dates = datesText(o, i18n);
		var meta = [
			el('span', { class: 'fh-fd-badge fh-fd-badge--' + (o.badge || (o.saleReady ? 'ready' : o.status)), text: o.stateLabel })
		].concat(actionNodes(o), [
			sale.warning && lateShown(o) ? el('span', { class: 'fh-fd-warn', text: sale.warning }) : null,
			o.needsId ? el('span', { class: 'fh-fd-warn', text: t('needsId', 'needs identifying') }) : null,
			dates.treatment ? el('span', { class: 'fh-fd-warn', text: dates.treatment }) : null,
			dates.day ? el('span', { text: dates.day }) : null,
			dates.qt ? el('span', { text: dates.qt }) : null,
			(o.status === 'in_qt' || o.checkinUnknown) && dates.arrived ? el('span', { text: dates.arrived }) : null,
			o.status === 'cleared' && o.clearedUnknown ? el('span', { text: dates.cleared }) : null,
			// In a Clean Room tank with no finished-QT day on record: FINISHED QT, "day not recorded" (never IN QT there).
			o.unrecorded && !(o.status === 'cleared' && o.clearedUnknown) ? el('span', { text: o.unrecorded }) : null,
			!o.saleReady ? el('span', { text: sale.short }) : null,
			o.qtyArrived !== o.qtyLive ? el('span', { text: o.qtyLive + '/' + o.qtyArrived }) : null,
			// Ready → Reserved → Shipped: "5 ready · 2 reserved (#1234)" — reserved fish stay in the tank until they ship.
			// "1 ready" beside an unpaid invoice (nothing reserved): plain words, not the purple tag.
			o.reservedText ? el('span', { class: o.reserved > 0 ? 'fh-fd-reserved' : 'fh-fd-plain', text: o.reservedText }) : null
			// Held for an invoice not paid yet: "1 held for Maria Testwell's invoice (12/1/26), not paid yet" — one tag per invoice.
		]).concat((o.invoiceTexts || []).map(function (text) { return el('span', { class: 'fh-fd-oninvoice', text: text }); }), [
			// More fish on invoices than are here: what is wrong and what to do.
			o.overText ? el('span', { class: 'fh-fd-warn', text: o.overText }) : null
		]);
		var node = el(tag, attrs, [
			el('span', { class: 'fh-fd-occ__qty' }, [String(o.qtyLive), el('small', { text: t('live', 'live') })]),
			el('span', { class: 'fh-fd-occ__body' }, [
				el('span', { class: 'fh-fd-occ__name' }, [o.species, sizeText(o, i18n) ? el('small', { class: 'fh-fd-occ__size' + (o.sizeStandard === false ? ' is-stale' : ''), text: sizeText(o, i18n) }) : null]),
				el('span', { class: 'fh-fd-occ__meta' }, meta)
			])
		]);
		if (!quick) {
			return node;
		}
		var row = el('div', { class: 'fh-fd-occ-row' }, [node]);
		row.appendChild(el('button', {
			type: 'button',
			class: 'fh-fd-quick',
			text: t('lostOne', '−1 lost'),
			disabled: o.qtyLive < 1,
			on: { click: function (e) { e.stopPropagation(); act({ act: 'loss', tank: tank().number, stay_id: o.stayId, qty: 1, via: 'qr' }); } }
		}));
		return row;
	}

	/* The button bar: the status line first, then the screen's buttons — none on a screen that has none. */
	function bar(buttons) {
		barInner = buttons && buttons.length ? el('div', { class: 'fh-fd-bar__inner' }, buttons) : null;
		barNode = el('div', { class: 'fh-fd-bar' }, [statusEl, barInner]);
		document.body.appendChild(barNode);
	}

	function button(label, cls, onClick, disabled) {
		return el('button', { type: 'button', class: 'fh-fd-btn ' + (cls || ''), text: label, disabled: !!disabled, on: { click: onClick } });
	}

	function go(view, pending) {
		clearError();
		state.view = view;
		state.pending = pending || null;
		state.form = {};
		render();
	}

	/* Move: with one group in the tank there is nothing to pick — straight to "Where to?". */
	function startMove() {
		var occ = tank() ? (tank().occupants || []) : [];
		if (occ.length === 1) {
			go('move', { act: 'move', stay: occ[0], single: true });
			return;
		}
		go('pick', { act: 'move' });
	}

	/* ---------------------------------------------------------------- */
	/*  Tank screen                                                      */
	/* ---------------------------------------------------------------- */

	function renderTank() {
		var tk = tank();
		var occ = tk.occupants || [];
		app.appendChild(header(tankHeading(tk), tankSub()));
		if (tk.missed) {
			// Something missed in this tank's water (0.46.39): a red strip that opens the day's list at its red box.
			app.appendChild(el('button', { type: 'button', class: 'fh-fd-missed-strip', text: tk.missed + ' ▸', on: { click: function () { go('today'); } } }));
		}

		// The fish rows first: "−1 lost" must be the first thing under the title.
		if (!occ.length) {
			app.appendChild(el('div', { class: 'fh-fd-empty', text: t('empty', 'No fish in this tank') }));
		} else {
			app.appendChild(el('div', { class: 'fh-fd-list' }, occ.map(function (o) {
				return occupantNode(o, function () { go('occupant', { stay: o }); }, true);
			})));
		}

		// A fish order waits (0.46.38.1): from a Spa tank's QR code straight to its Unpack, this tank chosen for the bags.
		if (isSpaTank(tk.number)) {
			unpackRows(tk.number).forEach(function (node) { app.appendChild(node); });
		}

		app.appendChild(todayStrip(tk));

		if (tk.temp && tk.temp.setup) {
			app.appendChild(tempTools(tk));
		}

		app.appendChild(el('div', { class: 'fh-fd-links' }, [
			el('a', { href: cfg.baseUrl, text: t('allTanks', 'All tanks') }),
			el('button', { type: 'button', text: t('todayList', 'Today\'s list'), on: { click: function () { go('today'); } } }),
			el('a', { href: cfg.boardUrl, text: t('board', 'Systems board') }),
			el('button', { type: 'button', text: t('calculator', 'Calculator'), on: { click: function () { go('calc'); } } }),
			el('button', { type: 'button', text: t('refresh', 'Refresh'), on: { click: refresh } })
		]));

		var hasOcc = occ.length > 0;
		var voiceOn = settings().voiceEnabled !== false;
		bar([
			button(t('lost', 'Lost'), 'fh-fd-btn--danger', function () { go('pick', { act: 'loss' }); }, !hasOcc),
			button(t('shipped', 'Shipped'), 'fh-fd-btn--ok', function () { go('pick', { act: 'sold' }); }, !hasOcc),
			button(t('move', 'Move'), '', startMove, !hasOcc),
			button(t('arrival', 'Arrival'), 'fh-fd-btn--primary', function () { go('arrival'); }),
			button(t('note', 'Note'), '', function () { go('note', { tank: true }); }),
			voiceOn ? button(t('mic', 'Mic'), 'fh-fd-btn--mic', startVoice) : button(t('copper', 'Copper'), '', function () { go('copper'); }),
			// Fish that are already in this tank: any tank, no Spa step (Arrival keeps its rules for new fish).
			button('+ ' + t('existingAdd', 'Add fish already here'), 'fh-fd-btn--row', function () { go('existing'); })
		]);
	}

	/*
	 * The "Today" strip under the fish rows: one line ("Today · N to do ▸",
	 * plus "Cu low" when the last reading is under the floor) that opens
	 * on tap into the copper line and the to-do chips (tap = done). The
	 * open state is kept in sessionStorage.
	 */
	function todayStrip(tk) {
		var todo = tk.todo || [];
		var open = todo.filter(function (i) { return !i.done; }).length;
		var isOpen = todayOpen();
		var wrap = el('div', { class: 'fh-fd-today' + (isOpen ? ' is-open' : '') });
		var line = stripLine(tk, i18n);
		wrap.appendChild(el('button', {
			type: 'button',
			class: 'fh-fd-today__toggle',
			'aria-expanded': isOpen ? 'true' : 'false',
			on: { click: function () { setTodayOpen(!isOpen); render(); } }
		}, [
			el('span', { text: line }),
			el('span', { class: 'fh-fd-today__caret', text: isOpen ? '▾' : '▸' })
		]));
		if (!isOpen) {
			return wrap;
		}
		var head = el('div', { class: 'fh-fd-today__head' }, [
			el('span', { text: t('today', 'Today') }),
			el('span', { class: 'fh-fd-today__tools' }, [
				tk.isSpa || tk.copper ? copperLine(tk) : null,
				el('button', { type: 'button', class: 'fh-fd-copper fh-fd-dose', text: t('dose', 'Dose') + ' +', on: { click: function () { go('dose'); } } })
			])
		]);
		wrap.appendChild(head);
		if (tk.fast) {
			// Fish ship from this water today: no Feed, and why (a feed ticked before the order came in says when).
			wrap.appendChild(el('p', { class: 'fh-fd-fast', text: [tk.fast.strip, tk.fast.fed].filter(Boolean).join(' ') }));
		}
		var waitText = waitingLine(tk, i18n);
		if (waitText) {
			// Fish waiting for their QT start (0.46.36): fed, nothing dosed — never a thing to tick. Start QT today reads back first.
			wrap.appendChild(el('p', { class: 'fh-fd-fast fh-fd-qt-wait' }, [
				el('span', { text: waitText + ' ' }),
				el('button', { type: 'button', class: 'fh-fd-chip', text: t('qtStartToday', 'Start QT today'), on: { click: function () {
					go('qtstart', { groups: (tk.occupants || []).filter(function (o) { return o.qtWaiting; }).map(function (o) { return Object.assign({ tank: tk.number }, o); }), day: state.screen.today, back: 'tank' });
				} } })
			]));
		}
		if (!todo.length) {
			if (tk.occupants && tk.occupants.length && !tk.fast) {
				wrap.appendChild(el('p', { class: 'fh-fd-muted', text: t('todayDone', 'Nothing due today') }));
			}
			return wrap;
		}
		var chips = el('div', { class: 'fh-fd-chips' }, todo.map(function (item) {
			var label = item.label + (item.species ? ' · ' + item.species : '') + (item.day ? ' · ' + fmt(t('day', 'day %d'), item.day) : '');
			return el('button', {
				type: 'button',
				class: 'fh-fd-chip fh-fd-chip--todo' + (item.done ? ' is-done' : ''),
				title: item.note || '',
				disabled: !!item.done,
				text: (item.done ? '✓ ' : '') + label,
				on: { click: function () { act({ act: 'tick', tank: tk.number, key: item.key, kind: item.kind, label: item.label, via: 'qr' }); } }
			});
		}));
		wrap.appendChild(chips);
		if (!open) {
			wrap.appendChild(el('p', { class: 'fh-fd-muted', text: t('todayDone', 'All done for today') }));
		}
		return wrap;
	}

	function copperLine(tk) {
		var c = tk.copper;
		var text = c ? fmt(t('copperLast', 'Cu %s'), String(parseFloat(Number(c.value).toFixed(2)))) + ' · ' + fmt(t('ago', '%s ago'), c.ago) : t('copperNone', 'no copper reading yet');
		if (c && c.state === 'low') {
			text += ' · ' + t('copperLow', 'too low');
		} else if (c && c.state === 'dosed') {
			text += ' · ' + t('copperDosed', 'dosed since — test again tomorrow');
		}
		return el('button', {
			type: 'button',
			class: 'fh-fd-copper' + (c ? ' is-' + c.state : ''),
			text: text + ' +',
			on: { click: function () { go('copper'); } }
		});
	}

	function refresh() {
		busy(true);
		post('fishotel_cleanroom_screen', { tank: tank() ? tank().number : 0 }).then(function (data) {
			if (data.screen) {
				state.screen = data.screen;
			}
			render();
		}).catch(sayFailed).then(function () { busy(false); });
	}

	/* Tank picker (no tank in the URL) */
	function renderPicker() {
		app.appendChild(header(t('pickTank', 'Pick a tank'), null));
		app.appendChild(todayEntry());
		unpackRows().forEach(function (node) { app.appendChild(node); });
		renderGrid(app, function (tk) { root.location.href = tk.url; }, 0, { setUp: function () { go('setup', {}); } });
		app.appendChild(el('div', { class: 'fh-fd-links' }, [
			el('a', { href: cfg.boardUrl, text: t('board', 'Systems board') }),
			el('button', { type: 'button', text: t('calculator', 'Calculator'), on: { click: function () { go('calc'); } } }),
			el('a', { href: cfg.baseUrl + '&voice=1', text: t('voiceCheckLink', 'Voice check (practice)') }) // Voice check (0.46.38.1): its own address, a page of its own.
		]));
	}

	/*
	 * Unpack a fish order (0.46.36): one big row per order waiting to be
	 * unpacked (at most three, then "Unpack another order…").
	 */
	function unpackRows(tankNumber) {
		var list = cfg.waiting || [];
		if (!unpackUi || !list.length) {
			return [];
		}
		// The scanned tank's building first; another building's order is marked and opens without the tank (0.46.38.1 review).
		var rows = root.fhUnpack.unpackChoices(list, tankNumber && tank() ? tank().buildingId : 0, !!(tankNumber && tank())).slice(0, 3).map(function (row) {
			var o = row.order;
			return el('a', { class: 'fh-fd-unpack-entry' + (row.note || o.desk ? ' is-other' : ''), href: unpackHref(o.id, row.withTank ? tankNumber : 0) }, [o.desk ? fmt(t('unpackDesk', 'Fish order %s: check it in at the desk'), o.ref) : fmt(1 === o.lines ? t('unpackRowOne', 'Unpack %1$s · %2$d line, %3$d to go') : t('unpackRow', 'Unpack %1$s · %2$d lines, %3$d to go'), o.ref, o.lines, o.waiting) + (row.note ? ' · ' + row.note : '')]);
		});
		if (list.length > 3) {
			rows.push(el('a', { class: 'fh-fd-unpack-entry is-more', href: unpackHref('waiting', tankNumber), text: t('unpackAnother', 'Unpack another order…') }));
		}
		return rows;
	}

	/*
	 * The Unpack screen's address (0.46.38.1): opened from a Spa tank, the
	 * tank goes with it, so a bag said without a tank goes into that tank.
	 */
	function unpackHref(order, tankNumber) {
		return cfg.baseUrl + (tankNumber ? '&tank=' + parseInt(tankNumber, 10) : '') + '&unpack=' + order;
	}

	/*
	 * The tank to open an order's Unpack with (0.46.38.1 review): this
	 * screen's Spa tank when the order is of its building (or either has
	 * none), else none — so a bag is never put in another building's tank
	 * by itself.
	 */
	function tankFor(order) {
		var tk = tank();
		if (!tk || !isSpaTank(tk.number) || !order) {
			return 0;
		}
		var a = parseInt(tk.buildingId, 10) || 0;
		var b = parseInt(order.buildingId, 10) || 0;
		return !a || !b || a === b ? tk.number : 0;
	}

	/* Whether a tank number is a Spa tank that takes bags (the bag sheet's tank list). */
	function isSpaTank(number) {
		return ((state.screen && state.screen.spaTanks) || []).some(function (x) { return parseInt(x.number, 10) === parseInt(number, 10); });
	}

	/*
	 * The tank grid. A temporary slot shows what it is called ("TEMP 1")
	 * and what is set up in it; one with nothing set up is no tank to pick
	 * — the picker (opts.setUp) offers "Set up" in their place.
	 */
	function renderGrid(host, onPick, currentNumber, opts) {
		(state.screen.grid || []).forEach(function (area) {
			var areaNode = el('div', { class: 'fh-fd-area' }, [el('h3', { text: area.label })]);
			var shown = 0;
			(area.buildings || []).forEach(function (b) {
				var coming = b.status === 'coming_soon';
				var list = b.temp ? gridTanks(b) : (b.tanks || []);
				var canSetUp = !!(b.temp && opts && opts.setUp && b.status === 'active' && state.screen.temp && state.screen.temp.free && state.screen.temp.free.length);
				if (b.temp && !list.length && !canSetUp) {
					return;
				}
				shown++;
				var cls = 'fh-fd-building' + (b.inQt > 0 ? ' is-qt' : '') + (coming ? ' is-coming' : '') + (b.temp ? ' is-temp' : '');
				// The temporary slots' building is named like its area: one "Temporary" heading, not two.
				var sameName = String(b.label) === String(area.label);
				var head = el('div', { class: 'fh-fd-building__head' }, [
					el('span', {}, [sameName ? '' : b.label, coming ? el('small', { text: ' · ' + t('comingSoon', 'coming soon') }) : null]),
					b.inQt > 0 ? el('span', { class: 'fh-fd-badge fh-fd-badge--qt', text: t('qtHere', 'in QT') + ' ' + b.inQt }) : null
				]);
				var tanks = el('div', { class: 'fh-fd-tanks' }, list.map(function (tk) {
					var isCurrent = tk.number === currentNumber;
					var small = tileText(tk, isCurrent, i18n);
					return el('button', {
						type: 'button',
						class: 'fh-fd-tank' + (tk.empty ? ' is-empty' : '') + (isCurrent ? ' is-current' : '') + (tk.temp ? ' is-temp' + (tk.clean ? ' is-clean' : ' is-quarantine') : ''),
						disabled: isCurrent || coming,
						on: { click: function () { onPick(tk); } }
					}, [
						tk.title || String(tk.number),
						el('small', { text: small })
					]);
				}));
				if (canSetUp) {
					tanks.appendChild(el('button', { type: 'button', class: 'fh-fd-tank is-empty is-setup', on: { click: opts.setUp } }, [
						'+',
						el('small', { text: t('setUp', 'Set up') })
					]));
				}
				areaNode.appendChild(el('div', { class: cls }, [sameName && !(b.inQt > 0) && !coming ? null : head, tanks]));
			});
			if (shown) {
				host.appendChild(areaNode);
			}
		});
	}

	/* The Spa tanks for a check-in, as big chips. */
	function spaChooser(f, onChange) {
		var list = state.screen.spaTanks || [];
		var wrap = el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', text: t('spaTank', 'Check in to which Spa tank?') })]);
		var chips = el('div', { class: 'fh-fd-chips' }, list.map(function (tk) {
			return el('button', {
				type: 'button',
				class: 'fh-fd-chip fh-fd-chip--tank' + (f.toTank === tk.number ? ' is-on' : ''),
				text: (tk.title ? tk.title + ' · ' : '') + tk.number + (tk.empty ? ' · ' + t('emptyTank', 'empty') : ' · ' + tk.count),
				on: { click: function () { f.toTank = tk.number; onChange(); } }
			});
		}));
		wrap.appendChild(chips);
		if (!list.length) {
			wrap.appendChild(el('p', { class: 'fh-fd-muted', text: t('notSpa', 'Arrivals go into a Spa tank') }));
		}
		return wrap;
	}

	function defaultSpaTank() {
		var tk = tank();
		if (tk && tk.isSpa) {
			return tk.number;
		}
		var list = state.screen.spaTanks || [];
		return list.length ? list[0].number : 0;
	}

	/* ---------------------------------------------------------------- */
	/*  Arrival                                                          */
	/* ---------------------------------------------------------------- */

	function renderArrival() {
		var tk = tank();
		var f = state.form;
		if (typeof f.qty === 'undefined') {
			f.qty = 1;
		}
		if (!f.date) {
			f.date = state.screen.today;
		}
		if (typeof f.toTank === 'undefined') {
			f.toTank = defaultSpaTank();
		}
		app.appendChild(header(t('arrival', 'Arrival'), [t('notSpa', 'Arrivals go into a Spa tank')]));
		if (unpackUi && (cfg.waiting || []).length) {
			// A fish order waits (0.46.36): its fish are checked in with Unpack, so they count with the order.
			var waitingOrder = cfg.waiting[0];
			app.appendChild(el('a', { class: 'fh-fd-unpack-band', href: unpackHref(cfg.waiting.length === 1 ? waitingOrder.id : 'waiting', cfg.waiting.length === 1 ? tankFor(waitingOrder) : tankFor({ buildingId: 0 })) }, [waitingOrder.desk ? fmt(t('unpackDesk', 'Fish order %s: check it in at the desk'), cfg.waiting.map(function (o) { return o.ref; }).join(' / ')) : fmt(t('unpackBand', 'Fish from fish order %s? Unpack it — so they count with the order.'), cfg.waiting.length === 1 ? waitingOrder.ref : cfg.waiting.map(function (o) { return o.ref; }).join(' / '))]));
		}

		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(speciesField(f, function () { render(); }, { unknown: true }));
		screen.appendChild(stepperField(t('howMany', 'How many?'), f, 'qty', 1, 999));
		var sizes = sizeChooser(f);
		if (sizes) {
			screen.appendChild(sizes);
		}
		screen.appendChild(spaChooser(f, render));
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-date', text: t('date', 'Date') }),
			el('input', { id: 'fh-fd-date', class: 'fh-fd-input', type: 'date', value: f.date, max: state.screen.today, on: { change: function (e) { f.date = e.target.value; } } })
		]));
		// Start QT late (0.46.36): the day treatment begins, when later than the arrival.
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-check' }, [
				el('input', { type: 'checkbox', checked: !!f.qtLate, on: { change: function (e) {
					f.qtLate = e.target.checked;
					if (f.qtLate && !f.qtStart) {
						f.qtStart = f.date < state.screen.today ? state.screen.today : plusDays(f.date, 1);
					}
					render();
				} } }),
				' ' + t('qtStartLate', 'Start QT late')
			]),
			f.qtLate ? el('label', { class: 'fh-fd-label', for: 'fh-fd-qtstart', text: t('qtStartsOn', 'QT starts on') }) : null,
			f.qtLate ? el('input', { id: 'fh-fd-qtstart', class: 'fh-fd-input', type: 'date', value: f.qtStart || '', min: f.date, max: plusDays(f.date, QT_START_MAX_LATE), on: { change: function (e) { f.qtStart = e.target.value; } } }) : null
		]));
		app.appendChild(screen);

		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('tank'); }),
			button(t('save', 'Save'), 'fh-fd-btn--primary', function () {
				if (!f.species) {
					say(t('whichFish', 'Which fish?'), null, true);
					return;
				}
				if (!f.toTank) {
					say(t('notSpa', 'Arrivals go into a Spa tank'), null, true);
					return;
				}
				act({ act: 'arrival', tank: tk.number, to_tank: f.toTank, species: f.species, product_id: f.productId || 0, unknown: f.unknown ? 1 : 0, qty: f.qty, size: f.size || '', date: f.date, order_ref: f.orderRef || '', qt_start: f.qtLate ? (f.qtStart || '') : '', via: 'qr' });
			})
		]);
	}

	/* ---------------------------------------------------------------- */
	/*  Add fish already here                                            */
	/* ---------------------------------------------------------------- */

	/*
	 * Two or more big chips, one of them on: the answer to one question.
	 * choices: [{ value, label }]; the chip whose value is current is on.
	 */
	function choiceChips(choices, current, onPick) {
		return el('div', { class: 'fh-fd-chips' }, choices.map(function (choice) {
			return el('button', {
				type: 'button',
				class: 'fh-fd-chip' + (choice.value === current ? ' is-on' : ''),
				text: choice.label,
				on: { click: function () { onPick(choice.value); } }
			});
		}));
	}

	/*
	 * One question with a date: [Unknown or Not cleared yet] [A date]; a
	 * date picker under it once "A date" is picked. f[key] holds the date,
	 * f[key + 'Mode'] the chip.
	 */
	function dateQuestion(f, key, label, firstChoice, hint) {
		var mode = f[key + 'Mode'] || 'first';
		var wrap = el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', text: label })]);
		wrap.appendChild(choiceChips([firstChoice, { value: 'date', label: t('aDate', 'A date') }], mode, function (value) {
			f[key + 'Mode'] = value;
			if (value !== 'date') {
				f[key] = '';
			}
			render();
		}));
		if (mode === 'date') {
			wrap.appendChild(el('input', { class: 'fh-fd-input', type: 'date', value: f[key] || '', min: state.screen.saleDateMin || null, max: state.screen.today, on: { change: function (e) { f[key] = e.target.value; } } }));
		}
		if (hint) {
			wrap.appendChild(el('p', { class: 'fh-fd-muted', text: hint }));
		}
		return wrap;
	}

	/* Supplier or origin: the names the fish orders already use as chips, or typed; Unknown when empty. */
	function pickQuestion(f, key, label, list) {
		var wrap = el('div', { class: 'fh-fd-sub-field' }, [el('span', { class: 'fh-fd-label', text: label })]);
		var input = el('input', { class: 'fh-fd-input', type: 'text', value: f[key] || '', placeholder: t('unknownChoice', 'Unknown'), autocomplete: 'off', autocapitalize: 'words', on: { input: function (e) { f[key] = e.target.value; } } });
		if (list && list.length) {
			wrap.appendChild(choiceChips(list.map(function (name) { return { value: name, label: name }; }), f[key] || '', function (value) {
				f[key] = f[key] === value ? '' : value;
				render();
			}));
		}
		wrap.appendChild(input);
		return wrap;
	}

	function renderExisting() {
		var tk = tank();
		var f = state.form;
		var clean = !tk.isSpa;
		if (typeof f.qty === 'undefined') {
			f.qty = 1;
		}
		app.appendChild(header(t('existingAdd', 'Add fish already here'), [fmt(t('existingSub', 'Fish that are already in Tank %d — straight in, without the quarantine step in the Spa. Anything not known stays Unknown.'), tk.number)]));

		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(speciesField(f, function () { render(); }, { unknown: true }));
		screen.appendChild(stepperField(t('howMany', 'How many?'), f, 'qty', 1, 999));
		var sizes = sizeChooser(f);
		if (sizes) {
			screen.appendChild(sizes);
		}
		screen.appendChild(dateQuestion(f, 'arrived', t('arrivedOn', 'Received on'), { value: 'first', label: t('unknownChoice', 'Unknown') }, ''));
		screen.appendChild(dateQuestion(
			f,
			'cleared',
			t('clearedOnQ', 'Finished QT on'),
			clean ? { value: 'first', label: t('unknownChoice', 'Unknown') } : { value: 'first', label: t('notClearedYet', 'Still in QT') },
			clean ? t('cleanCounts', 'A fish in a Clean Room tank counts as finished QT.') : ''
		));
		var picks = state.screen.picks || {};
		var from = el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', text: t('cameFrom', 'Where it came from') })]);
		from.appendChild(choiceChips([{ value: 'unknown', label: t('unknownChoice', 'Unknown') }], (f.supplier || f.origin) ? '' : 'unknown', function () {
			f.supplier = '';
			f.origin = '';
			render();
		}));
		from.appendChild(pickQuestion(f, 'supplier', t('supplier', 'Supplier'), picks.suppliers || []));
		from.appendChild(pickQuestion(f, 'origin', t('origin', 'Origin'), picks.origins || []));
		screen.appendChild(from);
		app.appendChild(screen);

		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('tank'); }),
			button(t('save', 'Save'), 'fh-fd-btn--primary', function () {
				if (!f.species) {
					say(t('whichFish', 'Which fish?'), null, true);
					return;
				}
				if ((f.arrivedMode === 'date' && !f.arrived) || (f.clearedMode === 'date' && !f.cleared)) {
					say(t('date', 'Date') + '?', null, true);
					return;
				}
				act(existingFields(f, tk.number, clean));
			})
		]);
	}

	/*
	 * The Size dropdown: the standard sizes, optional ("—" = none). Nothing
	 * when the list is empty. `own` is the size a group already has ({slug,
	 * label}): when it is no longer in the list it is one more option, so
	 * correcting the fish does not drop it.
	 */
	function sizeChooser(f, own) {
		var list = (state.screen.sizes || []).slice();
		var stale = own && own.slug && !list.some(function (size) { return size.slug === own.slug; });
		if (stale) {
			list.push({ slug: own.slug, label: (own.label || own.slug) + ' (' + t('notStandard', 'not a standard size') + ')' });
		}
		if (!list.length) {
			return null;
		}
		var options = [el('option', { value: '', text: '—' })].concat(list.map(function (size) {
			var option = el('option', { value: size.slug, text: size.label });
			option.selected = f.size === size.slug;
			return option;
		}));
		return el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-size', text: t('size', 'Size') + ' · ' + t('sizeHint', 'optional') }),
			el('select', { id: 'fh-fd-size', class: 'fh-fd-input', on: { change: function (e) { f.size = e.target.value; } } }, options)
		]);
	}

	/*
	 * The species search field (chosen chip, search box, suggestions, recent
	 * chips). With opts.unknown it also offers "Unknown fish (??)" beside
	 * "use as an unlisted fish": the group is "??" and what was typed.
	 */
	function speciesField(f, onChange, opts) {
		var wrap = el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', text: t('species', 'Species') })]);
		if (f.species) {
			wrap.appendChild(el('div', { class: 'fh-fd-chosen' }, [
				el('span', { text: f.species }),
				el('button', { type: 'button', text: t('cancel', 'Cancel'), on: { click: function () { f.species = ''; f.productId = 0; f.unknown = false; f.orderRef = ''; onChange(); } } })
			]));
			return wrap;
		}
		var list = el('ul', { class: 'fh-fd-suggest' });
		var input = el('input', { class: 'fh-fd-input', type: 'search', placeholder: t('searchHint', 'Type a fish name…'), autocomplete: 'off', autocapitalize: 'words', value: f.typed || '' });
		var timer = null;
		input.addEventListener('input', function () {
			f.typed = input.value;
			root.clearTimeout(timer);
			timer = root.setTimeout(function () { suggest(f.typed, list, choose); }, 250);
		});
		input.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && input.value.trim()) {
				e.preventDefault();
				choose({ name: input.value.trim(), product_id: 0 });
			}
		});
		function choose(item) {
			var picked = pickedFish(item);
			f.species = picked.species;
			f.productId = picked.productId;
			f.unknown = picked.unknown;
			f.orderRef = picked.orderRef;
			onChange();
		}
		wrap.appendChild(input);
		wrap.appendChild(list);
		if (f.typed && f.typed.trim()) {
			wrap.appendChild(el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('unlisted', 'Use as an unlisted fish') + ': ' + f.typed.trim(), on: { click: function () { choose({ name: f.typed.trim(), product_id: 0 }); } } }));
		}
		if (opts && opts.unknown) {
			// What is typed is what the fish looks like: the chip follows the box.
			var unknownLabel = function () {
				return t('unknownFish', 'Unknown fish (??)') + (input.value.trim() ? ': ' + input.value.trim() : '');
			};
			var unknownChip = el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost fh-fd-chip--unknown', text: unknownLabel(), on: { click: function () { choose({ name: unknownName(input.value), product_id: 0, unknown: true }); } } });
			input.addEventListener('input', function () { unknownChip.textContent = unknownLabel(); });
			wrap.appendChild(unknownChip);
		}
		var recent = state.screen.recent || [];
		if (recent.length) {
			wrap.appendChild(el('h3', { text: t('recent', 'Recent') }));
			wrap.appendChild(el('div', { class: 'fh-fd-chips' }, recent.map(function (r) {
				return el('button', { type: 'button', class: 'fh-fd-chip', text: r.species, on: { click: function () { choose({ name: r.species, product_id: r.product_id || 0 }); } } });
			})));
		}
		root.setTimeout(function () { input.focus(); }, 50);
		if (f.typed) {
			suggest(f.typed, list, choose);
		}
		return wrap;
	}

	function suggest(term, list, choose) {
		while (list.firstChild) {
			list.removeChild(list.firstChild);
		}
		if (!term || !term.trim()) {
			return;
		}
		post('fishotel_cleanroom_suggest', { term: term.trim() }).then(function (data) {
			while (list.firstChild) {
				list.removeChild(list.firstChild);
			}
			(data.items || []).forEach(function (item) {
				var sub = suggestSub(item, t('near', 'similar spelling'));
				list.appendChild(el('li', {}, [
					el('button', { type: 'button', on: { click: function () { choose(item); } } }, [item.name, sub ? el('small', { text: sub }) : null])
				]));
			});
			if (data.hint) {
				// A product of that name the shop has outside the fish categories: said, not offered.
				list.appendChild(el('li', { class: 'fh-fd-suggest__hint', text: data.hint }));
			}
		}).catch(function () { /* suggestions are optional */ });
	}

	function stepperField(label, f, key, min, max) {
		var input = el('input', { class: 'fh-fd-input', type: 'number', inputmode: 'numeric', min: min, max: max, value: f[key] });
		input.addEventListener('change', function () { f[key] = clamp(parseInt(input.value, 10) || min, min, max); input.value = f[key]; });
		function step(d) {
			f[key] = clamp((parseInt(f[key], 10) || 0) + d, min, max);
			input.value = f[key];
		}
		return el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', text: label }),
			el('div', { class: 'fh-fd-stepper' }, [
				button('−', '', function () { step(-1); }),
				input,
				button('+', '', function () { step(1); })
			])
		]);
	}

	function clamp(n, min, max) {
		return Math.max(min, Math.min(max, n));
	}

	/* ---------------------------------------------------------------- */
	/*  Pick an occupant (loss / sold / move)                            */
	/* ---------------------------------------------------------------- */

	function renderPick() {
		var tk = tank();
		var p = state.pending || {};
		var titles = { loss: t('lost', 'Lost'), sold: t('shipped', 'Shipped'), move: t('move', 'Move') };
		app.appendChild(header(titles[p.act] || '', [t('whichFish', 'Which fish?')]));
		var list = el('div', { class: 'fh-fd-list' });
		if (p.act === 'move' && (tk.occupants || []).length > 1) {
			list.appendChild(button(t('allFish', 'All fish in this tank'), 'fh-fd-btn--big', function () { go('move', { act: 'move', all: true }); }));
		}
		(tk.occupants || []).forEach(function (o) {
			if (p.act === 'move') {
				list.appendChild(occupantNode(o, function () { go('move', { act: 'move', stay: o }); }, false));
			} else {
				list.appendChild(occupantNode(o, function () { go('qty', { act: p.act, stay: o }); }, p.act === 'loss'));
			}
		});
		app.appendChild(list);
		bar([button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { go('tank'); })]);
	}

	/* ---------------------------------------------------------------- */
	/*  One occupant: everything about one group                         */
	/* ---------------------------------------------------------------- */

	function renderOccupant() {
		var tk = tank();
		var o = occupantById((state.pending || {}).stay ? state.pending.stay.stayId : 0) || (state.pending || {}).stay;
		if (!o) {
			go('tank');
			return;
		}
		app.appendChild(header(o.species, [(sizeText(o, i18n) ? sizeText(o, i18n) + ' · ' : '') + 'Tank ' + tk.number + ' · ' + o.qtyLive + ' ' + t('live', 'live') + ' / ' + o.qtyArrived]));
		var screen = el('div', { class: 'fh-fd-screen' });
		var sale = saleSummary(o, i18n);
		var dates = datesText(o, i18n);
		screen.appendChild(el('div', { class: 'fh-fd-facts' + (o.pastDue && o.pastDue.length ? ' is-pastdue' : '') }, [
			el('span', { class: 'fh-fd-badge fh-fd-badge--' + (o.badge || (o.saleReady ? 'ready' : o.status)), text: o.stateLabel })
		].concat(actionNodes(o), [
			sale.warning && lateShown(o) ? el('span', { class: 'fh-fd-warn', text: sale.warning }) : null,
			dates.treatment ? el('span', { class: 'fh-fd-warn', text: dates.treatment }) : null,
			dates.day ? el('span', { text: dates.day }) : null,
			dates.qt ? el('span', { text: dates.qt }) : null,
			dates.arrived ? el('span', { text: dates.arrived }) : null,
			dates.cleared ? el('span', { text: dates.cleared }) : null,
			o.unrecorded && !o.clearedUnknown ? el('span', { text: o.unrecorded }) : null,
			o.existing ? el('span', { text: t('alreadyHere', 'added as already here') }) : null,
			el('span', { text: sale.text }),
			o.reservedText ? el('span', { class: o.reserved > 0 ? 'fh-fd-reserved' : 'fh-fd-plain', text: o.reservedText }) : null
		]).concat((o.invoiceTexts || []).map(function (text) { return el('span', { class: 'fh-fd-oninvoice', text: text }); }), [
			o.overText ? el('span', { class: 'fh-fd-warn', text: o.overText }) : null
		])));
		if (settings().reserveOn && (o.holds || []).length) {
			// Held by hand: who for, how long (an old one stands out), the note — each with Release.
			screen.appendChild(el('h3', { text: t('heldByHand', 'Held by hand') }));
			o.holds.forEach(function (h) {
				screen.appendChild(el('div', { class: 'fh-fd-hold' + (h.old ? ' is-old' : '') }, [
					el('span', { text: h.text + (h.note ? ' · ' + h.note : '') }),
					button(t('release', 'End hold'), 'fh-fd-btn--quiet', function () { act({ act: 'release', tank: tk.number, hold_id: h.id, via: 'qr' }); })
				]));
			});
		}
		screen.appendChild(el('div', { class: 'fh-fd-grid2' }, [
			button(t('lostOne', '−1 lost'), 'fh-fd-btn--danger fh-fd-btn--big', function () { act({ act: 'loss', tank: tk.number, stay_id: o.stayId, qty: 1, via: 'qr' }); }, o.qtyLive < 1),
			button(t('lost', 'Lost') + ' …', 'fh-fd-btn--danger', function () { go('qty', { act: 'loss', stay: o }); }, o.qtyLive < 1),
			button(t('shipped', 'Shipped'), 'fh-fd-btn--ok', function () { go('qty', { act: 'sold', stay: o }); }, o.qtyLive < 1),
			button(t('move', 'Move'), '', function () { go('move', { act: 'move', stay: o, single: true }); }),
			button(t('headCount', 'Full recount'), '', function () { go('qty', { act: 'count', stay: o }); }),
			button(t('note', 'Note'), '', function () { go('note', { stay: o }); }),
			button(t('dates', 'Dates'), '', function () { go('dates', { stay: o }); }),
			button(o.needsId ? t('identify', 'Identify') : t('correctFish', 'Correct the fish'), o.needsId ? 'fh-fd-btn--primary' : '', function () { go('identify', { stay: o }); }),
			settings().reserveOn ? button(t('reserveDots', 'Reserve…'), '', function () { go('hold', { stay: o }); }, !(o.ready > 0)) : null
		]));
		app.appendChild(screen);
		bar([button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { go('tank'); })]);
	}

	/*
	 * Reserve by hand: how many (never more than are ready), for whom — a
	 * customer of the shop found by name or e-mail, or any name typed (a
	 * forum member, a phone call) — and a short note. The fish stay in the
	 * tank; they are not ready for anybody else until released, and the
	 * customer's own order takes them by itself.
	 */
	var holdTimer = null;
	function renderHold() {
		var tk = tank();
		var o = occupantById((state.pending || {}).stay ? state.pending.stay.stayId : 0) || (state.pending || {}).stay;
		var f = state.form;
		if (!o) {
			go('tank');
			return;
		}
		if (typeof f.qty === 'undefined') {
			f.qty = 1;
			f.who = '';
			f.userId = 0;
			f.note = '';
		}
		app.appendChild(header(t('reserveTitle', 'Reserve by hand'), [o.species + (sizeText(o, i18n) ? ' · ' + sizeText(o, i18n) : '') + ' · Tank ' + tk.number]));
		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(stepperField(fmt(t('holdHowMany', 'How many (%d ready)'), o.ready), f, 'qty', 1, Math.max(1, o.ready)));
		var found = el('div', { class: 'fh-fd-chips' });
		var who = el('input', { id: 'fh-fd-hold-who', class: 'fh-fd-input', type: 'text', autocomplete: 'off', maxlength: '60', value: f.who || '' });
		// Said under the name, always: tied to a customer's account (their order takes the fish) or a name only.
		var tie = el('p', { class: 'fh-fd-muted fh-fd-hold-tie' });
		function showTie() {
			tie.textContent = f.userId ? fmt(t('holdAccount', 'Tied to the customer account of %s — their own paid order takes these fish.'), f.who) : (String(f.who || '').trim() ? t('holdTyped', 'A name typed, no account: no order takes these by itself — you will be asked when one comes in.') : '');
		}
		showTie();
		who.addEventListener('input', function () {
			f.who = who.value;
			f.userId = 0; // Typed: a name only, until a customer is picked (said under the field).
			showTie();
			root.clearTimeout(holdTimer);
			var term = String(who.value || '').trim();
			if (term.length < 2) {
				while (found.firstChild) { found.removeChild(found.firstChild); }
				return;
			}
			holdTimer = root.setTimeout(function () {
				post('fishotel_cleanroom_suggest', { term: term, kind: 'customers' }).then(function (data) {
					while (found.firstChild) { found.removeChild(found.firstChild); }
					(data && data.items ? data.items : []).forEach(function (item) {
						found.appendChild(el('button', { type: 'button', class: 'fh-fd-chip', text: item.label || item.who, on: { click: function () {
							f.who = item.who;
							f.userId = item.user_id || 0;
							who.value = item.who;
							showTie();
							while (found.firstChild) { found.removeChild(found.firstChild); }
						} } }));
					});
				}).catch(function () { /* No search: a name typed still works. */ });
			}, 250);
		});
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', for: 'fh-fd-hold-who', text: t('reserveWho', 'For whom? A customer of the shop (name or e-mail) — or type any name') }), who, found, tie]));
		var note = el('input', { id: 'fh-fd-hold-note', class: 'fh-fd-input', type: 'text', maxlength: '120', value: f.note || '' });
		note.addEventListener('input', function () { f.note = note.value; });
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', for: 'fh-fd-hold-note', text: t('reserveNote', 'Note (optional), e.g. paying Friday') }), note]));
		screen.appendChild(el('p', { class: 'fh-fd-muted', text: t('reserveHint', 'Held fish stay in the tank and are not for sale to anybody else until you press End hold. The customer\'s own paid order takes them by itself.') }));
		app.appendChild(screen);
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('occupant', { stay: o }); }),
			button(t('reserveDots', 'Reserve…').replace('…', ''), 'fh-fd-btn--primary', function () {
				if (!String(f.who || '').trim()) {
					say(t('reserveWho', 'For whom?'), null, true);
					return;
				}
				act({ act: 'hold', tank: tk.number, stay_id: o.stayId, qty: f.qty, who: f.who, user_id: f.userId || 0, note: f.note || '', via: 'qr' });
			})
		]);
	}

	/*
	 * Identify / Correct the fish: the real fish from the same search the
	 * Arrival sheet uses (or still unknown, with what it looks like) and
	 * its size. The server corrects the stay and its fish order line
	 * together and words the message; there is no Undo — correct it again.
	 */
	function renderIdentify() {
		var tk = tank();
		var o = (state.pending || {}).stay;
		var f = state.form;
		if (!o) {
			go('tank');
			return;
		}
		if (typeof f.size === 'undefined') {
			f.size = o.sizeSlug || '';
		}
		app.appendChild(header(o.needsId ? t('identify', 'Identify') : t('correctFish', 'Correct the fish'), [o.species + (sizeText(o, i18n) ? ' · ' + sizeText(o, i18n) : '') + ' · Tank ' + tk.number]));
		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(speciesField(f, function () { render(); }, { unknown: true }));
		var sizes = sizeChooser(f, { slug: o.sizeSlug, label: o.size });
		if (sizes) {
			screen.appendChild(sizes);
		}
		screen.appendChild(el('p', { class: 'fh-fd-muted', text: t('identifyHint', 'Pick the real fish and its size: the tank row, its fish order line and the remembered box share follow.') }));
		app.appendChild(screen);
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('occupant', { stay: o }); }),
			button(t('save', 'Save'), 'fh-fd-btn--primary', function () {
				if (!f.species) {
					say(t('whichFish', 'Which fish?'), null, true);
					return;
				}
				act({ act: 'identify', tank: tk.number, stay_id: o.stayId, species: f.species, product_id: f.productId || 0, unknown: f.unknown ? 1 : 0, size: f.size || '', via: 'qr' });
			})
		]);
	}

	/* Quantity (+ reason) for loss / sold / count */
	function renderQty() {
		var tk = tank();
		var p = state.pending || {};
		var o = p.stay;
		var f = state.form;
		var isCount = p.act === 'count';
		if (typeof f.qty === 'undefined') {
			f.qty = isCount ? o.qtyLive : 1;
		}
		var titles = { loss: t('lost', 'Lost'), sold: t('shipped', 'Shipped'), count: t('headCount', 'Full recount') };
		app.appendChild(header(titles[p.act] || '', [o ? o.species + ' · ' + o.qtyLive + ' ' + t('live', 'live') : '']));
		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(stepperField(isCount ? t('count', 'Count') : t('howMany', 'How many?') + ' ' + fmt(t('ofThem', 'of %d'), o.qtyLive), f, 'qty', isCount ? 0 : 1, isCount ? 999 : Math.max(1, o.qtyLive)));
		if (p.act === 'loss') {
			var reasons = ['doa', 'disease', 'jumped', 'unknown'];
			var chips = el('div', { class: 'fh-fd-chips' });
			reasons.forEach(function (r) {
				var chip = el('button', { type: 'button', class: 'fh-fd-chip' + (f.reason === r ? ' is-on' : ''), text: t(r, r) });
				chip.addEventListener('click', function () {
					f.reason = f.reason === r ? '' : r;
					Array.prototype.forEach.call(chips.children, function (c, idx) { c.className = 'fh-fd-chip' + (f.reason === reasons[idx] ? ' is-on' : ''); });
				});
				chips.appendChild(chip);
			});
			screen.appendChild(el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', text: t('reason', 'Reason (optional)') }), chips]));
		}
		if (p.act === 'sold' && o && o.soldNote) {
			// Some of these are reserved for an order: they come off by themselves when it ships (no double count).
			screen.appendChild(el('p', { class: 'fh-fd-note fh-fd-reserved', text: o.soldNote }));
		}
		if (p.act === 'sold' && o && settings().reserveOn && (o.holds || []).length) {
			// Held by hand: tick the hold these fish were for, and it goes down by them in the same step.
			f.holdIds = f.holdIds || [];
			o.holds.forEach(function (h) {
				var box = el('input', { type: 'checkbox', id: 'fh-fd-sold-hold-' + h.id });
				box.checked = f.holdIds.indexOf(h.id) !== -1;
				box.addEventListener('change', function () {
					f.holdIds = f.holdIds.filter(function (x) { return x !== h.id; });
					if (box.checked) { f.holdIds.push(h.id); }
				});
				screen.appendChild(el('label', { class: 'fh-fd-check fh-fd-sold-hold', for: 'fh-fd-sold-hold-' + h.id }, [box, ' ' + fmt(t('holdShipped', 'These were held for %s (the hold goes down by them)'), h.who) + ' · ' + h.text]));
			});
		}
		app.appendChild(screen);
		var cls = p.act === 'loss' ? 'fh-fd-btn--danger' : (p.act === 'sold' ? 'fh-fd-btn--ok' : 'fh-fd-btn--primary');
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('tank'); }),
			button(t('save', 'Save'), cls, function () {
				if (isCount) {
					act({ act: 'count', tank: tk.number, stay_id: o.stayId, count: f.qty, via: 'qr' });
				} else {
					act({ act: p.act, tank: tk.number, stay_id: o.stayId, qty: f.qty, reason: f.reason || '', hold_ids: p.act === 'sold' ? (f.holdIds || []) : [], via: 'qr' });
				}
			})
		]);
	}

	/* Move: how many (a smaller number splits), why (optional chips), then the destination grid */
	var MOVE_REASONS = ['clear_building', 'bullying', 'pairing', 'hospital', 'other'];
	var MOVE_REASON_KEYS = { clear_building: 'clearBuilding', bullying: 'bullying', pairing: 'pairing', hospital: 'hospital', other: 'other' };

	function renderMove() {
		var tk = tank();
		var p = state.pending || {};
		var f = state.form;
		var o = p.stay;
		if (o && typeof f.qty === 'undefined') {
			f.qty = o.qtyLive;
		}
		app.appendChild(header(t('move', 'Move'), [p.all ? t('allFish', 'All fish in this tank') : (o ? o.species : ''), ' · ', t('whereTo', 'Where to?')]));
		var screen = el('div', { class: 'fh-fd-screen' });
		if (o && o.qtyLive > 1) {
			screen.appendChild(stepperField(t('howMany', 'How many?') + ' ' + fmt(t('ofThem', 'of %d'), o.qtyLive), f, 'qty', 1, o.qtyLive));
		}
		var chips = el('div', { class: 'fh-fd-chips' });
		MOVE_REASONS.forEach(function (r) {
			var chip = el('button', { type: 'button', class: 'fh-fd-chip' + (f.reason === r ? ' is-on' : ''), text: t(MOVE_REASON_KEYS[r], r.replace('_', ' ')) });
			chip.addEventListener('click', function () {
				f.reason = f.reason === r ? '' : r;
				Array.prototype.forEach.call(chips.children, function (c, idx) { c.className = 'fh-fd-chip' + (f.reason === MOVE_REASONS[idx] ? ' is-on' : ''); });
			});
			chips.appendChild(chip);
		});
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', text: t('whyMove', 'Why? (optional)') }), chips]));
		// Said before the tap: what a move into a clean tank does to a group still in quarantine.
		var moving = p.all ? (tk.occupants || []) : (o ? [o] : []);
		if (moveClears({ clean: true }, moving)) {
			screen.appendChild(el('p', { class: 'fh-fd-muted fh-fd-move-hint', text: t('moveClearsHint', 'Still in QT: a move into the Clean Room — or into a clean temporary tank — marks the group Finished QT today.') }));
		}
		// Fish reserved for an order: the whole group takes them along; a part moved off leaves them here.
		moving.forEach(function (m) {
			if (m && m.reserved > 0) {
				screen.appendChild(el('p', { class: 'fh-fd-muted fh-fd-reserved', text: m.species + ': ' + m.reservedText + ' — ' + fmt(t('moveReserved', '%d not reserved: they move without touching an order or a hold; the reserved fish stay with this group if only part of it moves.'), Math.max(0, m.qtyLive - m.reserved)) }));
			}
		});
		app.appendChild(screen);
		renderGrid(app, function (dest) {
			var fields = { act: 'move', tank: tk.number, to_tank: dest.number, reason: f.reason || '', via: 'qr' };
			if (p.all) {
				fields.all = 1;
			} else if (o) {
				fields.stay_id = o.stayId;
				if (o.qtyLive > 1 && f.qty < o.qtyLive) {
					fields.qty = f.qty;
				}
			}
			if (dest.temp && moveClears(dest, moving)) {
				// A clean temporary tank looks like any other slot: ask before clearing.
				go('confirm', { kind: 'moveClear', fields: fields, dest: dest, moving: moving, back: p });
				return;
			}
			act(fields);
		}, tk.number);
		bar([button(t('back', 'Back'), 'fh-fd-btn--quiet', function () {
			if (p.single) {
				go('tank');
			} else {
				go('pick', { act: 'move' });
			}
		})]);
	}

	/* Dates: the check-in date, the cleared date (both by hand) and the group's own sale date */
	function renderDates() {
		var tk = tank();
		var o = (state.pending || {}).stay;
		var f = state.form;
		if (typeof f.checkin === 'undefined') {
			f.checkin = o.checkinDate || '';
		}
		if (typeof f.cleared === 'undefined') {
			f.cleared = o.clearedDate || '';
		}
		if (typeof f.ready === 'undefined') {
			f.ready = o.saleReadyManual || '';
		}
		app.appendChild(header(t('dates', 'Dates'), [o.species]));
		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-idate', text: t('checkinDate', 'Received on') + (o.checkinUnknown ? ' · ' + t('arrivedUnknown', 'Received: unknown') : '') }),
			el('div', { class: 'fh-fd-row' }, [
				el('input', { id: 'fh-fd-idate', class: 'fh-fd-input', type: 'date', value: f.checkin, max: state.screen.today, on: { change: function (e) { f.checkin = e.target.value; } } }),
				button(t('save', 'Save'), 'fh-fd-btn--ok', function () {
					if (!f.checkin) {
						say(t('date', 'Date') + '?', null, true);
						return;
					}
					act({ act: 'checkin', tank: tk.number, stay_id: o.stayId, date: f.checkin, via: 'qr' });
				})
			])
		]));
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-cdate', text: t('clearedDate', 'Finished QT on') }),
			el('div', { class: 'fh-fd-row' }, [
				el('input', { id: 'fh-fd-cdate', class: 'fh-fd-input', type: 'date', value: f.cleared, max: state.screen.today, on: { change: function (e) { f.cleared = e.target.value; } } }),
				button(t('save', 'Save'), 'fh-fd-btn--ok', function () {
					var fields = clearedSaveFields(o, f.cleared, tk.number);
					if (!fields) {
						say(t('date', 'Date') + '?', null, true);
						return;
					}
					act(fields);
				})
			]),
			o.clearedUnknown ? el('p', { class: 'fh-fd-muted', text: t('clearedUnknown', 'Finished QT: day not recorded') }) : null,
			o.clearedDate || o.clearedUnknown ? el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('unsetDate', 'Still in QT'), on: { click: function () { act({ act: 'clear', tank: tk.number, stay_id: o.stayId, unset: 1, via: 'qr' }); } } }) : null
		]));
		// QT start (0.46.36): the day treatment began, when later than Received. Empty = the Received day.
		if (o.status === 'in_qt' || o.qtOwn) {
			if (typeof f.qt === 'undefined') {
				f.qt = o.qtOwn || '';
			}
			var qtInput = el('input', { id: 'fh-fd-qdate', class: 'fh-fd-input', type: 'date', value: f.qt, min: o.checkinDate || null, max: o.checkinDate ? plusDays(o.checkinDate, QT_START_MAX_LATE) : null, on: { change: function (e) { f.qt = e.target.value; } } });
			var pickQt = function (ymd) { f.qt = ymd; qtInput.value = ymd; };
			screen.appendChild(el('div', { class: 'fh-fd-field' }, [
				el('label', { class: 'fh-fd-label', for: 'fh-fd-qdate', text: t('qtStartLabel', 'QT start') }),
				el('div', { class: 'fh-fd-row' }, [
					qtInput,
					button(t('save', 'Save'), 'fh-fd-btn--ok', function () { act({ act: 'qtstart', tank: tk.number, stay_ids: String(o.stayId), date: f.qt || '', via: 'qr' }); })
				]),
				el('div', { class: 'fh-fd-chips' }, [
					el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('qtSame', 'Same as Received'), on: { click: function () { pickQt(''); } } }),
					el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('qtToday', 'Today'), on: { click: function () { pickQt(state.screen.today); } } }),
					el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('qtTomorrow', 'Tomorrow'), on: { click: function () { pickQt(plusDays(state.screen.today, 1)); } } })
				])
			]));
		}
		// The suggestion (check-in + the setting) only fills the picker on a tap; Save writes it.
		var saleWords = saleDateWords(o, f.ready, i18n);
		var readyInput = el('input', { id: 'fh-fd-rdate', class: 'fh-fd-input', type: 'date', value: f.ready, min: state.screen.saleDateMin || null, max: state.screen.saleDateMax || null, on: { change: function (e) { f.ready = e.target.value; } } });
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-rdate', text: t('readyDate', 'Ready to ship on (this group)') }),
			el('div', { class: 'fh-fd-row' }, [
				readyInput,
				button(t('save', 'Save'), 'fh-fd-btn--primary', function () { act({ act: 'ready', tank: tk.number, stay_id: o.stayId, date: f.ready || '', via: 'qr' }); })
			]),
			saleWords.suggest ? el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: saleWords.suggest, on: { click: function () { f.ready = o.saleSuggested; readyInput.value = o.saleSuggested; } } }) : null,
			// A group with its own date: one tap takes it away again — what saving an empty date does (date '').
			saleWords.remove ? el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: saleWords.remove, on: { click: function () { act({ act: 'ready', tank: tk.number, stay_id: o.stayId, date: '', via: 'qr' }); } } }) : null,
			el('p', { class: 'fh-fd-muted', text: saleWords.hint })
		]));
		app.appendChild(screen);
		bar([button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { go('occupant', { stay: o }); })]);
	}

	/* Note: on the tank, or on one group */
	function renderNote() {
		var tk = tank();
		var p = state.pending || {};
		var o = p.stay || null;
		var f = state.form;
		app.appendChild(header(t('note', 'Note'), [o ? o.species : 'Tank ' + tk.number]));
		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-note', text: t('noteHint', 'What happened?') }),
			el('textarea', { id: 'fh-fd-note', class: 'fh-fd-textarea', on: { input: function (e) { f.note = e.target.value; } } })
		]));
		if (!o && (tk.occupants || []).length) {
			screen.appendChild(el('h3', { text: t('forFish', 'For one fish group') }));
			screen.appendChild(el('div', { class: 'fh-fd-chips' }, tk.occupants.map(function (occ) {
				return el('button', { type: 'button', class: 'fh-fd-chip', text: occ.species, on: { click: function () { var note = f.note; go('note', { stay: occ }); state.form.note = note; var ta = document.getElementById('fh-fd-note'); if (ta) { ta.value = note || ''; } } } });
			})));
		}
		app.appendChild(screen);
		root.setTimeout(function () { var ta = document.getElementById('fh-fd-note'); if (ta) { ta.focus(); } }, 50);
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('tank'); }),
			button(t('save', 'Save'), 'fh-fd-btn--primary', function () {
				var fields = { act: 'note', tank: tk.number, note: f.note || '', via: 'qr' };
				if (o) {
					fields.stay_id = o.stayId;
				}
				act(fields);
			})
		]);
	}

	/*
	 * What is on the shelf (0.46.40): the server's words, shown here and
	 * changed on the desk. Nothing at all while nothing is counted.
	 */
	function shelfOf() {
		var shelf = state.screen && state.screen.shelf;
		return shelf && typeof shelf === 'object' ? shelf : null;
	}

	/* "23 tests left", small under the reading box; red at the reminder level. */
	function testsLeft() {
		var shelf = shelfOf();
		return shelf && shelf.copper_tests ? el('p', { class: 'fh-fd-muted fh-fd-tests-left' + (shelf.copper_tests.red ? ' is-red' : ''), text: shelf.copper_tests.text }) : null;
	}

	/* The one reminder line of the day's list: what to order (red), what is ordered already (quiet). */
	function shelfLine() {
		var shelf = shelfOf();
		if (!shelf || (!shelf.red && !shelf.quiet)) {
			return null;
		}
		return el('p', { class: 'fh-fd-shelf-line' }, [
			shelf.red ? el('strong', { text: shelf.red + ' ' }) : null,
			shelf.quiet ? el('span', { text: shelf.quiet }) : null
		]);
	}

	/* The small part at the foot of the day's list: one line per counted item. */
	function shelfPart() {
		var shelf = shelfOf();
		if (!shelf || !(shelf.items || []).length) {
			return null;
		}
		return el('section', { class: 'fh-fd-shelf' }, [
			el('h2', { class: 'fh-fd-shelf__title', text: shelf.title || '' }),
			el('ul', null, shelf.items.map(function (item) {
				return el('li', { class: item.red ? 'is-red' : null, text: item.text });
			}))
		]);
	}

	/* Copper reading */
	function renderCopper() {
		var tk = tank();
		var f = state.form;
		app.appendChild(header(t('copper', 'Copper'), ['Tank ' + tk.number + (tk.copper ? ' · ' + fmt(t('copperLast', 'Cu %s'), String(tk.copper.value)) + ' · ' + fmt(t('ago', '%s ago'), tk.copper.ago) : '')]));
		var input = el('input', { class: 'fh-fd-input fh-fd-input--big', type: 'number', inputmode: 'decimal', step: '0.01', min: '0', max: '9.99', placeholder: '2.4', on: { input: function (e) { f.value = e.target.value; } } });
		app.appendChild(el('div', { class: 'fh-fd-screen' }, [
			el('div', { class: 'fh-fd-field' }, [
				el('label', { class: 'fh-fd-label', text: fmt(t('copperHint', 'Reading (target %s, hold at %s or higher)'), settings().copperTarget, settings().copperFloor) }),
				input,
				testsLeft()
			]),
			tk.late ? lateFold('copper|' + tk.late.water, t('lateTested', 'Tested on another day?'), tk.late, { what: 'reading', day: tk.late.reading_day, boxes: [{ med: '', name: t('lateReading', 'Reading'), value: '', unit: '', units: [] }], say: t('lateSayReading', 'Log reading for %s'), after: 'tank' }) : null
		]));
		root.setTimeout(function () { input.focus(); }, 50);
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('tank'); }),
			button(t('save', 'Save'), 'fh-fd-btn--primary', function () {
				if (!f.value) {
					say(t('copperHint', 'Reading?'), null, true);
					return;
				}
				act({ act: 'copper', tank: tk.number, value: f.value, via: 'qr' });
			})
		]);
	}

	/* ---------------------------------------------------------------- */
	/*  Dose and Calculator                                              */
	/* ---------------------------------------------------------------- */

	/* The medications offered (the list from Settings → Medications, the retired ones left out). */
	function meds() {
		return state.screen.medications || [];
	}

	function medByKey(key) {
		var list = meds();
		for (var i = 0; i < list.length; i++) {
			if (list[i].key === key) {
				return list[i];
			}
		}
		return null;
	}

	/* The words of the sum, translated (dose-math.js falls back to English). */
	function doseWords() {
		return i18n.doseStrings || null;
	}

	/* One water of this tank's page — the whole system or the tank alone: its gallons, today's reading, each medication's start. */
	function waterOf(whole) {
		var tk = tank();
		var water = tk && tk.dose ? tk.dose[whole ? 'system' : 'tank'] : null;
		return water || { gallons: 0, reading: null, meds: {} };
	}

	/* The unit an amount typed by hand starts in: grams for a weight (a system takes grams), else the medication's. */
	function typedUnit(med) {
		return med && med.unit === 'mg' ? 'g' : (med ? med.unit : 'g');
	}

	/* What went into this water today already — and, for copper, that the reading is older than it. */
	function dosedNote(dosed) {
		var text = fmt(t('dosedToday', 'Already logged today: %1$s, at %2$s.'), dosed.text, dosed.at);
		if (dosed.after) {
			text += ' ' + t('dosedAfter', 'That went in after the reading — read the level again before adding more.');
		}
		return el('p', { class: 'fh-fd-dosed' + (dosed.after ? ' is-after' : ''), text: text });
	}

	/* The medication chips; a tap picks one. */
	function medField(current, onPick) {
		var list = meds();
		if (!list.length) {
			return el('p', { class: 'fh-fd-muted', text: t('noMeds', 'No medication is offered — add or bring one back in Systems → Settings → Medications.') });
		}
		return el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', text: t('medication', 'Medication') }),
			el('div', { class: 'fh-fd-chips' }, list.map(function (m) {
				return el('button', {
					type: 'button',
					class: 'fh-fd-chip' + (current === m.key ? ' is-on' : ''),
					text: m.short || m.label,
					on: { click: function () { onPick(m); } }
				});
			}))
		]);
	}

	/* The sum's result: the line, its working small, the measure. set(plan) refreshes it in place, so a field keeps the keyboard. */
	function resultBox() {
		var line = el('p', { class: 'fh-fd-result__line' });
		var work = el('p', { class: 'fh-fd-result__work' });
		var measure = el('p', { class: 'fh-fd-result__work' });
		var node = el('div', { class: 'fh-fd-result', 'aria-live': 'polite' }, [line, work, measure]);
		return {
			node: node,
			set: function (plan) {
				node.className = 'fh-fd-result' + (plan ? ' is-' + plan.state : '');
				node.hidden = !plan;
				line.textContent = plan ? plan.line : '';
				work.textContent = plan ? plan.working : '';
				work.hidden = !plan || !plan.working;
				measure.textContent = plan ? plan.measure : '';
				measure.hidden = !plan || !plan.measure;
			}
		};
	}

	/* Per gallon: the medication's own rate, its named doses and the rates of the schedule steps due today, as chips. */
	function rateField(med, f, options, onChange) {
		var choices = rateChoices(med, options, doseWords());
		var chosen = pickChoice(choices, f.rate, f.rateLabel);
		if (chosen) {
			f.rate = chosen.rate;
			f.rateLabel = chosen.name;
		}
		if (choices.length < 2) {
			return el('p', { class: 'fh-fd-muted', text: choices.length ? choices[0].text : '' });
		}
		return el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', text: t('howMuch', 'How much') }),
			el('div', { class: 'fh-fd-chips' }, choices.map(function (choice, index) {
				var text = choice.text;
				if (index === 0 && !choice.due) {
					text += ' · ' + t('ownRate', 'usual');
				}
				if (choice.due) {
					text += ' · ' + t('dueToday', 'due today');
				}
				return el('button', {
					type: 'button',
					class: 'fh-fd-chip' + (choice === chosen ? ' is-on' : '') + (choice.due ? ' fh-fd-chip--due' : ''),
					title: choice.step || null,
					text: text,
					on: { click: function () { f.rate = choice.rate; f.rateLabel = choice.name; f.rateChosen = true; onChange(); } }
				});
			}))
		]);
	}

	/*
	 * To a level: "Now" and "Bring it to". Typing runs the sum again
	 * without redrawing (onInput); a chip — a due step's level, the copper
	 * target — fills "Bring it to" and redraws (onChange).
	 */
	function levelFields(med, f, opts, onInput, onChange) {
		var unit = med.levelUnit ? ' (' + med.levelUnit + ')' : '';
		var hint = el('p', { class: 'fh-fd-muted', text: opts.nowHint || '' });
		var nowInput = el('input', {
			id: 'fh-fd-now', class: 'fh-fd-input fh-fd-input--level', type: 'number', inputmode: 'decimal', step: '0.01', min: '0', max: '999', placeholder: '?', value: f.now,
			on: { input: function (e) { f.now = e.target.value; f.nowEdited = true; hint.textContent = opts.typedHint || ''; onInput(); } }
		});
		var targetInput = el('input', {
			id: 'fh-fd-target', class: 'fh-fd-input fh-fd-input--level', type: 'number', inputmode: 'decimal', step: '0.01', min: '0', max: '999', placeholder: '?', value: f.target,
			on: { input: function (e) { f.target = e.target.value; f.targetEdited = true; onInput(); } }
		});
		function fill(value) {
			return function () { f.target = String(value); f.targetEdited = true; onChange(); };
		}
		var chips = (opts.options || []).map(function (option) {
			return el('button', {
				type: 'button',
				class: 'fh-fd-chip fh-fd-chip--ghost',
				text: doseMath.levelText(Number(option.value)) + ' · ' + option.label + (option.day ? ' · ' + fmt(t('day', 'day %d'), option.day) : ''),
				on: { click: fill(option.value) }
			});
		});
		if (med.copper && present(settings().copperTarget)) {
			chips.push(el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: fmt(t('copperTargetChip', 'target %s'), settings().copperTarget), on: { click: fill(settings().copperTarget) } }));
		}
		return el('div', { class: 'fh-fd-field' }, [
			el('div', { class: 'fh-fd-row fh-fd-row--levels' }, [
				el('div', {}, [el('label', { class: 'fh-fd-label', for: 'fh-fd-now', text: t('nowLabel', 'Now') + unit }), nowInput, hint]),
				el('div', {}, [el('label', { class: 'fh-fd-label', for: 'fh-fd-target', text: t('targetLabel', 'Bring it to') + unit }), targetInput])
			]),
			chips.length ? el('div', { class: 'fh-fd-chips' }, chips) : null
		]);
	}

	/* The Top-up switch for after a water change: "I changed __ % / gal of the water". */
	function topupField(f, onInput, onChange) {
		var wrap = el('div', { class: 'fh-fd-field' }, [
			el('div', { class: 'fh-fd-chips' }, [
				el('button', {
					type: 'button',
					class: 'fh-fd-chip' + (f.topup ? ' is-on' : ''),
					'aria-pressed': f.topup ? 'true' : 'false',
					text: t('topupLabel', 'Top-up after a water change'),
					on: { click: function () { f.topup = !f.topup; onChange(); } }
				})
			])
		]);
		if (!f.topup) {
			return wrap;
		}
		function unitChip(unit, label) {
			return el('button', {
				type: 'button',
				class: 'fh-fd-chip' + ((f.changedUnit === 'gal') === (unit === 'gal') ? ' is-on' : ''),
				text: label,
				on: { click: function () { f.changedUnit = unit; onChange(); } }
			});
		}
		wrap.appendChild(el('div', { class: 'fh-fd-row fh-fd-row--topup' }, [
			el('label', { class: 'fh-fd-topup__words', for: 'fh-fd-changed', text: t('changedLabel', 'I changed') }),
			el('input', {
				id: 'fh-fd-changed', class: 'fh-fd-input', type: 'number', inputmode: 'decimal', step: 'any', min: '0', placeholder: '?', value: present(f.changed) ? f.changed : '',
				on: { input: function (e) { f.changed = e.target.value; onInput(); } }
			}),
			unitChip('pct', '%'),
			unitChip('gal', 'gal')
		]));
		wrap.appendChild(el('p', { class: 'fh-fd-muted', text: t('ofTheWater', 'of the water') }));
		return wrap;
	}

	/*
	 * Dose: the medication, the water (the whole system by default, or
	 * this tank only), the sum with its working — per gallon a rate, to a
	 * level "Now" and "Bring it to", a Top-up switch —, and the amount,
	 * filled with the result and editable: what was really added is what
	 * is logged. The server words the message and writes the working into
	 * the log; a wrong one is corrected on the day's list, and the sheet says so before Save.
	 */
	function renderDose() {
		var tk = tank();
		var f = state.form;
		var systemGallons = Number(waterOf(true).gallons) || 0;
		var tankGallons = Number(waterOf(false).gallons) || 0;
		if (typeof f.whole === 'undefined') {
			f.whole = systemGallons > 0;
		}
		if (typeof f.amount === 'undefined') {
			f.amount = '';
		}
		if (!f.changedUnit) {
			f.changedUnit = 'pct';
		}
		var med = medByKey(f.medication);
		var water = waterOf(f.whole);
		var start = doseStart(med, water);
		if (med) {
			// What nobody typed follows the water: today's reading, the due step, the medication's own rate.
			if (!f.nowEdited) {
				f.now = start.now;
			}
			if (!f.targetEdited) {
				f.target = start.target;
			}
			if (!f.rateChosen) {
				f.rate = start.rate;
				f.rateLabel = '';
			}
		}
		if (!f.unit) {
			f.unit = typedUnit(med);
		}

		app.appendChild(header(t('dose', 'Dose'), ['Tank ' + tk.number + ' · ' + tk.building + (tk.system && tk.system.label ? ' · ' + tk.system.label : '')]));
		var screen = el('div', { class: 'fh-fd-screen' });

		screen.appendChild(medField(f.medication, function (m) {
			// Another medication is another sum: only the water and the top-up carry over.
			state.form = { medication: m.key, whole: f.whole, topup: f.topup, changed: f.changed, changedUnit: f.changedUnit };
			render();
		}));

		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', text: t('water', 'The water') }),
			el('div', { class: 'fh-fd-chips' }, [
				el('button', {
					type: 'button',
					class: 'fh-fd-chip' + (f.whole ? ' is-on' : ''),
					text: fmt(t('wholeSystem', 'Whole system — %s'), tk.building + (systemGallons > 0 ? ' · ' + doseMath.gallonsText(systemGallons, doseWords()) : '')),
					on: { click: function () { f.whole = true; render(); } }
				}),
				el('button', {
					type: 'button',
					class: 'fh-fd-chip' + (!f.whole ? ' is-on' : ''),
					text: fmt(t('thisTankGal', 'This tank only · %s'), tk.number + (tankGallons > 0 ? ' · ' + doseMath.gallonsText(tankGallons, doseWords()) : '')),
					on: { click: function () { f.whole = false; render(); } }
				})
			])
		]));

		if (med && start.dosed) {
			screen.appendChild(dosedNote(start.dosed));
		}

		var result = resultBox();
		var plan = null;
		var units = ['mg', 'g', 'ml', 'tsp', 'drops', 'each'];
		var amountInput = el('input', {
			id: 'fh-fd-amount', class: 'fh-fd-input fh-fd-input--big', type: 'number', inputmode: 'decimal', step: 'any', min: '0', max: '9999', value: f.amount,
			on: { input: function (e) { f.amount = e.target.value; f.amountEdited = e.target.value !== ''; update(); } }
		});
		var unitSelect = el('select', { class: 'fh-fd-input fh-fd-unit', 'aria-label': t('amount', 'Amount'), on: { change: function (e) { f.unit = e.target.value; f.amountEdited = present(f.amount); update(); } } }, units.map(function (u) {
			var option = el('option', { value: u, text: u });
			option.selected = u === f.unit;
			return option;
		}));
		var useChip = el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', hidden: true, on: { click: function () { f.amountEdited = false; update(); } } });
		var readingNote = el('p', { class: 'fh-fd-muted', hidden: true });

		/* The copper product at or above its target, no amount typed: Save logs the reading alone. */
		function readingOnly() {
			return !!med && !!med.copper && !!plan && plan.state === 'nothing' && !present(f.amount);
		}

		/* Run the sum again and show it; the amount follows it until somebody types one. */
		function update() {
			plan = med ? doseMath.plan(med, { gallons: water.gallons, rate: f.rate, rateLabel: f.rateLabel, now: f.now, target: f.target, topup: !!f.topup, changed: f.changed, changedUnit: f.changedUnit }, doseWords()) : null;
			result.set(plan);
			var ok = !!plan && plan.state === 'ok';
			if (!f.amountEdited) {
				f.amount = ok ? String(plan.amount) : '';
				f.unit = ok ? plan.unit : typedUnit(med);
				amountInput.value = f.amount;
				unitSelect.value = f.unit;
			}
			var differs = ok && f.amountEdited && (Number(f.amount) !== plan.amount || f.unit !== plan.unit);
			useChip.hidden = !differs;
			if (differs) {
				useChip.textContent = fmt(t('useResult', 'Use the result: %s'), doseMath.amountText(plan.amount, plan.unit));
			}
			var reads = !!med && !!med.copper && !!plan && ['ok', 'nothing', 'no_gallons'].indexOf(plan.state) !== -1;
			readingNote.hidden = !reads;
			if (reads) {
				// At or above the target with no amount typed, the reading is all Save logs.
				readingNote.textContent = fmt(readingOnly() ? t('onlyReading', 'Save logs the copper reading %s (once) — there is nothing to add.') : t('alsoReading', 'Saving also logs the copper reading %s (once).'), doseMath.levelText(doseMath.level(f.now)));
			}
		}

		if (med) {
			if (med.mode === 'per_gallon') {
				screen.appendChild(rateField(med, f, start.options, render));
			} else if (med.mode === 'to_level') {
				screen.appendChild(levelFields(med, f, {
					options: start.options,
					nowHint: !med.copper ? t('nowType', 'type the reading') : (start.nowAt && !f.nowEdited ? fmt(t('nowFrom', 'today\'s reading, %s'), start.nowAt) : (f.nowEdited ? '' : (start.dosed && start.dosed.after ? t('nowAgain', 'dosed since the last reading — type a new one') : t('nowNone', 'no reading today — type it')))),
					typedHint: ''
				}, update, render));
			}
			screen.appendChild(topupField(f, update, render));
			screen.appendChild(result.node);
		}

		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-amount', text: t('amount', 'Amount') }),
			el('div', { class: 'fh-fd-row fh-fd-row--amount' }, [amountInput, unitSelect]),
			el('div', { class: 'fh-fd-chips' }, [useChip])
		]));
		screen.appendChild(readingNote);
		screen.appendChild(el('p', { class: 'fh-fd-muted', text: t('noUndoDose', 'Logged wrong? Correct it on the day\'s list, under “Logged in this water today”.') }));
		app.appendChild(screen);
		update();

		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('tank'); }),
			button(t('save', 'Save'), 'fh-fd-btn--primary', function () {
				if (!med) {
					say(t('medication', 'Medication') + '?', null, true);
					return;
				}
				if (!readingOnly() && (!f.amount || !(parseFloat(f.amount) > 0))) {
					say(plan && plan.state !== 'ok' && plan.line ? plan.line : t('amount', 'Amount') + '?', null, true);
					return;
				}
				var fields = doseFields(med, f, plan);
				fields.act = 'dose';
				fields.tank = tk.number;
				fields.via = 'qr';
				// What this sheet knew of: the server refuses when that medication went into this water since.
				fields.seen = start.dosed && start.dosed.logged_at ? start.dosed.logged_at : '';
				if (fields.calc && sureOf(fields.target)) {
					fields.sure = 1;
				}
				act(fields);
			})
		]);
	}

	/*
	 * Calculator: a medication and any number of gallons — a bucket, a
	 * tub, a tank that is not set up — give the same result and working as
	 * the Dose sheet. Nothing is saved; it works without a tank too.
	 */
	function renderCalc() {
		var tk = tank();
		var f = state.form;
		if (typeof f.gallons === 'undefined') {
			f.gallons = '';
		}
		var med = medByKey(f.medication);
		if (med && med.mode === 'per_gallon' && typeof f.rate === 'undefined') {
			f.rate = med.rate;
			f.rateLabel = '';
		}
		if (med && med.mode === 'to_level') {
			if (typeof f.now === 'undefined') {
				f.now = '';
			}
			if (typeof f.target === 'undefined') {
				f.target = med.copper && present(settings().copperTarget) ? String(settings().copperTarget) : '';
			}
		}

		app.appendChild(header(t('calculator', 'Calculator'), [t('calcHint', 'Any water — a bucket, a tub, a tank that is not set up. Nothing is saved.')]));
		var screen = el('div', { class: 'fh-fd-screen' });

		screen.appendChild(medField(f.medication, function (m) {
			state.form = { medication: m.key, gallons: f.gallons };
			render();
		}));

		var result = resultBox();
		function update() {
			var plan = med ? doseMath.plan(med, { gallons: f.gallons, rate: f.rate, rateLabel: f.rateLabel, now: f.now, target: f.target }, doseWords()) : null;
			if (plan && plan.state === 'no_gallons') {
				plan.line = t('gallonsAsk', 'Type the gallons.');
			}
			result.set(plan);
		}

		var gallonsInput = el('input', {
			id: 'fh-fd-gallons', class: 'fh-fd-input fh-fd-input--big', type: 'number', inputmode: 'decimal', step: 'any', min: '0', placeholder: '?', value: f.gallons,
			on: { input: function (e) { f.gallons = e.target.value; update(); } }
		});
		function quick(label, gallons) {
			return el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: label, on: { click: function () { f.gallons = String(gallons); gallonsInput.value = f.gallons; update(); } } });
		}
		var chips = [];
		if (tk) {
			var systemGallons = Number(waterOf(true).gallons) || 0;
			var tankGallons = Number(waterOf(false).gallons) || 0;
			if (systemGallons > 0) {
				chips.push(quick(fmt(t('systemChip', 'System · %s gal'), doseMath.num(systemGallons, 2)), systemGallons));
			}
			if (tankGallons > 0) {
				chips.push(quick(fmt(t('tankChip', 'Tank %1$d · %2$s gal'), tk.number, doseMath.num(tankGallons, 2)), tankGallons));
			}
		}
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-gallons', text: t('gallons', 'Gallons') }),
			gallonsInput,
			chips.length ? el('div', { class: 'fh-fd-chips' }, chips) : null
		]));

		if (med) {
			if (med.mode === 'per_gallon') {
				screen.appendChild(rateField(med, f, [], render));
			} else if (med.mode === 'to_level') {
				screen.appendChild(levelFields(med, f, { options: [], nowHint: t('nowType', 'type the reading'), typedHint: t('nowType', 'type the reading') }, update, render));
			}
			screen.appendChild(result.node);
		}
		app.appendChild(screen);
		update();

		bar([
			button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { go('tank'); }),
			tk ? button(t('dose', 'Dose') + ' …', 'fh-fd-btn--primary', function () { go('dose'); }) : null
		]);
	}

	/* ---------------------------------------------------------------- */
	/*  Voice                                                            */
	/* ---------------------------------------------------------------- */

	function startVoice() {
		var SR = root.SpeechRecognition || root.webkitSpeechRecognition;
		state.view = 'voice';
		state.pending = null;
		state.form = {};
		if (!SR) {
			state.voice = { unsupported: true };
			render();
			return;
		}
		var rec;
		try {
			rec = new SR();
		} catch (e) {
			state.voice = { unsupported: true };
			render();
			return;
		}
		rec.lang = 'en-US';
		rec.interimResults = false;
		rec.maxAlternatives = 1;
		rec.continuous = false;
		state.voice = { listening: true, rec: rec };
		render();
		rec.onresult = function (e) {
			var text = e.results && e.results[0] && e.results[0][0] ? e.results[0][0].transcript : '';
			state.voice = { heard: text };
			parsePhrase(text);
		};
		rec.onerror = function (e) {
			state.voice = { unsupported: false, error: e && e.error ? e.error : 'error' };
			render();
		};
		rec.onend = function () {
			if (state.voice && state.voice.listening) {
				state.voice = { error: 'no-speech' };
				render();
			}
		};
		try {
			rec.start();
		} catch (e) {
			state.voice = { unsupported: true };
			render();
		}
	}

	/* doseTank: the tank picked on the page for a dose phrase whose spoken tank is not in the layout. */
	function parsePhrase(text, doseTank) {
		state.voice = { heard: text, parsing: true };
		render();
		var fields = { text: text, tank: tank().number };
		if (doseTank) {
			fields.dose_tank = doseTank;
		}
		post('fishotel_cleanroom_parse', fields).then(function (data) {
			var p = data.preview || {};
			if (p.intent === 'qt_start' && p.qt_start && p.qt_start.day && !(p.needs || []).length) {
				// "start QT today": straight to the read-back — the groups ticked, one big Confirm, never a countdown (0.46.36).
				state.voice = null;
				go('qtstart', { groups: p.groups || [], day: p.qt_start.day, tank: p.tank, via: 'voice', back: 'tank' });
				return;
			}
			state.voice = { heard: text, preview: data.preview };
			render();
		}).catch(function (err) {
			state.voice = { heard: text, error: 'parse' };
			render();
			sayFailed(err);
		});
	}

	function renderVoice() {
		var tk = tank();
		var v = state.voice || {};
		app.appendChild(header(t('mic', 'Mic'), ['Tank ' + tk.number]));
		var box = el('div', { class: 'fh-fd-voice' });

		if (v.listening) {
			box.appendChild(el('div', { class: 'fh-fd-pulse' }));
			box.appendChild(el('p', { class: 'fh-fd-voice__state', text: t('listening', 'Listening…') }));
		} else if (v.parsing) {
			box.appendChild(el('p', { class: 'fh-fd-voice__state', text: '…' }));
			box.appendChild(el('p', { class: 'fh-fd-voice__heard', text: t('heard', 'Heard') + ': ' + normalizeNumberWords(v.heard, knownTankNumbers()) }));
		} else if (v.preview) {
			renderPreview(box, v);
		} else {
			if (v.unsupported) {
				box.appendChild(el('p', { class: 'fh-fd-muted', text: t('noVoice', 'No speech recognition here — type the phrase; the keyboard mic key dictates.') }));
			} else if (v.error) {
				box.appendChild(el('p', { class: 'fh-fd-muted', text: t('error', 'Something went wrong.') + ' (' + v.error + ')' }));
			}
		}

		if (!v.listening && !v.parsing) {
			var input = el('input', { class: 'fh-fd-input', type: 'text', placeholder: t('typeInstead', 'Or type it'), autocomplete: 'off', value: v.heard && !v.preview ? v.heard : '' });
			input.addEventListener('keydown', function (e) {
				if (e.key === 'Enter' && input.value.trim()) {
					e.preventDefault();
					parsePhrase(input.value.trim());
				}
			});
			box.appendChild(el('div', { class: 'fh-fd-spacer' }));
			box.appendChild(el('div', { class: 'fh-fd-row' }, [
				input,
				button(t('go', 'Go'), 'fh-fd-btn--primary', function () { if (input.value.trim()) { parsePhrase(input.value.trim()); } })
			]));
			if (v.unsupported) {
				root.setTimeout(function () { input.focus(); }, 50);
			}
		}

		app.appendChild(box);
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { stopVoice(); go('tank'); }),
			(!v.listening && !v.unsupported) ? button(t('mic', 'Mic'), 'fh-fd-btn--mic', startVoice) : null
		]);
	}

	function stopVoice() {
		if (state.voice && state.voice.rec) {
			try {
				state.voice.rec.abort();
			} catch (e) { /* already stopped */ }
		}
		state.voice = null;
	}

	/*
	 * A dose phrase's preview: the result line with its working, the water
	 * it goes into, and — when a level was neither said nor known — a field
	 * for it, after which the sum runs here. Never auto-confirmed: a dose
	 * has no Undo button. Confirm posts what the Dose sheet's Save posts.
	 */
	function renderDosePreview(box, v) {
		var p = v.preview;
		var d = p.dose || {};
		var needs = p.needs || [];
		var med = medByKey(d.medication);
		var plan = d.plan || null;
		box.appendChild(el('p', { class: 'fh-fd-voice__heard', text: t('heard', 'Heard') + ': ' + normalizeNumberWords(v.heard, knownTankNumbers()) }));

		if (!plan || needs.indexOf('tank') !== -1) {
			// Which water? Pick a tank and the server works the dose out for it.
			box.appendChild(el('p', { class: 'fh-fd-voice__sentence', text: previewSentence(p) }));
			box.appendChild(el('h3', { text: t('pickTank', 'Pick a tank') }));
			var host = el('div');
			box.appendChild(host);
			renderGrid(host, function (dest) { parsePhrase(v.heard, dest.number); }, 0);
		} else {
			box.appendChild(el('p', { class: 'fh-fd-voice__sentence', text: plan.line || previewSentence(p) }));
			box.appendChild(el('p', { class: 'fh-fd-muted', text: String(d.place || '') + (Number(d.gallons) > 0 ? ' · ' + doseMath.gallonsText(Number(d.gallons), doseWords()) : '') }));
			if (plan.working) {
				box.appendChild(el('p', { class: 'fh-fd-result__work', text: plan.working }));
			}
			if (plan.measure) {
				box.appendChild(el('p', { class: 'fh-fd-result__work', text: plan.measure }));
			}
			if (d.now_at && present(d.now)) {
				box.appendChild(el('p', { class: 'fh-fd-muted', text: t('nowLabel', 'Now') + ' ' + doseMath.levelText(Number(d.now)) + ' · ' + fmt(t('nowFrom', 'today\'s reading, %s'), d.now_at) }));
			}
			if (d.dosed) {
				box.appendChild(dosedNote(d.dosed));
			}
			var missing = needs.indexOf('now') !== -1 ? 'now' : (needs.indexOf('target') !== -1 ? 'target' : '');
			if (missing && med) {
				var vf = state.form;
				var label = missing === 'now' ? t('nowLabel', 'Now') : t('targetLabel', 'Bring it to');
				box.appendChild(el('div', { class: 'fh-fd-row' }, [
					el('input', { class: 'fh-fd-input', type: 'number', inputmode: 'decimal', step: '0.01', min: '0', max: '999', placeholder: label, 'aria-label': label, on: { input: function (e) { vf.level = e.target.value; } } }),
					button(t('go', 'Go'), 'fh-fd-btn--primary', function () {
						var value = doseMath.level(vf.level);
						if (value === null) {
							return;
						}
						d[missing] = value;
						if (missing === 'now') {
							d.now_at = '';
						}
						d.plan = doseMath.plan(med, { gallons: d.gallons, now: d.now, target: d.target }, doseWords());
						p.needs = needs.filter(function (n) { return n !== 'now' && n !== 'target'; });
						if (d.plan.state === 'needs_now') {
							p.needs.push('now');
						} else if (d.plan.state === 'needs_target') {
							p.needs.push('target');
						}
						state.form = {};
						render();
					})
				]));
			}
			box.appendChild(el('p', { class: 'fh-fd-muted', text: t('noUndoDose', 'Logged wrong? Correct it on the day\'s list, under “Logged in this water today”.') }));
		}

		var ready = !!d.plan && (d.plan.state === 'ok' || d.plan.state === 'spoken') && !(p.needs || []).length;
		var buttons = [button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { clearTimers(); state.voice = { heard: v.heard }; render(); })];
		if (plan && med && (p.tank || tank().number) === tank().number) {
			buttons.push(button(t('openDose', 'Open the Dose sheet'), '', function () { openDoseFromPreview(p); }));
		}
		buttons.push(button(t('confirmNow', 'Confirm now'), 'fh-fd-btn--primary', function () { confirmPreview(); }, !ready));
		box.appendChild(el('div', { class: 'fh-fd-spacer' }));
		box.appendChild(el('div', { class: 'fh-fd-row' }, buttons));
	}

	/* The Dose sheet with what a dose phrase said already filled in. */
	function openDoseFromPreview(p) {
		var d = p.dose || {};
		var plan = d.plan || {};
		var form = { medication: d.medication, whole: !!d.whole };
		if (plan.state === 'spoken') {
			form.amount = String(plan.amount);
			form.unit = plan.unit;
			form.amountEdited = true;
		}
		if (present(d.now)) {
			form.now = String(d.now);
			form.nowEdited = true;
		}
		if (present(d.target)) {
			form.target = String(d.target);
			form.targetEdited = true;
		}
		if (present(d.rate)) {
			form.rate = d.rate;
			form.rateLabel = d.rate_label || '';
			form.rateChosen = true;
		}
		stopVoice();
		clearError();
		state.view = 'dose';
		state.pending = null;
		state.form = form;
		render();
	}

	function renderPreview(box, v) {
		var p = v.preview;
		var needs = p.needs || [];
		if (p.intent === 'dose') {
			renderDosePreview(box, v);
			return;
		}
		box.appendChild(el('p', { class: 'fh-fd-voice__heard', text: t('heard', 'Heard') + ': ' + normalizeNumberWords(v.heard, knownTankNumbers()) }));
		box.appendChild(el('p', { class: 'fh-fd-voice__sentence', text: previewSentence(p) }));

		if (needs.indexOf('species') !== -1) {
			var chips = el('div', { class: 'fh-fd-chips' });
			(p.candidates || []).forEach(function (c) {
				chips.appendChild(el('button', { type: 'button', class: 'fh-fd-chip', text: c.name, on: { click: function () { chooseForPreview(c, true); } } }));
			});
			if (p.intent === 'arrival' && p.species && p.species.text) {
				chips.appendChild(el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('unlisted', 'Use as an unlisted fish') + ': ' + p.species.text, on: { click: function () { chooseForPreview({ name: titleCase(p.species.text), product_id: 0 }, false); } } }));
			}
			if (p.intent === 'arrival') {
				var spoken = p.species && p.species.text ? p.species.text : '';
				chips.appendChild(el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost fh-fd-chip--unknown', text: t('unknownFish', 'Unknown fish (??)') + (spoken ? ': ' + spoken : ''), on: { click: function () { chooseForPreview({ name: unknownName(spoken), product_id: 0, unknown: true }, false); } } }));
			}
			chips.appendChild(el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('notThatFish', 'Not that fish'), on: { click: openSpeciesPicker } }));
			box.appendChild(chips);
		} else if (['note', 'copper'].indexOf(p.intent) === -1 && !p.all) {
			box.appendChild(el('div', { class: 'fh-fd-chips' }, [
				el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('notThatFish', 'Not that fish'), on: { click: openSpeciesPicker } })
			]));
		}

		if (p.intent === 'arrival' && needs.indexOf('tank') !== -1) {
			var f = state.form;
			box.appendChild(spaChooser(f, function () {
				p.tank = f.toTank;
				p.needs = p.needs.filter(function (n) { return n !== 'tank'; });
				render();
			}));
		} else if (needs.indexOf('to_tank') !== -1 || needs.indexOf('tank') !== -1) {
			box.appendChild(el('h3', { text: t('whereTo', 'Where to?') }));
			var gridHost = el('div');
			box.appendChild(gridHost);
			renderGrid(gridHost, function (dest) {
				if (needs.indexOf('to_tank') !== -1) {
					p.to_tank = dest.number;
					p.needs = p.needs.filter(function (n) { return n !== 'to_tank'; });
				} else {
					p.tank = dest.number;
					p.needs = p.needs.filter(function (n) { return n !== 'tank'; });
				}
				render();
			}, p.intent === 'move' ? (p.tank || tank().number) : 0);
		}

		if (needs.indexOf('value') !== -1 || needs.indexOf('qty') !== -1) {
			var vf = state.form;
			var vin = el('input', { class: 'fh-fd-input', type: 'number', inputmode: 'decimal', step: needs.indexOf('value') !== -1 ? '0.01' : '1', placeholder: needs.indexOf('value') !== -1 ? '2.4' : '?', on: { input: function (e) { vf.value = e.target.value; } } });
			box.appendChild(el('div', { class: 'fh-fd-row' }, [
				vin,
				button(t('go', 'Go'), 'fh-fd-btn--primary', function () {
					if (!vf.value) {
						return;
					}
					if (needs.indexOf('value') !== -1) {
						p.value = parseFloat(vf.value);
						p.needs = p.needs.filter(function (n) { return n !== 'value'; });
					} else {
						p.qty = parseInt(vf.value, 10);
						p.needs = p.needs.filter(function (n) { return n !== 'qty'; });
					}
					render();
				})
			]));
		}

		if (p.size && p.size.options && p.size.options.length > 1 || needs.indexOf('size') !== -1) {
			// A size heard in inches (0.46.36): on the line between two sizes the smaller is picked, the other a tap away;
			// none or two that hold it: the owner picks — never a guess.
			box.appendChild(el('div', { class: 'fh-fd-chips' }, (p.size.options || []).map(function (o) {
				return el('button', { type: 'button', class: 'fh-fd-chip' + (o.slug === p.size.slug ? ' is-on' : ''), text: o.label, on: { click: function () {
					clearTimers();
					p.size.picked = p.size.picked || o.slug !== p.size.slug;
					p.size.slug = o.slug;
					p.size.label = o.label;
					p.size.ask = false;
					p.needs = (p.needs || []).filter(function (n) { return n !== 'size'; });
					render();
				} } });
			}).concat([el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('noSize', 'No size'), on: { click: function () {
				clearTimers();
				p.size.slug = '';
				p.size.label = '';
				p.size.ask = false;
				p.needs = (p.needs || []).filter(function (n) { return n !== 'size'; });
				render();
			} } })])));
		}

		var ready = !needs.length && p.intent !== 'qt_start'; // A QT start is never counted down (0.46.36).
		var seconds = parseInt(settings().autoConfirmSeconds, 10);
		if (p.intent === 'arrival' && unpackUi && (cfg.waiting || []).length) {
			// A fish order waits: its fish go in with Unpack, so they count with the order (0.46.36). With
			// several waiting, the sentence goes to the one picked under "Which fish order?".
			var one = cfg.waiting.length === 1;
			var w = one ? cfg.waiting[0] : { id: 'waiting', ref: cfg.waiting.map(function (o) { return o.ref; }).join(' / ') };
			box.appendChild(el('div', { class: 'fh-fd-chips' }, [el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: fmt(t('unpackOrder', 'Unpack order %s instead'), w.ref), on: { click: function () {
				clearTimers();
				try {
					root.sessionStorage.setItem('fhUnpackSay', String(v.heard || ''));
				} catch (e) { /* the Unpack screen opens without the sentence */ }
				root.location.href = unpackHref(w.id, tankFor(w));
			} } })]));
		}
		if (ready && seconds > 0 && !p.no_auto) { // A fish measured in inches waits for a tap (0.46.36).
			var barEl = el('div', { class: 'fh-fd-countdown' }, [el('span')]);
			barEl.firstChild.style.width = '100%';
			var label = el('p', { class: 'fh-fd-muted', text: fmt(t('confirmIn', 'Confirming in %d…'), seconds) });
			box.appendChild(label);
			box.appendChild(barEl);
			var started = Date.now();
			state.timers.confirm = root.setInterval(function () {
				var elapsed = (Date.now() - started) / 1000;
				var left = Math.max(0, seconds - elapsed);
				barEl.firstChild.style.width = (left / seconds * 100) + '%';
				label.textContent = fmt(t('confirmIn', 'Confirming in %d…'), Math.ceil(left));
				if (left <= 0) {
					root.clearInterval(state.timers.confirm);
					confirmPreview();
				}
			}, 250);
		}

		box.appendChild(el('div', { class: 'fh-fd-spacer' }));
		box.appendChild(el('div', { class: 'fh-fd-row' }, [
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { clearTimers(); state.voice = { heard: v.heard }; render(); }),
			button(t('confirmNow', 'Confirm now'), 'fh-fd-btn--primary', function () { clearTimers(); confirmPreview(); }, !ready)
		]));
	}

	function titleCase(text) {
		return String(text || '').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
	}

	/* A chip or picker choice replaces the preview's species; a product / species choice teaches an alias. */
	function chooseForPreview(item, learn) {
		var v = state.voice;
		if (!v || !v.preview) {
			return;
		}
		var p = v.preview;
		p.species = p.species || {};
		var spoken = p.species.text || '';
		p.species.name = item.name;
		p.species.product_id = item.product_id || item.productId || null;
		p.species.stay_id = item.stay_id || item.stayId || null;
		p.species.unknown = !!item.unknown;
		p.species.confidence = 1;
		p.needs = (p.needs || []).filter(function (n) { return n !== 'species'; });
		if (learn && spoken && !p.species.stay_id) {
			post('fishotel_cleanroom_act', { act: 'alias', alias: spoken, product_id: p.species.product_id || 0, species: item.name, via: 'voice' }).catch(function () { /* learning is best-effort */ });
		}
		state.view = 'voice';
		render();
	}

	function openSpeciesPicker() {
		clearTimers();
		var v = state.voice;
		var p = v && v.preview ? v.preview : null;
		state.form = {};
		state.pending = {
			act: 'species',
			occupants: p && p.intent !== 'arrival' ? (tank().occupants || []) : [],
			unknown: !!(p && p.intent === 'arrival'), // Only an arrival can be a fish nobody knows yet.
			onChoose: function (item) {
				chooseForPreview(item, !item.unknown);
			}
		};
		state.view = 'species';
		render();
	}

	/* Species picker (from "Not that fish") */
	function renderSpecies() {
		var p = state.pending || {};
		var f = state.form;
		app.appendChild(header(t('whichFish', 'Which fish?'), null));
		var screen = el('div', { class: 'fh-fd-screen' });
		if (p.occupants && p.occupants.length) {
			screen.appendChild(el('div', { class: 'fh-fd-list' }, p.occupants.map(function (o) {
				return occupantNode(o, function () { p.onChoose({ name: o.species, product_id: o.productId, stay_id: o.stayId }); }, false);
			})));
			screen.appendChild(el('div', { class: 'fh-fd-spacer' }));
		}
		screen.appendChild(speciesField(f, function () {
			if (f.species) {
				p.onChoose({ name: f.species, product_id: f.productId || 0, unknown: !!f.unknown });
			} else {
				render();
			}
		}, { unknown: !!p.unknown }));
		app.appendChild(screen);
		bar([button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { state.view = 'voice'; render(); })]);
	}

	function confirmPreview() {
		var v = state.voice;
		if (!v || !v.preview) {
			return;
		}
		var p = v.preview;
		var tk = tank();
		var fields = { tank: p.tank || tk.number, via: 'voice' };
		var sp = p.species || {};
		switch (p.intent) {
			case 'arrival':
				fields.act = 'arrival';
				fields.tank = tk.number;
				fields.to_tank = p.tank || defaultSpaTank();
				fields.species = sp.name || '';
				fields.product_id = sp.product_id || 0;
				fields.unknown = sp.unknown ? 1 : 0;
				fields.qty = p.qty || 1;
				fields.date = p.arrived || state.screen.today; // "arrived Friday" (0.46.36).
				if (p.size && p.size.slug) {
					fields.size = p.size.slug; // "a 6 inch …": the size that holds it.
				}
				if (p.qt_start && p.qt_start.day) {
					fields.qt_start = p.qt_start.day; // "…, start QT Monday": one Undo for both.
				}
				break;
			case 'move':
				fields.act = 'move';
				fields.to_tank = p.to_tank;
				if (p.all || !sp.stay_id) {
					fields.all = 1;
				} else {
					fields.stay_id = sp.stay_id;
					if (p.qty) {
						fields.qty = p.qty;
					}
				}
				break;
			case 'loss':
			case 'sold':
				fields.act = p.intent;
				fields.stay_id = sp.stay_id;
				fields.qty = p.qty || 1;
				fields.reason = p.reason || '';
				break;
			case 'clear':
				fields.act = 'clear';
				fields.date = state.screen.today;
				if (p.all || !sp.stay_id) {
					fields.all = 1;
				} else {
					fields.stay_id = sp.stay_id;
				}
				break;
			case 'count':
				fields.act = 'count';
				fields.stay_id = sp.stay_id;
				fields.count = p.qty;
				break;
			case 'note':
				fields.act = 'note';
				fields.note = p.note || '';
				break;
			case 'copper':
				fields.act = 'copper';
				fields.value = p.value;
				break;
			case 'dose':
				var d = p.dose || {};
				var plan = d.plan || {};
				if (plan.state !== 'ok' && plan.state !== 'spoken') {
					say(plan.line || t('amount', 'Amount') + '?', null, true);
					return;
				}
				fields.act = 'dose';
				fields.medication = d.medication;
				fields.amount = plan.amount;
				fields.unit = plan.unit;
				fields.whole = d.whole ? 1 : 0;
				fields.seen = d.dosed && d.dosed.logged_at ? d.dosed.logged_at : '';
				if (plan.state === 'ok') {
					// The sum stood behind it: the server writes the working (and the copper reading).
					fields.calc = 1;
					if (d.mode === 'to_level') {
						fields.now = d.now;
						fields.target = d.target;
						if (sureOf(d.target)) {
							fields.sure = 1;
						}
					} else {
						fields.rate = d.rate;
						if (d.rate_label) {
							fields.dose_label = d.rate_label;
						}
					}
				}
				break;
			default:
				say(t('error', 'Something went wrong.'), null, true);
				return;
		}
		if ((fields.act === 'loss' || fields.act === 'sold' || fields.act === 'count') && !fields.stay_id) {
			say(t('whichFish', 'Which fish?'), null, true);
			return;
		}
		act(fields);
	}

	/* ---------------------------------------------------------------- */
	/*  Temporary tanks and the day's list                               */
	/* ---------------------------------------------------------------- */

	/*
	 * A write that chooses its own screen afterwards (act() always goes
	 * back to the tank): the list stays the list after a tick, a setup
	 * started from the picker goes to its slot. The form is kept when the
	 * server refuses.
	 */
	function sideAct(fields, after) {
		busy(true);
		return post('fishotel_cleanroom_act', fields).then(function (data) {
			if (data.screen) {
				state.screen = data.screen;
			}
			state.pending = null;
			state.form = {};
			after(data);
			say(data.message || t('saved', 'Saved'), null);
			return data;
		}).catch(sayFailed).then(function () {
			busy(false);
		});
	}

	function renderKeepingScroll() {
		var y = root.pageYOffset || 0;
		render();
		root.scrollTo(0, y);
	}

	/* A temporary tank's line under its heading: its name, kind, purpose, its own water, schedule and day. */
	function tempSub(tk) {
		var su = tk.temp.setup;
		var bits = [];
		if (su.name) {
			bits.push(el('strong', { text: su.name }));
			bits.push(' · ');
		}
		bits.push(tk.building + ' · ');
		bits.push(el('span', { class: 'fh-fd-badge fh-fd-badge--' + (su.kind === 'clean' ? 'cleared' : 'in_qt'), text: su.kindLabel }));
		if (su.purpose) {
			bits.push(' · ' + su.purpose);
		}
		bits.push(' · ' + t('ownWater', 'its own water'));
		if (su.gallons > 0) {
			bits.push(' · ' + su.gallons + ' gal');
		}
		bits.push(' · ' + t('schedule', 'schedule') + ' ' + su.schedule);
		if (su.dayText) {
			bits.push(' · ');
			bits.push(el('strong', { text: su.dayText }));
		}
		return bits;
	}

	/* Under a temporary tank's to-do: its own schedule, and taking it down. */
	function tempTools(tk) {
		var su = tk.temp.setup;
		return el('div', { class: 'fh-fd-temp-tools' }, [
			button(t('scheduleEdit', 'Schedule'), 'fh-fd-btn--quiet', function () { go('schedule'); }),
			button(t('takeDown', 'Take down'), 'fh-fd-btn--quiet', function () {
				if (!su.empty) {
					say(t('takeDownFish', 'Move the fish out first — then it can be taken down.'), null, true);
					return;
				}
				go('confirm', { kind: 'takeDown' });
			})
		]);
	}

	/* A slot's label was scanned and nothing is set up in it. */
	function renderFreeSlot() {
		var tk = tank();
		app.appendChild(header(tankHeading(tk), [el('strong', { text: tk.building }), ' · ' + t('ownWater', 'its own water')]));
		app.appendChild(el('div', { class: 'fh-fd-empty fh-fd-free' }, [
			el('p', { text: t('tempNothing', 'Nothing is set up here.') }),
			button(t('setUp', 'Set up'), 'fh-fd-btn--primary fh-fd-btn--big', function () { go('setup', { slot: tk.number }); })
		]));
		app.appendChild(el('div', { class: 'fh-fd-links' }, [
			el('a', { href: cfg.baseUrl, text: t('allTanks', 'All tanks') }),
			el('a', { href: cfg.boardUrl, text: t('board', 'Systems board') }),
			el('button', { type: 'button', text: t('refresh', 'Refresh'), on: { click: refresh } })
		]));
	}

	function chipRow(items, isOn, onPick, cls) {
		return el('div', { class: 'fh-fd-chips' }, items.map(function (item) {
			return el('button', {
				type: 'button',
				class: 'fh-fd-chip' + (cls ? ' ' + cls : '') + (isOn(item) ? ' is-on' : ''),
				text: item.label,
				on: { click: function () { onPick(item); } }
			});
		}));
	}

	function templateByName(name) {
		var list = (state.screen.temp && state.screen.temp.templates) || [];
		for (var i = 0; i < list.length; i++) {
			if (list[i].name === name) {
				return list[i];
			}
		}
		return null;
	}

	/*
	 * Set up a temporary tank: the slot, a name, what it is for — which
	 * offers the treatments marked for it —, the kind, the gallons, the
	 * treatment (shown, step by step, before anything is saved), its start
	 * date and a note.
	 */
	function renderSetup() {
		var sheet = state.screen.temp || { free: [], tags: [], templates: [] };
		var free = sheet.free || [];
		var f = state.form;
		var p = state.pending || {};
		var tk = tank();
		var fixed = tk && tk.temp && tk.temp.free ? tk.number : 0;
		if (typeof f.slot === 'undefined') {
			f.slot = fixed || p.slot || (free.length ? free[0].number : 0);
		}
		if (!f.start) {
			f.start = state.screen.today;
		}
		if (typeof f.template === 'undefined') {
			f.template = '';
		}
		var slotLabel = '';
		free.forEach(function (slot) {
			if (slot.number === f.slot) {
				slotLabel = slot.label;
			}
		});

		app.appendChild(header(t('setUpTitle', 'Set up a temporary tank'), [slotLabel]));
		var screen = el('div', { class: 'fh-fd-screen' });
		function leave() {
			go(tk ? 'tank' : 'picker');
		}

		if (!free.length) {
			screen.appendChild(el('p', { class: 'fh-fd-muted', text: t('slotsFull', 'Every temporary slot is in use. Take one down, or add a slot in Settings → Layout.') }));
			app.appendChild(screen);
			bar([button(t('back', 'Back'), 'fh-fd-btn--quiet', leave)]);
			return;
		}

		if (!fixed && free.length > 1) {
			screen.appendChild(el('div', { class: 'fh-fd-field' }, [
				el('label', { class: 'fh-fd-label', text: t('tempSlot', 'Slot') }),
				chipRow(free.map(function (slot) { return { label: slot.label, number: slot.number }; }), function (item) { return item.number === f.slot; }, function (item) { f.slot = item.number; render(); }, 'fh-fd-chip--tank')
			]));
		}

		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-tname', text: t('tempName', 'Name') }),
			el('input', { id: 'fh-fd-tname', class: 'fh-fd-input', type: 'text', maxlength: 60, autocomplete: 'off', placeholder: t('tempNameHint', 'Hospital 1'), value: f.name || '', on: { input: function (e) { f.name = e.target.value; } } })
		]));

		// What is it for → the treatment.
		var tags = (sheet.tags || []).map(function (tag) { return { label: tag, tag: tag }; });
		tags.push({ label: t('somethingElse', 'Something else'), other: true });
		var forField = el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', text: t('whatFor', 'What is it for?') }),
			chipRow(tags, function (item) { return item.other ? !!f.other : (!f.other && f.purpose === item.tag); }, function (item) {
				f.other = !!item.other;
				f.purpose = item.other ? '' : item.tag;
				var offered = offerTemplates(sheet.templates, f.purpose);
				if (offered.matching.length) {
					f.template = offered.matching[0];
				}
				render();
			})
		]);
		if (f.other) {
			forField.appendChild(el('input', {
				class: 'fh-fd-input',
				type: 'text',
				maxlength: 120,
				autocomplete: 'off',
				placeholder: t('whatForHint', 'in a few words'),
				value: f.purpose || '',
				on: {
					input: function (e) { f.purpose = e.target.value; },
					// After the typing is done, offer what matches — but never from inside a render
					// (removing the focused field fires this event).
					change: function () { root.setTimeout(function () { if (state.view === 'setup') { render(); } }, 0); }
				}
			}));
		}
		screen.appendChild(forField);

		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', text: t('tempKind', 'What kind of tank?') }),
			el('div', { class: 'fh-fd-kinds' }, [
				el('button', { type: 'button', class: 'fh-fd-kind' + (f.kind === 'quarantine' ? ' is-on' : ''), on: { click: function () { f.kind = 'quarantine'; render(); } } }, [
					el('strong', { text: t('kindQuarantine', 'Quarantine') }),
					el('small', { text: t('kindQuarantineHint', 'for fish still in QT or under treatment') })
				]),
				el('button', { type: 'button', class: 'fh-fd-kind' + (f.kind === 'clean' ? ' is-on' : ''), on: { click: function () { f.kind = 'clean'; render(); } } }, [
					el('strong', { text: t('kindClean', 'Clean') }),
					el('small', { text: t('kindCleanHint', 'for fish that finished QT') })
				])
			])
		]));

		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-tgal', text: t('gallons', 'Gallons') }),
			el('input', { id: 'fh-fd-tgal', class: 'fh-fd-input', type: 'number', inputmode: 'numeric', min: 0, max: 9999, step: 1, placeholder: '10', value: f.gallons || '', on: { input: function (e) { f.gallons = e.target.value; } } })
		]));

		// The treatment: the schedules marked for this purpose first.
		var offered = offerTemplates(sheet.templates, f.purpose);
		var treatField = el('div', { class: 'fh-fd-field' }, [el('label', { class: 'fh-fd-label', text: t('treatment', 'Treatment') })]);
		function pickTemplate(item) {
			f.template = item.name;
			render();
		}
		function isTemplate(item) {
			return f.template === item.name;
		}
		if (offered.matching.length) {
			treatField.appendChild(el('p', { class: 'fh-fd-muted', text: fmt(t('usedForThis', 'Used for %s:'), f.purpose) }));
			treatField.appendChild(chipRow(offered.matching.map(function (name) { return { label: name, name: name }; }), isTemplate, pickTemplate, 'fh-fd-chip--match'));
		} else if (f.purpose) {
			treatField.appendChild(el('p', { class: 'fh-fd-muted', text: fmt(t('noneForTag', 'No schedule is marked "%s" yet — pick any one, or no treatment.'), f.purpose) }));
		}
		treatField.appendChild(chipRow(
			offered.others.map(function (name) { return { label: name, name: name }; }).concat([{ label: t('noTreatment', 'No treatment, just watching'), name: '' }]),
			isTemplate,
			pickTemplate
		));
		var chosen = templateByName(f.template);
		var lines = previewLines(chosen);
		treatField.appendChild(el('div', { class: 'fh-fd-preview' }, [
			el('p', { class: 'fh-fd-muted', text: chosen ? t('whatItDoes', 'What it does — nothing is saved yet:') : t('justFeeding', 'Only the daily feeding, while fish are in it.') }),
			chosen ? el('ul', {}, lines.map(function (line) { return el('li', { text: line }); }).concat([el('li', { class: 'fh-fd-muted', text: t('feedingToo', 'plus the daily feeding') })])) : null
		]));
		screen.appendChild(treatField);

		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-tstart', text: t('startDate', 'Treatment starts (day 1)') }),
			el('input', { id: 'fh-fd-tstart', class: 'fh-fd-input', type: 'date', value: f.start, min: sheet.startMin || null, max: sheet.startMax || null, on: { change: function (e) { f.start = e.target.value; } } })
		]));
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-tnote', text: t('note', 'Note') }),
			el('textarea', { id: 'fh-fd-tnote', class: 'fh-fd-textarea', text: f.note || '', on: { input: function (e) { f.note = e.target.value; } } })
		]));
		app.appendChild(screen);

		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', leave),
			button(t('setItUp', 'Set it up'), 'fh-fd-btn--primary', function () {
				if (!f.kind) {
					say(t('tempKind', 'What kind of tank?'), null, true);
					return;
				}
				sideAct({
					act: 'setup',
					tank: tk ? tk.number : 0,
					slot: f.slot || 0,
					name: f.name || '',
					purpose: f.purpose || '',
					kind: f.kind,
					gallons: f.gallons || '',
					template: f.template || '',
					start_date: f.start || '',
					note: f.note || '',
					via: 'qr'
				}, function (data) {
					if (!tk && data.screen && data.screen.tank) {
						root.location.href = data.screen.tank.url; // Started from the picker: go to the slot's own page.
						return;
					}
					state.view = 'tank';
					render();
				});
			})
		]);
	}

	/*
	 * A temporary tank's own schedule: its copy of the steps. Move one a
	 * day, remove one, add one — for this tank alone; the template stays
	 * as it is.
	 */
	function renderSchedule() {
		var tk = tank();
		var su = tk.temp && tk.temp.setup;
		var f = state.form;
		if (!su) {
			go('tank');
			return;
		}
		function change(fields) {
			fields.act = 'setup_steps';
			fields.tank = tk.number;
			fields.setup_id = su.id; // This setup, as this page shows it — not whatever stands in the slot by now.
			fields.seen = su.seen || '';
			fields.via = 'qr';
			sideAct(fields, function () {
				state.view = 'schedule';
				renderKeepingScroll();
			});
		}
		app.appendChild(header(t('scheduleEdit', 'Schedule'), [tankHeading(tk) + ' · ' + su.schedule + (su.dayText ? ' · ' + su.dayText : '')]));
		var screen = el('div', { class: 'fh-fd-screen' });
		screen.appendChild(el('p', { class: 'fh-fd-muted', text: t('thisTankOnly', 'This tank\'s own schedule: changes here are for this tank only — the template stays as it is. Day 1 is the treatment start.') }));
		screen.appendChild(el('div', { class: 'fh-fd-steps' }, (su.steps || []).map(function (step) {
			var feed = step.kind === 'feed';
			return el('div', { class: 'fh-fd-step' }, [
				el('div', { class: 'fh-fd-step__what' }, [el('strong', { text: step.label }), el('small', { text: step.when })]),
				el('div', { class: 'fh-fd-step__tools' }, [
					feed ? null : el('button', { type: 'button', class: 'fh-fd-chip', text: t('earlier', '−1 day'), disabled: step.day <= 1, on: { click: function () { change({ op: 'move', index: step.index, days: -1 }); } } }),
					feed ? null : el('button', { type: 'button', class: 'fh-fd-chip', text: t('later', '+1 day'), on: { click: function () { change({ op: 'move', index: step.index, days: 1 }); } } }),
					el('button', { type: 'button', class: 'fh-fd-chip fh-fd-chip--ghost', text: t('removeStep', 'Remove'), on: { click: function () { change({ op: 'remove', index: step.index }); } } })
				])
			]);
		})));

		if (!f.kind) {
			f.kind = 'dose';
		}
		if (typeof f.day === 'undefined') {
			f.day = Math.max(1, parseInt(su.day, 10) || 1);
		}
		var kinds = [
			{ label: t('kindDose', 'dose'), kind: 'dose' },
			{ label: t('kindTest', 'test'), kind: 'test' },
			{ label: t('kindWater', 'water change'), kind: 'water_change' },
			{ label: t('kindOther', 'other'), kind: 'other' }
		];
		screen.appendChild(el('h3', { text: t('addStep', 'Add a step') }));
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			el('label', { class: 'fh-fd-label', for: 'fh-fd-sname', text: t('stepName', 'Step') }),
			el('input', { id: 'fh-fd-sname', class: 'fh-fd-input', type: 'text', maxlength: 80, autocomplete: 'off', value: f.label || '', on: { input: function (e) { f.label = e.target.value; } } })
		]));
		screen.appendChild(el('div', { class: 'fh-fd-field' }, [
			chipRow(kinds, function (item) { return item.kind === f.kind; }, function (item) { f.kind = item.kind; render(); })
		]));
		screen.appendChild(stepperField(t('stepDay', 'Day'), f, 'day', 1, 120));
		screen.appendChild(button(t('addStep', 'Add a step'), 'fh-fd-btn--primary', function () {
			if (!f.label || !f.label.replace(/\s+/g, '')) {
				say(t('stepName', 'Step') + '?', null, true);
				return;
			}
			change({ op: 'add', label: f.label, kind: f.kind, day: f.day });
		}));
		app.appendChild(screen);
		bar([button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { go('tank'); })]);
	}

	/* Two things are asked before they happen: taking a setup down, and a move that clears. */
	/*
	 * QT start, read back before anything is written (0.46.36): the day,
	 * a tick per group that moves with what its day becomes, the groups
	 * that do not move and why, then one big Confirm. Never counted down.
	 * pending: groups (occupants with tank), day, back ('tank' | 'today'), via.
	 */
	function renderQtStart() {
		var p = state.pending || {};
		var f = state.form;
		var day = p.day || state.screen.today;
		var c = qtCandidates(p.groups || [], day, state.screen.today, i18n);
		if (!f.qtTicks) {
			f.qtTicks = {};
			c.ok.forEach(function (g) { f.qtTicks[g.id] = !!g.tick; });
		}
		app.appendChild(header(fmt(t('qtReadTitle', 'QT start → %s'), (day === state.screen.today ? t('qtToday', 'Today') + ', ' : '') + weekdayDate(day)), [t('qtReceivedStays', 'Received stays as it is. Nothing is dosed by itself.')]));
		var screen = el('div', { class: 'fh-fd-screen fh-fd-qt-read' });
		c.ok.forEach(function (g) {
			screen.appendChild(el('label', { class: 'fh-fd-check fh-fd-qt-row' }, [
				el('input', { type: 'checkbox', checked: !!f.qtTicks[g.id], on: { change: function (e) { f.qtTicks[g.id] = e.target.checked; } } }),
				' ' + g.name + ' · ' + g.now
			]));
		});
		c.not.forEach(function (g) {
			screen.appendChild(el('p', { class: 'fh-fd-muted', text: fmt(t('qtNotChanged', 'Not changed: %s'), g.name + ' (' + g.why + ')') }));
		});
		app.appendChild(screen);
		var back = function () {
			state.form = {};
			if (p.back === 'today') {
				go('today');
			} else {
				go('tank');
			}
		};
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', back),
			button(t('qtConfirm', 'Confirm'), 'fh-fd-btn--primary fh-fd-btn--big', function () {
				var ids = c.ok.filter(function (g) { return f.qtTicks[g.id]; }).map(function (g) { return g.id; });
				if (!ids.length) {
					say(t('qtTickOne', 'Tick a group first.'), null, true);
					return;
				}
				if (ids.length > 20) {
					say(fmt(t('qtTooMany', 'That is %d groups — set it on the fish order\'s QT start card.'), ids.length), null, true);
					return;
				}
				var fields = { act: 'qtstart', tank: p.tank || (tank() ? tank().number : 0), stay_ids: ids.join(','), date: day, via: p.via || 'qr' };
				if (p.back === 'today' || !tank()) {
					busy(true);
					post('fishotel_cleanroom_act', fields).then(function (data) {
						if (data.screen) {
							state.screen = data.screen;
						}
						state.pending = null;
						state.form = {};
						state.view = 'today';
						render();
						say(data.message || t('saved', 'Saved'), data.undo && data.undo.eventIds && data.undo.eventIds.length ? data.undo.eventIds : null, false, null, data.undo && data.undo.label);
					}).catch(sayFailed).then(function () { busy(false); });
					return;
				}
				act(fields);
			})
		]);
	}

	function renderConfirm() {
		var tk = tank();
		var p = state.pending || {};
		var screen = el('div', { class: 'fh-fd-screen' });
		if (p.kind === 'takeDown' && tk.temp && tk.temp.setup) {
			var what = tk.temp.setup.name || tankHeading(tk);
			app.appendChild(header(t('takeDown', 'Take down'), [tankHeading(tk)]));
			screen.appendChild(el('p', { class: 'fh-fd-ask', text: fmt(t('takeDownAsk', 'Take %s down? The slot is free again; its history is kept.'), what) }));
			app.appendChild(screen);
			bar([
				button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('tank'); }),
				button(t('takeDown', 'Take down'), 'fh-fd-btn--danger', function () {
					sideAct({ act: 'takedown', tank: tk.number, setup_id: tk.temp.setup.id, via: 'qr' }, function () {
						state.view = 'tank';
						render();
					});
				})
			]);
			return;
		}
		if (p.kind === 'moveClear' && p.fields && p.dest) {
			var names = (p.moving || []).filter(function (o) { return o.status === 'in_qt'; }).map(function (o) { return o.species; });
			app.appendChild(header(t('move', 'Move'), [(p.dest.title || p.dest.number) + ' · ' + (p.dest.sub || '')]));
			screen.appendChild(el('p', { class: 'fh-fd-ask', text: fmt(t('moveClearAsk', '%1$s is a CLEAN temporary tank. Moving %2$s into it marks it Finished QT today.'), (p.dest.title || '') + ' · ' + p.dest.number, names.join(', ')) }));
			app.appendChild(screen);
			bar([
				button(t('back', 'Back'), 'fh-fd-btn--quiet', function () { go('move', p.back || null); }),
				button(t('moveAndClear', 'Move and finish QT'), 'fh-fd-btn--primary', function () { act(p.fields); })
			]);
			return;
		}
		go('tank');
	}

	/* The Dose sheet on a tank that is its own water: there is no "whole system" to dose. */
	function ownWaterDose() {
		var tk = tank();
		if (!tk || !tk.ownWater) {
			return;
		}
		var prefix = String(t('wholeSystem', 'Whole system — %s')).split('%')[0];
		Array.prototype.forEach.call(app.querySelectorAll('.fh-fd-chip'), function (chip) {
			if (prefix && String(chip.textContent || '').indexOf(prefix) === 0) {
				chip.hidden = true;
				chip.style.display = 'none';
			}
		});
	}

	/* The picker's first entry: the day's list. */
	function todayEntry() {
		var list = state.screen.todoList;
		var left = list ? parseInt(list.left, 10) || 0 : 0;
		var flags = copperWarnings(list);
		return el('button', {
			type: 'button',
			class: 'fh-fd-today-entry' + (list && list.all_done ? ' is-done' : (left > 0 ? ' is-open' : '')),
			on: { click: function () { go('today'); } }
		}, [
			el('span', { class: 'fh-fd-today-entry__title', text: t('today', 'Today') }),
			el('span', { class: 'fh-fd-today-entry__count', text: todoHeadline(list, i18n) + missedHeadline(list) + (flags ? ' · ' + flagsText(flags, i18n) : '') }),
			el('span', { class: 'fh-fd-today__caret', text: '▸' })
		]);
	}

	/*
	 * Everything due today as one list, by water system: a block per
	 * building (a due step once for the whole system, the feeding as one
	 * line that opens to the tanks) and a block per temporary tank.
	 */
	/**
	 * The Not checked block (0.46.39.1): its opening words, one line per
	 * fish order and reason, under a line of several groups a closed
	 * native details ("Show the 45 groups") with the fish, and the last
	 * words once. Text only, never markup.
	 */
	function notCheckedBlock(block) {
		return el('div', { class: 'fh-fd-missed-unchecked' }, [
			el('p', { class: 'fh-fd-missed-unchecked__head', text: block.head || '' }),
			el('ul', { class: 'fh-fd-missed-unchecked__lines' }, block.lines.map(function (line) {
				return el('li', null, [
					document.createTextNode(String(line.text || '')),
					line.more && line.fish && line.fish.length ? el('details', { class: 'fh-fd-missed-unchecked__fish' }, [
						el('summary', { text: line.more }),
						el('ul', null, line.fish.map(function (fish) {
							return el('li', { text: fish });
						}))
					]) : null
				]);
			})),
			el('p', { class: 'fh-fd-missed-unchecked__foot', text: block.foot || '' })
		]);
	}

	function renderTodayList() {
		var list = state.screen.todoList;
		var tk = tank();
		app.appendChild(header(t('today', 'Today'), [todoHeadline(list, i18n) + missedHeadline(list) + (list && list.date ? ' · ' + usDate(list.date) : '')]));
		function tick(fields) {
			fields.act = 'todo_tick';
			fields.tank = tk ? tk.number : 0;
			fields.via = 'qr';
			sideAct(fields, function () {
				state.view = 'today';
				renderKeepingScroll();
			});
		}

		var order = shelfLine(); // What to order (0.46.40): one line, under what was missed.
		if (!list) {
			if (order) {
				app.appendChild(order);
			}
			app.appendChild(el('div', { class: 'fh-fd-empty', text: t('todoNothing', 'Nothing is due today') }));
		} else {
			if (list.missed) {
				app.appendChild(missedBox(list.missed)); // What was missed in quarantine (0.46.39): first, above everything else.
			}
			if (list.not_checked && list.not_checked.lines && list.not_checked.lines.length) {
				// Not checked for missed steps (0.46.39.1): one line per fish order and reason, the fish behind it closed.
				app.appendChild(notCheckedBlock(list.not_checked));
			} else if (list.not_checked_text) {
				// Fish in or back from a temporary tank (0.46.39): not checked for missed steps — quiet, no answer.
				app.appendChild(el('p', { class: 'fh-fd-missed-unchecked', text: list.not_checked_text }));
			}
			if (order) {
				app.appendChild(order);
			}
			if (list.flags && list.flags.length) {
				app.appendChild(el('div', { class: 'fh-fd-flags' }, list.flags.map(function (flag) {
					return el('span', { class: 'fh-fd-flag' + (flag.low || flag.overdue ? ' is-bad' : ''), text: flagText(flag, i18n) });
				})));
			}
			if (list.fast && list.fast.text) {
				// A fish ships today and the site does not know its tank: no clean system is fed.
				app.appendChild(el('p', { class: 'fh-fd-fast fh-fd-fast--all', text: [list.fast.text, list.fast.hint].filter(Boolean).join(' ') }));
			}
			if (list.pull) {
				app.appendChild(pullBlock(list.pull, list.lost_text || ''));
			}
			(list.blocks || []).forEach(function (block) {
				app.appendChild(todoBlock(block, tick));
			});
			if (!(list.blocks || []).length) {
				app.appendChild(el('div', { class: 'fh-fd-empty', text: t('todoNothing', 'Nothing is due today') }));
			}
		}
		var onShelf = shelfPart();
		if (onShelf) {
			app.appendChild(onShelf);
		}

		app.appendChild(el('div', { class: 'fh-fd-links' }, [
			tk ? el('button', { type: 'button', text: tankHeading(tk), on: { click: function () { go('tank'); } } }) : null,
			tk ? el('a', { href: cfg.baseUrl, text: t('allTanks', 'All tanks') }) : el('button', { type: 'button', text: t('allTanks', 'All tanks'), on: { click: function () { go('picker'); } } }),
			el('a', { href: cfg.boardUrl, text: t('board', 'Systems board') }),
			el('button', { type: 'button', text: t('refresh', 'Refresh'), on: { click: function () {
				busy(true);
				post('fishotel_cleanroom_screen', { tank: tk ? tk.number : 0 }).then(function (data) {
					if (data.screen) {
						state.screen = data.screen;
					}
					renderKeepingScroll();
				}).catch(sayFailed).then(function () { busy(false); });
			} } })
		]));
	}

	/*
	 * What was missed in quarantine (0.46.39): the desk's red box, on the
	 * phone — the same lines and the same answers. An answer that asks for
	 * nothing is sent on the tap; one that asks for a day, an amount, a
	 * reading or a reason opens its boxes in place, with Save and Cancel.
	 * With nothing open it shows only the answers of the last days, grey,
	 * each with Take back.
	 */
	function missedBox(missed) {
		var open = (missed.items || []).length > 0;
		var node = el('section', open
			? { id: 'fh-fd-missed', class: 'fh-fd-missed', role: 'alert', 'aria-labelledby': 'fh-fd-missed-title' }
			: { id: 'fh-fd-missed', class: 'fh-fd-missed fh-fd-missed--quiet', 'aria-labelledby': 'fh-fd-missed-answered' });
		if (open) {
			node.appendChild(el('h2', { id: 'fh-fd-missed-title', class: 'fh-fd-missed__title', text: missed.title || '' }));
			node.appendChild(el('p', { class: 'fh-fd-missed__lead', text: missed.lead || '' }));
			(missed.items || []).forEach(function (item) {
				node.appendChild(missedLine(item, missed.units || []));
			});
		}
		if ((missed.answered || []).length) {
			node.appendChild(el('h3', { id: 'fh-fd-missed-answered', class: 'fh-fd-missed__subtitle', text: t('missedAnswered', 'Answered lately') }));
			(missed.answered || []).forEach(function (answer) {
				node.appendChild(el('div', { class: 'fh-fd-missed__done' }, [
					el('span', { text: answer.text + (answer.day ? ' (' + answer.day + ')' : '') + ' ' }),
					el('button', { type: 'button', class: 'fh-fd-missed__off', text: t('missedTakeBack', 'Take back'), on: { click: function () {
						missedSend({ act: 'missed', verb: 'off', row: String(answer.id), via: 'qr' });
					} } })
				]));
			});
		}
		return node;
	}

	function missedLine(item, units) {
		var line = el('div', { class: 'fh-fd-missed__item is-' + String(item.kind || '').replace(/_/g, '-') }, [
			el('p', { class: 'fh-fd-missed__text', text: item.text })
		]);
		var row = el('div', { class: 'fh-fd-missed__answers' });
		(item.offers || []).forEach(function (offer) {
			var key = item.id + '|' + offer.verb;
			var asks = !!(offer.date || offer.amount || offer.value || offer.reason);
			if (asks && state.missedOpen === key) {
				row.appendChild(missedForm(item, offer, key, units));
				return;
			}
			row.appendChild(el('button', { type: 'button', class: 'fh-fd-chip fh-fd-missed__answer', 'aria-expanded': asks ? 'false' : null, text: offer.label, on: { click: function () {
				if (asks) {
					state.missedOpen = key;
					renderKeepingScroll();
					return;
				}
				missedSend(missedPost(item, offer, {}, i18n).fields);
			} } }));
		});
		line.appendChild(row);
		return line;
	}

	function missedForm(item, offer, key, units) {
		var draft = state.missedDraft[key] = state.missedDraft[key] || {};
		var id = 'fh-fd-missed-' + String(key).replace(/[^A-Za-z0-9]+/g, '-');
		var bits = [el('p', { class: 'fh-fd-missed__ask', text: offer.label })];
		function keep(name) {
			return function (e) { draft[name] = e.target.value; };
		}
		if (offer.date) {
			if (!draft.date) {
				draft.date = offer.date.value;
			}
			bits.push(el('label', { for: id + '-date', text: t('missedDayLabel', 'Day') }));
			bits.push(el('input', { id: id + '-date', class: 'fh-fd-input', type: 'date', required: 'required', min: offer.date.min, max: offer.date.max, value: draft.date, on: { change: keep('date'), input: keep('date') } }));
		}
		if (offer.amount) {
			if (!draft.unit) {
				draft.unit = offer.amount.unit;
			}
			bits.push(el('label', { for: id + '-amount', text: offer.amount.optional ? t('missedAmountIfNone', 'Amount, if none is logged that day') : t('missedAmountLabel', 'Amount') }));
			bits.push(el('div', { class: 'fh-fd-missed__amount' }, [
				el('input', { id: id + '-amount', class: 'fh-fd-input', type: 'number', inputmode: 'decimal', min: '0', step: 'any', value: draft.amount || '', on: { input: keep('amount'), change: keep('amount') } }),
				el('select', { class: 'fh-fd-input', 'aria-label': t('missedUnit', 'Unit'), on: { change: keep('unit') } }, units.map(function (unit) {
					return el('option', { value: unit, selected: unit === draft.unit ? 'selected' : null, text: unit });
				}))
			]));
		}
		if (offer.value) {
			bits.push(el('label', { for: id + '-value', text: t('missedValueLabel', 'Copper reading') }));
			bits.push(el('input', { id: id + '-value', class: 'fh-fd-input', type: 'number', inputmode: 'decimal', min: '0', max: '10', step: '0.01', value: draft.value || '', on: { input: keep('value'), change: keep('value') } }));
		}
		if (offer.reason) {
			bits.push(el('label', { for: id + '-reason', text: t('missedReasonLabel', 'Why it was not done') }));
			bits.push(el('input', { id: id + '-reason', class: 'fh-fd-input', type: 'text', minlength: '3', maxlength: '200', placeholder: t('missedReasonHint', 'why? a few words'), value: draft.reason || '', on: { input: keep('reason'), change: keep('reason') } }));
		}
		bits.push(el('div', { class: 'fh-fd-missed__buttons' }, [
			el('button', { type: 'button', class: 'fh-fd-btn fh-fd-btn--primary fh-fd-missed__save', text: t('save', 'Save'), on: { click: function () {
				var out = missedPost(item, offer, draft, i18n);
				if (out.error) {
					say(out.error, null, true);
					return;
				}
				missedSend(out.fields, key);
			} } }),
			el('button', { type: 'button', class: 'fh-fd-btn fh-fd-missed__cancel', text: t('cancel', 'Cancel'), on: { click: function () {
				state.missedOpen = '';
				renderKeepingScroll();
			} } })
		]));
		return el('div', { class: 'fh-fd-missed__form', role: 'group', 'aria-label': offer.label }, bits);
	}

	/*
	 * An answer goes to the same writer as the desk's. Saved: the day's
	 * list is drawn again from the answer's screen, the boxes closed and
	 * what was typed forgotten. Refused: the list as it is now comes with
	 * the refusal (a line answered on the desk is gone), what was typed
	 * stays, and the refusal is said.
	 */
	function missedSend(fields, key) {
		if (!fields || state.sending) {
			return;
		}
		state.sending = true;
		busy(true);
		post('fishotel_cleanroom_act', fields).then(function (data) {
			if (data.screen) {
				state.screen = data.screen;
			}
			if (key) {
				delete state.missedDraft[key];
			}
			state.missedOpen = '';
			state.view = 'today';
			renderKeepingScroll();
			say(data.message || t('saved', 'Saved'), null);
		}).catch(function (err) {
			if (err && err.data && err.data.screen) {
				state.screen = err.data.screen;
				state.view = 'today';
				renderKeepingScroll();
			}
			sayFailed(err);
		}).then(function () {
			state.sending = false;
			busy(false);
		});
	}

	/*
	 * Pull today: which tank each fish of today's boxes comes out of —
	 * building, tank, fish, order. A list to work from: nothing to tick
	 * here (a fish comes off its tank by itself once its order ships,
	 * and then reads Shipped).
	 */
	function pullBlock(pull, lostText) {
		var node = el('div', { class: 'fh-fd-todo-block fh-fd-pull' }, [
			el('div', { class: 'fh-fd-todo-block__head' }, [
				el('span', { class: 'fh-fd-todo-block__title', text: t('pullToday', 'Pull today') }),
				el('small', { text: pull.count_text || '' })
			])
		]);
		(pull.buildings || []).forEach(function (building) {
			if (building.label) {
				node.appendChild(el('p', { class: 'fh-fd-pull__building', text: building.label }));
			}
			(building.tanks || []).forEach(function (tk) {
				node.appendChild(el('div', { class: 'fh-fd-pull__tank' }, [
					el('strong', { text: fmt(t('tankCap', 'Tank %d'), tk.number) }),
					el('div', {}, (tk.rows || []).map(function (row) {
						return el('div', { class: 'fh-fd-pull__row' + (row.shipped ? ' is-done' : '') }, [
							el('span', { text: (row.shipped ? '✓ ' : '') + row.text }),
							row.shipped ? el('small', { text: t('shippedWord', 'Shipped') }) : null
						]);
					}))
				]));
			});
		});
		if ((pull.unknown || []).length) {
			// One row per fish (a wet phone reads a list, not a paragraph); a fish already gone is ticked.
			node.appendChild(el('div', { class: 'fh-fd-pull__tank' }, [
				el('strong', { text: pull.unknown_head || t('tankNotKnown', 'Tank not known') }),
				pull.hint ? el('p', { class: 'fh-fd-muted', text: pull.hint }) : null,
				el('div', {}, pull.unknown.map(function (row) {
					return el('div', { class: 'fh-fd-pull__row' + (row.shipped ? ' is-done' : ' fh-fd-warn') }, [
						el('span', { text: (row.shipped ? '✓ ' : '') + (row.text || '') }),
						row.shipped ? el('small', { text: t('shippedWord', 'Shipped') }) : null
					]);
				}))
			]));
		}
		if (pull.loose_text) {
			node.appendChild(el('p', { class: 'fh-fd-muted', text: pull.loose_text }));
		}
		if (!(pull.buildings || []).length && !(pull.unknown || []).length && !pull.loose_text) {
			node.appendChild(el('p', { class: 'fh-fd-muted', text: t('pullNothing', 'No fish ship today.') }));
		}
		if (lostText) {
			node.appendChild(el('p', { class: 'fh-fd-warn' }, [lostText + ' — ', el('a', { href: cfg.boardUrl ? cfg.boardUrl + (cfg.boardUrl.indexOf('?') >= 0 ? '&' : '?') + 'tab=todo' : '#', text: t('fixOnTodo', 'on the To do tab') })]));
		}
		return node;
	}

	/* "Start QT today" for a fish order not checked in yet (0.46.42): one question, then its record says today. */
	function earlyStart(one) {
		if (!root.confirm(one.confirm)) {
			return;
		}
		busy(true);
		post('fishotel_cleanroom_act', { act: 'qtstart', tank: tank() ? tank().number : 0, early_order: one.order_id, via: 'qr' }).then(function (data) {
			if (data.screen) {
				state.screen = data.screen;
			}
			state.view = 'today';
			render();
			say(data.message || t('saved', 'Saved'));
		}).catch(sayFailed).then(function () { busy(false); });
	}

	function todoBlock(block, tick) {
		var temp = block.type === 'temp';
		var meta = [];
		if (temp) {
			meta.push(block.kind_label);
			if (block.purpose) {
				meta.push(block.purpose);
			}
			meta.push(t('ownWater', 'its own water') + (block.gallons > 0 ? ' · ' + block.gallons + ' gal' : ''));
		} else if (block.gallons > 0) {
			meta.push(block.gallons + ' gal system');
		}
		if (block.schedule) {
			meta.push(block.schedule);
		}
		if (block.day_text) {
			meta.push(block.day_text);
		}
		if (temp) {
			meta.push(block.fish > 0 ? fmt(t('fishN', '%d fish'), block.fish) : (block.early ? t('notCounted', 'fish not counted yet') : t('noFish', 'no fish in it')));
		} else if (block.tanks > 0) {
			meta.push(fmt(block.tanks === 1 ? t('tanksOne', '%d tank with fish') : t('tanksMany', '%d tanks with fish'), block.tanks));
		}
		var copper = block.copper || {};
		var cu = '';
		if (copper.value !== null && typeof copper.value !== 'undefined') {
			cu = 'Cu ' + plainNumber(copper.value) + (copper.tank ? ' · ' + fmt(t('tankN', 'tank %d'), copper.tank) : '') + (copper.ago ? ' · ' + fmt(t('ago', '%s ago'), copper.ago) : '') + (copper.state === 'dosed' ? ' → ' + t('copperDosedShort', 'dosed since, test again tomorrow') : '');
		}
		var items = block.items || [];
		var fast = block.fast && block.fast.text ? block.fast.text : '';
		var node = el('div', { class: 'fh-fd-todo-block' + (temp ? ' is-temp' : '') + (items.length && !block.left ? ' is-done' : '') + (!items.length && !fast ? ' is-idle' : '') }, [
			el('div', { class: 'fh-fd-todo-block__head' }, [
				temp ? el('span', { class: 'fh-fd-badge fh-fd-badge--temp', text: t('temporary', 'Temporary') }) : null,
				temp && block.url ? el('a', { class: 'fh-fd-todo-block__title', href: block.url, text: block.title }) : el('span', { class: 'fh-fd-todo-block__title', text: block.title }),
				el('small', { text: meta.join(' · ') }),
				cu ? el('span', { class: 'fh-fd-copper' + (copper.state ? ' is-' + copper.state : ''), text: cu }) : null
			])
		]);
		if (fast) {
			// Its fish ship today: the reason it has no Feed — nothing to tick, nothing counted.
			node.appendChild(el('p', { class: 'fh-fd-fast', text: fast }));
		}
		if (block.waiting && block.waiting.text) {
			// Fish waiting for their QT start (0.46.36): never ticked, in no count; Start QT today reads back first.
			node.appendChild(el('p', { class: 'fh-fd-fast fh-fd-qt-wait' }, [
				el('span', { text: block.waiting.text + ' ' }),
				el('button', { type: 'button', class: 'fh-fd-chip', text: t('qtStartToday', 'Start QT today'), on: { click: function () {
					go('qtstart', { groups: block.waiting.groups || [], day: state.screen.today, tank: block.waiting.tank || 0, back: 'today' });
				} } })
			]));
		}
		if (block.waiting && block.waiting.start_text) {
			node.appendChild(el('p', { class: 'fh-fd-fast', text: block.waiting.start_text }));
		}
		if (block.moved && block.moved.text) {
			// A late medication run moved the bath and the move (0.46.39): grey, never ticked, never counted.
			node.appendChild(el('p', { class: 'fh-fd-fast fh-fd-moved', text: block.moved.text }));
		}
		(block.early || []).forEach(function (one) {
			// Fish not checked in yet whose QT runs (0.46.42): one grey line per fish order, never ticked, never counted.
			node.appendChild(el('p', { class: 'fh-fd-fast fh-fd-early' + (one.start ? ' fh-fd-qt-wait' : '') }, [
				el('span', { text: one.text + ' ' }),
				one.start ? el('button', { type: 'button', class: 'fh-fd-chip', text: t('qtStartToday', 'Start QT today'), on: { click: function () { earlyStart(one); } } }) : null
			]));
		});
		var foot = lateFoot(block); // An earlier day, and today's entries (0.46.44).
		if (!items.length) {
			if (!fast) {
				node.appendChild(el('p', { class: 'fh-fd-muted', text: temp ? t('nothingDueHere', 'Nothing is due on this tank today.') : (block.early ? t('nothingDueSystem', 'Nothing is due in this system today.') : t('noFishSystem', 'No fish in this system — nothing is due.')) }));
			}
			if (foot) {
				node.appendChild(foot);
			}
			return node;
		}
		items.forEach(function (item) {
			node.appendChild(todoLine(block, item, tick));
		});
		if (foot) {
			node.appendChild(foot);
		}
		return node;
	}

	/*
	 * A dose or reading on the day it was done (0.46.44): a quiet line that
	 * opens its boxes in place, as an answer of the red box does — a day, an
	 * amount per medication (or a reading), and a button that says the day.
	 * What was typed is kept through a redraw; the server's question ("… is
	 * logged for that day already") goes through when Save is pressed again.
	 *
	 * how: what, day, boxes [{med, name, value, unit, units}], say, key, and
	 * after: the screen shown once it is saved (the day's list).
	 */
	function lateFold(key, label, late, how) {
		var open = state.lateOpen === key;
		var node = el('div', { class: 'fh-fd-late' }, [
			el('button', { type: 'button', class: 'fh-fd-todo-line__more fh-fd-late__open', 'aria-expanded': open ? 'true' : 'false', text: label + ' ' + (open ? '▾' : '▸'), on: { click: function () {
				state.lateOpen = open ? '' : key;
				renderKeepingScroll();
			} } })
		]);
		if (open) {
			node.appendChild(lateForm(key, late, how));
		}
		return node;
	}

	function lateDraft(key, how) {
		if (!state.lateDraft[key]) {
			state.lateDraft[key] = { day: how.day, key: how.key || '', sure: '', boxes: (how.boxes || []).map(function (box) {
				return { med: box.med, value: box.value, unit: box.unit };
			}) };
		}
		return state.lateDraft[key];
	}

	function dayInput(id, range, draft, changed) {
		var keep = function (e) {
			draft.day = e.target.value;
			if (changed) {
				changed();
			}
		};
		return el('input', { id: id, class: 'fh-fd-input', type: 'date', required: 'required', min: range.min, max: range.max, value: draft.day, on: { change: keep, input: keep } });
	}

	function unitSelect(units, box) {
		return el('select', { class: 'fh-fd-input', 'aria-label': t('missedUnit', 'Unit'), on: { change: function (e) { box.unit = e.target.value; } } }, units.map(function (unit) {
			return el('option', { value: unit, selected: unit === box.unit ? 'selected' : null, text: unit });
		}));
	}

	function lateForm(key, late, how) {
		var draft = lateDraft(key, how);
		var id = 'fh-fd-late-' + String(key).replace(/[^A-Za-z0-9]+/g, '-');
		var bits = how.before ? [how.before(draft)] : [];
		var save = el('button', { type: 'button', class: 'fh-fd-btn fh-fd-btn--primary fh-fd-late__save', text: lateSay(how.say, draft.day), on: { click: function () {
			logSend(latePost(late, how.pick ? draft.what : how.what, draft, draft.sure), key, how.after || 'today');
		} } });
		bits.push(el('label', { for: id + '-day', text: t('missedDayLabel', 'Day') }));
		bits.push(dayInput(id + '-day', late, draft, function () { save.textContent = lateSay(how.say, draft.day); }));
		(how.noAmount && how.noAmount(draft) ? [] : how.boxes || []).forEach(function (box, at) {
			var typed = draft.boxes[at];
			var units = how.unitsOf ? how.unitsOf(draft) : box.units;
			bits.push(el('label', { for: id + '-' + at, text: box.name || t('missedAmountLabel', 'Amount') }));
			bits.push(el('div', { class: 'fh-fd-missed__amount' }, [
				el('input', { id: id + '-' + at, class: 'fh-fd-input', type: 'number', inputmode: 'decimal', min: '0', step: 'any', value: typed.value, on: { input: function (e) { typed.value = e.target.value; }, change: function (e) { typed.value = e.target.value; } } }),
				units && units.length ? unitSelect(units, typed) : (box.unit ? el('span', { class: 'fh-fd-late__unit', text: box.unit }) : null)
			]));
		});
		bits.push(el('div', { class: 'fh-fd-missed__buttons' }, [save]));
		return el('div', { class: 'fh-fd-missed__form', role: 'group' }, bits);
	}

	/* The foot of a block: a dose or reading of an earlier day that is on no line, and what is logged there today. */
	function lateFoot(block) {
		var logged = block.logged || [];
		if (!block.late && !logged.length) {
			return null;
		}
		var water = block.late ? block.late.water : (block.type === 'temp' ? 's' + block.setup_id : 'b' + block.building_id);
		var key = 'foot|' + water;
		var meds = (state.screen.todoList && state.screen.todoList.late_meds) || [];
		var medOf = function (draft) {
			return meds.filter(function (med) { return 'med:' + med.key === draft.what; })[0] || null;
		};
		var node = el('div', { class: 'fh-fd-late fh-fd-late--foot' });
		var open = state.lateOpen === key;
		node.appendChild(el('button', { type: 'button', class: 'fh-fd-todo-line__more fh-fd-late__open', 'aria-expanded': open ? 'true' : 'false', text: t('lateFoot', 'Log a dose or reading from an earlier day') + ' ' + (open ? '▾' : '▸'), on: { click: function () {
			state.lateOpen = open ? '' : key;
			renderKeepingScroll();
		} } }));
		if (!open) {
			return node;
		}
		if (block.late) {
			node.appendChild(lateForm(key, block.late, {
				pick: true,
				day: block.late.day,
				boxes: [{ med: '', name: t('lateHowMuch', 'How much'), value: '', unit: '', units: [] }],
				say: t('lateSayIt', 'Log it for %s'),
				unitsOf: function (draft) {
					var med = medOf(draft);
					return med ? med.units : [];
				},
				noAmount: function (draft) { return String(draft.what).indexOf('step:') === 0; }, // A line of the schedule: ticked for that day.
				before: function (draft) {
					draft.what = draft.what || 'reading';
					return el('div', { class: 'fh-fd-late__what' }, [
						el('label', { for: 'fh-fd-late-what-' + water, text: t('lateWhat', 'What') }),
						el('select', { id: 'fh-fd-late-what-' + water, class: 'fh-fd-input', on: { change: function (e) {
							draft.what = e.target.value;
							draft.boxes[0].unit = (medOf(draft) || { unit: '' }).unit;
							renderKeepingScroll();
						} } }, [el('option', { value: 'reading', selected: draft.what === 'reading' ? 'selected' : null, text: t('missedValueLabel', 'Copper reading') })].concat(meds.map(function (med) {
							return el('option', { value: 'med:' + med.key, selected: draft.what === 'med:' + med.key ? 'selected' : null, text: med.label });
						})).concat((block.late.steps || []).map(function (step) {
							return el('option', { value: 'step:' + step.key, selected: draft.what === 'step:' + step.key ? 'selected' : null, text: step.label });
						})))
					]);
				}
			}));
		}
		if (logged.length) {
			node.appendChild(el('p', { class: 'fh-fd-muted fh-fd-late__head', text: t('lateToday', 'Logged in this water today:') }));
			logged.forEach(function (entry) {
				node.appendChild(el('div', { class: 'fh-fd-late__entry' }, [
					el('span', { text: entry.at + '  ' + entry.text + ' ' }),
					entry.kind === 'removed'
						? el('button', { type: 'button', class: 'fh-fd-late__link', text: t('latePutBack', 'Put back'), on: { click: function () {
							var k = 'back|' + entry.id;
							logSend(entryPost(entry, {}, 'log_back', (state.lateDraft[k] || {}).sure || ''), k, 'today');
						} } })
						: el('button', { type: 'button', class: 'fh-fd-late__link', 'aria-label': fmt(t('lateEditWhat', 'Edit: %s'), entry.text), text: t('lateEdit', 'Edit'), on: { click: function () {
							delete state.lateDraft['entry|' + entry.id];
							go('entry', { id: entry.id });
						} } })
				]));
			});
		}
		return node;
	}

	/* One of the entries logged today (for today or an earlier day): its day, amount, reading or text — or it never happened. */
	function renderEntry() {
		var p = state.pending || {};
		var entry = null;
		((state.screen.todoList && state.screen.todoList.blocks) || []).forEach(function (block) {
			(block.logged || []).forEach(function (one) {
				entry = one.id === p.id ? one : entry;
			});
		});
		if (!entry || entry.kind === 'removed') {
			state.view = 'today'; // Moved to another day, or removed: the list, as it is now.
			state.pending = null;
			renderTodayList();
			return;
		}
		var key = 'entry|' + entry.id;
		var draft = state.lateDraft[key] = state.lateDraft[key] || { day: entry.day, amount: entry.amount, unit: entry.unit, value: entry.value, note: entry.note, sure: '' };
		var keep = function (name) {
			return function (e) { draft[name] = e.target.value; };
		};
		var bits = [];
		app.appendChild(header(p.remove ? t('lateRemoveTitle', 'Remove this entry') : t('lateEditTitle', 'Edit this entry'), [entry.at + ' · ' + entry.text]));
		if (p.remove) {
			bits.push(el('p', { class: 'fh-fd-ask', text: entry.ask }));
			app.appendChild(el('div', { class: 'fh-fd-screen' }, bits));
			bar([
				button(t('lateKeep', 'No, keep it'), 'fh-fd-btn--quiet', function () { go('entry', { id: entry.id }); }),
				button(t('lateRemoveYes', 'Yes, remove it'), 'fh-fd-btn--danger', function () {
					logSend(entryPost(entry, draft, 'log_remove', ''), key, 'today');
				})
			]);
			return;
		}
		bits.push(el('label', { class: 'fh-fd-label', for: 'fh-fd-entry-day', text: t('missedDayLabel', 'Day') }));
		bits.push(dayInput('fh-fd-entry-day', entry, draft));
		if (entry.kind === 'dose') {
			bits.push(el('label', { class: 'fh-fd-label', for: 'fh-fd-entry-amount', text: t('missedAmountLabel', 'Amount') }));
			bits.push(el('div', { class: 'fh-fd-missed__amount' }, [
				el('input', { id: 'fh-fd-entry-amount', class: 'fh-fd-input', type: 'number', inputmode: 'decimal', min: '0', step: 'any', value: draft.amount, on: { input: keep('amount'), change: keep('amount') } }),
				unitSelect(entry.units, draft)
			]));
		} else if (entry.kind === 'copper') {
			bits.push(el('label', { class: 'fh-fd-label', for: 'fh-fd-entry-value', text: t('lateReading', 'Reading') }));
			bits.push(el('input', { id: 'fh-fd-entry-value', class: 'fh-fd-input', type: 'number', inputmode: 'decimal', min: '0', max: '99', step: '0.01', value: draft.value, on: { input: keep('value'), change: keep('value') } }));
		} else if (entry.kind === 'note') {
			var area = el('textarea', { id: 'fh-fd-entry-note', class: 'fh-fd-input', rows: '4', maxlength: '2000', on: { input: keep('note'), change: keep('note') } });
			area.value = draft.note;
			bits.push(el('label', { class: 'fh-fd-label', for: 'fh-fd-entry-note', text: t('lateNote', 'Note') }));
			bits.push(area);
		}
		if (entry.hint) {
			bits.push(el('p', { class: 'fh-fd-muted', text: entry.hint }));
		}
		bits.push(el('p', { class: 'fh-fd-muted', text: t('lateWrong', 'Wrong medication or wrong building? Remove it and log the right one.') }));
		bits.push(el('button', { type: 'button', class: 'fh-fd-btn fh-fd-late__gone', text: t('lateRemove', 'It never happened — remove'), on: { click: function () { go('entry', { id: entry.id, remove: true }); } } }));
		app.appendChild(el('div', { class: 'fh-fd-screen' }, [el('div', { class: 'fh-fd-field fh-fd-late__sheet' }, bits)]));
		bar([
			button(t('cancel', 'Cancel'), 'fh-fd-btn--quiet', function () { go('today'); }),
			button(t('save', 'Save'), 'fh-fd-btn--primary', function () {
				logSend(entryPost(entry, draft, 'log_edit', draft.sure), key, 'today');
			})
		]);
	}

	/*
	 * One press of the above. Saved: the screen from the answer, what was
	 * typed forgotten. Asked: the same press again goes through, everything
	 * typed stays. Refused because it is out of date: the screen as it is
	 * now, and the boxes filled from it again.
	 */
	function logSend(fields, key, after) {
		if (state.sending) {
			return;
		}
		state.sending = true;
		busy(true);
		fields.tank = tank() ? tank().number : 0;
		post('fishotel_cleanroom_act', fields).then(function (data) {
			if (data.screen) {
				state.screen = data.screen;
			}
			delete state.lateDraft[key];
			state.lateOpen = '';
			state.pending = null;
			state.view = after;
			renderKeepingScroll();
			say(data.message || t('saved', 'Saved'), null, false, null, null, true);
		}).catch(function (err) {
			var more = err && err.data ? err.data : null;
			if (more && more.ask) {
				state.lateDraft[key] = state.lateDraft[key] || {};
				state.lateDraft[key].sure = String(more.ask);
			} else if (more && more.screen) {
				state.screen = more.screen;
				if (more.reload) {
					delete state.lateDraft[key];
				}
				renderKeepingScroll();
			}
			sayFailed(err, true);
		}).then(function () {
			state.sending = false;
			busy(false);
		});
	}

	function todoLine(block, item, tick) {
		var feed = item.scope === 'feed';
		var detail = lineDetail(item);
		var body = [
			el('span', { class: 'fh-fd-todo-line__step', text: (item.done ? '✓ ' : '') + (feed ? feedText(item, i18n) : item.label) }),
			detail ? el('span', { class: 'fh-fd-todo-line__dose', text: detail }) : null,
			item.for ? el('span', { class: 'fh-fd-todo-line__for', text: fmt(t('forThe', 'for the %s'), item.for) }) : null,
			item.note ? el('span', { class: 'fh-fd-todo-line__note', text: item.note }) : null
		];
		var line = el('div', { class: 'fh-fd-todo-line' + (item.done ? ' is-done' : '') }, [
			el('button', {
				type: 'button',
				class: 'fh-fd-todo-line__tick',
				disabled: !!item.done,
				on: {
					click: function () {
						if (item.scope === 'tank') {
							tick({ scope: 'tank', tick_tank: item.tank, key: item.key, kind: item.kind, label: item.label });
						} else {
							tick({ scope: 'system', building: item.building_id, key: item.key, kind: item.kind, label: item.label });
						}
					}
				}
			}, body)
		]);
		if (item.another && !item.done && block.late) {
			// It went in on another day (0.46.44): the day, the amount, and the button says the day.
			line.appendChild(lateFold('line|' + block.late.water + '|' + item.key, t('lateDone', 'Done on another day?'), block.late, {
				what: 'line',
				key: item.key,
				day: item.another.day,
				boxes: item.another.boxes.map(function (box) {
					return { med: box.med, name: box.name, value: box.amount, unit: box.unit, units: box.units };
				}),
				say: item.another.boxes.length ? t('lateSayDose', 'Log dose for %s') : t('lateSayDone', 'Done on %s')
			}));
		}
		if (feed && (item.tanks || []).length > 1) {
			// The line opens to the tanks: one fed at a time, or all at once with the line itself.
			var id = block.building_id + ':' + item.key;
			var open = !!state.openFeeds[id] || (item.left > 0 && item.left < item.count);
			line.appendChild(el('button', { type: 'button', class: 'fh-fd-todo-line__more', 'aria-expanded': open ? 'true' : 'false', text: t('theTanks', 'the tanks') + ' ' + (open ? '▾' : '▸'), on: { click: function () { state.openFeeds[id] = !open; renderKeepingScroll(); } } }));
			if (open) {
				line.appendChild(el('div', { class: 'fh-fd-chips' }, item.tanks.map(function (fed) {
					return el('button', {
						type: 'button',
						class: 'fh-fd-chip fh-fd-chip--todo' + (fed.done ? ' is-done' : ''),
						disabled: !!fed.done,
						text: (fed.done ? '✓ ' : '') + fed.number,
						on: { click: function () { tick({ scope: 'tank', tick_tank: fed.number, key: item.key, kind: 'feed', label: item.label }); } }
					});
				})));
			}
		}
		return line;
	}

	/* ---------------------------------------------------------------- */
	/*  Boot                                                             */
	/* ---------------------------------------------------------------- */

	// "?list=1" opens the day's list straight away (the Board's "On the phone" link).
	if (/[?&]list=1(&|$)/.test(String(root.location && root.location.search || ''))) {
		state.view = 'today';
	}

	paintLine();
	render();

	// "&unpack=<order>" / "&unpack=waiting" (0.46.36): the Unpack screens; a sentence handed over from a tank screen is read there.
	if (unpackUi && cfg.unpack) {
		var handed = '';
		try {
			handed = root.sessionStorage.getItem('fhUnpackSay') || '';
			root.sessionStorage.removeItem('fhUnpackSay');
		} catch (e) { /* private mode: nothing handed over */ }
		if (handed) {
			unpackUi.readText(cfg.unpack, handed);
		} else {
			unpackUi.start(cfg.unpack);
		}
	}
})(typeof window !== 'undefined' ? window : globalThis);
